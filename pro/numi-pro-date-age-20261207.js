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
  window.numiDateFields=Object.freeze({isAdult:isAdult,isChild:isChild});
})();
