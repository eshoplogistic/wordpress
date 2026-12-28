<?php

namespace eshoplogistic\WCEshopLogistic\Http\Controllers;

use eshoplogistic\WCEshopLogistic\Contracts\ResponseInterface;
use eshoplogistic\WCEshopLogistic\DB\OptionsRepository;
use eshoplogistic\WCEshopLogistic\Http\Foundation\Controller;
use eshoplogistic\WCEshopLogistic\Http\Request;
use eshoplogistic\WCEshopLogistic\Api\EshopLogisticApiV2;
use eshoplogistic\WCEshopLogistic\Api\EshopLogisticApi;
use eshoplogistic\WCEshopLogistic\Http\WpHttpClient;
use eshoplogistic\WCEshopLogistic\Helpers\WidgetKey;

if ( ! defined('ABSPATH') ) {
	exit;
}

class OptionsController extends Controller
{
	/**
	 * @var OptionsRepository $options
	 */
	private $options;

	public function __construct()
	{
		$this->options = new OptionsRepository();
	}

	/**
	 * @param Request $request
	 *
	 * @return ResponseInterface
	 */
	public function save(Request $request): ResponseInterface
	{
		$data = $request->get('data');

		$result = $this->validate($data);

		if (true !== $result) {
			return $this->json([
				'status' => 'error',
				'msg'    => __('Ошибка сохранения настроек', 'eshoplogisticru')
			]);
		}

		$this->options->save($data);
		
		return $this->json([
			'status' => 'success',
			'msg'    => __('Настройки успешно сохранены', 'eshoplogisticru'),
			'data'   => $this->options->getAll()
		]);
	}

	/**
	 * @param string $api_key
	 *
	 * @return ResponseInterface
	 */
	public function saveApiKey(string $api_key): ResponseInterface
	{
		if(empty($api_key)) {
			return $this->json([
				'status' => 'error',
				'msg'    => __('API ключ пустой', 'eshoplogisticru')
			]);
		}

		$eshopLogisticApi = new EshopLogisticApi(new WpHttpClient());
		$eshopLogisticApi->setApiKey($api_key);

		$info_account = $eshopLogisticApi->infoAccount($api_key);
		$init_account = $eshopLogisticApi->initAccount();

		$data = [];
		$data['wc_esl_shipping'] = [];

		$data['wc_esl_shipping']['api_key'] = $api_key;

		// Ошибка client/state (например, у аккаунта закончился баланс — API отказывает в
		// запросе всей учётной информации) не означает, что ключ введён неверно. Сохраняем
		// ключ в любом случае, чтобы пользователь не терял корректный ключ из-за временной
		// блокировки по балансу; предыдущее известное состояние аккаунта (баланс/дни/blocked)
		// при этом не трогаем — оно обновится при следующей успешной синхронизации.
		if ($info_account->hasErrors()) {
			$errorMsg = 'Не удалось синхронизировать аккаунт с API eShopLogistic. Повторите попытку позже.';
			$info_account_data = $info_account->jsonSerialize();
			if (!empty($info_account_data['data']['exception'])) {
				$errorMsg = 'Ошибка соединения с API eShopLogistic: ' . $info_account_data['data']['exception'];
			} elseif (!empty($info_account_data['data']['messages'])) {
				$errorMsg = $info_account_data['data']['messages'];
			}

			// Помечаем последнее состояние аккаунта как "не удалось синхронизировать" —
			// показывать устаревший account_blocked/account_balance как достоверный статус
			// было бы обманчиво (см. кейс "закончился баланс").
			$data['wc_esl_shipping']['account_sync_error'] = $errorMsg;

			$this->options->save($data);

			return $this->json([
				'status' => 'error',
				'msg'    => $errorMsg,
				'data'   => $this->options->getAll()
			]);
		}

		$data['wc_esl_shipping']['account_sync_error'] = '';

		if(!empty($info_account->data())) {

			$data['wc_esl_shipping']['account_balance'] = $info_account->data()['balance'];
			$data['wc_esl_shipping']['account_blocked'] = $info_account->data()['blocked'];
			$data['wc_esl_shipping']['account_domain'] = $info_account->data()['domain'] ?? $this->options->getOption('wc_esl_shipping_account_domain');
			$data['wc_esl_shipping']['account_free_days'] = $info_account->data()['free_days'];
			$data['wc_esl_shipping']['account_paid_days'] = $info_account->data()['paid_days'];
			$data['wc_esl_shipping']['account_paid_days_text'] = $info_account->data()['paid_days_text'] ?? '';
			$data['wc_esl_shipping']['account_services'] = $info_account->data()['services'];
			$data['wc_esl_shipping']['account_settings'] = $info_account->data()['settings'] ?? $this->options->getOption('wc_esl_shipping_account_settings');
		}

		if(!empty($init_account->data())) {
			$data['wc_esl_shipping']['account_init_services'] = $init_account->data();
		}

		$this->options->save($data);

		return $this->json([
			'status' => 'success',
			'msg'    => __('API ключ успешно сохранён', 'eshoplogisticru'),
			'data'   => $this->options->getAll()
		]);
	}

