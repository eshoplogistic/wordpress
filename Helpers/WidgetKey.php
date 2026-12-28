<?php

namespace eshoplogistic\WCEshopLogistic\Helpers;

use eshoplogistic\WCEshopLogistic\DB\OptionsRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ключ корзинного виджета: пустой или отклонённый API (порт Helpers\WidgetKey модуля Битрикс 4.1.43/4.1.45).
 *
 * При включённом корзинном виджете (wc_esl_shipping_frame_enable) без рабочего ключа покупатель
 * видел пункт «Калькулятор доставки ESL», который не мог посчитать доставку, и оформить заказ с ним
 * было нельзя. Поэтому в таком случае метод wc_esl_frame_mixed на чекауте недоступен
 * (FrameMixed::is_available()), остальные доставки сайта остаются.
 *
 * Отклонённый ключ узнаём по ответу widget/client, который виджет запрашивает через прокси плагина
 * (WidgetController, REST wc-esl/v2/widget-data), см. isRejectResponse(). Такой ответ только
 * запускает проверку сервером (confirmRejected): параметры запроса задаёт посетитель, и без проверки
 * любой мог бы скрыть доставку у всех покупателей запросом без ключа.
 * Отказ хранится в опции wc_esl_shipping_widget_key_rejected: {md5(ключ): время последнего отказа}.
 * - Доставка скрыта REJECT_TTL секунд с последнего отказа, потом пункт снова выводится и виджет
 *   ещё раз проверит ключ — так плагин сам заметит, что ключ снова рабочий. Удачный ответ снимает
 *   отметку сразу.
 * - Новый ключ в настройках — другой md5, отметка к нему не относится.
 * - Админка не проверяется.
 */
class WidgetKey {

	const OPTION_REJECTED = 'wc_esl_shipping_widget_key_rejected';
	const REJECT_TTL = 600;
	/** Проверка ключа сервером (confirmRejected) — не чаще раза в столько секунд на ключ */
	const VERIFY_INTERVAL = 60;
	/** Старые отметки (ключ давно сменили) удаляются при следующей записи */
	const KEEP_TTL = 2592000;

	/** @var array|null */
	private static $rejected = null;

	/**
	 * Ключ, с которым работает виджет на чекауте: ключ корзинного виджета, иначе общий ключ
	 * виджета (тот же порядок, что в AssetsLoader для config.widgetKey).
	 */
	public static function getKey(): string {
		$options = new OptionsRepository();
		$key     = trim( (string) $options->getOption( 'wc_esl_shipping_api_key_wcart' ) );
		if ( $key === '' ) {
			$key = trim( (string) $options->getOption( 'wc_esl_shipping_widget_key' ) );
		}

		return $key;
	}

	/** Ключ из запроса виджета: может приходить как "<ключ>:<суффикс>" */
	public static function normalize( $key ): string {
		return is_string( $key ) ? trim( explode( ':', $key )[0] ) : '';
	}

	public static function isFrameEnabled(): bool {
		return (bool) ( new OptionsRepository() )->getOption( 'wc_esl_shipping_frame_enable' );
	}

	/**
	 * Ответ API означает «ключ не принят»:
	 * - 422 и errors.key («Ключ отсутствует или указан не верно»);
	 * - 403 «Доступ запрещён» без данных.
	 * Другие 403 (например «Агент идентифицирован как бот») ключ не помечают.
	 */
	public static function isRejectResponse( $response ): bool {
		if ( ! is_array( $response ) ) {
			return false;
		}
		$status = (int) ( $response['http_status'] ?? 0 );
		if ( $status === 422 ) {
			return self::isKeyErrorResponse( $response );
		}

		return $status === 403 && empty( $response['data'] )
			&& mb_stripos( (string) ( $response['http_status_message'] ?? '' ), 'Доступ запрещ' ) !== false;
	}

	/** 422 и errors.key — API не знает такой ключ */
	public static function isKeyErrorResponse( $response ): bool {
		return is_array( $response ) && (int) ( $response['http_status'] ?? 0 ) === 422
			&& isset( $response['errors'] ) && is_array( $response['errors'] )
			&& array_key_exists( 'key', $response['errors'] );
	}

