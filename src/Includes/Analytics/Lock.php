<?php

namespace ThemeAtelier\DomainForSale\Includes\Analytics;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * A database-backed lock that stops background jobs from overlapping.
 *
 * Acquired with a single INSERT IGNORE on the options table, so two requests
 * can never both get it. A lock older than its TTL belongs to a job that died
 * and is taken over with a compare-and-swap UPDATE. The row is read and written
 * with direct SQL, never through the options cache, so a persistent object
 * cache cannot hand out a stale answer.
 */
class Lock
{
    /**
     * @param string $name Lock name.
     * @param int    $ttl  Seconds after which a held lock counts as abandoned.
     * @return bool Whether this request now holds the lock.
     */
    public static function acquire(string $name, int $ttl = 600): bool
    {
        global $wpdb;

        $option = 'dfs_lock_' . $name;
        $now    = time();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ($wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
            $option,
            (string) $now
        ))) {
            return true;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $held = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            $option
        ));

        if ('' !== $held && (int) $held < $now - $ttl) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            return (bool) $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
                (string) $now,
                $option,
                $held
            ));
        }

        return false;
    }

    /**
     * @param string $name Lock name.
     * @return void
     */
    public static function release(string $name): void
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete($wpdb->options, array('option_name' => 'dfs_lock_' . $name), array('%s'));
        wp_cache_delete('dfs_lock_' . $name, 'options');
    }
}
