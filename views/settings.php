<?php

use eshoplogistic\WCEshopLogistic\Helpers\SenderCities;

use eshoplogistic\WCEshopLogistic\Api\EshopLogisticApi;
use eshoplogistic\WCEshopLogistic\Classes\Shipping\ExportFileds;
use eshoplogistic\WCEshopLogistic\DB\OptionsRepository;
use eshoplogistic\WCEshopLogistic\Http\WpHttpClient;
use eshoplogistic\WCEshopLogistic\Modules\UnloadingOrder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View template local variables.

$optionsRepository = new OptionsRepository();
$eshopLogisticApi  = new EshopLogisticApi( new WpHttpClient() );
if ( ! did_action( 'wp_enqueue_media' ) ) {
	wp_enqueue_media();
}

$WC_Checkout = new WC_Checkout();
$list_fields = $WC_Checkout->get_checkout_fields();

$plugin_enable                = isset( $wc_esl_plugin_enable ) ? $wc_esl_plugin_enable : '0';
$plugin_enable_price_shipping = isset( $wc_esl_plugin_enable_price_shipping ) ? $wc_esl_plugin_enable_price_shipping : '1';
$plugin_enable_log            = isset( $wc_esl_plugin_enable_log ) ? $wc_esl_plugin_enable_log : '0';
$uninstall_delete_data        = isset( $wc_esl_uninstall_delete_data ) ? (string) $wc_esl_uninstall_delete_data : '0';
    $moduleVersion                = '1';
    $api_key                      = ! empty( $wc_esl_api_key ) ? $wc_esl_api_key : '';
$api_key_wcart                = ! empty( $wc_esl_api_key_wcart ) ? $wc_esl_api_key_wcart : '';
$api_key_ya                   = ! empty( $wc_esl_api_key_ya ) ? $wc_esl_api_key_ya : '';
$paymentMethods               = isset( $wc_esl_paymentMethods ) ? $wc_esl_paymentMethods : [];
$secret_code                  = ! empty( $wc_esl_secret_code ) ? $wc_esl_secret_code : '';
$widget_key                   = ! empty( $wc_esl_widget_key ) ? $wc_esl_widget_key : '';
$widget_but                   = ! empty( $wc_esl_widget_but ) ? $wc_esl_widget_but : 'Рассчитать доставку';
$dimension_measurement        = ! empty( $wc_esl_dimension_measurement ) ? $wc_esl_dimension_measurement : 'cm';
$add_form                     = ! empty( $wc_esl_add_form ) ? $wc_esl_add_form : [];
$export_form                  = ! empty( $wc_esl_export_form ) ? $wc_esl_export_form : [];
$frame_enable                 = isset( $wc_esl_frame_enable ) ? $wc_esl_frame_enable : '0';
$status_form                  = isset( $wc_esl_status_form ) ? $wc_esl_status_form : [];
$status_wp                    = isset( $wc_esl_status_wp ) ? $wc_esl_status_wp : [];
$paymentGateways              = isset( $wc_esl_paymentGateways ) ? $wc_esl_paymentGateways : [];
$add_field_form               = isset( $wc_esl_add_field_form ) ? $wc_esl_add_field_form : [];
$account_blocked              = isset( $wc_esl_account_blocked ) ? $wc_esl_account_blocked : '';
$account_sync_error           = ! empty( $wc_esl_account_sync_error ) ? $wc_esl_account_sync_error : '';
$widget_key_warning           = ! empty( $wc_esl_widget_key_warning ) ? $wc_esl_widget_key_warning : '';
$account_balance              = isset( $wc_esl_account_balance ) ? $wc_esl_account_balance : '';
$account_paid_days_text       = isset( $wc_esl_account_paid_days_text ) ? $wc_esl_account_paid_days_text : '';
$account_free_days            = isset( $wc_esl_account_free_days ) ? $wc_esl_account_free_days : '';

$status_translate             = UnloadingOrder::getCarrierStatusNames();
?>

