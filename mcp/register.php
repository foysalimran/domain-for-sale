<?php
/**
 * Domain For Sale MCP — registrar for this bundled copy.
 *
 * The MCP module is developed in domain-for-sale/mcp/ and bundled
 * byte-identical in Domain For Sale Pro (tools/sync-mcp.sh). Each plugin
 * includes this file from its bootstrap. Copies only *register* themselves;
 * the newest registered version is loaded once, on `plugins_loaded` priority
 * -100 (or immediately in a request where that hook has already fired, such
 * as plugin activation). No module class is declared before that selection,
 * so two bundled versions can never collide — the same rule as Eventful Core.
 *
 * The registrar function name embeds the version, so different versions
 * never redeclare each other. Bump the version (here, in the function name
 * and in Bootstrap::VERSION) whenever anything under mcp/ changes.
 *
 * @package ThemeAtelier\DomainForSaleMcp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'domain_for_sale_mcp_register_0_1_1' ) ) {
	if ( ! class_exists( 'DomainForSaleMcp_Versions', false ) ) {
		require_once __DIR__ . '/versions.php';
	}

	/**
	 * Register this copy (0.1.1) with the shared version registry.
	 *
	 * @return void
	 */
	function domain_for_sale_mcp_register_0_1_1() {
		DomainForSaleMcp_Versions::register( '0.1.1', __DIR__ . '/load.php' );
	}

	domain_for_sale_mcp_register_0_1_1();
}
