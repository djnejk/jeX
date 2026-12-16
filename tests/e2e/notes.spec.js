const {test, expect} = require('./fixtures');

test('unsaved notes warn on close, Escape and page reload', async ({page}) => {
    await page.goto('/login');
    await page.getByLabel('Uživatelské jméno nebo e-mail').fill('admin');
    await page.getByLabel('Heslo', {exact:true}).fill('test');
    await page.getByRole('button', {name:'Přihlásit se'}).click();
    await page.locator('#content').getByRole('link', {name:'Rychlá myšlenka'}).click();
    const editor = page.locator('.note-dialog');
    const title = editor.getByLabel('Název', {exact:true});
    const body = editor.getByRole('textbox', {name:'Poznámka',exact:true});
    await title.fill('Rozepsaná myšlenka');
    await editor.getByRole('button', {name:'Zavřít',exact:true}).click();
    const confirmation = page.locator('.swal2-popup');
    await expect(confirmation).toBeVisible();
    await confirmation.getByRole('button', {name:'Pokračovat v úpravách'}).click();
    await expect(confirmation).not.toBeVisible();
    await expect(title).toHaveValue('Rozepsaná myšlenka');
    await title.fill('');
    await body.fill('Změněný obsah');
    await page.keyboard.press('Escape');
    await expect(confirmation).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(confirmation).not.toBeVisible();
    await expect(editor).toBeVisible();

    const warning = page.waitForEvent('dialog').then(async prompt => {
        expect(prompt.type()).toBe('beforeunload');
        await prompt.dismiss();
    });
    await page.evaluate(() => location.reload());
    await warning;
    await expect(body).toHaveText('Změněný obsah');
    await editor.getByRole('button', {name:'Zavřít',exact:true}).click();
    await confirmation.getByRole('button', {name:'Zavřít bez uložení'}).click();
    await expect(editor).not.toBeVisible();

    await page.locator('#content').getByRole('link', {name:'Rychlá myšlenka'}).click();
    await expect(title).toHaveValue('');
    await expect(body).toHaveText('');
    await editor.getByRole('button', {name:'Zavřít',exact:true}).click();
    await expect(editor).not.toBeVisible();
});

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
    const folderUrl = page.url();
    const viewport = page.viewportSize();
    await page.setViewportSize({width:390,height:844});
    const rows = await page.locator('.notes-folders a').evaluateAll(links => links.map(link => link.getBoundingClientRect().top));
    expect(rows).toHaveLength(2);
    expect(rows[0]).toBe(rows[1]);
    await page.setViewportSize(viewport);
    let navigations = 0;
    page.on('framenavigated', frame => { if (frame === page.mainFrame()) navigations++; });
    await page.getByRole('link', {name:'Nová poznámka'}).click();
    await expect(page.getByRole('dialog')).toBeVisible();
    const dialog = page.getByRole('dialog');
    const close = dialog.getByRole('button', {name:'Zavřít'});
    const form = dialog.locator('.note-form');
    for (const size of [viewport, {width:390,height:844}]) {
        await page.setViewportSize(size);
        const closeBox = await close.boundingBox();
        const formBox = await form.boundingBox();
        expect(Math.abs(formBox.x + formBox.width - closeBox.x - closeBox.width)).toBeLessThan(1);
    }
    await page.setViewportSize(viewport);
    await expect(page.getByLabel('Složka')).not.toHaveValue('');
    await page.getByLabel('Název', {exact:true}).fill('Zálohy');
    await page.getByRole('textbox', {name:'Poznámka',exact:true}).fill('Zálohovat svět.');
    await page.getByRole('textbox', {name:'Poznámka',exact:true}).press('Control+a');
    await page.getByRole('button', {name:'Tučně',exact:true}).click();
    await page.getByRole('button', {name:'Uložit',exact:true}).click();
    await expect(page.getByRole('dialog')).not.toBeVisible();
    await expect(page.locator('.swal2-toast')).toContainText('Poznámka uložena.');
    await expect(page.locator('.note-preview b, .note-preview strong')).toHaveText('Zálohovat svět.');
    await page.getByRole('link', {name:/Zálohy/}).click();
    await expect(page.getByRole('textbox',{name:'Poznámka',exact:true})).toHaveText('Zálohovat svět.');
    await expect(page.locator('.note-editable strong, .note-editable b')).toHaveText('Zálohovat svět.');
    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog')).not.toBeVisible();
    expect(page.url()).toBe(folderUrl);
    expect(navigations).toBe(0);

    await page.getByRole('link',{name:'Nová poznámka'}).click();
    await page.getByLabel('Název',{exact:true}).fill('Vložený zápis');
    const editable = page.getByRole('textbox',{name:'Poznámka',exact:true});
    await editable.focus();
    await editable.evaluate(element => {
        const data = new DataTransfer();
        data.setData('text/html', '<b style="font-weight:normal"><h1>Plán</h1><p>Běžný <span style="font-weight:700">důležitý</span> <em>termín</em> <span style="text-decoration:underline">dnes</span></p><ul><li>První úkol</li></ul></b>');
        data.setData('text/plain', 'Plán\nBěžný důležitý termín dnes\nPrvní úkol');
        element.dispatchEvent(new ClipboardEvent('paste',{clipboardData:data,bubbles:true,cancelable:true}));
    });
    await expect(editable.locator('h2')).toHaveText('Plán');
    await expect(editable.locator('strong,b')).toHaveText('důležitý');
    await expect(editable.locator('em,i')).toHaveText('termín');
    await expect(editable.locator('u')).toHaveText('dnes');
    await expect(editable.locator('ul li')).toHaveText('První úkol');
    await page.getByRole('button',{name:'Uložit',exact:true}).click();
    await expect(page.getByRole('dialog')).not.toBeVisible();
    await page.getByRole('link',{name:/Vložený zápis/}).click();
    await expect(editable.locator('strong,b')).toHaveText('důležitý');
    await expect(editable.locator('ul li')).toHaveText('První úkol');
    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog')).not.toBeVisible();

    for (const [title, folder] of [['Pluginy','MC server'], ['Nápad','Nezařazené']]) {
        await page.goto('/dashboard');
        navigations = 0;
        await page.locator('#content').getByRole('link',{name:'Rychlá myšlenka'}).click();
        await page.getByLabel('Název', {exact:true}).fill(title);
        await page.getByRole('textbox', {name:'Poznámka',exact:true}).fill('Zkontrolovat změny.');
        await page.getByRole('button', {name:'Uložit',exact:true}).click();
        await expect(page.getByRole('dialog')).not.toBeVisible();
        await expect(page.getByRole('link',{name:new RegExp(title)})).toBeVisible();
        expect(navigations).toBe(0);
        await page.goto('/notes');
        await expect(page.locator('.note-tile.note-thought').filter({hasText:title})).toBeVisible();
        await page.goto('/dashboard');
        await page.getByRole('link',{name:new RegExp(title)}).click();
        await page.getByLabel('Název', {exact:true}).fill(title+' hotovo');
        navigations = 0;
        await page.getByRole('link',{name:'Zařadit'}).click();
        await expect(page.getByLabel('Název', {exact:true})).toHaveValue(title+' hotovo');
        await page.getByLabel('Složka').selectOption({label:folder});
        await page.getByRole('button',{name:'Uložit a zařadit'}).click();
        await expect(page.getByRole('dialog')).not.toBeVisible();
        await expect(page.locator('.note-tile').filter({hasText:title})).toHaveCount(0);
        expect(navigations).toBe(0);
        await page.getByRole('link',{name:'Poznámky',exact:true}).click();
        if (folder !== 'Nezařazené') await page.getByRole('link',{name:folder,exact:true}).click();
        await expect(page.locator('.note-tile').filter({hasText:title+' hotovo'})).toBeVisible();
        await expect(page.locator('.note-tile.note-thought').filter({hasText:title+' hotovo'})).toHaveCount(0);
        await page.goto('/dashboard');
        await expect(page.getByRole('link',{name:new RegExp(title)})).toHaveCount(0);
    }
});
