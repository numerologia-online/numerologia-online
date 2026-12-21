const rub=n=>(Number(n)/100).toLocaleString("ru-RU",{maximumFractionDigits:2});
function form(n,one,few,many){return n%100>=11&&n%100<=14?many:n%10===1?one:n%10>=2&&n%10<=4?few:many;}
export function bonusTime(seconds){
  const n=Math.max(0,Math.ceil(seconds));
  if(n<3600){const m=Math.ceil(n/60);return m+" "+form(m,"минута","минуты","минут");}
  const h=Math.floor(n/3600),d=Math.floor(h/24),r=h%24;
  return (d?d+" "+form(d,"день","дня","дней")+(r?" ":""):"")+(r?r+" "+form(r,"час","часа","часов"):"");
}
function remaining(state,started){return Math.max(0,Number(state.seconds_remaining)-(Date.now()-started)/1000);}
export function renewBonusClub(){
  return import("/club-checkout.js?v=bonus-lifecycle-20261221").then(m=>m.openClubCheckout());
}
function renewButton(){
  const b=document.createElement("button");b.type="button";b.textContent="Продлить подписку";
  b.className="account-primary";b.addEventListener("click",()=>void renewBonusClub());return b;
}
export function renderBonusBalance(host,state){
  host.replaceChildren();if(!state)return;
  host.hidden=false;
  const title=document.createElement("div");title.textContent="Бонусный баланс: "+rub(state.balance_kopeks)+" ₽";host.append(title);
  if(state.active||!state.balance_kopeks)return;
  const started=Date.now(),line=document.createElement("p");
  const update=()=>{line.textContent="До сгорания бонусов: "+bonusTime(remaining(state,started))+". Продлите подписку, чтобы сохранить все накопленные бонусы.";};
  update();host.append(line,renewButton());
  const timer=setInterval(()=>{if(!line.isConnected){clearInterval(timer);return;}update();},15000);
}
export function frozenBonusDialog(state){
  const dialog=document.createElement("dialog");dialog.style.cssText="max-width:min(90vw,420px);border:0;border-radius:16px;padding:22px;color:#18251d";
  const p=document.createElement("p");p.textContent="Бонусы не могут быть списаны, так как срок действия вашей подписки закончился. Продлите подписку, чтобы сохранить накопленные бонусы и снова пользоваться ими.";
  const timerLine=document.createElement("p"),started=Date.now();
  const update=()=>timerLine.textContent="До сгорания бонусов: "+bonusTime(remaining(state,started))+".";
  update();const renew=renewButton();renew.addEventListener("click",()=>dialog.close());
  const close=document.createElement("button");close.type="button";close.textContent="Закрыть";close.addEventListener("click",()=>dialog.close());
  dialog.append(p,timerLine,renew,close);document.body.append(dialog);
  const timer=setInterval(update,15000);
  dialog.addEventListener("close",()=>{clearInterval(timer);dialog.remove();},{once:true});dialog.showModal();
}
