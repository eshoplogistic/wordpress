<?php

namespace eshoplogistic\WCEshopLogistic\Services;

use eshoplogistic\WCEshopLogistic\DB\OptionsRepository;
use eshoplogistic\WCEshopLogistic\Helpers\EslLogger;
use eshoplogistic\WCEshopLogistic\Helpers\ExportDataBuilder;
use eshoplogistic\WCEshopLogistic\Helpers\ExportValidator;
use eshoplogistic\WCEshopLogistic\Modules\UnloadingOrder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Автовыгрузка заказов в ТК (Настройки → «Выгрузка заказов» → «Автовыгрузка заказов»),
 * порт Agent\AutoExportHandler модуля Битрикс 4.1.34-4.1.38.
 *
 * - Смена статуса заказа (или оплата) только ставит заказ в очередь: в API оттуда не обращаемся,
 *   выгрузка ждёт ответа ТК до 30 с плюс опрос статуса, а сохранение заказа ждать не должно.
 * - Очередь — Action Scheduler WooCommerce (задача wc_esl_autoexport_process на заказ, с задержкой
 *   из настроек): он сам захватывает задачу одним исполнителем, повторяет запуск и ведёт журнал
 *   (Инструменты → Запланированные действия, группа wc-esl-autoexport). Своей таблицы нет: миграции
 *   плагина выполняются только при активации, а не при обновлении.
 * - Выгрузка — тем же UnloadingOrder::params_delivery_init(), что и форма, с данными формы по
 *   умолчанию (Helpers\ExportDataBuilder::toRequest()) после той же проверки полей
 *   (Helpers\ExportValidator) и проверок только для автовыгрузки.
 * - Состояние — в мете заказа (META): queued, processing, checking, done, error, skipped; там же
 *   текст ошибки и последние записи журнала. Ошибки и итог дублируются примечанием к заказу.
 * - Часть ТК (СДЭК) принимает заказ сразу («accepted»), а проверяет позже и может отклонить его
 *   через несколько минут. Такой заказ получает состояние checking: задача
 *   wc_esl_autoexport_check спрашивает статус у ТК через CHECK_DELAYS.
 * - Обход (wc_esl_autoexport_sweep, раз в INTERVAL) подбирает заказы в нужных статусах, которые
 *   событие пропустило (импорт, прямая запись в БД) — только изменённые после включения
 *   автовыгрузки, — и восстанавливает потерянные задачи очереди.
 *
 * Повтор без менеджера — только если заказ был занят другой выгрузкой. Нет ответа API или запуск
 * оборвался посреди запроса — заказ у ТК мог создаться, повтор создал бы дубль: такой заказ
 * получает ошибку «проверьте личный кабинет ТК».
 */
class AutoExportService {

	const GROUP        = 'wc-esl-autoexport';
	const HOOK_PROCESS = 'wc_esl_autoexport_process';
	const HOOK_CHECK   = 'wc_esl_autoexport_check';
	const HOOK_SWEEP   = 'wc_esl_autoexport_sweep';
	const META         = '_wc_esl_autoexport';
	/** Состояние отдельной метой — для выборки заказов по состоянию в SQL (META — сериализованный массив) */
	const META_STATE   = '_wc_esl_autoexport_state';

	const OPTION_ENABLED      = 'wc_esl_shipping_autoexport_enabled';
	const OPTION_ENABLED_AT   = 'wc_esl_shipping_autoexport_enabled_at';
	const OPTION_STATUSES     = 'wc_esl_shipping_autoexport_statuses';
	const OPTION_CARRIERS     = 'wc_esl_shipping_autoexport_carriers';
	const OPTION_ONLY_PAID    = 'wc_esl_shipping_autoexport_only_paid';
	const OPTION_DELAY        = 'wc_esl_shipping_autoexport_delay';
	const OPTION_ERROR_STATUS = 'wc_esl_shipping_autoexport_error_status';

	const STATE_QUEUED     = 'queued';
	const STATE_PROCESSING = 'processing';
	const STATE_CHECKING   = 'checking';
	const STATE_DONE       = 'done';
	const STATE_ERROR      = 'error';
	const STATE_SKIPPED    = 'skipped';

