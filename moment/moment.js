"use strict";
(() => {
  // Preview-only Moment catalog. The separate 100 Yes/No questions retain their own subscription rules.
  // No question is openable or payable while its content is under development.
  const $ = id => document.getElementById(id);
  const grid=$("category-grid"), list=$("question-list"), search=$("question-search"), clear=$("clear-search");
  const resultsTitle=$("results-title"), resultsMsg=$("results-message");
  const showMore=$("show-more"), showAll=$("show-all");
  const catalogStatus=$("moment-catalog-status"), catalogRetry=$("moment-catalog-retry");
  let catalog=null, active=null, visibleCount=25, ownerMode=false, loveSales=false, moneySales=false, money25Sales=false, self25Sales=false, future25Sales=false, home25Sales=false, salesChecked=false;
  const panel=$("questions-panel"), explore=grid.parentElement;
  // The 25 "Любовь и чувства" answers expand inside the catalogue for the verified owner.
  // The public purchase gate and all other questions remain unchanged.
  let openLoveId=null, loveRequestVersion=0;
  const loveAnswers=new Map();
  const pairKey='numi-moment-pair-session-v1';
  const pairWrap=$('moment-pair-dates'), pairSelf=$('moment-pair-self'), pairOther=$('moment-pair-other');
  const pairError=$('moment-pair-error'), pairChange=$('moment-pair-change');
  function validDate(value){
    const match=String(value||'').match(/^(\d{2})\.(\d{2})\.(\d{4})$/);
    if(!match)return false;
    const d=Number(match[1]),m=Number(match[2]),y=Number(match[3]);
    const check=new Date(Date.UTC(y,m-1,d));
    return y>=1900&&y<=2099&&check.getUTCFullYear()===y&&check.getUTCMonth()+1===m&&check.getUTCDate()===d;
  }
  function formatDate(raw){
    const v=String(raw||'').replace(/\D/g,'').slice(0,8);
    return v.slice(0,2)+(v.length>2?'.'+v.slice(2,4):'')+(v.length>4?'.'+v.slice(4):'');
  }
  function readPair(){
    try{const o=JSON.parse(sessionStorage.getItem(pairKey)||'null');return o&&validDate(o.self)&&validDate(o.other)?o:null;}catch{return null;}
  }
  function invalidateLoveAnswers(){
    loveRequestVersion++;
    openLoveId=null;
    loveAnswers.clear();
    if(list)list.querySelectorAll('.moment-inline-item').forEach(item=>{
      item.classList.remove('is-open');
      const card=item.querySelector('.moment-inline-answer');
      const trigger=item.querySelector('.question-entry');
      if(card)card.hidden=true;
      if(trigger)trigger.setAttribute('aria-expanded','false');
    });
  }
  function storePair(){
    if(validDate(pairSelf.value)&&validDate(pairOther.value)){
      try{sessionStorage.setItem(pairKey,JSON.stringify({self:pairSelf.value,other:pairOther.value}));}catch(_){}
      pairError.hidden=true;pairChange.hidden=false;return true;
    }
    pairError.hidden=false;return false;
  }
  const oldPair=readPair();
  if(oldPair){pairSelf.value=oldPair.self;pairOther.value=oldPair.other;pairChange.hidden=false;}
  for(const el of [pairSelf,pairOther]){
    el.addEventListener('input',()=>{
      el.value=formatDate(el.value);
      pairError.hidden=true;
      try{sessionStorage.removeItem(pairKey);}catch(_){}
      pairChange.hidden=true;
      invalidateLoveAnswers();
    });
    el.addEventListener('change',()=>{if(validDate(pairSelf.value)&&validDate(pairOther.value))storePair();});
  }
  pairChange.addEventListener('click',()=>{
    pairSelf.focus();pairSelf.select();pairError.hidden=true;
  });
  function showPairEntry(){
    const applicable=active&&catalog?.questions.some(q=>q.category===active&&q.mode==='partner');
    pairWrap.hidden=!applicable;
  }
  const norm=t=>String(t||"").toLocaleLowerCase("ru-RU").replace(/ё/g,"е").replace(/[^а-яa-z0-9 ]/gi," ").replace(/\s+/g," ").trim();
  const elem=(tag,cls,value)=>{
    const el=document.createElement(tag);
    if(cls)el.className=cls;
    if(value!==undefined)el.textContent=value;
    return el;
  };
  const walletClientUrl='/wallet-client.js?v=repeat-purchase-20261206';
  let menSaleIds=new Set();
  let familySaleIds=new Set();
  let friends25Sales=false;
  let dates25Sales=false,year2027Sales=false;
  let choice25Sales=false;
  let work25Sales=false;
  function updateTopicLabels(){
    for(const group of grid.querySelectorAll('.moment-topic-group')){
      const available=(group.dataset.category==='yesno'&&year2027Sales)||(group.dataset.category==='dates'&&dates25Sales)||(group.dataset.category==='friends'&&friends25Sales)||((group.dataset.category==='love'&&loveSales)||(group.dataset.category==='money'&&moneySales)||(group.dataset.category==='self'&&self25Sales)||(group.dataset.category==='future'&&future25Sales)||(group.dataset.category==='home'&&home25Sales)||(group.dataset.category==='choice'&&choice25Sales)||(group.dataset.category==='work'&&work25Sales))||(group.dataset.category==='men'&&menSaleIds.size>0)||(group.dataset.category==='family'&&familySaleIds.size>0);
      const pending=['love','money','self','future','home','men','family','friends','work','choice','dates'].includes(group.dataset.category)&&!salesChecked;
      const moneyTest=ownerMode&&group.dataset.category==='money';
      group.classList.toggle('is-available',available);
      group.classList.toggle('is-unavailable',!available&&!pending);
      const state=group.querySelector('.category-state');
      const button=group.querySelector('.category');
      if(!state||!button)continue;
      const count=group.querySelector('.category-count');
    const openCount=moneyTest?25:group.dataset.category==='yesno'?(year2027Sales?4:0):group.dataset.category==='money'?(money25Sales?25:moneySales?1:0):group.dataset.category==='men'?menSaleIds.size:group.dataset.category==='family'?familySaleIds.size:available?25:0;
    state.textContent=openCount?'Доступно '+openCount+(openCount===1?' вопрос':' вопросов'):pending?'Проверяем':salesCheckFailed&&['love','money','self','future','home'].includes(group.dataset.category)?'Повторить проверку':'В разработке';
    if(count)count.style.display=openCount?'none':'';
    
      const cat=catalog.categories.find(c=>c.id===group.dataset.category);
      button.setAttribute('aria-label',cat.title+', '+state.textContent);
    }
  }
  function renderCategories(){
    // Keep one panel and its original date inputs when switching topics.
    explore.append(panel);
    grid.replaceChildren();
    catalog.categories.forEach(cat=>{
      if(cat.id==='yesno'&&!ownerMode&&!year2027Sales)return;
      const expanded=active===cat.id;
      const group=elem("div","moment-topic-group"+(expanded?" is-open":""));
      const button=elem("button","category"+(expanded?" active":""));
      button.type="button";
      group.dataset.category=cat.id;
      button.setAttribute("aria-expanded",String(expanded));
      button.setAttribute("aria-label",cat.title+", "+cat.count+" вопросов");
      if(expanded)button.setAttribute("aria-controls",panel.id);
      const meta=elem('span','category-meta');
      meta.append(elem('span','category-count',String(cat.count)),elem('span','category-state'));
      button.append(elem("span","category-icon",cat.icon),elem("strong","category-title",cat.title),meta);
      button.addEventListener("click",()=>selectTopic(expanded?null:cat.id,true));
      group.append(button);
      if(expanded)group.append(panel);
      grid.append(group);
    });
    panel.hidden=!active;
    updateTopicLabels();
  }
  function selectTopic(id,fromClick=false){
    if(id==='yesno'&&!ownerMode&&!year2027Sales)return;
    if(id!==null&&!catalog.categories.some(cat=>cat.id===id))return;
    const previous=active;
    active=id;
    visibleCount=25;
    loveRequestVersion++;
    openLoveId=null;
    renderCategories();
    if(active)renderQuestions();
    if(fromClick){
      const target=Array.from(grid.children).find(group=>group.dataset.category===(id||previous));
      if(target){
        target.firstElementChild.focus({preventScroll:true});
        if(id)target.firstElementChild.scrollIntoView({behavior:"auto",block:"nearest"});
      }
    }
  }
  function filtered(){
    const query=norm(search.value),words=query.split(" ").filter(Boolean);
    return catalog.questions.filter(q=>{
      
      if(active!=="all"&&active!==q.category)return false;
      if(!words.length)return true;
      const c=catalog.categories.find(c=>c.id===q.category);
      const text=norm(q.title+" "+c.title+" "+(c.description||""));
      return words.every(w=>text.includes(w));
    });
  }
  const isoDate=raw=>raw.slice(6,10)+'-'+raw.slice(3,5)+'-'+raw.slice(0,2);
  function localQuestionMoment(){
    const d=new Date(),p=n=>String(n).padStart(2,'0');
    return d.getFullYear()+'-'+p(d.getMonth()+1)+'-'+p(d.getDate())+'T'+p(d.getHours())+':'+p(d.getMinutes());
  }
  const siteLink='https://нумерология-онлайн.рф/moment/';
  const botLink='https://t.me/Numerologiaonline_bot';
  function openTelegramLink(url){
    if(typeof window.Telegram?.WebApp?.openTelegramLink==='function'){
      window.Telegram.WebApp.openTelegramLink(url);
    }else{
      window.location.assign(url);
    }
  }
async function mobileSaveRequest(url,payload,timeoutMs=18000){
  const controller=typeof AbortController==='function'?new AbortController():null;
  let timer;
  try{
    const request=(async()=>{
      const response=await fetch(url,{method:'POST',credentials:'same-origin',cache:'no-store',
        headers:{'Content-Type':'application/json'},body:JSON.stringify(payload),
        ...(controller?{signal:controller.signal}:{})});
      const data=await response.json();
      return {response,data};
    })();
    const deadline=new Promise((_,reject)=>{timer=setTimeout(()=>{
      reject(Error('SAVE_TIMEOUT'));if(controller)controller.abort();
    },timeoutMs);});
    return await Promise.race([request,deadline]);
  }finally{clearTimeout(timer);}
}
  function addMomentAnswerActions(container,q,answer,self,other,entitlement=null){
    const report='✨ 300 вопросов о жизни\nВопрос: '+q.title+'\nВаша дата рождения: '+self+
      (q.mode==='partner'?'\nДата рождения мужчины: ':'\nПериод: ')+other+'\n\n'+answer+
      '\n\n✨ Нумерология онлайн\n🌐 '+siteLink+'\n🤖 '+botLink;
    const controls=elem('div','moment-answer-actions');
    const save=elem('button','moment-answer-action moment-answer-save');
    const saveTitle=elem('strong','moment-save-title','Сохранить в боте Telegram');
    const saveHint=elem('span','moment-save-hint','Чтобы не потерять ответ');
    save.append(saveTitle,saveHint);
    const share=elem('button','moment-answer-action moment-answer-share');
    const envelope=elem('span','moment-share-envelope','💌');
    envelope.setAttribute('aria-hidden','true');
    share.append(envelope,elem('span','','Отправить подружке'));
    save.type=share.type='button';
    const notice=elem('p','moment-answer-action-feedback');
    notice.setAttribute('role','status');notice.setAttribute('aria-live','polite');notice.hidden=true;
    controls.append(save,share,notice);
    container.append(controls);
    save.addEventListener('click',async()=>{
      if(report.length>3800){notice.textContent='Ответ слишком длинный для одного сообщения.';notice.hidden=false;return;}
      save.disabled=true;notice.hidden=false;notice.textContent='Сохраняю в Telegram…';
      try{
        const {response,data}=await mobileSaveRequest(entitlement?'./paid-save.php':'./owner-save.php',
          entitlement?{entitlement_id:entitlement}:{question_id:q.id,text:report});
        if(!response.ok||data?.ok!==true){
          if(data?.error==='LOGIN_REQUIRED'||data?.error==='OWNER_LOGIN_REQUIRED'){
            notice.textContent='Войди в личный кабинет и повтори сохранение.';
          }else if(data?.error==='TELEGRAM_NOT_LINKED'){
            notice.textContent='Привяжи Telegram в личном кабинете или выбери «Отправить».';
          }else if(data?.error==='TELEGRAM_SEND_FAILED'){
            const code=Number(data?.telegram_error_code||0);
            notice.textContent=code===400?'Telegram не нашёл связанный чат (400). Проверь привязку Telegram в личном кабинете.':code===401?'Ошибка подключения бота со стороны сайта (401).':code===403?'Telegram отклонил отправку (403). Проверь, что чат с ботом не заблокирован.':code?`Telegram отклонил отправку (код ${code}).`:'Не удалось связаться с Telegram. Попробуй позже.';
          }else notice.textContent='Не удалось сохранить. Попробуй ещё раз.';
          return;
        }
        notice.textContent='Ответ сохранён в Telegram.';
        saveTitle.textContent='✓ Сохранено в боте Telegram';
        saveHint.textContent='Ответ уже в твоём Telegram';
      }catch(error){notice.textContent=error?.message==='SAVE_TIMEOUT'
        ?'Сервер не подтвердил отправку. Проверь чат с ботом перед повторным нажатием.'
        :'Не удалось сохранить. Проверь соединение и попробуй ещё раз.';}
      finally{save.disabled=false;}
    });
    share.addEventListener("click", async () => {
      await (async function shareAnswerWithFallback(button, title, report, siteUrl, env = globalThis) {
  const { navigator, document, window } = env;
  const parent = button.parentElement;
  const feedback = parent.querySelector('[role="status"]');
  const tell = message => {
    if (feedback) { feedback.textContent = message; feedback.hidden = false; }
  };
  const selectVisibleAnswer = () => {
    try {
      const container = parent.parentElement;
      const target = container.querySelector('.moment-answer-text') || container;
      const selection = window.getSelection();
      const range = document.createRange();
      range.selectNodeContents(target); selection.removeAllRanges(); selection.addRange(range);
      if (typeof document.execCommand === 'function' && document.execCommand('copy')) {
        tell('Ответ скопирован. Открой нужный мессенджер и вставь его в сообщение.');
        return;
      }
    } catch (_) {}
    tell('Зажми текст ответа, выбери «Копировать» и вставь его в нужный мессенджер.');
  };
  if (button.__numiCopyAnswer === report) {
    tell('Копирую ответ…');
    let timer;
    try {
      if (typeof navigator.clipboard?.writeText !== 'function') { selectVisibleAnswer(); return; }
      const copy = navigator.clipboard.writeText(report);
      await Promise.race([copy,new Promise((_,reject)=>{timer=window.setTimeout(()=>reject(Error('COPY_TIMEOUT')),2000);})]);
      tell('Ответ скопирован. Открой нужный мессенджер и вставь его в сообщение.');
    } catch (_) { selectVisibleAnswer(); }
    finally { window.clearTimeout(timer); }
    return;
  }
  const android = /Android/i.test(navigator.userAgent || '');
  let timer;
  try {
    if (typeof navigator.share === 'function') {
      // Invoke on the original tap, before any network request or module load.
      const share = navigator.share({ title, text: report });
      if (!android) { await share; return; }
      const complete = await Promise.race([
        Promise.resolve(share).then(()=>true),
        new Promise(resolve=>{timer=window.setTimeout(()=>resolve(false),2000);})
      ]);
      if (complete) return;
    }
  } catch (error) {
    if (error?.name === 'AbortError' && !android) return;
  } finally { window.clearTimeout(timer); }
  // Reuse the same button and existing feedback line: no extra menu or controls.
  button.__numiCopyAnswer = report;
  button.textContent = '📋 Скопировать ответ';
  tell('Меню отправки не открылось. Нажми «Скопировать ответ» и вставь его в любой мессенджер.');
})(share, q.title, report, siteLink);
    });
  }
  function renderMomentAnswer(container,q,answer,self,other,entitlement=null){
    const text=String(answer||'').trim();
    if(!text)throw Error('EMPTY_MOMENT_ANSWER');
    container.replaceChildren(elem('div','moment-answer-text',text));
    addMomentAnswerActions(container,q,text,self,other,entitlement);
  }
  function closeLovePanels(){
    // Collapsing a long answer above the tapped question changes document height.
    // Preserve the tapped question's viewport position rather than jumping to the old answer's end.
    const focused=document.activeElement;
    const anchor=focused&&list.contains(focused)&&focused.matches?.('.question-entry')?focused:null;
    const before=anchor?.getBoundingClientRect().top;
    list.querySelectorAll('.moment-inline-item').forEach(item=>{
      item.classList.remove('is-open');
      const body=item.querySelector('.moment-inline-answer');
      const trigger=item.querySelector('.question-entry');
      if(body)body.hidden=true;
      if(trigger)trigger.setAttribute('aria-expanded','false');
    });
    if(anchor&&anchor.isConnected&&Number.isFinite(before)){
      const delta=anchor.getBoundingClientRect().top-before;
      if(Math.abs(delta)>1)window.scrollBy({top:delta,behavior:'instant'});
    }
  }
  async function toggleLoveAnswer(q,item,body,trigger,selectedDate=null){
    if(openLoveId===q.id&&!body.hidden){
      closeLovePanels();openLoveId=null;loveRequestVersion++;return;
    }
    if(!storePair()){
      pairWrap.scrollIntoView({behavior:'smooth',block:'center'});
      pairSelf.focus();return;
    }
    closeLovePanels();
    openLoveId=q.id;
    item.classList.add('is-open');
    trigger.setAttribute('aria-expanded','true');
    body.hidden=false;
    body.replaceChildren();
    
    const self=pairSelf.value,other=pairOther.value;
    const moment=selectedDate?selectedDate+'T12:00':localQuestionMoment();
    const key=q.id+'|'+self+'|'+other+'|'+moment.slice(0,10);
    if(!ownerMode){
      const requestId=++loveRequestVersion;
      const slot=elem('div','moment-paid-purchase');
      body.append(slot);
      const itemForSale={product_code:'moment_question',question_id:q.id,birth_date:isoDate(self),other_date:isoDate(other),question_date:moment.slice(0,10)};
      try{
        const {showInlinePurchase}=await import(walletClientUrl);
        if(requestId!==loveRequestVersion||openLoveId!==q.id||!slot.isConnected)return;
        await showInlinePurchase(itemForSale,slot,(material,entitlement)=>{
          if(requestId!==loveRequestVersion||openLoveId!==q.id||!slot.isConnected)return;
          const answer=material.sections.flatMap(s=>s.paragraphs||[]).join('\n\n');
          if(!answer.trim()){slot.replaceChildren(elem('p','moment-answer-error','Ответ сохранён. Открой его в личном кабинете.'));return;}
          renderMomentAnswer(body,q,answer,self,other,entitlement);
        });
      }catch(_){if(requestId===loveRequestVersion&&slot.isConnected)slot.replaceChildren(elem('p','moment-answer-error','Не удалось открыть покупку. Попробуй ещё раз.'));}
      return;
    }
    const cached=loveAnswers.get(key);
    if(cached){
      renderMomentAnswer(body,q,cached,self,other);return;
    }
    const requestId=++loveRequestVersion;
    const feedback=elem('p','moment-answer-loading','Идёт расчёт…');
    feedback.setAttribute('role','status');
    body.append(feedback);
    try{
      const response=await fetch(q.category==='friends'?'./friends-answer.php':'./owner-ai.php',{
        method:'POST',credentials:'same-origin',cache:'no-store',
        headers:{'Content-Type':'application/json','Accept':'application/json'},
        body:JSON.stringify({
          question_id:q.id,birth_date:isoDate(self),other_birth_date:isoDate(other),other_date:isoDate(other),
          moment:moment
        })
      });
      const data=await response.json();
      if(!response.ok||data?.ok!==true||data.question_id!==q.id||
          typeof data.answer!=='string'||!data.answer.trim())throw Error('ANSWER_UNAVAILABLE');
      if(requestId!==loveRequestVersion||openLoveId!==q.id||!body.isConnected||
          pairSelf.value!==self||pairOther.value!==other)return;
      loveAnswers.set(key,data.answer.trim());
      renderMomentAnswer(body,q,data.answer,self,other);
    }catch(_){
      if(requestId!==loveRequestVersion||openLoveId!==q.id||!body.isConnected)return;
      body.replaceChildren();
      const error=elem('p','moment-answer-error','Не удалось получить ответ. Повтори попытку.');
      const retry=elem('button','moment-answer-retry','Попробовать ещё раз');
      retry.type='button';
      retry.addEventListener('click',()=>{openLoveId=null;void toggleLoveAnswer(q,item,body,trigger,selectedDate);});
      body.append(error,retry);
    }
  }
  let moneyForm=null;
  function showMoneyEntry(){
    if(!((active==='yesno'&&(ownerMode||year2027Sales))||(active==='money'&&(ownerMode||moneySales))||(active==='self'&&(ownerMode||self25Sales))||(active==='future'&&(ownerMode||future25Sales))||(active==='home'&&(ownerMode||home25Sales))||(active==='choice'&&(ownerMode||choice25Sales))||(active==='work'&&(ownerMode||work25Sales)))){
      if(moneyForm)moneyForm.wrap.hidden=true;
      return;
    }
    if(!moneyForm){
      const wrap=elem('div','moment-pair-dates moment-money-form');
    function makeDateField(caption,initial=''){
      const input=elem('input','moment-money-date');input.type='text';input.inputMode='numeric';
      input.placeholder='ДД.ММ.ГГГГ';input.maxLength=10;input.autocomplete='off';input.spellcheck=false;
      input.value=initial;
      input.addEventListener('beforeinput',event=>{
        const pos=input.selectionStart;
        if(event.inputType!=='insertText'||!/^\d$/.test(event.data||'')||input.value.length!==10||pos===null||pos!==input.selectionEnd||pos>=10)return;
        let at=pos;if(input.value[at]==='.')at++;
        if(at>=10)return;
        event.preventDefault();
        input.setRangeText(event.data,at,at+1,'end');
        const next=input.value[at+1]==='.'?at+2:at+1;
        input.setSelectionRange(next,next);
        input.dispatchEvent(new Event('input',{bubbles:true}));
      });
      input.addEventListener('input',()=>{
        const raw=input.value,pos=input.selectionStart??raw.length;
        const digits=raw.slice(0,pos).replace(/\D/g,'').length;
        const formatted=formatDate(raw);
        if(raw===formatted)return;
        input.value=formatted;
        let at=0,seen=0;
        while(at<formatted.length&&seen<digits){if(/\d/.test(formatted[at]))seen++;at++;}
        if(formatted[at]==='.')at++;
        input.setSelectionRange(at,at);
      });
      const keepVisible=()=>{
        if(document.activeElement!==input)return;
        const viewport=window.visualViewport;
        const top=viewport?.offsetTop??0,bottom=top+(viewport?.height??window.innerHeight);
        const bounds=input.getBoundingClientRect();
        if(bounds.bottom>bottom-24||bounds.top<top+12)input.scrollIntoView({block:'center',behavior:'instant'});
      };
      input.addEventListener('focus',()=>{
        window.visualViewport?.addEventListener('resize',keepVisible);
        setTimeout(keepVisible,350);
      });
      input.addEventListener('blur',()=>window.visualViewport?.removeEventListener('resize',keepVisible));
      const label=elem('label','moment-money-field',caption);label.append(input);
      return {input,label};
    }
    const birthField=makeDateField('Ваша дата рождения',validDate(pairSelf.value)?pairSelf.value:'');
    const birth=birthField.input,label=birthField.label;
    const modeTitle=elem('div','moment-money-caption','На какой период сделать расчёт?');
    const modes=elem('div','moment-money-modes');modes.setAttribute('role','group');modes.setAttribute('aria-label','Период расчёта');
    const current=elem('button','moment-money-mode','Текущий период');
    const event=elem('button','moment-money-mode','Дата события');
    current.type=event.type='button';modes.append(current,event);
    const dateField=makeDateField('Дата события');
    const date=dateField.input;dateField.label.hidden=true;
    const dateRequired=elem('span','moment-date-required','Введите дату события');
    dateRequired.hidden=true;dateRequired.style.color='#c62828';dateRequired.style.fontWeight='600';dateRequired.style.display='none';
    dateField.label.append(dateRequired);
    const showDateRequired=()=>{dateRequired.hidden=false;dateRequired.style.display='block';date.style.borderColor='#c62828';date.setAttribute('aria-invalid','true');};
    const clearDateRequired=()=>{dateRequired.hidden=true;dateRequired.style.display='none';date.style.borderColor='';date.removeAttribute('aria-invalid');};
    let period='now';
      const invalidate=()=>{
        loveRequestVersion++;closeLovePanels();
        list.querySelectorAll('.moment-inline-answer').forEach(card=>card.replaceChildren());
      };
      const choosePeriod=value=>{
        period=value;current.setAttribute('aria-pressed',String(value==='now'));event.setAttribute('aria-pressed',String(value==='date'));
        dateField.label.hidden=value!=='date';if(value!=='date')clearDateRequired();invalidate();
      };
      current.addEventListener('click',()=>choosePeriod('now'));event.addEventListener('click',()=>choosePeriod('date'));
      birth.addEventListener('input',invalidate);date.addEventListener('input',()=>{if(validDate(date.value))clearDateRequired();invalidate();});
      wrap.append(label,modeTitle,modes,dateField.label,elem('div','moment-money-caption','Выберите вопрос ниже.'));
      pairWrap.after(wrap);
      moneyForm={wrap,birth,date,current,event,modeTitle,modes,dateLabel:dateField.label,choosePeriod,getPeriod:()=>period,showDateRequired};
      choosePeriod('now');
    }
    const fateOnly=active==='home'||active==='yesno';
    if(fateOnly&&moneyForm.getPeriod()!=='now')moneyForm.choosePeriod('now');
    moneyForm.modeTitle.style.display=fateOnly?'none':'';
    moneyForm.modes.style.display=fateOnly?'none':'';
    moneyForm.dateLabel.hidden=fateOnly||moneyForm.getPeriod()!=='date';
    moneyForm.wrap.hidden=false;
  }
  function moscowDate(){
    const parts=Object.fromEntries(new Intl.DateTimeFormat('en-CA',{timeZone:'Europe/Moscow',year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(new Date()).map(p=>[p.type,p.value]));
    return parts.year+'-'+parts.month+'-'+parts.day;
  }
  const homeDateIds=new Set();
  const homeGroups=new Map();
  function requireHomeEventDate(q,period,date,event){
    if(q.category!=='home'||!homeDateIds.has(q.id))return false;
    if(period==='date'&&validDate(date.value)&&isoDate(date.value)>=moscowDate())return false;
    event.click();moneyForm.showDateRequired();date.focus({preventScroll:true});return true;
  }
  async function toggleMoneySale(q,item,body,trigger){
    if(ownerMode||!moneyForm||!(q.category==='yesno'?year2027Sales:q.category==='work'?work25Sales:q.category==='choice'?choice25Sales:q.category==='future'?future25Sales:q.category==='home'?home25Sales:q.category==='self'?self25Sales:q.id==='money-001'?moneySales:money25Sales))return;
    const {birth,date,event}=moneyForm,period=moneyForm.getPeriod(),today=moscowDate();
    if(requireHomeEventDate(q,period,date,event))return;
    if(q.category==='work'&&['work-002','work-011','work-020'].includes(q.id)&&period!=='date'){
      event.click();moneyForm.showDateRequired();date.scrollIntoView({block:'center',behavior:'smooth'});date.focus();return;
    }
    if(!validDate(birth.value)||isoDate(birth.value)>today){birth.scrollIntoView({block:'center',behavior:'smooth'});birth.focus();return;}
    if(period==='date'&&(!validDate(date.value)||isoDate(date.value)<today)){moneyForm.showDateRequired();date.scrollIntoView({block:'center',behavior:'smooth'});date.focus();return;}
    const wasOpen=!body.hidden;closeLovePanels();openLoveId=null;
    const version=++loveRequestVersion;if(wasOpen)return;
    item.classList.add('is-open');trigger.setAttribute('aria-expanded','true');body.hidden=false;body.replaceChildren();
    const self=birth.value,asOf=period==='date'?isoDate(date.value):today;
    const slot=elem('div','moment-paid-purchase');body.append(slot);
    
    const itemForSale={product_code:'moment_question',question_id:q.id,birth_date:isoDate(self),question_date:q.category==='yesno'?'2027-01-01':asOf};
    if(q.category==='choice')itemForSale.period_mode=period==='date'?'date':'current';
    try{
      const {showInlinePurchase}=await import(walletClientUrl);
      if(version!==loveRequestVersion||!slot.isConnected)return;
      await showInlinePurchase(itemForSale,slot,(material,entitlement)=>{
        if(version!==loveRequestVersion||!slot.isConnected)return;
        const answer=material.sections.flatMap(s=>s.paragraphs||[]).join('\n\n');
        if(!answer.trim()){slot.replaceChildren(elem('p','moment-answer-error','Ответ сохранён. Открой его в личном кабинете.'));return;}
        renderMomentAnswer(body,q,answer,self,q.category==='yesno'?'':asOf.split('-').reverse().join('.'),entitlement);
      });
    }catch(_){if(version===loveRequestVersion&&slot.isConnected)slot.replaceChildren(elem('p','moment-answer-error','Не удалось открыть покупку. Попробуй ещё раз.'));}
  }

  function toggleSelfOwner(q,item,body,trigger){
    if(!ownerMode||!moneyForm)return;
    const {birth,date,current,event}=moneyForm, period=moneyForm.getPeriod();
    if(!validDate(birth.value)){birth.focus();return;}
    if(period==='date'&&!validDate(date.value)){date.focus();return;}
    const wasOpen=!body.hidden;closeLovePanels();openLoveId=null;loveRequestVersion++;
    if(wasOpen)return;
    item.classList.add('is-open');trigger.setAttribute('aria-expanded','true');body.hidden=false;body.replaceChildren();
    const version=loveRequestVersion, result=elem('div',''),note=elem('p','moment-answer-loading','Только для владельца');
    const submit=elem('button','moment-answer-retry','Получить ответ');submit.type='button';
    submit.addEventListener('click',async()=>{
      if(submit.disabled||version!==loveRequestVersion)return;
      if(!validDate(birth.value)||(period==='date'&&!validDate(date.value))){note.textContent='Проверь даты.';return;}
      submit.disabled=true;birth.disabled=true;date.disabled=true;current.disabled=true;event.disabled=true;
      note.textContent='Идёт расчёт и подготовка ответа…';result.replaceChildren();
      try{
        const response=await fetch('./self-answer.php',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({question_id:q.id,birth_date:isoDate(birth.value),event_date:period==='date'?isoDate(date.value):null})});
        const data=await response.json();
        if(version!==loveRequestVersion||!body.isConnected)return;
        if(!response.ok||data?.ok!==true||data.question_id!==q.id||typeof data.answer!=='string')throw Error('ANSWER');
        note.textContent='Только для владельца';
        const answer=data.answer.trim();
        const periodLabel=period==='date'?date.value:'Текущий период';
        renderMomentAnswer(result,q,answer,birth.value,periodLabel);
      }catch(_){note.textContent='Не удалось получить ответ. Проверь даты и попробуй ещё раз.';}
      finally{submit.disabled=false;birth.disabled=false;date.disabled=false;current.disabled=false;event.disabled=false;}
    });
    body.append(submit,note,result);
    
  }

  function toggleHomeOwner(q,item,body,trigger){
    if(!ownerMode||!moneyForm)return;
    const {birth,date,current,event}=moneyForm,period=moneyForm.getPeriod();
    if(!validDate(birth.value)){birth.focus();return;}
    if(requireHomeEventDate(q,period,date,event))return;
    
    const wasOpen=!body.hidden;closeLovePanels();openLoveId=null;const version=++loveRequestVersion;
    if(wasOpen)return;
    item.classList.add('is-open');trigger.setAttribute('aria-expanded','true');body.hidden=false;body.replaceChildren();
    const result=elem('div',''),note=elem('p','moment-answer-loading','Тест владельца');
    const submit=elem('button','moment-answer-retry','Рассчитать');submit.type='button';
    submit.addEventListener('click',async()=>{
      if(version!==loveRequestVersion||submit.disabled)return;
      
      if(!validDate(birth.value)){note.textContent='Проверь даты.';return;}
      submit.disabled=true;note.textContent='Готовлю ответ…';result.replaceChildren();
      try{
        const response=await fetch('./home-answer.php',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({question_id:q.id,birth_date:isoDate(birth.value),event_date:null})});
        const data=await response.json();
        if(version!==loveRequestVersion||!body.isConnected)return;
        if(!response.ok||data?.ok!==true||typeof data.answer!=='string')throw Error('ANSWER');
        note.textContent='Тест владельца';
        // The user may be viewing the answer button, not the question heading.
        // Preserve the actual scroll position while the answer is inserted;
        // anchoring to the offscreen heading previously caused downward jumps on iOS.
        const scrollTop=window.scrollY;
        renderMomentAnswer(result,q,data.answer.trim(),birth.value,'');
        const restore=()=>{
          if(version!==loveRequestVersion||!trigger.isConnected)return;
          if(Math.abs(window.scrollY-scrollTop)>1)window.scrollTo({top:scrollTop,behavior:'instant'});
        };
        restore();requestAnimationFrame(restore);
      }catch(_){note.textContent='Не удалось получить ответ. Проверь даты и повтори.';}
      finally{submit.disabled=false;}
    });
    body.append(submit,note,result);
  }
  function toggleDebt2027Owner(q,item,body,trigger){
    if(!ownerMode||!moneyForm)return;
    const {birth,date,current,event}=moneyForm,period=moneyForm.getPeriod();
    if(!validDate(birth.value)){birth.focus();return;}

    
    const wasOpen=!body.hidden;closeLovePanels();openLoveId=null;const version=++loveRequestVersion;
    if(wasOpen)return;
    item.classList.add('is-open');trigger.setAttribute('aria-expanded','true');body.hidden=false;body.replaceChildren();
    const result=elem('div',''),note=elem('p','moment-answer-loading','Тест владельца');
    const submit=elem('button','moment-answer-retry','Рассчитать');submit.type='button';
    submit.addEventListener('click',async()=>{
      if(version!==loveRequestVersion||submit.disabled)return;
      
      if(!validDate(birth.value)){note.textContent='Проверь даты.';return;}
      submit.disabled=true;note.textContent='Готовлю ответ…';result.replaceChildren();
      try{
        const response=await fetch('./owner-ai.php',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({question_id:q.id,birth_date:isoDate(birth.value)})});
        const data=await response.json();
        if(version!==loveRequestVersion||!body.isConnected)return;
        if(!response.ok||data?.ok!==true||typeof data.answer!=='string')throw Error('ANSWER');
        note.textContent='Тест владельца';
        // The user may be viewing the answer button, not the question heading.
        // Preserve the actual scroll position while the answer is inserted;
        // anchoring to the offscreen heading previously caused downward jumps on iOS.
        const scrollTop=window.scrollY;
        renderMomentAnswer(result,q,data.answer.trim(),birth.value,'');
        const restore=()=>{
          if(version!==loveRequestVersion||!trigger.isConnected)return;
          if(Math.abs(window.scrollY-scrollTop)>1)window.scrollTo({top:scrollTop,behavior:'instant'});
        };
        restore();requestAnimationFrame(restore);
      }catch(_){note.textContent='Не удалось получить ответ. Проверь даты и повтори.';}
      finally{submit.disabled=false;}
    });
    body.append(submit,note,result);
  }
  function toggleFutureOwner(q,item,body,trigger){
    if(!ownerMode||!moneyForm)return;
    const {birth,date,current,event}=moneyForm, period=moneyForm.getPeriod();
    if(!validDate(birth.value)){birth.focus();return;}
    if(period==='date'&&!validDate(date.value)){date.focus();return;}
    const wasOpen=!body.hidden;closeLovePanels();openLoveId=null;loveRequestVersion++;
    if(wasOpen)return;
    item.classList.add('is-open');trigger.setAttribute('aria-expanded','true');body.hidden=false;body.replaceChildren();
    const version=loveRequestVersion, result=elem('div',''),note=elem('p','moment-answer-loading','Только для владельца');
    const submit=elem('button','moment-answer-retry','Получить ответ');submit.type='button';
    submit.addEventListener('click',async()=>{
      if(!ownerMode||submit.disabled||version!==loveRequestVersion)return;
      if(!validDate(birth.value)||(period==='date'&&!validDate(date.value))){note.textContent='Проверь даты.';return;}
      submit.disabled=true;birth.disabled=true;date.disabled=true;current.disabled=true;event.disabled=true;
      note.textContent='Идёт расчёт и подготовка ответа…';result.replaceChildren();
      try{
        const response=await fetch('./future-answer.php',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({question_id:q.id,birth_date:isoDate(birth.value),event_date:period==='date'?isoDate(date.value):null})});
        const data=await response.json();
        if(version!==loveRequestVersion||!body.isConnected)return;
        if(!response.ok||data?.ok!==true||data.question_id!==q.id||typeof data.answer!=='string')throw Error('ANSWER');
        note.textContent='Только для владельца';
        const answer=data.answer.trim();
        const periodLabel=period==='date'?date.value:'Текущий период';
        renderMomentAnswer(result,q,answer,birth.value,periodLabel);
      }catch(_){note.textContent='Не удалось получить ответ. Проверь даты и попробуй ещё раз.';}
      finally{submit.disabled=false;birth.disabled=false;date.disabled=false;current.disabled=false;event.disabled=false;}
    });
    body.append(submit,note,result);
    
  }

  function toggleWorkOwner(q,item,body,trigger){
    if(!ownerMode||!moneyForm)return;
    const {birth,date,current,event}=moneyForm, period=moneyForm.getPeriod();
    if(!validDate(birth.value)){birth.focus();return;}
    if(['work-002','work-011','work-020'].includes(q.id)&&period!=='date'){event.click();date.focus();return;}
    if(period==='date'&&!validDate(date.value)){date.focus();return;}
    const wasOpen=!body.hidden;closeLovePanels();openLoveId=null;loveRequestVersion++;
    if(wasOpen)return;
    item.classList.add('is-open');trigger.setAttribute('aria-expanded','true');body.hidden=false;body.replaceChildren();
    const version=loveRequestVersion, result=elem('div',''),note=elem('p','moment-answer-loading','Только для владельца');
    const submit=elem('button','moment-answer-retry','Получить ответ');submit.type='button';
    submit.addEventListener('click',async()=>{
      if(!ownerMode||submit.disabled||version!==loveRequestVersion)return;
      if(!validDate(birth.value)||(['work-002','work-011','work-020'].includes(q.id)&&period!=='date')||(period==='date'&&!validDate(date.value))){note.textContent='Проверь даты.';return;}
      submit.disabled=true;birth.disabled=true;date.disabled=true;current.disabled=true;event.disabled=true;
      note.textContent='Идёт расчёт и подготовка ответа…';result.replaceChildren();
      try{
        const response=await fetch('./work-answer.php',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({question_id:q.id,birth_date:isoDate(birth.value),event_date:period==='date'?isoDate(date.value):null})});
        const data=await response.json();
        if(version!==loveRequestVersion||!body.isConnected)return;
        if(!response.ok||data?.ok!==true||data.question_id!==q.id||typeof data.answer!=='string')throw Error('ANSWER');
        note.textContent='Только для владельца';
        const answer=data.answer.trim();
        const periodLabel=period==='date'?date.value:'Текущий период';
        renderMomentAnswer(result,q,answer,birth.value,periodLabel);
      }catch(_){note.textContent='Не удалось получить ответ. Проверь даты и попробуй ещё раз.';}
      finally{submit.disabled=false;birth.disabled=false;date.disabled=false;current.disabled=false;event.disabled=false;}
    });
    body.append(submit,note,result);
    
  }

  function toggleChoiceOwner(q,item,body,trigger){
    if(!ownerMode||!moneyForm)return;
    const {birth,date,current,event}=moneyForm, period=moneyForm.getPeriod();
    if(!validDate(birth.value)){birth.focus();return;}
    if(period==='date'&&!validDate(date.value)){date.focus();return;}
    const wasOpen=!body.hidden;closeLovePanels();openLoveId=null;loveRequestVersion++;
    if(wasOpen)return;
    item.classList.add('is-open');trigger.setAttribute('aria-expanded','true');body.hidden=false;body.replaceChildren();
    const version=loveRequestVersion, result=elem('div',''),note=elem('p','moment-answer-loading','Только для владельца');
    const submit=elem('button','moment-answer-retry','Получить ответ');submit.type='button';
    submit.addEventListener('click',async()=>{
      if(!ownerMode||submit.disabled||version!==loveRequestVersion)return;
      if(!validDate(birth.value)||(period==='date'&&!validDate(date.value))){note.textContent='Проверь даты.';return;}
      submit.disabled=true;birth.disabled=true;date.disabled=true;current.disabled=true;event.disabled=true;
      note.textContent='Идёт расчёт и подготовка ответа…';result.replaceChildren();
      try{
        const response=await fetch('./choice-answer.php',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({question_id:q.id,birth_date:isoDate(birth.value),event_date:period==='date'?isoDate(date.value):null})});
        const data=await response.json();
        if(version!==loveRequestVersion||!body.isConnected)return;
        if(!response.ok||data?.ok!==true||data.question_id!==q.id||typeof data.answer!=='string')throw Error('ANSWER');
        note.textContent='Только для владельца';
        const answer=data.answer.trim();
        const periodLabel=period==='date'?date.value:'Текущий период';
        renderMomentAnswer(result,q,answer,birth.value,periodLabel);
      }catch(_){note.textContent='Не удалось получить ответ. Проверь даты и попробуй ещё раз.';}
      finally{submit.disabled=false;birth.disabled=false;date.disabled=false;current.disabled=false;event.disabled=false;}
    });
    body.append(submit,note,result);
    
  }

  function toggleMoneyPilot(q,item,body,trigger){
    if(!ownerMode||!moneyForm)return;
    const {birth,date,current,event}=moneyForm;
    const period=moneyForm.getPeriod();
    if(!validDate(birth.value)){birth.focus();return;}
    if(period==='date'&&!validDate(date.value)){date.focus();return;}
    const wasOpen=!body.hidden;
    closeLovePanels();openLoveId=null;loveRequestVersion++;
    if(wasOpen)return;
    item.classList.add('is-open');trigger.setAttribute('aria-expanded','true');body.hidden=false;
    body.replaceChildren();
    body.classList.add('moment-money-form');
    const requestVersion=loveRequestVersion;
    const result=elem('div','');
    const note=elem('p','moment-answer-loading','Только для владельца');
    note.setAttribute('role','status');
    const submit=elem('button','moment-answer-retry','Получить ответ');submit.type='button';
    submit.addEventListener('click',async()=>{
      if(!ownerMode||submit.disabled||requestVersion!==loveRequestVersion)return;
      if(!validDate(birth.value)){note.textContent='Введи корректную дату рождения.';birth.focus();return;}
      if(period==='date'&&!validDate(date.value)){note.textContent='Введи корректную дату события.';date.focus();return;}
      const birthValue=isoDate(birth.value),purchaseDate=period==='date'?isoDate(date.value):null;
      submit.disabled=true;birth.disabled=true;date.disabled=true;current.disabled=true;event.disabled=true;
      note.textContent='Идёт расчёт и подготовка ответа…';result.replaceChildren();
      try{
        const response=await fetch('./money-owner-test.php',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({question_id:q.id,birth_date:birthValue,purchase_date:purchaseDate,event_date:purchaseDate})});
        const data=await response.json();
        if(requestVersion!==loveRequestVersion||!body.isConnected)return;
        if(!response.ok||data?.ok!==true||data.question_id!==q.id||typeof data.answer!=='string'||!data.answer.trim()){
          note.textContent=data?.error==='ENGINE_NOT_READY'?'Серверный расчёт пока не установлен.':data?.error==='INVALID_DATE'?'Проверь дату рождения и дату покупки.':data?.error==='OWNER_LOGIN_REQUIRED'?'Войди в аккаунт владельца.':'Не удалось получить ответ. Попробуй ещё раз.';
          return;
        }
        note.textContent='Тест владельца';
        const formatted=data.answer.trim().replace(/\s*[:—–]\s*/g,' - ');
        const paragraphs=formatted.split(/\n\s*\n/);
        const answer=paragraphs.length>2?paragraphs[0]+'\n\n'+paragraphs.slice(1).join(' '):formatted;
        const periodLabel=period==='date'?date.value:'Текущий период';
        renderMomentAnswer(result,q,answer,birth.value,periodLabel);
      }catch(_){note.textContent='Не удалось получить ответ. Попробуй ещё раз.';}
      finally{submit.disabled=false;birth.disabled=false;date.disabled=false;current.disabled=false;event.disabled=false;}
    });
    body.append(submit,note,result);
    
    submit.disabled=true;
    note.textContent='Проверяю готовность расчёта…';
    const readiness=async()=>{
      try{
        const response=await fetch('./money-owner-test.php',{credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json'}});
        const data=await response.json();
        if(requestVersion!==loveRequestVersion||!body.isConnected)return;
        if(response.ok&&(data?.ok===true&&Array.isArray(data?.questions)&&data.questions.some(x=>x.id===q.id))){
          note.textContent='Тест владельца. Расчёт готов.';submit.disabled=false;return;
        }
        note.textContent=data?.stage==='engine'?'Серверный модуль не установлен.':data?.stage==='calculation'?'Расчёт пока не готов.':'Не удалось проверить доступ владельца.';
      }catch(_){note.textContent='Не удалось проверить готовность расчёта.';}
      const retry=elem('button','moment-answer-retry','Проверить готовность');retry.type='button';
      retry.addEventListener('click',()=>{retry.remove();note.textContent='Проверяю готовность расчёта…';void readiness();});
      note.after(retry);
    };
    void readiness();
  }
  // Keep date-selection questions in the catalogue, using the same inline accordion.
  const dateSelectionDraft={birth:'',partner:'',event:''};
  function toggleDateSelectionOwner(q,item,body,trigger){
    if(q.category!=='dates'||q.mode!=='event')return;
    const wasOpen=!body.hidden;
    closeLovePanels();openLoveId=null;
    const version=++loveRequestVersion;
    if(wasOpen)return;
    item.classList.add('is-open');trigger.setAttribute('aria-expanded','true');body.hidden=false;
    body.replaceChildren();
    const form=elem('form','moment-pair-dates moment-money-form');
    const fields=[];
    if(q.id.startsWith('dates-')){
      form.style.cssText='display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;padding:0;background:transparent;border:0;box-shadow:none;';
      body.style.padding='10px';
    }
    function field(caption,key){
      const label=elem('label','moment-money-field',caption);
      const input=elem('input','moment-money-date');
      input.type='text';input.inputMode='numeric';input.autocomplete='off';
      input.placeholder='ДД.ММ.ГГГГ';input.maxLength=10;input.value=dateSelectionDraft[key];
      input.addEventListener('input',()=>{
        input.value=formatDate(input.value);dateSelectionDraft[key]=input.value;
        result.replaceChildren();note.textContent='';
      });
      if(q.id.startsWith('dates-')){label.style.cssText='grid-column:1/-1;margin:0;font-size:13px;gap:4px;';input.style.cssText='min-height:42px;height:42px;padding:8px 10px;font-size:16px;';}
      label.append(input);form.append(label);fields.push(input);return input;
    }
    const result=elem('div',''),note=elem('p','moment-answer-loading');
    note.setAttribute('role','status');
    const birth=field('Ваша дата рождения','birth');
    const partner=q.id==='dates-001'?field('Дата рождения второго человека','partner'):null;
    const wedding=q.id==='dates-001', calendar=wedding||q.id.startsWith('dates-');
    const date=calendar?null:field('Дата события','event');
    let month=null,year=null;
    if(calendar){
      const now=moscowDate().split('-').map(Number);
      const months=['Январь','Февраль','Март','Апрель','Май','Июнь','Июль','Август','Сентябрь','Октябрь','Ноябрь','Декабрь'];
      function choice(caption,options,value){
        const label=elem('label','moment-money-field',caption), select=elem('select','moment-money-date');
        options.forEach(([v,t])=>{const o=elem('option','',t);o.value=String(v);select.append(o);});
        select.value=String(value);label.style.cssText='margin:0;min-width:0;font-size:13px;gap:4px;';select.style.cssText='width:100%;min-width:0;height:42px;min-height:42px;padding:6px 8px;font-size:16px;background:#fff;';label.append(select);form.append(label);
        select.addEventListener('change',()=>{result.replaceChildren();note.textContent='';});return select;
      }
      month=choice('Месяц',months.map((m,i)=>[i+1,m]),now[1]);
      year=choice('Год',Array.from({length:6},(_,i)=>[now[0]+i,String(now[0]+i)]),now[0]);
    }
    const submit=elem('button','moment-answer-retry',calendar?'Подобрать даты':'Получить ответ');submit.type='submit';
    if(calendar){submit.style.cssText='grid-column:1/-1;margin:2px 0 0;min-height:42px;padding:9px;background:#174c38;color:#fff;border:0;font-size:15px;';note.style.cssText='grid-column:1/-1;margin:0;font-size:12px;';result.style.cssText='grid-column:1/-1;min-width:0;';}
    form.append(submit,note,result);body.append(form);
    function renderCalendar(data,target){
          const board=elem('section','');board.style.cssText='background:#fff;border:1px solid #e4e8e2;border-radius:14px;padding:12px 10px;box-shadow:0 3px 12px #163c2010;';
          const title=elem('h3','',wedding?'Календарь свадебных дат':q.title);title.style.cssText='margin:0;text-align:center;font-size:17px;color:#174c38;';board.append(title);
          const heading=elem('p','',new Date(data.month+'-01T12:00:00').toLocaleDateString('ru-RU',{month:'long',year:'numeric'}));heading.style.cssText='margin:5px 0 12px;text-align:center;font-size:14px;font-weight:600;';board.append(heading);
          const grid=elem('div','');grid.style.cssText='display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:4px;width:100%;';
          ['Пн','Вт','Ср','Чт','Пт','Сб','Вс'].forEach((t,i)=>{const h=elem('span','',t);h.style.cssText='text-align:center;font-size:11px;padding:3px 0;color:'+(i===4||i===5?'#94671b;font-weight:700':'#65716a');grid.append(h);});
          for(let i=1;i<data.days[0].weekday;i++)grid.append(elem('span',''));
          const colors={good:['#16834c','#fff'],bad:['#d94343','#fff'],neutral:['#e9ecea','#47534b'],past:['#f7f7f7','#aaa']};
          const labels={good:'Благоприятная',bad:'Неблагоприятная',neutral:'Допустимая',past:'Прошедшая'};
          data.days.forEach(d=>{const cell=elem('span','',String(d.day));const c=colors[d.status]||colors.neutral;cell.style.cssText='display:flex;align-items:center;justify-content:center;aspect-ratio:1;min-height:28px;border-radius:7px;font-size:14px;background:'+c[0]+';color:'+c[1]+';font-weight:700;';cell.title=labels[d.status];cell.setAttribute('aria-label',d.day+': '+labels[d.status]);grid.append(cell);});
          board.append(grid);
          const legend=elem('div','');legend.style.cssText='display:flex;flex-wrap:wrap;gap:6px 12px;margin:12px 0 0;font-size:11px;';
          [['good','Благоприятные'],['bad','Неблагоприятные'],['neutral','Допустимые']].forEach(([key,label])=>{const line=elem('span','');line.style.cssText='display:inline-flex;align-items:center;gap:5px;';const dot=elem('span','');dot.style.cssText='width:10px;height:10px;border-radius:3px;background:'+colors[key][0];line.append(dot,document.createTextNode(label));legend.append(line);});board.append(legend);target.append(board);
          const good=data.days.filter(d=>d.status==='good'), weekends=good.filter(d=>d.weekday===5||d.weekday===6);
          const summary=elem('div','');summary.style.cssText='margin-top:10px;background:#fff;border:1px solid #e4e8e2;border-radius:12px;padding:10px;font-size:13px;line-height:1.45;';
          const all=elem('p','','Все благоприятные даты: '+(good.map(d=>d.day).join(', ')||'нет'));all.style.margin='0';summary.append(all);const counts=elem('p','','Благоприятных: '+good.length+' · Неблагоприятных: '+data.days.filter(d=>d.status==='bad').length+' · Допустимых: '+data.days.filter(d=>d.status==='neutral').length);counts.style.margin='6px 0 0';summary.append(counts);target.append(summary);
    }
    form.addEventListener('submit',async e=>{
      e.preventDefault();
      if(submit.disabled||version!==loveRequestVersion)return;
      for(const input of fields){
        if(!validDate(input.value)){note.textContent='Введи корректную дату ДД.ММ.ГГГГ.';input.focus();return;}
      }
      if(isoDate(birth.value)>moscowDate()){note.textContent='Проверь дату рождения.';birth.focus();return;}
      let eventDate;
      if(calendar){
        const prefix=year.value+'-'+month.value.padStart(2,'0');
        const today=moscowDate();
        if(prefix<today.slice(0,7)){note.textContent='Выбери текущий или будущий месяц.';return;}
        eventDate=prefix===today.slice(0,7)?today:prefix+'-01';
        if(partner&&isoDate(partner.value)>today){note.textContent='Проверь дату рождения второго человека.';return;}
        month.disabled=year.disabled=true;
      }else eventDate=isoDate(date.value);
      if(!ownerMode){
        submit.disabled=true;fields.forEach(input=>input.disabled=true);
        const slot=elem('div','moment-paid-purchase');result.replaceChildren(slot);
        const itemForSale={product_code:'moment_question',question_id:q.id,birth_date:isoDate(birth.value),other_date:partner?isoDate(partner.value):null,question_date:eventDate};
        try{
          const {showInlinePurchase}=await import(walletClientUrl);
          await showInlinePurchase(itemForSale,slot,(material)=>{
            const data=material?.calendar;if(!data||!Array.isArray(data.days))throw Error('CALENDAR_MATERIAL');
            slot.replaceChildren();renderCalendar(data,slot);
          });
        }catch(_){slot.replaceChildren(elem('p','moment-answer-error','Не удалось открыть покупку. Попробуй ещё раз.'));}
        finally{submit.disabled=false;fields.forEach(input=>input.disabled=false);month.disabled=year.disabled=false;}
        return;
      }
      
      note.textContent='Идёт расчёт…';result.replaceChildren();
      try{
        const response=await fetch('./owner-ai.php',{method:'POST',credentials:'same-origin',cache:'no-store',
          headers:{'Content-Type':'application/json','Accept':'application/json'},
          body:JSON.stringify({question_id:q.id,birth_date:isoDate(birth.value),
            other_date:partner?isoDate(partner.value):null,moment:eventDate+'T12:00'})});
        const data=await response.json();
        if(version!==loveRequestVersion||!body.isConnected)return;
        if(calendar){
          if(!response.ok||data?.ok!==true||!Array.isArray(data.days)||!data.days.length)throw Error('CALENDAR');
          note.textContent='';
          renderCalendar(data,result);
          return;
        }
        if(!response.ok||data?.ok!==true||typeof data.answer!=='string'||!data.answer.trim())throw Error('ANSWER');
        note.textContent='Только для владельца';
        renderMomentAnswer(result,q,data.answer,birth.value,date.value);
      }catch(_){if(version===loveRequestVersion&&body.isConnected)note.textContent='Не удалось получить ответ. Попробуй ещё раз.';}
      finally{submit.disabled=false;fields.forEach(input=>input.disabled=false);if(calendar)month.disabled=year.disabled=false;}
    });
  }
  function renderQuestions(){
    const found=filtered(),cat=catalog.categories.find(c=>c.id===active);
    resultsTitle.textContent=cat?cat.title:"Все вопросы";
    showPairEntry();
    showMoneyEntry();
    resultsMsg.textContent=found.length?found.length+" вопросов":"Вопросов не найдено";
    showAll.hidden=true;
    clear.hidden=!search.value;
    loveRequestVersion++;
    openLoveId=null;
    list.replaceChildren();
    found.slice(0,visibleCount).forEach((q,i)=>{
      if(active==='home'&&!search.value&&homeGroups.has(q.id)){
        const heading=elem('div','moment-home-group-title',homeGroups.get(q.id));
        heading.style.cssText='font-weight:700;color:#214c3a;padding:20px 10px 8px;font-size:1.05rem';
        list.append(heading);
      }
      const b=elem("button","question-entry moment-soon-question");
      b.dataset.questionId=q.id;
      if(q.id===linkedQuestionId){b.setAttribute("aria-current","true");b.style.outline="2px solid currentColor";b.style.outlineOffset="2px";}
      b.type="button";
      // Still no public purchase or paid answer. A verified site owner may review
      // the chosen item in the separate protected editor; everyone else sees
      // a clear "Скоро" explanation rather than a dead disabled button.
      b.setAttribute("aria-label",q.title);
      b.append(
        elem("span","question-index",String(i+1).padStart(2,"0")),
        elem("span","question-name",q.title),
        elem("span","moment-question-chevron","›")
      );
      if(q.category==='men'){b.classList.add(menSaleIds.has(q.id)?'men-question-ready':'men-question-closed');}
      if(q.category==='men'&&!menSaleIds.has(q.id)){
        const status=b.querySelector('.moment-question-chevron');
        if(status){status.textContent='В разработке';status.classList.add('men-question-development');}
      }
      if(q.category==='yesno'&&(!(['yesno-001','yesno-002','yesno-003','yesno-006'].includes(q.id)||(ownerMode&&q.id==='yesno-024'))||(!ownerMode&&!year2027Sales))){
        b.disabled=true;b.classList.add('men-question-closed');
        const status=b.querySelector('.moment-question-chevron');
        if(status){status.textContent='В разработке';status.classList.add('men-question-development');}
        list.append(b);
      }else if((ownerMode||year2027Sales)&&(['yesno-001','yesno-002','yesno-003','yesno-006'].includes(q.id)||(ownerMode&&q.id==='yesno-024'))){
        const item=elem('div','moment-inline-item');
        const body=elem('div','moment-inline-answer');body.hidden=true;body.id='moment-answer-'+q.id;
        b.setAttribute('aria-controls',body.id);b.setAttribute('aria-expanded','false');
        b.addEventListener('click',()=>{if(ownerMode)toggleDebt2027Owner(q,item,body,b);else void toggleMoneySale(q,item,body,b);});
        item.append(b,body);list.append(item);
      }else if(q.category==='dates'&&q.mode==='event'){
        const item=elem('div','moment-inline-item');
        const body=elem('div','moment-inline-answer');body.hidden=true;body.id='moment-answer-'+q.id;
        b.setAttribute('aria-controls',body.id);b.setAttribute('aria-expanded','false');
        b.addEventListener('click',()=>{
          if(ownerMode){toggleDateSelectionOwner(q,item,body,b);return;}
          toggleDateSelectionOwner(q,item,body,b);
        });
        item.append(b,body);list.append(item);
      }else if((ownerMode||work25Sales)&&q.category==='work'){
        const item=elem('div','moment-inline-item');
        const body=elem('div','moment-inline-answer');body.hidden=true;body.id='moment-answer-'+q.id;
        b.setAttribute('aria-controls',body.id);b.setAttribute('aria-expanded','false');
        
        b.addEventListener('click',()=>{if(ownerMode)toggleWorkOwner(q,item,body,b);else void toggleMoneySale(q,item,body,b);});
        item.append(b,body);list.append(item);
    }else if((ownerMode||choice25Sales)&&q.category==='choice'){
        const item=elem('div','moment-inline-item');
        const body=elem('div','moment-inline-answer');body.hidden=true;body.id='moment-answer-'+q.id;
        b.setAttribute('aria-controls',body.id);b.setAttribute('aria-expanded','false');
        
        b.addEventListener('click',()=>{if(ownerMode)toggleChoiceOwner(q,item,body,b);else void toggleMoneySale(q,item,body,b);});
        item.append(b,body);list.append(item);
    }else if(q.category==='home'){
        const item=elem('div','moment-inline-item');
        const body=elem('div','moment-inline-answer');body.hidden=true;body.id='moment-answer-'+q.id;
        b.setAttribute('aria-controls',body.id);b.setAttribute('aria-expanded','false');
        b.addEventListener('click',()=>{
          // Keep the tapped question stationary when another expanded answer collapses.
          const top=b.getBoundingClientRect().top;
          if(ownerMode)toggleHomeOwner(q,item,body,b);
          else if(home25Sales)void toggleMoneySale(q,item,body,b);
          else showComingSoon(q.title);
          const keepQuestion=()=>{
            if(!b.isConnected)return;
            const delta=b.getBoundingClientRect().top-top;
            if(Math.abs(delta)>1)window.scrollBy({top:delta,behavior:'instant'});
          };
          keepQuestion();
          requestAnimationFrame(keepQuestion);
        });
        item.append(b,body);list.append(item);
    }else if((ownerMode||future25Sales)&&q.category==='future'){
        const item=elem('div','moment-inline-item');
        const body=elem('div','moment-inline-answer');body.hidden=true;body.id='moment-answer-'+q.id;
        b.setAttribute('aria-controls',body.id);b.setAttribute('aria-expanded','false');
        
        b.addEventListener('click',()=>{if(ownerMode)toggleFutureOwner(q,item,body,b);else void toggleMoneySale(q,item,body,b);});
        item.append(b,body);list.append(item);
    }else if((ownerMode||self25Sales)&&q.category==='self'){
        const item=elem('div','moment-inline-item');
        const body=elem('div','moment-inline-answer');body.hidden=true;body.id='moment-answer-'+q.id;
        b.setAttribute('aria-controls',body.id);b.setAttribute('aria-expanded','false');
        
        b.addEventListener('click',()=>{if(ownerMode)toggleSelfOwner(q,item,body,b);else void toggleMoneySale(q,item,body,b);});
        item.append(b,body);list.append(item);
    }else if((ownerMode&&q.category==='money') || (moneySales&&q.id==='money-001') || (money25Sales&&q.category==='money')){
        const item=elem('div','moment-inline-item');
        const body=elem('div','moment-inline-answer');body.hidden=true;body.id='moment-answer-'+q.id;
        b.setAttribute('aria-controls',body.id);b.setAttribute('aria-expanded','false');
        b.addEventListener('click',()=>{if(ownerMode)toggleMoneyPilot(q,item,body,b);else void toggleMoneySale(q,item,body,b);});
        item.append(b,body);list.append(item);
      }else if((q.category==='men'&&!ownerMode&&!menSaleIds.has(q.id))||(q.category==='family'&&!ownerMode&&!familySaleIds.has(q.id))){
        b.addEventListener('click',()=>showComingSoon(q.title));
        list.append(b);
      }else if(((q.category==='friends'&&(ownerMode||friends25Sales))||(q.category==='love'&&(ownerMode||loveSales))||(q.category==='men'&&(ownerMode||menSaleIds.has(q.id)))||(q.category==='family'&&(ownerMode||familySaleIds.has(q.id)))) && q.mode==='partner'){
        const item=elem('div','moment-inline-item');
        const body=elem('div','moment-inline-answer');
        body.hidden=true;
        body.id='moment-answer-'+q.id;
        b.setAttribute('aria-controls',body.id);
        b.setAttribute('aria-expanded','false');
        b.addEventListener('click',()=>{
          if(q.category!=='friends'){void toggleLoveAnswer(q,item,body,b);return;}
          const top=b.getBoundingClientRect().top;
          void toggleLoveAnswer(q,item,body,b);
          const keepQuestion=()=>{
            if(!b.isConnected)return;
            const delta=b.getBoundingClientRect().top-top;
            if(Math.abs(delta)>1)window.scrollBy({top:delta,behavior:'instant'});
          };
          keepQuestion();requestAnimationFrame(keepQuestion);
        });
        item.append(b,body);
        list.append(item);
      }else{
        b.addEventListener("click",()=>{
          if(ownerMode){
            if(q.mode==='partner'&&!storePair()){pairWrap.scrollIntoView({behavior:'smooth',block:'center'});return;}
            location.assign("./owner-preview.html?question="+encodeURIComponent(q.id));
            return;
          }
          showComingSoon(q.title);
        });
        list.append(b);
      }
    });
    showMore.hidden=visibleCount>=found.length;
  }
  function showComingSoon(questionTitle){
    let dialog=$("moment-question-coming-soon");
    if(!dialog){
      dialog=elem("dialog","moment-question-info");
      dialog.id="moment-question-coming-soon";
      const heading=elem("h3","","Вопрос готовится к запуску");
      const question=elem("p","moment-question-modal-title");
      question.id="moment-question-modal-title";
      const regular=$("moment-price-regular")?.textContent;
      const member=$("moment-price-member")?.textContent;
      const price=regular && member
        ? "После запуска ответ будет стоить "+regular+" без подписки или "+member+" с Клубом."
        : "Покупка откроется после запуска.";
      const description=elem("p","",price);
      const close=elem("button","moment-question-modal-close","Понятно");
      close.type="button";
      close.addEventListener("click",()=>dialog.close());
      dialog.append(heading,question,description,close);
      document.body.append(dialog);
    }
    $("moment-question-modal-title").textContent=questionTitle;
    if(typeof dialog.showModal==="function")dialog.showModal();
    else alert("Вопрос в разработке. Покупка пока недоступна.");
  }
  // Bound catalogue reads, including JSON decoding; never cancel or retry purchases.
  async function catalogJson(url,options={},timeout=12000){
    const controller=typeof AbortController==='function'?new AbortController():null;
    let timer;
    try{
      const request=(async()=>{
        const response=await fetch(url,{...options,...(controller?{signal:controller.signal}:{})});
        if(!response.ok)throw Error('CATALOG_HTTP_'+response.status);
        return await response.json();
      })();
      const deadline=new Promise((_,reject)=>{timer=setTimeout(()=>{
        reject(Error('CATALOG_TIMEOUT'));
        if(controller)controller.abort();
      },timeout);});
      return await Promise.race([request,deadline]);
    }finally{clearTimeout(timer);}
  }
  function catalogNotice(message){
    if(!catalogStatus)return;
    const text=catalogStatus.querySelector('p');
    if(text)text.textContent=message;
    catalogStatus.hidden=false;
  }
  let salesCheckFailed=false;
  async function verifySales(){
    try{
      const status=await catalogJson('./sales-status.php',{cache:'no-store',credentials:'same-origin'});
      loveSales=status?.ok===true&&status?.love===true;
      friends25Sales=status?.ok===true&&status?.friends25===true;
      menSaleIds=new Set(status?.ok===true&&Array.isArray(status.men_ids)?status.men_ids:[]);
      familySaleIds=new Set(status?.ok===true&&Array.isArray(status.family_ids)?status.family_ids:[]);
      choice25Sales=status?.ok===true&&status?.choice25===true;
      work25Sales=status?.ok===true&&status?.work25===true;
      moneySales=status?.ok===true&&status?.money===true;
      money25Sales=status?.ok===true&&status?.money25===true;
      self25Sales=status?.ok===true&&status?.self25===true;
      future25Sales=status?.ok===true&&status?.future25===true;
      year2027Sales=status?.ok===true&&status?.year2027===true;
      home25Sales=status?.ok===true&&status?.home25===true;
      dates25Sales=status?.ok===true&&status?.dates25===true;
      if(status?.ok!==true)throw Error('CATALOG_STATUS');
      salesCheckFailed=false;
      if(catalogStatus)catalogStatus.hidden=true;
    }catch(_){
      salesCheckFailed=true;
      friends25Sales=false;
      menSaleIds=new Set();
      familySaleIds=new Set();
      choice25Sales=false;
      year2027Sales=false;work25Sales=false;home25Sales=false;dates25Sales=false;
      catalogNotice('Не удалось проверить доступ к ответам. Нажми «Повторить загрузку».');
    }
    finally{
      salesChecked=true;
      const note=document.querySelector('.moment-preview-status');
      if(catalog){
        if(year2027Sales&&!active&&new URLSearchParams(location.search).get('category')==='yesno')selectTopic('yesno');
        else renderCategories();updateTopicLabels();
        if(['yesno','love','money','self','future','home','friends','dates'].includes(active)&&!panel.hidden)renderQuestions();
      }
    }
  }
  async function verifyOwner(){
    try{
      const result=await catalogJson("./owner-ai.php",{credentials:"same-origin",cache:"no-store",headers:{"Accept":"application/json"}});
      if(result?.ok===true&&result?.owner===true&&result?.question_count===300){
        ownerMode=true;
        if(catalog){renderCategories();updateTopicLabels();if(active&&!panel.hidden)renderQuestions();}
      }
    }catch(_){
      // The public catalogue remains viewable; never grant owner access on errors.
    }
  }
  function backToTopics(){
    search.value="";
    if(catalog)selectTopic(null);
  }
  showAll.addEventListener("click",backToTopics);
  showMore.addEventListener("click",()=>{if(active){visibleCount+=25;renderQuestions();}});
  search.addEventListener("input",()=>{if(catalog&&active){visibleCount=25;renderQuestions();}});
  clear.addEventListener("click",()=>{search.value="";visibleCount=25;if(catalog&&active)renderQuestions();search.focus();});
  const linkedQuestionId=new URLSearchParams(location.search).get("question")||"";
  function resolveQuestionLink(data,id){
    if(!/^[a-z0-9-]{1,60}$/.test(id))return null;
    return data.questions.find(q=>q.id===id)||null;
  }
  async function start(){
    try{
      const data=await catalogJson("./questions.json?v=work-interview-day-20261216",{cache:"no-store"});
      if(!Array.isArray(data.categories)||data.categories.length!==12||!Array.isArray(data.questions)||data.questions.length!==300)throw Error("catalog incomplete");
      const seen=new Set();
      for(const q of data.questions){
        if(!q.id||seen.has(q.id)||!["self","partner","event"].includes(q.mode)||!data.categories.some(c=>c.id===q.category))throw Error("catalog validation");
        seen.add(q.id);
      }
      catalog=data;
      renderCategories();
      void verifyOwner();
      void verifySales();
      if(catalogStatus)catalogStatus.hidden=true;
      const linked=resolveQuestionLink(data,linkedQuestionId);
      const topic=linked?linked.category:new URLSearchParams(location.search).get("category");
      if(topic&&data.categories.some(c=>c.id===topic)){
        selectTopic(topic);
        if(linked){
          // Navigate only: the normal question button still controls access and purchase.
          const index=data.questions.filter(q=>q.category===topic).findIndex(q=>q.id===linked.id);
          if(index>=visibleCount){visibleCount=index+1;renderQuestions();}
          requestAnimationFrame(()=>{
            const target=Array.from(list.querySelectorAll("[data-question-id]")).find(b=>b.dataset.questionId===linked.id);
            if(target)target.scrollIntoView({behavior:"auto",block:"center"});
          });
        }
      }
    }catch(error){
      // The static 300-question catalog stays accessible even if JS/JSON fails.
      catalogNotice('Не удалось загрузить вопросы. Проверьте соединение и нажмите «Повторить загрузку».');
      console.error("NUMI_MOMENT_CATALOG",error);
    }
  }
  if(catalogRetry)catalogRetry.addEventListener("click",async()=>{
    if(catalogRetry.disabled)return;
    catalogRetry.disabled=true;
    try{
      if(catalog){if(catalogStatus)catalogStatus.hidden=true;await verifySales();void verifyOwner();}
      else await start();
    }finally{catalogRetry.disabled=false;}
  });
  void start();
})();
