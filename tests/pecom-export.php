<?php
// Standalone: php tests/pecom-export.php. The WordPress HTTP calls are stubbed.
namespace eshoplogistic\WCEshopLogistic\Modules {
    function sleep($seconds) {}
}

namespace {
    require __DIR__ . '/merge-places.php';

    function is_wp_error($response) { return false; }
    function wc_get_order($id) { return false; }
    function wc_get_order_item_meta($id, $key, $single) { return json_encode($GLOBALS['savedShipping']); }
    function wc_update_order_item_meta($id, $key, $value) { $GLOBALS['savedShipping'] = json_decode($value, true); }
    function wp_remote_post($url, $args) {
        $GLOBALS['requests'][] = $args['body'];
        $GLOBALS['requestTimeouts'][] = $args['timeout'];
        check(str_ends_with($url, '/delivery/order'));
        return ['body' => json_encode(array_shift($GLOBALS['responses']))];
    }

    $options['wc_esl_shipping_api_key'] = 'test-key';
    $options['wc_esl_shipping_export_form'] = [
        'sender-company-pecom' => 'Устаревшее название',
        'sender-identity-type-pecom' => '10',
        'sender-identity-last-name-pecom' => 'Иванович',
        'sender-identity-patronymic-pecom' => 'Иванов',
        'receiver-passport-series-pecom' => 'Устаревшая серия',
        'receiver-identity-type-pecom' => '2',
        'order-payer-pecom' => 'receiver',
        'order-content-pecom' => 'Одежда',
    ];
    $form = $fields->exportFields('pecom');
    check($form['sender[identity]']['document_type||select||Тип документа отправителя']['passport']['selected']);
    check($form['sender']['last_name||text||Фамилия'] === 'Иванов');
    check($form['sender']['patronymic||text||Отчество'] === 'Иванович');
    check($form['receiver[identity]']['type||select||Тип получателя'][3]['selected']);
    check($form['receiver[identity]']['passport_series||text||Серия документа получателя'] === '');
    check($form['order']['payer||select||Плательщик']['receiver']['selected']);

    unset($data['receiver-name'], $data['comment']);
    $data['delivery_id'] = 'pecom';
    $data['order_id'] = '123';
    $data['order_shipping_id'] = '8';
    $data['order'] = ['payer' => 'receiver', 'content' => 'Старое значение формы'];
    $data['sender'] = [
        'name' => 'Иван',
        'last_name' => 'Иванов',
        'patronymic' => 'Иванович',
        'identity' => ['type' => '3', 'document_type' => 'passport', 'number' => '001'],
        'requisites' => ['name' => 'Отправитель ИП', 'inn' => '123'],
    ];
    $data['receiver'] = [
        'name' => 'Анна',
        'last_name' => 'Петрова',
        'identity' => ['type' => '3'],
        'requisites' => ['kpp' => '456'],
    ];
    $data['delivery'] = ['simplified_issuance' => '1'];

    $create = ['http_status' => 200, 'data' => ['order' => ['id' => 'PEK-ID']]];
    $confirmed = ['http_status' => 200, 'data' => [
        'state' => ['status' => ['code' => 'created']],
        'order' => ['track_code' => 'PEK-TRACK'],
    ]];
    $notReady = ['http_status' => 200, 'data' => ['order' => ['id' => 'PEK-ID']]];
    $rejected = ['http_status' => 200, 'data' => ['state' => ['errors' => ['Ошибка ПЭК']]]];

    $savedShipping = [];
    $requests = [];
    $requestTimeouts = [];
    $responses = [$create, $notReady, $confirmed];
    $result = $object->params_delivery_init(json_encode($data));
    check(!$result->hasErrors());
    check(array_column($requests, 'action') === ['create', 'get', 'get']);
    check($requestTimeouts === [30, 10, 10]);
    check($requests[2]['order_id'] === 'PEK-ID');
    check($requests[0]['sender']['identity'] === [
        'type' => '3', 'document_type' => 'passport', 'number' => '001',
        'first_name' => 'Иван', 'last_name' => 'Иванович', 'patronymic' => 'Иванов',
    ]);
    check(!isset($requests[0]['sender']['requisites']));
    check(!isset($requests[0]['sender']['company']) && !isset($requests[0]['receiver']['requisites']['kpp']));
    check($requests[0]['receiver']['last_name'] === 'Петрова');
    check($requests[0]['delivery']['simplified_issuance'] === '1');
    check($requests[0]['order']['payer'] === 'receiver' && $requests[0]['order']['content'] === 'Одежда');
    check($savedShipping['answer']['order']['id'] === 'PEK-ID');
    check($savedShipping['tracking'] === 'PEK-TRACK' && !isset($savedShipping['pending_confirmation']));

    $data['sender-name'] = 'Контакт отправителя';
    $data['receiver'] = ['company' => 'ООО "Получатель"', 'identity' => ['type' => '1'], 'requisites' => ['inn' => '7700']];
    $data['delivery'] = [];
    foreach (['1', '2'] as $senderType) {
        $data['sender']['identity']['type'] = $senderType;
        $request = $method->invoke($object, $data);
        check($request['sender']['identity'] === ['type' => $senderType]);
        check($request['sender']['requisites'] === $data['sender']['requisites']);
        check($request['sender']['name'] === 'Контакт отправителя');
        check(!isset($request['sender']['last_name']) && !isset($request['sender']['patronymic']));
    }
    check($request['receiver']['name'] === 'ООО "Получатель"' && !isset($request['receiver']['company']));
    check($request['receiver']['requisites']['inn'] === '7700');
    check(!isset($request['delivery']['simplified_issuance']));

    $savedShipping = [];
    $responses = [$create, $notReady, $notReady];
    $requests = [];
    $result = $object->params_delivery_init(json_encode($data));
    check(!$result->hasErrors() && $savedShipping['pending_confirmation']);
    check($requests[0]['receiver']['name'] === 'ООО "Получатель"');
    check($savedShipping['answer']['order']['id'] === 'PEK-ID');

    $savedShipping = [];
    $responses = [$create, $rejected];
    $result = $object->params_delivery_init(json_encode($data));
    check($result->hasErrors() && $result->errors === ['Ошибка ПЭК']);
    check(!isset($savedShipping['answer'], $savedShipping['pending_confirmation']));

    echo "OK: PEK form defaults, create payload, confirmation, pending and rejection\n";
}
