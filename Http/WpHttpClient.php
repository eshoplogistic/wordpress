<?php

namespace eshoplogistic\WCEshopLogistic\Http;

if ( ! defined('ABSPATH') ) {
    exit;
}

use eshoplogistic\WCEshopLogistic\Contracts\HttpClient;
use eshoplogistic\WCEshopLogistic\Exceptions\ApiServiceException;
use eshoplogistic\WCEshopLogistic\Helpers\EslLogger;

class WpHttpClient implements HttpClient
{
    /**
     * Сколько справочных запросов (всё, кроме заказов у ТК) подряд не дождались ответа по таймауту,
     * без единого ответа между ними. Живёт в пределах одного PHP-процесса (страница, AJAX чекаута,
     * запуск cron). Как Client::$timeoutStreak в модуле Битрикса 4.1.38.
     *
     * @var int
     */
    private static $timeoutStreak = 0;

    /** @var bool запись «API недоступен» в журнал - одна на процесс */
    private static $unavailableLogged = false;

    /** После стольких таймаутов подряд API считается недоступным до конца процесса */
    const UNAVAILABLE_AFTER_TIMEOUTS = 3;

    public function get( $url, $body = null, $headers = [] )
    {
        $response = wp_remote_get( $url, [
            'headers' => $headers,
            'timeout' => 30,
            'body' => $body
        ]);

        if ( 200 === wp_remote_retrieve_response_code( $response ) ) {
            return wp_remote_retrieve_body( $response );
        }

        return null;
    }

    /**
     * @param string $url
     * @param null $body
     * @param array $headers
     *
     * @return mixed
     *
     * @throws ApiServiceException
     */
	public function post( $url, $body = null, $headers = [] )
	{
		// Заказы у ТК (delivery/order: create/get/print/delete) - как раньше, без пропусков:
		// здесь надёжность важнее скорости страницы. Ниже - только справочные запросы.
		$isOrderRequest = substr( $url, -strlen( '/delivery/order' ) ) === '/delivery/order';
		$isOrderCreate = $isOrderRequest && is_array( $body ) && ($body['action'] ?? '') === 'create';

		// API не ответил несколько раз подряд - до конца процесса считаем его недоступным: расчёт
		// в корзине/чекауте идёт по каждой службе отдельно, и каждая ждала бы свой таймаут (10 служб -
		// больше минуты ожидания, а итог всё равно "не рассчитано"). Одна-две медленные ТК сюда не
		// приводят: любой ответ обнуляет счётчик. В сеть такой запрос не уходит.
		if ( ! $isOrderRequest && self::$timeoutStreak >= self::UNAVAILABLE_AFTER_TIMEOUTS ) {
			if ( ! self::$unavailableLogged ) {
				self::$unavailableLogged = true;
				EslLogger::info( 'ESL API недоступен: ' . self::$timeoutStreak . ' запроса подряд без ответа по таймауту, остальные справочные запросы этой страницы пропущены', array( 'url' => $url ) );
			}
			throw new ApiServiceException( esc_html__( 'Сервис eShopLogistic не отвечает', 'eshoplogisticru' ) );
		}

		$timeout = apply_filters( 'wc_esl_http_post_timeout', $isOrderCreate ? 30 : 10 );
		$startedAt = microtime( true );
		$response = wp_remote_post( $url, [
			'headers' => $headers,
			'timeout' => $timeout,
			'body' => $body
		]);

		if ( is_wp_error( $response ) ) {
			if($response->get_error_message() == 'cURL error 60: SSL certificate problem: certificate has expired'){
				return $this->alternativeCurlPost($url, $body);
			}
			// Таймаут - по коду cURL 28 или по времени (упал, проработав почти весь таймаут);
			// быстрый сбой (отказ соединения, DNS, SSL) таймаутом не считается.
			if ( ! $isOrderRequest ) {
				$message = (string) $response->get_error_message();
				$timedOut = stripos( $message, 'cURL error 28' ) !== false || stripos( $message, 'timed out' ) !== false
					|| ( microtime( true ) - $startedAt ) >= (float) $timeout - 0.5;
				if ( $timedOut ) {
					self::$timeoutStreak++;
				}
			}
			   throw new ApiServiceException( esc_html($response->get_error_message()) );
		}

		if ( ! $isOrderRequest ) {
			self::$timeoutStreak = 0;
		}

		return $response['body'];
	}

	/**
	 * Fallback method for SSL certificate errors when wp_remote_post() fails.
	 * Retries via the WP HTTP API with certificate verification disabled,
	 * instead of the default wp_remote_post() call in post() above.
	 */
	public function alternativeCurlPost( $url, $body = null ){
		$response = wp_remote_post( $url, [
			'timeout'   => 10,
			'sslverify' => false,
			'body'      => $body,
		] );

		if ( is_wp_error( $response ) ) {
			return null;
		}

		return wp_remote_retrieve_body( $response );
	}
}
