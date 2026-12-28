<?php

namespace eshoplogistic\WCEshopLogistic\Classes\Shipping\Methods;

use eshoplogistic\WCEshopLogistic\Classes\Shipping\Base;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DostavistaDoor extends Base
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

        $slug = 'dostavista';
        $type = 'door';

        $option = $this->getOptionMethod($slug);

        $title = isset( $option['name'] ) ? $option['name'] . ': Доставка курьером' : '';

        $this->id                   = WC_ESL_PREFIX . $slug . '_' . $type;
        $this->method_title         = isset( $option['name'] ) ? $option['name'] . ': Доставка курьером' : '';
        $this->method_description   = 'Для точного расчёта стоимости укажите адрес доставки: улицу и номер дома';
        
        $this->init();

        $this->title                = !empty( $this->get_option('title') ) ? $this->get_option('title') : $title;
        $this->type                 = $type;
    }
}