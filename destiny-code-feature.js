import { createMoneyPdfButton } from "./money-pdf.js?v=wealth-save-single-20261209";
import { calculateMatrix } from "./numerology-core.js?v=1";

const home = document.querySelector("#home");
const section = document.querySelector("#destiny-code");
const form = document.querySelector("#destiny-code-form");
const birthInput = document.querySelector("#destiny-code-birth-date");
const error = document.querySelector("#destiny-code-error");
const result = document.querySelector("#destiny-code-result");
const resultTitle = document.querySelector("#destiny-code-result-title");
const cards = document.querySelector("#destiny-code-cards");
const ritualsSection = document.querySelector("#money-rituals");
const ritualsCode = document.querySelector("#money-rituals-code");
const ritualsList = document.querySelector("#money-rituals-list");
const clubDialog = document.querySelector("#money-club-dialog");

// Keep long interpretations manageable: opening one closes its siblings.
// Toggle does not bubble, so capture it on the list container.
const singleOpenDisclosure = (container, selector) => {
  container.addEventListener("toggle", (event) => {
    const opened = event.target;
    if (!(opened instanceof HTMLDetailsElement) || !opened.open ||
        !opened.matches(selector) || opened.parentElement !== container) return;
    container.querySelectorAll(selector).forEach((other) => {
      if (other !== opened && other.open) other.open = false;
    });
  }, true);
};
singleOpenDisclosure(cards, "details.destiny-code-disclosure");
// Premium ritual cards never reveal content without verified club access.

const masterNumbers = new Set([11, 22, 33]);

const sumDigits = (value) => String(Math.abs(Number(value) || 0))
  .split("")
  .reduce((sum, digit) => sum + Number(digit), 0);

const reduceClassic = (value, preserveMaster = false) => {
  let result = Math.abs(Number(value) || 0);
  while (result > 9 && !(preserveMaster && masterNumbers.has(result))) result = sumDigits(result);
  return result || 9;
};

const parseBirthDate = (value) => {
  const match = value.match(/^(\d{2})\.(\d{2})\.(\d{4})$/);
  if (!match) return null;
  const [, day, month, year] = match;
  const date = new Date(Date.UTC(Number(year), Number(month) - 1, Number(day)));
  const currentYear = new Date().getFullYear();
  if (Number(year) < 1900 || Number(year) > currentYear || date.getUTCDate() !== Number(day) || date.getUTCMonth() !== Number(month) - 1) return null;
  return { day: Number(day), month: Number(month), year: Number(year) };
};

const formatBirthDateInput = () => {
  const digits = birthInput.value.replace(/\D/g, "").slice(0, 8);
  birthInput.value = [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4)].filter(Boolean).join(".");
};

const createCard = ({ label, value = "", lead, text, advice = "", ritual = "", ritualTitle = "Как использовать", accent = false }) => {
  const article = document.createElement("article");
  article.className = `destiny-code-card${accent ? " destiny-code-card--accent" : ""}`;
  const paragraphs = Array.isArray(text) ? text : [text];
  const ritualParagraphs = ritual ? ritual.split("\n\n").map((paragraph) => `<p>${paragraph}</p>`).join("") : "";
  article.innerHTML = `<p>${label}</p>${value ? `<div class="destiny-code-number">${value}</div>` : ""}<h3>${lead}</h3><div class="destiny-code-copy">${paragraphs.map((paragraph) => `<p>${paragraph}</p>`).join("")}</div>${ritual ? `<div class="destiny-code-ritual"><strong>${ritualTitle}</strong>${ritualParagraphs}</div>` : ""}${advice ? `<p class="destiny-code-advice"><strong>Ориентир:</strong> ${advice}</p>` : ""}`;
  return article;
};

