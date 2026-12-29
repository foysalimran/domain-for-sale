<?php

/**
 * Column mapping for CSV files that were not written by this plugin.
 *
 * A seller moving a portfolio over from a marketplace has that marketplace's
 * export, not ours: "Domain", "Buy Now Price", "Min Offer" instead of our
 * headings, no slug, prices written as "$1,299.00". This class turns such a
 * row into the same field set our own CSV carries, so the importer can treat
 * it exactly like a native row.
 *
 * Presets are name-matching rules, not exact-header contracts. None of these
 * marketplaces publishes its export format, and the columns they do write have
 * changed over time, so every preset matches a column by any of several common
 * names and the user confirms or corrects the result in the mapping step.
 * What a preset adds over plain matching is detection, a note about columns
 * that need care (Afternic's private floor price) and the order in which
 * synonyms are tried.
 *
 * Shared byte-for-byte (apart from the namespace) by Domain For Sale and
 * Domain For Sale Pro.
 *
 * @package domain-for-sale
 */

namespace ThemeAtelier\DomainForSale\Admin\ImportExport;

use ThemeAtelier\DomainForSale\Includes\DomainModel;

if (! defined('ABSPATH')) {
    die;
}

class ColumnMap
{
    /** Preset id for files this plugin exported: imported as-is, no mapping. */
    const NATIVE = 'dfs';

    /** Preset id for "match by common column names". */
    const GENERIC = 'generic';

    /**
     * Column names each target is recognised by, compared after normalize().
     * Order matters: the first column that matches wins.
     *
     * @var array<string,string[]>
     */
    private const SYNONYMS = array(
        'domain_name'        => array('domain_name', 'domain', 'domainname', 'name', 'domain_names', 'fqdn', 'url'),
        'asking_price'       => array('asking_price', 'buy_now_price', 'buy_now', 'bin_price', 'bin', 'buy_it_now_price', 'buy_it_now', 'price', 'list_price', 'fixed_price', 'sale_price'),
        'minimum_offer'      => array('minimum_offer', 'min_offer', 'min_offer_price', 'minimum_offer_price', 'minimum_price', 'min_price', 'min', 'starting_price'),
        'reduced_price'      => array('reduced_price', 'discount_price', 'discounted_price'),
        'sale_method'        => array('sale_method', 'selling_option', 'selling_type', 'sale_type', 'listing_type', 'sales_type'),
        'sale_status'        => array('sale_status', 'listing_status', 'status'),
        'listing_tagline'    => array('listing_tagline', 'tagline', 'headline'),
        'domain_description' => array('domain_description', 'description', 'desc'),
        'featured'           => array('featured'),
        // A listing elsewhere, imported as an "Also available on" link.
        'marketplace_links'  => array('marketplace_links', 'marketplace_url', 'marketplace_link', 'listing_url', 'listing_link', 'buy_link', 'buy_url', 'sale_url', 'afternic_url', 'sedo_url', 'atom_url', 'dan_url', 'fruits_url'),
        'minimum_bid'        => array('minimum_bid', 'starting_bid', 'opening_bid'),
        'reserve_price'      => array('reserve_price', 'reserve'),
    );

    /**
     * Columns never mapped automatically, and why. Afternic's floor price is
     * the amount a broker may accept without asking — publishing it as a price
     * would give it away to every buyer.
     *
     * @var string[]
     */
    private const NEVER_AUTO = array('floor_price', 'floor', 'currency', 'lease_to_own', 'max_lease_period', 'date_added', 'hidden', 'sale_lander', 'action_type', 'for_sale');

