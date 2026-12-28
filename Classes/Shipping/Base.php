<?php

namespace eshoplogistic\WCEshopLogistic\Classes\Shipping;

use eshoplogistic\WCEshopLogistic\Helpers\SenderCities;

if ( ! defined( 'ABSPATH' ) ) exit;

use eshoplogistic\WCEshopLogistic\Api\EshopLogisticApi;
use eshoplogistic\WCEshopLogistic\DB\OptionsRepository;
use eshoplogistic\WCEshopLogistic\Http\WpHttpClient;
use eshoplogistic\WCEshopLogistic\Modules\Shipping;
use eshoplogistic\WCEshopLogistic\Services\SessionService;
use eshoplogistic\WCEshopLogistic\Services\CalculationService;
use eshoplogistic\WCEshopLogistic\Models\CheckoutOrderData;
use eshoplogistic\WCEshopLogistic\Helpers\ShippingHelper;
use eshoplogistic\WCEshopLogistic\Helpers\ConflictPluginsHelper;
use eshoplogistic\WCEshopLogistic\Helpers\EslLogger;
use eshoplogistic\WCEshopLogistic\Helpers\FramePrice;

class Base extends \WC_Shipping_Method
{
	protected $city_code;

	protected $type;

	/**
	 * Constructor for your shipping class
	 *
	 * @access public
	 * @return void
	 */
	public function __construct( $instance_id = 0 )
	{
		parent::__construct( $instance_id );

		$this->supports          = array(
			'shipping-zones',
			'instance-settings',
			'instance-settings-modal',
		);
	}

	/**
	 * Always return shipping method is available
	 *
	 * @param array $package Shipping package.
	 * @return bool
	 */
	public function is_available( $package )
	{
		$is_available = true;
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- mirrors WooCommerce core's own hook name (WC_Shipping_Method::is_available()), must not be prefixed.
		return apply_filters( 'woocommerce_shipping_' . $this->id . '_is_available', $is_available, $package, $this );
	}

