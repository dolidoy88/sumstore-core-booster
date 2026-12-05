import { useState } from 'react';
import {
  ArrowRight,
  Download,
  GitBranch,
  Monitor,
  RefreshCw,
  RotateCcw,
  Send,
  Smartphone,
  Zap,
} from 'lucide-react';
import {
  DEFAULT_PLUGIN_SETTINGS,
  SAMPLE_WC_CATEGORIES,
  TOC_PRESETS,
  VIETQR_BANKS,
  type PluginSettings,
  type TocPresetKey,
} from '../types/pluginSettings';
import { downloadSettingsJson } from '../utils/pluginExport';
import ThankYouPreviewPanel from './ThankYouPreviewPanel';
import SwatchesPreviewPanel from './SwatchesPreviewPanel';

interface AdminSimulatorViewProps {
  settings: PluginSettings;
  onChange: (next: PluginSettings) => void;
}

type AdminTab = 'overview' | 'system' | 'toc' | 'woo' | 'swatches' | 'vncheckout' | 'thankyou' | 'code' | 'backup';

export default function AdminSimulatorView({ settings, onChange }: AdminSimulatorViewProps) {
  const [activeTab, setActiveTab] = useState<AdminTab>('overview');
  const [savedToast, setSavedToast] = useState<string | null>(null);
  const [previewDevice, setPreviewDevice] = useState<'desktop' | 'mobile'>('desktop');
  const [previewCollapsed, setPreviewCollapsed] = useState<boolean>(false);
  const [hoveredLink, setHoveredLink] = useState<number | null>(null);
  const [importText, setImportText] = useState<string>('');
  const [importError, setImportError] = useState<string | null>(null);
  const [testEmailAddr, setTestEmailAddr] = useState<string>('sumstore01@gmail.com');
  const [testZnsPhone, setTestZnsPhone] = useState<string>('0916916913');
  const [ghCheckNote, setGhCheckNote] = useState<string | null>(null);

  const updateField = <K extends keyof PluginSettings>(key: K, value: PluginSettings[K]) => {
    onChange({ ...settings, [key]: value });
  };

  const toggleArrayItem = (
    key: 'classic_editor_types' | 'duplicator_types' | 'toc_post_types' | 'toc_headings',
    item: string,
  ) => {
    const current = settings[key];
    const next = current.includes(item)
      ? current.filter((v) => v !== item)
      : [...current, item];
    updateField(key, next);
  };

  const toggleCategory = (termId: number) => {
    const current = settings.hide_categories;
    const next = current.includes(termId)
      ? current.filter((id) => id !== termId)
      : [...current, termId];
    updateField('hide_categories', next);
  };

  const handlePresetChange = (presetKey: TocPresetKey) => {
    if (presetKey === 'custom') {
      updateField('toc_theme_preset', 'custom');
      return;
    }
    const p = TOC_PRESETS[presetKey];
    onChange({
      ...settings,
      toc_theme_preset: presetKey,
      toc_color_bg: p.bg,
      toc_color_border: p.border,
      toc_color_title: p.title,
      toc_color_link: p.link,
      toc_color_hover: p.hover,
    });
  };

  const handleColorPick = (
    field:
      | 'toc_color_bg'
      | 'toc_color_border'
      | 'toc_color_title'
      | 'toc_color_link'
      | 'toc_color_hover',
    hex: string,
  ) => {
    onChange({
      ...settings,
      toc_theme_preset: 'custom',
      [field]: hex,
    });
  };

  const handleSimulateSave = () => {
    const activeMeta = tabs.find((t) => t.id === activeTab);
    setSavedToast(
      `Đã lưu riêng mục "${activeMeta?.label ?? 'Tổng quan'}" (các phân mục khác giữ nguyên an toàn). Bạn có thể xuất JSON để nhập lên WordPress thật.`,
    );
    setTimeout(() => setSavedToast(null), 4000);
  };

  const handleSimulateTestEmail = () => {
    const target = testEmailAddr.trim() || 'sumstore01@gmail.com';
    setSavedToast(`Trên WordPress thật, plugin sẽ gửi ngay mẫu Email Cảm Ơn HTML tới ${target} qua wp_mail().`);
    setTimeout(() => setSavedToast(null), 4200);
  };

  const handleSimulateTestZns = () => {
    const digits = testZnsPhone.replace(/\D+/g, '');
    const normalized = digits.startsWith('0') ? `84${digits.slice(1)}` : digits;
    const modeLabel = settings.zns_sandbox_mode === 1 ? 'Sandbox (0đ)' : 'Live';
    setSavedToast(
      `Trên WordPress thật, plugin sẽ gửi Zalo ZNS [${modeLabel}] tới số ${normalized || '84916916913'} với Template ID ${settings.zns_template_id || '(chưa nhập)'}.`,
    );
    setTimeout(() => setSavedToast(null), 4500);
  };

  const handleSimulateGithubCheck = () => {
    const repo = settings.gh_repo.trim().replace(/^https?:\/\/(www\.)?github\.com\//i, '').replace(/\.git$/i, '').replace(/^\/+|\/+$/g, '');
    if (!repo || !repo.includes('/')) {
      setGhCheckNote('Vui lòng nhập Repository theo định dạng username/ten-repo (vd: sumstore-vn/sumstore-core-booster).');
      return;
    }
    setGhCheckNote(`Đã sẵn sàng đồng bộ GitHub Releases từ ${repo} (hiện tại: v1.5.4). Khi có tag mới trên GitHub, WordPress sẽ tự hiện nút Cập nhật 1-Click.`);
  };

  const handleImportJson = () => {
    setImportError(null);
    try {
      const parsed = JSON.parse(importText);
      const data = parsed?.settings && typeof parsed.settings === 'object' ? parsed.settings : parsed;
      onChange({ ...DEFAULT_PLUGIN_SETTINGS, ...data });
      setSavedToast('Đã nhập cấu hình JSON vào trình mô phỏng thành công.');
      setTimeout(() => setSavedToast(null), 3500);
    } catch {
      setImportError('Chuỗi JSON không hợp lệ. Vui lòng kiểm tra lại cú pháp.');
    }
  };

  const handleDeviceSwitch = (device: 'desktop' | 'mobile') => {
    setPreviewDevice(device);
    const defaultMode =
      device === 'mobile' ? settings.toc_default_mobile : settings.toc_default_desktop;
    setPreviewCollapsed(defaultMode === 'collapsed');
  };

  const numberingLabels = (() => {
    switch (settings.toc_numbering) {
      case 'hierarchical':
        return ['1.', '1.1.', '1.2.', '2.'];
      case 'decimal':
        return ['1.', '2.', '3.', '4.'];
      case 'disc':
        return ['•', '◦', '◦', '•'];
      default:
        return ['', '', '', ''];
    }
  })();

  const tabs: Array<{ id: AdminTab; slug: string; label: string; subtitle: string }> = [
    {
      id: 'overview',
      slug: 'sumstore-core-booster',
      label: 'Tổng quan (Hub)',
      subtitle: 'Quản lý tập trung mọi tính năng lõi và sẵn sàng mở rộng thêm module con trong tương lai.',
    },
    {
      id: 'system',
      slug: 'sumstore-core-system',
      label: 'Hệ thống & Hiệu năng',
      subtitle: 'Classic Editor, Smart Cart Fragments và Nhân đôi bài viết/trang 1-Click.',
    },
    {
      id: 'toc',
      slug: 'sumstore-core-toc',
      label: 'Mục lục Bài viết Pro',
      subtitle: 'Mục lục tự động chuẩn SEO, tương thích ngược hoàn toàn Easy Table of Contents.',
    },
    {
      id: 'woo',
      slug: 'sumstore-core-woo',
      label: 'SKU & Ẩn danh mục',
      subtitle: 'Tìm kiếm mã SKU biến thể đồng bộ Flatsome Live Search và ẩn danh mục riêng tư.',
    },
    {
      id: 'swatches',
      slug: 'ss-swatches-pro',
      label: 'Biến thể Swatches Pro',
      subtitle: 'Giữ nguyên bản 100% SumStore Light Swatches Pro v3.4 (ảnh biến thể, màu kép, WebP <picture>, lưu nguyên ss_swatches_pro_settings).',
    },
    {
      id: 'vncheckout',
      slug: 'sumstore-core-vncheckout',
      label: 'Thanh toán Việt Nam',
      subtitle: 'Địa chỉ 2 cấp mới (34 Tỉnh/TP & Phường/Xã) cache tĩnh 0KB ngoài trang Thanh toán, sửa giỏ hàng tại chỗ & Decor Pro.',
    },
    {
      id: 'thankyou',
      slug: 'sumstore-core-thankyou',
      label: 'Thank You, Email & Zalo',
      subtitle: 'Trang hoàn tất đơn hàng + VietQR, Email Cảm Ơn HTML và Zalo OA ZNS tự động.',
    },
    {
      id: 'code',
      slug: 'sumstore-core-code',
      label: 'Chèn mã Tracking',
      subtitle: 'Chèn GA4, GTM, Meta Pixel và nút chat an toàn theo 3 vị trí chuẩn WordPress.',
    },
    {
      id: 'backup',
      slug: 'sumstore-core-backup',
      label: 'GitHub Update & Sao lưu',
      subtitle: 'Cập nhật 1-Click từ GitHub Releases và xuất/nhập cấu hình chuẩn JSON.',
    },
  ];

  const activeMeta = tabs.find((t) => t.id === activeTab) ?? tabs[0];

  return (
    <div className="grid gap-5 xl:grid-cols-[225px_1fr] items-start">
      {/* Realistic WordPress Admin Dark Left Sidebar */}
      <aside className="rounded-xl bg-[#1d2327] text-[#f0f0f1] overflow-hidden border border-slate-800 xl:sticky xl:top-20">
        <div className="border-b border-white/10 px-3.5 py-2.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
          Thanh trái WP-Admin
        </div>

        <div className="py-1.5 text-[13px]">
          <div className="px-3.5 py-1.5 text-slate-400">Trang</div>
          <div className="px-3.5 py-1.5 text-slate-400">UX Blocks</div>

          {/* Top-level SumStore Core Menu (Position 55, right above WooCommerce) */}
          <div className="mt-1">
            <button
              type="button"
              onClick={() => setActiveTab('overview')}
              className="flex w-full items-center gap-2 bg-[#00779e] px-3.5 py-2 text-left font-semibold text-white cursor-pointer"
            >
              <Zap className="h-4 w-4 shrink-0 text-amber-300" />
              <span className="truncate">SumStore Core</span>
            </button>

            <div className="bg-[#2c3338] py-1.5">
              {tabs.map((item) => {
                const isActive = activeTab === item.id;
                return (
                  <button
                    key={item.id}
                    type="button"
                    onClick={() => setActiveTab(item.id)}
                    className={`flex w-full items-center px-4 py-1.5 text-left text-[12.5px] transition-colors cursor-pointer ${
                      isActive
                        ? 'border-l-[3px] border-[#38bdf8] pl-[13px] font-semibold text-white bg-white/5'
                        : 'text-[#c3c4c7] hover:text-[#72aee6]'
                    }`}
                  >
                    <span className="truncate">{item.label}</span>
                  </button>
                );
              })}
              <div className="mt-1 border-t border-white/10 px-4 pt-1.5 text-[11px] italic text-slate-400">
                + Add-on tương lai tự gắn vào đây
              </div>
            </div>
          </div>

          <div className="mt-1 px-3.5 py-1.5 text-slate-400">WooCommerce</div>
          <div className="px-3.5 py-1.5 text-slate-400">Sản phẩm</div>
          <div className="px-3.5 py-1.5 text-slate-400">Cài đặt</div>
        </div>
      </aside>

      {/* Main WP-Admin Content Canvas */}
      <div className="min-w-0 space-y-5">
        {/* WP-Admin Header Banner */}
        <div className="flex flex-wrap items-center justify-between gap-4 rounded-xl bg-slate-900 px-6 py-5 text-white">
          <div className="min-w-0">
            <div className="font-mono text-[11px] text-slate-400">
              wp-admin/admin.php?page={activeMeta.slug}
            </div>
            <h1 className="mt-1 text-lg font-bold tracking-tight">
              SumStore Core — {activeMeta.label}{' '}
              <span className="text-xs font-medium text-slate-400">v1.5.4</span>
            </h1>
            <p className="mt-0.5 text-xs text-slate-300">{activeMeta.subtitle}</p>
          </div>
          <div className="flex items-center gap-2.5 shrink-0">
            <button
              type="button"
              onClick={() => downloadSettingsJson(settings)}
              className="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-800 px-3.5 py-2 text-xs font-semibold text-slate-100 hover:bg-slate-700 whitespace-nowrap cursor-pointer"
            >
              <Download className="h-3.5 w-3.5" />
              Xuất JSON
            </button>
            {activeTab !== 'backup' && (
              <button
                type="button"
                onClick={handleSimulateSave}
                className="rounded-lg bg-[#00779e] px-4 py-2 text-xs font-semibold text-white hover:bg-[#005f7f] whitespace-nowrap cursor-pointer"
              >
                Lưu thay đổi mục này
              </button>
            )}
          </div>
        </div>

        {savedToast && (
          <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
            {savedToast}
          </div>
        )}

        {/* Quick Submenu Bar */}
        <div className="flex flex-wrap gap-1.5 rounded-xl border border-slate-200 bg-white p-1.5">
          {tabs.map((tab) => (
            <button
              key={tab.id}
              type="button"
              onClick={() => setActiveTab(tab.id)}
              className={`rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors whitespace-nowrap shrink-0 cursor-pointer ${
                activeTab === tab.id
                  ? 'bg-[#00779e] text-white'
                  : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
              }`}
            >
              {tab.label}
            </button>
          ))}
        </div>

        {/* OVERVIEW HUB */}
        {activeTab === 'overview' && (
          <div className="space-y-4">
            <div className="grid gap-4 md:grid-cols-2">
              {/* Hub Card 1: System */}
              <div className="flex flex-col justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5">
                <div>
                  <h2 className="text-sm font-bold text-slate-900">1. Hệ thống &amp; Hiệu năng</h2>
                  <p className="mt-1 text-xs text-slate-500">
                    Tắt Gutenberg chuẩn Flatsome UX Builder, Smart Cart Fragments và Nhân đôi 1-Click.
                  </p>
                  <div className="mt-3.5 space-y-2.5 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs font-medium text-slate-700">
                    <div className="flex items-center justify-between gap-2">
                      <span>Classic Editor Mode</span>
                      <ToggleSwitch
                        checked={settings.classic_editor_enabled === 1}
                        onChange={(v) => updateField('classic_editor_enabled', v ? 1 : 0)}
                      />
                    </div>
                    <div className="flex items-center justify-between gap-2">
                      <span>Smart Cart Fragments</span>
                      <ToggleSwitch
                        checked={settings.smart_cart_fragments === 1}
                        onChange={(v) => updateField('smart_cart_fragments', v ? 1 : 0)}
                      />
                    </div>
                    <div className="flex items-center justify-between gap-2">
                      <span>Nhân đôi 1-Click (Duplicator)</span>
                      <ToggleSwitch
                        checked={settings.duplicator_enabled === 1}
                        onChange={(v) => updateField('duplicator_enabled', v ? 1 : 0)}
                      />
                    </div>
                  </div>
                </div>
                <div className="flex items-center justify-between border-t border-slate-100 pt-3">
                  <code className="font-mono text-[11px] text-slate-400">sumstore-core-system</code>
                  <button
                    type="button"
                    onClick={() => setActiveTab('system')}
                    className="inline-flex items-center gap-1 text-xs font-semibold text-[#00779e] hover:underline cursor-pointer"
                  >
                    Cấu hình chi tiết
                    <ArrowRight className="h-3.5 w-3.5" />
                  </button>
                </div>
              </div>

              {/* Hub Card 2: TOC */}
              <div className="flex flex-col justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5">
                <div>
                  <h2 className="text-sm font-bold text-slate-900">2. Mục lục Bài viết Pro</h2>
                  <p className="mt-1 text-xs text-slate-500">
                    Mục lục tự động chuẩn SEO, 5 preset màu sắc và tương thích ngược [ez-toc].
                  </p>
                  <div className="mt-3.5 space-y-2.5 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs font-medium text-slate-700">
                    <div className="flex items-center justify-between gap-2">
                      <span>Kích hoạt Mục lục tự động &amp; Shortcode</span>
                      <ToggleSwitch
                        checked={settings.toc_enabled === 1}
                        onChange={(v) => updateField('toc_enabled', v ? 1 : 0)}
                      />
                    </div>
                  </div>
                </div>
                <div className="flex items-center justify-between border-t border-slate-100 pt-3">
                  <code className="font-mono text-[11px] text-slate-400">sumstore-core-toc</code>
                  <button
                    type="button"
                    onClick={() => setActiveTab('toc')}
                    className="inline-flex items-center gap-1 text-xs font-semibold text-[#00779e] hover:underline cursor-pointer"
                  >
                    Cấu hình chi tiết
                    <ArrowRight className="h-3.5 w-3.5" />
                  </button>
                </div>
              </div>

              {/* Hub Card 3: Woo */}
              <div className="flex flex-col justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5">
                <div>
                  <h2 className="text-sm font-bold text-slate-900">3. SKU &amp; Ẩn danh mục</h2>
                  <p className="mt-1 text-xs text-slate-500">
                    Tìm kiếm SKU cha/biến thể trên Flatsome Live Search và ẩn danh mục/ID lẻ.
                  </p>
                  <div className="mt-3.5 space-y-2.5 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs font-medium text-slate-700">
                    <div className="flex items-center justify-between gap-2">
                      <span>Tìm kiếm mở rộng theo SKU</span>
                      <ToggleSwitch
                        checked={settings.search_enabled === 1}
                        onChange={(v) => updateField('search_enabled', v ? 1 : 0)}
                      />
                    </div>
                    <div className="flex items-center justify-between gap-2">
                      <span>Ẩn danh mục &amp; ID sản phẩm</span>
                      <ToggleSwitch
                        checked={settings.hide_enabled === 1}
                        onChange={(v) => updateField('hide_enabled', v ? 1 : 0)}
                      />
                    </div>
                  </div>
                </div>
                <div className="flex items-center justify-between border-t border-slate-100 pt-3">
                  <code className="font-mono text-[11px] text-slate-400">sumstore-core-woo</code>
                  <button
                    type="button"
                    onClick={() => setActiveTab('woo')}
                    className="inline-flex items-center gap-1 text-xs font-semibold text-[#00779e] hover:underline cursor-pointer"
                  >
                    Cấu hình chi tiết
                    <ArrowRight className="h-3.5 w-3.5" />
                  </button>
                </div>
              </div>

              {/* Hub Card 4: Swatches Pro */}
              <div className="flex flex-col justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5">
                <div>
                  <h2 className="text-sm font-bold text-slate-900">4. Biến thể Swatches Pro</h2>
                  <p className="mt-1 text-xs text-slate-500">
                    Ô ảnh kiểu Shopee/Tiki, mã màu kép &amp; nút Size cho Trang Sản Phẩm và Danh Mục Flatsome.
                  </p>
                  <div className="mt-3.5 space-y-2.5 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs font-medium text-slate-700">
                    <div className="flex items-center justify-between gap-2">
                      <span>Kích hoạt Biến thể Swatches Pro</span>
                      <ToggleSwitch
                        checked={settings.sw_enabled === 1}
                        onChange={(v) => updateField('sw_enabled', v ? 1 : 0)}
                      />
                    </div>
                    <div className="flex items-center justify-between gap-2">
                      <span>Trang Chi Tiết Sản Phẩm</span>
                      <ToggleSwitch
                        checked={settings.sw_enable_product === 1}
                        onChange={(v) => updateField('sw_enable_product', v ? 1 : 0)}
                      />
                    </div>
                    <div className="flex items-center justify-between gap-2">
                      <span>Trang Danh Mục (Flatsome Shop)</span>
                      <ToggleSwitch
                        checked={settings.sw_enable_archive === 1}
                        onChange={(v) => updateField('sw_enable_archive', v ? 1 : 0)}
                      />
                    </div>
                  </div>
                </div>
                <div className="flex items-center justify-between border-t border-slate-100 pt-3">
                  <code className="font-mono text-[11px] text-slate-400">ss-swatches-pro</code>
                  <button
                    type="button"
                    onClick={() => setActiveTab('swatches')}
                    className="inline-flex items-center gap-1 text-xs font-semibold text-[#00779e] hover:underline cursor-pointer"
                  >
                    Cấu hình chi tiết
                    <ArrowRight className="h-3.5 w-3.5" />
                  </button>
                </div>
              </div>

              {/* Hub Card 5: Vietnam Checkout Pro */}
              <div className="flex flex-col justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5">
                <div>
                  <h2 className="text-sm font-bold text-slate-900">5. Thanh toán Việt Nam Siêu Nhẹ</h2>
                  <p className="mt-1 text-xs text-slate-500">
                    0KB ngoài trang Thanh toán; 34 Tỉnh/TP &amp; Phường/Xã (2 cấp mới), sửa số lượng/xóa SP tại chỗ &amp; Decor Pro.
                  </p>
                  <div className="mt-3.5 space-y-2.5 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs font-medium text-slate-700">
                    <div className="flex items-center justify-between gap-2">
                      <span>Kích hoạt Thanh toán Việt Nam</span>
                      <ToggleSwitch
                        checked={settings.vnc_enabled === 1}
                        onChange={(v) => updateField('vnc_enabled', v ? 1 : 0)}
                      />
                    </div>
                    <div className="flex items-center justify-between gap-2">
                      <span>Tính phí ship theo Tỉnh / Quận</span>
                      <ToggleSwitch
                        checked={settings.vnc_shipping_enabled === 1}
                        onChange={(v) => updateField('vnc_shipping_enabled', v ? 1 : 0)}
                      />
                    </div>
                  </div>
                </div>
                <div className="flex items-center justify-between border-t border-slate-100 pt-3">
                  <code className="font-mono text-[11px] text-slate-400">sumstore-core-vncheckout</code>
                  <button
                    type="button"
                    onClick={() => setActiveTab('vncheckout')}
                    className="inline-flex items-center gap-1 text-xs font-semibold text-[#00779e] hover:underline cursor-pointer"
                  >
                    Cấu hình chi tiết
                    <ArrowRight className="h-3.5 w-3.5" />
                  </button>
                </div>
              </div>

              {/* Hub Card 6: Thank You + Email + Zalo */}
              <div className="flex flex-col justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5">
                <div>
                  <h2 className="text-sm font-bold text-slate-900">6. Thank You, Email &amp; Zalo ZNS</h2>
                  <p className="mt-1 text-xs text-slate-500">
                    Trang hoàn tất đơn + VietQR, Email Cảm Ơn HTML và tự động nhắn Zalo OA ZNS.
                  </p>
                  <div className="mt-3.5 space-y-2.5 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs font-medium text-slate-700">
                    <div className="flex items-center justify-between gap-2">
                      <span>Trang Cảm Ơn Pro + VietQR</span>
                      <ToggleSwitch
                        checked={settings.ty_enabled === 1}
                        onChange={(v) => updateField('ty_enabled', v ? 1 : 0)}
                      />
                    </div>
                    <div className="flex items-center justify-between gap-2">
                      <span>Email Cảm Ơn HTML</span>
                      <ToggleSwitch
                        checked={settings.ty_email_enabled === 1}
                        onChange={(v) => updateField('ty_email_enabled', v ? 1 : 0)}
                      />
                    </div>
                    <div className="flex items-center justify-between gap-2">
                      <span>Zalo OA ZNS tự động (OAuth v4)</span>
                      <ToggleSwitch
                        checked={settings.zns_enabled === 1}
                        onChange={(v) => updateField('zns_enabled', v ? 1 : 0)}
                      />
                    </div>
                  </div>
                </div>
                <div className="flex items-center justify-between border-t border-slate-100 pt-3">
                  <code className="font-mono text-[11px] text-slate-400">sumstore-core-thankyou</code>
                  <button
                    type="button"
                    onClick={() => setActiveTab('thankyou')}
                    className="inline-flex items-center gap-1 text-xs font-semibold text-[#00779e] hover:underline cursor-pointer"
                  >
                    Cấu hình chi tiết
                    <ArrowRight className="h-3.5 w-3.5" />
                  </button>
                </div>
              </div>

              {/* Hub Card 6: Code */}
              <div className="flex flex-col justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5">
                <div>
                  <h2 className="text-sm font-bold text-slate-900">6. Chèn mã Tracking</h2>
                  <p className="mt-1 text-xs text-slate-500">
                    Chèn GA4, GTM, Meta Pixel và nút chat nổi theo 3 hook chuẩn WordPress.
                  </p>
                  <div className="mt-3.5 space-y-2.5 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs font-medium text-slate-700">
                    <div className="flex items-center justify-between gap-2">
                      <span>Vùng &lt;head&gt; (wp_head)</span>
                      <ToggleSwitch
                        checked={settings.code_head_enabled === 1}
                        onChange={(v) => updateField('code_head_enabled', v ? 1 : 0)}
                      />
                    </div>
                    <div className="flex items-center justify-between gap-2">
                      <span>Sau &lt;body&gt; (wp_body_open)</span>
                      <ToggleSwitch
                        checked={settings.code_body_enabled === 1}
                        onChange={(v) => updateField('code_body_enabled', v ? 1 : 0)}
                      />
                    </div>
                    <div className="flex items-center justify-between gap-2">
                      <span>Trước &lt;/body&gt; (wp_footer)</span>
                      <ToggleSwitch
                        checked={settings.code_footer_enabled === 1}
                        onChange={(v) => updateField('code_footer_enabled', v ? 1 : 0)}
                      />
                    </div>
                  </div>
                </div>
                <div className="flex items-center justify-between border-t border-slate-100 pt-3">
                  <code className="font-mono text-[11px] text-slate-400">sumstore-core-code</code>
                  <button
                    type="button"
                    onClick={() => setActiveTab('code')}
                    className="inline-flex items-center gap-1 text-xs font-semibold text-[#00779e] hover:underline cursor-pointer"
                  >
                    Cấu hình chi tiết
                    <ArrowRight className="h-3.5 w-3.5" />
                  </button>
                </div>
              </div>

              {/* Hub Card 7: Backup & GitHub */}
              <div className="flex flex-col justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5">
                <div>
                  <h2 className="text-sm font-bold text-slate-900">7. GitHub Update &amp; Sao lưu JSON</h2>
                  <p className="mt-1 text-xs text-slate-500">
                    Cập nhật 1-Click từ GitHub Releases và xuất/nhập cấu hình toàn bộ module.
                  </p>
                  <div className="mt-3.5 space-y-2.5 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs font-medium text-slate-700">
                    <div className="flex items-center justify-between gap-2">
                      <span>Tự động kiểm tra GitHub Releases</span>
                      <ToggleSwitch
                        checked={settings.gh_updater_enabled === 1}
                        onChange={(v) => updateField('gh_updater_enabled', v ? 1 : 0)}
                      />
                    </div>
                  </div>
                </div>
                <div className="flex items-center justify-between border-t border-slate-100 pt-3">
                  <code className="font-mono text-[11px] text-slate-400">
                    {settings.gh_repo.trim() || 'sumstore-core-backup'}
                  </code>
                  <button
                    type="button"
                    onClick={() => setActiveTab('backup')}
                    className="inline-flex items-center gap-1 text-xs font-semibold text-[#00779e] hover:underline cursor-pointer"
                  >
                    Mở trang Cập nhật
                    <ArrowRight className="h-3.5 w-3.5" />
                  </button>
                </div>
              </div>
            </div>

            <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-5 py-4 text-xs leading-relaxed text-slate-600">
              <strong className="text-slate-900">Mở rộng thêm plugin phụ trong tương lai:</strong> Chỉ cần móc vào action{' '}
              <code className="font-mono text-slate-800">sumstore_core_register_submenus</code> với menu gốc{' '}
              <code className="font-mono text-slate-800">sumstore-core-booster</code> — mọi tính năng phụ mới sẽ tự động gắn gọn vào menu con bên trái giống hệ sinh thái WPClever.
            </div>
          </div>
        )}

        {/* TAB 1: SYSTEM */}
      {activeTab === 'system' && (
        <div className="space-y-5">
          <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
            <div className="flex items-center justify-between gap-4 border-b border-slate-200 bg-slate-50 px-6 py-4">
              <div>
                <h2 className="text-sm font-bold text-slate-900">1. Trình soạn thảo cổ điển (Classic Editor Mode)</h2>
                <p className="text-xs text-slate-500">Tắt Gutenberg theo Post Type, bảo toàn 100% Flatsome UX Builder.</p>
              </div>
              <ToggleSwitch
                checked={settings.classic_editor_enabled === 1}
                onChange={(v) => updateField('classic_editor_enabled', v ? 1 : 0)}
              />
            </div>
            <div className="divide-y divide-slate-100 px-6">
              <div className="grid gap-3 py-4 md:grid-cols-[220px_1fr]">
                <div className="text-sm font-semibold text-slate-800">Post Types tắt Gutenberg</div>
                <div className="flex flex-wrap gap-4 text-sm text-slate-700">
                  {[
                    { key: 'post', label: 'Bài viết (post)' },
                    { key: 'page', label: 'Trang (page)' },
                    { key: 'product', label: 'Sản phẩm (product)' },
                    { key: 'blocks', label: 'UX Blocks (blocks)' },
                  ].map((item) => (
                    <label key={item.key} className="inline-flex items-center gap-2 cursor-pointer">
                      <input
                        type="checkbox"
                        checked={settings.classic_editor_types.includes(item.key)}
                        onChange={() => toggleArrayItem('classic_editor_types', item.key)}
                        className="h-4 w-4 rounded border-slate-300 text-blue-600"
                      />
                      <span>{item.label}</span>
                    </label>
                  ))}
                </div>
              </div>
              <div className="grid gap-3 py-4 md:grid-cols-[220px_1fr]">
                <div className="text-sm font-semibold text-slate-800">Widget cổ điển</div>
                <ToggleSwitch
                  checked={settings.disable_block_widgets === 1}
                  onChange={(v) => updateField('disable_block_widgets', v ? 1 : 0)}
                  label="Tắt Block Widgets (trả về giao diện Widget cổ điển)"
                />
              </div>
              <div className="grid gap-3 py-4 md:grid-cols-[220px_1fr]">
                <div className="text-sm font-semibold text-slate-800">Gỡ CSS Gutenberg</div>
                <ToggleSwitch
                  checked={settings.remove_gutenberg_css === 1}
                  onChange={(v) => updateField('remove_gutenberg_css', v ? 1 : 0)}
                  label="Gỡ wp-block-library, classic-theme-styles, global-styles ngoài frontend"
                />
              </div>
            </div>
          </div>

          <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
            <div className="flex items-center justify-between gap-4 border-b border-slate-200 bg-slate-50 px-6 py-4">
              <div>
                <h2 className="text-sm font-bold text-slate-900">2. Tối ưu Giỏ hàng thông minh (Smart Cart Fragments)</h2>
                <p className="text-xs text-slate-500">Gỡ wc-cart-fragments khi giỏ hàng trống và tự kích hoạt lại khi có từ 1 sản phẩm.</p>
              </div>
              <ToggleSwitch
                checked={settings.smart_cart_fragments === 1}
                onChange={(v) => updateField('smart_cart_fragments', v ? 1 : 0)}
              />
            </div>
          </div>

          <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
            <div className="flex items-center justify-between gap-4 border-b border-slate-200 bg-slate-50 px-6 py-4">
              <div>
                <h2 className="text-sm font-bold text-slate-900">3. Nhân đôi Bài viết / Trang 1-Click</h2>
                <p className="text-xs text-slate-500">Sao chép nguyên vẹn [ux_html], UX Builder, thumbnail, taxonomy và post meta (trừ _wp_old_slug).</p>
              </div>
              <ToggleSwitch
                checked={settings.duplicator_enabled === 1}
                onChange={(v) => updateField('duplicator_enabled', v ? 1 : 0)}
              />
            </div>
            <div className="divide-y divide-slate-100 px-6">
              <div className="grid gap-3 py-4 md:grid-cols-[220px_1fr]">
                <div className="text-sm font-semibold text-slate-800">Post Types hỗ trợ</div>
                <div className="flex flex-wrap gap-4 text-sm text-slate-700">
                  {['post', 'page', 'blocks', 'product'].map((pt) => (
                    <label key={pt} className="inline-flex items-center gap-2 cursor-pointer">
                      <input
                        type="checkbox"
                        checked={settings.duplicator_types.includes(pt)}
                        onChange={() => toggleArrayItem('duplicator_types', pt)}
                        className="h-4 w-4 rounded border-slate-300 text-blue-600"
                      />
                      <span className="font-mono text-xs">{pt}</span>
                    </label>
                  ))}
                </div>
              </div>
              <div className="grid gap-3 py-4 md:grid-cols-[220px_1fr]">
                <div className="text-sm font-semibold text-slate-800">Hậu tố tiêu đề bản sao</div>
                <input
                  type="text"
                  value={settings.duplicator_suffix}
                  onChange={(e) => updateField('duplicator_suffix', e.target.value)}
                  className="w-full max-w-sm rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                />
              </div>
              <div className="grid gap-3 py-4 md:grid-cols-[220px_1fr]">
                <div className="text-sm font-semibold text-slate-800">Trạng thái &amp; Điều hướng</div>
                <div className="flex flex-wrap gap-3">
                  <select
                    value={settings.duplicator_status}
                    onChange={(e) =>
                      updateField('duplicator_status', e.target.value as 'draft' | 'pending')
                    }
                    className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900"
                  >
                    <option value="draft">Bản nháp (draft)</option>
                    <option value="pending">Chờ duyệt (pending)</option>
                  </select>
                  <select
                    value={settings.duplicator_redirect}
                    onChange={(e) =>
                      updateField('duplicator_redirect', e.target.value as 'edit' | 'list')
                    }
                    className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900"
                  >
                    <option value="edit">Mở thẳng màn hình chỉnh sửa bản sao</option>
                    <option value="list">Quay lại danh sách</option>
                  </select>
                </div>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* TAB 2: TOC PRO */}
      {activeTab === 'toc' && (
        <div className="grid gap-6 lg:grid-cols-[1.25fr_0.9fr] items-start">
          <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
            <div className="flex items-center justify-between gap-4 border-b border-slate-200 bg-slate-50 px-6 py-4">
              <div>
                <h2 className="text-sm font-bold text-slate-900">Cấu hình Mục lục Bài viết Pro</h2>
                <p className="text-xs text-slate-500">Hỗ trợ [sumstore_toc] và tương thích ngược [ez-toc].</p>
              </div>
              <ToggleSwitch
                checked={settings.toc_enabled === 1}
                onChange={(v) => updateField('toc_enabled', v ? 1 : 0)}
              />
            </div>

            <div className="divide-y divide-slate-100 px-6 text-sm">
              <div className="grid gap-2 py-4 md:grid-cols-[185px_1fr]">
                <div className="font-semibold text-slate-800">Tự động chèn</div>
                <div className="flex flex-wrap gap-4">
                  {['post', 'page', 'product'].map((pt) => (
                    <label key={pt} className="inline-flex items-center gap-2 cursor-pointer">
                      <input
                        type="checkbox"
                        checked={settings.toc_post_types.includes(pt)}
                        onChange={() => toggleArrayItem('toc_post_types', pt)}
                        className="h-4 w-4 rounded border-slate-300 text-blue-600"
                      />
                      <span className="font-mono text-xs">{pt}</span>
                    </label>
                  ))}
                </div>
              </div>

              <div className="grid gap-2 py-4 md:grid-cols-[185px_1fr]">
                <div className="font-semibold text-slate-800">Vị trí &amp; Số H tối thiểu</div>
                <div className="flex flex-wrap gap-3">
                  <select
                    value={settings.toc_position}
                    onChange={(e) =>
                      updateField('toc_position', e.target.value as PluginSettings['toc_position'])
                    }
                    className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900"
                  >
                    <option value="before_first_heading">Trước thẻ Heading đầu tiên</option>
                    <option value="after_first_heading">Sau thẻ Heading đầu tiên</option>
                    <option value="after_first_paragraph">Sau đoạn văn &lt;p&gt; đầu tiên</option>
                    <option value="top">Đầu bài viết</option>
                    <option value="shortcode_only">Chỉ hiện khi chèn Shortcode</option>
                  </select>
                  <input
                    type="number"
                    min={1}
                    max={10}
                    value={settings.toc_min_headings}
                    onChange={(e) =>
                      updateField('toc_min_headings', Math.max(1, Math.min(10, Number(e.target.value) || 1)))
                    }
                    className="w-20 rounded-lg border border-slate-300 px-3 py-2 text-sm tabular-nums"
                  />
                </div>
              </div>

              <div className="grid gap-2 py-4 md:grid-cols-[185px_1fr]">
                <div className="font-semibold text-slate-800">Tiêu đề &amp; Đánh số</div>
                <div className="space-y-3">
                  <div className="flex flex-wrap items-center gap-3">
                    <input
                      type="text"
                      value={settings.toc_title}
                      onChange={(e) => updateField('toc_title', e.target.value)}
                      className="w-56 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <label className="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                      <input
                        type="checkbox"
                        checked={settings.toc_show_icon === 1}
                        onChange={(e) => updateField('toc_show_icon', e.target.checked ? 1 : 0)}
                      />
                      Icon SVG
                    </label>
                    <label className="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                      <input
                        type="checkbox"
                        checked={settings.toc_toggle_enabled === 1}
                        onChange={(e) => updateField('toc_toggle_enabled', e.target.checked ? 1 : 0)}
                      />
                      Nút [Ẩn/Hiện]
                    </label>
                  </div>
                  <select
                    value={settings.toc_numbering}
                    onChange={(e) =>
                      updateField('toc_numbering', e.target.value as PluginSettings['toc_numbering'])
                    }
                    className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                  >
                    <option value="hierarchical">Số phân cấp (1. / 1.1.)</option>
                    <option value="decimal">Số thứ tự (1., 2., 3.)</option>
                    <option value="disc">Dấu chấm tròn</option>
                    <option value="none">Không đánh số</option>
                  </select>
                </div>
              </div>

              <div className="grid gap-2 py-4 md:grid-cols-[185px_1fr]">
                <div className="font-semibold text-slate-800">Đóng/Mở mặc định</div>
                <div className="flex flex-wrap gap-3">
                  <label className="space-y-1 text-xs text-slate-600">
                    <span className="block font-medium">Máy tính</span>
                    <select
                      value={settings.toc_default_desktop}
                      onChange={(e) => {
                        const val = e.target.value as 'expanded' | 'collapsed';
                        updateField('toc_default_desktop', val);
                        if (previewDevice === 'desktop') setPreviewCollapsed(val === 'collapsed');
                      }}
                      className="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm text-slate-900"
                    >
                      <option value="expanded">Mở sẵn</option>
                      <option value="collapsed">Thu gọn</option>
                    </select>
                  </label>
                  <label className="space-y-1 text-xs text-slate-600">
                    <span className="block font-medium">Điện thoại (&lt;768px)</span>
                    <select
                      value={settings.toc_default_mobile}
                      onChange={(e) => {
                        const val = e.target.value as 'expanded' | 'collapsed';
                        updateField('toc_default_mobile', val);
                        if (previewDevice === 'mobile') setPreviewCollapsed(val === 'collapsed');
                      }}
                      className="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm text-slate-900"
                    >
                      <option value="expanded">Mở sẵn</option>
                      <option value="collapsed">Thu gọn</option>
                    </select>
                  </label>
                </div>
              </div>

              <div className="grid gap-2 py-4 md:grid-cols-[185px_1fr]">
                <div className="font-semibold text-slate-800">Preset &amp; 5 Màu tùy chỉnh</div>
                <div className="space-y-3">
                  <select
                    value={settings.toc_theme_preset}
                    onChange={(e) => handlePresetChange(e.target.value as TocPresetKey)}
                    className="w-full max-w-xs rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                  >
                    {Object.entries(TOC_PRESETS).map(([key, preset]) => (
                      <option key={key} value={key}>
                        {preset.label}
                      </option>
                    ))}
                  </select>

                  <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                    {(
                      [
                        ['toc_color_bg', 'Nền khung'],
                        ['toc_color_border', 'Viền khung'],
                        ['toc_color_title', 'Tiêu đề'],
                        ['toc_color_link', 'Chữ link'],
                        ['toc_color_hover', 'Hover link'],
                      ] as const
                    ).map(([field, label]) => (
                      <label
                        key={field}
                        className="flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-2 text-xs"
                      >
                        <span className="font-medium text-slate-700">{label}</span>
                        <input
                          type="color"
                          value={settings[field]}
                          onChange={(e) => handleColorPick(field, e.target.value)}
                          className="h-6 w-8 cursor-pointer rounded border border-slate-300 bg-white p-0.5"
                        />
                      </label>
                    ))}
                  </div>
                </div>
              </div>

              <div className="grid gap-2 py-4 md:grid-cols-[185px_1fr]">
                <div className="font-semibold text-slate-800">Bo góc &amp; Sticky Offset</div>
                <div className="flex flex-wrap gap-3">
                  <label className="space-y-1 text-xs text-slate-600">
                    <span className="block font-medium">Bo góc (px)</span>
                    <input
                      type="number"
                      min={0}
                      max={40}
                      value={settings.toc_border_radius}
                      onChange={(e) => updateField('toc_border_radius', Number(e.target.value) || 0)}
                      className="w-24 rounded-lg border border-slate-300 px-3 py-1.5 text-sm tabular-nums"
                    />
                  </label>
                  <label className="space-y-1 text-xs text-slate-600">
                    <span className="block font-medium">Cỡ chữ</span>
                    <input
                      type="text"
                      value={settings.toc_font_size}
                      onChange={(e) => updateField('toc_font_size', e.target.value)}
                      className="w-24 rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
                    />
                  </label>
                  <label className="space-y-1 text-xs text-slate-600">
                    <span className="block font-medium">Bù Sticky Header (px)</span>
                    <input
                      type="number"
                      min={0}
                      max={400}
                      value={settings.toc_scroll_offset}
                      onChange={(e) => updateField('toc_scroll_offset', Number(e.target.value) || 0)}
                      className="w-28 rounded-lg border border-slate-300 px-3 py-1.5 text-sm tabular-nums"
                    />
                  </label>
                </div>
              </div>
            </div>
          </div>

          {/* Live TOC Preview Panel */}
          <div className="rounded-xl border border-slate-200 bg-white p-5 lg:sticky lg:top-6">
            <div className="flex items-center justify-between gap-2 border-b border-slate-200 pb-3.5">
              <div>
                <h3 className="text-sm font-bold text-slate-900">Xem trước Mục lục ngoài Frontend</h3>
                <p className="text-xs text-slate-500">Bấm [Ẩn / Hiện] hoặc chuyển PC / Mobile để thử UX.</p>
              </div>
              <div className="flex items-center gap-1 rounded-lg bg-slate-100 p-1">
                <button
                  type="button"
                  onClick={() => handleDeviceSwitch('desktop')}
                  className={`inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-xs font-medium cursor-pointer ${
                    previewDevice === 'desktop'
                      ? 'bg-white text-slate-900 shadow-xs'
                      : 'text-slate-600'
                  }`}
                >
                  <Monitor className="h-3.5 w-3.5" />
                  PC
                </button>
                <button
                  type="button"
                  onClick={() => handleDeviceSwitch('mobile')}
                  className={`inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-xs font-medium cursor-pointer ${
                    previewDevice === 'mobile'
                      ? 'bg-white text-slate-900 shadow-xs'
                      : 'text-slate-600'
                  }`}
                >
                  <Smartphone className="h-3.5 w-3.5" />
                  Mobile
                </button>
              </div>
            </div>

            <div className="mt-4 flex justify-center rounded-lg bg-slate-100 p-4">
              <div
                className="w-full transition-all"
                style={{ maxWidth: previewDevice === 'mobile' ? '330px' : '100%' }}
              >
                <div
                  style={{
                    backgroundColor: settings.toc_color_bg,
                    border: `1px solid ${settings.toc_color_border}`,
                    borderRadius: `${settings.toc_border_radius}px`,
                    fontSize: settings.toc_font_size || '15px',
                    padding: '14px 18px',
                    lineHeight: 1.55,
                  }}
                >
                  <div className="flex items-center justify-between gap-3">
                    <div
                      className="inline-flex items-center gap-2 font-bold"
                      style={{ color: settings.toc_color_title }}
                    >
                      {settings.toc_show_icon === 1 && (
                        <svg
                          width="17"
                          height="17"
                          viewBox="0 0 24 24"
                          fill="none"
                          stroke="currentColor"
                          strokeWidth="2.2"
                          strokeLinecap="round"
                          strokeLinejoin="round"
                        >
                          <line x1="8" y1="6" x2="21" y2="6" />
                          <line x1="8" y1="12" x2="21" y2="12" />
                          <line x1="8" y1="18" x2="21" y2="18" />
                          <line x1="3" y1="6" x2="3.01" y2="6" />
                          <line x1="3" y1="12" x2="3.01" y2="12" />
                          <line x1="3" y1="18" x2="3.01" y2="18" />
                        </svg>
                      )}
                      <span>{settings.toc_title || 'Nội dung chính'}</span>
                    </div>

                    {settings.toc_toggle_enabled === 1 && (
                      <button
                        type="button"
                        onClick={() => setPreviewCollapsed((c) => !c)}
                        className="text-[0.88em] font-semibold cursor-pointer"
                        style={{ color: settings.toc_color_link }}
                      >
                        [{previewCollapsed ? 'Hiện' : 'Ẩn'}]
                      </button>
                    )}
                  </div>

                  {!previewCollapsed && (
                    <div
                      className="mt-2.5 pt-2.5"
                      style={{ borderTop: `1px solid ${settings.toc_color_border}` }}
                    >
                      <ul className="space-y-1.5">
                        {[
                          { idx: 0, text: 'Đặc điểm nổi bật của dòng sản phẩm', indent: 0 },
                          { idx: 1, text: 'Chất liệu đế chống trượt & thoáng khí', indent: 1 },
                          { idx: 2, text: 'Bảng chọn size chuẩn chân người Việt', indent: 1 },
                          { idx: 3, text: 'Chính sách bảo hành & đổi trả', indent: 0 },
                        ].map((row) => (
                          <li key={row.idx} style={{ paddingLeft: row.indent ? '18px' : '0px' }}>
                            <a
                              href="#toc-preview"
                              onClick={(e) => e.preventDefault()}
                              onMouseEnter={() => setHoveredLink(row.idx)}
                              onMouseLeave={() => setHoveredLink(null)}
                              style={{
                                color:
                                  hoveredLink === row.idx
                                    ? settings.toc_color_hover
                                    : settings.toc_color_link,
                                textDecoration: hoveredLink === row.idx ? 'underline' : 'none',
                              }}
                            >
                              {numberingLabels[row.idx] && (
                                <span className="mr-1.5 font-semibold opacity-90">
                                  {numberingLabels[row.idx]}
                                </span>
                              )}
                              <span>{row.text}</span>
                            </a>
                          </li>
                        ))}
                      </ul>
                    </div>
                  )}
                </div>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* TAB 3: WOO SEARCH & HIDE */}
      {activeTab === 'woo' && (
        <div className="space-y-5">
          <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
            <div className="flex items-center justify-between gap-4 border-b border-slate-200 bg-slate-50 px-6 py-4">
              <div>
                <h2 className="text-sm font-bold text-slate-900">1. Tìm kiếm Sản phẩm Mở rộng &amp; Mã SKU</h2>
                <p className="text-xs text-slate-500">Hỗ trợ trang tìm kiếm chuẩn và khung AJAX Live Search của Flatsome.</p>
              </div>
              <ToggleSwitch
                checked={settings.search_enabled === 1}
                onChange={(v) => updateField('search_enabled', v ? 1 : 0)}
              />
            </div>
            <div className="space-y-3 px-6 py-5 text-sm text-slate-700">
              {(
                [
                  ['search_sku', 'Mã sản phẩm (_sku) — gồm cả SKU biến thể con (trả về đúng sản phẩm cha)'],
                  ['search_excerpt', 'Mô tả ngắn sản phẩm'],
                  ['search_content', 'Nội dung chi tiết sản phẩm'],
                  ['search_cat', 'Tên Danh mục sản phẩm (product_cat)'],
                  ['search_tag', 'Từ khóa sản phẩm (product_tag)'],
                ] as const
              ).map(([field, label]) => (
                <label key={field} className="flex items-center gap-2.5 cursor-pointer">
                  <input
                    type="checkbox"
                    checked={settings[field] === 1}
                    onChange={(e) => updateField(field, e.target.checked ? 1 : 0)}
                    className="h-4 w-4 rounded border-slate-300 text-blue-600"
                  />
                  <span>{label}</span>
                </label>
              ))}
            </div>
          </div>

          <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
            <div className="flex items-center justify-between gap-4 border-b border-slate-200 bg-slate-50 px-6 py-4">
              <div>
                <h2 className="text-sm font-bold text-slate-900">2. Ẩn Danh mục &amp; Sản phẩm linh hoạt</h2>
                <p className="text-xs text-slate-500">URL trực tiếp &amp; Google Shopping Bot vẫn truy cập mua hàng 100% không 404.</p>
              </div>
              <ToggleSwitch
                checked={settings.hide_enabled === 1}
                onChange={(v) => updateField('hide_enabled', v ? 1 : 0)}
              />
            </div>
            <div className="divide-y divide-slate-100 px-6 text-sm">
              <div className="grid gap-3 py-4 md:grid-cols-[220px_1fr]">
                <div className="font-semibold text-slate-800">Danh mục sản phẩm mẫu</div>
                <div className="max-h-56 overflow-y-auto rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2">
                  {SAMPLE_WC_CATEGORIES.map((cat) => (
                    <label
                      key={cat.term_id}
                      className="flex items-center gap-2.5 border-b border-dashed border-slate-200 py-2 last:border-b-0 cursor-pointer"
                      style={{ paddingLeft: `${cat.depth * 20}px` }}
                    >
                      <input
                        type="checkbox"
                        checked={settings.hide_categories.includes(cat.term_id)}
                        onChange={() => toggleCategory(cat.term_id)}
                        className="h-4 w-4 rounded border-slate-300 text-blue-600"
                      />
                      <span className="text-slate-800">
                        {cat.depth > 0 ? '— ' : ''}
                        {cat.name}
                      </span>
                      <span className="ml-auto text-xs text-slate-500 tabular-nums">
                        ({cat.count} sản phẩm)
                      </span>
                    </label>
                  ))}
                </div>
              </div>
              <div className="grid gap-3 py-4 md:grid-cols-[220px_1fr]">
                <div className="font-semibold text-slate-800">Phạm vi ẩn</div>
                <div className="space-y-2.5">
                  <label className="flex items-center gap-2.5 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={settings.hide_in_shop === 1}
                      onChange={(e) => updateField('hide_in_shop', e.target.checked ? 1 : 0)}
                    />
                    <span>Ẩn khỏi trang Cửa hàng chính (Shop archive)</span>
                  </label>
                  <label className="flex items-center gap-2.5 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={settings.hide_in_search === 1}
                      onChange={(e) => updateField('hide_in_search', e.target.checked ? 1 : 0)}
                    />
                    <span>Ẩn khỏi kết quả Tìm kiếm trên web</span>
                  </label>
                  <label className="flex items-center gap-2.5 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={settings.hide_in_widgets === 1}
                      onChange={(e) => updateField('hide_in_widgets', e.target.checked ? 1 : 0)}
                    />
                    <span>Ẩn khỏi Widget danh mục sản phẩm</span>
                  </label>
                </div>
              </div>
              <div className="grid gap-3 py-4 md:grid-cols-[220px_1fr]">
                <div className="font-semibold text-slate-800">ID Sản phẩm lẻ muốn ẩn</div>
                <input
                  type="text"
                  value={settings.hide_product_ids}
                  onChange={(e) => updateField('hide_product_ids', e.target.value)}
                  placeholder="Ví dụ: 1024, 2058, 3310"
                  className="w-full max-w-md rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
              </div>
            </div>
          </div>
        </div>
      )}

      {/* TAB 4: SWATCHES PRO */}
      {activeTab === 'swatches' && (
        <div className="grid gap-6 lg:grid-cols-[1.15fr_0.95fr] items-start">
          <div className="space-y-5">
            {/* 4.1 General & UX */}
            <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
              <div className="flex items-center justify-between gap-4 border-b border-slate-200 bg-slate-50 px-5 py-4">
                <div>
                  <h2 className="text-sm font-bold text-slate-900">
                    1. Chung &amp; Hành vi Biến thể (Swatches Pro)
                  </h2>
                  <p className="text-xs text-slate-500">
                    Giữ nguyên 100% ảnh màu <code>_ss_product_color_images</code>, tương thích ngược GetWooPlugins &amp; Flatsome WebP.
                  </p>
                </div>
                <ToggleSwitch
                  checked={settings.sw_enabled === 1}
                  onChange={(v) => updateField('sw_enabled', v ? 1 : 0)}
                />
              </div>

              <div className="divide-y divide-slate-100 px-5 text-sm">
                <div className="space-y-2.5 py-3.5">
                  <label className="flex items-center gap-2.5 text-xs font-medium text-slate-700 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={settings.sw_enable_product === 1}
                      onChange={(e) => updateField('sw_enable_product', e.target.checked ? 1 : 0)}
                    />
                    <span>Bật trên Trang Chi Tiết Sản Phẩm</span>
                  </label>
                  <label className="flex items-center gap-2.5 text-xs font-medium text-slate-700 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={settings.sw_enable_archive === 1}
                      onChange={(e) => updateField('sw_enable_archive', e.target.checked ? 1 : 0)}
                    />
                    <span>Bật trên Trang Danh Mục / Cửa Hàng (Flatsome)</span>
                  </label>
                  <label className="flex items-center gap-2.5 text-xs font-medium text-slate-700 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={settings.sw_auto_convert_button === 1}
                      onChange={(e) =>
                        updateField('sw_auto_convert_button', e.target.checked ? 1 : 0)
                      }
                    />
                    <span>Tự động chuyển dropdown Size thành Nút chữ (Button)</span>
                  </label>
                </div>

                <div className="grid gap-2.5 py-3.5 sm:grid-cols-2 text-xs text-slate-700">
                  <label className="flex items-center gap-2 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={settings.sw_show_selected_label === 1}
                      onChange={(e) =>
                        updateField('sw_show_selected_label', e.target.checked ? 1 : 0)
                      }
                    />
                    <span>Hiện tên màu đang chọn cạnh nhãn</span>
                  </label>
                  <label className="flex items-center gap-2 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={settings.sw_clear_on_reselect === 1}
                      onChange={(e) =>
                        updateField('sw_clear_on_reselect', e.target.checked ? 1 : 0)
                      }
                    />
                    <span>Bấm lại ô đang chọn để Hủy chọn</span>
                  </label>
                  <label className="flex items-center gap-2 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={settings.sw_hover_swap_single === 1}
                      onChange={(e) =>
                        updateField('sw_hover_swap_single', e.target.checked ? 1 : 0)
                      }
                    />
                    <span>Hover trên PC để xem trước ảnh</span>
                  </label>
                  <label className="flex items-center gap-2 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={settings.sw_generate_variation_url === 1}
                      onChange={(e) =>
                        updateField('sw_generate_variation_url', e.target.checked ? 1 : 0)
                      }
                    />
                    <span>Đồng bộ URL ?attribute_pa_...</span>
                  </label>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3 py-3.5">
                  <div className="space-y-1">
                    <label className="block text-xs font-semibold text-slate-700">
                      Biến thể Hết Hàng
                    </label>
                    <select
                      value={settings.sw_outofstock_behavior}
                      onChange={(e) =>
                        updateField(
                          'sw_outofstock_behavior',
                          e.target.value as PluginSettings['sw_outofstock_behavior'],
                        )
                      }
                      className="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900"
                    >
                      <option value="cross">Làm mờ &amp; gạch chéo đỏ</option>
                      <option value="blur">Chỉ làm mờ</option>
                      <option value="hide">Ẩn hoàn toàn</option>
                    </select>
                  </div>
                  <button
                    type="button"
                    onClick={() => {
                      setSavedToast(
                        'Đã xóa toàn bộ Transient Cache Swatches Pro (12h) trong trình mô phỏng.',
                      );
                      setTimeout(() => setSavedToast(null), 3500);
                    }}
                    className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                  >
                    <RefreshCw className="h-3.5 w-3.5" />
                    Xóa Cache Swatches
                  </button>
                </div>
              </div>
            </div>

            {/* 4.2 Style & Colors */}
            <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
              <div className="border-b border-slate-200 bg-slate-50 px-5 py-3.5">
                <h2 className="text-sm font-bold text-slate-900">
                  2. Phong cách hiển thị, Hình dáng &amp; Màu sắc
                </h2>
              </div>
              <div className="space-y-3.5 p-5 text-xs">
                <div className="grid gap-3 sm:grid-cols-2">
                  <label className="space-y-1">
                    <span className="block font-semibold text-slate-700">Kiểu ô Màu / Ảnh</span>
                    <select
                      value={settings.sw_swatch_display_mode}
                      onChange={(e) =>
                        updateField(
                          'sw_swatch_display_mode',
                          e.target.value as PluginSettings['sw_swatch_display_mode'],
                        )
                      }
                      className="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-slate-900"
                    >
                      <option value="image_box">Ô Ảnh + Tên dưới (Shopee)</option>
                      <option value="image_only">Chỉ Ô Ảnh vuông</option>
                      <option value="pill_image">Thẻ ngang (Ảnh + Tên)</option>
                      <option value="color_only">Chỉ Ô Mã Màu (Màu kép)</option>
                    </select>
                  </label>
                  <label className="space-y-1">
                    <span className="block font-semibold text-slate-700">Hiệu ứng Active</span>
                    <select
                      value={settings.sw_active_effect}
                      onChange={(e) =>
                        updateField(
                          'sw_active_effect',
                          e.target.value as PluginSettings['sw_active_effect'],
                        )
                      }
                      className="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-slate-900"
                    >
                      <option value="tick">Viền + Dấu tích Shopee ✓</option>
                      <option value="border_glow">Viền đậm + Đổ bóng</option>
                      <option value="solid_btn">Đổ nền màu đậm cho Size</option>
                    </select>
                  </label>
                  <label className="space-y-1">
                    <span className="block font-semibold text-slate-700">Hình dáng Ô Ảnh/Màu</span>
                    <select
                      value={settings.sw_image_shape}
                      onChange={(e) =>
                        updateField(
                          'sw_image_shape',
                          e.target.value as PluginSettings['sw_image_shape'],
                        )
                      }
                      className="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-slate-900"
                    >
                      <option value="rounded">Bo góc (6px)</option>
                      <option value="square">Vuông (2px)</option>
                      <option value="circle">Tròn (50%)</option>
                    </select>
                  </label>
                  <label className="space-y-1">
                    <span className="block font-semibold text-slate-700">Hình dáng Nút Size</span>
                    <select
                      value={settings.sw_button_shape}
                      onChange={(e) =>
                        updateField(
                          'sw_button_shape',
                          e.target.value as PluginSettings['sw_button_shape'],
                        )
                      }
                      className="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-slate-900"
                    >
                      <option value="rounded">Bo góc (6px)</option>
                      <option value="square">Vuông (2px)</option>
                      <option value="pill">Viên thuốc (Pill)</option>
                    </select>
                  </label>
                </div>

                <div className="grid gap-2.5 sm:grid-cols-3 pt-1">
                  {(
                    [
                      ['sw_primary_color', 'Màu chủ đạo'],
                      ['sw_active_bg_color', 'Nền đang chọn'],
                      ['sw_border_color', 'Viền mặc định'],
                    ] as const
                  ).map(([field, label]) => (
                    <label
                      key={field}
                      className="flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-2"
                    >
                      <span className="font-semibold text-slate-700">{label}</span>
                      <input
                        type="color"
                        value={settings[field]}
                        onChange={(e) => updateField(field, e.target.value)}
                        className="h-6 w-8 cursor-pointer rounded border border-slate-300 bg-white p-0.5"
                      />
                    </label>
                  ))}
                </div>
              </div>
            </div>

            {/* 4.3 Dimensions & Archive */}
            <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
              <div className="border-b border-slate-200 bg-slate-50 px-5 py-3.5">
                <h2 className="text-sm font-bold text-slate-900">
                  3. Kích thước Sản phẩm &amp; Danh mục Flatsome
                </h2>
              </div>
              <div className="space-y-4 p-5 text-xs">
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                  <label className="space-y-1">
                    <span className="block font-semibold text-slate-700">Rộng ảnh (px)</span>
                    <input
                      type="number"
                      min={30}
                      max={150}
                      value={settings.sw_img_box_width}
                      onChange={(e) =>
                        updateField('sw_img_box_width', Math.max(30, Number(e.target.value) || 56))
                      }
                      className="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 tabular-nums"
                    />
                  </label>
                  <label className="space-y-1">
                    <span className="block font-semibold text-slate-700">Cao ảnh (px)</span>
                    <input
                      type="number"
                      min={30}
                      max={150}
                      value={settings.sw_img_box_height}
                      onChange={(e) =>
                        updateField('sw_img_box_height', Math.max(30, Number(e.target.value) || 56))
                      }
                      className="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 tabular-nums"
                    />
                  </label>
                  <label className="space-y-1">
                    <span className="block font-semibold text-slate-700">Ô mã màu (px)</span>
                    <input
                      type="number"
                      min={20}
                      max={80}
                      value={settings.sw_color_box_size}
                      onChange={(e) =>
                        updateField('sw_color_box_size', Math.max(20, Number(e.target.value) || 34))
                      }
                      className="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 tabular-nums"
                    />
                  </label>
                  <label className="space-y-1">
                    <span className="block font-semibold text-slate-700">Cao nút Size</span>
                    <input
                      type="number"
                      min={26}
                      max={60}
                      value={settings.sw_btn_height}
                      onChange={(e) =>
                        updateField('sw_btn_height', Math.max(26, Number(e.target.value) || 36))
                      }
                      className="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 tabular-nums"
                    />
                  </label>
                  <label className="space-y-1">
                    <span className="block font-semibold text-slate-700">Khoảng cách (px)</span>
                    <input
                      type="number"
                      min={2}
                      max={24}
                      value={settings.sw_swatch_gap}
                      onChange={(e) =>
                        updateField('sw_swatch_gap', Math.max(2, Number(e.target.value) || 8))
                      }
                      className="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 tabular-nums"
                    />
                  </label>
                  <label className="space-y-1">
                    <span className="block font-semibold text-slate-700">Gộp +N (0=hiện hết)</span>
                    <input
                      type="number"
                      min={0}
                      max={50}
                      value={settings.sw_single_max_items}
                      onChange={(e) =>
                        updateField('sw_single_max_items', Math.max(0, Number(e.target.value) || 0))
                      }
                      className="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 tabular-nums"
                    />
                  </label>
                </div>

                <div className="grid gap-3 border-t border-slate-100 pt-4 sm:grid-cols-2">
                  <label className="space-y-1">
                    <span className="block font-semibold text-slate-700">Vị trí Danh Mục</span>
                    <select
                      value={settings.sw_archive_position}
                      onChange={(e) =>
                        updateField(
                          'sw_archive_position',
                          e.target.value as PluginSettings['sw_archive_position'],
                        )
                      }
                      className="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-slate-900"
                    >
                      <option value="before_title">Trên Tên sản phẩm</option>
                      <option value="after_title">Dưới Tên sản phẩm</option>
                      <option value="after_price">Dưới Giá sản phẩm</option>
                    </select>
                  </label>
                  <label className="space-y-1">
                    <span className="block font-semibold text-slate-700">Kiểu Danh Mục</span>
                    <select
                      value={settings.sw_archive_style}
                      onChange={(e) =>
                        updateField(
                          'sw_archive_style',
                          e.target.value as PluginSettings['sw_archive_style'],
                        )
                      }
                      className="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-slate-900"
                    >
                      <option value="image">Ảnh biến thể thu nhỏ</option>
                      <option value="color">Chấm màu sắc gọn</option>
                    </select>
                  </label>
                  <label className="space-y-1">
                    <span className="block font-semibold text-slate-700">Hình dáng Danh Mục</span>
                    <select
                      value={settings.sw_archive_shape}
                      onChange={(e) =>
                        updateField(
                          'sw_archive_shape',
                          e.target.value as PluginSettings['sw_archive_shape'],
                        )
                      }
                      className="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-slate-900"
                    >
                      <option value="rounded">Bo góc (4px)</option>
                      <option value="square">Vuông (1px)</option>
                      <option value="circle">Tròn (50%)</option>
                    </select>
                  </label>
                  <label className="space-y-1">
                    <span className="block font-semibold text-slate-700">Số mẫu tối đa +N</span>
                    <input
                      type="number"
                      min={2}
                      max={15}
                      value={settings.sw_archive_limit}
                      onChange={(e) =>
                        updateField('sw_archive_limit', Math.max(2, Number(e.target.value) || 5))
                      }
                      className="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 tabular-nums"
                    />
                  </label>
                </div>
              </div>
            </div>
          </div>

          <SwatchesPreviewPanel settings={settings} />
        </div>
      )}

      {/* TAB: THANH TOÁN VIỆT NAM SIÊU NHẸ */}
      {activeTab === 'vncheckout' && (
        <div className="space-y-5">
          <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
            <div className="flex items-center justify-between gap-4 border-b border-slate-200 bg-slate-50 px-5 py-4">
              <div>
                <h2 className="text-sm font-bold text-slate-900">
                  1. Thanh toán Việt Nam 2 Cấp Siêu Nhẹ (34 Tỉnh/TP &rarr; Phường/Xã)
                </h2>
                <p className="text-xs text-slate-500">
                  0KB JS/CSS/SQL ở Trang chủ, Danh mục, Chi tiết SP. Địa chỉ 2 cấp mới lưu file JSON tĩnh ~55KB + cache localStorage 30 ngày (0ms đổi cấp, gõ tìm không dấu).
                </p>
              </div>
              <ToggleSwitch
                checked={settings.vnc_enabled === 1}
                onChange={(v) => updateField('vnc_enabled', v ? 1 : 0)}
              />
            </div>

            <div className="divide-y divide-slate-100 px-5 text-sm">
              {[
                {
                  key: 'vnc_merge_fullname' as const,
                  title: 'Gộp Họ và tên + Đẩy SĐT ngay dưới Tên',
                  desc: 'Thứ tự chuẩn: Họ và tên → SĐT + Email → Tỉnh/TP + Phường/Xã → Địa chỉ cụ thể.',
                },
                {
                  key: 'vnc_checkout_cart_edit' as const,
                  title: 'Sửa số lượng (+/-) & Xóa sản phẩm ngay tại trang Thanh toán',
                  desc: 'Hiện ảnh nhỏ 46px, bộ tăng/giảm số lượng và nút Xóa ngay trong cột Đơn hàng của bạn.',
                },
                {
                  key: 'vnc_address_last' as const,
                  title: 'Chuyển Địa chỉ cụ thể xuống cuối cùng',
                  desc: 'Đặt ô Số nhà, tên đường ở ngay sau chọn Tỉnh/TP & Phường/Xã.',
                },
                {
                  key: 'vnc_shipping_phone' as const,
                  title: 'Thêm SĐT người nhận (Shipping Phone)',
                  desc: 'Hiển thị đầy đủ trên Đơn hàng HPOS, Hóa đơn & Email.',
                },
                {
                  key: 'vnc_hide_unnecessary' as const,
                  title: 'Ẩn Công ty, Postcode & Quốc gia (mặc định VN)',
                  desc: 'Giữ form thanh toán gọn đẹp, tăng tỷ lệ hoàn tất đơn.',
                },
                {
                  key: 'vnc_email_optional' as const,
                  title: 'Không bắt buộc nhập Email',
                  desc: 'Khách đặt nhanh bằng Số điện thoại không bị chặn bởi trường Email.',
                },
                {
                  key: 'vnc_vnd_symbol' as const,
                  title: 'Chuyển ký hiệu ₫ sang VNĐ',
                  desc: 'Thay thế ký hiệu tiền tệ mặc định trên toàn bộ cửa hàng.',
                },
                {
                  key: 'vnc_remove_shipping_label' as const,
                  title: 'Loại bỏ tiêu đề tên phương thức vận chuyển',
                  desc: 'Chỉ hiển thị số tiền ship hoặc chữ Miễn phí cho gọn bảng tổng đơn.',
                },
              ].map((item) => (
                <div key={item.key} className="flex items-center justify-between gap-4 py-3">
                  <div>
                    <div className="font-semibold text-slate-800">{item.title}</div>
                    <div className="text-xs text-slate-500">{item.desc}</div>
                  </div>
                  <ToggleSwitch
                    checked={settings[item.key] === 1}
                    onChange={(v) => updateField(item.key, v ? 1 : 0)}
                  />
                </div>
              ))}
            </div>
          </div>

          <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
            <div className="flex items-center justify-between gap-4 border-b border-slate-200 bg-slate-50 px-5 py-4">
              <div>
                <h2 className="text-sm font-bold text-slate-900">
                  2. Phí Vận Chuyển PRO (Tỉnh/Thành, Phường/Xã 2 cấp &amp; Miễn phí ship) + PayPal
                </h2>
                <p className="text-xs text-slate-500">
                  Quy tắc mỗi dòng: Tỉnh/Thành | Phường/Xã (trống = cả tỉnh) | Phí ship | Miễn phí từ (VNĐ)
                </p>
              </div>
              <ToggleSwitch
                checked={settings.vnc_shipping_enabled === 1}
                onChange={(v) => updateField('vnc_shipping_enabled', v ? 1 : 0)}
              />
            </div>

            <div className="space-y-4 p-5 text-sm">
              <div className="grid gap-4 sm:grid-cols-3">
                <label className="space-y-1">
                  <span className="block text-xs font-semibold text-slate-700">Tên phương thức ship</span>
                  <input
                    type="text"
                    value={settings.vnc_shipping_label}
                    onChange={(e) => updateField('vnc_shipping_label', e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                  />
                </label>
                <label className="space-y-1">
                  <span className="block text-xs font-semibold text-slate-700">Phí mặc định (VNĐ)</span>
                  <input
                    type="number"
                    min={0}
                    step={1000}
                    value={settings.vnc_shipping_default_fee}
                    onChange={(e) => updateField('vnc_shipping_default_fee', Math.max(0, Number(e.target.value) || 0))}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm tabular-nums"
                  />
                </label>
                <label className="space-y-1">
                  <span className="block text-xs font-semibold text-slate-700">Miễn phí ship từ (VNĐ)</span>
                  <input
                    type="number"
                    min={0}
                    step={10000}
                    value={settings.vnc_shipping_free_min}
                    onChange={(e) => updateField('vnc_shipping_free_min', Math.max(0, Number(e.target.value) || 0))}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm tabular-nums"
                  />
                </label>
              </div>

              <label className="block space-y-1.5">
                <span className="block text-xs font-semibold text-slate-700">Quy tắc phí ship theo Tỉnh / Phường-Xã</span>
                <textarea
                  rows={4}
                  value={settings.vnc_shipping_rules}
                  onChange={(e) => updateField('vnc_shipping_rules', e.target.value)}
                  className="w-full rounded-lg border border-slate-700 bg-slate-900 p-3 font-mono text-xs text-slate-100"
                />
              </label>

              <div className="flex flex-wrap items-center justify-between gap-4 border-t border-slate-100 pt-3">
                <div className="flex items-center gap-3">
                  <ToggleSwitch
                    checked={settings.vnc_paypal_vnd_enabled === 1}
                    onChange={(v) => updateField('vnc_paypal_vnd_enabled', v ? 1 : 0)}
                  />
                  <span className="text-xs font-semibold text-slate-700">Quy đổi VNĐ &rarr; USD cho PayPal</span>
                </div>
                <div className="flex items-center gap-2 text-xs text-slate-600">
                  <span>1 USD =</span>
                  <input
                    type="number"
                    min={1000}
                    step={100}
                    value={settings.vnc_paypal_rate}
                    onChange={(e) => updateField('vnc_paypal_rate', Math.max(1000, Number(e.target.value) || 25400))}
                    className="w-28 rounded-lg border border-slate-300 px-2.5 py-1.5 tabular-nums"
                  />
                  <span>VNĐ</span>
                </div>
              </div>
            </div>
          </div>

          <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
            <div className="flex items-center justify-between gap-4 border-b border-slate-200 bg-slate-50 px-5 py-4">
              <div>
                <h2 className="text-sm font-bold text-slate-900">
                  3. Decor Giao diện Trang Thanh toán Chuyên nghiệp (Checkout Decor Pro)
                </h2>
                <p className="text-xs text-slate-500">
                  Chỉ nạp CSS trong trang /checkout/ (0KB trang khác): lưới 2 cột chuẩn VN, cột Đơn hàng bám cuộn, thẻ phương thức thanh toán &amp; dải cam kết.
                </p>
              </div>
              <ToggleSwitch
                checked={settings.vnc_ui_decor_enabled === 1}
                onChange={(v) => updateField('vnc_ui_decor_enabled', v ? 1 : 0)}
              />
            </div>

            <div className="space-y-4 p-5 text-sm">
              <div className="grid gap-4 sm:grid-cols-2">
                <label className="flex items-center justify-between gap-3 rounded-lg border border-slate-200 px-3.5 py-2.5">
                  <div>
                    <span className="block text-xs font-semibold text-slate-800">Màu chủ đạo thương hiệu</span>
                    <span className="block text-[11px] text-slate-500">Bước hiện tại, focus &amp; viền chọn</span>
                  </div>
                  <input
                    type="color"
                    value={settings.vnc_ui_primary_color}
                    onChange={(e) => updateField('vnc_ui_primary_color', e.target.value)}
                    className="h-8 w-11 cursor-pointer rounded border border-slate-300 bg-white p-0.5"
                  />
                </label>

                <label className="flex items-center justify-between gap-3 rounded-lg border border-slate-200 px-3.5 py-2.5">
                  <div>
                    <span className="block text-xs font-semibold text-slate-800">Màu nhấn nút Đặt hàng</span>
                    <span className="block text-[11px] text-slate-500">CTA chính &amp; tổng thanh toán</span>
                  </div>
                  <input
                    type="color"
                    value={settings.vnc_ui_accent_color}
                    onChange={(e) => updateField('vnc_ui_accent_color', e.target.value)}
                    className="h-8 w-11 cursor-pointer rounded border border-slate-300 bg-white p-0.5"
                  />
                </label>
              </div>

              <div className="divide-y divide-slate-100 border-t border-slate-100">
                <div className="flex items-center justify-between gap-4 py-3">
                  <div>
                    <div className="font-semibold text-slate-800">Thanh tiến trình 3 bước đặt hàng</div>
                    <div className="text-xs text-slate-500">01. Giỏ hàng &rarr; 02. Thông tin &amp; Thanh toán &rarr; 03. Hoàn tất</div>
                  </div>
                  <ToggleSwitch
                    checked={settings.vnc_ui_show_steps === 1}
                    onChange={(v) => updateField('vnc_ui_show_steps', v ? 1 : 0)}
                  />
                </div>
                <div className="flex items-center justify-between gap-4 pt-3">
                  <div>
                    <div className="font-semibold text-slate-800">Dải cam kết uy tín dưới nút Đặt hàng</div>
                    <div className="text-xs text-slate-500">Kiểm tra hàng trước thanh toán · Đổi size linh hoạt · Bảo mật 100%</div>
                  </div>
                  <ToggleSwitch
                    checked={settings.vnc_ui_show_trust === 1}
                    onChange={(v) => updateField('vnc_ui_show_trust', v ? 1 : 0)}
                  />
                </div>
              </div>

              {settings.vnc_ui_decor_enabled === 1 && (
                <div className="rounded-xl border border-slate-300 bg-[#eef2f6] p-4 space-y-3">
                  <div className="text-[11px] font-bold uppercase tracking-wide text-slate-600">
                    Xem trước nhanh bố cục /checkout/ (2 cấp mới + Sửa giỏ hàng tại chỗ)
                  </div>
                  {settings.vnc_ui_show_steps === 1 && (
                    <div className="flex items-center justify-center gap-3 rounded-lg border border-slate-300 bg-white px-3 py-2 text-[11px] font-semibold shadow-xs">
                      <span className="text-emerald-700">✓ 01. Giỏ hàng</span>
                      <span className="h-0.5 w-6 rounded bg-emerald-500" />
                      <span style={{ color: settings.vnc_ui_primary_color }}>② 02. Thông tin &amp; Thanh toán</span>
                      <span className="h-0.5 w-6 rounded bg-slate-300" />
                      <span className="text-slate-400">③ 03. Hoàn tất</span>
                    </div>
                  )}
                  <div className="grid gap-3 md:grid-cols-[1.2fr_1fr]">
                    <div
                      className="overflow-hidden rounded-xl border border-slate-300 bg-white shadow-xs"
                      style={{ borderTopWidth: '3px', borderTopColor: settings.vnc_ui_primary_color }}
                    >
                      <div className="flex items-center gap-2 border-b border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs font-bold text-slate-900">
                        <span
                          className="inline-flex h-5 w-5 items-center justify-center rounded-md text-[10px] font-extrabold text-white"
                          style={{ backgroundColor: settings.vnc_ui_primary_color }}
                        >
                          1
                        </span>
                        Thông tin thanh toán
                      </div>
                      <div className="grid grid-cols-2 gap-2 p-3.5 text-[11px] text-slate-500">
                        <div className="col-span-2 rounded-md border border-slate-300 bg-slate-50 px-2.5 py-1.5 font-medium text-slate-800">
                          Họ và tên *
                        </div>
                        <div className="rounded-md border border-slate-300 bg-slate-50 px-2.5 py-1.5 font-medium text-slate-800">
                          Số điện thoại *
                        </div>
                        <div className="rounded-md border border-slate-300 bg-slate-50 px-2.5 py-1.5">
                          Email (tuỳ chọn)
                        </div>
                        <div
                          className="rounded-md border bg-white px-2.5 py-1.5 font-semibold text-slate-900"
                          style={{ borderColor: settings.vnc_ui_primary_color }}
                        >
                          TP. Hồ Chí Minh ▾
                        </div>
                        <div className="rounded-md border border-slate-300 bg-slate-50 px-2.5 py-1.5 font-medium text-slate-800">
                          Phường Sài Gòn ▾
                        </div>
                        <div className="col-span-2 rounded-md border border-slate-300 bg-slate-50 px-2.5 py-1.5">
                          Địa chỉ cụ thể (Số nhà, tên đường...) *
                        </div>
                      </div>
                    </div>
                    <div
                      className="overflow-hidden rounded-xl border border-slate-300 bg-white shadow-xs"
                      style={{ borderTopWidth: '3px', borderTopColor: settings.vnc_ui_primary_color }}
                    >
                      <div className="flex items-center gap-2 border-b border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs font-bold text-slate-900">
                        <span
                          className="inline-flex h-5 w-5 items-center justify-center rounded-md text-[10px] font-extrabold text-white"
                          style={{ backgroundColor: settings.vnc_ui_primary_color }}
                        >
                          2
                        </span>
                        Đơn hàng của bạn
                      </div>
                      <div className="space-y-2.5 p-3.5">
                        <div className="space-y-2 text-[11px] tabular-nums">
                          <div className="flex items-start justify-between gap-2 border-b border-slate-200 pb-2">
                            <div className="space-y-1">
                              <div className="font-semibold text-slate-900">Giày Pickleball Cross (Size 40)</div>
                              {settings.vnc_checkout_cart_edit === 1 && (
                                <div className="flex items-center gap-1.5">
                                  <span className="inline-flex items-center rounded border border-slate-300 bg-white text-[10px] font-bold">
                                    <span className="bg-slate-100 px-1.5 py-0.5">−</span>
                                    <span className="px-2 py-0.5">1</span>
                                    <span className="bg-slate-100 px-1.5 py-0.5">+</span>
                                  </span>
                                  <span className="rounded border border-slate-200 px-1.5 py-0.5 text-[10px] text-rose-600">
                                    Xóa
                                  </span>
                                </div>
                              )}
                            </div>
                            <span className="font-bold text-slate-900 whitespace-nowrap">1,500,000₫</span>
                          </div>
                          <div className="flex justify-between text-slate-600">
                            <span>Vận chuyển</span>
                            <span className="font-semibold text-emerald-700">Miễn phí</span>
                          </div>
                          <div className="flex justify-between rounded-lg border-t-2 border-orange-300 bg-orange-50 px-2.5 py-2 text-xs font-extrabold">
                            <span className="text-slate-900">Tổng cộng</span>
                            <span style={{ color: settings.vnc_ui_accent_color }}>1,500,000₫</span>
                          </div>
                        </div>
                        <div
                          className="rounded-lg border-2 bg-sky-50/70 px-2.5 py-2 text-[11px] font-bold text-slate-900"
                          style={{ borderColor: settings.vnc_ui_primary_color }}
                        >
                          ● Trả tiền mặt khi nhận hàng (COD)
                        </div>
                        <div
                          className="rounded-lg py-2.5 text-center text-xs font-extrabold tracking-wide text-white shadow-xs"
                          style={{ backgroundColor: settings.vnc_ui_accent_color }}
                        >
                          ĐẶT HÀNG NGAY
                        </div>
                        {settings.vnc_ui_show_trust === 1 && (
                          <div className="border-t border-slate-200 pt-2 text-[10.5px] text-slate-600">
                            Kiểm tra hàng trước thanh toán · Đổi size nhanh · Bảo mật 100%
                          </div>
                        )}
                      </div>
                    </div>
                  </div>
                </div>
              )}
            </div>
          </div>
        </div>
      )}

      {/* TAB 5: THANK YOU PRO & HTML EMAIL */}
      {activeTab === 'thankyou' && (
        <div className="grid gap-6 lg:grid-cols-[1.15fr_0.95fr] items-start">
          <div className="space-y-5">
            {/* 4.1 Thank You Page Settings */}
            <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
              <div className="flex items-center justify-between gap-4 border-b border-slate-200 bg-slate-50 px-5 py-4">
                <div>
                  <h2 className="text-sm font-bold text-slate-900">1. Trang Cảm Ơn Đơn Hàng (Thank You Pro)</h2>
                  <p className="text-xs text-slate-500">Đồng bộ thương hiệu SUMSTORE.VN (#00779E / #F26522) và Flatsome.</p>
                </div>
                <ToggleSwitch
                  checked={settings.ty_enabled === 1}
                  onChange={(v) => updateField('ty_enabled', v ? 1 : 0)}
                />
              </div>

              <div className="divide-y divide-slate-100 px-5 text-sm">
                <div className="space-y-1.5 py-3.5">
                  <label className="block text-xs font-semibold text-slate-700">
                    Tiêu đề chính (hỗ trợ <code className="font-mono">{'{customer_name}'}</code>,{' '}
                    <code className="font-mono">{'{order_number}'}</code>)
                  </label>
                  <input
                    type="text"
                    value={settings.ty_heading}
                    onChange={(e) => updateField('ty_heading', e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                  />
                </div>

                <div className="space-y-1.5 py-3.5">
                  <label className="block text-xs font-semibold text-slate-700">Lời cảm ơn phụ</label>
                  <textarea
                    rows={2}
                    value={settings.ty_subheading}
                    onChange={(e) => updateField('ty_subheading', e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                  />
                </div>

                <div className="grid gap-3 py-3.5 sm:grid-cols-2">
                  <label className="flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs">
                    <span className="font-semibold text-slate-700">Màu chủ đạo</span>
                    <div className="flex items-center gap-2">
                      <span className="font-mono text-[11px] text-slate-500 uppercase">
                        {settings.ty_primary_color}
                      </span>
                      <input
                        type="color"
                        value={settings.ty_primary_color}
                        onChange={(e) => updateField('ty_primary_color', e.target.value)}
                        className="h-6 w-8 cursor-pointer rounded border border-slate-300 bg-white p-0.5"
                      />
                    </div>
                  </label>
                  <label className="flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs">
                    <span className="font-semibold text-slate-700">Màu nhấn giá / Coupon</span>
                    <div className="flex items-center gap-2">
                      <span className="font-mono text-[11px] text-slate-500 uppercase">
                        {settings.ty_accent_color}
                      </span>
                      <input
                        type="color"
                        value={settings.ty_accent_color}
                        onChange={(e) => updateField('ty_accent_color', e.target.value)}
                        className="h-6 w-8 cursor-pointer rounded border border-slate-300 bg-white p-0.5"
                      />
                    </div>
                  </label>
                </div>

                <div className="py-3.5">
                  <ToggleSwitch
                    checked={settings.ty_show_stepper === 1}
                    onChange={(v) => updateField('ty_show_stepper', v ? 1 : 0)}
                    label="Hiển thị thanh tiến trình 4 bước (Đặt hàng → Xác nhận → Đóng gói → Giao hàng)"
                  />
                </div>

                <div className="grid gap-3 py-3.5 sm:grid-cols-2">
                  <div className="space-y-1">
                    <label className="block text-xs font-semibold text-slate-700">Hotline hỗ trợ</label>
                    <input
                      type="text"
                      value={settings.ty_hotline}
                      onChange={(e) => updateField('ty_hotline', e.target.value)}
                      className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
                    />
                  </div>
                  <div className="space-y-1">
                    <label className="block text-xs font-semibold text-slate-700">Link Chat Zalo</label>
                    <input
                      type="url"
                      value={settings.ty_zalo_url}
                      onChange={(e) => updateField('ty_zalo_url', e.target.value)}
                      className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
                    />
                  </div>
                </div>
              </div>
            </div>

            {/* 4.2 VietQR & Coupon */}
            <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
              <div className="flex items-center justify-between gap-4 border-b border-slate-200 bg-slate-50 px-5 py-4">
                <div>
                  <h2 className="text-sm font-bold text-slate-900">2. VietQR Tự Động &amp; Mã Giảm Giá Tri Ân</h2>
                  <p className="text-xs text-slate-500">Tự động điền sẵn số tiền &amp; mã đơn hàng cho đơn chuyển khoản ngân hàng.</p>
                </div>
                <ToggleSwitch
                  checked={settings.ty_bank_qr_enabled === 1}
                  onChange={(v) => updateField('ty_bank_qr_enabled', v ? 1 : 0)}
                />
              </div>

              <div className="divide-y divide-slate-100 px-5 text-sm">
                <div className="grid gap-3 py-3.5 sm:grid-cols-2">
                  <div className="space-y-1">
                    <label className="block text-xs font-semibold text-slate-700">Ngân hàng VietQR</label>
                    <select
                      value={settings.ty_bank_id}
                      onChange={(e) => updateField('ty_bank_id', e.target.value)}
                      className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                    >
                      {VIETQR_BANKS.map((bank) => (
                        <option key={bank.code} value={bank.code}>
                          {bank.label}
                        </option>
                      ))}
                    </select>
                  </div>
                  <div className="space-y-1">
                    <label className="block text-xs font-semibold text-slate-700">Tiền tố nội dung CK</label>
                    <input
                      type="text"
                      value={settings.ty_bank_memo_prefix}
                      onChange={(e) => updateField('ty_bank_memo_prefix', e.target.value)}
                      className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-mono"
                    />
                  </div>
                </div>

                <div className="grid gap-3 py-3.5 sm:grid-cols-2">
                  <div className="space-y-1">
                    <label className="block text-xs font-semibold text-slate-700">Số tài khoản</label>
                    <input
                      type="text"
                      value={settings.ty_bank_account}
                      onChange={(e) => updateField('ty_bank_account', e.target.value)}
                      className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-mono"
                    />
                  </div>
                  <div className="space-y-1">
                    <label className="block text-xs font-semibold text-slate-700">Chủ tài khoản</label>
                    <input
                      type="text"
                      value={settings.ty_bank_holder}
                      onChange={(e) => updateField('ty_bank_holder', e.target.value)}
                      className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
                    />
                  </div>
                </div>

                <div className="space-y-3 py-3.5">
                  <ToggleSwitch
                    checked={settings.ty_coupon_enabled === 1}
                    onChange={(v) => updateField('ty_coupon_enabled', v ? 1 : 0)}
                    label="Hiện thẻ mã giảm giá tri ân cho đơn tiếp theo"
                  />
                  {settings.ty_coupon_enabled === 1 && (
                    <div className="grid gap-3 sm:grid-cols-[140px_1fr]">
                      <input
                        type="text"
                        value={settings.ty_coupon_code}
                        onChange={(e) => updateField('ty_coupon_code', e.target.value)}
                        placeholder="CAMON5"
                        className="rounded-lg border border-slate-300 px-3 py-1.5 font-mono text-sm font-bold"
                      />
                      <input
                        type="text"
                        value={settings.ty_coupon_desc}
                        onChange={(e) => updateField('ty_coupon_desc', e.target.value)}
                        placeholder="Mô tả ưu đãi..."
                        className="rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
                      />
                    </div>
                  )}
                </div>
              </div>
            </div>

            {/* 4.3 HTML Email Settings */}
            <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
              <div className="flex items-center justify-between gap-4 border-b border-slate-200 bg-slate-50 px-5 py-4">
                <div>
                  <h2 className="text-sm font-bold text-slate-900">3. Email Cảm Ơn HTML Chuẩn Thương Hiệu</h2>
                  <p className="text-xs text-slate-500">Chống gửi trùng chuẩn HPOS, tự bỏ qua nếu khách không điền email lúc đặt hàng.</p>
                </div>
                <ToggleSwitch
                  checked={settings.ty_email_enabled === 1}
                  onChange={(v) => updateField('ty_email_enabled', v ? 1 : 0)}
                />
              </div>

              <div className="divide-y divide-slate-100 px-5 text-sm">
                <div className="space-y-1.5 py-3.5">
                  <label className="block text-xs font-semibold text-slate-700">Tiêu đề Email (Subject)</label>
                  <input
                    type="text"
                    value={settings.ty_email_subject}
                    onChange={(e) => updateField('ty_email_subject', e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                  />
                </div>

                <div className="grid gap-3 py-3.5 sm:grid-cols-2">
                  <div className="space-y-1">
                    <label className="block text-xs font-semibold text-slate-700">Tên người gửi</label>
                    <input
                      type="text"
                      value={settings.ty_email_sender_name}
                      onChange={(e) => updateField('ty_email_sender_name', e.target.value)}
                      className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
                    />
                  </div>
                  <div className="space-y-1">
                    <label className="block text-xs font-semibold text-slate-700">Reply-To Email</label>
                    <input
                      type="email"
                      value={settings.ty_email_reply_to}
                      onChange={(e) => updateField('ty_email_reply_to', e.target.value)}
                      className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
                    />
                  </div>
                </div>

                <div className="space-y-1.5 py-3.5">
                  <label className="block text-xs font-semibold text-slate-700">Lời chào mở đầu Email</label>
                  <textarea
                    rows={2}
                    value={settings.ty_email_greeting}
                    onChange={(e) => updateField('ty_email_greeting', e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                  />
                </div>

                <div className="space-y-1.5 py-3.5">
                  <label className="block text-xs font-semibold text-slate-700">Ghi chú chân Email</label>
                  <textarea
                    rows={2}
                    value={settings.ty_email_footer_note}
                    onChange={(e) => updateField('ty_email_footer_note', e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                  />
                </div>

                <div className="py-3.5">
                  <ToggleSwitch
                    checked={settings.ty_email_disable_wc_default === 1}
                    onChange={(v) => updateField('ty_email_disable_wc_default', v ? 1 : 0)}
                    label="Tắt email xác nhận mặc định của WooCommerce để khách chỉ nhận 1 email đẹp"
                  />
                </div>

                <div className="py-3.5 space-y-2">
                  <label className="block text-xs font-semibold text-slate-700">Gửi Email Kiểm Tra (Test)</label>
                  <div className="flex flex-wrap gap-2">
                    <input
                      type="email"
                      value={testEmailAddr}
                      onChange={(e) => setTestEmailAddr(e.target.value)}
                      className="flex-1 min-w-[200px] rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
                    />
                    <button
                      type="button"
                      onClick={handleSimulateTestEmail}
                      className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-800 hover:bg-slate-50 cursor-pointer whitespace-nowrap"
                    >
                      <Send className="h-3.5 w-3.5" />
                      Gửi Email Mẫu
                    </button>
                  </div>
                </div>
              </div>
            </div>

            {/* 4.4 Zalo OA ZNS Settings */}
            <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
              <div className="flex items-center justify-between gap-4 border-b border-slate-200 bg-slate-50 px-5 py-4">
                <div>
                  <h2 className="text-sm font-bold text-slate-900">
                    4. Tự động gửi Zalo OA (ZNS) tới SĐT khách khi đặt đơn xong
                  </h2>
                  <p className="text-xs text-slate-500">
                    OAuth v4 tự xoay vòng Refresh Token, tự chuẩn hóa SĐT 09... → 849..., chống gửi trùng HPOS.
                  </p>
                </div>
                <ToggleSwitch
                  checked={settings.zns_enabled === 1}
                  onChange={(v) => updateField('zns_enabled', v ? 1 : 0)}
                />
              </div>

              <div className="divide-y divide-slate-100 px-5 text-sm">
                <div className="py-3.5">
                  <ToggleSwitch
                    checked={settings.zns_sandbox_mode === 1}
                    onChange={(v) => updateField('zns_sandbox_mode', v ? 1 : 0)}
                    label="Chế độ Sandbox (development) — Miễn phí 0đ khi test với SĐT Admin OA"
                  />
                </div>

                <div className="grid gap-3 py-3.5 sm:grid-cols-2">
                  <div className="space-y-1">
                    <label className="block text-xs font-semibold text-slate-700">Zalo App ID</label>
                    <input
                      type="text"
                      value={settings.zns_app_id}
                      onChange={(e) => updateField('zns_app_id', e.target.value)}
                      placeholder="Nhập App ID..."
                      className="w-full rounded-lg border border-slate-300 px-3 py-1.5 font-mono text-xs"
                    />
                  </div>
                  <div className="space-y-1">
                    <label className="block text-xs font-semibold text-slate-700">Zalo Secret Key</label>
                    <input
                      type="password"
                      value={settings.zns_secret_key}
                      onChange={(e) => updateField('zns_secret_key', e.target.value)}
                      placeholder="Nhập Secret Key..."
                      className="w-full rounded-lg border border-slate-300 px-3 py-1.5 font-mono text-xs"
                    />
                  </div>
                </div>

                <div className="grid gap-3 py-3.5 sm:grid-cols-[1fr_160px]">
                  <div className="space-y-1">
                    <label className="block text-xs font-semibold text-slate-700">OA Refresh Token</label>
                    <input
                      type="password"
                      value={settings.zns_refresh_token}
                      onChange={(e) => updateField('zns_refresh_token', e.target.value)}
                      placeholder="Dán Refresh Token lần đầu..."
                      className="w-full rounded-lg border border-slate-300 px-3 py-1.5 font-mono text-xs"
                    />
                  </div>
                  <div className="space-y-1">
                    <label className="block text-xs font-semibold text-slate-700">Template ID</label>
                    <input
                      type="text"
                      value={settings.zns_template_id}
                      onChange={(e) => updateField('zns_template_id', e.target.value)}
                      placeholder="vd: 345678"
                      className="w-full rounded-lg border border-slate-300 px-3 py-1.5 font-mono text-xs"
                    />
                  </div>
                </div>

                <div className="space-y-1.5 py-3.5">
                  <label className="block text-xs font-semibold text-slate-700">
                    Ánh xạ biến Template (sửa trực tiếp để xem live bên phải)
                  </label>
                  <textarea
                    rows={5}
                    value={settings.zns_param_map}
                    onChange={(e) => updateField('zns_param_map', e.target.value)}
                    spellCheck={false}
                    className="w-full rounded-lg border border-slate-700 bg-slate-900 p-3 font-mono text-xs text-slate-100"
                  />
                </div>

                <div className="py-3.5 space-y-2">
                  <label className="block text-xs font-semibold text-slate-700">Gửi thử tin nhắn Zalo ZNS</label>
                  <div className="flex flex-wrap gap-2">
                    <input
                      type="text"
                      value={testZnsPhone}
                      onChange={(e) => setTestZnsPhone(e.target.value)}
                      placeholder="0916916913"
                      className="flex-1 min-w-[180px] rounded-lg border border-slate-300 px-3 py-1.5 font-mono text-xs"
                    />
                    <button
                      type="button"
                      onClick={handleSimulateTestZns}
                      className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-800 hover:bg-slate-50 cursor-pointer whitespace-nowrap"
                    >
                      <Send className="h-3.5 w-3.5" />
                      Gửi Zalo ZNS Test
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>

          {/* Live Interactive Preview: Thank You Page, HTML Email & Zalo ZNS */}
          <ThankYouPreviewPanel settings={settings} />
        </div>
      )}

      {/* TAB 5: CODE SNIPPETS */}
      {activeTab === 'code' && (
        <div className="space-y-5">
          <div className="rounded-xl border border-slate-200 bg-white px-6 py-4">
            <ToggleSwitch
              checked={settings.code_exclude_admins === 1}
              onChange={(v) => updateField('code_exclude_admins', v ? 1 : 0)}
              label="Không chạy mã Tracking này đối với Quản trị viên đang đăng nhập"
            />
          </div>

          {(
            [
              {
                toggle: 'code_head_enabled' as const,
                field: 'code_head' as const,
                title: '1. Mã chèn trong <head> (wp_head — ưu tiên cao)',
                placeholder: '<!-- Google Analytics 4, Meta Pixel, Search Console -->',
              },
              {
                toggle: 'code_body_enabled' as const,
                field: 'code_body' as const,
                title: '2. Mã chèn ngay sau thẻ mở <body> (wp_body_open)',
                placeholder: '<!-- Google Tag Manager (noscript) -->',
              },
              {
                toggle: 'code_footer_enabled' as const,
                field: 'code_footer' as const,
                title: '3. Mã chèn trước thẻ đóng </body> (wp_footer)',
                placeholder: '<!-- Nút chat Zalo, Hotline nổi, script phụ -->',
              },
            ] as const
          ).map((zone) => (
            <div key={zone.field} className="rounded-xl border border-slate-200 bg-white overflow-hidden">
              <div className="flex items-center justify-between gap-4 border-b border-slate-200 bg-slate-50 px-6 py-3.5">
                <h2 className="text-sm font-bold text-slate-900">{zone.title}</h2>
                <ToggleSwitch
                  checked={settings[zone.toggle] === 1}
                  onChange={(v) => updateField(zone.toggle, v ? 1 : 0)}
                />
              </div>
              <div className="p-5">
                <textarea
                  value={settings[zone.field]}
                  onChange={(e) => updateField(zone.field, e.target.value)}
                  placeholder={zone.placeholder}
                  rows={4}
                  spellCheck={false}
                  className="w-full rounded-lg border border-slate-700 bg-slate-900 p-3.5 font-mono text-xs text-slate-100 placeholder:text-slate-500"
                />
              </div>
            </div>
          ))}
        </div>
      )}

      {/* TAB 6: GITHUB AUTO-UPDATER & BACKUP JSON */}
      {activeTab === 'backup' && (
        <div className="space-y-6">
          {/* GitHub Auto-Updater Card */}
          <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
            <div className="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 bg-slate-50 px-6 py-4">
              <div className="flex items-start gap-3">
                <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-slate-900 text-white">
                  <GitBranch className="h-4 w-4" />
                </div>
                <div>
                  <h2 className="text-sm font-bold text-slate-900">
                    Cập nhật tự động 1-Click từ GitHub Releases (GitHub Auto-Updater)
                  </h2>
                  <p className="text-xs text-slate-500">
                    Mỗi khi đẩy mã mới và tạo Release trên GitHub, WordPress tự báo cập nhật ngay trong mục Plugin (cache 12 giờ, 0 nặng web).
                  </p>
                </div>
              </div>
              <span className="font-mono text-xs font-semibold text-slate-600 tabular-nums">
                Phiên bản hiện tại: v1.2.0
              </span>
            </div>

            <div className="divide-y divide-slate-100 px-6 text-sm">
              <div className="grid gap-3 py-4 md:grid-cols-[220px_1fr]">
                <div className="font-semibold text-slate-800">Bật GitHub Auto-Updater</div>
                <ToggleSwitch
                  checked={settings.gh_updater_enabled === 1}
                  onChange={(v) => updateField('gh_updater_enabled', v ? 1 : 0)}
                  label="Tự động kiểm tra bản Release mới mỗi 12 giờ và tự sửa tên thư mục plugin khi giải nén"
                />
              </div>

              <div className="grid gap-3 py-4 md:grid-cols-[220px_1fr]">
                <div className="font-semibold text-slate-800">GitHub Repository</div>
                <div className="space-y-1">
                  <input
                    type="text"
                    value={settings.gh_repo}
                    onChange={(e) => updateField('gh_repo', e.target.value)}
                    placeholder="vd: sumstore-vn/sumstore-core-booster"
                    className="w-full max-w-md rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs text-slate-900"
                  />
                  <p className="text-xs text-slate-500">
                    Hỗ trợ nhập dạng <code className="font-mono">username/ten-repo</code> hoặc dán nguyên URL GitHub.
                  </p>
                </div>
              </div>

              <div className="grid gap-3 py-4 md:grid-cols-[220px_1fr]">
                <div className="font-semibold text-slate-800">Personal Access Token</div>
                <div className="space-y-1">
                  <input
                    type="password"
                    value={settings.gh_token}
                    onChange={(e) => updateField('gh_token', e.target.value)}
                    placeholder="ghp_xxxxxxxxxxxx (Bỏ trống nếu repo là Public)"
                    className="w-full max-w-md rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs text-slate-900"
                  />
                  <p className="text-xs text-slate-500">
                    Chỉ cần điền nếu kho GitHub của bạn là <strong>Private</strong>. Token sẽ tự động bị xóa sạch khi bạn xuất file JSON sao lưu.
                  </p>
                </div>
              </div>

              <div className="flex flex-wrap items-center justify-between gap-3 py-4">
                <div className="text-xs text-slate-600 leading-relaxed max-w-2xl">
                  <strong>Quy trình 3 bước khi nâng cấp plugin:</strong> 1) Upload file{' '}
                  <code className="font-mono">sumstore-core-booster.php</code> mới (tăng số Version) lên GitHub → 2) Bấm{' '}
                  <strong>Releases → Create a new release</strong> với Tag mới (vd <code className="font-mono">v1.2.0</code>) → 3) Bấm{' '}
                  <strong>Cập nhật ngay</strong> trong WP-Admin.
                </div>
                <button
                  type="button"
                  onClick={handleSimulateGithubCheck}
                  className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-50 whitespace-nowrap cursor-pointer"
                >
                  <RefreshCw className="h-3.5 w-3.5" />
                  Kiểm tra cập nhật ngay
                </button>
              </div>

              {ghCheckNote && (
                <div className="py-3">
                  <div className="rounded-lg border border-blue-200 bg-blue-50 px-3.5 py-2.5 text-xs font-medium text-blue-900">
                    {ghCheckNote}
                  </div>
                </div>
              )}
            </div>
          </div>

          <div className="grid gap-6 md:grid-cols-2">
            <div className="rounded-xl border border-slate-200 bg-white p-6 space-y-6">
              <div>
                <h2 className="text-sm font-bold text-slate-900">Xuất file cấu hình .json</h2>
                <p className="mt-1 text-xs text-slate-500">
                  Xuất toàn bộ cấu hình 6 Tab bạn vừa tinh chỉnh thành file <code>.json</code> để nhập thẳng vào Tab 6 trên website WordPress thật.
                </p>
                <button
                  type="button"
                  onClick={() => downloadSettingsJson(settings)}
                  className="mt-4 inline-flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 cursor-pointer"
                >
                  <Download className="h-4 w-4" />
                  Tải xuống file cấu hình .json
                </button>
              </div>

              <div className="border-t border-slate-200 pt-5">
                <h3 className="text-sm font-bold text-rose-700">Khôi phục mặc định</h3>
                <p className="mt-1 text-xs text-slate-500">Đưa toàn bộ cấu hình mô phỏng về mặc định ban đầu.</p>
                <button
                  type="button"
                  onClick={() => {
                    onChange(DEFAULT_PLUGIN_SETTINGS);
                    setSavedToast('Đã khôi phục toàn bộ cấu hình mặc định.');
                    setTimeout(() => setSavedToast(null), 3000);
                  }}
                  className="mt-3 inline-flex items-center gap-2 rounded-lg border border-rose-200 bg-rose-50 px-4 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-100 cursor-pointer"
                >
                  <RotateCcw className="h-3.5 w-3.5" />
                  Khôi phục mặc định
                </button>
              </div>
            </div>

            <div className="rounded-xl border border-slate-200 bg-white p-6 space-y-3">
              <h2 className="text-sm font-bold text-slate-900">Nhập cấu hình .json</h2>
              <p className="text-xs text-slate-500">Dán chuỗi JSON sao lưu để kiểm thử khôi phục cấu hình ngay tại đây.</p>
              <textarea
                value={importText}
                onChange={(e) => setImportText(e.target.value)}
                rows={7}
                spellCheck={false}
                placeholder='{"settings": {"ty_primary_color": "#00779e"}}'
                className="w-full rounded-lg border border-slate-700 bg-slate-900 p-3 font-mono text-xs text-slate-100 placeholder:text-slate-500"
              />
              {importError && <p className="text-xs font-medium text-rose-600">{importError}</p>}
              <button
                type="button"
                onClick={handleImportJson}
                className="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-50 cursor-pointer"
              >
                Nhập &amp; Áp dụng JSON
              </button>
            </div>
          </div>
        </div>
      )}
      </div>
    </div>
  );
}

function ToggleSwitch({
  checked,
  onChange,
  label,
}: {
  checked: boolean;
  onChange: (next: boolean) => void;
  label?: string;
}) {
  return (
    <label className="inline-flex items-center gap-2.5 cursor-pointer select-none">
      <button
        type="button"
        role="switch"
        aria-checked={checked}
        onClick={() => onChange(!checked)}
        className={`relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors cursor-pointer ${
          checked ? 'bg-blue-600' : 'bg-slate-300'
        }`}
      >
        <span
          className={`inline-block h-4 w-4 transform rounded-full bg-white transition-transform ${
            checked ? 'translate-x-6' : 'translate-x-1'
          }`}
        />
      </button>
      {label && <span className="text-sm text-slate-700">{label}</span>}
    </label>
  );
}
