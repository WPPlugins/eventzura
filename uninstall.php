<?php
/**
 * Uninstall. Events are kept unless "Also delete all events, registrations and settings" was switched on.
 *
 * @package Eventzura
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes Eventzura data from the current site.
 */
function eventzura_uninstall_site() {
	global $wpdb;

	wp_clear_scheduled_hook( 'eventzura_daily' );
	delete_option( 'eventzura_flush' );

	$eventzura_settings = get_option( 'eventzura_settings' );
	if ( ! is_array( $eventzura_settings ) || empty( $eventzura_settings['delete_on_remove'] ) ) {
		return;
	}

	$eventzura_round = 0;
	do {
		$eventzura_ids = get_posts(
			array(
				'post_type'      => 'eventzura_event',
				'post_status'    => array( 'any', 'trash', 'auto-draft' ),
				'posts_per_page' => 100,
				'fields'         => 'ids',
			)
		);
		foreach ( $eventzura_ids as $eventzura_id ) {
			wp_delete_post( (int) $eventzura_id, true );
		}
		++$eventzura_round;
	} while ( $eventzura_ids && $eventzura_round < 500 );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Removing the plugin's own tables on uninstall.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'eventzura_occurrences' ) );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'eventzura_attendees' ) );
	// phpcs:enable

	delete_option( 'eventzura_settings' );
	delete_option( 'eventzura_db_version' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $eventzura_site_id ) {
		switch_to_blog( $eventzura_site_id );
		eventzura_uninstall_site();
		restore_current_blog();
	}
} else {
	eventzura_uninstall_site();
}
