import { readProJson } from "/pro/compat-20261207-v1/pro/secure-reader.js";
const loadPurposeReadings = (birth) => readProJson("purpose", birth);
function getPurposeReading(bank, scope, number) {
  var _a;
  const result = (_a = bank == null ? void 0 : bank[scope]) == null ? void 0 : _a[String(number)];
  if (typeof result !== "string" || !result.trim()) {
    throw new Error("Не найдена трактовка предназначения " + scope + " · " + number);
  }
  return result;
}
export {
  getPurposeReading,
  loadPurposeReadings
};
