<?php
/**
 * Plugin Name:       Remates Inmuebles
 * Description:       Estructura de datos, filtros, migración e importación de remates judiciales.
 * Version:           0.1.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Text Domain:       remates
 */

defined( 'ABSPATH' ) || exit;

define( 'RI_VERSION', '0.1.0' );
define( 'RI_PATH', plugin_dir_path( __FILE__ ) );
define( 'RI_URL', plugin_dir_url( __FILE__ ) );

require_once RI_PATH . 'includes/helpers.php';
require_once RI_PATH . 'includes/class-ri-cpt.php';
require_once RI_PATH . 'includes/class-ri-meta.php';
require_once RI_PATH . 'includes/class-ri-admin.php';
require_once RI_PATH . 'includes/class-ri-query.php';
require_once RI_PATH . 'includes/class-ri-migrate.php';
require_once RI_PATH . 'includes/class-ri-redirect.php';
require_once RI_PATH . 'includes/class-ri-cron.php';

register_activation_hook( __FILE__, array( 'RI_CPT', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'RI_Cron', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		RI_CPT::init();
		RI_Meta::init();
		RI_Admin::init();
		RI_Query::init();
		RI_Migrate::init();
		RI_Redirect::init();
		RI_Cron::init();
	}
);
