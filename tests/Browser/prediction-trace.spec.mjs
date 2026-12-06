import { test, expect } from '@playwright/test';
// While no yield model passes the accuracy gate, a request ends with the labelled baseline estimate (an average of past
// seasons, adviser-approved 2026-12-06), never an unlabelled model number; a missing-data failure is still safe.
test('prediction request persists and renders a labelled baseline or a safe missing-data result', async({page})=>{
    test.skip(process.env.API_ML_ACCEPTANCE!=='1','Requires the explicitly configured isolated ML acceptance service and diagnostic fixtures.');
    await page.goto('/');await page.locator('#login-email').fill('farmer@browser.test');await page.locator('#login-password').fill('password');
    await page.locator('[data-login-form] button[type="submit"]').click();await page.waitForURL('**/farmer/dashboard');
    await page.goto('/analysis/yield');
    await page.locator('select[name="season"]').selectOption('Wet');
    await page.locator('form[action$="/analysis/yield"] button[type="submit"]').click();
    const statusUrl=await page.locator('[data-prediction-status-url]').first().getAttribute('data-prediction-status-url');
    expect(statusUrl).toBeTruthy();
    await expect.poll(async()=>(await (await page.request.get(statusUrl)).json()).status,{timeout:20000}).toMatch(/^(completed|failed)$/);
    const status=await (await page.request.get(statusUrl)).json();
    if(status.status==='completed'){
        expect(status.method).toBe('baseline');
        expect(String(status.label)).toContain('not a model prediction');
        await page.reload();
        await expect(page.locator('main')).toContainText('not a model prediction',{timeout:20000});
    }else{
        expect(status).not.toHaveProperty('predicted_yield');
        expect(String(status.error||'').toLowerCase()).toContain('not enough data');
    }
    await page.goto('/farmer/dashboard');await expect(page.locator('main')).toBeVisible();
});
