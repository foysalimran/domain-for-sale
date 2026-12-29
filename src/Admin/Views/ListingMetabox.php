<?php

namespace ThemeAtelier\DomainForSale\Admin\Views;

use ThemeAtelier\DomainForSale\Admin\Schema\SchemaRegistry;
use ThemeAtelier\DomainForSale\Admin\Views\Metabox\DomainDisplayOption;
use ThemeAtelier\DomainForSale\Admin\Views\Metabox\BuyerControls;
use ThemeAtelier\DomainForSale\Admin\Views\Metabox\FilterDomain;

if (!defined('ABSPATH')) {
	die;
} // Cannot access directly.

class ListingMetabox
{
	/**
	 * Layout Metabox function.
	 *
	 * @param string $prefix The meta-key for this metabox.
	 * @return void
	 */
	public static function layout_metabox($prefix)
	{
		/**
		 * Preview metabox.
		 *
		 * @param string $prefix The metabox main Key.
		 * @return void
		 */
		SchemaRegistry::createMetabox(
			'listing_live_preview',
			array(
				'title'             => __('Live Preview', 'domain-for-sale'),
				'post_type'         => 'domain_listing',
				'show_restore'      => false,
				'sp_tpro_shortcode' => false,
				'context'           => 'normal',
			)
		);
		SchemaRegistry::createSection(
			'listing_live_preview',
			array(
				'fields' => array(
					array(
						'type' => 'preview',
					),
				),
			)
		);

		// No section registered against `$prefix` (`listing_layouts`) any more:
		// its only field was the per-listing "Choose Layout" preset, which was
		// removed — every listing now renders through the grid shell, and the
		// only layout switch left is the visitor-facing one in Buyer controls.
		SchemaRegistry::createMetabox(
			$prefix,
			array(
				'title'        => esc_html__('Domain For Sale', 'domain-for-sale'),
				'post_type'    => 'domain_listing',
				'show_restore' => false,
				'context'      => 'normal',
			)
		);
	}

	/**
	 * Option Metabox function
	 *
	 * @param string $prefix The metabox key.
	 * @return void
	 */
	public static function option_metabox($prefix)
	{
		SchemaRegistry::createMetabox(
			$prefix,
			array(
				'title'        	=> esc_html__('View Options', 'domain-for-sale'),
				'post_type'    	=> 'domain_listing',
				'show_restore' 	=> false,
				'nav'        	=> 'inline',
				'theme'        	=> 'light',
				'context'      => 'normal',
			)
		);

		FilterDomain::options($prefix);
		DomainDisplayOption::options($prefix);
		BuyerControls::options($prefix);
	}

	/**
	 * Shortcode Metabox function
	 *
	 * @param string $prefix The metabox key.
	 * @return void
	 */
	public static function shortcode_metabox($prefix)
	{
		SchemaRegistry::createMetabox(
			$prefix,
			array(
				'title'        => esc_html__('Domain For Sale', 'domain-for-sale'),
				'post_type'    => 'domain_listing',
				'context'      => 'side',
				'show_restore' => false,
			)
		);

		SchemaRegistry::createSection(
			$prefix,
			array(
				'fields' => array(
					array(
						'type'  => 'listing_shortcode',
						'class' => 'domain-for-sale-admin-sidebar',
					),
				),
			)
		);
	}
}
