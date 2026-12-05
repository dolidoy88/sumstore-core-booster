export type TocPresetKey =
  | 'minimal_white'
  | 'subtle_gray'
  | 'sport_blue'
  | 'vivid_orange'
  | 'custom';

export interface TocPreset {
  label: string;
  bg: string;
  border: string;
  title: string;
  link: string;
  hover: string;
}

export interface PluginSettings {
  classic_editor_enabled: number;
  classic_editor_types: string[];
  disable_block_widgets: number;
  remove_gutenberg_css: number;
  smart_cart_fragments: number;
  duplicator_enabled: number;
  duplicator_types: string[];
  duplicator_suffix: string;
  duplicator_status: 'draft' | 'pending';
  duplicator_redirect: 'edit' | 'list';

  toc_enabled: number;
  toc_post_types: string[];
  toc_position:
    | 'before_first_heading'
    | 'after_first_heading'
    | 'after_first_paragraph'
    | 'top'
    | 'shortcode_only';
  toc_min_headings: number;
  toc_headings: string[];
  toc_exclude_keywords: string;
  toc_title: string;
  toc_show_icon: number;
  toc_toggle_enabled: number;
  toc_default_desktop: 'expanded' | 'collapsed';
  toc_default_mobile: 'expanded' | 'collapsed';
  toc_numbering: 'hierarchical' | 'decimal' | 'disc' | 'none';
  toc_width_mode: 'full' | 'auto' | 'custom';
  toc_width_custom: string;
  toc_border_radius: number;
  toc_font_size: string;
  toc_theme_preset: TocPresetKey;
  toc_color_bg: string;
  toc_color_border: string;
  toc_color_title: string;
  toc_color_link: string;
  toc_color_hover: string;
  toc_scroll_offset: number;

  search_enabled: number;
  search_sku: number;
  search_excerpt: number;
  search_content: number;
  search_cat: number;
  search_tag: number;
  hide_enabled: number;
  hide_categories: number[];
  hide_in_shop: number;
  hide_in_search: number;
  hide_in_widgets: number;
  hide_product_ids: string;

  sw_enabled: number;
  sw_enable_product: number;
  sw_enable_archive: number;
  sw_auto_convert_button: number;
  sw_show_selected_label: number;
  sw_clear_on_reselect: number;
  sw_generate_variation_url: number;
  sw_hover_swap_single: number;
  sw_outofstock_behavior: 'cross' | 'blur' | 'hide';
  sw_swatch_display_mode: 'image_box' | 'image_only' | 'pill_image' | 'color_only';
  sw_image_shape: 'rounded' | 'square' | 'circle';
  sw_button_shape: 'rounded' | 'square' | 'pill';
  sw_active_effect: 'tick' | 'border_glow' | 'solid_btn';
  sw_primary_color: string;
  sw_active_bg_color: string;
  sw_border_color: string;
  sw_tooltip_mode: 'image_text' | 'text' | 'none';
  sw_img_box_width: number;
  sw_img_box_height: number;
  sw_color_box_size: number;
  sw_btn_height: number;
  sw_btn_font_size: number;
  sw_swatch_gap: number;
  sw_single_align: 'flex-start' | 'center' | 'flex-end';
  sw_single_max_items: number;
  sw_archive_position: 'before_title' | 'after_title' | 'after_price';
  sw_archive_align: 'center' | 'flex-start' | 'flex-end';
  sw_archive_style: 'image' | 'color';
  sw_archive_shape: 'rounded' | 'square' | 'circle';
  sw_archive_width: number;
  sw_archive_height: number;
  sw_archive_dot_size: number;
  sw_archive_limit: number;
  sw_archive_trigger: 'hover_click' | 'click';
  sw_archive_attribute: string;

