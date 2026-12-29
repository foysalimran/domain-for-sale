<?php

namespace ThemeAtelier\DomainForSale\Frontend\Helpers;

if (! defined('ABSPATH')) {
    exit; // Direct access is not allowed.
}

use ThemeAtelier\DomainForSale\Includes\DomainLogo;
use ThemeAtelier\DomainForSale\Includes\DomainModel;
use ThemeAtelier\DomainForSale\Includes\DomainResolver;
use ThemeAtelier\DomainForSale\Includes\ListingModel;

/**
 * Renders the [domain_listing] grid/list.
 *
 * The listing is built in two passes. The seller's rules (the Domains tab)
 * decide which domains exist in the block at all; that set is resolved here in
 * PHP and printed in full. The buyer's filter bar then narrows what is visible
 * client-side, which is why every card carries its filterable facts as data
 * attributes — no round trip, and the listing still renders without JS.
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/public
 *
 * @since 2.0.0
 */

// If this file is called directly, abort.
if (!defined('WPINC')) {
	die;
}

class DomainListingLoopHtml
{
	/**
	 * Wrapper classes for the listing section.
	 *
	 * @param array  $options              Listing options (unused; kept for template overrides).
	 * @param string $layout_preset        The selected layout name.
	 * @param int    $domain_listing_gl_id The listing post ID.
	 * @param string $item_same_height_class Legacy equal-height class.
	 * @return void
	 */
	public static function domain_listing_wrapper_classes($options, $layout_preset, $domain_listing_gl_id, $item_same_height_class = '')
	{
		$wrapper_class = "ta-domain-listing-section ta-container domain-listing-wrapper-{$domain_listing_gl_id}";
		$wrapper_class .= $item_same_height_class;

		echo esc_attr($wrapper_class);
	}

	/**
	 * Preloader
	 *
	 * @param bool $preloader show preloader.
	 * @return void
	 */
	public static function domain_listing_preloader($preloader)
	{
		if ($preloader) {
			ob_start();
			include Helpers::dfs_locate_template('preloader.php');
			$preloader = apply_filters('domain_listing_preloader', ob_get_clean());
			echo wp_kses_post($preloader);
		}
	}

	// ─── Entry point ────────────────────────────────────────────────────────

	/**
	 * Render a listing.
	 *
	 * @param int    $listing_gl_id            Listing post ID.
	 * @param array  $listing_template_options The listing options blob.
	 * @param string $section_title            The listing post title.
	 * @return void
	 */
	public static function domain_listing_html_show($listing_gl_id, $listing_template_options, $section_title)
	{
		$listing_template_options = is_array($listing_template_options) ? $listing_template_options : array();

		$currency = self::currency_symbol();
		$cards    = self::collect_cards($listing_template_options, $currency);

		$filter_bar   = ListingModel::flag($listing_template_options, 'show_filter_bar');
		$paginate     = ListingModel::flag($listing_template_options, 'show_domain_pagination');
		$per_page     = max(1, (int) ListingModel::option($listing_template_options, 'domain_per_page'));
		$total        = count($cards);

		// Two render modes. With the filter bar on, every card is printed and JS
		// owns paging — otherwise a filtered-out card on page 2 would leave gaps
		// and a wrong page count. With it off, the server pages as it always has.
		$page = 1;
		if (! $filter_bar && $paginate && $total > $per_page) {
			$paged_var = 'paged' . $listing_gl_id;
			// Read-only pagination link (no state change); the value is sanitized
			// here, so no nonce is required for this bookmarkable GET param.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$page  = isset($_GET[$paged_var]) ? absint(wp_unslash($_GET[$paged_var])) : 1;
			$page  = max(1, $page);
			$cards = array_slice($cards, ($page - 1) * $per_page, $per_page);
		}

		// Everything the templates and the client script need, in one bag so a
		// theme override receives the same context this file works from.
		$listing = array(
			'id'            => (int) $listing_gl_id,
			'options'       => $listing_template_options,
			// Always the grid shell. The per-listing "Choose Layout" preset was
			// removed; `default_layout` below is what decides grid vs list, and
			// Template_listing.php reads that instead of this.
			'layout'        => 'grid_layout',
			'title'         => $section_title,
			'currency'      => $currency,
			'cards'         => $cards,
			'total'         => $total,
			'filter_bar'    => $filter_bar,
			'paginate'      => $paginate,
			'per_page'      => $per_page,
			'page'          => $page,
			'columns'       => self::column_map($listing_template_options),
			'style_vars'    => self::style_vars($listing_template_options),
			'preset'        => self::preset($listing_template_options),
			'default_layout' => self::default_layout($listing_template_options),
			'layout_switch' => self::layout_switch($listing_template_options),
			'facets'        => self::facets($cards, $listing_template_options, $currency),
		);

		include Helpers::dfs_locate_template('Template_grid.php');
	}

	// ─── Archives ───────────────────────────────────────────────────────────

	/**
	 * The options the domains archive renders with.
	 *
	 * The whole catalogue, styled like the site's listings — see
	 * borrowed_listing_options() for how that borrowing works and why.
	 *
	 * @param string $heading The heading above the results.
	 * @param string $intro   Optional lede under it.
	 * @return array<string,mixed>
	 */
	public static function archive_options(string $heading, string $intro = ''): array
	{
		$listing_id = (int) apply_filters(
			'domain_for_sale_domain_archive_listing',
			self::style_source_listing_id()
		);

		$options = self::borrowed_listing_options($listing_id);

		$options['listing_heading'] = $heading;
		$options['listing_intro']   = $intro;

		return apply_filters('domain_for_sale_domain_archive_options', $options, $listing_id);
	}

