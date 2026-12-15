export const monthNames = ["Январь", "Февраль", "Март", "Апрель", "Май", "Июнь", "Июль", "Август", "Сентябрь", "Октябрь", "Ноябрь", "Декабрь"];

const connectionFields = {
  "Название": "title",
  "Основной текст": "general",
  "Деньги": "money",
  "Работа и дело": "work",
  "Отношения": "relationships",
  "Здоровье и ресурс": "health",
  "Опасность": "danger",
  "Что очень важно сделать": "do",
  "Чего категорически не делать": "dont",
  "Главный совет": "advice"
};

const requiredConnectionFields = Object.values(connectionFields);
const cache = new Map();
const emptyEnergy = (energy) => ({ energy, year: null, links: {}, missingConnections: [1, 2, 3, 4, 5, 6, 7, 8, 9] });

const compact = (lines) => lines.join("\n").trim().replace(/\n{2,}/g, " ").replace(/\s+/g, " ");

export const parseEnergyText = (text, expectedEnergy) => {
  const result = { energy: expectedEnergy, year: null, links: {}, missingConnections: [] };
  const lines = text.replace(/\r/g, "").split("\n");
  let section = null;
  let field = null;
  let buffer = [];

  const saveField = () => {
    if (!section || !field) return;
    const value = compact(buffer);
    if (section.type === "year") {
      if (field === "title") section.data.title = value;
      if (field === "text") section.data.text = value;
    }
    if (section.type === "link" && connectionFields[field]) section.data[connectionFields[field]] = value;
    buffer = [];
  };

  const saveSection = () => {
    saveField();
    if (!section) return;
    if (section.type === "year" && section.data.title && section.data.text) result.year = section.data;
    if (section.type === "link") {
      const isComplete = requiredConnectionFields.every((name) => section.data[name]);
      if (isComplete) result.links[section.connection] = section.data;
      else result.missingConnections.push(section.connection);
    }
  };

  for (const line of lines) {
    if (line.startsWith("## ")) {
      saveSection();
      field = null;
      const heading = line.slice(3).trim();
      if (heading === "Год") section = { type: "year", data: {} };
      else {
        const match = heading.match(/^Связка\s+(\d+)-(\d+)$/);
        section = match ? { type: "link", connection: Number(match[2]), data: {} } : null;
      }
      continue;
    }
    if (line.startsWith("### ")) {
      saveField();
      const heading = line.slice(4).trim();
      field = section?.type === "year" ? ({ "Название": "title", "Описание": "text" }[heading] ?? null) : heading;
      continue;
    }
    if (field) buffer.push(line);
  }
  saveSection();

  if (!result.year) throw new Error(`В энергии ${expectedEnergy} нет блока «Год» с названием и описанием.`);
  return result;
};

// Reuse the independently authored second text bank only when a pair repeats.
export const createMonthlyLinkSelector = (primaryContent, alternateContent) => {
  const seen = new Set();
  return (yearEnergy, monthEnergy) => {
    const key = `${yearEnergy}-${monthEnergy}`;
    const isRepeat = seen.has(key);
    seen.add(key);
    const source = isRepeat ? alternateContent : primaryContent;
    return source[yearEnergy]?.links[monthEnergy] ?? null;
  };
};

export const loadEnergy = (energy, variant = "even") => {
  const cacheKey = `${variant}:${energy}`;
  if (!cache.has(cacheKey)) {
    const variantPath = variant === "odd" ? `data/year/odd/energy-${energy}.txt` : `data/year/energy-${energy}.txt`;
    const fallbackPath = `data/year/energy-${energy}.txt`;
    const request = fetch(variantPath)
      .then((response) => {
        if (response.status === 404 && variant === "odd") return fetch(fallbackPath).then((fallback) => fallback.status === 404 ? null : fallback.ok ? fallback.text() : Promise.reject(new Error(`Не удалось открыть энергию ${energy}.`)));
        if (response.status === 404) return null;
        if (!response.ok) throw new Error(`Не удалось открыть энергию ${energy}.`);
        return response.text();
      })
      .then((text) => text === null ? emptyEnergy(energy) : parseEnergyText(text, energy));
    cache.set(cacheKey, request);
  }
  return cache.get(cacheKey);
};

export const loadEnergies = async (energies, variant = "even") => {
  const unique = [...new Set(energies)];
  const entries = await Promise.all(unique.map(async (energy) => [energy, await loadEnergy(energy, variant)]));
  return Object.fromEntries(entries);
};

// Reconstruct only the twelve purchased months, including the two birthday phases.
// No complete private bank or unpurchased dates are requested.
export function parsePurchasedYearMaterial(material, birthIso, reportYear, before, after, birthMonth) {
  const fail=()=>{throw new Error("YEAR_MATERIAL_MISMATCH");};
  if(material?.title!=="Полный разбор "+reportYear+" года · "+birthIso ||
     !Array.isArray(material.sections)||material.sections.length!==15||
     !Number.isInteger(birthMonth)||birthMonth<1||birthMonth>12)return fail();
  const primary={},alternate={},seen=new Set();
  for(const energy of new Set([before,after])){
    primary[energy]={energy,year:null,links:{},missingConnections:[]};
    alternate[energy]={energy,year:null,links:{},missingConnections:[]};
  }
  const parseTitle=(section,prefix)=>{
    if(typeof section?.title!=="string"||!section.title.startsWith(prefix)||!section.title.slice(prefix.length).trim()||
       !Array.isArray(section.paragraphs)||section.paragraphs.some(p=>typeof p!=="string"||!p.trim()))return fail();
    return section.title.slice(prefix.length).trim();
  };
  for(const [index,energy,phase] of [[0,before,"До дня рождения"],[1,after,"После дня рождения"]]){
    const section=material.sections[index];
    const title=parseTitle(section,phase+" · ");
    if(!section.paragraphs.length)return fail();
    primary[energy].year={title,text:section.paragraphs.join("\n\n")};
    alternate[energy].year=primary[energy].year;
  }
  const reduce=n=>{while(n>9)n=String(n).split("").reduce((a,b)=>a+Number(b),0);return n||9;};
  let index=2;
  for(let month=1;month<=12;month++){
    const energies=month===birthMonth?[before,after]:[month<birthMonth?before:after];
    for(const energy of energies){
      const section=material.sections[index++];
      const prefix=monthNames[month-1]+(month===birthMonth?(energy===before?" · до дня рождения":" · после дня рождения"):"")+" · ";
      const link={title:parseTitle(section,prefix)};
      for(const paragraph of section.paragraphs){
        const split=paragraph.indexOf(": ");
        if(split<1)continue;
        const field=connectionFields[paragraph.slice(0,split)];
        if(field&&field!=="title")link[field]=paragraph.slice(split+2).trim();
      }
      if(!requiredConnectionFields.every(field=>typeof link[field]==="string"&&link[field].trim()))return fail();
      const monthly=reduce(energy+month),key=energy+"-"+monthly;
      (seen.has(key)?alternate:primary)[energy].links[monthly]=link;
      seen.add(key);
    }
  }
  if(index!==material.sections.length)return fail();
  return [primary,alternate];
}
