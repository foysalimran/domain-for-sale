<?php

namespace ThemeAtelier\DomainForSale\Includes\Analytics;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Read side of the analytics: what the dashboard and list tables show.
 *
 * Only summary tables are read, never raw events. Results are cached for 10
 * minutes under a key that includes `dfs_stats_version`. That version is
 * bumped after every aggregation run and every new offer, so the cache never
 * outlives the data it was built from.
 */
class Stats
{
    const VERSION_OPTION = 'dfs_stats_version';
    const CACHE_TTL      = 10 * MINUTE_IN_SECONDS;

    /**
     * Invalidate every cached report.
     *
     * @return void
     */
    public static function bump_version(): void
    {
        update_option(self::VERSION_OPTION, (string) microtime(true), true);
    }

    /**
     * Post types whose changes show on the dashboard (counts, names).
     */
    const WATCHED_TYPES = array('domains', 'dfs_template', 'domain_listing');

    /**
     * Clear cached reports whenever something the dashboard shows changes:
     * a domain, template or listing created, edited, published, trashed or
     * deleted. Offers and bids clear it where they are written.
     *
     * @return void
     */
    public static function register_invalidation(): void
    {
        // The post object is passed in, not looked up: on `deleted_post` the
        // row is already gone, so get_post_type() would find nothing.
        $bump = static function ($post_id, $post = null) {
            $type = $post instanceof \WP_Post ? $post->post_type : get_post_type($post_id);
            if (in_array($type, self::WATCHED_TYPES, true)) {
                // WordPress keeps its own post counts in the object cache and
                // does not clear them when a published post is deleted
                // permanently (only on a status change), so a persistent
                // cache would keep the old total. Cleared here as well.
                if (function_exists('_count_posts_cache_key')) {
                    wp_cache_delete(_count_posts_cache_key($type), 'counts');
                }
                self::bump_version();
            }
        };
        add_action('save_post', $bump, 10, 2);
        add_action('deleted_post', $bump, 10, 2);
        add_action('transition_post_status', static function ($new, $old, $post) {
            if ($new !== $old && $post instanceof \WP_Post && in_array($post->post_type, self::WATCHED_TYPES, true)) {
                self::bump_version();
            }
        }, 10, 3);
    }

    /**
     * Cache wrapper.
     *
     * @param string   $key Key without version.
     * @param callable $fn  Builder.
     * @return mixed
     */
    public static function remember(string $key, callable $fn)
    {
        $full = 'dfs_stats_' . md5($key . '|' . get_option(self::VERSION_OPTION, '0'));
        $hit  = get_transient($full);
        if (false !== $hit) {
            return $hit;
        }
        $value = $fn();
        set_transient($full, $value, self::CACHE_TTL);
        return $value;
    }

    /**
     * All-time impressions (landing + domain views + imported history).
     *
     * @return int
     */
    public static function total_views(): int
    {
        global $wpdb;
        $site = Schema::table(Schema::SITE);
        $in   = implode(',', array_map('intval', Tracker::VIEW_TYPES));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var("SELECT COALESCE(SUM(cnt),0) FROM {$site} WHERE event_type IN ({$in})");
    }

    /**
     * Totals per event type for a date range (inclusive dates).
     *
     * @param string $from Y-m-d.
     * @param string $to   Y-m-d.
     * @return array<string,int> Keyed by type name, plus 'views'.
     */
    public static function totals_by_type(string $from, string $to): array
    {
        global $wpdb;
        $site = Schema::table(Schema::SITE);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results($wpdb->prepare("SELECT event_type, SUM(cnt) AS c FROM {$site} WHERE stat_date BETWEEN %s AND %s GROUP BY event_type", $from, $to), ARRAY_A);

        $names = array_flip(Tracker::TYPES);
        $out   = array_fill_keys(array_keys(Tracker::TYPES), 0) + array('legacy_view' => 0, 'views' => 0);
        foreach ((array) $rows as $r) {
            $t    = (int) $r['event_type'];
            $name = $names[$t] ?? (Tracker::LEGACY_VIEW === $t ? 'legacy_view' : 'other');
            $out[$name] = ($out[$name] ?? 0) + (int) $r['c'];
            if (in_array($t, Tracker::VIEW_TYPES, true)) {
                $out['views'] += (int) $r['c'];
            }
        }
        return $out;
    }

