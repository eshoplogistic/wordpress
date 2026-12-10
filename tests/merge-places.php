<?php
// Standalone regression check: php tests/merge-places.php (no WordPress or external requests).
if (PHP_SAPI !== 'cli' || defined('ABSPATH')) exit;
define('ABSPATH', '/tmp/');
define('WC_ESL_FAKE_EXPORT', false);
$options = ['woocommerce_weight_unit'=>'g', 'wc_esl_shipping_dimension_measurement'=>'mm'];
function get_option($key, $default = null) { global $options; return $options[$key] ?? $default; }
function apply_filters($name, $value, ...$args) { return $value; }
require dirname(__DIR__) . '/autoload.php';
// Проверяем также путь, на котором ранее потерянный импорт вызывал Fatal error.
class WP_List_Table {}
function __($text, $domain) { return $text; }
$table = (new ReflectionClass(eshoplogistic\WCEshopLogistic\Classes\Table::class))->newInstanceWithoutConstructor();
$columns = $table->get_columns();
if ($columns['weight'] !== 'Вес, г' || $columns['width'] !== 'Ширина, мм') {
    throw new RuntimeException('Unexpected table units');
}

$method = new ReflectionMethod(eshoplogistic\WCEshopLogistic\Modules\UnloadingOrder::class, 'defaultFieldApiCreate');
$object = new eshoplogistic\WCEshopLogistic\Modules\UnloadingOrder();
$data = array_fill_keys(['order_id','comment','receiver-name','receiver-phone','receiver-email','sender-name','sender-phone','sender-email','sender-terminal','sender-region','sender-city','sender-street','sender-house','sender-room','receiver-region','receiver-city','receiver-street','receiver-house','receiver-room','esl-unload-price'], '');
$data += ['delivery_id'=>'sdek','pick_up'=>'0','delivery_type'=>'door','payment_type'=>'already_paid','products'=>[
 ['product_id'=>'a','name'=>'A','quantity'=>2,'price'=>100,'weight'=>500,'width'=>100,'length'=>200,'height'=>300],
 ['product_id'=>'b','name'=>'B','quantity'=>3,'price'=>200,'weight'=>1000,'width'=>200,'length'=>100,'height'=>400],
]];
function check($condition) { if (!$condition) throw new RuntimeException('Assertion failed'); }
$fields = new eshoplogistic\WCEshopLogistic\Classes\Shipping\ExportFileds();
// Для всех ТК объединение сохраняет состав, как в МС; старый флаг страховки игнорируется.
foreach ($fields->carriersWithOneDelivery() as $carrier) {
 $options['wc_esl_shipping_export_form'] = ['merge-in-one-'.$carrier=>'on','default-stt-dimensions-'.$carrier=>'60*50*70','combine-places-send-items-'.$carrier=>'on'];
 $data['delivery_id']=$carrier;
 $data['merge_places_present']=1;
 $data['order']=['combine_places'=>[]];
 unset($data['combine_places_send_items']);
 $plain=$method->invoke($object,$data);
 check(!isset($plain['order']['combine_places']));
 foreach ([0,1] as $sendItems) {
  $data['combine_places_send_items']=$sendItems;
  $data['order']['combine_places']=['apply'=>1,'dimensions'=>'15*25*35'];
  $merged=$method->invoke($object,$data);
  check($merged['places']===$plain['places']);
  check($merged['order']['combine_places']===['apply'=>1,'dimensions'=>'15*25*35']);
  check($merged['places'][0]['count']===2 && $merged['places'][1]['count']===3);
 }
 // Явно пустое поле не подменяется расчётом максимальных габаритов или настройками.
 $data['order']['combine_places']['dimensions']='';
 $merged=$method->invoke($object,$data);
 check($merged['order']['combine_places']['dimensions']==='');
 check($merged['places']===$plain['places']);
 // Вызов без формы использует настройки, но также сохраняет все товары.
 unset($data['merge_places_present'],$data['order'],$data['combine_places_send_items']);
 $merged=$method->invoke($object,$data);
 check($merged['order']['combine_places']===['apply'=>1,'dimensions'=>'60*50*70']);
 check($merged['places']===$plain['places']);
}
// Магнит Пост: старые настройки доступны в общем блоке, вес передаётся в кг.
$data['delivery_id'] = 'magnit';
$options['wc_esl_shipping_export_form'] = [
    'default-stt-dimensions-magnit' => '',
    'combine-places-apply-magnit' => 'on',
    'combine-places-dimensions-magnit' => '20*30*40',
    'combine-places-weight-magnit' => '4.25',
];
$magnitSettings = $fields->settingsExportForOneDelivery('magnit')['export_stt_one_delivery'];
check($magnitSettings['merge_in_one||checkbox||Объединить все грузовые места в одно по умолчанию'] === 'checked');
check($magnitSettings['dimensions||text||Габариты итогового грузового места (Д*Ш*В), см'] === '20*30*40');
check($magnitSettings['weight||text||Вес итогового грузового места в кг'] === '4.25');
check(!isset($fields->exportFields('magnit')['order[combine_places]']));
$saved = $method->invoke($object, $data);
check($saved['order']['combine_places'] === ['apply' => 1, 'dimensions' => '20*30*40', 'weight' => '4.25']);
check($saved['places'] === $plain['places']);

$data['merge_places_present'] = '1';
$data['order']['combine_places'] = ['apply' => 1, 'dimensions' => '15*25*35', 'weight' => '5.5'];
$edited = $method->invoke($object, $data);
check($edited['order']['combine_places'] === $data['order']['combine_places']);
unset($data['order']['combine_places']['weight']);
$olderForm = $method->invoke($object, $data);
check($olderForm['order']['combine_places']['weight'] === '4.25');
$data['order']['combine_places']['weight'] = '';
$withoutWeight = $method->invoke($object, $data);
check(!isset($withoutWeight['order']['combine_places']['weight']));
$data['order']['combine_places'] = ['dimensions' => '15*25*35', 'weight' => '5.5'];
$disabled = $method->invoke($object, $data);
check(!isset($disabled['order']['combine_places']));

check($fields->combinedPlaceDimensions('sdek',['default-stt-width-sdek'=>500])==='');
// Разные длина и ширина: Д*Ш*В, см. Место без ID не исчезает.
$options['wc_esl_shipping_export_form']=[];
$data['delivery_id']='sdek';
$data['merge_places_present']=1;
$data['order']=['combine_places'=>[]];
$data['products'][0]['product_id']='';
$r=$method->invoke($object,$data);
check(count($r['places'])===2);
check(strpos($r['places'][0]['article'],'esl_')===0);
check($r['places'][0]['dimensions']==='20*10*30');
check($r['places'][0]['count']===2 && $r['places'][0]['price']===100);
echo "OK: full order contents preserved for all carriers; legacy insurance flag ignored\n";
