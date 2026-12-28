window.addEventListener('load', function(event) {
    eslRun()
});

// Модальное окно подтверждения (#modal-esl-confirm) — замена window.confirm(),
// чтобы диалог выглядел как остальные модалки плагина, а не системный alert браузера.
let EslConfirm = (function () {
    let modal = null;
    let messageEl = null;
    let okBtn = null;
    let cancelBtn = null;
    let closeBtn = null;
    let onConfirmCallback = null;

    function hide() {
        onConfirmCallback = null;
        if (modal) {
            modal.style.display = 'none';
        }
    }

    function init() {
        if (modal) {
            return true;
        }
        modal = document.getElementById('modal-esl-confirm');
        if (!modal) {
            return false;
        }
        messageEl = modal.querySelector('.esl-confirm__message');
        okBtn = modal.querySelector('.esl-confirm__ok');
        cancelBtn = modal.querySelector('.esl-confirm__cancel');
        closeBtn = modal.querySelector('.close_modal_window');

        okBtn.addEventListener('click', function () {
            let callback = onConfirmCallback;
            hide();
            if (callback) {
                callback();
            }
        });
        cancelBtn.addEventListener('click', hide);
        closeBtn.addEventListener('click', hide);
        modal.addEventListener('click', function (event) {
            if (event.target === modal) {
                hide();
            }
        });

        return true;
    }

    function show(message, onConfirm) {
        if (!init()) {
            // На случай, если разметка модалки почему-то не выведена на странице.
            if (window.confirm(message)) {
                onConfirm();
            }
            return;
        }
        messageEl.textContent = message;
        onConfirmCallback = onConfirm;
        modal.style.display = 'block';
    }

    return { show: show };
})();

// Потеря ответа не означает, что перевозчик не выполнил операцию.
function eslUnloadingRequestError() {
    return 'Не удалось получить ответ сервера. Обновите страницу и проверьте состояние заявки перед повторной операцией.';
}

function eslUnloadingMessage(response) {
    if (typeof response.msg === 'string' && response.msg) return response.msg;
    if (typeof response.data === 'string' && response.data) return response.data;
    return 'Не удалось выполнить операцию с заявкой.';
}

function eslSendUnloadingAction(params, onSuccess) {
    const selector = '#woocommerce-order-esl-unloading';
    const xhr = new XMLHttpRequest();
    xhr.open('POST', wc_esl_shipping_global.ajaxUrl);
    xhr.timeout = 60000;
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    const fail = function () {
        PreloaderEsl.hide(selector);
        PushEsl.addItem('error', eslUnloadingRequestError());
    };
    xhr.onerror = xhr.ontimeout = xhr.onabort = fail;
    xhr.onload = function () {
        PreloaderEsl.hide(selector);
        let response;
        try {
            response = JSON.parse(xhr.responseText);
        } catch (error) {
            fail();
            return;
        }
        if (xhr.status < 200 || xhr.status >= 300 || !response || typeof response.success !== 'boolean') {
            fail();
            return;
        }
        onSuccess(response);
    };
    PreloaderEsl.show(selector);
    xhr.send(params);
}

function eslRun() {

    //modal
    let modalEsl = document.getElementById("modal-esl")
    let modalEslInfo = document.getElementById("modal-esl-info")
    if(modalEsl) { 
        let span = modalEsl.getElementsByClassName("close_modal_window")[0]
        span.onclick = function () {
            modalEsl.style.display = "none"
        }

    }
    if(modalEslInfo) {
        let spanInfo = modalEslInfo.getElementsByClassName("close_modal_window")[0]
        spanInfo.onclick = function () {
            modalEslInfo.style.display = "none"
        }
    }
    //let modalDoorButton = document.getElementById("buttonModalUnload")

    //modalDoorButton.onclick = function () {
        //modalEsl.style.display = "none"
    //}

    window.onclick = function (event) {
        if (event.target === modalEsl) {
            modalEsl.style.display = "none"
        }
        if (event.target === modalEslInfo) {
            modalEslInfo.style.display = "none"
        }
    }

    let bindEvents = {
        clickOnTerminals: function (event) {
            modalEsl.style.display = "block"
        },
        clickOnInfo: function (event) {
            modalEslInfo.style.display = "block"

            let order_id = document.getElementById("order_info_id").value
            let order_type = document.getElementById("order_info_type").value
            const xhr = new XMLHttpRequest()
            xhr.open("POST", wc_esl_shipping_global.ajaxUrl);
            let params = 'action=wc_esl_shipping_unloading_info&order_id='+order_id+'&order_type='+order_type+'&esl_nonce='+wc_esl_shipping_global.eslNonce;
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded')
            xhr.send(params)
            xhr.onload = () => {
                let obj = JSON.parse(xhr.responseText);
                modalEslInfo.querySelector('main').innerHTML = obj.data;
            }
        },
        clickOnDelete: function (event) {
            EslConfirm.show('Внимание! Все данные по выгрузке доставки будут безвозвратно удалены из заказа. Продолжить?', function () {
                let order_id = document.getElementById("order_info_id").value
                let order_type = document.getElementById("order_info_type").value

                let params = 'action=wc_esl_shipping_unloading_delete&order_id='+order_id+'&order_type='+encodeURIComponent(order_type)+'&esl_nonce='+encodeURIComponent(wc_esl_shipping_global.eslNonce);
                eslSendUnloadingAction(params, function (obj) {
                    PushEsl.addItem(obj.success ? 'success' : 'error', eslUnloadingMessage(obj));
                    if (obj.success) {
                        window.location.reload();
                    }
                });
            });
        },
        clickOnStatusUpdate: function (event) {
            let order_id = document.getElementById("order_info_id").value
            let order_type = document.getElementById("order_info_type").value

            let params = 'action=wc_esl_shipping_unloading_status_update&order_id='+order_id+'&order_type='+encodeURIComponent(order_type)+'&esl_nonce='+encodeURIComponent(wc_esl_shipping_global.eslNonce);
            eslSendUnloadingAction(params, function (obj) {
                PushEsl.addItem(obj.success ? 'success' : 'error', eslUnloadingMessage(obj));
                if (obj.success && obj.data === 'Статус обновлен') {
                    window.location.reload();
                }
            });
        },
        onCloseModal: function () {
        },
    }


    let els_terminals_buttons = document.getElementById('esl_unloading_form')
    if(els_terminals_buttons)
        els_terminals_buttons.addEventListener('click', bindEvents.clickOnTerminals, false)

    let els_terminals_info = document.getElementById('esl_unloading_status')
    if(els_terminals_info)
        els_terminals_info.addEventListener('click', bindEvents.clickOnInfo, false)

    let els_terminals_delete = document.getElementById('esl_unloading_delete')
    if(els_terminals_delete)
        els_terminals_delete.addEventListener('click', bindEvents.clickOnDelete, false)

    let els_terminals_status_update = document.getElementById('esl_unloading_status_update')
    if(els_terminals_status_update)
        els_terminals_status_update.addEventListener('click', bindEvents.clickOnStatusUpdate, false)

}

