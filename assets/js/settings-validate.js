/**
 * Проверка полей страницы настроек плагина в браузере (порт eslSettingsValidate модуля Битрикса 4.1.25).
 *
 * - Ошибка в поле не даёт сохранить форму: показывается под полем и списком над кнопкой «Сохранить».
 * - Предупреждение (жёлтое) сохранению не мешает: такую настройку могли выбрать намеренно.
 * - До попытки сохранения ошибка показывается у заполненного поля и у поля, в котором уже побывали.
 * - Проверяются только видимые по правилам поля: поле, скрытое правилом видимости ТК (data-esl-key
 *   с display:none), при выгрузке не используется. Поле в неактивной вкладке ТК сохраняется вместе
 *   с формой - его проверяем, при ошибке вкладка открывается.
 * - Коды терминалов, складов, характера груза у ТК бывают любого вида - их формат не проверяется.
 *
 * Сохранение форм - в settings.js (обработчики submit). Здесь submit перехватывается раньше них
 * (document, фаза перехвата) и при ошибках останавливается; без ошибок settings.js работает как раньше.
 */
(function () {
    'use strict';

    var FORMS = ['apiKeyForm', 'apiKeyWCartForm', 'apiKeyYaForm', 'eslWidgetKeyForm', 'eslWidgetSecretCodeForm',
        'eslWidgetButForm', 'eslAddForm', 'eslExportForm'];

    var MSG = {
        TITLE: 'Настройки не сохранены - проверьте поля:',
        SPACES: 'уберите пробелы и переносы строк - в ключе их не бывает',
        API_KEY_REQUIRED: 'укажите ключ - без него плагин не рассчитывает доставку и не выгружает заказы',
        WIDGET_KEY_REQUIRED: 'укажите ключ - при включённом корзинном виджете без ключа виджет на оформлении заказа не выводится',
        CRON_TIME: 'целое число минут, не меньше 60',
        PHONE: 'телефон должен содержать от 10 до 15 цифр (допустимы +, пробелы, скобки и дефис)',
        EMAIL: 'неверный формат e-mail',
        INN: 'ИНН - 10 цифр (организация) или 12 цифр (ИП, физлицо)',
        KPP: 'КПП - 9 символов',
        TIME_RANGE: 'время окончания должно быть позже времени начала',
        DIMENSIONS: 'габариты в формате Д*Ш*В, сантиметры, например 30*20*10',
        WEIGHT: 'вес - положительное число',
        STATUS_NOT_TRACKED: 'этого статуса нет в списке «Статусы заказов для работы планировщика» (блок «Планировщик обновления статусов» ниже) - после выгрузки планировщик перестанет обновлять статус заказа'
    };

    function byName(name) {
        return document.querySelector('[name="' + name + '"]');
    }

    function digits(value) {
        return String(value).replace(/\D+/g, '');
    }

    function isDimensions(value) {
        var parts = String(value).trim().split(/\s*[*xхXХ\u00d7]\s*/);
        return parts.length === 3 && parts.every(function (part) {
            part = part.replace(',', '.');
            return /^\d+(\.\d+)?$/.test(part) && parseFloat(part) > 0;
        });
    }

    function selectedValues(select) {
        return Array.from(select.selectedOptions || []).map(function (o) { return o.value; });
    }

    // Поле скрыто правилом видимости (или строка настройки скрыта сервером, например ключ виджета
    // при выключенном виджете)? Неактивная вкладка ТК (.tab-pane) поле не исключает.
    function hiddenByRule(el) {
        var node = el;
        while (node && node !== document.body) {
            if (node.nodeType === 1 && !node.classList.contains('tab-pane')
                && (node.hidden || node.style.display === 'none')) {
                return true;
            }
            node = node.parentElement;
        }
        return false;
    }

    function isActive(el) {
        if (!el.name || el.disabled || el.type === 'hidden' || el.type === 'button' || el.type === 'submit'
            || el.type === 'checkbox' || el.type === 'radio' || /_fake$/.test(el.name)) {
            return false;
        }
        return !hiddenByRule(el);
    }

    function frameWidgetOn() {
        var cb = document.getElementById('enableFrame');
        return !!(cb && cb.checked);
    }

    function cronOn() {
        var cb = document.getElementById('esl-extra-cronStatusEnable');
        return !!(cb && cb.checked);
    }

    // Ошибка поля или null.
    function checkField(el) {
        var name = el.name;
        var raw = String(el.value || '');
        var value = raw.trim();

        // Без ключа API плагин не авторизуется в eShopLogistic: не работают ни расчёт, ни выгрузка.
        if (name === 'api_key' && value === '') {
            return MSG.API_KEY_REQUIRED;
        }
        if (name === 'api_key_wcart' && value === '' && frameWidgetOn()) {
            return MSG.WIDGET_KEY_REQUIRED;
        }
        // Ключи вставляют копированием - лишний пробел или перенос строки ломает авторизацию.
        if (/^(api_key|api_key_wcart|api_ya_key|esl_widget_key|esl_widget_secret_code)$/.test(name)) {
            return /\s/.test(raw) && value !== '' ? MSG.SPACES : null;
        }
        if (name === 'cronStatusTime') {
            if (!cronOn() || value === '') {
                return null;
            }
            return /^\d+$/.test(value) && parseInt(value, 10) >= 60 ? null : MSG.CRON_TIME;
        }

        if (value === '') {
            return null;
        }

        if (name === 'sender-phone' || /^seller-phone-/.test(name)) {
            var d = digits(value);
            return /^[\d\s()+\-]+$/.test(value) && d.length >= 10 && d.length <= 15 ? null : MSG.PHONE;
        }
        if (/^sender-email(-|$)/.test(name)) {
            return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value) ? null : MSG.EMAIL;
        }
        if ((/-inn-/.test(name) || /^sender-inn-/.test(name)) && !/-props(\[|$)/.test(name)) {
            return /^(\d{10}|\d{12})$/.test(value) ? null : MSG.INN;
        }
        if (/-kpp-/.test(name)) {
            return /^\d{4}[\dA-Z]{2}\d{3}$/.test(value) ? null : MSG.KPP;
        }
        // Деловые линии: интервал забора груза.
        if (name === 'sender-time-to-delline') {
            var from = byName('sender-time-from-delline');
            return from && from.value && value <= from.value ? MSG.TIME_RANGE : null;
        }
        if (/^combine-places-dimensions-/.test(name)) {
            return isDimensions(value) ? null : MSG.DIMENSIONS;
        }
        if (/^combine-places-weight-/.test(name)) {
            return /^\d+([.,]\d+)?$/.test(value) && parseFloat(value.replace(',', '.')) > 0 ? null : MSG.WEIGHT;
        }
        return null;
    }

    // Предупреждение (не мешает сохранению) или null.
    function checkWarning(el) {
        // Планировщик опрашивает только заказы в выбранных статусах (Cron/UnloadingCron). Если статус
        // «после выгрузки» в этот список не входит, статус заказа перестанет обновляться сразу после выгрузки.
        if (el.name === 'after-unloading-status' && el.value !== '' && cronOn()) {
            var cron = document.getElementById('esl-extra-statusEnd');
            var statuses = cron ? selectedValues(cron) : [];
            if (statuses.length && statuses.indexOf(el.value) === -1) {
                return MSG.STATUS_NOT_TRACKED;
            }
        }
        return null;
    }

    function labelText(el) {
        var group = el.closest('.form-group, .input-group');
        var label = null;
        while (group && !label) {
            label = group.querySelector(':scope > label.col-form-label, :scope > label');
            if (!label) {
                group = group.parentElement && group.parentElement.closest('.form-group, .input-group');
            }
        }
        var text = el.name;
        if (label) {
            var clone = label.cloneNode(true);
            clone.querySelectorAll('.help-tip, label').forEach(function (n) { n.remove(); });
            text = clone.textContent.replace(/\s+/g, ' ').trim() || el.name;
        }
        if (text === el.name && el.placeholder) {
            text = el.placeholder;
        }
        // Поля ТК подписываем названием службы - подписи у разных ТК одинаковые.
        var pane = el.closest('#eslCarrierTabsWrap .tab-pane');
        var tab = pane && document.querySelector('#eslCarrierTabsWrap [href="#' + pane.id + '"]');
        return tab ? tab.textContent.trim() + ': ' + text : text;
    }

    // Куда ставить текст ошибки. Строка «подпись + поле» (.input-group с label) - внутрь строки, под поле:
    // такие строки стоят в сетке (данные отправителя - две колонки), отдельный блок после строки стал бы
    // новой ячейкой сетки и сдвинул бы соседние поля. Строка «поле + кнопка» (.input-group-inline:
    // ключи, код терминала) - сразу после неё. Иначе - сразу после поля.
    function placeNote(el, note) {
        var p = el.parentElement;
        var near = [p, p && p.parentElement];
        for (var i = 0; i < near.length; i++) {
            var g = near[i];
            if (!g || !g.classList.contains('input-group')) {
                continue;
            }
            if (g.classList.contains('input-group-inline')) {
                g.after(note);
            } else {
                g.appendChild(note);
            }
            return;
        }
        el.after(note);
    }

    function clearNotes(el) {
        el.classList.remove('esl-set-invalid');
        el.removeAttribute('aria-invalid');
        document.querySelectorAll('.esl-set-error').forEach(function (n) {
            if (n.dataset.eslFor === el.name) {
                n.remove();
            }
        });
    }

    function addNote(el, message, warning) {
        if (!warning) {
            el.classList.add('esl-set-invalid');
            el.setAttribute('aria-invalid', 'true');
        }
        var note = document.createElement('div');
        note.className = 'esl-set-error' + (warning ? ' esl-set-warning' : '');
        note.dataset.eslFor = el.name;
        note.textContent = message;
        placeNote(el, note);
    }

    function summary(form, errors, submitter) {
        var box = form.eslSetSummary;
        if (!errors.length) {
            if (box) {
                box.remove();
                form.eslSetSummary = null;
            }
            return;
        }
        if (!box) {
            box = document.createElement('div');
            box.className = 'esl-set-summary';
            box.setAttribute('role', 'alert');
            form.eslSetSummary = box;
        }
        // Над нажатой кнопкой (у формы ТК две кнопки «Сохранить» в разных карточках).
        var button = submitter || form.querySelector('button[type="submit"], input[type="submit"]');
        if (button && !box.isConnected) {
            (button.closest('.input-group-inline') || button).before(box);
        } else if (!box.isConnected) {
            form.prepend(box);
        }
        box.innerHTML = '';
        var title = document.createElement('div');
        title.className = 'esl-set-summary__title';
        title.textContent = MSG.TITLE;
        var list = document.createElement('ul');
        list.className = 'esl-set-summary__list';
        errors.forEach(function (e) {
            var li = document.createElement('li');
            li.textContent = labelText(e.el) + ': ' + e.message;
            list.appendChild(li);
        });
        box.appendChild(title);
        box.appendChild(list);
    }

    function reveal(el) {
        var pane = el.closest('.tab-pane');
        if (pane && !pane.classList.contains('active')) {
            var tab = document.querySelector('[href="#' + pane.id + '"]');
            if (tab) {
                tab.click();
            }
        }
        setTimeout(function () {
            el.focus();
            el.scrollIntoView({block: 'center'});
        }, 50);
    }

    function validate(form, opts) {
        opts = opts || {};
        var state = form.eslSetValidation;
        var errors = [];
        Array.from(form.elements).forEach(function (el) {
            if (!el.name || !el.classList) {
                return;
            }
            clearNotes(el);
            if (!isActive(el)) {
                return;
            }
            var message = checkField(el);
            if (!message) {
                var warning = checkWarning(el);
                if (warning) {
                    addNote(el, warning, true);
                }
                return;
            }
            errors.push({el: el, message: message});
            if (state.submitted || state.touched[el.name] || String(el.value).trim() !== '') {
                addNote(el, message, false);
            }
        });
        // Сводка - для форм из нескольких полей; у формы из одного поля (ключи) ошибка и так видна под полем.
        if (state.submitted && form.id !== 'eslExportForm' && form.id !== 'eslAddForm') {
            summary(form, [], null);
        } else if (state.submitted) {
            summary(form, errors, opts.submitter);
        }
        if (opts.reveal && errors.length) {
            reveal(errors[0].el);
        }
        return errors.length === 0;
    }

    function formOf(target) {
        var form = target && (target.form || (target.closest && target.closest('form')));
        return form && FORMS.indexOf(form.id) !== -1 && form.eslSetValidation ? form : null;
    }

    function revalidateAll() {
        FORMS.forEach(function (id) {
            var form = document.getElementById(id);
            if (form && form.eslSetValidation) {
                validate(form);
            }
        });
    }

    function init() {
        var any = false;
        FORMS.forEach(function (id) {
            var form = document.getElementById(id);
            if (form) {
                form.eslSetValidation = {submitted: false, touched: {}};
                any = true;
            }
        });
        if (!any) {
            return;
        }

        // Нажатие «Сохранить»: поле теряет фокус (focusout, change) раньше клика. Если в этот момент вставить подсказку,
        // кнопка сдвинется и клик пройдёт мимо - форма не отправится. Поэтому при уходе фокуса на кнопку
        // сохранения проверку не запускаем: её сделает обработчик submit.
        var submitPressedAt = 0;
        function isSubmitButton(node) {
            return !!(node && node.closest && node.closest('button[type="submit"], input[type="submit"]'));
        }
        document.addEventListener('pointerdown', function (event) {
            if (isSubmitButton(event.target)) {
                submitPressedAt = Date.now();
            }
        }, true);

        function touch(event) {
            var form = formOf(event.target);
            if (form) {
                form.eslSetValidation.touched[event.target.name] = true;
            }
            // change при потере фокуса тоже приходит до клика
            if (Date.now() - submitPressedAt < 1500 || (event.type === 'focusout' && isSubmitButton(event.relatedTarget))) {
                return;
            }
            // Поля связаны между формами: галка виджета - ключ виджета, планировщик - статус после выгрузки.
            revalidateAll();
        }
        document.addEventListener('focusout', touch, true);
        document.addEventListener('change', touch, true);
        document.addEventListener('input', function (event) {
            var form = formOf(event.target);
            if (form && (form.eslSetValidation.submitted || event.target.classList.contains('esl-set-invalid'))) {
                validate(form);
            }
        }, true);
        // Раньше обработчиков сохранения из settings.js; при ошибках форма не отправляется.
        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (!form || FORMS.indexOf(form.id) === -1 || !form.eslSetValidation) {
                return;
            }
            form.eslSetValidation.submitted = true;
            if (!validate(form, {reveal: true, submitter: event.submitter})) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        }, true);

        // Дополнительные поля ТК догружаются при открытии вкладки - проверяем и их
        if (window.MutationObserver) {
            var wrap = document.getElementById('eslCarrierTabsWrap');
            var timer = null;
            if (wrap) {
                var ours = function (node) {
                    return node.nodeType !== 1 || node.classList.contains('esl-set-error') || node.classList.contains('esl-set-summary');
                };
                new MutationObserver(function (records) {
                    // свои подсказки и сводку не считаем - иначе проверка запускала бы сама себя
                    var foreign = records.some(function (r) {
                        return !Array.from(r.addedNodes).every(ours) || !Array.from(r.removedNodes).every(ours);
                    });
                    if (!foreign) {
                        return;
                    }
                    clearTimeout(timer);
                    timer = setTimeout(function () {
                        var form = document.getElementById('eslExportForm');
                        if (form && form.eslSetValidation) {
                            validate(form);
                        }
                    }, 100);
                }).observe(wrap, {childList: true, subtree: true});
            }
        }

        revalidateAll();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    window.eslSettingsValidate = validate;
})();