  vnc_enabled: number;
  vnc_merge_fullname: number;
  vnc_enable_ward: number;
  vnc_checkout_cart_edit: number;
  vnc_address_last: number;
  vnc_shipping_phone: number;
  vnc_hide_unnecessary: number;
  vnc_email_optional: number;
  vnc_vnd_symbol: number;
  vnc_remove_shipping_label: number;
  vnc_shipping_enabled: number;
  vnc_shipping_replace_rates: number;
  vnc_shipping_label: string;
  vnc_shipping_default_fee: number;
  vnc_shipping_free_min: number;
  vnc_shipping_rules: string;
  vnc_paypal_vnd_enabled: number;
  vnc_paypal_rate: number;
  vnc_ui_decor_enabled: number;
  vnc_ui_primary_color: string;
  vnc_ui_accent_color: string;
  vnc_ui_show_steps: number;
  vnc_ui_show_trust: number;

  ty_enabled: number;
  ty_heading: string;
  ty_subheading: string;
  ty_primary_color: string;
  ty_accent_color: string;
  ty_show_stepper: number;
  ty_hotline: string;
  ty_zalo_url: string;
  ty_shop_btn_text: string;
  ty_bank_qr_enabled: number;
  ty_bank_id: string;
  ty_bank_account: string;
  ty_bank_holder: string;
  ty_bank_memo_prefix: string;
  ty_coupon_enabled: number;
  ty_coupon_code: string;
  ty_coupon_desc: string;
  ty_email_enabled: number;
  ty_email_subject: string;
  ty_email_sender_name: string;
  ty_email_reply_to: string;
  ty_email_logo_url: string;
  ty_email_greeting: string;
  ty_email_footer_note: string;
  ty_email_disable_wc_default: number;

  zns_enabled: number;
  zns_sandbox_mode: number;
  zns_app_id: string;
  zns_secret_key: string;
  zns_refresh_token: string;
  zns_template_id: string;
  zns_param_map: string;

  code_head_enabled: number;
  code_head: string;
  code_body_enabled: number;
  code_body: string;
  code_footer_enabled: number;
  code_footer: string;
  code_exclude_admins: number;

  gh_updater_enabled: number;
  gh_repo: string;
  gh_token: string;
}

export const VIETQR_BANKS: Array<{ code: string; label: string }> = [
  { code: 'MB', label: 'MB Bank (Quân Đội)' },
  { code: 'VCB', label: 'Vietcombank (VCB)' },
  { code: 'TCB', label: 'Techcombank (TCB)' },
  { code: 'ACB', label: 'ACB (Á Châu)' },
  { code: 'BIDV', label: 'BIDV' },
  { code: 'ICB', label: 'VietinBank (ICB)' },
  { code: 'VPB', label: 'VPBank' },
  { code: 'TPB', label: 'TPBank' },
  { code: 'STB', label: 'Sacombank (STB)' },
  { code: 'VIB', label: 'VIB' },
  { code: 'HDB', label: 'HDBank' },
  { code: 'SHB', label: 'SHB' },
  { code: 'OCB', label: 'OCB' },
  { code: 'MSB', label: 'MSB (Hàng Hải)' },
  { code: 'VBA', label: 'Agribank' },
];

export const TOC_PRESETS: Record<TocPresetKey, TocPreset> = {
  minimal_white: {
    label: 'Trắng Tối Giản',
    bg: '#ffffff',
    border: '#e5e7eb',
    title: '#111827',
    link: '#374151',
    hover: '#111827',
  },
  subtle_gray: {
    label: 'Xám Nhạt Tinh Tế',
    bg: '#f8fafc',
    border: '#cbd5e1',
    title: '#0f172a',
    link: '#334155',
    hover: '#0284c7',
  },
  sport_blue: {
    label: 'Xanh Thể Thao',
    bg: '#f0f7ff',
    border: '#bfdbfe',
    title: '#1e3a8a',
    link: '#1d4ed8',
    hover: '#0f172a',
  },
  vivid_orange: {
    label: 'Viền Cam Nổi Bật',
    bg: '#fff7ed',
    border: '#fb923c',
    title: '#9a3412',
    link: '#431407',
    hover: '#ea580c',
  },
  custom: {
    label: 'Tùy Chỉnh Màu Riêng',
    bg: '#ffffff',
    border: '#e2e8f0',
    title: '#1e293b',
    link: '#334155',
    hover: '#2563eb',
  },
};

