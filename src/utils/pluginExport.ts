import JSZip from 'jszip';
import type { PluginSettings } from '../types/pluginSettings';

function triggerDownload(blob: Blob, filename: string): void {
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  setTimeout(() => URL.revokeObjectURL(url), 1500);
}

export function downloadPhpFile(phpSource: string): void {
  const blob = new Blob([phpSource], { type: 'application/x-httpd-php;charset=utf-8' });
  triggerDownload(blob, 'sumstore-core-booster.php');
}

export async function downloadWordPressZip(phpSource: string): Promise<void> {
  const zip = new JSZip();
  const folder = zip.folder('sumstore-core-booster');
  if (folder) {
    folder.file('sumstore-core-booster.php', phpSource);
  } else {
    zip.file('sumstore-core-booster/sumstore-core-booster.php', phpSource);
  }
  const content = await zip.generateAsync({
    type: 'blob',
    compression: 'DEFLATE',
    compressionOptions: { level: 9 },
  });
  triggerDownload(content, 'sumstore-core-booster.zip');
}

export function downloadSettingsJson(settings: PluginSettings): void {
  const safeSettings = {
    ...settings,
    gh_token: '',
    zns_secret_key: '',
    zns_refresh_token: '',
  };
  const payload = {
    plugin: 'SumStore Core Booster',
    version: '1.4.1',
    exported_at: new Date().toISOString(),
    settings: safeSettings,
  };
  const blob = new Blob([JSON.stringify(payload, null, 2)], {
    type: 'application/json;charset=utf-8',
  });
  const dateStr = new Date().toISOString().slice(0, 10);
  triggerDownload(blob, `sumstore-core-settings-${dateStr}.json`);
}

const VIET_MAP: Record<string, string> = {
  à: 'a', á: 'a', ạ: 'a', ả: 'a', ã: 'a',
  â: 'a', ầ: 'a', ấ: 'a', ậ: 'a', ẩ: 'a', ẫ: 'a',
  ă: 'a', ằ: 'a', ắ: 'a', ặ: 'a', ẳ: 'a', ẵ: 'a',
  è: 'e', é: 'e', ẹ: 'e', ẻ: 'e', ẽ: 'e',
  ê: 'e', ề: 'e', ế: 'e', ệ: 'e', ể: 'e', ễ: 'e',
  ì: 'i', í: 'i', ị: 'i', ỉ: 'i', ĩ: 'i',
  ò: 'o', ó: 'o', ọ: 'o', ỏ: 'o', õ: 'o',
  ô: 'o', ồ: 'o', ố: 'o', ộ: 'o', ổ: 'o', ỗ: 'o',
  ơ: 'o', ờ: 'o', ớ: 'o', ợ: 'o', ở: 'o', ỡ: 'o',
  ù: 'u', ú: 'u', ụ: 'u', ủ: 'u', ũ: 'u',
  ư: 'u', ừ: 'u', ứ: 'u', ự: 'u', ử: 'u', ữ: 'u',
  ỳ: 'y', ý: 'y', ỵ: 'y', ỷ: 'y', ỹ: 'y',
  đ: 'd',
  À: 'a', Á: 'a', Ạ: 'a', Ả: 'a', Ã: 'a',
  Â: 'a', Ầ: 'a', Ấ: 'a', Ậ: 'a', Ẩ: 'a', Ẫ: 'a',
  Ă: 'a', Ằ: 'a', Ắ: 'a', Ặ: 'a', Ẳ: 'a', Ẵ: 'a',
  È: 'e', É: 'e', Ẹ: 'e', Ẻ: 'e', Ẽ: 'e',
  Ê: 'e', Ề: 'e', Ế: 'e', Ệ: 'e', Ể: 'e', Ễ: 'e',
  Ì: 'i', Í: 'i', Ị: 'i', Ỉ: 'i', Ĩ: 'i',
  Ò: 'o', Ó: 'o', Ọ: 'o', Ỏ: 'o', Õ: 'o',
  Ô: 'o', Ồ: 'o', Ố: 'o', Ộ: 'o', Ổ: 'o', Ỗ: 'o',
  Ơ: 'o', Ờ: 'o', Ớ: 'o', Ợ: 'o', Ở: 'o', Ỡ: 'o',
  Ù: 'u', Ú: 'u', Ụ: 'u', Ủ: 'u', Ũ: 'u',
  Ư: 'u', Ừ: 'u', Ứ: 'u', Ự: 'u', Ử: 'u', Ữ: 'u',
  Ỳ: 'y', Ý: 'y', Ỵ: 'y', Ỷ: 'y', Ỹ: 'y',
  Đ: 'd',
};

