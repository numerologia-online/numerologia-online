import { createZonePreview } from "/pro/compat-20261207-v1/pro/pro-zone-preview.js";
function createProDiagram({ getCurrent, diagram, zoneButtons, questionButtons, element, svgElement, onSelectQuestion, onOpenPoint, onSelectZone }) {
  const pointPreview = document.createElement("button");
  pointPreview.type = "button";
  pointPreview.className = "pro-point-preview";
  pointPreview.hidden = true;
  pointPreview.setAttribute("aria-label", "Перейти к разбору выбранной точки");
  const { preview: zonePreview, show: showZonePreview, hide: hideZonePreview } = createZonePreview({
    diagram,
    element,
    getCurrent,
    hidePointPreview,
    onSelectZone
  });
  function hidePointPreview() {
    pointPreview.hidden = true;
    delete pointPreview.dataset.key;
  }
  function showPointPreview(key) {
    var _a;
    if (!getCurrent()) return;
    hideZonePreview();
    const point = getCurrent().points.find((item) => item.key === key);
    if (!point) return;
    const energy = getCurrent().knowledge.energies[String(point.value)];
    pointPreview.replaceChildren();
    const previews = getCurrent().previews;
    const context = previews.groups.money.includes(point.key) ? "money" : previews.groups.love.includes(point.key) ? "love" : "self";
    const message = ((_a = previews.energies[String(point.value)]) == null ? void 0 : _a[context]) || (energy == null ? void 0 : energy.advice);
    pointPreview.append(element("span", "ВАША МАТРИЦА · ЧИСЛО " + point.value, "pro-point-preview-eyebrow"));
    pointPreview.append(element("strong", previews.titles[point.key] || point.label, "pro-point-preview-title"));
    if (message) pointPreview.append(element("span", message, "pro-point-preview-excerpt"));
    pointPreview.append(element("span", "Открыть подробный разбор ↓", "pro-point-preview-next"));
    pointPreview.setAttribute("aria-label", "Открыть подробный разбор выбранной точки");
    pointPreview.dataset.key = key;
    pointPreview.hidden = false;
    const svg = diagram.querySelector("svg");
    if (!svg) return;
    const scale = svg.getBoundingClientRect().width / 620;
    const width = pointPreview.getBoundingClientRect().width;
    const height = pointPreview.getBoundingClientRect().height;
    const svgBounds = svg.getBoundingClientRect();
    const diagramBounds = diagram.getBoundingClientRect();
    const px = svgBounds.left - diagramBounds.left + point.x * scale;
    const py = svgBounds.top - diagramBounds.top + point.y * scale;
    const x = Math.max(8, Math.min(px - width / 2, diagram.clientWidth - width - 8));
    const above = point.y > 315;
    const wantedY = above ? py - height - 21 : py + 25;
    const y = Math.max(8, Math.min(wantedY, diagram.clientHeight - height - 8));
    pointPreview.style.left = x + "px";
    pointPreview.style.top = y + "px";
  }
  pointPreview.addEventListener("click", () => {
    const key = pointPreview.dataset.key;
    if (!key) return;
    hidePointPreview();
    onOpenPoint(key);
  });
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") {
      hidePointPreview();
      hideZonePreview();
    }
  });
  window.addEventListener("resize", () => {
    hidePointPreview();
    hideZonePreview();
  });
  function renderZones(zones) {
    const fragment = document.createDocumentFragment();
    zones.forEach((zone) => {
      const button = element("button", null, "pro-zone-button");
      button.type = "button";
      button.dataset.zone = zone.id;
      button.style.setProperty("--zone-color", zone.color);
      button.setAttribute("aria-pressed", "false");
      button.append(element("span", "", "pro-zone-dot"));
      const labels = element("span", null, "pro-zone-labels");
      labels.append(element("strong", zone.title));
      labels.append(element("small", zone.subtitle));
      button.append(labels);
      button.addEventListener("click", () => selectZone(zone.id, "picker", button));
      fragment.append(button);
    });
    const karmicLink = element("button", null, "pro-zone-button");
    karmicLink.type = "button";
    karmicLink.style.setProperty("--zone-color", "#ac8c62");
    karmicLink.dataset.karmic = "true";
    karmicLink.setAttribute("aria-label", "Открыть кармические программы");
    karmicLink.setAttribute("aria-expanded", "false");
    karmicLink.setAttribute("aria-controls", "pro-karmic-preview");
    karmicLink.append(element("span", "", "pro-zone-dot"));
    const karmicLabels = element("span", null, "pro-zone-labels");
    karmicLabels.append(element("strong", "Кармические программы"));
    karmicLink.append(karmicLabels);
    fragment.append(karmicLink);
    zoneButtons.replaceChildren(fragment);
  }
  function paintZone(zone) {
    if (!getCurrent()) return;
    const layer = diagram.querySelector(".pro-zone-highlights");
    const svg = diagram.querySelector("svg");
    if (!layer || !svg) return;
    layer.replaceChildren();
    svg.style.setProperty("--zone-color", (zone == null ? void 0 : zone.color) || "#b89966");
    const selected = new Set((zone == null ? void 0 : zone.points) || []);
    const points = getCurrent().points.filter((point) => selected.has(point.key));
    if (points.length) {
      const anchor = points[0];
      points.slice(1).forEach((point) => {
        if (Math.hypot(point.x - anchor.x, point.y - anchor.y) <= 175) {
          layer.append(svgElement("line", {
            x1: anchor.x,
            y1: anchor.y,
            x2: point.x,
            y2: point.y
          }));
        }
      });
      points.forEach((point) => {
        layer.append(svgElement("circle", {
          cx: point.x,
          cy: point.y,
          r: point.kind === "center" ? 46 : point.kind === "major" ? 41 : 31
        }));
      });
    }
    diagram.querySelectorAll(".pro-node").forEach((node) => {
      node.classList.toggle("in-zone", selected.has(node.dataset.nodeKey));
      node.classList.toggle("out-of-zone", Boolean(zone) && !selected.has(node.dataset.nodeKey));
    });
    questionButtons.style.setProperty("--zone-color", (zone == null ? void 0 : zone.color) || "#698c91");
    const zoneQuestions = new Set((zone == null ? void 0 : zone.questions) || []);
    questionButtons.querySelectorAll("button[data-question]").forEach((button) => {
      button.classList.toggle("in-zone", zoneQuestions.has(button.dataset.question));
    });
    zoneButtons.querySelectorAll("button[data-zone]").forEach((button) => {
      button.setAttribute("aria-pressed", String(button.dataset.zone === (zone == null ? void 0 : zone.id)));
    });
    diagram.querySelectorAll(".pro-sector-tag").forEach((tag) => {
      const isActive = tag.dataset.zone === (zone == null ? void 0 : zone.id);
      tag.classList.toggle("selected", isActive);
      tag.setAttribute("aria-pressed", String(isActive));
    });
  }
  function clearZone() {
    hidePointPreview();
    hideZonePreview();
    if (!getCurrent() || !getCurrent().activeZone) return;
    getCurrent().activeZone = null;
    paintZone(null);
    onSelectZone(null, false);
  }
  function selectZone(id, source = "diagram", button = null) {
    var _a;
    if (!getCurrent()) return;
    hidePointPreview();
    hideZonePreview();
    const zone = getCurrent().zones.find((item) => item.id === id);
    if (!zone) return;
    if (((_a = getCurrent().activeZone) == null ? void 0 : _a.id) === id) {
      clearZone();
      return;
    }
    getCurrent().activeZone = zone;
    paintZone(zone);
    diagram.querySelectorAll(".pro-node").forEach((node) => node.classList.remove("active"));
    onSelectZone(null, false);
    showZonePreview(zone, sectorLabelPositions, source, button);
  }
  const sectorLabelPositions = {
    // Верхний ряд: мужская и женская линии рода.
    maleLine: { x: 151, y: 29, width: 220 },
    femaleLine: { x: 469, y: 29, width: 220 },
    // Чуть ниже: внутренний мир и сильные стороны.
    spirit: { x: 165, y: 90, width: 200 },
    talents: { x: 449, y: 90, width: 202 },
    lineage: { x: 108, y: 245, width: 190 },
    relationships: { x: 537, y: 205, width: 150 },
    money: { x: 538, y: 404, width: 116 },
    resource: { x: 128, y: 553, width: 192 },
    family: { x: 487, y: 555, width: 160 },
    // Четыре нижние темы собраны вместе: два компактных ряда вместо трёх.
    // Основная геометрия 31 числа и их координаты остаются прежними.
    lessons: { x: 165, y: 620, width: 220 },
    growth: { x: 455, y: 620, width: 210 },
    purpose: { x: 163, y: 681, width: 216 },
    career: { x: 455, y: 681, width: 204 }
  };
  function renderDiagramSectorLabels(svg, zones) {
    const layer = svgElement("g", { "class": "pro-sector-labels", "aria-label": "Названия зон матрицы" });
    zones.forEach((zone) => {
      const p = sectorLabelPositions[zone.id];
      if (!p) return;
      const tag = svgElement("g", {
        "class": "pro-sector-tag",
        "data-zone": zone.id,
        role: "button",
        tabindex: "0",
        "aria-label": "Подсветить зону: " + zone.title,
        "aria-pressed": "false"
      });
      tag.style.setProperty("--sector-color", zone.color);
      tag.append(svgElement("rect", {
        x: p.x - p.width / 2,
        y: p.y - 19,
        width: p.width,
        height: 38,
        rx: 19
      }));
      tag.append(svgElement("circle", {
        cx: p.x - p.width / 2 + 18,
        cy: p.y,
        r: 5
      }));
      const name = svgElement("text", {
        x: p.x + 10,
        y: p.y + 1,
        "text-anchor": "middle",
        "dominant-baseline": "middle"
      });
      name.textContent = zone.title;
      tag.append(name);
      const hitPadding = zone.id === "spirit" || zone.id === "talents" ? 20 : zone.id === "lineage" || zone.id === "relationships" ? 24 : 29;
      tag.append(svgElement("rect", {
        "class": "pro-sector-hitbox",
        x: p.x - p.width / 2,
        y: p.y - hitPadding,
        width: p.width,
        height: hitPadding * 2,
        rx: 20,
        fill: "transparent"
      }));
      const activate = () => selectZone(zone.id);
      tag.addEventListener("click", activate);
      tag.addEventListener("keydown", (event) => {
        if (event.key === "Enter" || event.key === " ") {
          event.preventDefault();
          activate();
        }
      });
      layer.append(tag);
    });
    svg.append(layer);
  }
  function renderDiagram(points) {
    var _a;
    const svg = svgElement("svg", { viewBox: "0 0 620 727", role: "group", "aria-label": "Интерактивная матрица с нажимаемыми названиями сфер и 31 точкой" });
    const frame = svgElement("g", { fill: "none", stroke: "#b4aba0", "stroke-width": "1.9" });
    [
      ["polygon", { points: "310,34 506,114 586,310 506,506 310,586 114,506 34,310 114,114" }],
      ["rect", { x: 114, y: 114, width: 392, height: 392 }],
      ["polygon", { points: "310,34 586,310 310,586 34,310" }],
      ["polygon", { points: "310,104 516,310 310,516 104,310" }],
      ["circle", { cx: 310, cy: 310, r: 156 }]
    ].forEach(([tag, attrs]) => frame.append(svgElement(tag, attrs)));
    [
      [310, 68, 310, 552, "#b4aba0"],
      [68, 310, 552, 310, "#b4aba0"],
      [142, 142, 478, 478, "#9baeb9"],
      [142, 478, 478, 142, "#ceabb0"]
    ].forEach(([x1, y1, x2, y2, stroke]) => frame.append(svgElement("line", { x1, y1, x2, y2, stroke })));
    svg.append(frame);
    svg.append(svgElement("line", { "class": "pro-wellbeing-line", x1: 310, y1: 462, x2: 462, y2: 310, "aria-hidden": "true" }));
    const heart = svgElement("text", { "class": "pro-wellbeing-icon pro-wellbeing-heart", x: 325, y: 411, "aria-hidden": "true" });
    heart.textContent = "♥";
    const dollar = svgElement("text", { "class": "pro-wellbeing-icon pro-wellbeing-money", x: 446, y: 354, "aria-hidden": "true" });
    dollar.textContent = "$";
    svg.append(heart, dollar);
    svg.append(svgElement("g", { "class": "pro-zone-highlights", "aria-hidden": "true" }));
    points.forEach((point) => {
      const g = svgElement("g", { "class": "pro-node " + point.kind, "data-node-key": point.key, role: "button", tabindex: "0", "aria-label": point.label + ": " + point.value });
      const radius = point.kind === "center" ? 34 : point.kind === "major" ? 29 : ["loveHeart", "moneyPoint", "wellbeing"].includes(point.key) ? 18 : 17;
      if (["loveHeart", "moneyPoint", "wellbeing"].includes(point.key)) g.classList.add("pro-channel-node");
      g.append(svgElement("circle", { cx: point.x, cy: point.y, r: radius }));
      const text = svgElement("text", { x: point.x, y: point.y + 1 });
      text.textContent = String(point.value);
      g.append(text);
      const activate = () => {
        markPointActive(point.key);
        showPointPreview(point.key);
      };
      g.addEventListener("click", activate);
      g.addEventListener("keydown", (event) => {
        if (event.key === "Enter" || event.key === " ") {
          event.preventDefault();
          activate();
        }
      });
      svg.append(g);
    });
    const freePoint = points.find((point) => point.key === "left");
    if (freePoint) {
      const tipX = freePoint.x - 24;
      const tipY = freePoint.y - 16;
      const arrow = svgElement("g", {
        "class": "pro-free-start-arrow",
        "aria-hidden": "true",
        "pointer-events": "none"
      });
      const defs = svgElement("defs");
      const gradient = svgElement("linearGradient", {
        id: "pro-free-sticker-red",
        x1: "0%",
        y1: "0%",
        x2: "100%",
        y2: "100%"
      });
      [
        ["0%", "#f56c59"],
        ["48%", "#e4383c"],
        ["100%", "#bb1832"]
      ].forEach(([offset, color]) => gradient.append(svgElement("stop", { offset, "stop-color": color })));
      defs.append(gradient);
      arrow.append(defs);
      const stroke = `M 31 12 C 8 30 10 65 27 89 C 37 108 4 137 12 168 C 23 205 2 230 16 251 C 22 264 22 271 ${tipX - 1} ${tipY - 16}`;
      arrow.append(svgElement("path", { d: stroke, "class": "pro-free-sticker-border" }));
      arrow.append(svgElement("path", { d: stroke, "class": "pro-free-sticker-shaft" }));
      arrow.append(svgElement("polygon", {
        "class": "pro-free-sticker-head",
        points: `${tipX},${tipY} ${tipX - 20},${tipY - 19} ${tipX + 10},${tipY - 24}`
      }));
      arrow.append(svgElement("path", {
        "class": "pro-free-sticker-glint",
        d: "M 26 21 C 13 38 14 63 26 83"
      }));
      svg.append(arrow);
    }
    renderDiagramSectorLabels(svg, ((_a = getCurrent()) == null ? void 0 : _a.zones) || []);
    svg.addEventListener("click", (event) => {
      if (!event.target.closest(".pro-node, .pro-sector-tag")) {
        hidePointPreview();
        hideZonePreview();
      }
    });
    hidePointPreview();
    hideZonePreview();
    diagram.replaceChildren(svg, pointPreview, zonePreview);
  }
  function markPointActive(key) {
    if (!getCurrent()) return;
    hideZonePreview();
    if (getCurrent().activeZone && !getCurrent().activeZone.points.includes(key)) clearZone();
    diagram.querySelectorAll(".pro-node").forEach(
      (node) => node.classList.toggle("active", node.dataset.nodeKey === key)
    );
  }
  return { hidePointPreview, hideZonePreview, clearZone, renderZones, renderDiagram };
}
export {
  createProDiagram
};
