import { useState } from 'react';
import {
  Download,
  FileArchive,
  FileCode2,
  ListTree,
  Package,
  SlidersHorizontal,
} from 'lucide-react';
import pluginPhpSource from './plugin/sumstore-core-booster.php?raw';
import { DEFAULT_PLUGIN_SETTINGS, type PluginSettings } from './types/pluginSettings';
import { downloadPhpFile, downloadWordPressZip } from './utils/pluginExport';
import OverviewPackageView from './components/OverviewPackageView';
import AdminSimulatorView from './components/AdminSimulatorView';
import TocTesterView from './components/TocTesterView';
import SourceCodeView from './components/SourceCodeView';

type AppView = 'overview' | 'simulator' | 'toc-tester' | 'source';

const NAV_ITEMS: Array<{ id: AppView; label: string; icon: typeof Package }> = [
  { id: 'overview', label: 'Tải về & Cài đặt', icon: Package },
  { id: 'simulator', label: 'Xem trước WP-Admin', icon: SlidersHorizontal },
  { id: 'toc-tester', label: 'Thử Mục lục SEO', icon: ListTree },
  { id: 'source', label: 'Mã nguồn PHP', icon: FileCode2 },
];

const VIEW_BREADCRUMBS: Record<AppView, string> = {
  overview: 'Tải về & Đóng gói (v1.4.5)',
  simulator: 'Mô phỏng WP-Admin (Menu + 8 Mục con)',
  'toc-tester': 'Kiểm thử Mục lục Tiếng Việt',
  source: 'sumstore-core-booster.php',
};

export default function App() {
  const [activeView, setActiveView] = useState<AppView>('overview');
  const [settings, setSettings] = useState<PluginSettings>(DEFAULT_PLUGIN_SETTINGS);
  const [copied, setCopied] = useState<boolean>(false);
  const [isZipping, setIsZipping] = useState<boolean>(false);

  const handleDownloadZip = async () => {
    setIsZipping(true);
    try {
      await downloadWordPressZip(pluginPhpSource);
    } finally {
      setIsZipping(false);
    }
  };

  const handleDownloadPhp = () => {
    downloadPhpFile(pluginPhpSource);
  };

  const handleCopySource = async () => {
    try {
      await navigator.clipboard.writeText(pluginPhpSource);
      setCopied(true);
      setTimeout(() => setCopied(false), 2500);
    } catch {
      const ta = document.createElement('textarea');
      ta.value = pluginPhpSource;
      document.body.appendChild(ta);
      ta.select();
      document.execCommand('copy');
      document.body.removeChild(ta);
      setCopied(true);
      setTimeout(() => setCopied(false), 2500);
    }
  };

  return (
    <div className="min-h-screen bg-slate-50 text-slate-900 flex flex-col lg:flex-row">
      {/* Sidebar Navigation */}
      <aside className="w-full lg:w-64 lg:shrink-0 border-b lg:border-b-0 lg:border-r border-slate-200 bg-white">
        <div className="flex h-16 items-center px-5 border-b border-slate-200">
          <span className="text-base font-bold tracking-tight text-slate-900 whitespace-nowrap">
            SumStore Core Booster
          </span>
        </div>

        <nav className="flex lg:flex-col gap-1 overflow-x-auto p-3" aria-label="Điều hướng chính">
          {NAV_ITEMS.map((item) => {
            const Icon = item.icon;
            const isActive = activeView === item.id;
            return (
              <button
                key={item.id}
                type="button"
                onClick={() => setActiveView(item.id)}
                className={`flex items-center gap-2.5 rounded-lg px-3.5 py-2.5 text-sm font-medium transition-colors whitespace-nowrap shrink-0 cursor-pointer ${
                  isActive
                    ? 'bg-slate-900 text-white'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                }`}
              >
                <Icon className="h-4 w-4 shrink-0" />
                <span>{item.label}</span>
              </button>
            );
          })}
        </nav>

        <div className="hidden lg:block px-5 py-4 mt-4 border-t border-slate-100 text-xs leading-relaxed text-slate-500">
          <div className="font-semibold text-slate-700">Tệp nguồn duy nhất</div>
          <p className="mt-1 font-mono text-[11px] text-slate-500">
            sumstore-core-booster.php
          </p>
          <p className="mt-2">
            Tương thích PHP 8.1+, WordPress 6.5+, WooCommerce 11+ (HPOS), Flatsome &amp; LiteSpeed Cache.
          </p>
        </div>
      </aside>

      {/* Main Workspace */}
      <div className="flex-1 flex flex-col min-w-0">
        {/* Top Bar */}
        <header className="sticky top-0 z-10 flex h-16 items-center justify-between gap-4 border-b border-slate-200 bg-white px-6">
          <div className="flex items-center gap-2 text-sm text-slate-500 min-w-0">
            <span className="hidden sm:inline whitespace-nowrap">Plugin WordPress</span>
            <span className="hidden sm:inline text-slate-300" aria-hidden="true">/</span>
            <span className="font-semibold text-slate-900 truncate">
              {VIEW_BREADCRUMBS[activeView]}
            </span>
          </div>

          <div className="flex items-center gap-2.5 shrink-0">
            <button
              type="button"
              onClick={handleDownloadPhp}
              className="hidden sm:inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50 whitespace-nowrap shrink-0 cursor-pointer"
            >
              <Download className="h-3.5 w-3.5" />
              Tải .PHP
            </button>
            <button
              type="button"
              onClick={handleDownloadZip}
              disabled={isZipping}
              className="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white transition-colors hover:bg-blue-700 disabled:opacity-60 whitespace-nowrap shrink-0 cursor-pointer"
            >
              <FileArchive className="h-3.5 w-3.5" />
              {isZipping ? 'Đang nén...' : 'Tải file .ZIP'}
            </button>
          </div>
        </header>

        {/* Main Content Viewport */}
        <main className="mx-auto w-full max-w-6xl flex-1 p-5 md:p-8">
          {activeView === 'overview' && (
            <OverviewPackageView
              phpSource={pluginPhpSource}
              copied={copied}
              isZipping={isZipping}
              onDownloadZip={handleDownloadZip}
              onDownloadPhp={handleDownloadPhp}
              onCopySource={handleCopySource}
              onNavigate={setActiveView}
            />
          )}

          {activeView === 'simulator' && (
            <AdminSimulatorView settings={settings} onChange={setSettings} />
          )}

          {activeView === 'toc-tester' && <TocTesterView settings={settings} />}

          {activeView === 'source' && (
            <SourceCodeView
              phpSource={pluginPhpSource}
              copied={copied}
              isZipping={isZipping}
              onCopySource={handleCopySource}
              onDownloadPhp={handleDownloadPhp}
              onDownloadZip={handleDownloadZip}
            />
          )}
        </main>
      </div>
    </div>
  );
}
