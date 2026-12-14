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
