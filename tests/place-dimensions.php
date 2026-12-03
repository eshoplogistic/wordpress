<?php
// Run: php tests/place-dimensions.php
require __DIR__ . '/merge-places.php';
use eshoplogistic\WCEshopLogistic\Helpers\PlaceDimensions;

foreach (['', '5*5*5', '20*30*30', '5.5*10*15', '0.1*0.25*10', '001*02*3'] as $value) {
    check(PlaceDimensions::validate($value) === $value);
}
foreach (['abc', '5*5', '5*5*5*5', '0*5*5', '0.00*5*5', '-1*5*5', '5,5*10*15', '5x5x5', '5*5*5cm', "5*5*5\n", ' 5*5*5', '1e2*5*5', [], 123] as $value) {
    try {
        PlaceDimensions::validate($value);
        throw new RuntimeException('Invalid dimensions accepted');
    } catch (InvalidArgumentException $expected) {}
}
// Некорректные данные формы и ранее сохранённых настроек не попадут в запрос API.
$data['order']['combine_places'] = ['apply' => 1, 'dimensions' => '5*0*5'];
try {
    $method->invoke($object, $data);
    throw new RuntimeException('Invalid form dimensions accepted');
} catch (InvalidArgumentException $expected) {}
unset($data['merge_places_present'], $data['order']);
$options['wc_esl_shipping_export_form'] = ['merge-in-one-sdek' => 'on', 'default-stt-dimensions-sdek' => 'bad'];
try {
    $method->invoke($object, $data);
    throw new RuntimeException('Invalid saved dimensions accepted');
} catch (InvalidArgumentException $expected) {}
check(PlaceDimensions::isSettingsKey('default-stt-dimensions-dpd'));
check(PlaceDimensions::isSettingsKey('combine-places-dimensions-magnit'));
check(!PlaceDimensions::isSettingsKey('sender-company-dpd'));
echo "OK: dimensions format and export validation\n";
