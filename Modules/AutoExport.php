<?php

namespace eshoplogistic\WCEshopLogistic\Modules;

use eshoplogistic\WCEshopLogistic\Contracts\ModuleInterface;
use eshoplogistic\WCEshopLogistic\Services\AutoExportService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Автовыгрузка заказов в ТК: события заказа и задачи Action Scheduler (Services\AutoExportService).
 * Настройки и «Повторить» — Modules\Ajax, блок в заказе — UnloadingOrder::order_meta_box_start_button().
 */
class AutoExport implements ModuleInterface {

	public function init() {
		add_action( 'woocommerce_order_status_changed', array( AutoExportService::class, 'onStatusChanged' ), 20, 4 );
		add_action( 'woocommerce_payment_complete', array( AutoExportService::class, 'onPaymentComplete' ), 20, 1 );
		add_action( AutoExportService::HOOK_PROCESS, array( AutoExportService::class, 'process' ), 10, 1 );
		add_action( AutoExportService::HOOK_CHECK, array( AutoExportService::class, 'check' ), 10, 1 );
		add_action( AutoExportService::HOOK_SWEEP, array( AutoExportService::class, 'sweep' ), 10, 0 );
		// Обход по расписанию мог пропасть (очистка задач, выключение плагина) — проверка не чаще раза в час
		add_action( 'admin_init', array( $this, 'syncSchedule' ) );
	}

	public function syncSchedule() {
		if ( wp_doing_ajax() || get_transient( 'wc_esl_autoexport_schedule_checked' ) ) {
			return;
		}
		set_transient( 'wc_esl_autoexport_schedule_checked', 1, HOUR_IN_SECONDS );
		AutoExportService::syncSchedule();
	}
}
