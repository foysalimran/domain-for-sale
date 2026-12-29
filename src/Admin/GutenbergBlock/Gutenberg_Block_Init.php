<?php

/**
 * The plugin elementor addons.
 *
 * @link       https://themeatelier.net/
 * @since      1.0.0
 *
 * @package    domain_for_sale
 * @subpackage domain_for_sale/Admin/GutenbergBlock
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin\GutenbergBlock;

use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;

// Exit if accessed directly.
if (! defined('ABSPATH')) {
	exit;
}

/**
 * Gutenberg Block Initializer.
 */
class Gutenberg_Block_Init
{

	/**
	 * Script and style suffix
	 *
	 * @since 2.5.3
	 * @access protected
	 * @var string
	 */
	protected $suffix;
	/**
	 * Custom Gutenberg Block Initializer.
	 */
	public function __construct()
	{
		$this->suffix = defined('SCRIPT_DEBUG') && SCRIPT_DEBUG || defined('WP_DEBUG') && WP_DEBUG ? '' : '.min';
		add_action('plugins_loaded', array($this, 'domain_for_sale_plugin_loaded'));

		add_action('init', array($this, 'dfs_gutenberg_shortcode_block'));
		add_action('enqueue_block_editor_assets', array($this, 'dfs_block_editor_assets'));

		// The editor canvas is an iframe on any block theme, and styles put on
		// `enqueue_block_editor_assets` land in the document *around* it, not
		// inside it. Anything the rendered block itself needs to look right has
		// to go on `enqueue_block_assets`, which WordPress replays inside the
		// canvas — see dfs_block_canvas_styles().
		add_action('enqueue_block_assets', array($this, 'dfs_block_canvas_styles'));
	}

	/**
	 * Register category for Testimonial blocks
	 */
	public function domain_for_sale_plugin_loaded()
	{
		if (version_compare($GLOBALS['wp_version'], '5.7', '<')) {
			add_filter('block_categories', array($this, 'domain_for_sale_block_category'));
		} else {
			add_filter('block_categories_all', array($this, 'domain_for_sale_block_category'));
		}
	}

	/**
	 * Method to register testimonial blocks category
	 *
	 * @param $categories
	 *
	 * @return $categories array
	 */
	public function domain_for_sale_block_category($categories)
	{
		return array_merge(
			array(
				array(
					'slug'  => 'domain-for-sale',
					'title' => __('Domain For Sale', 'domain-for-sale'),
				),
			),
			$categories
		);
	}

	/**
	 * The block's own editor script.
	 *
	 * Scripts belong on this hook: it targets the document the editor UI
	 * itself runs in, which is where the block type has to be registered.
	 * The styles the rendered block needs go somewhere else entirely — see
	 * dfs_block_canvas_styles().
	 */
	public function dfs_block_editor_assets()
	{
		wp_enqueue_script(
			'domain-for-sale-shortcode-block',
			plugins_url('/GutenbergBlock/build/index.js', __DIR__),
			array('jquery', 'wp-blocks', 'wp-i18n', 'wp-element', 'wp-components'),
			DOMAIN_FOR_SALE_VERSION,
			true
		);
	}

