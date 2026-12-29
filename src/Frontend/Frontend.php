<?php

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @link       https://themeatelier.net
 * @since      1.0.0
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/Frontend
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Frontend;

if (! defined('ABSPATH')) {
    exit; // Direct access is not allowed.
}

use ThemeAtelier\DomainForSale\Admin\Rest\Offers;
use ThemeAtelier\DomainForSale\Frontend\Helpers\DomainListingLoopHtml;
use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;
use ThemeAtelier\DomainForSale\Frontend\Templates\DomainView;
use ThemeAtelier\DomainForSale\Includes\DomainModel;
use ThemeAtelier\DomainForSale\Includes\DomainRegistry;
use ThemeAtelier\DomainForSale\Includes\DomainResolver;
use ThemeAtelier\DomainForSale\Includes\NotificationHealth;
use ThemeAtelier\DomainForSale\Includes\OfferWebhook;
use ThemeAtelier\DomainForSale\Includes\Forms\FormTokens;
use ThemeAtelier\DomainForSale\Includes\Forms\FormValidator;
use ThemeAtelier\DomainForSale\Includes\Analytics\OfferGuard;
use ThemeAtelier\DomainForSale\Includes\Analytics\OfferIndex;
use ThemeAtelier\DomainForSale\Includes\Analytics\Tracker;

/**
 * The Frontend class to manage all public facing stuffs.
 *
 * @since 1.0.0
 */
class Frontend
{


	/**
	 * The slug of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $plugin_slug   The slug of this plugin.
	 */
	private $plugin_slug;

