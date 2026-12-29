<?php
/**
 * Domain For Sale MCP — loader for the selected copy. Called once by
 * DomainForSaleMcp_Versions::load_latest().
 *
 * The module namespace is deliberately NOT in either plugin's Composer
 * autoload map: only the selected copy registers this autoloader, so classes
 * always come from the newest copy.
 *
 * @package ThemeAtelier\DomainForSaleMcp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'DOMAIN_FOR_SALE_MCP_DIR' ) ) {
	define( 'DOMAIN_FOR_SALE_MCP_DIR', __DIR__ );
}

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'ThemeAtelier\\DomainForSaleMcp\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$file = DOMAIN_FOR_SALE_MCP_DIR . '/src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

\ThemeAtelier\DomainForSaleMcp\Bootstrap::init();
