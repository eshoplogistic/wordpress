window.addEventListener('load', function(event) {
	eslRun()

	// Модальное окно подтверждения (#modal-esl-confirm) — замена window.confirm(),
	// чтобы диалог выглядел как остальные модалки страницы настроек, а не системный
	// alert браузера.
	window.EslConfirm = (function () {
		let modal = null;
		let messageEl = null;
		let okBtn = null;
		let cancelBtn = null;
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

			okBtn.addEventListener('click', function () {
				let callback = onConfirmCallback;
				hide();
				if (callback) {
					callback();
				}
			});
			cancelBtn.addEventListener('click', hide);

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

	let modalAddField = document.getElementById("modal-esl-add-field")
	let contentAjax = document.getElementById("content-add-field_ajax")
	let addFieldRequestId = 0;
	let modalTerminalSearch = document.getElementById("modal-esl-terminal-search")
	let contentTerminalSearch = document.getElementById("content-terminal-search_ajax")
	let terminalRequestId = 0;
	let modalFreightSearch = document.getElementById("modal-esl-freight-search")
	let contentFreightSearch = document.getElementById("content-freight-search_ajax")
	let freightRequestId = 0;

	document.querySelectorAll(".modal-esl-frame .close_modal_window").forEach(function (span) {
		span.onclick = function () {
			span.closest(".modal-esl-frame").style.display = "none"
		}
	})

	window.onclick = function (event) {
		if (event.target.classList && event.target.classList.contains("modal-esl-frame")) {
			event.target.style.display = "none"
		}
	}

	let bindEvents = {
		clickOnAddField: function (event) {
			const requestId = ++addFieldRequestId;
			const saveButton = document.getElementById('buttonModalAddField');
			contentAjax.getAnimations().forEach(animation => animation.cancel());
			contentAjax.classList.remove('esl-content-revealing');
			contentAjax.replaceChildren();
			contentAjax.setAttribute('aria-busy', 'true');
			saveButton.disabled = true;
			modalAddField.style.display = 'block';
			PreloaderEsl.show('#content-add-field_ajax');
			let data = {};
			data.action = 'wc_esl_shipping_get_add_field';
			data.type = event.target.getAttribute('data-mode');
			data.nonce = wc_esl_shipping_global.nonce;

			HttpClientEsl.post(data, function(result){
				if (requestId !== addFieldRequestId) return;
				const previousHeight = contentAjax.getBoundingClientRect().height;
				PreloaderEsl.hide('#content-add-field_ajax');
				contentAjax.removeAttribute('aria-busy');
				if(result && result.success === true){
					contentAjax.innerHTML = result.data;
					saveButton.disabled = false;
				} else {
					contentAjax.textContent = 'Не удалось загрузить дополнительные услуги. Закройте окно и повторите попытку.';
				}
				if (modalAddField.style.display !== 'none' && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
					const nextHeight = contentAjax.getBoundingClientRect().height;
					contentAjax.classList.add('esl-content-revealing');
					const reveal = contentAjax.animate([
						{ height: previousHeight + 'px', opacity: .35 },
						{ height: nextHeight + 'px', opacity: 1 }
					], { duration: 280, easing: 'cubic-bezier(.2, .7, .2, 1)' });
					reveal.onfinish = reveal.oncancel = () => contentAjax.classList.remove('esl-content-revealing');
				}
			});
		},
		clickOnSearchTerminal: function (event) {
			let service = event.target.getAttribute('data-service');
			let target = event.target.getAttribute('data-target');

			modalTerminalSearch.dataset.service = service;
			modalTerminalSearch.dataset.target = target;
			++terminalRequestId;
			contentTerminalSearch.removeAttribute('aria-busy');
			document.getElementById('buttonModalTerminalSearch').disabled = false;
			contentTerminalSearch.innerHTML = '';
			document.getElementById('settlementTerminalSearch').value = '';
			document.getElementById('addressTerminalSearch').value = '';
			modalTerminalSearch.style.display = "block"
		},
		clickOnSearchFreight: function (event) {
			let service = event.target.getAttribute('data-service');
			let target = event.target.getAttribute('data-target');

			++freightRequestId;
			modalFreightSearch.dataset.service = service;
			modalFreightSearch.dataset.target = target;
			contentFreightSearch.removeAttribute('aria-busy');
			document.getElementById('buttonModalFreightSearch').disabled = false;
			contentFreightSearch.innerHTML = '';
			document.getElementById('freightTypeSearch').value = '';
			modalFreightSearch.style.display = "block"
		},
		onCloseModal: function () {
		},
	}

	let els_add_buttons = document.getElementsByClassName('wc-esl-add__button')
	if (els_add_buttons) {
		for (let i = 0; i < els_add_buttons.length; i++) {
			els_add_buttons[i].addEventListener('click', bindEvents.clickOnAddField, false);
		}

	}

	let els_search_terminal_buttons = document.getElementsByClassName('esl-search-terminal')
	if (els_search_terminal_buttons) {
		for (let i = 0; i < els_search_terminal_buttons.length; i++) {
			els_search_terminal_buttons[i].addEventListener('click', bindEvents.clickOnSearchTerminal, false);
		}
	}

	let els_search_freight_buttons = document.getElementsByClassName('esl-search-freight')
	if (els_search_freight_buttons) {
		for (let i = 0; i < els_search_freight_buttons.length; i++) {
			els_search_freight_buttons[i].addEventListener('click', bindEvents.clickOnSearchFreight, false);
		}
	}

	function runTerminalSearch() {
		if (contentTerminalSearch.getAttribute('aria-busy') === 'true') return;
		const requestId = ++terminalRequestId;
		contentTerminalSearch.replaceChildren();
		contentTerminalSearch.setAttribute('aria-busy', 'true');
		document.getElementById('buttonModalTerminalSearch').disabled = true;
		PreloaderEsl.show('#content-terminal-search_ajax');
		let data = {};
		data.action = 'wc_esl_shipping_search_terminal';
		data.service = modalTerminalSearch.dataset.service;
		data.settlement = document.getElementById('settlementTerminalSearch').value;
		data.address = document.getElementById('addressTerminalSearch').value;
		data.nonce = wc_esl_shipping_global.nonce;

		HttpClientEsl.post(data, function (result) {
			if (requestId !== terminalRequestId) return;
			PreloaderEsl.hide('#content-terminal-search_ajax');
			contentTerminalSearch.removeAttribute('aria-busy');
			document.getElementById('buttonModalTerminalSearch').disabled = false;
			if (!result || result.success !== true) {
				contentTerminalSearch.textContent = 'Не удалось найти терминалы. Повторите попытку.';
				return;
			}

			contentTerminalSearch.innerHTML = result.data;

			let els_terminal_items = contentTerminalSearch.getElementsByClassName('esl-terminal-search-modal__item');
			for (let i = 0; i < els_terminal_items.length; i++) {
				els_terminal_items[i].addEventListener('click', function (e) {
					let element = e.target.closest('[data-code]');
					let code = element ? element.dataset.code : null;
					if (!code) return;

					let targetElem = document.getElementsByName(modalTerminalSearch.dataset.target);
					if (targetElem && targetElem[0]) {
						targetElem[0].value = code;
					}

					modalTerminalSearch.style.display = "none"
				}, false);
			}
		});
	}

	let buttonModalTerminalSearch = document.getElementById('buttonModalTerminalSearch')
	if (buttonModalTerminalSearch) {
		buttonModalTerminalSearch.addEventListener('click', runTerminalSearch, false);
	}

	let addressTerminalSearchInput = document.getElementById('addressTerminalSearch')
	if (addressTerminalSearchInput) {
		addressTerminalSearchInput.addEventListener('keypress', function (event) {
			if (event.key === 'Enter') {
				event.preventDefault();
				runTerminalSearch();
			}
		});
	}

	document.querySelectorAll('.esl-clear-freight').forEach(function (button) {
		button.addEventListener('click', function () {
			[button.dataset.target, button.dataset.target + '_fake'].forEach(function (name) {
				let input = document.getElementsByName(name)[0];
				if (input) input.value = '';
			});
		});
	});

	function runFreightSearch() {
		if (contentFreightSearch.getAttribute('aria-busy') === 'true') return;
		const requestId = ++freightRequestId;
		const target = modalFreightSearch.dataset.target;
		contentFreightSearch.replaceChildren();
		contentFreightSearch.setAttribute('aria-busy', 'true');
		document.getElementById('buttonModalFreightSearch').disabled = true;
		PreloaderEsl.show('#content-freight-search_ajax');
		let data = {};
		data.action = 'wc_esl_shipping_search_freight';
		data.service = modalFreightSearch.dataset.service;
		data.name = document.getElementById('freightTypeSearch').value;
		data.nonce = wc_esl_shipping_global.nonce;

		HttpClientEsl.post(data, function (result) {
			if (requestId !== freightRequestId) return;
			PreloaderEsl.hide('#content-freight-search_ajax');
			contentFreightSearch.removeAttribute('aria-busy');
			document.getElementById('buttonModalFreightSearch').disabled = false;
			if (!result || result.success !== true) {
				contentFreightSearch.textContent = 'Не удалось найти характер груза. Повторите попытку.';
				return;
			}

			contentFreightSearch.innerHTML = result.data;

			let els_freight_items = contentFreightSearch.getElementsByClassName('esl-freight-search-modal__item');
			for (let i = 0; i < els_freight_items.length; i++) {
				els_freight_items[i].addEventListener('click', function (e) {
					let element = e.target.closest('[data-code]');
					let title = element ? element.dataset.title : null;
					if (!element || element.dataset.code === undefined) return;

					let targetElem = document.getElementsByName(target);
					if (targetElem && targetElem[0]) {
						targetElem[0].value = element.dataset.code;
					}
					let titleElem = document.getElementsByName(target + '_fake')[0];
					if (titleElem) {
						titleElem.value = title || element.dataset.code;
					}

					modalFreightSearch.style.display = "none"
				}, false);
			}
		});
	}

	let buttonModalFreightSearch = document.getElementById('buttonModalFreightSearch')
	if (buttonModalFreightSearch) {
		buttonModalFreightSearch.addEventListener('click', runFreightSearch, false);
	}

	let freightTypeSearchInput = document.getElementById('freightTypeSearch')
	if (freightTypeSearchInput) {
		freightTypeSearchInput.addEventListener('keypress', function (event) {
			if (event.key === 'Enter') {
				event.preventDefault();
				runFreightSearch();
			}
		});
	}
});

// Показ/скрытие полей "Настроек по умолчанию" на вкладке транспортной компании в
// зависимости от типа отправителя/получателя — универсальный механизм по образцу
// moj_sklad (Modules/Iframe.php: visible_by_params_parent + wrapper_class), только через
// data-атрибуты: управляющее поле несёт data-esl-visible-target(2)/data-esl-visible-value(2),
// управляемые поля — data-esl-key с именем группы (см. ExportFileds::tabVisibilityRules()).
// В отличие от формы выгрузки заказа (там поля дизейблятся с приглушением — см.
// eslSyncBaikalSenderLegal и т.п. в assets/js/settings_unloading.js), здесь поля
// скрываются целиком — это форма настроек по умолчанию, а не форма конкретного заказа.
function eslApplyVisibilityRule(target, values, match) {
	document.querySelectorAll('#eslCarrierTabsWrap [data-esl-key="' + target + '"]').forEach(function (wrapper) {
		wrapper.style.display = match ? '' : 'none';

		// Скрытый чекбокс не должен молча оставаться "включённым" в сохранённых настройках —
		// снимаем галку вместе со скрытием.
		if (!match) {
			wrapper.querySelectorAll('input[type="checkbox"]').forEach(function (checkbox) {
				checkbox.checked = false;
			});
		}
	});
}

function eslSyncVisibilityController(el) {
	let value = el.type === 'checkbox' ? (el.checked ? '1' : '0') : el.value;

	if (el.dataset.eslVisibleTarget && el.dataset.eslVisibleValue !== undefined) {
		let values = el.dataset.eslVisibleValue.split(',');
		eslApplyVisibilityRule(el.dataset.eslVisibleTarget, values, values.includes(String(value)));
	}
	if (el.dataset.eslVisibleTarget2 && el.dataset.eslVisibleValue2 !== undefined) {
		let values2 = el.dataset.eslVisibleValue2.split(',');
		eslApplyVisibilityRule(el.dataset.eslVisibleTarget2, values2, values2.includes(String(value)));
	}
}

function eslSyncAllVisibilityControllers() {
	document.querySelectorAll('#eslCarrierTabsWrap [data-esl-visible-target]').forEach(eslSyncVisibilityController);
}

document.addEventListener('change', function (e) {
	if (e.target.dataset && e.target.dataset.eslVisibleTarget && e.target.closest('#eslCarrierTabsWrap')) {
		eslSyncVisibilityController(e.target);
	}
});

function eslRun() {
	let AdminSettingsEsl = {
		enablePluginCheckbox: document.getElementById('enablePlugin'),
		enablePluginPriceShippingCheckbox: document.getElementById('enablePluginPriceShipping'),
		enablePluginLogCheckbox: document.getElementById('enablePluginLog'),
		uninstallDeleteDataCheckbox: document.getElementById('uninstallDeleteData'),
		apiKeyInput: document.getElementById('apiKeyInput'),
		apiKeyForm: document.getElementById('apiKeyForm'),
		apiKeyStatusBlock: document.getElementById('apiKeyStatusBlock'),
		apiKeyStatusBadge: document.getElementById('apiKeyStatusBadge'),
		apiKeyStatusErrorMsg: document.getElementById('apiKeyStatusErrorMsg'),
		apiKeyStatusBalance: document.getElementById('apiKeyStatusBalance'),
		apiKeyStatusPaidDaysText: document.getElementById('apiKeyStatusPaidDaysText'),
		apiKeyStatusFreeDaysBlock: document.getElementById('apiKeyStatusFreeDaysBlock'),
		apiKeyStatusFreeDays: document.getElementById('apiKeyStatusFreeDays'),
		apiKeyWCartInput: document.getElementById('apiKeyWCartInput'),
		apiKeyWCartForm: document.getElementById('apiKeyWCartForm'),
		apiKeyYaInput: document.getElementById('apiKeyYaInput'),
		apiKeyYaForm: document.getElementById('apiKeyYaForm'),
		widgetSecretCodeInput: document.getElementById('eslWidgetSecretCode'),
		widgetSecretCodeForm: document.getElementById('eslWidgetSecretCodeForm'),
		widgetKeyInput: document.getElementById('eslWidgetKey'),
		widgetKeyForm: document.getElementById('eslWidgetKeyForm'),
		widgetButInput: document.getElementById('eslWidgetBut'),
		widgetButForm: document.getElementById('eslWidgetButForm'),
		eslPayTypeForm: document.getElementById('eslPayTypeForm'),
		generalOptionsWrapperSelector: '.wc-esl-settings-general-options .card-body',
		widgetWrapperSelector: '.wc-esl-settings-widget .card-body',
		addWrapperSelector: '#eslAddForm',
		exportWrapperSelector: '.wc-esl-settings-export .card-body',
		carrierTabsWrapperSelector: '#eslCarrierTabsWrap',
		statusWrapperSelector: '#eslStatusFormWrap',
		dimensionMeasurement: document.getElementById('dimensionMeasurement'),
		addForm: document.getElementById('eslAddForm'),
		exportForm: document.getElementById('eslExportForm'),
		enableFrameCheckbox: document.getElementById('enableFrame'),
		statusSave: document.getElementById('statusSave'),
		eslAddFieldForm: 'eslAddFieldForm',
		buttonAddFieldForm: document.getElementById('buttonModalAddField'),
		eslAddFieldSelector: '.modal-esl-frame .modal_content',

		init: function () {
			this.enablePluginCheckbox.addEventListener('change', this.changeEnablePluginCheckbox.bind({
				_self: this
			}));

			this.enablePluginPriceShippingCheckbox.addEventListener('change', this.changeEnablePluginPriceShippingCheckbox.bind({
				_self: this
			}));

			this.enablePluginLogCheckbox.addEventListener('change', this.changeEnablePluginLogCheckbox.bind({
				_self: this
			}));

			if (this.uninstallDeleteDataCheckbox) {
				this.uninstallDeleteDataCheckbox.addEventListener('change', this.changeUninstallDeleteDataCheckbox.bind({
					_self: this
				}));
			}

			this.apiKeyForm.addEventListener('submit', this.submitApiKeyForm.bind({
				_self: this
			}));

			this.apiKeyWCartForm.addEventListener('submit', this.submitApiKeyWCartForm.bind({
				_self: this
			}));

			this.apiKeyYaForm.addEventListener('submit', this.submitApiKeyYaForm.bind({
				_self: this
			}));

			this.widgetSecretCodeForm.addEventListener('submit', this.submitWidgetSecretCodeForm.bind({
				_self: this
			}));

			this.widgetKeyForm.addEventListener('submit', this.submitWidgetKeyForm.bind({
				_self: this
			}));
			this.widgetButForm.addEventListener('submit', this.submitWidgetButForm.bind({
				_self: this
			}));
			this.dimensionMeasurement.addEventListener('change', this.changeDimensionMeasurementSelect.bind({
				_self: this
			}));
			this.addForm.addEventListener('submit', this.submitAddForm.bind({
				_self: this
			}));

			this.enableFrameCheckbox.addEventListener('change', this.changeEnableFrameCheckbox.bind({
				_self: this
			}));
			if(this.statusSave){
				this.statusSave.addEventListener('click', this.statusSaveForm.bind({
					_self: this
				}));
				sortable('.sortable', {
					connectWith: 'js-connected'
				});
				sortable('.sortable-copy', {
					copy: true,
					connectWith: 'js-connected'
				});

				// Крестик удаления рендерится в PHP только для статусов, уже сохранённых в базе
				// (see views/settings.php: $status_form). Свежая копия статуса, перетащенная из
				// правого списка, приходит без него — добавляем крестик сразу же, не дожидаясь
				// сохранения и перезагрузки страницы. Заодно не даём положить один и тот же
				// статус (по атрибуту name — слаг статуса WooCommerce) дважды в одну и ту же
				// зону: и внутри одной строки ESL-статуса, и обратно в правый пул "доступных"
				// (там оригинал лежит постоянно, так что "возврат" туда — по сути удаление
				// перетащенной копии, а не второй такой же элемент).
				document.querySelectorAll('.sortable, .sortable-copy').forEach(function (list) {
					list.addEventListener('sortupdate', function (e) {
						let destination = e.detail && e.detail.destination ? e.detail.destination.container : null;
						let droppedItem = e.detail ? e.detail.item : null;
						if (!destination || !droppedItem) {
							return;
						}

						let isInnerRow = destination.classList.contains('js-inner-connected');
						let isPool = destination.classList.contains('js-connected');
						if (!isInnerRow && !isPool) {
							return;
						}

						let statusKey = droppedItem.getAttribute('name');
						let isDuplicate = Array.from(destination.querySelectorAll('li.esl-status__wp')).some(function (item) {
							return item !== droppedItem && item.getAttribute('name') === statusKey;
						});

						if (isDuplicate) {
							droppedItem.remove();
							return;
						}

						if (isInnerRow) {
							if (!droppedItem.querySelector('.sortable-delete')) {
								let del = document.createElement('span');
								del.className = 'sortable-delete';
								del.textContent = 'х';
								del.addEventListener('click', function () {
									sortableDelete(del);
								});
								droppedItem.appendChild(del);
							}
						} else {
							let del = droppedItem.querySelector('.sortable-delete');
							if (del) {
								del.remove();
							}
						}
					});
				});
			}
			if(this.exportForm){
                // Проверяем после загрузки полей и открываем вкладку с ошибкой.
                this.exportForm.noValidate = true;
				this.exportForm.addEventListener('submit', this.submitExportForm.bind({
					_self: this
				}));
			}

			// Поля "Дополнительных настроек" каждой службы (тарифы, ОПФ, объединение мест
			// и т.п.) грузятся лениво по клику на вкладку — часть служб дёргает живой API.
			// Активная по умолчанию вкладка грузится сразу, остальные — при первом клике.
			let _selfTabs = this;
			document.querySelectorAll(this.carrierTabsWrapperSelector + ' .nav-link[data-toggle="tab"]').forEach(function (link) {
				link.addEventListener('click', function () {
					let targetSelector = link.getAttribute('href');
					let pane = targetSelector ? document.querySelector(targetSelector) : null;
					let container = pane ? pane.querySelector('.esl-carrier-extra-fields') : null;
					_selfTabs.loadCarrierExtraFields(container);
				});
			});
			this.loadCarrierExtraFields(document.querySelector(this.carrierTabsWrapperSelector + ' .tab-pane.show.active .esl-carrier-extra-fields'));
			eslSyncAllVisibilityControllers();
			if(this.buttonAddFieldForm){
				this.buttonAddFieldForm.addEventListener('click', this.submitAddFieldForm.bind({
					_self: this
				}));
			}
		},

		submitAddFieldForm: function (event) {
			event.preventDefault();

			let _self = this._self;
			let form = document.getElementById(_self.eslAddFieldForm);
			let type = form.getAttribute('data-type');
			let result = [];
			let data = new FormData(form);
			for (let [key, value] of data) {
				result.push({name:key, value:value});
			}

			PreloaderEsl.show(_self.eslAddFieldSelector);
			_self.changeAddField(result, type);
		},

		changeAddField: function (result, type) {
			let data = {};

			data.action = 'wc_esl_shipping_save_add_field';
			data.result = JSON.stringify(result);
			data.type = type;
			data.nonce = wc_esl_shipping_global.nonce;

			HttpClientEsl.post(data, this.callbackChangeAddField.bind({
				_self: this
			}));
		},

		callbackChangeAddField: function (response) {
			let _self = this._self;
			PushEsl.addItem(response.status, response.msg);
			PreloaderEsl.hide(_self.eslAddFieldSelector);
		},

		changeEnablePluginCheckbox: function (event) {
			let _self = this._self;
			let status = event.target.checked;

			PreloaderEsl.show(_self.generalOptionsWrapperSelector);

			_self.changePluginStatus(status);
		},

		changePluginStatus: function (status) {
			let data = {};

			data.action = 'wc_esl_shipping_change_enable_plugin';
			data.status = status ? 'true' : 'false';
			data.nonce = wc_esl_shipping_global.nonce;

			HttpClientEsl.post(data, this.callbackChangePluginStatus.bind({
				_self: this
			}));
		},

		callbackChangePluginStatus: function (response) {
			let _self = this._self;
			
			if (!response) {
				PushEsl.addItem('error', 'Нет ответа от сервера');
				PreloaderEsl.hide(_self.generalOptionsWrapperSelector);
				return;
			}
			
			if (response.status === 'success') {
				PushEsl.addItem(response.status, response.msg);
				// После успешного сохранения обновляем состояние чекбокса в соответствии с ответом
				if (response.data && response.data.wc_esl_shipping_plugin_enable) {
					const newValue = response.data.wc_esl_shipping_plugin_enable === 1 || response.data.wc_esl_shipping_plugin_enable === '1';
					_self.enablePluginCheckbox.checked = newValue;
				}
			} else {
				PushEsl.addItem(response.status, response.msg);
			}
			PreloaderEsl.hide(_self.generalOptionsWrapperSelector);
		},

		changeEnablePluginPriceShippingCheckbox: function (event) {
			let _self = this._self;
			let status = event.target.checked;

			PreloaderEsl.show(_self.generalOptionsWrapperSelector);

			_self.changePluginPriceShippingStatus(status);
		},

		changePluginPriceShippingStatus: function (status) {
			let data = {};

			data.action = 'wc_esl_shipping_change_enable_plugin_price_shipping';
			data.status = status ? 'true' : 'false';
			data.nonce = wc_esl_shipping_global.nonce;

			HttpClientEsl.post(data, this.callbackChangePluginPriceShippingStatus.bind({
				_self: this
			}));
		},

		callbackChangePluginPriceShippingStatus: function (response) {
			let _self = this._self;
			if (response && response.status === 'success') {
				PushEsl.addItem(response.status, response.msg);
				// После успешного сохранения обновляем состояние чекбокса в соответствии с ответом
				if (response.data && response.data.wc_esl_shipping_plugin_enable_price_shipping) {
					const newValue = response.data.wc_esl_shipping_plugin_enable_price_shipping === 1 || response.data.wc_esl_shipping_plugin_enable_price_shipping === '1';
					_self.enablePluginPriceShippingCheckbox.checked = newValue;
				}
			} else {
				console.error('Ответ не содержит status');
				PushEsl.addItem(response?.status || 'error', response?.msg || 'Ошибка');
			}
			PreloaderEsl.hide(_self.generalOptionsWrapperSelector);
		},


		changeUninstallDeleteDataCheckbox: function (event) {
			let _self = this._self;
			let data = {
				action: 'wc_esl_shipping_change_uninstall_delete_data',
				status: event.target.checked ? 'true' : 'false',
				nonce: wc_esl_shipping_global.nonce
			};

			PreloaderEsl.show(_self.generalOptionsWrapperSelector);

			HttpClientEsl.post(data, function (response) {
				if (response && response.status === 'success') {
					PushEsl.addItem(response.status, response.msg);
					if (response.data && typeof response.data.wc_esl_shipping_uninstall_delete_data !== 'undefined') {
						const v = response.data.wc_esl_shipping_uninstall_delete_data;
						_self.uninstallDeleteDataCheckbox.checked = v === 1 || v === '1';
					}
				} else {
					PushEsl.addItem(response?.status || 'error', response?.msg || 'Ошибка');
				}
				PreloaderEsl.hide(_self.generalOptionsWrapperSelector);
			});
		},

		changeEnablePluginLogCheckbox: function (event) {
			let _self = this._self;
			let status = event.target.checked;

			PreloaderEsl.show(_self.generalOptionsWrapperSelector);

			_self.changePluginLogStatus(status);
		},

		changePluginLogStatus: function (status) {
			let data = {};

			data.action = 'wc_esl_shipping_change_enable_plugin_log';
			data.status = status ? 'true' : 'false';
			data.nonce = wc_esl_shipping_global.nonce;

			HttpClientEsl.post(data, this.callbackChangePluginLogStatus.bind({
				_self: this
			}));
		},

		callbackChangePluginLogStatus: function (response) {
			let _self = this._self;
			if (response && response.status === 'success') {
				PushEsl.addItem(response.status, response.msg);
				if (response.data && response.data.wc_esl_shipping_plugin_enable_log) {
					const newValue = response.data.wc_esl_shipping_plugin_enable_log === 1 || response.data.wc_esl_shipping_plugin_enable_log === '1';
					_self.enablePluginLogCheckbox.checked = newValue;
				}
			} else {
				console.error('Ответ не содержит status');
				PushEsl.addItem(response?.status || 'error', response?.msg || 'Ошибка');
			}
			PreloaderEsl.hide(_self.generalOptionsWrapperSelector);
		},

		submitApiKeyForm: function (event) {
			event.preventDefault();

			let _self = this._self;
			let apiKey = _self.apiKeyInput.value;

			PreloaderEsl.show(_self.generalOptionsWrapperSelector);

			_self.changeApiKey(apiKey);
		},

		changeApiKey: function (apiKey) {
			let data = {};

			data.action = 'wc_esl_shipping_save_api_key';
			data.api_key = apiKey;
			data.nonce = wc_esl_shipping_global.nonce;

			HttpClientEsl.post(data, this.callbackChangeApiKey.bind({
				_self: this
			}));
		},

		callbackChangeApiKey: function (response) {
			let _self = this._self;
			if (response) {
				PushEsl.addItem(response.status || 'error', response.msg || 'Ошибка сохранения');
				let data = response.data || {};
				// Обновляем значение в форме (ключ сохраняется, даже если запрос
				// состояния аккаунта завершился ошибкой, например из-за баланса)
				if (data.wc_esl_shipping_api_key) {
					_self.apiKeyInput.value = data.wc_esl_shipping_api_key;
				}
				_self.updateApiKeyStatus(data);
			} else {
				PushEsl.addItem('error', 'Ошибка сохранения');
			}
			PreloaderEsl.hide(_self.generalOptionsWrapperSelector);
		},

		updateApiKeyStatus: function (data) {
			let _self = this;

			if (!_self.apiKeyStatusBlock) {
				return;
			}

			_self.apiKeyStatusBlock.style.display = '';

			let syncError = data.wc_esl_shipping_account_sync_error || '';
			let blocked = data.wc_esl_shipping_account_blocked === '1';

			_self.apiKeyStatusBadge.classList.remove('badge-danger', 'badge-success', 'badge-warning');
			if (syncError) {
				_self.apiKeyStatusBadge.textContent = 'Ошибка синхронизации';
				_self.apiKeyStatusBadge.classList.add('badge-warning');
			} else if (blocked) {
				_self.apiKeyStatusBadge.textContent = 'Заблокирован';
				_self.apiKeyStatusBadge.classList.add('badge-danger');
			} else {
				_self.apiKeyStatusBadge.textContent = 'Активен';
				_self.apiKeyStatusBadge.classList.add('badge-success');
			}

			if (_self.apiKeyStatusErrorMsg) {
				_self.apiKeyStatusErrorMsg.textContent = syncError;
				_self.apiKeyStatusErrorMsg.style.display = syncError ? '' : 'none';
			}

			_self.apiKeyStatusBalance.textContent = data.wc_esl_shipping_account_balance || '';
			_self.apiKeyStatusPaidDaysText.textContent = data.wc_esl_shipping_account_paid_days_text || '';

			let freeDays = data.wc_esl_shipping_account_free_days || '';
			_self.apiKeyStatusFreeDays.textContent = freeDays;
			_self.apiKeyStatusFreeDaysBlock.style.display = (freeDays && freeDays !== '0') ? '' : 'none';
		},

		submitApiKeyWCartForm: function (event) {
			event.preventDefault();

			let _self = this._self;
			let apiKey = _self.apiKeyWCartInput.value;

			PreloaderEsl.show(_self.generalOptionsWrapperSelector);

			_self.changeApiKeyWCart(apiKey);
		},

		changeApiKeyWCart: function (apiKey) {
			let data = {};

			data.action = 'wc_esl_shipping_save_api_key_wcart';
			data.api_key = apiKey;
			data.nonce = wc_esl_shipping_global.nonce;

			HttpClientEsl.post(data, this.callbackChangeApiKeyWCart.bind({
				_self: this
			}));
		},

		callbackChangeApiKeyWCart: function (response) {
			let _self = this._self;
			if (response && typeof response.key_warning === 'string') {
				_self.updateWidgetKeyWarning(response.key_warning);
			}
			if (response && (response.status === 'success' || response.status === 'warning')) {
				PushEsl.addItem(response.status, response.msg);
				// Обновляем значение в форме
				if (response.data) {
					_self.apiKeyWCartInput.value = response.data;
				}
			} else {
				PushEsl.addItem(response?.status || 'error', response?.msg || 'Ошибка сохранения');
			}
			PreloaderEsl.hide(_self.generalOptionsWrapperSelector);
		},

		// Предупреждение о ключе корзинного виджета под переключателем виджета (views/settings.php)
		updateWidgetKeyWarning: function (text) {
			let row = document.getElementById('eslWidgetKeyWarning');
			if (!row) return;
			let alert = row.querySelector('.alert');
			if (alert) alert.textContent = text;
			row.style.display = text ? '' : 'none';
		},

		submitApiKeyYaForm: function (event) {
			event.preventDefault();

			let _self = this._self;
			let apiKeyYa = _self.apiKeyYaInput.value;

			PreloaderEsl.show(_self.generalOptionsWrapperSelector);

			_self.changeApiKeyYa(apiKeyYa);
		},

		changeApiKeyYa: function (apiKeyYa) {
			let data = {};

			data.action = 'wc_esl_shipping_save_api_key_ya';
			data.api_key_ya = apiKeyYa;
			data.nonce = wc_esl_shipping_global.nonce;

			HttpClientEsl.post(data, this.callbackChangeApiKey.bind({
				_self: this
			}));
		},

		callbackChangeApiKeyYa: function (response) {
			let _self = this._self;
			if (response && response.status === 'success') {
				PushEsl.addItem(response.status, response.msg);
				if (response.data) {
					_self.apiKeyYaInput.value = response.data;
				}
			} else {
				PushEsl.addItem(response?.status || 'error', response?.msg || 'Ошибка сохранения');
			}
			PreloaderEsl.hide(_self.generalOptionsWrapperSelector);
		},

		submitWidgetSecretCodeForm: function (event) {
			event.preventDefault();

			let _self = this._self;
			let secretCode = _self.widgetSecretCodeInput.value;

			PreloaderEsl.show(_self.widgetWrapperSelector);

			_self.changeWidgetSecretCode(secretCode);
		},

		changeWidgetSecretCode: function (secretCode) {
			let data = {};

			data.action = 'wc_esl_shipping_save_widget_secret_code';
			data.secret_code = secretCode;
			data.nonce = wc_esl_shipping_global.nonce;

			HttpClientEsl.post(data, this.callbackChangeWidgetSecretCode.bind({
				_self: this
			}));
		},

		callbackChangeWidgetSecretCode: function (response) {
			let _self = this._self;
			if (response && response.status === 'success') {
				PushEsl.addItem(response.status, response.msg);
				if (response.data) {
					_self.widgetSecretCodeInput.value = response.data;
				}
			} else {
				PushEsl.addItem(response?.status || 'error', response?.msg || 'Ошибка сохранения');
			}
			PreloaderEsl.hide(_self.widgetWrapperSelector);
		},

		submitWidgetKeyForm: function (event) {
			event.preventDefault();

			let _self = this._self;
			let widgetKey = _self.widgetKeyInput.value;

			PreloaderEsl.show(_self.widgetWrapperSelector);

			_self.changeWidgetKey(widgetKey);
		},

		changeWidgetKey: function (widgetKey) {
			let data = {};

			data.action = 'wc_esl_shipping_save_widget_key';
			data.widget_key = widgetKey;
			data.nonce = wc_esl_shipping_global.nonce;

			HttpClientEsl.post(data, this.callbackChangeWidgetKey.bind({
				_self: this
			}));
		},

		callbackChangeWidgetKey: function (response) {
			let _self = this._self;
			if (response && response.status === 'success') {
				PushEsl.addItem(response.status, response.msg);
				if (response.data) {
					_self.widgetKeyInput.value = response.data;
				}
			} else {
				PushEsl.addItem(response?.status || 'error', response?.msg || 'Ошибка сохранения');
			}
			PreloaderEsl.hide(_self.widgetWrapperSelector);
		},

		submitWidgetButForm: function (event) {
			event.preventDefault();

			let _self = this._self;
			let widgetBut = _self.widgetButInput.value;

			PreloaderEsl.show(_self.widgetWrapperSelector);

			_self.changeWidgetBut(widgetBut);
		},

		changeWidgetBut: function (widgetBut) {
			let data = {};

			data.action = 'wc_esl_shipping_save_widget_but';
			data.widget_but = widgetBut;
			data.nonce = wc_esl_shipping_global.nonce;

			HttpClientEsl.post(data, this.callbackChangeWidgetBut.bind({
				_self: this
			}));
		},

		callbackChangeWidgetBut: function (response) {
			let _self = this._self;
			if (response && response.status === 'success') {
				PushEsl.addItem(response.status, response.msg);
				if (response.data) {
					_self.widgetButInput.value = response.data;
				}
			} else {
				PushEsl.addItem(response?.status || 'error', response?.msg || 'Ошибка сохранения');
			}
			PreloaderEsl.hide(_self.widgetWrapperSelector);
		},


		submitEslPayTypeForm: function (event) {
			event.preventDefault();

			let _self = this._self;

			let inputs = document.querySelectorAll('#eslPayTypeForm input[type="radio"]:checked');

			if(inputs.length > 0) {
				inputs.forEach(function () {});
			}
		},


		changeDimensionMeasurementSelect: function (event) {
			let _self = this._self;
			let status = event.target.value;

			PreloaderEsl.show(_self.generalOptionsWrapperSelector);

			_self.changeDimensionMeasurementStatus(status);
		},

		changeDimensionMeasurementStatus: function (status) {
			let data = {};

			data.action = 'wc_esl_shipping_change_dimension_measurement';
			data.status = status;
			data.nonce = wc_esl_shipping_global.nonce;

			HttpClientEsl.post(data, this.callbackDimensionMeasurementStatus.bind({
				_self: this
			}));
		},

		callbackDimensionMeasurementStatus: function (response) {
			let _self = this._self;
			if (response && response.status === 'success') {
				PushEsl.addItem(response.status, response.msg);
				if (response.data && response.data.wc_esl_shipping_dimension_measurement) {
					_self.dimensionMeasurement.value = response.data.wc_esl_shipping_dimension_measurement;
				}
			} else {
				PushEsl.addItem(response?.status || 'error', response?.msg || 'Ошибка сохранения');
			}
			PreloaderEsl.hide(_self.generalOptionsWrapperSelector);
		},


		submitAddForm: function (event) {
			event.preventDefault();

			let _self = this._self;
			let form = _self.addForm;
			if (form.getAttribute('aria-busy') === 'true') return;
			let result = [];
			// form.elements - и поля вне формы с form="eslAddForm" (планировщик статусов на вкладке «Выгрузка заказов»)
			Array.from(form.elements).forEach( element => {
				if (element.classList && element.classList.contains('checkbox')) {
					element.value = element.checked
				}
			})

			let data = new FormData(form);
			for (let [key, value] of data) {
				result.push({name:key, value:value});
			}

			form.setAttribute('aria-busy', 'true');
			_self.addFormButtons().forEach(button => { button.disabled = true; });
			// Прелоадер - в карточке, где нажали «Сохранить» (у формы вторая кнопка - в планировщике статусов)
			let submitter = event.submitter;
			_self.addPreloaderSelector = (submitter && submitter.closest('#eslCronStatusWrap')) ? '#eslCronStatusWrap' : _self.addWrapperSelector;
			PreloaderEsl.show(_self.addPreloaderSelector);

			_self.changeAddForm(result);
		},

		changeAddForm: function (addForm) {
			let data = {};

			data.action = 'wc_esl_shipping_save_add_form';
			data.add_form = JSON.stringify(addForm);
			data.nonce = wc_esl_shipping_global.nonce;

			HttpClientEsl.post(data, this.callbackChangeAddForm.bind({
				_self: this
			}));
		},

		addFormButtons: function () {
			return Array.from(this.addForm.elements).filter(el => el.type === 'submit');
		},

		callbackChangeAddForm: function (response) {
			let _self = this._self;
			PreloaderEsl.hide(_self.addPreloaderSelector || _self.addWrapperSelector);
			_self.addForm.removeAttribute('aria-busy');
			_self.addFormButtons().forEach(button => { button.disabled = false; });
			if (!response) {
				PushEsl.error('Не удалось сохранить дополнительные настройки. Повторите попытку.');
				return;
			}
			PushEsl.addItem(response.status, response.msg);
		},

		submitExportForm: function (event) {
			event.preventDefault();

			let _self = this._self;
			let form = _self.exportForm;

			// У #eslExportForm две кнопки "Сохранить" в разных карточках — "Адрес
			// отправителя" сверху и "Настройки транспортных компаний" снизу (там поля
			// связаны через form="eslExportForm", а не вложенность). Прелоадер должен
			// появляться там, где реально нажали, а не всегда в верхнем блоке.
			let submitter = event.submitter;
			_self.exportPreloaderTarget = (submitter && submitter.closest(_self.carrierTabsWrapperSelector))
				? _self.carrierTabsWrapperSelector
				: _self.exportWrapperSelector;
			PreloaderEsl.show(_self.exportPreloaderTarget);

			// Сохранение вкладки — полная перезапись опции, поэтому перед сборкой
			// FormData нужно гарантированно догрузить "Дополнительные настройки" всех
			// служб, а не только той вкладки, которую мерчант успел открыть — иначе
			// настройки ещё не открытых вкладок будут потеряны при сохранении.
			_self.ensureAllCarrierExtraFieldsLoaded().then(function () {
                if (!form.checkValidity()) {
                    PreloaderEsl.hide(_self.exportPreloaderTarget);
                    const invalid = Array.from(form.elements).find(input => !input.validity.valid);
                    const pane = invalid && invalid.closest('.tab-pane');
                    if (pane) {
                        const tab = document.querySelector('[href="#' + pane.id + '"]');
                        if (tab) tab.click();
                        pane.classList.add('show');
                    }
                    if (invalid) {
                        const wrapper = invalid.closest('[data-esl-key]');
                        if (wrapper) wrapper.style.display = '';
                        invalid.title = invalid.title || 'Проверьте значение поля.';
                    }
                    form.reportValidity();
                    return;
                }
				let result = [];
				let data = new FormData(form);
				for (let [key, value] of data) {
					result.push({name:key, value:value});
				}

				_self.changeExportForm(result);
			});
		},

		loadCarrierExtraFields: function (containerEl) {
			if (!containerEl || containerEl.getAttribute('data-loaded') === '1') {
				return Promise.resolve();
			}
			containerEl.setAttribute('data-loaded', '1');

			return new Promise(function (resolve) {
				let data = {};
				data.action = 'wc_esl_shipping_get_export_fields';
				data.type = containerEl.getAttribute('data-carrier');
				data.nonce = wc_esl_shipping_global.nonce;

				HttpClientEsl.post(data, function (result) {
					if (result && result.success === true) {
						containerEl.innerHTML = result.data;
						eslSyncAllVisibilityControllers();
					}
					resolve();
				});
			});
		},

		ensureAllCarrierExtraFieldsLoaded: function () {
			let _self = this;
			let promises = [];
			document.querySelectorAll(_self.carrierTabsWrapperSelector + ' .esl-carrier-extra-fields').forEach(function (containerEl) {
				promises.push(_self.loadCarrierExtraFields(containerEl));
			});
			return Promise.all(promises);
		},

		changeExportForm: function (exportForm) {
			let data = {};

			data.action = 'wc_esl_shipping_save_export_form';
			data.export_form = JSON.stringify(exportForm);
			data.nonce = wc_esl_shipping_global.nonce;

			HttpClientEsl.post(data, this.callbackChangeExportForm.bind({
				_self: this
			}));
		},

		callbackChangeExportForm: function (response) {
			let _self = this._self;
			PushEsl.addItem(response.status, response.msg);
			PreloaderEsl.hide(_self.exportPreloaderTarget || _self.exportWrapperSelector);
		},

		statusSaveForm: function (event) {
			event.preventDefault();
			let _self = this._self;

			let form = sortable('.sortable', 'serialize')
			let length = form.length-1,
				element = null,
				elementParent,
				elementParentName,
				elementLength,
				elementItems,
				result = {}

			for (let i = 0; i <= length; i++) {
				let item,
					itemName,
					itemDesc

				element = form[i]
				elementParent = element.container.node
				elementParentName = elementParent.getAttribute("name")
				elementItems = element.items
				elementLength = elementItems.length
				result[elementParentName] = []

				for (let i = 0; i < elementLength; i++) {
					item = elementItems[i].node
					itemName = item.getAttribute("name")
					itemDesc = item.getAttribute("data-desc")
					result[elementParentName][i] = {'name': itemName, 'desc': itemDesc}
				}
			}

			PreloaderEsl.show(_self.statusWrapperSelector);
			_self.changeStatusSaveForm(result);
		},

		changeStatusSaveForm: function (statusForm) {
			let data = {};

			data.action = 'wc_esl_shipping_save_status_form';
			data.export_form = JSON.stringify(statusForm);
			data.nonce = wc_esl_shipping_global.nonce;

			HttpClientEsl.post(data, this.callbackChangeStatusSaveForm.bind({
				_self: this
			}));
		},

		callbackChangeStatusSaveForm: function (response) {
			let _self = this._self;
			if (response && response.msg) {
				PushEsl.addItem(response.status || (response.success ? 'success' : 'error'), response.msg);
			} else {
				PushEsl.addItem('error', 'Нет ответа от сервера');
			}
			PreloaderEsl.hide(_self.statusWrapperSelector);
		},

		changeEnableFrameCheckbox: function (event) {
			let _self = this._self;
			let status = event.target.checked;

			PreloaderEsl.show(_self.generalOptionsWrapperSelector);

			_self.changeFrameStatus(status);
		},

		changeFrameStatus: function (status) {
			let data = {};

			data.action = 'wc_esl_shipping_change_enable_frame';
			data.status = status ? 'true' : 'false';
			data.nonce = wc_esl_shipping_global.nonce;

			HttpClientEsl.post(data, this.callbackChangeFrameStatus.bind({
				_self: this
			}));
		},

		callbackChangeFrameStatus: function (response) {
			let _self = this._self;
			if (response && response.status === 'success') {
				PushEsl.addItem(response.status, response.msg);
				if (response.data && response.data.wc_esl_shipping_frame_enable) {
					const newValue = response.data.wc_esl_shipping_frame_enable === 1 || response.data.wc_esl_shipping_frame_enable === '1';
					_self.enableFrameCheckbox.checked = newValue;
				}
			} else {
				console.error('Ответ не содержит status');
				PushEsl.addItem(response?.status || 'error', response?.msg || 'Ошибка');
			}
			PreloaderEsl.hide(_self.generalOptionsWrapperSelector);
		},


	};

	AdminSettingsEsl.init();
}

function sortableDelete(elem){
	elem.parentNode.remove();
}


(function( $ ) {

	$( document ).ready( function( e ) {
		$('#updateCache').click(function(e) {
			e.preventDefault();

			PreloaderEsl.show('.wc-esl-settings-general-options .card-body');

			$.ajax({
				method: 'POST',
				url: wc_esl_shipping_global.ajaxUrl,
				async: true,
				data: {
					action : 'wc_esl_update_cache',
					nonce : wc_esl_shipping_global.nonce,
				},
				dataType: 'json',
				success: function( response ) {

					PreloaderEsl.hide('.wc-esl-settings-general-options .card-body');
					PushEsl.addItem(response.success ? 'success' : 'error', response.msg);
				}
			});
		});

		$('#eslPayTypeForm').submit(function(e) {
			e.preventDefault();

			let formData = $(this).serialize();

			if(formData.length < 1) return;

			PreloaderEsl.show('#eslPayTypeForm');

			$.ajax({
				method: 'POST',
				url: wc_esl_shipping_global.ajaxUrl,
				async: true,
				data: {
					action : 'wc_esl_save_payment_method',
					nonce : wc_esl_shipping_global.nonce,
					formData
				},
				dataType: 'json',
				success: function( response ) {

					PreloaderEsl.hide('#eslPayTypeForm');
					PushEsl.addItem(response.success ? 'success' : 'error', response.msg);
				}
			});
		});


		$('.upload_image_button').click(function( event ){

			event.preventDefault();

			const button = $(this);

			const customUploader = wp.media({
				title: 'Выберите изображение для загрузки',
				library : {
					type : 'image'
				},
				button: {
					text: 'Выбрать изображение'
				},
				multiple: false
			});

			customUploader.on('select', function() {

				const image = customUploader.state().get('selection').first().toJSON();

				button.parent().prev().attr( 'src', image.url );
				button.prev().val( image.id );

			});

			customUploader.open();
		});

		$('.remove_image_button').click(function( event){

			event.preventDefault();

			const $button = $(this);

			window.EslConfirm.show( "Вы уверены?", function () {
				$button.parent().prev().attr('src', '');
				$button.prev().prev().val('');
			} );
		});
	});

})( jQuery );
window.addEventListener('load', () => {
    const root = document.getElementById('esl-sender-cities');
    if (!root) return;
    const input = root.querySelector('.esl-sender-cities-data');
    const list = root.querySelector('.esl-sender-cities-list');
    const results = root.querySelector('.esl-sender-cities-results');
    const query = root.querySelector('.esl-sender-cities-query');
    const status = root.querySelector('.esl-sender-cities-status');
    let cities = JSON.parse(input.value || '[]');
    let searchId = 0;
    const label = city => city.name + (city.region ? ' (' + city.region + ')' : '');
    function render() {
        list.replaceChildren();
        cities.forEach((city, index) => {
            const row = document.createElement('p');
            row.className = 'esl-sender-cities-item';
            const name = document.createElement('span');
            name.textContent = label(city);
            row.appendChild(name);
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-sm btn-outline-danger';
            remove.textContent = 'Удалить';
            remove.addEventListener('click', () => { cities.splice(index, 1); render(); status.textContent = 'Есть несохранённые изменения'; });
            row.appendChild(remove);
            list.appendChild(row);
        });
        input.value = JSON.stringify(cities);
    }
    function search() {
        if (query.value.trim().length < 2) return;
        const id = ++searchId;
        const loading = document.createElement('span');
        loading.className = 'esl-sender-cities-loading';
        loading.setAttribute('role', 'status');
        loading.setAttribute('aria-label', 'Поиск городов');
        const spinner = document.createElement('span');
        spinner.className = 'esl-sender-cities-spinner';
        spinner.setAttribute('aria-hidden', 'true');
        loading.appendChild(spinner);
        results.replaceChildren(loading);
        fetch(wc_esl_shipping_global.ajaxUrl, {
            method: 'POST',
            body: new URLSearchParams({ action: 'wc_esl_search_cities', target: query.value.trim(), typeFilter: 'false' })
        }).then(async response => {
            if (!response.ok) throw new Error('Ошибка HTTP ' + response.status + ' при поиске городов.');
            return response.json();
        }).then(response => {
            if (id !== searchId) return;
            if (!response || response.success !== true) {
                throw new Error(response?.message || 'Сервис поиска городов недоступен. Повторите попытку.');
            }
            results.replaceChildren();
            const found = Array.isArray(response.data) ? response.data.filter(city => city.fias && city.name) : [];
            if (!found.length) results.textContent = 'Города не найдены';
            found.forEach(city => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-light esl-sender-cities-result';
                button.textContent = label(city);
                button.addEventListener('click', () => {
                    if (!cities.some(item => item.fias === city.fias)) cities.push({ fias: city.fias, name: city.name, region: city.region || '' });
                    render();
                    results.replaceChildren();
                    query.value = '';
                    status.textContent = 'Есть несохранённые изменения';
                });
                results.appendChild(button);
            });
        }).catch(error => {
            if (id !== searchId) return;
            results.textContent = /cURL error 28|timed out/i.test(error.message)
                ? 'Сервис eShopLogistic не ответил вовремя. Повторите поиск через некоторое время.'
                : 'Не удалось выполнить поиск: ' + error.message;
        });
    }
    root.querySelector('.esl-sender-cities-search').addEventListener('click', search);
    root.querySelector('.esl-sender-cities-clear').addEventListener('click', () => {
        // Ignore responses from searches started before the reset.
        ++searchId;
        query.value = '';
        results.replaceChildren();
        query.focus();
    });
    query.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); search(); } });
    root.querySelector('.esl-sender-cities-save').addEventListener('click', async event => {
        event.target.disabled = true;
        status.textContent = 'Сохранение…';
        try {
            const response = await fetch(wc_esl_shipping_global.ajaxUrl, {
                method: 'POST',
                body: new URLSearchParams({ action: 'wc_esl_save_sender_cities', nonce: wc_esl_shipping_global.nonce, cities: JSON.stringify(cities) })
            });
            const result = await response.json();
            if (!result.success) throw new Error();
            cities = result.data;
            render();
            status.textContent = 'Города сохранены';
        } catch (error) { status.textContent = 'Ошибка сохранения. Повторите попытку.'; }
        finally { event.target.disabled = false; }
    });
    render();
});

