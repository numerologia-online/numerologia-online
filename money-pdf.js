const PDF_SCRIPT = "https://cdn.jsdelivr.net/npm/pdfmake@0.2/build/pdfmake.min.js";
const PDF_FONTS = "https://cdn.jsdelivr.net/npm/pdfmake@0.2/build/vfs_fonts.js";

let pdfMakeLoading;

const loadScript = (src) => new Promise((resolve, reject) => {
  const existing = [...document.scripts].find((script) => script.src === src);
  if (existing) {
    if (window.pdfMake) return resolve();
    existing.addEventListener("load", resolve, { once: true });
    existing.addEventListener("error", reject, { once: true });
    return;
  }
  const script = document.createElement("script");
  script.src = src;
  script.async = true;
  script.onload = resolve;
  script.onerror = reject;
  document.head.append(script);
});

const getPdfMake = () => {
  if (window.pdfMake) return Promise.resolve(window.pdfMake);
  if (!pdfMakeLoading) {
    pdfMakeLoading = loadScript(PDF_SCRIPT)
      .then(() => loadScript(PDF_FONTS))
      .then(() => window.pdfMake);
  }
  return pdfMakeLoading;
};

const formatDate = ({ day, month, year }) =>
  `${String(day).padStart(2, "0")}.${String(month).padStart(2, "0")}.${year}`;

