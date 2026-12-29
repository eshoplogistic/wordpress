/**
 * eShopLogistic Checkout Frame for Gutenberg Blocks
 * Адаптированная версия для работы с WooCommerce Blocks
 */

(function() {
    'use strict';

    // Глобальные переменные
    window.widgetInit = false;
    window.keyDelivery = 'door';
    // 'door' выше — просто исходное значение на случай раннего чтения, а не сигнал
    // о том, что виджет реально подтвердил курьерскую доставку. Пока это не так,
    // getDeliveryType() не должен опираться на него для скрытия кнопки ПВЗ.
    window.keyDeliveryResolved = false;
    let cityMain = false;
    let errorCity = 0;
    let eslWidget = null;
    let widgetSdkRequested = false;
    let loadingHideTimer = null;
    let loadingSafetyTimer = null;
    const LOADING_SAFETY_TIMEOUT_MS = 15000;

    /**
     * Запустить инициализацию CDN SDK вручную.
     * app.js из CDN в обычном режиме вешается на DOMContentLoaded,
     * поэтому при поздней загрузке (после открытия модалки) нужен явный init().
     */
    function triggerCdnWidgetInit() {
        if (window.eShopLogistic && typeof window.eShopLogistic.init === 'function') {
            window.eShopLogistic.init();
            return true;
        }

        console.warn('eShopLogistic: window.eShopLogistic.init is unavailable');
        return false;
    }

    let widgetSdkLoaded = false;
    let widgetInitTries = 0;
    let widgetEventsBound = false;
    let widgetInitInProgress = false;
    let lastHandledShippingMethod = null;
    // Базовый хеш автоподставленного сервиса в текущей сессии открытия модалки.
    let hashSelectService = '';
    let userInteractedWithWidget = false;
    let suppressCloseOnAutoSelect = true;
    // Значение, которое наш код сам записал в поле адреса при выборе ПВЗ
    // (плейсхолдер "Пункт выдачи" или реальный адрес терминала). Используется,
    // чтобы при возврате в door отличить "это наш же ПВЗ-плейсхолдер, можно
    // стереть" от "это настоящий адрес покупателя (введён вручную или пришёл
    // с сервера при загрузке страницы), трогать нельзя". null - в поле сейчас
    // не наш автозаполненный текст.
    let lastAutoFilledAddressValue = null;
    // Реальный адрес курьерской доставки, отложенный перед тем как поле было
    // занято ПВЗ-плейсхолдером при переключении в terminal. Восстанавливается
    // при обратном переключении на door, чтобы покупателю не пришлось вводить
    // адрес заново после простого просмотра варианта "Самовывоз".
    let savedDoorAddressValue = '';
    const MAX_WIDGET_INIT_TRIES = 3;

    // Конфигурация из WordPress  
    const config = window.wcEslBlockFrontend || {};

    /**
     * Инициализация типа доставки по умолчанию
     */
    function initDefaultDelivery() {
        const shippingTerminal = document.getElementById('wc_esl_shipping_terminal');

        // Непустое значение — это восстановленный из сессии выбор терминала, реальное
        // подтверждение типа доставки. Пустое значение ничего не подтверждает (виджет
        // мог просто ещё не отработать), поэтому keyDeliveryResolved в этом случае не
        // трогаем — иначе кнопка ПВЗ для "mixed"-методов будет скрываться по умолчанию.
        if (shippingTerminal?.value) {
            window.keyDelivery = 'terminal';
            window.keyDeliveryResolved = true;
        }
    }

    /**
     * Проверка, скрыт ли элемент
     */
    function isHidden(el) {
        return window.getComputedStyle(el).display === 'none';
    }

    /**
     * Проверка числового значения
     */
    function isNumeric(value) {
        return /^-{0,1}\d+$/.test(value);
    }

    /**
     * Скелетон «Рассчитываем стоимость доставки…» над кнопкой выбора службы, пока виджет
     * считает службы (от отправки параметров до первого итогового результата).
     * Стиль - здесь же, а не в block-styles.css: тот кэшируется браузером по WC_ESL_VERSION.
     */
    let calcLoaderTimer = null;
    // Последние отправленные виджету параметры и дал ли расчёт по ним службы:
    // по клику на кнопку выбора службы пересчёт нужен, только если что-то изменилось.
    let lastParamsKey = null;
    let lastParamsServicesOk = false;
    // Пока виджет считает службы, новые параметры он запоминает, но расчёт по ним не
    // запускает и потом показывает результат по старым (SDK: sendAllRequest выходит,
    // если loading). Поэтому параметры, отправленные во время расчёта, плагин
    // повторяет сам, как только придёт ответ, а этот устаревший ответ не показывает.
    let paramsInFlightKey = null;
    let paramsInFlightAt = 0;
    let queuedParams = null;

    // Вызывается первым в обработчиках результата. true - результат устарел,
    // отложенные параметры отправлены заново, обрабатывать результат не нужно.
    function flushQueuedParams() {
        paramsInFlightKey = null;
        if (!queuedParams) {
            return false;
        }
        const q = queuedParams;
        queuedParams = null;
        sendWidgetParams(q.root, q.settlementOverride, q.silent);
        return true;
    }
    function showCalcLoader() {
        const wrap = document.getElementById('wc-esl-terminals-wrap-button-shipping');
        if (!wrap) {
            return;
        }
        if (!document.getElementById('wc-esl-calc-loader-style')) {
            const style = document.createElement('style');
            style.id = 'wc-esl-calc-loader-style';
            // Скелетон на месте будущего текста «Всего доступно N служб…» - как заглушки
            // WooCommerce Blocks при загрузке итогов.
            style.textContent = '.wc-esl-calc-loader{display:flex;flex-direction:column;gap:8px;margin:0 0 14px;max-width:420px}'
                + '.wc-esl-calc-loader__line{display:block;height:12px;border-radius:4px;'
                + 'background:linear-gradient(90deg,rgba(0,0,0,.06) 25%,rgba(0,0,0,.13) 37%,rgba(0,0,0,.06) 63%);'
                + 'background-size:400% 100%;animation:esl-calc-shimmer 1.4s ease infinite}'
                + '.wc-esl-calc-loader__line:nth-child(1){width:55%}.wc-esl-calc-loader__line:nth-child(2){width:90%}'
                + '.wc-esl-calc-loader__sr{position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}'
                + '@keyframes esl-calc-shimmer{0%{background-position:100% 50%}100%{background-position:0 50%}}'
                + '@media (prefers-reduced-motion:reduce){.wc-esl-calc-loader__line{animation:none}}';
            document.head.appendChild(style);
        }
        let el = document.getElementById('wc-esl-calc-loader');
        if (!el) {
            el = document.createElement('div');
            el.id = 'wc-esl-calc-loader';
            el.className = 'wc-esl-calc-loader';
            el.setAttribute('role', 'status');
            el.innerHTML = '<span class="wc-esl-calc-loader__line" aria-hidden="true"></span><span class="wc-esl-calc-loader__line" aria-hidden="true"></span><span class="wc-esl-calc-loader__sr">Рассчитываем стоимость доставки…</span>';
            wrap.insertBefore(el, wrap.firstChild);
        }
        el.style.display = '';
        // Скелетон стоит на месте текста «Всего доступно N служб…»: уже показанный
        // текст на время расчёта прячем, после расчёта он возвращается.
        wrap.querySelectorAll('.esl_desct_delivery').forEach((desc) => {
            if (desc.style.display !== 'none') {
                desc.dataset.eslHiddenByLoader = '1';
                desc.style.display = 'none';
            }
        });
        clearTimeout(calcLoaderTimer);
        // Страховка: если виджет так и не ответил, строка не висит бесконечно.
        calcLoaderTimer = setTimeout(hideCalcLoader, 20000);
    }

    function hideCalcLoader() {
        clearTimeout(calcLoaderTimer);
        const el = document.getElementById('wc-esl-calc-loader');
        if (el) {
            el.style.display = 'none';
        }
        document.querySelectorAll('.esl_desct_delivery[data-esl-hidden-by-loader]').forEach((desc) => {
            delete desc.dataset.eslHiddenByLoader;
            desc.style.display = '';
        });
    }

    /**
     * Управление состоянием загрузки
     */
    function setLoadingState(isLoading) {
        const PRELOADER_ID = 'wc-esl-block-preloader';
        let preloader = document.getElementById(PRELOADER_ID);

        if (!preloader) {
            preloader = document.createElement('div');
            preloader.id = PRELOADER_ID;
            preloader.className = 'wc-esl-block-preloader';

            if (config.eslLoaderUrl) {
                const img = document.createElement('img');
                img.className = 'wc-esl-block-preloader__img';
                img.src = config.eslLoaderUrl;
                img.width = 150;
                img.height = 150;
                preloader.appendChild(img);
            } else {
                preloader.innerHTML = '<div class="wc-esl-block-preloader__spinner"></div>';
            }

            preloader.style.display = 'none';
            document.body.appendChild(preloader);
        }

        // Небольшая задержка перед скрытием (а не мгновенное display:none) сглаживает
        // мигание прелоадера, когда подряд идёт несколько быстрых show/hide (разные
        // AJAX-запросы завершаются почти одновременно). Если за это время придёт новый
        // "show" — просто отменяем скрытие, не моргая.
        if (loadingHideTimer) {
            clearTimeout(loadingHideTimer);
            loadingHideTimer = null;
        }

        if (isLoading) {
            preloader.style.display = 'block';

            // Страховка от бесконечного прелоадера: если ни один из сценариев
            // (SDK не загрузился из-за блокировщика, AJAX завис, событие виджета
            // не пришло) не вызовет setLoadingState(false) сам, принудительно
            // прячем прелоадер и показываем ошибку по таймауту.
            if (!loadingSafetyTimer) {
                loadingSafetyTimer = setTimeout(() => {
                    loadingSafetyTimer = null;
                    console.warn('eShopLogistic: preloader safety timeout reached, forcing hide');
                    setLoadingState(false);
                    showError('Не удалось загрузить виджет доставки. Обновите страницу или попробуйте позже.');
                }, LOADING_SAFETY_TIMEOUT_MS);
            }
        } else {
            if (loadingSafetyTimer) {
                clearTimeout(loadingSafetyTimer);
                loadingSafetyTimer = null;
            }

            loadingHideTimer = setTimeout(() => {
                preloader.style.display = 'none';
                loadingHideTimer = null;
            }, 250);
        }
    }

    /**
     * Скрыть подсказку "Укажите город для расчёта доставки".
     */
    function hideCityTips() {
        const tips = document.getElementById('tips-city-container');
        if (tips) {
            tips.style.display = 'none';
        }
    }

    /**
     * Есть ли у нас подтверждённый город (fias) для запуска виджета доставки.
     */
    function hasSelectedCity() {
        const data = getWidgetData();
        return !!(data.city && data.city.fias);
    }

    /**
     * Выбран ли сейчас именно ESL-метод ("калькулятор доставки esl!"), а не
     * нативный WooCommerce-метод вроде "Самовывоз" (Local pickup).
     */
    function isEslMethodSelected() {
        const method = getCurrentShippingMethod();
        if (method) {
            return isEshopMethod(method);
        }

        // Метод не определён: когда тариф в пакете единственный, WooCommerce Blocks
        // рендерит его без radio (только label), и getCurrentShippingMethod() вернуть
        // нечего. Кнопка виджета в этом случае видна (см. handleShippingMethodChange —
        // скрывается только при явно выбранном не-ESL методе), поэтому и гейт по городу
        // должен действовать так же, иначе кнопка активна без города и подсказки нет.
        return !!document.querySelector('.wc-esl-checkout-shipping-block');
    }

    /**
     * Синхронизировать доступность кнопки запуска виджета "калькулятор доставки esl!"
     * и подсказку рядом с ней с наличием выбранного города: без города виджет не может
     * инициализироваться (см. sendWidgetParams), поэтому кнопка должна быть недоступна,
     * а не молча открывать модалку с ошибкой в консоли. Подсказка актуальна только когда
     * выбран сам ESL-метод — при "Самовывоз" и т.п. её быть не должно.
     */
    function updateCityGateUI() {
        const showTip = isEslMethodSelected() && !hasSelectedCity();

        document.querySelectorAll('.wc-esl-terminals__button').forEach((button) => {
            button.disabled = showTip;
        });

        const tips = document.getElementById('tips-city-container');
        if (!tips) {
            return;
        }

        if (showTip) {
            // Текст - из настройки «Подсказка для выбора города» (citiesTips), вставляется как текст, не HTML
            const tipText = (config && config.citiesTips) ? String(config.citiesTips) : 'Для расчёта доставки выберите населённый пункт';
            tips.innerHTML = '<i class="ico">☓</i>';
            tips.appendChild(document.createTextNode(tipText));
            tips.style.display = 'block';
        } else {
            tips.style.display = 'none';
        }
    }

    /**
     * Пока город не выбран, тариф "калькулятор доставки esl!" всегда регистрируется
     * с cost=0 (см. calculate_shipping_frame() в Base.php — это ещё не подтверждённая
     * бесплатная доставка, а признак "цена ещё не рассчитана"). WooCommerce Blocks
     * рендерит любую стоимость 0 как "Бесплатно" чисто на клиенте (cart total), и это
     * нельзя переопределить из PHP через label — подменяем текст прямо в DOM. Актуально
     * только пока выбран сам ESL-метод: у других методов (например, "Самовывоз") 0 — это
     * настоящая бесплатная доставка, а не нерассчитанная.
     */
    // Состояние выбора службы в виджете на этой странице:
    //  'unknown'     — виджет ещё ничего не сообщил (не трогаем итоги: в сессии может
    //                  быть подтверждённый ранее выбор, в т.ч. настоящая бесплатная доставка);
    //  'available'   — список служб загружен, но служба ещё не подтверждена;
    //  'unavailable' — в этот НП служб нет;
    //  'selected'    — служба выбрана (её 0 — настоящая бесплатная доставка).
    let eslServiceState = 'unknown';

    function setEslServiceState(state) {
        eslServiceState = state;
        patchUncalculatedShippingTotal();
    }

    function patchUncalculatedShippingTotal() {
        if (!isEslMethodSelected()) {
            return;
        }
        // С городом и подтверждённой (или неизвестной) службой 0 — реальная цена.
        if (hasSelectedCity() && eslServiceState !== 'available' && eslServiceState !== 'unavailable') {
            return;
        }

        const valueEl = document.querySelector('.wc-block-components-totals-shipping .wc-block-components-totals-item__value');
        if (!valueEl) {
            return;
        }

        const text = (valueEl.textContent || '').trim().toLowerCase();
        if (text === 'бесплатно' || text === 'free') {
            valueEl.textContent = '';
        }
    }

    /**
     * Получить хеш/подпись события сервиса.
     * Используем objectHash.sha1 при наличии, иначе безопасный fallback через JSON.
     */
    function getServiceSignature(data) {
        try {
            if (window.objectHash && typeof window.objectHash.sha1 === 'function') {
                return window.objectHash.sha1(data);
            }
            return JSON.stringify(data || {});
        } catch (e) {
            return '';
        }
    }

    /**
     * Получить текущее имя города из checkout-полей (как в legacy).
     */
    function getCurrentCheckoutCityName() {
        try {
            // 1. Кастомный ID поля из настроек (передаётся в конфиге, т.к. в Blocks
            // скрытые input'ы легаси-чекаута #eslShippingCityFields не рендерятся)
            const shippingFieldId = config.shippingCityField || '';
            if (shippingFieldId) {
                const el = document.getElementById(shippingFieldId);
                if (el && el.value) return el.value;
            }

            // 2. Legacy shortcode checkout: id="shipping_city"
            const legacyEl = document.getElementById('shipping_city') || document.getElementById('shipping-city');
            if (legacyEl && legacyEl.value) return legacyEl.value;

            // 3. WooCommerce Blocks: autocomplete="shipping city" или "billing city"
            const blocksEl = document.querySelector('input[autocomplete="shipping city"]')
                          || document.querySelector('input[autocomplete="billing city"]');
            if (blocksEl && blocksEl.value) return blocksEl.value;

            // 4. WooCommerce Blocks: data-field-key или name
            const dataEl = document.querySelector('input[data-field-key="city"], input[name="city"]')
                        || document.getElementById('billing_city')
                        || document.getElementById('billing-city');
            if (dataEl && dataEl.value) return dataEl.value;

            // 5. Данные из скрытого поля widgetCityEsl (если name/city есть без fias)
            const cityInput = document.getElementById('widgetCityEsl');
            if (cityInput && cityInput.value) {
                try {
                    const parsed = JSON.parse(cityInput.value);
                    if (parsed && (parsed.city || parsed.name)) return parsed.city || parsed.name;
                } catch (e) {}
            }

            return '';
        } catch (e) {
            return '';
        }
    }

    /**
     * Получить текущий способ доставки
     */
    function getCurrentShippingMethod() {
        // Classic checkout
        const methods = document.querySelectorAll('input[name^="shipping_method"]:checked');
        if (methods.length > 0) {
            return methods[0].value || methods[0].id || null;
        }

        const hiddenMethods = document.querySelectorAll('input[name^="shipping_method"][type="hidden"]');
        if (hiddenMethods.length > 0) {
            return hiddenMethods[0].value || hiddenMethods[0].id || null;
        }

        // WooCommerce Blocks checkout fallback
        const wcBlocksSelected = document.querySelectorAll(
            '.wc-block-components-shipping-rates-control input[type="radio"]:checked, ' +
            'input[type="radio"][name*="shipping_method"]:checked, ' +
            'input[type="radio"][name*="shipping-rate"]:checked'
        );

        if (wcBlocksSelected.length > 0) {
            const selected = wcBlocksSelected[0];
            const label = selected.closest('label');
            const labelText = label ? label.textContent.trim() : '';

            return selected.value || selected.id || labelText || null;
        }

        return null;
    }

    /**
     * Проверка, является ли метод доставки eShopLogistic
     */
    function isEshopMethod(methodName) {
        if (!methodName) return false;

        const normalized = String(methodName).toLowerCase();
        return normalized.indexOf('wc_esl_') !== -1 ||
            normalized.indexOf('eshoplogisticru') !== -1 ||
            normalized.indexOf('yandex') !== -1 ||
            normalized.indexOf('яндекс') !== -1;
    }

    /**
     * Получить тип доставки из названия метода
     */
    function getDeliveryType(methodName) {
        if (!methodName || methodName.indexOf('wc_esl_') === -1) {
            const normalized = String(methodName).toLowerCase();

            if (normalized.indexOf('terminal') !== -1 ||
                normalized.indexOf('pickup') !== -1 ||
                normalized.indexOf('пункт выдачи') !== -1 ||
                normalized.indexOf('самовывоз') !== -1) {
                return 'terminal';
            }

            if (normalized.indexOf('door') !== -1 ||
                normalized.indexOf('courier') !== -1 ||
                normalized.indexOf('доставка') !== -1 ||
                normalized.indexOf('курьер') !== -1) {
                return 'door';
            }

            return null;
        }

        if (methodName.indexOf('_door') !== -1) return 'door';
        if (methodName.indexOf('_terminal') !== -1) return 'terminal';
        if (methodName.indexOf('_mixed') !== -1) {
            // window.keyDelivery по умолчанию равен 'door', пока покупатель ни разу
            // не открывал модалку выбора — это не значит, что он выбрал доставку до
            // двери. Если тариф "mixed"-метода уже выбран (в т.ч. восстановлен из
            // сессии) и его подпись явно указывает на ПВЗ/терминал, доверяем подписи,
            // иначе кнопка выбора ПВЗ ошибочно скрывается для терминального тарифа.
            const selectedRadio = document.querySelector(
                '.wc-block-components-shipping-rates-control input[type="radio"]:checked, ' +
                'input[type="radio"][name*="shipping_method"]:checked, ' +
                'input[type="radio"][name*="shipping-rate"]:checked'
            );
            const label = (selectedRadio?.closest('label')?.textContent || '').toLowerCase();

            if (label.indexOf('пункт выдачи') !== -1 ||
                label.indexOf('терминал') !== -1 ||
                label.indexOf('самовывоз') !== -1) {
                return 'terminal';
            }

            if (label.indexOf('курьер') !== -1 || label.indexOf('до двери') !== -1) {
                return 'door';
            }

            // Виджет ещё ни разу не подтвердил тип доставки (например, курьерский тариф
            // не может посчитаться без адреса) — считаем тип неопределённым, а не 'door',
            // иначе кнопка выбора ПВЗ скрывается навсегда и открыть виджет невозможно.
            return window.keyDeliveryResolved ? window.keyDelivery : null;
        }

        return null;
    }

    /**
     * Управление видимостью полей адреса
     */
    function toggleAddressFields(show) {
        // Настройка "Отключить скрытие полей адреса при выборе ПВЗ" — плагин не должен
        // трогать видимость/доступность этих полей вообще (как и в классическом чекауте).
        if (config.offAddressCheck) {
            return;
        }

        const addressFields = document.querySelectorAll(
            '#shipping_address_1_field, #shipping_address_2_field, ' +
            '.wc-block-components-address-form__address_1, ' +
            '.wc-block-components-address-form__address_2'
        );
        
        addressFields.forEach(field => {
            field.style.display = show ? '' : 'none';

            const controls = field.querySelectorAll('input, select, textarea');
            controls.forEach((control) => {
                if (show) {
                    // Для block checkout при возврате в door поле должно быть редактируемым.
                    control.disabled = false;
                    if (control.dataset.eslWasRequired === '1') {
                        control.required = true;
                    }
                    delete control.dataset.eslWasDisabled;
                    delete control.dataset.eslWasRequired;
                    return;
                }

                control.dataset.eslWasDisabled = control.disabled ? '1' : '0';
                control.dataset.eslWasRequired = control.required ? '1' : '0';
                control.required = false;
                control.disabled = true;
            });
        });
    }

    /**
     * Управление видимостью терминалов
     */
    function toggleTerminals(show, mode = 'shipping') {
        const terminalButton = document.getElementById(`wc-esl-terminals-wrap-button-${mode}`);
        
        if (terminalButton) {
            terminalButton.style.display = show ? 'block' : 'none';
            if (show) {
                terminalButton.classList.add('show');
            } else {
                terminalButton.classList.remove('show');
            }
        }
    }

    /**
     * Поиск города
     */
    function searchCity(query, callback, country = 'RU', typeFilter = false) {
        if (!query || query.length < 2) {
            callback([]);
            return;
        }

        const body = {
            action: 'wc_esl_search_cities',
            target: query,
            currentCountry: country,
            nonce: config.nonce
        };
        if (typeFilter) {
            body.typeFilter = typeFilter;
        }

        fetch(config.ajaxUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: new URLSearchParams(body)
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                callback(data.data);
            } else {
                callback([]);
            }
        })
        .catch(error => {
            console.error('City search error:', error);
            callback([]);
        });
    }

    function getFieldElement(candidates) {
        for (const id of candidates) {
            const el = document.getElementById(id);
            if (el) {
                return el;
            }
        }
        return null;
    }

    function getCheckoutCityElement() {
        const customId = config.shippingCityField || '';
        const fallbackIds = ['shipping_city', 'shipping-city'];

        const ids = customId ? [customId, ...fallbackIds] : fallbackIds;
        return getFieldElement(ids);
    }

    function getCheckoutBillingCityElement() {
        const customId = config.billingCityField || '';
        const fallbackIds = ['billing_city', 'billing-city'];

        const ids = customId ? [customId, ...fallbackIds] : fallbackIds;
        return getFieldElement(ids);
    }

    function getCheckoutCountryValue() {
        const countryEl = getFieldElement(['shipping_country', 'shipping-country']);

        return (countryEl && countryEl.value) ? countryEl.value : 'RU';
    }

    function setInputValue(input, value) {
        if (!input) {
            return;
        }

        const nextValue = value || '';
        const descriptor = Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'value');
        const setter = descriptor && descriptor.set;
        if (setter) {
            setter.call(input, nextValue);
        } else {
            input.value = nextValue;
        }

        // Помечаем события как намеренное проставление значения (выбор города).
        // В capture-обработчике этот флаг разрешает событию дойти до WC Blocks,
        // тогда как обычные события набора текста блокируются там же.
        const inputEvent = new Event('input', { bubbles: true });
        inputEvent._eslCitySelection = true;
        input.dispatchEvent(inputEvent);

        const changeEvent = new Event('change', { bubbles: true });
        changeEvent._eslCitySelection = true;
        input.dispatchEvent(changeEvent);
    }

    function clearAddressFieldError() {
        const wrappers = document.querySelectorAll('#shipping_address_1_field, .wc-block-components-address-form__address_1');

        wrappers.forEach((wrapper) => {
            wrapper.classList.remove('has-error');

            const validationError = wrapper.querySelector('.wc-block-components-validation-error');
            if (validationError) {
                validationError.style.display = 'none';
                validationError.setAttribute('hidden', 'hidden');
            }
        });

        const addressEl = getFieldElement(['shipping_address_1', 'shipping-address_1']);

        if (addressEl) {
            addressEl.setAttribute('aria-invalid', 'false');
            addressEl.removeAttribute('aria-errormessage');
            addressEl.removeAttribute('title');
            if (typeof addressEl.setCustomValidity === 'function') {
                addressEl.setCustomValidity('');
            }
        }
    }

    // Индекс обязателен в чекауте Blocks (дефолт WC для RU), но в это поле
    // пишет только выбор города (setCheckoutAddressValues/autoConfirmPrefilledCity).
    // Выбор ПВЗ индекс не трогает вовсе (только address_1, см. ниже) - если
    // индекс по какой-то причине не пришёл при резолве города (например, DOM
    // поля ещё не было в момент авто-подтверждения), поле остаётся пустым и
    // блокирует "Оформить заказ". Подстраховываемся последним известным
    // индексом из widgetCityEsl, не трогая поле, если там уже есть значение.
    function fillMissingShippingPostcodeFromWidgetData() {
        const postcodeEl = getFieldElement(['shipping_postcode', 'shipping-postcode']);
        if (!postcodeEl || (postcodeEl.value || '').trim() !== '') {
            return;
        }

        const cityInput = document.getElementById('widgetCityEsl');
        if (!cityInput || !cityInput.value) {
            return;
        }

        let parsed;
        try {
            parsed = JSON.parse(cityInput.value);
        } catch (e) {
            return;
        }

        const postcode = parsed && (parsed.postcode || parsed.postal_code);
        if (postcode) {
            setInputValue(postcodeEl, postcode);
        }
    }

    function setCheckoutAddressValues(cityData) {
        const fieldMap = {
            city: ['shipping_city', 'shipping-city'],
            state: ['shipping_state', 'shipping-state'],
            postcode: ['shipping_postcode', 'shipping-postcode']
        };

        const cityEl = getFieldElement(fieldMap.city);
        const stateEl = getFieldElement(fieldMap.state);
        const postcodeEl = getFieldElement(fieldMap.postcode);

        setInputValue(cityEl, cityData.city);
        setInputValue(stateEl, cityData.region);
        setInputValue(postcodeEl, cityData.postcode);
    }

    function setCheckoutBillingAddressValues(cityData) {
        const fieldMap = {
            city: ['billing_city', 'billing-city'],
            state: ['billing_state', 'billing-state'],
            postcode: ['billing_postcode', 'billing-postcode']
        };

        const cityEl = getFieldElement(fieldMap.city);
        const stateEl = getFieldElement(fieldMap.state);
        const postcodeEl = getFieldElement(fieldMap.postcode);

        setInputValue(cityEl, cityData.city);
        setInputValue(stateEl, cityData.region);
        setInputValue(postcodeEl, cityData.postcode);
    }

    function updateWidgetCityData(cityData) {
        const cityInput = document.getElementById('widgetCityEsl');
        if (!cityInput) {
            return;
        }

        let current = {};
        try {
            current = cityInput.value ? JSON.parse(cityInput.value) : {};
        } catch (e) {
            current = {};
        }

        const next = {
            ...current,
            ...(cityData.raw && typeof cityData.raw === 'object' ? cityData.raw : {}),
            name: cityData.city || cityData.name || '',
            city: cityData.city || cityData.name || '',
            region: cityData.region || '',
            fias: cityData.fias || '',
            postcode: cityData.postcode || '',
            postal_code: cityData.postcode || cityData.postal_code || '',
            services: cityData.services || []
        };

        cityInput.value = JSON.stringify(next);
    }

    function toWidgetSettlement(cityData) {
        return {
            ...(cityData.raw && typeof cityData.raw === 'object' ? cityData.raw : {}),
            name: cityData.city || cityData.name || '',
            city: cityData.city || cityData.name || '',
            region: cityData.region || '',
            fias: cityData.fias || '',
            postcode: cityData.postcode || '',
            postal_code: cityData.postcode || cityData.postal_code || '',
            services: cityData.services || []
        };
    }

    let initialCityAutoConfirmScheduled = false;

    /**
     * Читает уже сохранённый город доставки из стора WC Blocks (wc/store/cart).
     * Нужно в первую очередь: когда адрес уже заполнен/сохранён, WC Blocks
     * показывает не форму с полями, а свёрнутую карточку-сводку с кнопкой
     * "Изменить" — полей shipping_city/shipping-city в DOM в этот момент вообще
     * нет, хотя адрес уже используется для расчёта доставки. Поле в DOM —
     * fallback для classic-checkout и для развёрнутой формы Blocks.
     */
    function getPrefilledShippingCityQuery() {
        try {
            if (window.wp && window.wp.data && typeof window.wp.data.select === 'function') {
                const cartSelect = window.wp.data.select('wc/store/cart');
                const customerData = cartSelect && typeof cartSelect.getCustomerData === 'function'
                    ? cartSelect.getCustomerData()
                    : null;
                const shippingAddress = customerData && customerData.shipping_address;
                if (shippingAddress && shippingAddress.city) {
                    return {
                        city: String(shippingAddress.city).trim(),
                        country: shippingAddress.country || 'RU'
                    };
                }
            }
        } catch (e) {}

        const shippingCityEl = getCheckoutCityElement();
        const city = shippingCityEl ? (shippingCityEl.value || '').trim() : '';
        if (!city) {
            return null;
        }

        return { city, country: getCheckoutCountryValue() };
    }

    /**
     * Индекс, уже сохранённый у покупателя (профиль/сессия WC). Поле индекса в Blocks
     * может быть не отрисовано (свёрнутая карточка адреса), поэтому сначала читаем
     * customerData из wc/store/cart, затем само поле.
     */
    function getPrefilledShippingPostcode() {
        try {
            if (window.wp && window.wp.data && typeof window.wp.data.select === 'function') {
                const cartSelect = window.wp.data.select('wc/store/cart');
                const customerData = cartSelect && typeof cartSelect.getCustomerData === 'function'
                    ? cartSelect.getCustomerData()
                    : null;
                const shippingAddress = customerData && (customerData.shippingAddress || customerData.shipping_address);
                if (shippingAddress && shippingAddress.postcode) {
                    return String(shippingAddress.postcode).trim();
                }
            }
        } catch (e) {}

        const postcodeEl = getFieldElement(['shipping_postcode', 'shipping-postcode']);
        return postcodeEl ? (postcodeEl.value || '').trim() : '';
    }

    /**
     * Для авторизованного пользователя WC Blocks предзаполняет город доставки
     * сохранённым адресом из профиля без событий input/blur, поэтому fias
     * города плагина никогда не резолвится сам по себе и ESL-методы доставки
     * не считаются (сессия пустая), пока пользователь не тронет поле города
     * вручную. Работает независимо от режима выбора города (обычный
     * автокомплит или модалка) — обе ветки читают/пишут одни и те же поля
     * shipping_city/billing_city и widgetCityEsl.
     */
    function autoConfirmPrefilledCity(query, country) {

        const cityInput = document.getElementById('widgetCityEsl');
        if (cityInput && cityInput.value) {
            try {
                const parsed = JSON.parse(cityInput.value);
                if (parsed && parsed.fias && (parsed.city === query || parsed.name === query)) {
                    return;
                }
            } catch (e) {}
        }

        searchCity(query, (items) => {

            if (!items || items.length === 0) {
                console.warn('eShopLogistic: [auto-confirm] no search results for', query);
                return;
            }

            const best = items[0];
            // API поиска отдаёт индекс в postal_code (поля postcode в ответе нет).
            // Город тот же, что уже сохранён у покупателя, поэтому его собственный
            // индекс (часто точнее общего индекса города) не затираем.
            const cityData = {
                city: best.city || best.name || query,
                region: best.region || '',
                postcode: getPrefilledShippingPostcode() || best.postal_code || best.postcode || '',
                fias: best.fias || '',
                services: best.services || [],
                raw: best
            };

            if (!cityData.fias) {
                console.warn('eShopLogistic: [auto-confirm] best match has no fias', best);
                return;
            }


            setCheckoutAddressValues(cityData);
            updateWidgetCityData(cityData);

            setLoadingState(true);

            requestShippingAddressUpdate(cityData)
                .then((response) => {

                    if (!response || response.success !== true) {
                        throw new Error('updateShippingAddress failed');
                    }

                    const widgetRoot = document.getElementById('eShopLogisticWidgetCart');
                    if (widgetRoot) {
                        widgetRoot.dataset.paramsLoaded = '';
                        sendWidgetParams(widgetRoot, toWidgetSettlement(cityData));
                    }

                    refreshCheckoutAfterShippingUpdate();
                    document.dispatchEvent(new CustomEvent('wc-esl-city-changed', { detail: cityData }));
                })
                .catch((error) => {
                    console.error('eShopLogistic: [auto-confirm] failed to auto-confirm prefilled city', error);
                })
                .finally(() => {
                    setLoadingState(false);
                });
        }, country);
    }

    function scheduleInitialCityAutoConfirm() {
        if (initialCityAutoConfirmScheduled) {
            return;
        }
        initialCityAutoConfirmScheduled = true;

        let attempts = 0;
        const interval = setInterval(() => {
            attempts += 1;

            const prefilled = getPrefilledShippingCityQuery();

            if (prefilled && prefilled.city.length >= 3) {
                clearInterval(interval);
                autoConfirmPrefilledCity(prefilled.city, prefilled.country);
                return;
            }

            if (attempts >= 10) {
                console.warn('eShopLogistic: [auto-confirm] gave up, no prefilled city found after', attempts, 'attempts');
                clearInterval(interval);
            }
        }, 500);
    }

    function clearCityResultList(mode) {
        const list = document.getElementById(`result_wc_esl_search_city_${mode}`);
        if (list) {
            list.remove();
        }
    }

    function renderCitiesList(items, mode = 'shipping') {
        const listId = `result_wc_esl_search_city_${mode}`;

        const escapeAttr = (value) => String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');

        const escapeHtml = (value) => String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');

        if (!items || !Array.isArray(items) || items.length === 0) {
            return `<ul id="${listId}" class="wc-esl-search-city__list" data-mode="${mode}"><li class="wc-esl-search-city__empty">Ничего не найдено</li></ul>`;
        }

        const htmlItems = items.map((item) => {
            const city = item.name || '';
            const region = item.region || '';
            const subRegion = item.sub_region || '';
            const postcode = item.postal_code || '';
            const fias = item.fias || '';
            const servicesEncoded = encodeURIComponent(JSON.stringify(item.services || []));
            const payloadEncoded = encodeURIComponent(JSON.stringify(item || {}));

            return `<li class="wc-esl-search-city__item" data-mode="${escapeAttr(mode)}" data-city="${escapeAttr(city)}" data-region="${escapeAttr(region)}" data-postcode="${escapeAttr(postcode)}" data-fias="${escapeAttr(fias)}" data-services="${escapeAttr(servicesEncoded)}" data-payload="${escapeAttr(payloadEncoded)}">${escapeHtml(city)}${region ? `, ${escapeHtml(region)}` : ''}${subRegion ? ` <span class="wc-esl-search-city__subregion">- ${escapeHtml(subRegion)}</span>` : ''}</li>`;
        }).join('');

        return `<ul id="${listId}" class="wc-esl-search-city__list" data-mode="${mode}">${htmlItems}</ul>`;
    }

    /**
     * Рендер результатов поиска для модалки #modal-esl-city, сгруппированных по региону
     * (legacy-парность с renderCitiesModal/renderCitiesModalItem из checkout.js/checkout_frame_v2.js).
     */
    function renderCitiesModal(itemsByRegion, mode = 'shipping') {
        const escapeAttr = (value) => String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');

        const escapeHtml = (value) => String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');

        const entries = itemsByRegion && typeof itemsByRegion === 'object' ? Object.entries(itemsByRegion) : [];

        if (entries.length === 0) {
            return '';
        }

        const listId = `result_wc_esl_search_city_${mode}`;
        let html = `<ul class="wc-esl-search-city-modal__list" id="${listId}" data-mode="${mode}">`;

        entries.forEach(([region, items]) => {
            html += `<div class="wc-esl-search-region-modal__list"><p class="title-region">${escapeHtml(region)}</p>`;
            (Array.isArray(items) ? items : []).forEach((item) => {
                const type = item.type || '';
                const name = item.name || '';
                const itemRegion = item.region || '';
                const subRegion = item.sub_region || '';
                const postcode = item.postal_code || '';
                const fias = item.fias || '';
                const label = `${type ? type + ' ' : ''}${name}${itemRegion ? ' - ' + itemRegion : ''}`;
                const payloadEncoded = encodeURIComponent(JSON.stringify(item || {}));
                const servicesEncoded = encodeURIComponent(JSON.stringify(item.services || []));

                html += `<li class="wc-esl-search-city-modal__item" data-mode="${escapeAttr(mode)}" data-fias="${escapeAttr(fias)}" data-city="${escapeAttr(name)}" data-region="${escapeAttr(itemRegion)}" data-postcode="${escapeAttr(postcode)}" data-services="${escapeAttr(servicesEncoded)}" data-payload="${escapeAttr(payloadEncoded)}">${escapeHtml(label)}${subRegion ? ` <span class="wc-esl-search-city__subregion">- ${escapeHtml(subRegion)}</span>` : ''}</li>`;
            });
            html += '</div>';
        });

        html += '</ul>';

        return html;
    }

    function appendCityResultList(inputEl, mode, items) {
        clearCityResultList(mode);

        const wrapper = inputEl.closest('.wc-block-components-text-input') || inputEl.parentElement;
        if (!wrapper) {
            return;
        }

        wrapper.insertAdjacentHTML('beforeend', renderCitiesList(items, mode));
    }

    function requestShippingAddressUpdate(cityData) {
        const updateMode = 'shipping';
        const addressEl = getFieldElement(['shipping_address_1', 'shipping-address_1']);

        const body = new URLSearchParams({
            action: 'wc_esl_update_shipping_address',
            fias: cityData.fias || '',
            city: cityData.city || '',
            adress: addressEl ? addressEl.value : '',
            region: cityData.region || '',
            postcode: cityData.postcode || '',
            mode: updateMode,
            nonce: config.shippingNonce || config.nonce || ''
        });

        const services = cityData.services;
        if (Array.isArray(services)) {
            services.forEach((service) => {
                body.append('services[]', String(service));
            });
        } else if (services && typeof services === 'object') {
            Object.keys(services).forEach((key) => {
                body.append(`services[${key}]`, String(services[key]));
            });
        }

        return fetch(config.ajaxUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body
        }).then((response) => response.json())
          .then((data) => {
              return data;
          });
    }

    function requestBillingAddressUpdate(cityData) {
        const addressEl = getFieldElement(['billing_address_1', 'billing-address_1']);

        const body = new URLSearchParams({
            action: 'wc_esl_update_shipping_address',
            fias: cityData.fias || '',
            city: cityData.city || '',
            adress: addressEl ? addressEl.value : '',
            region: cityData.region || '',
            postcode: cityData.postcode || '',
            mode: 'billing',
            nonce: config.shippingNonce || config.nonce || ''
        });

        const services = cityData.services;
        if (Array.isArray(services)) {
            services.forEach((service) => {
                body.append('services[]', String(service));
            });
        } else if (services && typeof services === 'object') {
            Object.keys(services).forEach((key) => {
                body.append(`services[${key}]`, String(services[key]));
            });
        }

        return fetch(config.ajaxUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body
        }).then((response) => response.json());
    }

    function setupAddressSelectionForBlocks() {
        // Настройка "Изменить способ выбора города": выключена — обычное поле WC Blocks
        // с выпадающим списком результатов поиска прямо под ним (эта функция). Включена —
        // вместо этого открывается отдельная модалка (setupCityModalForBlocks), поэтому
        // здесь выходим, чтобы не показывать оба варианта поиска одновременно.
        if (config.citySelectModal) {
            return;
        }

        const timers = { shipping: null, billing: null };
        let citySelectionInProgress = false;
        let suppressAutocompleteUntil = 0;

        const runSearch = (mode) => {
            if (Date.now() < suppressAutocompleteUntil) {
                return;
            }

            const inputEl = mode === 'billing' ? getCheckoutBillingCityElement() : getCheckoutCityElement();
            if (!inputEl) {
                return;
            }

            const query = (inputEl.value || '').trim();
            if (query.length < 3) {
                clearCityResultList(mode);
                return;
            }

            const country = getCheckoutCountryValue();
            searchCity(query, (items) => appendCityResultList(inputEl, mode, items), country);
        };

        document.addEventListener('input', (event) => {
            const target = event.target;
            if (!target || !target.id) {
                return;
            }

            const shippingCity = getCheckoutCityElement();
            if (shippingCity && target.id === shippingCity.id) {
                // Блокируем WC Blocks от пересчёта корзины при наборе каждой буквы.
                // Capture-фаза срабатывает до React-делегирования (bubble от React root).
                // События из setInputValue (выбор города) помечены _eslCitySelection
                // и пропускаются, чтобы WC Blocks обновился с финальным значением.
                if (!event._eslCitySelection) {
                    event.stopPropagation();
                }
                if (Date.now() < suppressAutocompleteUntil) {
                    return;
                }
                if (timers.shipping) clearTimeout(timers.shipping);
                timers.shipping = setTimeout(() => runSearch('shipping'), 350);
                return;
            }

            const billingCity = getCheckoutBillingCityElement();
            if (billingCity && target.id === billingCity.id) {
                if (!event._eslCitySelection) {
                    event.stopPropagation();
                }
                if (Date.now() < suppressAutocompleteUntil) {
                    return;
                }
                if (timers.billing) clearTimeout(timers.billing);
                timers.billing = setTimeout(() => runSearch('billing'), 350);
            }
        }, true);

        const handleCitySelection = (event) => {
            const item = event.target && event.target.closest ? event.target.closest('.wc-esl-search-city__item') : null;
            if (!item) {
                if (!event.target.closest || !event.target.closest('.wc-esl-search-city__list')) {
                    clearCityResultList('shipping');
                    clearCityResultList('billing');
                }
                return;
            }

            event.preventDefault();
            if (citySelectionInProgress) {
                return;
            }
            citySelectionInProgress = true;

            const selectionMode = item.getAttribute('data-mode') || 'shipping';

            const cityData = {
                city: item.getAttribute('data-city') || '',
                region: item.getAttribute('data-region') || '',
                postcode: item.getAttribute('data-postcode') || '',
                fias: item.getAttribute('data-fias') || '',
                services: [],
                raw: null
            };

            try {
                const rawServices = item.getAttribute('data-services') || '%5B%5D';
                cityData.services = JSON.parse(decodeURIComponent(rawServices));
            } catch (e) {
                cityData.services = [];
            }

            try {
                const rawPayload = item.getAttribute('data-payload') || '%7B%7D';
                cityData.raw = JSON.parse(decodeURIComponent(rawPayload));
            } catch (e) {
                cityData.raw = null;
            }

            if (selectionMode === 'billing') {
                setCheckoutBillingAddressValues(cityData);
            } else {
                setCheckoutAddressValues(cityData);
            }
            updateWidgetCityData(cityData);
            clearCityResultList(selectionMode);
            hideCityTips();
            suppressAutocompleteUntil = Date.now() + 1500;

            // Подсказку выбирают mousedown с preventDefault, поэтому фокус остаётся в поле города.
            // Если его не снять сейчас, WC Blocks применит поле при следующем клике покупателя
            // (blur -> update-customer -> перерисовка блока доставки), и этот клик теряется:
            // например, не выбирается тариф. confirmCityIfUnresolved на этот blur не сработает -
            // его гасит suppressAutocompleteUntil.
            const selectedCityInput = selectionMode === 'billing' ? getCheckoutBillingCityElement() : getCheckoutCityElement();
            if (selectedCityInput && document.activeElement === selectedCityInput) {
                selectedCityInput.blur();
            }

            // Сбрасываем кешированные терминалы немедленно, чтобы следующее открытие
            // модалки не показало пункты выдачи старого города.
            const terminalsInput = document.getElementById('wcEslTerminals');
            if (terminalsInput) {
                terminalsInput.value = '[]';
            }

            setLoadingState(true);

            const updateRequest = selectionMode === 'billing'
                ? requestBillingAddressUpdate(cityData)
                : requestShippingAddressUpdate(cityData);

            updateRequest
                .then((response) => {
                    if (!response || response.success !== true) {
                        throw new Error('updateShippingAddress failed');
                    }

                    hideCityTips();

                    const runAfterCheckoutRefresh = () => {
                        const widgetRoot = document.getElementById('eShopLogisticWidgetCart');
                        if (widgetRoot) {
                            widgetRoot.dataset.paramsLoaded = '';
                            const settlement = toWidgetSettlement(cityData);
                            sendWidgetParams(widgetRoot, settlement);
                        }
                    };

                    if (window.jQuery) {
                        window.jQuery('body').one('updated_checkout', function() {
                            runAfterCheckoutRefresh();
                        });
                        window.jQuery('body').trigger('update_esl_city');
                        window.jQuery('body').trigger('update_checkout');
                    } else {
                        setTimeout(runAfterCheckoutRefresh, 700);
                    }

                    refreshCheckoutAfterShippingUpdate();

                    setTimeout(runAfterCheckoutRefresh, 900);

                    // Уведомляем yandex-map.js о смене города — если модалка открыта,
                    // она должна перезагрузить терминалы для нового города.
                    document.dispatchEvent(new CustomEvent('wc-esl-city-changed', { detail: cityData }));
                })
                .catch((error) => {
                    console.error('eShopLogistic: failed to update shipping address', error);
                })
                .finally(() => {
                    setLoadingState(false);
                    citySelectionInProgress = false;
                    suppressAutocompleteUntil = Date.now() + 700;
                });
        };

        // Use mousedown/touchstart to capture selection before input blur rerenders list.
        document.addEventListener('mousedown', handleCitySelection, true);
        document.addEventListener('touchstart', handleCitySelection, true);
        document.addEventListener('click', handleCitySelection, true);

        // Автоподтверждение города при уходе с поля (autocomplete браузера или ввод без
        // клика по подсказке): без этого fias так и не проставляется, и виджет навсегда
        // остаётся без города, если пользователь заполнил адрес уже после того, как
        // истекли начальные попытки инициализации виджета при загрузке страницы.
        const confirmCityIfUnresolved = (mode) => {
            if (citySelectionInProgress || Date.now() < suppressAutocompleteUntil) {
                return;
            }

            const inputEl = mode === 'billing' ? getCheckoutBillingCityElement() : getCheckoutCityElement();
            if (!inputEl) {
                return;
            }

            const query = (inputEl.value || '').trim();
            if (query.length < 3) {
                return;
            }

            const cityInput = document.getElementById('widgetCityEsl');
            if (cityInput && cityInput.value) {
                try {
                    const parsed = JSON.parse(cityInput.value);
                    if (parsed && parsed.fias && (parsed.city === query || parsed.name === query)) {
                        return;
                    }
                } catch (e) {}
            }

            const country = getCheckoutCountryValue();
            searchCity(query, (items) => {
                if (!items || items.length === 0 || citySelectionInProgress) {
                    return;
                }

                const best = items[0];
                const cityData = {
                    city: best.city || best.name || query,
                    region: best.region || '',
                    postcode: best.postal_code || best.postcode || '',
                    fias: best.fias || '',
                    services: best.services || [],
                    raw: best
                };

                if (!cityData.fias) {
                    return;
                }

                if (mode === 'billing') {
                    setCheckoutBillingAddressValues(cityData);
                } else {
                    setCheckoutAddressValues(cityData);
                }
                updateWidgetCityData(cityData);
                clearCityResultList(mode);
                hideCityTips();

                setLoadingState(true);

                const updateRequest = mode === 'billing'
                    ? requestBillingAddressUpdate(cityData)
                    : requestShippingAddressUpdate(cityData);

                updateRequest
                    .then((response) => {
                        if (!response || response.success !== true) {
                            throw new Error('updateShippingAddress failed');
                        }

                        const widgetRoot = document.getElementById('eShopLogisticWidgetCart');
                        if (widgetRoot) {
                            widgetRoot.dataset.paramsLoaded = '';
                            sendWidgetParams(widgetRoot, toWidgetSettlement(cityData));
                        }

                        refreshCheckoutAfterShippingUpdate();
                        document.dispatchEvent(new CustomEvent('wc-esl-city-changed', { detail: cityData }));
                    })
                    .catch((error) => {
                        console.error('eShopLogistic: failed to update shipping address', error);
                    })
                    .finally(() => {
                        setLoadingState(false);
                    });
            }, country);
        };

        document.addEventListener('blur', (event) => {
            const target = event.target;
            if (!target || !target.id) {
                return;
            }

            const shippingCity = getCheckoutCityElement();
            if (shippingCity && target.id === shippingCity.id) {
                setTimeout(() => confirmCityIfUnresolved('shipping'), 300);
                return;
            }

            const billingCity = getCheckoutBillingCityElement();
            if (billingCity && target.id === billingCity.id) {
                setTimeout(() => confirmCityIfUnresolved('billing'), 300);
            }
        }, true);
    }

    /**
     * Настройка "Изменить способ выбора города" (включена): вместо текстового поля
     * WC Blocks открывается модалка #modal-esl-city с поиском (legacy-парность с
     * inputFocusCity/inputStartCityModal из checkout_frame_v2.js). Само поле остаётся
     * в DOM (нужно checkout-стору), но визуально перекрывается кнопкой — тот же приём,
     * что и в классическом чекауте (.esl-city-modal-active + .esl_city_button).
     */
    function setupCityModalForBlocks() {
        if (!config.citySelectModal) {
            return;
        }

        const modal = document.getElementById('modal-esl-city');
        const searchInput = document.getElementById('esl_modal-search');
        const resultContainer = document.getElementById('esl_result-search');

        if (!modal || !searchInput || !resultContainer) {
            return;
        }

        // Move modal to document.body to escape WooCommerce Blocks stacking contexts
        // that would otherwise render above position:fixed elements (тот же приём,
        // что и в initModal() для #modal-esl-frame чуть ниже по файлу).
        if (modal.parentElement !== document.body) {
            document.body.appendChild(modal);
        }

        // init() и initCheckoutShippingBlock() оба могут вызвать эту функцию на одной
        // загрузке страницы (см. существующий двойной вызов setupAddressSelectionForBlocks
        // выше) — без этого флага обработчики поиска/выбора навешивались бы дважды.
        if (modal.dataset.eslModalBound) {
            return;
        }
        modal.dataset.eslModalBound = '1';

        let citySelectionInProgress = false;
        let searchTimer = null;

        const closeModal = () => {
            modal.style.display = 'none';
        };

        const openModal = (mode) => {
            searchInput.setAttribute('data-mode', mode);
            searchInput.value = '';
            resultContainer.innerHTML = '';
            modal.style.display = 'block';
            searchInput.focus();
        };

        const attachOverlayButton = (inputEl, mode) => {
            if (!inputEl || inputEl.dataset.eslCityModalBound) {
                return;
            }
            inputEl.dataset.eslCityModalBound = '1';

            const wrapper = inputEl.closest('.wc-block-components-text-input') || inputEl.parentElement;
            if (!wrapper) {
                return;
            }
            wrapper.classList.add('esl-city-modal-active');

            // В отличие от classic (где лейбл — отдельный элемент снаружи враппера
            // инпута), в блочной вёрстке лейбл "плавает" внутри того же враппера,
            // что и сам input. Перекрывать весь враппер большой кнопкой (как в
            // classic) нельзя — задевает лейбл, а точную геометрию input JS-ом не
            // подгонишь надёжно (в момент навешивания поле может быть ещё не
            // выложено браузером, offsetWidth/Height будут 0 — кнопка окажется
            // невидимой и некликабельной). Поэтому сам input остаётся видимым
            // (значение показывает он сам), просто становится readOnly, а открытие
            // модалки вешается прямо на его клик — плюс маленькая иконка сбоку
            // как визуальная подсказка.
            inputEl.readOnly = true;

            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'esl_city_button';
            button.setAttribute('data-mode', mode);
            button.setAttribute('aria-label', 'Выбрать населённый пункт');
            button.innerHTML =
                '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">' +
                '<path d="M8.707 1.5a1 1 0 0 0-1.414 0L.646 8.146a.5.5 0 0 0 .708.708L8 2.207l6.646 6.647a.5.5 0 0 0 .708-.708L13 5.793V2.5a.5.5 0 0 0-.5-.5h-1a.5.5 0 0 0-.5.5v1.293L8.707 1.5Z"/>' +
                '<path d="m8 3.293 6 6V13.5a1.5 1.5 0 0 1-1.5 1.5h-9A1.5 1.5 0 0 1 2 13.5V9.293l6-6Z"/>' +
                '</svg>';

            wrapper.appendChild(button);

            const triggerModal = (event) => {
                event.preventDefault();
                openModal(mode);
            };

            // mousedown, а не click — иначе readOnly-поле успевает получить фокус
            // и мигнуть кареткой перед открытием модалки.
            inputEl.addEventListener('mousedown', triggerModal);
            button.addEventListener('click', triggerModal);

            // В блочной вёрстке подпись поля («Населённый пункт») лежит поверх пустого
            // input и перехватывает клик — открываем выбор города и по ней.
            const labelEl = inputEl.id ? document.querySelector('label[for="' + inputEl.id + '"]') : null;
            if (labelEl && !labelEl.hasAttribute('data-esl-city-modal')) {
                labelEl.setAttribute('data-esl-city-modal', mode);
                labelEl.addEventListener('mousedown', triggerModal);
            }
        };

        attachOverlayButton(getCheckoutBillingCityElement(), 'billing');
        attachOverlayButton(getCheckoutCityElement(), 'shipping');

        const closeButton = modal.querySelector('.close_modal_window');
        if (closeButton) {
            closeButton.addEventListener('click', closeModal);
        }
        modal.addEventListener('click', (event) => {
            if (event.target === modal) {
                closeModal();
            }
        });

        searchInput.addEventListener('keyup', () => {
            const value = searchInput.value.trim();
            const mode = searchInput.getAttribute('data-mode') || 'shipping';

            if (searchTimer) {
                clearTimeout(searchTimer);
            }

            if (value.length < 2) {
                resultContainer.innerHTML = '';
                return;
            }

            resultContainer.innerHTML = '<div class="wc-esl-city-search-loading"><span class="wc-esl-city-search-loading__spinner"></span></div>';

            searchTimer = setTimeout(() => {
                const country = getCheckoutCountryValue();
                searchCity(value, (itemsByRegion) => {
                    resultContainer.innerHTML = renderCitiesModal(itemsByRegion, mode) ||
                        '<button type="button" id="esl_modal_button-search">Выбрать данный населённый пункт</button>';
                }, country, 'region');
            }, 300);
        });

        resultContainer.addEventListener('click', (event) => {
            const fallbackButton = event.target.closest('#esl_modal_button-search');
            if (fallbackButton) {
                const mode = searchInput.getAttribute('data-mode') || 'shipping';
                const cityData = { city: searchInput.value.trim(), region: '', postcode: '', fias: '', services: [], raw: null };

                if (mode === 'billing') {
                    setCheckoutBillingAddressValues(cityData);
                } else {
                    setCheckoutAddressValues(cityData);
                }
                hideCityTips();
                closeModal();
                return;
            }

            const item = event.target.closest('.wc-esl-search-city-modal__item');
            if (!item || citySelectionInProgress) {
                return;
            }

            citySelectionInProgress = true;

            const mode = item.getAttribute('data-mode') || searchInput.getAttribute('data-mode') || 'shipping';
            const cityData = {
                city: item.getAttribute('data-city') || '',
                region: item.getAttribute('data-region') || '',
                postcode: item.getAttribute('data-postcode') || '',
                fias: item.getAttribute('data-fias') || '',
                services: [],
                raw: null
            };

            try {
                cityData.services = JSON.parse(decodeURIComponent(item.getAttribute('data-services') || '%5B%5D'));
            } catch (e) {
                cityData.services = [];
            }
            try {
                cityData.raw = JSON.parse(decodeURIComponent(item.getAttribute('data-payload') || '%7B%7D'));
            } catch (e) {
                cityData.raw = null;
            }

            if (mode === 'billing') {
                setCheckoutBillingAddressValues(cityData);
            } else {
                setCheckoutAddressValues(cityData);
            }
            updateWidgetCityData(cityData);
            hideCityTips();
            closeModal();

            const terminalsInput = document.getElementById('wcEslTerminals');
            if (terminalsInput) {
                terminalsInput.value = '[]';
            }

            setLoadingState(true);

            const updateRequest = mode === 'billing'
                ? requestBillingAddressUpdate(cityData)
                : requestShippingAddressUpdate(cityData);

            updateRequest
                .then((response) => {
                    if (!response || response.success !== true) {
                        throw new Error('updateShippingAddress failed');
                    }

                    refreshCheckoutAfterShippingUpdate();

                    // Как в ветке выбора города через подсказки: сразу пересчитываем
                    // виджет для нового НП, иначе список служб (и "Нет доступных
                    // вариантов доставки") обновится только по кнопке выбора.
                    if (mode !== 'billing') {
                        const widgetRoot = document.getElementById('eShopLogisticWidgetCart');
                        if (widgetRoot) {
                            widgetRoot.dataset.paramsLoaded = '';
                            sendWidgetParams(widgetRoot, toWidgetSettlement(cityData));
                        }
                    }

                    document.dispatchEvent(new CustomEvent('wc-esl-city-changed', { detail: cityData }));
                })
                .catch((error) => {
                    console.error('eShopLogistic: failed to update shipping address', error);
                })
                .finally(() => {
                    setLoadingState(false);
                    citySelectionInProgress = false;
                });
        });
    }

    /**
     * Сохранить адрес пункта выдачи в сессию (как в legacy setTerminal).
     */
    function setTerminalAddress(terminalAddress, terminalCode) {
        return fetch(config.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: 'wc_esl_set_terminal_address',
                terminal: terminalAddress,
                terminal_code: terminalCode || '',
                nonce: config.shippingNonce || config.nonce || ''
            })
        }).then(r => r.json());
    }

    /**
     * Ключ корзинного виджета отклонён API: прокси плагина (REST widget-data, widget/client)
     * добавляет в ответ esl_widget_key_rejected и сам запоминает отказ — тогда PHP больше не
     * отдаёт ставку wc_esl_frame_mixed (см. Helpers\WidgetKey). Один раз перезапрашиваем ставки,
     * чтобы пункт «Калькулятор доставки ESL» пропал сразу, без перезагрузки страницы.
     * Ответ только читаем (копию), запрос виджета не меняется.
     */
    let eslKeyRejectHandled = false;

    /**
     * Ключ корзинного виджета отклонён API (config.widgetKeyBlocked со страницы или ответ прокси
     * esl_widget_key_rejected): пункта ESL в ставках нет, поэтому блок виджета (кнопка, описание,
     * загрузка) тоже скрыт, а смена оплаты его не показывает. Пункт ESL снова появился в ставках
     * (отметка истекла, ключ принят) - признак снимается.
     */
    let eslWidgetKeyBlocked = !!config.widgetKeyBlocked;

    // Есть ли ставка wc_esl_frame_mixed в корзине Store API: true / false / null (неизвестно)
    function hasEslRateInCart() {
        try {
            const select = window.wp && window.wp.data && window.wp.data.select('wc/store/cart');
            const data = select && typeof select.getCartData === 'function' ? select.getCartData() : null;
            const packages = data && data.shippingRates;
            if (!Array.isArray(packages)) {
                return null;
            }
            return packages.some(p => (p.shipping_rates || []).some(r =>
                String(r.method_id || '').indexOf('wc_esl_frame') === 0 || String(r.rate_id || '').indexOf('wc_esl_frame') === 0));
        } catch (e) {
            return null;
        }
    }

    function isEslHiddenByKey() {
        if (!eslWidgetKeyBlocked) {
            return false;
        }
        if (hasEslRateInCart() === true) {
            eslWidgetKeyBlocked = false;
            return false;
        }
        return true;
    }

    function installWidgetKeyRejectWatcher() {
        const isWidgetUrl = function (url) {
            const u = (url && typeof url === 'object' && typeof url.url === 'string') ? url.url : url;
            return typeof u === 'string' && u.indexOf('widget-data') !== -1;
        };
        const onResponse = function (text) {
            try {
                if (eslKeyRejectHandled || typeof text !== 'string' || text.indexOf('esl_widget_key_rejected') === -1) {
                    return;
                }
                eslKeyRejectHandled = true;
                eslWidgetKeyBlocked = true;
                console.warn('eShopLogistic: ключ корзинного виджета отклонён API, доставка ESL скрыта');
                refreshCheckoutAfterShippingUpdate();
            } catch (e) {
                // Наблюдатель не должен ломать работу виджета.
            }
        };

        try {
            const origOpen = XMLHttpRequest.prototype.open;
            XMLHttpRequest.prototype.open = function (method, url) {
                try {
                    if (!eslKeyRejectHandled && isWidgetUrl(url)) {
                        this.addEventListener('load', function () {
                            onResponse(String(this.responseText || ''));
                        });
                    }
                } catch (e) {}
                return origOpen.apply(this, arguments);
            };
        } catch (e) {}

        if (typeof window.fetch === 'function') {
            const origFetch = window.fetch;
            window.fetch = function (url) {
                const result = origFetch.apply(this, arguments);
                try {
                    if (!eslKeyRejectHandled && isWidgetUrl(url) && result && typeof result.then === 'function') {
                        result.then(function (response) {
                            if (response && typeof response.clone === 'function') {
                                response.clone().text().then(onResponse, function () {});
                            }
                        }, function () {});
                    }
                } catch (e) {}
                return result;
            };
        }
    }

    /**
     * Принудительно обновить данные checkout для Blocks и legacy.
     */
    function refreshCheckoutAfterShippingUpdate() {
        // Legacy shortcode checkout fallback.
        if (window.jQuery) {
            window.jQuery('body').trigger('update_checkout');
        }

        // WooCommerce Blocks: принудительно перезапросить корзину у Store API,
        // чтобы PHP пересчитал ставки доставки с актуальными данными ESL-сессии.
        try {
            if (window.wp && window.wp.data && typeof window.wp.data.dispatch === 'function') {
                var cartDispatch = window.wp.data.dispatch('wc/store/cart');
                if (!cartDispatch) return;

                // Метод 1: updateCustomerData — надёжно в любой версии WC Blocks.
                // Посылает PATCH /wc/store/v1/cart/update-customer, ответ содержит
                // пересчитанные ставки доставки (включая ESL с обновлённой сессией).
                if (typeof cartDispatch.updateCustomerData === 'function') {
                    var cartSelect = window.wp.data.select('wc/store/cart');
                    var shippingAddress = {};
                    if (cartSelect && typeof cartSelect.getCustomerData === 'function') {
                        var customerData = cartSelect.getCustomerData();
                        if (customerData && customerData.shipping_address) {
                            shippingAddress = customerData.shipping_address;
                        }
                    }
                    cartDispatch.updateCustomerData({ shipping_address: shippingAddress });
                    return;
                }

                // Метод 2: invalidateResolutionForStore (старые версии WC Blocks).
                if (typeof cartDispatch.invalidateResolutionForStore === 'function') {
                    cartDispatch.invalidateResolutionForStore();
                    var checkoutDispatch = window.wp.data.dispatch('wc/store/checkout');
                    if (checkoutDispatch && typeof checkoutDispatch.invalidateResolutionForStore === 'function') {
                        checkoutDispatch.invalidateResolutionForStore();
                    }
                }
            }
        } catch (e) {
            console.warn('eShopLogistic: Blocks store refresh failed', e);
        }
    }

    /**
     * Отправка данных о доставке на сервер.
     */
    function updateShippingData(action, cityData) {
        return fetch(config.ajaxUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: new URLSearchParams({
                action: 'wc_esl_update_shipping',
                data: action,
                city: cityData ? cityData.name : '',
                checkout_context: 'blocks',
                nonce: config.shippingNonce || config.nonce
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
            }
            
            refreshCheckoutAfterShippingUpdate();
            
            const event = new CustomEvent('wc-esl-shipping-updated', {
                detail: { action, cityData, response: data }
            });
            document.dispatchEvent(event);
            
            return data;
        })
        .catch((error) => {
            console.error('eShopLogistic: updateShippingData request failed', error);

            // Даже при ошибке запроса пробуем синхронизировать checkout.
            refreshCheckoutAfterShippingUpdate();

            const event = new CustomEvent('wc-esl-shipping-updated', {
                detail: { action, cityData, error: true }
            });
            document.dispatchEvent(event);

            return null;
        });
    }

    /**
     * Перезагрузка виджета для видимого контейнера
     */
    function reinitWidget(container) {
        if (!container) {
            console.warn('eShopLogistic: Cannot reinit, container is null');
            return;
        }

        
        // Удаляем старый скрипт
        const oldScript = document.querySelector('script[data-esl-widget-sdk="cart"]');
        if (oldScript) {
            oldScript.remove();
        }

        // Сбрасываем флаги
        widgetSdkLoaded = false;
        widgetSdkRequested = false;
        window.widgetInit = false;
        eslWidget = null;
        widgetEventsBound = false;

        // Загружаем SDK заново
        const script = document.createElement('script');
        script.src = 'https://api.esplc.ru/widgets/cart/app.js';
        script.dataset.eslWidgetSdk = 'cart';

            script.onload = () => {
                widgetSdkLoaded = true;
                script.dataset.loaded = '1';
                
                // Даем больше времени на автомонтирование виджета (SDK + Vue mount + init)
                setTimeout(() => {
                    
                    // Устанавливаем флаги и события
                    eslWidget = container;
                    window.widgetInit = true;
                    setupWidgetEvents(container);
                    
                    // Ждем и отправляем параметры
                    setTimeout(() => {
                        if (!container.dataset.paramsLoaded) {
                            sendWidgetParams(container);
                        }
                    }, 1000);
                }, 2000);
            };

        script.onerror = () => {
            console.error('❌ eShopLogistic: Failed to load widget SDK');
            showError('Не удалось загрузить виджет доставки. Обновите страницу или попробуйте позже.');
        };

        document.head.appendChild(script);
    }

    /**
     * Инициализация виджета eShopLogistic
     */
    function initWidget(container) {
        if (widgetInitInProgress) {
            return;
        }

        if (window.widgetInit || eslWidget) {
            return;
        }

        widgetInitInProgress = true;

        widgetInitTries += 1;
        if (widgetInitTries > MAX_WIDGET_INIT_TRIES) {
            console.warn('eShopLogistic: initWidget stopped to avoid infinite loop');
            widgetInitInProgress = false;
            return;
        }

        if (!config.widgetKey) {
            console.error('eShopLogistic: Widget key is missing in config');
            widgetInitInProgress = false;
            return;
        }
        
        if (!config.checkoutFrameEnabled) {
            console.warn('eShopLogistic: Checkout frame is disabled in settings');
            widgetInitInProgress = false;
            return;
        }

        setLoadingState(true);

        // Проверяем, виден ли контейнер
        const isVisible = container && container.offsetParent !== null;
        

        // Загрузка внешнего скрипта виджета.
        if (!widgetSdkLoaded) {
            if (widgetSdkRequested) {
                widgetInitInProgress = false;
                return;
            }

            const existingScript = document.querySelector('script[data-esl-widget-sdk="cart"]');

            if (existingScript && existingScript.dataset.loaded === '1') {
                widgetSdkLoaded = true;
            }

            const script = existingScript || document.createElement('script');

            if (!existingScript) {
                script.src = 'https://api.esplc.ru/widgets/cart/app.js';
                script.dataset.eslWidgetSdk = 'cart';
            }

            widgetSdkRequested = true;

            script.onload = () => {
                widgetSdkRequested = false;
                widgetSdkLoaded = true;
                script.dataset.loaded = '1';
                
                // После загрузки SDK пробуем инициализировать виджет
                setTimeout(() => {
                    widgetInitInProgress = false;
                    initWidget(container);
                }, 100);
            };

            script.onerror = () => {
                widgetSdkRequested = false;
                console.error('eShopLogistic: failed to load widget SDK');
                showError('Не удалось загрузить виджет доставки. Обновите страницу или попробуйте позже.');
            };

            if (!existingScript) {
                document.head.appendChild(script);
            }

            widgetInitInProgress = false;
            return;
        }

        // SDK загружен
        if (widgetSdkLoaded) {

            // Для block checkout повторно запускаем CDN init, так как первичный
            // DOMContentLoaded-хук в SDK мог уже отработать до открытия модалки.
            triggerCdnWidgetInit();
            
            eslWidget = container;
            window.widgetInit = true;
            setupWidgetEvents(container);
            
            // Принудительно диспатчим событие onLoadApp через 1 секунду
            setTimeout(() => {
                if (!container.dataset.paramsLoaded) {
                    const event = new CustomEvent('eShopLogisticWidgetCart:onLoadApp', {
                        bubbles: true
                    });
                    container.dispatchEvent(event);
                }
            }, 1000);
        }

        widgetInitInProgress = false;
    }

    /**
     * Получить данные виджета из DOM
     */
    function getWidgetData() {
        try {
            const offersEl = document.getElementById('widgetOffersEsl');
            const cityEl = document.getElementById('widgetCityEsl');
            const paymentEl = document.getElementById('widgetPaymentEsl');

            const offers = offersEl ? offersEl.value : '';
            let city = {};
            try {
                const cityValue = cityEl ? cityEl.value : '{}';
                city = JSON.parse(cityValue || '{}');
            } catch (e) {
                console.error('Failed to parse city data:', e);
            }
            const payment = paymentEl ? paymentEl.value : '';

            return { offers, city, payment };
        } catch (e) {
            console.error('Failed to get widget data:', e);
            return { offers: '', city: {}, payment: '' };
        }
    }

    /**
     * Получить город для updateShipping как в legacy: приоритет widgetCityEsl.city.
     */
    function getLegacyShippingCityName(widgetData) {
        if (widgetData && widgetData.city) {
            if (widgetData.city.city) {
                return widgetData.city.city;
            }

            if (widgetData.city.name) {
                return widgetData.city.name;
            }
        }

        return getCurrentCheckoutCityName() || '';
    }

    /**
     * Отправить параметры виджету
     */
    function sendWidgetParams(root, settlementOverride = null, silent = false, onlyIfChanged = false) {
        if (root && window.wcEslSenderCities) window.wcEslSenderCities.init(root, () => sendWidgetParams(root));
        if (!root) {
            console.warn('eShopLogistic: Cannot send params, root is null');
            return;
        }
        
        
        try {
            const data = getWidgetData();
            
            if (!data.offers) {
                console.warn('eShopLogistic: missing offers data');
                return;
            }
            
            if (!data.city || !data.city.fias) {
                // Попытка авто-поиска города по значению поля checkout city
                const cityName = getCurrentCheckoutCityName();
                if (cityName && cityName.length >= 2) {
                    searchCity(cityName, function(items) {
                        if (!items || items.length === 0) {
                            console.warn('eShopLogistic: missing city data - widget cannot initialize without city');
                            return;
                        }
                        const best = items[0];
                        const cityData = {
                            city: best.city || best.name || cityName,
                            region: best.region || '',
                            postcode: best.postal_code || best.postcode || '',
                            fias: best.fias || '',
                            services: best.services || [],
                            raw: best
                        };
                        if (!cityData.fias) {
                            console.warn('eShopLogistic: missing city data - widget cannot initialize without city');
                            return;
                        }
                        updateWidgetCityData(cityData);
                        sendWidgetParams(root, settlementOverride || toWidgetSettlement(cityData));
                    });
                } else {
                    console.warn('eShopLogistic: missing city data - widget cannot initialize without city');
                }
                return;
            }

            const paymentId = getCurrentPaymentMethodId();
            const widgetPayment = mapPaymentToWidget(paymentId);

            const params = {
                offers: data.offers,
                payment: widgetPayment
            };

            const settlement = settlementOverride || toWidgetSettlement(data.city);
            const requestParams = window.wcEslSenderCities ? window.wcEslSenderCities.params(params) : params;

            // Город, оплата, товары и город отправителя те же, и расчёт по ним уже дал службы -
            // виджет и так показывает актуальный список, повторный полный расчёт не нужен.
            // Один и тот же НП приходит в двух видах (ответ поиска города при загрузке страницы и
            // данные выбранной подсказки): сравниваем по коду ФИАС, иначе одинаковый город считается
            // изменившимся - параметры встают в очередь, результат расчёта отбрасывается как
            // устаревший и виджет пересчитывает все службы ещё раз. Виджету уходит settlement как есть.
            const settlementKey = settlement && settlement.fias ? { fias: String(settlement.fias) } : settlement;
            const paramsKey = JSON.stringify({ settlement: settlementKey, requestParams });
            if (onlyIfChanged && paramsKey === lastParamsKey && lastParamsServicesOk) {
                return;
            }
            if (paramsKey !== lastParamsKey) {
                lastParamsKey = paramsKey;
                lastParamsServicesOk = false;
            }

            const calcBusy = paramsInFlightKey !== null && Date.now() - paramsInFlightAt < 30000;
            if (calcBusy && paramsKey !== paramsInFlightKey) {
                queuedParams = { root, settlementOverride, silent };
            } else if (!calcBusy) {
                paramsInFlightKey = paramsKey;
                paramsInFlightAt = Date.now();
            }

            if (!silent) {
                showCalcLoader();
            }
            root.dispatchEvent(new CustomEvent('eShopLogisticWidgetCart:updateParamsRequest', {
                detail: {
                    settlement,
                    requestParams
                }
            }));
            
            root.dataset.paramsLoaded = 'true';
        } catch (e) {
            console.error('Failed to send widget params:', e);
        }
    }

    /**
     * Get current payment method ID from legacy and Blocks checkout UIs.
     */
    function getCurrentPaymentMethodId() {
        const selectors = [
            'input[name="payment_method"]:checked',
            '.wc-block-components-payment-methods input[type="radio"]:checked',
            '.wc-block-checkout__payment-method input[type="radio"]:checked',
            'input[name*="payment-method"]:checked',
            'input[id*="payment-method"]:checked',
            'input[id*="wc-payment-method"]:checked',
            'input[id^="radio-control-"]:checked'
        ];

        for (const selector of selectors) {
            const input = document.querySelector(selector);
            if (!input) {
                continue;
            }

            const value = input.value || '';
            if (value) {
                return value;
            }

            if (input.id) {
                return input.id;
            }
        }

        return 'card';
    }

    /**
     * Map checkout payment method id to widget payment code (legacy-compatible).
     */
    function mapPaymentToWidget(paymentId) {
        const paymentInput = document.getElementById('widgetPaymentEsl');
        if (!paymentInput || !paymentInput.value) {
            return paymentId || 'card';
        }

        try {
            const paymentMap = JSON.parse(paymentInput.value);
            if (!paymentMap || typeof paymentMap !== 'object') {
                return paymentId || 'card';
            }

            const currentId = String(paymentId || '');
            for (const [key, mappedValue] of Object.entries(paymentMap)) {
                if (currentId && key.indexOf(currentId) !== -1) {
                    return mappedValue;
                }
            }
        } catch (e) {
            console.warn('eShopLogistic: failed to parse payment map', e);
        }

        return paymentId || 'card';
    }

    /**
     * Check whether payment-based widget recalculation is enabled.
     */
    function isPaymentCalcEnabled() {
        if (config && typeof config.paymentCalc !== 'undefined') {
            return config.paymentCalc === true || config.paymentCalc === 'true' || config.paymentCalc === 1 || config.paymentCalc === '1';
        }

        const paymentCalcInput = document.getElementById('paymentCalc');
        return Boolean(paymentCalcInput);
    }

    /**
     * Собрать payload как в legacy confirm() для сохранения в сессию.
     */
    function buildLegacyShippingFrameData(deliveryData) {
        const eslData = {
            from: window.wcEslSenderCities ? window.wcEslSenderCities.value() : '',
            price: 0,
            time: '',
            name: deliveryData?.service?.name || '',
            key: deliveryData?.service?.code || '',
            mode: deliveryData?.typeDelivery || '',
            address: '',
            terminalAddress: '',
            terminalCode: '',
            comment: '',
            deliveryMethods: '',
            selectPvz: '',
            // Тариф, выбранный покупателем (окно "Выберите тариф" виджета) или тариф по
            // умолчанию — виджет держит его в responseData[тип].tariff. Сохраняется в заказ
            // и подставляется в форму выгрузки (ExportFileds::resolveOrderTariff()).
            tariffCode: '',
            tariffName: ''
        };

        const terminalInput = document.getElementById('terminalEsl');
        if (terminalInput && terminalInput.value) {
            eslData.selectPvz = terminalInput.value;
        }

        if (deliveryData?.service?.comment) {
            eslData.comment = deliveryData.service.comment;
        }

        if (deliveryData?.deliveryMethods) {
            eslData.deliveryMethods = deliveryData.deliveryMethods;
        }

        const responseData = deliveryData?.service?.responseData?.[deliveryData?.typeDelivery];
        if (responseData) {
            if (responseData.price !== undefined) {
                eslData.price = responseData.price;
            }

            if (responseData.time && responseData.time.value !== undefined && responseData.time.unit !== undefined) {
                eslData.time = `${responseData.time.value} ${responseData.time.unit}`;
            }

            if (responseData.comment) {
                eslData.comment += (eslData.comment ? '<br>' : '') + responseData.comment;
            }

            if (responseData.tariff && responseData.tariff.code !== undefined && responseData.tariff.code !== null) {
                eslData.tariffCode = String(responseData.tariff.code);
                eslData.tariffName = responseData.tariff.name || '';
            }
        }

        if (deliveryData?.terminal && typeof deliveryData.terminal === 'object') {
            eslData.terminalCode = deliveryData.terminal.code || '';
            eslData.terminalAddress = deliveryData.terminal.address || '';
            eslData.address = `${deliveryData.terminal.code || ''} ${deliveryData.terminal.address || ''}`.trim();
        }

        return eslData;
    }

    /**
     * Настройка обработчиков событий виджета
     */
    function setupWidgetEvents(container) {
        if (widgetEventsBound) {
            return;
        }

        const root = container || document.getElementById('eShopLogisticWidgetCart');
        if (!root) {
            console.warn('eShopLogistic: Cannot setup events, root not found');
            return;
        }

        widgetEventsBound = true;

        // Фиксируем только реальное пользовательское взаимодействие с виджетом.
        root.addEventListener('pointerdown', () => {
            userInteractedWithWidget = true;
        }, true);

        root.addEventListener('eShopLogisticWidgetCart:onReady', () => {
            setLoadingState(false);
        });

        root.addEventListener('eShopLogisticWidgetCart:onLoadApp', () => {
            setLoadingState(false);
            sendWidgetParams(root);

            // Пока идет автозагрузка/автовыбор, модалку не закрываем.
            suppressCloseOnAutoSelect = true;
        });

        // Дополнительная страховка - если виджет уже инициализирован, попробуем отправить параметры
        if (window.widgetInit && !root.dataset.paramsLoaded) {
            sendWidgetParams(root);
        }

        // Ещё одна страховка с повтором. root.dataset.paramsLoaded фиксирует только
        // факт отправки updateParamsRequest, а не то, что сам SDK был готов её
        // полноценно обработать: на первой загрузке страницы SDK-виджет ещё
        // подгружает свой собственный каталог служб (асинхронно, через свой API) —
        // если наш updateParamsRequest долетает до этого момента, SDK обсчитывает
        // только то немногое, что уже успело подгрузиться (обычно 1 запасная
        // служба, Dostavista), и НЕ пересчитывает список повторно сам по себе.
        // Обычный клик по кнопке "Выбрать способ доставки" срабатывает через
        // несколько секунд после загрузки — этого достаточно, чтобы каталог SDK
        // успел подгрузиться, и повторный (тот же самый) вызов sendWidgetParams
        // внутри клика получает уже полный список. Поэтому здесь повторяем
        // отправку безусловно (а не только пока paramsLoaded пуст) в течение
        // нескольких секунд после монтирования — чтобы хотя бы одна попытка
        // пришлась на момент, когда каталог SDK уже готов, без ожидания клика.
        // Каждая отправка - полный пересчёт всех служб в API, поэтому повторы
        // прекращаются, как только два расчёта подряд дали одинаковое число служб
        // (каталог SDK уже загружен). «Нет служб» в эти секунды может быть
        // промежуточным (каталог SDK ещё не загружен, сбой одного круга расчёта):
        // его не показываем сразу, а ждём результата со службами или конца повторов.
        let paramsRetryAttempts = 0;
        let paramsRetryActive = true;
        let paramsRetryLastCount = null;
        let pendingNotAvailable = false;
        const stopParamsRetry = () => {
            if (!paramsRetryActive) {
                return;
            }
            paramsRetryActive = false;
            clearInterval(paramsRetryInterval);
            if (pendingNotAvailable) {
                pendingNotAvailable = false;
                reportNoServicesAvailable();
            }
        };
        const paramsRetryInterval = setInterval(() => {
            if (window.widgetInit) {
                // Службы уже показаны - повтор идёт фоном, без строки «Рассчитываем…».
                sendWidgetParams(root, null, paramsRetryLastCount > 0);
            }

            paramsRetryAttempts += 1;
            if (paramsRetryAttempts >= 6) {
                // Ответ на последнюю отправку ещё может прийти - он обработается как обычно.
                stopParamsRetry();
            }
        }, 1000);

        function handleServiceChange(deliveryData, isExplicitSelection = false) {
            const hasTerminalSelection = Boolean(
                deliveryData?.terminal &&
                typeof deliveryData.terminal === 'object' &&
                (deliveryData.terminal.code || deliveryData.terminal.address)
            );

            const shippingTerminal = document.getElementById('wc_esl_shipping_terminal');
            const shippingTerminalField = document.getElementById('wc_esl_shipping_terminal_field');
            const doorButton = document.getElementById('buttonModalDoor');

            if (hasTerminalSelection) {
                const terminalAddress = deliveryData.terminal.address || '';
                if (shippingTerminal) shippingTerminal.value = terminalAddress;
                if (shippingTerminalField) shippingTerminalField.style.display = '';
            } else {
                // Legacy flow: ранее выбранный terminal больше не действителен.
                // Для ПВЗ-службы без выбранного пункта поле оставляем видимым и
                // пустым (как в шорткодном режиме) — покупатель видит, что пункт
                // нужно выбрать; для door — скрываем.
                if (shippingTerminal) shippingTerminal.value = '';
                if (shippingTerminalField) {
                    shippingTerminalField.style.display = deliveryData?.typeDelivery === 'terminal' ? '' : 'none';
                }
            }

            if (deliveryData?.typeDelivery) {
                window.keyDelivery = deliveryData.typeDelivery;
                window.keyDeliveryResolved = true;

                // Legacy flow: кнопка door доступна только для door-режима.
                if (doorButton) {
                    doorButton.style.display = window.keyDelivery === 'door' ? '' : 'none';
                }
            }

            // Для Blocks переключаем состояние адресных полей сразу после выбора
            // сервиса в виджете, даже если shipping method формально не изменился.
            const nextDeliveryType = deliveryData?.typeDelivery || (hasTerminalSelection ? 'terminal' : 'door');

            // ВАЖНО: значение поля адреса (setInputValue) трогаем ТОЛЬКО при явном
            // подтверждённом выборе службы (onSelectedService), а не при каждом
            // onBalloonOpen. SDK виджета при пересчёте цен на модалке вызывает
            // onBalloonOpen для КАЖДОЙ карточки службы по очереди (и door, и
            // terminal), не только для той, что выбрал пользователь - поэтому
            // здесь нельзя опираться на предыдущий тип доставки для принятия
            // решения о зачистке поля, иначе поле стирается прямо во время
            // открытия модалки/пересчёта, ещё до явного выбора.
            if (!isExplicitSelection) {
                if (nextDeliveryType === 'terminal' || nextDeliveryType === 'door') {
                    toggleAddressFields(nextDeliveryType !== 'terminal');
                }
                return hasTerminalSelection;
            }

            if (nextDeliveryType === 'terminal') {
                const shippingAddressEl = getFieldElement(['shipping_address_1', 'shipping-address_1']);
                const currentValue = (shippingAddressEl?.value || '').trim();

                // Перед тем как занять поле плейсхолдером/адресом ПВЗ, откладываем
                // то, что там было - если это не наш же предыдущий автозаполненный
                // текст, значит это реальный адрес курьерской доставки (введён
                // покупателем или подгружен с сервера), и его нужно вернуть при
                // обратном переключении на door, а не оставлять пустым.
                const isOwnPreviousValue = lastAutoFilledAddressValue !== null
                    && currentValue === lastAutoFilledAddressValue.trim();
                if (currentValue !== '' && !isOwnPreviousValue) {
                    savedDoorAddressValue = currentValue;
                }

                const terminalAddressValue = (deliveryData?.terminal?.address || shippingTerminal?.value || '').trim();
                const valueToSet = terminalAddressValue || 'Пункт выдачи';

                // В Blocks address_1 остаётся обязательным в checkout store,
                // поэтому для terminal перед отключением проставляем значение.
                setInputValue(shippingAddressEl, valueToSet);
                lastAutoFilledAddressValue = valueToSet;
                fillMissingShippingPostcodeFromWidgetData();
                clearAddressFieldError();
                toggleAddressFields(false);
            } else if (nextDeliveryType === 'door') {
                toggleAddressFields(true);

                const shippingAddressEl = getFieldElement(['shipping_address_1', 'shipping-address_1']);
                const currentValue = (shippingAddressEl?.value || '').trim();

                // Заменяем поле, только если в нём осталось то, что ТУДА ЖЕ ранее
                // записал наш собственный код для terminal-режима (плейсхолдер/адрес
                // ПВЗ), либо оно уже пустое. lastConfirmedDeliveryType/window.keyDelivery
                // как признак "мы уже были в door" ненадёжны: это переменные в памяти
                // вкладки, которые сбрасываются при каждой перезагрузке страницы, а SDK
                // виджета на монтировании сам авто-выбирает самую дешёвую службу и шлёт
                // onSelectedService — из-за чего страница с уже сохранённым (с прошлой
                // загрузки) адресом стирала его же при первой же авто-инициализации.
                // Сверка с реальным значением поля работает независимо от перезагрузок:
                // если там настоящий адрес (введённый покупателем или подгруженный с
                // сервера), не трогаем его.
                const isLeftoverPlaceholder = currentValue === ''
                    || (lastAutoFilledAddressValue !== null && currentValue === lastAutoFilledAddressValue.trim());

                if (isLeftoverPlaceholder) {
                    // Восстанавливаем адрес, отложенный при переходе в terminal
                    // (если он был), вместо того чтобы оставлять поле пустым.
                    setInputValue(shippingAddressEl, savedDoorAddressValue || '');
                    clearAddressFieldError();
                }

                lastAutoFilledAddressValue = null;
            }

            return hasTerminalSelection;
        }

        // Кнопка выбора службы бессмысленна, когда вариантов нет: модалка виджета
        // покажет только пустые карточки "Нет вариантов доставки".
        function setChooseButtonVisible(visible) {
            const rootBlock = root.closest('.wc-esl-checkout-shipping-block') || document;
            rootBlock.querySelectorAll('.wc-esl-terminals__button').forEach((button) => {
                button.style.display = visible ? '' : 'none';
            });
        }

        function handleServicesLoadedState(services = [], isNotAvailable = false) {
            const rootBlock = root.closest('.wc-esl-checkout-shipping-block') || document;
            const desc = rootBlock.querySelector('.esl_desct_delivery');
            if (!desc) {
                return;
            }

            // <p> может быть заменён целиком (например, сообщением при смене оплаты).
            let descText = desc.querySelector('p');
            if (!descText) {
                descText = document.createElement('p');
                desc.appendChild(descText);
            }

            // Разметку "Всего доступно N служб доставки: ..." запоминаем один раз, чтобы
            // вернуть её после состояния "нет вариантов", где остаётся только сообщение.
            if (!desc.dataset.eslTemplate && descText.querySelector('.count')) {
                desc.dataset.eslTemplate = descText.innerHTML;
            }

            if (isNotAvailable) {
                setEslServiceState('unavailable');
                descText.textContent = 'Нет доступных вариантов доставки.';
                desc.style.display = '';
                setChooseButtonVisible(false);
                return;
            }

            if (!Array.isArray(services) || services.length === 0) {
                return;
            }

            if (eslServiceState !== 'selected') {
                setEslServiceState('available');
            }

            if (!descText.querySelector('.count')) {
                descText.innerHTML = desc.dataset.eslTemplate
                    || 'Всего доступно <span class="count"></span> <span class="countText"></span> доставки:<br><span class="addText"></span>';
            }

            const countEl = descText.querySelector('.count');
            const countTextEl = descText.querySelector('.countText');
            const addTextEl = descText.querySelector('.addText');

            if (!countEl || !countTextEl || !addTextEl) {
                return;
            }

            const count = services.length;
            const countText = count <= 1 ? 'служба' : (count < 5 ? 'службы' : 'служб');
            const nameDelivery = services
                .map((service) => (service && service.name ? service.name : ''))
                .filter(Boolean)
                .join(', ');

            countEl.textContent = String(count);
            countTextEl.textContent = countText;
            addTextEl.textContent = nameDelivery || 'Выбран самый дешевый вариант.';
            desc.style.display = '';
            setChooseButtonVisible(true);
        }

        // Как в legacy: фиксируем хеш карточки из onBalloonOpen.
        root.addEventListener('eShopLogisticWidgetCart:onBalloonOpen', (event) => {
            const balloonHash = getServiceSignature(event.detail);

            // Legacy flow: обновляем UI (включая buttonModalDoor)
            // уже на этапе открытия карточки сервиса.
            handleServiceChange(event.detail);

            // В фазе автоинициализации фиксируем первый baseline-хеш.
            if (suppressCloseOnAutoSelect && !hashSelectService) {
                hashSelectService = balloonHash;
            }
        });

        // Когда список сервисов загружен, считаем фазу авто-инициализации завершенной.
        root.addEventListener('eShopLogisticWidgetCart:onAllServicesLoaded', (event) => {
            if (flushQueuedParams()) {
                return;
            }
            suppressCloseOnAutoSelect = false;
            pendingNotAvailable = false;
            lastParamsServicesOk = Array.isArray(event.detail) && event.detail.length > 0;
            hideCalcLoader();
            handleServicesLoadedState(event.detail, false);

            if (paramsRetryActive) {
                const count = Array.isArray(event.detail) ? event.detail.length : 0;
                if (paramsRetryLastCount !== null && count === paramsRetryLastCount) {
                    stopParamsRetry();
                }
                paramsRetryLastCount = count;
            }
        });

        // НП, для которого серверу уже сообщено "нет доступных служб" —
        // чтобы не слать повторно при каждом пересчёте виджета.
        let notAvailableReportedCity = null;

        function reportNoServicesAvailable() {
            hideCalcLoader();
            handleServicesLoadedState([], true);

            // В этот НП никто не доставляет: сбрасываем на сервере выбор с прошлого
            // расчёта, иначе в ставке остаются служба и цена предыдущего НП.
            const cityName = getLegacyShippingCityName(getWidgetData());
            const from = window.wcEslSenderCities ? window.wcEslSenderCities.value() : '';
            if (notAvailableReportedCity === cityName + '|' + from) {
                return;
            }
            notAvailableReportedCity = cityName + '|' + from;

            const shippingTerminal = document.getElementById('wc_esl_shipping_terminal');
            if (shippingTerminal) shippingTerminal.value = '';

            updateShippingData(JSON.stringify({ notAvailable: 1, from }), { name: cityName });
        }

        root.addEventListener('eShopLogisticWidgetCart:onNotAvailableServices', () => {
            if (flushQueuedParams()) {
                return;
            }
            lastParamsServicesOk = false;
            if (paramsRetryActive) {
                // Пока каталог SDK не загружен, он отвечает «нет служб» сразу, без
                // запросов, и может сделать это несколько раз подряд - решение
                // откладывается до результата со службами или до конца повторов.
                pendingNotAvailable = true;
                paramsRetryLastCount = null;
                return;
            }
            reportNoServicesAvailable();
        });

        // Если это событие не приходит у конкретной версии SDK - fallback.
        setTimeout(() => {
            suppressCloseOnAutoSelect = false;
        }, 3000);

        root.addEventListener('eShopLogisticWidgetCart:onSelectedService', (event) => {
            if (window.wcEslSenderCities?.isChanging()) return;
            // Покупатель сам выбрал службу - каталог SDK загружен, повторы больше не нужны,
            // а следующий результат (в т.ч. «нет служб») уже не промежуточный.
            if (userInteractedWithWidget) {
                stopParamsRetry();
                // Выбор в окне - виджет уже показал результат, расчёт не идёт: отложенные
                // параметры (если есть) отправляем сейчас, следующий ответ - уже по ним.
                flushQueuedParams();
            }
            const deliveryData = event.detail;
            const responseData = deliveryData?.service?.responseData?.[deliveryData?.typeDelivery];

            if (!responseData) {
                // Тариф для этого типа доставки ещё не посчитан (например, курьер ждёт
                // ввода адреса) — не сохраняем это как выбор, иначе в сессию уйдёт
                // подтверждённая ставка с ценой 0, которая переживёт перезагрузку страницы.
                console.warn('ESL: нет данных тарифа для "' + (deliveryData?.typeDelivery || '') + '", выбор пропущен');
                return;
            }

            notAvailableReportedCity = null;
            setEslServiceState('selected');

            const selectedHash = getServiceSignature(deliveryData);
            const frameData = buildLegacyShippingFrameData(deliveryData);
            const hasTerminalSelection = handleServiceChange(deliveryData, true);

            const widgetData = getWidgetData();
            const cityName = getLegacyShippingCityName(widgetData);

            // Если baseline ещё не зафиксирован, делаем это при первом выборе
            // (типично это авто-выбор единственного доступного варианта).
            if (!hashSelectService) {
                hashSelectService = selectedHash;
            }

            // Legacy flow: сохранить terminal_location в сессию через тот же AJAX что и legacy.
            setLoadingState(true);

            const persistTerminalSelection = (hasTerminalSelection && deliveryData?.terminal)
                ? setTerminalAddress(
                    deliveryData.terminal.address || '',
                    deliveryData.terminal.code || ''
                ).catch(() => ({ success: false }))
                : Promise.resolve({ success: true });

            persistTerminalSelection.then(() => updateShippingData(JSON.stringify(frameData), { name: cityName })).then(() => {
                setLoadingState(false);

                // Для terminal: закрываем модалку при любом явном выборе (не в suppress-окне).
                // Хеш-сравнение использовалось только для door, но для terminal пользователь
                // всегда явно нажимает "Забрать отсюда" — закрываем безусловно.
                // userInteractedWithWidget позволяет закрыть даже если suppressCloseOnAutoSelect ещё true,
                // но пользователь явно кликнул по виджету (pointerdown зафиксирован).
                const canCloseModal = (!suppressCloseOnAutoSelect || userInteractedWithWidget) && hasTerminalSelection;

                if (canCloseModal) {
                    const modal = document.getElementById('modal-esl-frame');
                    if (modal) {
                        setEslModalVisible(modal, false);
                    }
                }

                // Обновляем baseline при каждом выборе.
                hashSelectService = selectedHash;
            });
        });

        root.addEventListener('eShopLogisticWidgetCart:onError', (event) => {
            console.error('❌ Widget error:', event.detail);
            showError('Ошибка загрузки данных о доставке');
            setLoadingState(false);
        });

        root.addEventListener('eShopLogisticWidgetCart:onInvalidName', () => {
            console.error('❌ Invalid city name');
            showError('Неверное название города');
            setLoadingState(false);
        });

        root.addEventListener('eShopLogisticWidgetCart:onInvalidCity', () => {
            console.error('❌ Invalid city');
            errorCity++;
            if (errorCity < 2 && eslWidget && eslWidget.run) {
                setTimeout(() => eslWidget.run('city'), 2000);
            } else {
                hideCalcLoader();
                showError('Неверно указан город');
            }
        });

        // SDK шлёт это вместо onNotAvailableServices, когда у НП пустой список служб
        // (ни одна служба аккаунта туда не доставляет). Это тот же случай "нет
        // доставки": showError() здесь прятал блок с кнопкой и описанием целиком,
        // а подсказку тут же скрывал updateCityGateUI() — покупатель не видел ничего,
        // и в сессии оставался выбор с прошлого НП.
        root.addEventListener('eShopLogisticWidgetCart:onInvalidServices', () => {
            if (flushQueuedParams()) {
                return;
            }
            lastParamsServicesOk = false;
            console.warn('eShopLogistic: invalid services (no services for settlement)');
            setLoadingState(false);
            toggleTerminals(true, 'shipping');
            reportNoServicesAvailable();
        });
    }

    /**
     * Показать сообщение об ошибке
     */
    function showError(message) {
        setLoadingState(false);
        
        const errorContainer = document.getElementById('tips-city-container');
        if (errorContainer) {
            errorContainer.innerHTML = message;
            errorContainer.style.display = 'block';
        }

        // Скрыть терминалы
        toggleTerminals(false, 'shipping');
    }

    /**
     * Показать/скрыть модалку выбора служб доставки без display:none и без
     * visibility:hidden. #eShopLogisticWidgetCart живёт внутри этой модалки,
     * и SDK виджета явно проверяет реальную видимость контейнера (подтверждено
     * логами: сначала display:none, потом visibility:hidden — оба варианта
     * SDK на загрузке страницы всё равно досчитывал только 1 запасную службу
     * (Dostavista); полный список появлялся лишь после клика по кнопке,
     * который переключает именно на visibility:visible). checkVisibility()-
     * подобная проверка в SDK, судя по всему, учитывает display и visibility,
     * но не opacity — поэтому прячем модалку через opacity:0 (CSS-видимость
     * "visible" сохраняется) + pointer-events:none, и SDK досчитывает полный
     * список сразу, не дожидаясь открытия модалки пользователем.
     */
    function setEslModalVisible(modal, visible) {
        modal.style.display = 'block';
        modal.style.opacity = visible ? '1' : '0';
        modal.style.pointerEvents = visible ? 'auto' : 'none';
    }

    /**
     * Инициализация модального окна
     */

    function initModal() {
        const modal = document.getElementById('modal-esl-frame');
        if (!modal) return;

        // Move modal to document.body to escape WooCommerce Blocks stacking contexts
        // that would otherwise render above position:fixed z-index:9999 elements.
        if (modal.parentElement !== document.body) {
            document.body.appendChild(modal);
        }

        // Legacy behavior: modal must stay hidden until user explicitly opens it
        // (see setEslModalVisible for why this isn't display:none).
        setEslModalVisible(modal, false);

        const closeButton = modal.querySelector('.close_modal_window');
        const doorButton = document.getElementById('buttonModalDoor');

        const closeModal = () => {
            setEslModalVisible(modal, false);
        };

        if (closeButton) {
            closeButton.addEventListener('click', closeModal);
        }

        if (doorButton) {
            doorButton.addEventListener('click', closeModal);
        }

        window.addEventListener('click', (event) => {
            if (event.target === modal) {
                closeModal();
            }
        });

        // Кнопки открытия модального окна
        const triggerButtons = document.querySelectorAll('.wc-esl-terminals__button');
        triggerButtons.forEach(button => {
            button.addEventListener('click', () => {
                setEslModalVisible(modal, true);

                // При открытии модалки сразу синхронизируем видимость door-кнопки
                // с текущим режимом, чтобы она не ждала следующего события виджета.
                if (doorButton) {
                    doorButton.style.display = window.keyDelivery === 'door' ? '' : 'none';
                }

                userInteractedWithWidget = false;
                suppressCloseOnAutoSelect = true;
                hashSelectService = '';
                
                // После открытия модального окна инициализируем виджет
                if (config.checkoutFrameEnabled) {
                    const widgetContainer = document.getElementById('eShopLogisticWidgetCart');
                    if (widgetContainer) {
                        // Даём время на отрисовку модального окна
                        setTimeout(() => {
                            // Виджет уже загружен и работает (обычно — с самой загрузки
                            // страницы): полный reinitWidget() здесь сносит уже готовый
                            // SDK и запускает новый экземпляр с нуля, из-за чего повторный
                            // поиск города/служб может не успеть завершиться до конца и
                            // показать неполный список (например, только Dostavista) —
                            // именно поэтому раньше требовался повторный ввод города.
                            // Если виджет уже жив — просто обновляем ему параметры.
                            if (widgetSdkLoaded && window.widgetInit && eslWidget) {
                                sendWidgetParams(widgetContainer, null, false, true);
                            } else {
                                reinitWidget(widgetContainer);
                            }
                        }, 100);
                    }
                }
            });
        });

        // No auto-open in Blocks.

        updateCityGateUI();
        patchUncalculatedShippingTotal();
    }

    /**
     * Обработка изменения способа доставки
     */
    function handleShippingMethodChange() {
        const currentMethod = getCurrentShippingMethod();
        const isEshop = isEshopMethod(currentMethod);
        const deliveryType = getDeliveryType(currentMethod);
        const hasEslBlock = document.querySelector('.wc-esl-checkout-shipping-block');
        const methodChanged = currentMethod !== lastHandledShippingMethod;

        updateCityGateUI();
        patchUncalculatedShippingTotal();

        // Очищаем выбранный терминал только при фактической смене метода доставки.
        // Иначе updated_checkout/перерендеры WooCommerce стирают уже выбранный ПВЗ.
        if (methodChanged) {
            const shippingTerminal = document.getElementById('wc_esl_shipping_terminal');
            const shippingTerminalField = document.getElementById('wc_esl_shipping_terminal_field');
            if (shippingTerminal) {
                shippingTerminal.value = '';
            }
            if (shippingTerminalField) {
                shippingTerminalField.style.display = 'none';
            }
        }

        // Для Gutenberg блока: по умолчанию кнопка видна (блок специально для eShopLogistic)
        // Скрываем только если явно выбран другой (не ESL) метод доставки.
        //
        // Раньше сюда же добавлялось `|| deliveryType === 'door'` — но, в отличие от
        // legacy-чекаута (changeVisibleElements() в checkout_frame_v2.js), где при door
        // прячется #wc-esl-terminals-wrap-button-shipping, но взамен показывается
        // #wc-esl-terminals-wrap-button-billing, в блочном чекауте это единственная
        // кнопка-триггер модалки (см. GutenbergBlock.php). Скрыв её на door, пользователь
        // терял единственный способ повторно открыть виджет и сменить способ доставки.
        if (hasEslBlock) {
            const hiddenByKey = isEslHiddenByKey();
            const shouldHideTerminals = (currentMethod && !isEshop) || hiddenByKey;
            const shouldShowTerminals = !shouldHideTerminals;
            if (hiddenByKey) {
                hideCalcLoader();
            }

            toggleTerminals(shouldShowTerminals, 'shipping');

            if (shouldShowTerminals) {
                // Управление видимостью полей адреса в зависимости от типа доставки
                if (deliveryType === 'terminal') {
                    toggleAddressFields(false);
                } else {
                    toggleAddressFields(true);
                }
            } else {
                toggleAddressFields(true);
            }
            lastHandledShippingMethod = currentMethod;
            return;
        }

        // Fallback без блока: работаем только с shipping-режимом.
        if (!currentMethod) {
            return;
        }

        if (isEshop && deliveryType === 'terminal') {
            toggleAddressFields(false);
            toggleTerminals(true, 'shipping');
        } else if (isEshop && deliveryType === 'door') {
            toggleAddressFields(true);
            toggleTerminals(false, 'shipping');
        } else {
            toggleAddressFields(true);
            toggleTerminals(false, 'shipping');
        }

        lastHandledShippingMethod = currentMethod;
    }

    /**
     * Инициализация блока checkout shipping
     */
    function initCheckoutShippingBlock() {
        const blocks = document.querySelectorAll('.wc-esl-checkout-shipping-block');
        
        blocks.forEach(block => {
            if (block.dataset.initialized) return;
            block.dataset.initialized = 'true';

            // Корзинный виджет выключен — инициализацию виджета и модала пропускаем,
            // кнопку обрабатывает yandex-map.js через #wcEslTerminals
            if (!config.checkoutFrameEnabled) {
                handleShippingMethodChange();
                setupAddressSelectionForBlocks();
                setupCityModalForBlocks();
                return;
            }

            // Используем контейнер, отрисованный PHP (совместимо с legacy-разметкой).
            const widgetContainer = block.querySelector('#eShopLogisticWidgetCart');
            if (!widgetContainer) {
                console.warn('eShopLogistic: Widget container #eShopLogisticWidgetCart not found');
                return;
            }

            // Legacy-поведение: инициализация виджета сразу при загрузке страницы.
            initWidget(widgetContainer);

            // Инициализировать модальное окно
            initModal();

            // Синхронизировать видимость кнопки ПВЗ с уже выбранным (восстановленным
            // из сессии) способом доставки — иначе кнопка остаётся скрытой до первого
            // ручного клика по radio, хотя нужный ESL-метод уже выбран. Список radio
            // от WooCommerce Blocks рендерится React'ом асинхронно и может ещё не
            // существовать в момент первого вызова, поэтому повторяем несколько раз.
            let syncAttempts = 0;
            const syncInterval = setInterval(() => {
                handleShippingMethodChange();
                syncAttempts += 1;
                if (syncAttempts >= 6) {
                    clearInterval(syncInterval);
                }
            }, 500);
        });
    }

    function ensureCheckoutShippingBlockInit() {
        let attempts = 0;
        const maxAttempts = 10;
        const retryMs = 500;

        const retry = () => {
            initCheckoutShippingBlock();
            attempts += 1;

            if (attempts < maxAttempts) {
                setTimeout(retry, retryMs);
            }
        };

        retry();
    }

    /**
     * Отслеживание изменений методов доставки (для WooCommerce Blocks)
     */
    function setupShippingMethodObserver() {
        // Отслеживание изменений через нативные события
        document.addEventListener('change', function(e) {
            const target = e.target;
            if (target && target.matches && (
                target.matches('input[name^="shipping_method"]') ||
                target.matches('input[name*="shipping-rate"]') ||
                target.matches('input[name*="radio-control"]') ||
                target.matches('.wc-block-components-radio-control__input')
            )) {
                setTimeout(() => handleShippingMethodChange(), 100);
            }
        }, true);

        // MutationObserver для отслеживания изменений в DOM (для React-компонентов)
        const observer = new MutationObserver(function(mutations) {
            let shouldUpdate = false;
            
            mutations.forEach(function(mutation) {
                if (mutation.type === 'attributes' && 
                    mutation.attributeName === 'checked' &&
                    mutation.target.matches &&
                    mutation.target.matches('input[type="radio"]')) {
                    shouldUpdate = true;
                }
            });
            
            if (shouldUpdate) {
                setTimeout(() => handleShippingMethodChange(), 100);
            }
        });

        // Наблюдаем за контейнером способов доставки
        const shippingContainer = document.querySelector('.wc-block-components-shipping-rates-control') ||
                                  document.querySelector('.wc-block-checkout__shipping-option') ||
                                  document.querySelector('[data-block-name="woocommerce/checkout-shipping-methods-block"]') ||
                                  document.querySelector('.wp-block-woocommerce-checkout-shipping-method-block');
        
        if (shippingContainer) {
            observer.observe(shippingContainer, {
                attributes: true,
                attributeFilter: ['checked'],
                subtree: true
            });
        }
    }

    /**
     * Подписка на события WooCommerce
     */
    function subscribeToWooEvents() {
        if (window.jQuery) {
            const $ = window.jQuery;
            let paymentRefreshLock = false;

            const handlePaymentChangeForWidget = () => {
                if (!isPaymentCalcEnabled() || paymentRefreshLock) {
                    return;
                }

                paymentRefreshLock = true;

                const applyPaymentUpdate = () => {
                    const widgetRoot = document.getElementById('eShopLogisticWidgetCart');
                    if (!widgetRoot) {
                        paymentRefreshLock = false;
                        return;
                    }
                    // Ключ отклонён - пункта ESL нет, пересчитывать и показывать нечего
                    if (isEslHiddenByKey()) {
                        paymentRefreshLock = false;
                        handleShippingMethodChange();
                        return;
                    }

                    widgetRoot.dataset.paramsLoaded = '';
                    sendWidgetParams(widgetRoot);

                    const shippingTerminal = document.getElementById('wc_esl_shipping_terminal');
                    const shippingTerminalField = document.getElementById('wc_esl_shipping_terminal_field');
                    if (shippingTerminal) shippingTerminal.value = '';
                    if (shippingTerminalField) shippingTerminalField.style.display = 'none';

                    const desc = document.querySelector('.esl_desct_delivery');
                    if (desc) {
                        desc.innerHTML = '<p>Информация о доставке была обновлена, пожалуйста, выберите подходящий вариант доставки.</p>';
                        desc.style.display = '';
                    }

                    paymentRefreshLock = false;
                };

                // Legacy flow: wait until checkout refresh completes.
                $('body').one('updated_checkout', function() {
                    applyPaymentUpdate();
                });

                // Blocks fallback where updated_checkout may not fire.
                setTimeout(() => {
                    applyPaymentUpdate();
                }, 700);
            };

            // Обновление чекаута
            $('body').on('updated_checkout', function() {
                handleShippingMethodChange();
            });

            // Изменение способа доставки
            $(document).on('change', 'input[name^="shipping_method"]', function() {
                handleShippingMethodChange();
            });

            // Изменение способа оплаты
            $(document).on('change', 'input[name="payment_method"]', function() {
                handlePaymentChangeForWidget();
            });

            // Blocks checkout payment radios.
            document.addEventListener('change', function(e) {
                const target = e.target;
                if (!target || !target.matches) {
                    return;
                }

                if (
                    target.matches('.wc-block-components-payment-methods input[type="radio"]') ||
                    target.matches('.wc-block-checkout__payment-method input[type="radio"]') ||
                    target.matches('input[name*="payment-method"]') ||
                    target.matches('input[id*="wc-payment-method"]') ||
                    target.matches('input[id^="radio-control-wc-payment-method"]')
                ) {
                    handlePaymentChangeForWidget();
                }
            }, true);
        }
    }

    /**
     * Основная инициализация
     */
    function init() {
        initDefaultDelivery();
        ensureCheckoutShippingBlockInit();
        setupAddressSelectionForBlocks();
        setupCityModalForBlocks();
        setupShippingMethodObserver();
        installWidgetKeyRejectWatcher();
        subscribeToWooEvents();
        handleShippingMethodChange();
        setupUseForBillingCheckbox();
        scheduleInitialCityAutoConfirm();

        document.addEventListener('wc-esl-city-changed', () => {
            updateCityGateUI();
            patchUncalculatedShippingTotal();
        });

        // Итоги доставки и список способов доставки — отдельные React-блоки WC Blocks,
        // перерисовывающиеся асинхронно при каждом обновлении корзины/адреса, поэтому
        // одноразовой подмены при инициализации недостаточно.
        setInterval(() => {
            updateCityGateUI();
            patchUncalculatedShippingTotal();
        }, 800);
    }

    /**
     * Синхронизация ESL-сессии при переключении чекбокса
     * «Использовать этот адрес для выставления счетов» в WC Blocks.
     */
    function setupUseForBillingCheckbox() {
        // Защита от двойного срабатывания сразу из нескольких механизмов обнаружения
        var _lastToggle = 0;

        function onCheckboxToggle(useShippingAsBilling) {
            var now = Date.now();
            if (now - _lastToggle < 500) return;
            _lastToggle = now;

            setTimeout(function () {
                var shippingCityEl = getCheckoutCityElement();
                if (!shippingCityEl || !shippingCityEl.value) return;

                var cityInputEl = document.getElementById('widgetCityEsl');
                var shippingStateEl = getFieldElement(['shipping_state', 'shipping-state']);
                var shippingPostcodeEl = getFieldElement(['shipping_postcode', 'shipping-postcode']);

                var shippingCityData = {
                    city: shippingCityEl.value,
                    region: shippingStateEl ? shippingStateEl.value : '',
                    postcode: shippingPostcodeEl ? shippingPostcodeEl.value : '',
                    fias: '',
                    services: []
                };

                if (cityInputEl && cityInputEl.value) {
                    try {
                        var parsed = JSON.parse(cityInputEl.value);
                        if (parsed && parsed.city === shippingCityEl.value) {
                            var fieldPostcode = shippingCityData.postcode;
                            shippingCityData = Object.assign({}, shippingCityData, parsed);
                            // Пустой postcode из widgetCityEsl не должен затирать индекс из поля.
                            shippingCityData.postcode = shippingCityData.postcode || fieldPostcode;
                        }
                    } catch (ex) {}
                }


                var billingUpdatePromise;
                if (useShippingAsBilling) {
                    setCheckoutBillingAddressValues(shippingCityData);
                    billingUpdatePromise = requestBillingAddressUpdate(shippingCityData);
                } else {
                    var billingCityEl = getCheckoutBillingCityElement();
                    var billingStateEl = getFieldElement(['billing_state', 'billing-state']);
                    var billingPostcodeEl = getFieldElement(['billing_postcode', 'billing-postcode']);
                    billingUpdatePromise = requestBillingAddressUpdate({
                        city: billingCityEl && billingCityEl.value ? billingCityEl.value : shippingCityData.city,
                        region: billingStateEl ? billingStateEl.value : '',
                        postcode: billingPostcodeEl ? billingPostcodeEl.value : '',
                        fias: '',
                        services: []
                    });
                }

                Promise.all([
                    requestShippingAddressUpdate(shippingCityData),
                    billingUpdatePromise
                ]).then(function () {
                    document.dispatchEvent(new CustomEvent('wc-esl-city-changed', { detail: shippingCityData }));
                    if (eslWidget) {
                        sendWidgetParams(eslWidget, toWidgetSettlement(shippingCityData));
                    }
                    refreshCheckoutAfterShippingUpdate();
                });
            }, 300);
        }

        // Ставки пересчитаны: пункт ESL пропал/появился при отклонённом ключе - обновить видимость блока
        if (window.wp && window.wp.data && typeof window.wp.data.subscribe === 'function') {
            var _prevEslRate = null;
            window.wp.data.subscribe(function () {
                try {
                    if (!eslWidgetKeyBlocked && _prevEslRate === null) return;
                    var has = hasEslRateInCart();
                    if (has === null || has === _prevEslRate) return;
                    _prevEslRate = has;
                    handleShippingMethodChange();
                } catch (ex) {}
            });
        }

        // Механизм 1: wp.data.subscribe — надёжно если WC Blocks 7+ и функция существует
        if (window.wp && window.wp.data && typeof window.wp.data.subscribe === 'function') {
            var _prev = null, _init = false;
            window.wp.data.subscribe(function () {
                try {
                    var store = window.wp.data.select('wc/store/checkout');
                    if (!store || typeof store.getUseShippingAsBilling !== 'function') return;
                    var val = !!store.getUseShippingAsBilling();
                    if (!_init) { _prev = val; _init = true; return; }
                    if (val === _prev) return;
                    _prev = val;
                    onCheckboxToggle(val);
                } catch (ex) {}
            });
        }

        // Механизм 2: MutationObserver — следим за видимостью billing-city поля.
        // Работает независимо от версии WC Blocks и имён классов.
        // Когда billing-поля скрыты → "use shipping as billing" включён.
        function isNodeVisible(el) {
            var node = el;
            while (node && node !== document.documentElement) {
                if (!node.nodeType || node.nodeType !== 1) break;
                var cs = window.getComputedStyle(node);
                if (cs.display === 'none' || cs.visibility === 'hidden') return false;
                if (node.getAttribute('aria-hidden') === 'true') return false;
                if (node.hasAttribute('hidden')) return false;
                node = node.parentElement;
            }
            return true;
        }

        function isBillingCityVisible() {
            var el = getCheckoutBillingCityElement();
            return el ? isNodeVisible(el) : false;
        }

        var _prevBillingVisible = null;
        var _mutationThrottle = false;
        var _billingObserver = null;

        function setupMutationObserver() {
            if (_billingObserver) return;
            var checkout = document.querySelector('.wp-block-woocommerce-checkout, .wc-block-checkout');
            if (!checkout) return;

            _prevBillingVisible = isBillingCityVisible();

            _billingObserver = new MutationObserver(function () {
                if (_mutationThrottle) return;
                _mutationThrottle = true;
                setTimeout(function () {
                    _mutationThrottle = false;
                    var nowVisible = isBillingCityVisible();
                    if (_prevBillingVisible === null) { _prevBillingVisible = nowVisible; return; }
                    if (nowVisible === _prevBillingVisible) return;
                    _prevBillingVisible = nowVisible;
                    onCheckboxToggle(!nowVisible);
                }, 100);
            });

            _billingObserver.observe(checkout, {
                childList: true,
                subtree: true,
                attributes: true,
                attributeFilter: ['style', 'class', 'hidden', 'aria-hidden']
            });
        }

        setupMutationObserver();
        setTimeout(setupMutationObserver, 1500);

        // Механизм 3: DOM change event — запасной вариант
        document.addEventListener('change', function (e) {
            var t = e.target;
            if (!t || t.type !== 'checkbox' || !t.closest) return;
            if (t.closest('.wc-block-checkout__use-address-for-billing')) {
                onCheckboxToggle(t.checked);
            }
        }, true);
    }

    // Инициализация при загрузке DOM
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    // Экспорт функций для глобального доступа
    window.wcEslCheckoutBlock = {
        initWidget,
        searchCity,
        updateShippingData,
        handleShippingMethodChange
    };

})();
