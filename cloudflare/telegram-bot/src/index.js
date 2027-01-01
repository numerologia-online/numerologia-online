import { personalDayCallback, personalDayDateReply, acknowledgePersonalDayCallback } from './personal-day-dialog.js';
import { handleDaySave } from './day-save-endpoint.js';
import { deliverRedFlagTicket } from './redflag-delivery.js';
/**
 * Telegram webhook receiver for Numerologia Online.
 * All user data and calculations remain at REG.RU.
 * Secret values are read from Cloudflare runtime, never GitHub.
 * Does not register or change Telegram webhook by itself.
 */
const REG_HANDLER = 'https://xn--c1adkkdfjbp1a4l.online/api/telegram-reg-stage-15-10-2026.php';
const OWNER_MAILING_HANDLER = 'https://xn--c1adkkdfjbp1a4l.online/api/owner-mailing.php';
const MAX_UPDATE_BYTES = 32768;
const PREFIX = 'numerologia-online:webhook:v1:';

const SITE_URL = 'https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai/';
const CATALOG_LABEL = '✨ Что ещё знают числа?';

// Exact names from the site's home screen, in the owner's approved order.
// Keep each button on its own row so Telegram does not truncate the labels.
// For sections under construction, a small callback notice avoids dead links.
const SECTION_BUTTONS = [
  { text: 'Личный расчёт дня', route: '?view=day' },
  { text: 'Полный расчёт года', route: '?view=year' },
  { text: 'Мужчина или Ред Флаг', route: '?view=redflag' },
  { text: 'Совместимость и любовь', route: '?view=compatibility' },
  { text: 'Полный разбор', route: '?view=full' },
  { text: 'Женщина или тарелочница', route: '?view=woman', soon: 'woman' },
  { text: 'Ваш код богатства и ритуалы', route: '?view=wealth' },
  { text: 'Для мам - всё о ребёнке', route: '?view=children', soon: 'children' },
  { text: 'Любой вопрос', route: '?view=horary', soon: 'horary' },
  { text: 'Школа нумерологии', route: '?view=school' },
  { text: 'Записаться на личный расчёт', route: '?view=appointment', soon: 'appointment' },
];
const SOON_SECTIONS = new Set(SECTION_BUTTONS.filter(x => x.soon).map(x => 'soon_' + x.soon));
const LEGACY_QUESTION_CALLBACKS = new Set(['topic_love', 'topic_money', 'topic_self', 'topic_answers']);
const BOTTOM_MENU_LABEL = '🫶 Открой все разделы';

// Remove the obsolete persistent sections keyboard. Do not change
// temporary date confirmation buttons or Telegram's "Open site" menu.
function clearBottomMenuKeyboard() {
  return { remove_keyboard: true };
}

function sectionsKeyboard() {
  return {
    inline_keyboard: SECTION_BUTTONS.map(section => [{
      text: section.text,
      web_app: { url: SITE_URL + section.route },
    }]),
  };
}

// Clickable text links can coexist with the persistent bottom reply keyboard
// in one Telegram message. Unfinished sections are shown without dead links.
function escapeTelegramHtml(value) {
  return String(value).replace(/&/g, '&amp;')
    .replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}
function sectionsAsTextLinks() {
  const icons = ['🔮', '📅', '🚩', '💃', '💎', '☀️', '👶', '💰', '💞', '🔭', '🎓'];
  return SECTION_BUTTONS.map((section, index) => {
    const title = escapeTelegramHtml(section.text);
    if (section.soon) return icons[index] + ' ' + title + ' <i>(скоро)</i>';
    const url = escapeTelegramHtml(SITE_URL + section.route);
    return icons[index] + ' <a href="' + url + '">' + title + '</a>';
  }).join('\n');
}

