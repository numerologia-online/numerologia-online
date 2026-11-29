import { alphabets, letterValue } from '../classic-core.js?v=20261129b';
import { byId, button, complete, courseURL, draftKey, el, lessonURL, link, loadBook, mountGuide, minutes, readJSON, readProgress, readValue, writeValue } from '../classic.js?v=20261129c';

const steps = ['Правило', 'Пример', 'Практика'];
const body = byId('lesson-body');
const nav = byId('step-nav');
let lessons, lesson, unit, position, draft, guide;
const readingKey = 'numerologia-online-classic-final-reading-1';
let loadSerial = 0;
let storageMode = 'local';
function restore(unit, fresh) {
  let stored;
  try { stored = fresh ? null : JSON.parse(readValue(draftKey(lesson.id))); } catch { /* An older or interrupted draft can be restarted. */ }
  const inRange = (value, max) => Number.isInteger(value) && value >= 0 && value < max;
  return {
    step: inRange(stored?.step, steps.length) ? stored.step : 0,
    question: inRange(stored?.question, unit.exercises.length) ? stored.question : 0,
    answer: typeof stored?.answer === 'string' ? stored.answer : '',
    solved: stored?.solved === true,
    writing: Boolean(unit.writing && stored?.writing),
    compared: Boolean(unit.writing && stored?.compared),
    finished: stored?.finished === true && readProgress().has(lesson.id)
  };
}
function save() { writeValue(draftKey(lesson.id), JSON.stringify(draft)); }
function focusPanel() {
  const target = body.querySelector('h2');
  if (target) { target.tabIndex = -1; target.focus({preventScroll: true}); }
  const top = nav.hidden ? body : nav;
  if (top.getBoundingClientRect().top < 0) top.scrollIntoView({block: 'start'});
}
function changeStep(index) {
  draft.step = index; draft.finished = false; save(); renderStep(); focusPanel();
}
function sectionTitle(title) { return el('h2', 'sheet-title', title); }
function appendActions(panel, title, action) {
  const actions = el('div', 'actions');
  actions.append(button(title, 'button primary', action));
  panel.append(actions);
}
function rulePanel(panel) {
  panel.append(sectionTitle(unit.rule), el('p', '', unit.text));
  appendActions(panel, 'Посмотреть пример →', () => changeStep(1));
}
function examplePanel(panel) {
  panel.append(sectionTitle(unit.subject));
  const rows = el('dl', 'worked');
  for (const [label, value] of unit.rows) {
    const row = el('div'); row.append(el('dt', '', label), el('dd', '', value)); rows.append(row);
  }
  panel.append(rows, el('p', '', unit.takeaway));
  appendActions(panel, 'Попробовать самостоятельно →', () => changeStep(2));
}
function answerFields(form, question, answer, onEdit) {
  const field = el('fieldset', 'field');
  field.append(el('legend', '', question.prompt));
  let controls;
  if (question.options) {
    const list = el('div', 'choices');
    controls = question.options.map((option, index) => {
      const label = el('label', 'choice');
      const input = el('input'); input.type = 'radio'; input.name = 'answer'; input.value = String(index); input.checked = answer === input.value;
      input.addEventListener('change', () => onEdit(input.value));
      label.append(input, el('span', '', option)); list.append(label); return input;
    });
    field.append(list);
  } else {
    const label = el('label', 'input-label', 'Ваш ответ');
    const input = el('input'); input.type = 'text'; input.name = 'answer'; input.inputMode = 'numeric'; input.maxLength = 6; input.autocomplete = 'off'; input.placeholder = 'Введите число'; input.value = answer;
    input.addEventListener('input', () => onEdit(input.value));
    label.append(input); field.append(label); controls = [input];
  }
  form.append(field);
  return controls;
}
function practicePanel(panel) {
  const question = unit.exercises[draft.question];
  panel.append(sectionTitle(lesson.id === 'final' ? 'Самостоятельный разбор' : 'Проверьте себя'));
  if (unit.exercises.length > 1) panel.append(el('p', 'practice-count', `Задание ${draft.question + 1} из ${unit.exercises.length}`));
  const form = el('form'); form.noValidate = true;
  const feedback = el('div', 'feedback'); feedback.setAttribute('role', 'status');
  const controls = answerFields(form, question, draft.answer, value => {
    draft.answer = value; draft.solved = false; save(); feedback.replaceChildren(); delete feedback.dataset.state;
  });
  const actions = el('div', 'actions');
  const check = el('button', 'button primary', 'Проверить'); check.type = 'submit';
  actions.append(check);
  if (question.hint) actions.append(button('Подсказка', 'text-button', () => {
    feedback.dataset.state = 'hint'; feedback.replaceChildren(el('strong', '', 'Подсказка'), question.hint);
  }));
  form.append(feedback, actions); panel.append(form);
  const last = draft.question === unit.exercises.length - 1;
  function showRight() {
    for (const control of controls) control.disabled = true;
    feedback.dataset.state = 'correct'; feedback.replaceChildren(el('strong', '', 'Верно!'), question.why);
    const next = button('Следующее задание →', 'button primary', () => {
      draft.question++; draft.solved = false; draft.answer = '';
      save(); renderStep(); focusPanel();
    });
    actions.replaceChildren(next);
    return next;
  }
  form.addEventListener('submit', event => {
    event.preventDefault();
    if (draft.solved) return;
    const value = draft.answer.trim();
    if (value === '' || (!question.options && !/^\d+$/.test(value))) {
      feedback.dataset.state = 'retry'; feedback.textContent = question.options ? 'Выберите один ответ.' : 'Введите ответ цифрами.';
      controls[0].focus(); return;
    }
    if (Number(value) === question.answer) {
      draft.solved = true;
      if (last) {
        if (unit.writing) { draft.writing = true; } else { storageMode = complete(lesson.id); draft.finished = true; }
        save(); renderStep(); focusPanel();
      } else { save(); showRight().focus({preventScroll: true}); }
    } else {
      const message = question.options ? question.feedback[Number(value)] : question.mistakes?.[value] || question.hint;
      feedback.dataset.state = 'retry'; feedback.replaceChildren(el('strong', '', 'Попробуйте ещё раз'), message);
    }
  });
  if (draft.solved) showRight();
}
function writingPanel(panel) {
  const task = unit.writing;
  panel.append(sectionTitle('Напишите Вере'), el('p', '', task.prompt));
  const label = el('label', 'writing-area', 'Ваш разбор');
  const input = el('textarea'); input.rows = 5; input.maxLength = 8000; input.value = readValue(readingKey) || ''; label.append(input); panel.append(label);
  const note = el('small', 'hint', 'Черновик сохраняется в этом браузере.'); panel.append(note);
  const example = el('section', 'final-model'); example.hidden = !draft.compared;
  const criteria = el('ul'); for (const line of task.criteria) criteria.append(el('li', '', line));
  example.append(el('h3', '', 'Один из возможных ответов'), el('p', '', task.model), el('h3', '', 'Сверьте свой текст'), criteria);
  const actions = el('div', 'actions'); const feedback = el('p', 'feedback'); feedback.setAttribute('role', 'status');
  const action = button('', 'button primary', () => {
    if (!input.value.trim()) { feedback.textContent = 'Запишите свой вариант ответа Вере. Его можно будет поправить после сравнения.'; input.focus(); return; }
    if (!draft.compared) {
      draft.compared = true; save(); example.hidden = false; action.textContent = 'Сохранить и завершить курс';
      const title = example.querySelector('h3'); title.tabIndex = -1; title.focus();
    } else {
      storageMode = complete(lesson.id); draft.finished = true; save(); renderStep(); focusPanel();
    }
  });
  action.textContent = draft.compared ? 'Сохранить и завершить курс' : 'Сверить с примером';
  input.addEventListener('input', () => {
    feedback.replaceChildren(); const mode = writeValue(readingKey, input.value);
    note.textContent = mode === 'local' ? 'Черновик сохранён в этом браузере.' : mode === 'session' ? 'Черновик сохранён в этой вкладке.' : 'Браузер не сохраняет черновики. Скопируйте свой текст перед выходом.';
  });
  actions.append(action); panel.append(example, feedback, actions);
}
function finishPanel() {
  nav.hidden = true;
  const next = lessons[position + 1];
  const panel = el('section', 'finish');
  panel.append(el('p', 'overline', next ? `Урок ${position + 1} из ${lessons.length}` : `${lessons.length} из ${lessons.length} уроков`), el('h2', '', next ? 'Урок пройден' : 'Вы прошли курс!'));
  if (next) {
    const explanation = el('p', 'finish-reason'); explanation.append(el('strong', '', 'Верно! '), unit.exercises[unit.exercises.length - 1].why);
    panel.append(explanation, el('p', '', `Следующий урок: «${next.title}».`));
  } else if (unit.writing) {
    const written = readValue(readingKey);
    if (written) panel.append(el('h3', '', 'Ваш разбор'), el('p', 'saved-reading', written));
    panel.append(button(written ? 'Редактировать разбор' : 'Написать свой разбор', 'text-button', () => {
      draft.finished = false; draft.writing = true; draft.step = 2; draft.compared = Boolean(written); save(); renderStep(); focusPanel();
    }));
  }
  if (storageMode !== 'local') panel.append(el('p', 'hint', storageMode === 'session' ? 'Этот браузер сохраняет прогресс только в текущей вкладке.' : 'Хранилище браузера отключено. Продолжайте в этой вкладке, пока она открыта.'));
  const actions = el('div', 'actions');
  if (next) {
    const forward = link('Следующий урок →', lessonURL(next.id), 'button primary');
    if (storageMode === 'memory') forward.addEventListener('click', event => { event.preventDefault(); history.pushState(null, '', forward.href); start(); window.scrollTo(0, 0); });
    actions.append(forward, link('К программе', courseURL, 'text-button'));
  } else actions.append(link('Вернуться к программе', courseURL, 'button primary'));
  panel.append(actions, button('Пройти урок ещё раз', 'text-button', () => { draft = restore(unit, true); save(); renderStep(); focusPanel(); }));
  body.replaceChildren(panel);
}
function renderStep() {
  if (draft.finished) { finishPanel(); return; }
  nav.hidden = false; nav.replaceChildren();
  steps.forEach((label, index) => {
    const control = button('', index < draft.step ? 'past' : '', () => changeStep(index));
    const digit = el('span', '', String(index + 1)); digit.setAttribute('aria-hidden', 'true');
    control.append(digit, label); control.setAttribute('aria-label', `Шаг ${index + 1}. ${label}`);
    if (index === draft.step) control.setAttribute('aria-current', 'step');
    nav.append(control);
  });
  const panel = el('section', 'sheet');
  [rulePanel, examplePanel, draft.writing && unit.writing ? writingPanel : practicePanel][draft.step](panel);
  body.replaceChildren(panel);
}
function extra(title) {
  const box = el('details', 'extra'), content = el('div', 'extra-body');
  box.append(el('summary', '', title), content); byId('extras').append(box);
  return content;
}
function reference() {
  if (['alphabet', 'expression', 'soul', 'personality', 'final'].includes(lesson.id)) {
    const content = extra('Шпаргалка по буквам');
    for (const [lang, letters] of Object.entries(alphabets)) {
      const table = el('table', 'letter-table');
      table.append(el('caption', '', lang === 'ru' ? 'Кириллица с буквой Ё' : 'Латиница'));
      const head = table.createTHead().insertRow();
      for (let i = 1; i <= 9; i++) { const th = el('th', '', i); th.scope = 'col'; head.append(th); }
      let row; const rows = table.createTBody();
      for (const letter of letters) { if (letterValue(letter, lang) === 1) row = rows.insertRow(); row.insertCell().textContent = letter; }
      content.append(table);
    }
  }
  if (guide && unit.referenceNumbers?.length) {
    const panel = extra('Справочник чисел · ' + unit.referenceNumbers.join(', '));
    const disclosure = panel.parentElement;
    function showGuide() {
      if (!disclosure.open) return;
      mountGuide(panel, guide, String(unit.referenceNumbers[0]));
      disclosure.removeEventListener('toggle', showGuide);
    }
    disclosure.addEventListener('toggle', showGuide);
  }
}
function morePractice() {
  const content = extra('Ещё вопросы по теме');
  let index = 0;
  function draw() {
    const q = lesson.quizzes[index];
    const form = el('form'); form.noValidate = true;
    const feedback = el('div', 'feedback'); feedback.setAttribute('role', 'status');
    let selected = '';
    const controls = answerFields(form, {prompt: q.question, options: q.options}, '', value => { selected = value; feedback.replaceChildren(); });
    const actions = el('div', 'actions'); const check = el('button', 'button primary', 'Проверить ответ'); check.type = 'submit'; actions.append(check);
    form.append(feedback, actions);
    form.addEventListener('submit', event => {
      event.preventDefault();
      const right = selected !== '' && Number(selected) === q.correct;
      feedback.dataset.state = right ? 'correct' : 'retry';
      feedback.textContent = selected === '' ? 'Выберите один ответ.' : (right ? 'Верно! ' : 'Попробуйте ещё раз. ') + q.why;
      if (!right) return;
      controls.forEach(input => { input.disabled = true; });
      const again = index < lesson.quizzes.length - 1;
      const next = button(again ? 'Дальше →' : 'Повторить вопросы', 'text-button', () => { index = again ? index + 1 : 0; draw(); content.querySelector('input')?.focus(); });
      actions.replaceChildren(next); next.focus({preventScroll: true});
    });
    content.replaceChildren(el('p', 'practice-count', `Вопрос ${index + 1} из ${lesson.quizzes.length}`), form);
  }
  draw();
}
function extras() {
  byId('extras').replaceChildren();
  reference();
  const notes = extra(lesson.id === 'final' ? 'Тетрадь для своего разбора' : 'Тетрадь урока');
  notes.append(el('p', '', lesson.practice));
  const key = 'numerologia-online-classic-notes-' + lesson.id;
  const field = el('textarea'); field.maxLength = 8000; field.rows = 4; field.value = readValue(key) || ''; field.setAttribute('aria-label', 'Мои расчёты и заметки'); field.placeholder = 'Мои расчёты и заметки';
  const status = el('small', '', 'Черновик хранится в этом браузере.');
  field.addEventListener('input', () => {
    const mode = writeValue(key, field.value); status.textContent = mode === 'local' ? 'Черновик сохранён в этом браузере.' : mode === 'session' ? 'Черновик сохранён в этой вкладке.' : 'Перед выходом скопируйте текст: браузер не сохраняет черновики.';
  });
  notes.append(field, status);
  if (lesson.rubric?.length) {
    notes.append(el('h3', '', 'Самопроверка'));
    lesson.rubric.forEach((text, i) => {
      const label = el('label', 'rubric'), input = el('input'); input.type = 'checkbox';
      const itemKey = `${key}-rubric-${i}`; input.checked = readValue(itemKey) === '1'; input.addEventListener('change', () => writeValue(itemKey, input.checked ? '1' : '0'));
      label.append(input, text); notes.append(label);
    });
  }
  if (lesson.quizzes?.length) morePractice();
  const referenceNotes = extra('Подробный конспект');
  for (const section of lesson.sections) {
    referenceNotes.append(el('h3', '', section.heading), el('p', '', section.text));
    if (section.example) referenceNotes.append(el('p', 'hint', section.example));
  }
}
function notice(title, message, action) {
  byId('lesson-title').textContent = title;
  byId('lesson-meta').textContent = 'Классическая нумерология';
  document.title = `${title} | Классическая нумерология`;
  nav.hidden = true; byId('extras').replaceChildren();
  const panel = el('div', 'sheet'); panel.append(el('p', '', message));
  const actions = el('div', 'actions'); actions.append(action); panel.append(actions); body.replaceChildren(panel);
}
async function start() {
  const serial = ++loadSerial, params = new URLSearchParams(location.search), id = params.get('id') || 'hello';
  body.setAttribute('aria-busy', 'true');
  try {
    const book = await loadBook();
    if (serial !== loadSerial) return;
    lessons = book.lessons; guide = book.guide; position = lessons.findIndex(item => item.id === id);
    if (position < 0) { notice('Такого урока нет', 'Выберите тему в программе курса.', link('К программе', courseURL, 'button primary')); return; }
    const passed = readProgress();
    const missing = lessons.slice(0, position).find(item => !passed.has(item.id));
    if (missing && !passed.has(id)) { notice('Урок откроется чуть позже', `Сначала пройдите урок «${missing.title}».`, link('Перейти к уроку', lessonURL(missing.id), 'button primary')); return; }
    const item = lessons[position];
    const data = await readJSON(item.file + '?v=20261129b');
    if (serial !== loadSerial) return;
    if (data.id !== id || !item.workbook?.exercises?.length) throw new Error('Неполные материалы');
    lesson = data; unit = item.workbook;
    const review = params.get('review') === '1';
    draft = restore(unit, review);
    const openReading = unit.writing && passed.has(id) && params.get('reading') === '1';
    if (openReading) {
      draft.step = 2;
      draft.writing = true;
      draft.finished = false;
    }
    if (review || openReading) history.replaceState(history.state, '', lessonURL(id));
    save(); document.title = `${item.title} | Классическая нумерология`;
    byId('lesson-meta').textContent = `Урок ${position + 1} из ${lessons.length} · ${minutes(item.minutes)}`;
    byId('lesson-title').textContent = item.title;
    extras(); renderStep();
  } catch {
    if (serial === loadSerial) notice('Урок пока не загрузился', 'Проверьте подключение и попробуйте ещё раз.', button('Повторить загрузку', 'button primary', start));
  } finally { if (serial === loadSerial) body.setAttribute('aria-busy', 'false'); }
}
window.addEventListener('popstate', start);
start();
