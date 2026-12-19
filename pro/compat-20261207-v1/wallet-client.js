const API = "/api/numi-account.php";
const pending = /* @__PURE__ */ new Map();
const rub = (kopeks) => (Number(kopeks) / 100).toLocaleString("ru-RU", { maximumFractionDigits: 2 }) + " ₽";
async function walletRequest(action2, payload = {}) {
  const response = await fetch(API, {
    method: "POST",
    credentials: "same-origin",
    cache: "no-store",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ action: action2, ...payload })
  });
  let data;
  try {
    data = await response.json();
  } catch (_) {
    throw new Error("SERVICE_UNAVAILABLE");
  }
  if (!response.ok || data.ok !== true) throw new Error(data.error || "SERVICE_UNAVAILABLE");
  return data;
}
let ownerVerifiedUntil = 0;
let ownerCheckInFlight = null;
window.addEventListener("numi:account-session-changed", () => {
  ownerVerifiedUntil = 0;
  ownerCheckInFlight = null;
});
async function verifyOwnerSession() {
  if (Date.now() < ownerVerifiedUntil) return true;
  if (!ownerCheckInFlight) {
    ownerCheckInFlight = (async () => {
      const status = await fetch("/api/numi-owner-access.php", {
        method: "GET",
        credentials: "same-origin",
        cache: "no-store",
        headers: { "Accept": "application/json" }
      });
      if (!status.ok) return false;
      const who = await status.json();
      const verified = (who == null ? void 0 : who.ok) === true && (who == null ? void 0 : who.owner) === true;
      if (verified) ownerVerifiedUntil = Date.now() + 6e4;
      return verified;
    })().finally(() => {
      ownerCheckInFlight = null;
    });
  }
  return ownerCheckInFlight;
}
async function walletOwnerMaterial(item) {
  if (!item || typeof item.product_code !== "string") return null;
  if (!await verifyOwnerSession()) return null;
  const response = await fetch("/api/numi-owner-material.php", {
    method: "POST",
    credentials: "same-origin",
    cache: "no-store",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ item })
  });
  const data = await response.json();
  if (!response.ok || (data == null ? void 0 : data.ok) !== true || (data == null ? void 0 : data.owner_preview) !== true || !data.material || !Array.isArray(data.material.sections))
    throw new Error((data == null ? void 0 : data.error) || "OWNER_MATERIAL_NOT_READY");
  return data.material;
}
async function walletMaterial(id) {
  const data = await walletRequest("material", { entitlement_id: id });
  if (!data.material || !Array.isArray(data.material.sections)) throw new Error("MATERIAL_NOT_READY");
  return data.material;
}
const el = (tag, text) => {
  const n = document.createElement(tag);
  if (text !== void 0) n.textContent = text;
  return n;
};
function action(container, label, callback) {
  const b = el("button", label);
  b.type = "button";
  b.className = "numi-inline-purchase-button";
  b.style.cssText = "margin:9px 0;padding:9px 15px;max-width:100%;background:#234d3d;color:white;border:0;border-radius:12px;font:600 14px/1.3 system-ui;cursor:pointer";
  b.addEventListener("click", callback);
  container.append(b);
  return b;
}
function note(container, message) {
  container.replaceChildren(el("p", message));
}
function openAccount() {
  const button = document.querySelector('[data-account-open="profile"]');
  if (button) button.click();
  else location.assign("/?account=1");
}
function openWalletTopup() {
  location.assign("/?account=1&wallet_add=1");
}
function explain(container, err, onLoadError, paymentStatus = "unknown") {
  const error = String((err == null ? void 0 : err.message) || "");
  if (error === "LOGIN_REQUIRED") {
    note(container, "Войдите в личный кабинет, чтобы открыть ответ.");
    action(container, "Войти", openAccount);
    return;
  }
  if (error === "INSUFFICIENT_BALANCE" || error === "REAL_INSUFFICIENT_BALANCE") {
    note(container, "Недостаточно средств на балансе. Пополните баланс, чтобы открыть ответ.");
    action(container, "Пополнить баланс", openWalletTopup);
    return;
  }
  if (error === "ITEM_ALREADY_OWNED" || error === "REAL_ALREADY_PURCHASED") {
    note(container, "Ответ уже куплен. Нажмите на вопрос ещё раз.");
    return;
  }
  if (typeof onLoadError === "function") {
    onLoadError(paymentStatus);
    return;
  }
  if (["MATERIAL_NOT_READY", "REAL_MATERIAL_NOT_READY", "ITEM_NOT_READY", "UNKNOWN_QUESTION"].includes(error)) {
    note(container, "Этот ответ сейчас недоступен для покупки. Деньги не списаны.");
    return;
  }
  note(container, "Не получилось открыть ответ. Повторите попытку: повторное нажатие не создаст новое списание.");
}
function clubOffer(container, quote, item, onMaterial, onLoadError) {
  const regular = Number(quote.regular_price_kopeks);
  const club = Number(quote.club_price_kopeks);
  const yesNoIncluded = (item == null ? void 0 : item.product_code) === "yesno_question" && club === 0;
  if (quote.club_active === true || quote.kind === "subscription" || !Number.isSafeInteger(regular) || !Number.isSafeInteger(club) || club < 0 || regular <= club || club === 0 && !yesNoIncluded) return;
  const subscription = Number(quote.club_subscription_price_kopeks);
  const priceNote = Number.isSafeInteger(subscription) && subscription > 0 ? " Клуб — " + rub(subscription) + "/мес." : "";
  const message = yesNoIncluded ? "С Клубом все 100 вопросов «Да или нет» без дополнительной оплаты." + priceNote : "С клубом этот материал стоит " + rub(club) + (priceNote ? "." + priceNote : ".");
  const hint = el("p", message);
  hint.style.cssText = "margin:7px 0 3px;font:13px/1.5 system-ui;color:#5e6963";
  container.append(hint);
  const join = action(container, yesNoIncluded ? "Подключить Клуб" : "Вступить в клуб", async () => {
    join.disabled = true;
    try {
      const { openClubCheckout } = await import("/pro/compat-20261207-v1/club-checkout.js");
      await openClubCheckout();
    } catch (_) {
      hint.textContent = "Не удалось открыть подписку. Попробуйте ещё раз.";
    } finally {
      join.disabled = false;
    }
  });
  join.style.cssText = "background:transparent;border:0;padding:3px 0;color:#245f47;text-decoration:underline;font:600 13px system-ui;cursor:pointer";
  window.addEventListener("numi:club-activated", () => {
    if (container.isConnected) void showInlinePurchase(item, container, onMaterial, onLoadError);
  }, { once: true });
}
function keyFor(item) {
  return JSON.stringify(item);
}
async function showInlinePurchase(item, container, onMaterial, onLoadError) {
  if (!container || typeof onMaterial !== "function") throw new Error("INVALID_PURCHASE_TARGET");
  if ((item == null ? void 0 : item.product_code) !== "club_month" && (item == null ? void 0 : item.product_code) !== "school_week") {
    try {
      const ownerDoc = await walletOwnerMaterial(item);
      if (ownerDoc) {
        await onMaterial(ownerDoc, null);
        return;
      }
    } catch (error) {
      if (!["OWNER_MATERIAL_NOT_READY", "MATERIAL_NOT_READY", "DRAFT_NOT_PUBLISHED"].includes(String((error == null ? void 0 : error.message) || "")))
        console.warn("Проверка готового материала владельца:", error);
    }
  }
  if ((item == null ? void 0 : item.product_code) === "yesno_question") {
    note(container, "Один ответ в день бесплатно. Все остальные доступны только в Клубе, без доплаты.");
    action(container, "Подключить Клуб · 490 ₽/мес.", () => import("/pro/compat-20261207-v1/club-checkout.js").then((m) => m.openClubCheckout()));
    return;
  }
  const repeatable = ["redflag_question", "moment_question"].includes(item == null ? void 0 : item.product_code);
  const logicalId = keyFor(item);
  const checkoutKey = repeatable ? pending.get(logicalId) || crypto.randomUUID() : null;
  const quoteItem = repeatable ? { ...item, answer_instance: checkoutKey } : item;
  note(container, "Проверяем доступ и баланс…");
  let quote;
  const statusBeforePurchase = () => {
    if ((quote == null ? void 0 : quote.owned) === true) return quote.entitlement_id ? "paid" : "unknown";
    return pending.has(keyFor(item)) ? "unknown" : "not-charged";
  };
  const unavailable = (message) => {
    if (typeof onLoadError === "function") onLoadError(statusBeforePurchase());
    else note(container, message);
  };
  try {
    quote = await walletRequest("wallet_quote", { item: quoteItem });
  } catch (e) {
    explain(container, e, onLoadError, typeof onLoadError === "function" ? statusBeforePurchase() : void 0);
    return;
  }
  if (typeof quote.test !== "boolean") {
    unavailable("Покупка пока недоступна.");
    return;
  }
  if (quote.kind !== "subscription" && quote.owned === true && quote.entitlement_id) {
    try {
      const material = await walletMaterial(quote.entitlement_id);
      await onMaterial(material, quote.entitlement_id);
      if (repeatable) pending.delete(logicalId);
    } catch (e) {
      explain(container, e, onLoadError, "paid");
    }
    return;
  }
  if (quote.member_included === true) {
    note(container, "Ответ включён в подписку. Откройте вопрос через раздел «Да или нет».");
    return;
  }
  if (quote.ready !== true) {
    unavailable("Этот ответ сейчас недоступен для покупки. Деньги не списаны.");
    return;
  }
  const amount = Number(quote.price_kopeks);
  const giftLimit = Number.isSafeInteger(quote.club_gift_limit) && quote.club_gift_limit === 10 ? 10 : 5;
  const isGift = (item == null ? void 0 : item.product_code) === "moment_question" && quote.test === false && amount === 0 && Number.isSafeInteger(quote.club_gift_remaining) && quote.club_gift_remaining > 0 && quote.club_gift_remaining <= giftLimit;
  if (!Number.isSafeInteger(amount) || amount < 0 || amount === 0 && !isGift) {
    unavailable("Не удалось проверить стоимость.");
    return;
  }
  const availableBonus = quote.test === false ? Math.min(amount, Math.max(0, Number(quote.bonus_available_kopeks) || 0)) : 0;
  let selectedBonus = 0;
  const regular = Number(quote.regular_price_kopeks);
  const isClubDeal = quote.club_active === true && regular > amount;
  container.replaceChildren(el("p", isGift ? "Подарок от Клуба. Осталось бесплатных вопросов: " + quote.club_gift_remaining + " из " + giftLimit + "." : isClubDeal ? "Ваша цена по клубу: " + rub(amount) + " (обычно " + rub(regular) + ")." : "Стоимость ответа: " + rub(amount) + "."));
  const buyButton = action(container, isGift ? "Получить бесплатный ответ" : quote.kind === "subscription" ? "Подключить подписку за " + rub(amount) : "Списать " + rub(amount) + " и открыть ответ", async function() {
    var _a;
    if (Number(quote.balance_kopeks) < amount - selectedBonus) {
      note(container, "Недостаточно средств. К оплате " + rub(amount - selectedBonus) + ".");
      action(container, "Пополнить баланс", openWalletTopup);
      action(container, "Вернуться к покупке", () => showInlinePurchase(item, container, onMaterial, onLoadError));
      return;
    }
    this.disabled = true;
    const purchaseItem = selectedBonus > 0 ? { ...item, use_bonus: true, expected_bonus_kopeks: selectedBonus } : item;
    const id = keyFor(item);
    const previousKey = pending.get(id);
    let key = previousKey;
    if (!key) {
      key = repeatable ? checkoutKey : crypto.randomUUID();
      pending.set(id, key);
    }
    note(container, isGift ? "Готовим подарочный ответ…" : "Открываем оплаченный ответ…");
    let purchaseReturned = false;
    let paymentConfirmed = false;
    try {
      const result = await walletRequest("wallet_buy", { item: repeatable ? { ...purchaseItem, answer_instance: key } : purchaseItem, request_key: key, expected_price_kopeks: amount });
      purchaseReturned = true;
      if (result.test !== quote.test || !result.entitlement_id) throw new Error("INVALID_PURCHASE_RESULT");
      paymentConfirmed = true;
      window.dispatchEvent(new Event("numi:wallet-updated"));
      if (quote.kind === "subscription") {
        pending.delete(id);
        await onMaterial({ sections: [] }, result.entitlement_id);
        return;
      }
      const material = Array.isArray((_a = result.material) == null ? void 0 : _a.sections) && result.material.sections.length ? result.material : await walletMaterial(result.entitlement_id);
      await onMaterial(material, result.entitlement_id);
      pending.delete(id);
    } catch (e) {
      if (e.message === "REAL_PRICE_CHANGED") {
        pending.delete(id);
        note(container, "Цена изменилась. Подтвердите актуальную стоимость.");
        action(container, "Проверить новую цену", () => showInlinePurchase(item, container, onMaterial, onLoadError));
        return;
      }
      if (e.message === "REAL_ALREADY_PURCHASED") {
        if (!repeatable) pending.delete(id);
        return showInlinePurchase(item, container, onMaterial, onLoadError);
      }
      const notCharged = !purchaseReturned && !previousKey && ["REAL_MATERIAL_NOT_READY", "ITEM_NOT_READY", "REAL_INSUFFICIENT_BALANCE"].includes(e == null ? void 0 : e.message);
      const paymentStatus = paymentConfirmed ? "paid" : notCharged ? "not-charged" : "unknown";
      explain(container, e, onLoadError, paymentStatus);
      if (e.message === "SERVICE_UNAVAILABLE" || e.message === "MATERIAL_NOT_READY") {
        action(container, "Повторить без нового списания", () => showInlinePurchase(item, container, onMaterial, onLoadError));
      }
    }
  });
  if (availableBonus > 0) {
    const label = el("label", "");
    const checkbox = document.createElement("input");
    checkbox.type = "checkbox";
    label.append(checkbox, document.createTextNode(" Использовать " + rub(availableBonus) + " бонусов как скидку"));
    container.insertBefore(label, buyButton);
    const update = () => {
      selectedBonus = checkbox.checked ? availableBonus : 0;
      const cash = amount - selectedBonus;
      buyButton.textContent = cash === 0 ? "Получить за бонусы" : (quote.kind === "subscription" ? "Подключить за " : "Списать ") + rub(cash) + (selectedBonus ? " с учётом бонусов" : "");
    };
    checkbox.addEventListener("change", update);
    container.append(el("p", "Бонусы не выводятся. Автопродление ими не оплачивается."));
  }
  clubOffer(container, quote, item, onMaterial, onLoadError);
}
function renderInlineMaterial(container, material) {
  container.replaceChildren();
  for (const section of material.sections || []) {
    if (section.title) container.append(el("strong", section.title));
    for (const paragraph of section.paragraphs || []) container.append(el("p", paragraph));
  }
}
export {
  renderInlineMaterial,
  showInlinePurchase,
  walletMaterial,
  walletOwnerMaterial,
  walletRequest
};
