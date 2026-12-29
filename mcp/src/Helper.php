<?php
/**
 * Shared pieces of the MCP tools: the error format, paging, result meta,
 * permissions, text clean-up and the masking of buyer contact details.
 *
 * @package ThemeAtelier\DomainForSaleMcp
 */

namespace ThemeAtelier\DomainForSaleMcp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Helper {

	/**
	 * Version of the result shapes, returned as meta.schema_version on every
	 * result. Bump the major version when a field is renamed, removed or
	 * changes meaning; adding a field needs no bump.
	 */
	const SCHEMA_VERSION = '1.0.0';

	/**
	 * Largest page a list tool returns.
	 */
	const MAX_PER_PAGE = 100;

	/**
	 * Option that lets the tools return buyers' names, emails and phone
	 * numbers ("yes"). Off by default: offers are returned with the contact
	 * details masked.
	 */
	const OPTION_SHARE_CONTACT = 'dfs_mcp_share_contact';

	/**
	 * Warnings collected while a tool runs (a value that was adjusted).
	 *
	 * @var string[]
	 */
	private static $warnings = array();

	// ─── Results and errors ────────────────────────────────────────────────

	/**
	 * A structured error. The message is JSON, so an agent reads the same
	 * shape for every failure: {"error": {"code", "message", "fields", "details"}}.
	 *
	 * @param string $code    Machine-readable code (invalid_param, not_found, …).
	 * @param string $message Plain sentence.
	 * @param array  $details Extra data: valid choices, a next step.
	 * @param array  $fields  Parameter names the error is about.
	 * @return \WP_Error
	 */
	public static function error( $code, $message, array $details = array(), array $fields = array() ) {
		$payload = array(
			'code'    => (string) $code,
			'message' => (string) $message,
		);
		if ( $fields ) {
			$payload['fields'] = array_values( array_map( 'strval', $fields ) );
		}
		if ( $details ) {
			$payload['details'] = $details;
		}
		$json = wp_json_encode( array( 'error' => $payload ) );
		return new \WP_Error( (string) $code, $json ? $json : (string) $message, $details );
	}

	/**
	 * Note an adjusted value; returned in meta.warnings.
	 *
	 * @param string $message Plain sentence.
	 * @return void
	 */
	public static function warn( $message ) {
		self::$warnings[] = (string) $message;
	}

	/**
	 * Add meta (schema version, edition, warnings) to a result.
	 *
	 * @param array $data Result.
	 * @return array
	 */
	public static function finish( array $data ) {
		$meta    = isset( $data['meta'] ) && is_array( $data['meta'] ) ? $data['meta'] : array();
		$edition = Host::edition();
		$meta    = array_merge(
			$meta,
			array(
				'schema_version' => self::SCHEMA_VERSION,
				'edition'        => $edition ? $edition->edition() : '',
			)
		);
		if ( self::$warnings ) {
			$meta['warnings'] = self::$warnings;
		}
		self::$warnings = array();
		$data['meta']   = $meta;
		return $data;
	}

	/**
	 * Start a tool call with no warnings left over from an earlier one.
	 *
	 * @return void
	 */
	public static function reset() {
		self::$warnings = array();
	}

	// ─── Input ─────────────────────────────────────────────────────────────

	/**
	 * The tool input as an array (a call without arguments arrives as null).
	 *
	 * @param mixed $input Input.
	 * @return array
	 */
	public static function input( $input ) {
		return is_array( $input ) ? $input : array();
	}

	/**
	 * Page and page size from the input, with the size capped.
	 *
	 * @param array $in      Input.
	 * @param int   $default Default page size.
	 * @return int[] array( page, per_page )
	 */
	public static function paging( array $in, $default = 20 ) {
		$page     = isset( $in['page'] ) ? max( 1, (int) $in['page'] ) : 1;
		$per_page = isset( $in['per_page'] ) ? (int) $in['per_page'] : (int) $default;
		if ( $per_page < 1 ) {
			$per_page = (int) $default;
		}
		if ( $per_page > self::MAX_PER_PAGE ) {
			self::warn( sprintf( 'per_page %d is above the maximum; %d was used.', $per_page, self::MAX_PER_PAGE ) );
			$per_page = self::MAX_PER_PAGE;
		}
		return array( $page, $per_page );
	}

	/**
	 * The paging block of a list result.
	 *
	 * @param int $total    Matching items.
	 * @param int $page     Page.
	 * @param int $per_page Page size.
	 * @return array
	 */
	public static function page_info( $total, $page, $per_page ) {
		return array(
			'total'       => (int) $total,
			'page'        => (int) $page,
			'per_page'    => (int) $per_page,
			'total_pages' => $per_page ? (int) ceil( $total / $per_page ) : 0,
		);
	}

