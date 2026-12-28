<?php

namespace eshoplogistic\WCEshopLogistic\Classes;

use eshoplogistic\WCEshopLogistic\DB\OptionsRepository;
use WP_List_Table;

defined( 'ABSPATH' ) || exit;

class Table extends WP_List_Table {

	function __construct() {
		parent::__construct( array(
			'singular' => 'esl_list_text_link',
			'plural'   => 'esl_list_links',
			'ajax'     => false
		) );
	}

	function get_columns() {
		$weightUnits = array(
			'kg' => __( 'кг', 'eshoplogisticru' ),
			'g' => __( 'г', 'eshoplogisticru' ),
			'lbs' => __( 'фунт', 'eshoplogisticru' ),
			'oz' => __( 'унция', 'eshoplogisticru' ),
		);
		$dimensionUnits = array(
			'mm' => __( 'мм', 'eshoplogisticru' ),
			'cm' => __( 'см', 'eshoplogisticru' ),
			'm' => __( 'м', 'eshoplogisticru' ),
			'in' => __( 'дюйм', 'eshoplogisticru' ),
			'yd' => __( 'ярд', 'eshoplogisticru' ),
		);
		$weightUnit = $weightUnits[get_option('woocommerce_weight_unit')] ?? $weightUnits['kg'];
		$optionsRepository = new OptionsRepository();
		$dimensionUnit = $dimensionUnits[$optionsRepository->getOption('wc_esl_shipping_dimension_measurement')] ?? $dimensionUnits['cm'];

		return array(
			'number'     => __( '№', 'eshoplogisticru' ),
			'product_id'     => __( 'ID', 'eshoplogisticru' ),
			'name'   => __( 'Наименование', 'eshoplogisticru' ),
			'quantity'  => __( 'Кол-во', 'eshoplogisticru' ),
			'price'  => __( 'Цена, р', 'eshoplogisticru' ),
			/* translators: %s: Weight unit (e.g. kg). */
			'weight' => sprintf( __( 'Вес, %s', 'eshoplogisticru' ), $weightUnit ),
			/* translators: %s: Dimension unit (e.g. cm). */
			'width'  => sprintf( __( 'Ширина, %s', 'eshoplogisticru' ), $dimensionUnit ),
			/* translators: %s: Dimension unit (e.g. cm). */
			'length' => sprintf( __( 'Длина, %s', 'eshoplogisticru' ), $dimensionUnit ),
			/* translators: %s: Dimension unit (e.g. cm). */
			'height' => sprintf( __( 'Высота, %s', 'eshoplogisticru' ), $dimensionUnit ),
			'delete' => __( 'Удалить', 'eshoplogisticru' ),
		);
	}

	public function get_sortable_columns() {
		return $sortable = array(
			'col_link_id'      => 'link_id',
			'col_link_name'    => 'link_name',
			'col_link_count' => 'link_price'
		);
	}

	function prepare_items($items = array(), $typeMethod = array()) {
		global $wpdb, $_wp_column_headers;
		$screen = get_current_screen();

		$allowed_orderby = array('product_id', 'name', 'quantity', 'price', 'weight', 'width', 'length', 'height');
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only sorting params in admin table UI.
		$orderbyRaw = isset($_GET['orderby']) ? sanitize_key(wp_unslash($_GET['orderby'])) : '';
		$orderby = in_array($orderbyRaw, $allowed_orderby, true) ? $orderbyRaw : 'product_id';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only sorting params in admin table UI.
		$orderRaw = isset($_GET['order']) ? strtolower(sanitize_key(wp_unslash($_GET['order']))) : 'asc';
		$order = in_array($orderRaw, array('asc', 'desc'), true) ? strtoupper($orderRaw) : 'ASC';
		$perpage = 5;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination param in admin table UI.
		$pagedRaw = isset($_GET['paged']) ? absint(wp_unslash($_GET['paged'])) : 1;
		$paged = $pagedRaw > 0 ? $pagedRaw : 1;
		$offset = ($paged - 1) * $perpage;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- ORDER BY identifiers are allow-listed above.
		$query = "SELECT * FROM $wpdb->links ORDER BY $orderby $order LIMIT %d, %d";

		$cache_key = 'wc_esl_table_totalitems_' . md5($query . $offset . $perpage);
		$totalitems = wp_cache_get($cache_key, 'eshoplogisticru');
		if ($totalitems === false) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core links table count in admin list context, uses core $wpdb table name.
			$totalitems = (int) $wpdb->get_var("SELECT COUNT(*) FROM $wpdb->links");
			wp_cache_set($cache_key, $totalitems, 'eshoplogisticru', 60); // кэш на 60 секунд
		}
		$totalpages = ceil($totalitems / $perpage);
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $query is built from static column/table names and class constants, not user input.
		$query = $wpdb->prepare($query, $offset, $perpage);
		$this->set_pagination_args( array(
			"total_items" => $totalitems,
			"total_pages" => $totalpages,
			"per_page"    => $perpage,
		) );

		$columns                           = $this->get_columns();
		// Экрана нет вне админки (форму рисует автовыгрузка из cron, Helpers\ExportDataBuilder).
		if ( $screen ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress core global, must use this exact name.
			$_wp_column_headers[ $screen->id ] = $columns;
		}

		$records = array();
		if($items){
            foreach ($items as $key=>$item){

                $records[$key] = $item->get_data();
                if( isset($records[$key]['variation_id']) && $records[$key]['variation_id'] != 0){
                    $idProduct = $records[$key]['variation_id'];
                }else{
                    $idProduct = $records[$key]['product_id'];
                }

                $getProductDetail = wc_get_product( $idProduct );
                if(!$getProductDetail)
                    continue;

                $sku = $getProductDetail->get_sku();
                if($sku){
                    $records[$key]['product_id'] = $sku;
                }
                $price = $getProductDetail->get_price();
                $weight = $getProductDetail->get_weight();
                $width = $getProductDetail->get_width();
                $length = $getProductDetail->get_length();
                $height = $getProductDetail->get_height();
                $records[$key]['price'] = $price;
                $records[$key]['weight'] = (isset($weight))?round(floatval($weight),2):0;
                $records[$key]['width'] = (isset($width))?round(floatval($width),2):0;
                $records[$key]['length'] = (isset($length))?round(floatval($length),2):0;
                $records[$key]['height'] = (isset($height))?round(floatval($height),2):0;
            }
		}

		//$records[] = $wpdb->get_results( $query );
		$this->items = $records;
	}

}
