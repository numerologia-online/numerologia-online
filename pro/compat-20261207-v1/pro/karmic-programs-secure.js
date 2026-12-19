import { readProJson } from "/pro/compat-20261207-v1/pro/secure-reader.js";
import { findKarmicPrograms, findKarmicTail, getMatrixTriples } from "/pro/compat-20261207-v1/karmic-programs.js";
const keyFor = (values) => [...values].map(Number).sort((left, right) => left - right).join("-");
function parseProgramLibrary(source) {
  const entries = [...source.matchAll(/^## ([\d-]+) «(.+)»\s*\n+### Незакрытая история прошлой жизни\s*\n+([^]+?)\s*\n+### Как это влияет на эту жизнь\s*\n+([^]+?)\s*\n+### Главная задача души\s*\n+([^]+?)(?=\n+## |\s*$)/gm)];
  return entries.map(([, code, title, past, present, task]) => ({
    key: keyFor(code.split("-")),
    code,
    title,
    parts: [
      { title: "Незакрытая история прошлой жизни", text: past.trim() },
      { title: "Как это влияет на эту жизнь", text: present.trim() },
      { title: "Главная задача души", text: task.trim() }
    ]
  }));
}
async function loadKarmicReport(birth) {
  const report = await readProJson("karma", birth);
  return {
    programs: report.programs.map((entry) => ({ ...entry, key: keyFor(entry.code.split("-")) })),
    tails: parseProgramLibrary(report.tails),
    deepening: report.deepening
  };
}
export {
  findKarmicPrograms,
  findKarmicTail,
  getMatrixTriples,
  loadKarmicReport
};