// Сравнение суммы заказа с суммой заявленных мест перед отправкой формы выгрузки.
// Пороговое значение (1 руб.) и формулы взяты из МС (script.js: getOrderSumMismatch).
function eslParseFloatSafe(value) {
    if (value === null || value === undefined) {
        return 0;
    }
    if (typeof value === 'number') {
        return Number.isFinite(value) ? value : 0;
    }
    let normalized = String(value).replace(',', '.').replace(/[^0-9.\-]/g, '');
    let parsed = parseFloat(normalized);
    return Number.isFinite(parsed) ? parsed : 0;
}

function eslRoundMoney(value) {
    return Math.round((value + Number.EPSILON) * 100) / 100;
}

function eslCalculatePlacesSum(products) {
    if (!products) {
        return 0;
    }
    let total = 0;
    let items = Array.isArray(products) ? products : Object.values(products);
    items.forEach(function (item) {
        if (!item) {
            return;
        }
        let price = eslParseFloatSafe(item.price);
        let quantity = eslParseFloatSafe(item.quantity);
        if (price > 0 && quantity > 0) {
            total += price * quantity;
        }
    });
    return total;
}

function eslGetOrderSumMismatch(formData) {
    if (!Object.prototype.hasOwnProperty.call(formData, 'order_sum')) {
        return null;
    }
    let orderSum = eslRoundMoney(eslParseFloatSafe(formData.order_sum));
    let placesSum = eslRoundMoney(eslCalculatePlacesSum(formData.products));
    if (Math.abs(orderSum - placesSum) > 1) {
        return {
            orderSum: orderSum,
            placesSum: placesSum,
            deviation: eslRoundMoney(placesSum - orderSum),
        };
    }
    return null;
}

(function( $ ) {

    $( document ).ready( function( e ) {
        function eslSubmitUnloadingForm(formData) {
            let data = JSON.stringify(formData, null, 2);
            PreloaderEsl.show('#unloading_form');

            $.ajax({
                method: 'POST',
                url: wc_esl_shipping_global.ajaxUrl,
                async: true,
                data: {
                    action : 'wc_esl_shipping_unloading_enable',
                    nonce : wc_esl_shipping_global.nonce,
                    data : data
                },
                dataType: 'json',
                timeout: 60000,
                complete: function () {
                    PreloaderEsl.hide('#unloading_form');
                    PreloaderEsl.hide('#woocommerce-order-esl-unloading');
                },
                error: function () {
                    PushEsl.addItem('error', eslUnloadingRequestError());
                },
                success: function( response ) {
                    PreloaderEsl.hide('#unloading_form');

                    if(response.success === true)
                        document.getElementById("modal-esl").style.display = "none";

                    PreloaderEsl.hide('#woocommerce-order-esl-unloading');
                    PushEsl.addItem(response.success === true ? 'success' : 'error', eslUnloadingMessage(response));

                    // Заявка создана — перезагружаем, чтобы кнопки "Выгрузить"/"Удалить"
                    // и статус заявки сразу отразили новое состояние (как при удалении).
                    if (response.success === true) {
                        window.location.reload();
                    }
                }
            });
        }

        $('#buttonModalUnload').click(function(e) {
            e.preventDefault();

            const form = document.getElementById('unloading_form');
            // Проверка полей (обязательные, форматы) - сводка над формой, переход к первой ошибке
            if (typeof eslUnloadingValidate === 'function' && !eslUnloadingValidate(form, false)) {
                return;
            }
            if (!form.checkValidity()) {
                const invalid = form.querySelector(':invalid');
                if (invalid && invalid.closest('#content4')) document.getElementById('tab4').checked = true;
                form.reportValidity();
                return;
            }
            let formData = $('#unloading_form').serializeControls();
            let mismatch = eslGetOrderSumMismatch(formData);
            if (mismatch) {
                let deviationSign = mismatch.deviation >= 0 ? '+' : '';
                let message =
                    'Сумма стоимости мест не совпадает с суммой заказа.\n' +
                    'Сумма мест: ' + mismatch.placesSum.toFixed(2) + ' руб.\n' +
                    'Сумма заказа: ' + mismatch.orderSum.toFixed(2) + ' руб.\n' +
                    'Отклонение: ' + deviationSign + mismatch.deviation.toFixed(2) + ' руб.\n' +
                    'Продолжить выгрузку?';
                EslConfirm.show(message, function () {
                    eslSubmitUnloadingForm(formData);
                });
                return;
            }

            eslSubmitUnloadingForm(formData);
        });

        $.fn.serializeControls = function() {
            let data = {};
            function buildInputObject(arr, val) {
                if(val === 'on')
                    val = 1

                if (arr.length < 1)
                    return val;

                let objkey = arr[0];
                if (objkey.slice(-1) == "]") {
                    objkey = objkey.slice(0,-1);
                }
                let result = {};
                if (arr.length == 1){
                    result[objkey] = val;
                } else {
                    arr.shift();
                    result[objkey] = buildInputObject(arr, val);
                }
                return result;
            }
            $.each(this.serializeArray(), function() {
                let val = this.value;
                let c = this.name.split("[");
                let a = buildInputObject(c, val);
                $.extend(true, data, a);
            });

            return data;
        }

        for (const a of document.querySelectorAll("th")) {
            if (a.textContent.includes("esl_shipping_methods:")) {
                a.parentElement.style.display = 'none'
            }
        }

    });

})( jQuery );

