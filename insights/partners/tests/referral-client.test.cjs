const test=require('node:test');
const assert=require('node:assert/strict');
const vm=require('node:vm');
const fs=require('node:fs');
const src=fs.readFileSync(require('node:path').join(__dirname,'../referral-client.js'),'utf8');
async function run(path,{ok=true,recorded=true,cookie=true}={}){
  const calls=[],updates=[];
  const location=new URL('https://example.test'+path);
  const document={cookie:'',addEventListener(){}};
  const fetch=async (url,options)=>{
    calls.push(JSON.parse(options.body));
    if(cookie&&ok&&recorded)document.cookie='numi_partner_hint=1';
    return {ok,json:async()=>({recorded})};
  };
  vm.runInNewContext(src,{window:{},document,location,URL,URLSearchParams,fetch,history:{state:null,replaceState:(state,title,url)=>updates.push(url)}});
  await new Promise(resolve=>setImmediate(resolve));
  return {calls,updates};
}
test('numeric link sends only its identifier and preserves other URL parts',async()=>{
  assert.deepEqual(await run('/?id=728491&keep=1#x'),{calls:[{id:'728491'}],updates:['/?keep=1#x']});
});
test('legacy link preserved and accepted',async()=>{
  assert.deepEqual(await run('/?ref=anna'),{calls:[{code:'anna'}],updates:['/']});
});
test('failed or unconfirmed attribution never removes URL parameter',async()=>{
  for(const opts of [{ok:false},{recorded:false},{cookie:false}]){
    const r=await run('/?id=728491',opts);assert.deepEqual(r.updates,[]);
  }
});
test('friend invite and unrelated ids are not consumed',async()=>{
  assert.deepEqual(await run('/?ref=abcdef012345abcdef012345'),{calls:[],updates:[]});
  assert.deepEqual(await run('/?id=123'),{calls:[],updates:[]});
});