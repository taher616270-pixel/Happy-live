// Animated media 1.1.3: format detection by file CONTENT, never by
// the client's name (AnimationDetector.php ported to the Worker).
// - pag: "PAG" + version byte 1..9.
// - svga v2: zlib stream whose decoded start is the protobuf version
//   field (0x0A, length, "2.0"); v1: zip whose first entry is
//   movie.spec (refused unless archives are allowed).
// - lottie: JSON with fr/ip/op/w/h and a layers list (<= 5MB).
// - mp4 family: top-level box walk; a vapc box means VAP, otherwise a
//   display width >= 1.9x height (tkhd) means alpha, else plain mp4.
// - images by magic bytes (png/jpeg/gif/webp).
// Web playback: svga and lottie play in the browser; vap/alpha/pag
// are native-only and stay a poster/first frame on web (owner
// decision, never invented here).

export type AnimatedKind =
  | "svga" | "vap" | "alpha" | "pag" | "lottie" | "mp4" | "image";

export const ANIMATED_TYPES: Record<AnimatedKind, { ext: string; mime: string; web: boolean }> = {
  svga: { ext: "svga", mime: "application/x-svga", web: true },
  vap: { ext: "mp4", mime: "video/mp4", web: false },
  alpha: { ext: "mp4", mime: "video/mp4", web: false },
  pag: { ext: "pag", mime: "application/x-pag", web: false },
  lottie: { ext: "json", mime: "application/json", web: true },
  mp4: { ext: "mp4", mime: "video/mp4", web: true },
  image: { ext: "", mime: "image/*", web: true },
};

// Panel «نوع الصورة» options (AnimatedMedia::formOptions).
export function animatedFormOptions(): Array<{ value: string; label: string }> {
  return [
    { value: "svga", label: "svga" },
    { value: "alpha", label: "alpha" },
    { value: "vap", label: "vap" },
    { value: "pag", label: "pag" },
    { value: "lottie", label: "lottie" },
    { value: "image", label: "صورة" },
  ];
}

const startsWith = (b: Uint8Array, s: string) =>
  b.length >= s.length && [...s].every((c, i) => b[i] === c.charCodeAt(0));

function imageKind(b: Uint8Array): boolean {
  if (b.length >= 8 && b[0] === 0x89 && startsWith(b.subarray(1), "PNG")) return true;
  if (b.length >= 3 && b[0] === 0xff && b[1] === 0xd8 && b[2] === 0xff) return true;
  if (startsWith(b, "GIF8")) return true;
  if (startsWith(b, "RIFF") && b.length >= 12 && startsWith(b.subarray(8), "WEBP")) return true;
  return false;
}

async function zlibIsSvga(bytes: Uint8Array): Promise<boolean> {
  try {
    const stream = new Blob([bytes.subarray(0, 4096) as unknown as ArrayBuffer]).stream()
      .pipeThrough(new DecompressionStream("deflate"));
    const reader = stream.getReader();
    const { value } = await reader.read();
    await reader.cancel().catch(() => undefined);
    if (!value || value.length < 5 || value[0] !== 0x0a) return false;
    const len = value[1];
    if (len < 3 || len > 8 || value.length < 2 + len) return false;
    const version = new TextDecoder().decode(value.subarray(2, 2 + len));
    return /^\d{1,2}(\.\d{1,2}){1,2}$/.test(version);
  } catch {
    return false;
  }
}

function zipStartsWithMovieSpec(b: Uint8Array): boolean {
  if (b.length < 30) return false;
  const nameLen = b[26] | (b[27] << 8);
  return nameLen === "movie.spec".length &&
    new TextDecoder().decode(b.subarray(30, 30 + nameLen)) === "movie.spec";
}

function isLottie(bytes: Uint8Array): boolean {
  if (bytes.length < 20 || bytes.length > 5 * 1024 * 1024) return false;
  try {
    const doc = JSON.parse(new TextDecoder().decode(bytes)) as Record<string, unknown>;
    return !!doc && typeof doc === "object" &&
      "fr" in doc && "ip" in doc && "op" in doc && "w" in doc && "h" in doc &&
      Array.isArray(doc.layers);
  } catch {
    return false;
  }
}

