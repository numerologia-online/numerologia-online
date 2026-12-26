import { appendPublicPdfOutro } from "./pdf-public-outro.js?v=2";

/**
 * PDF совместимости: только оформление и скачивание, без авторских текстов.
 * Все 13 глав подгружаются из тех же JSON, что и ответы на сайте.
 */
const loadScript = (src) => new Promise((resolve, reject) => {
  const existing = document.querySelector(`script[src="${src}"]`);
  if (existing) {
    if (window.pdfMake) return resolve();
    existing.addEventListener("load", resolve, { once: true });
    existing.addEventListener("error", () => reject(new Error("Не удалось загрузить PDF-библиотеку")), { once: true });
    return;
  }
  const script = document.createElement("script");
  script.src = src;
  script.async = true;
  script.onload = resolve;
  script.onerror = () => { script.remove(); reject(new Error("Не удалось загрузить PDF-библиотеку")); };
  document.head.append(script);
});

let pdfMakePromise;
const getPdfMake = () => {
  if (window.pdfMake) return Promise.resolve(window.pdfMake);
  if (!pdfMakePromise) {
    pdfMakePromise = loadScript("https://cdn.jsdelivr.net/npm/pdfmake@0.2/build/pdfmake.min.js")
      .then(() => loadScript("https://cdn.jsdelivr.net/npm/pdfmake@0.2/build/vfs_fonts.js"))
      .then(() => {
        if (!window.pdfMake) throw new Error("PDF-библиотека недоступна");
        return window.pdfMake;
      })
      .catch((error) => { pdfMakePromise = null; throw error; });
  }
  return pdfMakePromise;
};

// Молочная бумага и тонкая золотая рамка, как в других персональных PDF.
const paper = `<svg xmlns="http://www.w3.org/2000/svg" width="595" height="842" viewBox="0 0 595 842">
  <rect width="595" height="842" fill="#FDF2EA"/>
  <rect x="19" y="19" width="557" height="804" rx="8" fill="none" stroke="#BDA273" stroke-width=".85"/>
  <rect x="26" y="26" width="543" height="790" rx="6" fill="none" stroke="#E3D9C4" stroke-width=".35"/>
  <g opacity=".13" stroke="#BBA26D" fill="none" stroke-width=".75">
    <circle cx="77" cy="116" r="39"/><circle cx="77" cy="116" r="24"/>
    <path d="M77 62 V82 M77 150 V170 M23 116 H43 M111 116 H131"/>
    <circle cx="518" cy="713" r="38"/><path d="M518 675 L555 713 L518 751 L481 713Z"/>
  </g>
  <g fill="#BDA273" opacity=".28">
    <circle cx="297" cy="35" r="2"/><circle cx="297" cy="807" r="2"/>
    <circle cx="42" cy="42" r="2"/><circle cx="553" cy="42" r="2"/>
    <circle cx="42" cy="800" r="2"/><circle cx="553" cy="800" r="2"/>
  </g>
  <g font-family="Georgia,serif" text-anchor="middle" fill="#C4AF87" opacity=".11">
    <text x="512" y="150" font-size="82">9</text><text x="79" y="746" font-size="80">6</text>
  </g>
</svg>`;

const coverPaper = `<svg xmlns="http://www.w3.org/2000/svg" width="595" height="842" viewBox="0 0 595 842">
  <rect width="595" height="842" fill="#302B38"/>
  <rect x="22" y="22" width="551" height="798" rx="3" fill="none" stroke="#BC9B79" stroke-width=".8"/>
  <rect x="30" y="30" width="535" height="782" rx="2" fill="none" stroke="#BC9B79" stroke-opacity=".35" stroke-width=".4"/>
  <g fill="none" stroke-width="1.5">
    <circle cx="266" cy="214" r="44" stroke="#D8BA96"/>
    <circle cx="329" cy="214" r="44" stroke="#BC8998"/>
  </g>
  <g fill="#D8BA96"><circle cx="297.5" cy="103" r="2"/><circle cx="297.5" cy="738" r="2"/></g>
  <path d="M253 583 H342" stroke="#BC9B79" stroke-width=".7"/>
</svg>`;

