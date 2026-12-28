<?php
/**
 * Удаление плагина через «Плагины → Удалить» (не деактивация).
 *
 * Всегда: снимаются задания wp-cron плагина и его кэш (transients с префиксом wc_esl_).
 * Только при включённой настройке «Удалять данные плагина при его удалении»
 * (опция wc_esl_shipping_uninstall_delete_data, по умолчанию выключена): удаляются также все
 * опции плагина (wc_esl_*: настройки, ключи API, история миграций) и служебная таблица
 * wc_esl_shipping_methods. Без неё при повторной установке плагин продолжает работу со старыми
 * настройками (как «Сохранить данные» модуля Битрикс 4.1.39).
 *
 * Данные доставки и выгрузки в заказах (мета позиций доставки esl_shipping_methods и т.п.) не
 * удаляются никогда — это история заказов магазина. Настройки методов доставки в зонах
 * WooCommerce тоже не трогаем: зонами управляет WooCommerce.
 *
 * Файл выполняется без загрузки плагина: классы плагина здесь недоступны.
 *
 * @package eshoplogisticru
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! function_exists( 'wc_esl_uninstall_site' ) ) {
	/**
	 * Очистка одного сайта.
	 *
	 * @return bool включено ли на сайте удаление данных
	 */
	function wc_esl_uninstall_site() {
		global $wpdb;

		wp_clear_scheduled_hook( 'wc_esl_update_settings' );
		wp_clear_scheduled_hook( 'esl_update_status_cron' );
		// Задачи автовыгрузки (Action Scheduler WooCommerce): без плагина они падали бы впустую
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			foreach ( array( 'wc_esl_autoexport_process', 'wc_esl_autoexport_check', 'wc_esl_autoexport_sweep' ) as $wc_esl_hook ) {
				as_unschedule_all_actions( $wc_esl_hook, null, 'wc-esl-autoexport' );
			}
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- одноразовая очистка при удалении плагина, кэшировать нечего
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_wc_esl_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_wc_esl_' ) . '%',
				$wpdb->esc_like( 'wc_esl_autoexport_lock_' ) . '%'
			)
		);

		if ( (string) get_option( 'wc_esl_shipping_uninstall_delete_data', '0' ) !== '1' ) {
			// phpcs:enable WordPress.DB.DirectDatabaseQuery
			return false;
		}

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( 'wc_esl_' ) . '%'
			)
		);
		// Состояние автовыгрузки в заказах (мета _wc_esl_autoexport): записи заказов и HPOS
		foreach ( array( '_wc_esl_autoexport', '_wc_esl_autoexport_state' ) as $wc_esl_meta_key ) {
			$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => $wc_esl_meta_key ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- одноразовая очистка
		}
		$wc_esl_orders_meta = $wpdb->prefix . 'wc_orders_meta';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wc_esl_orders_meta ) ) ) === $wc_esl_orders_meta ) {
			foreach ( array( '_wc_esl_autoexport', '_wc_esl_autoexport_state' ) as $wc_esl_meta_key ) {
				$wpdb->delete( $wc_esl_orders_meta, array( 'meta_key' => $wc_esl_meta_key ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- одноразовая очистка
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		wp_cache_flush();

		return true;
	}
}

// Таблица создаётся миграцией CreateShippingMethodsTable без префикса БД, т.е. общая для всех
// сайтов сети, — удаляем, только если удаление данных включено на всех сайтах.
$wc_esl_drop_table = true;

if ( is_multisite() ) {
	$wc_esl_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $wc_esl_site_ids as $wc_esl_site_id ) {
		switch_to_blog( $wc_esl_site_id );
		$wc_esl_drop_table = wc_esl_uninstall_site() && $wc_esl_drop_table;
		restore_current_blog();
	}
} else {
	$wc_esl_drop_table = wc_esl_uninstall_site();
}

if ( $wc_esl_drop_table ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- удаление собственной таблицы плагина
	$wpdb->query( 'DROP TABLE IF EXISTS wc_esl_shipping_methods' );
}
