const JexNoteEditor = {
    attachNoteEditor(element) {
        const input = jQuery(element);
        input.summernote({
            lang: 'cs-CZ',
            minHeight: 160,
            disableResizeEditor: true,
            disableDragAndDrop: true,
            styleWithCSS: false,
            styleTags: ['p', 'h2', 'h3'],
            toolbar: [
                ['style', ['style']],
                ['font', ['bold', 'italic', 'underline', 'clear']],
                ['list', ['ul', 'ol']],
                ['history', ['undo', 'redo']],
            ],
            popover: {image: [], link: [], table: [], air: []},
            callbacks: {
                onPaste(event) {
                    const clipboard = event.originalEvent?.clipboardData;
                    event.preventDefault();
                    if (!clipboard) return;
                    const text = document.createElement('div');
                    text.textContent = clipboard.getData('text/plain');
                    input.summernote('pasteHTML', text.innerHTML.replace(/\r\n?|\n/g, '<br>'));
                },
            },
        });

        const editor = element.nextElementSibling;
        const editable = editor.querySelector('.note-editable');
        editable.setAttribute('role', 'textbox');
        editable.setAttribute('aria-label', 'Poznámka');
        editable.setAttribute('aria-multiline', 'true');
        editor.querySelector('.note-btn-bold')?.setAttribute('aria-label', 'Tučně');

        return {
            getText: () => editable.innerText,
            getHTML: () => input.summernote('code'),
            destroy: () => input.summernote('destroy'),
        };
    },
};
