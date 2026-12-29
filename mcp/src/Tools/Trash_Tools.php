<?php
/**
 * Move domains and listings to the trash, and take them out again.
 *
 * Nothing is deleted permanently through MCP. PostStore::delete() deletes
 * for good when the post is already in the trash, so an item already there
 * is skipped, never passed on.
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

final class Trash_Tools {

	/**
	 * Item types and their REST type slug in PostStore.
	 */
	const TYPES = array(
		'domain'  => 'domains',
		'listing' => 'listing',
	);

	/**
	 * Tool trash-items.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function trash_items( $input ) {
		return self::run( Helper::input( $input ), true );
	}

	/**
	 * Tool restore-items.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function restore_items( $input ) {
		return self::run( Helper::input( $input ), false );
	}

	/**
	 * Trash or restore a list of items.
	 *
	 * @param array $in    Input.
	 * @param bool  $trash Trash (true) or restore (false).
	 * @return array|\WP_Error
	 */
	private static function run( array $in, $trash ) {
		$items = isset( $in['items'] ) && is_array( $in['items'] ) ? $in['items'] : array();
		if ( ! $items ) {
			return Helper::error( 'invalid_param', 'Send items.', array(), array( 'items' ) );
		}
		if ( count( $items ) > Writer::BULK_MAX ) {
			return Helper::error( 'too_many', sprintf( 'At most %d items per call.', Writer::BULK_MAX ), array(), array( 'items' ) );
		}
		// WordPress deletes for good instead of trashing when the trash is
		// switched off (EMPTY_TRASH_DAYS 0), and these tools never do that.
		if ( $trash && defined( 'EMPTY_TRASH_DAYS' ) && ! EMPTY_TRASH_DAYS ) {
			return Helper::error(
				'trash_disabled',
				'The trash is switched off on this site (EMPTY_TRASH_DAYS is 0), so WordPress would delete these items for good. Nothing was changed.',
				array( 'next' => 'To hide a domain or listing, set its status to draft instead. Deleting for good is only possible in the WordPress admin.' )
			);
		}
		// Trash: dry run unless dry_run is false. Restore undoes nothing
		// harmful, so it runs unless dry_run is true.
		$dry   = $trash ? ( ! array_key_exists( 'dry_run', $in ) || ! empty( $in['dry_run'] ) ) : ! empty( $in['dry_run'] );
		$store = Host::edition()->store();
		$done  = array();
		$skip  = array();
		$types = Domain_Tools::post_type();
		foreach ( $items as $item ) {
			$type = (string) ( $item['type'] ?? '' );
			$id   = (int) ( $item['id'] ?? 0 );
			$rest = self::TYPES[ $type ] ?? '';
			$want = 'domain' === $type ? $types : Catalog_Tools::LISTING_TYPE;
			if ( '' === $rest || get_post_type( $id ) !== $want ) {
				$skip[] = array(
					'type'   => $type,
					'id'     => $id,
					'reason' => 'not found',
				);
				continue;
			}
			$in_trash = 'trash' === get_post_status( $id );
			if ( $trash === $in_trash ) {
				$skip[] = array(
					'type'   => $type,
					'id'     => $id,
					'reason' => $trash ? 'already in the trash' : 'not in the trash',
				);
				continue;
			}
			$row = array(
				'type'  => $type,
				'id'    => $id,
				'title' => Helper::title( $id ),
			);
			if ( 'domain' === $type ) {
				$name          = (string) ( Domain_Tools::options( $id )['domain_name'] ?? '' );
				$row['domain'] = $name;
				$offers        = Host::cls( 'Includes\DomainOffers' );
				if ( $trash && $offers && '' !== $name ) {
					$row['offers_kept'] = (int) $offers::count_for_domain( $name );
				}
			}
			if ( ! $dry ) {
				// Checked again right before: a post already in the trash
				// would be deleted for good by PostStore::delete().
				if ( $trash && 'trash' !== get_post_status( $id ) ) {
					$result = $store->delete( $rest, $id, false );
				} elseif ( ! $trash && 'trash' === get_post_status( $id ) ) {
					$result = $store->restore( $rest, $id );
				} else {
					$result = new \WP_Error( 'skipped', 'status changed' );
				}
				if ( is_wp_error( $result ) ) {
					$skip[] = $row + array( 'reason' => $result->get_error_message() );
					continue;
				}
				$row['status'] = (string) get_post_status( $id );
			}
			$done[] = $row;
		}

		$verb = $trash ? 'trash' : 'restore';
		return array(
			'dry_run' => $dry,
			'counts'  => array(
				$verb     => count( $done ),
				'skipped' => count( $skip ),
			),
			'items'   => $done,
			'skipped' => $skip,
			'next'    => $dry
				? ( $trash ? 'Nothing was moved. Show this list to the user; after a clear yes, call again with dry_run false. Trashed domains stop showing on the site; their offers are kept.' : 'Nothing was restored. Call again without dry_run.' )
				: ( $trash ? 'Moved to the trash. restore-items, or the trash in the admin, brings them back.' : 'Restored. Restored posts come back as drafts in WordPress: publish them again if they were public.' ),
		);
	}
}
