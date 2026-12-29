<?php

namespace ThemeAtelier\DomainForSale\Includes\Analytics;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * The 3.10.0 data migration, run in small background batches.
 *
 * Three steps, each resumable and safe to repeat:
 *
 * 1. **Offers.** Fill `domain_key`, `email_hash` and `amount` from each row's
 *    serialized payload, and shorten any full IP in its `meta` blob. Rows are
 *    selected by `is_indexed = 0`, so an interrupted batch just continues, and
 *    a row written later by an older copy of the plugin is picked up too.
 * 2. **Historical views.** Every row of the old `dfs_domain_views` table is
 *    counted into the daily and hourly summaries as a `legacy_view`. Each batch
 *    adds its counts and advances its cursor in one transaction, so a crash
 *    either applies a batch completely or not at all. The old table is never
 *    modified and stays as a backup.
 * 3. **Bids (Pro).** Shorten the stored IP of every bid.
 *
 * It never runs on a normal page view. It runs from WP-Cron (its own tick and
 * the aggregation job), from `wp dfs-analytics migrate`, and when an
 * administrator loads wp-admin. Status, progress and the last errors are kept
 * in the `dfs_migration_3_10_0` option.
 */
class Migration
{
    const STATE_OPTION  = 'dfs_migration_3_10_0';
    const LEGACY_CURSOR = 'dfs_legacy_views_cursor';
    const TICK_HOOK     = 'dfs_migration_tick';

    const OFFER_BATCH  = 500;
    const LEGACY_BATCH = 20000;
    const BID_BATCH    = 500;

    /**
     * Record that the migration should run and schedule the first tick.
     *
     * @return void
     */
    public static function start(): void
    {
        $state = self::state();
        if ('done' !== $state['status']) {
            $state['status']  = 'running';
            $state['started'] = $state['started'] ?: time();
            self::save($state);
        }

        if (! wp_next_scheduled(self::TICK_HOOK)) {
            wp_schedule_single_event(time() + 5, self::TICK_HOOK);
        }
    }

    /**
     * Current state.
     *
     * @return array<string,mixed>
     */
    public static function state(): array
    {
        $state = get_option(self::STATE_OPTION, array());
        $state = is_array($state) ? $state : array();

        $defaults = array(
            'status'       => 'pending',
            'started'      => 0,
            'updated'      => 0,
            'finished'     => 0,
            'runs'         => 0,
            'offers_done'  => 0,
            'legacy_rows'  => 0,
            'bids_cursor'  => 0,
            'bids_done'    => 0,
            'steps'        => array('offers' => false, 'legacy' => false, 'bids' => false, 'site' => false),
            'errors'       => array(),
        );

        $merged          = array_merge($defaults, $state);
        $merged['steps'] = array_merge($defaults['steps'], is_array($state['steps'] ?? null) ? $state['steps'] : array());

        // A step added by a later release reopens a finished migration.
        if ('done' === $merged['status'] && in_array(false, $merged['steps'], true)) {
            $merged['status'] = 'running';
        }

        return $merged;
    }

    /**
     * @param array $state State to store.
     * @return void
     */
    private static function save(array $state): void
    {
        $state['updated'] = time();
        update_option(self::STATE_OPTION, $state, false);
    }

    /**
     * Append an error to the state (the last 20 are kept).
     *
     * @param string $step    Step name.
     * @param string $message Error text.
     * @return void
     */
    public static function log_error(string $step, string $message): void
    {
        $state             = self::state();
        $state['errors'][] = array('time' => time(), 'step' => $step, 'message' => substr($message, 0, 500));
        $state['errors']   = array_slice($state['errors'], -20);
        self::save($state);
    }

    /**
     * Run batches until done or out of time. Takes the shared analytics lock
     * itself unless the caller already holds it.
     *
     * @param int  $budget    Seconds to spend.
     * @param bool $have_lock Whether the caller holds the lock.
     * @return array<string,mixed> State after the run.
     */
    public static function tick(int $budget = 20, bool $have_lock = false): array
    {
        if (! Schema::is_current()) {
            return self::state();
        }

        if (! $have_lock && ! Lock::acquire('analytics')) {
            return self::state();
        }

        $deadline = microtime(true) + max(1, $budget);

        try {
            $state = self::state();
            $state['runs']++;

            if (empty($state['steps']['offers'])) {
                while (microtime(true) < $deadline) {
                    $n = self::offers_batch();
                    if ($n < 0) {
                        break;
                    }
                    $state['offers_done'] += $n;
                    if ($n < self::OFFER_BATCH) {
                        $state['steps']['offers'] = true;
                        update_option(OfferIndex::READY_OPTION, '1', true);
                        break;
                    }
                }
            }

            if (microtime(true) < $deadline) {
                $state['legacy_rows'] += self::import_legacy_views($deadline);
                $state['steps']['legacy'] = self::legacy_remaining() === 0;
            }

            if (empty($state['steps']['bids']) && microtime(true) < $deadline) {
                $state['steps']['bids'] = self::bids_batches($state, $deadline);
            }

            // Fill the site-wide table from the daily one, for an install
            // whose history was imported before that table existed.
            if (empty($state['steps']['site']) && ! empty($state['steps']['legacy']) && microtime(true) < $deadline) {
                $state['steps']['site'] = self::fill_site_table();
            }

            if (! in_array(false, $state['steps'], true)) {
                if ('done' !== $state['status']) {
                    $state['finished'] = time();
                    Stats::bump_version();
                }
                $state['status'] = 'done';
            } else {
                $state['status'] = 'running';
                if (! wp_next_scheduled(self::TICK_HOOK)) {
                    wp_schedule_single_event(time() + 30, self::TICK_HOOK);
                }
            }

            // log_error() may have written while the batches ran.
            $state['errors'] = self::state()['errors'];
            self::save($state);

            return $state;
        } finally {
            if (! $have_lock) {
                Lock::release('analytics');
            }
        }
    }

