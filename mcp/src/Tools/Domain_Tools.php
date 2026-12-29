<?php
/**
 * Read tools for domains: list, one domain, the editor's fields, audit.
 *
 * Domains are `domains` posts whose values live in one options blob
 * (DomainModel::DOMAIN_OPTIONS_KEY); every derived value here (effective
 * price, offer floor, page URL) comes from the edition's own model, so the
 * tools say what the site shows.
 *
 * @package ThemeAtelier\DomainForSaleMcp
 */

namespace ThemeAtelier\DomainForSaleMcp\Tools;

use ThemeAtelier\DomainForSaleMcp\Helper;
use ThemeAtelier\DomainForSaleMcp\Host;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Domain_Tools {

	/**
	 * Post statuses a list may ask for (any = everything but the trash).
	 */
	const STATUSES = array( 'any', 'publish', 'draft', 'pending', 'private', 'trash' );

	/**
	 * Most domains a list or audit looks at. Filters on values inside the
	 * options blob (price, sale method, status) cannot be done in SQL.
	 */
	const SCAN_MAX = 5000;

	/**
	 * Audit checks: id => what it finds.
	 */
	const CHECKS = array(
		'no_price'          => 'Fixed price, but no asking price set.',
		'reduced_not_lower' => 'Reduced price set, but not lower than the asking price, so it is ignored.',
		'no_description'    => 'No description.',
		'no_category'       => 'No category.',
		'no_logo'           => 'No logo.',
		'no_page'           => 'No page: nothing shows this domain to visitors.',
		'auction_ended'     => 'Accepting bids, the deadline has passed, and it is still marked available.',
		'not_published'     => 'Not published (draft, pending or private).',
	);

	// ─── Tools ─────────────────────────────────────────────────────────────

	/**
	 * Tool list-domains.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function list_domains( $input ) {
		$in = Helper::input( $input );
		list( $page, $per_page ) = Helper::paging( $in );

		$category = null;
		if ( isset( $in['category'] ) && '' !== (string) $in['category'] ) {
			$category = self::term_id( $in['category'], 'category' );
			if ( is_wp_error( $category ) ) {
				return $category;
			}
		}
		foreach ( array( 'sale_method' => self::sale_methods(), 'sale_status' => self::sale_statuses() ) as $key => $choices ) {
			if ( isset( $in[ $key ] ) && ! isset( $choices[ $in[ $key ] ] ) ) {
				return Helper::error( 'invalid_param', "Unknown {$key}.", array( 'allowed' => array_keys( $choices ) ), array( $key ) );
			}
		}

		$ids    = self::domain_ids( isset( $in['status'] ) ? (string) $in['status'] : 'any', $category );
		$search = isset( $in['search'] ) ? strtolower( trim( (string) $in['search'] ) ) : '';
		$min    = isset( $in['min_price'] ) ? (float) $in['min_price'] : null;
		$max    = isset( $in['max_price'] ) ? (float) $in['max_price'] : null;

		$rows = array();
		foreach ( $ids as $id ) {
			$o   = self::options( $id );
			$row = self::row( $id, $o, false );
			if ( '' !== $search && false === strpos( strtolower( $row['domain'] . ' ' . $row['title'] ), $search ) ) {
				continue;
			}
			if ( isset( $in['sale_method'] ) && $row['sale_method'] !== $in['sale_method'] ) {
				continue;
			}
			if ( isset( $in['sale_status'] ) && $row['sale_status'] !== $in['sale_status'] ) {
				continue;
			}
			if ( isset( $in['featured'] ) && (bool) $in['featured'] !== $row['featured'] ) {
				continue;
			}
			if ( null !== $min || null !== $max ) {
				if ( null === $row['price'] || ( null !== $min && $row['price'] < $min ) || ( null !== $max && $row['price'] > $max ) ) {
					continue;
				}
			}
			$rows[] = $row;
		}

		$order = isset( $in['order_by'] ) ? (string) $in['order_by'] : 'name';
		usort(
			$rows,
			static function ( $a, $b ) use ( $order ) {
				if ( 'price' === $order ) {
					return ( $b['price'] ?? -1 ) <=> ( $a['price'] ?? -1 ) ?: strcmp( $a['domain'], $b['domain'] );
				}
				if ( 'modified' === $order ) {
					return strcmp( (string) $b['modified'], (string) $a['modified'] );
				}
				return strcmp( $a['domain'], $b['domain'] );
			}
		);

		$total = count( $rows );
		$rows  = array_slice( $rows, ( $page - 1 ) * $per_page, $per_page );
		foreach ( $rows as &$row ) {
			$row['offer_count'] = self::offer_count( $row['domain'] );
		}
		unset( $row );

		return array(
			'items'    => $rows,
			'paging'   => Helper::page_info( $total, $page, $per_page ),
			'currency' => self::currency(),
		);
	}

	/**
	 * Tool get-domain.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_domain( $input ) {
		$in = Helper::input( $input );
		$id = self::resolve( $in );
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$o        = self::options( $id );
		$row      = self::row( $id, $o, true );
		$resolver = Host::cls( 'Includes\DomainResolver' );
		$template = $resolver ? (int) $resolver::template_for_domain( $id, $o ) : 0;

		$values = $o;
		unset( $values['domain_description'], $values['sale_content'] );
		$values['domain_categories'] = wp_list_pluck( $row['categories'], 'name' );

		$out = array(
			'domain'   => $row,
			'values'   => $values,
			'template' => $template > 0 ? array(
				'id'    => $template,
				'title' => Helper::title( $template ),
			) : null,
			'offers'   => self::offer_summary( $row['domain'] ),
			'views'    => self::views( $id ),
			'mappings' => self::mappings( $id ),
			'currency' => self::currency(),
		);
		if ( ! empty( $in['include_html'] ) ) {
			$out['description_html'] = (string) self::model()::description( $o );
		}
		return $out;
	}

	/**
	 * Tool get-domain-schema.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_domain_schema( $input ) {
		$in     = Helper::input( $input );
		$store  = Host::edition()->store();
		$cfg    = $store->config( 'domains' );
		$schema = $cfg ? $store->full_schema( $cfg ) : array();
		$tabs   = isset( $schema['options']['schema'] ) ? (array) $schema['options']['schema'] : array();
		$tab    = isset( $in['tab'] ) ? (string) $in['tab'] : '';
		$search = isset( $in['search'] ) ? strtolower( trim( (string) $in['search'] ) ) : '';

		$out = array();
		foreach ( $tabs as $section ) {
			$sections = array_merge( array( $section ), isset( $section['subs'] ) ? (array) $section['subs'] : array() );
			foreach ( $sections as $s ) {
				if ( '' !== $tab && $tab !== ( $s['id'] ?? '' ) ) {
					continue;
				}
				$fields = array();
				foreach ( (array) ( $s['fields'] ?? array() ) as $field ) {
					$compact = self::field( $field, '' !== $search || '' !== $tab );
					if ( null === $compact ) {
						continue;
					}
					if ( '' !== $search && ! self::field_matches( $compact, $search ) ) {
						continue;
					}
					$fields[] = $compact;
				}
				if ( $fields ) {
					$out[] = array(
						'id'       => (string) ( $s['id'] ?? '' ),
						'title'    => Helper::text( (string) ( $s['title'] ?? '' ) ),
						'pro_only' => ! empty( $s['pro_only'] ),
						'fields'   => $fields,
					);
				}
			}
		}
		if ( '' !== $tab && ! $out ) {
			return Helper::error( 'invalid_param', 'Unknown tab.', array( 'allowed' => wp_list_pluck( $tabs, 'id' ) ), array( 'tab' ) );
		}

		return array(
			'tabs' => $out,
			'note' => 'values in get-domain use these field ids. The children of a field_group, checkbox_group or toggle_group are saved under their own ids (asking_price, not fixed_price_amounts.asking_price); a repeater\'s children are the keys of each row. Fields with pro_only cannot be saved on Domain For Sale (free). help is included when you ask for one tab or search.',
		);
	}

	/**
	 * Tool audit-domains.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function audit_domains( $input ) {
		$in       = Helper::input( $input );
		$checks   = isset( $in['checks'] ) && is_array( $in['checks'] ) && $in['checks'] ? array_values( array_intersect( array_keys( self::CHECKS ), $in['checks'] ) ) : array_keys( self::CHECKS );
		$examples = isset( $in['examples'] ) ? max( 0, min( 50, (int) $in['examples'] ) ) : 10;
		$status   = isset( $in['status'] ) && 'publish' === $in['status'] ? 'publish' : 'any';
		$ids      = self::domain_ids( $status, null );
		$model    = self::model();
		$logo     = Host::cls( 'Includes\DomainLogo' );
		$resolver = Host::cls( 'Includes\DomainResolver' );
		$tax      = (string) Host::constant( 'Includes\DomainModel', 'TAXONOMY', 'domain_category' );

		$found = array_fill_keys( $checks, array() );
		foreach ( $ids as $id ) {
			$o      = self::options( $id );
			$name   = (string) ( $o['domain_name'] ?? '' );
			$method = $model::sale_method( $o['sale_method'] ?? '' );
			$asking = (float) ( $o['asking_price'] ?? 0 );
			$hits   = array(
				'no_price'          => $model::SALE_FIXED === $method && $asking <= 0 && $model::PURCHASE_EMBED !== $model::purchase_method( $o ),
				'reduced_not_lower' => $model::SALE_FIXED === $method && (float) ( $o['reduced_price'] ?? 0 ) > 0 && (float) $o['reduced_price'] >= $asking,
				'no_description'    => '' === Helper::text( (string) $model::description( $o ) ),
				'no_category'       => ! has_term( '', $tax, $id ),
				'no_logo'           => $logo && 0 === (int) $logo::for_domain( $id, $o ),
				'no_page'           => $resolver && '' === (string) $resolver::permalink_for_domain( $id ),
				'auction_ended'     => $model::SALE_BIDS === $method && $model::bid_deadline( $o ) > 0 && $model::bid_deadline( $o ) < time() && $model::STATUS_AVAILABLE === $model::sale_status( $o['sale_status'] ?? '' ),
				'not_published'     => 'publish' !== get_post_status( $id ),
			);
			foreach ( $checks as $check ) {
				if ( ! empty( $hits[ $check ] ) ) {
					$found[ $check ][] = array(
						'id'     => $id,
						'domain' => $name,
					);
				}
			}
		}

		$out = array();
		foreach ( $checks as $check ) {
			$out[ $check ] = array(
				'finds'    => self::CHECKS[ $check ],
				'count'    => count( $found[ $check ] ),
				'examples' => array_slice( $found[ $check ], 0, $examples ),
			);
		}
		return array(
			'domains_checked' => count( $ids ),
			'checks'          => $out,
		);
	}

	// ─── Shared by other tools ─────────────────────────────────────────────

	/**
	 * The edition's DomainModel class.
	 *
	 * @return string
	 * @throws \RuntimeException When it is missing.
	 */
	public static function model() {
		$model = Host::cls( 'Includes\DomainModel' );
		if ( '' === $model ) {
			throw new \RuntimeException( 'Domain For Sale has no DomainModel.' );
		}
		return $model;
	}

	/**
	 * Domain post type.
	 *
	 * @return string
	 */
	public static function post_type() {
		return (string) Host::constant( 'Includes\DomainModel', 'POST_TYPE', 'domains' );
	}

	/**
	 * A domain's options blob.
	 *
	 * @param int $id Domain id.
	 * @return array
	 */
	public static function options( $id ) {
		$o = get_post_meta( (int) $id, (string) Host::constant( 'Includes\DomainModel', 'DOMAIN_OPTIONS_KEY', 'dfs_domain_options' ), true );
		return is_array( $o ) ? $o : array();
	}

	/**
	 * Sale methods: id => label (accepting_bids is Pro's).
	 *
	 * @return array
	 */
	public static function sale_methods() {
		$out = array();
		foreach ( (array) self::model()::sale_methods() as $id => $method ) {
			$out[ $id ] = Helper::text( is_array( $method ) ? (string) ( $method['label'] ?? $id ) : (string) $method );
		}
		return $out;
	}

	/**
	 * Sale statuses: id => label.
	 *
	 * @return array
	 */
	public static function sale_statuses() {
		return array_map( array( Helper::class, 'text' ), (array) self::model()::sale_statuses() );
	}

	/**
	 * The site's price currency (Settings), as code and symbol.
	 *
	 * @return array
	 */
	public static function currency() {
		$settings = get_option( 'dfs-opt', array() );
		$code     = is_array( $settings ) && ! empty( $settings['price_currency'] ) ? (string) $settings['price_currency'] : 'USD';
		$currency = Host::cls( 'Includes\Currency' );
		return array(
			'code'   => $code,
			'symbol' => $currency ? html_entity_decode( (string) $currency::symbol( $code ), ENT_QUOTES, 'UTF-8' ) : '',
		);
	}

	/**
	 * Ids of domains with a post status, newest first, capped at SCAN_MAX.
	 *
	 * @param string   $status   A STATUSES value.
	 * @param int|null $category Term id to require.
	 * @return int[]
	 */
	public static function domain_ids( $status, $category ) {
		$status = in_array( $status, self::STATUSES, true ) ? $status : 'any';
		$args   = array(
			'post_type'              => self::post_type(),
			'post_status'            => $status,
			'posts_per_page'         => self::SCAN_MAX + 1,
			'fields'                 => 'ids',
			'orderby'                => 'ID',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'suppress_filters'       => true,
			'update_post_term_cache' => false,
		);
		if ( $category ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy'         => (string) Host::constant( 'Includes\DomainModel', 'TAXONOMY', 'domain_category' ),
					'terms'            => array( (int) $category ),
					'include_children' => false,
				),
			);
		}
		$ids = array_map( 'intval', ( new \WP_Query( $args ) )->posts );
		if ( count( $ids ) > self::SCAN_MAX ) {
			$ids = array_slice( $ids, 0, self::SCAN_MAX );
			Helper::warn( sprintf( 'More than %d domains: only the %d newest were looked at.', self::SCAN_MAX, self::SCAN_MAX ) );
		}
		if ( $ids ) {
			update_meta_cache( 'post', $ids );
			update_object_term_cache( $ids, self::post_type() );
		}
		return $ids;
	}

	/**
	 * One domain as a list row.
	 *
	 * @param int   $id   Domain id.
	 * @param array $o    Its options.
	 * @param bool  $full Add the description, sale terms and auction details.
	 * @return array
	 */
	public static function row( $id, array $o, $full ) {
		$model    = self::model();
		$method   = $model::sale_method( $o['sale_method'] ?? '' );
		$price    = $model::effective_price( $o );
		$resolver = Host::cls( 'Includes\DomainResolver' );
		$terms    = get_the_terms( $id, (string) Host::constant( 'Includes\DomainModel', 'TAXONOMY', 'domain_category' ) );
		$cats     = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$cats[] = array(
				'id'   => (int) $term->term_id,
				'name' => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
			);
		}

		$row = array(
			'id'             => (int) $id,
			'domain'         => (string) ( $o['domain_name'] ?? '' ),
			'title'          => Helper::title( $id ),
			'status'         => (string) get_post_status( $id ),
			'sale_method'    => $method,
			'sale_status'    => $model::sale_status( $o['sale_status'] ?? '' ),
			'price'          => $price > 0 ? $price : null,
			'asking_price'   => Helper::amount( $o['asking_price'] ?? null ),
			'reduced_price'  => $model::is_price_reduced( $o ) ? Helper::amount( $o['reduced_price'] ?? null ) : null,
			'accepts_offers' => (bool) $model::accepts_offers( $o ),
			'featured'       => ! empty( $o['featured'] ),
			'categories'     => $cats,
			'tagline'        => Helper::text( (string) ( $o['listing_tagline'] ?? '' ), 200 ),
			'page_url'       => $resolver ? (string) $resolver::permalink_for_domain( (int) $id ) : '',
			'modified'       => Helper::iso( (string) get_post_field( 'post_modified_gmt', $id ), true ),
		);

		if ( $full ) {
			$floor                  = (float) $model::offer_floor( $o );
			$row['offer_floor']     = $floor > 0 ? $floor : null;
			$row['purchase_method'] = $model::purchase_method( $o );
			$row['escrow']          = (bool) $model::escrow_enabled( $o );
			$row['sold_date']       = (string) ( $o['sold_date'] ?? '' );
			$row['description']     = Helper::text( (string) $model::description( $o ), 4000 );
			if ( $model::SALE_BIDS === $method ) {
				$deadline       = (int) $model::bid_deadline( $o );
				$row['auction'] = array(
					'open'        => (bool) $model::bidding_open( $o ),
					'deadline'    => $deadline > 0 ? wp_date( 'c', $deadline ) : null,
					'minimum_bid' => Helper::amount( $model::minimum_bid( $o ) ),
				);
			}
		}
		return $row;
	}

	/**
	 * A domain id from domain_id or domain (name), or an error.
	 *
	 * @param array $in Input.
	 * @return int|\WP_Error
	 */
	public static function resolve( array $in ) {
		$type = self::post_type();
		if ( ! empty( $in['domain_id'] ) ) {
			$id = (int) $in['domain_id'];
			if ( get_post_type( $id ) !== $type ) {
				return Helper::error( 'not_found', 'No domain has that id.', array( 'next' => 'Use list-domains to find the id.' ), array( 'domain_id' ) );
			}
			return $id;
		}
		$name = isset( $in['domain'] ) ? trim( (string) $in['domain'] ) : '';
		if ( '' === $name ) {
			return Helper::error( 'invalid_param', 'Send domain_id or domain.', array(), array( 'domain_id', 'domain' ) );
		}
		$registry = Host::cls( 'Includes\DomainRegistry' );
		$id       = $registry ? (int) $registry::find( $name ) : 0;
		if ( $id <= 0 || get_post_type( $id ) !== $type ) {
			return Helper::error( 'not_found', "No domain named {$name}.", array( 'next' => 'Use list-domains with search to find it.' ), array( 'domain' ) );
		}
		return $id;
	}

	/**
	 * A domain category id from an id, slug or name, or an error.
	 *
	 * @param mixed  $ref Reference.
	 * @param string $key Input key, for the error.
	 * @return int|\WP_Error
	 */
	public static function term_id( $ref, $key ) {
		$tax = (string) Host::constant( 'Includes\DomainModel', 'TAXONOMY', 'domain_category' );
		if ( is_numeric( $ref ) ) {
			$term = get_term( (int) $ref, $tax );
		} else {
			$term = get_term_by( 'slug', sanitize_title( (string) $ref ), $tax );
			if ( ! $term ) {
				$term = get_term_by( 'name', (string) $ref, $tax );
			}
		}
		if ( ! $term instanceof \WP_Term ) {
			return Helper::error( 'invalid_param', 'Unknown category.', array( 'next' => 'Use list-categories for the ids.' ), array( $key ) );
		}
		return (int) $term->term_id;
	}

	// ─── Internals ─────────────────────────────────────────────────────────

	/**
	 * Offers recorded for a domain name.
	 *
	 * @param string $name Domain name.
	 * @return int
	 */
	private static function offer_count( $name ) {
		$offers = Host::cls( 'Includes\DomainOffers' );
		return ( $offers && '' !== $name ) ? (int) $offers::count_for_domain( $name ) : 0;
	}

	/**
	 * Count and highest/latest amount of a domain's offers.
	 *
	 * @param string $name Domain name.
	 * @return array
	 */
	private static function offer_summary( $name ) {
		$index = Host::cls( 'Includes\Analytics\OfferIndex' );
		$out   = array( 'count' => self::offer_count( $name ) );
		if ( $index && '' !== $name && $index::ready() ) {
			$out['highest'] = $index::max_amount( $name );
			$out['latest']  = $index::latest_amount( $name );
		}
		$out['next'] = 'list-offers with domain for the offers themselves.';
		return $out;
	}

	/**
	 * All-time page views of a domain.
	 *
	 * @param int $id Domain id.
	 * @return int|null Null when statistics are not available.
	 */
	private static function views( $id ) {
		$stats = Host::cls( 'Includes\Analytics\Stats' );
		if ( ! $stats ) {
			return null;
		}
		$views = (array) $stats::views_by_domain( array( (int) $id ) );
		return (int) ( $views[ (int) $id ] ?? 0 );
	}

	/**
	 * Hostnames mapped to a domain (Domain Mapping).
	 *
	 * @param int $id Domain id.
	 * @return string[]
	 */
	private static function mappings( $id ) {
		$mapping = Host::cls( 'Includes\HostnameMapping' );
		if ( ! $mapping ) {
			return array();
		}
		return array_values( array_map( 'strval', wp_list_pluck( (array) $mapping::get_mappings_for_post( (int) $id ), 'hostname' ) ) );
	}

	/**
	 * Whether a compact field, or one of its children, has a word in its id
	 * or title.
	 *
	 * @param array  $field  Compact field.
	 * @param string $search Lowercase words.
	 * @return bool
	 */
	private static function field_matches( array $field, $search ) {
		if ( false !== strpos( strtolower( $field['id'] . ' ' . $field['title'] ), $search ) ) {
			return true;
		}
		foreach ( isset( $field['children'] ) ? $field['children'] : array() as $child ) {
			if ( self::field_matches( $child, $search ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * One editor field, compact.
	 *
	 * @param array $field     Normalized field.
	 * @param bool  $with_help Add the help text.
	 * @return array|null Null for display-only fields.
	 */
	private static function field( array $field, $with_help ) {
		$type = (string) ( $field['type'] ?? '' );
		if ( '' === (string) ( $field['id'] ?? '' ) || in_array( $type, array( 'notice', 'subheading', 'heading', 'content', 'callback' ), true ) ) {
			return null;
		}
		$out = array(
			'id'    => (string) $field['id'],
			'type'  => $type,
			'title' => Helper::text( (string) ( $field['title'] ?? '' ) ),
		);
		if ( array_key_exists( 'default', $field ) && '' !== $field['default'] && array() !== $field['default'] ) {
			$out['default'] = $field['default'];
		}
		if ( ! empty( $field['options'] ) && is_array( $field['options'] ) ) {
			$out['choices'] = array_map(
				static function ( $label ) {
					return is_scalar( $label ) ? Helper::text( (string) $label ) : $label;
				},
				$field['options']
			);
		}
		if ( ! empty( $field['dependency'] ) ) {
			$out['depends_on'] = $field['dependency'];
		}
		if ( ! empty( $field['pro_only'] ) ) {
			$out['pro_only'] = true;
		}
		if ( $with_help ) {
			$help = Helper::text( (string) ( $field['subtitle'] ?? '' ) . ' ' . (string) ( $field['desc'] ?? '' ) . ' ' . (string) ( $field['title_help'] ?? '' ), 400 );
			if ( '' !== $help ) {
				$out['help'] = str_replace( ' Open Docs', '', $help );
			}
		}
		$kids = array_merge(
			! empty( $field['fields'] ) && is_array( $field['fields'] ) ? $field['fields'] : array(),
			! empty( $field['nested_fields'] ) && is_array( $field['nested_fields'] ) ? $field['nested_fields'] : array()
		);
		if ( $kids ) {
			$children = array();
			foreach ( $kids as $child ) {
				$c = is_array( $child ) ? self::field( $child, $with_help ) : null;
				if ( $c ) {
					$children[] = $c;
				}
			}
			$out['children'] = $children;
		}
		return $out;
	}
}
