<?php

/**
 * The listing editor's "Buyer controls" tab — what a visitor may narrow for
 * themselves once the listing has loaded.
 *
 * The Domains tab decides which domains exist in the listing at all; nothing
 * here can widen that set, only filter within it.
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/src/Admin/Views/Metabox
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin\Views\Metabox;

use ThemeAtelier\DomainForSale\Admin\Schema\SchemaRegistry;
use ThemeAtelier\DomainForSale\Includes\ListingModel;

if (! defined('ABSPATH')) {
    die;
}

class BuyerControls
{
    /**
     * Build a title_help tooltip body with a description + "Open Docs" link.
     *
     * @param string $desc   Plain-text help description.
     * @param string $anchor Docs anchor for the field.
     * @return string
     */
    private static function help($desc, $anchor = '')
    {
        $url = DOMAIN_FOR_SALE_DEMO_URL . 'docs/domain-listing/' . $anchor . '?ref=1';
        return '<div class="domain-for-sale-info-desc">' . esc_html($desc) . '</div> '
            . '<a class="tooltip_btn_primary" target="_blank" href="' . esc_url($url) . '">'
            . esc_html__('Open Docs', 'domain-for-sale') . '</a>';
    }

    /**
     * One switch per buyer-facing filter.
     *
     * A row of independent switches rather than one multi-select: a seller
     * turning Category off should not have to re-confirm the other six, and a
     * switch says "on" or "off" where an unpicked chip in a button set could
     * equally mean "not chosen yet".
     *
     * @param array $defaults The listing defaults.
     * @return array<int,array>
     */
    private static function filter_switches(array $defaults, bool $pro): array
    {
        $descriptions = ListingModel::buyer_filter_descriptions();
        $fields       = array();

        foreach (ListingModel::buyer_filter_options() as $facet => $label) {
            if (ListingModel::is_pro_filter($facet) !== $pro) {
                continue;
            }

            $id = 'buyer_filter_' . $facet;

            $field = array(
                'id'      => $id,
                'type'    => 'switcher',
                'title'   => $label,
                'desc'    => $descriptions[$facet] ?? '',
                'default' => $defaults[$id] ?? false,
            );

            // Kept even though the group above already carries the lock. The
            // renderer ignores it here (see options()), but it is the marker
            // the rest of the codebase reads a locked field by, and it starts
            // working the day the renderer learns to walk nested fields.
            if ($pro) {
                $field['class'] = 'switcher_pro_only';
            }

            $fields[] = $field;
        }

        return $fields;
    }

    /**
     * Listing ids whose feature ships with the pro plugin.
     *
     * Read by {@see \ThemeAtelier\DomainForSale\Admin\Rest\PostsRest} to drop
     * these before a listing's meta is written, so the locked controls in the
     * editor cannot be worked around by posting the ids directly.
     *
     * The buyer-filter switches are derived rather than listed, so adding a
     * facet to {@see ListingModel::free_filters()} moves it out of this set
     * with no second edit.
     *
     * @return array<int,string>
     */
    public static function pro_only_ids(): array
    {
        $ids = array(
            // Buttons vs dropdowns is how the facet panel is drawn, and the
            // panel ships with Pro.
            'filter_display',
            // The grid/list toggle. `default_layout` is deliberately absent —
            // choosing the opening view stays a Free control.
            'allow_layout_switch',
            // "Showing 8 of 18 domains", which reports what the panel narrowed.
            'show_result_count',
            // Which order the listing opens in. The sort dropdown itself stays
            // free — this is only the seller's choice of starting point.
            'default_sort',
        );

        foreach (array_keys(ListingModel::buyer_filter_options()) as $facet) {
            if (ListingModel::is_pro_filter($facet)) {
                $ids[] = 'buyer_filter_' . $facet;
            }
        }

        return $ids;
    }

    /**
     * Create Option fields for the setting options.
     *
     * @param string $prefix Option setting key prefix.
     * @return void
     */
    public static function options($prefix)
    {
        $defaults = ListingModel::defaults();

        SchemaRegistry::createSection(
            $prefix,
            array(
                'title'  => esc_html__('Buyer controls', 'domain-for-sale'),
                'fields' => array(
                    array(
                        'id'         => 'show_filter_bar',
                        'type'       => 'switcher',
                        'title'      => esc_html__('Show filter bar', 'domain-for-sale'),
                        'desc'       => esc_html__('Visitors can search, sort and filter the listing.', 'domain-for-sale'),
                        'title_help' => self::help(__('Adds a search + filter row above the listing. Turn it off for a plain, static grid.', 'domain-for-sale'), '#filter-bar'),
                        'text_on'    => esc_html__('Enabled', 'domain-for-sale'),
                        'text_off'   => esc_html__('Disabled', 'domain-for-sale'),
                        'text_width' => 100,
                        'default'    => $defaults['show_filter_bar'],
                    ),
                    // Search, on its own rather than inside the group below.
                    //
                    // The group is locked as a whole (see its `pro_only`), and
                    // the renderer applies that lock to the entire field — it
                    // dims the control and stops pointer events at the row, and
                    // does not look at the classes on a toggle_group's child
                    // fields. Leaving Search in there would have locked the one
                    // filter this build actually offers, so it is lifted out to
                    // a row of its own where it stays editable.
                    array(
                        'id'         => 'buyer_filters',
                        'type'       => 'toggle_group',
                        'title'      => esc_html__('Filters visitors see', 'domain-for-sale'),
                        'desc'       => esc_html__('Search sits in the compact row above the listing, beside the sort dropdown.', 'domain-for-sale'),
                        'title_help' => self::help(__('Search matches the domain name and description. It hides itself when the listing has nothing to search.', 'domain-for-sale'), '#filters-visitors-see'),
                        'dependency' => array('show_filter_bar', '==', 'true'),
                        'fields'     => self::filter_switches($defaults, false),
                    ),
                    array(
                        'id'         => 'buyer_filters_pro',
                        'type'       => 'toggle_group',
                        // Locks the whole group: the renderer prints a PRO badge
                        // beside the title and renders the switches dimmed and
                        // inert. This is the field the lock has to sit on —
                        // marking the seven children individually did nothing,
                        // because a toggle_group draws its children itself and
                        // never consults their classes.
                        'pro_only'   => true,
                        'title'      => esc_html__('More filters', 'domain-for-sale'),
                        'desc'       => esc_html__('A filter panel behind a Filters button, so visitors can narrow the listing by status, type, extension, price, length or category. Available in Domain For Sale Pro.', 'domain-for-sale'),
                        'title_help' => self::help(__('These seven filters make up the filter panel, which ships with Domain For Sale Pro. Search and sorting are available in every build.', 'domain-for-sale'), '#filters-visitors-see'),
                        'dependency' => array('show_filter_bar', '==', 'true'),
                        'fields'     => self::filter_switches($defaults, true),
                    ),
                    array(
                        'id'      => 'filter_display',
                        'class'   => 'pro_only',
                        'type'    => 'button_set',
                        'title'   => esc_html__('Filter display type', 'domain-for-sale'),
                        'desc'    => esc_html__('Buttons show every choice at once; dropdowns keep the panel compact when a listing has many categories or extensions.', 'domain-for-sale'),
                        'title_help' => self::help(__('Both modes filter identically — this only changes how the choices are presented.', 'domain-for-sale'), '#filter-display-type'),
                        'options' => ListingModel::filter_display_options(),
                        'default' => $defaults['filter_display'],
                        'dependency' => array('show_filter_bar', '==', 'true'),
                    ),
                    array(
                        'id'         => 'show_sort',
                        'type'       => 'switcher',
                        'title'      => esc_html__('Sorting', 'domain-for-sale'),
                        'desc'       => esc_html__('Show the sort dropdown.', 'domain-for-sale'),
                        'title_help' => self::help(__('Lets visitors re-order the listing. The listing still loads in the order set on the Domains tab.', 'domain-for-sale'), '#sorting'),
                        'text_on'    => esc_html__('Enabled', 'domain-for-sale'),
                        'text_off'   => esc_html__('Disabled', 'domain-for-sale'),
                        'text_width' => 100,
                        'default'    => $defaults['show_sort'],
                        'dependency' => array('show_filter_bar', '==', 'true'),
                    ),
                    array(
                        'id'      => 'default_sort',
                        'class'   => 'pro_only',
                        'type'    => 'select',
                        'title'   => esc_html__('Default sort', 'domain-for-sale'),
                        'options' => ListingModel::sort_options(),
                        'default' => $defaults['default_sort'],
                        'dependency' => array('show_filter_bar|show_sort', '==|==', 'true|true'),
                    ),
                    array(
                        'id'         => 'allow_layout_switch',
                        'class'      => 'switcher_pro_only',
                        'type'       => 'switcher',
                        'title'      => esc_html__('Layout switching', 'domain-for-sale'),
                        'desc'       => esc_html__('Let visitors switch between grid and list.', 'domain-for-sale'),
                        'title_help' => self::help(__('Adds a grid/list toggle to the filter bar. The choice is remembered for the visit.', 'domain-for-sale'), '#layout-switching'),
                        'text_on'    => esc_html__('Enabled', 'domain-for-sale'),
                        'text_off'   => esc_html__('Disabled', 'domain-for-sale'),
                        'text_width' => 100,
                        'default'    => $defaults['allow_layout_switch'],
                        'dependency' => array('show_filter_bar', '==', 'true'),
                    ),
                    array(
                        'id'      => 'default_layout',
                        'type'    => 'button_set',
                        'title'   => esc_html__('Default layout', 'domain-for-sale'),
                        'subtitle' => esc_html__('Which view the listing opens in. Applies whether or not visitors can switch layouts.', 'domain-for-sale'),
                        'options' => array(
                            'grid' => esc_html__('Grid', 'domain-for-sale'),
                            'list' => esc_html__('List', 'domain-for-sale'),
                        ),
                        'default' => $defaults['default_layout'],
                    ),
                    array(
                        'id'         => 'show_result_count',
                        'class'      => 'switcher_pro_only',
                        'type'       => 'switcher',
                        'title'      => esc_html__('Result count', 'domain-for-sale'),
                        'desc'       => esc_html__('Show how many domains match the current filters.', 'domain-for-sale'),
                        'title_help' => self::help(__('Prints a "Showing 8 of 18 domains" line under the filter bar.', 'domain-for-sale'), '#result-count'),
                        'text_on'    => esc_html__('Enabled', 'domain-for-sale'),
                        'text_off'   => esc_html__('Disabled', 'domain-for-sale'),
                        'text_width' => 100,
                        'default'    => $defaults['show_result_count'],
                        'dependency' => array('show_filter_bar', '==', 'true'),
                    ),
                    array(
                        'id'          => 'listing_heading',
                        'type'        => 'text',
                        'title'       => esc_html__('Listing heading', 'domain-for-sale'),
                        'placeholder' => esc_html__('Domains for sale', 'domain-for-sale'),
                        'title_help'  => self::help(__('Sits above the filter bar. Leave empty to render no heading at all.', 'domain-for-sale'), '#listing-heading'),
                        'default'     => $defaults['listing_heading'],
                    ),
                    array(
                        'id'          => 'listing_intro',
                        'type'        => 'textarea',
                        'title'       => esc_html__('Listing intro', 'domain-for-sale'),
                        'desc'        => esc_html__('Sits under the heading. Leave empty to show the heading only.', 'domain-for-sale'),
                        'placeholder' => esc_html__('A hand-picked portfolio, owned and transferred directly.', 'domain-for-sale'),
                        'default'     => $defaults['listing_intro'],
                    ),
                )
            )
        );
    }
}
