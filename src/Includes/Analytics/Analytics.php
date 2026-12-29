<?php

namespace ThemeAtelier\DomainForSale\Includes\Analytics;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Analytics bootstrap.
 *
 * Free and Pro both ship this module, but only one plugin runs at a time
 * (Free stands down whenever Pro is active), so every hook, route and cron
 * job here is registered exactly once. The tables, options, cron hook names
 * and the `dfs/v1` route are identical in both copies. Data collected under
 * one plugin is read by the other unchanged, whichever is activated first or
 * deactivated later.
 */
class Analytics
{
    /** @var bool */
    private static $booted = false;

    /**
     * @return void
     */
    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        // Schema check: one autoloaded option compare per request. The tables
        // are created the first time it fails; the data migration itself only
        // runs in the background.
        add_action('init', array(Schema::class, 'maybe_upgrade'), 1);

        Tracker::register();
        Aggregator::register();
        Fallback::register();
        Stats::register_invalidation();

        if (defined('WP_CLI') && WP_CLI && class_exists('\WP_CLI')) {
            \WP_CLI::add_command('dfs-analytics', Cli::class);
        }
    }

    /**
     * Activation: install the schema and schedule the jobs straight away.
     *
     * @return void
     */
    public static function activate(): void
    {
        Schema::maybe_upgrade();
        Aggregator::ensure_scheduled();
    }
}
