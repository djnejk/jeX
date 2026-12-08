import fs from 'node:fs';
import {execFileSync} from 'node:child_process';
const secrets=[];
const staged=process.argv.includes('--staged');
if(fs.existsSync('zadání.txt')){
 const text=fs.readFileSync('zadání.txt','utf8');
 for(const match of text.matchAll(/(?:DB_PASSWORD|SMTP_PASSWORD):\s*"([^"]+)"|WIREPUSHER_ID:\s*(\S+)/g))secrets.push(match[1]||match[2]);
}
if(fs.existsSync('config.php')){
 const text=fs.readFileSync('config.php','utf8');
 for(const match of text.matchAll(/'(?:password|key|id)'\s*=>\s*'([^']{8,})'/g))secrets.push(match[1]);
 // Capture privately, never print configuration values or matching content.
 const config=JSON.parse(execFileSync('php',['-r','echo json_encode(require "config.php",JSON_THROW_ON_ERROR);'],{encoding:'utf8'}));
 for(const [section,keys] of Object.entries({database:['host','username','password'],smtp:['host','username','password','from_email','reply_to'],wirepusher:['id'],owner:['username','email','full_name'],app:['key'],billing:['bank_account','iban','bic']})){
  for(const key of keys){const value=config[section]?.[key];if(typeof value==='string'&&value.length>=8&&!['127.0.0.1','localhost','smtp.example.com','owner@example.com','jex@example.com'].includes(value))secrets.push(value);}
 }
}
const files=execFileSync('git',staged?['diff','--cached','--name-only','--diff-filter=ACMR','-z']:['ls-files','--cached','--others','--exclude-standard','-z'],{encoding:'utf8'}).split('\0').filter(Boolean);
let failures=0;
for(const file of files){
 if(!fs.existsSync(file)||fs.statSync(file).isDirectory())continue;
 if(/^(?:config\.php|zadání\.txt|\.env(?:\..*)?|storage\/(?!\.gitkeep$)|vendor\/|node_modules\/|test-results\/|playwright-report\/)|\.(?:pem|key|p12|pfx|sqlite|dump|bak|log)$/i.test(file)){
  console.error('Private/artifact path included: '+file);failures++;continue;
 }
 const text=staged?execFileSync('git',['show',':'+file],{encoding:'utf8',maxBuffer:20*1024*1024}):fs.readFileSync(file,'utf8');
 if(secrets.some(secret=>secret.length>=8&&text.includes(secret))){console.error('Private value found in versionable file: '+file);failures++;}
 if(/-----BEGIN (?:RSA |OPENSSH |EC )?PRIVATE KEY|gh[pousr]_[A-Za-z0-9]{20,}|github_pat_[A-Za-z0-9_]{20,}|AKIA[A-Z0-9]{16}|sk-(?:proj-)?[A-Za-z0-9_-]{30,}/.test(text)){console.error('Credential pattern found in: '+file);failures++;}
}
if(failures)process.exit(1);
console.log(`Checked ${files.length} ${staged?'staged':'versionable'} files; no supplied/private values, credential patterns or forbidden artifacts found.`);