	/**
	 * Styles the rendered block needs, loaded into the editor canvas.
	 *
	 * The same sheets the front end loads, in the same order — see
	 * Frontend::domain_for_sale_public_action(). The block renders the real
	 * template into the editor, so anything missing here shows up as unstyled
	 * markup in a preview that is supposed to look like the page. `ta-grid` and
	 * `domain-for-sale-page` were left out, which is why the block previewed as
	 * a stack of bare text: the layout grid and the whole card live in those two.
	 *
	 * This runs on `enqueue_block_assets` rather than
	 * `enqueue_block_editor_assets` because on a block theme the canvas is an
	 * iframe: the editor-assets hook only reaches the surrounding document, so
	 * the block previewed unstyled while the sidebar around it looked fine.
	 */
	public function dfs_block_canvas_styles()
	{
		// `enqueue_block_assets` fires on the front end too, where these sheets
		// are already enqueued by the shortcode that actually needs them. Loading
		// them here as well would put all four on every page of the site.
		if (! is_admin()) {
			return;
		}

		wp_enqueue_style('sweetalert2');
		wp_enqueue_style('ta-grid');
		wp_enqueue_style('domain-for-sale-style');
		wp_enqueue_style('domain-for-sale-page');

		$domain_for_sale_posts = new \WP_Query(
			array(
				'post_type'      => 'dfs_template',
				'posts_per_page' => -1,
			)
		);
		$post_ids                  = wp_list_pluck($domain_for_sale_posts->posts, 'ID');
		$enqueue_fonts             = array();

		$domain_for_salee_google_font = true;
		foreach ($post_ids as $domain_for_sale_id) {

			// Include dynamic style file.
			$template_options = get_post_meta($domain_for_sale_id, 'dfs_template_options', true);

			if ($domain_for_salee_google_font) {
				// Google fonts.
				$body_typo              = isset($template_options['body_typo']) ? $template_options['body_typo'] : '';
				$domain_name_typo                  = isset($template_options['domain_name_typo']) ? $template_options['domain_name_typo'] : '';
				$sale_title_typo                   = isset($template_options['sale_title_typo']) ? $template_options['sale_title_typo'] : '';
				$dfs_form_title                   = isset($template_options['dfs_form_title']) ? $template_options['dfs_form_title'] : '';
				$template_options                 = get_post_meta($domain_for_sale_id, 'domain_for_sale_view_options', true);
				$all_fonts                        = array();
				$domain_for_sale_typography   = array();
				$domain_for_sale_typography[] = $body_typo;
				$domain_for_sale_typography[] = $domain_name_typo;
				$domain_for_sale_typography[] = $sale_title_typo;
				$domain_for_sale_typography[] = $dfs_form_title;
				$domain_for_sale_typography[] = isset($template_options['read_more_typography']) ? $template_options['read_more_typography'] : array(
					'font-family'        => '',
					'font-weight'        => '600',
					'subset'             => '',
					'font-size'          => '12',
					'tablet-font-size'   => '12',
					'mobile-font-size'   => '10',
					'line-height'        => '18',
					'tablet-line-height' => '18',
					'mobile-line-height' => '16',
					'letter-spacing'     => '0',
					'text-align'         => 'left',
					'text-transform'     => 'uppercase',
					'type'               => '',
					'unit'               => 'px',
				);

				if (! empty($domain_for_sale_typography)) {
					foreach ($domain_for_sale_typography as $font) {
						if (isset($font['font-family']) && isset($font['type']) && 'google' === $font['type']) {
							$variant     = (isset($font['font-weight']) && '' !== $font['font-weight']) ? ':' . $font['font-weight'] : '';
							$all_fonts[] = $font['font-family'] . $variant;
						}
					}
				}
				if ($all_fonts) {
					$enqueue_fonts[] = $all_fonts;
				}
			}
		}

		// Enqueue Google fonts.
		if ($domain_for_salee_google_font && ! empty($enqueue_fonts)) {
			wp_enqueue_style('domain-for-sale-google-fonts', esc_url(add_query_arg('family', rawurlencode(implode('|', array_merge(...$enqueue_fonts))), '//fonts.googleapis.com/css')), array(), DOMAIN_FOR_SALE_VERSION, false);
		}
	}

	/**
	 * Testimonials Shortcode list.
	 *
	 * @return array
	 */
	public function dfs_post_list()
	{
		$shortcodes = get_posts(
			array(
				'post_type'      => 'dfs_template',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
			)
		);

		if (count($shortcodes) < 1) {
			return array();
		}

		return array_map(
			function ($shortcode) {
				return (object) array(
					'id'    => absint($shortcode->ID),
					'title' => esc_html($shortcode->post_title),
				);
			},
			$shortcodes
		);
	}

	/**
	 * Published domain listings, for the listing block's picker.
	 *
	 * The same shape dfs_post_list() returns, against the listings post type —
	 * the two blocks pick from different catalogues and must not be handed the
	 * same list.
	 *
	 * @return array
	 */
	public function dfs_listing_post_list()
	{
		$listings = get_posts(
			array(
				'post_type'      => 'domain_listing',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
			)
		);

		if (count($listings) < 1) {
			return array();
		}

		return array_map(
			function ($listing) {
				return (object) array(
					'id'    => absint($listing->ID),
					'title' => esc_html($listing->post_title),
				);
			},
			$listings
		);
	}

