<?php

/**
 * The plugin bootstrap file
 *
 *
 * @link              https://wp.eshoplogistic.ru/
 * @since             3.1.39
 * @package           WC_Eshop_Logistic
 *
 * @wordpress-plugin
 * Plugin Name:       eShopLogistic Shipping Calculator
 * Plugin URI:        https://wp.eshoplogistic.ru/
 * Description:       Integration with eShopLogistic service for shipping calculation with multiple carriers: CDEK, DPD, IML, Post Russia, Delovye Linii, PEC, Dostavista, Baikal Service and others. Calculates delivery cost and time in cart and product card.
 * Version:           3.2.17
 * Author:            eShopLogistic
 * Author URI:        https://eshoplogistic.ru/
 * License:           GPLv2 or later
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eshoplogisticru
 * Domain Path:       /languages
 * WC tested up to:   11.0
 */

// If this file is called directly, abort.

if ( ! defined( 'WPINC' ) ) {
	die;
}

if ( ! function_exists( 'is_plugin_active' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}

if ( ! is_plugin_active( 'woocommerce/woocommerce.php' ) ) {
	add_action( 'admin_notices', function () {
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'eShopLogistic Shipping Calculator requires WooCommerce to be installed and active.', 'eshoplogisticru' )
		);
	} );

	return;
}

define( 'WC_ESL_PLUGIN_NAME', plugin_basename(__FILE__) );

define( 'WC_ESL_PLUGIN_URL', plugin_dir_url(__FILE__) );

define( 'WC_ESL_PLUGIN_ENTRY', __FILE__ );

define( 'WC_ESL_PLUGIN_DIR', plugin_dir_path(__FILE__) );

define( 'WC_ESL_VERSION', '3.2.17' );

define( 'WC_ESL_DOMAIN', 'eshoplogisticru' );

define( 'WC_ESL_PREFIX', 'wc_esl_' );

define( 'WC_ESL_MIGRATOR_HISTORY_KEY', 'wc_esl_migrations_history' );

// Тестовая выгрузка: во все запросы к API по заказу (создание/инфо/статус/печать/удаление
// в Modules\UnloadingOrder) добавляется 'fake' => <режим> — заявка у ТК не создаётся, ответ
// подменяет сам API. false/0 — выключено; true/1 — успешный заказ; 2 — данные трекинга
// вместо заказа; 3 — ошибка 422. Переключатель одного места для тестирования выгрузки.
define( 'WC_ESL_FAKE_EXPORT', false );

// Versions <= 2.2.22 wrote raw API logs (incl. customer PII and API keys) to a
// world-readable file inside the plugin directory. Remove any leftover copy on upgrade.
$wc_esl_legacy_log = WC_ESL_PLUGIN_DIR . 'esl.log';
if ( file_exists( $wc_esl_legacy_log ) ) {
	wp_delete_file( $wc_esl_legacy_log );
}

include_once 'autoload.php';
include_once 'globals.php';

\eshoplogistic\WCEshopLogistic\Classes\WCEshopLogistic::instance()->init();
