import { test, expect } from '@playwright/test';

async function setup(page, { role = 'admin', legacy = false, provider = false } = {}) {
    page.on('console', message => { if (message.type() === 'error') console.log(message.text()); });
    const state = { revision: 1, actorId:7, hidden: {}, closed: {}, manual: false, expired: false, fail: false, mutations: [] };
    const staff = { id: 7, name: 'Office fixture', role, status: 'active', access_policy_version:1, assigned_market_ids: [5,6], capabilities: { payments_workspace: true } };
    await page.addInitScript(staff => { localStorage.setItem('crm_token','receiving-fixture'); localStorage.setItem('crm_user',JSON.stringify(staff)); },staff);
    await page.route('**/api/**',async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname;
        if (req.method() !== 'GET') state.mutations.push({path,body:req.postDataJSON()});
        let data = { data: [], total:0 };
        if (path.endsWith('/crm/me')) data = {user:staff};
        else if (path.endsWith('/collections/capabilities')) data = {enabled:true,entitlement_writes_enabled:false};
        else if (path.endsWith('/collections/arrivals')) data = {unread_receipts:4,device_needs_attention:2,cursor:4};
        else if (path.endsWith('/collections/activation-sla')) data = {summary:{captured:0},coverage:{excluded:{},timing_basis:{provider:0,phone_arrival:0}},window:{from:'2026-12-02T00:00:00Z',to:'2026-12-02T11:30:00Z'},as_of:'2026-12-02T11:30:00Z',definitions:{}};
        else if (path.endsWith('/collections/account-policies')) data = {accounts:[]};
        else if (path.endsWith('/collections/device-health')) {
            const market = url.searchParams.get('platform_id') || '5', tz = market === '6', id = tz ? '11111111-1111-4111-8111-111111111116' : '11111111-1111-4111-8111-111111111115';
            const key = `${id}-${state.revision}-${state.expired?'expired':state.manual&&tz?'manual':'open'}`;
            data = {checked_at:'2026-12-02T11:30:00Z',needs_attention:state.closed[market]?0:1,devices:[{id:market,label:tz?'Tanzania office TECNO SPARK 30C':'Uganda office Chinoe A70 Pro',capture_ready:!!state.closed[market],state:state.closed[market]?'ready':'account_review',diagnosis:tz?'payment_filter_format_drift':'sim_inventory_changed',connection_state:'connected',last_contact_at:'2026-12-02T11:29:55Z',last_receipt_at:'2026-12-02T11:25:00Z',manual_processing_available:tz&&state.manual&&!state.expired,manual_until:'2026-12-03T11:30:00Z',incidents:legacy||state.closed[market]?[]:[{id,account_id:market,revision:state.revision,reason:tz?'payment_filter_format_drift':'sim_inventory_changed',first_observed_at:'2026-12-02T03:49:24Z',notice_key:key,health_state:tz?'capture_unverified':'ready',dismissed:!!state.hidden[`${state.actorId}:${key}`],last_signal_active:tz,allowed_actions:role==='admin'?['dismiss','preview_recovery']:['dismiss']}]}]};
            if(provider)data.devices=[{id:'provider',label:'Kenya KopoKopo till',source:'kopokopo',capture_ready:false,state:'provider_review'}];
        } else if(path.endsWith('/dismiss')) { state.hidden[`${state.actorId}:${req.postDataJSON().expected_notice_key}`]=true;data={dismissed:true}; }
        else if(path.endsWith('/recovery-preview')) {const body=req.postDataJSON();data={eligible:true,expected_revision:state.revision,expected_revision_set:{[path.split('/').at(-2)]:state.revision},mode:body.mode,checks:[{key:'automation_must_be_paused',label:'Automatic activation is paused.',ok:true},{key:'fresh_verified_phone',label:'Three distinct check-ins match the enrolled SIM.',ok:true}],effects:['No receipts will be activated or retried by this recovery.']};}
        else if(path.endsWith('/recover')) {
            if(state.fail)return route.fulfill({status:409,json:{reason:'receiving_incident_changed'}});
            const body=req.postDataJSON(); if(body.mode==='manual_24h')state.manual=true;else state.closed['5']=true;
            data={result:body.mode==='manual_24h'?'manual_available':'resumed',manual_until:body.mode==='manual_24h'?'2026-12-03T11:30:00Z':null,automation_changed:false,activated_receipts:0};
        } else if(path.endsWith('/collections/receipts')) data={data:[{id:1,version:1,reference:'FIXTURE-PAYMENT',principal_minor:3500000,currency:'TZS',decision_state:'needs_review',historical_only:false,payer:{name:'Labelled example payer',phone:null,complete:false},account_id:'fixture',account_label:'Office fixture',account_mode:'auto',funds_state:'observed',received_at:'2026-12-02T11:25:00Z',provider_at:'2026-12-02T11:25:00Z'}],current_page:1,last_page:1,total:1};
        await route.fulfill({json:data});
    });
    await page.goto('/tests/browser/fixtures/collection-receiving-recovery.html');
    await expect(page.getByRole('heading',{name:provider?'Receiving status':'SIM check needs review',exact:true})).toBeVisible();
    return state;
}

