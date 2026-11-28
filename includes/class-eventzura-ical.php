<?php
/**
 * Calendar files (iCalendar): .ics downloads, a feed to subscribe to, and "Add to Google Calendar" links.
 *
 * @package Eventzura
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Calendar file output.
 */
class Eventzura_ICal {

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_output' ), 1 );
	}

	/**
	 * Address of the feed with all upcoming events.
	 *
	 * @param int $category Optional category term ID.
	 * @return string
	 */
	public static function feed_url( $category = 0 ) {
		$args = array( 'eventzura_ical' => 'all' );
		if ( $category ) {
			$args['ez_cat'] = (int) $category;
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Address of the .ics file of one event date.
	 *
	 * @param int    $id  Event ID.
	 * @param object $row Occurrence row.
	 * @return string
	 */
	public static function event_url( $id, $row ) {
		return add_query_arg(
			array(
				'eventzura_ical' => (int) $id,
				'ez_date'        => substr( $row->start_local, 0, 10 ),
			),
			home_url( '/' )
		);
	}

	/**
	 * "Add to Google Calendar" link of one event date. Nothing is sent until the visitor clicks it.
	 *
	 * @param int    $id  Event ID.
	 * @param object $row Occurrence row.
	 * @return string
	 */
	public static function google_url( $id, $row ) {
		$data = Eventzura_Event::data( $id );
		return add_query_arg(
			array(
				'action'   => 'TEMPLATE',
				'text'     => rawurlencode( wp_strip_all_tags( get_the_title( $id ) ) ),
				'dates'    => self::stamp( $row, 'start' ) . '/' . self::stamp( $row, 'end' ),
				'details'  => rawurlencode( Eventzura_Event::url( $id, $row ) ),
				'location' => rawurlencode( '' !== Eventzura_Event::where( $data ) && __( 'Online', 'eventzura' ) !== Eventzura_Event::where( $data ) ? Eventzura_Event::where( $data ) : $data['online'] ),
			),
			'https://calendar.google.com/calendar/render'
		);
	}

	/**
	 * Start or end of a date in iCalendar notation.
	 *
	 * @param object $row  Occurrence row.
	 * @param string $edge "start" or "end".
	 * @return string 20261205T190000Z, or 20261205 for all-day events (the end is the day after, as the format requires).
	 */
	public static function stamp( $row, $edge ) {
		if ( (int) $row->all_day ) {
			$day = substr( 'start' === $edge ? $row->start_local : $row->end_local, 0, 10 );
			if ( 'end' === $edge ) {
				$day = gmdate( 'Y-m-d', strtotime( $day . ' 12:00:00 UTC +1 day' ) );
			}
			return str_replace( '-', '', $day );
		}
		$utc = 'start' === $edge ? $row->start_utc : $row->end_utc;
		return gmdate( 'Ymd\THis\Z', strtotime( $utc . ' UTC' ) );
	}

	/**
	 * Sends a feed or a single event when the address asks for one.
	 */
	public static function maybe_output() {
		// No nonce here on purpose: calendar apps (Google Calendar, Apple Calendar, Outlook) subscribe to
		// this address and cannot send one. The request changes nothing and only returns published events
		// that anyone can already see on the site; password-protected events are left out.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public, read-only calendar feed.
		if ( ! isset( $_GET['eventzura_ical'] ) || ! is_scalar( $_GET['eventzura_ical'] ) ) {
			return;
		}
		$what = sanitize_key( wp_unslash( (string) $_GET['eventzura_ical'] ) );
		$date = isset( $_GET['ez_date'] ) && is_scalar( $_GET['ez_date'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['ez_date'] ) ) : '';
		$cat  = isset( $_GET['ez_cat'] ) ? absint( $_GET['ez_cat'] ) : 0;
		// phpcs:enable

		if ( 'all' === $what ) {
			$rows = Eventzura_Store::query(
				array(
					'after_utc' => gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ),
					'category'  => $cat,
					'limit'     => 500,
				)
			);
			$name = 'events';
		} else {
			$id = absint( $what );
			if ( ! $id || Eventzura_Plugin::POST_TYPE !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) {
				return;
			}
			if ( Eventzura_Event::is_locked( $id ) ) {
				return;
			}
			$row = Eventzura_Event::occurrence( $id, $date );
			if ( ! $row ) {
				return;
			}
			$rows = array( $row );
			$name = (string) get_post_field( 'post_name', $id );
		}

		Eventzura_Store::prime( wp_list_pluck( $rows, 'event_id' ) );
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		header( 'Content-Disposition: ' . ( 'all' === $what ? 'inline' : 'attachment' ) . '; filename="' . sanitize_file_name( ( '' !== $name ? $name : 'event' ) . '.ics' ) . '"' );
		echo self::calendar( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar text, escaped for that format in line().
		exit;
	}

	/**
	 * A complete iCalendar document.
	 *
	 * @param object[] $rows Occurrence rows.
	 * @return string
	 */
	public static function calendar( array $rows ) {
		$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Eventzura//WordPress//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			self::line( 'X-WR-CALNAME', wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) ),
		);
		foreach ( $rows as $row ) {
			$id = (int) $row->event_id;
			// Password-protected events are never part of a feed.
			if ( Eventzura_Event::is_locked( $id ) ) {
				continue;
			}
			$data = Eventzura_Event::data( $id );
			$url  = Eventzura_Event::url( $id, $row );
			$text = wp_strip_all_tags( (string) get_post_field( 'post_excerpt', $id ) );

			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:eventzura-' . $id . '-' . preg_replace( '/\D/', '', $row->start_local ) . '@' . $host;
			$lines[] = 'DTSTAMP:' . gmdate( 'Ymd\THis\Z' );
			$lines[] = ( (int) $row->all_day ? 'DTSTART;VALUE=DATE:' : 'DTSTART:' ) . self::stamp( $row, 'start' );
			$lines[] = ( (int) $row->all_day ? 'DTEND;VALUE=DATE:' : 'DTEND:' ) . self::stamp( $row, 'end' );
			$lines[] = self::line( 'SUMMARY', wp_specialchars_decode( wp_strip_all_tags( get_the_title( $id ) ), ENT_QUOTES ) );
			$lines[] = self::line( 'DESCRIPTION', trim( $text . "\n" . $url ) );
			$where   = Eventzura_Event::where( $data );
			if ( '' !== $where ) {
				$lines[] = self::line( 'LOCATION', '' !== $data['venue'] || '' !== $data['address'] ? $where : $data['online'] );
			}
			$lines[] = 'URL:' . esc_url_raw( $url );
			$lines[] = 'END:VEVENT';
		}
		$lines[] = 'END:VCALENDAR';
		return implode( "\r\n", array_map( array( __CLASS__, 'fold' ), $lines ) ) . "\r\n";
	}

	/**
	 * A text property with iCalendar escaping.
	 *
	 * @param string $name  Property name.
	 * @param string $value Text.
	 * @return string
	 */
	public static function line( $name, $value ) {
		$value = str_replace( array( '\\', ';', ',' ), array( '\\\\', '\;', '\,' ), (string) $value );
		$value = str_replace( array( "\r\n", "\r", "\n" ), '\n', $value );
		return $name . ':' . $value;
	}

	/**
	 * Folds a line at 75 bytes without cutting a character in two.
	 *
	 * @param string $line Line.
	 * @return string
	 */
	public static function fold( $line ) {
		if ( strlen( $line ) <= 75 ) {
			return $line;
		}
		$out   = '';
		$chunk = '';
		foreach ( preg_split( '//u', $line, -1, PREG_SPLIT_NO_EMPTY ) as $char ) {
			if ( strlen( $chunk ) + strlen( $char ) > ( '' === $out ? 75 : 74 ) ) {
				$out  .= ( '' === $out ? '' : "\r\n " ) . $chunk;
				$chunk = '';
			}
			$chunk .= $char;
		}
		return $out . ( '' === $out ? '' : "\r\n " ) . $chunk;
	}
}
