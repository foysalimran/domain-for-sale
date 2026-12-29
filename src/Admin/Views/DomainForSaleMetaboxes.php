<?php

namespace ThemeAtelier\DomainForSale\Admin\Views;

use ThemeAtelier\DomainForSale\Admin\Schema\SchemaRegistry;
use ThemeAtelier\DomainForSale\Admin\Views\Metabox\DomainForSalePageOptions;

if ( ! defined( 'ABSPATH' ) ) {
	die;
} // Cannot access directly.

class DomainForSaleMetaboxes {

	/**
	 * Layout Metabox function.
	 *
	 * @param string $prefix The meta-key for this metabox.
	 * @return void
	 */
	public static function layout_metabox( $prefix ) {
		/**
		 * Preview metabox.
		 *
		 * @param string $prefix The metabox main Key.
		 * @return void
		 */
		SchemaRegistry::createMetabox(
			'dfs_live_preview',
			array(
				'title'             => __( 'Live Preview', 'domain-for-sale' ),
				'post_type'         => 'dfs_template',
				'show_restore'      => false,
				'sp_tpro_shortcode' => false,
				'context'           => 'normal',
			)
		);
		SchemaRegistry::createSection(
			'dfs_live_preview',
			array(
				'fields' => array(
					array(
						'type' => 'preview',
					),
				),
			)
		);
	}

	/**
	 * Option Metabox function
	 *
	 * @param string $prefix The metabox key.
	 * @return void
	 */
	public static function option_metabox( $prefix ) {
		SchemaRegistry::createMetabox(
			$prefix,
			array(
				'title'        => esc_html__( 'View Options', 'domain-for-sale' ),
				'post_type'    => 'dfs_template',
				'show_restore' => false,
				'nav'          => 'inline',
				'theme'        => 'light',
			)
		);

		// The domain fields that used to open this editor now live on the
		// `dfs_domain` post type (DomainOptions); a template selects a domain
		// rather than describing one.
		DomainForSalePageOptions::options( $prefix );
	}

	/**
	 * Shortcode Metabox function
	 *
	 * @param string $prefix The metabox key.
	 * @return void
	 */
	public static function shortcode_metabox( $prefix ) {
		SchemaRegistry::createMetabox(
			$prefix,
			array(
				'title'        => esc_html__( 'Domain For Sale', 'domain-for-sale' ),
				'post_type'    => 'dfs_template',
				'context'      => 'side',
				'show_restore' => false,
			)
		);

		SchemaRegistry::createSection(
				$prefix,
				array(
					'fields' => array(
						array(
							'type'  => 'shortcode',
							'shortcode' => 'manage_view',
							'class' => 'domain-for-sale-admin-sidebar',
						),
					),
				)
			);
	}



	/**
	 * Page Builder Metabox function
	 *
	 * @param string $prefix The metabox key.
	 * @return void
	 */
	public static function page_builders_metabox( $prefix ) {
		SchemaRegistry::createMetabox(
			$prefix,
			array(
				'title'        => __( 'Page Builders', 'domain-for-sale' ),
				'post_type'    => 'dfs_template',
				'context'      => 'side',
				'show_restore' => false,
			)
		);

		SchemaRegistry::createSection(
			$prefix,
			array(
				'fields' => array(
					array(
						'type'      => 'shortcode',
						'shortcode' => false,
						'class'     => 'dfs-admin-sidebar',
					),
				),
			)
		);
	}

	/**
	 * Shortcode Metabox function
	 *
	 * @param string $prefix The metabox key.
	 * @return void
	 */
	public static function promotional_metabox( $prefix ) {
		SchemaRegistry::createMetabox(
			$prefix,
			array(
				'title'        => __( 'Additional Features in Pro', 'domain-for-sale' ),
				'post_type'    => 'dfs_template',
				'context'      => 'side',
				'show_restore' => false,
			)
		);

		SchemaRegistry::createSection(
			$prefix,
			array(
				'fields' => array(
					array(
						'type'      => 'shortcode',
						'shortcode' => 'pro_notice',
						'class'     => 'dfs-admin-sidebar',
					),
				),
			)
		);
	}
}
