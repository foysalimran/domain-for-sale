<?php

namespace ThemeAtelier\DomainForSale\Includes\Analytics;

use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Keeps analytics moving on sites where WP-Cron does not run.
 *
 * The 3.10.0 data migration and the five-minute aggregation are WP-Cron jobs.
 * With DISABLE_WP_CRON set and no system cron (or a host that blocks the
 * loopback request), neither ever runs: the dashboard stays empty and the old
 * view counts are never imported. Two fallbacks, both reusing
 * Aggregator::run(), which takes the shared analytics lock, so they can never
 * overlap with WP-Cron or WP-CLI:
 *
 * 1. Admin visits. On the plugin's screens and the WordPress Dashboard, when
 *    the migration is unfinished or the last aggregation is more than 15
 *    minutes old, one short batch runs after the page has been sent
 *    (shutdown), at most once a minute.
 * 2. "Finish now". When the migration has been unfinished for more than 15
 *    minutes, a notice on those screens offers to finish it straight away:
 *    the button calls POST dfs/v1/analytics/catch-up (dashboard capability)
 *    until the migration reports done.
 */
final class Fallback
{
    const ROUTE       = '/analytics/catch-up';
    const THROTTLE    = 'dfs_analytics_fallback';
    const STALE_AFTER = 15 * MINUTE_IN_SECONDS;
    const PAGE_BUDGET = 2;
    const REST_BUDGET = 8;

    /** @var bool */
    private static $queued = false;

    /**
     * @return void
     */
    public static function register(): void
    {
        add_action('current_screen', array(__CLASS__, 'on_screen'));
        add_action('rest_api_init', array(__CLASS__, 'register_route'));
    }

    /**
     * Screens where the fallback runs: the WordPress Dashboard and the
     * plugin's own pages (top level `domain-for-sale` and its submenus).
     *
     * @param \WP_Screen|null $screen Current screen.
     * @return bool
     */
    public static function is_plugin_screen($screen): bool
    {
        if (! is_object($screen) || ! isset($screen->id)) {
            return false;
        }
        $id = (string) $screen->id;
        return 'dashboard' === $id
            || 'toplevel_page_domain-for-sale' === $id
            || 0 === strpos($id, 'domain-for-sale_page_');
    }

    /**
     * Whether there is analytics work that cron should have done by now.
     *
     * @param array<string,mixed> $state    Migration::state().
     * @param int                 $last_run Aggregator::LAST_RUN (0 = never).
     * @param int                 $now      Current time.
     * @return bool
     */
    public static function needs_work(array $state, int $last_run, int $now): bool
    {
        if ('done' !== ($state['status'] ?? '')) {
            return true;
        }
        return $last_run <= 0 || ($now - $last_run) > self::STALE_AFTER;
    }

    /**
     * Whether to offer "Finish now": the migration has been running for more
     * than 15 minutes without finishing.
     *
     * @param array<string,mixed> $state Migration::state().
     * @param int                 $now   Current time.
     * @return bool
     */
    public static function migration_stuck(array $state, int $now): bool
    {
        if ('done' === ($state['status'] ?? '')) {
            return false;
        }
        $started = (int) ($state['started'] ?? 0);
        return $started > 0 && ($now - $started) > self::STALE_AFTER;
    }

    /**
     * Progress for the notice and the REST response.
     *
     * @param array<string,mixed> $state            Migration::state().
     * @param int                 $legacy_remaining Migration::legacy_remaining().
     * @return array{done:bool,steps_done:int,steps_total:int,legacy_remaining:int}
     */
    public static function progress(array $state, int $legacy_remaining): array
    {
        $steps = is_array($state['steps'] ?? null) ? $state['steps'] : array();
        return array(
            'done'             => 'done' === ($state['status'] ?? ''),
            'steps_done'       => count(array_filter($steps)),
            'steps_total'      => count($steps),
            'legacy_remaining' => max(0, $legacy_remaining),
        );
    }

    /**
     * @param \WP_Screen $screen Current screen.
     * @return void
     */
    public static function on_screen($screen): void
    {
        if (! self::is_plugin_screen($screen) || ! current_user_can(Helpers::domain_for_sale_dashboard_capability())) {
            return;
        }
        if (! Schema::is_current()) {
            return;
        }

        $state = Migration::state();
        $now   = time();

        if (self::migration_stuck($state, $now)) {
            // Registered late on purpose: the plugin's own screens remove
            // every admin_notices callback at admin_print_scripts (see
            // Admin\Assets::suppress_admin_notices()), and in_admin_header
            // runs after that, just before notices print.
            add_action('in_admin_header', array(__CLASS__, 'queue_notice'));
            add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue'));
        }

        if (self::$queued || ! self::needs_work($state, (int) get_option(Aggregator::LAST_RUN, 0), $now)) {
            return;
        }
        if (false !== get_transient(self::THROTTLE)) {
            return;
        }
        set_transient(self::THROTTLE, 1, MINUTE_IN_SECONDS);
        self::$queued = true;
        // Late, so the page (and anything else printed at shutdown) is done.
        add_action('shutdown', array(__CLASS__, 'run_on_shutdown'), 1000);
    }

