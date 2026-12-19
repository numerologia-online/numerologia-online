import { findKarmicPrograms, findKarmicTail } from "/pro/compat-20261207-v1/pro/karmic-programs-secure.js";
import { loadPurposeReadings, getPurposeReading } from "/pro/compat-20261207-v1/pro/purpose-readings.js";
async function buildProPdfChapters(report) {
  var _a, _b, _c, _d, _e;
  if (!(report == null ? void 0 : report.matrixData) || !Array.isArray(report.karmicPrograms) || !Array.isArray(report.karmicTails)) {
    throw new Error("Данные кармических программ для PDF не готовы");
  }
  const {
    matrixData: matrix,
    karmicPrograms: programsBank,
    karmicTails: tailsBank,
    deepening
  } = report;
  const content = [];
  const add = (text, style = "paragraph") => {
    if (!text || !String(text).trim()) return;
    const item = { text: String(text), style };
    if (style === "eyebrow" || style === "chapter" || style === "sectionTitle" || style === "subheading") {
      item.headlineLevel = 1;
    }
    content.push(item);
  };
  const chapter = (title, lead) => {
    add("НУМЕРОЛОГИЯ ОНЛАЙН · ПЕРСОНАЛЬНЫЙ РАЗБОР", "eyebrow");
    add(title, "chapter");
    add(lead, "chapterLead");
  };
  const heading = (title) => add(title, "sectionTitle");
  const minor = (title, text) => {
    if (!text) return;
    add(title, "subheading");
    add(text);
  };
  const purposeReadings = await loadPurposeReadings(report.birth);
  chapter(
    "Ваше предназначение",
    "Четыре направления вашего жизненного пути, рассчитанные по вашей матрице."
  );
  const purposeSections = [
    ["Личное предназначение", "personal", matrix.purpose.personal],
    ["Социальное предназначение", "social", matrix.purpose.social],
    ["Общее предназначение", "general", matrix.purpose.general],
    ["Планетарное предназначение", "planetary", matrix.purpose.planetary]
  ];
  purposeSections.forEach(([title, scope, energy]) => {
    heading(title + " · энергия " + energy);
    add(getPurposeReading(purposeReadings, scope, energy));
  });
  chapter(
    "Кармические программы",
    "Ваш кармический хвост и программы, обнаруженные в матрице: как они проявляются, где повторяются и с чем можно работать."
  );
  const tail = findKarmicTail(matrix, tailsBank);
  const programs = findKarmicPrograms(matrix, programsBank);
  const tailCode = [matrix.tail.first, matrix.tail.second, matrix.bottom].join("-");
  const sectionLabels = [
    ["origins", "Другие возможные истории происхождения"],
    ["minus", "Как программа уводит жизнь в минус"],
    ["plus", "Как выглядит программа в плюсе"],
    ["practice", "Какие действия принимать, чтобы правильно проживать эту программу"]
  ];
  const card = (title, entry, guidance) => {
    heading(title);
    if (Array.isArray(guidance == null ? void 0 : guidance.approvedReading) && guidance.approvedReading.length === 5) {
      for (const part of guidance.approvedReading) {
        const paragraphs = String(part.text || "").split(/\n\s*\n/).filter(Boolean);
        paragraphs.forEach((paragraph, index) => {
          if (index === 0) minor(part.title, paragraph.trim());
          else add(paragraph.trim());
        });
      }
      return;
    }
    for (const part of (entry == null ? void 0 : entry.parts) || []) minor(part.title, part.text);
    if (guidance) {
      for (const [key, label] of sectionLabels) minor(label, guidance[key]);
    }
  };
  heading("Ваш кармический хвост: " + tailCode);
  if (tail) {
    const approvedProgramReading = ((_c = (_b = (_a = deepening == null ? void 0 : deepening.program) == null ? void 0 : _a[tailCode]) == null ? void 0 : _b.approvedReading) == null ? void 0 : _c.length) === 5 ? deepening.program[tailCode] : null;
    card(
      tail.title,
      tail,
      approvedProgramReading || ((_d = deepening == null ? void 0 : deepening.tail) == null ? void 0 : _d[tailCode]) || ((_e = deepening == null ? void 0 : deepening.tail) == null ? void 0 : _e[tail.code])
    );
  } else {
    add("Отдельная расшифровка кармического хвоста не найдена.");
  }
  const unique = programs.filter((program) => program.key !== (tail == null ? void 0 : tail.key));
  if (unique.length) {
    heading("Другие программы по сферам жизни");
    unique.forEach((program) => {
      var _a2, _b2;
      const type = program.karmicPlacement ? "Кармическая программа" : "Программа";
      card(
        type + " · " + program.code + " · " + program.title,
        program,
        ((_a2 = deepening == null ? void 0 : deepening.program) == null ? void 0 : _a2[program.code]) || ((_b2 = deepening == null ? void 0 : deepening.tail) == null ? void 0 : _b2[program.code])
      );
      const places = (program.matches || []).map((match) => match.label).filter(Boolean);
      if (places.length) {
        content.push({
          text: "Где обнаружена: " + places.join("; ") + ".",
          fontSize: 15,
          color: "#6a7680",
          lineHeight: 1.32,
          margin: [0, 0, 0, 12]
        });
      }
    });
  }
  return content;
}
export {
  buildProPdfChapters
};
