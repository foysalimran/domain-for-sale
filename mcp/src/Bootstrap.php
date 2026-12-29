<?php
/**
 * Domain For Sale MCP — entry point of the selected copy.
 *
 * Only the edition that boots (free, or Pro when it is active: free stands
 * down then) supplies what the tools need, through an object on the
 * `domain_for_sale_mcp_edition` filter, so this shared code never names
 * either plugin's namespace.
 *
 * Nothing is registered unless the Abilities API exists (WordPress 6.9+) and
 * the site owner has switched MCP on (`dfs_mcp_enabled`); older sites load
 * this class and stop.
 *
 * @package ThemeAtelier\DomainForSaleMcp
 */

namespace ThemeAtelier\DomainForSaleMcp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Bootstrap {

	/**
	 * Module version; matches the registrar in register.php.
	 */
	const VERSION = '0.1.0';

	/**
	 * Option that switches the MCP module on. Off by default.
	 */
	const OPTION_ENABLED = 'dfs_mcp_enabled';

	/**
	 * Hook the module in.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'boot' ), 5 );
		// The settings screen's routes load whether MCP is on or off, so it
		// can say what is missing and switch it on.
		Admin_Rest::init();
	}

	/**
	 * Whether the Abilities API this module is built on exists.
	 *
	 * @return bool
	 */
	public static function supported() {
		return function_exists( 'wp_register_ability' );
	}

	/**
	 * Whether the site owner has switched MCP on.
	 *
	 * @return bool
	 */
	public static function enabled() {
		/**
		 * Whether Domain For Sale's MCP abilities and server load.
		 *
		 * @param bool $enabled Default: the dfs_mcp_enabled option is "yes".
		 */
		return (bool) apply_filters( 'domain_for_sale_mcp_enabled', 'yes' === get_option( self::OPTION_ENABLED, 'no' ) );
	}

	/**
	 * Register the abilities and the server, when supported, switched on and
	 * an edition supplied itself.
	 *
	 * @return void
	 */
	public static function boot() {
		if ( ! self::supported() || ! self::enabled() || ! Host::edition() ) {
			return;
		}
		Server::boot();
	}
}
