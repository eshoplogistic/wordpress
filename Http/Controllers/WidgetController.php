<?php

namespace eshoplogistic\WCEshopLogistic\Http\Controllers;

use eshoplogistic\WCEshopLogistic\Helpers\SenderCities;
use eshoplogistic\WCEshopLogistic\Helpers\WidgetKey;

use eshoplogistic\WCEshopLogistic\Api\EshopLogisticApi;
use eshoplogistic\WCEshopLogistic\Contracts\ResponseInterface;
use eshoplogistic\WCEshopLogistic\DB\OptionsRepository;
use eshoplogistic\WCEshopLogistic\Http\Foundation\Controller;
use eshoplogistic\WCEshopLogistic\Http\WpHttpClient;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WidgetController extends Controller {

	// Срок жизни кэша ответов виджета, в т.ч. расчёта доставки, из которого при оформлении
	// заказа берётся тариф (Base::getFrameCalculationData()).
	const CACHE_TTL = HOUR_IN_SECONDS;

	public function process( \WP_REST_Request $request ): ResponseInterface {
		$out    = [];
		$method = $request->get_param( 'method' );

		// This endpoint proxies the eShopLogistic account API key to the external API on the
		// caller's behalf, so only the public "widget/*" methods used by the storefront widgets
		// may be called through it -- account/order-management methods must never be reachable
		// from an unauthenticated public endpoint.
		if ( ! empty( $method ) && strpos( trim( $method ), 'widget/' ) === 0 ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- public REST widget endpoint, no user session to tie a nonce to
			$query_data = $this->sanitizeQueryData( $_POST );
			unset( $query_data['method'] );
            if (isset($query_data['from'])) {
                $city = SenderCities::getByFias($query_data['from']);
                if ($city) $query_data['from'] = $city['fias'];
                else unset($query_data['from']);
            }
			$cache_key  = md5( $method . wp_json_encode( $query_data ) );
			$cache_data = get_transient( $cache_key );

			if ( ! empty( $cache_data ) ) {
				$out = $cache_data;
				if ( $method == 'widget/calculation' ) {
					$this->restoreCalculationCache( $query_data, $cache_data );
				}
			} else {
				$raw = ( $method == 'widget/send' ) ? $request->get_param( 'raw' ) : '';

				if ( $request = $this->ApiQuery( trim( $method ), $query_data, $raw ) ) {
					if ( ! empty( $request ) && $request['http_status'] == 200 ) {
						set_transient( $cache_key, $request, self::CACHE_TTL );
					}
					$out = $request;
				}

				if ( trim( $method ) === 'widget/client' && is_array( $out ) ) {
					$out = $this->checkWidgetKeyResponse( $out, $query_data );
				}
			}
		}

		return $this->json( $out );
	}

	/**
	 * Ответ widget/calculation кэшируется дважды: целиком по запросу (выше) и по ключу
	 * город+ключ+служба в ApiQuery() — последний читает Base::getFrameCalculationData().
	 * Второй transient ставится чуть раньше и истекает раньше, поэтому при попадании в первый
	 * кэш второй мог отсутствовать, и в заказ не сохранялся тариф. Восстанавливаем его.
	 */
	private function restoreCalculationCache( array $data, $result ) {
		if ( ! is_array( $result ) || ! isset( $result['debug'] ) ) {
			return;
		}

		$keyWidget = explode( ':', (string) ( $data['key'] ?? '' ) );
		$cacheJson = array(
			'city'    => $data['to'] ?? '',
			'key'     => $keyWidget[0],
			'service' => $data['service'] ?? '',
		);
		if (!empty($data['from'])) $cacheJson['from'] = $data['from'];
		$cache_key = md5( 'widget/calculation' . json_encode( $cacheJson ) );
		// Всегда последний запрошенный виджетом расчёт: по этому кэшу сверяется цена доставки
		// (Helpers\FramePrice), а после возврата к прежней корзине он мог остаться от другой.
		set_transient( $cache_key, $result, self::CACHE_TTL );
	}

	/**
	 * Sanitizes the raw $_POST payload before it's forwarded to the external API.
	 *
	 * The 'offers' field is left untouched -- ApiQuery() below still expects it
	 * slashed (it stripslashes() + json_decode()s it itself), so unslashing or
	 * sanitizing it here would corrupt the JSON payload.
	 */
	private function sanitizeQueryData( array $data ): array {
		$sanitized = [];

		foreach ( $data as $key => $value ) {
			$key = sanitize_key( $key );

			if ( 'offers' === $key ) {
				$sanitized[ $key ] = $value;
			} elseif ( is_array( $value ) ) {
				$sanitized[ $key ] = $this->sanitizeQueryData( $value );
			} else {
				$sanitized[ $key ] = is_string( $value ) ? sanitize_text_field( wp_unslash( $value ) ) : $value;
			}
		}

		return $sanitized;
	}

	/**
	 * Ключ корзинного виджета отклонён API — запоминаем (wc_esl_frame_mixed скрывается на чекауте,
	 * см. Helpers\WidgetKey) и сообщаем скрипту чекаута (esl_widget_key_rejected), чтобы он один раз
	 * обновил ставки и пункт пропал без перезагрузки страницы. Ответу на запрос с параметрами
	 * посетителя не доверяем: отказ только запускает проверку сервером с ключом из настроек.
	 *
	 * @param array $out        ответ API на widget/client
	 * @param array $query_data параметры запроса виджета
	 * @return array
	 */
	private function checkWidgetKeyResponse( array $out, array $query_data ): array {
		if ( ! WidgetKey::isFrameEnabled() ) {
			return $out;
		}
		$widgetKey = WidgetKey::getKey();
		if ( WidgetKey::isRejectResponse( $out ) ) {
			$confirmed = WidgetKey::confirmRejected(
				$widgetKey,
				function ( $key ) {
					return $this->ApiQuery( 'widget/client', array( 'key' => $key ) );
				}
			);
			if ( $confirmed ) {
				$out['esl_widget_key_rejected'] = true;
			}
		} elseif ( WidgetKey::isAcceptResponse( $out ) && WidgetKey::normalize( $query_data['key'] ?? '' ) === $widgetKey ) {
			WidgetKey::markAccepted( $widgetKey );
		}

		return $out;
	}

	public function ApiQuery( string $method, array $data = [], string $raw = '', bool $cacheCalculation = true ) {
		$optionsRepository = new OptionsRepository();
		$eshopLogisticApi  = new EshopLogisticApi( new WpHttpClient() );

		$calculation = false;

		$apiKey = $optionsRepository->getOption( 'wc_esl_shipping_api_key' );
		if ( empty( $apiKey ) ) {
			return [];
		}

		$apiUrl = $eshopLogisticApi->getApiUrl();
		if ( empty( $apiUrl ) ) {
			return [];
		}


		$lc = substr( $apiUrl, - 1 );
		if ( $lc != '/' ) {
			$apiUrl .= '/';
		}

		$userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/96.0.4664.110 Safari/537.36';
		$requestArgs = [ 'timeout' => 10 ];

		if ( preg_match( '/widget/', $method ) ) {
			# заказ из виджета отправляется в raw
			if ( $method == 'widget/send' ) {
				$requestArgs['body']    = $raw;
				$requestArgs['headers'] = [
					'User-Agent'   => $userAgent,
					'Content-Type' => 'application/json',
				];
			} elseif ( $method == 'widget/calculation' ) {
				$encoded        = json_decode( stripslashes( $data['offers'] ) );
				$data['offers'] = json_encode( $encoded );
				$data['debug']  = 1;
				$calculation    = true;
				$requestArgs['body']    = $data;
				$requestArgs['headers'] = [ 'User-Agent' => $userAgent ];
			} else {
				$requestArgs['body']    = $data;
				$requestArgs['headers'] = [ 'User-Agent' => $userAgent ];
			}
		} else {
			# выгрузка заказа в raw
			if ( $method == 'delivery/order' ) {
				$requestArgs['body']    = json_encode( array_merge( $data, [ 'key' => $apiKey ] ) );
				$requestArgs['headers'] = [ 'Content-Type' => 'application/json' ];
			} else {
				$requestArgs['body'] = array_merge( $data, [ 'key' => $apiKey ] );
			}
		}

		$response = wp_remote_post( $apiUrl . $method, $requestArgs );
		$result   = is_wp_error( $response ) ? '' : wp_remote_retrieve_body( $response );

		if ( $result = json_decode( $result, 1 ) ) {
			if ( is_array( $result ) ) {

                if ( $cacheCalculation && $calculation && isset( $result['debug'] ) ) {
					if(isset($result['data']['terminal']['price']['value']) && !is_int($result['data']['terminal']['price']['value'])){
						$result['data']['terminal']['price']['value'] = (int)$result['data']['terminal']['price']['value'];
					}
					if(isset($result['data']['door']['price']['value']) && !is_int($result['data']['door']['price']['value'])){
						$result['data']['door']['price']['value'] = (int)$result['data']['door']['price']['value'];
					}
					$keyWidget = explode( ':', $data['key'] );
					$cacheJson = array(
						'city' => $data['to'],
						'key'  => $keyWidget[0],
						'service' => $data['service']
					);
					if (!empty($data['from'])) $cacheJson['from'] = $data['from'];
					$cache_key = md5( $method . json_encode( $cacheJson ) );
					set_transient( $cache_key, $result, self::CACHE_TTL );
				}

				return $result;
			}
		}

		return false;
	}

}

