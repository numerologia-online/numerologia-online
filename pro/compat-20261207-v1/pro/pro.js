var _a, _b, _c, _d, _e;
import { calculateMatrix, parseBirthDate, reduce22 } from "/pro/compat-20261207-v1/numerology-core.js";
import { buildFullReportSections, loadFullReportKnowledge } from "/pro/compat-20261207-v1/full-report-library.js";
import { readProJson, loadProtectedFullReportSection, readSignedMiniAppData, clearBrowserOwnerTicket } from "/pro/compat-20261207-v1/pro/secure-reader.js";
import { findKarmicPrograms, findKarmicTail, getMatrixTriples, loadKarmicReport } from "/pro/compat-20261207-v1/pro/karmic-programs-secure.js";
import { nodesFor } from "/pro/compat-20261207-v1/pro/pro-points.js";
import { createProDiagram } from "/pro/compat-20261207-v1/pro/pro-diagram.js";
import { createFullReportPdfController } from "/pro/compat-20261207-v1/pro/full-report-pdf-secure.js";
import { buildProPdfChapters } from "/pro/compat-20261207-v1/pro/pro-pdf-content.js";
import { loadPurposeReadings, getPurposeReading } from "/pro/compat-20261207-v1/pro/purpose-readings.js";
const schoolClientMode = new URLSearchParams(window.location.search).get("from") === "school";
let verifiedSchoolClientOwner = false;
const defaultSubmitHtml = schoolClientMode ? 'Рассчитать для клиента <span aria-hidden="true">→</span>' : 'Открыть мой разбор <span aria-hidden="true">→</span>';
const form = document.querySelector("#pro-form");
const input = document.querySelector("#pro-birth-date");
const rememberedBirthKey = schoolClientMode ? "numerologia-pro-school-birth-v1" : "numerologia-pro-birth-v1";
let restoringRememberedBirth = false;
function rememberCalculatedBirth(value) {
  try {
    sessionStorage.setItem(rememberedBirthKey, value);
  } catch (_) {
  }
}
function restoreCalculatedBirth() {
  let saved = "";
  try {
    saved = sessionStorage.getItem(rememberedBirthKey) || "";
  } catch (_) {
  }
  if (!saved) return;
  if (!/^\d{2}\.\d{2}\.\d{4}$/.test(saved) || !parseBirthDate(saved)) {
    try {
      sessionStorage.removeItem(rememberedBirthKey);
    } catch (_) {
    }
    return;
  }
  input.value = saved;
  restoringRememberedBirth = true;
  form.requestSubmit();
}
if (schoolClientMode) {
  const homeLink = document.querySelector("#pro-home-link");
  homeLink.href = "pro/school/";
  homeLink.textContent = "← В школу";
  homeLink.setAttribute("aria-label", "Вернуться в Школу нумерологов");
  document.querySelector(".pro-hero .pro-eyebrow").textContent = "РАСЧЁТ ДЛЯ КЛИЕНТА";
  document.querySelector(".pro-hero h1").textContent = "Полный разбор клиента";
  document.querySelector(".pro-hero-lead").textContent = "Введите дату рождения клиента, получите полную матрицу с подробными расшифровками и сохраните персональный PDF. Все расчёты и тексты используются из основного раздела.";
  document.querySelector('label[for="pro-birth-date"]').textContent = "Дата рождения клиента";
  form.querySelector('button[type="submit"]').innerHTML = defaultSubmitHtml;
  document.body.classList.add("pro-school-client-mode");
  document.querySelector(".pro-hero h1").textContent = "Клиентский PDF";
  document.querySelector(".pro-hero-lead").textContent = "Создайте персональный разбор на дату клиента. Перед скачиванием укажите его имя, ваше имя и ваши контакты. В PDF не будет бренда и контактов нашего сайта.";
  document.querySelector("#pro-matrix-title").textContent = "Матрица клиента";
  document.querySelector("#pro-pdf-controls .pro-pdf-intro h2").textContent = "Создать персональный PDF";
  document.querySelector("#pro-pdf-controls .pro-pdf-note").textContent = "Сначала заполните дату рождения, затем в анкете укажите имя клиента и подпись нумеролога.";
  const schoolStyle = document.createElement("style");
  schoolStyle.textContent = `
    .pro-school-client-mode .pro-brand,
    .pro-school-client-mode .pro-school-shortcut,
    .pro-school-client-mode #pro-paywall-banner,
    .pro-school-client-mode .pro-zone-picker,
    .pro-school-client-mode #pro-point-details,
    .pro-school-client-mode #pro-zone-reading,
    .pro-school-client-mode #pro-question-legacy,
    .pro-school-client-mode #pro-purpose,
    .pro-school-client-mode .pro-karmic-paper,
    .pro-school-client-mode .site-support-link,
    .pro-school-client-mode .pro-footer {display:none!important}
    .pro-school-client-mode .pro-hero {padding:22px 5px 18px}
    .pro-school-client-mode .pro-hero h1 {font-size:clamp(30px,6vw,44px)}
    .pro-school-client-mode .pro-school-owner-status {
      margin:0 0 15px;padding:14px 17px;border:1px solid #d8ddcf;
      border-radius:16px;background:#f5f8f0;color:#345443;
      font:600 14px/1.55 system-ui,sans-serif
    }
    .pro-school-client-mode .pro-school-owner-status a {color:#275c45;text-decoration:underline}
    .pro-school-client-mode #pro-pdf-controls {scroll-margin-top:18px}
  `;
  document.head.append(schoolStyle);
  const status = document.createElement("p");
  status.className = "pro-school-owner-status";
  status.setAttribute("role", "status");
  status.textContent = "Проверяю доступ владельца к клиентскому генератору…";
  form.before(status);
  form.hidden = true;
}
const error = document.querySelector("#pro-error");
const results = document.querySelector("#pro-results");
const diagram = document.querySelector("#pro-diagram");
const pointDetails = document.querySelector("#pro-point-details");
const zoneButtons = document.querySelector("#pro-zone-buttons");
const zoneReading = document.querySelector("#pro-zone-reading");
const questionButtons = document.querySelector("#pro-question-buttons");
const compactQuestions = document.querySelector("#pro-compact-questions");
const karmic = document.querySelector("#pro-karma");
const purpose = document.querySelector("#pro-purpose");
const pdfControls = document.querySelector("#pro-pdf-controls");
const pdfButtons = document.querySelector("#pro-pdf-buttons");
const AUTH_SERVER = "https://numerologia-online-auth-server.vercel.app";
let current = null;
let verifiedOwner = false;
let ownerSeeFree = false;
let ownerToolbar = null;
const hasPaidAccess = () => schoolClientMode ? verifiedSchoolClientOwner : verifiedOwner ? !ownerSeeFree : (current == null ? void 0 : current.purchased) === true;
const FREE_PRO_TOPIC = "impression";
const FREE_PRO_POINT = "left";
const freeImpressionRequests = /* @__PURE__ */ new Map();
function loadFreeImpression(energy) {
  const number = Number(energy);
  if (!Number.isInteger(number) || number < 1 || number > 22) {
    return Promise.reject(new Error("Некорректная энергия бесплатной главы"));
  }
  if (!freeImpressionRequests.has(number)) {
    const promise = fetch("knowledge/full-report/free/impression/energy-" + number + ".json?v=1").then((response) => {
      if (!response.ok) throw new Error("Не удалось загрузить бесплатную главу");
      return response.json();
    }).then((bank) => {
      var _a2;
      if (bank.id !== number || Object.keys(bank.sections || {}).join(",") !== FREE_PRO_TOPIC || !Array.isArray((_a2 = bank.sections.impression) == null ? void 0 : _a2.paragraphs) || bank.sections.impression.paragraphs.length < 2) {
        throw new Error("Бесплатная глава не соответствует энергии");
      }
      return bank;
    }).catch((err) => {
      freeImpressionRequests.delete(number);
      throw err;
    });
    freeImpressionRequests.set(number, promise);
  }
  return freeImpressionRequests.get(number);
}
const paywallBanner = document.querySelector("#pro-paywall-banner");
const paywallDialog = document.querySelector("#pro-paywall-dialog");
async function refreshPurchasedPro() {
  const report = current;
  if (!report || schoolClientMode || verifiedOwner || results.hidden) return;
  const access = await readProJson("access", report.birth).catch(() => null);
  if (current === report && access && access.purchased !== report.purchased) form.requestSubmit();
}
window.addEventListener("numi:wallet-updated", () => void refreshPurchasedPro());
window.addEventListener("numi:account-logged-out", () => {
  clearBrowserOwnerTicket();
  verifiedOwner = false;
  ownerToolbar == null ? void 0 : ownerToolbar.remove();
  ownerToolbar = null;
  if (current && !schoolClientMode) form.requestSubmit();
});
const oldPreviewParam = new URL(location.href);
const startBrowserLogin = oldPreviewParam.searchParams.get("sign_in") === "telegram";
let cleanedUrl = false;
for (const key of ["paywall_preview", "sign_in"]) {
  if (!oldPreviewParam.searchParams.has(key)) continue;
  oldPreviewParam.searchParams.delete(key);
  cleanedUrl = true;
}
if (cleanedUrl) {
  history.replaceState(null, "", oldPreviewParam.pathname + oldPreviewParam.search + oldPreviewParam.hash);
}
if (startBrowserLogin) {
  location.assign(AUTH_SERVER + "/api/start?return_to=pro");
}
function showPaymentInfo() {
  if (schoolClientMode || !paywallDialog) return;
  const note = paywallDialog.querySelector("#pro-paywall-checkout-note");
  if (note) {
    note.textContent = "";
    note.hidden = true;
  }
  if (paywallDialog.showModal && !paywallDialog.open) {
    paywallDialog.showModal();
    paywallDialog.scrollTop = 0;
    import("/pro/compat-20261207-v1/store-entry.js").then(
      ({ refreshReportOffer, storeDate }) => refreshReportOffer(paywallDialog, { product_code: "life_full", birth_date: storeDate(input.value) })
    ).catch(() => {
    });
  }
}
async function previewCheckout(choice) {
  try {
    const { openStore, storeDate } = await import("/pro/compat-20261207-v1/store-entry.js");
    await openStore({ product_code: "life_full", birth_date: storeDate(input.value) }, choice === "club" ? "club" : "once");
  } catch (_) {
    const note = paywallDialog == null ? void 0 : paywallDialog.querySelector("#pro-paywall-checkout-note");
    if (note) {
      note.hidden = false;
      note.textContent = "Не удалось открыть выбранный разбор. Попробуйте ещё раз.";
    }
  }
}
(_a = paywallDialog == null ? void 0 : paywallDialog.querySelector("#pro-paywall-one-time")) == null ? void 0 : _a.addEventListener("click", () => previewCheckout("once"));
(_b = paywallDialog == null ? void 0 : paywallDialog.querySelector("#pro-paywall-club")) == null ? void 0 : _b.addEventListener("click", () => previewCheckout("club"));
if (new URLSearchParams(location.search).get("show_offer") === "1") showPaymentInfo();
function makePaywallLock() {
  const panel = element("div", null, "pro-paid-lock");
  const line = element("div", null, "pro-paid-lock-line");
  line.append(element("span", "🔒", "pro-paid-lock-icon"));
  line.append(paragraph("Подробная трактовка откроется после покупки полного разбора.", "pro-paid-lock-note"));
  panel.append(line);
  const button = element("button", "Посмотреть варианты доступа", "pro-paid-lock-button");
  button.type = "button";
  button.addEventListener("click", showPaymentInfo);
  panel.append(button);
  return panel;
}
function makeLockedPdfButton() {
  const button = element("button", "🔒 Скачать PDF · после оплаты", "pro-pdf-button pro-pdf-button--top");
  button.type = "button";
  button.addEventListener("click", showPaymentInfo);
  return button;
}
function syncPaywallUi() {
  document.body.classList.toggle("pro-paywall-locked", !hasPaidAccess());
  if (paywallBanner) paywallBanner.hidden = hasPaidAccess();
  ownerToolbar == null ? void 0 : ownerToolbar.querySelectorAll("[data-paywall-view]").forEach((button) => {
    const selected = button.dataset.paywallView === "after" === !ownerSeeFree;
    button.classList.toggle("is-selected", selected);
    button.setAttribute("aria-pressed", String(selected));
  });
}
function showOwnerControls() {
  if (!verifiedOwner || ownerToolbar) return;
  ownerToolbar = document.createElement("section");
  ownerToolbar.className = "pro-paywall-preview";
  ownerToolbar.setAttribute("aria-label", "Управление владельца сайта");
  const heading = document.createElement("strong");
  heading.textContent = "Проверка сайта · доступ владельца";
  const note = document.createElement("p");
  note.textContent = "Только для подтверждённого владельца. Оплата не требуется.";
  const actions = document.createElement("div");
  actions.className = "pro-paywall-preview-actions";
  for (const [value, label] of [
    ["before", "🔒 Как видит посетитель"],
    ["after", "✓ Мой полный доступ"]
  ]) {
    const button = document.createElement("button");
    button.type = "button";
    button.dataset.paywallView = value;
    button.textContent = label;
    button.addEventListener("click", () => {
      if (!verifiedOwner) return;
      const next = value === "before";
      if (ownerSeeFree === next) return;
      ownerSeeFree = next;
      syncPaywallUi();
      if (current && input.value) form.requestSubmit();
    });
    actions.append(button);
  }
  ownerToolbar.append(heading, note, actions);
  form.before(ownerToolbar);
  syncPaywallUi();
}
async function verifyOwnerAccess() {
  if (schoolClientMode) return;
  try {
    let access = await readProJson("access");
    const signed = readSignedMiniAppData();
    if (!access.owner && !access.authenticated && signed && signed.length < 6e3) {
      const login = await fetch("/api/numi-account.php", {
        method: "POST",
        credentials: "same-origin",
        cache: "no-store",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ action: "telegram", init_data: signed })
      });
      if (login.ok) access = await readProJson("access");
    }
    if (access.owner) {
      verifiedOwner = true;
      ownerSeeFree = false;
      showOwnerControls();
      if (current && input.value) form.requestSubmit();
    } else if (access.authenticated && current) {
      void refreshPurchasedPro();
    }
  } catch (error2) {
    console.warn("Проверка доступа к полному разбору пока недоступна", error2);
  }
}
async function verifySchoolClientOwner() {
  if (!schoolClientMode) return;
  const status = document.querySelector(".pro-school-owner-status");
  try {
    const response = await fetch("/api/numi-school.php", {
      method: "POST",
      credentials: "same-origin",
      cache: "no-store",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        action: "session",
        init_data: readSignedMiniAppData()
      })
    });
    if (!response.ok) throw new Error("Проверка доступа не прошла");
    const result = await response.json();
    if ((result == null ? void 0 : result.ok) !== true || (result == null ? void 0 : result.owner) !== true) throw new Error("Не подтверждён владелец");
    verifiedSchoolClientOwner = true;
    status.textContent = "✓ Доступ владельца подтверждён. Клиентский PDF оформляется от имени нумеролога без контактов сайта.";
    form.hidden = false;
    syncPaywallUi();
    restoreCalculatedBirth();
  } catch (_) {
    verifiedSchoolClientOwner = false;
    form.hidden = true;
    status.textContent = "Клиентский генератор доступен владельцу через подтверждённый аккаунт. Войдите в самоучитель тем же способом и откройте инструмент ещё раз. ";
    const back = document.createElement("a");
    back.href = "pro/school/";
    back.textContent = "Вернуться в самоучитель";
    status.append(back);
    syncPaywallUi();
  }
}
(_c = document.querySelector("#pro-paywall-buy")) == null ? void 0 : _c.addEventListener("click", showPaymentInfo);
syncPaywallUi();
if (schoolClientMode) void verifySchoolClientOwner();
else void verifyOwnerAccess();
const zoneReadingHome = zoneReading.nextElementSibling;
let selectedZoneFrom = "diagram";
diagram.addEventListener("click", () => {
  selectedZoneFrom = "diagram";
}, true);
zoneButtons.addEventListener("click", () => {
  selectedZoneFrom = "picker";
}, true);
const namespace = "http://www.w3.org/2000/svg";
let requestId = 0;
let answerRequestId = 0;
let openScrollRequest = 0;
function scrollOpenedAnswerToTop(target, stillOpen = () => true) {
  const request = ++openScrollRequest;
  const align = () => {
    if (request !== openScrollRequest || !(target == null ? void 0 : target.isConnected) || !target.getClientRects().length || !stillOpen()) return;
    const offset = window.matchMedia("(max-width: 600px)").matches ? 108 : 24;
    const top = Math.max(0, window.scrollY + target.getBoundingClientRect().top - offset);
    if (Math.abs(window.scrollY - top) < 2) return;
    const root = document.documentElement;
    const before = root.style.scrollBehavior;
    root.style.scrollBehavior = "auto";
    window.scrollTo(0, top);
    root.style.scrollBehavior = before;
  };
  window.requestAnimationFrame(() => window.requestAnimationFrame(align));
  window.setTimeout(align, 180);
}
document.addEventListener("pointerdown", () => {
  openScrollRequest++;
}, { passive: true, capture: true });
document.addEventListener("wheel", () => {
  openScrollRequest++;
}, { passive: true, capture: true });
document.addEventListener("keydown", () => {
  openScrollRequest++;
}, true);
results.addEventListener("toggle", (event) => {
  const opened = event.target;
  if (!(opened instanceof HTMLDetailsElement) || !opened.open) return;
  if (!opened.matches(".pro-zone-reading-position, .pro-purpose-card, .pro-karma-card, .pro-position-original")) return;
  if (opened.matches(".pro-purpose-card")) {
    purpose.querySelectorAll("details.pro-purpose-card[open]").forEach((other) => {
      if (other !== opened) other.open = false;
    });
  }
  scrollOpenedAnswerToTop(opened, () => opened.open);
}, true);
let zoneLibraryRequest;
let previewLibraryRequest;
const practicalEnergies = /* @__PURE__ */ new Set([4, 7, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22]);
function loadPracticalGuidance(birth, energy, chapter) {
  if (!practicalEnergies.has(energy)) return Promise.resolve(null);
  return readProJson("guidance", birth, { energy, chapter }).catch(() => null);
}
function loadZoneLibrary() {
  if (!zoneLibraryRequest) {
    zoneLibraryRequest = fetch("pro/zones.json?v=7").then((response) => {
      if (!response.ok) throw new Error("Не удалось загрузить обучающие зоны");
      return response.json();
    }).then((source) => {
      if (!Array.isArray(source.zones) || source.zones.length !== 13 || source.zones.some((zone) => !zone.reading || zone.points.some((key) => {
        var _a2;
        return !((_a2 = zone.reading.roles) == null ? void 0 : _a2[key]);
      }))) {
        throw new Error("Неполная база обучающих зон");
      }
      return source.zones;
    }).catch((err) => {
      zoneLibraryRequest = null;
      throw err;
    });
  }
  return zoneLibraryRequest;
}
function loadPreviewLibrary() {
  if (!previewLibraryRequest) {
    previewLibraryRequest = fetch("pro/point-previews.json?v=2").then((response) => {
      if (!response.ok) throw new Error("Не удалось загрузить короткие подсказки");
      return response.json();
    }).then((source) => {
      if (Object.keys(source.energies || {}).length !== 22 || Object.keys(source.titles || {}).length !== 31 || Object.keys(source.details || {}).length !== 31) {
        throw new Error("База коротких подсказок неполная");
      }
      return source;
    }).catch((error2) => {
      previewLibraryRequest = null;
      throw error2;
    });
  }
  return previewLibraryRequest;
}
const category = {
  impression: "Личность",
  trueSelf: "Личность",
  growth: "Личность",
  character: "Личность",
  parentsPain: "Семья и род",
  familyError: "Семья и род",
  trueLove: "Любовь",
  partner: "Любовь",
  moneyBlock: "Деньги",
  moneyFlow: "Деньги",
  earning: "Деньги",
  energyLeak: "Состояние",
  health: "Состояние",
  lifeLesson: "Уроки жизни"
};
function element(tag, text, className) {
  const node = document.createElement(tag);
  if (text != null) node.textContent = text;
  if (className) node.className = className;
  return node;
}
function paragraph(text, className) {
  return element("p", text, className);
}
function appendParagraph(parent, text, className) {
  if (text) parent.append(paragraph(text, className));
}
function svgElement(tag, attributes) {
  const node = document.createElementNS(namespace, tag);
  Object.entries(attributes || {}).forEach(([key, value]) => node.setAttribute(key, String(value)));
  return node;
}
const { hidePointPreview, hideZonePreview, clearZone, renderZones, renderDiagram } = createProDiagram({
  getCurrent: () => current,
  diagram,
  zoneButtons,
  questionButtons,
  element,
  svgElement,
  onSelectQuestion: (key, scroll) => selectQuestion(key, scroll),
  onOpenPoint: (key) => openPointDetail(key),
  onSelectZone: (zone, scroll) => renderZoneReading(zone, scroll)
});
const karmicHome = karmic.parentElement;
const karmicHomeNext = karmic.nextSibling;
const karmicPreview = element("button", null, "pro-point-preview pro-zone-preview inline pro-karmic-preview");
karmicPreview.id = "pro-karmic-preview";
karmicPreview.type = "button";
karmicPreview.hidden = true;
karmicPreview.setAttribute("aria-label", "Открыть полный разбор кармических программ");
const karmicInline = element("section", null, "pro-zone-reading pro-karmic-inline-reading");
karmicInline.id = "pro-karmic-inline-reading";
karmicInline.hidden = true;
karmicInline.setAttribute("aria-label", "Полный разбор кармических программ");
const karmicInlineHead = element("div", null, "pro-zone-reading-header");
const karmicInlineTitles = element("div");
karmicInlineTitles.append(element("p", "ВАША МАТРИЦА · РАЗБОР СФЕРЫ", "pro-eyebrow"));
karmicInlineTitles.append(element("h3", "Кармические программы"));
const closeKarmicButton = element("button", "Закрыть", "pro-zone-reading-close");
closeKarmicButton.type = "button";
closeKarmicButton.setAttribute("aria-label", "Закрыть разбор кармических программ");
karmicInlineHead.append(karmicInlineTitles, closeKarmicButton);
karmicInline.append(karmicInlineHead);
function karmicTopicButton() {
  return zoneButtons.querySelector('button[data-karmic="true"]');
}
function hideKarmicPreview() {
  karmicPreview.hidden = true;
  karmicPreview.remove();
}
function closeKarmicInline({ restoreFocus = false } = {}) {
  hideKarmicPreview();
  if (karmic.parentNode !== karmicHome) {
    karmicHome.insertBefore(karmic, karmicHomeNext);
  }
  karmicHome.hidden = false;
  karmicInline.hidden = true;
  karmicInline.remove();
  const button = karmicTopicButton();
  if (button) {
    button.setAttribute("aria-expanded", "false");
    button.setAttribute("aria-controls", "pro-karmic-preview");
    if (restoreFocus) button.focus();
  }
}
function showKarmicPreview(button) {
  closeKarmicInline();
  clearZone();
  hidePointPreview();
  hideZonePreview();
  karmicPreview.replaceChildren();
  karmicPreview.append(element("span", "ВЫБРАННАЯ СФЕРА", "pro-point-preview-eyebrow"));
  karmicPreview.append(element("strong", "Кармические программы", "pro-point-preview-title"));
  const matrix = current == null ? void 0 : current.matrix;
  if (matrix == null ? void 0 : matrix.tail) {
    const code = [matrix.tail.first, matrix.tail.second, matrix.bottom].join("-");
    karmicPreview.append(element("span", "Ваш кармический хвост: " + code, "pro-zone-preview-values"));
  }
  karmicPreview.append(element("span", "Узнайте, какие программы проявляются в вашей матрице, где они повторяются и как с ними работать.", "pro-point-preview-excerpt"));
  karmicPreview.append(element("span", "Открыть разбор ↓", "pro-point-preview-next"));
  button.after(karmicPreview);
  karmicPreview.hidden = false;
  button.setAttribute("aria-expanded", "true");
}
function openKarmicInline() {
  const button = karmicTopicButton();
  if (!button || !current) return;
  hideKarmicPreview();
  clearZone();
  hideZonePreview();
  if (!hasPaidAccess()) {
    karmicInline.replaceChildren(karmicInlineHead, makePaywallLock("Кармические программы"));
    button.after(karmicInline);
    karmicInline.hidden = false;
    scrollOpenedAnswerToTop(karmicInline, () => !karmicInline.hidden);
    return;
  }
  karmicInline.append(karmic);
  karmicHome.hidden = true;
  button.after(karmicInline);
  karmicInline.hidden = false;
  button.setAttribute("aria-expanded", "true");
  button.setAttribute("aria-controls", "pro-karmic-inline-reading");
  scrollOpenedAnswerToTop(karmicInline, () => !karmicInline.hidden);
}
karmicPreview.addEventListener("click", openKarmicInline);
closeKarmicButton.addEventListener("click", () => closeKarmicInline({ restoreFocus: true }));
zoneButtons.addEventListener("click", (event) => {
  const specialButton = event.target.closest('button[data-karmic="true"]');
  if (specialButton) {
    if (!current) return;
    if (karmicPreview.isConnected || karmicInline.isConnected) {
      closeKarmicInline();
    } else {
      showKarmicPreview(specialButton);
    }
    return;
  }
  if (event.target.closest("button[data-zone]")) closeKarmicInline();
});
diagram.addEventListener("click", (event) => {
  if (event.target.closest(".pro-sector-tag, .pro-node")) closeKarmicInline();
}, true);
document.addEventListener("keydown", (event) => {
  if (event.key === "Escape" && (karmicPreview.isConnected || karmicInline.isConnected)) {
    closeKarmicInline({ restoreFocus: true });
  }
});
(_d = document.querySelector('a[href="#pro-karmic-title"]')) == null ? void 0 : _d.addEventListener("click", () => closeKarmicInline());
let schoolClientPdf = null;
let schoolClientPdfLoading = null;
const getSchoolClientPdf = () => {
  if (!schoolClientMode) return Promise.reject(new Error("Режим школы не активен"));
  if (schoolClientPdf) return Promise.resolve(schoolClientPdf);
  if (!schoolClientPdfLoading) {
    schoolClientPdfLoading = import("/pro/school/client-pdf.js?v=2").then(({ createSchoolClientPdf }) => {
      schoolClientPdf = createSchoolClientPdf();
      return schoolClientPdf;
    }).catch((error2) => {
      schoolClientPdfLoading = null;
      throw error2;
    });
  }
  return schoolClientPdfLoading;
};
if (schoolClientMode) {
  const schoolPdfStyles = document.createElement("link");
  schoolPdfStyles.rel = "stylesheet";
  schoolPdfStyles.href = "pro/school/client-pdf.css?v=2";
  document.head.append(schoolPdfStyles);
}
const { invalidateFullPdf, createFullReportPdfButton } = createFullReportPdfController({
  getReport: () => (current == null ? void 0 : current.pdfReport) || null,
  reading: pdfButtons,
  extendContent: buildProPdfChapters,
  buttonClass: "pro-pdf-button",
  beforeDownload: schoolClientMode ? async () => (await getSchoolClientPdf()).beforeDownload() : null,
  customizeDocument: schoolClientMode ? async (documentDefinition) => {
    return (await getSchoolClientPdf()).customizeDocument(documentDefinition);
  } : null
});
function renderQuestions(definitions) {
  const frag = document.createDocumentFragment();
  definitions.forEach((definition) => {
    const card = element("div", null, "pro-question-item");
    const button = element("button");
    button.type = "button";
    button.id = "pro-question-" + definition.key;
    button.dataset.question = definition.key;
    button.setAttribute("aria-pressed", "false");
    button.setAttribute("aria-expanded", "false");
    button.setAttribute("aria-controls", "pro-answer-" + definition.key);
    card.classList.toggle("pro-question-free", definition.key === FREE_PRO_TOPIC);
    button.append(element(
      "small",
      "ЧИСЛО " + definition.energy + (definition.key === FREE_PRO_TOPIC ? " · БЕСПЛАТНО" : "")
    ));
    button.append(element("span", definition.title));
    const panel = element("article", null, "pro-answer");
    panel.id = "pro-answer-" + definition.key;
    panel.hidden = true;
    panel.setAttribute("role", "region");
    panel.setAttribute("aria-labelledby", button.id);
    panel.setAttribute("aria-live", "polite");
    button.addEventListener("click", () => selectQuestion(definition.key, false));
    card.append(button, panel);
    frag.append(card);
  });
  questionButtons.replaceChildren(frag);
  if (compactQuestions && questionButtons.parentElement !== compactQuestions) {
    compactQuestions.append(questionButtons);
  }
}
function authorChapterTag(title) {
  const t = title.toLowerCase().replaceAll("ё", "е");
  if (t.startsWith("что это значит")) return ["meaning"];
  if (t.startsWith("в чем ваша сила")) return ["meaning", "plus"];
  if (t.startsWith("как проявляется в плюсе")) return ["plus"];
  if (t.startsWith("где вы сами себе") || t.startsWith("где уходит в минус") || t.startsWith("в минусе")) return ["shadow", "limits"];
  if (t.startsWith("главный запрет")) return ["limits"];
  if (t.startsWith("что жизнь будет")) return ["cost"];
  if (t.startsWith("что начнет приходить")) return ["plus", "reward"];
  if (t.startsWith("где вы путаете")) return ["dilemma"];
  if (t.startsWith("как перестать терять силы")) return ["resource"];
  if (t.startsWith("что делать")) return ["action", "resource"];
  if (t.startsWith("какой уровень жизни") || t.startsWith("стратегия на будущее")) return ["future"];
  if (t.startsWith("в плюсе")) return ["plus", "reward"];
  return ["meaning"];
}
function authorParagraphTags(text, index, total) {
  const t = text.toLowerCase().replaceAll("ё", "е");
  if (t.startsWith("что это значит")) return ["meaning", "plus"];
  if (t.startsWith("в плюсе")) return ["plus", "reward"];
  if (t.startsWith("в минусе")) return ["shadow", "limits"];
  if (t.startsWith("что делать")) return ["action", "resource"];
  if (t.startsWith("стратегия") || t.startsWith("главная точка роста")) return ["future", "action"];
  if (t.startsWith("но ") || t.startsWith("однако ") || t.startsWith("главная потеря")) return ["shadow", "dilemma", "limits"];
  if (index === 0) return ["meaning", "plus"];
  if (index === total - 1) return ["future", "action", "reward"];
  if (index === 1) return ["plus", "dilemma"];
  if (index === 2) return ["shadow", "limits"];
  return ["action", "resource", "cost"];
}
function authorChapters(paragraphs) {
  const texts = (paragraphs || []).filter(Boolean);
  const chapters = [];
  texts.forEach((text) => {
    const heading = text.length < 92 && !/[.!?…]$/.test(text) && !text.includes("\n");
    if (heading) chapters.push({ title: text, body: [], tags: authorChapterTag(text) });
    else {
      if (!chapters.length) chapters.push({ title: "Авторский текст", body: [], tags: ["meaning"] });
      chapters[chapters.length - 1].body.push(text);
    }
  });
  if (chapters.length <= 1 && texts.length >= 3) {
    const contents = chapters.flatMap((ch) => ch.body);
    const labels = ["Главная тема", "Как проявляется", "На что обратить внимание", "Практический ориентир", "Перспектива"];
    return contents.map((text, index) => ({
      title: labels[Math.min(index, labels.length - 1)],
      body: [text],
      tags: authorParagraphTags(text, index, contents.length)
    }));
  }
  return chapters;
}
function appendAuthorChapter(target, chapter) {
  target.append(element("h5", chapter.title, "pro-inline-reading-subheading"));
  chapter.body.forEach((item) => target.append(paragraph(item)));
}
// Short previews use the approved paragraphs from the entire source, not a second text bank.
// Revision indices refer to the current authored revision; the regression test checks them against the previous text.
const POSITION_RECENT={"10":{"impression":[5,6],"trueSelf":[5,6],"growth":[5,6],"character":[5,6],"parentsPain":[5,6],"familyError":[5,6],"trueLove":[5,6],"partner":[5,6],"moneyBlock":[5,6],"moneyFlow":[5,6],"earning":[5,6],"energyLeak":[0,1,2,3],"health":[5,6,7],"lifeLesson":[5,6]},"12":{"impression":[4,6,7,8,10,11,12],"trueSelf":[4,6,7,8,9,10,11],"growth":[6,7,8,9,10,11],"character":[2,6,7,8,9,10,11],"parentsPain":[1,2,4,6,7,8,9,10,11],"familyError":[1,2,4,6,7,8,9,10,11],"trueLove":[1,6,7,8,9,10,11],"partner":[4,6,7,8,9,10,11],"moneyBlock":[2,6,7,8,9,10,11],"moneyFlow":[6,7,8,9,10,11],"earning":[4,6,7,8,9,10,11],"energyLeak":[3,6,7,8,9,10,11],"health":[2,6,7,8,9,10,11],"lifeLesson":[1,3,4,6,7,8,9,10,11]},"16":{"impression":[4,5,6,7,8,9,10,11],"trueSelf":[0,2,5,6,7,8,9,10,11],"growth":[5,6,7,8,9,10,11],"character":[4,5,6,7,8,9,10,11],"parentsPain":[4,5,6,7,8,9,10,11],"familyError":[5,6,7,8,9,10,11],"trueLove":[5,6,7,8,9,10,11],"partner":[0,4,5,6,7,8,9,10,11],"moneyBlock":[1,5,6,7,8,9,10,11],"moneyFlow":[5,6,7,8,9,10,11],"earning":[5,6,7,8,9,10,11],"energyLeak":[5,6,7,8,9,10,11],"health":[0,1,5,6,7,8,9,10,11],"lifeLesson":[3,5,6,7,8,9,10,11]},"17":{"impression":[0,1,3,5,6,7,8,9,10,11],"trueSelf":[5,6,7,8,9,10,11],"growth":[3,5,6,7,8,9,10,11],"character":[4,5,6,7,8,9,10,11],"parentsPain":[1,2,3,5,6,7,8,9,10,11],"familyError":[1,4,5,6,7,8,9,10,11],"trueLove":[0,3,5,6,7,8,9,10,11],"partner":[1,2,3,4,5,6,7,8,9,10,11],"moneyBlock":[5,6,7,8,9,10,11],"moneyFlow":[0,5,6,7,8,9,10,11],"earning":[3,5,6,7,8,9,10,11],"energyLeak":[0,4,5,6,7,8,9,10,11],"health":[2,4,5,6,7,8,9,10,11],"lifeLesson":[3,5,6,7,8,9,10,11]},"18":{"impression":[0,1,2,3,4,5,6,7,8,9],"trueSelf":[2,4,5,6,7,8,9,10],"growth":[4,5,6,7,8,9,10],"character":[1,2,4,5,6,7,8,9,10],"parentsPain":[1,3,4,5,6,7,8,9],"familyError":[3,4,5,6,7,8,9,10],"trueLove":[0,3,4,5,6,7,8,9],"partner":[3,4,5,6,7,8,9],"moneyBlock":[4,5,6,7,8,9,10],"moneyFlow":[4,5,6,7,8,9,10],"earning":[4,5,6,7,8,9,10],"energyLeak":[4,5,6,7,8,9,10],"health":[0,1,2,3,4,5,6,7,8,9],"lifeLesson":[0,2,4,5,6,7,8,9,10]},"19":{"impression":[3,4,5,6],"trueSelf":[1,4,5,6],"growth":[4,5,6],"character":[3,4,5,6],"parentsPain":[4,5,6],"familyError":[4,5,6],"trueLove":[4,5,6],"partner":[4,5,6],"moneyBlock":[4,5,6],"moneyFlow":[4,5,6],"earning":[4,5,6],"energyLeak":[4,5,6],"health":[4,5,6],"lifeLesson":[4,5,6]},"21":{"impression":[4,5,6,7,8,9,10],"trueSelf":[1,4,5,6,7,8,9,10],"growth":[4,5,6,7,8,9,10],"character":[4,5,6,7,8,9,10],"parentsPain":[0,3,4,5,6,7,8,9,10],"familyError":[1,4,5,6,7,8,9,10],"trueLove":[4,5,6,7,8,9,10],"partner":[4,5,6,7,8,9,10],"moneyBlock":[4,5,6,7,8,9,10],"moneyFlow":[4,5,6,7,8,9,10],"earning":[4,5,6,7,8,9,10],"energyLeak":[4,5,6,7,8,9,10],"health":[4,5,6,7,8,9,10],"lifeLesson":[3,4,5,6,7,8,9,10]}};
const POSITION_PINS={"10":{"energyLeak":[2]},"15":{"character":[1]},"19":{"impression":[3],"trueSelf":[1],"character":[3]}};
const POSITION_ROLES={"Как вы входите в любовь":["meaning","plus"],"Что вам важно в партнёре":["meaning","plus"],"Как вы проявляетесь перед людьми":["meaning","plus"],"Что дано от рождения":["meaning","plus"],"Ваш исходный дар":["meaning","plus"],"Как талант замечают люди":["meaning","plus"],"Что для вас естественно":["meaning","plus"],"На что вы опираетесь в мыслях":["meaning","plus"],"Главная рабочая опора":["meaning","plus"],"Как к вам приходят возможности":["plus","action"],"За что вам могут платить":["plus","action"],"За какой результат платят":["plus","action"],"Как находить клиентов и возможности":["plus","action"],"Как вы действуете и реализуетесь":["plus","action"],"Где отношения требуют равновесия":["shadow","limits","action"],"Как сохранять заработанное":["shadow","limits","action"],"Где энергия уходит незаметно":["shadow","limits","action"],"Как не потерять устойчивость":["shadow","limits","action"],"Ваша основная опора":["resource","action","plus"],"Что помогает внутренне восстановиться":["resource","action","plus"],"Что поддерживает изнутри":["resource","action","plus"],"Что идёт от мужской линии":["meaning","shadow"],"Что идёт от женской линии":["meaning","shadow"],"Правила, пришедшие по мужскому роду":["meaning","shadow"],"Привычки заботы по женскому роду":["meaning","shadow"],"Исток мужской линии":["meaning","shadow"],"Исток женской линии":["meaning","shadow"],"Что закрепляется внутри":["meaning","shadow"],"Какие ожидания остались внутри":["meaning","shadow"],"Главный повторяющийся урок":["shadow","meaning","cost"],"Как сценарий закрепляется":["shadow","meaning","cost"],"С чего начинается повторение":["shadow","meaning","cost"],"Как мужская линия проявляется в делах":["shadow","meaning","cost"],"Как женская линия влияет на выбор":["shadow","meaning","cost"],"Как родовые правила становятся поступками":["shadow","meaning","cost"],"Что вы переносите в свою семью":["shadow","meaning","cost"],"Как эта модель становится видимой":["shadow","meaning","cost"],"Что видно в семейных поступках":["shadow","meaning","cost"],"Какой урок важно пройти":["meaning","future","action"],"На чём всё соединяется":["meaning","future","action"],"К чему вы возвращаетесь":["meaning","future","action"],"С чего начинается ваше развитие":["meaning","future","action"],"Ваш собственный выбор":["meaning","future","action"],"Где начинается ваш личный выбор":["meaning","future","action"],"Что помогает таланту раскрыться":["action","resource","future"],"Что помогает выйти в плюс":["action","resource","future"],"Что укрепить сначала":["action","resource","future"],"Где можно изменить привычку":["action","resource","future"],"Что можно переосмыслить":["action","resource","future"],"К какому результату двигаться":["future","action","plus"],"Как закрепить успех":["future","action","plus"],"Как изменение проявится в жизни":["future","action","plus"],"Как родовая тема влияет на реализацию":["future","action","plus"],"Как новые правила становятся привычкой":["future","action","plus"],"Что вы несёте дальше":["future","action","plus"],"Куда вести свои способности":["future","action","plus"]};
const POSITION_DEFAULTS={"impression":["meaning","plus","shadow"],"trueSelf":["meaning","plus","future"],"growth":["action","future","plus"],"character":["plus","shadow","action"],"parentsPain":["meaning","shadow","action"],"familyError":["shadow","meaning","action"],"trueLove":["meaning","plus","shadow"],"partner":["meaning","plus","limits"],"moneyBlock":["shadow","cost","action"],"moneyFlow":["action","plus","future"],"earning":["plus","meaning","action"],"energyLeak":["shadow","resource","action"],"health":["resource","action","limits"],"lifeLesson":["meaning","action","future"]};
function positionIsHeading(text){return text.length<92&&!/[.!?…]$/.test(text)&&!text.includes("\n")}

