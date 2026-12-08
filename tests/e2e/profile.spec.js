const {test,expect}=require('./fixtures');
test('profile identity requires password, revokes sessions and permits login with new name',async({page})=>{
 const errors=[];page.on('pageerror',e=>errors.push(e.message));
 async function login(name){await page.goto('/login');await page.getByLabel('Uživatelské jméno nebo e-mail').fill(name);await page.getByLabel('Heslo',{exact:true}).fill('test');await page.getByRole('button',{name:'Přihlásit se'}).click();await expect(page).toHaveURL(/dashboard/);}
 await login('admin');await page.goto('/settings');const form=page.locator('#profile-form');
 await form.getByLabel('Uživatelské jméno',{exact:true}).fill('profile-e2e');
 await form.getByLabel('Současné heslo pro změnu přihlašovacích údajů').fill('wrong');await form.getByRole('button',{name:'Uložit profil'}).click();await expect(page.getByText('Pro změnu přihlašovacích údajů zadejte správné současné heslo.',{exact:true})).toBeVisible();
 await form.getByLabel('Současné heslo pro změnu přihlašovacích údajů').fill('test');await form.getByRole('button',{name:'Uložit profil'}).click();await expect(page).toHaveURL(/login/);
 await login('profile-e2e');await page.goto('/settings');await expect(form.getByLabel('Uživatelské jméno',{exact:true})).toHaveValue('profile-e2e');
 await page.setViewportSize({width:390,height:844});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBeTruthy();
 await form.getByLabel('Uživatelské jméno',{exact:true}).fill('admin');await form.getByLabel('Současné heslo pro změnu přihlašovacích údajů').fill('test');await form.getByRole('button',{name:'Uložit profil'}).click();await expect(page).toHaveURL(/login/);await login('admin');expect(errors).toEqual([]);
});
