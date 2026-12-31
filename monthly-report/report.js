(() => {
  'use strict';
  const api='/api/numi-monthly-magazine.php';
  const $=id=>document.getElementById(id);
  const state=$('state'),title=$('state-title'),message=$('state-text'),actions=$('state-actions');
  let payload=null,pdfPromise=null,autoOpenRequested=false;
  const monthNom=['','январь','февраль','март','апрель','май','июнь','июль','август','сентябрь','октябрь','ноябрь','декабрь'];
  const monthAcc=['','январь','февраль','март','апрель','май','июнь','июль','август','сентябрь','октябрь','ноябрь','декабрь'];
  function setMonth(year,month){
    if(year!==2027||month<1||month>12)return;
    $('cover-month').textContent=(monthNom[month]+' '+year).toUpperCase();
    $('letter-heading').textContent='Ваше письмо на '+monthAcc[month];
  }
  // Initial label follows the site's Moscow calendar; server response is authoritative.
  const initialParts=new Intl.DateTimeFormat('en-US',{timeZone:'Europe/Moscow',year:'numeric',month:'numeric'}).formatToParts(new Date());
  const initialYear=Number(initialParts.find(x=>x.type==='year')?.value);
  const initialMonth=Number(initialParts.find(x=>x.type==='month')?.value);
  if(initialYear===2027)setMonth(initialYear,initialMonth);
  function showState(heading,text,links=[]){
    state.classList.remove('hidden');$('journal').classList.add('hidden');
    title.textContent=heading;message.textContent=text;actions.replaceChildren();
    for(const l of links){const a=document.createElement('a');a.className='button '+(l.alt?'alt':'');a.href=l.href;a.textContent=l.title;actions.appendChild(a);}
  }
  async function request(open=false,ownerBirthDate=null) {
    const r=await fetch(api,{method:open?'POST':'GET',credentials:'same-origin',cache:'no-store',headers:open?{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'}:{'Accept':'application/json'},body:open?JSON.stringify(ownerBirthDate?{owner_birth_date:ownerBirthDate}:{}):undefined});
    let data;try{data=await r.json();}catch(_){throw new Error('Сервис временно недоступен.');}
    if(!r.ok||data.ok!==true){if(r.status===401)return {state:'login_required'};throw new Error('Не удалось проверить доступ. Попробуйте позже.');}
    return data;
  }
  function button(label,callback) {
    const b=document.createElement('button');b.type='button';b.className='button';b.textContent=label;b.addEventListener('click',callback);actions.replaceChildren(b);return b;
  }
  async function openJournal() {
    showState('Открываем ваш журнал','Закрепляем один разбор на месяц за датой из личного кабинета.');
    try{handle(await request(true));}catch(e){showState('Не удалось открыть журнал',e.message||'Попробуйте позже.');}
  }
  let countdownTimer=null;
function showCountdown(){
  if(countdownTimer)clearInterval(countdownTimer);
  showState('Ваше письмо на январь','');
  const opens=Date.parse('2027-01-01T00:00:00+03:00');
  function tick(){
    const seconds=Math.max(0,Math.ceil((opens-Date.now())/1000));
    if(!seconds){
      if(countdownTimer)clearInterval(countdownTimer);
      countdownTimer=null;
      request().then(handle).catch(()=>showState('Временно недоступно','Не удалось проверить подписку. Попробуйте позже.'));
      return;
    }
    const d=Math.floor(seconds/86400),h=Math.floor(seconds%86400/3600),m=Math.floor(seconds%3600/60),s=seconds%60;
    message.textContent='С вашей подпиской вы увидите письмо с полным разбором вашего месяца через: '+(d?d+' д. ':'')+h+' ч. '+m+' мин. '+s+' сек.';
  }
  tick();
  if(Date.now()<opens)countdownTimer=setInterval(tick,1000);
}
function handle(data){
    if(data.calendar_year&&data.calendar_month)setMonth(data.calendar_year,data.calendar_month);
    switch(data.state){
      case 'login_required':
        showState('Личный разбор месяца','Полный разбор открывается раз в месяц только при наличии подписки Премиум за 990 рублей.',[{title:'Оформить подписку Премиум',href:'/?monthly_premium=1'},{title:'Войти в личный кабинет',href:'/',alt:true}]);return;
      case 'premium_required':
        showState('Личный разбор месяца','Полный разбор открывается раз в месяц только при наличии подписки Премиум за 990 рублей.',[{title:'Оформить подписку Премиум',href:'/?monthly_premium=1'}]);return;
      case 'not_yet_available':
        if(data.opens_on==='2027-01-01'){showCountdown();return;}
showState('Письмо готовится','Пожалуйста, загляните немного позже.');return;
      case 'content_pending':
        showState('Письмо готовится','Пожалуйста, загляните немного позже.');return;
      case 'birth_required':
        showState('Укажите дату рождения','Введите дату рождения в личном кабинете и сохраните её. Журнал будет создан только для этой даты.',[{title:'Перейти в личный кабинет',href:'/'}]);return;
      case 'ready_to_open':
        if(autoOpenRequested){showState('Не удалось открыть журнал','Попробуйте обновить страницу.');return;}
        autoOpenRequested=true;void openJournal();return;
      case 'open':
        if(!Array.isArray(data.chapters)||data.chapters.length!==10)throw new Error('Не удалось загрузить главы.');
        payload=data;render();void createMonthlyPdf().catch(()=>{});return;
      default:showState('Временно недоступно','Пожалуйста, попробуйте открыть журнал позже.');
    }
  }
  function render(){
    state.classList.add('hidden');$('journal').classList.remove('hidden');
    const who=(payload.name?payload.name+' · ':'')+'Дата рождения '+payload.birth_date;
    $('recipient').textContent='Подготовлено лично для вас · '+who;
    $('journal-meta').textContent=payload.month+' · '+who+' · 10 глав · Один закреплённый разбор за месяц';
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
      sc.addEventListener('error',error=>{sc.remove();reject(error);},{once:true});document.head.append(sc);
    });
  }
  async function pdfMake(){
    if(!pdfPromise)pdfPromise=(async()=>{
      if(!window.pdfMake || !window.pdfMake.createPdf)
        await loadScript('https://cdn.jsdelivr.net/npm/pdfmake@0.2/build/pdfmake.min.js');
      const engine=window.pdfMake;
      if(!engine)throw new Error('Модуль PDF недоступен');
      if(typeof engine.addVirtualFileSystem==='function'){
        const original=engine.addVirtualFileSystem;
        engine.addVirtualFileSystem=function(fonts){
          engine.monthlyStandardVfs=fonts;
          return original.call(this,fonts);
        };
        try{await loadScript('https://cdn.jsdelivr.net/npm/pdfmake@0.2/build/vfs_fonts.js?monthly-journal=1');}
        finally{engine.addVirtualFileSystem=original;}
      }else{
        await loadScript('https://cdn.jsdelivr.net/npm/pdfmake@0.2/build/vfs_fonts.js?monthly-journal=1');
        engine.monthlyStandardVfs=engine.vfs;
      }
      if(!engine.monthlyStandardVfs || !engine.monthlyStandardVfs['Roboto-Regular.ttf'])throw new Error('Не удалось загрузить шрифты PDF');
      return engine;
    })();
    return pdfPromise;
  }
  function paragraphBlocks(text){return String(text).split(/\n\s*\n/).filter(Boolean).map(p=>({text:p.replace(/\s*\n\s*/g,' '),style:'body',margin:[0,0,0,13]}));}
  async function assetDataUrl(path){
    const response=await fetch(path,{cache:'force-cache'});
    if(!response.ok)throw new Error('Не удалось загрузить оформление PDF');
    const blob=await response.blob();
    return new Promise((resolve,reject)=>{
      const reader=new FileReader();reader.onload=()=>resolve(reader.result);
      reader.onerror=()=>reject(new Error('Не удалось загрузить оформление PDF'));
      reader.readAsDataURL(blob);
    });
  }
  let preparedPdf=null, preparingPdf=null, preparedUrl=null;
  async function createMonthlyPdf(){
    if(preparedPdf)return preparedPdf;
    if(preparingPdf)return preparingPdf;
    preparingPdf=(async()=>{
      const pdf=await pdfMake();if(!pdf)throw new Error('Модуль PDF недоступен');
      const february=payload.calendar_year===2027 && payload.calendar_month===2;
      const march=payload.calendar_year===2027 && payload.calendar_month===3;
      const april=payload.calendar_year===2027 && payload.calendar_month===4;
      const lightCover=february||march||april;
      const [coverImage,pageImage,serifData]=await Promise.all([
        assetDataUrl(april?'/monthly-report/assets/april-2027-cover.jpg':march?'/monthly-report/assets/march-2027-cover.jpg':february?'/monthly-report/assets/february-2027-cover.jpg':'/monthly-report/assets/january-2027-cover-light.jpg'),
        assetDataUrl(april?'/monthly-report/assets/april-2027-page.jpg':march?'/monthly-report/assets/march-2027-page.jpg':february?'/monthly-report/assets/february-2027-page.jpg':'/monthly-report/assets/january-2027-page-light.jpg'),
        assetDataUrl('/monthly-report/assets/january-serif.ttf')
      ]);
      const monthlyFonts={
        Roboto:{normal:'Roboto-Regular.ttf',bold:'Roboto-Medium.ttf',italics:'Roboto-Italic.ttf',bolditalics:'Roboto-MediumItalic.ttf'},
        Storybook:{normal:'january-serif.ttf',bold:'january-serif.ttf',italics:'january-serif.ttf',bolditalics:'january-serif.ttf'}
      };
      const monthlyVfs={...pdf.monthlyStandardVfs,'january-serif.ttf':serifData.split(',')[1]};
      const rawName=(payload.name||'').trim();
      const name=/^(пользователь|user)$/i.test(rawName)?'':rawName;
      const content=[
        {text:'НУМЕРОЛОГИЯ ОНЛАЙН',style:'brand',margin:lightCover?[0,10,0,26]:[0,25,0,50]},
        {text:'Личный разбор\nмесяца',style:'coverTitle',margin:lightCover?[0,0,0,12]:[0,0,0,22]},
        {text:payload.month.toUpperCase(),style:'coverMonth',margin:lightCover?[0,0,0,12]:[0,0,0,22]},
        {text:'Деньги · Любовь · Работа\nВозможности · Важные решения',style:'tagline',margin:lightCover?[0,0,0,12]:[0,0,0,20]},
        {text:'Подготовлено лично для вас'+(name?' · '+name:'')+'\nДата рождения '+payload.birth_date,style:'recipient',pageBreak:'after'},
        {text:'Содержание',style:'tocTitle',alignment:'center',margin:[0,10,0,18]},
        {canvas:[{type:'line',x1:110,y1:0,x2:369,y2:0,lineWidth:0.7,lineColor:'#c7a96e'}],margin:[0,0,0,14]},
        {table:{
          widths:[38,'*'],
          body:payload.chapters.map((c,i)=>[
            {text:String(i+1).padStart(2,'0'),style:'tocNumber'},
            {text:c.title,style:'toc'}
          ]),
          dontBreakRows:true
        },layout:{
          hLineWidth:(i,node)=>(i===0||i===node.table.body.length)?0:0.45,
          hLineColor:()=> '#e0d1b3',
          vLineWidth:()=>0,
          paddingLeft:i=>i===0?0:4,
          paddingRight:i=>i===0?6:0,
          paddingTop:()=>7,
          paddingBottom:()=>7
        }},
      ];
      payload.chapters.forEach((c,i)=>{
        content.push({stack:[
          {text:'ГЛАВА '+(i+1),style:'chapterKicker',margin:[0,22,0,0]},
          {text:c.title,style:'chapterTitle',margin:[0,5,0,22]}
        ],unbreakable:true,...(i===0?{pageBreak:'before'}:{})});
        content.push(...paragraphBlocks(c.text));
      });
      const doc={
        pageSize:'A4',pageMargins:april?[58,80,58,230]:[58,80,58,90],content,
        images:{cover:coverImage,interior:pageImage},
        background:(page,size)=>({image:page===1?'cover':'interior',width:size.width,height:size.height}),
        styles:{
          brand:{font:'Storybook',fontSize:17,alignment:'center',color:lightCover?'#153b48':'#f5dfac',characterSpacing:2},
          coverTitle:{font:'Storybook',fontSize:38,color:lightCover?'#153b48':'#fff5df',alignment:'center',bold:false,lineHeight:1.2},
          coverMonth:{font:'Storybook',fontSize:29,alignment:'center',color:lightCover?'#153b48':'#f2d394',characterSpacing:2},
          tagline:{fontSize:21,bold:true,alignment:'center',color:lightCover?'#153b48':'#ffffff',lineHeight:1.25},
          recipient:{fontSize:lightCover?18:22,bold:true,alignment:'center',color:lightCover?'#153b48':'#ffffff',lineHeight:1.35},
          tocTitle:{font:'Storybook',fontSize:40,color:'#173e43',lineHeight:1.2},
          chapterKicker:{fontSize:19,color:'#a47f43',characterSpacing:1.4},
          chapterTitle:{font:'Storybook',fontSize:33,color:'#173e43',bold:false,lineHeight:1.25},
          tocNumber:{fontSize:22,bold:true,color:'#aa803e'},
          toc:{fontSize:22,color:'#21473f'},body:{fontSize:24,lineHeight:1.4,color:'#293e36',alignment:'left'}
        },
        defaultStyle:{font:'Roboto'},
        footer:(current,total)=>current===1?({text:'Всего страниц: '+total,alignment:'center',fontSize:12,bold:true,color:'#164334',...((march||april)?{background:'#fff9e8'}:{}),margin:[0,17,0,0]}):({text:current+' / '+total+' · Нумерология онлайн',alignment:'center',fontSize:10,color:'#8b8b83',margin:[0,17,0,0]}),
        info:{title:'Личный разбор месяца, '+payload.month,author:'Нумерология онлайн',subject:'Персональный журнал'}
      };
      const blob=await new Promise((resolve,reject)=>{
        const timeout=setTimeout(()=>reject(new Error('PDF готовится слишком долго')),60000);
        try{
          pdf.createPdf(doc, undefined, monthlyFonts, monthlyVfs).getBlob(result=>{
            clearTimeout(timeout);
            if(!result || !result.size)reject(new Error('Файл PDF пуст'));
            else resolve(result);
          });
        }catch(error){clearTimeout(timeout);reject(error);}
      });
      return blob;
    })();
    try{preparedPdf=await preparingPdf;return preparedPdf;}
    catch(error){pdfPromise=null;throw error;}
    finally{preparingPdf=null;}
  }
  function telegramInitData(){
    const direct=window.Telegram?.WebApp?.initData;
    if(typeof direct==='string'&&direct)return direct;
    try{return new URLSearchParams(window.location.hash.replace(/^#/, '')).get('tgWebAppData')||'';}
    catch(_){return '';}
  }
  function botStatus(text){
    for(const id of ['pdf-bot-status','pdf-bot-status-bottom'])$(id).textContent=text;
  }
  async function savePdf(event){
    if(!payload)return;
    const btn=event.currentTarget,old=btn.textContent;btn.disabled=true;btn.textContent='Готовим PDF…';
    try{
      const blob=await createMonthlyPdf();
      if(!preparedUrl)preparedUrl=URL.createObjectURL(blob);
      const filename='Личный-разбор-'+monthNom[payload.calendar_month]+'-'+payload.calendar_year+'.pdf';
      const file=new File([blob],filename,{type:'application/pdf'});
      const {openFullReportPdfPanel}=await import('/pro/full-report-pdf-panel.js?v=life-pdf-single-save-20261116');
      openFullReportPdfPanel({file,url:preparedUrl,filename});
    }catch(error){alert('Не удалось подготовить PDF. Проверьте соединение и попробуйте ещё раз.');}
    finally{btn.disabled=false;btn.textContent=old;}
  }
  async function sendPdfToBot(event){
    if(!payload)return;
    const signed=telegramInitData();
    if(!signed){botStatus('Чтобы отправить разбор в бот, откройте сайт через нашего Telegram-бота.');return;}
    const btn=event.currentTarget,old=btn.textContent;
    btn.disabled=true;btn.textContent='Готовим PDF…';botStatus('');
    try{
      const blob=await createMonthlyPdf();
      btn.textContent='Отправляем PDF…';
      const response=await fetch('/api/numi-monthly-send-bot.php',{
        method:'POST',credentials:'same-origin',cache:'no-store',
        headers:{'Content-Type':'application/pdf','X-Monthly-Bot':'1','X-Telegram-Init-Data':signed},
        body:blob
      });
      let result=null;try{result=await response.json();}catch(_){}
      if(!response.ok||result?.ok!==true){
        if(result?.error==='TELEGRAM')throw new Error('TELEGRAM');
        throw new Error('DELIVERY');
      }
      botStatus('PDF отправлен в бот. Откройте чат с ботом, чтобы скачать файл.');
    }catch(error){
      botStatus(error?.message==='TELEGRAM'
        ?'Не удалось подтвердить Telegram. Откройте сайт через нашего бота и попробуйте ещё раз.'
        :'Не удалось отправить PDF в бот. Откройте чат с ботом, нажмите «Начать» и попробуйте ещё раз.');
    }finally{btn.disabled=false;btn.textContent=old;}
  }
  async function showMonthCalendar(event){
    if(!payload)return;
    const button=event.currentTarget,host=$('month-calendar');
    if(!host.classList.contains('hidden')){
      host.classList.add('hidden');
      button.setAttribute('aria-expanded','false');
      return;
    }
    const parts=String(payload.birth_date||'').match(/^(\d{2})\.(\d{2})\.(\d{4})$/);
    if(!parts){alert('Не удалось определить дату рождения для календаря.');return;}
    const birth={day:Number(parts[1]),month:Number(parts[2]),year:Number(parts[3])};
    const old=button.textContent;
    button.disabled=true;button.textContent='Открываем календарь…';
    try{
      const {renderMonthlyCalendar}=await import('/personal-day-feature.js?v=month-calendar-20261228');
      host.innerHTML=renderMonthlyCalendar(birth,new Date(payload.calendar_year,payload.calendar_month-1,1));
      host.classList.remove('hidden');
      button.setAttribute('aria-expanded','true');
      host.scrollIntoView({behavior:'smooth',block:'start'});
    }catch(error){console.error('MONTHLY_CALENDAR_UNAVAILABLE',error);alert('Не удалось открыть календарь. Попробуйте ещё раз.');}
    finally{button.disabled=false;button.textContent=old;}
  }
  $('show-month-calendar').addEventListener('click',showMonthCalendar);
  $('download-pdf').addEventListener('click',savePdf);
  $('download-pdf-bottom').addEventListener('click',savePdf);
  $('pdf-send-bot').addEventListener('click',sendPdfToBot);
  $('pdf-send-bot-bottom').addEventListener('click',sendPdfToBot);
  const ownerDateKey='numi-monthly-owner-preview-date';
  function readOwnerDate(){try{return sessionStorage.getItem(ownerDateKey)||'';}catch(_){return '';}}
  function installOwnerPreview(){
    $('owner-editor-link').classList.remove('hidden');
    const panel=document.createElement('section');panel.className='panel';panel.id='owner-month-preview';
    const heading=document.createElement('h3');heading.textContent='Просмотр для владельца';
    const note=document.createElement('p');note.textContent='Введите любую дату рождения, чтобы посмотреть разбор. Дата в вашем профиле не изменится.';
    const form=document.createElement('form');form.id='owner-month-preview-form';
    const label=document.createElement('label');label.htmlFor='owner-month-preview-date';label.textContent='Дата рождения';
    const input=document.createElement('input');input.id='owner-month-preview-date';input.type='text';input.inputMode='numeric';input.autocomplete='off';input.placeholder='ДД.ММ.ГГГГ';input.maxLength=10;input.required=true;
    input.style.cssText='display:block;width:100%;margin:7px 0 12px;padding:12px;border:1px solid #c9b991;border-radius:10px;font:18px system-ui;background:#fff';
    const prior=readOwnerDate().match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if(prior)input.value=prior[3]+'.'+prior[2]+'.'+prior[1];
    input.addEventListener('input',()=>{
      const d=input.value.replace(/\D/g,'').slice(0,8);
      input.value=d.slice(0,2)+(d.length>2?'.'+d.slice(2,4):'')+(d.length>4?'.'+d.slice(4):'');
    });
    const open=document.createElement('button');open.type='submit';open.className='button';open.textContent='Посмотреть разбор';
    const own=document.createElement('button');own.type='button';own.className='button alt';own.textContent='Моя дата';own.style.marginLeft='8px';
    const error=document.createElement('p');error.setAttribute('role','alert');error.style.color='#a33636';
    form.addEventListener('submit',event=>{
      event.preventDefault();
      const match=input.value.match(/^(\d{2})\.(\d{2})\.(\d{4})$/);
      if(!match){error.textContent='Введите дату в формате ДД.ММ.ГГГГ.';return;}
      const day=Number(match[1]),month=Number(match[2]),year=Number(match[3]);
      const date=new Date(Date.UTC(year,month-1,day));
      if(year<1000||date.getUTCFullYear()!==year||date.getUTCMonth()!==month-1||date.getUTCDate()!==day){
        error.textContent='Проверьте дату рождения.';return;
      }
      try{sessionStorage.setItem(ownerDateKey,match[3]+'-'+match[2]+'-'+match[1]);window.location.reload();}
      catch(_){error.textContent='Не удалось сохранить дату для просмотра. Попробуйте ещё раз.';}
    });
    own.addEventListener('click',()=>{try{sessionStorage.removeItem(ownerDateKey);window.location.reload();}catch(_){error.textContent='Не удалось открыть свою дату.';}});
    form.append(label,input,open,own,error);panel.append(heading,note,form);state.parentNode.insertBefore(panel,state);
  }
  const previewDate=readOwnerDate();
  const ownerCheck=fetch('/monthly-magazine/editor-api.php?check=1',{credentials:'same-origin',cache:'no-store'})
    .then(r=>r.ok?r.json():null).then(d=>{const owner=!!(d&&d.owner===true);if(owner)installOwnerPreview();return owner;}).catch(()=>false);
  const initial=previewDate ? ownerCheck.then(owner=>owner?request(true,previewDate):request()) : request();
  initial.then(handle).catch(()=>showState('Временно недоступно','Не удалось проверить подписку. Попробуйте позже.'));
})();




