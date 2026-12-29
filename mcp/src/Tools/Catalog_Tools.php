<?php
/**
 * Read tools for domain categories and listings (the [domain_listing]
 * shortcode pages that show many domains).
 *
 * @package ThemeAtelier\DomainForSaleMcp
 */

namespace ThemeAtelier\DomainForSaleMcp\Tools;

use ThemeAtelier\DomainForSaleMcp\Helper;
use ThemeAtelier\DomainForSaleMcp\Host;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Catalog_Tools {

	/**
	 * Listing post type and its two meta blobs.
	 */
	const LISTING_TYPE    = 'domain_listing';
	const LISTING_LAYOUTS = 'listing_layouts';
	const LISTING_OPTIONS = 'listing_template_options';

	/**
	 * Post statuses a list may ask for.
	 */
	const STATUSES = array( 'any', 'publish', 'draft', 'pending', 'private', 'trash' );

	/**
	 * Tool list-categories.
	 *
	 * @param mixed $input Input.
	 * @return array
	 */
	public static function list_categories( $input ) {
		$in = Helper::input( $input );
		list( $page, $per_page ) = Helper::paging( $in, 50 );
		$tax  = (string) Host::constant( 'Includes\DomainModel', 'TAXONOMY', 'domain_category' );
		$args = array(
			'taxonomy'   => $tax,
			'hide_empty' => false,
			'orderby'    => 'name',
		);
		if ( isset( $in['search'] ) && '' !== (string) $in['search'] ) {
			$args['search'] = (string) $in['search'];
		}
		$total = (int) wp_count_terms( $args );
		$terms = get_terms(
			array_merge(
				$args,
				array(
					'number' => $per_page,
					'offset' => ( $page - 1 ) * $per_page,
				)
			)
		);

		$items = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$items[] = array(
				'id'           => (int) $term->term_id,
				'name'         => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
				'slug'         => $term->slug,
				'parent'       => (int) $term->parent,
				'description'  => Helper::text( $term->description, 300 ),
				'domain_count' => self::domain_count( (int) $term->term_id, $tax ),
			);
		}
		return array(
			'items'  => $items,
			'paging' => Helper::page_info( $total, $page, $per_page ),
		);
	}

	/**
	 * Tool list-listings.
	 *
	 * @param mixed $input Input.
	 * @return array
	 */
	public static function list_listings( $input ) {
		$in = Helper::input( $input );
		list( $page, $per_page ) = Helper::paging( $in );
		$status = isset( $in['status'] ) && in_array( $in['status'], self::STATUSES, true ) ? $in['status'] : 'any';
		$args   = array(
			'post_type'      => self::LISTING_TYPE,
			'post_status'    => $status,
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		);
		if ( isset( $in['search'] ) && '' !== (string) $in['search'] ) {
			$args['s'] = (string) $in['search'];
		}
		$query = new \WP_Query( $args );
		$items = array();
		foreach ( $query->posts as $post ) {
			$items[] = self::listing_row( $post );
		}
		return array(
			'items'  => $items,
			'paging' => Helper::page_info( (int) $query->found_posts, $page, $per_page ),
		);
	}

	/**
	 * Tool get-listing.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_listing( $input ) {
		$in   = Helper::input( $input );
		$post = get_post( isset( $in['listing_id'] ) ? (int) $in['listing_id'] : 0 );
		if ( ! $post || self::LISTING_TYPE !== $post->post_type ) {
			return Helper::error( 'not_found', 'No listing has that id.', array( 'next' => 'Use list-listings to find the id.' ), array( 'listing_id' ) );
		}
		$layouts = get_post_meta( $post->ID, self::LISTING_LAYOUTS, true );
		$options = get_post_meta( $post->ID, self::LISTING_OPTIONS, true );
		return array(
			'listing' => self::listing_row( $post ),
			'layouts' => is_array( $layouts ) ? $layouts : array(),
			'options' => is_array( $options ) ? $options : array(),
		);
	}

	/**
	 * One listing as a row.
	 *
	 * @param \WP_Post $post Listing.
	 * @return array
	 */
	private static function listing_row( \WP_Post $post ) {
		return array(
			'id'        => (int) $post->ID,
			'title'     => Helper::title( $post ),
			'status'    => $post->post_status,
			'shortcode' => '[domain_listing id="' . (int) $post->ID . '"]',
			'modified'  => Helper::iso( $post->post_modified_gmt, true ),
		);
	}

	/**
	 * Domains (not templates) in a category, any status but trash.
	 *
	 * The term's own count also counts templates, which share the taxonomy.
	 *
	 * @param int    $term_id Term id.
	 * @param string $tax     Taxonomy.
	 * @return int
	 */
	private static function domain_count( $term_id, $tax ) {
		$query = new \WP_Query(
			array(
				'post_type'      => Domain_Tools::post_type(),
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy'         => $tax,
						'terms'            => array( $term_id ),
						'include_children' => false,
					),
				),
			)
		);
		return (int) $query->found_posts;
	}
}
