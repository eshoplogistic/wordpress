<?php
/** Запуск: wp eval-file wp-content/plugins/eshoplogisticru/tests/export-fields-api-errors.php */
if (!defined('ABSPATH') || !defined('WP_CLI')) exit;

use eshoplogistic\WCEshopLogistic\Classes\Shipping\ExportFileds;

// Подменяем ответы API, не создавая заказы и не обращаясь к внешнему сервису.
$scenario = 'network';
$requests = 0;
$mock = static function () use (&$scenario, &$requests) {
    ++$requests;
    if ($scenario === 'network') return new WP_Error('http_request_failed', 'Тестовый таймаут API');
    $body = $scenario === 'api'
        ? ['http_status' => 500, 'errors' => ['Тестовая ошибка API']]
        : ['http_status' => 200, 'data' => ['136' => 'Тариф из справочника']];
    return ['headers' => [], 'response' => ['code' => 200, 'message' => 'OK'], 'body' => wp_json_encode($body)];
};
add_filter('pre_http_request', $mock);
$order = new WC_Order();
$fields = new ExportFileds();
try {
    foreach (['network', 'api', 'success'] as $scenario) {
        foreach (['sdek', 'postrf', 'dpd'] as $service) {
            foreach (['door', 'terminal'] as $mode) {
                $saved = ['selected_tariff' => ['code' => '136', 'name' => 'Сохранённый тариф', 'mode' => $mode, 'service' => $service]];
                $result = $fields->exportFields($service, $saved, $order, $mode);
                $delivery = $result['delivery'] ?? [];
                $expectedLabel = $service === 'dpd' && $scenario === 'success' ? 'Тариф из справочника' : 'Сохранённый тариф';
                if (($delivery['tariff||dnone'] ?? '') !== '136' || ($delivery['tariffView||text||Тариф'] ?? '') !== $expectedLabel) {
                    throw new RuntimeException('Неверный код или название тарифа: ' . $scenario . ', ' . $service . ', ' . $mode);
                }
                // Старые заказы без сохранённых данных также должны открываться при сбое API.
                $result = $fields->exportFields($service, [], $order, $mode);
                if (!is_array($result)) throw new RuntimeException('Не сформирована форма выгрузки.');
            }
        }
    }
    if ($requests !== 36) throw new RuntimeException('Проверены не все запросы справочника тарифов.');
    WP_CLI::success('Проверены 36 сценариев: сетевой сбой, ошибка API и успешный ответ для СДЭК, Почты России и DPD; сохранённые тарифы не теряются.');
} finally {
    remove_filter('pre_http_request', $mock);
}
