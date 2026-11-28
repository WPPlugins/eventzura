<?php
/**
 * Database tables: one row per date of an event, and one row per RSVP.
 *
 * Every date of a recurring event is stored, so calendars and "upcoming" lists are one indexed query.
 *
 * @package Eventzura
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- This class is the data layer for the plugin's own tables.

/**
 * Data layer.
 */
class Eventzura_Store {

	const DB_VERSION = '1';

	/**
	 * Occurrences table name.
	 *
	 * @return string
	 */
	public static function occurrences() {
		global $wpdb;
		return $wpdb->prefix . 'eventzura_occurrences';
	}

	/**
	 * Attendees table name.
	 *
	 * @return string
	 */
	public static function attendees() {
		global $wpdb;
		return $wpdb->prefix . 'eventzura_attendees';
	}

	/**
	 * Creates or updates the tables.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$occ     = self::occurrences();
		$att     = self::attendees();

		dbDelta(
			"CREATE TABLE $occ (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			start_local datetime NOT NULL,
			end_local datetime NOT NULL,
			start_utc datetime NOT NULL,
			end_utc datetime NOT NULL,
			all_day tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY event_id (event_id),
			KEY start_local (start_local),
			KEY end_utc (end_utc)
			) $charset;"
		);
		dbDelta(
			"CREATE TABLE $att (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			occ_start datetime NOT NULL,
			name varchar(190) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			guests smallint(5) unsigned NOT NULL DEFAULT 1,
			status varchar(20) NOT NULL DEFAULT 'confirmed',
			token char(32) NOT NULL DEFAULT '',
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY event_occ (event_id,occ_start),
			KEY email (email),
			KEY token (token)
			) $charset;"
		);
		update_option( 'eventzura_db_version', self::DB_VERSION, false );
	}

	/**
	 * Removes the tables.
	 */
	public static function uninstall() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::occurrences() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::attendees() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
	}

	/**
	 * Replaces the dates of an event.
	 *
	 * @param int   $event_id Event ID.
	 * @param array $rows     Rows with start_local, end_local, start_utc, end_utc, all_day.
	 */
	public static function replace_occurrences( $event_id, array $rows ) {
		global $wpdb;
		$wpdb->delete( self::occurrences(), array( 'event_id' => $event_id ), array( '%d' ) );
		foreach ( array_chunk( $rows, 100 ) as $chunk ) {
			$sql  = array();
			$vals = array( self::occurrences() );
			foreach ( $chunk as $row ) {
				$sql[] = '(%d, %s, %s, %s, %s, %d)';
				array_push( $vals, $event_id, $row['start_local'], $row['end_local'], $row['start_utc'], $row['end_utc'], $row['all_day'] ? 1 : 0 );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Rows are only placeholders.
			$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (event_id, start_local, end_local, start_utc, end_utc, all_day) VALUES ' . implode( ', ', $sql ), $vals ) );
		}
		wp_cache_set_last_changed( 'eventzura' );
	}

	/**
	 * Removes the dates of an event.
	 *
	 * @param int $event_id Event ID.
	 */
	public static function delete_occurrences( $event_id ) {
		global $wpdb;
		$wpdb->delete( self::occurrences(), array( 'event_id' => $event_id ), array( '%d' ) );
		wp_cache_set_last_changed( 'eventzura' );
	}

	/**
	 * Dates of published events.
	 *
	 * @param array $args Filters: from_local and to_local (dates overlapping this local range, for calendar views), after_utc (dates ending after this UTC time, for upcoming lists), event_id, category (term ID), limit and offset.
	 * @return object[] Rows with event_id, start_local, end_local, start_utc, end_utc, all_day.
	 */
	public static function query( array $args ) {
		global $wpdb;
		$args = array_merge(
			array(
				'from_local' => '',
				'to_local'   => '',
				'after_utc'  => '',
				'event_id'   => 0,
				'category'   => 0,
				'limit'      => 200,
				'offset'     => 0,
			),
			$args
		);

		$key    = 'q_' . md5( wp_json_encode( $args ) ) . '_' . wp_cache_get_last_changed( 'eventzura' ) . '_' . wp_cache_get_last_changed( 'posts' ) . '_' . wp_cache_get_last_changed( 'terms' );
		$cached = wp_cache_get( $key, 'eventzura' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$join  = '';
		$where = array( "p.post_status = 'publish'" );
		$vals  = array( self::occurrences(), $wpdb->posts, Eventzura_Plugin::POST_TYPE );

		if ( $args['category'] ) {
			$join   = " INNER JOIN $wpdb->term_relationships tr ON tr.object_id = o.event_id INNER JOIN $wpdb->term_taxonomy tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s AND tt.term_id = %d";
			$vals[] = Eventzura_Plugin::TAXONOMY;
			$vals[] = (int) $args['category'];
		}
		if ( '' !== $args['from_local'] && '' !== $args['to_local'] ) {
			$where[] = 'o.start_local <= %s AND o.end_local >= %s';
			$vals[]  = $args['to_local'];
			$vals[]  = $args['from_local'];
		}
		if ( '' !== $args['after_utc'] ) {
			$where[] = 'o.end_utc >= %s';
			$vals[]  = $args['after_utc'];
		}
		if ( $args['event_id'] ) {
			$where[] = 'o.event_id = %d';
			$vals[]  = (int) $args['event_id'];
		}
		$vals[] = max( 1, (int) $args['limit'] );
		$vals[] = max( 0, (int) $args['offset'] );

		// The category join and the WHERE parts above contain only fixed SQL with placeholders.
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT o.event_id, o.start_local, o.end_local, o.start_utc, o.end_utc, o.all_day FROM %i o INNER JOIN %i p ON p.ID = o.event_id AND p.post_type = %s' . $join . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY o.start_local ASC, o.event_id ASC LIMIT %d OFFSET %d', $vals ) );
		$rows = is_array( $rows ) ? $rows : array();

		wp_cache_set( $key, $rows, 'eventzura', HOUR_IN_SECONDS );
		return $rows;
	}

	/**
	 * Loads events and their details in one go, before a list is printed.
	 *
	 * @param array $ids Event IDs.
	 */
	public static function prime( array $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( $ids ) {
			get_posts(
				array(
					'post_type'        => Eventzura_Plugin::POST_TYPE,
					'post_status'      => 'any',
					'post__in'         => $ids,
					'posts_per_page'   => count( $ids ),
					'orderby'          => 'none',
					'no_found_rows'    => true,
					'suppress_filters' => false,
				)
			);
		}
	}

	/**
	 * IDs of recurring events, for the daily refresh.
	 *
	 * @param int $after Return IDs greater than this one.
	 * @param int $limit Maximum.
	 * @return int[]
	 */
	public static function recurring_ids( $after, $limit ) {
		global $wpdb;
		return array_map(
			'intval',
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT p.ID FROM $wpdb->posts p INNER JOIN $wpdb->postmeta m ON m.post_id = p.ID AND m.meta_key = '_eventzura_repeats' AND m.meta_value = '1' WHERE p.post_type = %s AND p.post_status IN ('publish','future','draft','pending','private') AND p.ID > %d ORDER BY p.ID ASC LIMIT %d",
					Eventzura_Plugin::POST_TYPE,
					$after,
					$limit
				)
			)
		);
	}

	/**
	 * Adds an RSVP.
	 *
	 * @param array $row event_id, occ_start, name, email, guests, token.
	 * @return int Row ID.
	 */
	public static function add_attendee( array $row ) {
		global $wpdb;
		$wpdb->insert(
			self::attendees(),
			array(
				'event_id'  => (int) $row['event_id'],
				'occ_start' => $row['occ_start'],
				'name'      => $row['name'],
				'email'     => $row['email'],
				'guests'    => (int) $row['guests'],
				'status'    => 'confirmed',
				'token'     => $row['token'],
				'created'   => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * An RSVP by its secret token.
	 *
	 * @param string $token Token.
	 * @return object|null
	 */
	public static function attendee_by_token( $token ) {
		global $wpdb;
		if ( ! preg_match( '/^[a-f0-9]{32}$/', (string) $token ) ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token = %s', self::attendees(), $token ) );
	}

	/**
	 * A confirmed RSVP of one person for one date.
	 *
	 * @param int    $event_id  Event ID.
	 * @param string $occ_start Local start of the date.
	 * @param string $email     Email.
	 * @return object|null
	 */
	public static function find_attendee( $event_id, $occ_start, $email ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE event_id = %d AND occ_start = %s AND email = %s AND status = 'confirmed'", self::attendees(), $event_id, $occ_start, $email ) );
	}

	/**
	 * Changes an RSVP.
	 *
	 * @param int   $id   Row ID.
	 * @param array $data Columns.
	 */
	public static function update_attendee( $id, array $data ) {
		global $wpdb;
		$wpdb->update( self::attendees(), $data, array( 'id' => (int) $id ) );
	}

	/**
	 * Deletes RSVPs.
	 *
	 * @param int[] $ids Row IDs.
	 * @return int Rows deleted.
	 */
	public static function delete_attendees( array $ids ) {
		global $wpdb;
		$done = 0;
		foreach ( array_filter( array_map( 'absint', $ids ) ) as $id ) {
			$done += (int) $wpdb->delete( self::attendees(), array( 'id' => $id ), array( '%d' ) );
		}
		return $done;
	}

	/**
	 * Deletes all RSVPs of an event.
	 *
	 * @param int $event_id Event ID.
	 */
	public static function delete_event_attendees( $event_id ) {
		global $wpdb;
		$wpdb->delete( self::attendees(), array( 'event_id' => (int) $event_id ), array( '%d' ) );
	}

	/**
	 * People (including guests) coming to one date.
	 *
	 * @param int    $event_id  Event ID.
	 * @param string $occ_start Local start of the date.
	 * @return int
	 */
	public static function seats_taken( $event_id, $occ_start ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(guests), 0) FROM %i WHERE event_id = %d AND occ_start = %s AND status = 'confirmed'", self::attendees(), $event_id, $occ_start ) );
	}

	/**
	 * People coming, per event.
	 *
	 * @param int[] $event_ids Event IDs.
	 * @return array Event ID => people.
	 */
	public static function seats_per_event( array $event_ids ) {
		global $wpdb;
		$event_ids = array_filter( array_map( 'absint', $event_ids ) );
		if ( ! $event_ids ) {
			return array();
		}
		$event_ids    = array_values( array_unique( $event_ids ) );
		$placeholders = implode( ', ', array_fill( 0, count( $event_ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $placeholders holds only %d placeholders, one per ID.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT event_id, SUM(guests) AS n FROM %i WHERE event_id IN ( $placeholders ) AND status = 'confirmed' GROUP BY event_id", array_merge( array( self::attendees() ), $event_ids ) ) );
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row->event_id ] = (int) $row->n;
		}
		return $out;
	}

	/**
	 * RSVPs for the admin list and exports.
	 *
	 * @param array $args event_id, email, search, per_page, page.
	 * @return array { items, total }
	 */
	public static function attendees_list( array $args ) {
		global $wpdb;
		$args  = array_merge(
			array(
				'event_id' => 0,
				'email'    => '',
				'search'   => '',
				'per_page' => 30,
				'page'     => 1,
			),
			$args
		);
		$where = array( '1=1' );
		$vals  = array( self::attendees() );
		if ( $args['event_id'] ) {
			$where[] = 'event_id = %d';
			$vals[]  = (int) $args['event_id'];
		}
		if ( '' !== $args['email'] ) {
			$where[] = 'email = %s';
			$vals[]  = $args['email'];
		}
		if ( '' !== $args['search'] ) {
			$like    = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[] = '(name LIKE %s OR email LIKE %s)';
			$vals[]  = $like;
			$vals[]  = $like;
		}
		$sql = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql holds only fixed SQL with placeholders.
		$total  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $sql", $vals ) );
		$vals[] = max( 1, (int) $args['per_page'] );
		$vals[] = max( 0, ( (int) $args['page'] - 1 ) * (int) $args['per_page'] );
		$items  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE $sql ORDER BY occ_start DESC, id DESC LIMIT %d OFFSET %d", $vals ) );
		// phpcs:enable

		return array(
			'items' => is_array( $items ) ? $items : array(),
			'total' => $total,
		);
	}
}