// Fixed approved cover; loaded only on PDF preparation. No image generation.
let compatibilityCoverPromise;
const getCompatibilityCover = () => {
  if (!compatibilityCoverPromise) {
    compatibilityCoverPromise = (async () => {
      const controller = typeof AbortController === "function" ? new AbortController() : null;
      const timer = controller ? setTimeout(() => controller.abort(), 9000) : null;
      try {
        const response = await fetch(new URL("./assets/compatibility-cover-20261210.jpg", import.meta.url), {
          cache: "force-cache", ...(controller ? { signal: controller.signal } : {})
        });
        if (!response.ok) throw new Error("Обложка недоступна");
        const bytes = await response.arrayBuffer();
        const header = new Uint8Array(bytes, 0, Math.min(3, bytes.byteLength));
        if (header.length !== 3 || header[0] !== 255 || header[1] !== 216 || header[2] !== 255) {
          throw new Error("Неверный формат обложки");
        }
        return await new Promise((resolve, reject) => {
          const reader = new FileReader();
          reader.onload = () => resolve(reader.result);
          reader.onerror = () => reject(new Error("Не удалось прочитать обложку"));
          reader.readAsDataURL(new Blob([bytes], { type: "image/jpeg" }));
        });
      } finally {
        if (timer !== null) clearTimeout(timer);
      }
    })().catch(error => {
      console.warn("Обложка PDF совместимости:", error);
      compatibilityCoverPromise = null;
      return null;
    });
  }
  return compatibilityCoverPromise;
};

const makeDocument = ({ topics, dateA, dateB, readings, coverImage }) => {
  const chapters = [];
  topics.forEach((topic, index) => {
    const block = readings[index];
    chapters.push({
      text: `РАЗДЕЛ ${String(index + 1).padStart(2, "0")} ИЗ 13`,
      style: "eyebrow",
      id: "compat-section-" + index,
      margin: [0, index > 0 ? 24 : 12, 0, 13]
    });
    chapters.push({ text: topic.title, style: "chapter", id: "compat-title-" + index });
    chapters.push({ text: block.lead, style: "lead", id: "compat-lead-" + index });
    String(block.text).split(/\n\s*\n/).filter(Boolean).forEach(paragraph => {
      chapters.push({ text: paragraph.trim(), style: "paragraph" });
    });
  });

  return {
    info: { title: `Совместимость ${dateA} и ${dateB}`, subject: "Совместимость двух судеб" },
    pageSize: "A4",
    pageMargins: [65, 69, 65, 74],
    background: (page, size) => page === 1 && coverImage
      ? { image: coverImage, width: size.width, height: size.height }
      : { svg: page === 1 ? coverPaper : paper },
    // Keep section labels, headings and the start of their lead together.
    // PDFMake flows the remaining paragraphs naturally across pages.
    pageBreakBefore: (currentNode, followingNodesOnPage) => {
      if (!currentNode.id || !currentNode.id.startsWith("compat-section-")) return false;
      const index = currentNode.id.slice("compat-section-".length);
      return !followingNodesOnPage.some(node => node.id === "compat-title-" + index)
        || !followingNodesOnPage.some(node => node.id === "compat-lead-" + index);
    },
    defaultStyle: { font: "Roboto", fontSize: 17.5, color: "#33445A", lineHeight: 1.33 },
    styles: {
      coverKicker: { fontSize: 11, bold: true, color: "#D8BA96", alignment: "center", characterSpacing: 2.2 },
      coverTitle: { fontSize: 39, bold: true, color: "#FFF7EF", alignment: "center", lineHeight: 1.08 },
      coverSubtitle: { fontSize: 14, color: "#D8BA96", alignment: "center", characterSpacing: 1 },
      coverDate: { fontSize: 22, bold: true, color: "#FFF7EF", alignment: "center" },
      coverText: { fontSize: 15, color: "#E8DAD6", alignment: "center", lineHeight: 1.35 },
      eyebrow: { fontSize: 12, bold: true, color: "#A57D42", characterSpacing: 1.4 },
      chapter: { fontSize: 35, bold: true, color: "#293951", lineHeight: 1.13, margin: [0, 0, 0, 18] },
      lead: { fontSize: 25, bold: true, color: "#795163", lineHeight: 1.28, margin: [0, 0, 0, 20] },
      paragraph: { fontSize: 23, color: "#33445A", lineHeight: 1.30, margin: [0, 0, 0, 16] }
    },
    content: [
      ...(coverImage ? [{
        text: `${dateA}  +  ${dateB}`,
        fontSize: 26, lineHeight: 1, color: "#6B1428",
        alignment: "center", margin: [0, 392, 0, 0], pageBreak: "after"
      }] : [
      { text: "НУМЕРОЛОГИЯ ОНЛАЙН", style: "coverKicker", margin: [0, 60, 0, 130] },
      { text: "Совместимость\nдвух судеб", style: "coverTitle", margin: [0, 0, 0, 30] },
      { text: `${dateA}  +  ${dateB}`, style: "coverDate", margin: [0, 0, 0, 32] },
      { text: "13 ГЛАВ О ВАШЕЙ ПАРЕ", style: "coverSubtitle", margin: [0, 0, 0, 16] },
      { text: "Что связывает вас, почему возникло притяжение и как лучше проживать ваш союз.", style: "coverText", margin: [15, 0, 15, 0], pageBreak: "after" }
      ]),
      ...chapters
    ],
    footer: (page, pages) => page === 1 ? ({ text: `${page} / ${pages}`, alignment: "center", color: "#35475A", background: "#FFF9EF", fontSize: 10, margin: [0, 39, 0, 0] }) : ({
      text: `${page} / ${pages}`,
      fontSize: 10,
      color: "#A58761",
      alignment: "center",
      margin: [0, 20, 0, 0]
    })
  };
};

