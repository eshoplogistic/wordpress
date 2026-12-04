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
