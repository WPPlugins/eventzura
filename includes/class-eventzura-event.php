<?php
/**
 * One event: its details, its dates and how they are shown.
 *
 * @package Eventzura
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Event data.
 */
class Eventzura_Event {

	/**
	 * Text fields of an event: key => maximum length.
	 *
	 * @return array
	 */
	public static function text_fields() {
		return array(
			'venue'     => 190,
			'address'   => 300,
			'cost'      => 100,
			'organizer' => 190,
		);
	}

	/**
	 * Event details with defaults.
	 *
	 * @param int $id Event ID.
	 * @return array
	 */
	public static function data( $id ) {
		$data = array(
			'start'    => (string) get_post_meta( $id, '_eventzura_start', true ),
			'end'      => (string) get_post_meta( $id, '_eventzura_end', true ),
			'all_day'  => (bool) get_post_meta( $id, '_eventzura_all_day', true ),
			'rule'     => Eventzura_Recurrence::sanitize( get_post_meta( $id, '_eventzura_rule', true ) ),
			'exdates'  => array_values( array_filter( (array) get_post_meta( $id, '_eventzura_exdates', true ), array( 'Eventzura_Recurrence', 'is_date' ) ) ),
			'online'   => (string) get_post_meta( $id, '_eventzura_online', true ),
			'link'     => (string) get_post_meta( $id, '_eventzura_link', true ),
			'rsvp'     => (bool) get_post_meta( $id, '_eventzura_rsvp', true ),
			'capacity' => (int) get_post_meta( $id, '_eventzura_capacity', true ),
		);
		foreach ( array_keys( self::text_fields() ) as $key ) {
			$data[ $key ] = (string) get_post_meta( $id, '_eventzura_' . $key, true );
		}
		return $data;
	}

	/**
	 * Whether an event has a date.
	 *
	 * @param int $id Event ID.
	 * @return bool
	 */
	public static function has_date( $id ) {
		return '' !== (string) get_post_meta( $id, '_eventzura_start', true );
	}

	/**
	 * A local date-time string as an object in the site's time zone.
	 *
	 * @param string $local Y-m-d H:i:s.
	 * @return DateTimeImmutable|null
	 */
	public static function local( $local ) {
		$date = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', (string) $local, wp_timezone() );
		return $date ? $date : null;
	}

	/**
	 * Cleans submitted event details.
	 *
	 * @param array $input Unslashed input: start_date, start_time, end_date, end_time, all_day, rule, exdates, venue, ...
	 * @return array|WP_Error Clean details, or an error when there is no valid start date.
	 */
	public static function sanitize( array $input ) {
		$start_date = isset( $input['start_date'] ) ? sanitize_text_field( (string) $input['start_date'] ) : '';
		if ( ! Eventzura_Recurrence::is_date( $start_date ) ) {
			return new WP_Error( 'eventzura_no_date', __( 'Please choose a start date.', 'eventzura' ) );
		}
		$all_day    = ! empty( $input['all_day'] );
		$end_date   = isset( $input['end_date'] ) ? sanitize_text_field( (string) $input['end_date'] ) : '';
		$end_date   = Eventzura_Recurrence::is_date( $end_date ) ? $end_date : $start_date;
		$start_time = self::clean_time( isset( $input['start_time'] ) ? $input['start_time'] : '', '09:00' );
		$end_time   = self::clean_time( isset( $input['end_time'] ) ? $input['end_time'] : '', '' );

		if ( $all_day ) {
			$start = $start_date . ' 00:00:00';
			$end   = max( $start_date, $end_date ) . ' 23:59:59';
		} else {
			$start = $start_date . ' ' . $start_time . ':00';
			$end   = $end_date . ' ' . ( '' !== $end_time ? $end_time : $start_time ) . ':00';
			if ( '' === $end_time || $end <= $start ) {
				// No end, or an end before the start: one hour long.
				$end = self::local( $start )->modify( '+1 hour' )->format( 'Y-m-d H:i:s' );
			}
		}

		$exdates = array();
		$raw     = isset( $input['exdates'] ) ? $input['exdates'] : array();
		$raw     = is_array( $raw ) ? $raw : preg_split( '/[\s,;]+/', (string) $raw );
		foreach ( $raw as $date ) {
			$date = trim( (string) $date );
			if ( Eventzura_Recurrence::is_date( $date ) ) {
				$exdates[ $date ] = $date;
			}
		}
		sort( $exdates );

		$clean = array(
			'start'    => $start,
			'end'      => $end,
			'all_day'  => $all_day,
			'rule'     => Eventzura_Recurrence::sanitize( isset( $input['rule'] ) ? $input['rule'] : array() ),
			'exdates'  => array_values( $exdates ),
			'online'   => isset( $input['online'] ) ? esc_url_raw( trim( (string) $input['online'] ), array( 'http', 'https' ) ) : '',
			'link'     => isset( $input['link'] ) ? esc_url_raw( trim( (string) $input['link'] ), array( 'http', 'https' ) ) : '',
			'rsvp'     => ! empty( $input['rsvp'] ),
			'capacity' => isset( $input['capacity'] ) ? min( 100000, absint( $input['capacity'] ) ) : 0,
		);
		foreach ( self::text_fields() as $key => $length ) {
			$clean[ $key ] = isset( $input[ $key ] ) ? mb_substr( sanitize_text_field( (string) $input[ $key ] ), 0, $length ) : '';
		}
		return $clean;
	}