// Показывает/скрывает и включает/отключает поле "Сумма к взятию с получателя" в зависимости
// от состояния соседнего чекбокса "Взять оплату с получателя за доставку" (esl-take-payment-toggle).
function eslSyncCostToggle(checkbox) {
    let wrapper = checkbox.closest('.esl-take-payment-toggle');
    if (!wrapper) {
        return;
    }

    let nameArr = checkbox.name.split('[')[0];
    let target = document.getElementById('esl-cost-toggle-' + nameArr);
    if (!target) {
        return;
    }

    let costInput = target.querySelector('input');
    if (checkbox.checked) {
        target.style.display = '';
        if (costInput) {
            costInput.disabled = false;
            if (costInput.value === '') {
                let priceInput = document.getElementById('esl-unload-price');
                if (priceInput && priceInput.value !== '') {
                    costInput.value = priceInput.value;
                }
            }
        }
    } else {
        target.style.display = 'none';
        if (costInput) {
            costInput.disabled = true;
            costInput.value = '';
        }
    }
}

document.addEventListener('change', function (e) {
    if (!e.target.matches('.esl-take-payment-toggle input[type="checkbox"]')) {
        return;
    }
    eslSyncCostToggle(e.target);
});

window.addEventListener('load', function () {
    document.querySelectorAll('.esl-take-payment-toggle input[type="checkbox"]').forEach(eslSyncCostToggle);
});

// Как в moj_sklad (setTakePaymentByDefault): если для службы включена настройка "Взять оплату
// с получателя за доставку по умолчанию" и оператор выбрал "Заказ предоплачен" — сама включаем
// чекбокс "Взять оплату..." и раскрываем/заполняем поле суммы, вместо того чтобы полагаться на
// оператора вспомнить это руками при каждой выгрузке.
function eslSyncTakePaymentDefault(select) {
    if (select.id !== 'payment_type') {
        return;
    }

    let form = select.closest('#unloading_form');
    if (!form) {
        return;
    }

    let takePaymentCheckbox = form.querySelector('.esl-take-payment-toggle input[type="checkbox"]');
    if (!takePaymentCheckbox) {
        return;
    }

    // Оплата при получении уже включает доставку — отдельная галка не нужна для всех ТК.
    let cashOnReceipt = select.value === 'cash_on_receipt';
    takePaymentCheckbox.closest('.esl-take-payment-toggle').style.display = cashOnReceipt ? 'none' : '';
    takePaymentCheckbox.disabled = cashOnReceipt;
    if (cashOnReceipt) {
        takePaymentCheckbox.checked = false;
    } else if (select.value === 'already_paid' && select.getAttribute('data-esl-take-payment-default') === '1') {
        takePaymentCheckbox.checked = true;
    }
    eslSyncCostToggle(takePaymentCheckbox);
}

window.addEventListener('load', function () {
    document.querySelectorAll('#unloading_form select[name="payment_type"]').forEach(eslSyncTakePaymentDefault);
});

document.addEventListener('change', function (e) {
    if (!e.target.matches('#unloading_form select[name="payment_type"]')) {
        return;
    }
    eslSyncTakePaymentDefault(e.target);
});

// Поле "Тип доставки" (delivery_type) определяет, какие поля получателя актуальны —
// как в moj_sklad: для ПВЗ (terminal) нужны "Код ПВЗ"/"Адрес ПВЗ", а "Улица"/"Здание"/
// "Квартира" (и комментарий у Яндекс.Доставки) не нужны, и наоборот для курьера (door).
function eslSyncDeliveryTypeToggle(select) {
    let form = select.closest('#unloading_form');
    if (!form) {
        return;
    }

    let isTerminal = (select.value === 'terminal');

    form.querySelectorAll('.esl-terminal-only').forEach(function (field) {
        let input = field.querySelector('.form-value');
        if (input) {
            input.disabled = !isTerminal;
        }
    });

    form.querySelectorAll('.esl-door-only').forEach(function (field) {
        let input = field.querySelector('.form-value');
        if (input) {
            input.disabled = isTerminal;
        }
    });
}

document.addEventListener('change', function (e) {
    if (!e.target.matches('#unloading_form select[name="delivery_type"]')) {
        return;
    }
    eslSyncDeliveryTypeToggle(e.target);
});

window.addEventListener('load', function () {
    document.querySelectorAll('#unloading_form select[name="delivery_type"]').forEach(eslSyncDeliveryTypeToggle);
});

// Поле "Способ отгрузки в ТК" (pick_up) определяет, какие поля отправителя реально
// используются на бэкенде (Modules/Unloading.php: pick_up=0 -> sender-terminal, pick_up=1 -> адрес).
// Здесь просто отключаем неиспользуемые поля, чтобы они не вводили оператора в заблуждение
// и не отправлялись вместе с формой (disabled-поля не попадают в serializeArray()).
function eslSyncPickUpToggle(select) {
    let form = select.closest('#unloading_form');
    if (!form) {
        return;
    }

    let value = select.value;

    form.querySelectorAll('.esl-pickup-terminal').forEach(function (field) {
        let input = field.querySelector('.form-value');
        if (input) {
            input.disabled = (value === '1');
        }
    });

    form.querySelectorAll('.esl-pickup-address').forEach(function (field) {
        let input = field.querySelector('.form-value');
        if (input) {
            input.disabled = (value === '0');
        }
    });
}

