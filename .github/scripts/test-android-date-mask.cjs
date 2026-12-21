const fs=require("fs"),vm=require("vm"),assert=require("assert");
const handlers={};const document={activeElement:null,addEventListener:(n,f)=>{(handlers[n]??=[]).push(f)},createEvent:()=>({initEvent(n){this.type=n}})};
const context={document,setTimeout:f=>f()};vm.runInNewContext(fs.readFileSync("assets/numi-date-mask-20261206.js","utf8"),context);
const field={tagName:"INPUT",id:"birth-date",type:"text",value:"",getAttribute:n=>n==="data-numi-native-date"?"1":n==="placeholder"?"ДД.ММ.ГГГГ":null,dispatchEvent:e=>{for(const f of handlers[e.type]||[])f({target:field})}};
for(const [raw,expected] of [["09091986","09.09.1986"],["09.09.1986","09.09.1986"],["0909","09.09"],["12/03/1990","12.03.1990"]]){
 field.value=raw;for(const f of handlers.input)f({target:field});assert.equal(field.value,expected);
}
field.value="09091986";for(const f of handlers.keyup)f({target:field,keyCode:56});assert.equal(field.value,"09.09.1986");
console.log("ANDROID_DATE_TESTS_OK");
