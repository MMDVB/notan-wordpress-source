<?php
/**
 * Plugin Name: Notan Academy
 * Plugin URI:  https://notan.example.com
 * Description: افزونه مستقل مدیریت آکادمی ورزشی نوتان (NOTAN) — مدیریت ورزشکاران، مربیان، دوره‌های آموزشی بومی (۱۰۰٪ مستقل از Tutor LMS)، کلاس‌های حضوری و آنلاین، برنامه‌های تخصصی بدنسازی و دوومیدانی، بانک حرکات، شخصی‌سازی تمرین، گفت‌وگوی مربی و ورزشکار، گزارش‌های هفتگی، اشتراک‌ها و پیامک.
 * Version:     3.0.0
 * Author:      Notan Athletic Academy
 * Author URI:  https://notan.example.com
 * Text Domain: notan-academy
 * Domain Path: /languages
 * Requires at least: 6.2
 * Requires PHP: 8.0
 * WC requires at least: 7.0
 *
 * @package NotanAcademy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NOTAN_ACADEMY_VERSION', '3.0.0' );
define( 'NOTAN_ACADEMY_DB_VERSION', '2.0.0' );
define( 'NOTAN_ACADEMY_FILE', __FILE__ );
define( 'NOTAN_ACADEMY_PATH', plugin_dir_path( __FILE__ ) );
define( 'NOTAN_ACADEMY_URL', plugin_dir_url( __FILE__ ) );
define( 'NOTAN_ACADEMY_BASENAME', plugin_basename( __FILE__ ) );

// اعلام سازگاری با ذخیره‌سازی سفارش‌های مدرن ووکامرس (HPOS)
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

require_once NOTAN_ACADEMY_PATH . 'src/Core/Autoloader.php';
\NotanAcademy\Core\Autoloader::register( NOTAN_ACADEMY_PATH );

require_once NOTAN_ACADEMY_PATH . 'includes/helpers/class-jalali.php';
require_once NOTAN_ACADEMY_PATH . 'includes/database/class-schema.php';
require_once NOTAN_ACADEMY_PATH . 'includes/class-roles.php';
require_once NOTAN_ACADEMY_PATH . 'includes/database/class-migrator.php';
require_once NOTAN_ACADEMY_PATH . 'includes/class-coach-linker.php';
require_once NOTAN_ACADEMY_PATH . 'includes/sms/interface-sms-provider.php';
require_once NOTAN_ACADEMY_PATH . 'includes/sms/providers/class-null-log-provider.php';
require_once NOTAN_ACADEMY_PATH . 'includes/sms/class-sms-manager.php';
require_once NOTAN_ACADEMY_PATH . 'includes/class-theme-compat.php';
require_once NOTAN_ACADEMY_PATH . 'includes/class-activator.php';
require_once NOTAN_ACADEMY_PATH . 'includes/admin/class-system-admin.php';
require_once NOTAN_ACADEMY_PATH . 'includes/template-functions.php';
require_once NOTAN_ACADEMY_PATH . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( 'Notan_Academy_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Notan_Academy_Activator', 'deactivate' ) );

/**
 * دریافت نمونه اصلی پلاگین Notan Academy.
 *
 * @return Notan_Academy_Plugin
 */
function notan_academy() {
	return Notan_Academy_Plugin::instance();
}

// راه‌اندازی هسته افزونه
notan_academy();
