<?php

namespace eshoplogistic\WCEshopLogistic\Helpers;

use Automattic\WooCommerce\Utilities\OrderUtil;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Поля адреса чекаута (улица / дом / квартира) в мете заказа.
 *
 * До 3.2.25 поля писались через update_post_meta(): при HPOS они попадали в wp_postmeta
 * записи-заглушки заказа, а не в wp_wc_orders_meta. Теперь пишутся через объект заказа,
 * читаются из меты заказа с запасным чтением из wp_postmeta, а старые значения
 * однократно переносятся в wp_wc_orders_meta (migrateLegacyBatch()).
 */
class OrderAddressMeta {

	const KEYS = array(
		'esl_billing_field_street',
		'esl_billing_field_building',
		'esl_billing_field_room',
		'esl_shipping_field_street',
		'esl_shipping_field_building',
		'esl_shipping_field_room',
	);

	const MIGRATED_OPTION = 'wc_esl_shipping_address_meta_migrated';

	public static function hposEnabled() {
		return class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * @param \WC_Order $order
	 * @param string    $key
	 *
	 * @return string
	 */
	public static function get( $order, $key ) {
		$value = $order->get_meta( $key, true );
		if ( ( '' === $value || null === $value ) && self::hposEnabled() ) {
			// Заказ создан при HPOS до 3.2.25 и ещё не перенесён.
			$value = get_post_meta( $order->get_id(), $key, true );
		}

		return is_string( $value ) ? $value : (string) $value;
	}

	/**
	 * Переносит старые значения из wp_postmeta в мету заказа HPOS, пачками.
	 * Значения в wp_postmeta не удаляются.
	 *
	 * @param int $limit Заказов за один вызов.
	 *
	 * @return bool true - переносить больше нечего.
	 */
	public static function migrateLegacyBatch( $limit = 100 ) {
		global $wpdb;

		$orders_table = $wpdb->prefix . 'wc_orders';
		$meta_table   = $wpdb->prefix . 'wc_orders_meta';
		$keys_sql     = "'" . implode( "','", array_map( 'esc_sql', self::KEYS ) ) . "'";

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- одноразовый перенос; имена таблиц и ключи - константы плагина
		$order_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm
				INNER JOIN {$orders_table} o ON o.id = pm.post_id
				LEFT JOIN {$meta_table} om ON om.order_id = pm.post_id AND om.meta_key = pm.meta_key
				WHERE pm.meta_key IN ({$keys_sql}) AND pm.meta_value <> '' AND om.id IS NULL
				ORDER BY pm.post_id LIMIT %d",
				$limit
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( ! is_array( $order_ids ) ) {
			return false;
		}

		$moved = 0;
		foreach ( $order_ids as $order_id ) {
			$order = wc_get_order( (int) $order_id );
			if ( ! $order ) {
				continue;
			}
			$changed = false;
			foreach ( self::KEYS as $key ) {
				$legacy = get_post_meta( $order->get_id(), $key, true );
				if ( '' !== (string) $legacy && '' === (string) $order->get_meta( $key, true ) ) {
					$order->update_meta_data( $key, $legacy );
					$changed = true;
				}
			}
			if ( $changed ) {
				// Только мета: без полного save() и хуков обновления заказа.
				$order->save_meta_data();
				++$moved;
			}
		}

		if ( $moved ) {
			EslLogger::info( 'Поля адреса чекаута перенесены в мету заказов HPOS', array( 'orders' => $moved ) );
		}

		return count( $order_ids ) < $limit;
	}
}
