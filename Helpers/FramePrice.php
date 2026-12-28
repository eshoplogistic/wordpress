<?php

namespace eshoplogistic\WCEshopLogistic\Helpers;

use eshoplogistic\WCEshopLogistic\Api\EshopLogisticApi;
use eshoplogistic\WCEshopLogistic\Classes\Shipping\Base;
use eshoplogistic\WCEshopLogistic\DB\OptionsRepository;
use eshoplogistic\WCEshopLogistic\Http\Controllers\WidgetController;
use eshoplogistic\WCEshopLogistic\Http\WpHttpClient;
use eshoplogistic\WCEshopLogistic\Models\CheckoutOrderData;
use eshoplogistic\WCEshopLogistic\Services\SessionService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Серверная сверка цены доставки, выбранной в корзинном виджете (frame-режим).
 *
 * Цену службы в сессию (esl_shipping_frame) кладёт браузер (BlocksCheckoutHandler / Ajax), и
 * раньше она без проверки попадала в ставку и в заказ. Теперь цена не может быть ниже расчёта
 * сервера для той же службы, города и отправителя:
 *  - расчёт берётся из кэша ответа widget/calculation, который сам виджет получил через прокси
 *    плагина (Base::getFrameCalculationData()), а если кэша нет — сервер считает доставку сам
 *    (widget/calculation с товарами корзины), как Битрикс при сохранении заказа;
 *  - граница — цена выбранного тарифа (tariffCode), а если он не найден — самая низкая цена
 *    службы для выбранного типа доставки. Цена выше границы (доп. услуги виджета) не меняется;
 *  - если сервер посчитать не смог (нет ответа API), прежнее поведение сохраняется, в журнал
 *    пишется запись.
 */
class FramePrice {

	const RECALC_TTL = 600;

	/** @var string почему не удалось пересчитать (для журнала) */
	private static $reason = '';

	/**
	 * @param array        $shippingFrame выбор виджета из сессии (esl_shipping_frame)
	 * @param array|string $widgetCityEsl город покупателя из сессии (billing/shipping)
	 * @param mixed        $browserCost   цена из выбора виджета
	 * @return mixed цена без изменений либо цена сервера (float), если присланная ниже
	 */
	public static function trusted( $shippingFrame, $widgetCityEsl, $browserCost ) {
		if ( ! is_array( $shippingFrame ) || empty( $shippingFrame['key'] ) || ! is_numeric( $browserCost ) ) {
			return $browserCost;
		}
		$mode = (string) ( $shippingFrame['mode'] ?? '' );
		if ( ! in_array( $mode, array( 'door', 'terminal' ), true ) ) {
			return $browserCost;
		}
		if ( is_string( $widgetCityEsl ) ) {
			$widgetCityEsl = maybe_unserialize( $widgetCityEsl );
		}
		if ( ! is_array( $widgetCityEsl ) || empty( $widgetCityEsl['fias'] ) ) {
			$widgetCityEsl = self::sessionCity();
		}

		$source = 'cache';
		$calc   = Base::getFrameCalculationData( $shippingFrame, $widgetCityEsl );
		$floor  = $calc ? self::floor( $calc['data'], $mode, $shippingFrame ) : null;
		if ( null === $floor ) {
			$source = 'api';
			$data   = self::recalculate( $shippingFrame, $widgetCityEsl );
			$floor  = $data ? self::floor( $data, $mode, $shippingFrame ) : null;
		}
		if ( null === $floor ) {
			EslLogger::debug( 'FramePrice: нет расчёта сервера, цена из виджета без сверки', array( 'service' => $shippingFrame['key'], 'mode' => $mode, 'price' => $browserCost, 'cache' => (bool) $calc, 'reason' => self::$reason ) );
			return $browserCost;
		}
		if ( (float) $browserCost + 0.009 < $floor ) {
			EslLogger::info( 'FramePrice: цена доставки из браузера ниже расчёта сервера, применена цена сервера', array( 'service' => $shippingFrame['key'], 'mode' => $mode, 'tariff' => $shippingFrame['tariffCode'] ?? '', 'browser' => $browserCost, 'server' => $floor, 'source' => $source ) );
			return $floor;
		}

		return $browserCost;
	}