export function generateVietnameseSlug(text: string, usedIds: Set<string>): string {
  let slug = text
    .split('')
    .map((ch) => VIET_MAP[ch] ?? ch)
    .join('')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '');

  if (!slug) {
    slug = 'muc';
  }

  const base = slug;
  let counter = 2;
  while (usedIds.has(slug)) {
    slug = `${base}-${counter}`;
    counter += 1;
  }
  usedIds.add(slug);
  return slug;
}

export interface ParsedHeading {
  level: number;
  text: string;
  id: string;
  numberLabel: string;
  excluded: boolean;
}

function escapeRegExp(str: string): string {
  return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function isHeadingExcluded(text: string, patternsRaw: string): boolean {
  const patterns = patternsRaw
    .split(',')
    .map((p) => p.trim())
    .filter(Boolean);
  for (const pattern of patterns) {
    const regexStr = `^${escapeRegExp(pattern).replace(/\\\*/g, '.*')}$`;
    const regex = new RegExp(regexStr, 'i');
    if (regex.test(text)) {
      return true;
    }
  }
  return false;
}

export function parseSampleArticleToc(
  html: string,
  allowedTags: string[],
  excludeKeywords: string,
  numbering: PluginSettings['toc_numbering'],
): { headings: ParsedHeading[]; protectedCount: number } {
  const protectedBlocks: string[] = [];
  const masked = html.replace(
    /<(script|style|pre|textarea|svg)\b[^>]*>[\s\S]*?<\/\1>/gi,
    (match) => {
      const token = `<!--SSB_MASK_${protectedBlocks.length}-->`;
      protectedBlocks.push(match);
      return token;
    },
  );

  const allowedSet = new Set(allowedTags.map((t) => t.toLowerCase()));
  const headingRegex = /<(h[2-5])(\b[^>]*)>([\s\S]*?)<\/\1>/gi;
  const usedIds = new Set<string>();
  const rawItems: Array<{ level: number; text: string; id: string; excluded: boolean }> = [];

  let match: RegExpExecArray | null;
  while ((match = headingRegex.exec(masked)) !== null) {
    const tag = match[1].toLowerCase();
    if (!allowedSet.has(tag)) continue;
    const attrs = match[2] || '';
    const inner = match[3] || '';
    const text = inner.replace(/<[^>]+>/g, '').replace(/\s+/g, ' ').trim();
    if (!text) continue;

    const excluded = isHeadingExcluded(text, excludeKeywords);
    let id = '';
    if (!excluded) {
      const existingId = attrs.match(/\bid\s*=\s*["']([^"']+)["']/i);
      if (existingId && existingId[1]) {
        id = existingId[1].trim();
        usedIds.add(id);
      } else {
        id = generateVietnameseSlug(text, usedIds);
      }
    }

    rawItems.push({
      level: parseInt(tag.slice(1), 10),
      text,
      id,
      excluded,
    });
  }

  const activeItems = rawItems.filter((item) => !item.excluded);
  const minLevel = activeItems.length ? Math.min(...activeItems.map((i) => i.level)) : 2;
  const counters: number[] = [];
  let flatIdx = 0;

  const headings: ParsedHeading[] = rawItems.map((item) => {
    if (item.excluded) {
      return { ...item, numberLabel: '' };
    }
    flatIdx += 1;
    const depth = Math.max(0, item.level - minLevel);
    for (let d = 0; d < depth; d += 1) {
      if (!counters[d] || counters[d] < 1) counters[d] = 1;
    }
    counters[depth] = (counters[depth] || 0) + 1;
    counters.length = depth + 1;

    let numberLabel = '';
    if (numbering === 'hierarchical') {
      numberLabel = `${counters.slice(0, depth + 1).join('.')}.`;
    } else if (numbering === 'decimal') {
      numberLabel = `${flatIdx}.`;
    } else if (numbering === 'disc') {
      numberLabel = depth === 0 ? '•' : '◦';
    }

    return {
      ...item,
      numberLabel,
    };
  });

  return { headings, protectedCount: protectedBlocks.length };
}