function updateBotNavigation(reply, update) {
  if (reply?.method !== 'sendMessage' || typeof reply.text !== 'string') return reply;
  const message = update?.message;
  if (message?.chat?.type !== 'private' || typeof message.text !== 'string'
      || Number(reply.chat_id) !== Number(message.chat.id)) return reply;

  const input = message.text.trim();
  const command = input.split(/\s+/u, 1)[0].toLowerCase().split('@')[0];

  // The full website catalogue is shown ONLY when the permanent button is pressed.
  // Its inline buttons do not replace the already-installed reply keyboard.
  if (input === CATALOG_LABEL
      || command === '/catalog' || command === '/catalogue') {
    return { ...reply, text: 'Разделы сайта:', reply_markup: sectionsKeyboard() };
  }

  // An old button press or /menu removes the obsolete reply keyboard.
  if (input === BOTTOM_MENU_LABEL || command === '/menu' || command === '/keyboard') {
    return { ...reply, text: 'Чтобы посмотреть разделы, нажмите «Открыть сайт» в меню бота.', reply_markup: clearBottomMenuKeyboard() };
  }

  // A wrong date is corrected by entering it again. The original Telegram
  // keyboard must be removed while waiting for the replacement date.
  if (input === '❌ Нет, неверно') {
    return {
      ...reply,
      text: 'Введите вашу дату рождения в формате ДД.ММ.ГГГГ, например 09.09.1986.',
      reply_markup: { remove_keyboard: true },
    };
  }

  // The REG.RU backend sends the permanent bottom button as a separate
  // Telegram message, then returns the inline catalogue through this webhook.
  // Do not replace its 11 inline buttons with a reply keyboard.
  if (Array.isArray(reply.reply_markup?.inline_keyboard)) {
    return { ...reply, reply_markup: sectionsKeyboard() };
  }

  // During date registration preserve the two temporary consent choices.
  // REG.RU supplies a third "Open site" keyboard row; omit it here.
  const rows = reply.reply_markup?.keyboard;
  const hasYes = Array.isArray(rows) && rows.some(row =>
    Array.isArray(row) && row.some(button => button?.text === '✅ Да, каждый день'));
  const hasNo = Array.isArray(rows) && rows.some(row =>
    Array.isArray(row) && row.some(button => button?.text === '❌ Нет, спасибо'));
  if (hasYes && hasNo) {
    // The user has just ENTERED a birth date: ask to verify it.
    // REG.RU keeps ownership of daily forecast subscription on confirmation.
    const saved = /^Дата рождения (\d{2}\.\d{2}\.\d{4}) сохранена!/u.exec(reply.text);
    if (saved) {
      return {
        ...reply,
        text: 'Дата рождения ' + saved[1] + ' сохранена!\n\n'
          + 'Проверьте, пожалуйста, дату.',
        reply_markup: {
          keyboard: [[{ text: '✅ Да, верно' }, { text: '❌ Нет, неверно' }]],
          resize_keyboard: true,
          is_persistent: false,
        },
      };
    }
    // Preserve legacy consent prompts for users who already have a birth date.
    return {
      ...reply,
      reply_markup: {
        keyboard: [[{ text: '✅ Да, каждый день' }, { text: '❌ Нет, спасибо' }]],
        resize_keyboard: true,
        is_persistent: false,
      },
    };
  }

  // Keep the first /start response brief: the bot asks only for a birth date.
  // Do not modify existing-account replies or date/consent handling.
  if (command === '/start'
      && reply.text.includes('Добро пожаловать в Нумерологию Онлайн!')
      && reply.text.includes('Напишите вашу дату рождения')) {
    return {
      ...reply,
      text: 'Добро пожаловать в Нумерологию Онлайн! ❤️\n\nНапишите вашу дату рождения в формате ДД.ММ.ГГГГ, например 09.09.1986.',
      reply_markup: clearBottomMenuKeyboard(),
    };
  }

  // Confirm the existing REG.RU subscription result in the bot's own voice.
  // Never claim activation when the backend did not confirm success.
  if (input === '✅ Да, верно'
      && reply.text.startsWith('Готово!')
      && reply.text.includes('Вы подписались на личный прогноз')) {
    return {
      ...reply,
      // Compact welcome without the removed persistent sections keyboard.
      text: "<b>Готово! 🫶 Каждое утро я буду присылать тебе личный расчёт дня ☀️</b>\n\nЭтот бот создан, чтобы каждая женщина могла получать подсказки от жизни, не упускать важные шансы и избегать ошибок.\n\nМне очень хочется, чтобы ваша жизнь стала хоть чуточку легче, спокойнее и понятнее.\n\n<b>Я рядом 🤍</b>\n\n<b>Где тебе удобно продолжить?</b>\n\nНажми <b>«Открыть сайт»</b> в меню бота, чтобы получить ответы на свои вопросы через наше мини-приложение 👇",
      parse_mode: 'HTML',
      reply_markup: clearBottomMenuKeyboard(),
    };
  }

  // After accepting or refusing, and on first or repeat /start, clear the
  // obsolete reply keyboard without changing the mailing or date logic.
  // REG.RU still owns birth-date storage and subscription decisions.
  const compact = reply.text
    .replace(/(?:\s*Для отключения рассылки напишите \/stop\.|\s*Отключить сообщения можно командой \/stop\.)/gu, '')
    .replace(/\n[ \t]*\n+/g, '\n')
    .trim();
  return { ...reply, text: compact, reply_markup: clearBottomMenuKeyboard() };
}
function json(body, status = 200) {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'content-type': 'application/json; charset=utf-8', 'cache-control': 'no-store' },
  });
}
async function regSecret(botToken) {
  const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(PREFIX + botToken));
  return [...new Uint8Array(digest)].map(x => x.toString(16).padStart(2, '0')).join('');
}
async function backendHealth() {
  try {
    const response = await fetch(REG_HANDLER + '?health=1', {
      method: 'GET', redirect: 'manual', signal: AbortSignal.timeout(8000),
    });
    // The old PHP diagnostic accidentally leaves its JSON ok:false.
    // Connectivity is determined by HTTP 200 instead.
    return response.status === 200 ? 'REACHABLE' : 'HTTP_' + response.status;
  } catch {
    return 'UNREACHABLE';
  }
}
// Read-only check that the configured token belongs to this exact bot.
// No key, bot ID or private Telegram data is returned to the browser.
async function botIdentityMatches(token) {
  if (typeof token === 'string') token = token.replace(/[\s\u200B-\u200D\uFEFF]/g, '');
  if (typeof token !== 'string' || !/^[0-9]{5,15}:[A-Za-z0-9_-]{30,100}$/.test(token)) return false;
  try {
    const response = await fetch('https://api.telegram.org/bot' + token + '/getMe', {
      method: 'GET',
      signal: AbortSignal.timeout(4000),
    });
    if (!response.ok) return false;
    const body = await response.json();
    return body?.ok === true
      && String(body.result?.username || '').toLowerCase() === 'numerologiaonline_bot';
  } catch {
    return null;
  }
}

