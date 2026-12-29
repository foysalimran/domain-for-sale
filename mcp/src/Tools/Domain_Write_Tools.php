<?php
/**
 * Write tools for domains: create or change one, set its sale status,
 * import a pasted list, and (Pro) change many at once.
 *
 * Every save goes through the edition's PostStore, so the editor's rules
 * apply: required name, no duplicate names, category terms, the free
 * edition's Pro gate, indexed meta. New domains are drafts unless the call
 * says otherwise; every tool takes dry_run, and the ones that change many
 * domains have it on by default.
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

final class Domain_Write_Tools {

	/**
	 * Named parameters of upsert-domain and the field each one sets.
	 */
	const NAMED = array(
		'sale_method'         => 'sale_method',
		'sale_status'         => 'sale_status',
		'asking_price'        => 'asking_price',
		'reduced_price'       => 'reduced_price',
		'minimum_offer'       => 'minimum_offer',
		'accept_below_asking' => 'accept_below_asking',
		'tagline'             => 'listing_tagline',
		'description'         => 'domain_description',
		'featured'            => 'featured',
		'sold_date'           => 'sold_date',
	);

	/**
	 * Fields bulk-update-domains may set (a subset of PostStore::BULK_EDITABLE).
	 */
	const BULK_SET = array( 'sale_method', 'sale_status', 'asking_price', 'reduced_price', 'minimum_offer', 'accept_below_asking', 'featured', 'sold_date' );

	/**
	 * Tool upsert-domain.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function upsert_domain( $input ) {
		$in     = Helper::input( $input );
		$values = isset( $in['values'] ) && is_array( $in['values'] ) ? $in['values'] : array();
		foreach ( self::NAMED as $param => $field ) {
			if ( array_key_exists( $param, $in ) ) {
				if ( array_key_exists( $field, $values ) ) {
					return Helper::error( 'invalid_param', "Send {$param} or values.{$field}, not both.", array(), array( $param ) );
				}
				$values[ $field ] = $in[ $param ];
			}
		}
		return self::save( $in, $values, ! empty( $in['dry_run'] ) );
	}

	/**
	 * Tool set-sale-status.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function set_sale_status( $input ) {
		$in = Helper::input( $input );
		if ( empty( $in['domain_id'] ) && empty( $in['domain'] ) ) {
			return Helper::error( 'invalid_param', 'Send domain_id or domain.', array(), array( 'domain_id', 'domain' ) );
		}
		$id = Domain_Tools::resolve( $in );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$model  = Domain_Tools::model();
		$values = array( 'sale_status' => (string) ( $in['sale_status'] ?? '' ) );
		if ( $model::STATUS_SOLD === $values['sale_status'] ) {
			$values['sold_date'] = isset( $in['sold_date'] ) ? (string) $in['sold_date'] : wp_date( 'Y-m-d' );
		} elseif ( isset( $in['sold_date'] ) ) {
			return Helper::error( 'invalid_param', 'sold_date is only for sale_status sold.', array(), array( 'sold_date' ) );
		}
		return self::save( array( 'domain_id' => $id ), $values, ! empty( $in['dry_run'] ) );
	}

	/**
	 * Tool import-domains.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function import_domains( $input ) {
		$in    = Helper::input( $input );
		$dry   = ! array_key_exists( 'dry_run', $in ) || ! empty( $in['dry_run'] );
		$items = isset( $in['items'] ) && is_array( $in['items'] ) ? array_values( $in['items'] ) : array();
		if ( isset( $in['text'] ) && '' !== trim( (string) $in['text'] ) ) {
			foreach ( preg_split( '/\r\n|\r|\n/', (string) $in['text'] ) as $line ) {
				$line = trim( (string) preg_replace( '/\s+/', ' ', str_replace( array( ',', ';', "\t" ), ' ', $line ) ) );
				if ( '' === $line || 0 === strpos( $line, '#' ) ) {
					continue;
				}
				$parts = explode( ' ', $line );
				$item  = array(
					'domain' => $parts[0],
					'line'   => $line,
				);
				$price = isset( $parts[1] ) ? str_replace( array( '$', '€', '£' ), '', $parts[1] ) : '';
				if ( '' !== $price ) {
					$item['price'] = $price;
				}
				$items[] = $item;
			}
		}
		if ( ! $items ) {
			return Helper::error( 'invalid_param', 'Send items or text.', array(), array( 'items', 'text' ) );
		}
		if ( count( $items ) > Writer::BULK_MAX ) {
			return Helper::error( 'too_many', sprintf( 'At most %d domains per call; got %d. Split the list.', Writer::BULK_MAX, count( $items ) ), array(), array( 'items' ) );
		}
		$status = Writer::status( $in, 'draft' );
		if ( is_wp_error( $status ) ) {
			return $status;
		}
		$category = null;
		if ( isset( $in['category'] ) && '' !== (string) $in['category'] ) {
			$category = Domain_Tools::term_id( $in['category'], 'category' );
			if ( is_wp_error( $category ) ) {
				return $category;
			}
		}

		$model    = Domain_Tools::model();
		$registry = Host::cls( 'Includes\DomainRegistry' );
		$seen     = array();
		$create   = array();
		$skipped  = array();
		foreach ( $items as $item ) {
			$item = is_array( $item ) ? $item : array( 'domain' => (string) $item );
			$name = Writer::domain_name( (string) ( $item['domain'] ?? '' ) );
			if ( is_wp_error( $name ) ) {
				$skipped[] = array(
					'domain' => (string) ( $item['line'] ?? $item['domain'] ?? '' ),
					'reason' => 'not a domain name',
				);
				continue;
			}
			if ( isset( $seen[ $name ] ) ) {
				$skipped[] = array(
					'domain' => $name,
					'reason' => 'twice in the list',
				);
				continue;
			}
			$seen[ $name ] = true;
			$existing      = $registry ? (int) $registry::find( $name ) : 0;
			if ( $existing > 0 ) {
				$skipped[] = array(
					'domain'      => $name,
					'reason'      => 'already exists',
					'existing_id' => $existing,
				);
				continue;
			}
			$price  = isset( $item['price'] ) ? Helper::amount( $item['price'] ) : null;
			$method = isset( $item['sale_method'] ) ? (string) $item['sale_method'] : ( $price ? $model::SALE_FIXED : $model::SALE_OFFER );
			$values = array(
				'domain_name' => $name,
				'sale_method' => $method,
			);
			if ( $price ) {
				$values['asking_price'] = $price;
			}
			$checked = Writer::check( 'domains', $values, 'items' );
			if ( ! is_wp_error( $checked ) ) {
				$checked = self::edition_rules( $checked );
			}
			if ( is_wp_error( $checked ) ) {
				$data      = json_decode( $checked->get_error_message(), true );
				$skipped[] = array(
					'domain' => $name,
					'reason' => (string) ( $data['error']['message'] ?? 'invalid' ),
				);
				continue;
			}
			if ( $category ) {
				$checked['domain_categories'] = array( $category );
			}
			$create[ $name ] = $checked;
		}

		$created = array();
		if ( ! $dry ) {
			$store = Host::edition()->store();
			foreach ( $create as $name => $values ) {
				$id = $store->create(
					'domains',
					array(
						'status'  => $status,
						'options' => array_merge( self::defaults(), Writer::sanitize( 'domains', $values ) ),
					)
				);
				if ( is_wp_error( $id ) ) {
					$skipped[] = array(
						'domain' => $name,
						'reason' => $id->get_error_message(),
					);
					continue;
				}
				$created[] = array(
					'id'     => (int) $id,
					'domain' => $name,
				);
			}
		}

		$out = array(
			'dry_run' => $dry,
			'status'  => $status,
			'counts'  => array(
				'create'  => $dry ? count( $create ) : count( $created ),
				'skipped' => count( $skipped ),
			),
			'skipped' => $skipped,
		);
		if ( $dry ) {
			$out['would_create'] = array();
			foreach ( $create as $name => $values ) {
				$out['would_create'][] = array(
					'domain'      => $name,
					'sale_method' => $values['sale_method'],
					'price'       => $values['asking_price'] ?? null,
				);
			}
			$out['next'] = 'Show this list to the user. After a clear yes, call again with the same list and dry_run false.';
		} else {
			$out['created'] = $created;
			$out['next']    = 'draft' === $status ? 'The new domains are drafts: nothing is public until they are published.' : 'The new domains are ' . $status . '.';
		}
		return $out;
	}

	/**
	 * Tool bulk-update-domains (Pro: the edition's PostStore has bulk_edit).
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function bulk_update_domains( $input ) {
		$in    = Helper::input( $input );
		$dry   = ! array_key_exists( 'dry_run', $in ) || ! empty( $in['dry_run'] );
		$store = Host::edition()->store();
		if ( ! method_exists( $store, 'bulk_edit' ) ) {
			return Helper::error( 'pro_only', 'Changing many domains at once needs Domain For Sale Pro. Change them one at a time with upsert-domain.' );
		}
		$ids = array_values( array_unique( array_map( 'intval', (array) ( $in['domain_ids'] ?? array() ) ) ) );
		if ( ! $ids ) {
			return Helper::error( 'invalid_param', 'Send domain_ids.', array(), array( 'domain_ids' ) );
		}
		if ( count( $ids ) > Writer::BULK_MAX ) {
			return Helper::error( 'too_many', sprintf( 'At most %d domains per call.', Writer::BULK_MAX ), array(), array( 'domain_ids' ) );
		}
		$set = isset( $in['set'] ) && is_array( $in['set'] ) ? $in['set'] : array();
		$bad = array_values( array_diff( array_keys( $set ), self::BULK_SET ) );
		if ( $bad ) {
			return Helper::error( 'invalid_param', 'set cannot change: ' . implode( ', ', $bad ) . '.', array( 'allowed' => self::BULK_SET ), array( 'set' ) );
		}
		$set = $set ? Writer::check( 'domains', $set, 'set' ) : array();
		if ( is_wp_error( $set ) ) {
			return $set;
		}
		$set = $set ? Writer::sanitize( 'domains', $set ) : array();
		$add = array();
		$rem = array();
		foreach ( array( 'add_categories' => &$add, 'remove_categories' => &$rem ) as $key => &$list ) {
			foreach ( (array) ( $in[ $key ] ?? array() ) as $ref ) {
				$term = Domain_Tools::term_id( $ref, $key );
				if ( is_wp_error( $term ) ) {
					return $term;
				}
				$list[] = $term;
			}
		}
		unset( $list );
		$status = isset( $in['status'] ) ? (string) $in['status'] : '';
		if ( '' !== $status && ! in_array( $status, array( 'publish', 'draft' ), true ) ) {
			return Helper::error( 'invalid_param', 'status can be publish or draft.', array( 'allowed' => array( 'publish', 'draft' ) ), array( 'status' ) );
		}
		if ( ! $set && ! $add && ! $rem && '' === $status ) {
			return Helper::error( 'invalid_param', 'Nothing to change: send set, add_categories, remove_categories or status.', array(), array( 'set' ) );
		}

		$type    = Domain_Tools::post_type();
		$tax     = (string) Host::constant( 'Includes\DomainModel', 'TAXONOMY', 'domain_category' );
		$changes = array();
		$skipped = array();
		$valid   = array();
		foreach ( $ids as $id ) {
			if ( get_post_type( $id ) !== $type || 'trash' === get_post_status( $id ) ) {
				$skipped[] = array(
					'id'     => $id,
					'reason' => 'not a domain, or in the trash',
				);
				continue;
			}
			$valid[] = $id;
			$o       = Domain_Tools::options( $id );
			$diff    = Writer::diff( $o, $set );
			$cats    = wp_get_object_terms( $id, $tax, array( 'fields' => 'ids' ) );
			$cats    = is_wp_error( $cats ) ? array() : array_map( 'intval', $cats );
			$new     = array_values( array_diff( array_unique( array_merge( $cats, $add ) ), $rem ) );
			sort( $cats );
			sort( $new );
			if ( $cats !== $new ) {
				$diff['categories'] = array(
					'before' => $cats,
					'after'  => $new,
				);
			}
			if ( '' !== $status && get_post_status( $id ) !== $status ) {
				$diff['status'] = array(
					'before' => get_post_status( $id ),
					'after'  => $status,
				);
			}
			$changes[] = array(
				'id'      => $id,
				'domain'  => (string) ( $o['domain_name'] ?? '' ),
				'changes' => $diff,
			);
		}

		if ( ! $dry && $valid ) {
			if ( $set ) {
				$r = $store->bulk_edit( 'domains', $valid, $set, 'replace' );
				if ( is_wp_error( $r ) ) {
					return Writer::store_error( $r );
				}
			}
			if ( $add ) {
				$store->bulk_edit( 'domains', $valid, array( 'domain_categories' => $add ), 'add' );
			}
			if ( $rem ) {
				$store->bulk_edit( 'domains', $valid, array( 'domain_categories' => $rem ), 'remove' );
			}
			if ( '' !== $status ) {
				$store->bulk_action( 'domains', $status, $valid );
			}
		}

		$changed = count(
			array_filter(
				$changes,
				static function ( $c ) {
					return (bool) $c['changes'];
				}
			)
		);
		return array(
			'dry_run' => $dry,
			'counts'  => array(
				'domains'  => count( $valid ),
				'changing' => $changed,
				'skipped'  => count( $skipped ),
			),
			'domains' => $changes,
			'skipped' => $skipped,
			'next'    => $dry ? 'Show these changes to the user. After a clear yes, call again with dry_run false.' : 'Saved.',
		);
	}

	// ─── Shared ────────────────────────────────────────────────────────────

	/**
	 * Create or update one domain from checked values.
	 *
	 * @param array $in     Input (domain_id, domain, title, status, categories).
	 * @param array $values field id => value.
	 * @param bool  $dry    Save nothing.
	 * @return array|\WP_Error
	 */
	private static function save( array $in, array $values, $dry ) {
		$store = Host::edition()->store();
		$id    = 0;
		if ( ! empty( $in['domain_id'] ) ) {
			$id = Domain_Tools::resolve( array( 'domain_id' => $in['domain_id'] ) );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
		}

		if ( isset( $in['domain'] ) ) {
			$name = Writer::domain_name( (string) $in['domain'] );
			if ( is_wp_error( $name ) ) {
				return $name;
			}
			$values['domain_name'] = $name;
		} elseif ( ! $id ) {
			return Helper::error( 'invalid_param', 'A new domain needs domain (its name). To change one, send domain_id.', array(), array( 'domain' ) );
		}
		if ( isset( $in['categories'] ) ) {
			$terms = array();
			foreach ( (array) $in['categories'] as $ref ) {
				$term = Domain_Tools::term_id( $ref, 'categories' );
				if ( is_wp_error( $term ) ) {
					return Helper::error( 'invalid_param', 'Unknown category ' . wp_json_encode( $ref ) . '.', array( 'next' => 'Create it with upsert-category, or pick one from list-categories.' ), array( 'categories' ) );
				}
				$terms[] = $term;
			}
			$values['domain_categories'] = array_values( array_unique( $terms ) );
		}

		$values = Writer::check( 'domains', $values, 'values' );
		if ( is_wp_error( $values ) ) {
			return $values;
		}
		$values = self::edition_rules( $values );
		if ( is_wp_error( $values ) ) {
			return $values;
		}
		$status = Writer::status( $in, $id ? '' : 'draft' );
		if ( is_wp_error( $status ) ) {
			return $status;
		}

		$registry = Host::cls( 'Includes\DomainRegistry' );
		if ( isset( $values['domain_name'] ) && $registry ) {
			$other = (int) $registry::find( $values['domain_name'], $id );
			if ( $other > 0 ) {
				return Helper::error( 'conflict', 'A domain with that name already exists.', array( 'existing_id' => $other, 'next' => 'Change that one with upsert-domain and its domain_id.' ), array( 'domain' ) );
			}
		}

		$clean  = Writer::sanitize( 'domains', $values );
		$before = $id ? Domain_Tools::options( $id ) : array();
		if ( $id ) {
			$tax                         = (string) Host::constant( 'Includes\DomainModel', 'TAXONOMY', 'domain_category' );
			$cats                        = wp_get_object_terms( $id, $tax, array( 'fields' => 'ids' ) );
			$before['domain_categories'] = is_wp_error( $cats ) ? array() : array_map( 'intval', $cats );
		}
		$changes = Writer::diff( $before, $clean );
		if ( isset( $in['title'] ) && ( ! $id || Helper::title( $id ) !== (string) $in['title'] ) ) {
			$changes['title'] = array(
				'before' => $id ? Helper::title( $id ) : null,
				'after'  => (string) $in['title'],
			);
		}
		if ( '' !== $status && ( ! $id || get_post_status( $id ) !== $status ) ) {
			$changes['status'] = array(
				'before' => $id ? get_post_status( $id ) : null,
				'after'  => $status,
			);
		}

		$action = $id ? 'update' : 'create';
		if ( $dry || ( $id && ! $changes ) ) {
			return array(
				'dry_run' => $dry,
				'action'  => $id && ! $changes ? 'none' : $action,
				'changes' => $changes,
				'next'    => $dry ? 'Nothing was saved. Call again without dry_run to save.' : 'Nothing to change.',
			);
		}

		$params = array();
		if ( isset( $in['title'] ) ) {
			$params['title'] = (string) $in['title'];
		}
		if ( '' !== $status ) {
			$params['status'] = $status;
		}
		$field_changes = array_diff_key( $changes, array( 'title' => 1, 'status' => 1 ) );
		if ( ! $id || $field_changes ) {
			// The whole blob, as the editor sends it: stored (or default)
			// values with the changes on top. Categories are sent only when
			// they change; PostStore leaves the terms alone otherwise.
			$base = $id ? Domain_Tools::options( $id ) : self::defaults();
			unset( $base['domain_categories'] );
			$params['options'] = array_merge( $base, $clean );
		}

		$result = $id ? $store->update( 'domains', $id, $params ) : $store->create( 'domains', $params );
		if ( is_wp_error( $result ) ) {
			return Writer::store_error( $result );
		}
		$id  = (int) $result;
		$row = Domain_Tools::row( $id, Domain_Tools::options( $id ), false );
		return array(
			'dry_run' => false,
			'action'  => $action,
			'domain'  => $row,
			'changes' => $changes,
			'next'    => 'publish' === $row['status'] ? 'Saved. It is public.' : 'Saved as ' . $row['status'] . ': nothing is public until it is published (status publish; confirm with the user first).',
		);
	}

	/**
	 * Rules of the running edition beyond the field list: free cannot sell
	 * by auction.
	 *
	 * @param array $values Checked values.
	 * @return array|\WP_Error
	 */
	private static function edition_rules( array $values ) {
		$model = Domain_Tools::model();
		if ( isset( $values['sale_method'] ) && $model::SALE_BIDS === $values['sale_method'] && 'free' === Host::edition()->edition() ) {
			return Helper::error( 'pro_only', 'Selling by auction (accepting_bids) needs Domain For Sale Pro.', array(), array( 'sale_method' ) );
		}
		return $values;
	}

	/**
	 * The domain editor's defaults: what a new domain starts from.
	 *
	 * @return array
	 */
	private static function defaults() {
		$out = array();
		foreach ( Writer::fields( 'domains' ) as $id => $field ) {
			$out[ $id ] = $field['default'];
		}
		unset( $out['domain_categories'] );
		return $out;
	}
}
