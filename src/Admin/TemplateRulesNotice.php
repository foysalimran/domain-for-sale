<?php

namespace ThemeAtelier\DomainForSale\Admin;

use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;
use ThemeAtelier\DomainForSale\Includes\TemplateRules;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Tells the seller that template rules kept from Pro are not applied.
 *
 * A site that wrote rules by category or by named domains under Domain For
 * Sale Pro keeps them stored when only the free plugin runs, but the free
 * plugin applies only the all-domains rule (TemplateRules::applicable()).
 * Shown on the plugin's own screens while such rules exist.
 */
final class TemplateRulesNotice
{
    /**
     * @param \WP_Screen|null $screen Current screen.
     * @return void
     */
    public static function on_screen($screen): void
    {
        if (! is_object($screen) || ! isset($screen->id)) {
            return;
        }
        $id = (string) $screen->id;
        if ('toplevel_page_domain-for-sale' !== $id && 0 !== strpos($id, 'domain-for-sale_page_')) {
            return;
        }
        if (! current_user_can(Helpers::domain_for_sale_dashboard_capability()) || ! TemplateRules::held()) {
            return;
        }
        // Added at in_admin_header: these screens remove every admin_notices
        // callback at admin_print_scripts (Assets::suppress_admin_notices()),
        // and in_admin_header runs after that, just before notices print.
        add_action('in_admin_header', static function () {
            add_action('admin_notices', array(__CLASS__, 'render'));
        });
    }

    /**
     * @return void
     */
    public static function render(): void
    {
        echo '<div class="notice notice-info"><p>'
            . esc_html__('Some template rules (by category or domain) need Domain For Sale Pro and aren\'t applied. Your settings are saved.', 'domain-for-sale')
            . '</p></div>';
    }
}
