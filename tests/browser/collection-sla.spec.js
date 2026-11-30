import { test, expect } from '@playwright/test';
import { mkdirSync, readFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';

const output = 'output/collection-sla-2026-11-30';
let bundle; let css;
const stats = (activated, within, median, max) => ({ activated, within_target: within, over_target: activated - within, within_target_percent: activated ? Math.round(1000 * within / activated) / 10 : null, median_seconds: median, max_seconds: max });
function report(period = 'today', empty = false) {
    return { period, timezone: 'Africa/Nairobi', as_of: '2026-11-30T15:00:00+03:00', window: { from: '2026-11-30T00:00:00+03:00', to: '2026-11-30T15:00:00+03:00' }, target_seconds: 120,
        summary: { ...stats(empty ? 0 : 130, empty ? 0 : 104, empty ? null : 90, empty ? null : 3900), captured: empty ? 0 : 138, waiting: empty ? 0 : 5, waiting_overdue: empty ? 0 : 3, oldest_waiting_seconds: empty ? null : 3600 },
        groups: { all: stats(130, 104, 90, 3900), automatic: stats(80, 78, 60, 130), staff: stats(45, 24, 121, 3900), unknown: stats(5, 2, 180, 1900) },
        coverage: { excluded: { historical: empty ? 0 : 2, funds_not_available: 0, conflicting_evidence: 0, incomplete_reference_lookup: 0, missing_payment_time: empty ? 0 : 1, missing_activation_time: 0, invalid_timing: 0 }, timing_basis: { provider: 130, phone_arrival: 5 } },
        definitions: { scope: 'All captured incoming office payment receipts in this period and receiving market.', rate: 'Within two minutes divided by measured completed activations. Waiting payments are shown separately and are not passes.' } };
}
test.beforeAll(() => {
    mkdirSync(output, { recursive: true });
    execFileSync('node_modules/.bin/esbuild', ['tests/browser/fixtures/collection-sla.jsx', '--bundle', '--format=iife', `--outfile=${output}/browser-bundle.js`, '--define:process.env.NODE_ENV="production"']);
    bundle = readFileSync(`${output}/browser-bundle.js`, 'utf8');
    const manifest = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'));
    css = manifest['resources/js/app.jsx'].css.map(path => readFileSync(`public/build/${path}`, 'utf8')).join('\n').replace(/@import\s*(?:"[^"]*"|'[^']*'|url\([^)]*\))[^;]*;/g, '');
});
async function setup(page, mode = 'ready') {
    const calls = []; const errors = []; let failed = false;
    await page.clock.install({ time: new Date('2026-11-30T12:00:00Z') });
    const staff = { id: 7, name: 'SLA fixture staff', role: 'admin', status: 'active', capabilities: { payments_workspace: true } };
    await page.addInitScript(user => { localStorage.setItem('crm_token', 'labelled-sla-fixture'); localStorage.setItem('crm_user', JSON.stringify(user)); }, staff);
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', async route => {
        const url = new URL(route.request().url());
        if (url.pathname === '/sla-fixture') return route.fulfill({ contentType: 'text/html', body: '<html><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><div id="fixture"></div></body></html>' });
        if (url.pathname.endsWith('/activation-sla')) {
            calls.push(url);
            if ((mode === 'error' || (mode === 'refresh-error' && calls.length > 1)) && !failed) { failed = true; return route.fulfill({ status: 503, json: { message: 'SLA temporarily unavailable.' } }); }
            if (mode === 'loading') await new Promise(resolve => setTimeout(resolve, 500));
            return route.fulfill({ json: report(url.searchParams.get('period'), mode === 'empty') });
        }
        if (url.pathname.endsWith('/crm/me')) return route.fulfill({ json: { user: staff } });
        if (url.pathname.endsWith('/capabilities')) return route.fulfill({ json: { enabled: true } });
        if (url.pathname.endsWith('/device-health')) return route.fulfill({ json: { devices: [], wallet_balances: [] } });
        return route.fulfill({ json: { accounts: [], checks: [], data: [], total: 0 } });
    });
    await page.goto('/sla-fixture'); await page.addStyleTag({ content: css }); await page.addScriptTag({ content: bundle });
    await expect(page.getByRole('heading', { name: 'Payment activation SLA', exact: true })).toBeVisible();
    return { calls, errors };
}
test('period toggles, custom apply and market follow their own complete cohort', async ({ page }) => {
    const { calls, errors } = await setup(page);
    await expect(page.getByText('104 of 130 measured activations')).toBeVisible();
    for (const [label, period] of [['This week', 'week'], ['This month', 'month']]) {
        await page.getByRole('button', { name: label, exact: true }).focus(); await page.keyboard.press('Enter');
        await expect.poll(() => calls.at(-1).searchParams.get('period')).toBe(period);
    }
    await page.getByRole('button', { name: 'Custom dates', exact: true }).click();
    await page.getByLabel('SLA from (EAT)', { exact: true }).fill('2026-11-01');
    await page.getByLabel('SLA through (EAT)', { exact: true }).fill('2026-11-29');
    await page.getByRole('button', { name: 'Apply SLA dates' }).click();
    await expect.poll(() => calls.at(-1).searchParams.get('date_to')).toBe('2026-11-29');
    expect(calls.at(-1).searchParams.get('date_from')).toBe('2026-11-01');
    await page.getByRole('combobox', { name: 'Receiving market', exact: true }).selectOption('5');
    await expect.poll(() => calls.at(-1).searchParams.get('platform_id')).toBe('5');
    const count = calls.length;
    await page.getByRole('button', { name: 'Needs action', exact: true }).click();
    await page.getByLabel('Reference, payer phone or full name', { exact: true }).fill('NOTFOUND');
    await expect(page.getByText('104 of 130 measured activations')).toBeVisible();
    expect(calls.length).toBe(count); expect(errors).toEqual([]);
});
for (const width of [1440, 390, 320]) test(`full SLA remains visible with empty receipt page at ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 1000 }); const { errors } = await setup(page);
    await expect(page.getByText('No payments in this view', { exact: true })).toBeVisible();
    await expect(page.getByText('104 of 130 measured activations')).toBeVisible();
    await expect(page.getByText('3 over 2 minutes · Oldest 1 h 0 min')).toBeVisible();
    await expect(page.getByRole('row', { name: /Customer service/ })).toContainText('45');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    await page.screenshot({ path: `${output}/sla-${width}.png`, fullPage: true }); expect(errors).toEqual([]);
});
test('loading, error retry and empty periods are honest', async ({ page }) => {
    await setup(page, 'error');
    await expect(page.getByRole('alert')).toContainText('SLA temporarily unavailable');
    await expect(page.getByText('104 of 130 measured activations')).toHaveCount(0);
    await page.getByRole('button', { name: 'Retry SLA' }).click();
    await expect(page.getByText('104 of 130 measured activations')).toBeVisible();
});
test('empty period shows zero coverage without a fabricated SLA rate', async ({ page }) => {
    await setup(page, 'empty'); await expect(page.getByText('No captured incoming payments in this period.')).toBeVisible();
    await expect(page.getByText('Activated within 2 minutes', { exact: true })).toHaveCount(0);
    await page.getByText('Coverage and definitions', { exact: false }).click();
    await expect(page.getByText('Historical imports: 0')).toBeVisible();
});
test('custom invalid dates prevent requests and CSV carries complete-period definitions', async ({ page }) => {
    const { calls } = await setup(page);
    await expect(page.getByRole('button', { name: 'Export SLA' })).toBeEnabled();
    const downloading = page.waitForEvent('download'); await page.getByRole('button', { name: 'Export SLA' }).click();
    const download = await downloading; const csv = readFileSync(await download.path(), 'utf8');
    for (const value of ['payment-activation-sla.csv']) expect(download.suggestedFilename()).toBe(value);
    for (const value of ['104', '130', 'waiting_overdue', 'Customer service', 'Historical imports', 'Waiting payments are shown separately']) expect(csv).toContain(value);
    await page.getByRole('button', { name: 'Custom dates', exact: true }).click();
    await page.getByLabel('SLA from (EAT)', { exact: true }).fill('2026-11-30');
    await page.getByLabel('SLA through (EAT)', { exact: true }).fill('2026-11-29');
    const count = calls.length; await page.getByRole('button', { name: 'Apply SLA dates' }).click();
    await expect(page.getByRole('alert')).toContainText('in order'); expect(calls.length).toBe(count);
});

test('loading states show calculation progress', async ({ page }) => {
    await setup(page, 'loading');
    await expect(page.getByRole('status').filter({ hasText: 'Calculating the full-period SLA' })).toBeVisible();
    await expect(page.getByText('104 of 130 measured activations')).toBeVisible();
});
test('failed refresh hides prior figures and disables export until recovery', async ({ page }) => {
    await setup(page, 'refresh-error');
    await expect(page.getByText('104 of 130 measured activations')).toBeVisible();
    await page.getByRole('button', { name: 'Refresh SLA' }).click();
    await expect(page.getByRole('alert')).toContainText('Previous figures are hidden');
    await expect(page.getByText('104 of 130 measured activations')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Export SLA' })).toBeDisabled();
    await page.getByRole('button', { name: 'Retry SLA' }).click();
    await expect(page.getByText('104 of 130 measured activations')).toBeVisible();
});