// Read-only webhook diagnosis for the live bot token. Never publish the webhook
// URL, bot token or full Telegram error text in this public health response.
async function inboundWebhookStatus(token) {
  if (typeof token !== 'string') return { state: 'TOKEN_MISSING' };
  token = token.replace(/[\s\u200B-\u200D\uFEFF]/g, '');
  if (!/^[0-9]{5,15}:[A-Za-z0-9_-]{30,100}$/.test(token))
    return { state: 'TOKEN_INVALID' };
  try {
    const response = await fetch('https://api.telegram.org/bot' + token + '/getWebhookInfo', {
      method: 'GET',
      signal: AbortSignal.timeout(8000),
    });
    if (!response.ok) return { state: response.status === 401 ? 'TOKEN_REJECTED' : 'TELEGRAM_HTTP_' + response.status };
    const body = await response.json();
    if (!body?.ok || !body.result) return { state: 'API_UNAVAILABLE' };
    const info = body.result;
    const actual = String(info.url || '');
    const target = actual === ''
      ? 'NOT_REGISTERED'
      : actual === 'https://numerologia-online-bot.tankraft431.workers.dev/telegram'
        ? 'OUR_CLOUDFLARE'
        : actual === REG_HANDLER ? 'REG_RU_DIRECT' : 'OTHER';
    const lastError = String(info.last_error_message || '');
    const httpCode = /(?:returned\s+)?(?:HTTP\s+)?(4\d\d|5\d\d)/i.exec(lastError);
    return {
      state: 'OK',
      target,
      pending_updates: Number(info.pending_update_count) || 0,
      last_error_http: httpCode ? Number(httpCode[1]) : null,
      error_reported: Boolean(lastError),
      allowed_message_updates: !Array.isArray(info.allowed_updates)
        || info.allowed_updates.length === 0 || info.allowed_updates.includes('message'),
    };
  } catch {
    return { state: 'TELEGRAM_TIMEOUT' };
  }
}

