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

function confirmDiscardChanges(dialog, title) {
    return Swal.fire({
        target: dialog,
        icon: 'warning',
        title,
        text: 'Neuložené změny se ztratí.',
        showCancelButton: true,
        confirmButtonText: 'Zavřít bez uložení',
        cancelButtonText: 'Pokračovat v úpravách',
        focusCancel: true,
        heightAuto: false,
        // Finish SweetAlert2 cleanup before hiding its parent dialog.
        hideClass: {popup: 'swal2-noanimation', backdrop: 'swal2-noanimation'},
        keydownListenerCapture: true
    });
}

const plateDialog = document.querySelector('#plate-dialog');
if (plateDialog) {
    const plateAdd = document.querySelector('#plate-add');
    const form = plateDialog.querySelector('form');
    const title = plateDialog.querySelector('#plate-dialog-title');
    const horsepower = plateDialog.querySelector('#plate-horsepower');
    const fields = form.querySelectorAll('input:not([type=hidden]):not([type=file]), select');
    const editors = document.querySelectorAll('[data-plate-edit]');
    let opener = [...editors].find(button => button.dataset.plateEdit === form.getAttribute('action')) ?? plateAdd;
    let baseline;
    let confirming = false;
    let submitting = false;

    function savedValues(button) {
        return button.dataset.plateValues ? JSON.parse(button.dataset.plateValues) : {};
    }

    function fieldSnapshot(values) {
        return JSON.stringify(Array.from(fields, field => values ? String(values[field.name] ?? '') : field.value));
    }

    function hasPlateChanges() {
        return form.elements.photo.files.length > 0 || fieldSnapshot() !== baseline;
    }

    async function requestPlateClose() {
        if (confirming || submitting) return;
        if (hasPlateChanges()) {
            confirming = true;
            try {
                const result = await confirmDiscardChanges(plateDialog, 'Opravdu zavřít formulář vozidla?');
                if (!result.isConfirmed) return;
            } finally {
                confirming = false;
            }
        }
        plateDialog.close();
    }

    function updateHorsepower() {
        const text = form.elements.power_kw.value.trim().replace(',', '.');
        const power = Number(text);
        horsepower.textContent = /^[0-9]{1,4}(?:\.[0-9]{1,2})?$/.test(text) && power > 0
            ? `≈ ${Math.round(power * Number(plateDialog.dataset.kwToHp))} koní`
            : '';
    }

    function openPlate(button) {
        const action = button.dataset.plateEdit;
        const values = savedValues(button);
        opener = button;
        form.action = action ?? '/vehicle-plates';
        title.textContent = action ? 'Upravit vozidlo' : 'Přidat registrační značku';
        form.querySelector('.alert')?.setAttribute('hidden', '');
        form.elements.photo.value = '';
        for (const field of fields) field.value = values[field.name] ?? '';
        baseline = fieldSnapshot();
        updateHorsepower();
        plateDialog.showModal();
    }

    plateAdd.addEventListener('click', () => openPlate(plateAdd));
    for (const button of editors) button.addEventListener('click', () => openPlate(button));
    form.elements.power_kw.addEventListener('input', updateHorsepower);
    for (const name of ['registration', 'vin']) {
        form.elements[name].addEventListener('input', ({target}) => {
            const upper = target.value.toUpperCase();
            if (target.value === upper) return;
            const start = target.selectionStart;
            const end = target.selectionEnd;
            target.value = upper;
            target.setSelectionRange(start, end);
        });
    }
    plateDialog.querySelector('[data-plate-close]').addEventListener('click', requestPlateClose);
    plateDialog.addEventListener('cancel', event => {
        event.preventDefault();
        requestPlateClose();
    });
    plateDialog.addEventListener('close', () => opener.focus());
    form.addEventListener('submit', event => {
        if (confirming) {
            event.preventDefault();
            return;
        }
        submitting = true;
    });
    window.addEventListener('beforeunload', event => {
        if (plateDialog.open && !submitting && hasPlateChanges()) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    window.addEventListener('pageshow', () => { submitting = false; });
    if (plateDialog.open) {
        baseline = fieldSnapshot(savedValues(opener));
        updateHorsepower();
        plateDialog.removeAttribute('open');
        plateDialog.showModal();
    }
}
