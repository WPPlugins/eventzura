<?php
/**
 * RSVP: the sign-up form on event pages, capacity, emails, cancelling and privacy tools.
 *
 * @package Eventzura
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * RSVP.
 */
class Eventzura_RSVP {

	const MAX_GUESTS = 10;

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'admin_post_nopriv_eventzura_rsvp', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_eventzura_rsvp', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_eventzura_cancel', array( __CLASS__, 'handle_cancel' ) );
		add_action( 'admin_post_eventzura_cancel', array( __CLASS__, 'handle_cancel' ) );
		add_action( 'template_redirect', array( __CLASS__, 'cancel_page' ), 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_text' ) );
	}

	/**
	 * A fresh form nonce for pages that were served from a page cache.
	 */
	public static function register_rest() {
		register_rest_route(
			'eventzura/v1',
			'/nonce',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => array(
					'event' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
				),
				'callback'            => function ( WP_REST_Request $request ) {
					$id       = (int) $request['event'];
					$response = rest_ensure_response(
						array(
							'nonce' => wp_create_nonce( 'eventzura_rsvp' ),
							'time'  => self::time_token( $id ),
						)
					);
					$response->header( 'Cache-Control', 'no-store, max-age=0' );
					return $response;
				},
			)
		);
	}

	/**
	 * A signed timestamp: forms sent within a few seconds of loading come from bots.
	 *
	 * @param int $id Event ID.
	 * @return string
	 */
	public static function time_token( $id ) {
		$time = time();
		return $time . '.' . wp_hash( 'eventzura|' . $id . '|' . $time );
	}

	/**
	 * Seconds since a time token was made, or -1 when it is not valid.
	 *
	 * @param string $token Token.
	 * @param int    $id    Event ID.
	 * @return int
	 */
	public static function token_age( $token, $id ) {
		$parts = explode( '.', (string) $token, 2 );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) || ! hash_equals( wp_hash( 'eventzura|' . $id . '|' . $parts[0] ), $parts[1] ) ) {
			return -1;
		}
		return time() - (int) $parts[0];
	}

	/**
	 * Free places for a date, or null when there is no limit.
	 *
	 * @param int    $id  Event ID.
	 * @param object $row Occurrence row.
	 * @return int|null
	 */
	public static function places_left( $id, $row ) {
		$capacity = (int) get_post_meta( $id, '_eventzura_capacity', true );
		if ( $capacity <= 0 ) {
			return null;
		}
		return max( 0, $capacity - Eventzura_Store::seats_taken( $id, $row->start_local ) );
	}

	/**
	 * Messages shown after the form was sent.
	 *
	 * @return array Code => array( type, text ).
	 */
	private static function messages() {
		return array(
			'ok'        => array( 'success', __( 'Thank you! You are registered. We sent you an email with the details.', 'eventzura' ) ),
			'cancelled' => array( 'success', __( 'Your registration was cancelled.', 'eventzura' ) ),
			'full'      => array( 'error', __( 'Sorry, there are not enough places left.', 'eventzura' ) ),
			'invalid'   => array( 'error', __( 'Please enter your name and a valid email address.', 'eventzura' ) ),
			'expired'   => array( 'error', __( 'The form expired. Please try again.', 'eventzura' ) ),
			'closed'    => array( 'error', __( 'Registration for this date is closed.', 'eventzura' ) ),
			'limit'     => array( 'error', __( 'Too many registrations from your connection. Please try again later.', 'eventzura' ) ),
		);
	}

	/**
	 * The RSVP form of an event date.
	 *
	 * @param int    $id  Event ID.
	 * @param object $row Occurrence row.
	 * @return string HTML, empty when RSVP is off.
	 */
	public static function form( $id, $row ) {
		if ( ! get_post_meta( $id, '_eventzura_rsvp', true ) || 'publish' !== get_post_status( $id ) || Eventzura_Event::is_locked( $id ) ) {
			return '';
		}
		$html = '<div class="eventzura-rsvp" id="eventzura-rsvp" style="--eventzura-accent:' . esc_attr( (string) Eventzura_Settings::get( 'accent' ) ) . '"><h2 class="eventzura-rsvp__title">' . esc_html__( 'Register for this event', 'eventzura' ) . '</h2>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects a fixed message to display.
		$code     = isset( $_GET['ez_rsvp'] ) ? sanitize_key( wp_unslash( $_GET['ez_rsvp'] ) ) : '';
		$messages = self::messages();
		if ( isset( $messages[ $code ] ) ) {
			$html .= '<p class="eventzura-rsvp__notice eventzura-rsvp__notice--' . esc_attr( $messages[ $code ][0] ) . '" role="' . ( 'error' === $messages[ $code ][0] ? 'alert' : 'status' ) . '">' . esc_html( $messages[ $code ][1] ) . '</p>';
			if ( 'ok' === $code ) {
				return $html . '</div>';
			}
		}

		if ( Eventzura_Event::is_past( $row ) ) {
			return $html . '<p class="eventzura-rsvp__closed">' . esc_html__( 'This date has passed. Registration is closed.', 'eventzura' ) . '</p></div>';
		}
		$left = self::places_left( $id, $row );
		if ( 0 === $left ) {
			return $html . '<p class="eventzura-rsvp__closed">' . esc_html__( 'This event is fully booked.', 'eventzura' ) . '</p></div>';
		}
		if ( null !== $left ) {
			/* translators: %d: number of free places. */
			$html .= '<p class="eventzura-rsvp__left">' . esc_html( sprintf( _n( '%d place left', '%d places left', $left, 'eventzura' ), $left ) ) . '</p>';
		}

		$max   = null === $left ? self::MAX_GUESTS : min( self::MAX_GUESTS, $left );
		$html .= '<form class="eventzura-rsvp__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-eventzura-rsvp="' . esc_attr( $id ) . '">';
		$html .= '<input type="hidden" name="action" value="eventzura_rsvp">';
		$html .= '<input type="hidden" name="ez_event" value="' . esc_attr( $id ) . '">';
		$html .= '<input type="hidden" name="ez_date" value="' . esc_attr( substr( $row->start_local, 0, 10 ) ) . '">';
		$html .= '<input type="hidden" name="ez_time" value="' . esc_attr( self::time_token( $id ) ) . '">';
		$html .= '<input type="hidden" name="ez_nonce" value="' . esc_attr( wp_create_nonce( 'eventzura_rsvp' ) ) . '">';
		$html .= '<p class="eventzura-rsvp__field"><label for="eventzura-name">' . esc_html__( 'Your name', 'eventzura' ) . '</label><input type="text" id="eventzura-name" name="ez_name" required maxlength="190" autocomplete="name"></p>';
		$html .= '<p class="eventzura-rsvp__field"><label for="eventzura-email">' . esc_html__( 'Email address', 'eventzura' ) . '</label><input type="email" id="eventzura-email" name="ez_email" required maxlength="190" autocomplete="email"></p>';
		$html .= '<p class="eventzura-rsvp__field"><label for="eventzura-guests">' . esc_html__( 'Number of people (including you)', 'eventzura' ) . '</label><select id="eventzura-guests" name="ez_guests">';
		for ( $i = 1; $i <= $max; $i++ ) {
			$html .= '<option value="' . esc_attr( $i ) . '">' . esc_html( number_format_i18n( $i ) ) . '</option>';
		}
		$html .= '</select></p>';
		// Hidden from people; bots fill it in.
		$html .= '<p class="eventzura-rsvp__hp" aria-hidden="true"><label for="eventzura-website">' . esc_html__( 'Leave this field empty', 'eventzura' ) . '</label><input type="text" id="eventzura-website" name="ez_website" tabindex="-1" autocomplete="off"></p>';
		$html .= '<p class="eventzura-rsvp__submit"><button type="submit" class="eventzura-btn eventzura-btn--primary">' . esc_html__( 'Register', 'eventzura' ) . '</button></p>';
		$html .= '</form></div>';
		return $html;
	}

	/**
	 * Sends the visitor back to the event page with a message.
	 *
	 * @param int    $id   Event ID.
	 * @param string $date Y-m-d of the date.
	 * @param string $code Message code.
	 */
	private static function back( $id, $date, $code ) {
		$url  = (string) get_permalink( $id );
		$args = array( 'ez_rsvp' => $code );
		if ( Eventzura_Recurrence::is_date( $date ) && get_post_meta( $id, '_eventzura_repeats', true ) ) {
			$args['ez_date'] = $date;
		}
		wp_safe_redirect( add_query_arg( $args, $url ? $url : home_url( '/' ) ) . '#eventzura-rsvp' );
		exit;
	}

	/**
	 * Handles a sent RSVP form.
	 */
	public static function handle() {
		// The nonce is checked before any other input is read.
		$nonce = isset( $_POST['ez_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ez_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'eventzura_rsvp' ) ) {
			wp_die(
				esc_html__( 'The form expired. Please go back, reload the page and try again.', 'eventzura' ),
				esc_html__( 'Register for this event', 'eventzura' ),
				array(
					'response'  => 403,
					'back_link' => true,
				)
			);
		}

		$id   = isset( $_POST['ez_event'] ) ? absint( $_POST['ez_event'] ) : 0;
		$date = isset( $_POST['ez_date'] ) ? sanitize_text_field( wp_unslash( $_POST['ez_date'] ) ) : '';
		if ( ! $id || Eventzura_Plugin::POST_TYPE !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) || ! get_post_meta( $id, '_eventzura_rsvp', true ) || Eventzura_Event::is_locked( $id ) ) {
			wp_die( esc_html__( 'This event does not take registrations.', 'eventzura' ), 404 );
		}

		// Bots: filled the hidden field, or sent the form within two seconds.
		$age = self::token_age( isset( $_POST['ez_time'] ) ? sanitize_text_field( wp_unslash( $_POST['ez_time'] ) ) : '', $id );
		if ( ! empty( $_POST['ez_website'] ) || ( $age >= 0 && $age < 2 ) ) {
			self::back( $id, $date, 'ok' );
		}
		if ( $age < 0 || $age > DAY_IN_SECONDS ) {
			self::back( $id, $date, 'expired' );
		}

		$result = self::register(
			$id,
			$date,
			array(
				'name'   => isset( $_POST['ez_name'] ) ? sanitize_text_field( wp_unslash( $_POST['ez_name'] ) ) : '',
				'email'  => isset( $_POST['ez_email'] ) ? sanitize_email( wp_unslash( $_POST['ez_email'] ) ) : '',
				'guests' => isset( $_POST['ez_guests'] ) ? absint( $_POST['ez_guests'] ) : 1,
			),
			true
		);
		self::back( $id, $date, $result );
	}

	/**
	 * Registers a person for an event date.
	 *
	 * @param int    $id         Event ID.
	 * @param string $date       Y-m-d of the date.
	 * @param array  $person     name, email, guests.
	 * @param bool   $rate_limit Whether to limit registrations per connection.
	 * @return string Message code: ok, full, invalid, closed or limit.
	 */
	public static function register( $id, $date, array $person, $rate_limit = false ) {
		$row = Eventzura_Recurrence::is_date( $date ) ? Eventzura_Event::occurrence( $id, $date ) : null;
		if ( ! $row || 0 !== strpos( $row->start_local, $date ) || Eventzura_Event::is_past( $row ) ) {
			return 'closed';
		}
		$name   = trim( (string) $person['name'] );
		$email  = strtolower( trim( (string) $person['email'] ) );
		$guests = max( 1, min( self::MAX_GUESTS, (int) $person['guests'] ) );
		if ( mb_strlen( $name ) < 2 || ! is_email( $email ) ) {
			return 'invalid';
		}

		if ( $rate_limit ) {
			$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
			$key   = 'eventzura_rl_' . substr( wp_hash( 'eventzura|' . $ip ), 0, 20 );
			$count = (int) get_transient( $key );
			if ( $count >= 10 ) {
				return 'limit';
			}
			set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		}

		$existing = Eventzura_Store::find_attendee( $id, $row->start_local, $email );
		if ( $existing ) {
			// Knowing an email address does not prove that you own the registration, so it is
			// never changed here. The owner gets their details and cancel link by email instead.
			// The visitor sees the usual message, so the form does not reveal who is registered.
			self::send_reminder( $id, $row, $existing );
			return 'ok';
		}

		$left = self::places_left( $id, $row );
		if ( null !== $left && $guests > $left ) {
			return 'full';
		}

		$token = md5( wp_generate_password( 32, true, true ) . microtime() );
		Eventzura_Store::add_attendee(
			array(
				'event_id'  => $id,
				'occ_start' => $row->start_local,
				'name'      => mb_substr( $name, 0, 190 ),
				'email'     => mb_substr( $email, 0, 190 ),
				'guests'    => $guests,
				'token'     => $token,
			)
		);
		self::send_emails( $id, $row, $name, $email, $guests, $token );
		return 'ok';
	}

	/**
	 * Address where a person can cancel.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	public static function cancel_url( $token ) {
		return add_query_arg( 'eventzura_cancel', $token, home_url( '/' ) );
	}

	/**
	 * Confirmation to the person and a note to the site owner.
	 *
	 * @param int    $id     Event ID.
	 * @param object $row    Occurrence row.
	 * @param string $name   Name.
	 * @param string $email  Email.
	 * @param int    $guests People.
	 * @param string $token  Cancel token.
	 */
	private static function send_emails( $id, $row, $name, $email, $guests, $token ) {
		$site  = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$title = wp_specialchars_decode( wp_strip_all_tags( get_the_title( $id ) ), ENT_QUOTES );
		$where = Eventzura_Event::where( Eventzura_Event::data( $id ) );
		$lines = array(
			/* translators: %s: person's name. */
			sprintf( __( 'Hello %s,', 'eventzura' ), $name ),
			'',
			/* translators: %s: event title. */
			sprintf( __( 'You are registered for: %s', 'eventzura' ), $title ),
			/* translators: %s: date and time. */
			sprintf( __( 'When: %s', 'eventzura' ), Eventzura_Event::when( $row ) ),
		);
		if ( '' !== $where ) {
			/* translators: %s: place. */
			$lines[] = sprintf( __( 'Where: %s', 'eventzura' ), $where );
		}
		/* translators: %d: number of people. */
		$lines[] = sprintf( __( 'People: %d', 'eventzura' ), $guests );
		$lines[] = '';
		/* translators: %s: URL. */
		$lines[] = sprintf( __( 'Event page: %s', 'eventzura' ), Eventzura_Event::url( $id, $row ) );
		/* translators: %s: URL. */
		$lines[] = sprintf( __( 'Cannot come? Cancel here: %s', 'eventzura' ), self::cancel_url( $token ) );
		$lines[] = '';
		$lines[] = $site;

		/* translators: 1: site name, 2: event title. */
		wp_mail( $email, sprintf( __( '[%1$s] You are registered: %2$s', 'eventzura' ), $site, $title ), implode( "\n", $lines ) );

		if ( Eventzura_Settings::get( 'notify_admin' ) ) {
			$admin = array(
				/* translators: %s: event title. */
				sprintf( __( 'New registration for: %s', 'eventzura' ), $title ),
				/* translators: %s: date and time. */
				sprintf( __( 'When: %s', 'eventzura' ), Eventzura_Event::when( $row ) ),
				/* translators: 1: name, 2: email. */
				sprintf( __( 'Who: %1$s (%2$s)', 'eventzura' ), $name, $email ),
				/* translators: %d: number of people. */
				sprintf( __( 'People: %d', 'eventzura' ), $guests ),
				'',
				/* translators: %s: URL. */
				sprintf( __( 'All registrations: %s', 'eventzura' ), admin_url( 'edit.php?post_type=' . Eventzura_Plugin::POST_TYPE . '&page=eventzura-attendees&event=' . (int) $id ) ),
			);
			/* translators: 1: site name, 2: event title. */
			wp_mail( Eventzura_Settings::notify_email(), sprintf( __( '[%1$s] New registration: %2$s', 'eventzura' ), $site, $title ), implode( "\n", $admin ) );
		}
	}

	/**
	 * Sends an existing registration's details and cancel link to its own email address.
	 * At most once every 15 minutes per registration, so the form cannot be used to flood an inbox.
	 *
	 * @param int    $id       Event ID.
	 * @param object $row      Occurrence row.
	 * @param object $attendee Registration.
	 */
	private static function send_reminder( $id, $row, $attendee ) {
		$key = 'eventzura_rem_' . (int) $attendee->id;
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, 15 * MINUTE_IN_SECONDS );

		$site  = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$title = wp_specialchars_decode( wp_strip_all_tags( get_the_title( $id ) ), ENT_QUOTES );
		$lines = array(
			/* translators: %s: person's name. */
			sprintf( __( 'Hello %s,', 'eventzura' ), $attendee->name ),
			'',
			/* translators: %s: event title. */
			sprintf( __( 'Someone tried to register this email address again for: %s', 'eventzura' ), $title ),
			__( 'You are already registered, and nothing was changed.', 'eventzura' ),
			'',
			/* translators: %s: date and time. */
			sprintf( __( 'When: %s', 'eventzura' ), Eventzura_Event::when( $row ) ),
			/* translators: %d: number of people. */
			sprintf( __( 'People: %d', 'eventzura' ), (int) $attendee->guests ),
			'',
			__( 'To change the number of people, cancel this registration and register again.', 'eventzura' ),
			/* translators: %s: URL. */
			sprintf( __( 'Cancel here: %s', 'eventzura' ), self::cancel_url( $attendee->token ) ),
			'',
			$site,
		);
		/* translators: 1: site name, 2: event title. */
		wp_mail( $attendee->email, sprintf( __( '[%1$s] Your registration: %2$s', 'eventzura' ), $site, $title ), implode( "\n", $lines ) );
	}

	/**
	 * Page with a "cancel my registration" button. A button, so email scanners that open links cancel nothing.
	 */
	public static function cancel_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shows a confirmation page; the change itself is a nonce-checked POST.
		if ( ! isset( $_GET['eventzura_cancel'] ) || ! is_scalar( $_GET['eventzura_cancel'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token    = sanitize_key( wp_unslash( (string) $_GET['eventzura_cancel'] ) );
		$attendee = Eventzura_Store::attendee_by_token( $token );
		nocache_headers();
		if ( ! $attendee || 'confirmed' !== $attendee->status ) {
			wp_die( esc_html__( 'This registration was not found or is already cancelled.', 'eventzura' ), esc_html__( 'Cancel registration', 'eventzura' ), array( 'response' => 404 ) );
		}
		$title = get_the_title( (int) $attendee->event_id );
		$html  = '<h1>' . esc_html__( 'Cancel registration', 'eventzura' ) . '</h1>';
		/* translators: 1: event title, 2: date. */
		$html .= '<p>' . esc_html( sprintf( __( 'Do you want to cancel your registration for "%1$s" on %2$s?', 'eventzura' ), $title, Eventzura_Event::format( $attendee->occ_start, (string) get_option( 'date_format' ) ) ) ) . '</p>';
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html .= '<input type="hidden" name="action" value="eventzura_cancel"><input type="hidden" name="ez_token" value="' . esc_attr( $token ) . '">';
		$html .= wp_nonce_field( 'eventzura_cancel_' . $token, 'ez_nonce', false, false );
		$html .= '<p><button type="submit" class="button button-large">' . esc_html__( 'Yes, cancel my registration', 'eventzura' ) . '</button></p></form>';
		wp_die( $html, esc_html__( 'Cancel registration', 'eventzura' ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts above.
	}

	/**
	 * Cancels a registration.
	 */
	public static function handle_cancel() {
		$token = isset( $_POST['ez_token'] ) ? sanitize_key( wp_unslash( $_POST['ez_token'] ) ) : '';
		check_admin_referer( 'eventzura_cancel_' . $token, 'ez_nonce' );
		$attendee = Eventzura_Store::attendee_by_token( $token );
		if ( ! $attendee || 'confirmed' !== $attendee->status ) {
			wp_die( esc_html__( 'This registration was not found or is already cancelled.', 'eventzura' ), 404 );
		}
		Eventzura_Store::update_attendee( (int) $attendee->id, array( 'status' => 'cancelled' ) );
		self::back( (int) $attendee->event_id, substr( $attendee->occ_start, 0, 10 ), 'cancelled' );
	}

	/**
	 * Adds RSVPs to the personal data export.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['eventzura'] = array(
			'exporter_friendly_name' => __( 'Event registrations', 'eventzura' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Adds RSVPs to the personal data eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['eventzura'] = array(
			'eraser_friendly_name' => __( 'Event registrations', 'eventzura' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Exports the registrations of one email address.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		$list  = Eventzura_Store::attendees_list(
			array(
				'email'    => strtolower( trim( (string) $email ) ),
				'per_page' => 100,
				'page'     => max( 1, (int) $page ),
			)
		);
		$items = array();
		foreach ( $list['items'] as $row ) {
			$items[] = array(
				'group_id'    => 'eventzura',
				'group_label' => __( 'Event registrations', 'eventzura' ),
				'item_id'     => 'eventzura-' . (int) $row->id,
				'data'        => array(
					array(
						'name'  => __( 'Event', 'eventzura' ),
						'value' => get_the_title( (int) $row->event_id ),
					),
					array(
						'name'  => __( 'Date', 'eventzura' ),
						'value' => $row->occ_start,
					),
					array(
						'name'  => __( 'Name', 'eventzura' ),
						'value' => $row->name,
					),
					array(
						'name'  => __( 'Email', 'eventzura' ),
						'value' => $row->email,
					),
					array(
						'name'  => __( 'People', 'eventzura' ),
						'value' => (int) $row->guests,
					),
					array(
						'name'  => __( 'Status', 'eventzura' ),
						'value' => $row->status,
					),
				),
			);
		}
		return array(
			'data' => $items,
			'done' => count( $list['items'] ) < 100,
		);
	}

	/**
	 * Erases the registrations of one email address.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function erase( $email ) {
		$list    = Eventzura_Store::attendees_list(
			array(
				'email'    => strtolower( trim( (string) $email ) ),
				'per_page' => 200,
			)
		);
		$removed = Eventzura_Store::delete_attendees( wp_list_pluck( $list['items'], 'id' ) );
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $list['items'] ) < 200,
		);
	}

	/**
	 * Suggested text for the site's privacy policy.
	 */
	public static function privacy_text() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				'Eventzura',
				wp_kses_post( '<p>' . __( 'When you register for an event, we store your name, your email address and the number of people you register, so that we can organise the event and send you a confirmation. This data is stored on this website only and is not shared with other services.', 'eventzura' ) . '</p>' )
			);
		}
	}
}
