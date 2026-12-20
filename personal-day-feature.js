import { parseBirthDate } from "./numerology-core.js?v=1";
import { getPersonalMonthLink } from "./personal-month-links.js?v=1";

// Авторская шкала 1–22: значения выше 22 приводятся повторным вычитанием 22.
// Не менять на сумму цифр: это другая методика и она исключает энергии 1 и 2.
const reduce22 = (value) => {
  let n = Math.abs(Math.trunc(Number(value) || 0));
  while (n > 22) n -= 22;
  return n || 22;
};

// Авторская формула выбора из 682 готовых текстов.
// Личные год, месяц и день рассчитываются в цикле 1–9, без смешения со шкалой 22 энергий.
// Период для выбора текста определяется календарным годом; месячные прогнозы не меняем.
const sumYearDigits = (year) => String(year).split("").reduce((sum, digit) => sum + Number(digit), 0);
const reduce9 = (value) => {
  let n = Math.abs(Math.trunc(Number(value) || 0));
  while (n > 9) n = String(n).split("").reduce((sum, digit) => sum + Number(digit), 0);
  return n || 9;
};
const lifePathNumber = ({ day, month, year }) => {
  let n = sumYearDigits(day) + sumYearDigits(month) + sumYearDigits(year);
  while (n > 9 && n !== 11 && n !== 22 && n !== 33) {
    n = String(n).split("").reduce((sum, digit) => sum + Number(digit), 0);
  }
  return n;
};
const reduce31 = (value) => {
  let n = Math.abs(Math.trunc(Number(value) || 0));
  while (n > 31) n -= 31;
  return n || 31;
};
const personalDay = ({ day, month, year }, date = new Date()) => {
  const today = date.getDate();
  const currentMonth = date.getMonth() + 1;
  const currentYear = date.getFullYear();
  const personalYear = reduce9(day + month + sumYearDigits(currentYear));
  const personalMonth = reduce9(personalYear + currentMonth);
  const personalDayNumber = reduce9(personalMonth + today);
  const universalDay = reduce9(today + currentMonth + sumYearDigits(currentYear));
  const lifePath = lifePathNumber({ day, month, year });
  const energy = reduce22(personalDayNumber + personalMonth + universalDay + day + currentMonth);
  const personalNumber = reduce31(lifePath + day + today + sumYearDigits(year));
  return { energy, personalNumber, personalDayNumber };
};

// В старых банках энергии 1 ключи вида "1-1", в остальных — "1".
// Вторая цифра новой связки — персональная позиция, а не календарное число.
const findDayEntry = (entries, energy, personalNumber) =>
  entries?.[String(personalNumber)] ?? entries?.[`${energy}-${personalNumber}`];

const loadPersonalDay = async (birth, date = new Date()) => {
  const { energy, personalNumber } = personalDay(birth, date);
  const calendarDay = date.getDate();
  try {
    const response = await fetch("/api/numi-personal-day.php?energy=" + energy + "&position=" + personalNumber, { cache: "no-store" });
    if (!response.ok) throw new Error("personal day unavailable");
    const entry = await response.json();
    if (entry?.ok && typeof entry.text === "string" && entry.text) return { energy, personalNumber, calendarDay, text: entry.text, todayNeed: entry.todayNeed || [], todayAvoid: entry.todayAvoid || [] };
  } catch {}
  return {
    energy,
    personalNumber,
    calendarDay,
    text: "Не удалось загрузить текст дня. Обновите страницу и попробуйте ещё раз.",
    todayNeed: [],
    todayAvoid: [],
    loadError: true
  };
};

const esc = (value = "") => String(value).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
const paragraphs = (items = []) => items.filter(Boolean).map((text) => `<p>${esc(text)}</p>`).join("");
const bullets = (items = []) => items.filter(Boolean).map((text) => `<li>${esc(text)}</li>`).join("");
const todayLabel = () => new Intl.DateTimeFormat("ru-RU", { day: "numeric", month: "long", year: "numeric" }).format(new Date());
const monthTitle = (date) => new Intl.DateTimeFormat("ru-RU", { month: "long", year: "numeric" }).format(date);

