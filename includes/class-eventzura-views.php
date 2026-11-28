<?php
/**
 * Calendar views: the month grid and the upcoming list.
 *
 * @package Eventzura
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the HTML of the calendar.
 */
class Eventzura_Views {

	/**
	 * Cleans view options from a shortcode, block or request.
	 *
	 * @param array $atts Raw options.
	 * @return array view, category (term ID), fixed (category cannot be changed), limit, month (Y-m), page, base (URL), switcher.
	 */
	public static function args( array $atts ) {
		$view  = isset( $atts['view'] ) ? sanitize_key( $atts['view'] ) : '';
		$view  = in_array( $view, array( 'month', 'list' ), true ) ? $view : (string) Eventzura_Settings::get( 'default_view' );
		$month = isset( $atts['month'] ) && preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', (string) $atts['month'] ) ? (string) $atts['month'] : '';
		if ( '' !== $month && ( (int) substr( $month, 0, 4 ) < 1971 || (int) substr( $month, 0, 4 ) > 2199 ) ) {
			$month = '';
		}

		$category = 0;
		if ( isset( $atts['category'] ) && '' !== (string) $atts['category'] ) {
			$raw  = (string) $atts['category'];
			$term = ctype_digit( $raw ) ? get_term( (int) $raw, Eventzura_Plugin::TAXONOMY ) : get_term_by( 'slug', sanitize_title( $raw ), Eventzura_Plugin::TAXONOMY );
			if ( $term && ! is_wp_error( $term ) ) {
				$category = (int) $term->term_id;
			}
		}

		$base = isset( $atts['base'] ) ? wp_validate_redirect( esc_url_raw( (string) $atts['base'] ), '' ) : '';

		return array(
			'view'     => $view,
			'category' => $category,
			'fixed'    => ! empty( $atts['fixed'] ),
			'limit'    => max( 1, min( 50, isset( $atts['limit'] ) ? absint( $atts['limit'] ) : 10 ) ),
			'month'    => $month,
			'page'     => max( 1, min( 500, isset( $atts['page'] ) ? (int) $atts['page'] : 1 ) ),
			'base'     => $base,
			'switcher' => ! isset( $atts['switcher'] ) || ! in_array( $atts['switcher'], array( 'no', 'false', '0', 0, false ), true ),
		);
	}

	/**
	 * A link to the same calendar in another state.
	 *
	 * @param array $args    Current options.
	 * @param array $changes Options to change.
	 * @return string
	 */
	public static function link( array $args, array $changes ) {
		$next  = array_merge( $args, $changes );
		$query = array(
			'ez_view'  => $next['view'],
			'ez_month' => 'month' === $next['view'] && '' !== $next['month'] ? $next['month'] : false,
			'ez_page'  => 'list' === $next['view'] && $next['page'] > 1 ? $next['page'] : false,
			'ez_cat'   => ! $next['fixed'] && $next['category'] ? $next['category'] : false,
		);
		$base  = '' !== $args['base'] ? $args['base'] : (string) get_permalink();
		return add_query_arg( $query, remove_query_arg( array( 'ez_view', 'ez_month', 'ez_page', 'ez_cat' ), $base ) ) . '#eventzura';
	}

	/**
	 * The whole calendar.
	 *
	 * @param array $args Output of args().
	 * @return string HTML.
	 */
	public static function render( array $args ) {
		$state = array(
			'view'     => $args['view'],
			'category' => $args['category'],
			'fixed'    => $args['fixed'] ? 1 : 0,
			'limit'    => $args['limit'],
			'switcher' => $args['switcher'] ? 1 : 0,
		);
		$html  = '<div class="eventzura" id="eventzura" data-eventzura="' . esc_attr( wp_json_encode( $state ) ) . '" style="--eventzura-accent:' . esc_attr( (string) Eventzura_Settings::get( 'accent' ) ) . '">';
		$html .= self::inner( $args );
		$html .= '</div>';
		return $html;
	}

