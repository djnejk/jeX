import {copyFileSync, readFileSync, writeFileSync} from 'node:fs';

const root = 'node_modules/sweetalert2';
for (const extension of ['js', 'css']) {
    copyFileSync(`${root}/dist/sweetalert2.min.${extension}`, `assets/sweetalert2.${extension}`);
}
const license = readFileSync(`${root}/LICENSE`, 'utf8');
writeFileSync('frontend/SWEETALERT2-LICENSE.txt', license.trimEnd() + '\n');
