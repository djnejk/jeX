'use strict';
let pfProject=null;const pfItems=new Map(),pfCosts=new Map();
const pfStates={planned:'Plán',ready:'K fakturaci',cancelled:'Zrušeno',incurred:'Vzniklý náklad'};
document.addEventListener('workspace-render',async e=>{
 if(e.detail.table!=='projects'||!e.detail.id)return;const id=e.detail.id;
 const holder=document.createElement('section');holder.id='project-finance';holder.className='section-gap';content.append(holder);
 try{
  const project=(await api('/api/v1/projects/'+id)).data;if(project.type!=='order'){holder.remove();return;}
  const d=(await api(`/api/v1/projects/${id}/finance?`+params)).data;if(!holder.isConnected)return;pfProject=id;pfItems.clear();pfCosts.clear();d.items.forEach(r=>pfItems.set(Number(r.id),r));d.costs.forEach(r=>pfCosts.set(Number(r.id),r));
  const metrics={planned_minor:'Plánovaná cena',ready_minor:'Nevyfakturováno',reserved_minor:'V konceptech',invoiced_minor:'Vystaveno',paid_minor:'Přijato',remaining_minor:'Zbývá uhradit',refund_due_minor:'Zbývá vrátit',planned_cost_minor:'Plánované náklady',incurred_cost_minor:'Vzniklé náklady'};
  const summary=d.summary.map(r=>`<div class="detail-section"><h3>${esc(r.currency)}</h3><div class="finance-metrics">${Object.entries(metrics).map(([k,label])=>`<div><small>${label}</small><strong>${bMoney(r[k],r.currency)}</strong></div>`).join('')}</div></div>`).join('');
  holder.innerHTML=panel('Finance zakázky',`<div class="detail-section"><p class="muted small">Prodejní ceny včetně DPH / ceny neplátce. Plán, nevyfakturované položky, koncepty a vystavené faktury jsou oddělené; nesčítají se dvakrát. Měny se nepřepočítávají. Náklady jsou pouze interní.</p></div>`+(summary||empty('Zatím bez finančních údajů','Přidejte cenové položky, náklad nebo fakturu.')))+`<div class="section-gap">${panel('Cenové položky',d.items.length?d.items.map(r=>`<article class="record-row"><div>${r.state==='ready'&&!r.current_invoice_id?`<input type="checkbox" data-pf-select="${r.id}" aria-label="Vybrat cenovou položku ${esc(r.title)}">`:''}</div><div class="record-main"><h3>${esc(r.title)}</h3><p>${esc(bDecimal(r.quantity_milli,3).replace('.',','))} ${esc(r.unit)} × ${bMoney(r.unit_price_minor,r.currency)} · ${esc(r.current_invoice_id?(r.invoice_state==='draft'?'Rezervováno v konceptu':'Vyfakturováno'):pfStates[r.state])}</p>${r.description?`<p class="muted small">${esc(r.description)}</p>`:''}${r.task_id?`<a class="text-link" href="/tasks/${r.task_id}">Navázaný úkol →</a>`:''}</div><div class="record-actions"><strong>${bMoney(r.total_minor,r.currency)}</strong>${r.current_invoice_id?`<a class="button" href="/invoices/${r.current_invoice_id}">${esc(r.invoice_number||'Otevřít koncept')}</a>`:`<button class="button" data-action="pf-item-edit" data-id="${r.id}">Upravit cenovou položku</button>`}</div></article>`).join(''):empty('Žádné cenové položky','Připravte plán a následně označte hotové položky k fakturaci.'),`<button class="button subtle" data-action="pf-item-new">＋ Cenová položka</button>`)}<div class="toolbar section-gap"><button class="button primary" data-action="pf-invoice">Vytvořit koncept z vybraných položek</button><span class="muted small">Pouze položky „K fakturaci“ ve stejné měně.</span></div></div><div class="section-gap">${panel('Interní náklady',d.costs.length?d.costs.map(r=>`<article class="record-row"><div class="record-main"><h3>${esc(r.title)}</h3><p>${esc(pfStates[r.state])}${r.incurred_on?' · '+formatDate(r.incurred_on):''}</p>${r.description?`<p class="muted small">${esc(r.description)}</p>`:''}</div><div class="record-actions"><strong>${bMoney(r.amount_minor,r.currency)}</strong><button class="button" data-action="pf-cost-edit" data-id="${r.id}">Upravit náklad</button></div></article>`).join(''):empty('Žádné interní náklady','Plánované a vzniklé náklady se zobrazují odděleně.'),`<button class="button subtle" data-action="pf-cost-new">＋ Interní náklad</button>`)}</div>`;
  for(const [key,total]of [['billing_page',d.meta.items_total],['cost_page',d.meta.costs_total]]){
   const page=d.meta[key];holder.insertAdjacentHTML('beforeend',`<div class="toolbar"><span>${key==='billing_page'?'Cenové položky':'Náklady'} · strana ${page} / ${Math.max(1,Math.ceil(total/50))} · ${total} záznamů</span><button class="button" data-action="pf-page" data-key="${key}" data-page="${page-1}" ${page===1?'disabled':''}>←</button><button class="button" data-action="pf-page" data-key="${key}" data-page="${page+1}" ${page*50>=total?'disabled':''}>→</button></div>`);
  }
 }catch(error){holder.innerHTML=`<div class="alert" role="alert">${esc(error.message)}</div>`;}
});
async function pfItemEditor(id=null){
 const r=id?pfItems.get(id):{state:'planned',currency:'CZK',quantity_milli:1000,unit:'ks',unit_price_minor:0,vat_bp:0,discount_bp:0};
 const tasks=(await api('/api/v1/tasks?project_id='+pfProject+'&per_page=100')).data;if(r.task_id&&!tasks.some(t=>Number(t.id)===Number(r.task_id)))tasks.push(...(await api('/api/v1/lookups/tasks?ids='+r.task_id+'&project_id='+pfProject)).data);
 paForm(id?'Upravit cenovou položku':'Nová cenová položka',{
  title:{label:'Název cenové položky',value:r.title,required:true},description:{label:'Interní poznámka k cenové položce',type:'textarea',value:r.description},
  quantity:{label:'Množství cenové položky',value:bDecimal(r.quantity_milli,3),required:true},unit:{label:'Jednotka cenové položky',value:r.unit,required:true},unit_price:{label:'Jednotková cena bez DPH / cena neplátce',value:bDecimal(r.unit_price_minor),required:true},discount_percent:{label:'Sleva položky v %',value:bDecimal(r.discount_bp)},
  vat_percent:{label:'DPH položky v %',type:'select',value:bDecimal(r.vat_bp),options:{'0.00':'0 %','12.00':'12 %','21.00':'21 %'}},currency:{label:'Měna cenové položky',type:'select',value:r.currency,options:{CZK:'CZK',EUR:'EUR',USD:'USD'}},
  state:{label:'Stav cenové položky',type:'select',value:r.state,options:{planned:'Plán',ready:'K fakturaci',cancelled:'Zrušeno'}},task_id:{label:'Úkol této zakázky (volitelné)',type:'select',value:r.task_id||'',options:{'':'Bez úkolu',...Object.fromEntries(tasks.map(t=>[t.id,t.title]))}}
 },v=>api(`/api/v1/projects/${pfProject}/billing-items`+(id?'/'+id:''),id?'PATCH':'POST',{...v,...(id?{version:r.version}:{})}));
 searchableLookup(paDialog.querySelector('[name=task_id]'),'tasks',{project_id:pfProject});
 for(const name of ['quantity','unit_price','discount_percent'])paDialog.querySelector(`[name=${name}]`).inputMode='decimal';
}
function pfCostEditor(id=null){
 const r=id?pfCosts.get(id):{amount_minor:0,currency:'CZK',state:'planned'};
 paForm(id?'Upravit interní náklad':'Nový interní náklad',{title:{label:'Název interního nákladu',value:r.title,required:true},description:{label:'Interní poznámka k nákladu',type:'textarea',value:r.description},amount:{label:'Celkový náklad včetně všech daní',value:bDecimal(r.amount_minor),required:true},currency:{label:'Měna nákladu',type:'select',value:r.currency,options:{CZK:'CZK',EUR:'EUR',USD:'USD'}},state:{label:'Stav nákladu',type:'select',value:r.state,options:{planned:'Plánovaný',incurred:'Vzniklý',cancelled:'Zrušený'}},incurred_on:{label:'Datum vzniku nákladu',type:'date',value:r.incurred_on}},v=>api(`/api/v1/projects/${pfProject}/costs`+(id?'/'+id:''),id?'PATCH':'POST',{...v,...(id?{version:r.version}:{})}));
}
document.addEventListener('click',async e=>{
 const button=e.target.closest('[data-action^="pf-"]');if(!button)return;const id=Number(button.dataset.id);
 try{
  if(button.dataset.action==='pf-item-new')await pfItemEditor();if(button.dataset.action==='pf-item-edit')await pfItemEditor(id);
  if(button.dataset.action==='pf-cost-new')pfCostEditor();if(button.dataset.action==='pf-cost-edit')pfCostEditor(id);
  if(button.dataset.action==='pf-page'){params.set(button.dataset.key,button.dataset.page);history.replaceState(null,'',`/projects/${pfProject}?`+params);await refresh();}
  if(button.dataset.action==='pf-invoice'){
   const selected=[...content.querySelectorAll('[data-pf-select]:checked')].map(c=>pfItems.get(Number(c.dataset.pfSelect)));
   if(!selected.length){toast('Vyberte alespoň jednu položku k fakturaci.');return;}button.disabled=true;
   const r=await api(`/api/v1/projects/${pfProject}/invoice-items`,'POST',{items:selected.map(r=>({id:r.id,version:r.version}))});location.href='/invoices/'+r.data.id;
  }
 }catch(error){button.disabled=false;showError(error);}
});