document.addEventListener('change', function (e) {
    if (!e.target.matches('#unloading_form select[name="pick_up"]')) {
        return;
    }
    eslSyncPickUpToggle(e.target);
});

window.addEventListener('load', function () {
    document.querySelectorAll('#unloading_form select[name="pick_up"]').forEach(eslSyncPickUpToggle);
});

function eslToggleUnloadingFields(form, selector, visible) {
    form.querySelectorAll(selector).forEach(function (field) {
        field.hidden = !visible;
        field.querySelector('.form-value').disabled = !visible;
    });
}

function eslSyncPecomFields(form) {
    const senderIsIndividual = form.elements['sender[identity][type]'].value === '3';
    const receiverType = form.elements['receiver[identity][type]'].value;
    const smsIssuance = form.elements['delivery[simplified_issuance]'];
    const receiverIsIndividual = receiverType === '3';

    eslToggleUnloadingFields(form, '.esl-pecom-sender-identity', senderIsIndividual);
    eslToggleUnloadingFields(form, '.esl-pecom-sender-requisites', !senderIsIndividual);
    eslToggleUnloadingFields(form, '.esl-pecom-receiver-person', receiverIsIndividual);
    eslToggleUnloadingFields(form, '.esl-pecom-receiver-org', !receiverIsIndividual);
    eslToggleUnloadingFields(form, '.esl-pecom-receiver-identity', receiverIsIndividual && !smsIssuance.checked);
}

document.addEventListener('change', function (event) {
    const form = event.target.form;
    if (form && form.id === 'unloading_form' && form.elements.delivery_id.value === 'pecom'
        && ['sender[identity][type]', 'receiver[identity][type]', 'delivery[simplified_issuance]'].includes(event.target.name)) {
        eslSyncPecomFields(form);
    }
});

jQuery(function () {
    const form = document.getElementById('unloading_form');
    if (form && form.elements.delivery_id.value === 'pecom') {
        eslSyncPecomFields(form);
    }
});

function eslSyncDellineReceiverType(select) {
    const form = select.form;
    if (form.elements.delivery_id.value !== 'delline') {
        return;
    }
    eslToggleUnloadingFields(form, '.esl-delline-receiver-individual', select.value === '1');
    eslToggleUnloadingFields(form, '.esl-delline-receiver-organization', select.value === '2' || select.value === '3');
    eslToggleUnloadingFields(form, '.esl-delline-receiver-legal', select.value === '3');
}

document.addEventListener('change', function (event) {
    if (event.target.matches('#unloading_form select[name="receiver[legal]"]')) {
        eslSyncDellineReceiverType(event.target);
    }
});

jQuery(function () {
    document.querySelectorAll('#unloading_form select[name="receiver[legal]"]').forEach(eslSyncDellineReceiverType);
});

// Байкал Сервис: тип отправителя определяет, нужны ли реквизиты организации (ОПФ/название/
// ИНН/КПП, код 1 = юрлицо) или паспортные данные физлица (код 2), см. moj_sklad displayForm().
function eslSyncBaikalSenderLegal(select) {
    let form = select.closest('#unloading_form');
    if (!form) {
        return;
    }

    let isOrg = (select.value === '1');

    form.querySelectorAll('.esl-baikal-sender-legal-org .form-value').forEach(function (input) {
        input.disabled = !isOrg;
    });
    form.querySelectorAll('.esl-baikal-sender-legal-individual .form-value').forEach(function (input) {
        input.disabled = isOrg;
    });
}

document.addEventListener('change', function (e) {
    if (!e.target.matches('#unloading_form select[name="sender[legal]"]')) {
        return;
    }
    eslSyncBaikalSenderLegal(e.target);
});

window.addEventListener('load', function () {
    document.querySelectorAll('#unloading_form select[name="sender[legal]"]').forEach(eslSyncBaikalSenderLegal);
});

// Байкал Сервис: физлицо указывает паспорт, ИП — ИНН, юрлицо — ИНН и КПП.
function eslSyncBaikalReceiverType(select) {
    let form = select.closest('#unloading_form');
    if (!form) {
        return;
    }

    let value = select.value;
    let showIndividual = (value === '1');
    let showOrg = (value !== '' && value !== '1');

    form.querySelectorAll('.esl-baikal-receiver-individual').forEach(function (field) {
        field.hidden = !showIndividual;
        field.querySelector('.form-value').disabled = field.hidden;
    });
    form.querySelectorAll('.esl-baikal-receiver-org').forEach(function (field) {
        const input = field.querySelector('.form-value');
        field.hidden = !showOrg || (value === '9' && input.name === 'receiver[requisites][kpp]');
        input.disabled = field.hidden;
    });
}

document.addEventListener('change', function (e) {
    if (!e.target.matches('#unloading_form select[name="receiver[identity][type]"]')) {
        return;
    }
    eslSyncBaikalReceiverType(e.target);
});

window.addEventListener('load', function () {
    document.querySelectorAll('#unloading_form select[name="receiver[identity][type]"]').forEach(eslSyncBaikalReceiverType);
});

// "Места": обычная HTML-таблица с <template> для клонирования новой строки —
// перенесено из МС (assets/js/table_offers.js: elemCreateInFrameTableOffers/
// deleteFrameTableElem). WP_List_Table для этой задачи не подходил: он всегда
// рисовал второй ряд заголовков снизу (thead+tfoot) и не переиндексировал имена
// полей при удалении строки, из-за чего после удаления не первой строки и
// добавления новой могли получиться два input с одинаковым name="products[N][...]"
// (последний перетирал первый при сборке данных на отправку).
function eslPlacesRenumber(table) {
    if (!table) {
        return;
    }

    table.querySelectorAll('tbody tr').forEach(function (tr, index) {
        tr.setAttribute('data-number', index);
        tr.querySelectorAll('td input[data-field]').forEach(function (input) {
            input.name = 'products[' + index + '][' + input.getAttribute('data-field') + ']';
        });
        var numberCell = tr.querySelector('.esl-place-number');
        if (numberCell) {
            numberCell.textContent = index + 1;
        }
    });
}

