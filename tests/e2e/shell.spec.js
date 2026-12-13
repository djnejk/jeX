const {test,expect}=require('./fixtures');
const pages=['dashboard','inbox','tasks','notes','calendar','school','projects','orders','clients','invoices','history','settings'];
async function login(page){await page.goto('/login');await page.getByLabel('Uživatelské jméno nebo e-mail').fill('admin');await page.getByLabel('Heslo',{exact:true}).fill('test');await page.getByRole('button',{name:'Přihlásit se'}).click();await expect(page).toHaveURL(/\/dashboard$/);}

test('all sections are empty, navigation remains crossed out, and old functionality is unavailable',async({page})=>{
 const errors=[],api=[];page.on('pageerror',e=>errors.push(e.message));page.on('request',r=>{if(new URL(r.url()).pathname.startsWith('/api/'))api.push(r.url());});
 await login(page);
 for(const section of pages){
  await page.locator(`.sidebar a.nav-item[href="/${section}"]`).click();await expect(page).toHaveURL(new RegExp('/'+section+'$'));
  await expect(page.locator('#content')).toBeEmpty();await expect(page.locator('.sidebar .nav-item del')).toHaveCount(12);
  await expect(page.locator('.sidebar a[aria-current="page"]')).toHaveAttribute('href','/'+section);
  await expect(page.locator('dialog')).toHaveCount(0);
 }
 expect(api).toEqual([]);
 for(const path of ['/api/v1/bootstrap','/api/v1/tasks','/api/v1/invoices','/api/v1/clients','/api/v1/queue'])expect((await page.request.get(path)).status()).toBe(404);
 for(const path of ['/api/v1/tasks','/api/v1/clients/ares','/api/v1/invoices/1/issue'])expect((await page.request.post(path,{data:{}})).status()).toBe(404);
 for(const path of ['/portal','/tasks/1','/calendar/feed/old.ics','/forgot-password'])expect((await page.request.get(path)).status()).toBe(404);
 await page.goto('/dashboard');await page.screenshot({path:'storage/dev-shell-desktop.png',fullPage:true,animations:'disabled'});
 await page.keyboard.press('q');await page.keyboard.press('n');await expect(page.locator('#content')).toBeEmpty();await expect(page.locator('dialog')).toHaveCount(0);
 expect(errors).toEqual([]);
});

test('authentication, theme and mobile navigation remain usable',async({page})=>{
 await page.goto('/tasks');await expect(page).toHaveURL(/\/login$/);
 await page.screenshot({path:'storage/login-simple-desktop.png',fullPage:true});await page.setViewportSize({width:390,height:844});await page.screenshot({path:'storage/login-simple-mobile.png',fullPage:true});await page.setViewportSize({width:1280,height:720});
 expect((await page.request.post('/login',{form:{identifier:'admin',password:'test'}})).status()).toBe(419);
 await login(page);const theme=await page.locator('html').getAttribute('data-theme');await page.getByRole('button',{name:'Změnit vzhled'}).click();await expect(page.locator('html')).not.toHaveAttribute('data-theme',theme);
 await page.setViewportSize({width:390,height:844});const menu=page.getByRole('button',{name:'Otevřít navigaci'});await menu.click();await expect(menu).toHaveAttribute('aria-expanded','true');await page.locator('.sidebar a.nav-item[href="/notes"]').click();await expect(page).toHaveURL(/\/notes$/);await expect(page.locator('#content')).toBeEmpty();
 expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBeTruthy();await page.screenshot({path:'storage/dev-shell-mobile.png',fullPage:true,animations:'disabled'});
 await menu.click();await page.keyboard.press('Escape');await expect(menu).toHaveAttribute('aria-expanded','false');
 expect((await page.request.post('/logout',{form:{}})).status()).toBe(419);await expect(page.locator('.sidebar form[action="/logout"]')).toHaveCount(0);await page.locator('.topbar').getByRole('button',{name:'Odhlásit se'}).click();await expect(page).toHaveURL(/\/login$/);await page.goto('/settings');await expect(page).toHaveURL(/\/login$/);
});
