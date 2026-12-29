<?php

/**
 * Views class for Shortcode generator options.
 *
 * @link       https://themeatelier.net
 * @since      1.0.0
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/src/Admin/Views/DomainForSaleMetaboxMainOptions
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin\Views\Metabox;

if (! defined('ABSPATH')) {
    exit; // Direct access is not allowed.
}

use ThemeAtelier\DomainForSale\Admin\Schema\SchemaRegistry;
use ThemeAtelier\DomainForSale\Includes\DomainModel;
use ThemeAtelier\DomainForSale\Includes\Placeholders;
use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;

class DomainForSalePageOptions
{

    /**
     * The `dfs_apply_on` modes that ship with Pro.
     *
     * Replacing a chosen page — one of them or several — is a Pro feature, and
     * this build carries none of the code that would carry it out: the frontend
     * applies `replace_theme` and nothing else. The values are still *listed* in
     * the editor so a seller can see what Pro adds, so this is the list every
     * gate reads from — the schema that locks the choices, the REST save that
     * refuses them, and the importer that drops them out of a file written on a
     * Pro site. One list rather than four copies of two strings, because a
     * fifth mode added to Pro later must not have to be remembered in four
     * places.
     *
     * @return array<int,string>
     */
    public static function pro_only_apply_modes(): array
    {
        return array('single_page', 'multi_page');
    }

    /**
     * Whether an `dfs_apply_on` value is one this build cannot honour.
     *
     * @param mixed $value Stored or incoming apply mode.
     * @return bool
     */
    public static function is_pro_apply_mode($value): bool
    {
        return is_string($value) && in_array($value, self::pro_only_apply_modes(), true);
    }

    /**
     * Create Option fields for the setting options.
     *
     * @param string $prefix Option setting key prefix.
     * @return void
     */
    public static function options($prefix)
    {
        // Main options
        SchemaRegistry::createSection(
            $prefix,
            array(
                'title'  => esc_html__('Page Options', 'domain-for-sale'),
                'fields' => array(
                    array(
                        // Not a saved value — this field stores nothing of its
                        // own. The id names the strip so the editor can
                        // remember which of its tabs was last open.
                        'id'   => 'page_options_tabs',
                        'type' => 'section_tab',
                        'tabs' => array(
                            array(
                                'title'  => esc_html__('Content Options', 'domain-for-sale'),
                                'fields' => array(
                                    // ── Domain ──────────────────────────────
                                    // Which domain's data this template shows —
                                    // and whether that is live or only a preview
                                    // depends on how the template is placed.
                                    //
                                    // Placed by shortcode, by replacing the
                                    // theme, or on specific pages, it is live:
                                    // those placements have no domain of their
                                    // own, so this is the only answer available
                                    // and Frontend renders straight from it.
                                    //
                                    // Drawing a domain's own landing page, it is
                                    // only the preview: that page belongs to a
                                    // domain, that domain's data is laid over
                                    // this design, and which domains get the
                                    // design is decided by the rules under
                                    // Settings → Single Page → Assign Template.
                                    //
                                    // Optional now — requiring it was the last
                                    // place that still assumed a template
                                    // belonged to one domain.
                                    //
                                    // Single, not multiple: a layout renders one
                                    // headline, price and sale status, so it
                                    // needs one unambiguous answer.
                                    array(
                                        'id'          => DomainModel::SELECTED_DOMAIN_KEY,
                                        // Not a plain select: the field also
                                        // creates and edits the domain in a
                                        // drawer, so a template can be set up
                                        // without leaving the page.
                                        'type'        => 'domain_select',
                                        'multiple'    => false,
                                        'title'       => esc_html__('Domain', 'domain-for-sale'),
                                        'subtitle'    => esc_html__('Optional. Which domain this design shows.', 'domain-for-sale'),
                                        'placeholder' => esc_html__('Select a Domain', 'domain-for-sale'),
                                        'options'     => 'dfs_domains',
                                        'default'     => '',
                                        'attributes'  => array(
                                            'style' => 'width: 260px;',
                                        ),
                                        'title_help'  => '<div class="domain-for-sale-info-label">' . esc_html__('Whose name, price and sale status fill this design. Used live wherever this template is placed by itself — a shortcode, a replaced theme, specific pages — because those placements have no domain of their own. Where the design draws a domain\'s own landing page, that domain supplies its data instead and this is only what the editor previews. It does not decide which domains use the design; that is Settings → Single Page → Assign Template.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/#content-options') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),

                                    // Muted, not a warning. Empty is a normal
                                    // state now — a design shared by a
                                    // portfolio names no domain at all — and
                                    // the old copy also spoke of "data saved
                                    // before the upgrade", which a template
                                    // created this morning has none of.
                                    //
                                    // Says what empty means for each placement,
                                    // because that is the only thing the answer
                                    // depends on.
                                    array(
                                        'type'       => 'notice',
                                        'style'      => 'muted',
                                        'content'    => '<p>' . esc_html__('No domain selected. Domains assigned this design supply their own name, price and status, so a shared design needs nothing here. A shortcode, a replaced theme or a specific page has no domain of its own — pick one for those placements, or they show only what is typed into the fields below.', 'domain-for-sale') . '</p>',
                                        'dependency' => array(DomainModel::SELECTED_DOMAIN_KEY, '==', ''),
                                    ),

                                    array(
                                        'id'      => 'dfs_layout_preset',
                                        'type'    => 'layout_preset',
                                        'title'   => esc_html__('Choose Template', 'domain-for-sale'),
                                        'class'   => 'domain-for-sale-layout-preset',
                                        'options' => array(
                                            'layout_01' => array(
                                                'image' => DOMAIN_FOR_SALE_DIR_URL . 'src/Frontend/assets/images/version-1.png',
                                                'text'  => esc_html__('Layout 01', 'domain-for-sale'),
                                                'option_demo_url'  => esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'layout-01/'),
                                            ),
                                            'layout_02' => array(
                                                'image' => DOMAIN_FOR_SALE_DIR_URL . 'src/Frontend/assets/images/version-2.png',
                                                'text'  => esc_html__('Layout 02', 'domain-for-sale'),
                                                'option_demo_url'  => esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'layout-02/'),
                                                'pro_only'        => true,
                                            ),
                                            'layout_03' => array(
                                                'image' => DOMAIN_FOR_SALE_DIR_URL . 'src/Frontend/assets/images/layout-3.svg',
                                                'text'  => esc_html__('Layout 03', 'domain-for-sale'),
                                                'option_demo_url'  => esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'layout-03/'),
                                                'pro_only'        => true,
                                            ),
                                        ),
                                        'default' => 'layout_01',
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Choose the landing page template. Some options below change depending on the selected template.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/#content-options') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),

                                    array(
                                        'id'      => 'dfs_apply_on',
                                        // Rendered in the editor's sidebar (see
                                        // SIDEBAR_CARDS): the explanation stays behind the ⓘ
                                        // rather than printing under the label, which in a
                                        // 360px column is three lines before the control.
                                        'hint_only'  => true,
                                        'type'    => 'select',
                                        'title'   => esc_html__('Apply Landing Page With', 'domain-for-sale'),
                                        'default' => 'shortcode',
                                        'class'   => 'dfs_apply_on',
                                        // The two page-replacement modes ship
                                        // with Pro. They stay listed so a
                                        // seller can see what Pro adds, but as
                                        // `pro_only` options rather than a
                                        // "(Pro)" suffix on an otherwise
                                        // ordinary choice: the suffix was only
                                        // wording, so both were selectable and
                                        // saved, and this build has no code to
                                        // apply either one.
                                        'options' => array(
                                            'shortcode'     => esc_html__('Shortcode', 'domain-for-sale'),
                                            'replace_theme' => esc_html__('Replace Theme', 'domain-for-sale'),
                                            'single_page'   => array(
                                                'text'     => esc_html__('Replace Specific Page', 'domain-for-sale'),
                                                'pro_only' => true,
                                            ),
                                            'multi_page'    => array(
                                                'text'     => esc_html__('Replace Multiple Pages', 'domain-for-sale'),
                                                'pro_only' => true,
                                            ),
                                        ),
                                        'attributes' => array(
                                            'style' => 'width: 200px;',
                                        ),
                                        'title_help' => '<div class="domain-for-sale-info-label">' . __('Choose how this template will be applied: Shortcode, Replace Current Theme, or Specific Page(s). Only one template can replace the current theme at a time.', 'domain-for-sale') . '</div><span><b>' . esc_html__('Note:', 'domain-for-sale') . '</b> ' . esc_html__('Shortcode can be pasted into any page/post. Replace Theme replaces your entire theme. Single/Multi pages allow page selection.', 'domain-for-sale') . '</span> <br /> <a class="tooltip_btn_primary" target="_blank" href="' . DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/#content-options?ref=1">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),

                                    array(
                                        'id'         => 'single_page',
                                        // Rendered in the editor's sidebar (see
                                        // SIDEBAR_CARDS): the explanation stays behind the ⓘ
                                        // rather than printing under the label, which in a
                                        // 360px column is three lines before the control.
                                        'hint_only'  => true,
                                        'type'       => 'select',
                                        'multiple'   => false,
                                        'title'      => esc_html__('Single Page', 'domain-for-sale'),
                                        'placeholder' => esc_html__('Select Page', 'domain-for-sale'),
                                        'options'    => 'dfs_non_applied_pages',
                                        'dependency' => array('dfs_apply_on', '==', 'single_page'),
                                        'attributes' => array(
                                            'style' => 'width: 200px;',
                                        ),
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Pick a single page where this template will replace the content.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/#content-options') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),

                                    array(
                                        'id'         => 'multi_page',
                                        // Rendered in the editor's sidebar (see
                                        // SIDEBAR_CARDS): the explanation stays behind the ⓘ
                                        // rather than printing under the label, which in a
                                        // 360px column is three lines before the control.
                                        'hint_only'  => true,
                                        'type'       => 'select',
                                        'multiple'   => true,
                                        'chosen'     => true,
                                        'title'      => esc_html__('Multi Page(s)', 'domain-for-sale'),
                                        'options'    => 'dfs_non_applied_pages',
                                        'dependency' => array('dfs_apply_on', '==', 'multi_page'),
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Pick multiple pages where this template will replace the content.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/#content-options') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),
                                    // ── Sale copy ───────────────────────────
                                    // Presentation, not domain data: the same
                                    // domain is pitched differently depending
                                    // on which layout is selling it, and these
                                    // read alongside the contact block and the
                                    // typography that styles them. They have
                                    // always lived here and the stored values
                                    // never moved, so restoring the fields
                                    // reconnects the editor to data that has
                                    // been rendering all along.
                                    // These two used to be shown or hidden by
                                    // `sale_method`. That field belongs to the
                                    // selected domain now and is not part of a
                                    // template's own data, so the condition
                                    // could never come true on a template
                                    // created after the split — the fields
                                    // would simply never appear. Both are
                                    // always offered instead, and the renderer
                                    // still picks whichever one the domain's
                                    // sale method calls for.
                                    array(
                                        'id'         => 'offer_tag',
                                        'type'       => 'text',
                                        'title'      => esc_html__('Offer Tag', 'domain-for-sale'),
                                        'subtitle'   => esc_html__('Used when the selected domain takes offers or bids.', 'domain-for-sale'),
                                        'default'    => esc_html__('Start your bid from {{startingPrice}}', 'domain-for-sale'),
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Custom text displayed when offers are enabled. Shown only if the domain this template renders is set to "Make an offer" or "Accepting bids".', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/#content-options') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                        'desc'       => '<b>' . esc_html__('Use placeholders:', 'domain-for-sale') . '</b> {price}, {startingPrice}, {highestPrice} ' . esc_html__('(number only) or', 'domain-for-sale') . ' {{price}}{{startingPrice}}, {{highestPrice}} ' . esc_html__('(with currency).', 'domain-for-sale'),
                                    ),

                                    array(
                                        'id'         => 'price_tag',
                                        'type'       => 'text',
                                        'title'      => esc_html__('Price Tag', 'domain-for-sale'),
                                        'subtitle'   => esc_html__('Used when the selected domain has a fixed price.', 'domain-for-sale'),
                                        'default'    => esc_html__('Price {{price}} Only', 'domain-for-sale'),
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Custom text displayed when fixed price is enabled. Shown only if the domain this template renders is set to "Fixed price".', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/#content-options') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                        'desc'       => '<b>' . esc_html__('Use placeholders:', 'domain-for-sale') . '</b> {price} ' . esc_html__('(number only) or', 'domain-for-sale') . ' {{price}} ' . esc_html__('(with currency).', 'domain-for-sale'),
                                    ),

                                    array(
                                        'id'         => 'sale_title',
                                        'type'       => 'text',
                                        'title'      => esc_html__('Sale Title', 'domain-for-sale'),
                                        'default'    => esc_html__('is for sale', 'domain-for-sale'),
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('The title text displayed under your domain name, e.g., "is for sale".', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/#content-options') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                        'dependency' => array('dfs_layout_preset', 'not-any', 'layout_03', 'any'),
                                    ),

                                    array(
                                        'id'         => 'sale_content',
                                        'type'       => 'wp_editor',
                                        'title'      => esc_html__('Sale Content', 'domain-for-sale'),
                                        'placeholders' => Placeholders::for_editor(),
                                        'placeholder_fields' => Placeholders::field_labels(),
                                        'default'    => esc_html__('The domain name (without content) is available for sale by its owner. Any offer you submit is binding for 7 days. If you require further information, contact me.', 'domain-for-sale'),
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Main description text shown on the sale page. You can include custom HTML or formatting.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/#content-options') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),

                                    array(
                                        'id'         => 'contact_title',
                                        'type'       => 'text',
                                        'title'      => esc_html__('Contact Title', 'domain-for-sale'),
                                        'default'    => esc_html__('Contact Info:', 'domain-for-sale'),
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Heading displayed above the contact information list.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/#content-options') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),

                                    array(
                                        'id'      => 'contact_infos',
                                        'type'    => 'repeater',
                                        'title'   => esc_html__('Contact Information\'s', 'domain-for-sale'),
                                        'fields'  => array(
                                            array(
                                                'id'    => 'contactinfos-label',
                                                'type'  => 'text',
                                                'title' => esc_html__('Contact Info Label', 'domain-for-sale'),
                                            ),
                                            array(
                                                'id'    => 'contactinfos-text',
                                                'type'  => 'text',
                                                'title' => esc_html__('Contact Info', 'domain-for-sale'),
                                            ),
                                        ),
                                        'default' => array(
                                            array(
                                                'contactinfos-label' => esc_html__('Email:', 'domain-for-sale'),
                                                'contactinfos-text' => get_option('admin_email'),
                                            ),
                                        ),
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Add one or more contact details (email, phone, etc.) with a label to display on the sale page.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/#content-options') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),

                                    array(
                                        'id'         => 'domain_attributes',
                                        'type'       => 'group',
                                        'title'      => esc_html__('Domain Attributes', 'domain-for-sale'),
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Configure the key highlights of your domain, such as age, character length, and TLD. These appear as featured info boxes in Layout 03.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/#content-options') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                        'max'   => 5,
                                        'dependency' => array('dfs_layout_preset', '==', 'layout_03', 'any'),
                                        'fields'     => array(
                                            array(
                                                'id'      => 'attributes_type',
                                                'type'    => 'select',
                                                'title'   => esc_html__('Attributes Type', 'domain-for-sale'),
                                                'options' => array(
                                                    'age'       => esc_html__('Age', 'domain-for-sale'),
                                                    'length'    => esc_html__('Length', 'domain-for-sale'),
                                                    'extension' => esc_html__('Extension', 'domain-for-sale'),
                                                    'offer_count'  => esc_html__('Offer Count', 'domain-for-sale'),
                                                    'custom'    => esc_html__('Custom', 'domain-for-sale'),
                                                ),
                                                'default'    => 'age',
                                                'attributes' => array(
                                                    'style' => 'width: 200px;',
                                                ),
                                                'title_help' => esc_html__('Select the type of information to display. "Age," "Length," and "Extension" can be automated, while "Keywords" and "Custom" are manually defined.', 'domain-for-sale'),
                                            ),
                                            array(
                                                'id'         => 'top_label',
                                                'type'       => 'text',
                                                'title'      => esc_html__('Top Label', 'domain-for-sale'),
                                                'title_help' => esc_html__('The small uppercase heading at the top of the box (e.g., AGE, LENGTH, EXTENSION).', 'domain-for-sale'),
                                            ),
                                            array(
                                                'id'         => 'custom_value',
                                                'type'       => 'text',
                                                'title'      => esc_html__('Custom Value', 'domain-for-sale'),
                                                'title_help' => esc_html__('The primary bold text (e.g., "11 yrs" or ".com"). If using Keywords or Custom, enter your text here.', 'domain-for-sale'),
                                                'dependency' => array('attributes_type', 'any', 'custom'),
                                            ),
                                        ),
                                        'default' => array(
                                            array(
                                                'attributes_type'   => 'age',
                                                'top_label'   => 'Age',
                                                'custom_value'    => '',
                                            ),
                                            array(
                                                'attributes_type'   => 'length',
                                                'top_label'   => 'Length',
                                                'custom_value'    => '',
                                            ),
                                            array(
                                                'attributes_type'   => 'extension',
                                                'top_label'   => 'Extension',
                                                'custom_value'    => '',
                                            ),
                                            array(
                                                'attributes_type'   => 'offer_count',
                                                'top_label'   => 'Offers',
                                                'custom_value'    => '',
                                            ),
                                        ),
                                    ),

                                    array(
                                        'id'         => 'more_domain_title',
                                        'type'       => 'text',
                                        'title'      => esc_html__('More Domain Title', 'domain-for-sale'),
                                        'default'    => esc_html__('More Domains', 'domain-for-sale'),
                                        'dependency' => array('dfs_layout_preset', '==', 'layout_02', 'any'),
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Heading for the recommended/more domains section. Only visible in Layout 02.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/#content-options') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),

                                    // ── Recommended Domain source ───────────
                                    // Three ways to fill the section, from
                                    // least to most manual. Presented as cards
                                    // rather than a radio row so each one can
                                    // say what it actually does.
                                    array(
                                        'id'       => 'recommended_domain_source',
                                        'type'     => 'radio_cards',
                                        'title'    => esc_html__('Which domains should appear here?', 'domain-for-sale'),
                                        'subtitle' => esc_html__('Pick how this section decides what to show.', 'domain-for-sale'),
                                        'options'  => array(
                                            'related' => array(
                                                'title' => esc_html__('Related domains (automatic)', 'domain-for-sale'),
                                                'desc'  => esc_html__('Shows your other domains that share a category with the domain on this page. The list keeps itself up to date as you add, categorise or sell domains.', 'domain-for-sale'),
                                            ),
                                            'selected' => array(
                                                'title' => esc_html__('Choose domains myself', 'domain-for-sale'),
                                                'desc'  => esc_html__('Hand-pick which of your domains to show. Search by name and select as many as you like.', 'domain-for-sale'),
                                            ),
                                            'manual' => array(
                                                'title' => esc_html__('Type them in by hand', 'domain-for-sale'),
                                                'desc'  => esc_html__('Enter a name, link and description for each one yourself — useful for domains that are not managed in this plugin.', 'domain-for-sale'),
                                            ),
                                        ),
                                        // Stays "manual" so a template saved
                                        // before this field existed keeps
                                        // showing the list it already has.
                                        'default'    => 'manual',
                                        'dependency' => array('dfs_layout_preset', 'any', 'layout_02,layout_03', 'any'),
                                    ),

                                    array(
                                        'type'       => 'notice',
                                        'style'      => 'muted',
                                        'content'    => '<p>' . esc_html__('Domains are matched using the categories set on the domain this template renders. Give your domains categories under Domains → Categories to control what appears here.', 'domain-for-sale') . '</p>',
                                        'dependency' => array('dfs_layout_preset|recommended_domain_source', 'any|==', 'layout_02,layout_03|related', 'any'),
                                    ),

                                    array(
                                        'id'          => 'recommended_domains',
                                        'type'        => 'select',
                                        'multiple'    => true,
                                        // Forces the search box regardless of
                                        // how many domains exist — typing a
                                        // name is the expected way in here.
                                        'search'      => true,
                                        'title'       => esc_html__('Domains to show', 'domain-for-sale'),
                                        'subtitle'    => esc_html__('Search and select. They appear in the order you pick them.', 'domain-for-sale'),
                                        'options'     => 'dfs_domains',
                                        'placeholder' => esc_html__('Search your domains…', 'domain-for-sale'),
                                        'empty_message' => esc_html__('No domains found', 'domain-for-sale'),
                                        'default'     => array(),
                                        'dependency'  => array('dfs_layout_preset|recommended_domain_source', 'any|==', 'layout_02,layout_03|selected', 'any'),
                                        'title_help'  => '<div class="domain-for-sale-info-label">' . esc_html__('Only domains added under Domains appear in this list. Sold domains are moved to the bottom automatically, and the domain this template renders is never shown alongside itself.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/#content-options') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),

                                    array(
                                        'id'         => 'recommended_domain_count',
                                        'type'       => 'number',
                                        'title'      => esc_html__('How many to show', 'domain-for-sale'),
                                        'subtitle'   => esc_html__('The most that will be listed at once.', 'domain-for-sale'),
                                        'min'        => 1,
                                        'max'        => 12,
                                        'step'       => 1,
                                        'default'    => 4,
                                        'dependency' => array('dfs_layout_preset|recommended_domain_source', 'any|==', 'layout_02,layout_03|related', 'any'),
                                        'title_help' => '<div class="domain-for-sale-info-label">' . sprintf(
                                            /* translators: 1: default count, 2: maximum count. */
                                            esc_html__('Defaults to %1$d and can go up to %2$d. If fewer domains match, only those are shown.', 'domain-for-sale'),
                                            4,
                                            12
                                        ) . '</div>',
                                    ),

                                    // Number + unit on one row, the shape the
                                    // rest of the plugin uses for a measured
                                    // value. Applies to both automatic and
                                    // hand-picked lists — the hand-typed rows
                                    // carry their own text and are left alone.
                                    array(
                                        'id'         => 'recommended_description',
                                        'type'       => 'field_group',
                                        'inline'     => true,
                                        'title'      => esc_html__('Description length', 'domain-for-sale'),
                                        'subtitle'   => esc_html__('How much of each domain\'s description to show. Leave empty to show all of it.', 'domain-for-sale'),
                                        'dependency' => array('dfs_layout_preset|recommended_domain_source', 'any|any', 'layout_02,layout_03|related,selected', 'any'),
                                        'fields'     => array(
                                            array(
                                                'id'          => 'recommended_description_length',
                                                'type'        => 'number',
                                                'min'         => 0,
                                                'step'        => 1,
                                                'default'     => 20,
                                                'placeholder' => esc_html__('All', 'domain-for-sale'),
                                            ),
                                            array(
                                                'id'      => 'recommended_description_unit',
                                                'type'    => 'select',
                                                'default' => 'words',
                                                'options' => array(
                                                    'words' => esc_html__('words', 'domain-for-sale'),
                                                    'characters' => esc_html__('characters', 'domain-for-sale'),
                                                    'lines' => esc_html__('lines', 'domain-for-sale'),
                                                ),
                                            ),
                                        ),
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Each entry shows the Description written on that domain. Words and characters cut the text and add an ellipsis. Lines keep the whole description but show only the first few, fading the rest out — the count stays exact on every screen size. A domain with no description falls back to a short line about how it is being sold.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/#content-options') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),

                                    array(
                                        'id'         => 'more_domains',
                                        'type'       => 'group',
                                        'title'      => esc_html__('Recommended Domain', 'domain-for-sale'),
                                        'dependency' => array('dfs_layout_preset|recommended_domain_source', 'any|==', 'layout_02,layout_03|manual', 'any'),
                                        'max'        => 4,
                                        'fields'     => array(
                                            array(
                                                'id'         => 'moredomains-title',
                                                'type'       => 'text',
                                                'title'      => esc_html__('Domain name', 'domain-for-sale'),
                                                'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Enter the domain name you want to showcase in this section.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/#content-options') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                            ),
                                            array(
                                                'id'         => 'moredomains-link',
                                                'type'       => 'link',
                                                'title'      => esc_html__('Domain link', 'domain-for-sale'),
                                                'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Provide the URL where users can visit or inquire about this domain.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/#content-options') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                            ),
                                            array(
                                                'id'         => 'moredomains-content',
                                                'type'       => 'textarea',
                                                'title'      => esc_html__('About domain', 'domain-for-sale'),
                                                'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Write a brief description or details about the domain to help potential buyers understand its value.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/#content-options') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                            ),
                                        ),
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Add a list of additional/recommended domains with name, link, and description. Visible only in Layout 02.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/#content-options') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),
                                )
                            ),
                            array(
                                'title'  => esc_html__('Style Options', 'domain-for-sale'),
                                'fields' => array(
                                    array(
                                        'id'         => 'color_scheme_type',
                                        'type'       => 'radio',
                                        'title'      => esc_html__('Color Scheme Type', 'domain-for-sale'),
                                        'inline'     => true,
                                        'options'    => array(
                                            'pre_defined' => esc_html__('Pre Defined', 'domain-for-sale'),
                                            'custom'      => esc_html__('Custom', 'domain-for-sale'),
                                        ),
                                        'default'    => 'pre_defined',
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Select whether to use a predefined color scheme or create a custom one.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/?ref=1#style-options">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),

                                    array(
                                        'id'         => 'color_scheme',
                                        'type'       => 'color_scheme_select',
                                        'title'      => esc_html__('Select Pre Defined Color Scheme', 'domain-for-sale'),
                                        // Each option's primary/secondary pair powers a pure-CSS two-tone
                                        // preview (no image assets). Keys match the frontend templates'
                                        // scheme map, so saved values ('1'–'4') stay backward compatible.
                                        'options'    => array(
                                            '4' => array('primary' => '#1abc9c', 'secondary' => '#199e83'),
                                            '1' => array('primary' => '#44dc46', 'secondary' => '#3bbf3d'),
                                            '2' => array('primary' => '#C57229', 'secondary' => '#9B1210'),
                                            '3' => array('primary' => '#e74c3c', 'secondary' => '#d21414'),
                                        ),
                                        'default'    => '4',
                                        'dependency' => array('color_scheme_type', '==', 'pre_defined'),
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Pick from predefined color schemes for your template design.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/?ref=1#style-options">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),

                                    array(
                                        'id'         => 'custom_scheme',
                                        'type'       => 'color_group',
                                        'title'      => esc_html__('Use Custom Color', 'domain-for-sale'),
                                        'options'    => array(
                                            'primary'   => esc_html__('Primary', 'domain-for-sale'),
                                            'secondary' => esc_html__('Secondary', 'domain-for-sale'),
                                        ),
                                        // Seeded from the global pair, so switching to
                                        // Custom starts from the site's own brand
                                        // instead of an unrelated green. A default is
                                        // only ever shown where nothing is saved, so a
                                        // template with hand-picked colours keeps them
                                        // and a later change to the global pair cannot
                                        // reach them.
                                        'default'    => Helpers::brand_scheme(),
                                        'dependency' => array('color_scheme_type', '==', 'custom'),
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Define your own primary and secondary colors for the template.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/?ref=1#style-options">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),

                                    array(
                                        'id'         => 'container_width',
                                        'type'       => 'slider',
                                        'min'        => 800,
                                        'max'        => 2000,
                                        'step'       => 10,
                                        'unit'       => 'px',
                                        'default'    => 1140,
                                        'title'      => esc_html__('Container Width', 'domain-for-sale'),
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Adjust the maximum width of the container for your layout.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/?ref=1#style-options">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                        'dependency' => array('dfs_layout_preset', '!=', 'layout_03', true),
                                    ),

                                    array(
                                        'id'         => 'dfs_gap',
                                        'type'       => 'slider',
                                        'min'        => 0,
                                        'max'        => 300,
                                        'step'       => 1,
                                        'unit'       => 'px',
                                        'default'    => 30,
                                        'title'      => esc_html__('Gap Between Columns', 'domain-for-sale'),
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Set the spacing between columns in your layout.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . DOMAIN_FOR_SALE_DEMO_URL . 'docs-category/getting-started/?ref=1">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                        'dependency' => array('dfs_layout_preset', '!=', 'layout_03', true),
                                    ),

                                    array(
                                        'id'               => 'dfs-background',
                                        'type'             => 'background',
                                        'title'            => esc_html__('Body Background Image', 'domain-for-sale'),
                                        'background_color' => false,
                                        'default'          => array(
                                            'background-position'   => 'center center',
                                            'background-repeat'     => 'repeat-x',
                                            'background-attachment' => 'fixed',
                                            'background-size'       => 'cover',
                                        ),
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Upload or configure a background image for the body area. Supports position, repeat, attachment, and size settings.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/?ref=1#style-options">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                        'dependency' => array('dfs_layout_preset', '!=', 'layout_03', true),
                                    ),

                                    array(
                                        'id'         => 'dfs-overlay',
                                        'type'       => 'color',
                                        'title'      => esc_html__('Background Overlay', 'domain-for-sale'),
                                        'default'    => 'rgba(0,0,0,0.7)',
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Add a color overlay above the background image to improve readability of text.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/?ref=1#style-options">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                        'dependency' => array('dfs_layout_preset', '!=', 'layout_03', true),
                                    ),
                                    array(
                                        'id'         => 'layout_background',
                                        'type'       => 'color',
                                        'title'      => esc_html__('Background Color', 'domain-for-sale'),
                                        'default'    => '#FAF9F6',
                                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Add a color overlay above the background image to improve readability of text.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/?ref=1#style-options">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                        'dependency' => array('dfs_layout_preset', '==', 'layout_03', true),
                                    ),
                                )
                            ),
                            array(
                                'title'  => esc_html__('Typography', 'domain-for-sale'),
                                'fields' => array(
                                    array(
                                        'id'          => 'body_typo',
                                        'type'        => 'typography',
                                        'title'       => esc_html__('Body', 'domain-for-sale'),
                                        'text_align'  => false,
                                        'letter_spacing' => false,
                                        'color'       => false,
                                        'subset'      => false,
                                        'default'     => array(
                                            'type'             => 'google',
                                            'color'            => '',
                                        ),
                                        'title_help'  => '<div class="domain-for-sale-info-label">' . esc_html__('Set the typography for the body text across the website. You can adjust font, size, and line height for different devices.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/?ref=1#typography">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),

                                    array(
                                        'id'          => 'domain_name_typo',
                                        'type'        => 'typography',
                                        'title'       => esc_html__('Domain Name', 'domain-for-sale'),
                                        'text_align'  => false,
                                        'letter_spacing' => false,
                                        'subset'      => false,
                                        'default'     => array(
                                            'type'             => 'google',
                                            'color'            => '',
                                        ),
                                        'title_help'  => '<div class="domain-for-sale-info-label">' . esc_html__('Set the typography for the domain name display. Choose font, size, and responsive scaling.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/?ref=1#typography">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),

                                    array(
                                        'id'          => 'sale_title_typo',
                                        'type'        => 'typography',
                                        'title'       => esc_html__('Sale Title', 'domain-for-sale'),
                                        'text_align'  => false,
                                        'letter_spacing' => false,
                                        'subset'      => false,
                                        'default'     => array(
                                            'type'             => 'google',
                                            'color'            => '',
                                        ),
                                        'title_help'  => '<div class="domain-for-sale-info-label">' . esc_html__('Customize the typography for the sale title section. Adjust font and size for desktop, tablet, and mobile.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/?ref=1#typography">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),
                                    array(
                                        'id'          => 'dfs_form_title',
                                        'type'        => 'typography',
                                        'title'       => esc_html__('Form Title', 'domain-for-sale'),
                                        'text_align'  => false,
                                        'letter_spacing' => false,
                                        'subset'      => false,
                                        'hover_color' => true,
                                        'default'     => array(
                                            'type'             => 'google',
                                            'color'            => '',
                                            'hover_color'      => '',
                                        ),
                                        'title_help'  => '<div class="domain-for-sale-info-label">' . esc_html__('Set the typography for the form title. Hover color option is also available.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/?ref=1#typography">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),
                                    array(
                                        'id'          => 'recommendation_title_typo',
                                        'type'        => 'typography',
                                        'title'       => esc_html__('Recommendation Title', 'domain-for-sale'),
                                        'text_align'  => false,
                                        'letter_spacing' => false,
                                        'subset'      => false,
                                        'default'     => array(
                                            'type'             => 'google',
                                            'color'            => '',
                                        ),
                                        'dependency'  => array('dfs_layout_preset', '==', 'layout_02', 'any'),
                                        'title_help'  => '<div class="domain-for-sale-info-label">' . esc_html__('Set the typography for recommendation titles displayed under "More Domains" section.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/?ref=1#typography">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),

                                    array(
                                        'id'          => 'recommendation_domain_name_typo',
                                        'type'        => 'typography',
                                        'title'       => esc_html__('Recommendation Domain Name', 'domain-for-sale'),
                                        'text_align'  => false,
                                        'letter_spacing' => false,
                                        'subset'      => false,
                                        'hover_color' => true,
                                        'default'     => array(
                                            'type'             => 'google',
                                            'color'            => '',
                                            'hover_color'      => '',
                                        ),
                                        'dependency'  => array('dfs_layout_preset', '==', 'layout_02', 'any'),
                                        'title_help'  => '<div class="domain-for-sale-info-label">' . esc_html__('Set the typography for the recommendation domain names. Hover color option is also available.', 'domain-for-sale') . '</div> <a class="tooltip_btn_primary" target="_blank" href="' . DOMAIN_FOR_SALE_DEMO_URL . 'docs/all-domains/?ref=1#typography">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                                    ),
                                )
                            )
                        )
                    )
                )
            )
        );
    }

}