test('compact cause, persistent personal dismissal, reopen and new revision', async ({page}) => {
    const state=await setup(page);
    const notice=page.getByRole('heading',{name:'SIM check needs review'});
    await expect(page.getByText('FIXTURE-PAYMENT',{exact:true})).toBeVisible();
    const bounds=await notice.locator('..').locator('..').boundingBox(); expect(bounds.height).toBeLessThan(240);
    await page.screenshot({path:'output/playwright/receiving-alert-desktop.png',fullPage:true});
    await page.getByRole('button',{name:'Hide notice',exact:true}).click();
    await expect(page.getByRole('button',{name:'Show details',exact:true})).toBeVisible();
    await page.reload();
    await expect(page.getByRole('button',{name:'Show details',exact:true})).toBeVisible();
    await page.getByRole('button',{name:'Show details',exact:true}).click(); await expect(notice).toBeVisible();
    await page.getByRole('button',{name:'Hide notice',exact:true}).click();state.revision++;
    await page.getByRole('button',{name:'Check again',exact:true}).click();await expect(notice).toBeVisible();
    expect(state.mutations.filter(m=>m.path.includes('/collections/')).every(m=>m.path.endsWith('/dismiss'))).toBeTruthy();
});

test('manager confirms recovery with explicit note and no receipt action',async({page})=>{
    const state=await setup(page);await page.getByRole('button',{name:'Review & recover',exact:true}).click();
    const dialog=page.getByRole('dialog');await expect(dialog.getByText('Three distinct check-ins match the enrolled SIM.')).toBeVisible();
    await expect(dialog.getByRole('button',{name:'Confirm recovery',exact:true})).toBeDisabled();
    await dialog.getByLabel('Review note',{exact:true}).fill('Reviewed restored SIM and recent receipts.');
    await dialog.getByRole('button',{name:'Confirm recovery',exact:true}).click();await expect(dialog.getByText('Receiving suspension resolved')).toBeVisible();
    await dialog.getByRole('button',{name:'Done',exact:true}).click();await expect(page.getByText('Receiving normally',{exact:true})).toBeVisible();
    expect(state.mutations.filter(m=>m.path.endsWith('/recover'))).toHaveLength(1);expect(state.mutations.some(m=>/activate|confirm$/.test(m.path))).toBeFalsy();
});

test('staff can dismiss but only managers see recovery',async({page})=>{
    await setup(page,{role:'sales'});await expect(page.getByRole('button',{name:'Review & recover',exact:true})).toHaveCount(0);
    await expect(page.getByText('A manager can review recovery options.')).toBeVisible();await page.getByRole('button',{name:'Hide notice',exact:true}).click();await expect(page.getByRole('button',{name:'Show details'})).toBeVisible();
});

test('TZ manual continuation stays explicit and separate from Uganda',async({page})=>{
    await setup(page);await page.getByRole('combobox',{name:'Receiving market'}).selectOption('6');await expect(page.getByRole('heading',{name:'Phone message format needs review'})).toBeVisible();
    await page.getByRole('button',{name:'Review & recover',exact:true}).click();const dialog=page.getByRole('dialog');await expect(dialog.getByText(/This older app may discard unfamiliar messages/)).toBeVisible();
    await dialog.getByLabel('Review note',{exact:true}).fill('Reviewed limitation; validate each receipt manually.');await dialog.getByRole('button',{name:'Approve manual continuation'}).click();await expect(dialog.getByText(/Staff processing available until/)).toBeVisible();
    await dialog.getByRole('button',{name:'Done'}).click();await expect(page.getByRole('heading',{name:/Staff processing available until/})).toBeVisible();
    await page.getByRole('combobox',{name:'Receiving market'}).selectOption('5');await expect(page.getByRole('heading',{name:'SIM check needs review'})).toBeVisible();
});

test('conflict keeps note, closes on Escape and returns focus',async({page})=>{
    const state=await setup(page);state.fail=true;const opener=page.getByRole('button',{name:'Review & recover',exact:true});await opener.click();const dialog=page.getByRole('dialog');const note=dialog.getByLabel('Review note',{exact:true});await note.fill('Do not lose this reviewed evidence.');
    await dialog.getByRole('button',{name:'Confirm recovery',exact:true}).click();await expect(dialog.getByRole('alert')).toContainText('New evidence arrived');await expect(note).toHaveValue('Do not lose this reviewed evidence.');
    await page.keyboard.press('Escape');await expect(dialog).toHaveCount(0);await expect(opener).toBeFocused();
});

test('legacy notice hides locally without changing account state',async({page})=>{
    const state=await setup(page,{legacy:true});await page.getByRole('button',{name:'Hide notice',exact:true}).click();await page.reload();await expect(page.getByRole('button',{name:'Show details'})).toBeVisible();expect(state.mutations.filter(m=>m.path.includes('/collections/'))).toHaveLength(0);
});

test('mobile alert and review fit viewport',async({page})=>{
    await page.setViewportSize({width:390,height:844});await setup(page);await page.getByRole('button',{name:'Review & recover',exact:true}).click();const dialog=page.getByRole('dialog');await expect(dialog).toBeVisible();
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBeTruthy();await dialog.getByLabel('Review note',{exact:true}).fill('Mobile review note.');await page.screenshot({path:'output/playwright/receiving-review-mobile.png',fullPage:false});await page.keyboard.press('Escape');await expect(dialog).toHaveCount(0);
});

test('provider feed never gets phone restart instructions',async({page})=>{
    await setup(page,{provider:true});await expect(page.getByText('Open Kenya incoming payments to review the KopoKopo connection and reconciliation.')).toBeVisible();await expect(page.getByText(/Charge and unlock/)).toHaveCount(0);
});


test('optimistic dismissal never crosses staff identities',async({page})=>{
 const state=await setup(page);await page.getByRole('button',{name:'Hide notice',exact:true}).click();await expect(page.getByRole('button',{name:'Show details'})).toBeVisible();
 state.actorId=8;await page.evaluate(()=>{const user=JSON.parse(localStorage.getItem('crm_user'));user.id=8;localStorage.setItem('crm_user',JSON.stringify(user));window.dispatchEvent(new Event('crm-auth-changed'));});
 await expect(page.getByRole('heading',{name:'SIM check needs review'})).toBeVisible();
});