function eslAddPlaceRow(button) {
    let wrapper = button.closest('.esl-places__main');
    if (!wrapper) {
        return;
    }

    let table = wrapper.querySelector('.esl-places-table');
    let template = wrapper.querySelector('template.esl-row-template');
    if (!table || !template) {
        return;
    }

    let row = template.content.firstElementChild.cloneNode(true);
    table.querySelector('tbody').appendChild(row);
    eslPlacesRenumber(table);
}

function eslDeletePlaceRow(button) {
    let table = button.closest('.esl-places-table');
    let row = button.closest('tr');
    if (!table || !row) {
        return;
    }

    row.remove();
    eslPlacesRenumber(table);
}

document.addEventListener('click', function (e) {
    if (e.target.id === 'buttonModalUnloadAdd') {
        e.preventDefault();
        eslAddPlaceRow(e.target);
        return;
    }

    let deleteBtn = e.target.closest('.esl-delete_table_elem');
    if (deleteBtn) {
        e.preventDefault();
        eslDeletePlaceRow(deleteBtn);
    }
});

// Печатные формы (модалка "Информация о заказе") — портировано из МС
// onSelectedPrintBut()/getPrintType. Кнопки рендерятся в views/unloading/print.php,
// сама HTML-ссылка на печатную форму приходит с сервера (Ajax::unloadingPrint()).
document.addEventListener('click', function (e) {
    let printBtn = e.target.closest('.esl-print-button');
    if (!printBtn) {
        return;
    }
    e.preventDefault();

    let wrapper = printBtn.closest('.esl-print');
    let paperSelect = wrapper ? wrapper.querySelector('.esl-print-paper') : null;
    let resultBox = wrapper ? wrapper.querySelector('.esl-print__result') : null;
    let mode = printBtn.getAttribute('data-mode') || '';
    let paper = paperSelect ? paperSelect.value : '';
    let type = printBtn.getAttribute('data-type') || '';

    let orderIdField = document.getElementById('order_info_id');
    let orderTypeField = document.getElementById('order_info_type');
    if (!orderIdField || !orderTypeField) {
        return;
    }

    if (wrapper) {
        wrapper.querySelectorAll('.esl-print-button').forEach(function (btn) {
            btn.classList.remove('esl-print-button--active');
        });
    }
    printBtn.classList.add('esl-print-button--active');

    if (resultBox) {
        resultBox.innerHTML = '<div class="esl-spinner esl-spinner--sm" role="status"><span class="esl-spinner__label">Загрузка…</span></div>';
    }

    const xhr = new XMLHttpRequest();
    xhr.open('POST', wc_esl_shipping_global.ajaxUrl);
    let params = 'action=wc_esl_shipping_unloading_print'
        + '&order_id=' + encodeURIComponent(orderIdField.value)
        + '&order_type=' + encodeURIComponent(orderTypeField.value)
        + '&mode=' + encodeURIComponent(mode)
        + '&paper=' + encodeURIComponent(paper)
        + '&type=' + encodeURIComponent(type)
        + '&esl_nonce=' + wc_esl_shipping_global.eslNonce;
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.send(params);
    xhr.onload = () => {
        let obj = JSON.parse(xhr.responseText);
        if (!resultBox) {
            return;
        }
        if (obj.success) {
            resultBox.innerHTML = obj.data;
        } else {
            resultBox.textContent = obj.msg || 'Не удалось получить печатную форму';
        }
    };
});

// Смена формата бумаги после уже полученной печатной формы: старая ссылка осталась бы
// от прошлого формата (напр. A6), поэтому перезапрашиваем форму заново для активной кнопки,
// а если печать ещё не запускали — просто сбрасываем результат.
document.addEventListener('change', function (e) {
    let paperSelect = e.target.closest ? e.target.closest('.esl-print-paper') : null;
    if (!paperSelect) {
        return;
    }
    let wrapper = paperSelect.closest('.esl-print');
    if (!wrapper) {
        return;
    }
    let activeBtn = wrapper.querySelector('.esl-print-button--active');
    if (activeBtn) {
        activeBtn.click();
        return;
    }
    let resultBox = wrapper.querySelector('.esl-print__result');
    if (resultBox) {
        resultBox.innerHTML = '';
    }
});

function copyToClipboard(containerid, e) {
    let elemText = containerid
    let elemBut = e.id
    new ClipboardJS('#'+elemBut, {
        text: function(trigger) {
            return elemText.value
        }
    }).on('success', function(e) {
        let button = document.getElementById(elemBut);
        button.textContent = 'Скопировано'
    });
}
// Как в МС: параметры объединённого места видны и отправляются только при включённом объединении.
function eslSyncMergePlaces(checkbox) {
    const options = checkbox.closest('.esl-merge-places').querySelector('.esl-merge-options');
    options.hidden = !checkbox.checked;
    options.querySelectorAll('input').forEach(function (input) {
        input.disabled = !checkbox.checked;
    });
}

document.addEventListener('change', function (event) {
    if (event.target.matches('.esl-merge-places input[name="order[combine_places][apply]"]')) {
        eslSyncMergePlaces(event.target);
    }
});

// =============================================================================
// Проверка полей формы выгрузки перед отправкой (порт eslUnlCheckField()/
// eslUnloadingValidate() модуля Битрикс 4.1.34-4.1.36, install/js/admin.js).
// Правила консервативные:
// - обязательны только поля, без которых сервер собирает неполный запрос;
// - формат проверяется только у заполненного поля и только там, где он однозначен
//   (телефон, e-mail, ИНН/КПП, индекс, ФИАС, паспорт РФ, габариты "Д*Ш*В", даты);
// - отключённые (тип доставки, способ отгрузки, правила ТК) и скрытые поля не
//   проверяются: они не отправляются с формой.
// =============================================================================

