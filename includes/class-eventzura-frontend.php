<?php
/**
 * What visitors see: the calendar shortcode and block, event pages, archives and structured data.
 *
 * @package Eventzura
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front end.
 */
class Eventzura_Frontend {

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue' ) );
		add_filter( 'the_content', array( __CLASS__, 'event_content' ) );
		add_filter( 'get_the_excerpt', array( __CLASS__, 'archive_excerpt' ), 10, 2 );
		add_action( 'wp_head', array( __CLASS__, 'schema' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'archive_query' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
	}

	/**
	 * Registers the shortcode and the block.
	 */
	public static function register() {
		add_shortcode( 'eventzura', array( __CLASS__, 'shortcode' ) );
		wp_register_script( 'eventzura-calendar-editor', EVENTZURA_URL . 'blocks/calendar/editor.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n', 'wp-data', 'wp-core-data' ), EVENTZURA_VERSION, true );
		wp_set_script_translations( 'eventzura-calendar-editor', 'eventzura' );
		register_block_type(
			EVENTZURA_DIR . 'blocks/calendar',
			array( 'render_callback' => array( __CLASS__, 'block' ) )
		);
	}

	/**
	 * Lets WordPress know the date parameter of event pages.
	 *
	 * @param array $vars Query variables.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = 'ez_date';
		return $vars;
	}

	/**
	 * Registers the style and script. They are only loaded where a calendar or event is shown.
	 */
	public static function register_assets() {
		wp_register_style( 'eventzura', EVENTZURA_URL . 'assets/css/eventzura.css', array(), EVENTZURA_VERSION );
		wp_register_script( 'eventzura', EVENTZURA_URL . 'assets/js/eventzura.js', array(), EVENTZURA_VERSION, array( 'strategy' => 'defer' ) );
		wp_localize_script(
			'eventzura',
			'eventzuraData',
			array(
				'view'  => esc_url_raw( rest_url( 'eventzura/v1/view' ) ),
				// Only visitors can get a page from a page cache, so only they need a fresh form token.
				'nonce' => is_user_logged_in() ? '' : esc_url_raw( rest_url( 'eventzura/v1/nonce' ) ),
				'error' => __( 'Could not load the calendar. Please try again.', 'eventzura' ),
			)
		);
	}

	/**
	 * Loads the assets on event pages.
	 */
	public static function maybe_enqueue() {
		if ( is_singular( Eventzura_Plugin::POST_TYPE ) || is_post_type_archive( Eventzura_Plugin::POST_TYPE ) || is_tax( Eventzura_Plugin::TAXONOMY ) ) {
			self::enqueue();
		}
	}

	/**
	 * Loads the assets.
	 */
	public static function enqueue() {
		if ( ! wp_style_is( 'eventzura', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'eventzura' );
		wp_enqueue_script( 'eventzura' );
	}

	/**
	 * Calendar state chosen by the visitor (month, view, category).
	 *
	 * @return array
	 */
	private static function request_state() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only navigation of a public calendar.
		$state = array();
		foreach ( array(
			'ez_view'  => 'view',
			'ez_month' => 'month',
			'ez_page'  => 'page',
			'ez_cat'   => 'category',
		) as $param => $key ) {
			if ( isset( $_GET[ $param ] ) && is_scalar( $_GET[ $param ] ) ) {
				$state[ $key ] = sanitize_text_field( wp_unslash( (string) $_GET[ $param ] ) );
			}
		}
		// phpcs:enable
		return $state;
	}

	/**
	 * [eventzura view="month" category="music" limit="10"]
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'view'     => '',
				'category' => '',
				'limit'    => 10,
				'switcher' => 'yes',
			),
			is_array( $atts ) ? $atts : array(),
			'eventzura'
		);
		return self::calendar( $atts );
	}

	/**
	 * Block output.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function block( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$html       = self::calendar(
			array(
				'view'     => isset( $attributes['view'] ) ? $attributes['view'] : '',
				'category' => isset( $attributes['category'] ) ? $attributes['category'] : '',
				'limit'    => isset( $attributes['limit'] ) ? $attributes['limit'] : 10,
				'switcher' => empty( $attributes['hideSwitcher'] ) ? 'yes' : 'no',
			)
		);
		return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	/**
	 * A calendar for a shortcode or block, in the state the visitor chose.
	 *
	 * @param array $atts view, category, limit, switcher.
	 * @return string
	 */
	public static function calendar( array $atts ) {
		self::enqueue();
		$fixed = '' !== (string) $atts['category'];
		$state = self::request_state();
		if ( $fixed ) {
			unset( $state['category'] );
		}
		if ( 'no' === $atts['switcher'] ) {
			unset( $state['view'] );
		}
		$args = Eventzura_Views::args(
			array_merge(
				$atts,
				$state,
				array( 'fixed' => $fixed )
			)
		);
		return Eventzura_Views::render( $args );
	}

