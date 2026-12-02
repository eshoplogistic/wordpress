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
$data = array_fill_keys(['order_id','comment','receiver-name','receiver-phone','receiver-email','sender-name','sender-phone','sender-email','sender-terminal','receiver-region','receiver-city','receiver-street','receiver-house','receiver-room','esl-unload-price'], '');
$data += ['delivery_id'=>'sdek','pick_up'=>'0','delivery_type'=>'door','payment_type'=>'already_paid','products'=>[
 ['product_id'=>'a','name'=>'A','quantity'=>2,'price'=>100,'weight'=>500,'width'=>100,'length'=>200,'height'=>300],
 ['product_id'=>'b','name'=>'B','quantity'=>3,'price'=>200,'weight'=>1000,'width'=>200,'length'=>100,'height'=>400],
]];
function check($condition) { if (!$condition) throw new RuntimeException('Assertion failed'); }
$fields = new eshoplogistic\WCEshopLogistic\Classes\Shipping\ExportFileds();
foreach (['dpd'] as $carrier) {
 $data['delivery_id']=$carrier;
 $data['merge_places_present']=1;
 $data['order']['combine_places']=['apply'=>1,'dimensions'=>'50*60*70'];
 $data['combine_places_send_items']=1;
 $r=$method->invoke($object,$data);
 check(count($r['places'])===2 && $r['places'][0]['dimensions']==='20*10*30');
 check($r['order']['combine_places']===['apply'=>true,'weight'=>4.0,'dimensions'=>'50*60*70']);
 unset($data['combine_places_send_items']);
 $r=$method->invoke($object,$data);
 check(count($r['places'])===1 && $r['places'][0]['count']===1 && $r['places'][0]['price']==800 && $r['places'][0]['weight']==4);
 check($r['places'][0]['dimensions']==='50*60*70' && !isset($r['order']['combine_places']));
 // Снятая в форме галка должна переопределять включённые настройки службы.
 $options['wc_esl_shipping_export_form']=['merge-in-one-'.$carrier=>'on','combine-places-send-items-'.$carrier=>'on'];
 unset($data['order']['combine_places']['apply']);
 $r=$method->invoke($object,$data);
 check(count($r['places'])===2 && !isset($r['order']['combine_places']));
 $data['order']['combine_places']=['apply'=>1,'dimensions'=>''];
 $data['combine_places_send_items']=1;
 $r=$method->invoke($object,$data);
 check($r['order']['combine_places']===['apply'=>true,'weight'=>4.0,'dimensions'=>'20*20*40']);
 // Старые раздельные настройки переводятся из мм в сантиметры, в порядке Д*Ш*В.
 $options['wc_esl_shipping_export_form'] += ['default-stt-width-'.$carrier=>500,'default-stt-length-'.$carrier=>600,'default-stt-height-'.$carrier=>700];
 check($fields->combinedPlaceDimensions($carrier,$options['wc_esl_shipping_export_form'])==='60*50*70');
 unset($data['merge_places_present'],$data['order'],$data['combine_places_send_items']);
 $r=$method->invoke($object,$data);
 check($r['order']['combine_places']['dimensions']==='60*50*70');
 $options['wc_esl_shipping_export_form']['default-stt-dimensions-'.$carrier]='80*90*100';
 $r=$method->invoke($object,$data);
 check($r['order']['combine_places']['dimensions']==='80*90*100');
 // Явно очищенное новое поле не должно восстанавливать старые значения.
 $options['wc_esl_shipping_export_form']['default-stt-dimensions-'.$carrier]='';
 check($fields->combinedPlaceDimensions($carrier,$options['wc_esl_shipping_export_form'])==='');
}
// Для служб из МС включение объединения не должно менять ни одно поле товара.
foreach (['sdek', 'delline', 'yandex'] as $carrier) {
 $options['wc_esl_shipping_export_form'] = ['merge-in-one-'.$carrier=>'on','default-stt-dimensions-'.$carrier=>'60*50*70'];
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
echo "OK: MS parity for SDEK/Delline/Yandex; DPD regression; legacy dimensions and units\n";
