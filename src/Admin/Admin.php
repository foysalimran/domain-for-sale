<?php

/**
 * The admin-facing functionality of the plugin.
 *
 * @link       https://themeatelier.net
 * @since      1.0.0
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/src/Admin
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin;

if (! defined('ABSPATH')) {
    exit; // Direct access is not allowed.
}

use ThemeAtelier\DomainForSale\Admin\DBUpdates;
use ThemeAtelier\DomainForSale\Admin\HelpPage\Help;
use ThemeAtelier\DomainForSale\Admin\Views\DomainForSaleMetaboxes;
use ThemeAtelier\DomainForSale\Admin\Views\DomainForSaleSettings;
use ThemeAtelier\DomainForSale\Admin\ReviewNotice\ReviewNotice;
use ThemeAtelier\DomainForSale\Admin\ReviewNotice\ThemeAtelier_Offer_Banner;
use ThemeAtelier\DomainForSale\Admin\Views\ListingMetabox;
use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;
use ThemeAtelier\DomainForSale\Includes\DomainModel;
use ThemeAtelier\DomainForSale\Admin\Views\Metabox\DomainOptions;
use ThemeAtelier\DomainForSale\Includes\DomainResolver;
use ThemeAtelier\DomainForSale\Includes\ListingModel;
// React admin SPA infrastructure (single bundle loader + REST controllers).
use ThemeAtelier\DomainForSale\Admin\Assets;
use ThemeAtelier\DomainForSale\Admin\Rest\SettingsRest;
use ThemeAtelier\DomainForSale\Admin\Rest\PostsRest;
use ThemeAtelier\DomainForSale\Admin\Rest\Dashboard as DashboardRest;
use ThemeAtelier\DomainForSale\Admin\Rest\Offers as OffersRest;
use ThemeAtelier\DomainForSale\Admin\Rest\ImportExport as ImportExportRest;
use ThemeAtelier\DomainForSale\Admin\Rest\Categories as CategoriesRest;
use ThemeAtelier\DomainForSale\Admin\Rest\HostnameMappings as HostnameMappingsRest;
use ThemeAtelier\DomainForSale\Admin\Rest\SignupRest;

/**
 * The admin class
 */
class Admin
{
  /**
   * Set once every listing's retired `buyer_filters` list has been converted
   * into the per-filter switches that replaced it.
   *
   * @var string
   */
  const BUYER_FILTERS_MIGRATED = 'dfs_buyer_filters_migrated';

  /** Set once the brand colours have been folded into the `brand_colors` group. */
  const BRAND_COLORS_MIGRATED = 'dfs_brand_colors_migrated';

  /**
   * The "Upgrade to Pro!" submenu's destination.
   *
   * Named once because three places have to agree on it: the submenu it
   * registers, the order that menu is sorted into, and the script that opens
   * it in a new tab — a slug that is a URL is matched by its exact string.
   *
   * @var string
   */
  const UPGRADE_URL = 'https://wpdomainforsale.com/pricing/?utm_source=domain_for_sale_plugin&utm_medium=submenu_page&utm_campaign=regular';

  /** The same destination without its query string — see upgrade_menu_target(). */
  const UPGRADE_BASE = 'https://wpdomainforsale.com/pricing/';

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
   * The version of this plugin.
   *
   * @since    1.0.0
   * @access   private
   * @var      string    $version    The current version of this plugin.
   */
  private $version;

  /**
   * The class constructor.
   *
   * @param string $plugin_slug The slug of the plugin.
   * @param string $version Current version of the plugin.
   */
  function __construct($plugin_slug, $version)
  {
    $this->plugin_slug = $plugin_slug;
    $this->version     = $version;
    $this->min         = Helpers::asset_suffix();
    add_action('save_post', [$this, 'dfs_exclusive_replace_theme_template'], 20, 3);
    add_action('admin_menu', array($this, 'domain_for_sale_support_submenu'));
    add_action('admin_menu', array($this, 'reorder_dfs_submenu'), 999);
    add_filter('submenu_file', array($this, 'highlight_dashboard_submenu'));
    add_action('after_setup_theme', array($this, 'initialize_metabox_configs'));
    add_action('after_setup_theme', array($this, 'listing_metabox_configs'));
    // Send the classic post/list/settings screens into the React SPA so the
    // legacy framework metabox UI is never shown (it has been replaced).
    add_action('admin_init', array($this, 'redirect_classic_screens_to_spa'));
    add_action('init', [$this, 'register_domain_for_sale_post_type']);
    add_action('init', [$this, 'register_domain_post_type']);
    // A domain's pretty URL shares its slug prefix with `dfs_template`'s
    // (both default to /domain/) rather than having a rewrite rule of its
    // own — see register_domain_post_type()'s docblock for why. These two
    // hooks are what make that sharing actually work.
    add_filter('post_type_link', [$this, 'dfs_domain_post_type_link'], 10, 2);
    add_action('parse_request', [$this, 'dfs_route_domain_slug']);
    // The domains archive. Its rule is registered by hand for the same
    // reason the single URL is built by hand — the type has no permastruct
    // to hang an archive off. See dfs_register_domain_archive_rules().
    add_action('init', [$this, 'dfs_register_domain_archive_rules'], 11);
    add_filter('post_type_archive_link', [$this, 'dfs_domain_archive_link'], 10, 2);
    add_action('init', [$this, 'register_domain_listing_post_type']);
    add_action('init', [$this, 'register_domain_category_taxonomy']);
    // Rewrite rules for the domain/listing post types must be refreshed whenever
    // the permalink structure or the custom single-domain slug changes; otherwise
    // the pretty single URLs 404. Flush once (lazily) when that signature changes
    // instead of on every request, and immediately when permalinks are saved.
    add_action('init', [$this, 'dfs_maybe_flush_rewrite_rules'], 99);
    add_action('permalink_structure_changed', [$this, 'dfs_flush_rewrite_rules']);


    add_action('add_meta_boxes', [$this, 'sp_lc_add_meta_box']);

    Help::instance();
    new ReviewNotice();
    new DBUpdates();

    // React admin SPA: one asset loader + the REST controllers the SPA reads.
    // These replace the legacy AJAX Dashboard/Offers/ImportExport controllers
    // intentionally not registered in the Free build.
    new Assets();
    new SettingsRest();
    new PostsRest();
    new DashboardRest();
    new OffersRest();
    new ImportExportRest();
    new CategoriesRest();
    new HostnameMappingsRest();
    // The one-time "setup tips by email" card on the plugin's own screens.
    new SignupRest();

    if (! defined('THEMEATELIER_OFFER_BANNER_LOADED')) {
      define('THEMEATELIER_OFFER_BANNER_LOADED', true);
      ThemeAtelier_Offer_Banner::instance();
    }

    $active_plugins = get_option('active_plugins');
    foreach ($active_plugins as $active_plugin) {
      $_temp = strpos($active_plugin, 'domain-for-sale.php');
      if (false != $_temp) {
        add_filter('plugin_action_links_' . $active_plugin, array($this, 'domain_for_sale_plugin_action_links'));
        add_filter('plugin_row_meta', array($this, 'after_domain_for_sale_row_meta'), 10, 4);
      }
    }

    add_action('admin_menu', array($this, 'register_category_submenu'), 100);
    // admin_footer, not admin_enqueue_scripts: the script below tags the
    // Categories <li> by querying #adminmenu, which does not exist yet when
    // scripts are enqueued in <head>. Hooked there it always found null, so the
    // item was never tagged and the rules that nest it under Domains — and hide
    // it everywhere else — never applied to anything.
    add_action('admin_footer', array($this, 'category_submenu_assets'));
    // Same reason as the line above: the link is only in the DOM once
    // #adminmenu has been printed.
    add_action('admin_footer', array($this, 'upgrade_menu_target'));
    add_filter('admin_body_class', array($this, 'domains_context_body_class'));
    add_filter('parent_file', array($this, 'category_menu_parent'));
    add_filter('submenu_file', array($this, 'category_menu_submenu'));
    add_action('init', [$this, 'dfs_migrate_buyer_filters'], 100);
    add_action('init', [$this, 'dfs_migrate_brand_colors'], 100);
    add_filter('parent_file', array($this, 'domain_for_sale_highlight_menu'));
    add_filter('submenu_file', array($this, 'domain_for_sale_submenu_highlight'));

    // Pre-paint fix for the admin submenu active state. Several submenu items
    // share the same `?page=` slug and differ only by URL hash (Offers/Tools/
    // Settings/Domains under domain-for-sale; the Help tabs under dfs-help), and
    // the hash never reaches the server — so WP highlights the wrong item until
    // JS corrects it, which flickers. This runs synchronously right after the
    // menu markup (before first paint) so the correct item is active instantly.
    add_action('adminmenu', array($this, 'print_admin_menu_highlight_fix'));

    add_filter('admin_footer_text', array($this, 'domain_for_sale_admin_footer'), 1, 2);
  }
  /**
   * Logo Meta Box
   *
   * @return void
   */
  public function sp_lc_add_meta_box()
  {

    remove_meta_box('postcustom', 'dfs_template', 'normal');
  }
  /**
   * Redirect the classic WordPress post/list/settings screens into the React
   * SPA. The classic metabox UI (legacy options framework) has been replaced by
   * the SPA editors, so direct hits on those screens are bounced to the matching
   * SPA route. SPA-internal navigation is handled client-side and never reaches
   * this hook.
   *
   * @return void
   */
  public function redirect_classic_screens_to_spa()
  {
    if (defined('DOING_AJAX') && DOING_AJAX) {
      return;
    }

    $spa = admin_url('admin.php?page=domain-for-sale');

    // Read-only admin routing redirects (no state change), so no nonce is
    // required for these GET reads.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $page    = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $classic = isset($_GET['classic']) ? sanitize_key(wp_unslash($_GET['classic'])) : '';

    // Settings → SPA #/settings (unless explicitly viewing the classic page).
    if ($page === 'domain-for-sale-settings' && empty($classic)) {
      wp_safe_redirect($spa . '#/settings');
      exit;
    }

    $route_map = array(
      'dfs_template'         => 'domains',
      DomainModel::POST_TYPE => 'domain-records',
      'domain_listing'       => 'listings',
    );

    global $pagenow;

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $post_type = isset($_GET['post_type']) ? sanitize_key(wp_unslash($_GET['post_type'])) : '';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $action    = isset($_GET['action']) ? sanitize_key(wp_unslash($_GET['action'])) : '';

    // CPT list screens → SPA list routes.
    if ($pagenow === 'edit.php' && isset($route_map[$post_type])) {
      wp_safe_redirect($spa . '#/' . $route_map[$post_type]);
      exit;
    }

    // Domain categories → SPA. The taxonomy keeps show_ui on so the native
    // screen still exists for anything linking straight to it, but the
    // plugin's own menu leads into React like every other screen.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $taxonomy = isset($_GET['taxonomy']) ? sanitize_key(wp_unslash($_GET['taxonomy'])) : '';
    if ($pagenow === 'edit-tags.php' && $taxonomy === DomainModel::TAXONOMY && empty($classic)) {
      wp_safe_redirect($spa . '#/domain-categories');
      exit;
    }

    // Add New → SPA "new" editor.
    if ($pagenow === 'post-new.php' && isset($route_map[$post_type])) {
      wp_safe_redirect($spa . '#/' . $route_map[$post_type] . '/new');
      exit;
    }

    // Edit existing → SPA editor (only the edit action; leave trash/etc. alone).
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ($pagenow === 'post.php' && isset($_GET['post']) && ($action === '' || $action === 'edit')) {
      // phpcs:ignore WordPress.Security.NonceVerification.Recommended
      $pid   = (int) $_GET['post'];
      $ptype = get_post_type($pid);
      if (isset($route_map[$ptype])) {
        wp_safe_redirect($spa . '#/' . $route_map[$ptype] . '/' . $pid);
        exit;
      }
    }
  }

