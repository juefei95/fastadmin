'use strict';
// Run with Node + Playwright Chromium. Uses the actual template, jQuery, Bootstrap and AMD module.
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');
const root = path.resolve(__dirname, '..');

test('wallet statistics: click-only requests, filters, metrics, retry, reopen, empty results and narrow layout', async () => {
    const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
    const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    let template = fs.readFileSync(path.join(root, 'application/admin/view/wallet/account/ledger.html'), 'utf8');
    template = template.replace(/\{:url\('wallet\/account\/ledger'\)\}/g, '/wallet/ledger')
        .replace(/\{(?:[:$]|\/?(?:volist|if|else|empty))[^}]*\}/g, '');
    const css = fs.readFileSync(path.join(root, 'public/assets/libs/bootstrap/dist/css/bootstrap.min.css'), 'utf8');
    const requests = [];
    let awaitingRequest;
    await page.route('https://wallet.test/**', async route => {
        if (new URL(route.request().url()).searchParams.get('statistics') === '1') {
            requests.push(route);
            if (awaitingRequest) { const resolve = awaitingRequest; awaitingRequest = null; resolve(route); }
        } else await route.fulfill({ contentType: 'text/html', body: '<!doctype html><style>' + css + '</style>' + template });
    });
    const nextRequest = () => new Promise(resolve => { awaitingRequest = resolve; });
    const fulfill = (route, data) => route.fulfill({ contentType: 'application/json', body: JSON.stringify(data) });
    const response = { code: 1, data: {
        dates: ['2026-12-03', '2026-12-04', '2026-12-05', '2026-12-06', '2026-12-07', '2026-12-08', '2026-12-09'],
        queried_at: '2026-12-09 15:00:00', filters: { user_id: 5, currency: 'coin', type: '' },
        rows: [
            { type: 'legacy_virtual', label: '旧版 · 虚拟定位', counts: [1, 1, 0, 0, 0, 0, 0], amounts: [-2, -2, 0, 0, 0, 0, 0] },
            { type: 'custom_type', label: '<img src=x onerror="window.injected=true">', counts: [0, 0, 0, 0, 0, 0, 1], amounts: [0, 0, 0, 0, 0, 0, 5] }
        ]
    } };
    const openButton = page.locator('.wallet-toolbar .js-wallet-statistics[data-wallet-period="week"]');
    const todayButton = page.locator('.wallet-toolbar .js-wallet-statistics[data-wallet-period="today"]');
    try {
        await page.goto('https://wallet.test/wallet/ledger');
        await page.addScriptTag({ path: path.join(root, 'public/assets/libs/jquery/dist/jquery.min.js') });
        await page.addScriptTag({ path: path.join(root, 'public/assets/libs/bootstrap/dist/js/bootstrap.min.js') });
        await page.evaluate(() => { window.define = (dependencies, factory) => { window.walletController = factory(window.jQuery, undefined, {}); }; });
        await page.addScriptTag({ path: path.join(root, 'public/assets/js/backend/wallet/account.js') });
        await page.evaluate(() => window.walletController.ledger());
        assert.equal(requests.length, 0, 'Loading the page must not query statistics');
        await page.locator('#ledger-user-id').fill('5');
        await page.locator('#ledger-currency').fill('coin');

        let incoming = nextRequest();
        await openButton.click();
        let route = await incoming;
        assert.equal(new URL(route.request().url()).searchParams.get('user_id'), '5');
        assert.equal(new URL(route.request().url()).searchParams.get('currency'), 'coin');
        await page.evaluate(() => window.jQuery('.wallet-toolbar .js-wallet-statistics').trigger('click'));
        assert.equal(requests.length, 1, 'Repeated clicks must share the pending request');
        await fulfill(route, response);
        await page.locator('#wallet-statistics-content').waitFor({ state: 'visible' });
        assert.match(await page.locator('#wallet-statistics-total').innerText(), /3 笔/);
        assert.equal(await page.locator('.wallet-stats-table tbody tr').count(), 2);
        assert.equal(await page.locator('.wallet-stats-table img').count(), 0, 'Type labels must be escaped');
        await page.locator('[data-wallet-metric="amounts"]').click();
        assert.match(await page.locator('#wallet-statistics-total').innerText(), /\+1 个/);
        await page.locator('#wallet-statistics-type').selectOption('legacy_virtual');
        assert.match(await page.locator('#wallet-statistics-total').innerText(), /-4 个/);
        assert.equal(requests.length, 1, 'Metric and local type switches must not query again');

        await page.setViewportSize({ width: 375, height: 800 });
        assert.ok(await page.locator('#wallet-statistics-modal .modal-dialog').evaluate(element => element.getBoundingClientRect().width <= 375));
        assert.ok(await page.locator('#wallet-statistics-content .table-responsive').evaluate(element => element.scrollWidth > element.clientWidth));
        await page.locator('#wallet-statistics-modal .modal-footer button').click();
        await page.locator('#wallet-statistics-modal').waitFor({ state: 'hidden' });
        await page.setViewportSize({ width: 1280, height: 900 });

        incoming = nextRequest();
        await openButton.click();
        route = await incoming;
        await fulfill(route, { code: 0, msg: '统计暂时失败' });
        await page.locator('#wallet-statistics-error').waitFor({ state: 'visible' });
        assert.match(await page.locator('#wallet-statistics-error').innerText(), /统计暂时失败/);
        incoming = nextRequest();
        await page.locator('#wallet-statistics-error button').click();
        route = await incoming;
        await route.abort('failed');
        await page.locator('#wallet-statistics-error').waitFor({ state: 'visible' });
        assert.match(await page.locator('#wallet-statistics-error').innerText(), /请求失败/);
        incoming = nextRequest();
        await page.locator('#wallet-statistics-error button').click();
        route = await incoming;
        const emptyResponse = JSON.parse(JSON.stringify(response));
        emptyResponse.data.rows = [];
        await fulfill(route, emptyResponse);
        await page.locator('#wallet-statistics-content').waitFor({ state: 'visible' });
        assert.match(await page.locator('.wallet-stats-table tbody').innerText(), /暂无流水/);
        assert.match(await page.locator('#wallet-statistics-total').innerText(), /0 笔/);
        assert.equal(requests.length, 4, 'Every reopen/retry must make a fresh request');
        await page.locator('#wallet-statistics-modal .modal-footer button').click();
        await page.locator('#wallet-statistics-modal').waitFor({ state: 'hidden' });
        incoming = nextRequest();
        await todayButton.click();
        route = await incoming;
        assert.equal(new URL(route.request().url()).searchParams.get('period'), 'today');
        await fulfill(route, { code: 0, msg: '今日统计暂时失败' });
        await page.locator('#wallet-statistics-error').waitFor({ state: 'visible' });
        incoming = nextRequest();
        await page.locator('#wallet-statistics-error button').click();
        route = await incoming;
        assert.equal(new URL(route.request().url()).searchParams.get('period'), 'today', 'Retry must keep the one-day range');
        const todayResponse = JSON.parse(JSON.stringify(response));
        todayResponse.data.dates = ['2026-12-09'];
        todayResponse.data.rows.forEach(row => {
            row.counts = row.counts.slice(-1);
            row.amounts = row.amounts.slice(-1);
        });
        await fulfill(route, todayResponse);
        await page.locator('#wallet-statistics-content').waitFor({ state: 'visible' });
        assert.match(await page.locator('#wallet-statistics-title').innerText(), /今日/);
        assert.equal(await page.locator('.wallet-stats-table thead th').count(), 2, 'Today should have one date column and no duplicate total');
        assert.match(await page.locator('#wallet-statistics-total').innerText(), /1 笔/);
        await page.locator('[data-wallet-metric="amounts"]').click();
        assert.match(await page.locator('#wallet-statistics-total').innerText(), /\+5 个/);
        assert.equal(requests.length, 6, 'Switching today metric must not query again');
        await page.setViewportSize({ width: 375, height: 800 });
        assert.ok(await page.locator('#wallet-statistics-modal .modal-dialog').evaluate(element => element.getBoundingClientRect().width <= 375));
        assert.deepEqual(errors, []);
    } finally {
        await browser.close();
    }
});
