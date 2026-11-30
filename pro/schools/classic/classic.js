import { analyzeName, birthdayNumber, lifePath, parseClassicDate, personalDay, personalMonth, personalYear, reductionTrace } from './classic-core.js?v=20261129b';

export const courseURL = '/pro/schools/classic/';
export const lessonURL = id => `${courseURL}lesson/?id=${encodeURIComponent(id)}`;
export const byId = id => document.getElementById(id);
export function el(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined) node.textContent = text;
  return node;
}
export function button(text, className, action) {
  const control = el('button', className, text);
  control.type = 'button';
  control.addEventListener('click', action);
  return control;
}
export function link(text, url, className) {
  const anchor = el('a', className, text);
  anchor.href = url;
  return anchor;
}
export async function readJSON(path) {
  const response = await fetch(path);
  if (!response.ok) throw new Error('Не удалось загрузить материал');
  return response.json();
}
let bookRequest;
export function loadBook() {
  if (!bookRequest) bookRequest = readJSON('pro/schools/classic/manifest.json?v=20261129b')
    .then(book => {
      if (book.schema !== 'classic-school-curriculum-v1' || !book.lessons?.length) throw new Error('Не удалось загрузить программу');
      return book;
    }).catch(error => { bookRequest = null; throw error; });
  return bookRequest;
}
export const progressKey = 'numerologia-online-classic-progress-v1';
export const draftKey = id => 'numerologia-online-classic-workbook-1-' + id;
const transient = new Map();
export function readValue(key) {
  if (transient.has(key)) return transient.get(key);
  try { const value = sessionStorage.getItem(key); if (value !== null) return value; } catch { /* Browser storage may be disabled. */ }
  try { return localStorage.getItem(key); } catch { return null; }
}
export function writeValue(key, value) {
  try {
    localStorage.setItem(key, value);
    try { sessionStorage.removeItem(key); } catch { /* The local copy is available. */ }
    transient.delete(key);
    return 'local';
  } catch { /* Try keeping progress in the current tab. */ }
  try { sessionStorage.setItem(key, value); transient.delete(key); return 'session'; } catch { transient.set(key, value); return 'memory'; }
}
export function readProgress() {
  try { const list = JSON.parse(readValue(progressKey)); return new Set(Array.isArray(list) ? list : []); } catch { return new Set(); }
}
export function complete(id) {
  const passed = readProgress();
  passed.add(id);
  return writeValue(progressKey, JSON.stringify([...passed]));
}
export function minutes(value) {
  const word = value % 10 === 1 && value % 100 !== 11 ? 'минута' : value % 10 >= 2 && value % 10 <= 4 && !(value % 100 >= 12 && value % 100 <= 14) ? 'минуты' : 'минут';
  return `${value} ${word}`;
}
function showCourse(lessons) {
  const passed = readProgress();
  const next = lessons.find(lesson => !passed.has(lesson.id));
  const count = lessons.filter(lesson => passed.has(lesson.id)).length;
  const current = next || lessons[lessons.length - 1];
  const resume = readValue(draftKey(current.id)) !== null;
  byId('current-meta').textContent = next ? `Урок ${current.index} из ${lessons.length} · ${minutes(current.minutes)}` : 'Курс пройден';
  byId('current-title').textContent = next ? current.title : 'Итоговый разбор';
  byId('current-opening').textContent = next ? current.opening : 'Вернитесь к истории Веры, чтобы перечитать или дополнить свой ответ.';
  const action = byId('current-link');
  action.href = lessonURL(current.id) + (next ? '' : '&reading=1');
  const arrow = el('span', '', '→'); arrow.setAttribute('aria-hidden', 'true');
  action.replaceChildren(next ? (resume ? 'Продолжить урок' : 'Начать урок') : 'Открыть свой разбор', arrow);
  byId('progress-label').textContent = `Пройдено ${count} из ${lessons.length}`;
  byId('course-progress').max = lessons.length;
  byId('course-progress').value = count;
  const groups = new Map();
  for (const lesson of lessons) {
    if (!groups.has(lesson.stage)) groups.set(lesson.stage, []);
    groups.get(lesson.stage).push(lesson);
  }
  const fragment = document.createDocumentFragment();
  for (const [stage, items] of groups) {
    const group = el('details', 'chapter');
    group.open = stage === current.stage;
    const summary = el('summary');
    const done = items.filter(item => passed.has(item.id)).length;
    const total = el('span', 'chapter-count', `${done} / ${items.length}`);
    total.setAttribute('aria-label', `Пройдено ${done} из ${items.length}`);
    summary.append(el('strong', '', stage), total);
    group.append(summary);
    for (const lesson of items) {
      const finished = passed.has(lesson.id);
      const available = finished || lesson.id === next?.id;
      const row = available ? link('', lessonURL(lesson.id) + (finished ? '&review=1' : ''), 'lesson-row') : el('div', 'lesson-row');
      if (!available) { row.setAttribute('aria-disabled', 'true'); row.title = 'Откроется после предыдущего урока'; }
      if (lesson.id === next?.id) row.setAttribute('aria-current', 'step');
      const status = el('span', available ? 'row-status' : 'row-status lock-icon', available ? (finished ? '✓' : '→') : '');
      status.setAttribute('role', 'img');
      status.setAttribute('aria-label', finished ? 'Пройден' : available ? 'Текущий урок' : 'После предыдущего урока');
      row.append(el('span', 'row-index', String(lesson.index).padStart(2, '0')), el('span', 'row-title', lesson.title), el('span', 'row-meta', `${lesson.minutes} мин`), status);
      group.append(row);
    }
    fragment.append(group);
  }
  byId('lesson-list').replaceChildren(fragment);
}
const positions = {path: 'Жизненный путь', expression: 'Число выражения', heart: 'Число сердца', personality: 'Число личности'};
export function mountGuide(root, guide, initial = '1', onChange) {
  if (!guide?.entries) {
    root.replaceChildren(el('p', 'hint', 'Полные статьи доступны в закрытой версии школы.'));
    return () => {};
  }
  const picker = el('div', 'number-grid'); picker.setAttribute('role', 'group'); picker.setAttribute('aria-label', 'Выберите число');
  const article = el('article', 'guide-article');
  const sourceBox = el('details', 'guide-sources'); sourceBox.append(el('summary', '', 'О методе и источниках'));
  const method = el('p', '', 'Справочник использует символику западной нумерологии. Расчёты выполняются по правилам этой школы, с отдельной таблицей для кириллицы. Бытовые примеры и задания составлены для этого курса.');
  sourceBox.append(method);
  for (const source of guide.sources) {
    const anchor = link(source.title, source.url, 'source-link'); anchor.target = '_blank'; anchor.rel = 'noopener noreferrer'; sourceBox.append(anchor);
  }
  root.replaceChildren(picker, article, sourceBox);
  function select(requested, moveFocus = false) {
    const key = Object.hasOwn(guide.entries, String(requested)) ? String(requested) : '1';
    const entry = guide.entries[key];
    for (const control of picker.children) control.setAttribute('aria-pressed', String(control.value === key));
    const heading = el('h3', 'guide-title', `${key}. ${entry.title}`); heading.tabIndex = -1;
    article.replaceChildren(heading);
    for (const paragraph of entry.paragraphs) article.append(el('p', '', paragraph));
    article.append(el('h4', '', 'Как читать в разных позициях'));
    const meanings = el('dl', 'positions');
    for (const [id, label] of Object.entries(positions)) {
      const row = el('div'); row.append(el('dt', '', label), el('dd', '', entry.positions[id])); meanings.append(row);
    }
    article.append(meanings, el('h4', '', `Чем отличаются ${key} и ${entry.compare.number}`), el('p', '', entry.compare.text));
    const task = el('section', 'guide-case'); task.append(el('h4', '', 'Проверьте себя'), el('p', '', entry.case.question));
    const choices = el('div', 'case-choices');
    const feedback = el('div', 'feedback'); feedback.setAttribute('role', 'status');
    entry.case.choices.forEach((choice, index) => {
      const control = button(choice, 'case-choice', () => {
        for (const option of choices.children) option.setAttribute('aria-pressed', String(option === control));
        const correct = index === entry.case.answer; feedback.dataset.state = correct ? 'correct' : 'retry';
        feedback.replaceChildren(el('strong', '', correct ? 'Верно.' : 'Попробуйте ещё раз.'), entry.case.reasons[index]);
      });
      control.setAttribute('aria-pressed', 'false'); choices.append(control);
    });
    task.append(choices, feedback); article.append(task);
    article.append(button(`Прочитать о числе ${entry.compare.number} →`, 'text-button', () => {
      const target = String(entry.compare.number); select(target, true); onChange?.(target);
    }));
    if (moveFocus) { heading.focus({preventScroll: true}); heading.scrollIntoView({block: 'start'}); }
  }
  for (const [key, entry] of Object.entries(guide.entries)) {
    const control = button(key, '', () => { select(key); onChange?.(key); });
    control.value = key; control.setAttribute('aria-label', `Число ${key}. ${entry.title}`); picker.append(control);
  }
  select(initial);
  return select;
}
function formatDate(field) {
  field.addEventListener('input', () => {
    const position = field.selectionStart ?? field.value.length;
    const beforeCaret = field.value.slice(0, position).replace(/\D/g, '').length;
    const digits = field.value.replace(/\D/g, '').slice(0, 8);
    field.value = [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4)].filter(Boolean).join('.');
    let caret = beforeCaret + (beforeCaret > 2 ? 1 : 0) + (beforeCaret > 4 ? 1 : 0);
    field.setSelectionRange(caret, caret);
  });
}
function calendarDate(value) {
  const match = /^(\d{2})\.(\d{2})\.(\d{4})$/.exec(value);
  if (!match) return null;
  const [day, month, year] = match.slice(1).map(Number);
  const date = new Date(year, month - 1, day);
  return year >= 1900 && year <= 2200 && date.getMonth() === month - 1 && date.getDate() === day ? {day, month, year} : null;
}
function result(title, text) {
  const row = el('div', 'result-row'); row.append(el('strong', '', title), el('small', '', text)); return row;
}
function showDate(event) {
  event.preventDefault();
  const birth = parseClassicDate(byId('classic-date').value);
  const cycle = calendarDate(byId('cycle-date').value);
  const out = byId('date-result');
  if (!birth || !cycle) {
    out.replaceChildren(el('p', 'message', !birth ? 'Проверьте день, месяц и год рождения. Например, 14.07.1990.' : 'Введите существующую календарную дату с 1900 по 2200 год.'));
    return;
  }
  const path = lifePath(birth), birthday = birthdayNumber(birth);
  const year = personalYear(birth, cycle.year), month = personalMonth(birth, cycle.year, cycle.month);
  const day = personalDay(birth, cycle.year, cycle.month, cycle.day);
  const reduced = number => reductionTrace(number, false).at(-1);
  out.replaceChildren(
    result(`Жизненный путь · ${path.value}`, `День ${path.parts.day} + месяц ${path.parts.month} + год ${path.parts.year} = ${path.trace.join(' → ')}.`),
    result(`День рождения · ${birthday.original} / ${birthday.root}`, `Исходный день ${birthday.original}, корень ${birthday.root}.`),
    result(`Личный год · ${year}`, `${reduced(birth.day)} + ${reduced(birth.month)} + ${reduced(cycle.year)} = ${reductionTrace(reduced(birth.day) + reduced(birth.month) + reduced(cycle.year), false).join(' → ')}.`),
    result(`Личный месяц · ${month}`, `${year} + ${cycle.month} = ${reductionTrace(year + cycle.month, false).join(' → ')}.`),
    result(`Личный день · ${day}`, `${month} + ${cycle.day} = ${reductionTrace(month + cycle.day, false).join(' → ')}.`)
  );
}
function showName(event) {
  event.preventDefault();
  const report = analyzeName(byId('classic-name').value);
  const out = byId('name-result');
  if (report.error) { out.replaceChildren(el('p', 'message', report.error)); return; }
  const describe = (label, letters, total, number) => result(`${label} · ${number ?? 'нет букв'}`, letters.length ? `${letters.map(item => `${item.letter} (${item.number})`).join(' + ')} = ${reductionTrace(total).join(' → ')}.` : 'В этой группе нет букв для расчёта.');
  out.replaceChildren(describe('Выражение', report.letters, report.total, report.expression), describe('Сердце', report.letters.filter(item => item.vowel), report.heartTotal, report.soul), describe('Личность', report.letters.filter(item => !item.vowel), report.outerTotal, report.personality), el('p', 'hint', report.note));
}
function bindTools() {
  for (const tab of ['date', 'name']) {
    byId(tab + '-tab').addEventListener('click', () => {
      for (const type of ['date', 'name']) {
        byId(type + '-tab').setAttribute('aria-pressed', String(type === tab));
        byId(type + '-tool').hidden = type !== tab;
      }
    });
  }
  formatDate(byId('classic-date'));
  formatDate(byId('cycle-date'));
  const now = new Date();
  byId('cycle-date').value = [now.getDate(), now.getMonth() + 1, now.getFullYear()].map(part => String(part).padStart(2, '0')).join('.');
  byId('classic-date-form').addEventListener('submit', showDate);
  byId('classic-name-form').addEventListener('submit', showName);
  for (const [form, target] of [['classic-date-form', 'date-result'], ['classic-name-form', 'name-result']]) byId(form).addEventListener('input', () => byId(target).replaceChildren());
}
let selectNumber;
function showView() {
  const hash = location.hash.slice(1), number = /^number-(1[1]|22|33|[1-9])$/.exec(hash);
  const view = number || hash === 'classic-numbers' ? 'numbers' : hash === 'classic-calc' ? 'calc' : 'lessons';
  for (const panel of document.querySelectorAll('[data-panel]')) panel.hidden = panel.dataset.panel !== view;
  for (const anchor of document.querySelectorAll('[data-view]')) {
    if (anchor.dataset.view === view) anchor.setAttribute('aria-current', 'page'); else anchor.removeAttribute('aria-current');
  }
  if (view === 'numbers' && number && selectNumber) selectNumber(number[1]);
}
async function initDashboard() {
  const list = byId('lesson-list');
  list.setAttribute('aria-busy', 'true');
  byId('course-error').hidden = true;
  try {
    const book = await loadBook(); showCourse(book.lessons);
    if (!selectNumber) selectNumber = mountGuide(byId('classic-number-grid'), book.guide, '1', key => history.replaceState(history.state, '', `${courseURL}#number-${key}`));
    showView();
  }
  catch { byId('course-error').hidden = false; }
  finally { list.setAttribute('aria-busy', 'false'); }
}
if (byId('lesson-list')) {
  bindTools(); showView();
  window.addEventListener('hashchange', showView);
  for (const anchor of document.querySelectorAll('[data-view]')) anchor.addEventListener('click', event => {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    if (location.href !== anchor.href) history.pushState(null, '', anchor.href);
    showView();
  });
  window.addEventListener('popstate', showView);
  byId('course-retry').addEventListener('click', initDashboard);
  window.addEventListener('pageshow', event => { if (event.persisted) initDashboard(); });
  window.addEventListener('storage', event => { if (event.key === progressKey) initDashboard(); });
  initDashboard();
}
