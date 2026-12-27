import {DatabaseSync} from "node:sqlite";
import {spawn} from "node:child_process";
import assert from "node:assert/strict";
import {once} from "node:events";
import {randomUUID} from "node:crypto";
import {unlinkSync} from "node:fs";
const file=randomUUID()+'.sqlite';
const db=new DatabaseSync(file);
if(process.argv[2]){
 db.prepare("attach database ? as old").run(process.argv[2]);
 for(const {sql,tbl_name} of db.prepare("select * from old.sqlite_master where sql is not null and type in ('table','index')").all()){
 if(!'people projects tickets pulls runs cycles git_commits receipts journal agenda digests'.split(' ').includes(tbl_name))continue;
 db.exec(sql);
 if(sql.startsWith('CREATE TABLE'))db.exec('INSERT INTO main.'+tbl_name+' SELECT * FROM old.'+tbl_name);
 }
 db.exec('detach old');
}
db.close();
const child=spawn('./target/debug/pulse',[],{env:{...process.env,PULSE_BIND:'127.0.0.1:18138',DB_DATABASE:file,PULSE_LOCAL_ACCESS:'true',GITHUB_CLIENT_ID:'',GITHUB_CLIENT_SECRET:'',DASHBOARD_DEMO:process.argv[2]?'false':'true'},stdio:['ignore','pipe','inherit']});
try {
 await once(child.stdout,'data');
 let cookie='',csrf='';
 async function go(path,form,status=200){
 const r=await fetch('http://127.0.0.1:18138'+path,{redirect:'manual',headers:{cookie},...(form?{method:'POST',body:new URLSearchParams({_token:csrf,...form})}:{})});
 if(r.headers.has('set-cookie'))cookie=r.headers.get('set-cookie').split(';')[0];
 const body=await r.text();
 assert.equal(r.status,status,path+' '+r.status);
 if(path==='/board')csrf=body.match(/name="_token" value="([^"]+)"/)?.[1];
 return body;
 }
 for(const p of ['/','/board','/sprints','/calendar','/team','/reports','/notifications','/history','/health','/export','/search?q=спринт','/?days=30&tab=errors']) {
 const html=await go(p);assert.ok(html.length>1);if(p==='/'&&process.argv[2])assert.ok(html.includes('pulse-dashboard'));
 }
 assert.ok((await go('/export.pdf')).startsWith('%PDF'));
 await go('/work/cycles',{_token:'bad'},403);
 await go('/work/cycles',{title:'Sprint',starts:'2026-03-03',ends:'2026-03-02'},422);
 await go('/work/cycles',{title:'Sprint',starts:'2026-03-03',ends:'2026-03-12'},303);
 await go('/work/tickets',{title:'<b>Check</b>',stage:'todo',priority:'high'},303);
 const page=await go('/board');
 assert.ok(page.includes('&lt;b&gt;Check'));
 const id=page.match(/id="ticket-(\d+)"/)[1];
 await go('/work/tickets/'+id,{title:'Check',stage:'done',priority:'normal'},303);
 await go('/work/tickets/'+id,{_method:'DELETE'},303);
 await go('/work/agenda',{title:'Demo',kind:'meeting',day:new Date().toISOString().slice(0,10),time:'15:45'},303);
 assert.ok((await go('/calendar')).includes('Demo'));
 await go('/read',{},303);
 await go('/members',{github:'249853300',role:'blocked'},403);
 await go('/repositories',null,403);
 await go('/logout',{},303);
 console.log('HTTP smoke OK');
} finally {child.kill();await once(child,'exit');unlinkSync(file);}