export const createCompatibilityPdfController = ({ buttons, getBank }) => {
  let report = null;
  let prepared = null;
  let inProgress = null;
  let generation = 0;

  const updateButtons = (label, disabled = false) => {
    buttons.forEach(button => {
      button.disabled = disabled;
      button.textContent = label;
    });
  };

  const setReport = (next) => {
    generation++;
    activeCompatibilityPdfPreview?.close();
    if (prepared?.url) URL.revokeObjectURL(prepared.url);
    prepared = null;
    inProgress = null;
    report = next;
    updateButtons(next ? "Скачать PDF ↓" : "Открыть полностью и скачать в PDF");
  };

  const prepare = () => {
    if (!report) return Promise.reject(new Error("Сначала рассчитайте совместимость"));
    if (prepared) return Promise.resolve(prepared);
    if (inProgress) return inProgress;
    const token = generation;
    const current = report;
    inProgress = (async () => {
      // Никаких сокращений: PDF содержит все ответы, даже если на сайте карточки закрыты.
      const [pdfMake, readings, coverImage] = await Promise.all([
        getPdfMake(),
        Promise.all(current.topics.map(async topic => {
          const bank = await getBank(topic.energy, current);
          const block = bank[topic.key];
          if (!block?.lead || !block?.text) throw new Error(`Отсутствует разбор: ${topic.title}`);
          return block;
        })),
        getCompatibilityCover()
      ]);
      const document = appendPublicPdfOutro(makeDocument({ ...current, readings, coverImage }));
      const blob = await new Promise((resolve, reject) => {
        try { pdfMake.createPdf(document).getBlob(resolve); }
        catch (error) { reject(error); }
      });
      if (generation !== token) throw new Error("Даты изменились во время подготовки PDF");
      if (!blob || !blob.size) throw new Error("Пустой PDF");
      const filename = `Совместимость ${current.dateA} и ${current.dateB}.pdf`;
      const file = new File([blob], filename, { type: "application/pdf" });
      prepared = { file, url: URL.createObjectURL(file), filename };
      return prepared;
    })().finally(() => {
      if (generation === token) inProgress = null;
    });
    return inProgress;
  };

  const download = async () => {
    if (!report || inProgress) return;
    const token = generation;
    updateButtons("Готовлю PDF…", true);
    try {
      const ready = await prepare();
      if (generation !== token) return;
      openCompatibilityPdfPanel(ready);
    } catch (error) {
      if (generation !== token) return;
      console.error("PDF совместимости:", error);
      alert("Не удалось подготовить PDF. Проверьте интернет и попробуйте ещё раз.");
    } finally {
      if (generation === token) updateButtons("Скачать PDF ↓");
    }
  };

  return { setReport, download };
};

