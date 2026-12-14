<?php
// Standalone: php tests/baikal-export.php. The WordPress HTTP calls are stubbed.
namespace eshoplogistic\WCEshopLogistic\Modules {
    function sleep($seconds) {}
}

namespace {
    require __DIR__ . '/merge-places.php';

    function is_wp_error($response) { return false; }
    function get_transient($key) {
        return [
            ['name' => 'Физическое лицо', 'services' => ['baikal' => 1]],
            ['name' => 'ООО', 'services' => ['baikal' => 5]],
            ['name' => 'ИП', 'services' => ['baikal' => 9]],
        ];
    }
    function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
    function esc_attr($value) { return esc_html($value); }
    function selected($value, $expected, $echo = true) {
        $attribute = (string) $value === (string) $expected ? 'selected="selected"' : '';
        if ($echo) {
            echo $attribute;
        }
        return $attribute;
    }
    function wc_get_order($id) { return false; }
    function wc_get_order_item_meta($id, $key, $single) { return json_encode($GLOBALS['savedShipping']); }
    function wc_update_order_item_meta($id, $key, $value) { $GLOBALS['savedShipping'] = json_decode($value, true); }
    function wp_remote_post($url, $args) {
        check(str_ends_with($url, '/delivery/order'));
        $GLOBALS['requests'][] = $args['body'];
        $GLOBALS['requestTimeouts'][] = $args['timeout'];
        return ['body' => json_encode(array_shift($GLOBALS['responses']))];
    }

    $data['delivery_id'] = 'baikal';
    $data['order_id'] = '123';
    $data['order_shipping_id'] = '8';
    unset($data['sender-email']);
    $options['wc_esl_shipping_api_key'] = 'test-key';
    $options['wc_esl_shipping_export_form'] = [
        'sender-email' => 'store@example.com',
        'sender-email-baikal' => 'baikal@example.com',
        'sender-company-baikal' => 'Организация',
        'sender-pickup-comment-baikal' => 'Въезд со двора',
        'order-content-baikal' => 'Одежда',
        'receiver-type-baikal' => '9',
        'receiver-inn-baikal' => '123',
    ];
    define('WC_ESL_PREFIX', 'wc_esl_');
    $form = $fields->exportFields('baikal');
    $recipientTypes = $form['receiver[identity]']['type||select||Тип получателя'];
    check($recipientTypes['']['selected'] && !$recipientTypes[9]['selected']);
    check($form['receiver[requisites]'] === ['inn||text||ИНН' => '', 'kpp||text||КПП' => '']);
    check(!isset($form['order']['content||text||Характер груза']));
    check(array_keys($form['delivery[location_from][pick_up_data]']) === ['date||date||Дата забора груза']);
    $settingsHtml = $fields->renderTabFields('baikal');
    check(!str_contains($settingsHtml, 'receiver-type-baikal'));
    check(!str_contains($settingsHtml, 'КПП'));
    $wc_esl_typeMethod = ['name' => 'baikal'];
    $wc_esl_address = ['first_name' => 'Иван', 'last_name' => 'Иванов'];
    $wc_esl_sectionFields = array_intersect_key($form, array_flip(['receiver[identity]', 'receiver[requisites]']));
    ob_start();
    require dirname(__DIR__) . '/views/unloading-fields.php';
    $receiverHtml = ob_get_clean();
    check(str_contains($receiverHtml, 'name="receiver-name" type="text"'));
    check(str_contains($receiverHtml, 'value="Иван Иванов"'));
    check(substr_count($receiverHtml, ' disabled>') === 4);
    check(str_contains($receiverHtml, 'name="receiver[requisites][kpp]"'));

    $request = $method->invoke($object, $data);
    check($request['sender']['email'] === 'baikal@example.com');

