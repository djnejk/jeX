const {test,expect}=require('./fixtures');
const AxeBuilder=require('@axe-core/playwright').default;
async function login(page){await page.goto('/login');await page.getByLabel('Uživatelské jméno nebo e-mail').fill('admin');await page.getByLabel('Heslo',{exact:true}).fill('test');await page.getByRole('button',{name:'Přihlásit se'}).click();await page.goto('/clients');}
test('ARES fills new and existing clients, preserves contacts, and allows recovery from registry errors',async({page})=>{
 await login(page);await page.getByRole('button',{name:/Přidat klienta$/}).click();const dialog=page.getByRole('dialog');
 await dialog.getByLabel('E-mail',{exact:true}).fill('ares-contact@example.com');await dialog.getByLabel('Klient je plátce DPH').check();
 const ico=dialog.getByLabel('IČO',{exact:true}),button=dialog.getByRole('button',{name:'Načíst z ARES',exact:true});
 for(const [value,message]of [['12345678','kontrolní číslici'],['27082440','nebyl v ARES nalezen'],['00000019','momentálně nedostupný'],['00000027','neplatnou odpověď']]){
  await ico.fill(value);await button.click();await expect(dialog.locator('#ares-status')).toContainText(message);await expect(dialog.getByLabel('Název',{exact:true})).toHaveValue('');await expect(button).toBeEnabled();await expect(dialog.getByRole('button',{name:'Uložit',exact:true})).toBeEnabled();
 }
 await ico.fill('6947');await button.click();await expect(dialog.getByLabel('Název',{exact:true})).toHaveValue('Ukázková společnost ARES');await expect(ico).toHaveValue('00006947');await expect(dialog.getByLabel('Ulice',{exact:true})).toHaveValue('Ukázková 12/3a');await expect(dialog.getByLabel('Město',{exact:true})).toHaveValue('Praha');await expect(dialog.getByLabel('PSČ',{exact:true})).toHaveValue('11000');await expect(dialog.getByLabel('DIČ',{exact:true})).toHaveValue('CZ00006947');await expect(dialog.getByLabel('E-mail',{exact:true})).toHaveValue('ares-contact@example.com');await expect(dialog.getByLabel('Klient je plátce DPH')).toBeChecked();
 expect((await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze()).violations).toEqual([]);
 await page.setViewportSize({width:390,height:844});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBeTruthy();await dialog.screenshot({path:'storage/ares-client-mobile.png',animations:'disabled'});
 await dialog.getByRole('button',{name:'Uložit',exact:true}).click();await expect(dialog).not.toBeVisible();await page.getByRole('link',{name:'Ukázková společnost ARES',exact:true}).click();
 const id=Number(new URL(page.url()).pathname.split('/').pop());await page.getByRole('button',{name:/Upravit/,exact:false}).first().click();await expect(dialog).toBeVisible();await dialog.getByLabel('Název',{exact:true}).fill('Ručně upravený název');await dialog.getByRole('button',{name:'Načíst z ARES',exact:true}).click();await expect(dialog.getByLabel('Název',{exact:true})).toHaveValue('Ukázková společnost ARES');await dialog.getByLabel('Název',{exact:true}).fill('ARES ověřený klient');await dialog.getByRole('button',{name:'Uložit',exact:true}).click();await expect(dialog).not.toBeVisible();
 const saved=(await(await page.request.get('/api/v1/clients/'+id)).json()).data;expect(saved.title).toBe('ARES ověřený klient');expect(saved.company_id).toBe('00006947');expect(saved.email).toBe('ares-contact@example.com');expect(Number(saved.vat_payer)).toBe(1);
});
test('ARES ignores stale responses and requires owner authentication and CSRF',async({page,browser})=>{
 const anonymous=await browser.newContext();expect((await anonymous.request.post('http://localhost:3001/api/v1/clients/ares',{data:{company_id:'6947'}})).status()).toBe(401);await anonymous.close();
 await login(page);expect((await page.request.post('/api/v1/clients/ares',{data:{company_id:'6947'}})).status()).toBe(419);
 const csrf=await page.locator('meta[name=csrf-token]').getAttribute('content');const headers={'X-CSRF-Token':csrf};
 const company=(await(await page.request.post('/api/v1/clients',{headers,data:{title:'ARES permissions'}})).json()).data;
 await page.request.post(`/api/v1/clients/${company.id}/accounts`,{headers,data:{username:'ares-client',email:'ares-client@example.com',full_name:'ARES client',password:'ares-client-password'}});
 const ctx=await browser.newContext();const client=await ctx.newPage();await client.goto('/login');await client.getByLabel('Uživatelské jméno nebo e-mail').fill('ares-client');await client.getByLabel('Heslo',{exact:true}).fill('ares-client-password');await client.getByRole('button',{name:'Přihlásit se'}).click();await expect(client).toHaveURL(/\/portal/);expect((await client.request.post('/api/v1/clients/ares',{data:{company_id:'6947'}})).status()).toBe(403);await ctx.close();
 await page.getByRole('button',{name:/Přidat klienta$/}).click();const dialog=page.getByRole('dialog');await dialog.getByLabel('IČO',{exact:true}).fill('6947');
 let release;const gate=new Promise(resolve=>release=resolve);let started;const began=new Promise(resolve=>started=resolve);
 await page.route('**/api/v1/clients/ares',async route=>{started();await gate;await route.fulfill({json:{data:{title:'Stará odpověď',company_id:'00006947'}}});});
 await dialog.getByRole('button',{name:'Načíst z ARES',exact:true}).click();await began;await expect(dialog.getByRole('button',{name:'Uložit',exact:true})).toBeDisabled();await dialog.getByLabel('IČO',{exact:true}).fill('27082440');release();await expect(dialog.locator('#ares-status')).toContainText('IČO se během načítání změnilo');await expect(dialog.getByLabel('Název',{exact:true})).toHaveValue('');await expect(dialog.getByLabel('IČO',{exact:true})).toHaveValue('27082440');
});
