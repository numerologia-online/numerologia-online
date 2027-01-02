(() => {
  'use strict';
  const $ = id => document.getElementById(id);
  const number = new Intl.NumberFormat('ru-RU');
  const money = kop => (Number(kop || 0) / 100).toLocaleString('ru-RU', {maximumFractionDigits: 2}) + ' ₽';
  const base = '/api/numi-partners.php';
  const date = d => new Intl.DateTimeFormat('sv-SE', {timeZone: 'Europe/Samara', year:'numeric', month:'2-digit', day:'2-digit'}).format(d);
  const today = new Date();
  const start = new Date(today); start.setUTCDate(start.getUTCDate() - 29);
  $('from').value = date(start); $('to').value = date(today);
  function status(message, error = false) {
    $('status').textContent = message;
    $('status').className = error ? 'status error' : 'status';
  }
  async function request(path, init) {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 12000);
    try {
      const response = await fetch(base + path, {credentials: 'same-origin', cache: 'no-store', signal: controller.signal, ...init});
      let data = null; try { data = await response.json(); } catch (_) {}
      if (!response.ok || !data?.ok) throw new Error(
        ({OWNER_LOGIN_REQUIRED: 'Сначала войдите в основную аналитику под аккаунтом владельца.',
          PARTNERS_NOT_INSTALLED: 'Партнёрская база ещё не установлена на сервере.',
          CODE_EXISTS: 'Такой код уже существует. Придумайте другой.',
          BAD_RANGE: 'Проверьте даты.', INVALID_PARTNER: 'Проверьте имя и процент.', INVALID_PAYOUT: 'Проверьте сумму выплаты.', PAYOUT_EXCEEDS_BALANCE: 'Сумма превышает текущий остаток. Обновите статистику.', PAYOUT_KEY_CONFLICT: 'Запись уже существует. Проверьте историю.'})[data?.error] ||
          'Нет ответа сервера: ' + response.status
      );
      return data;
    } finally { clearTimeout(timeout); }
  }
  function cell(tr, value) { const td = document.createElement('td'); td.textContent = value; tr.append(td); return td; }
  async function copy(text, button) {
    try { await navigator.clipboard.writeText(text); button.textContent = 'Скопировано'; }
    catch (_) { window.prompt('Скопируйте ссылку:', text); }
  }
  function render(data) {
    const body = $('rows'); body.replaceChildren();
    for (const p of data.partners) {
      const tr = document.createElement('tr'), td = document.createElement('td');
      const name = document.createElement('div');
      name.className = 'name'; name.textContent = p.label + (p.active ? '' : ' (отключён)');
      const link = p.url;
      const anchor = document.createElement('a');
      anchor.className = 'link'; anchor.href = link; anchor.textContent = link;
      anchor.rel = 'noreferrer'; anchor.target = '_blank';
      const button = document.createElement('button');
      button.type = 'button'; button.className = 'secondary small-button';
      button.textContent = 'Копировать'; button.addEventListener('click', () => copy(link, button));
      const telegramButton = document.createElement('button');
      telegramButton.type = 'button'; telegramButton.className = 'secondary small-button';
      telegramButton.textContent = 'Ссылка в Telegram';
      const partnerId = new URL(link).searchParams.get('id');
      telegramButton.disabled = !/^[1-9][0-9]{5,14}$/.test(partnerId || '');
      telegramButton.addEventListener('click', () => copy('https://t.me/Numerologiaonline_bot?startapp=p_' + partnerId, telegramButton));
      const info = document.createElement('div'); info.className = 'hint'; info.textContent = 'Комиссия ' + p.rate_bps / 100 + '%';
      const view=document.createElement('button');
      view.type='button'; view.className='secondary small-button'; view.textContent='Ссылка для блогера';
      const share=document.createElement('div'); share.className='hint';
      const getView=async rotate=>{
        view.disabled=true;
        try {
          const result=await request('?action=view_link',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({code:p.code,rotate})});
          const field=document.createElement('input'); field.readOnly=true; field.value=result.url;
          field.addEventListener('focus',()=>field.select());
          const cp=document.createElement('button'); cp.type='button';cp.className='secondary small-button';cp.textContent='Копировать личную ссылку';cp.onclick=()=>copy(result.url,cp);
          const reset=document.createElement('button');reset.type='button';reset.className='secondary small-button';reset.textContent='Заменить ссылку';
          reset.onclick=()=>{if(window.confirm('Старая ссылка перестанет работать. Заменить?'))getView(true);};
          share.replaceChildren(field,cp,reset);
        }catch(e){status(e.message,true);}finally{view.disabled=false;}
      };
      view.onclick=()=>getView(false);
      const settlement=document.createElement('div'); settlement.className='settlement';
      const ready=Number.isSafeInteger(p.available_kopeks);
      for(const [label,value] of [['Всего заработано',p.total_commission_kopeks],['Уже выплачено',p.paid_out_kopeks],['К выплате',p.available_kopeks]]){
        const line=document.createElement('div');line.textContent=label+': '+(ready?money(value):'Недоступно');settlement.append(line);
      }
      if(p.overpaid_kopeks>0){const line=document.createElement('div');line.className='error';line.textContent='Переплата после возвратов: '+money(p.overpaid_kopeks);settlement.append(line);}
      const mark=document.createElement('button');mark.type='button';mark.className='small-button';mark.textContent='Отметить выплату';mark.disabled=!ready||p.available_kopeks<=0;
      mark.onclick=async()=>{
        const input=window.prompt('Введите сумму уже выполненного перевода (рубли):',String(p.available_kopeks/100));
        if(input===null)return;
        const raw=input.trim().replace(',','.');
        if(!/^\d{1,10}(?:\.\d{1,2})?$/.test(raw)){status('Введите сумму в рублях, например 250,50.',true);return;}
        const [rub,kop='']=raw.split('.');
        const amount=Number(rub)*100+Number(kop.padEnd(2,'0'));
        if(!Number.isSafeInteger(amount)||amount<=0||amount>p.available_kopeks){status('Сумма должна быть больше нуля и не превышать остаток.',true);return;}
        if(!window.confirm('Подтвердите, что вы уже перевели '+money(amount)+' партнёру '+p.label+'. Записать выплату? Деньги автоматически не отправляются.'))return;
        mark.disabled=true;
        const key=Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>b.toString(16).padStart(2,'0')).join('');
        try{
          await request('?action=record_payout',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({code:p.code,amount_kopeks:amount,request_key:key})});
          await load();status('Выплата '+money(amount)+' записана.');
        }catch(e){status(e.message+'. Перед повтором обновите страницу и проверьте историю выплат.',true);}
      };
      const history=document.createElement('button');history.type='button';history.className='secondary small-button';history.textContent='История выплат';
      const historyBox=document.createElement('div');historyBox.className='hint';
      history.onclick=async()=>{
        if(historyBox.childNodes.length){historyBox.replaceChildren();return;}
        history.disabled=true;
        try{
          const d=await request('?action=payout_history',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({code:p.code})});
          const caption=document.createElement('div');caption.textContent=d.payouts.length?'Последние 20 выплат':'Выплат пока нет';historyBox.append(caption);
          for(const row of d.payouts){const line=document.createElement('div');line.textContent=row.recorded_at+' · '+money(row.amount_kopeks);historyBox.append(line);}
        }catch(e){status(e.message,true);}finally{history.disabled=false;}
      };
      settlement.append(mark,history,historyBox);
      td.append(name, anchor, info, button, telegramButton, view, share, settlement); tr.append(td);
      for (const value of [p.clicks, p.unique_links, p.registrations, p.accounts, p.buyers, p.paid_orders])
        cell(tr, number.format(Number(value)));
      cell(tr, money(p.revenue_kopeks));
      cell(tr, money(p.commission_kopeks));
      body.append(tr);
    }
    if (!data.partners.length) {
      const tr = document.createElement('tr'), td = document.createElement('td');
      td.colSpan = 9; td.textContent = 'Партнёров пока нет. Создайте первую ссылку выше.';
      tr.append(td); body.append(tr);
    }
    status('Данные обновлены. Период: ' + data.from + ' — ' + data.to + '.');
  }
  async function load() {
    status('Загружаем…');
    try {
      const params = new URLSearchParams({action: 'partners', from: $('from').value, to: $('to').value});
      render(await request('?' + params));
    } catch (e) { status(e.message || 'Ошибка загрузки', true); }
  }
  $('filter').addEventListener('submit', event => { event.preventDefault(); load(); });
  $('create').addEventListener('submit', async event => {
    event.preventDefault(); const button = event.submitter; button.disabled = true;
    const rate = Number($('partner-rate').value);
    $('new-link').textContent = '';
    try {
      if (!Number.isFinite(rate) || rate < 0 || rate > 50) throw new Error('Неверная комиссия.');
      const data = await request('?action=create', {
        method: 'POST', headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({label: $('partner-name').value.trim(), rate_bps: Math.round(rate * 100)})
      });
      const link = document.createElement('a'); link.href = data.url; link.textContent = data.url;
      link.target = '_blank'; link.rel = 'noreferrer';
      const copyButton = document.createElement('button');
      copyButton.className = 'secondary small-button'; copyButton.type = 'button';
      copyButton.textContent = 'Копировать ссылку';
      copyButton.addEventListener('click', () => copy(data.url, copyButton));
      $('new-link').append('Ссылка создана: ', link, ' ', copyButton);
      await load();
    } catch (e) { $('new-link').textContent = e.message; }
    finally { button.disabled = false; }
  });
  load();
})();

