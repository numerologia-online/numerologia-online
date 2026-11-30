import test from 'node:test';
import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {webcrypto} from 'node:crypto';
if(!globalThis.crypto)globalThis.crypto=webcrypto;
class Node {
 constructor(tag){this.tag=tag;this.children=[];this.style={};this.listeners={};this.dataset={};this.hidden=false;this.textContent='';this.isConnected=true;}
 append(...nodes){this.children.push(...nodes);}
 replaceChildren(...nodes){this.children=[...nodes];this.textContent='';}
 insertBefore(node,before){this.children.splice(this.children.indexOf(before),0,node);}
 addEventListener(name,fn){this.listeners[name]=fn;}
 setAttribute(){}
 async fire(name){await this.listeners[name]?.call(this,{target:this});}
}
const all=(node,tag)=>node.children.flatMap(n=>n&&typeof n==='object'?[...(n.tag===tag?[n]:[]),...all(n,tag)]:[]);
globalThis.window={addEventListener(){},dispatchEvent(){}};
globalThis.document={createElement:tag=>new Node(tag),createTextNode:text=>({textContent:text,children:[]}),querySelector:()=>null};
globalThis.location={assign(){},origin:'https://example.test'};
const walletSource=await readFile(new URL('../wallet-client.js',import.meta.url),'utf8');
const wallet=await import('data:text/javascript;base64,'+Buffer.from(walletSource).toString('base64'));
for(const [product,price] of [['year_full',49000],['life_full',49000],['compatibility_full',49000],['child_full_v1',49000],['redflag_question',3900],['moment_question',4900]]){
 test(product+': 1 cash ruble and 510 bonus points offer full bonus purchase',async()=>{
  const purchases=[];let delivered=false;
  globalThis.fetch=async(url,init)=>{
   if(url==='/api/numi-owner-access.php')return {ok:false};
   const request=JSON.parse(init.body);let data;
   if(request.action==='wallet_quote')data={ok:true,test:false,ready:true,owned:false,club_active:true,price_kopeks:price,regular_price_kopeks:price*2,bonus_available_kopeks:51000,balance_kopeks:100,kind:product.endsWith('_question')?'question':'report'};
   else if(request.action==='wallet_buy'){purchases.push(request);data={ok:true,test:false,entitlement_id:'test-entitlement',material:{sections:[{title:'Synthetic test answer',paragraphs:['Test']}]}};}
   else throw Error('Unexpected action '+request.action);
   return {ok:true,json:async()=>data};
  };
  const host=new Node('section');
  await wallet.showInlinePurchase({product_code:product},host,()=>{delivered=true;});
  const checkbox=all(host,'input').find(n=>n.type==='checkbox');assert.ok(checkbox,'bonus checkbox present despite cash shortfall');
  assert.equal(purchases.length,0,'quote never purchases');
  checkbox.checked=true;await checkbox.fire('change');
  const buy=all(host,'button').find(n=>n.textContent==='Получить за бонусы');assert.ok(buy);
  await buy.fire('click');
  assert.equal(purchases.length,1);assert.equal(purchases[0].item.use_bonus,true);assert.equal(purchases[0].item.expected_bonus_kopeks,price);assert.equal(purchases[0].expected_price_kopeks,price);assert.equal(delivered,true);
 });
}
test('active Club report button purchases the selected report, not a subscription',async()=>{
 let selected;
 const host=new Node('section');const offer={querySelector:()=>host};
 document.querySelector=()=>offer;
 globalThis.fakeWallet={showInlinePurchase:async item=>{selected=item;},renderInlineMaterial(){},walletRequest:async()=>({club_active:true}),walletMaterial(){},walletOwnerMaterial(){}};
 const source=(await readFile(new URL('../store-entry.js',import.meta.url),'utf8')).replace(/^import .*wallet-client.*;$/m,'const {showInlinePurchase,renderInlineMaterial,walletRequest,walletMaterial,walletOwnerMaterial}=globalThis.fakeWallet;');
 const store=await import('data:text/javascript;base64,'+Buffer.from(source).toString('base64'));
 const item={product_code:'life_full',birth_date:'1986-09-09'};
 await store.openStore(item,'club');assert.deepEqual(selected,item);
});
