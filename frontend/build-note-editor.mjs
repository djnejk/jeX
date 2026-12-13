import {copyFileSync, mkdirSync, readFileSync, writeFileSync} from 'node:fs';

const summernote = 'node_modules/summernote/dist';
const scripts = [
    'node_modules/jquery/dist/jquery.min.js',
    summernote + '/summernote-lite.min.js',
    summernote + '/lang/summernote-cs-CZ.min.js',
    'node_modules/dompurify/dist/purify.min.js',
    'frontend/note-editor.js',
];
function source(file) {
    return readFileSync(file, 'utf8').replace(/\/\/[#@] sourceMappingURL=.*$/gm, '').trimEnd();
}
writeFileSync('public/assets/note-editor.js', scripts.map(source).join('\n;\n') + '\n');
copyFileSync(summernote + '/summernote-lite.min.css', 'public/assets/summernote-lite.css');
mkdirSync('public/assets/font', {recursive:true});
for (const extension of ['eot','ttf','woff','woff2']) {
    const file = 'font/summernote.' + extension;
    copyFileSync(summernote + '/' + file, 'public/assets/' + file);
}

const packages = [['jquery','LICENSE.txt'],['summernote','LICENSE'],['dompurify','LICENSE']];
const notices = packages.map(([name, file]) => {
    const path = 'node_modules/' + name;
    const {version} = JSON.parse(readFileSync(path + '/package.json', 'utf8'));
    return name + '@' + version + '\n\n' + readFileSync(path + '/' + file, 'utf8').trim();
});
writeFileSync('frontend/NOTE-EDITOR-LICENSES.txt', notices.join('\n\n') + '\n');
