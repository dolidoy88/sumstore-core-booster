import { useState } from 'react';
import {
  Check,
  CheckCircle2,
  Copy,
  Mail,
  MessageCircle,
  Monitor,
  Phone,
  ShoppingBag,
  Smartphone,
} from 'lucide-react';
import { VIETQR_BANKS, type PluginSettings } from '../types/pluginSettings';

interface ThankYouPreviewPanelProps {
  settings: PluginSettings;
}

const SAMPLE_ORDER = {
  number: '20268',
  customer: 'Anh Minh',
  phone: '0930445102',
  email: 'sumstore01@gmail.com',
  address: 'Phường An Hội Đông, Thành phố Hồ Chí Minh',
  date: '04/12/2026 · 14:35',
  items: [
    {
      name: 'VH - Áo Đá Banh Không Logo King Kong Trắng',
      meta: 'Kích Thước: S',
      qty: 1,
      price: '155.000đ',
    },
    {
      name: 'BULBAL - Áo Thể Thao Retro Milano Màu Trắng',
      meta: 'Kích Thước: XL',
      qty: 1,
      price: '165.000đ',
    },
    {
      name: 'Áo Đội Tuyển Anh Xanh Ya Thun Mè',
      meta: 'Kích Thước: XL',
      qty: 1,
      price: '125.000đ',
    },
  ],
  subtotal: '445.000đ',
  shipping: 'Miễn phí giao hàng',
  totalAmount: 445000,
  totalFormatted: '445.000đ',
};

function interpolate(template: string, siteName: string): string {
  return template
    .replaceAll('{customer_name}', SAMPLE_ORDER.customer)
    .replaceAll('{order_number}', SAMPLE_ORDER.number)
    .replaceAll('{order_total}', SAMPLE_ORDER.totalFormatted)
    .replaceAll('{site_name}', siteName);
}

