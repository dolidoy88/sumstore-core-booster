import { Check, Copy, Download, FileArchive, FileCode2, ShieldCheck } from 'lucide-react';

interface OverviewPackageViewProps {
  phpSource: string;
  copied: boolean;
  isZipping: boolean;
  onDownloadZip: () => void;
  onDownloadPhp: () => void;
  onCopySource: () => void;
  onNavigate: (view: 'overview' | 'simulator' | 'toc-tester' | 'source') => void;
}

const MODULES = [
  {
    tab: 'Hub Tổng quan',
    name: 'Tổng quan & Add-on Hook',
    replaces: 'Menu gốc SumStore Core (Vị trí 55 ngay trên WooCommerce)',
    highlights:
      'Bật/tắt nhanh toàn bộ tính năng trên 1 bảng điều khiển trung tâm; tích hợp action sumstore_core_register_submenus để sau này gắn thêm plugin phụ trực tiếp vào menu con giống WPClever.',
  },
  {
    tab: 'Mục 1',
    name: 'Hệ thống & Hiệu năng',
    replaces: 'Classic Editor, Disable Cart Fragments, Duplicate Page',
    highlights:
      'Tắt Gutenberg theo Post Type (giữ 100% Flatsome UX Builder), tắt Block Widgets, gỡ CSS Gutenberg ngoài frontend, Smart Cart Fragments tương thích LiteSpeed Cache, Nhân đôi 1-Click giữ nguyên [ux_html] & post meta.',
  },
  {
    tab: 'Mục 2',
    name: 'Mục lục Bài viết Pro',
    replaces: 'Easy Table of Contents',
    highlights:
      'Tương thích ngược [ez-toc] & _ez-toc-disabled, Metabox từng bài, Anchor ID tiếng Việt không dấu (đ -> d, chống trùng -2/-3), bảo vệ <script>/<style>, 5 Preset + 5 Color Picker, Đóng/Mở riêng PC/Mobile và bù Sticky Header Flatsome.',
  },
  {
    tab: 'Mục 3',
    name: 'Tìm kiếm SKU & Ẩn danh mục',
    replaces: 'WP Extended Search, Hide Categories',
    highlights:
      'Tìm SKU biến thể trả về đúng sản phẩm cha, hỗ trợ Flatsome AJAX Live Search qua $wpdb->prepare tối ưu index; ẩn danh mục & ID sản phẩm lẻ theo từng phạm vi mà link trực tiếp / Google Shopping không 404.',
  },
  {
    tab: 'Mục 4',
    name: 'Biến thể Swatches Pro',
    replaces: 'SumStore Light Swatches Pro v3.4 (Giữ nguyên 100% code gốc)',
    highlights:
      'Gộp nguyên bản 100% mã nguồn, CSS, JS, cấu hình ss_swatches_pro_settings và ảnh _ss_product_color_images của SumStore Light Swatches Pro v3.4 (không sửa đổi logic), chỉ gắn menu vào dưới SumStore Core -> Biến thể Swatches Pro.',
  },
  {
    tab: 'Mục 5',
    name: 'Thanh toán Việt Nam Siêu Nhẹ & Decor Checkout Pro',
    replaces: 'Vietnam Checkout for WooCommerce (Free + PRO) + Checkout Customizer',
    highlights:
      '0KB JS/CSS/SQL ngoài trang Thanh toán; 63 Tỉnh/Quận/Xã lưu file JSON tĩnh + cache trình duyệt 30 ngày (0ms đổi cấp, không gọi admin-ajax); gộp Họ tên, SĐT người nhận HPOS, Phí Ship theo Tỉnh/Quận & Miễn phí ship, VNĐ, PayPal và Decor giao diện thanh toán 2 cột hiện đại.',
  },
  {
    tab: 'Mục 6',
    name: 'Trang Cảm Ơn, Email & Zalo ZNS',
    replaces: 'Custom Thank You, Email Customizer, VietQR, Zalo ZNS',
    highlights:
      'Trang Thank You đồng bộ SUMSTORE.VN (#00779E / #F26522), VietQR tự động điền tiền & mã đơn, Email Cảm Ơn HTML và tự động gửi tin nhắn Zalo OA (ZNS) thẳng tới SĐT khách khi đặt hàng xong (OAuth v4 tự xoay vòng Refresh Token, Sandbox 0đ, chống gửi trùng HPOS).',
  },
  {
    tab: 'Mục 7',
    name: 'Chèn mã Header / Body / Footer',
    replaces: 'WPCode Lite',
    highlights:
      'Bật/tắt độc lập wp_head, wp_body_open, wp_footer; tùy chọn loại trừ Quản trị viên đang đăng nhập khỏi Tracking; giới hạn quyền manage_options không bị WordPress lọc mất thẻ <script>.',
  },
  {
    tab: 'Mục 8',
    name: 'GitHub Auto-Updater & Sao lưu JSON',
    replaces: 'GitHub Updater + Công cụ Backup cấu hình',
    highlights:
      'Tự động kiểm tra GitHub Releases mỗi 12 giờ (hỗ trợ cả Public & Private Repo qua Token), cập nhật 1-Click ngay trong WP-Admin tự sửa tên thư mục plugin; kèm xuất/nhập JSON cấu hình 1 dòng wp_options.',
  },
];