// mp4 family refinement: vapc box -> vap; wide tkhd -> alpha.
function refineMp4(b: Uint8Array): AnimatedKind {
  const view = new DataView(b.buffer, b.byteOffset, b.byteLength);
  let offset = 0;
  let moov: { start: number; size: number } | null = null;
  let hasVapc = false;
  while (offset + 8 <= b.length) {
    let size = view.getUint32(offset);
    const type = new TextDecoder().decode(b.subarray(offset + 4, offset + 8));
    if (size === 1 && offset + 16 <= b.length) {
      size = Number(view.getBigUint64(offset + 8));
    } else if (size === 0) {
      size = b.length - offset;
    }
    if (size < 8) break;
    if (type === "vapc") hasVapc = true;
    else if (type === "moov") moov = { start: offset, size: Math.min(size, b.length - offset) };
    offset += size;
  }
  if (!hasVapc && moov && moov.size <= 32 * 1024 * 1024) {
    const text = new TextDecoder("latin1").decode(b.subarray(moov.start, moov.start + moov.size));
    hasVapc = text.includes("vapc");
    if (!hasVapc) {
      let pos = 0;
      let maxW = 0, maxH = 0;
      while ((pos = text.indexOf("tkhd", pos)) !== -1) {
        const boxStart = moov.start + pos - 4;
        const version = b[moov.start + pos + 4] ?? 0;
        const dim = boxStart + (version === 1 ? 96 : 84);
        if (boxStart >= 0 && dim + 8 <= b.length) {
          const w = view.getUint32(dim) / 65536;
          const h = view.getUint32(dim + 4) / 65536;
          if (w > 0 && h > 0) { maxW = Math.max(maxW, w); maxH = Math.max(maxH, h); }
        }
        pos += 4;
      }
      if (maxH > 0 && maxW >= maxH * 1.9) return "alpha";
    }
  }
  return hasVapc ? "vap" : "mp4";
}

function isMp4(b: Uint8Array): boolean {
  return b.length >= 8 && startsWith(b.subarray(4), "ftyp");
}

/**
 * Detect the real kind from content. Returns null for claimed but
 * refused bytes (a zip that is not an allowed svga archive, a zlib
 * stream that is not svga) and "unknown" when nothing claims it.
 */
export async function detectAnimatedMedia(
  bytes: Uint8Array,
  opts: { allowArchives?: boolean } = {},
): Promise<AnimatedKind | "unknown" | null> {
  if (bytes.length < 4) return "unknown";
  if (startsWith(bytes, "PAG") && bytes[3] >= 1 && bytes[3] <= 9) return "pag";
  if (bytes[0] === 0x78 && [0x01, 0x5e, 0x9c, 0xda].includes(bytes[1])) {
    return (await zlibIsSvga(bytes)) ? "svga" : null;
  }
  if (bytes[0] === 0x50 && bytes[1] === 0x4b && bytes[2] === 0x03 && bytes[3] === 0x04) {
    return opts.allowArchives && zipStartsWithMovieSpec(bytes) ? "svga" : null;
  }
  const head = new TextDecoder().decode(bytes.subarray(0, 64)).trimStart();
  if (head.startsWith("{")) return isLottie(bytes) ? "lottie" : "unknown";
  if (isMp4(bytes)) return refineMp4(bytes);
  if (imageKind(bytes)) return "image";
  return "unknown";
}

// Arabic refusal texts from the package (lang/ar).
export const ANIMATED_REFUSAL =
  "نوع ملف غير صالح. المسموح: صور، svga، vap، alpha، mp4، webp، pag، lottie";
export const ANIMATED_HINT = "ارفع صورة أو ملف svga أو vap أو alpha.";
export const ANIMATED_PREVIEW_UNAVAILABLE = "المعاينة غير متاحة لهذه الصيغة";