// Keep delegated tooltips inside the viewport, including dynamically loaded fields.
(() => {
    let activeTip = null;
    function positionTooltip(tip) {
        const popup = tip.querySelector('p');
        if (!popup) return;
        const gutter = 12;
        const viewportWidth = document.documentElement.clientWidth;
        popup.style.maxWidth = Math.max(0, viewportWidth - gutter * 2) + 'px';
        const anchor = tip.getBoundingClientRect();
        const width = popup.offsetWidth;
        if (!width) return;
        const left = Math.max(gutter, Math.min(anchor.left, viewportWidth - width - gutter));
        tip.style.setProperty('--esl-tooltip-offset', (left - anchor.left) + 'px');
        tip.style.setProperty('--esl-tooltip-arrow', Math.max(6, Math.min(width - 18, anchor.left - left + 6)) + 'px');
    }
    function activate(event) {
        const tip = event.target.closest('.wc-esl-settings .help-tip');
        if (!tip) return;
        activeTip = tip;
        positionTooltip(tip);
    }
    document.addEventListener('mouseover', activate);
    document.addEventListener('focusin', activate);
    function reposition() {
        if (activeTip && activeTip.isConnected && activeTip.matches(':hover, :focus-within')) positionTooltip(activeTip);
    }
    window.addEventListener('resize', reposition);
    document.addEventListener('scroll', reposition, true);
})();

