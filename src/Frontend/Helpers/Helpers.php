<?php

/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://themeatelier.net
 * @since      1.0.0
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/Frontend/Helpers
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Frontend\Helpers;

if (! defined('ABSPATH')) {
    exit; // Direct access is not allowed.
}

use ThemeAtelier\DomainForSale\Includes\Currency;
use ThemeAtelier\DomainForSale\Includes\DomainModel;
use ThemeAtelier\DomainForSale\Includes\Forms\FormRenderer;
use ThemeAtelier\DomainForSale\Includes\Forms\FormSchema;

/**
 * Manages all public-facing functionality for the Domain For Sale plugin.
 *
 * @since 1.0.0
 */
class Helpers
{

	// -------------------------------------------------------------------------
	// Typography
	// -------------------------------------------------------------------------

	/**
	 * Generic tail appended to every resolved font-family value.
	 *
	 * @var string
	 */
	private const FONT_FALLBACK_STACK = '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif';

	// -------------------------------------------------------------------------
	// Instance state
	// -------------------------------------------------------------------------

	/**
	 * Asset filename suffix — empty in debug mode, '.min' in production.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	private string $min;

	/**
	 * Memoized result of {@see asset_suffix()}.
	 *
	 * @var string|null
	 */
	private static ?string $asset_suffix = null;

	/**
	 * Which copy of a paired asset to enqueue: '' for the readable source,
	 * '.min' for the minified build.
	 *
	 * `WP_DEBUG` alone used to decide this, which assumed both copies were
	 * always on disk. The released plugin ships only the minified halves — the
	 * unminified twins are ~350KB of duplicate payload that no production site
	 * loads — so on any site running with `WP_DEBUG` enabled (most staging
	 * boxes, and plenty of live ones) that assumption turned every stylesheet
	 * and script into a 404, and the front-end forms stopped working.
	 *
	 * So the debug preference is honoured only where it can be: a source
	 * checkout, where the unminified files actually exist. One probe answers
	 * for the whole set because they are packaged as a set — the build either
	 * carries the readable copies or it does not.
	 *
	 * @since 3.8.1
	 * @return string
	 */
	public static function asset_suffix(): string
	{
		if (null !== self::$asset_suffix) {
			return self::$asset_suffix;
		}

		$wants_source = defined('WP_DEBUG') && WP_DEBUG;

		$has_source = $wants_source && is_readable(
			DOMAIN_FOR_SALE_DIR_PATH . 'src/Frontend/assets/js/domain-for-sale-script.js'
		);

		return self::$asset_suffix = $has_source ? '' : '.min';
	}

	/**
	 * Initializes the class.
	 *
	 * @since 1.0.0
	 */
	public function __construct()
	{
		$this->min = self::asset_suffix();
	}

	// -------------------------------------------------------------------------
	// Script / style registration
	// -------------------------------------------------------------------------

	/**
	 * Registers all front-end scripts and styles.
	 *
	 * @since 2.0
	 */
	public function register_all_scripts(): void
	{
		$v   = DOMAIN_FOR_SALE_VERSION;
		$min = $this->min;
		// The form script is edited between releases, and the version constant
		// only moves at release — so a returning visitor keeps running the copy
		// their browser cached and a fixed form appears not to have been fixed.
		$sv  = self::asset_version('js/domain-for-sale-script' . $min . '.js');
		$css = DOMAIN_FOR_SALE_ASSETS . 'css/';
		$js  = DOMAIN_FOR_SALE_ASSETS . 'js/';

		wp_register_style('sweetalert2',              $css . 'sweetalert2' . $min . '.css',     [], $v, 'all');
		wp_register_style('ta-grid',                  $css . 'ta-grid' . $min . '.css',         [], $v, 'all');

		$main_style = is_rtl()
			? $css . 'domain-for-sale-style-rtl' . $min . '.css'
			: $css . 'domain-for-sale-style' . $min . '.css';
		wp_register_style('domain-for-sale-style', $main_style, [], $v, 'all');

		// The global single page ships its own self-contained stylesheet so it
		// stays independent of the legacy shortcode template styles.
		wp_register_style('domain-for-sale-page', $css . 'domain-for-sale-page' . $min . '.css', [], $v, 'all');

		wp_register_script('sweetalert2',              $js . 'sweetalert2' . $min . '.js',            ['jquery'], $v, true);
		wp_register_script('jquery_validate',          $js . 'jquery.validate' . $min . '.js',        ['jquery'], $v, true);
		wp_register_script('domain-for-sale-script', $js . 'domain-for-sale-script' . $min . '.js', ['jquery'], $sv, true);
		// The listing filter bar is standalone (no jQuery) so a page that only
		// embeds a listing doesn't pull in the form/validation stack.
		wp_register_script('domain-for-sale-listing', $js . 'domain-for-sale-listing' . $min . '.js', [], $v, true);
	}

	/**
	 * Cache-busting version for a front-end asset.
	 *
	 * The file's own mtime moves whenever the asset is actually edited, which
	 * is exactly the signal a cache needs; the plugin version only moves at
	 * release. Falls back to the plugin version when the file cannot be read,
	 * so a packaged install with an unreadable path still registers something
	 * valid.
	 *
	 * @param string $file Path inside the front-end assets directory, e.g. `js/foo.js`.
	 * @return string
	 */
	private static function asset_version(string $file): string
	{
		$path = DOMAIN_FOR_SALE_DIR_PATH . 'src/Frontend/assets/' . ltrim($file, '/');

		$mtime = is_readable($path) ? filemtime($path) : false;

		return $mtime
			? DOMAIN_FOR_SALE_VERSION . '.' . $mtime
			: DOMAIN_FOR_SALE_VERSION;
	}

