<?php
/**
 * Read tools for the site: statistics, Domain Mapping, settings and the
 * diagnostics report.
 *
 * Nothing here makes an outbound request: the mapping list shows what is
 * stored, not whether a hostname is live.
 *
 * @package ThemeAtelier\DomainForSaleMcp
 */

namespace ThemeAtelier\DomainForSaleMcp\Tools;

use ThemeAtelier\DomainForSaleMcp\Bootstrap;
use ThemeAtelier\DomainForSaleMcp\Helper;
use ThemeAtelier\DomainForSaleMcp\Host;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Site_Tools {

	/**
	 * Statistics periods (Stats::period).
	 */
	const PERIODS = array( 'today', 'yesterday', 'this_week', 'last_week', 'this_month', 'this_year', 'last_year', 'all_time' );

	/**
	 * Settings whose values are never returned: keys, passwords, the licence,
	 * the webhook address, email addresses and the site's custom JavaScript.
	 * When set they read "(hidden)".
	 */
	const SECRET_PATTERN = '/(key|secret|licen[cs]e|token|password|webhook|e-?mail$|custom-js|escrow_api_url)/i';

	/**
	 * Hidden value.
	 */
	const HIDDEN = '(hidden)';

	/**
	 * Tool get-stats.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_stats( $input ) {
		$in     = Helper::input( $input );
		$period = isset( $in['period'] ) ? (string) $in['period'] : 'this_month';
		if ( ! in_array( $period, self::PERIODS, true ) ) {
			return Helper::error( 'invalid_param', 'Unknown period.', array( 'allowed' => self::PERIODS ), array( 'period' ) );
		}
		$stats = Host::cls( 'Includes\Analytics\Stats' );
		if ( ! $stats ) {
			return Helper::error( 'unavailable', 'Statistics are not available on this site.' );
		}

		global $wpdb;
		$offers = $wpdb->prefix . 'domain_for_sale_offers';
		$p      = (array) $stats::period( $period, 'all_time' === $period ? (int) $stats::first_year( $offers, 'created_at' ) : 0 );
		$to     = gmdate( 'Y-m-d', strtotime( $p['to_excl'] . ' -1 day' ) );
		$totals = (array) $stats::totals_by_type( (string) $p['from'], $to );
		$series = array_values( (array) $stats::view_series( $p ) );
		$labels = array_values( (array) ( $p['labels'] ?? array() ) );
		$points = array();
		foreach ( $series as $i => $views ) {
			$points[] = array(
				'label' => (string) ( $labels[ $i ] ?? $i ),
				'views' => (int) $views,
			);
		}

		$ids = Domain_Tools::domain_ids( 'any', null );
		$top = array();
		if ( $ids ) {
			$by = (array) $stats::views_by_domain( $ids );
			arsort( $by, SORT_NUMERIC );
			foreach ( array_slice( $by, 0, 10, true ) as $id => $views ) {
				$top[] = array(
					'id'     => (int) $id,
					'domain' => (string) ( Domain_Tools::options( (int) $id )['domain_name'] ?? '' ),
					'views'  => (int) $views,
				);
			}
		}

		return array(
			'period'            => array(
				'name'  => $period,
				'from'  => (string) $p['from'],
				'to'    => $to,
				'grain' => (string) $p['grain'],
			),
			'totals'            => array(
				'views'              => (int) ( $totals['views'] ?? 0 ),
				'landing_views'      => (int) ( $totals['landing_view'] ?? 0 ),
				'domain_views'       => (int) ( $totals['domain_view'] ?? 0 ),
				'imported_views'     => (int) ( $totals['legacy_view'] ?? 0 ),
				'offer_form_opens'   => (int) ( $totals['form_open'] ?? 0 ),
				'offers_sent'        => (int) ( $totals['offer_submit'] ?? 0 ),
				'checkout_clicks'    => (int) ( $totals['checkout_click'] ?? 0 ),
				'marketplace_clicks' => (int) ( $totals['marketplace_click'] ?? 0 ),
			),
			'views_over_time'   => $points,
			'top_domains_views' => $top,
			'note'              => 'views = landing_views + domain_views + imported_views (history imported from an earlier version, not split by page). top_domains_views counts all time, whatever the period. Views of logged-in editors may be excluded (setting analytics_exclude_editors).',
		);
	}

	/**
	 * Tool list-mappings.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function list_mappings( $input ) {
		$in = Helper::input( $input );
		list( $page, $per_page ) = Helper::paging( $in );
		$mapping = Host::cls( 'Includes\HostnameMapping' );
		if ( ! $mapping ) {
			return Helper::error( 'unavailable', 'Domain Mapping is not available on this site.' );
		}
		$result = (array) $mapping::all_mappings(
			array(
				'search'   => isset( $in['search'] ) ? (string) $in['search'] : '',
				'page'     => $page,
				'per_page' => $per_page,
			)
		);
		$items = array();
		foreach ( (array) ( $result['items'] ?? array() ) as $row ) {
			$post_id = (int) ( $row['post_id'] ?? 0 );
			$items[] = array(
				'id'          => (int) ( $row['id'] ?? 0 ),
				'hostname'    => (string) ( $row['hostname'] ?? '' ),
				'target_id'   => $post_id,
				'target_type' => (string) ( $row['post_type'] ?? get_post_type( $post_id ) ),
				'target'      => $post_id ? Helper::title( $post_id ) : '',
				'created'     => (string) ( $row['created_at'] ?? '' ),
			);
		}
		return array(
			'items'  => $items,
			'paging' => Helper::page_info( (int) ( $result['total'] ?? 0 ), $page, $per_page ),
			'note'   => 'Stored mappings only. Whether a hostname points at this site is checked in the admin (Settings, Domain Mapping).',
		);
	}

	/**
	 * Tool get-settings.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_settings( $input ) {
		$in       = Helper::input( $input );
		$settings = get_option( 'dfs-opt', array() );
		$settings = is_array( $settings ) ? $settings : array();

		if ( isset( $in['keys'] ) && is_array( $in['keys'] ) && $in['keys'] ) {
			$unknown = array_values( array_diff( array_map( 'strval', $in['keys'] ), array_map( 'strval', array_keys( $settings ) ) ) );
			if ( $unknown ) {
				return Helper::error( 'invalid_param', 'Unknown setting keys: ' . implode( ', ', $unknown ) . '.', array( 'next' => 'Call get-settings without keys for the list.' ), array( 'keys' ) );
			}
			$settings = array_intersect_key( $settings, array_flip( array_map( 'strval', $in['keys'] ) ) );
		}
		$search = isset( $in['search'] ) ? strtolower( (string) $in['search'] ) : '';

		$out = array();
		foreach ( $settings as $key => $value ) {
			$key = (string) $key;
			if ( '' !== $search && false === strpos( strtolower( $key ), $search ) ) {
				continue;
			}
			$out[ $key ] = self::is_secret( $key ) ? ( self::is_set( $value ) ? self::HIDDEN : '' ) : self::clean( $value );
		}
		ksort( $out );
		return array(
			'settings' => $out,
			'note'     => 'Saved values only; a setting never saved uses its default. Keys, the licence, the webhook address, email addresses and custom JavaScript read "(hidden)" when set. Settings cannot be changed through MCP.',
		);
	}

	/**
	 * Tool run-diagnostics.
	 *
	 * @param mixed $input Input.
	 * @return array
	 */
	public static function run_diagnostics( $input ) {
		unset( $input );
		global $wp_version, $wpdb;
		$edition  = Host::edition();
		$model    = Domain_Tools::model();
		$settings = get_option( 'dfs-opt', array() );
		$settings = is_array( $settings ) ? $settings : array();
		$health   = Host::cls( 'Includes\NotificationHealth' );
		$index    = Host::cls( 'Includes\Analytics\OfferIndex' );
		$rules    = Host::cls( 'Includes\TemplateRules' );
		$mapping  = Host::cls( 'Includes\HostnameMapping' );
		$counts   = wp_count_posts( Domain_Tools::post_type() );
		$theme    = wp_get_theme();

		$mappings = $mapping ? (array) $mapping::all_mappings( array( 'per_page' => 1 ) ) : array();
		$webhook  = (string) ( $settings['offer_webhook_url'] ?? '' );

		return array(
			'versions'      => array(
				'wordpress'   => (string) $wp_version,
				'php'         => PHP_VERSION,
				'mysql'       => (string) $wpdb->db_version(),
				'plugin'      => $edition ? $edition->version() : '',
				'edition'     => $edition ? $edition->edition() : '',
				'mcp_module'  => Bootstrap::VERSION,
				'mcp_adapter' => defined( 'WP_MCP_VERSION' ) ? (string) WP_MCP_VERSION : ( class_exists( '\WP\MCP\Core\McpAdapter' ) ? 'active' : 'not active' ),
				'theme'       => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			),
			'data'          => array(
				'domains'           => array(
					'publish' => (int) ( $counts->publish ?? 0 ),
					'draft'   => (int) ( $counts->draft ?? 0 ),
					'trash'   => (int) ( $counts->trash ?? 0 ),
				),
				'migration_3_7_0'   => method_exists( $model, 'migration_complete' ) ? ( $model::migration_complete() ? 'complete' : 'not complete' ) : 'unknown',
				'offer_index_ready' => $index ? (bool) $index::ready() : null,
				'template_rules'    => $rules ? count( (array) $rules::all() ) : null,
				'mappings'          => (int) ( $mappings['total'] ?? 0 ),
			),
			'notifications' => array(
				'seller_email_on'    => Helper::truthy( $settings['email_notification'] ?? '1' ),
				'seller_address_set' => '' !== trim( (string) ( $settings['dfs-targetemail'] ?? '' ) ),
				'from_address_set'   => '' !== trim( (string) ( $settings['email_from_email'] ?? '' ) ),
				'webhook_set'        => '' !== trim( $webhook ),
				'failures'           => $health ? self::health( (array) $health::state() ) : null,
			),
			'forms'         => array(
				'recaptcha_on'    => Helper::truthy( $settings['dfs-enable-recaptcha'] ?? '' ),
				'escrow_on'       => Helper::truthy( $settings['enable_escrow_payment'] ?? '' ),
				'escrow_set_up'   => method_exists( $model, 'escrow_configured' ) ? (bool) $model::escrow_configured( $settings ) : null,
			),
			'note'          => 'No personal data or secrets: addresses and keys are reported as set or not set.',
		);
	}

	/**
	 * Offer notification failures (NotificationHealth), without offer ids.
	 *
	 * @param array $state NotificationHealth::state().
	 * @return array
	 */
	private static function health( array $state ) {
		$out = array();
		foreach ( array( 'mail' => 'seller_email_failed', 'store' => 'offer_not_saved' ) as $kind => $label ) {
			$entry         = isset( $state[ $kind ] ) && is_array( $state[ $kind ] ) ? $state[ $kind ] : array();
			$out[ $label ] = array(
				'count' => (int) ( $entry['count'] ?? 0 ),
				'last'  => ! empty( $entry['last'] ) ? wp_date( 'c', (int) $entry['last'] ) : null,
			);
		}
		return $out;
	}

	/**
	 * Whether a setting key holds a secret.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function is_secret( $key ) {
		return (bool) preg_match( self::SECRET_PATTERN, (string) $key );
	}

	/**
	 * Whether a value is set (not empty).
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function is_set( $value ) {
		return is_array( $value ) ? (bool) array_filter( $value ) : '' !== trim( (string) $value );
	}

	/**
	 * A setting value, with secrets inside nested arrays hidden too.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function clean( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$out = array();
		foreach ( $value as $k => $v ) {
			$out[ $k ] = ( is_string( $k ) && self::is_secret( $k ) ) ? ( self::is_set( $v ) ? self::HIDDEN : '' ) : self::clean( $v );
		}
		return $out;
	}
}