	/**
	 * Город покупателя с FIAS: из сессии (как OrderCreator: mode_shipping, затем shipping/billing),
	 * а если город в сессии не подтверждён - по названию города покупателя через поиск API,
	 * первый результат (как автоподбор города в checkout_frame_block.js).
	 *
	 * @return array|string
	 */
	public static function sessionCity() {
		try {
			$session = new SessionService();
			$mode    = $session->get( 'mode_shipping' ) ? $session->get( 'mode_shipping' ) : 'billing';
			foreach ( array_unique( array( $mode, 'shipping', 'billing' ) ) as $key ) {
				$city = $session->get( $key );
				if ( is_string( $city ) ) {
					$city = maybe_unserialize( $city );
				}
				if ( is_array( $city ) && ! empty( $city['fias'] ) ) {
					return $city;
				}
			}
		} catch ( \Exception $e ) {
			// Сессии нет - ищем по адресу покупателя.
		}

		if ( ! function_exists( 'WC' ) || ! WC()->customer ) {
			return '';
		}
		$customer = WC()->customer;
		$name     = trim( (string) ( $customer->get_shipping_city() ? $customer->get_shipping_city() : $customer->get_billing_city() ) );
		$country  = (string) ( $customer->get_shipping_country() ? $customer->get_shipping_country() : $customer->get_billing_country() );
		if ( mb_strlen( $name ) < 2 ) {
			return '';
		}
		$fias = self::searchFias( $name, $country ? $country : 'RU' );
		return '' !== $fias ? array( 'city' => $name, 'fias' => $fias ) : '';
	}