	/** Задержка перед выгрузкой, минут после перехода в статус: менеджер успевает вернуть статус,
	 * выгрузить вручную или поправить заказ — перед выгрузкой всё проверяется заново. */
	const DELAY_VALUES = array( 0, 5, 10, 15, 30, 60, 120 );
	/** Период обхода, секунд */
	const INTERVAL = 300;
	/** Сколько дней назад обход ищет заказы, пропущенные событием */
	const SWEEP_DAYS  = 3;
	const SWEEP_LIMIT = 200;
	/** Заказ занят другой выгрузкой: повтор через LOCK_RETRY_DELAY секунд, не больше раз */
	const LOCK_RETRY_DELAY = 300;
	const MAX_LOCK_RETRIES = 3;
	/** Через сколько секунд «processing» считается оборвавшимся запуском */
	const PROCESSING_TIMEOUT = 600;
	/** Проверка подтверждения ТК: через сколько секунд после выгрузки (первая) и после
	 * предыдущей проверки (следующие). Итого 10, 30 и 70 минут. */
	const CHECK_DELAYS = array( 600, 1200, 2400 );
	/** Статус API «заказ принят, ТК его ещё не проверила» */
	const STATUS_ACCEPTED = 'accepted';
	/** Сколько записей журнала хранить в заказе */
	const LOG_SIZE = 10;

	/** ТК, у которых есть выгрузка в плагине (форма views/unloading-form.php) */
	const CARRIERS = array(
		'sdek'     => 'СДЭК',
		'yandex'   => 'Яндекс Доставка',
		'fivepost' => '5POST',
		'delline'  => 'Деловые линии',
		'baikal'   => 'Байкал Сервис',
		'magnit'   => 'Магнит Пост',
		'kit'      => 'Кит',
		'postrf'   => 'Почта России',
		'dpd'      => 'DPD',
		'integral' => 'Интеграл',
		'pecom'    => 'ПЭК',
		'halva'    => 'Постаматы «Халва»',
	);

	/** @var bool идёт обработка: статус, который ставит сама автовыгрузка, не должен снова ставить заказ в очередь */
	private static $running = false;

	// ------------------------------------------------------------------ настройки

	public static function isEnabled() {
		return (string) get_option( self::OPTION_ENABLED, '0' ) === '1';
	}

	/** @return string[] статусы без префикса wc- */
	public static function getTriggerStatuses() {
		return array_values( array_filter( array_map( array( __CLASS__, 'normalizeStatus' ), (array) get_option( self::OPTION_STATUSES, array() ) ) ) );
	}

	/** @return string[] коды ТК; пусто — все ТК с выгрузкой */
	public static function getAllowedCarriers() {
		return array_values( array_intersect( array_map( 'strval', (array) get_option( self::OPTION_CARRIERS, array() ) ), array_keys( self::CARRIERS ) ) );
	}

	/** @return int секунд */
	public static function getDelaySeconds() {
		$minutes = (int) get_option( self::OPTION_DELAY, 0 );

		return in_array( $minutes, self::DELAY_VALUES, true ) ? $minutes * 60 : 0;
	}

	public static function isOnlyPaid() {
		return (string) get_option( self::OPTION_ONLY_PAID, '0' ) === '1';
	}

	/** @return string статус без wc- или '' */
	public static function getErrorStatus() {
		return self::normalizeStatus( (string) get_option( self::OPTION_ERROR_STATUS, '' ) );
	}

	/**
	 * Сохранение настроек (Ajax). Включение запоминает момент: обход берёт только заказы, изменённые
	 * после него, — включение не выгрузит разом старые заказы.
	 *
	 * @param array $data enabled, statuses[], carriers[], only_paid, delay, error_status
	 */
	public static function saveSettings( array $data ) {
		$wcStatuses = array_map( array( __CLASS__, 'normalizeStatus' ), array_keys( wc_get_order_statuses() ) );
		$enabled    = ! empty( $data['enabled'] ) && $data['enabled'] !== 'false' && $data['enabled'] !== '0';

		$statuses = array_values( array_intersect( array_map( array( __CLASS__, 'normalizeStatus' ), (array) ( $data['statuses'] ?? array() ) ), $wcStatuses ) );
		$carriers = array_values( array_intersect( array_map( 'strval', (array) ( $data['carriers'] ?? array() ) ), array_keys( self::CARRIERS ) ) );
		$delay    = (int) ( $data['delay'] ?? 0 );
		$error    = self::normalizeStatus( (string) ( $data['error_status'] ?? '' ) );

		$wasEnabled = self::isEnabled();
		update_option( self::OPTION_ENABLED, $enabled ? '1' : '0' );
		update_option( self::OPTION_STATUSES, $statuses );
		update_option( self::OPTION_CARRIERS, $carriers );
		update_option( self::OPTION_ONLY_PAID, ! empty( $data['only_paid'] ) && $data['only_paid'] !== 'false' && $data['only_paid'] !== '0' ? '1' : '0' );
		update_option( self::OPTION_DELAY, in_array( $delay, self::DELAY_VALUES, true ) ? (string) $delay : '0' );
		update_option( self::OPTION_ERROR_STATUS, in_array( $error, $wcStatuses, true ) ? $error : '' );
		if ( $enabled && ! $wasEnabled ) {
			update_option( self::OPTION_ENABLED_AT, (string) time() );
		}
		if ( ! $enabled ) {
			delete_option( self::OPTION_ENABLED_AT );
		}

		self::syncSchedule();
	}

