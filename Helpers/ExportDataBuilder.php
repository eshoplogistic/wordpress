<?php

namespace eshoplogistic\WCEshopLogistic\Helpers;

use eshoplogistic\WCEshopLogistic\Api\EshopLogisticApi;
use eshoplogistic\WCEshopLogistic\Classes\Shipping\ExportFileds;
use eshoplogistic\WCEshopLogistic\Classes\View;
use eshoplogistic\WCEshopLogistic\DB\OptionsRepository;
use eshoplogistic\WCEshopLogistic\Http\WpHttpClient;
use eshoplogistic\WCEshopLogistic\Modules\UnloadingOrder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Данные выгрузки заказа в ТК — общий источник для формы «Выгрузить заказ» и автовыгрузки
 * (порт идеи Helpers\ExportDataBuilder модуля Битрикс 4.1.34).
 *
 * - create() считает всё, что форма показывает по умолчанию: служба и тип доставки, адрес и
 *   ПВЗ, регион/город/ФИАС из расчёта, поля ТК (ExportFileds), доп. услуги, данные аккаунта.
 *   Раньше это считал UnloadingOrder::esl_form_in_admin_bar() — теперь он только проверяет
 *   страницу и выводит renderForm().
 * - renderForm() — та же разметка формы (views/unloading-form.php), что видит менеджер.
 * - toRequest() — данные, которые ушли бы на сервер, если бы менеджер открыл форму и сразу
 *   нажал «Выгрузить»: поля читаются из той же разметки, к ним применяется начальное состояние
 *   JS формы (settings_unloading.js: тип доставки, способ отгрузки, правила ТК, «взять оплату»),
 *   затем сборка как serializeArray()+serializeControls() и та же очистка, что в
 *   Ajax::unloadingEnable(). Поэтому автовыгрузка не может разойтись с формой: новое поле в
 *   шаблоне попадает в оба места сразу. При правке правил видимости в settings_unloading.js
 *   правьте и applyFormScripts() (QA-скилл сверяет toRequest() с запросом браузера).
 * - getFormFields() — поля формы с признаками disabled/hidden для серверной проверки
 *   (ExportValidator).
 */
class ExportDataBuilder {

	/** @var \WC_Order */
	private $order;
	/** @var array esl_shipping_methods позиции доставки */
	private $shippingMethods = array();
	/** @var array ['name' => код ТК, 'type' => door|terminal] */
	private $typeMethod = array();
	/** @var int */
	private $orderShippingId = 0;
	/** @var array данные для views/unloading-form.php (ключи wc_esl_*) */
	private $viewData = array();
	/** @var array|null кэш getFormFields() */
	private $fields = null;

	private function __construct() {
	}

