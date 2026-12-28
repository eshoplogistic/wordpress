<?php
/**
 * Карточка «Автовыгрузка заказов» на вкладке «Выгрузка заказов» (подключается из views/settings.php).
 * Сохраняется отдельно от формы выгрузки: Ajax::saveAutoExport(), assets/js/settings.js (eslAutoExportForm).
 *
 * @var array $wc_esl_autoexport данные из OptionsPage
 * @var array $status_wp         статусы заказа WooCommerce (wc-xxx => название)
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Variables passed via View::render extract are prefixed

use eshoplogistic\WCEshopLogistic\Services\AutoExportService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wc_esl_ae          = isset( $wc_esl_autoexport ) && is_array( $wc_esl_autoexport ) ? $wc_esl_autoexport : array();
$wc_esl_aeStatuses  = (array) ( $wc_esl_ae['statuses'] ?? array() );
$wc_esl_aeCarriers  = (array) ( $wc_esl_ae['carriers'] ?? array() );
$wc_esl_aeDelay     = (int) ( $wc_esl_ae['delay'] ?? 0 );
$wc_esl_aeErrStatus = (string) ( $wc_esl_ae['error_status'] ?? '' );
$wc_esl_aeStatusWp  = isset( $status_wp ) && is_array( $status_wp ) ? $status_wp : array();
$wc_esl_aeNoStatus  = array( 'wc-checkout-draft', 'wc-test-status' );
?>
<div class="card wc-esl-settings-autoexport" id="eslAutoExportWrap">
    <div class="card-header"><?php esc_html_e( 'Автовыгрузка заказов', 'eshoplogisticru' ); ?></div>
    <div class="card-body">
        <form action="/" method="post" id="eslAutoExportForm">
            <p class="esl-autoexport-intro">
                <?php esc_html_e( 'Заказ выгружается в ТК сам, когда переходит в выбранный статус. Данные - те же, что форма «Выгрузить заказ» подставляет по умолчанию, с той же проверкой полей. Если поле не заполнено или ТК отказала, заказ получает ошибку с причиной (блок «Автовыгрузка» в заказе и примечание), после исправления - кнопка «Повторить».', 'eshoplogisticru' ); ?>
            </p>
            <?php if ( empty( $wc_esl_ae['scheduler'] ) ) : ?>
                <div class="alert alert-warning"><?php esc_html_e( 'Нет планировщика задач WooCommerce (Action Scheduler) - автовыгрузка работать не будет.', 'eshoplogisticru' ); ?></div>
            <?php endif; ?>

            <div class="form-group row align-items-center mb-3">
                <label class="col-sm-4 col-form-label" for="eslAutoExportEnabled"><?php esc_html_e( 'Включить автовыгрузку', 'eshoplogisticru' ); ?></label>
                <div class="col-sm-8">
                    <div class="custom-control custom-switch">
                        <input type="checkbox" class="custom-control-input" id="eslAutoExportEnabled" name="enabled" value="1" <?php checked( ! empty( $wc_esl_ae['enabled'] ) ); ?>>
                        <label class="custom-control-label" for="eslAutoExportEnabled">
                            <div class="help-tip"><p><?php esc_html_e( 'Заказы, которые уже были в выбранных статусах до включения, не выгружаются - только перешедшие в них после.', 'eshoplogisticru' ); ?></p></div>
                        </label>
                    </div>
                </div>
            </div>

            <div class="form-group row mb-3">
                <div class="col-sm-4 col-form-label"><?php esc_html_e( 'Статусы заказа', 'eshoplogisticru' ); ?>
                    <div class="help-tip"><p><?php esc_html_e( 'Заказ выгружается при переходе в любой из отмеченных статусов. Перед выгрузкой статус проверяется ещё раз.', 'eshoplogisticru' ); ?></p></div>
                </div>
                <div class="col-sm-8 esl-autoexport-checks">
                    <?php foreach ( $wc_esl_aeStatusWp as $wc_esl_key => $wc_esl_label ) : ?>
                        <?php
                        if ( in_array( $wc_esl_key, $wc_esl_aeNoStatus, true ) ) {
                            continue;
                        }
                        $wc_esl_code = strpos( $wc_esl_key, 'wc-' ) === 0 ? substr( $wc_esl_key, 3 ) : $wc_esl_key;
                        ?>
                        <label class="esl-autoexport-check">
                            <input type="checkbox" name="statuses" value="<?php echo esc_attr( $wc_esl_code ); ?>" <?php checked( in_array( $wc_esl_code, $wc_esl_aeStatuses, true ) ); ?>>
                            <?php echo esc_html( $wc_esl_label ); ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-group row mb-3">
                <div class="col-sm-4 col-form-label"><?php esc_html_e( 'Службы доставки', 'eshoplogisticru' ); ?>
                    <div class="help-tip"><p><?php esc_html_e( 'Ничего не отмечено - выгружаются заказы всех служб.', 'eshoplogisticru' ); ?></p></div>
                </div>
                <div class="col-sm-8 esl-autoexport-checks">
                    <?php foreach ( AutoExportService::CARRIERS as $wc_esl_code => $wc_esl_label ) : ?>
                        <label class="esl-autoexport-check">
                            <input type="checkbox" name="carriers" value="<?php echo esc_attr( $wc_esl_code ); ?>" <?php checked( in_array( $wc_esl_code, $wc_esl_aeCarriers, true ) ); ?>>
                            <?php echo esc_html( $wc_esl_label ); ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-group row align-items-center mb-3">
                <label class="col-sm-4 col-form-label" for="eslAutoExportOnlyPaid"><?php esc_html_e( 'Только оплаченные заказы', 'eshoplogisticru' ); ?></label>
                <div class="col-sm-8">
                    <div class="custom-control custom-switch">
                        <input type="checkbox" class="custom-control-input" id="eslAutoExportOnlyPaid" name="only_paid" value="1" <?php checked( ! empty( $wc_esl_ae['only_paid'] ) ); ?>>
                        <label class="custom-control-label" for="eslAutoExportOnlyPaid">
                            <div class="help-tip"><p><?php esc_html_e( 'Неоплаченный заказ пропускается, после оплаты он встанет в очередь снова. Оплаченным WooCommerce считает заказ в статусе «Обработка» или «Выполнен» - настройка имеет смысл, если выбраны другие статусы (например, «На удержании»).', 'eshoplogisticru' ); ?></p></div>
                        </label>
                    </div>
                </div>
            </div>

            <div class="form-group row align-items-center mb-3">
                <label class="col-sm-4 col-form-label" for="eslAutoExportDelay"><?php esc_html_e( 'Задержка перед выгрузкой', 'eshoplogisticru' ); ?>
                    <div class="help-tip"><p><?php esc_html_e( 'Время после смены статуса, за которое можно вернуть статус, выгрузить заказ вручную или поправить его.', 'eshoplogisticru' ); ?></p></div>
                </label>
                <div class="col-sm-8">
                    <select class="form-control" id="eslAutoExportDelay" name="delay">
                        <?php foreach ( AutoExportService::DELAY_VALUES as $wc_esl_minutes ) : ?>
                            <option value="<?php echo esc_attr( $wc_esl_minutes ); ?>" <?php selected( $wc_esl_aeDelay, $wc_esl_minutes ); ?>>
                                <?php
                                echo esc_html(
                                    $wc_esl_minutes === 0
                                        ? __( 'Без задержки (ближайший запуск планировщика)', 'eshoplogisticru' )
                                        /* translators: %d: минут */
                                        : sprintf( _n( '%d минута', '%d минут', $wc_esl_minutes, 'eshoplogisticru' ), $wc_esl_minutes )
                                );
                                ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group row align-items-center mb-3">
                <label class="col-sm-4 col-form-label" for="eslAutoExportErrorStatus"><?php esc_html_e( 'Статус заказа при ошибке', 'eshoplogisticru' ); ?>
                    <div class="help-tip"><p><?php esc_html_e( 'Чтобы заказы с ошибкой автовыгрузки было видно в списке заказов. Не выбрано - статус не меняется.', 'eshoplogisticru' ); ?></p></div>
                </label>
                <div class="col-sm-8">
                    <select class="form-control" id="eslAutoExportErrorStatus" name="error_status">
                        <option value=""><?php esc_html_e( '-- Не менять --', 'eshoplogisticru' ); ?></option>
                        <?php foreach ( $wc_esl_aeStatusWp as $wc_esl_key => $wc_esl_label ) : ?>
                            <?php
                            if ( in_array( $wc_esl_key, $wc_esl_aeNoStatus, true ) ) {
                                continue;
                            }
                            $wc_esl_code = strpos( $wc_esl_key, 'wc-' ) === 0 ? substr( $wc_esl_key, 3 ) : $wc_esl_key;
                            ?>
                            <option value="<?php echo esc_attr( $wc_esl_code ); ?>" <?php selected( $wc_esl_aeErrStatus, $wc_esl_code ); ?>><?php echo esc_html( $wc_esl_label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <p class="esl-autoexport-note">
                <?php
                // Поиск по имени задачи (wc_esl_autoexport_*): фильтра по группе через адрес у страницы нет.
                $wc_esl_autoexport_log_url = admin_url( 'admin.php?page=wc-status&tab=action-scheduler&s=wc_esl_autoexport' );
                printf(
                    /* translators: %s: ссылка на страницу «Запланированные действия» WooCommerce */
                    esc_html__( 'Журнал запусков: %s, группа wc-esl-autoexport.', 'eshoplogisticru' ),
                    '<a href="' . esc_url( $wc_esl_autoexport_log_url ) . '">' . esc_html__( 'WooCommerce → Статус → Запланированные действия', 'eshoplogisticru' ) . '</a>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ссылка собрана из esc_url() и esc_html__()
                );
                ?>
            </p>
            <button class="btn btn-primary float-end" type="submit"><?php esc_html_e( 'Сохранить', 'eshoplogisticru' ); ?></button>
        </form>
    </div>
</div>
