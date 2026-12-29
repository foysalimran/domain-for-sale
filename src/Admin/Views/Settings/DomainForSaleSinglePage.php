<?php

/**
 * Settings for the global single page.
 *
 * Every domain that keeps the default "Use global single page" setting renders
 * from one template, so its look and its standing copy are configured once here
 * rather than per domain.
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/src/Admin/Views/Settings
 */

namespace ThemeAtelier\DomainForSale\Admin\Views\Settings;

use ThemeAtelier\DomainForSale\Admin\Schema\SchemaRegistry;
use ThemeAtelier\DomainForSale\Includes\DomainModel;

if (! defined('ABSPATH')) {
    die;
} // Cannot access pages directly.

class DomainForSaleSinglePage
{
    /**
     * Build a title_help tooltip body with a description + "Open Docs" link.
     *
     * @param string $desc Plain-text help description.
     * @return string
     */
    private static function help($desc)
    {
        return '<div class="domain-for-sale-info-label">' . esc_html($desc) . '</div> '
            . '<a class="tooltip_btn_primary" target="_blank" href="'
            . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/general/?ref=1') . '">'
            . esc_html__('Open Docs', 'domain-for-sale') . '</a>';
    }

    /**
     * Single page setting section.
     *
     * @param string $prefix The settings key.
     * @return void
     */
    public static function section($prefix)
    {
        // The group both screens sit in. No fields of its own: it is a parent
        // in the rail, and its two children are the panels.
        //
        // They are one subject split in two questions: Standard Page styles the
        // page a domain falls back to, and Assign Template decides which
        // domains fall back at all. Kept as separate panels because the first
        // is about a design and the second about the catalogue, and folding
        // either into the other is what made this area hard to read before.
        SchemaRegistry::createSection(
            $prefix,
            array(
                'id'    => 'single_page',
                'title' => esc_html__('Single Page', 'domain-for-sale'),
            )
        );

        SchemaRegistry::createSection(
            $prefix,
            array(
                'parent' => 'single_page',
                'title'  => esc_html__('Standard Page', 'domain-for-sale'),
                'fields' => array(

                    // Intro line with a docs link, rendered plain above the section cards.
                    array(
                        'type'    => 'page_hint',
                        'content' => sprintf(
                            /* translators: %s: documentation link */
                            esc_html__('Style the global single page — the view every domain uses unless it opts into its own Page Options template. %s', 'domain-for-sale'),
                            '<a href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/general/') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('View documentation', 'domain-for-sale') . '</a>'
                        ),
                    ),

                    // What surrounds the page and where it lives — as opposed
                    // to which page renders, which the band above owns.
                    array(
                        'type'  => 'heading',
                        'title' => esc_html__('Page setup', 'domain-for-sale'),
                    ),

                    // "Single page display" was removed in 3.7.0. A domain is
                    // its own record now and is rendered by the template that
                    // selects it, so the choice had nothing left to decide.
                    // Each domain keeps whatever this last resolved to — see
                    // DomainModel::frozen_view() — which is why removing the
                    // control re-points nothing. The stored `dfs-opt` value is
                    // deliberately left in place: it is what the freeze reads
                    // from on a site that has not migrated yet.
                    array(
                        'id'         => 'single_page_header_footer',
                        'type'       => 'switcher',
                        'title'      => esc_html__('Header And Footer In Single Domain', 'domain-for-sale'),
                        'text_on'    => esc_html__('Show', 'domain-for-sale'),
                        'text_off'   => esc_html__('Hide', 'domain-for-sale'),
                        'text_width' => 80,
                        'default'    => true,
                        'title_help' => '<div class="domain-for-sale-info-label">' . esc_html__('Enable this option to show header and footer.', 'domain-for-sale') . '</div><a class="tooltip_btn_primary" target="_blank" href="' . esc_url(DOMAIN_FOR_SALE_DEMO_URL . 'docs/general/#2-header-and-footer-in-single-domain') . '">' . esc_html__('Open Docs', 'domain-for-sale') . '</a>',
                    ),
                    array(
                        'id'          => 'single_domain_url_slug',
                        'type'        => 'text',
                        'title'       => esc_html__('Single domain URL slug', 'domain-for-sale'),
                        'default'     => 'domain',
                        'placeholder' => 'domain',
                        // Shows the slug in the shape of a real URL, so it is
                        // obvious what is being edited and what is fixed.
                        'prepend'     => trailingslashit(wp_parse_url(home_url(), PHP_URL_HOST) ?: 'example.com'),
                        'append'      => '/' . esc_html__('your-domain-com', 'domain-for-sale'),
                    ),

                    array(
                        'type'  => 'heading',
                        'title' => esc_html__('Appearance', 'domain-for-sale'),
                    ),

                    // The brand colour used to sit here. It was never only this
                    // page's — it paints the listings, filters and pagination
                    // too — so it now lives in General beside the other
                    // site-wide basics, split into Primary and Secondary.

                    array(
                        'id'      => 'single_page_width',
                        'type'    => 'slider',
                        'title'   => esc_html__('Content width', 'domain-for-sale'),
                        'min'     => 800,
                        'max'     => 1600,
                        'step'    => 10,
                        'unit'    => 'px',
                        'default' => 1120,
                        'title_help' => self::help(__('Maximum width of the page content, including the price card.', 'domain-for-sale')),
                    ),

                    // "Display forms as tabs" was briefly here. It is now "Make
                    // as Toggle Form", under Sales Forms → Form Builder →
                    // Payment form, beside the form whose title the left tab
                    // carries — one switch rather than two settings that had to
                    // agree with each other.

                    // The "Price card" group is gone from this tab: everything
                    // it held turned out to be a form's copy rather than the
                    // page's styling, and the heading went with the last field
                    // out. What remains here is what genuinely belongs to the
                    // page — its setup, its width, and the related grid.

                    // "Price note" moved to Settings → Sales Forms → Form
                    // Builder → Fixed price. It is the line above the payment
                    // form on a fixed-price domain, so it sits with the other
                    // sale-method copy. Key unchanged; see
                    // DomainForSaleForm::section().

                    // "Secondary button label" was removed in 3.8.0. Nothing
                    // read it — the outlined button it described was dropped
                    // when the card grew its own inline forms, and the setting
                    // outlived it. The stored value is left in the option
                    // untouched, so nothing is destroyed by its absence.

                    // "Checkout note" moved to Settings → Payments → Payment
                    // Form: it is the fine print under the payment form, so it
                    // belongs with the rest of that form's wording. The key is
                    // unchanged, so the saved value carried over as it was.

                    // The offer card's heading, intro and footnote moved to
                    // Settings → Offers → Offer Form for the same reason — they
                    // are that form's copy, not this page's styling. Keys
                    // unchanged; see DomainForSaleForm::section().

                    // "Transfer note" was removed in 3.8.0 with the highlighted
                    // panel it filled. It restated the Payment Form's checkout
                    // note a few pixels lower, so the page said the same thing
                    // twice in two different voices. The stored value is left
                    // in the option untouched, as with the other removals here.

                    array(
                        'type'  => 'heading',
                        'title' => esc_html__('Domain attributes', 'domain-for-sale'),
                    ),

                    // Key kept from when this switched a fixed facts table; it
                    // now shows or hides whichever display is chosen below.
                    array(
                        'id'         => 'single_page_facts',
                        'type'       => 'switcher',
                        'title'      => esc_html__('Show domain attributes', 'domain-for-sale'),
                        'default'    => true,
                        'desc'       => esc_html__('Shows key facts about the domain — such as its length and extension — under the description.', 'domain-for-sale'),
                        'title_help' => self::help(__('A fact the domain does not have is left out rather than shown empty.', 'domain-for-sale')),
                    ),

                    // Two looks for the same list. The summary line is what
                    // this build draws; Info boxes ships with the pro plugin,
                    // so its choice is locked and SettingsRest strips it on
                    // save (collect_pro_only_options).
                    array(
                        'id'         => 'single_page_attributes_style',
                        'type'       => 'button_set',
                        'title'      => esc_html__('Display style', 'domain-for-sale'),
                        'options'    => array(
                            'line' => esc_html__('Summary line', 'domain-for-sale'),
                            'boxes' => array('text' => esc_html__('Info boxes', 'domain-for-sale'), 'pro_only' => true),
                        ),
                        'default'    => 'line',
                        'dependency' => array('single_page_facts', '==', 'true'),
                        'desc'       => esc_html__('Summary line: one short line of text, e.g. "15 characters, .com". Info boxes: a row of labelled boxes, one per attribute.', 'domain-for-sale'),
                        'title_help' => self::help(__('Both styles show the attributes listed below, in the same order. Top Label is only shown in Info boxes; the summary line reads the values as a sentence.', 'domain-for-sale')),
                    ),

                    // Editable here, but only Character length and Extension
                    // are this build's: Age (an RDAP lookup), Offer count and
                    // Custom ship with the pro plugin. Their choices are locked
                    // in the picker and SettingsRest::free_attributes() drops
                    // any such row on save; the page skips them regardless.
                    array(
                        'id'         => 'single_page_domain_attributes',
                        'type'       => 'group',
                        'title'      => esc_html__('Domain Attributes', 'domain-for-sale'),
                        'max'        => 5,
                        'dependency' => array('single_page_facts', '==', 'true'),
                        'title_help' => self::help(__('Choose which facts to show and in what order — such as age, character length and extension.', 'domain-for-sale')),
                        'fields'     => array(
                            array(
                                'id'         => 'attributes_type',
                                'type'       => 'select',
                                'title'      => esc_html__('Attributes Type', 'domain-for-sale'),
                                'options'    => array(
                                    'length' => esc_html__('Character Length', 'domain-for-sale'),
                                    'extension' => esc_html__('Extension', 'domain-for-sale'),
                                    'age' => array('text' => esc_html__('Age', 'domain-for-sale'), 'pro_only' => true),
                                    'offer_count' => array('text' => esc_html__('Offer Count', 'domain-for-sale'), 'pro_only' => true),
                                    'custom' => array('text' => esc_html__('Custom', 'domain-for-sale'), 'pro_only' => true),
                                ),
                                'default'    => 'length',
                                'title_help' => esc_html__('Character Length, Extension, Age and Offer Count are filled in automatically for each domain. Custom shows the value you type below.', 'domain-for-sale'),
                            ),
                            array(
                                'id'         => 'top_label',
                                'type'       => 'text',
                                'title'      => esc_html__('Top Label', 'domain-for-sale'),
                                'title_help' => esc_html__('The small uppercase heading at the top of the box (e.g., AGE, LENGTH, EXTENSION). Left empty, the type\'s own name is used. Shown in Info boxes only.', 'domain-for-sale'),
                            ),
                            array(
                                'id'         => 'custom_value',
                                'type'       => 'text',
                                'title'      => esc_html__('Custom Value', 'domain-for-sale'),
                                'title_help' => esc_html__('The text shown for this attribute (e.g., "Premium" or "Since 2009").', 'domain-for-sale'),
                                'dependency' => array('attributes_type', 'any', 'custom'),
                            ),
                        ),
                        'default'    => array(
                            array('attributes_type' => 'length', 'top_label' => __('Length', 'domain-for-sale'), 'custom_value' => ''),
                            array('attributes_type' => 'extension', 'top_label' => __('Extension', 'domain-for-sale'), 'custom_value' => ''),
                        ),
                    ),

                    // "Output Product structured data" lives under Settings →
                    // General, not here: it never described this page alone,
                    // listings and archives being marked up from the same
                    // switch. The markup itself ships with the pro plugin, so
                    // this build shows the switch locked. See
                    // DomainForSaleForm::section().

                    array(
                        'type'  => 'heading',
                        'title' => esc_html__('Related domains', 'domain-for-sale'),
                    ),

                    array(
                        'id'         => 'single_page_related',
                        'type'       => 'switcher',
                        'title'      => esc_html__('Show related domains', 'domain-for-sale'),
                        'default'    => true,
                        'desc'       => esc_html__('Adds a section at the foot of the page listing other domains that share a category with this one.', 'domain-for-sale'),
                        'title_help' => self::help(__('Domains are matched on the categories set under Domain Options. A domain with no categories, or no category siblings, simply shows no section.', 'domain-for-sale')),
                    ),

                    array(
                        'id'         => 'single_page_related_title',
                        'type'       => 'text',
                        'title'      => esc_html__('Section heading', 'domain-for-sale'),
                        'default'    => esc_html__('Related domains', 'domain-for-sale'),
                        'dependency' => array('single_page_related', '==', 'true'),
                        'title_help' => self::help(__('The heading above the related domains grid.', 'domain-for-sale')),
                    ),

                    array(
                        'id'         => 'single_page_related_count',
                        'type'       => 'spinner',
                        'title'      => esc_html__('How many to show', 'domain-for-sale'),
                        'default'    => 3,
                        'min'        => 1,
                        'max'        => 12,
                        'dependency' => array('single_page_related', '==', 'true'),
                        'title_help' => self::help(__('The most recently published matches are shown, up to this many.', 'domain-for-sale')),
                    ),

                    // "Bidding" and "Status labels" moved to Settings → Offers
                    // in 3.8.0. Neither described this page: the bid note is
                    // the auction form's own small print (Offers → Bidding),
                    // and the reserved/sold messages replace whichever form the
                    // domain was selling through (Offers → Status Labels). All
                    // three keep their option keys, so the saved wording
                    // carried over untouched.

                    // "Hide sold domains" is a per-listing filter now, set
                    // under a listing's own Filter options rather than here.
                ),
            )
        );
    }
}
