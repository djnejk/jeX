const {test, expect} = require('./fixtures');

test('folder notes and quick thoughts can be filed in either destination', async ({page}) => {
    await page.goto('/login');
    await page.getByLabel('Uživatelské jméno nebo e-mail').fill('admin');
    await page.getByLabel('Heslo', {exact:true}).fill('test');
    await page.getByRole('button', {name:'Přihlásit se'}).click();
    await expect(page).toHaveURL(/dashboard$/);
    expect((await page.request.post('/notes/new?quick=1',{form:{title:'Bez CSRF'}})).status()).toBe(419);
    await page.locator('.sidebar a.nav-item[href="/notes"]').click();
    await page.getByText('Nová složka', {exact:true}).click();
    await page.getByLabel('Název složky').fill('MC server');
    await page.getByRole('button', {name:'Vytvořit složku'}).click();
    await page.getByRole('link', {name:'Nová poznámka'}).click();
    await expect(page.getByLabel('Složka')).not.toHaveValue('');
    await page.getByLabel('Název').fill('Zálohy');
    await page.getByLabel('Poznámka', {exact:true}).fill('Zálohovat svět.');
    await page.getByRole('button', {name:'Uložit',exact:true}).click();
    await page.getByRole('link', {name:'← Poznámky'}).click();
    await expect(page.getByRole('link', {name:/Zálohy/})).toBeVisible();

    for (const [title, folder] of [['Pluginy','MC server'], ['Nápad','Nezařazené']]) {
        await page.goto('/dashboard');
        await page.locator('#content').getByRole('link',{name:'Rychlá myšlenka'}).click();
        await page.getByLabel('Název').fill(title);
        await page.getByLabel('Poznámka', {exact:true}).fill('Zkontrolovat změny.');
        await page.getByRole('button', {name:'Uložit',exact:true}).click();
        await page.goto('/notes');
        await expect(page.locator('.note-tile.note-thought').filter({hasText:title})).toBeVisible();
        await page.goto('/dashboard');
        await page.getByRole('link',{name:new RegExp(title)}).click();
        await page.getByRole('link',{name:'Zařadit'}).click();
        await page.getByLabel('Název').fill(title+' hotovo');
        await page.getByLabel('Složka').selectOption({label:folder});
        await page.getByRole('button',{name:'Uložit a zařadit'}).click();
        await page.getByRole('link',{name:'← Poznámky'}).click();
        await expect(page.locator('.note-tile').filter({hasText:title+' hotovo'})).toBeVisible();
        await expect(page.locator('.note-tile.note-thought').filter({hasText:title+' hotovo'})).toHaveCount(0);
        await page.goto('/dashboard');
        await expect(page.getByRole('link',{name:new RegExp(title)})).toHaveCount(0);
    }
});