// Обязательны всегда, когда поле есть на форме и активно. Код ПВЗ активен только для
// доставки до ПВЗ, улица/дом - только для курьера, код терминала - только при "Сами
// привезём на терминал". "Адрес ПВЗ" в API не уходит, квартира/офис бывают не у всех.
var ESL_UNL_REQUIRED = [
    'terminal-code',
    'receiver-region', 'receiver-city', 'receiver-street', 'receiver-house',
    'receiver-name', 'receiver-phone',
    'sender-name', 'sender-phone', 'sender-email',
    'sender-terminal',
    // Почта России: индекс обязателен
    'delivery[location_to][address][index]'
];

// Адрес отправителя нужен API только при заборе груза ТК (pick_up == 1).
var ESL_UNL_REQUIRED_ON_PICKUP = ['sender-region', 'sender-city', 'sender-street', 'sender-house'];

// Коды типа документа "паспорт гражданина РФ" (ПЭК/Деловые Линии).
var ESL_UNL_RF_PASSPORT_TYPES = ['passport', '10'];

var ESL_UNL_MESSAGES = {
    TITLE: 'Проверьте поля формы:',
    REQUIRED: 'заполните поле',
    PHONE: 'телефон должен содержать от 10 до 15 цифр (допустимы +, пробелы, скобки и дефис)',
    EMAIL: 'неверный формат e-mail',
    INN: 'ИНН - 10 цифр (организация) или 12 цифр (ИП, физлицо)',
    KPP: 'КПП - 9 символов',
    UNP: 'УНП - 9 цифр',
    BIN: 'БИН - 12 цифр',
    INDEX: 'индекс - 6 цифр',
    FIAS: 'код ФИАС в формате xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
    PASSPORT_SERIES: 'серия паспорта РФ - 4 цифры',
    PASSPORT_NUMBER: 'номер паспорта РФ - 6 цифр',
    DATE: 'неверная дата',
    DATE_PAST: 'дата не может быть в прошлом',
    DATE_FUTURE: 'дата не может быть в будущем',
    TIME_RANGE: 'время окончания должно быть позже времени начала',
    DIMENSIONS: 'габариты в формате Д*Ш*В, сантиметры, например 30*20*10',
    WEIGHT: 'вес - положительное число',
    NUMBER: 'введите неотрицательное число',
    QUANTITY: 'количество - целое число не меньше 1',
    INTEGER: 'введите целое неотрицательное число',
    MAX: 'не больше #MAX#',
    PLACE: 'Место #N#'
};

function eslUnlMsg(code, replace) {
    var text = ESL_UNL_MESSAGES[code] || code;
    Object.keys(replace || {}).forEach(function (key) {
        text = text.replace('#' + key + '#', replace[key]);
    });
    return text;
}

// Все поля формы, включая вынесенные за <form> с атрибутом form="unloading_form".
function eslUnlElements(form) {
    return Array.prototype.slice.call(form.elements);
}

function eslUnlByName(form, name) {
    var found = null;
    eslUnlElements(form).some(function (el) {
        if (el.name === name) {
            found = el;
            return true;
        }
        return false;
    });
    return found;
}

// Поле участвует в проверке, только если оно отправится с формой и не скрыто правилами
// ТК (hidden / display:none у обёртки). Неактивные вкладки скрыты стилями, а не этими
// признаками, поэтому поля на них тоже проверяются.
function eslUnlIsActive(form, el) {
    if (!el || el.disabled || el.type === 'hidden' || el.type === 'button' || el.type === 'submit' || el.readOnly) {
        return false;
    }
    if (el.name === 'tabs' || el.name === 'tabLabel') {
        return false;
    }
    var node = el.parentElement;
    while (node && node !== document.body) {
        if (node.hidden || (node.style && node.style.display === 'none')) {
            return false;
        }
        if (node === form) {
            break;
        }
        node = node.parentElement;
    }
    return true;
}

function eslUnlDigits(value) {
    return String(value).replace(/\D+/g, '');
}

function eslUnlIsNumber(value) {
    return /^\d+([.,]\d+)?$/.test(String(value).trim());
}

function eslUnlToday() {
    var d = new Date();
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
}

// Три положительных числа через "*", "x", "х" или знак умножения (как PlaceDimensions на сервере).
function eslUnlIsDimensions(value) {
    var parts = String(value).trim().split(/\s*[*xхXХ\u00d7]\s*/);
    return parts.length === 3 && parts.every(function (part) {
        part = part.replace(',', '.');
        return /^\d+(\.\d+)?$/.test(part) && parseFloat(part) > 0;
    });
}