// Local compatibility viewer. Adapted from the existing Full Life PDF panel.
// Matched to the working "Разбор года" iPhone PDF flow:
// on-page <dialog>, lazy PDF.js preview, native iOS file sharing and download.
// The existing protected Full Life PDF engine generates the identical PDF bytes.
let activeCompatibilityPdfPreview = null;
let compatibilityViewerPromise = null;

const getCompatibilityPdfViewer = () => {
  if (!compatibilityViewerPromise) {
    const build = "https://cdn.jsdelivr.net/npm/pdfjs-dist@6.5.438/legacy/build/";
    compatibilityViewerPromise = import(build + "pdf.min.mjs").then((viewer) => {
      viewer.GlobalWorkerOptions.workerSrc = build + "pdf.worker.min.mjs";
      return viewer;
    }).catch((error) => {
      compatibilityViewerPromise = null;
      throw error;
    });
  }
  return compatibilityViewerPromise;
};

const ensureCompatibilityPdfPreviewStyle = () => {
  if (document.getElementById("numi-compat-pdf-preview-style-20261116")) return;
  const style = document.createElement("style");
  style.id = "numi-compat-pdf-preview-style-20261116";
  // These classes mirror the already-working year/pdf-preview CSS and do
  // not change any other part of the site.
  style.textContent = [
    ".numi-compat-pdf-preview {position:fixed;inset:0;width:min(720px,100vw);height:100%;height:min(920px,100dvh);margin:auto;padding:0;overflow:hidden;border:0;border-radius:24px;background:#eef1f4;box-shadow:0 28px 80px rgba(22,37,58,.34);color:#294b70;font-family:system-ui,-apple-system,sans-serif;z-index:2147483000}",
    ".numi-compat-pdf-preview::backdrop {background:rgba(20,31,47,.62);backdrop-filter:blur(5px)}",
    ".numi-compat-pdf-preview[open] {display:flex;flex-direction:column}",
    ".numi-compat-pdf-preview-topbar {display:flex;flex-shrink:0;align-items:center;justify-content:space-between;min-height:62px;padding:0 17px 0 22px;border-bottom:1px solid rgba(130,107,62,.2);background:#fcfaf4}",
    ".numi-compat-pdf-preview-topbar p {margin:0;color:#486682;font-size:11px;font-weight:800;letter-spacing:.13em}",
    ".numi-compat-pdf-preview-topbar button {width:42px;height:42px;border:0;border-radius:50%;background:#edf2f6;color:#294b70;font:400 29px system-ui}",
    ".numi-compat-pdf-preview-pages {flex:1;min-height:0;padding:14px;overflow-y:auto;overscroll-behavior:contain;-webkit-overflow-scrolling:touch;background:#e7edf3}",
    ".numi-compat-pdf-preview-sheet {display:grid;place-items:center;max-width:595px;margin:0 auto 12px;background:#fffdf8;color:#486682;box-shadow:0 2px 10px rgba(22,37,58,.15)}",
    ".numi-compat-pdf-preview-sheet canvas {display:block;width:100%;height:auto}",
    ".numi-compat-pdf-preview-loading {display:grid;place-content:center;gap:10px;height:100%;padding:32px;color:#294b70;text-align:center}",
    ".numi-compat-pdf-preview-actions {display:flex;flex-shrink:0;gap:6px;align-items:center;justify-content:center;padding:8px 12px 4px;border-top:1px solid #d8d1c4;background:#fcfaf4}",
    ".numi-compat-pdf-preview-actions button {flex:1;min-width:0;min-height:44px;padding:7px 5px;border:0;border-radius:15px;background:#294d76;color:white;font:700 13px/1.2 system-ui}",
    ".numi-compat-pdf-preview-actions button[hidden] {display:none}",
    ".numi-compat-pdf-preview-actions button:disabled {opacity:.55}",
    ".numi-compat-pdf-save-hint {flex-shrink:0;margin:0;padding:2px 12px max(8px,env(safe-area-inset-bottom));color:#486682;text-align:center;font:12px/1.3 system-ui,-apple-system,sans-serif}",
    "@media(max-width:699px){.numi-compat-pdf-preview {width:100vw;max-width:none;height:100%;height:100dvh;max-height:none;margin:0;border-radius:0}.numi-compat-pdf-preview-topbar {min-height:58px;padding:0 14px 0 16px}.numi-compat-pdf-preview-pages {padding:10px}}"
  ].join("\n");
  document.head.append(style);
};

