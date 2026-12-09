<?php
/**
 * Plugin Name: Touchstone Infotech Contact & CTA Auditor
 * Description: Audit public website contact links and calls to action, with weekly scans and local reports.
 * Version: 1.0.5
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Touchstone Infotech
 * Author URI: https://www.touchstoneinfotech.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: touchstone-infotech-contact-cta-auditor
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
define( 'TSLG_VERSION', '1.0.5' );
define( 'TSLG_FILE', __FILE__ );
require_once __DIR__ . '/includes/class-tslg-scanner.php';
require_once __DIR__ . '/includes/class-tslg-jobs.php';
require_once __DIR__ . '/includes/class-tslg-admin.php';
register_activation_hook( __FILE__, array( 'TSLG_Jobs', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'TSLG_Jobs', 'deactivate' ) );
add_action( 'tslg_weekly', array( 'TSLG_Jobs', 'weekly' ) );
add_action( 'tslg_worker', array( 'TSLG_Jobs', 'step' ) );
add_action( 'admin_menu', array( 'TSLG_Admin', 'menu' ) );
add_action( 'admin_init', array( 'TSLG_Admin', 'settings' ) );
add_action( 'admin_enqueue_scripts', array( 'TSLG_Admin', 'assets' ) );
add_action( 'wp_ajax_tslg_action', array( 'TSLG_Admin', 'ajax' ) );
add_action( 'admin_post_tslg_csv', array( 'TSLG_Admin', 'csv' ) );
add_action( 'update_option_tslg_settings', array( 'TSLG_Jobs', 'sync_schedule' ), 10, 0 );
