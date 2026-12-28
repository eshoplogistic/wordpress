<?php

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Variables passed via View::render extract are prefixed

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wc_esl_shippingMethods    = $wc_esl_shippingMethods ?? array();
$wc_esl_pendingConfirmation = !empty($wc_esl_shippingMethods['pending_confirmation']);
// Заказ выгружен, если у ТК есть заявка (answer.order.id), даже без статуса и трека (как в модуле
// Битрикса): иначе «Выгрузить» оставалась активной (дубль у ТК, теперь сервер такой create отклоняет),
// а «Удалить» - скрытой, и заказ нельзя было ни выгрузить заново, ни удалить выгрузку.
$wc_esl_unloadingStatus     = isset($wc_esl_shippingMethods['answer']['state']['status']['code'])
    || !empty($wc_esl_shippingMethods['answer']['order']['id']);
?>

<?php if($wc_esl_unloadingStatus): ?>
    <p class="esl-status__order">
        <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
        <?php echo esc_html($wc_esl_pendingConfirmation ? 'Ожидаем подтверждения от ПЭК' : 'Заказ выгружен'); ?>
    </p>
<?php endif; ?>

<div class="esl-unload-actions">
    <button type="button" id="esl_unloading_form" class="button button-primary" title="<?php echo esc_attr('Выгрузить в кабинет службы доставки'); ?>" aria-label="<?php echo esc_attr('Выгрузить в кабинет службы доставки'); ?>" <?php echo esc_attr($wc_esl_unloadingStatus ? 'disabled' : '') ?>>
        <span class="dashicons dashicons-share-alt2" aria-hidden="true"></span>
    </button>
    <button type="button" id="esl_unloading_status" class="button button-primary" title="<?php echo esc_attr('Данные о выгрузке службы доставки'); ?>" aria-label="<?php echo esc_attr('Данные о выгрузке службы доставки'); ?>">
        <span class="dashicons dashicons-clipboard" aria-hidden="true"></span>
    </button>
    <button type="button" id="esl_unloading_status_update" class="button button-primary" title="<?php echo esc_attr('Обновить статус заказа'); ?>" aria-label="<?php echo esc_attr('Обновить статус заказа'); ?>">
        <span class="dashicons dashicons-update-alt" aria-hidden="true"></span>
    </button>
    <?php if($wc_esl_unloadingStatus): ?>
    <button type="button" id="esl_unloading_delete" class="button button-primary" title="<?php echo esc_attr('Удалить выгрузку'); ?>" aria-label="<?php echo esc_attr('Удалить выгрузку'); ?>">
        <span class="dashicons dashicons-trash" aria-hidden="true"></span>
    </button>
    <?php endif; ?>
</div>