export default function OverviewPackageView({
  phpSource,
  copied,
  isZipping,
  onDownloadZip,
  onDownloadPhp,
  onCopySource,
  onNavigate,
}: OverviewPackageViewProps) {
  const lineCount = phpSource.split('\n').length;
  const byteSize = new TextEncoder().encode(phpSource).length;
  const kbSize = (byteSize / 1024).toFixed(1);

  return (
    <div className="space-y-8">
      {/* Hero download banner */}
      <section className="rounded-xl border border-slate-200 bg-white p-6 md:p-8">
        <div className="flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
          <div className="max-w-2xl space-y-3">
            <div className="flex flex-wrap items-center gap-2 text-xs font-medium text-slate-500">
              <span>Phiên bản v1.5.1</span>
              <span aria-hidden="true">·</span>
              <span>Menu gốc + 9 Submenu</span>
              <span aria-hidden="true">·</span>
              <span>Thanh toán VN &amp; Decor Pro</span>
              <span aria-hidden="true">·</span>
              <span>WooCommerce 11+ HPOS</span>
            </div>
            <h1 className="text-2xl font-bold tracking-tight text-slate-900 md:text-3xl [text-wrap:balance]">
              SumStore Core Booster v1.5.1 — All-in-One + Thanh toán VN &amp; Decor Pro
            </h1>
            <p className="text-sm leading-relaxed text-slate-600 md:text-[15px]">
              Gộp <strong className="text-slate-800">nguyên bản 100%</strong> plugin <strong className="text-slate-800">SumStore Light Swatches Pro v3.4</strong> vào Menu tổng <strong className="text-slate-800">SumStore Core</strong> (không sửa đổi CSS/JS/logic gốc, giữ nguyên ảnh &amp; cấu hình cũ), gói gọn trong 1 file{' '}
              <code className="font-mono text-xs text-slate-800">sumstore-core-booster.php</code> duy nhất.
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-3 shrink-0">
            <button
              type="button"
              onClick={onDownloadZip}
              disabled={isZipping}
              className="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-5 py-3 text-sm font-semibold text-white transition-colors hover:bg-blue-700 disabled:opacity-60 whitespace-nowrap shrink-0 cursor-pointer"
            >
              <FileArchive className="h-4 w-4" />
              {isZipping ? 'Đang đóng gói .ZIP...' : 'Tải file .ZIP cài WordPress'}
            </button>
            <button
              type="button"
              onClick={onDownloadPhp}
              className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-3 text-sm font-semibold text-slate-800 transition-colors hover:bg-slate-50 whitespace-nowrap shrink-0 cursor-pointer"
            >
              <Download className="h-4 w-4" />
              Tải file .PHP
            </button>
            <button
              type="button"
              onClick={onCopySource}
              className="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-100 whitespace-nowrap shrink-0 cursor-pointer"
            >
              {copied ? <Check className="h-4 w-4 text-emerald-600" /> : <Copy className="h-4 w-4" />}
              {copied ? 'Đã sao chép mã' : 'Sao chép mã PHP'}
            </button>
          </div>
        </div>

        {/* Metrics row */}
        <div className="mt-8 grid grid-cols-2 gap-6 border-t border-slate-200 pt-6 md:grid-cols-4">
          <div>
            <div className="text-xs font-medium text-slate-500">Kích thước tệp PHP</div>
            <div className="mt-1 font-mono text-xl font-semibold text-slate-900 tabular-nums">
              {kbSize} KB
            </div>
            <div className="mt-0.5 text-xs text-slate-500 tabular-nums">{lineCount.toLocaleString('vi-VN')} dòng mã thuần</div>
          </div>
          <div>
            <div className="text-xs font-medium text-slate-500">Cơ sở dữ liệu</div>
            <div className="mt-1 font-mono text-xl font-semibold text-slate-900 tabular-nums">
              1 row
            </div>
            <div className="mt-0.5 text-xs text-slate-500">Autoload 0 truy vấn SQL thừa</div>
          </div>
          <div>
            <div className="text-xs font-medium text-slate-500">Cập nhật phiên bản mới</div>
            <div className="mt-1 font-mono text-xl font-semibold text-slate-900">
              GitHub 1-Click
            </div>
            <div className="mt-0.5 text-xs text-slate-500">Hỗ trợ Public &amp; Private Repo</div>
          </div>
          <div>
            <div className="text-xs font-medium text-slate-500">Zalo OA ZNS</div>
            <div className="mt-1 font-mono text-xl font-semibold text-slate-900">
              OAuth v4
            </div>
            <div className="mt-0.5 text-xs text-slate-500">Tự xoay vòng Refresh Token</div>
          </div>
        </div>
      </section>

      {/* 3-step install & GitHub release guide */}
      <section className="rounded-xl border border-slate-200 bg-white p-6">
        <div className="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 pb-4">
          <div>
            <h2 className="text-base font-semibold text-slate-900">Cài đặt lần đầu, kết nối Zalo ZNS &amp; nâng cấp qua GitHub</h2>
            <p className="mt-0.5 text-sm text-slate-500">
              Cài file <code className="font-mono text-xs text-slate-700">sumstore-core-booster.zip</code> một lần duy nhất, các lần sau chỉ cần tạo GitHub Release để bấm Cập nhật trong WP-Admin.
            </p>
          </div>
          <div className="flex items-center gap-3">
            <button
              type="button"
              onClick={() => onNavigate('simulator')}
              className="text-sm font-semibold text-blue-600 hover:text-blue-700 whitespace-nowrap cursor-pointer"
            >
              Xem trước Trang Cảm Ơn, Email &amp; Zalo ZNS →
            </button>
          </div>
        </div>

        <div className="mt-5 grid gap-6 md:grid-cols-3">
          <div className="space-y-1.5">
            <div className="text-xs font-semibold text-blue-600 tabular-nums">01. Cài file .ZIP lên web</div>
            <h3 className="text-sm font-semibold text-slate-900">Plugin → Cài mới → Tải plugin lên</h3>
            <p className="text-sm leading-relaxed text-slate-600">
              Tải <code className="font-mono text-xs">sumstore-core-booster.zip</code> ở trên rồi upload vào WordPress (chọn <strong>Thay thế bằng bản tải lên</strong> nếu đang có bản cũ) và kích hoạt.
            </p>
          </div>
          <div className="space-y-1.5">
            <div className="text-xs font-semibold text-blue-600 tabular-nums">02. Quản lý qua Menu SumStore Core</div>
            <h3 className="text-sm font-semibold text-slate-900">Thanh trái WP-Admin → SumStore Core</h3>
            <p className="text-sm leading-relaxed text-slate-600">
              Bật/tắt nhanh mọi tính năng ở <strong>Tổng quan (Hub)</strong> hoặc chọn trực tiếp từng mục con (Hệ thống, Mục lục, SKU, Biến thể Swatches Pro, Thank You &amp; Zalo ZNS, Chèn mã, GitHub Update) ở menu xổ xuống.
            </p>
          </div>
          <div className="space-y-1.5">
            <div className="text-xs font-semibold text-blue-600 tabular-nums">03. Tắt plugin rời &amp; Cập nhật GitHub</div>
            <h3 className="text-sm font-semibold text-slate-900">Kế thừa dữ liệu + GitHub 1-Click</h3>
            <p className="text-sm leading-relaxed text-slate-600">
              Tắt &amp; xóa plugin <em>SumStore Light Swatches Pro</em> rời (100% ảnh màu tự động giữ nguyên). Lần sau đẩy tag mới (vd <code className="font-mono text-xs">v1.5.1</code>) lên GitHub để cập nhật 1-Click.
            </p>
          </div>
        </div>
      </section>

      {/* Architecture table */}
      <section className="rounded-xl border border-slate-200 bg-white overflow-hidden">
        <div className="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 px-6 py-4">
          <div>
            <h2 className="text-base font-semibold text-slate-900">Cấu trúc Menu gốc &amp; 9 Trang con trong Plugin v1.5.1</h2>
            <p className="mt-0.5 text-sm text-slate-500">
              Thay thế gọn nhẹ 13 plugin phổ biến trong 1 file duy nhất (<code className="font-mono text-xs text-slate-700">SumStore_Core_Booster</code> + <code className="font-mono text-xs text-slate-700">SumStore_Core_Swatches_Pro</code> + Thanh toán VN Siêu Nhẹ).
            </p>
          </div>
          <button
            type="button"
            onClick={() => onNavigate('source')}
            className="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-700 hover:text-slate-900 whitespace-nowrap cursor-pointer"
          >
            <FileCode2 className="h-4 w-4" />
            Kiểm tra mã nguồn PHP
          </button>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full border-collapse text-left text-sm">
            <thead>
              <tr className="border-b border-slate-200 bg-slate-50 text-xs font-semibold text-slate-600">
                <th className="px-6 py-3 whitespace-nowrap">Khu vực</th>
                <th className="px-6 py-3 whitespace-nowrap">Tên Module</th>
                <th className="px-6 py-3 whitespace-nowrap">Thay thế trực tiếp</th>
                <th className="px-6 py-3">Tính năng kỹ thuật cốt lõi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-200">
              {MODULES.map((m) => (
                <tr key={m.tab} className="hover:bg-slate-50/70 transition-colors">
                  <td className="px-6 py-4 font-mono text-xs font-semibold text-slate-500 whitespace-nowrap align-top">
                    {m.tab}
                  </td>
                  <td className="px-6 py-4 font-semibold text-slate-900 whitespace-nowrap align-top">
                    {m.name}
                  </td>
                  <td className="px-6 py-4 text-xs text-slate-600 align-top min-w-[200px]">
                    {m.replaces}
                  </td>
                  <td className="px-6 py-4 text-slate-600 leading-relaxed align-top">
                    {m.highlights}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-6 py-3.5 text-xs text-slate-600">
          <div className="flex items-center gap-2">
            <ShieldCheck className="h-4 w-4 text-emerald-600 shrink-0" />
            <span>
              Đã kiểm tra bảo mật Nonce, Capability (<code className="font-mono">manage_options</code> /{' '}
              <code className="font-mono">edit_posts</code>), <code className="font-mono">$wpdb-&gt;prepare</code> và tương thích nghiêm ngặt PHP 8.1+.
            </span>
          </div>
          <button
            type="button"
            onClick={() => onNavigate('toc-tester')}
            className="font-semibold text-blue-600 hover:text-blue-700 whitespace-nowrap cursor-pointer"
          >
            Thử bộ chuyển đổi Slug tiếng Việt →
          </button>
        </div>
      </section>
    </div>
  );
}
