<?php

/**
 * The Domain Mapping settings section.
 *
 * A top-level settings tab whose body is a hand-built React screen
 * (DomainMappingManager), not schema fields — mapping/unmapping talks
 * straight to its own REST endpoints (see HostnameMappings), so there is
 * nothing here for the Settings screen's own Save button to write. The single
 * marker field below is what the React side keys off of to render that
 * component instead of the generic field list — see Settings.jsx's
 * `isImportExportPanel` for the established pattern this follows.
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/admin
 */

namespace ThemeAtelier\DomainForSale\Admin\Views\Settings;

use ThemeAtelier\DomainForSale\Admin\Schema\SchemaRegistry;

if (! defined('ABSPATH')) {
    die;
} // Cannot access pages directly.

class DomainForSaleDomainMapping
{
    /**
     * Domain Mapping settings section.
     *
     * @param string $prefix The settings.
     * @return void
     */
    public static function section($prefix)
    {
        SchemaRegistry::createSection(
            $prefix,
            array(
                'id'     => 'domain-mapping',
                'title'  => esc_html__('Domain Mapping', 'domain-for-sale'),
                'fields' => array(
                    array(
                        'type'    => 'page_hint',
                        'content' => esc_html__('Point any domain you own at one of your domain listings or templates — visitors see that page with no redirect, the mapped domain stays in their address bar.', 'domain-for-sale'),
                    ),
                    // The marker the React side renders DomainMappingManager
                    // against. No `default`, so it never enters a save payload.
                    array(
                        'id'   => 'domain_mapping_manager',
                        'type' => 'domain_mapping_manager',
                    ),
                ),
            )
        );
    }
}