// One-time recovery for the owner's explicitly requested missing webhook.
// Never overwrite a webhook already configured at any URL and never drop updates.
// Automatically expires after the current recovery window.
const RESTORE_WEBHOOK_URL = 'https://numerologia-online-bot.tankraft431.workers.dev/telegram';
function cleanBotToken(token) {
  return typeof token === 'string' ? token.replace(/[\s\u200B-\u200D\uFEFF]/g, '') : '';
}
async function recoverMissingWebhook(token) {
  if (Date.now() > Date.parse('2026-10-20T00:00:00Z'))
    return { ok: false, state: 'RECOVERY_EXPIRED' };
  token = cleanBotToken(token);
  if (!/^[0-9]{5,15}:[A-Za-z0-9_-]{30,100}$/.test(token))
    return { ok: false, state: 'TOKEN_INVALID' };
  try {
    const base = 'https://api.telegram.org/bot' + token + '/';
    const identityResponse = await fetch(base + 'getMe', {
      method: 'GET', signal: AbortSignal.timeout(8000),
    });
    const identity = identityResponse.ok ? await identityResponse.json() : null;
    if (identity?.ok !== true
      || String(identity.result?.username || '').toLowerCase() !== 'numerologiaonline_bot')
      return { ok: false, state: 'BOT_IDENTITY_MISMATCH' };
    const infoResponse = await fetch(base + 'getWebhookInfo', {
      method: 'GET', signal: AbortSignal.timeout(8000),
    });
    const info = infoResponse.ok ? await infoResponse.json() : null;
    if (info?.ok !== true || typeof info.result?.url !== 'string')
      return { ok: false, state: 'WEBHOOK_INFO_UNAVAILABLE' };
    if (info.result.url !== '')
      return { ok: true, state: info.result.url === RESTORE_WEBHOOK_URL ? 'ALREADY_REGISTERED' : 'OTHER_WEBHOOK_PRESERVED' };
    const secret = await regSecret(token);
    const setResponse = await fetch(base + 'setWebhook', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        url: RESTORE_WEBHOOK_URL,
        secret_token: secret,
        allowed_updates: ['message', 'callback_query'],
        drop_pending_updates: false,
      }),
      signal: AbortSignal.timeout(10000),
    });
    const result = setResponse.ok ? await setResponse.json() : null;
    return result?.ok === true
      ? { ok: true, state: 'RESTORED' }
      : { ok: false, state: 'TELEGRAM_REJECTED' };
  } catch {
    return { ok: false, state: 'TELEGRAM_UNREACHABLE' };
  }
}