function positionTags(text,heading,index,total,key){
 const t=text.toLowerCase().replace(/ё/g,"е"),h=heading.toLowerCase().replace(/ё/g,"е"),tags=new Set();
 const tag=(names)=>names.forEach(x=>tags.add(x));
 if(/^(что это значит|в чем ваша сила|авторский текст)/.test(h))tag(["meaning","plus"]);
 if(/^(как проявляется в плюсе|в плюсе|что начнет приходить)/.test(h))tag(["plus","reward"]);
 if(/^(где вы сами себе|где уходит в минус|в минусе|главный запрет|где вы путаете|что жизнь будет)/.test(h))tag(["shadow","limits","cost"]);
 if(/^(как перестать терять силы|что делать)/.test(h))tag(["action","resource"]);
 if(/^(какой уровень жизни|стратегия на будущее)/.test(h))tag(["future","action"]);
 if(/^(в плюсе|в силе|в сильном|ваша сила|ваш талант|вам (может быть )?(подход|близк|легче)|вы способны|вы умеете)/.test(t))tag(["plus","meaning"]);
 if(/^(но |однако |в минусе|тень|еще одна тень|главная потеря|в сложном|в теневом|особенно трудно|ваша ловушка|другая крайность|другой риск|еще один (блок|риск|источник)|возможна и противоположная)/.test(t))tag(["shadow","limits","cost"]);
 if(/^(ваш[аи]? (суть|настоящая суть|главная тема)|в символике|в вашем характере|для вас |вам может быть важно)/.test(t))tag(["meaning"]);
 if(/^(что делать|стратегия|вам (важно|полезно)|обратите внимание|попробуйте|выбирайте|не забывайте|не нужно|не стоит|зрелость|ваш рост|ваш урок)/.test(t))tag(["action","future"]);
 if(/восстанов|возвраща.{0,12} (сил|ресурс)|отдых|сохран.{0,12} (сил|ресурс)|опор/.test(t))tag(["resource"]);
 if(/(?:риск|опасност|неправот|ошибк|потер|истощ|утечк|уходят|зависим|манипуляц|сопротив|контрол|конфликт|агресси|стыд|страх|обид)/.test(t))tag(["shadow"]);
 if(/(?:шаг|попробуй|полезно|важно|проверь|оцени|обсужда|договор|выбира|различа)/.test(t))tag(["action"]);
 if(/(?:талант|способност|дар|умеете|мастерств|возможност|сильн.{0,8} сторон)/.test(t))tag(["plus"]);
 if(!tags.size||index===0)tag(["meaning"]);
 if(index===total-1)tag(["future","action"]);
 return [...tags];
}