    $data['sender-email'] = 'operator@example.com';
    $data['receiver-name'] = 'Иван Иванов';
    $data['sender'] = ['legal' => '2', 'identity' => ['series' => '001']];
    $data['receiver'] = [
        'identity' => ['type' => '9', 'passport_series' => '001', 'passport_number' => '002'],
        'requisites' => ['inn' => '123', 'kpp' => '012345678'],
    ];
    $data['pick_up'] = '1';
    $data['delivery'] = [
        'produce_date' => '2026-12-11',
        'location_from' => ['pick_up_data' => ['date' => '2026-12-12', 'time_from' => '10:00']],
        'location_to' => ['comment' => 'Вход справа'],
    ];
    $savedShipping = [];
    $requests = [];
    $requestTimeouts = [];
    $responses = [
        ['http_status' => 200, 'data' => ['order' => ['id' => 'BAIKAL-ID']]],
        ['http_status' => 200, 'data' => ['order' => ['track_code' => 'BAIKAL-TRACK']]],
    ];
    $result = $object->params_delivery_init(json_encode($data));
    check(!$result->hasErrors() && array_column($requests, 'action') === ['create', 'get']);
    check($requestTimeouts === [30, 10]);
    check($requests[1]['service'] === 'baikal' && $requests[1]['order_id'] === 'BAIKAL-ID');
    check($requests[0]['sender']['email'] === 'operator@example.com');
    check(!isset($requests[0]['sender']['company'], $requests[0]['delivery']['produce_date']));
    check($requests[0]['receiver']['name'] === 'Иван Иванов');
    check($requests[0]['receiver']['identity'] === ['type' => '9']);
    check($requests[0]['receiver']['requisites'] === ['inn' => '123']);
    check($requests[0]['delivery']['location_from']['pick_up_data'] === [
        'date' => '2026-12-12', 'time_from' => '09:00', 'time_to' => '18:00',
    ]);
    check($requests[0]['delivery']['location_from']['comment'] === 'Въезд со двора');
    check($requests[0]['delivery']['location_to']['comment'] === 'Вход справа');
    check($requests[0]['order']['content'] === 'Одежда');
    check($savedShipping['answer']['order']['id'] === 'BAIKAL-ID' && $savedShipping['tracking'] === 'BAIKAL-TRACK');

    $data['sender-email'] = '';
    $data['delivery_type'] = 'terminal';
    $data['pick_up'] = '0';
    $data['sender-terminal'] = 'ORIGIN';
    $data['terminal-code'] = 'DESTINATION';
    $request = $method->invoke($object, $data);
    check($request['sender']['email'] === '');
    check($request['delivery']['location_from'] === ['pick_up' => false, 'terminal' => 'ORIGIN']);
    check($request['delivery']['location_to']['terminal'] === 'DESTINATION');
    check(!isset($request['delivery']['location_to']['comment']));

    $savedShipping = [];
    $responses = [
        ['http_status' => 200, 'data' => ['order' => ['id' => 'BAIKAL-ID']]],
        ['http_status' => 200, 'data' => ['state' => ['errors' => ['Статус ещё недоступен']]]],
    ];
    $result = $object->params_delivery_init(json_encode($data));
    check(!$result->hasErrors() && $savedShipping['answer']['order']['id'] === 'BAIKAL-ID');
    check(!isset($savedShipping['tracking']));

    unset($data['sender-email'], $options['wc_esl_shipping_export_form']['sender-email-baikal']);
    $request = $method->invoke($object, $data);
    check($request['sender']['email'] === 'store@example.com');

    $data['receiver']['identity']['type'] = '5';
    $data['sender'] = ['legal' => '1', 'requisites' => ['kpp' => '987654321']];
    $request = $method->invoke($object, $data);
    check($request['receiver']['identity'] === ['type' => '5']);
    check($request['receiver']['requisites'] === ['inn' => '123', 'kpp' => '012345678']);
    check($request['sender']['requisites']['kpp'] === '987654321');

    $data['receiver']['identity']['type'] = '1';
    $request = $method->invoke($object, $data);
    check($request['receiver']['identity'] === ['type' => '1', 'passport_series' => '001', 'passport_number' => '002']);
    check(!isset($request['receiver']['requisites']));

    echo "OK: Baikal sender email, shipment fields, create and follow-up requests\n";
}
