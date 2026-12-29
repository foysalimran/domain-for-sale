<?php
/**
 * The plugin elementor addons.
 *
 * @link       https://themeatelier.net/
 * @since      1.0.0
 *
 * @package    domain_for_sale
 * @subpackage domain_for_sale/Admin/ElementorAddons
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin\ElementorAddons;

use ThemeAtelier\DomainForSale\Admin\ElementorAddons\Widgets;
use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Elementor shortcode addon.
 */
class Element_Shortcode_Addons {
	/**
	 * Script and Style suffix
	 *
	 * @since 1.0.0
	 * @access protected
	 * @var string
	 */
	protected $min;

	/**
	 * Instance
	 *
	 * @since 1.0.0
	 *
	 * @access private
	 * @static
	 *
	 * @var Element_Shortcode_Addons The single instance of the class.
	 */
	private static $_instance = null;

	/**
	 * Instance
	 *
	 * Ensures only one instance of the class is loaded or can be loaded.
	 *
	 * @since 1.0.0
	 *
	 * @access public
	 * @static
	 *
	 * @return Element_Shortcode_Addons An instance of the class.

	 */
	public static function instance() {

		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}
		return self::$_instance;

	}

	/**
	 * Constructor
	 *
	 * @since 1.0.0
	 *
	 * @access public
	 */
	public function __construct() {
		$this->on_plugins_loaded();
		add_action( 'elementor/preview/enqueue_scripts', array( $this, 'domain_for_sale_enqueue_scripts' ) );
		add_action( 'elementor/preview/enqueue_styles', array( $this, 'enqueue_editor_fonts' ) );
	}

	public function domain_for_sale_enqueue_scripts() {
		// `$this->min` was declared but never assigned, so this concatenated null
		// and asked for the unminified script on every site, debug or not. It
		// resolves through the same helper as every other asset now, which is
		// also what keeps it pointing at a file the released plugin ships.
		wp_enqueue_script('domain-for-sale-elementor', DOMAIN_FOR_SALE_ASSETS . 'js/domain-for-sale-elementor' . Helpers::asset_suffix() . '.js', array('jquery'), DOMAIN_FOR_SALE_VERSION, true);

		// The listing widget's search, sorting and paging live in the listing
		// script. The preview is a normal front-end load, so it is usually
		// enqueued already — asking for it here is what makes the widget
		// independent of that, and gives the helper above something to re-wire
		// each time Elementor re-renders the widget.
		wp_enqueue_script('domain-for-sale-listing');
	}

	/**
	 * Load the templates' Google Fonts inside the Elementor editor preview.
	 *
	 * On the front end the shortcode runs during the page render, fills the
	 * `$dfs_pro_google_fonts` global, and the footer hook turns that into the
	 * fonts.googleapis.com request. The editor never takes that path: Elementor
	 * replaces the document body with an empty container and renders each widget
	 * afterwards over AJAX, so by the time this widget's shortcode runs the
	 * preview document's footer is long gone and no font sheet is ever
	 * requested — every template rendered in the editor fell back to the
	 * browser's default face.
	 *
	 * The editor cannot know which template the user is about to drop in, so
	 * this collects the families from every published template. They are a
	 * handful of Google families in practice, and the request only ever happens
	 * inside the editor preview.
	 *
	 * @since 3.5.3
	 * @return void
	 */
	public function enqueue_editor_fonts() {
		$templates = new \WP_Query(
			array(
				'post_type'              => 'dfs_template',
				'post_status'            => 'publish',
				'posts_per_page'         => 100,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);

		$fonts = array();

		foreach ( $templates->posts as $template_id ) {
			$options = get_post_meta( $template_id, 'dfs_template_options', true );

			$fonts = array_merge( $fonts, Helpers::google_fonts( $options ) );
		}

		$fonts = array_unique( array_filter( $fonts ) );

		if ( empty( $fonts ) ) {
			return;
		}

		wp_enqueue_style(
			'domain-for-sale-google-fonts',
			esc_url( Helpers::google_fonts_url( $fonts ) ),
			array(),
			DOMAIN_FOR_SALE_VERSION
		);
	}

	/**
	 * On Plugins Loaded
	 *
	 * Checks if Elementor has loaded, and performs some compatibility checks.
	 * If All checks pass, inits the plugin.
	 *
	 * Fired by `plugins_loaded` action hook.
	 *
	 * @since 1.0.0
	 *
	 * @access public
	 */
	public function on_plugins_loaded() {
		add_action( 'elementor/init', array( $this, 'init' ) );
	}

	/**
	 * Initialize the plugin
	 *
	 * Load the plugin only after Elementor (and other plugins) are loaded.
	 * Load the files required to run the plugin.
	 *
	 * Fired by `plugins_loaded` action hook.
	 *
	 * @since 1.0.0
	 *
	 * @access public
	 */
	public function init() {
		// Add Plugin actions.
		add_action( 'elementor/widgets/register', array( $this, 'init_widgets' ) );
	}

	/**
	 * Init Widgets
	 *
	 * Include widgets files and register them
	 *
	 * @since 1.0.0
	 *
	 * @access public
	 */
	public function init_widgets() {
		// Register widget.
		\Elementor\Plugin::instance()->widgets_manager->register( new Widgets\Element_Shortcode_Widget() );
		\Elementor\Plugin::instance()->widgets_manager->register( new Widgets\Element_Listing_Widget() );
	}
}
Element_Shortcode_Addons::instance();