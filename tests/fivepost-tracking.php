<?php
// Standalone: php tests/fivepost-tracking.php. No API requests.
require __DIR__ . '/merge-places.php';
use eshoplogistic\WCEshopLogistic\Modules\UnloadingOrder;
$raw = ['order' => ['id' => 'internal-id', 'track_code' => 'uuid'], 'state' => ['number' => '397461S_2', 'tracking' => 'uuid']];
$normalized = UnloadingOrder::normalizeTracking($raw, 'fivepost');
check(UnloadingOrder::extractTrackCode($normalized) === '397461S_2');
check($normalized['order']['track_code'] === '397461S_2');
check($normalized['order']['id'] === 'internal-id');
check(UnloadingOrder::normalizeTracking($raw, 'sdek') === $raw);
$create = ['order' => ['id' => 'internal-id', 'number' => 'custom_123', 'track_code' => 'uuid']];
check(UnloadingOrder::extractTrackCode(UnloadingOrder::normalizeTracking($create, 'fivepost')) === 'custom_123');
check(UnloadingOrder::normalizeTracking(['order' => ['id' => 'internal-id']], 'fivepost') === ['order' => ['id' => 'internal-id']]);
function wc_update_order_item_meta($id, $key, $value) { $GLOBALS['savedTracking'] = json_decode($value, true); }
$apply = new ReflectionMethod(UnloadingOrder::class, 'applyTrackingResult');
$apply->invoke($object, 1, ['answer' => ['order' => ['id' => 'internal-id', 'track_code' => 'uuid']], 'tracking' => 'uuid'], $raw, 'fivepost');
check($GLOBALS['savedTracking']['tracking'] === '397461S_2');
check($GLOBALS['savedTracking']['answer']['order']['track_code'] === '397461S_2');
check($GLOBALS['savedTracking']['answer']['order']['id'] === 'internal-id');
echo "OK: 5Post public tracking and saved metadata use store number; API ID preserved\n";
