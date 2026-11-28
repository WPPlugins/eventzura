<?php
/**
 * Plugin Name:       Eventzura
 * Plugin URI:        https://wordpress.org/plugins/eventzura/
 * Description:       A fast events calendar with recurring events, RSVP, iCal and a one-click import from The Events Calendar. No ads, no account, no external requests.
 * Version:           1.0.1
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Muhammad Mujahid Sarfraz
 * Author URI:        https://profiles.wordpress.org/mujahidwp/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eventzura
 *
 * @package Eventzura
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EVENTZURA_VERSION', '1.0.1' );
define( 'EVENTZURA_FILE', __FILE__ );
define( 'EVENTZURA_DIR', plugin_dir_path( __FILE__ ) );
define( 'EVENTZURA_URL', plugin_dir_url( __FILE__ ) );

require_once EVENTZURA_DIR . 'includes/class-eventzura-settings.php';
require_once EVENTZURA_DIR . 'includes/class-eventzura-recurrence.php';
require_once EVENTZURA_DIR . 'includes/class-eventzura-store.php';
require_once EVENTZURA_DIR . 'includes/class-eventzura-event.php';
require_once EVENTZURA_DIR . 'includes/class-eventzura-views.php';
require_once EVENTZURA_DIR . 'includes/class-eventzura-frontend.php';
require_once EVENTZURA_DIR . 'includes/class-eventzura-ical.php';
require_once EVENTZURA_DIR . 'includes/class-eventzura-rsvp.php';
require_once EVENTZURA_DIR . 'includes/class-eventzura-import.php';
require_once EVENTZURA_DIR . 'includes/class-eventzura-admin.php';
require_once EVENTZURA_DIR . 'includes/class-eventzura-plugin.php';

register_activation_hook( __FILE__, array( 'Eventzura_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Eventzura_Plugin', 'deactivate' ) );

Eventzura_Plugin::init();
