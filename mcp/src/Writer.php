<?php
/**
 * What the write tools share: the fields a type may save, input checks
 * (unknown fields, Pro-only fields on free, choices, types), and the merge
 * that lets a tool change only the fields it was sent.
 *
 * Every save goes through the edition's PostStore, the editor's own save
 * path. PostStore writes a post's whole options blob, so a change is merged
 * into the stored values (or, for a new post, into the editor's defaults)
 * before it is saved.
 *
 * @package ThemeAtelier\DomainForSaleMcp
 */

namespace ThemeAtelier\DomainForSaleMcp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Writer {

	/**
	 * Most items a bulk tool takes.
	 */
	const BULK_MAX = 100;

	/**
	 * Post statuses a write may set.
	 */
	const STATUSES = array( 'publish', 'draft', 'pending', 'private' );

	/**
	 * Field types whose value is a choice from the field's options.
	 */
	const CHOICE_TYPES = array( 'select', 'radio', 'button_set', 'radio_cards', 'image_select' );

	/**
	 * Per-request cache of field maps.
	 *
	 * @var array
	 */
	private static $cache = array();

	/**
	 * The fields a type saves, for one part (options or layouts):
	 * id => array( type, default, choices ).
	 *
	 * @param string $type REST type slug (domains, listing).
	 * @param string $part options or layouts.
	 * @return array
	 */
	public static function fields( $type, $part = 'options' ) {
		$key = $type . '/' . $part;
		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}
		$store = Host::edition()->store();
		$cfg   = $store->config( $type );
		if ( ! $cfg ) {
			return array();
		}
		$schema   = $store->full_schema( $cfg );
		$defaults = isset( $schema[ $part ]['defaults'] ) ? (array) $schema[ $part ]['defaults'] : array();
		$types    = (array) $store->collect_field_types( $store->get_registered_sections( $cfg[ $part ] ) );
		$choices  = array();
		$parents  = array();
		$nested   = array();
		foreach ( isset( $schema[ $part ]['schema'] ) ? (array) $schema[ $part ]['schema'] : array() as $section ) {
			self::walk( array_merge( (array) ( $section['fields'] ?? array() ), self::sub_fields( $section ) ), '', $choices, $parents, $nested );
		}
		// The free edition's defaults skip nested_fields children (sold_date
		// under sale_status); the editor saves them all the same.
		foreach ( $nested as $id => $field ) {
			if ( ! array_key_exists( $id, $defaults ) ) {
				$defaults[ $id ] = $field['default'];
				$types[ $id ]    = $types[ $id ] ?? $field['type'];
			}
		}