    /**
     * @return void
     */
    public static function queue_notice(): void
    {
        add_action('admin_notices', array(__CLASS__, 'notice'));
    }

    /**
     * @return void
     */
    public static function run_on_shutdown(): void
    {
        Aggregator::run(self::PAGE_BUDGET);
    }

    /**
     * @return void
     */
    public static function register_route(): void
    {
        register_rest_route(Tracker::NS, self::ROUTE, array(
            'methods'             => 'POST',
            'callback'            => array(__CLASS__, 'rest_catch_up'),
            'permission_callback' => static function () {
                return current_user_can(Helpers::domain_for_sale_dashboard_capability());
            },
        ));
    }

    /**
     * One batch of the migration; the button calls it until `done` is true.
     *
     * @return \WP_REST_Response
     */
    public static function rest_catch_up()
    {
        $report = Aggregator::run(self::REST_BUDGET);
        $body   = self::progress(Migration::state(), Migration::legacy_remaining());

        $body['busy'] = isset($report['skipped']) && 'locked' === $report['skipped'];
        return new \WP_REST_Response($body, 200);
    }

    /**
     * @return void
     */
    public static function notice(): void
    {
        $p = self::progress(Migration::state(), Migration::legacy_remaining());
        ?>
        <div class="notice notice-warning" id="dfs-analytics-catch-up">
            <p>
                <strong><?php esc_html_e('Domain For Sale: the analytics update has not finished.', 'domain-for-sale'); ?></strong>
                <?php esc_html_e('It normally runs in the background with WP-Cron, which does not seem to be running on this site. You can finish it now; keep this page open until it is done.', 'domain-for-sale'); ?>
            </p>
            <p>
                <button type="button" class="button button-primary" data-dfs-catch-up><?php esc_html_e('Finish now', 'domain-for-sale'); ?></button>
                <span data-dfs-catch-up-status role="status" aria-live="polite">
                    <?php
                    echo esc_html(sprintf(
                        /* translators: 1: steps finished, 2: total steps, 3: number of old page views still to count. */
                        __('%1$d of %2$d steps done; %3$s old views still to count.', 'domain-for-sale'),
                        $p['steps_done'],
                        $p['steps_total'],
                        number_format_i18n($p['legacy_remaining'])
                    ));
                    ?>
                </span>
            </p>
        </div>
        <?php
    }

    /**
     * The button's script, attached to wp-api-fetch (which adds the REST
     * nonce in wp-admin).
     *
     * @return void
     */
    public static function enqueue(): void
    {
        wp_enqueue_script('wp-api-fetch');
        $i18n = array(
            'path'     => '/' . Tracker::NS . self::ROUTE,
            /* translators: 1: steps finished, 2: total steps, 3: number of old page views still to count. */
            'working'  => __('Working… %1$d of %2$d steps done; %3$s old views still to count.', 'domain-for-sale'),
            'waiting'  => __('Another update is running; waiting for it to finish…', 'domain-for-sale'),
            'done'     => __('Done. The dashboard is up to date.', 'domain-for-sale'),
            'failed'   => __('The update stopped with an error. Reload the page to try again; it carries on where it stopped.', 'domain-for-sale'),
        );
        $script = 'window.dfsCatchUp=' . wp_json_encode($i18n) . ';' . <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
    var box = document.getElementById('dfs-analytics-catch-up');
    if (!box || !window.wp || !wp.apiFetch) { return; }
    var btn = box.querySelector('[data-dfs-catch-up]');
    var out = box.querySelector('[data-dfs-catch-up-status]');
    var t = window.dfsCatchUp;
    function fmt(p) {
        return t.working.replace('%1$d', p.steps_done).replace('%2$d', p.steps_total)
            .replace('%3$s', Number(p.legacy_remaining).toLocaleString());
    }
    function step() {
        wp.apiFetch({ path: t.path, method: 'POST' }).then(function (p) {
            if (p.done) {
                out.textContent = t.done;
                box.className = 'notice notice-success';
                return;
            }
            out.textContent = p.busy ? t.waiting : fmt(p);
            setTimeout(step, p.busy ? 5000 : 250);
        }).catch(function () {
            out.textContent = t.failed;
            btn.disabled = false;
        });
    }
    btn.addEventListener('click', function () {
        btn.disabled = true;
        step();
    });
});
JS;
        wp_add_inline_script('wp-api-fetch', $script);
    }
}
