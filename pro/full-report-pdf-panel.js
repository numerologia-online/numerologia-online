// Matched to the working "Разбор года" iPhone PDF flow:
// on-page <dialog>, lazy PDF.js preview, native iOS file sharing and download.
// The existing protected Full Life PDF engine generates the identical PDF bytes.
let activeLifePdfPreview = null;
let pdfViewerPromise = null;

const getLifePdfViewer = () => {
  if (!pdfViewerPromise) {
    const build = "https://cdn.jsdelivr.net/npm/pdfjs-dist@6.5.438/legacy/build/";
    pdfViewerPromise = import(build + "pdf.min.mjs").then((viewer) => {
      viewer.GlobalWorkerOptions.workerSrc = build + "pdf.worker.min.mjs";
      return viewer;
    }).catch((error) => {
      pdfViewerPromise = null;
      throw error;
    });
  }
  return pdfViewerPromise;
};

const ensureLifePdfPreviewStyle = () => {
  if (document.getElementById("numi-life-pdf-preview-style-20261116")) return;
  const style = document.createElement("style");
  style.id = "numi-life-pdf-preview-style-20261116";
  // These classes mirror the already-working year/pdf-preview CSS and do
  // not change any other part of the site.
  style.textContent = [
    ".numi-life-pdf-preview {width:min(720px,100vw);height:min(920px,100dvh);margin:auto;padding:0;overflow:hidden;border:0;border-radius:24px;background:#eef1f4;box-shadow:0 28px 80px rgba(22,37,58,.34);color:#294b70;font-family:system-ui,-apple-system,sans-serif;z-index:2147483000}",
    ".numi-life-pdf-preview::backdrop {background:rgba(20,31,47,.62);backdrop-filter:blur(5px)}",
    ".numi-life-pdf-preview[open] {display:flex;flex-direction:column}",
    ".numi-life-pdf-preview-topbar {display:flex;flex-shrink:0;align-items:center;justify-content:space-between;min-height:62px;padding:0 17px 0 22px;border-bottom:1px solid rgba(130,107,62,.2);background:#fcfaf4}",
    ".numi-life-pdf-preview-topbar p {margin:0;color:#486682;font-size:11px;font-weight:800;letter-spacing:.13em}",
    ".numi-life-pdf-preview-topbar button {width:42px;height:42px;border:0;border-radius:50%;background:#edf2f6;color:#294b70;font:400 29px system-ui}",
    ".numi-life-pdf-preview-pages {flex:1;min-height:0;padding:14px;overflow-y:auto;overscroll-behavior:contain;-webkit-overflow-scrolling:touch;background:#e7edf3}",
    ".numi-life-pdf-preview-sheet {display:grid;place-items:center;max-width:595px;margin:0 auto 12px;background:#fffdf8;color:#486682;box-shadow:0 2px 10px rgba(22,37,58,.15)}",
    ".numi-life-pdf-preview-sheet canvas {display:block;width:100%;height:auto}",
    ".numi-life-pdf-preview-loading {display:grid;place-content:center;gap:10px;height:100%;padding:32px;color:#294b70;text-align:center}",
    ".numi-life-pdf-preview-actions {display:flex;flex-shrink:0;gap:12px;align-items:center;justify-content:center;padding:12px 14px calc(12px + env(safe-area-inset-bottom,0px));border-top:1px solid #d8d1c4;background:#fcfaf4}",
    ".numi-life-pdf-preview-actions button {flex:1;min-height:52px;padding:10px 14px;border:1px solid #a98b5b;border-radius:12px;background:#234a63;color:white;font:700 15px/1.25 system-ui}",
    ".numi-life-pdf-preview-actions button[hidden] {display:none}",
    ".numi-life-pdf-preview-actions button:disabled {opacity:.55}",
    ".numi-life-pdf-preview--bot .numi-life-pdf-preview-actions {gap:6px;padding:8px 12px 4px}",
    ".numi-life-pdf-preview--bot .numi-life-pdf-preview-actions button {min-width:0;min-height:44px;padding:7px 5px;border:0;border-radius:15px;background:#294d76;font:700 13px/1.2 system-ui}",
    ".numi-life-pdf-preview--bot .numi-life-pdf-save-hint {flex-shrink:0;margin:0;padding:2px 12px max(8px,env(safe-area-inset-bottom));color:#486682;text-align:center;font:12px/1.3 system-ui,-apple-system,sans-serif}",
    "@media(max-width:699px){.numi-life-pdf-preview {width:100vw;max-width:none;height:100dvh;max-height:none;margin:0;border-radius:0}.numi-life-pdf-preview-topbar {min-height:58px;padding:0 14px 0 16px}.numi-life-pdf-preview-pages {padding:10px}}"
  ].join("\n");
  document.head.append(style);
};

const node = (tag, className, contents = "") => {
  const element = document.createElement(tag);
  element.className = className;
  if (contents) element.textContent = contents;
  return element;
};

