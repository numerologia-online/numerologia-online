// Public static art only. Fetch at PDF preparation, never at module/page startup.
const coverCache = new Map();
const covers = {year:"year-pdf-cover-20261215.jpg",life:"life-pdf-cover-20261215.jpg",child:"child-pdf-cover-20261215.jpg"};
export const loadPdfCover = (name) => {
  if (!Object.prototype.hasOwnProperty.call(covers, name)) return Promise.resolve(null);
  if (coverCache.has(name)) return coverCache.get(name);
  const promise = (async () => {
    const controller = typeof AbortController === "function" ? new AbortController() : null;
    const timer = controller ? setTimeout(() => controller.abort(), 8000) : null;
    try {
      const response = await fetch(new URL("./assets/" + covers[name], import.meta.url), {
        cache: "force-cache", credentials: "same-origin", signal: controller?.signal
      });
      if (!response.ok) throw new Error("Cover unavailable");
      const bytes = new Uint8Array(await response.arrayBuffer());
      if (bytes.length < 4 || bytes.length > 300000 || bytes[0] !== 255 || bytes[1] !== 216 || bytes[bytes.length-2] !== 255 || bytes[bytes.length-1] !== 217) throw new Error("Invalid cover");
      return await new Promise((resolve,reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(reader.result);
        reader.onerror = reject;
        reader.readAsDataURL(new Blob([bytes], {type:"image/jpeg"}));
      });
    } catch (error) {
      console.warn("PDF cover fallback:", name, error);
      coverCache.delete(name);
      return null;
    } finally { if (timer !== null) clearTimeout(timer); }
  })();
  coverCache.set(name, promise);
  return promise;
};