// Автовыгрузка заказов (views/settings-autoexport.php -> Ajax::saveAutoExport). Своя форма и своё
// сохранение: форма выгрузки (#eslExportForm) хранит поля плоско и не умеет списков значений.
(function () {
    function checked(form, name) {
        return Array.prototype.filter.call(form.querySelectorAll('input[name="' + name + '"]'), function (el) {
            return el.checked;
        }).map(function (el) {
            return el.value;
        });
    }

    function wire() {
        var form = document.getElementById('eslAutoExportForm');
        if (!form || typeof HttpClientEsl === 'undefined') {
            return;
        }
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var settings = {
                enabled: form.elements.enabled.checked ? '1' : '0',
                only_paid: form.elements.only_paid.checked ? '1' : '0',
                delay: form.elements.delay.value,
                error_status: form.elements.error_status.value,
                statuses: checked(form, 'statuses'),
                carriers: checked(form, 'carriers')
            };
            PreloaderEsl.show('#eslAutoExportWrap');
            HttpClientEsl.post({
                action: 'wc_esl_shipping_save_autoexport',
                settings: JSON.stringify(settings),
                nonce: wc_esl_shipping_global.nonce
            }, function (response) {
                PreloaderEsl.hide('#eslAutoExportWrap');
                if (!response) {
                    PushEsl.addItem('error', 'Нет ответа от сервера');
                    return;
                }
                PushEsl.addItem(response.status || (response.success ? 'success' : 'error'), response.msg || response.data || '');
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', wire);
    } else {
        wire();
    }
})();
