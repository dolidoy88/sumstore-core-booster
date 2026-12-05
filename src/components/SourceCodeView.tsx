import { useMemo, useRef, useState } from 'react';
import { Check, Copy, Download, FileArchive, Search } from 'lucide-react';

interface SourceCodeViewProps {
  phpSource: string;
  copied: boolean;
  isZipping: boolean;
  onCopySource: () => void;
  onDownloadPhp: () => void;
  onDownloadZip: () => void;
}

const SECTION_MARKERS = [
  { label: 'Plugin Header & Core', needle: 'final class SumStore_Core_Booster' },
  { label: 'Module 1: Hệ thống', needle: 'MODULE 1: HỆ THỐNG' },
  { label: 'Module 2: Mục lục Pro', needle: 'MODULE 2: MỤC LỤC' },
  { label: 'Module 3: SKU & Ẩn DM', needle: 'MODULE 3: TÌM KIẾM SKU' },
  { label: 'Module 4: Thank You & Email', needle: 'MODULE 4: TRANG CẢM ƠN' },
  { label: 'Module 4B: Zalo ZNS', needle: 'MODULE 4B: ZALO OA ZNS' },
  { label: 'Module 5: Chèn mã', needle: 'MODULE 5: CHÈN MÃ' },
  { label: 'Module 6: GitHub Updater', needle: 'MODULE 6: GITHUB AUTO-UPDATER' },
  { label: 'Module 7: Swatches Pro (Nguyên bản v3.4)', needle: 'class SumStore_Core_Swatches_Pro' },
  { label: 'Admin Menu & 8 Submenus', needle: 'public function register_admin_menu' },
];

export default function SourceCodeView({
  phpSource,
  copied,
  isZipping,
  onCopySource,
  onDownloadPhp,
  onDownloadZip,
}: SourceCodeViewProps) {
  const [searchQuery, setSearchQuery] = useState<string>('');
  const containerRef = useRef<HTMLDivElement | null>(null);

  const lines = useMemo(() => phpSource.split('\n'), [phpSource]);

  const matchingLineIndices = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    if (!q) return new Set<number>();
    const hits = new Set<number>();
    lines.forEach((line, idx) => {
      if (line.toLowerCase().includes(q)) hits.add(idx);
    });
    return hits;
  }, [lines, searchQuery]);

  const jumpToNeedle = (needle: string) => {
    const idx = lines.findIndex((l) => l.includes(needle));
    if (idx < 0 || !containerRef.current) return;
    const row = containerRef.current.querySelector(`[data-line="${idx + 1}"]`);
    if (row) {
      row.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  };

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4">
        <div className="flex flex-wrap items-center gap-2">
          <span className="font-mono text-sm font-semibold text-slate-900">
            sumstore-core-booster.php
          </span>
          <span className="text-xs text-slate-400">·</span>
          <span className="font-mono text-xs text-slate-500 tabular-nums">
            {lines.length.toLocaleString('vi-VN')} dòng
          </span>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <div className="relative">
            <Search className="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
            <input
              type="text"
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              placeholder="Tìm trong mã nguồn..."
              className="w-52 rounded-lg border border-slate-300 bg-white py-1.5 pl-8 pr-3 text-xs text-slate-900 focus:border-blue-500 focus:outline-none"
            />
          </div>
          <button
            type="button"
            onClick={onCopySource}
            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 whitespace-nowrap cursor-pointer"
          >
            {copied ? <Check className="h-3.5 w-3.5 text-emerald-600" /> : <Copy className="h-3.5 w-3.5" />}
            {copied ? 'Đã sao chép' : 'Sao chép'}
          </button>
          <button
            type="button"
            onClick={onDownloadPhp}
            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 whitespace-nowrap cursor-pointer"
          >
            <Download className="h-3.5 w-3.5" />
            .PHP
          </button>
          <button
            type="button"
            onClick={onDownloadZip}
            disabled={isZipping}
            className="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-700 whitespace-nowrap cursor-pointer"
          >
            <FileArchive className="h-3.5 w-3.5" />
            Tải .ZIP
          </button>
        </div>
      </div>

      {/* Quick section jumps */}
      <div className="flex flex-wrap items-center gap-1.5">
        {SECTION_MARKERS.map((sec) => (
          <button
            key={sec.label}
            type="button"
            onClick={() => jumpToNeedle(sec.needle)}
            className="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:border-slate-300 hover:bg-slate-50 whitespace-nowrap cursor-pointer"
          >
            {sec.label}
          </button>
        ))}
        {searchQuery.trim() && (
          <span className="ml-auto font-mono text-xs text-slate-500 tabular-nums">
            Khớp {matchingLineIndices.size} dòng
          </span>
        )}
      </div>

      {/* Code viewport */}
      <div
        ref={containerRef}
        className="max-h-[68vh] overflow-auto rounded-xl border border-slate-800 bg-slate-950 font-mono text-xs leading-6 text-slate-200"
      >
        <table className="w-full border-collapse">
          <tbody>
            {lines.map((line, index) => {
              const isMatch = matchingLineIndices.has(index);
              return (
                <tr
                  key={index}
                  data-line={index + 1}
                  className={isMatch ? 'bg-blue-900/45' : 'hover:bg-slate-900/70'}
                >
                  <td className="w-12 select-none border-r border-slate-800/80 px-3 text-right text-slate-500 tabular-nums align-top">
                    {index + 1}
                  </td>
                  <td className="px-4 whitespace-pre text-slate-200">{line || ' '}</td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
    </div>
  );
}
