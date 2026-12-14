<?php

namespace eshoplogistic\WCEshopLogistic\Modules;

use eshoplogistic\WCEshopLogistic\Classes\View;

if (!defined('ABSPATH')) {
    exit;
}

class UnloadingInfo
{

    /**
     * Строит HTML статуса заказа (номер, идентификатор в ТК, текущий статус) для модалки
     * "Статус" на странице заказа. Компонует UnloadingOrder::infoOrder(), не дублируя логику
     * запроса к ESL API.
     *
     * @param int    $orderId
     * @param string $orderType
     *
     * @return string
     */
    public function initReturn($orderId, $orderType)
    {
        $unloadingOrder = new UnloadingOrder();
        $result = $unloadingOrder->infoOrder($orderId, $orderType);
        $dpdErrors = $orderType === 'dpd' ? array_merge(
            (array) ($result['data']['errors'] ?? []),
            (array) ($result['errors'] ?? []),
            (array) ($result['state']['errors'] ?? [])
        ) : [];
        if (!$dpdErrors) {
            $unloadingOrder->saveTrackingFromStatus($orderId, is_array($result) ? $result : []);
        }
        $rows = '';

        $order = wc_get_order($orderId);
        $orderShippings = $order ? $order->get_shipping_methods() : [];
        $shippingMethod = '';
        $shippingMethods = [];
        foreach ($orderShippings as $key => $item) {
            $shippingMethod = wc_get_order_item_meta($item->get_id(), 'esl_shipping_methods', $single = true);
        }

        $errorHtml = '';
        if (isset($result['data']['messages'])) {
            $errorHtml = '<div class="esl-info-alert esl-info-alert--error">' . esc_html($result['data']['messages']) . '</div>';
        }
        if ($dpdErrors) {
            $messages = [];
            array_walk_recursive($dpdErrors, static function ($value) use (&$messages) {
                if (is_scalar($value) && trim((string) $value) !== '') {
                    $messages[] = (string) $value;
                }
            });
            if ($messages) {
                $errorHtml .= '<div class="esl-info-alert esl-info-alert--error">' . esc_html(implode(' · ', array_unique($messages))) . '</div>';
            }
        }
        if (isset($result['state']['number'])) {
            $rows .= '<div class="esl-info-row esl-info-row--copy"><span class="esl-info-row__label">' . esc_html__('Номер заказа:', 'eshoplogisticru') . '</span><span class="esl-info-row__value esl-copy-control"><input type="text" value="' . esc_attr($result['state']['number']) . '" id="copyText1" disabled><button id="copyBut1" class="button button-primary esl-copy-btn" onclick="copyToClipboard(copyText1, this)">' . esc_html__('Скопировать номер', 'eshoplogisticru') . '</button></span></div>';
        }
        $hasCarrierOrder = false;
        if (isset($shippingMethod) && $shippingMethod) {
            $shippingMethods = json_decode($shippingMethod, true);
            if (isset($shippingMethods['answer']['order']['id'])) {
                $hasCarrierOrder = true;
                /* translators: %s: carrier service name */
                $rows .= '<div class="esl-info-row"><span class="esl-info-row__label">' . sprintf(esc_html__('Идентификатор заказа в системе "%s":', 'eshoplogisticru'), esc_html($orderType)) . '</span><span class="esl-info-row__value">' . esc_html($shippingMethods['answer']['order']['id']) . '</span></div>';
            }
            if (!empty($shippingMethods['pending_confirmation'])) {
                $rows .= '<div class="esl-info-note">' . esc_html__('Ожидается подтверждение от транспортной компании — трек-номер ещё не получен. Повторное нажатие «Выгрузить» не требуется.', 'eshoplogisticru') . '</div>';
            }
        }
        if (isset($result['order']['orderId'])) {
            $rows .= '<div class="esl-info-row"><span class="esl-info-row__label">' . esc_html__('Идентификатор заказа:', 'eshoplogisticru') . '</span><span class="esl-info-row__value">' . esc_html($result['order']['orderId']) . '</span></div>';
        }
        if (isset($result['state']['status']['description'])) {
            $rows .= '<div class="esl-info-row"><span class="esl-info-row__label">' . esc_html__('Текущий статус:', 'eshoplogisticru') . '</span><span class="esl-info-row__value"><span class="esl-status-badge">' . esc_html($result['state']['status']['description']) . '</span></span></div>';
        }
        if (isset($result['state']['service_status']['description'])) {
            $rows .= '<div class="esl-info-row"><span class="esl-info-row__label">' . esc_html__('Описание:', 'eshoplogisticru') . '</span><span class="esl-info-row__value">' . esc_html($result['state']['service_status']['description']) . '</span></div>';
        }
        $trackCode = UnloadingOrder::extractTrackCode($result, $orderType);
        if ($trackCode !== '') {
            $rows .= '<div class="esl-info-row esl-info-row--copy"><span class="esl-info-row__label">' . esc_html__('Трек-номер:', 'eshoplogisticru') . '</span><span class="esl-info-row__value esl-copy-control"><input type="text" value="' . esc_attr($trackCode) . '" id="copyText2" disabled><button id="copyBut2" class="button button-primary esl-copy-btn" onclick="copyToClipboard(copyText2, this)">' . esc_html__('Скопировать трек', 'eshoplogisticru') . '</button></span></div>';
        } elseif (isset($result['state'])) {
            // API вернул статус, но tracking ещё пустой — сама ТК просто ещё не присвоила
            // трек-номер (обычно появляется после приёма отправления курьером/на терминале),
            // это не ошибка плагина. Показываем то же самое место, что и пустой disabled-инпут,
            // но с понятным текстом вместо мёртвой кнопки "Скопировать" без значения.
            $rows .= '<div class="esl-info-row"><span class="esl-info-row__label">' . esc_html__('Трек-номер:', 'eshoplogisticru') . '</span><span class="esl-info-row__value esl-info-row__value--muted">' . esc_html__('ещё не присвоен транспортной компанией', 'eshoplogisticru') . '</span></div>';
        }

        $orderLink = $result['order']['link'] ?? '';
        if (!is_string($orderLink) || $orderLink === '') {
            $orderLink = $shippingMethods['answer']['order']['link'] ?? '';
        }
        $orderLink = is_string($orderLink) ? esc_url($orderLink, ['http', 'https']) : '';
        if ($orderLink !== '') {
            $rows .= '<div class="esl-info-row"><span class="esl-info-row__label">' . esc_html__('Ссылка на заказ в кабинете ТК:', 'eshoplogisticru') . '</span><span class="esl-info-row__value"><a href="' . $orderLink . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Открыть заказ в кабинете ТК', 'eshoplogisticru') . '</a></span></div>';
        }

        $html = $errorHtml;
        if ($rows) {
            $html .= '<div class="esl-info-card">' . $rows . '</div>';
        }

        if ($hasCarrierOrder) {
            $print = $this->returnPrint($orderType);
            if ($print) {
                $html .= $print;
            }
        }

        if (!$html) {
            $html = '<div class="esl-info-alert esl-info-alert--error">' . esc_html__('Ошибка при загрузке данных.', 'eshoplogisticru') . '</div>';
        }

        return $html;
    }