	/** Ответ API подтверждает, что ключ рабочий */
	public static function isAcceptResponse( $response ): bool {
		return is_array( $response ) && (int) ( $response['http_status'] ?? 0 ) === 200 && ! empty( $response['data'] );
	}

	/**
	 * Проверка ключа сервером после отказа API на запрос виджета: сервер сам отправляет widget/client
	 * только с ключом из настроек, и отметка ставится, только если API ответил 422 errors.key.
	 * Не чаще раза в VERIFY_INTERVAL секунд на ключ и не во время действующей отметки.
	 *
	 * @param string   $key   ключ из настроек
	 * @param callable $query function(string $key): ответ API widget/client (массив)
	 * @return bool true — ключ отклонён (отметка действует)
	 */
	public static function confirmRejected( string $key, callable $query ): bool {
		if ( $key === '' ) {
			return false;
		}
		if ( self::isBlocked( $key ) ) {
			return true;
		}
		$lock = 'wc_esl_widget_key_verify_' . md5( $key );
		if ( get_transient( $lock ) ) {
			return false;
		}
		set_transient( $lock, time(), self::VERIFY_INTERVAL );

		$response = $query( $key );
		if ( ! self::isKeyErrorResponse( $response ) ) {
			return false;
		}
		self::markRejected( $key, 'server' );

		return true;
	}

	/** Время последнего отказа API по ключу (0 — отказа не было) */
	public static function rejectedAt( string $key ): int {
		if ( $key === '' ) {
			return 0;
		}
		$map = self::load();

		return (int) ( $map[ md5( $key ) ] ?? 0 );
	}

	/** Доставка плагина сейчас скрыта из-за ключа */
	public static function isBlocked( string $key ): bool {
		if ( $key === '' ) {
			return true;
		}
		$at = self::rejectedAt( $key );

		return $at > 0 && time() - $at < self::REJECT_TTL;
	}

	/**
	 * Отметить отказ. Запись в БД и журнал — только при переходе «рабочий -> отклонён»
	 * (или когда прошлая отметка уже истекла), а не на каждый запрос.
	 */
	public static function markRejected( string $key, string $source = 'request' ): bool {
		if ( $key === '' || self::isBlocked( $key ) ) {
			return false;
		}
		$map              = self::load();
		$map[ md5( $key ) ] = time();
		self::save( $map );

		EslLogger::info( '[ESL WidgetKey] widget/client: key ***' . substr( $key, -4 ) . ' rejected by API, frame delivery is hidden at checkout for '
			. self::REJECT_TTL . ' s (checked by ' . ( $source === 'server' ? 'server' : 'request' ) . ')' );

		return true;
	}

	/** Снять отметку (API принял ключ) */
	public static function markAccepted( string $key ): void {
		$map = self::load();
		if ( $key === '' || ! isset( $map[ md5( $key ) ] ) ) {
			return;
		}
		unset( $map[ md5( $key ) ] );
		self::save( $map );
	}

	/**
	 * Доступен ли wc_esl_frame_mixed покупателю: при включённом виджете нужен рабочий ключ.
	 * В админке (не AJAX) не проверяется.
	 */
	public static function isFrameAvailable(): bool {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return true;
		}
		if ( ! self::isFrameEnabled() ) {
			return true;
		}

		return ! self::isBlocked( self::getKey() );
	}

	private static function load(): array {
		if ( self::$rejected === null ) {
			$map            = json_decode( (string) get_option( self::OPTION_REJECTED, '' ), true );
			self::$rejected = is_array( $map ) ? $map : array();
		}

		return self::$rejected;
	}

	private static function save( array $map ): void {
		$now            = time();
		$map            = array_filter(
			$map,
			function ( $at ) use ( $now ) {
				return is_numeric( $at ) && $now - (int) $at < self::KEEP_TTL;
			}
		);
		self::$rejected = $map;
		if ( $map ) {
			update_option( self::OPTION_REJECTED, wp_json_encode( $map ), false );
		} else {
			delete_option( self::OPTION_REJECTED );
		}
	}
}