const escXml = (value) => String(value)
  .replace(/&/g, "&amp;")
  .replace(/</g, "&lt;")
  .replace(/>/g, "&gt;")
  .replace(/"/g, "&quot;");

const asParagraphs = (value, style = "paragraph") => (Array.isArray(value) ? value : [value])
  .filter(Boolean)
  .flatMap((text) => String(text).split("\n\n"))
  .map((text) => text.trim())
  .filter(Boolean)
  .map((text) => ({ text, style }));

const createSection = ({ label, lead, text, ritual, ritualTitle, advice }) => [
  {
    stack: [
      ...(label ? [{ text: label, style: "sectionKicker" }] : []),
      ...(lead ? [{ text: lead, style: "sectionTitle" }] : [])
    ],
    margin: [0, 20, 0, 0]
  },
  ...asParagraphs(text),
  ...(ritual ? [
    {
      table: {
        widths: ["*"],
        body: [[{
          fillColor: "#FBF3DE",
          margin: [18, 14, 18, 14],
          stack: [
            { text: ritualTitle || "Как использовать", style: "ritualTitle" },
            ...asParagraphs(ritual, "ritualText")
          ]
        }]]
      },
      layout: {
        hLineWidth: () => 0.65,
        vLineWidth: () => 0.65,
        hLineColor: () => "#D8B766",
        vLineColor: () => "#D8B766"
      },
      margin: [0, 8, 0, 14]
    }
  ] : []),
  ...(advice ? [{
    table: {
      widths: ["*"],
      body: [[{
        fillColor: "#F3F6F8",
        margin: [16, 12, 16, 12],
        text: advice,
        style: "advice"
      }]]
    },
    layout: {
      hLineWidth: () => 0.45,
      vLineWidth: () => 0.45,
      hLineColor: () => "#B9C3CF",
      vLineColor: () => "#B9C3CF"
    },
    margin: [0, 4, 0, 10]
  }] : [])
];

// The approved cover is a small JPEG, loaded only when exporting a PDF.
// The code itself is drawn from slim serif digit outlines, so all four digits
// remain sharp at any print size and never depend on the device's fonts.
const wealthCodeSvg = (code, outlines) => {
  const digits = String(code);
  const items = [...digits].map(digit => outlines.glyphs[digit]);
  if (!items.length || items.some(item => !item)) {
    return { text: digits, fontSize: 64, color: "#986C27", bold: false, alignment: "center" };
  }
  const spacing = 3.5;
  const scale = Math.min(85 / outlines.units, (310 - spacing * (items.length - 1)) / items.reduce((sum, item) => sum + item[0], 0));
  const width = items.reduce((sum, item) => sum + item[0] * scale, 0) + spacing * (items.length - 1);
  let x = (455 - width) / 2;
  const paths = items.map(([advance, path]) => {
    const node = '<path d="' + path + '" transform="translate(' + x.toFixed(3) + ' 72) scale(' + scale.toFixed(6) + ' ' + (-scale).toFixed(6) + ')" fill="#986C27"/>';
    x += advance * scale + spacing;
    return node;
  }).join("");
  return { svg: '<svg xmlns="http://www.w3.org/2000/svg" width="455" height="90" viewBox="0 0 455 90">' + paths + '</svg>', width: 455, height: 90 };
};

const innerFrame = (size) => ({
  svg: '<svg xmlns="http://www.w3.org/2000/svg" width="595" height="842" viewBox="0 0 595 842"><defs><linearGradient id="paper" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FFFDF8"/><stop offset="0.57" stop-color="#FBF8F1"/><stop offset="1" stop-color="#F2E7D7"/></linearGradient><linearGradient id="edge" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#F4E7CE"/><stop offset="0.5" stop-color="#B18B46"/><stop offset="1" stop-color="#F4E7CE"/></linearGradient></defs><rect width="595" height="842" fill="url(#paper)"/><rect x="24" y="24" width="547" height="794" rx="3" fill="none" stroke="#D0B278" stroke-width=".6"/><path d="M70 48H278 M317 48H525 M70 766H525" stroke="url(#edge)" stroke-width=".65"/><path d="M297.5 35 L300 45.5 L310.5 48 L300 50.5 L297.5 61 L295 50.5 L284.5 48 L295 45.5Z" fill="#B28B45"/><circle cx="297.5" cy="48" r="15" fill="none" stroke="#E1CC9C" stroke-width=".4"/></svg>',
  width: size.width, height: size.height
});

const wealthBackground = (page, size) => page === 1
  ? { image: "wealthCover", width: size.width, height: size.height }
  : { stack: [
      { ...innerFrame(size), absolutePosition: { x: 0, y: 0 } },
      { image: "wealthSilk", width: size.width, height: 58, absolutePosition: { x: 0, y: size.height - 58 } }
    ] };

export const buildDocument = ({ birthDate, code, sections, art }) => ({
  info: {
    title: `Личный код богатства ${code}`,
    subject: "Персональная денежная формула"
  },
  pageSize: "A4",
  pageMargins: [70, 78, 70, 82],
  images: { wealthCover: art.coverImage, wealthSilk: art.silkImage },
  background: wealthBackground,
  defaultStyle: { font: "Roboto", fontSize: 17.5, color: "#45382E", lineHeight: 1.4 },
  styles: {
    coverBrand: {
      fontSize: 11,
      bold: true,
      color: "#9A722B",
      characterSpacing: 2.3,
      alignment: "center"
    },
    coverSubtitle: {
      fontSize: 16,
      color: "#263B52",
      characterSpacing: 1.6,
      alignment: "center"
    },
    coverDetails: {
      fontSize: 15,
      bold: true,
      color: "#75541E",
      alignment: "center"
    },
    innerKicker: {
      fontSize: 11,
      bold: true,
      color: "#9A722B",
      characterSpacing: 1.45,
      alignment: "center",
      margin: [0, 0, 0, 10]
    },
    title: {
      fontSize: 29,
      bold: false,
      color: "#4A3120",
      alignment: "center",
      margin: [0, 0, 0, 12]
    },
    subtitle: {
      fontSize: 16.5,
      color: "#766554",
      alignment: "center",
      lineHeight: 1.35,
      margin: [16, 0, 16, 24]
    },
    sectionKicker: {
      fontSize: 10.5,
      bold: true,
      color: "#A1742D",
      characterSpacing: 1.15,
      margin: [0, 0, 0, 8]
    },
    sectionTitle: {
      fontSize: 24,
      bold: false,
      color: "#503724",
      margin: [0, 0, 0, 12]
    },
    subsectionTitle: {
      fontSize: 20,
      bold: true,
      color: "#8A6222",
      margin: [0, 20, 0, 8]
    },
    paragraph: {
      fontSize: 17.5,
      color: "#45382E",
      lineHeight: 1.4,
      margin: [0, 0, 0, 15]
    },
    ritualTitle: {
      fontSize: 17,
      bold: true,
      color: "#805A1F",
      margin: [0, 0, 0, 8]
    },
    ritualText: {
      fontSize: 17,
      color: "#4B4A43",
      lineHeight: 1.36,
      margin: [0, 0, 0, 10]
    },
    advice: {
      fontSize: 16,
      italics: true,
      color: "#45566A",
      lineHeight: 1.35
    },
    ctaTitle: {
      fontSize: 23,
      bold: false,
      color: "#503724",
      lineHeight: 1.2,
      margin: [0, 0, 0, 13]
    },
    ctaCopy: {
      fontSize: 16.5,
      color: "#45382E",
      lineHeight: 1.38,
      margin: [0, 0, 0, 13]
    },
    ctaGift: {
      fontSize: 16.5,
      bold: true,
      color: "#7C591E",
      lineHeight: 1.35,
      margin: [0, 4, 0, 14]
    },
    telegramLink: {
      fontSize: 17,
      bold: true,
      color: "#193655",
      decoration: "underline",
      margin: [0, 0, 0, 18]
    }
  },
  content: [
    {
      stack: [
        { text: "нумерология-онлайн.рф", fontSize: 13, color: "#49301E", characterSpacing: 0.7, alignment: "center", link: "https://нумерология-онлайн.рф/", absolutePosition: { x: 70, y: 33 } },
        { ...wealthCodeSvg(code, art.digitOutlines), absolutePosition: { x: 70, y: 465 } },
        { text: `Дата рождения · ${formatDate(birthDate)}`, fontSize: 14, color: "#634421", alignment: "center", absolutePosition: { x: 70, y: 565 } },
        { text: " ", fontSize: 1 }
      ],
      pageBreak: "after"
    },
    { text: "ВАШ ЛИЧНЫЙ РЕЗУЛЬТАТ", style: "innerKicker" },
    { text: `Код богатства ${code}`, style: "title" },
    {
      text: "Сохраните этот разбор, чтобы возвращаться к нему в моменты денежных решений, новых целей и больших перемен.",
      style: "subtitle"
    },
    {
      canvas: [
        { type: "line", x1: 110, y1: 0, x2: 360, y2: 0, lineWidth: 0.7, lineColor: "#D0B064" }
      ],
      margin: [0, 0, 0, 4]
    },
    ...sections.flatMap(createSection),
    {
      table: {
        widths: ["*"],
        body: [[{
          fillColor: "#FAF4E8",
          margin: [20, 18, 20, 18],
          stack: [
            { text: "ПРОДОЛЖИТЬ ЛИЧНЫЙ РАЗБОР", style: "sectionKicker" },
            { text: "Что откроется в полном личном разборе", style: "ctaTitle" },
            {
              text: "Как вам легче включить денежный поток. Вы увидите свои денежные качества, решения и внутренние точки, через которые доход начинает двигаться легче.",
              style: "ctaCopy"
            },
            {
              text: "Где вам легче всего заработать. Нумерология показывает сильные направления, форматы работы и способы получать деньги без постоянного выжимания себя.",
              style: "ctaCopy"
            },
            {
              text: "Какие уроки вы проходите на пути к богатству. Это помогает заметить сценарии, из-за которых вы обесцениваете себя, боитесь назвать цену или не удерживаете деньги.",
              style: "ctaCopy"
            },
            {
              text: "При заказе полного личного разбора вы получаете в подарок разборы 2026 и 2027 годов, а также 10 денежных ритуалов с вашим личным кодом.",
              style: "ctaGift"
            },
            {
              text: "Написать Татьяне в Telegram",
              style: "telegramLink",
              link: `https://t.me/N_Online_Admin?text=${encodeURIComponent("Татьяна, добрый день! Хочу заказать у вас полный личный разбор судьбы и своей жизни. Подскажите, пожалуйста, как можно записаться и какая стоимость на данный момент?")}`
            }
          ]
        }]]
      },
      layout: {
        hLineWidth: () => 0.75,
        vLineWidth: () => 0.75,
        hLineColor: () => "#D1AE5E",
        vLineColor: () => "#D1AE5E"
      },
      margin: [0, 26, 0, 10]
    }
  ],
  footer: (page, pages) => page === 1 ? null : ({
    text: `нумерология-онлайн.рф · ${page - 1} / ${pages - 1}`,
    alignment: "center",
    color: "#9D8357",
    fontSize: 8.5,
    margin: [0, 12, 0, 0]
  })
});

export const createMoneyPdfButton = ({ birthDate, code, sections }) => {
  const button = document.createElement("button");
  button.type = "button";
  button.className = "destiny-code-pdf-button";
  button.textContent = "Скачать личный код богатства в PDF ↓";
  button.setAttribute("aria-label", "Сохранить расчёт кода богатства в PDF");
  button.style.cssText = "width:100%;min-height:58px;border:1px solid #b9833c;border-radius:18px;background:#fff6e5;color:#754316;font:800 16px/1.2 inherit;cursor:pointer";

  button.addEventListener("click", async () => {
    const originalLabel = button.textContent;
    button.disabled = true;
    button.textContent = "Собираем ваш PDF…";

    try {
      const [pdfMake, art] = await Promise.all([getPdfMake(), import("./money-pdf-art.js?v=20261209-r2")]);
      pdfMake.createPdf(buildDocument({ birthDate, code, sections, art })).download(`Личный код богатства ${code}.pdf`);
      button.textContent = "PDF готов — скачивание началось";
    } catch (error) {
      console.error(error);
      button.textContent = "Не удалось собрать PDF — попробуйте ещё раз";
    } finally {
      button.disabled = false;
      window.setTimeout(() => {
        if (button.textContent !== originalLabel) button.textContent = originalLabel;
      }, 2500);
    }
  });

  return button;
};
