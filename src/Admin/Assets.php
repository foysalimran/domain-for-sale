<?php

/**
 * Centralized admin asset loader for the React SPA.
 *
 * Single owner of the React admin bundle (CSS + JS), media library,
 * script translations, and every `window.*` config/string global the SPA
 * reads. Previously this enqueue + localization block was duplicated across
 * once. Feature controllers keep only their domain logic; every translatable
 * UI string lives in one place (the {@see Strings} class), which this class
 * aggregates into the SPA's `window.*String` globals.
 *
 * @package    domain-for-sale
 * @subpackage domain-for-sale/src/Admin
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin;

use ThemeAtelier\DomainForSale\Admin\Rest\SignupRest;
use ThemeAtelier\DomainForSale\Admin\Strings;
use ThemeAtelier\DomainForSale\Includes\Currency;

if (! defined('ABSPATH')) {
    die;
}

class Assets
{
    /**
     * The React admin bundle handle.
     */
    const HANDLE = 'domain-for-sale-admin';

    public function __construct()
    {
        add_action('admin_enqueue_scripts', [$this, 'enqueue'], 100);
        // Print the paint-stabilising CSS as early as possible so it applies on
        // the very first paint (before the WP admin menu / React app render).
        add_action('admin_head', [$this, 'stabilize_admin_paint'], 0);
        // Suppress third-party admin notices on the React SPA pages so banners
        // and opt-in prompts from other plugins don't render over the SPA.
        add_action('admin_print_scripts', [$this, 'suppress_admin_notices']);
    }

    /**
     * Stabilise the initial admin paint so the WP admin menu does not
     * flicker/shift when the React app mounts.
     *
     * Mirrors the Better Chat Support approach: reserving the scrollbar gutter
     * keeps a vertical scrollbar present from the first paint (so the appearance
     * of the SPA's scrollbar can't cause a horizontal width reflow that shifts
     * the admin menu), and the app container gets the admin background so there
     * is no flash before the bundle's styles apply. Scoped to the DFS SPA
     * screens; other admin pages are untouched.
     *
     * @return void
     */
    public function stabilize_admin_paint(): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (! $screen) {
            return;
        }

        // Apply on every Domain For Sale admin screen (the React SPA pages plus
        // the classic Help page) — i.e. the top-level page and any of its
        // submenus — so the gutter/background guard is consistent across the menu.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reads the current admin screen slug to decide what to enqueue; read-only, changes no state.
        $page    = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        $is_dfs  = $this->is_dfs_admin_page($screen->id)
            || $screen->id === 'toplevel_page_domain-for-sale'
            || strpos((string) $screen->id, 'page_domain-for-sale') !== false
            || strpos($page, 'domain-for-sale') === 0
            || $page === 'dfs-help';

        if (! $is_dfs) {
            return;
        }

        // Apply the user's saved theme before the first paint so the pre-React
        // skeleton renders with the correct CSS-variable colour set. Mirrors
        // ThemeProvider: storageKey='dfs-theme', defaultTheme='light'.
        echo '<script>(function(){'
            . 'try{'
            . 'var t=localStorage.getItem("dfs-theme");'
            . 'var d=t==="dark"||(t==="system"&&window.matchMedia("(prefers-color-scheme:dark)").matches);'
            . 'document.documentElement.classList.toggle("dark",d);'
            . 'document.documentElement.classList.toggle("light",!d);'
            . '}catch(e){}'
            . '})()</script>';

        echo '<style id="dfs-admin-stabilize">'
            . 'html{scrollbar-gutter:stable;}'
            // Container background visible before React mounts.
            . '#domain_for_sale_offers{min-height:calc(100vh - 32px);background:#f3f5f9;}'
            . '.dark #domain_for_sale_offers{background:var(--background,#0c1116);}'
            // Shimmer animation for the pre-React loading skeleton.
            . '@keyframes dfs-psk-pulse{0%,100%{opacity:1}50%{opacity:.45}}'
            . '.dfs-psk{background-color:var(--muted,#e6e9f0);border-radius:4px;'
            . 'animation:dfs-psk-pulse 1.5s ease-in-out infinite;display:inline-block;}'
            . '</style>';
    }

    /**
     * Remove all admin notice hooks on DFS SPA screens so third-party
     * banners, opt-in prompts, and promo notices don't render over the app.
     *
     * @return void
     */
    public function suppress_admin_notices(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reads the current admin screen slug; read-only, changes no state.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        $is_dfs = strpos($page, 'domain-for-sale') === 0 || $page === 'dfs-help';

        if (! $is_dfs) {
            return;
        }

        remove_all_actions('admin_notices');
        remove_all_actions('all_admin_notices');
        remove_all_actions('user_admin_notices');
    }

    /**
     * Whether the current admin screen is the DFS React SPA (the top-level
     * page or the classic settings slug that hosts the same app).
     *
     * @param string $hook Current admin page hook.
     * @return bool
     */
    public function is_dfs_admin_page($hook): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reads the current admin screen slug; read-only, changes no state.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        return $hook === 'toplevel_page_domain-for-sale'
            || $page === 'domain-for-sale-settings'
            || $page === 'dfs-help';
    }

    /**
     * Enqueue the React bundle and inject the SPA's runtime config/strings.
     *
     * @param string $hook Current admin page hook.
     * @return void
     */
    public function enqueue($hook): void
    {
        if (! $this->is_dfs_admin_page($hook)) {
            return;
        }

        // Print the SPA's runtime config + string globals independently of the
        // React bundle handle. Hooking them to the bundle (via
        // wp_add_inline_script) only prints when that handle is enqueued; the
        // dev environment loads main.jsx through Vite instead, so the handle is
        // absent and the globals would never reach the page. Printing on
        // admin_print_scripts keeps them available in both production and dev.
        add_action('admin_print_scripts', function () {
            wp_print_inline_script_tag( $this->inline_data() );
        });

        // Needed by the React editor's media (image) fields.
        wp_enqueue_media();

        // Thickbox for the Help page's recommended plugin detail modals.
        add_thickbox();

        $base_url  = DOMAIN_FOR_SALE_URL . '/src/Admin/assets/js/';
        $base_path = DOMAIN_FOR_SALE_DIR_PATH . 'src/Admin/assets/js/';
        $css_file  = $base_path . self::HANDLE . '.css';
        $js_file   = $base_path . self::HANDLE . '.js';

        // Styles in <head> so they apply before first paint (no flicker once the
        // footer JS runs).
        wp_enqueue_style(
            self::HANDLE,
            $base_url . self::HANDLE . '.css',
            [],
            file_exists($css_file) ? filemtime($css_file) : DOMAIN_FOR_SALE_VERSION
        );

        wp_enqueue_script(
            self::HANDLE,
            $base_url . self::HANDLE . '.js',
            ['wp-i18n'],
            file_exists($js_file) ? filemtime($js_file) : DOMAIN_FOR_SALE_VERSION,
            true
        );

        // JS translations for the React admin bundle.
        wp_set_script_translations(self::HANDLE, 'domain-for-sale', DOMAIN_FOR_SALE_DIR_PATH . 'languages');
    }

    /**
     * Build the JS that assigns the SPA's `window.*` config and string globals.
     *
     * @return string
     */
    private function inline_data(): string
    {
        $options = get_option('dfs-opt');
        $options = is_array($options) ? $options : [];

        $rest_url = esc_url_raw(rest_url('domain-for-sale/v1'));
        $nonce    = wp_create_nonce('wp_rest');
        $ajax_url = admin_url('admin-ajax.php');
        $version  = DOMAIN_FOR_SALE_VERSION;

        // REST credentials shared verbatim by every config global; defined once
        // and merged into each so the same key/value pair isn't repeated.
        $rest_config = [
            'restUrl' => $rest_url,
            'nonce'   => $nonce,
        ];

        $price_currency = isset($options['price_currency']) ? $options['price_currency'] : 'usd';

        // Both flags are hard-coded off, not read from `dfs-opt`.
        //
        // The Offers panel gates two controls on them: the verification badge
        // and its "resend" link on `email_verification`, and the "Invite to Buy
        // via Escrow" button on `enable_escrow_payment` (with `escrow_api_key`
        // choosing between the button and a "configure your payment settings"
        // link). Both features ship with Pro and neither has a handler in this
        // build — `handle_resend_verification` and `send_congrats_email` are not
        // registered — so anything the panel drew from these values was a
        // control that could only fail, or an invitation to configure a screen
        // that is itself an upgrade placeholder.
        //
        // Reading the stored options would have surfaced exactly that on the
        // sites most likely to be confused by it: one that ran Pro and went
        // back to Free still has the switch and the key sitting in `dfs-opt`.
        //
        // `escrow_api_key` reports whether a key exists, never the key — it
        // authorizes real transactions against the seller's Escrow account and
        // these globals are printed into HTML. Pinned false alongside the rest.
        $email_verification    = '0';
        $enable_escrow_payment = '0';
        $escrow_api_key        = false;

        // Offers strings carry one runtime flag (escrow toggle) alongside the
        // centralized copy, so the SPA can read it from the same global.
        $offers_strings = Strings::offers();
        $offers_strings['enable_escrow_payment'] = $enable_escrow_payment;

        // Offers config (was window.domainForSaleOffers).
        $offers = $rest_config + [
            'email_verification'    => $email_verification,
            'price_currency'        => $price_currency,
            'dirUrl'                => DOMAIN_FOR_SALE_DIR_URL,
            'ajaxurl'               => $ajax_url,
            'escrow_api_key'        => $escrow_api_key,
            'enable_escrow_payment' => $enable_escrow_payment,
            'settings_url'          => admin_url('admin.php?page=domain-for-sale') . '#/settings?section=payments',
            'version'               => $version,
        ];

        // Import/Export config (was window.domainForSaleImportExport). Now REST
        // based: restUrl + nonce replace the admin-ajax endpoint. ajaxUrl is
        // retained for backward compatibility.
        // The bundled sample file has carried more than one name and more than
        // one capitalisation. The Import screen used to build this URL from a
        // hard-coded lowercase name, which resolves on a case-insensitive
        // filesystem and 404s on the Linux host the site actually runs on — so
        // the real filename on disk is resolved here and handed to the SPA.
        $sample_path = \ThemeAtelier\DomainForSale\Admin\Rest\ImportExport::sample_path('domains');
        $sample_url  = '' !== $sample_path
            ? DOMAIN_FOR_SALE_DIR_URL . 'src/Admin/assets/' . rawurlencode(basename($sample_path))
            : '';

        $import_export = $rest_config + [
            'dirUrl'        => DOMAIN_FOR_SALE_DIR_URL,
            'ajaxUrl'       => $ajax_url,
            'sampleUrl'     => $sample_url,
        ];

        // Free vs Pro gate consumed by the React SPA (lib/pro.js). The Free
        // build is always isPro:false; Pro-only fields/pages read this to render
        // locked controls and upgrade teasers.
        $pro = [
            'isPro'      => false,
            'upgradeUrl' => 'https://wpdomainforsale.com/pricing/?ref=1',
        ];

        $current_user = wp_get_current_user();
        $user_name    = ! empty($current_user->first_name)
            ? $current_user->first_name
            : (! empty($current_user->display_name) ? $current_user->display_name : $current_user->user_login);

        $help = [
            'version'  => $version,
            'dirUrl'   => DOMAIN_FOR_SALE_DIR_URL,
            'demoUrl'  => DOMAIN_FOR_SALE_DEMO_URL,
            'userName' => $user_name,
        ];

        // The settings sidebar, fields stripped — see SettingsRest::nav_tree().
        // Inlined so the settings screen can draw its nav on the first paint
        // instead of holding the whole screen behind GET /settings.
        $settings_nav = \ThemeAtelier\DomainForSale\Admin\Rest\SettingsRest::nav_tree();

        $globals = [
            'dfsSettingsNav'                  => $settings_nav,
            // One currency list for the admin app too (Includes\Currency): its own
            // map printed "$" for anything but EUR, GBP and AUD.
            'dfsCurrencies'                   => [
                'symbols' => Currency::symbols(),
                'escrow'  => Currency::escrow_codes(),
            ],
            'domainForSaleOffers'             => $offers,
            'domainForSaleImportExport'       => $import_export,
            'domainForSaleString'             => Strings::tools(),
            'domainForSaleOffersString'       => $offers_strings,
            'dfsPro'                          => $pro,
            'domainForSaleHelp'               => $help,
            // The one-time "setup tips by email" card.
            'dfsSignup'                       => $rest_config + SignupRest::config(),
        ];

        $js = '';
        foreach ($globals as $name => $data) {
            $js .= 'window.' . $name . ' = ' . wp_json_encode($data) . ';';
        }

        return $js;
    }

    /**
     * Return the HTML for the pre-React loading skeleton that is rendered
     * inside #domain_for_sale_offers before the JS bundle loads. React
     * replaces this entirely on mount — it is purely a visual placeholder to
     * eliminate the blank-screen flash.
     *
     * Uses CSS variables defined in index.css (:root / .dark) so it
     * automatically matches the active colour mode (the anti-FOUC script in
     * stabilize_admin_paint() has already toggled .dark on <html> by this
     * point). Shimmer bars use the .dfs-psk class injected by the same method.
     *
     * @return string HTML string (not escaped — trusted static markup only).
     */
    public static function pre_react_html(): string
    {
        $version   = defined('DOMAIN_FOR_SALE_VERSION') ? esc_html(DOMAIN_FOR_SALE_VERSION) : '';
        $ver_badge = $version
            ? '<span style="font-size:.75rem;font-weight:500;color:var(--primary,#0061aa);'
              . 'background:rgba(0,97,170,.1);padding:.125rem .5rem;border-radius:999px;flex-shrink:0;">'
              . 'v' . $version . '</span>'
            : '';

        // Only render the header bar — the one element shared by every page.
        // The content area is left empty (background already set by CSS) so
        // there is no layout mismatch when React mounts a page that has a
        // completely different structure (Dashboard, Help, Offers, etc.).
        // Each React page component renders its own skeleton if it needs one.
        return
        '<div style="display:flex;flex-direction:column;flex:1;min-width:0;background:#f3f5f9;"
               class="dark:bg-background">'

        . '<header class="dfs-app-header"
                  style="display:flex;height:64px;flex-shrink:0;align-items:center;gap:12px;padding:0 24px;">'

          . '<div style="display:flex;flex:1;min-width:0;align-items:center;gap:8px;">'
            . '<span style="font-size:1rem;font-weight:600;color:var(--foreground,#0a0a0a);white-space:nowrap;">'
            . 'Domain For Sale</span>'
            . $ver_badge
          . '</div>'

          . '<div class="hidden md:flex" style="align-items:center;flex:none;gap:0;">'
            . '<span class="dfs-psk" style="height:12px;width:64px;margin:0 12px;"></span>'
            . '<span class="dfs-psk" style="height:12px;width:56px;margin:0 12px;"></span>'
            . '<span class="dfs-psk" style="height:12px;width:52px;margin:0 12px;"></span>'
            . '<span class="dfs-psk" style="height:12px;width:88px;margin:0 12px;"></span>'
            . '<span class="dfs-psk" style="height:12px;width:60px;margin:0 12px;"></span>'
          . '</div>'

          . '<div style="display:flex;flex:1;align-items:center;justify-content:flex-end;gap:8px;">'
            . '<span class="dfs-psk" style="width:32px;height:32px;border-radius:6px;flex-shrink:0;"></span>'
          . '</div>'
        . '</header>'

        . '<main style="flex:1;"></main>'
        . '</div>';
    }
}