<div id="wcEslSettings" class="wc-esl-settings">

    <div class="wc-esl-settings__header">
        <div class="container-fluid">
            <div class="row">
                <div class="col-md-12">
                    <h1 class="wc-esl-settings__title">
                        <span class="dashicons dashicons-cart" aria-hidden="true"></span>
						<?php esc_html_e( 'Настройки eShopLogistic Shipping', 'eshoplogisticru' ) ?>
                    </h1>
                    <h4 class="wc-esl-settings__doc-link"><a href="https://wp.eshoplogistic.ru/documentation/" target="_blank">Документация по настройке</a></h4>
                </div>
            </div>
        </div>
    </div>

    <div class="wc-esl-settings__body">

        <div class="container-fluid wc-esl-settings-general-options">
            <div class="row">
                <div class="col-md-12">
                    <ul class="nav nav-tabs wc-esl-top-tabs" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active" id="esl-top-tab-system-btn" data-toggle="tab" href="#esl-top-tab-system" role="tab"><span class="dashicons dashicons-admin-generic"></span>Основные настройки</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="esl-top-tab-paytypes-btn" data-toggle="tab" href="#esl-top-tab-paytypes" role="tab"><span class="dashicons dashicons-money-alt"></span>Типы оплат</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="esl-top-tab-widget-btn" data-toggle="tab" href="#esl-top-tab-widget" role="tab"><span class="dashicons dashicons-cart"></span>Виджет в карточку товара</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="esl-top-tab-extra-btn" data-toggle="tab" href="#esl-top-tab-extra" role="tab"><span class="dashicons dashicons-admin-tools"></span>Дополнительные настройки</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="esl-top-tab-export-btn" data-toggle="tab" href="#esl-top-tab-export" role="tab"><span class="dashicons dashicons-upload"></span>Выгрузка заказов</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="esl-top-tab-status-btn" data-toggle="tab" href="#esl-top-tab-status" role="tab"><span class="dashicons dashicons-update"></span>Настройка соответствия статусов</a>
                        </li>
                    </ul>

                    <div class="tab-content wc-esl-top-tab-content pt-4">
                    <div class="tab-pane fade show active" id="esl-top-tab-system" role="tabpanel">
                    <div class="card">
                        <div class="card-header">
							<?php esc_html_e('Основные настройки', 'eshoplogisticru' ) ?>

                            <div class="d-inline-flex align-items-center">
                                <button type="button" class="btn btn-primary" id="updateCache">
								    <?php esc_html_e( 'Сбросить кэш', 'eshoplogisticru' ) ?>
                                </button>
                                <div class="help-tip ml-2" tabindex="0" aria-label="<?php esc_attr_e( 'Для чего нужен сброс кэша', 'eshoplogisticru' ); ?>" aria-describedby="esl-reset-cache-help">
                                    <p id="esl-reset-cache-help" role="tooltip"><?php esc_html_e( 'Плагин временно сохраняет данные о доставке, чтобы работать быстрее. Если вы изменили настройки в личном кабинете eShopLogistic, а в магазине всё ещё отображаются старые данные, сбросьте кэш. Плагин заново загрузит данные при следующем обращении.', 'eshoplogisticru' ); ?></p>
                                </div>
                            </div>
                        </div>
                        <div class="card-body">

                            <div class="form-group row align-items-center mb-3">
                                <label for="" class="col-sm-5 col-form-label">
									<?php esc_html_e( 'Включить / выключить', 'eshoplogisticru' ) ?>
                                </label>
                                <div class="col-sm-5">
                                    <div class="custom-control custom-switch">
                                        <input
                                                type="checkbox"
                                                class="custom-control-input"
                                                id="enablePlugin"
                                                name="enable_plugin"
                                            <?php echo esc_attr($plugin_enable === '1' ? 'checked' : '') ?>
                                        >
                                        <label class="custom-control-label" for="enablePlugin"></label>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group row align-items-center mb-3">
                                <label for="" class="col-sm-5 col-form-label">
									<?php esc_html_e( 'Включить / выключить корзинный виджет', 'eshoplogisticru' ) ?>
                                </label>
                                <div class="col-sm-5">
                                    <div class="custom-control custom-switch">
                                        <input
                                                type="checkbox"
                                                class="custom-control-input"
                                                id="enableFrame"
                                                name="enable_frame"
                                            <?php echo esc_attr($frame_enable === '1' ? 'checked' : '') ?>
                                        >
                                        <label class="custom-control-label" for="enableFrame">
                                            <div class="help-tip">
                                                <p>
                                                    При включении в корзине будет работать виджет выбора службы доставки
                                                    с единой картой ПВЗ. При выключении - стандартная логика (все службы
                                                    по отдельности). Работает только в классической (шорткодной)
                                                    корзине — в блочной корзине (WooCommerce Cart block) пока не
                                                    поддерживается.
                                                </p>
                                            </div>
                                        </label>
                                    </div>
                                </div>
                            </div>
							<?php // Строка выводится всегда (скрыта, если предупреждения нет): её обновляет settings.js после сохранения ключа ?>
                            <div class="form-group row mb-3" id="eslWidgetKeyWarning"<?php echo $widget_key_warning ? '' : ' style="display:none"'; ?>>
                                <div class="col-sm-10">
                                    <div class="alert alert-warning mb-0"><?php echo esc_html( $widget_key_warning ) ?></div>
                                </div>
                            </div>

                            <div class="form-group row align-items-center mb-3">
                                <label for="" class="col-sm-5 col-form-label">
									<?php esc_html_e( 'Включить / выключить стоимость доставки в сумме заказа', 'eshoplogisticru' ) ?>
                                </label>
                                <div class="col-sm-5">
                                    <div class="custom-control custom-switch">
                                        <input
                                                type="checkbox"
                                                class="custom-control-input"
                                                id="enablePluginPriceShipping"
                                                name="enable_plugin_price_shipping"
                                            <?php echo esc_attr($plugin_enable_price_shipping === '1' ? 'checked' : '') ?>
                                        >
                                        <label class="custom-control-label" for="enablePluginPriceShipping"></label>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group row align-items-center mb-3">
                                <label for="" class="col-sm-5 col-form-label">
									<?php esc_html_e( 'Включить / выключить логирование запросов', 'eshoplogisticru' ) ?>
                                </label>
                                <div class="col-sm-5">
                                    <div class="custom-control custom-switch">
                                        <input
                                                type="checkbox"
                                                class="custom-control-input"
                                                id="enablePluginLog"
                                                name="enable_plugin_log"
                                            <?php echo esc_attr($plugin_enable_log === '1' ? 'checked' : '') ?>
                                        >
                                        <label class="custom-control-label" for="enablePluginLog">
                                            <div class="help-tip">
                                                <p>
                                                    Если включен данный параметр, отладочные логи плагина (запросы к API,
                                                    расчёт доставки, ошибки cron и выгрузки заказов) будут записываться
                                                    в журнал WooCommerce — в основном под источником «wc-esl-shipping»,
                                                    часть записей об ошибках выгрузки и статусах cron — под источниками
                                                    «esl-error-load-unloading» и «esl-info-cron-status».<br>
                                                    Посмотреть журналы:
                                                    <a href="<?php echo esc_url(admin_url('admin.php?page=wc-status&tab=logs')); ?>">
                                                        WooCommerce → Статус → Журналы</a>
                                                </p>
                                            </div>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group row align-items-center mb-3">
                                <label for="" class="col-sm-5 col-form-label">
									<?php esc_html_e( 'Удалять данные плагина при его удалении', 'eshoplogisticru' ) ?>
                                </label>
                                <div class="col-sm-5">
                                    <div class="custom-control custom-switch">
                                        <input
                                                type="checkbox"
                                                class="custom-control-input"
                                                id="uninstallDeleteData"
                                                name="uninstall_delete_data"
                                            <?php echo esc_attr($uninstall_delete_data === '1' ? 'checked' : '') ?>
                                        >
                                        <label class="custom-control-label" for="uninstallDeleteData">
                                            <div class="help-tip">
                                                <p>
                                                    Выключено (по умолчанию): при удалении плагина через «Плагины → Удалить»
                                                    сохраняются настройки (в том числе ключ API) и служебная таблица —
                                                    при повторной установке плагин продолжит работу с ними. Удаляются только
                                                    задания cron и кэш.<br>
                                                    Включено: удаляются также все настройки плагина, ключи, служебная
                                                    таблица и история миграций. Данные доставки и выгрузки в уже
                                                    оформленных заказах остаются в любом случае. Деактивация плагина
                                                    ничего не удаляет.
                                                </p>
                                            </div>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group row align-items-center mb-3">
                                <label for="" class="col-sm-5 col-form-label">
									<?php esc_html_e('Единица измерения габаритов ', 'eshoplogisticru' ) ?>
                                </label>
                                <div class="col-sm-5">
                                    <select id="dimensionMeasurement" name="dimension_measurement">
                                        <option value="mm" <?php echo esc_attr($dimension_measurement === 'mm' ? 'selected' : '') ?>>
                                            Миллиметры
                                        </option>
                                        <option value="cm" <?php echo esc_attr($dimension_measurement === 'cm' ? 'selected' : '') ?>>
                                            Сантиметры
                                        </option>
                                        <option value="m" <?php echo esc_attr($dimension_measurement === 'm' ? 'selected' : '') ?>>
                                            Метры
                                        </option>
                                    </select>
                                </div>
                            </div>


                            <div class="form-group row align-items-center mb-3">
                                <label for="" class="col-sm-2 col-form-label">
									<?php esc_html_e( 'API Ключ', 'eshoplogisticru' ) ?>
                                </label>
                                <div class="col-sm-8">
                                    <form action="/" method="post" id="apiKeyForm">
                                        <div class="input-group input-group-inline">
                                            <input
                                                    type="text"
                                                    class="form-control"
                                                    placeholder="<?php esc_html_e( 'API Ключ', 'eshoplogisticru' ) ?>"
                                                    id="apiKeyInput"
                                                    name="api_key"
                                                    value="<?php echo esc_attr( $api_key ) ?>"
                                            >
                                            <div class="input-group-append">
                                                <button class="btn btn-primary" type="submit">
													<?php esc_html_e( 'Сохранить', 'eshoplogisticru' ) ?>
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>

							<?php
							// Ошибка синхронизации (например, "закончился баланс") означает, что мы не
							// смогли получить свежее состояние аккаунта — показывать в этом случае старое
							// сохранённое account_blocked как достоверный статус было бы обманчиво.
							$statusBadgeClass = 'badge-success';
							$statusBadgeText  = __( 'Активен', 'eshoplogisticru' );
							if ( $account_sync_error ) {
								$statusBadgeClass = 'badge-warning';
								$statusBadgeText  = __( 'Ошибка синхронизации', 'eshoplogisticru' );
							} elseif ( $account_blocked === '1' ) {
								$statusBadgeClass = 'badge-danger';
								$statusBadgeText  = __( 'Заблокирован', 'eshoplogisticru' );
							}
							?>
                            <div class="form-group row align-items-center mb-3" id="apiKeyStatusBlock" <?php echo empty( $api_key ) ? 'style="display:none;"' : '' ?>>
                                <label for="" class="col-sm-2 col-form-label">
									<?php esc_html_e( 'Статус ключа', 'eshoplogisticru' ) ?>
                                </label>
                                <div class="col-sm-8">
                                    <span id="apiKeyStatusBadge" class="badge <?php echo esc_attr( $statusBadgeClass ) ?>">
										<?php echo esc_html( $statusBadgeText ) ?>
                                    </span>
                                    <span class="ml-3">
										<?php esc_html_e( 'Баланс:', 'eshoplogisticru' ) ?>
                                        <strong id="apiKeyStatusBalance"><?php echo esc_html( $account_balance ) ?></strong>
                                        (~<span id="apiKeyStatusPaidDaysText"><?php echo esc_html( $account_paid_days_text ) ?></span>)
                                    </span>
                                    <span class="ml-3" id="apiKeyStatusFreeDaysBlock" <?php echo empty( $account_free_days ) ? 'style="display:none;"' : '' ?>>
										<?php esc_html_e( 'Бесплатных дней:', 'eshoplogisticru' ) ?>
                                        <strong id="apiKeyStatusFreeDays"><?php echo esc_html( $account_free_days ) ?></strong>
                                    </span>
                                    <div class="mt-2 text-danger" id="apiKeyStatusErrorMsg" <?php echo $account_sync_error ? '' : 'style="display:none;"' ?>>
										<?php echo esc_html( $account_sync_error ) ?>
                                    </div>
                                </div>
                            </div>

							<?php
							$style = '';
							if ( ! $moduleVersion ) {
								$style = ' style="display:none;"';
							}
							?>
                            <div class="form-group row align-items-center mb-3" <?php echo esc_attr($style) ?>>
                                <label for="" class="col-sm-2 col-form-label">
									<?php esc_html_e( 'Ключ корзинного виджета', 'eshoplogisticru' ) ?>
                                </label>
                                <div class="col-sm-8">
                                    <form action="/" method="post" id="apiKeyWCartForm">
                                        <div class="input-group input-group-inline">
                                            <input
                                                    type="text"
                                                    class="form-control"
                                                    placeholder="<?php esc_html_e( 'Ключ корзинного виджета', 'eshoplogisticru' ) ?>"
                                                    id="apiKeyWCartInput"
                                                    name="api_key_wcart"
                                                    value="<?php echo esc_attr( $api_key_wcart ) ?>"
                                            >
                                            <div class="input-group-append">
                                                <button class="btn btn-primary" type="submit">
													<?php esc_html_e( 'Сохранить', 'eshoplogisticru' ) ?>
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <div class="form-group row align-items-center mb-3">
                                <label for="" class="col-sm-2 col-form-label">
									<?php esc_html_e( 'API Ключ для яндекс карты', 'eshoplogisticru' ) ?>
                                    <div class="help-tip">
                                        <p>
                                            Для активации поиска на яндекс картах
                                        </p>
                                    </div>
                                </label>
                                <div class="col-sm-8">
                                    <form action="/" method="post" id="apiKeyYaForm">
                                        <div class="input-group input-group-inline">
                                            <input
                                                    type="text"
                                                    class="form-control"
                                                    placeholder="<?php esc_html_e( 'API Ключ для яндекс карты', 'eshoplogisticru' ) ?>"
                                                    id="apiKeyYaInput"
                                                    name="api_ya_key"
                                                    value="<?php echo esc_attr( $api_key_ya ) ?>"
                                            >
                                            <div class="input-group-append">
                                                <button class="btn btn-primary" type="submit">
													<?php esc_html_e( 'Сохранить', 'eshoplogisticru' ) ?>
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>

                        </div>
                    </div>

                        <div class="card" id="esl-sender-cities">
                            <div class="card-header">Города отправки</div>
                            <div class="card-body">
                                <p class="esl-sender-cities-description">Добавьте города отправки, затем выберите город в настройках способа доставки WooCommerce. В режиме виджета город выбирает покупатель.</p>
                                <input type="hidden" class="esl-sender-cities-data" value="<?php echo esc_attr(wp_json_encode(SenderCities::getList())); ?>">
                                <div class="esl-sender-cities-list"></div>
                                <div class="esl-sender-cities-search-row">
                                    <input id="esl-sender-cities-query" class="form-control esl-sender-cities-query" aria-label="Название города отправки" placeholder="Название города (не менее 2 символов)">
                                    <button type="button" class="btn btn-outline-primary esl-sender-cities-search">Найти город</button>
                                    <button type="button" class="btn btn-outline-secondary esl-sender-cities-clear">Очистить поиск</button>
                                </div>
                                <div class="esl-sender-cities-results" aria-live="polite"></div>
                                <div class="esl-sender-cities-actions">
                                    <button type="button" class="btn btn-primary esl-sender-cities-save">Сохранить города</button>
                                    <span class="esl-sender-cities-status" role="status"></span>
                                </div>
                            </div>
                        </div>

                    </div>
                    <div class="tab-pane fade" id="esl-top-tab-paytypes" role="tabpanel">
                    <div class="card">
                        <div class="card-header">
							<?php esc_html_e( 'Настройка соответствия типов оплат', 'eshoplogisticru' ) ?>
                        </div>

                        <div class="card-body">
                            <form action="/" method="post" id="eslPayTypeForm">
                                <p class="esl-payment-description"><?php esc_html_e( 'Для каждого способа оплаты магазина выберите соответствующий тип оплаты eShopLogistic.', 'eshoplogisticru' ); ?></p>
                                <div class="esl-payment-methods">
                                <?php if ( ! empty( $paymentGateways ) ) : ?>
                                    <?php foreach ( $paymentGateways as $paymentGateway ) : ?>
                                        <fieldset class="esl-payment-method">
                                            <legend><?php echo esc_html( $paymentGateway->title ); ?></legend>
                                            <div class="esl-payment-choices">
                                                <label class="esl-payment-choice">
