<?php

/**
 * Hostname → post mapping ("selling domain").
 *
 * Lets the admin point a real domain they own at a `dfs_domain` (or, during
 * the migration transition, a `dfs_template`) post, so visiting that domain
 * serves the post's landing page directly — no redirect, no separate
 * WordPress install. This is the same content-serving-proxy shape plugins
 * like "Domain Mapping System" use: the visitor's address bar keeps showing
 * the mapped domain while WordPress serves the mapped post underneath it.
 *
 * Stored in its own table rather than postmeta: a hostname has to be unique
 * across every domain and template on the whole site, which a per-post blob
 * cannot enforce, and a dedicated table with a UNIQUE key on `hostname` makes
 * the lookup on every front-end request a single indexed read.
 *
 * Routing is strictly additive and fails safe: an empty or errored lookup
 * falls straight through to WordPress's normal behaviour, and the site's own
 * configured domain is never intercepted regardless of what the table holds.
 *
 * @package domain-for-sale
 * @author  ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Includes;

if (! defined('ABSPATH')) {
    die;
}

class HostnameMapping
{
    /**
     * Set once the mapping table has been checked for on this site (3.10.1).
     */
    const TABLE_CHECK_OPTION = 'dfs_mapping_table_checked';

    /**
     * Whether maybe_create_table() has already run this request.
     *
     * @var bool
     */
    private static $table_ready = false;

    /**
     * The mapping the current request resolved to, or null when this request
     * is not being served through a mapped hostname. Set by route_request(),
     * read by the canonical-URL filters so they only act on a mapped request.
     *
     * @var array|null
     */
    private static $matched = null;

    /**
     * The post types a hostname may point at.
     *
     * Free scope: only what the plugin itself creates — a domain, and a
     * template during the pre-3.7.0 migration transition. Mapping a domain at
     * arbitrary site content (a page, a post, a listing, a third-party post
     * type) is a Domain For Sale Pro feature; Pro's own HostnameMapping class
     * overrides this method with the wider set rather than filtering this
     * one, since the two plugins never run at the same time — see
     * domain-for-sale.php's Pro-active check. Still filterable, for a site
     * owner who wants to adjust the Free scope on their own.
     *
     * @return string[]
     */
    public static function mappable_post_types(): array
    {
        return array_values(apply_filters(
            'domain_for_sale_hostname_mapping_post_types',
            array(DomainModel::POST_TYPE, DomainModel::TEMPLATE_POST_TYPE)
        ));
    }

    /**
     * The mapping table's name.
     *
     * @return string
     */
    private static function table_name(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'dfs_hostname_mappings';
    }

    /**
     * Create the mapping table if it does not exist yet. Idempotent and cheap
     * after the first call per request (dbDelta itself is safe to re-run, but
     * there is no reason to pay for it twice).
     *
     * @return void
     */
    public static function maybe_create_table(bool $force = false): void
    {
        if (self::$table_ready && ! $force) {
            return;
        }
        self::$table_ready = true;

        // Since 3.10.0 the shared schema version (Analytics\Schema) records
        // that the table is in place, so a normal request skips dbDelta()
        // instead of running DESCRIBE and SHOW INDEX on every page load.
        if (! $force && \ThemeAtelier\DomainForSale\Includes\Analytics\Schema::is_current()) {
            // One exception, checked once per site (3.10.1): on MySQL 5.6 and
            // MariaDB before 10.2 the table used to fail to create (a unique
            // index on VARCHAR(255) utf8mb4 is 1,020 bytes, over their 767-byte
            // limit), while the schema version was still recorded, so it was
            // never tried again and Domain Mapping silently did nothing. The
            // column is now VARCHAR(191); a site without the table gets it here.
            if (get_option(self::TABLE_CHECK_OPTION)) {
                return;
            }
            update_option(self::TABLE_CHECK_OPTION, '1', false);
            if (self::table_exists()) {
                return;
            }
        }

        global $wpdb;
        $table           = self::table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            hostname VARCHAR(191) NOT NULL,
            post_id BIGINT(20) UNSIGNED NOT NULL,
            post_type VARCHAR(32) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY hostname (hostname),
            KEY post_lookup (post_id, post_type)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * Whether the mapping table exists.
     *
     * @return bool
     */
    private static function table_exists(): bool
    {
        global $wpdb;
        $table = self::table_name();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
    }

    /**
     * Normalize a hostname for storage and comparison: lowercase, no scheme,
     * no path, no leading `www.`, no trailing dot — the same rule
     * DomainRegistry uses for a domain's own name, so "apex vs www" and
     * "typed with https://" never produce two different rows for one domain.
     *
     * @param string $hostname Raw hostname.
     * @return string '' when nothing usable is left.
     */
    public static function normalize(string $hostname): string
    {
        return DomainRegistry::normalize($hostname);
    }

    /**
     * Whether a normalized hostname is a plausible domain to map — has at
     * least one dot (so a bare label like "localhost" is rejected) and is
     * built from valid DNS label characters.
     *
     * @param string $host Already-normalized hostname.
     * @return bool
     */
    private static function is_valid_hostname(string $host): bool
    {
        // 191: the column (see maybe_create_table()); DNS allows 253, but no
        // domain anyone maps comes close, and a longer one would not fit.
        if ('' === $host || strlen($host) > 191) {
            return false;
        }

        return (bool) preg_match(
            '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i',
            $host
        );
    }

    /**
     * The message shown when a hostname is already mapped elsewhere.
     *
     * @return string
     */
    public static function duplicate_message(): string
    {
        return __('This hostname is already mapped to another listing.', 'domain-for-sale');
    }

    /**
     * Validate a hostname/post pair for storage. Shared by add_mapping() and
     * update_mapping() so the two can never accept different inputs.
     *
     * @param string $hostname  Raw hostname.
     * @param int    $post_id   Post id.
     * @param string $post_type Post type.
     * @return array|\WP_Error {host, post_id, post_type} on success.
     */
    private static function validate_mapping(string $hostname, int $post_id, string $post_type)
    {
        $host = self::normalize($hostname);

        if (! self::is_valid_hostname($host)) {
            return new \WP_Error('dfs_invalid_hostname', __('Enter a valid domain name.', 'domain-for-sale'));
        }

        if (! in_array($post_type, self::mappable_post_types(), true)) {
            return new \WP_Error('dfs_invalid_post_type', __('That post cannot be mapped.', 'domain-for-sale'));
        }

        if ($post_id <= 0 || get_post_type($post_id) !== $post_type) {
            return new \WP_Error('dfs_invalid_post', __('That post could not be found.', 'domain-for-sale'));
        }

        return array(
            'host'      => $host,
            'post_id'   => $post_id,
            'post_type' => $post_type,
        );
    }

    /**
     * Map a hostname to a post.
     *
     * @param string $hostname  Raw hostname.
     * @param int    $post_id   The post id to point at.
     * @param string $post_type The post's type — must match what $post_id actually is.
     * @return int|\WP_Error The new (or already-existing, matching) mapping id, or an error.
     */
    public static function add_mapping(string $hostname, int $post_id, string $post_type)
    {
        $valid = self::validate_mapping($hostname, $post_id, $post_type);
        if (is_wp_error($valid)) {
            return $valid;
        }
        $host = $valid['host'];

        self::maybe_create_table();

        $existing = self::get_mapping_by_hostname($host);
        if ($existing) {
            // Re-adding the same domain to the same post is a harmless no-op —
            // the admin UI can retry without first checking what is already
            // there. Any other post owning it is a real conflict.
            if ((int) $existing['post_id'] === $post_id && $existing['post_type'] === $post_type) {
                return (int) $existing['id'];
            }
            return new \WP_Error('dfs_hostname_taken', self::duplicate_message());
        }

        global $wpdb;

        $inserted = $wpdb->insert(
            self::table_name(),
            array(
                'hostname'   => $host,
                'post_id'    => $post_id,
                'post_type'  => $post_type,
                'created_at' => current_time('mysql'),
            ),
            array('%s', '%d', '%s', '%s')
        );

        if (false === $inserted) {
            return new \WP_Error('dfs_hostname_save_failed', __('Could not save the hostname mapping.', 'domain-for-sale'));
        }

        return (int) $wpdb->insert_id;
    }

    /**
     * Change an existing mapping's hostname and/or the post it points at, so
     * it can be corrected in place instead of removed and re-added.
     *
     * @param int    $id        Mapping row id.
     * @param string $hostname  Raw hostname.
     * @param int    $post_id   The post id to point at.
     * @param string $post_type The post's type.
     * @return int|\WP_Error The mapping id, or an error.
     */
    public static function update_mapping(int $id, string $hostname, int $post_id, string $post_type)
    {
        if ($id <= 0) {
            return new \WP_Error('dfs_invalid_mapping', __('That mapping could not be found.', 'domain-for-sale'));
        }

        $valid = self::validate_mapping($hostname, $post_id, $post_type);
        if (is_wp_error($valid)) {
            return $valid;
        }
        $host = $valid['host'];

        self::maybe_create_table();

        // A hostname must still be unique — but not against its own row, which
        // is the one case an otherwise-unrelated change would reject as a
        // conflict with itself.
        $existing = self::get_mapping_by_hostname($host);
        if ($existing && (int) $existing['id'] !== $id) {
            return new \WP_Error('dfs_hostname_taken', self::duplicate_message());
        }

        global $wpdb;

        $updated = $wpdb->update(
            self::table_name(),
            array(
                'hostname'  => $host,
                'post_id'   => $post_id,
                'post_type' => $post_type,
            ),
            array('id' => $id),
            array('%s', '%d', '%s'),
            array('%d')
        );

        if (false === $updated) {
            return new \WP_Error('dfs_hostname_save_failed', __('Could not save the hostname mapping.', 'domain-for-sale'));
        }

        return $id;
    }

    /**
     * Remove a mapping by its row id.
     *
     * @param int $id Mapping row id.
     * @return bool
     */
    public static function remove_mapping(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        self::maybe_create_table();

        global $wpdb;
        $deleted = $wpdb->delete(self::table_name(), array('id' => $id), array('%d'));

        return false !== $deleted && $deleted > 0;
    }

    /**
     * The mapping for a hostname, or null when none exists.
     *
     * @param string $hostname Raw hostname.
     * @return array|null {id, hostname, post_id, post_type, created_at}
     */
    public static function get_mapping_by_hostname(string $hostname): ?array
    {
        $host = self::normalize($hostname);
        if ('' === $host) {
            return null;
        }

        self::maybe_create_table();

        global $wpdb;
        $row = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM ' . self::table_name() . ' WHERE hostname = %s', $host),
            ARRAY_A
        );

        return $row ?: null;
    }

    /**
     * One mapping by its row id.
     *
     * @param int $id Mapping row id.
     * @return array|null {id, hostname, post_id, post_type, created_at}
     */
    public static function get_mapping_by_id(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        self::maybe_create_table();

        global $wpdb;
        $row = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM ' . self::table_name() . ' WHERE id = %d', $id),
            ARRAY_A
        );

        return $row ?: null;
    }

    /**
     * Every hostname mapped to one post.
     *
     * @param int    $post_id   Post id.
     * @param string $post_type Optional. Narrows the match — a domain and a
     *                          template can share an id only in the sense that
     *                          ids aren't type-scoped in WordPress, so this
     *                          guards against a coincidental collision.
     * @return array<int,array>
     */
    public static function get_mappings_for_post(int $post_id, string $post_type = ''): array
    {
        if ($post_id <= 0) {
            return array();
        }

        self::maybe_create_table();

        global $wpdb;
        $sql    = 'SELECT * FROM ' . self::table_name() . ' WHERE post_id = %d';
        $params = array($post_id);

        if ('' !== $post_type) {
            $sql     .= ' AND post_type = %s';
            $params[] = $post_type;
        }

        $sql .= ' ORDER BY created_at ASC';

        $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);

        return $rows ?: array();
    }

    /**
     * A page of every mapping on the site, for the admin's site-wide list.
     *
     * @param array $args {
     *     @type string $search   Filter hostnames containing this substring.
     *     @type int    $page     1-based page number.
     *     @type int    $per_page Rows per page.
     * }
     * @return array{items:array<int,array>,total:int}
     */
    public static function all_mappings(array $args = array()): array
    {
        self::maybe_create_table();

        global $wpdb;

        $search   = isset($args['search']) ? trim((string) $args['search']) : '';
        $per_page = isset($args['per_page']) ? max(1, min(200, (int) $args['per_page'])) : 20;
        $page     = isset($args['page']) ? max(1, (int) $args['page']) : 1;
        $offset   = ($page - 1) * $per_page;
        $table    = self::table_name();

        $where  = '';
        $params = array();
        if ('' !== $search) {
            $where    = ' WHERE hostname LIKE %s';
            $params[] = '%' . $wpdb->esc_like($search) . '%';
        }

        $count_sql = "SELECT COUNT(*) FROM {$table}{$where}";
        $total     = (int) ($params
            ? $wpdb->get_var($wpdb->prepare($count_sql, $params))
            : $wpdb->get_var($count_sql));

        $sql  = "SELECT * FROM {$table}{$where} ORDER BY created_at DESC LIMIT %d OFFSET %d";
        $rows = $wpdb->get_results(
            $wpdb->prepare($sql, array_merge($params, array($per_page, $offset))),
            ARRAY_A
        );

        return array(
            'items' => $rows ?: array(),
            'total' => $total,
        );
    }

    /**
     * A lightweight "does this hostname currently resolve to this server?"
     * check — a plain HTTP request to the hostname's root. Not a DNS lookup:
     * a request that reaches *some* web server and gets any response at all
     * is enough to call it "Live" for the admin's status badge, since the
     * actual proof that matters is "traffic sent here arrives here", which a
     * successful HTTP round-trip already demonstrates. TLS is not required at
     * this stage — the seller may not have provisioned a certificate for the
     * new domain yet — so the probe deliberately uses plain HTTP.
     *
     * @param string $hostname Raw hostname.
     * @return bool
     */
    public static function check_live(string $hostname): bool
    {
        $host = self::normalize($hostname);
        if ('' === $host) {
            return false;
        }

        $response = wp_remote_get(
            'http://' . $host . '/',
            array(
                'timeout'     => 5,
                'redirection' => 3,
                'sslverify'   => false,
            )
        );

        if (is_wp_error($response)) {
            return false;
        }

        $code = (int) wp_remote_retrieve_response_code($response);

        return $code > 0 && $code < 500;
    }

    /**
     * Every mapped hostname, as origins WordPress will accept cross-origin
     * requests from.
     *
     * The same-origin `ajax_url()` above is the primary fix, and on a normal
     * setup it is the only one that matters. This is the safety net for hosts
     * that serve the mapped hostname's front end but will not answer
     * `/wp-admin/*` on anything but the primary domain (some managed hosts and
     * CDN configurations redirect or 403 it). There the form falls back to
     * reaching admin-ajax on the primary domain, and core's own
     * send_origin_headers() will only allow that if the mapped domain is a
     * known origin — which is what this adds.
     *
     * Only hostnames the site owner themselves mapped are added, so this never
     * opens admin-ajax to an arbitrary origin.
     *
     * @param string[] $origins Origins core already allows.
     * @return string[]
     */
    public static function filter_allowed_origins($origins): array
    {
        $origins = is_array($origins) ? $origins : array();

        self::maybe_create_table();

        global $wpdb;
        $hosts = $wpdb->get_col('SELECT hostname FROM ' . self::table_name());

        if (! $hosts) {
            return $origins;
        }

        foreach ($hosts as $host) {
            $host = self::normalize((string) $host);
            if ('' === $host) {
                continue;
            }

            // Both schemes and the `www.` form: mappings are stored normalized
            // (apex, no scheme), but the browser sends whichever the visitor
            // actually loaded, and an Origin is matched as an exact string.
            foreach (array('http://', 'https://') as $scheme) {
                $origins[] = $scheme . $host;
                $origins[] = $scheme . 'www.' . $host;
            }
        }

        return array_values(array_unique($origins));
    }

    /**
     * The admin-ajax endpoint the front-end should post to on this request.
     *
     * admin_url() always names the site's own configured domain. On a page
     * served through a mapped hostname that made the offer form post
     * cross-origin: the browser sent it to the primary domain with an
     * `Origin` of the mapped one, admin-ajax.php answered without any CORS
     * header, and the browser discarded the response — surfacing as the
     * empty "Error" dialog with no message, since jQuery's `errorThrown` is
     * empty for a blocked request.
     *
     * The same WordPress install already answers on the mapped hostname —
     * that is what serves the mapped page in the first place — so posting to
     * the host the visitor is actually on keeps the request same-origin and
     * it behaves exactly as it does on the primary domain. Nonces are not
     * host-scoped, so the nonce minted on the mapped page still verifies.
     *
     * The raw Host header is used rather than the stored (normalized)
     * hostname on purpose: a visitor on `www.example.com` mapped through the
     * apex row must post back to `www.example.com`, or the request is
     * cross-origin again.
     *
     * @return string
     */
    public static function ajax_url(): string
    {
        $url = admin_url('admin-ajax.php');

        if (null === self::$matched) {
            return $url;
        }

        // Routing input only — reduced to hostname characters and used to
        // build a URL for the same request's own host, never stored or echoed
        // unescaped.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $raw = isset($_SERVER['HTTP_HOST']) ? (string) wp_unslash($_SERVER['HTTP_HOST']) : '';
        $raw = strtolower((string) preg_replace('/[^A-Za-z0-9.\-:]/', '', $raw));

        if ('' === $raw) {
            return $url;
        }

        $parts = wp_parse_url($url);
        $path  = isset($parts['path']) ? $parts['path'] : '/wp-admin/admin-ajax.php';

        // The endpoint has to be on the same scheme the page itself is on, or
        // the request stops being same-origin again. is_ssl() alone is not
        // enough behind a TLS-terminating proxy or CDN (Cloudflare, a load
        // balancer), where PHP sees a plain HTTP request and only the
        // forwarded header records that the visitor is on HTTPS — getting
        // this wrong on an HTTPS page produces a mixed-content block instead
        // of a CORS one.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $forwarded = isset($_SERVER['HTTP_X_FORWARDED_PROTO'])
            ? strtolower((string) wp_unslash($_SERVER['HTTP_X_FORWARDED_PROTO']))
            : '';

        $scheme = (is_ssl() || 0 === strpos($forwarded, 'https')) ? 'https' : 'http';

        return $scheme . '://' . $raw . $path;
    }

    /**
     * The mapping the current request is being served through, or null.
     *
     * Read by the canonical-URL filters so they only rewrite the canonical on
     * a request this class actually rerouted — every other request (including
     * the primary domain) is left untouched.
     *
     * @return array|null
     */
    public static function current_mapping(): ?array
    {
        return self::$matched;
    }

    /**
     * The current request's Host header, normalized.
     *
     * @return string
     */
    private static function current_host(): string
    {
        // Read-only routing input (no state change); the value is normalized
        // and only ever used as a lookup key or compared with in_array-style
        // equality, never echoed or used in a query without $wpdb->prepare().
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $host = isset($_SERVER['HTTP_HOST']) ? (string) wp_unslash($_SERVER['HTTP_HOST']) : '';

        return self::normalize($host);
    }

    /**
     * Reroute the current request to its mapped post when the incoming Host
     * header names a mapped hostname.
     *
     * Hooked on `parse_request` at a very late priority so it runs after
     * every other query-var mutation (including dfs_route_domain_slug()) and
     * unconditionally wins: a mapped hostname always serves its mapped post,
     * whatever path was requested, matching the "content-serving proxy"
     * contract — no redirect, no dependence on which slug the visitor typed.
     *
     * Fails silently and completely on anything but an exact, published match
     * — an empty table, an unknown host, a trashed or type-mismatched post all
     * fall straight through to WordPress's normal routing, so a broken or
     * empty mapping table can never take the primary domain down with it.
     *
     * @param \WP $wp The main WP request object.
     * @return void
     */
    public static function route_request($wp): void
    {
        // parse_request only ever fires for the front-end main query; this is
        // a defensive no-op guard, not load-bearing.
        if (is_admin()) {
            return;
        }

        $host = self::current_host();
        if ('' === $host) {
            return;
        }

        // Never intercept the site's own configured domain, however the
        // mapping table looks — this is what keeps the feature strictly
        // additive to normal WordPress behaviour on the primary domain.
        $home_host = self::normalize((string) wp_parse_url(home_url(), PHP_URL_HOST));
        if ('' !== $home_host && $host === $home_host) {
            return;
        }

        $mapping = self::get_mapping_by_hostname($host);
        if (! $mapping) {
            return;
        }

        $post_id   = (int) $mapping['post_id'];
        $post_type = (string) $mapping['post_type'];

        if ($post_id <= 0 || get_post_type($post_id) !== $post_type) {
            return;
        }

        if ('publish' !== get_post_status($post_id)) {
            return;
        }

        self::$matched = $mapping;

        // Replace the query vars entirely rather than merge: whatever path was
        // requested (typically the root, but a mapped domain visited at any
        // path renders the same mapped post — there is nothing else on it),
        // the mapped post is the only thing this request resolves to.
        $wp->query_vars = array(
            'p'         => $post_id,
            'post_type' => $post_type,
        );
    }

    /**
     * Stop WordPress's canonical-redirect logic from bouncing a mapped
     * request back to the post's own (non-mapped) permalink.
     *
     * @param string|false $redirect_url  The canonical URL WordPress wants to redirect to.
     * @param string       $requested_url The originally requested URL.
     * @return string|false
     */
    public static function bypass_canonical_redirect($redirect_url, $requested_url)
    {
        if (null !== self::$matched) {
            return false;
        }

        return $redirect_url;
    }

    /**
     * Point the canonical URL at the mapped hostname instead of the post's
     * own slug-based URL, on a mapped request only.
     *
     * @param string   $canonical_url The canonical URL WordPress computed.
     * @param \WP_Post $post          The queried post.
     * @return string
     */
    public static function filter_canonical_url($canonical_url, $post)
    {
        if (null === self::$matched) {
            return $canonical_url;
        }

        return self::mapped_canonical();
    }

    /**
     * Same rewrite as filter_canonical_url(), for SEO plugins that compute
     * their own canonical rather than reading WordPress's. Registered against
     * both Yoast's and Rank Math's canonical filters; each calls back with the
     * canonical as the first argument regardless of what else it passes, so
     * one implementation serves both.
     *
     * @param string $canonical The SEO plugin's computed canonical.
     * @return string
     */
    public static function filter_seo_canonical($canonical)
    {
        if (null === self::$matched) {
            return $canonical;
        }

        return self::mapped_canonical();
    }

    /**
     * The canonical URL for the current mapped request: the mapped hostname's
     * own root. Always the root, never the requested path — a mapped domain
     * has exactly one page, whatever path a visitor lands on.
     *
     * @return string
     */
    private static function mapped_canonical(): string
    {
        $scheme = is_ssl() ? 'https' : 'http';

        return $scheme . '://' . self::$matched['hostname'] . '/';
    }
}
