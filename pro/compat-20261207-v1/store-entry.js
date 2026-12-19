import { showInlinePurchase, renderInlineMaterial, walletRequest, walletMaterial, walletOwnerMaterial } from "/pro/compat-20261207-v1/wallet-client.js";
function storeDate(value) {
  if (typeof value !== "string") return void 0;
  if (/^\d{4}-\d{2}-\d{2}$/.test(value)) return value;
  const match = /^(\d{2})\.(\d{2})\.(\d{4})$/.exec(value);
  return match ? match[3] + "-" + match[2] + "-" + match[1] : void 0;
}
async function openStore(item, plan = "once") {
  var _a;
  let target = item;
  if (plan === "club" && (item == null ? void 0 : item.product_code) !== "club_month") {
    const state = await walletRequest("wallet_status");
    if (state.club_active !== true) target = { product_code: "club_month" };
  }
  if (!(target == null ? void 0 : target.product_code)) throw new Error("INVALID_ITEM");
  if (target.product_code === "club_month") {
    const { openClubCheckout } = await import("/pro/compat-20261207-v1/club-checkout.js");
    return openClubCheckout();
  }
  let offer = document.querySelector("#shared-paywall-dialog[open],#pro-paywall-dialog[open]");
  let host = offer == null ? void 0 : offer.querySelector("#numi-direct-offer");
  if (offer && !host) {
    host = document.createElement("section");
    host.id = "numi-direct-offer";
    host.style.cssText = "margin:12px 0;padding:12px;border:1px solid #d5cdc8;border-radius:12px;font:14px/1.5 system-ui";
    (offer.querySelector("#pro-paywall-checkout-note") || offer).insertAdjacentElement("afterend", host);
  }
  if (!host) {
    offer = document.getElementById("numi-direct-access-dialog");
    if (!offer) {
      offer = document.createElement("dialog");
      offer.id = "numi-direct-access-dialog";
      offer.style.cssText = "width:min(420px,calc(100vw - 30px));max-height:85dvh;overflow:auto;border-radius:15px;border:1px solid #d3c8c0;padding:18px;background:#f4f1f0;color:#343b39";
      const close = document.createElement("button");
      close.type = "button";
      close.textContent = "Закрыть";
      close.onclick = () => offer.close();
      offer.append(close);
      document.body.append(offer);
    }
    host = document.createElement("section");
    (_a = offer.querySelector("section")) == null ? void 0 : _a.remove();
    offer.append(host);
    if (!offer.open) offer.showModal();
  }
  await showInlinePurchase(target, host, async (material, id) => {
    if (target.product_code === "club_month" || target.product_code === "school_week") {
      const text = document.createElement("p");
      text.textContent = "Подписка активирована. Продление с баланса выполняется только вручную.";
      host.replaceChildren(text);
      if (target.product_code === "club_month") window.dispatchEvent(new Event("numi:club-activated"));
      return;
    }
    if (!id) {
      renderInlineMaterial(host, material);
      return;
    }
    try {
      const { openMaterial } = await import("/pro/compat-20261207-v1/store-material.js");
      await openMaterial(host, id);
    } catch (_) {
      renderInlineMaterial(host, material);
    }
  });
}
const REPORTS = /* @__PURE__ */ new Set(["year_full", "life_full", "compatibility_full", "child_full_v1"]);
async function recognizePurchasedReport(item, region, { ownerPreview = true } = {}) {
  var _a;
  if (!region || !REPORTS.has(item == null ? void 0 : item.product_code)) return null;
  const key = JSON.stringify(item);
  region.dataset.numiReportKey = key;
  region.hidden = true;
  region.replaceChildren();
  try {
    const ownerDoc = ownerPreview ? await walletOwnerMaterial(item) : null;
    if (region.dataset.numiReportKey !== key) return null;
    if (ownerDoc && ((_a = ownerDoc.sections) == null ? void 0 : _a.length)) {
      region.hidden = false;
      const content2 = document.createElement("section");
      content2.style.cssText = "margin:12px 0 24px;max-width:100%;overflow-wrap:anywhere";
      renderInlineMaterial(content2, ownerDoc);
      region.replaceChildren(content2);
      return { owner_preview: true, entitlement_id: null, expires_at: null, material: ownerDoc };
    }
    const quote = await walletRequest("wallet_quote", { item });
    if (region.dataset.numiReportKey !== key) return null;
    if (quote.owned !== true || quote.product_code !== item.product_code || !/^[a-f0-9-]{36}$/i.test(String(quote.entitlement_id || ""))) return null;
    const doc = await walletMaterial(quote.entitlement_id);
    if (region.dataset.numiReportKey !== key) return null;
    if (!Array.isArray(doc.sections) || doc.sections.length < 1) return null;
    region.hidden = false;
    const line = document.createElement("p");
    line.style.cssText = "margin:15px 0;padding:14px;border:1px solid #ab926b;border-radius:12px;background:#f6f1e6;color:#354536;text-align:center;font:700 16px/1.5 system-ui";
    const expiry = typeof quote.expires_at === "string" ? /* @__PURE__ */ new Date(quote.expires_at.replace(" ", "T") + "Z") : null;
    const valid = expiry && Number.isFinite(expiry.getTime());
    line.textContent = "✓ Этот разбор уже оплачен" + (valid ? ". Доступ до " + expiry.toLocaleDateString("ru-RU", { day: "2-digit", month: "2-digit", year: "numeric" }) + "." : ".");
    const content = document.createElement("section");
    content.style.cssText = "margin:12px 0 24px;max-width:100%;overflow-wrap:anywhere";
    region.replaceChildren(line, content);
    const { openMaterial } = await import("/pro/compat-20261207-v1/store-material.js");
    if (region.dataset.numiReportKey !== key) return null;
    await openMaterial(content, quote.entitlement_id);
    if (region.dataset.numiReportKey !== key) return null;
    return { entitlement_id: quote.entitlement_id, expires_at: quote.expires_at, material: doc };
  } catch (_) {
    if (region.dataset.numiReportKey === key) region.hidden = true;
    return null;
  }
}
async function refreshReportOffer(dialog, item) {
  if (!dialog || !(item == null ? void 0 : item.product_code)) return null;
  dialog._numiOfferSubject = JSON.stringify(item);
  const key = dialog._numiOfferSubject;
  const quote = await walletRequest("wallet_quote", { item });
  if (dialog._numiOfferSubject !== key || quote.club_active !== true) return quote;
  const price = (Number(quote.price_kopeks) / 100).toLocaleString("ru-RU") + " ₽";
  const once = dialog.querySelector(".pro-paywall-plan-once");
  if (once) {
    once.hidden = true;
    once.style.display = "none";
  }
  const grid = dialog.querySelector(".pro-paywall-compare");
  if (grid) grid.style.gridTemplateColumns = "1fr";
  const set = (selector, text) => {
    const node = dialog.querySelector(selector);
    if (node) node.textContent = text;
  };
  set("#pro-paywall-club-title", "Ваша цена по Клубу");
  set(".pro-paywall-plan-club .pro-paywall-plan-price", price);
  set("#pro-paywall-club", "Купить разбор за " + price);
  set(".pro-paywall-plan-detail-club", "Клуб уже активен. Повторно подключать подписку не нужно.");
  set(".pro-paywall-billing-summary", "Разовая покупка по клубной цене. На следующем шаге можно использовать бонусные баллы.");
  return quote;
}
export {
  openStore,
  recognizePurchasedReport,
  refreshReportOffer,
  storeDate
};
