/* First-party email account UX on REG.RU. Does not alter Telegram login or paywalls. */
(() => {
  "use strict";
  const API = "/api/numi-account.php";
  const dialog = document.getElementById("account-dialog");
  const profile = document.getElementById("account-profile");
  const overview = document.getElementById("account-overview");
  const ownerButton = document.querySelector("[data-account-open='profile']");
  const browserNote = document.getElementById("account-browser-note");
  const name = document.getElementById("account-person-name");
  const avatar = document.getElementById("account-avatar-letter");
  const verifiedIcon = document.getElementById("account-verified");
  const identityLabel = document.getElementById("account-identity-label");
  const birthInput = document.getElementById("account-birth");
  const birthNote = document.getElementById("account-birth-note");
  const savedPanel = document.querySelector("[data-account-content='saved']");
  if (!dialog || !profile || !overview || !ownerButton) return;

  // Cabinet-only polish: the tariff comparison already contains the club benefits.
  // Keep pricing, offer flows and all purchase logic intact.
  dialog.querySelector("#account-show-offer")?.remove();

  // Reuse the exact public legal destinations from the website footer.
  // Show them below the dashboard tiles (not in the paid-content panels).
  if (!overview.querySelector("#numi-cabinet-documents")) {
    const legalLinks = [
      ["Политика конфиденциальности", "/privacy.html"],
      ["Публичная оферта", "/offer.html"],
      ["Стоимость и тарифы", "/prices.html"],
      ["Возврат денежных средств", "/refunds.html"],
      ["Условия пользования", "/terms.html"],
      ["Дисклеймер", "/disclaimer.html"],
      ["Контакты и реквизиты", "/contacts.html"],
      ["Настройки аналитики", "/analytics-settings.html"]
    ];
    const legalNav = document.createElement("nav");
    legalNav.id = "numi-cabinet-documents";
    legalNav.setAttribute("aria-label", "Документы и настройки сайта");
    const legalGrid = document.createElement("div");
    legalGrid.className = "numi-cabinet-documents-grid";
    const compactLabels = ["Политика", "Оферта", "Тарифы", "Возврат", "Правила", "Дисклеймер", "Реквизиты", "Аналитика"];
    for (const [index, [label, url]] of legalLinks.entries()) {
      const link = document.createElement("a");
      link.href = url;
      link.textContent = compactLabels[index];
      link.title = label;
      link.setAttribute("aria-label", label);
      legalGrid.append(link);
    }
    legalNav.append(legalGrid);
    overview.append(legalNav);
    const legalStyle = document.createElement("style");
    legalStyle.textContent = `
      #account-overview #numi-cabinet-documents {
        margin: 4px 0 0; padding: 0; border: 0;
        color: #718174;
      }
      #account-overview .numi-cabinet-documents-grid {
        display: flex; flex-wrap: wrap; justify-content: center;
        align-items: baseline; gap: 0 10px;
      }
      #account-overview .numi-cabinet-documents-grid a {
        display: inline; min-height: 0; padding: 0; margin: 0;
        color: #667b6b; font: 500 11px/1.25 system-ui, -apple-system, sans-serif;
        text-decoration: underline; text-underline-offset: 2px;
        white-space: nowrap;
      }
      #account-overview .numi-cabinet-documents-grid a:focus-visible {
        outline: 2px solid #2d8864; outline-offset: 2px;
      }
    `;
    dialog.append(legalStyle);
  }

  // Optional gift program: safe link only, independent of login/payments.
  if (!overview.querySelector("#numi-cabinet-gifts")) {
    const giftLink=document.createElement("a");
    giftLink.id="numi-cabinet-gifts";
    giftLink.href="/gifts/";
    giftLink.textContent="🎁 Проверить мои подарки";
    giftLink.style.cssText="display:block;margin:12px auto;max-width:320px;padding:12px 16px;border:1px solid #cbbf9f;border-radius:10px;background:#faf8ee;color:#375541;text-align:center;font:600 13px/1.35 system-ui,sans-serif;text-decoration:none";
    overview.append(giftLink);
  }

  const signedTelegram = () => {
    const init = window.Telegram?.WebApp?.initData;
    if (typeof init === "string" && init) return init;
    const hash = String(location.hash || "").replace(/^#/, "");
    if (!hash.includes("tgWebAppData=")) return "";
    try { return new URLSearchParams(hash).get("tgWebAppData") || ""; }
    catch (_) { return ""; }
  };
  const isTelegram = () => Boolean(signedTelegram());
  let current = null;
  const receiptKey=id=>"numi-receipt-email-v1:"+id;
  function savedReceipt(id){try{const value=localStorage.getItem(receiptKey(id))||"";return value.length<=254&&/^[^\s@]+@[^\s@]+$/.test(value)?value:"";}catch(_){return "";}}
  function rememberReceipt(id,value){const email=String(value||"").trim().toLowerCase();if(email.length>254||!/^[^\s@]+@[^\s@]+$/.test(email))return;try{localStorage.setItem(receiptKey(id),email);}catch(_){}}
  let busy = false;
  let selected = "login";
  let initialized = false;
  const params = new URLSearchParams(location.search);
  // First valid referral, stored only on explicit referral navigation.
  const refKey="numi_referral_invite_v1";
  let referralCode="";
  try {
    let saved=JSON.parse(localStorage.getItem(refKey)||"null");
    if(!saved||!(/^[a-f0-9]{24}$/.test(saved.code))||Date.now()>=saved.until)saved=null;
    const incoming=params.get("ref");
    if(!saved&&incoming&&/^[a-f0-9]{24}$/.test(incoming)){
      saved={code:incoming,until:Date.now()+30*86400000};
      localStorage.setItem(refKey,JSON.stringify(saved));
    }
    referralCode=saved?.code||"";
  }catch(_){const incoming=params.get("ref");if(incoming&&/^[a-f0-9]{24}$/.test(incoming))referralCode=incoming;}
  let walletDeepLinkOpened=false;
  function openRequestedWalletTopup(){
    if(params.get("wallet_add")!=="1"||walletDeepLinkOpened||!current)return;
    walletDeepLinkOpened=true;
    if(!dialog.open){
      ownerButton.click();
      // Telegram may still be verifying identity and temporarily disable the button.
      // The wallet is opened only after the account API verified current above.
      if(!dialog.open)dialog.showModal();
    }
    showTopupPage();
  }
  const resetToken = params.get("reset_token");
  const accountVerified = params.get("account_verified");
  if (resetToken || accountVerified) {
    params.delete("reset_token"); params.delete("account_verified");
    history.replaceState(null,"",location.pathname+(params.toString()?"?"+params:"")+location.hash);
  }

  // Telegram Mini App partner links use startapp=p_<public numeric partner id>.
  // Record the visit before Telegram creates an account: the attribution service
  // deliberately refuses to associate accounts created before their visit.
  let telegramPartnerVisit;
  function prepareTelegramPartner() {
    if (telegramPartnerVisit) return telegramPartnerVisit;
    const app = window.Telegram?.WebApp;
    const start = app?.initDataUnsafe?.start_param || new URLSearchParams(location.search).get('tgWebAppStartParam') || '';
    const match = /^p_([1-9][0-9]{5,14})$/.exec(start);
    if (!match) return Promise.resolve();
    telegramPartnerVisit = (async () => {
      const controller = new AbortController();
      const timeout = setTimeout(() => controller.abort(), 4000);
      try {
        await fetch('/api/numi-partners.php?action=visit', {
          method: 'POST', credentials: 'same-origin', signal: controller.signal,
          headers: {'Content-Type': 'application/json'}, body: JSON.stringify({id: match[1]})
        });
      } catch (_) { /* Telegram login must remain available if attribution fails. */ }
      finally { clearTimeout(timeout); }
    })();
    return telegramPartnerVisit;
  }
  async function request(action, payload={}, signal=null) {
    if (action === 'telegram') await prepareTelegramPartner();
    if(referralCode&&(action==='register'||action==='telegram'))payload={...payload,referral_code:referralCode};
    const res = await fetch(API, {
      method: "POST", credentials: "same-origin", cache: "no-store",
      headers: {"Content-Type": "application/json"},
      body: JSON.stringify({action,...payload}), signal:signal||undefined
    });
    let json;
    try { json = await res.json(); } catch (_) { throw new Error("Нет ответа от сервера."); }
    if (!res.ok || json?.ok !== true) {
      const message={
        INVALID_EMAIL_OR_PASSWORD:"Укажите правильный email и пароль.",
        INVALID_EMAIL:"Проверьте адрес электронной почты.",
        EMAIL_ALREADY_REGISTERED:"Этот адрес уже зарегистрирован. Попробуйте войти.",
        INVALID_CREDENTIALS:"Email или пароль неверны.",
        EMAIL_NOT_VERIFIED:"Подтвердите почту по ссылке из письма.",
        EMAIL_DELIVERY_UNAVAILABLE:"Не удалось отправить письмо. Попробуйте позже.",
        TOO_MANY_ATTEMPTS:"Слишком много попыток. Попробуйте через 15 минут.",
        INVALID_OR_EXPIRED_LINK:"Ссылка недействительна или срок её действия закончился.",
        INVALID_RESET_REQUEST:"Проверьте новый пароль и ссылку.",
        TELEGRAM_INVALID:"Не удалось подтвердить Telegram. Откройте мини-приложение заново.",
        ACCOUNT_TEMPORARILY_UNAVAILABLE:"Вход временно недоступен, попробуйте позже.",
        EMAIL_ALREADY_VERIFIED:"Почта уже привязана.",
        IDENTITY_ALREADY_LINKED:"Этот Telegram уже привязан к другому аккаунту.",
        TELEGRAM_EMAIL_CONFLICT:"Для безопасности эти аккаунты нельзя объединить автоматически. Покупки не изменены.",
        REAL_FISCAL_CONTACT_REQUIRED:"Укажите корректный email для электронного чека. Регистрация не нужна.",
        REAL_FISCAL_CONTACT_MISMATCH:"Для повторной попытки укажите тот же email, что при первом пополнении."
      }[json?.error] || "Не удалось выполнить действие. Попробуйте ещё раз.";
      throw new Error(message);
    }
    if(['register','login','telegram'].includes(action) && document.cookie.includes('numi_partner_hint=1')) {
    fetch('/api/numi-partners.php?action=bind',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:'{}'}).catch(()=>{});
  }
  return json;
}

const html = [
    '<section id="numi-account-entry" class="numi-account-entry" aria-label="Регистрация и вход">',
      '<div id="numi-account-guest">',
        '<h3>Сохраните свои покупки</h3>',
        '<p>Войдите или зарегистрируйтесь, чтобы возвращаться к разборам с любого устройства.</p>',
        '<a id="numi-bot-signin" class="numi-bot-signin" href="https://t.me/Numerologiaonline_bot?startapp" rel="noopener">🤖 Войти через наш бот</a>',
        '<p class="numi-bot-signin-note">Откроется наш бот с мини-приложением. Вход в кабинет через него происходит автоматически.</p>',
        '<p class="numi-bot-signin-divider"><span>или войдите по почте</span></p>',
        '<div class="numi-auth-tabs" role="group" aria-label="Выберите действие">',
          '<button type="button" data-numi-tab="login" class="is-active">Войти</button>',
          '<button type="button" data-numi-tab="register">Регистрация</button>',
        '</div>',
        '<form id="numi-email-form" novalidate>',
          '<label>Email<input name="email" type="email" inputmode="email" autocomplete="username" maxlength="191" required placeholder="Ваша почта"></label>',
          '<label>Пароль<input name="password" type="password" autocomplete="current-password" maxlength="200" required placeholder="Введите пароль"></label>',
          '<label id="numi-confirm-label" hidden>Повторите пароль<input name="password_confirm" type="password" autocomplete="new-password" maxlength="200" placeholder="Повторите пароль"></label>',
          '<button type="submit" class="numi-auth-submit">Войти в кабинет</button>',
        '</form>',
        '<form id="numi-reset-form" hidden>',
          '<label>Email для восстановления<input name="email" type="email" inputmode="email" autocomplete="email" required></label>',
          '<button type="submit" class="numi-auth-submit">Отправить ссылку</button>',
        '</form>',
        '<form id="numi-new-password-form" hidden>',
          '<label>Новый пароль<input name="password" type="password" autocomplete="new-password" maxlength="200" required></label>',
          '<label>Повторите новый пароль<input name="password_confirm" type="password" autocomplete="new-password" maxlength="200" required></label>',
          '<button type="submit" class="numi-auth-submit">Сохранить новый пароль</button>',
        '</form>',
        '<button id="numi-forgot" type="button" class="numi-auth-link">Забыли пароль?</button>',
        '<button id="numi-back-login" type="button" class="numi-auth-link" hidden>Вернуться ко входу</button>',
        '<button id="numi-resend" type="button" class="numi-auth-link" hidden>Отправить письмо ещё раз</button>',

      '</div>',
      '<div id="numi-account-signed" hidden>',
        '<p id="numi-account-email-label" class="numi-signed-email"></p>',
        '<p class="numi-account-privacy">Почта и Telegram нужны для входа и сохранения ваших покупок. Мы не отправляем рекламные письма и не пишем вам личные сообщения.</p>',
        '<p class="numi-account-privacy">Хотите видеть эти покупки и в Telegram? Откройте наш сайт из Telegram-бота и нажмите «У меня уже есть аккаунт с почтой».</p>',
        '<button type="button" id="numi-account-logout" class="numi-auth-link">Выйти из аккаунта</button>',
      '</div>',
      '<div id="numi-account-telegram" hidden>',
        '<div id="numi-telegram-link-prompt">',
          '<h3>♡ Пусть ваши покупки всегда будут с вами</h3>',
          '<p>Привяжите почту, чтобы видеть свои покупки и при входе через сайт.</p>',
          '<p><strong>Это необязательно.</strong> Если пользуетесь только Telegram, все покупки останутся доступны через него.</p>',
          '<button type="button" id="numi-existing-email-open" class="numi-auth-submit">У меня уже есть аккаунт ♡</button>',
          '<button type="button" id="numi-set-email-open" class="numi-auth-link">Я впервые - добавить почту</button>',
        '</div>',
        '<p id="numi-telegram-email-linked" hidden>✓ Почта привязана. Теперь можно входить через Telegram или через сайт.</p>',
        '<form id="numi-set-email-form" hidden>',
          '<p>Это для тех, кто ещё не регистрировался через почту. Придумайте пароль для входа на сайт.</p>',
          '<label>Email<input name="email" type="email" inputmode="email" autocomplete="email" required></label>',
          '<label>Придумайте пароль<input name="password" type="password" autocomplete="new-password" maxlength="200" required></label>',
          '<label>Повторите пароль<input name="password_confirm" type="password" autocomplete="new-password" maxlength="200" required></label>',
          '<button type="submit" class="numi-auth-submit">Привязать почту</button>',
        '</form>',
        '<form id="numi-existing-email-form" hidden>',
          '<p>Введите почту и ваш прежний пароль от сайта. Новый аккаунт создавать не нужно - покупки объединим с Telegram.</p>',
          '<label>Email<input name="email" type="email" autocomplete="email" required></label>',
          '<label>Пароль от аккаунта<input name="password" type="password" autocomplete="current-password" required></label>',
          '<button class="numi-auth-submit" type="submit">Объединить аккаунты ♡</button>',
        '</form>',
      '</div>',
      '<p id="numi-account-message" class="numi-account-message" role="status" aria-live="polite" hidden></p>',
    '</section>'
  ].join("");
  const identity = overview.querySelector(".account-identity");
  if (!identity) return;
  identity.insertAdjacentHTML("afterend",html);
  // A single wallet balance in the account header, without any cart or separate store.
  const walletBadge=document.createElement("section");
  walletBadge.id="numi-wallet-account-badge";walletBadge.hidden=true;
  walletBadge.setAttribute("aria-label","Мой баланс");
  overview.querySelector(".account-identity")?.insertAdjacentElement("afterend",walletBadge);
  const walletStyle=document.createElement("style");
  walletStyle.textContent=[
    "#numi-wallet-account-badge{margin:12px 0 14px;padding:9px 16px;background:#f4f1f0;border:1px solid #e1d9d4;border-radius:15px;color:#343b39;font:14px/1.35 system-ui}",
    "#numi-wallet-account-badge .numi-wallet-main{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}",
    "#numi-wallet-account-badge .numi-wallet-total{display:block;font-size:24px;font-weight:750;line-height:1.2}",
    "#numi-wallet-account-badge .numi-wallet-caption{display:block;font-size:12px;color:#69716d}",
    "#numi-wallet-account-badge button.numi-wallet-main-button{border:0;border-radius:10px;background:#343b39;color:white;padding:10px 15px;font:600 13px system-ui;cursor:pointer}",
    "#numi-wallet-account-badge .numi-wallet-links{display:flex;gap:12px;align-items:center;margin-top:6px;flex-wrap:wrap}",
    "#numi-wallet-account-badge button.numi-wallet-small{border:0;padding:3px 0;background:transparent;color:#606963;text-decoration:underline;font:12px system-ui;cursor:pointer}",
    "#numi-wallet-account-badge .numi-wallet-topup-form{margin-top:10px;display:flex;align-items:end;gap:8px;flex-wrap:wrap}",
    "#numi-wallet-account-badge .numi-wallet-topup-form label{font-size:12px;color:#5d6561}",
    "#numi-wallet-account-badge .numi-wallet-topup-form input[type=number]{display:block;width:140px;max-width:100%;margin-top:4px;padding:8px;border:1px solid #b7aaa2;border-radius:9px;background:white;color:#343b39;font:16px system-ui}",
    "#numi-wallet-account-badge .numi-wallet-payment-methods{display:flex;gap:9px;align-items:center;flex-wrap:wrap;margin:0;padding:0;border:0}",
    "#numi-wallet-account-badge .numi-wallet-payment-methods label{display:flex;align-items:center;gap:4px;font-size:13px;color:#343b39}",
    "#numi-wallet-account-badge .numi-wallet-payment-methods input{margin:0;accent-color:#343b39}",
    "#numi-wallet-account-badge .numi-wallet-operations{margin:8px 0 0;padding:0;list-style:none;max-height:130px;overflow:auto;font-size:12px;color:#5c6561}",
    "#numi-wallet-account-badge .numi-wallet-operations li{padding:4px 0;border-bottom:1px solid #e3dfdd}",
    "#numi-wallet-account-badge .numi-wallet-feedback{font-size:12px;margin:8px 0 0;color:#5d6561}",
    "#numi-wallet-account-badge .numi-club-status{margin:4px 0 0;display:flex;flex-direction:column;gap:2px;align-items:center;text-align:center;color:#5b6961;font:12px/1.3 system-ui}",
    "#numi-wallet-account-badge .numi-wallet-links .numi-wallet-caption{flex:0 0 100%;text-align:center;line-height:1.25}",
    "#numi-wallet-account-badge .numi-club-status > span{display:block;max-width:100%;white-space:nowrap;letter-spacing:-.15px;font-size:clamp(9px,2.55vw,11px)}",
    "#numi-wallet-account-badge .numi-club-status > button.numi-club-join{display:block;width:100%;min-height:56px;margin-top:12px;padding:14px 18px;border:0;border-radius:12px;background:#176048;color:#fff;text-decoration:none;text-align:center;font:700 16px/1.3 system-ui;cursor:pointer}",
    "#numi-wallet-account-badge [hidden]{display:none!important}"
  ].join("");
  dialog.append(walletStyle);
  const topupStyle=document.createElement("style");
  topupStyle.textContent="#account-dialog .numi-wallet-topup-page[hidden]{display:none!important}\n#account-dialog .numi-wallet-topup-page{width:100%;box-sizing:border-box;padding:8px 0 28px;color:#234839;font:15px/1.5 system-ui}\n#account-dialog .numi-wallet-topup-back{border:1px solid #dcc8a0;border-radius:13px;background:#fff8eb;color:#8b672f;padding:10px 14px;min-height:46px;font:650 14px/1.3 system-ui;cursor:pointer;margin-bottom:23px}\n#account-dialog .numi-wallet-topup-page h3{margin:0 0 8px;color:#1a4937;font:normal clamp(29px,7vw,38px)/1.15 Georgia,serif}\n#account-dialog .numi-wallet-topup-intro{margin:0 0 22px;color:#607368;font-size:14px}\n#account-dialog .numi-wallet-payment-hint{display:block;padding:17px 16px;margin:0 0 20px;border:2px solid #b68c46;border-radius:15px;background:#fff8e8;color:#593d16;text-align:center;font:750 clamp(17px,4.6vw,21px)/1.35 system-ui}\n#account-dialog .numi-wallet-topup-current{margin:0 0 24px;border:1px solid #dae2d9;background:#f0f5ee;border-radius:18px;padding:16px 18px}\n#account-dialog .numi-wallet-topup-current small{display:block;color:#697b70;font-size:12px}\n#account-dialog .numi-wallet-topup-current strong{font-size:25px;line-height:1.2;color:#204635}\n#account-dialog .numi-wallet-topup-form{display:grid;gap:20px;margin:0}\n#account-dialog .numi-wallet-topup-form>label{display:block;font-weight:650;font-size:15px;color:#274b3b}\n#account-dialog .numi-wallet-topup-form input[type=number]{display:block;width:100%;min-height:54px;box-sizing:border-box;margin-top:8px;padding:11px 14px;border:1px solid #b9c8b7;border-radius:14px;background:#fff;color:#253c32;font:18px system-ui}\n#account-dialog .numi-wallet-topup-form input[type=email]{display:block;box-sizing:border-box;width:100%;min-height:49px;margin:9px 0 0;padding:10px 12px;border:1px solid #bca274;border-radius:12px;background:#fff;color:#234839;font:16px system-ui;text-align:center}\n#account-dialog .numi-wallet-payment-methods{display:flex;gap:18px;flex-wrap:wrap;margin:0;padding:0;border:0}\n#account-dialog .numi-wallet-payment-methods label{display:flex;align-items:center;gap:7px;font-size:15px;color:#274b3b}\n#account-dialog .numi-wallet-payment-methods input{accent-color:#245c46;width:18px;height:18px}\n#account-dialog .numi-wallet-topup-form button.numi-wallet-main-button{display:block;width:100%;min-height:52px;border:0;border-radius:14px;background:#224e3c;color:white;font:700 16px system-ui;cursor:pointer}\n#account-dialog .numi-wallet-topup-form button:disabled{opacity:.6;cursor:wait}\n#account-dialog .numi-wallet-topup-feedback{margin:16px 0 0;color:#4b6256;font:14px/1.5 system-ui}\n@media(max-width:700px){#account-dialog.numi-wallet-topup-active{height:calc(100dvh - 22px)!important;max-height:calc(100dvh - 22px)!important;min-height:0!important;margin:auto!important;overflow-y:auto!important;box-sizing:border-box}}\n/* Compact mobile top-up inside the existing account dialog. */\n@media(max-width:700px){\n#account-dialog.numi-wallet-topup-active{padding:14px 17px 16px!important;}\n#account-dialog.numi-wallet-topup-active .account-header{margin-bottom:9px;gap:9px;}\n#account-dialog.numi-wallet-topup-active .account-kicker{margin-bottom:3px;font-size:9px;line-height:1.15;}\n#account-dialog.numi-wallet-topup-active .account-header h2{font-size:clamp(25px,6.6vw,29px);line-height:1.08;}\n#account-dialog.numi-wallet-topup-active .account-close{width:36px;height:36px;font-size:23px;}\n#account-dialog.numi-wallet-topup-active .numi-wallet-topup-page{padding:0 0 8px;line-height:1.35;}\n#account-dialog.numi-wallet-topup-active .numi-wallet-topup-back{min-height:40px;margin:0 0 11px;padding:8px 12px;font-size:13px;}\n#account-dialog.numi-wallet-topup-active .numi-wallet-topup-page h3{margin:0 0 4px;font-size:clamp(27px,7vw,32px);line-height:1.09;}\n#account-dialog.numi-wallet-topup-active .numi-wallet-topup-intro{margin:0 0 10px;font-size:13px;line-height:1.3;}\n#account-dialog.numi-wallet-topup-active .numi-wallet-payment-hint{margin:0 0 10px;padding:9px 11px;border-radius:12px;font-size:clamp(14px,4vw,16px);line-height:1.25;}\n#account-dialog.numi-wallet-topup-active .numi-wallet-topup-current{margin:0 0 11px;padding:9px 13px;border-radius:14px;}\n#account-dialog.numi-wallet-topup-active .numi-wallet-topup-current small{font-size:12px;line-height:1.2;}\n#account-dialog.numi-wallet-topup-active .numi-wallet-topup-current strong{font-size:23px;line-height:1.1;}\n#account-dialog.numi-wallet-topup-active .numi-wallet-topup-form{gap:11px;}\n#account-dialog.numi-wallet-topup-active .numi-wallet-topup-form>label{font-size:14px;line-height:1.25;}\n#account-dialog.numi-wallet-topup-active .numi-wallet-topup-form input[type=number]{min-height:46px;margin-top:5px;padding:8px 12px;border-radius:11px;font-size:16px;}\n#account-dialog.numi-wallet-topup-active .numi-wallet-topup-form input[type=email]{min-height:44px;margin-top:5px;padding:8px 11px;border-radius:11px;font-size:16px;}\n#account-dialog.numi-wallet-topup-active .numi-wallet-topup-form>label small{margin-top:3px!important;font-size:11px!important;line-height:1.3;}\n#account-dialog.numi-wallet-topup-active .numi-wallet-payment-methods{gap:19px;}\n#account-dialog.numi-wallet-topup-active .numi-wallet-payment-methods label{font-size:14px;}\n#account-dialog.numi-wallet-topup-active .numi-wallet-topup-form button.numi-wallet-main-button{min-height:46px;border-radius:12px;font-size:15px;}\n#account-dialog.numi-wallet-topup-active .numi-wallet-topup-feedback{margin:8px 0 0;}\n}";
  // Keep the dashboard hidden if Telegram identification completes after top-up opens.
  topupStyle.textContent+="\n#account-dialog.numi-wallet-topup-active #account-overview{display:none!important}";
  topupStyle.textContent+="\n#account-dialog .numi-wallet-payment-hint[hidden]{display:none!important}";
  topupStyle.textContent+="\n#account-dialog .numi-wallet-main-button[hidden]{display:none!important}";
  topupStyle.textContent+="\n#account-dialog .numi-wallet-external-pay{display:block;box-sizing:border-box;width:100%;margin:12px 0 0;padding:14px 18px;border-radius:14px;background:#1d614b;color:#fff;text-align:center;text-decoration:none;font:700 16px/1.35 system-ui}\n#account-dialog .numi-wallet-external-pay[hidden]{display:none!important}";
  dialog.append(topupStyle);
  const walletMain=document.createElement("div");walletMain.className="numi-wallet-main";
  const walletText=document.createElement("div");
  const walletCaption=document.createElement("small");walletCaption.className="numi-wallet-caption";walletCaption.textContent="Мой баланс";
  const walletAmount=document.createElement("strong");walletAmount.className="numi-wallet-total";walletAmount.textContent="0 ₽";
  const walletBonus=document.createElement("div");walletBonus.hidden=true;
  walletBonus.className="numi-wallet-bonus-points";
  walletBonus.style.cssText="font-size:16px;font-weight:700;line-height:1.4;color:#111;margin-top:8px";
  walletBonus.setAttribute("aria-label","Отдельный бонусный баланс");
  walletText.append(walletCaption,walletAmount,walletBonus);
  const topupToggle=document.createElement("button");topupToggle.type="button";
  topupToggle.className="numi-wallet-main-button";topupToggle.textContent="Пополнить";
  const foreignPaymentLink=document.createElement("a");
  foreignPaymentLink.className="numi-wallet-foreign-payment-link";
  foreignPaymentLink.href="/foreign-card-payment.html";
  foreignPaymentLink.target="_blank";
  foreignPaymentLink.rel="noopener noreferrer";
  foreignPaymentLink.textContent="Как оплатить иностранной картой?";
  foreignPaymentLink.style.cssText="color:#24533f;font:600 12px/1.3 system-ui;text-decoration:underline;text-underline-offset:3px;max-width:175px;flex:0 1 155px;text-align:right;overflow-wrap:normal";
  foreignPaymentLink.addEventListener("click",event=>{
    const mini=window.Telegram?.WebApp;
    if(mini?.openLink&&mini.platform&&mini.platform!=="unknown"){
      try{mini.openLink(foreignPaymentLink.href);event.preventDefault();}catch(_){}
    }
  });
  const walletActions=document.createElement("div");
  walletActions.style.cssText="display:flex;align-items:center;justify-content:space-between;gap:12px;width:100%;flex-wrap:nowrap";
  walletActions.append(topupToggle,foreignPaymentLink);
  walletMain.append(walletText,walletActions);
  const walletForm=document.createElement("form");walletForm.className="numi-wallet-topup-form";
  const amountLabel=document.createElement("label");amountLabel.textContent="Сумма, ₽";
  const amountInput=document.createElement("input");amountInput.type="number";amountInput.min="1";amountInput.max="100000";
  amountInput.step="1";amountInput.required=true;amountInput.placeholder="Введите сумму";amountInput.inputMode="numeric";
  amountLabel.append(amountInput);
  const receiptLabel=document.createElement("label");
  receiptLabel.textContent="Введите почту для получения чека";
  receiptLabel.hidden=true;
  const receiptInput=document.createElement("input");
  receiptInput.type="email";receiptInput.autocomplete="email";
  receiptInput.inputMode="email";receiptInput.maxLength=254;
  receiptInput.placeholder="name@example.ru";
  receiptInput.setAttribute("aria-label","Email для отправки электронного чека");
  const receiptNote=document.createElement("small");
  receiptNote.textContent="Только для чека. Регистрация и подтверждение почты не нужны.";
  receiptNote.style.cssText="display:block;margin-top:5px;color:#697b70;font-weight:400;font-size:12px";
  receiptLabel.append(receiptInput,receiptNote);
  const methodGroup=document.createElement("fieldset");methodGroup.className="numi-wallet-payment-methods";methodGroup.hidden=true;
  const telegramCheckout=isTelegram()||
    Boolean(window.Telegram?.WebApp?.platform && window.Telegram.WebApp.platform!=="unknown");
  const paymentMethods=[["bank_card","Картой российского банка"],["yoo_money","ЮMoney"]];
  const methodRadios=paymentMethods.map(([value,label],index)=>{
    const choice=document.createElement("label"),input=document.createElement("input");
    input.type="radio";input.name="numi-wallet-payment-method";input.value=value;input.checked=index===0;
    choice.append(input,document.createTextNode(label));methodGroup.append(choice);
    return input;
  });
  let walletMode=null;
  let ownerSmartCheckout=false;
  let savedMethodVersion=null;
  const savedChoice=document.createElement("label");
  savedChoice.hidden=true;
  const savedInput=document.createElement("input");savedInput.type="checkbox";
  savedChoice.append(savedInput,document.createTextNode(" Использовать сохранённый способ оплаты"));
  let topupSubmitting=false;
  const pay=document.createElement("button");pay.type="submit";pay.className="numi-wallet-main-button";pay.textContent="Перейти к оплате";pay.disabled=true;
  function updateTopupAction(){
    const value=Number(amountInput.value);
    pay.textContent=savedInput.checked&&savedMethodVersion&&Number.isInteger(value)&&value>0
      ? "Оплатить "+value.toLocaleString("ru-RU")+" ₽" : "Перейти к оплате";
  }
  savedInput.addEventListener("change",()=>{updateTopupAction();scheduleExternalPayment();});
  amountInput.addEventListener("input",()=>{updateTopupAction();scheduleExternalPayment();});
  receiptInput.addEventListener("input",()=>{if(current?.id&&receiptInput.checkValidity())rememberReceipt(current.id,receiptInput.value);scheduleExternalPayment();});
  methodRadios.forEach(input=>input.addEventListener("change",scheduleExternalPayment));
  walletForm.append(amountLabel,receiptLabel,methodGroup,savedChoice,pay);
  const walletLinks=document.createElement("div");walletLinks.className="numi-wallet-links";
  const ledgerToggle=document.createElement("button");ledgerToggle.type="button";ledgerToggle.className="numi-wallet-small";
  ledgerToggle.textContent="История операций";
  const testNote=document.createElement("small");testNote.className="numi-wallet-caption";
  testNote.textContent="Тестовый режим · без настоящих списаний";
  walletLinks.append(ledgerToggle,testNote);
  const clubLine=document.createElement("div");clubLine.className="numi-club-status";
  const clubText=document.createElement("span");clubText.textContent="Проверяем подписку…";
  const clubJoin=document.createElement("button");clubJoin.type="button";
  clubJoin.className="numi-club-join";clubJoin.textContent="Подробности клуба";clubJoin.hidden=true;
  clubJoin.addEventListener("click",()=>{
    // Inform first: show the existing club benefits and tariff comparison,
    // not the purchase flow.
    const pricesTile=overview.querySelector('[data-account-panel="prices"]');
    if(pricesTile){pricesTile.click();return;}
    walletFeedback.hidden=false;
    walletFeedback.textContent="Не удалось открыть преимущества клуба.";
  });
  const clubRemaining=document.createElement("strong");
  clubRemaining.style.cssText="display:block;color:#c70b20;font:750 15px/1.35 system-ui;text-align:center;margin:3px 0";
  clubRemaining.hidden=true;clubLine.append(clubText,clubRemaining,clubJoin);
  const ledger=document.createElement("ul");ledger.className="numi-wallet-operations";ledger.hidden=true;
  const walletFeedback=document.createElement("p");walletFeedback.className="numi-wallet-feedback";walletFeedback.hidden=true;
  walletBadge.append(walletMain,clubLine,walletLinks,ledger,walletFeedback);
  // Show a dedicated cabinet screen: no nested expanding top-up window.
  const topupPage=document.createElement("section");
  topupPage.className="numi-wallet-topup-page";topupPage.hidden=true;
  topupPage.setAttribute("aria-labelledby","numi-wallet-topup-title");
  const topupBack=document.createElement("button");topupBack.type="button";
  topupBack.className="numi-wallet-topup-back";topupBack.textContent="← Назад в личный кабинет";
  const topupTitle=document.createElement("h3");topupTitle.id="numi-wallet-topup-title";
  topupTitle.textContent="Пополнение баланса";
  const topupIntro=document.createElement("p");topupIntro.className="numi-wallet-topup-intro";
  topupIntro.textContent="Введите сумму и выберите способ оплаты.";
  const vpnTip=document.createElement("small");
  vpnTip.className="numi-wallet-vpn-tip";
  vpnTip.textContent="Если оплата не проходит, попробуйте отключить VPN на странице ЮKassa.";
  vpnTip.style.cssText="display:block;margin:10px 0 0;color:#6b7b70;font:12px/1.35 system-ui";
  const topupCurrent=document.createElement("div");topupCurrent.className="numi-wallet-topup-current";
  const topupCurrentLabel=document.createElement("small");topupCurrentLabel.textContent="Текущий баланс";
  const topupCurrentAmount=document.createElement("strong");topupCurrentAmount.textContent="0 ₽";
  topupCurrent.append(topupCurrentLabel,topupCurrentAmount);
  const topupFeedback=document.createElement("p");topupFeedback.className="numi-wallet-topup-feedback";
  topupFeedback.setAttribute("role","status");topupFeedback.hidden=true;
  topupPage.append(topupBack,topupTitle,topupIntro,topupCurrent,walletForm,vpnTip,topupFeedback);
  profile.append(topupPage);
  function showTopupPage(){
    overview.hidden=true;
    topupPage.hidden=false;
    dialog.classList.add("numi-wallet-topup-active");
    topupCurrentAmount.textContent=walletAmount.textContent;
    pay.disabled=topupSubmitting||walletMode===null;
    topupMessage(walletPaymentNotice);
    scheduleExternalPayment();
    dialog.scrollTop=0;
  }
  function leaveTopupPage(){
    amountInput.blur();
    topupPage.hidden=true;overview.hidden=false;
    dialog.classList.remove("numi-wallet-topup-active");
    dialog.scrollTop=0;
  }
  // The shared Club checkout has already verified the account and calculated the shortfall.
  // Reuse this exact existing top-up form on the main page; no payment is started here.
  window.addEventListener("numi:club-topup-open",event=>{
    const detail=event.detail;
    if(!current||String(current.id)!==String(detail?.accountId)||profile.hidden||walletMode===null||topupSubmitting)return;
    const required=Number(detail.amountRub);
    if(!Number.isSafeInteger(required)||required<1||required>100000)return;
    try{
      if(!dialog.open)dialog.showModal();
      for(const pane of dialog.querySelectorAll("[data-account-content]"))pane.hidden=true;
      amountInput.value=String(required);
      showTopupPage();
      event.preventDefault();
      void refreshWalletBadge();
    }catch(_){}
  });
  topupToggle.addEventListener("click",showTopupPage);
  topupBack.addEventListener("click",leaveTopupPage);
  dialog.addEventListener("close",()=>{
    topupPage.hidden=true;
    dialog.classList.remove("numi-wallet-topup-active");
  });
  ledgerToggle.addEventListener("click",()=>{ledger.hidden=!ledger.hidden;});
  let walletReturnBusy=false;
  let walletPaymentNotice="";
  const topupIdValid=id=>/^[a-f0-9-]{36}$/i.test(id||"");
  const lastTopupKey=accountId=>"numi-last-wallet-topup-"+accountId;
  const topupFinished=status=>["credited","canceled","review"].includes(status);
  function topupMessage(message){
    topupFeedback.hidden=!message;
    topupFeedback.textContent=message;
  }
  function walletTopupNotice(status){
    walletPaymentNotice={
      credited:"Пополнение подтверждено. Баланс обновлён.",
      canceled:"ЮKassa отменила платёж. Можно попробовать снова или выбрать другой способ.",
      review:"Платёж проверяется. Дождитесь результата перед новой попыткой.",
      pending_receipt:"Оплата прошла. Ожидаем подтверждения чека.",
      pending:"ЮKassa ещё ждёт подтверждения платежа."
    }[status]||"Не удалось подтвердить статус оплаты.";
    if(status==="credited")amountInput.value="";
    if(status!=="pending")preparedTopup=null;
    walletFeedback.hidden=false;
    walletFeedback.textContent=walletPaymentNotice;
    if(!topupPage.hidden)topupMessage(walletPaymentNotice);
  }
  function rememberTopup(accountId, id, intent){
    const record={id,keyName:intent.keyName,requestKey:intent.payload.request_key};
    sessionStorage.setItem(lastTopupKey(accountId),JSON.stringify(record));
    return record;
  }
  function storedTopup(accountId){
    try{return JSON.parse(sessionStorage.getItem(lastTopupKey(accountId)));}
    catch(_){return null;}
  }
  function clearTopup(accountId, record){
    if(!record)return;
    if(sessionStorage.getItem(record.keyName)===record.requestKey){
      sessionStorage.removeItem(record.keyName);
      sessionStorage.removeItem(record.keyName+"-receipt");
    }
    if(storedTopup(accountId)?.id===record.id)sessionStorage.removeItem(lastTopupKey(accountId));
  }
  async function walletReturnedPayment(checkLast=false){
    if(!current||walletReturnBusy||topupSubmitting||document.hidden)return;
    const accountId=current.id;
    const url=new URL(location.href);
    const returned=url.searchParams.get("wallet_topup");
    const record=storedTopup(accountId);
    const topupId=topupIdValid(returned)?returned:checkLast?record?.id:null;
    if(!topupIdValid(topupId))return;
    walletReturnBusy=true;
    try{
      const result=await request("wallet_sync",{topup_id:topupId});
      if(current?.id!==accountId)return;
      walletTopupNotice(result.status);
      if(topupFinished(result.status)){
        if(result.status!=="review"&&record?.id===topupId)clearTopup(accountId,record);
        if(topupId===returned){
          url.searchParams.delete("wallet_topup");
          history.replaceState(null,"",url.pathname+url.search+url.hash);
        }
      }
      return result.status==="credited";
    }catch(_){
      if(current?.id===accountId){
        walletPaymentNotice="Не удалось проверить оплату. Статус можно проверить при повторном входе в кабинет.";
        walletFeedback.hidden=false;
        walletFeedback.textContent=walletPaymentNotice;
      }
    }finally{walletReturnBusy=false;}
  }
  async function checkWalletReturn(){
    if(await walletReturnedPayment(true))await refreshWalletBadge();
  }
  window.addEventListener("pageshow",()=>{void checkWalletReturn();});
  window.addEventListener("focus",()=>{void checkWalletReturn();});
  document.addEventListener("visibilitychange",()=>{if(!document.hidden)void checkWalletReturn();});
  function directPaymentUrl(raw){
    if(typeof raw!=="string")throw new Error("ЮKassa пока не вернула платёжную ссылку.");
    const url=new URL(raw);
    if(url.protocol!=="https:"||url.port||url.username||url.password||
      !["yookassa.ru","yoomoney.ru"].some(host=>url.hostname===host||url.hostname.endsWith("."+host)))
      throw new Error("ЮKassa вернула недопустимый адрес оплаты.");
    return url.href;
  }
  function directIntent(amount,method,email){
    const keyName="numi-topup-request-"+walletMode+"-"+method+"-"+amount+(method==="saved"?"-"+savedMethodVersion:"");
    const emailName=keyName+"-receipt";
    let key=sessionStorage.getItem(keyName);
    if(!topupIdValid(key)){
      key=crypto.randomUUID();
      sessionStorage.setItem(keyName,key);
      if(walletMode==="live")sessionStorage.setItem(emailName,email);
    }else if(walletMode==="live"&&sessionStorage.getItem(emailName)&&
      sessionStorage.getItem(emailName)!==email){
      throw new Error("Для незавершённой оплаты укажите прежний email для чека.");
    }
    const payload={amount_rub:amount,request_key:key};
    if(walletMode==="live"){
      payload.payment_method=(method==="smart"||method==="saved")?"bank_card":method;
      if(method==="smart"||method==="saved")payload.owner_smart_checkout=true;
      if(method==="saved")payload.saved_method_version=savedMethodVersion;
      payload.receipt_email=email;
    }
    return {payload,keyName};
  }
  // Prepare an idempotent payment after the customer finishes entering details.
  // This lets the actual tap open the existing YooKassa URL in an external browser.
  // Keep YooKassa in the same Telegram WebView as direct Club checkout.
  // Existing return_url and wallet_sync handle the payment on return.
  const telegramExternal=false;
  let preparedTopup=null,prepareTimer=null,prepareSequence=0;
  function paymentSelection(){
    const amount=Number(amountInput.value);
    const email=receiptInput.value.trim().toLowerCase();
    const method=walletMode==="live"?(ownerSmartCheckout?
      (savedInput.checked&&savedMethodVersion?"saved":"smart"):
      methodRadios.find(input=>input.checked).value):"bank_card";
    return {amount,email,method,key:String(current?.id)+"|"+amount+"|"+email+"|"+method};
  }
  function scheduleExternalPayment(){
    if(!telegramExternal||!current||walletMode!=="live"||topupPage.hidden)return;
    clearTimeout(prepareTimer);
    const seq=++prepareSequence, selection=paymentSelection();
    if(preparedTopup?.key===selection.key){pay.disabled=false;updateTopupAction();return;}
    preparedTopup=null;
    if(!Number.isInteger(selection.amount)||selection.amount<1||selection.amount>100000||
       !selection.email||!receiptInput.checkValidity()){
      pay.disabled=false;updateTopupAction();return;
    }
    pay.disabled=true;
    pay.textContent="Готовим оплату…";
    topupMessage("Подготавливаем безопасную ссылку на оплату.");
    prepareTimer=setTimeout(async()=>{
      const accountId=current.id;
      try{
        const intent=directIntent(selection.amount,selection.method,selection.email);
        const result=await request("wallet_topup",intent.payload);
        if(seq!==prepareSequence||current?.id!==accountId)return;
        if(!topupIdValid(result.topup_id))throw new Error("Не удалось проверить номер пополнения.");
        const record=rememberTopup(accountId,result.topup_id,intent);
        let status=result.credited?"credited":result.status||"pending";
        if((result.reused===true&&status==="pending")||status==="succeeded")
          status=(await request("wallet_sync",{topup_id:record.id})).status;
        if(seq!==prepareSequence||current?.id!==accountId)return;
        if(status!=="pending"){
          walletTopupNotice(status);
          if(status==="credited"||status==="canceled")clearTopup(accountId,record);
          pay.disabled=false;updateTopupAction();
          return;
        }
        preparedTopup={key:selection.key,url:directPaymentUrl(result.confirmation_url),accountId};
        pay.disabled=false;updateTopupAction();
        topupMessage("Ссылка готова. Нажмите «Перейти к оплате».");
      }catch(error){
        if(seq===prepareSequence&&current?.id===accountId){
          pay.disabled=false;updateTopupAction();
          topupMessage(error?.message||"Не удалось подготовить оплату. Попробуйте ещё раз.");
        }
      }
    },850);
  }
  walletForm.addEventListener("submit",async event=>{
    event.preventDefault();
    if(!current||walletMode===null||topupSubmitting)return;
    if(walletReturnBusy){
      topupMessage("Проверяем статус предыдущей оплаты.");
      return;
    }
    const amount=Number(amountInput.value);
    if(!Number.isInteger(amount)||amount<1||amount>100000){topupMessage("Введите сумму от 1 до 100 000 ₽.");return;}
    const email=receiptInput.value.trim().toLowerCase();
    if(walletMode==="live"&&(!email||!receiptInput.checkValidity())){topupMessage("Проверьте адрес почты для чека.");receiptInput.focus();return;}
    const accountId=current.id;
    const method=walletMode==="live"?(ownerSmartCheckout?(savedInput.checked&&savedMethodVersion?"saved":"smart"):methodRadios.find(input=>input.checked).value):"bank_card";
    if(telegramExternal){
      const selection=paymentSelection();
      if(preparedTopup?.key!==selection.key||preparedTopup.accountId!==accountId){
        topupMessage("Подождите, ссылка на оплату ещё готовится.");
        scheduleExternalPayment();
        return;
      }
      try{
        window.Telegram.WebApp.openLink(preparedTopup.url);
        topupMessage("Оплата открыта в браузере. После неё вернитесь сюда.");
      }catch(error){
        topupMessage("Не удалось открыть браузер. Повторите нажатие.");
      }
      return;
    }
    const abort=new AbortController();
    const timeout=setTimeout(()=>abort.abort(),28000);
    topupSubmitting=true;
    pay.disabled=true;
    amountInput.disabled=receiptInput.disabled=methodGroup.disabled=savedInput.disabled=true;
    pay.textContent="Готовим оплату…";
    walletPaymentNotice="";
    topupMessage("Открываем страницу оплаты…");
    let refreshBalance=false;
    try{
      const intent=directIntent(amount,method,email);
      const result=await request("wallet_topup",intent.payload,abort.signal);
      if(current?.id!==accountId)return;
      if(!topupIdValid(result.topup_id))throw new Error("Не удалось проверить номер пополнения.");
      const record=rememberTopup(accountId,result.topup_id,intent);
      // Verify a previously created payment before opening its saved link again.
      let status=result.credited?"credited":result.status||"pending";
      if((result.reused===true&&status==="pending")||status==="succeeded"){
        status=(await request("wallet_sync",{topup_id:record.id},abort.signal)).status;
      }
      if(current?.id!==accountId)return;
      if(status!=="pending"){
        walletTopupNotice(status);
        if(status==="credited"||status==="canceled")clearTopup(accountId,record);
        refreshBalance=status==="credited";
        return;
      }
      if(method==="saved"&&!result.confirmation_url){
        status=(await request("wallet_sync",{topup_id:record.id},abort.signal)).status;
        walletTopupNotice(status);
        if(status==="credited"||status==="canceled")clearTopup(accountId,record);
        refreshBalance=status==="credited";
        return;
      }
      if(dialog.open&&!topupPage.hidden){
        const paymentUrl=directPaymentUrl(result.confirmation_url);
        location.assign(paymentUrl);
      }
    }catch(error){
      if(current?.id===accountId)topupMessage(error?.name==="AbortError"?
        "ЮKassa долго отвечает. Повторное нажатие проверит ту же попытку оплаты.":
        error?.message||"Не удалось открыть оплату.");
    }finally{
      clearTimeout(timeout);
      topupSubmitting=false;
      amountInput.disabled=receiptInput.disabled=methodGroup.disabled=savedInput.disabled=false;
      pay.disabled=walletMode===null;
      updateTopupAction();
      if(refreshBalance)void refreshWalletBadge();
    }
  });
  // These controls are bound to the authenticated server account, never to
  // an unverified localStorage subscription flag or a browser-side price.
  const subscriptionFeedback=document.getElementById("numi-subscription-feedback");
  const subscriptionEntries=[
    {code:"club_month",short:"club",name:"Клуб",price:49000},
    {code:"school_week",short:"school",name:"Самоучитель нумерологии",price:14900}
  ];
  // A subscription is an explicitly ordered recurring purchase, not a pre-checked box.
  // The buyer confirms clear price/frequency/cancellation terms by clicking its
  // dedicated subscribe button. One-off wallet purchases remain separate.
  const subscriptionAutopay=new Map();
  for(const entry of subscriptionEntries){
    const renew=document.getElementById("numi-"+entry.short+"-subscription-renew");
    if(!renew)continue;
    const row=document.createElement("div");
    row.className="numi-subscription-autopay";

    const period=entry.code==="club_month"?"каждый месяц":"каждые 7 дней";
    const price=(entry.price/100)+" ₽";

    const email=document.createElement("input");
    email.type="email";email.autocomplete="email";email.maxLength=254;
    email.placeholder="Email для чека";email.setAttribute("aria-label","Email для электронного чека за подписку");
    email.className="numi-subscription-email";
    const payAuto=document.createElement("button");
    payAuto.type="button";payAuto.className="numi-subscription-card-pay";
    payAuto.textContent="Оформить подписку";
    payAuto.disabled=true;
    const terms=document.createElement("p");
    terms.className="numi-subscription-note";
    terms.textContent="Нажимая кнопку, вы соглашаетесь на сохранение способа оплаты ЮKassa "+
      "и списание "+price+" "+period+" до отмены. "+
      "Отключение и отвязка карты — здесь, в «Моих подписках». Оплаченный срок сохраняется.";
    row.append(email,payAuto,terms);
    // Show the default subscription offer FIRST, then optional one-off payment.
    const actions=renew.closest(".account-actions");
    if(actions)actions.insertAdjacentElement("beforebegin",row);
    else renew.insertAdjacentElement("beforebegin",row);
    renew.classList.remove("account-primary");
    renew.classList.add("account-secondary");
    const ui={row,email,payAuto,available:false};
    subscriptionAutopay.set(entry.code,ui);
    payAuto.addEventListener("click",async()=>{
      if(subscriptionBusy||!current||!ui.available)return;
      const address=email.value.trim().toLowerCase();
      if(!address||!email.checkValidity()){
        subscriptionMessage("Введите корректный email для чека.");
        email.focus();return;
      }
      const keyId="numi-subscription-card-"+entry.code;
      let key=sessionStorage.getItem(keyId);
      if(!key||!/^[a-f0-9-]{36}$/i.test(key)){
        key=crypto.randomUUID();sessionStorage.setItem(keyId,key);
      }
      subscriptionBusy=true;payAuto.disabled=true;
      subscriptionMessage("Открываем безопасную оплату подписки в ЮKassa…");
      try{
        const result=await request("subscription_checkout",{
          product_code:entry.code,receipt_email:address,
          auto_renew_consent:true,request_key:key
        });
        if(result.test!==false||!result.checkout_id)
          throw new Error("Сервер не подтвердил заказ подписки.");
        if(!result.confirmation_url){
          const verified=await request("subscription_status",{checkout_id:result.checkout_id});
          if(verified.status==="paid"){
            sessionStorage.removeItem(keyId);
            subscriptionMessage("Подписка оплачена. Автопродление: "+
              (verified.auto_renew===true?"включено.":"не включено."));
            await refreshWalletBadge();
          }else{
            subscriptionMessage("Платёж ещё проверяется ЮKassa. Повторное списание не создаём.");
          }
          return;
        }
        const url=new URL(result.confirmation_url);
        if(url.protocol!=="https:"||url.port||url.username||url.password||
          !["yookassa.ru","yoomoney.ru"].some(host=>
            url.hostname===host||url.hostname.endsWith("."+host)))
          throw new Error("Небезопасный адрес платежной формы.");
        location.assign(url.href);
      }catch(error){
        subscriptionMessage(error?.message||"Не удалось начать оплату подписки.");
      }finally{subscriptionBusy=false;payAuto.disabled=!ui.available;}
    });
  }
  let subscriptionBusy=false;
  function subscriptionUntil(raw){
    if(typeof raw!=="string"||!raw)return "";
    const date=new Date(raw.replace(" ","T")+"Z");
    return Number.isNaN(date.getTime())?"":date.toLocaleDateString("ru-RU",{
      timeZone:"UTC",day:"numeric",month:"long",year:"numeric"
    });
  }
  let lastClubExpiry=null;
  let lastClubTitle="";
  function activeClubTitle(info){
    return info?.price_kopeks===99000?"Клуб Премиум активен":info?.price_kopeks===100?"Клуб на сутки активен":"Клуб активен";
  }
  function paintClubRemaining(){
    const label=lastClubExpiry?globalThis.numiClubRemaining?.(lastClubExpiry)||"":"";
    clubRemaining.textContent=label;clubRemaining.hidden=!label;
    for(const node of dialog.querySelectorAll("[data-club-remaining]")){
      node.textContent=label;node.hidden=!label;
      if(node.closest('[data-account-content="prices"]')){
        let title=node.previousElementSibling;
        if(!title?.hasAttribute("data-club-active-label")){
          title=document.createElement("strong");title.setAttribute("data-club-active-label","");
          title.style.cssText="display:block;text-align:center;color:#174e3c;font:750 17px/1.35 system-ui;margin:9px 0 0";
          node.before(title);
        }
        title.textContent=lastClubTitle;title.style.display=lastClubTitle?"block":"none";
      }
    }
  }
  dialog.addEventListener("click",event=>{
    if(event.target.closest?.("[data-account-panel],[data-account-back]"))paintClubRemaining();
  });
  function renderSubscriptions(response){
    const activeClub=response?.subscriptions?.find(s=>s.product_code==="club_month"&&s.active===true);
    lastClubTitle=response?.club_active===true?activeClubTitle(activeClub):"";
    lastClubExpiry=response?.club_active===true
      ?response.club_expires_at||response.subscriptions?.find(s=>s.product_code==="club_month"&&s.active===true)?.expires_at||null:null;
    const summary=dialog.querySelector('[data-account-content="club"] .account-plan-summary');
    if(summary){
      const title=summary.querySelector("strong"),desc=summary.querySelector("p:not([data-club-remaining])");
      if(title)title.textContent=response?.club_active===true?lastClubTitle:response&&Number(response.pending_subscriptions)>0?"Проверяем оплату":response?"Клуб не подключён":"Проверяем подписку";
      if(desc)desc.textContent=response?.club_active===true
        ?(lastClubExpiry?"Доступ до "+new Date(lastClubExpiry.replace(" ","T")+"Z").toLocaleString("ru-RU",{day:"numeric",month:"long",hour:"2-digit",minute:"2-digit"}):"Клубные цены действуют.")
        :response&&Number(response.pending_subscriptions)>0?"Повторно оплачивать не нужно, если деньги уже списаны.":"Здесь отображается срок оплаченного доступа.";
    }
    paintClubRemaining();
    const plans=Array.isArray(response?.club_plans)&&response.club_plans.length===3;
    const planAccount=current?.id;
    if(plans||document.getElementById('numi-club-plan-list')?.dataset.initialized){
      void import('/club-plans.js?v=bonus-lifecycle-20261221').then(m=>{
        if(current?.id!==planAccount)return;
        m.renderClubPlans(response?{...response,linked_receipt_email:current?.email_verified===true?current.email:null,saved_receipt_email:savedReceipt(planAccount)}:response,{request,accountId:planAccount,onPaid:async()=>{
          await refreshWalletBadge();void refreshReferral(true);window.dispatchEvent(new Event('numi:club-activated'));
        }});
        const url=new URL(location.href);
        if(plans&&url.searchParams.get('club_plans')==='1'){
          overview.querySelector('[data-account-panel="prices"]')?.click();
          url.searchParams.delete('club_plans');history.replaceState(null,'',url.pathname+url.search+url.hash);
        }
      }).catch(()=>{});
    }
    const subs=Array.isArray(response?.subscriptions)?response.subscriptions:[];
    for(const entry of subscriptionEntries){
      const info=subs.find(item=>item?.product_code===entry.code);
      const status=document.getElementById("numi-"+entry.short+"-subscription-status");
      const renew=document.getElementById("numi-"+entry.short+"-subscription-renew");
      const cancel=document.getElementById("numi-"+entry.short+"-subscription-cancel");
      if(!status||!renew||!cancel)continue;
      if(!info){
        status.textContent="Не удалось загрузить статус подписки.";
        renew.disabled=true;cancel.disabled=true;cancel.hidden=false;
        const ui=subscriptionAutopay.get(entry.code);
        if(ui){ui.available=false;ui.payAuto.disabled=true;ui.row.hidden=true;}continue;
      }
      if(entry.code==='club_month'){
        const title=document.getElementById('numi-club-subscription-title');
        if(title)title.textContent=info.active===true?activeClubTitle(info):'Клуб';
      }
      const until=info.price_kopeks===100&&info.expires_at
        ?new Date(info.expires_at.replace(' ','T')+'Z').toLocaleString('ru-RU',{day:'numeric',month:'long',hour:'2-digit',minute:'2-digit'})
        :subscriptionUntil(info.expires_at);
      status.textContent=info.active===true
        ?(entry.code==='club_month'?"Действует":"Активна")+(until?" до "+until:"")+
          (info.auto_renew===true?" · автопродление включено":
           info.payment_method_attached===true?" · автосписаний нет, карту можно отвязать":" · автосписаний нет")
        : entry.code==='club_month'&&Number(response?.pending_subscriptions)>0
          ?(response.subscription_check==="pending_receipt"?"Оплата подтверждена, ожидаем регистрацию чека.":"Проверяем оплату Клуба.")
          : "Не подключена"+(until?" · предыдущий период закончился "+until:"");
      renew.textContent=info.active===true
        ?"Продлить с баланса"
        :"Разовая оплата с баланса";
      if(plans&&entry.code==='club_month')renew.textContent=info.active===true?'Обновить или сменить тариф':'Выбрать тариф';
      renew.disabled=subscriptionBusy;
      const auto=subscriptionAutopay.get(entry.code);
      if(auto){
        auto.available=info.recurring_available===true;
        auto.row.hidden=(plans&&entry.code==='club_month')||walletMode!=="live"||info.auto_renew===true;
        auto.payAuto.disabled=!auto.available||subscriptionBusy;

      }
      // Keep cancellation visible beside the one-off purchase, even for a guest
      // without an active subscription. Only enable an actual cancellation.
      cancel.hidden=false;
      cancel.disabled=subscriptionBusy||!(info.active===true||info.auto_renew===true||info.payment_method_attached===true);
      cancel.textContent="Отменить подписку";
    }
    const clubNote=document.getElementById("numi-personal-club-price-note");
    if(clubNote){
      clubNote.textContent=response?.club_active===true
        ?"Подписка активна. Клубные цены уже действуют."
        :"Клубные цены действуют при активной подписке.";
    }
    document.documentElement.classList.toggle("numi-club-active",response?.club_active===true);
  }
  function subscriptionMessage(message){
    if(subscriptionFeedback)subscriptionFeedback.textContent=message;
  }
  let subscriptionReturnHandled=false;
  async function subscriptionReturnedPayment(){
    if(subscriptionReturnHandled)return;
    const params=new URLSearchParams(location.search);
    const id=params.get("subscription_checkout");
    if(!id||!/^[a-f0-9-]{36}$/i.test(id))return;
    subscriptionReturnHandled=true;
    try{
      const response=await request("subscription_status",{checkout_id:id});
      const state=response.status;
      subscriptionMessage(state==="paid"
        ? "Подписка оплачена. "+(response.auto_renew===true
          ?"Автопродление активно. Отключить его можно в личном кабинете."
          :"Автопродление не включено; доступ оплачен.")
        :state==="pending_receipt"?"Платёж принят, ожидаем регистрацию чека."
        :["canceled","cancelled"].includes(state)?"Оплата подписки отменена."
        :state==="refunded"?"Оплата подписки возвращена."
        :"Проверяем подтверждение платежа ЮKassa.");
      if(["paid","canceled","cancelled","refunded"].includes(state)){
        for(const entry of subscriptionEntries)
          sessionStorage.removeItem("numi-subscription-card-"+entry.code);
        try{for(const key of Object.keys(sessionStorage))if(key.startsWith('numi-club-plan-v1:'+current?.id+':card:'))sessionStorage.removeItem(key);}catch(_){}
        params.delete("subscription_checkout");
        history.replaceState(null,"",location.pathname+
          (params.toString()?"?"+params:"")+location.hash);
      }else{
        subscriptionReturnHandled=false;
      }
    }catch(_){
      subscriptionReturnHandled=false;
      subscriptionMessage("Платёж проверяется. Без подтверждения ЮKassa новый срок не выдаётся.");
    }
  }
  for(const entry of subscriptionEntries){
    document.getElementById("numi-"+entry.short+"-subscription-renew")?.addEventListener("click",async()=>{
      if(subscriptionBusy||!current)return;
      if(entry.code==='club_month'&&document.getElementById('numi-club-plan-list')?.dataset.enabled==='1'){
        overview.querySelector('[data-account-panel="prices"]')?.click();return;
      }
      subscriptionBusy=true;subscriptionMessage("Проверяем цену и баланс…");
      try{
        const module=await import("/wallet-client.js?v=bonus-lifecycle-20261221");
        const host=document.createElement("div");
        subscriptionFeedback.replaceChildren(host);
        await module.showInlinePurchase({product_code:entry.code},host,async()=>{
          subscriptionMessage(entry.name+" оплачена. Срок доступа обновлён.");
          await refreshWalletBadge();
          void refreshReferral(true);
          window.dispatchEvent(new Event("numi:club-activated"));
        });
      }catch(error){
        subscriptionMessage(error?.message||"Не удалось продлить подписку. Деньги не списываем повторно.");
      }finally{subscriptionBusy=false;}
    });
    document.getElementById("numi-"+entry.short+"-subscription-cancel")?.addEventListener("click",async()=>{
      if(subscriptionBusy||!current)return;
      subscriptionBusy=true;subscriptionMessage("Отключаем будущие списания…");
      try{
        const result=await request("subscription_cancel",{product_code:entry.code});
        if(result.auto_renew!==false||result.access_unchanged!==true||
          (result.test===false&&result.payment_method_unlinked!==true))
          throw new Error("Сервер не подтвердил отключение и отвязку карты.");
        subscriptionMessage("Будущие списания отключены, привязка карты удалена. Уже оплаченный период сохраняется.");
        await refreshWalletBadge();
      }catch(error){
        subscriptionMessage(error?.message||"Не удалось отключить автопродление.");
      }finally{subscriptionBusy=false;}
    });
  }
  let pendingWalletRefreshTimer=null;
  let pendingWalletRefreshCount=0;
  function scheduleWalletPendingRefresh(response){
    const pending=response?.test===false && (Number(response.pending_topups)>0||Number(response.pending_subscriptions)>0);
    if(!pending){
      pendingWalletRefreshCount=0;
      if(pendingWalletRefreshTimer!==null){
        clearTimeout(pendingWalletRefreshTimer);
        pendingWalletRefreshTimer=null;
      }
      return;
    }
    // The next status call queries YooKassa for THIS signed-in account only.
    // Do not create another payment or retry wallet_topup in this loop.
    if(pendingWalletRefreshTimer!==null||pendingWalletRefreshCount>=45||!dialog.open)return;
    pendingWalletRefreshCount++;
    pendingWalletRefreshTimer=setTimeout(()=>{
      pendingWalletRefreshTimer=null;
      if(current&&dialog.open)void refreshWalletBadge();
    },8000);
  }
  dialog.addEventListener("close",()=>{
    if(pendingWalletRefreshTimer!==null){
      clearTimeout(pendingWalletRefreshTimer);
      pendingWalletRefreshTimer=null;
    }
  });
  async function refreshWalletBadge(){
    if(!current){walletBadge.hidden=true;return;}
    walletBadge.hidden=false;walletAmount.textContent="…";
    try{
      await walletReturnedPayment();
      await subscriptionReturnedPayment();
      const response=await request("wallet_status");
      if(typeof response.test!=="boolean")throw new Error("UNKNOWN_WALLET_MODE");
      walletMode=response.test?"test":"live";
      ownerSmartCheckout=false;
      const nextSavedMethod=typeof response.saved_method_version==="string"&&topupIdValid(response.saved_method_version)?response.saved_method_version:null;
      if(nextSavedMethod!==savedMethodVersion)savedInput.checked=false;
      savedMethodVersion=nextSavedMethod;
      savedChoice.hidden=!ownerSmartCheckout||!savedMethodVersion;
      updateTopupAction();
      pay.disabled=topupSubmitting;
      if(telegramExternal)scheduleExternalPayment();
      methodGroup.hidden=walletMode!=="live";
      receiptLabel.hidden=walletMode!=="live";
      receiptInput.required=walletMode==="live";
      testNote.textContent=walletMode==="test"?"Тестовый режим · без настоящих списаний":ownerSmartCheckout?"Способ оплаты можно выбрать на странице ЮKassa. Доступны карты Белкарт, АПРА, Корти Милли, Express Pay и карты «Мир» поддерживаемых банков.":"Оплата через ЮKassa · картой или СБП";
      walletAmount.textContent=(Number(response.balance_kopeks)/100).toLocaleString("ru-RU")+" ₽";
      topupCurrentAmount.textContent=walletAmount.textContent;
      if(!receiptInput.value){
        receiptInput.value=savedReceipt(current.id)||(typeof response.receipt_email_suggestion==="string"?response.receipt_email_suggestion:"");
      }
      scheduleWalletPendingRefresh(response);
      walletFeedback.hidden=!walletPaymentNotice;
      walletFeedback.textContent=walletPaymentNotice;
      renderSubscriptions(response);
      if(response?.club_active===true){
        const expiry=typeof response.club_expires_at==="string"
          ? new Date(response.club_expires_at.replace(" ","T")+"Z") : null;
        const clubInfo=response.subscriptions?.find(s=>s.product_code==="club_month");
        const until=expiry&&!Number.isNaN(expiry.getTime())
          ? " до "+expiry.toLocaleString("ru-RU",clubInfo?.price_kopeks===100?{day:"numeric",month:"long",hour:"2-digit",minute:"2-digit"}:{day:"numeric",month:"long",year:"numeric"}) : "";
        clubText.textContent=activeClubTitle(clubInfo)+(until?" · "+until.trim():"")+" · скидка 50% на разборы";
        clubJoin.hidden=false;
      }else{
        clubText.textContent=response.subscription_check==="pending_receipt"
          ?"Оплата Клуба подтверждена. Ожидаем регистрацию чека; доступ подключится автоматически."
          :Number(response.pending_subscriptions)>0
            ?"Проверяем платёж за Клуб. Повторно оплачивать не нужно, если деньги уже списаны."
            :"Клуб не подключён · участникам разборы вдвое дешевле";
        clubJoin.hidden=false;
      }
      window.dispatchEvent(new Event("numi:club-status-updated"));
      ledger.replaceChildren();
      const labels={topup:"Пополнение",purchase:"Покупка",refund:"Возврат"};
      for(const item of response.operations||[]){
        const line=document.createElement("li"),delta=Number(item.delta_kopeks);
        line.textContent=(labels[item.kind]||"Операция")+" · "+(delta>0?"+":"")+
          (delta/100).toLocaleString("ru-RU")+" ₽";
        ledger.append(line);
      }
      if(!ledger.childElementCount){const li=document.createElement("li");li.textContent="Операций пока нет";ledger.append(li);}
    }catch(_){
      if(pendingWalletRefreshTimer!==null){clearTimeout(pendingWalletRefreshTimer);pendingWalletRefreshTimer=null;}
      clubText.textContent="Не удалось проверить статус Клуба. Если платёж уже прошёл, повторно не оплачивайте.";
      renderSubscriptions(null);walletAmount.textContent="Недоступен";walletFeedback.hidden=false;
      walletFeedback.textContent="Не получилось проверить баланс. Покупки без подтверждения сервера не выполняются.";}
  }
  window.addEventListener("numi:wallet-updated",()=>{void refreshWalletBadge();void refreshReferral(true);});
  const root = document.getElementById("numi-account-entry");
  // Let visitors verify both typed passwords before submitting any account form.
  // Scoped to this cabinet only. Does not change credentials or submission logic.
  const passwordVisibilityStyle = document.createElement("style");
  passwordVisibilityStyle.textContent = `
    #numi-account-entry .numi-password-field { position: relative; display: block; }
    #numi-account-entry .numi-password-field input { padding-right: 52px; }
    #numi-account-entry .numi-password-eye {
      position: absolute; top: calc(50% + 3px); right: 5px;
      transform: translateY(-50%); display: flex; align-items: center;
      justify-content: center; width: 42px; height: 42px;
      padding: 0; border: 0; border-radius: 9px;
      background: transparent; color: #315f4a; cursor: pointer;
      -webkit-tap-highlight-color: transparent;
    }
    #numi-account-entry .numi-password-eye:focus-visible {
      outline: 2px solid #247753; outline-offset: -2px;
    }
    #numi-account-entry .numi-password-eye svg { width: 21px; height: 21px; }
  `;
  root.append(passwordVisibilityStyle);
  // Public browser visitors can enter the existing mini-app through our own bot.
  // This is navigation to the current signed Telegram login, not a new identity provider.
  const botSignInStyle = document.createElement("style");
  botSignInStyle.textContent = `
    #numi-account-entry #numi-bot-signin {
      display: flex; align-items: center; justify-content: center;
      box-sizing: border-box; width: 100%; min-height: 56px;
      margin: 17px 0 5px; padding: 13px 14px;
      border-radius: 15px; background: #19513f; color: #fff;
      font: 800 17px/1.3 Inter, system-ui, sans-serif;
      text-align: center; text-decoration: none;
      overflow-wrap: anywhere; -webkit-tap-highlight-color: transparent;
    }
    #numi-account-entry #numi-bot-signin:focus-visible {
      outline: 3px solid #c49e56; outline-offset: 3px;
    }
    #numi-account-entry .numi-bot-signin-note {
      margin: 5px 0 13px; color: #596c61;
      font: 500 12px/1.45 Inter, system-ui, sans-serif;
      text-align: center;
    }
    #numi-account-entry .numi-bot-signin-divider {
      display: flex; align-items: center; gap: 12px;
      margin: 12px 0 14px; color: #728176;
      font: 600 12px/1.3 Inter, system-ui, sans-serif;
      text-align: center;
    }
    #numi-account-entry .numi-bot-signin-divider::before,
    #numi-account-entry .numi-bot-signin-divider::after {
      content: ""; flex: 1; height: 1px; background: #dce2da;
    }
  `;
  root.append(botSignInStyle);
  const visibleEye = '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>';
  const hiddenEye = '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m3 3 18 18"/><path d="M10.6 5.1C11.1 5 11.5 5 12 5c6.4 0 10 7 10 7a18 18 0 0 1-3.2 4.1"/><path d="M6.1 6.1C3.4 8.1 2 12 2 12s3.6 7 10 7c1.6 0 3-.4 4.2-1.1"/><path d="M10 10a3 3 0 0 0 4 4"/></svg>';
  root.querySelectorAll('input[type="password"]').forEach(input => {
    const field = document.createElement("span");
    field.className = "numi-password-field";
    input.parentNode.insertBefore(field, input);
    field.append(input);
    const eye = document.createElement("button");
    eye.type = "button";
    eye.className = "numi-password-eye";
    eye.setAttribute("aria-label", "Показать пароль");
    eye.setAttribute("aria-pressed", "false");
    eye.innerHTML = visibleEye;
    eye.addEventListener("click", () => {
      const shown = input.type === "password";
      input.type = shown ? "text" : "password";
      eye.setAttribute("aria-label", shown ? "Скрыть пароль" : "Показать пароль");
      eye.setAttribute("aria-pressed", String(shown));
      eye.innerHTML = shown ? hiddenEye : visibleEye;
    });
    field.append(eye);
  });
  const guest = document.getElementById("numi-account-guest");
  const signed = document.getElementById("numi-account-signed");
  const logoutButton=document.getElementById("numi-account-logout");
  const logoutOverview=document.getElementById("account-logout-overview");
  const logoutControls=[logoutButton,logoutOverview].filter(Boolean);
  const accountSettings=document.querySelector('#account-dialog [data-account-content="settings"]');
  if(accountSettings && logoutButton){
    const logoutRow=document.createElement("div");
    logoutRow.className="account-actions";
    logoutRow.style.marginTop="16px";
    logoutButton.textContent="Выйти из аккаунта";
    logoutButton.className="numi-cabinet-logout";
    logoutRow.append(logoutButton);
    accountSettings.append(logoutRow);
  }

  const tgBox = document.getElementById("numi-account-telegram");
  const emailForm = document.getElementById("numi-email-form");
  const resetForm = document.getElementById("numi-reset-form");
  const passForm = document.getElementById("numi-new-password-form");
  const setEmailForm = document.getElementById("numi-set-email-form");
  const mergeForm = document.getElementById("numi-existing-email-form");
  setEmailForm?.addEventListener("submit",event=>{
    const fields=new FormData(setEmailForm);
    if(String(fields.get("password")||"")!==String(fields.get("password_confirm")||"")){
      event.preventDefault();
      event.stopImmediatePropagation();
      alertMessage("Пароли не совпадают. Проверьте повтор пароля.");
    }
  },true);
  const message = document.getElementById("numi-account-message");

  function alertMessage(content,success=false) {
    message.hidden=false;
    message.textContent=content;
    message.classList.toggle("is-success",success);
  }
  function clearMessage(){ message.hidden=true;message.textContent="";message.classList.remove("is-success"); }
  function setFormState(loading) {
    busy=loading;
    for (const control of root.querySelectorAll("button,input")) control.disabled=loading;
    const submit=resetForm.querySelector('button[type="submit"]');
    if (submit) {
      submit.textContent=loading && selected==="reset" ? "Отправляем запрос..." : "Отправить ссылку";
      submit.setAttribute("aria-busy",loading && selected==="reset" ? "true" : "false");
    }
  }
  function choose(mode) {
    selected=mode;
    clearMessage();
    const reset = mode==="reset";
    const password = mode==="password";
    emailForm.hidden=reset||password;
    resetForm.hidden=!reset;
    passForm.hidden=!password;
    document.querySelector(".numi-auth-tabs").hidden=reset||password;
    document.getElementById("numi-forgot").hidden=mode!=="login";
    document.getElementById("numi-back-login").hidden=!reset&&!password;
    document.querySelectorAll("[data-numi-tab]").forEach(btn=>btn.classList.toggle("is-active",btn.dataset.numiTab===mode));
    emailForm.querySelector('input[name="password"]').autocomplete=mode==="register"?"new-password":"current-password";
    const confirmation = document.getElementById("numi-confirm-label");
    confirmation.hidden=mode!=="register";
    confirmation.querySelector("input").required=mode==="register";
    emailForm.querySelector('button[type=submit]').textContent=mode==="register"?"Зарегистрироваться":"Войти в кабинет";
  }
  root.querySelectorAll("[data-numi-tab]").forEach(btn=>btn.addEventListener("click",()=>choose(btn.dataset.numiTab)));
  document.getElementById("numi-forgot").addEventListener("click",()=>choose("reset"));
  document.getElementById("numi-back-login").addEventListener("click",()=>choose("login"));

  async function refresh() {
    try {
      const session=await request("session");
      const previousId=current?.id||null;
      current=session.authenticated?session.account:null;
      if(previousId!==(current?.id||null))receiptInput.value="";
      render();
      window.dispatchEvent(new Event("numi:account-session-changed"));
      if (current) {
        await updatePurchases();
        await refreshWalletBadge();
        openRequestedWalletTopup();
      } else walletBadge.hidden=true;
      return current;
    } catch (err) {
      current=null;receiptInput.value="";walletBadge.hidden=true;render();window.dispatchEvent(new Event("numi:account-session-changed"));return null;
    }
  }
  const referralPanel=document.createElement("section");
  referralPanel.hidden=true;
  referralPanel.className="account-birth-section";
  referralPanel.setAttribute("aria-label","Пригласи подругу");
  const refTitle=document.createElement("h3");refTitle.textContent="Пригласи подругу";
  const refIntro=document.createElement("p");refIntro.className="account-muted";refIntro.textContent="Получай до 20% от суммы покупок друзей";
  const refSummary=document.createElement("div");refSummary.className="numi-referral-stats";
  const refDetails=document.createElement("details");refDetails.className="numi-referral-details";
  const refMore=document.createElement("summary");refMore.textContent="Подробнее";
  const refLabel=document.createElement("label");refLabel.textContent="Реферальная ссылка";refLabel.style.cssText="display:block;font-size:13px;margin:12px 0 6px;color:#748277";
  const refActions=document.createElement("div");refActions.className="numi-referral-actions";
  const refStyle=document.createElement("style");refStyle.textContent=`
    .numi-referral-actions{display:flex;gap:8px;margin-top:12px;flex-wrap:wrap}
    #account-dialog .numi-referral-actions button{width:auto;flex:1;min-width:110px;margin:0;padding:11px 14px;font-size:14px}
    .numi-referral-details{margin-top:14px;border-top:1px solid #e2e8dd;padding-top:12px}
    .numi-referral-details>summary{cursor:pointer;color:#176048;font-weight:600;font-size:15px;padding:4px 0}
    .numi-referral-stats{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-top:16px}
    .numi-referral-stat{background:#f2f6ef;border:1px solid #dce6d7;border-radius:12px;padding:12px;min-width:0}
    .numi-referral-stat span{display:block;font-size:12px;color:#748277}
    .numi-referral-stat strong{display:block;margin-top:5px;font-size:22px;color:#174c3b;overflow-wrap:anywhere}
    .numi-referral-details .account-birth-section{margin:14px 0 0;padding:0;border:0;background:transparent}
    .numi-referral-details p{font-size:14px;line-height:1.5}
  `;referralPanel.append(refStyle);
  const refInput=document.createElement("input");refInput.readOnly=true;refInput.setAttribute("aria-label","Персональная ссылка");refInput.style.width="100%";
  const refCopy=document.createElement("button");refCopy.type="button";refCopy.className="account-primary";refCopy.textContent="Копировать";
  const refReload=document.createElement("button");refReload.type="button";refReload.className="account-secondary";refReload.textContent="Обновить";
  const bonusPanel=document.createElement("section");bonusPanel.className="account-birth-section";bonusPanel.hidden=true;bonusPanel.setAttribute("aria-label","Бонусные рубли");
  const bonusTitle=document.createElement("h3");bonusTitle.textContent="Бонусные рубли";
  const bonusBalance=document.createElement("p");
  const bonusNote=document.createElement("p");bonusNote.className="account-muted";bonusNote.textContent="Бонусные рубли не являются денежными средствами. Их нельзя вывести или перевести другому пользователю. Они предназначены только для покупок внутри сайта.";
  const refNote=document.createElement("p");refNote.className="account-muted";refNote.textContent="Бонусные рубли учитываются отдельно от обычного баланса. При покупке можно применить их как скидку до 100%."; 
  bonusPanel.append(bonusTitle,bonusBalance,bonusNote);
  const refTerms=document.createElement("p");refTerms.className="account-muted";refTerms.textContent="Персональная ссылка доступна всем зарегистрированным пользователям. Покупать или продлевать подписку для участия не нужно. За первую покупку каждой приглашённой подруги: 20%, за все последующие покупки: 10% от суммы, оплаченной обычными рублями. Учитываются подписки, большие разборы и отдельные платные вопросы. Начисления по приглашённым действуют без ограничения по сроку, пока действует программа. Бонусные рубли начисляются через 14 календарных дней после подтверждения оплаты.";
  refActions.append(refCopy,refReload);
  refDetails.append(refMore,refSummary,bonusPanel,refNote,refTerms);
  referralPanel.append(refTitle,refIntro,refLabel,refInput,refActions,refDetails);
  overview.append(referralPanel);
  refCopy.addEventListener("click",async()=>{
    try{await navigator.clipboard.writeText(refInput.value);refCopy.textContent="Ссылка скопирована";}
    catch(_){refInput.focus();refInput.select();refCopy.textContent="Выделено — скопируйте ссылку";}
  });
  let referralLoaded=null,refGeneration=0;
  async function refreshReferral(force=false){
    const id=current?.id;
    if(!id){walletBonus.hidden=true;walletBonus.textContent="";refGeneration++;referralLoaded=null;referralPanel.hidden=true;bonusPanel.hidden=true;bonusBalance.textContent="";refInput.value="";return;}
    if(!force&&referralLoaded===id)return;
    walletBonus.hidden=true;walletBonus.textContent="";
    referralLoaded=id;const generation=++refGeneration;referralPanel.hidden=true;bonusPanel.hidden=true;bonusBalance.textContent="";
    try{
      const response=await fetch("/api/numi-account.php",{method:"POST",credentials:"same-origin",cache:"no-store",headers:{"Content-Type":"application/json"},body:JSON.stringify({action:"bonus_status"})});
      const data=await response.json();
      if(generation!==refGeneration||current?.id!==id)return;
      if(data.ok&&data.bonus_state){
        const {renderBonusBalance}=await import("/bonus-ui.js?v=20261221");
        if(generation!==refGeneration||current?.id!==id)return;
        renderBonusBalance(walletBonus,data.bonus_state);
      }
    }catch(_){}
    try{
      const data=await request("referral_status");
      if(generation!==refGeneration||current?.id!==id||!data.enabled)return;
      if(!data.eligible){
        refInput.value="";refInput.hidden=true;refLabel.hidden=true;refCopy.hidden=true;
        refSummary.textContent="Не удалось получить ссылку. Нажмите «Обновить».";
        referralPanel.hidden=false;return;
      }
      if(!/^[a-f0-9]{24}$/.test(data.code))return;
      refInput.hidden=false;refLabel.hidden=false;refCopy.hidden=false;
      refInput.value="https://нумерология-онлайн.рф/r/"+btoa(String.fromCharCode(...data.code.match(/../g).map(pair=>parseInt(pair,16)))).replace(/\+/g,"-").replace(/\//g,"_");
      const rub=n=>(Number(n)/100).toLocaleString("ru-RU",{maximumFractionDigits:2});
      refSummary.replaceChildren();
      for(const [label,value] of [["Приглашено",data.invited],["Купили",data.buyers],["Ожидают начисления",rub(data.pending_kopeks)+" ₽"],["Начислено за покупки",rub(data.calculated_kopeks)+" ₽"]]){
        const card=document.createElement("div");card.className="numi-referral-stat";
        const name=document.createElement("span");name.textContent=label;
        const number=document.createElement("strong");number.textContent=String(value);
        card.append(name,number);refSummary.append(card);
      }
      bonusBalance.textContent="Доступно: "+rub(data.spendable_kopeks)+" бонусных ₽. Ожидают: "+rub(data.pending_kopeks)+" бонусных ₽.";
      bonusPanel.hidden=false;refCopy.textContent="Копировать";referralPanel.hidden=false;
    }catch(_){if(generation===refGeneration)referralLoaded=null;}
  }
  refReload.addEventListener("click",()=>void refreshReferral(true));
  function renderLinkedEmail(){
    let label=document.getElementById("numi-account-linked-email");
    if(!label && accountSettings){
      const birth=accountSettings.querySelector(".account-birth-section");
      if(birth){
        label=document.createElement("p");
        label.id="numi-account-linked-email";
        label.className="account-muted";
        label.setAttribute("aria-label","Почта для входа в аккаунт");
        label.style.cssText="font-size:13px;line-height:1.45;margin:8px 0 16px;overflow-wrap:anywhere";
        birth.insertAdjacentElement("afterend",label);
      }
    }
    if(!label)return;
    const email=typeof current?.email==="string"?current.email.trim():"";
    label.textContent=current?(email?"Почта для входа: "+email:"Здесь появится почта после привязки к личному кабинету."):"Не удалось загрузить почту. Откройте личный кабинет ещё раз.";
    label.hidden=false;
  }
  document.querySelectorAll('[data-account-panel="settings"]').forEach(button=>button.addEventListener("click",()=>{
    if(!current)void refresh();
    else renderLinkedEmail();
  }));
  function render() {
    renderLinkedEmail();
    void refreshReferral();
    const tg=isTelegram();
    guest.hidden=!resetToken && (tg||!!current);
    signed.hidden=true;
    // Once the user is signed in by email, the identity card above is enough.
    // Do not repeat the email/Telegram onboarding box on every visit.
    root.style.display=(!resetToken && !tg && !!current)?"none":"";
    for(const exit of logoutControls) exit.hidden=(tg||!current);
    tgBox.hidden=!tg||!current;
    if (!tg) {
      if (current) {
        if (identityLabel) identityLabel.textContent="Вы вошли как";
        if (name) name.textContent=current.email||current.name;
        if (avatar) avatar.textContent=(current.email||current.name||"П")[0].toUpperCase();
        if (verifiedIcon) verifiedIcon.hidden=false;
        if (browserNote) browserNote.hidden=true;
        document.getElementById("numi-account-email-label").textContent="Почта подтверждена. Ваши покупки привязаны к аккаунту.";
        document.getElementById("account-birth").value=displayDate(current.birth_date);
      } else {
        if (browserNote) {
          browserNote.hidden=false;
          browserNote.textContent="Без входа ваши данные остаются только в этом браузере. После регистрации покупки будут сохраняться в аккаунте.";
        }
      }
    }
  }
  function displayDate(date){
    const d=String(date||"").match(/^(\d{4})-(\d{2})-(\d{2})$/);
    return d?d[3]+"."+d[2]+"."+d[1]:"";
  }
  async function perform(action,payload,success) {
    if (busy) return;
    setFormState(true);
    try {
      const result=await request(action,payload);
      clearMessage();
      if(result?.authenticated){
        current=result.account;
        render();
        await updatePurchases();
        if(params.get("wallet_add")==="1"){
          await refreshWalletBadge();
          openRequestedWalletTopup();
        }
      }else if(success){
        alertMessage(success,true);
      }
      return true;
    } catch(err) {
      alertMessage(err.message||"Не удалось подключиться.");
      return false;
    } finally { setFormState(false); }
  }
  emailForm.addEventListener("submit",async event=>{
    event.preventDefault();
    const fields=new FormData(emailForm);
    const email=String(fields.get("email")||"").trim();
    const password=String(fields.get("password")||"");
    if(!email||!password){alertMessage("Введите email и пароль.");return;}
    if(selected==="register" && password!==String(fields.get("password_confirm")||"")){alertMessage("Пароли не совпадают. Проверьте повтор пароля.");return;}
    await perform(selected==="register"?"register":"login",{email,password},selected==="register"?
      "Письмо отправлено. Доставка может занять несколько минут. Не забудьте проверить папку «Спам».":null);
  });
  resetForm.addEventListener("submit",async event=>{
    event.preventDefault();
    const email=String(new FormData(resetForm).get("email")||"").trim();
    if (!email || !resetForm.reportValidity()) return;
    clearMessage();
    await perform("request_reset",{email},"✓ Запрос принят. Если почта зарегистрирована и подтверждена, мы отправим письмо со ссылкой для смены пароля. Проверьте «Входящие» и «Спам». Если письма нет, проверьте адрес или попробуйте зарегистрироваться.");
  });
  passForm.addEventListener("submit",async event=>{
    event.preventDefault();
    const password=String(new FormData(passForm).get("password")||"");
    if(!password){alertMessage("Введите новый пароль.");return;}
    if(password!==String(new FormData(passForm).get("password_confirm")||"")){alertMessage("Пароли не совпадают. Проверьте повтор пароля.");return;}
    await perform("reset_password",{token:resetToken,password},"Пароль изменён. Теперь войдите.");
    if(!message.hidden&&message.classList.contains("is-success")){
      passForm.hidden=true;choose("login");alertMessage("Пароль изменён. Теперь войдите.",true);
    }
  });
  document.getElementById("numi-resend").addEventListener("click",async ()=>{
    const email=String(new FormData(emailForm).get("email")||"");
    await perform("resend",{email},"Если адрес зарегистрирован, мы отправили письмо повторно.");
  });
  // Real email logout revokes the server session. In Telegram it also closes
  // the signed Mini App; the next launch can authenticate afresh with initData.
  let signingOut=false;
  const logoutAccount=async ()=>{
    if(signingOut||busy) return;
    signingOut=true;
    for(const control of logoutControls) control.disabled=true;
    try {
      await request("logout");
      current=null;
      emailForm.reset();
      choose("login");
      render();
      window.dispatchEvent(new Event("numi:account-logged-out"));
      window.dispatchEvent(new Event("numi:account-session-changed"));
      if(isTelegram() && typeof window.Telegram?.WebApp?.close==="function") {
        window.Telegram.WebApp.close();
      } else if(!isTelegram() && dialog.open) {
        dialog.close();
      }
    } catch(err) {
      if(isTelegram()) {
        const notice=document.getElementById("account-status");
        if(notice){notice.textContent="Не удалось выйти из аккаунта. Попробуйте ещё раз.";notice.hidden=false;}
      } else alertMessage(err.message);
    } finally {
      signingOut=false;
      for(const control of logoutControls) control.disabled=false;
    }
  };
  for(const control of logoutControls) control.addEventListener("click",logoutAccount);

  document.getElementById("numi-set-email-open").addEventListener("click",()=>{
    mergeForm.hidden=true;
    setEmailForm.hidden=!setEmailForm.hidden;
  });
  document.getElementById("numi-existing-email-open").addEventListener("click",()=>{
    setEmailForm.hidden=true;
    mergeForm.hidden=!mergeForm.hidden;
  });
  mergeForm.addEventListener("submit",async event=>{
    event.preventDefault();
    if(!isTelegram() || !mergeForm.reportValidity()) return;
    const form=new FormData(mergeForm);
    const merged=await perform("merge_telegram_email",{
      email:String(form.get("email")||"").trim(),
      password:String(form.get("password")||""),
      init_data:signedTelegram()
    },null);
    if(merged && current?.email_verified){
      document.getElementById("numi-telegram-link-prompt").hidden=true;
      document.getElementById("numi-telegram-email-linked").hidden=false;
      mergeForm.hidden=true;
      setEmailForm.hidden=true;
      await updatePurchases();
    }
  });
  setEmailForm.addEventListener("submit",async event=>{
    event.preventDefault();
    const form=new FormData(setEmailForm);
    await perform("set_email",{
      email:String(form.get("email")||""),
      password:String(form.get("password")||"")
    },"На почту отправлена ссылка подтверждения. После подтверждения можно входить без Telegram.");
  });

  const savedTypeLabels = {
    redflag_question: "Вопрос о мужчине",
    yesno_question: "Ответ «Да или нет»",
    moment_question: "300 вопросов обо всём",
    ariel_question: "Ариэль · ответ",
    year_full: "Полный разбор года",
    life_full: "Полный разбор жизни",
    compatibility_full: "Совместимость",
    child_full_v1: "Детский разбор",
    money_rituals: "Денежные ритуалы",
    club_month: "Клуб",
    school_week: "Школа нумерологии"
  };

  let savedCatalog;
  function loadSavedCatalog() {
    savedCatalog ||= fetch("/store-catalog.json?v=repeat-purchase-20261206",{cache:"no-store"})
      .then(response=>{
        if(!response.ok)throw new Error("CATALOG_UNAVAILABLE");
        return response.json();
      })
      .catch(()=>{
        savedCatalog=null;
        return null;
      });
    return savedCatalog;
  }

  function savedPurchaseTitle(purchase, catalog) {
    if(typeof purchase.title==="string"&&purchase.title.trim())return purchase.title;
    const code=purchase.product_code;
    if(purchase.is_test && /[а-яё]/i.test(code))return code;

    const [kind,subject,questionId]=String(purchase.resource_id||"").split(":");
    if(code==="redflag_question" && kind==="redflag"){
      const match=catalog?.redflag?.find(row=>row.category===subject && row.id===questionId);
      if(match?.title){
        const separator=match.title.indexOf(" · ");
        return separator<0?match.title:match.title.slice(separator+3);
      }
    }else if((code==="yesno_question" && kind==="yesno") ||
      (code==="moment_question" && kind==="moment")){
      const match=catalog?.[kind]?.find(row=>row.id===subject);
      if(match?.title)return match.title;
    }

    if(code==="year_full" && kind==="year" && /^\d{4}$/.test(subject)){
      return "Полный разбор на "+subject+" год";
    }
    const fallback=Object.hasOwn(savedTypeLabels,code)?savedTypeLabels[code]:"Сохранённый материал";
    return catalog?.products?.find(product=>product.code===code)?.title || fallback;
  }

  function savedPurchaseDate(purchase) {
    const parts=String(purchase.resource_id||"").split(":");
    const dates=parts.map(displayDate).filter(Boolean);
    if(["moment_question","redflag_question"].includes(purchase.product_code)&&!purchase.is_test){
      const raw=String(purchase.created_at||"");
      const received=displayDate(raw.slice(0,10));
      const clock=/^\d{2}:\d{2}/.test(raw.slice(11))?raw.slice(11,16):"";
      const stamp=received?("Получен "+received+(clock?" "+clock:"")):"";
      return [dates.join(" / "),stamp].filter(Boolean).join(" · ");
    }
    if(dates.length)return dates.join(" / ");
    return displayDate(String(purchase.created_at||"").slice(0,10));
  }

  function nativeSavedReport(purchase) {
    const parts=String(purchase.resource_id||"").split(":");
    const isDate=value=>/^\d{4}-\d{2}-\d{2}$/.test(value||"");
    const code=purchase.product_code;
    if(code==="year_full"&&parts.length===3&&parts[0]==="year"&&/^\d{4}$/.test(parts[1])&&isDate(parts[2]))
      return {url:"/?view=year&saved_report=1",item:{product_code:code,year:Number(parts[1]),birth_date:parts[2]}};
    if(code==="compatibility_full"&&parts.length===3&&parts[0]==="pair"&&isDate(parts[1])&&isDate(parts[2]))
      return {url:"/?view=compatibility&saved_report=1",item:{product_code:code,birth_date:parts[1],partner_birth_date:parts[2]}};
    if(code==="life_full"&&parts.length===2&&parts[0]==="life"&&isDate(parts[1]))
      return {url:"/pro/?saved_report=1",item:{product_code:code,birth_date:parts[1]}};
    if(code==="child_full_v1"&&parts.length===2&&parts[0]==="child"&&isDate(parts[1]))
      return {url:"/child/?saved_report=1",item:{product_code:code,birth_date:parts[1]}};
    return null;
  }

  function groupSavedAriel(purchases) {
    const result=[],groups=new Map();
    for(const purchase of purchases){
      const match=!purchase.is_test&&purchase.product_code==='ariel_question'&&purchase.entitlement_id
        ?String(purchase.resource_id||'').match(/^ariel:([a-f0-9]{32}|[a-f0-9]{64}):(10|[1-9])$/):null;
      if(!match){result.push(purchase);continue;}
      const key=match[1];let group=groups.get(key);
      if(!group){group={...purchase,ariel_parts:[]};groups.set(key,group);result.push(group);}
      group.ariel_parts.push({purchase,step:Number(match[2])});
    }
    for(const group of groups.values()){
      group.ariel_parts.sort((a,b)=>a.step-b.step);
      const first=group.ariel_parts[0].purchase;
      const named=group.ariel_parts.find(part=>typeof part.purchase.title==='string'&&part.purchase.title.trim())?.purchase;
      group.title=named?named.title.replace(/\s*·\s*шаг\s+\d+\s*$/iu,''):'Ариэль · диалог';
      group.created_at=first.created_at;
    }
    return result;
  }
  function arielAnswerCount(n){const last=n%10,second=n%100;return n+' '+(last===1&&second!==11?'ответ':last>=2&&last<=4&&(second<12||second>14)?'ответа':'ответов');}

  async function updatePurchases() {
    if(!savedPanel||!current)return;
    const accountId=current.id;
    try{
      const result=await request("purchases");
      if(current?.id!==accountId)return;
      const container=savedPanel.querySelector("#numi-confirmed-purchases");
      if(!container)return;
      const purchases=groupSavedAriel(Array.isArray(result.purchases)?result.purchases:[]);
      container.replaceChildren();
      savedPanel.querySelector(".account-empty-state")?.toggleAttribute("hidden",purchases.length>0);
      if(!purchases.length)return;

      const list=document.createElement("ul");
      list.className="numi-saved-list";
      let openItem=null;
      const titles=purchases.map(purchase=>{
        const item=document.createElement("li");
        const canOpen=!purchase.is_test && Boolean(purchase.entitlement_id);
        const row=document.createElement(canOpen?"summary":"div");
        row.className="numi-saved-row";

        const title=document.createElement("span");
        title.className="numi-saved-title";
        title.textContent=savedPurchaseTitle(purchase);
        row.append(title);
        const date=savedPurchaseDate(purchase);
        const answerCount=Array.isArray(purchase.ariel_parts)?arielAnswerCount(purchase.ariel_parts.length):"";
        if(date||answerCount){
          const label=document.createElement("span");
          label.className="numi-saved-date";
          label.textContent=[date,answerCount].filter(Boolean).join(" · ");
          row.append(label);
        }

        if(canOpen){
          const disclosure=document.createElement("details");
          const content=document.createElement("div");
          content.className="numi-saved-material";
          disclosure.append(row,content);
          disclosure.addEventListener("toggle",async ()=>{
            content.replaceChildren();
            if(!disclosure.open || current?.id!==accountId || !list.isConnected)return;
            if(openItem && openItem!==disclosure)openItem.open=false;
            openItem=disclosure;
            const native=nativeSavedReport(purchase);
            if(native){
              try{
                // Navigation only. The destination checks the account's exact paid entitlement.
                sessionStorage.setItem("numi-open-saved-report-v1",JSON.stringify(native.item));
                location.assign(native.url);
              }catch(_){content.textContent="Откройте раздел разбора и введите купленные даты. Повторно платить не нужно.";}
              return;
            }
            const view=document.createElement("div");
            view.textContent="Открываем материал…";
            content.append(view);
            try{
              const {openMaterial}=await import("/store-material.js?v=2");
              if(!view.isConnected || current?.id!==accountId)return;
              if(Array.isArray(purchase.ariel_parts)){
                view.remove();
                for(const part of purchase.ariel_parts){
                  if(!disclosure.open || !list.isConnected || current?.id!==accountId)break;
                  const step=document.createElement("section");
                  step.className="numi-saved-ariel-step";
                  content.append(step);
                  await openMaterial(step,part.purchase.entitlement_id);
                }
              }else await openMaterial(view,purchase.entitlement_id);
            }catch(_){
              view.textContent="Не удалось открыть материал. Попробуй ещё раз.";
            }
          });
          item.append(disclosure);
        }else{
          item.append(row);
        }
        list.append(item);
        return title;
      });
      container.append(list);

      // Resolve titles in the background so account sign-in does not wait for a public catalog.
      void loadSavedCatalog().then(catalog=>{
        if(!catalog || current?.id!==accountId || !list.isConnected)return;
        for(const [index,title] of titles.entries()){
          title.textContent=savedPurchaseTitle(purchases[index],catalog);
        }
      });
    }catch(_){ /* Only display saved records returned by the authenticated API. */ }
  }
  // Browser birth dates persist in the account, Telegram birth dates still use the existing verified endpoint.
  document.getElementById("account-birth-save")?.addEventListener("click",async ()=>{
    if(isTelegram()||!current||!birthInput) return;
    const m=birthInput.value.match(/^(\d{2})\.(\d{2})\.(\d{4})$/);
    if(!m)return;
    const iso=m[3]+"-"+m[2]+"-"+m[1];
    try {
      const result=await request("birth",{birth_date:iso});
      current=result.account;
      if(birthNote)birthNote.textContent="✓ Дата сохранена в аккаунте. Она будет доступна с другого устройства.";
    }catch(err){if(birthNote)birthNote.textContent=err.message;}
  });
  // Capture first: the legacy browser-only date handler must not report success
  // before this authenticated email account has actually deleted it on REG.RU.
  document.getElementById("account-birth-delete")?.addEventListener("click",async event=>{
    if(isTelegram()||!current)return;
    event.stopImmediatePropagation();
    if(busy)return;
    const control=event.currentTarget;
    control.disabled=true;
    try {
      const result=await request("birth",{birth_date:null});
      current=result.account;
      if(birthInput)birthInput.value="";
      birthInput?.removeAttribute("aria-invalid");
      try{localStorage.removeItem("num-online-birth-v1:browser");}catch(_){}
      if(birthNote)birthNote.textContent="✓ Дата рождения удалена из личного кабинета.";
    }catch(err){
      if(birthNote)birthNote.textContent="Дата не удалена: "+err.message;
    }finally{
      control.disabled=false;
    }
  },true);

  ownerButton.addEventListener("click",()=>{
    // Opening the cabinet again must refresh paid access, including Telegram.
    if(isTelegram()){if(current){void refreshWalletBadge();void updatePurchases();}return;}
    queueMicrotask(()=>{ render();if(!initialized){initialized=true;void refresh();}else if(current)void refreshWalletBadge(); });
  });
  render();
  if(isTelegram()){
    // Only the server-verified signed Telegram login may show account linking.
    request("telegram",{init_data:signedTelegram()}).then(result=>{
      current=result.account;
      if(browserNote)browserNote.hidden=true;
      const linked=Boolean(current.email_verified_at||current.email_verified);
      document.getElementById("numi-telegram-link-prompt").hidden=linked;
      document.getElementById("numi-telegram-email-linked").hidden=!linked;
      if(linked){setEmailForm.hidden=true;mergeForm.hidden=true;}
      render();
      window.dispatchEvent(new Event("numi:account-session-changed"));
      if(dialog.open)void updatePurchases();
      void refreshWalletBadge().then(openRequestedWalletTopup);
    }).catch(()=>{
      current=null;
      render();
    });
  }else{
    void refresh();
  }
  if(params.get("club_offer")==="1"){
    // The shared checkout opens the balance directly, without the legacy cabinet launch.
  }else if(params.get("account")==="1"){
    ownerButton.click();
  }else if(resetToken) {
    choose("password");
    ownerButton.click();
  }else if(accountVerified) {
    ownerButton.click();
  }else{
    choose("login");
  }
})();


