<?php

namespace eshoplogistic\WCEshopLogistic\Modules;

use eshoplogistic\WCEshopLogistic\Helpers\SenderCities;

use eshoplogistic\WCEshopLogistic\Classes\Shipping\ExportFileds;
use eshoplogistic\WCEshopLogistic\Contracts\ModuleInterface;
use eshoplogistic\WCEshopLogistic\Helpers\EslLogger;
use eshoplogistic\WCEshopLogistic\Helpers\ShippingHelper;
use eshoplogistic\WCEshopLogistic\Http\Controllers\OptionsController;
use eshoplogistic\WCEshopLogistic\Http\Controllers\SessionController;
use eshoplogistic\WCEshopLogistic\Http\Request;
use eshoplogistic\WCEshopLogistic\Api\EshopLogisticApi;
use eshoplogistic\WCEshopLogistic\Http\WpHttpClient;
use eshoplogistic\WCEshopLogistic\DB\OptionsRepository;
use eshoplogistic\WCEshopLogistic\Services\SessionService;
use eshoplogistic\WCEshopLogistic\Services\AutoExportService;

if (! defined('ABSPATH')) {
	exit;
}

class Ajax implements ModuleInterface
{
	private $errorString = '';

	public function init()
	{
		if (wp_doing_ajax()) {
			$this->initRoutes();
			$this->initAdminRoutes();
		}
	}

	public function initRoutes()
	{
		add_action('wp_ajax_nopriv_wc_esl_set_sender_city', [$this, 'setSenderCity']);
		add_action('wp_ajax_wc_esl_set_sender_city', [$this, 'setSenderCity']);
		add_action('wp_ajax_nopriv_wc_esl_search_cities', [$this, 'searchCities']);
		add_action('wp_ajax_wc_esl_search_cities', [$this, 'searchCities']);

		add_action('wp_ajax_nopriv_wc_esl_update_shipping_address', [$this, 'updateShippingAddress']);
		add_action('wp_ajax_wc_esl_update_shipping_address', [$this, 'updateShippingAddress']);

		add_action('wp_ajax_nopriv_wc_esl_set_terminal_address', [$this, 'setTerminalAddress']);
		add_action('wp_ajax_wc_esl_set_terminal_address', [$this, 'setTerminalAddress']);

		add_action('wp_ajax_nopriv_wc_esl_reset_shipping_address', [$this, 'resetShippingAddress']);
		add_action('wp_ajax_wc_esl_reset_shipping_address', [$this, 'resetShippingAddress']);


		add_action('wp_ajax_nopriv_wc_esl_set_terminal_filter', [$this, 'setTerminalFilter']);
		add_action('wp_ajax_wc_esl_set_terminal_filter', [$this, 'setTerminalFilter']);

		add_action('wp_ajax_nopriv_wc_esl_update_shipping', [$this, 'updateShipping']);
		add_action('wp_ajax_wc_esl_update_shipping', [$this, 'updateShipping']);

		add_action('wp_ajax_nopriv_wc_esl_get_shipping_data', [$this, 'getShippingData']);
		add_action('wp_ajax_wc_esl_get_shipping_data', [$this, 'getShippingData']);

		add_action('wp_ajax_nopriv_wc_esl_get_terminals', [$this, 'getTerminals']);
		add_action('wp_ajax_wc_esl_get_terminals', [$this, 'getTerminals']);
	}

	public function initAdminRoutes()
	{
		add_action('wp_ajax_wc_esl_save_sender_cities', [$this, 'saveSenderCities']);
		add_action('wp_ajax_wc_esl_shipping_change_enable_plugin', [$this, 'changeEnablePlugin']);
		add_action('wp_ajax_wc_esl_shipping_change_enable_plugin_price_shipping', [$this, 'changeEnablePluginPriceShipping']);
		add_action('wp_ajax_wc_esl_shipping_change_enable_plugin_log', [$this, 'changeEnablePluginLog']);
		add_action('wp_ajax_wc_esl_shipping_change_uninstall_delete_data', [$this, 'changeUninstallDeleteData']);
		add_action('wp_ajax_wc_esl_shipping_save_api_key', [$this, 'saveApiKey']);
		add_action('wp_ajax_wc_esl_shipping_save_api_key_wcart', [$this, 'saveApiKeyWCart']);
		add_action('wp_ajax_wc_esl_shipping_save_api_key_ya', [$this, 'saveApiKeyYa']);
		add_action('wp_ajax_wc_esl_shipping_save_widget_secret_code', [$this, 'saveWidgetSecretCode']);
		add_action('wp_ajax_wc_esl_shipping_save_widget_key', [$this, 'saveWidgetKey']);
		add_action('wp_ajax_wc_esl_shipping_save_widget_but', [$this, 'saveWidgetBut']);
		add_action('wp_ajax_wc_esl_update_cache', [$this, 'updateCache']);
		add_action('wp_ajax_wc_esl_save_payment_method', [$this, 'savePaymentMethod']);
		add_action('wp_ajax_wc_esl_shipping_change_dimension_measurement', [$this, 'changeDimensionMeasurement']);
		add_action('wp_ajax_wc_esl_shipping_save_add_form', [$this, 'saveAddForm']);
		add_action('wp_ajax_wc_esl_shipping_save_export_form', [$this, 'saveExportForm']);
		add_action('wp_ajax_wc_esl_shipping_change_enable_frame', [$this, 'changeEnableFrame']);
		add_action('wp_ajax_wc_esl_shipping_unloading_enable', [$this, 'unloadingEnable']);
		add_action('wp_ajax_wc_esl_shipping_unloading_info', [$this, 'unloadingInfo']);
		add_action('wp_ajax_wc_esl_shipping_save_status_form', [$this, 'unloadingStatus']);
		add_action('wp_ajax_wc_esl_shipping_unloading_status_update', [$this, 'unloadingStatusUpdate']);
		add_action('wp_ajax_wc_esl_shipping_unloading_delete', [$this, 'unloadingDelete']);
		add_action('wp_ajax_wc_esl_shipping_unloading_print', [$this, 'unloadingPrint']);
		add_action('wp_ajax_wc_esl_shipping_get_add_field', [$this, 'getAddField']);
		add_action('wp_ajax_wc_esl_shipping_save_add_field', [$this, 'saveAddField']);
		add_action('wp_ajax_wc_esl_shipping_get_export_fields', [$this, 'getExportExtraFields']);
		add_action('wp_ajax_wc_esl_shipping_search_terminal', [$this, 'searchTerminalAdmin']);
		add_action('wp_ajax_wc_esl_shipping_search_freight', [$this, 'searchFreightAdmin']);
		add_action('wp_ajax_wc_esl_shipping_save_autoexport', [$this, 'saveAutoExport']);
		add_action('wp_ajax_wc_esl_shipping_autoexport_retry', [$this, 'autoExportRetry']);
	}

