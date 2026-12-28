// Инициализация типа доставки по умолчанию
function initDefaultDelivery() {
    const billingTerminal = document.getElementById('wc_esl_billing_terminal');
    const shippingTerminal = document.getElementById('wc_esl_shipping_terminal');
    
    window.keyDelivery = (billingTerminal?.value || shippingTerminal?.value) ? 'terminal' : 'door';
}

initDefaultDelivery();

window.widgetInit = false;
let cityMain = false;
let errorCity = 0;
let hashSelectService = [];

function isHidden(el) {
    return window.getComputedStyle(el).display === 'none';
}

function isNumeric(value) {
    return /^-{0,1}\d+$/.test(value);
}

(function ($) {

    // Вспомогательные функции для управления видимостью элементов
    // Скрыть все поля адреса
    function hideAddressFields(offAddressCheck) {
        if (offAddressCheck.length === 0) {
            $('#billing_address_1_field, #billing_address_2_field, #shipping_address_1_field, #shipping_address_2_field').hide();
            $('#esl_billing_field_street_field, #esl_billing_field_building_field, #esl_billing_field_room_field').hide();
            $('#esl_shipping_field_street_field, #esl_shipping_field_building_field, #esl_shipping_field_room_field').hide();
        }
    }

    // Показать все поля адреса
    function showAddressFields(offAddressCheck) {
        if (offAddressCheck.length === 0) {
            $('#billing_address_1_field, #billing_address_2_field, #shipping_address_1_field, #shipping_address_2_field').show();
            $('#esl_billing_field_street_field, #esl_billing_field_building_field, #esl_billing_field_room_field').show();
            $('#esl_shipping_field_street_field, #esl_shipping_field_building_field, #esl_shipping_field_room_field').show();
        }
    }

    // Скрыть только поля счёта
    function hideAddressBillingOnly(offAddressCheck) {
        if (offAddressCheck.length === 0) {
            $('#billing_address_1_field, #billing_address_2_field').hide();
            $('#esl_billing_field_street_field, #esl_billing_field_building_field, #esl_billing_field_room_field').hide();
        }
    }

    function getShippingAddressFields(offAddressCheck) {
        if (offAddressCheck.length === 0) {
            return ['#shipping_address_1_field', '#shipping_address_2_field', 
                    '#esl_shipping_field_street_field', '#esl_shipping_field_building_field', '#esl_shipping_field_room_field'];
        }
        return [];
    }

    function shippingFieldName($this = false) {
        var shipping_methods = {};

        if ($this && $($this).val())
            return $($this).val();

        $('select.shipping_method, :input[name^=shipping_method][type=radio]:checked, :input[name^=shipping_method][type=hidden]').each(function () {
            shipping_methods[$(this).data('index')] = $(this).val();
        });

        if (shipping_methods[0])
            return shipping_methods[0];

        $(':input[name^=shipping_method]').each(function () {
            shipping_methods[$(this).data('index')] = $(this).val();
        });

        if (shipping_methods[0])
            return shipping_methods[0];
    }

    function shippingMethodIsEshopFunc(method_name) {

        if (!method_name) return false;

        return method_name.indexOf('wc_esl_') !== -1;
    }

    function shippingMethodTypeFunc(method_name) {

        let type = null;

        if (method_name) {

            if (method_name.indexOf('wc_esl_') !== -1) {

                if (method_name.indexOf('_door') !== -1) type = 'door';
                else if (method_name.indexOf('_terminal') !== -1) type = 'terminal';
                else if (method_name.indexOf('_mixed') !== -1) {
                    type = window.keyDelivery;
                } else type = null;

            }

        }

        return type;
    }

    /**
     * Скелетон «Рассчитываем стоимость доставки…» над кнопкой выбора службы, пока виджет
     * считает службы (от отправки параметров до результата). Как в checkout_frame_block.js;
     * стиль - здесь же, а не в style.css: тот кэшируется браузером по WC_ESL_VERSION.
     */
    let calcLoaderTimer = null;
    function showCalcLoader() {
        const wraps = document.querySelectorAll('.wc-esl-terminals__container.wc-esl-terminals__frame');
        if (!wraps.length) {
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
        wraps.forEach(function (wrap) {
            let el = wrap.querySelector(':scope > .wc-esl-calc-loader');
            if (!el) {
                el = document.createElement('div');
                el.className = 'wc-esl-calc-loader';
                el.setAttribute('role', 'status');
                el.innerHTML = '<span class="wc-esl-calc-loader__line" aria-hidden="true"></span><span class="wc-esl-calc-loader__line" aria-hidden="true"></span><span class="wc-esl-calc-loader__sr">Рассчитываем стоимость доставки…</span>';
                wrap.insertBefore(el, wrap.firstChild);
            }
            el.style.display = '';
            // Скелетон стоит на месте текста «Всего доступно N служб…»: уже показанный
            // текст на время расчёта прячем, после расчёта он возвращается.
            wrap.querySelectorAll('.esl_desct_delivery').forEach(function (desc) {
                if (desc.style.display !== 'none') {
                    desc.dataset.eslHiddenByLoader = '1';
                    desc.style.display = 'none';
                }
            });
        });
        clearTimeout(calcLoaderTimer);
        // Страховка: если виджет так и не ответил, строка не висит бесконечно.
        calcLoaderTimer = setTimeout(hideCalcLoader, 20000);
    }

    // Пока виджет считает службы, новые параметры он запоминает, но расчёт по ним не
    // запускает и потом показывает результат по старым (SDK: sendAllRequest выходит,
    // если loading). Параметры, отправленные во время расчёта, плагин повторяет сам,
    // как только придёт ответ, а этот устаревший ответ не показывает.
    let paramsInFlightKey = null;
    let paramsInFlightAt = 0;
    let queuedParams = null;

    function sendParamsToWidget(widget, detail) {
        const key = JSON.stringify(detail);
        const busy = paramsInFlightKey !== null && Date.now() - paramsInFlightAt < 30000;
        if (busy && key !== paramsInFlightKey) {
            queuedParams = { widget: widget, detail: JSON.parse(key) };
        } else if (!busy) {
            paramsInFlightKey = key;
            paramsInFlightAt = Date.now();
        }
        showCalcLoader();
        widget.dispatchEvent(new CustomEvent('eShopLogisticWidgetCart:updateParamsRequest', {
            detail: detail
        }));
    }

    // Вызывается первым в обработчиках результата. true - результат устарел,
    // отложенные параметры отправлены заново, обрабатывать результат не нужно.
    function flushQueuedParams() {
        paramsInFlightKey = null;
        if (!queuedParams) {
            return false;
        }
        const q = queuedParams;
        queuedParams = null;
        sendParamsToWidget(q.widget, q.detail);
        return true;
    }

    function hideCalcLoader() {
        clearTimeout(calcLoaderTimer);
        document.querySelectorAll('.wc-esl-calc-loader').forEach(function (el) {
            el.style.display = 'none';
        });
        document.querySelectorAll('.esl_desct_delivery[data-esl-hidden-by-loader]').forEach(function (desc) {
            delete desc.dataset.eslHiddenByLoader;
            desc.style.display = '';
        });
    }

    function preload(selector, status = true) {
        let element = $(selector);

        if (status) {
            element.block({
                message: null,
                overlayCSS: {
                    background: '#fff',
                    opacity: 0.6
                }
            });
        } else {
            element.unblock();
        }
    }

    function searchCity(target, renderFunc, currentCountry, typeFilter = false) {
        const query = String(target || '').trim();

        if (query.length < 2) {
            renderFunc([]);
            return;
        }

        $.ajax({
            method: 'POST',
            url: wc_esl_shipping_global.ajaxUrl,
            async: true,
            data: {
                action: 'wc_esl_search_cities',
                target: query,
                currentCountry,
                typeFilter
            },
            dataType: 'json',
            success: function (response) {

                if (response.success) {
                    renderFunc(response.data);
                } else {
                    renderFunc([]);
                }
            },
            error: function () {
                renderFunc([]);
            }
        });
    }

    function cityLoadingIndicatorHtml() {
        return '<div class="wc-esl-city-search-loading"><span class="wc-esl-city-search-loading__spinner"></span></div>';
    }

    function renderCitiesItem({fias, name, region, sub_region, postal_code, services, type}) {
        let label = '';
        label += (type.length > 0) ? `${type} ` : '';
        label += name;
        label += (region.length > 0) ? ` - ${region}` : '';
        label += ( sub_region && sub_region.length > 0 ) ? ` <span class="wc-esl-search-city__subregion">- ${sub_region}</span>` : '';

        let html = `<li
			class="wc-esl-search-city__item"
			data-fias="${fias}"
			data-city="${name}"
			data-region="${region}"
			data-postcode="${postal_code}"
			data-services='${JSON.stringify(services)}'
		>${label}</li>`;

        $('#wc_esl_billing_terminal, #wc_esl_shipping_terminal').val('');

        return html;
    }

    function renderCitiesList(items, mode = 'billing') {
        if (items.length < 1) return '';

        let html = `<ul
			class="wc-esl-search-city__list not-selected"
			id="result_wc_esl_search_city_${mode}"
			data-mode="${mode}"
		>`;

        items.forEach(item => {
            html += renderCitiesItem(item);
        });

        html += '</ul>';

        return html;
    }

    function renderCitiesModal(items, mode = 'billing') {
        if (items.length < 1) return '';

        let html = `<ul
			class="wc-esl-search-city-modal__list"
			id="result_wc_esl_search_city_${mode}"
			data-mode="${mode}"
		>`;

        for (const [key, value] of Object.entries(items)) {
            html += '<div class="wc-esl-search-region-modal__list"><p class="title-region">'+key+'</p>';
            value.forEach(item => {
                html += renderCitiesModalItem(item);
            });
            html += '</div>';
        }

        html += '</ul>';

        return html;
    }

    function renderCitiesModalItem({fias, name, region, sub_region, postal_code, services, type}) {
        let label = '';
        label += (type.length > 0) ? `${type} ` : '';
        label += name;
        label += (region.length > 0) ? ` - ${region}` : '';
        label += ( sub_region && sub_region.length > 0 ) ? ` <span class="wc-esl-search-city__subregion">- ${sub_region}</span>` : '';

        let html = `<li
			class="wc-esl-search-city-modal__item"
			data-fias="${fias}"
			data-city="${name}"
			data-region="${region}"
			data-postcode="${postal_code}"
			data-services='${JSON.stringify(services)}'
		>${label}</li>`;

        return html;
    }

    function changeVisibleElements(
        differentShippingAddress = false,
        isTerminal = true,
        billingCountry = '',
        shippingCountry = ''
    ) {
        const offAddressCheck = $('#offAddressCheck');
        const billingTerminals = $('#wc-esl-terminals-wrap-billing');
        const shippingTerminals = $('#wc-esl-terminals-wrap-shipping');
        const billingButton = $('#wc-esl-terminals-wrap-button-billing');
        const shippingButton = $('#wc-esl-terminals-wrap-button-shipping');
        
        // Скрыть все терминалы и кнопки
        billingTerminals.hide().removeClass('show');
        shippingTerminals.hide().removeClass('show');
        billingButton.hide();
        shippingButton.hide();
        
        // Скрыть все поля адреса
        hideAddressFields(offAddressCheck);

        if (isTerminal === 'terminal' && cityMain) {
            if (differentShippingAddress && shippingCountry) {
                // Использовать адрес доставки
                hideAddressBillingOnly(offAddressCheck);
                billingButton.hide();
                shippingButton.show();
                shippingTerminals.show().addClass('show');
            } else if (!differentShippingAddress && billingCountry) {
                // Использовать адрес счёта
                hideAddressBillingOnly(offAddressCheck);
                billingButton.show();
                shippingButton.hide();
                billingTerminals.show().addClass('show');
            } else {
                // Показать все поля адреса
                showAddressFields(offAddressCheck);
                billingButton.hide();
                shippingButton.hide();
            }
        } else if (isTerminal === 'door' && cityMain) {
            // Доставка до двери - всегда показывать поля адреса
            showAddressFields(offAddressCheck);
            billingButton.show();
            shippingButton.hide();
        } else {
            // Состояние по умолчанию - показать только основные поля адреса
            showAddressFields(offAddressCheck);
            billingButton.hide();
            shippingButton.hide();
        }
    }

    $(document).ready(function (e) {
        let differentShippingAddress = $('#ship-to-different-address-checkbox').is(':checked');
        let currentShippingMethod = shippingFieldName();
        let shippingMethodIsEshop = shippingMethodIsEshopFunc(currentShippingMethod);
        let typeShippingMethod = shippingMethodTypeFunc(currentShippingMethod);
        let currentBillingCountry = ($('#billing_country').val())?$('#billing_country').val():'RU';
        let currentShippingCountry = ($('#shipping_country').val())?$('#shipping_country').val():'RU';
        let addCityAdressBilling = $('#billing_address_1').val();
        let addCityAdressShipping = $('#shipping_address_1').val();
        let checkAddAdress = false;
        let searchCityVar;
        let modalSelectCity = $('#modal-esl-city').length > 0;
        let billingCityFields = $('#eslBillingCityFields').val();
        let shippingCityFields = $('#eslShippingCityFields').val();

        changeVisibleElements(
            differentShippingAddress,
            typeShippingMethod,
            currentBillingCountry,
            currentShippingCountry
        );


        if ($('#'+billingCityFields).length === 1) {
            $('#'+billingCityFields).prop("autocomplete", "nope");
            inputFocusCity(billingCityFields);
        }
        if ($('#'+shippingCityFields).length === 1 && modalSelectCity) {
            $('#'+shippingCityFields).prop("autocomplete", "nope");
            inputFocusCity(shippingCityFields);
        }
        if(modalSelectCity){
            inputStartCityModal();
        }

        function inputFocusAdress($name = 'billing_address_1') {
            let billingButton = $('#wc-esl-terminals-wrap-button-billing');
            let shippingButton = $('#wc-esl-terminals-wrap-button-shipping');
            billingButton.hide()
            shippingButton.hide()

            $('body').on('blur', '#' + $name, function (e) {

                currentShippingMethod = shippingFieldName();
                if (currentShippingMethod === 'wc_esl_dostavista_door') {
                    checkAddAdress = true;
                } else {
                    checkAddAdress = false;
                }

                if (searchCityVar) {
                    if ($name === 'billing_address_1')
                        addCityAdressBilling = $(this).val();

                    if ($name === 'shipping_address_1')
                        addCityAdressShipping = $(this).val();

                    if ($(this).val().length > 1 && checkAddAdress) {

                        if (currentBillingCountry) {
                            sendRequestCity(searchCityVar);
                        }
                    }
                }

                if (!searchCityVar && checkAddAdress) {
                    $('#'+billingCityFields).val('');
                    $('#'+shippingCityFields).val('');
                }

            });
        }

        function inputStartCityModal(){
            let inputSearch = '';
            $('body').on('keyup changed', '#esl_modal-search', function (e) {
                let value = $(this).val();

                let $this = $(this);
                let modeInput = $this.attr('data-mode');
                inputSearch = $(this);

                if (value.length > 1) {
                    if (currentBillingCountry) {
                        $this.closest('.modal-esl-frame').find('#esl_result-search').html(cityLoadingIndicatorHtml());
                        searchCity(value, function (items) {
                            if(Object.getOwnPropertyNames(items).length >= 1) {
                                $this.closest('.modal-esl-frame').find('#esl_result-search').html(
                                    renderCitiesModal(items, modeInput)
                                );
                            }else{
                                $this.closest('.modal-esl-frame').find('#esl_result-search').html(
                                    '<button id="esl_modal_button-search">Выбрать данный населённый пункт</button>'
                                );
                            }

                        }, currentBillingCountry, 'region');
                    }
                }else{
                    $this.closest('.modal-esl-frame').find('#esl_result-search').html('');
                }
            });

            $('body').on('click', '.wc-esl-search-city-modal__item', function (e) {
                searchCityVar = this;
                sendRequestCity(this);
                let city = $(this).data('city');
                inputSearch.val(city)
                document.getElementById("modal-esl-city").style.display = "none"
            });

            $('body').on('click', '#esl_modal_button-search', function (e) {
                e.preventDefault();
                let modalSearch = $('#esl_modal-search');
                let value = modalSearch.val();
                let modeInput = modalSearch.attr('data-mode');
                $( `#${modeInput}_city` ).val( value );
                $( `#esl_city_${modeInput}_city .esl-city-name` ).text( value );

                document.getElementById("modal-esl-city").style.display = "none"
                window.keyDelivery = 'door'
                changeVisibleElements(
                    differentShippingAddress,
                    false,
                    currentBillingCountry,
                    currentShippingCountry
                );
                esl.request('');
            });
        }

        function inputFocusCity($name = 'billing_city') {

            if(modalSelectCity){
                let mode = 'billing';
                if ($name === 'shipping_city')
                    mode = 'shipping';

                let currentCity = $('#' + $name).val() || '';
                $('#' + $name).closest('.woocommerce-input-wrapper').addClass('esl-city-modal-active');
                $('#' + $name).after("<button type='button' value='OK' class='esl_city_button' id='esl_city_"+$name+"' data-mode='"+mode+"'>" +
                    "<span class='esl-city-name'>" + currentCity + "</span>" +
                    "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"16\" height=\"16\" fill=\"currentColor\" class=\"bi bi-house-fill\" viewBox=\"0 0 16 16\">\n" +
                    "<path d=\"M8.707 1.5a1 1 0 0 0-1.414 0L.646 8.146a.5.5 0 0 0 .708.708L8 2.207l6.646 6.647a.5.5 0 0 0 .708-.708L13 5.793V2.5a.5.5 0 0 0-.5-.5h-1a.5.5 0 0 0-.5.5v1.293L8.707 1.5Z\"/>\n" +
                    "<path d=\"m8 3.293 6 6V13.5a1.5 1.5 0 0 1-1.5 1.5h-9A1.5 1.5 0 0 1 2 13.5V9.293l6-6Z\"/>\n" +
                    "</svg>" +
                    "</button>");
                let modalEslCity = document.getElementById("modal-esl-city")
                let span = modalEslCity.getElementsByClassName("close_modal_window")[0]

                $('#esl_city_' + $name).on('click',function(){
                    modalEslCity.style.display = "block"
                    mode = $(this).data('mode');
                    $('#esl_modal-search').attr('data-mode', mode);
                    $('#esl_modal-search').val('');
                    $('#esl_modal-search').next('#esl_result-search').html('');
                    span.onclick = function () {
                        modalEslCity.style.display = "none"
                    }

                    window.onclick = function (event) {
                        if (event.target === modalEslCity) {
                            modalEslCity.style.display = "none"
                        }
                    }
                })
            }else{
                $('body').on('keyup changed', '#' + $name, function (e) {
                    let value = $(this).val();
                    let mode = 'billing';
                    let $this = $(this);


                    if (value.length > 2) {

                        let searchCityBox = $('#result_wc_esl_search_city_billing');
                        if(!searchCityBox.hasClass('not-selected') && searchCityBox){
                            searchCityBox.addClass('not-selected')
                            $('#tips-city-container').show();
                            $(`.wc-esl-terminals__button`).prop('disabled', true);
                            $('.wc-esl-terminals__container').hide()
                            window.keyDelivery = 'door'
                            currentShippingMethod = shippingFieldName();
                            typeShippingMethod = shippingMethodTypeFunc(currentShippingMethod)
                            changeVisibleElements(
                                differentShippingAddress,
                                typeShippingMethod,
                                currentBillingCountry,
                                currentShippingCountry
                            );
                            esl.request('');
                        }

                        if (currentBillingCountry) {
                            searchCity(value, function (items) {
                                $('#result_wc_esl_search_city_billing').remove();
                                if ($this.parents('.cfw-input-wrap-row').length === 1) {
                                    $this.parents('.cfw-input-wrap-row').append(
                                        renderCitiesList(items, mode)
                                    );
                                } else {
                                    $this.parents('.form-row').append(
                                        renderCitiesList(items, mode)
                                    );
                                }

                            }, currentBillingCountry);
                        }
                    }
                });
            }

        }

        function sendRequestCity($this) {
            // Определить режим (счёт или доставка)
            const mode = $($this).parents('.wc-esl-search-city-modal__list').length > 0
                ? $($this).parents('.wc-esl-search-city-modal__list').data('mode')
                : $($this).parents('.wc-esl-search-city__list').data('mode');

            // Извлечь данные из выбранного элемента города
            const cityData = {
                fias: $($this).data('fias'),
                region: $($this).data('region'),
                postcode: $($this).data('postcode'),
                services: $($this).data('services'),
                city: $($this).data('city'),
                adress: mode === 'billing' ? addCityAdressBilling : addCityAdressShipping
            };

            preload(`.woocommerce-${mode}-fields`);
            
            // Очистить визуальную обратную связь
            $($this).parents('.wc-esl-search-city__list').removeClass('not-selected');
            $(`.wc-esl-terminals__button`).prop('disabled', false);
            $('.wc-esl-search-city__list').hide();
            $('#tips-city-container').hide();

            // Отправить запрос на обновление адреса
            $.ajax({
                method: 'POST',
                url: wc_esl_shipping_global.ajaxUrl,
                async: true,
                data: {
                    action: 'wc_esl_update_shipping_address',
                    ...cityData,
                    mode,
                    nonce: wc_esl_shipping_global.nonce
                },
                dataType: 'json',
                success: function (response) {
                    if (response.success) {
                        // Обновить поля формы с данными выбранного города
                        $(`#${mode}_city`).val(cityData.city);
                        $(`#esl_city_${mode}_city .esl-city-name`).text(cityData.city);
                        $(`#${mode}_state`).val(cityData.region);
                        $(`#${mode}_postcode`).val(cityData.postcode);
                        $(`#wc_esl_${mode}_terminal`).val('');

                        preload(`.woocommerce-${mode}-fields`, false);
                        $('body').trigger('update_esl_city');
                    }
                    $('body').trigger('update_checkout');
                }
            });
        }

        // Унифицированный обработчик поиска города (счёт и доставка)
        function setupCitySearchHandler(fieldId, mode, countryVar) {
            $('body').on('keyup changed', '#' + fieldId, function (e) {
                const value = $(this).val();
                const $this = $(this);
                const country = mode === 'billing' ? currentBillingCountry : currentShippingCountry;

                if (value.length > 2) {
                    const searchCityBox = $(`#result_wc_esl_search_city_${mode}`);
                    if (!searchCityBox.hasClass('not-selected') && searchCityBox.length) {
                        searchCityBox.addClass('not-selected');
                        $('#tips-city-container').show();
                        $(`.wc-esl-terminals__button`).prop('disabled', true);
                        esl.request('');
                    }

                    if (country) {
                        searchCity(value, function (items) {
                            $(`#result_wc_esl_search_city_${mode}`).remove();
                            const parentRow = $this.parents('.cfw-input-wrap-row').length 
                                ? $this.parents('.cfw-input-wrap-row')
                                : $this.parents('.form-row');
                            parentRow.append(renderCitiesList(items, mode));
                        }, country);
                    }
                }
            });
        }
        
        setupCitySearchHandler(shippingCityFields, 'shipping', currentShippingCountry);

        $('body').on('change', 'input[name="payment_method"]', function (e) {
            $('body').trigger('update_checkout');
        });

        $('body').on('updated_checkout', function () {
            currentShippingMethod = shippingFieldName();
            typeShippingMethod = shippingMethodTypeFunc(currentShippingMethod)

            changeVisibleElements(
                differentShippingAddress,
                typeShippingMethod,
                currentBillingCountry,
                currentShippingCountry
            );

        });


        $('body').on('click', '.wc-esl-search-city__item', function (e) {
            searchCityVar = this;
            sendRequestCity(this);
        });

        $('body').on('change', '#ship-to-different-address-checkbox', function (e) {
            differentShippingAddress = $(this).is(':checked');

            changeVisibleElements(
                differentShippingAddress,
                typeShippingMethod,
                currentBillingCountry,
                currentShippingCountry
            );
        });

        $('body').on(
            'change',
            'select.shipping_method, :input[name^=shipping_method]',
            function (e) {
                $('#wc_esl_billing_terminal').val('');
                $('#wc_esl_shipping_terminal').val('');
                currentShippingMethod = shippingFieldName(this);
                shippingMethodIsEshop = shippingMethodIsEshopFunc(currentShippingMethod);
                typeShippingMethod = shippingMethodTypeFunc(currentShippingMethod);

                changeVisibleElements(
                    differentShippingAddress,
                    typeShippingMethod,
                    currentBillingCountry,
                    currentShippingCountry
                );

                esl.sleep(2000).then(() => {
                    esl.run('city');
                });
            }
        );

        $('body').on('change', '#billing_country', function (e) {
            currentBillingCountry = $(this).val();
        });

        $('body').on('change', '#shipping_country', function (e) {
            currentShippingCountry = $(this).val();
        });

    });

    let esl = {
        items: {
            widget_id: 'eShopLogisticWidgetCart',
            esldata_offers_id: 'widgetOffersEsl',
            esldata_payments_id: 'widgetPaymentEsl',
            esldata_to_id: 'widgetCityEsl',
            esl_button_id: 'container_widget_esl_button',
            esl_box: 'boxEshoplogistic',
        },
        type_delivery_default: {
            terminal: 'pickup',
            postrf: 'post',
            door: 'todoor',
        },
        current: {payment_id: null, delivery_id: null},
        widget_offers: '',
        widget_city: {name: null, fias: null, services: {}},
        widget_payment: '',
        esldata_value: {},
        request: function (action) {
            return new Promise(function (resolve, reject) {
                document.body.classList.add('load')
                document.body.classList.remove("loaded_hiding")
                setTimeout(function () {
                    sendRequestShipping(action)
                }, 1000)
            })
        },
        sleep: function (ms) {
            return new Promise(resolve => setTimeout(resolve, ms));
        },
        check: function () {
            let check = true

            const current_payment = document.querySelector('input[name=payment_method]:checked')

            if (!current_payment) {
                check = false
                console.warn('Ошибка поиска payment_method')
            } else {
                this.current.payment_id = current_payment.value
            }
            if (!document.getElementById(this.items.esldata_payments_id)){
                check = false
                console.warn('Ошибка поиска widgetPaymentEsl')
            }


            // Скрытые поля и подсказку выводят хуки строки доставки (Shipping::addTerminalsInput,
            // Checkout::buttonTerminal). При опции WC "Скрывать стоимость доставки до ввода
            // адреса" строки доставки нет, а значит нет и этих элементов — тогда виджет
            // запускать не из чего, WC сам показывает "Введите адрес...".
            // Поля выводятся в двух местах (см. Shipping::renderAddFieldsOnce): копия перед
            // блоком оплаты живёт с полной загрузки страницы, копия из строки доставки
            // приходит с фрагментами update_order_review. Значения одинаковые — оставляем одну.
            ['eslBillingCityFields', 'eslShippingCityFields', 'offAddressCheck'].forEach(function (id) {
                document.querySelectorAll('[id="' + id + '"]').forEach(function (el, index) {
                    if (index > 0) el.remove()
                })
            })

            const billingCityFieldsEl = document.getElementById('eslBillingCityFields')
            const shippingCityFieldsEl = document.getElementById('eslShippingCityFields')
            if (!billingCityFieldsEl || !shippingCityFieldsEl) {
                console.warn('Ошибка поиска eslBillingCityFields/eslShippingCityFields')
                return false
            }

            let billingCityFields = billingCityFieldsEl.value
            let shippingCityFields = shippingCityFieldsEl.value
            let billing_city = document.getElementById(billingCityFields)
            let shipping_city = document.getElementById(shippingCityFields)
            const tipsCity = document.getElementById('tips-city-container')

            if(billing_city !== null){
                if(billing_city.value){
                    cityMain = true
                    if (tipsCity) tipsCity.style.display = 'none';
                }
            }

            if(shipping_city !== null){
                if(shipping_city.value){
                    cityMain = true
                    if (tipsCity) tipsCity.style.display = 'none';
                }
            }

            if (cityMain === false){
                check = false
                if (tipsCity) tipsCity.style.display = 'block';
            }

            return check
        },
        prepare: function () {
            duplicateBoxClear()

            const payments = JSON.parse(document.getElementById(this.items.esldata_payments_id).value)
            const terminal = document.getElementById('terminalEsl')
            const to = JSON.parse(document.getElementById(this.items.esldata_to_id).value)

            this.widget_offers = document.getElementById(this.items.esldata_offers_id).value
            this.widget_city.name = to.city || null
            this.widget_city.fias = to.fias || null
            // to.services может отсутствовать, если сервер не смог определить город
            // (ни поиск, ни геолокация не дали результата) — не отдаём undefined виджету,
            // иначе он падает с TypeError вместо показа своей стандартной ошибки.
            this.widget_city.services = Array.isArray(to.services) ? to.services : []
            this.widget_payment = (this.current.payment_id) ? this.current.payment_id : 'card'

            let current_payment = this.current.payment_id
            if (current_payment) {
                for (const [key, value] of Object.entries(payments)) {
                    if (key.indexOf(current_payment) != -1) {
                        this.widget_payment = value
                    }
                }
            }

            if (isNumeric(this.widget_payment))
                this.widget_payment = 'card'

        },
        run: async function (reload = '') {
            let currentShippingMethod = shippingFieldName();
            let shippingMethodIsEshop = shippingMethodIsEshopFunc(currentShippingMethod);
            if (!this.check() || !shippingMethodIsEshop) {
                document.body.classList.add('loaded_hiding')
                document.body.classList.remove("load")
                changeVisibleElements()
                return false
            }
            const widget = document.getElementById(this.items.widget_id)
            this.prepare()

            let settlement = this.widget_city

            let params = {
                offers: this.widget_offers,
                payment: this.widget_payment
            }

            window.wcEslSenderCities.init(widget, () => this.run('from'));
            if (reload.length !== 0 && window.widgetInit) {
                switch (reload) {
                    case 'offers':
                        let offers = await this.request('cart=1')
                        params = {
                            offers: JSON.stringify(offers)
                        }
                        break
                    case 'payment':
                        params = {
                            offers: this.widget_offers,
                            payment: this.widget_payment
                        }
                        break
                    case 'city':
                        settlement = this.widget_city

                }
                document.body.classList.add('load')
                document.body.classList.remove("loaded_hiding")
                sendParamsToWidget(widget, {
                    settlement: settlement,
                    requestParams: window.wcEslSenderCities.params(params)
                })
            } else {
                widget.addEventListener('eShopLogisticWidgetCart:onLoadApp', (event) => {
                    if (window.eslLoadAppParamsSent) return
                    window.eslLoadAppParamsSent = true
                    document.body.classList.add('load')
                    document.body.classList.remove("loaded_hiding")
                    sendParamsToWidget(widget, {
                        settlement: settlement,
                        requestParams: window.wcEslSenderCities.params(params)
                    })
                })
                window.widgetInit = true
            }

        },
        confirm: async function (response) {
            if (window.wcEslSenderCities.isChanging()) return;
            const serviceData = response.service && response.service.responseData
                ? response.service.responseData[response.typeDelivery]
                : undefined

            if (!serviceData) {
                // Тариф для этого типа доставки ещё не посчитан (например, курьер ждёт адрес) —
                // виджет повторно вызовет onSelectedService, когда данные будут готовы.
                console.warn('ESL: нет данных тарифа для "' + response.typeDelivery + '", выбор пропущен')
                return
            }

            let esldata = {
                from: window.wcEslSenderCities.value(),
                price: 0,
                time: '',
                name: response.service.name,
                key: response.service.code,
                mode: response.typeDelivery,
                address: '',
                comment: '',
                deliveryMethods: '',
                selectPvz: '',
                // Тариф, выбранный покупателем в виджете (или тариф по умолчанию) — сохраняется
                // в заказ для формы выгрузки (ExportFileds::resolveOrderTariff()).
                tariffCode: '',
                tariffName: ''
            }

            if (document.getElementById('terminalEsl') && document.getElementById('terminalEsl').value) {
                esldata.selectPvz = document.getElementById('terminalEsl').value
            }

            if (response.service.comment) {
                esldata.comment = response.service.comment
            }

            if (response.deliveryMethods) {
                esldata.deliveryMethods = response.deliveryMethods
            }

            let time = serviceData.time

            esldata.price = serviceData.price
            esldata.time = time.value + ' ' + time.unit
            if (serviceData.comment) {
                esldata.comment += '<br>' + serviceData.comment
            }

            if (serviceData.tariff && serviceData.tariff.code !== undefined && serviceData.tariff.code !== null) {
                esldata.tariffCode = String(serviceData.tariff.code)
                esldata.tariffName = serviceData.tariff.name || ''
            }

            if (typeof response.terminal == 'object') {
                esldata.address = response.terminal.code + ' ' + response.terminal.address
            }

            await this.request(JSON.stringify(esldata))

        },
        setTerminal: function (response, hide = true) {
            _self = this

            let address = response
            const request = new XMLHttpRequest()
            request.open('POST', wc_esl_shipping_global.ajaxUrl, true)
            request.responseType = 'json'
            request.setRequestHeader('X-Requested-With', 'XMLHttpRequest')
            request.setRequestHeader("Content-type", "application/x-www-form-urlencoded")
            request.send(`action=wc_esl_set_terminal_address&terminal=${address.address}&terminal_code=${address.code}&nonce=${wc_esl_shipping_global.nonce}`)

            request.addEventListener("readystatechange", () => {

                if (request.readyState === 4 && request.status === 200) {
                    jQuery('#wc_esl_billing_terminal, #wc_esl_shipping_terminal').val(address.address);
                    //jQuery(".wc-esl-terminals__button").text("Выбрать способ доставки и пункт самовывоза");
                    if (hide) {
                        const modal = document.getElementById('modal-esl-frame');
                        if (modal) {
                            modal.style.display = 'none';
                        }
                    }
                }
            })
        },
        error: function (response) {
            console.warn('Ошибка виджета, включен дефолтный режим доставки', response)
        },
    }

    function eslRun() {
        esl.run()
    }

    window.addEventListener('load', function (event) {
        eslRun()
    });

    document.addEventListener('DOMContentLoaded', () => {
        const root = document.getElementById('eShopLogisticWidgetCart');

        if (!root) {
            return;
        }

        // Здесь раньше уходили esl.items.widget_city/widget_offers/widget_payment - таких
        // полей в esl.items нет, виджет получал пустой город и отвечал
        // onInvalidSettlementCode: кнопка пряталась, через 2 с шёл повторный полный расчёт.
        // Теперь параметры при загрузке отправляет один обработчик (этот или из esl.run()),
        // с данными из esl.prepare().
        root.addEventListener('eShopLogisticWidgetCart:onLoadApp', (event) => {
            window.widgetInit = true
            if (window.eslLoadAppParamsSent) return
            window.eslLoadAppParamsSent = true
            esl.run('city')
        });

        // Вспомогательная функция для обработки выбора сервиса
        function handleServiceChange(data, shouldSetTerminal = false) {
            if (typeof data.terminal === 'object') {
                esl.setTerminal(data.terminal, shouldSetTerminal);
            } else {
                jQuery('#wc_esl_billing_terminal, #wc_esl_shipping_terminal').val('');
                window.keyDelivery = data.typeDelivery;
                const differentShippingAddress = jQuery('#ship-to-different-address-checkbox').is(':checked');
                const currentBillingCountry = jQuery('#billing_country').val() || 'RU';
                const currentShippingCountry = jQuery('#shipping_country').val() || 'RU';
                
                jQuery('#buttonModalDoor')[window.keyDelivery === 'door' ? 'show' : 'hide']();
                changeVisibleElements(
                    differentShippingAddress,
                    window.keyDelivery,
                    currentBillingCountry,
                    currentShippingCountry
                );
            }
        }

        root.addEventListener('eShopLogisticWidgetCart:onBalloonOpen', (event) => {
            hashSelectService = objectHash.sha1(event.detail);
        });

        root.addEventListener('eShopLogisticWidgetCart:onSelectedService', (event) => {
            const hash = objectHash.sha1(event.detail);
            
            handleServiceChange(event.detail, true);
            
            if (hash !== hashSelectService) {
                // Хеш сервиса изменился
            }
            esl.confirm(event.detail);
        });

        // Вспомогательная функция для обработки загруженных сервисов
        function handleServicesLoadedState(services = [], isNotAvailable = false) {
            const ROOT = document.body;
            ROOT.classList.add('loaded_hiding');
            ROOT.classList.remove("load");
            
            const differentShippingAddress = jQuery('#ship-to-different-address-checkbox').is(':checked');
            const currentBillingCountry = jQuery('#billing_country').val() || 'RU';
            const currentShippingCountry = jQuery('#shipping_country').val() || 'RU';
            
            if (isNotAvailable) {
                jQuery('.esl_desct_delivery .addText').html('Нет доступных вариантов доставки.');
                jQuery('.esl_desct_delivery .count').html('0');
                // Скрыть контейнер при ошибке
                jQuery('.wc-esl-terminals__container').hide();
            } else if (services.length > 0) {
                let count = services.length;
                const countTexts = { 1: 'служба', 2: 'службы', 5: 'служб' };
                const countText = countTexts[count <= 1 ? 1 : count < 5 ? 2 : 5];
                let nameDelivery = services.map(s => s.name).join(', ');
                
                jQuery('.esl_desct_delivery .count').html(count);
                jQuery('.esl_desct_delivery .countText').html(countText);
                jQuery('.esl_desct_delivery .addText').html(nameDelivery);
                jQuery('.esl_desct_delivery').show();
            }
            
            jQuery('#buttonModalDoor')[window.keyDelivery === 'door' ? 'show' : 'hide']();
            changeVisibleElements(
                differentShippingAddress,
                window.keyDelivery,
                currentBillingCountry,
                currentShippingCountry
            );
        }

        root.addEventListener('eShopLogisticWidgetCart:onAllServicesLoaded', (event) => {
            if (flushQueuedParams()) return;
            hideCalcLoader();
            handleServicesLoadedState(event.detail, false);
        });

        root.addEventListener('eShopLogisticWidgetCart:onNotAvailableServices', (event) => {
            if (flushQueuedParams()) return;
            hideCalcLoader();
            handleServicesLoadedState([], true);
        });

        root.addEventListener('eShopLogisticWidgetCart:onSelectTypeDelivery', (event) => {
        });

        root.addEventListener('eShopLogisticWidgetCart:onInvalidSettlementCode', () => {
            if (flushQueuedParams()) return;
            console.warn('Ошибка: неверный код населённого пункта');
            errorCity++;
            if (errorCity < 2) {
                esl.sleep(2000).then(() => esl.run('city'));
            }
            errorGetMessage();
        });

        root.addEventListener('eShopLogisticWidgetCart:onInvalidName', () => {
            console.warn('Ошибка: неверное название города');
            errorGetMessage('Неверное название города');
        });

        root.addEventListener('eShopLogisticWidgetCart:onInvalidServices', () => {
            if (flushQueuedParams()) return;
            console.warn('Ошибка: неверный массив служб');
            errorGetMessage('Невозможна доставка по указанному адресу');
        });

        root.addEventListener('eShopLogisticWidgetCart:onInvalidPayment', () => {
            console.warn('Ошибка: не передана оплата');
            errorGetMessage('Не найден способ оплаты');
        });

        root.addEventListener('eShopLogisticWidgetCart:onInvalidOffers', () => {
            console.warn('Ошибка: не передан заказ');
            errorGetMessage('Не найден заказ');
        });
    });

    function errorGetMessage(error){
        hideCalcLoader();

        document.body.classList.add('loaded_hiding')
        document.body.classList.remove("load")

        jQuery('.wc-esl-terminals__container').hide()
        $('#wc-esl-terminals-wrap-billing, #wc-esl-terminals-wrap-shipping').hide().removeClass('show');
        if(error)
            $('#tips-city-container').html(error).show();
    }


    // Унифицированный помощник для AJAX запросов
    function sendAjaxRequest(action, data, callback) {
        jQuery.ajax({
            method: 'POST',
            url: wc_esl_shipping_global.ajaxUrl,
            async: true,
            data: { action, ...data },
            dataType: 'json',
            success: callback || (() => {})
        });
    }

    function sendRequestShipping(action) {
        sendAjaxRequest('wc_esl_update_shipping', {
            data: action,
            city: esl.widget_city.name,
            nonce: wc_esl_shipping_global.nonce
        }, () => {
            jQuery('body').trigger('update_checkout');
            document.body.classList.add('loaded_hiding');
            document.body.classList.remove("load");
        });
    }


    // Инициализация модального окна
    function initializeModal() {
        const modal = document.getElementById("modal-esl-frame");
        const span = document.getElementsByClassName("close_modal_window")[0];
        const doorButton = document.getElementById("buttonModalDoor");
        
        if (!modal || !span) return;

        const closeModal = () => modal.style.display = "none";
        
        // Закрыть при клике на кнопку закрытия
        span.onclick = closeModal;
        if (doorButton) doorButton.onclick = closeModal;
        
        // Закрыть при клике вне модального окна
        window.onclick = function (event) {
            if (event.target === modal) {
                closeModal();
            }
        };
    }

    // Инициализировать модальное окно при загрузке страницы
    initializeModal();

    const bindEvents = {
        clickOnTerminals: function() {
            const modal = document.getElementById("modal-esl-frame");
            if (modal) modal.style.display = "block";
        }
    };

    // Подключить обработчики клика к кнопкам терминалов
    function initializeTerminalButtons() {
        const buttons = document.querySelectorAll('.wc-esl-terminals__button');
        buttons.forEach(btn => btn.addEventListener('click', bindEvents.clickOnTerminals));
    }

    initializeTerminalButtons();

    // Удалить дублирующиеся блоки доставки, оставляя только предпочитаемый
    function duplicateBoxClear() {
        const boxes = document.querySelectorAll('.' + esl.items.esl_box);
        if (!boxes || boxes.length <= 1) return;

        const preferredBoxes = document.querySelectorAll(
            '.' + esl.items.esl_box + '[data-esl-source="shipping-frame-input"]'
        );
        const keep = preferredBoxes.length
            ? preferredBoxes[preferredBoxes.length - 1]
            : boxes[boxes.length - 1];

        for (let i = 0; i < boxes.length; i++) {
            if (boxes[i] !== keep && boxes[i].parentNode) {
                boxes[i].parentNode.removeChild(boxes[i]);
            }
        }
    }

    jQuery('body').on('update_esl_city', function () {
        jQuery('body').on('updated_checkout', function () {
            document.body.classList.add('load')
            document.body.classList.remove("loaded_hiding")
            esl.run('city')
            jQuery('body').off('updated_checkout');
        });
    });

    if(document.getElementById('paymentCalc')){

        jQuery('body').on('change', 'input[name="payment_method"]', function (e) {

            jQuery('body').on('updated_checkout', function () {
                esl.run('payment')
                jQuery('body').off('updated_checkout');
                document.getElementById('wc_esl_billing_terminal').value = '';
                document.getElementById('wc_esl_shipping_terminal').value = '';
                // Заменить (а не добавить) сообщение об обновлении доставки
                jQuery('.esl_desct_delivery').html('<p>Информация о доставке была обновлена, пожалуйста, выберите подходящий вариант доставки.</p>')
            });

        });
    }


}((jQuery)));
