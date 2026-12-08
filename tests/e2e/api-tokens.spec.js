const {test,expect}=require('./fixtures');
const {execFileSync}=require('node:child_process');
test('bearer API writes are owner scoped and revocation immediately removes access',async({request})=>{
 const fixture=JSON.parse(execFileSync('php',['tools/test-api-token-fixture.php'],{encoding:'utf8'}));const headers={Authorization:'Bearer '+fixture.token};
 expect((await request.get('/api/v1/tasks')).status()).toBe(401);const boot=await request.get('/api/v1/bootstrap',{headers});expect(boot.status()).toBe(200);const data=(await boot.json()).data;expect(data.user.id).toBe(fixture.user_id);expect(JSON.stringify(data)).not.toContain(fixture.token);
 const created=await request.post('/api/v1/tasks',{headers,data:{title:'Bearer scoped task',owner_id:1}});expect(created.status()).toBe(201);expect((await created.json()).data.owner_id).toBe(fixture.user_id);const rows=(await (await request.get('/api/v1/tasks',{headers})).json()).data;expect(rows).toHaveLength(1);
 expect((await request.delete('/api/v1/settings/tokens/'+fixture.id,{headers,data:{}})).status()).toBe(200);expect((await request.get('/api/v1/tasks',{headers})).status()).toBe(401);expect((await request.post('/api/v1/tasks',{headers,data:{title:'Must be denied'}})).status()).toBe(401);
});
