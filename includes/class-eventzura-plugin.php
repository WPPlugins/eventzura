<?php
/**
 * Plugin bootstrap: content types, activation and the daily refresh.
 *
 * @package Eventzura
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class.
 */
class Eventzura_Plugin {

	const POST_TYPE = 'eventzura_event';
	const TAXONOMY  = 'eventzura_category';
	const CRON      = 'eventzura_daily';

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_types' ), 5 );
		add_action( 'init', array( __CLASS__, 'maybe_flush' ), 99 );
		add_action( self::CRON, array( __CLASS__, 'daily' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ) );

		Eventzura_Frontend::init();
		Eventzura_ICal::init();
		Eventzura_RSVP::init();
		if ( is_admin() ) {
			Eventzura_Admin::init();
			Eventzura_Import::init();
		}
	}

	/**
	 * Registers the event post type and its categories.
	 */
	public static function register_types() {
		$slug = (string) Eventzura_Settings::get( 'slug' );

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'       => array(
					'name'               => __( 'Events', 'eventzura' ),
					'singular_name'      => __( 'Event', 'eventzura' ),
					'add_new'            => __( 'Add Event', 'eventzura' ),
					'add_new_item'       => __( 'Add Event', 'eventzura' ),
					'edit_item'          => __( 'Edit Event', 'eventzura' ),
					'new_item'           => __( 'New Event', 'eventzura' ),
					'view_item'          => __( 'View Event', 'eventzura' ),
					'view_items'         => __( 'View Events', 'eventzura' ),
					'search_items'       => __( 'Search Events', 'eventzura' ),
					'not_found'          => __( 'No events found.', 'eventzura' ),
					'not_found_in_trash' => __( 'No events found in Trash.', 'eventzura' ),
					'all_items'          => __( 'All Events', 'eventzura' ),
					'archives'           => __( 'Events', 'eventzura' ),
					'menu_name'          => __( 'Events', 'eventzura' ),
				),
				'public'       => true,
				'show_in_rest' => true,
				'menu_icon'    => 'dashicons-calendar-alt',
				'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions' ),
				'has_archive'  => $slug,
				'rewrite'      => array(
					'slug'       => $slug,
					'with_front' => false,
				),
			)
		);

		register_taxonomy(
			self::TAXONOMY,
			self::POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Event Categories', 'eventzura' ),
					'singular_name' => __( 'Event Category', 'eventzura' ),
					'menu_name'     => __( 'Categories', 'eventzura' ),
					'all_items'     => __( 'All Categories', 'eventzura' ),
					'edit_item'     => __( 'Edit Category', 'eventzura' ),
					'add_new_item'  => __( 'Add Category', 'eventzura' ),
					'search_items'  => __( 'Search Categories', 'eventzura' ),
				),
				'public'            => true,
				'hierarchical'      => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array(
					'slug'       => $slug . '-category',
					'with_front' => false,
				),
			)
		);
	}

	/**
	 * Refreshes the permalink rules after the events address changed.
	 */
	public static function maybe_flush() {
		if ( get_option( 'eventzura_flush' ) ) {
			delete_option( 'eventzura_flush' );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Activation: tables, permalinks and the daily refresh.
	 */
	public static function activate() {
		Eventzura_Store::install();
		self::register_types();
		flush_rewrite_rules( false );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * Deactivation.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
		flush_rewrite_rules( false );
	}

	/**
	 * Creates the tables after an update that needs them.
	 */
	public static function maybe_upgrade() {
		if ( Eventzura_Store::DB_VERSION !== get_option( 'eventzura_db_version' ) ) {
			Eventzura_Store::install();
		}
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * Daily: extends the stored dates of recurring events, a batch at a time.
	 */
	public static function daily() {
		$after = 0;
		$done  = 0;
		$stop  = microtime( true ) + 15;
		do {
			$ids = Eventzura_Store::recurring_ids( $after, 50 );
			foreach ( $ids as $id ) {
				Eventzura_Event::sync( $id );
				$after = $id;
				++$done;
			}
			$more = 50 === count( $ids );
		} while ( $more && $done < 2000 && microtime( true ) < $stop );
	}

	/**
	 * Removes the dates and RSVPs of a deleted event.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function on_delete( $post_id ) {
		if ( self::POST_TYPE === get_post_type( $post_id ) ) {
			Eventzura_Store::delete_occurrences( $post_id );
			Eventzura_Store::delete_event_attendees( $post_id );
		}
	}
}