  public function initialize_metabox_configs()
  {
    // The domain record's own editor, introduced with the domain/template
    // split. Its own schema prefix, so the legacy template schema is
    // untouched and an unmigrated site keeps editing what it always did.
    DomainOptions::options(DomainModel::DOMAIN_OPTIONS_KEY);
    DomainForSaleMetaboxes::layout_metabox('dfs_layouts');
    DomainForSaleMetaboxes::option_metabox('dfs_template_options');
    DomainForSaleMetaboxes::shortcode_metabox('dfs_shortcode');
    DomainForSaleMetaboxes::page_builders_metabox('dfs_page_builders_metabox');
    DomainForSaleMetaboxes::promotional_metabox('dfs_promotional_metabox');
    DomainForSaleSettings::settings('dfs-opt');
  }
  public function listing_metabox_configs()
  {
    ListingMetabox::layout_metabox('listing_layouts');
    ListingMetabox::option_metabox('listing_template_options');
    ListingMetabox::shortcode_metabox('listing_shortcode');
  }

  public function dfs_exclusive_replace_theme_template($post_id, $post, $update)
  {
    // ✅ Set your custom post type here
    $post_type = 'dfs_template';
    if ($post->post_type !== $post_type) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (wp_is_post_revision($post_id)) return;
    if (!post_type_exists('dfs_template')) return;
    if (!current_user_can('edit_post', $post_id)) return;
    // Get updated dfs_template_options from POST. The metabox save handler
    // that owns this nonce has already run earlier on the same save_post
    // chain and would have short-circuited the request if it failed; this is
    // read-only cross-post housekeeping reacting to that already-verified save.
    // phpcs:ignore WordPress.Security.NonceVerification.Missing
    if (!isset($_POST['dfs_template_options']) || !is_array($_POST['dfs_template_options'])) return;
    // Only ['dfs_apply_on'] is read, and only compared against a literal on
    // the next line — nothing here is stored, echoed or queried with.
    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared against a literal, never persisted or output.
    $new_data = wp_unslash($_POST['dfs_template_options']);
    if (!isset($new_data['dfs_apply_on']) || $new_data['dfs_apply_on'] !== 'replace_theme') return;
    // Find other posts with replace_theme selected
    $args = array(
      'post_type'      => $post_type,
      'post_status'    => 'any',
      'posts_per_page' => -1,
      'post__not_in'   => array($post_id),
      'meta_query'     => array(
        array(
          'key'     => 'dfs_template_options',
          'value'   => '"dfs_apply_on";s:13:"replace_theme"',
          'compare' => 'LIKE',
        ),
      ),
    );
    $query = new \WP_Query($args);
    if ($query->have_posts()) {
      foreach ($query->posts as $other_post) {
        $other_id = $other_post->ID;
        $options = get_post_meta($other_id, 'dfs_template_options', true);
        if (!is_array($options)) continue;
        // Only update if current value is replace_theme
        if (isset($options['dfs_apply_on']) && $options['dfs_apply_on'] === 'replace_theme') {
          $options['dfs_apply_on'] = 'shortcode';
          update_post_meta($other_id, 'dfs_template_options', $options);
        }
      }
    }
  }

  /**
   * Register the stylesheets for the public-facing side of the site.
   *
   * @since    1.0.0
   */
  public function enqueue_styles()
  {

    // Review notice CSS
    wp_enqueue_style('domain-for-sale-review-notice', DOMAIN_FOR_SALE_URL . '/src/Admin/ReviewNotice/assets/css/review-notice' . $this->min . '.css', array(), DOMAIN_FOR_SALE_VERSION, 'all');
  }

