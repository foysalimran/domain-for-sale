<?php

namespace ThemeAtelier\DomainForSale\Includes\Analytics;

use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;
use ThemeAtelier\DomainForSale\Includes\DomainResolver;
use ThemeAtelier\DomainForSale\Includes\HostnameMapping;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Client-side analytics: the render-time queue and the tracking endpoint.
 *
 * Rendering a domain page does no analytics database work at all. The page
 * only lists which domains it shows (the same for every visitor, so the page
 * stays cacheable). The tracking script collects events in memory and sends
 * them in one request when the page is hidden or closed.
 *
 * The endpoint, POST /wp-json/dfs/v1/track, does only this: size check →
 * origin check → bot check → logged-in exclusion → JSON validation → rate
 * limit → domain id check (one primary-key lookup on wp_posts) → one
 * multi-row INSERT. It never reads the events table, recalculates a counter,
 * or writes an option or post meta. A bad request is rejected before any
 * write.
 *
 * There is no nonce on purpose. The page is meant to be served from cache, so
 * any nonce it carried would be stale, and anyone can mint a fresh public
 * nonce, so it would add no protection. The origin check, the bot filter and
 * the rate limit do that job instead.
 */
class Tracker
{
    const NS    = 'dfs/v1';
    const ROUTE = '/track';

    /** Event types as stored. 9 is reserved for imported pre-3.10 views. */
    const TYPES = array(
        'landing_view'   => 1,
        'domain_view'    => 2,
        'form_open'      => 3,
        'offer_submit'   => 4,
        'checkout_click' => 5,
        // A click on an "Also available on" button (MarketplaceLinks).
        'marketplace_click' => 6,
    );
    const LEGACY_VIEW = 9;

    /** Types that count as an impression on the dashboard. */
    const VIEW_TYPES = array(1, 2, 9);

    /** Traffic sources. */
    const SOURCES = array('unknown' => 0, 'direct' => 1, 'search' => 2, 'social' => 3, 'marketplace' => 4, 'referral' => 5, 'internal' => 6);

    const MAX_BODY   = 4096;
    const MAX_EVENTS = 20;

    /** @var array<int,string> Domain id => view type queued for this page. */
    private static $queue = array();

    /**
     * Hook the endpoint and the footer config.
     *
     * @return void
     */
    public static function register(): void
    {
        add_action('rest_api_init', array(__CLASS__, 'register_route'));
        add_action('wp_footer', array(__CLASS__, 'print_config'), 1);
    }