export function openFullReportPdfPanel({file, url, filename, enableBot = false, product = "life", revokeUrlOnClose = false}) {
  // Keep permissions and PDF generation in the parent full-report controller.
  // Never make another entitlement request or generate an alternative PDF here.
  if (!(file instanceof File) || file.type !== "application/pdf" || !url || !filename) {
    throw new Error("Подготовленный PDF не найден");
  }
  activeLifePdfPreview?.close();
  ensureLifePdfPreviewStyle();

  const dialog = node("dialog", "numi-life-pdf-preview");
  if (enableBot) dialog.classList.add("numi-life-pdf-preview--bot");
  dialog.setAttribute("aria-label", "Просмотр и сохранение полного разбора жизни");
  const topbar = node("div", "numi-life-pdf-preview-topbar");
  const title = node("p", "", "ВАШ PDF-РАЗБОР");
  const closeButton = node("button", "", "←");
  closeButton.type = "button";
  closeButton.setAttribute("aria-label", "Вернуться к разбору");
  topbar.append(title, closeButton);

  const pages = node("div", "numi-life-pdf-preview-pages");
  pages.setAttribute("role", "region");
  pages.setAttribute("tabindex", "0");
  pages.setAttribute("aria-label", "Страницы PDF");

  const actions = node("div", "numi-life-pdf-preview-actions");
  const shareButton = node("button", "", enableBot ? "Поделиться PDF или сохранить в файлы" : "Скачать PDF");
  shareButton.type = "button";
  actions.append(shareButton);
  let saveBot = null, hint = null;
  if (enableBot) {
    saveBot = node("button", "", "Сохранить в бот");
    saveBot.type = "button";
    actions.append(saveBot);
    hint = node("p", "numi-life-pdf-save-hint", "Если встроенный браузер Telegram не сохраняет PDF, нажмите «Сохранить в бот» и скачайте разбор из чата.");
  }
  dialog.append(topbar, pages, actions);
  if (hint) dialog.append(hint);
  document.body.append(dialog);

  const preview = {dialog, pages, visible:new Set(), rendered:new Set(), observer:null, canvasTask:null, loadingTask:null, document:null, rendering:false, closed:false};
  const setMessage = (message) => {
    const status = node("p", "numi-life-pdf-preview-loading", message);
    status.setAttribute("role", "status");
    pages.replaceChildren(status);
  };
  const cleanup = () => {
    if (preview.closed) return;
    preview.closed = true;
    if (revokeUrlOnClose) URL.revokeObjectURL(url);
    preview.observer?.disconnect();
    preview.visible.clear();
    preview.canvasTask?.cancel();
    preview.loadingTask?.destroy().catch(()=>{});
    pages.replaceChildren();
    dialog.remove();
    if (activeLifePdfPreview===preview) activeLifePdfPreview=null;
  };
  const close = () => {
    if (dialog.open) dialog.close();
    else cleanup();
  };
  preview.close = close;
  activeLifePdfPreview=preview;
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
  if (enableBot && isTelegramAndroid()) void stageTelegramPdf().catch(error => console.warn("Подготовка PDF для Telegram:", error));
  if (saveBot) saveBot.addEventListener("click", async () => {
    if (saveBot.disabled || preview.closed) return;
    const initData = signedTelegramData();
    if (!initData) { alert("Чтобы отправить разбор в бот, откройте его через нашего Telegram-бота."); return; }
    saveBot.disabled = true;
    saveBot.textContent = "Отправляем PDF…";
    try {
      const response = await fetch('/api/year-android-download.php?send_bot=1', {
        method:'POST',credentials:'same-origin',cache:'no-store',
        headers:{'Content-Type':'application/pdf','X-Year-Bot':'1','X-Telegram-Init-Data':initData,'X-Year-Filename':encodeURIComponent(file.name),'X-PDF-Product':product},body:file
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
  try { canShare = typeof navigator.share === "function" && typeof navigator.canShare === "function" && navigator.canShare({files:[file]}); }
  catch (error) { if (!enableBot) throw error; }
  shareButton.addEventListener("click",async()=>{
    if (shareButton.disabled) return;
    if (!canShare) {
      if (enableBot && isTelegramAndroid()) { await downloadTelegramPdf(); return; }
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
        if (enableBot && isTelegramAndroid()) await downloadTelegramPdf();
        else alert("Не удалось открыть меню сохранения PDF.");
      }
    } finally {
      shareButton.disabled=false;
    }
  });

  dialog.showModal();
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
    const viewer=await getLifePdfViewer();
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
      const sheet=node("div","numi-life-pdf-preview-sheet");
      sheet.dataset.page=String(i+1);
      sheet.style.aspectRatio=size.width+" / "+size.height;
      return sheet;
    });
    pages.replaceChildren(...sheets);
    pages.scrollTop=0;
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
    setMessage("Не удалось показать страницы. Готовый PDF можно сохранить или отправить кнопками внизу.");
  });
}


