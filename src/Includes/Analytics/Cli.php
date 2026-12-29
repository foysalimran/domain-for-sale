<?php

namespace ThemeAtelier\DomainForSale\Includes\Analytics;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Inspect and run the analytics jobs.
 *
 * ## EXAMPLES
 *
 *     wp dfs-analytics status
 *     wp dfs-analytics migrate
 *     wp dfs-analytics aggregate
 *     wp dfs-analytics cleanup
 */
class Cli
{
    /**
     * Schema, migration and table status.
     *
     * [--format=<format>]
     * : table or json. Default table.
     *
     * @param array $args  Positional.
     * @param array $assoc Associative.
     * @return void
     */
    public function status($args, $assoc)
    {
        global $wpdb;

        $state = Migration::state();
        $rows  = array(
            array('item' => 'schema version', 'value' => (string) get_option(Schema::OPTION, '(none)') . ' (code ' . Schema::VERSION . ')'),
            array('item' => 'migration status', 'value' => $state['status']),
            array('item' => 'offers backfilled', 'value' => (string) $state['offers_done']),
            array('item' => 'offer index ready', 'value' => OfferIndex::ready() ? 'yes' : 'no'),
            array('item' => 'legacy views imported', 'value' => (string) $state['legacy_rows'] . ' (remaining ' . Migration::legacy_remaining() . ')'),
            array('item' => 'aggregated through', 'value' => (string) get_option(Aggregator::DONE_OPTION, '(never)')),
            array('item' => 'retention days', 'value' => (string) Settings::retention_days()),
            array('item' => 'exclude editors', 'value' => Settings::exclude_editors() ? 'yes' : 'no'),
            array('item' => 'errors logged', 'value' => (string) count($state['errors'])),
        );

        foreach (array(Schema::EVENTS, Schema::DAILY, Schema::SITE, Schema::HOURLY, Schema::RATE, Schema::OFFERS, Schema::VIEWS) as $t) {
            $count = Schema::exists($t) ? (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Schema::table($t)) : 'missing';
            $rows[] = array('item' => 'rows ' . $t, 'value' => (string) $count);
        }

        foreach (array(Aggregator::HOOK, Aggregator::CLEANUP_HOOK, Migration::TICK_HOOK) as $hook) {
            $next   = wp_next_scheduled($hook);
            $rows[] = array('item' => 'cron ' . $hook, 'value' => $next ? gmdate('Y-m-d H:i:s', $next) . ' UTC' : 'not scheduled');
        }

        \WP_CLI\Utils\format_items($assoc['format'] ?? 'table', $rows, array('item', 'value'));

        foreach ($state['errors'] as $e) {
            \WP_CLI::warning(gmdate('Y-m-d H:i:s', (int) $e['time']) . " [{$e['step']}] {$e['message']}");
        }
    }

    /**
     * Install the schema if needed and run the data migration to completion.
     *
     * @return void
     */
    public function migrate()
    {
        Schema::maybe_upgrade();
        if (! Schema::is_current()) {
            \WP_CLI::error('Schema could not be installed. See `wp dfs-analytics status`.');
        }
        Migration::start();

        $i = 0;
        do {
            $state = Migration::tick(30);
            \WP_CLI::log(sprintf('  pass %d: offers %d, legacy views %d, status %s', ++$i, $state['offers_done'], $state['legacy_rows'], $state['status']));
        } while ('done' !== $state['status'] && $i < 500);

        'done' === $state['status'] ? \WP_CLI::success('Migration complete.') : \WP_CLI::error('Migration did not finish.');
    }

    /**
     * Rebuild summaries for every day that can still change.
     *
     * [--days=<n>]
     * : Also rebuild the last n days, even ones already final.
     *
     * @param array $args  Positional.
     * @param array $assoc Associative.
     * @return void
     */
    public function aggregate($args, $assoc)
    {
        if (! empty($assoc['days'])) {
            $from = (new \DateTimeImmutable('today', wp_timezone()))->modify('-' . (int) $assoc['days'] . ' days');
            update_option(Aggregator::DONE_OPTION, $from->modify('-1 day')->format('Y-m-d'), false);
        }

        $i = 0;
        do {
            $t      = microtime(true);
            $report = Aggregator::run(60);
            \WP_CLI::log(sprintf('  run %d: %s in %.1f ms', ++$i, wp_json_encode($report), (microtime(true) - $t) * 1000));
        } while (empty($report['skipped']) && empty($report['complete']) && $i < 50);

        \WP_CLI::success('Aggregated through ' . get_option(Aggregator::DONE_OPTION, '(nothing yet)') . '.');
    }

    /**
     * Delete raw events past the retention period.
     *
     * @return void
     */
    public function cleanup()
    {
        $i = 0;
        do {
            $t      = microtime(true);
            $report = Aggregator::cleanup(60);
            \WP_CLI::log(sprintf('  run %d: %s in %.1f ms', ++$i, wp_json_encode($report), (microtime(true) - $t) * 1000));
        } while (empty($report['skipped']) && empty($report['complete']) && $i < 200);

        \WP_CLI::success('Cleanup finished.');
    }
}