    /**
     * Targets a user can map a column to, in display order.
     *
     * Labels stay in English on purpose, like Columns: they name file columns.
     * `pro` targets are auction fields the Free plugin discards on import.
     *
     * @return array<int,array{key:string,label:string,required?:bool,pro?:bool}>
     */
    public static function targets(): array
    {
        return array(
            array('key' => 'domain_name', 'label' => 'Domain name', 'required' => true),
            array('key' => 'asking_price', 'label' => 'Asking price (buy now)'),
            array('key' => 'minimum_offer', 'label' => 'Minimum offer'),
            array('key' => 'reduced_price', 'label' => 'Reduced price'),
            array('key' => 'sale_method', 'label' => 'Sale method (buy now / offer / auction)'),
            array('key' => 'sale_status', 'label' => 'Sale status (available / reserved / sold)'),
            array('key' => 'listing_tagline', 'label' => 'Tagline'),
            array('key' => 'domain_description', 'label' => 'Description'),
            array('key' => 'featured', 'label' => 'Featured (yes / no)'),
            array('key' => 'marketplace_links', 'label' => 'Marketplace listing URL'),
            array('key' => 'minimum_bid', 'label' => 'Minimum bid', 'pro' => true),
            array('key' => 'reserve_price', 'label' => 'Reserve price', 'pro' => true),
        );
    }

    /**
     * The presets, in display order.
     *
     * `detect` lists columns that only that marketplace's export carries;
     * `prefer` puts a synonym first where a marketplace is known to use it.
     *
     * @return array<string,array{label:string,note:string,detect:string[],prefer:array<string,string[]>}>
     */
    public static function presets(): array
    {
        return array(
            self::NATIVE   => array(
                'label'  => 'Domain For Sale export',
                'note'   => 'A file exported by this plugin. Every column imports as-is.',
                'detect' => array('domain_slug', 'sale_method', 'domain_logo'),
                'prefer' => array(),
            ),
            'afternic'     => array(
                'label'  => 'Afternic',
                'note'   => 'Buy Now (BIN) becomes the asking price and Min Offer the minimum offer. The floor price is private to your Afternic broker and is not imported.',
                'detect' => array('floor_price', 'floor', 'lease_to_own', 'sale_lander', 'max_lease_period'),
                'prefer' => array('asking_price' => array('buy_now_price', 'bin'), 'minimum_offer' => array('min_offer', 'min')),
            ),
            'sedo'         => array(
                'label'  => 'Sedo',
                'note'   => 'Price becomes the asking price, Minimum Price the minimum offer, and the selling option (BUY_NOW / MAKE_OFFER) the sale method. Prices import as numbers in your site currency.',
                'detect' => array('minimum_price', 'selling_option', 'for_sale', 'action_type'),
                'prefer' => array('asking_price' => array('price'), 'minimum_offer' => array('minimum_price')),
            ),
            'atom'         => array(
                'label'  => 'Atom',
                'note'   => 'Atom does not publish its export columns, so they are matched by common names. Check the mapping below.',
                'detect' => array(),
                'prefer' => array('minimum_offer' => array('min_offer', 'minimum_offer')),
            ),
            'fruits'       => array(
                'label'  => 'Fruits.co',
                'note'   => 'Fruits.co does not publish its export columns, so they are matched by common names. Check the mapping below.',
                'detect' => array(),
                'prefer' => array(),
            ),
            'dan'          => array(
                'label'  => 'Dan.com (older exports)',
                'note'   => 'BIN becomes the asking price and the starting price (min. offer) the minimum offer. Check the mapping below.',
                'detect' => array(),
                'prefer' => array('asking_price' => array('bin', 'bin_price', 'buy_now_price'), 'minimum_offer' => array('min_offer', 'starting_price')),
            ),
            self::GENERIC  => array(
                'label'  => 'Other / custom file',
                'note'   => 'Columns are matched by common names. Pick the right field for each column you want to import.',
                'detect' => array(),
                'prefer' => array(),
            ),
        );
    }

    /**
     * Reduce a header to its comparable form: lower case, BOM and punctuation
     * gone, words joined by underscores. "Buy Now Price ($)" → "buy_now_price".
     *
     * @param string $header Raw header cell.
     * @return string
     */
    public static function normalize(string $header): string
    {
        $h = preg_replace('/^\xEF\xBB\xBF/', '', $header);
        $h = strtolower(trim((string) $h));
        $h = preg_replace('/[^a-z0-9]+/', '_', $h);
        return trim((string) $h, '_');
    }

