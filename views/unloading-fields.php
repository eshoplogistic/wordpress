<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<?php foreach ( $wc_esl_sectionFields as $wc_esl_nameArr => $wc_esl_arr ):
    // Редактирование объединённого места находится под таблицей «Места».
    if ( $wc_esl_nameArr === 'order[combine_places]' ) {
        continue;
    }
    ?>

    <?php foreach ( $wc_esl_arr as $wc_esl_key => $wc_esl_value ):
    $wc_esl_explodeKey = explode( '||', $wc_esl_key );
    $wc_esl_name = $wc_esl_explodeKey[0];
    $wc_esl_type = $wc_esl_explodeKey[1];
    $wc_esl_nameRu = $wc_esl_explodeKey[2] ?? $wc_esl_name;
    $wc_esl_styleForm = '';
    $wc_esl_typeDelivery = mb_strtolower( $wc_esl_typeMethod['name']);

    if($wc_esl_type === 'checkbox')
        $wc_esl_styleForm = 'checkbox-area';

    // «Взять оплату с получателя» — переключает видимость поля суммы, см. esl-take-payment-toggle в JS.
    $wc_esl_wrapperId = '';
    $wc_esl_wrapperStyle = '';
    $wc_esl_wrapperHidden = false;
    $wc_esl_startDisabled = false;
    if($wc_esl_name === 'take_payment') {
        $wc_esl_styleForm .= ' esl-take-payment-toggle';
        if ($wc_esl_typeDelivery === 'yandex' && $wc_esl_defaultPaymentType === 'cash_on_receipt') {
            $wc_esl_wrapperStyle = 'display: none;';
            $wc_esl_startDisabled = true;
        }
    }

    if ($wc_esl_typeDelivery === 'delline') {
        if ($wc_esl_nameArr === 'receiver[identity]') {
            $wc_esl_styleForm .= $wc_esl_name === 'type' ? ' esl-delline-receiver-legal' : ' esl-delline-receiver-individual';
            $wc_esl_wrapperHidden = $wc_esl_name === 'type';
        } elseif ($wc_esl_nameArr === 'receiver[requisites]') {
            $wc_esl_styleForm .= ' esl-delline-receiver-organization';
            $wc_esl_wrapperHidden = true;
        }
    }

    if($wc_esl_typeDelivery === 'pecom'){
        if(($wc_esl_nameArr === 'sender[identity]' && $wc_esl_name !== 'type') || $wc_esl_nameArr === 'sender')
            $wc_esl_styleForm .= ' esl-pecom-sender-identity';
        if($wc_esl_nameArr === 'sender[requisites]')
            $wc_esl_styleForm .= ' esl-pecom-sender-requisites';
        if($wc_esl_nameArr === 'receiver[identity]' && $wc_esl_name !== 'type')
            $wc_esl_styleForm .= ' esl-pecom-receiver-identity';
        if($wc_esl_nameArr === 'receiver[requisites]' || ($wc_esl_nameArr === 'receiver' && $wc_esl_name === 'company'))
            $wc_esl_styleForm .= ' esl-pecom-receiver-org';
        if(($wc_esl_nameArr === 'receiver' && $wc_esl_name !== 'company') || $wc_esl_name === 'simplified_issuance')
            $wc_esl_styleForm .= ' esl-pecom-receiver-person';
    }

    // Байкал Сервис: "Наименование организации"/ОПФ — только для отправителя-юрлица,
    // серия и номер документа — только для отправителя-физлица.
    // Реквизиты получателя появляются после выбора его типа.
    if($wc_esl_typeDelivery === 'baikal'){
        if(($wc_esl_nameArr === 'sender' && $wc_esl_name === 'company')
            || ($wc_esl_nameArr === 'sender[identity]' && $wc_esl_name === 'type')
            || $wc_esl_nameArr === 'sender[requisites]')
            $wc_esl_styleForm .= ' esl-baikal-sender-legal-org';
        if($wc_esl_nameArr === 'sender[identity]' && in_array($wc_esl_name, array('series', 'number'), true))
            $wc_esl_styleForm .= ' esl-baikal-sender-legal-individual';
        if($wc_esl_nameArr === 'receiver[identity]' && in_array($wc_esl_name, array('passport_series', 'passport_number'), true)) {
            $wc_esl_styleForm .= ' esl-baikal-receiver-individual';
            $wc_esl_wrapperHidden = true;
        }
        if($wc_esl_nameArr === 'receiver[requisites]') {
            $wc_esl_styleForm .= ' esl-baikal-receiver-org';
            $wc_esl_wrapperHidden = true;
        }
        if($wc_esl_nameArr === 'delivery[location_from]' || $wc_esl_nameArr === 'delivery[location_from][pick_up_data]')
            $wc_esl_styleForm .= ' esl-pickup-address';
        if($wc_esl_nameArr === 'delivery[location_to]')
            $wc_esl_styleForm .= ' esl-door-only';
    }

    if($wc_esl_name === 'delivery-custom-cost'){
        // Дефолт "взять оплату с получателя" настраивается в разрезе службы доставки
        // (Настройки транспортных компаний), а не хранится отдельно по полю формы.
        $wc_esl_takePaymentChecked = !empty($wc_esl_exportFormSettings['default-take-payment-' . $wc_esl_typeDelivery]);
        $wc_esl_startDisabled = !$wc_esl_takePaymentChecked;
        $wc_esl_wrapperId = 'esl-cost-toggle-'.esc_attr($wc_esl_nameArr);
        $wc_esl_wrapperStyle = $wc_esl_startDisabled ? 'display:none' : '';
    }

    // Уникальный id поля для связки label[for] с самим полем (для клика по подписи и a11y).
    $wc_esl_fieldId = 'esl-' . trim(preg_replace('/[^a-z0-9]+/', '-', mb_strtolower($wc_esl_nameArr . '-' . $wc_esl_name)), '-');
    ?>

    <div class="form-field <?php echo esc_attr($wc_esl_styleForm); ?>"<?php echo $wc_esl_wrapperId ? ' id="' . esc_attr($wc_esl_wrapperId) . '"' : ''; ?><?php echo $wc_esl_wrapperStyle ? ' style="' . esc_attr($wc_esl_wrapperStyle) . '"' : ''; ?><?php echo $wc_esl_wrapperHidden ? ' hidden' : ''; ?>>
        <?php if ( $wc_esl_type !== 'dnone' ): ?>
        <label class="label" for="<?php echo esc_attr($wc_esl_fieldId); ?>"><?php echo esc_html($wc_esl_nameRu); ?></label>
        <?php endif; ?>
        <?php if ( $wc_esl_type === 'text' ):
            // Тариф, полученный при расчёте доставки на чекауте (tariffView) — показываем, но не даём
            // менять (аналогично блокировке поля тарифа в moj_sklad); реальное значение уходит отдельным
            // полем 'tariff' (тип dnone), т.к. disabled-поля не попадают в форму при отправке.
            $wc_esl_textDisabled = ($wc_esl_name === 'tariffView' || $wc_esl_wrapperHidden) ? 'disabled' : '';
            ?>
            <input class="form-value" id="<?php echo esc_attr($wc_esl_fieldId); ?>" name="<?php echo esc_attr($wc_esl_nameArr)?>[<?php echo esc_attr($wc_esl_name) ?>]" type="text"
                   value="<?php echo esc_attr($wc_esl_value)?>" <?php echo esc_attr($wc_esl_textDisabled); ?>>
        <?php endif; ?>
        <?php if ( $wc_esl_type === 'number' ): ?>
            <input class="form-value" id="<?php echo esc_attr($wc_esl_fieldId); ?>" name="<?php echo esc_attr($wc_esl_nameArr)?>[<?php echo esc_attr($wc_esl_name) ?>]" type="number"
                   value="<?php echo esc_attr($wc_esl_value)?>" <?php echo $wc_esl_startDisabled ? 'disabled' : ''; ?>>
        <?php endif; ?>
        <?php if ( $wc_esl_type === 'time' ): ?>
            <input class="form-value" id="<?php echo esc_attr($wc_esl_fieldId); ?>" name="<?php echo esc_attr($wc_esl_nameArr)?>[<?php echo esc_attr($wc_esl_name) ?>]" type="time"
                   value="<?php echo esc_attr($wc_esl_value)?>">
        <?php endif; ?>
        <?php if ( $wc_esl_type === 'checkbox' ):
            $wc_esl_valueSaved = $wc_esl_value;
            if ($wc_esl_name === 'take_payment' && !empty($wc_esl_exportFormSettings['default-take-payment-' . $wc_esl_typeDelivery])) {
                // Значение по умолчанию из настроек транспортных компаний.
                $wc_esl_valueSaved = 'checked';
            }
            if ($wc_esl_startDisabled) {
                $wc_esl_valueSaved = '';
            }
            ?>
            <input class="form-value" id="<?php echo esc_attr($wc_esl_fieldId); ?>" name="<?php echo esc_attr($wc_esl_nameArr)?>[<?php echo esc_attr($wc_esl_name) ?>]" type="checkbox"<?php echo $wc_esl_name === 'simplified_issuance' ? ' value="1"' : ''; ?> <?php echo esc_attr($wc_esl_valueSaved) ?> <?php echo $wc_esl_startDisabled ? 'disabled' : ''; ?>>
        <?php endif; ?>
        <?php if ( $wc_esl_type === 'date' ): ?>
            <input class="form-value" id="<?php echo esc_attr($wc_esl_fieldId); ?>" name="<?php echo esc_attr($wc_esl_nameArr)?>[<?php echo esc_attr($wc_esl_name) ?>]" type="date"
                   value="<?php echo esc_attr($wc_esl_value)?>">
        <?php endif; ?>
        <?php if ( $wc_esl_type === 'textarea' ): ?>
            <textarea class="form-value" id="<?php echo esc_attr($wc_esl_fieldId); ?>" name="<?php echo esc_attr($wc_esl_nameArr); ?>[<?php echo esc_attr($wc_esl_name); ?>]"><?php echo esc_textarea($wc_esl_value); ?></textarea>
        <?php endif; ?>
        <?php if ( $wc_esl_type === 'select' ): ?>
            <select id="<?php echo esc_attr($wc_esl_fieldId); ?>" name="<?php echo esc_attr($wc_esl_nameArr)?>[<?php echo esc_attr($wc_esl_name) ?>]" form="unloading_form"
                    class="form-value" <?php echo $wc_esl_wrapperHidden ? 'disabled' : ''; ?>>
                <?php foreach ( $wc_esl_value as $wc_esl_k => $wc_esl_v ):?>
                    <?php if(is_array($wc_esl_v) && isset($wc_esl_v['text'])): ?>
                        <option value="<?php echo esc_attr($wc_esl_k) ?>" <?php echo !empty($wc_esl_v['selected']) ? 'selected' : '' ?>><?php echo esc_html($wc_esl_v['text']) ?></option>
                    <?php else: ?>
                        <option value="<?php echo esc_attr($wc_esl_k) ?>"><?php echo esc_html($wc_esl_v) ?></option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <?php if ( $wc_esl_type === 'dnone' ): ?>
            <input class="form-value" name="<?php echo esc_attr($wc_esl_nameArr)?>[<?php echo esc_attr($wc_esl_name) ?>]" type="text"
                   value="<?php echo esc_attr($wc_esl_value)?>" style="display:none" form="unloading_form">
        <?php endif; ?>
    </div>
    <?php if ($wc_esl_typeDelivery === 'baikal' && $wc_esl_nameArr === 'receiver[identity]' && $wc_esl_name === 'type'): ?>
        <div class="form-field">
            <label class="label" for="receiver-name">Получатель:</label>
            <input class="form-value" id="receiver-name" name="receiver-name" type="text"
                   value="<?php echo esc_attr(trim(($wc_esl_address['first_name'] ?? '') . ' ' . ($wc_esl_address['last_name'] ?? ''))); ?>">
        </div>
    <?php endif; ?>
    <?php endforeach; ?>
<?php endforeach; ?>
