import { analyzeName, birthdayNumber, lifePath, numberMeaning, parseClassicDate, personalDay, personalMonth, personalYear, reductionTrace } from './classic-core.js?v=20261129a';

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
export async function loadCourse() {
  const course = await readJSON('pro/schools/classic/manifest.json?v=20261129a');
  if (course.schema !== 'classic-school-curriculum-v1' || !course.lessons?.length) throw new Error('Не удалось загрузить программу');
  return course.lessons;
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
  byId('current-title').textContent = next ? current.title : 'Ваш первый разбор готов';
  const action = byId('current-link');
  action.href = lessonURL(current.id) + (next ? '' : '&review=1');
  const arrow = el('span', '', '→'); arrow.setAttribute('aria-hidden', 'true');
  action.replaceChildren(next ? (resume ? 'Продолжить урок' : 'Начать урок') : 'Повторить практику', arrow);
  byId('cover-number').textContent = current.mark;
  byId('cover-caption').textContent = current.caption;
  byId('progress-label').textContent = `${count} из ${lessons.length}`;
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
function bindDictionary() {
  const grid = byId('classic-number-grid');
  function select(key) {
    for (const control of grid.children) control.setAttribute('aria-pressed', String(control.value === key));
    const meaning = numberMeaning[key];
    const panel = byId('meaning');
    panel.replaceChildren(el('h3', '', `${key} · ${meaning.name}`));
    for (const [label, text] of [['Сильная сторона', meaning.plus], ['Трудность', meaning.shadow], ['Попробуйте', meaning.tip]]) {
      const p = el('p'); p.append(el('strong', '', label + '. '), text); panel.append(p);
    }
  }
  for (const key of Object.keys(numberMeaning)) {
    const control = button(key, '', () => select(key));
    control.value = key;
    control.setAttribute('aria-label', `Число ${key}`);
    grid.append(control);
  }
  select('1');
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
  bindDictionary();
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
  function openResource() {
    const target = byId(location.hash.slice(1));
    if (target?.classList.contains('resource')) { target.open = true; target.scrollIntoView(); }
  }
  window.addEventListener('hashchange', openResource);
  openResource();
}
async function initDashboard() {
  const list = byId('lesson-list');
  list.setAttribute('aria-busy', 'true');
  byId('course-error').hidden = true;
  try { const lessons = await loadCourse(); showCourse(lessons); }
  catch { byId('course-error').hidden = false; }
  finally { list.setAttribute('aria-busy', 'false'); }
}
if (byId('lesson-list')) {
  bindTools();
  byId('course-retry').addEventListener('click', initDashboard);
  window.addEventListener('pageshow', event => { if (event.persisted) initDashboard(); });
  window.addEventListener('storage', event => { if (event.key === progressKey) initDashboard(); });
  initDashboard();
}
