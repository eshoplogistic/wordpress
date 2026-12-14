// Run: node tests/unloading-request.js. No network requests.
const fs = require('fs'), vm = require('vm'), assert = require('assert');
let xhr, hidden, notices, success;
const context = {
    window: {addEventListener() {}}, document: {addEventListener() {}},
    jQuery: () => ({ready() {}}),
    wc_esl_shipping_global: {ajaxUrl: '/ajax'},
    PreloaderEsl: {show() {}, hide() { hidden++; }},
    PushEsl: {addItem(type, message) { notices.push({type, message}); }},
    XMLHttpRequest: class {
        constructor() { xhr = this; }
        open() {} setRequestHeader() {} send() {}
    }
};
vm.createContext(context);
vm.runInContext(fs.readFileSync(require('path').join(__dirname, '../assets/js/settings_unloading.js'), 'utf8'), context);
for (const scenario of ['html', 'empty', 'http', 'network', 'timeout', 'abort', 'invalid', 'failure', 'success']) {
    hidden = 0; notices = []; success = 0;
    context.eslSendUnloadingAction('action=test', response => {
        if (response.success) success++;
        else context.PushEsl.addItem('error', context.eslUnloadingMessage(response));
    });
    assert.equal(xhr.timeout, 60000);
    xhr.status = scenario === 'http' ? 502 : 200;
    xhr.responseText = scenario === 'html' ? '<html>Error</html>' : scenario === 'empty' ? '' :
        scenario === 'invalid' ? 'null' : JSON.stringify({success: scenario !== 'failure', data: 'Ошибка API'});
    if (['network', 'timeout', 'abort'].includes(scenario)) xhr['on' + (scenario === 'network' ? 'error' : scenario)]();
    else xhr.onload();
    assert(hidden > 0, scenario + ': loader must be hidden');
    assert.equal(success, scenario === 'success' ? 1 : 0, scenario);
    if (scenario !== 'success') {
        assert.equal(notices.length, 1, scenario);
        assert(notices[0].message.length > 0, scenario);
    }
}
console.log('OK: malformed responses, HTTP/network failures, timeout, abort, API failure and success release loader without false success');

const passportFields = [{}, {}].map(() => ({input: {}, querySelector() { return this.input; }}));
const innField = {input: {}, querySelector() { return this.input; }};
const kppField = {input: {name: 'receiver[requisites][kpp]'}, querySelector() { return this.input; }};
const baikalForm = {
    querySelectorAll(selector) {
        return selector === '.esl-baikal-receiver-individual' ? passportFields : [innField, kppField];
    }
};
for (const [type, showsPassport, showsInn, showsKpp] of [
    ['', false, false, false],
    ['1', true, false, false],
    ['5', false, true, true],
    ['9', false, true, false],
    ['1', true, false, false]
]) {
    context.eslSyncBaikalReceiverType({value: type, closest: () => baikalForm});
    for (const field of passportFields) {
        assert.strictEqual(field.hidden, !showsPassport);
        assert.strictEqual(field.input.disabled, !showsPassport);
    }
    assert.strictEqual(innField.hidden, !showsInn);
    assert.strictEqual(innField.input.disabled, !showsInn);
    assert.strictEqual(kppField.hidden, !showsKpp);
    assert.strictEqual(kppField.input.disabled, !showsKpp);
}
console.log('OK: Baikal recipient type controls visibility and submission of passport, INN and KPP fields');

const dellineFields = Object.fromEntries(
    ['individual', 'organization', 'legal'].map(group => [
        '.esl-delline-receiver-' + group,
        {input: {}, querySelector() { return this.input; }}
    ])
);
const dellineForm = {
    elements: {delivery_id: {value: 'delline'}},
    querySelectorAll(selector) { return [dellineFields[selector]]; }
};
for (const [type, visibleGroups] of [
    ['1', ['individual']],
    ['2', ['organization']],
    ['3', ['organization', 'legal']],
    ['1', ['individual']]
]) {
    context.eslSyncDellineReceiverType({value: type, form: dellineForm});
    for (const [selector, field] of Object.entries(dellineFields)) {
        const visible = visibleGroups.some(group => selector === '.esl-delline-receiver-' + group);
        assert.strictEqual(field.hidden, !visible);
        assert.strictEqual(field.input.disabled, !visible);
    }
}
console.log('OK: Delline recipient type controls documents, INN and legal form');

const pecomSenderType = {value: '1'};
const pecomSenderFields = {
    '.esl-pecom-sender-identity': {input: {}, querySelector() { return this.input; }},
    '.esl-pecom-sender-requisites': {input: {}, querySelector() { return this.input; }}
};
const pecomForm = {
    elements: {
        'sender[identity][type]': pecomSenderType,
        'receiver[identity][type]': {value: '3'},
        'delivery[simplified_issuance]': {checked: true}
    },
    querySelectorAll(selector) { return pecomSenderFields[selector] ? [pecomSenderFields[selector]] : []; }
};
for (const type of ['1', '3', '2', '3']) {
    pecomSenderType.value = type;
    context.eslSyncPecomFields(pecomForm);
    for (const [selector, field] of Object.entries(pecomSenderFields)) {
        const visible = type === '3' ? selector.endsWith('-identity') : selector.endsWith('-requisites');
        assert.strictEqual(field.hidden, !visible);
        assert.strictEqual(field.input.disabled, !visible);
    }
}
console.log('OK: PEK sender type controls visibility and submission of documents and organization details');