  public function domain_for_sale_support_submenu()
  {
    add_menu_page(
      esc_html__('Domain For Sale', 'domain-for-sale'),
      esc_html__('Domain For Sale', 'domain-for-sale'),
      'manage_options', // More permissive for testing
      'domain-for-sale',
      [$this, 'render_react_app'],
      'dashicons-admin-site',
      65
    );
    // Dashboard — replaces the WordPress auto-generated duplicate first submenu
    // item. Registered under the parent's own slug, so clicking "Domain For
    // Sale" lands here. This entry was previously labelled "Analytics", which
    // named neither the screen it opens nor anything the SPA routes to: there
    // is no /analytics route, and the slug resolves to the dashboard.
    add_submenu_page(
      'domain-for-sale',
      __('Dashboard', 'domain-for-sale'),
      __('Dashboard', 'domain-for-sale'),
      'manage_options',
      'domain-for-sale',
      [$this, 'render_react_app']
    );

    // Offers page
    add_submenu_page(
      'domain-for-sale',
      __('Offers', 'domain-for-sale'),
      __('Offers', 'domain-for-sale'),
      'manage_options',
      'domain-for-sale#/offers', // slug 1
      [$this, 'render_react_app']
    );

    add_submenu_page(
      'domain-for-sale',
      __('Domain Listings', 'domain-for-sale'),
      __('Domain Listing', 'domain-for-sale'),
      'manage_options',
      'edit.php?post_type=domain_listing'
    );

    // Transactions sits between Offers and Settings in the pro plugin, shown
    // only where Escrow.com checkout can run. Escrow ships with pro, so this
    // build never has one to register — the gap is deliberate, not an omission.

    add_submenu_page(
      'domain-for-sale',
      esc_html__('Settings', 'domain-for-sale'),
      esc_html__('Settings', 'domain-for-sale'),
      'manage_options', // More permissive for testing
      'domain-for-sale-settings',
      array($this, 'domain_for_sale_settings'),
    );
    // The Help page registers its "Get Help" submenu via the
    // dfs_recommended_page_menu action below (Help::instance()).
    do_action('dfs_recommended_page_menu');


    add_submenu_page(
      'domain-for-sale',
      __('👑 Upgrade to Pro!', 'domain-for-sale'),
      sprintf(
        '<span style="color:#FFCC4D;" class="domain-for-sale-text">%s</span>',
        __('👑 Upgrade to Pro!', 'domain-for-sale')
      ),
      'manage_options',
      self::UPGRADE_URL
    );
  }

  // Same callback for all
  public function render_react_app()
  {
    echo '<div id="domain_for_sale_offers">' . \ThemeAtelier\DomainForSale\Admin\Assets::pre_react_html() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre_react_html() returns trusted static markup with all dynamic values already escaped.
  }

  public function domain_for_sale_settings() {}

  public function reorder_dfs_submenu()
  {
    global $submenu;

    $key = 'domain-for-sale';
    if (empty($submenu[$key])) {
      return;
    }

    $desired_order = [
      // Dashboard first: it is the plugin's landing screen, and the slug
      // is the top-level menu's own, so clicking the parent lands here.
      'domain-for-sale',                      // Dashboard
      // Then Domains: a domain is the thing being sold, and a template is
      // one way of drawing it. Without an entry here the post type
      // registered last simply fell to the bottom of the menu.
      'edit.php?post_type=' . DomainModel::POST_TYPE, // Domains
      'edit-tags.php?taxonomy=' . DomainModel::TAXONOMY . '&post_type=' . DomainModel::POST_TYPE, // ↳ Categories
      // Domain Listings sits with the domains it lists rather than down
      // among the sales screens: it is a way of showing the catalogue,
      // which is the same job Domains and its categories do, and nothing
      // it does depends on an offer having been made.
      //
      // Below Categories rather than directly under Domains, so the
      // taxonomy stays attached to the post type it belongs to instead of
      // being pushed away from it.
      'edit.php?post_type=domain_listing',    // Domain Listings
      'edit.php?post_type=dfs_template',      // Templates (All Templates)
      'post-new.php?post_type=dfs_template',  // Add New Domain
      'domain-for-sale#/offers',              // Offers
      // 'domain-for-sale#/transactions' sits here in the pro plugin. This
      // build never registers it, and an absent slug is simply skipped.
      'domain-for-sale-settings',             // Settings
      'domain-for-sale#/help',                // Get Help
      // Free-only tail, after everything the pro menu ends on.
      self::UPGRADE_URL, // Upgrade to Pro
    ];

    // Index items by slug, keeping only the first occurrence per slug
    $indexed = [];
    foreach ($submenu[$key] as $item) {
      $slug = $item[2];
      if (!isset($indexed[$slug])) {
        $indexed[$slug] = $item;
      }
    }

    $sorted = [];
    foreach ($desired_order as $slug) {
      if (isset($indexed[$slug])) {
        $sorted[] = $indexed[$slug];
        unset($indexed[$slug]);
      }
    }

    // Append any items not explicitly ordered
    foreach ($indexed as $item) {
      $sorted[] = $item;
    }

    $submenu[$key] = $sorted;
  }

  public function highlight_dashboard_submenu($submenu_file)
  {
    if (isset($_GET['page']) && $_GET['page'] === 'domain-for-sale') { // phpcs:ignore WordPress.Security.NonceVerification
      return 'domain-for-sale';
    }
    return $submenu_file;
  }

  /**
   * Domain For Sale post type
   */
  public function register_domain_for_sale_post_type()
  {
    if (post_type_exists('dfs_template')) {
      return;
    }
    $options = get_option('dfs-opt');
    $single_domain_url_slug = !empty($options['single_domain_url_slug']) ? $options['single_domain_url_slug'] : 'domain';

    $capability =  Helpers::domain_for_sale_dashboard_capability();
    $show_ui =  current_user_can($capability) ? true : false;
    // Set the Domain For Sale post type labels.
    $labels = apply_filters(
      'domain_for_sale_post_type_labels',
      array(
        // `dfs_template` is a template — one way of drawing a domain — not a
        // domain. It kept the "Domains" label from before the 3.7.0 split gave
        // domains a post type of their own, which left the admin menu with two
        // adjacent items both called "Domains" and no way to tell which was
        // which. Renamed to match pro; the post type slug is untouched, so no
        // stored data or permalink moves.
        'name'               => esc_html__('Templates', 'domain-for-sale'),
        'singular_name'      => esc_html__('Template', 'domain-for-sale'),
        'menu_name'          => esc_html__('Domain For Sale', 'domain-for-sale'),
        'all_items'          => esc_html__('Templates', 'domain-for-sale'),
        'add_new'            => esc_html__('Add New Template', 'domain-for-sale'),
        'add_new_item'       => esc_html__('Add New Template', 'domain-for-sale'),
        'new_item'           => esc_html__('New', 'domain-for-sale'),
        'edit_item'          => esc_html__('Edit', 'domain-for-sale'),
        'view_item'          => esc_html__('View', 'domain-for-sale'),
        'search_items'       => esc_html__('Search', 'domain-for-sale'),
        'parent_item_colon'  => esc_html__('Parent ', 'domain-for-sale'),
        'not_found'          => esc_html__('No Template Found.', 'domain-for-sale'),
        'not_found_in_trash' => esc_html__('No Template Found in Trash.', 'domain-for-sale')
      )
    );
    $menu_icon      = 'dashicons-admin-site';
    $args      = apply_filters(
      'domain_for_sale_post_type_args',
      array(
        'label'               => esc_html__('DFS Template', 'domain-for-sale'),
        'description'         => esc_html__('DFS Template', 'domain-for-sale'),
        'public'              => false,
        'show_ui'             => $show_ui,
        'show_in_nav_menus'   => true,
        'show_in_menu'        => 'domain-for-sale',
        'menu_icon'           => $menu_icon,
        'hierarchical'        => false,
        'query_var'           => false,
        'publicly_queryable' => true,
        'menu_position'       => 5,
        'supports'            => array('title'),
        'capabilities'        => array(
          'publish_posts'       => $capability,
          'edit_posts'          => $capability,
          'edit_others_posts'   => $capability,
          'delete_posts'        => $capability,
          'delete_others_posts' => $capability,
          'read_private_posts'  => $capability,
          'edit_post'           => $capability,
          'delete_post'         => $capability,
          'read_post'           => $capability,
        ),
        'capability_type' => 'post',
        'rewrite'         => array('slug' => $single_domain_url_slug),
        'show_in_rest'    => true,
        'labels'          => $labels,
      )
    );

    register_post_type('dfs_template', $args);
  }