	/** Обход по расписанию — пока автовыгрузка включена или заказы ждут подтверждения ТК */
	public static function syncSchedule() {
		if ( ! self::hasScheduler() ) {
			return;
		}
		$need = self::isEnabled() || self::hasChecks();
		$has  = as_next_scheduled_action( self::HOOK_SWEEP, array(), self::GROUP );
		if ( $need && ! $has ) {
			as_schedule_recurring_action( time() + 60, self::INTERVAL, self::HOOK_SWEEP, array(), self::GROUP );
		} elseif ( ! $need && $has ) {
			as_unschedule_all_actions( self::HOOK_SWEEP, array(), self::GROUP );
		}
	}

	// ------------------------------------------------------------------ события заказа

	/**
	 * woocommerce_order_status_changed: ставит заказ в очередь, если он перешёл в статус из настроек.
	 * Ничего не бросает — сохранение заказа важнее.
	 */
	public static function onStatusChanged( $orderId, $from, $to, $order = null ) {
		if ( self::$running || ! self::isEnabled() ) {
			return;
		}
		try {
			if ( in_array( self::normalizeStatus( (string) $to ), self::getTriggerStatuses(), true ) && self::hasEslShipping( $order ?: wc_get_order( $orderId ) ) ) {
				self::enqueue( (int) $orderId );
			}
		} catch ( \Throwable $e ) {
			EslLogger::info( '[ESL autoexport] onStatusChanged: ' . $e->getMessage() );
		}
	}

	/** woocommerce_payment_complete: «только оплаченные» — оплата в статусе из настроек */
	public static function onPaymentComplete( $orderId ) {
		if ( self::$running || ! self::isEnabled() ) {
			return;
		}
		try {
			$order = wc_get_order( $orderId );
			if ( $order && in_array( $order->get_status(), self::getTriggerStatuses(), true ) && self::hasEslShipping( $order ) ) {
				self::enqueue( (int) $orderId );
			}
		} catch ( \Throwable $e ) {
			EslLogger::info( '[ESL autoexport] onPaymentComplete: ' . $e->getMessage() );
		}
	}

	// ------------------------------------------------------------------ очередь

	/**
	 * Ставит заказ в очередь. Без $force — только новый, с ошибкой или пропущенный (смена статуса —
	 * сигнал попробовать снова); выгруженный, выгружаемый и ожидающий проверки не трогаем.
	 *
	 * @param int      $orderId
	 * @param bool     $force «Повторить» в заказе — без задержки, в том числе после done
	 * @param int|null $since когда заказ перешёл в статус (задержка считается от него); null — сейчас
	 * @return bool поставлен ли
	 */
	public static function enqueue( $orderId, $force = false, $since = null ) {
		$order = wc_get_order( $orderId );
		if ( ! $order || ! self::hasScheduler() ) {
			return false;
		}
		$row   = self::getState( $order );
		$state = $row['state'] ?? '';
		if ( $state !== '' && ! in_array( $state, array( self::STATE_ERROR, self::STATE_SKIPPED ), true )
			&& ! ( $force && $state === self::STATE_DONE ) ) {
			return false;
		}

		$at = $force ? time() : (int) ( $since ?? time() ) + self::getDelaySeconds();
		self::saveState(
			$order,
			array(
				'state'    => self::STATE_QUEUED,
				'attempts' => 0,
				'error'    => '',
				'carrier'  => self::orderCarrier( $order ),
				'next_at'  => $at,
			),
			$force ? __( 'Поставлен в очередь вручную', 'eshoplogisticru' ) : __( 'Поставлен в очередь', 'eshoplogisticru' )
		);
		self::schedule( self::HOOK_PROCESS, (int) $order->get_id(), $at );
		self::syncSchedule();

		return true;
	}

