import { useMemo, useState } from 'react';
import { parseSampleArticleToc } from '../utils/pluginExport';
import type { PluginSettings } from '../types/pluginSettings';

interface TocTesterViewProps {
  settings: PluginSettings;
}

const DEFAULT_SAMPLE_HTML = `<p>Đoạn mở đầu giới thiệu về giày chạy bộ đường dài chính hãng tại SumStore.</p>

<h2>Đánh giá tổng quan thiết kế &amp; Độ bền</h2>
<p>Phân tích lớp lưới thoáng khí và công nghệ đệm hoàn trả năng lượng.</p>

<h3>Ưu điểm nổi bật</h3>
<p>Trọng lượng siêu nhẹ chỉ 215g.</p>

<h3>Ưu điểm nổi bật</h3>
<p>Thử nghiệm tiêu đề trùng lặp — Plugin sẽ tự sinh Anchor ID hậu tố -2.</p>

<h4>Chi tiết kỹ thuật đế Carbon</h4>
<script>
  // Khối script mẫu: tuyệt đối không bị parser Mục lục làm hỏng!
  const headingInsideScript = "<h2>Không được quét thẻ này</h2>";
</script>

<h2>Hướng dẫn chọn size chuẩn chân người Việt</h2>
<p>Đo chiều dài bàn chân vào buổi tối để có thông số chính xác nhất.</p>

<h2>Xem thêm các mẫu giày giảm giá</h2>
<p>Heading này khớp từ khóa loại trừ *Xem thêm* nên tự động bỏ qua.</p>`;

export default function TocTesterView({ settings }: TocTesterViewProps) {
  const [sampleHtml, setSampleHtml] = useState<string>(DEFAULT_SAMPLE_HTML);
  const [excludeInput, setExcludeInput] = useState<string>(settings.toc_exclude_keywords);
  const [selectedTags, setSelectedTags] = useState<string[]>(['h2', 'h3', 'h4']);

  const { headings, protectedCount } = useMemo(
    () => parseSampleArticleToc(sampleHtml, selectedTags, excludeInput, settings.toc_numbering),
    [sampleHtml, selectedTags, excludeInput, settings.toc_numbering],
  );

  const toggleTag = (tag: string) => {
    setSelectedTags((prev) =>
      prev.includes(tag) ? prev.filter((t) => t !== tag) : [...prev, tag],
    );
  };

  return (
    <div className="space-y-6">
      <div className="rounded-xl border border-slate-200 bg-white p-6">
        <h1 className="text-lg font-bold text-slate-900">
          Kiểm thử Bộ sinh Anchor ID Tiếng Việt &amp; Bảo vệ HTML
        </h1>
        <p className="mt-1 text-sm text-slate-600">
          Dán mã HTML bài viết bất kỳ để kiểm tra chính xác cách plugin chuyển đổi tiếng Việt có dấu (xử lý chuẩn{' '}
          <code className="font-mono text-xs">đ/Đ → d</code>, chống trùng <code className="font-mono text-xs">-2, -3</code>), lọc từ khóa{' '}
          <code className="font-mono text-xs">*</code> và bỏ qua an toàn khối <code className="font-mono text-xs">&lt;script&gt;/&lt;style&gt;</code>.
        </p>

        <div className="mt-5 flex flex-wrap items-end gap-4">
          <div>
            <div className="mb-1.5 text-xs font-semibold text-slate-600">Cấp Heading quét</div>
            <div className="flex items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-medium">
              {['h2', 'h3', 'h4', 'h5'].map((t) => (
                <label key={t} className="inline-flex items-center gap-1.5 uppercase cursor-pointer">
                  <input
                    type="checkbox"
                    checked={selectedTags.includes(t)}
                    onChange={() => toggleTag(t)}
                    className="h-3.5 w-3.5 rounded border-slate-300 text-blue-600"
                  />
                  {t}
                </label>
              ))}
            </div>
          </div>

          <div className="flex-1 min-w-[240px]">
            <label className="mb-1.5 block text-xs font-semibold text-slate-600">
              Từ khóa loại trừ (hỗ trợ dấu *)
            </label>
            <input
              type="text"
              value={excludeInput}
              onChange={(e) => setExcludeInput(e.target.value)}
              className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
            />
          </div>
        </div>
      </div>

      <div className="grid gap-6 lg:grid-cols-2">
        <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
          <div className="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-5 py-3">
            <span className="text-xs font-semibold text-slate-700">Nội dung HTML đầu vào</span>
            <button
              type="button"
              onClick={() => setSampleHtml(DEFAULT_SAMPLE_HTML)}
              className="text-xs font-semibold text-blue-600 hover:text-blue-700 cursor-pointer"
            >
              Nạp lại mẫu thử
            </button>
          </div>
          <textarea
            value={sampleHtml}
            onChange={(e) => setSampleHtml(e.target.value)}
            rows={18}
            spellCheck={false}
            className="w-full resize-y border-0 bg-slate-950 p-4 font-mono text-xs leading-relaxed text-slate-100 focus:outline-none"
          />
        </div>

        <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
          <div className="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-5 py-3 text-xs">
            <span className="font-semibold text-slate-700">Kết quả phân tích Heading &amp; Anchor ID</span>
            <span className="font-mono text-slate-500 tabular-nums">
              Bảo vệ {protectedCount} khối script/style
            </span>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full border-collapse text-left text-xs">
              <thead>
                <tr className="border-b border-slate-200 bg-slate-50/60 text-slate-500">
                  <th className="px-4 py-2.5">Thẻ</th>
                  <th className="px-4 py-2.5">Tiêu đề hiển thị</th>
                  <th className="px-4 py-2.5">Anchor ID (#slug)</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {headings.length === 0 ? (
                  <tr>
                    <td colSpan={3} className="px-4 py-8 text-center text-slate-500">
                      Không tìm thấy thẻ Heading phù hợp trong HTML đầu vào.
                    </td>
                  </tr>
                ) : (
                  headings.map((item, idx) => (
                    <tr
                      key={`${item.text}-${idx}`}
                      className={item.excluded ? 'bg-slate-50/70 opacity-60' : ''}
                    >
                      <td className="px-4 py-3 font-mono font-semibold text-slate-700 uppercase">
                        H{item.level}
                      </td>
                      <td className="px-4 py-3 text-slate-800">
                        {item.numberLabel && (
                          <span className="mr-1.5 font-mono font-semibold text-blue-600">
                            {item.numberLabel}
                          </span>
                        )}
                        <span className={item.excluded ? 'line-through' : ''}>{item.text}</span>
                      </td>
                      <td className="px-4 py-3 font-mono">
                        {item.excluded ? (
                          <span className="text-amber-700">Bị loại trừ</span>
                        ) : (
                          <span className="text-emerald-700">#{item.id}</span>
                        )}
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  );
}
