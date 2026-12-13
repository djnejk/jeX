import {build} from 'esbuild';
import {existsSync, readFileSync, readdirSync, writeFileSync} from 'node:fs';
import {dirname, join} from 'node:path';

const result = await build({
    entryPoints: ['frontend/note-editor.js'],
    outfile: 'public/assets/note-editor.js',
    bundle: true,
    minify: true,
    format: 'iife',
    globalName: 'JexNoteEditor',
    target: 'es2022',
    metafile: true,
});

const licenses = new Map();
for (const input of Object.keys(result.metafile.inputs)) {
    if (!input.startsWith('node_modules/')) continue;
    let dir = dirname(input);
    while (dir !== '.') {
        const manifest = join(dir, 'package.json');
        if (existsSync(manifest)) {
            const {name, version} = JSON.parse(readFileSync(manifest, 'utf8'));
            if (name && version) {
                const label = name + '@' + version;
                if (!licenses.has(label)) {
                    const license = readdirSync(dir).find(file => /^(license|licence)(\.[a-z]+)?$/i.test(file));
                    if (!license) throw new Error('Missing license for ' + label);
                    licenses.set(label, readFileSync(join(dir, license), 'utf8').trim());
                }
                break;
            }
        }
        dir = dirname(dir);
    }
}
const notices = [...licenses].sort(([first], [second]) => first.localeCompare(second));
writeFileSync('frontend/NOTE-EDITOR-LICENSES.txt', notices.map(([label, license]) => label + '\n\n' + license).join('\n\n') + '\n');
