<?php

namespace eshoplogistic\WCEshopLogistic\Modules;

use eshoplogistic\WCEshopLogistic\Contracts\ModuleInterface;
use eshoplogistic\WCEshopLogistic\Helpers\OrderAddressMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Однократный перенос полей адреса чекаута из wp_postmeta в мету заказов HPOS
 * (см. Helpers\OrderAddressMeta). Идёт пачками на admin_init обычных страниц админки (не admin-ajax:
 * через него идут запросы виджета покупателя на витрине), пока HPOS включён;
 * по завершении ставит опцию wc_esl_shipping_address_meta_migrated = 1.
 * Migrator здесь не подходит: он запускается только при активации, а не при обновлении.
 */
class AddressMetaMigration implements ModuleInterface {

	public function init() {
		add_action( 'admin_init', array( $this, 'run' ) );
	}

	public function run() {
		if ( '1' === (string) get_option( OrderAddressMeta::MIGRATED_OPTION, '0' ) ) {
			return;
		}
		if ( wp_doing_ajax() ) {
			return;
		}
		if ( ! function_exists( 'wc_get_order' ) || ! OrderAddressMeta::hposEnabled() ) {
			return;
		}
		if ( get_transient( 'wc_esl_address_meta_migrating' ) ) {
			return;
		}
		set_transient( 'wc_esl_address_meta_migrating', 1, MINUTE_IN_SECONDS );

		if ( OrderAddressMeta::migrateLegacyBatch( 100 ) ) {
			update_option( OrderAddressMeta::MIGRATED_OPTION, '1', true ); // автозагрузка: проверка на каждой странице админки без запроса к БД
		}

		delete_transient( 'wc_esl_address_meta_migrating' );
	}
}
