'use strict';
let activeConfirmation=null;
async function askConfirmation(title,message){
 if(activeConfirmation)return false;
 const dialog=document.createElement('dialog');activeConfirmation=dialog;dialog.setAttribute('aria-labelledby','confirmation-title');
 dialog.innerHTML=`<form method="dialog"><div class="dialog-header"><h2 id="confirmation-title">${esc(title)}</h2></div><div class="detail-section"><p>${esc(message)}</p></div><div class="dialog-footer"><button class="button" value="cancel" autofocus>Zrušit</button><button class="button primary" value="confirm">Potvrdit odstranění</button></div></form>`;
 document.body.append(dialog);const previous=document.activeElement;
 return new Promise(resolve=>{dialog.addEventListener('close',()=>{const accepted=dialog.returnValue==='confirm';dialog.remove();activeConfirmation=null;if(previous?.isConnected)previous.focus();resolve(accepted);},{once:true});dialog.showModal();});
}