const createMoneyDisclosure = ({ label, lead, text, advice = "", ritual = "", ritualTitle = "Как использовать", accent = false, cta = null }) => {
  const details = document.createElement("details");
  details.className = `destiny-code-disclosure${accent ? " destiny-code-disclosure--accent" : ""}`;
  const paragraphs = Array.isArray(text) ? text : [text];
  const copy = paragraphs.filter(Boolean).map((paragraph) => `<p>${paragraph}</p>`).join("");
  const ritualParagraphs = ritual ? ritual.split("\n\n").map((paragraph) => `<p>${paragraph}</p>`).join("") : "";
  const ctaMarkup = cta ? `<a class="destiny-code-full-report-link" href="${cta.href}">${cta.label}</a>` : "";
  details.innerHTML = `<summary><span><p>${label}</p><h3>${lead}</h3></span><b aria-hidden="true">+</b></summary><div class="destiny-code-disclosure-body">${copy ? `<div class="destiny-code-copy">${copy}</div>` : ""}${ritual ? `<div class="destiny-code-ritual"><strong>${ritualTitle}</strong>${ritualParagraphs}</div>` : ""}${advice ? `<p class="destiny-code-advice"><strong>Ориентир:</strong> ${advice}</p>` : ""}${ctaMarkup}</div>`;
  return details;
};

// This one interpretation is free for everyone, independent of Telegram and subscriptions.
// The separate club ritual library and complete Matrix readings remain protected.
const loadMoneyBlocks = async () => {
  const response = await fetch("./money-blocks-free.json?v=20261103open1", { cache: "no-cache" });
  if (!response.ok) throw new Error("MONEY_CONTENT_UNAVAILABLE");
  const blocks = await response.json();
  if (!blocks || typeof blocks !== "object") throw new Error("MONEY_CONTENT_UNAVAILABLE");
  return blocks;
};

const MONEY_CARDS = [
  { key: "moneyBlock", label: "Что блокирует деньги", fallback: "Почему деньги могут не приходить" }
];

const moneyCard = async ({ label }, energy) => {
  try {
    const blocks = await loadMoneyBlocks();
    const custom = blocks?.[String(energy)];
    if (custom?.paragraphs?.length) return { label, lead: label, text: custom.paragraphs };
    return { label, lead: label, text: "Расшифровка для этого числа временно недоступна. Пожалуйста, попробуйте рассчитать ещё раз." };
  } catch {
    return { label, lead: label, text: "Расшифровка временно не загрузилась. Попробуйте рассчитать ещё раз. Ваш код денег и его активация уже доступны." };
  }
};

const createMoneyPathOffer = ({ title, text }) => {
  const details = createMoneyDisclosure({
    label: "В полном разборе матрицы судьбы",
    lead: title,
    text,
    cta: {
      label: "Перейти к полному разбору →",
      href: "./pro/"
    }
  });
  details.classList.add("destiny-code-disclosure--full-report");
  return details;
};

const createActivationContent = (code) => ({
  label: `Ваш код денег ${code}`,
  lead: `Как активировать код ${code}`,
  text: [
    "Превратите свой денежный код в личный пароль от своего богатства. Эти четыре цифры могут стать вашим персональным талисманом, который будет сопровождать вас на пути к финансовому благополучию.",
    `Денежный талисман в кошельке. Выберите купюру любого номинала и напишите на ней свой денежный код ${code}. Храните её отдельно от остальных денег и не тратьте. Можно выбрать купюру, полученную в качестве первой зарплаты на новом месте, от удачной сделки или в подарок от человека, чьё финансовое благополучие вас вдохновляет.`,
    "Карта желаний. Разместите свой денежный код рядом с изображениями того, что хотите привлечь в свою жизнь. Это может быть квартира, автомобиль, путешествие, собственный бизнес или конкретная сумма на банковском счёте. Если вы создаёте электронную карту желаний, добавьте цифры прямо на изображения, сделав их частью вашей персональной карты богатства.",
    "Финансовый ежедневник. Напишите свой код на первой странице блокнота, в котором планируете доходы, расходы и крупные покупки. Записывайте его рядом с желаемой суммой ежемесячного дохода, стоимостью будущих приобретений и новыми финансовыми целями. Возвращайтесь к этим записям, отмечайте свои достижения и постепенно увеличивайте масштаб желаний.",
    "Заставка телефона. Создайте красивое изображение с вашим денежным кодом. Добавьте на него фотографию места, где мечтаете жить, автомобиля, который хотите приобрести, или просто образ той красивой жизни, к которой стремитесь. Пусть ваш личный пароль от богатства всегда будет под рукой.",
    "Личный талисман. Закажите украшение, браслет или подвеску с гравировкой ваших четырёх цифр. Можно нанести код на обложку ежедневника, брелок, копилку или конверт с накоплениями. Выберите предмет, которым приятно пользоваться и который будет ассоциироваться у вас с достатком. Значение этих цифр необязательно раскрывать окружающим.",
    "Не ограничивайтесь одним способом. Используйте свой денежный код там, где рождаются ваши желания, принимаются финансовые решения и строятся планы на будущее. Сделайте его частью своей жизни и личным напоминанием о том, что вы можете позволить себе мечтать о большем."
  ],
  accent: true
});

