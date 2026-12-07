import assert from "node:assert/strict";
import fs from "node:fs";
import vm from "node:vm";
import {execFileSync} from "node:child_process";
const source=fs.readFileSync("pro/pro.js","utf8");
const start=source.indexOf("const POSITION_RECENT=");
const end=source.indexOf("function appendPositionReading",start);
assert(start>=0&&end>start);
const sandbox={};vm.createContext(sandbox);
vm.runInContext(source.slice(start,end)+"\nObject.assign(globalThis,{selectPositionReading,positionIsHeading,POSITION_RECENT,POSITION_PINS,POSITION_ROLES});",sandbox);
const read=p=>JSON.parse(fs.readFileSync(p,"utf8").replace(/^\uFEFF/,""));
const refs={"10":"21450945744cfb9f1749c3e064b135a7c5e7e430","12":"b078fab1293d90410e34c0f8ad96f956ebc7e59a","16":"e6c18acdab2ab109eeceeb7893c75f475e82e3cd","17":"b078fab1293d90410e34c0f8ad96f956ebc7e59a","18":"b078fab1293d90410e34c0f8ad96f956ebc7e59a","19":"21450945744cfb9f1749c3e064b135a7c5e7e430","21":"b078fab1293d90410e34c0f8ad96f956ebc7e59a"};
const zones=read("pro/zones.json").zones;
let count=0,expanded=0;
for(let n=1;n<=22;n++){
 const path="knowledge/full-report/sections/energy-"+n+".json",bank=read(path);
 const old=refs[n]?JSON.parse(execFileSync("git",["show",refs[n]+":"+path],{encoding:"utf8"}).replace(/^\uFEFF/,"")):null;
 assert.equal(Object.keys(bank.sections).length,14);
 for(const z of zones)for(const point of z.points){
 const key=z.reading.authored?.[point];if(!key||!z.reading.depth?.[point])continue;
 const rel=z.points.filter(p=>z.reading.authored?.[p]===key),title=z.reading.roles[point].title;
 const ctx={title,variant:rel.indexOf(point),relatedTitles:rel.map(p=>z.reading.roles[p].title)};
 assert(sandbox.POSITION_ROLES[title],title);
 const sec=bank.sections[key],picked=sandbox.selectPositionReading(sec,key,ctx,n);
 assert(picked.length>=1&&picked.length<=3,n+" "+title);
 assert(picked.every(c=>sec.paragraphs.includes(c.text)&&!sandbox.positionIsHeading(c.text)));
 assert.equal(new Set(picked.map(c=>c.text)).size,picked.length);
 if(old){assert(picked.some(c=>!old.sections[key].paragraphs.includes(c.text)),n+" "+title+" old only");expanded++}
 for(const id of sandbox.POSITION_PINS[n]?.[key]||[])assert(picked.some(c=>c.sourceIndex===id),n+" "+title+" missing priority");
 if(n===10&&title==="Где энергия уходит незаметно")assert(picked.some(c=>c.sourceIndex===0));
 count++;
 }
}
assert.equal(count,1232);
assert.equal(expanded,392);
console.log("PREVIEW_TEST_OK",count,"positions;",expanded,"expanded positions include updated text");
