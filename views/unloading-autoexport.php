<?php
/**
 * Блок «Автовыгрузка» в метабоксе «Параметры выгрузки» заказа (UnloadingOrder::order_meta_box_start_button()).
 * «Повторить» — assets/js/settings_unloading.js -> Ajax::autoExportRetry().
 *
 * @var int   $wc_esl_orderId
 * @var array $wc_esl_autoexportState состояние из меты заказа (Services\AutoExportService::getState())
 * @var bool  $wc_esl_autoexportEnabled
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Variables passed via View::render extract are prefixed

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wc_esl_aeRow   = isset( $wc_esl_autoexportState ) && is_array( $wc_esl_autoexportState ) ? $wc_esl_autoexportState : array();
$wc_esl_aeState = (string) ( $wc_esl_aeRow['state'] ?? '' );
if ( $wc_esl_aeState === '' ) {
	return;
}
$wc_esl_aeLabels = array(
	'queued'     => __( 'в очереди', 'eshoplogisticru' ),
	'processing' => __( 'выгружается', 'eshoplogisticru' ),
	'checking'   => __( 'ждём подтверждения ТК', 'eshoplogisticru' ),
	'done'       => __( 'выгружен', 'eshoplogisticru' ),
	'error'      => __( 'ошибка', 'eshoplogisticru' ),
	'skipped'    => __( 'пропущен', 'eshoplogisticru' ),
);
$wc_esl_aeNext  = (int) ( $wc_esl_aeRow['next_at'] ?? 0 );
$wc_esl_aeError = (string) ( $wc_esl_aeRow['error'] ?? '' );
$wc_esl_aeLog   = isset( $wc_esl_aeRow['log'] ) && is_array( $wc_esl_aeRow['log'] ) ? array_reverse( $wc_esl_aeRow['log'] ) : array();
$wc_esl_aeFmt   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
?>
<div class="esl-autoexport esl-autoexport--<?php echo esc_attr( $wc_esl_aeState ); ?>" id="esl-autoexport">
    <p class="esl-autoexport__state">
        <strong><?php esc_html_e( 'Автовыгрузка:', 'eshoplogisticru' ); ?></strong>
        <?php echo esc_html( $wc_esl_aeLabels[ $wc_esl_aeState ] ?? $wc_esl_aeState ); ?>
        <?php if ( in_array( $wc_esl_aeState, array( 'queued', 'checking' ), true ) && $wc_esl_aeNext > time() ) : ?>
            <span class="esl-autoexport__next">
                <?php
                /* translators: %s: дата и время */
                echo esc_html( sprintf( __( '(после %s)', 'eshoplogisticru' ), wp_date( $wc_esl_aeFmt, $wc_esl_aeNext ) ) );
                ?>
            </span>
        <?php endif; ?>
    </p>
    <?php if ( $wc_esl_aeError !== '' && in_array( $wc_esl_aeState, array( 'error', 'skipped' ), true ) ) : ?>
        <p class="esl-autoexport__error"><?php echo esc_html( $wc_esl_aeError ); ?></p>
    <?php endif; ?>
    <?php if ( in_array( $wc_esl_aeState, array( 'error', 'skipped' ), true ) ) : ?>
        <button type="button" class="button esl-autoexport__retry" id="esl-autoexport-retry" data-order-id="<?php echo esc_attr( (int) $wc_esl_orderId ); ?>">
            <?php esc_html_e( 'Повторить', 'eshoplogisticru' ); ?>
        </button>
    <?php endif; ?>
    <?php if ( $wc_esl_aeLog ) : ?>
        <details class="esl-autoexport__log">
            <summary><?php esc_html_e( 'Журнал', 'eshoplogisticru' ); ?></summary>
            <ul>
                <?php foreach ( $wc_esl_aeLog as $wc_esl_entry ) : ?>
                    <li>
                        <span class="esl-autoexport__time"><?php echo esc_html( wp_date( $wc_esl_aeFmt, (int) ( $wc_esl_entry['time'] ?? 0 ) ) ); ?></span>
                        <?php echo esc_html( (string) ( $wc_esl_entry['text'] ?? '' ) ); ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>
</div>
