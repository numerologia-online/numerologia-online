/* Read-only Club gift counter. The server alone determines eligibility. */
(function(){
  "use strict";
  var box=document.getElementById("moment-club-gift-status");
  if(!box)return;
  var msg=document.getElementById("moment-club-gift-text");
  var retry=document.getElementById("moment-club-gift-retry");
  var serial=0,active=false;
  var offer="При первом оплаченном вступлении в Клуб — 5 вопросов в подарок.";
  function render(text,canRetry){msg.textContent=text;retry.hidden=!canRetry;}
  function refresh(){
    if(active)return;
    active=true;
    var request=++serial;
    var xhr=new XMLHttpRequest();
    function finish(failed){
      if(request!==serial)return;
      active=false;
      if(failed){render("Не удалось проверить остаток подарочных вопросов.",true);return;}
      var d;try{d=JSON.parse(xhr.responseText);}catch(e){render("Не удалось проверить остаток подарочных вопросов.",true);return;}
      if(d.error==="LOGIN_REQUIRED"){render(offer,false);return;}
      if(xhr.status!==200||d.ok!==true){render("Не удалось проверить остаток подарочных вопросов.",true);return;}
      if(d.test===true||d.club_gift_owner_preview===true){render(offer,false);return;}
      var count=d.club_gift_remaining;
      var limit=d.club_gift_limit===10?10:5;
      if(typeof count!=="number"||count<0||count>limit||Math.floor(count)!==count){render("Не удалось проверить остаток подарочных вопросов.",true);return;}
      if(count>0)render("Твои бесплатные вопросы: "+count+" из "+limit+". Выбирай любой доступный вопрос.",false);
      else if(d.club_active===true)render("Бесплатных вопросов осталось: 0 из "+limit+". Цена по Клубу 49 ₽.",false);
      else render(offer,false);
    }
    try{
      xhr.open("POST","/api/numi-account.php",true);
      xhr.timeout=15000;
      xhr.setRequestHeader("Content-Type","application/json");
      xhr.onload=function(){finish(false);};
      xhr.onerror=xhr.ontimeout=function(){finish(true);};
      xhr.send(JSON.stringify({action:"wallet_quote",item:{product_code:"club_month"}}));
    }catch(e){finish(true);}
  }
  retry.addEventListener("click",refresh);
  function invalidate(){serial++;active=false;refresh();}
  window.addEventListener("numi:wallet-updated",invalidate);
  window.addEventListener("numi:account-session-changed",invalidate);
  window.addEventListener("numi:club-activated",invalidate);
  window.addEventListener("pageshow",function(event){if(event.persisted)invalidate();});
  document.addEventListener("visibilitychange",function(){if(!document.hidden)invalidate();});
  refresh();
})();
