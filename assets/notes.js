'use strict';

const noteDialog = document.querySelector('.note-dialog');
const noteDialogContent = noteDialog.querySelector('.note-dialog-content');
const noteClose = noteDialog.querySelector('.note-close');
const noteToast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    showCloseButton: true,
    closeButtonAriaLabel: 'Zavřít oznámení',
    timer: 5000
});
let noteTrigger;
let noteLoading = false;
let noteSaving = false;
let noteConfirming = false;
let standaloneSubmitting = false;

const noteEditors = new WeakMap();
const noteBaselines = new WeakMap();

function initializeNoteForm(panel, baseline) {
    const form = panel.querySelector('.note-form');
    form.querySelector('[data-note-fallback]').hidden = true;
    form.querySelector('.note-format').hidden = false;
    noteEditors.set(form, JexNoteEditor.attachNoteEditor(form.querySelector('.note-rich')));
    noteBaselines.set(form, baseline ?? noteSnapshot(form));
}

function noteSnapshot(form) {
    return JSON.stringify([
        form.elements.title.value,
        noteEditors.get(form).getHTML(),
        form.elements.folder?.value ?? ''
    ]);
}

function noteHasChanges(form) {
    return noteBaselines.has(form) && noteBaselines.get(form) !== noteSnapshot(form);
}

async function requestNoteClose() {
    if (noteSaving || noteConfirming) return;
    const form = noteDialogContent.querySelector('.note-form');
    if (noteHasChanges(form)) {
        noteConfirming = true;
        try {
            const result = await Swal.fire({
                target: noteDialog,
                icon: 'warning',
                title: 'Opravdu zavřít poznámku?',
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
            if (!result.isConfirmed) return;
        } finally {
            noteConfirming = false;
        }
    }
    noteDialog.close();
}

function noteDraft(form) {
    const editor = noteEditors.get(form);
    form.elements.body.value = editor.getText();
    form.elements.body_html.value = editor.getHTML();
    return new FormData(form);
}

async function openNote(url, trigger) {
    if (noteLoading || noteSaving || noteConfirming) return;
    noteLoading = true;
    const previousForm = noteDialogContent.querySelector('form');
    const draft = previousForm && noteDraft(previousForm);
    if (!noteDialog.open) {
        noteTrigger = trigger;
        noteDialogContent.textContent = 'Načítám poznámku…';
        noteDialog.showModal();
        closeMenu();
    }
    try {
        const response = await fetch(url);
        if (!response.ok || response.redirected) throw new Error('Poznámku se nepodařilo otevřít.');
        const incoming = new DOMParser().parseFromString(await response.text(), 'text/html');
        const panel = incoming.querySelector('[data-note-panel]');
        if (!panel) throw new Error('Poznámku se nepodařilo otevřít.');
        if (!noteDialog.open) return;
        const form = panel.querySelector('form');
        if (draft) {
            form.elements.title.value = draft.get('title');
            form.querySelector('.note-rich').innerHTML = draft.get('body_html');
        }
        if (previousForm) noteEditors.get(previousForm).destroy();
        noteDialogContent.replaceChildren(panel);
        initializeNoteForm(panel, noteBaselines.get(previousForm));
        (draft ? form.elements.folder : form.elements.title).focus();
    } catch (error) {
        if (previousForm) {
            const notice = previousForm.querySelector('[data-note-error]');
            notice.textContent = error.message;
            notice.hidden = false;
        } else {
            noteDialogContent.textContent = error.message;
        }
    } finally {
        noteLoading = false;
    }
}

async function saveNote(form) {
    if (noteSaving || noteLoading || noteConfirming) return;
    noteSaving = true;
    const submit = form.querySelector('[type=submit]');
    const error = form.querySelector('[data-note-error]');
    submit.disabled = true;
    noteClose.disabled = true;
    form.inert = true;
    error.hidden = true;
    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: {'X-Note-Modal': '1'},
            body: noteDraft(form)
        });
        if (response.status !== 204) {
            const incoming = new DOMParser().parseFromString(await response.text(), 'text/html');
            const detail = incoming.querySelector('[data-note-error]:not([hidden])');
            throw new Error(detail?.textContent || 'Poznámku se nepodařilo uložit.');
        }
        noteBaselines.set(form, noteSnapshot(form));
        noteDialog.close();
        noteToast.fire({icon: 'success', titleText: 'Poznámka uložena.'});
        try {
            const listing = await fetch(window.location.href);
            if (!listing.ok || listing.redirected) throw new Error();
            const updated = new DOMParser().parseFromString(await listing.text(), 'text/html').querySelector('#content');
            if (!updated) throw new Error();
            const content = document.querySelector('#content');
            const restoreFocus = content.contains(document.activeElement);
            content.replaceChildren(...updated.childNodes);
            if (restoreFocus) content.focus();
        } catch {
            noteToast.fire({icon: 'warning', titleText: 'Poznámka je uložená. Pro aktuální seznam obnovte stránku.'});
        }
    } catch (failure) {
        error.textContent = failure.message;
        error.hidden = false;
    } finally {
        noteSaving = false;
        form.inert = false;
        submit.disabled = false;
        noteClose.disabled = false;
    }
}

const standaloneNote = document.querySelector('#content [data-note-panel]');
if (standaloneNote) initializeNoteForm(standaloneNote);

window.addEventListener('beforeunload', event => {
    const panel = noteDialog.open ? noteDialogContent : standaloneNote;
    if (!standaloneSubmitting && noteHasChanges(panel?.querySelector('.note-form'))) {
        event.preventDefault();
        event.returnValue = '';
    }
});
window.addEventListener('pageshow', () => { standaloneSubmitting = false; });

document.addEventListener('click', event => {
    const link = event.target.closest('a[data-note-open]');
    if (!link || standaloneNote || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    openNote(link.href, link);
});
document.addEventListener('keydown', event => {
    if (event.key.toLowerCase() !== 'q' || event.repeat || event.defaultPrevented || document.querySelector('dialog[open]') ||
        event.altKey || event.ctrlKey || event.metaKey || event.target.closest('input, textarea, select, [contenteditable]')) return;
    event.preventDefault();
    openNote('/notes/new?quick=1', document.activeElement);
});
document.addEventListener('submit', event => {
    const form = event.target;
    if (!form.matches('.note-form')) return;
    if (noteDialog.contains(form)) {
        event.preventDefault();
        saveNote(form);
    } else {
        noteDraft(form);
        standaloneSubmitting = true;
    }
});
noteClose.addEventListener('click', requestNoteClose);
noteDialog.addEventListener('cancel', event => {
    event.preventDefault();
    requestNoteClose();
});
noteDialog.addEventListener('close', () => {
    if (!noteDialog.open) {
        const form = noteDialogContent.querySelector('.note-form');
        if (form) noteEditors.get(form).destroy();
        noteDialogContent.replaceChildren();
        if (!noteTrigger?.closest('[inert]')) noteTrigger?.focus();
        else menu.focus();
    }
});