// The assembled daily reading is used for user-initiated sharing.
const DAY_SITE_URL = "https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai/?view=day";
const DAY_BOT_URL = "https://t.me/Numerologiaonline_bot";
const formatDayMessage = (dateOfBirth, item) => {
  const parts = [
    "🔮 Личный расчёт дня",
    "📅 " + todayLabel(),
    "Дата рождения: " + dateOfBirth,
    "",
    item.text.trim()
  ];
  if (item.todayNeed?.length) parts.push("", "✅ Сегодня нужно:", ...item.todayNeed.map(text => "• " + text));
  if (item.todayAvoid?.length) parts.push("", "⛔ Сегодня нельзя:", ...item.todayAvoid.map(text => "• " + text));
  parts.push("", "✨ Нумерология Онлайн", "🌐 Сайт: " + DAY_SITE_URL, "🤖 Бот: " + DAY_BOT_URL);
  return parts.join("\n");
};
const addDayShareButtons = (result, report) => {
  const controls = document.createElement("section");
  controls.className = "personal-day-share";
  controls.setAttribute("aria-label", "Сохранить и поделиться прогнозом");
  controls.innerHTML = '<p class="personal-day-share-title">Хочешь получать прогноз каждый день? ❤️</p>'
    + '<a class="personal-day-share-subscribe" href="' + DAY_BOT_URL
    + '" target="_blank" rel="noopener noreferrer" aria-label="Подписаться на ежедневный бесплатный прогноз в Telegram-боте">'
    + '<span class="personal-day-subscribe-icon" aria-hidden="true">✈</span>'
    + '<span>Подпишись на ежедневный бесплатный прогноз в телеграм-боте</span></a>'
    + '<button type="button" class="personal-day-share-save">❤️ Сохранить в Telegram</button>'
    + '<p class="numi-telegram-save-status" role="status" aria-live="polite" hidden></p>'
    + '<button type="button" class="personal-day-share-send">💌 Поделиться с подругой</button>';
  result.append(controls);
  const save = controls.querySelector(".personal-day-share-save");
  const status = controls.querySelector(".numi-telegram-save-status");
  save.addEventListener("click", async () => {
    save.disabled = true;
    try {
      const { saveAnswerToTelegram } = await import("./telegram-answer-save.js?v=20261104");
      await saveAnswerToTelegram(report, save, status);
    } catch {
      status.textContent = "Не удалось открыть сохранение. Попробуйте ещё раз.";
      status.hidden = false;
    } finally { save.disabled = false; }
  });
  const share = controls.querySelector(".personal-day-share-send");
  share.addEventListener("click", async () => {
    await (async function shareAnswerWithFallback(button, title, report, siteUrl, env = globalThis) {
      const { navigator, document, window } = env;
      const parent = button.parentElement;
      const previous = parent.querySelector("[data-numi-share-fallback]");
      if (previous) previous.remove();
      const data = { title, text: report };
      const android = /Android/i.test(navigator.userAgent || "");
      try {
        if (typeof navigator.share === "function" &&
            (typeof navigator.canShare !== "function" || navigator.canShare(data))) {
          await navigator.share(data);
          return;
        }
      } catch (error) {
        // Android WebViews may return AbortError even when no chooser appeared.
        // Never open a messenger automatically, including after cancellation.
        if (error?.name === "AbortError" && !android) return;
      }
      const panel = document.createElement("div");
      panel.setAttribute("data-numi-share-fallback", "");
      panel.style.cssText = "grid-column:1/-1;width:100%;display:flex;flex-direction:column;gap:8px;box-sizing:border-box;padding:10px";
      const status = document.createElement("p");
      status.setAttribute("role", "status");
      status.textContent = "Выбери, как отправить ответ, или скопируй его для любого приложения.";
      panel.append(status);
      function addAction(label, action) {
        const item = document.createElement("button");
        item.type = "button";
        item.textContent = label;
        item.style.cssText = "cursor:pointer;padding:9px 12px;border:1px solid currentColor;border-radius:10px;background:transparent;color:inherit;font:inherit";
        item.addEventListener("click", action);
        panel.append(item);
      }
      function manualCopy() {
        let area = panel.querySelector("textarea");
        if (!area) {
          area = document.createElement("textarea");
          area.readOnly = true;
          area.value = report;
          area.rows = 5;
          area.setAttribute("aria-label", "Полный текст ответа для копирования");
          area.style.cssText = "width:100%;box-sizing:border-box;font:inherit";
          panel.append(area);
        }
        status.textContent = "Выдели и скопируй текст, затем вставь в любое приложение.";
        area.focus();
        area.select();
      }
      addAction("Скопировать ответ", async () => {
        try {
          if (typeof navigator.clipboard?.writeText !== "function") throw new Error("Clipboard unavailable");
          await navigator.clipboard.writeText(report);
          status.textContent = "Ответ скопирован. Его можно вставить в любое приложение.";
        } catch (_) { manualCopy(); }
      });
      function openSelected(url, telegram) {
        const app = window.Telegram?.WebApp;
        const inMiniApp = Boolean(app?.initData || (app?.platform && app.platform !== "unknown"));
        try {
          if (inMiniApp && telegram && typeof app.openTelegramLink === "function") {
            app.openTelegramLink(url);
          } else if (inMiniApp && typeof app.openLink === "function") {
            app.openLink(url);
          } else {
            window.location.assign(url);
          }
        } catch (_) {
          try { window.location.assign(url); } catch (_) { manualCopy(); }
        }
      }
      addAction("Отправить в Telegram", () => openSelected(
        "https://t.me/share/url?url=" + encodeURIComponent(siteUrl) + "&text=" + encodeURIComponent(report), true));
      addAction("Отправить в WhatsApp", () => openSelected(
        "https://wa.me/?text=" + encodeURIComponent(report), false));
      addAction("Закрыть", () => panel.remove());
      parent.append(panel);
    })(share, "Мой личный расчёт дня", report, DAY_SITE_URL);
  });
};