	/**
	 * @param int  $orderId
	 * @param bool $withApi запрашивать доп. услуги и данные аккаунта (как форма). Без них в форме
	 *                      нет вкладки доп. услуг и галки «Почтальон».
	 * @return self|null null — заказ не найден или доставка не eShopLogistic / служба не определена
	 */
	public static function create( $orderId, $withApi = true ) {
		$order = wc_get_order( $orderId );
		if ( ! $order ) {
			return null;
		}

		$unloading = new UnloadingOrder();

		$orderShippings = $order->get_shipping_methods();
		if ( ! $orderShippings ) {
			return null;
		}

		// Проверки, как были в esl_form_in_admin_bar(): метод плагина и служба по названию.
		$check = array();
		foreach ( $orderShippings as $item ) {
			$check = array(
				'id'   => $item->get_method_id(),
				'name' => $item->get_method_title(),
			);
		}
		if ( stripos( (string) $check['id'], WC_ESL_PREFIX ) === false ) {
			return null;
		}
		$checkName = $unloading->getMethodByName( $check['name'] );
		if ( empty( $checkName['name'] ) ) {
			return null;
		}

		$self        = new self();
		$self->order = $order;

		$orderData         = $order->get_data();
		$orderItems        = $order->get_items();
		$address           = $order->get_address();
		// Контакты берём из платёжного адреса, город назначения — из адреса доставки.
		$address['city']    = $order->get_shipping_city() ?: ( $address['city'] ?? '' );
		$addressShipping    = $order->get_shipping_address_1();
		$optionsRepository  = new OptionsRepository();
		$apiKey             = $optionsRepository->getOption( 'wc_esl_shipping_api_key' );
		$exportFormSettings = $optionsRepository->getOption( 'wc_esl_shipping_export_form' );

		$orderShipping = array();
		foreach ( $orderShippings as $item ) {
			$shippingMethod        = wc_get_order_item_meta( $item->get_id(), 'esl_shipping_methods', true );
			$decodedMethod         = is_array( $shippingMethod ) ? $shippingMethod : json_decode( (string) $shippingMethod, true );
			$self->shippingMethods = is_array( $decodedMethod ) ? $decodedMethod : array();

			$orderShipping = array(
				'id'    => $item->get_method_id(),
				'name'  => $item->get_name(),
				'title' => $item->get_method_title(),
				'total' => $item->get_total(),
				'tax'   => $item->get_total_tax(),
			);
		}

		if ( stripos( (string) $orderShipping['id'], WC_ESL_PREFIX ) === false ) {
			return null;
		}

		$shippingHelper = new ShippingHelper();
		if ( $orderShipping['id'] === 'wc_esl_frame_mixed' ) {
			$typeMethod = $unloading->getMethodByName( $orderShipping['name'] );
		} else {
			$services            = $optionsRepository->getOption( 'wc_esl_shipping_account_services' );
			$slug                = $shippingHelper->getSlugMethod( $orderShipping['id'] );
			$options             = ( ! empty( $slug ) && isset( $services[ $slug ] ) ) ? $services[ $slug ] : null;
			$nameCurrectDelivery = $options['name'] ?? null;
			$typeMethodTitle     = $shippingHelper->getTypeMethod( $orderShipping['id'] );
			$idWithoutPrefix     = explode( WC_ESL_PREFIX, $orderShipping['id'] )[1];
			$idWithoutPrefix     = explode( '_', $idWithoutPrefix )[0];
			if ( $idWithoutPrefix ) {
				$nameCurrectDelivery = $idWithoutPrefix;
			}

			$typeMethod = array(
				'name' => $nameCurrectDelivery,
				'type' => $typeMethodTitle,
			);
		}
		$self->typeMethod = $typeMethod;

		$cutAddressShipping = array(
			'terminal'         => '',
			'terminal_address' => '',
		);
		if ( $typeMethod['type'] === 'door' ) {
			$cutAddressShipping = $unloading->getPartAddressNameDoor( $addressShipping );
		}
		if ( $typeMethod['type'] === 'terminal' ) {
			$cutAddressShipping = SelectedTerminal::exportAddress( $self->shippingMethods )
				?? $unloading->getPartAddressNameTerminal( $addressShipping );
		}

		$methodDelivery = new ExportFileds();
		$fieldDelivery  = $methodDelivery->exportFields( mb_strtolower( $typeMethod['name'] ), $self->shippingMethods, $order, $typeMethod['type'] );

		$additionalFields = array();
		$infoApi          = array();
		if ( $withApi ) {
			$eshopLogisticApi = new EshopLogisticApi( new WpHttpClient() );
			$additionalFields = $eshopLogisticApi->apiExportAdditional(
				array(
					'key'     => $apiKey,
					'service' => mb_strtolower( $typeMethod['name'] ),
					'detail'  => true,
				)
			);
			$additionalFields = $additionalFields->hasErrors() ? array() : $additionalFields->data();
			$infoApi          = $eshopLogisticApi->infoAccount();
			$infoApi          = $infoApi->hasErrors() ? array() : $infoApi->data();
		}

		$orderShippingLine     = reset( $orderData['shipping_lines'] );
		$self->orderShippingId = $orderShippingLine ? (int) $orderShippingLine->get_id() : 0;

		$addFieldSaved = $optionsRepository->getOption( 'wc_esl_shipping_add_field_form' );

		$street   = get_post_meta( $order->get_id(), 'esl_billing_field_street', true );
		$building = get_post_meta( $order->get_id(), 'esl_billing_field_building', true );
		$room     = get_post_meta( $order->get_id(), 'esl_billing_field_room', true );
		if ( ! $street ) {
			$street = get_post_meta( $order->get_id(), 'esl_shipping_field_street', true );
		}
		if ( ! $building ) {
			$building = get_post_meta( $order->get_id(), 'esl_shipping_field_building', true );
		}
		if ( ! $room ) {
			$room = get_post_meta( $order->get_id(), 'esl_shipping_field_room', true );
		}

		// Перерасчёт меняет адрес доставки. Старые поля оформления заказа могут относиться
		// к другому городу или адресу и не должны подменять выбор менеджера.
		if ( ! empty( $self->shippingMethods['admin_recalculated'] ) ) {
			$street = $building = $room = '';
		}

		$district = '';

		// Структурированных полей адреса на чекауте нет - покупатель пишет улицу/дом/
		// квартиру произвольным текстом в стандартные поля WooCommerce. Разбираем эту
		// строку эвристически и подставляем только то, в чём разбор уверен; остальное
		// оставляем пустым, чтобы не записать в заявку на доставку неверные данные.
		if ( $typeMethod['type'] === 'door' && ( ! $street || ! $building || ! $room ) ) {
			$parsedAddress = AddressParser::parse(
				(string) $order->get_shipping_address_1() ?: (string) $order->get_billing_address_1(),
				! empty( $self->shippingMethods['admin_recalculated'] ) ? (string) $order->get_shipping_address_2() : ( (string) $order->get_shipping_address_2() ?: (string) $order->get_billing_address_2() ),
				(string) $order->get_shipping_city() ?: (string) $order->get_billing_city(),
				(string) $order->get_shipping_state() ?: (string) $order->get_billing_state()
			);

			if ( ! $street ) {
				$street = $parsedAddress['street'];
			}
			if ( ! $building ) {
				$building = $parsedAddress['building'];
			}
			if ( ! $room ) {
				$room = $parsedAddress['room'];
			}
			$district = $parsedAddress['district'];
		}

		// Регион получателя обычно приходит из debug-данных расчёта стоимости
		// (esl_shipping_methods.debug.shipping_route.to.region), но для части служб/городов
		// (например, городов федерального значения) API их не возвращает, и поле уходит
		// на выгрузку пустым. У некоторых ТК (Байкал Сервис) это приводит к отказу в приёме
		// заявки ("требуется указать адрес доставки"), даже когда указан код ПВЗ. Поле
		// "state" в адресе WooCommerce у заказов, оформленных через виджет плагина,
		// заполняется тем же региональным значением (см. Http/Controllers/OrderController::save()),
		// поэтому используем его как резервный источник — тот же приём, что и для
		// street/building/room выше.
		$region = $self->shippingMethods['debug']['shipping_route']['to']['region'] ?? '';
		if ( ! $region ) {
			$region = (string) $order->get_shipping_state() ?: (string) $order->get_billing_state();
		}

		// Город и ФИАС получателя — те, по которым API посчитал доставку при оформлении
		// (esl_shipping_methods.debug.shipping_route.to): API определил их по адресу заказа,
		// и цена посчитана именно для этого НП (порт Битрикс 4.1.41). Нет данных расчёта
		// (заказ из админки, старые заказы) — город из адреса доставки, как раньше, ФИАС пустой.
		$routeTo      = $self->shippingMethods['debug']['shipping_route']['to'] ?? array();
		$routeTo      = is_array( $routeTo ) ? $routeTo : array();
		$settlementTo = isset( $routeTo['settlement'] ) && is_scalar( $routeTo['settlement'] ) ? trim( (string) $routeTo['settlement'] ) : '';
		if ( $settlementTo !== '' ) {
			$address['city'] = $settlementTo;
		}
		$cityFiasTo = isset( $routeTo['fias'] ) && is_string( $routeTo['fias'] ) ? trim( $routeTo['fias'] ) : '';
		if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $cityFiasTo ) ) {
			$cityFiasTo = '';
		}

		$self->viewData = array(
			'wc_esl_orderData'          => $orderData,
			'wc_esl_orderNumber'        => $order->get_order_number(),
			'wc_esl_orderItems'         => $orderItems,
			'wc_esl_orderShipping'      => $orderShipping,
			'wc_esl_address'            => $address,
			'wc_esl_addressShipping'    => $cutAddressShipping,
			'wc_esl_typeMethod'         => $typeMethod,
			'wc_esl_additionalFields'   => $additionalFields,
			'wc_esl_exportFormSettings' => $exportFormSettings,
			'wc_esl_shippingMethods'    => $self->shippingMethods,
			'wc_esl_fieldDelivery'      => $fieldDelivery,
			'wc_esl_orderShippingId'    => $self->orderShippingId,
			'wc_esl_infoApi'            => $infoApi,
			'wc_esl_addFieldSaved'      => $addFieldSaved,
			'wc_esl_street'             => $street,
			'wc_esl_building'           => $building,
			'wc_esl_room'               => $room,
			'wc_esl_district'           => $district,
			'wc_esl_region'             => $region,
			'wc_esl_cityFiasTo'         => strtolower( $cityFiasTo ),
		);

		return $self;
	}

	/** @return \WC_Order */
	public function getOrder() {
		return $this->order;
	}

	/** @return string код ТК (sdek, pecom, ...) */
	public function getCarrier() {
		return mb_strtolower( (string) ( $this->typeMethod['name'] ?? '' ) );
	}

	/** @return string door|terminal */
	public function getDeliveryType() {
		return (string) ( $this->typeMethod['type'] ?? '' );
	}

	/** @return array */
	public function getTypeMethod() {
		return $this->typeMethod;
	}

	/** @return array esl_shipping_methods позиции доставки */
	public function getShippingMethods() {
		return $this->shippingMethods;
	}

	/** @return int ID позиции доставки заказа */
	public function getOrderShippingId() {
		return $this->orderShippingId;
	}

	/** @return array данные шаблона формы (ключи wc_esl_*) */
	public function getViewData() {
		return $this->viewData;
	}

	/** @return string разметка формы выгрузки (views/unloading-form.php) */
	public function renderForm() {
		self::loadAdminIncludes();

		return View::render( 'unloading-form', $this->viewData );
	}

	/**
	 * Таблица «Места» формы — WP_List_Table (Classes\Table). В админке её файлы уже загружены;
	 * автовыгрузка рисует форму из cron/фоновой задачи, где их нет (fatal convert_to_screen()).
	 */
	private static function loadAdminIncludes() {
		if ( ! class_exists( 'WP_Screen', false ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		}
		if ( ! function_exists( 'get_column_headers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/screen.php';
		}
		if ( ! function_exists( 'convert_to_screen' ) ) {
			require_once ABSPATH . 'wp-admin/includes/template.php';
		}
		if ( ! class_exists( 'WP_List_Table', false ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}
	}

	/**
	 * Поля формы в порядке разметки, с начальным состоянием JS формы.
	 *
	 * @return array список ['name', 'type', 'value', 'checked', 'disabled', 'hidden', 'readonly', 'required',
	 *               'pattern', 'max', 'label', 'card']; label и card — как в сводке ошибок формы (подпись поля, вкладка)
	 */
	public function getFormFields() {
		if ( $this->fields !== null ) {
			return $this->fields;
		}

		$this->fields = array();
		$dom          = $this->loadFormDom();
		if ( ! $dom ) {
			return $this->fields;
		}
		$xpath = new \DOMXPath( $dom );
		$this->applyFormScripts( $xpath );

		foreach ( $this->formControls( $xpath ) as $el ) {
			$name = $el->getAttribute( 'name' );
			if ( $name === '' ) {
				continue;
			}
			$tag  = strtolower( $el->nodeName );
			$type = $tag === 'input' ? strtolower( $el->getAttribute( 'type' ) ?: 'text' ) : $tag;

			$this->fields[] = array(
				'name'     => $name,
				'type'     => $type,
				'value'    => $this->controlValue( $el ),
				'checked'  => $el->hasAttribute( 'checked' ),
				'disabled' => $el->hasAttribute( 'disabled' ),
				'hidden'   => $this->isHidden( $el ),
				'readonly' => $el->hasAttribute( 'readonly' ),
				'required' => $el->hasAttribute( 'required' ),
				'pattern'  => $el->getAttribute( 'pattern' ),
				'max'      => $el->getAttribute( 'max' ),
				'label'    => $this->controlLabel( $xpath, $el ),
				'card'     => $this->controlCard( $xpath, $el ),
			);
		}

		return $this->fields;
	}

	/**
	 * Ошибки полей формы по умолчанию — те же правила, что у формы (Helpers\ExportValidator).
	 *
	 * @return array
	 */
	public function validate() {
		return ExportValidator::validate( $this->getFormFields() );
	}

	/**
	 * Проверка перед автовыгрузкой: правила формы и проверки только для автовыгрузки.
	 *
	 * @return array
	 */
	public function validateForAuto() {
		return array_merge( $this->validate(), ExportValidator::validateAuto( $this->getFormFields(), $this->getCarrier() ) );
	}

	/**
	 * Данные запроса выгрузки, как их отправила бы форма без правок менеджера, — для
	 * UnloadingOrder::params_delivery_init().
	 *
	 * @return array
	 */
	public function toRequest() {
		$data = array();
		foreach ( $this->getFormFields() as $field ) {
			// serializeArray(): только включённые поля, флажки — только отмеченные
			if ( $field['disabled'] || in_array( $field['type'], array( 'button', 'submit', 'reset', 'image', 'file' ), true ) ) {
				continue;
			}
			if ( in_array( $field['type'], array( 'checkbox', 'radio' ), true ) && ! $field['checked'] ) {
				continue;
			}
			$value = $field['value'];
			if ( $field['type'] === 'textarea' ) {
				$value = preg_replace( "/\r?\n/", "\r\n", $value );
			}
			// serializeControls(): значение "on" (флажок без value) становится 1
			if ( $value === 'on' ) {
				$value = 1;
			}
			$data = self::mergeControl( $data, $field['name'], $value );
		}

		return self::sanitizeRequest( $data );
	}

	/**
	 * Очистка данных выгрузки — та же, что в Ajax::unloadingEnable() для запроса формы.
	 *
	 * @param array $data
	 * @return array
	 */
	public static function sanitizeRequest( array $data ) {
		$dellineComment = ( $data['delivery_id'] ?? '' ) === 'delline' && is_string( $data['comment'] ?? null )
			? sanitize_textarea_field( $data['comment'] )
			: null;
		$data           = self::sanitizeArray( $data );
		if ( $dellineComment !== null ) {
			$data['comment'] = $dellineComment;
		}

		return $data;
	}

	/**
	 * @param array $array
	 * @return array
	 */
	public static function sanitizeArray( array $array ) {
		foreach ( $array as $key => $value ) {
			if ( is_array( $value ) ) {
				$array[ $key ] = self::sanitizeArray( $value );
			} else {
				$array[ $key ] = is_string( $value ) ? sanitize_text_field( $value ) : $value;
			}
		}

		return $array;
	}

	/**
	 * Имя поля "a[b][c]" -> вложенный массив, поверх уже собранного (как $.extend(true, ...)
	 * в serializeControls(): более позднее поле с тем же именем перекрывает раннее).
	 */
	private static function mergeControl( array $data, $name, $value ) {
		$parts = explode( '[', $name );
		$keys  = array();
		foreach ( $parts as $part ) {
			$keys[] = substr( $part, -1 ) === ']' ? substr( $part, 0, -1 ) : $part;
		}

		$ref = &$data;
		$last = count( $keys ) - 1;
		foreach ( $keys as $i => $key ) {
			if ( $i === $last ) {
				$ref[ $key ] = $value;
				break;
			}
			if ( ! isset( $ref[ $key ] ) || ! is_array( $ref[ $key ] ) ) {
				$ref[ $key ] = array();
			}
			$ref = &$ref[ $key ];
		}
		unset( $ref );

		return $data;
	}

	/** @return \DOMDocument|null */
	private function loadFormDom() {
		$html = $this->renderForm();
		if ( $html === '' ) {
			return null;
		}
		$dom      = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>' );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		return $dom->getElementById( 'unloading_form' ) ? $dom : null;
	}

	/**
	 * Поля формы, как form.elements: внутри <form id="unloading_form"> и вне её с атрибутом
	 * form="unloading_form". Поля в <template> (строка новых мест) имени не имеют.
	 *
	 * @return \DOMElement[]
	 */
	private function formControls( \DOMXPath $xpath ) {
		$nodes = $xpath->query(
			'//*[self::input or self::select or self::textarea or self::button]'
			. '[ancestor::form[@id="unloading_form"] or @form="unloading_form"][not(ancestor::template)]'
		);
		$list  = array();
		foreach ( $nodes as $node ) {
			$list[] = $node;
		}

		return $list;
	}

	private function controlValue( \DOMElement $el ) {
		$tag = strtolower( $el->nodeName );
		if ( $tag === 'textarea' ) {
			return (string) $el->textContent;
		}
		if ( $tag === 'select' ) {
			$value   = null;
			$first   = null;
			foreach ( $el->getElementsByTagName( 'option' ) as $option ) {
				$optionValue = $option->hasAttribute( 'value' ) ? $option->getAttribute( 'value' ) : trim( $option->textContent );
				if ( $first === null ) {
					$first = $optionValue;
				}
				// В одиночном select при нескольких selected выбран последний
				if ( $option->hasAttribute( 'selected' ) ) {
					$value = $optionValue;
				}
			}

			return (string) ( $value ?? $first ?? '' );
		}
		$type = strtolower( $el->getAttribute( 'type' ) );
		if ( in_array( $type, array( 'checkbox', 'radio' ), true ) ) {
			return $el->hasAttribute( 'value' ) ? $el->getAttribute( 'value' ) : 'on';
		}

		return $el->getAttribute( 'value' );
	}

	/**
	 * Поле скрыто правилами формы: у обёртки (до самой формы) атрибут hidden или display:none.
	 * Собственный стиль поля не учитывается — так спрятаны служебные поля тарифа (dnone).
	 */
	private function isHidden( \DOMElement $el ) {
		$node = $el->parentNode;
		while ( $node instanceof \DOMElement ) {
			if ( $node->getAttribute( 'id' ) === 'unloading_form' ) {
				break;
			}
			if ( $node->hasAttribute( 'hidden' ) || preg_match( '/display\s*:\s*none/i', $node->getAttribute( 'style' ) ) ) {
				return true;
			}
			$node = $node->parentNode;
		}

		return false;
	}

	/** Подпись поля для сводки ошибок (eslUnlFieldLabel): «Место N: колонка» в таблице мест, иначе подпись поля */
	private function controlLabel( \DOMXPath $xpath, \DOMElement $el ) {
		$clean = function ( $text ) {
			return rtrim( trim( preg_replace( '/\s+/u', ' ', (string) $text ) ), ':' );
		};
		$row = $xpath->query( 'ancestor::tr[@data-number][ancestor::tbody]', $el )->item( 0 );
		if ( $row instanceof \DOMElement && strpos( $el->getAttribute( 'name' ), 'products[' ) === 0 ) {
			$cell  = $xpath->query( 'ancestor::td[1]', $el )->item( 0 );
			$index = $cell ? (int) $xpath->evaluate( 'count(preceding-sibling::td|preceding-sibling::th)', $cell ) : -1;
			$table = $xpath->query( 'ancestor::table[1]', $row )->item( 0 );
			$th    = ( $table && $index >= 0 ) ? $xpath->query( './/thead//th', $table )->item( $index ) : null;
			$col   = $th ? $clean( $th->textContent ) : ( $el->getAttribute( 'data-field' ) ?: $el->getAttribute( 'name' ) );
			$n     = (int) $xpath->evaluate( 'count(preceding-sibling::tr)', $row ) + 1;
			/* translators: %d: номер места */
			return sprintf( __( 'Место %d', 'eshoplogisticru' ), $n ) . ': ' . mb_strtolower( $col );
		}
		$box = $xpath->query( 'ancestor::*[' . $this->classPath( 'form-field' ) . ' or ' . $this->classPath( 'form-field_add' ) . '][1]', $el )->item( 0 );
		if ( $box ) {
			$label = $xpath->query( './/*[' . $this->classPath( 'label' ) . ']', $box )->item( 0 );
			if ( $label ) {
				return $clean( $label->textContent );
			}
		}
		$id = $el->getAttribute( 'id' );
		if ( $id !== '' ) {
			$label = $xpath->query( '//label[@for="' . $id . '"]' )->item( 0 );
			if ( $label ) {
				return $clean( $label->textContent );
			}
		}

		return '';
	}

	/** Вкладка формы, на которой поле (section#contentN -> подпись вкладки tabN) */
	private function controlCard( \DOMXPath $xpath, \DOMElement $el ) {
		$section = $xpath->query( 'ancestor::section[starts-with(@id, "content")][1]', $el )->item( 0 );
		if ( ! $section instanceof \DOMElement ) {
			return '';
		}
		$tab   = 'tab' . substr( $section->getAttribute( 'id' ), 7 );
		$label = $xpath->query( '//label[@for="' . $tab . '"]' )->item( 0 );

		return $label instanceof \DOMElement ? (string) $label->getAttribute( 'title' ) : '';
	}

	private function classPath( $class ) {
		return 'contains(concat(" ", normalize-space(@class), " "), " ' . $class . ' ")';
	}

	/** @return \DOMElement[] обёртки .form-field с классом внутри формы */
	private function byClass( \DOMXPath $xpath, $class ) {
		$list = array();
		foreach ( $xpath->query( '//form[@id="unloading_form"]//*[' . $this->classPath( $class ) . ']' ) as $node ) {
			$list[] = $node;
		}

		return $list;
	}

	/** Первый .form-value внутри обёртки (как field.querySelector('.form-value')) */
	private function firstFormValue( \DOMXPath $xpath, \DOMElement $field ) {
		$node = $xpath->query( './/*[' . $this->classPath( 'form-value' ) . ']', $field )->item( 0 );

		return $node instanceof \DOMElement ? $node : null;
	}

	private function controlByName( \DOMXPath $xpath, $name, $tag = '*' ) {
		foreach ( $this->formControls( $xpath ) as $el ) {
			if ( $el->getAttribute( 'name' ) === $name && ( $tag === '*' || strtolower( $el->nodeName ) === $tag ) ) {
				return $el;
			}
		}

		return null;
	}

	/** select внутри самой формы (селекторы JS вида '#unloading_form select[name=...]') */
	private function selectInForm( \DOMXPath $xpath, $name ) {
		$node = $xpath->query( '//form[@id="unloading_form"]//select[@name="' . $name . '"]' )->item( 0 );

		return $node instanceof \DOMElement ? $node : null;
	}

	private function setDisabled( \DOMElement $el, $disabled ) {
		if ( $disabled ) {
			$el->setAttribute( 'disabled', 'disabled' );
		} else {
			$el->removeAttribute( 'disabled' );
		}
	}

	private function setHidden( \DOMElement $el, $hidden ) {
		if ( $hidden ) {
			$el->setAttribute( 'hidden', 'hidden' );
		} else {
			$el->removeAttribute( 'hidden' );
		}
	}

	private function setDisplayNone( \DOMElement $el, $none ) {
		$style = trim( preg_replace( '/display\s*:\s*[^;]*;?/i', '', $el->getAttribute( 'style' ) ) );
		if ( $none ) {
			$style = trim( $style . ' display: none;' );
		}
		if ( $style === '' ) {
			$el->removeAttribute( 'style' );
		} else {
			$el->setAttribute( 'style', $style );
		}
	}

	/**
	 * Начальное состояние, которое JS формы (assets/js/settings_unloading.js) выставляет при
	 * загрузке страницы, в том же порядке: сначала обработчики jQuery ready (ПЭК, Деловые
	 * Линии), затем window load (взять оплату, способ оплаты, тип доставки, способ отгрузки,
	 * Байкал Сервис).
	 */
	private function applyFormScripts( \DOMXPath $xpath ) {
		$carrierEl = $this->controlByName( $xpath, 'delivery_id' );
		$carrier   = $carrierEl ? $this->controlValue( $carrierEl ) : '';

		// eslSyncPecomFields
		if ( $carrier === 'pecom' ) {
			$senderType   = $this->controlByName( $xpath, 'sender[identity][type]' );
			$receiverType = $this->controlByName( $xpath, 'receiver[identity][type]' );
			$sms          = $this->controlByName( $xpath, 'delivery[simplified_issuance]' );
			if ( $senderType && $receiverType && $sms ) {
				$senderIsIndividual   = $this->controlValue( $senderType ) === '3';
				$receiverIsIndividual = $this->controlValue( $receiverType ) === '3';
				$this->toggleFields( $xpath, 'esl-pecom-sender-identity', $senderIsIndividual );
				$this->toggleFields( $xpath, 'esl-pecom-sender-requisites', ! $senderIsIndividual );
				$this->toggleFields( $xpath, 'esl-pecom-receiver-person', $receiverIsIndividual );
				$this->toggleFields( $xpath, 'esl-pecom-receiver-org', ! $receiverIsIndividual );
				$this->toggleFields( $xpath, 'esl-pecom-receiver-identity', $receiverIsIndividual && ! $sms->hasAttribute( 'checked' ) );
			}
		}

		// eslSyncDellineReceiverType
		$legal = $this->selectInForm( $xpath, 'receiver[legal]' );
		if ( $legal && $carrier === 'delline' ) {
			$value = $this->controlValue( $legal );
			$this->toggleFields( $xpath, 'esl-delline-receiver-individual', $value === '1' );
			$this->toggleFields( $xpath, 'esl-delline-receiver-organization', $value === '2' || $value === '3' );
			$this->toggleFields( $xpath, 'esl-delline-receiver-legal', $value === '3' );
		}

		// eslSyncCostToggle для всех флажков «Взять оплату с получателя»
		foreach ( $this->takePaymentCheckboxes( $xpath ) as $checkbox ) {
			$this->syncCostToggle( $xpath, $checkbox );
		}

		// eslSyncTakePaymentDefault
		$payment = $this->selectInForm( $xpath, 'payment_type' );
		if ( $payment && $payment->getAttribute( 'id' ) === 'payment_type' ) {
			$checkboxes = $this->takePaymentCheckboxes( $xpath );
			$checkbox   = $checkboxes ? $checkboxes[0] : null;
			if ( $checkbox ) {
				$value         = $this->controlValue( $payment );
				$cashOnReceipt = $value === 'cash_on_receipt';
				$wrapper       = $this->closestClass( $checkbox, 'esl-take-payment-toggle' );
				if ( $wrapper ) {
					$this->setDisplayNone( $wrapper, $cashOnReceipt );
				}
				$this->setDisabled( $checkbox, $cashOnReceipt );
				if ( $cashOnReceipt ) {
					$checkbox->removeAttribute( 'checked' );
				} elseif ( $value === 'already_paid' && $payment->getAttribute( 'data-esl-take-payment-default' ) === '1' ) {
					$checkbox->setAttribute( 'checked', 'checked' );
				}
				$this->syncCostToggle( $xpath, $checkbox );
			}
		}

		// eslSyncDeliveryTypeToggle
		$deliveryType = $this->selectInForm( $xpath, 'delivery_type' );
		if ( $deliveryType ) {
			$isTerminal = $this->controlValue( $deliveryType ) === 'terminal';
			foreach ( $this->byClass( $xpath, 'esl-terminal-only' ) as $field ) {
				$input = $this->firstFormValue( $xpath, $field );
				if ( $input ) {
					$this->setDisabled( $input, ! $isTerminal );
				}
			}
			foreach ( $this->byClass( $xpath, 'esl-door-only' ) as $field ) {
				$input = $this->firstFormValue( $xpath, $field );
				if ( $input ) {
					$this->setDisabled( $input, $isTerminal );
				}
			}
		}

		// eslSyncPickUpToggle
		$pickUp = $this->selectInForm( $xpath, 'pick_up' );
		if ( $pickUp ) {
			$value = $this->controlValue( $pickUp );
			foreach ( $this->byClass( $xpath, 'esl-pickup-terminal' ) as $field ) {
				$input = $this->firstFormValue( $xpath, $field );
				if ( $input ) {
					$this->setDisabled( $input, $value === '1' );
				}
			}
			foreach ( $this->byClass( $xpath, 'esl-pickup-address' ) as $field ) {
				$input = $this->firstFormValue( $xpath, $field );
				if ( $input ) {
					$this->setDisabled( $input, $value === '0' );
				}
			}
		}

		// eslSyncBaikalSenderLegal
		$senderLegal = $this->selectInForm( $xpath, 'sender[legal]' );
		if ( $senderLegal ) {
			$isOrg = $this->controlValue( $senderLegal ) === '1';
			foreach ( $this->byClass( $xpath, 'esl-baikal-sender-legal-org' ) as $field ) {
				foreach ( $xpath->query( './/*[' . $this->classPath( 'form-value' ) . ']', $field ) as $input ) {
					$this->setDisabled( $input, ! $isOrg );
				}
			}
			foreach ( $this->byClass( $xpath, 'esl-baikal-sender-legal-individual' ) as $field ) {
				foreach ( $xpath->query( './/*[' . $this->classPath( 'form-value' ) . ']', $field ) as $input ) {
					$this->setDisabled( $input, $isOrg );
				}
			}
		}

		// eslSyncBaikalReceiverType
		$receiverType = $this->selectInForm( $xpath, 'receiver[identity][type]' );
		if ( $receiverType ) {
			$value          = $this->controlValue( $receiverType );
			$showIndividual = $value === '1';
			$showOrg        = $value !== '' && $value !== '1';
			foreach ( $this->byClass( $xpath, 'esl-baikal-receiver-individual' ) as $field ) {
				$this->setHidden( $field, ! $showIndividual );
				$input = $this->firstFormValue( $xpath, $field );
				if ( $input ) {
					$this->setDisabled( $input, ! $showIndividual );
				}
			}
			foreach ( $this->byClass( $xpath, 'esl-baikal-receiver-org' ) as $field ) {
				$input  = $this->firstFormValue( $xpath, $field );
				$hidden = ! $showOrg || ( $value === '9' && $input && $input->getAttribute( 'name' ) === 'receiver[requisites][kpp]' );
				$this->setHidden( $field, $hidden );
				if ( $input ) {
					$this->setDisabled( $input, $hidden );
				}
			}
		}
	}

	/** eslToggleUnloadingFields: обёртка hidden, её первый .form-value disabled */
	private function toggleFields( \DOMXPath $xpath, $class, $visible ) {
		foreach ( $this->byClass( $xpath, $class ) as $field ) {
			$this->setHidden( $field, ! $visible );
			$input = $this->firstFormValue( $xpath, $field );
			if ( $input ) {
				$this->setDisabled( $input, ! $visible );
			}
		}
	}

	/** @return \DOMElement[] '.esl-take-payment-toggle input[type="checkbox"]' по всему документу */
	private function takePaymentCheckboxes( \DOMXPath $xpath ) {
		$list = array();
		foreach ( $xpath->query( '//*[' . $this->classPath( 'esl-take-payment-toggle' ) . ']//input[@type="checkbox"]' ) as $node ) {
			$list[] = $node;
		}

		return $list;
	}

	private function closestClass( \DOMElement $el, $class ) {
		$node = $el;
		while ( $node instanceof \DOMElement ) {
			if ( preg_match( '/(^|\s)' . preg_quote( $class, '/' ) . '(\s|$)/', $node->getAttribute( 'class' ) ) ) {
				return $node;
			}
			$node = $node->parentNode;
		}

		return null;
	}

	/** eslSyncCostToggle */
	private function syncCostToggle( \DOMXPath $xpath, \DOMElement $checkbox ) {
		if ( ! $this->closestClass( $checkbox, 'esl-take-payment-toggle' ) ) {
			return;
		}
		$nameArr = explode( '[', $checkbox->getAttribute( 'name' ) )[0];
		$target  = $xpath->query( '//*[@id="esl-cost-toggle-' . $nameArr . '"]' )->item( 0 );
		if ( ! $target instanceof \DOMElement ) {
			return;
		}
		$costInput = $target->getElementsByTagName( 'input' )->item( 0 );
		if ( $checkbox->hasAttribute( 'checked' ) ) {
			$this->setDisplayNone( $target, false );
			if ( $costInput ) {
				$this->setDisabled( $costInput, false );
				if ( $costInput->getAttribute( 'value' ) === '' ) {
					$price = $xpath->query( '//*[@id="esl-unload-price"]' )->item( 0 );
					if ( $price instanceof \DOMElement && $price->getAttribute( 'value' ) !== '' ) {
						$costInput->setAttribute( 'value', $price->getAttribute( 'value' ) );
					}
				}
			}
		} else {
			$this->setDisplayNone( $target, true );
			if ( $costInput ) {
				$this->setDisabled( $costInput, true );
				$costInput->setAttribute( 'value', '' );
			}
		}
	}
}
