<?php

/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * admin area. This file also includes all of the dependencies used by the plugin,
 * registers the activation and deactivation functions, and defines a function
 * that starts the plugin.
 *
 * @link              https://themeatelier.net
 * @since             1.4.12
 * @package           Domain_For_Sale
 *
 * @wordpress-plugin
 * Plugin Name:       Domain For Sale
 * Plugin URI:        https://wpdomainforsale.com/
 * Description:       List every domain you own, give each its own landing page and real mapped domain, and manage offers from WordPress.
 * Version:           3.11.2
 * Author:            ThemeAtelier
 * Author URI:        https://themeatelier.net/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       domain-for-sale
 * Domain Path:       /languages
 * Requires at least: 5.9
 * Requires PHP:      7.4
 */

// Block Direct access
if (!defined('ABSPATH')) {
    die('You should not access this file directly!.');
}
require_once __DIR__ . '/vendor/autoload.php';

// The MCP module, shared byte-identical by both editions (newest bundled copy
// wins; see mcp/register.php).
require_once __DIR__ . '/mcp/register.php';

use ThemeAtelier\DomainForSale\Includes\DomainForSale;
use ThemeAtelier\DomainForSale\Includes\Domain_For_Sale_Activator;

if (!defined('DOMAIN_FOR_SALE_VERSION')) {
    define('DOMAIN_FOR_SALE_VERSION', '3.11.2');
}
if (!defined('DOMAIN_FOR_SALE_FILE')) {
    define('DOMAIN_FOR_SALE_FILE', __FILE__);
}
if (!defined('DOMAIN_FOR_SALE_DIR_PATH')) {
    define('DOMAIN_FOR_SALE_DIR_PATH', plugin_dir_path(__FILE__));
}
if (!defined('DOMAIN_FOR_SALE_DIR_URL')) {
    define('DOMAIN_FOR_SALE_DIR_URL', plugin_dir_url(__FILE__));
}
if (!defined('DOMAIN_FOR_SALE_BASENAME')) {
    define('DOMAIN_FOR_SALE_BASENAME', plugin_basename(__FILE__));
}
if (!defined('DOMAIN_FOR_SALE_DEMO_URL')) {
    define('DOMAIN_FOR_SALE_DEMO_URL', 'https://wpdomainforsale.com/');
}
if (!defined('DOMAIN_FOR_SALE_URL')) {
    define('DOMAIN_FOR_SALE_URL', plugins_url('', DOMAIN_FOR_SALE_FILE));
}
if (!defined('DOMAIN_FOR_SALE_ASSETS')) {
    define('DOMAIN_FOR_SALE_ASSETS', DOMAIN_FOR_SALE_URL . '/src/Frontend/assets/');
}
if (!defined('DOMAIN_FOR_SALE_ADMIN')) {
    define('DOMAIN_FOR_SALE_ADMIN', DOMAIN_FOR_SALE_URL . '/src/Admin');
}

/**
 * The code that runs during plugin activation.
 * This action is documented in src/Domain_For_Sale_Activator.php
 */
function activate_domain_for_sale()
{
    Domain_For_Sale_Activator::activate();
}
register_activation_hook(__FILE__, 'activate_domain_for_sale');


function domain_for_sale_run()
{
    // Launch the plugin.
    // This edition is the one the MCP module works for.
    add_filter('domain_for_sale_mcp_edition', [\ThemeAtelier\DomainForSale\Mcp\McpEdition::class, 'provide']);

    $domain_for_sale = new DomainForSale();
    $domain_for_sale->run();
}

/**
 * Pro version check.
 *
 * @return boolean
 */
include_once ABSPATH . 'wp-admin/includes/plugin.php';
if (!(is_plugin_active('domain-for-sale-pro/domain-for-sale-pro.php') || is_plugin_active_for_network('domain-for-sale-pro/domain-for-sale-pro.php'))) {
    domain_for_sale_run();
}

/**
 * Remove what the former Appsero usage-tracking SDK stored (the SDK was removed).
 *
 * Runs only while something is left, so it is a no-op once the site is clean.
 *
 * @return void
 */
function domain_for_sale_remove_appsero_data() // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Uses the plugin's established prefix.
{
    $prefix  = 'domain-for-sale';
    $hook    = $prefix . '_tracker_send_event';
    $options = array('_allow_tracking', '_tracking_notice', '_tracking_last_send', '_tracking_skipped', '_tracker_data');
    $found   = (bool) wp_next_scheduled($hook);
    foreach ($options as $suffix) {
        if (false !== get_option($prefix . $suffix)) {
            $found = true;
            delete_option($prefix . $suffix);
        }
    }
    if ($found) {
        wp_clear_scheduled_hook($hook);
    }
}
add_action('plugins_loaded', 'domain_for_sale_remove_appsero_data');
