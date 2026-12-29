<?php

/**
 * The CSV column headings users see, and the option keys behind them.
 *
 * A spreadsheet is the one export format people open and edit by hand, so its
 * headings read as English — "Domain Description", not `domain_description`.
 * That only works if the translation runs both ways: prettifying a key on the
 * way out and guessing it back on the way in is lossy, because `dfs-background`
 * and `dfs_background` prettify to the same heading and one of them is not a
 * real key. Every heading is therefore declared here once, and the importer
 * reverses this same table rather than re-deriving anything.
 *
 * The labels are deliberately NOT translated. A file exported on a German site
 * has to import on an English one, and a heading that changes with the admin's
 * locale would break exactly that.
 *
 * JSON and XML keep the raw keys: nobody hand-edits them, and machine formats
 * are better off with the identifiers the database actually uses.
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/src/Admin
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin\ImportExport;

use ThemeAtelier\DomainForSale\Includes\DomainModel;

if (! defined('ABSPATH')) {
    die;
}

/**
 * Maps option keys to spreadsheet headings and back.
 */
class Columns
{
    /**
     * Headings shared by both file types — the post's own fields.
     *
     * @var array<string,string>
     */
    private const COMMON = array(
        'domain_title'   => 'Domain Title',
        'domain_slug'    => 'Domain Slug',
        'template_title' => 'Template Title',
        'template_slug'  => 'Template Slug',
        'status'         => 'Status',
        'layout_preset'  => 'Layout Preset',
    );

    /**
     * Headings for the fields a domain owns.
     *
     * @var array<string,string>
     */
    private const DOMAIN = array(
        'domain_name'           => 'Domain Name',
        'domain_logo'           => 'Domain Logo',
        'listing_tagline'       => 'Listing Tagline',
        'domain_description'    => 'Domain Description',
        'sale_method'           => 'Sale Method',
        'asking_price'          => 'Asking Price',
        'reduced_price'         => 'Reduced Price',
        'accept_below_asking'   => 'Accept Below Asking',
        'enable_escrow_buy_now' => 'Enable Escrow Buy Now',
        'purchase_method'       => 'Purchase Method',
        'purchase_embed_code'   => 'Purchase Embed Code',
        'minimum_offer'         => 'Minimum Offer',
        'marketplace_links'     => 'Marketplace Links',
        'bid_deadline'          => 'Bid Deadline',
        'minimum_bid'           => 'Minimum Bid',
        'bid_increment'         => 'Bid Increment',
        'reserve_price'         => 'Reserve Price',
        'show_countdown'        => 'Show Countdown',
        'show_bid_count'        => 'Show Bid Count',
        'show_highest_bid'      => 'Show Highest Bid',
        'show_bidders'          => 'Show Bidders',
        'sale_status'           => 'Sale Status',
        'sold_date'             => 'Sold Date',
        'featured'              => 'Featured',
        'domain_categories'     => 'Domain Categories',
        'single_page_display'   => 'Landing Page',
    );

    /**
     * Headings for the fields a template owns.
     *
     * `selected_domain` is headed "Domain Name" because that is literally what
     * the cell holds — the name of the domain this template renders — and a
     * template file has no other Domain Name column to confuse it with.
     *
     * @var array<string,string>
     */
    private const TEMPLATE = array(
        DomainModel::SELECTED_DOMAIN_KEY  => 'Domain Name',
        'dfs_apply_on'                    => 'Apply Landing Page With',
        'offer_tag'                       => 'Offer Tag',
        'price_tag'                       => 'Price Tag',
        'sale_title'                      => 'Sale Title',
        'sale_content'                    => 'Sale Content',
        'contact_title'                   => 'Contact Title',
        'contact_infos'                   => 'Contact Information',
        'domain_attributes'               => 'Domain Attributes',
        'attributes_type'                 => 'Attributes Type',
        'more_domain_title'               => 'More Domain Title',
        'more_domains'                    => 'More Domains',
        'recommended_domain_source'       => 'Recommended Domain Source',
        'recommended_domains'             => 'Recommended Domains',
        'recommended_categories'          => 'Recommended Categories',
        'recommended_domain_count'        => 'Recommended Domain Count',
        'recommended_description_length'  => 'Recommended Description Length',
        'recommended_description_unit'    => 'Recommended Description Unit',
        'domain_categories'               => 'Domain Categories',
        'color_scheme_type'               => 'Color Scheme Type',
        'color_scheme'                    => 'Color Scheme',
        'custom_scheme'                   => 'Custom Color Scheme',
        'container_width'                 => 'Container Width',
        'dfs_gap'                         => 'Gap Between Columns',
        'dfs-background'                  => 'Body Background Image',
        'dfs-overlay'                     => 'Background Overlay',
        'layout_background'               => 'Background Color',
        'body_typo'                       => 'Body Typography',
        'domain_name_typo'                => 'Domain Name Typography',
        'sale_title_typo'                 => 'Sale Title Typography',
        'dfs_form_title'                  => 'Form Title Typography',
        'recommendation_title_typo'       => 'Recommendation Title Typography',
        'recommendation_domain_name_typo' => 'Recommendation Domain Name Typography',
    );

    /**
     * Column names older files used, and the key each means now.
     *
     * Covers both the pre-3.6.0 price columns and the prettified headings a
     * 3.7.0-era export wrote before this table existed.
     *
     * @var array<string,string>
     */
    private const LEGACY = array(
        'dfs_sell_price'     => 'asking_price',
        'sell_price'         => 'asking_price',
        'dfs_starting_price' => 'minimum_bid',
        'starting_price'     => 'minimum_bid',
        'dfs_background'     => 'dfs-background',
        'dfs_overlay'        => 'dfs-overlay',
    );

    /**
     * The heading for an option key.
     *
     * An unknown key — a field added by a filter, or one retired long ago and
     * still sitting in a blob — falls back to a prettified form so it is still
     * readable, and still round-trips, because normalize() reverses it.
     *
     * @param string $key       Option key.
     * @param string $post_type Which file is being written.
     * @return string
     */
    public static function label(string $key, string $post_type): string
    {
        $map = self::map($post_type);

        if (isset($map[$key])) {
            return $map[$key];
        }

        return ucwords(str_replace(array('_', '-'), ' ', $key));
    }

    /**
     * The option key a heading refers to.
     *
     * @param string $header    A heading already run through normalize().
     * @param string $post_type Which file is being read.
     * @return string
     */
    public static function key(string $header, string $post_type): string
    {
        foreach (self::map($post_type) as $key => $label) {
            if (self::normalize($label) === $header) {
                return $key;
            }
        }

        if (isset(self::LEGACY[$header])) {
            return self::LEGACY[$header];
        }

        // Already a raw key (a hand-written file, or an export from the build
        // that wrote keys instead of headings).
        return $header;
    }

    /**
     * Reduce a heading to its comparable form: lower case, spaces as
     * underscores. Mirrors what the importer does to every header cell.
     *
     * @param string $value Raw heading.
     * @return string
     */
    public static function normalize(string $value): string
    {
        $value = preg_replace('/^\xEF\xBB\xBF/', '', $value);
        $value = strtolower(trim((string) $value));

        return str_replace(' ', '_', $value);
    }

    /**
     * The heading table for a post type.
     *
     * @param string $post_type Post type being imported or exported.
     * @return array<string,string>
     */
    private static function map(string $post_type): array
    {
        $own = $post_type === DomainModel::TEMPLATE_POST_TYPE ? self::TEMPLATE : self::DOMAIN;

        return array_merge(self::COMMON, $own);
    }
}
