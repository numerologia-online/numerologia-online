(() => {
  'use strict';
  const api='/api/numi-monthly-magazine.php';
  const $=id=>document.getElementById(id);
  const state=$('state'),title=$('state-title'),message=$('state-text'),actions=$('state-actions');
  let payload=null,pdfPromise=null;
  function showState(heading,text,links=[]){
    state.classList.remove('hidden');$('journal').classList.add('hidden');
    title.textContent=heading;message.textContent=text;actions.replaceChildren();
    for(const l of links){const a=document.createElement('a');a.className='button '+(l.alt?'alt':'');a.href=l.href;a.textContent=l.title;actions.appendChild(a);}
  }
  async function request(open=false) {
    const r=await fetch(api,{method:open?'POST':'GET',credentials:'same-origin',cache:'no-store',headers:open?{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'}:{'Accept':'application/json'},body:open?'{}':undefined});
    let data;try{data=await r.json();}catch(_){throw new Error('Сервис временно недоступен.');}
    if(!r.ok||data.ok!==true){if(r.status===401)return {state:'login_required'};throw new Error('Не удалось проверить доступ. Попробуйте позже.');}
    return data;
  }
  function button(label,callback) {
    const b=document.createElement('button');b.type='button';b.className='button';b.textContent=label;b.addEventListener('click',callback);actions.replaceChildren(b);return b;
  }
  async function openJournal() {
    showState('Открываем ваш журнал','Закрепляем один разбор на январь за датой из личного кабинета.');
    try{handle(await request(true));}catch(e){showState('Не удалось открыть журнал',e.message||'Попробуйте позже.');}
  }
  function handle(data){
    switch(data.state){
      case 'login_required':
        showState('Нужно войти в личный кабинет','Войдите на сайте через Telegram или почту, затем откройте журнал снова.',[{title:'Войти в личный кабинет',href:'/'}]);return;
      case 'premium_required':
        showState('Доступно только по подписке 990 рублей','Личный разбор месяца доступен только при активной подписке «Клуб Премиум» за 990 рублей.',[{title:'Оформить премиум-подписку',href:'/#numi-club-plan-list'}]);return;
      case 'not_yet_available':
        showState('Откроется 1 января 2027 года','Персональные январские журналы станут доступны подписчикам «Клуб Премиум» с первого января.');return;
      case 'birth_required':
        showState('Укажите дату рождения','Введите дату рождения в личном кабинете и сохраните её. Журнал будет создан только для этой даты.',[{title:'Перейти в личный кабинет',href:'/'}]);return;
      case 'ready_to_open':
        showState('Ваш январский журнал','Один личный разбор за месяц по дате рождения, сохранённой в личном кабинете.');
        button('Открыть личный разбор января',openJournal);return;
      case 'open':
        if(!Array.isArray(data.chapters)||data.chapters.length!==10)throw new Error('Не удалось загрузить главы.');
        payload=data;render();return;
      default:showState('Временно недоступно','Пожалуйста, попробуйте открыть журнал позже.');
    }
  }
  function render(){
    state.classList.add('hidden');$('journal').classList.remove('hidden');
    const who=(payload.name?payload.name+' · ':'')+'Дата рождения '+payload.birth_date;
    $('recipient').textContent='Подготовлено лично для вас · '+who;
    $('journal-meta').textContent='Январь 2027 · '+who+' · 10 глав · Один закреплённый разбор за месяц';
    const toc=$('toc'),host=$('chapters');toc.replaceChildren();host.replaceChildren();
    payload.chapters.forEach((c,i)=>{
      const li=document.createElement('li'),a=document.createElement('a'),num=document.createElement('span');
      num.className='num';num.textContent=String(i+1).padStart(2,'0');a.href='#chapter-'+(i+1);a.append(num,document.createTextNode(c.title));
      li.append(a);toc.append(li);
      const section=document.createElement('section');section.className='chapter';section.id='chapter-'+(i+1);
      const label=document.createElement('div');label.className='n';label.textContent='ГЛАВА '+(i+1);
      const heading=document.createElement('h2');heading.textContent=c.title;section.append(label,heading);
      String(c.text).split(/\n\s*\n/).filter(Boolean).forEach(part=>{const p=document.createElement('p');p.textContent=part.replace(/\s*\n\s*/g,' ');section.append(p);});
      host.append(section);
    });
  }
  function loadScript(src){
    return new Promise((resolve,reject)=>{
      const existing=document.querySelector('script[src="'+src+'"]');
      if(existing){if(existing.dataset.loaded==='1')return resolve();existing.addEventListener('load',resolve,{once:true});existing.addEventListener('error',reject,{once:true});return;}
      const sc=document.createElement('script');sc.src=src;sc.async=true;
      sc.addEventListener('load',()=>{sc.dataset.loaded='1';resolve();},{once:true});
      sc.addEventListener('error',reject,{once:true});document.head.append(sc);
    });
  }
  async function pdfMake(){
    if(window.pdfMake)return window.pdfMake;
    if(!pdfPromise)pdfPromise=loadScript('https://cdn.jsdelivr.net/npm/pdfmake@0.2/build/pdfmake.min.js')
      .then(()=>loadScript('https://cdn.jsdelivr.net/npm/pdfmake@0.2/build/vfs_fonts.js'))
      .then(()=>window.pdfMake);
    return pdfPromise;
  }
  function paragraphBlocks(text){return String(text).split(/\n\s*\n/).filter(Boolean).map(p=>({text:p.replace(/\s*\n\s*/g,' '),style:'body',margin:[0,0,0,13]}));}
  async function savePdf(event){
    if(!payload)return;
    const btn=event.currentTarget,old=btn.textContent;btn.disabled=true;btn.textContent='Готовим PDF…';
    try{
      const pdf=await pdfMake();if(!pdf)throw new Error('Модуль PDF недоступен');
      const name=(payload.name||'').trim();
      const content=[
        {text:'НУМЕРОЛОГИЯ ОНЛАЙН',style:'brand',margin:[0,44,0,75]},
        {text:'Личный разбор\nмесяца',style:'coverTitle',margin:[0,0,0,28]},
        {text:'ЯНВАРЬ 2027',style:'coverMonth',margin:[0,0,0,34]},
        {text:'Деньги · Любовь · Работа · Возможности · Важные решения',style:'tagline',margin:[0,0,0,72]},
        {text:'Подготовлено лично для вас'+(name?' · '+name:'')+'\nДата рождения '+payload.birth_date,style:'recipient',pageBreak:'after'},
        {text:'Содержание',style:'chapterTitle',margin:[0,10,0,22]},
        ...payload.chapters.map((c,i)=>({text:(i+1)+'. '+c.title,style:'toc',margin:[0,0,0,13]})),
      ];
      payload.chapters.forEach((c,i)=>{
        content.push({text:'ГЛАВА '+(i+1),style:'chapterKicker',pageBreak:'before'});
        content.push({text:c.title,style:'chapterTitle',margin:[0,5,0,22]});
        content.push(...paragraphBlocks(c.text));
      });
      const doc={
        pageSize:'A4',pageMargins:[53,62,53,60],content,
        background:(page,size)=>page===1?{canvas:[{type:'rect',x:20,y:20,w:size.width-40,h:size.height-40,lineColor:'#b99a62',lineWidth:1}]}:undefined,
        styles:{
          brand:{fontSize:12,bold:true,alignment:'center',color:'#9b7948',characterSpacing:2},
          coverTitle:{fontSize:38,color:'#21473f',alignment:'center',bold:false,lineHeight:1.2},
          coverMonth:{fontSize:19,alignment:'center',color:'#a47f43',characterSpacing:2},
          tagline:{fontSize:10,alignment:'center',color:'#627771'},
          recipient:{fontSize:11,alignment:'center',color:'#456057',lineHeight:1.7},
          chapterKicker:{fontSize:10,color:'#a47f43',characterSpacing:1.4},
          chapterTitle:{fontSize:23,color:'#21473f',bold:false,lineHeight:1.25},
          toc:{fontSize:13,color:'#21473f'},body:{fontSize:11.5,lineHeight:1.5,color:'#293e36',alignment:'justify'}
        },
        defaultStyle:{font:'Roboto'},
        footer:(current,total)=>({text:current+' / '+total+' · '+payload.birth_date+' · Нумерология онлайн',alignment:'center',fontSize:8,color:'#8b8b83',margin:[0,17,0,0]}),
        info:{title:'Личный разбор месяца, январь 2027',author:'Нумерология онлайн',subject:'Персональный журнал'}
      };
      pdf.createPdf(doc).download('Личный-разбор-январь-2027.pdf');
    }catch(error){alert('Не удалось скачать PDF. Попробуйте ещё раз или воспользуйтесь печатью страницы и сохранением в PDF.');}
    finally{btn.disabled=false;btn.textContent=old;}
  }
  $('download-pdf').addEventListener('click',savePdf);
  $('download-pdf-bottom').addEventListener('click',savePdf);
  request().then(handle).catch(()=>showState('Временно недоступно','Не удалось проверить подписку. Попробуйте позже.'));
})();