	/**
	 * Toolbar and body. This part is replaced when visitors move through the calendar.
	 *
	 * @param array $args Output of args().
	 * @return string HTML.
	 */
	public static function inner( array $args ) {
		$html  = '<div class="eventzura__inner">';
		$html .= self::toolbar( $args );
		$html .= '<div class="eventzura__body" aria-live="polite">';
		$html .= 'month' === $args['view'] ? self::month( $args ) : self::upcoming( $args );
		$html .= '</div>';
		$html .= '<p class="eventzura__subscribe"><a href="' . esc_url( Eventzura_ICal::feed_url( $args['category'] ) ) . '">' . esc_html__( 'Subscribe to this calendar (iCal)', 'eventzura' ) . '</a></p>';
		$html .= '</div>';
		return $html;
	}

	/**
	 * View tabs and the category filter.
	 *
	 * @param array $args Options.
	 * @return string HTML.
	 */
	private static function toolbar( array $args ) {
		$html = '<div class="eventzura__toolbar">';
		if ( $args['switcher'] ) {
			$html .= '<div class="eventzura__views" role="group" aria-label="' . esc_attr__( 'Calendar view', 'eventzura' ) . '">';
			foreach ( array(
				'month' => __( 'Month', 'eventzura' ),
				'list'  => __( 'List', 'eventzura' ),
			) as $view => $label ) {
				$html .= '<a class="eventzura__view' . ( $view === $args['view'] ? ' is-current' : '' ) . '" href="' . esc_url(
					self::link(
						$args,
						array(
							'view' => $view,
							'page' => 1,
						)
					)
				) . '"' . ( $view === $args['view'] ? ' aria-current="true"' : '' ) . ' data-eventzura-nav>' . esc_html( $label ) . '</a>';
			}
			$html .= '</div>';
		}

		if ( ! $args['fixed'] ) {
			$terms = get_terms(
				array(
					'taxonomy'   => Eventzura_Plugin::TAXONOMY,
					'hide_empty' => true,
				)
			);
			if ( is_array( $terms ) && count( $terms ) > 1 ) {
				$html .= '<form class="eventzura__filter" method="get" action="' . esc_url( remove_query_arg( array( 'ez_view', 'ez_month', 'ez_page', 'ez_cat' ), '' !== $args['base'] ? $args['base'] : (string) get_permalink() ) ) . '#eventzura">';
				$html .= '<input type="hidden" name="ez_view" value="' . esc_attr( $args['view'] ) . '">';
				if ( 'month' === $args['view'] && '' !== $args['month'] ) {
					$html .= '<input type="hidden" name="ez_month" value="' . esc_attr( $args['month'] ) . '">';
				}
				$html .= '<label class="screen-reader-text" for="eventzura-cat">' . esc_html__( 'Category', 'eventzura' ) . '</label>';
				$html .= '<select id="eventzura-cat" name="ez_cat" data-eventzura-filter><option value="">' . esc_html__( 'All categories', 'eventzura' ) . '</option>';
				foreach ( $terms as $term ) {
					$html .= '<option value="' . esc_attr( $term->term_id ) . '"' . selected( $args['category'], $term->term_id, false ) . '>' . esc_html( $term->name ) . '</option>';
				}
				$html .= '</select> <button type="submit" class="eventzura__filter-go">' . esc_html__( 'Filter', 'eventzura' ) . '</button></form>';
			}
		}
		return $html . '</div>';
	}