	/** Задача Action Scheduler: выгрузка одного заказа */
	public static function process( $orderId ) {
		$orderId = (int) $orderId;
		$order   = wc_get_order( $orderId );
		if ( ! $order || ( self::getState( $order )['state'] ?? '' ) !== self::STATE_QUEUED ) {
			return;
		}
		if ( ! self::lock( $orderId ) ) {
			self::retryLocked( $order );
			return;
		}

		self::$running = true;
		try {
			$attempts = (int) ( self::getState( $order )['attempts'] ?? 0 ) + 1;
			self::saveState( $order, array( 'state' => self::STATE_PROCESSING, 'attempts' => $attempts ) );
			try {
				list( $state, $error ) = self::export( $order );
			} catch ( \Throwable $e ) {
				list( $state, $error ) = array( self::STATE_ERROR, $e->getMessage() );
			}

			$order = wc_get_order( $orderId );
			if ( $state === self::STATE_QUEUED && $attempts >= self::MAX_LOCK_RETRIES ) {
				$state = self::STATE_ERROR;
			}
			$fields = array( 'state' => $state, 'error' => (string) $error );
			if ( $state === self::STATE_QUEUED ) {
				$fields['next_at'] = time() + self::LOCK_RETRY_DELAY;
			} elseif ( $state === self::STATE_CHECKING ) {
				$fields['checks']  = 0;
				$fields['next_at'] = time() + self::CHECK_DELAYS[0];
			}
			self::finish( $order, $fields );
			if ( $state === self::STATE_QUEUED ) {
				self::schedule( self::HOOK_PROCESS, $orderId, $fields['next_at'] );
			} elseif ( $state === self::STATE_CHECKING ) {
				self::schedule( self::HOOK_CHECK, $orderId, $fields['next_at'] );
				self::syncSchedule();
			}
		} finally {
			self::$running = false;
			self::unlock( $orderId );
		}
	}

	/** Задача Action Scheduler: проверка подтверждения ТК выгруженного заказа */
	public static function check( $orderId ) {
		$orderId = (int) $orderId;
		$order   = wc_get_order( $orderId );
		$row     = $order ? self::getState( $order ) : array();
		if ( ( $row['state'] ?? '' ) !== self::STATE_CHECKING || ! self::lock( $orderId ) ) {
			return;
		}

		self::$running = true;
		try {
			$attempt = (int) ( $row['checks'] ?? 0 ) + 1;
			try {
				list( $state, $error ) = self::checkAtCarrier( $order );
			} catch ( \Throwable $e ) {
				list( $state, $error ) = array( null, $e->getMessage() );
			}

			$order = wc_get_order( $orderId );
			if ( $state === null ) {
				if ( $attempt < count( self::CHECK_DELAYS ) ) {
					$next = time() + self::CHECK_DELAYS[ $attempt ];
					self::saveState( $order, array( 'checks' => $attempt, 'next_at' => $next ) );
					self::schedule( self::HOOK_CHECK, $orderId, $next );
					return;
				}
				$state = self::STATE_ERROR;
				$error = sprintf(
					/* translators: %d: число проверок */
					__( 'ТК не подтвердила заказ после %d проверок - проверьте его в личном кабинете ТК.', 'eshoplogisticru' ),
					count( self::CHECK_DELAYS )
				) . ( $error !== '' ? ' ' . sprintf( /* translators: %s: ответ ТК */ __( 'Последний ответ: %s', 'eshoplogisticru' ), $error ) : '' );
			}
			self::finish( $order, array( 'state' => $state, 'checks' => $attempt, 'error' => (string) $error ) );
		} finally {
			self::$running = false;
			self::unlock( $orderId );
			self::syncSchedule();
		}
	}

	/** Задача Action Scheduler: обход */
	public static function sweep() {
		self::$running = true;
		try {
			self::failStaleProcessing();
			self::restoreLostActions();
			if ( self::isEnabled() ) {
				self::enqueueMissed();
			}
		} catch ( \Throwable $e ) {
			EslLogger::info( '[ESL autoexport] sweep: ' . $e->getMessage() );
		} finally {
			self::$running = false;
		}
		self::syncSchedule();
	}

