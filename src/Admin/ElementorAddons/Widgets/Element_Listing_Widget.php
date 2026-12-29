<?php
/**
 * The plugin elementor listing Widget.
 *
 * @link       https://themeatelier.net/
 * @since      3.6.0
 *
 * @package    domain_for_sale
 * @subpackage domain_for_sale/Admin/ElementorAddons/Widgets
 * @author     ThemeAtelier <themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\DomainForSale\Admin\ElementorAddons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Elementor Listing Widget.
 *
 * The listings counterpart to Element_Shortcode_Widget: same shape, but it
 * picks from the listings catalogue and renders the listing shortcode. Kept as
 * its own widget rather than another control on the template widget, so each
 * shows up in the panel under its own name and offers only what it can render.
 *
 * @since 3.6.0
 */
class Element_Listing_Widget extends \Elementor\Widget_Base {

	/**
	 * Get widget name.
	 *
	 * @since 3.6.0
	 * @access public
	 * @return string Widget name.
	 */
	public function get_name() {
		return 'domain-for-sale-listing-ew';
	}

	/**
	 * Get widget title.
	 *
	 * @since 3.6.0
	 * @access public
	 * @return string Widget title.
	 */
	public function get_title() {
		return esc_html__( 'Domain For Sale - Listing', 'domain-for-sale' );
	}

	/**
	 * Get widget icon.
	 *
	 * @since 3.6.0
	 * @access public
	 * @return string Widget icon.
	 */
	public function get_icon() {
		return 'eicon-posts-grid';
	}

	/**
	 * Get widget categories.
	 *
	 * @since 3.6.0
	 * @access public
	 * @return array Widget categories.
	 */
	public function get_categories() {
		return array( 'basic' );
	}

	/**
	 * Get widget keywords.
	 *
	 * @since 3.6.0
	 * @access public
	 * @return array Widget keywords.
	 */
	public function get_keywords() {
		return array( 'Domain For Sale', 'Listing', 'Domains', 'Grid' );
	}

	/**
	 * Get all listing list.
	 *
	 * @since 3.6.0
	 * @return array
	 */
	public function domain_for_sale_listing_list() {
		$listing_list     = array();
		$domain_listings  = new \WP_Query(
			array(
				'post_type'      => 'domain_listing',
				'post_status'    => 'publish',
				'posts_per_page' => 10000,
			)
		);
		$listings         = $domain_listings->posts;
		foreach ( $listings as $listing ) {
			$listing_list[ $listing->ID ] = $listing->post_title;
		}
		krsort( $listing_list );
		return $listing_list;
	}

	/**
	 * Register listing widget controls.
	 *
	 * @since 3.6.0
	 * @access protected
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'content_section',
			array(
				'label' => __( 'Content', 'domain-for-sale' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'domain_for_sale_listing',
			array(
				'label'       => __( 'Domain For Sale - Listing', 'domain-for-sale' ),
				'type'        => \Elementor\Controls_Manager::SELECT2,
				'label_block' => true,
				'default'     => '',
				'options'     => $this->domain_for_sale_listing_list(),
			)
		);

		$this->end_controls_section();

	}

	/**
	 * Render listing widget output on the frontend.
	 *
	 * @since 3.6.0
	 * @access protected
	 */
	protected function render() {
		$settings                = $this->get_settings_for_display();
		$domain_for_sale_listing = $settings['domain_for_sale_listing'];

		if ( '' === $domain_for_sale_listing ) {
			echo '<div style="text-align: center; margin-top: 0; padding: 10px" class="elementor-add-section-drag-title">' . esc_html__( 'Select a listing', 'domain-for-sale' ) . '</div>';
			return;
		}

		$listing_id = (int) $domain_for_sale_listing;

		echo do_shortcode( '[domain_listing id="' . esc_attr( $listing_id ) . '"]' );
	}
}
