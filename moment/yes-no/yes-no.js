"use strict";
(() => {
  const $ = id => document.getElementById(id);
  const grid = $("yn-categories"), back = $("yn-all"), dialog = $("yn-dialog");
  const questionTitle = $("yn-dialog-title"), submit = $("yn-submit"), now = $("yn-now");
  let catalog = null, active = null, selectedQuestion = null, answerRequest = 0, answerController = null;
  const timeInput = $("yn-time-input"), timeForm = $("yn-time-form"),
    timeError = $("yn-time-error"), timeResult = $("yn-time-result");
  const currentTime = () => {
    const date = new Date();
    return String(date.getHours()).padStart(2, "0") + ":" +
      String(date.getMinutes()).padStart(2, "0");
  };
  const normalizeTime = value => {
    const digits = String(value || "").replace(/\D/g, "").slice(0, 4);
    return digits.length > 2 ? digits.slice(0, 2) + ":" + digits.slice(2) : digits;
  };
  const validTime = value => /^([01]\d|2[0-3]):[0-5]\d$/.test(value);
  let useCurrentTime = true;
  let pending = false;
  function resetAnswer() {
    timeResult.hidden = false;
    timeResult.dataset.empty = "true";
    timeResult.textContent = "Здесь появится ответ";
  }
  function cancelPending() {
    answerRequest++; answerController?.abort(); pending = false; submit.disabled = false;
    submit.textContent = "Получить ответ";
  }
  const scrollBehavior = () => window.matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth";
  async function confirmTime(value, scrollToAnswer = false, uncensoredMode = false) {
    if (!validTime(value)) {
      timeError.hidden = false;
      resetAnswer();
      timeInput.setAttribute("aria-invalid", "true");
      timeInput.focus();
      return;
    }
    timeError.hidden = true;
    timeInput.removeAttribute("aria-invalid");
    timeInput.value = value;
    timeInput.blur();
    const id = ++answerRequest;
    answerController?.abort();
    timeResult.hidden = false;
    delete timeResult.dataset.empty;
    if (!selectedQuestion) {
      timeResult.textContent = "Ответ на этот вопрос ещё готовится.";
      return;
    }
    timeResult.textContent = "Подготавливаем ответ.";
    answerController = new AbortController();
    const controller = answerController;
    pending = true;
    submit.disabled = true;
    submit.textContent = "Получаем ответ…";
    const timer = setTimeout(() => controller.abort(), 12000);
    try {
      const payload = {question:selectedQuestion.id,time:value};
      if (uncensoredMode) {
        let signed = window.Telegram?.WebApp?.initData;
        if (!signed) {
          try { signed = new URLSearchParams(location.hash.slice(1)).get("tgWebAppData"); } catch (_) {}
        }
        if (typeof signed === "string" && signed.length > 0 && signed.length <= 6000) payload.init_data = signed;
      }
      const response = await fetch(uncensoredMode ? "/api/numi-yesno-uncensored.php" : "/api/numi-yesno-answer.php", {method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json"},body:JSON.stringify(payload),cache:"no-store", signal:controller.signal});
      const data = await response.json();
      if (id !== answerRequest) return;
      if (uncensoredMode && (data.error === "AGE_REQUIRED" || data.error === "AGE_RESTRICTED")) {
        timeResult.textContent = data.error === "AGE_REQUIRED"
          ? "Для режима без цензуры 18+ укажите дату рождения в личном кабинете."
          : "Режим без цензуры доступен только с 18 лет.";
        if (data.error === "AGE_REQUIRED") {
          const link = document.createElement("a");
          link.href = "/?account=1";
          link.className = "yn-subscription-link";
          link.textContent = "Открыть личный кабинет";
          timeResult.append(link);
        }
        return;
      }
      if (uncensoredMode && data.error === "UNCENSORED_NOT_READY") {
        timeResult.textContent = "Ответ без цензуры для этого вопроса и времени ещё не написан.";
        return;
      }
      if(data.error==="DAILY_LIMIT_REACHED"||data.error==="LOGIN_REQUIRED"){
        const mustLogin=data.error==="LOGIN_REQUIRED";
        timeResult.textContent=mustLogin
          ? "Войдите в личный кабинет, чтобы использовать бесплатный вопрос дня."
          : "";
        if (!mustLogin) {
          const heading=document.createElement("h2");
          heading.textContent="Остались вопросы?";
          heading.style.cssText="font:500 24px/1.2 Georgia,serif;color:#173e31;margin:0 0 10px";
          const intro=document.createElement("p");
          intro.textContent="Сегодня вы уже получили свой бесплатный ответ. Дневной лимит общий для обычных ответов и режима без цензуры.";
          intro.style.cssText="margin:0 0 10px";
          const invite=document.createElement("p");
          invite.textContent="Станьте членом Клуба и получайте ответы на любые вопросы «Да / Нет» каждый день без ограничений, включая режим без цензуры (18+).";
          invite.style.cssText="margin:0";
          timeResult.replaceChildren(heading,intro,invite);
        }
        const link=document.createElement("a");
        link.href=mustLogin?"/?account=1":"/?account=1&club_offer=1";
        link.className="yn-subscription-link";
        link.textContent=mustLogin?"Войти в личный кабинет":"Вступить в Клуб · 490 ₽ в месяц";
        timeResult.append(link);
        return;
      }
      if (data.error === "ANSWER_NOT_READY") {timeResult.textContent = "Ответ на этот вопрос ещё готовится.";return;}
      if (!response.ok || data.ok !== true || typeof data.answer !== "string") throw Error("answer unavailable");
      const separator = data.answer.indexOf(".");
      if (separator < 0) {
        timeResult.textContent = data.answer;
        attachAnswerActions(data.answer, value, id);
        return;
      }
      const verdict = document.createElement("strong");
      verdict.className = "yn-answer-verdict";
      verdict.textContent = data.answer.slice(0, separator + 1);
      const explanation = document.createElement("p");
      explanation.className = "yn-answer-explanation";
      explanation.textContent = data.answer.slice(separator + 1).trim();
      timeResult.replaceChildren(verdict, explanation);
      attachAnswerActions(data.answer, value, id);
    } catch (error) {
      if (id === answerRequest) timeResult.textContent = "Не удалось получить ответ. Попробуйте ещё раз.";
    } finally {
      clearTimeout(timer);
      if (id === answerRequest) { pending = false; submit.disabled = false; submit.textContent = "Получить ответ"; }
      // Scroll only after an explicit question submission.
      if (scrollToAnswer && id === answerRequest && !dialog.hidden && !timeResult.hidden) {
        requestAnimationFrame(() => {
          if (id !== answerRequest || dialog.hidden || timeResult.hidden) return;
          const reduced = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
          timeResult.scrollIntoView({ behavior: reduced ? "auto" : "smooth", block: "center" });
        });
      }
    }
  }
  function attachAnswerActions(answerText, questionTime, requestId) {
    if (requestId !== answerRequest || !selectedQuestion || !answerText.trim()) return;
    const questionTitle = selectedQuestion.title;
    // Only the actual approved answer returned from PHP is saveable.
    const report = [
      '❓ Вопрос «Да или нет»',
      'Вопрос: ' + questionTitle,
      'Время вопроса: ' + questionTime,
      'Ответ: ' + answerText,
      '', '✨ Нумерология Онлайн',
      '🌐 Сайт: https://xn--c1adkkdfjbp1a4l.online/moment/yes-no/',
      '🤖 Бот: https://t.me/Numerologiaonline_bot'
    ].join('\n');
    const actions = document.createElement('div');
    actions.className = 'yn-telegram-actions';
    const save = document.createElement('button');
    save.type = 'button';
    save.className = 'yn-telegram-save';
    save.textContent = '❤️ Сохранить в боте Telegram';
    const share = document.createElement('button');
    share.type = 'button';
    share.className = 'yn-telegram-share';
    share.textContent = '💌 Отправить подружке';
    const status = document.createElement('p');
    status.className = 'yn-telegram-status';
    status.setAttribute('role', 'status');
    status.setAttribute('aria-live', 'polite');
    status.hidden = true;
    actions.append(save, share, status);
    save.addEventListener('click', async () => {
      save.disabled = true;
      status.textContent = 'Готовим сохранение в Telegram…';status.hidden = false;
      let loadTimer;
      try {
        const { saveAnswerToTelegram } = await Promise.race([
          import('../../telegram-answer-save.js?v=mobile-compat-20261210'),
          new Promise((_,reject)=>{loadTimer=setTimeout(()=>reject(Error('SAVE_LOAD_TIMEOUT')),15000);})
        ]);
        clearTimeout(loadTimer);
        await saveAnswerToTelegram(report, save, status);
      } catch {
        status.textContent = 'Не удалось открыть сохранение. Попробуйте ещё раз.';
        status.hidden = false;
      } finally { clearTimeout(loadTimer);save.disabled = false; }
    });
    share.addEventListener('click', () => (async function shareAnswerWithFallback(button, title, report, siteUrl, env = globalThis) {
  const { navigator, document, window } = env;
  const parent = button.parentElement;
  const feedback = parent.querySelector('[role="status"]');
  const tell = message => {
    if (feedback) { feedback.textContent = message; feedback.hidden = false; }
  };
  const selectVisibleAnswer = () => {
    try {
      const container = parent.parentElement;
      const target = container.querySelector('.moment-answer-text') || container;
      const selection = window.getSelection();
      const range = document.createRange();
      range.selectNodeContents(target); selection.removeAllRanges(); selection.addRange(range);
      if (typeof document.execCommand === 'function' && document.execCommand('copy')) {
        tell('Ответ скопирован. Открой нужный мессенджер и вставь его в сообщение.');
        return;
      }
    } catch (_) {}
    tell('Зажми текст ответа, выбери «Копировать» и вставь его в нужный мессенджер.');
  };
  if (button.__numiCopyAnswer === report) {
    tell('Копирую ответ…');
    let timer;
    try {
      if (typeof navigator.clipboard?.writeText !== 'function') { selectVisibleAnswer(); return; }
      const copy = navigator.clipboard.writeText(report);
      await Promise.race([copy,new Promise((_,reject)=>{timer=window.setTimeout(()=>reject(Error('COPY_TIMEOUT')),2000);})]);
      tell('Ответ скопирован. Открой нужный мессенджер и вставь его в сообщение.');
    } catch (_) { selectVisibleAnswer(); }
    finally { window.clearTimeout(timer); }
    return;
  }
  const android = /Android/i.test(navigator.userAgent || '');
  let timer;
  try {
    if (typeof navigator.share === 'function') {
      // Invoke on the original tap, before any network request or module load.
      const share = navigator.share({ title, text: report });
      if (!android) { await share; return; }
      const complete = await Promise.race([
        Promise.resolve(share).then(()=>true),
        new Promise(resolve=>{timer=window.setTimeout(()=>resolve(false),2000);})
      ]);
      if (complete) return;
    }
  } catch (error) {
    if (error?.name === 'AbortError' && !android) return;
  } finally { window.clearTimeout(timer); }
  // Reuse the same button and existing feedback line: no extra menu or controls.
  button.__numiCopyAnswer = report;
  button.textContent = '📋 Скопировать ответ';
  tell('Меню отправки не открылось. Нажми «Скопировать ответ» и вставь его в любой мессенджер.');
})(share, 'Ответ «Да или нет»', report, 'https://нумерология-онлайн.рф/'));
    timeResult.append(actions);
  }
  const node = (tag, cls, text) => {
    const el = document.createElement(tag);
    if (cls) el.className = cls;
    if (text !== undefined) el.textContent = text;
    return el;
  };
  function renderCategories() {
    grid.replaceChildren(...catalog.categories.map(category => {
      const group = node("div", "yn-topic-group");
      const toggle = node("button", "yn-topic");
      toggle.type = "button";
      toggle.setAttribute("aria-expanded", "false");
      const listId = "yn-category-" + category.id;
      toggle.setAttribute("aria-controls", listId);
      const icon = node("span", "yn-topic-icon", category.icon);
      icon.setAttribute("aria-hidden", "true");
      const words = node("span", "yn-topic-copy", category.title);
      const count = node("span", "yn-topic-count", String(category.count));
      const chevron = node("span", "yn-topic-arrow", "⌄");
      chevron.setAttribute("aria-hidden", "true");
      toggle.append(icon, words, count, chevron);
      const questions = node("div", "yn-questions-list");
      questions.id = listId;
      questions.hidden = true;
      questions.setAttribute("role", "group");
      questions.setAttribute("aria-label", category.title);
      questions.replaceChildren(...catalog.questions.filter(q => q.category === category.id).map(q => {
        const button = node("button", "yn-question", q.title);
        button.type = "button";
        button.setAttribute("aria-pressed", String(selectedQuestion?.id === q.id));
        button.addEventListener("click", () => selectQuestion(q));
        return button;
      }));
      toggle.addEventListener("click", () => openCategory(active === category.id ? null : category.id));
      group.dataset.category = category.id;
      group.append(toggle, questions);
      return group;
    }));
  }
  function openCategory(id) {
    if (id !== null && !catalog.categories.some(c => c.id === id)) return;
    active = id;
    for (const group of grid.children) {
      const expanded = group.dataset.category === id;
      group.querySelector(".yn-topic").setAttribute("aria-expanded", String(expanded));
      group.querySelector(".yn-questions-list").hidden = !expanded;
    }
  }
  function selectQuestion(q) {
    cancelPending();
    selectedQuestion = q;
    questionTitle.textContent = q.title;
    if (useCurrentTime || !validTime(timeInput.value)) {
      useCurrentTime = true;
      timeInput.value = currentTime();
    }
    timeInput.disabled = now.disabled = submit.disabled = false;
    timeError.hidden = true;
    resetAnswer();
    timeInput.removeAttribute("aria-invalid");
    renderCategories();
    openCategory(null);
    questionTitle.focus({preventScroll:true});
    dialog.scrollIntoView({behavior:scrollBehavior(),block:"start"});
  }
  timeInput.addEventListener("input", () => {
    useCurrentTime = false;
    cancelPending();
    const cleaned = normalizeTime(timeInput.value);
    if (timeInput.value !== cleaned) timeInput.value = cleaned;
    resetAnswer();
    timeError.hidden = cleaned.length !== 5 || validTime(cleaned);
    if (!timeError.hidden) timeInput.setAttribute("aria-invalid", "true");
    else timeInput.removeAttribute("aria-invalid");
  });
  function askQuestion(event) {
    event.preventDefault();
    if (pending) return;
    if (!selectedQuestion) {
      grid.scrollIntoView({behavior:scrollBehavior(),block:"start"});
      grid.querySelector(".yn-topic")?.focus({preventScroll:true});
      return;
    }
    confirmTime(useCurrentTime ? currentTime() : normalizeTime(timeInput.value), true);
  }
  submit.addEventListener("click", askQuestion);
  timeForm.addEventListener("submit", askQuestion);
  const uncensored = $("yn-uncensored");
  uncensored?.addEventListener("click", () => {
    if (pending) return;
    if (!selectedQuestion) {
      grid.scrollIntoView({behavior:scrollBehavior(),block:"start"});
      grid.querySelector(".yn-topic")?.focus({preventScroll:true});
      return;
    }
    confirmTime(useCurrentTime ? currentTime() : normalizeTime(timeInput.value), true, true);
  });
  now.addEventListener("click", () => {
    cancelPending();
    useCurrentTime = true;
    timeInput.value = currentTime();
    timeInput.removeAttribute("aria-invalid");
    timeError.hidden = true;
    resetAnswer();
  });
  timeInput.value = currentTime();
  document.addEventListener("keydown", event => {
    if (event.key === "Escape" && active !== null) {
      const group = Array.from(grid.children).find(el => el.dataset.category === active);
      openCategory(null);
      group?.querySelector(".yn-topic")?.focus();
    }
  });
  back.addEventListener("click", () => window.location.assign("../../"));
  $("yn-answer-close")?.addEventListener("click", () => {
    cancelPending();
    selectedQuestion = null;
    useCurrentTime = true;
    timeInput.value = currentTime();
    timeInput.removeAttribute("aria-invalid");
    timeError.hidden = true;
    questionTitle.textContent = "Выберите вопрос ниже";
    resetAnswer();
    if (catalog) { renderCategories(); openCategory(null); }
    window.scrollTo({top:0,behavior:scrollBehavior()});
  });
  (async () => {
    try {
      const response = await fetch("./questions.json?v=3", {cache:"default"});
      if (!response.ok) throw Error("catalog request");
      const data = await response.json();
      if (data.categories?.length !== 7 || data.questions?.length !== 100 ||
        new Set(data.questions.map(q => q.id)).size !== 100 ||
        new Set(data.questions.map(q => q.title)).size !== 100) throw Error("catalog integrity");
      const ids = new Set(data.categories.map(c => c.id));
      if (data.questions.some(q => !ids.has(q.category))) throw Error("category mismatch");
      for (const c of data.categories) {
        if (data.questions.filter(q => q.category === c.id).length !== c.count)
          throw Error("category count");
      }
      catalog = data;
      renderCategories();
      const param = new URLSearchParams(location.search).get("category");
      if (param && ids.has(param)) openCategory(param);
    } catch (error) {
      grid.replaceChildren(node("p", "yn-error", "Не удалось открыть темы. Обновите страницу."));
      console.error("NUMI_YES_NO", error);
    }
  })();
})();