	/**
	 * @return array [состояние, причина]
	 */
	private static function export( \WC_Order $order ) {
		$orderId = (int) $order->get_id();
		if ( ! in_array( $order->get_status(), self::getTriggerStatuses(), true ) ) {
			return array( self::STATE_SKIPPED, __( 'Заказ больше не в статусе автовыгрузки', 'eshoplogisticru' ) );
		}
		if ( self::getUnloadedId( $order ) !== '' ) {
			return array( self::STATE_DONE, __( 'Заказ уже выгружен', 'eshoplogisticru' ) );
		}
		if ( self::isOnlyPaid() && ! $order->is_paid() ) {
			return array( self::STATE_SKIPPED, __( 'Заказ не оплачен', 'eshoplogisticru' ) );
		}

		$builder = ExportDataBuilder::create( $orderId );
		if ( ! $builder ) {
			return array( self::STATE_SKIPPED, __( 'Доставка заказа - не служба eShopLogistic', 'eshoplogisticru' ) );
		}
		$carrier = $builder->getCarrier();
		self::saveState( $order, array( 'carrier' => $carrier ) );
		$allowed = self::getAllowedCarriers();
		if ( ! isset( self::CARRIERS[ $carrier ] ) || ( $allowed && ! in_array( $carrier, $allowed, true ) ) ) {
			return array(
				self::STATE_SKIPPED,
				/* translators: %s: код ТК */
				sprintf( __( 'Служба %s не выгружается автоматически (настройки автовыгрузки)', 'eshoplogisticru' ), $carrier ),
			);
		}

		$errors = $builder->validateForAuto();
		if ( $errors ) {
			return array(
				self::STATE_ERROR,
				/* translators: %s: ошибки полей */
				sprintf( __( 'Не заполнены или неверны поля выгрузки: %s. Исправьте заказ или настройки и нажмите «Повторить».', 'eshoplogisticru' ), ExportValidator::formatErrors( $errors ) ),
			);
		}

		$unloading = new UnloadingOrder();
		$result    = $unloading->params_delivery_init( $builder->toRequest() );
		$order     = wc_get_order( $orderId );

		if ( is_object( $result ) && method_exists( $result, 'hasErrors' ) && ! $result->hasErrors() ) {
			// Успех без order.id: API ответил, но номера заявки нет и в заказ ничего не записано
			if ( self::getUnloadedId( $order ) === '' ) {
				return array( self::STATE_ERROR, __( 'ТК не вернула номер заявки. Проверьте личный кабинет ТК перед повторной выгрузкой.', 'eshoplogisticru' ) );
			}

			return array( self::needsCheck( $order ) ? self::STATE_CHECKING : self::STATE_DONE, '' );
		}

		// Ошибка выгрузки, но заявка в заказе есть (ПЭК: ID сохраняется до опроса) — заказ у ТК создан
		if ( self::getUnloadedId( $order ) !== '' ) {
			return array( self::needsCheck( $order ) ? self::STATE_CHECKING : self::STATE_DONE, '' );
		}

		$message = self::flattenErrors( self::resultErrors( $result ) );
		if ( $message === '' || stripos( $message, 'Empty or invalid' ) !== false ) {
			// Ответа нет — заказ у ТК мог создаться, повтор без проверки создал бы дубль
			return array( self::STATE_ERROR, __( 'Нет ответа API: заявка могла создаться - проверьте личный кабинет ТК перед повторной выгрузкой.', 'eshoplogisticru' ) );
		}

		/* translators: %s: ответ ТК */
		return array( self::STATE_ERROR, sprintf( __( 'ТК отклонила выгрузку: %s', 'eshoplogisticru' ), $message ) );
	}

	/**
	 * Проверка подтверждения ТК (action=get):
	 * - подтвердила (номер или статус, отличный от «accepted») — done, номер сохраняется в заказ;
	 * - отклонила с текстом ошибки — error, данные выгрузки в заказе сбрасываются: у ТК заказа нет,
	 *   после исправления его можно выгрузить снова;
	 * - ответ неясен — следующая проверка, после последней — error без сброса: заказ у ТК может быть.
	 *
	 * @return array [состояние или null — ответ неясен, текст]
	 */
	private static function checkAtCarrier( \WC_Order $order ) {
		$orderId = (int) $order->get_id();
		if ( self::getUnloadedId( $order ) === '' ) {
			return array( self::STATE_SKIPPED, __( 'Выгрузка удалена или сброшена менеджером - проверять нечего', 'eshoplogisticru' ) );
		}

		$unloading = new UnloadingOrder();
		$carrier   = self::orderCarrier( $order );
		$response  = $unloading->infoOrder( $orderId, $carrier );
		$response  = is_array( $response ) ? $response : array();
		$failed    = array_key_exists( 'success', $response ) && $response['success'] === false;
		$data      = $failed ? array() : $response;

		if ( ! $failed && ! self::needsCheckAnswer( $data ) && empty( $data['state']['errors'] ) && empty( $data['errors'] ) ) {
			$unloading->saveTrackingFromStatus( $orderId, $data );
			return array( self::STATE_DONE, '' );
		}

		$rootErrors = $failed ? ( $response['data']['errors'] ?? null ) : null;
		$status     = $failed ? (int) ( $response['data']['status'] ?? 0 ) : 0;
		$rejected   = ! empty( $data['state']['errors'] )
			|| ( $status === 422 && ! empty( $rootErrors ) && ! ( is_array( $rootErrors ) && isset( $rootErrors['credentials'] ) ) );
		$message    = self::flattenErrors( ! empty( $data['state']['errors'] ) ? $data['state']['errors'] : ( $rootErrors ?? ( $data['errors'] ?? '' ) ) );
		if ( $message === '' && $failed ) {
			$message = (string) ( $response['data']['messages'] ?? '' );
		}

		if ( $rejected ) {
			$unloading->clearLocalShipment( $orderId );
			/* translators: %s: ответ ТК */
			return array( self::STATE_ERROR, sprintf( __( 'ТК отклонила заказ после проверки: %s. Исправьте заказ и нажмите «Повторить».', 'eshoplogisticru' ), $message ) );
		}

		return array( null, $message );
	}

