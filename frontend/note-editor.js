function clipboardHtml(clipboard) {
    const container = document.createElement('div');
    const html = clipboard.getData('text/html');
    if (html) {
        const fragment = DOMPurify.sanitize(html, {
            ALLOWED_TAGS: ['b','strong','i','em','u','span','p','div','br','h1','h2','h3','h4','h5','h6','ul','ol','li'],
            ALLOWED_ATTR: ['style'],
            ALLOW_DATA_ATTR: false,
            ALLOW_ARIA_ATTR: false,
            RETURN_DOM_FRAGMENT: true,
        });
        const style = document.createElement('span').style;
        for (const element of fragment.querySelectorAll('*')) {
            style.cssText = element.getAttribute('style') ?? '';
            const weight = style.fontWeight;
            const marks = [];
            if (weight === 'bold' || weight === 'bolder' || Number(weight) >= 600) marks.push('strong');
            if (/^(italic|oblique)\b/.test(style.fontStyle)) marks.push('em');
            if (/\bunderline\b/.test(style.textDecorationLine)) marks.push('u');
            element.removeAttribute('style');

            if (marks.length && !element.matches('br, ul, ol')) {
                let content = [...element.childNodes];
                for (const tag of marks) {
                    const mark = fragment.ownerDocument.createElement(tag);
                    mark.append(...content);
                    content = [mark];
                }
                element.replaceChildren(...content);
            }
            let replacement;
            if (element.matches('h1,h4,h5,h6')) {
                replacement = element.matches('h1') ? 'h2' : 'h3';
            }
            if (element.matches('b,strong') && (weight === 'normal' || weight === '400')) {
                replacement = 'span';
            }
            if (replacement) {
                const normalized = fragment.ownerDocument.createElement(replacement);
                normalized.append(...element.childNodes);
                element.replaceWith(normalized);
            }
        }
        container.append(fragment);
        if (container.textContent.trim()) return container.innerHTML;
    }

    container.textContent = clipboard.getData('text/plain');
    return container.innerHTML.replace(/\r\n?|\n/g, '<br>');
}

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
                    input.summernote('pasteHTML', clipboardHtml(clipboard));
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