const animateScroll = (node, targetTop, duration = 980) => {
  const startTop = node.scrollTop;
  const distance = targetTop - startTop;
  const startedAt = performance.now();
  const step = (now) => {
    const progress = Math.min(1, (now - startedAt) / duration);
    const eased = 1 - Math.pow(1 - progress, 4);
    node.scrollTop = startTop + distance * eased;
    if (progress < 1) requestAnimationFrame(step);
  };
  requestAnimationFrame(step);
};
const calendarInfo = (energy, personalNumber) => {
  const link = getPersonalMonthLink(energy, personalNumber);
  return link ? { ...link, label: link.group } : { status: "neutral", group: "", label: "" };
};
const monthMarkedDays = (birth, date = new Date()) => {
  const total = new Date(date.getFullYear(), date.getMonth() + 1, 0).getDate();
  const selected = new Map();
  for (let day = 1; day <= total; day += 1) {
    const { energy, personalNumber } = personalDay(birth, new Date(date.getFullYear(), date.getMonth(), day));
    const info = calendarInfo(energy, personalNumber);
    // Окрашиваем только заранее отмеченные сильные связки; остальные дни серые.
    if (info.status !== "neutral") selected.set(day, { day, energy, info });
  }
  return selected;
};
// Важные числа месяца: календарь и значения отмеченных дат.
// Полный прогноз месяца остаётся в отдельном разделе "Разбор года".
// Preview-only until the monthly subscription is implemented.
// Do not place a real personalised calendar or its date lists in the public DOM.
const monthCalendar = (_birth, date = new Date()) => {
  const year = date.getFullYear();
  const month = date.getMonth();
  const total = new Date(year, month + 1, 0).getDate();
  const first = new Date(year, month, 1).getDay();
  const offset = (first + 6) % 7;
  // Illustrative colours, NOT real personalised predictions.
  const sampleColors = ["good", "neutral", "chance", "risk", "neutral", "good", "chance", "neutral", "risk", "good"];
  const teaserCells = [];
  for (let i = 0; i < offset; i += 1) teaserCells.push('<span class="personal-month-teaser-empty"></span>');
  for (let day = 1; day <= total; day += 1) {
    const locked = day > 10;
    const style = locked ? "locked" : sampleColors[day - 1];
    const warning = day === 4;
    teaserCells.push(`<span class="personal-month-teaser-day personal-month-teaser-${style}${warning ? " personal-month-teaser-warning" : ""}" aria-label="${day}${locked ? ", закрыто" : ""}">${day}${warning ? '<b aria-hidden="true">!</b>' : ""}</span>`);
  }
  return `<section class="personal-month-preview personal-month-important" aria-label="Важные числа месяца по подписке">
    <div class="personal-month-teaser">
      <p class="personal-month-teaser-kicker">ТВОЙ КАЛЕНДАРЬ · ПО ПОДПИСКЕ</p>
      <h3 class="personal-month-teaser-title">Важные числа месяца <span class="personal-month-teaser-padlock" aria-hidden="true">🔒</span></h3>
      <p class="personal-month-teaser-subtitle">Когда не упустить шанс и где лучше быть осторожнее</p>
      <div class="personal-month-teaser-board" aria-label="Пример закрытого календаря">
        <div class="personal-month-teaser-weekdays">${["Пн","Вт","Ср","Чт","Пт","Сб","Вс"].map(d => `<span>${d}</span>`).join("")}</div>
        <div class="personal-month-teaser-grid">${teaserCells.join("")}</div>
        <div class="personal-month-teaser-warning-note"><span aria-hidden="true">!</span><strong>ВАЖНЫЕ ДАТЫ</strong><small>Узнайте заранее, когда стоит быть внимательнее с покупками и когда могут появиться новые возможности.</small></div>
      </div>
      <p class="personal-month-teaser-footnote">Пример оформления. Личные даты доступны по подписке.</p>
      <p class="personal-month-teaser-copy">Ваш календарь лучших дней, важных шансов и дат риска на ${esc(monthTitle(date))}.</p>
    </div>
    <button type="button" class="personal-month-open" aria-expanded="false" aria-controls="personal-month-subscription">Тарифы Клуба <span aria-hidden="true">↓</span></button>
    <div class="personal-month-subscription numi-day-club-offer numi-pricing" id="personal-month-subscription" hidden>
      <div class="numi-pricing-plan">
            <div>
              <p class="numi-pricing-plan-name">Клуб</p>
              <p class="numi-pricing-plan-note">Календарь, клубные материалы и цены на разборы.</p>
            </div>
            <p class="numi-pricing-plan-cost"><strong>490&nbsp;₽</strong><span>в месяц</span></p>
          </div>
      <button type="button" data-numi-club-checkout class="account-primary" style="width:100%;margin:12px 0;min-height:44px;background:#214b39;color:#fff;border:0;border-radius:12px;font:650 15px/1.3 system-ui">Вступить в Клуб</button>
      <div class="numi-pricing-frame">
            <table class="numi-pricing-table" aria-label="Цены без подписки и с Клубом">
              <colgroup><col class="numi-pricing-product"><col><col></colgroup>
              <thead><tr><th scope="col">Раздел</th><th scope="col">Без подписки</th><th scope="col">С Клубом</th></tr></thead>
              <tbody>
                <tr><th scope="row">Полный разбор года с PDF</th><td><strong class="numi-price-amount">990&nbsp;₽</strong></td><td><strong class="numi-price-amount">490&nbsp;₽</strong></td></tr>
                <tr><th scope="row">Полный разбор жизни</th><td><strong class="numi-price-amount">990&nbsp;₽</strong></td><td><strong class="numi-price-amount">490&nbsp;₽</strong></td></tr>
                <tr><th scope="row">Совместимость</th><td><strong class="numi-price-amount">990&nbsp;₽</strong></td><td><strong class="numi-price-amount">490&nbsp;₽</strong></td></tr>
                <tr><th scope="row">Детский разбор с PDF</th><td><strong class="numi-price-amount">990&nbsp;₽</strong></td><td><strong class="numi-price-amount">490&nbsp;₽</strong></td></tr>
                <tr><th scope="row">«Да или нет?»<small>Бесплатные ответы</small></th><td>1 в день</td><td>Все 100</td></tr>
                <tr><th scope="row">Мужчина или Red Flag<small>За вопрос</small></th>
                  <td class="numi-price-tiers">20 / 39 / <span class="numi-price-amount">79&nbsp;₽</span></td>
                  <td class="numi-price-tiers">10 / 19 / <span class="numi-price-amount">39&nbsp;₽</span></td>
                </tr>
                <tr class="numi-pricing-featured" data-product="moment_question">
                  <th scope="row"><a href="/moment/">300 вопросов обо всём</a><small>За вопрос после запуска</small></th>
                  <td><strong class="numi-price-amount">100&nbsp;₽</strong></td>
                  <td><strong class="numi-price-amount">49&nbsp;₽</strong></td>
                </tr>
                <tr><th scope="row">Календарь важных чисел</th><td class="numi-pricing-unavailable">—</td><td>Входит</td></tr>
                  <tr><th scope="row">Личный разбор месяца</th><td class="numi-pricing-unavailable">—</td><td>Входит</td></tr>
                  <tr><th scope="row">Глава месяца в разборе года</th><td class="numi-pricing-unavailable">—</td><td>Входит</td></tr>
                <tr><th scope="row">Денежные ритуалы</th><td class="numi-pricing-unavailable">—</td><td>Входит</td></tr>
              </tbody>
            </table>
          </div>
    </div>
  </section>`;
};
// Use exactly the existing authored personalDay and monthMarkedDays calculations.
const realMonthCalendar = (birth, date = new Date()) => {
  const year=date.getFullYear(),month=date.getMonth();
  const total=new Date(year,month+1,0).getDate();
  const offset=(new Date(year,month,1).getDay()+6)%7;
  const marked=monthMarkedDays(birth,date);
  const cells=Array.from({length:offset},()=>'<span class="personal-month-teaser-empty"></span>');
  const groups=new Map();
  for(let day=1;day<=total;day++){
    const info=marked.get(day)?.info;
    const status=["good","chance","risk"].includes(info?.status)?info.status:"neutral";
    const label=info?.label||"Без особой отметки";
    cells.push(`<span class="personal-month-teaser-day personal-month-teaser-${status}" aria-label="${day}: ${esc(label)}" title="${esc(label)}">${day}</span>`);
    if(info){const key=info.status+"|"+info.label;if(!groups.has(key))groups.set(key,{label:info.label,status,days:[]});groups.get(key).days.push(day);}
  }
  const tips={"Скажи ДА":"Будь открыта новым предложениям и возможностям. Не отказывайся от интересного только из-за страха перемен.","Для разговоров и признаний":"Инициируй важный разговор. Говори о своих чувствах и желаниях. Не держи всё в себе.","Дни риска":"Будь осторожна, перепроверяй информацию, не торопись с решениями и обещаниями.","Рука Бога. Это событие для тебя.":"Если что-то идёт не по плану, не спеши бороться с обстоятельствами. Отложи несрочное решение и попробуй понять, что скрывается за препятствиями.","Счастливое совпадение. Заметь его.":"Обращай внимание на неожиданные встречи, предложения и совпадения. Не упускай новые возможности.","Конфликты и необдуманные действия":"Не принимай решений на эмоциях. Избегай поспешных выводов и выяснения отношений.","Для смелых действий":"Сделай то, на что давно не могла решиться. Прояви инициативу и заяви о себе.","Риск физического перегруза":"Снизь нагрузку, выдели время на отдых и не игнорируй усталость.","Покупки и траты":"Избегай импульсивных покупок. Сравни цены и обдумай крупные расходы.","Обман, документы и решения на нервах":"Внимательно читай документы, проверяй условия и не подписывай ничего под давлением.","Для денег и покупок":"Займись финансовыми планами, обсуди условия сотрудничества и обдумай нужные покупки.","Для тишины и предчувствия":"Найди время для тишины и размышлений. Прислушайся к себе.","День обновления и новых начинаний":"Благоприятный день для стрижки, смены образа и начала чего-то нового. По нумерологической традиции его выбирают для стрижки, если хотят отрастить волосы.","День избавления от лишнего":"Не начинай ничего нового. Заверши старые дела, наведи порядок дома, выброси ненужные вещи. Освободи место для нового."};
  for(const [number,label] of [[1,"День обновления и новых начинаний"],[9,"День избавления от лишнего"]]){
    const days=[];
    for(let day=1;day<=total;day++)if(personalDay(birth,new Date(year,month,day)).personalDayNumber===number)days.push(day);
    if(days.length)groups.set("personal|"+number,{label,status:"good",days});
  }
  const descriptions=[...groups.values()].map(({label,status,days})=>`<div style="padding:10px 0;border-bottom:1px solid #e1e8df"><strong style="color:${status==="risk"?"#a14b40":status==="chance"?"#8b6a23":"#214b39"}">${esc(label)}</strong><p style="margin:5px 0 0">${days.join(", ")}</p><p style="margin:5px 0 0;font-size:14px;line-height:1.45">${esc(tips[label]||"")}</p></div>`).join("");
  return `<section class="personal-month-preview personal-month-important" aria-label="Ваш персональный календарь"><div class="personal-month-teaser"><p class="personal-month-teaser-kicker">КЛУБ · ВАШ КАЛЕНДАРЬ</p><h3 class="personal-month-teaser-title">Важные числа месяца</h3><p class="personal-month-teaser-subtitle">${esc(monthTitle(date))}</p><div class="personal-month-teaser-board"><div class="personal-month-teaser-weekdays">${["Пн","Вт","Ср","Чт","Пт","Сб","Вс"].map(d=>`<span>${d}</span>`).join("")}</div><div class="personal-month-teaser-grid">${cells.join("")}</div></div><div style="text-align:left;margin-top:12px">${descriptions||"<p>В этом месяце нет специально отмеченных связок.</p>"}</div></div></section>`;
};
const dayClubTariffCss = `
.personal-day-result .numi-day-club-offer{
  margin-top:13px;padding:13px 12px;border:1px solid #e0d6be;border-radius:17px;background:#fffdfa;text-align:left
}
`;
const ensureDayClubTariffStyles = () => {
  if (document.getElementById("numi-day-club-tariffs-20261103")) return;
  const el = document.createElement("style");
  el.id = "numi-day-club-tariffs-20261103";
  el.textContent = dayClubTariffCss;
  document.head.append(el);
};