	/**
	 * Нужна ли проверка подтверждения после выгрузки:
	 * - ПЭК ждёт подтверждения заявки (pending_confirmation) — да;
	 * - номер у ТК уже есть (tracking — так его сохраняет params_delivery_init() — или state.number) или
	 *   статус не «accepted» — нет;
	 * - СДЭК без номера — да: принимает заказ сразу, номер присваивает и проверяет заказ позже, может отклонить.
	 * Остальные ТК без номера считаются выгруженными, как при ручной выгрузке: статус подтянет опрос статусов.
	 */
	private static function needsCheck( \WC_Order $order ) {
		$sm = self::shippingMethods( $order );
		if ( ! empty( $sm['pending_confirmation'] ) ) {
			return true;
		}
		if ( (string) ( $sm['tracking'] ?? '' ) !== '' ) {
			return false;
		}
		$answer = is_array( $sm['answer'] ?? null ) ? $sm['answer'] : array();
		if ( ! self::needsCheckAnswer( $answer ) || (string) ( $answer['state']['status']['code'] ?? '' ) !== '' ) {
			return false;
		}

		return self::orderCarrier( $order ) === 'sdek';
	}

	private static function needsCheckAnswer( array $answer ) {
		if ( (string) ( $answer['state']['number'] ?? '' ) !== '' ) {
			return false;
		}
		$code = (string) ( $answer['state']['status']['code'] ?? '' );

		return $code === '' || $code === self::STATUS_ACCEPTED;
	}

	/** Итог обработки: состояние, журнал, примечание к заказу, статус при ошибке */
	private static function finish( \WC_Order $order, array $fields ) {
		$state = $fields['state'];
		$error = (string) ( $fields['error'] ?? '' );
		$texts = array(
			self::STATE_DONE     => __( 'Заказ выгружен в ТК', 'eshoplogisticru' ),
			self::STATE_CHECKING => __( 'Заказ выгружен, ждём подтверждения ТК', 'eshoplogisticru' ),
			self::STATE_QUEUED   => __( 'Заказ занят другой выгрузкой, повтор позже', 'eshoplogisticru' ),
			self::STATE_SKIPPED  => __( 'Пропущен', 'eshoplogisticru' ),
			self::STATE_ERROR    => __( 'Ошибка', 'eshoplogisticru' ),
		);
		$text = ( $texts[ $state ] ?? $state ) . ( $error !== '' ? ': ' . $error : '' );
		self::saveState( $order, $fields, $text );

		if ( in_array( $state, array( self::STATE_DONE, self::STATE_ERROR, self::STATE_CHECKING ), true ) ) {
			/* translators: %s: итог автовыгрузки */
			$order->add_order_note( sprintf( __( 'eShopLogistic, автовыгрузка: %s', 'eshoplogisticru' ), $text ) );
		}
		$log = array( 'order_id' => $order->get_id(), 'state' => $state, 'error' => $error );
		if ( $state === self::STATE_ERROR ) {
			EslLogger::info( '[ESL autoexport] ' . $text, $log );
			self::setErrorStatus( $order );
		} else {
			EslLogger::debug( '[ESL autoexport] ' . $text, $log );
		}
	}

	/** Статус заказа при ошибке (если задан) — такие заказы видно в списке */
	private static function setErrorStatus( \WC_Order $order ) {
		$status = self::getErrorStatus();
		if ( $status === '' || $order->get_status() === $status ) {
			return;
		}
		$was           = self::$running;
		self::$running = true;
		try {
			$order->update_status( $status, __( 'eShopLogistic: ошибка автовыгрузки.', 'eshoplogisticru' ) );
		} catch ( \Throwable $e ) {
			EslLogger::info( '[ESL autoexport] setErrorStatus: ' . $e->getMessage() );
		} finally {
			self::$running = $was;
		}
	}

	/** Заказ занят другой выгрузкой (ручной или второй задачей) */
	private static function retryLocked( \WC_Order $order ) {
		$row      = self::getState( $order );
		$attempts = (int) ( $row['attempts'] ?? 0 ) + 1;
		if ( $attempts >= self::MAX_LOCK_RETRIES ) {
			self::finish( $order, array( 'state' => self::STATE_ERROR, 'attempts' => $attempts, 'error' => __( 'Заказ всё время занят другой выгрузкой', 'eshoplogisticru' ) ) );
			return;
		}
		$next = time() + self::LOCK_RETRY_DELAY;
		self::saveState( $order, array( 'attempts' => $attempts, 'next_at' => $next ) );
		self::schedule( self::HOOK_PROCESS, (int) $order->get_id(), $next );
	}