	public function changeEnablePlugin()
	{		
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		$status = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : null;

		$options = [];

		$options['data']['wc_esl_shipping'] = array(
			'plugin_enable' => $status === 'true' ? 1 : 0
		);

		$request = new Request($options);

		$optionsController = new OptionsController();
		$response = $optionsController->save($request);

		$response->send();
	}

	public function changeEnablePluginPriceShipping()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		$status = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : null;

		$options = [];

		$options['data']['wc_esl_shipping'] = array(
			'plugin_enable_price_shipping' => $status === 'true' ? 1 : 0
		);

		$request = new Request($options);

		$optionsController = new OptionsController();
		$response = $optionsController->save($request);

		$response->send();
	}

	/**
	 * «Удалять данные при удалении плагина» (см. uninstall.php).
	 */
	public function changeUninstallDeleteData()
	{
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		$status = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : null;

		$options = [];
		$options['data']['wc_esl_shipping'] = array(
			'uninstall_delete_data' => $status === 'true' ? 1 : 0
		);

		$optionsController = new OptionsController();
		$response = $optionsController->save(new Request($options));

		$response->send();
	}

	public function changeEnablePluginLog()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		$status = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : null;

		$options = [];

		$options['data']['wc_esl_shipping'] = array(
			'plugin_enable_log' => $status === 'true' ? 1 : 0
		);

		$request = new Request($options);

		$optionsController = new OptionsController();
		$response = $optionsController->save($request);

		$response->send();
	}

	public function saveApiKey()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		$api_key = !empty($_POST['api_key']) ? sanitize_text_field(wp_unslash($_POST['api_key'])) : '';

		$optionsController = new OptionsController();
		$response = $optionsController->saveApiKey($api_key);

		$response->send();
	}

	public function saveApiKeyWCart()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		$api_key = !empty($_POST['api_key']) ? sanitize_text_field(wp_unslash($_POST['api_key'])) : '';

		$optionsController = new OptionsController();
		$response = $optionsController->saveApiKeyWCart($api_key);

		$response->send();
	}


	public function saveApiKeyYa()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		$api_key_ya = !empty($_POST['api_key_ya']) ? sanitize_text_field(wp_unslash($_POST['api_key_ya'])) : '';

		$optionsController = new OptionsController();
		$response = $optionsController->saveApiKeyYa($api_key_ya);

		$response->send();
	}

	public function saveWidgetSecretCode()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		$secretCode = !empty($_POST['secret_code']) ? sanitize_text_field(wp_unslash($_POST['secret_code'])) : '';

		$optionsController = new OptionsController();
		$response = $optionsController->saveWidgetSecretCode($secretCode);

		$response->send();
	}

	public function saveWidgetKey()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		$widgetKey = !empty($_POST['widget_key']) ? sanitize_text_field(wp_unslash($_POST['widget_key'])) : '';

		$optionsController = new OptionsController();
		$response = $optionsController->saveWidgetKey($widgetKey);

		$response->send();
	}

	public function saveWidgetBut()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		$widgetBut = !empty($_POST['widget_but']) ? sanitize_text_field(wp_unslash($_POST['widget_but'])) : 'Рассчитать доставку';

		$optionsController = new OptionsController();
		$response = $optionsController->saveWidgetBut($widgetBut);

		$response->send();
	}

	public function saveAddForm()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		// Decode before sanitizing: repeated unslashing breaks quotes inside JSON values.
		$addFrom = isset($_POST['add_form']) && is_string($_POST['add_form'])
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Decoded fields sanitized below
			? json_decode(wp_unslash($_POST['add_form']), true)
			: null;
		if (!is_array($addFrom) || empty($addFrom)) {
			$this->jsonErrorAddForm();
			return;
		}
		foreach ($addFrom as $value) {
			if (!is_array($value) || !isset($value['name'], $value['value'])
				|| !is_string($value['name']) || !is_string($value['value'])) {
				$this->jsonErrorAddForm();
				return;
			}
		}
		$addFrom = $this->sanitize_array($addFrom);
		$result = array();

		foreach ($addFrom as $value) {
			if (isset($result[$value['name']])) {
				if (is_array($result[$value['name']])) {
					$result[$value['name']][] = $value['value'];
				} else {
					$result[$value['name']] = array($result[$value['name']], $value['value']);
				}
			} elseif (isset($value['name'])) {
				$result[$value['name']] = $value['value'];
			}
		}

		$optionsController = new OptionsController();
		$response = $optionsController->saveAddForm($result);

		$response->send();
	}

	private function jsonErrorAddForm()
	{
		$optionsController = new OptionsController();
		$optionsController->json([
			'status' => 'error',
			'msg' => __('Ошибка сохранения настроек', 'eshoplogisticru'),
		])->send();
	}

	public function saveExportForm()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Values are sanitized after decoding JSON.
		$exportForm = isset($_POST['export_form']) && is_string($_POST['export_form']) ? json_decode(wp_unslash($_POST['export_form']), true) : null;
		$result = array();

		foreach ((array) $exportForm as $field) {
			if (!isset($field['name'], $field['value']) || !is_string($field['name']) || !is_string($field['value'])) {
				continue;
			}
			$name = sanitize_key($field['name']);
			$result[$name] = sanitize_textarea_field($field['value']);
		}

		$optionsController = new OptionsController();
		$response = $optionsController->saveExportForm($result);

		$response->send();
	}

	/** Настройки автовыгрузки (Настройки -> «Выгрузка заказов» -> «Автовыгрузка заказов») */
	public function saveAutoExport()
	{
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Decoded and sanitized below; saveSettings() keeps only known statuses/carriers.
		$settings = isset($_POST['settings']) && is_string($_POST['settings']) ? json_decode(wp_unslash($_POST['settings']), true) : null;
		$settings = is_array($settings) ? $this->sanitize_array($settings) : array();
		AutoExportService::saveSettings($settings);

		$message = __('Настройки автовыгрузки сохранены', 'eshoplogisticru');
		if (AutoExportService::isEnabled() && !AutoExportService::getTriggerStatuses()) {
			$message .= '. ' . __('Выберите статусы заказа - без них автовыгрузка не запустится.', 'eshoplogisticru');
		}
		if (AutoExportService::isEnabled() && !AutoExportService::hasScheduler()) {
			wp_send_json(['status' => 'error', 'msg' => __('Нет планировщика задач WooCommerce (Action Scheduler) - автовыгрузка работать не будет.', 'eshoplogisticru')]);
		}
		wp_send_json(['status' => 'success', 'msg' => $message]);
	}

	/** «Повторить» автовыгрузку заказа (блок «Автовыгрузка» в заказе) */
	public function autoExportRetry()
	{
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		$orderId = isset($_POST['order_id']) ? absint(wp_unslash($_POST['order_id'])) : 0;
		if ($orderId && AutoExportService::enqueue($orderId, true)) {
			wp_send_json(['success' => true, 'msg' => __('Заказ поставлен в очередь автовыгрузки', 'eshoplogisticru')]);
		}
		wp_send_json(['success' => 'error', 'msg' => __('Заказ уже в очереди, выгружается или ждёт подтверждения ТК', 'eshoplogisticru')]);
	}

	public function saveAddField()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via sanitize_array method
		$addField = !empty($_POST['result']) ? $this->sanitize_array(wp_unslash($_POST['result'])) : [];
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via sanitize_array method
		$type = !empty($_POST['type']) ? $this->sanitize_array(wp_unslash($_POST['type'])) : [];
		$addField = stripslashes(html_entity_decode($addField));
		$addField = json_decode($addField, true);

		$optionsRepository = new OptionsRepository();
		$result = $optionsRepository->getOption('wc_esl_shipping_add_field_form');

		$result[$type] = [];
		foreach ($addField as $value) {
			if (isset($value['name']))
				$result[$type][$value['name']] = $value['value'];
		}

		$optionsController = new OptionsController();
		$response = $optionsController->saveAddFieldForm($result);

		$response->send();
	}


    public function setSenderCity()
    {
        check_ajax_referer('wc-esl-shipping', 'nonce');
        $fias = isset($_POST['fias']) && is_string($_POST['fias']) ? sanitize_text_field(wp_unslash($_POST['fias'])) : '';
        if ($fias !== '' && !SenderCities::getByFias($fias)) {
            wp_send_json_error('Город отправки не найден', 400);
            return;
        }
        $session = new SessionService();
        $session->set('sender_fias', $fias);
        $session->set('esl_shipping_frame', '');
        $session->set('esl_frame_calculation', []);
        $session->drop('shipping_methods');
        $session->drop('terminal_location');
        if (WC()->session) {
            foreach (array_keys(WC()->session->get_session_data()) as $key) {
                if (strpos($key, 'shipping_for_package_') === 0) WC()->session->__unset($key);
            }
        }
        wp_send_json_success();
    }

    public function saveSenderCities()
    {
        check_ajax_referer('wc-esl-shipping', 'nonce');
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error('Недостаточно прав', 403);
            return;
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized field by field in SenderCities::sanitize()
        $raw = isset($_POST['cities']) ? wp_unslash($_POST['cities']) : [];
        $cities = SenderCities::sanitize($raw);
        (new OptionsRepository())->save(['wc_esl_shipping' => ['sender_cities' => $cities]]);
        wp_send_json_success($cities);
    }

	public function searchCities()
	{
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public AJAX endpoint, sanitized via sanitize_text_field
		$target = isset($_POST['target']) ? sanitize_text_field(wp_unslash($_POST['target'])) : '';
		$target = trim($target);
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public AJAX endpoint, sanitized via sanitize_text_field
		$currentCountry = isset($_POST['currentCountry']) ? sanitize_text_field(wp_unslash($_POST['currentCountry'])) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public AJAX endpoint, sanitized via sanitize_text_field
		$typeFilter = isset($_POST['typeFilter']) ? sanitize_text_field(wp_unslash($_POST['typeFilter'])) : 'false';

		$targetLength = function_exists('mb_strlen') ? mb_strlen($target) : strlen($target);
		if ($targetLength < 2) {
			wp_send_json([
				'success' => true,
				'data' => []
			]);
		}

		$eshopLogisticApi = new EshopLogisticApi(new WpHttpClient());
		$result = $eshopLogisticApi->search($target, $currentCountry);

        if ($result->hasErrors()) {
            $message = __('Не удалось выполнить поиск городов. Повторите попытку.', 'eshoplogisticru');
            if ($result instanceof \JsonSerializable) {
                $error = $result->jsonSerialize();
                $details = $error['data']['exception'] ?? $error['data']['messages'] ?? '';
                if (is_string($details) && $details !== '') $message = wp_strip_all_tags($details);
            }
            wp_send_json(['success' => false, 'message' => $message]);
            return;
        }

		$result = $result->data();
		if ($typeFilter != 'false') {
			$resultTmp = array();
			foreach ($result as $key => $value) {
				if (!isset($value[$typeFilter]))
					continue;

				$resultTmp[$value[$typeFilter]][] = $value;
			}
			$result = $resultTmp;
		}

		wp_send_json([
			'success' => true,
			'data' => $result
		]);
	}

	/**
	 * Поиск терминалов ТК для настроек плагина (подсказка кода терминала отправителя).
	 */
	public function searchTerminalAdmin()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		$service    = isset($_POST['service']) ? sanitize_text_field(wp_unslash($_POST['service'])) : '';
		$settlement = isset($_POST['settlement']) ? sanitize_text_field(wp_unslash($_POST['settlement'])) : '';
		$address    = isset($_POST['address']) ? sanitize_text_field(wp_unslash($_POST['address'])) : '';

		if (!$service) {
			wp_send_json_error(__('Не указана служба доставки', 'eshoplogisticru'));
			return;
		}

		$eshopLogisticApi = new EshopLogisticApi(new WpHttpClient());
		$result = $eshopLogisticApi->apiServiceTerminals($service, $settlement, '', $address, $service === 'pecom');

		$terminals = $result->hasErrors() ? array() : $result->data();

		if (empty($terminals)) {
			wp_send_json([
				'success' => true,
				'data'    => '<b>По запросу не найдено ниодного подходящего пункта самовывоза</b>',
			]);
			return;
		}

		$html = '<ul class="esl-terminal-search-modal__list">';
		foreach ($terminals as $terminal) {
			if (!isset($terminal['code'])) continue;
			$html .= '<li class="esl-terminal-search-modal__item" data-code="' . esc_attr($terminal['code']) . '">'
				. esc_html($terminal['name'] ?? '')
				. ' <small>' . esc_html($terminal['settlement'] ?? '') . ', ' . esc_html($terminal['address'] ?? '') . '</small></li>';
		}
		$html .= '</ul>';

		wp_send_json([
			'success' => true,
			'data'    => $html,
		]);
	}

	/**
	 * Поиск варианта "Характер груза" для настроек ТК (например, Байкал Сервис).
	 */
	public function searchFreightAdmin()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		$service = isset($_POST['service']) ? sanitize_text_field(wp_unslash($_POST['service'])) : '';
		$name    = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';

		if (!$name) {
			wp_send_json_error(__('Не указана строка поиска', 'eshoplogisticru'));
			return;
		}

		$eshopLogisticApi = new EshopLogisticApi(new WpHttpClient());
		$result = $eshopLogisticApi->apiFreightTypes($name, $service);

		$freightTypes = $result->hasErrors() ? array() : $result->data();

		if (empty($freightTypes)) {
			wp_send_json([
				'success' => true,
				'data'    => '<b>' . esc_html__('По запросу не найдено ниодного подходящего варианта', 'eshoplogisticru') . '</b>',
			]);
			return;
		}

		$html = '<ul class="esl-freight-search-modal__list">';
		foreach ($freightTypes as $freightType) {
			if (!isset($freightType['code'])) continue;
			$html .= '<li class="esl-freight-search-modal__item" data-code="' . esc_attr($freightType['code']) . '" data-title="' . esc_attr($freightType['name'] ?? '') . '">'
				. esc_html($freightType['name'] ?? '') . '</li>';
		}
		$html .= '</ul>';

		wp_send_json([
			'success' => true,
			'data'    => $html,
		]);
	}

	public function updateShippingAddress()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public AJAX endpoint, sanitized via sanitize_text_field
		$fias = isset($_POST['fias']) ? sanitize_text_field(wp_unslash($_POST['fias'])) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public AJAX endpoint, sanitized via sanitize_text_field
		$city = isset($_POST['city']) ? sanitize_text_field(wp_unslash($_POST['city'])) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public AJAX endpoint, sanitized via sanitize_text_field
		$adress = isset($_POST['adress']) ? sanitize_text_field(wp_unslash($_POST['adress'])) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public AJAX endpoint, sanitized via sanitize_text_field
		$region = isset($_POST['region']) ? sanitize_text_field(wp_unslash($_POST['region'])) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public AJAX endpoint, sanitized via sanitize_text_field
		$postcode = isset($_POST['postcode']) ? sanitize_text_field(wp_unslash($_POST['postcode'])) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public AJAX endpoint, sanitized via sanitize_array
		$services = isset($_POST['services']) ? $this->sanitize_array(wp_unslash($_POST['services'])) : [];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public AJAX endpoint, sanitized via sanitize_text_field
		$mode = isset($_POST['mode']) ? sanitize_text_field(wp_unslash($_POST['mode'])) : 'billing';

		$data = [
			'shipping_city' => $city,
			'shipping_adress' => $adress,
			'shipping_fias' => $fias,
			'shipping_region' => $region,
			'shipping_services' => $services,
			'shipping_postcode' => $postcode,
		];

		$data[$mode] = [
			'city' => $city,
			'adress' => $adress,
			'fias' => $fias,
			'region' => $region,
			'services' => $services,
			'postcode' => $postcode,
		];

		switch ($mode) {
			case 'billing':
				WC()->customer->set_billing_city($city);
				WC()->customer->set_billing_state($region);
				WC()->customer->set_billing_postcode($postcode);
				break;

			case 'shipping':
				WC()->customer->set_shipping_city($city);
				WC()->customer->set_shipping_state($region);
				WC()->customer->set_shipping_postcode($postcode);
				// Сбрасываем кэш терминалов по методам доставки, чтобы при следующем
				// обращении к getTerminals был выполнен пересчёт для нового города.
				$sessionService = new SessionService();
				$sessionService->set('shipping_methods', []);
				break;

			default:
				break;
		}

		$this->resetFrameSelectionOnCityChange($city, $mode);

		$request = new Request([
			'data' => $data
		]);
		$sessionController = new SessionController();
		$response = $sessionController->saveShippingAddress($request);

		$response->send();
	}

	/**
	 * Фрейм-режим: выбор службы в esl_shipping_frame привязан к НП, для которого
	 * он был рассчитан. При смене НП сбрасываем его, иначе в ставке остаются
	 * служба и цена прошлого расчёта (особенно заметно, если в новый НП никто не
	 * доставляет — виджет тогда ничего не выбирает и старое значение не перезаписывается).
	 * Повторное подтверждение того же НП (автоподтверждение при загрузке) выбор сохраняет.
	 */
	private function resetFrameSelectionOnCityChange($city, $mode)
	{
		$optionsRepository = new OptionsRepository();
		if ( ! $optionsRepository->getOption('wc_esl_shipping_frame_enable') ) {
			return;
		}

		$sessionService = new SessionService();

		$shippingFrame = $sessionService->get('esl_shipping_frame');
		if ( is_string($shippingFrame) ) {
			$shippingFrame = maybe_unserialize($shippingFrame);
		}

		if ( ! is_array($shippingFrame) || empty($shippingFrame) ) {
			return;
		}

		$frameCity = isset($shippingFrame['city']) ? mb_strtolower(trim((string) $shippingFrame['city'])) : '';
		$newCity = mb_strtolower(trim((string) $city));

		if ( $frameCity === '' || $frameCity === $newCity ) {
			return;
		}

		// Выбор службы относится к адресу, по которому считалась доставка. Меняется
		// другой адрес (например, раздельный billing в Blocks) — выбор не трогаем.
		// mode_shipping для этого не годится: легаси-расчёт ставок перезаписывает его.
		$previousAddress = $sessionService->get($mode);
		if ( is_string($previousAddress) ) {
			$previousAddress = maybe_unserialize($previousAddress);
		}
		$previousCity = ( is_array($previousAddress) && isset($previousAddress['city']) ) ? mb_strtolower(trim((string) $previousAddress['city'])) : '';
		if ( $previousCity !== '' && $previousCity !== $frameCity ) {
			return;
		}

		$sessionService->set('esl_shipping_frame', '');

		if ( WC()->session ) {
			$sessionData = WC()->session->get_session_data();
			if ( is_array($sessionData) ) {
				foreach ( array_keys($sessionData) as $key ) {
					if ( strpos((string) $key, 'shipping_for_package_') === 0 ) {
						WC()->session->__unset($key);
					}
				}
			}
		}

		EslLogger::debug( '[ESL updateShippingAddress] city changed, frame selection reset', [
			'frame_city' => $frameCity,
			'new_city'   => $newCity,
		] );
	}

	public function updateCache()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		global $wpdb;

		$like = '%transient_' . WC_ESL_PREFIX . '%';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is variable from wpdb object
		$query = $wpdb->prepare("SELECT `option_name` AS `name` FROM " . $wpdb->options . " WHERE `option_name` LIKE %s ORDER BY `option_name`", $like);
		$cache_key = 'wc_esl_transients_list';
		$transients = wp_cache_get($cache_key, 'eshoplogisticru');
		if ($transients === false) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared -- Intentional options table query for transient cleanup, query is prepared above.
			$transients = $wpdb->get_results($query);
			wp_cache_set($cache_key, $transients, 'eshoplogisticru', 60); // кэш на 60 секунд
		}

		if ($transients) {
			foreach ($transients as $transient) {
				delete_transient(explode('_transient_', $transient->name)[1]);
			}
		}

		$optionsRepository = new OptionsRepository();
		$apiKey = $optionsRepository->getOption('wc_esl_shipping_api_key');

		if ($apiKey) {
			$optionsController = new OptionsController();
			$response = $optionsController->saveApiKey($apiKey);
		}

		wp_send_json([
			'success' => true,
			'data' => $transients,
			'msg' => __("Кэш успешно очищен", 'eshoplogisticru')
		]);
	}

	public function savePaymentMethod()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- raw formData is a serialized query string; sanitize_text_field() would strip %XX-encoded brackets and break parse_str(); values/keys are sanitized individually below.
		$formData = isset($_POST['formData']) ? wp_unslash($_POST['formData']) : null;

		if (is_null($formData)) {
			wp_send_json([
				'success' => false,
				'msg' => __("Ошибка сохранения методов оплаты", 'eshoplogisticru')
			]);
		}

		$params = array();
		parse_str($formData, $params);

		if (!isset($params['esl_pay_type']) || !is_array($params['esl_pay_type'])) {
			wp_send_json([
				'success' => false,
				'msg' => __("Ошибка сохранения методов оплаты", 'eshoplogisticru')
			]);
		}

		$payTypes = [];

		array_walk_recursive($params['esl_pay_type'], function (&$val) {
			$val = sanitize_text_field($val);
		});

		foreach ($params['esl_pay_type'] as $key => $value) {
			$payTypes[sanitize_key($key)] = $value;
		}

		if (empty($payTypes)) {
			wp_send_json([
				'success' => false,
				'msg' => __("Ошибка сохранения методов оплаты", 'eshoplogisticru')
			]);
		}

		$optionsRepository = new OptionsRepository();
		$optionsRepository->save([
			'wc_esl_shipping' => [
				'payment_methods' => $payTypes
			]
		]);

		wp_send_json([
			'success' => true,
			'data' => $payTypes,
			'msg' => __("Методы оплаты успешно сохранены", 'eshoplogisticru')
		]);
	}

	public function setTerminalAddress()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public AJAX endpoint, sanitized via sanitize_text_field
		$terminal = isset($_POST['terminal']) ? sanitize_text_field(wp_unslash($_POST['terminal'])) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public AJAX endpoint, sanitized via sanitize_text_field
		$terminal_code = isset($_POST['terminal_code']) ? sanitize_text_field(wp_unslash($_POST['terminal_code'])) : '';

		if (!$terminal) wp_send_json(['success' => false, 'msg' => __("Некорректный адрес пункта выдачи", 'eshoplogisticru')]);

		$sessionService = new SessionService();
		$sessionService->set('terminal_location', $terminal . '. Код пункта: ' . $terminal_code);

		wp_send_json([
			'success' => true,
			'data' => $terminal . '. Код пункта: ' . $terminal_code,
			'msg' => __("Aдрес пункта выдачи успешно сохранён", 'eshoplogisticru')
		]);
	}

	public function setTerminalFilter()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public AJAX endpoint, sanitized via sanitize_text_field
		$filters = isset($_POST['filters']) ? sanitize_text_field(wp_unslash($_POST['filters'])) : '';
		$filters =  json_decode(stripslashes($filters), true);
		$terminals = array();

		$shippingHelper = new ShippingHelper();
		$chosenShippingMethods = WC()->session->get('chosen_shipping_methods');
		$sessionService = new SessionService();

		if (isset($chosenShippingMethods[0])) {
			$typeMethod           = $shippingHelper->getTypeMethod($chosenShippingMethods[0]);
			$stateShippingMethods = $sessionService->get('shipping_methods');
			$terminals            = isset($stateShippingMethods[$chosenShippingMethods[0]]['terminals']) ? $stateShippingMethods[$chosenShippingMethods[0]]['terminals'] : null;

			if (!is_null($terminals)) {
				$terminals = $this->terminalFilterInit($filters, $terminals);
			}
		}

		wp_send_json([
			'success' => true,
			'data' => $terminals,
			'msg' => __("Адрес скорректирован", 'eshoplogisticru')
		]);
	}

	public function terminalFilterInit($filters, $terminals)
	{
		$result = $terminals;
		foreach ($filters as $key => $value) {
			$value = trim(mb_strtolower($value));
			if ($key == 'search-filter-esl' && $value) {
				foreach ($result as $k => $v) {
					$lastPos = 0;
					$positions = array();
					$check = false;
					while (($lastPos = strpos(mb_strtolower($v['address']), $value, $lastPos)) !== false) {
						$positions[] = $lastPos;
						$lastPos = $lastPos + strlen($value);
						$check = true;
					}
					if (!$check)
						unset($result[$k]);
				}
			}
			if ($key == 'metro-filter-esl' && $value) {
				foreach ($result as $k => $v) {
					$lastPos = 0;
					$positions = array();
					$check = false;
					while (($lastPos = strpos(mb_strtolower($v['note']), $value, $lastPos)) !== false) {
						$positions[] = $lastPos;
						$lastPos = $lastPos + strlen($value);
						$check = true;
					}
					if (!$check)
						unset($result[$k]);
				}
			}
			if ($key == 'automat-filter-esl' && $value && $filters['pvz-filter-esl'] === false) {
				foreach ($result as $k => $v) {
					if (!$v['is_postamat'])
						unset($result[$k]);
				}
			}
			if ($key == 'pvz-filter-esl' && $value && $filters['automat-filter-esl'] === false) {
				foreach ($result as $k => $v) {
					if ($v['is_postamat'])
						unset($result[$k]);
				}
			}
		}

		return array_values($result);
	}

	public function resetShippingAddress()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		try {
			$sessionService = new SessionService();
			$sessionService->dropAll();

			wp_send_json([
				'success' => true,
				'data' => $sessionService->getAll(),
				'msg' => __("Сессия успешно сброшена", 'eshoplogisticru')
			]);
		} catch (\Exception $e) {
			wp_send_json([
				'success' => false,
				'msg' => __("Ошибка сброса кэша", 'eshoplogisticru')
			]);
		}
	}

	public function changeDimensionMeasurement()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		$status = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : null;

		$options = [];

		$options['data']['wc_esl_shipping'] = array(
			'dimension_measurement' => $status
		);

		$request = new Request($options);

		$optionsController = new OptionsController();
		$response = $optionsController->save($request);

		$response->send();
	}

	public function updateShipping()
	{
		if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping')) {
			wp_send_json_error('Security check failed');
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON data sanitized after json_decode via sanitize_array() below (json_decode() itself does not sanitize)
		$rawData = isset($_POST['data']) ? wp_unslash($_POST['data']) : '';
		$rawData = is_string($rawData) ? $rawData : '';

		$data = $rawData !== '' ? json_decode($rawData, true) : [];
		if (!is_array($data)) {
			$data = [];
		}

		// Recursively sanitizes every decoded value with sanitize_text_field() -- required because
		// json_decode() only parses JSON, it does not sanitize the resulting values.
		$data = $this->sanitize_array($data);
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Input sanitized via wc_clean()
		$data['city'] = isset($_POST['city']) ? wc_clean(wp_unslash($_POST['city'])) : '';
        $sender = SenderCities::getSelected();
        if (($data['from'] ?? '') !== $sender) return;
        $data['from'] = $sender;
		$sessionService = new SessionService();
		$sessionService->set('esl_shipping_frame', $data);
		$frameMode = isset($data['mode']) ? strtolower(trim((string) $data['mode'])) : '';
		$isDoorMode = in_array($frameMode, ['door', 'todoor', 'courier'], true);
		if ($isDoorMode || (!isset($data['address']) || !$data['address']) && !in_array($frameMode, ['terminal', 'pickup', 'pvz', 'point', 'mixed'], true)) {
			$sessionService->drop('terminal_location');
		}
	}

	public function getTerminals()
	{
		$shippingHelper = new ShippingHelper();
		$sessionService = new SessionService();

		$chosenMethods = WC()->session ? WC()->session->get('chosen_shipping_methods') : [];
		$chosenMethods = $chosenMethods ?: [];
		$chosenMethod  = isset($chosenMethods[0]) ? $chosenMethods[0] : '';

		if (!$chosenMethod) {
			wp_send_json_success(['terminals' => []]);
			return;
		}

		$typeMethod = $shippingHelper->getTypeMethod($chosenMethod);
		if ($typeMethod !== 'terminal') {
			wp_send_json_success(['terminals' => []]);
			return;
		}

		$shippingMethods = $sessionService->get('shipping_methods') ?: [];
		$terminals = isset($shippingMethods[$chosenMethod]['terminals'])
			? $shippingMethods[$chosenMethod]['terminals']
			: [];

		// WC Blocks Store API пересчитывает доставку в собственной сессии, поэтому то,
		// что уже лежит в WC()->session->get('shipping_methods'), может относиться к
		// городу/адресу, который был актуален на момент последнего запроса через
		// classic-сессию, а не к текущему выбору пользователя — просто непустой список
		// не значит "актуальный". Поэтому всегда пересчитываем напрямую в контексте
		// браузерного AJAX-запроса; ответ ESL API уже закеширован в transient по городу,
		// так что при неизменившемся адресе вызов остаётся дешёвым.
		if (WC()->cart) {
			$packages = WC()->cart->get_shipping_packages();
			if (!empty($packages)) {
				$package = reset($packages);
				$methodInstances = WC()->shipping() ? WC()->shipping()->load_shipping_methods($package) : [];

				// calculate_shipping_basic() сам определяет billing/shipping-режим только
				// по $_POST['post_data']['ship_to_different_address'], которого в этом
				// "голом" AJAX-запросе нет — из-за этого пересчёт всегда уходил в billing-
				// адрес (wc_esl_billing), даже когда актуальный адрес лежит в wc_esl_shipping.
				//
				// Сессионный флаг mode_shipping тут не годится в качестве замены: он общий
				// на всю сессию и просто хранит режим последнего РЕАЛЬНОГО расчёта — если
				// в той же сессии до этого открывался блочный чекаут (который безусловно
				// выставляет mode_shipping='shipping', см. GutenbergBlock/BlocksCheckoutHandler),
				// он "протечёт" и в легаси-чекаут с выключенным чекбоксом "Доставка по
				// другому адресу", где реально нужен billing.
				//
				// Вместо этого сверяемся с городом пакета доставки ($package['destination']),
				// который WooCommerce считает заново на каждый запрос из WC()->customer и
				// всегда корректно учитывает текущее состояние чекбоксa (когда он выключен,
				// сам WC копирует billing-адрес в shipping) — это единственный источник,
				// не зависящий от истории сессии. Терминалы ищутся по городу, поэтому для
				// выбора режима достаточно сравнения на уровне города, без учёта улицы/дома.
				// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- saving raw request state verbatim to restore it below, not consumed as trusted input
				$savedPostData = isset($_POST['post_data']) ? $_POST['post_data'] : null;
				$destinationCity = isset($package['destination']['city']) ? trim(mb_strtolower($package['destination']['city'])) : '';
				if ($destinationCity !== '') {
					$shippingState = $sessionService->get('shipping') ?: [];
					$shippingCity  = isset($shippingState['city']) ? trim(mb_strtolower($shippingState['city'])) : '';
					if ($shippingCity !== '' && $shippingCity === $destinationCity) {
						// phpcs:ignore WordPress.Security.NonceVerification.Missing -- internal recalculation input, not read as user request data
						$_POST['post_data'] = 'ship_to_different_address=1';
					}
				}

				foreach ($methodInstances as $method) {
					if ($method->get_rate_id() === $chosenMethod && method_exists($method, 'calculate_shipping_basic')) {
						$method->calculate_shipping_basic($package);
						break;
					}
				}

				if ($savedPostData !== null) {
					// phpcs:ignore WordPress.Security.NonceVerification.Missing -- restoring original request state
					$_POST['post_data'] = $savedPostData;
				} else {
					unset($_POST['post_data']);
				}

				$shippingMethods = $sessionService->get('shipping_methods') ?: [];
				if (isset($shippingMethods[$chosenMethod]['terminals'])) {
					$terminals = $shippingMethods[$chosenMethod]['terminals'];
				}
			}
		}

		wp_send_json_success(['terminals' => $terminals]);
	}

	public function getShippingData()
	{
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public AJAX endpoint
		$mode = isset($_POST['mode']) ? sanitize_text_field(wp_unslash($_POST['mode'])) : 'billing';

		$request = new Request(['mode' => $mode]);

		$sessionController = new SessionController();
		$response = $sessionController->getShippingData($request);

		$response->send();
	}

	public function changeEnableFrame()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		$status = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : null;

		$options = [];

		$options['data']['wc_esl_shipping'] = array(
			'frame_enable' => $status === 'true' ? 1 : 0
		);

		$request = new Request($options);

		$optionsController = new OptionsController();
		$response = $optionsController->save($request);

		$response->send();
	}

	public function unloadingEnable()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Decoded and sanitized below.
		$data = isset($_POST['data']) && is_string($_POST['data']) ? json_decode(wp_unslash($_POST['data']), true) : null;
		$dellineComment = ($data['delivery_id'] ?? '') === 'delline' && is_string($data['comment'] ?? null)
			? sanitize_textarea_field($data['comment'])
			: null;
		$data = is_array($data) ? $this->sanitize_array($data) : array();
		if ($dellineComment !== null) {
			$data['comment'] = $dellineComment;
		}

		// Тот же заказ может выгружать автовыгрузка (Services\AutoExportService) - второй create дал бы дубль у ТК
		$lockOrderId = (int) ($data['order_id'] ?? 0);
		if ($lockOrderId && !AutoExportService::lockManual($lockOrderId)) {
			wp_send_json([
				'success' => 'error',
				'msg' => __('Заказ сейчас выгружается автоматически. Обновите страницу через минуту.', 'eshoplogisticru')
			]);
		}
		$unloading = new UnloadingOrder();
		try {
			$resultParams = $unloading->params_delivery_init($data);
		} finally {
			if ($lockOrderId) {
				AutoExportService::unlockManual($lockOrderId);
			}
		}

		if ($resultParams->hasErrors()) {
			$error = $resultParams->jsonSerialize();

			EslLogger::info( '[ESL unloadingEnable] validation errors', array(
				'source' => 'esl-error-load-unloading',
				'error'  => $error,
			) );

			if (isset($error['data']['errors'])) {
				$this->iteratorError($error['data']['errors']);
				$error = $this->errorString;
			}
			// Исключение/сообщение API (ExceptionResponse, data.messages) - менеджеру нужен текст, а не массив.
			if (is_array($error)) {
				$text = $error['data']['exception'] ?? ($error['data']['messages'] ?? ($error['message'] ?? ''));
				if (is_array($text)) {
					$this->errorString = '';
					$this->iteratorError($text);
					$text = $this->errorString;
				}
				$error = is_string($text) ? trim($text) : '';
			}
			if (!$error)
				$error = 'Ошибка при выгрузке заказа';

			wp_send_json([
				'success' => 'error',
				'msg' => $error
			]);
		} else {
			wp_send_json([
				'success' => true,
				'msg' => __("Заказ создан", 'eshoplogisticru')
			]);
		}
	}

	public function unloadingDelete()
	{
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce is verified via wp_verify_nonce in the conditional
		if (
			!isset($_POST['order_id']) ||
			!isset($_POST['order_type']) ||
			!isset($_POST['esl_nonce']) ||
			!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['esl_nonce'])), 'esl_unloading_action') ||
			!current_user_can('manage_woocommerce')
		) {
			wp_send_json_error('Недостаточно прав или неверный nonce');
		}

		$order_id = absint(wp_unslash($_POST['order_id']));
		$order_type = sanitize_text_field(wp_unslash($_POST['order_type']));
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$unloading = new UnloadingOrder();
		$result = $unloading->infoOrder($order_id, $order_type, 'delete');
		$isError = isset($result['success']) && $result['success'] === false;

		if (!$isError) {
			$unloading->clearLocalShipment($order_id);
		}

		$message = '';
		if ($isError) {
			// API может вернуть подробности в errors или exception, а messages — пустым.
			$details = $result['data'] ?? [];
			$parts = [];
			array_walk_recursive($details, static function ($value, $key) use (&$parts) {
				if ($key !== 'status' && is_scalar($value) && trim((string) $value) !== '') {
					$parts[] = (string) $value;
				}
			});
			$message = implode('; ', array_unique($parts));
		}

		wp_send_json([
			'success' => !$isError,
			'data' => $result,
			'msg' => $isError
				? esc_html($message !== '' ? $message : __("Ошибка при удалении заказа для выгрузки", 'eshoplogisticru'))
				: esc_html__("Удаление заказа для выгрузки", 'eshoplogisticru')
		]);
	}

	public function unloadingInfo()
	{
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce is verified via wp_verify_nonce in the conditional
		if (
			!isset($_POST['order_id']) ||
			!isset($_POST['order_type']) ||
			!isset($_POST['esl_nonce']) ||
			!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['esl_nonce'])), 'esl_unloading_action') ||
			!current_user_can('manage_woocommerce')
		) {
			wp_send_json_error('Недостаточно прав или неверный nonce');
		}

		$order_id = absint(wp_unslash($_POST['order_id']));
		$order_type = sanitize_text_field(wp_unslash($_POST['order_type']));
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$unloadingInfo = new UnloadingInfo();

		wp_send_json([
			'success' => true,
			'data' => $unloadingInfo->initReturn($order_id, $order_type),
			'msg' => ''
		]);
	}

	public function unloadingStatus()
	{
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce is verified via wp_verify_nonce in the conditional
		if (
			!isset($_POST['export_form']) ||
			!isset($_POST['nonce']) ||
			!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ||
			!current_user_can('manage_woocommerce')
		) {
			wp_send_json_error('Недостаточно прав или неверный nonce');
		}

		$export_form_raw = sanitize_text_field(wp_unslash($_POST['export_form']));
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$data = json_decode(stripslashes($export_form_raw), true);
		if (is_array($data)) {
			$data = $this->sanitize_array($data);
		}

		$options = [];
		$options['data']['wc_esl_shipping'] = array(
			'plugin_status_form' => $data
		);

		$request = new Request($options);

		$optionsController = new OptionsController();
		$response = $optionsController->save($request);

		wp_send_json([
			'success' => true,
			'status' => 'success',
			'msg' => esc_html__("Сопоставление статусов сохранено", 'eshoplogisticru')
		]);
	}

	public function unloadingStatusUpdate()
	{
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce is verified via wp_verify_nonce in the conditional
		if (
			!isset($_POST['order_id']) ||
			!isset($_POST['order_type']) ||
			!isset($_POST['esl_nonce']) ||
			!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['esl_nonce'])), 'esl_unloading_action') ||
			!current_user_can('manage_woocommerce')
		) {
			wp_send_json_error('Недостаточно прав или неверный nonce');
		}

		$order_id = absint(wp_unslash($_POST['order_id']));
		$order_type = sanitize_text_field(wp_unslash($_POST['order_type']));
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$unloading = new UnloadingOrder();
		$status = $unloading->infoOrder($order_id, $order_type);
		$isError = isset($status['success']) && $status['success'] === false;
		if ($isError) {
			if (!empty($status['data']['messages'])) {
				$result = esc_html($status['data']['messages']);
			} elseif (!empty($status['data']['exception'])) {
				$result = esc_html($status['data']['exception']);
			} elseif (!empty($status['data']['errors'])) {
				$errors = $status['data']['errors'];
				$result = esc_html(is_array($errors) ? implode('; ', $errors) : $errors);
			} else {
				$result = 'Ошибка при получении данных';
			}
		} else {
			$unloading->saveTrackingFromStatus($order_id, is_array($status) ? $status : []);
			$result = $unloading->updateStatusById($status, $order_id);
			if ($result === false) {
				$isError = true;
				$result = __('Не удалось обновить статус: нет данных о статусе заказа у транспортной компании', 'eshoplogisticru');
			} elseif (is_string($result) && str_starts_with($result, 'Ошибка')) {
				$isError = true;
			}
		}

		wp_send_json([
			'success' => !$isError,
			'data' => $result,
			'msg' => ""
		]);
	}

	public function unloadingPrint()
	{
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce is verified via wp_verify_nonce in the conditional
		if (
			!isset($_POST['order_id']) ||
			!isset($_POST['order_type']) ||
			!isset($_POST['esl_nonce']) ||
			!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['esl_nonce'])), 'esl_unloading_action') ||
			!current_user_can('manage_woocommerce')
		) {
			wp_send_json_error('Недостаточно прав или неверный nonce');
		}

		$order_id = absint(wp_unslash($_POST['order_id']));
		$order_type = sanitize_text_field(wp_unslash($_POST['order_type']));
		$mode = isset($_POST['mode']) ? sanitize_text_field(wp_unslash($_POST['mode'])) : '';
		$paper = isset($_POST['paper']) ? sanitize_text_field(wp_unslash($_POST['paper'])) : '';
		$type = isset($_POST['type']) ? sanitize_text_field(wp_unslash($_POST['type'])) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$unloading = new UnloadingOrder();
		$result = $unloading->printOrder($order_id, $order_type, $mode, $paper, $type);

		$urlPrint = !empty($result['success']) ? ($result['url'] ?? '') : '';

		$html = '';
		if ($urlPrint) {
			$html = '<a href="' . esc_url($urlPrint) . '" target="_blank" rel="noopener">' . esc_html__('Открыть печатную форму', 'eshoplogisticru') . '</a>';
		}

		wp_send_json([
			'success' => (bool) $urlPrint,
			'data' => $html,
			'msg' => $urlPrint ? '' : (!empty($result['message']) ? esc_html($result['message']) : esc_html__('Печатная форма не получена', 'eshoplogisticru'))
		]);
	}

	public function iteratorError($arr)
	{

		foreach ($arr as $key => $val) {

			if (is_array($val)) {
				$this->iteratorError($val);
			} else {
				$this->errorString .= '<span>&#8211;&nbsp;' . $val . '</span>';
			}
		}
	}

	public function getAddField()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		$type = isset($_POST['type']) ? sanitize_text_field(wp_unslash($_POST['type'])) : null;

		$optionsRepository = new OptionsRepository();
		$apiKey = $optionsRepository->getOption('wc_esl_shipping_api_key');

		$additional = array(
			'key'     => $apiKey,
			'service' => mb_strtolower($type),
			'detail'  => true
		);

		$eshopLogisticApi = new EshopLogisticApi(new WpHttpClient());
		$additionalFields = $eshopLogisticApi->apiExportAdditional($additional);
		$addFieldSaved = $optionsRepository->getOption('wc_esl_shipping_add_field_form');

		$html = '<form action="/" method="post" id="eslAddFieldForm" data-type="' . esc_attr($type) . '">';
		if (is_object($additionalFields) && method_exists($additionalFields, 'hasErrors') && $additionalFields->hasErrors()) {
			$html .= '<p>Ошибка при получении дополнительных услуг</p>';
		} else {
			if (is_object($additionalFields) && method_exists($additionalFields, 'data')) {
				$additionalFields = $additionalFields->data();
			}
			// Если $additionalFields уже массив, ничего не делаем
			$hasFields = false;
			if (is_array($additionalFields)) {
				$additionalFieldsRu = array(
					'packages'  => 'Упаковка',
					'cargo'     => 'Груз',
					'recipient' => 'Получатель',
					'other'     => 'Другие услуги',
				);
				$type = mb_strtolower($type);
				$fieldsHtml = '<div class="esl-box_add">';
				foreach ($additionalFields as $key => $value) {
					$title = ($additionalFieldsRu[$key]) ?? $key;
					$groupHtml = '';
					if (is_array($value)) {
						foreach ($value as $k => $v) {
							if (!isset($v['name']))
								continue;
							$valueSaved = '0';
							if (isset($addFieldSaved[$type][$k]) && $addFieldSaved[$type][$k] != '0') {
								$valueSaved = $addFieldSaved[$type][$k];
							}
							$groupHtml .= '<div class="form-field_add">';
							$groupHtml .= '<label class="label" for="' . esc_attr($k) . '">' . esc_html($v['name']) . '</label>';
							if ($v['type'] === 'integer') {
								$groupHtml .= '<input class="form-value_add" type="number" name="' . esc_attr($k) . '" value="' . esc_attr($valueSaved) . '" max="' . esc_attr($v['max_value']) . '">';
							} else {
								$check = '';
								if ($valueSaved != '0')
									$check = 'checked="checked"';
								$groupHtml .= '<input class="form-value_add" name="' . esc_attr($k) . '" type="checkbox" ' . $check . '>';
							}
							$groupHtml .= '</div>';
						}
					} // если $value не массив, ничего не делаем
					if ($groupHtml !== '') {
						$hasFields = true;
						$fieldsHtml .= '<p>' . esc_html($title) . '</p>' . $groupHtml;
					}
				}
				$fieldsHtml .= '</div>';
			}
			if ($hasFields) {
				$html .= $fieldsHtml;
			} else {
				$html .= '<p><strong>Дополнительные услуги отсутствуют.</strong></p>';
			}
		}

		$html .= '</form>';

		wp_send_json([
			'success' => true,
			'data' => $html,
			'msg' => ""
		]);
	}

	/**
	 * Возвращает HTML "Дополнительных настроек" для вкладки настроек службы доставки — тарифы,
	 * данные отправителя/получателя, объединение мест по умолчанию, способ доставки до
	 * терминала и т.п. Загружается лениво по клику на вкладку (см. assets/js/settings.js),
	 * т.к. для части служб требует живых запросов к API eshoplogistic.ru. Сохраняются эти
	 * поля не сюда, а вместе с остальной вкладкой через обычный сабмит #eslExportForm.
	 */
	public function getExportExtraFields()
	{
		// Nonce verification
		if( !isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wc-esl-shipping') ) {
			wp_send_json_error('Security check failed');
			return;
		}

		// Permission check
		if( !current_user_can('manage_woocommerce') ) {
			wp_send_json_error('Insufficient permissions');
			return;
		}

		$type = isset($_POST['type']) ? sanitize_text_field(wp_unslash($_POST['type'])) : '';

		$methodDelivery = new ExportFileds();
		$html = $methodDelivery->renderTabFields(mb_strtolower($type));

		wp_send_json([
			'success' => true,
			'data' => $html,
			'msg' => ""
		]);
	}

	private function sanitize_array($array)
	{
		foreach ($array as $key => $value) {
			if (is_array($value)) {
				$array[$key] = $this->sanitize_array($value);
			} else {
				// Если ожидается строка, очищаем, иначе оставляем как есть
				$array[$key] = is_string($value) ? sanitize_text_field($value) : $value;
			}
		}
		return $array;
	}
}
