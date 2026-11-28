<?php
/**
 * Recurrence rules: turns "every 2nd Tuesday" into dates.
 *
 * Works on wall-clock times in one time zone, so a 19:00 event stays at 19:00 across daylight saving changes.
 *
 * @package Eventzura
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Recurrence calculations. No database access.
 */
class Eventzura_Recurrence {

	/**
	 * Most dates one event may produce.
	 */
	const MAX = 750;

	/**
	 * A rule that does not repeat.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'freq'     => 'none',
			'interval' => 1,
			'weekdays' => array(),
			'monthly'  => 'date',
			'ends'     => 'never',
			'until'    => '',
			'count'    => 10,
		);
	}

	/**
	 * Cleans a rule.
	 *
	 * @param mixed $rule Raw rule.
	 * @return array
	 */
	public static function sanitize( $rule ) {
		$rule  = is_array( $rule ) ? $rule : array();
		$clean = self::defaults();

		$freq          = isset( $rule['freq'] ) ? sanitize_key( $rule['freq'] ) : 'none';
		$clean['freq'] = in_array( $freq, array( 'none', 'daily', 'weekly', 'monthly', 'yearly' ), true ) ? $freq : 'none';

		$clean['interval'] = max( 1, min( 99, isset( $rule['interval'] ) ? absint( $rule['interval'] ) : 1 ) );

		$days = array();
		foreach ( isset( $rule['weekdays'] ) && is_array( $rule['weekdays'] ) ? $rule['weekdays'] : array() as $day ) {
			$day = absint( $day );
			if ( $day <= 6 ) {
				$days[ $day ] = $day;
			}
		}
		sort( $days );
		$clean['weekdays'] = array_values( $days );

		$monthly          = isset( $rule['monthly'] ) ? sanitize_key( $rule['monthly'] ) : 'date';
		$clean['monthly'] = in_array( $monthly, array( 'date', 'weekday' ), true ) ? $monthly : 'date';

		$ends          = isset( $rule['ends'] ) ? sanitize_key( $rule['ends'] ) : 'never';
		$clean['ends'] = in_array( $ends, array( 'never', 'until', 'count' ), true ) ? $ends : 'never';

		$until          = isset( $rule['until'] ) ? (string) $rule['until'] : '';
		$clean['until'] = self::is_date( $until ) ? $until : '';
		if ( 'until' === $clean['ends'] && '' === $clean['until'] ) {
			$clean['ends'] = 'never';
		}

		$clean['count'] = max( 1, min( self::MAX, isset( $rule['count'] ) ? absint( $rule['count'] ) : 10 ) );

		return $clean;
	}