	/**
	 * A time as H:i.
	 *
	 * @param mixed  $time     Submitted time.
	 * @param string $fallback Used when the time is not valid.
	 * @return string
	 */
	private static function clean_time( $time, $fallback ) {
		$time = trim( (string) $time );
		return preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $time ) ? $time : $fallback;
	}

	/**
	 * Stores clean event details and rebuilds the dates.
	 *
	 * @param int   $id    Event ID.
	 * @param array $clean Output of sanitize().
	 */
	public static function save( $id, array $clean ) {
		update_post_meta( $id, '_eventzura_start', $clean['start'] );
		update_post_meta( $id, '_eventzura_end', $clean['end'] );
		update_post_meta( $id, '_eventzura_all_day', $clean['all_day'] ? '1' : '0' );
		update_post_meta( $id, '_eventzura_rule', $clean['rule'] );
		update_post_meta( $id, '_eventzura_repeats', 'none' === $clean['rule']['freq'] ? '0' : '1' );
		update_post_meta( $id, '_eventzura_exdates', $clean['exdates'] );
		update_post_meta( $id, '_eventzura_online', $clean['online'] );
		update_post_meta( $id, '_eventzura_link', $clean['link'] );
		update_post_meta( $id, '_eventzura_rsvp', $clean['rsvp'] ? '1' : '0' );
		update_post_meta( $id, '_eventzura_capacity', (int) $clean['capacity'] );
		foreach ( array_keys( self::text_fields() ) as $key ) {
			update_post_meta( $id, '_eventzura_' . $key, wp_slash( $clean[ $key ] ) );
		}
		self::sync( $id );
	}

	/**
	 * Rebuilds the stored dates of an event from its details.
	 *
	 * @param int $id Event ID.
	 * @return int Number of dates.
	 */
	public static function sync( $id ) {
		$data  = self::data( $id );
		$start = self::local( $data['start'] );
		$end   = self::local( $data['end'] );
		if ( ! $start || ! $end ) {
			Eventzura_Store::delete_occurrences( $id );
			return 0;
		}
		$utc      = new DateTimeZone( 'UTC' );
		$horizon  = new DateTimeImmutable( '+2 years', wp_timezone() );
		$horizon  = $start > $horizon ? $start : $horizon;
		$days     = (int) $start->setTime( 0, 0 )->diff( $end->setTime( 0, 0 ) )->days;
		$end_time = array( (int) $end->format( 'G' ), (int) $end->format( 'i' ), (int) $end->format( 's' ) );
		$rows     = array();

		foreach ( Eventzura_Recurrence::starts( $start, $data['rule'], $data['exdates'], $horizon ) as $date ) {
			// Same wall-clock end on every date, so daylight saving changes do not shift it.
			$date_end = $date->modify( '+' . $days . ' days' )->setTime( $end_time[0], $end_time[1], $end_time[2] );
			$rows[]   = array(
				'start_local' => $date->format( 'Y-m-d H:i:s' ),
				'end_local'   => $date_end->format( 'Y-m-d H:i:s' ),
				'start_utc'   => $date->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
				'end_utc'     => $date_end->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
				'all_day'     => $data['all_day'],
			);
		}
		Eventzura_Store::replace_occurrences( $id, $rows );
		return count( $rows );
	}

	/**
	 * The date to show for an event: the requested one, else the next one, else the last one.
	 *
	 * @param int    $id   Event ID.
	 * @param string $date Optional Y-m-d of the wanted date.
	 * @return object|null Occurrence row.
	 */
	public static function occurrence( $id, $date = '' ) {
		$rows = self::occurrences( $id );
		if ( ! $rows ) {
			return null;
		}
		if ( Eventzura_Recurrence::is_date( $date ) ) {
			foreach ( $rows as $row ) {
				if ( 0 === strpos( $row->start_local, $date ) ) {
					return $row;
				}
			}
		}
		$now = gmdate( 'Y-m-d H:i:s' );
		foreach ( $rows as $row ) {
			if ( $row->end_utc >= $now ) {
				return $row;
			}
		}
		return end( $rows );
	}

	/**
	 * All stored dates of an event, whatever its status (so previews work).
	 *
	 * @param int $id Event ID.
	 * @return object[]
	 */
	public static function occurrences( $id ) {
		global $wpdb;
		$key  = 'occ_' . (int) $id . '_' . wp_cache_get_last_changed( 'eventzura' );
		$rows = wp_cache_get( $key, 'eventzura' );
		if ( ! is_array( $rows ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own table; cached just above.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT event_id, start_local, end_local, start_utc, end_utc, all_day FROM %i WHERE event_id = %d ORDER BY start_local ASC', Eventzura_Store::occurrences(), $id ) );
			$rows = is_array( $rows ) ? $rows : array();
			wp_cache_set( $key, $rows, 'eventzura', HOUR_IN_SECONDS );
		}
		return $rows;
	}

	/**
	 * Upcoming dates of an event.
	 *
	 * @param int $id    Event ID.
	 * @param int $limit Maximum.
	 * @return object[]
	 */
	public static function upcoming( $id, $limit ) {
		$now = gmdate( 'Y-m-d H:i:s' );
		$out = array();
		foreach ( self::occurrences( $id ) as $row ) {
			if ( $row->end_utc >= $now ) {
				$out[] = $row;
				if ( count( $out ) >= $limit ) {
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Whether a date is over.
	 *
	 * @param object $row Occurrence row.
	 * @return bool
	 */
	public static function is_past( $row ) {
		return $row->end_utc < gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Address of an event page for one date.
	 *
	 * @param int    $id  Event ID.
	 * @param object $row Occurrence row, or null.
	 * @return string
	 */
	public static function url( $id, $row = null ) {
		$url = (string) get_permalink( $id );
		if ( $row && get_post_meta( $id, '_eventzura_repeats', true ) ) {
			$url = add_query_arg( 'ez_date', substr( $row->start_local, 0, 10 ), $url );
		}
		return $url;
	}

	/**
	 * Formats a local date-time string with the site's formats.
	 *
	 * @param string $local  Y-m-d H:i:s in the site's time zone.
	 * @param string $format PHP date format.
	 * @return string
	 */
	public static function format( $local, $format ) {
		$date = self::local( $local );
		return $date ? wp_date( $format, $date->getTimestamp(), wp_timezone() ) : '';
	}

	/**
	 * When a date takes place, as text. For example "December 5, 2026, 7:00 pm – 9:00 pm".
	 *
	 * @param object $row       Occurrence row.
	 * @param bool   $with_date Include the date (false gives only the time).
	 * @return string
	 */
	public static function when( $row, $with_date = true ) {
		$date_format = (string) get_option( 'date_format' );
		$time_format = (string) get_option( 'time_format' );
		$same_day    = substr( $row->start_local, 0, 10 ) === substr( $row->end_local, 0, 10 );

		if ( (int) $row->all_day ) {
			if ( ! $with_date ) {
				return __( 'All day', 'eventzura' );
			}
			return $same_day ? self::format( $row->start_local, $date_format ) : sprintf(
				/* translators: 1: start date, 2: end date. */
				__( '%1$s – %2$s', 'eventzura' ),
				self::format( $row->start_local, $date_format ),
				self::format( $row->end_local, $date_format )
			);
		}

		if ( $same_day ) {
			$time = sprintf(
				/* translators: 1: start time, 2: end time. */
				__( '%1$s – %2$s', 'eventzura' ),
				self::format( $row->start_local, $time_format ),
				self::format( $row->end_local, $time_format )
			);
			if ( ! $with_date ) {
				return $time;
			}
			/* translators: 1: date, 2: time or time range. */
			return sprintf( __( '%1$s, %2$s', 'eventzura' ), self::format( $row->start_local, $date_format ), $time );
		}

		if ( ! $with_date ) {
			return self::format( $row->start_local, $time_format );
		}
		return sprintf(
			/* translators: 1: start date and time, 2: end date and time. */
			__( '%1$s – %2$s', 'eventzura' ),
			self::format( $row->start_local, $date_format . ', ' . $time_format ),
			self::format( $row->end_local, $date_format . ', ' . $time_format )
		);
	}

	/**
	 * Whether an event is password protected and the visitor has not entered the password.
	 * Such events show only their title, date and link in public places.
	 *
	 * @param int $id Event ID.
	 * @return bool
	 */
	public static function is_locked( $id ) {
		return post_password_required( (int) $id );
	}

	/**
	 * Where an event takes place, as one line of text.
	 *
	 * @param array $data Event details.
	 * @return string
	 */
	public static function where( array $data ) {
		$parts = array_filter( array( $data['venue'], $data['address'] ) );
		if ( ! $parts && '' !== $data['online'] ) {
			return __( 'Online', 'eventzura' );
		}
		return implode( ', ', $parts );
	}
}