		$out = array();
		foreach ( $defaults as $id => $default ) {
			$id         = (string) $id;
			$out[ $id ] = array(
				'type'    => (string) ( $types[ $id ] ?? '' ),
				'default' => $default,
				'choices' => isset( $choices[ $id ] ) ? $choices[ $id ] : null,
				'parent'  => isset( $parents[ $id ] ) ? $parents[ $id ] : '',
			);
		}
		self::$cache[ $key ] = $out;
		return $out;
	}

	/**
	 * Fields this edition refuses to save (free's Pro-only fields), with a
	 * group's children included.
	 *
	 * @param string $type REST type slug.
	 * @param string $part options or layouts.
	 * @return string[]
	 */
	public static function locked( $type, $part = 'options' ) {
		$locked = array_map( 'strval', (array) Host::edition()->locked_fields( $type ) );
		if ( ! $locked ) {
			return array();
		}
		$out = $locked;
		foreach ( self::fields( $type, $part ) as $id => $field ) {
			$parent = $field['parent'];
			while ( '' !== $parent ) {
				if ( in_array( $parent, $locked, true ) ) {
					$out[] = $id;
					break;
				}
				$parent = self::fields( $type, $part )[ $parent ]['parent'] ?? '';
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Check and convert field values sent to a write tool.
	 *
	 * @param string $type   REST type slug.
	 * @param array  $values field id => value.
	 * @param string $key    Input key, for errors.
	 * @param string $part   options or layouts.
	 * @return array|\WP_Error Converted values.
	 */
	public static function check( $type, array $values, $key, $part = 'options' ) {
		$fields  = self::fields( $type, $part );
		$unknown = array_values( array_diff( array_map( 'strval', array_keys( $values ) ), array_keys( $fields ) ) );
		if ( $unknown ) {
			return Helper::error(
				'invalid_param',
				'Unknown fields in ' . $key . ': ' . implode( ', ', $unknown ) . '.',
				array(
					'allowed' => array_keys( $fields ),
					'next'    => 'See get-domain-schema (domains) or get-listing (listings) for the field ids.',
				),
				array( $key )
			);
		}
		$locked = array_values( array_intersect( array_keys( $values ), self::locked( $type, $part ) ) );
		if ( $locked ) {
			return Helper::error(
				'pro_only',
				'These fields need Domain For Sale Pro: ' . implode( ', ', $locked ) . '.',
				array( 'fields' => $locked ),
				array( $key )
			);
		}

		$out = array();
		foreach ( $values as $id => $value ) {
			$field = $fields[ $id ];
			if ( in_array( $field['type'], array( 'switcher', 'checkbox' ), true ) && ! is_array( $value ) ) {
				$value = Helper::truthy( $value );
			} elseif ( in_array( $field['type'], array( 'number', 'spinner', 'slider' ), true ) ) {
				if ( '' !== $value && null !== $value && ! is_numeric( $value ) ) {
					return Helper::error( 'invalid_param', "{$id} must be a number.", array(), array( $key ) );
				}
				$value = ( '' === $value || null === $value ) ? '' : $value + 0;
				if ( is_numeric( $value ) && $value < 0 ) {
					return Helper::error( 'invalid_param', "{$id} cannot be negative.", array(), array( $key ) );
				}
			} elseif ( 'date' === $field['type'] && '' !== (string) $value ) {
				$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $value );
				if ( ! $date || $date->format( 'Y-m-d' ) !== (string) $value ) {
					return Helper::error( 'invalid_param', "{$id} must be a date as YYYY-MM-DD.", array(), array( $key ) );
				}
			}
			if ( is_array( $field['choices'] ) && $field['choices'] && in_array( $field['type'], self::CHOICE_TYPES, true ) && is_scalar( $value ) ) {
				if ( ! array_key_exists( (string) $value, $field['choices'] ) ) {
					return Helper::error( 'invalid_param', "{$id} has no choice " . wp_json_encode( $value ) . '.', array( 'allowed' => array_map( 'strval', array_keys( $field['choices'] ) ) ), array( $key ) );
				}
			}
			$out[ (string) $id ] = $value;
		}
		return $out;
	}

	/**
	 * Values as PostStore will store them (its sanitizer), for dry runs and
	 * comparisons.
	 *
	 * @param string $type   REST type slug.
	 * @param array  $values field id => value.
	 * @param string $part   options or layouts.
	 * @return array
	 */
	public static function sanitize( $type, array $values, $part = 'options' ) {
		$store = Host::edition()->store();
		$cfg   = $store->config( $type );
		if ( ! $cfg ) {
			return $values;
		}
		$types = (array) $store->collect_field_types( $store->get_registered_sections( $cfg[ $part ] ) );
		return (array) $store->sanitize_values( $values, $types );
	}

	/**
	 * The changed keys: id => array( before, after ).
	 *
	 * @param array $before Stored values.
	 * @param array $after  New values (only the keys being set).
	 * @return array
	 */
	public static function diff( array $before, array $after ) {
		$out = array();
		foreach ( $after as $key => $value ) {
			$old = array_key_exists( $key, $before ) ? $before[ $key ] : null;
			if ( wp_json_encode( $old ) !== wp_json_encode( $value ) ) {
				$out[ $key ] = array(
					'before' => $old,
					'after'  => $value,
				);
			}
		}
		return $out;
	}

	/**
	 * A post status from the input, or an error.
	 *
	 * @param array  $in      Input.
	 * @param string $default Returned when absent.
	 * @return string|\WP_Error
	 */
	public static function status( array $in, $default ) {
		if ( ! isset( $in['status'] ) ) {
			return $default;
		}
		if ( ! in_array( $in['status'], self::STATUSES, true ) ) {
			return Helper::error( 'invalid_param', 'Unknown status.', array( 'allowed' => self::STATUSES ), array( 'status' ) );
		}
		return (string) $in['status'];
	}

	/**
	 * A store error as a tool error.
	 *
	 * @param \WP_Error $error PostStore error.
	 * @return \WP_Error
	 */
	public static function store_error( \WP_Error $error ) {
		$data = (array) $error->get_error_data();
		switch ( $error->get_error_code() ) {
			case 'dfs_duplicate_domain':
				return Helper::error( 'conflict', $error->get_error_message(), array( 'next' => 'Use get-domain with the domain name to see it.' ), array( 'domain' ) );
			case 'dfs_required_field':
				return Helper::error( 'invalid_param', $error->get_error_message(), array(), array( (string) ( $data['field'] ?? '' ) ) );
			case 'dfs_not_found':
				return Helper::error( 'not_found', 'Not found.' );
			default:
				return Helper::error( 'save_failed', 'The site could not save it: ' . $error->get_error_message() );
		}
	}

	/**
	 * A domain name as typed, trimmed and lowercased, or an error.
	 *
	 * @param string $name Name.
	 * @param string $key  Input key.
	 * @return string|\WP_Error
	 */
	public static function domain_name( $name, $key = 'domain' ) {
		$name = strtolower( trim( (string) $name ) );
		$name = (string) preg_replace( '#^https?://#', '', $name );
		$name = rtrim( $name, '/' );
		if ( ! preg_match( '/^(?=.{3,253}$)(?:[\p{L}\p{N}](?:[\p{L}\p{N}-]{0,61}[\p{L}\p{N}])?\.)+[\p{L}\p{N}][\p{L}\p{N}-]{0,61}[\p{L}\p{N}]$/u', $name ) ) {
			return Helper::error( 'invalid_param', "{$key} must be a domain name such as example.com.", array(), array( $key ) );
		}
		return $name;
	}

	/**
	 * Collect choices and parents from a field list.
	 *
	 * @param array  $fields  Fields.
	 * @param string $parent  Parent id.
	 * @param array  $choices By id (filled).
	 * @param array  $parents By id (filled).
	 * @return void
	 */
	private static function walk( array $fields, $parent, array &$choices, array &$parents, array &$nested, $in_nested = false ) {
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$id = (string) ( $field['id'] ?? '' );
			if ( '' !== $id ) {
				$parents[ $id ] = $parent;
				if ( ! empty( $field['options'] ) && is_array( $field['options'] ) ) {
					$choices[ $id ] = $field['options'];
				}
				if ( $in_nested && ! empty( $field['type'] ) ) {
					$nested[ $id ] = array(
						'type'    => (string) $field['type'],
						'default' => $field['default'] ?? '',
					);
				}
			}
			foreach ( array( 'fields', 'nested_fields' ) as $kids ) {
				if ( ! empty( $field[ $kids ] ) && is_array( $field[ $kids ] ) ) {
					self::walk( $field[ $kids ], '' !== $id ? $id : $parent, $choices, $parents, $nested, 'nested_fields' === $kids );
				}
			}
		}
	}

	/**
	 * Fields of a section's sub-sections.
	 *
	 * @param array $section Section.
	 * @return array
	 */
	private static function sub_fields( array $section ) {
		$out = array();
		foreach ( isset( $section['subs'] ) ? (array) $section['subs'] : array() as $sub ) {
			$out = array_merge( $out, (array) ( $sub['fields'] ?? array() ) );
		}
		return $out;
	}
}
