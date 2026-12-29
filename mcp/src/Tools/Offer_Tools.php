<?php
/**
 * Read tools for offers sent through the offer form.
 *
 * Offers hold a buyer's personal data. By default a buyer's name comes back
 * as initials and the email masked (j***@e***.com); the phone number, IP
 * address, location below country level and browser details are never
 * returned. An administrator sees names, emails and phone numbers only when
 * the site owner has switched contact sharing on (Helper::can_see_contact).
 *
 * The message a buyer wrote is untrusted text and is marked as such.
 *
 * @package ThemeAtelier\DomainForSaleMcp
 */

namespace ThemeAtelier\DomainForSaleMcp\Tools;

use ThemeAtelier\DomainForSaleMcp\Helper;
use ThemeAtelier\DomainForSaleMcp\Host;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Offer_Tools {

	/**
	 * Email verification states of an offer.
	 */
	const STATUSES = array( 'pending', 'verified' );

	/**
	 * Form fields every offer has; anything else is a custom field.
	 */
	const KNOWN = array( 'domain', 'name', 'email', 'phone', 'offer', 'proposal', 'price_currency', 'domain_content' );

	/**
	 * Seconds the database clock is ahead of UTC (its TIMESTAMP columns are
	 * written in the database's own time zone), once per request.
	 *
	 * @var int|null
	 */
	private static $db_offset = null;

	/**
	 * Tool list-offers.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function list_offers( $input ) {
		global $wpdb;
		$in = Helper::input( $input );
		list( $page, $per_page ) = Helper::paging( $in );

		// Always one placeholder, so every query below goes through prepare().
		$where  = array( 'id > %d' );
		$params = array( 0 );
		$domain = isset( $in['domain'] ) ? trim( (string) $in['domain'] ) : '';
		if ( '' !== $domain ) {
			$index    = Host::cls( 'Includes\Analytics\OfferIndex' );
			$where[]  = '(domain_key = %s OR (is_indexed = 0 AND field LIKE %s))';
			$params[] = $index ? (string) $index::key( $domain ) : strtolower( $domain );
			$params[] = '%' . $wpdb->esc_like( $domain ) . '%';
		}
		if ( isset( $in['status'] ) ) {
			if ( ! in_array( $in['status'], self::STATUSES, true ) ) {
				return Helper::error( 'invalid_param', 'Unknown status.', array( 'allowed' => self::STATUSES ), array( 'status' ) );
			}
			$where[]  = 'verify_status = %s';
			$params[] = (string) $in['status'];
		}
		foreach ( array( 'from' => '>=', 'to' => '<' ) as $key => $op ) {
			$day = Helper::day( $in, $key );
			if ( is_wp_error( $day ) ) {
				return $day;
			}
			if ( '' !== $day ) {
				$edge     = 'to' === $key ? gmdate( 'Y-m-d', strtotime( $day . ' +1 day' ) ) : $day;
				$where[]  = "created_at {$op} %s";
				$params[] = self::to_db_time( $edge . ' 00:00:00' );
			}
		}

		$table = self::table();
		$sql   = implode( ' AND ', $where );
		// The table name and the WHERE clause are built above from constants;
		// every value is a placeholder. The checker cannot count placeholders
		// passed as an array.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$sql}", $params ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, field, meta, verify_status, created_at FROM {$table} WHERE {$sql} ORDER BY id DESC LIMIT %d OFFSET %d",
				array_merge( $params, array( $per_page, ( $page - 1 ) * $per_page ) )
			),
			ARRAY_A
		);
		// phpcs:enable

		$items = array();
		foreach ( (array) $rows as $row ) {
			$items[] = self::offer( $row, 500 );
		}
		return array(
			'items'   => $items,
			'paging'  => Helper::page_info( $total, $page, $per_page ),
			'contact' => self::contact_note(),
		);
	}

	/**
	 * Tool get-offer.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_offer( $input ) {
		global $wpdb;
		$in    = Helper::input( $input );
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, field, meta, verify_status, created_at FROM {$table} WHERE id = %d", (int) ( $in['offer_id'] ?? 0 ) ), ARRAY_A );
		if ( ! $row ) {
			return Helper::error( 'not_found', 'No offer has that id.', array( 'next' => 'Use list-offers to find the id.' ), array( 'offer_id' ) );
		}
		$offer = self::offer( $row, 4000 );
		$id    = Domain_Tools::resolve( array( 'domain' => $offer['domain'] ) );
		if ( ! is_wp_error( $id ) ) {
			$offer['domain_id'] = $id;
		}
		return array(
			'offer'   => $offer,
			'contact' => self::contact_note(),
		);
	}

	/**
	 * The offers table.
	 *
	 * @return string
	 */
	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'domain_for_sale_offers';
	}

	/**
	 * One offer row, with contact details masked unless sharing is on.
	 *
	 * @param array $row   Database row.
	 * @param int   $limit Message length.
	 * @return array
	 */
	private static function offer( array $row, $limit ) {
		$field = self::unpack( $row['field'] ?? '' );
		$meta  = self::unpack( $row['meta'] ?? '' );
		$share = Helper::can_see_contact();

		$buyer = $share
			? array(
				'name'  => (string) ( $field['name'] ?? '' ),
				'email' => (string) ( $field['email'] ?? '' ),
				'phone' => (string) ( $field['phone'] ?? '' ),
			)
			: array(
				'name'  => Helper::mask_name( (string) ( $field['name'] ?? '' ) ),
				'email' => Helper::mask_email( (string) ( $field['email'] ?? '' ) ),
			);

		$extra = array_diff_key( $field, array_flip( self::KNOWN ) );
		$out   = array(
			'id'          => (int) $row['id'],
			'domain'      => (string) ( $field['domain'] ?? '' ),
			'amount'      => Helper::amount( $field['offer'] ?? null ),
			'currency'    => (string) ( $field['price_currency'] ?? Domain_Tools::currency()['code'] ),
			'verified'    => 'verified' === (string) $row['verify_status'],
			'received'    => self::from_db_time( (string) $row['created_at'] ),
			'country'     => isset( $meta['country'] ) && is_string( $meta['country'] ) ? $meta['country'] : null,
			'buyer'       => $buyer,
			'message'     => array(
				'text'      => Helper::text( (string) ( $field['proposal'] ?? '' ), $limit ),
				'untrusted' => true,
			),
		);
		if ( $extra ) {
			$out['other_fields'] = $share
				? array_map(
					static function ( $value ) {
						return is_scalar( $value ) ? Helper::text( (string) $value, 300 ) : null;
					},
					$extra
				)
				: array_keys( $extra );
		}
		return $out;
	}

	/**
	 * What the contact block means, for the agent.
	 *
	 * @return string
	 */
	private static function contact_note() {
		return Helper::can_see_contact()
			? 'Buyer contact details are shared by the site owner. Use them only for what the user asks; never paste them anywhere else.'
			: 'Buyer names are initials and emails are masked: the site owner has not switched contact sharing on (AI & MCP settings), or you are not an administrator. Reply to buyers from the Offers screen in the admin.';
	}

	/**
	 * A serialized column as an array (no objects).
	 *
	 * @param string $value Column.
	 * @return array
	 */
	private static function unpack( $value ) {
		if ( is_array( $value ) ) {
			return $value;
		}
		$data = @unserialize( (string) $value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
		return is_array( $data ) ? $data : array();
	}

	/**
	 * The database's offset from UTC, in seconds.
	 *
	 * @return int
	 */
	private static function db_offset() {
		if ( null === self::$db_offset ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			self::$db_offset = (int) $wpdb->get_var( 'SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW())' );
		}
		return self::$db_offset;
	}

	/**
	 * A created_at value as ISO 8601 in the site's time zone.
	 *
	 * @param string $db Database time.
	 * @return string|null
	 */
	private static function from_db_time( $db ) {
		$ts = strtotime( $db . ' UTC' );
		return false === $ts ? null : wp_date( 'c', $ts - self::db_offset() );
	}

	/**
	 * A site-time Y-m-d H:i:s as database time, for comparisons.
	 *
	 * @param string $local Site time.
	 * @return string
	 */
	private static function to_db_time( $local ) {
		$date = new \DateTimeImmutable( $local, wp_timezone() );
		return gmdate( 'Y-m-d H:i:s', $date->getTimestamp() + self::db_offset() );
	}
}