  /**
   * Domain Listing post type
   */
  public function register_domain_listing_post_type()
  {
    if (post_type_exists('domain_listing')) {
      return;
    }
    $capability =  Helpers::domain_for_sale_dashboard_capability();
    $show_ui =  current_user_can($capability) ? true : false;
    // Set the Domain For Sale post type labels.
    $labels = apply_filters(
      'domain_listing_post_type_labels',
      array(
        'name'               => esc_html__('Domain Listings', 'domain-for-sale'),
        'singular_name'      => esc_html__('Domain Listing', 'domain-for-sale'),
        'menu_name'          => esc_html__('Domain Listing', 'domain-for-sale'),
        'all_items'          => esc_html__('Domain Listing', 'domain-for-sale'),
        'add_new'            => esc_html__('Add New', 'domain-for-sale'),
        'add_new_item'       => esc_html__('Add New', 'domain-for-sale'),
        'new_item'           => esc_html__('New', 'domain-for-sale'),
        'edit_item'          => esc_html__('Edit', 'domain-for-sale'),
        'view_item'          => esc_html__('View', 'domain-for-sale'),
        'search_items'       => esc_html__('Search', 'domain-for-sale'),
        'parent_item_colon'  => esc_html__('Parent ', 'domain-for-sale'),
        'not_found'          => esc_html__('No Domain Found.', 'domain-for-sale'),
        'not_found_in_trash' => esc_html__('No Domain Found in Trash.', 'domain-for-sale')
      )
    );
    $menu_icon      = 'dashicons-admin-site';
    $args      = apply_filters(
      'domain_listing_post_type_args',
      array(
        'label'               => esc_html__('Listing Template', 'domain-for-sale'),
        'description'         => esc_html__('Listing Template', 'domain-for-sale'),
        'public'              => false,
        'show_ui'             => $show_ui,
        'show_in_nav_menus'   => false,
        'show_in_menu'        => false,
        'menu_icon'           => $menu_icon,
        'hierarchical'        => false,
        'query_var'           => false,
        'publicly_queryable'  => true,
        'menu_position'       => 100,
        'supports'            => array('title'),
        'capabilities'        => array(
          'publish_posts'       => $capability,
          'edit_posts'          => $capability,
          'edit_others_posts'   => $capability,
          'delete_posts'        => $capability,
          'delete_others_posts' => $capability,
          'read_private_posts'  => $capability,
          'edit_post'           => $capability,
          'delete_post'         => $capability,
          'read_post'           => $capability,
        ),
        'capability_type' => 'post',
        'rewrite'         => array('slug' => 'domain-listing'),
        'show_in_rest'    => true,
        'labels'          => $labels,
      )
    );

    register_post_type('domain_listing', $args);
  }

  /**
   * Flush rewrite rules only when the permalink structure or the custom
   * single-domain slug has changed since the last flush.
   *
   * The domain (dfs_template) and listing (domain_listing) post types expose
   * their single views through rewrite rules. When the site's permalink
   * structure changes — or the admin edits the "Single Domain URL Slug"
   * setting — those rules become stale and the pretty URLs return 404 until the
   * rules are regenerated. Rather than flushing on every request (expensive and
   * can clobber rules other plugins register later on `init`), we store a
   * signature of the inputs that affect our rules and flush once whenever it
   * changes. Runs at `init` priority 99 so every post type is registered first.
   *
   * @return void
   */
  public function dfs_maybe_flush_rewrite_rules()
  {
    $options   = get_option('dfs-opt');
    $slug      = ! empty($options['single_domain_url_slug']) ? $options['single_domain_url_slug'] : 'domain';
    $signature = md5($slug . '|' . (string) get_option('permalink_structure'));

    $needs_flush = get_option('dfs_rewrite_signature') !== $signature;

    // Self-heal: under pretty permalinks our post types expose their single views
    // through rewrite rules. Other active plugins register their own rules on
    // `init` and can flush afterwards, which drops our rules from the stored set
    // (our CPTs were registered before that flush). When that happens the single
    // domain/listing URLs 404 even though nothing "changed" on our side. Detect a
    // missing rule and regenerate — our post types are registered by init:99, so
    // the flush always re-adds them. This converges after one flush (the rule is
    // then present) and never loops.
    if (! $needs_flush && get_option('permalink_structure') && ! $this->dfs_rewrite_rules_present()) {
      $needs_flush = true;
    }

    if ($needs_flush) {
      flush_rewrite_rules(false);
      update_option('dfs_rewrite_signature', $signature);
    }
  }

  /**
   * Whether the stored rewrite rules include our post types' single-view rules.
   *
   * @return bool True when a dfs_template / domain_listing rule is present (or
   *              rules haven't been generated yet, which WordPress self-heals).
   */
  protected function dfs_rewrite_rules_present(): bool
  {
    $rules = get_option('rewrite_rules');
    if (! is_array($rules) || empty($rules)) {
      // No stored rules yet — WordPress will regenerate on demand; nothing to fix.
      return true;
    }
    foreach ($rules as $query) {
      if (is_string($query) && (strpos($query, 'dfs_template') !== false || strpos($query, 'domain_listing') !== false)) {
        return true;
      }
    }
    return false;
  }

  /**
   * Force-refresh the rewrite rules for our post types.
   *
   * Hooked on `permalink_structure_changed` so the single-domain / listing URLs
   * keep working the instant the permalink structure is saved (our post types
   * are already registered on `init` by the time this fires). Clearing the
   * stored signature also lets {@see dfs_maybe_flush_rewrite_rules()} re-verify
   * on the next request as a safety net.
   *
   * @return void
   */
  public function dfs_flush_rewrite_rules()
  {
    delete_option('dfs_rewrite_signature');
    flush_rewrite_rules(false);
  }

  /**
   * Add plugin row meta link.
   *
   * @since 2.0
   *
   * @param array  $plugin_meta .
   * @param string $file .
   *
   * @return array
   */
  public function after_domain_for_sale_row_meta($plugin_meta, $file)
  {

    if (DOMAIN_FOR_SALE_BASENAME === $file) {
      $plugin_meta[] = '<a href="' . DOMAIN_FOR_SALE_DEMO_URL . '" target="_blank">' . esc_html__('Live Demo', 'domain-for-sale') . '</a>';
    }

    return $plugin_meta;
  }

  public function domain_for_sale_highlight_menu($parent_file)
  {
    global $current_screen;
    if ($current_screen->post_type === 'domain_listing') {
      $parent_file = 'domain-for-sale';
    }
    return $parent_file;
  }
  public function domain_for_sale_submenu_highlight($submenu_file)
  {
    global $current_screen;
    if ($current_screen->post_type === 'domain_listing') {
      $submenu_file = 'edit.php?post_type=domain_listing';
      return $submenu_file;
    }
    // Highlight Dashboard when on the main plugin page (no hash sub-page)
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if (isset($_GET['page']) && $_GET['page'] === 'domain-for-sale') {
      $submenu_file = 'domain-for-sale';
    }
    return $submenu_file;
  }

