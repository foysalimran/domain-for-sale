<?php
/**
 * Write tools for domain categories and listings.
 *
 * @package ThemeAtelier\DomainForSaleMcp
 */

namespace ThemeAtelier\DomainForSaleMcp\Tools;

use ThemeAtelier\DomainForSaleMcp\Helper;
use ThemeAtelier\DomainForSaleMcp\Host;
use ThemeAtelier\DomainForSaleMcp\Writer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Catalog_Write_Tools {

	/**
	 * Whether the current user may create and edit domain categories.
	 *
	 * @return bool
	 */
	public static function can_edit_terms() {
		$tax = get_taxonomy( (string) Host::constant( 'Includes\DomainModel', 'TAXONOMY', 'domain_category' ) );
		return Helper::can_manage() && $tax && current_user_can( $tax->cap->edit_terms );
	}

	/**
	 * Tool upsert-category.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function upsert_category( $input ) {
		$in  = Helper::input( $input );
		$dry = ! empty( $in['dry_run'] );
		$tax = (string) Host::constant( 'Includes\DomainModel', 'TAXONOMY', 'domain_category' );
		$id  = isset( $in['term_id'] ) ? (int) $in['term_id'] : 0;

		$term = null;
		if ( $id ) {
			$term = get_term( $id, $tax );
			if ( ! $term instanceof \WP_Term ) {
				return Helper::error( 'not_found', 'No category has that id.', array( 'next' => 'Use list-categories.' ), array( 'term_id' ) );
			}
		}
		$args = array();
		if ( isset( $in['name'] ) ) {
			$name = trim( wp_strip_all_tags( (string) $in['name'] ) );
			if ( '' === $name ) {
				return Helper::error( 'invalid_param', 'name cannot be empty.', array(), array( 'name' ) );
			}
			$same = get_term_by( 'name', $name, $tax );
			if ( $same && (int) $same->term_id !== $id ) {
				return Helper::error( 'conflict', 'A category with that name already exists.', array( 'existing_id' => (int) $same->term_id ), array( 'name' ) );
			}
			$args['name'] = $name;
		} elseif ( ! $id ) {
			return Helper::error( 'invalid_param', 'A new category needs name.', array(), array( 'name' ) );
		}
		if ( isset( $in['slug'] ) ) {
			$args['slug'] = sanitize_title( (string) $in['slug'] );
		}
		if ( isset( $in['description'] ) ) {
			$args['description'] = sanitize_textarea_field( (string) $in['description'] );
		}
		if ( isset( $in['parent'] ) ) {
			$parent = 0;
			if ( ! in_array( $in['parent'], array( 0, '0', '' ), true ) ) {
				$parent = Domain_Tools::term_id( $in['parent'], 'parent' );
				if ( is_wp_error( $parent ) ) {
					return $parent;
				}
				if ( $id && $parent === $id ) {
					return Helper::error( 'invalid_param', 'A category cannot be its own parent.', array(), array( 'parent' ) );
				}
			}
			$args['parent'] = $parent;
		}

		$before  = $term ? array(
			'name'        => $term->name,
			'slug'        => $term->slug,
			'description' => $term->description,
			'parent'      => (int) $term->parent,
		) : array();
		$changes = Writer::diff( $before, $args );
		if ( $dry || ( $id && ! $changes ) ) {
			return array(
				'dry_run' => $dry,
				'action'  => $id && ! $changes ? 'none' : ( $id ? 'update' : 'create' ),
				'changes' => $changes,
			);
		}

		$result = $id ? wp_update_term( $id, $tax, $args ) : wp_insert_term( $args['name'], $tax, $args );
		if ( is_wp_error( $result ) ) {
			return Helper::error( 'save_failed', $result->get_error_message() );
		}
		$saved = get_term( (int) $result['term_id'], $tax );
		return array(
			'dry_run'  => false,
			'action'   => $id ? 'update' : 'create',
			'category' => array(
				'id'     => (int) $saved->term_id,
				'name'   => html_entity_decode( $saved->name, ENT_QUOTES, 'UTF-8' ),
				'slug'   => $saved->slug,
				'parent' => (int) $saved->parent,
			),
			'changes'  => $changes,
		);
	}

	/**
	 * Tool upsert-listing.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function upsert_listing( $input ) {
		$in    = Helper::input( $input );
		$dry   = ! empty( $in['dry_run'] );
		$store = Host::edition()->store();
		$id    = isset( $in['listing_id'] ) ? (int) $in['listing_id'] : 0;
		if ( $id && Catalog_Tools::LISTING_TYPE !== get_post_type( $id ) ) {
			return Helper::error( 'not_found', 'No listing has that id.', array( 'next' => 'Use list-listings.' ), array( 'listing_id' ) );
		}
		if ( ! $id && '' === trim( (string) ( $in['title'] ?? '' ) ) ) {
			return Helper::error( 'invalid_param', 'A new listing needs title.', array(), array( 'title' ) );
		}
		$status = Writer::status( $in, $id ? '' : 'publish' );
		if ( is_wp_error( $status ) ) {
			return $status;
		}

		$params  = array();
		$changes = array();
		foreach ( array( 'layouts' => Catalog_Tools::LISTING_LAYOUTS, 'options' => Catalog_Tools::LISTING_OPTIONS ) as $part => $meta ) {
			if ( ! isset( $in[ $part ] ) ) {
				continue;
			}
			if ( ! is_array( $in[ $part ] ) ) {
				return Helper::error( 'invalid_param', "{$part} must be an object of field id => value.", array(), array( $part ) );
			}
			$values = Writer::check( 'listing', $in[ $part ], $part, $part );
			if ( is_wp_error( $values ) ) {
				return $values;
			}
			$clean  = Writer::sanitize( 'listing', $values, $part );
			$stored = $id ? get_post_meta( $id, $meta, true ) : array();
			$stored = is_array( $stored ) ? $stored : array();
			foreach ( Writer::diff( $stored, $clean ) as $key => $change ) {
				$changes[ $part . '.' . $key ] = $change;
			}
			$base = $stored;
			if ( ! $id ) {
				$base = array();
				foreach ( Writer::fields( 'listing', $part ) as $fid => $field ) {
					$base[ $fid ] = $field['default'];
				}
			}
			$params[ $part ] = array_merge( $base, $clean );
		}
		if ( isset( $in['title'] ) && ( ! $id || Helper::title( $id ) !== (string) $in['title'] ) ) {
			$params['title']  = (string) $in['title'];
			$changes['title'] = array(
				'before' => $id ? Helper::title( $id ) : null,
				'after'  => (string) $in['title'],
			);
		}
		if ( '' !== $status && ( ! $id || get_post_status( $id ) !== $status ) ) {
			$params['status']  = $status;
			$changes['status'] = array(
				'before' => $id ? get_post_status( $id ) : null,
				'after'  => $status,
			);
		}

		if ( $dry || ( $id && ! $changes ) ) {
			return array(
				'dry_run' => $dry,
				'action'  => $id && ! $changes ? 'none' : ( $id ? 'update' : 'create' ),
				'changes' => $changes,
			);
		}
		if ( ! $id ) {
			foreach ( array( 'layouts', 'options' ) as $part ) {
				if ( ! isset( $params[ $part ] ) ) {
					$params[ $part ] = array();
					foreach ( Writer::fields( 'listing', $part ) as $fid => $field ) {
						$params[ $part ][ $fid ] = $field['default'];
					}
				}
			}
		}
		$result = $id ? $store->update( 'listing', $id, $params ) : $store->create( 'listing', $params );
		if ( is_wp_error( $result ) ) {
			return Writer::store_error( $result );
		}
		$id = (int) $result;
		return array(
			'dry_run'   => false,
			'action'    => isset( $in['listing_id'] ) ? 'update' : 'create',
			'listing'   => array(
				'id'     => $id,
				'title'  => Helper::title( $id ),
				'status' => (string) get_post_status( $id ),
			),
			'shortcode' => '[domain_listing id="' . $id . '"]',
			'changes'   => $changes,
			'next'      => 'Put the shortcode on a page to show the listing.',
		);
	}
}
