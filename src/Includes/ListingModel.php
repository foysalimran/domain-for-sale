<?php

/**
 * Shared vocabulary for a domain listing (the [domain_listing] grid/list).
 *
 * DomainModel answers "how is this one domain sold?". This answers "which
 * domains does a listing show, in what order, and what does each card say?" —
 * the listing admin schema, the front-end renderer and the buyer-facing filter
 * bar all read from here so they cannot drift apart.
 *
 * @package domain-for-sale
 * @author  ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Includes;

if (! defined('ABSPATH')) {
    die;
}

class ListingModel
{
    // ─── Card style presets ─────────────────────────────────────────────────

    const PRESET_CARD     = 'card';
    const PRESET_BORDERED = 'bordered';
    const PRESET_FLAT     = 'flat';
    const PRESET_MINIMAL  = 'minimal';

    // ─── Card description sources ───────────────────────────────────────────

    const DESC_TAGLINE = 'tagline';
    const DESC_CONTENT = 'sale_content';
    const DESC_NONE    = 'none';

    /**
     * Options a listing stores, with the value used when the key is missing.
     *
     * Listings saved before a key existed fall back to the same value a new
     * listing starts with, so an upgrade never silently changes what renders.
     *
     * @return array<string,mixed>
     */
    public static function defaults(): array
    {
        return array(
            // Domains tab.
            'filter_sale_status'   => array(DomainModel::STATUS_AVAILABLE, DomainModel::STATUS_RESERVED, DomainModel::STATUS_SOLD),
            'filter_sale_method'   => array(DomainModel::SALE_FIXED, DomainModel::SALE_OFFER, DomainModel::SALE_BIDS),
            'filter_extensions'    => array(),
            'filter_price_min'     => '',
            'filter_price_max'     => '',
            'filter_featured_only' => false,
            // Was Settings → Single Page → "Hide sold domains" until 3.8.0, and
            // still defaults to whatever that site-wide switch was last set to:
            // a listing saved before the move has no opinion of its own, and
            // reading the old value as the default is what keeps its output
            // identical until someone states one. See sold_hidden().
            'hide_sold'            => self::legacy_hide_sold(),
            'listing_orderby'      => 'date',
            'filter_order'         => 'DESC',
            'domain_limit'         => 15,

            // Layout & style tab.
            'card_style_preset'      => self::PRESET_CARD,
            'card_description'       => self::DESC_TAGLINE,
            'card_chips'             => array('extension', 'length_label'),
            'card_badges'            => array('featured', 'new', 'reduced', 'sold'),
            'new_badge_days'         => 14,
            'show_domain_pagination' => true,
            'domain_per_page'        => 12,

            // Buyer controls tab. One switch per filter, each stored under its
            // own key so a filter can be turned on or off without rewriting a
            // list — see buyer_filter_defaults() for why they are not named
            // `filter_*` like the seller-side ones above.
            'show_filter_bar'     => true,
            'filter_display'      => 'dropdowns',
            'show_sort'           => true,
            'default_sort'        => 'newest',
            // Off for the same reason the Pro facets are (see
            // buyer_filter_defaults()): both are locked in this build, and a
            // locked switch drawn in the "on" position claims a feature that
            // is not running. `default_layout` is untouched — choosing the
            // opening view is a Free control and defaults to grid as always.
            'allow_layout_switch' => false,
            'default_layout'      => 'grid',
            'show_result_count'   => false,
            'listing_heading'     => '',
            'listing_intro'       => '',
        ) + self::buyer_filter_defaults();
    }

    /**
     * The layout a listing opens in: 'grid' or 'list'.
     *
     * Grid unless the listing picked List. Listings saved before the choice
     * existed hold an empty value, which reads as grid.
     *
     * This is independent of `allow_layout_switch`: that decides whether the
     * visitor gets a grid/list toggle, not which layout the listing renders.
     *
     * @param array $options The listing options blob.
     * @return string 'grid'|'list'
     */
    public static function layout(array $options): string
    {
        $chosen = (string) self::option($options, 'default_layout');

        return 'list' === $chosen ? 'list' : 'grid';
    }

    /**
     * The default on/off state of each buyer-facing filter.
     *
     * Keyed `buyer_filter_<facet>`, not `filter_<facet>`: the Domains tab
     * already owns `filter_sale_status`, `filter_sale_method` and friends for
     * deciding which domains are in the listing at all, and the two answer
     * opposite questions. One blob holds both, so they cannot share a name.
     *
     * Every filter the listing has always offered defaults on, so turning the
     * list of checkboxes into a row of switches changed no existing listing.
     * Featured is the exception — it is new, and a filter that appears on its
     * own is a change to a live page rather than a setting.
     *
     * @return array<string,bool>
     */
    public static function buyer_filter_defaults(): array
    {
        return array(
            'buyer_filter_search'      => true,

            // The seven Pro facets default off in this build. Pro defaults them
            // on, because there they are switches a seller can actually use;
            // here they are a locked preview of what Pro adds, and a locked
            // switch sitting in the "on" position reads as a feature that is
            // already working. Off is also the truthful answer — this build
            // offers none of them, whatever the stored value says.
            //
            // Only the fallback for an unset key changes. A listing configured
            // under Pro keeps its own values, and gets them back on upgrade.
            'buyer_filter_sale_status' => false,
            'buyer_filter_sale_method' => false,
            'buyer_filter_extension'   => false,
            'buyer_filter_price'       => false,
            'buyer_filter_length'      => false,
            'buyer_filter_category'    => false,
            'buyer_filter_featured'    => false,
        );
    }

    /**
     * The buyer-facing facets this build can actually offer.
     *
     * Free ships one: the free-text search box, which sits on the compact row
     * beside sort and the layout. The seven grouped facets — sale status, sale
     * method, extension, price band, character length, category and featured —
     * are the filter panel, and the panel is a Pro feature.
     *
     * Kept as a list rather than a boolean per facet so {@see is_pro_filter()}
     * and the editor's lock read from the same place: a facet is Free if it
     * appears here, and Pro otherwise, with no second list to keep in step.
     *
     * @return string[] Facet keys available in this build.
     */
    public static function free_filters(): array
    {
        return array('search');
    }

    /**
     * Whether a facet belongs to Pro.
     *
     * @param string $facet Facet key, without the `buyer_filter_` prefix.
     * @return bool
     */
    public static function is_pro_filter(string $facet): bool
    {
        return ! in_array($facet, self::free_filters(), true);
    }

    /**
     * The facets a listing is configured to offer, in display order.
     *
     * The switches are the answer whenever the listing has been saved since
     * they existed. Before that the seller's choice lives in the retired
     * `buyer_filters` list, and it still wins — a listing offering three
     * filters must not silently start offering seven because the control that
     * set it was replaced. {@see migrate_buyer_filters()} converts the stored
     * value once, so this fallback only covers blobs that arrive afterwards,
     * such as an import of an older export.
     *
     * The Pro facets are dropped last, after the stored answer has been read.
     * This is the gate the whole filter panel hangs from: facets() builds only
     * what this returns, filter-bar.php renders only what facets() built, and
     * the client script only ever sets a facet the panel gave it a control for.
     * Cutting it here means one check covers the markup, the JSON config handed
     * to the browser and the filtering itself.
     *
     * Dropped on read rather than on save, deliberately — a listing configured
     * under Pro keeps every switch it had, so the facets come back untouched if
     * the site upgrades.
     *
     * @param array $options The listing options blob.
     * @return string[] Facet keys.
     */
    public static function enabled_filters(array $options): array
    {
        $legacy = self::legacy_buyer_filters($options);

        $enabled = array();

        foreach (array_keys(self::buyer_filter_defaults()) as $key) {
            $facet = substr($key, strlen('buyer_filter_'));

            if (self::is_pro_filter($facet)) {
                continue;
            }

            // A facet the retired list never knew about (Featured) reads as
            // absent from it, which is the right answer — it defaults off.
            $on = null === $legacy
                ? self::flag($options, $key)
                : in_array($facet, $legacy, true);

            if ($on) {
                $enabled[] = $facet;
            }
        }

        return $enabled;
    }

    /**
     * Whether visitors may switch the listing between grid and list.
     *
     * Always false in this build. Layout *switching* ships with Pro; the
     * listing's opening layout does not — "Default layout" stays a Free
     * control, and {@see DomainListingLoopHtml::default_layout()} still honours
     * it. So a Free listing renders in whichever view its seller chose and
     * stays there, rather than gaining a grid/list toggle.
     *
     * @param array $options The listing options blob.
     * @return bool
     */
    public static function layout_switch_enabled(array $options): bool
    {
        return false;
    }

    /**
     * The order a listing opens in.
     *
     * Always the first of {@see sort_options()} in this build. Choosing the
     * opening order ships with Pro; the sort dropdown itself does not, so a
     * visitor can still re-order the listing by any of the seven options — the
     * listing simply always starts on Newest first.
     *
     * Answered here rather than read from the blob so a listing carried over
     * from Pro, which may have any of the seven stored, still opens where this
     * build's own control says it does.
     *
     * @param array $options The listing options blob.
     * @return string A key of sort_options().
     */
    public static function opening_sort(array $options): string
    {
        return (string) array_key_first(self::sort_options());
    }

    /**
     * Whether the "Showing 8 of 18 domains" line renders.
     *
     * Always false in this build. The count reports what the filter panel
     * narrowed to, and the panel ships with Pro — with search as the only
     * facet the line would restate what the visitor just typed.
     *
     * @param array $options The listing options blob.
     * @return bool
     */
    public static function result_count_enabled(array $options): bool
    {
        return false;
    }

    /**
     * Convert every listing's retired `buyer_filters` list into switches.
     *
     * Runs once. Without it a listing saved before the switches existed would
     * open in the editor showing seven filters on — the schema defaults —
     * while its front end still offered the three the seller picked, and the
     * next save of any unrelated field would quietly make the editor's version
     * true. Converting up front means the editor and the page agree from the
     * first load.
     *
     * The legacy key is left in place. Nothing reads it once the switches are
     * written, and keeping it makes the conversion reversible by rolling back
     * code alone — the same contract the 3.7.0 domain split kept.
     *
     * @return int Listings converted.
     */
    public static function migrate_buyer_filters(): int
    {
        $listings = get_posts(array(
            'post_type'      => 'domain_listing',
            'post_status'    => array('publish', 'draft', 'pending', 'private', 'future', 'trash'),
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ));

        $converted = 0;

        foreach ($listings as $listing_id) {
            $options = get_post_meta((int) $listing_id, 'listing_template_options', true);
            $options = is_array($options) ? $options : array();

            $normalized = self::normalize_buyer_filters($options);
            if ($normalized === $options) {
                continue;
            }

            update_post_meta((int) $listing_id, 'listing_template_options', $normalized);
            $converted++;
        }

        return $converted;
    }

    /**
     * Write a blob's retired `buyer_filters` list out as switches.
     *
     * Returns the blob unchanged when it already uses the switches, or when it
     * has no opinion either way — a listing with neither is a new one, and the
     * schema defaults answer for it.
     *
     * @param array $options A listing options blob.
     * @return array
     */
    public static function normalize_buyer_filters(array $options): array
    {
        $legacy = self::legacy_buyer_filters($options);

        if (null === $legacy) {
            return $options;
        }

        foreach (array_keys(self::buyer_filter_defaults()) as $key) {
            $facet         = substr($key, strlen('buyer_filter_'));
            $options[$key] = in_array($facet, $legacy, true) ? '1' : '0';
        }

        return $options;
    }

    /**
     * The retired `buyer_filters` list, when this listing still stores one.
     *
     * @param array $options The listing options blob.
     * @return string[]|null Null when the listing uses the per-filter switches.
     */
    private static function legacy_buyer_filters(array $options): ?array
    {
        // A blob carrying any switch has been saved since they existed, so the
        // switches are the whole answer even when every one of them is off.
        foreach (array_keys(self::buyer_filter_defaults()) as $key) {
            if (array_key_exists($key, $options)) {
                return null;
            }
        }

        if (! array_key_exists('buyer_filters', $options)) {
            return null;
        }

        $legacy = $options['buyer_filters'];

        // '' is "saved before the key existed" rather than "the seller cleared
        // it" — the same distinction option() draws for list-valued options.
        if ('' === $legacy) {
            return null;
        }

        return array_map('strval', (array) $legacy);
    }

    /**
     * The retired site-wide "Hide sold domains" switch.
     *
     * Read only as the default for `hide_sold` above. It has no UI since 3.8.0
     * — the option moved to the listing editor's Domains tab — but the stored
     * value still answers for every listing that has not been saved since.
     *
     * @return bool
     */
    private static function legacy_hide_sold(): bool
    {
        $settings = get_option('dfs-opt', array());

        return is_array($settings) && ! empty($settings['hide_sold_domains']);
    }

    /**
     * Whether a sold domain should be left out of this listing.
     *
     * The listing's own switch, with the domain's status checked here so the
     * callers do not each repeat it. A domain that is not sold is never hidden
     * by this, whatever the switch says.
     *
     * @param array $domain_options  The domain's options blob.
     * @param array $listing_options The listing's options blob.
     * @return bool
     */
    public static function sold_hidden(array $domain_options, array $listing_options): bool
    {
        if (DomainModel::sale_status($domain_options['sale_status'] ?? '') !== DomainModel::STATUS_SOLD) {
            return false;
        }

        return self::flag($listing_options, 'hide_sold');
    }

    /**
     * Read one listing option, falling back to its default.
     *
     * @param array  $options The listing options blob.
     * @param string $key     Option key.
     * @return mixed
     */
    public static function option(array $options, string $key)
    {
        $defaults = self::defaults();

        if (! array_key_exists($key, $options)) {
            return $defaults[$key] ?? null;
        }

        $value = $options[$key];

        // An empty string for a list-valued option means "saved before this key
        // existed", not "the seller cleared it" — the UI stores [] for that.
        if (is_array($defaults[$key] ?? null) && ! is_array($value)) {
            return $value === '' ? $defaults[$key] : (array) $value;
        }

        return $value;
    }

    /**
     * Read a boolean listing option through the same default fallback.
     *
     * @param array  $options The listing options blob.
     * @param string $key     Option key.
     * @return bool
     */
    public static function flag(array $options, string $key): bool
    {
        $value = self::option($options, $key);

        return ! ($value === false || $value === '0' || $value === 0 || $value === '' || $value === null);
    }

    // ─── Vocabularies ───────────────────────────────────────────────────────

    /**
     * Card style presets: border, shadow, padding and background in one choice.
     *
     * @return array<string,string>
     */
    public static function style_presets(): array
    {
        return array(
            self::PRESET_CARD     => esc_html__('Card', 'domain-for-sale'),
            self::PRESET_BORDERED => esc_html__('Bordered', 'domain-for-sale'),
            self::PRESET_FLAT     => esc_html__('Flat', 'domain-for-sale'),
            self::PRESET_MINIMAL  => esc_html__('Minimal', 'domain-for-sale'),
        );
    }

    /**
     * Where a card's description text comes from.
     *
     * @return array<string,string>
     */
    public static function description_sources(): array
    {
        return array(
            self::DESC_TAGLINE => esc_html__('Listing tagline (recommended)', 'domain-for-sale'),
            self::DESC_CONTENT => esc_html__('Landing page sale copy', 'domain-for-sale'),
            self::DESC_NONE    => esc_html__('No description', 'domain-for-sale'),
        );
    }

    /**
     * Small attribute chips a card may show under its name.
     *
     * @return array<string,string>
     */
    public static function chip_options(): array
    {
        return array(
            'extension'    => esc_html__('Extension', 'domain-for-sale'),
            'characters'   => esc_html__('Character count', 'domain-for-sale'),
            'length_label' => esc_html__('Length label', 'domain-for-sale'),
        );
    }

    /**
     * Badges a card may show above its name.
     *
     * @return array<string,string>
     */
    public static function badge_options(): array
    {
        return array(
            'featured' => esc_html__('Featured', 'domain-for-sale'),
            'new'      => esc_html__('New', 'domain-for-sale'),
            'reduced'  => esc_html__('Price reduced', 'domain-for-sale'),
            'sold'     => esc_html__('Sold', 'domain-for-sale'),
        );
    }

    /**
     * How the seller orders the listing before any buyer sorting applies.
     *
     * @return array<string,string>
     */
    public static function orderby_options(): array
    {
        return array(
            'date'   => esc_html__('Date added', 'domain-for-sale'),
            'name'   => esc_html__('Domain name', 'domain-for-sale'),
            'price'  => esc_html__('Price', 'domain-for-sale'),
            'length' => esc_html__('Character length', 'domain-for-sale'),
        );
    }

    /**
     * Filters the buyer-facing filter bar can expose.
     *
     * Keyed by facet, in the order the switches and the panel both use.
     *
     * @return array<string,string>
     */
    public static function buyer_filter_options(): array
    {
        return array(
            'search'      => esc_html__('Search', 'domain-for-sale'),
            'sale_status' => esc_html__('Sale status', 'domain-for-sale'),
            'sale_method' => esc_html__('Sale method', 'domain-for-sale'),
            'extension'   => esc_html__('Extension', 'domain-for-sale'),
            'price'       => esc_html__('Price range', 'domain-for-sale'),
            'length'      => esc_html__('Character length', 'domain-for-sale'),
            'category'    => esc_html__('Category', 'domain-for-sale'),
            'featured'    => esc_html__('Featured', 'domain-for-sale'),
        );
    }

    /**
     * The one-line explanation shown under each filter's switch.
     *
     * Separate from the labels so a seller reading the list learns what each
     * filter actually narrows by, rather than having to publish and look.
     *
     * @return array<string,string>
     */
    public static function buyer_filter_descriptions(): array
    {
        return array(
            'search'      => esc_html__('Free-text box matching the domain name and description.', 'domain-for-sale'),
            'sale_status' => esc_html__('Available, reserved or sold.', 'domain-for-sale'),
            'sale_method' => esc_html__('Fixed price, make an offer, accepting bids — and escrow.', 'domain-for-sale'),
            'extension'   => esc_html__('.com, .io and every other extension in the listing.', 'domain-for-sale'),
            'price'       => esc_html__('Price bands derived from what the listing contains.', 'domain-for-sale'),
            'length'      => esc_html__('Character-count bands, ignoring the extension.', 'domain-for-sale'),
            'category'    => esc_html__('The categories assigned to the domains in this listing.', 'domain-for-sale'),
            'featured'    => esc_html__('Narrow to the domains marked featured.', 'domain-for-sale'),
        );
    }

    /**
     * Sort orders offered in the buyer-facing sort dropdown.
     *
     * Keys double as the JS sort ids, so the dropdown and the client-side
     * comparator cannot disagree about what "price-asc" means.
     *
     * @return array<string,string>
     */
    public static function sort_options(): array
    {
        return array(
            'newest'     => esc_html__('Newest first', 'domain-for-sale'),
            'oldest'     => esc_html__('Oldest first', 'domain-for-sale'),
            'price-asc'  => esc_html__('Price: low to high', 'domain-for-sale'),
            'price-desc' => esc_html__('Price: high to low', 'domain-for-sale'),
            'name-asc'   => esc_html__('Name: A–Z', 'domain-for-sale'),
            'name-desc'  => esc_html__('Name: Z–A', 'domain-for-sale'),
            'length-asc' => esc_html__('Shortest first', 'domain-for-sale'),
        );
    }

    /**
     * The headings the buyer-facing filter panel prints above each group.
     *
     * Separate from buyer_filter_options(), which names the same facets for the
     * seller. A buyer reads "Sale type"; the admin schema calls it a method.
     *
     * @return array<string,string>
     */
    public static function facet_headings(): array
    {
        return array(
            'sale_method' => esc_html__('Sale type', 'domain-for-sale'),
            'sale_status' => esc_html__('Status', 'domain-for-sale'),
            'extension'   => esc_html__('Extension', 'domain-for-sale'),
            'length'      => esc_html__('Character length', 'domain-for-sale'),
            'price'       => esc_html__('Price range', 'domain-for-sale'),
            'category'    => esc_html__('Category', 'domain-for-sale'),
            'featured'    => esc_html__('Featured', 'domain-for-sale'),
        );
    }

    /**
     * How the facet groups are presented to a buyer.
     *
     * @return array<string,string>
     */
    public static function filter_display_options(): array
    {
        return array(
            'buttons'   => esc_html__('Buttons', 'domain-for-sale'),
            'dropdowns' => esc_html__('Dropdowns', 'domain-for-sale'),
        );
    }

    /**
     * The label on the chip that clears a facet ("All", "Any").
     *
     * @param string $facet Facet key.
     * @return string
     */
    public static function facet_reset_label(string $facet): string
    {
        return in_array($facet, array('price', 'length'), true)
            ? esc_html__('Any', 'domain-for-sale')
            : esc_html__('All', 'domain-for-sale');
    }

    /**
     * The reset line a closed dropdown shows for a facet.
     *
     * A chip sits under its own heading, so "All" is enough there. A closed
     * select shows only this line, so it has to name the facet too — "All
     * Status", "Any Price range".
     *
     * Featured is the exception the pattern cannot cover: its heading is an
     * adjective, and "All Featured" reads as the opposite of what the reset
     * does. It names what it restores to instead.
     *
     * @param string $facet   Facet key.
     * @param string $heading The facet's buyer-facing heading.
     * @return string
     */
    public static function facet_reset_long(string $facet, string $heading): string
    {
        if ('featured' === $facet) {
            return esc_html__('All domains', 'domain-for-sale');
        }

        return sprintf(
            /* translators: 1: reset word such as "All", 2: the filter's name. */
            _x('%1$s %2$s', 'filter dropdown placeholder', 'domain-for-sale'),
            self::facet_reset_label($facet),
            $heading
        );
    }

    // ─── Range buckets ──────────────────────────────────────────────────────

    /**
     * Round a threshold to a figure a buyer would recognise (3,166 → 3,000).
     *
     * Price buckets are derived from whatever the listing happens to contain,
     * so without this the chips would read "Under $3,166" — accurate, and
     * useless as a filter label.
     *
     * @param float $value Raw threshold.
     * @return int
     */
    public static function nice_round(float $value, float $divisor = 2): int
    {
        if ($value <= 0) {
            return 0;
        }

        $magnitude = pow(10, floor(log10($value)));
        $step      = max(1, $magnitude / $divisor);

        return (int) (round($value / $step) * $step);
    }

    /**
     * A short, chip-sized price ("$3k", "$1.5k", "$800").
     *
     * @param float  $value    Amount.
     * @param string $currency Currency symbol.
     * @return string
     */
    public static function short_price(float $value, string $currency): string
    {
        if ($value < 1000) {
            return $currency . number_format_i18n($value, 0);
        }

        $thousands = $value / 1000;
        $decimals  = (fmod($value, 1000) === 0.0) ? 0 : 1;

        /* translators: %s: an amount in thousands, e.g. "$3" in "$3k". */
        return sprintf(esc_html__('%sk', 'domain-for-sale'), $currency . number_format_i18n($thousands, $decimals));
    }



    // ─── Domain name helpers ────────────────────────────────────────────────

    /**
     * The extension of a domain name, dot included ("example.co" → ".co").
     *
     * Multi-label suffixes ("co.uk") are returned whole so a listing can filter
     * on them as one extension rather than on a meaningless trailing ".uk".
     *
     * @param string $domain Domain name.
     * @return string '' when the name has no dot.
     */
    public static function extension(string $domain): string
    {
        $domain = strtolower(trim($domain));
        $domain = preg_replace('#^https?://#', '', $domain);
        $domain = rtrim((string) $domain, '/');

        $dot = strpos((string) $domain, '.');

        return false === $dot ? '' : substr((string) $domain, $dot);
    }

    /**
     * The part of a domain before its extension ("example.co" → "example").
     *
     * @param string $domain Domain name.
     * @return string
     */
    public static function stem(string $domain): string
    {
        $domain    = strtolower(trim($domain));
        $extension = self::extension($domain);

        return '' === $extension ? $domain : substr($domain, 0, -strlen($extension));
    }

    /**
     * A short-name badge ("3-letter") for names brief enough to be notable.
     *
     * Anything longer gets no label — a "12-letter" chip is noise, not a
     * selling point, so the chip simply doesn't render.
     *
     * @param string $domain Domain name.
     * @return string '' when the name is not notably short.
     */
    public static function length_label(string $domain): string
    {
        $length = strlen(self::stem($domain));

        if ($length < 1 || $length > 5) {
            return '';
        }

        /* translators: %d: number of letters in a domain name. */
        return sprintf(esc_html__('%d-letter', 'domain-for-sale'), $length);
    }

    /**
     * Every category a domain has been filed under.
     *
     * Keyed by name because that is what a listing stores and what the tax
     * query matches on, so the chips a seller picks from and the value saved
     * are the same string.
     *
     * @return array<string,string>
     */
    public static function known_categories(): array
    {
        static $cache = null;

        if (null !== $cache) {
            return $cache;
        }

        $terms = get_terms(array(
            'taxonomy'   => DomainModel::TAXONOMY,
            'hide_empty' => false,
        ));

        $out = array();
        if (! is_wp_error($terms)) {
            foreach ($terms as $term) {
                $out[$term->name] = $term->name;
            }
        }

        $cache = $out;

        return $cache;
    }

    /**
     * Every extension currently in use across the site's domains.
     *
     * Powers the extension chips in both the listing admin and the buyer filter
     * bar, so sellers pick from what they actually own rather than typing TLDs.
     *
     * @return array<string,string> extension => extension, ready for a field's options.
     */
    public static function known_extensions(): array
    {
        static $cache = null;

        if (null !== $cache) {
            return $cache;
        }

        // Read from the domain records: the name an extension is derived from
        // moved there in 3.7.0, so scanning templates now yields nothing on a
        // site whose templates were created after the split.
        $domains = get_posts(
            array(
                'post_type'        => DomainModel::POST_TYPE,
                'post_status'      => array('publish', 'draft', 'pending', 'private'),
                'posts_per_page'   => -1,
                'fields'           => 'ids',
                'no_found_rows'    => true,
                'suppress_filters' => false,
            )
        );

        $extensions = array();
        foreach ($domains as $domain_id) {
            $options   = DomainResolver::domain_options((int) $domain_id);
            $extension = self::extension((string) ($options['domain_name'] ?? ''));

            if ('' !== $extension) {
                $extensions[$extension] = $extension;
            }
        }

        ksort($extensions);
        $cache = $extensions;

        return $cache;
    }
}