const createActivationDisclosure = (code) => {
  // Free activation of the personal code, distinct from 10 paid club rituals.
  const details = createMoneyDisclosure({
    ...createActivationContent(code),
    label: "Бесплатно"
  });
  details.classList.add("destiny-code-disclosure--free");
  return details;
};

const createRitualsCta = (code) => {
  const details = createMoneyDisclosure({
    label: "Только по подписке · 490 ₽/мес.",
    lead: "Денежные ритуалы для вашего кода",
    text: `Код ${code}. 10 авторских ритуалов уже в библиотеке, каждый месяц добавляем новый.`
  });
  details.querySelector("summary").addEventListener("click", (event) => {
    event.preventDefault();
    openMoneyRituals(code);
  });
  return details;
};

const RITUAL_TITLES = Object.freeze([
  "Активация денежного талисмана",
  "Карта желания на деньги",
  "Конверт большой цели",
  "Первая оплата месяца",
  "Кошелёк, который помнит изобилие",
  "Купюра растущей луны",
  "Денежное письмо в будущее",
  "Ритуал для большой покупки",
  "Ритуал доверия переменам",
  "Денежное намерение на новый месяц"
]);

const showClubOffer = async () => {
  try {
    const { openSharedOffer } = await import("./shared-offer.js?v=reports-bonus-20261130");
    await openSharedOffer({
      subject:{product_code:"club_month"},
      product: "денежные ритуалы", title: "Денежные ритуалы по подписке",
      subscriptionOnly: true, clubMonthly: 490, memberPrice: 0
    });
  } catch (error) { alert("Не удалось открыть варианты подписки. Попробуйте ещё раз."); }
};
document.querySelector("#money-club-dialog-close")?.addEventListener("click", () => clubDialog.close());
clubDialog?.addEventListener("click", (event) => {
  if (event.target === clubDialog) clubDialog.close();
});
document.querySelector("#money-club-join")?.addEventListener("click", showClubOffer);

