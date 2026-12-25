<?php
/**
 * A stand-in for FluentCart's coupon model (FluentCart itself is not loaded in the tests): keeps the coupons it
 * "saves" in memory, and can be told to fail.
 *
 * @package Flotille\Bridge_To_Fluent
 */

namespace FluentCart\App\Models;

/**
 * Coupon.
 */
class Coupon {

	/**
	 * Saved coupons by code.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public static array $saved = array();

	/**
	 * Whether the next save fails.
	 *
	 * @var bool
	 */
	public static bool $fail = false;

	/**
	 * ID once saved.
	 *
	 * @var int|null
	 */
	public $id = null;

	/**
	 * Fields.
	 *
	 * @var array<string, mixed>
	 */
	public array $fields = array();

	/**
	 * Fills the fields.
	 *
	 * @param array<string, mixed> $fields Fields.
	 * @return static
	 */
	public function fill( array $fields ) {
		$this->fields = $fields;
		return $this;
	}

	/**
	 * Saves.
	 *
	 * @return bool
	 */
	public function save() {
		if ( self::$fail ) {
			throw new \RuntimeException( 'Database error' );
		}
		$this->id                                  = count( self::$saved ) + 1;
		self::$saved[ (string) $this->fields['code'] ] = $this->fields;
		return true;
	}

	/**
	 * A query by one column.
	 *
	 * @param string $column Column.
	 * @param mixed  $value  Value.
	 * @return object
	 */
	public static function where( $column, $value ) {
		$found = 'code' === $column && isset( self::$saved[ (string) $value ] );
		return new class( $found ) {
			/**
			 * Whether a row matched.
			 *
			 * @var bool
			 */
			private bool $found;

			/**
			 * @param bool $found Whether a row matched.
			 */
			public function __construct( bool $found ) {
				$this->found = $found;
			}

			/**
			 * The first row, or null.
			 *
			 * @return object|null
			 */
			public function first() {
				return $this->found ? new \stdClass() : null;
			}
		};
	}
}
