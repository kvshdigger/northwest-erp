import { test } from 'node:test';
import assert from 'node:assert/strict';
import '../../docs/v2-prototype/finance.js';
const UI = globalThis.NorthwestFinanceUI;

test('formats money for display without altering source precision or currency', () => {
    assert.equal(UI.money('396923.3000', 'MYR'), 'MYR 396,923.30');
    assert.equal(UI.money('-1250.5', 'USD'), 'USD -1,250.50');
    assert.equal(UI.money('0', 'MYR'), 'MYR 0.00');
    assert.equal(UI.money(null), '—');
    assert.match(UI.cell('Amount', '1.8000 MYR'), /MYR 1\.80/);
    assert.equal(UI.cell('Reference', '1.8000 MYR'), '1.8000 MYR');
});

test('explains stored workflow statuses without changing their meaning', () => {
    assert.match(UI.status('purchase'), />Confirmed</);
    assert.match(UI.status('to approve'), />Awaiting Approval</);
    assert.match(UI.status('draft'), />Draft</);
    assert.match(UI.status('cancel'), />Cancelled</);
    assert.match(UI.status('pending'), />Pending Review</);
});

test('escapes external values in cells and status labels', () => {
    assert.equal(UI.cell('Vendor', '<img src=x onerror=alert(1)>'), '&lt;img src=x onerror=alert(1)&gt;');
    assert.doesNotMatch(UI.status('<script>alert(1)</script>'), /<script>/);
    assert.equal(UI.cell('Reference', 0), '0');
});

test('renders calendar dates independently of the browser timezone', () => {
    assert.equal(UI.cell('Date', '2026-12-03'), '03 Dec 2026');
    assert.equal(UI.cell('Reference', '2026-12-03'), '2026-12-03');
});

test('previews discounted line amounts without rounding stored inputs', () => {
    assert.equal(UI.lineAmount('2','100','10'),180);
    assert.equal(UI.lineAmount('3','0.125','0'),0.375);
    assert.equal(UI.lineAmount('2','100','100'),0);
    assert.equal(UI.lineAmount('','100','10'),0);
});

test('keeps company terms when a source quotation has no terms', () => {
    assert.equal(UI.sourceTerms('', 'Company invoice terms'), 'Company invoice terms');
    assert.equal(UI.sourceTerms('  \n ', 'Company invoice terms'), 'Company invoice terms');
    assert.equal(UI.sourceTerms(null, 'Company invoice terms'), 'Company invoice terms');
    assert.equal(UI.sourceTerms('Agreed quotation terms', 'Company invoice terms'), 'Agreed quotation terms');
});