    /**
     * Impressions bucketed for a chart.
     *
     * @param array $period From Stats::period().
     * @return int[] Aligned with $period['keys'].
     */
    public static function view_series(array $period): array
    {
        global $wpdb;
        $in = implode(',', array_map('intval', Tracker::VIEW_TYPES));

        if ('hour' === $period['grain']) {
            $hourly = Schema::table(Schema::HOURLY);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT HOUR(stat_hour) AS grp, SUM(cnt) AS cnt FROM {$hourly} WHERE stat_hour >= %s AND stat_hour < %s AND event_type IN ({$in}) GROUP BY grp",
                $period['from'] . ' 00:00:00',
                $period['to_excl'] . ' 00:00:00'
            ), ARRAY_A);
            return self::align($rows, $period['keys']);
        }

        $site = Schema::table(Schema::SITE);
        $fmt  = array('day' => '%Y-%m-%d', 'month' => '%Y-%m', 'year' => '%Y')[$period['grain']];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT DATE_FORMAT(stat_date, %s) AS grp, SUM(cnt) AS cnt FROM {$site} WHERE stat_date >= %s AND stat_date < %s AND event_type IN ({$in}) GROUP BY grp",
            $fmt,
            $period['from'],
            $period['to_excl']
        ), ARRAY_A);

        return self::align($rows, $period['keys']);
    }

    /**
     * Rows of a submissions table bucketed for a chart, using an index range
     * on its date column instead of wrapping the column in a function.
     *
     * @param string $table  Full table name.
     * @param string $column Date column.
     * @param array  $period From Stats::period().
     * @return int[]
     */
    public static function row_series(string $table, string $column, array $period): array
    {
        global $wpdb;
        // This expression is placed inside the prepare() template below, so
        // it must not contain a bare `%d`: prepare() took the one in
        // '%Y-%m-%d' for a placeholder, returned nothing, and the offers line
        // read 0 for every week and month view. DATE() and YEAR() give the
        // same bucket keys without a format string; the month one is escaped.
        $grp = array(
            'hour'  => "HOUR({$column})",
            'day'   => "DATE({$column})",
            'month' => "DATE_FORMAT({$column}, '%%Y-%%m')",
            'year'  => "YEAR({$column})",
        )[$period['grain']];

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT {$grp} AS grp, COUNT(*) AS cnt FROM {$table} WHERE {$column} >= %s AND {$column} < %s GROUP BY grp",
            $period['from'] . ' 00:00:00',
            $period['to_excl'] . ' 00:00:00'
        ), ARRAY_A);

        return self::align($rows, $period['keys']);
    }

    /**
     * Impressions per domain id, all time.
     *
     * @param int[] $ids Domain ids.
     * @return array<int,int>
     */
    public static function views_by_domain(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (! $ids) {
            return array();
        }

        global $wpdb;
        $daily = Schema::table(Schema::DAILY);
        $in    = implode(',', array_map('intval', Tracker::VIEW_TYPES));
        $ph    = implode(',', array_fill(0, count($ids), '%d'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results($wpdb->prepare("SELECT domain_id, SUM(cnt) AS c FROM {$daily} WHERE domain_id IN ({$ph}) AND event_type IN ({$in}) GROUP BY domain_id", ...$ids), ARRAY_A);

        $out = array();
        foreach ((array) $rows as $r) {
            $out[(int) $r['domain_id']] = (int) $r['c'];
        }
        return $out;
    }

    /**
     * Earliest year with any data, from the summaries and a submissions table.
     *
     * Both lookups read the first entry of an index.
     *
     * @param string $table  Submissions table.
     * @param string $column Its date column.
     * @return int
     */
    public static function first_year(string $table, string $column): int
    {
        global $wpdb;
        $site = Schema::table(Schema::SITE);
        $year = (int) current_time('Y');
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        foreach (array($wpdb->get_var("SELECT MIN(stat_date) FROM {$site}"), $wpdb->get_var("SELECT MIN({$column}) FROM {$table}")) as $min) {
            // phpcs:enable
            $y = $min ? (int) substr((string) $min, 0, 4) : 0;
            if ($y > 1970 && $y < $year) {
                $year = $y;
            }
        }
        return $year;
    }

    /**
     * Chart period: date range (site time), grain, labels and bucket keys.
     *
     * @param string $period   all_time|today|yesterday|this_week|last_week|this_month|this_year|last_year.
     * @param int    $min_year For all_time.
     * @return array{from:string,to_excl:string,grain:string,labels:string[],keys:string[]}
     */
    public static function period(string $period, int $min_year = 0): array
    {
        $tz    = wp_timezone();
        $today = new \DateTimeImmutable('today', $tz);
        $day   = static function (\DateTimeImmutable $d) {
            return $d->format('Y-m-d');
        };

        switch ($period) {
            case 'today':
            case 'yesterday':
                $d    = 'today' === $period ? $today : $today->modify('-1 day');
                $keys = $labels = array();
                for ($h = 0; $h < 24; $h++) {
                    $labels[] = sprintf('%02d:00', $h);
                    $keys[]   = (string) $h;
                }
                return array('from' => $day($d), 'to_excl' => $day($d->modify('+1 day')), 'grain' => 'hour', 'labels' => $labels, 'keys' => $keys);

            case 'this_week':
            case 'last_week':
                $monday = $today->modify('-' . ((int) $today->format('N') - 1) . ' days');
                if ('last_week' === $period) {
                    $monday = $monday->modify('-7 days');
                }
                $keys = $labels = array();
                for ($i = 0; $i < 7; $i++) {
                    $d        = $monday->modify("+{$i} days");
                    $labels[] = $d->format('D');
                    $keys[]   = $day($d);
                }
                return array('from' => $keys[0], 'to_excl' => $day($monday->modify('+7 days')), 'grain' => 'day', 'labels' => $labels, 'keys' => $keys);

            case 'this_month':
                $first = $today->modify('first day of this month');
                $keys  = $labels = array();
                for ($i = 0, $n = (int) $first->format('t'); $i < $n; $i++) {
                    $labels[] = (string) ($i + 1);
                    $keys[]   = $day($first->modify("+{$i} days"));
                }
                return array('from' => $keys[0], 'to_excl' => $day($first->modify('first day of next month')), 'grain' => 'day', 'labels' => $labels, 'keys' => $keys);

            case 'all_time':
                $current = (int) $today->format('Y');
                $min     = $min_year > 0 ? min($min_year, $current) : $current;
                $keys    = array();
                for ($y = $min; $y <= $current; $y++) {
                    $keys[] = (string) $y;
                }
                return array('from' => $min . '-01-01', 'to_excl' => ($current + 1) . '-01-01', 'grain' => 'year', 'labels' => $keys, 'keys' => $keys);

            case 'last_year':
            default: // this_year
                $year   = (int) $today->format('Y') - ('last_year' === $period ? 1 : 0);
                $labels = array('Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec');
                $keys   = array();
                for ($m = 1; $m <= 12; $m++) {
                    $keys[] = sprintf('%d-%02d', $year, $m);
                }
                return array('from' => $year . '-01-01', 'to_excl' => ($year + 1) . '-01-01', 'grain' => 'month', 'labels' => $labels, 'keys' => $keys);
        }
    }

    /**
     * @param array    $rows grp/cnt rows.
     * @param string[] $keys Bucket keys.
     * @return int[]
     */
    private static function align($rows, array $keys): array
    {
        $map = array();
        foreach ((array) $rows as $r) {
            $map[(string) $r['grp']] = (int) $r['cnt'];
        }
        return array_values(array_map(static function ($k) use ($map) {
            return $map[$k] ?? 0;
        }, $keys));
    }
}
