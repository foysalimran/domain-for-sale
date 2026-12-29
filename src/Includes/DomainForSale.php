<?php

/**
 * The file of the DomainForSale class.
 *
 * @link       https://themeatelier.net
 * @since      1.0.0
 *
 * @package DomainForSale
 */

namespace ThemeAtelier\DomainForSale\Includes;

use ThemeAtelier\DomainForSale\Admin\GutenbergBlock\Gutenberg_Block_Init;
use ThemeAtelier\DomainForSale\Includes\Import_Export;
use ThemeAtelier\DomainForSale\Includes\Loader;
use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;
use ThemeAtelier\DomainForSale\Admin\Admin;
use ThemeAtelier\DomainForSale\Frontend\Frontend;
use ThemeAtelier\DomainForSale\Frontend\Helpers\ThemeSupport;
use ThemeAtelier\DomainForSale\Admin\ElementorAddons\Element_Shortcode_Addons;

// don't call the file directly.
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The main class of the plugin.
 *
 * Handle all the class and methods of the plugin.
 *
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */
class DomainForSale
{
    /**
     * Plugin version
     *
     * @since    1.0.0
     * @access   protected
     * @var string
     */
    protected $version;

    /**
     * Plugin slug
     *
     * @since    1.0.0
     * @access   protected
     * @var string
     */
    protected $plugin_slug;

    /**
     * Main Loader.
     *
     * The loader that's responsible for maintaining and registering all hooks that empowers
     * the plugin.
     *
     * @since    1.0.0
     * @access   protected
     * @var object
     */
    protected $loader;
    /**
     * Constructor for the DomainForSale class.
     *
     * Sets up all the appropriate hooks and actions within the plugin.
     */
    public function __construct()
    {
        $this->load_dependencies();
        $this->define_admin_hooks();
        $this->define_public_hooks();
        $this->define_common_hooks();
        add_action('activated_plugin', [$this, 'domain_for_sale_redirect_to']);

        /**
         * Elementor Shortcode Widgets
         */
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        if ((is_plugin_active('elementor/elementor.php') || is_plugin_active_for_network('elementor/elementor.php'))) {
            new Element_Shortcode_Addons();
        }

        new Gutenberg_Block_Init();
    }

    /**
     * Redirect after active
     *
     * @param string $plugin The plugin help page.
     */
    public function domain_for_sale_redirect_to($plugin)
    {
        if (DOMAIN_FOR_SALE_BASENAME === $plugin && ! (defined('DOING_AJAX') && DOING_AJAX) && (! (defined('WP_CLI') && WP_CLI))) {
            wp_safe_redirect(admin_url('admin.php?page=domain-for-sale#/domains'));
            exit();
        }
    }

    /**
     * Run the loader to execute all of the hooks with WordPress.
     *
     * @since    1.0.0
     */
    public function run()
    {
        $this->loader->run();
    }

    /**
     * The slug of the plugin used to uniquely identify it within the context of
     * WordPress and to define internationalization functionality.
     *
     * @since     1.0.0
     * @return    string    The name of the plugin.
     */
    public function get_plugin_slug()
    {
        return $this->plugin_slug;
    }

    /**
     * Retrieve the version number of the plugin.
     *
     * @since     1.0.0
     * @return    string    The version number of the plugin.
     */
    public function get_version()
    {
        return $this->version;
    }

    /**
     * Load the required dependencies for this plugin.
     *
     * Include the following files that make up the plugin:
     *
     * - Loader. Orchestrates the hooks of the plugin.
     * - Teamproi18n. Defines internationalization functionality.
     * - Admin. Defines all hooks for the admin area.
     * - Frontend. Defines all hooks for the public side of the site.
     *
     * Create an instance of the loader which will be used to register the hooks
     * with WordPress.
     *
     * @since    1.0.0
     * @access   private
     */
    private function load_dependencies()
    {
        /**
         * The class responsible for orchestrating the actions and filters of the
         * core plugin.
         */
        $this->loader = new Loader();
    }

