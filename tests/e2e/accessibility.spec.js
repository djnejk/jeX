const {test,expect}=require('./fixtures');
const AxeBuilder=require('@axe-core/playwright').default;
test('WCAG automated checks on login, workspace pages and task editor',async({page},testInfo)=>{
 test.setTimeout(180000);const reports=[];
 async function scan(label){const r=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa']).analyze();reports.push({label,violations:r.violations.map(v=>({id:v.id,impact:v.impact,nodes:v.nodes.map(n=>({target:n.target,summary:n.failureSummary}))}))});}
 await page.goto('/login');await scan('login');await page.getByLabel('Uživatelské jméno nebo e-mail').fill('admin');await page.getByLabel('Heslo',{exact:true}).fill('test');await page.getByRole('button',{name:'Přihlásit se'}).click();await expect(page).toHaveURL(/dashboard/);
 for(const path of ['/dashboard','/tasks','/notes','/projects','/clients','/school','/calendar','/invoices','/settings','/inbox','/history']){await page.goto(path);await expect(page.locator('#content .loading-panel')).toHaveCount(0);if(path==='/settings')await expect(page.locator('#notification-preferences')).toBeVisible();await scan(path);}
 await page.goto('/tasks');await page.getByRole('button',{name:/Přidat úkol/}).click();await expect(page.getByRole('dialog')).toBeVisible();await scan('task editor');await page.keyboard.press('Escape');
 await page.evaluate(()=>localStorage.setItem('jex.theme','dark'));for(const path of ['/dashboard','/settings','/tasks']){await page.goto(path);await expect(page.locator('#content .loading-panel')).toHaveCount(0);await scan('dark '+path);}
 require('node:fs').writeFileSync('storage/accessibility-report.json',JSON.stringify(reports,null,2));
 await testInfo.attach('accessibility-report',{body:JSON.stringify(reports,null,2),contentType:'application/json'});expect(reports.filter(r=>r.violations.length)).toEqual([]);
});