	/**
	 * Init your settings
	 *
	 * @access public
	 * @return void
	 */
	function init()
	{
		// Load the settings API
		$this->init_form_fields(); // This is part of the settings API. Override the method to add your own settings
		$this->init_settings(); // This is part of the settings API. Loads settings you previously init.

		// Save settings in admin if you have any defined
		add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Define settings field for this shipping
	 *
	 * @return void
	 */
	function init_form_fields() {
		$shippingHelper = new ShippingHelper();
		$slug = $shippingHelper->getSlugMethod($this->id);
		$options = $this->getOptionMethod($slug);
		$typeMethod = $shippingHelper->getTypeMethod($this->id);

		$typeMethodTitle = ($typeMethod === 'terminal') ? 'Доставка до пункта выдачи' : 'Доставка курьером';
		$defaultTitle = isset( $options['name'] ) ? $options['name'] . ': ' . $typeMethodTitle : '';

		$formFields = array(
			'title' => array(
				'title' => __('Название', 'eshoplogisticru'),
				'type' => 'text',
				'description' => __('Вы можете изменить название метода доставки, которое будет отображаться пользователям', 'eshoplogisticru'),
				'default' => $defaultTitle
			),
		);

		if($slug == 'custom'){
			$option = $this->getOptionMethod($slug);
			$optionsRepository = new OptionsRepository();
			$services = $optionsRepository->getOption('wc_esl_shipping_account_services');
			$optionCustom = array();
			foreach($services as $key => $service){
				$exCustom = explode('-', $key);
				if($exCustom[0] == 'custom' && $service[$typeMethod]){
					$optionCustom[$key] = $service['name'];
				}
			}
			$formFields['custom'] = array(
				'title' => __('Кастомная доставка', 'eshoplogisticru'),
				'type' => 'select',
				'options' => $optionCustom,
				'description' => __('Выберите тип кастомной доставки, которую вы создали в кабинете eShopLogistic', 'eshoplogisticru'),
			);
		}

        $formFields['sender_city'] = [
            'title' => __('Город-отправитель', 'eshoplogisticru'),
            'type' => 'select',
            'default' => '',
            'options' => SenderCities::getOptions((get_option($this->get_instance_option_key(), [])['sender_city'] ?? '')),
            'description' => __('Список городов задаётся в общих настройках eShopLogistic. В режиме виджета город выбирает покупатель.', 'eshoplogisticru'),
        ];
		$this->instance_form_fields = $formFields;
	}

	/**
	 * calculate_shipping function.
	 *
	 * @access public
	 * @param mixed $package
	 */
	public function calculate_shipping( $package = array() )
	{
		// Не гейтим на is_checkout(): WooCommerce кеширует посчитанные тарифы в сессии по
		// хешу пакета (город + состав корзины) вне зависимости от того, какая страница их
		// запросила. is_checkout() ненадёжен как гейт здесь — при гидратации блока чекаута
		// WooCommerce Blocks вызывает Store API контроллер напрямую в PHP, минуя REST-диспетчер
		// (REST_REQUEST не выставляется), и is_checkout() там может быть false; если тариф
		// в этот момент не посчитается, в кеше навсегда осядет пакет без ESL-метода, и он не
		// появится больше нигде для этого сочетания город+корзина, пока хеш не изменится.
		$optionsRepository = new OptionsRepository();
		$frameEnable = $optionsRepository->getOption('wc_esl_shipping_frame_enable');
		if($frameEnable)
		{
			$rate = $this->calculate_shipping_frame($package);
		}else{
			$rate = $this->calculate_shipping_basic($package);
		}

		if($rate)
			$this->add_rate( $rate );
	}


	public function calculate_shipping_basic($package): array {
		$cost = 0;
		$service = $this->getSlug();
		$sessionService = new SessionService();
		$optionsRepository = new OptionsRepository();
		$shippingHelper = new ShippingHelper();


		$paymentMethods = $optionsRepository->getOption('wc_esl_shipping_payment_methods');
		$payment = isset($paymentMethods[WC()->session->chosen_payment_method]) ? $paymentMethods[WC()->session->chosen_payment_method] : '';

		$postRequest = [];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WooCommerce checkout request context, sanitized via sanitize_text_field
		$postData = isset($_POST['post_data']) ? sanitize_text_field(wp_unslash($_POST['post_data'])) : '';
		parse_str($postData, $postRequest);

		$mode = 'billing';
		if(isset($postRequest['ship_to_different_address'])) $mode = 'shipping';

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checkout request context.
		if(isset($_POST['calc_shipping'])) $mode = 'billing';

		$modeState = $sessionService->get($mode) ? $sessionService->get($mode) : [];
		$avalaibleServices = isset($modeState['services']) ? $modeState['services'] : [];
		if($mode === 'shipping'){
			$adress = isset($postRequest['shipping_address_1']) ? $postRequest['shipping_address_1'] : '';
		}else{
			$adress = isset($postRequest['billing_address_1']) ? $postRequest['billing_address_1'] : '';
		}
		$cityName = isset($modeState['city']) ? $modeState['city'] : '';
		$cityFias = isset($modeState['fias']) ? $modeState['fias'] : '';

		$apiKey = $optionsRepository->getOption('wc_esl_shipping_api_key');
		$senderCity = SenderCities::getByFias($this->get_option('sender_city', ''));
		$cityFrom = $senderCity ? $senderCity['fias'] : '';
		$cityTo = isset($avalaibleServices[$service]) ? $avalaibleServices[$service] : $cityFias;
		$shippingMethods = $sessionService->get('shipping_methods') ? $sessionService->get('shipping_methods') : [];

		$deliveryMethods = $sessionService->get($mode) ? $sessionService->get($mode) : [];
		$shippingMethodsRequest = isset($postRequest['shipping_method0']) ? $postRequest['shipping_method0'] : '';

		$adressRequired = $shippingHelper->getAdressRequired($service, $shippingMethodsRequest);

		if(!$cityTo){
			$eshopLogisticApi = new EshopLogisticApi(new WpHttpClient());
			$wpCity = isset($package['destination']['city'])?$package['destination']['city']:'';
			$searchDefault = $eshopLogisticApi->search($wpCity);
			$searchDefault = $searchDefault->data();

			if(isset($searchDefault[0]['fias'])){
				$cityTo = $searchDefault[0]['fias'];
				$cityName = $searchDefault[0]['name'];
			}else{
				$ip = $shippingHelper->get_the_user_ip();
				$ipCity = $eshopLogisticApi->geo($ip);
				if(isset($ipCity[0])){
					$cityToTmp = $ipCity[0];
					$cityTo = isset($cityToTmp['services'][$service]) ? $cityToTmp['services'][$service] : $cityToTmp['fias'];
					$cityName = $ipCity[0]['name'];
				}
			}
		}

		try {
			if(!$apiKey) throw new \Exception(__("API ключ не установлен", 'eshoplogisticru'));
			//if(!$payment) throw new \Exception(__("Метод оплаты не установлен", 'eshoplogisticru'));
			//if(!$cityFrom) throw new \Exception(__("Город отправки не установлен", 'eshoplogisticru'));
			if(!$cityTo) throw new \Exception(__("Город доставки не установлен", 'eshoplogisticru'));

			$data = new CheckoutOrderData($package['contents']);

			if($service == 'custom'){
				$settingsService = $this->instance_settings;
				if(isset($settingsService['custom']) && $settingsService['custom']){
					$service = $settingsService['custom'];
					$this->id = WC_ESL_PREFIX . $settingsService['custom']. '_' . $this->type;
				}
			}

			$cacheKey = WC_ESL_PREFIX . md5(
				$data->getHash() . '_' . $apiKey . '_' . $cityTo . '_' . $cityFrom . '_' . $payment . '_' . $service
			);

			$response = get_transient($cacheKey);

			if(false === $response || (isset($adressRequired['adress_required']) && $adressRequired['adress_required'])) {
				$calculationService = new CalculationService();

				$response = $calculationService->calculate(
					$service,
					$data,
					$cityFrom,
					$cityTo,
					$payment,
					$adress,
					$cityName
				);

				set_transient($cacheKey, $response, HOUR_IN_SECONDS);
			}

			if(
				isset($response[$this->getType()]) &&
				!empty($response[$this->getType()])
			) {
				$shippingMethods[$this->get_rate_id()] = $response[$this->getType()];
				$shippingMethods[$this->get_rate_id()]['sender_fias'] = $cityFrom;
                $shippingMethods[$this->get_rate_id()]['debug'] = ( $response['debug'] ?? [] );
				$cost = isset($response[$this->getType()]['price']) ? $response[$this->getType()]['price'] : 0;
				if(is_array($cost))
					$cost = isset($response[$this->getType()]['price']['value']) ? $response[$this->getType()]['price']['value'] : $cost;

				//Костыль для оброботки конфликтов с другими плагинами(WOOCS)
				$conflict = new ConflictPluginsHelper();
				$cost = $conflict->init($cost);

				switch($this->getType()) {
					case 'terminal':
						if(isset($response['terminals'])) {
							$shippingMethods[$this->get_rate_id()]['terminals'] = $response['terminals'];
						}
						break;

					case 'door':
						break;

					default:
						break;
				}

				if(isset($response['comments']) && is_string($response['comments'])) {
					$shippingMethods[$this->get_rate_id()]['comments'] = ($shippingMethods[$this->get_rate_id()]['comments'])?$shippingMethods[$this->get_rate_id()]['comments'].' '.$response['comments']:$response['comments'];
				}
			} else {
				unset($shippingMethods[$this->get_rate_id()]);
			}
		} catch(\Exception $e) {
			unset($shippingMethods[$this->get_rate_id()]);

			EslLogger::debug( '[ESL calculate_shipping_basic] ' . $e->getMessage() );
		}

		$sessionService->set('shipping_methods', $shippingMethods);

		$labelTitle =  str_replace(':',' -',$this->title);
		$labelDescription = $this->method_description;
		$pluginEnableShippingPrice = $optionsRepository->getOption('wc_esl_shipping_plugin_enable_price_shipping');
		if(!$pluginEnableShippingPrice){
			$currency_code = get_woocommerce_currency();
			$currency_symbol = get_woocommerce_currency_symbol( $currency_code );
			$labelTitle = str_replace(':',' -',$this->title).' - '.$cost. ' '.$currency_symbol;
			$cost = 0;
		}
		if(isset($adressRequired['adress_required']) && $adressRequired['adress_required'] && !$adressRequired['current']){
			$cost = 0;
			$labelTitle = str_replace(':',' -',$this->title).' - '.$labelDescription;
		}

		// В режиме «цена в названии» (опция выключена) цена уже дописана в label, а $cost
		// обнулён намеренно — «: Бесплатно» здесь противоречило бы показанной цене.
		if($cost === 0 && $pluginEnableShippingPrice)
			$labelTitle = $labelTitle.': Бесплатно';

		if(isset($shippingMethods[$this->get_rate_id()]['time']['value']))
			$labelTitle = $labelTitle.'. Срок доставки - '.$shippingMethods[$this->get_rate_id()]['time']['value'].' '.$shippingMethods[$this->get_rate_id()]['time']['unit'];

		$rate = array(
			'id' => $this->get_rate_id(),
            'meta_data' => ['esl_shipping_methods' => wp_json_encode($shippingMethods[$this->get_rate_id()] ?? [])],
			'label' => $labelTitle,
			'cost' => $cost,
			'package' => $package
		);

		return $rate;
	}

	public function calculate_shipping_frame($package){

		$nameDelivery = [
			'terminal' => 'пункт выдачи заказа',
			'door' => 'курьер'
		];
		$sessionService = new SessionService();
		$optionsRepository = new OptionsRepository();

		$postRequest = [];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WooCommerce checkout request context, sanitized via sanitize_text_field
		$postData = isset($_POST['post_data']) ? sanitize_text_field(wp_unslash($_POST['post_data'])) : '';
		parse_str($postData, $postRequest);

		$mode = 'billing';
		if(isset($postRequest['ship_to_different_address'])) $mode = 'shipping';

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checkout request context.
		if(isset($_POST['calc_shipping'])) $mode = 'billing';

		$sessionService->set('mode_shipping', $mode);
		$shippingFrame = $sessionService->get('esl_shipping_frame') ? $sessionService->get('esl_shipping_frame') : 0;
		$widgetCityEsl = $sessionService->get($mode) ? $sessionService->get($mode) : '';

		// В некоторых сценариях данные из сессии могут приходить сериализованной строкой.
		if ( is_string( $shippingFrame ) ) {
			$shippingFrame = maybe_unserialize( $shippingFrame );
		}

		if ( is_string( $widgetCityEsl ) ) {
			$widgetCityEsl = maybe_unserialize( $widgetCityEsl );
		}

		$widgetPaymentSelected = $sessionService->get('esl_shipping_selected_payment') ? $sessionService->get('esl_shipping_selected_payment') : '';
		$sessionService->set('esl_shipping_selected_payment', ( $postRequest['payment_method'] ?? '' ));
		$paymentCalc = '';
		$paymentCalcTmp = $optionsRepository->getOption('wc_esl_shipping_add_form');
		if(isset($paymentCalcTmp['paymentCalc']) && $paymentCalcTmp['paymentCalc'] == 'true')
			$paymentCalc = $paymentCalcTmp['paymentCalc'];

		if($paymentCalc == 'true' && $widgetPaymentSelected && isset($postRequest['payment_method']) && $postRequest['payment_method'] && $postRequest['payment_method'] !== $widgetPaymentSelected){
			$shippingFrame = '';
			$sessionService->set('esl_shipping_frame', '');
		}

		$cost = 0;
		if(isset($this->instance_settings['title']) && $this->instance_settings['title']){
			$labelTitle = $this->instance_settings['title'];
		}else{
			$labelTitle = $this->title;
		}

		$pluginEnableShippingPrice = $optionsRepository->getOption('wc_esl_shipping_plugin_enable_price_shipping');

		$canApplyFrameLabel = $this->canApplyFrameSelectionForContext( $shippingFrame, $widgetCityEsl );

		if( $canApplyFrameLabel ){
			if(isset($shippingFrame['name']) && isset($shippingFrame['price'])){
				$labelTitle = $shippingFrame['name'];
				if($shippingFrame['mode'])
					$labelTitle = $labelTitle.' - '.$nameDelivery[$shippingFrame['mode']];

				if($shippingFrame['time'])
					$labelTitle = $labelTitle.'. Срок доставки - '.$shippingFrame['time'];

				// Цену прислал браузер - не ниже расчёта сервера (Helpers\FramePrice).
				$framePrice = FramePrice::trusted($shippingFrame, $widgetCityEsl, $shippingFrame['price']['value'] ?? 0);
				if($framePrice === 0 && $pluginEnableShippingPrice)
					$labelTitle = $labelTitle.': Бесплатно';
				else
					$cost = $framePrice;
			}
		}

		if(!$pluginEnableShippingPrice){
			$currency_code = get_woocommerce_currency();
			$currency_symbol = get_woocommerce_currency_symbol( $currency_code );

			$labelTitle = str_replace(':',' -',$labelTitle).' - '.$cost. ' '.$currency_symbol;
			$cost = 0;
		}

		$frameMethodData = self::getFrameCalculationData($shippingFrame, $widgetCityEsl);
		if($frameMethodData){
			$shippingMethods = $sessionService->get('shipping_methods') ? $sessionService->get('shipping_methods') : [];
			$shippingMethods[$this->id]['sender_fias'] = $frameMethodData['sender_fias'];
			$shippingMethods[$this->id]['debug'] = $frameMethodData['debug'];
			$shippingMethods[$this->id]['data']['terminal'] = $frameMethodData['data']['terminal'];
			$shippingMethods[$this->id]['data']['door'] = $frameMethodData['data']['door'];
			$shippingMethods[$this->id]['data']['tariffs'] = $frameMethodData['data']['tariffs'];
			$sessionService->set('shipping_methods', $shippingMethods);
		}

		if($cost === 0){
			$package = array();
		}

		$rate = array(
			'id' => $this->id,
			'label' => $labelTitle,
			'cost' => $cost,
			'package' => $package
		);

		return $rate;
	}

	/**
	 * Данные расчёта виджета (debug + data.terminal/door/tariffs) для frame-метода из
	 * transient'а, который пишет WidgetController::ApiQuery() при widget/calculation
	 * (с запасной копией в сессии на случай истечения transient'а).
	 * Используется и при расчёте ставки, и при сохранении заказа (OrderCreator), если
	 * сессионный ключ shipping_methods уже был сброшен предыдущим заказом, а WooCommerce
	 * не пересчитал доставку (закэшированные ставки пакета) — без этого в заказ не
	 * попадает esl_shipping_methods и в форме выгрузки пустой тариф.
	 *
	 * @return array|null
	 */
	public static function getFrameCalculationData( $shippingFrame, $widgetCityEsl ) {
		if ( is_string( $shippingFrame ) ) {
			$shippingFrame = maybe_unserialize( $shippingFrame );
		}
		if ( is_string( $widgetCityEsl ) ) {
			$widgetCityEsl = maybe_unserialize( $widgetCityEsl );
		}

        if (is_array($shippingFrame) && !empty($shippingFrame['from']) && !SenderCities::getByFias($shippingFrame['from'])) return null;
		$optionsRepository = new OptionsRepository();
		$cacheJson = array(
			'city' => ( is_array( $widgetCityEsl ) ? ( $widgetCityEsl['fias'] ?? '' ) : '' ),
			'key' => $optionsRepository->getOption('wc_esl_shipping_api_key_wcart'),
			'service' => ( is_array( $shippingFrame ) ? ( $shippingFrame['key'] ?? '' ) : '' )
		);
		if (is_array($shippingFrame) && !empty($shippingFrame['from'])) $cacheJson['from'] = $shippingFrame['from'];
		$cache_key  = md5('widget/calculation'.json_encode($cacheJson));
		$cache_data = get_transient( $cache_key );

		// Transient живёт WidgetController::CACHE_TTL (1 ч), а покупатель может оформить заказ
		// гораздо позже выбора доставки. Поэтому держим копию последнего расчёта в сессии
		// WooCommerce (живёт до 48 ч) и берём её, если transient уже истёк — при условии, что
		// город и служба те же (совпадает ключ кэша).
		$sessionCopyKey = 'esl_frame_calculation';
		try {
			$sessionService = new SessionService();
			if ( $cache_data && is_array( $cache_data ) ) {
				$sessionService->set( $sessionCopyKey, array( 'cache_key' => $cache_key, 'data' => $cache_data ) );
			} else {
				$sessionCopy = $sessionService->get( $sessionCopyKey );
				if ( is_array( $sessionCopy ) && ( $sessionCopy['cache_key'] ?? '' ) === $cache_key && is_array( $sessionCopy['data'] ?? null ) ) {
					$cache_data = $sessionCopy['data'];
				}
			}
		} catch ( \Exception $e ) {
			// Сессия WooCommerce не инициализирована — работаем только с transient'ом.
		}

		if ( ! $cache_data || ! is_array( $cache_data ) ) {
			return null;
		}

		return array(
            'sender_fias' => is_array($shippingFrame) ? ($shippingFrame['from'] ?? '') : '',
			'debug' => ( $cache_data['debug'] ?? [] ),
			'data'  => array(
				'terminal' => ( $cache_data['data']['terminal'] ?? [] ),
				'door'     => ( $cache_data['data']['door'] ?? [] ),
				// Полный список тарифов по каждому типу доставки (не только "лучший" по цене) —
				// нужен, чтобы форма выгрузки заказа могла показать именно тот тариф, который
				// покупатель выбрал во всплывающем окне "Выберите тариф" виджета, а не автоматически
				// самый дешёвый (см. Classes/Shipping/ExportFileds.php::resolveOrderTariff()).
				'tariffs'  => ( $cache_data['data']['tariffs'] ?? [] ),
			),
		);
	}

	private function canApplyFrameSelectionForContext( $shippingFrame, $widgetCityEsl ): bool
	{
		if ( ! is_array( $shippingFrame ) || ! isset( $shippingFrame['name'], $shippingFrame['price'] ) ) {
			return false;
		}

        if (($shippingFrame['from'] ?? '') !== SenderCities::getSelected()) return false;
		$frameCityRaw = isset( $shippingFrame['city'] ) ? (string) $shippingFrame['city'] : '';
		$modeCityRaw  = ( is_array( $widgetCityEsl ) && isset( $widgetCityEsl['city'] ) ) ? (string) $widgetCityEsl['city'] : '';
		$frameCity    = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $frameCityRaw ) ) : strtolower( trim( $frameCityRaw ) );
		$modeCity     = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $modeCityRaw ) ) : strtolower( trim( $modeCityRaw ) );

		// Legacy flow usually has full city context; Blocks recalculation can be triggered
		// before city fields are fully synced, so empty city on either side is accepted.
		return $frameCity === '' || $modeCity === '' || $frameCity === $modeCity;
	}

	public function getSlug()
	{
		$idWithoutPrefix = explode(WC_ESL_PREFIX, $this->id)[1];

		return explode('_', $idWithoutPrefix)[0];
	}

	public function getType()
	{
		$idWithoutPrefix = explode(WC_ESL_PREFIX, $this->id)[1];

		return explode('_', $idWithoutPrefix)[1];
	}

	protected function getOptionMethod($slug)
	{
		if(empty($slug)) return null;

		$optionsRepository = new OptionsRepository();
		$services = $optionsRepository->getOption('wc_esl_shipping_account_services');

		if(!isset($services[$slug])) return null;

		return $services[$slug];
	}
}