	/**
	 * @param string $api_key
	 *
	 * @return ResponseInterface
	 */
	public function saveApiKeyWCart(string $api_key): ResponseInterface
	{
		$this->options->save([
			'wc_esl_shipping' => [
				'api_key_wcart' => $api_key
			]
		]);

		// Ключ сохраняется в любом случае; проверка только сообщает результат (запрос widget/client к API).
		$check = WidgetKey::checkOnSave(
			(string) $api_key,
			function ( $key ) {
				return ( new WidgetController() )->ApiQuery( 'widget/client', array( 'key' => $key ) );
			}
		);
		$status = 'success';
		$msg    = __('Ключ виджета успешно сохранён', 'eshoplogisticru');
		if ( $check === 'accepted' ) {
			$msg = __('Ключ виджета сохранён и проверен: API eShopLogistic принял ключ', 'eshoplogisticru');
		} elseif ( $check === 'rejected' ) {
			$status = 'warning';
			$msg    = __('Ключ виджета сохранён, но API eShopLogistic его не принял: ключ неверный или не подходит для этого сайта. Пока ключ не исправлен, «Калькулятор доставки ESL» не выводится при оформлении заказа.', 'eshoplogisticru');
		} elseif ( $check === 'unknown' ) {
			$msg = __('Ключ виджета сохранён. Проверить ключ не удалось: API eShopLogistic не ответил, ключ проверится при оформлении заказа.', 'eshoplogisticru');
		}

		return $this->json([
			'status'      => $status,
			'msg'         => $msg,
			'data'        => $this->options->getOption('wc_esl_shipping_widget_key_wcart'),
			'key_check'   => $check,
			'key_warning' => WidgetKey::settingsWarning( (bool) $this->options->getOption('wc_esl_shipping_frame_enable') ),
		]);
	}

	/**
	 * @param string $api_key_ya
	 *
	 * @return ResponseInterface
	 */
	public function saveApiKeyYa(string $api_key_ya)
	{
		$this->options->save([
			'wc_esl_shipping' => [
				'api_key_ya' => $api_key_ya
			]
		]);

		return $this->json([
			'status' => 'success',
			'msg'    => __('Ключ виджета успешно сохранён', 'eshoplogisticru'),
			'data'   => $this->options->getOption('wc_esl_shipping_widget_key_ya')
		]);
	}

	/**
	 * @param string $secretCode
	 *
	 * @return ResponseInterface
	 */
	public function saveWidgetSecretCode($secretCode) {
		if(empty($secretCode)) return $this->json(['status' => 'error', 'msg' => __('Секретный код пустой', 'eshoplogisticru')]);

		$this->options->save([
			'wc_esl_shipping' => [
				'widget_secret_code' => $secretCode
			]
		]);

		return $this->json([
			'status' => 'success',
			'msg'    => __('Секретный код успешно сохранён', 'eshoplogisticru'),
			'data'   => $this->options->getOption('wc_esl_shipping_widget_secret_code')
		]);
	}

