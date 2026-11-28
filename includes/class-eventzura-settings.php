<?php
/**
 * Plugin settings.
 *
 * @package Eventzura
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and cleans the settings.
 */
class Eventzura_Settings {

	const OPTION = 'eventzura_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'slug'             => 'events',
			'accent'           => '#2563eb',
			'default_view'     => 'month',
			'map_link'         => 1,
			'notify_admin'     => 1,
			'notify_email'     => '',
			'delete_on_remove' => 0,
		);
	}

	/**
	 * All settings merged with the defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Cleans submitted settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$clean = self::defaults();

		$slug          = isset( $input['slug'] ) ? sanitize_title( (string) $input['slug'] ) : '';
		$clean['slug'] = '' !== $slug ? $slug : 'events';

		$accent          = isset( $input['accent'] ) ? sanitize_hex_color( (string) $input['accent'] ) : '';
		$clean['accent'] = $accent ? $accent : '#2563eb';

		$view                  = isset( $input['default_view'] ) ? sanitize_key( $input['default_view'] ) : 'month';
		$clean['default_view'] = in_array( $view, array( 'month', 'list' ), true ) ? $view : 'month';

		foreach ( array( 'map_link', 'notify_admin', 'delete_on_remove' ) as $flag ) {
			$clean[ $flag ] = empty( $input[ $flag ] ) ? 0 : 1;
		}

		$email                 = isset( $input['notify_email'] ) ? sanitize_email( (string) $input['notify_email'] ) : '';
		$clean['notify_email'] = is_email( $email ) ? $email : '';

		return $clean;
	}

	/**
	 * Address that receives RSVP notifications.
	 *
	 * @return string
	 */
	public static function notify_email() {
		$email = (string) self::get( 'notify_email' );
		return '' !== $email ? $email : (string) get_option( 'admin_email' );
	}
}
