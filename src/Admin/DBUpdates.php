<?php

/**
 * The admin-facing functionality of the plugin.
 *
 * @link       https://themeatelier.net
 * @since      1.0.0
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/Admin
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin;

if (! defined('ABSPATH')) {
    exit; // Direct access is not allowed.
}

/**
 * The admin class
 */
class DBUpdates
{
    /**
     * DB updates that need to be run
     *
     * @var array
     */
    private static $updates = array(
        '3.0.0' => 'updates/update-3.0.0.php',
        '3.3.0' => 'updates/update-3.3.0.php',
        '3.3.1' => 'updates/update-3.3.1.php',
        '3.3.2' => 'updates/update-3.3.2.php',
        '3.4.1' => 'updates/update-3.4.1.php',
        '3.5.0' => 'updates/update-3.5.0.php',
        '3.6.0' => 'updates/update-3.6.0.php',
    );

    /**
     * The class constructor.
     *
     */
    function __construct()
    {
        add_action('plugins_loaded', array($this, 'perform_updates'));
    }

    /**
     * Check if an update is needed.
     *
     * @return bool
     */
    public function is_needs_update()
    {
        $installed_version = get_option('domain_for_sale_version');
        $first_version     = get_option('domain_for_sale_first_version');
        $activation_date   = get_option('domain_for_sale_activation_date');

        if (false === $installed_version) {
            update_option('domain_for_sale_version', '2.0.0');
            update_option('domain_for_sale_db_version', '2.0.0');
            // Held locally too: the comparison below used to run against the
            // `false` this branch was entered on, so the seed it just wrote was
            // ignored for the rest of the request.
            $installed_version = '2.0.0';
        }
        if (false === $first_version) {
            update_option('domain_for_sale_first_version', DOMAIN_FOR_SALE_VERSION);
        }
        if (false === $activation_date) {
            update_option('domain_for_sale_activation_date', current_time('timestamp'));
        }

        if (version_compare($installed_version, DOMAIN_FOR_SALE_VERSION, '<')) {
            return true;
        }

        return false;
    }

    /**
     * Perform all updates.
     *
     */
    public function perform_updates()
    {
        if (!$this->is_needs_update()) {
            return;
        }

        $installed_version = get_option('domain_for_sale_version');

        // Whether every update this site was due actually ran. The version is
        // only allowed to move to the release below if it did.
        $ran_every_update = true;

        foreach (self::$updates as $version => $path) {
            if (! version_compare($installed_version, $version, '<')) {
                continue;
            }

            // Resolved against this file's directory, not left relative. A bare
            // `include 'updates/...'` depends on PHP falling back to the calling
            // script's directory after the include_path misses — which an
            // open_basedir or a custom include_path defeats. The include then
            // fails with a warning while the line below still records the
            // version as done, permanently skipping that migration.
            $file = __DIR__ . '/' . $path;

            if (! is_readable($file)) {
                $ran_every_update = false;
                break;
            }

            include $file;

            update_option('domain_for_sale_version', $version);
        }

        // Both keys land on the version actually installed — but only when the
        // ladder was climbed all the way. Stopping short leaves the version on
        // the last update that did run, so the next request resumes there
        // instead of treating the missing step as complete.
        if ($ran_every_update) {
            update_option('domain_for_sale_version', DOMAIN_FOR_SALE_VERSION);
            update_option('domain_for_sale_db_version', DOMAIN_FOR_SALE_VERSION);
        }
    }
}
