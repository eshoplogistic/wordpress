<?php
// Standalone: php tests/fivepost-payment.php. No API requests.
require __DIR__ . '/merge-places.php';
$options['wc_esl_shipping_export_form'] = [];
$data['delivery_id'] = 'fivepost';
$data['pick_up'] = '1';
foreach (['sender-region', 'sender-city', 'sender-street', 'sender-house', 'sender-room'] as $key) $data[$key] = 'test';
$data['esl-unload-price'] = '446';
$data['payment_type'] = 'already_paid';
$data['delivery'] = ['take_payment' => 'on', 'delivery-custom-cost' => '446'];
$r = $method->invoke($object, $data);
check($r['delivery']['payment'] === 'already_paid');
check($r['delivery']['cost'] === '446');
check($r['delivery']['take_payment'] === '1');
check(!isset($r['delivery']['delivery-custom-cost']));
check(strpos(json_encode($r), '"take_payment":"1"') !== false);
$data['delivery'] = [];
$r = $method->invoke($object, $data);
check(!isset($r['delivery']['take_payment']));
check($r['delivery']['payment'] === 'already_paid');
$data['payment_type'] = 'cash_on_receipt';
$r = $method->invoke($object, $data);
check($r['delivery']['payment'] === 'cash_on_receipt');
check($r['delivery']['cost'] === '446');
check(!isset($r['delivery']['take_payment']));
echo "OK: 5Post delivery-only payment matches MS checkbox serialization; prepaid and COD preserved\n";