	/**
	 * A YYYY-MM-DD date from the input, '' when absent, or an error.
	 *
	 * @param array  $in  Input.
	 * @param string $key Key.
	 * @return string|\WP_Error
	 */
	public static function day( array $in, $key ) {
		if ( ! isset( $in[ $key ] ) || '' === (string) $in[ $key ] ) {
			return '';
		}
		$value = (string) $in[ $key ];
		$date  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
		if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) {
			return self::error( 'invalid_param', "{$key} must be a date as YYYY-MM-DD.", array(), array( $key ) );
		}
		return $value;
	}

	// ─── Permissions ───────────────────────────────────────────────────────

	/**
	 * Whether the current user may use the Domain For Sale admin.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		$edition = Host::edition();
		return $edition && is_user_logged_in() && $edition->can_manage();
	}

	/**
	 * Whether the support report may be read: administrators only.
	 *
	 * @return bool
	 */
	public static function can_diagnose() {
		return self::can_manage() && current_user_can( 'manage_options' );
	}

	/**
	 * Whether buyers' contact details are returned unmasked: the site owner
	 * switched sharing on, and the user is an administrator.
	 *
	 * @return bool
	 */
	public static function can_see_contact() {
		return self::can_diagnose() && 'yes' === get_option( self::OPTION_SHARE_CONTACT, 'no' );
	}

	// ─── Values ────────────────────────────────────────────────────────────

	/**
	 * A post title as plain text.
	 *
	 * @param int|\WP_Post $post Post.
	 * @return string
	 */
	public static function title( $post ) {
		return html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * HTML as plain text, cut to a length.
	 *
	 * @param string $html  HTML.
	 * @param int    $limit Characters; 0 = no limit.
	 * @return string
	 */
	public static function text( $html, $limit = 0 ) {
		$text = trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( strip_shortcodes( (string) $html ) ), ENT_QUOTES, 'UTF-8' ) ) );
		if ( $limit && function_exists( 'mb_strlen' ) && mb_strlen( $text ) > $limit ) {
			$text = rtrim( mb_substr( $text, 0, $limit ) ) . '…';
		}
		return $text;
	}

	/**
	 * A stored date (site time, Y-m-d H:i:s) as ISO 8601 with the offset, or null.
	 *
	 * @param string $local Date.
	 * @param bool   $gmt   Whether $local is UTC (post_modified_gmt, TIMESTAMP columns).
	 * @return string|null
	 */
	public static function iso( $local, $gmt = false ) {
		if ( '' === (string) $local || 0 === strpos( (string) $local, '0000-00-00' ) ) {
			return null;
		}
		try {
			$date = new \DateTimeImmutable( (string) $local, $gmt ? new \DateTimeZone( 'UTC' ) : wp_timezone() );
			return $date->setTimezone( wp_timezone() )->format( 'c' );
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/**
	 * Whether a stored flag is on ('1', 'yes', 'true', true).
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function truthy( $value ) {
		return in_array( is_string( $value ) ? strtolower( $value ) : $value, array( true, 1, '1', 'yes', 'true', 'on' ), true );
	}

	/**
	 * A number, or null when empty or not a number.
	 *
	 * @param mixed $value Value.
	 * @return float|null
	 */
	public static function amount( $value ) {
		if ( is_string( $value ) ) {
			$value = str_replace( array( ',', ' ' ), '', $value );
		}
		return ( is_numeric( $value ) && (float) $value > 0 ) ? (float) $value : null;
	}

	/**
	 * An email address with most of it hidden: j***@e***.com.
	 *
	 * @param string $email Email.
	 * @return string
	 */
	public static function mask_email( $email ) {
		$email = trim( (string) $email );
		$at    = strrpos( $email, '@' );
		if ( false === $at ) {
			return '' === $email ? '' : '***';
		}
		$local  = substr( $email, 0, $at );
		$domain = substr( $email, $at + 1 );
		$dot    = strrpos( $domain, '.' );
		$host   = false === $dot ? $domain : substr( $domain, 0, $dot );
		$tld    = false === $dot ? '' : substr( $domain, $dot );
		return self::first_char( $local ) . '***@' . self::first_char( $host ) . '***' . $tld;
	}

	/**
	 * A person's name reduced to initials: "Jane Doe" → "J. D.".
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function mask_name( $name ) {
		$parts = preg_split( '/\s+/', trim( (string) $name ) );
		$out   = array();
		foreach ( (array) $parts as $part ) {
			if ( '' !== $part ) {
				$out[] = strtoupper( self::first_char( $part ) ) . '.';
			}
		}
		return implode( ' ', $out );
	}

	/**
	 * First character of a string (multibyte-safe).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function first_char( $text ) {
		return function_exists( 'mb_substr' ) ? mb_substr( (string) $text, 0, 1 ) : substr( (string) $text, 0, 1 );
	}
}
