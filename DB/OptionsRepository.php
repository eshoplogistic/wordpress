<?php

namespace eshoplogistic\WCEshopLogistic\DB;

use eshoplogistic\WCEshopLogistic\Helpers\SenderCities;

if (!defined('ABSPATH')) {
	exit;
}

class OptionsRepository
{
	protected $defaults;

	public function __construct()
	{
		$this->defaults = [
			'wc_esl_shipping_sender_cities' => [],
			'wc_esl_shipping_api_key' => '',
			'wc_esl_shipping_api_key_wcart' => '',
			'wc_esl_shipping_api_key_ya' => '',
			'wc_esl_shipping_widget_secret_code' => '',
			'wc_esl_shipping_widget_key' => '',
			'wc_esl_shipping_widget_but' => 'Рассчитать доставку',
			'wc_esl_shipping_plugin_enable' => '1',
			'wc_esl_shipping_plugin_enable_price_shipping' => '1',
			'wc_esl_shipping_plugin_enable_log' => '0',
			'wc_esl_shipping_uninstall_delete_data' => '0',
			'wc_esl_shipping_autoexport_enabled' => '0',
			'wc_esl_shipping_autoexport_statuses' => [],
			'wc_esl_shipping_autoexport_carriers' => [],
			'wc_esl_shipping_autoexport_only_paid' => '0',
			'wc_esl_shipping_autoexport_delay' => '0',
			'wc_esl_shipping_autoexport_error_status' => '',

			'wc_esl_shipping_account_domain' => '',
			'wc_esl_shipping_account_enable' => '0',
			'wc_esl_shipping_account_balance' => '0',
			'wc_esl_shipping_account_paid_days' => '0',
			'wc_esl_shipping_account_paid_days_text' => '',
			'wc_esl_shipping_account_free_days' => '0',
			'wc_esl_shipping_account_sync_error' => '',
			'wc_esl_shipping_account_services' => [],
			'wc_esl_shipping_account_settings' => [],
			'wc_esl_shipping_account_init_services' => [],
			'wc_esl_shipping_payment_methods' => [],
			'wc_esl_shipping_dimension_measurement' => 'cm',
			'wc_esl_shipping_frame_enable' => '0',
			'wc_esl_shipping_plugin_status_form' => [],
		];
	}

	/**
	 * @param string $key
	 * @return mixed|null
	 */
	public function getOption(string $key)
	{
		$value = get_option(
			$key,
			isset($this->defaults[$key]) ? $this->defaults[$key] : null
		);
		return $value;
	}

	/**
	 * @return array
	 */
	public function getAll(): array
	{
		$options = [];

		foreach ($this->defaults as $key => $value) {
			$options[$key] = get_option($key, $value);
		}

		return $options;
	}

	public function save($data)
	{
		if (!isset($data['wc_esl_shipping'])) {
			return;
		}
		
		foreach ($data['wc_esl_shipping'] as $key => $value) {
			$option_name = 'wc_esl_shipping_' . $key;
			if ($key === 'sender_cities') {
				$value = SenderCities::sanitize($value);
			}
			update_option($option_name, $value);
		}

		// Flush WooCommerce Shipping Cache
		delete_option('_transient_shipping-transient-version');
	}

	public function deleteAll()
	{
		delete_option('_transient_shipping-transient-version');
	}
}