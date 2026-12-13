import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';

const formatting = {
    bold: {
        apply: chain => chain.toggleBold(),
        active: editor => editor.isActive('bold'),
    },
    italic: {
        apply: chain => chain.toggleItalic(),
        active: editor => editor.isActive('italic'),
    },
    underline: {
        apply: chain => chain.toggleUnderline(),
        active: editor => editor.isActive('underline'),
    },
    h2: {
        apply: chain => chain.setHeading({level: 2}),
        active: editor => editor.isActive('heading', {level: 2}),
    },
    h3: {
        apply: chain => chain.setHeading({level: 3}),
        active: editor => editor.isActive('heading', {level: 3}),
    },
    paragraph: {
        apply: chain => chain.setParagraph(),
        active: editor => editor.isActive('paragraph'),
    },
    orderedList: {
        apply: chain => chain.toggleOrderedList(),
        active: editor => editor.isActive('orderedList'),
    },
    bulletList: {
        apply: chain => chain.toggleBulletList(),
        active: editor => editor.isActive('bulletList'),
    },
};

export function attachNoteEditor(element, toolbar) {
    const content = element.innerHTML;
    element.replaceChildren();
    const editor = new Editor({
        element,
        content,
        injectCSS: false,
        extensions: [
            StarterKit.configure({
                heading: {levels: [2, 3]},
                link: false,
                blockquote: false,
                code: false,
                codeBlock: false,
                horizontalRule: false,
                strike: false,
            }),
        ],
        editorProps: {
            attributes: {
                role: 'textbox',
                'aria-label': 'Poznámka',
                'aria-multiline': 'true',
            },
        },
    });
    const buttons = toolbar.querySelectorAll('[data-format]');
    function updateToolbar() {
        for (const button of buttons) {
            button.setAttribute('aria-pressed', formatting[button.dataset.format].active(editor));
        }
    }

    toolbar.addEventListener('mousedown', event => {
        if (event.target.closest('button')) event.preventDefault();
    });
    toolbar.addEventListener('click', event => {
        const button = event.target.closest('[data-format]');
        if (button) formatting[button.dataset.format].apply(editor.chain().focus()).run();
    });
    editor.on('transaction', updateToolbar);
    updateToolbar();
    return editor;
}
