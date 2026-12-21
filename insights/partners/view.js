(() => {
  'use strict';
  const $=id=>document.getElementById(id);
  const key=location.hash.slice(1);
  const number=new Intl.NumberFormat('ru-RU');
  const money=new Intl.NumberFormat('ru-RU',{style:'currency',currency:'RUB'});
  async function load(){
    $('reload').disabled=true;
    $('status').textContent='Загружаем статистику…';
    $('report').hidden=true;
    try{
      if(!/^[a-f0-9]{64}$/.test(key))throw Error('Откройте личную ссылку, полученную от владельца сайта.');
      const r=await fetch('/api/numi-partners.php?action=partner_view',{method:'POST',credentials:'omit',cache:'no-store',headers:{'Content-Type':'application/json'},body:JSON.stringify({key})});
      if(r.status===404)throw Error('Личная ссылка недействительна. Запросите новую у владельца сайта.');
      if(!r.ok)throw Error('Не удалось загрузить статистику. Попробуйте обновить страницу.');
      const d=await r.json();if(!d.ok)throw Error('Не удалось загрузить статистику.');
      $('name').textContent=d.name;
      for(const field of ['clicks','registrations','buyers','paid_orders'])$(field).textContent=number.format(d[field]);
      if(!['commission_kopeks','paid_out_kopeks','available_kopeks','overpaid_kopeks'].every(k=>Number.isSafeInteger(d[k]))||!Array.isArray(d.payouts))throw Error('Данные о выплатах недоступны. Обновите страницу.');
      $('commission').textContent=money.format(d.commission_kopeks/100);
      $('paid_out').textContent=money.format(d.paid_out_kopeks/100);
      $('available').textContent=money.format(d.available_kopeks/100);
      $('adjustment').hidden=!d.overpaid_kopeks;
      $('adjustment').textContent=d.overpaid_kopeks?'Переплата после возвратов: '+money.format(d.overpaid_kopeks/100)+'. Будет учтена в следующих начислениях.':'';
      $('payouts').replaceChildren();
      const caption=document.createElement('small');caption.textContent=d.payouts.length?'Последние 20 выплат (время Самары)':'Выплат пока нет';$('payouts').append(caption);
      for(const row of d.payouts){const line=document.createElement('p');line.textContent=row.recorded_at+' · '+money.format(row.amount_kopeks/100);$('payouts').append(line);}
      $('link').value=d.url;$('status').textContent='Данные обновлены';$('report').hidden=false;
    }catch(e){$('status').textContent=e.message;}finally{$('reload').disabled=false;}
  }
  $('reload').onclick=load;
  $('copy').onclick=async()=>{try{await navigator.clipboard.writeText($('link').value);$('copy').textContent='Скопировано';}catch(_){$('link').select();}};
  load();
})();