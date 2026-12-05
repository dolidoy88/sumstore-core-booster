import { useState } from 'react';
import { ShoppingBag, Store } from 'lucide-react';
import type { PluginSettings } from '../types/pluginSettings';

interface SwatchesPreviewPanelProps {
  settings: PluginSettings;
}

interface SampleColorVariant {
  id: string;
  name: string;
  hex: string;
  secondaryHex?: string;
  accentHex: string;
  price: string;
}

const SAMPLE_VARIANTS: SampleColorVariant[] = [
  { id: 'cam-dam', name: 'Cam Đậm', hex: '#f26522', accentHex: '#ffffff', price: '165.000đ' },
  { id: 'xanh-bich', name: 'Xanh Bích', hex: '#00779e', accentHex: '#fde047', price: '165.000đ' },
  {
    id: 'trang-bich',
    name: 'Trắng / Xanh',
    hex: '#ffffff',
    secondaryHex: '#00779e',
    accentHex: '#00779e',
    price: '175.000đ',
  },
  { id: 'do-do', name: 'Đỏ Đô', hex: '#b91c1c', accentHex: '#fef08a', price: '165.000đ' },
  { id: 'den', name: 'Đen Tuyền', hex: '#1e293b', accentHex: '#38bdf8', price: '165.000đ' },
  { id: 'vang-chanh', name: 'Vàng Chanh', hex: '#eab308', accentHex: '#1e293b', price: '170.000đ' },
  { id: 'xanh-la', name: 'Xanh Lá', hex: '#15803d', accentHex: '#ffffff', price: '170.000đ' },
];

const SAMPLE_SIZES: Array<{ code: string; outOfStock?: boolean }> = [
  { code: 'S' },
  { code: 'M' },
  { code: 'L' },
  { code: 'XL', outOfStock: true },
  { code: 'XXL' },
];

function JerseyIllustration({
  primary,
  secondary,
  accent,
  size = 44,
}: {
  primary: string;
  secondary?: string;
  accent: string;
  size?: number;
}) {
  const gradId = `jersey-${primary.replace('#', '')}-${(secondary || '').replace('#', '')}-${size}`;
  return (
    <svg
      width={size}
      height={size}
      viewBox="0 0 80 80"
      fill="none"
      aria-hidden="true"
      className="block shrink-0"
    >
      {secondary && (
        <defs>
          <linearGradient id={gradId} x1="0" y1="0" x2="1" y2="1">
            <stop offset="50%" stopColor={primary} />
            <stop offset="50%" stopColor={secondary} />
          </linearGradient>
        </defs>
      )}
      <path
        d="M26 14 L33 18 C36 21 44 21 47 18 L54 14 L70 25 L63 39 L55 35 L55 66 L25 66 L25 35 L17 39 L10 25 Z"
        fill={secondary ? `url(#${gradId})` : primary}
        stroke="#cbd5e1"
        strokeWidth="2"
        strokeLinejoin="round"
      />
      <path
        d="M32 16 C35 23 45 23 48 16"
        stroke={accent}
        strokeWidth="2.5"
        strokeLinecap="round"
      />
      <rect x="33" y="32" width="14" height="4" rx="2" fill={accent} opacity="0.88" />
      <rect x="36" y="40" width="8" height="2.5" rx="1.25" fill={accent} opacity="0.65" />
    </svg>
  );
}