export const DEFAULT_PLUGIN_SETTINGS: PluginSettings = {
  classic_editor_enabled: 0,
  classic_editor_types: ['post', 'page', 'product', 'blocks'],
  disable_block_widgets: 0,
  remove_gutenberg_css: 0,
  smart_cart_fragments: 0,
  duplicator_enabled: 1,
  duplicator_types: ['post', 'page', 'blocks'],
  duplicator_suffix: ' (Bản sao)',
  duplicator_status: 'draft',
  duplicator_redirect: 'edit',

  toc_enabled: 1,
  toc_post_types: ['post'],
  toc_position: 'before_first_heading',
  toc_min_headings: 3,
  toc_headings: ['h2', 'h3'],
  toc_exclude_keywords: '*Xem thêm*, *Bài viết liên quan*',
  toc_title: 'Nội dung chính',
  toc_show_icon: 1,
  toc_toggle_enabled: 1,
  toc_default_desktop: 'expanded',
  toc_default_mobile: 'collapsed',
  toc_numbering: 'hierarchical',
  toc_width_mode: 'full',
  toc_width_custom: '420px',
  toc_border_radius: 8,
  toc_font_size: '15px',
  toc_theme_preset: 'subtle_gray',
  toc_color_bg: '#f8fafc',
  toc_color_border: '#cbd5e1',
  toc_color_title: '#0f172a',
  toc_color_link: '#334155',
  toc_color_hover: '#0284c7',
  toc_scroll_offset: 90,

  search_enabled: 0,
  search_sku: 1,
  search_excerpt: 1,
  search_content: 1,
  search_cat: 1,
  search_tag: 1,
  hide_enabled: 0,
  hide_categories: [],
  hide_in_shop: 1,
  hide_in_search: 1,
  hide_in_widgets: 0,
  hide_product_ids: '',

  sw_enabled: 1,
  sw_enable_product: 1,
  sw_enable_archive: 1,
  sw_auto_convert_button: 1,
  sw_show_selected_label: 1,
  sw_clear_on_reselect: 1,
  sw_generate_variation_url: 0,
  sw_hover_swap_single: 1,
  sw_outofstock_behavior: 'cross',
  sw_swatch_display_mode: 'image_box',
  sw_image_shape: 'rounded',
  sw_button_shape: 'rounded',
  sw_active_effect: 'tick',
  sw_primary_color: '#ee4d2d',
  sw_active_bg_color: '#fff5f2',
  sw_border_color: '#e2e8f0',
  sw_tooltip_mode: 'image_text',
  sw_img_box_width: 56,
  sw_img_box_height: 56,
  sw_color_box_size: 34,
  sw_btn_height: 36,
  sw_btn_font_size: 13,
  sw_swatch_gap: 8,
  sw_single_align: 'flex-start',
  sw_single_max_items: 0,
  sw_archive_position: 'after_title',
  sw_archive_align: 'center',
  sw_archive_style: 'image',
  sw_archive_shape: 'rounded',
  sw_archive_width: 28,
  sw_archive_height: 28,
  sw_archive_dot_size: 18,
  sw_archive_limit: 5,
  sw_archive_trigger: 'hover_click',
  sw_archive_attribute: 'auto',

  vnc_enabled: 0,
  vnc_merge_fullname: 1,
  vnc_enable_ward: 1,
  vnc_checkout_cart_edit: 1,
  vnc_address_last: 1,
  vnc_shipping_phone: 1,
  vnc_hide_unnecessary: 1,
  vnc_email_optional: 1,
  vnc_vnd_symbol: 0,
  vnc_remove_shipping_label: 0,
  vnc_shipping_enabled: 1,
  vnc_shipping_replace_rates: 0,
  vnc_shipping_label: 'Giao hàng tiêu chuẩn',
  vnc_shipping_default_fee: 30000,
  vnc_shipping_free_min: 500000,
  vnc_shipping_rules:
    'TP. Hồ Chí Minh | | 20000 | 300000\nHà Nội | | 25000 | 500000\nTP. Hồ Chí Minh | Phường Sài Gòn, Phường Bến Thành, Phường Tân Định | 15000 | 250000',
  vnc_paypal_vnd_enabled: 0,
  vnc_paypal_rate: 25400,
  vnc_ui_decor_enabled: 1,
  vnc_ui_primary_color: '#00779e',
  vnc_ui_accent_color: '#d9381e',
  vnc_ui_show_steps: 1,
  vnc_ui_show_trust: 1,

  ty_enabled: 1,
  ty_heading: 'Cảm ơn {customer_name}! Đơn hàng #{order_number} đã hoàn tất',
  ty_subheading:
    'Đội ngũ SumStore đã tiếp nhận đơn hàng và sẽ xác nhận giao nhanh qua điện thoại hoặc Zalo trong ít phút tới.',
  ty_primary_color: '#00779e',
  ty_accent_color: '#f26522',
  ty_show_stepper: 1,
  ty_hotline: '0916916.913',
  ty_zalo_url: 'https://zalo.me/0916916913',
  ty_shop_btn_text: 'Tiếp tục mua sắm',
  ty_bank_qr_enabled: 1,
  ty_bank_id: 'MB',
  ty_bank_account: '0916916913',
  ty_bank_holder: 'SUMSTORE VIET NAM',
  ty_bank_memo_prefix: 'SUMSTORE',
  ty_coupon_enabled: 1,
  ty_coupon_code: 'CAMON5',
  ty_coupon_desc: 'Tặng bạn mã giảm 5% cho đơn hàng tiếp theo tại SumStore.vn',
  ty_email_enabled: 1,
  ty_email_subject: 'Cảm ơn {customer_name} đã đặt hàng #{order_number} tại {site_name}',
  ty_email_sender_name: 'SumStore.vn',
  ty_email_reply_to: 'sumstore01@gmail.com',
  ty_email_logo_url: '',
  ty_email_greeting:
    'Xin chào {customer_name}, cảm ơn bạn đã tin tưởng mua sắm tại {site_name}. Đơn hàng #{order_number} của bạn đã được hệ thống tiếp nhận thành công!',
  ty_email_footer_note:
    'Cần đổi size hoặc hỗ trợ giao nhanh, bạn chỉ cần nhắn Zalo hoặc gọi trực tiếp Hotline bên trên nhé.',
  ty_email_disable_wc_default: 0,

  zns_enabled: 1,
  zns_sandbox_mode: 1,
  zns_app_id: '',
  zns_secret_key: '',
  zns_refresh_token: '',
  zns_template_id: '',
  zns_param_map:
    'customer_name={customer_name}\norder_code={order_number}\norder_date={order_date}\norder_total={order_total}\npayment_method={payment_method}',

  code_head_enabled: 0,
  code_head: '',
  code_body_enabled: 0,
  code_body: '',
  code_footer_enabled: 0,
  code_footer: '',
  code_exclude_admins: 1,

  gh_updater_enabled: 1,
  gh_repo: '',
  gh_token: '',
};

export interface SampleCategory {
  term_id: number;
  name: string;
  count: number;
  depth: number;
}

export const SAMPLE_WC_CATEGORIES: SampleCategory[] = [
  { term_id: 11, name: 'Áo bóng đá', count: 128, depth: 0 },
  { term_id: 12, name: 'Áo đấu không logo', count: 46, depth: 1 },
  { term_id: 13, name: 'Áo đội tuyển quốc gia', count: 38, depth: 1 },
  { term_id: 14, name: 'Giày đá bóng', count: 94, depth: 0 },
  { term_id: 15, name: 'Pickleball & Phụ kiện', count: 59, depth: 0 },
  { term_id: 16, name: 'Hàng ẩn nội bộ / Quà tặng', count: 12, depth: 0 },
  { term_id: 17, name: 'Chiến dịch Google Shopping riêng', count: 19, depth: 0 },
];
