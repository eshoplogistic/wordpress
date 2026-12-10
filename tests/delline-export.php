<?php
// Standalone: php tests/delline-export.php. The WordPress HTTP call is stubbed.
require __DIR__ . '/merge-places.php';

use eshoplogistic\WCEshopLogistic\Api\EshopLogisticApi;
use eshoplogistic\WCEshopLogistic\Classes\Shipping\ExportFileds;
use eshoplogistic\WCEshopLogistic\Http\WpHttpClient;

define('WC_ESL_PREFIX', 'wc_esl_');
function get_transient($key) {
    return [12 => ['name' => 'ООО', 'services' => ['delline' => 'uid']]];
}
function is_wp_error($response) { return false; }
function wp_remote_post($url, $args) {
    check(str_ends_with($url, '/service/counterparties'));
    check($args['body']['service'] === 'delline' && $args['body']['mode'] === 'counterparties');
    return ['body' => '{"http_status":200,"data":[{"uid":"account-uid","name":"ООО «Отправитель»"}]}'];
}
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value) { return esc_html($value); }
function selected($value, $expected, $echo = true) { return $value === $expected ? 'selected="selected"' : ''; }

$options['wc_esl_shipping_api_key'] = 'test-key';
$options['wc_esl_shipping_export_form'] = [
    'sender-uid-delline' => 'account-uid',
    'sender-counter-delline' => 'obsolete-id',
    'sender-company-delline' => 'Наименование для накладной',
    'sender-counteragent-name-delline' => 'Отправитель',
    'sender-counteragent-inn-delline' => '7700000000',
    'sender-name' => 'Иван',
    'sender-phone' => '80000000000',
    'receiver-legal-delline' => '3',
    'receiver-type-delline' => '12',
    'order-comment-delline' => "Строка 1\nСтрока 2",
    'order-payer-delline' => 'third',
];
$api = new EshopLogisticApi(new WpHttpClient());
check($api->apiServiceCounterparties('delline', 'counterparties')->data()[0]['uid'] === 'account-uid');

$form = $fields->exportFields('delline');
$organization = $form['sender[counteragent]'];
check($organization['form||select||ОПФ организации'][ExportFileds::DELLINE_DEFAULT_SENDER_FORM]['selected']);
check($organization['inn||text||ИНН организации'] === '7700000000');
check($organization['contact||text||Имя контактного лица'] === 'Иван');
check($form['receiver']['legal||select||Тип получателя'][1]['selected']);
check($form['receiver[identity]']['type||select||ОПФ получателя'][0]['selected']);
check(isset($form['receiver[identity]']['document_type||select||Тип документа']['drivingLicence']));
check($form['order']['payer||select||Плательщик за доставку']['third']['selected']);
$settings = $fields->renderTabFields('delline');
check(!str_contains($settings, 'receiver-legal-delline') && !str_contains($settings, 'receiver-type-delline'));
$wc_esl_typeMethod = ['name' => 'delline'];
$wc_esl_sectionFields = array_intersect_key($form, array_flip(['receiver', 'receiver[identity]', 'receiver[requisites]']));
ob_start();
require dirname(__DIR__) . '/views/unloading-fields.php';
$receiverHtml = ob_get_clean();
check(str_contains($receiverHtml, 'name="receiver[identity][document_type]"'));
check(str_contains($receiverHtml, 'name="receiver[requisites][inn]" type="text"'));
check(substr_count($receiverHtml, ' disabled>') === 2);

$data['delivery_id'] = 'delline';
unset($data['comment']);
$data['order'] = ['payer' => 'third'];
$data['sender'] = [
    'counterparty' => 'obsolete-id',
    'requester' => 'obsolete-requester',
    'counteragent' => ['contact' => 'Анна', 'phone' => '80000000001'],
];
$data['receiver'] = [
    'legal' => '1',
    'identity' => ['type' => '12', 'document_type' => 'passport', 'passport_series' => '0012', 'passport_number' => '003456'],
    'requisites' => ['inn' => '7700000001'],
];
$request = $method->invoke($object, $data);
check($request['sender']['requester'] === 'account-uid' && !isset($request['sender']['counterparty']));
check($request['sender']['company'] === 'Наименование для накладной');
check($request['sender']['counteragent'] === [
    'form' => ExportFileds::DELLINE_DEFAULT_SENDER_FORM,
    'name' => 'Отправитель',
    'inn' => '7700000000',
    'contact' => 'Анна',
    'phone' => '80000000001',
]);
check($request['third']['contact'] === 'Иван');
check($request['order']['comment'] === "Строка 1\nСтрока 2");
check($request['receiver']['identity'] === [
    'type' => '1', 'document_type' => 'passport', 'passport_series' => '0012', 'passport_number' => '003456',
]);
check(!isset($request['receiver']['requisites']));

$data['comment'] = '';
$data['order']['payer'] = 'sender';
foreach (['2' => '2', '3' => '12'] as $legal => $identityType) {
    $data['receiver']['legal'] = (string) $legal;
    $request = $method->invoke($object, $data);
    check($request['receiver']['identity'] === ['type' => $identityType]);
    check($request['receiver']['requisites'] === ['inn' => '7700000001']);
    check($request['order']['comment'] === '' && !isset($request['third']));
}

$options['wc_esl_shipping_export_form'] = ['sender-counter-delline' => 'obsolete-id'];
unset($data['sender']);
$request = $method->invoke($object, $data);
check(!isset($request['sender']['requester'], $request['sender']['counterparty'], $request['sender']['counteragent']));
echo "OK: Delline requester, defaults, and recipient-specific API fields\n";
