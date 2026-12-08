import fs from 'node:fs';
const requirements=JSON.parse(fs.readFileSync('docs/requirements.json','utf8'));
const assessment=JSON.parse(fs.readFileSync('docs/final-review-assessment.json','utf8'));
const markdown=fs.readFileSync('docs/FINAL_REVIEW.md','utf8');
const expected=new Set(requirements.map(r=>r.id));
const seen=new Set();
const states=new Set(['local','procedure','context','deferred','design','optional','changed']);
for(const entry of assessment.entries){
 if(!expected.has(entry.id)||seen.has(entry.id)||!states.has(entry.status))throw Error('Invalid review ID/status: '+entry.id);
 seen.add(entry.id);
 if(!entry.verification||!entry.limitation)throw Error('Missing evidence/limitation: '+entry.id);
 for(const path of entry.files.split(';').map(x=>x.trim()))if(!fs.existsSync(path))throw Error('Missing evidence path: '+path);
}
const tableIds=[...markdown.matchAll(/^\| (REQ-\d{2}-\d{3}) \|/gm)].map(m=>m[1]);
if(seen.size!==expected.size||tableIds.length!==expected.size||new Set(tableIds).size!==expected.size||tableIds.some(id=>!expected.has(id)))throw Error('Incomplete review coverage.');
if(markdown.includes('detail individuálně neuzavřen'))throw Error('Old placeholder remains.');
console.log(`Checked ${seen.size} unique requirement assessments and Markdown rows; evidence paths exist. This validates traceability, not feature correctness.`);
