<?php

namespace eshoplogistic\WCEshopLogistic\Modules;

use eshoplogistic\WCEshopLogistic\Contracts\ModuleInterface;
use eshoplogistic\WCEshopLogistic\Helpers\EslLogger;
use eshoplogistic\WCEshopLogistic\Services\AutoExportService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Номер отслеживания у ТК в заказе WooCommerce (порт Битрикс 4.1.21/4.1.46: номер ТК - в поле
 * отгрузки «Идентификатор отправления», его видно в заказе, покупателю и в письмах).
 *
 * Номер ТК плагин хранит в мете строки доставки (esl_shipping_methods: tracking / answer).
 * Её пишут выгрузка, «Обновить статус», cron опроса статусов, автовыгрузка - поэтому номер
 * отслеживается одним местом, по записи этой меты:
 *  - мета заказа _wc_esl_tracking_number (и _wc_esl_tracking_url) - для шаблонов и других плагинов;
 *  - примечание к заказу (только для менеджера) при появлении или смене номера;
 *  - номер и ссылка покупателю: страница заказа в личном кабинете и «Спасибо за заказ», письма
 *    покупателю (фильтр wc_esl_show_tracking_to_customer, по умолчанию - да).
 * Выгрузка удалена (ответа ТК нет) - мета номера удаляется.
 */
class TrackingNumber implements ModuleInterface {

	const META_NUMBER = '_wc_esl_tracking_number';
	const META_URL    = '_wc_esl_tracking_url';

