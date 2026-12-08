'use strict';
async function hydrateReferences(rows,schema){
 const groups=new Map();for(const [key,f]of Object.entries(schema.fields))if(f.type==='reference'){
  const table=f.options.table;const missing=rows.map(r=>r[key]).filter(id=>id&&!lookup(table,id));if(missing.length)groups.set(table,[...new Set([...(groups.get(table)||[]),...missing])]);
 }
 await Promise.all([...groups].map(async([table,ids])=>{for(let n=0;n<ids.length;n+=100){const r=await api('/api/v1/lookups/'+table+'?ids='+ids.slice(n,n+100).join(','));boot.lookups[table]??=[];for(const item of r.data)if(!lookup(table,item.id))boot.lookups[table].push(item);}}));
}
function searchableLookup(select,table,context={}){
 if(select.dataset.lookupReady)return;select.dataset.lookupReady='1';
 const label=select.getAttribute('aria-label')||select.labels?.[0]?.textContent.trim()||'Výběr';
 const box=document.createElement('div');box.className='lookup-search';
 // Place outside the select label so added buttons/inputs keep independent accessible names.
 const parent=select.closest('label');if(parent){const wrapper=document.createElement('div');wrapper.className='lookup-field';parent.before(wrapper);wrapper.append(parent,box);}else select.after(box);
 box.innerHTML=`<input type="search" aria-label="Hledat ve výběru: ${esc(label)}" placeholder="Hledat další záznamy…" maxlength="150"><div class="lookup-pages"><button type="button" class="button subtle" aria-label="Předchozí výsledky: ${esc(label)}">←</button><small role="status" aria-live="polite"></small><button type="button" class="button subtle" aria-label="Další výsledky: ${esc(label)}">→</button></div>`;
 const input=box.querySelector('input'),[prev,next]=box.querySelectorAll('button'),status=box.querySelector('small');let page=1,sequence=0;
 async function load(target=1){
  const ticket=++sequence;prev.disabled=true;next.disabled=true;status.textContent='Načítání…';
  try{
   const query=new URLSearchParams({...context,q:input.value,page:target});const result=await api('/api/v1/lookups/'+table+'?'+query);if(ticket!==sequence||!box.isConnected)return;
   const value=select.value,current=select.selectedOptions[0];const blank=select.querySelector('option[value=""]')?.textContent||'Bez přiřazení';
   const items=[...result.data];if(value&&!items.some(r=>String(r.id)===value))items.unshift({id:value,title:current?.textContent||'#'+value});
   select.innerHTML=`<option value="">${esc(blank)}</option>`+items.map(r=>`<option value="${r.id}">${esc(r.title||'(bez názvu)')}</option>`).join('');select.value=value;
   boot.lookups[table]??=[];for(const item of items)if(!lookup(table,item.id))boot.lookups[table].push(item);
   page=result.meta.page;next.textContent='→';next.setAttribute('aria-label','Další výsledky: '+label);status.textContent=`${result.meta.total} výsledků · ${page}/${Math.max(1,result.meta.pages)}`;prev.disabled=page<=1;next.disabled=page>=result.meta.pages;
  }catch(error){if(ticket===sequence){status.textContent=error.message;prev.disabled=false;next.disabled=false;}}
 }
 input.addEventListener('input',debounce(()=>load(1),250));input.addEventListener('change',e=>e.stopPropagation());input.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();load(1);}});prev.onclick=()=>load(Math.max(1,page-1));next.onclick=()=>load(page+1);
 // Existing options stay usable; remote search/page actions cover every owned record.
 status.textContent='Hledání prochází všechny záznamy';next.textContent='Procházet výběr';next.setAttribute('aria-label','Procházet výběr: '+label);prev.disabled=true;next.onclick=()=>load(1);
}
function attachReferenceLookups(root,schema){for(const [key,f]of Object.entries(schema.fields))if(f.type==='reference'){const select=root.querySelector(`select[name="${key}"]`);if(select)searchableLookup(select,f.options.table);}}

function pragueOccurrence(value){
 if(!value)return 'earlier';const format=v=>new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Prague',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',hour12:false}).format(new Date(v)).replace(' ','T');const instant=Date.parse(value.replace(' ','T')+'Z');const wall=format(instant);const naive=Date.parse(wall+'Z');const candidates=[naive-7200000,naive-3600000].filter(t=>format(t)===wall).sort((a,b)=>a-b);return candidates.length===2&&instant===candidates[1]?'later':'earlier';
}