	/**
	 * The URL of a template's background image.
	 *
	 * The Background field stores its image in two shapes: a plain URL
	 * (templates saved by older versions, and imports) or the media object
	 * the settings screen saves today — ['url' => …, 'id' => …, …] — which is
	 * also the default for every new template (Admin\Helpers defaults).
	 * Template_01 used to test the value with ! empty() and print it as is,
	 * so an object, even one with an empty url, became "url('Array')": a PHP
	 * "Array to string conversion" warning and a broken background (3.10.1).
	 *
	 * @since 3.10.1
	 * @param mixed  $image    $template_options['dfs-background']['background-image'].
	 * @param string $fallback URL used when no image is set.
	 * @return string
	 */
	public static function background_image_url($image, string $fallback = ''): string
	{
		if (is_array($image)) {
			$image = $image['url'] ?? '';
		}
		$url = is_string($image) ? trim($image) : '';
		return '' !== $url ? $url : $fallback;
	}

	/**
	 * Enqueues the styles needed for a shortcode and collects Google Font families.
	 *
	 * @param array $template_options Template options passed from the shortcode.
	 */
	public static function ShortCodeScripts(array $template_options): void
	{
		wp_enqueue_style('sweetalert2');
		wp_enqueue_style('ta-grid');
		wp_enqueue_style('domain-for-sale-style');

		global $dfs_pro_google_fonts;
		if (! isset($dfs_pro_google_fonts)) {
			$dfs_pro_google_fonts = [];
		}

		$dfs_pro_google_fonts = self::google_fonts($template_options);
	}

	/**
	 * Collects Google Font family strings from template typography options.
	 *
	 * @param  array $template_options Template options.
	 * @return array Deduplicated list of "Family+Weight" strings.
	 */
	public static function google_fonts(array $template_options): array
	{
		global $dfs_pro_google_fonts;

		$typo_keys = [
			'body_typo'                        => 'Nunito',
			'domain_name_typo'                 => 'Poppins',
			'sale_title_typo'                  => 'Poppins',
			'dfs_form_title'                   => 'Poppins',
			'recommendation_title_typo'        => 'Poppins',
			'recommendation_domain_name_typo'  => 'Poppins',
		];

		$fonts = is_array($dfs_pro_google_fonts) ? $dfs_pro_google_fonts : [];

		foreach ($typo_keys as $key => $default_family) {
			$typo   = $template_options[$key] ?? [];
			$family = ! empty($typo['font-family']) ? $typo['font-family'] : $default_family;

			// Request the actually-selected weight/style so the correct face is
			// loaded (the field stores font-weight as "normal"/"700"/… and
			// font-style as "normal"/"italic"). Falling back to 400 keeps the
			// regular weight available too.
			$weight = ! empty($typo['font-weight']) ? strtolower((string) $typo['font-weight']) : '400';
			$style  = ! empty($typo['font-style'])  ? strtolower((string) $typo['font-style'])  : 'normal';

			if ($weight === 'normal' || $weight === 'regular') {
				$weight = '400';
			} elseif ($weight === 'bold') {
				$weight = '700';
			}

			$variant = $weight . ($style === 'italic' ? 'italic' : '');

			// Load the common weights used by the templates (400/600/700, covering
			// defaults like "bold") plus the user's selected variant (incl. italic).
			// Google ignores weights a family doesn't provide, so over-listing is safe.
			$variants = array_values(array_unique(array_merge(['400', '600', '700'], [$variant])));

			$fonts[] = str_replace(' ', '+', $family) . ':' . implode(',', $variants);
		}

		return $fonts;
	}

	/**
	 * Builds the fonts.googleapis.com request for a list of "Family:variants".
	 *
	 * Shared so the front-end footer loader and the Elementor editor preview
	 * ask for the same faces in the same form.
	 *
	 * @param  array $fonts Family strings from google_fonts().
	 * @return string
	 */
	public static function google_fonts_url(array $fonts): string
	{
		return add_query_arg(
			[
				'family'  => implode('|', array_unique($fonts)),
				'display' => 'swap',
			],
			'https://fonts.googleapis.com/css'
		);
	}

	/**
	 * Turns a stored family name into a complete CSS font stack.
	 *
	 * The typography fields store a bare family ("Nunito", "Playfair Display"),
	 * which the templates used to emit as the whole value of the font-family
	 * custom property. A bare family with no generic keyword has no answer when
	 * the webfont is missing, so the browser falls back to its own default —
	 * Times — and the panel renders serif. That is exactly what happens inside
	 * the Elementor editor, where the widget is rendered over AJAX and the
	 * Google Fonts sheet the front end prints in the footer never loads.
	 *
	 * Quoting the family keeps multi-word names valid, and the trailing system
	 * stack means a family that fails to load degrades to the same sans-serif
	 * the rest of the page uses instead of Times.
	 *
	 * @param  string $family Family name from a typography setting.
	 * @return string CSS font-family value.
	 */
	public static function font_stack(string $family): string
	{
		$family = trim($family);

		if ('' === $family) {
			return self::FONT_FALLBACK_STACK;
		}

		// Already a stack (a comma, or a quoted/generic value): leave it alone.
		if (false !== strpos($family, ',')) {
			return $family;
		}

		return "'" . $family . "', " . self::FONT_FALLBACK_STACK;
	}

	// -------------------------------------------------------------------------
	// Template location
	// -------------------------------------------------------------------------

	/**
	 * Whether this request is the admin's chrome-free preview.
	 *
	 * @return bool
	 */
	public static function dfs_is_preview(): bool
	{
		// Read-only display flag (no state change), so no nonce is required.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset($_GET['dfs_preview']);
	}

