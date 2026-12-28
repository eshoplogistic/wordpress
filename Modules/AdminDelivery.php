<?php
namespace eshoplogistic\WCEshopLogistic\Modules;

use eshoplogistic\WCEshopLogistic\Contracts\ModuleInterface;
use eshoplogistic\WCEshopLogistic\DB\OptionsRepository;
use eshoplogistic\WCEshopLogistic\Helpers\SenderCities;
use eshoplogistic\WCEshopLogistic\Http\Controllers\WidgetController;
use eshoplogistic\WCEshopLogistic\Models\OfferData;

if (!defined('ABSPATH')) exit;

/** Интеграция виджета с конкретным заказом без использования корзины и сессии покупателя. */
class AdminDelivery implements ModuleInterface
{
    public function init()
    {
        add_action('add_meta_boxes', [$this, 'boxes']);
        foreach (['begin', 'proxy', 'save'] as $action) {
            add_action('wp_ajax_wc_esl_admin_delivery_' . $action, [$this, $action]);
        }
    }

    private function options($name)
    {
        return (new OptionsRepository())->getOption('wc_esl_shipping_' . $name);
    }

    private function key()
    {
        return $this->options('api_key_wcart') ?: $this->options('widget_key');
    }

    public function boxes()
    {
        foreach (['shop_order', 'woocommerce_page_wc-orders'] as $screen) {
            add_meta_box('wc-esl-admin-delivery', 'Перерасчёт доставки eShopLogistic', [$this, 'render'], $screen, 'side');
        }
    }

    private function data($item)
    {
        $data = $item->get_meta('esl_shipping_methods', true);
        return is_array($data) ? $data : (json_decode((string) $data, true) ?: []);
    }

    private function shipping($order)
    {
        $items = $order->get_items('shipping');
        if (count($items) !== 1) throw new \RuntimeException('Перерасчёт доступен для заказа с одной строкой доставки.');
        $item = reset($items);
        if (strpos($item->get_method_id(), WC_ESL_PREFIX) !== 0) throw new \RuntimeException('В заказе должна быть выбрана доставка eShopLogistic.');
        return $item;
    }

    private function check($order)
    {
        if (!$order || !current_user_can('edit_shop_order', $order->get_id())) throw new \RuntimeException('Нет доступа к заказу.');
        foreach ($order->get_items('shipping') as $item) {
            $data = $this->data($item);
            if (!empty($data['answer']['order']['id']) || !empty($data['pending_confirmation']) || !empty($data['tracking'])) {
                throw new \RuntimeException('Заказ уже выгружен в транспортную компанию. Перерасчёт недоступен.');
            }
        }
        $this->shipping($order);
        if (!$this->key()) throw new \RuntimeException('Укажите ключ виджета корзины в настройках eShopLogistic.');
    }

    public function render($object)
    {
        $order = $object instanceof \WC_Order ? $object : wc_get_order($object->ID);
        try {
            $this->check($order);
        } catch (\RuntimeException $e) {
            echo '<p>' . esc_html($e->getMessage()) . '</p>';
            return;
        }
        wp_enqueue_style('wc-esl-admin-delivery', WC_ESL_PLUGIN_URL . 'assets/css/admin-delivery.css', [], filemtime(WC_ESL_PLUGIN_DIR . 'assets/css/admin-delivery.css'));
        wp_enqueue_script('wc-esl-admin-delivery', WC_ESL_PLUGIN_URL . 'assets/js/admin-delivery.js', [], filemtime(WC_ESL_PLUGIN_DIR . 'assets/js/admin-delivery.js'), true);
        wp_localize_script('wc-esl-admin-delivery', 'wcEslAdminDelivery', [
            'url' => admin_url('admin-ajax.php'), 'order' => $order->get_id(),
            'nonce' => wp_create_nonce('wc-esl-admin-delivery-' . $order->get_id()),
        ]);
        echo '<p>Сначала сохраните изменения товаров и адреса заказа.</p><button type="button" class="button" id="wc-esl-recalculate">Изменить доставку</button><p id="wc-esl-delivery-error" role="alert"></p>';
    }
    
