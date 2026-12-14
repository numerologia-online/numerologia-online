// Three real Club offers, visible only when the authenticated live API enables them.
const names={day:'Клуб на сутки',month:'Клуб',max:'Клуб Максимум'};
const money=n=>(n/100).toLocaleString('ru-RU')+' ₽';
const expected={day:[100,0,false,'day'],month:[49000,49000,true,'month'],max:[99000,200000,true,'month']};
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
export function renderClubPlans(response,{request,accountId,onPaid}){
  const host=document.getElementById('numi-club-plan-list');if(!host)return;
  host.dataset.initialized='1';
  const legacy=host.parentElement.querySelectorAll('.numi-pricing-plan,.numi-club-bonus-note');
  const enabled=response?.test===false&&accountId&&validPlans(response.club_plans);
  host.hidden=!enabled;host.dataset.enabled=enabled?'1':'0';
  legacy.forEach(n=>{n.hidden=Boolean(enabled);n.style.display=enabled?'none':'';});
  if(!enabled){host.replaceChildren();delete host.dataset.snapshot;return;}
  if(host.dataset.busy==='1')return;
  const fingerprint=JSON.stringify([accountId,response.balance_kopeks,response.club_active,response.subscriptions,response.receipt_email_suggestion]);
  if(host.dataset.snapshot===fingerprint)return;
  host.dataset.snapshot=fingerprint;host.replaceChildren();
  const style=el('style');style.textContent='#numi-club-plan-list{display:grid;gap:12px;margin:12px 0 18px}#numi-club-plan-list[hidden]{display:none}#numi-club-plan-list .ncp-card{border:1px solid #d5dfd4;border-radius:17px;padding:17px;background:#fff;text-align:center;color:#173f30}#numi-club-plan-list .ncp-max{border-color:#b89a58;background:#fffcf3}#numi-club-plan-list .ncp-title{font:650 17px/1.3 system-ui;margin:0 0 6px}#numi-club-plan-list .ncp-price{font:750 36px/1.1 system-ui;margin:0 0 4px}#numi-club-plan-list .ncp-bonus{font:750 20px/1.25 system-ui;color:#205d40;margin:8px 0}#numi-club-plan-list .ncp-trust{display:block;font:750 16px/1.4 system-ui;margin:12px 0;color:#173f30}#numi-club-plan-list p{font:400 14px/1.45 system-ui;margin:8px 0}#numi-club-plan-list .ncp-button{width:100%;border:0;border-radius:11px;min-height:48px;padding:10px;margin:7px 0 0;background:#214b39;color:#fff;font:650 15px/1.3 system-ui}#numi-club-plan-list .ncp-button:disabled{opacity:.55}#numi-club-plan-list .ncp-secondary{background:#edf3ed;color:#173f30}#numi-club-plan-list .ncp-form{display:grid;gap:7px;margin-top:12px;text-align:left}#numi-club-plan-list .ncp-form input[type=email]{width:100%;box-sizing:border-box;min-height:44px;border:1px solid #d5dfd4;border-radius:8px;padding:8px;font:16px system-ui}#numi-club-plan-list .ncp-form label{font:400 13px/1.45 system-ui;display:flex;align-items:flex-start;gap:7px}';
  host.append(style,el('p','Выберите, на какой срок открыть клубные цены. Все три тарифа дают доступ к преимуществам Клуба.'));
  const balance=Number(response.balance_kopeks);
  const autoActive=response.subscriptions?.some(s=>s.product_code==='club_month'&&s.auto_renew===true);
  const active=response.club_active===true;
  for(const id of ['day','month','max']){
    const plan=response.club_plans.find(p=>p.id===id);
    const card=el('article','','ncp-card'+(id==='max'?' ncp-max':''));
    card.append(el('h4',names[id],'ncp-title'),el('div',money(plan.price_kopeks),'ncp-price'),el('p',id==='day'?'на 24 часа':'на месяц'));
    if(id==='day'){
      card.append(el('p','Все преимущества Клуба и клубные цены на 24 часа.'),el('strong','Никаких скрытых платежей и автоподписок','ncp-trust'),el('p','Это настоящая ознакомительная подписка. Мы не сохраняем вашу карту для будущих списаний. Через 24 часа доступ закончится сам. Новый платёж — только по вашему решению.'));
    }else{
      card.append(el('div','+'+(plan.bonus_kopeks/100).toLocaleString('ru-RU')+' ₽ на бонусный счёт','ncp-bonus'),el('p','Бонусами можно оплачивать вопросы и большие разборы. Начисляем при каждой подтверждённой оплате.'));
    }
    const choose=el('button',id==='day'?'Попробовать за 1 ₽':'Подключить за '+money(plan.price_kopeks),'ncp-button');choose.type='button';
    choose.disabled=autoActive||(id==='day'&&active);
    const form=el('div','','ncp-form');form.hidden=true;form.style.display='none';
    const note=el('p');note.setAttribute('role','status');
    if(choose.disabled)note.textContent=autoActive?'Автопродление уже включено. Управление Клубом — ниже.':'Клуб уже активен.';
    choose.addEventListener('click',()=>{
      for(const other of host.querySelectorAll('.ncp-form'))if(other!==form){other.hidden=true;other.style.display='none';}
      form.hidden=!form.hidden;form.style.display=form.hidden?'none':'grid';
    });
    const email=el('input');email.type='email';email.placeholder='Email для чека';email.autocomplete='email';email.maxLength=254;
    email.setAttribute('aria-label','Email для электронного чека');
    email.value=response.receipt_email_suggestion||'';
    const check=el('input');check.type='checkbox';check.checked=plan.recurring;
    const label=el('label');label.append(check,document.createTextNode(' Автопродление '+money(plan.price_kopeks)+' каждый месяц до отмены. Способ оплаты сохраняет ЮKassa. Отключить можно в личном кабинете.'));
    const pay=el('button','','ncp-button');pay.type='button';
    const update=()=>{pay.textContent=check.checked?'Оплатить '+money(plan.price_kopeks)+' с автопродлением':'Разово оплатить '+money(plan.price_kopeks)+' через ЮKassa';};
    check.addEventListener('change',update);update();
    const wallet=el('button','Разово с денежного баланса (без автопродления)','ncp-button ncp-secondary');wallet.type='button';
    const canWallet=Number.isSafeInteger(balance)&&balance>=plan.price_kopeks;
    wallet.disabled=!canWallet;
    const perform=async(mode)=>{
      if(host.dataset.busy==='1')return;
      if(mode==='card'&&(!email.value.trim()||!email.checkValidity())){email.reportValidity();email.focus();return;}
      const renew=mode==='card'&&plan.recurring&&check.checked;
      host.dataset.busy='1';pay.disabled=wallet.disabled=true;note.textContent='Проверяем и оформляем оплату…';
      let k;
      try{
        const session=await request('session');
        if(session.authenticated!==true||String(session.account?.id)!==String(accountId))throw Error('ACCOUNT_CHANGED');
        k=requestKey(accountId,mode,id,renew);
        if(mode==='wallet'){
          const result=await request('wallet_buy',{item:{product_code:'club_month',club_plan:id},request_key:k.value,expected_price_kopeks:plan.price_kopeks});
          if(result.test!==false||!result.entitlement_id)throw Error('PURCHASE_UNCONFIRMED');
        }else{
          const body={product_code:'club_month',club_plan:id,auto_renew_consent:renew,receipt_email:email.value.trim().toLowerCase(),request_key:k.value};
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
      finally{host.dataset.busy='0';pay.disabled=false;wallet.disabled=!canWallet;}
    };
    pay.addEventListener('click',()=>void perform('card'));
    wallet.addEventListener('click',()=>void perform('wallet'));
    form.append(email);if(plan.recurring)form.append(label);form.append(pay,wallet);
    if(!canWallet)form.append(el('p','Для оплаты с баланса недостаточно живых денег. Можно оплатить напрямую через ЮKassa.'));
    form.append(el('p','Подписка оплачивается только живыми деньгами. Бонусы не списываются.'));
    card.append(choose,form,note);host.append(card);
  }
}