function selectPositionReading(section,key,ctx,energy){
 let heading="",items=[];
 for(const [sourceIndex,text] of (section.paragraphs||[]).entries()){if(typeof text!=="string"||!text.trim())continue;if(positionIsHeading(text)){heading=text;continue}items.push({text,heading,sourceIndex,index:items.length})}
 if(!items.length)return [];
 for(const c of items)c.tags=positionTags(c.text,c.heading,c.index,items.length,key);
 const recentIds=new Set((POSITION_RECENT[energy]||{})[key]||[]),fresh=items.some(c=>recentIds.has(c.sourceIndex));
 const required=new Set(((POSITION_PINS[energy]||{})[key]||[]).filter(id=>items.some(c=>c.sourceIndex===id)));
 if(energy===10&&key==="energyLeak"&&ctx.title==="Где энергия уходит незаметно"&&items.some(c=>c.sourceIndex===0))required.add(0);
 const titles=Array.isArray(ctx.relatedTitles)&&ctx.relatedTitles.length?ctx.relatedTitles:[ctx.title];
 const variant=Math.max(0,Math.min(Number(ctx.variant)||0,titles.length-1));
 const average=items.reduce((sum,c)=>sum+c.text.length,0)/items.length;
 const size=Math.min(items.length,Math.max(required.size,titles.length>1?2:items.length>=5&&average<=340?3:2));
 const combos=[];function collect(start,chosen){if(chosen.length===size){if((!fresh||chosen.some(c=>recentIds.has(c.sourceIndex)))&&[...required].every(id=>chosen.some(c=>c.sourceIndex===id)))combos.push(chosen);return}for(let i=start;i<=items.length-(size-chosen.length);i++)collect(i+1,[...chosen,items[i]])}collect(0,[]);
 if(!combos.length)return items.slice(0,size);
 const used=new Set();let picked=combos[0];for(let ordinal=0;ordinal<=variant;ordinal++){
 const title=titles[ordinal]||ctx.title||"",focus=POSITION_ROLES[title]||POSITION_DEFAULTS[key]||["meaning","plus","action"];
 const keywords=title.toLowerCase().replace(/ё/g,"е").split(/[^а-яa-z]+/).filter(w=>w.length>=5&&!["вашего","вашему","помогает","начинается","становится","вашей","проявляется"].includes(w)).map(w=>w.slice(0,4));
 const ranked=combos.map((cs,i)=>{const all=new Set([].concat(...cs.map(c=>c.tags)));let score=focus.reduce((s,t,j)=>s+(all.has(t)?8-j*2:0),0);for(const c of cs){score+=focus.reduce((s,t,j)=>s+(c.tags.includes(t)?3-j*.5:0),0);if(recentIds.has(c.sourceIndex))score+=4;score+=Math.min(c.text.length,550)/550;const t=c.text.toLowerCase().replace(/ё/g,"е");score+=Math.min(3,keywords.filter(w=>t.includes(w)).length)*1.5}if(cs.length>1&&cs.every(c=>c.heading&&c.heading===cs[0].heading))score-=3;return {cs,i,score}}).sort((a,b)=>b.score-a.score||a.i-b.i);
 const best=ranked.find(r=>!used.has(r.i))||ranked[0];used.add(best.i);picked=best.cs;
 }
 return picked;
}
function appendPositionReading(target,section,definition,ctx,energy){
  const chapters=authorChapters(section.paragraphs);
  const selected=selectPositionReading(section,definition.key,ctx,energy);
  const chosen=selected.map((item,index)=>({
    title: index===0 ? "Главная тема" : item.tags.includes("shadow") && !item.tags.includes("action") ? "На что обратить внимание" : index===1 ? "Как проявляется" : "Практический ориентир",
    body:[item.text]
  }));
  target.append(element("p", "ЭНЕРГИЯ " + energy + " В ЭТОЙ ПОЗИЦИИ", "pro-eyebrow"));
  target.append(element("h4", ctx.title || section.title, "pro-inline-reading-title"));
  chosen.forEach((ch) => appendAuthorChapter(target, ch));
  if(ctx.question){
    target.append(element("h5","Вопрос для себя","pro-inline-reading-subheading"));
    target.append(paragraph(ctx.question,"pro-position-question"));
  }
  const original = element("details", null, "pro-position-original");
  original.append(element("summary", "Читать подробную трактовку целиком"));
  const all = element("div", null, "pro-position-original-text");
  all.append(element("h4", section.title || definition.title, "pro-inline-reading-title"));
  chapters.forEach((ch) => appendAuthorChapter(all, ch));
  original.append(all);
  target.append(original);
}
function loadInlineFullReading(target, key, pointEnergy = null, includeGuidance = true, positionContext = null) {
  const report = current;
  const definition = report == null ? void 0 : report.definitions.find((item) => item.key === key);
  if (!definition) return;
  const id = report.id;
  const energy = Number.isInteger(pointEnergy) ? pointEnergy : definition.energy;
  target.replaceChildren(paragraph("Открываю полный разбор…", "pro-muted"));
  return Promise.all([
    hasPaidAccess() ? loadProtectedFullReportSection(report.birth, { energy, key }) : key === FREE_PRO_TOPIC ? loadFreeImpression(energy) : Promise.reject(new Error("Платный раздел закрыт")),
    includeGuidance && hasPaidAccess() ? loadPracticalGuidance(report.birth, energy, key) : Promise.resolve(null)
  ]).then(([bank, guidance]) => {
    var _a2, _b2, _c2;
    if (!current || current.id !== id || !target.isConnected) return;
    const section = (_a2 = bank == null ? void 0 : bank.sections) == null ? void 0 : _a2[key];
    if (!((_b2 = section == null ? void 0 : section.paragraphs) == null ? void 0 : _b2.length)) throw new Error("Полный текст позиции не найден");
    const fragment = document.createDocumentFragment();
    if (positionContext) {
      appendPositionReading(fragment, section, definition, positionContext, energy);
    } else {
      fragment.append(element("p", "ПОЛНЫЙ РАЗБОР ПО ВАШЕЙ МАТРИЦЕ", "pro-eyebrow"));
      fragment.append(element("h4", section.title || definition.title, "pro-inline-reading-title"));
      section.paragraphs.filter(Boolean).forEach((text) => {
        fragment.append(isSubheading(text) ? element("h5", text, "pro-inline-reading-subheading") : paragraph(text));
      });
    }
    const practical = (_c2 = guidance == null ? void 0 : guidance.sections) == null ? void 0 : _c2[key];
    if ((practical == null ? void 0 : practical.action) && (practical == null ? void 0 : practical.result)) {
      fragment.append(element("h5", "Практика на ближайшие семь дней", "pro-inline-reading-subheading"));
      fragment.append(paragraph(practical.action));
      fragment.append(element("h5", "Как понять что энергия вышла в плюс", "pro-inline-reading-subheading"));
      fragment.append(paragraph(practical.result));
    }
    target.replaceChildren(fragment);
  }).catch((error2) => {
    if ((current == null ? void 0 : current.id) !== id || !target.isConnected) return;
    console.warn("Полная расшифровка точки:", error2);
    const position = target.closest(".pro-zone-reading-position");
    if (position) delete position.dataset.loaded;
    target.replaceChildren(paragraph("Не удалось загрузить полный текст. Проверьте интернет и откройте позицию ещё раз.", "pro-muted"));
  });
}
const additionalPointReadings = {
  leftOuter: "impression",
  leftNear: "character",
  rightOuter: "moneyBlock",
  rightCore: "moneyFlow"
};
function authoredPositionForPoint(key) {
  var _a2, _b2;
  if (!current) return null;
  const matches = current.zones.filter(
    (zone2) => {
      var _a3, _b3, _c2, _d2;
      return zone2.points.includes(key) && ((_b3 = (_a3 = zone2.reading) == null ? void 0 : _a3.authored) == null ? void 0 : _b3[key]) && ((_d2 = (_c2 = zone2.reading) == null ? void 0 : _c2.depth) == null ? void 0 : _d2[key]);
    }
  );
  const zone = matches.find((zone2) => {
    var _a3;
    return zone2.id === ((_a3 = current.activeZone) == null ? void 0 : _a3.id);
  }) || matches[0];
  if (!zone) return null;
  const authoredKey = zone.reading.authored[key];
  const related = zone.points.filter((item) => {
    var _a3;
    return ((_a3 = zone.reading.authored) == null ? void 0 : _a3[item]) === authoredKey;
  });
  return {
    key: authoredKey,
    title: (_a2 = zone.reading.roles[key]) == null ? void 0 : _a2.title,
    context: {
      ...zone.reading.depth[key],
      title: (_b2 = zone.reading.roles[key]) == null ? void 0 : _b2.title,
      variant: related.indexOf(key),
      relatedFocus: related.map((item) => zone.reading.depth[item].focus),
      relatedTitles: related.map((item) => zone.reading.roles[item] && zone.reading.roles[item].title)
    }
  };
}
function openPointDetail(key) {
  var _a2;
  if (!current || !pointDetails) return;
  const point = current.points.find((item) => item.key === key);
  if (!point) return;
  const energy = current.knowledge.energies[String(point.value)] || {};
  const position = authoredPositionForPoint(key);
  const authoredKey = (position == null ? void 0 : position.key) || point.topic || additionalPointReadings[key];
  const hasAuthoredText = Boolean(authoredKey && current.definitions.some((definition) => definition.key === authoredKey));
  const freeLeftPoint = !hasPaidAccess() && key === FREE_PRO_POINT && authoredKey === FREE_PRO_TOPIC;
  if (zoneReading && !zoneReading.hidden) {
    zoneReading.hidden = true;
    zoneReading.replaceChildren();
  }
  pointDetails.replaceChildren();
  const head = element("div", null, "pro-point-details-header");
  const heading = element("div");
  heading.append(element("p", "ПОДРОБНЫЙ РАЗБОР ТОЧКИ", "pro-eyebrow"));
  heading.append(element("h3", freeLeftPoint ? "Как видят вас другие" : (position == null ? void 0 : position.title) || current.previews.titles[key] || point.label));
  const close = element("button", "Закрыть", "pro-point-details-close");
  close.type = "button";
  close.setAttribute("aria-label", "Закрыть подробный разбор точки");
  close.addEventListener("click", () => {
    pointDetails.hidden = true;
    pointDetails.replaceChildren();
  });
  head.append(heading, close);
  pointDetails.append(head);
  const chips = element("div", null, "pro-chips");
  chips.append(element("span", "Энергия " + point.value));
  if (energy.name) chips.append(element("span", energy.name));
  pointDetails.append(chips);
  if (!hasPaidAccess() && !freeLeftPoint) {
    pointDetails.append(makePaywallLock("Разбор точки: " + ((position == null ? void 0 : position.title) || current.previews.titles[key] || point.label)));
    pointDetails.hidden = false;
    scrollOpenedAnswerToTop(pointDetails, () => !pointDetails.hidden);
    return;
  }
  if (hasAuthoredText) {
    const full = element("section", null, "pro-inline-full-reading");
    pointDetails.append(full);
    loadInlineFullReading(full, authoredKey, point.value, false, freeLeftPoint ? null : (position == null ? void 0 : position.context) || null);
  } else {
    const detail = (_a2 = current.previews.details) == null ? void 0 : _a2[key];
    pointDetails.append(paragraph((detail == null ? void 0 : detail.meaning) || "Расшифровка этой точки пока не подключена.", "pro-muted"));
  }
  pointDetails.hidden = false;
  scrollOpenedAnswerToTop(pointDetails, () => !pointDetails.hidden);
}
(_e = document.querySelector("#pro-free-impression")) == null ? void 0 : _e.addEventListener("click", () => {
  if (!current) return;
  hidePointPreview();
  hideZonePreview();
  clearZone();
  openPointDetail(FREE_PRO_POINT);
});
function renderZoneReading(zone, shouldScroll = true) {
  if (!zoneReading || !current) return;
  zoneReading.replaceChildren();
  if (!zone) {
    zoneReading.hidden = true;
    return;
  }
  if (pointDetails) {
    pointDetails.hidden = true;
    pointDetails.replaceChildren();
  }
  if (selectedZoneFrom === "picker") {
    const selected = zoneButtons.querySelector('button[data-zone="' + zone.id + '"]');
    if (selected) {
      const buttons = [...zoneButtons.querySelectorAll(".pro-zone-button")];
      const index = buttons.indexOf(selected);
      const rowEnd = index >= 0 && index % 2 === 0 ? buttons[index + 1] || selected : selected;
      rowEnd.after(zoneReading);
    } else {
      zoneReadingHome.before(zoneReading);
    }
  } else {
    zoneReadingHome.before(zoneReading);
  }
  const { reading } = zone;
  const positions = zone.points.map((key) => current.points.find((point) => point.key === key)).filter(Boolean);
  if (!hasPaidAccess()) {
    zoneReading.append(element("h3", zone.title));
    zoneReading.append(paragraph("Ваши числа: " + positions.map((point) => point.value).join(" · "), "pro-paid-zone-values"));
    zoneReading.append(makePaywallLock("Подробный разбор сферы «" + zone.title + "»"));
    zoneReading.hidden = false;
    if (shouldScroll) scrollOpenedAnswerToTop(zoneReading, () => !zoneReading.hidden);
    return;
  }
  const top = element("div", null, "pro-zone-reading-header");
  const heading = element("div");
  heading.append(element("p", "ВАША МАТРИЦА · РАЗБОР СФЕРЫ", "pro-eyebrow"));
  const title = element("h3", zone.title);
  title.id = "pro-zone-reading-title";
  heading.append(title);
  const close = element("button", "Закрыть", "pro-zone-reading-close");
  close.type = "button";
  close.setAttribute("aria-label", "Закрыть разбор выбранной сферы");
  close.addEventListener("click", () => {
    zoneReading.hidden = true;
    zoneReading.replaceChildren();
    current.activeZone = null;
    hidePointPreview();
    renderZones(current.zones);
    renderDiagram(current.points);
  });
  top.append(heading, close);
  zoneReading.append(top);
  zoneReading.style.setProperty("--reading-color", zone.color);
  zoneReading.append(paragraph(reading.lead, "pro-zone-reading-lead"));
  zoneReading.append(element("h4", "Что говорят выделенные энергии"));
  const list = element("div", null, "pro-zone-reading-points");
  positions.forEach((point) => {
    var _a2, _b2;
    const role = reading.roles[point.key];
    if (!role) return;
    const energy = current.knowledge.energies[String(point.value)] || {};
    const card = element("details", null, "pro-zone-reading-position");
    const line = element("summary", null, "pro-zone-reading-position-head");
    line.append(element("span", String(point.value), "pro-zone-reading-number"));
    const labels = element("span", null, "pro-zone-reading-position-labels");
    labels.append(element("strong", role.title));
    labels.append(element("small", energy.name ? "Энергия " + point.value + " · " + energy.name : "Энергия " + point.value));
    line.append(labels);
    card.append(line);
    const content = element("div", null, "pro-zone-reading-position-content");
    const authoredKey = (_a2 = reading.authored) == null ? void 0 : _a2[point.key];
    const lens = (_b2 = reading.depth) == null ? void 0 : _b2[point.key];
    if (authoredKey && lens && current.definitions.some((definition) => definition.key === authoredKey)) {
      const full = element("section", null, "pro-inline-full-reading");
      content.append(full);
      card.addEventListener("toggle", () => {
        if (card.open && !card.dataset.loaded) {
          card.dataset.loaded = "true";
          const related = zone.points.filter((key) => {
            var _a3;
            return ((_a3 = reading.authored) == null ? void 0 : _a3[key]) === authoredKey;
          });
          const variant = related.indexOf(point.key);
          const relatedFocus = related.map((key) => reading.depth[key].focus);
          const relatedTitles = related.map((key) => reading.roles[key] && reading.roles[key].title);
          loadInlineFullReading(full, authoredKey, point.value, false, { ...lens, title: role.title, variant, relatedFocus, relatedTitles });
        }
      });
    } else {
      content.append(paragraph("Для этой точки подробный авторский текст пока не подключён.", "pro-muted"));
    }
    card.append(content);
    card.addEventListener("toggle", () => {
      if (!card.open) return;
      list.querySelectorAll(".pro-zone-reading-position[open]").forEach((other) => {
        if (other !== card) other.open = false;
      });
    });
    list.append(card);
  });
  zoneReading.append(list);
  zoneReading.hidden = false;
  if (shouldScroll) {
    const id = current.id;
    scrollOpenedAnswerToTop(zoneReading, () => {
      var _a2;
      return (current == null ? void 0 : current.id) === id && ((_a2 = current.activeZone) == null ? void 0 : _a2.id) === zone.id && !zoneReading.hidden;
    });
  }
}
function isSubheading(text) {
  if (text.length > 68 || text.includes("\n")) return false;
  return /^(Что это значит|Как проявляется|Где уходит|Что делать|Чего не делать|Стратегия|В плюсе|В минусе|Главный совет|Ваши сильные|Ваши слабые|Как включить|Где легче|Какой уровень жизни вам положен)/i.test(text) && !/[.!?]$/.test(text);
}
function scrollToSelectedQuestion(id, key, button) {
  scrollOpenedAnswerToTop(button.parentElement, () => (current == null ? void 0 : current.id) === id && current.selected === key && button.isConnected);
}
async function selectQuestion(key, scroll = false) {
  var _a2, _b2, _c2, _d2;
  if (!current) return;
  const definition = current.definitions.find((item) => item.key === key);
  if (!definition) return;
  const button = Array.from(questionButtons.querySelectorAll("button[data-question]")).find((item) => item.dataset.question === key);
  const answer = (_a2 = button == null ? void 0 : button.parentElement) == null ? void 0 : _a2.querySelector(".pro-answer");
  if (!button || !answer) return;
  if (!hasPaidAccess() && key !== FREE_PRO_TOPIC) {
    const next = current.selected === key ? null : key;
    current.selected = next;
    questionButtons.querySelectorAll(".pro-question-item").forEach((card) => {
      const trigger = card.querySelector("button[data-question]");
      const panel = card.querySelector(".pro-answer");
      const open = trigger.dataset.question === next;
      card.classList.toggle("expanded", open);
      trigger.setAttribute("aria-expanded", String(open));
      trigger.setAttribute("aria-pressed", String(open));
      panel.hidden = !open;
    });
    if (next) {
      answer.replaceChildren(makePaywallLock("Ответ «" + definition.title + "»"));
      scrollToSelectedQuestion(current.id, key, button);
    }
    return;
  }
  const id = current.id;
  const request = ++answerRequestId;
  const alreadyOpen = current.selected === key;
  current.selected = alreadyOpen && !scroll ? null : key;
  questionButtons.querySelectorAll(".pro-question-item").forEach((card) => {
    const trigger = card.querySelector("button[data-question]");
    const panel = card.querySelector(".pro-answer");
    const open = trigger.dataset.question === current.selected;
    card.classList.toggle("expanded", open);
    trigger.setAttribute("aria-expanded", String(open));
    trigger.setAttribute("aria-pressed", String(open));
    panel.hidden = !open;
    if (!open) panel.setAttribute("aria-busy", "false");
  });
  if (current.selected !== key) return;
  scrollToSelectedQuestion(id, key, button);
  if (alreadyOpen) return;
  answer.setAttribute("aria-busy", "true");
  answer.replaceChildren(paragraph("Загружаю подробную расшифровку…", "pro-muted"));
  try {
    const [bank, practicalGuidance] = await Promise.all([
      hasPaidAccess() ? loadProtectedFullReportSection(current.birth, definition) : loadFreeImpression(definition.energy),
      hasPaidAccess() ? loadPracticalGuidance(current.birth, definition.energy, definition.key) : Promise.resolve(null)
    ]);
    if (!current || current.id !== id || current.selected !== key || answerRequestId !== request) return;
    const source = (_b2 = bank == null ? void 0 : bank.sections) == null ? void 0 : _b2[key];
    if (!((_c2 = source == null ? void 0 : source.paragraphs) == null ? void 0 : _c2.length)) throw new Error("Нет описания этой позиции");
    answer.replaceChildren();
    answer.append(paragraph("ОТВЕТ ПО ВАШЕЙ МАТРИЦЕ", "pro-eyebrow"));
    answer.append(element("h3", source.title || definition.title));
    const chips = element("div", null, "pro-chips");
    chips.append(element("span", "Энергия " + definition.energy));
    chips.append(element("span", "Тема: " + (category[key] || "Расшифровка")));
    const energy = current.knowledge.energies[String(definition.energy)];
    if (energy == null ? void 0 : energy.name) chips.append(element("span", energy.name));
    answer.append(chips);
    source.paragraphs.filter(Boolean).forEach((text) => {
      answer.append(isSubheading(text) ? element("h4", text, "pro-paragraph-title") : paragraph(text));
    });
    const practical = (_d2 = practicalGuidance == null ? void 0 : practicalGuidance.sections) == null ? void 0 : _d2[key];
    if ((practical == null ? void 0 : practical.action) && (practical == null ? void 0 : practical.result)) {
      answer.append(element("h4", "Практика на ближайшие семь дней", "pro-paragraph-title"));
      answer.append(paragraph(practical.action));
      answer.append(element("h4", "Как понять что энергия вышла в плюс", "pro-paragraph-title"));
      answer.append(paragraph(practical.result));
    }
    answer.setAttribute("aria-busy", "false");
  } catch (err) {
    if (!current || current.id !== id || current.selected !== key || answerRequestId !== request) return;
    answer.setAttribute("aria-busy", "false");
    answer.replaceChildren(paragraph("Не удалось загрузить расшифровку. Проверьте соединение и попробуйте выбрать вопрос снова.", "pro-muted"));
  }
}
async function renderPurpose(matrix) {
  if (!purpose) return;
  if (!hasPaidAccess()) {
    purpose.replaceChildren(element("h2", "Ваше предназначение"));
    [
      ["Личное предназначение", matrix.purpose.personal],
      ["Социальное предназначение", matrix.purpose.social],
      ["Общее предназначение", matrix.purpose.general],
      ["Планетарное предназначение", matrix.purpose.planetary]
    ].forEach(([name, number]) => {
      const row = element("div", null, "pro-paid-purpose-row");
      row.append(element("span", name + " · " + number));
      row.append(element("span", "🔒"));
      purpose.append(row);
    });
    purpose.append(makePaywallLock("Расшифровка вашего предназначения"));
    return;
  }
  const id = current == null ? void 0 : current.id;
  purpose.replaceChildren(paragraph("Подбираю персональные трактовки предназначения…", "pro-muted"));
  const readings = await loadPurposeReadings(current.birth);
  if (!current || current.id !== id) return;
  purpose.replaceChildren();
  const headline = element("h2", "Ваше предназначение");
  purpose.append(headline);
  purpose.append(paragraph("Сначала личные задачи и место среди людей. Затем общий жизненный путь. Каждое число рассчитано по вашей матрице.", "pro-muted"));
  const descriptions = [
    { label: "Личное предназначение", number: matrix.purpose.personal, scope: "personal" },
    { label: "Социальное предназначение", number: matrix.purpose.social, scope: "social" },
    { label: "Общее предназначение", number: matrix.purpose.general, scope: "general" },
    { label: "Планетарное предназначение", number: matrix.purpose.planetary, scope: "planetary" }
  ];
  descriptions.forEach(({ label, number, scope }) => {
    const card = element("details", null, "pro-purpose-card");
    card.append(element("summary", label + " - энергия " + number));
    card.append(paragraph(getPurposeReading(readings, scope, number), "pro-purpose-reading"));
    purpose.append(card);
  });
}
function markKarmicNodes(matches) {
  hidePointPreview();
  const keys = new Set((matches || []).flatMap((match) => match.nodes || []));
  diagram.querySelectorAll(".pro-node").forEach((node) => {
    node.classList.toggle("pro-karmic-highlight", keys.has(node.dataset.nodeKey));
  });
  diagram.scrollIntoView({
    behavior: window.matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth",
    block: "center"
  });
}
const karmicTripleKey = (values) => [...values].sort((a, b) => a - b).join("-");
const countLabel = (count) => count === 1 ? "1 раз" : count >= 2 && count <= 4 ? count + " раза" : count + " раз";
function formatTailSummary(summary, name, code, count) {
  summary.replaceChildren(element("span", "История души · Кармический хвост", "pro-karma-tail-label"));
  if (name) summary.append(element("span", name, "pro-karma-tail-name"));
  summary.append(element("span", code + " · " + countLabel(count), "pro-karma-tail-meta"));
}
function compactKarmicList(tailCount = 1) {
  var _a2;
  const original = Array.from(karmic.children);
  const codeText = karmic.querySelector(".pro-karmic-current-code");
  const tailCode = (codeText == null ? void 0 : codeText.textContent.replace(/^Кармический хвост\s*/, "").trim()) || "";
  const tailCard = original.find(
    (node) => {
      var _a3;
      return ((_a3 = node.matches) == null ? void 0 : _a3.call(node, "details.pro-karma-card")) && node.querySelector(":scope > summary > .pro-karma-tail-label");
    }
  );
  if (tailCard) {
    codeText == null ? void 0 : codeText.remove();
  } else if (codeText) {
    const missing = element("details", null, "pro-karma-card");
    const missingSummary = element("summary");
    formatTailSummary(missingSummary, "", tailCode, tailCount);
    missing.append(missingSummary);
    const noDescription = Array.from(karmic.children).find((node) => {
      var _a3;
      return ((_a3 = node.matches) == null ? void 0 : _a3.call(node, "p.pro-muted")) && node.textContent.includes("Для этого хвоста подробный текст");
    });
    if (noDescription) missing.append(noDescription);
    codeText.replaceWith(missing);
  }
  const separator = Array.from(karmic.children).find(
    (node) => node.tagName === "H3" && node.textContent === "Другие программы по сферам жизни"
  );
  if (separator) {
    const explanation = separator.nextElementSibling;
    const firstProgram = explanation == null ? void 0 : explanation.nextElementSibling;
    if ((explanation == null ? void 0 : explanation.matches("p.pro-muted")) && (firstProgram == null ? void 0 : firstProgram.matches("details.pro-karma-card"))) {
      (_a2 = firstProgram.querySelector(":scope > summary")) == null ? void 0 : _a2.after(explanation);
    }
    separator.remove();
  }
  const list = element("div", null, "pro-karma-list");
  list.setAttribute("role", "group");
  list.setAttribute("aria-label", "Кармический хвост и программы");
  list.append(...Array.from(karmic.children));
  list.addEventListener("toggle", (event) => {
    if (!event.target.open || event.target.parentElement !== list) return;
    Array.from(list.children).forEach((item) => {
      if (item !== event.target && item.tagName === "DETAILS" && item.open) item.open = false;
    });
  }, true);
  list.querySelectorAll(":scope > details > summary").forEach((summary) => {
    summary.title = summary.querySelector(".pro-karma-tail-label") ? Array.from(summary.children).map((node) => node.textContent).join(" · ") : summary.textContent;
  });
  karmic.append(list);
}
function renderKarmic(matrix, { programs: programsBank, tails: tailsBank, deepening, count }) {
  var _a2, _b2, _c2, _d2, _e2;
  karmic.replaceChildren();
  const tailValues = [matrix.tail.first, matrix.tail.second, matrix.bottom];
  const code = tailValues.join("-");
  if (Number.isInteger(count)) {
    karmic.append(paragraph("Ваш кармический хвост: " + code, "pro-karmic-current-code"));
    karmic.append(paragraph("Найдено кармических программ: " + count, "pro-muted"));
    karmic.append(makePaywallLock("Подробные кармические трактовки"));
    return;
  }
  const tail = findKarmicTail(matrix, tailsBank);
  const programs = findKarmicPrograms(matrix, programsBank);
  const tailKey = karmicTripleKey(tailValues);
  const tailPlaces = getMatrixTriples(matrix).filter((item) => karmicTripleKey(item.values) === tailKey);
  karmic.append(paragraph("Кармический хвост " + code, "pro-karmic-current-code"));
  function card(title, source, guidance, locations = [], isTail = false) {
    const details = element("details", null, "pro-karma-card");
    const summary = element("summary", title);
    details.append(summary);
    if (locations.length) {
      const jump = element("button", "Показать точки на матрице", "pro-karmic-jump");
      jump.type = "button";
      jump.addEventListener("click", () => markKarmicNodes(locations));
      details.append(jump);
    }
    if (Array.isArray(guidance == null ? void 0 : guidance.approvedReading) && guidance.approvedReading.length === 5) {
      guidance.approvedReading.forEach((part) => {
        details.append(element("h4", part.title));
        String(part.text || "").split(/\n\s*\n/).filter(Boolean).forEach((text) => {
          details.append(paragraph(text.trim()));
        });
      });
      return details;
    }
    (source.parts || []).forEach((part) => {
      details.append(element("h4", part.title));
      details.append(paragraph(part.text));
    });
    const sections = [
      ["origins", "Другие возможные истории происхождения"],
      ["minus", "Как программа уводит жизнь в минус"],
      ["plus", "Как выглядит программа в плюсе"],
      ["practice", "Какие действия принимать, чтобы правильно проживать эту программу"]
    ];
    if (guidance) sections.forEach(([key, title2]) => {
      if (!guidance[key]) return;
      details.append(element("h4", title2));
      details.append(paragraph(guidance[key]));
    });
    return details;
  }
  if (tail) {
    const tailMatches = [{
      nodes: ["tailFirst", "tailSecond", "bottom"]
    }, ...tailPlaces.filter((item) => item.id !== "tail")];
    const approvedProgramReading = ((_c2 = (_b2 = (_a2 = deepening == null ? void 0 : deepening.program) == null ? void 0 : _a2[code]) == null ? void 0 : _b2.approvedReading) == null ? void 0 : _c2.length) === 5 ? deepening.program[code] : null;
    const tailCard = card(
      "",
      tail,
      approvedProgramReading || ((_d2 = deepening == null ? void 0 : deepening.tail) == null ? void 0 : _d2[code]) || ((_e2 = deepening == null ? void 0 : deepening.tail) == null ? void 0 : _e2[tail.code]),
      tailMatches,
      true
    );
    formatTailSummary(tailCard.querySelector(":scope > summary"), tail.title, code, tailPlaces.length);
    karmic.append(tailCard);
  } else {
    karmic.append(paragraph("Для этого хвоста подробный текст пока не найден.", "pro-muted"));
  }
  const unique = programs.filter((program) => program.key !== (tail == null ? void 0 : tail.key));
  if (unique.length) {
    karmic.append(element("h3", "Другие программы по сферам жизни"));
    karmic.append(paragraph("Название программы не определяет её тяжесть. Смотрите где именно в матрице встретились три энергии.", "pro-muted"));
    unique.forEach((program) => {
      var _a3, _b3;
      const title = program.title + " · " + program.code + " · " + countLabel(program.repeats);
      const guidance = ((_a3 = deepening == null ? void 0 : deepening.program) == null ? void 0 : _a3[program.code]) || ((_b3 = deepening == null ? void 0 : deepening.tail) == null ? void 0 : _b3[program.code]);
      karmic.append(card(title, program, guidance, program.matches));
    });
  } else {
    karmic.append(paragraph("Другие именованные программы в выбранном каталоге не совпали. Это не означает отсутствие жизненных задач.", "pro-muted"));
  }
  compactKarmicList(tailPlaces.length);
}
function formatProBirthDate(value) {
  const digits = String(value).replace(/\D/g, "").slice(0, 8);
  return [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4, 8)].filter(Boolean).join(".");
}
function normalizeProBirthDate() {
  const formatted = formatProBirthDate(input.value);
  if (input.value !== formatted) input.value = formatted;
  error.hidden = true;
}
input.addEventListener("input", normalizeProBirthDate);
input.addEventListener("compositionend", normalizeProBirthDate);
input.addEventListener("compositionend", normalizeProBirthDate);
input.addEventListener("change", normalizeProBirthDate);
input.addEventListener("blur", normalizeProBirthDate);
form.addEventListener("submit", async (event) => {
  event.preventDefault();
  const rawBirth = input.value.trim();
  if (/^\d{8}$/.test(rawBirth)) input.value = formatProBirthDate(rawBirth);
  else if (/^\d{2}[.\/-]\d{2}[.\/-]\d{4}$/.test(rawBirth)) input.value = formatProBirthDate(rawBirth);
  normalizeProBirthDate();
  const birth = parseBirthDate(input.value);
  if (!birth) {
    error.textContent = "Введите существующую дату в формате ДД.ММ.ГГГГ.";
    error.hidden = false;
    input.focus();
    return;
  }
  if (!window.numiDateFields || typeof window.numiDateFields.isAdult !== "function") {
    error.textContent = "Не удалось проверить дату. Обновите страницу и попробуйте снова.";
    error.hidden = false;
    return;
  }
  if (!window.numiDateFields.isAdult(birth)) {
    error.textContent = "Этому человеку нет 18 лет.";
    error.hidden = false;
    return;
  }
  error.hidden = true;
  closeKarmicInline();
  invalidateFullPdf();
  pdfControls.hidden = true;
  pdfButtons.replaceChildren();
  const formattedDate = input.value;
  const id = ++requestId;
  hidePointPreview();
  current = null;
  results.hidden = true;
  const submit = form.querySelector("button[type=submit]");
  submit.disabled = true;
  submit.textContent = "Подбираю ответы…";
  try {
    const matrix = calculateMatrix(birth);
    const accessCheck = schoolClientMode || verifiedOwner ? Promise.resolve(null) : readProJson("access", birth).catch(() => null);
    const [knowledge, zones, previews, access] = await Promise.all([
      loadFullReportKnowledge(),
      loadZoneLibrary(),
      loadPreviewLibrary(),
      accessCheck
    ]);
    if (id !== requestId) return;
    const points = nodesFor(birth, matrix);
    const definitions = buildFullReportSections(matrix);
    current = {
      id,
      birth,
      matrix,
      knowledge,
      points,
      definitions,
      zones,
      previews,
      activeZone: null,
      selected: null,
      purchased: (access == null ? void 0 : access.purchased) === true
    };
    if ((access == null ? void 0 : access.owner) && !verifiedOwner) {
      verifiedOwner = true;
      ownerSeeFree = false;
      showOwnerControls();
    }
    syncPaywallUi();
    if (!hasPaidAccess()) {
      pdfButtons.replaceChildren(makeLockedPdfButton());
      pdfControls.hidden = false;
    }
    pointDetails.hidden = true;
    pointDetails.replaceChildren();
    zoneReadingHome.before(zoneReading);
    zoneReading.hidden = true;
    zoneReading.replaceChildren();
    renderDiagram(points);
    renderZones(zones);
    renderQuestions(definitions);
    renderPurpose(matrix).catch((err) => {
      console.error("Не удалось загрузить предназначение:", err);
      if ((current == null ? void 0 : current.id) === id) {
        purpose.replaceChildren(paragraph("Не удалось загрузить предназначение. Обновите страницу и попробуйте ещё раз.", "pro-muted"));
      }
    });
    diagram.querySelectorAll(".pro-node").forEach((node) => node.classList.remove("pro-karmic-highlight"));
    results.hidden = false;
    rememberCalculatedBirth(formattedDate);
    if (!restoringRememberedBirth) {
      scrollOpenedAnswerToTop(results, () => (current == null ? void 0 : current.id) === id && !results.hidden);
    }
    karmic.replaceChildren(paragraph("Подбираю кармические программы…", "pro-muted"));
    const paid = hasPaidAccess();
    const karmaRequest = paid ? loadKarmicReport(birth) : readProJson("karma_preview", birth);
    karmaRequest.then((karma) => {
      if ((current == null ? void 0 : current.id) !== id) return;
      renderKarmic(matrix, karma);
      if (!paid) return;
      current.pdfReport = {
        birth,
        formattedDate,
        matrixData: matrix,
        karmicPrograms: karma.programs,
        karmicTails: karma.tails,
        points,
        zones,
        previews,
        knowledge,
        deepening: karma.deepening
      };
      pdfButtons.replaceChildren(createFullReportPdfButton("top"));
      pdfControls.hidden = false;
    }).catch(() => {
      if ((current == null ? void 0 : current.id) === id) {
        karmic.replaceChildren(paragraph("Не получилось загрузить кармические программы. Попробуйте обновить страницу.", "pro-muted"));
      }
    });
  } catch (err) {
    error.textContent = "Не удалось загрузить расчёт. Обновите страницу и попробуйте снова.";
    error.hidden = false;
  } finally {
    restoringRememberedBirth = false;
    submit.disabled = false;
    submit.innerHTML = defaultSubmitHtml;
  }
});
if (!schoolClientMode) restoreCalculatedBirth();
