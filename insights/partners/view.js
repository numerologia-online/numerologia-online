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
      $('commission').textContent=money.format(d.commission_kopeks/100);
      $('link').value=d.url;$('status').textContent='Данные обновлены';$('report').hidden=false;
    }catch(e){$('status').textContent=e.message;}finally{$('reload').disabled=false;}
  }
  $('reload').onclick=load;
  $('copy').onclick=async()=>{try{await navigator.clipboard.writeText($('link').value);$('copy').textContent='Скопировано';}catch(_){$('link').select();}};
  load();
})();