export default function SwatchesPreviewPanel({ settings }: SwatchesPreviewPanelProps) {
  const [viewMode, setViewMode] = useState<'single' | 'archive'>('single');
  const [selectedColorId, setSelectedColorId] = useState<string>('cam-dam');
  const [hoveredColorId, setHoveredColorId] = useState<string | null>(null);
  const [selectedSize, setSelectedSize] = useState<string>('L');
  const [expandedAll, setExpandedAll] = useState<boolean>(false);

  const [archiveActiveId, setArchiveActiveId] = useState<string>('cam-dam');

  const activeVariant =
    SAMPLE_VARIANTS.find(
      (v) => v.id === (settings.sw_hover_swap_single === 1 && hoveredColorId ? hoveredColorId : selectedColorId),
    ) ?? SAMPLE_VARIANTS[0];

  const selectedVariantObj = SAMPLE_VARIANTS.find((v) => v.id === selectedColorId) ?? null;
  const archiveVariant =
    SAMPLE_VARIANTS.find((v) => v.id === archiveActiveId) ?? SAMPLE_VARIANTS[0];

  const imgRadius =
    settings.sw_image_shape === 'circle'
      ? '9999px'
      : settings.sw_image_shape === 'square'
        ? '2px'
        : '6px';

  const btnRadius =
    settings.sw_button_shape === 'pill'
      ? '9999px'
      : settings.sw_button_shape === 'square'
        ? '2px'
        : '6px';

  const archRadius =
    settings.sw_archive_shape === 'circle'
      ? '9999px'
      : settings.sw_archive_shape === 'square'
        ? '1px'
        : '4px';

  const visibleSingleVariants =
    settings.sw_single_max_items > 0 && !expandedAll
      ? SAMPLE_VARIANTS.slice(0, settings.sw_single_max_items)
      : SAMPLE_VARIANTS;

  const hiddenSingleCount = Math.max(0, SAMPLE_VARIANTS.length - visibleSingleVariants.length);

  const archiveLimit = Math.max(2, Math.min(SAMPLE_VARIANTS.length, settings.sw_archive_limit || 5));
  const visibleArchiveVariants = SAMPLE_VARIANTS.slice(0, archiveLimit);
  const archiveOverflow = Math.max(0, SAMPLE_VARIANTS.length - visibleArchiveVariants.length);

  const handleSelectColor = (id: string) => {
    if (selectedColorId === id && settings.sw_clear_on_reselect === 1) {
      setSelectedColorId('');
    } else {
      setSelectedColorId(id);
    }
  };

  const renderArchiveSwatchRow = () => {
    if (settings.sw_enable_archive !== 1 || settings.sw_enabled !== 1) {
      return (
        <div className="my-2 rounded border border-dashed border-slate-200 px-2 py-1 text-center text-[11px] text-slate-400">
          Swatches Danh Mục đang tắt
        </div>
      );
    }

    return (
      <div
        className="my-2 flex flex-wrap items-center gap-1.5"
        style={{ justifyContent: settings.sw_archive_align }}
      >
        {visibleArchiveVariants.map((v) => {
          const isActive = archiveActiveId === v.id;
          const isColorOnly = settings.sw_archive_style === 'color';
          const bgStyle = v.secondaryHex
            ? `linear-gradient(135deg, ${v.hex} 50%, ${v.secondaryHex} 50%)`
            : v.hex;

          return (
            <button
              key={v.id}
              type="button"
              title={v.name}
              onClick={() => setArchiveActiveId(v.id)}
              onMouseEnter={() => {
                if (settings.sw_archive_trigger === 'hover_click') {
                  setArchiveActiveId(v.id);
                }
              }}
              className="relative flex items-center justify-center overflow-hidden transition-transform hover:scale-105 cursor-pointer"
              style={{
                width: `${isColorOnly ? settings.sw_archive_dot_size : settings.sw_archive_width}px`,
                height: `${isColorOnly ? settings.sw_archive_dot_size : settings.sw_archive_height}px`,
                borderRadius: archRadius,
                border: isActive
                  ? `2px solid ${settings.sw_primary_color}`
                  : `1px solid ${settings.sw_border_color}`,
                background: isColorOnly ? bgStyle : '#f8fafc',
                boxShadow: isActive ? `0 0 0 1px ${settings.sw_primary_color}33` : 'none',
              }}
            >
              {!isColorOnly && (
                <JerseyIllustration
                  primary={v.hex}
                  secondary={v.secondaryHex}
                  accent={v.accentHex}
                  size={Math.max(16, Math.min(settings.sw_archive_width, settings.sw_archive_height) - 4)}
                />
              )}
            </button>
          );
        })}
        {archiveOverflow > 0 && (
          <span
            className="inline-flex items-center justify-center rounded border border-slate-200 bg-slate-100 px-1.5 text-[10px] font-bold text-slate-600 tabular-nums"
            style={{
              height: `${
                settings.sw_archive_style === 'color'
                  ? Math.max(18, settings.sw_archive_dot_size)
                  : Math.min(26, settings.sw_archive_height)
              }px`,
            }}
          >
            +{archiveOverflow}
          </span>
        )}
      </div>
    );
  };

  return (
    <div className="rounded-xl border border-slate-200 bg-white overflow-hidden lg:sticky lg:top-20">
      <div className="flex items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-4 py-3">
        <div>
          <h3 className="text-xs font-bold uppercase tracking-wider text-slate-700">
            Xem trước Swatches Pro
          </h3>
          <p className="text-[11px] text-slate-500">
            Bấm hoặc rê chuột vào từng màu &amp; size để kiểm tra hiệu ứng thực tế
          </p>
        </div>
        <div className="flex items-center gap-1 rounded-lg bg-slate-200/70 p-0.5">
          <button
            type="button"
            onClick={() => setViewMode('single')}
            className={`inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-[11px] font-semibold transition-colors cursor-pointer ${
              viewMode === 'single' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
            }`}
          >
            <ShoppingBag className="h-3 w-3" />
            Sản phẩm
          </button>
          <button
            type="button"
            onClick={() => setViewMode('archive')}
            className={`inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-[11px] font-semibold transition-colors cursor-pointer ${
              viewMode === 'archive' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
            }`}
          >
            <Store className="h-3 w-3" />
            Danh mục
          </button>
        </div>
      </div>

      <div className="p-4">
        {settings.sw_enabled !== 1 ? (
          <div className="rounded-lg border border-dashed border-slate-300 bg-slate-50 p-6 text-center text-xs text-slate-500">
            Module <strong>Biến thể Swatches Pro</strong> đang tắt. Bật công tắc ở thẻ 1 để xem giao diện.
          </div>
        ) : viewMode === 'single' ? (
          <div className="space-y-4">
            {/* Simulated Single Product Header */}
            <div className="flex items-center gap-4 rounded-xl border border-slate-200 bg-slate-50 p-3.5">
              <div className="flex h-24 w-24 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white">
                <JerseyIllustration
                  primary={activeVariant.hex}
                  secondary={activeVariant.secondaryHex}
                  accent={activeVariant.accentHex}
                  size={76}
                />
              </div>
              <div className="min-w-0 flex-1">
                <div className="text-[11px] font-medium uppercase tracking-wide text-slate-400">
                  SUMSTORE.VN · ÁO ĐÁ BANH
                </div>
                <div className="mt-0.5 text-sm font-bold text-slate-900">
                  Áo Thể Thao Bulbal Retro Milano
                </div>
                <div className="mt-1 text-base font-extrabold text-[#ee4d2d] tabular-nums">
                  {activeVariant.price}
                </div>
                {settings.sw_generate_variation_url === 1 && selectedVariantObj && (
                  <div className="mt-1 truncate font-mono text-[10px] text-slate-400">
                    ?attribute_pa_mau-sac={selectedVariantObj.id}&amp;attribute_pa_size={selectedSize.toLowerCase()}
                  </div>
                )}
              </div>
            </div>

            {settings.sw_enable_product !== 1 ? (
              <div className="rounded-lg border border-dashed border-slate-200 p-4 text-center text-xs text-slate-400">
                Swatches Trang Chi Tiết Sản Phẩm đang tắt (hiển thị select mặc định).
              </div>
            ) : (
              <>
                {/* Color / Image Attribute */}
                <div className="space-y-2">
                  <div className="flex items-center justify-between text-xs">
                    <div className="font-semibold text-slate-800">
                      Màu Sắc
                      {settings.sw_show_selected_label === 1 && selectedVariantObj && (
                        <>
                          <span className="mx-1 text-slate-400">:</span>
                          <span style={{ color: settings.sw_primary_color }}>
                            {selectedVariantObj.name}
                          </span>
                        </>
                      )}
                    </div>
                    {settings.sw_tooltip_mode !== 'none' && hoveredColorId && (
                      <span className="rounded bg-slate-900 px-2 py-0.5 text-[10px] font-medium text-white">
                        Tooltip: {SAMPLE_VARIANTS.find((v) => v.id === hoveredColorId)?.name}
                      </span>
                    )}
                  </div>

                  <div
                    className="flex flex-wrap items-start"
                    style={{
                      gap: `${settings.sw_swatch_gap}px`,
                      justifyContent: settings.sw_single_align,
                    }}
                  >
                    {visibleSingleVariants.map((v) => {
                      const isSelected = selectedColorId === v.id;
                      const isDual = Boolean(v.secondaryHex);
                      const colorBg = isDual
                        ? `linear-gradient(135deg, ${v.hex} 50%, ${v.secondaryHex} 50%)`
                        : v.hex;

                      const activeBorderStyle = isSelected
                        ? {
                            borderColor: settings.sw_primary_color,
                            backgroundColor: settings.sw_active_bg_color,
                            boxShadow:
                              settings.sw_active_effect === 'border_glow'
                                ? `0 0 0 2px ${settings.sw_primary_color}40`
                                : `0 0 0 1px ${settings.sw_primary_color}`,
                          }
                        : {
                            borderColor: settings.sw_border_color,
                            backgroundColor: '#ffffff',
                          };

                      const tickEl =
                        isSelected && settings.sw_active_effect === 'tick' ? (
                          <span
                            className="pointer-events-none absolute bottom-0 right-0 flex h-3.5 w-3.5 items-end justify-end pr-[1px] text-[9px] font-bold leading-none text-white"
                            style={{
                              background: `linear-gradient(135deg, transparent 50%, ${settings.sw_primary_color} 50%)`,
                            }}
                          >
                            ✓
                          </span>
                        ) : null;

                      if (settings.sw_swatch_display_mode === 'color_only') {
                        return (
                          <button
                            key={v.id}
                            type="button"
                            onClick={() => handleSelectColor(v.id)}
                            onMouseEnter={() => setHoveredColorId(v.id)}
                            onMouseLeave={() => setHoveredColorId(null)}
                            className="relative flex items-center justify-center border p-[2px] transition-all cursor-pointer"
                            style={{
                              width: `${settings.sw_color_box_size}px`,
                              height: `${settings.sw_color_box_size}px`,
                              borderRadius: imgRadius,
                              ...activeBorderStyle,
                            }}
                            title={v.name}
                          >
                            <span
                              className="block h-full w-full"
                              style={{
                                background: colorBg,
                                borderRadius:
                                  settings.sw_image_shape === 'circle' ? '9999px' : '3px',
                              }}
                            />
                            {tickEl}
                          </button>
                        );
                      }

                      if (settings.sw_swatch_display_mode === 'pill_image') {
                        return (
                          <button
                            key={v.id}
                            type="button"
                            onClick={() => handleSelectColor(v.id)}
                            onMouseEnter={() => setHoveredColorId(v.id)}
                            onMouseLeave={() => setHoveredColorId(null)}
                            className="relative inline-flex items-center gap-1.5 overflow-hidden border px-2 py-1 text-xs font-medium text-slate-800 transition-all cursor-pointer"
                            style={{
                              borderRadius: imgRadius,
                              ...activeBorderStyle,
                            }}
                          >
                            <JerseyIllustration
                              primary={v.hex}
                              secondary={v.secondaryHex}
                              accent={v.accentHex}
                              size={24}
                            />
                            <span>{v.name}</span>
                            {tickEl}
                          </button>
                        );
                      }

                      if (settings.sw_swatch_display_mode === 'image_only') {
                        return (
                          <button
                            key={v.id}
                            type="button"
                            onClick={() => handleSelectColor(v.id)}
                            onMouseEnter={() => setHoveredColorId(v.id)}
                            onMouseLeave={() => setHoveredColorId(null)}
                            className="relative flex items-center justify-center overflow-hidden border p-1 transition-all cursor-pointer"
                            style={{
                              width: `${settings.sw_img_box_width}px`,
                              height: `${settings.sw_img_box_height}px`,
                              borderRadius: imgRadius,
                              ...activeBorderStyle,
                            }}
                            title={v.name}
                          >
                            <JerseyIllustration
                              primary={v.hex}
                              secondary={v.secondaryHex}
                              accent={v.accentHex}
                              size={Math.max(24, Math.min(settings.sw_img_box_width, settings.sw_img_box_height) - 10)}
                            />
                            {tickEl}
                          </button>
                        );
                      }

                      // Default: image_box (Shopee / Tiki style)
                      return (
                        <button
                          key={v.id}
                          type="button"
                          onClick={() => handleSelectColor(v.id)}
                          onMouseEnter={() => setHoveredColorId(v.id)}
                          onMouseLeave={() => setHoveredColorId(null)}
                          className="relative flex flex-col items-center overflow-hidden border p-1 transition-all cursor-pointer"
                          style={{
                            width: `${settings.sw_img_box_width + 10}px`,
                            borderRadius: imgRadius,
                            ...activeBorderStyle,
                          }}
                        >
                          <div
                            className="flex items-center justify-center rounded bg-slate-50"
                            style={{
                              width: `${settings.sw_img_box_width}px`,
                              height: `${settings.sw_img_box_height}px`,
                            }}
                          >
                            <JerseyIllustration
                              primary={v.hex}
                              secondary={v.secondaryHex}
                              accent={v.accentHex}
                              size={Math.max(26, Math.min(settings.sw_img_box_width, settings.sw_img_box_height) - 8)}
                            />
                          </div>
                          <span className="mt-1 max-w-full truncate text-[10.5px] font-medium text-slate-700">
                            {v.name}
                          </span>
                          {tickEl}
                        </button>
                      );
                    })}

                    {hiddenSingleCount > 0 && (
                      <button
                        type="button"
                        onClick={() => setExpandedAll(true)}
                        className="rounded-md border border-dashed border-slate-300 bg-slate-50 px-2.5 py-2 text-[11px] font-semibold text-slate-600 hover:border-slate-400 cursor-pointer"
                      >
                        +{hiddenSingleCount} mẫu khác
                      </button>
                    )}
                    {expandedAll && settings.sw_single_max_items > 0 && (
                      <button
                        type="button"
                        onClick={() => setExpandedAll(false)}
                        className="rounded-md border border-slate-200 bg-white px-2.5 py-2 text-[11px] font-medium text-slate-500 hover:bg-slate-50 cursor-pointer"
                      >
                        Thu gọn
                      </button>
                    )}
                  </div>
                </div>

                {/* Size Buttons */}
                <div className="space-y-2 border-t border-slate-100 pt-3">
                  <div className="text-xs font-semibold text-slate-800">
                    Kích Cỡ (Size)
                    {settings.sw_show_selected_label === 1 && selectedSize && (
                      <>
                        <span className="mx-1 text-slate-400">:</span>
                        <span style={{ color: settings.sw_primary_color }}>{selectedSize}</span>
                      </>
                    )}
                  </div>

                  {settings.sw_auto_convert_button === 1 ? (
                    <div
                      className="flex flex-wrap items-center"
                      style={{
                        gap: `${settings.sw_swatch_gap}px`,
                        justifyContent: settings.sw_single_align,
                      }}
                    >
                      {SAMPLE_SIZES.map((sz) => {
                        if (sz.outOfStock && settings.sw_outofstock_behavior === 'hide') {
                          return null;
                        }
                        const isSelected = selectedSize === sz.code && !sz.outOfStock;
                        const isSolid = isSelected && settings.sw_active_effect === 'solid_btn';
                        return (
                          <button
                            key={sz.code}
                            type="button"
                            disabled={sz.outOfStock}
                            onClick={() => setSelectedSize(sz.code)}
                            className={`relative inline-flex min-w-[44px] items-center justify-center overflow-hidden border px-3 font-semibold transition-all ${
                              sz.outOfStock ? 'cursor-not-allowed opacity-45' : 'cursor-pointer'
                            }`}
                            style={{
                              height: `${settings.sw_btn_height}px`,
                              fontSize: `${settings.sw_btn_font_size}px`,
                              borderRadius: btnRadius,
                              borderColor: isSelected
                                ? settings.sw_primary_color
                                : settings.sw_border_color,
                              backgroundColor: isSolid
                                ? settings.sw_primary_color
                                : isSelected
                                  ? settings.sw_active_bg_color
                                  : '#ffffff',
                              color: isSolid
                                ? '#ffffff'
                                : isSelected
                                  ? settings.sw_primary_color
                                  : '#1e293b',
                            }}
                          >
                            <span>{sz.code}</span>
                            {sz.outOfStock && settings.sw_outofstock_behavior === 'cross' && (
                              <span
                                aria-hidden="true"
                                className="pointer-events-none absolute inset-0"
                                style={{
                                  background:
                                    'linear-gradient(to top right, transparent 47%, #ef4444 48%, #ef4444 52%, transparent 53%)',
                                }}
                              />
                            )}
                            {isSelected && settings.sw_active_effect === 'tick' && (
                              <span
                                className="pointer-events-none absolute bottom-0 right-0 flex h-3 w-3 items-end justify-end pr-[1px] text-[8px] font-bold leading-none text-white"
                                style={{
                                  background: `linear-gradient(135deg, transparent 50%, ${settings.sw_primary_color} 50%)`,
                                }}
                              >
                                ✓
                              </span>
                            )}
                          </button>
                        );
                      })}
                    </div>
                  ) : (
                    <select
                      value={selectedSize}
                      onChange={(e) => setSelectedSize(e.target.value)}
                      className="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-800"
                    >
                      {SAMPLE_SIZES.filter((s) => !s.outOfStock).map((s) => (
                        <option key={s.code} value={s.code}>
                          Size {s.code}
                        </option>
                      ))}
                    </select>
                  )}
                </div>
              </>
            )}
          </div>
        ) : (
          /* Archive / Flatsome Shop Card Preview */
          <div className="mx-auto max-w-[260px] rounded-xl border border-slate-200 bg-white p-3 shadow-xs">
            <div className="relative flex aspect-square items-center justify-center rounded-lg bg-slate-50 border border-slate-100">
              <JerseyIllustration
                primary={archiveVariant.hex}
                secondary={archiveVariant.secondaryHex}
                accent={archiveVariant.accentHex}
                size={140}
              />
              <span className="absolute left-2 top-2 rounded bg-[#00779e] px-2 py-0.5 text-[10px] font-bold text-white">
                {archiveVariant.name}
              </span>
            </div>

            {settings.sw_archive_position === 'before_title' && renderArchiveSwatchRow()}

            <div className="mt-2.5 text-center">
              <div className="text-[10px] uppercase tracking-wider text-slate-400">Áo Bóng Đá</div>
              <div className="mt-0.5 text-xs font-bold text-slate-900">
                Áo Thể Thao Bulbal Retro Milano
              </div>
            </div>

            {settings.sw_archive_position === 'after_title' && renderArchiveSwatchRow()}

            <div className="mt-1.5 text-center text-sm font-extrabold text-[#ee4d2d] tabular-nums">
              {archiveVariant.price}
            </div>

            {settings.sw_archive_position === 'after_price' && renderArchiveSwatchRow()}

            <div className="mt-3 border-t border-slate-100 pt-2 text-center text-[10.5px] text-slate-400">
              {settings.sw_archive_trigger === 'hover_click'
                ? 'Rê chuột hoặc bấm ô màu để đổi ảnh trực tiếp'
                : 'Bấm vào ô màu để đổi ảnh trực tiếp'}
            </div>
          </div>
        )}
      </div>
    </div>
  );
}