<input
                                                            type="radio"
                                                            name="esl_pay_type[<?php echo esc_attr( $paymentGateway->id ) ?>]"
                                                            value="<?php echo esc_attr(\eshoplogistic\WCEshopLogistic\DB\PaymentGatewaysRepository::PAYTYPE_CASH) ?>"
                                                            <?php if(isset($paymentMethods[ $paymentGateway->id ])):?>
														        <?php echo ( $paymentMethods[ $paymentGateway->id ] === \eshoplogistic\WCEshopLogistic\DB\PaymentGatewaysRepository::PAYTYPE_CASH ) ? 'checked' : '' ?>
                                                            <?php endif; ?>
                                                    />
                                                    <span><?php echo esc_html( \eshoplogistic\WCEshopLogistic\DB\PaymentGatewaysRepository::PAYTYPE_CASH_RU ); ?></span>
                                                </label>
                                                <label class="esl-payment-choice">
<input
                                                            type="radio"
                                                            name="esl_pay_type[<?php echo esc_attr( $paymentGateway->id ) ?>]"
                                                            value="<?php echo esc_attr(\eshoplogistic\WCEshopLogistic\DB\PaymentGatewaysRepository::PAYTYPE_CARD) ?>"
	                                                        <?php if(isset($paymentMethods[ $paymentGateway->id ])):?>
                                                                <?php echo ( $paymentMethods[ $paymentGateway->id ] === \eshoplogistic\WCEshopLogistic\DB\PaymentGatewaysRepository::PAYTYPE_CARD ) ? 'checked' : '' ?>
	                                                        <?php endif; ?>
                                                    />
                                                    <span><?php echo esc_html( \eshoplogistic\WCEshopLogistic\DB\PaymentGatewaysRepository::PAYTYPE_CARD_RU ); ?></span>
                                                </label>
                                                <label class="esl-payment-choice">
<input
                                                            type="radio"
                                                            name="esl_pay_type[<?php echo esc_attr( $paymentGateway->id ) ?>]"
                                                            value="<?php echo esc_attr(\eshoplogistic\WCEshopLogistic\DB\PaymentGatewaysRepository::PAYTYPE_CASHLESS) ?>"
	                                                        <?php if(isset($paymentMethods[ $paymentGateway->id ])):?>
														        <?php echo ( $paymentMethods[ $paymentGateway->id ] === \eshoplogistic\WCEshopLogistic\DB\PaymentGatewaysRepository::PAYTYPE_CASHLESS ) ? 'checked' : '' ?>
	                                                        <?php endif; ?>
                                                    />
                                                    <span><?php echo esc_html( \eshoplogistic\WCEshopLogistic\DB\PaymentGatewaysRepository::PAYTYPE_CASHLESS_RU ); ?></span>
                                                </label>
                                                <label class="esl-payment-choice">
<input
                                                            type="radio"
                                                            name="esl_pay_type[<?php echo esc_attr( $paymentGateway->id ) ?>]"
                                                            value="<?php echo esc_attr(\eshoplogistic\WCEshopLogistic\DB\PaymentGatewaysRepository::PAYTYPE_PREPAY) ?>"
	                                                        <?php if(isset($paymentMethods[ $paymentGateway->id ])):?>
														        <?php echo ( $paymentMethods[ $paymentGateway->id ] === \eshoplogistic\WCEshopLogistic\DB\PaymentGatewaysRepository::PAYTYPE_PREPAY ) ? 'checked' : '' ?>
	                                                        <?php endif; ?>
                                                    />
                                                    <span><?php echo esc_html( \eshoplogistic\WCEshopLogistic\DB\PaymentGatewaysRepository::PAYTYPE_PREPAY_RU ); ?></span>
                                                </label>
                                                <label class="esl-payment-choice">
