<?php
/** Запуск: wp eval-file wp-content/plugins/eshoplogisticru/tests/admin-delivery.php
 * Создаёт и удаляет собственные тестовые данные; ответы внешнего виджета подменяются.
 */
if (!defined('ABSPATH') || !defined('WP_CLI')) exit;
if (!defined('DOING_AJAX')) define('DOING_AJAX', true);
class EslAdminTestResponse extends \Error {}
add_filter('wp_die_ajax_handler', function () { return function () { throw new EslAdminTestResponse(); }; });
$module = new \eshoplogistic\WCEshopLogistic\Modules\AdminDelivery();
$users = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
wp_set_current_user($users[0]);
$optionValues = ['api_key' => 'test', 'api_key_wcart' => 'test', 'frame_enable' => '1', 'plugin_enable_price_shipping' => '1', 'payment_methods' => ['cod' => 'cash']];
foreach ($optionValues as $key => $value) add_filter('pre_option_wc_esl_shipping_' . $key, static function () use ($value) { return $value; });
$product = new WC_Product_Simple();
$product->set_name('ESL admin delivery test');
$product->set_regular_price(100);
$product->set_weight(1);
$product->set_length(10);
$product->set_width(10);
$product->set_height(10);
$product->save();
$order = wc_create_order();
$tokens = [];
$calcKeys = [];
$assert = static function ($condition, $message) { if (!$condition) throw new \RuntimeException($message); };
$call = static function ($method, $data = []) use ($module, $order) {
    $_POST = wp_slash($data);
    $_REQUEST = array_merge($_POST, ['order' => $order->get_id(), 'nonce' => wp_create_nonce('wc-esl-admin-delivery-' . $order->get_id())]);
    ob_start();
    try { $module->$method(); } catch (EslAdminTestResponse $e) {}
    $output = ob_get_clean();
    $response = json_decode($output, true);
    if (!is_array($response)) throw new \RuntimeException('Invalid response: ' . $output);
    return $response;
};
try {
    $order->add_product($product, 2);
    $order->set_address(['city' => 'Тверь', 'country' => 'RU', 'address_1' => 'ул. Мира, д. 1'], 'shipping');
    $order->set_payment_method('cod');
    $shipping = new WC_Order_Item_Shipping();
    $shipping->set_method_id('wc_esl_frame_mixed');
    $shipping->set_method_title('СДЭК - курьер');
    $shipping->set_total(50);
    $order->add_item($shipping);
    $order->calculate_totals();
    $order->save();
    $rate = ['price' => ['value' => 345], 'time' => ['value' => 2, 'unit' => 'дня'], 'tariff' => ['code' => '136', 'name' => 'Тестовый тариф']];
    $requestSeen = false;
    add_filter('pre_http_request', static function ($pre, $args, $url) use ($rate, &$requestSeen, $assert) {
        if (strpos($url, 'widget/calculation') === false) return $pre;
        $offers = json_decode($args['body']['offers'], true);
        $assert($offers[0]['count'] === 2 && (float) $offers[0]['price'] === 100.0, 'Order offers were not derived on server');
        $assert($args['body']['payment'] === 'cash', 'Payment mapping was not applied');
        $requestSeen = true;
        return ['headers' => [], 'response' => ['code' => 200, 'message' => 'OK'], 'body' => wp_json_encode(['http_status' => 200, 'debug' => ['shipping_route' => ['to' => ['region' => 'Тверская область']]], 'data' => ['door' => $rate, 'terminal' => $rate, 'tariffs' => ['door' => [$rate], 'terminal' => [$rate]]]])];
    }, 10, 3);
    $begin = static function () use ($call, &$tokens, $assert) {
        $response = $call('begin');
        $assert($response['success'], 'Begin failed: ' . wp_json_encode($response));
        $tokens[] = $response['data']['token'];
        return $response['data']['token'];
    };
    $calculate = static function ($token) use ($call, &$calcKeys, $assert) {
        $response = $call('proxy', ['token' => $token, 'method' => 'widget/calculation', 'to' => 'test-fias', 'service' => 'sdek', 'offers' => '[]', 'payment' => 'forged']);
        $assert(($response['http_status'] ?? 0) === 200, 'Proxy failed: ' . wp_json_encode($response));
        $calcKeys[] = 'wc_esl_ad_calc_' . md5(wp_json_encode([$token, 'sdek', 'test-fias', '']));
    };
    $selection = ['service' => 'sdek', 'name' => 'СДЭК', 'mode' => 'door', 'price' => 345, 'tariff' => '136', 'fias' => 'test-fias', 'from' => '', 'city' => 'Тверь', 'region' => 'Тверская область', 'country' => 'RU', 'address' => 'ул. Новая, д. 2'];
    $storefrontKey = md5('widget/calculation' . json_encode(['city' => 'test-fias', 'key' => 'test', 'service' => 'sdek']));
    set_transient($storefrontKey, 'storefront-sentinel', HOUR_IN_SECONDS);
    $token = $begin();
    $calculate($token);
    $assert(get_transient($storefrontKey) === 'storefront-sentinel', 'Admin calculation overwrote storefront cache');
    $assert($requestSeen, 'API mock was not used');
    $forged = $selection;
    $forged['price'] = 1;
    $assert(!$call('save', ['token' => $token, 'selection' => wp_json_encode($forged)])['success'], 'Forged price accepted');
    $assert(!$call('proxy', ['token' => $token, 'method' => 'widget/send'])['success'], 'Widget send accepted');
    $assert($call('save', ['token' => $token, 'selection' => wp_json_encode($selection)])['success'], 'Courier save failed');
    $fresh = wc_get_order($order->get_id());
    $assert((float) $fresh->get_shipping_total() === 345.0, 'Shipping total not updated');
    $assert((float) $fresh->get_total() >= 545.0, 'Order total not updated');
    $assert($fresh->get_shipping_address_1() === $selection['address'], 'Courier address not updated');
    $shippingItems = $fresh->get_items('shipping');
    $item = reset($shippingItems);
    $saved = json_decode($item->get_meta('esl_shipping_methods'), true);
    $assert($saved['selected_tariff']['code'] === '136', 'Tariff not preserved');
    $assert(!$call('save', ['token' => $token, 'selection' => wp_json_encode($selection)])['success'], 'Consumed token reused');
    $token = $begin();
    $calculate($token);
    $selection['mode'] = 'terminal';
    $selection['terminal'] = ['code' => 'TV001', 'address' => 'Тверь, ул. Мира, 7'];
    $assert($call('save', ['token' => $token, 'selection' => wp_json_encode($selection)])['success'], 'Terminal save failed');
    $fresh = wc_get_order($order->get_id());
    $parts = (new \eshoplogistic\WCEshopLogistic\Modules\UnloadingOrder())->getPartAddressNameTerminal($fresh->get_shipping_address_1());
    $assert($parts['terminal'] === 'TV001', 'Terminal incompatible with export parser');
    $excludeCost = static function () { return '0'; };
    add_filter('pre_option_wc_esl_shipping_plugin_enable_price_shipping', $excludeCost, 20);
    $token = $begin();
    $calculate($token);
    $selection['mode'] = 'door';
    $assert($call('save', ['token' => $token, 'selection' => wp_json_encode($selection)])['success'], 'Switch from terminal to courier failed');
    $fresh = wc_get_order($order->get_id());
    $assert((float) $fresh->get_shipping_total() === 0.0, 'Excluded delivery price included in total');
    $shippingItems = $fresh->get_items('shipping');
    $item = reset($shippingItems);
    $assert($item->get_meta('Пункт выдачи') === '', 'Old terminal metadata retained for courier');
    remove_filter('pre_option_wc_esl_shipping_plugin_enable_price_shipping', $excludeCost, 20);
    $token = $begin();
    $calculate($token);
    $fresh->set_shipping_city('Москва');
    $fresh->save();
    $assert(!$call('save', ['token' => $token, 'selection' => wp_json_encode($selection)])['success'], 'Stale order accepted');
    $token = $begin();
    $calculate($token);
    $fresh = wc_get_order($order->get_id());
    $items = $fresh->get_items('shipping');
    $item = reset($items);
    $saved = json_decode($item->get_meta('esl_shipping_methods'), true);
    $saved['answer']['order']['id'] = 'carrier-test';
    $item->update_meta_data('esl_shipping_methods', wp_json_encode($saved));
    $item->save();
    $assert(!$call('begin')['success'], 'Exported order allowed begin');
    $assert(!$call('save', ['token' => $token, 'selection' => wp_json_encode($selection)])['success'], 'Exported order allowed save');
    wp_set_current_user(0);
    $assert(!$call('begin')['success'], 'Unauthenticated user allowed begin');
    WP_CLI::success('Admin delivery: courier, terminal/export format, totals, tariff, server offers/payment, forged price, forbidden API, stale/replayed context, exported order and permissions passed.');
} finally {
    delete_transient(md5('widget/calculation' . json_encode(['city' => 'test-fias', 'key' => 'test', 'service' => 'sdek'])));
    foreach ($tokens as $token) delete_transient('wc_esl_admin_' . $token);
    foreach ($calcKeys as $key) delete_transient($key);
    $order->delete(true);
    $product->delete(true);
}
