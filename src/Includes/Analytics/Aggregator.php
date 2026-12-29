<?php

namespace ThemeAtelier\DomainForSale\Includes\Analytics;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Background jobs: daily summaries and raw-event retention.
 *
 * **Aggregation** (every 5 minutes) rebuilds the summary rows for each day
 * that can still change: every day after `dfs_agg_done_through`, plus
 * yesterday and today. A day is rebuilt from scratch from an index range of
 * raw events (delete that day's rows, then INSERT … SELECT … GROUP BY) inside
 * one transaction. That makes it idempotent: running it twice, or after a
 * crash, gives the same numbers, and nothing is ever counted twice. Imported
 * pre-3.10 views (`legacy_view`) are never touched by a rebuild.
 *
 * **Cleanup** (daily) deletes raw events older than the retention period in
 * batches of 2,000 rows by `occurred_at`. It never deletes a day that has not
 * been summarised, never touches summaries or offers, and re-queues itself
 * when it runs out of time, so an interrupted cleanup simply continues.
 *
 * Both jobs share one lock, so they never overlap each other or the migration.
 */
class Aggregator
{
    const HOOK         = 'dfs_analytics_aggregate';
    const CLEANUP_HOOK = 'dfs_analytics_cleanup';
    const INTERVAL     = 'dfs_five_minutes';
    const DONE_OPTION  = 'dfs_agg_done_through';
    const LAST_RUN     = 'dfs_agg_last_run';

    const DELETE_BATCH = 2000;
    const HOURLY_KEEP  = 100;

    /**
     * @return void
     */
    public static function register(): void
    {
        add_filter('cron_schedules', array(__CLASS__, 'schedules'));
        add_action(self::HOOK, array(__CLASS__, 'cron_run'));
        add_action(self::CLEANUP_HOOK, array(__CLASS__, 'cron_cleanup'));
        add_action(Migration::TICK_HOOK, array(__CLASS__, 'cron_migrate'));
        add_action('admin_init', array(__CLASS__, 'ensure_scheduled'));
    }

    /**
     * @param array $schedules Cron schedules.
     * @return array
     */
    public static function schedules($schedules): array
    {
        $schedules = is_array($schedules) ? $schedules : array();
        // Five minutes keeps new views on the dashboard close to real time; a
        // run only rebuilds yesterday and today (tens of milliseconds).
        $schedules[self::INTERVAL] = array(
            'interval' => 5 * MINUTE_IN_SECONDS,
            'display'  => __('Every 5 minutes (Domain For Sale analytics)', 'domain-for-sale'),
        );
        return $schedules;
    }

    /**
     * Schedule both jobs if they are missing. Runs in wp-admin and on
     * activation, never on the front end.
     *
     * @return void
     */
    public static function ensure_scheduled(): void
    {
        // An event scheduled with an older interval is moved to the current one.
        if (wp_next_scheduled(self::HOOK) && wp_get_schedule(self::HOOK) !== self::INTERVAL) {
            wp_clear_scheduled_hook(self::HOOK);
        }
        if (! wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(time() + MINUTE_IN_SECONDS, self::INTERVAL, self::HOOK);
        }
        if (! wp_next_scheduled(self::CLEANUP_HOOK)) {
            $tomorrow = new \DateTime('tomorrow 03:15', wp_timezone());
            wp_schedule_event($tomorrow->getTimestamp(), 'daily', self::CLEANUP_HOOK);
        }
        $state = Migration::state();
        if ('done' !== $state['status'] && Schema::is_current() && ! wp_next_scheduled(Migration::TICK_HOOK)) {
            wp_schedule_single_event(time() + 5, Migration::TICK_HOOK);
        }
    }

    /**
     * Remove every scheduled analytics job (uninstall).
     *
     * @return void
     */
    public static function unschedule(): void
    {
        foreach (array(self::HOOK, self::CLEANUP_HOOK, Migration::TICK_HOOK) as $hook) {
            wp_clear_scheduled_hook($hook);
        }
    }

    /** @return void */
    public static function cron_run(): void
    {
        self::run();
    }

    /** @return void */
    public static function cron_cleanup(): void
    {
        self::cleanup();
    }

    /** @return void */
    public static function cron_migrate(): void
    {
        Migration::tick();
    }

    /**
     * Aggregate everything that can still change.
     *
     * @param int $budget Seconds to spend.
     * @return array<string,mixed> Report.
     */
    public static function run(int $budget = 25): array
    {
        if (! Schema::is_current()) {
            return array('skipped' => 'schema');
        }
        if (! Lock::acquire('analytics')) {
            return array('skipped' => 'locked');
        }

        $deadline = microtime(true) + max(1, $budget);
        $report   = array('days' => 0, 'rows' => 0, 'legacy' => 0, 'offers' => 0, 'complete' => true);

        try {
            $state = Migration::state();
            if ('done' !== $state['status']) {
                Migration::tick((int) max(1, $budget / 2), true);
            } else {
                // New rows an older copy of the plugin may still be writing.
                $report['legacy'] = Migration::import_legacy_views($deadline);
                $report['offers'] = Migration::catch_up_offers();
            }

            $tz        = wp_timezone();
            $today     = new \DateTimeImmutable('today', $tz);
            $yesterday = $today->modify('-1 day');
            $done      = (string) get_option(self::DONE_OPTION, '');
            $start     = '' !== $done ? (new \DateTimeImmutable($done, $tz))->modify('+1 day') : self::first_event_day();

            if (null === $start || $start > $yesterday) {
                $start = $yesterday;
            }

            for ($day = $start; $day <= $today; $day = $day->modify('+1 day')) {
                if (microtime(true) >= $deadline) {
                    $report['complete'] = false;
                    break;
                }

                $rows = self::rebuild_day($day);
                if ($rows < 0) {
                    $report['complete'] = false;
                    break;
                }

                $report['days']++;
                $report['rows'] += $rows;

                // Days before yesterday cannot receive new events any more.
                if ($day < $yesterday) {
                    update_option(self::DONE_OPTION, $day->format('Y-m-d'), false);
                }
            }

            Stats::bump_version();
            update_option(self::LAST_RUN, time(), false);

            if (! $report['complete'] && ! wp_next_scheduled(self::HOOK, array('catchup'))) {
                wp_schedule_single_event(time() + MINUTE_IN_SECONDS, self::HOOK, array('catchup'));
            }

            return $report;
        } finally {
            Lock::release('analytics');
        }
    }

    /**
     * Local date of the oldest raw event, or null when there are none.
     *
     * @return \DateTimeImmutable|null
     */
    private static function first_event_day(): ?\DateTimeImmutable
    {
        global $wpdb;
        $table = Schema::table(Schema::EVENTS);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $min = $wpdb->get_var("SELECT MIN(occurred_at) FROM {$table}");
        if (! $min) {
            return null;
        }

        $utc = new \DateTimeImmutable($min, new \DateTimeZone('UTC'));
        return $utc->setTimezone(wp_timezone())->setTime(0, 0);
    }

    /**
     * Rebuild one local day's daily and hourly rows from raw events.
     *
     * @param \DateTimeImmutable $day Local midnight.
     * @return int Summary rows written, -1 on error (rolled back).
     */
    public static function rebuild_day(\DateTimeImmutable $day): int
    {
        global $wpdb;

        $events = Schema::table(Schema::EVENTS);
        $daily  = Schema::table(Schema::DAILY);
        $hourly = Schema::table(Schema::HOURLY);
        $legacy = Tracker::LEGACY_VIEW;

        $date   = $day->format('Y-m-d');
        $utc    = new \DateTimeZone('UTC');
        $from   = $day->setTimezone($utc)->format('Y-m-d H:i:s');
        $to     = $day->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');
        $offset = $day->modify('+12 hours')->getOffset();
        $h_from = $date . ' 00:00:00';
        $h_to   = $day->modify('+1 day')->format('Y-m-d') . ' 00:00:00';

        $wpdb->query('START TRANSACTION');

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $ok = false !== $wpdb->query($wpdb->prepare("DELETE FROM {$daily} WHERE stat_date = %s AND event_type <> %d", $date, $legacy));
        $n  = $ok ? $wpdb->query($wpdb->prepare(
            "INSERT INTO {$daily} (stat_date, domain_id, event_type, cnt)
             SELECT %s, domain_id, event_type, COUNT(*) FROM {$events}
             WHERE occurred_at >= %s AND occurred_at < %s GROUP BY domain_id, event_type",
            $date,
            $from,
            $to
        )) : false;
        $ok = $ok && false !== $n
            && false !== $wpdb->query($wpdb->prepare("DELETE FROM {$hourly} WHERE stat_hour >= %s AND stat_hour < %s AND event_type <> %d", $h_from, $h_to, $legacy))
            && false !== $wpdb->query($wpdb->prepare(
                "INSERT INTO {$hourly} (stat_hour, event_type, cnt)
                 SELECT DATE_FORMAT(occurred_at + INTERVAL %d SECOND, '%%Y-%%m-%%d %%H:00:00') AS h, event_type, COUNT(*) FROM {$events}
                 WHERE occurred_at >= %s AND occurred_at < %s GROUP BY h, event_type",
                $offset,
                $from,
                $to
            ));
        // phpcs:enable

        $ok = $ok && self::refresh_site(array($date));

        if (! $ok) {
            $error = $wpdb->last_error;
            $wpdb->query('ROLLBACK');
            Migration::log_error('aggregate', $date . ': ' . $error);
            return -1;
        }

        $wpdb->query('COMMIT');

        return (int) $n;
    }

    /**
     * Recompute the site-wide rows for some dates from the daily table.
     *
     * Rows are replaced, not added to, so refreshing a date twice is harmless.
     * Runs inside the caller's transaction.
     *
     * @param string[] $dates Y-m-d dates.
     * @return bool
     */
    public static function refresh_site(array $dates): bool
    {
        global $wpdb;

        $dates = array_values(array_unique(array_filter(array_map('strval', $dates))));
        if (! $dates) {
            return true;
        }

        $site  = Schema::table(Schema::SITE);
        $daily = Schema::table(Schema::DAILY);
        $in    = implode(',', array_fill(0, count($dates), '%s'));

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return false !== $wpdb->query($wpdb->prepare("DELETE FROM {$site} WHERE stat_date IN ({$in})", ...$dates))
            && false !== $wpdb->query($wpdb->prepare(
                "INSERT INTO {$site} (stat_date, event_type, cnt)
                 SELECT stat_date, event_type, SUM(cnt) FROM {$daily} WHERE stat_date IN ({$in}) GROUP BY stat_date, event_type",
                ...$dates
            ));
        // phpcs:enable
    }

    /**
     * Delete raw events past retention, plus expired hourly rows and
     * rate-limit windows.
     *
     * @param int $budget Seconds to spend.
     * @return array<string,mixed> Report.
     */
    public static function cleanup(int $budget = 20): array
    {
        if (! Schema::is_current()) {
            return array('skipped' => 'schema');
        }
        if (! Lock::acquire('analytics')) {
            // Something else is running; try again shortly.
            wp_schedule_single_event(time() + 5 * MINUTE_IN_SECONDS, self::CLEANUP_HOOK);
            return array('skipped' => 'locked');
        }

        global $wpdb;
        $deadline = microtime(true) + max(1, $budget);
        $report   = array('events' => 0, 'hourly' => 0, 'rate' => 0, 'cutoff' => '', 'complete' => true);

        try {
            $tz        = wp_timezone();
            $retention = Settings::retention_days();
            $cutoff    = new \DateTimeImmutable('today', $tz);
            $cutoff    = $cutoff->modify('-' . $retention . ' days');

            // Never delete a day that has not been summarised yet.
            $done = (string) get_option(self::DONE_OPTION, '');
            if ('' === $done) {
                $report['cutoff'] = 'nothing summarised yet';
                return $report;
            }
            $safe = (new \DateTimeImmutable($done, $tz))->modify('+1 day');
            if ($safe < $cutoff) {
                $cutoff = $safe;
            }

            $utc_cutoff       = $cutoff->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $report['cutoff'] = $cutoff->format('Y-m-d');
            $events           = Schema::table(Schema::EVENTS);

            do {
                // Each batch is its own short statement on the occurred_at
                // index, so no long lock is ever held on the table.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $n = (int) $wpdb->query($wpdb->prepare("DELETE FROM {$events} WHERE occurred_at < %s ORDER BY occurred_at LIMIT %d", $utc_cutoff, self::DELETE_BATCH));
                $report['events'] += $n;
            } while (self::DELETE_BATCH === $n && microtime(true) < $deadline);

            if (self::DELETE_BATCH === $n) {
                $report['complete'] = false;
            }

            // The hourly table only feeds the Today / Yesterday charts.
            $keep  = max($retention, self::HOURLY_KEEP);
            $h_cut = (new \DateTimeImmutable('today', $tz))->modify('-' . $keep . ' days')->format('Y-m-d H:i:s');
            $table = Schema::table(Schema::HOURLY);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $report['hourly'] = (int) $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE stat_hour < %s LIMIT 20000", $h_cut));

            $report['rate'] = RateLimiter::purge();

            if (! $report['complete']) {
                wp_schedule_single_event(time() + MINUTE_IN_SECONDS, self::CLEANUP_HOOK);
            }

            return $report;
        } finally {
            Lock::release('analytics');
        }
    }
}