export const openPersonalDay = () => {
  ensureDayClubTariffStyles();
  // iOS: прокручиваем страницу, а не внутреннее фиксированное окно.
  // Это сохраняет позицию при системном скриншоте и смене размеров viewport.
  const nativePageScroll = window.CSS?.supports?.("-webkit-touch-callout", "none") === true;
  const previousPageScroll = window.scrollY;
  const shell = document.createElement("section");
  shell.className = "personal-day-overlay personal-day-page-overlay";
  shell.innerHTML = `<div class="personal-day-card personal-day-page" role="dialog" aria-modal="true"><button class="personal-day-back" type="button" aria-label="Вернуться ко всем расчётам" style="display:inline-flex;align-items:center;justify-content:center;min-width:148px;min-height:54px;margin:0 56px 17px 0;padding:12px 22px;border:1px solid #39588c;border-radius:16px;background:linear-gradient(125deg,#304779,#5871af);color:#fff;font:800 18px/1.3 Inter,system-ui,sans-serif;box-shadow:0 8px 20px rgba(48,71,121,.22);text-align:center;cursor:pointer">← Назад</button><button class="personal-day-close" type="button" aria-label="Закрыть">×</button><p class="eyebrow">Личный прогноз</p><h2>Ваш личный расчёт дня</h2><p class="personal-day-lead">Личный разбор дня подскажет, куда направить силы, какой шаг сделать, чего избегать, к каким чувствам прислушаться и какие тайны бережно хранит для вас этот день.</p><section class="personal-day-form-panel"><p class="personal-day-form-kicker">РАССЧИТАЙТЕ СВОЙ ЛИЧНЫЙ ДЕНЬ</p><p class="personal-day-date">Сегодня ${todayLabel()}</p><form><label><span>Дата рождения</span><input required type="tel" inputmode="numeric" autocomplete="bday" placeholder="09.09.1986" maxlength="10"></label><button class="personal-day-submit" type="submit" disabled>Рассчитать личный день</button><p class="personal-day-error" hidden></p></form></section><section class="personal-day-result" hidden></section></div>`;
  document.body.classList.add("personal-day-reading");
  document.body.append(shell);
  if (nativePageScroll) window.scrollTo(0, 0);
  const card = shell.querySelector(".personal-day-card");
  const form = shell.querySelector("form");
  const input = shell.querySelector("input");
  const submit = shell.querySelector("button[type=submit]");
  const result = shell.querySelector(".personal-day-result");
  let lastCalendarBirth=null,calendarRevision=0;
  async function refreshCalendar(){
    const birth=lastCalendarBirth;
    const revision=++calendarRevision;
    if(!birth||!shell.isConnected)return;
    const current=result.querySelector(".personal-month-important");
    if(!current)return;
    // Keep the locked preview available during verification; never unlock on errors.
    try{
      const {readClubBenefit}=await import("/club-benefits.js?v=club-benefits-20261127");
      const data=await readClubBenefit("calendar");
      if(revision!==calendarRevision||!shell.isConnected||birth!==lastCalendarBirth)return;
      if(data.allowed===true){
        if(!current.isConnected)return;
        current.replaceWith(document.createRange().createContextualFragment(realMonthCalendar(birth)));
      }else if(!current.querySelector(".personal-month-open")){
        current.replaceWith(document.createRange().createContextualFragment(monthCalendar(birth)));
        bindCalendarOffer();
      }
    }catch(_){
      if(revision!==calendarRevision||!shell.isConnected||birth!==lastCalendarBirth)return;
      if(current.isConnected&&!current.querySelector(".personal-month-open")){
        current.replaceWith(document.createRange().createContextualFragment(monthCalendar(birth)));
        bindCalendarOffer();
      }
    }
  }
  const calendarEvents=["numi:club-activated","numi:wallet-updated","numi:account-session-changed","focus"];
  for(const event of calendarEvents)window.addEventListener(event,refreshCalendar);
  const returnToHome = () => {
    calendarRevision++;
    for(const event of calendarEvents)window.removeEventListener(event,refreshCalendar);
    shell.remove();
    document.body.classList.remove("personal-day-reading");
    const home = document.querySelector("#home");
    if (home) {
      home.hidden = false;
      if (window.location.hash === "#lichnyj-den" || new URLSearchParams(window.location.search).get("view") === "day") {
        const url = new URL(window.location.href);
        url.hash = "";
        url.searchParams.delete("view");
        window.history.replaceState(null, "", url.pathname + url.search);
      }
    } else {
      // Прямое открытие day.html: на странице нет главного экрана.
      window.location.assign("./");
    }
    if (nativePageScroll && home) {
      requestAnimationFrame(() => window.scrollTo(0, previousPageScroll));
    }
  };
  shell.querySelector(".personal-day-close").onclick = returnToHome;
  shell.querySelector(".personal-day-back").onclick = returnToHome;
  input.addEventListener("input", () => {
    const digits = input.value.replace(/\D/g, "").slice(0, 8);
    input.value = [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4, 8)].filter(Boolean).join(".");
    submit.disabled = digits.length !== 8;
  });
  form.onsubmit = async (event) => {
    event.preventDefault();
    const birth = parseBirthDate(input.value);
    const error = shell.querySelector(".personal-day-error");
    if (!birth) { error.hidden = false; error.textContent = "Введите дату в формате ДД.ММ.ГГГГ"; return; }
    error.hidden = true;
    submit.disabled = true;
    submit.textContent = "Считаю ваш день…";
    // Убрать фокус с поля, чтобы iOS не пытался вернуть страницу к клавиатуре.
    input.blur();
    const item = await loadPersonalDay(birth);
    result.hidden = false;
    result.innerHTML = `<section class="personal-day-main"><p class="personal-day-label">ВАШ ДЕНЬ</p>${paragraphs([item.text])}${item.todayNeed?.length ? `<section class="personal-day-advice personal-day-need"><h4><span class="personal-day-advice-icon">✓</span> Сегодня нужно</h4><ul>${bullets(item.todayNeed)}</ul></section>` : ""}${item.todayAvoid?.length ? `<section class="personal-day-advice personal-day-avoid"><h4><span class="personal-day-advice-icon">×</span> Сегодня нельзя</h4><ul>${bullets(item.todayAvoid)}</ul></section>` : ""}</section>`;
    if (!item.loadError) addDayShareButtons(result, formatDayMessage(input.value, item));
    result.insertAdjacentHTML("beforeend", monthCalendar(birth));
    lastCalendarBirth=birth;
    bindCalendarOffer();
    void refreshCalendar();
    requestAnimationFrame(() => {
      if (nativePageScroll) {
        const top = result.getBoundingClientRect().top + window.scrollY - 16;
        window.scrollTo(0, Math.max(0, top));
      } else {
        animateScroll(card, Math.max(0, result.offsetTop - 16));
      }
    });
    submit.textContent = "Рассчитать личный день";
    submit.disabled = false;
  };
  function bindCalendarOffer(){
    const importantButton = result.querySelector(".personal-month-open");
    const subscriptionInfo = result.querySelector(".personal-month-subscription");
    importantButton?.addEventListener("click", () => {
      if (!subscriptionInfo) return;
      const expanded = importantButton.getAttribute("aria-expanded") === "true";
      importantButton.setAttribute("aria-expanded", String(!expanded));
      subscriptionInfo.hidden = expanded;
      importantButton.innerHTML = expanded
        ? 'Тарифы Клуба <span aria-hidden="true">↓</span>'
        : 'Скрыть преимущества подписки <span aria-hidden="true">↑</span>';
      if (!expanded) {
        requestAnimationFrame(() => {
          const targetTop = subscriptionInfo.getBoundingClientRect().top;
          const reduceMotion = window.matchMedia?.("(prefers-reduced-motion: reduce)").matches;
          if (nativePageScroll) {
            window.scrollTo({ top: Math.max(0, targetTop + window.scrollY - 12), behavior: reduceMotion ? "instant" : "smooth" });
          } else {
            const top = Math.max(0, card.scrollTop + targetTop - card.getBoundingClientRect().top - 12);
            card.scrollTo({ top, behavior: reduceMotion ? "instant" : "smooth" });
          }
        });
      }
    });
  }
};