	/**
	 * REST routes used when visitors move through the calendar without reloading the page.
	 */
	public static function register_rest() {
		register_rest_route(
			'eventzura/v1',
			'/view',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => array(
					'view'     => array( 'type' => 'string' ),
					'month'    => array( 'type' => 'string' ),
					'page'     => array( 'type' => 'integer' ),
					'category' => array( 'type' => 'integer' ),
					'fixed'    => array( 'type' => 'integer' ),
					'limit'    => array( 'type' => 'integer' ),
					'switcher' => array( 'type' => 'integer' ),
					'base'     => array( 'type' => 'string' ),
				),
				'callback'            => function ( WP_REST_Request $request ) {
					$args = Eventzura_Views::args(
						array(
							'view'     => (string) $request['view'],
							'month'    => (string) $request['month'],
							'page'     => (int) $request['page'],
							'category' => $request['category'] ? (string) (int) $request['category'] : '',
							'fixed'    => (int) $request['fixed'],
							'limit'    => $request['limit'] ? (int) $request['limit'] : 10,
							'switcher' => $request['switcher'] ? 'yes' : 'no',
							'base'     => (string) $request['base'],
						)
					);
					return rest_ensure_response( array( 'html' => Eventzura_Views::inner( $args ) ) );
				},
			)
		);
	}

	/**
	 * The date of the event page being viewed.
	 *
	 * @param int $id Event ID.
	 * @return object|null Occurrence row.
	 */
	public static function current_occurrence( $id ) {
		$date = get_query_var( 'ez_date' );
		return Eventzura_Event::occurrence( $id, is_string( $date ) ? $date : '' );
	}

	/**
	 * Adds the details card (and the RSVP form) to an event page.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function event_content( $content ) {
		if ( ! is_singular( Eventzura_Plugin::POST_TYPE ) || ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() ) {
			return $content;
		}
		$id = (int) get_the_ID();
		// Before the password is entered, $content is the password form and nothing else is shown.
		if ( Eventzura_Event::is_locked( $id ) ) {
			return $content;
		}
		$row = self::current_occurrence( $id );
		if ( ! $row ) {
			return $content;
		}
		return self::details( $id, $row ) . $content . Eventzura_RSVP::form( $id, $row ) . self::more_dates( $id, $row );
	}

	/**
	 * Details card of an event date.
	 *
	 * @param int    $id  Event ID.
	 * @param object $row Occurrence row.
	 * @return string HTML.
	 */
	public static function details( $id, $row ) {
		$data   = Eventzura_Event::data( $id );
		$repeat = Eventzura_Recurrence::describe( $data['rule'], Eventzura_Event::local( $data['start'] ) );
		$items  = array();

		$when = esc_html( Eventzura_Event::when( $row ) );
		if ( Eventzura_Event::is_past( $row ) ) {
			$when .= ' <span class="eventzura-details__past">' . esc_html__( 'This date has passed.', 'eventzura' ) . '</span>';
		}
		if ( '' !== $repeat ) {
			$when .= '<br><span class="eventzura-details__repeat">' . esc_html( $repeat ) . '</span>';
		}
		$items[] = array( __( 'When', 'eventzura' ), $when );

		$where = array();
		if ( '' !== $data['venue'] ) {
			$where[] = '<strong>' . esc_html( $data['venue'] ) . '</strong>';
		}
		if ( '' !== $data['address'] ) {
			$address = esc_html( $data['address'] );
			if ( Eventzura_Settings::get( 'map_link' ) ) {
				$address .= ' <a class="eventzura-details__map" href="' . esc_url( 'https://www.openstreetmap.org/search?query=' . rawurlencode( $data['address'] ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Show on map', 'eventzura' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'eventzura' ) . '</span></a>';
			}
			$where[] = $address;
		}
		if ( '' !== $data['online'] ) {
			$where[] = '<a href="' . esc_url( $data['online'] ) . '" rel="noopener noreferrer">' . esc_html__( 'Join online', 'eventzura' ) . '</a>';
		}
		if ( $where ) {
			$items[] = array( __( 'Where', 'eventzura' ), implode( '<br>', $where ) );
		}
		if ( '' !== $data['cost'] ) {
			$items[] = array( __( 'Cost', 'eventzura' ), esc_html( $data['cost'] ) );
		}
		if ( '' !== $data['organizer'] ) {
			$items[] = array( __( 'Organizer', 'eventzura' ), esc_html( $data['organizer'] ) );
		}

		$html = '<div class="eventzura-details" style="--eventzura-accent:' . esc_attr( (string) Eventzura_Settings::get( 'accent' ) ) . '"><dl class="eventzura-details__list">';
		foreach ( $items as $item ) {
			$html .= '<div class="eventzura-details__row"><dt>' . esc_html( $item[0] ) . '</dt><dd>' . $item[1] . '</dd></div>';
		}
		$html .= '</dl><p class="eventzura-details__actions">';
		if ( '' !== $data['link'] ) {
			$html .= '<a class="eventzura-btn eventzura-btn--primary" href="' . esc_url( $data['link'] ) . '" rel="noopener noreferrer">' . esc_html__( 'More information', 'eventzura' ) . '</a> ';
		}
		$html .= '<a class="eventzura-btn" href="' . esc_url( Eventzura_ICal::google_url( $id, $row ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Add to Google Calendar', 'eventzura' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'eventzura' ) . '</span></a> ';
		$html .= '<a class="eventzura-btn" href="' . esc_url( Eventzura_ICal::event_url( $id, $row ) ) . '">' . esc_html__( 'Download .ics', 'eventzura' ) . '</a>';
		$html .= '</p></div>';
		return $html;
	}

	/**
	 * The next dates of a recurring event.
	 *
	 * @param int    $id      Event ID.
	 * @param object $current The date being shown.
	 * @return string HTML.
	 */
	public static function more_dates( $id, $current ) {
		if ( ! get_post_meta( $id, '_eventzura_repeats', true ) ) {
			return '';
		}
		$rows = Eventzura_Event::upcoming( $id, 6 );
		if ( count( $rows ) < 2 ) {
			return '';
		}
		$html = '<div class="eventzura-dates"><h2 class="eventzura-dates__title">' . esc_html__( 'Upcoming dates', 'eventzura' ) . '</h2><ul>';
		foreach ( $rows as $row ) {
			$label = esc_html( Eventzura_Event::when( $row ) );
			$html .= $row->start_local === $current->start_local
				? '<li><strong aria-current="true">' . $label . '</strong></li>'
				: '<li><a href="' . esc_url( Eventzura_Event::url( $id, $row ) ) . '">' . $label . '</a></li>';
		}
		return $html . '</ul></div>';
	}

	/**
	 * Shows the date in front of the excerpt on event archives and in search results.
	 *
	 * @param string       $excerpt Excerpt.
	 * @param WP_Post|null $post    Post.
	 * @return string
	 */
	public static function archive_excerpt( $excerpt, $post = null ) {
		if ( is_admin() || ! $post instanceof WP_Post || Eventzura_Plugin::POST_TYPE !== $post->post_type || is_singular( Eventzura_Plugin::POST_TYPE ) ) {
			return $excerpt;
		}
		$row = Eventzura_Event::occurrence( $post->ID );
		if ( ! $row || Eventzura_Event::is_locked( $post->ID ) ) {
			return $excerpt;
		}
		$where = Eventzura_Event::where( Eventzura_Event::data( $post->ID ) );
		$line  = Eventzura_Event::when( $row ) . ( '' !== $where ? ' · ' . $where : '' );
		return $line . ( '' !== trim( (string) $excerpt ) ? ' — ' . $excerpt : '' );
	}

	/**
	 * Event archives list upcoming events, soonest first.
	 *
	 * @param WP_Query $query Query.
	 */
	public static function archive_query( $query ) {
		if ( is_admin() || ! $query->is_main_query() || ! ( $query->is_post_type_archive( Eventzura_Plugin::POST_TYPE ) || $query->is_tax( Eventzura_Plugin::TAXONOMY ) ) ) {
			return;
		}
		$query->set( 'eventzura_upcoming', 1 );
		add_filter( 'posts_clauses', array( __CLASS__, 'archive_clauses' ), 10, 2 );
	}

	/**
	 * Joins the next date of each event into the archive query.
	 *
	 * @param array    $clauses Query clauses.
	 * @param WP_Query $query   Query.
	 * @return array
	 */
	public static function archive_clauses( $clauses, $query ) {
		global $wpdb;
		if ( ! $query->get( 'eventzura_upcoming' ) ) {
			return $clauses;
		}
		$clauses['join']   .= $wpdb->prepare( " INNER JOIN ( SELECT event_id, MIN(start_local) AS eventzura_next FROM %i WHERE end_utc >= %s GROUP BY event_id ) eventzura_o ON eventzura_o.event_id = {$wpdb->posts}.ID", Eventzura_Store::occurrences(), gmdate( 'Y-m-d H:i:s' ) );
		$clauses['orderby'] = "eventzura_o.eventzura_next ASC, {$wpdb->posts}.ID ASC";
		return $clauses;
	}

	/**
	 * Event structured data for search engines.
	 */
	public static function schema() {
		if ( ! is_singular( Eventzura_Plugin::POST_TYPE ) ) {
			return;
		}
		$id  = (int) get_queried_object_id();
		$row = self::current_occurrence( $id );
		if ( ! $row || 'publish' !== get_post_status( $id ) || Eventzura_Event::is_locked( $id ) ) {
			return;
		}
		$json = wp_json_encode( self::schema_data( $id, $row ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG );
		if ( $json ) {
			// The JSON is encoded with JSON_HEX_TAG, so it cannot close the script element.
			echo '<script type="application/ld+json">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Event data in schema.org form.
	 *
	 * @param int    $id  Event ID.
	 * @param object $row Occurrence row.
	 * @return array
	 */
	public static function schema_data( $id, $row ) {
		$data  = Eventzura_Event::data( $id );
		$start = Eventzura_Event::local( $row->start_local );
		$end   = Eventzura_Event::local( $row->end_local );
		$out   = array(
			'@context'    => 'https://schema.org',
			'@type'       => 'Event',
			'name'        => wp_strip_all_tags( get_the_title( $id ) ),
			'url'         => Eventzura_Event::url( $id, $row ),
			'startDate'   => (int) $row->all_day ? $start->format( 'Y-m-d' ) : $start->format( 'c' ),
			'endDate'     => (int) $row->all_day ? $end->format( 'Y-m-d' ) : $end->format( 'c' ),
			'eventStatus' => 'https://schema.org/EventScheduled',
		);

		$description = wp_strip_all_tags( (string) get_post_field( 'post_excerpt', $id ) );
		if ( '' === $description ) {
			$description = wp_trim_words( wp_strip_all_tags( strip_shortcodes( (string) get_post_field( 'post_content', $id ) ) ), 40, '…' );
		}
		if ( '' !== $description ) {
			$out['description'] = $description;
		}
		$image = get_the_post_thumbnail_url( $id, 'large' );
		if ( $image ) {
			$out['image'] = $image;
		}

		$place = array();
		if ( '' !== $data['venue'] || '' !== $data['address'] ) {
			$place = array(
				'@type' => 'Place',
				'name'  => '' !== $data['venue'] ? $data['venue'] : $data['address'],
			);
			if ( '' !== $data['address'] ) {
				$place['address'] = $data['address'];
			}
		}
		$virtual = '' !== $data['online'] ? array(
			'@type' => 'VirtualLocation',
			'url'   => $data['online'],
		) : array();

		if ( $place && $virtual ) {
			$out['eventAttendanceMode'] = 'https://schema.org/MixedEventAttendanceMode';
			$out['location']            = array( $place, $virtual );
		} elseif ( $virtual ) {
			$out['eventAttendanceMode'] = 'https://schema.org/OnlineEventAttendanceMode';
			$out['location']            = $virtual;
		} elseif ( $place ) {
			$out['eventAttendanceMode'] = 'https://schema.org/OfflineEventAttendanceMode';
			$out['location']            = $place;
		}
		if ( '' !== $data['organizer'] ) {
			$out['organizer'] = array(
				'@type' => 'Organization',
				'name'  => $data['organizer'],
			);
		}
		return $out;
	}
}
