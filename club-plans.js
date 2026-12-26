// Three real Club offers, visible only when the authenticated live API enables them.
const names={day:'Ознакомительный тариф',month:'Клуб',max:'Клуб Премиум'};
const money=n=>(n/100).toLocaleString('ru-RU')+' ₽';
const expected={day:[2900,0,false,'day'],month:[49000,49000,true,'month'],max:[99000,200000,true,'month']};
const el=(tag,text,cls)=>{const n=document.createElement(tag);if(text)n.textContent=text;if(cls)n.className=cls;return n;};
const memoryKeys=new Map();
const storage=(key)=>{try{return sessionStorage.getItem(key)||memoryKeys.get(key)||null;}catch(_){return memoryKeys.get(key)||null;}};
const save=(key,value)=>{memoryKeys.set(key,value);try{sessionStorage.setItem(key,value);}catch(_){}};
const clear=key=>{memoryKeys.delete(key);try{sessionStorage.removeItem(key);}catch(_){}};
function requestKey(id,mode,plan,renew){
  const key='numi-club-plan-v1:'+id+':'+mode+':'+plan+':'+Number(renew);
  let value=storage(key);
  if(!/^[a-f0-9-]{36}$/i.test(value||'')){value=crypto.randomUUID();save(key,value);}
  return {key,value};
}
export function validPlans(plans){
  return Array.isArray(plans)&&plans.length===3&&Object.keys(expected).every(id=>{
    const p=plans.find(x=>x?.id===id),v=expected[id];
    return p&&p.price_kopeks===v[0]&&p.bonus_kopeks===v[1]&&p.recurring===v[2]&&p.period===v[3];
  });
}
export function safeUrl(raw){
  const u=new URL(raw);
  if(u.protocol!=='https:'||u.port||u.username||u.password||!['yookassa.ru','yoomoney.ru'].some(h=>u.hostname===h||u.hostname.endsWith('.'+h)))throw Error('UNSAFE_CHECKOUT_URL');
  return u.href;
}
function message(e){
  const m=e?.message;
  if(m==='CLUB_ALREADY_ACTIVE')return 'Клуб уже действует. Купить сутки можно после окончания доступа.';
  if(m==='REAL_SUBSCRIPTION_ALREADY_AUTO_RENEWING')return 'У вас уже включено автопродление. Для смены тарифа сначала отключите его в управлении Клубом.';
  if(m==='REAL_SUBSCRIPTION_PENDING_REVIEW'||m==='REAL_SUBSCRIPTION_RECONCILIATION_REQUIRED')return 'Предыдущий платёж ещё проверяется. Новое списание не создаём.';
  if(m==='REAL_INSUFFICIENT_BALANCE')return 'На денежном балансе недостаточно средств.';
  return 'Не удалось подтвердить оплату. Повторная попытка проверит тот же заказ. '+(/^[A-Z][A-Z0-9_]{2,100}$/.test(m||'')?m:'');
}
export function preferredReceiptEmail(response){
  for(const candidate of [response?.linked_receipt_email,response?.receipt_email_suggestion,response?.saved_receipt_email]){
    if(typeof candidate==='string'){
      const email=candidate.trim();
      if(email.length<=254&&/^[^\s@]+@[^\s@]+$/.test(email))return email;
    }
  }
  return '';
}
export function renderClubPlans(response,{request,accountId,onPaid}){
  const host=document.getElementById('numi-club-plan-list');if(!host)return;
  host.dataset.initialized='1';
  const legacy=host.parentElement.querySelectorAll('.numi-pricing-plan,.numi-club-bonus-note');
  const enabled=response?.test===false&&accountId&&validPlans(response.club_plans);
  host.hidden=!enabled;host.dataset.enabled=enabled?'1':'0';
  legacy.forEach(n=>{n.hidden=Boolean(enabled);n.style.display=enabled?'none':'';});
  if(!enabled){host.replaceChildren();delete host.dataset.snapshot;return;}
  if(host.dataset.busy==='1')return;
  const fingerprint=JSON.stringify([accountId,response.balance_kopeks,response.club_active,response.subscriptions,preferredReceiptEmail(response)]);
  if(host.dataset.snapshot===fingerprint)return;
  host.dataset.snapshot=fingerprint;host.replaceChildren();
  const style=el('style');style.textContent=`
#numi-club-plan-list{display:grid;gap:8px;margin:6px 0 16px;min-width:0}
#numi-club-plan-list[hidden],#numi-club-plan-list [hidden]{display:none!important}
#numi-club-plan-list .ncp-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:5px;width:100%;align-items:stretch}
#numi-club-plan-list .ncp-card{display:flex;flex-direction:column;align-items:center;min-width:0;box-sizing:border-box;border:1px solid #d5dfd4;border-radius:12px;padding:10px 3px 7px;background:#fff;text-align:center;color:#173f30}
#numi-club-plan-list .ncp-max{border:2px solid #d5a12c;padding:9px 2px 6px;background:linear-gradient(165deg,#fff1ad 0%,#ffdf78 58%,#fff5ce 100%);box-shadow:0 2px 8px #ad771b33}
#numi-club-plan-list .ncp-title{display:flex;align-items:center;justify-content:center;min-height:32px;font:700 clamp(10px,2.9vw,15px)/1.15 system-ui;margin:0 0 4px;overflow-wrap:anywhere}
#numi-club-plan-list .ncp-price{font:800 clamp(18px,5.9vw,32px)/1.1 system-ui;margin:0;white-space:nowrap;letter-spacing:-.045em}
#numi-club-plan-list .ncp-period{font:400 11px/1.2 system-ui;margin:4px 0 8px}
#numi-club-plan-list .ncp-benefit{display:flex;flex-direction:column;justify-content:center;min-height:65px;align-items:center;width:100%;margin:0 0 7px}
#numi-club-plan-list .ncp-bonus{font:800 clamp(16px,4.7vw,25px)/1.05 system-ui;color:#205d40;white-space:nowrap;letter-spacing:-.035em}
#numi-club-plan-list .ncp-small{font:500 10px/1.2 system-ui;display:block;margin-top:3px}
#numi-club-plan-list .ncp-credit-label{margin:0 0 3px}
#numi-club-plan-list .ncp-max .ncp-benefit{min-height:65px}
#numi-club-plan-list .ncp-day-copy{font:650 10px/1.25 system-ui}
#numi-club-plan-list .ncp-button{width:100%;box-sizing:border-box;border:0;border-radius:8px;min-height:44px;padding:6px 2px;margin:0;background:#214b39;color:#fff;font:650 clamp(10px,2.8vw,14px)/1.2 system-ui;white-space:normal;overflow-wrap:anywhere}
#numi-club-plan-list .ncp-max .ncp-price{font-size:clamp(20px,6.6vw,35px);font-weight:900;color:#173f30;letter-spacing:-.055em}
#numi-club-plan-list .ncp-max .ncp-benefit{background:#c70b20;color:#fff;border-radius:8px;box-sizing:border-box;padding:5px 1px;min-height:65px}
#numi-club-plan-list .ncp-max .ncp-bonus{color:#fff;font-size:clamp(19px,5.8vw,30px);font-weight:900;letter-spacing:-.055em}
#numi-club-plan-list .ncp-max .ncp-small{color:#fff;font-weight:650;line-height:1.15}
#numi-club-plan-list .ncp-card .ncp-button{margin-top:auto}
#numi-club-plan-list .ncp-button:disabled{opacity:.55}
#numi-club-plan-list .ncp-button[aria-expanded=true]{outline:2px solid #b89a58;outline-offset:1px}
#numi-club-plan-list .ncp-secondary{background:#edf3ed;color:#173f30}
#numi-club-plan-list .ncp-experiment{color:#c70b20;text-align:center;margin:0;position:relative;padding:16px 3px 1px;font:650 12px/1.3 system-ui}
#numi-club-plan-list .ncp-arrow{position:absolute;right:13%;top:-4px;width:28px;height:24px;overflow:visible}
#numi-club-plan-list .ncp-experiment strong{display:block;color:#c70b20;font:800 15px/1.2 system-ui;margin-bottom:3px}
#numi-club-plan-list .ncp-intro{font:500 13px/1.3 system-ui;margin:0 0 2px}
#numi-club-plan-list .ncp-trust{font:400 12px/1.35 system-ui;color:#173f30;margin:2px 0}
#numi-club-plan-list .ncp-trust strong{font-weight:750}
#numi-club-plan-list .ncp-form{display:grid;gap:8px;margin-top:4px;text-align:left;background:#fff;border:1px solid #d5dfd4;border-radius:12px;padding:12px;min-width:0}
#numi-club-plan-list .ncp-form .ncp-button{font-size:14px;padding:10px}
#numi-club-plan-list .ncp-form p,#numi-club-plan-list .ncp-status{font:400 13px/1.4 system-ui;margin:2px 0}
#numi-club-plan-list .ncp-form input[type=email]{width:100%;box-sizing:border-box;min-height:44px;border:1px solid #d5dfd4;border-radius:8px;padding:8px;font:16px system-ui}
#numi-club-plan-list .ncp-form label.ncp-renewal{font:400 12px/1.35 system-ui;color:#52675d;display:flex;align-items:flex-start;gap:6px;padding:3px 0;margin:0;cursor:pointer}
#numi-club-plan-list .ncp-renewal input[type=checkbox]{appearance:auto;-webkit-appearance:checkbox;accent-color:#527264;flex:none;width:15px;height:15px;min-width:15px;margin:2px 0 0;padding:0}
#numi-club-plan-list .ncp-form p.ncp-payment-note{font:400 12px/1.4 system-ui;color:#52675d;margin:1px 0}
#numi-club-plan-list .ncp-status:empty{display:none}
@media(min-width:500px){#numi-club-plan-list .ncp-grid{gap:9px}#numi-club-plan-list .ncp-card{padding:12px 7px}#numi-club-plan-list .ncp-small,#numi-club-plan-list .ncp-day-copy{font-size:12px}}
`;
  const grid=el('div','','ncp-grid');
  const warning=el('div','','ncp-experiment');
  const arrow=document.createElementNS('http://www.w3.org/2000/svg','svg');
  arrow.setAttribute('viewBox','0 0 28 24');arrow.setAttribute('class','ncp-arrow');arrow.setAttribute('aria-hidden','true');
  const stroke=document.createElementNS('http://www.w3.org/2000/svg','path');
  stroke.setAttribute('d','M4 22 Q19 21 17 2 M10 9 L17 2 L24 9');stroke.setAttribute('stroke','currentColor');stroke.setAttribute('stroke-width','2.5');stroke.setAttribute('fill','none');stroke.setAttribute('stroke-linecap','round');stroke.setAttribute('stroke-linejoin','round');arrow.append(stroke);
  warning.append(arrow,el('strong','Экспериментальный тариф'),el('span','Предложение временное и может завершиться в любой момент. Условия сохранения бонусов указаны ниже.'));
  const trust=el('p','','ncp-trust');trust.append(el('strong','1 бонус = 1 ₽. '),document.createTextNode('Бонусами можно оплатить до 100% стоимости вопросов и разборов на сайте. Подписку бонусами оплатить нельзя. Бонусы доступны при активном тарифе. На тарифе за 29 ₽ можно потратить до 100 бонусов за его 24 часа; новые бонусы он не начисляет. После окончания подписки есть 72 часа на продление, затем бонусы сгорают.'));
  const forms=el('div');
  host.append(style,grid,warning,trust,forms);
  const balance=Number(response.balance_kopeks);
  const currentClub=response.subscriptions?.find(s=>s.product_code==='club_month'&&s.active===true);
  const autoActive=currentClub?.auto_renew===true;
  const active=response.club_active===true;
  for(const id of ['day','month','max']){
    const plan=response.club_plans.find(p=>p.id===id);
    const card=el('article','','ncp-card'+(id==='max'?' ncp-max':''));
    card.append(el('h4',names[id],'ncp-title'),el('div',money(plan.price_kopeks),'ncp-price'),el('p',id==='day'?'24 часа':'1 месяц','ncp-period'));
    const benefit=el('div','','ncp-benefit');
    if(id==='day')benefit.append(el('span','Без автопродления и скрытых списаний','ncp-day-copy'));
    else benefit.append(el('span','Начислим','ncp-small ncp-credit-label'),el('div',money(plan.bonus_kopeks),'ncp-bonus'),el('span','на бонусный счёт','ncp-small'));
    card.append(benefit);
    const choose=el('button',active?(currentClub?.price_kopeks===plan.price_kopeks?'Обновить':'Перейти'):id==='day'?'Попробовать':id==='month'?'Подключить':'Выбрать','ncp-button');choose.type='button';choose.setAttribute('aria-expanded','false');
    choose.disabled=false;
    const form=el('div','','ncp-form');form.hidden=true;form.style.display='none';
    const note=el('p','','ncp-status');note.setAttribute('role','status');
    
    choose.addEventListener('click',()=>{
      if(host.dataset.busy==='1')return;
      const opening=form.hidden;
      for(const other of forms.querySelectorAll('.ncp-form')){other.hidden=true;other.style.display='none';}
      for(const button of grid.querySelectorAll('.ncp-button'))button.setAttribute('aria-expanded','false');
      form.hidden=!opening;form.style.display=opening?'grid':'none';choose.setAttribute('aria-expanded',String(opening));
      if(opening)form.scrollIntoView({block:'nearest',behavior:'smooth'});
    });
    const email=el('input');email.type='email';email.placeholder='Email для чека';email.autocomplete='email';email.maxLength=254;
    email.setAttribute('aria-label','Email для электронного чека');
    email.value=preferredReceiptEmail(response);
    const check=el('input');check.type='checkbox';check.checked=plan.recurring;
    const label=el('label','','ncp-renewal');label.append(check,document.createTextNode('Автопродление: '+money(plan.price_kopeks)+' в месяц до отмены. Карту сохраняет ЮKassa. Отключить можно в кабинете.'));
    const pay=el('button','','ncp-button');pay.type='button';
    const yoo=el('button','Оплатить через ЮMoney','ncp-button ncp-secondary');yoo.type='button';
    const update=()=>{pay.textContent='Оплатить картой '+money(plan.price_kopeks);};
    check.addEventListener('change',update);update();
    const wallet=el('button','Оплатить с баланса','ncp-button ncp-secondary');wallet.type='button';
    const canWallet=Number.isSafeInteger(balance)&&balance>=plan.price_kopeks;
    wallet.disabled=false;
    const perform=async(mode)=>{
      if(host.dataset.busy==='1')return;
      if((mode==='card'||mode==='yoo_money')&&(!email.value.trim()||!email.checkValidity())){email.reportValidity();email.focus();return;}
      const renew=mode==='card'&&plan.recurring&&check.checked;
      host.dataset.busy='1';pay.disabled=wallet.disabled=yoo.disabled=true;note.textContent='Проверяем и оформляем оплату…';
      let k;
      try{
        const session=await request('session');
        if(session.authenticated!==true||String(session.account?.id)!==String(accountId))throw Error('ACCOUNT_CHANGED');
        k=requestKey(accountId,mode,id,renew);
        if(mode==='wallet'){
          const result=await request('wallet_buy',{item:{product_code:'club_month',club_plan:id},request_key:k.value,expected_price_kopeks:plan.price_kopeks});
          if(result.test!==false||!result.entitlement_id)throw Error('PURCHASE_UNCONFIRMED');
        }else{
          const body={product_code:'club_month',club_plan:id,auto_renew_consent:renew,receipt_email:email.value.trim().toLowerCase(),request_key:k.value,payment_method:mode==='yoo_money'?'yoo_money':'bank_card'};
          let result;
          try{result=await request('subscription_checkout',body);}
          catch(e){
            if(e?.message!=='REAL_SUBSCRIPTION_ORDER_CANCELED')throw e;
            clear(k.key);k=requestKey(accountId,mode,id,renew);
            result=await request('subscription_checkout',{...body,request_key:k.value});
          }
          if(result.test!==false||!/^[a-f0-9-]{36}$/i.test(result.checkout_id||''))throw Error('PURCHASE_UNCONFIRMED');
          if(result.confirmation_url){location.assign(safeUrl(result.confirmation_url));return;}
          const verified=await request('subscription_status',{checkout_id:result.checkout_id});
          if(verified.status!=='paid')throw Error('REAL_SUBSCRIPTION_PENDING_REVIEW');
        }
        clear(k.key);note.textContent='Оплата подтверждена. Клуб подключён.';
        delete host.dataset.snapshot;host.dataset.busy='0';await onPaid?.();
      }catch(e){note.textContent=message(e);}
      finally{host.dataset.busy='0';pay.disabled=yoo.disabled=false;wallet.disabled=false;}
    };
    pay.addEventListener('click',()=>void perform('card'));
    yoo.addEventListener('click',()=>void perform('yoo_money'));
    wallet.addEventListener('click',()=>{
      if(!canWallet){window.alert('Подписку нельзя оплатить бонусными баллами. Для оплаты нужен денежный баланс, карта или ЮMoney.');return;}
      void perform('wallet');
    });
    form.append(el('strong',names[id]+' · '+money(plan.price_kopeks)));
    if(active)form.append(el('p','После оплаты начнётся новый срок выбранного тарифа. Оставшиеся дни прежнего не переносятся. Денежный баланс сохраняется. Бонусы доступны только при тарифе 490 или 990 ₽.','ncp-payment-note'));
    form.append(email,pay,yoo);
    if(plan.recurring){form.append(label,el('p','ЮMoney: разовая оплата без автопродления.','ncp-payment-note'));}
    form.append(wallet);
    form.append(el('p',(canWallet?'Оплата с баланса разовая. '+(autoActive?'После успешной оплаты прежнее автопродление отключится. ':''):'На денежном балансе недостаточно средств. ')+'Бонусы не используются для оплаты подписки.','ncp-payment-note'));
    form.append(note);card.append(choose);grid.append(card);forms.append(form);
  }
  if(autoActive)host.append(el('p','Автопродление уже включено. Управление Клубом — ниже.','ncp-status'));
}