let activeRitualCode=null, ritualRevision=0;
function renderMemberRituals(rituals,code){
  const fragment=document.createDocumentFragment();
  const node=(tag,value)=>{const n=document.createElement(tag);if(value!==undefined)n.textContent=String(value).replaceAll("{code}",code);return n;};
  for(const [index,ritual] of rituals.entries()){
    const details=node("details");details.className="destiny-code-disclosure";
    const summary=node("summary"),title=node("span");
    title.append(node("p","Ритуал "+(index+1)),node("h3",ritual.title));
    summary.append(title,node("b","+"));
    const content=node("div");content.className="destiny-code-disclosure-body";
    for(const [label,value] of [["Когда",ritual.when],["Что понадобится",ritual.needs]]){
      content.append(node("strong",label),node("p",value));
    }
    content.append(node("p",ritual.intro),node("strong","Как выполнить"));
    const steps=node("ol");for(const step of ritual.steps)steps.append(node("li",step));content.append(steps);
    const phrase=node("div");phrase.className="destiny-code-ritual";phrase.append(node("strong","Слова ритуала"),node("p",ritual.phrase));content.append(phrase);
    details.append(summary,content);fragment.append(details);
  }
  ritualsList.replaceChildren(fragment);
  const heading=ritualsSection.querySelector(".money-rituals-heading span");if(heading)heading.textContent="10 ритуалов · Клуб";
}
singleOpenDisclosure(ritualsList,"details.destiny-code-disclosure");
async function refreshRituals(code){
  const revision=++ritualRevision;
  renderLockedRituals(code);
  try{
    const {readClubBenefit}=await import("/club-benefits.js?v=club-benefits-20261127");
    const data=await readClubBenefit("rituals");
    if(revision!==ritualRevision||activeRitualCode!==code||!ritualsSection.classList.contains("is-active"))return;
    if(data.allowed===true)renderMemberRituals(data.rituals,code);
  }catch(_){
    if(revision!==ritualRevision||activeRitualCode!==code)return;
    const retry=document.createElement("button");retry.type="button";retry.className="money-ritual-locked";retry.textContent="Не удалось проверить доступ. Повторить";
    retry.addEventListener("click",()=>void refreshRituals(code));ritualsList.prepend(retry);
  }
}
function refreshActiveRituals(){if(activeRitualCode&&ritualsSection.classList.contains("is-active"))void refreshRituals(activeRitualCode);}
for(const event of ["numi:club-activated","numi:wallet-updated","numi:account-session-changed","focus"])window.addEventListener(event,refreshActiveRituals);
const openMoneyRituals = (code) => {
  section.classList.remove("is-active");
  ritualsSection.classList.add("is-active");
  ritualsCode.textContent = "Ваш код денег " + code;
  activeRitualCode=code;
  void refreshRituals(code);
  window.scrollTo({top:0,behavior:"instant"});
};
const renderLockedRituals = (code) => {
  const heading=ritualsSection.querySelector(".money-rituals-heading span");if(heading)heading.textContent="10 ритуалов · 🔒";
  const list = document.createDocumentFragment();
  RITUAL_TITLES.forEach((name, index) => {
    const button = document.createElement("button");
    button.type = "button";
    button.className = "money-ritual-locked";
    button.setAttribute("aria-label", "Ритуал " + (index + 1) + " «" + name + "». Доступен по подписке");
    const number = document.createElement("span");
    number.className = "money-ritual-locked-number";
    number.textContent = String(index + 1).padStart(2, "0");
    const title = document.createElement("span");
    title.className = "money-ritual-locked-title";
    title.textContent = name;
    const lock = document.createElement("span");
    lock.className = "money-ritual-locked-icon";
    lock.textContent = "🔒";
    lock.setAttribute("aria-hidden", "true");
    button.append(number, title, lock);
    button.addEventListener("click", showClubOffer);
    list.append(button);
  });
  ritualsList.replaceChildren(list);
  window.scrollTo({ top: 0, behavior: "instant" });
};

const buildCode = async (birthDate) => {
  const lifePath = reduceClassic(sumDigits(`${String(birthDate.day).padStart(2, "0")}${String(birthDate.month).padStart(2, "0")}${birthDate.year}`), true);
  const birthday = reduceClassic(birthDate.day, true);
  const birthMonth = reduceClassic(birthDate.month, true);
  const birthYear = reduceClassic(sumDigits(birthDate.year), true);
  const financialDigits = [reduceClassic(birthday), reduceClassic(birthMonth), reduceClassic(birthYear), reduceClassic(lifePath)];
  const financialCode = financialDigits.join("");
  const moneyCode = {
    label: "Ваш код денег",
    value: financialCode,
    lead: "Личная денежная формула",
    text: "Это не случайная цифра. Это ваш личный код богатства. В нём соединяются ваше отношение к деньгам, чувство собственной ценности и возможности, которые вы готовы впустить в жизнь. Сделайте из него свой денежный талисман: знак достатка, смелых желаний и выбранного пути.",
    accent: true
  };

  const matrix = calculateMatrix(birthDate);
  const moneyPositions = {
    moneyBlock: matrix.rightSpoke.outer,
    moneyFlow: matrix.rightSpoke.near,
    earning: matrix.rightSpoke.core
  };
  const moneyCards = await Promise.all(MONEY_CARDS.map((definition) => moneyCard(definition, moneyPositions[definition.key])));

  return {
    title: `Код даты ${String(birthDate.day).padStart(2, "0")}.${String(birthDate.month).padStart(2, "0")}.${birthDate.year}`,
    financialCode,
    cards: [
      moneyCode,
      ...moneyCards
    ]
  };
};

