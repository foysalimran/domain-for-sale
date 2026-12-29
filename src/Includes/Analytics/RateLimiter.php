<?php

namespace ThemeAtelier\DomainForSale\Includes\Analytics;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Fixed-window rate limiting keyed on a hashed client identifier.
 *
 * With a persistent object cache (Redis, Memcached) the counter lives there
 * and costs no database query. Without one, the counter is a single row in
 * `{prefix}dfs_rate_limits`, updated with one upsert that also returns the new
 * count (through LAST_INSERT_ID()), so a check is exactly one primary-key
 * write and never a scan. Transients are not used: without an object cache
 * they would cost two options-table writes per check.
 *
 * Old rows are removed by the daily cleanup job.
 */
class RateLimiter
{
    /**
     * Count one hit and report whether it is within the limit.
     *
     * @param string $scope  What is being limited ('track', 'offer', 'bid').
     * @param string $client Hashed client identifier.
     * @param int    $limit  Allowed hits per window.
     * @param int    $window Window length in seconds.
     * @return bool True when allowed.
     */
    public static function hit(string $scope, string $client, int $limit, int $window): bool
    {
        if ($limit <= 0 || '' === $client) {
            return true;
        }

        $start  = (int) (floor(time() / $window) * $window);
        $bucket = substr(md5($scope . '|' . $client), 0, 40);

        if (wp_using_ext_object_cache()) {
            $key   = $bucket . ':' . $start;
            $count = wp_cache_incr($key, 1, 'dfs_rate');
            if (false === $count) {
                wp_cache_add($key, 0, 'dfs_rate', $window);
                $count = wp_cache_incr($key, 1, 'dfs_rate');
            }
            return false === $count || (int) $count <= $limit;
        }

        global $wpdb;
        $table = Schema::table(Schema::RATE);

        // The assignments run left to right, so `hits` is computed against the
        // row's old window before `win` moves on. A brand-new row returns an
        // insert id of 0, which means a count of 1.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $ok = $wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (bucket, win, hits) VALUES (%s, %d, 1)
             ON DUPLICATE KEY UPDATE hits = LAST_INSERT_ID(IF(win = %d, hits + 1, 1)), win = %d",
            $bucket,
            $start,
            $start,
            $start
        ));

        if (false === $ok) {
            // Fail open: a missing table must not break the form or tracking.
            return true;
        }

        $count = (int) $wpdb->insert_id;
        return ($count > 0 ? $count : 1) <= $limit;
    }

    /**
     * Delete windows older than a day.
     *
     * @return int Rows removed.
     */
    public static function purge(): int
    {
        global $wpdb;
        $table = Schema::table(Schema::RATE);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE win < %d LIMIT 10000", time() - DAY_IN_SECONDS));
    }
}