    /**
     * Record that this page shows a domain. No database work.
     *
     * @param int    $domain_id Domain (or legacy template) post id.
     * @param string $type      landing_view | domain_view.
     * @return void
     */
    public static function queue(int $domain_id, string $type = 'landing_view'): void
    {
        if ($domain_id <= 0 || isset(self::$queue[$domain_id]) || ! isset(self::TYPES[$type])) {
            return;
        }

        if (is_admin() || is_feed() || is_preview() || is_customize_preview() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag.
        if (isset($_GET['dfs_preview']) || Helpers::is_page_builder_request()) {
            return;
        }

        // Pages shown to logged-in users are not normally cached, so leaving
        // the config out is enough on the client. The endpoint checks again.
        if (Settings::user_excluded(get_current_user_id())) {
            return;
        }

        self::$queue[$domain_id] = $type;
    }

    /**
     * Domains queued so far (for tests and integrations).
     *
     * @return array<int,string>
     */
    public static function queued(): array
    {
        return self::$queue;
    }

    /**
     * Print the tracking config and enqueue the script, only on pages that
     * show a domain.
     *
     * @return void
     */
    public static function print_config(): void
    {
        if (! self::$queue) {
            return;
        }

        $domains = array();
        foreach (self::$queue as $id => $type) {
            $options   = DomainResolver::domain_options((int) $id);
            $name      = is_array($options) && ! empty($options['domain_name']) ? (string) $options['domain_name'] : (string) get_the_title($id);
            $domains[] = array($id, self::TYPES[$type], OfferIndex::key($name));
        }

        $config = array(
            'u' => self::endpoint_url(),
            'd' => $domains,
        );

        wp_enqueue_script(
            'dfs-track',
            DOMAIN_FOR_SALE_ASSETS . 'js/dfs-track' . Helpers::asset_suffix() . '.js',
            array(),
            DOMAIN_FOR_SALE_VERSION,
            array('in_footer' => true, 'strategy' => 'defer')
        );
        wp_add_inline_script('dfs-track', 'window.dfsTrackConfig=' . wp_json_encode($config) . ';', 'before');
    }

    /**
     * The endpoint on the host the page is being served from, so a mapped
     * hostname posts back to itself.
     *
     * @return string
     */
    private static function endpoint_url(): string
    {
        $url = rest_url(self::NS . self::ROUTE);

        if (null === HostnameMapping::current_mapping()) {
            return $url;
        }

        $ajax  = wp_parse_url(HostnameMapping::ajax_url());
        $parts = wp_parse_url($url);

        if (empty($ajax['host']) || empty($parts['path'])) {
            return $url;
        }

        return $ajax['scheme'] . '://' . $ajax['host'] . (isset($ajax['port']) ? ':' . $ajax['port'] : '') . $parts['path'] . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    /**
     * @return void
     */
    public static function register_route(): void
    {
        register_rest_route(self::NS, self::ROUTE, array(
            'methods'             => 'POST',
            'callback'            => array(__CLASS__, 'handle'),
            // Public by design; see the class docblock.
            'permission_callback' => '__return_true',
        ));
    }

    /**
     * Handle a tracking batch.
     *
     * Responds 204 to bots and excluded users, so they get nothing to probe.
     *
     * @param \WP_REST_Request $request Request.
     * @return \WP_REST_Response
     */
    public static function handle(\WP_REST_Request $request): \WP_REST_Response
    {
        $ignored = new \WP_REST_Response(null, 204);
        $body    = (string) $request->get_body();

        if ('' === $body || strlen($body) > self::MAX_BODY) {
            return new \WP_REST_Response(array('code' => 'dfs_bad_size'), 413);
        }

        if (! self::origin_allowed($request)) {
            return new \WP_REST_Response(array('code' => 'dfs_bad_origin'), 403);
        }

        $ua = (string) $request->get_header('user_agent');
        if (BotDetector::is_bot($ua)) {
            return $ignored;
        }

        if (self::viewer_excluded()) {
            return $ignored;
        }

        $data = json_decode($body, true, 4);
        if (! is_array($data) || ! isset($data['e']) || ! is_array($data['e']) || ! $data['e'] || count($data['e']) > self::MAX_EVENTS) {
            return new \WP_REST_Response(array('code' => 'dfs_bad_payload'), 400);
        }

        $events = array();
        foreach ($data['e'] as $event) {
            if (! is_array($event) || count($event) < 2 || ! is_string($event[0] ?? null) || ! is_numeric($event[1] ?? null)) {
                return new \WP_REST_Response(array('code' => 'dfs_bad_event'), 400);
            }
            $type = self::TYPES[$event[0]] ?? 0;
            $id   = (int) $event[1];
            $ago  = isset($event[2]) && is_numeric($event[2]) ? (int) $event[2] : 0;
            if (! $type || $id <= 0) {
                return new \WP_REST_Response(array('code' => 'dfs_bad_event'), 400);
            }
            // Event age in ms relative to the send, clamped to 0–6 h.
            $events[] = array($type, $id, max(0, min(6 * HOUR_IN_SECONDS, intdiv($ago, 1000))));
        }

        list($limit, $window) = Settings::track_limit();
        if (! RateLimiter::hit('track', Privacy::hash(Privacy::client_ip(), 'track'), (int) $limit, (int) $window)) {
            return new \WP_REST_Response(array('code' => 'dfs_rate_limited'), 429);
        }

        $valid = self::published_domains(array_unique(array_column($events, 1)));
        $events = array_values(array_filter($events, static function ($e) use ($valid) {
            return isset($valid[$e[1]]);
        }));
        if (! $events) {
            return $ignored;
        }

        $session = isset($data['s']) && is_string($data['s']) && preg_match('/^[A-Za-z0-9]{8,40}$/', $data['s'])
            ? Privacy::hash($data['s'], 'session', 16)
            : '';
        list($ref_host, $source) = self::classify_referrer(isset($data['r']) && is_string($data['r']) ? $data['r'] : '');

        self::insert($events, $source, $ref_host, $session);

        return $ignored;
    }

    /**
     * One multi-row INSERT for the whole batch.
     *
     * @param array  $events   [type, domain id, seconds ago].
     * @param int    $source   Source id.
     * @param string $ref_host Referrer host.
     * @param string $session  Session hash.
     * @return void
     */
    private static function insert(array $events, int $source, string $ref_host, string $session): void
    {
        global $wpdb;

        $now    = time();
        $values = array();
        foreach ($events as $e) {
            $values[] = $wpdb->prepare('(%s,%d,%d,%d,%s,%s)', gmdate('Y-m-d H:i:s', $now - $e[2]), $e[1], $e[0], $source, $ref_host, $session);
        }

        $table = Schema::table(Schema::EVENTS);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- every value is prepared above.
        $wpdb->query("INSERT INTO {$table} (occurred_at, domain_id, event_type, source, referrer_host, session_hash) VALUES " . implode(',', $values));
    }

    /**
     * Which of the ids are published domains or templates.
     *
     * A primary-key lookup on wp_posts, cached when an object cache exists.
     *
     * @param int[] $ids Ids.
     * @return array<int,true>
     */
    private static function published_domains(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (! $ids) {
            return array();
        }

        $key = 'pub_' . md5(implode(',', $ids));
        $hit = wp_using_ext_object_cache() ? wp_cache_get($key, 'dfs_track') : false;
        if (is_array($hit)) {
            return $hit;
        }

        global $wpdb;
        $in = implode(',', array_fill(0, count($ids), '%d'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $found = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID IN ({$in}) AND post_type IN ('domains','dfs_template') AND post_status = 'publish'", ...$ids));

        $valid = array_fill_keys(array_map('intval', (array) $found), true);
        if (wp_using_ext_object_cache()) {
            wp_cache_set($key, $valid, 'dfs_track', 10 * MINUTE_IN_SECONDS);
        }

        return $valid;
    }

    /**
     * Whether the request came from a page on this site.
     *
     * Browsers send Origin on a beacon POST (and Referer). Either must name
     * the site's own host or a mapped hostname. This only blocks cross-site
     * abuse from other people's pages; a script that forges headers is
     * handled by the bot filter and the rate limit.
     *
     * @param \WP_REST_Request $request Request.
     * @return bool
     */
    private static function origin_allowed(\WP_REST_Request $request): bool
    {
        $origin = (string) $request->get_header('origin');
        $source = '' !== $origin && 'null' !== $origin ? $origin : (string) $request->get_header('referer');
        $host   = strtolower((string) wp_parse_url($source, PHP_URL_HOST));

        if ('' === $host) {
            return false;
        }

        if ($host === self::own_host()) {
            return true;
        }

        return null !== HostnameMapping::get_mapping_by_hostname($host);
    }

    /**
     * @return string The site's own host, lower case.
     */
    private static function own_host(): string
    {
        return strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
    }

    /**
     * Server-side logged-in exclusion.
     *
     * REST treats a cookie-authenticated request without a nonce as logged
     * out, and a beacon cannot send a nonce, so the logged-in cookie is
     * validated directly. A visitor without that cookie costs nothing here.
     *
     * @return bool
     */
    private static function viewer_excluded(): bool
    {
        if (empty($_COOKIE[LOGGED_IN_COOKIE])) {
            return false;
        }

        $user_id = (int) wp_validate_auth_cookie('', 'logged_in');

        return Settings::user_excluded($user_id);
    }

    /**
     * Reduce a referrer to its host and classify it.
     *
     * Only the host is kept (no path or query), and only when it is a valid
     * hostname.
     *
     * @param string $referrer document.referrer.
     * @return array{0:string,1:int} [host, source id]
     */
    public static function classify_referrer(string $referrer): array
    {
        if ('' === $referrer) {
            return array('', self::SOURCES['direct']);
        }

        $host = strtolower((string) wp_parse_url(substr($referrer, 0, 2048), PHP_URL_HOST));
        if ('' === $host || strlen($host) > 100 || ! preg_match('/^[a-z0-9]([a-z0-9\-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)*$/', $host)) {
            return array('', self::SOURCES['unknown']);
        }

        if ($host === self::own_host()) {
            return array('', self::SOURCES['internal']);
        }

        $bare = preg_replace('/^(www\.|m\.)/', '', $host);
        $map  = (array) apply_filters('dfs_referrer_sources', array(
            'search'      => '~(^|\.)(google|bing|duckduckgo|yahoo|yandex|baidu|ecosia|startpage|qwant|brave|naver|seznam)\.~',
            'social'      => '~(^|\.)(t\.co|twitter\.com|x\.com|facebook\.com|fb\.com|instagram\.com|linkedin\.com|lnkd\.in|reddit\.com|news\.ycombinator\.com|youtube\.com|pinterest\.|tiktok\.com|threads\.net|mastodon\.|bsky\.app)~',
            'marketplace' => '~(^|\.)(afternic|sedo|dan|godaddy|namebio|dnforum|namepros|flippa|atom|squadhelp|sav|namecheap|undeveloped|efty|brandbucket|epik|dynadot|porkbun)\.~',
        ));

        foreach ($map as $source => $pattern) {
            if (isset(self::SOURCES[$source]) && @preg_match($pattern, $bare . '.')) {
                return array($host, self::SOURCES[$source]);
            }
        }

        return array($host, self::SOURCES['referral']);
    }
}
