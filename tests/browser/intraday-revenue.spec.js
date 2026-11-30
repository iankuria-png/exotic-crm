import { test, expect } from '@playwright/test';
import { readFileSync, mkdirSync } from 'node:fs';
import { execFileSync } from 'node:child_process';

const output = 'output/intraday-reporting-2026-11-30';
const money = (amount, count = 1, source = { USD: amount }) => ({ normalized_total: amount, normalized_currency: 'USD', payments_count: count, source_breakdown: source });
const totals = (amount, count = 1) => ({ new_cash: money(amount, count), earned_services: money(amount + 50, count + 1), wallet_redemptions: money(50), unknown_funding: money(0, 0) });
const summary = (key, date, amount) => ({
    key, window: { from_local: `${date}T00:00:00+03:00`, to_local: `${date}T17:50:00+03:00` }, ...totals(amount, 2),
    subscription_revenue: totals(amount - 30), visitor_unlocks: totals(30),
    selected_cash_change_percent: key === 'selected' ? null : 25,
    countries: [{ country: 'Uganda', ...totals(amount) }], platforms: [{ name: 'Uganda', ...totals(amount) }],
    employees: [{ employee_id: 7, name: 'Alex', ...totals(amount - 30) }],
    categories: [{ category: 'subscription', ...totals(amount - 30) }, { category: 'contact_unlock', ...totals(30) }],
    methods: [{ method: 'pawapay', ...totals(amount) }],
    coverage: { included_service_payment_records: 3, fx_missing_payment_count: 0, fx_stale_payment_count: 0, unknown_funding_count: 0, ambiguous_receipts_before_detail_filters: money(0, 0) },
});

