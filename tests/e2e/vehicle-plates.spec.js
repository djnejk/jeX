const {test, expect} = require('./fixtures');

test('vehicle plates are private and can be saved without a photo', async ({page}) => {
    await page.goto('/vehicle-plates');
    await expect(page).toHaveURL(/\/login$/);
    expect((await page.request.get('/vehicle-plates/1/photo')).status()).toBe(401);
    await page.getByLabel('Uživatelské jméno nebo e-mail').fill('admin');
    await page.getByLabel('Heslo', {exact:true}).fill('test');
    await page.getByRole('button', {name:'Přihlásit se'}).click();
    await page.getByRole('link', {name:'Registrační značky',exact:true}).click();
    await expect(page.getByRole('heading', {name:'Registrační značky'})).toBeVisible();
    const add = page.getByRole('button', {name:'Přidat registrační značku'});
    const dialog = page.getByRole('dialog', {name:'Přidat registrační značku'});
    await expect(dialog).not.toBeVisible();
    await add.click();
    await expect(dialog).toBeVisible();
    await expect(dialog.locator('input[type=file]')).toHaveCount(1);
    await expect(dialog.locator('input[type=file][capture]')).toHaveCount(0);
    await page.keyboard.press('Escape');
    await expect(dialog).not.toBeVisible();
    await expect(add).toBeFocused();
    await add.click();
    expect((await page.request.post('/vehicle-plates', {
        multipart:{label:'Nepovoleno',registration:'2H2 5842'},
    })).status()).toBe(419);

    await page.getByLabel('Název', {exact:true}).fill('Moje auto');
    await page.getByLabel('Registrační značka', {exact:true}).fill('2h2 5842');
    await dialog.getByLabel('Fotka (volitelná)').setInputFiles({
        name:'fake.jpg', mimeType:'image/jpeg', buffer:Buffer.from('not an image'),
    });
    await page.getByRole('button', {name:'Uložit značku'}).click();
    await expect(dialog).toBeVisible();
    await expect(page.getByRole('alert')).toContainText('Použijte fotku JPEG, PNG nebo WebP');
    await expect(page.getByLabel('Název', {exact:true})).toHaveValue('Moje auto');
    await page.getByRole('button', {name:'Uložit značku'}).click();
    const card = page.locator('.plate-card').filter({hasText:'Moje auto'});
    await expect(card).toContainText('2H2 5842');
    await expect(card.locator('img')).toHaveCount(0);
    expect((await page.request.get('/vehicle-plates/1/photo')).status()).toBe(404);
});