  /**
   * Print a synchronous, pre-paint script that sets the correct active submenu
   * item from the current URL (including the hash the server can't see), so the
   * plugin's admin menu never flickers from the server-rendered default to the
   * real page on load/refresh.
   *
   * Hooked to `adminmenu`, which fires immediately after the `#adminmenu` markup
   * is output, so the menu DOM exists and the correction happens before the
   * browser paints — and before the late React bundle runs (which also calls
   * this as the idempotent handler for client-side, no-reload navigation).
   *
   * @return void
   */
  public function print_admin_menu_highlight_fix(): void
  {
    if (! $this->is_domain_for_sale_admin_screen()) {
      return;
    }

    // SPA hash-route → WordPress submenu slug. Mirrors the ROUTES table in
    // domain-for-sale-admin/src/routes.js — keep the two in sync. Routes with a
    // dynamic segment (e.g. /domains/:id) are resolved by prefix in JS below.
    $routes = array(
      '/'                      => 'domain-for-sale',
      '/domains'               => 'edit.php?post_type=dfs_template',
      '/domains/new'           => 'post-new.php?post_type=dfs_template',
      '/listings'              => 'edit.php?post_type=domain_listing',
      '/listings/new'          => 'post-new.php?post_type=domain_listing',
      '/offers'                => 'domain-for-sale#/offers',
      '/settings'              => 'domain-for-sale-settings',
      '/help/recommended'      => 'domain-for-sale#/help/recommended',
      '/help/lite-to-pro'      => 'domain-for-sale#/help/lite-to-pro',
      '/help'                  => 'domain-for-sale#/help',
    );

    $script = '(function(){'
      . 'var menu=document.getElementById("toplevel_page_domain-for-sale");if(!menu)return;'
      . 'var routes=' . wp_json_encode($routes) . ';'
      // Normalize a WordPress admin href to the same slug format routes.js uses.
      . 'function slug(href){try{var u=new URL(href,location.origin);var p=u.searchParams.get("page");'
      . 'if(p)return u.hash?p+u.hash:p;var t=u.searchParams.get("post_type");if(!t)return null;'
      . 'if(u.pathname.indexOf("edit.php")!==-1)return"edit.php?post_type="+t;'
      . 'if(u.pathname.indexOf("post-new.php")!==-1)return"post-new.php?post_type="+t;'
      . 'if(u.pathname.indexOf("post.php")!==-1)return"post.php?post_type="+t;return null;}catch(e){return null;}}'
      . 'var items=[].slice.call(menu.querySelectorAll(".wp-submenu li"));if(!items.length)return;'
      . 'var bySlug={};items.forEach(function(li){var a=li.querySelector("a");if(!a)return;var s=slug(a.href);if(s&&!(s in bySlug))bySlug[s]=li;});'
      // 1) Exact match on the current location slug (covers Dashboard, Offers,
      //    Tools and the Help tabs whose menu slug already carries the hash).
      . 'var match=null,cur=slug(location.href);if(cur&&bySlug[cur])match=bySlug[cur];'
      // 2) SPA hash routes that don't map 1:1 to a menu slug (Settings, Domains,
      //    Listings, editors): resolve via the route table, longest path first.
      . 'if(!match){var page=new URL(location.href,location.origin).searchParams.get("page")||"";'
      . 'if(page==="domain-for-sale"){var path=(location.hash||"").replace(/^#/,"")||"/";'
      . 'var cand=[path],parts=path.split("/");for(var i=parts.length-1;i>1;i--)cand.push(parts.slice(0,i).join("/"));cand.push("/");'
      . 'for(var c=0;c<cand.length&&!match;c++){var sl=routes[cand[c]];if(sl&&bySlug[sl])match=bySlug[sl];}}}'
      // 3) Fallback: the hash-less base item for this page (e.g. Get Help).
      . 'if(!match){var pg=new URL(location.href,location.origin).searchParams.get("page")||"";if(pg&&bySlug[pg])match=bySlug[pg];}'
      . 'if(!match)return;'
      . 'items.forEach(function(li){li.classList.remove("current");var a=li.querySelector("a");if(a)a.classList.remove("current");});'
      . 'match.classList.add("current");var ma=match.querySelector("a");if(ma)ma.classList.add("current");'
      . 'menu.classList.add("wp-has-current-submenu","wp-menu-open");menu.classList.remove("wp-not-current-submenu");'
      . 'var ta=menu.querySelector("a.wp-has-submenu");if(ta){ta.classList.add("wp-has-current-submenu","wp-menu-open");ta.classList.remove("wp-not-current-submenu");}'
      . '})();';

    echo wp_get_inline_script_tag($script, array('id' => 'dfs-admin-menu-highlight')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_inline_script_tag() is a trusted WP core function that produces a safe script element.
  }

  /**
   * Review Text.
   *
   * @param string $text text.
   *
   * @return string
   */
  public function domain_for_sale_admin_footer($text)
  {

    if (! $this->is_domain_for_sale_admin_screen()) {
      return $text;
    }

    return sprintf(
      /* translators: 1: start strong tag, 2: close strong tag. 3: start link 4: close link */
      __('<i>Enjoying %1$sDomain For Sale?%2$s Please rate us %3$sWordPress.org%4$s. Your positive feedback will help us grow more. Thank you! 😊</i>', 'domain-for-sale'),
      '<strong>',
      '</strong>',
      '<span class="greet-footer-text-star">★★★★★</span> <a href="https://wordpress.org/support/plugin/domain-for-sale/reviews/#new-post" target="_blank">',
      '</a>'
    );
  }

  /**
   * Whether the current admin screen belongs to Domain For Sale. Covers the
   * React SPA pages (top-level + every `domain-for-sale*` submenu, including
   * Settings/Help), and the classic Domain/Listing post-type screens, so the
   * plugin footer is identical across all of its admin pages.
   *
   * @return bool
   */
  private function is_domain_for_sale_admin_screen(): bool
  {
    $screen = get_current_screen();
    if (! $screen instanceof \WP_Screen) {
      return false;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';

    return in_array($screen->post_type, array('dfs_template', 'domain_listing'), true)
      || false !== strpos((string) $screen->id, 'domain-for-sale')
      || 0 === strpos($page, 'domain-for-sale');
  }

  // Plugin settings in plugin list
  public function domain_for_sale_plugin_action_links(array $links): array
  {
    $new_links = array(
      sprintf('<a href="' . esc_url(admin_url('admin.php?page=domain-for-sale#/domains')) . '">' . esc_html__('Domains', 'domain-for-sale') . '</a>'),
    );

    $links[] = sprintf('<a style="font-weight: bold;color:#35b747" target="_blank" href="https://wpdomainforsale.com/?utm_source=domain_for_sale_plugin&utm_medium=action_link&utm_campaign=regular">%s</a>', esc_html__('Go Pro!', 'domain-for-sale'));
    return array_merge($new_links, $links);
  }

    /**
     * Domain post type.
     *
     * A domain — the thing being sold — as opposed to a template, which is one
     * way of drawing it. Until 3.7.0 both lived on `dfs_template`, so this type
     * starts empty on every existing install and is filled by the 3.7.0
     * migration copying (never moving) each template's domain fields across.
     * Nothing reads it exclusively: DomainResolver falls back to the legacy
     * blob whenever a template has no domain attached yet.
     *
     * Publicly queryable at /{single_domain_url_slug}/{slug}/ — the same
     * prefix `dfs_template` rewrites to (both default to "domain"), and
     * deliberately not a rewrite rule of this type's own: WordPress can't
     * register two post types on one identical permastruct without one
     * silently shadowing the other's incoming requests (whichever's rule
     * happens to win 404s for every URL that actually belongs to the loser).
     * `dfs_domain_post_type_link()` builds the pretty URL by hand instead of
     * through a permastruct, and `dfs_route_domain_slug()` reroutes an
     * incoming request to a domain when one owns the slug — the domain wins
     * over a same-slugged template, matching
     * DomainResolver::permalink_for_domain()'s own priority.
     *
     * @return void
     */
    public function register_domain_post_type()
    {
        if (post_type_exists(DomainModel::POST_TYPE)) {
            return;
        }

        $capability = Helpers::domain_for_sale_dashboard_capability();
        $show_ui    = current_user_can($capability) ? true : false;

        $labels = apply_filters(
            'domain_for_sale_domain_post_type_labels',
            array(
                'name'               => esc_html__('Domains', 'domain-for-sale'),
                'singular_name'      => esc_html__('Domain', 'domain-for-sale'),
                'menu_name'          => esc_html__('Domains', 'domain-for-sale'),
                'all_items'          => esc_html__('Domains', 'domain-for-sale'),
                'add_new'            => esc_html__('Add New Domain', 'domain-for-sale'),
                'add_new_item'       => esc_html__('Add New Domain', 'domain-for-sale'),
                'new_item'           => esc_html__('New Domain', 'domain-for-sale'),
                'edit_item'          => esc_html__('Edit Domain', 'domain-for-sale'),
                'view_item'          => esc_html__('View Domain', 'domain-for-sale'),
                'search_items'       => esc_html__('Search Domains', 'domain-for-sale'),
                'parent_item_colon'  => esc_html__('Parent ', 'domain-for-sale'),
                'not_found'          => esc_html__('No Domain Found.', 'domain-for-sale'),
                'not_found_in_trash' => esc_html__('No Domain Found in Trash.', 'domain-for-sale'),
            )
        );

        $args = apply_filters(
            'domain_for_sale_domain_post_type_args',
            array(
                'label'              => esc_html__('Domains', 'domain-for-sale'),
                'description'        => esc_html__('A domain for sale', 'domain-for-sale'),
                'public'             => true,
                'show_ui'            => $show_ui,
                'show_in_nav_menus'  => false,
                'show_in_menu'       => 'domain-for-sale',
                'menu_icon'          => 'dashicons-admin-site-alt3',
                'hierarchical'       => false,
                'query_var'          => true,
                'publicly_queryable' => true,
                // On so `is_post_type_archive('domains')` resolves and the
                // archive template is reachable. It generates no rule of its
                // own — this type has no permastruct for one to hang off — so
                // dfs_register_domain_archive_rules() registers the pretty
                // /domains/ rule and dfs_domain_archive_link() generates the
                // matching URL, the same hand-rolled pairing the single view
                // already uses.
                'has_archive'        => self::domain_archive_enabled(),
                // No permastruct — see this method's docblock. The pretty
                // URL is generated (dfs_domain_post_type_link) and parsed
                // (dfs_route_domain_slug) by hand instead.
                'rewrite'            => false,
                'menu_position'      => 6,
                // 'thumbnail' backs the Domain Logo: the logo is stored on the
                // domain's options blob *and* as the post's featured image, so
                // the two places 3.6.0 left legacy logo data in both reconnect
                // to one record. See DomainLogo.
                'supports'           => array('title', 'thumbnail', 'custom-fields'),
                'capabilities'       => array(
                    'publish_posts'       => $capability,
                    'edit_posts'          => $capability,
                    'edit_others_posts'   => $capability,
                    'delete_posts'        => $capability,
                    'delete_others_posts' => $capability,
                    'read_private_posts'  => $capability,
                    'edit_post'           => $capability,
                    'delete_post'         => $capability,
                    'read_post'           => $capability,
                ),
                'capability_type'    => 'post',
                'show_in_rest'       => true,
                'labels'             => $labels,
            )
        );

        register_post_type(DomainModel::POST_TYPE, $args);
    }

    /**
     * The same slug `dfs_template` rewrites to — see
     * register_domain_post_type()'s docblock for why a domain shares it
     * rather than having a permastruct of its own.
     *
     * @return string
     */
    private function single_domain_url_slug(): string
    {
        return self::single_domain_slug();
    }

    /**
     * The "Single Domain URL Slug" setting, or its default.
     *
     * Static so the archive — registered from the same setting, see
     * domain_archive_slug() — reads it through one accessor rather than
     * duplicating the option lookup and drifting from it.
     *
     * @return string
     */
    public static function single_domain_slug(): string
    {
        $options = get_option('dfs-opt');

        return ! empty($options['single_domain_url_slug']) ? $options['single_domain_url_slug'] : 'domain';
    }

    /**
     * Build a `dfs_domain` post's pretty permalink by hand.
     *
     * There is no permastruct to generate it from (`register_domain_post_type()`
     * registers this type with `rewrite => false`), so `get_permalink()` would
     * otherwise fall back to the ugly `?post_type=dfs_domain&p=123` form.
     *
     * @param string   $post_link The permalink WordPress would otherwise return.
     * @param \WP_Post $post      The post being linked to.
     * @return string
     */
    public function dfs_domain_post_type_link($post_link, $post)
    {
        if (! $post || $post->post_type !== DomainModel::POST_TYPE) {
            return $post_link;
        }

        return home_url(user_trailingslashit($this->single_domain_url_slug() . '/' . $post->post_name));
    }

    /**
     * Whether the domains archive exists.
     *
     * @return bool
     */
    public static function domain_archive_enabled(): bool
    {
        return (bool) apply_filters('domain_for_sale_domain_archive', true);
    }

    /**
     * The URL base of the domains archive.
     *
     * The "Single Domain URL Slug" setting itself, unsuffixed: with the default
     * that is /domain/ for the archive and /domain/{name}/ for one domain, and
     * renaming the setting to "names" moves both to /names/ and /names/{name}/
     * together. Deriving it rather than storing a second slug is what keeps
     * them from drifting apart — an archive left behind at the old base after
     * the setting changed would be a URL nothing on the site links to.
     *
     * The two do not collide: the single view's rule requires a segment after
     * the base (`^domain/([^/]+)`), so the bare base was unrouted until the
     * archive claimed it.
     *
     * @return string
     */
    public static function domain_archive_slug(): string
    {
        $slug = apply_filters('domain_for_sale_domain_archive_slug', self::single_domain_slug());
        $slug = trim(sanitize_title((string) $slug));

        return '' === $slug ? 'domain' : $slug;
    }

    /**
     * Register the domains archive's rewrite rules.
     *
     * `register_post_type()` only generates archive rules for a type that has a
     * permastruct, and this one deliberately has none (see
     * register_domain_post_type()). Without these the archive would only be
     * reachable at `?post_type=domains`.
     *
     * Priority 11 so the post type — registered on `init` at 10 — already
     * exists, and `top` so the rules are matched before the page rules a page
     * that happens to share the base would otherwise win with.
     *
     * @return void
     */
    public function dfs_register_domain_archive_rules()
    {
        if (! self::domain_archive_enabled()) {
            return;
        }

        $slug = self::domain_archive_slug();

        // One rule, no `/page/N/` companion: the listing pages itself, either
        // client-side behind the filter bar or through the `paged<id>` query
        // arg its server-rendered pager builds (see Templates/pagination.php).
        // The archive template never reads the main query, so a rule that only
        // set `paged` on it would resolve to the same page every time.
        add_rewrite_rule(
            '^' . $slug . '/?$',
            'index.php?post_type=' . DomainModel::POST_TYPE,
            'top'
        );
    }

    /**
     * The domains archive's pretty URL.
     *
     * `get_post_type_archive_link()` builds its URL from the type's permastruct
     * and falls back to `?post_type=domains` without one. The rules above are
     * what actually serve the archive, so the link has to match them.
     *
     * @param string $link      The URL WordPress would otherwise return.
     * @param string $post_type The post type being linked to.
     * @return string
     */
    public function dfs_domain_archive_link($link, $post_type)
    {
        if ($post_type !== DomainModel::POST_TYPE || ! self::domain_archive_enabled()) {
            return $link;
        }

        // Without pretty permalinks there is no rule to point at; the query
        // string form WordPress already built is the working URL.
        if (! get_option('permalink_structure')) {
            return $link;
        }

        return home_url(user_trailingslashit(self::domain_archive_slug()));
    }

    /**
     * Reroute an incoming `/{single_domain_url_slug}/{slug}/` request to a
     * `dfs_domain` when one owns that slug.
     *
     * `dfs_template`'s own rewrite rule is the only one actually registered
     * for this prefix (`dfs_domain` has none — see
     * register_domain_post_type()'s docblock), so every request here arrives
     * with `post_type=dfs_template&name={slug}` regardless of which post
     * type the slug actually names — `query_var` is off for `dfs_template`,
     * so its rewrite rule targets `name`/`post_type` directly rather than a
     * `dfs_template=` var of its own. A domain wins over a same-slugged
     * template — the same priority DomainResolver::permalink_for_domain()
     * already gives it when generating the URL in the first place — so this
     * checks for one before falling through to the template lookup
     * WordPress was about to run.
     *
     * @param \WP $wp The main WP request object.
     * @return void
     */
    public function dfs_route_domain_slug($wp)
    {
        if (
            ($wp->query_vars['post_type'] ?? '') !== 'dfs_template'
            || empty($wp->query_vars['name'])
        ) {
            return;
        }

        $slug = $wp->query_vars['name'];

        // The editor's preview pane pins the template it is previewing, because
        // otherwise this reroute hands it the domain's page and the pane shows
        // a page the seller is not editing. Honoured only when the pinned id is
        // a template that actually owns this slug, so the arg cannot summon an
        // unrelated post.
        // Read-only routing flag (no state change), so no nonce is required.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $pinned = isset($_GET[DomainModel::TEMPLATE_PIN_ARG])
            ? absint(wp_unslash($_GET[DomainModel::TEMPLATE_PIN_ARG]))
            : 0;

        if (
            $pinned > 0
            && get_post_type($pinned) === DomainModel::TEMPLATE_POST_TYPE
            && get_post_field('post_name', $pinned) === $slug
        ) {
            return;
        }

        $domain = get_posts(array(
            'name'           => $slug,
            'post_type'      => DomainModel::POST_TYPE,
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            'no_found_rows'  => true,
            'fields'         => 'ids',
        ));

        if (empty($domain)) {
            return;
        }

        $wp->query_vars['post_type'] = DomainModel::POST_TYPE;
    }

    /**
     * Domain Listing post type
     */

    /**
     * The taxonomy screen's own menu entry, nested under Domains.
     *
     * WordPress can add this itself, but only at the bottom of the plugin menu
     * and with no way to tie it visually to Domains. Registering it by hand
     * puts it directly beneath its post type and lets the label carry the
     * indent marker, so it reads as a child rather than a sibling of Offers
     * and Settings.
     *
     * @return void
     */
    public function register_category_submenu()
    {
        $capability = Helpers::domain_for_sale_dashboard_capability();

        add_submenu_page(
            'domain-for-sale',
            esc_html__('Domain Categories', 'domain-for-sale'),
            // The marker is a child of the menu item, not part of the name, so
            // it can be styled (and hidden) without touching the label.
            '<span class="dfs-submenu-child" aria-hidden="true">&#8735;</span> '
                . esc_html__('Categories', 'domain-for-sale'),
            $capability,
            'edit-tags.php?taxonomy=' . DomainModel::TAXONOMY . '&post_type=' . DomainModel::POST_TYPE
        );
    }

    /**
     * Mark the admin as "inside Domains" so the nested Categories entry shows.
     *
     * Only covers the server-rendered screens — the taxonomy screen itself and
     * anything scoped to the domain post type. The SPA lives entirely in the
     * URL hash, which never reaches PHP, so it toggles the same class from
     * React as the route changes (see Layout.jsx).
     *
     * @param string $classes Space-separated body classes.
     * @return string
     */
    public function domains_context_body_class($classes)
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        if ($screen && ($screen->taxonomy === DomainModel::TAXONOMY || $screen->post_type === DomainModel::POST_TYPE)) {
            $classes .= ' dfs-domains-context';
        }

        return $classes;
    }

    /**
     * Style the nested Categories entry and hide it outside Domains.
     *
     * The entry is a normal submenu item as far as WordPress is concerned;
     * these few rules are what make it read as a child of Domains and keep it
     * out of the way elsewhere. Printed inline because the admin menu renders
     * on every screen, while the plugin's own stylesheet only loads on its own.
     *
     * @return void
     */
    public function category_submenu_assets()
    {
        ?>
        <style id="dfs-category-submenu">
            #adminmenu .dfs-submenu-child { opacity: .5; margin-right: 2px; }
            /* Hidden unless the admin is somewhere under Domains. */
            #adminmenu li.dfs-category-menu-item { display: none; }
            body.dfs-domains-context #adminmenu li.dfs-category-menu-item { display: block; }
        </style>
        <script id="dfs-category-submenu-js">
            (function () {
                // Tags the <li> so the rules above can hide the whole row
                // rather than just the link, without relying on :has().
                var link = document.querySelector(
                    '#adminmenu a[href*="taxonomy=<?php echo esc_js(DomainModel::TAXONOMY); ?>"]'
                );
                if (!link) { return; }
                var item = link.closest('li');
                if (item) { item.classList.add('dfs-category-menu-item'); }
            })();
        </script>
        <?php
    }

    /**
     * Open "Upgrade to Pro!" in a new tab.
     *
     * It is the one item in this menu that leaves the site, and clicking it in
     * place costs the admin whatever screen they were on — an unsaved editor
     * included. `add_submenu_page()` has no way to say so: the anchor is built
     * by WordPress from the slug, with no attributes of its own, so the target
     * is set on the rendered link instead. `rel` goes with it, since a tab
     * opened this way can otherwise reach back at the one that opened it.
     *
     * @return void
     */
    public function upgrade_menu_target()
    {
        ?>
        <script id="dfs-upgrade-menu-target">
            (function () {
                // Matched on the prefix, not the whole URL: WordPress runs
                // the slug through esc_url() before printing it, and the query
                // string it carries comes back re-encoded — an exact match
                // against the constant would miss.
                var link = document.querySelector(
                    '#adminmenu a[href^="<?php echo esc_js(self::UPGRADE_BASE); ?>"]'
                );
                if (!link) { return; }
                link.setAttribute('target', '_blank');
                link.setAttribute('rel', 'noopener noreferrer');
            })();
        </script>
        <?php
    }

    /**
     * Keep the plugin menu open, with Categories marked current, while the
     * taxonomy screen is showing.
     *
     * edit-tags.php belongs to WordPress, so left alone it highlights nothing
     * of ours and collapses the menu the user just navigated from.
     *
     * @param string $parent The parent file WordPress resolved.
     * @return string
     */
    public function category_menu_parent($parent)
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        if ($screen && $screen->taxonomy === DomainModel::TAXONOMY) {
            return 'domain-for-sale';
        }

        return $parent;
    }