	/**
	 * The options a category archive renders with.
	 *
	 * As above, narrowed to one term.
	 *
	 * @param \WP_Term $term The archive's term.
	 * @return array<string,mixed>
	 */
	public static function category_archive_options($term): array
	{
		$listing_id = (int) apply_filters(
			'domain_for_sale_category_archive_listing',
			self::style_source_listing_id(),
			$term
		);

		$options = self::borrowed_listing_options($listing_id);

		$options['listing_category_ids'] = array((int) $term->term_id);
		$options['listing_heading']      = $term->name;
		$options['listing_intro']        = trim(wp_strip_all_tags((string) term_description($term)));

		return apply_filters('domain_for_sale_category_archive_options', $options, $term, $listing_id);
	}

	/**
	 * A listing's options, made fit for an archive to render with.
	 *
	 * An archive has no listing post behind it, but it is meant to look like
	 * one — same cards, same filter bar, same style preset — so it borrows a
	 * real listing's options and swaps out only what the archive owns: which
	 * domains are in it, and the heading above them. Everything the site has
	 * styled on its listings therefore carries over untouched, and a listing
	 * restyled later restyles the archives with it.
	 *
	 * With no listing to borrow from, the empty array falls through to
	 * ListingModel::defaults() at every read — the same look a newly created
	 * listing has.
	 *
	 * @param int $listing_id The listing to borrow from, or 0 for defaults.
	 * @return array<string,mixed>
	 */
	private static function borrowed_listing_options(int $listing_id): array
	{
		$options = $listing_id ? get_post_meta($listing_id, 'listing_template_options', true) : array();
		$options = is_array($options) ? $options : array();

		// The borrowed listing's own shortlist is about that listing, not this
		// archive. Carrying it over would let one listing's "include only"
		// blank out an archive of domains that plainly belong in it.
		unset(
			$options['listing_categories'],
			$options['include_only_domains'],
			$options['exclude_domains']
		);

		// An archive is the complete set by definition; the borrowed listing's
		// cap ("show 15 of these") is a choice about that block. Paging still
		// applies — that is a display limit, not a limit on what is listed.
		$options['domain_limit'] = 0;

		return $options;
	}