export default {
  async fetch(request, env, ctx) {
    const path = new URL(request.url).pathname;
    if (request.method === 'GET' && path === '/recover-missing-webhook')
      return json(await recoverMissingWebhook(env.BOT_TOKEN));
    if (path === '/api/save-day' || path === '/api/save-redflag') return handleDaySave(request, env, ctx);
    if (request.method === 'GET' && (path === '/' || path === '/health')) {
      return json({
        ok: true,
        service: 'numerologia-online-telegram-worker',
        version: '2026-11-04-remove-persistent-menu',
        configured: true,
        reg_ru: await backendHealth(),
        webhook_changed: false,
        navigation: 'birth-date-confirmation-before-daily-opt-in',
        site_sections: SECTION_BUTTONS.length,
        day_save_route: true,
        webhook_self_heal_on_save: true,
        day_save_bot_token_configured: typeof env.BOT_TOKEN === 'string' && /^[0-9]{5,15}:[A-Za-z0-9_-]{30,100}$/.test(env.BOT_TOKEN.replace(/[\s\u200B-\u200D\uFEFF]/g, '')),
        day_save_token_whitespace_detected: typeof env.BOT_TOKEN === 'string' && /[\s\u200B-\u200D\uFEFF]/.test(env.BOT_TOKEN),
        day_save_bot_identity_matches: await botIdentityMatches(env.BOT_TOKEN),
        telegram_inbound_webhook: await inboundWebhookStatus(env.BOT_TOKEN),
        bottom_menu: null,
        bottom_menu_delivery: 'disabled',
      });
    }
    if (request.method !== 'POST' || path !== '/telegram') {
      return json({ ok: false, error: 'NOT_FOUND' }, 404);
    }
    const telegramHeader = request.headers.get('X-Telegram-Bot-Api-Secret-Token');
    // The site catalogue is public navigation. Handle it directly after
    // verifying the current Telegram webhook secret, independently of REG.RU.
    // Registration, dates and daily opt-in continue to belong to REG.RU.
    const incomingMessage = async () => {
      const expected = await regSecret(cleanBotToken(env.BOT_TOKEN));
      if (!telegramHeader || telegramHeader !== expected) return null;
      return expected;
    };

    if (!telegramHeader) return json({ ok: false, error: 'FORBIDDEN' }, 403);
    const body = await request.text();
    const bytes = new TextEncoder().encode(body).length;
    if (bytes < 2 || bytes > MAX_UPDATE_BYTES) {
      return json({ ok: false, error: 'INVALID_UPDATE_SIZE' }, 400);
    }
    let update;
    try {
      update = JSON.parse(body);
      if (!update || typeof update !== 'object' || Array.isArray(update)) {
        return json({ ok: false, error: 'INVALID_JSON' }, 400);
      }
    } catch {
      return json({ ok: false, error: 'INVALID_JSON' }, 400);
    }
    const privateText = update?.message?.chat?.type === 'private'
      && typeof update?.message?.text === 'string'
      ? update.message.text.trim() : '';
    const menuCommand = privateText.split(/\s+/u, 1)[0].toLowerCase().split('@')[0];

    // Isolated owner broadcasts and optional news subscriptions.
    // The REG.RU service checks the owner's one-time claim and manages its
    // own subscriber/queue tables; the morning forecast is untouched.
    const ownerMailsCommand = /^\/(?:owner|broadcast|news_on|news_off)(?:@\w+)?(?:\s|$)/iu.test(privateText);
    const ownerMailsReply = privateText !== ''
      && update?.message?.reply_to_message?.from?.is_bot === true
      && String(update.message.reply_to_message.text || '').startsWith('📣 Напиши текст рассылки одним сообщением:');
    const ownerMailsPhotoReply = update?.message?.chat?.type === 'private'
      && Array.isArray(update?.message?.photo) && update.message.photo.length > 0
      && update?.message?.reply_to_message?.from?.is_bot === true
      && String(update.message.reply_to_message.text || '').startsWith('📷 Пришли фото для рассылки №');
    const ownerMailsCallback = typeof update?.callback_query?.data === 'string'
      && update.callback_query.data.startsWith('bc:');
    if (ownerMailsCommand || ownerMailsReply || ownerMailsPhotoReply || ownerMailsCallback) {
      if (!await incomingMessage()) return json({ ok: false, error: 'FORBIDDEN' }, 403);
      try {
        const response = await fetch(OWNER_MAILING_HANDLER, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-Telegram-Bot-Api-Secret-Token': telegramHeader,
          },
          body,
          redirect: 'manual',
          signal: AbortSignal.timeout(16000),
        });
        if (!response.ok) return json({ ok: false, error: 'OWNER_MAILING_UNAVAILABLE' }, 502);
        const reply = await response.json();
        if (!reply || !['sendMessage', 'editMessageText', 'sendPhoto'].includes(reply.method))
          return json({ ok: false, error: 'OWNER_MAILING_REPLY_INVALID' }, 502);
        return json(reply);
      } catch {
        return json({ ok: false, error: 'OWNER_MAILING_TIMEOUT' }, 502);
      }
    }

    // Bearer deep link for saving a Red Flag answer. ONLY this /start payload
    // bypasses the REG.RU onboarding; plain /start remains unchanged.
    const redFlagTicketStart = new RegExp('^/start(?:@numerologiaonline_bot)? +(r_[A-Za-z0-9_-]{32})$', 'i').exec(privateText);
    if (redFlagTicketStart) {
      if (!await incomingMessage()) return json({ ok: false, error: 'FORBIDDEN' }, 403);
      return json(await deliverRedFlagTicket(update, redFlagTicketStart[1], env));
    }

    if (privateText === CATALOG_LABEL
        || menuCommand === '/catalog' || menuCommand === '/catalogue') {
      if (!await incomingMessage()) return json({ ok: false, error: 'FORBIDDEN' }, 403);
      return json({
        method: 'sendMessage',
        chat_id: update.message.chat.id,
        text: 'Разделы сайта:',
        reply_markup: sectionsKeyboard(),
      });
    }
    if (privateText === BOTTOM_MENU_LABEL
        || menuCommand === '/menu' || menuCommand === '/keyboard') {
      if (!await incomingMessage()) return json({ ok: false, error: 'FORBIDDEN' }, 403);
      return json({
        method: 'sendMessage',
        chat_id: update.message.chat.id,
        text: 'Чтобы посмотреть разделы, нажмите «Открыть сайт» в меню бота.',
        reply_markup: clearBottomMenuKeyboard(),
      });
    }
    if (update.callback_query && typeof update.callback_query === 'object') {
      const callback = update.callback_query;
      const action = callback.data;
      if (action === 'day_intro') {
        // The only enhanced inline button. REG.RU validates the existing
        // Telegram webhook secret and supplies the saved birth date.
        const reply = await personalDayCallback(update, telegramHeader, REG_HANDLER);
        if (ctx?.waitUntil && typeof env.BOT_TOKEN === 'string') {
          ctx.waitUntil(acknowledgePersonalDayCallback(update, telegramHeader, env.BOT_TOKEN).catch(() => {}));
        }
        return json(reply);
      }
      if (!env.BOT_TOKEN || typeof env.BOT_TOKEN !== 'string'
          || telegramHeader !== await regSecret(env.BOT_TOKEN)) {
        return json({ ok: false, error: 'FORBIDDEN' }, 403);
      }
      if (!callback.id || (!LEGACY_QUESTION_CALLBACKS.has(action) && !SOON_SECTIONS.has(action))) {
        return json({ ok: true, ignored: true });
      }
      return json({
        method: 'answerCallbackQuery',
        callback_query_id: callback.id,
        text: SOON_SECTIONS.has(action) ? 'Этот раздел пока в разработке.' : 'Скоро здесь появится подробный ответ. 🤍',
        show_alert: false,
      });
    }

    try {
      // Only date replies to the new personal-day prompt are handled here.
      // All other messages keep the original REG.RU onboarding flow.
      const personalDayReply = await personalDayDateReply(update, telegramHeader, REG_HANDLER);
      if (personalDayReply !== null) return json(personalDayReply);
      // Keep REG.RU as the only writer of birth dates and subscription status.
      // Only translate the two NEW confirmation answers into existing,
      // proven REG.RU commands. Even a rejected date reaches the backend
      // first for webhook authentication; it changes no stored data.
      const inputText = typeof update?.message?.text === 'string'
        ? update.message.text.trim() : '';
      const backendText = inputText === '✅ Да, верно' ? '✅ Да, каждый день'
        : inputText === '❌ Нет, неверно' ? '/start' : null;
      const backendBody = backendText === null ? body : JSON.stringify({
        ...update, message: { ...update.message, text: backendText },
      });
      const response = await fetch(REG_HANDLER, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-Telegram-Bot-Api-Secret-Token': telegramHeader,
        },
        body: backendBody,
        redirect: 'manual',
        signal: AbortSignal.timeout(18000),
      });
      if (!response.ok) return json({ ok: false, error: 'BACKEND_UNAVAILABLE' }, 502);
      const reply = await response.json();
      // Telegram accepts Bot API method JSON in a webhook HTTP reply.
      if (!reply || typeof reply !== 'object' || Array.isArray(reply)) {
        return json({ ok: false, error: 'INVALID_BACKEND_REPLY' }, 502);
      }
      if (reply.method && reply.method !== 'sendMessage') {
        return json({ ok: false, error: 'UNSUPPORTED_BOT_METHOD' }, 502);
      }
      return json(updateBotNavigation(reply, update));
    } catch {
      // Never log secret headers, Telegram updates or users' personal data.
      return json({ ok: false, error: 'BACKEND_TIMEOUT' }, 502);
    }
  },
};
