/** User-initiated delivery of a *visible* short answer. No subscriptions or purchases. */
const BOT_URL = 'https://t.me/Numerologiaonline_bot';
const WORKER_URL = '/api/numi-save-answer.php';
const SITE_URL = 'https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai/';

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

function feedbackLine(node, message) {
  if (!node) return;
  node.textContent = message;
  node.hidden = false;
}

export async function shareAnswerInTelegram(report, title = 'Нумерология онлайн') {
  if (typeof report !== 'string' || !report.trim()) return;
  if (typeof navigator.share === 'function') {
    try {
      await navigator.share({ title, text: report });
      return;
    } catch (error) {
      if (error?.name === 'AbortError') return;
    }
  }
  const link = 'https://t.me/share/url?url=' + encodeURIComponent(SITE_URL)
    + '&text=' + encodeURIComponent(report);
  if (typeof window.Telegram?.WebApp?.openTelegramLink === 'function') {
    window.Telegram.WebApp.openTelegramLink(link);
  } else {
    window.location.assign(link);
  }
}

/** Directly send only to the verified Telegram user, or show a transparent manual fallback. */
export async function saveAnswerToTelegram(report, button, feedback) {
  if (typeof report !== 'string' || report.length < 90 || report.length > 3800) {
    feedbackLine(feedback, 'Этот ответ нельзя отправить одним сообщением Telegram.');
    return false;
  }
  const initData = window.Telegram?.WebApp?.initData;
  if (!initData) {
    feedbackLine(feedback, 'Чтобы сохранить ответ именно в чат с ботом, открой сайт через нашего Telegram-бота.');
    return false; // User has not confirmed a recipient; never pretend delivery succeeded.
  }
  if (button) button.disabled = true;
  feedbackLine(feedback, 'Сохраняем ответ в личный чат с ботом…');
  try {
    const {response,data:result}=await mobileSaveRequest(WORKER_URL,{init_data:initData,text:report});
    if (!response.ok || result?.ok !== true) {
      const reason=result?.error;
      if(reason==='SESSION_EXPIRED'||reason==='SIGNATURE_MISMATCH'||reason==='INIT_DATA_FORMAT')
        feedbackLine(feedback,'Закрой мини-приложение и открой его заново через бота, затем повтори сохранение.');
      else if(reason==='BOT_CHAT_UNAVAILABLE')
        feedbackLine(feedback,'Открой нашего бота, нажми «Начать» или разблокируй его, затем повтори сохранение.');
      else if(reason==='PLEASE_WAIT'||reason==='RATE_LIMITED')
        feedbackLine(feedback,'Подожди немного и повтори сохранение.');
      else feedbackLine(feedback,'Не удалось сохранить ответ. Проверь соединение и попробуй ещё раз.');
      return false;
    }
    feedbackLine(feedback, '❤️ Ответ сохранён в нашем Telegram-боте!');
    if (button) button.textContent = '✓ Ответ сохранён';
    return true;
  } catch (error) {
    feedbackLine(feedback,error?.message==='SAVE_TIMEOUT'
      ?'Сервер не подтвердил отправку. Проверь чат с ботом перед повторным нажатием.'
      :'Не удалось сохранить. Проверь соединение и попробуй ещё раз.');
    return false;
  } finally {
    if (button) button.disabled = false;
  }
}
