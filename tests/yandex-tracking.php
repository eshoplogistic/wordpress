<?php
// Standalone: php tests/yandex-tracking.php. No API requests.
require __DIR__ . '/fivepost-tracking.php';
use eshoplogistic\WCEshopLogistic\Modules\UnloadingOrder;
$raw = ['order' => ['id' => 'carrier-id', 'track_code' => 'LO-1089574844', 'tracking' => 'https://dostavka.yandex.ru/route/#route-id'], 'state' => ['number' => '121', 'tracking' => 'https://dostavka.yandex.ru/route/#route-id']];
$normalized = UnloadingOrder::normalizeTracking($raw, 'yandex');
check(UnloadingOrder::extractTrackCode($normalized, 'yandex') === '1089574844');
check($normalized['order']['id'] === 'carrier-id');
check($normalized['order']['tracking'] === $raw['order']['tracking']);
$apply->invoke($object, 1, ['answer' => $raw], $raw, 'yandex');
check($GLOBALS['savedTracking']['tracking'] === '1089574844');
check($GLOBALS['savedTracking']['answer']['order']['track_code'] === '1089574844');
unset($raw['order']['track_code']);
check(UnloadingOrder::extractTrackCode(UnloadingOrder::normalizeTracking($raw, 'yandex'), 'yandex') === '');
$raw['state']['tracking'] = '1089574844';
check(UnloadingOrder::extractTrackCode(UnloadingOrder::normalizeTracking($raw, 'yandex'), 'yandex') === '1089574844');
check(UnloadingOrder::normalizeTracking($raw, 'sdek') === $raw);
echo "OK: Yandex uses track code without LO prefix, preserves URL and ID, never substitutes store number\n";

// Точный формат успешного удаления: не превращаем строковый state в массив.
$deleted = ['message' => 'Заказ удалён из системы транспортной компании', 'state' => 'deleted'];
check(UnloadingOrder::normalizeTracking($deleted, 'yandex') === $deleted);
echo "OK: Yandex delete response preserves scalar state without TypeError\n";
