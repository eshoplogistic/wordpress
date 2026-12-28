/**
 * Подсказки для разработчика сайта в консоли браузера (порт модуля Битрикса 4.1.46).
 *
 * Калькулятор доставки (корзинный виджет eShopLogistic) работает внутри темы и шаблона
 * оформления заказа. Если в шаблоне нет нужного блока/поля, ключ виджета не подходит к домену
 * или скрипт виджета заблокирован, раньше калькулятор просто молча не загружался. Теперь в
 * консоль (console.warn, префикс «ESL:») пишется, чего именно не хватает и где это исправить.
 * Каждое сообщение - один раз за загрузку страницы. Покупатель ничего не видит.
 *
 * Скрипт самостоятельный: слушает события виджета на document (фаза перехвата - события
 * eShopLogisticWidgetCart:* не всплывают), смотрит DOM и сетевые запросы к прокси плагина
 * (REST widget-data). Работает и с блочным чекаутом (checkout_frame_block.js), и с
 * классическим [woocommerce_checkout] (checkout_frame_v2.js). Ничего в их работе не меняет.
 */
(function () {
    'use strict';

    if (window.eslDiag) {
        return;
    }

    var shown = {};
    var state = { loaded: false, app: false, requests: 0, lastError: '' };

    function warn(id, text, extra) {
        if (shown[id]) {
            return;
        }
        shown[id] = true;
        try {
            if (extra !== undefined) {
                console.warn('ESL: ' + text, extra);
            } else {
                console.warn('ESL: ' + text);
            }
        } catch (e) {}
    }

    function host() {
        try { return window.location.host; } catch (e) { return '-'; }
    }

    function field(id) {
        return document.getElementById(id);
    }

    function parsed(id) {
        var el = field(id);
        if (!el || el.value === '') {
            return null;
        }
        try {
            return JSON.parse(el.value);
        } catch (e) {
            warn('json:' + id, 'в скрытом поле #' + id + ' не JSON - значение изменено или обрезано темой/кешем страницы:', el.value.slice(0, 300));
            return null;
        }
    }

    function widgetParams() {
        return { city: parsed('widgetCityEsl'), payment: parsed('widgetPaymentEsl'), offers: parsed('widgetOffersEsl') };
    }

    // 1. Блок виджета и скрытые поля плагина. Элементы могут появиться не сразу (блочный чекаут
    // рендерится React, классический - обновляет фрагменты AJAX), поэтому проверка через 5 с.
    function checkMarkup() {
        var missing = [];
        ['eShopLogisticWidgetCart', 'widgetOffersEsl', 'widgetPaymentEsl', 'widgetCityEsl'].forEach(function (id) {
            if (!field(id)) {
                missing.push('#' + id);
            }
        });
        if (missing.length) {
            warn('missing', 'калькулятор не запущен: на странице нет ' + missing.join(', ') + '. Плагин выводит их в блоке «Калькулятор доставки ESL» '
                + '(блочное оформление заказа) или в описании способа доставки «Калькулятор доставки ESL» (шорткод [woocommerce_checkout]). '
                + 'Проверьте, что способ доставки плагина добавлен в зону доставки, блок есть на странице оформления и плагин кеширования/оптимизации не вырезает этот вывод.');
            return;
        }
        var p = widgetParams();
        if (p.offers !== null && (!Array.isArray(p.offers) || !p.offers.length)) {
            warn('offers', 'в #widgetOffersEsl нет товаров корзины - калькулятору нечего считать (у товаров должны быть вес и габариты или значения по умолчанию в настройках плагина).');
        }
    }

    // 2. Ошибка, которую показал сам виджет (текст - ответ API eShopLogistic)
    function widgetError(text) {
        text = String(text || '').trim();
        if (!text) {
            return;
        }
        state.lastError = text;
        if (/Доступ запрещ/i.test(text)) {
            warn('key:403', 'API eShopLogistic отклонил ключ виджета для домена ' + host() + ' (в окне виджета «Доступ запрещён»). '
                + 'Проверьте в личном кабинете eShopLogistic, что домен ' + host() + ' разрешён для этого ключа, или укажите ключ, выданный для этого домена, '
                + 'в настройках плагина «WC eShopLogistic → Ключ корзинного виджета».');
        } else if (/ключ/i.test(text)) {
            warn('key:invalid', 'API eShopLogistic не принял ключ виджета, домен ' + host() + ' (в окне виджета: «' + text + '»). '
                + 'Проверьте настройку плагина «Ключ корзинного виджета»: ключ скопирован из личного кабинета eShopLogistic целиком, без пробелов.');
        } else {
            warn('widget:' + text, 'виджет eShopLogistic показал ошибку: «' + text + '».');
        }
    }

    function watchErrors() {
        if (!window.MutationObserver || !document.body) {
            return;
        }
        var check = function () {
            var box = document.querySelector('.eshoplogistic-theme-error-state');
            if (box && box.offsetParent !== null) {
                widgetError(box.textContent);
            }
        };
        new MutationObserver(check).observe(document.body, { childList: true, subtree: true });
    }

    // 3. Запросы виджета к прокси плагина (REST wc-esl/v2/widget-data)
    function watchRequests() {
        if (!window.PerformanceObserver) {
            return;
        }
        try {
            new PerformanceObserver(function (list) {
                list.getEntries().forEach(function (e) {
                    if (String(e.name).indexOf('widget-data') !== -1) {
                        state.requests++;
                    }
                });
            }).observe({ type: 'resource', buffered: true });
        } catch (e) {}
    }

    function sdkLoaded() {
        try {
            return (performance.getEntriesByType('resource') || []).some(function (e) {
                return String(e.name).indexOf('/widgets/cart/') !== -1;
            });
        } catch (e) {
            return true;
        }
    }

    // Город уже передан виджету (есть ФИАС)? До выбора города покупателем настоящий виджет тоже шлёт
    // onInvalid*-события - это нормально, подсказка нужна только когда плагин передал город, а виджет его не принял.
    function cityGiven() {
        var c = parsed('widgetCityEsl');
        return !!(c && c.fias);
    }

    // 4. События виджета
    var events = {
        onLoadApp: function () { state.app = true; },
        onAllServicesLoaded: function () { state.loaded = true; },
        onNotAvailableServices: function (e) {
            state.loaded = true;
            warn('not-available', 'ни одна служба доставки не доступна для этого города и корзины (так бывает, если службы аккаунта туда не возят). Ответ виджета:', e && e.detail);
        },
        onError: function (e) {
            warn('onError', 'виджет eShopLogistic сообщил об ошибке загрузки данных. Последняя ошибка: ' + (state.lastError || '-') + '. Данные события:', e && e.detail);
        },
        onInvalidSettlementCode: function () {
            if (!cityGiven()) { return; }
            warn('inv:code', 'виджет не принял код города покупателя (ФИАС). Город, оплата и товары, переданные виджету:', widgetParams());
        },
        onInvalidCity: function () {
            if (!cityGiven()) { return; }
            warn('inv:city', 'виджет не принял город покупателя. Город, оплата и товары, переданные виджету:', widgetParams());
        },
        onInvalidName: function () {
            if (!cityGiven()) { return; }
            warn('inv:name', 'виджет не принял название города покупателя. Город, оплата и товары, переданные виджету:', widgetParams());
        },
        onInvalidServices: function () {
            if (!cityGiven()) { return; }
            warn('inv:services', 'для города покупателя нет служб доставки (в данных города пустой список services). Город, оплата и товары, переданные виджету:', widgetParams());
        },
        onInvalidPayment: function () {
            warn('inv:payment', 'виджет не получил способ оплаты. Проверьте сопоставление способов оплаты в настройках плагина. Город, оплата и товары, переданные виджету:', widgetParams());
        },
        onInvalidOffers: function () {
            warn('inv:offers', 'виджет не получил товары корзины (#widgetOffersEsl). Город, оплата и товары, переданные виджету:', widgetParams());
        }
    };
    Object.keys(events).forEach(function (name) {
        document.addEventListener('eShopLogisticWidgetCart:' + name, events[name], true);
    });

    // 5. Через 30 с службы так и не загрузились - называем вероятную причину
    function timeout() {
        if (state.loaded) {
            return;
        }
        if (!field('eShopLogisticWidgetCart')) {
            warn('timeout', 'за 30 с калькулятор не загрузил службы: блока виджета #eShopLogisticWidgetCart нет на странице (см. сообщение «ESL:» выше).');
            return;
        }
        var city = parsed('widgetCityEsl');
        if (!city || !city.fias) {
            warn('timeout', 'за 30 с калькулятор не загрузил службы: город покупателя не определён (в #widgetCityEsl нет кода ФИАС). '
                + 'Покупатель должен выбрать населённый пункт из подсказок; если подсказки не появляются - проверьте поле города в настройках плагина и ответы admin-ajax.php (wc_esl_search_cities).');
            return;
        }
        if (!sdkLoaded()) {
            warn('timeout', 'за 30 с калькулятор не загрузил службы: скрипт виджета https://api.esplc.ru/widgets/cart/app.js не загрузился. '
                + 'Проверьте, что его не блокирует Content-Security-Policy, блокировщик рекламы или плагин оптимизации (отложенная загрузка/объединение скриптов).');
            return;
        }
        if (!state.requests) {
            warn('timeout', 'за 30 с калькулятор не загрузил службы: виджет запустился, но не обратился к плагину (REST /wp-json/wc-esl/v2/widget-data). '
                + 'Проверьте, что REST API WordPress доступен (не закрыт плагином безопасности) - и сообщения «ESL:» выше.');
            return;
        }
        warn('timeout', 'за 30 с калькулятор не загрузил службы. Последняя ошибка виджета: ' + (state.lastError || '-') + '.');
    }

    function start() {
        watchRequests();
        watchErrors();
        setTimeout(checkMarkup, 5000);
        setTimeout(timeout, 30000);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }

    window.eslDiag = { warn: warn, state: state };
})();
