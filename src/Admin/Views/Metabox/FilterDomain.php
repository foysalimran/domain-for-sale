<?php

/**
 * The listing editor's "Domains" tab — which domains this listing pulls in.
 *
 * Everything here narrows the set before a buyer ever sees it. What the buyer
 * can then narrow for themselves lives in BuyerControls.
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
use ThemeAtelier\DomainForSale\Includes\ListingModel;

class FilterDomain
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
     * Sale methods as a flat value => label map for a button set.
     *
     * @return array<string,string>
     */
    private static function sale_method_options()
    {
        $options = array();
        foreach (DomainModel::sale_methods() as $key => $method) {
            $options[$key] = $method['label'];
        }
        return $options;
    }

    /**
     * Create Option fields for the setting options.
     *
     * @param string $prefix Option setting key prefix.
     * @return void
     */
    public static function options($prefix)
    {
        $defaults   = ListingModel::defaults();

        SchemaRegistry::createSection(
            $prefix,
            array(
                'title'  => esc_html__('Domains', 'domain-for-sale'),
                'fields' => array(
                    array(
                        'id'    => 'include_only_domains',
                        'type'  => 'select',
                        'title' => esc_html__('Include only', 'domain-for-sale'),
                        'subtitle' => esc_html__('Leave empty to include everything that matches the rules below.', 'domain-for-sale'),
                        'title_help' => self::help(__('Pick one or more domains to show in this listing. When set, ONLY these domains appear (the Exclude option is ignored).', 'domain-for-sale'), '#1-include-only'),
                        // The domain records themselves, labelled by domain
                        // name. These pickers listed templates, so a domain
                        // rendered by two of them appeared twice and one with
                        // no template could not be picked at all.
                        'options'     => 'dfs_domains',
                        'ajax'        => false,
                        'sortable'    => true,
                        'chosen'      => true,
                        'multiple'    => true,
                        // Always searchable. The box appears on its own once a
                        // list runs past eight, which meant a site with seven
                        // domains offered no way to type — the same picker
                        // behaving differently depending on how much stock you
                        // had.
                        'search'      => true,
                        'placeholder' => esc_html__('Search domains to include…', 'domain-for-sale'),
                        'empty_message'    => esc_html__('No domain found.', 'domain-for-sale'),
                    ),
                    array(
                        'id'          => 'exclude_domains',
                        'type'        => 'select',
                        'title' => esc_html__('Exclude', 'domain-for-sale'),
                        'subtitle' => esc_html__('Domains to keep out of this listing.', 'domain-for-sale'),
                        'title_help' => self::help(__('Pick domains to hide from this listing. Available only when "Include only" is empty.', 'domain-for-sale'), '#2-exclude'),
                        'options'     => 'dfs_domains',
                        'chosen'      => true,
                        'multiple'    => true,
                        'ajax'        => false,
                        'search'      => true,
                        'placeholder' => esc_html__('Search domains to exclude…', 'domain-for-sale'),
                        'empty_message' => esc_html__('No domain found.', 'domain-for-sale'),
                        'dependency' => array('include_only_domains', '==', '', true),
                    ),
                    array(
                        'id'       => 'filter_sale_status',
                        'type'     => 'button_set',
                        'multiple' => true,
                        'title'    => esc_html__('Sale status', 'domain-for-sale'),
                        'desc'     => esc_html__('Sold listings are included by default — they work as social proof.', 'domain-for-sale'),
                        'title_help' => self::help(__('Only domains in the selected sale statuses appear in this listing.', 'domain-for-sale'), '#sale-status'),
                        'options'  => DomainModel::sale_statuses(),
                        'default'  => $defaults['filter_sale_status'],
                    ),
                    array(
                        // Sits under Sale status because it answers the same
                        // question from the other side: that picker decides
                        // which statuses are listed, this one overrides it for
                        // the single status a seller most often wants gone.
                        'id'         => 'hide_sold',
                        'type'       => 'switcher',
                        'title'      => esc_html__('Hide sold domains', 'domain-for-sale'),
                        'desc'       => esc_html__('Removes sold domains from this listing entirely. When off they stay listed, muted, with a Sold badge.', 'domain-for-sale'),
                        'title_help' => self::help(__('Their own pages stay reachable either way — this only controls whether they appear in this listing.', 'domain-for-sale'), '#hide-sold-domains'),
                        'text_on'    => esc_html__('Enabled', 'domain-for-sale'),
                        'text_off'   => esc_html__('Disabled', 'domain-for-sale'),
                        'text_width' => 100,
                        'default'    => $defaults['hide_sold'],
                    ),
                    array(
                        'id'       => 'filter_sale_method',
                        'type'     => 'button_set',
                        'multiple' => true,
                        'title'    => esc_html__('Sale method', 'domain-for-sale'),
                        'title_help' => self::help(__('Only domains sold this way appear — a fixed price, an offer form, or open bidding.', 'domain-for-sale'), '#sale-method'),
                        'options'  => self::sale_method_options(),
                        'default'  => $defaults['filter_sale_method'],
                    ),
                    array(
                        // The same searchable picker the two domain fields
                        // above use. As chips these two grew with the site: a
                        // few dozen categories, or every extension in use, laid
                        // out as one unbroken wall of pills with no way to find
                        // the one you wanted except to read all of them.
                        'id'       => 'listing_categories',
                        'type'     => 'select',
                        'multiple' => true,
                        'chosen'   => true,
                        'ajax'     => false,
                        'search'   => true,
                        'title'    => esc_html__('Category', 'domain-for-sale'),
                        'subtitle' => esc_html__('Leave empty to include every category.', 'domain-for-sale'),
                        'options'  => 'domain_categories',
                        'placeholder'   => esc_html__('Search categories…', 'domain-for-sale'),
                        'empty_message' => esc_html__('No categories yet — add one to a domain and it shows up here.', 'domain-for-sale'),
                        'default'  => array(),
                        'title_help' => self::help(__('Leave all unselected to include every category. Categories are assigned per domain under Domain Options.', 'domain-for-sale'), '#3-categories'),
                    ),
                    array(
                        'id'       => 'filter_extensions',
                        'type'     => 'select',
                        'multiple' => true,
                        'chosen'   => true,
                        'ajax'     => false,
                        'search'   => true,
                        'title'    => esc_html__('Extension', 'domain-for-sale'),
                        'subtitle' => esc_html__('Leave empty to allow every extension.', 'domain-for-sale'),
                        'placeholder'   => esc_html__('Search extensions…', 'domain-for-sale'),
                        'empty_message' => esc_html__('No extensions yet — add a domain and its extension shows up here.', 'domain-for-sale'),
                        'title_help' => self::help(__('Limit the listing to certain extensions. Leave all unselected to allow every extension.', 'domain-for-sale'), '#extension'),
                        'options'  => 'domain_extensions',
                        'default'  => $defaults['filter_extensions'],
                    ),
                    array(
                        'id'     => 'listing_price_range',
                        'type'   => 'field_group',
                        'title'  => esc_html__('Price range', 'domain-for-sale'),
                        'subtitle' => esc_html__('Domains with no price (offer only) are always included.', 'domain-for-sale'),
                        'title_help' => self::help(__('Only list domains whose price falls in this range. Leave either side empty for no bound.', 'domain-for-sale'), '#price-range'),
                        'fields' => array(
                            array(
                                'id'          => 'filter_price_min',
                                'type'        => 'number',
                                'title'       => esc_html__('Minimum', 'domain-for-sale'),
                                'placeholder' => esc_html__('Min', 'domain-for-sale'),
                                'min'         => 0,
                                'default'     => $defaults['filter_price_min'],
                            ),
                            array(
                                'id'          => 'filter_price_max',
                                'type'        => 'number',
                                'title'       => esc_html__('Maximum', 'domain-for-sale'),
                                'placeholder' => esc_html__('Max', 'domain-for-sale'),
                                'min'         => 0,
                                'default'     => $defaults['filter_price_max'],
                            ),
                        ),
                    ),
                    array(
                        'id'       => 'filter_featured_only',
                        'type'     => 'switcher',
                        'title'    => esc_html__('Featured only', 'domain-for-sale'),
                        'desc'     => esc_html__('Show only domains marked Featured.', 'domain-for-sale'),
                        'title_help' => self::help(__('Turn on to build a shortlist of your best names. Featured domains always sort first either way.', 'domain-for-sale'), '#featured-only'),
                        'default'  => $defaults['filter_featured_only'],
                    ),
                    array(
                        // One decision — what order — so the field and its
                        // direction share a row instead of reading as two
                        // unrelated settings.
                        'id'     => 'listing_order',
                        'type'   => 'field_group',
                        'inline' => true,
                        'title'  => esc_html__('Order by', 'domain-for-sale'),
                        'title_help' => self::help(__('The listing\'s starting order. Featured domains always sort above the rest.', 'domain-for-sale'), '#order-by'),
                        'fields' => array(
                            array(
                                'id'      => 'listing_orderby',
                                'type'    => 'select',
                                'options' => ListingModel::orderby_options(),
                                'default' => $defaults['listing_orderby'],
                            ),
                            array(
                                'id'      => 'filter_order',
                                'type'    => 'button_set',
                                'options' => array(
                                    'ASC'  => esc_html__('Ascending', 'domain-for-sale'),
                                    'DESC' => esc_html__('Descending', 'domain-for-sale'),
                                ),
                                'default' => $defaults['filter_order'],
                            ),
                        ),
                    ),
                    array(
                        'id'    => 'domain_limit',
                        'type'  => 'spinner',
                        'title' => esc_html__('Limit', 'domain-for-sale'),
                        'subtitle' => esc_html__('Maximum domains this block renders.', 'domain-for-sale'),
                        'title_help' => self::help(__('Set the maximum number of domains to display. Leave empty to show all domains.', 'domain-for-sale'), '#6-limit'),
                        'default'  => $defaults['domain_limit'],
                        'min'      => 1,
                    ),
                )
            )
        );
    }
}
