<?php
/**
 * Admin: the event details box, list columns, registrations and settings.
 *
 * @package Eventzura
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens.
 */
class Eventzura_Admin {

	const ATTENDEES_CAP = 'edit_others_posts';

	/**
	 * Registers hooks.
	 */
	public static function init() {
		$type = Eventzura_Plugin::POST_TYPE;
		add_action( 'add_meta_boxes_' . $type, array( __CLASS__, 'add_box' ) );
		add_action( 'save_post_' . $type, array( __CLASS__, 'save' ) );
		add_filter( 'manage_' . $type . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . $type . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'manage_edit-' . $type . '_sortable_columns', array( __CLASS__, 'sortable' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'sort_query' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'update_option_' . Eventzura_Settings::OPTION, array( __CLASS__, 'settings_changed' ), 10, 2 );
		add_action( 'add_option_' . Eventzura_Settings::OPTION, array( __CLASS__, 'settings_added' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_eventzura_export_attendees', array( __CLASS__, 'export_attendees' ) );
		add_action( 'admin_post_eventzura_delete_attendee', array( __CLASS__, 'delete_attendee' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( EVENTZURA_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Address of an Eventzura admin page.
	 *
	 * @param string $page Page slug.
	 * @param array  $args Extra query arguments.
	 * @return string
	 */
	public static function url( $page, array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'post_type' => Eventzura_Plugin::POST_TYPE,
					'page'      => $page,
				),
				$args
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url( 'eventzura-settings' ) ) . '">' . esc_html__( 'Settings', 'eventzura' ) . '</a>' );
		return $links;
	}

	/**
	 * Loads the admin style and script on Eventzura screens only.
	 */
	public static function assets() {
		$screen = get_current_screen();
		if ( ! $screen || Eventzura_Plugin::POST_TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style( 'eventzura-admin', EVENTZURA_URL . 'assets/css/admin.css', array(), EVENTZURA_VERSION );
		if ( 'post' === $screen->base ) {
			wp_enqueue_script( 'eventzura-admin', EVENTZURA_URL . 'assets/js/admin.js', array(), EVENTZURA_VERSION, true );
		}
	}

	/**
	 * Adds the "Event details" box.
	 */
	public static function add_box() {
		add_meta_box( 'eventzura-details', __( 'Event details', 'eventzura' ), array( __CLASS__, 'box' ), Eventzura_Plugin::POST_TYPE, 'normal', 'high' );
	}

	/**
	 * The "Event details" box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function box( $post ) {
		global $wp_locale;
		$data  = Eventzura_Event::data( $post->ID );
		$rule  = $data['rule'];
		$start = '' !== $data['start'] ? $data['start'] : '';
		$end   = '' !== $data['end'] ? $data['end'] : '';
		$week  = (int) get_option( 'start_of_week', 1 );
		wp_nonce_field( 'eventzura_save_' . $post->ID, 'eventzura_nonce' );
		?>
		<div class="eventzura-box">
			<fieldset class="eventzura-box__group">
				<legend><?php esc_html_e( 'Date and time', 'eventzura' ); ?></legend>
				<p class="eventzura-box__row">
					<label for="eventzura-start-date"><?php esc_html_e( 'Starts', 'eventzura' ); ?></label>
					<input type="date" id="eventzura-start-date" name="eventzura[start_date]" value="<?php echo esc_attr( substr( $start, 0, 10 ) ); ?>" required>
					<label class="screen-reader-text" for="eventzura-start-time"><?php esc_html_e( 'Start time', 'eventzura' ); ?></label>
					<input type="time" id="eventzura-start-time" class="eventzura-time" name="eventzura[start_time]" value="<?php echo esc_attr( '' !== $start ? substr( $start, 11, 5 ) : '09:00' ); ?>">
				</p>
				<p class="eventzura-box__row">
					<label for="eventzura-end-date"><?php esc_html_e( 'Ends', 'eventzura' ); ?></label>
					<input type="date" id="eventzura-end-date" name="eventzura[end_date]" value="<?php echo esc_attr( substr( $end, 0, 10 ) ); ?>">
					<label class="screen-reader-text" for="eventzura-end-time"><?php esc_html_e( 'End time', 'eventzura' ); ?></label>
					<input type="time" id="eventzura-end-time" class="eventzura-time" name="eventzura[end_time]" value="<?php echo esc_attr( '' !== $end ? substr( $end, 11, 5 ) : '10:00' ); ?>">
				</p>
				<p class="eventzura-box__row">
					<label><input type="checkbox" id="eventzura-all-day" name="eventzura[all_day]" value="1" <?php checked( $data['all_day'] ); ?>> <?php esc_html_e( 'All day', 'eventzura' ); ?></label>
				</p>
				<p class="description">
					<?php
					/* translators: %s: time zone name. */
					echo esc_html( sprintf( __( 'Times are in the time zone of this site: %s.', 'eventzura' ), wp_timezone_string() ) );
					?>
				</p>
			</fieldset>

			<fieldset class="eventzura-box__group">
				<legend><?php esc_html_e( 'Repeat', 'eventzura' ); ?></legend>
				<p class="eventzura-box__row">
					<label for="eventzura-freq"><?php esc_html_e( 'This event', 'eventzura' ); ?></label>
					<select id="eventzura-freq" name="eventzura[rule][freq]">
						<option value="none" <?php selected( $rule['freq'], 'none' ); ?>><?php esc_html_e( 'does not repeat', 'eventzura' ); ?></option>
						<option value="daily" <?php selected( $rule['freq'], 'daily' ); ?>><?php esc_html_e( 'repeats daily', 'eventzura' ); ?></option>
						<option value="weekly" <?php selected( $rule['freq'], 'weekly' ); ?>><?php esc_html_e( 'repeats weekly', 'eventzura' ); ?></option>
						<option value="monthly" <?php selected( $rule['freq'], 'monthly' ); ?>><?php esc_html_e( 'repeats monthly', 'eventzura' ); ?></option>
						<option value="yearly" <?php selected( $rule['freq'], 'yearly' ); ?>><?php esc_html_e( 'repeats yearly', 'eventzura' ); ?></option>
					</select>
				</p>
				<div class="eventzura-repeat" data-eventzura-repeat>
					<p class="eventzura-box__row">
						<label for="eventzura-interval"><?php esc_html_e( 'Every', 'eventzura' ); ?></label>
						<input type="number" id="eventzura-interval" class="small-text" min="1" max="99" name="eventzura[rule][interval]" value="<?php echo esc_attr( $rule['interval'] ); ?>">
						<span class="eventzura-unit" data-unit="daily"><?php esc_html_e( 'day(s)', 'eventzura' ); ?></span>
						<span class="eventzura-unit" data-unit="weekly"><?php esc_html_e( 'week(s)', 'eventzura' ); ?></span>
						<span class="eventzura-unit" data-unit="monthly"><?php esc_html_e( 'month(s)', 'eventzura' ); ?></span>
						<span class="eventzura-unit" data-unit="yearly"><?php esc_html_e( 'year(s)', 'eventzura' ); ?></span>
					</p>
					<fieldset class="eventzura-box__row" data-eventzura-for="weekly">
						<legend><?php esc_html_e( 'On these days', 'eventzura' ); ?></legend>
						<?php for ( $i = 0; $i < 7; $i++ ) : ?>
							<?php $day = ( $week + $i ) % 7; ?>
							<label class="eventzura-weekday"><input type="checkbox" name="eventzura[rule][weekdays][]" value="<?php echo esc_attr( $day ); ?>" <?php checked( in_array( $day, $rule['weekdays'], true ) ); ?>> <?php echo esc_html( $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $day ) ) ); ?></label>
						<?php endfor; ?>
						<span class="description"><?php esc_html_e( 'None selected: the weekday of the start date.', 'eventzura' ); ?></span>
					</fieldset>
					<fieldset class="eventzura-box__row" data-eventzura-for="monthly">
						<legend><?php esc_html_e( 'Each month', 'eventzura' ); ?></legend>
						<label><input type="radio" name="eventzura[rule][monthly]" value="date" <?php checked( $rule['monthly'], 'date' ); ?>> <?php esc_html_e( 'on the same day of the month (for example the 15th)', 'eventzura' ); ?></label><br>
						<label><input type="radio" name="eventzura[rule][monthly]" value="weekday" <?php checked( $rule['monthly'], 'weekday' ); ?>> <?php esc_html_e( 'on the same weekday (for example the second Tuesday)', 'eventzura' ); ?></label>
					</fieldset>
					<fieldset class="eventzura-box__row">
						<legend><?php esc_html_e( 'Ends', 'eventzura' ); ?></legend>
						<label><input type="radio" name="eventzura[rule][ends]" value="never" <?php checked( $rule['ends'], 'never' ); ?>> <?php esc_html_e( 'Never', 'eventzura' ); ?></label><br>
						<label><input type="radio" name="eventzura[rule][ends]" value="until" <?php checked( $rule['ends'], 'until' ); ?>> <?php esc_html_e( 'On', 'eventzura' ); ?></label>
						<label class="screen-reader-text" for="eventzura-until"><?php esc_html_e( 'Last date', 'eventzura' ); ?></label>
						<input type="date" id="eventzura-until" name="eventzura[rule][until]" value="<?php echo esc_attr( $rule['until'] ); ?>"><br>
						<label><input type="radio" name="eventzura[rule][ends]" value="count" <?php checked( $rule['ends'], 'count' ); ?>> <?php esc_html_e( 'After', 'eventzura' ); ?></label>
						<label class="screen-reader-text" for="eventzura-count"><?php esc_html_e( 'Number of times', 'eventzura' ); ?></label>
						<input type="number" id="eventzura-count" class="small-text" min="1" max="<?php echo esc_attr( Eventzura_Recurrence::MAX ); ?>" name="eventzura[rule][count]" value="<?php echo esc_attr( $rule['count'] ); ?>"> <?php esc_html_e( 'times', 'eventzura' ); ?>
					</fieldset>
					<p class="eventzura-box__row">
						<label for="eventzura-exdates"><?php esc_html_e( 'Skip these dates', 'eventzura' ); ?></label>
						<input type="text" id="eventzura-exdates" class="regular-text" name="eventzura[exdates]" value="<?php echo esc_attr( implode( ', ', $data['exdates'] ) ); ?>" placeholder="2026-12-25, 2027-01-01">
						<span class="description"><?php esc_html_e( 'Dates as YYYY-MM-DD, separated by commas.', 'eventzura' ); ?></span>
					</p>
				</div>
			</fieldset>

			<fieldset class="eventzura-box__group">
				<legend><?php esc_html_e( 'Place', 'eventzura' ); ?></legend>
				<p class="eventzura-box__row">
					<label for="eventzura-venue"><?php esc_html_e( 'Venue', 'eventzura' ); ?></label>
					<input type="text" id="eventzura-venue" class="regular-text" name="eventzura[venue]" value="<?php echo esc_attr( $data['venue'] ); ?>" maxlength="190">
				</p>
				<p class="eventzura-box__row">
					<label for="eventzura-address"><?php esc_html_e( 'Address', 'eventzura' ); ?></label>
					<input type="text" id="eventzura-address" class="large-text" name="eventzura[address]" value="<?php echo esc_attr( $data['address'] ); ?>" maxlength="300">
				</p>
				<p class="eventzura-box__row">
					<label for="eventzura-online"><?php esc_html_e( 'Online event link', 'eventzura' ); ?></label>
					<input type="url" id="eventzura-online" class="large-text" name="eventzura[online]" value="<?php echo esc_attr( $data['online'] ); ?>" placeholder="https://">
				</p>
			</fieldset>

			<fieldset class="eventzura-box__group">
				<legend><?php esc_html_e( 'More', 'eventzura' ); ?></legend>
				<p class="eventzura-box__row">
					<label for="eventzura-cost"><?php esc_html_e( 'Cost', 'eventzura' ); ?></label>
					<input type="text" id="eventzura-cost" class="regular-text" name="eventzura[cost]" value="<?php echo esc_attr( $data['cost'] ); ?>" maxlength="100" placeholder="<?php esc_attr_e( 'Free', 'eventzura' ); ?>">
				</p>
				<p class="eventzura-box__row">
					<label for="eventzura-organizer"><?php esc_html_e( 'Organizer', 'eventzura' ); ?></label>
					<input type="text" id="eventzura-organizer" class="regular-text" name="eventzura[organizer]" value="<?php echo esc_attr( $data['organizer'] ); ?>" maxlength="190">
				</p>
				<p class="eventzura-box__row">
					<label for="eventzura-link"><?php esc_html_e( 'More information link', 'eventzura' ); ?></label>
					<input type="url" id="eventzura-link" class="large-text" name="eventzura[link]" value="<?php echo esc_attr( $data['link'] ); ?>" placeholder="https://">
				</p>
			</fieldset>

			<fieldset class="eventzura-box__group">
				<legend><?php esc_html_e( 'Registration (RSVP)', 'eventzura' ); ?></legend>
				<p class="eventzura-box__row">
					<label><input type="checkbox" name="eventzura[rsvp]" value="1" <?php checked( $data['rsvp'] ); ?>> <?php esc_html_e( 'Let visitors register for this event', 'eventzura' ); ?></label>
				</p>
				<p class="eventzura-box__row">
					<label for="eventzura-capacity"><?php esc_html_e( 'Places per date', 'eventzura' ); ?></label>
					<input type="number" id="eventzura-capacity" class="small-text" min="0" max="100000" name="eventzura[capacity]" value="<?php echo esc_attr( $data['capacity'] ); ?>">
					<span class="description"><?php esc_html_e( '0 = no limit.', 'eventzura' ); ?></span>
				</p>
			</fieldset>
		</div>
		<?php
	}

	/**
	 * Saves the event details.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function save( $post_id ) {
		if ( ! isset( $_POST['eventzura_nonce'], $_POST['eventzura'] ) || ! is_array( $_POST['eventzura'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['eventzura_nonce'] ) ), 'eventzura_save_' . $post_id ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every field is sanitized in Eventzura_Event::sanitize().
		$clean = Eventzura_Event::sanitize( wp_unslash( $_POST['eventzura'] ) );
		if ( ! is_wp_error( $clean ) ) {
			Eventzura_Event::save( $post_id, $clean );
		}
	}

	/**
	 * Columns of the events list.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			if ( 'date' === $key ) {
				$out['eventzura_when'] = __( 'When', 'eventzura' );
				$out['eventzura_rsvp'] = __( 'Registered', 'eventzura' );
			}
			$out[ $key ] = $label;
		}
		return $out;
	}

	/**
	 * Column content.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post ID.
	 */
	public static function column( $column, $post_id ) {
		static $seats = null;
		if ( 'eventzura_when' === $column ) {
			$row = Eventzura_Event::occurrence( $post_id );
			if ( ! $row ) {
				echo '<span class="eventzura-missing">' . esc_html__( 'No date yet', 'eventzura' ) . '</span>';
				return;
			}
			echo esc_html( Eventzura_Event::when( $row ) );
			$data   = Eventzura_Event::data( $post_id );
			$repeat = Eventzura_Recurrence::describe( $data['rule'], Eventzura_Event::local( $data['start'] ) );
			if ( '' !== $repeat ) {
				echo '<br><span class="description">' . esc_html( $repeat ) . '</span>';
			}
		} elseif ( 'eventzura_rsvp' === $column ) {
			if ( ! get_post_meta( $post_id, '_eventzura_rsvp', true ) ) {
				echo '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'Registration is off', 'eventzura' ) . '</span>';
				return;
			}
			if ( null === $seats ) {
				global $wp_query;
				$seats = Eventzura_Store::seats_per_event( isset( $wp_query->posts ) ? wp_list_pluck( (array) $wp_query->posts, 'ID' ) : array( $post_id ) );
			}
			$n = isset( $seats[ $post_id ] ) ? $seats[ $post_id ] : 0;
			if ( current_user_can( self::ATTENDEES_CAP ) ) {
				echo '<a href="' . esc_url( self::url( 'eventzura-attendees', array( 'event' => (int) $post_id ) ) ) . '">' . esc_html( number_format_i18n( $n ) ) . '</a>';
			} else {
				echo esc_html( number_format_i18n( $n ) );
			}
		}
	}

	/**
	 * Makes the "When" column sortable.
	 *
	 * @param array $columns Sortable columns.
	 * @return array
	 */
	public static function sortable( $columns ) {
		$columns['eventzura_when'] = 'eventzura_when';
		return $columns;
	}

	/**
	 * Sorts the events list by start date.
	 *
	 * @param WP_Query $query Query.
	 */
	public static function sort_query( $query ) {
		if ( is_admin() && $query->is_main_query() && Eventzura_Plugin::POST_TYPE === $query->get( 'post_type' ) && 'eventzura_when' === $query->get( 'orderby' ) ) {
			$query->set( 'meta_key', '_eventzura_start' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Sorting the admin list by event date.
			$query->set( 'orderby', 'meta_value' );
		}
	}

	/**
	 * Adds the Registrations and Settings pages.
	 */
	public static function menu() {
		$parent = 'edit.php?post_type=' . Eventzura_Plugin::POST_TYPE;
		add_submenu_page( $parent, __( 'Registrations', 'eventzura' ), __( 'Registrations', 'eventzura' ), self::ATTENDEES_CAP, 'eventzura-attendees', array( __CLASS__, 'attendees_page' ) );
		add_submenu_page( $parent, __( 'Eventzura Settings', 'eventzura' ), __( 'Settings', 'eventzura' ), 'manage_options', 'eventzura-settings', array( __CLASS__, 'settings_page' ) );
	}

	/**
	 * Filters of the registrations page.
	 *
	 * @return array event (ID), search, paged.
	 */
	private static function attendee_filters() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
		$filters = array(
			'event'  => isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0,
			'search' => isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '',
			'paged'  => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
		);
		// phpcs:enable
		return $filters;
	}

	/**
	 * Registrations page.
	 */
	public static function attendees_page() {
		if ( ! current_user_can( self::ATTENDEES_CAP ) ) {
			return;
		}
		$filters = self::attendee_filters();
		$list    = Eventzura_Store::attendees_list(
			array(
				'event_id' => $filters['event'],
				'search'   => $filters['search'],
				'per_page' => 30,
				'page'     => $filters['paged'],
			)
		);
		$events  = get_posts(
			array(
				'post_type'      => Eventzura_Plugin::POST_TYPE,
				'post_status'    => array( 'publish', 'future', 'draft', 'private' ),
				'posts_per_page' => 100,
				'meta_key'       => '_eventzura_rsvp', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Small admin dropdown.
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects a fixed message to display.
		$deleted = isset( $_GET['eventzura_deleted'] ) ? absint( $_GET['eventzura_deleted'] ) : 0;
		?>
		<div class="wrap eventzura-admin">
			<h1><?php esc_html_e( 'Registrations', 'eventzura' ); ?></h1>
			<?php if ( $deleted ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Registration deleted.', 'eventzura' ); ?></p></div>
			<?php endif; ?>

			<form method="get" class="eventzura-admin__filters">
				<input type="hidden" name="post_type" value="<?php echo esc_attr( Eventzura_Plugin::POST_TYPE ); ?>">
				<input type="hidden" name="page" value="eventzura-attendees">
				<label class="screen-reader-text" for="eventzura-filter-event"><?php esc_html_e( 'Event', 'eventzura' ); ?></label>
				<select id="eventzura-filter-event" name="event">
					<option value="0"><?php esc_html_e( 'All events', 'eventzura' ); ?></option>
					<?php foreach ( $events as $event ) : ?>
						<option value="<?php echo esc_attr( $event->ID ); ?>" <?php selected( $filters['event'], $event->ID ); ?>><?php echo esc_html( get_the_title( $event ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<label class="screen-reader-text" for="eventzura-filter-search"><?php esc_html_e( 'Search by name or email', 'eventzura' ); ?></label>
				<input type="search" id="eventzura-filter-search" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="<?php esc_attr_e( 'Name or email', 'eventzura' ); ?>">
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'eventzura' ); ?></button>
			</form>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Name', 'eventzura' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Email', 'eventzura' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Event', 'eventzura' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Date', 'eventzura' ); ?></th>
						<th scope="col" class="eventzura-col-small"><?php esc_html_e( 'People', 'eventzura' ); ?></th>
						<th scope="col" class="eventzura-col-small"><?php esc_html_e( 'Status', 'eventzura' ); ?></th>
						<th scope="col" class="eventzura-col-small"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'eventzura' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $list['items'] ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'No registrations yet. Turn on "Let visitors register" in an event to collect them.', 'eventzura' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $list['items'] as $row ) : ?>
						<tr>
							<td><strong><?php echo esc_html( $row->name ); ?></strong></td>
							<td><a href="<?php echo esc_url( 'mailto:' . $row->email ); ?>"><?php echo esc_html( $row->email ); ?></a></td>
							<td><?php echo esc_html( get_the_title( (int) $row->event_id ) ); ?></td>
							<td><?php echo esc_html( Eventzura_Event::format( $row->occ_start, get_option( 'date_format' ) . ', ' . get_option( 'time_format' ) ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $row->guests ) ); ?></td>
							<td><?php echo 'confirmed' === $row->status ? esc_html__( 'Coming', 'eventzura' ) : esc_html__( 'Cancelled', 'eventzura' ); ?></td>
							<td>
								<a class="eventzura-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=eventzura_delete_attendee&id=' . (int) $row->id . '&event=' . (int) $filters['event'] ), 'eventzura_delete_attendee_' . (int) $row->id ) ); ?>">
									<?php esc_html_e( 'Delete', 'eventzura' ); ?><span class="screen-reader-text"> <?php echo esc_html( $row->name ); ?></span>
								</a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<div class="tablenav bottom">
				<div class="alignleft actions">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="eventzura_export_attendees">
						<input type="hidden" name="event" value="<?php echo esc_attr( $filters['event'] ); ?>">
						<input type="hidden" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>">
						<?php wp_nonce_field( 'eventzura_export_attendees', 'eventzura_nonce' ); ?>
						<button type="submit" class="button" <?php disabled( 0, $list['total'] ); ?>><?php esc_html_e( 'Download this list (CSV)', 'eventzura' ); ?></button>
					</form>
				</div>
				<div class="tablenav-pages">
					<span class="displaying-num">
						<?php
						/* translators: %s: number of registrations. */
						echo esc_html( sprintf( _n( '%s registration', '%s registrations', $list['total'], 'eventzura' ), number_format_i18n( $list['total'] ) ) );
						?>
					</span>
					<?php
					echo wp_kses_post(
						(string) paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'format'  => '',
								'current' => $filters['paged'],
								'total'   => max( 1, (int) ceil( $list['total'] / 30 ) ),
							)
						)
					);
					?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Deletes one registration.
	 */
	public static function delete_attendee() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'eventzura_delete_attendee_' . $id );
		if ( ! current_user_can( self::ATTENDEES_CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage registrations.', 'eventzura' ), 403 );
		}
		$done = Eventzura_Store::delete_attendees( array( $id ) );
		wp_safe_redirect(
			self::url(
				'eventzura-attendees',
				array_filter(
					array(
						'event'             => isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0,
						'eventzura_deleted' => $done,
					)
				)
			)
		);
		exit;
	}

	/**
	 * Protects spreadsheet programs from cells that look like formulas.
	 *
	 * @param mixed $cell Cell.
	 * @return string
	 */
	public static function safe_cell( $cell ) {
		$cell = (string) $cell;
		return preg_match( '/^[=+\-@\t\r]/', $cell ) ? "'" . $cell : $cell;
	}

	/**
	 * Rows of the CSV export.
	 *
	 * @param int    $event_id Event ID, 0 for all.
	 * @param string $search   Search text.
	 * @return array[]
	 */
	public static function export_rows( $event_id, $search ) {
		$rows = array(
			array( __( 'Name', 'eventzura' ), __( 'Email', 'eventzura' ), __( 'Event', 'eventzura' ), __( 'Date', 'eventzura' ), __( 'People', 'eventzura' ), __( 'Status', 'eventzura' ), __( 'Registered on (UTC)', 'eventzura' ) ),
		);
		$page = 1;
		do {
			$list = Eventzura_Store::attendees_list(
				array(
					'event_id' => $event_id,
					'search'   => $search,
					'per_page' => 500,
					'page'     => $page,
				)
			);
			foreach ( $list['items'] as $row ) {
				$rows[] = array_map(
					array( __CLASS__, 'safe_cell' ),
					array(
						$row->name,
						$row->email,
						html_entity_decode( get_the_title( (int) $row->event_id ), ENT_QUOTES, 'UTF-8' ),
						$row->occ_start,
						(int) $row->guests,
						$row->status,
						$row->created,
					)
				);
			}
			++$page;
			$full = 500 === count( $list['items'] );
		} while ( $full && $page <= 100 );
		return $rows;
	}

	/**
	 * Sends the CSV export.
	 */
	public static function export_attendees() {
		check_admin_referer( 'eventzura_export_attendees', 'eventzura_nonce' );
		if ( ! current_user_can( self::ATTENDEES_CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage registrations.', 'eventzura' ), 403 );
		}
		$rows = self::export_rows(
			isset( $_POST['event'] ) ? absint( $_POST['event'] ) : 0,
			isset( $_POST['s'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['s'] ) ) ) : ''
		);
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="registrations-' . gmdate( 'Y-m-d' ) . '.csv"' );
		// The byte order mark makes spreadsheet programs read UTF-8 correctly.
		echo "\xEF\xBB\xBF"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		foreach ( $rows as $row ) {
			$cells = array();
			foreach ( $row as $cell ) {
				$cells[] = '"' . str_replace( '"', '""', (string) $cell ) . '"';
			}
			echo implode( ',', $cells ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download, not HTML; cells are quoted and protected against formulas.
		}
		exit;
	}

	/**
	 * Registers the settings.
	 */
	public static function register_settings() {
		register_setting(
			'eventzura',
			Eventzura_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Eventzura_Settings', 'sanitize' ),
				'default'           => Eventzura_Settings::defaults(),
			)
		);
	}

	/**
	 * The first time the settings are saved, WordPress adds the option instead of updating it.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  New value.
	 */
	public static function settings_added( $option, $value ) {
		self::settings_changed( Eventzura_Settings::defaults(), $value );
	}

	/**
	 * Refreshes the permalinks when the events address changed.
	 *
	 * @param mixed $old   Old value.
	 * @param mixed $value New value.
	 */
	public static function settings_changed( $old, $value ) {
		$old_slug = is_array( $old ) && isset( $old['slug'] ) ? $old['slug'] : 'events';
		$new_slug = is_array( $value ) && isset( $value['slug'] ) ? $value['slug'] : 'events';
		if ( $old_slug !== $new_slug ) {
			update_option( 'eventzura_flush', 1, false );
		}
	}

	/**
	 * Settings page.
	 */
	public static function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s       = Eventzura_Settings::all();
		$name    = Eventzura_Settings::OPTION;
		$pending = Eventzura_Import::pending_count();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects a fixed message to display.
		$imported = isset( $_GET['eventzura_imported'] ) ? absint( $_GET['eventzura_imported'] ) : -1;
		?>
		<div class="wrap eventzura-admin">
			<h1><?php esc_html_e( 'Eventzura Settings', 'eventzura' ); ?></h1>
			<?php settings_errors(); ?>

			<?php if ( $imported >= 0 ) : ?>
				<div class="notice notice-success is-dismissible"><p>
					<?php
					/* translators: %d: number of events. */
					echo esc_html( sprintf( _n( 'Imported %d event.', 'Imported %d events.', $imported, 'eventzura' ), $imported ) );
					if ( $pending ) {
						/* translators: %d: number of events. */
						echo ' ' . esc_html( sprintf( _n( '%d event is left: press the button again.', '%d events are left: press the button again.', $pending, 'eventzura' ), $pending ) );
					}
					?>
				</p></div>
			<?php endif; ?>

			<div class="eventzura-card">
				<h2><?php esc_html_e( 'Show the calendar', 'eventzura' ); ?></h2>
				<p><?php esc_html_e( 'Add the "Events Calendar" block to any page, or use this shortcode:', 'eventzura' ); ?> <code>[eventzura]</code></p>
				<p class="description">
					<?php esc_html_e( 'Options:', 'eventzura' ); ?>
					<code>[eventzura view="list" limit="5" category="music" switcher="no"]</code>
				</p>
				<p>
					<?php
					printf(
						/* translators: %s: URL of the events archive. */
						esc_html__( 'Your events are also listed at %s.', 'eventzura' ),
						'<a href="' . esc_url( (string) get_post_type_archive_link( Eventzura_Plugin::POST_TYPE ) ) . '">' . esc_html( (string) get_post_type_archive_link( Eventzura_Plugin::POST_TYPE ) ) . '</a>'
					);
					?>
				</p>
			</div>

			<?php if ( $pending ) : ?>
				<div class="eventzura-card">
					<h2><?php esc_html_e( 'Import from The Events Calendar', 'eventzura' ); ?></h2>
					<p>
						<?php
						/* translators: %d: number of events. */
						echo esc_html( sprintf( _n( '%d event from The Events Calendar can be copied to Eventzura.', '%d events from The Events Calendar can be copied to Eventzura.', $pending, 'eventzura' ), $pending ) );
						echo ' ' . esc_html__( 'Titles, text, images, dates, venues, organizers, costs and categories are copied. The original events are not changed.', 'eventzura' );
						?>
					</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="eventzura_import">
						<?php wp_nonce_field( 'eventzura_import', 'eventzura_nonce' ); ?>
						<button type="submit" class="button button-secondary"><?php esc_html_e( 'Import events', 'eventzura' ); ?></button>
					</form>
				</div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'eventzura' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="eventzura-slug"><?php esc_html_e( 'Events address', 'eventzura' ); ?></label></th>
						<td>
							<code><?php echo esc_html( trailingslashit( home_url() ) ); ?></code>
							<input type="text" id="eventzura-slug" class="regular-text" name="<?php echo esc_attr( $name ); ?>[slug]" value="<?php echo esc_attr( $s['slug'] ); ?>">
							<p class="description"><?php esc_html_e( 'Used for the events archive and for every event page.', 'eventzura' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Default view', 'eventzura' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Default view', 'eventzura' ); ?></legend>
								<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[default_view]" value="month" <?php checked( $s['default_view'], 'month' ); ?>> <?php esc_html_e( 'Month calendar', 'eventzura' ); ?></label><br>
								<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[default_view]" value="list" <?php checked( $s['default_view'], 'list' ); ?>> <?php esc_html_e( 'List of upcoming events', 'eventzura' ); ?></label>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="eventzura-accent"><?php esc_html_e( 'Accent color', 'eventzura' ); ?></label></th>
						<td><input type="color" id="eventzura-accent" name="<?php echo esc_attr( $name ); ?>[accent]" value="<?php echo esc_attr( $s['accent'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Map', 'eventzura' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[map_link]" value="1" <?php checked( $s['map_link'] ); ?>> <?php esc_html_e( 'Show a "Show on map" link next to addresses', 'eventzura' ); ?></label>
							<p class="description"><?php esc_html_e( 'A normal link to OpenStreetMap. Nothing is loaded from other sites until a visitor clicks it.', 'eventzura' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'New registrations', 'eventzura' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[notify_admin]" value="1" <?php checked( $s['notify_admin'] ); ?>> <?php esc_html_e( 'Send me an email for each new registration', 'eventzura' ); ?></label>
							<p>
								<label for="eventzura-notify-email"><?php esc_html_e( 'Send to', 'eventzura' ); ?></label>
								<input type="email" id="eventzura-notify-email" class="regular-text" name="<?php echo esc_attr( $name ); ?>[notify_email]" value="<?php echo esc_attr( $s['notify_email'] ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>">
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'When the plugin is deleted', 'eventzura' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[delete_on_remove]" value="1" <?php checked( $s['delete_on_remove'] ); ?>> <?php esc_html_e( 'Also delete all events, registrations and settings', 'eventzura' ); ?></label>
							<p class="description"><?php esc_html_e( 'Off by default, so your events are safe if you delete the plugin by mistake.', 'eventzura' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
