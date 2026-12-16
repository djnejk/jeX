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
    const registration = dialog.getByLabel('Registrační značka', {exact:true});
    await registration.fill('2h2 5842');
    await expect(registration).toHaveValue('2H2 5842');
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

    await card.getByRole('button', {name:'Upravit vozidlo Moje auto'}).click();
    const edit = page.getByRole('dialog', {name:'Upravit vozidlo'});
    await expect(edit.getByLabel('Název', {exact:true})).toHaveValue('Moje auto');
    await expect(edit.getByLabel('Registrační značka', {exact:true})).toHaveValue('2H2 5842');
    await edit.getByLabel('Fotka (volitelná)').setInputFiles({
        name:'vybrana.jpg', mimeType:'image/jpeg', buffer:Buffer.from('selected only'),
    });
    await edit.getByRole('button', {name:'Zavřít',exact:true}).click();
    const warning = page.getByText('Opravdu zavřít formulář vozidla?', {exact:true});
    await expect(warning).toBeVisible();
    await page.getByRole('button', {name:'Pokračovat v úpravách'}).click();
    await edit.getByLabel('Fotka (volitelná)').setInputFiles([]);
    await edit.getByLabel('VIN', {exact:true}).fill('tmbab6nj3l1234567');
    await edit.getByLabel('Značka', {exact:true}).fill('Škoda');
    await edit.getByLabel('Model', {exact:true}).fill('Fabia');
    await edit.getByLabel('Ročník', {exact:true}).fill('2020');
    await edit.getByLabel('Druh paliva', {exact:true}).selectOption('petrol');
    await edit.getByLabel('Objem motoru (l)', {exact:true}).fill('1,2');
    await edit.getByLabel('Výkon (kW)', {exact:true}).fill('85');
    await expect(edit.locator('#plate-horsepower')).toHaveText('≈ 116 koní');
    await page.keyboard.press('Escape');
    await expect(warning).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(warning).not.toBeVisible();
    const unloadWarning = page.waitForEvent('dialog').then(async prompt => {
        expect(prompt.type()).toBe('beforeunload');
        await prompt.dismiss();
    });
    await page.evaluate(() => location.reload());
    await unloadWarning;
    await expect(edit.getByLabel('Výkon (kW)', {exact:true})).toHaveValue('85');
    await edit.getByRole('button', {name:'Uložit značku'}).click();
    await expect(edit).not.toBeVisible();
    await expect(card).toContainText('Škoda Fabia');
    await expect(card).toContainText('2020');
    await expect(card).toContainText('Benzín');
    await expect(card).toContainText('1,2 l');
    await expect(card).toContainText('85 kW · 116 koní');
    await expect(card).toContainText('TMBAB6NJ3L1234567');
    await expect(page.locator('.plate-card')).toHaveCount(1);
});