    /**
     * Register all of the hooks related to the public-facing functionality
     * of the plugin.
     *
     * @since    1.0.0
     * @access   private
     */
    private function define_public_hooks()
    {
        $plugin_public = new Frontend();
        $plugin_helpers = new Helpers();
        $theme_support = new ThemeSupport();
        $this->loader->add_action('wp_loaded', $plugin_helpers, 'register_all_scripts');
        $this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_styles');
        $this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_scripts');
        $this->loader->add_shortcode('dfs_contact_form', $plugin_public, 'dfs_shortcode');

        $this->loader->add_action('wp_loaded', $theme_support, 'theme_support');

        // Product / Offer structured data — on the single pages and on every
        // page that lists domains — ships with the pro plugin. Nothing is
        // registered here, so this build describes neither, and a site running
        // both is marked up once rather than twice.
        add_filter('template_include', [$this, 'dfs_load_single_domain_template'], 99);
    }

    public function dfs_load_single_domain_template($template)
    {
        if (is_singular('dfs_template')) {
            $plugin_template = Helpers::dfs_locate_template('single-dfs_template.php');
            if (file_exists($plugin_template)) {
                return $plugin_template;
            }
        }

        // A domain's own URL — the default landing page every domain gets
        // without a bespoke `dfs_template` pointed at it.
        if (is_singular(DomainModel::POST_TYPE)) {
            $domain_template = DOMAIN_FOR_SALE_DIR_PATH . 'src/Frontend/Templates/single-dfs_domain.php';
            if (file_exists($domain_template)) {
                return $domain_template;
            }
        }

        // Domain Listing single view (used by the admin preview iframe) — render
        // the listing layout instead of the theme's default single template.
        if (is_singular('domain_listing')) {
            $listing_template = DOMAIN_FOR_SALE_DIR_PATH . 'src/Frontend/Templates/single-domain_listing.php';
            if (file_exists($listing_template)) {
                return $listing_template;
            }
        }

        // Domains archive — the whole catalogue, rendered as a listing. Same
        // deference to a theme's own template as the category archive below.
        if (is_post_type_archive(DomainModel::POST_TYPE)) {
            if (! locate_template(array('archive-' . DomainModel::POST_TYPE . '.php'))) {
                $domains_archive = DOMAIN_FOR_SALE_DIR_PATH . 'src/Frontend/Templates/archive-domains.php';
                if (file_exists($domains_archive)) {
                    return $domains_archive;
                }
            }
        }

        // Category archive — the domains filed under one category, rendered as
        // a listing. A theme that ships its own taxonomy template is left alone:
        // WordPress already resolved it into $template, and overriding that
        // would make the plugin's version unbeatable rather than the default.
        if (is_tax(DomainModel::TAXONOMY)) {
            $term  = get_queried_object();
            $theme = locate_template(
                array(
                    'taxonomy-' . DomainModel::TAXONOMY . '-' . ($term instanceof \WP_Term ? $term->slug : '') . '.php',
                    'taxonomy-' . DomainModel::TAXONOMY . '.php',
                )
            );

            if (! $theme) {
                $archive_template = DOMAIN_FOR_SALE_DIR_PATH . 'src/Frontend/Templates/taxonomy-domain_category.php';
                if (file_exists($archive_template)) {
                    return $archive_template;
                }
            }
        }

        return $template;
    }

