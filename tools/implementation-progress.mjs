import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
const root=path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const source=JSON.parse(fs.readFileSync(path.join(root,'docs/implementation-assessment.json'),'utf8'));
const weights={implemented:1,partial:0.5,pending:0},labels={implemented:'Implementováno a lokálně ověřeno',partial:'Částečně',pending:'Chybí / neověřeno'};
const ids=new Set();let done=0,partial=0,pending=0,total=0,points=0;
const groups=source.groups.map(g=>{
 for(const file of g.evidence)if(!fs.existsSync(path.join(root,file)))throw Error('Missing evidence path: '+file);
 let score=0;
 for(const c of g.checks){if(ids.has(c.id)||!(c.status in weights))throw Error('Invalid assessment: '+c.id);ids.add(c.id);score+=weights[c.status];if(c.status==='implemented')done++;else if(c.status==='partial')partial++;else pending++;}
 total+=g.checks.length;points+=score;return {...g,score,percent:Math.round(100*score/g.checks.length)};
});
const percent=100*points/total,rounded=5*Math.round(percent/5);
const lines=[`# Průběžný odhad implementace — ${source.version}`,'',`Posouzeno ${source.assessed_on}. **Přibližně ${rounded} % rozsahu implementováno.** Výpočet normalizované matice: ${percent.toFixed(1)} % (${points}/${total} bodů).`, '',source.method,'',`Kontroly: ${done} implementovaných, ${partial} částečných, ${pending} otevřených. Každá kontrola má stejnou váhu; nejde o odhad hodin ani ceny zbývající práce. Částečné položky mají půl bodu. ${source.status_note||'Zbývající omezení jsou uvedená u jednotlivých kontrol.'} Číslo nemá přesnost na jednotky procent, proto uživateli uvádíme zaokrouhlení na 5 procentních bodů.`, '', 'Matice je ručně posouzená podle kódu a dosavadních testů; existence souboru sama není důkaz splnění. Skript pouze ověřuje cesty/ID a reprodukuje výpočet. Původní REQ nadále sleduje FINAL_REVIEW.md. Budoucí změna vyžaduje ruční aktualizaci stavů/důkazů, nikoli odvození procenta z počtu testů nebo verzí.', '', '| Oblast | Kontrol | Body | Odhad |','|---|---:|---:|---:|',...groups.map(g=>`| ${g.name} | ${g.checks.length} | ${g.score} | ${g.percent} % |`),''];
for(const g of groups){lines.push('## '+g.name,'','Vazba na původní sekce: '+g.requirement_sections.map(s=>'REQ-'+s+'-*').join(', ')+'. Důkazy: '+g.evidence.map(p=>'`'+p+'`').join(', ')+'.','','| ID | Kontrola | Stav | Co zbývá |','|---|---|---|---|');for(const c of g.checks)lines.push(`| ${c.id} | ${c.title} | ${labels[c.status]} | ${c.gap||'—'} |`);lines.push('');}
fs.writeFileSync(path.join(root,'docs/IMPLEMENTATION_STATUS.md'),lines.join('\n')+'\n');
console.log(JSON.stringify({total,implemented:done,partial,pending,points,calculated_percent:Number(percent.toFixed(1)),reported_approximate_percent:rounded}));
