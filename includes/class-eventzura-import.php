<?php
/**
 * Import from The Events Calendar. Works whether that plugin is active or not; its events are left untouched.
 *
 * @package Eventzura
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Importer.
 */
class Eventzura_Import {

	const SOURCE_TYPE = 'tribe_events';
	const SOURCE_TAX  = 'tribe_events_cat';

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'admin_post_eventzura_import', array( __CLASS__, 'handle' ) );
	}

	/**
	 * IDs of events from The Events Calendar that were not imported yet.
	 *
	 * @param int $limit Maximum.
	 * @return int[]
	 */
	public static function pending( $limit ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-off import query; that plugin's post type may not be registered.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM $wpdb->posts p WHERE p.post_type = %s AND p.post_status IN ('publish','draft','future','pending','private') AND NOT EXISTS ( SELECT 1 FROM $wpdb->postmeta m WHERE m.meta_key = '_eventzura_imported_from' AND m.meta_value = p.ID ) ORDER BY p.ID ASC LIMIT %d",
				self::SOURCE_TYPE,
				$limit
			)
		);
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Number of events waiting to be imported.
	 *
	 * @return int
	 */
	public static function pending_count() {
		return count( self::pending( 5000 ) );
	}

	/**
	 * Imports a batch.
	 *
	 * @param int $limit Events per batch.
	 * @return int Events imported.
	 */
	public static function run( $limit = 25 ) {
		$done = 0;
		foreach ( self::pending( $limit ) as $source_id ) {
			if ( self::import_one( $source_id ) ) {
				++$done;
			}
		}
		return $done;
	}

	/**
	 * Copies one event.
	 *
	 * @param int $source_id ID of the event in The Events Calendar.
	 * @return int New event ID, 0 on failure.
	 */
	public static function import_one( $source_id ) {
		$source = get_post( $source_id );
		if ( ! $source || self::SOURCE_TYPE !== $source->post_type ) {
			return 0;
		}
		$start = (string) get_post_meta( $source_id, '_EventStartDate', true );
		$end   = (string) get_post_meta( $source_id, '_EventEndDate', true );

		$new_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'     => Eventzura_Plugin::POST_TYPE,
					'post_status'   => $source->post_status,
					'post_title'    => $source->post_title,
					'post_content'  => $source->post_content,
					'post_excerpt'  => $source->post_excerpt,
					'post_name'     => $source->post_name,
					'post_author'   => $source->post_author,
					'post_date'     => $source->post_date,
					'post_date_gmt' => $source->post_date_gmt,
				)
			),
			true
		);
		if ( is_wp_error( $new_id ) || ! $new_id ) {
			return 0;
		}
		update_post_meta( $new_id, '_eventzura_imported_from', (int) $source_id );

		$thumbnail = (int) get_post_meta( $source_id, '_thumbnail_id', true );
		if ( $thumbnail ) {
			set_post_thumbnail( $new_id, $thumbnail );
		}

		$venue_id = (int) get_post_meta( $source_id, '_EventVenueID', true );
		$address  = array();
		foreach ( array( '_VenueAddress', '_VenueCity', '_VenueStateProvince', '_VenueZip', '_VenueCountry' ) as $key ) {
			$part = $venue_id ? trim( (string) get_post_meta( $venue_id, $key, true ) ) : '';
			if ( '' !== $part ) {
				$address[] = $part;
			}
		}
		$organizer_id = (int) get_post_meta( $source_id, '_EventOrganizerID', true );
		$all_day      = in_array( (string) get_post_meta( $source_id, '_EventAllDay', true ), array( 'yes', '1', 'true' ), true );

		$clean = Eventzura_Event::sanitize(
			array(
				'start_date' => substr( $start, 0, 10 ),
				'start_time' => substr( $start, 11, 5 ),
				'end_date'   => substr( $end, 0, 10 ),
				'end_time'   => substr( $end, 11, 5 ),
				'all_day'    => $all_day,
				'venue'      => $venue_id ? (string) get_post_field( 'post_title', $venue_id ) : '',
				'address'    => implode( ', ', $address ),
				'cost'       => (string) get_post_meta( $source_id, '_EventCost', true ),
				'link'       => (string) get_post_meta( $source_id, '_EventURL', true ),
				'organizer'  => $organizer_id ? (string) get_post_field( 'post_title', $organizer_id ) : '',
			)
		);
		if ( ! is_wp_error( $clean ) ) {
			Eventzura_Event::save( $new_id, $clean );
		}

		$names = self::source_categories( $source_id );
		if ( $names ) {
			$term_ids = array();
			foreach ( $names as $name ) {
				$term = term_exists( $name, Eventzura_Plugin::TAXONOMY );
				if ( ! $term ) {
					$term = wp_insert_term( $name, Eventzura_Plugin::TAXONOMY );
				}
				if ( is_array( $term ) ) {
					$term_ids[] = (int) $term['term_id'];
				}
			}
			wp_set_object_terms( $new_id, $term_ids, Eventzura_Plugin::TAXONOMY );
		}
		return (int) $new_id;
	}

	/**
	 * Category names of an event in The Events Calendar.
	 *
	 * @param int $source_id Event ID.
	 * @return string[]
	 */
	private static function source_categories( $source_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- That plugin's taxonomy may not be registered, so the term API cannot be used.
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT t.name FROM $wpdb->terms t INNER JOIN $wpdb->term_taxonomy tt ON tt.term_id = t.term_id INNER JOIN $wpdb->term_relationships tr ON tr.term_taxonomy_id = tt.term_taxonomy_id WHERE tt.taxonomy = %s AND tr.object_id = %d",
				self::SOURCE_TAX,
				$source_id
			)
		);
		return array_values( array_filter( array_map( 'strval', (array) $names ) ) );
	}

	/**
	 * Handles the import button.
	 */
	public static function handle() {
		check_admin_referer( 'eventzura_import', 'eventzura_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to import events.', 'eventzura' ), 403 );
		}
		$done = self::run( 25 );
		wp_safe_redirect(
			add_query_arg(
				array(
					'post_type'          => Eventzura_Plugin::POST_TYPE,
					'page'               => 'eventzura-settings',
					'eventzura_imported' => $done,
				),
				admin_url( 'edit.php' )
			)
		);
		exit;
	}
}