	/**
	 * The min of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $min   The slug of this plugin.
	 */
	private $min;
	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param    string $plugin_name       The name of the plugin.
	 * @param    string $version    The version of this plugin.
	 */
	public function __construct()
	{
		$this->min = Helpers::asset_suffix();
		$this->domain_for_sale_public_action();
		add_action('template_redirect', array($this, 'domina_domain_for_sale'));
		add_action('wp', array($this, 'track_domain_impression'));
		add_action('wp_ajax_dfs_form_submit', array($this, 'dfs_form_submit'));
		add_action('wp_ajax_nopriv_dfs_form_submit', array($this, 'dfs_form_submit'));
		// `dfs_transaction_form_submit` is deliberately absent. It is the Escrow.com
		// checkout endpoint and it ships with Pro — registering it here would have
		// left an unauthenticated `nopriv` route that builds and sends a real
		// transaction against a seller's Escrow account, reachable by anyone who
		// can POST to admin-ajax whether or not this build renders a button for it.
		add_action('wp_ajax_dfs_refresh_nonce', array($this, 'dfs_refresh_nonce'));
		add_action('wp_ajax_nopriv_dfs_refresh_nonce', array($this, 'dfs_refresh_nonce'));

		add_action('wp_footer', [$this, 'load_font_family']);

		// Admin preview: when the iframe requests a clean preview (dfs_preview=1),
		// hide the logged-in admin bar so only the frontend output shows, and render
		// the editor's CURRENT (unsaved) state from the per-user preview transient
		// instead of the saved post meta. This is additive, scoped to the preview
		// request, and never persists — normal frontend output is untouched.
		// Note: no capability check here — this runs at plugin load, before
		// pluggable auth functions exist. The filters self-guard at call time
		// (the preview transient only exists for the authenticated editor).
		// Read-only display toggle (no state change), so no nonce is required.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if (isset($_GET['dfs_preview'])) {
			add_filter('show_admin_bar', '__return_false');
			add_filter('get_post_metadata', array($this, 'filter_preview_meta'), 10, 4);
			// Keep the preview iframe clean: other plugins/themes inject frontend
			// widgets (chat bubbles, dark-mode toggles, scroll-to-top buttons, …)
			// via wp_head/wp_footer that don't belong in the editor preview. Run
			// after everything else has enqueued, then drop any asset that isn't
			// this plugin's so only our landing output renders.
			add_action('wp_enqueue_scripts', array($this, 'suppress_preview_foreign_assets'), 99999);
			// Drop the browser-default <body> margin so the landing output sits flush
			// against the iframe edges (the parent admin CSS can't reach into the
			// iframe document). Scoped to the preview request only — the real front
			// end keeps the theme's body styling untouched.
			add_action('wp_enqueue_scripts', array($this, 'preview_body_reset'), 100000);
			// Strip foreign wp_head / wp_footer / wp_body_open output (static HTML
			// widgets, analytics, popups, etc.) so only the template renders.
			add_action('template_redirect', array($this, 'isolate_preview_output'), 99999);

			// Follow the admin's colour scheme. The editor is a React app whose
			// dark mode is a `.dark` class on its own <html>; the preview is a
			// separate document, so that class can never reach it and the pane
			// stayed light while the rest of the screen went dark. The iframe
			// URL carries the resolved scheme instead (dfs_theme=dark|light),
			// and dark repaints the plugin's own neutral surfaces from the same
			// palette the admin uses. Runs last so it wins over the stylesheets
			// it is overriding.
			// Read-only display toggle (no state change), so no nonce required.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if (isset($_GET['dfs_theme']) && 'dark' === sanitize_key(wp_unslash($_GET['dfs_theme']))) {
				add_filter('language_attributes', array($this, 'preview_dark_html_class'), 99);
				add_action('wp_enqueue_scripts', array($this, 'preview_dark_theme'), 100001);
			}
		}
	}

	/**
	 * Render the admin preview in isolation. Other plugins and the active theme
	 * echo markup (chat widgets, cookie notices, popups, analytics, …) directly
	 * into wp_head / wp_footer / wp_body_open; that content has no place in the
	 * editor preview. Remove every callback on those hooks, then re-add only the
	 * core routines that print enqueued assets — which, combined with
	 * suppress_preview_foreign_assets(), means just this plugin's own
	 * styles/scripts — plus our own font loader. Scoped to the dfs_preview
	 * request, so the real front end is untouched.
	 *
	 * @return void
	 */
	public function isolate_preview_output()
	{
		remove_all_actions('wp_head');
		remove_all_actions('wp_body_open');
		remove_all_actions('wp_footer');

		// Re-add only the core hooks required to print the (plugin-only) enqueued
		// assets in the head and footer.
		add_action('wp_head', 'wp_enqueue_scripts', 1);
		add_action('wp_head', 'wp_print_styles', 8);
		add_action('wp_head', 'wp_print_head_scripts', 9);
		add_action('wp_footer', 'wp_print_footer_scripts', 20);

		// Re-attach this plugin's own font loader (dropped by remove_all_actions).
		add_action('wp_footer', array($this, 'load_font_family'));
	}

	/**
	 * Dequeue every front-end script/style that isn't part of this plugin while
	 * rendering the admin preview (dfs_preview=1). The floating widgets seen in
	 * the preview (messenger bubbles, dark-mode toggles, etc.) are injected by
	 * other plugins' enqueued scripts; removing those assets stops them from
	 * loading without affecting the real front end.
	 *
	 * @return void
	 */
	public function suppress_preview_foreign_assets()
	{
		// Handles this plugin needs for an accurate preview, plus the jQuery core
		// its script depends on. Everything else is dropped.
		$keep = array(
			'jquery', 'jquery-core', 'jquery-migrate',
			'ta-grid', 'domain-for-sale-style', 'sweetalert2',
			'jquery_validate', 'domain-for-sale-script',
			'domain-for-sale-listing',
			// Defensive: the Page Options font sheet. It is enqueued on wp_footer,
			// which runs after this pass, so today it is never reached — but it
			// is served from fonts.googleapis.com, so the "our own assets" check
			// by URL below would not match it if the loader ever moved earlier.
			'domain-for-sale-google-fonts',
		);

		$own = defined('DOMAIN_FOR_SALE_DIR_URL') ? DOMAIN_FOR_SALE_DIR_URL : '';

		foreach (array(wp_scripts(), wp_styles()) as $assets) {
			$is_script = ($assets instanceof \WP_Scripts);
			// Cast to copy the queue so dequeuing mid-loop is safe.
			foreach ((array) $assets->queue as $handle) {
				if (in_array($handle, $keep, true)) {
					continue;
				}
				// Keep our own assets even if registered under a different handle.
				$src = isset($assets->registered[$handle]) ? (string) $assets->registered[$handle]->src : '';
				if ($own && '' !== $src && false !== strpos($src, $own)) {
					continue;
				}
				if ($is_script) {
					wp_dequeue_script($handle);
				} else {
					wp_dequeue_style($handle);
				}
			}
		}
	}

	/**
	 * Reset the <body> margin inside the admin preview iframe. Browsers apply a
	 * default 8px body margin, which leaves a gap around the landing output in the
	 * preview. Attached to this plugin's own (kept) stylesheet so it only loads on
	 * the dfs_preview request, leaving the live front end's body styling alone.
	 *
	 * @return void
	 */
	public function preview_body_reset()
	{
		if (! wp_style_is('domain-for-sale-style', 'enqueued')) {
			return;
		}

		// No body padding: the preview is a picture of the page, and a gutter
		// only the preview has makes it a picture of something else. The
		// landing output brings its own edge spacing (.dfs-single pads itself),
		// so the frame it is judged in has to stay empty.
		$css = 'html,body{margin:0;padding:0;box-sizing:border-box;}'
			// The listing block sets no face of its own — it inherits from body,
			// which the theme supplies on the front end and which the preview
			// suppresses. That left the preview falling back to the browser's
			// serif while the real page rendered sans. This is only a fallback:
			// anything the plugin sets for itself (Page Options typography, the
			// single page) still wins over it.
			. 'body{font-family:' . self::preview_font_stack() . ';'
			. '-webkit-font-smoothing:antialiased;-moz-osx-font-smoothing:grayscale;}';

		wp_add_inline_style('domain-for-sale-style', $css);
	}

	/**
	 * The face the preview falls back to.
	 *
	 * Matches what the front end resolves to on a theme that sets no font of its
	 * own, so a preview and a live page do not disagree about typography.
	 *
	 * @return string
	 */
	public static function preview_font_stack()
	{
		return apply_filters(
			'domain_for_sale_preview_font_stack',
			'-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif'
		);
	}

	/**
	 * Mark the preview document as dark so the override sheet below has
	 * something to hang off.
	 *
	 * Both preview branches print `<html <?php language_attributes(); ?>>`, so
	 * filtering that attribute string is the one hook that reaches the root
	 * element of every preview without touching the templates. The class only
	 * ever appears on a dfs_preview request that asked for dark.
	 *
	 * @param string $output The attribute string being printed on <html>.
	 * @return string
	 */
	public function preview_dark_html_class($output)
	{
		$output = (string) $output;

		// Fold into an existing class attribute if some other filter got there
		// first, rather than printing a second one the browser would ignore.
		if (preg_match('/\bclass=["\']/', $output)) {
			return preg_replace(
				'/\bclass=(["\'])/',
				'class=$1dfs-preview-dark ',
				$output,
				1
			);
		}

		return trim($output . ' class="dfs-preview-dark"');
	}

	/**
	 * Repaint the preview in the admin's dark palette.
	 *
	 * The values are the admin app's own `.dark` tokens, so a preview and the
	 * screen around it are one surface rather than two that merely both went
	 * dark. Scoped under `html.dfs-preview-dark`, which outranks the plain
	 * single-class rules it overrides no matter which stylesheet prints last —
	 * `domain-for-sale-page.css` is a separate handle and does not reliably
	 * come before this inline block.
	 *
	 * Only the plugin's own neutral chrome is remapped: surfaces, text, lines,
	 * and the tints that read as "light card". Anything the seller chose —
	 * brand colour, Page Options backgrounds, hero imagery — is left exactly as
	 * it renders live, so the preview still answers the question it is asked.
	 *
	 * Attached to `domain-for-sale-style`, the one sheet every preview enqueues.
	 *
	 * @return void
	 */
	public function preview_dark_theme()
	{
		if (! wp_style_is('domain-for-sale-style', 'enqueued')) {
			return;
		}

		wp_add_inline_style('domain-for-sale-style', self::preview_dark_css());
	}

	/**
	 * The dark override sheet. Split out so it can be filtered or reused.
	 *
	 * @return string
	 */
	public static function preview_dark_css()
	{
		$css = <<<'CSS'
html.dfs-preview-dark{
color-scheme:dark;
--dfsp-bg:oklch(0.145 0 0);
--dfsp-surface:oklch(0.205 0 0);
--dfsp-surface-alt:oklch(0.269 0 0);
--dfsp-ink:oklch(0.985 0 0);
--dfsp-muted:oklch(0.708 0 0);
--dfsp-line:oklch(1 0 0 / 12%);
--dfsp-line-strong:oklch(1 0 0 / 22%);
background:var(--dfsp-bg);
}
html.dfs-preview-dark body{background:var(--dfsp-bg);color:var(--dfsp-ink);}

/* ── Global single page + the auction/offer card, wherever it is embedded ──
   Both are written entirely against these five custom properties, so the
   whole component follows from redeclaring them. */
html.dfs-preview-dark .dfs-single,
html.dfs-preview-dark .dfs-card,
html.dfs-preview-dark .dfs-card.dfs-card--embedded{
--dfs-ink:var(--dfsp-ink);
--dfs-muted:var(--dfsp-muted);
--dfs-line:var(--dfsp-line);
--dfs-surface:var(--dfsp-surface);
--dfs-surface-alt:var(--dfsp-surface-alt);
}
html.dfs-preview-dark .dfs-card{box-shadow:0 1px 2px rgba(0,0,0,0.4);}

/* The status tints are light washes of a hue; dark needs the same hue at low
   alpha with the text lifted, not the wash inverted. */
html.dfs-preview-dark .dfs-pill{background:rgba(16,185,129,0.16);color:#6ee7b7;}
html.dfs-preview-dark .dfs-pill--reserved{background:rgba(245,158,11,0.16);color:#fcd34d;}
html.dfs-preview-dark .dfs-pill--sold{background:var(--dfsp-surface-alt);color:var(--dfsp-muted);}
/* A seller whose brand colour is already dark picked it to stand out against
   a white card; on a dark one the submit button can disappear into its own
   panel. Draw its edge with a lightened cast of that same colour rather than
   repainting the fill — the brand still reads, the control still has a shape. */
html.dfs-preview-dark .dfs-single .dfs_form .btn,
html.dfs-preview-dark .dfs-card.dfs-card--embedded .dfs_form .btn{
box-shadow:inset 0 0 0 1px color-mix(in oklab, var(--dfs-accent, #1abc9c) 45%, white);
}

/* ── Domain listing block ─────────────────────────────────────────────────
   Same story: palette tokens plus the three card presets, which hard-code
   their own surfaces so a preset does not read as a light patch. */
html.dfs-preview-dark .dfs_listing{
--dfs_ink:var(--dfsp-ink);
--dfs_ink_soft:var(--dfsp-muted);
--dfs_ink_faint:oklch(0.6 0 0);
--dfs_line:var(--dfsp-line);
--dfs_line_strong:var(--dfsp-line-strong);
--dfs_surface:var(--dfsp-surface);
--dfs_new_bg:rgba(34,197,94,0.18);
--dfs_new_ink:#86efac;
/* !important, unusually: the listing block prints its Advanced styling as
   inline custom properties on this same element, and an inline declaration
   outranks any rule that is not important. Without it the cards keep the
   white the seller picked while their text turns light, and the listing
   preview reads as blank cards. */
--domain_background_color:var(--dfsp-surface) !important;
--domain_background_hover_color:var(--dfsp-surface-alt) !important;
--domain_box_shadow:0 1px 2px rgba(0,0,0,0.4) !important;
/* The brand colour stays the seller's — it is one of the things the preview
   exists to show. But it was chosen to read on a white card, so where it is
   used as text, lift it along its own hue instead of replacing it. */
--dfs_accent_text:color-mix(in oklab, var(--dfs_accent) 45%, white);
}
html.dfs-preview-dark .dfs_listing .dfs_card_cta{color:var(--dfs_accent_text) !important;}
html.dfs-preview-dark .dfs_listing .dfs_badge--reduced,
html.dfs-preview-dark .dfs_listing .dfs_domain_name a:hover,
html.dfs-preview-dark .dfs_listing .dfs_domain_name a:focus-visible,
html.dfs-preview-dark .dfs_listing .dfs-pagination a:hover,
html.dfs-preview-dark .dfs_listing .dfs_filter_search:focus-within .dfs_search_icon{color:var(--dfs_accent_text);}
html.dfs-preview-dark .dfs_listing--flat{
--domain_background_color:var(--dfsp-surface);
--domain_background_hover_color:var(--dfsp-surface-alt);
}
html.dfs-preview-dark .dfs_listing .dfs_badge{
background:var(--dfsp-surface-alt);
color:var(--dfsp-muted);
}
html.dfs-preview-dark .dfs_listing .dfs_badge--sold{
background:oklch(0.35 0 0);
color:var(--dfsp-ink);
}

/* ── Template layouts 01–03 ───────────────────────────────────────────────
   These predate the token palettes and paint their panels white directly.
   The seller's own choices (--primary, --secondary, Page Options
   backgrounds and imagery) are deliberately untouched. */
html.dfs-preview-dark .dfs .dfs__contact:before,
html.dfs-preview-dark .dfs .dfs__faq:before{background:var(--dfsp-surface);opacity:1;}
html.dfs-preview-dark .dfs .dfs__contact form label{color:var(--dfsp-ink);}
html.dfs-preview-dark .dfs .dfs__contact form input,
html.dfs-preview-dark .dfs .dfs__contact form textarea,
html.dfs-preview-dark .dfs .dfs__contact form select{
background:var(--dfsp-surface-alt);
border-color:var(--dfsp-line);
color:var(--dfsp-ink);
}
html.dfs-preview-dark .dfs .dfs__contact form input::placeholder,
html.dfs-preview-dark .dfs .dfs__contact form textarea::placeholder{color:var(--dfsp-muted);}
html.dfs-preview-dark .dfs .dfs__faq__answer{color:var(--dfsp-ink);}
html.dfs-preview-dark .dfs .dfs__faq .btn-link{color:var(--dfsp-muted);}
html.dfs-preview-dark .dfs .dfs__contact.dfs__form_popup .dfs__form_popup__wrapper::-webkit-scrollbar-track,
html.dfs-preview-dark .dfs .dfs__faq__content::-webkit-scrollbar-track{background-color:var(--dfsp-surface-alt);}
html.dfs-preview-dark .dfs_toggle_wrapper .dfs_button-connector{
background-color:var(--dfsp-surface);
box-shadow:0 0 0 5px rgba(255,255,255,0.08);
color:var(--dfsp-ink);
}
html.dfs-preview-dark .layout_03.dfs .dfs_buy_now,
html.dfs-preview-dark .layout_03.dfs .dfs_make_an_offer{
background-color:var(--dfsp-surface);
box-shadow:0 5px 20px 0 rgba(0,0,0,0.35);
}
html.dfs-preview-dark .layout_03.dfs .dfs__buttons a.make_an_offer{background-color:var(--dfsp-surface);}
html.dfs-preview-dark .layout_03.dfs .dfs_cta,
html.dfs-preview-dark .layout_03.dfs .dfs_more_domains{border-top-color:var(--dfsp-line);}
html.dfs-preview-dark .layout_03.dfs .dfs_cta_item{
border-bottom-color:var(--dfsp-line);
border-right-color:var(--dfsp-line);
}
html.dfs-preview-dark .layout_03.dfs .dfs_cta_item:first-child{border-left-color:var(--dfsp-line);}
@media screen and (max-width:1024px){
html.dfs-preview-dark .layout_03.dfs .dfs_cta_item:nth-child(1),
html.dfs-preview-dark .layout_03.dfs .dfs_cta_item:nth-child(3),
html.dfs-preview-dark .layout_03.dfs .dfs_cta_item:nth-child(5){border-right-color:var(--dfsp-line) !important;}
}
html.dfs-preview-dark .layout_03.dfs .dfs_cta_item .cta_title{color:var(--dfsp-ink);}

/* Messages that were only ever legible on a white page. */
html.dfs-preview-dark .testimonial-required-message,
html.dfs-preview-dark .form_error{color:var(--dfsp-ink);}

/* The preloader paints a full-bleed white sheet while the listing boots. */
html.dfs-preview-dark .domain-listing-preloader{background-color:var(--dfsp-bg);}
CSS;

		return apply_filters('domain_for_sale_preview_dark_css', $css);
	}

	/**
	 * Override layout/option meta reads with the unsaved preview transient when
	 * rendering the admin preview iframe. Returns the original value otherwise.
	 *
	 * @param mixed  $value     The pre-filter value (null = not short-circuited).
	 * @param int    $object_id Post ID being read.
	 * @param string $meta_key  Meta key being read.
	 * @param bool   $single    Whether a single value was requested.
	 * @return mixed
	 */
	public function filter_preview_meta($value, $object_id, $meta_key, $single)
	{
		static $cache = array();

		$user_id = get_current_user_id();
		if (! $user_id) {
			return $value;
		}

		$tkey = 'dfs_preview_' . (int) $object_id . '_' . $user_id;
		if (! array_key_exists($tkey, $cache)) {
			$cache[$tkey] = get_transient($tkey);
		}
		$data = $cache[$tkey];
		if (! is_array($data)) {
			return $value;
		}

		if (isset($data['layouts_key']) && $meta_key === $data['layouts_key']) {
			return array($data['layouts']);
		}
		if (isset($data['options_key']) && $meta_key === $data['options_key']) {
			return array($data['options']);
		}

		// The template → domain relation is stored twice: inside the options
		// blob, and mirrored to a flat key so it can be queried.
		// DomainResolver reads the flat key first, and that one holds the last
		// *saved* domain — so without this the preview kept rendering the
		// previously saved domain no matter which one the editor had picked,
		// and only looked correct once the template was saved.
		if (
			$meta_key === DomainModel::SELECTED_DOMAIN_META
			&& isset($data['options_key'], $data['options'])
			&& $data['options_key'] === DomainModel::OPTIONS_KEY
			&& is_array($data['options'])
		) {
			return array((int) ($data['options'][DomainModel::SELECTED_DOMAIN_KEY] ?? 0));
		}

		return $value;
	}

	/**
	 * Note which domain this page shows, for the client-side tracker.
	 *
	 * Since 3.10.0 this does no database work and sets no cookie. It only
	 * adds the domain to the list the page prints for dfs-track.js, which
	 * sends the view itself (see Analytics\Tracker). The page stays cacheable,
	 * and views served from a page cache are counted too.
	 *
	 * A landing page a template takes over is queued where the takeover
	 * happens (domina_domain_for_sale()), so this no longer loads every
	 * template on every request to look for one.
	 */
	public function track_domain_impression()
	{
		if (is_admin() || is_preview() || is_feed() || is_customize_preview()) {
			return;
		}

		// Case 1: the domain's own page — /domain/foxhub-com/. Since the 3.7.0
		// split this is how a domain is normally viewed, and it was the one
		// placement that recorded nothing at all: every figure on the dashboard
		// counted template views only, so a site that had moved to domains
		// showed a flat zero no matter how much traffic its listings drew.
		if (is_singular(DomainModel::POST_TYPE)) {
			$domain_id = get_the_ID();
			if ($domain_id) {
				$this->record_impression((int) $domain_id, 'domain_view');
			}
			return;
		}

		// Case 2: a template viewed directly. Credited to the domain it shows
		// rather than to itself — the template is the layout, the domain is the
		// thing being looked at, and the dashboard counts domains.
		if (is_singular(DomainModel::TEMPLATE_POST_TYPE)) {
			$template_id = (int) get_the_ID();
			if ($template_id) {
				$this->record_impression(self::impression_subject($template_id));
			}
			return;
		}

		// Case 3, a landing page a template has taken over (`replace_theme`,
		// the only mode this build applies), is queued in
		// domina_domain_for_sale() at the moment it takes the page over.
	}

	/**
	 * Which post a view of a template should be counted against.
	 *
	 * The domain the template selects, so a landing page, a shortcode embed and
	 * the domain's own page all add to one figure for that domain. A legacy
	 * template with no domain selected still counts against itself, so a site
	 * that has not migrated keeps the history it already has.
	 *
	 * @param  int $template_id Template post id.
	 * @return int Post id to record the view against.
	 */
	private static function impression_subject(int $template_id): int
	{
		if (get_post_type($template_id) === DomainModel::POST_TYPE) {
			return $template_id;
		}

		$domain_id = DomainResolver::domain_id_for_template($template_id);

		return $domain_id > 0 ? $domain_id : $template_id;
	}

	/**
	 * Queue a view for the client-side tracker. No database work, no cookie.
	 *
	 * Administrators stay excluded, as before. Editors and domain managers are
	 * excluded as well when Settings → Advanced → Analytics says so. Both rules
	 * are enforced again by the tracking endpoint.
	 *
	 * @param int    $domain_id Domain id (or a legacy template's own id).
	 * @param string $type      landing_view | domain_view.
	 * @return void
	 */
	private function record_impression(int $domain_id, string $type = 'landing_view'): void
	{
		Tracker::queue($domain_id, $type);
	}

	public function load_font_family()
	{
		global $dfs_pro_google_fonts;

		if (empty($dfs_pro_google_fonts)) {
			return;
		}

		$google_fonts_url = Helpers::google_fonts_url((array) $dfs_pro_google_fonts);

		wp_enqueue_style(
			'domain-for-sale-google-fonts',
			esc_url($google_fonts_url),
			array(),
			DOMAIN_FOR_SALE_VERSION
		);
	}

	/**
	 * Kept as a no-op for the free build.
	 *
	 * `DomainForSale::define_public_hooks()` hooks this on `wp_enqueue_scripts`,
	 * and every front-end stylesheet is actually registered and enqueued by
	 * enqueue_scripts() below. Removing the method would fatal that hook, so it
	 * stays — empty, and deliberately so.
	 *
	 * @return void
	 */
	public static function enqueue_styles() {}

	/**
	 * Register the stylesheets for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public static function enqueue_scripts()
	{
		$args = array(
			'post_type'      => 'dfs_template',
			'posts_per_page' => -1,
		);

		$dfs_posts = new \WP_Query($args);
		$post_ids  = wp_list_pluck($dfs_posts->posts, 'ID');

		foreach ($post_ids as $dfs_id) {
			$options      = get_post_meta($dfs_id, 'dfs_template_options', true);
			$dfs_apply_on = isset($options['dfs_apply_on']) ? $options['dfs_apply_on'] : '';

			if ($dfs_apply_on === 'replace_theme') {
				// Remove theme styles & scripts
				add_action(
					'wp_enqueue_scripts',
					function () {
						$wp_scripts = wp_scripts();
						$wp_styles  = wp_styles();
						$themes_uri = get_theme_root_uri();

						foreach ($wp_scripts->registered as $wp_script) {
							if (strpos($wp_script->src, $themes_uri) !== false) {
								wp_dequeue_script($wp_script->handle);
							}
						}

						foreach ($wp_styles->registered as $wp_style) {
							if (strpos($wp_style->src, $themes_uri) !== false) {
								wp_dequeue_style($wp_style->handle);
							}
						}
					},
					999
				);

				$custom_css = 'body{margin:0px;padding:0px}';
				wp_add_inline_style('domain-for-sale-style', $custom_css);
			}
		}

		$settings       = get_option('dfs-opt');
		$dfs_custom_css = isset($settings['dfs-custom-css']) ? $settings['dfs-custom-css'] : '';
		$dfs_custom_js  = isset($settings['dfs-custom-js']) ? $settings['dfs-custom-js'] : '';

		wp_enqueue_style('ta-grid');
		wp_enqueue_style('domain-for-sale-style');
		// Enqueued here rather than at render time: the templates call wp_head()
		// before they render, so a stylesheet requested during rendering would
		// only print late in the footer and flash unstyled first.
		wp_enqueue_style('domain-for-sale-page');
		if (! empty($dfs_custom_css)) {
			wp_add_inline_style('domain-for-sale-style', $dfs_custom_css);
		}
		wp_enqueue_script('sweetalert2');
		wp_enqueue_script('jquery_validate');
		wp_enqueue_script('domain-for-sale-script');
		wp_enqueue_script('domain-for-sale-listing');
		// No visitor IP here any more: a page cache served the first visitor's
		// address to everyone, and it was copied into their offers. The offer
		// handler records the server's own (shortened) view of the IP instead.
		wp_localize_script(
			'domain-for-sale-script',
			'confirmation',
			array(
				'ajax_url' => \ThemeAtelier\DomainForSale\Includes\HostnameMapping::ajax_url(),
				'nonce'    => wp_create_nonce('domain_for_sale_email_nonce'),
			)
		);
		if (! empty($dfs_custom_js)) {
			wp_add_inline_script('domain-for-sale-script', $dfs_custom_js);
		}
	}

	/**
	 * Registers the shortcode for displaying the domain for sale.
	 *
	 * This method adds the shortcode [domain_for_sale] to render the domain sale form or display.
	 *
	 * @return void
	 */
	private function domain_for_sale_public_action()
	{
		add_shortcode('domain_for_sale', array($this, 'domain_for_sale_shortcode_render'));
		add_shortcode('dfs', array($this, 'domain_for_sale_shortcode_render'));
		add_shortcode('domain_listing', array($this, 'domain_for_sale_listing'));
	}


	/********************
		- Front end -
	 ********************/
	public function domina_domain_for_sale()
	{
		if (is_feed() || is_preview() || is_customize_preview()) {
			return;
		}

		// Page builders load the post they are editing through a normal
		// front-end request and then hook the content it renders. Taking the
		// request over here — rendering the landing template and exiting —
		// leaves Elementor and friends with nothing to attach to ("Sorry, the
		// content area was not found in your page"). The public front end is
		// unaffected: this only stands down inside an editor request.
		if (Helpers::is_page_builder_request()) {
			return;
		}

		$args = array(
			'post_type'      => 'dfs_template',
			'posts_per_page' => -1,
		);

		$dfs_posts = new \WP_Query($args);
		$dfs_ids   = wp_list_pluck($dfs_posts->posts, 'ID');

		foreach ($dfs_ids as $dfs_id) {

			// Follows the template's selected domain, falling back to its own
			// legacy blob when it has none — see DomainResolver.
			$template_options  = DomainResolver::merged_for_template((int) $dfs_id);
			$layout            = get_post_meta($dfs_id, 'dfs_layouts', true);
			$dfs_apply_on      = isset($template_options['dfs_apply_on']) ? $template_options['dfs_apply_on'] : '';

			// `replace_theme` is the only mode this build applies. Replacing a
			// chosen page — `single_page` and `multi_page` — ships with Pro, so
			// the branches that carried it out are not here: a value carried
			// over from Pro, or written straight into the database, leaves the
			// page rendering itself rather than being taken over by a feature
			// this build does not have. See
			// DomainForSalePageOptions::pro_only_apply_modes().
			if ($dfs_apply_on === 'replace_theme') {
				// Queued just before the takeover renders: the tracker's config
				// is printed in this template's footer.
				$this->record_impression(self::impression_subject((int) $dfs_id));
				include DOMAIN_FOR_SALE_DIR_PATH . 'src/Frontend/Templates/index.php';
				die();
			}
		}
	}

	/**
	 * Function get layout from atts and create class depending on it.
	 *
	 * @since 2.0
	 * @param array $attribute attribute of this shortcode.
	 */
	public function domain_for_sale_shortcode_render($attribute)
	{
		if (empty($attribute['id'])) {
			return;
		}
		$shortcode_id = (int) $attribute['id'];
		// Credited to the domain the embed shows, so one domain's views add up
		// across its own page, a landing page and every embed of it.
		$this->record_impression(self::impression_subject($shortcode_id));

		$template_options = DomainResolver::merged_for_template($shortcode_id);

		ob_start();
		// An embed always renders the Page Options template — see
		// DomainModel::resolve_view() for how that is decided.
		DomainView::render($shortcode_id, $template_options, DomainModel::VIEW_SHORTCODE);
		return ob_get_clean();
	}

	/**
	 * Function get layout from atts and create class depending on it.
	 *
	 * @since 2.0
	 * @param array $attribute attribute of this shortcode.
	 */
	public function domain_for_sale_listing($attribute)
	{
		if (empty($attribute['id'])) {
			return;
		}
		$domain_listing_gl_id = $attribute['id'];
		$section_title 	= get_the_title($domain_listing_gl_id);
		$listing_template_options = get_post_meta($domain_listing_gl_id, 'listing_template_options', true);

		if (empty($listing_template_options)) {
			return;
		}

		ob_start();
		DomainListingLoopHtml::domain_listing_html_show($domain_listing_gl_id, $listing_template_options, $section_title);
		return ob_get_clean();
	}

	/**
	 * Returns a fresh nonce for the form submission.
	 *
	 * Pages served from a page cache can carry a nonce older than its lifetime,
	 * which makes every submission fail the security check. The frontend script
	 * requests a fresh nonce right before submitting to avoid that.
	 *
	 * @return void
	 */
	public function dfs_refresh_nonce()
	{
		wp_send_json(['nonce' => wp_create_nonce('domain_for_sale_email_nonce')]);
	}

	/**
	 * Handles the email sending process for the "Domain For Sale" form.
	 *
	 * This function verifies the nonce, runs the spam checks, sanitizes and processes form data,
	 * and sends an email to the specified target email address.
	 * Returns a JSON response indicating success or error status.
	 *
	 * @return void
	 */
	public function dfs_form_submit()
	{
		if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'domain_for_sale_email_nonce')) {
			wp_send_json_error([
				'type'        => 'error',
				'title'       => __('Security Check Failed', 'domain-for-sale'),
				'description' => __('Nonce verification failed.', 'domain-for-sale'),
				'okay'        => __('OK', 'domain-for-sale'),
			]);
			wp_die();
		}

		// Parse form data.
		//
		// parse_str() hands back exactly what the visitor typed, keys included —
		// this is an unauthenticated public endpoint, so nothing in it is
		// trustworthy. FormValidator keeps only the fields the Make an offer
		// layout shows, enforces the ones it requires, and cleans each by type;
		// whatever it returns is what is stored, mailed and exported.
		// The raw value is a URL-encoded query string, not a field: running a
		// sanitizer over it here would mangle the encoding. parse_str() splits
		// it and FormValidator::validate() sanitizes every value it keeps.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by FormValidator::validate() below.
		$raw_form_data = isset($_POST['data']) ? wp_unslash($_POST['data']) : '';
		parse_str($raw_form_data, $posted);
		$posted = is_array($posted) ? $posted : [];

		// Honeypot, fill time and automated agents (see OfferGuard). Nothing is
		// stored or mailed for these.
		$spam = OfferGuard::spam_reason($posted);
		if (null !== $spam) {
			wp_send_json_error(OfferGuard::error_response($spam));
			wp_die();
		}

		// A domain that takes no offer amount prints no Offer field, and the
		// script posts its asking price in that key instead — which may be
		// empty. Required only where the form actually asked for it.
		$submitted_domain = self::submitted_domain_options($posted);

		// Which layout this submission answers: the Fixed price one on a
		// fixed-price domain, Make an offer otherwise — the same choice
		// Helpers::dfs_offers_form() made when it printed the form.
		$sales_form = $submitted_domain && DomainModel::sale_method($submitted_domain['sale_method'] ?? '') === DomainModel::SALE_FIXED
			? 'fixed'
			: 'offer';

		$formData         = FormValidator::validate($sales_form, $posted, [
			'optional' => $submitted_domain && DomainModel::accepts_offers($submitted_domain) ? [] : ['offer'],
		]);

		if (is_wp_error($formData)) {
			wp_send_json_error(FormValidator::response($formData));
			wp_die();
		}

		// The offer has to name a domain this site actually lists. The name
		// comes from the browser, so it is checked against the domain
		// registry rather than trusted.
		if (! $submitted_domain) {
			wp_send_json_error(OfferGuard::error_response('unknown_domain'));
			wp_die();
		}

		$name   = sanitize_text_field($formData['name'] ?? '');
		$email  = sanitize_email($formData['email'] ?? '');
		$domain = sanitize_text_field($formData['domain'] ?? '');

		$options = get_option('dfs-opt');

		$email_notification = isset($options['email_notification']) ? $options['email_notification'] : '';
		$dfs_target_mail    = isset($options['dfs-targetemail']) ? $options['dfs-targetemail'] : get_option('admin_email');
		$email_subject      = isset($options['email_subject']) ? $options['email_subject'] : 'New Offer For ' . $domain;
		// The saved template, or the default one when none is saved or it is
		// blank, so the seller is notified without configuring anything.
		$dfs_email_template = Helpers::seller_email_template($options['email_template'] ?? '');

		// These fallbacks are what a site that has never opened Settings shows,
		// so they have to be the same strings Messages & Errors and Spam
		// Protection publish as their defaults — otherwise the screen documents
		// wording the form never actually uses.
		$dfs_success_title       = $options['dfs-success-title'] ?? __('Thank You for your proposal!', 'domain-for-sale');
		$dfs_success_description = $options['dfs-success-description'] ?? __('Your message has already arrived! We will contact you shortly.', 'domain-for-sale');
		$dfs_error_title         = $options['dfs-error-title'] ?? __('Email not submitted.', 'domain-for-sale');
		$dfs_error_description   = $options['dfs-error-description'] ?? __('There might be an error with server instead please send us a direct message at: {adminEmail}', 'domain-for-sale');
		$dfs_error_okay          = $options['dfs-error-okay'] ?? __('Okay', 'domain-for-sale');

		// Known keys only, length-capped, with the server's shortened view of
		// the IP in place of whatever the browser sent.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by OfferGuard::clean_user_info().
		$userInfo = OfferGuard::clean_user_info(isset($_POST['userInfo']) && is_array($_POST['userInfo']) ? wp_unslash($_POST['userInfo']) : []);
		$current_user_id = get_current_user_id();
		if ($current_user_id) {
			$current_user = get_userdata($current_user_id);
			if ($current_user) {
				$extraUserData = [
					'wp_user_id'    => $current_user->ID,
					'wp_username'   => $current_user->user_login,
					'wp_first_name' => get_user_meta($current_user->ID, 'first_name', true),
					'wp_last_name'  => get_user_meta($current_user->ID, 'last_name', true),
					'wp_email'      => $current_user->user_email,
				];
				$userInfo = array_merge($userInfo, $extraUserData);
			}
		}

		// Built after $userInfo rather than before it: the submission carries the
		// page it was made from, and that is the only thing here that knows it —
		// this request is admin-ajax.php. Without it {currentURL} named the site
		// root in every notification. See Helpers::dfs_dynamic_variables().
		// Form-aware tokens first: a hidden field's "Phone: {phone}" line goes,
		// {all_fields} and {field:key} resolve. See FormTokens.
		$email_body   = Helpers::dfs_dynamic_variables(FormTokens::apply((string) $dfs_email_template, $sales_form, $formData), $formData, '', $userInfo);
		$subject      = Helpers::dfs_dynamic_variables(FormTokens::apply((string) $email_subject, $sales_form, $formData), $formData, '', $userInfo);
		$dfs_target_mail = Helpers::dfs_dynamic_variables($dfs_target_mail, [], '', $userInfo);
		// The error message names an inbox to write to instead, so it takes
		// {adminEmail} like the address fields do — otherwise the token
		// reached the buyer verbatim.
		$dfs_error_description = Helpers::dfs_dynamic_variables($dfs_error_description, [], '', $userInfo);
		// From the site, Reply-To the buyer (see Helpers::seller_notification_headers()).
		$headers      = Helpers::seller_notification_headers($name, $email);

		// --- Minimum offer ---
		//
		// The Offer field carries `min` in the browser, but this is a public
		// endpoint and an attribute is not a control: removing it in dev tools,
		// or posting straight to admin-ajax, would otherwise file an offer of
		// any size. The floor is read from the domain's own settings rather
		// than from anything the visitor sent.
		$offer_floor = self::submitted_offer_floor($formData);

		if ($offer_floor > 0) {
			$offered = isset($formData['offer']) ? (float) $formData['offer'] : 0.0;

			if ($offered < $offer_floor) {
				$currency  = Helpers::price_currency($options['price_currency'] ?? 'usd');
				$formatted = $currency . number_format_i18n($offer_floor, 0);

				wp_send_json_error([
					'type'        => 'error',
					'title'       => __('Offer too low', 'domain-for-sale'),
					'description' => sprintf(
						/* translators: %s: the smallest acceptable offer, formatted with its currency symbol. */
						__('This domain does not accept offers below %s. Please raise your offer and try again.', 'domain-for-sale'),
						$formatted
					),
					'okay'        => esc_html($dfs_error_okay),
				]);
				wp_die();
			}
		}

		// --- Duplicate and rate limit ---
		//
		// The same buyer, domain and amount again within ten minutes is a
		// double-click or a resubmitted form: answered as a success, but not
		// stored or mailed a second time.
		$offered_amount = array_key_exists('offer', $formData) ? (float) $formData['offer'] : null;
		if (OfferIndex::is_duplicate((string) ($formData['domain'] ?? ''), (string) ($formData['email'] ?? ''), $offered_amount)) {
			wp_send_json([
				'type'        => 'success',
				'title'       => esc_html($dfs_success_title),
				'description' => wp_kses_post($dfs_success_description),
				'duplicate'   => true,
			]);
			wp_die();
		}

		if (! OfferGuard::within_rate_limit('offer')) {
			wp_send_json_error(OfferGuard::error_response('rate_limited', (string) $dfs_error_okay));
			wp_die();
		}

		// --- Store form data in DB ---

		// Stored `verified` rather than `pending`. Email verification is the
		// locked half of `bidder_confirmations` and ships with Pro, so this
		// build registers no route that could ever move a row off `pending` —
		// writing that status would leave every offer on the site permanently
		// flagged as awaiting a step nothing can complete. The column stays so
		// the table matches Pro's and an upgrade needs no migration.
		//
		// The token column goes in empty for the same reason: there is no
		// verification link for it to authenticate.
		unset($formData['g-recaptcha-response'], $formData['token'], $formData['dfs_hp'], $formData['dfs_elapsed']);
		$offer_id = OfferIndex::insert([
			'field'         => $formData,
			'meta'          => $userInfo,
			'verify_email'  => '',
			'verify_status' => 'verified',
		]);
		$stored = $offer_id > 0;

		// --- Email Sending ---
		//
		// null when the seller has the new-offer email switched off.
		$mailed = null;
		if ($email_notification) {
			$mailed = (bool) wp_mail($dfs_target_mail, $subject, $email_body, $headers);
		}

		// The offer reached the seller if it was saved, or failing that, emailed.
		// That, and only that, decides what the buyer is told: the seller's own
		// mail setup failing is the seller's problem to fix, and telling the
		// buyer their offer failed when it was saved made them resend it or give
		// up. Either failure is recorded and shown to the seller instead.
		$received = $stored || true === $mailed;
		if (false === $mailed) {
			NotificationHealth::failed('mail', $offer_id);
		}
		if (! $stored) {
			NotificationHealth::failed('store');
		}

		if (! $received) {
			wp_send_json([
				'type'        => 'error',
				'title'       => esc_html($dfs_error_title),
				'description' => esc_html($dfs_error_description),
				'okay'        => esc_html($dfs_error_okay),
			]);
			wp_die();
		}

		// Acknowledge the submission to the person who sent it, when the seller
		// has Confirmation switched on under Settings → Sales Forms → Features.
		// That option is read inside confirmation_mail() rather than here, so
		// there is one place that decides whether this mail goes out. Only for
		// an offer that arrived: thanking a buyer for one that was lost would
		// contradict the error they are shown.
		Offers::confirmation_mail($formData, $userInfo, $sales_form);

		// The developer action and, when a URL is saved under Settings → Sales
		// Forms → Notifications, the webhook (Slack, Discord, Zapier…). Last,
		// after the offer is stored and emailed, so a slow or failing webhook
		// never costs the seller the offer or its email.
		if ($stored) {
			OfferWebhook::offer_received($offer_id, $formData, $userInfo, $sales_form);
		}

		// --- Final JSON Response ---
		$response = [
			'type' => 'success',
			'title' => esc_html($dfs_success_title),
			'description' => wp_kses_post($dfs_success_description),
		];

		wp_send_json($response);
		wp_die();
	}

	/**
	 * The minimum a submitted offer must meet, read from the domain it names.
	 *
	 * The submission carries a domain name, put there by the front-end script
	 * from the page's `data-template` blob. That name is the only part of the
	 * payload used here — the floor itself comes from the domain's stored
	 * options, never from the request, so a crafted post cannot lower it.
	 *
	 * An unrecognised name yields no floor. The endpoint has always accepted
	 * offers for names it could not resolve (a shortcode on a page with no
	 * matching domain, chiefly), and rejecting them here would turn a missing
	 * floor into a broken form.
	 *
	 * @param array $formData The sanitized submission.
	 * @return float Zero when the domain has no floor, or could not be found.
	 */
	private static function submitted_offer_floor(array $formData): float
	{
		$options = self::submitted_domain_options($formData);

		return $options ? DomainModel::offer_floor($options) : 0.0;
	}

	/**
	 * The stored options of the domain a submission names, or [] when it names
	 * none the site knows. Only the name is read from the request; everything
	 * returned comes from the domain's own settings.
	 *
	 * @param array $formData The submission.
	 * @return array
	 */
	private static function submitted_domain_options(array $formData): array
	{
		$domain = is_scalar($formData['domain'] ?? null) ? sanitize_text_field((string) $formData['domain']) : '';

		if ('' === $domain) {
			return [];
		}

		$domain_id = DomainRegistry::find($domain);

		if ($domain_id <= 0) {
			return [];
		}

		$options = DomainResolver::domain_options($domain_id);

		return is_array($options) ? $options : [];
	}
}
