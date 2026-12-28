<?php
namespace eshoplogistic\WCEshopLogistic\Cron;

use eshoplogistic\WCEshopLogistic\Classes\Plugin;
use eshoplogistic\WCEshopLogistic\DB\OptionsRepository;
use eshoplogistic\WCEshopLogistic\Helpers\EslLogger;
use eshoplogistic\WCEshopLogistic\Modules\UnloadingOrder;

if ( ! defined( 'WPINC' ) ) {
	die;
}


class UnloadingCron
{

	public $addForm;

	public function init()
	{
		//wp_clear_scheduled_hook( 'esl_update_status_cron' );
		$optionsRepository = new OptionsRepository();
		$this->addForm = $optionsRepository->getOption('wc_esl_shipping_add_form');

		// Плагин выключен в настройках - опрос статусов не планируется (раньше ходил в API и так).
		$pluginEnabled = $optionsRepository->getOption('wc_esl_shipping_plugin_enable') === '1';

		if($pluginEnabled && isset($this->addForm['cronStatusEnable']) && $this->addForm['cronStatusEnable'] == 'true'){
			add_filter( 'cron_schedules', [$this, 'cron_esl_custom_min']);

			if( ! wp_next_scheduled( 'esl_update_status_cron' ) )
				wp_schedule_event( time(), 'esl_custom_min', 'esl_update_status_cron');

			add_action( 'esl_update_status_cron', [$this, 'updateStatus'] );
		}else{
			wp_clear_scheduled_hook( 'esl_update_status_cron' );
		}

	}

	public function updateStatus(){

		// Аккаунт заблокирован, нет ключа API и т.п. - в API не ходим (задание остаётся в расписании).
		if (!(new Plugin())->isEnable()) {
			EslLogger::debug('[ESL cron] опрос статусов пропущен: плагин неактивен');
			return false;
		}

		$unloading = new UnloadingOrder();
		//$wpStatuses = $unloading->getStatusWp();
		$wpStatusesKeys = array();
		if(isset($this->addForm['statusEnd'])){
			$wpStatusesKeys = $this->addForm['statusEnd'];
		}

		if(!$wpStatusesKeys)
			return false;

		$args = array(
			'status' => $wpStatusesKeys,
			'limit' => -1
		);
		$orders = wc_get_orders( $args );

		foreach ($orders as $order){
			$orderShippings = $order->get_shipping_methods();
			$orderId = $order->get_id();
			$orderShipping = array();

			foreach ($orderShippings as $key=>$item){
				$orderShipping = array(
					'id' => $item->get_method_id(),
					'name' => $item->get_method_title(),
				);
			}
			// Заказ без способа доставки - опрашивать нечего.
			if (empty($orderShipping['id']))
				continue;

			$checkDelivery = stripos($orderShipping['id'], WC_ESL_PREFIX);
			if($checkDelivery === false)
				continue;

			$checkName = $unloading->getMethodByName($orderShipping['name']);
			if(!$checkName['name'])
				continue;

            $orderShippings = $order->get_shipping_methods();
            $shippingMethod = array();
            $shippingId = false;
            foreach ($orderShippings as $key=>$item){
                $shippingId = $item->get_id();
                $shippingMethod = wc_get_order_item_meta( $shippingId , 'esl_shipping_methods', $single = true );
                $shippingMethod = json_decode($shippingMethod, true);
            }

            $tracking = false;
            if(isset($shippingMethod['answer']['state']['number'])){
                $trackId = $shippingMethod['answer']['state']['number'];
                $tracking = $unloading->infoOrder($orderId, $checkName['name'], 'tracking', ['track' => $trackId]);
            }

			$status = $unloading->infoOrder($orderId, $checkName['name']);

			if(isset($status['success']) && $status['success'] === false){
				$result = $status['data']['messages'] ?? 'Ошибка при получении данных';
			}else{
				$result = $unloading->updateStatusById($status, $orderId);
			}
            if(isset($tracking['success']) && $tracking['success'] === false){
                $resultTrack = $tracking['data']['messages'] ?? 'Ошибка при получении данных';
            }else{
                if(isset($tracking['status']['name']) && $shippingId){
                    wc_update_order_item_meta($shippingId, 'Статус заказа', $tracking['status']['name']);

                    if($shippingMethod){
                        $shippingMethod['tracking'] = $tracking;
                        $jsonArr = json_encode($shippingMethod, JSON_UNESCAPED_UNICODE);
                        wc_update_order_item_meta($shippingId, 'esl_shipping_methods', $jsonArr);
                    }
                }
            }

			if (in_array($checkName['name'], ['pecom', 'baikal'], true) && is_array($status) && empty($status['data']['errors'])
				&& empty($status['state']['errors']) && ($status['success'] ?? true) !== false) {
				$unloading->saveTrackingFromStatus($orderId, $status);
			}

			EslLogger::info( '[ESL updateStatus] order_id=' . $orderId, array(
				'source' => 'esl-info-cron-status',
				'status'  => $status,
			) );
		}

	}

	public function cron_esl_custom_min( $schedules ) {
		$timeMin = 180;
		if(isset($this->addForm['cronStatusTime'])){
			$timeMin = (int)$this->addForm['cronStatusTime'];
		}
        if($timeMin < 60)
            $timeMin = 60;

		$schedules['esl_custom_min'] = array(
			'interval' => 60 * $timeMin,
			'display' => 'ESL - Интервал выбранный пользователем'
		);
		return $schedules;
	}
}