    /**
     * Печать этикеток/накладных/штрихкодов ТК — блок с кнопками под статусом заказа
     * в модалке "Информация о заказе". Портировано из moj_sklad
     * UnloadingPrint::initType()/views/widgets/unloadingprint.html.php: тот же набор
     * режимов на кнопку и форматов бумаги на ТК, сама печать — по клику через
     * wc_esl_shipping_unloading_print (см. Ajax::unloadingPrint()).
     *
     * @param string $orderType Слаг ТК (sdek, pecom, dpd ...).
     *
     * @return string
     */
    public function returnPrint($orderType)
    {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Variables are passed to View::render which escapes them
        return View::render('unloading/print', [
            'wc_esl_deliveryName' => $orderType,
            'wc_esl_printButtons' => $this->getPrintButtons($orderType),
            'wc_esl_paperOptions' => $this->getPrintPaperOptions($orderType),
            'wc_esl_paperLabel' => $orderType === 'sdek'
                ? __('Формат печати этикеток:', 'eshoplogisticru')
                : __('Формат печати:', 'eshoplogisticru'),
        ]);
    }

    /**
     * Набор кнопок печати на ТК, 1:1 с moj_sklad views/widgets/unloadingprint.html.php
     * (delline/sdek/dpd/pecom/yandex — явные ветки, остальные ТК ESL — общий фолбэк
     * "Печать штрихкодов", как в МС же).
     *
     * @param string $orderType
     *
     * @return array<int, array{mode: string, label: string}>
     */
    private function getPrintButtons($orderType)
    {
        $buttons = array(
            'delline' => array(
                array('mode' => 'bill', 'label' => __('Печать счёта', 'eshoplogisticru')),
                array('mode' => 'order', 'label' => __('Печать ТТН', 'eshoplogisticru')),
                array('mode' => 'invoice', 'label' => __('Печать счёт-фактуры', 'eshoplogisticru')),
                array('mode' => 'label', 'label' => __('Печать этикеток', 'eshoplogisticru')),
            ),
            'sdek' => array(
                array('mode' => 'barcodes', 'label' => __('Печать штрихкодов', 'eshoplogisticru')),
                array('mode' => 'order', 'label' => __('Печать накладных', 'eshoplogisticru')),
            ),
            'dpd' => array(
                array('mode' => 'label', 'label' => __('Печать наклеек', 'eshoplogisticru')),
                array('mode' => 'order', 'label' => __('Печать накладной', 'eshoplogisticru')),
            ),
            'pecom' => array(
                array('mode' => 'label', 'label' => __('Печать наклеек', 'eshoplogisticru')),
                array('mode' => 'order', 'label' => __('Печать накладной', 'eshoplogisticru')),
            ),
            'yandex' => array(
                array('mode' => 'barcodes', 'type' => 'one', 'label' => __('Печать наклеек: одна на страницу', 'eshoplogisticru')),
                array('mode' => 'barcodes', 'type' => 'many', 'label' => __('Печать наклеек: максимум на страницу', 'eshoplogisticru')),
                array('mode' => 'act', 'label' => __('Акт приёма-передачи', 'eshoplogisticru')),
            ),
            'integral' => array(
                array('mode' => 'order', 'label' => __('Печать накладной', 'eshoplogisticru')),
                array('mode' => 'act', 'label' => __('Акт приёма-передачи', 'eshoplogisticru')),
                array('mode' => 'label', 'label' => __('Наклейки Zebra', 'eshoplogisticru')),
                array('mode' => 'label_A4', 'label' => __('Наклейки А4', 'eshoplogisticru')),
            ),
        );

        return $buttons[$orderType] ?? array(
            array('mode' => 'barcodes', 'label' => __('Печать штрихкодов', 'eshoplogisticru')),
        );
    }

    /**
     * Список форматов бумаги на выбор для ТК, у которых печатная форма зависит от
     * формата (1:1 с $typePaperPrint в moj_sklad UnloadingPrint).
     *
     * @param string $orderType
     *
     * @return string[]
     */
    private function getPrintPaperOptions($orderType)
    {
        $paperTypes = array(
            'sdek' => array('A4', 'A5', 'A6'),
            'dpd' => array('A5', 'A6'),
            'halva' => array('58x60', '76x51', '70x28_a4'),
        );

        return $paperTypes[$orderType] ?? array();
    }
}