	/** Запуск оборвался посреди выгрузки (таймаут PHP, перезапуск): заказ у ТК мог создаться — сами не повторяем */
	private static function failStaleProcessing() {
		foreach ( self::ordersInState( array( self::STATE_PROCESSING ) ) as $order ) {
			$row = self::getState( $order );
			if ( (int) ( $row['updated_at'] ?? 0 ) > time() - self::PROCESSING_TIMEOUT ) {
				continue;
			}
			if ( self::getUnloadedId( $order ) !== '' ) {
				self::finish( $order, array( 'state' => self::STATE_DONE, 'error' => '' ) );
			} else {
				self::finish( $order, array( 'state' => self::STATE_ERROR, 'error' => __( 'Выгрузка прервалась посреди запроса: заявка могла создаться - проверьте личный кабинет ТК перед повторной выгрузкой.', 'eshoplogisticru' ) ) );
			}
		}
	}

	/** Заказы в очереди или на проверке без задачи (задачу удалили, плагин был выключен) */
	private static function restoreLostActions() {
		foreach ( self::ordersInState( array( self::STATE_QUEUED, self::STATE_CHECKING ) ) as $order ) {
			$row  = self::getState( $order );
			$hook = $row['state'] === self::STATE_QUEUED ? self::HOOK_PROCESS : self::HOOK_CHECK;
			if ( ! as_next_scheduled_action( $hook, array( (int) $order->get_id() ), self::GROUP ) ) {
				self::schedule( $hook, (int) $order->get_id(), max( time(), (int) ( $row['next_at'] ?? 0 ) ) );
			}
		}
	}

