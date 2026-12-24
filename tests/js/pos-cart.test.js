const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

test('product cards add items and use the current stock after a sale', () => {
    const template = fs.readFileSync(path.join(__dirname, '../../resources/views/shared/erp/sales/pos.blade.php'), 'utf8');
    const start = template.indexOf('    function unitForQuantity(');
    const end = template.indexOf('    function changeCartItemQty(', start);
    assert.ok(start >= 0 && end > start);

    const warnings = [];
    let renderCount = 0;
    const context = vm.createContext({
        cart: [],
        document: {},
        playChime: () => {},
        renderCart: () => { renderCount++; },
        Swal: { fire: (warning) => warnings.push(warning) },
    });
    vm.runInContext(template.slice(start, end), context);

    const product = {
        id: '42', productName: 'Baker\'s "Special" & <Bread>', price: '1500', stock: '2',
        unitSingular: 'Loaf', unitPlural: 'Loaves',
    };
    const card = { closest: () => ({ dataset: product }) };
    context.handleProductCardClick(card);
    assert.equal(context.cart[0].name, product.productName);
    assert.equal(context.cart[0].id, 42);
    assert.equal(context.cart[0].price, 1500);
    assert.equal(context.cart[0].qty, 1);
    context.handleProductCardClick(card);
    assert.equal(context.cart[0].qty, 2);
    context.handleProductCardClick(card);
    assert.equal(context.cart[0].qty, 2);
    assert.equal(warnings[0].title, 'Stock Limit Reached');
    assert.equal(renderCount, 2);

    context.cart.length = 0;
    product.stock = '0';
    context.handleProductCardClick(card);
    assert.equal(context.cart.length, 0);
    assert.equal(warnings[1].title, 'Out of Stock');
});