    /**
     * Which preset a header row most likely came from.
     *
     * @param string[] $headers Raw header cells.
     * @return string Preset id.
     */
    public static function detect(array $headers): string
    {
        $norm = array_map(array(__CLASS__, 'normalize'), $headers);

        // Our own export: its headings are declared in Columns.
        $native = array_map(array(__CLASS__, 'normalize'), array('Domain Slug', 'Domain Name', 'Sale Method'));
        if (count(array_intersect($native, $norm)) >= 2) {
            return self::NATIVE;
        }

        foreach (self::presets() as $id => $preset) {
            if (self::NATIVE !== $id && array_intersect($preset['detect'], $norm)) {
                return $id;
            }
        }

        return self::GENERIC;
    }

    /**
     * Suggested mapping for a header row under a preset.
     *
     * @param string[] $headers Raw header cells.
     * @param string   $preset  Preset id.
     * @return array<int,string> Column index => target key; unmapped columns are absent.
     */
    public static function suggest(array $headers, string $preset): array
    {
        $presets = self::presets();
        $prefer  = $presets[$preset]['prefer'] ?? array();
        $norm    = array_map(array(__CLASS__, 'normalize'), $headers);
        $taken   = array();
        $map     = array();

        foreach (array_column(self::targets(), 'key') as $target) {
            $names = array_values(array_unique(array_merge($prefer[$target] ?? array(), self::SYNONYMS[$target])));
            foreach ($names as $name) {
                $index = array_search($name, $norm, true);
                if (false !== $index && ! isset($taken[$index]) && ! in_array($name, self::NEVER_AUTO, true)) {
                    $map[(int) $index] = $target;
                    $taken[$index]     = true;
                    break;
                }
            }
        }

        ksort($map);
        return $map;
    }

    /**
     * Read a `column_map` request parameter: a JSON object of column index =>
     * target key. Unknown targets and duplicates are dropped.
     *
     * @param mixed $raw Request value.
     * @return array<int,string>|null Null when no mapping was sent.
     */
    public static function from_request($raw): ?array
    {
        if (is_string($raw) && '' !== $raw) {
            $raw = json_decode($raw, true);
        }
        if (! is_array($raw) || ! $raw) {
            return null;
        }

        $allowed = array_column(self::targets(), 'key');
        $map     = array();
        foreach ($raw as $index => $target) {
            if (is_numeric($index) && in_array($target, $allowed, true) && ! in_array($target, $map, true)) {
                $map[(int) $index] = (string) $target;
            }
        }

        return in_array('domain_name', $map, true) ? $map : null;
    }

    /**
     * Turn one CSV row into our field set using a mapping.
     *
     * Returns the same keys a native row carries (domain_slug and domain_title
     * included, both derived from the name), or null when the row has no
     * usable domain name.
     *
     * @param array<int,string> $row CSV cells by position.
     * @param array<int,string> $map Column index => target key.
     * @return array<string,mixed>|null
     */
    public static function apply(array $row, array $map): ?array
    {
        $data = array();
        foreach ($map as $index => $target) {
            $data[$target] = isset($row[$index]) ? trim((string) $row[$index]) : '';
        }

        $name = self::domain($data['domain_name'] ?? '');
        if ('' === $name) {
            return null;
        }
        $data['domain_name']  = $name;
        $data['domain_title'] = $name;
        $data['domain_slug']  = sanitize_title($name);

        foreach (array('asking_price', 'minimum_offer', 'reduced_price', 'minimum_bid', 'reserve_price') as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = self::amount($data[$key]);
            }
        }

        // An unmapped or blank sale method follows the price: a domain with a
        // buy-now price is sold at that price, one without takes offers.
        $method = self::sale_method($data['sale_method'] ?? '');
        if ('' === $method) {
            $method = ('' !== ($data['asking_price'] ?? '') && (float) $data['asking_price'] > 0)
                ? DomainModel::SALE_FIXED
                : DomainModel::SALE_OFFER;
        }
        $data['sale_method'] = $method;

        if (array_key_exists('sale_status', $data)) {
            $data['sale_status'] = self::sale_status($data['sale_status']);
        }

