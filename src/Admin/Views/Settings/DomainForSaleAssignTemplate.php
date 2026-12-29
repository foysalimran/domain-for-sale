<?php

/**
 * "Assign Template" — which design draws which domains, as an ordered list.
 *
 * One screen replacing four controls that used to answer the same question in
 * three places: a site-wide default landing page, a site-wide default template,
 * two bulk actions that overwrote every domain, and a picker on each category.
 * The order of the rules on screen is the order they are consulted in, so the
 * whole policy is readable without knowing the resolver.
 *
 * See TemplateRules, which stores and matches them.
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/src/Admin/Views/Settings
 */

namespace ThemeAtelier\DomainForSale\Admin\Views\Settings;

use ThemeAtelier\DomainForSale\Admin\Schema\SchemaRegistry;
use ThemeAtelier\DomainForSale\Includes\DomainModel;
use ThemeAtelier\DomainForSale\Includes\TemplateRules;

if (! defined('ABSPATH')) {
    die;
} // Cannot access pages directly.

class DomainForSaleAssignTemplate
{
    /**
     * Register the section.
     *
     * @param string $prefix The settings key.
     * @return void
     */
    public static function section($prefix)
    {
        SchemaRegistry::createSection(
            $prefix,
            array(
                // Under Single Page beside Standard Page: both answer "what
                // does a domain's own URL show", and separating them into
                // unrelated corners of Settings is what sent a seller hunting
                // for the design rules under a screen about styling.
                'parent' => 'single_page',
                'title'  => esc_html__('Assign Template', 'domain-for-sale'),
                'fields' => array(

                    array(
                        'type'    => 'page_hint',
                        'content' => sprintf(
                            /* translators: %s: documentation link */
                            esc_html__('Decide which design draws which domains. Rules are read from the top down and the first one that matches wins — so put your exceptions above your catch-all. A domain no rule covers renders the standard single page. %s', 'domain-for-sale'),
                            '<a href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/general/') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('View documentation', 'domain-for-sale') . '</a>'
                        ),
                    ),

                    array(
                        'id'                     => TemplateRules::OPTION_KEY,
                        'type'                   => 'group',
                        'button_title'           => esc_html__('Add rule', 'domain-for-sale'),
                        // One rule in this build: a single catch-all is the
                        // whole of what a one-design site needs. A list of them,
                        // read top-down with exceptions above the catch-all, is
                        // what a segmented portfolio needs — and that is Pro.
                        'max'                    => 1,
                        'max_notice'             => esc_html__('More than one rule is available in the Pro version.', 'domain-for-sale'),
                        // The empty state says what the site does while it is
                        // empty, which is the only question a seller looking at
                        // an empty list actually has. No label above the list:
                        // the screen is called Assign Template and its intro
                        // line says what a rule is — a "Rules" heading would be
                        // the third time in a row.
                        'empty_message'          => esc_html__('No rules yet, so every domain renders the standard single page.', 'domain-for-sale'),
                        'accordion_title_prefix' => esc_html__('Rule:', 'domain-for-sale'),
                        'accordion_title_number' => true,
                        'fields'                 => array(

                            array(
                                'id'      => TemplateRules::ROW_MODE,
                                'type'    => 'button_set',
                                'title'   => esc_html__('Applies to', 'domain-for-sale'),
                                // Segmenting the catalogue is Pro. The two
                                // locked modes stay on screen — inert and
                                // badged — because "which domains" is the
                                // question this screen asks, and hiding the
                                // other two answers would make the control look
                                // like it only has one.
                                'options' => array(
                                    TemplateRules::MODE_ALL        => esc_html__('All domains', 'domain-for-sale'),
                                    TemplateRules::MODE_CATEGORIES => array(
                                        'text'     => esc_html__('Categories', 'domain-for-sale'),
                                        'pro_only' => true,
                                    ),
                                    TemplateRules::MODE_DOMAINS    => array(
                                        'text'     => esc_html__('Specific domains', 'domain-for-sale'),
                                        'pro_only' => true,
                                    ),
                                ),
                                'default' => TemplateRules::MODE_ALL,
                            ),

                            // Options are filled per request in SettingsRest,
                            // for the same reason every other design picker's
                            // are: this schema is assembled on requests where
                            // `init` has not registered the post type yet.
                            array(
                                'id'          => TemplateRules::ROW_DOMAINS,
                                'type'        => 'select',
                                'title'       => esc_html__('Domains', 'domain-for-sale'),
                                'options'     => array(),
                                'multiple'    => true,
                                'searchable'  => true,
                                'placeholder' => esc_html__('Choose domains', 'domain-for-sale'),
                                'dependency'  => array(TemplateRules::ROW_MODE, '==', TemplateRules::MODE_DOMAINS),
                                'desc'        => esc_html__('Only the domains named here.', 'domain-for-sale'),
                            ),

                            array(
                                'id'          => TemplateRules::ROW_CATEGORIES,
                                'type'        => 'select',
                                'title'       => esc_html__('Categories', 'domain-for-sale'),
                                'options'     => array(),
                                'multiple'    => true,
                                'searchable'  => true,
                                'placeholder' => esc_html__('Choose categories', 'domain-for-sale'),
                                'dependency'  => array(TemplateRules::ROW_MODE, '==', TemplateRules::MODE_CATEGORIES),
                                'desc'        => esc_html__('Domains filed under these categories, including their sub-categories.', 'domain-for-sale'),
                            ),

                            array(
                                'id'            => TemplateRules::ROW_TEMPLATE,
                                'type'          => 'select',
                                'title'         => esc_html__('Template', 'domain-for-sale'),
                                'options'       => array(),
                                'searchable'    => true,
                                'placeholder'   => esc_html__('Choose a design', 'domain-for-sale'),
                                'empty_message' => esc_html__('No templates yet. Build one under Templates first.', 'domain-for-sale'),
                                'desc'          => esc_html__('The design these domains render. Each page still shows its own name, price and status.', 'domain-for-sale'),
                            ),
                        ),
                    ),

                    // Says how many domains the rules above cannot reach, and
                    // offers to hand them back. Hidden when there are none.
                    array(
                        'id'    => 'template_overrides_notice',
                        'type'  => 'template_overrides',
                        'title' => esc_html__('Domains with their own template', 'domain-for-sale'),
                    ),

                    array(
                        'type'    => 'submessage',
                        'style'   => 'muted',
                        'content' => '<p style="margin:0;">'
                            . esc_html__('A domain can still override all of this: open it and set its own Template. Rules cover everything you have not decided one by one.', 'domain-for-sale')
                            . '</p>',
                    ),
                ),
            )
        );
    }
}