export const openDestinyCode = ({ clientOnly = false } = {}) => {
  const clientMoneyLink = clientOnly || window.location.hash === "#moy-kod-deneg";
  home.classList.remove("is-active");
  section.classList.add("is-active");
  document.querySelector("#back-destiny-code-home").hidden = clientMoneyLink;
  window.scrollTo({ top: 0, behavior: "instant" });
};

document.querySelector("#back-destiny-code-home").addEventListener("click", () => {
  section.classList.remove("is-active");
  home.classList.add("is-active");
  window.scrollTo({ top: 0, behavior: "instant" });
});

document.querySelector("#back-money-rituals").addEventListener("click", () => {
  activeRitualCode=null;ritualRevision++;ritualsList.replaceChildren();
  ritualsSection.classList.remove("is-active");
  section.classList.add("is-active");
  window.scrollTo({ top: 0, behavior: "instant" });
});

birthInput.addEventListener("input", () => {
  formatBirthDateInput();
  error.hidden = true;
});

form.addEventListener("submit", async (event) => {
  event.preventDefault();
  const birthDate = parseBirthDate(birthInput.value);
  if (!birthDate) {
    error.textContent = "Введите настоящую дату в формате ДД.ММ.ГГГГ.";
    error.hidden = false;
    return;
  }

  const button = form.querySelector("button[type=submit]");
  button.disabled = true;
  button.textContent = "Считаю ваш код...";
  try {
    error.hidden = true;
    const code = await buildCode(birthDate);
    resultTitle.textContent = code.title;
    cards.replaceChildren(
      code.cards[0] && createCard(code.cards[0]),
      createActivationDisclosure(code.financialCode),
      ...code.cards.slice(1).map(createMoneyDisclosure),
      createMoneyPathOffer({
        title: "Как включить свой денежный поток",
        text: "Ваш код — это только начало. В полном личном разборе я показываю, через какую точку у вас включается денежный поток: что перестать делать, на что опереться и через какие качества деньги начинают двигаться легче."
      }),
      createMoneyPathOffer({
        title: "Где вам легче всего заработать",
        text: "У каждого человека своя точка заработка. В полном личном разборе я показываю вашу личную точку заработка и направление, в котором деньги не приходится выжимать из себя."
      }),
      createMoneyPathOffer({
        title: "Какие уроки вы проходите на пути к богатству",
        text: "Иногда деньги не задерживаются не потому, что вы не умеете зарабатывать, а потому что повторяется старый сценарий: обесценивание себя, страх назвать цену или привычка отдавать больше, чем получать. В полном личном разборе видно, какой именно урок сейчас мешает деньгам закрепиться в вашей жизни."
      }),
      createRitualsCta(code.financialCode),
      createMoneyPdfButton({
        birthDate,
        code: code.financialCode,
        sections: [
          code.cards[0],
          createActivationContent(code.financialCode),
           ...code.cards.slice(1)
        ]
      })
    );
    result.hidden = false;
    result.scrollIntoView({ behavior: "smooth", block: "start" });
  } catch {
    error.textContent = "Не удалось открыть базу расшифровок. Обновите страницу и попробуйте ещё раз.";
    error.hidden = false;
  } finally {
    button.disabled = false;
    button.innerHTML = "Узнать код денег <span aria-hidden=\"true\">→</span>";
  }
});

