<?php
/**
 * The running edition, and its classes by name.
 *
 * @package ThemeAtelier\DomainForSaleMcp
 */

namespace ThemeAtelier\DomainForSaleMcp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Host {

	/**
	 * The edition, once asked for.
	 *
	 * @var Edition|null|false False before the first lookup.
	 */
	private static $edition = false;

	/**
	 * The edition that booted, or null when none supplied one.
	 *
	 * @return Edition|null
	 */
	public static function edition() {
		if ( false === self::$edition ) {
			/**
			 * The Domain For Sale edition the MCP module works for.
			 *
			 * @param Edition|null $edition Default null.
			 */
			$edition       = apply_filters( 'domain_for_sale_mcp_edition', null );
			self::$edition = $edition instanceof Edition ? $edition : null;
		}
		return self::$edition;
	}

	/**
	 * Forget the edition (tests switch editions within one process).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$edition = false;
	}

	/**
	 * Fully qualified name of an edition class, or '' when it does not exist.
	 *
	 * @param string $relative Class below the edition namespace, e.g. Includes\DomainModel.
	 * @return string
	 */
	public static function cls( $relative ) {
		$edition = self::edition();
		if ( ! $edition ) {
			return '';
		}
		$class = $edition->ns() . '\\' . ltrim( (string) $relative, '\\' );
		return class_exists( $class ) ? $class : '';
	}

	/**
	 * Call a static method of an edition class.
	 *
	 * @param string $relative Class below the edition namespace.
	 * @param string $method   Static method.
	 * @param mixed  ...$args  Arguments.
	 * @return mixed
	 * @throws \RuntimeException When the class or method is missing (caught by Registry::wrap).
	 */
	public static function call( $relative, $method, ...$args ) {
		$class = self::cls( $relative );
		if ( '' === $class || ! method_exists( $class, $method ) ) {
			throw new \RuntimeException( "Domain For Sale has no {$relative}::{$method}()." );
		}
		return call_user_func_array( array( $class, $method ), $args );
	}

	/**
	 * A class constant of an edition class.
	 *
	 * @param string $relative Class below the edition namespace.
	 * @param string $name     Constant.
	 * @param mixed  $fallback Returned when the class or constant is missing.
	 * @return mixed
	 */
	public static function constant( $relative, $name, $fallback = null ) {
		$class = self::cls( $relative );
		return ( '' !== $class && defined( $class . '::' . $name ) ) ? constant( $class . '::' . $name ) : $fallback;
	}
}