	/**
	 * Month grid.
	 *
	 * @param array $args Options.
	 * @return string HTML.
	 */
	public static function month( array $args ) {
		global $wp_locale;
		$tz    = wp_timezone();
		$today = new DateTimeImmutable( 'now', $tz );
		$month = '' !== $args['month'] ? $args['month'] : $today->format( 'Y-m' );
		$first = new DateTimeImmutable( $month . '-01 00:00:00', $tz );
		$week  = (int) get_option( 'start_of_week', 1 );
		$lead  = ( (int) $first->format( 'w' ) - $week + 7 ) % 7;
		$start = $first->modify( '-' . $lead . ' days' );
		$cells = (int) ( ceil( ( $lead + (int) $first->format( 't' ) ) / 7 ) * 7 );
		$end   = $start->modify( '+' . ( $cells - 1 ) . ' days' )->setTime( 23, 59, 59 );

		$rows = Eventzura_Store::query(
			array(
				'from_local' => $start->format( 'Y-m-d H:i:s' ),
				'to_local'   => $end->format( 'Y-m-d H:i:s' ),
				'category'   => $args['category'],
				'limit'      => 600,
			)
		);
		Eventzura_Store::prime( wp_list_pluck( $rows, 'event_id' ) );

		// Put every event on each day it covers.
		$days = array();
		foreach ( $rows as $row ) {
			$day  = max( substr( $row->start_local, 0, 10 ), $start->format( 'Y-m-d' ) );
			$last = min( substr( $row->end_local, 0, 10 ), $end->format( 'Y-m-d' ) );
			$n    = 0;
			while ( $day <= $last && $n++ < 62 ) {
				$days[ $day ][] = $row;
				$day            = gmdate( 'Y-m-d', strtotime( $day . ' 12:00:00 UTC +1 day' ) );
			}
		}

		$title = wp_date( 'F Y', $first->getTimestamp(), $tz );
		$html  = '<div class="eventzura__nav">';
		$html .= '<a class="eventzura__nav-btn" href="' . esc_url( self::link( $args, array( 'month' => $first->modify( '-1 month' )->format( 'Y-m' ) ) ) ) . '" data-eventzura-nav rel="nofollow"><span aria-hidden="true">‹</span><span class="screen-reader-text">' . esc_html__( 'Previous month', 'eventzura' ) . '</span></a>';
		$html .= '<h2 class="eventzura__title">' . esc_html( $title ) . '</h2>';
		$html .= '<a class="eventzura__nav-btn" href="' . esc_url( self::link( $args, array( 'month' => $first->modify( '+1 month' )->format( 'Y-m' ) ) ) ) . '" data-eventzura-nav rel="nofollow"><span aria-hidden="true">›</span><span class="screen-reader-text">' . esc_html__( 'Next month', 'eventzura' ) . '</span></a>';
		if ( $month !== $today->format( 'Y-m' ) ) {
			$html .= '<a class="eventzura__today" href="' . esc_url( self::link( $args, array( 'month' => '' ) ) ) . '" data-eventzura-nav rel="nofollow">' . esc_html__( 'Today', 'eventzura' ) . '</a>';
		}
		$html .= '</div>';

		/* translators: %s: month and year. */
		$html .= '<table class="eventzura__grid"><caption class="screen-reader-text">' . esc_html( sprintf( __( 'Events in %s', 'eventzura' ), $title ) ) . '</caption><thead><tr>';
		for ( $i = 0; $i < 7; $i++ ) {
			$name  = $wp_locale->get_weekday( ( $week + $i ) % 7 );
			$html .= '<th scope="col"><abbr title="' . esc_attr( $name ) . '">' . esc_html( $wp_locale->get_weekday_abbrev( $name ) ) . '</abbr></th>';
		}
		$html .= '</tr></thead><tbody>';

		for ( $i = 0; $i < $cells; $i++ ) {
			$date = $start->modify( '+' . $i . ' days' );
			$key  = $date->format( 'Y-m-d' );
			if ( 0 === $i % 7 ) {
				$html .= '<tr>';
			}
			$classes = array( 'eventzura__day' );
			if ( $date->format( 'Y-m' ) !== $month ) {
				$classes[] = 'is-other';
			}
			if ( $key === $today->format( 'Y-m-d' ) ) {
				$classes[] = 'is-today';
			}
			if ( empty( $days[ $key ] ) ) {
				$classes[] = 'is-empty';
			}
			$html .= '<td class="' . esc_attr( implode( ' ', $classes ) ) . '">';
			$html .= '<span class="eventzura__num" aria-hidden="true">' . esc_html( $date->format( 'j' ) ) . '</span>';
			$html .= '<span class="eventzura__date">' . esc_html( wp_date( 'l, ' . get_option( 'date_format' ), $date->getTimestamp(), $tz ) ) . '</span>';
			if ( ! empty( $days[ $key ] ) ) {
				$html .= '<ul class="eventzura__events">';
				foreach ( $days[ $key ] as $row ) {
					$starts_today = substr( $row->start_local, 0, 10 ) === $key;
					$time         = ! (int) $row->all_day && $starts_today ? Eventzura_Event::format( $row->start_local, (string) get_option( 'time_format' ) ) : '';
					$html        .= '<li><a class="eventzura__event' . ( Eventzura_Event::is_past( $row ) ? ' is-past' : '' ) . '" href="' . esc_url( Eventzura_Event::url( (int) $row->event_id, $row ) ) . '">';
					$html        .= '' !== $time ? '<span class="eventzura__time">' . esc_html( $time ) . '</span> ' : '';
					$html        .= '<span class="eventzura__name">' . esc_html( get_the_title( (int) $row->event_id ) ) . '</span></a></li>';
				}
				$html .= '</ul>';
			}
			$html .= '</td>';
			if ( 6 === $i % 7 ) {
				$html .= '</tr>';
			}
		}
		$html .= '</tbody></table>';
		if ( ! $rows ) {
			$html .= '<p class="eventzura__none">' . esc_html__( 'No events this month.', 'eventzura' ) . '</p>';
		}
		return $html;
	}