export default function ThankYouPreviewPanel({ settings }: ThankYouPreviewPanelProps) {
  const [surface, setSurface] = useState<'page' | 'email' | 'zns'>('zns');
  const [device, setDevice] = useState<'desktop' | 'mobile'>('desktop');
  const [paymentMode, setPaymentMode] = useState<'bacs' | 'cod'>('bacs');
  const [copiedKey, setCopiedKey] = useState<string | null>(null);

  const primary = settings.ty_primary_color || '#00779e';
  const accent = settings.ty_accent_color || '#f26522';
  const siteName = settings.ty_email_sender_name || 'SumStore.vn';
  const hotline = settings.ty_hotline || '0916916.913';

  const znsTemplateBlueprint = [
    `[MẪU ZNS GỬI ZALO CLOUD DUYỆT - LOẠI: XÁC NHẬN ĐƠN HÀNG]`,
    `Tiêu đề: Cảm ơn quý khách đã đặt hàng tại ${siteName}`,
    `Đoạn mở đầu: Cảm ơn <customer_name> đã tin tưởng mua sắm tại ${siteName}! Đơn hàng của bạn đã được tiếp nhận và sẽ sớm được xác nhận giao nhanh:`,
    `Bảng thông tin:`,
    `- Mã đơn hàng: <order_code>`,
    `- Ngày đặt: <order_date>`,
    `- Tổng thanh toán: <order_total>`,
    `- Thanh toán: <payment_method>`,
    `Nút CTA 1: Liên hệ Zalo hỗ trợ (Mở chat OA)`,
    `Nút CTA 2: Gọi Hotline (${hotline})`,
  ].join('\n');

  const resolvedZnsPairs = (() => {
    const vars: Record<string, string> = {
      '{customer_name}': SAMPLE_ORDER.customer,
      '{order_number}': SAMPLE_ORDER.number,
      '{order_date}': SAMPLE_ORDER.date.replace(' · ', ' '),
      '{order_total}': SAMPLE_ORDER.totalFormatted,
      '{order_total_number}': String(SAMPLE_ORDER.totalAmount),
      '{payment_method}':
        paymentMode === 'bacs' ? 'Chuyển khoản ngân hàng' : 'Thanh toán khi nhận (COD)',
      '{phone}': SAMPLE_ORDER.phone,
      '{site_name}': siteName,
      '{order_status}': 'Đã tiếp nhận',
      '{items_summary}': 'VH King Kong x1, BULBAL Retro x1, Áo Tuyển Anh x1',
    };
    const labelMap: Record<string, string> = {
      customer_name: 'Khách hàng',
      order_code: 'Mã đơn hàng',
      order_date: 'Ngày đặt',
      order_total: 'Tổng thanh toán',
      payment_method: 'Thanh toán',
      phone: 'Số điện thoại',
      order_status: 'Trạng thái',
    };
    return (settings.zns_param_map || '')
      .split(/\r?\n/)
      .map((line) => line.trim())
      .filter((line) => line.includes('='))
      .map((line) => {
        const idx = line.indexOf('=');
        const key = line.slice(0, idx).trim();
        let val = line.slice(idx + 1).trim();
        for (const [k, v] of Object.entries(vars)) {
          val = val.replaceAll(k, v);
        }
        return { key, label: labelMap[key] || key, value: val };
      });
  })();
  const memo = `${(settings.ty_bank_memo_prefix || 'SUMSTORE').trim()} ${SAMPLE_ORDER.number}`;
  const bankLabel =
    VIETQR_BANKS.find((b) => b.code === settings.ty_bank_id)?.label || settings.ty_bank_id;

  const showQr =
    settings.ty_bank_qr_enabled === 1 &&
    paymentMode === 'bacs' &&
    settings.ty_bank_account.trim().length > 0;

  const qrUrl = showQr
    ? `https://img.vietqr.io/image/${encodeURIComponent(settings.ty_bank_id)}-${encodeURIComponent(
        settings.ty_bank_account.replace(/\s+/g, ''),
      )}-compact2.png?amount=${SAMPLE_ORDER.totalAmount}&addInfo=${encodeURIComponent(
        memo,
      )}&accountName=${encodeURIComponent(settings.ty_bank_holder || '')}`
    : '';

  const handleCopy = async (key: string, text: string) => {
    try {
      await navigator.clipboard.writeText(text);
    } catch {
      const ta = document.createElement('textarea');
      ta.value = text;
      document.body.appendChild(ta);
      ta.select();
      document.execCommand('copy');
      document.body.removeChild(ta);
    }
    setCopiedKey(key);
    setTimeout(() => setCopiedKey(null), 1800);
  };

  return (
    <div className="rounded-xl border border-slate-200 bg-white overflow-hidden lg:sticky lg:top-6">
      {/* Preview Toolbar */}
      <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-4 py-3">
        <div className="flex items-center gap-1 rounded-lg bg-slate-200/75 p-0.5">
          <button
            type="button"
            onClick={() => setSurface('page')}
            className={`inline-flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-xs font-semibold cursor-pointer transition-colors ${
              surface === 'page' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
            }`}
          >
            <ShoppingBag className="h-3.5 w-3.5" />
            Trang Thank You
          </button>
          <button
            type="button"
            onClick={() => setSurface('email')}
            className={`inline-flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-xs font-semibold cursor-pointer transition-colors ${
              surface === 'email' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
            }`}
          >
            <Mail className="h-3.5 w-3.5" />
            Email HTML
          </button>
          <button
            type="button"
            onClick={() => setSurface('zns')}
            className={`inline-flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-xs font-semibold cursor-pointer transition-colors ${
              surface === 'zns' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
            }`}
          >
            <MessageCircle className="h-3.5 w-3.5" />
            Zalo ZNS
          </button>
        </div>

        <div className="flex items-center gap-2">
          {surface === 'page' && (
            <div className="flex items-center gap-1 rounded-lg bg-slate-200/75 p-0.5">
              <button
                type="button"
                onClick={() => setPaymentMode('bacs')}
                className={`rounded-md px-2 py-1 text-[11px] font-semibold cursor-pointer ${
                  paymentMode === 'bacs' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
                }`}
              >
                VietQR
              </button>
              <button
                type="button"
                onClick={() => setPaymentMode('cod')}
                className={`rounded-md px-2 py-1 text-[11px] font-semibold cursor-pointer ${
                  paymentMode === 'cod' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
                }`}
              >
                COD
              </button>
            </div>
          )}

          <div className="flex items-center gap-1 rounded-lg bg-slate-200/75 p-0.5">
            <button
              type="button"
              onClick={() => setDevice('desktop')}
              aria-label="Xem màn hình máy tính"
              className={`rounded-md p-1.5 cursor-pointer ${
                device === 'desktop' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
              }`}
            >
              <Monitor className="h-3.5 w-3.5" />
            </button>
            <button
              type="button"
              onClick={() => setDevice('mobile')}
              aria-label="Xem màn hình điện thoại"
              className={`rounded-md p-1.5 cursor-pointer ${
                device === 'mobile' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
              }`}
            >
              <Smartphone className="h-3.5 w-3.5" />
            </button>
          </div>
        </div>
      </div>

      {/* Preview Viewport */}
      <div className="max-h-[78vh] overflow-y-auto bg-slate-100 p-4">
        <div
          className="mx-auto transition-all"
          style={{ maxWidth: device === 'mobile' ? '360px' : '100%' }}
        >
          {surface === 'page' && (
            <div className="space-y-3.5">
              {/* Hero Card */}
              <div className="rounded-xl border border-slate-200 bg-white p-5 text-center shadow-xs">
                <div
                  className="mx-auto flex h-12 w-12 items-center justify-center rounded-full"
                  style={{ backgroundColor: `${primary}1A`, color: primary }}
                >
                  <CheckCircle2 className="h-7 w-7" />
                </div>
                <div className="mt-2.5 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                  Đơn hàng #{SAMPLE_ORDER.number} · {SAMPLE_ORDER.date}
                </div>
                <h3 className="mt-1.5 text-base font-bold leading-snug text-slate-900">
                  {interpolate(settings.ty_heading || 'Cảm ơn bạn đã đặt hàng!', siteName)}
                </h3>
                <p className="mt-1.5 text-xs leading-relaxed text-slate-600">
                  {interpolate(settings.ty_subheading || '', siteName)}
                </p>

                {/* 4-Step Order Stepper */}
                {settings.ty_show_stepper === 1 && (
                  <div className="mt-4 grid grid-cols-4 gap-1 border-t border-slate-100 pt-4 text-[10px]">
                    {[
                      { step: '1', label: 'Đặt hàng', state: 'done' },
                      { step: '2', label: 'Xác nhận', state: 'active' },
                      { step: '3', label: 'Đóng gói', state: 'idle' },
                      { step: '4', label: 'Giao hàng', state: 'idle' },
                    ].map((st) => (
                      <div key={st.step} className="flex flex-col items-center gap-1">
                        <div
                          className="flex h-6 w-6 items-center justify-center rounded-full text-[11px] font-bold"
                          style={
                            st.state === 'done'
                              ? { backgroundColor: primary, color: '#fff' }
                              : st.state === 'active'
                                ? {
                                    border: `2px solid ${primary}`,
                                    color: primary,
                                    backgroundColor: '#fff',
                                  }
                                : { backgroundColor: '#e2e8f0', color: '#64748b' }
                          }
                        >
                          {st.state === 'done' ? '✓' : st.step}
                        </div>
                        <span
                          className={
                            st.state === 'idle'
                              ? 'text-slate-400 font-medium'
                              : 'text-slate-800 font-semibold'
                          }
                        >
                          {st.label}
                        </span>
                      </div>
                    ))}
                  </div>
                )}

                {/* Meta strip */}
                <div className="mt-4 grid grid-cols-2 gap-2 rounded-lg bg-slate-50 p-2.5 text-left text-[11px]">
                  <div>
                    <div className="text-slate-400">Thanh toán</div>
                    <div className="font-semibold text-slate-800">
                      {paymentMode === 'bacs' ? 'Chuyển khoản ngân hàng' : 'Thanh toán khi nhận (COD)'}
                    </div>
                  </div>
                  <div className="text-right">
                    <div className="text-slate-400">Tổng thanh toán</div>
                    <div className="font-bold tabular-nums" style={{ color: accent }}>
                      {SAMPLE_ORDER.totalFormatted}
                    </div>
                  </div>
                </div>
              </div>

              {/* VietQR Bank Transfer Card */}
              {showQr && (
                <div
                  className="rounded-xl border bg-white p-4 shadow-xs"
                  style={{ borderColor: `${primary}55` }}
                >
                  <div className="flex items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
                    <div className="text-xs font-bold" style={{ color: primary }}>
                      Quét mã VietQR để thanh toán nhanh
                    </div>
                    <span className="font-mono text-[10px] font-semibold text-slate-500">
                      {settings.ty_bank_id}
                    </span>
                  </div>

                  <div
                    className={`mt-3 grid gap-3 items-center ${
                      device === 'mobile' ? 'grid-cols-1' : 'grid-cols-[120px_1fr]'
                    }`}
                  >
                    <div className="mx-auto flex h-28 w-28 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-white p-1">
                      <img
                        src={qrUrl}
                        alt="VietQR Preview"
                        className="h-full w-full object-contain"
                      />
                    </div>
                    <div className="space-y-1.5 text-[11px]">
                      <div className="flex items-center justify-between gap-2">
                        <span className="text-slate-500">Ngân hàng:</span>
                        <span className="font-semibold text-slate-800">{bankLabel}</span>
                      </div>
                      <div className="flex items-center justify-between gap-2">
                        <span className="text-slate-500">Chủ TK:</span>
                        <span className="font-semibold text-slate-800">
                          {settings.ty_bank_holder || 'SUMSTORE'}
                        </span>
                      </div>
                      <div className="flex items-center justify-between gap-2">
                        <span className="text-slate-500">Số TK:</span>
                        <button
                          type="button"
                          onClick={() => handleCopy('acc', settings.ty_bank_account)}
                          className="inline-flex items-center gap-1 font-mono font-bold text-slate-900 cursor-pointer hover:underline"
                        >
                          {settings.ty_bank_account}
                          {copiedKey === 'acc' ? (
                            <Check className="h-3 w-3 text-emerald-600" />
                          ) : (
                            <Copy className="h-3 w-3 text-slate-400" />
                          )}
                        </button>
                      </div>
                      <div className="flex items-center justify-between gap-2">
                        <span className="text-slate-500">Nội dung:</span>
                        <button
                          type="button"
                          onClick={() => handleCopy('memo', memo)}
                          className="inline-flex items-center gap-1 rounded bg-amber-50 px-1.5 py-0.5 font-mono font-bold text-amber-900 cursor-pointer"
                        >
                          {memo}
                          {copiedKey === 'memo' ? (
                            <Check className="h-3 w-3 text-emerald-600" />
                          ) : (
                            <Copy className="h-3 w-3 text-amber-600" />
                          )}
                        </button>
                      </div>
                    </div>
                  </div>
                </div>
              )}

              {/* Order Items Summary */}
              <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                <div className="text-xs font-bold text-slate-900 border-b border-slate-100 pb-2">
                  Chi tiết đơn hàng của bạn
                </div>
                <div className="divide-y divide-slate-100 text-xs">
                  {SAMPLE_ORDER.items.map((item) => (
                    <div key={item.name} className="flex items-start justify-between gap-3 py-2.5">
                      <div className="min-w-0">
                        <div className="font-medium text-slate-800 leading-snug">
                          {item.name} <span className="text-slate-400">× {item.qty}</span>
                        </div>
                        <div className="mt-0.5 text-[11px] text-slate-500">{item.meta}</div>
                      </div>
                      <div className="shrink-0 font-semibold tabular-nums" style={{ color: accent }}>
                        {item.price}
                      </div>
                    </div>
                  ))}
                </div>
                <div className="mt-2 flex items-center justify-between border-t border-slate-200 pt-2.5 text-xs">
                  <span className="font-bold text-slate-900">Tổng cộng</span>
                  <span className="text-sm font-extrabold tabular-nums" style={{ color: accent }}>
                    {SAMPLE_ORDER.totalFormatted}
                  </span>
                </div>
              </div>

              {/* Next-order Coupon Card */}
              {settings.ty_coupon_enabled === 1 && settings.ty_coupon_code.trim() !== '' && (
                <div
                  className="rounded-xl border border-dashed p-3.5 flex items-center justify-between gap-3"
                  style={{
                    borderColor: accent,
                    backgroundColor: `${accent}0D`,
                  }}
                >
                  <div className="min-w-0">
                    <div className="text-[11px] font-bold uppercase tracking-wide" style={{ color: accent }}>
                      Quà tri ân đơn tiếp theo
                    </div>
                    <div className="mt-0.5 text-xs text-slate-700 leading-snug">
                      {settings.ty_coupon_desc}
                    </div>
                  </div>
                  <button
                    type="button"
                    onClick={() => handleCopy('coupon', settings.ty_coupon_code)}
                    className="shrink-0 inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 font-mono text-xs font-bold text-white cursor-pointer"
                    style={{ backgroundColor: accent }}
                  >
                    {settings.ty_coupon_code}
                    {copiedKey === 'coupon' ? (
                      <Check className="h-3.5 w-3.5" />
                    ) : (
                      <Copy className="h-3.5 w-3.5" />
                    )}
                  </button>
                </div>
              )}

              {/* Support & Continue CTAs */}
              <div className="flex flex-wrap items-center gap-2">
                {settings.ty_zalo_url.trim() !== '' && (
                  <a
                    href="#zalo-preview"
                    onClick={(e) => e.preventDefault()}
                    className="flex-1 inline-flex items-center justify-center gap-1.5 rounded-lg px-3 py-2.5 text-xs font-bold text-white whitespace-nowrap"
                    style={{ backgroundColor: primary }}
                  >
                    <MessageCircle className="h-3.5 w-3.5" />
                    Chat Zalo xác nhận
                  </a>
                )}
                {settings.ty_hotline.trim() !== '' && (
                  <a
                    href="#hotline-preview"
                    onClick={(e) => e.preventDefault()}
                    className="flex-1 inline-flex items-center justify-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-xs font-bold text-slate-800 whitespace-nowrap"
                  >
                    <Phone className="h-3.5 w-3.5" />
                    {settings.ty_hotline}
                  </a>
                )}
              </div>
              <button
                type="button"
                className="w-full rounded-lg border border-slate-200 bg-white py-2 text-xs font-semibold text-slate-600"
              >
                {settings.ty_shop_btn_text || 'Tiếp tục mua sắm'}
              </button>
            </div>
          )}

          {surface === 'email' && (
            /* EMAIL PREVIEW SURFACE */
            <div className="rounded-xl border border-slate-200 bg-white overflow-hidden shadow-xs">
              {/* Inbox Header Meta */}
              <div className="border-b border-slate-200 bg-slate-50 px-4 py-3 text-[11px] space-y-1">
                <div className="font-bold text-slate-900 text-xs">
                  {interpolate(
                    settings.ty_email_subject || 'Cảm ơn bạn đã đặt hàng #{order_number}',
                    siteName,
                  )}
                </div>
                <div className="text-slate-500">
                  Từ: <span className="font-semibold text-slate-700">{siteName}</span>{' '}
                  {settings.ty_email_reply_to ? `<${settings.ty_email_reply_to}>` : ''}
                </div>
                <div className="text-slate-500">Đến: {SAMPLE_ORDER.email}</div>
              </div>

              {/* Branded HTML Email Body */}
              <div className="bg-slate-100 p-3.5">
                <div className="mx-auto max-w-[540px] overflow-hidden rounded-lg border border-slate-200 bg-white">
                  {/* Email Top Banner */}
                  <div className="px-5 py-5 text-center text-white" style={{ backgroundColor: primary }}>
                    {settings.ty_email_logo_url.trim() ? (
                      <img
                        src={settings.ty_email_logo_url}
                        alt={siteName}
                        className="mx-auto mb-2 max-h-9 object-contain"
                      />
                    ) : (
                      <div className="text-base font-extrabold tracking-tight">{siteName}</div>
                    )}
                    <div className="mt-1 text-xs opacity-90">
                      Xác nhận đặt hàng thành công · #{SAMPLE_ORDER.number}
                    </div>
                  </div>

                  <div className="p-5 space-y-4 text-xs text-slate-700 leading-relaxed">
                    <p>{interpolate(settings.ty_email_greeting || '', siteName)}</p>

                    {/* Compact items table */}
                    <div className="rounded-lg border border-slate-200 overflow-hidden">
                      <div className="bg-slate-50 px-3 py-2 text-[11px] font-bold text-slate-700">
                        Sản phẩm đã đặt
                      </div>
                      <div className="divide-y divide-slate-100 px-3">
                        {SAMPLE_ORDER.items.map((item) => (
                          <div key={item.name} className="flex justify-between gap-2 py-2 text-[11px]">
                            <span>
                              {item.name} × {item.qty}
                            </span>
                            <span className="font-semibold shrink-0 tabular-nums">{item.price}</span>
                          </div>
                        ))}
                      </div>
                      <div className="flex justify-between bg-slate-50 px-3 py-2 font-bold text-slate-900">
                        <span>Tổng thanh toán</span>
                        <span className="tabular-nums" style={{ color: accent }}>
                          {SAMPLE_ORDER.totalFormatted}
                        </span>
                      </div>
                    </div>

                    {/* Coupon in Email */}
                    {settings.ty_coupon_enabled === 1 && settings.ty_coupon_code.trim() !== '' && (
                      <div
                        className="rounded-lg border border-dashed p-3 text-center"
                        style={{ borderColor: accent, backgroundColor: `${accent}0D` }}
                      >
                        <div className="text-[11px] text-slate-600">{settings.ty_coupon_desc}</div>
                        <div
                          className="mt-1 inline-block rounded px-3 py-1 font-mono text-xs font-extrabold tracking-wider text-white"
                          style={{ backgroundColor: accent }}
                        >
                          {settings.ty_coupon_code}
                        </div>
                      </div>
                    )}

                    {/* Zalo & Hotline CTA in Email */}
                    <div className="flex flex-wrap justify-center gap-2 pt-1">
                      {settings.ty_zalo_url.trim() !== '' && (
                        <span
                          className="inline-block rounded-md px-3.5 py-2 text-[11px] font-bold text-white"
                          style={{ backgroundColor: primary }}
                        >
                          Chat Zalo hỗ trợ nhanh
                        </span>
                      )}
                      {settings.ty_hotline.trim() !== '' && (
                        <span className="inline-block rounded-md border border-slate-300 px-3.5 py-2 text-[11px] font-bold text-slate-700">
                          Hotline: {settings.ty_hotline}
                        </span>
                      )}
                    </div>

                    {settings.ty_email_footer_note.trim() !== '' && (
                      <p className="border-t border-slate-100 pt-3 text-[11px] text-slate-500 text-center">
                        {settings.ty_email_footer_note}
                      </p>
                    )}
                  </div>
                </div>
              </div>
            </div>
          )}

          {surface === 'zns' && (
            /* ZALO OA ZNS MESSAGE PREVIEW */
            <div className="space-y-3.5">
              <div className="mx-auto max-w-[360px] rounded-2xl border border-slate-200 bg-[#e2e8f0] overflow-hidden shadow-xs">
                {/* Zalo App Header */}
                <div className="flex items-center justify-between bg-[#0068ff] px-4 py-3 text-white">
                  <div className="flex items-center gap-2.5 min-w-0">
                    <div
                      className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-extrabold text-white border border-white/40"
                      style={{ backgroundColor: primary }}
                    >
                      SS
                    </div>
                    <div className="min-w-0">
                      <div className="flex items-center gap-1 text-xs font-bold truncate">
                        <span>{siteName}</span>
                        <span
                          title="OA đã xác thực tích vàng"
                          className="inline-flex h-3.5 w-3.5 items-center justify-center rounded-full bg-amber-400 text-[9px] font-black text-slate-900"
                        >
                          ✓
                        </span>
                      </div>
                      <div className="text-[10px] opacity-85">Official Account · Zalo ZNS</div>
                    </div>
                  </div>
                  <span className="font-mono text-[10px] opacity-85">
                    {settings.zns_sandbox_mode === 1 ? 'SANDBOX' : 'LIVE'}
                  </span>
                </div>

                {/* Zalo Chat Canvas */}
                <div className="p-3.5">
                  <div className="mb-2 text-center text-[10px] font-medium text-slate-500">
                    Tự động gửi tới {SAMPLE_ORDER.phone} (84930445102)
                  </div>

                  {/* ZNS Card Bubble */}
                  <div className="rounded-xl border border-slate-200 bg-white overflow-hidden shadow-xs">
                    {/* Brand Banner */}
                    <div
                      className="px-4 py-3 text-white flex items-center justify-between"
                      style={{ backgroundColor: primary }}
                    >
                      <span className="text-xs font-extrabold tracking-tight">{siteName}</span>
                      <span className="text-[10px] font-semibold opacity-90">Xác nhận đơn hàng</span>
                    </div>

                    <div className="p-4 space-y-3 text-xs">
                      <div className="font-bold text-slate-900 text-[13px] leading-snug">
                        Cảm ơn quý khách đã đặt hàng tại {siteName}
                      </div>
                      <p className="text-[11.5px] leading-relaxed text-slate-600">
                        Cảm ơn <strong className="text-slate-900">{SAMPLE_ORDER.customer}</strong> đã
                        tin tưởng mua sắm tại {siteName}! Đơn hàng của bạn đã được tiếp nhận và sẽ
                        sớm được xác nhận giao nhanh:
                      </p>

                      {/* Dynamic ZNS Parameter Table */}
                      <div className="rounded-lg bg-slate-50 border border-slate-100 divide-y divide-slate-200/70 px-3 py-1">
                        {resolvedZnsPairs
                          .filter((p) => p.key !== 'customer_name')
                          .map((pair) => (
                            <div
                              key={pair.key}
                              className="flex items-center justify-between gap-2 py-2 text-[11.5px]"
                            >
                              <span className="text-slate-500">{pair.label}</span>
                              <span
                                className="font-semibold text-right tabular-nums"
                                style={{
                                  color: pair.key === 'order_total' ? accent : '#0f172a',
                                }}
                              >
                                {pair.value}
                              </span>
                            </div>
                          ))}
                      </div>

                      {/* ZNS Action Buttons */}
                      <div className="space-y-1.5 pt-1">
                        <div className="w-full rounded-lg bg-[#e5f0ff] py-2 text-center text-[11.5px] font-bold text-[#0068ff]">
                          Liên hệ Zalo hỗ trợ đơn hàng
                        </div>
                        <div className="w-full rounded-lg border border-slate-200 py-2 text-center text-[11.5px] font-semibold text-slate-700">
                          Gọi Hotline: {hotline}
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              {/* 1-click Copy Blueprint for Zalo Cloud Submission */}
              <div className="rounded-xl border border-slate-200 bg-white p-3.5 text-xs space-y-2">
                <div className="flex items-center justify-between gap-2">
                  <span className="font-bold text-slate-900">
                    Bộ mẫu ZNS dựng sẵn để nộp Zalo duyệt
                  </span>
                  <button
                    type="button"
                    onClick={() => handleCopy('zns-tpl', znsTemplateBlueprint)}
                    className="inline-flex items-center gap-1 rounded-md bg-blue-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-blue-700 cursor-pointer shrink-0"
                  >
                    {copiedKey === 'zns-tpl' ? (
                      <Check className="h-3 w-3" />
                    ) : (
                      <Copy className="h-3 w-3" />
                    )}
                    {copiedKey === 'zns-tpl' ? 'Đã chép mẫu' : 'Sao chép mẫu'}
                  </button>
                </div>
                <p className="text-[11px] leading-relaxed text-slate-600">
                  Mở <code className="font-mono text-slate-800">account.zalo.cloud</code> → Tạo mẫu
                  ZNS loại <strong>Xác nhận đơn hàng</strong>, dán nội dung vừa copy (5 biến:{' '}
                  <code className="font-mono text-slate-800">customer_name</code>,{' '}
                  <code className="font-mono text-slate-800">order_code</code>,{' '}
                  <code className="font-mono text-slate-800">order_date</code>,{' '}
                  <code className="font-mono text-slate-800">order_total</code>,{' '}
                  <code className="font-mono text-slate-800">payment_method</code>), chờ Zalo duyệt
                  rồi dán <strong>Template ID</strong> vào cột bên trái.
                </p>
              </div>
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