// Ошибка поля или null.
function eslUnlCheckField(form, el) {
    var name = el.name;
    var value = String(el.value || '').trim();

    if (el.type === 'checkbox' || el.type === 'radio') {
        return null;
    }

    var required = ESL_UNL_REQUIRED.indexOf(name) !== -1;
    if (ESL_UNL_REQUIRED_ON_PICKUP.indexOf(name) !== -1) {
        var pickUp = eslUnlByName(form, 'pick_up');
        required = !!pickUp && pickUp.value === '1';
    }
    if (value === '') {
        return required ? eslUnlMsg('REQUIRED') : null;
    }

    // Места: products[N][поле]
    var place = name.match(/^products\[\d+\]\[(\w+)\]$/);
    if (place) {
        if (place[1] === 'quantity') {
            return /^\d+$/.test(value) && parseInt(value, 10) >= 1 ? null : eslUnlMsg('QUANTITY');
        }
        if (['price', 'weight', 'width', 'length', 'height'].indexOf(place[1]) !== -1) {
            return eslUnlIsNumber(value) ? null : eslUnlMsg('NUMBER');
        }
        return null;
    }

    if (/(^|[-\[])phone\]?$/.test(name)) {
        var digits = eslUnlDigits(value).length;
        return /^[\d\s()+\-]+$/.test(value) && digits >= 10 && digits <= 15 ? null : eslUnlMsg('PHONE');
    }
    if (/(^|[-\[])email\]?$/.test(name)) {
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value) ? null : eslUnlMsg('EMAIL');
    }
    if (/\[inn\]$/.test(name)) {
        return /^(\d{10}|\d{12})$/.test(value) ? null : eslUnlMsg('INN');
    }
    if (/\[kpp\]$/.test(name)) {
        return /^\d{4}[\dA-Z]{2}\d{3}$/.test(value) ? null : eslUnlMsg('KPP');
    }
    if (/\[unp\]$/.test(name)) {
        return /^\d{9}$/.test(value) ? null : eslUnlMsg('UNP');
    }
    if (/\[bin\]$/.test(name)) {
        return /^\d{12}$/.test(value) ? null : eslUnlMsg('BIN');
    }
    if (name === 'delivery[location_to][address][index]') {
        return /^\d{6}$/.test(value) ? null : eslUnlMsg('INDEX');
    }
    if (name === 'delivery-location_to-city_fias') {
        return /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(value) ? null : eslUnlMsg('FIAS');
    }

    // Паспорт РФ: серия - 4 цифры, номер - 6 (пробелы допускаются). Для других
    // документов формат не проверяем.
    var passport = name.match(/^(.+)\[(passport_series|series|passport_number|number)\]$/);
    if (passport) {
        var docType = eslUnlByName(form, passport[1] + '[document_type]');
        if (!docType || ESL_UNL_RF_PASSPORT_TYPES.indexOf(docType.value) === -1) {
            return null;
        }
        var isSeries = passport[2] === 'passport_series' || passport[2] === 'series';
        var need = isSeries ? 4 : 6;
        return /^[\d\s]+$/.test(value) && eslUnlDigits(value).length === need
            ? null : eslUnlMsg(isSeries ? 'PASSPORT_SERIES' : 'PASSPORT_NUMBER');
    }

    // Дата передачи/забора груза не в прошлом; даты выдачи документа и рождения - не в будущем.
    if (el.type === 'date') {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) {
            return eslUnlMsg('DATE');
        }
        if (/\[produce_date\]$|\[pick_up_data\]\[date\]$/.test(name) && value < eslUnlToday()) {
            return eslUnlMsg('DATE_PAST');
        }
        if (/\[(passport_date_of_issue|passport_date_of_birth)\]$|^sender\[identity\]\[date\]$/.test(name) && value > eslUnlToday()) {
            return eslUnlMsg('DATE_FUTURE');
        }
        return null;
    }

    // Интервал забора: "до" позже "с".
    if (el.type === 'time' && /\[time_to\]$/.test(name)) {
        var from = eslUnlByName(form, name.replace(/\[time_to\]$/, '[time_from]'));
        if (from && from.type === 'time' && from.value && value <= from.value) {
            return eslUnlMsg('TIME_RANGE');
        }
        return null;
    }

    if (name === 'order[combine_places][dimensions]') {
        return eslUnlIsDimensions(value) ? null : eslUnlMsg('DIMENSIONS');
    }
    if (name === 'order[combine_places][weight]') {
        return eslUnlIsNumber(value) && parseFloat(value.replace(',', '.')) > 0 ? null : eslUnlMsg('WEIGHT');
    }
    if (name === 'delivery[delivery-custom-cost]') {
        return eslUnlIsNumber(value) ? null : eslUnlMsg('NUMBER');
    }

    // Количество доп. услуги
    if (/^complement\[/.test(name) && el.type === 'number') {
        var max = el.getAttribute('max');
        if (!/^\d+$/.test(value)) {
            return eslUnlMsg('INTEGER');
        }
        if (max !== null && max !== '' && parseInt(value, 10) > parseInt(max, 10)) {
            return eslUnlMsg('MAX', {MAX: max});
        }
        return null;
    }

    return null;
}

