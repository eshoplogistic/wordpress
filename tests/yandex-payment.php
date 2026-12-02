<?php
// Standalone: php tests/yandex-payment.php. No API requests.
require __DIR__ . '/merge-places.php';
$options['wc_esl_shipping_export_form'] = [];
$data['delivery_id'] = 'yandex';
$data['pick_up'] = '0';
$data['esl-unload-price'] = '563';
$data['payment_type'] = 'already_paid';
$data['delivery'] = ['take_payment' => 'on', 'delivery-custom-cost' => '500'];
$r = $method->invoke($object, $data);
check($r['delivery']['payment'] === 'already_paid');
check($r['delivery']['cost'] === '500');
check($r['delivery']['take_payment'] === '1');
check(!isset($r['delivery']['delivery-custom-cost']));
check($r['places'][0]['price'] === $data['products'][0]['price']);
check(strpos(json_encode($r), '"take_payment":"1"') !== false);
$data['delivery'] = [];
$r = $method->invoke($object, $data);
check($r['delivery']['payment'] === 'already_paid');
check($r['delivery']['cost'] === '563');
check(!isset($r['delivery']['take_payment']));
$data['payment_type'] = 'cash_on_receipt';
// Даже устаревшая или вручную отправленная галка не меняет оплату при получении.
$data['delivery'] = ['take_payment' => 'on', 'delivery-custom-cost' => '500'];
$r = $method->invoke($object, $data);
check($r['delivery']['payment'] === 'cash_on_receipt');
check($r['delivery']['cost'] === '563');
check(!isset($r['delivery']['take_payment']));
echo "OK: Yandex prepaid goods + delivery 500 use MS flag type; prepaid and COD preserved\n";
