<?php

/**
 * The main class for Settings configurations.
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/src/Admin/Views
 */

namespace ThemeAtelier\DomainForSale\Admin\Views;

use ThemeAtelier\DomainForSale\Admin\Views\Settings\DomainForSaleAssignTemplate;
use ThemeAtelier\DomainForSale\Admin\Views\Settings\DomainForSaleForm;
use ThemeAtelier\DomainForSale\Admin\Views\Settings\DomainForSaleSinglePage;
use ThemeAtelier\DomainForSale\Admin\Views\Settings\DomainForSaleAdvanced;
use ThemeAtelier\DomainForSale\Admin\Views\Settings\DomainForSaleBackup;
use ThemeAtelier\DomainForSale\Admin\Views\Settings\DomainForSaleDomainMapping;
use ThemeAtelier\DomainForSale\Admin\Schema\SchemaRegistry;
use ThemeAtelier\DomainForSale\Admin\Views\Settings\DomainForSalePayments;
use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;

if (! defined('ABSPATH')) {
	die;
} // Cannot access pages directly.

/**
 * Settings.
 */
class DomainForSaleSettings
{

	/**
	 * Create a settings page.
	 *
	 * @param string $prefix The settings.
	 * @return void
	 */
	public static function settings($prefix)
	{
		$capability = Helpers::domain_for_sale_dashboard_capability();
		SchemaRegistry::createOptions(
			$prefix,
			array(
				'menu_title'       => esc_html__('Global Settings', 'domain-for-sale'),
				'menu_type'        => 'submenu', // menu, submenu, options, theme, etc.
				'menu_slug'        => 'domain-for-sale-settings',
				'theme'            => 'light',
				'show_all_options' => false,
				'show_search'      => false,
				'show_footer'      => false,
				'show_bar_menu'    => false,
				'class'            => 'dfs-settings',
				'framework_title'  => esc_html__('Settings', 'domain-for-sale'),
				'menu_capability'  => $capability,
			)
		);
		DomainForSaleForm::section($prefix);
		// Registration order is the order the rail lists them in: Standard Page
		// first as the page most domains render, Assign Template under it as
		// the screen that sends some of them elsewhere.
		DomainForSaleSinglePage::section($prefix);
		DomainForSaleAssignTemplate::section($prefix);
		DomainForSalePayments::section($prefix);
		// After Payments (Escrow Settings is its last sub-tab) and before
		// Advanced, per how the rail should read.
		DomainForSaleDomainMapping::section($prefix);
		DomainForSaleAdvanced::section($prefix);
	}
}
