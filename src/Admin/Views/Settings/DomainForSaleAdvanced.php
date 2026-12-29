<?php

/**
 * The Advanced setting configurations.
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/admin
 */

namespace ThemeAtelier\DomainForSale\Admin\Views\Settings;

use ThemeAtelier\DomainForSale\Admin\Schema\SchemaRegistry;

if (! defined('ABSPATH')) {
	die;
} // Cannot access pages directly.

/**
 * The Layout building class.
 */
class DomainForSaleAdvanced
{

	/**
	 * Advanced setting section.
	 *
	 * @param string $prefix The settings.
	 * @return void
	 */
	public static function section($prefix)
	{
		SchemaRegistry::createSection(
			$prefix,
			array(
				'title'  => esc_html__('Advanced', 'domain-for-sale'),
				'fields' => array(
					// Intro line with a docs link, rendered plain above the section cards.
					array(
						'type'    => 'page_hint',
						'content' => sprintf(
							/* translators: %s: documentation link */
							esc_html__('Add your own CSS and JavaScript, and choose what happens to your data when the plugin is removed. %s', 'domain-for-sale'),
							'<a href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/advanced/') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('View documentation', 'domain-for-sale') . '</a>'
						),
					),
					array(
						'id'  => 'dfs-custom-css',
						'type'  => 'code_editor',
						'title' => esc_html__('Custom CSS', 'domain-for-sale'),
						'settings' => array(
							'theme' => 'mbo',
							'mode'  => 'css',
						),
						'title_help' =>
						'<div class="domain-for-sale-info-label">'
							. esc_html__('Add your own CSS rules here to style the domain for sale page without modifying theme files.', 'domain-for-sale') .
							'</div> <a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/advanced/?ref=1') . '">'
							. esc_html__('Open Docs', 'domain-for-sale') . '</a>',
					),

					array(
						'id'  => 'dfs-custom-js',
						'type'  => 'code_editor',
						'title' => esc_html__('Custom JavaScript', 'domain-for-sale'),
						'settings' => array(
							'theme' => 'mbo',
							'mode'  => 'js',
						),
						'title_help' =>
						'<div class="domain-for-sale-info-label">'
							. esc_html__('Insert custom JavaScript for extra functionality or tracking. Be careful — incorrect code may break the site.', 'domain-for-sale') .
							'</div> <a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/advanced/?ref=1') . '">'
							. esc_html__('Open Docs', 'domain-for-sale') . '</a>',
					),

					array(
						'type'  => 'heading',
						'title' => esc_html__('Analytics', 'domain-for-sale'),
					),
					array(
						'id'       => 'analytics_exclude_editors',
						'type'     => 'switcher',
						'title'    => esc_html__('Exclude logged-in administrators/editors from analytics', 'domain-for-sale'),
						'default'  => false,
						'desc'     => esc_html__('Administrators are never counted. Turn this on to also leave out editors and anyone who manages domains while logged in. Other logged-in users, such as customers, are still counted.', 'domain-for-sale'),
					),
					array(
						'id'       => 'analytics_retention_days',
						'type'     => 'spinner',
						'title'    => esc_html__('Keep detailed analytics for (days)', 'domain-for-sale'),
						'default'  => 90,
						'min'      => 7,
						'max'      => 3650,
						'desc'     => esc_html__('Individual visit records older than this are deleted in the background. Daily totals on the dashboard are kept permanently, and offers are never deleted.', 'domain-for-sale'),
					),

					array(
						'id'      => 'cleanup_data_deletion',
						'type'    => 'checkbox',
						'title'   => esc_html__('Clean-up Data on Deletion', 'domain-for-sale'),
						'title_help' =>
						'<div class="domain-for-sale-info-label">'
							. esc_html__('Enable this option if you want the plugin to completely remove all its data when uninstalled. Use with caution — this cannot be undone.', 'domain-for-sale') .
							'</div> <a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/advanced/?ref=1') . '">'
							. esc_html__('Open Docs', 'domain-for-sale') . '</a>',
					),
				),
			)
		);

		SchemaRegistry::createSection(
			$prefix,
			array(
				'title'  => esc_html__('Import/Export', 'domain-for-sale'),
				'fields' => array(
					// Intro line with a docs link, rendered plain above the panel.
					array(
						'type'    => 'page_hint',
						'content' => sprintf(
							/* translators: %s: documentation link */
							esc_html__('Move your settings, listings, and offers between sites, or keep a backup of them. %s', 'domain-for-sale'),
							'<a href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/advanced/') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('View documentation', 'domain-for-sale') . '</a>'
						),
					),
					array(
						'id'   => 'settings_import_export',
						'type' => 'settings_import_export',
					),
				),
			)
		);
	}
}
