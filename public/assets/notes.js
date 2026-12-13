'use strict';

const noteDialog = document.querySelector('.note-dialog');
const noteDialogContent = noteDialog.querySelector('.note-dialog-content');
const noteClose = noteDialog.querySelector('.note-close');
const noteStatus = document.querySelector('.note-status');
let noteTrigger;
let noteLoading = false;
let noteSaving = false;

const noteEditors = new WeakMap();

function initializeNoteForm(panel) {
    const form = panel.querySelector('.note-editor');
    form.querySelector('[data-note-fallback]').hidden = true;
    form.querySelector('.note-format').hidden = false;
    noteEditors.set(form, JexNoteEditor.attachNoteEditor(form.querySelector('.note-rich'), form.querySelector('.note-toolbar')));
}

function noteDraft(form) {
    const editor = noteEditors.get(form);
    form.elements.body.value = editor.getText({blockSeparator: '\n'});
    form.elements.body_html.value = editor.getHTML();
    return new FormData(form);
}

function showNoteStatus(message) {
    noteStatus.textContent = message;
    noteStatus.hidden = message === '';
}

async function openNote(url, trigger) {
    if (noteLoading || noteSaving) return;
    noteLoading = true;
    const previousForm = noteDialogContent.querySelector('form');
    const draft = previousForm && noteDraft(previousForm);
    if (!noteDialog.open) {
        noteTrigger = trigger;
        noteDialogContent.textContent = 'Načítám poznámku…';
        noteDialog.showModal();
        closeMenu();
    }
    showNoteStatus('');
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
        initializeNoteForm(panel);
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
    if (noteSaving || noteLoading) return;
    noteSaving = true;
    const submit = form.querySelector('[type=submit]');
    const error = form.querySelector('[data-note-error]');
    submit.disabled = true;
    noteClose.disabled = true;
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
        noteDialog.close();
        showNoteStatus('Poznámka uložena.');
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
            showNoteStatus('Poznámka je uložená. Pro aktuální seznam obnovte stránku.');
        }
    } catch (failure) {
        error.textContent = failure.message;
        error.hidden = false;
    } finally {
        noteSaving = false;
        submit.disabled = false;
        noteClose.disabled = false;
    }
}

const standaloneNote = document.querySelector('#content [data-note-panel]');
if (standaloneNote) initializeNoteForm(standaloneNote);

document.addEventListener('click', event => {
    const link = event.target.closest('a[data-note-open]');
    if (!link || standaloneNote || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    openNote(link.href, link);
});
document.addEventListener('keydown', event => {
    if (event.key.toLowerCase() !== 'q' || event.repeat || event.defaultPrevented || noteDialog.open ||
        event.altKey || event.ctrlKey || event.metaKey || event.target.closest('input, textarea, select, [contenteditable]')) return;
    event.preventDefault();
    openNote('/notes/new?quick=1', document.activeElement);
});
document.addEventListener('submit', event => {
    const form = event.target;
    if (!form.matches('.note-editor')) return;
    if (noteDialog.contains(form)) {
        event.preventDefault();
        saveNote(form);
    } else {
        noteDraft(form);
    }
});
noteClose.addEventListener('click', () => noteDialog.close());
noteDialog.addEventListener('cancel', event => {
    if (noteSaving) event.preventDefault();
});
noteDialog.addEventListener('close', () => {
    if (!noteDialog.open) {
        const form = noteDialogContent.querySelector('.note-editor');
        if (form) noteEditors.get(form).destroy();
        noteDialogContent.replaceChildren();
        if (!noteTrigger?.closest('[inert]')) noteTrigger?.focus();
        else menu.focus();
    }
});
