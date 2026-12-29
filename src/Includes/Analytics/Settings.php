<?php

namespace ThemeAtelier\DomainForSale\Includes\Analytics;

use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Analytics settings and limits.
 *
 * The two seller-facing settings live in `dfs-opt` (Settings → Advanced →
 * Analytics). Rate limits are filterable defaults rather than settings.
 */
class Settings
{
    const EXCLUDE_EDITORS = 'analytics_exclude_editors';
    const RETENTION_DAYS  = 'analytics_retention_days';

    const DEFAULT_RETENTION = 90;

    /**
     * Raw events are kept this many days. Daily summaries are kept forever.
     *
     * @return int Between 7 and 3650.
     */
    public static function retention_days(): int
    {
        $opt  = get_option('dfs-opt');
        $days = is_array($opt) && isset($opt[self::RETENTION_DAYS]) && is_numeric($opt[self::RETENTION_DAYS])
            ? (int) $opt[self::RETENTION_DAYS]
            : self::DEFAULT_RETENTION;

        /**
         * Filters the raw analytics retention period in days.
         *
         * @param int $days Days.
         */
        $days = (int) apply_filters('dfs_analytics_retention_days', $days);

        return max(7, min(3650, $days));
    }

    /**
     * Whether "Exclude logged-in administrators/editors from analytics" is on.
     *
     * @return bool
     */
    public static function exclude_editors(): bool
    {
        $opt = get_option('dfs-opt');
        return is_array($opt) && filter_var($opt[self::EXCLUDE_EDITORS] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Whether a user's views must not be counted.
     *
     * Administrators (`manage_options`) have always been excluded, and still
     * are, so turning the setting off keeps the old behaviour. Turning it on
     * also excludes the people who manage domains or edit others' content:
     * editors, and whoever holds the plugin's dashboard capability. Authors,
     * subscribers and customers are still counted.
     *
     * @param int $user_id User id, 0 for a visitor.
     * @return bool
     */
    public static function user_excluded(int $user_id): bool
    {
        if ($user_id <= 0) {
            return false;
        }

        if (user_can($user_id, 'manage_options')) {
            return true;
        }

        if (! self::exclude_editors()) {
            return false;
        }

        return user_can($user_id, 'edit_others_posts')
            || user_can($user_id, Helpers::domain_for_sale_dashboard_capability());
    }

    /**
     * Tracking requests allowed per client per window.
     *
     * One request per page view, so 60 per 10 minutes is far above anything a
     * person browsing can produce.
     *
     * @return array{0:int,1:int} [limit, window seconds]
     */
    public static function track_limit(): array
    {
        return (array) apply_filters('dfs_track_rate_limit', array(60, 10 * MINUTE_IN_SECONDS));
    }

    /**
     * Offer and bid submissions allowed per client per window.
     *
     * @return array{0:int,1:int} [limit, window seconds]
     */
    public static function offer_limit(): array
    {
        return (array) apply_filters('dfs_offer_rate_limit', array(5, 10 * MINUTE_IN_SECONDS));
    }
}