	/**
	 * The listing an archive takes its styling from.
	 *
	 * The most recently published listing, on the reasoning that it reflects
	 * how the site presents domains today. Sites that would rather pin one can
	 * return its id from `domain_for_sale_domain_archive_listing` or
	 * `domain_for_sale_category_archive_listing`.
	 *
	 * @return int Listing post id, or 0 when the site has none.
	 */
	private static function style_source_listing_id(): int
	{
		$listings = get_posts(
			array(
				'post_type'        => 'domain_listing',
				'post_status'      => 'publish',
				'posts_per_page'   => 1,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);

		return $listings ? (int) $listings[0] : 0;
	}

	/**
	 * A ready-to-render context for a short, fixed run of domains — the
	 * "Related domains" section at the foot of a single domain page.
	 *
	 * That section used to draw its own cards: a name, a tagline and a price
	 * string, in markup nothing else on the site used. It therefore drifted
	 * from the listings it sits beside — no logo, no badges, no chips, no
	 * "Escrow.com protected" note, and a price line phrased by a second
	 * implementation. This hands it the listing's own card instead, built by
	 * build_card() and drawn by render_card(), so a domain looks and behaves
	 * the same wherever it appears.
	 *
	 * The styling is borrowed the way the archives borrow it — from the site's
	 * most recent listing — so the section follows whatever the seller has
	 * styled their listings to look like. The borrowed listing's *contents* do
	 * not come with it: which domains are related is the caller's question, and
	 * the ids are rendered in the order given.
	 *
	 * Cards the listing rules would drop are dropped here too (a sold domain on
	 * a site that hides sold ones), as is any domain with no page to link to —
	 * a card with nowhere to go is not an onward step, which is the only thing
	 * this section is for.
	 *
	 * @param int[] $domain_ids Domain post ids, in the order to show them.
	 * @return array{options:array,currency:string,cards:array,preset:string,style_vars:string}
	 */
	public static function related_listing(array $domain_ids): array
	{
		$listing_id = (int) apply_filters(
			'domain_for_sale_related_domains_listing',
			self::style_source_listing_id()
		);

		$options  = self::borrowed_listing_options($listing_id);
		$currency = self::currency_symbol();
		$cards    = array();

		foreach ($domain_ids as $domain_id) {
			$post = get_post((int) $domain_id);

			if (! $post instanceof \WP_Post || DomainModel::POST_TYPE !== get_post_type($post)) {
				continue;
			}

			$card = self::build_card($post, $options, $currency);

			if (null === $card || '' === $card['permalink']) {
				continue;
			}

			// The client script's stable-order tiebreaker, and the only reason
			// render_card() needs it. Assigned after filtering so the printed
			// cards are numbered 0..n with no gaps, exactly as a listing's are.
			$card['index'] = count($cards);
			$cards[]       = $card;
		}

		return array(
			'options'    => $options,
			'currency'   => $currency,
			'cards'      => $cards,
			'preset'     => self::preset($options),
			'style_vars' => self::style_vars($options),
		);
	}

	// ─── Card collection ────────────────────────────────────────────────────

	/**
	 * Resolve the listing's domains into ready-to-render card data.
	 *
	 * @param array  $options  The listing options blob.
	 * @param string $currency Currency symbol.
	 * @return array<int,array>
	 */
	private static function collect_cards(array $options, string $currency): array
	{
		$include = self::as_domain_ids((array) ($options['include_only_domains'] ?? array()));
		$exclude = self::as_domain_ids((array) ($options['exclude_domains'] ?? array()));

		// Domains, not templates. A listing advertises what is for sale, and
		// since 3.7.0 that is the `dfs_domain` record — the name, price, status
		// and categories all live there. Querying templates listed the *designs*
		// instead: a domain rendered by two templates appeared twice, a domain
		// with no template never appeared at all, and every card read its price
		// and status from a template blob those fields had moved out of.
		$args = array(
			'post_type'      => DomainModel::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'no_found_rows'  => true,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		// "Include only" is an explicit shortlist and wins outright; exclusions
		// are only meaningful against the open set.
		if ($include) {
			$args['post__in'] = $include;
		} elseif ($exclude) {
			$args['post__not_in'] = $exclude;
		}

		// Term ids win over names where both are set. The listing editor saves
		// names, which is fine for a hand-picked list; a category archive knows
		// exactly which term it is for, and two terms may share a name under
		// different parents — matching by name there would show a sibling's
		// domains on the wrong page. `include_children` follows the hierarchy,
		// so a parent's archive also lists what is filed under its children.
		$category_ids = array_filter(array_map('absint', (array) ($options['listing_category_ids'] ?? array())));
		$categories   = array_filter(array_map('strval', (array) ($options['listing_categories'] ?? array())));

		if ($category_ids) {
			$args['tax_query'] = array(
				array(
					'taxonomy'         => DomainModel::TAXONOMY,
					'field'            => 'term_id',
					'terms'            => array_values($category_ids),
					'include_children' => true,
				),
			);
		} elseif ($categories) {
			$args['tax_query'] = array(
				array(
					'taxonomy' => DomainModel::TAXONOMY,
					'field'    => 'name',
					'terms'    => $categories,
				),
			);
		}

		$cards = array();
		foreach (get_posts($args) as $post) {
			$card = self::build_card($post, $options, $currency);
			if ($card && self::passes_seller_filters($card, $options)) {
				$cards[] = $card;
			}
		}

		$cards = self::sort_cards($cards, $options);

		$limit = (int) ListingModel::option($options, 'domain_limit');
		if ($limit > 0) {
			$cards = array_slice($cards, 0, $limit);
		}

		// Re-index after slicing so the client script's stable "original order"
		// tiebreaker matches what was actually printed.
		foreach ($cards as $i => $card) {
			$cards[$i]['index'] = $i;
		}

		return $cards;
	}

	/**
	 * Normalize saved include/exclude ids to domain ids.
	 *
	 * These pickers listed templates before 3.7.0, so a listing saved then holds
	 * template ids. Matching those against a domain query would quietly return
	 * nothing — an "include only" list that silently empties the listing — so a
	 * template id is followed to the domain it renders.
	 *
	 * @param array $ids Saved ids, of either post type.
	 * @return int[] Domain ids.
	 */
	private static function as_domain_ids(array $ids): array
	{
		$out = array();

		foreach ($ids as $id) {
			$id = (int) $id;
			if ($id <= 0) {
				continue;
			}

			if (get_post_type($id) === DomainModel::TEMPLATE_POST_TYPE) {
				$id = DomainResolver::domain_id_for_template($id);
			}

			if ($id > 0) {
				$out[] = $id;
			}
		}

		return array_values(array_unique($out));
	}

	/**
	 * Turn one domain post into the facts a card renders and filters on.
	 *
	 * @param \WP_Post $post     Domain post.
	 * @param array    $options  The listing options blob.
	 * @param string   $currency Currency symbol.
	 * @return array|null Null when this listing hides the domain.
	 */
	private static function build_card(\WP_Post $post, array $options, string $currency): ?array
	{
		$domain_options = DomainResolver::domain_options($post->ID);

		// Per listing since 3.8.0 — the Domains tab's "Hide sold domains".
		// Listings saved before the move inherit what the old site-wide switch
		// said, so their output is unchanged until the seller says otherwise.
		if (ListingModel::sold_hidden($domain_options, $options)) {
			return null;
		}

		$name   = trim((string) ($domain_options['domain_name'] ?? ''));
		$status = DomainModel::sale_status($domain_options['sale_status'] ?? '');
		$method = DomainModel::sale_method($domain_options['sale_method'] ?? '');

		$asking  = (float) ($domain_options['asking_price'] ?? 0);
		$reduced = DomainModel::is_price_reduced($domain_options);
		$price   = self::card_price($post->ID, $domain_options, $method);

		$card = array(
			'id'          => (int) $post->ID,
			'name'        => $name,
			// The domain has no page of its own; a card links to the template
			// that renders it, and is left unlinked when nothing does yet.
			'permalink'   => self::card_permalink($post->ID),
			'logo'        => self::card_logo($post->ID),
			'description' => self::card_description($domain_options, $options),
			'extension'   => ListingModel::extension($name),
			'length'      => strlen(ListingModel::stem($name)),
			'status'      => $status,
			'method'      => $method,
			'featured'    => ! empty($domain_options['featured']),
			'reduced'     => $reduced,
			'asking'      => $asking,
			'price'       => $price,
			'escrow'      => DomainModel::escrow_enabled($domain_options),
			// Always zero. Pro reads its bid store here; auctions ship with
			// Pro, so nothing in this build records a bid to count. The key
			// stays so the card data shape matches Pro's and the template that
			// consumes it needs no branch of its own.
			'bid_count'   => 0,
			'categories'  => wp_get_post_terms($post->ID, DomainModel::TAXONOMY, array('fields' => 'names')),
			'timestamp'   => (int) get_post_time('U', true, $post),
			'sold_date'   => trim((string) ($domain_options['sold_date'] ?? '')),
			'currency'    => $currency,
		);

		$card['categories'] = is_wp_error($card['categories']) ? array() : $card['categories'];
		$card['is_new']     = self::is_new($card['timestamp'], $options);
		$card['badges']     = self::card_badges($card, $options);
		$card['chips']      = self::card_chips($card, $options);

		return $card;
	}

	/**
	 * The domain's logo, ready to render, or '' when it has none.
	 *
	 * Goes through DomainLogo so a logo saved only to the options blob is found
	 * as well as one that reached the featured image — the two are one control
	 * in the editor, and reading the thumbnail alone missed half the cases.
	 *
	 * @param int $domain_id Domain post id.
	 * @return string Image URL, or '' when the domain has no logo.
	 */
	private static function card_logo(int $domain_id): string
	{
		$attachment_id = DomainLogo::for_domain($domain_id);

		if ($attachment_id <= 0) {
			return '';
		}

		// The card renders it at 24px, so the thumbnail size is plenty; fall
		// back to the full URL for an attachment with no generated sizes.
		$url = wp_get_attachment_image_url($attachment_id, 'thumbnail');

		return (string) ($url ?: wp_get_attachment_url($attachment_id) ?: '');
	}

	/**
	 * Where a card links to.
	 *
	 * Preview keeps its own flag so a card opened from the admin preview lands
	 * on the clean render rather than the theme-wrapped page.
	 *
	 * @param int $domain_id Domain post id.
	 * @return string Permalink, or '' when no template renders this domain.
	 */
	private static function card_permalink(int $domain_id): string
	{
		$url = DomainResolver::permalink_for_domain($domain_id);

		if ('' === $url) {
			return '';
		}

		return Helpers::dfs_is_preview() ? add_query_arg('dfs_preview', 1, $url) : $url;
	}

	/**
	 * The description a card shows, per the listing's "Card description" choice.
	 *
	 * @param array $domain_options  The domain options blob.
	 * @param array $listing_options The listing options blob.
	 * @return string
	 */
	private static function card_description(array $domain_options, array $listing_options): string
	{
		$source = (string) ListingModel::option($listing_options, 'card_description');

		if (ListingModel::DESC_NONE === $source) {
			return '';
		}

		$tagline = trim((string) ($domain_options['listing_tagline'] ?? ''));

		if (ListingModel::DESC_TAGLINE === $source) {
			// The tagline is written for the card, so it prints as-is. Falling
			// back to the sale copy keeps listings written before the tagline
			// field existed from rendering as empty cards.
			return '' !== $tagline
				? $tagline
				: wp_trim_words(Helpers::plain_text((string) ($domain_options['sale_content'] ?? '')), 22, '…');
		}

		return wp_trim_words(Helpers::plain_text((string) ($domain_options['sale_content'] ?? '')), 22, '…');
	}

	/**
	 * Whether a domain is recent enough for a "New" badge.
	 *
	 * @param int   $timestamp Publish time (UTC).
	 * @param array $options   The listing options blob.
	 * @return bool
	 */
	private static function is_new(int $timestamp, array $options): bool
	{
		$days = (int) ListingModel::option($options, 'new_badge_days');

		if ($days < 1 || $timestamp < 1) {
			return false;
		}

		return (time() - $timestamp) <= ($days * DAY_IN_SECONDS);
	}

	/**
	 * The badges a card shows, limited to the ones the listing enables.
	 *
	 * @param array $card    Card data.
	 * @param array $options The listing options blob.
	 * @return array<int,array{key:string,label:string}>
	 */
	private static function card_badges(array $card, array $options): array
	{
		$enabled = (array) ListingModel::option($options, 'card_badges');
		$badges  = array();

		$add = static function ($key, $label) use ($enabled, &$badges) {
			if (in_array($key, $enabled, true)) {
				$badges[] = array('key' => $key, 'label' => $label);
			}
		};

		if (DomainModel::STATUS_SOLD === $card['status']) {
			// A sold card says one thing. Featured/new/reduced on a name nobody
			// can buy is noise, so the sold badge stands alone.
			$add('sold', esc_html__('Sold', 'domain-for-sale'));
			return $badges;
		}

		if (DomainModel::STATUS_RESERVED === $card['status']) {
			$badges[] = array('key' => 'reserved', 'label' => esc_html__('Reserved', 'domain-for-sale'));
			return $badges;
		}

		if ($card['featured']) {
			$add('featured', esc_html__('Featured', 'domain-for-sale'));
		}
		if ($card['is_new']) {
			$add('new', esc_html__('New', 'domain-for-sale'));
		}
		if ($card['reduced']) {
			$add('reduced', esc_html__('Price reduced', 'domain-for-sale'));
		}

		return $badges;
	}

	/**
	 * The attribute chips a card shows.
	 *
	 * Chips only render for notable values — a ".com" chip on a page of .coms
	 * and a "14 characters" chip both cost attention without earning it.
	 *
	 * @param array $card    Card data.
	 * @param array $options The listing options blob.
	 * @return array<int,string>
	 */
	private static function card_chips(array $card, array $options): array
	{
		$enabled = (array) ListingModel::option($options, 'card_chips');
		$chips   = array();

		if (in_array('extension', $enabled, true) && '' !== $card['extension'] && '.com' !== $card['extension']) {
			$chips[] = $card['extension'];
		}

		if (in_array('length_label', $enabled, true)) {
			$label = ListingModel::length_label($card['name']);
			if ('' !== $label) {
				$chips[] = $label;
			}
		}

		if (in_array('characters', $enabled, true) && $card['length'] > 0) {
			/* translators: %d: number of characters in a domain name. */
			$chips[] = sprintf(esc_html__('%d characters', 'domain-for-sale'), $card['length']);
		}

		return $chips;
	}

	/**
	 * Whether a card survives the seller's Domains-tab rules.
	 *
	 * These run in PHP rather than the query because sale status, sale method
	 * and price all live inside the serialized options blob, which meta_query
	 * cannot match reliably.
	 *
	 * @param array $card    Card data.
	 * @param array $options The listing options blob.
	 * @return bool
	 */
	private static function passes_seller_filters(array $card, array $options): bool
	{
		$statuses = (array) ListingModel::option($options, 'filter_sale_status');
		if ($statuses && ! in_array($card['status'], $statuses, true)) {
			return false;
		}

		$methods = (array) ListingModel::option($options, 'filter_sale_method');
		if ($methods && ! in_array($card['method'], $methods, true)) {
			return false;
		}

		$extensions = (array) ListingModel::option($options, 'filter_extensions');
		if ($extensions && ! in_array($card['extension'], $extensions, true)) {
			return false;
		}

		if (ListingModel::flag($options, 'filter_featured_only') && ! $card['featured']) {
			return false;
		}

		// A domain with no price is offer-only, not "free" — a price range must
		// never silently drop it.
		if ($card['price'] > 0) {
			$min = ListingModel::option($options, 'filter_price_min');
			$max = ListingModel::option($options, 'filter_price_max');

			if ('' !== $min && null !== $min && $card['price'] < (float) $min) {
				return false;
			}
			if ('' !== $max && null !== $max && (float) $max > 0 && $card['price'] > (float) $max) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Order the cards per the listing's Order by / Direction choice.
	 *
	 * Two rules outrank the chosen order: sold domains always sink to the end,
	 * and featured domains float to the top of what remains.
	 *
	 * @param array $cards   Card data.
	 * @param array $options The listing options blob.
	 * @return array
	 */
	private static function sort_cards(array $cards, array $options): array
	{
		$orderby = (string) ListingModel::option($options, 'listing_orderby');
		$desc    = 'DESC' === strtoupper((string) ListingModel::option($options, 'filter_order'));

		usort($cards, static function ($a, $b) use ($orderby, $desc) {
			// Sold names sink to the very end, ahead of every other rule —
			// including Featured. They are kept for social proof, not to be
			// shopped, so nothing a buyer can still act on should sit below
			// one. This deliberately outranks the featured pin below.
			$a_sold = DomainModel::STATUS_SOLD === $a['status'];
			$b_sold = DomainModel::STATUS_SOLD === $b['status'];
			if ($a_sold !== $b_sold) {
				return $a_sold ? 1 : -1;
			}

			if ($a['featured'] !== $b['featured']) {
				return $a['featured'] ? -1 : 1;
			}

			switch ($orderby) {
				case 'name':
					$cmp = strcasecmp($a['name'], $b['name']);
					break;
				case 'price':
					$cmp = $a['price'] <=> $b['price'];
					break;
				case 'length':
					$cmp = $a['length'] <=> $b['length'];
					break;
				default:
					$cmp = $a['timestamp'] <=> $b['timestamp'];
			}

			return $desc ? -$cmp : $cmp;
		});

		return $cards;
	}

	// ─── Filter-bar facets ──────────────────────────────────────────────────

	/**
	 * The filter groups to render, each with the choices this listing can fill.
	 *
	 * Every group is single-select and opens on an "All"/"Any" chip, so a buyer
	 * narrows by one dimension at a time and can always get back to the full
	 * listing in one click. A group whose values are identical across the
	 * listing can only ever be a no-op, so it is dropped rather than shown as a
	 * dead control.
	 *
	 * @param array  $cards    Card data.
	 * @param array  $options  The listing options blob.
	 * @param string $currency Currency symbol.
	 * @return array<string,array>
	 */
	private static function facets(array $cards, array $options, string $currency): array
	{
		if (! ListingModel::flag($options, 'show_filter_bar')) {
			return array();
		}

		$enabled  = ListingModel::enabled_filters($options);
		$headings = ListingModel::facet_headings();
		$facets   = array();

		$distinct = static function ($key) use ($cards) {
			$values = array();
			foreach ($cards as $card) {
				if ('' !== $card[$key] && null !== $card[$key]) {
					$values[$card[$key]] = true;
				}
			}
			return array_keys($values);
		};

		$add = static function ($key, $choices) use (&$facets, $headings) {
			// The seller decides which groups appear, under Buyer controls →
			// "Filters visitors see"; the data only decides the choices inside
			// them. Second-guessing that with a "needs two choices" rule made
			// enabled filters vanish with no way to tell why, so a group is
			// dropped only when it has nothing at all to offer.
			if (count($choices) > 0) {
				$heading = $headings[$key] ?? $key;
				$reset   = ListingModel::facet_reset_label($key);

				$facets[$key] = array(
					'heading' => $heading,
					'reset'   => $reset,
					'reset_long' => ListingModel::facet_reset_long($key, $heading),
					'choices' => $choices,
				);
			}
		};

		if (in_array('search', $enabled, true)) {
			$facets['search'] = array('heading' => '', 'reset' => '', 'choices' => array());
		}

		// The seven grouped facets — sale method, sale status, extension,
		// character length, price band, category and featured — are built here in
		// Pro. They make up the filter panel, which ships with Pro:
		// ListingModel::enabled_filters() yields nothing but `search` in this
		// build, so every one of those branches was unreachable and the helpers
		// behind them (length_buckets, price_buckets) had no caller left.

		return $facets;
	}

	// ─── Presentation helpers ───────────────────────────────────────────────

	/**
	 * The site's currency symbol.
	 *
	 * @return string
	 */
	private static function currency_symbol(): string
	{
		$settings = get_option('dfs-opt');
		$currency = is_array($settings) ? ($settings['price_currency'] ?? 'usd') : 'usd';

		// The same symbol as every other price (Helpers::price_currency). This
		// used to be its own switch, which printed "$" for any other currency.
		return Helpers::price_currency((string) $currency);
	}

	/**
	 * Normalized card style preset.
	 *
	 * @param array $options The listing options blob.
	 * @return string
	 */
	private static function preset(array $options): string
	{
		$preset = (string) ListingModel::option($options, 'card_style_preset');

		return isset(ListingModel::style_presets()[$preset]) ? $preset : ListingModel::PRESET_CARD;
	}

	/**
	 * The layout the listing opens in, honouring the buyer-controls default.
	 *
	 * Independent of the filter bar and of Layout switching: those decide
	 * whether a visitor may *change* the layout, not which one the listing
	 * renders in. A listing set to List opens as a list even with both off.
	 *
	 * @param array $options The listing options blob.
	 * @return string 'grid' | 'list'
	 */
	private static function default_layout(array $options): string
	{
		return ListingModel::layout($options);
	}

	/**
	 * Whether the visitor-facing grid/list toggle is offered.
	 *
	 * The toggle lives in the filter bar, so it needs both switches on.
	 *
	 * @param array $options The listing options blob.
	 * @return bool
	 */
	private static function layout_switch(array $options): bool
	{
		return ListingModel::flag($options, 'show_filter_bar')
			&& ListingModel::flag($options, 'allow_layout_switch')
			&& ListingModel::layout_switch_enabled($options);
	}

	/**
	 * Per-breakpoint column counts for the grid.
	 *
	 * @param array $options The listing options blob.
	 * @return array<string,int>
	 */
	private static function column_map(array $options): array
	{
		$columns = isset($options['domain_number_of_columns']) && is_array($options['domain_number_of_columns'])
			? $options['domain_number_of_columns']
			: array();

		return array(
			'lg_desktop'       => max(1, (int) ($columns['lg_desktop'] ?? 3)),
			'desktop'          => max(1, (int) ($columns['desktop'] ?? 3)),
			'tablet'           => max(1, (int) ($columns['tablet'] ?? 2)),
			'mobile_landscape' => max(1, (int) ($columns['mobile_landscape'] ?? 2)),
			'mobile'           => max(1, (int) ($columns['mobile'] ?? 1)),
		);
	}

	/**
	 * The CSS custom properties that carry the listing's styling to the cards.
	 *
	 * A preset supplies the baseline; anything the seller set under Advanced
	 * styling overrides it, which is why the preset values are written first.
	 *
	 * @param array $options The listing options blob.
	 * @return string
	 */
	private static function style_vars(array $options): string
	{
		$columns = self::column_map($options);
		$gap     = isset($options['margin_between_domain']['all']) && '' !== $options['margin_between_domain']['all']
			? (int) $options['margin_between_domain']['all']
			: 16;

		$vars = array(
			// The one brand colour, plus its channels so the stylesheet can mix
			// its own tints instead of shipping a second hand-picked blue.
			'--dfs_accent'       => Helpers::brand_accent(),
			'--dfs_accent_rgb'   => Helpers::accent_rgb(),
			// The hover half of the pair. Named to match the single page's
			// `--dfs-accent-hover` in role, under this file's underscore
			// convention for the listing's own variables.
			'--dfs_accent_hover' => Helpers::brand_secondary(),
			'--dfs_gap_between'  => $gap . 'px',
			'--dfs_cols_xl'      => $columns['lg_desktop'],
			'--dfs_cols_lg'      => $columns['desktop'],
			'--dfs_cols_md'      => $columns['tablet'],
			'--dfs_cols_sm'      => $columns['mobile_landscape'],
			'--dfs_cols_xs'      => $columns['mobile'],
		);

		// Advanced styling overrides. Each is written only when the seller
		// actually set it, so an untouched control leaves the preset in charge.
		$border = isset($options['domain_border']) && is_array($options['domain_border']) ? $options['domain_border'] : array();
		if (! empty($border['all']) && (int) $border['all'] > 0) {
			$vars['--domain_border'] = sprintf(
				'%dpx %s %s',
				(int) $border['all'],
				$border['style'] ?? 'solid',
				$border['color'] ?? '#e2e8f0'
			);
		}

		$radius = isset($options['domain_border_radius']) && is_array($options['domain_border_radius']) ? $options['domain_border_radius'] : array();
		if (isset($radius['all']) && '' !== $radius['all']) {
			$vars['--domain_border_radius'] = (int) $radius['all'] . ($radius['unit'] ?? 'px');
		}

		$padding = isset($options['domain_inner_padding']) && is_array($options['domain_inner_padding']) ? $options['domain_inner_padding'] : array();
		unset($padding['unit']);
		// A single filled side counts as an override — the other three read as 0,
		// which is what a seller asking for "no padding on top" actually means.
		$has_padding = array_filter($padding, static function ($value) {
			return '' !== $value && null !== $value;
		});
		if ($has_padding) {
			$vars['--domain_inner_padding'] = sprintf(
				'%dpx %dpx %dpx %dpx',
				(int) ($padding['top'] ?? 0),
				(int) ($padding['right'] ?? 0),
				(int) ($padding['bottom'] ?? 0),
				(int) ($padding['left'] ?? 0)
			);
		}

		if (! empty($options['show_domain_box_shadow']) && ! empty($options['domain_box_shadow'])) {
			$shadow = (array) $options['domain_box_shadow'];
			$vars['--domain_box_shadow'] = sprintf(
				'%dpx %dpx %dpx %dpx %s',
				(int) ($shadow['horizontal'] ?? 0),
				(int) ($shadow['vertical'] ?? 0),
				(int) ($shadow['blur'] ?? 6),
				(int) ($shadow['spread'] ?? -2),
				$shadow['color'] ?? 'rgba(15,23,42,0.08)'
			);
		}

		$background = isset($options['domain_background']) && is_array($options['domain_background']) ? $options['domain_background'] : array();
		if (! empty($background['color'])) {
			$vars['--domain_background_color'] = $background['color'];
		}
		if (! empty($background['hover_color'])) {
			$vars['--domain_background_hover_color'] = $background['hover_color'];
		}

		$css = '';
		foreach ($vars as $property => $value) {
			$css .= $property . ':' . $value . ';';
		}

		return $css;
	}

	/**
	 * The amount a listing card leads with, which depends on how the domain is
	 * sold: a fixed price shows what a buyer pays, an auction shows the current
	 * bid, and a "make an offer" domain shows nothing at all.
	 *
	 * @param int    $domain_id   Domain post id.
	 * @param array  $options     The domain options blob.
	 * @param string $sale_method Resolved sale method.
	 * @return float 0 when the card should show no price.
	 */
	private static function card_price(int $domain_id, array $options, string $sale_method): float
	{
		if (DomainModel::SALE_FIXED === $sale_method) {
			return DomainModel::effective_price($options);
		}

		if (DomainModel::SALE_BIDS === $sale_method) {
			// Pro sorts and labels on the standing bid. Without its bid store
			// the card falls back to the domain's configured minimum, which is
			// the only figure an auction carries in this build.
			return DomainModel::minimum_bid($options);
		}

		return 0.0;
	}

	// ─── Card markup ────────────────────────────────────────────────────────

	/**
	 * Print every card in a listing.
	 *
	 * @param array $listing The listing context built by domain_listing_html_show().
	 * @return void
	 */
	public static function render_cards(array $listing): void
	{
		self::render_list_header();

		foreach ($listing['cards'] as $card) {
			self::render_card($card, $listing);
		}
	}

	/**
	 * The list view's column headings.
	 *
	 * Always printed, hidden by CSS in the grid layout — the visitor can flip
	 * between layouts without the script rebuilding any markup.
	 *
	 * @return void
	 */
	private static function render_list_header(): void
	{
		$columns = array(
			'domain'      => esc_html__('Domain', 'domain-for-sale'),
			'attributes'  => esc_html__('Attributes', 'domain-for-sale'),
			'description' => esc_html__('Description', 'domain-for-sale'),
			'price'       => esc_html__('Price', 'domain-for-sale'),
			'action'      => esc_html__('Action', 'domain-for-sale'),
		);

		echo '<div class="dfs_list_head" aria-hidden="true">';
		foreach ($columns as $key => $label) {
			echo '<span class="dfs_list_head_cell dfs_list_head_cell--' . esc_attr($key) . '">' . esc_html($label) . '</span>';
		}
		echo '</div>';
	}

	/**
	 * Print one card.
	 *
	 * @param array $card    Card data.
	 * @param array $listing The listing context.
	 * @return void
	 */
	public static function render_card(array $card, array $listing): void
	{
		// `dfs_domain` here is the card's CSS class, not the post type — the
		// stylesheet keys every card rule off it, and the modifiers appended
		// below share the prefix. Renaming it alongside the post type left the
		// markup and the stylesheet talking past each other.
		$classes = array('dfs_domain', 'domain_item_' . $card['id'], 'dfs_domain--' . $card['status']);
		if ($card['featured']) {
			$classes[] = 'dfs_domain--featured';
		}
		if (DomainModel::STATUS_SOLD === $card['status']) {
			$classes[] = 'dfs_domain--muted';
		}

		$closed = DomainModel::STATUS_AVAILABLE !== $card['status'];
		?>
		<article class="<?php echo esc_attr(implode(' ', $classes)); ?>"
			data-id="<?php echo esc_attr($card['id']); ?>"
			data-index="<?php echo esc_attr($card['index']); ?>"
			data-name="<?php echo esc_attr($card['name']); ?>"
			data-text="<?php echo esc_attr(strtolower($card['name'] . ' ' . wp_strip_all_tags($card['description']))); ?>"
			data-extension="<?php echo esc_attr($card['extension']); ?>"
			data-length="<?php echo esc_attr($card['length']); ?>"
			data-status="<?php echo esc_attr($card['status']); ?>"
			data-method="<?php echo esc_attr($card['method']); ?>"
			data-price="<?php echo esc_attr($card['price']); ?>"
			data-escrow="<?php echo $card['escrow'] ? '1' : '0'; ?>"
			data-featured="<?php echo $card['featured'] ? '1' : '0'; ?>"
			data-date="<?php echo esc_attr($card['timestamp']); ?>"
			data-category="<?php echo esc_attr(implode('|', $card['categories'])); ?>">

			<?php
			// Four cells in a fixed order — name, attributes, description,
			// price/action. The grid layout stacks them; the list layout lines
			// them up under the column headings. Empty cells still print so the
			// list's columns stay aligned from row to row.
			?>
			<div class="dfs_domain_head">
				<?php if ($card['logo']) : ?>
					<span class="dfs_domain_logo">
						<img src="<?php echo esc_url($card['logo']); ?>"
							alt="<?php echo esc_attr($card['name']); ?>"
							width="24" height="24" loading="lazy" decoding="async" />
					</span>
				<?php endif; ?>
				<?php if ($card['name']) : ?>
					<h3 class="dfs_domain_name">
						<a href="<?php echo esc_url($card['permalink']); ?>"><?php echo esc_html($card['name']); ?></a>
					</h3>
				<?php endif; ?>
			</div>

			<div class="dfs_domain_meta">
				<?php foreach ($card['badges'] as $badge) : ?>
					<span class="dfs_badge dfs_badge--<?php echo esc_attr($badge['key']); ?>"><?php echo esc_html($badge['label']); ?></span>
				<?php endforeach; ?>
				<?php foreach ($card['chips'] as $chip) : ?>
					<span class="dfs_chip"><?php echo esc_html($chip); ?></span>
				<?php endforeach; ?>
			</div>

			<p class="dfs_domain_description"><?php echo esc_html(wp_strip_all_tags($card['description'])); ?></p>

			<div class="dfs_content_bottom">
				<div class="dfs_price_block">
					<?php self::render_price($card); ?>
					<span class="dfs_price_note"><?php echo esc_html(self::price_note($card)); ?></span>
				</div>
				<?php
				$cta = self::cta($card);
				if ($closed) :
					?>
					<span class="dfs_card_cta dfs_card_cta--closed"><?php echo esc_html($cta); ?></span>
				<?php else : ?>
					<a class="dfs_card_cta" href="<?php echo esc_url($card['permalink']); ?>">
						<?php echo esc_html($cta); ?>
						<span aria-hidden="true">&rarr;</span>
					</a>
				<?php endif; ?>
			</div>
		</article>
		<?php
	}

	/**
	 * The card's price line: the amount a buyer engages with, with the asking
	 * price struck through when it has been reduced.
	 *
	 * @param array $card Card data.
	 * @return void
	 */
	private static function render_price(array $card): void
	{
		if ($card['price'] <= 0) {
			echo '<span class="dfs_domain_price dfs_domain_price--none">'
				. esc_html__('Make an offer', 'domain-for-sale')
				. '</span>';
			return;
		}

		echo '<span class="dfs_domain_price">';
		if ($card['reduced'] && $card['asking'] > 0) {
			echo '<del>' . esc_html($card['currency'] . number_format_i18n($card['asking'], 0)) . '</del>';
		}
		echo '<span class="dfs_price_value">' . esc_html($card['currency'] . number_format_i18n($card['price'], 0)) . '</span>';
		echo '</span>';
	}

	/**
	 * The small line under the price explaining what the amount means.
	 *
	 * @param array $card Card data.
	 * @return string
	 */
	private static function price_note(array $card): string
	{
		if (DomainModel::STATUS_SOLD === $card['status']) {
			$sold = strtotime($card['sold_date']);
			if ($sold) {
				return sprintf(
					/* translators: %s: human-readable time difference, e.g. "2 months". */
					esc_html__('Sold %s ago', 'domain-for-sale'),
					human_time_diff($sold, time())
				);
			}
			return esc_html__('Sold', 'domain-for-sale');
		}

		if (DomainModel::STATUS_RESERVED === $card['status']) {
			return esc_html__('Not available for purchase', 'domain-for-sale');
		}

		// Pro reports the standing bid and the number placed. `bid_count` is
		// always zero here — auctions ship with Pro — so the card says what the
		// figure beside it actually is: the opening amount, and nothing about
		// bidding that has not happened.
		if (DomainModel::SALE_BIDS === $card['method']) {
			return esc_html__('Opening bid', 'domain-for-sale');
		}

		if (DomainModel::SALE_OFFER === $card['method'] || $card['price'] <= 0) {
			return esc_html__('No fixed price', 'domain-for-sale');
		}

		if ($card['reduced']) {
			return esc_html__('Price reduced', 'domain-for-sale');
		}

		return $card['escrow']
			? esc_html__('Escrow.com protected', 'domain-for-sale')
			: esc_html__('Buy now', 'domain-for-sale');
	}

	/**
	 * The card's call to action, matched to how the domain is actually sold.
	 *
	 * @param array $card Card data.
	 * @return string
	 */
	private static function cta(array $card): string
	{
		if (DomainModel::STATUS_SOLD === $card['status']) {
			return esc_html__('Sold', 'domain-for-sale');
		}

		if (DomainModel::STATUS_RESERVED === $card['status']) {
			return esc_html__('Reserved — inquire', 'domain-for-sale');
		}

		// "Place a bid" in Pro. This build has no bid form to send the visitor
		// to — a domain carried over from Pro renders the offer form on its
		// page — so the call to action names what the next page actually asks
		// for.
		if (DomainModel::SALE_BIDS === $card['method']
			|| DomainModel::SALE_OFFER === $card['method']
			|| $card['price'] <= 0
		) {
			return esc_html__('Submit offer', 'domain-for-sale');
		}

		return $card['escrow']
			? esc_html__('Buy securely', 'domain-for-sale')
			: esc_html__('Buy now', 'domain-for-sale');
	}

	// ─── Legacy API ─────────────────────────────────────────────────────────

	/**
	 * Responsive column classes for a listing item.
	 *
	 * Retained for theme templates that still call it; the renderer itself now
	 * lays the grid out with CSS custom properties.
	 *
	 * @param string $layout  Layout preset.
	 * @param array  $columns Columns number.
	 * @return string
	 */
	public static function domain_listing_responsive_columns($layout, $columns)
	{
		if ('list_layout' === $layout) {
			return 'ta-col-xs-1 list_layout';
		}

		$column_lg_desktop       = !empty($columns['lg_desktop']) ? $columns['lg_desktop'] : '3';
		$column_desktop          = !empty($columns['desktop']) ? $columns['desktop'] : '3';
		$column_tablet           = !empty($columns['tablet']) ? $columns['tablet'] : '2';
		$column_mobile_landscape = !empty($columns['mobile_landscape']) ? $columns['mobile_landscape'] : '1';
		$column_mobile           = !empty($columns['mobile']) ? $columns['mobile'] : '1';

		return " ta-col-xs-$column_mobile ta-col-sm-$column_mobile_landscape ta-col-md-$column_tablet ta-col-lg-$column_desktop ta-col-xl-$column_lg_desktop";
	}
}
