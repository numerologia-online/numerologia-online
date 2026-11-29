import test from "node:test";
import assert from "node:assert/strict";
import {readFile} from "node:fs/promises";

const source = (path) => readFile(new URL("../" + path, import.meta.url), "utf8");

const loadCore = async () => {
  const code = await source("pro/schools/classic/classic-core.js");
  return new Function(code.replace(/^export /gm,"")+"return {reduceClassic,lifePath,birthdayNumber,personalYear,personalMonth,personalDay,analyzeName,parseClassicDate,letterValue,numberMeaning};")();
};

test("Классическая школа изолирована от 22 энергий",async()=>{
  const classic=await source("pro/schools/classic/classic-core.js");
  const matrix=await source("numerology-core.js");
  assert.ok(!classic.includes("numerology-core.js"));
  assert.ok(matrix.includes("export const reduce22"));
  const hub=await source("pro/schools/index.html");
  const entry=await source("pro/schools/classic/index.html");
  const lesson=await source("pro/schools/classic/lesson/index.html");
  assert.match(hub, /hidden data-school-owner-link href="\/pro\/schools\/classic\/"/);
  assert.ok(entry.includes('<base href="../../../">'));
  assert.ok(lesson.includes('<base href="../../../../">'));
  assert.ok(entry.includes("classic-number-grid"));
  assert.ok(entry.includes("classic-date-form"));
  assert.ok(entry.includes("classic-name-form"));
  assert.ok(entry.includes('classic/lesson/?id=hello'));
});

test("Числа жизни, мастера, день рождения и прогнозные циклы",async()=>{
 const c=await loadCore();
 assert.deepEqual(Object.keys(c.numberMeaning).map(Number).sort((a,b)=>a-b),[1,2,3,4,5,6,7,8,9,11,22,33]);
 assert.equal(c.reduceClassic(11),11);
 assert.equal(c.reduceClassic(22),22);
 assert.equal(c.reduceClassic(33),33);
 assert.equal(c.reduceClassic(15),6);
 assert.equal(c.reduceClassic(33,false),6);
 assert.equal(c.lifePath({day:14,month:7,year:1990}).value,4);
 assert.equal(c.lifePath({day:11,month:11,year:2009}).value,33);
 assert.deepEqual(c.birthdayNumber({day:29}),{original:29,root:11});
 assert.equal(c.personalYear({day:14,month:7},2026),4);
 assert.equal(c.personalMonth({day:14,month:7},2026,10),5);
 assert.equal(c.personalDay({day:14,month:7},2026,10,12),8);
 assert.ok(c.parseClassicDate("29.02.2000"));
 assert.equal(c.parseClassicDate("29.02.2001"),null);
});

test("Русские и латинские имена, кириллица с Ё и мастер-число 22",async()=>{
 const c=await loadCore();
 const anna=c.analyzeName("АННА");
 assert.equal(anna.alphabet,"ru");
 assert.equal(anna.expression,5);
 assert.equal(anna.soul,2);
 assert.equal(anna.personality,3);
 assert.equal(c.analyzeName("МАРИЯ").expression,22);
 assert.equal(c.analyzeName("ANNA").alphabet,"en");
 assert.equal(c.letterValue("Ё","ru"),7);
 assert.equal(c.letterValue("Я","ru"),6);
 assert.ok(c.analyzeName("АННА Anna").error);
 assert.ok(c.analyzeName("123").error);
});

test("Двенадцать уроков сохраняют старые адреса и учебные материалы", async () => {
  const catalog = JSON.parse(await source("pro/schools/classic/manifest.json"));
  const ids = ["hello", "reduce", "masters", "path", "birthday", "alphabet", "expression", "soul", "personality", "year", "month", "final"];
  assert.equal(catalog.schema, "classic-school-curriculum-v1");
  assert.equal(catalog.guide, undefined, "The teaching articles are in the protected edition");
  assert.deepEqual(catalog.lessons.map(item => item.id), ids);
  assert.equal(new Set(catalog.lessons.map(item => item.stage)).size, 5);
  for (const [i, item] of catalog.lessons.entries()) {
    assert.equal(item.index, i + 1);
    assert.ok(item.title && item.lead && item.opening, item.id);
    assert.ok(item.minutes > 0, item.id);
    assert.equal(item.file, `pro/schools/classic/lessons/${item.id}.json`);
    assert.equal(item.workbook, undefined, "The public catalog contains only the outline");
    const data = JSON.parse(await source(item.file));
    assert.equal(data.id, item.id);
    assert.ok(data.sections.length >= 3 && data.sections.every(s => s.text?.length >= 35), item.id);
    assert.ok(data.quizzes.length >= 4 && data.quizzes.every(q => q.options.length >= 3 && q.correct >= 0 && q.correct < q.options.length && q.why), item.id);
  }
});

test("Обе страницы загружают модули с существующих защищённых адресов", async () => {
  const allowed = new Set(JSON.parse(await source("server/school-access/private/allowlist.json")));
  for (const path of ["pro/schools/classic/index.html", "pro/schools/classic/lesson/index.html"]) {
    const html = await source(path);
    assert.ok(allowed.has(path));
    assert.match(html, /name="robots" content="noindex,nofollow"/);
    for (const [, target] of html.matchAll(/(?:href|src)="(pro\/schools\/classic\/[^"?]+)\?v=/g)) {
      assert.ok(allowed.has(target), target);
      assert.ok((await source(target)).length, target);
    }
  }
});