	/**
	 * Whether a string is a real Y-m-d date.
	 *
	 * @param string $date Date.
	 * @return bool
	 */
	public static function is_date( $date ) {
		return is_string( $date ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * Start times of an event.
	 *
	 * @param DateTimeImmutable $start    First start, in the event's time zone.
	 * @param array             $rule     Sanitized rule.
	 * @param array             $exdates  Skipped dates, Y-m-d.
	 * @param DateTimeImmutable $horizon  Do not produce starts after this moment.
	 * @return DateTimeImmutable[]
	 */
	public static function starts( DateTimeImmutable $start, array $rule, array $exdates, DateTimeImmutable $horizon ) {
		$rule = array_merge( self::defaults(), $rule );
		$skip = array_flip( $exdates );
		$out  = array();

		if ( 'none' === $rule['freq'] ) {
			return array( $start );
		}

		$until = null;
		if ( 'until' === $rule['ends'] && self::is_date( $rule['until'] ) ) {
			$until = new DateTimeImmutable( $rule['until'] . ' 23:59:59', $start->getTimezone() );
		}
		$limit = 'count' === $rule['ends'] ? min( self::MAX, (int) $rule['count'] ) : self::MAX;
		$made  = 0;

		foreach ( self::candidates( $start, $rule, $horizon ) as $date ) {
			if ( $date > $horizon || ( $until && $date > $until ) || $made >= $limit ) {
				break;
			}
			// A skipped date still counts towards "ends after N times", like in other calendars.
			++$made;
			if ( ! isset( $skip[ $date->format( 'Y-m-d' ) ] ) ) {
				$out[] = $date;
			}
		}
		return $out;
	}

	/**
	 * Candidate starts in order, without end conditions or skipped dates.
	 *
	 * @param DateTimeImmutable $start   First start.
	 * @param array             $rule    Rule.
	 * @param DateTimeImmutable $horizon Last moment.
	 * @return Generator
	 */
	private static function candidates( DateTimeImmutable $start, array $rule, DateTimeImmutable $horizon ) {
		$interval = max( 1, (int) $rule['interval'] );
		$time     = array( (int) $start->format( 'G' ), (int) $start->format( 'i' ), (int) $start->format( 's' ) );
		$guard    = 0;

		switch ( $rule['freq'] ) {
			case 'daily':
				$date = $start;
				while ( $date <= $horizon && $guard++ < 20000 ) {
					yield $date;
					$date = $date->modify( '+' . $interval . ' days' )->setTime( $time[0], $time[1], $time[2] );
				}
				break;

			case 'weekly':
				$days = $rule['weekdays'] ? $rule['weekdays'] : array( (int) $start->format( 'w' ) );
				// Sunday of the first week.
				$week = $start->modify( '-' . (int) $start->format( 'w' ) . ' days' );
				while ( $week <= $horizon && $guard++ < 20000 ) {
					foreach ( $days as $day ) {
						$date = $week->modify( '+' . $day . ' days' )->setTime( $time[0], $time[1], $time[2] );
						if ( $date >= $start ) {
							yield $date;
						}
					}
					$week = $week->modify( '+' . ( 7 * $interval ) . ' days' );
				}
				break;

			case 'monthly':
				$day    = (int) $start->format( 'j' );
				$nth    = (int) ceil( $day / 7 );
				$wday   = (int) $start->format( 'w' );
				$cursor = $start->modify( 'first day of this month' );
				while ( $cursor <= $horizon && $guard++ < 20000 ) {
					$year  = (int) $cursor->format( 'Y' );
					$month = (int) $cursor->format( 'n' );
					$date  = null;
					if ( 'weekday' === $rule['monthly'] ) {
						$date = self::nth_weekday( $cursor, $wday, 5 === $nth ? -1 : $nth );
					} elseif ( checkdate( $month, $day, $year ) ) {
						$date = $cursor->setDate( $year, $month, $day );
					}
					if ( $date ) {
						$date = $date->setTime( $time[0], $time[1], $time[2] );
						if ( $date >= $start ) {
							yield $date;
						}
					}
					$cursor = $cursor->modify( '+' . $interval . ' months' );
				}
				break;

			case 'yearly':
				$month = (int) $start->format( 'n' );
				$day   = (int) $start->format( 'j' );
				$year  = (int) $start->format( 'Y' );
				while ( $guard++ < 2000 ) {
					if ( checkdate( $month, $day, $year ) ) {
						$date = $start->setDate( $year, $month, $day )->setTime( $time[0], $time[1], $time[2] );
						if ( $date > $horizon ) {
							break;
						}
						yield $date;
					} elseif ( $year > (int) $horizon->format( 'Y' ) ) {
						break;
					}
					$year += $interval;
				}
				break;
		}
	}

	/**
	 * The nth (or last, with -1) given weekday of a month.
	 *
	 * @param DateTimeImmutable $month_start First day of the month.
	 * @param int               $weekday     0 (Sunday) to 6.
	 * @param int               $nth         1 to 4, or -1 for the last one.
	 * @return DateTimeImmutable|null
	 */
	public static function nth_weekday( DateTimeImmutable $month_start, $weekday, $nth ) {
		$days = (int) $month_start->format( 't' );
		if ( -1 === $nth ) {
			$last = $month_start->setDate( (int) $month_start->format( 'Y' ), (int) $month_start->format( 'n' ), $days );
			$back = ( (int) $last->format( 'w' ) - $weekday + 7 ) % 7;
			return $last->modify( '-' . $back . ' days' );
		}
		$ahead = ( $weekday - (int) $month_start->format( 'w' ) + 7 ) % 7;
		$day   = 1 + $ahead + 7 * ( $nth - 1 );
		return $day <= $days ? $month_start->setDate( (int) $month_start->format( 'Y' ), (int) $month_start->format( 'n' ), $day ) : null;
	}

	/**
	 * A sentence that describes a rule, for example "Every 2 weeks on Monday and Friday".
	 *
	 * @param array             $rule  Rule.
	 * @param DateTimeImmutable $start First start.
	 * @return string Empty when the event does not repeat.
	 */
	public static function describe( array $rule, DateTimeImmutable $start ) {
		global $wp_locale;
		$rule = array_merge( self::defaults(), $rule );
		$n    = (int) $rule['interval'];
		$text = '';

		switch ( $rule['freq'] ) {
			case 'daily':
				/* translators: %d: number of days. */
				$text = 1 === $n ? __( 'Every day', 'eventzura' ) : sprintf( _n( 'Every %d day', 'Every %d days', $n, 'eventzura' ), $n );
				break;
			case 'weekly':
				$days  = $rule['weekdays'] ? $rule['weekdays'] : array( (int) $start->format( 'w' ) );
				$names = array();
				foreach ( $days as $day ) {
					$names[] = $wp_locale->get_weekday( $day );
				}
				$list = wp_sprintf( '%l', $names );
				/* translators: %s: weekday names. */
				$text = 1 === $n ? sprintf( __( 'Every week on %s', 'eventzura' ), $list ) : sprintf(
					/* translators: 1: number of weeks, 2: weekday names. */
					_n( 'Every %1$d week on %2$s', 'Every %1$d weeks on %2$s', $n, 'eventzura' ),
					$n,
					$list
				);
				break;
			case 'monthly':
				if ( 'weekday' === $rule['monthly'] ) {
					$day    = (int) $start->format( 'j' );
					$nth    = (int) ceil( $day / 7 );
					$last   = 5 === $nth;
					$labels = array(
						1 => __( 'first', 'eventzura' ),
						2 => __( 'second', 'eventzura' ),
						3 => __( 'third', 'eventzura' ),
						4 => __( 'fourth', 'eventzura' ),
					);
					$which  = $last ? __( 'last', 'eventzura' ) : $labels[ $nth ];
					$on     = sprintf(
						/* translators: 1: first, second, third, fourth or last, 2: weekday name. */
						__( 'the %1$s %2$s', 'eventzura' ),
						$which,
						$wp_locale->get_weekday( (int) $start->format( 'w' ) )
					);
				} else {
					/* translators: %s: day of the month, for example 15. */
					$on = sprintf( __( 'day %s', 'eventzura' ), $start->format( 'j' ) );
				}
				/* translators: %s: for example "the second Tuesday" or "day 15". */
				$text = 1 === $n ? sprintf( __( 'Every month on %s', 'eventzura' ), $on ) : sprintf(
					/* translators: 1: number of months, 2: for example "the second Tuesday". */
					_n( 'Every %1$d month on %2$s', 'Every %1$d months on %2$s', $n, 'eventzura' ),
					$n,
					$on
				);
				break;
			case 'yearly':
				/* translators: %d: number of years. */
				$text = 1 === $n ? __( 'Every year', 'eventzura' ) : sprintf( _n( 'Every %d year', 'Every %d years', $n, 'eventzura' ), $n );
				break;
			default:
				return '';
		}

		if ( 'until' === $rule['ends'] && self::is_date( $rule['until'] ) ) {
			$until = new DateTimeImmutable( $rule['until'] . ' 12:00:00', $start->getTimezone() );
			/* translators: 1: repeat description, 2: date. */
			$text = sprintf( __( '%1$s, until %2$s', 'eventzura' ), $text, wp_date( get_option( 'date_format' ), $until->getTimestamp(), $start->getTimezone() ) );
		} elseif ( 'count' === $rule['ends'] ) {
			/* translators: 1: repeat description, 2: number of times. */
			$text = sprintf( _n( '%1$s, %2$d time', '%1$s, %2$d times', (int) $rule['count'], 'eventzura' ), $text, (int) $rule['count'] );
		}
		return $text;
	}
}
