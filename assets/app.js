'use strict';
const sidebar=document.querySelector('#sidebar');
const menu=document.querySelector('[data-action="menu"]');
const mobile=matchMedia('(max-width:650px)');
function closeMenu(){sidebar.classList.remove('open');menu.setAttribute('aria-expanded','false');sidebar.inert=mobile.matches;}
menu.addEventListener('click',()=>{const open=!sidebar.classList.contains('open');sidebar.classList.toggle('open',open);menu.setAttribute('aria-expanded',String(open));sidebar.inert=mobile.matches&&!open;});
mobile.addEventListener('change',closeMenu);closeMenu();
document.addEventListener('keydown',event=>{if(event.key==='Escape'&&sidebar.classList.contains('open')){closeMenu();menu.focus();}});
document.addEventListener('click',event=>{if(mobile.matches&&!sidebar.contains(event.target)&&!menu.contains(event.target))closeMenu();});
const systemTheme=matchMedia('(prefers-color-scheme:dark)');
function applyTheme(){const saved=localStorage.getItem('jex.theme')||'system';document.documentElement.dataset.theme=saved==='system'?(systemTheme.matches?'dark':'light'):saved;}
document.querySelector('[data-action="theme"]').addEventListener('click',()=>{localStorage.setItem('jex.theme',document.documentElement.dataset.theme==='dark'?'light':'dark');applyTheme();});
systemTheme.addEventListener('change',applyTheme);applyTheme();
document.querySelector('#today-label').textContent=new Intl.DateTimeFormat('cs-CZ',{timeZone:'Europe/Prague',weekday:'long',day:'numeric',month:'long'}).format(new Date());

const plateDialog = document.querySelector('#plate-dialog');
if (plateDialog) {
    const plateAdd = document.querySelector('#plate-add');
    plateAdd.addEventListener('click', () => plateDialog.showModal());
    plateDialog.querySelector('[data-plate-close]').addEventListener('click', () => plateDialog.close());
    plateDialog.addEventListener('close', () => plateAdd.focus());
    if (plateDialog.open) {
        plateDialog.removeAttribute('open');
        plateDialog.showModal();
    }
}