	private static function searchFias( string $name, string $country ): string {
		$cacheKey = 'wc_esl_city_fias_' . md5( $country . '|' . mb_strtolower( $name ) );
		$cached   = get_transient( $cacheKey );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}
		try {
			$result = ( new EshopLogisticApi( new WpHttpClient() ) )->search( $name, $country );
		} catch ( \Exception $e ) {
			return '';
		}
		if ( $result->hasErrors() || ! is_array( $result->data() ) ) {
			return '';
		}
		$items = array_values( array_filter( $result->data(), function ( $item ) {
			return is_array( $item ) && ! empty( $item['fias'] );
		} ) );
		if ( ! $items ) {
			return '';
		}
		$best = $items[0];
		foreach ( $items as $item ) {
			if ( mb_strtolower( (string) ( $item['city'] ?? $item['name'] ?? '' ) ) === mb_strtolower( $name ) ) {
				$best = $item;
				break;
			}
		}
		$fias = (string) $best['fias'];
		set_transient( $cacheKey, $fias, DAY_IN_SECONDS );
		return $fias;
	}

	/**
	 * Нижняя граница цены по расчёту: тариф с кодом из выбора, иначе самая низкая цена типа доставки.
	 */
	private static function floor( $data, string $mode, array $shippingFrame ): ?float {
		if ( ! is_array( $data ) ) {
			return null;
		}
		$candidates = array();
		if ( isset( $data['tariffs'][ $mode ] ) && is_array( $data['tariffs'][ $mode ] ) ) {
			$candidates = array_values( $data['tariffs'][ $mode ] );
		}
		$candidates[] = $data[ $mode ] ?? array();
		$terminals    = array();
		if ( 'terminal' === $mode && isset( $data['terminals'] ) && is_array( $data['terminals'] ) ) {
			$terminals = $data['terminals'];
		}

		$code    = trim( (string) ( $shippingFrame['tariffCode'] ?? '' ) );
		$codeHit = false;
		$all     = array();
		$matched = array();
		foreach ( $candidates as $candidate ) {
			$price = self::price( $candidate );
			if ( null === $price ) {
				continue;
			}
			$all[] = $price;
			if ( '' !== $code && (string) ( $candidate['tariff']['code'] ?? '' ) === $code ) {
				$codeHit   = true;
				$matched[] = $price;
			}
		}
		// Цена отдельного ПВЗ (если API её отдаёт) допустима при любом тарифе.
		foreach ( $terminals as $terminal ) {
			$price = self::price( $terminal );
			if ( null !== $price ) {
				$all[]     = $price;
				$matched[] = $price;
			}
		}

		$list = $codeHit ? $matched : $all;
		return $list ? (float) min( $list ) : null;
	}

	private static function price( $candidate ): ?float {
		if ( ! is_array( $candidate ) || ! isset( $candidate['price']['value'] ) || ! is_numeric( $candidate['price']['value'] ) ) {
			return null;
		}
		$price = (float) $candidate['price']['value'];
		return $price >= 0 ? $price : null;
	}

	/**
	 * Расчёт сервера, когда кэша ответа виджета нет: те же параметры, что виджет шлёт через прокси
	 * (ключ, город, служба, товары корзины, оплата, отправитель). Ответ кэшируется на 10 минут.
	 *
	 * @return array|null data ответа widget/calculation
	 */
	private static function recalculate( array $shippingFrame, $widgetCityEsl ): ?array {
		self::$reason = '';
		$to = is_array( $widgetCityEsl ) ? (string) ( $widgetCityEsl['fias'] ?? '' ) : '';
		if ( '' === $to ) {
			self::$reason = 'no_city';
			return null;
		}
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			self::$reason = 'no_cart';
			return null;
		}
		$options = new OptionsRepository();
		$key     = $options->getOption( 'wc_esl_shipping_api_key_wcart' );
		if ( empty( $key ) ) {
			$key = $options->getOption( 'wc_esl_shipping_widget_key' );
		}
		if ( empty( $key ) ) {
			self::$reason = 'no_key';
			return null;
		}
		$offers = self::offers();
		if ( ! $offers ) {
			self::$reason = 'no_offers';
			return null;
		}

		$params = array(
			'key'     => WidgetKey::signed( (string) $key ),
			'to'      => $to,
			'service' => (string) $shippingFrame['key'],
			'offers'  => wp_slash( wp_json_encode( $offers ) ),
			'payment' => self::payment( $options ),
		);
		$from   = (string) ( $shippingFrame['from'] ?? '' );
		if ( '' !== $from ) {
			if ( ! SenderCities::getByFias( $from ) ) {
				self::$reason = 'bad_from';
				return null;
			}
			$params['from'] = $from;
		}

		$cacheKey = 'wc_esl_frame_price_' . md5( wp_json_encode( $params ) );
		$result   = get_transient( $cacheKey );
		if ( ! is_array( $result ) ) {
			$result = ( new WidgetController() )->ApiQuery( 'widget/calculation', $params, '', false );
			if ( ! is_array( $result ) || 200 != ( $result['http_status'] ?? 0 ) || empty( $result['data'] ) || ! is_array( $result['data'] ) ) {
				self::$reason = 'api_' . ( is_array( $result ) ? ( $result['http_status'] ?? 'no_status' ) : 'no_response' );
				// Ключ из настроек отклонён API (403 «Доступ запрещён» / 422 errors.key) - как отказ на
				// запрос виджета: метод скрывается при следующем пересчёте ставок (Helpers\WidgetKey).
				if ( WidgetKey::isRejectResponse( $result ) ) {
					WidgetKey::markRejected( trim( (string) $key ), 'server' );
				}
				return null;
			}
			set_transient( $cacheKey, $result, self::RECALC_TTL );
		}

		return $result['data'];
	}

	/**
	 * Товары корзины в формате виджета (как GutenbergBlock / Checkout::infoCart()).
	 */
	private static function offers(): array {
		$data   = new CheckoutOrderData( WC()->cart->get_cart_contents() );
		$offers = array();
		foreach ( (array) $data->getItems() as $item ) {
			$offers[] = array(
				'article'    => $item->getArticle(),
				'name'       => $item->getName(),
				'count'      => $item->getQuantity(),
				'price'      => $item->getPrice(),
				'weight'     => $item->getWeight(),
				'dimensions' => $item->getDimensions(),
			);
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy hook name retained for backward compatibility.
		return (array) apply_filters( 'esl_offers_filter', $offers );
	}

	/**
	 * Способ оплаты для виджета - как mapPaymentToWidget() в checkout_frame_block.js.
	 */
	private static function payment( OptionsRepository $options ): string {
		$current = '';
		if ( WC()->session ) {
			$current = (string) WC()->session->get( 'chosen_payment_method' );
		}
		$map = $options->getOption( 'wc_esl_shipping_payment_methods' );
		if ( '' !== $current && is_array( $map ) ) {
			foreach ( $map as $gateway => $type ) {
				if ( strpos( (string) $gateway, $current ) !== false ) {
					return (string) $type;
				}
			}
		}
		return '' !== $current ? $current : 'card';
	}
}
