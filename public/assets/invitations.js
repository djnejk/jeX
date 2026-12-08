'use strict';
function invitationLink(result){
 if(!result.url){toast('Pozvánka byla zařazena do e-mailové fronty.');return;}
 paForm('Pozvánka — uložte odkaz',{url:{label:'Jednorázově zobrazený odkaz na pozvánku',value:result.url}},async()=>{});
 const field=paDialog.querySelector('input');field.readOnly=true;field.select();paDialog.querySelector('button[type=submit]').textContent='Hotovo';
}
document.addEventListener('workspace-render',async e=>{
 if(e.detail.table!=='clients'||!e.detail.id)return;
 const id=e.detail.id;const holder=document.createElement('section');holder.className='section-gap';holder.id='client-invitations';content.append(holder);
 try{
  const result=await api(`/api/v1/clients/${id}/invitations?page=${params.get('invitations_page')||1}`);if(!holder.isConnected)return;
  holder.innerHTML=panel('Pozvánky do portálu',`<div class="detail-section"><p class="muted small">Pozvaný účet zůstane neaktivní, dokud si klient přes odkaz nenastaví vlastní heslo. Odkaz platí 72 hodin. Přístup k zakázkám se přiděluje samostatně. ${result.email_enabled?'E-mail je zapnutý; odeslání proběhne přes frontu.':'E-mail je vypnutý v konfiguraci; použijte jednorázově zobrazený odkaz.'}</p></div>`+(result.data.length?result.data.map(r=>{const state=r.used_at?'Přijata':r.revoked_at?'Zneplatněna':r.expires_at<new Date().toISOString().slice(0,19).replace('T',' ')?'Platnost skončila':'Čeká na přijetí';return `<article class="record-row"><div class="record-main"><h3>${esc(r.full_name)}</h3><p>${esc(r.email)} · ${state}</p><small class="muted">Platí do ${formatDate(r.expires_at)} · ${r.delivery==='link'?'Předání odkazem':'E-mail: '+esc({pending:'Ve frontě',processing:'Zpracovává se',retry:'Čeká na další pokus',sent:'Předáno SMTP',failed:'Selhalo',cancelled:'Zrušeno'}[r.job_status]||'Historická úloha již uklizena')}${r.last_error?' · '+esc(r.last_error):''}</small></div><div class="record-actions">${!r.used_at&&!r.revoked_at?`<button class="button" data-action="iv-revoke" data-id="${r.id}">Zneplatnit pozvánku</button>`:''}${r.onboarding_status==='pending'?`<button class="button" data-action="iv-resend" data-id="${r.id}">Nová pozvánka</button>`:''}</div></article>`;}).join(''):empty('Žádné pozvánky','Vytvořte klientský účet bez předávání hesla.')),`<button class="button subtle" data-action="iv-new" data-id="${id}">＋ Pozvat klienta</button>${paPager(result.meta,'invitations_page')}`);
 }catch(error){holder.innerHTML=`<div class="alert" role="alert">${esc(error.message)}</div>`;}
});
document.addEventListener('click',async e=>{
 const button=e.target.closest('[data-action^="iv-"]');if(!button)return;const id=Number(button.dataset.id);
 const delivery={label:'Způsob předání pozvánky',type:'select',value:'link',options:{link:'Zobrazit odkaz pouze jednou',email:'Zařadit e-mail do fronty (vyžaduje zapnutý SMTP)'}};
 try{
  if(button.dataset.action==='iv-new')paForm('Pozvat klienta do portálu',{full_name:{label:'Celé jméno pozvaného klienta',required:true},username:{label:'Uživatelské jméno pozvaného klienta',required:true},email:{label:'E-mail pozvaného klienta',type:'email',required:true},delivery},async v=>{const r=await api(`/api/v1/clients/${id}/invitations`,'POST',v);setTimeout(()=>invitationLink(r.data),0);});
  if(button.dataset.action==='iv-resend')paForm('Vytvořit novou pozvánku',{delivery},async v=>{const r=await api(`/api/v1/invitations/${id}/control`,'POST',{action:'resend',...v});setTimeout(()=>invitationLink(r.data),0);});
  if(button.dataset.action==='iv-revoke'){button.disabled=true;await api(`/api/v1/invitations/${id}/control`,'POST',{action:'revoke'});await refresh();toast('Pozvánka byla zneplatněna.');}
 }catch(error){button.disabled=false;showError(error);}
});
