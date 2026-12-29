<?php
/**
 * What a Domain For Sale edition gives the MCP module.
 *
 * The module is shared byte-identical between Domain For Sale and Domain For
 * Sale Pro, and only one of them runs at a time (free stands down when Pro is
 * active). The edition that boots returns an object implementing this
 * interface on the `domain_for_sale_mcp_edition` filter.
 *
 * The two editions' model classes (DomainModel, DomainResolver, OfferIndex,
 * Stats, …) have the same public API apart from a handful of edition-only
 * methods, so the module reaches them by class name under ns() rather than
 * through a method here for each one. Use only methods both editions have
 * (tools/tests/mcp-read.sh runs every tool on both).
 *
 * @package ThemeAtelier\DomainForSaleMcp
 */

namespace ThemeAtelier\DomainForSaleMcp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Edition {

	/**
	 * Edition name: free or pro.
	 *
	 * @return string
	 */
	public function edition();

	/**
	 * The edition's plugin version.
	 *
	 * @return string
	 */
	public function version();

	/**
	 * The edition's root namespace, without a trailing backslash
	 * (ThemeAtelier\DomainForSale or ThemeAtelier\DomainForSalePro).
	 *
	 * @return string
	 */
	public function ns();

	/**
	 * Whether the current user may use the Domain For Sale admin: the same
	 * rule as the admin screens and their REST routes.
	 *
	 * @return bool
	 */
	public function can_manage();

	/**
	 * The edition's save path for domains, templates and listings
	 * (Admin\Data\PostStore), the one the admin editor uses.
	 *
	 * @return object
	 */
	public function store();

	/**
	 * Fields this edition refuses to save, for a REST type slug (domains,
	 * listing): Domain For Sale (free) lists its Pro-only fields; Pro none.
	 * A group id stands for its children too.
	 *
	 * @param string $type Type slug.
	 * @return string[]
	 */
	public function locked_fields( $type );
}
