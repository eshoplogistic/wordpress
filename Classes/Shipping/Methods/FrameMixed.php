<?php

namespace eshoplogistic\WCEshopLogistic\Classes\Shipping\Methods;

use eshoplogistic\WCEshopLogistic\Classes\Shipping\Base;
use eshoplogistic\WCEshopLogistic\Helpers\WidgetKey;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FrameMixed extends Base
{
	/**
	 * Constructor class
	 *
	 * @access public
	 * @return void
	 */
	public function __construct( $instance_id = 0 )
	{

		parent::__construct( $instance_id );

		$slug = 'frame';
		$type = 'mixed';

		$title = 'Калькулятор доставки ESL';

		$this->id                   = WC_ESL_PREFIX . $slug . '_' . $type;
		$this->method_title         = 'Калькулятор доставки ESL';
		$this->method_description   = '';

		$this->init();

		$this->title                = $title;
		$this->type                 = $type;
	}

	/**
	 * Без рабочего ключа корзинного виджета (пустой или отклонён API) виджет не может посчитать
	 * доставку и оформить заказ с этим методом нельзя — скрываем его, остальные доставки остаются.
	 * См. Helpers\WidgetKey.
	 *
	 * @param array $package Shipping package.
	 * @return bool
	 */
	public function is_available( $package )
	{
		if ( ! WidgetKey::isFrameAvailable() ) {
			return false;
		}

		return parent::is_available( $package );
	}
}