	/**
	 * Whether this request is a page builder's editor or its editing preview.
	 *
	 * Builders (Elementor, Beaver Builder, Divi, WPBakery, Oxygen, Bricks,
	 * Brizy, Thrive, Breakdance, Zion) load the page being edited through a
	 * normal front-end request and then look for the content their editor has
	 * to attach to — Elementor, for example, fails with "Sorry, the content
	 * area was not found in your page" unless `the_content()` runs. Any hook
	 * that renders its own output and exits during that request breaks the
	 * editor, so the landing-page takeover has to stand down for it.
	 *
	 * WordPress' own `is_preview()` does not cover these: a builder preview is
	 * a live request for the published post, not a WP revision preview.
	 *
	 * @return bool
	 */
	public static function is_page_builder_request(): bool
	{
		// Editing-context detection only (no state change), so no nonce is
		// required and the values are compared, never stored.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended

		// Elementor: editor iframe (`elementor-preview`) and the editor screen
		// itself (`action=elementor`). Ask Elementor first when it is loaded —
		// it knows its own modes, including App/Site Editor requests.
		if (class_exists('\Elementor\Plugin')) {
			$elementor = \Elementor\Plugin::$instance;

			if (isset($elementor->preview) && method_exists($elementor->preview, 'is_preview_mode') && $elementor->preview->is_preview_mode()) {
				return true;
			}

			if (isset($elementor->editor) && method_exists($elementor->editor, 'is_edit_mode') && $elementor->editor->is_edit_mode()) {
				return true;
			}
		}

		// Query-flag fallbacks, one per builder. Presence is what matters —
		// the values differ between builders and versions.
		$flags = array(
			'elementor-preview', // Elementor editor iframe.
			'preview_id',        // Elementor / theme preview requests.
			'fl_builder',        // Beaver Builder.
			'fl_builder_preview',
			'et_fb',             // Divi Builder.
			'et_pb_preview',
			'vc_editable',       // WPBakery.
			'vc_action',
			'ct_builder',        // Oxygen.
			'oxygen_iframe',
			'bricks',            // Bricks.
			'brizy-edit',        // Brizy.
			'brizy-edit-iframe',
			'tve',               // Thrive Architect.
			'breakdance',        // Breakdance.
			'zion_builder',      // Zion Builder.
			'zionbuilder-preview',
			'siteorigin_panels_live_editor', // SiteOrigin Page Builder.
		);

		foreach ($flags as $flag) {
			if (isset($_GET[$flag])) {
				return true;
			}
		}

		if (isset($_GET['action']) && in_array(sanitize_key(wp_unslash($_GET['action'])), array('elementor', 'bricks_render_element'), true)) {
			return true;
		}

		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return false;
	}

	/**
	 * A permalink that stays inside the preview it was rendered in.
	 *
	 * `dfs_preview=1` is what suppresses the theme's header and footer and
	 * strips other plugins' front-end output. A bare permalink drops it, so
	 * following a link inside the preview iframe would load the fully-chromed
	 * front end instead of the preview layout. Carrying the flag forward keeps
	 * every page reached from a preview rendering the same way.
	 *
	 * Outside a preview this returns the plain permalink, so public pages never
	 * leak the flag.
	 *
	 * @param  int|\WP_Post $post Post to link to.
	 * @return string
	 */
	public static function dfs_permalink($post): string
	{
		$url = (string) get_permalink($post);

		return self::dfs_is_preview() ? add_query_arg('dfs_preview', 1, $url) : $url;
	}

	/**
	 * Locates a template file, preferring theme overrides.
	 *
	 * @param  string $template_name Relative template filename.
	 * @param  string $default_path  Optional base directory (defaults to plugin Templates dir).
	 * @return string Absolute path to the template file.
	 */
	public static function dfs_locate_template(string $template_name, string $default_path = ''): string
	{
		if (! $default_path) {
			$default_path = DOMAIN_FOR_SALE_DIR_PATH . 'src/Frontend/Templates/';
		}

		$template = locate_template($template_name);

		return $template ?: $default_path . $template_name;
	}

	// -------------------------------------------------------------------------
	// Forms
	// -------------------------------------------------------------------------

	/**
	 * The address WordPress itself sends from when nothing else is set:
	 * wordpress@ + the site's domain without "www.", as wp_mail() builds it.
	 *
	 * @return string
	 */
	public static function default_sender_email(): string
	{
		$host = strtolower((string) wp_parse_url(network_home_url(), PHP_URL_HOST));
		if (0 === strpos($host, 'www.')) {
			$host = substr($host, 4);
		}
		return 'wordpress@' . $host;
	}

	/**
	 * Headers for the emails the seller receives about a buyer (new offer,
	 * new bid, auction ended).
	 *
	 * From is the site: Settings → Sales Forms → Notifications → From Name /
	 * From Email, falling back to the site title and the address WordPress
	 * sends from. Until 3.10.0 these emails were sent "from" the buyer's own
	 * address, which fails SPF/DMARC on most hosts (the server is not allowed
	 * to send for gmail.com and the like), so they were rejected or filed as
	 * spam. The buyer goes in Reply-To instead, so replying still answers them.
	 *
	 * @param  string     $buyer_name  The buyer's name (may be empty).
	 * @param  string     $buyer_email The buyer's email (no Reply-To when invalid).
	 * @param  array|null $options     The `dfs-opt` blob, read when not supplied.
	 * @return string[]
	 */
	public static function seller_notification_headers(string $buyer_name, string $buyer_email, ?array $options = null): array
	{
		if (null === $options) {
			$options = get_option('dfs-opt', []);
			$options = is_array($options) ? $options : [];
		}
		// Header-safe: no line breaks, no quotes or angle brackets in a display name.
		$clean = static function (string $value): string {
			return trim(str_replace(["\r", "\n", '"', '<', '>'], ' ', $value));
		};

		$from_email = trim((string) self::dfs_dynamic_variables((string) ($options['email_from_email'] ?? '')));
		if (! is_email($from_email)) {
			$from_email = self::default_sender_email();
		}
		// {siteTitle} arrives HTML-encoded (get_bloginfo()): "Seller &amp; Co" in a header shows as such.
		$from_name = $clean(wp_specialchars_decode((string) self::dfs_dynamic_variables((string) ($options['email_from_name'] ?? '{siteTitle}')), ENT_QUOTES));
		if ('' === $from_name) {
			$from_name = $clean(wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES));
		}

		$headers = ['' !== $from_name ? sprintf('From: %s <%s>', $from_name, $from_email) : 'From: ' . $from_email];

