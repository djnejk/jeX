const {test,expect}=require('./fixtures');
test('HTTP security boundaries reject anonymous, forged, oversized and cross-origin requests',async({page})=>{
 const anonymous=await page.request.get('/api/v1/tasks');expect(anonymous.status()).toBe(401);expect((await anonymous.json()).error.message).not.toMatch(/SQL|password_hash|PDO/);
 for(const path of ['/config.php','/storage/e2e.sqlite','/bin/console.php','/api/v1/cron','/vendor/autoload.php'])expect((await page.request.get(path)).status()).toBe(404);
 await page.goto('/login');await page.getByLabel('Uživatelské jméno nebo e-mail').fill('admin');await page.getByLabel('Heslo',{exact:true}).fill('test');const response=await Promise.all([page.waitForURL(/dashboard/),page.getByRole('button',{name:'Přihlásit se'}).click()]);
 const cookies=await page.context().cookies();const session=cookies.find(c=>c.name.includes('session')||c.name.toLowerCase().includes('jex'));expect(session.httpOnly).toBeTruthy();expect(session.sameSite).toBe('Lax');
 const csrf=await page.locator('meta[name=csrf-token]').getAttribute('content');const headers={'X-CSRF-Token':csrf};
 expect((await page.request.post('/api/v1/tasks',{data:{title:'Missing CSRF'}})).status()).toBe(419);
 expect((await page.request.post('/api/v1/tasks',{headers:{...headers,Origin:'https://untrusted.invalid'},data:{title:'Forged origin'}})).status()).toBe(403);
 expect((await page.request.get('/api/v1/tasks',{headers:{Authorization:'Bearer invalid'}})).status()).toBe(401);
 expect((await page.request.post('/api/v1/tasks',{headers,data:{title:'x'.repeat(262145)}})).status()).toBe(413);
 expect((await page.request.get('/api/v1/tasks/999999999')).status()).toBe(404);
 const bootstrap=await page.request.get('/api/v1/bootstrap');expect(bootstrap.headers()['content-security-policy']).toContain("frame-ancestors 'none'");expect(bootstrap.headers()['x-content-type-options']).toBe('nosniff');expect(bootstrap.headers()['cache-control']).toContain('no-store');
 const search=await page.request.get('/api/v1/tasks?q='+encodeURIComponent("' OR 1=1 --"));expect(search.ok()).toBeTruthy();expect((await search.json()).data).toEqual([]);
});
test('invoice and calendar defaults use Prague date across browser timezone and DST',async({browser})=>{
 const context=await browser.newContext({timezoneId:'America/New_York'});const page=await context.newPage();await page.clock.setFixedTime(new Date('2026-10-24T22:30:00Z'));
 await page.goto('/login');await page.getByLabel('Uživatelské jméno nebo e-mail').fill('admin');await page.getByLabel('Heslo',{exact:true}).fill('test');await page.getByRole('button',{name:'Přihlásit se'}).click();await expect(page).toHaveURL(/dashboard/);
 await page.goto('/invoices');await page.getByRole('button',{name:'＋ Nová faktura',exact:true}).click();await expect(page.getByLabel('Datum vystavení',{exact:true})).toHaveValue('2026-10-25');const prefs=(await (await page.request.get('/api/v1/settings/billing')).json()).data;const due=new Date('2026-10-25T12:00Z');due.setUTCDate(due.getUTCDate()+prefs.due_days);await expect(page.getByLabel('Datum splatnosti',{exact:true})).toHaveValue(due.toISOString().slice(0,10));await page.keyboard.press('Escape');
 await page.goto('/calendar');await page.getByRole('button',{name:'Dnes',exact:true}).click();await expect(page).toHaveURL(/date=2026-10-25/);await context.close();
});
