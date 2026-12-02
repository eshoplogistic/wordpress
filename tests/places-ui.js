// Run: node tests/places-ui.js
const fs = require('fs'), vm = require('vm'), assert = require('assert');
const context = {window: {addEventListener() {}}, document: {addEventListener() {}}, jQuery: () => ({ready() {}})};
vm.createContext(context);
vm.runInContext(fs.readFileSync(require('path').join(__dirname, '../assets/js/settings_unloading.js'), 'utf8'), context);
const rows = [];
const table = {querySelectorAll: () => rows, querySelector: () => ({appendChild: row => rows.push(row)})};
function row() {
 const fields = ['product_id', 'quantity', 'price'].map(field => ({getAttribute: () => field}));
 return {fields, number: {}, setAttribute() {}, querySelectorAll: () => fields,
  querySelector() {return this.number;}, remove() {rows.splice(rows.indexOf(this), 1);}, cloneNode: row};
}
const wrapper = {querySelector: selector => selector === '.esl-places-table' ? table : {content: {firstElementChild: row()}}};
const add = () => context.eslAddPlaceRow({closest: () => wrapper});
add(); add(); add();
const first = rows[0];
context.eslDeletePlaceRow({closest: selector => selector === 'tr' ? first : table});
add();
assert.equal(rows.length, 3);
rows.forEach((row, i) => {
 assert.equal(row.number.textContent, i + 1);
 assert.equal(row.fields[0].name, `products[${i}][product_id]`);
});
assert.equal(context.eslCalculatePlacesSum([{quantity: 2, price: '10,50'}, {quantity: 3, price: 4}]), 33);
console.log('OK: add, delete first row, add again, unique indexes, quantity × price');