const node = (tag, className, contents = "") => {
  const element = document.createElement(tag);
  element.className = className;
  if (contents) element.textContent = contents;
  return element;
};

function openCompatibilityPdfPanel({file, url, filename}) {
  // Keep permissions and PDF generation in the parent full-report controller.
  // Never make another entitlement request or generate an alternative PDF here.
  if (!(file instanceof File) || file.type !== "application/pdf" || !url || !filename) {
    throw new Error("Подготовленный PDF не найден");
  }
  activeCompatibilityPdfPreview?.close();
  ensureCompatibilityPdfPreviewStyle();

  const dialog = node("dialog", "numi-compat-pdf-preview");
  dialog.setAttribute("aria-label", "Просмотр и сохранение совместимости");
  const topbar = node("div", "numi-compat-pdf-preview-topbar");
  const title = node("p", "", "СОВМЕСТИМОСТЬ ДВУХ СУДЕБ");
  const closeButton = node("button", "", "←");
  closeButton.type = "button";
  closeButton.setAttribute("aria-label", "Вернуться к разбору");
  topbar.append(title, closeButton);

  const pages = node("div", "numi-compat-pdf-preview-pages");
  pages.setAttribute("role", "region");
  pages.setAttribute("tabindex", "0");
  pages.setAttribute("aria-label", "Страницы PDF");

  const actions = node("div", "numi-compat-pdf-preview-actions");
  const shareButton = node("button", "", "Поделиться PDF или сохранить в файлы");
  shareButton.type = "button";
  const saveBot = node("button", "", "Сохранить в бот");
  saveBot.type = "button";
  const hint = node("p", "numi-compat-pdf-save-hint", "Если встроенный браузер Telegram не сохраняет PDF, нажмите «Сохранить в бот» и скачайте разбор из чата.");
  actions.append(shareButton, saveBot);
  dialog.append(topbar, pages, actions, hint);
  document.body.append(dialog);

  const preview = {dialog, pages, visible:new Set(), rendered:new Set(), observer:null, canvasTask:null, loadingTask:null, document:null, rendering:false, closed:false};
  const setMessage = (message) => {
    const status = node("p", "numi-compat-pdf-preview-loading", message);
    status.setAttribute("role", "status");
    pages.replaceChildren(status);
  };
  const cleanup = () => {
    if (preview.closed) return;
    preview.closed = true;
    preview.observer?.disconnect();
    preview.visible.clear();
    preview.canvasTask?.cancel();
    preview.loadingTask?.destroy().catch(()=>{});
    pages.replaceChildren();
    dialog.remove();
    if (activeCompatibilityPdfPreview===preview) activeCompatibilityPdfPreview=null;
  };
  const close = () => {
    if (dialog.open && typeof dialog.close === "function") dialog.close();
    else cleanup();
  };
  preview.close = close;
  activeCompatibilityPdfPreview=preview;
  closeButton.addEventListener("click",close);
  dialog.addEventListener("close",cleanup,{once:true});

  // Preserve the working native iOS share/download behavior in one button.
  // Fall back to a normal file download only in browsers without file sharing.
  const signedTelegramData = () => {
    const direct = window.Telegram?.WebApp?.initData;
    if (typeof direct === "string" && direct) return direct;
    const fragment = window.location.hash.replace(/^#/, "");
    if (!fragment.includes("tgWebAppData=")) return "";
    try { return new URLSearchParams(fragment).get("tgWebAppData") || ""; } catch (_) { return ""; }
  };
  const isTelegramAndroid = () => /Android/i.test(navigator.userAgent || "") &&
    (/Telegram/i.test(navigator.userAgent || "") || Boolean(signedTelegramData()));
  let telegramStage = null, telegramStageLoading = null;
  const stageTelegramPdf = async () => {
    if (telegramStage && telegramStage.expires > Date.now()) return telegramStage;
    if (!telegramStageLoading) {
      telegramStageLoading = (async () => {
        const headers = {"Content-Type":"application/pdf","X-Year-Download":"1"};
        const initData = signedTelegramData();
        if (initData) headers["X-Telegram-Init-Data"] = initData;
        const response = await fetch('/api/year-android-download.php', {method:'POST',credentials:'same-origin',cache:'no-store',headers,body:file});
        const result = await response.json();
        if (!response.ok || result?.ok !== true || !/^[a-f0-9]{64}$/.test(result.id)) throw new Error('PDF_STAGE_FAILED');
        const href = new URL('/api/year-android-download.php', window.location.origin);
        href.searchParams.set('file', result.id);
        telegramStage = {url:href.href,expires:Date.now()+9*60*1000};
        return telegramStage;
      })().finally(() => { telegramStageLoading = null; });
    }
    return telegramStageLoading;
  };
  const downloadTelegramPdf = async () => {
    try {
      const stage = telegramStage && telegramStage.expires > Date.now() ? telegramStage : await stageTelegramPdf();
      if (preview.closed) return;
      const tg = window.Telegram?.WebApp;
      if (tg && typeof tg.downloadFile === 'function' && typeof tg.isVersionAtLeast === 'function' && tg.isVersionAtLeast('8.0')) {
        tg.downloadFile({url:stage.url,file_name:filename});
      } else {
        const a = document.createElement('a');a.href=stage.url;a.download=filename;
        document.body.append(a);a.click();a.remove();
      }
    } catch (error) {
      console.error('Не удалось подготовить PDF для Telegram:', error);
      if (!preview.closed) alert('Не удалось сохранить PDF. Проверьте подключение к интернету и попробуйте ещё раз.');
    }
  };
  if (isTelegramAndroid()) void stageTelegramPdf().catch(error => console.warn("Подготовка PDF для Telegram:", error));
  saveBot.addEventListener("click", async () => {
    if (saveBot.disabled || preview.closed) return;
    const initData = signedTelegramData();
    if (!initData) { alert("Чтобы отправить разбор в бот, откройте его через нашего Telegram-бота."); return; }
    saveBot.disabled = true;
    saveBot.textContent = "Отправляем PDF…";
    try {
      const response = await fetch('/api/year-android-download.php?send_bot=1', {
        method:'POST',credentials:'same-origin',cache:'no-store',
        headers:{'Content-Type':'application/pdf','X-Year-Bot':'1','X-Telegram-Init-Data':initData,'X-Year-Filename':encodeURIComponent(file.name),'X-PDF-Product':'compatibility'},body:file
      });
      const result = await response.json();
      if (!response.ok || result?.ok !== true) throw new Error(result?.error || 'DELIVERY');
      if (!preview.closed) saveBot.textContent = "PDF отправлен в бот ✓";
    } catch (error) {
      if (!preview.closed) {
        saveBot.textContent = "Сохранить в бот";
        alert(error?.message === 'TELEGRAM' ? "Не удалось подтвердить Telegram. Откройте разбор через нашего бота и попробуйте ещё раз." : "Не удалось отправить PDF в бот. Попробуйте ещё раз.");
      }
    } finally { if (!preview.closed) saveBot.disabled = false; }
  });
  let canShare = false;
  try {
    canShare = typeof navigator.share === "function" &&
      typeof navigator.canShare === "function" && navigator.canShare({files:[file]});
  } catch (_) {}
  // File sharing must begin synchronously from a real click, never during PDF generation.
  shareButton.addEventListener("click",async()=>{
    if (shareButton.disabled) return;
    if (!canShare) {
      if (isTelegramAndroid()) { await downloadTelegramPdf(); return; }
      const link=document.createElement("a");
      link.href=url;
      link.download=filename;
      document.body.append(link);
      link.click();
      link.remove();
      return;
    }
    shareButton.disabled=true;
    try {
      await navigator.share({files:[file]});
    } catch (error) {
      if (error.name!=="AbortError") {
        if (isTelegramAndroid()) await downloadTelegramPdf();
        else {
          canShare = false;
          alert("Не удалось открыть меню сохранения PDF. Попробуйте ещё раз.");
        }
      }
    } finally {
      shareButton.disabled=false;
    }
  });

  if (typeof dialog.showModal === "function") dialog.showModal();
  else dialog.setAttribute("open", "");
  setMessage("Открываю страницы PDF…");

  // The download controls work even if preview rendering cannot load.
  const renderPage = async (container) => {
    const page=await preview.document.getPage(Number(container.dataset.page));
    if (preview.closed || !preview.visible.has(container)) {
      page.cleanup();
      return;
    }
    const base=page.getViewport({scale:1});
    const scale=Math.min(container.clientWidth*Math.min(window.devicePixelRatio||1,2),1200)/base.width;
    const viewport=page.getViewport({scale});
    const canvas=document.createElement("canvas");
    canvas.width=Math.ceil(viewport.width);
    canvas.height=Math.ceil(viewport.height);
    canvas.setAttribute("role","img");
    canvas.setAttribute("aria-label","Страница "+container.dataset.page+" из "+preview.document.numPages);
    const task=page.render({canvas,viewport});
    preview.canvasTask=task;
    try {
      await task.promise;
      if (!preview.closed && preview.visible.has(container)) {
        container.replaceChildren(canvas);
        preview.rendered.add(container);
      }
    } finally {
      preview.canvasTask=null;
      page.cleanup();
    }
  };
  const renderVisiblePages=async()=>{
    if (preview.rendering || preview.closed) return;
    preview.rendering=true;
    try {
      while (!preview.closed) {
        const next=[...preview.visible].find(sheet=>!preview.rendered.has(sheet));
        if (!next) break;
        try {
          await renderPage(next);
        } catch(error) {
          if (preview.closed) return;
          console.error("Не удалось показать страницу PDF:",error);
          next.textContent="Не удалось показать страницу.";
          preview.rendered.add(next);
        }
      }
    } finally {
      preview.rendering=false;
    }
  };
  void (async()=>{
    const viewer=await getCompatibilityPdfViewer();
    if (preview.closed) return;
    const data=new Uint8Array(await file.arrayBuffer());
    if (preview.closed) return;
    preview.loadingTask=viewer.getDocument({data,isEvalSupported:false,useWorkerFetch:false,enableXfa:false});
    preview.document=await preview.loadingTask.promise;
    if (preview.closed) return;
    const first=await preview.document.getPage(1);
    if (preview.closed) return;
    const size=first.getViewport({scale:1});
    first.cleanup();
    const sheets=Array.from({length:preview.document.numPages},(_,i)=>{
      const sheet=node("div","numi-compat-pdf-preview-sheet");
      sheet.dataset.page=String(i+1);
      sheet.style.aspectRatio=size.width+" / "+size.height;
      return sheet;
    });
    pages.replaceChildren(...sheets);
    pages.scrollTop=0;
    if (typeof IntersectionObserver !== "function") throw new Error("Предпросмотр недоступен");
    preview.observer=new IntersectionObserver(entries=>{
      if (preview.closed) return;
      for (const entry of entries) {
        const sheet=entry.target;
        if (entry.isIntersecting) preview.visible.add(sheet);
        else {
          preview.visible.delete(sheet);
          if (preview.rendered.delete(sheet)) sheet.replaceChildren();
        }
      }
      void renderVisiblePages();
    },{root:pages,rootMargin:"240px 0px"});
    sheets.forEach(sheet=>preview.observer.observe(sheet));
  })().catch((error)=>{
    if (preview.closed) return;
    console.error("Не удалось отобразить страницы PDF:",error);
    setMessage("Не удалось показать страницы. Готовый PDF можно сохранить или отправить кнопкой внизу.");
  });
}