		$buyer_email = sanitize_email($buyer_email);
		if (is_email($buyer_email)) {
			$buyer_name = $clean($buyer_name);
			$headers[]  = '' !== $buyer_name
				? sprintf('Reply-To: %s <%s>', $buyer_name, $buyer_email)
				: 'Reply-To: ' . $buyer_email;
		}

		return $headers;
	}

	/**
	 * The Reply-To header the bidder-facing emails carry, if one is configured.
	 *
	 * Settings → Sales Forms → Form Builder → Bidder Confirmation &
	 * Verification → Reply to name / Reply to email. Both are optional: an
	 * empty or unparseable address returns no header at all rather than an
	 * empty one, so a mail client falls back to replying to the From address —
	 * exactly what every site did before the fields existed.
	 *
	 * Returned as an array so a caller can `array_merge()` it into its headers
	 * without first testing whether there is anything to add.
	 *
	 * @param  array      $formData Submission data, for the {tag} placeholders.
	 * @param  array|null $options  The `dfs-opt` blob, read when not supplied.
	 * @return array Zero or one header line.
	 */
	public static function reply_to_header(array $formData = [], ?array $options = null): array
	{
		if (null === $options) {
			$options = get_option('dfs-opt', []);
			$options = is_array($options) ? $options : [];
		}

		$email = trim((string) self::dfs_dynamic_variables(
			(string) ($options['bidder_confirmation_reply_email'] ?? ''),
			$formData
		));

		// Nothing configured, or a value that would make the header invalid.
		// Either way the header is omitted rather than sent broken — a
		// malformed Reply-To is rejected by some servers along with the mail
		// it was attached to.
		if (! is_email($email)) {
			return [];
		}

		$name = trim((string) self::dfs_dynamic_variables(
			(string) ($options['bidder_confirmation_reply_name'] ?? ''),
			$formData
		));

		return [
			'' !== $name
				? sprintf('Reply-To: %s <%s>', $name, $email)
				: 'Reply-To: ' . $email,
		];
	}

	/**
	 * The fine print one form prints beneath itself.
	 *
	 * Every form type carries its own line, under its own key. The offer form,
	 * the payment form and the bid form make three different promises to a
	 * buyer — "no obligation", "the domain is released after payment clears",
	 * "bids are binding" — so one shared sentence could never be right for all
	 * three, and editing one must never disturb the others.
	 *
	 * Read through array_key_exists rather than ??, so a footnote a seller has
	 * cleared in order to hide it stays cleared instead of the shipped default
	 * being quietly restored.
	 *
	 * @param  string     $key     The settings key holding this form's footnote.
	 * @param  array|null $options The `dfs-opt` blob, read when not supplied.
	 * @return string Trimmed footnote, or an empty string when there is none.
	 */
	public static function form_footnote(string $key, ?array $options = null): string
	{
		if (null === $options) {
			$options = get_option('dfs-opt', []);
			$options = is_array($options) ? $options : [];
		}

		$defaults = [
			'single_page_offer_note'    => __('Confidential. No obligation. Response within 24 hours.', 'domain-for-sale'),
			'single_page_checkout_note' => __('Confidential. No obligation. Response within 24 hours.', 'domain-for-sale'),
			'single_page_bid_note'      => __('Bids are binding for 7 days. You will be emailed if you are outbid.', 'domain-for-sale'),
			// `escrow_form_note` is not defaulted here. It worded the footnote under
			// the Escrow.com checkout button, and that form ships with Pro — there is
			// no button in this build for the line to sit beneath.
		];

		$value = array_key_exists($key, $options)
			? (string) $options[$key]
			: ($defaults[$key] ?? '');

		return trim($value);
	}

	/**
	 * Whether bidders are named by position rather than by name.
	 *
	 * Set once for the whole site under Settings → Sales Forms → Form Builder →
	 * Accepting bids, and on
	 * by default: a bidder gives their name to place a bid, not to be listed
	 * publicly under it, so the safe reading of an unanswered setting is that
	 * they stay anonymous.
	 *
	 * This governs only how a bidder is labelled. Whether the activity list is
	 * printed at all is the domain's own `show_bidders` toggle, read through
	 * DomainModel::buyers_see() — the two are independent, so a seller can show
	 * the list with real names, show it anonymised, or not show it.
	 *
	 * A switcher saves '0' when it is turned off, which is truthy as a string;
	 * the explicit comparison below is what keeps "off" meaning off.
	 *
	 * @param  array|null $options The `dfs-opt` blob, read when not supplied.
	 * @return bool
	 */
	public static function bidders_anonymized(?array $options = null): bool
	{
		if (null === $options) {
			$options = get_option('dfs-opt', []);
			$options = is_array($options) ? $options : [];
		}

		if (! array_key_exists('anonymize_bidders', $options)) {
			return true;
		}

		$value = $options['anonymize_bidders'];

		return ! (false === $value || '0' === $value || 0 === $value || '' === $value);
	}

	/**
	 * Print a form's footnote, when it has one.
	 *
	 * Emitted by the form helpers themselves, directly after the closing tag, so
	 * the line lands under the submit button of whichever form it belongs to in
	 * every layout that renders it — the single page card, the shortcode
	 * templates and the recommendation panels alike — rather than only where a
	 * template remembered to print it.
	 *
	 * `dfs-card__fineprint` is kept alongside the layout-agnostic class so the
	 * single page's existing styling applies unchanged.
	 *
	 * @param  string     $key     The settings key holding this form's footnote.
	 * @param  array|null $options The `dfs-opt` blob, read when not supplied.
	 * @return void
	 */
	public static function render_form_footnote(string $key, ?array $options = null): void
	{
		$footnote = self::form_footnote($key, $options);

		if ('' === $footnote) {
			return;
		}

		echo '<p class="dfs-form__fineprint dfs-card__fineprint">' . esc_html($footnote) . '</p>';
	}

	/**
	 * Outputs the offer / proposal form HTML.
	 *
	 * @param array  $template_options Template options.
	 * @param mixed  $highest_offer    Highest offer amount (used for dynamic button label).
	 * @param string $uid              Instance suffix for element ids, when the page
	 *                                 carries more than one copy of this form (the
	 *                                 recommendation offers on layout 02). Empty for
	 *                                 the page's own form, which keeps the ids it has
	 *                                 always had so existing CSS and integrations
	 *                                 targeting #offer or #dfs_submit still match.
	 */
	public static function dfs_offers_form(array $template_options, $highest_offer, string $uid = ''): void
	{
		$options = get_option('dfs-opt', []);

		// The amount input only appears when the domain actually accepts offers.
		$wants_amount   = DomainModel::accepts_offers($template_options);
		$sell_price     = DomainModel::effective_price($template_options);

		// The floor this domain's Offer field enforces — its minimum bid on an
		// auction, its minimum offer on a Make an offer domain, and none on a
		// fixed price, where the form only exists because the seller agreed to
		// take less than the asking price. Each method reads its own key, so a
		// domain switched between them never inherits the other's number.
		$starting_price = DomainModel::offer_floor($template_options);

		// This one function prints two forms. On a "Make an offer" domain it is
		// the whole sale — name your price. On a fixed-price domain it is the
		// proposal form beside a price the buyer has already been shown, with
		// an Offer field only where the domain also accepts offers below it.
		//
		// Each has its own layout under Settings → Sales Forms → Form Builder,
		// on the Make an offer and Fixed price tabs, fields and button alike.
		// The footnote below reads the same flag, so a seller editing one tab
		// sees it on the form that tab names, and never on the other.
		$is_fixed = DomainModel::sale_method($template_options['sale_method'] ?? '') === DomainModel::SALE_FIXED;
		$form     = $is_fixed ? 'fixed' : 'offer';
		$schema   = FormSchema::get($form);

		$button_raw = $schema['submit']['label'];

		$button_label = self::dfs_dynamic_variables($button_raw, [], '', [], $starting_price, $sell_price, $highest_offer);

		$request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';

		echo '<form class="dfs_form dfs_form_type_1" action="' . esc_attr($request_uri) . '" method="post">';

		$context = [
			'uid'  => $uid,
			// Only print the amount when there is an amount to ask for. The
			// row it shares closes up around it rather than keeping its cell.
			'omit' => $wants_amount ? [] : ['offer'],
		];

		if ($wants_amount) {
			$offer = FormSchema::field($form, 'offer');

			// The floor as a buyer reads it — "$1,500", not "1500". Used in the
			// validation message and available to the seller's own wording as
			// {{minimum}}, the same token the bid form's labels accept, so the
			// two forms are configured the same way.
			$currency_symbol   = self::price_currency($options['price_currency'] ?? 'usd');
			$formatted_minimum = $starting_price > 0
				? $currency_symbol . number_format_i18n($starting_price, 0)
				: '';

			$context['fields']['offer'] = [
				'label'       => str_replace('{{minimum}}', $formatted_minimum, (string) ($offer['label'] ?? '')),
				'placeholder' => str_replace('{{minimum}}', $formatted_minimum, (string) ($offer['placeholder'] ?? '')),
				'attrs'       => [],
			];

			// `min` and `title` only exist when a floor does. jQuery Validate
			// reads `title` as the message for a failed rule, so an attribute
			// left in place with nothing behind it is not inert — it becomes
			// the error text a buyer reads.
			//
			// The browser is the courtesy, not the control: `min` is trivially
			// removed, so dfs_form_submit() checks the same floor again against
			// the domain's own settings before the offer is recorded.
			if ($starting_price > 0) {
				$context['fields']['offer']['attrs'] = [
					'min'   => $starting_price,
					'title' => sprintf(
						/* translators: %s: the smallest acceptable amount, formatted with its currency symbol. */
						__('Minimum offer %s', 'domain-for-sale'),
						$formatted_minimum
					),
				];
			}
		}

		// The fields themselves come from the layout under Settings → Sales
		// Forms → Form Builder, which decides which are shown, which are
		// required, and how they pair up.
		FormRenderer::render($form, $context);

		echo '<input id="' . esc_attr(self::field_id('dfs_submit', $uid)) . '" class="btn btn-block" type="submit" name="dfs-submitted" value="' . esc_html($button_label) . '">';
		echo '</form>';

		// The fine print, from the same group of settings that worded the button
		// above it. On a fixed-price domain that is "Fixed price footnote"; on a
		// Make an offer or bidding one it is "Offer footnote".
		//
		// Pro suppresses this line on a fixed-price domain running Escrow
		// checkout, because there the payment form sits on the same card and
		// prints its own footnote — one sentence twice on one card reads as a
		// mistake. That case cannot arise here: Escrow checkout ships with Pro,
		// so this form is never the second one on the card and the footnote is
		// unconditional.
		$note_key = $is_fixed ? 'single_page_checkout_note' : 'single_page_offer_note';

		self::render_form_footnote($note_key, is_array($options) ? $options : []);
	}

	// -------------------------------------------------------------------------
	// Dynamic variable substitution
	// -------------------------------------------------------------------------

	/**
	 * Replaces template placeholders with real values.
	 *
	 * @param  string $template          Template string containing placeholders.
	 * @param  array  $formData          Submitted form data.
	 * @param  string $verification_token Email verification token.
	 * @param  array  $meta              Meta data (e.g. ['url' => '...']).
	 * @param  mixed  $starting_price    Starting / minimum price.
	 * @param  mixed  $sell_price        Sell / listing price.
	 * @param  mixed  $highest_offer     Highest recorded offer.
	 * @param  string $price_currency    Currency code (e.g. 'usd').
	 * @return string Processed string with placeholders replaced.
	 */
	public static function dfs_dynamic_variables(
		string $template,
		array $formData = [],
		string $verification_token = '',
		array $meta = [],
		$starting_price = '',
		$sell_price = '',
		$highest_offer = '',
		string $price_currency = ''
	): string {
		$options = get_option('dfs-opt', []);

		if (! $price_currency) {
			$price_currency = $options['price_currency'] ?? 'usd';
		}
		$currency_symbol = self::price_currency($price_currency);

		// Verification link.
		$current_page = ! empty($meta['url']) ? $meta['url'] : home_url('/');
		$verify_link  = $verification_token
			? add_query_arg(
				['dfs_verify_email' => $verification_token, 'redirect_to' => $current_page],
				home_url('/')
			)
			: '';

		// The page the visitor submitted from.
		//
		// The form posts to admin-ajax.php, so the request being served when
		// this runs is /wp-admin/admin-ajax.php and `$wp->request` is empty —
		// home_url() alone therefore named the site root in every notification,
		// whichever domain page the offer actually came from. The browser sends
		// the page it was on with the submission, so that is what {currentURL}
		// reports; the old derivation stays as the fallback for callers that
		// send no meta (a resent verification, a mail sent from the admin).
		global $wp;
		$current_url = ! empty($meta['url'])
			? esc_url_raw($meta['url'])
			: home_url($wp->request);

		// Page title, for the same reason: wp_get_document_title() run during an
		// admin-ajax request describes admin-ajax, not the page the offer was
		// made from, so {currentTitle} sat beside {currentURL} in the same line
		// of the notification and was wrong in the same way. Resolved from the
		// submitted URL where that names a post; the document title stays as the
		// fallback for everything else (an archive, the front page, a mail sent
		// from a normal page load).
		$page_title   = '';
		$submitted_id = $current_url ? url_to_postid($current_url) : 0;

		if ($submitted_id) {
			$page_title = get_the_title($submitted_id);
		}

		if ('' === $page_title) {
			// Temporarily neutralize the separator.
			$neutralize = fn() => '-';
			add_filter('document_title_separator', $neutralize);
			$page_title = wp_get_document_title();
			remove_filter('document_title_separator', $neutralize);
		}

		if ('' === $highest_offer) {
			$highest_offer = $sell_price;
		}

		// Build substitution tables.
		// Note: {{price}} must come before {price} to avoid partial replacement.
		$variables = [
			'{{price}}',
			'{price}',
			'{adminEmail}',
			'{verifyLink}',
			'{date}',
			'{ip}',
			'{currentURL}',
			'{siteTitle}',
			'{currentTitle}',
			'{{startingPrice}}',
			'{startingPrice}',
			'{{highestPrice}}',
			'{highestPrice}',
		];

		$values = [
			$currency_symbol . $sell_price,
			$sell_price,
			get_option('admin_email'),
			$verify_link,
			gmdate('F j, Y, H:i (h:i A) (\G\M\T O)'),
			// {ip}: shortened (/24, /48) like the address stored with the offer;
			// full addresses are not exposed (3.10.0).
			\ThemeAtelier\DomainForSale\Includes\Analytics\Privacy::short_ip(\ThemeAtelier\DomainForSale\Includes\Analytics\Privacy::client_ip()),
			$current_url,
			get_bloginfo('name'),
			$page_title,
			$currency_symbol . $starting_price,
			$starting_price,
			$currency_symbol . $highest_offer,
			$highest_offer,
		];

		// Prepend {{offer}} (with currency) before the generic {offer} key.
		if (isset($formData['offer'])) {
			array_unshift($variables, '{{offer}}');
			array_unshift($values,    $currency_symbol . $formData['offer']);
		}

		// Append per-field placeholders from form data.
		foreach ($formData as $key => $value) {
			$variables[] = '{' . $key . '}';
			// A checkbox list arrives as an array; str_replace() would print
			// "Array" and raise a notice for it.
			$values[]    = is_array($value)
				? implode(', ', array_filter($value, 'is_scalar'))
				: (string) $value;
		}

		return trim(str_replace($variables, $values, $template));
	}

	// -------------------------------------------------------------------------
	// Notices
	// -------------------------------------------------------------------------

	// -------------------------------------------------------------------------
	// Utilities
	// -------------------------------------------------------------------------

	/**
	 * The site's brand colour.
	 *
	 * One setting drives every accent the plugin paints — the single page's
	 * buttons, the listing's calls to action, active filter chips, pagination.
	 * Read it through here rather than reaching into the option directly, so
	 * there is one answer to "what colour is this plugin?".
	 *
	 * @return string A CSS colour.
	 */
	public static function brand_accent(): string
	{
		$settings = get_option('dfs-opt', array());
		$settings = is_array($settings) ? $settings : array();

		$accent = self::brand_color($settings, 'primary', 'single_page_accent');

		return '' !== $accent ? $accent : '#293951';
	}

	/**
	 * One half of the brand colour pair, wherever it happens to be stored.
	 *
	 * The pair moved into a single `brand_colors` group; before that each half
	 * was its own top-level option. Both are read here — group first, legacy
	 * key second — so a site that has not been through
	 * Admin::dfs_migrate_brand_colors() yet still renders in its own colours
	 * rather than snapping back to the defaults.
	 *
	 * @param  array  $settings   The `dfs-opt` blob.
	 * @param  string $key        Key within the group: primary or secondary.
	 * @param  string $legacy_key The option this half used to live under.
	 * @return string A CSS colour, or '' when neither is set.
	 */
	private static function brand_color(array $settings, string $key, string $legacy_key): string
	{
		$group = isset($settings['brand_colors']) && is_array($settings['brand_colors'])
			? $settings['brand_colors']
			: array();

		$value = isset($group[$key]) ? trim((string) $group[$key]) : '';

		if ('' !== $value) {
			return $value;
		}

		// A legacy value is only ever a string; an array here would be the group
		// itself written to the old key, which is the one shape to ignore.
		return isset($settings[$legacy_key]) && ! is_array($settings[$legacy_key])
			? trim((string) $settings[$legacy_key])
			: '';
	}

	/**
	 * The colour a brand button changes to on hover.
	 *
	 * Kept beside brand_accent() and read the same way, so a stylesheet asks
	 * one place for "what colour is this plugin?" and one place for "what does
	 * it do when you point at it?".
	 *
	 * With the field cleared this darkens the primary instead of returning it
	 * unchanged. Before the setting existed the hover was a CSS
	 * `filter: brightness(.94)` over the accent, and reproducing that here
	 * rather than in the stylesheet is what lets the rule be a plain background
	 * swap: a filter left in place would go on darkening a secondary colour
	 * that was deliberately chosen, so a seller picking their exact hover shade
	 * would not get it.
	 *
	 * @return string A CSS colour.
	 */
	public static function brand_secondary(): string
	{
		$settings = get_option('dfs-opt', array());
		$settings = is_array($settings) ? $settings : array();

		$secondary = self::brand_color($settings, 'secondary', 'brand_secondary_color');

		if ('' !== $secondary) {
			return $secondary;
		}

		return self::shade(self::brand_accent(), 0.94);
	}

	/**
	 * Multiply a colour's channels by a factor, as `filter: brightness()` does.
	 *
	 * Returns hex rather than `rgb()`: this value is also handed to the colour
	 * fields as a default, and a picker showing `rgb(28, 39, 55)` next to four
	 * hex swatches reads as a different kind of value than it is.
	 *
	 * @param  string $color  Any colour the picker can store.
	 * @param  float  $factor Below 1 darkens, above 1 lightens.
	 * @return string A `#rrggbb` colour, or the input untouched if unreadable.
	 */
	private static function shade(string $color, float $factor): string
	{
		$rgb = self::accent_rgb($color);

		$parts = array_map('intval', array_map('trim', explode(',', $rgb)));

		if (3 !== count($parts)) {
			return $color;
		}

		$hex = '#';

		foreach ($parts as $channel) {
			$hex .= str_pad(
				dechex(max(0, min(255, (int) round($channel * $factor)))),
				2,
				'0',
				STR_PAD_LEFT
			);
		}

		return $hex;
	}

	/**
	 * The scheme key that means "follow Settings → General".
	 *
	 * A key rather than a copy of the colours: a template stores which scheme it
	 * chose, so storing this one keeps the reference live — change the global
	 * pair and every template on it repaints, with nothing to migrate.
	 */
	const GLOBAL_SCHEME_KEY = 'global';

	/**
	 * The predefined schemes a template can choose, keyed as they are saved.
	 *
	 * Canonical here rather than once per layout: the three layouts carried
	 * byte-identical copies, and anything else that has to paint in a
	 * template's colours — the auction panel, embedded into a layout it knows
	 * nothing about — had no table to read at all. A layout that ever needs its
	 * own presets can still pass them to resolve_scheme() directly.
	 */
	const SCHEME_PRESETS = array(
		'1' => array('primary' => '#44dc46', 'secondary' => '#3bbf3d'),
		'2' => array('primary' => '#C57229', 'secondary' => '#9B1210'),
		'3' => array('primary' => '#e74c3c', 'secondary' => '#d21414'),
		'4' => array('primary' => '#1abc9c', 'secondary' => '#199e83'),
	);

	/** What a template falls back to when it names no scheme at all. */
	const SCHEME_FALLBACK = array('primary' => '#1abc9c', 'secondary' => '#199e83');

	/**
	 * The colours a template renders in, from its own scheme settings.
	 *
	 * The one call anything embedded in a template should make. A template's
	 * scheme is the answer for everything drawn inside it — the global brand
	 * pair only speaks for surfaces that belong to no template, which is the
	 * single page and the listing.
	 *
	 * @param  array $opts The merged template/domain blob.
	 * @return array{primary:string,secondary:string}
	 */
	public static function template_scheme(array $opts): array
	{
		return self::resolve_scheme($opts, self::SCHEME_PRESETS, self::SCHEME_FALLBACK);
	}

	/**
	 * The global brand pair, in the shape a template scheme is expressed in.
	 *
	 * @return array{primary:string,secondary:string}
	 */
	public static function brand_scheme(): array
	{
		return array(
			'primary'   => self::brand_accent(),
			'secondary' => self::brand_secondary(),
		);
	}

	/**
	 * The primary/secondary pair a template renders with.
	 *
	 * Shared by all three layouts, which asked the same question three times
	 * with three copies of the answer. The scheme table stays with each layout
	 * (they are that layout's presets); only the resolution lives here.
	 *
	 * Custom colours win over everything — that is the whole point of choosing
	 * Custom — so changing the global pair can never overwrite them. A Custom
	 * template missing one of the two falls back to the global colour rather
	 * than to the layout's own default, because the global colour is what the
	 * editor shows in that empty field.
	 *
	 * @param  array $opts     Template options.
	 * @param  array $schemes  The layout's predefined schemes, keyed as saved.
	 * @param  array $fallback The layout's own default pair.
	 * @return array{primary:string,secondary:string}
	 */
	public static function resolve_scheme(array $opts, array $schemes, array $fallback): array
	{
		$type = $opts['color_scheme_type'] ?? 'pre_defined';

		if ('pre_defined' === $type) {
			$key = (string) ($opts['color_scheme'] ?? '');

			if (self::GLOBAL_SCHEME_KEY === $key) {
				return self::brand_scheme();
			}

			return $schemes[$key] ?? $fallback;
		}

		$custom = isset($opts['custom_scheme']) && is_array($opts['custom_scheme'])
			? $opts['custom_scheme']
			: array();

		$brand = self::brand_scheme();

		return array(
			'primary'   => ! empty($custom['primary'])   ? $custom['primary']   : $brand['primary'],
			'secondary' => ! empty($custom['secondary']) ? $custom['secondary'] : $brand['secondary'],
		);
	}

	/**
	 * The brand colour as bare "r, g, b" channels.
	 *
	 * Lets a stylesheet build tints from the same colour — rgba(var(--x), .08)
	 * — without the plugin shipping a second, hand-picked "light brand" that
	 * could drift out of step with the setting.
	 *
	 * @param  string $color Optional colour; defaults to the brand accent.
	 * @return string e.g. "37, 99, 235". Falls back to the default blue.
	 */
	public static function accent_rgb(string $color = ''): string
	{
		$color = '' !== $color ? trim($color) : self::brand_accent();

		// The colour picker may hand back rgb()/rgba() rather than a hex.
		if (preg_match('/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/i', $color, $match)) {
			return (int) $match[1] . ', ' . (int) $match[2] . ', ' . (int) $match[3];
		}

		$hex = ltrim($color, '#');

		// Expand the #abc shorthand to #aabbcc before unpacking.
		if (3 === strlen($hex)) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if (! preg_match('/^[0-9a-f]{6}$/i', $hex)) {
			return '37, 99, 235';
		}

		return hexdec(substr($hex, 0, 2)) . ', ' . hexdec(substr($hex, 2, 2)) . ', ' . hexdec(substr($hex, 4, 2));
	}

	/**
	 * Converts a currency code to its display symbol.
	 *
	 * The list lives in Includes\Currency (symbols, names, Escrow.com support);
	 * an unknown code prints as itself, upper case, never as dollars.
	 *
	 * @param  string $code Currency code (e.g. 'usd').
	 * @return string Currency symbol (e.g. '$').
	 */
	public static function price_currency(string $code): string
	{
		return Currency::symbol($code);
	}

	/**
	 * Returns the capability required to access the plugin dashboard.
	 *
	 * @return string
	 */
	/**
	 * The seller notification body used when no custom template is saved.
	 *
	 * Settings → Sales Forms shows this as the Email Template's default, but a
	 * default in the form is not stored until the seller saves the settings.
	 * Until then the option was empty, the notification went out with an empty
	 * body, and wp_mail() refused it ("Message body empty"). The mail code and
	 * the settings field now read the same text from here.
	 *
	 * @return string
	 */
	public static function default_seller_email_template(): string
	{
		return __("Hello Admin,\n\nA new offer has been submitted through your Domain for Sale form.\n\n Domain: {domain}\n Offer: {{offer}}\n Name: {name}\n Email: {email}\n Phone: {phone}\n Proposal: {proposal}\n Date: {date}\n Page: {currentTitle} ({currentURL})\n IP Address: {ip}\n\nPlease log in to your dashboard to review and respond.", 'domain-for-sale');
	}

	/**
	 * Whether the seller gets an email about a new offer or bid (Settings →
	 * Sales Forms → Notifications → Get Email Notification).
	 *
	 * On until the seller switches it off, as the screen shows it: a site that
	 * has never saved its settings has no `email_notification` key at all, and
	 * reading that as "off" left new sites without a single offer email.
	 *
	 * @param mixed $options The `dfs-opt` blob.
	 * @return bool
	 */
	public static function seller_email_enabled($options): bool
	{
		if (! is_array($options) || ! array_key_exists('email_notification', $options)) {
			return true;
		}

		return ! empty($options['email_notification']);
	}

	/**
	 * The seller notification body to send: the saved template, or the default
	 * when none is saved or the saved one is blank.
	 *
	 * @param mixed $saved The `email_template` setting.
	 * @return string
	 */
	public static function seller_email_template($saved): string
	{
		$saved = is_string($saved) ? $saved : '';

		return '' !== trim($saved) ? $saved : self::default_seller_email_template();
	}

	public static function domain_for_sale_dashboard_capability(): string
	{
		return apply_filters('domain_for_sale_dashboard_capability', 'manage_options');
	}

	// -------------------------------------------------------------------------
	// Private helpers
	// -------------------------------------------------------------------------

	/**
	 * A field's id, suffixed when the form is one of several on the page.
	 *
	 * @param string $id  Base field id.
	 * @param string $uid Form instance suffix, or '' for the only copy.
	 * @return string
	 */
	private static function field_id(string $id, string $uid): string
	{
		$uid = sanitize_html_class((string) $uid);

		return '' === $uid ? $id : $id . '-' . $uid;
	}

	/**
	 * Flatten rich editor content into readable plain text.
	 *
	 * strip_tags() alone joins block elements with no separator, so
	 * "<p>First.</p><p>Second.</p>" comes out as "First.Second." — visible
	 * wherever editor content is reduced to a single line: listing cards, the
	 * recommended-domain list, search text.
	 *
	 * @param string $html Editor content.
	 * @return string
	 */
	public static function plain_text(string $html): string
	{
		if ('' === trim($html)) {
			return '';
		}

		// Give every block boundary a space before the tags are removed.
		$spaced = str_replace(
			array('</p>', '</div>', '</li>', '</h1>', '</h2>', '</h3>', '</h4>', '<br>', '<br/>', '<br />'),
			' ',
			$html
		);

		return trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($spaced)));
	}

	/**
	 * Normalizes a domain value for display and lookup.
	 *
	 * @param string $domain Raw domain value.
	 * @return string
	 */
	public static function normalize_domain_name(string $domain): string
	{
		$domain = trim($domain);
		if ('' === $domain) {
			return '';
		}

		$host = wp_parse_url($domain, PHP_URL_HOST);
		if (! $host) {
			$host = preg_replace(['#^https?://#i', '#/.*$#'], '', $domain);
		}

		$host = trim((string) $host);
		$host = preg_replace('/^www\./', '', $host);
		$host = trim($host, ". \t\n\r\0\x0B");

		return sanitize_text_field($host);
	}

	/**
	 * Returns an inline SVG icon by name.
	 *
	 * self-contained, needs no font file, inherits the surrounding text colour
	 * (`currentColor`) and scales with font-size (`1em`). Add new icons to the
	 * `$icons` map below as needed.
	 *
	 * @param string $name Icon name (e.g. "chevron-left", "plus", "external-link").
	 * @return string Inline SVG markup, or an empty string for unknown names.
	 */
	public static function dfs_icon(string $name): string
	{
		$icons = array(
			'plus'          => '<path d="M5 12h14"/><path d="M12 5v14"/>',
			'external-link' => '<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h6"/>',
			'tag'           => '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><path d="M7.5 7.5h.01"/>',
		);

		if (! isset($icons[$name])) {
			return '';
		}

		return '<svg class="dfs-icon dfs-icon-' . esc_attr($name) . '" xmlns="http://www.w3.org/2000/svg" width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $icons[$name] . '</svg>';
	}
}
