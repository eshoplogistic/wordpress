(() => {
    'use strict';
    const config = window.wcEslAdminDelivery;
    const trigger = document.getElementById('wc-esl-recalculate');
    if (!config || !trigger) return;
    const restartKey = `wc-esl-admin-delivery-restart-${config.order}`;
    let dialog, widget, context, city, selected, searchTimer, searchVersion = 0;
    const error = document.getElementById('wc-esl-delivery-error');
    const api = async (action, data = {}) => {
        const response = await fetch(config.url, {
            method: 'POST', credentials: 'same-origin',
            body: new URLSearchParams({action: `wc_esl_admin_delivery_${action}`, order: config.order, nonce: config.nonce, ...data})
        });
        const result = await response.json();
        if (!result.success) throw new Error(typeof result.data === 'string' ? result.data : 'Не удалось выполнить запрос.');
        return result.data;
    };
    const invalidate = () => {
        selected = null;
        dialog.querySelector('[data-apply]').disabled = true;
        dialog.querySelector('[data-selection]').textContent = '';
    };
    const update = () => {
        invalidate();
        if (!city) return;
        widget.dispatchEvent(new CustomEvent('eShopLogisticWidgetCart:updateParamsRequest', {detail: {
            settlement: {name: city.name, fias: city.fias, services: city.services || []},
            requestParams: {offers: JSON.stringify(context.offers), payment: context.payment, from: dialog.querySelector('[data-sender]').value}
        }}));
    };
    const setCityLoading = loading => {
        dialog.querySelector('[data-city-loading]').hidden = !loading;
        dialog.querySelector('[data-city]').setAttribute('aria-busy', String(loading));
    };
    const search = async () => {
        const version = ++searchVersion;
        const target = dialog.querySelector('[data-city]').value.trim();
        const list = dialog.querySelector('[data-results]');
        list.replaceChildren();
        setCityLoading(target.length >= 2);
        if (target.length < 2) return;
        try {
            const response = await fetch(config.url, {method: 'POST', credentials: 'same-origin', body: new URLSearchParams({action: 'wc_esl_search_cities', target, currentCountry: context.country || 'RU'})});
            const result = await response.json();
            if (version !== searchVersion || !dialog.open) return;
            if (!result.success) throw new Error(result.message || 'Ошибка поиска города.');
            (result.data || []).forEach(value => {
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = [value.type, value.name, value.region, value.sub_region].filter(Boolean).join(' ');
                button.addEventListener('click', () => {
                    city = value;
                    dialog.querySelector('[data-city]').value = button.textContent;
                    list.replaceChildren();
                    update();
                });
                list.append(button);
            });
            if (!list.children.length) list.textContent = 'Населённые пункты не найдены.';
        } catch (e) {
            if (version === searchVersion && dialog.open) dialog.querySelector('[data-status]').textContent = e.message;
        } finally {
            // Завершение старого запроса не должно скрывать индикатор нового поиска.
            if (version === searchVersion) setCityLoading(false);
        }
    };
    trigger.addEventListener('click', async () => {
        trigger.disabled = true;
        error.textContent = '';
        if (dialog) { dialog.showModal(); trigger.disabled = false; return; }
        try {
            context = await api('begin');
            city = null;
            selected = null;
            dialog?.remove();
            dialog = document.createElement('dialog');
            dialog.className = 'wc-esl-admin-dialog';
            dialog.innerHTML = `<div class="wc-esl-admin-heading"><h2>Перерасчёт доставки</h2><button type="button" data-close aria-label="Закрыть">×</button></div>
                <p>Выберите населённый пункт и вариант доставки. Расчёт использует сохранённые товары заказа.</p>
                <label>Город отправления <select data-sender></select></label>
                <label>Населённый пункт <input type="search" data-city autocomplete="off" aria-busy="false"></label>
                <div class="wc-esl-city-loading" data-city-loading role="status" aria-label="Поиск населённого пункта" hidden><span class="wc-esl-city-spinner" aria-hidden="true"></span></div>
                <div data-results></div>
                <label>Адрес для курьера <input type="text" data-address placeholder="Улица, дом, квартира"></label>
                <p data-status role="status">Выберите населённый пункт из результатов поиска.</p>
                <div id="eShopLogisticWidgetCart" data-lazy-load="false"></div>
                <p data-selection></p><p data-save-error role="alert" hidden></p><div class="wc-esl-admin-actions"><button type="button" class="button" data-restart hidden>Начать новый расчёт</button> <button type="button" class="button" data-close>Отмена</button> <button type="button" class="button button-primary" data-apply disabled>Применить доставку</button></div>`;
            document.body.append(dialog);
            dialog.querySelectorAll('[data-close]').forEach(button => button.addEventListener('click', () => dialog.close()));
            dialog.querySelector('[data-restart]').addEventListener('click', () => {
                // SDK монтируется при выполнении ES-модуля только один раз за загрузку страницы.
                // Новый документ нужен для нового контейнера и контроллера с новым токеном.
                sessionStorage.setItem(restartKey, '1');
                window.location.reload();
            });
            const sender = dialog.querySelector('[data-sender]');
            Object.entries(context.senders).forEach(([value, label]) => sender.add(new Option(label, value)));
            sender.value = context.from;
            sender.addEventListener('change', update);
            dialog.querySelector('[data-city]').value = context.city;
            dialog.querySelector('[data-address]').value = context.address || '';
            dialog.querySelector('[data-city]').addEventListener('input', () => {
                city = null;
                invalidate();
                ++searchVersion;
                clearTimeout(searchTimer);
                dialog.querySelector('[data-results]').replaceChildren();
                setCityLoading(dialog.querySelector('[data-city]').value.trim().length >= 2);
                searchTimer = setTimeout(search, 300);
            });
            widget = dialog.querySelector('#eShopLogisticWidgetCart');
            widget.dataset.key = context.key;
            const controller = new URL(config.url);
            Object.entries({action: 'wc_esl_admin_delivery_proxy', order: config.order, nonce: config.nonce, token: context.token}).forEach(([key, value]) => controller.searchParams.set(key, value));
            widget.dataset.controller = controller.toString();
            widget.addEventListener('eShopLogisticWidgetCart:onLoadApp', update);
            widget.addEventListener('eShopLogisticWidgetCart:onSelectedService', event => {
                const value = event.detail;
                const data = value?.service?.responseData?.[value.typeDelivery];
                if (!city || !data || data.price?.value === undefined) return;
                selected = {service: value.service.code, name: value.service.name, mode: value.typeDelivery, price: data.price.value, tariff: String(data.tariff?.code ?? ''), terminal: value.terminal || {}, fias: city.fias, city: city.name, region: city.region || '', postcode: city.postal_code || '', country: context.country || 'RU', from: sender.value};
                dialog.querySelector('[data-selection]').textContent = `${selected.name}: ${selected.price} - ${selected.mode === 'terminal' ? (selected.terminal.address || 'выберите ПВЗ') : 'курьер'}. Стоимость будет применена к заказу с учётом настройки включения доставки в итог.`;
                dialog.querySelector('[data-apply]').disabled = selected.mode === 'terminal' && !selected.terminal.code;
            });
            widget.addEventListener('eShopLogisticWidgetCart:onAcceptAddress', event => {
                const address = event.detail?.address;
                if (typeof address === 'string') dialog.querySelector('[data-address]').value = address;
            });
            widget.addEventListener('eShopLogisticWidgetCart:onNotAvailableServices', () => {
                invalidate();
                dialog.querySelector('[data-status]').textContent = 'Для выбранного города нет доступной доставки.';
            });
            dialog.querySelector('[data-apply]').addEventListener('click', async () => {
                const apply = dialog.querySelector('[data-apply]');
                const saveError = dialog.querySelector('[data-save-error]');
                if (!selected) return;
                saveError.hidden = true;
                selected.address = dialog.querySelector('[data-address]').value;
                if (selected.mode === 'door' && !selected.address.trim()) {
                    saveError.textContent = 'Укажите адрес курьерской доставки.';
                    saveError.hidden = false;
                    return;
                }
                apply.disabled = true;
                try {
                    await api('save', {token: context.token, selection: JSON.stringify(selected)});
                    window.location.reload();
                } catch (e) {
                    saveError.textContent = e.message;
                    saveError.hidden = false;
                    dialog.querySelector('[data-restart]').hidden = false;
                    apply.disabled = false;
                }
            });
            dialog.showModal();
            // Используем тот же SDK корзины, что и при оформлении заказа; запускаем после создания контейнера.
            const script = document.createElement('script');
            script.src = 'https://api.esplc.ru/widgets/cart/app.js';
            script.onload = () => { window.eShopLogistic?.init(); };
            script.onerror = () => { dialog.querySelector('[data-status]').textContent = 'Не удалось загрузить виджет. Закройте окно и повторите попытку.'; };
            dialog.append(script);
            await search();
        } catch (e) { error.textContent = e.message; }
        finally { trigger.disabled = false; }
    });
    if (sessionStorage.getItem(restartKey) === '1') {
        sessionStorage.removeItem(restartKey);
        trigger.click();
    }
})();
