/* Shared date input support, including older Android WebViews. */
(function () {
  "use strict";
  function key(b) { return b.year*10000+b.month*100+b.day; }
  function todayParts(now) {
    var parts = {}, values = new Intl.DateTimeFormat("en-CA", {
      timeZone:"Europe/Moscow",year:"numeric",month:"2-digit",day:"2-digit"
    }).formatToParts(now === undefined ? new Date() : now);
    for (var i=0;i<values.length;i++) parts[values[i].type]=values[i].value;
    return {year:Number(parts.year),month:Number(parts.month),day:Number(parts.day)};
  }
  function valid(b) {
    if (!b || ![b.year,b.month,b.day].every(Number.isInteger) || b.year<1900 || b.year>2099) return false;
    var d=new Date(Date.UTC(b.year,b.month-1,b.day));
    return d.getUTCFullYear()===b.year&&d.getUTCMonth()+1===b.month&&d.getUTCDate()===b.day;
  }
  function isAdult(b,now) {
    if(!valid(b))return false;
    var t=todayParts(now);
    return key(b)<=key({year:t.year-18,month:t.month,day:t.day});
  }
  function isChild(b,now) {
    return valid(b)&&key(b)<=key(todayParts(now))&&!isAdult(b,now);
  }
  function digits(s) { return String(s).replace(/\D/g,""); }
  function format(s) {
    var v=digits(s).slice(0,8);
    return v.slice(0,2)+(v.length>2?"."+v.slice(2,4):"")+(v.length>4?"."+v.slice(4):"");
  }
  function position(s,n,atEnd) {
    if(atEnd)return s.length;
    if(n<=0)return 0;
    var seen=0;
    for(var i=0;i<s.length;i++){
      if(/\d/.test(s.charAt(i))&&++seen===n){
        var p=i+1;
        if(s.charAt(p)===".")p++;
        return p;
      }
    }
    return s.length;
  }
  function field(t) {
    return t&&t.tagName==="INPUT"&&!(t.id==="birth-date"&&t.getAttribute("data-numi-native-date")==="1")&&(t.type==="text"||t.type==="tel")&&
      (String(t.placeholder||"").toUpperCase()==="ДД.ММ.ГГГГ"||t.autocomplete==="bday");
  }
  var pending=typeof WeakMap==="function"?new WeakMap():null;
  function setToken(el,token) {if(pending)pending.set(el,token);else el.__numiDateToken=token;}
  function getToken(el) {return pending?pending.get(el):el.__numiDateToken;}
  function restore(el,a,b,direction) {try{el.setSelectionRange(a,b,direction);}catch(_){}}
  function normalize(event) {
    var el=event.target;
    if(!field(el)||event.isComposing)return;
    var raw=el.value,start=el.selectionStart,end=el.selectionEnd;
    var expected=digits(raw).slice(0,8),formatted=format(raw),token={};
    var a=digits(raw.slice(0,start==null?raw.length:start)).length;
    var b=digits(raw.slice(0,end==null?raw.length:end)).length;
    var direction=el.selectionDirection||"none";
    setToken(el,token);
    if(raw!==formatted){
      el.value=formatted;
      if(start!=null)restore(el,position(formatted,a,start===raw.length),position(formatted,b,end===raw.length),direction);
    }
    if(start==null)return;
    var frame=window.requestAnimationFrame||function(fn){return window.setTimeout(fn,0);};
    frame(function(){
      if(getToken(el)!==token||document.activeElement!==el||digits(el.value)!==expected)return;
      restore(el,position(el.value,a,start===raw.length),position(el.value,b,end===raw.length),direction);
    });
  }
  document.addEventListener("input",normalize,true);
  document.addEventListener("change",normalize,true);
  document.addEventListener("compositionend",normalize,true);
  function emitInput(el) {
    var ev=document.createEvent("Event");
    ev.initEvent("input",true,false);el.dispatchEvent(ev);
  }
  // Keep the existing overwrite behavior, and avoid getting stuck on separators.
  document.addEventListener("beforeinput",function(event){
    var el=event.target;
    if(!field(el)||!event.cancelable||event.isComposing||el.selectionStart!==el.selectionEnd)return;
    var p=el.selectionStart;
    if(p===null)return;
    if(event.inputType==="deleteContentBackward"&&p>1&&el.value.charAt(p-1)==="."){
      event.preventDefault();
      el.value=el.value.slice(0,p-2)+el.value.slice(p);
      restore(el,p-2,p-2,"none");emitInput(el);return;
    }
    if(event.inputType!=="insertText"||!/^\d$/.test(event.data||"")||
       !/^\d{2}\.\d{2}\.\d{4}$/.test(el.value)||p>=el.value.length)return;
    if(el.value.charAt(p)===".")p++;
    if(p>=el.value.length)return;
    event.preventDefault();
    el.value=el.value.slice(0,p)+event.data+el.value.slice(p+1);
    var next=p+1;if(el.value.charAt(next)===".")next++;
    restore(el,next,next,"none");emitInput(el);
  },true);
  window.numiDateFields=Object.freeze({isAdult:isAdult,isChild:isChild});
})();