// Подпись поля для сводки ошибок.
function eslUnlFieldLabel(el) {
    var placeRow = el.closest('tbody tr[data-number], .esl-places-table tbody tr');
    if (placeRow && /^products\[/.test(el.name)) {
        var cell = el.closest('td');
        var table = el.closest('table');
        var th = table && cell ? table.querySelectorAll('thead th')[cell.cellIndex] : null;
        var column = th ? th.textContent.trim() : (el.getAttribute('data-field') || el.name);
        return eslUnlMsg('PLACE', {N: placeRow.sectionRowIndex + 1}) + ': ' + column.toLowerCase();
    }
    var box = el.closest('.form-field, .form-field_add');
    var label = box && box.querySelector('.label');
    if (label) {
        return label.textContent.trim().replace(/:$/, '');
    }
    if (el.labels && el.labels[0]) {
        return el.labels[0].textContent.trim().replace(/:$/, '');
    }
    return el.name;
}

function eslUnlClearError(el) {
    el.classList.remove('esl-unl-invalid');
    el.removeAttribute('aria-invalid');
    if (el.dataset.eslUnlTitle !== undefined) {
        el.title = el.dataset.eslUnlTitle;
        delete el.dataset.eslUnlTitle;
    }
    var box = el.closest('.form-field, .form-field_add');
    var note = box && box.querySelector(':scope > .esl-unl-field__error');
    if (note) {
        note.remove();
    }
}

function eslUnlShowError(el, message) {
    el.classList.add('esl-unl-invalid');
    el.setAttribute('aria-invalid', 'true');
    // В таблице мест подсказку под ячейкой не выводим (узкие колонки) - только рамка,
    // title и пункт в сводке над формой.
    if (el.closest('td')) {
        if (el.dataset.eslUnlTitle === undefined) {
            el.dataset.eslUnlTitle = el.title || '';
        }
        el.title = message;
        return;
    }
    var box = el.closest('.form-field, .form-field_add');
    if (box) {
        var note = document.createElement('div');
        note.className = 'esl-unl-field__error';
        note.textContent = message;
        box.appendChild(note);
    }
}

function eslUnlSummaryBox(form) {
    var box = document.getElementById('esl-unl-errors');
    if (!box) {
        box = document.createElement('div');
        box.id = 'esl-unl-errors';
        box.className = 'esl-unl-errors';
        box.setAttribute('role', 'alert');
        form.parentNode.insertBefore(box, form);
    }
    return box;
}

function eslUnlEscape(text) {
    var div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// Открыть вкладку формы (radio #tabN управляет секцией #contentN), где лежит поле.
function eslUnlOpenTab(el) {
    var section = el.closest('section[id^="content"]');
    if (!section) {
        return;
    }
    var tab = document.getElementById('tab' + section.id.replace('content', ''));
    if (tab && !tab.checked) {
        tab.checked = true;
        tab.dispatchEvent(new Event('change', {bubbles: true}));
    }
}

// Проверяет всю форму: подсвечивает поля, пишет сводку над формой и открывает вкладку
// с первой ошибкой. Возвращает true, если ошибок нет. silent - перепроверка "на лету":
// без перехода к полю.
function eslUnloadingValidate(form, silent) {
    var errors = [];
    var state = form.eslValidation || {submitted: true, touched: {}};
    if (!silent) {
        state.submitted = true;
    }

    eslUnlElements(form).forEach(function (el) {
        if (!el.name) {
            return;
        }
        eslUnlClearError(el);
        if (!eslUnlIsActive(form, el)) {
            return;
        }
        var message = eslUnlCheckField(form, el);
        // Наименование места пустым быть не может - без него ТК не примет место.
        if (!message && /^products\[\d+\]\[name\]$/.test(el.name) && String(el.value).trim() === '') {
            message = eslUnlMsg('REQUIRED');
        }
        if (message) {
            errors.push({el: el, message: message});
            // Ошибку формата заполненного поля показываем сразу, "заполните поле" - только
            // после того, как менеджер побывал в поле или нажал "Выгрузить".
            if (state.submitted || state.touched[el.name] || String(el.value).trim() !== '') {
                eslUnlShowError(el, message);
            }
        }
    });

    var box = eslUnlSummaryBox(form);
    if (silent && !state.submitted) {
        // До первой попытки выгрузки сводку не показываем - только подсветку формата.
        return errors.length === 0;
    }
    if (!errors.length) {
        box.innerHTML = '';
        return true;
    }

    box.innerHTML = '<div class="esl-unl-errors__title">' + eslUnlEscape(eslUnlMsg('TITLE')) + '</div><ul class="esl-unl-errors__list">'
        + errors.map(function (error) {
            return '<li>' + eslUnlEscape(eslUnlFieldLabel(error.el) + ': ' + error.message) + '</li>';
        }).join('') + '</ul>';

    if (silent) {
        return false;
    }

    var first = errors[0].el;
    eslUnlOpenTab(first);
    setTimeout(function () {
        try {
            first.focus();
        } catch (e) {}
    }, 0);
    box.scrollIntoView({block: 'nearest'});
    return false;
}

// Проверка в реальном времени: при уходе из поля и при изменении перепроверяется вся
// форма (зависимые поля - время "с"/"до", адрес при смене способа отгрузки - обновляются
// вместе), а пока у поля висит ошибка - на каждом вводе.
function eslUnloadingWireValidation(form) {
    if (!form || form.eslValidation) {
        return;
    }
    form.eslValidation = {submitted: false, touched: {}};

    function revalidate() {
        // Обработчики видимости (тип доставки, способ отгрузки, правила ТК) висят на
        // document и срабатывают после формы - проверяем после них.
        setTimeout(function () {
            eslUnloadingValidate(form, true);
        }, 0);
    }

    function touch(event) {
        var el = event.target;
        if (el && el.name) {
            form.eslValidation.touched[el.name] = true;
        }
        revalidate();
    }

    document.addEventListener('focusout', function (event) {
        if (event.target && event.target.form === form) {
            touch(event);
        }
    });
    document.addEventListener('change', function (event) {
        if (event.target && event.target.form === form) {
            touch(event);
        }
    });
    document.addEventListener('input', function (event) {
        var el = event.target;
        if (el && el.form === form && (form.eslValidation.submitted || el.classList.contains('esl-unl-invalid'))) {
            revalidate();
        }
    });

    // Значения, подставленные из заказа и настроек, проверяются сразу при открытии формы
    // (видны только ошибки формата, пустые обязательные поля не подсвечиваются).
    revalidate();
}

window.addEventListener('load', function () {
    eslUnloadingWireValidation(document.getElementById('unloading_form'));
});

// «Повторить» автовыгрузку заказа (views/unloading-autoexport.php -> Ajax::autoExportRetry)
document.addEventListener('click', function (event) {
    var button = event.target.closest('#esl-autoexport-retry');
    if (!button || button.disabled) {
        return;
    }
    button.disabled = true;
    jQuery.ajax({
        method: 'POST',
        url: wc_esl_shipping_global.ajaxUrl,
        data: {
            action: 'wc_esl_shipping_autoexport_retry',
            nonce: wc_esl_shipping_global.nonce,
            order_id: button.getAttribute('data-order-id')
        },
        dataType: 'json',
        timeout: 30000,
        error: function () {
            button.disabled = false;
            PushEsl.addItem('error', 'Нет ответа от сервера');
        },
        success: function (response) {
            PushEsl.addItem(response && response.success === true ? 'success' : 'error', (response && response.msg) || 'Ошибка');
            if (response && response.success === true) {
                setTimeout(function () { window.location.reload(); }, 800);
            } else {
                button.disabled = false;
            }
        }
    });
});