    /**
     * Rows of offers still to backfill, for new rows an older copy wrote.
     * Called by the aggregation job after the main migration has finished.
     *
     * @return int Rows processed.
     */
    public static function catch_up_offers(): int
    {
        $total = 0;
        for ($i = 0; $i < 10; $i++) {
            $n = self::offers_batch();
            if ($n <= 0) {
                break;
            }
            $total += $n;
            if ($n < self::OFFER_BATCH) {
                break;
            }
        }
        return $total;
    }

    /**
     * Backfill one batch of offers.
     *
     * @return int Rows processed, -1 on a database error.
     */
    private static function offers_batch(): int
    {
        global $wpdb;
        $table = Schema::table(Schema::OFFERS);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id, field, meta FROM {$table} WHERE is_indexed = 0 ORDER BY id LIMIT %d", self::OFFER_BATCH));

        if ('' !== $wpdb->last_error) {
            self::log_error('offers', $wpdb->last_error);
            return -1;
        }

        foreach ((array) $rows as $row) {
            $field = maybe_unserialize($row->field);
            $data  = OfferIndex::columns($field);

            $meta = maybe_unserialize($row->meta);
            if (is_array($meta) && ! empty($meta['ip']) && is_string($meta['ip'])) {
                // A value that is not an IP at all is left as it was.
                $short = Privacy::short_ip($meta['ip']);
                if ('' !== $short && $short !== $meta['ip']) {
                    $meta['ip']   = $short;
                    $data['meta'] = maybe_serialize($meta);
                }
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $ok = $wpdb->update($table, $data, array('id' => (int) $row->id), null, array('%d'));
            if (false === $ok) {
                self::log_error('offers', 'Row ' . (int) $row->id . ': ' . $wpdb->last_error);
                // Mark it so one bad row cannot stall the whole migration.
                $wpdb->update($table, array('is_indexed' => 2), array('id' => (int) $row->id), array('%d'), array('%d'));
            }
        }

        return count((array) $rows);
    }

    /**
     * Highest views row id already counted.
     *
     * Read and written with direct SQL so it can share a transaction with the
     * summary writes it describes.
     *
     * @return int
     */
    private static function legacy_cursor(): int
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return (int) $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LEGACY_CURSOR));
    }

    /**
     * Views rows not yet counted into the summaries.
     *
     * @return int
     */
    public static function legacy_remaining(): int
    {
        global $wpdb;
        if (! Schema::exists(Schema::VIEWS)) {
            return 0;
        }
        $views = Schema::table(Schema::VIEWS);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$views} WHERE id > %d", self::legacy_cursor()));
    }

    /**
     * Count historical views into the summaries, one id range per transaction.
     *
     * Also called on every aggregation run, so views an older copy of the
     * plugin records later (a site running mixed versions) are still counted.
     *
     * @param float $deadline microtime() to stop at.
     * @return int Views rows counted.
     */
    public static function import_legacy_views(float $deadline): int
    {
        global $wpdb;

        if (! Schema::exists(Schema::VIEWS)) {
            return 0;
        }

        $views  = Schema::table(Schema::VIEWS);
        $daily  = Schema::table(Schema::DAILY);
        $hourly = Schema::table(Schema::HOURLY);
        $type   = Tracker::LEGACY_VIEW;
        $total  = 0;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $max = (int) $wpdb->get_var("SELECT MAX(id) FROM {$views}");

        while (microtime(true) < $deadline) {
            $from = self::legacy_cursor();
            if ($from >= $max) {
                break;
            }
            $to = min($max, $from + self::LEGACY_BATCH);

            $wpdb->query('START TRANSACTION');

            // Views were written with current_time('mysql'), the site's local
            // time, which is what the summaries are keyed on.
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $a = $wpdb->query($wpdb->prepare(
                "INSERT INTO {$daily} (stat_date, domain_id, event_type, cnt)
                 SELECT DATE(viewed_at), domain_id, %d, COUNT(*) FROM {$views} WHERE id > %d AND id <= %d GROUP BY DATE(viewed_at), domain_id
                 ON DUPLICATE KEY UPDATE cnt = cnt + VALUES(cnt)",
                $type,
                $from,
                $to
            ));
            $b = $wpdb->query($wpdb->prepare(
                "INSERT INTO {$hourly} (stat_hour, event_type, cnt)
                 SELECT DATE_FORMAT(viewed_at, '%%Y-%%m-%%d %%H:00:00'), %d, COUNT(*) FROM {$views} WHERE id > %d AND id <= %d GROUP BY DATE_FORMAT(viewed_at, '%%Y-%%m-%%d %%H:00:00')
                 ON DUPLICATE KEY UPDATE cnt = cnt + VALUES(cnt)",
                $type,
                $from,
                $to
            ));
            $n     = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$views} WHERE id > %d AND id <= %d", $from, $to));
            $dates = (array) $wpdb->get_col($wpdb->prepare("SELECT DISTINCT DATE(viewed_at) FROM {$views} WHERE id > %d AND id <= %d", $from, $to));
            $c = $wpdb->query($wpdb->prepare(
                "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')
                 ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)",
                self::LEGACY_CURSOR,
                (string) $to
            ));
            // phpcs:enable

            $d = Aggregator::refresh_site($dates);

            if (false === $a || false === $b || false === $c || ! $d) {
                $error = $wpdb->last_error;
                $wpdb->query('ROLLBACK');
                self::log_error('legacy', $error);
                break;
            }

            $wpdb->query('COMMIT');
            wp_cache_delete(self::LEGACY_CURSOR, 'options');
            $total += $n;
        }

        if ($total > 0) {
            Stats::bump_version();
        }

        return $total;
    }

    /**
     * Rebuild the whole site-wide table from the daily table, one year per
     * statement. Idempotent: rows are replaced.
     *
     * @return bool Whether it completed.
     */
    private static function fill_site_table(): bool
    {
        global $wpdb;
        $daily = Schema::table(Schema::DAILY);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $years = (array) $wpdb->get_col("SELECT DISTINCT YEAR(stat_date) FROM {$daily}");

        foreach ($years as $year) {
            $wpdb->query('START TRANSACTION');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $dates = (array) $wpdb->get_col($wpdb->prepare("SELECT DISTINCT stat_date FROM {$daily} WHERE stat_date >= %s AND stat_date < %s", $year . '-01-01', ((int) $year + 1) . '-01-01'));
            if (! Aggregator::refresh_site($dates)) {
                $error = $wpdb->last_error;
                $wpdb->query('ROLLBACK');
                self::log_error('site', $error);
                return false;
            }
            $wpdb->query('COMMIT');
        }

        Stats::bump_version();
        return true;
    }

    /**
     * Shorten the IP stored on every bid (Pro). Free has no bids table.
     *
     * @param array $state    Migration state (cursor is updated in place).
     * @param float $deadline microtime() to stop at.
     * @return bool Whether every bid has been processed.
     */
    private static function bids_batches(array &$state, float $deadline): bool
    {
        $repo = 'ThemeAtelier\\DomainForSale\\Admin\\Bids\\BidRepository';
        if (! class_exists($repo)) {
            return true;
        }

        global $wpdb;
        $table = $repo::table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return true;
        }

        while (microtime(true) < $deadline) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_results($wpdb->prepare("SELECT id, ip, meta FROM {$table} WHERE id > %d ORDER BY id LIMIT %d", (int) $state['bids_cursor'], self::BID_BATCH));
            foreach ((array) $rows as $row) {
                $data = array();
                if ('' !== Privacy::short_ip((string) $row->ip) && Privacy::short_ip((string) $row->ip) !== $row->ip) {
                    $data['ip'] = Privacy::short_ip((string) $row->ip);
                }
                $meta = maybe_unserialize((string) $row->meta);
                if (is_array($meta) && ! empty($meta['ip']) && is_string($meta['ip']) && '' !== Privacy::short_ip($meta['ip']) && Privacy::short_ip($meta['ip']) !== $meta['ip']) {
                    $meta['ip']   = Privacy::short_ip($meta['ip']);
                    $data['meta'] = maybe_serialize($meta);
                }
                if ($data) {
                    $wpdb->update($table, $data, array('id' => (int) $row->id), null, array('%d'));
                }
                $state['bids_cursor'] = (int) $row->id;
                $state['bids_done']++;
            }
            if (count((array) $rows) < self::BID_BATCH) {
                return true;
            }
        }

        return false;
    }
}