    /**
     * Register hooks shared across the admin and public contexts.
     *
     * @since    1.0.0
     * @access   private
     */
    private function define_common_hooks()
    {
        // Analytics: schema check, tracking endpoint, aggregation and
        // retention jobs, WP-CLI. See Includes/Analytics.
        \ThemeAtelier\DomainForSale\Includes\Analytics\Analytics::boot();

        // Carry domain records onto the post type name they are registered
        // under now. On both sides of the site, not just in the admin: the
        // rows back the public single-domain page and its permalink too.
        // Priority 20 puts it after the registrations at the default, so the
        // rewrite flush it triggers rebuilds from the current post types.
        add_action('init', ['\ThemeAtelier\DomainForSale\Admin\Migrations\DomainPostTypeRename', 'maybe_run'], 20);

        // Finish the 3.6.0 domain split if it has not finished yet. Hooked here
        // rather than only from update-3.6.0.php because the updater includes
        // that file exactly once and records the new version in the same
        // request: anything that stopped the migration completing — a fatal
        // elsewhere, a request that never reached `init`, one failed row — left
        // the site marked as upgraded with its templates never split, and
        // nothing would ever try again. The call is guarded by the migration
        // flag, so on a migrated site it costs one cached option read.
        //
        // Priority 99 puts it after the post type and taxonomy registrations at
        // the default priority; the passes write terms, which are rejected
        // outright before `domain_category` is registered.
        add_action('init', ['\ThemeAtelier\DomainForSale\Admin\Migrations\Migration_3_6_0', 'maybe_run'], 99);

        // 3.10.1: the form error text older versions saved still named a
        // placeholder address (info@yourdomain.com). One option read once done.
        add_action('init', ['\ThemeAtelier\DomainForSale\Admin\Migrations\StoredErrorText', 'maybe_run'], 30);

        // Template rules kept for Pro (by category or domain) are not applied
        // here; say so on the plugin's screens.
        add_action('current_screen', ['\ThemeAtelier\DomainForSale\Admin\TemplateRulesNotice', 'on_screen']);

        // A failed offer email or database write is recorded at submission
        // (the buyer is still told the offer arrived); tell the seller.
        add_action('current_screen', ['\ThemeAtelier\DomainForSale\Includes\NotificationHealth', 'on_screen']);
        add_action('admin_post_' . \ThemeAtelier\DomainForSale\Includes\NotificationHealth::DISMISS, ['\ThemeAtelier\DomainForSale\Includes\NotificationHealth', 'dismiss']);

        // Hostname mapping: lets a hostname the seller owns be pointed directly
        // at a dfs_domain (or dfs_template) post, so visiting it serves that
        // post's page with the mapped domain in the address bar — no redirect.
        // See HostnameMapping for the table, CRUD and the routing itself.
        add_action('init', ['\ThemeAtelier\DomainForSale\Includes\HostnameMapping', 'maybe_create_table'], 5);
        // Priority 999: after every other parse_request handler (including
        // dfs_route_domain_slug()), so a mapped hostname always wins regardless
        // of what path or slug was requested.
        add_action('parse_request', ['\ThemeAtelier\DomainForSale\Includes\HostnameMapping', 'route_request'], 999);
        add_filter('redirect_canonical', ['\ThemeAtelier\DomainForSale\Includes\HostnameMapping', 'bypass_canonical_redirect'], 10, 2);
        add_filter('get_canonical_url', ['\ThemeAtelier\DomainForSale\Includes\HostnameMapping', 'filter_canonical_url'], 10, 2);
        add_filter('wpseo_canonical', ['\ThemeAtelier\DomainForSale\Includes\HostnameMapping', 'filter_seo_canonical']);
        add_filter('rank_math/frontend/canonical', ['\ThemeAtelier\DomainForSale\Includes\HostnameMapping', 'filter_seo_canonical']);
        // Fallback for hosts that will not serve /wp-admin/ on a mapped
        // hostname: core reads this filter in send_origin_headers() at the top
        // of admin-ajax.php, so a form that had to post back to the primary
        // domain is still answered instead of being blocked as cross-origin.
        add_filter('allowed_http_origins', ['\\ThemeAtelier\\DomainForSale\\Includes\\HostnameMapping', 'filter_allowed_origins']);
    }

    /**
     * Register all of the hooks related to the admin dashboard functionality
     * of the plugin.
     *
     * @since    1.0.0
     * @access   private
     */
    private function define_admin_hooks()
    {
        $plugin_admin = new Admin($this->get_plugin_slug(), $this->get_version());
        $plugin_helpers = new Helpers();
        $this->loader->add_action('wp_loaded', $plugin_helpers, 'register_all_scripts');
       $this->loader->add_action('admin_enqueue_scripts', $plugin_admin, 'enqueue_styles');
    }
}