	/**
	 * Register Gutenberg shortcode block.
	 */
	public function dfs_gutenberg_shortcode_block()
	{
		/**
		 * Register block editor js file enqueue for backend.
		 */
		wp_register_script(
			'domain-for-sale-gb',
			DOMAIN_FOR_SALE_URL . '/src/Admin/GutenbergBlock/assets/gutenberg-block.js',
			array('wp-blocks', 'wp-element', 'wp-editor', 'jquery'),
			DOMAIN_FOR_SALE_VERSION,
			true
		);
		wp_register_style('template_editor_css', DOMAIN_FOR_SALE_URL . '/src/Admin/GutenbergBlock/build/style-index.css', array(), DOMAIN_FOR_SALE_VERSION, 'all');

		// Localize script
		wp_localize_script(
			'domain-for-sale-gb',
			'confirmation',
			array(
				'ajax_url'      => admin_url('admin-ajax.php'),
				'nonce'         => wp_create_nonce('domain_for_sale_email_nonce'),
				'loadScript'    => DOMAIN_FOR_SALE_URL . '/src/Frontend/assets/js/domain-for-sale-script' . Helpers::asset_suffix() . '.js',
				// The listing's search, sorting and paging live in their own
				// script, which the editor never enqueues — the preview only ever
				// loaded the form script above, which is why a previewed
				// listing's controls did nothing while the front end was fine.
				'listingScript' => DOMAIN_FOR_SALE_URL . '/src/Frontend/assets/js/domain-for-sale-listing' . Helpers::asset_suffix() . '.js',
				'link'          => esc_url(admin_url('post-new.php?post_type=dfs_template')),
				'shortCodeList' => $this->dfs_post_list(),
				'listingList'   => $this->dfs_listing_post_list(),
				'listingLink'   => esc_url(admin_url('post-new.php?post_type=domain_listing')),
			)
		);

		/**
		 * Register Gutenberg block on server-side.
		 */
		if (!\WP_Block_Type_Registry::get_instance()->is_registered('create-block/domain-for-sale-template')) {
		register_block_type(
			'create-block/domain-for-sale-template',
			array(
				'title'           => __('Domain For Sale Template', 'domain-for-sale'),
				'description'     => __('A block to insert Domain For Sale templates.', 'domain-for-sale'),
				'category'        => 'domain-for-sale',
				'icon'            => 'admin-site',
				'editorStyle'     => 'file:./build/index.css',
				'style'           => 'file:./build/style-index.css',
				'attributes'      => array(
					'shortcode'        => array(
						'type'    => 'string',
						'default' => '0',
					),
					'shortcodeContent' => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'is_admin'         => array(
						'type'    => 'boolean',
						'default' => is_admin(),
					),
					'preview'            => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'editor_script'   	=> 'domain-for-sale-gb',
				'editor_style'    	=> array('template_editor_css'),
				'render_callback' 	=> array($this, 'domain_for_sale_render_shortcode'),
				'example'  => array(
					'attributes' => array(
						'preview' => true,
					),
				)
			)
		);
	}

		/**
		 * The listings counterpart. Registered separately rather than given the
		 * template block another attribute, so each shows up in the inserter under
		 * its own name and picks from its own catalogue.
		 */
		if (!\WP_Block_Type_Registry::get_instance()->is_registered('create-block/domain-for-sale-listing')) {
			register_block_type(
				'create-block/domain-for-sale-listing',
				array(
					'title'           => __('Domain Listing', 'domain-for-sale'),
					'description'     => __('A block to insert a Domain Listing.', 'domain-for-sale'),
					'category'        => 'domain-for-sale',
					'icon'            => 'list-view',
					'attributes'      => array(
						'shortcode'        => array(
							'type'    => 'string',
							'default' => '0',
						),
						'shortcodeContent' => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'is_admin'         => array(
							'type'    => 'boolean',
							'default' => is_admin(),
						),
						'preview'          => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
					'editor_script'   => 'domain-for-sale-gb',
					'editor_style'    => array('template_editor_css'),
					'render_callback' => array($this, 'domain_for_sale_render_listing_shortcode'),
					'example'  => array(
						'attributes' => array(
							'preview' => true,
						),
					)
				)
			);
		}
	}

	public function domain_for_sale_render_shortcode($attributes)
	{
		$class_name = !empty($attributes['className']) ? $attributes['className'] : '';

		// Regular outpu	t for frontend
		if (! $attributes['is_admin']) {
			return '<div class="' . esc_attr($class_name) . '">'
				. do_shortcode('[domain_for_sale id="' . $attributes['shortcode'] . '"]')
				. '</div>';
		}

		// Display edit button in admin
		$edit_page_link = get_edit_post_link(sanitize_text_field($attributes['shortcode']));
		return '<div id="' . uniqid() . '" class="' . esc_attr($class_name) . '">'
			. '<a href="' . esc_url($edit_page_link) . '" target="_blank" class="domain_for_sale_block_edit_button">'
			. esc_html__('Edit View', 'domain-for-sale') . '</a>'
			. do_shortcode('[domain_for_sale id="' . $attributes['shortcode'] . '"]')
			. '</div>';
	}

	/**
	 * Renders the listing block.
	 *
	 * Mirrors domain_for_sale_render_shortcode(), but drives the listings
	 * shortcode. Kept as its own callback because the two take different
	 * shortcodes and link to different editors.
	 */
	public function domain_for_sale_render_listing_shortcode($attributes)
	{
		$class_name = !empty($attributes['className']) ? $attributes['className'] : '';
		$listing_id = isset($attributes['shortcode']) ? absint($attributes['shortcode']) : 0;

		// Nothing picked yet: the editor shows its own placeholder and the front
		// end should render nothing rather than an empty shortcode.
		if (! $listing_id) {
			return '';
		}

		$listing_markup = do_shortcode('[domain_listing id="' . $listing_id . '"]');

		if (empty($attributes['is_admin'])) {
			return '<div class="' . esc_attr($class_name) . '">' . $listing_markup . '</div>';
		}

		$edit_page_link = get_edit_post_link($listing_id);

		return '<div id="' . esc_attr(uniqid()) . '" class="' . esc_attr($class_name) . '">'
			. '<a href="' . esc_url((string) $edit_page_link) . '" target="_blank" class="domain_for_sale_block_edit_button">'
			. esc_html__('Edit Listing', 'domain-for-sale') . '</a>'
			. $listing_markup
			. '</div>';
	}
}