<input
                                                            type="radio"
                                                            name="esl_pay_type[<?php echo esc_attr( $paymentGateway->id ) ?>]"
                                                            value="<?php echo ( $moduleVersion ) ? esc_attr(\eshoplogistic\WCEshopLogistic\DB\PaymentGatewaysRepository::PAYTYPE_UPON_V2) : esc_attr(\eshoplogistic\WCEshopLogistic\DB\PaymentGatewaysRepository::PAYTYPE_UPON) ?>"
														<?php
														if(isset($paymentMethods[ $paymentGateway->id ])){
                                                            if ( $moduleVersion ) {
                                                                echo ( $paymentMethods[ $paymentGateway->id ] === \eshoplogistic\WCEshopLogistic\DB\PaymentGatewaysRepository::PAYTYPE_UPON_V2 ) ? 'checked' : '';
                                                            } else {
                                                                echo ( $paymentMethods[ $paymentGateway->id ] === \eshoplogistic\WCEshopLogistic\DB\PaymentGatewaysRepository::PAYTYPE_UPON ) ? 'checked' : '';
                                                            }
														}
														?>
                                                    />
                                                    <span><?php echo esc_html( \eshoplogistic\WCEshopLogistic\DB\PaymentGatewaysRepository::PAYTYPE_UPON_RU ); ?></span>
                                                </label>
                                            </div>
                                        </fieldset>
                                    <?php endforeach; ?>
                                <?php else : ?>
                                    <p><?php esc_html_e( 'Нет включённых способов оплаты. Добавьте их в настройках WooCommerce.', 'eshoplogisticru' ); ?></p>
                                <?php endif; ?>
                                </div>

                                <button class="btn btn-primary" type="submit">
									<?php esc_html_e( 'Сохранить', 'eshoplogisticru' ) ?>
                                </button>
                            </form>
                        </div>
                    </div>

                    </div>
                    <div class="tab-pane fade" id="esl-top-tab-widget" role="tabpanel">
                    <div class="card wc-esl-settings-widget">
                        <div class="card-header">
							<?php
							if ( $moduleVersion ) {
								esc_html_e( 'Виджет в карточку товара', 'eshoplogisticru' );
							} else {
								esc_html_e( 'Виджет', 'eshoplogisticru' );
							}
							?>
                        </div>

                        <div class="card-body" id="eslWidgetFormWrap">
                            <div class="form-group row align-items-center mb-3">
                                <label for="" class="col-sm-2 col-form-label">
									<?php esc_html_e( 'Ключ виджета', 'eshoplogisticru' ) ?>
                                </label>
                                <div class="col-sm-8">
                                    <form action="/" method="post" id="eslWidgetKeyForm">
                                        <div class="input-group input-group-inline">
                                            <input
                                                    type="text"
                                                    class="form-control"
                                                    placeholder="<?php esc_html_e( 'Ключ виджета', 'eshoplogisticru' ) ?>"
                                                    id="eslWidgetKey"
                                                    name="esl_widget_key"
                                                    value="<?php echo esc_attr( $widget_key ) ?>"
                                            />
                                            <div class="input-group-append">
                                                <button class="btn btn-primary" type="submit">
													<?php esc_html_e('Сохранить', 'eshoplogisticru' ) ?>
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <div class="form-group row align-items-center mb-3">
                                <label for="" class="col-sm-2 col-form-label">
									<?php esc_html_e( 'Секретный код', 'eshoplogisticru' ) ?>
                                </label>
                                <div class="col-sm-8">
                                    <form action="/" method="post" id="eslWidgetSecretCodeForm">
                                        <div class="input-group input-group-inline">
                                            <input
                                                    type="text"
                                                    class="form-control"
                                                    placeholder="<?php esc_html_e( 'Секретный код', 'eshoplogisticru' ) ?>"
                                                    id="eslWidgetSecretCode"
                                                    name="esl_widget_secret_code"
                                                    value="<?php echo esc_attr( $secret_code ) ?>"
                                            />
                                            <div class="input-group-append">
                                                <button class="btn btn-primary" type="submit">
													<?php esc_html_e( 'Сохранить', 'eshoplogisticru' ) ?>
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <div class="form-group row align-items-center mb-3">
                                <label for="" class="col-sm-2 col-form-label">
									<?php esc_html_e( 'Название для кнопки виджета', 'eshoplogisticru' ) ?>
                                </label>
                                <div class="col-sm-8">
                                    <form action="/" method="post" id="eslWidgetButForm">
                                        <div class="input-group input-group-inline">
                                            <input
                                                    type="text"
                                                    class="form-control"
                                                    placeholder="<?php esc_html_e( 'Название для кнопки виджета', 'eshoplogisticru' ) ?>"
                                                    id="eslWidgetBut"
                                                    name="esl_widget_but"
                                                    value="<?php echo esc_attr( $widget_but ) ?>"
                                            />
                                            <div class="input-group-append">
                                                <button class="btn btn-primary" type="submit">
													<?php esc_html_e( 'Сохранить', 'eshoplogisticru' ) ?>
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>

                    </div>
                    <div class="tab-pane fade" id="esl-top-tab-extra" role="tabpanel">
                        <div class="wc-esl-settings-others" id="eslOthersFormWrap">
                                    <form action="/" method="post" id="eslAddForm">
                                        <section class="card esl-extra-section" aria-labelledby="esl-extra-widget-title">
                                            <h3 class="card-header" id="esl-extra-widget-title">Оформление заказа и виджет</h3>
                                        <div class="card-body">
                                        <div class="input-group">
                                            <label for="esl-extra-citiesTips" class="col-sm-4 col-form-label">
												<?php esc_html_e( 'Описание подсказки для списка городов', 'eshoplogisticru' ) ?>
                                            </label>
											<?php
											$citiesTips = '';
											if ( isset( $add_form['citiesTips'] ) ) {
												$citiesTips = $add_form['citiesTips'];
											}
											?>
                                            <input
                                                    type="text"
                                                    placeholder="<?php esc_html_e( 'Подсказка для выбора города', 'eshoplogisticru' ) ?>"
                                                    id="esl-extra-citiesTips" name="citiesTips"
                                                    class="form-control col-sm-8"
                                                    value="<?php echo esc_attr( $citiesTips ) ?>"
                                            />
                                        </div>

                                        <div class="input-group">
                                            <label for="esl-extra-pvzName" class="col-sm-4 col-form-label">
			                                    <?php esc_html_e( 'Название кнопки для выбора ПВЗ', 'eshoplogisticru' ) ?>
                                            </label>
		                                    <?php
		                                    $pvzName = '';
		                                    if ( isset( $add_form['pvzName'] ) ) {
			                                    $pvzName = $add_form['pvzName'];
		                                    }
		                                    ?>
                                            <input
                                                    type="text"
                                                    placeholder="<?php esc_html_e( 'Название кнопки для выбора ПВЗ', 'eshoplogisticru' ) ?>"
                                                    id="esl-extra-pvzName" name="pvzName"
                                                    class="form-control col-sm-8"
                                                    value="<?php echo esc_attr( $pvzName ) ?>"
                                            />
                                        </div>

                                        <div class="input-group">
                                            <label for="esl-extra-paymentCalc" class="col-sm-4 col-form-label">
												<?php esc_html_e( 'Контролировать способ оплаты', 'eshoplogisticru' ) ?>
                                            </label>
											<?php
											$paymentCalc = '';
											if ( isset( $add_form['paymentCalc'] ) ) {
												$paymentCalc = $add_form['paymentCalc'];
											}
											?>
                                            <input
                                                    type="checkbox"
                                                    placeholder="<?php esc_html_e( 'Контролировать способ оплаты', 'eshoplogisticru' ) ?>"
                                                    id="esl-extra-paymentCalc" name="paymentCalc"
                                                    class="col-sm-8 form-control checkbox"
											<?php echo ( $paymentCalc == 'true' ) ? 'checked=checked' : ''; ?>
                                            />
                                        </div>

										<?php if ( $moduleVersion ): ?>
                                            <div class="input-group">
                                                <label for="esl-extra-checkDelivery" class="col-sm-4 col-form-label">
													<?php esc_html_e('Разрешить оформлять заказ без выбора доставки (корзинный виджет)', 'eshoplogisticru' ) ?>
                                                </label>
												<?php
												$checkDelivery = '';
												if ( isset( $add_form['checkDelivery'] ) ) {
													$checkDelivery = $add_form['checkDelivery'];
												}
												?>
                                                <input
                                                        type="checkbox"
                                                        placeholder="<?php esc_html_e( 'Разрешить оформлять заказ без выбора доставки (корзинный виджет)', 'eshoplogisticru' ) ?>"
                                                        id="esl-extra-checkDelivery" name="checkDelivery"
                                                        class="col-sm-8 form-control checkbox"
												<?php echo ( $checkDelivery == 'true' ) ? 'checked=checked' : ''; ?>
                                                />
                                            </div>

                                            <div class="input-group">
                                                <label for="esl-extra-citySelectModal" class="col-sm-4 col-form-label">
													<?php esc_html_e( 'Изменить способ выбора города', 'eshoplogisticru' ) ?>
                                                </label>
												<?php
												$citySelectModal = '';
												if ( isset( $add_form['citySelectModal'] ) ) {
													$citySelectModal = $add_form['citySelectModal'];
												}
												?>
                                                <input
                                                        type="checkbox"
                                                        placeholder="<?php esc_html_e( 'Изменить способ выбора города', 'eshoplogisticru' ) ?>"
                                                        id="esl-extra-citySelectModal" name="citySelectModal"
                                                        class="col-sm-8 form-control checkbox"
												<?php echo ( $citySelectModal == 'true' ) ? 'checked=checked' : ''; ?>
                                                />
                                            </div>

											<?php
											$eslLoader = '';
											$eslLodaerImg = '';
											if ( isset( $add_form['eslLoader'] ) ) {
												$eslLoader = $add_form['eslLoader'];
                                                $eslLodaerImg = wp_get_attachment_image_url($eslLoader, 'full');
											}
											?>
                                            <div class="input-group esl-loader-image">
                                                <label for="esl-extra-upload" class="col-sm-4 col-form-label">
		                                            <?php esc_html_e( 'Изображение для загрузки', 'eshoplogisticru' ) ?>
                                                </label>
                                                <img src="<?php echo esc_url( $eslLodaerImg )?>" width="96" alt="Предпросмотр изображения загрузки"/>
                                                <div class="ml-1">
                                                    <input type="hidden" id="esl-extra-eslLoader" name="eslLoader" value="<?php echo esc_attr($eslLoader)?>"/>
                                                    <button type="button" id="esl-extra-upload" class="upload_image_button button">Загрузить
                                                    </button>
                                                    <button type="button" class="remove_image_button button" aria-label="Удалить изображение">×</button>
                                                </div>
                                            </div>
										<?php endif; ?>

                                        </div>
                                        </section>
                                        <section class="card esl-extra-section" aria-labelledby="esl-extra-address-title">
                                            <h3 class="card-header" id="esl-extra-address-title">Поля адреса</h3>
                                        <div class="card-body">
                                        <div class="input-group">
                                            <label for="esl-extra-billingCity" class="col-sm-4 col-form-label">
			                                    <?php esc_html_e( 'Поле адреса доставки (Billing)', 'eshoplogisticru' ) ?>
                                            </label>
		                                    <?php
		                                    $billingList = array();
		                                    if(isset($add_form['billingCity']) && !is_array($add_form['billingCity'])){
			                                    $billingList[] = $add_form['billingCity'];
		                                    }elseif ( isset( $add_form['billingCity'] ) ) {
			                                    $billingList = $add_form['billingCity'];
		                                    }
		                                    ?>

                                            <select id="esl-extra-billingCity" name="billingCity">
                                                <option value="billing_city">По умолчанию</option>
			                                    <?php
			                                    foreach ( $list_fields['billing'] as $value => $label ) {
				                                    $selected = ( in_array( $value, $billingList ) ) ? 'selected' : '';
				                                    echo '<option value="' . esc_attr( $value ) . '"' . esc_attr($selected) . '>' . esc_attr($label['label']) . ' - '.esc_attr($value).'</option>';
			                                    }
			                                    ?>
                                            </select>

                                        </div>

                                        <div class="input-group">
                                            <label for="esl-extra-shippingCity" class="col-sm-4 col-form-label">
			                                    <?php esc_html_e( 'Поле другого адреса доставки (Shipping)', 'eshoplogisticru' ) ?>
                                            </label>
		                                    <?php
		                                    $billingList = array();
		                                    if(isset($add_form['shippingCity']) && !is_array($add_form['shippingCity'])){
			                                    $billingList[] = $add_form['shippingCity'];
		                                    }elseif ( isset( $add_form['shippingCity'] ) ) {
			                                    $billingList = $add_form['shippingCity'];
		                                    }
		                                    ?>

                                            <select id="esl-extra-shippingCity" name="shippingCity">
                                                <option value="shipping_city">По умолчанию</option>
			                                    <?php
			                                    foreach ( $list_fields['shipping'] as $value => $label ) {
				                                    $selected = ( in_array( $value, $billingList ) ) ? 'selected' : '';
				                                    echo '<option value="' . esc_attr( $value ) . '"' . esc_attr($selected) . '>' . esc_attr($label['label']) . ' - '.esc_attr($value).'</option>';
			                                    }
			                                    ?>
                                            </select>

                                        </div>

                                        <div class="input-group">
                                            <label for="esl-extra-offAddressCheck" class="col-sm-4 col-form-label">
			                                    <?php esc_html_e( 'Отключить скрытие полей адреса при выборе ПВЗ', 'eshoplogisticru' ) ?>
                                            </label>
		                                    <?php
		                                    $offAddressCheck = '';
		                                    if ( isset( $add_form['offAddressCheck'] ) ) {
			                                    $offAddressCheck = $add_form['offAddressCheck'];
		                                    }
		                                    ?>
                                            <input
                                                    type="checkbox"
                                                    placeholder="<?php esc_html_e( 'Отключить скрытие полей адреса при выборе ПВЗ', 'eshoplogisticru' ) ?>"
                                                    id="esl-extra-offAddressCheck" name="offAddressCheck"
                                                    class="col-sm-8 form-control checkbox"
		                                    <?php echo ( $offAddressCheck == 'true' ) ? 'checked=checked' : ''; ?>
                                            />
                                        </div>


                                        </div>
                                        </section>
                                        <div class="esl-extra-actions">
                                        <button class="btn btn-primary" type="submit">
											<?php esc_html_e( 'Сохранить', 'eshoplogisticru' ) ?>
                                        </button>
                                        </div>
                                    </form>
                        </div>
                    </div>
                    <div class="tab-pane fade" id="esl-top-tab-export" role="tabpanel">
					<?php if ( $moduleVersion ): ?>
                        <div class="card wc-esl-settings-export">
                            <div class="card-header">
								<?php esc_html_e( 'Настройки выгрузки заказов', 'eshoplogisticru' ) ?>
                            </div>

                            <div class="card-body" id="eslExportFormWrap">
                                <div class="form-group row align-items-center mb-3">
                                    <div class="col-sm-12">
                                        <form action="/" method="post" id="eslExportForm">
                                            <h3 class="esl-export-heading"><?php esc_html_e( 'Данные отправителя', 'eshoplogisticru' ); ?></h3>
                                            <div class="input-group">
                                                <label for="" class="col-sm-4 col-form-label">
													<?php esc_html_e( 'Имя', 'eshoplogisticru' ) ?>
                                                    <label>
                                                        <div class="help-tip">
                                                            <p>
                                                                Имя отправителя.
                                                            </p>
                                                        </div>
                                                    </label>
                                                </label>
												<?php
												$sender_name = '';
												if ( isset( $export_form['sender-name'] ) ) {
													$sender_name = $export_form['sender-name'];
												}
												?>
                                                <input
                                                        type="text"
                                                        class="form-control"
                                                        placeholder="<?php esc_html_e('Имя', 'eshoplogisticru' ) ?>"
                                                        name="sender-name"
                                                        class="col-sm-8"
                                                        value="<?php echo esc_attr( $sender_name ) ?>"
                                                />
                                            </div>
                                            <div class="input-group">
                                                <label for="" class="col-sm-4 col-form-label">
													<?php esc_html_e( 'Телефон', 'eshoplogisticru' ) ?>
                                                    <label>
                                                        <div class="help-tip">
                                                            <p>
                                                                Телефон отправителя.
                                                            </p>
                                                        </div>
                                                    </label>
                                                </label>
												<?php
												$sender_phone = '';
												if ( isset( $export_form['sender-phone'] ) ) {
													$sender_phone = $export_form['sender-phone'];
												}
												?>
                                                <input
                                                        type="text"
                                                        class="form-control"
                                                        placeholder="<?php esc_html_e( 'Телефон', 'eshoplogisticru' ) ?>"
                                                        name="sender-phone"
                                                        class="col-sm-8"
                                                        value="<?php echo esc_attr( $sender_phone ) ?>"
                                                />
                                            </div>
                                            <div class="input-group">
                                                <label for="" class="col-sm-4 col-form-label">
			                                        <?php esc_html_e( 'Электронная почта', 'eshoplogisticru' ) ?>
                                                    <label>
                                                        <div class="help-tip">
                                                            <p>
                                                                Электронная почта.
                                                            </p>
                                                        </div>
                                                    </label>
                                                </label>
		                                        <?php
		                                        $sender_email = '';
		                                        if ( isset( $export_form['sender-email'] ) ) {
			                                        $sender_email = $export_form['sender-email'];
		                                        }
		                                        ?>
                                                <input
                                                        type="text"
                                                        class="form-control"
                                                        placeholder="<?php esc_html_e( 'Электронная почта', 'eshoplogisticru' ) ?>"
                                                        name="sender-email"
                                                        class="col-sm-8"
                                                        value="<?php echo esc_attr( $sender_email ) ?>"
                                                />
                                            </div>

                                            <div class="input-group">
                                                <label for="" class="col-sm-4 col-form-label">
													<?php esc_html_e( 'Регион', 'eshoplogisticru' ) ?>
                                                    <label>
                                                        <div class="help-tip">
                                                            <p>
                                                                Электронная почта.
                                                            </p>
                                                        </div>
                                                    </label>
                                                </label>
												<?php
												$sender_region = '';
												if ( isset( $export_form['sender-region'] ) ) {
													$sender_region = $export_form['sender-region'];
												}
												?>
                                                <input
                                                        type="text"
                                                        class="form-control"
                                                        placeholder="<?php esc_html_e( 'Регион', 'eshoplogisticru' ) ?>"
                                                        name="sender-region"
                                                        class="col-sm-8"
                                                        value="<?php echo esc_attr( $sender_region ) ?>"
                                                />
                                            </div>
                                            <div class="input-group">
                                                <label for="" class="col-sm-4 col-form-label">
													<?php esc_html_e( 'Населённый пункт', 'eshoplogisticru' ) ?>
                                                    <label>
                                                        <div class="help-tip">
                                                            <p>
                                                                Адрес для забора груза, если забирает транспортная
                                                                компания.
                                                            </p>
                                                        </div>
                                                    </label>
                                                </label>
												<?php
												$sender_city = '';
												if ( isset( $export_form['sender-city'] ) ) {
													$sender_city = $export_form['sender-city'];
												}
												?>
                                                <input
                                                        type="text"
                                                        class="form-control"
                                                        placeholder="<?php esc_html_e( 'Населённый пункт:', 'eshoplogisticru' ) ?>"
                                                        name="sender-city"
                                                        class="col-sm-8"
                                                        value="<?php echo esc_attr( $sender_city ) ?>"
                                                />
                                            </div>

                                            <div class="input-group">
                                                <label for="" class="col-sm-4 col-form-label">
													<?php esc_html_e( 'Улица', 'eshoplogisticru' ) ?>
                                                    <label>
                                                        <div class="help-tip">
                                                            <p>
                                                                Адрес для забора груза, если забирает транспортная
                                                                компания.
                                                            </p>
                                                        </div>
                                                    </label>
                                                </label>
												<?php
												$sender_street = '';
												if ( isset( $export_form['sender-street'] ) ) {
													$sender_street = $export_form['sender-street'];
												}
												?>
                                                <input
                                                        type="text"
                                                        class="form-control"
                                                        placeholder="<?php esc_html_e( 'Улица', 'eshoplogisticru' ) ?>"
                                                        name="sender-street"
                                                        class="col-sm-8"
                                                        value="<?php echo esc_attr( $sender_street ) ?>"
                                                />
                                            </div>

                                            <div class="input-group">
                                                <label for="" class="col-sm-4 col-form-label">
													<?php esc_html_e( 'Здание', 'eshoplogisticru' ) ?>
                                                    <label>
                                                        <div class="help-tip">
                                                            <p>
                                                                Адрес для забора груза, если забирает транспортная
                                                                компания.
                                                            </p>
                                                        </div>
                                                    </label>
                                                </label>
												<?php
												$sender_house = '';
												if ( isset( $export_form['sender-house'] ) ) {
													$sender_house = $export_form['sender-house'];
												}
												?>
                                                <input
                                                        type="text"
                                                        class="form-control"
                                                        placeholder="<?php esc_html_e( 'Здание', 'eshoplogisticru' ) ?>"
                                                        name="sender-house"
                                                        class="col-sm-8"
                                                        value="<?php echo esc_attr( $sender_house ) ?>"
                                                />
                                            </div>

                                            <div class="input-group">
                                                <label for="" class="col-sm-4 col-form-label">
													<?php esc_html_e( 'Квартира / офис', 'eshoplogisticru' ) ?>
                                                    <label>
                                                        <div class="help-tip">
                                                            <p>
                                                                Адрес для забора груза, если забирает транспортная
                                                                компания.
                                                            </p>
                                                        </div>
                                                    </label>
                                                </label>
												<?php
												$sender_house = '';
												if ( isset( $export_form['sender-room'] ) ) {
													$sender_house = $export_form['sender-room'];
												}
												?>
                                                <input
                                                        type="text"
                                                        class="form-control"
                                                        placeholder="<?php esc_html_e( 'Квартира / офис', 'eshoplogisticru' ) ?>"
                                                        name="sender-room"
                                                        class="col-sm-8"
                                                        value="<?php echo esc_attr( $sender_house ) ?>"
                                                />
                                            </div>

                                            <div class="input-group">
                                                <label for="" class="col-sm-4 col-form-label">
													<?php esc_html_e( 'Статус заказа сразу после выгрузки', 'eshoplogisticru' ) ?>
                                                    <label>
                                                        <div class="help-tip">
                                                            <p>
                                                                Если задано — статус заказа будет изменён на выбранный
                                                                сразу после успешной выгрузки в ТК, не дожидаясь
                                                                получения трек-номера. Если не задано — статус
                                                                обновится позже по обычному сопоставлению статусов ТК
                                                                через крон или кнопку «Обновить статус».
                                                            </p>
                                                        </div>
                                                    </label>
                                                </label>
												<?php
												$after_unloading_status = '';
												if ( isset( $export_form['after-unloading-status'] ) ) {
													$after_unloading_status = $export_form['after-unloading-status'];
												}
												?>
                                                <select name="after-unloading-status" class="form-control col-sm-8">
                                                    <option value=""><?php esc_html_e( '-- Не выбрано --', 'eshoplogisticru' ) ?></option>
													<?php foreach ( $status_wp as $wc_esl_statusKey => $wc_esl_statusLabel ): ?>
                                                        <option value="<?php echo esc_attr($wc_esl_statusKey); ?>" <?php echo esc_attr($after_unloading_status === $wc_esl_statusKey ? 'selected' : ''); ?>><?php echo esc_html($wc_esl_statusLabel); ?></option>
													<?php endforeach; ?>
                                                </select>
                                            </div>

                                            <button class="btn btn-primary float-end" type="submit">
												<?php esc_html_e( 'Сохранить', 'eshoplogisticru' ) ?>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
					<?php endif; ?>

	                <?php if ( $moduleVersion ): ?>
						<?php
						// Список ТК, для которых уже реализованы дополнительные поля выгрузки (ExportFileds).
						// take_payment => true — служба поддерживает опцию "взять оплату с получателя" (Этап 3).
						// fields — специфичные для службы поля адреса отправителя (были перенесены сюда из общего списка).
						$terminalHelp = 'Код терминала в случае самостоятельной доставки на терминал транспортной компании. Узнайте у своего менеджера.';
						$dellineRequesters = array( '' => '-- Брать из общих настроек --' );
						$dellineCounterparties = $eshopLogisticApi->apiServiceCounterparties( 'delline', 'counterparties' );
						$dellineCounterpartyData = $dellineCounterparties->hasErrors() ? array() : $dellineCounterparties->data();
						foreach ( (array) ( $dellineCounterpartyData['counterparties'] ?? $dellineCounterpartyData ) as $counterparty ) {
							if ( isset( $counterparty['uid'], $counterparty['name'] ) && is_string( $counterparty['uid'] ) && $counterparty['uid'] !== '' && is_string( $counterparty['name'] ) ) {
								$dellineRequesters[ $counterparty['uid'] ] = $counterparty['name'];
							}
						}
						$dellineRequesterHelp = 'Выберите заказчика из списка контрагентов, доступных по учётным данным Деловых Линий.';
						if ( count( $dellineRequesters ) === 1 ) {
							$dellineRequesterHelp = 'Список заказчиков недоступен. Проверьте учётные данные Деловых Линий в кабинете eShopLogistic.';
						}
						$dellineSavedRequester = $export_form['sender-uid-delline'] ?? '';
						if ( ! isset( $dellineRequesters[ $dellineSavedRequester ] ) ) {
							$dellineRequesters[ $dellineSavedRequester ] = 'Сохранённый заказчик (' . $dellineSavedRequester . ')';
						}
						$carrierTabs = array(
							'sdek'     => array(
								'label' => 'СДЭК', 'take_payment' => true,
								'fields' => array(
									array( 'name' => 'sender-terminal-sdek', 'label' => 'Код терминала отгрузки', 'help' => $terminalHelp, 'type' => 'terminal' ),
									array( 'name' => 'cost-custom-delivery-sdek', 'label' => 'Ваша ставка НДС', 'help' => 'Применяется при выгрузке в СДЭК к грузовым местам в случае если место не равно товару из заказа и нужно передать в СДЭК ставку НДС к стоимости места. А также для суммы из поля «Взять оплату с получателя за доставку».', 'type' => 'select', 'values' => array( '-1' => 'Без НДС', '0' => '0%', '5' => '5%', '7' => '7%', '10' => '10%', '22' => '22%' ) ),
									array( 'name' => 'seller-name-sdek', 'label' => 'Истинный продавец', 'help' => 'Наименование истинного продавца. Отображается в накладных.' ),
									array( 'name' => 'seller-phone-sdek', 'label' => 'Телефон истинного продавца', 'help' => 'Телефон истинного продавца. Отображается в накладных.' ),
								),
							),
							'yandex'   => array(
								'label' => 'Яндекс', 'take_payment' => true,
								'fields' => array(
									array( 'name' => 'sender-terminal-yandex', 'label' => 'Код терминала отгрузки', 'help' => $terminalHelp, 'type' => 'terminal' ),
									array( 'name' => 'platform_id-yandex', 'label' => 'Код вашего склада в системе Яндекс.Доставка', 'help' => 'Если у вас настроен график забора грузов курьером Яндекс.Доставка с вашего склада, укажите здесь код вашего склада в системе Яндекс.Доставка. Узнать код склада можно у вашего менеджера Яндекс.Доставка или в разделе «Поддержка» кабинета Яндекс.Доставка' ),
								),
							),
							'fivepost' => array(
								'label' => '5POST', 'take_payment' => true,
								'fields' => array(
									array( 'name' => 'sender-terminal-fivepost', 'label' => 'Код вашего склада в системе 5POST', 'help' => 'Код вашего склада в личном кабинете 5POST.' ),
								),
							),
							'postrf'   => array(
								'label' => 'Почта России', 'take_payment' => true,
								'fields' => array(),
							),
							'delline'  => array(
								'label' => 'Деловые линии', 'take_payment' => false,
								'fields' => array(
									array( 'name' => 'sender-terminal-delline', 'label' => 'Код терминала отгрузки', 'help' => $terminalHelp, 'type' => 'terminal' ),
									array( 'name' => 'sender-freight-type', 'label' => 'Характер груза', 'type' => 'freight' ),
									array( 'name' => 'sender-time-from-delline', 'label' => 'Время забора груза c', 'type' => 'time' ),
									array( 'name' => 'sender-time-to-delline', 'label' => 'Время забора груза до', 'type' => 'time' ),
									array( 'name' => 'sender-company-delline', 'label' => 'Наименование компании', 'help' => 'Наименование компании отправителя для накладных.' ),
									array( 'name' => 'sender-uid-delline', 'label' => 'Заказчик перевозки', 'help' => $dellineRequesterHelp, 'type' => 'select', 'values' => $dellineRequesters ),
									array( 'label' => 'Данные организации-отправителя', 'type' => 'heading' ),
									array( 'name' => 'sender-counteragent-from-delline', 'label' => 'Правовая форма (ОПФ)', 'type' => 'select', 'values' => ExportFileds::DELLINE_SENDER_FORMS, 'default' => ExportFileds::DELLINE_DEFAULT_SENDER_FORM ),
									array( 'name' => 'sender-counteragent-name-delline', 'label' => 'Наименование организации' ),
									array( 'name' => 'sender-counteragent-inn-delline', 'label' => 'ИНН организации' ),
									array( 'name' => 'order-comment-delline', 'label' => 'Комментарий', 'type' => 'textarea' ),
								),
							),
							'pecom'    => array(
								'label' => 'ПЭК', 'take_payment' => false,
								'fields' => array(
									array( 'name' => 'sender-terminal-pecom', 'label' => 'Код терминала отгрузки', 'help' => $terminalHelp, 'type' => 'terminal' ),
									array( 'name' => 'order-payer-pecom', 'label' => 'Плательщик за доставку по умолчанию', 'type' => 'select', 'values' => array( 'sender' => 'Отправитель', 'receiver' => 'Получатель' ) ),
									array( 'name' => 'order-content-pecom', 'label' => 'Характер груза', 'help' => 'Например: Одежда, Автозапчасти' ),
								),
							),
							'baikal'   => array(
								'label' => 'Байкал Сервис', 'take_payment' => false,
								'fields' => array(
									array( 'name' => 'sender-terminal-baikal', 'label' => 'Код терминала отгрузки', 'help' => $terminalHelp, 'type' => 'terminal' ),
									array( 'name' => 'order-content-baikal', 'label' => 'Характер груза', 'help' => 'Например: Одежда, Автозапчасти', 'type' => 'freight' ),
									array( 'name' => 'sender-email-baikal', 'label' => 'E-mail отправителя' ),
									array( 'name' => 'sender-pickup-comment-baikal', 'label' => 'Комментарий к забору груза по умолчанию', 'type' => 'textarea' ),
									array( 'name' => 'sender-type-baikal', 'label' => 'Тип отправителя по умолчанию', 'type' => 'select', 'values' => array( 1 => 'Юридическое лицо', 2 => 'Физическое лицо' ), 'visibility_controller' => array( array( 'values' => array( '1' ), 'target' => 'baikal-sender-org' ), array( 'values' => array( '2' ), 'target' => 'baikal-sender-individual' ) ) ),
									array( 'name' => 'sender-org-form-baikal', 'label' => 'Правовая форма (ОПФ) по умолчанию', 'type' => 'select', 'values' => array( 1 => 'Физическое лицо', 5 => 'ООО', 6 => 'ОАО', 7 => 'ЗАО', 8 => 'ПАО', 9 => 'ИП', 12 => 'АО' ), 'visibility_group' => 'baikal-sender-org' ),
									array( 'name' => 'sender-company-baikal', 'label' => 'Наименование организации', 'visibility_group' => 'baikal-sender-org' ),
									array( 'name' => 'sender-inn-baikal', 'label' => 'ИНН организации', 'visibility_group' => 'baikal-sender-org' ),
									array( 'name' => 'sender-kpp-baikal', 'label' => 'КПП организации', 'visibility_group' => 'baikal-sender-org' ),
									array( 'name' => 'sender-identity-series-baikal', 'label' => 'Серия документа (для физ. лица)', 'visibility_group' => 'baikal-sender-individual' ),
									array( 'name' => 'sender-identity-number-baikal', 'label' => 'Номер документа (для физ. лица)', 'visibility_group' => 'baikal-sender-individual' ),
								),
							),
							'kit'      => array(
								'label' => 'Кит', 'take_payment' => false,
								'fields' => array(
									array( 'name' => 'sender-terminal-kit', 'label' => 'Код терминала отгрузки', 'help' => $terminalHelp, 'type' => 'terminal' ),
									array( 'name' => 'sender-uid-kit', 'label' => 'Название профиля отправителя', 'help' => 'Доступен в личном кабинете Кит.' ),
									array( 'name' => 'sender-company-kit', 'label' => 'Название компании', 'help' => 'Название компании отправителя. Отображается в накладных.' ),
								),
							),
							'halva'    => array(
								'label' => 'Постаматы «Халва»', 'take_payment' => false,
								'fields' => array(
									array( 'name' => 'sender-company-halva', 'label' => 'Название компании', 'help' => 'Название компании отправителя. Отображается в накладных.' ),
								),
							),
							'magnit'   => array(
								'label' => 'Магнит Пост', 'take_payment' => false,
								'fields' => array(
									array( 'name' => 'sender-terminal-magnit', 'label' => 'Код терминала отгрузки', 'help' => $terminalHelp, 'type' => 'terminal' ),
									array( 'name' => 'sender-company-magnit', 'label' => 'Название компании', 'help' => 'Название компании отправителя. Отображается в накладных.' ),
								),
							),
							'dpd'      => array(
								'label' => 'DPD', 'take_payment' => true,
								'fields' => array(
									array( 'name' => 'sender-terminal-dpd', 'label' => 'Код терминала отгрузки', 'help' => $terminalHelp, 'type' => 'terminal' ),
									array( 'name' => 'sender-email-dpd', 'label' => 'E-mail отправителя', 'default' => $export_form['receiver-email-dpd'] ?? '' ),
									array( 'name' => 'sender-company-dpd', 'label' => 'Наименование компании отправителя', 'help' => 'Название компании отправителя. Отображается в накладных.' ),
									array( 'name' => 'delivery-produce-time-dpd', 'label' => 'Интервал времени передачи груза по умолчанию', 'type' => 'select', 'values' => array( '' => '-- Брать из общих настроек --' ) + ExportFileds::DPD_PRODUCE_TIMES ),
								),
							),
							'integral' => array(
								'label' => 'Интеграл', 'take_payment' => false,
								'fields' => array(
									array( 'name' => 'delivery-variant-integral', 'label' => 'Вариант доставки по умолчанию', 'type' => 'select', 'values' => array( 'sdek' => 'СДЭК', 'fivepost' => '5POST', 'postrf' => 'Почта России' ) ),
									array( 'name' => 'order-content-integral', 'label' => 'Характер груза', 'help' => 'Например: Одежда, Автозапчасти' ),
									array( 'name' => 'sender-company-integral', 'label' => 'Название компании', 'help' => 'Название компании отправителя. Отображается в накладных.' ),
								),
							),
						);

						// Как в moj_sklad: только два реальных способа оплаты (остальные два, ранее
						// показанные тут, ТК не различает так, как нужно "Взять оплату с получателя
						// за доставку" — см. eslSyncTakePaymentDefault() в settings_unloading.js).
						$carrierPaymentTypeOptions = array(
							''                => '-- Не выбрано --',
							'already_paid'    => 'Заказ предоплачен',
							'cash_on_receipt' => 'Оплата при получении',
						);
						?>
                        <div class="card wc-esl-settings-status esl-section_add_field">
                            <div class="card-header">
				                <?php esc_html_e( 'Настройки транспортных компаний', 'eshoplogisticru' ) ?>
                            </div>

                            <div class="card-body" id="eslCarrierTabsWrap">
                                <ul class="nav nav-tabs" role="tablist" aria-label="Транспортная компания" aria-orientation="vertical">
									<?php foreach ( $carrierTabs as $carrierSlug => $carrierData ): ?>
                                        <li class="nav-item">
                                            <a class="nav-link<?php echo esc_attr($carrierSlug === 'sdek' ? ' active' : ''); ?>"
                                               id="esl-carrier-tab-<?php echo esc_attr($carrierSlug); ?>-btn"
                                               data-toggle="tab"
                                               href="#esl-carrier-tab-<?php echo esc_attr($carrierSlug); ?>"
                                               aria-controls="esl-carrier-tab-<?php echo esc_attr($carrierSlug); ?>"
                                               aria-selected="<?php echo $carrierSlug === 'sdek' ? 'true' : 'false'; ?>"
                                               role="tab">
												<?php echo esc_html($carrierData['label']); ?>
                                            </a>
                                        </li>
									<?php endforeach; ?>
                                </ul>

                                <div class="tab-content pt-3">
									<?php foreach ( $carrierTabs as $carrierSlug => $carrierData ): ?>
                                        <div class="tab-pane fade<?php echo esc_attr($carrierSlug === 'sdek' ? ' show active' : ''); ?>"
                                             id="esl-carrier-tab-<?php echo esc_attr($carrierSlug); ?>" role="tabpanel" aria-labelledby="esl-carrier-tab-<?php echo esc_attr($carrierSlug); ?>-btn">
                                            <h3 class="esl-carrier-heading"><?php echo esc_html($carrierData['label']); ?></h3>

										<?php if ( ! in_array( $carrierSlug, array( 'halva', 'fivepost', 'postrf' ), true ) ): $carrierPickUp = (string) ( $export_form[ 'default-pick-up-' . $carrierSlug ] ?? '' ); ?>
                                                <div class="form-group row align-items-center mb-3">
                                                    <label for="" class="col-sm-5 col-form-label">
														<?php esc_html_e( 'Способ доставки до терминала ТК по умолчанию', 'eshoplogisticru' ) ?>
                                                    </label>
                                                    <div class="col-sm-5">
                                                        <select class="form-control" form="eslExportForm" name="default-pick-up-<?php echo esc_attr($carrierSlug); ?>">
                                                            <option value="0" <?php echo esc_attr( selected( $carrierPickUp, '0', false ) ); ?>><?php esc_html_e( 'Сами привезём на терминал транспортной компании', 'eshoplogisticru' ) ?></option>
                                                            <option value="1" <?php echo esc_attr( selected( $carrierPickUp, '1', false ) ); ?>><?php esc_html_e( 'Груз заберёт транспортная компания', 'eshoplogisticru' ) ?></option>
                                                        </select>
                                                    </div>
                                                </div>
											<?php endif; ?>

											<?php foreach ( $carrierData['fields'] as $carrierField ):
												if ( ($carrierField['type'] ?? '') === 'heading' ) {
													echo '<h4 class="esl-carrier-heading">' . esc_html( $carrierField['label'] ) . '</h4>';
													continue;
												}
												// Показ/скрытие полей по умолчанию (см. ExportFileds::tabVisibilityRules() —
												// тот же приём для полей, которые рендерятся не там, а здесь, потому что
												// это старые EXIST-DUP-поля вкладки, а не поля из общего рендерера).
												$carrierWrapperKey = $carrierField['visibility_group'] ?? $carrierField['name'];
												$carrierControllerAttrs = '';
												foreach ( array_slice( $carrierField['visibility_controller'] ?? array(), 0, 2 ) as $carrierVisIndex => $carrierVisRule ) {
													$carrierVisSuffix = $carrierVisIndex === 0 ? '' : ( $carrierVisIndex + 1 );
													$carrierControllerAttrs .= ' data-esl-visible-target' . $carrierVisSuffix . '="' . esc_attr( $carrierVisRule['target'] ) . '"';
													$carrierControllerAttrs .= ' data-esl-visible-value' . $carrierVisSuffix . '="' . esc_attr( implode( ',', $carrierVisRule['values'] ) ) . '"';
												}
												?>
                                                <div class="form-group row align-items-center mb-3" data-esl-key="<?php echo esc_attr($carrierWrapperKey); ?>">
                                                    <label for="" class="col-sm-5 col-form-label">
														<?php echo esc_html($carrierField['label']); ?>
														<?php if ( ! empty( $carrierField['help'] ) ): ?>
                                                        <label>
                                                            <div class="help-tip">
                                                                <p><?php echo esc_html($carrierField['help']); ?></p>
                                                            </div>
                                                        </label>
														<?php endif; ?>
                                                    </label>
                                                    <div class="col-sm-5">
														<?php
														$carrierFieldValue = $export_form[ $carrierField['name'] ] ?? $carrierField['default'] ?? '';
														$carrierFieldType = $carrierField['type'] ?? 'text';
														?>
														<?php if ( $carrierFieldType === 'terminal' ): ?>
                                                        <div class="input-group input-group-inline">
                                                            <input
                                                                    type="text"
                                                                    class="form-control"
                                                                    form="eslExportForm"
                                                                    placeholder="<?php echo esc_attr($carrierField['placeholder'] ?? $carrierField['label']); ?>"
                                                                    name="<?php echo esc_attr($carrierField['name']); ?>"
                                                                    value="<?php echo esc_attr($carrierFieldValue) ?>"
                                                                    <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr()-escaped pieces above ?>
                                                                    <?php echo $carrierControllerAttrs; ?>
                                                            />
                                                            <div class="input-group-append">
                                                                <button type="button" class="btn btn-primary esl-search-terminal"
                                                                        data-service="<?php echo esc_attr($carrierSlug); ?>"
                                                                        data-target="<?php echo esc_attr($carrierField['name']); ?>">
																	<?php esc_html_e( 'Поиск терминала', 'eshoplogisticru' ) ?>
                                                                </button>
                                                            </div>
                                                        </div>
														<?php elseif ( $carrierFieldType === 'freight' ): ?>
                                                        <div class="input-group input-group-inline">
                                                            <input
                                                                    type="text"
                                                                    class="form-control esl-freight-title"
                                                                    readonly
                                                                    form="eslExportForm"
                                                                    placeholder="<?php echo esc_attr($carrierField['placeholder'] ?? $carrierField['label']); ?>"
                                                                    name="<?php echo esc_attr($carrierField['name'] . '_fake'); ?>"
                                                                    value="<?php echo esc_attr($export_form[$carrierField['name'] . '_fake'] ?? $carrierFieldValue) ?>"
                                                                    <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr()-escaped pieces above ?>
                                                                    <?php echo $carrierControllerAttrs; ?>
                                                            />
                                                            <input type="hidden" form="eslExportForm" name="<?php echo esc_attr($carrierField['name']); ?>" value="<?php echo esc_attr($carrierFieldValue); ?>" />
                                                            <div class="input-group-append">
                                                                <button type="button" class="btn btn-primary esl-search-freight"
                                                                        data-service="<?php echo esc_attr($carrierSlug); ?>"
                                                                        data-target="<?php echo esc_attr($carrierField['name']); ?>">
																	<?php esc_html_e( 'Поиск', 'eshoplogisticru' ) ?>
                                                                </button>
                                                                <button type="button" class="btn btn-secondary esl-clear-freight" data-target="<?php echo esc_attr($carrierField['name']); ?>"><?php esc_html_e( 'Очистить', 'eshoplogisticru' ); ?></button>
                                                            </div>
                                                        </div>
														<?php elseif ( $carrierFieldType === 'select' ): ?>
                                                        <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $carrierControllerAttrs built from esc_attr()-escaped pieces above ?>
                                                        <select class="form-control" form="eslExportForm" name="<?php echo esc_attr($carrierField['name']); ?>" <?php echo $carrierControllerAttrs; ?>>
															<?php foreach ( (array) ( $carrierField['values'] ?? array() ) as $carrierOptValue => $carrierOptLabel ): ?>
                                                                <option value="<?php echo esc_attr($carrierOptValue); ?>" <?php echo esc_attr( (string) $carrierFieldValue === (string) $carrierOptValue ? 'selected' : '' ); ?>>
																	<?php echo esc_html($carrierOptLabel); ?>
                                                                </option>
															<?php endforeach; ?>
                                                        </select>
														<?php elseif ( $carrierFieldType === 'textarea' ): ?>
                                                        <textarea class="form-control" form="eslExportForm" name="<?php echo esc_attr($carrierField['name']); ?>"><?php echo esc_textarea($carrierFieldValue); ?></textarea>
														<?php else: ?>
                                                        <input
                                                                type="<?php echo esc_attr($carrierFieldType); ?>"
                                                                class="form-control"
                                                                form="eslExportForm"
														<?php if ( $carrierFieldType === 'text' ): ?>
                                                                placeholder="<?php echo esc_attr($carrierField['placeholder'] ?? $carrierField['label']); ?>"
														<?php endif; ?>
                                                                name="<?php echo esc_attr($carrierField['name']); ?>"
                                                                value="<?php echo esc_attr($carrierFieldValue) ?>"
                                                                <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr()-escaped pieces above ?>
                                                                <?php echo $carrierControllerAttrs; ?>
                                                        />
														<?php endif; ?>
                                                    </div>
                                                </div>
											<?php endforeach; ?>

                                            <div class="form-group row align-items-center mb-3">
                                                <label for="" class="col-sm-5 col-form-label">
													<?php esc_html_e( 'Способ оплаты заказа по умолчанию', 'eshoplogisticru' ) ?>
                                                </label>
                                                <div class="col-sm-5">
													<?php $defaultPaymentType = $export_form[ 'default-payment-type-' . $carrierSlug ] ?? ''; ?>
                                                    <select name="default-payment-type-<?php echo esc_attr($carrierSlug); ?>" form="eslExportForm" class="form-control">
														<?php foreach ( $carrierPaymentTypeOptions as $optValue => $optLabel ): ?>
                                                            <option value="<?php echo esc_attr($optValue); ?>" <?php echo esc_attr($defaultPaymentType === $optValue ? 'selected' : ''); ?>>
																<?php echo esc_html($optLabel); ?>
                                                            </option>
														<?php endforeach; ?>
                                                    </select>
                                                </div>
                                            </div>

											<?php if ( $carrierData['take_payment'] ): ?>
                                                <div class="form-group row align-items-center mb-3">
                                                    <label for="" class="col-sm-5 col-form-label">
														<?php esc_html_e( 'Взять оплату с получателя за доставку по умолчанию', 'eshoplogisticru' ) ?>
                                                    </label>
                                                    <div class="col-sm-5">
                                                        <input type="checkbox"
                                                               name="default-take-payment-<?php echo esc_attr($carrierSlug); ?>"
                                                               form="eslExportForm"
                                                            <?php echo esc_attr( ! empty( $export_form[ 'default-take-payment-' . $carrierSlug ] ) ? 'checked' : '' ); ?>>
                                                    </div>
                                                </div>
											<?php endif; ?>

                                            <?php if ( $carrierSlug !== 'yandex' ): ?>
                                            <div class="form-group row align-items-center mb-3">
                                                <label for="" class="col-sm-5 col-form-label">
													<?php esc_html_e( 'Нулевая объявленная стоимость по умолчанию', 'eshoplogisticru' ) ?>
                                                </label>
                                                <div class="col-sm-5">
                                                    <input type="checkbox"
                                                           name="type-price-null-<?php echo esc_attr($carrierSlug); ?>"
                                                           form="eslExportForm"
                                                        <?php echo esc_attr( ! empty( $export_form[ 'type-price-null-' . $carrierSlug ] ) ? 'checked' : '' ); ?>>
                                                </div>
                                            </div>
                                            <?php endif; ?>

                                            <div class="esl-carrier-extra-fields" data-carrier="<?php echo esc_attr($carrierSlug); ?>" data-loaded="0"></div>

                                            <button type="button" class="wc-esl-add__button btn-primary" data-mode="<?php echo esc_attr($carrierSlug); ?>">
												<?php esc_html_e( 'Настройка дополнительных услуг', 'eshoplogisticru' ) ?>
                                            </button>
                                        </div>
									<?php endforeach; ?>
                                </div>

                                <div class="form-group row align-items-center mb-3">
                                    <div class="col-sm-12">
                                        <button type="submit" form="eslExportForm" class="btn btn-primary float-end">
                                            <?php esc_html_e( 'Сохранить', 'eshoplogisticru' ) ?>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div id="modal-esl-add-field" class="modal-esl-frame">
                                <div class="modal_content">
                                    <div class="title">
                                        <span class="close_modal_window">×</span>
                                        <p><strong>Дополнительные услуги</strong><br></p>
                                    </div>
                                    <div id="content-add-field_ajax"></div>
                                    <div class="footer">
                                        <input id="buttonModalAddField" class="btn btn-primary" type="button"  value="Сохранить">
                                    </div>
                                </div>
                            </div>

                            <div id="modal-esl-terminal-search" class="modal-esl-frame">
                                <div class="modal_content">
                                    <div class="title">
                                        <span class="close_modal_window">×</span>
                                        <p><strong>Выбор терминала ТК, в который вы будете сдавать заказы на доставку</strong><br></p>
                                    </div>
                                    <div class="esl-terminal-search-fields">
                                        <label><?php esc_html_e( 'Для быстрого поиска укажите название улицы', 'eshoplogisticru' ) ?></label>
                                        <input type="text" id="settlementTerminalSearch" class="form-control" placeholder="<?php esc_attr_e( 'Город или населённый пункт', 'eshoplogisticru' ) ?>">
                                        <input type="text" id="addressTerminalSearch" class="form-control" placeholder="<?php esc_attr_e( 'Найти ПВЗ / постамат по его адресу', 'eshoplogisticru' ) ?>">
                                    </div>
                                    <div id="content-terminal-search_ajax"></div>
                                    <div class="footer">
                                        <input id="buttonModalTerminalSearch" class="btn btn-primary" type="button" value="Поиск">
                                    </div>
                                </div>
                            </div>

                            <div id="modal-esl-freight-search" class="modal-esl-frame">
                                <div class="modal_content">
                                    <div class="title">
                                        <span class="close_modal_window">×</span>
                                        <p><strong><?php esc_html_e( 'Выбор характера груза', 'eshoplogisticru' ) ?></strong><br></p>
                                    </div>
                                    <div class="esl-terminal-search-fields">
                                        <input type="text" id="freightTypeSearch" class="form-control" placeholder="<?php esc_attr_e( 'Характер груза', 'eshoplogisticru' ) ?>">
                                    </div>
                                    <div id="content-freight-search_ajax"></div>
                                    <div class="footer">
                                        <input id="buttonModalFreightSearch" class="btn btn-primary" type="button" value="Поиск">
                                    </div>
                                </div>
                            </div>

                        </div>
                        <?php include __DIR__ . '/settings-autoexport.php'; ?>
                                        <?php // Поля - в форме «Дополнительные настройки» (#eslAddForm, опция add_form) через атрибут form: так их читает Cron/UnloadingCron. ?>
                                        <section class="card esl-extra-section" id="eslCronStatusWrap" aria-labelledby="esl-extra-cron-title">
                                        <h3 class="card-header" id="esl-extra-cron-title">
		                                    <?php esc_html_e( 'Планировщик обновления статусов', 'eshoplogisticru' ) ?>
                                        </h3>
                                        <div class="card-body">

                                        <div class="input-group">
                                            <label for="esl-extra-cronStatusEnable" class="col-sm-4 col-form-label">
			                                    <?php esc_html_e( 'Включить планировщик обновления статусов заказа', 'eshoplogisticru' ) ?>
                                            </label>
		                                    <?php
		                                    $cronStatusEnable = '';
		                                    if ( isset( $add_form['cronStatusEnable'] ) ) {
			                                    $cronStatusEnable = $add_form['cronStatusEnable'];
		                                    }
		                                    ?>
                                            <input
                                                    type="checkbox"
                                                    placeholder="<?php esc_html_e( 'Включить планировщик обновления статусов заказа', 'eshoplogisticru' ) ?>"
                                                    id="esl-extra-cronStatusEnable" name="cronStatusEnable" form="eslAddForm"
                                                    class="col-sm-8 form-control checkbox"
		                                    <?php echo ( $cronStatusEnable == 'true' ) ? 'checked=checked' : ''; ?>
                                            />
                                        </div>

                                        <div class="input-group">
                                            <label for="esl-extra-statusEnd" class="col-sm-4 col-form-label">
			                                    <?php esc_html_e( 'Статусы заказов для работы планировщика', 'eshoplogisticru' ) ?>
                                            </label>
		                                    <?php
		                                    $statusEnd = array();
                                            if(isset($add_form['statusEnd']) && !is_array($add_form['statusEnd'])){
	                                            $statusEnd[] = $add_form['statusEnd'];
                                            }elseif ( isset( $add_form['statusEnd'] ) ) {
			                                    $statusEnd = $add_form['statusEnd'];
		                                    }
		                                    ?>

                                            <select id="esl-extra-statusEnd" name="statusEnd" form="eslAddForm" multiple="multiple">
		                                        <?php
		                                        foreach ( $status_wp as $value => $label ) {
                                                    if($value == 'wc-completed' || $value == 'wc-cancelled' || $value == 'wc-refunded' || $value == 'wc-failed'  || $value == 'wc-test-status' || $value == 'wc-checkout-draft')
                                                        continue;

			                                        $selected = ( in_array( $value, $statusEnd ) ) ? 'selected' : '';
			                                        echo '<option value="' . esc_attr( $value ) . '"' . esc_attr($selected) . '>' . esc_attr($label) . '</option>';
		                                        }
		                                        ?>
                                            </select>

                                        </div>

                                        <div class="input-group">
                                            <label for="esl-extra-cronStatusTime" class="col-sm-4 col-form-label">
			                                    <?php esc_html_e( 'Период обновления планировщика (в минутах)', 'eshoplogisticru' ) ?>
                                            </label>
		                                    <?php
		                                    $cronStatusTime = '';
		                                    if ( isset( $add_form['cronStatusTime'] ) ) {
			                                    $cronStatusTime = $add_form['cronStatusTime'];
                                                if($cronStatusTime < 60)
                                                    $cronStatusTime = 60;
		                                    }
		                                    ?>
                                            <input
                                                    type="number"
                                                    placeholder="<?php esc_html_e( 'Период обновления планировщика (в минутах)', 'eshoplogisticru' ) ?>"
                                                    id="esl-extra-cronStatusTime" name="cronStatusTime" form="eslAddForm"
                                                    class="col-sm-8 form-control"
                                                    min="60"
                                                    value="<?php echo esc_attr( $cronStatusTime ) ?>"
                                            />
                                        </div>

                                        <div class="esl-extra-actions">
                                        <button class="btn btn-primary" type="submit" form="eslAddForm">
											<?php esc_html_e( 'Сохранить', 'eshoplogisticru' ) ?>
                                        </button>
                                        </div>
                                        </div>
                                        </section>
	                <?php endif; ?>

                    </div>
                    <div class="tab-pane fade" id="esl-top-tab-status" role="tabpanel">
					<?php if ( $moduleVersion ): ?>
                        <div class="card wc-esl-settings-status esl-section_drag">
                            <div class="card-header">
								<?php esc_html_e( 'Настройка статусов', 'eshoplogisticru' ) ?>
                                <label>
                                    <div class="help-tip">
                                        <p>
                                            Перетащите ваш статус заказа в WooCommerce в левую часть страницы для соответствия со статусом службы доставки.
                                        </p>
                                    </div>
                                </label>
                            </div>

                            <div class="card-body" id="eslStatusFormWrap">
                                <div class="form-group row align-items-center mb-3">
                                    <div class="col-sm-12">

                                        <div class="row">
                                            <div class="esl-inner_status col-sm-6">
												<?php foreach ( $status_translate as $key => $value ):
													$name = $key;
													if ( isset( $status_translate[ $key ] ) ) {
														$name = $status_translate[ $key ];
													}
													?>
                                                    <div class="esl-inner_item">
                                                        <div class="esl-status_api">
															<?php echo esc_html( $name ); ?>
                                                        </div>
                                                        <ul class="js-inner-connected sortable"
                                                            name="<?php echo esc_attr($key); ?>"
                                                            aria-dropeffect="move">
															<?php if ( isset( $status_form[ $key ] ) && $status_form[ $key ] ): ?>
																<?php foreach ( $status_form[ $key ] as $item ): ?>
                                                                    <li name="<?php echo esc_attr($item['name']); ?>"
                                                                        data-desc="<?php echo esc_attr($item['desc']); ?>"
                                                                        class="esl-status__wp"
                                                                        role="option" aria-grabbed="false">
                                                                        <span class=""
                                                                              draggable="true"><?php echo esc_attr($item['desc']); ?></span>
                                                                        <span class="sortable-delete"
                                                                              onclick="sortableDelete(this)">х</span>
                                                                    </li>
																<?php endforeach; ?>
															<?php endif; ?>
                                                        </ul>
                                                    </div>
												<?php endforeach; ?>
                                            </div>

                                            <div class="esl-inner_item col-sm-6">

                                                <ul class="js-connected sortable-copy" aria-dropeffect="move">
													<?php foreach ( $status_wp as $key => $value ): ?>
                                                        <li name="<?php echo esc_attr($key); ?>" data-desc="<?php echo esc_attr($value); ?>"
                                                            class="esl-status__wp" role="option" aria-grabbed="false">
                                                            <span class="" draggable="true"><?php echo esc_html($value); ?></span>
                                                        </li>
													<?php endforeach; ?>
                                                </ul>
                                            </div>
                                        </div>

                                    </div>
                                </div>
                                <button class="btn btn-primary float-end" id="statusSave">
									<?php esc_html_e( 'Сохранить', 'eshoplogisticru' ) ?>
                                </button>
                            </div>
                        </div>
					<?php endif; ?>

                    </div>
                    </div>

                    <div id="modal-esl-confirm" class="modal-esl-frame">
                        <div class="modal_content">
                            <div class="title">
                                <span class="close_modal_window">×</span>
                                <p><strong><?php esc_html_e( 'Подтверждение', 'eshoplogisticru' ) ?></strong><br></p>
                            </div>
                            <p class="esl-confirm__message"></p>
                            <div class="footer esl-confirm__footer">
                                <button type="button" class="btn btn-secondary esl-confirm__cancel"><?php esc_html_e( 'Отмена', 'eshoplogisticru' ) ?></button>
                                <button type="button" class="btn btn-primary esl-confirm__ok"><?php esc_html_e( 'Продолжить', 'eshoplogisticru' ) ?></button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>

</div>