    /**
     * The submenu entry to mark current on the taxonomy screen.
     *
     * @param string|null $submenu The submenu file WordPress resolved.
     * @return string|null
     */
    public function category_menu_submenu($submenu)
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        if ($screen && $screen->taxonomy === DomainModel::TAXONOMY) {
            return 'edit-tags.php?taxonomy=' . DomainModel::TAXONOMY . '&post_type=' . DomainModel::POST_TYPE;
        }

        return $submenu;
    }

    /**
     * Whether categories get public archive pages.
     *
     * @return bool
     */
    public static function category_archive_enabled(): bool
    {
        return (bool) apply_filters('domain_for_sale_category_archive', true);
    }

    /**
     * The URL base the category archives hang off, e.g. /domain-category/tech/.
     *
     * Sanitized here rather than trusted from the filter: it is written straight
     * into a rewrite rule, and an empty or slashed value would either swallow
     * every request at the site root or generate a rule that never matches.
     *
     * @return string
     */
    public static function category_archive_slug(): string
    {
        $slug = apply_filters('domain_for_sale_category_archive_slug', 'domain-category');
        $slug = trim(sanitize_title((string) $slug));

        return '' === $slug ? 'domain-category' : $slug;
    }

    public function register_domain_category_taxonomy()
    {
        if (taxonomy_exists(DomainModel::TAXONOMY)) {
            return;
        }

        $capability = Helpers::domain_for_sale_dashboard_capability();

        // Whether each category gets a public archive, and the base its URLs
        // hang off. Both go through the same helper the archive template and
        // the rewrite signature read, so a site that filters the slug cannot
        // end up with rules pointing one way and links the other.
        $archive      = self::category_archive_enabled();
        $archive_slug = self::category_archive_slug();

        $labels = apply_filters(
            'domain_for_sale_category_labels',
            array(
                'name'              => esc_html__('Categories', 'domain-for-sale'),
                'singular_name'     => esc_html__('Category', 'domain-for-sale'),
                'menu_name'         => esc_html__('Categories', 'domain-for-sale'),
                'all_items'         => esc_html__('All Categories', 'domain-for-sale'),
                'edit_item'         => esc_html__('Edit Category', 'domain-for-sale'),
                'view_item'         => esc_html__('View Category', 'domain-for-sale'),
                'update_item'       => esc_html__('Update Category', 'domain-for-sale'),
                'add_new_item'      => esc_html__('Add New Category', 'domain-for-sale'),
                'new_item_name'     => esc_html__('New Category Name', 'domain-for-sale'),
                'search_items'      => esc_html__('Search Categories', 'domain-for-sale'),
                'popular_items'     => esc_html__('Popular Categories', 'domain-for-sale'),
                'not_found'         => esc_html__('No categories found.', 'domain-for-sale'),
                'back_to_items'     => esc_html__('← Go to Categories', 'domain-for-sale'),
                'items_list'        => esc_html__('Categories list', 'domain-for-sale'),
                'items_list_navigation' => esc_html__('Categories list navigation', 'domain-for-sale'),
                'separate_items_with_commas' => esc_html__('Separate categories with commas', 'domain-for-sale'),
                'add_or_remove_items'        => esc_html__('Add or remove categories', 'domain-for-sale'),
                'choose_from_most_used'      => esc_html__('Choose from the most used categories', 'domain-for-sale'),
            )
        );

        // Attached to both types: `dfs_template` keeps its existing terms so no
        // legacy term relationship is disturbed, and `dfs_domain` gains them so
        // migrated domains own their own categories. Step 5's "Related Domains
        // by Category" queries the domain side.
        register_taxonomy(
            DomainModel::TAXONOMY,
            array('dfs_template', DomainModel::POST_TYPE),
            apply_filters(
                'domain_for_sale_category_args',
                array(
                    'labels'            => $labels,
                    // Public since the category archive was added: each term has
                    // a page of its own at /<slug>/<term>/ listing the domains
                    // filed under it, rendered with the same cards the
                    // [domain_listing] shortcode prints. See
                    // Templates/taxonomy-domain_category.php. A site that does
                    // not want those URLs can switch them off with the
                    // `domain_for_sale_category_archive` filter, which puts
                    // the taxonomy back to admin-only as it was before 3.8.0.
                    'public'            => $archive,
                    'publicly_queryable' => $archive,
                    // Nestable, so categories can be organised into parents and
                    // children. This is only safe because domains are assigned
                    // by term id rather than by name (PostsRest::sync_terms) —
                    // with names, two "Shoes" under different parents would be
                    // indistinguishable on save.
                    'hierarchical'      => true,
                    // Turns on the native Categories screen at
                    // edit-tags.php?taxonomy=domain_category&post_type=dfs_domain.
                    'show_ui'           => true,
                    // Placed by hand instead: WordPress would append it to the
                    // bottom of the plugin menu, and it belongs directly under
                    // Domains. See register_category_submenu().
                    'show_in_menu'      => false,
                    // A category with a page of its own is worth linking to
                    // from a menu; without archives there is nothing to link.
                    'show_in_nav_menus' => $archive,
                    'show_admin_column' => false,
                    'show_in_rest'      => true,
                    'query_var'         => $archive ? DomainModel::TAXONOMY : false,
                    // `with_front` off so the archives sit at the site root
                    // rather than inheriting the blog's permalink prefix, and
                    // hierarchical so a child term's URL carries its parent —
                    // the same nesting the Categories screen shows.
                    'rewrite'           => $archive
                        ? array(
                            'slug'         => $archive_slug,
                            'with_front'   => false,
                            'hierarchical' => true,
                        )
                        : false,
                    // Matched to the post types' capability rather than the
                    // default manage_categories, so a role that can manage
                    // domains can manage their categories too — otherwise the
                    // menu item appears and the screen refuses to open.
                    'capabilities'      => array(
                        'manage_terms' => $capability,
                        'edit_terms'   => $capability,
                        'delete_terms' => $capability,
                        'assign_terms' => $capability,
                    ),
                )
            )
        );
    }

    /**
     * Flush rewrite rules only when the permalink structure or the custom
     * single-domain slug has changed since the last flush.
     *
     * The domain (dfs_template) and listing (domain_listing) post types expose
     * their single views through rewrite rules. When the site's permalink
     * structure changes — or the admin edits the "Single Domain URL Slug"
     * setting — those rules become stale and the pretty URLs return 404 until the
     * rules are regenerated. Rather than flushing on every request (expensive and
     * can clobber rules other plugins register later on `init`), we store a
     * signature of the inputs that affect our rules and flush once whenever it
     * changes. Runs at `init` priority 99 so every post type is registered first.
     *
     * @return void
     */
    /**
     * Turn the retired "Filters visitors see" list into per-filter switches.
     *
     * One-off, and admin-only for the same reason as the back-fill above: it
     * writes post meta. See ListingModel::migrate_buyer_filters().
     *
     * @return void
     */
    public function dfs_migrate_buyer_filters()
    {
        if (! is_admin() || get_option(self::BUYER_FILTERS_MIGRATED)) {
            return;
        }

        // Written first: a fatal part-way through must not queue the whole scan
        // up again on the next request.
        update_option(self::BUYER_FILTERS_MIGRATED, 1, false);

        ListingModel::migrate_buyer_filters();
    }

    /**
     * Fold the two standalone brand colours into the `brand_colors` group.
     *
     * The pair used to be `single_page_accent` and `brand_secondary_color`, one
     * option each; the settings screen now shows them as a single colour group,
     * which stores a map under one key. Without this a site that had chosen a
     * brand colour would open Settings and see the *default* — its own colour
     * still applied on the front end (Helpers::brand_color() falls back to the
     * old keys) but invisible in the field, and overwritten the moment anything
     * on that screen was saved.
     *
     * The legacy keys are deliberately left in place. They cost nothing, and
     * they are what a rollback to the previous release would read.
     *
     * @return void
     */
    public function dfs_migrate_brand_colors()
    {
        if (! is_admin() || get_option(self::BRAND_COLORS_MIGRATED)) {
            return;
        }

        // Written first: a fatal part-way through must not queue this up again
        // on every subsequent request.
        update_option(self::BRAND_COLORS_MIGRATED, 1, false);

        $settings = get_option('dfs-opt', array());
        $settings = is_array($settings) ? $settings : array();

        // Already a group — nothing to fold in.
        if (isset($settings['brand_colors']) && is_array($settings['brand_colors'])) {
            return;
        }

        $legacy = array(
            'primary'   => 'single_page_accent',
            'secondary' => 'brand_secondary_color',
        );

        $group = array();

        foreach ($legacy as $key => $option) {
            if (isset($settings[$option]) && ! is_array($settings[$option])) {
                $value = trim((string) $settings[$option]);

                if ('' !== $value) {
                    $group[$key] = $value;
                }
            }
        }

        if (! $group) {
            return;
        }

        $settings['brand_colors'] = $group;

        update_option('dfs-opt', $settings);
    }


}