let bundle;
let css;
test.beforeAll(() => {
    mkdirSync(output, { recursive: true });
    execFileSync('node_modules/.bin/esbuild', ['tests/browser/fixtures/intraday-revenue.jsx', '--bundle', '--format=iife', `--outfile=${output}/browser-bundle.js`, '--define:process.env.NODE_ENV="production"']);
    bundle = readFileSync(`${output}/browser-bundle.js`, 'utf8');
    const manifest = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'));
    css = (manifest['resources/js/app.jsx'].css || []).map((path) => readFileSync(`public/build/${path}`, 'utf8')).join('\n').replace(/@import\s*(?:"[^"]*"|'[^']*'|url\([^)]*\))[^;]*;/g, '');
});

async function setup(page, state = 'ready') {
    const calls = []; const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.route('**/*', async (route) => {
        const url = new URL(route.request().url());
        if (url.pathname === '/intraday-fixture') return route.fulfill({ contentType: 'text/html', body: '<html><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><div id="fixture"></div></body></html>' });
        if (url.pathname.endsWith('/reports/intraday')) {
            calls.push(url);
            if (state === 'error') return route.fulfill({ status: 422, json: { message: 'Report and comparison end times must not be in the future.' } });
            if (state === 'loading') await new Promise((resolve) => setTimeout(resolve, 700));
            const report = {
                timezone: 'Africa/Nairobi', as_of: '2026-11-30T18:00:00+03:00', filters: Object.fromEntries(url.searchParams),
                windows: [summary('selected', '2026-11-30', 200)],
                options: { platforms: [{ id: 1, name: 'Kenya', country: 'Kenya' }, { id: 5, name: 'Uganda', country: 'Uganda' }], methods: ['pawapay', 'manual'], employees: [{ id: 7, name: 'Alex' }] },
                definitions: { employee: 'Current linked-deal owner, not the historical collector.', coverage: 'CRM recorded only; original currencies retained.' },
            };
            const comparisonDates = [...url.searchParams.entries()].filter(([key]) => key.startsWith('compare_dates')).map(([, value]) => value);
            for (const [index, date] of comparisonDates.entries()) report.windows.push(summary(`comparison_${index + 1}`, date, 160));
            if (state === 'fx') { report.windows[0].new_cash = money(null, 2, { UGX: 100000 }); report.windows[0].coverage.fx_missing_payment_count = 1; }
            if (state === 'empty') { const row = report.windows[0]; Object.assign(row, totals(0, 0)); row.earned_services = money(0, 0); row.countries = []; row.platforms = []; row.employees = []; row.categories = []; }
            return route.fulfill({ json: report });
        }
        return route.fulfill({ status: 404, body: '' });
    });
    await page.goto('/intraday-fixture');
    await page.addStyleTag({ content: css });
    await page.addScriptTag({ content: bundle });
    await expect(page.getByRole('heading', { name: 'Intraday revenue', exact: true })).toBeVisible();
    await page.getByLabel('Intraday start EAT').fill('2026-11-30T00:00');
    await page.getByLabel('Intraday end EAT').fill('2026-11-30T17:50');
    return { calls, errors };
}

for (const width of [1440, 390, 320]) test(`report comparison, breakdown and responsive containment at ${width}`, async ({ page }) => {
    await page.setViewportSize({ width, height: 1000 });
    const { calls, errors } = await setup(page);
    await page.getByRole('button', { name: 'Previous three weeks' }).click();
    await page.getByRole('button', { name: 'Run intraday report' }).click();
    await expect(page.getByRole('row', { name: /Selected\s*2026-11-30/ })).toContainText('USD 200');
    await expect(page.getByRole('row', { name: /Comparison\s*2026-11-23/ })).toContainText('+25%');
    expect(calls[0].searchParams.get('from')).toBe('2026-11-30T00:00:00+03:00');
    expect(calls[0].searchParams.get('to')).toBe('2026-11-30T17:50:00+03:00');
    await expect(page.getByText('Filters changed.', { exact: false })).toHaveCount(0);
    await page.getByRole('combobox', { name: 'Country', exact: true }).selectOption('Uganda');
    await page.getByRole('combobox', { name: 'Website', exact: true }).selectOption('5');
    await page.getByRole('combobox', { name: 'Assigned employee', exact: true }).selectOption('7');
    await page.getByRole('combobox', { name: 'Payment provider / source' }).selectOption('pawapay');
    await page.getByRole('combobox', { name: 'Revenue category', exact: true }).selectOption('subscription');
    await expect(page.getByText('Filters changed.', { exact: false })).toBeVisible();
    await page.getByRole('button', { name: 'Run intraday report' }).click();
    await expect.poll(() => calls.length).toBe(2);
    for (const [key, value] of Object.entries({ country: 'Uganda', platform_id: '5', employee_id: '7', method: 'pawapay', category: 'subscription' })) expect(calls[1].searchParams.get(key)).toBe(value);
    await page.getByLabel('Breakdown window').selectOption('comparison_1');
    await expect(page.getByRole('heading', { name: 'Subscription employee attribution' })).toBeVisible();
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    await page.screenshot({ path: `${output}/intraday-${width}.png`, fullPage: true });
    expect(errors).toEqual([]);
});

test('CSV includes windows, product separation, all breakdowns and applied filters', async ({ page }) => {
    await setup(page);
    await page.getByRole('button', { name: 'Run intraday report' }).click();
    await expect(page.getByRole('button', { name: 'Export intraday CSV' })).toBeEnabled();
    const downloadPromise = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Export intraday CSV' }).click();
    const download = await downloadPromise;
    expect(download.suggestedFilename()).toBe('intraday-revenue-eat.csv');
    const csv = readFileSync(await download.path(), 'utf8');
    for (const value of ['visitor unlocks', 'employees', 'Alex', 'Definitions', 'Filters', 'coverage', '2026-11-30T00:00:00+03:00']) expect(csv).toContain(value);
});

test('missing FX stays unavailable and retains native money and coverage', async ({ page }) => {
    const { errors } = await setup(page, 'fx');
    await page.getByRole('button', { name: 'Run intraday report' }).click();
    const selected = page.getByRole('row', { name: /Selected\s*2026-11-30/ });
    await expect(selected).toContainText('USD unavailable');
    await expect(selected).toContainText('100,000');
    await page.getByText('Definitions and report coverage', { exact: true }).click();
    await expect(page.getByText('1 payments without USD rates', { exact: false })).toBeVisible();
    expect(errors).toEqual([]);
});

test('empty and loading states remain actionable', async ({ page }) => {
    await setup(page, 'loading');
    await page.getByRole('button', { name: 'Run intraday report' }).click();
    await expect(page.getByRole('status')).toHaveText('Loading exact-time collections…');
    await expect(page.getByRole('row', { name: /Selected\s*2026-11-30/ })).toBeVisible();
    await setup(page, 'empty');
    await page.getByRole('button', { name: 'Run intraday report' }).click();
    await expect(page.getByText('No matching successful service-payment records in the selected window.')).toBeVisible();
});

test('invalid/server-error ranges and comparison cap have clear feedback', async ({ page }) => {
    await setup(page, 'error');
    await page.getByLabel('Intraday end EAT').fill('2026-11-29T17:50');
    await page.getByRole('button', { name: 'Run intraday report' }).click();
    await expect(page.getByRole('alert')).toContainText('Choose an end time after the start time.');
    await page.getByLabel('Intraday end EAT').fill('2026-11-30T17:50');
    await page.getByRole('button', { name: 'Run intraday report' }).click();
    await expect(page.getByRole('alert')).toContainText('must not be in the future');
    await expect(page.getByRole('button', { name: 'Export intraday CSV' })).toBeDisabled();
    await page.getByRole('button', { name: 'Previous three weeks' }).click();
    await page.getByRole('button', { name: 'Add comparison' }).click();
    await expect(page.getByRole('button', { name: 'Add comparison' })).toBeDisabled();
    await page.getByRole('button', { name: 'Remove comparison 4' }).click();
    await expect(page.getByRole('button', { name: 'Add comparison' })).toBeEnabled();
});