	/**
	 * @param string $key
	 *
	 * @return ResponseInterface
	 */
	public function saveWidgetKey($key) {
		if(empty($key)) return $this->json(['status' => 'error', 'msg' => __('Ключ виджета пустой', 'eshoplogisticru')]);

		$this->options->save([
			'wc_esl_shipping' => [
				'widget_key' => $key
			]
		]);

		return $this->json([
			'status' => 'success',
			'msg'    => __('Ключ виджета успешно сохранён', 'eshoplogisticru'),
			'data'   => $this->options->getOption('wc_esl_shipping_widget_key')
		]);
	}

	/**
	 * @param string $key
	 *
	 * @return ResponseInterface
	 */
	public function saveWidgetBut($key) {
		if(empty($key)) return $this->json(['status' => 'error', 'msg' => __('Название пустое', 'eshoplogisticru')]);

		$this->options->save([
			'wc_esl_shipping' => [
				'widget_but' => $key
			]
		]);

		return $this->json([
			'status' => 'success',
			'msg'    => __('Название виджета успешно сохранено', 'eshoplogisticru'),
			'data'   => $this->options->getOption('wc_esl_shipping_widget_but')
		]);
	}

	/**
	 * @param string $key
	 *
	 * @return ResponseInterface
	 */
	public function saveAddForm($key) {
		if(empty($key)) return $this->json(['status' => 'error', 'msg' => __('Название пустое', 'eshoplogisticru')]);

		$this->options->save([
			'wc_esl_shipping' => [
				'add_form' => $key
			]
		]);

		return $this->json([
			'status' => 'success',
			'msg'    => __('Доп. настройки успешно сохранены', 'eshoplogisticru'),
			'data'   => $this->options->getOption('wc_esl_shipping_add_form')
		]);
	}

	/**
	 * @param string $key
	 *
	 * @return ResponseInterface
	 */
	public function saveExportForm($key) {
		if(empty($key)) return $this->json(['status' => 'error', 'msg' => __('Название пустое', 'eshoplogisticru')]);

        try {
            foreach ($key as $name => $value) {
                if (\eshoplogistic\WCEshopLogistic\Helpers\PlaceDimensions::isSettingsKey($name)) {
                    \eshoplogistic\WCEshopLogistic\Helpers\PlaceDimensions::validate($value);
                }
            }
        } catch (\InvalidArgumentException $e) {
            return $this->json(['status' => 'error', 'msg' => $e->getMessage()]);
        }

		$this->options->save([
			'wc_esl_shipping' => [
				'export_form' => $key
			]
		]);

		return $this->json([
			'status' => 'success',
			'msg'    => __('Данные по выгрузке успешно сохранены', 'eshoplogisticru'),
			'data'   => $this->options->getOption('wc_esl_shipping_export_form')
		]);
	}

	/**
	 * @param string $key
	 *
	 * @return ResponseInterface
	 */
	public function saveAddFieldForm($addField) {
		if(empty($addField)) return $this->json(['status' => 'error', 'msg' => __('Название пустое', 'eshoplogisticru')]);

		$this->options->save([
			'wc_esl_shipping' => [
				'add_field_form' => $addField
			]
		]);

		return $this->json([
			'status' => 'success',
			'msg'    => __('Данные по выгрузке успешно сохранены', 'eshoplogisticru'),
			'data'   => $this->options->getOption('wc_esl_shipping_add_field_form')
		]);
	}

	/**
	 * @param string $data
	 *
	 * @return ResponseInterface
	 */
	public function unloadingSend(array $data): ResponseInterface
	{

		return $this->json([
			'status' => 'success',
			'msg'    => __('Выгрузка завершена', 'eshoplogisticru'),
			'data'   => ''
		]);
	}

	/**
	 * @param array $data
	 *
	 * @return array|bool
	 */
	private function validate($data)
	{
		$errors = [];

		return $errors ? $errors : true;
	}
}