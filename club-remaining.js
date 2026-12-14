/* One display-only calculation for every Club tariff. No timers or network calls. */
(function(root){
  "use strict";
  root.numiClubRemaining=function(raw,now=Date.now()){
    if(typeof raw!=="string"||!raw||!Number.isFinite(now))return "";
    const iso=raw.replace(" ","T");
    const end=Date.parse(/(?:Z|[+-]\d{2}:?\d{2})$/i.test(iso)?iso:iso+"Z");
    if(!Number.isFinite(end))return "";
    const ms=end-now;
    if(ms<=0)return "";
    if(ms<60000)return "Осталось меньше 1 мин";
    const total=Math.floor(ms/60000),days=Math.floor(total/1440),hours=Math.floor(total%1440/60),mins=total%60;
    return "Осталось "+[days?days+" дн.":"",days||hours?hours+" ч":"",mins+" мин"].filter(Boolean).join(" ");
  };
})(globalThis);