    private function requestOrder()
    {
        $id = isset($_REQUEST['order']) ? absint($_REQUEST['order']) : 0;
        check_ajax_referer('wc-esl-admin-delivery-' . $id, 'nonce');
        $order = wc_get_order($id);
        $this->check($order);
        return $order;
    }

    private function offers($order)
    {
        $offers = [];
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if (!$product) throw new \RuntimeException('Товар удалён из каталога. Восстановите его перед расчётом.');
            if ($product->is_virtual() || $item->get_quantity() <= 0) continue;
            $offer = new OfferData(['data' => $product, 'product_id' => $item->get_product_id(), 'variation_id' => $item->get_variation_id(), 'quantity' => $item->get_quantity(), 'line_total' => $item->get_total()]);
            $offers[] = ['article' => $offer->getArticle(), 'name' => $item->get_name(), 'count' => $offer->getQuantity(), 'price' => $offer->getPriceProductLineTotal(), 'weight' => $offer->getWeight(), 'dimensions' => $offer->getDimensions()];
        }
        if (!$offers) throw new \RuntimeException('В заказе нет товаров для доставки.');
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy hook name retained for backward compatibility.
        return apply_filters('esl_offers_filter', $offers);
    }

    private function fingerprint($order)
    {
        return md5(wp_json_encode([$this->offers($order), $order->get_address('shipping'), $order->get_address('billing'), $order->get_payment_method(), $order->get_currency(), $this->shipping($order)->get_data()]));
    }

    private function context($order)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in requestOrder(), called before context()
        $token = sanitize_key($_REQUEST['token'] ?? '');
        $context = get_transient('wc_esl_admin_' . $token);
        if (!$context) {
            throw new \RuntimeException('Срок действия расчёта истёк. Нажмите «Начать новый расчёт» и выберите доставку заново.');
        }
        if ($context['user'] !== get_current_user_id() || $context['order'] !== $order->get_id() || $context['fingerprint'] !== $this->fingerprint($order)) {
            throw new \RuntimeException('Заказ изменился. Нажмите «Начать новый расчёт» и выберите доставку заново.');
        }
        return [$token, $context];
    }

    public function begin()
    {
        try {
            $order = $this->requestOrder();
            if ($order->get_currency() !== get_woocommerce_currency()) throw new \RuntimeException('Валюта заказа отличается от валюты магазина.');
            $token = strtolower(wp_generate_password(32, false, false));
            $payments = $this->options('payment_methods') ?: [];
            $payment = 'card';
            foreach ($payments as $gateway => $type) {
                if ($order->get_payment_method() !== '' && strpos((string) $gateway, $order->get_payment_method()) !== false) $payment = $type;
            }
            $data = $this->data($this->shipping($order));
            $context = ['user' => get_current_user_id(), 'order' => $order->get_id(), 'fingerprint' => $this->fingerprint($order), 'offers' => $this->offers($order), 'payment' => $payment];
            set_transient('wc_esl_admin_' . $token, $context, HOUR_IN_SECONDS);
            wp_send_json_success(['token' => $token, 'key' => $this->key(), 'offers' => $context['offers'], 'payment' => $payment, 'address' => strpos($order->get_shipping_address_1(), 'Пункт выдачи:') === 0 ? '' : $order->get_shipping_address_1(), 'city' => $order->get_shipping_city() ?: $order->get_billing_city(), 'country' => $order->get_shipping_country() ?: $order->get_billing_country(), 'senders' => SenderCities::getOptions(), 'from' => $data['sender_fias'] ?? '']);
        } catch (\Exception $e) { wp_send_json_error($e->getMessage()); }
    }

    public function proxy()
    {
        try {
            $order = $this->requestOrder();
            [$token, $context] = $this->context($order);
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in requestOrder() above
            $method = sanitize_text_field(wp_unslash($_POST['method'] ?? ''));
            if (!in_array($method, ['widget/client', 'widget/calculation', 'widget/search', 'widget/geo', 'widget/terminals', 'widget/distance'], true)) throw new \RuntimeException('Недопустимый метод виджета.');
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in requestOrder() above
            $params = map_deep(wp_unslash($_POST), 'sanitize_text_field');
            foreach (['action', 'order', 'nonce', 'token', 'method'] as $name) unset($params[$name]);
            $requestKey = (string) ($params['key'] ?? '');
            $params['key'] = explode(':', $requestKey)[0] === $this->key() ? $requestKey : $this->key();
            if (!empty($params['from']) && !SenderCities::getByFias($params['from'])) throw new \RuntimeException('Город отправления недоступен.');
            if ($method === 'widget/calculation') {
                // ApiQuery ожидает JSON с экранированием через wp_slash, как в POST-запросах витрины.
                $params['offers'] = wp_slash(wp_json_encode($context['offers']));
                $params['payment'] = $context['payment'];
            }
            $result = (new WidgetController())->ApiQuery($method, $params, '', false);
            if ($method === 'widget/calculation' && is_array($result) && ($result['http_status'] ?? 0) == 200) {
                set_transient($this->calculationKey($token, $params['service'] ?? '', $params['to'] ?? '', $params['from'] ?? ''), ['result' => $result, 'to' => $params['to'] ?? '', 'from' => $params['from'] ?? ''], HOUR_IN_SECONDS);
            }
            wp_send_json($result ?: []);
        } catch (\Exception $e) { wp_send_json_error($e->getMessage(), 400); }
    }

    private function calculationKey($token, $service, $to, $from)
    {
        return 'wc_esl_ad_calc_' . md5(wp_json_encode([$token, $service, $to, $from]));
    }

    public function save()
    {
        try {
            $order = $this->requestOrder();
            [$token, $context] = $this->context($order);
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in requestOrder() above; decoded fields validated and sanitized below (map_deep sanitize_text_field)
            $selection = json_decode(wp_unslash($_POST['selection'] ?? ''), true);
            if (!is_array($selection)) throw new \RuntimeException('Не выбрана доставка.');
            foreach ($selection as $field => $value) {
                if ($field === 'terminal') {
                    if (!is_array($value)) throw new \RuntimeException('Неверные данные пункта выдачи.');
                } elseif (!is_scalar($value)) {
                    throw new \RuntimeException('Неверные данные доставки.');
                }
            }
            $selection = map_deep($selection, 'sanitize_text_field');
            $service = $selection['service'] ?? '';
            $mode = $selection['mode'] ?? '';
            $calculation = get_transient($this->calculationKey($token, $service, $selection['fias'] ?? '', $selection['from'] ?? ''));
            if (!$calculation || !in_array($mode, ['door', 'terminal'], true) || $calculation['to'] !== ($selection['fias'] ?? '') || $calculation['from'] !== ($selection['from'] ?? '')) throw new \RuntimeException('Повторите выбор доставки для выбранного города.');
            $result = $calculation['result'];
            $candidates = $result['data']['tariffs'][$mode] ?? [];
            $candidates[] = $result['data'][$mode] ?? [];
            if ($mode === 'terminal') {
                foreach ($result['data']['terminals'] ?? [] as $terminal) {
                    if ((string) ($terminal['code'] ?? '') === (string) ($selection['terminal']['code'] ?? '')) {
                        $candidate = array_merge($result['data']['terminal'] ?? [], $terminal);
                        $candidates[] = $candidate;
                    }
                }
            }
            $chosen = null;
            foreach ($candidates as $candidate) {
                if (isset($candidate['price']['value']) && (string) ($candidate['tariff']['code'] ?? '') === (string) ($selection['tariff'] ?? '') && abs((float) $candidate['price']['value'] - (float) ($selection['price'] ?? -1)) < 0.001) $chosen = $candidate;
            }
            if (!$chosen || !is_numeric($chosen['price']['value']) || (float) $chosen['price']['value'] < 0) throw new \RuntimeException('Тариф устарел. Повторите расчёт.');
            if ($mode === 'terminal' && (empty($selection['terminal']['code']) || empty($selection['terminal']['address']))) throw new \RuntimeException('Выберите пункт выдачи.');
            $item = $this->shipping($order);
            $old = $item->get_method_title() . ': ' . $item->get_total();
            $cost = $this->options('plugin_enable_price_shipping') ? (float) $chosen['price']['value'] : 0;
            $data = ['admin_recalculated' => true, 'sender_fias' => $calculation['from'], 'debug' => $result['debug'] ?? [], 'data' => array_intersect_key($result['data'], array_flip(['terminal', 'door', 'tariffs'])), 'selected_tariff' => ['code' => $chosen['tariff']['code'] ?? '', 'name' => $chosen['tariff']['name'] ?? '', 'mode' => $mode, 'service' => $service]];
            $data['data'][$mode] = $chosen;
            if ($mode === 'terminal') {
                $data['selected_terminal'] = [
                    'code' => trim((string) $selection['terminal']['code']),
                    'address' => trim((string) $selection['terminal']['address']),
                ];
            }
            $time = trim(($chosen['time']['value'] ?? '') . ' ' . ($chosen['time']['unit'] ?? ''));
            $title = (($selection['name'] ?? '') ?: $service) . ($mode === 'terminal' ? ' - пункт выдачи заказа' : ' - курьер');
            $methodId = WC_ESL_PREFIX . ($this->options('frame_enable') ? 'frame_mixed' : $service . '_' . $mode);
            if ($item->get_method_id() !== $methodId) $item->set_instance_id(0);
            if ($time !== '') $title .= '. Срок доставки - ' . $time;
            if (!$this->options('plugin_enable_price_shipping')) $title .= ' - ' . $chosen['price']['value'] . ' ' . $order->get_currency();
            $item->set_method_id($methodId);
            $item->set_method_title($title);
            $item->set_total($cost);
            $item->set_taxes([]);
            $item->update_meta_data('esl_shipping_methods', wp_json_encode($data, JSON_UNESCAPED_UNICODE));
            $item->delete_meta_data('Пункт выдачи');
            $item->delete_meta_data('Срок доставки');
            if ($time !== '') $item->update_meta_data('Срок доставки', $time);
            if ($mode === 'terminal') {
                $terminal = $selection['terminal'];
                $item->update_meta_data('Пункт выдачи', $terminal['address'] . ', Код пункта: ' . $terminal['code']);
                $order->set_shipping_address_1('Пункт выдачи: ' . $terminal['address'] . ', Код пункта: ' . $terminal['code']);
            } else {
                $address = trim($selection['address'] ?? '');
                if ($address === '' || strpos($address, 'Пункт выдачи:') === 0) throw new \RuntimeException('Укажите адрес курьерской доставки.');
                $order->set_shipping_address_1($address);
            }
            $order->set_shipping_city($selection['city'] ?? '');
            $order->set_shipping_state($selection['region'] ?? '');
            $order->set_shipping_postcode($selection['postcode'] ?? '');
            $order->set_shipping_country($selection['country'] ?? 'RU');
            $order->set_shipping_address_2('');
            $item->save();
            $order->calculate_taxes();
            $order->calculate_totals(false);
            $order->save();
            $order->add_order_note('Доставка изменена менеджером: ' . $old . ' → ' . $title . ': ' . $cost . ' ' . $order->get_currency() . '.');
            delete_transient('wc_esl_admin_' . $token);
            wp_send_json_success();
        } catch (\Exception $e) { wp_send_json_error($e->getMessage()); }
    }
}