	/**
	 * Upcoming events as a list.
	 *
	 * @param array $args Options.
	 * @return string HTML.
	 */
	public static function upcoming( array $args ) {
		$rows = Eventzura_Store::query(
			array(
				'after_utc' => gmdate( 'Y-m-d H:i:s' ),
				'category'  => $args['category'],
				'limit'     => $args['limit'] * $args['page'] + 1,
			)
		);
		$more = count( $rows ) > $args['limit'] * $args['page'];
		$rows = array_slice( $rows, 0, $args['limit'] * $args['page'] );
		if ( ! $rows ) {
			return '<p class="eventzura__none">' . esc_html__( 'No upcoming events.', 'eventzura' ) . '</p>';
		}
		Eventzura_Store::prime( wp_list_pluck( $rows, 'event_id' ) );

		$html  = '<ul class="eventzura__list">';
		$month = '';
		foreach ( $rows as $row ) {
			$current = substr( $row->start_local, 0, 7 );
			if ( $current !== $month ) {
				$month = $current;
				$html .= '<li class="eventzura__month"><h2>' . esc_html( Eventzura_Event::format( $row->start_local, 'F Y' ) ) . '</h2></li>';
			}
			$html .= self::list_item( $row );
		}
		$html .= '</ul>';
		if ( $more ) {
			$html .= '<p class="eventzura__more"><a class="eventzura__more-btn" href="' . esc_url( self::link( $args, array( 'page' => $args['page'] + 1 ) ) ) . '" data-eventzura-nav rel="nofollow">' . esc_html__( 'Show more events', 'eventzura' ) . '</a></p>';
		}
		return $html;
	}

	/**
	 * One event in a list.
	 *
	 * @param object $row Occurrence row.
	 * @return string HTML.
	 */
	public static function list_item( $row ) {
		$id    = (int) $row->event_id;
		$where = Eventzura_Event::is_locked( $id ) ? '' : Eventzura_Event::where( Eventzura_Event::data( $id ) );
		$html  = '<li class="eventzura__item">';
		$html .= '<div class="eventzura__badge" aria-hidden="true"><span class="eventzura__badge-month">' . esc_html( Eventzura_Event::format( $row->start_local, 'M' ) ) . '</span><span class="eventzura__badge-day">' . esc_html( Eventzura_Event::format( $row->start_local, 'j' ) ) . '</span></div>';
		$html .= '<div class="eventzura__item-body">';
		$html .= '<h3 class="eventzura__item-title"><a href="' . esc_url( Eventzura_Event::url( $id, $row ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></h3>';
		$html .= '<p class="eventzura__item-when">' . esc_html( Eventzura_Event::when( $row ) ) . '</p>';
		if ( '' !== $where ) {
			$html .= '<p class="eventzura__item-where">' . esc_html( $where ) . '</p>';
		}
		$html .= '</div></li>';
		return $html;
	}
}