	public function init() {
		add_action( 'added_order_item_meta', array( $this, 'onItemMeta' ), 10, 4 );
		add_action( 'updated_order_item_meta', array( $this, 'onItemMeta' ), 10, 4 );
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'renderOrderDetails' ), 20 );
		add_action( 'woocommerce_email_order_meta', array( $this, 'renderEmail' ), 20, 4 );
	}

	/**
	 * @param int    $metaId
	 * @param int    $itemId
	 * @param string $metaKey
	 * @param mixed  $metaValue
	 */
	public function onItemMeta( $metaId, $itemId, $metaKey, $metaValue ) {
		if ( 'esl_shipping_methods' !== $metaKey ) {
			return;
		}
		try {
			self::sync( (int) $itemId, $metaValue );
		} catch ( \Throwable $e ) {
			// Номер - дополнительная информация: сбой здесь не должен ломать выгрузку.
			EslLogger::info( '[ESL tracking] не удалось обновить номер отслеживания в заказе', array( 'item' => $itemId, 'error' => $e->getMessage() ) );
		}
	}

	/**
	 * @param int   $itemId
	 * @param mixed $metaValue JSON esl_shipping_methods
	 */
	public static function sync( $itemId, $metaValue ) {
		$sm = is_array( $metaValue ) ? $metaValue : json_decode( (string) $metaValue, true );
		if ( ! is_array( $sm ) || ! function_exists( 'wc_get_order_id_by_order_item_id' ) ) {
			return;
		}
		$orderId = (int) wc_get_order_id_by_order_item_id( $itemId );
		$order   = $orderId ? wc_get_order( $orderId ) : null;
		if ( ! $order ) {
			return;
		}

		$service = AutoExportService::orderCarrier( $order );
		$number  = self::numberFromShippingMethods( $sm, $service );
		$url     = self::urlFromShippingMethods( $sm );
		$current = (string) $order->get_meta( self::META_NUMBER, true );

		if ( '' === $number ) {
			// Выгрузка удалена или откатилась - номера больше нет.
			if ( '' !== $current && empty( $sm['answer'] ) ) {
				$order->delete_meta_data( self::META_NUMBER );
				$order->delete_meta_data( self::META_URL );
				$order->save_meta_data();
			}
			return;
		}

		$urlChanged = (string) $order->get_meta( self::META_URL, true ) !== $url;
		if ( $current === $number && ! $urlChanged ) {
			return;
		}
		$order->update_meta_data( self::META_NUMBER, $number );
		if ( '' !== $url ) {
			$order->update_meta_data( self::META_URL, $url );
		} else {
			$order->delete_meta_data( self::META_URL );
		}
		$order->save_meta_data();

		if ( $current !== $number ) {
			$label = AutoExportService::CARRIERS[ $service ] ?? '';
			$order->add_order_note( sprintf(
				/* translators: 1: служба доставки, 2: номер отслеживания */
				__( 'Номер отслеживания%1$s: %2$s', 'eshoplogisticru' ),
				'' !== $label ? ' (' . $label . ')' : '',
				$number
			) . ( '' !== $url ? "\n" . $url : '' ) );
		}
	}

	/**
	 * Номер отслеживания из меты строки доставки: сохранённый трек-код, иначе номер из ответа ТК.
	 */
	public static function numberFromShippingMethods( array $sm, $service = '' ) {
		if ( isset( $sm['tracking'] ) && is_scalar( $sm['tracking'] ) && '' !== trim( (string) $sm['tracking'] ) ) {
			return trim( (string) $sm['tracking'] );
		}
		$answer = $sm['answer'] ?? null;
		if ( ! is_array( $answer ) || ! isset( $answer['order']['id'] ) || '' === (string) $answer['order']['id'] ) {
			return '';
		}

		return trim( UnloadingOrder::extractTrackCode( UnloadingOrder::normalizeTracking( $answer, $service ), $service ) );
	}

	/** Ссылка на отслеживание из ответа ТК (answer.order.tracking), только http(s) */
	public static function urlFromShippingMethods( array $sm ) {
		$url = $sm['answer']['order']['tracking'] ?? '';
		$url = is_scalar( $url ) ? trim( (string) $url ) : '';

		return preg_match( '~^https?://~i', $url ) ? $url : '';
	}

	private static function showToCustomer( $order ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- prefixed wc_esl_
		return (bool) apply_filters( 'wc_esl_show_tracking_to_customer', true, $order );
	}

	/** @param \WC_Order $order */
	public function renderOrderDetails( $order ) {
		if ( ! $order instanceof \WC_Order || ! self::showToCustomer( $order ) ) {
			return;
		}
		$number = (string) $order->get_meta( self::META_NUMBER, true );
		if ( '' === $number ) {
			return;
		}
		$url = (string) $order->get_meta( self::META_URL, true );
		echo '<section class="woocommerce-order-esl-tracking"><h2 class="woocommerce-order-details__title">'
			. esc_html__( 'Отслеживание доставки', 'eshoplogisticru' ) . '</h2><p>'
			. esc_html__( 'Номер отслеживания:', 'eshoplogisticru' ) . ' <strong>' . esc_html( $number ) . '</strong>';
		if ( '' !== $url ) {
			echo ' &mdash; <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'отследить', 'eshoplogisticru' ) . '</a>';
		}
		echo '</p></section>';
	}

	/**
	 * @param \WC_Order $order
	 * @param bool      $sentToAdmin
	 * @param bool      $plainText
	 */
	public function renderEmail( $order, $sentToAdmin = false, $plainText = false, $email = null ) {
		if ( $sentToAdmin || ! $order instanceof \WC_Order || ! self::showToCustomer( $order ) ) {
			return;
		}
		$number = (string) $order->get_meta( self::META_NUMBER, true );
		if ( '' === $number ) {
			return;
		}
		$url = (string) $order->get_meta( self::META_URL, true );
		if ( $plainText ) {
			echo "\n" . esc_html__( 'Номер отслеживания:', 'eshoplogisticru' ) . ' ' . esc_html( $number ) . ( '' !== $url ? ' ' . esc_url_raw( $url ) : '' ) . "\n";
			return;
		}
		echo '<p>' . esc_html__( 'Номер отслеживания:', 'eshoplogisticru' ) . ' <strong>' . esc_html( $number ) . '</strong>';
		if ( '' !== $url ) {
			echo ' &mdash; <a href="' . esc_url( $url ) . '">' . esc_html__( 'отследить', 'eshoplogisticru' ) . '</a>';
		}
		echo '</p>';
	}
}
