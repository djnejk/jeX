const {test,expect}=require('./fixtures');
test('client controls own notifications, retains history and cannot change owner settings',async({page,browser})=>{
 const errors=[];const ctx=await browser.newContext();const client=await ctx.newPage();client.on('pageerror',e=>errors.push(e.message));
 async function login(p,name,password){await p.goto('/login');await p.getByLabel('Uživatelské jméno nebo e-mail').fill(name);await p.getByLabel('Heslo',{exact:true}).fill(password);await p.getByRole('button',{name:'Přihlásit se'}).click();}
 await login(page,'admin','test');await expect(page).toHaveURL(/dashboard/);const token=await page.locator('meta[name=csrf-token]').getAttribute('content');
 async function post(url,data){const r=await page.request.post('/api/v1/'+url,{headers:{'X-CSRF-Token':token},data});expect(r.status()).toBe(201);return (await r.json()).data;}
 const company=await post('clients',{title:'Preference E2E company'});const account=await post(`clients/${company.id}/accounts`,{username:'preference-client',email:'preference-client@example.com',full_name:'Preference Client',password:'preference-client-password'});const project=await post('projects',{title:'Preference E2E order',type:'order',client_id:company.id});
 const grant=await page.request.post(`/api/v1/projects/${project.id}/grants`,{headers:{'X-CSRF-Token':token},data:{user_id:account.id,can_comment:1,request_task:1}});expect(grant.ok()).toBeTruthy();
 await post(`projects/${project.id}/comments`,{body:'Earlier client update',visibility:'client'});
 expect((await page.request.get('/api/v1/portal/notifications')).status()).toBe(403);
 await login(client,'preference-client','preference-client-password');await expect(client).toHaveURL(/portal$/);const form=client.locator('[data-portal-preference="client_comment"]');await expect(form).toBeVisible();await expect(form.locator('[name=email]')).toBeChecked();await expect(client.getByText('Earlier client update',{exact:true})).toBeVisible();
 const prefs=(await (await client.request.get('/api/v1/portal/notifications')).json()).data;const csrf=await client.locator('meta[name=csrf-token]').getAttribute('content');
 expect((await client.request.patch('/api/v1/portal/notifications',{data:{event_type:'client_comment',inbox:0,email:0,version:0}})).status()).toBe(419);
 await form.locator('[name=inbox]').uncheck();await form.locator('[name=email]').uncheck();await Promise.all([client.waitForResponse(r=>r.url().endsWith('/portal/notifications')&&r.request().method()==='PATCH'),form.getByRole('button',{name:'Uložit oznámení'}).click()]);await client.reload();await expect(client.locator('[data-portal-preference="client_comment"] [name=email]')).not.toBeChecked();
 const conflict=await client.request.patch('/api/v1/portal/notifications',{headers:{'X-CSRF-Token':csrf},data:{event_type:'client_comment',inbox:1,email:1,version:prefs.preferences[0].version}});expect(conflict.status()).toBe(409);
 expect((await client.request.get('/api/v1/settings/notifications')).status()).toBe(403);
 await post(`projects/${project.id}/comments`,{body:'Muted client update',visibility:'client'});await client.reload();await expect(client.getByText('Earlier client update',{exact:true})).toBeVisible();await expect(client.getByText('Muted client update',{exact:true})).toHaveCount(0);
 await client.setViewportSize({width:390,height:844});expect(await client.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBeTruthy();expect(errors).toEqual([]);await ctx.close();
});