	/** Заказы в статусах автовыгрузки без состояния (событие не сработало), изменённые после включения */
	private static function enqueueMissed() {
		$statuses = self::getTriggerStatuses();
		if ( ! $statuses ) {
			return;
		}
		$enabledAt = (int) get_option( self::OPTION_ENABLED_AT, 0 );
		if ( $enabledAt <= 0 ) {
			$enabledAt = time();
			update_option( self::OPTION_ENABLED_AT, (string) $enabledAt );
		}
		$since = max( $enabledAt, time() - self::SWEEP_DAYS * DAY_IN_SECONDS );
		$ids   = wc_get_orders(
			array(
				'status'        => $statuses,
				'date_modified' => '>=' . $since,
				'limit'         => self::SWEEP_LIMIT,
				'orderby'       => 'ID',
				'order'         => 'DESC',
				'return'        => 'ids',
				'meta_query'    => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- ограничено статусом, датой и SWEEP_LIMIT
					array( 'key' => self::META, 'compare' => 'NOT EXISTS' ),
				),
			)
		);
		foreach ( (array) $ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order && self::hasEslShipping( $order ) ) {
				$modified = $order->get_date_modified();
				self::enqueue( (int) $id, false, $modified ? $modified->getTimestamp() : null );
			}
		}
	}

	// ------------------------------------------------------------------ состояние

	/** @return array state, attempts, checks, error, carrier, next_at, updated_at, log[] */
	public static function getState( $order ) {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order );
		$row   = $order ? $order->get_meta( self::META, true ) : array();

		return is_array( $row ) ? $row : array();
	}

	private static function saveState( \WC_Order $order, array $fields, $logText = '' ) {
		$row               = array_merge( self::getState( $order ), $fields );
		$row['updated_at'] = time();
		if ( $logText !== '' ) {
			$log         = isset( $row['log'] ) && is_array( $row['log'] ) ? $row['log'] : array();
			$log[]       = array( 'time' => time(), 'state' => (string) ( $row['state'] ?? '' ), 'text' => mb_substr( (string) $logText, 0, 1000 ) );
			$row['log']  = array_slice( $log, -self::LOG_SIZE );
		}
		$order->update_meta_data( self::META, $row );
		$order->update_meta_data( self::META_STATE, (string) ( $row['state'] ?? '' ) );
		// Только мета: save() заказа запустил бы хуки сохранения и смены статуса
		$order->save_meta_data();
	}

	/** Есть ли заказы на проверке подтверждения (обход нужен и после выключения автовыгрузки) */
	public static function hasChecks() {
		return (bool) self::ordersInState( array( self::STATE_CHECKING ), 1 );
	}

	/** @return \WC_Order[] */
	private static function ordersInState( array $states, $limit = 100 ) {
		$orders = wc_get_orders(
			array(
				'limit'      => $limit,
				'status'     => array_keys( wc_get_order_statuses() ),
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- служебная выборка очереди, с лимитом
					array( 'key' => self::META_STATE, 'value' => $states, 'compare' => 'IN' ),
				),
			)
		);
		// Повторная сверка с основной метой: META_STATE пишется вместе с ней, но заказ мог измениться между выборкой и чтением
		return array_values( array_filter( (array) $orders, function ( $order ) use ( $states ) {
			return in_array( self::getState( $order )['state'] ?? '', $states, true );
		} ) );
	}

	// ------------------------------------------------------------------ служебное

	public static function hasScheduler() {
		return function_exists( 'as_schedule_single_action' ) && function_exists( 'as_next_scheduled_action' );
	}

	private static function schedule( $hook, $orderId, $at ) {
		$args = array( (int) $orderId );
		as_unschedule_all_actions( $hook, $args, self::GROUP );
		as_schedule_single_action( max( time(), (int) $at ), $hook, $args, self::GROUP );
	}

	/** Блокировка заказа на время выгрузки: add_option атомарен (уникальный option_name) */
	private static function lock( $orderId ) {
		$key = 'wc_esl_autoexport_lock_' . (int) $orderId;
		if ( add_option( $key, (string) time(), '', 'no' ) ) {
			return true;
		}
		// Блокировка оборвавшегося запуска
		if ( (int) get_option( $key, 0 ) < time() - self::PROCESSING_TIMEOUT ) {
			delete_option( $key );
			return add_option( $key, (string) time(), '', 'no' );
		}

		return false;
	}

	private static function unlock( $orderId ) {
		delete_option( 'wc_esl_autoexport_lock_' . (int) $orderId );
	}

	/** Блокировка заказа для ручной выгрузки (Ajax::unloadingEnable): автовыгрузка того же заказа подождёт */
	public static function lockManual( $orderId ) {
		return self::lock( $orderId );
	}

	public static function unlockManual( $orderId ) {
		self::unlock( $orderId );
	}

	/** Доставка заказа — метод плагина, без запросов к API */
	public static function hasEslShipping( $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return false;
		}
		foreach ( $order->get_shipping_methods() as $item ) {
			if ( stripos( (string) $item->get_method_id(), WC_ESL_PREFIX ) !== false ) {
				return true;
			}
		}

		return false;
	}

	/** Код ТК по названию доставки, без запросов к API ('' — не служба плагина) */
	public static function orderCarrier( \WC_Order $order ) {
		$unloading = new UnloadingOrder();
		foreach ( $order->get_shipping_methods() as $item ) {
			if ( stripos( (string) $item->get_method_id(), WC_ESL_PREFIX ) === false ) {
				continue;
			}
			$name = $unloading->getMethodByName( $item->get_method_title() );
			if ( empty( $name['name'] ) ) {
				$name = $unloading->getMethodByName( $item->get_name() );
			}
			return mb_strtolower( (string) ( $name['name'] ?? '' ) );
		}

		return '';
	}

	/** esl_shipping_methods строки доставки */
	private static function shippingMethods( \WC_Order $order ) {
		foreach ( $order->get_shipping_methods() as $item ) {
			$raw = wc_get_order_item_meta( $item->get_id(), 'esl_shipping_methods', true );
			$sm  = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
			return is_array( $sm ) ? $sm : array();
		}

		return array();
	}

	/** Номер заявки у ТК, если заказ выгружен (как UnloadingOrder::getUnloadedCarrierOrderId) */
	private static function getUnloadedId( \WC_Order $order ) {
		$answer = self::shippingMethods( $order )['answer'] ?? null;
		if ( ! is_array( $answer ) || (string) ( $answer['order']['id'] ?? '' ) === '' ) {
			return '';
		}

		return (string) ( $answer['state']['number'] ?? $answer['order']['id'] );
	}

	private static function resultErrors( $result ) {
		if ( is_object( $result ) && property_exists( $result, 'errors' ) ) {
			return $result->errors;
		}
		if ( $result instanceof \JsonSerializable ) {
			$json = $result->jsonSerialize();
			return $json['data']['errors'] ?? ( $json['errors'] ?? '' );
		}

		return is_array( $result ) ? ( $result['errors'] ?? '' ) : '';
	}

	private static function flattenErrors( $errors ) {
		$flat = array();
		if ( is_array( $errors ) ) {
			array_walk_recursive(
				$errors,
				function ( $value ) use ( &$flat ) {
					$flat[] = (string) $value;
				}
			);
		} else {
			$flat[] = (string) $errors;
		}

		return mb_substr( implode( '; ', array_filter( $flat, 'strlen' ) ), 0, 1000 );
	}

	private static function normalizeStatus( $status ) {
		$status = (string) $status;

		return strpos( $status, 'wc-' ) === 0 ? substr( $status, 3 ) : $status;
	}
}
