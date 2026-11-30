<?php
/** Запуск: wp eval-file wp-content/plugins/eshoplogisticru/tests/selected-terminal.php */
if (!defined('ABSPATH') || !defined('WP_CLI')) exit;

use eshoplogistic\WCEshopLogistic\Modules\OrderCreator;
use eshoplogistic\WCEshopLogistic\Modules\UnloadingOrder;
use eshoplogistic\WCEshopLogistic\Helpers\SelectedTerminal;
use eshoplogistic\WCEshopLogistic\Services\SessionService;

if (!WC()->session) WC()->initialize_session();
$session = new SessionService();
$keys = ['terminal_location', 'shipping_methods', 'esl_shipping_frame'];
$before = [];
foreach ($keys as $key) $before[$key] = $session->get($key);
$creator = new OrderCreator();
$assert = static function ($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
};
$address = 'Боровичи, Новгородская область, ул. Дзержинского, 8';
$text = $address . '. Код пункта: BRV3';
$expected = ['code' => 'BRV3', 'address' => $address];
$order = null;
try {
    $session->set('terminal_location', $text);
    $session->set('esl_shipping_frame', []);
    $session->set('shipping_methods', ['wc_esl_sdek_terminal' => ['selected_tariff' => ['code' => '136'], 'debug' => ['marker' => true]]]);
    $item = new WC_Order_Item_Shipping();
    $item->set_method_id('wc_esl_sdek_terminal');
    $creator->saveOrderShipping($item);
    $data = json_decode($item->get_meta('esl_shipping_methods'), true);
    $assert($data['selected_terminal'] === $expected, 'Classic checkout: missing terminal');
    $assert($data['selected_tariff']['code'] === '136' && $data['debug']['marker'], 'Calculation data changed');
    $assert(SelectedTerminal::exportAddress($data) === ['terminal' => 'BRV3', 'terminal_address' => $address], 'Export must use structured terminal');

    // Сохранённые данные ставки работают и после очистки shipping_methods.
    $session->set('esl_shipping_frame', ['mode' => 'terminal', 'terminalCode' => 'NEW1', 'terminalAddress' => 'Другой адрес', 'tariffCode' => '136']);
    $mixed = new WC_Order_Item_Shipping();
    $mixed->set_method_id('wc_esl_frame_mixed');
    $mixed->update_meta_data('esl_shipping_methods', wp_json_encode(['data' => ['terminal' => ['price' => ['value' => 123]]]]));
    $creator->saveOrderShipping($mixed);
    $mixedData = json_decode($mixed->get_meta('esl_shipping_methods'), true);
    $assert($mixedData['selected_terminal'] === ['code' => 'NEW1', 'address' => 'Другой адрес'], 'Frame must use latest selection');
    $assert($mixedData['data']['terminal']['price']['value'] === 123, 'Frame calculation changed');
    $session->set('esl_shipping_frame', serialize(['mode' => 'terminal', 'terminalCode' => 'SER1', 'terminalAddress' => 'Адрес из сериализованной сессии']));
    $serialized = new WC_Order_Item_Shipping();
    $serialized->set_method_id('wc_esl_frame_mixed');
    $serialized->update_meta_data('esl_shipping_methods', wp_json_encode($mixedData));
    $creator->saveOrderShipping($serialized);
    $assert(json_decode($serialized->get_meta('esl_shipping_methods'), true)['selected_terminal']['code'] === 'SER1', 'Serialized frame selection lost');

    $session->set('esl_shipping_frame', []);
    $uncached = new WC_Order_Item_Shipping();
    $uncached->set_method_id('wc_esl_sdek_terminal');
    $creator->saveOrderShipping($uncached);
    $assert(json_decode($uncached->get_meta('esl_shipping_methods'), true)['selected_terminal'] === $expected, 'Terminal lost without cached rates');

    $session->set('esl_shipping_frame', ['mode' => 'door']);
    $courier = new WC_Order_Item_Shipping();
    $courier->set_method_id('wc_esl_sdek_door');
    $courier->update_meta_data('esl_shipping_methods', wp_json_encode($data));
    $creator->saveOrderShipping($courier);
    $assert(!isset(json_decode($courier->get_meta('esl_shipping_methods'), true)['selected_terminal']), 'Courier retained terminal');

    // Blocks: позиция уже сохранена до вызова обработчика Store API.
    $session->set('esl_shipping_frame', []);
    $session->set('terminal_location', $text);
    $order = wc_create_order();
    $blockItem = new WC_Order_Item_Shipping();
    $blockItem->set_method_id('wc_esl_sdek_terminal');
    $blockItem->update_meta_data('esl_shipping_methods', wp_json_encode($data));
    $order->add_item($blockItem);
    $order->save();
    $creator->processBlocksOrder($order);
    $fresh = wc_get_order($order->get_id());
    $items = $fresh->get_items('shipping');
    $savedItem = reset($items);
    $saved = json_decode($savedItem->get_meta('esl_shipping_methods'), true);
    $assert($saved['selected_terminal'] === $expected, 'Blocks: terminal not persisted');
    $session->set('terminal_location', 'Чужой адрес. Код пункта: WRONG');
    $creator->saveOrderShipping($savedItem);
    $assert(json_decode($savedItem->get_meta('esl_shipping_methods'), true) === $saved, 'Existing order overwritten by session');

    $assert(SelectedTerminal::exportAddress([]) === null, 'Legacy order must fall back');
    $assert(SelectedTerminal::exportAddress(['selected_terminal' => ['code' => [], 'address' => 'x']]) === null, 'Malformed metadata accepted');
    $legacy = (new UnloadingOrder())->getPartAddressNameTerminal('Пункт выдачи: ' . $text);
    $assert($legacy['terminal'] === 'BRV3', 'Legacy parser changed');
    WP_CLI::success('Selected terminal: classic/frame/Blocks persistence, tariff preservation, courier cleanup, existing order protection, structured export and legacy fallback passed.');
} finally {
    if ($order) $order->delete(true);
    foreach ($before as $key => $value) $session->set($key, $value);
}