        if (array_key_exists('featured', $data)) {
            $data['featured'] = in_array(strtolower($data['featured']), array('1', 'yes', 'y', 'true', 'featured'), true);
        }

        // Blank cells are dropped so the domain defaults apply, rather than
        // storing an empty string over them.
        return array_filter($data, static function ($v) {
            return '' !== $v;
        });
    }

    /**
     * A domain name as typed in a marketplace export, cleaned up: lower case,
     * no scheme, no "www.", no path. Empty when it is not a domain name.
     *
     * @param string $value Cell value.
     * @return string
     */
    public static function domain(string $value): string
    {
        $v = strtolower(trim($value));
        $v = preg_replace('~^[a-z][a-z0-9+.-]*://~', '', $v);
        $v = preg_replace('~^www\.~', '', (string) $v);
        $v = preg_replace('~[/?#].*$~', '', (string) $v);
        $v = rtrim((string) $v, '.');

        return preg_match('/^(?:[\p{L}\p{N}](?:[\p{L}\p{N}-]{0,61}[\p{L}\p{N}])?\.)+[\p{L}\p{N}-]{2,63}$/u', $v) ? $v : '';
    }

    /**
     * A price as written in an export, as a plain number string.
     *
     * Handles currency symbols and codes, and both "1,299.50" and "1.299,50".
     * A single separator followed by exactly three digits is a thousands
     * separator ("1,299" and "1.299" are both 1299): domain prices are not
     * quoted to the tenth of a cent. Zero, negative and unreadable values
     * come back empty.
     *
     * @param string $value Cell value.
     * @return string
     */
    public static function amount(string $value): string
    {
        $v = preg_replace('/[^0-9.,]/', '', $value);
        if ('' === $v || null === $v) {
            return '';
        }

        $dot   = strrpos($v, '.');
        $comma = strrpos($v, ',');

        if (false !== $dot && false !== $comma) {
            $decimal = $dot > $comma ? '.' : ',';
        } elseif (false !== $dot || false !== $comma) {
            $sep     = false !== $dot ? '.' : ',';
            $pos     = false !== $dot ? $dot : $comma;
            $decimal = (1 === substr_count($v, $sep) && 3 !== strlen($v) - $pos - 1) ? $sep : null;
        } else {
            $decimal = null;
        }

        if (null === $decimal) {
            // Every separator is a thousands separator.
            $v = str_replace(array('.', ','), '', $v);
        } else {
            // Drop the other separator (thousands), then make the decimal a dot.
            $v = str_replace('.' === $decimal ? ',' : '.', '', $v);
            $v = str_replace($decimal, '.', $v);
        }

        if (! is_numeric($v) || (float) $v <= 0) {
            return '';
        }

        return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    }

    /**
     * A selling type ("BUY_NOW", "Make Offer", "Auction", our own keys) as one
     * of our sale methods, or "" when it cannot be told.
     *
     * @param string $value Cell value.
     * @return string
     */
    public static function sale_method(string $value): string
    {
        $v = self::normalize($value);
        if ('' === $v) {
            return '';
        }
        if (in_array($v, array(DomainModel::SALE_FIXED, DomainModel::SALE_OFFER, DomainModel::SALE_BIDS), true)) {
            return $v;
        }
        if (preg_match('/auction|bid/', $v)) {
            return DomainModel::SALE_BIDS;
        }
        if (false !== strpos($v, 'offer')) {
            return DomainModel::SALE_OFFER;
        }
        if (preg_match('/buy|bin|fixed|now|price/', $v)) {
            return DomainModel::SALE_FIXED;
        }
        return '';
    }

    /**
     * A listing status as one of our sale statuses. Anything that is not
     * clearly sold or reserved is available.
     *
     * @param string $value Cell value.
     * @return string
     */
    public static function sale_status(string $value): string
    {
        $v = self::normalize($value);
        if (false !== strpos($v, 'sold')) {
            return DomainModel::STATUS_SOLD;
        }
        if (preg_match('/reserved|pending|escrow|in_transfer/', $v)) {
            return DomainModel::STATUS_RESERVED;
        }
        return '' === $v ? '' : DomainModel::STATUS_AVAILABLE;
    }
}
