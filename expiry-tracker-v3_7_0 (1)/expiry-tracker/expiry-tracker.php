<?php
/**
 * Plugin Name: Expiry Tracker (بارکد و تاریخ انقضا)
 * Description: ثبت محصولات با اسکن بارکد و ثبت یک یا چند تاریخ انقضا برای هر محصول، به همراه اطلاع‌رسانی خودکار چندسطحی در بله (مثلاً هشدار زرد ۲۰ روز قبل و هشدار قرمز ۱ روز قبل از انقضا)، حذف خودکار تاریخ‌های فراموش‌شده پس از یک ماه، و گزارش روزانه‌ی تاریخ انقضاها. با شورت‌کد در هر صفحه‌ی المنتور قابل استفاده است.
 * Version: 3.7.0
 * Author: Sitechy
 * Text Domain: expiry-tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'ETR_VERSION', '3.7.0' );
define( 'ETR_PATH', plugin_dir_path( __FILE__ ) );
define( 'ETR_URL', plugin_dir_url( __FILE__ ) );

require_once ETR_PATH . 'includes/class-etr-jalali.php';
require_once ETR_PATH . 'includes/class-etr-roles.php';
require_once ETR_PATH . 'includes/class-etr-db.php';
require_once ETR_PATH . 'includes/class-etr-rest.php';
require_once ETR_PATH . 'includes/class-etr-bale.php';
require_once ETR_PATH . 'includes/class-etr-notify.php';
require_once ETR_PATH . 'includes/class-etr-cron.php';
require_once ETR_PATH . 'includes/class-etr-admin.php';
require_once ETR_PATH . 'includes/class-etr-shortcodes.php';

/**
 * Activation: create DB tables + schedule cron.
 */
function etr_activate_plugin() {
	ETR_DB::create_tables();
	ETR_Cron::schedule_event();
}
register_activation_hook( __FILE__, 'etr_activate_plugin' );

/**
 * Deactivation: clear scheduled cron event.
 */
function etr_deactivate_plugin() {
	ETR_Cron::clear_event();
}
register_deactivation_hook( __FILE__, 'etr_deactivate_plugin' );

/**
 * Bootstrap classes that hook into WP.
 */
function etr_init_plugin() {
	new ETR_REST();
	new ETR_Cron();
	new ETR_Admin();
	new ETR_Shortcodes();
}
add_action( 'plugins_loaded', 'etr_init_plugin' );

/**
 * Version-gated DB upgrade: runs create_tables() (safe to re-run, dbDelta
 * only adds what's missing) whenever the installed DB version doesn't match
 * the plugin version -- e.g. after updating from a version that didn't have
 * the waste-items table yet, without re-running dbDelta on every page load.
 */
function etr_maybe_upgrade_db() {
	$installed_version = get_option( 'etr_db_version', '' );
	if ( $installed_version !== ETR_VERSION ) {
		ETR_DB::create_tables();
		update_option( 'etr_db_version', ETR_VERSION );
	}
}
add_action( 'plugins_loaded', 'etr_maybe_upgrade_db' );
