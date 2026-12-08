'use strict';
document.addEventListener('workspace-render',async e=>{
 if(e.detail.table!=='settings')return;
 const holder=document.createElement('section');holder.id='reminder-defaults';holder.className='section-gap';content.append(holder);
 try{
  const {data:d}=await api('/api/v1/settings/reminder-defaults');if(!holder.isConnected)return;
  holder.innerHTML=panel('Výchozí připomínky nových úkolů',`<form class="settings-form detail-section" id="reminder-defaults-form"><p class="muted small">Platí pouze pro nově vytvořené úkoly, včetně převodů z poznámek a backlogu. Bez termínu připomínky čekají; celodenní termín znamená 9:00 v Praze. Existující úkoly se nemění. Inbox je vždy zapnutý. E-mail a WirePusher vyžadují i povolení kanálu oznámení a dostupný transport.</p><label><input name="enabled" type="checkbox" ${d.enabled?'checked':''}> Automaticky přidávat připomínky</label><label>Předstihy v minutách, oddělené čárkou<input name="offsets" value="${esc(d.offsets.join(', '))}" required maxlength="60" inputmode="numeric"></label><small class="muted">Jeden až pět různých předstihů 0–525600. Například 0, 60, 1440 znamená v termínu, hodinu a 24 hodin předem.</small><label><input name="email_enabled" type="checkbox" ${d.email_enabled?'checked':''}> Také e-mail</label><label><input name="push_enabled" type="checkbox" ${d.push_enabled?'checked':''}> Také WirePusher</label><button class="button primary">Uložit výchozí připomínky</button></form>`);
  holder.querySelector('form').addEventListener('submit',async event=>{
   event.preventDefault();const form=event.target;const button=form.querySelector('button');button.disabled=true;
   try{
    const raw=form.elements.offsets.value.split(',').map(v=>v.trim());if(raw.some(v=>!/^\d{1,6}$/.test(v)))throw new Error('Zadejte celé minuty oddělené čárkou.');
    await api('/api/v1/settings/reminder-defaults','PATCH',{version:d.version,offsets:raw.map(Number),...Object.fromEntries(['enabled','email_enabled','push_enabled'].map(k=>[k,form.elements[k].checked?1:0]))});
    await refresh();toast('Výchozí připomínky uloženy.');
   }catch(error){showError(error);}finally{button.disabled=false;}
  });
 }catch(error){holder.innerHTML=`<div class="alert" role="alert">${esc(error.message)}</div>`;}
});
const reminderCache=new Map();
let reminderTask=null;
const reminderLocal=value=>value?new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Prague',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',hour12:false}).format(new Date(value.replace(' ','T')+'Z')).replace(' ','T'):'';
const reminderStates={scheduled:'Naplánováno',waiting:'Čeká na termín úkolu',dispatched:'Předáno do inboxu / fronty',cancelled:'Zrušeno'};
const reminderOffset=n=>Number(n)===0?'V termínu':Number(n)%1440===0?`${Number(n)/1440} dní před termínem`:`${n} minut před termínem`;
document.addEventListener('workspace-render',async e=>{
 if(e.detail.table==='settings'){
  const holder=document.createElement('section');holder.id='notification-preferences';holder.className='section-gap';content.append(holder);
  try{
   const result=await api('/api/v1/settings/notifications');if(!holder.isConnected)return;
   holder.innerHTML=panel('Kanály oznámení',`<div class="detail-section"><p class="muted small">E-mail ${result.channels.email?'je zapnutý':'je vypnutý'}, WirePusher ${result.channels.push?'je zapnutý':'je vypnutý'} v privátní konfiguraci. Volba zde kanál technicky nezapíná. U připomínek povoluje kanál, který se navíc vybírá u konkrétního úkolu. Vyžádaný reset hesla a ruční odeslání faktury mají samostatná pravidla. Vypnutí zastaví i dosud neodeslané zprávy; dřívější inbox záznamy zůstávají.</p></div><div class="table-scroll"><table><thead><tr><th>Událost</th><th>Inbox</th><th>E-mail</th><th>WirePusher</th><th></th></tr></thead><tbody>${result.data.map(r=>`<tr data-notification-type="${r.event_type}" data-version="${r.version}"><td>${esc(r.label)}</td>${['inbox','email','push'].map(c=>`<td><input type="checkbox" data-channel="${c}" aria-label="${esc(r.label)} — ${c==='inbox'?'Inbox':c==='email'?'E-mail':'WirePusher'}" ${r[c]?'checked':''} ${c==='inbox'&&r.inbox_required?'disabled':''}></td>`).join('')}<td><button class="button" data-action="rm-preference">Uložit kanály</button></td></tr>`).join('')}</tbody></table></div>`);
  }catch(error){holder.innerHTML=`<div class="alert" role="alert">${esc(error.message)}</div>`;}
  return;
 }
 if(e.detail.table!=='tasks'||!e.detail.id)return;
 const id=e.detail.id;reminderTask=id;reminderCache.clear();
 const holder=document.createElement('section');holder.id='task-reminders';holder.className='section-gap';content.querySelector('.detail-layout .stack').append(holder);
 try{
  const result=await api(`/api/v1/tasks/${id}/reminders`);if(!holder.isConnected)return;
  result.data.forEach(r=>reminderCache.set(Number(r.id),r));
  holder.innerHTML=panel('Připomínky',`<div class="detail-section"><p class="muted small">Inbox je vždy zapnutý. Celodenní termín znamená 9:00 v Praze; předstih je přesný počet hodin. Bez termínu relativní připomínka čeká. E-mail ${result.channels.email?'je zapnutý':'je vypnutý'}, WirePusher ${result.channels.push?'je zapnutý':'je vypnutý'} v konfiguraci.</p></div>`+(result.data.length?result.data.map(r=>`<article class="record-row"><div class="record-main"><h3>${esc(r.kind==='relative'?reminderOffset(r.offset_minutes):'Vlastní datum a čas')}</h3><p>${esc(r.scheduled_at?reminderLocal(r.scheduled_at).replace('T',' ')+' · Praha':'Bez termínu')} · ${esc(reminderStates[r.status])}</p><small class="muted">Inbox${r.email_enabled?' + e-mail':''}${r.push_enabled?' + WirePusher':''}${!r.enabled?' · Ručně vypnuto':''}</small></div><div class="record-actions"><button class="button" data-action="rm-edit" data-id="${r.id}">Upravit připomínku</button>${r.enabled?`<button class="button" data-action="rm-cancel" data-id="${r.id}">Zrušit připomínku</button>`:''}</div></article>`).join(''):empty('Žádné připomínky','Přidejte jednu nebo více připomínek k tomuto úkolu.')),`<button class="button subtle" data-action="rm-new">＋ Připomínka</button>`);
 }catch(error){holder.innerHTML=`<div class="alert" role="alert">${esc(error.message)}</div>`;}
});
function reminderEdit(id=null){
 const r=id?reminderCache.get(Number(id)):{kind:'relative',offset_minutes:0,enabled:1};
 paForm(id?'Upravit připomínku':'Nová připomínka',{
  kind:{label:'Typ připomínky',type:'select',value:r.kind,options:{relative:'Před termínem úkolu',absolute:'Vlastní datum a čas'}},
  preset:{label:'Předstih',type:'select',value:[0,60,1440,4320].includes(Number(r.offset_minutes))?r.offset_minutes:'custom',options:{0:'V okamžiku termínu',60:'Hodinu před termínem',1440:'Den (24 hodin) před termínem',4320:'Tři dny (72 hodin) před termínem',custom:'Vlastní počet minut'}},
  offset_minutes:{label:'Vlastní předstih v minutách (0–525600)',type:'number',value:r.offset_minutes||0},
  absolute_local:{label:'Vlastní datum a čas (Praha)',type:'datetime-local',value:reminderLocal(r.absolute_at)},
  absolute_occurrence:{label:'Podzimní opakovaná hodina',type:'select',value:pragueOccurrence(r.absolute_at),options:{earlier:'První výskyt (letní čas)',later:'Druhý výskyt (zimní čas)'}},
  email_enabled:{label:'Také e-mail (pokud je kanál zapnutý)',type:'checkbox',value:r.email_enabled},
  push_enabled:{label:'Také WirePusher (pokud je kanál zapnutý)',type:'checkbox',value:r.push_enabled},
  enabled:{label:'Připomínka zapnutá',type:'checkbox',value:r.enabled}
 },v=>api(`/api/v1/tasks/${reminderTask}/reminders`+(id?'/'+id:''),id?'PATCH':'POST',{...v,offset_minutes:v.preset==='custom'?v.offset_minutes:v.preset,...(id?{version:r.version}:{})}));
 const form=paDialog.querySelector('form');
 const hint=document.createElement('p');hint.className='muted small detail-section';hint.textContent='Uložení znovu naplánuje připomínku. Minulý čas se zpracuje při příštím běhu cronu. Inbox zůstává zapnutý; e-mail a WirePusher musí být povolené také v nastavení oznámení.';form.querySelector('.form-grid').before(hint);
 const update=()=>{const relative=form.elements.kind.value==='relative';for(const key of ['preset','offset_minutes','absolute_local'])form.elements[key].closest('.form-grid > div').hidden=key==='absolute_local'?relative:!relative||(key==='offset_minutes'&&form.elements.preset.value!=='custom');form.elements.absolute_local.required=!relative;form.elements.offset_minutes.min=0;form.elements.offset_minutes.max=525600;};
 form.elements.kind.onchange=update;form.elements.preset.onchange=update;update();
}
document.addEventListener('click',async e=>{
 const button=e.target.closest('[data-action^="rm-"]');if(!button)return;
 try{
  if(button.dataset.action==='rm-preference'){
   const row=button.closest('[data-notification-type]');button.disabled=true;
   await api('/api/v1/settings/notifications','PATCH',{event_type:row.dataset.notificationType,version:Number(row.dataset.version),...Object.fromEntries([...row.querySelectorAll('[data-channel]')].map(input=>[input.dataset.channel,input.checked?1:0]))});await refresh();toast('Kanály oznámení uloženy.');return;
  }
  if(button.dataset.action==='rm-new')reminderEdit();
  if(button.dataset.action==='rm-edit')reminderEdit(Number(button.dataset.id));
  if(button.dataset.action==='rm-cancel'){const r=reminderCache.get(Number(button.dataset.id));button.disabled=true;await api(`/api/v1/tasks/${reminderTask}/reminders/${r.id}`,'DELETE',{version:r.version});await refresh();toast('Připomínka zrušena.');}
 }catch(error){button.disabled=false;showError(error);}
});
