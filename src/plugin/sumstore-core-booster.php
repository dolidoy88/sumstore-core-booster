<?php
/**
 * Plugin Name:       SumStore Core Booster
 * Plugin URI:        https://sumstore.vn
 * Description:       Plugin tối ưu lõi siêu nhẹ độc quyền cho WordPress, WooCommerce (HPOS) & Flatsome: Classic Editor, Smart Cart Fragments, Nhân đôi 1-Click, Mục lục Pro tương thích Easy TOC, Tìm kiếm SKU biến thể & Ẩn danh mục, Biến thể Swatches Pro (Ảnh/Màu/Size + WebP), Thanh toán Việt Nam 2 Cấp Siêu Nhẹ & Decor Checkout Pro (34 Tỉnh/Phường-Xã + Sửa SL/Xóa SP ngay tại Checkout + Phí Ship Pro), Trang Cảm Ơn + VietQR, Email Cảm Ơn HTML, Gửi tin Zalo OA (ZNS) tự động, Chèn mã Header/Body/Footer, Cập nhật GitHub 1-Click và Sao lưu JSON.
 * Version:           1.5.5
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            SumStore Architecture Team
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sumstore-core-booster
 * WC requires at least: 8.0
 * WC tested up to:   11.5
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'SumStore_Core_Booster' ) ) {

	final class SumStore_Core_Booster {

		/**
		 * Phiên bản plugin.
		 */
		public const VERSION = '1.5.5';

		/**
		 * Slug menu gốc ngoài thanh trái WP-Admin (cho phép các plugin phụ gắn thêm submenu).
		 */
		public const PARENT_MENU_SLUG = 'sumstore-core-booster';

		/**
		 * Khóa duy nhất lưu toàn bộ cấu hình trong bảng wp_options (1 row duy nhất).
		 */
		public const OPTION_KEY = 'sumstore_core_settings';

		/**
		 * Placeholder nội bộ cho shortcode Mục lục.
		 */
		private const TOC_PLACEHOLDER = '<!--SUMSTORE_CB_TOC_PLACEHOLDER-->';

		/**
		 * Singleton instance.
		 */
		private static ?self $instance = null;

		/**
		 * Bộ nhớ đệm cấu hình trong suốt vòng đời request (0 SQL thừa ngoài frontend).
		 *
		 * @var array<string, mixed>
		 */
		private array $settings = array();

		/**
		 * Cờ chống đệ quy khi xử lý Mục lục trong the_content.
		 */
		private bool $processing_toc = false;

		/**
		 * Cờ đánh dấu trang hiện tại đã render Mục lục để chỉ nạp JS nội tuyến khi thực sự cần.
		 */
		private bool $toc_rendered_on_page = false;

		/**
		 * Cờ đảm bảo chỉ in CSS nội tuyến của Mục lục 1 lần duy nhất mỗi trang.
		 */
		private bool $toc_css_printed = false;

		/**
		 * Cache kết quả truy vấn SKU/Taxonomy trong cùng 1 request tìm kiếm.
		 *
		 * @var array<string, array<int, int>>
		 */
		private array $search_id_cache = array();

		/**
		 * Lấy thể hiện duy nhất của Plugin.
		 */
		public static function get_instance(): self {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Khởi tạo plugin và đăng ký hooks.
		 */
		private function __construct() {
			$this->settings = $this->load_settings();

			// Khai báo tương thích chuẩn WooCommerce HPOS (Custom Order Tables).
			add_action( 'before_woocommerce_init', array( $this, 'declare_wc_hpos_compatibility' ) );

			// Hook kích hoạt plugin để khởi tạo option mặc định autoload=yes.
			register_activation_hook( __FILE__, array( __CLASS__, 'activate' ) );

			// Giao diện quản trị & Xử lý lưu/xuất/nhập cấu hình.
			if ( is_admin() ) {
				add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
				add_action( 'admin_init', array( $this, 'handle_admin_actions' ) );
				add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'add_plugin_action_links' ) );
			}

			// Khởi chạy các Module độc lập theo cấu hình.
			$this->init_module_system_performance();
			$this->init_module_toc();
			$this->init_module_woocommerce_search_hide();
			$this->init_module_swatches_pro();
			$this->init_module_vn_checkout();
			$this->init_module_thankyou_email();
			$this->init_module_zalo_zns();
			$this->init_module_code_snippets();
			$this->init_module_github_updater();
		}

		/**
		 * Khởi tạo tùy chọn mặc định khi kích hoạt plugin.
		 */
		public static function activate(): void {
			$existing = get_option( self::OPTION_KEY, null );
			if ( null === $existing || ! is_array( $existing ) ) {
				add_option( self::OPTION_KEY, self::get_defaults(), '', 'yes' );
			}
		}

		/**
		 * Khai báo tương thích WooCommerce HPOS (WooCommerce 8+ / 11+).
		 */
		public function declare_wc_hpos_compatibility(): void {
			if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			}
		}

		/**
		 * Danh sách 5 preset giao diện Mục lục.
		 *
		 * @return array<string, array<string, string>>
		 */
		public static function get_toc_presets(): array {
			return array(
				'minimal_white' => array(
					'label'  => 'Trắng Tối Giản',
					'bg'     => '#ffffff',
					'border' => '#e5e7eb',
					'title'  => '#111827',
					'link'   => '#374151',
					'hover'  => '#111827',
				),
				'subtle_gray'   => array(
					'label'  => 'Xám Nhạt Tinh Tế',
					'bg'     => '#f8fafc',
					'border' => '#cbd5e1',
					'title'  => '#0f172a',
					'link'   => '#334155',
					'hover'  => '#0284c7',
				),
				'sport_blue'    => array(
					'label'  => 'Xanh Thể Thao',
					'bg'     => '#f0f7ff',
					'border' => '#bfdbfe',
					'title'  => '#1e3a8a',
					'link'   => '#1d4ed8',
					'hover'  => '#0f172a',
				),
				'vivid_orange'  => array(
					'label'  => 'Viền Cam Nổi Bật',
					'bg'     => '#fff7ed',
					'border' => '#fb923c',
					'title'  => '#9a3412',
					'link'   => '#431407',
					'hover'  => '#ea580c',
				),
				'custom'        => array(
					'label'  => 'Tùy Chỉnh Màu Riêng',
					'bg'     => '#ffffff',
					'border' => '#e2e8f0',
					'title'  => '#1e293b',
					'link'   => '#334155',
					'hover'  => '#2563eb',
				),
			);
		}

		/**
		 * Cấu hình mặc định của toàn bộ plugin.
		 *
		 * @return array<string, mixed>
		 */
		public static function get_defaults(): array {
			return array(
				// TAB 1: Hệ thống & Hiệu năng.
				'classic_editor_enabled'  => 0,
				'classic_editor_types'    => array( 'post', 'page', 'product', 'blocks' ),
				'disable_block_widgets'   => 0,
				'remove_gutenberg_css'    => 0,
				'smart_cart_fragments'    => 0,
				'duplicator_enabled'      => 1,
				'duplicator_types'        => array( 'post', 'page', 'blocks' ),
				'duplicator_suffix'       => ' (Bản sao)',
				'duplicator_status'       => 'draft',
				'duplicator_redirect'     => 'edit',

				// TAB 2: Mục lục bài viết Pro.
				'toc_enabled'             => 1,
				'toc_post_types'          => array( 'post' ),
				'toc_position'            => 'before_first_heading',
				'toc_min_headings'        => 3,
				'toc_headings'            => array( 'h2', 'h3' ),
				'toc_exclude_keywords'    => '*Xem thêm*, *Bài viết liên quan*',
				'toc_title'               => 'Nội dung chính',
				'toc_show_icon'           => 1,
				'toc_toggle_enabled'      => 1,
				'toc_default_desktop'     => 'expanded',
				'toc_default_mobile'      => 'collapsed',
				'toc_numbering'           => 'hierarchical',
				'toc_width_mode'          => 'full',
				'toc_width_custom'        => '420px',
				'toc_border_radius'       => 8,
				'toc_font_size'           => '15px',
				'toc_theme_preset'        => 'subtle_gray',
				'toc_color_bg'            => '#f8fafc',
				'toc_color_border'        => '#cbd5e1',
				'toc_color_title'         => '#0f172a',
				'toc_color_link'          => '#334155',
				'toc_color_hover'         => '#0284c7',
				'toc_scroll_offset'       => 90,

				// TAB 3: Tìm kiếm SKU & Ẩn danh mục WooCommerce.
				'search_enabled'          => 0,
				'search_sku'              => 1,
				'search_excerpt'          => 1,
				'search_content'          => 1,
				'search_cat'              => 1,
				'search_tag'              => 1,
				'hide_enabled'            => 0,
				'hide_categories'         => array(),
				'hide_in_shop'            => 1,
				'hide_in_search'          => 1,
				'hide_in_widgets'         => 0,
				'hide_product_ids'        => '',

				// TAB 4: Trang Cảm Ơn (Thank You) & Email Cảm Ơn WooCommerce.
				'ty_enabled'                  => 1,
				'ty_heading'                  => 'Cảm ơn {customer_name}! Đơn hàng #{order_number} đã hoàn tất',
				'ty_subheading'               => 'Đội ngũ SumStore đã tiếp nhận đơn hàng và sẽ xác nhận giao nhanh qua điện thoại hoặc Zalo trong ít phút tới.',
				'ty_primary_color'            => '#00779e',
				'ty_accent_color'             => '#f26522',
				'ty_show_stepper'             => 1,
				'ty_hotline'                  => '0916916.913',
				'ty_zalo_url'                 => 'https://zalo.me/0916916913',
				'ty_shop_btn_text'            => 'Tiếp tục mua sắm',
				'ty_bank_qr_enabled'          => 1,
				'ty_bank_id'                  => 'MB',
				'ty_bank_account'             => '',
				'ty_bank_holder'              => '',
				'ty_bank_memo_prefix'         => 'SUMSTORE',
				'ty_coupon_enabled'           => 0,
				'ty_coupon_code'              => 'CAMON5',
				'ty_coupon_desc'              => 'Tặng bạn mã giảm 5% cho đơn hàng tiếp theo tại SumStore.vn',
				'ty_email_enabled'            => 0,
				'ty_email_subject'            => 'Cảm ơn {customer_name} đã đặt hàng #{order_number} tại {site_name}',
				'ty_email_sender_name'        => 'SumStore.vn',
				'ty_email_reply_to'           => '',
				'ty_email_logo_url'           => '',
				'ty_email_greeting'           => 'Xin chào {customer_name}, cảm ơn bạn đã tin tưởng mua sắm tại {site_name}. Đơn hàng #{order_number} của bạn đã được hệ thống tiếp nhận thành công!',
				'ty_email_footer_note'        => 'Cần đổi size hoặc hỗ trợ giao nhanh, bạn chỉ cần nhắn Zalo hoặc gọi trực tiếp Hotline bên trên nhé.',
				'ty_email_disable_wc_default' => 0,

				// TAB 4B: Zalo OA ZNS tự động thông báo & cảm ơn đơn hàng.
				'zns_enabled'                 => 0,
				'zns_sandbox_mode'            => 1,
				'zns_app_id'                  => '',
				'zns_secret_key'              => '',
				'zns_refresh_token'           => '',
				'zns_access_token'            => '',
				'zns_token_expires'           => 0,
				'zns_template_id'             => '',
				'zns_param_map'               => "customer_name={customer_name}\norder_code={order_number}\norder_date={order_date}\norder_total={order_total}\npayment_method={payment_method}",

				// TAB 5: Chèn mã Header / Body / Footer.
				'code_head_enabled'           => 0,
				'code_head'                   => '',
				'code_body_enabled'           => 0,
				'code_body'                   => '',
				'code_footer_enabled'         => 0,
				'code_footer'                 => '',
				'code_exclude_admins'         => 1,

				// TAB 6: GitHub Auto-Updater.
				'gh_updater_enabled'          => 0,
				'gh_repo'                     => '',
				'gh_token'                    => '',

				// MODULE 7: Bật/Tắt nhanh Biến thể Swatches Pro (chạy nguyên bản SumStore Light Swatches Pro v3.4).
				'sw_enabled'                  => 1,

				// MODULE 8: Thanh toán Việt Nam 2 Cấp Siêu Nhẹ (34 Tỉnh/Thành phố -> Phường/Xã + Sửa giỏ tại Checkout + Decor Pro).
				'vnc_enabled'                 => 0,
				'vnc_merge_fullname'          => 1,
				'vnc_enable_ward'             => 1,
				'vnc_address_last'            => 1,
				'vnc_shipping_phone'          => 1,
				'vnc_hide_unnecessary'        => 1,
				'vnc_email_optional'          => 1,
				'vnc_checkout_cart_edit'      => 1,
				'vnc_vnd_symbol'              => 0,
				'vnc_remove_shipping_label'   => 0,
				'vnc_shipping_enabled'        => 1,
				'vnc_shipping_replace_rates'  => 0,
				'vnc_shipping_label'          => 'Giao hàng tiêu chuẩn',
				'vnc_shipping_default_fee'    => 30000,
				'vnc_shipping_free_min'       => 500000,
				'vnc_shipping_rules'          => "TP. Hồ Chí Minh | | 20000 | 300000\nTP. Hà Nội | | 25000 | 500000\nTP. Hồ Chí Minh | Phường Sài Gòn, Phường Bến Thành, Phường Tân Định | 15000 | 250000",
				'vnc_paypal_vnd_enabled'      => 0,
				'vnc_paypal_rate'             => 25400,
				'vnc_ui_decor_enabled'        => 1,
				'vnc_ui_primary_color'        => '#00779e',
				'vnc_ui_accent_color'         => '#d9381e',
				'vnc_ui_show_steps'           => 1,
				'vnc_ui_show_trust'           => 1,
			);
		}

		/**
		 * Nạp cấu hình 1 lần duy nhất và ghép an toàn với giá trị mặc định.
		 *
		 * @return array<string, mixed>
		 */
		private function load_settings(): array {
			$defaults = self::get_defaults();
			$saved    = get_option( self::OPTION_KEY, array() );

			if ( ! is_array( $saved ) ) {
				$saved = array();
			}

			return array_merge( $defaults, $saved );
		}

		/**
		 * Lấy 1 giá trị cấu hình an toàn cho PHP 8.1+.
		 *
		 * @param string $key     Khóa cấu hình.
		 * @param mixed  $default Giá trị dự phòng.
		 * @return mixed
		 */
		private function get_opt( string $key, mixed $default = null ): mixed {
			if ( array_key_exists( $key, $this->settings ) ) {
				return $this->settings[ $key ];
			}
			$defaults = self::get_defaults();
			return array_key_exists( $key, $defaults ) ? $defaults[ $key ] : $default;
		}

		/**
		 * Kiểm tra yêu cầu hiện tại có phải REST API (/wp-json/) hay không.
		 */
		private function is_rest_request(): bool {
			if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
				return true;
			}
			if ( isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ) {
				$rest_prefix = trailingslashit( rest_get_url_prefix() );
				if ( str_contains( $_SERVER['REQUEST_URI'], '/' . $rest_prefix ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Kiểm tra xem request AJAX hiện tại có phải Flatsome AJAX Live Search hay không.
		 */
		private function is_flatsome_ajax_search(): bool {
			if ( ! wp_doing_ajax() ) {
				return false;
			}
			$action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_key( $_REQUEST['action'] ) : '';
			return 'flatsome_ajax_search_products' === $action;
		}

		/* =========================================================================
		 * MODULE 1: HỆ THỐNG & HIỆU NĂNG
		 * ========================================================================= */

		private function init_module_system_performance(): void {
			// 1.1 Classic Editor Mode (Giữ nguyên 100% Flatsome UX Builder).
			if ( ! empty( $this->get_opt( 'classic_editor_enabled' ) ) ) {
				add_filter( 'use_block_editor_for_post_type', array( $this, 'filter_disable_gutenberg_for_post_type' ), 100, 2 );
				add_filter( 'use_block_editor_for_post', array( $this, 'filter_disable_gutenberg_for_post' ), 100, 2 );

				if ( ! empty( $this->get_opt( 'disable_block_widgets' ) ) ) {
					add_filter( 'gutenberg_use_widgets_block_editor', '__return_false', 100 );
					add_filter( 'use_widgets_block_editor', '__return_false', 100 );
				}

				if ( ! empty( $this->get_opt( 'remove_gutenberg_css' ) ) ) {
					add_action( 'wp_enqueue_scripts', array( $this, 'dequeue_gutenberg_frontend_styles' ), 100 );
					add_action( 'after_setup_theme', array( $this, 'disable_wp_global_styles_hooks' ), 100 );
				}
			}

			// 1.2 Smart Cart Fragments cho WooCommerce + LiteSpeed Cache.
			if ( ! empty( $this->get_opt( 'smart_cart_fragments' ) ) ) {
				add_action( 'wp_enqueue_scripts', array( $this, 'optimize_wc_cart_fragments' ), 999 );
			}

			// 1.3 Post & Page Duplicator 1-Click.
			if ( ! empty( $this->get_opt( 'duplicator_enabled' ) ) && is_admin() ) {
				add_filter( 'post_row_actions', array( $this, 'add_duplicate_row_action' ), 20, 2 );
				add_filter( 'page_row_actions', array( $this, 'add_duplicate_row_action' ), 20, 2 );
				add_action( 'admin_action_sumstore_cb_duplicate_post', array( $this, 'handle_duplicate_post_action' ) );
			}
		}

		/**
		 * Tắt Gutenberg cho các post type đã chọn mà không ảnh hưởng Flatsome UX Builder hay REST API.
		 */
		public function filter_disable_gutenberg_for_post_type( bool $use_block_editor, string $post_type ): bool {
			if ( $this->is_rest_request() ) {
				return $use_block_editor;
			}
			$disabled_types = $this->get_opt( 'classic_editor_types', array() );
			if ( is_array( $disabled_types ) && in_array( $post_type, $disabled_types, true ) ) {
				return false;
			}
			return $use_block_editor;
		}

		/**
		 * Tắt Gutenberg ở cấp độ từng bài viết theo post type đã chọn.
		 *
		 * @param bool     $use_block_editor Trạng thái hiện tại.
		 * @param \WP_Post $post             Đối tượng bài viết.
		 */
		public function filter_disable_gutenberg_for_post( bool $use_block_editor, \WP_Post $post ): bool {
			if ( $this->is_rest_request() ) {
				return $use_block_editor;
			}
			$disabled_types = $this->get_opt( 'classic_editor_types', array() );
			if ( is_array( $disabled_types ) && in_array( $post->post_type, $disabled_types, true ) ) {
				return false;
			}
			return $use_block_editor;
		}

		/**
		 * Gỡ hook in inline global-styles ngoài frontend.
		 */
		public function disable_wp_global_styles_hooks(): void {
			if ( is_admin() || $this->is_rest_request() ) {
				return;
			}
			remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' );
			remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );
			remove_action( 'wp_body_open', 'wp_global_styles_render_svg_filters' );
		}

		/**
		 * Gỡ CSS thừa của Gutenberg ngoài frontend để tăng tốc tải trang.
		 */
		public function dequeue_gutenberg_frontend_styles(): void {
			if ( is_admin() || $this->is_rest_request() ) {
				return;
			}
			wp_dequeue_style( 'wp-block-library' );
			wp_deregister_style( 'wp-block-library' );
			wp_dequeue_style( 'wp-block-library-theme' );
			wp_dequeue_style( 'classic-theme-styles' );
			wp_dequeue_style( 'global-styles' );
		}

		/**
		 * Smart Cart Fragments: Gỡ wc-cart-fragments khi giỏ hàng trống và không ở trang Giỏ hàng/Thanh toán.
		 */
		public function optimize_wc_cart_fragments(): void {
			if ( is_admin() || $this->is_rest_request() || ! class_exists( 'WooCommerce' ) ) {
				return;
			}

			if (
				( function_exists( 'is_cart' ) && is_cart() ) ||
				( function_exists( 'is_checkout' ) && is_checkout() ) ||
				( function_exists( 'is_account_page' ) && is_account_page() )
			) {
				return;
			}

			// Kiểm tra đồng thời Cookie (tương thích LiteSpeed Cache) và WC()->cart thực tế.
			$cookie_items = isset( $_COOKIE['woocommerce_items_in_cart'] ) ? (int) $_COOKIE['woocommerce_items_in_cart'] : 0;
			$cart_has_qty = false;

			if ( function_exists( 'WC' ) && isset( WC()->cart ) && is_object( WC()->cart ) && method_exists( WC()->cart, 'is_empty' ) ) {
				$cart_has_qty = ! WC()->cart->is_empty();
			}

			if ( $cookie_items <= 0 && ! $cart_has_qty ) {
				wp_dequeue_script( 'wc-cart-fragments' );
				wp_deregister_script( 'wc-cart-fragments' );
			}
		}

		/**
		 * Thêm liên kết "Nhân đôi" vào danh sách Bài viết / Trang / UX Blocks.
		 *
		 * @param array<string, string> $actions Danh sách hành động hàng.
		 * @param \WP_Post              $post    Bài viết hiện tại.
		 * @return array<string, string>
		 */
		public function add_duplicate_row_action( array $actions, \WP_Post $post ): array {
			$allowed_types = $this->get_opt( 'duplicator_types', array( 'post', 'page', 'blocks' ) );
			if ( ! is_array( $allowed_types ) || ! in_array( $post->post_type, $allowed_types, true ) ) {
				return $actions;
			}

			if ( ! current_user_can( 'edit_posts' ) || ! current_user_can( 'edit_post', $post->ID ) ) {
				return $actions;
			}

			$url = wp_nonce_url(
				admin_url( 'admin.php?action=sumstore_cb_duplicate_post&post=' . absint( $post->ID ) ),
				'sumstore_cb_duplicate_' . $post->ID,
				'ssb_dup_nonce'
			);

			$actions['sumstore_duplicate'] = sprintf(
				'<a href="%s" title="%s">%s</a>',
				esc_url( $url ),
				esc_attr( 'Nhân đôi mục này (bao gồm nội dung, ảnh đại diện, taxonomy và meta)' ),
				esc_html( 'Nhân đôi' )
			);

			return $actions;
		}

		/**
		 * Xử lý nhân đôi bài viết / trang / UX Block an toàn 1-Click.
		 */
		public function handle_duplicate_post_action(): void {
			if ( ! current_user_can( 'edit_posts' ) ) {
				wp_die( esc_html( 'Bạn không có quyền thực hiện thao tác nhân đôi này.' ), 403 );
			}

			$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
			$nonce   = isset( $_GET['ssb_dup_nonce'] ) && is_string( $_GET['ssb_dup_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['ssb_dup_nonce'] ) ) : '';

			if ( $post_id <= 0 || ! wp_verify_nonce( $nonce, 'sumstore_cb_duplicate_' . $post_id ) ) {
				wp_die( esc_html( 'Liên kết nhân đôi không hợp lệ hoặc đã hết hạn bảo mật.' ), 403 );
			}

			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				wp_die( esc_html( 'Bạn không có quyền nhân đôi bài viết này.' ), 403 );
			}

			$original = get_post( $post_id );
			if ( ! ( $original instanceof \WP_Post ) ) {
				wp_die( esc_html( 'Không tìm thấy nội dung gốc để nhân đôi.' ), 404 );
			}

			$allowed_types = $this->get_opt( 'duplicator_types', array( 'post', 'page', 'blocks' ) );
			if ( ! is_array( $allowed_types ) || ! in_array( $original->post_type, $allowed_types, true ) ) {
				wp_die( esc_html( 'Loại nội dung này hiện không được bật tính năng nhân đôi.' ), 403 );
			}

			$suffix = (string) $this->get_opt( 'duplicator_suffix', ' (Bản sao)' );
			$status = (string) $this->get_opt( 'duplicator_status', 'draft' );
			if ( ! in_array( $status, array( 'draft', 'pending' ), true ) ) {
				$status = 'draft';
			}

			$new_post_args = array(
				'post_author'    => get_current_user_id(),
				'post_content'   => wp_slash( $original->post_content ),
				'post_excerpt'   => wp_slash( $original->post_excerpt ),
				'post_title'     => wp_slash( $original->post_title . $suffix ),
				'post_status'    => $status,
				'post_type'      => $original->post_type,
				'post_parent'    => $original->post_parent,
				'menu_order'     => $original->menu_order,
				'comment_status' => $original->comment_status,
				'ping_status'    => $original->ping_status,
				'post_password'  => $original->post_password,
				'to_ping'        => $original->to_ping,
			);

			$new_post_id = wp_insert_post( $new_post_args, true );

			if ( is_wp_error( $new_post_id ) || $new_post_id <= 0 ) {
				wp_die( esc_html( 'Không thể tạo bản sao. Vui lòng thử lại.' ), 500 );
			}

			// Sao chép toàn bộ Taxonomies (Danh mục, Thẻ, v.v.).
			$taxonomies = get_object_taxonomies( $original->post_type );
			if ( is_array( $taxonomies ) ) {
				foreach ( $taxonomies as $taxonomy ) {
					$term_ids = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
					if ( ! is_wp_error( $term_ids ) && is_array( $term_ids ) && ! empty( $term_ids ) ) {
						wp_set_object_terms( $new_post_id, array_map( 'intval', $term_ids ), $taxonomy, false );
					}
				}
			}

			// Sao chép toàn bộ Post Meta (bao gồm _thumbnail_id, Flatsome UX meta, v.v.) trừ _wp_old_slug và khóa biên tập.
			$excluded_meta_keys = array( '_wp_old_slug', '_edit_lock', '_edit_last' );
			$all_meta           = get_post_meta( $post_id );

			if ( is_array( $all_meta ) ) {
				foreach ( $all_meta as $meta_key => $meta_values ) {
					if ( in_array( $meta_key, $excluded_meta_keys, true ) || ! is_array( $meta_values ) ) {
						continue;
					}
					foreach ( $meta_values as $raw_value ) {
						$unserialized = maybe_unserialize( $raw_value );
						add_post_meta( $new_post_id, $meta_key, wp_slash( $unserialized ) );
					}
				}
			}

			$redirect_mode = (string) $this->get_opt( 'duplicator_redirect', 'edit' );
			if ( 'list' === $redirect_mode ) {
				$redirect_url = admin_url( 'edit.php?post_type=' . rawurlencode( $original->post_type ) . '&ssb_duplicated=1' );
			} else {
				$redirect_url = admin_url( 'post.php?action=edit&post=' . absint( $new_post_id ) );
			}

			wp_safe_redirect( $redirect_url );
			exit;
		}

		/* =========================================================================
		 * MODULE 2: MỤC LỤC BÀI VIẾT PRO (TƯƠNG THÍCH NGƯỢC EASY TOC)
		 * ========================================================================= */

		private function init_module_toc(): void {
			// Luôn đăng ký cả 2 shortcode để không bao giờ lộ shortcode thô [ez-toc] kể cả khi tắt Mục lục.
			add_shortcode( 'sumstore_toc', array( $this, 'render_toc_shortcode' ) );
			add_shortcode( 'ez-toc', array( $this, 'render_toc_shortcode' ) );

			// Metabox trong màn hình sửa Bài viết / Trang / Sản phẩm.
			if ( is_admin() ) {
				add_action( 'add_meta_boxes', array( $this, 'register_toc_metabox' ) );
				add_action( 'save_post', array( $this, 'save_toc_metabox' ), 10, 2 );
			}

			if ( empty( $this->get_opt( 'toc_enabled' ) ) ) {
				return;
			}

			// Chạy ở priority 20 (sau do_shortcode priority 11) để quét luôn heading trong UX Builder / Shortcodes.
			add_filter( 'the_content', array( $this, 'process_content_toc' ), 20 );
			add_action( 'wp_footer', array( $this, 'output_toc_inline_script' ), 95 );
		}

		/**
		 * Shortcode [sumstore_toc] và [ez-toc] trả về placeholder để bộ lọc the_content thay thế chính xác.
		 */
		public function render_toc_shortcode(): string {
			if ( empty( $this->get_opt( 'toc_enabled' ) ) ) {
				return '';
			}
			if ( is_admin() || is_feed() || $this->is_rest_request() ) {
				return '';
			}
			return self::TOC_PLACEHOLDER;
		}

		/**
		 * Đăng ký Metabox Mục lục gọn nhẹ trong màn hình sửa bài.
		 */
		public function register_toc_metabox(): void {
			$screens = array( 'post', 'page', 'product' );
			$saved   = $this->get_opt( 'toc_post_types', array( 'post' ) );
			if ( is_array( $saved ) ) {
				$screens = array_values( array_unique( array_merge( $screens, $saved ) ) );
			}

			foreach ( $screens as $screen ) {
				if ( post_type_exists( $screen ) ) {
					add_meta_box(
						'sumstore_cb_toc_metabox',
						'Mục lục Bài viết (SumStore Core)',
						array( $this, 'render_toc_metabox' ),
						$screen,
						'side',
						'default'
					);
				}
			}
		}

		/**
		 * Kiểm tra bài viết có đang bị tắt mục lục hay không (tương thích ngược Easy TOC).
		 */
		private function is_toc_disabled_for_post( int $post_id ): bool {
			if ( metadata_exists( 'post', $post_id, '_sumstore_toc_disabled' ) ) {
				return '1' === (string) get_post_meta( $post_id, '_sumstore_toc_disabled', true );
			}

			// Tương thích ngược dữ liệu cũ của Easy Table of Contents.
			$ez_disabled = get_post_meta( $post_id, '_ez-toc-disabled', true );
			if ( in_array( $ez_disabled, array( '1', 1, true, 'true', 'on', 'yes' ), true ) ) {
				return true;
			}

			$ez_settings = get_post_meta( $post_id, '_ez-toc-settings', true );
			if ( is_array( $ez_settings ) && ! empty( $ez_settings['disabled'] ) ) {
				return true;
			}

			return false;
		}

		/**
		 * Hiển thị giao diện Metabox Mục lục.
		 */
		public function render_toc_metabox( \WP_Post $post ): void {
			wp_nonce_field( 'sumstore_cb_toc_meta_save', 'sumstore_cb_toc_meta_nonce' );

			$is_disabled = $this->is_toc_disabled_for_post( $post->ID );
			$is_forced   = '1' === (string) get_post_meta( $post->ID, '_sumstore_toc_force', true );
			$custom_hs   = get_post_meta( $post->ID, '_sumstore_toc_headings', true );
			if ( ! is_array( $custom_hs ) ) {
				$custom_hs = array();
			}
			?>
			<div style="font-size:13px;line-height:1.5;">
				<p style="margin:0 0 10px;">
					<label style="display:flex;align-items:flex-start;gap:7px;cursor:pointer;">
						<input type="checkbox" name="ssb_toc_disabled" value="1" <?php checked( $is_disabled ); ?> style="margin-top:2px;">
						<span><strong>Tắt mục lục ở bài viết này</strong></span>
					</label>
				</p>
				<p style="margin:0 0 12px;">
					<label style="display:flex;align-items:flex-start;gap:7px;cursor:pointer;">
						<input type="checkbox" name="ssb_toc_force" value="1" <?php checked( $is_forced ); ?> style="margin-top:2px;">
						<span>Bắt buộc hiện mục lục ở bài này (bỏ qua giới hạn số thẻ H)</span>
					</label>
				</p>
				<div style="padding-top:10px;border-top:1px solid #e2e8f0;">
					<strong style="display:block;margin-bottom:6px;">Ghi đè cấp thẻ Heading (tùy chọn):</strong>
					<div style="display:flex;gap:10px;flex-wrap:wrap;">
						<?php foreach ( array( 'h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4', 'h5' => 'H5' ) as $tag => $label ) : ?>
							<label style="display:inline-flex;align-items:center;gap:4px;cursor:pointer;">
								<input type="checkbox" name="ssb_toc_headings[]" value="<?php echo esc_attr( $tag ); ?>" <?php checked( in_array( $tag, $custom_hs, true ) ); ?>>
								<span><?php echo esc_html( $label ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
					<p class="description" style="margin:6px 0 0;font-size:11.5px;">Bỏ trống toàn bộ để dùng theo cài đặt chung.</p>
				</div>
			</div>
			<?php
		}

		/**
		 * Lưu dữ liệu Metabox Mục lục.
		 */
		public function save_toc_metabox( int $post_id, \WP_Post $post ): void {
			if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
				return;
			}
			if ( wp_is_post_revision( $post_id ) ) {
				return;
			}
			$nonce = isset( $_POST['sumstore_cb_toc_meta_nonce'] ) && is_string( $_POST['sumstore_cb_toc_meta_nonce'] )
				? sanitize_text_field( wp_unslash( $_POST['sumstore_cb_toc_meta_nonce'] ) )
				: '';
			if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'sumstore_cb_toc_meta_save' ) ) {
				return;
			}
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}

			// Lưu tường minh '1' hoặc '0' để có thể ghi đè cờ _ez-toc-disabled cũ khi cần bật lại.
			$disabled = ! empty( $_POST['ssb_toc_disabled'] ) ? '1' : '0';
			update_post_meta( $post_id, '_sumstore_toc_disabled', $disabled );

			$forced = ! empty( $_POST['ssb_toc_force'] ) ? '1' : '0';
			update_post_meta( $post_id, '_sumstore_toc_force', $forced );

			$allowed = array( 'h2', 'h3', 'h4', 'h5' );
			$raw_hs  = isset( $_POST['ssb_toc_headings'] ) && is_array( $_POST['ssb_toc_headings'] ) ? wp_unslash( $_POST['ssb_toc_headings'] ) : array();
			$clean_h = array();
			foreach ( $raw_hs as $item ) {
				if ( is_string( $item ) && in_array( $item, $allowed, true ) ) {
					$clean_h[] = $item;
				}
			}
			if ( ! empty( $clean_h ) ) {
				update_post_meta( $post_id, '_sumstore_toc_headings', array_values( array_unique( $clean_h ) ) );
			} else {
				delete_post_meta( $post_id, '_sumstore_toc_headings' );
			}
		}

		/**
		 * Chuyển đổi tiêu đề tiếng Việt có dấu sang Anchor ID chuẩn SEO không dấu, chống trùng lặp.
		 *
		 * @param string              $text     Tiêu đề gốc.
		 * @param array<string, bool> $used_ids Danh sách ID đã dùng trong bài.
		 */
		private function generate_vietnamese_slug( string $text, array &$used_ids ): string {
			$map = array(
				'à' => 'a', 'á' => 'a', 'ạ' => 'a', 'ả' => 'a', 'ã' => 'a',
				'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ậ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a',
				'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ặ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a',
				'è' => 'e', 'é' => 'e', 'ẹ' => 'e', 'ẻ' => 'e', 'ẽ' => 'e',
				'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ệ' => 'e', 'ể' => 'e', 'ễ' => 'e',
				'ì' => 'i', 'í' => 'i', 'ị' => 'i', 'ỉ' => 'i', 'ĩ' => 'i',
				'ò' => 'o', 'ó' => 'o', 'ọ' => 'o', 'ỏ' => 'o', 'õ' => 'o',
				'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ộ' => 'o', 'ổ' => 'o', 'ỗ' => 'o',
				'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ợ' => 'o', 'ở' => 'o', 'ỡ' => 'o',
				'ù' => 'u', 'ú' => 'u', 'ụ' => 'u', 'ủ' => 'u', 'ũ' => 'u',
				'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ự' => 'u', 'ử' => 'u', 'ữ' => 'u',
				'ỳ' => 'y', 'ý' => 'y', 'ỵ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y',
				'đ' => 'd',
				'À' => 'a', 'Á' => 'a', 'Ạ' => 'a', 'Ả' => 'a', 'Ã' => 'a',
				'Â' => 'a', 'Ầ' => 'a', 'Ấ' => 'a', 'Ậ' => 'a', 'Ẩ' => 'a', 'Ẫ' => 'a',
				'Ă' => 'a', 'Ằ' => 'a', 'Ắ' => 'a', 'Ặ' => 'a', 'Ẳ' => 'a', 'Ẵ' => 'a',
				'È' => 'e', 'É' => 'e', 'Ẹ' => 'e', 'Ẻ' => 'e', 'Ẽ' => 'e',
				'Ê' => 'e', 'Ề' => 'e', 'Ế' => 'e', 'Ệ' => 'e', 'Ể' => 'e', 'Ễ' => 'e',
				'Ì' => 'i', 'Í' => 'i', 'Ị' => 'i', 'Ỉ' => 'i', 'Ĩ' => 'i',
				'Ò' => 'o', 'Ó' => 'o', 'Ọ' => 'o', 'Ỏ' => 'o', 'Õ' => 'o',
				'Ô' => 'o', 'Ồ' => 'o', 'Ố' => 'o', 'Ộ' => 'o', 'Ổ' => 'o', 'Ỗ' => 'o',
				'Ơ' => 'o', 'Ờ' => 'o', 'Ớ' => 'o', 'Ợ' => 'o', 'Ở' => 'o', 'Ỡ' => 'o',
				'Ù' => 'u', 'Ú' => 'u', 'Ụ' => 'u', 'Ủ' => 'u', 'Ũ' => 'u',
				'Ư' => 'u', 'Ừ' => 'u', 'Ứ' => 'u', 'Ự' => 'u', 'Ử' => 'u', 'Ữ' => 'u',
				'Ỳ' => 'y', 'Ý' => 'y', 'Ỵ' => 'y', 'Ỷ' => 'y', 'Ỹ' => 'y',
				'Đ' => 'd',
			);

			$slug = strtr( $text, $map );
			$slug = function_exists( 'mb_strtolower' ) ? mb_strtolower( $slug, 'UTF-8' ) : strtolower( $slug );
			$slug = (string) preg_replace( '/[^a-z0-9]+/u', '-', $slug );
			$slug = trim( $slug, '-' );

			if ( '' === $slug ) {
				$slug = 'muc';
			}

			$base_slug = $slug;
			$counter   = 2;
			while ( isset( $used_ids[ $slug ] ) ) {
				$slug = $base_slug . '-' . $counter;
				$counter++;
			}

			$used_ids[ $slug ] = true;
			return $slug;
		}

		/**
		 * Kiểm tra tiêu đề heading có nằm trong danh sách từ khóa loại trừ (hỗ trợ ký tự đại diện *).
		 *
		 * @param string             $heading_text Nội dung text thuần của thẻ heading.
		 * @param array<int, string> $patterns     Danh sách mẫu loại trừ.
		 */
		private function is_heading_excluded( string $heading_text, array $patterns ): bool {
			if ( empty( $patterns ) ) {
				return false;
			}
			foreach ( $patterns as $pattern ) {
				$pattern = trim( $pattern );
				if ( '' === $pattern ) {
					continue;
				}
				$regex = '/^' . str_replace( '\*', '.*', preg_quote( $pattern, '/' ) ) . '$/iu';
				if ( 1 === preg_match( $regex, $heading_text ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Quét nội dung, gắn Anchor ID và chèn khung Mục lục tự động hoặc theo Shortcode.
		 */
		public function process_content_toc( string $content ): string {
			if ( '' === $content || $this->processing_toc ) {
				return $content;
			}

			if ( is_admin() || is_feed() || $this->is_rest_request() || ! is_singular() ) {
				return $content;
			}

			$queried_id = (int) get_queried_object_id();
			$current_id = (int) get_the_ID();
			if ( $queried_id <= 0 || $current_id !== $queried_id ) {
				return $content;
			}

			$has_shortcode = str_contains( $content, self::TOC_PLACEHOLDER );

			// Nếu bài viết bị tắt Mục lục (hoặc legacy _ez-toc-disabled) -> xóa sạch placeholder và trả về nguyên bản.
			if ( $this->is_toc_disabled_for_post( $current_id ) ) {
				return $has_shortcode ? $this->strip_toc_placeholder( $content ) : $content;
			}

			$post_type    = (string) get_post_type( $current_id );
			$auto_types   = $this->get_opt( 'toc_post_types', array( 'post' ) );
			$position     = (string) $this->get_opt( 'toc_position', 'before_first_heading' );
			$force_show   = '1' === (string) get_post_meta( $current_id, '_sumstore_toc_force', true );
			$is_auto_type = is_array( $auto_types ) && in_array( $post_type, $auto_types, true );

			$should_auto_insert = ( $is_auto_type && 'shortcode_only' !== $position ) || $force_show;

			if ( ! $has_shortcode && ! $should_auto_insert ) {
				return $content;
			}

			$this->processing_toc = true;

			try {
				// 1. Bảo vệ tuyệt đối nội dung trong <script>, <style>, <pre>, <textarea>, <svg>.
				$protected_blocks = array();
				$masked_content   = preg_replace_callback(
					'/<(script|style|pre|textarea|svg)\b[^>]*>.*?<\/\1>/is',
					static function ( array $m ) use ( &$protected_blocks ): string {
						$key                      = '<!--SSB_MASK_' . count( $protected_blocks ) . '-->';
						$protected_blocks[ $key ] = $m[0];
						return $key;
					},
					$content
				);

				if ( ! is_string( $masked_content ) ) {
					return $has_shortcode ? $this->strip_toc_placeholder( $content ) : $content;
				}

				// 2. Xác định các cấp thẻ Heading cần quét (ưu tiên ghi đè riêng của bài viết nếu có).
				$custom_headings = get_post_meta( $current_id, '_sumstore_toc_headings', true );
				$active_headings = ( is_array( $custom_headings ) && ! empty( $custom_headings ) )
					? $custom_headings
					: $this->get_opt( 'toc_headings', array( 'h2', 'h3' ) );

				$allowed_tags = array();
				if ( is_array( $active_headings ) ) {
					foreach ( $active_headings as $h ) {
						if ( is_string( $h ) && in_array( strtolower( $h ), array( 'h2', 'h3', 'h4', 'h5' ), true ) ) {
							$allowed_tags[] = strtolower( $h );
						}
					}
				}
				if ( empty( $allowed_tags ) ) {
					return $has_shortcode ? $this->strip_toc_placeholder( $content ) : $content;
				}

				// 3. Chuẩn bị danh sách từ khóa loại trừ.
				$exclude_raw      = (string) $this->get_opt( 'toc_exclude_keywords', '' );
				$exclude_patterns = '' !== trim( $exclude_raw ) ? array_filter( array_map( 'trim', explode( ',', $exclude_raw ) ) ) : array();

				// 4. Quét thẻ Heading & gắn Anchor ID tiếng Việt chuẩn SEO.
				$headings    = array();
				$used_ids    = array();
				$tag_pattern = implode( '|', $allowed_tags );
				$regex       = '/<(' . $tag_pattern . ')(\b[^>]*)>(.*?)<\/\1>/is';

				$updated_content = preg_replace_callback(
					$regex,
					function ( array $matches ) use ( &$headings, &$used_ids, $exclude_patterns ): string {
						$tag        = strtolower( $matches[1] );
						$attrs      = $matches[2];
						$inner_html = $matches[3];
						$plain_text = trim( html_entity_decode( wp_strip_all_tags( $inner_html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
						$plain_text = (string) preg_replace( '/\s+/u', ' ', $plain_text );

						if ( '' === $plain_text || $this->is_heading_excluded( $plain_text, $exclude_patterns ) ) {
							return $matches[0];
						}

						$level = (int) substr( $tag, 1 );

						// Kiểm tra thẻ Heading đã có sẵn thuộc tính id chưa.
						if ( 1 === preg_match( '/\bid\s*=\s*(["\'])([^"\']+)\1/i', $attrs, $id_match ) ) {
							$anchor_id              = trim( $id_match[2] );
							$used_ids[ $anchor_id ] = true;
							$new_tag                = $matches[0];
						} else {
							$anchor_id = $this->generate_vietnamese_slug( $plain_text, $used_ids );
							$new_tag   = '<' . $tag . $attrs . ' id="' . esc_attr( $anchor_id ) . '">' . $inner_html . '</' . $tag . '>';
						}

						$headings[] = array(
							'level' => $level,
							'text'  => $plain_text,
							'id'    => $anchor_id,
						);

						return $new_tag;
					},
					$masked_content
				);

				if ( ! is_string( $updated_content ) ) {
					return $has_shortcode ? $this->strip_toc_placeholder( $content ) : $content;
				}

				// 5. Kiểm tra số lượng thẻ Heading tối thiểu.
				$min_headings = max( 1, min( 10, (int) $this->get_opt( 'toc_min_headings', 3 ) ) );
				$total_found  = count( $headings );

				if ( 0 === $total_found || ( ! $force_show && ! $has_shortcode && $total_found < $min_headings ) ) {
					return $has_shortcode ? $this->strip_toc_placeholder( $content ) : $content;
				}

				// 6. Tạo HTML Mục lục + CSS nội tuyến nhẹ (chỉ 1 lần duy nhất).
				$toc_html                   = $this->build_toc_html( $headings );
				$this->toc_rendered_on_page = true;

				// 7. Chèn Mục lục vào vị trí phù hợp.
				if ( $has_shortcode ) {
					$updated_content = (string) preg_replace(
						'/<p>\s*' . preg_quote( self::TOC_PLACEHOLDER, '/' ) . '\s*<\/p>/i',
						self::TOC_PLACEHOLDER,
						$updated_content
					);
					$updated_content = str_replace( self::TOC_PLACEHOLDER, $toc_html, $updated_content );
				} else {
					$insert_pos      = ( 'shortcode_only' === $position && $force_show ) ? 'before_first_heading' : $position;
					$updated_content = $this->inject_toc_at_position( $updated_content, $toc_html, $insert_pos, $tag_pattern );
				}

				// 8. Khôi phục toàn bộ các khối <script>/<style>/<pre>/<svg> nguyên vẹn 100%.
				if ( ! empty( $protected_blocks ) ) {
					$updated_content = strtr( $updated_content, $protected_blocks );
				}

				return $updated_content;
			} finally {
				$this->processing_toc = false;
			}
		}

		/**
		 * Gỡ bỏ sạch placeholder shortcode Mục lục (kể cả thẻ <p> bao ngoài do wpautop sinh ra).
		 */
		private function strip_toc_placeholder( string $content ): string {
			$cleaned = preg_replace( '/<p>\s*' . preg_quote( self::TOC_PLACEHOLDER, '/' ) . '\s*<\/p>/i', '', $content );
			if ( is_string( $cleaned ) ) {
				$content = $cleaned;
			}
			return str_replace( self::TOC_PLACEHOLDER, '', $content );
		}

		/**
		 * Chèn khung Mục lục vào vị trí tự động đã cấu hình.
		 */
		private function inject_toc_at_position( string $content, string $toc_html, string $position, string $tag_pattern ): string {
			switch ( $position ) {
				case 'top':
					return $toc_html . $content;

				case 'after_first_paragraph':
					$pos = stripos( $content, '</p>' );
					if ( false !== $pos ) {
						return substr_replace( $content, '</p>' . $toc_html, $pos, 4 );
					}
					return $toc_html . $content;

				case 'after_first_heading':
					$result = preg_replace(
						'/(<(' . $tag_pattern . ')\b[^>]*>.*?<\/\2>)/is',
						'$1' . str_replace( array( '\\', '$' ), array( '\\\\', '\$' ), $toc_html ),
						$content,
						1
					);
					return is_string( $result ) ? $result : $toc_html . $content;

				case 'before_first_heading':
				default:
					$result = preg_replace(
						'/(<(' . $tag_pattern . ')\b[^>]*>)/is',
						str_replace( array( '\\', '$' ), array( '\\\\', '\$' ), $toc_html ) . '$1',
						$content,
						1
					);
					return is_string( $result ) ? $result : $toc_html . $content;
			}
		}

		/**
		 * Tạo HTML phân cấp chuẩn SEO + CSS nội tuyến siêu nhẹ cho khung Mục lục.
		 *
		 * @param array<int, array{level:int,text:string,id:string}> $headings Danh sách tiêu đề.
		 */
		private function build_toc_html( array $headings ): string {
			$title           = (string) $this->get_opt( 'toc_title', 'Nội dung chính' );
			$show_icon       = ! empty( $this->get_opt( 'toc_show_icon', 1 ) );
			$toggle_enabled  = ! empty( $this->get_opt( 'toc_toggle_enabled', 1 ) );
			$default_desktop = (string) $this->get_opt( 'toc_default_desktop', 'expanded' );
			$default_mobile  = (string) $this->get_opt( 'toc_default_mobile', 'collapsed' );
			$numbering       = (string) $this->get_opt( 'toc_numbering', 'hierarchical' );

			$css_block = '';
			if ( ! $this->toc_css_printed ) {
				$css_block             = $this->get_toc_inline_css();
				$this->toc_css_printed = true;
			}

			$classes = array(
				'ssb-toc-box',
				'ssb-toc-num-' . sanitize_html_class( $numbering ),
				'collapsed' === $default_desktop ? 'ssb-toc-desk-collapsed' : 'ssb-toc-desk-expanded',
				'collapsed' === $default_mobile ? 'ssb-toc-mob-collapsed' : 'ssb-toc-mob-expanded',
			);

			$icon_svg = '';
			if ( $show_icon ) {
				$icon_svg = '<svg class="ssb-toc-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line></svg>';
			}

			$toggle_btn = '';
			if ( $toggle_enabled ) {
				$initial_label = ( 'collapsed' === $default_desktop ) ? 'Hiện' : 'Ẩn';
				$toggle_btn    = '<button type="button" class="ssb-toc-toggle" aria-expanded="' . ( 'collapsed' === $default_desktop ? 'false' : 'true' ) . '">[<span class="ssb-toc-toggle-text">' . esc_html( $initial_label ) . '</span>]</button>';
			}

			// Xây dựng danh sách phân cấp hợp lệ 100% HTML5.
			$levels    = array_column( $headings, 'level' );
			$min_level = ! empty( $levels ) ? (int) min( $levels ) : 2;
			$counters  = array();
			$flat_idx  = 0;

			$list_html = '<ul class="ssb-toc-list">';
			$stack     = array();
			$first     = true;

			foreach ( $headings as $item ) {
				$flat_idx++;
				$level = (int) $item['level'];
				$depth = max( 0, $level - $min_level );

				// Tính toán chỉ số đánh số phân cấp (1. / 1.1. / 1.1.1.).
				for ( $d = 0; $d < $depth; $d++ ) {
					if ( ! isset( $counters[ $d ] ) || $counters[ $d ] < 1 ) {
						$counters[ $d ] = 1;
					}
				}
				$counters[ $depth ] = isset( $counters[ $depth ] ) ? ( $counters[ $depth ] + 1 ) : 1;
				foreach ( array_keys( $counters ) as $k ) {
					if ( $k > $depth ) {
						unset( $counters[ $k ] );
					}
				}

				if ( $first ) {
					$stack[] = $level;
					$first   = false;
				} else {
					$top = end( $stack );
					if ( $level > $top ) {
						$list_html .= '<ul class="ssb-toc-sublist">';
						$stack[]    = $level;
					} elseif ( $level === $top ) {
						$list_html .= '</li>';
					} else {
						while ( count( $stack ) > 1 && end( $stack ) > $level ) {
							array_pop( $stack );
							$list_html .= '</li></ul>';
						}
						if ( $level > end( $stack ) ) {
							$list_html .= '<ul class="ssb-toc-sublist">';
							$stack[]    = $level;
						} else {
							$list_html .= '</li>';
							if ( end( $stack ) > $level ) {
								$stack[ count( $stack ) - 1 ] = $level;
							}
						}
					}
				}

				$prefix_html = '';
				if ( 'hierarchical' === $numbering ) {
					$parts = array();
					for ( $d = 0; $d <= $depth; $d++ ) {
						$parts[] = (int) ( $counters[ $d ] ?? 1 );
					}
					$prefix_html = '<span class="ssb-toc-num">' . esc_html( implode( '.', $parts ) . '.' ) . '</span> ';
				} elseif ( 'decimal' === $numbering ) {
					$prefix_html = '<span class="ssb-toc-num">' . esc_html( $flat_idx . '.' ) . '</span> ';
				}

				$list_html .= '<li class="ssb-toc-item ssb-toc-lv-' . $level . '">';
				$list_html .= '<a class="ssb-toc-link" href="#' . esc_attr( $item['id'] ) . '">' . $prefix_html . '<span class="ssb-toc-text">' . esc_html( $item['text'] ) . '</span></a>';
			}

			while ( count( $stack ) > 1 ) {
				array_pop( $stack );
				$list_html .= '</li></ul>';
			}
			if ( ! empty( $stack ) ) {
				$list_html .= '</li>';
			}
			$list_html .= '</ul>';

			$html  = $css_block;
			$html .= '<nav class="' . esc_attr( implode( ' ', $classes ) ) . '" aria-label="' . esc_attr( $title ) . '" data-desktop="' . esc_attr( $default_desktop ) . '" data-mobile="' . esc_attr( $default_mobile ) . '">';
			$html .= '<div class="ssb-toc-header">';
			$html .= '<p class="ssb-toc-title">' . $icon_svg . '<span>' . esc_html( $title ) . '</span></p>';
			$html .= $toggle_btn;
			$html .= '</div>';
			$html .= '<div class="ssb-toc-body">' . $list_html . '</div>';
			$html .= '</nav>';

			return $html;
		}

		/**
		 * CSS3 nội tuyến siêu nhẹ cho Mục lục (giữ nguyên font inherit của theme, không tải font ngoài).
		 */
		private function get_toc_inline_css(): string {
			$width_mode   = (string) $this->get_opt( 'toc_width_mode', 'full' );
			$width_custom = trim( (string) $this->get_opt( 'toc_width_custom', '420px' ) );
			$radius       = max( 0, min( 40, (int) $this->get_opt( 'toc_border_radius', 8 ) ) );
			$font_size    = trim( (string) $this->get_opt( 'toc_font_size', '15px' ) );
			$bg           = sanitize_hex_color( (string) $this->get_opt( 'toc_color_bg', '#f8fafc' ) ) ?: '#f8fafc';
			$border       = sanitize_hex_color( (string) $this->get_opt( 'toc_color_border', '#cbd5e1' ) ) ?: '#cbd5e1';
			$title_color  = sanitize_hex_color( (string) $this->get_opt( 'toc_color_title', '#0f172a' ) ) ?: '#0f172a';
			$link_color   = sanitize_hex_color( (string) $this->get_opt( 'toc_color_link', '#334155' ) ) ?: '#334155';
			$hover_color  = sanitize_hex_color( (string) $this->get_opt( 'toc_color_hover', '#0284c7' ) ) ?: '#0284c7';
			$offset       = max( 0, min( 400, (int) $this->get_opt( 'toc_scroll_offset', 90 ) ) );

			if ( ! preg_match( '/^\d+(\.\d+)?(px|%|em|rem)$/', $font_size ) ) {
				$font_size = '15px';
			}

			if ( 'auto' === $width_mode ) {
				$width_rule = 'display:table;width:auto;min-width:260px;max-width:100%;';
			} elseif ( 'custom' === $width_mode && preg_match( '/^\d+(\.\d+)?(px|%|vw|rem)$/', $width_custom ) ) {
				$width_rule = 'display:block;width:' . $width_custom . ';max-width:100%;';
			} else {
				$width_rule = 'display:block;width:100%;';
			}

			$css = '
				.ssb-toc-box{font-family:inherit;box-sizing:border-box;margin:1.25em 0;padding:14px 18px;background:' . $bg . ';border:1px solid ' . $border . ';border-radius:' . $radius . 'px;font-size:' . $font_size . ';line-height:1.55;' . $width_rule . '}
				.ssb-toc-header{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0}
				.ssb-toc-title{display:inline-flex;align-items:center;gap:8px;margin:0!important;padding:0;font-weight:700;font-size:1.06em;color:' . $title_color . ';line-height:1.35}
				.ssb-toc-icon{flex-shrink:0;color:' . $title_color . '}
				.ssb-toc-toggle{font-family:inherit;background:transparent!important;border:0!important;padding:2px 4px!important;margin:0!important;cursor:pointer;font-size:.88em;font-weight:600;color:' . $link_color . ';line-height:1.2;min-height:auto;text-transform:none;letter-spacing:0;box-shadow:none!important}
				.ssb-toc-toggle:hover{color:' . $hover_color . '}
				.ssb-toc-body{margin-top:10px;padding-top:10px;border-top:1px solid ' . $border . '}
				.ssb-toc-box.is-collapsed .ssb-toc-body{display:none}
				.ssb-toc-box:not(.ssb-toc-ready).ssb-toc-desk-collapsed .ssb-toc-body{display:none}
				@media (max-width:767px){
					.ssb-toc-box:not(.ssb-toc-ready).ssb-toc-mob-collapsed .ssb-toc-body{display:none}
					.ssb-toc-box:not(.ssb-toc-ready).ssb-toc-mob-expanded .ssb-toc-body{display:block}
				}
				.ssb-toc-list,.ssb-toc-sublist{margin:0!important;padding:0!important;list-style:none!important}
				.ssb-toc-sublist{padding-left:18px!important;margin-top:4px!important}
				.ssb-toc-item{margin:0 0 5px 0!important;padding:0!important;list-style:none!important}
				.ssb-toc-item:last-child{margin-bottom:0!important}
				.ssb-toc-num-disc .ssb-toc-list{padding-left:18px!important}
				.ssb-toc-num-disc .ssb-toc-item{list-style:disc!important}
				.ssb-toc-num-disc .ssb-toc-sublist .ssb-toc-item{list-style:circle!important}
				.ssb-toc-link{color:' . $link_color . ';text-decoration:none;transition:color .15s ease;display:inline-block}
				.ssb-toc-link:hover,.ssb-toc-link:focus{color:' . $hover_color . ';text-decoration:underline}
				.ssb-toc-num{font-weight:600;opacity:.88}
				h2[id],h3[id],h4[id],h5[id]{scroll-margin-top:' . $offset . 'px}
			';

			$minified = (string) preg_replace( '/\s+/', ' ', trim( $css ) );
			return '<style id="sumstore-cb-toc-css">' . $minified . '</style>';
		}

		/**
		 * Vanilla JS nội tuyến siêu nhẹ cho Đóng/Mở Desktop-Mobile và Cuộn mượt bù trừ Sticky Header Flatsome.
		 */
		public function output_toc_inline_script(): void {
			if ( ! $this->toc_rendered_on_page || is_admin() || $this->is_rest_request() ) {
				return;
			}

			$offset = max( 0, min( 400, (int) $this->get_opt( 'toc_scroll_offset', 90 ) ) );
			?>
			<script id="sumstore-cb-toc-js">
			(function(){
				var offset = <?php echo (int) $offset; ?>;
				var isMobile = window.matchMedia && window.matchMedia('(max-width: 767px)').matches;
				var boxes = document.querySelectorAll('.ssb-toc-box');
				if (!boxes.length) return;

				function setState(box, collapsed) {
					if (collapsed) {
						box.classList.add('is-collapsed');
					} else {
						box.classList.remove('is-collapsed');
					}
					var btn = box.querySelector('.ssb-toc-toggle');
					if (btn) {
						btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
						var txt = btn.querySelector('.ssb-toc-toggle-text');
						if (txt) txt.textContent = collapsed ? 'Hiện' : 'Ẩn';
					}
				}

				for (var i = 0; i < boxes.length; i++) {
					(function(box){
						var mode = isMobile ? box.getAttribute('data-mobile') : box.getAttribute('data-desktop');
						setState(box, mode === 'collapsed');
						box.classList.add('ssb-toc-ready');

						var btn = box.querySelector('.ssb-toc-toggle');
						if (btn) {
							btn.addEventListener('click', function(e){
								e.preventDefault();
								setState(box, !box.classList.contains('is-collapsed'));
							});
						}

						var links = box.querySelectorAll('a.ssb-toc-link');
						for (var j = 0; j < links.length; j++) {
							links[j].addEventListener('click', function(e){
								var href = this.getAttribute('href') || '';
								if (href.charAt(0) !== '#') return;
								var id = decodeURIComponent(href.slice(1));
								var target = document.getElementById(id);
								if (!target) return;
								e.preventDefault();
								var y = target.getBoundingClientRect().top + window.pageYOffset - offset;
								window.scrollTo({ top: Math.max(0, y), behavior: 'smooth' });
								if (window.history && window.history.pushState) {
									try { window.history.pushState(null, '', '#' + encodeURIComponent(id)); } catch (err) {}
								}
							});
						}
					})(boxes[i]);
				}
			})();
			</script>
			<?php
		}

		/* =========================================================================
		 * MODULE 3: TÌM KIẾM SKU MỞ RỘNG & ẨN DANH MỤC / SẢN PHẨM WOOCOMMERCE
		 * ========================================================================= */

		private function init_module_woocommerce_search_hide(): void {
			// 3.1 Tìm kiếm Sản phẩm Mở rộng & Mã SKU (bao gồm SKU biến thể + Flatsome AJAX Live Search).
			if ( ! empty( $this->get_opt( 'search_enabled' ) ) ) {
				add_filter( 'posts_search', array( $this, 'filter_smart_product_search' ), 50, 2 );
			}

			// 3.2 Ẩn Danh mục & Sản phẩm linh hoạt (truy cập URL trực tiếp vẫn 200 OK).
			if ( ! empty( $this->get_opt( 'hide_enabled' ) ) ) {
				add_action( 'pre_get_posts', array( $this, 'filter_hide_categories_and_products' ), 30 );
				add_filter( 'woocommerce_product_subcategories_args', array( $this, 'filter_hide_shop_subcategories' ), 30 );

				if ( ! empty( $this->get_opt( 'hide_in_widgets' ) ) ) {
					add_filter( 'woocommerce_product_categories_widget_args', array( $this, 'filter_hide_widget_categories' ), 30 );
					add_filter( 'woocommerce_product_categories_widget_dropdown_args', array( $this, 'filter_hide_widget_categories' ), 30 );
				}
			}
		}

		/**
		 * Kiểm tra WP_Query có đang thực hiện tìm kiếm Sản phẩm hay không (hỗ trợ cả Flatsome AJAX Live Search).
		 */
		private function is_product_search_query( \WP_Query $query ): bool {
			if ( $this->is_rest_request() ) {
				return false;
			}

			$search_term = $query->get( 's' );
			if ( ! is_string( $search_term ) || '' === trim( $search_term ) ) {
				return false;
			}

			$is_flatsome_ajax = $this->is_flatsome_ajax_search();

			if ( is_admin() && ! $is_flatsome_ajax ) {
				return false;
			}

			if ( ! $is_flatsome_ajax && ! $query->is_search() ) {
				return false;
			}

			$post_type = $query->get( 'post_type' );

			if ( 'product' === $post_type ) {
				return true;
			}
			if ( is_array( $post_type ) && in_array( 'product', $post_type, true ) ) {
				return true;
			}
			// Nếu tìm kiếm chung toàn trang trên site WooCommerce (post_type rỗng hoặc any).
			if ( ( '' === $post_type || 'any' === $post_type ) && class_exists( 'WooCommerce' ) && $query->is_main_query() ) {
				return true;
			}

			return false;
		}

		/**
		 * Truy vấn danh sách ID sản phẩm khớp SKU (cả đơn giản lẫn biến thể -> trả về ID sản phẩm cha) bằng SQL tối ưu index.
		 *
		 * @return array<int, int>
		 */
		private function lookup_product_ids_by_sku( string $term ): array {
			global $wpdb;

			$cache_key = 'sku_' . md5( $term );
			if ( isset( $this->search_id_cache[ $cache_key ] ) ) {
				return $this->search_id_cache[ $cache_key ];
			}

			$like = '%' . $wpdb->esc_like( $term ) . '%';

			// Truy vấn trực tiếp qua index meta_key='_sku', tự động quy đổi post_parent cho biến thể con.
			$sql = $wpdb->prepare(
				"SELECT DISTINCT CASE WHEN p.post_type = 'product_variation' THEN p.post_parent ELSE p.ID END AS product_id
				 FROM {$wpdb->postmeta} pm
				 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				 WHERE pm.meta_key = '_sku'
				   AND pm.meta_value LIKE %s
				   AND p.post_type IN ('product', 'product_variation')
				   AND p.post_status IN ('publish', 'private')
				 LIMIT 500",
				$like
			);

			$raw_ids = $wpdb->get_col( $sql );
			$ids     = is_array( $raw_ids ) ? array_values( array_unique( array_filter( array_map( 'absint', $raw_ids ) ) ) ) : array();

			$this->search_id_cache[ $cache_key ] = $ids;
			return $ids;
		}

		/**
		 * Truy vấn danh sách ID sản phẩm khớp tên Danh mục (product_cat) hoặc Từ khóa (product_tag).
		 *
		 * @param string             $term       Từ khóa tìm kiếm.
		 * @param array<int, string> $taxonomies Danh sách taxonomy cần tìm.
		 * @return array<int, int>
		 */
		private function lookup_product_ids_by_taxonomies( string $term, array $taxonomies ): array {
			global $wpdb;

			if ( empty( $taxonomies ) ) {
				return array();
			}

			$cache_key = 'tax_' . md5( $term . '|' . implode( ',', $taxonomies ) );
			if ( isset( $this->search_id_cache[ $cache_key ] ) ) {
				return $this->search_id_cache[ $cache_key ];
			}

			$like         = '%' . $wpdb->esc_like( $term ) . '%';
			$placeholders = implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) );
			$params       = array_merge( $taxonomies, array( $like ) );

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$sql = $wpdb->prepare(
				"SELECT DISTINCT tr.object_id
				 FROM {$wpdb->term_relationships} tr
				 INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
				 INNER JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
				 WHERE tt.taxonomy IN ({$placeholders})
				   AND t.name LIKE %s
				 LIMIT 500",
				...$params
			);

			$raw_ids = $wpdb->get_col( $sql );
			$ids     = is_array( $raw_ids ) ? array_values( array_unique( array_filter( array_map( 'absint', $raw_ids ) ) ) ) : array();

			$this->search_id_cache[ $cache_key ] = $ids;
			return $ids;
		}

		/**
		 * Bộ lọc posts_search tối ưu cho tìm kiếm sản phẩm (không dùng LEFT JOIN nặng trên wp_postmeta).
		 */
		public function filter_smart_product_search( string $search, \WP_Query $query ): string {
			global $wpdb;

			if ( '' === $search || ! $this->is_product_search_query( $query ) ) {
				return $search;
			}

			$raw_s = trim( (string) $query->get( 's' ) );
			if ( '' === $raw_s ) {
				return $search;
			}

			$search_sku     = ! empty( $this->get_opt( 'search_sku', 1 ) );
			$search_excerpt = ! empty( $this->get_opt( 'search_excerpt', 1 ) );
			$search_content = ! empty( $this->get_opt( 'search_content', 1 ) );
			$search_cat     = ! empty( $this->get_opt( 'search_cat', 1 ) );
			$search_tag     = ! empty( $this->get_opt( 'search_tag', 1 ) );

			$taxonomies = array();
			if ( $search_cat ) {
				$taxonomies[] = 'product_cat';
			}
			if ( $search_tag ) {
				$taxonomies[] = 'product_tag';
			}

			// Kiểm tra khớp nguyên cụm cho SKU trước (rất phổ biến với mã SKU có dấu gạch/khoảng trắng).
			$full_sku_ids = $search_sku ? $this->lookup_product_ids_by_sku( $raw_s ) : array();
			$full_tax_ids = ! empty( $taxonomies ) ? $this->lookup_product_ids_by_taxonomies( $raw_s, $taxonomies ) : array();

			// Lấy danh sách các token từ khóa theo chuẩn WordPress.
			$search_terms = $query->get( 'search_terms' );
			if ( ! is_array( $search_terms ) || empty( $search_terms ) ) {
				$search_terms = array( $raw_s );
			}

			$and_clauses = array();
			foreach ( $search_terms as $token ) {
				$token = trim( (string) $token );
				if ( '' === $token ) {
					continue;
				}

				$like       = '%' . $wpdb->esc_like( $token ) . '%';
				$or_parts   = array();
				$or_parts[] = $wpdb->prepare( "({$wpdb->posts}.post_title LIKE %s)", $like );

				if ( $search_excerpt ) {
					$or_parts[] = $wpdb->prepare( "({$wpdb->posts}.post_excerpt LIKE %s)", $like );
				}
				if ( $search_content ) {
					$or_parts[] = $wpdb->prepare( "({$wpdb->posts}.post_content LIKE %s)", $like );
				}

				$matched_ids = array();
				if ( $search_sku ) {
					$matched_ids = array_merge( $matched_ids, $this->lookup_product_ids_by_sku( $token ) );
				}
				if ( ! empty( $taxonomies ) ) {
					$matched_ids = array_merge( $matched_ids, $this->lookup_product_ids_by_taxonomies( $token, $taxonomies ) );
				}

				$matched_ids = array_values( array_unique( array_filter( array_map( 'absint', $matched_ids ) ) ) );
				if ( ! empty( $matched_ids ) ) {
					$or_parts[] = "({$wpdb->posts}.ID IN (" . implode( ',', $matched_ids ) . '))';
				}

				$and_clauses[] = '(' . implode( ' OR ', $or_parts ) . ')';
			}

			if ( empty( $and_clauses ) ) {
				return $search;
			}

			$combined = '(' . implode( ' AND ', $and_clauses ) . ')';

			// Nếu cụm đầy đủ khớp SKU hoặc tên Danh mục/Tag (ví dụ: "Giày chạy bộ" hoặc "SKU 123"), ưu tiên cho phép khớp ngay.
			$direct_ids = array_values( array_unique( array_merge( $full_sku_ids, $full_tax_ids ) ) );
			if ( ! empty( $direct_ids ) ) {
				$combined = '(' . $combined . " OR ({$wpdb->posts}.ID IN (" . implode( ',', $direct_ids ) . ')))';
			}

			$new_search = ' AND ' . $combined;

			if ( ! is_user_logged_in() ) {
				$new_search .= " AND ({$wpdb->posts}.post_password = '') ";
			}

			return $new_search;
		}

		/**
		 * Lấy danh sách ID danh mục sản phẩm cần ẩn đã chuẩn hóa.
		 *
		 * @return array<int, int>
		 */
		private function get_hidden_category_ids(): array {
			$cats = $this->get_opt( 'hide_categories', array() );
			if ( ! is_array( $cats ) ) {
				return array();
			}
			return array_values( array_unique( array_filter( array_map( 'absint', $cats ) ) ) );
		}

		/**
		 * Lấy danh sách ID sản phẩm lẻ cần ẩn đã chuẩn hóa.
		 *
		 * @return array<int, int>
		 */
		private function get_hidden_product_ids(): array {
			$raw = (string) $this->get_opt( 'hide_product_ids', '' );
			if ( '' === trim( $raw ) ) {
				return array();
			}
			$parts = preg_split( '/[\s,;]+/', $raw );
			if ( ! is_array( $parts ) ) {
				return array();
			}
			return array_values( array_unique( array_filter( array_map( 'absint', $parts ) ) ) );
		}

		/**
		 * Ẩn danh mục & sản phẩm lẻ theo phạm vi cấu hình (Shop / Search / Archive), giữ 100% URL truy cập trực tiếp.
		 */
		public function filter_hide_categories_and_products( \WP_Query $query ): void {
			if ( $this->is_rest_request() || ! class_exists( 'WooCommerce' ) ) {
				return;
			}

			$is_flatsome_ajax = $this->is_flatsome_ajax_search();

			if ( is_admin() && ! $is_flatsome_ajax ) {
				return;
			}

			// Tuyệt đối không can thiệp trang chi tiết sản phẩm / bài viết trực tiếp (đảm bảo Google Shopping & link trực tiếp không 404).
			if ( $query->is_singular() ) {
				return;
			}

			$hidden_cats     = $this->get_hidden_category_ids();
			$hidden_products = $this->get_hidden_product_ids();

			if ( empty( $hidden_cats ) && empty( $hidden_products ) ) {
				return;
			}

			$is_search_ctx = $is_flatsome_ajax || ( $query->is_main_query() && $query->is_search() );
			$is_shop_ctx   = $query->is_main_query()
				&& ! $query->is_search()
				&& ! $query->is_tax( 'product_cat' )
				&& ( ( function_exists( 'is_shop' ) && $query->is_post_type_archive( 'product' ) ) || ( (int) $query->get( 'page_id' ) > 0 && function_exists( 'wc_get_page_id' ) && (int) $query->get( 'page_id' ) === (int) wc_get_page_id( 'shop' ) ) );
			$is_tax_ctx    = $query->is_main_query() && ( $query->is_tax( 'product_cat' ) || $query->is_tax( 'product_tag' ) );

			$hide_in_shop   = ! empty( $this->get_opt( 'hide_in_shop', 1 ) );
			$hide_in_search = ! empty( $this->get_opt( 'hide_in_search', 1 ) );

			// 1. Ẩn Danh mục khỏi Shop / Tìm kiếm (KHÔNG ẩn khi truy cập thẳng URL danh mục đó).
			if ( ! empty( $hidden_cats ) ) {
				$should_hide_cats = ( $is_shop_ctx && $hide_in_shop ) || ( $is_search_ctx && $hide_in_search );
				if ( $should_hide_cats ) {
					$tax_query = $query->get( 'tax_query' );
					if ( ! is_array( $tax_query ) ) {
						$tax_query = array();
					}
					$tax_query[] = array(
						'taxonomy' => 'product_cat',
						'field'    => 'term_id',
						'terms'    => $hidden_cats,
						'operator' => 'NOT IN',
					);
					$query->set( 'tax_query', $tax_query );
				}
			}

			// 2. Ẩn ID sản phẩm lẻ khỏi Cửa hàng / Danh mục / Tìm kiếm (truy cập thẳng link sản phẩm vẫn mua bình thường).
			if ( ! empty( $hidden_products ) ) {
				$should_hide_prods = ( $is_shop_ctx && $hide_in_shop ) || ( $is_search_ctx && $hide_in_search ) || $is_tax_ctx;
				if ( $should_hide_prods ) {
					$existing_not_in = $query->get( 'post__not_in' );
					if ( ! is_array( $existing_not_in ) ) {
						$existing_not_in = array();
					}
					$merged = array_values( array_unique( array_merge( array_map( 'absint', $existing_not_in ), $hidden_products ) ) );
					$query->set( 'post__not_in', $merged );
				}
			}
		}

		/**
		 * Ẩn các ô danh mục con trên trang Cửa hàng chính khi WooCommerce bật chế độ hiển thị Danh mục trên trang Shop.
		 *
		 * @param array<string, mixed> $args Tham số get_terms của WooCommerce.
		 * @return array<string, mixed>
		 */
		public function filter_hide_shop_subcategories( array $args ): array {
			if ( empty( $this->get_opt( 'hide_in_shop', 1 ) ) ) {
				return $args;
			}
			if ( ! function_exists( 'is_shop' ) || ! is_shop() ) {
				return $args;
			}
			return $this->merge_exclude_term_ids( $args );
		}

		/**
		 * Ẩn danh mục khỏi Widget danh mục sản phẩm WooCommerce.
		 *
		 * @param array<string, mixed> $args Tham số widget.
		 * @return array<string, mixed>
		 */
		public function filter_hide_widget_categories( array $args ): array {
			return $this->merge_exclude_term_ids( $args );
		}

		/**
		 * Gộp danh sách ID danh mục ẩn vào tham số exclude của get_terms / wp_list_categories.
		 *
		 * @param array<string, mixed> $args Tham số mảng.
		 * @return array<string, mixed>
		 */
		private function merge_exclude_term_ids( array $args ): array {
			$hidden_cats = $this->get_hidden_category_ids();
			if ( empty( $hidden_cats ) ) {
				return $args;
			}

			$existing = array();
			if ( isset( $args['exclude'] ) ) {
				if ( is_array( $args['exclude'] ) ) {
					$existing = array_map( 'absint', $args['exclude'] );
				} elseif ( is_string( $args['exclude'] ) && '' !== trim( $args['exclude'] ) ) {
					$existing = array_map( 'absint', explode( ',', $args['exclude'] ) );
				}
			}

			$args['exclude'] = array_values( array_unique( array_filter( array_merge( $existing, $hidden_cats ) ) ) );
			return $args;
		}

		/* =========================================================================
		 * MODULE 4: TRANG CẢM ƠN (THANK YOU PRO + VIETQR) & EMAIL CẢM ƠN HTML
		 * ========================================================================= */

		private function init_module_thankyou_email(): void {
			if ( ! empty( $this->get_opt( 'ty_enabled' ) ) ) {
				add_filter( 'body_class', array( $this, 'add_thankyou_body_class' ) );
				add_action( 'woocommerce_before_thankyou', array( $this, 'render_custom_thankyou_page' ), 5 );
			}

			if ( ! empty( $this->get_opt( 'ty_email_enabled' ) ) ) {
				add_action( 'woocommerce_checkout_order_processed', array( $this, 'trigger_thankyou_email_on_order' ), 20, 1 );
				add_action( 'woocommerce_thankyou', array( $this, 'trigger_thankyou_email_on_order' ), 20, 1 );

				if ( ! empty( $this->get_opt( 'ty_email_disable_wc_default' ) ) ) {
					add_filter( 'woocommerce_email_enabled_customer_processing_order', '__return_false', 99 );
					add_filter( 'woocommerce_email_enabled_customer_on_hold_order', '__return_false', 99 );
				}
			}
		}

		/**
		 * Gắn class body riêng cho trang Order Received (Thank You) để ẩn khung mặc định gọn gàng mà không cản hook Tracking.
		 *
		 * @param array<int, string> $classes Danh sách class body.
		 * @return array<int, string>
		 */
		public function add_thankyou_body_class( array $classes ): array {
			if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' ) ) {
				$classes[] = 'ssb-custom-thankyou';
			}
			return $classes;
		}

		/**
		 * Thay thế các thẻ động {customer_name}, {order_number}, {order_total}, {site_name}, ...
		 *
		 * @param string              $template Chuỗi mẫu.
		 * @param array<string,mixed> $vars     Biến thay thế.
		 */
		private function replace_ty_placeholders( string $template, array $vars ): string {
			$map = array(
				'{customer_name}'  => (string) ( $vars['customer_name'] ?? 'Quý khách' ),
				'{order_number}'   => (string) ( $vars['order_number'] ?? '' ),
				'{order_total}'    => (string) ( $vars['order_total'] ?? '' ),
				'{order_date}'     => (string) ( $vars['order_date'] ?? '' ),
				'{payment_method}' => (string) ( $vars['payment_method'] ?? '' ),
				'{site_name}'      => (string) ( $vars['site_name'] ?? get_bloginfo( 'name' ) ),
				'{coupon_code}'    => (string) $this->get_opt( 'ty_coupon_code', '' ),
				'{hotline}'        => (string) $this->get_opt( 'ty_hotline', '' ),
				'{zalo_url}'       => (string) $this->get_opt( 'ty_zalo_url', '' ),
			);
			return strtr( $template, $map );
		}

		/**
		 * Lấy danh sách ngân hàng hỗ trợ VietQR phổ biến tại Việt Nam.
		 *
		 * @return array<string, string>
		 */
		public static function get_vietqr_banks(): array {
			return array(
				'MB'        => 'MB Bank (Quân Đội)',
				'VCB'       => 'Vietcombank',
				'TCB'       => 'Techcombank',
				'ACB'       => 'ACB (Á Châu)',
				'BIDV'      => 'BIDV',
				'ICB'       => 'VietinBank',
				'TPB'       => 'TPBank',
				'VPB'       => 'VPBank',
				'VIB'       => 'VIB',
				'STB'       => 'Sacombank',
				'SHB'       => 'SHB',
				'HDB'       => 'HDBank',
				'OCB'       => 'OCB',
				'MSB'       => 'MSB',
				'AGRIBANK'  => 'Agribank',
				'SCB'       => 'SCB',
			);
		}

		/**
		 * Render giao diện Trang Cảm Ơn cao cấp đồng bộ màu thương hiệu SumStore & Flatsome (100% HPOS, 0 jQuery).
		 */
		public function render_custom_thankyou_page( int $order_id ): void {
			if ( is_admin() || $this->is_rest_request() || ! function_exists( 'wc_get_order' ) ) {
				return;
			}

			$order = wc_get_order( $order_id );
			if ( ! ( $order instanceof \WC_Order ) ) {
				return;
			}

			// Nếu đơn thanh toán thất bại, giữ nguyên thông báo lỗi mặc định của WooCommerce để khách thanh toán lại.
			if ( $order->has_status( 'failed' ) ) {
				return;
			}

			$primary      = sanitize_hex_color( (string) $this->get_opt( 'ty_primary_color', '#00779e' ) ) ?: '#00779e';
			$accent       = sanitize_hex_color( (string) $this->get_opt( 'ty_accent_color', '#f26522' ) ) ?: '#f26522';
			$show_stepper = ! empty( $this->get_opt( 'ty_show_stepper', 1 ) );
			$hotline      = trim( (string) $this->get_opt( 'ty_hotline', '' ) );
			$zalo_url     = trim( (string) $this->get_opt( 'ty_zalo_url', '' ) );
			$shop_btn_txt = trim( (string) $this->get_opt( 'ty_shop_btn_text', 'Tiếp tục mua sắm' ) );
			$coupon_on    = ! empty( $this->get_opt( 'ty_coupon_enabled' ) );
			$coupon_code  = trim( (string) $this->get_opt( 'ty_coupon_code', '' ) );
			$coupon_desc  = trim( (string) $this->get_opt( 'ty_coupon_desc', '' ) );

			$customer_name = trim( $order->get_formatted_billing_full_name() );
			if ( '' === $customer_name ) {
				$customer_name = 'Quý khách';
			}

			$order_number   = (string) $order->get_order_number();
			$order_date_obj = $order->get_date_created();
			$order_date     = $order_date_obj ? $order_date_obj->date_i18n( 'd/m/Y H:i' ) : wp_date( 'd/m/Y H:i' );
			$payment_title  = (string) $order->get_payment_method_title();
			$payment_method = (string) $order->get_payment_method();
			$total_raw      = (float) $order->get_total();
			$total_html     = $order->get_formatted_order_total();
			$total_plain    = wp_strip_all_tags( html_entity_decode( $total_html, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );

			$vars = array(
				'customer_name'  => $customer_name,
				'order_number'   => $order_number,
				'order_total'    => $total_plain,
				'order_date'     => $order_date,
				'payment_method' => $payment_title,
				'site_name'      => get_bloginfo( 'name' ),
			);

			$heading    = $this->replace_ty_placeholders( (string) $this->get_opt( 'ty_heading', 'Cảm ơn {customer_name}! Đơn hàng #{order_number} đã hoàn tất' ), $vars );
			$subheading = $this->replace_ty_placeholders( (string) $this->get_opt( 'ty_subheading', '' ), $vars );

			// Kiểm tra hiển thị khối chuyển khoản + mã VietQR tự động khi khách chọn BACS.
			$bank_qr_on   = ! empty( $this->get_opt( 'ty_bank_qr_enabled', 1 ) );
			$bank_id      = trim( (string) $this->get_opt( 'ty_bank_id', 'MB' ) );
			$bank_account = trim( (string) $this->get_opt( 'ty_bank_account', '' ) );
			$bank_holder  = trim( (string) $this->get_opt( 'ty_bank_holder', '' ) );
			$bank_prefix  = trim( (string) $this->get_opt( 'ty_bank_memo_prefix', 'SUMSTORE' ) );
			$show_bank_qr = $bank_qr_on && 'bacs' === $payment_method && '' !== $bank_account;
			$bank_memo    = trim( $bank_prefix . ' ' . $order_number );
			$bank_list    = self::get_vietqr_banks();
			$bank_label   = $bank_list[ $bank_id ] ?? $bank_id;

			$vietqr_url = '';
			if ( $show_bank_qr ) {
				$vietqr_url = sprintf(
					'https://img.vietqr.io/image/%s-%s-compact2.png?amount=%d&addInfo=%s&accountName=%s',
					rawurlencode( $bank_id ),
					rawurlencode( preg_replace( '/\s+/', '', $bank_account ) ?: $bank_account ),
					(int) round( $total_raw ),
					rawurlencode( $bank_memo ),
					rawurlencode( $bank_holder )
				);
			}

			$billing_phone = trim( (string) $order->get_billing_phone() );
			$billing_email = trim( (string) $order->get_billing_email() );
			$address_html  = $order->get_formatted_shipping_address();
			if ( '' === trim( (string) $address_html ) ) {
				$address_html = $order->get_formatted_billing_address();
			}
			$customer_note = trim( (string) $order->get_customer_note() );
			$shop_url      = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
			$myaccount_url = function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( 'orders' ) : '';
			$hotline_tel   = preg_replace( '/[^0-9+]/', '', $hotline ) ?: $hotline;
			?>
			<style id="sumstore-cb-thankyou-css">
				.ssb-ty-wrap ~ .large-7.col,
				.ssb-ty-wrap ~ .large-5.col,
				.ssb-ty-wrap ~ .woocommerce-thankyou-order-received,
				.ssb-ty-wrap ~ .woocommerce-order-overview,
				.ssb-ty-wrap ~ .woocommerce-order-details,
				.ssb-ty-wrap ~ .woocommerce-customer-details,
				.ssb-ty-wrap ~ .woocommerce-bacs-bank-details,
				.ssb-ty-wrap ~ .woocommerce-notice:not(.woocommerce-error),
				.ssb-ty-wrap ~ p:not(.ssb-ty-keep),
				.ssb-ty-wrap ~ .row:not(.ssb-ty-keep),
				body.ssb-custom-thankyou .woocommerce-order > .woocommerce-thankyou-order-received,
				body.ssb-custom-thankyou .woocommerce-order > .woocommerce-order-overview,
				body.ssb-custom-thankyou .woocommerce-order > .woocommerce-order-details,
				body.ssb-custom-thankyou .woocommerce-order > .woocommerce-customer-details,
				body.ssb-custom-thankyou .woocommerce-order > .woocommerce-bacs-bank-details,
				body.ssb-custom-thankyou .woocommerce-order > p:not(.ssb-ty-keep),
				body.ssb-custom-thankyou .woocommerce-order > .row:not(.ssb-ty-keep),
				body.ssb-custom-thankyou .woocommerce-order-details,
				body.ssb-custom-thankyou .woocommerce-customer-details,
				body.ssb-custom-thankyou .woocommerce-thankyou-order-received,
				body.ssb-custom-thankyou .woocommerce-order-overview,
				body.ssb-custom-thankyou .woocommerce-bacs-bank-details,
				body.ssb-custom-thankyou .woocommerce > .row:has(> .ssb-ty-wrap) > .large-7.col,
				body.ssb-custom-thankyou .woocommerce > .row:has(> .ssb-ty-wrap) > .large-5.col {
					display: none !important;
				}
				.ssb-ty-wrap{font-family:inherit;width:100%;flex:0 0 100%;max-width:1120px;margin:10px auto 40px;color:#1e293b;box-sizing:border-box}
				.ssb-ty-wrap *{box-sizing:border-box}
				.ssb-ty-hero{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:30px 26px;text-align:center;box-shadow:0 8px 30px rgba(15,23,42,.05);margin-bottom:22px;position:relative;overflow:hidden}
				.ssb-ty-hero::before{content:"";position:absolute;top:0;left:0;right:0;height:4px;background:linear-gradient(90deg,<?php echo esc_attr( $primary ); ?>,<?php echo esc_attr( $accent ); ?>)}
				.ssb-ty-check{width:64px;height:64px;border-radius:50%;background:<?php echo esc_attr( $primary ); ?>14;color:<?php echo esc_attr( $primary ); ?>;display:inline-flex;align-items:center;justify-content:center;margin-bottom:14px;animation:ssbPop .4s cubic-bezier(.16,1,.3,1)}
				@keyframes ssbPop{0%{transform:scale(.75);opacity:0}100%{transform:scale(1);opacity:1}}
				.ssb-ty-hero h1{margin:0 0 8px;font-size:clamp(20px,2.8vw,27px);font-weight:700;color:#0f172a;line-height:1.3}
				.ssb-ty-hero p{margin:0 auto;max-width:650px;font-size:15px;color:#475569;line-height:1.6}
				.ssb-ty-stepper{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;max-width:780px;margin:24px auto 0;padding-top:20px;border-top:1px solid #f1f5f9}
				.ssb-ty-step{display:flex;flex-direction:column;align-items:center;gap:6px;font-size:12.5px;color:#64748b;position:relative}
				.ssb-ty-step-dot{width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:12px;background:#f1f5f9;color:#64748b;border:1px solid #cbd5e1}
				.ssb-ty-step.is-done .ssb-ty-step-dot{background:<?php echo esc_attr( $primary ); ?>;color:#fff;border-color:<?php echo esc_attr( $primary ); ?>}
				.ssb-ty-step.is-done{color:#0f172a;font-weight:600}
				.ssb-ty-grid{display:grid;grid-template-columns:1.35fr 0.9fr;gap:22px;align-items:start}
				.ssb-ty-card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:22px 24px;margin-bottom:20px;box-shadow:0 2px 10px rgba(15,23,42,.03)}
				.ssb-ty-card:last-child{margin-bottom:0}
				.ssb-ty-card-title{margin:0 0 16px;font-size:15.5px;font-weight:700;color:<?php echo esc_attr( $primary ); ?>;text-transform:uppercase;letter-spacing:.02em;padding-bottom:10px;border-bottom:1px solid #f1f5f9}
				.ssb-ty-meta-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:14px}
				.ssb-ty-meta-box{background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:12px 14px}
				.ssb-ty-meta-label{font-size:12px;color:#64748b;margin-bottom:4px}
				.ssb-ty-meta-val{font-size:14.5px;font-weight:700;color:#0f172a}
				.ssb-ty-meta-val.is-price{color:<?php echo esc_attr( $accent ); ?>;font-size:17px}
				.ssb-ty-qr-layout{display:grid;grid-template-columns:210px 1fr;gap:20px;align-items:center}
				.ssb-ty-qr-img{width:100%;max-width:210px;border-radius:10px;border:1px solid #e2e8f0;background:#fff;padding:6px;display:block;margin:0 auto}
				.ssb-ty-bank-rows{display:flex;flex-direction:column;gap:10px}
				.ssb-ty-bank-row{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:9px 12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;font-size:13.5px}
				.ssb-ty-bank-row span{color:#64748b}
				.ssb-ty-bank-row strong{color:#0f172a;font-weight:700}
				.ssb-ty-copy-btn{font-family:inherit;background:#fff!important;border:1px solid #cbd5e1!important;color:<?php echo esc_attr( $primary ); ?>!important;border-radius:6px!important;padding:4px 10px!important;font-size:12px!important;font-weight:600!important;cursor:pointer;margin:0!important;min-height:auto!important;line-height:1.3!important;text-transform:none!important;letter-spacing:0!important}
				.ssb-ty-copy-btn:hover{border-color:<?php echo esc_attr( $primary ); ?>!important;background:<?php echo esc_attr( $primary ); ?>0d!important}
				.ssb-ty-items{display:flex;flex-direction:column;gap:12px}
				.ssb-ty-item{display:flex;align-items:center;gap:14px;padding-bottom:12px;border-bottom:1px solid #f1f5f9}
				.ssb-ty-item:last-child{padding-bottom:0;border-bottom:0}
				.ssb-ty-thumb{width:58px;height:58px;border-radius:8px;overflow:hidden;border:1px solid #e2e8f0;flex-shrink:0;background:#f8fafc}
				.ssb-ty-thumb img{width:100%;height:100%;object-fit:cover;display:block;margin:0}
				.ssb-ty-item-info{flex:1;min-width:0}
				.ssb-ty-item-name{font-size:14px;font-weight:600;color:#0f172a;line-height:1.4}
				.ssb-ty-item-meta{font-size:12.5px;color:#64748b;margin-top:2px}
				.ssb-ty-item-price{font-weight:700;color:<?php echo esc_attr( $accent ); ?>;font-size:14.5px;white-space:nowrap}
				.ssb-ty-totals{margin-top:16px;padding-top:14px;border-top:1px solid #e2e8f0;display:flex;flex-direction:column;gap:8px;font-size:14px}
				.ssb-ty-tot-row{display:flex;justify-content:space-between;color:#475569}
				.ssb-ty-tot-row.is-grand{padding-top:10px;margin-top:4px;border-top:1px dashed #cbd5e1;font-size:16.5px;font-weight:700;color:#0f172a}
				.ssb-ty-tot-row.is-grand strong{color:<?php echo esc_attr( $accent ); ?>}
				.ssb-ty-info-list{display:flex;flex-direction:column;gap:10px;font-size:14px;color:#334155;line-height:1.55}
				.ssb-ty-info-list strong{color:#0f172a}
				.ssb-ty-coupon{border:2px dashed <?php echo esc_attr( $primary ); ?>;background:<?php echo esc_attr( $primary ); ?>0a;border-radius:12px;padding:16px 18px;margin-bottom:20px}
				.ssb-ty-coupon-top{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:6px}
				.ssb-ty-coupon-code{font-family:ui-monospace,monospace;font-size:16px;font-weight:800;letter-spacing:.05em;color:<?php echo esc_attr( $primary ); ?>;background:#fff;padding:4px 10px;border-radius:6px;border:1px solid <?php echo esc_attr( $primary ); ?>40}
				.ssb-ty-coupon p{margin:0;font-size:13px;color:#334155}
				.ssb-ty-actions{display:flex;flex-direction:column;gap:10px}
				.ssb-ty-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;width:100%;padding:12px 18px;border-radius:9px;font-size:14px;font-weight:700;text-decoration:none!important;transition:opacity .15s ease,transform .1s ease;text-align:center}
				.ssb-ty-btn:hover{opacity:.92}
				.ssb-ty-btn-primary{background:<?php echo esc_attr( $primary ); ?>;color:#fff!important}
				.ssb-ty-btn-accent{background:<?php echo esc_attr( $accent ); ?>;color:#fff!important}
				.ssb-ty-btn-outline{background:#fff;color:#0f172a!important;border:1px solid #cbd5e1}
				@media (max-width:860px){
					.ssb-ty-grid{grid-template-columns:1fr}
					.ssb-ty-qr-layout{grid-template-columns:1fr;text-align:center}
					.ssb-ty-stepper{grid-template-columns:repeat(2,1fr);gap:14px}
				}
				@media (max-width:520px){
					.ssb-ty-meta-grid{grid-template-columns:1fr}
					.ssb-ty-hero{padding:22px 16px}
					.ssb-ty-card{padding:18px 16px}
				}
			</style>

			<div class="ssb-ty-wrap">
				<div class="ssb-ty-hero">
					<div class="ssb-ty-check" aria-hidden="true">
						<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
					</div>
					<h1><?php echo esc_html( $heading ); ?></h1>
					<?php if ( '' !== $subheading ) : ?>
						<p><?php echo esc_html( $subheading ); ?></p>
					<?php endif; ?>

					<?php if ( $show_stepper ) : ?>
						<div class="ssb-ty-stepper">
							<div class="ssb-ty-step is-done">
								<span class="ssb-ty-step-dot">1</span>
								<span>Đặt hàng thành công</span>
							</div>
							<div class="ssb-ty-step">
								<span class="ssb-ty-step-dot">2</span>
								<span>Xác nhận đơn hàng</span>
							</div>
							<div class="ssb-ty-step">
								<span class="ssb-ty-step-dot">3</span>
								<span>Đóng gói &amp; Vận chuyển</span>
							</div>
							<div class="ssb-ty-step">
								<span class="ssb-ty-step-dot">4</span>
								<span>Nhận hàng</span>
							</div>
						</div>
					<?php endif; ?>
				</div>

				<div class="ssb-ty-grid">
					<div>
						<!-- Tóm tắt nhanh đơn hàng -->
						<div class="ssb-ty-card">
							<h2 class="ssb-ty-card-title">Thông tin đơn hàng</h2>
							<div class="ssb-ty-meta-grid">
								<div class="ssb-ty-meta-box">
									<div class="ssb-ty-meta-label">Mã đơn hàng</div>
									<div class="ssb-ty-meta-val">#<?php echo esc_html( $order_number ); ?></div>
								</div>
								<div class="ssb-ty-meta-box">
									<div class="ssb-ty-meta-label">Thời gian đặt</div>
									<div class="ssb-ty-meta-val"><?php echo esc_html( $order_date ); ?></div>
								</div>
								<div class="ssb-ty-meta-box">
									<div class="ssb-ty-meta-label">Phương thức thanh toán</div>
									<div class="ssb-ty-meta-val"><?php echo esc_html( $payment_title ?: 'Thanh toán khi nhận hàng' ); ?></div>
								</div>
								<div class="ssb-ty-meta-box">
									<div class="ssb-ty-meta-label">Tổng thanh toán</div>
									<div class="ssb-ty-meta-val is-price"><?php echo wp_kses_post( $total_html ); ?></div>
								</div>
							</div>
						</div>

						<!-- Khối Chuyển khoản + VietQR thông minh (tự hiện khi khách chọn Chuyển khoản BACS) -->
						<?php if ( $show_bank_qr ) : ?>
							<div class="ssb-ty-card">
								<h2 class="ssb-ty-card-title">Quét mã VietQR để chuyển khoản nhanh</h2>
								<div class="ssb-ty-qr-layout">
									<div>
										<img class="ssb-ty-qr-img" src="<?php echo esc_url( $vietqr_url ); ?>" alt="Mã VietQR thanh toán đơn hàng #<?php echo esc_attr( $order_number ); ?>" loading="eager">
									</div>
									<div class="ssb-ty-bank-rows">
										<div class="ssb-ty-bank-row">
											<span>Ngân hàng</span>
											<strong><?php echo esc_html( $bank_label ); ?></strong>
										</div>
										<div class="ssb-ty-bank-row">
											<div>
												<span>Số tài khoản: </span>
												<strong><?php echo esc_html( $bank_account ); ?></strong>
											</div>
											<button type="button" class="ssb-ty-copy-btn" data-copy="<?php echo esc_attr( preg_replace( '/\s+/', '', $bank_account ) ?: $bank_account ); ?>">Sao chép</button>
										</div>
										<?php if ( '' !== $bank_holder ) : ?>
											<div class="ssb-ty-bank-row">
												<span>Chủ tài khoản</span>
												<strong><?php echo esc_html( $bank_holder ); ?></strong>
											</div>
										<?php endif; ?>
										<div class="ssb-ty-bank-row">
											<div>
												<span>Số tiền: </span>
												<strong style="color:<?php echo esc_attr( $accent ); ?>;"><?php echo wp_kses_post( $total_html ); ?></strong>
											</div>
											<button type="button" class="ssb-ty-copy-btn" data-copy="<?php echo esc_attr( (string) (int) round( $total_raw ) ); ?>">Sao chép</button>
										</div>
										<div class="ssb-ty-bank-row">
											<div>
												<span>Nội dung CK: </span>
												<strong><?php echo esc_html( $bank_memo ); ?></strong>
											</div>
											<button type="button" class="ssb-ty-copy-btn" data-copy="<?php echo esc_attr( $bank_memo ); ?>">Sao chép</button>
										</div>
									</div>
								</div>
							</div>
						<?php endif; ?>

						<!-- Chi tiết sản phẩm -->
						<div class="ssb-ty-card">
							<h2 class="ssb-ty-card-title">Sản phẩm đã đặt</h2>
							<div class="ssb-ty-items">
								<?php foreach ( $order->get_items() as $item ) : ?>
									<?php
									if ( ! ( $item instanceof \WC_Order_Item_Product ) ) {
										continue;
									}
									$product  = $item->get_product();
									$thumb    = ( $product instanceof \WC_Product ) ? $product->get_image( 'thumbnail' ) : '';
									$qty      = (int) $item->get_quantity();
									$subtotal = $order->get_formatted_line_subtotal( $item );
									$meta_str = wc_display_item_meta(
										$item,
										array(
											'echo'      => false,
											'before'    => '',
											'after'     => '',
											'separator' => ' · ',
											'autop'     => false,
										)
									);
									?>
									<div class="ssb-ty-item">
										<?php if ( '' !== $thumb ) : ?>
											<div class="ssb-ty-thumb"><?php echo wp_kses_post( $thumb ); ?></div>
										<?php endif; ?>
										<div class="ssb-ty-item-info">
											<div class="ssb-ty-item-name">
												<?php echo esc_html( $item->get_name() ); ?>
												<span style="color:#64748b;font-weight:500;"> &times; <?php echo (int) $qty; ?></span>
											</div>
											<?php if ( is_string( $meta_str ) && '' !== trim( wp_strip_all_tags( $meta_str ) ) ) : ?>
												<div class="ssb-ty-item-meta"><?php echo esc_html( trim( wp_strip_all_tags( $meta_str ) ) ); ?></div>
											<?php endif; ?>
										</div>
										<div class="ssb-ty-item-price"><?php echo wp_kses_post( $subtotal ); ?></div>
									</div>
								<?php endforeach; ?>
							</div>

							<div class="ssb-ty-totals">
								<?php foreach ( $order->get_order_item_totals() as $tot_key => $tot_row ) : ?>
									<?php $is_grand = 'order_total' === $tot_key; ?>
									<div class="ssb-ty-tot-row <?php echo $is_grand ? 'is-grand' : ''; ?>">
										<span><?php echo wp_kses_post( (string) ( $tot_row['label'] ?? '' ) ); ?></span>
										<strong><?php echo wp_kses_post( (string) ( $tot_row['value'] ?? '' ) ); ?></strong>
									</div>
								<?php endforeach; ?>
							</div>
						</div>
					</div>

					<div>
						<!-- Thông tin người nhận -->
						<div class="ssb-ty-card">
							<h2 class="ssb-ty-card-title">Thông tin nhận hàng</h2>
							<div class="ssb-ty-info-list">
								<div><strong>Người nhận:</strong> <?php echo esc_html( $customer_name ); ?></div>
								<?php if ( '' !== $billing_phone ) : ?>
									<div><strong>Điện thoại:</strong> <?php echo esc_html( $billing_phone ); ?></div>
								<?php endif; ?>
								<?php if ( '' !== $billing_email ) : ?>
									<div><strong>Email:</strong> <?php echo esc_html( $billing_email ); ?></div>
								<?php endif; ?>
								<?php if ( '' !== trim( (string) $address_html ) ) : ?>
									<div><strong>Địa chỉ:</strong><br><?php echo wp_kses_post( $address_html ); ?></div>
								<?php endif; ?>
								<?php if ( '' !== $customer_note ) : ?>
									<div><strong>Ghi chú đơn:</strong> <?php echo esc_html( $customer_note ); ?></div>
								<?php endif; ?>
							</div>
						</div>

						<!-- Voucher tri ân đơn kế tiếp -->
						<?php if ( $coupon_on && '' !== $coupon_code ) : ?>
							<div class="ssb-ty-coupon">
								<div class="ssb-ty-coupon-top">
									<span class="ssb-ty-coupon-code"><?php echo esc_html( $coupon_code ); ?></span>
									<button type="button" class="ssb-ty-copy-btn" data-copy="<?php echo esc_attr( $coupon_code ); ?>">Sao chép mã</button>
								</div>
								<?php if ( '' !== $coupon_desc ) : ?>
									<p><?php echo esc_html( $coupon_desc ); ?></p>
								<?php endif; ?>
							</div>
						<?php endif; ?>

						<!-- Hỗ trợ nhanh Zalo / Hotline & Mua tiếp -->
						<div class="ssb-ty-card">
							<h2 class="ssb-ty-card-title">Hỗ trợ nhanh đơn hàng</h2>
							<div class="ssb-ty-actions">
								<?php if ( '' !== $zalo_url ) : ?>
									<a class="ssb-ty-btn ssb-ty-btn-primary" href="<?php echo esc_url( $zalo_url ); ?>" target="_blank" rel="noopener noreferrer">
										Nhắn Zalo xác nhận nhanh
									</a>
								<?php endif; ?>
								<?php if ( '' !== $hotline ) : ?>
									<a class="ssb-ty-btn ssb-ty-btn-accent" href="tel:<?php echo esc_attr( $hotline_tel ); ?>">
										Gọi Hotline: <?php echo esc_html( $hotline ); ?>
									</a>
								<?php endif; ?>
								<a class="ssb-ty-btn ssb-ty-btn-outline" href="<?php echo esc_url( $shop_url ); ?>">
									<?php echo esc_html( $shop_btn_txt ?: 'Tiếp tục mua sắm' ); ?>
								</a>
								<?php if ( is_user_logged_in() && '' !== $myaccount_url ) : ?>
									<a class="ssb-ty-btn ssb-ty-btn-outline" href="<?php echo esc_url( $myaccount_url ); ?>">
										Xem lịch sử đơn hàng
									</a>
								<?php endif; ?>
							</div>
						</div>
					</div>
				</div>
			</div>

			<script id="sumstore-cb-ty-js">
			(function(){
				var btns = document.querySelectorAll('.ssb-ty-copy-btn');
				for (var i = 0; i < btns.length; i++) {
					btns[i].addEventListener('click', function(){
						var btn = this;
						var val = btn.getAttribute('data-copy') || '';
						if (!val) return;
						var oldText = btn.textContent;
						function done() {
							btn.textContent = 'Đã chép!';
							setTimeout(function(){ btn.textContent = oldText; }, 1800);
						}
						if (navigator.clipboard && navigator.clipboard.writeText) {
							navigator.clipboard.writeText(val).then(done).catch(done);
						} else {
							var ta = document.createElement('textarea');
							ta.value = val;
							document.body.appendChild(ta);
							ta.select();
							try { document.execCommand('copy'); } catch (e) {}
							document.body.removeChild(ta);
							done();
						}
					});
				}
			})();
			</script>
			<?php
		}

		/**
		 * Gửi Email cảm ơn chuẩn HTML tự động cho khách (tương thích 100% HPOS, chống gửi trùng lặp).
		 */
		public function trigger_thankyou_email_on_order( int $order_id ): void {
			if ( empty( $this->get_opt( 'ty_email_enabled' ) ) || ! function_exists( 'wc_get_order' ) ) {
				return;
			}

			$order = wc_get_order( $order_id );
			if ( ! ( $order instanceof \WC_Order ) || $order->has_status( 'failed' ) ) {
				return;
			}

			// Kiểm tra cờ chống gửi trùng (tương thích hoàn toàn WooCommerce HPOS via WC_Order meta API).
			if ( 'yes' === (string) $order->get_meta( '_sumstore_ty_email_sent', true ) ) {
				return;
			}

			$to_email = trim( (string) $order->get_billing_email() );
			if ( '' === $to_email || ! is_email( $to_email ) ) {
				return;
			}

			$sent = $this->send_branded_thankyou_email( $order, $to_email );
			if ( $sent ) {
				$order->update_meta_data( '_sumstore_ty_email_sent', 'yes' );
				$order->save_meta_data();
			}
		}

		/**
		 * Xây dựng và gửi Email Cảm Ơn HTML tương thích Gmail, Apple Mail & Outlook.
		 */
		private function send_branded_thankyou_email( ?\WC_Order $order, string $to_email ): bool {
			$primary     = sanitize_hex_color( (string) $this->get_opt( 'ty_primary_color', '#00779e' ) ) ?: '#00779e';
			$accent      = sanitize_hex_color( (string) $this->get_opt( 'ty_accent_color', '#f26522' ) ) ?: '#f26522';
			$site_name   = get_bloginfo( 'name' );
			$sender_name = trim( (string) $this->get_opt( 'ty_email_sender_name', $site_name ) );
			$reply_to    = trim( (string) $this->get_opt( 'ty_email_reply_to', '' ) );
			$logo_url    = trim( (string) $this->get_opt( 'ty_email_logo_url', '' ) );
			$hotline     = trim( (string) $this->get_opt( 'ty_hotline', '' ) );
			$zalo_url    = trim( (string) $this->get_opt( 'ty_zalo_url', '' ) );
			$coupon_on   = ! empty( $this->get_opt( 'ty_coupon_enabled' ) );
			$coupon_code = trim( (string) $this->get_opt( 'ty_coupon_code', '' ) );
			$coupon_desc = trim( (string) $this->get_opt( 'ty_coupon_desc', '' ) );

			$items_rows = '';
			if ( $order instanceof \WC_Order ) {
				$customer_name = trim( $order->get_formatted_billing_full_name() ) ?: 'Quý khách';
				$order_number  = (string) $order->get_order_number();
				$date_obj      = $order->get_date_created();
				$order_date    = $date_obj ? $date_obj->date_i18n( 'd/m/Y H:i' ) : wp_date( 'd/m/Y H:i' );
				$payment_title = (string) $order->get_payment_method_title();
				$total_plain   = wp_strip_all_tags( html_entity_decode( $order->get_formatted_order_total(), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );

				foreach ( $order->get_items() as $item ) {
					if ( ! ( $item instanceof \WC_Order_Item_Product ) ) {
						continue;
					}
					$line_price = wp_strip_all_tags( html_entity_decode( $order->get_formatted_line_subtotal( $item ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
					$items_rows .= '<tr>'
						. '<td style="padding:10px 0;border-bottom:1px solid #f1f5f9;font-size:14px;color:#1e293b;">' . esc_html( $item->get_name() ) . ' &times; ' . (int) $item->get_quantity() . '</td>'
						. '<td align="right" style="padding:10px 0;border-bottom:1px solid #f1f5f9;font-size:14px;font-weight:700;color:' . esc_attr( $accent ) . ';white-space:nowrap;">' . esc_html( $line_price ) . '</td>'
						. '</tr>';
				}
			} else {
				// Dữ liệu mẫu cho nút Gửi Email Test trong WP-Admin.
				$customer_name = 'Nguyễn Văn A (Email Test)';
				$order_number  = '8899';
				$order_date    = wp_date( 'd/m/Y H:i' );
				$payment_title = 'Thanh toán khi nhận hàng (COD)';
				$total_plain   = '485,000đ';
				$items_rows    = '<tr><td style="padding:10px 0;border-bottom:1px solid #f1f5f9;font-size:14px;color:#1e293b;">Áo Thể Thao Retro Milano Màu Trắng (Size XL) &times; 1</td><td align="right" style="padding:10px 0;border-bottom:1px solid #f1f5f9;font-size:14px;font-weight:700;color:' . esc_attr( $accent ) . ';">165,000đ</td></tr>'
					. '<tr><td style="padding:10px 0;border-bottom:1px solid #f1f5f9;font-size:14px;color:#1e293b;">Áo Đá Banh Không Logo King Kong Trắng (Size S) &times; 2</td><td align="right" style="padding:10px 0;border-bottom:1px solid #f1f5f9;font-size:14px;font-weight:700;color:' . esc_attr( $accent ) . ';">320,000đ</td></tr>';
			}

			$vars = array(
				'customer_name'  => $customer_name,
				'order_number'   => $order_number,
				'order_total'    => $total_plain,
				'order_date'     => $order_date,
				'payment_method' => $payment_title,
				'site_name'      => $site_name,
			);

			$subject     = $this->replace_ty_placeholders( (string) $this->get_opt( 'ty_email_subject', 'Cảm ơn {customer_name} đã đặt hàng #{order_number}' ), $vars );
			$greeting    = $this->replace_ty_placeholders( (string) $this->get_opt( 'ty_email_greeting', '' ), $vars );
			$footer_note = $this->replace_ty_placeholders( (string) $this->get_opt( 'ty_email_footer_note', '' ), $vars );

			$header_brand = '' !== $logo_url
				? '<img src="' . esc_url( $logo_url ) . '" alt="' . esc_attr( $site_name ) . '" style="max-height:44px;width:auto;display:block;margin:0 auto;">'
				: '<div style="font-size:22px;font-weight:800;color:#ffffff;letter-spacing:.5px;">' . esc_html( $sender_name ?: $site_name ) . '</div>';

			$coupon_block = '';
			if ( $coupon_on && '' !== $coupon_code ) {
				$coupon_block = '<table width="100%" cellpadding="0" cellspacing="0" style="margin:20px 0;border:2px dashed ' . esc_attr( $primary ) . ';border-radius:10px;background:#f0f9ff;">'
					. '<tr><td style="padding:16px 20px;text-align:center;">'
					. '<div style="font-size:12px;color:#475569;text-transform:uppercase;font-weight:700;letter-spacing:.5px;">Quà tặng tri ân đơn tiếp theo</div>'
					. '<div style="margin:8px 0;font-size:20px;font-weight:800;color:' . esc_attr( $primary ) . ';letter-spacing:1px;">' . esc_html( $coupon_code ) . '</div>'
					. '<div style="font-size:13px;color:#334155;">' . esc_html( $coupon_desc ) . '</div>'
					. '</td></tr></table>';
			}

			$cta_buttons = '';
			if ( '' !== $zalo_url ) {
				$cta_buttons .= '<a href="' . esc_url( $zalo_url ) . '" style="display:inline-block;background:' . esc_attr( $primary ) . ';color:#ffffff;text-decoration:none;font-weight:700;font-size:14px;padding:11px 22px;border-radius:8px;margin:4px;">Nhắn Zalo hỗ trợ</a>';
			}
			if ( '' !== $hotline ) {
				$tel_clean    = preg_replace( '/[^0-9+]/', '', $hotline ) ?: $hotline;
				$cta_buttons .= '<a href="tel:' . esc_attr( $tel_clean ) . '" style="display:inline-block;background:' . esc_attr( $accent ) . ';color:#ffffff;text-decoration:none;font-weight:700;font-size:14px;padding:11px 22px;border-radius:8px;margin:4px;">Hotline: ' . esc_html( $hotline ) . '</a>';
			}

			$body_html = '<!doctype html><html lang="vi"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>'
				. '<body style="margin:0;padding:0;background:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Arial,sans-serif;color:#1e293b;">'
				. '<table width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:28px 12px;">'
				. '<tr><td align="center">'
				. '<table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #e2e8f0;">'
				. '<tr><td align="center" style="background:' . esc_attr( $primary ) . ';padding:24px 28px;">' . $header_brand . '</td></tr>'
				. '<tr><td style="padding:28px 28px 22px;">'
				. '<h1 style="margin:0 0 12px;font-size:21px;color:#0f172a;line-height:1.35;">Cảm ơn bạn đã đặt hàng #' . esc_html( $order_number ) . '!</h1>'
				. '<p style="margin:0 0 20px;font-size:15px;line-height:1.65;color:#334155;">' . nl2br( esc_html( $greeting ) ) . '</p>'
				. '<table width="100%" cellpadding="0" cellspacing="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;margin-bottom:20px;">'
				. '<tr><td style="padding:14px 18px;font-size:13.5px;line-height:1.7;color:#334155;">'
				. '<strong>Mã đơn hàng:</strong> #' . esc_html( $order_number ) . '<br>'
				. '<strong>Ngày đặt:</strong> ' . esc_html( $order_date ) . '<br>'
				. '<strong>Thanh toán:</strong> ' . esc_html( $payment_title ) . '<br>'
				. '<strong>Tổng thanh toán:</strong> <span style="color:' . esc_attr( $accent ) . ';font-weight:700;font-size:15px;">' . esc_html( $total_plain ) . '</span>'
				. '</td></tr></table>'
				. '<table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:16px;">'
				. '<tr><th align="left" style="padding:0 0 8px;border-bottom:2px solid #e2e8f0;font-size:12px;text-transform:uppercase;color:#64748b;">Sản phẩm</th>'
				. '<th align="right" style="padding:0 0 8px;border-bottom:2px solid #e2e8f0;font-size:12px;text-transform:uppercase;color:#64748b;">Thành tiền</th></tr>'
				. $items_rows
				. '<tr><td style="padding:12px 0 0;font-size:15px;font-weight:700;color:#0f172a;">Tổng cộng</td>'
				. '<td align="right" style="padding:12px 0 0;font-size:16px;font-weight:800;color:' . esc_attr( $accent ) . ';">' . esc_html( $total_plain ) . '</td></tr>'
				. '</table>'
				. $coupon_block
				. ( '' !== $cta_buttons ? '<div style="text-align:center;margin:24px 0 12px;">' . $cta_buttons . '</div>' : '' )
				. ( '' !== $footer_note ? '<p style="margin:18px 0 0;font-size:13.5px;line-height:1.6;color:#64748b;text-align:center;">' . esc_html( $footer_note ) . '</p>' : '' )
				. '</td></tr>'
				. '<tr><td align="center" style="background:#f8fafc;border-top:1px solid #e2e8f0;padding:16px 24px;font-size:12px;color:#64748b;">'
				. '&copy; ' . esc_html( gmdate( 'Y' ) ) . ' ' . esc_html( $site_name ) . ' &bull; <a href="' . esc_url( home_url( '/' ) ) . '" style="color:' . esc_attr( $primary ) . ';text-decoration:none;">' . esc_html( wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ?: home_url( '/' ) ) . '</a>'
				. '</td></tr></table></td></tr></table></body></html>';

			$headers = array( 'Content-Type: text/html; charset=UTF-8' );
			if ( '' !== $reply_to && is_email( $reply_to ) ) {
				$headers[] = 'Reply-To: ' . ( '' !== $sender_name ? $sender_name . ' <' . $reply_to . '>' : $reply_to );
			}

			return (bool) wp_mail( $to_email, $subject, $body_html, $headers );
		}

		/* =========================================================================
		 * MODULE 4B: ZALO OA ZNS TỰ ĐỘNG THÔNG BÁO & CẢM ƠN ĐƠN HÀNG (OAUTH V4)
		 * ========================================================================= */

		private function init_module_zalo_zns(): void {
			if ( empty( $this->get_opt( 'zns_enabled' ) ) ) {
				return;
			}

			// Tự động gửi ngay khi đặt hàng xong (hỗ trợ cả Checkout cổ điển Flatsome & WooCommerce Blocks).
			add_action( 'woocommerce_checkout_order_processed', array( $this, 'trigger_zalo_zns_on_order' ), 25, 1 );
			add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'trigger_zalo_zns_on_order' ), 25, 1 );
			add_action( 'woocommerce_thankyou', array( $this, 'trigger_zalo_zns_on_order' ), 25, 1 );
		}

		/**
		 * Chuẩn hóa số điện thoại Việt Nam về chuẩn Zalo ZNS (84xxxxxxxxx).
		 */
		private function normalize_vn_phone_for_zalo( string $raw_phone ): string {
			$digits = (string) preg_replace( '/\D+/', '', trim( $raw_phone ) );
			if ( '' === $digits ) {
				return '';
			}
			if ( str_starts_with( $digits, '0084' ) ) {
				$digits = substr( $digits, 2 );
			} elseif ( str_starts_with( $digits, '0' ) ) {
				$digits = '84' . substr( $digits, 1 );
			} elseif ( ! str_starts_with( $digits, '84' ) && ( 9 === strlen( $digits ) || 10 === strlen( $digits ) ) ) {
				$digits = '84' . $digits;
			}
			return ( 1 === preg_match( '/^84[1-9][0-9]{8,9}$/', $digits ) ) ? $digits : '';
		}

		/**
		 * Tự động lấy hoặc làm mới Access Token Zalo OA v4 và xoay vòng Refresh Token vào 1 dòng wp_options duy nhất.
		 *
		 * @return array{ok:bool,access_token:string,message:string}
		 */
		private function refresh_zalo_access_token( bool $force = false ): array {
			$cached_token = trim( (string) $this->get_opt( 'zns_access_token', '' ) );
			$expires_at   = (int) $this->get_opt( 'zns_token_expires', 0 );

			if ( ! $force && '' !== $cached_token && $expires_at > ( time() + 300 ) ) {
				return array(
					'ok'           => true,
					'access_token' => $cached_token,
					'message'      => 'Token còn hạn sử dụng.',
				);
			}

			$app_id        = trim( (string) $this->get_opt( 'zns_app_id', '' ) );
			$secret_key    = trim( (string) $this->get_opt( 'zns_secret_key', '' ) );
			$refresh_token = trim( (string) $this->get_opt( 'zns_refresh_token', '' ) );

			if ( '' === $app_id || '' === $secret_key || '' === $refresh_token ) {
				return array(
					'ok'           => false,
					'access_token' => '',
					'message'      => 'Thiếu App ID, Secret Key hoặc Refresh Token Zalo OA.',
				);
			}

			$response = wp_remote_post(
				'https://oauth.zaloapp.com/v4/oa/access_token',
				array(
					'timeout' => 12,
					'headers' => array(
						'Content-Type' => 'application/x-www-form-urlencoded',
						'secret_key'   => $secret_key,
					),
					'body'    => array(
						'refresh_token' => $refresh_token,
						'app_id'        => $app_id,
						'grant_type'    => 'refresh_token',
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return array(
					'ok'           => false,
					'access_token' => '',
					'message'      => 'Lỗi kết nối Zalo OAuth: ' . $response->get_error_message(),
				);
			}

			$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			if ( ! is_array( $body ) || empty( $body['access_token'] ) ) {
				$err_desc = is_array( $body ) && ! empty( $body['error_description'] )
					? (string) $body['error_description']
					: ( is_array( $body ) && ! empty( $body['error_name'] ) ? (string) $body['error_name'] : 'Zalo không trả về access_token hợp lệ.' );
				return array(
					'ok'           => false,
					'access_token' => '',
					'message'      => 'Làm mới Zalo Token thất bại: ' . $err_desc,
				);
			}

			$new_access  = trim( (string) $body['access_token'] );
			$new_refresh = ! empty( $body['refresh_token'] ) ? trim( (string) $body['refresh_token'] ) : $refresh_token;
			$expires_in  = ! empty( $body['expires_in'] ) ? max( 600, (int) $body['expires_in'] ) : 86400;

			// Quan trọng: Zalo xoay vòng Refresh Token mỗi lần cấp mới -> lưu ngay vào wp_options.
			$this->settings['zns_access_token']  = $new_access;
			$this->settings['zns_refresh_token'] = $new_refresh;
			$this->settings['zns_token_expires'] = time() + $expires_in;
			update_option( self::OPTION_KEY, $this->settings, 'yes' );

			return array(
				'ok'           => true,
				'access_token' => $new_access,
				'message'      => 'Đã làm mới Zalo Access Token & Refresh Token thành công.',
			);
		}

		/**
		 * Tạo mảng template_data cho Zalo ZNS dựa theo bảng ánh xạ biến trong cài đặt.
		 *
		 * @return array<string, string|int>
		 */
		private function build_zns_template_data( ?\WC_Order $order ): array {
			$site_name = trim( (string) $this->get_opt( 'ty_email_sender_name', '' ) );
			if ( '' === $site_name ) {
				$site_name = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
			}

			if ( $order instanceof \WC_Order ) {
				$customer_name = trim( $order->get_formatted_billing_full_name() );
				if ( '' === $customer_name ) {
					$customer_name = 'Quý khách';
				}
				$order_number   = (string) $order->get_order_number();
				$order_date_obj = $order->get_date_created();
				$order_date     = $order_date_obj ? $order_date_obj->date_i18n( 'd/m/Y H:i' ) : wp_date( 'd/m/Y H:i' );
				$order_total    = html_entity_decode( wp_strip_all_tags( $order->get_formatted_order_total() ), ENT_QUOTES, 'UTF-8' );
				$order_num_amt  = (string) (int) round( (float) $order->get_total() );
				$payment_method = trim( (string) $order->get_payment_method_title() );
				if ( '' === $payment_method ) {
					$payment_method = 'Thanh toán khi nhận hàng';
				}
				$phone        = (string) $order->get_billing_phone();
				$order_status = function_exists( 'wc_get_order_status_name' )
					? (string) wc_get_order_status_name( $order->get_status() )
					: (string) $order->get_status();

				$item_names = array();
				foreach ( $order->get_items() as $it ) {
					$item_names[] = $it->get_name() . ' x' . $it->get_quantity();
				}
				$items_summary = implode( ', ', array_slice( $item_names, 0, 3 ) );
			} else {
				$customer_name  = 'Anh Minh';
				$order_number   = '20268';
				$order_date     = wp_date( 'd/m/Y H:i' );
				$order_total    = '445.000đ';
				$order_num_amt  = '445000';
				$payment_method = 'Thanh toán khi nhận hàng (COD)';
				$phone          = '0930445102';
				$order_status   = 'Đã tiếp nhận';
				$items_summary  = 'VH - Áo Đá Banh Không Logo King Kong x1, BULBAL Retro Milano x1';
			}

			$vars = array(
				'{customer_name}'      => $customer_name,
				'{order_number}'       => $order_number,
				'{order_date}'         => $order_date,
				'{order_total}'        => $order_total,
				'{order_total_number}' => $order_num_amt,
				'{payment_method}'     => $payment_method,
				'{phone}'              => $phone,
				'{site_name}'          => $site_name,
				'{order_status}'       => $order_status,
				'{items_summary}'      => $items_summary,
			);

			$raw_map = (string) $this->get_opt( 'zns_param_map', '' );
			$lines   = preg_split( '/\r\n|\r|\n/', $raw_map );
			$data    = array();

			if ( is_array( $lines ) ) {
				foreach ( $lines as $line ) {
					$line = trim( $line );
					if ( '' === $line || ! str_contains( $line, '=' ) ) {
						continue;
					}
					list( $param_key, $param_tpl ) = explode( '=', $line, 2 );
					$param_key = preg_replace( '/[^A-Za-z0-9_]/', '', trim( $param_key ) );
					if ( ! is_string( $param_key ) || '' === $param_key ) {
						continue;
					}
					$resolved = trim( $this->replace_ty_placeholders( trim( $param_tpl ), $vars ) );
					if ( function_exists( 'mb_substr' ) ) {
						$resolved = mb_substr( $resolved, 0, 100, 'UTF-8' );
					} else {
						$resolved = substr( $resolved, 0, 100 );
					}

					if ( '{order_total_number}' === trim( $param_tpl ) && ctype_digit( $resolved ) ) {
						$data[ $param_key ] = (int) $resolved;
					} else {
						$data[ $param_key ] = $resolved;
					}
				}
			}

			if ( empty( $data ) ) {
				$data = array(
					'customer_name' => $customer_name,
					'order_code'    => $order_number,
					'order_total'   => $order_total,
				);
			}

			return $data;
		}

		/**
		 * Gửi 1 tin nhắn Zalo ZNS tới số điện thoại (có tự động làm mới token nếu hết hạn).
		 *
		 * @return array{ok:bool,msg_id:string,error_code:int,message:string}
		 */
		private function send_zalo_zns_message( ?\WC_Order $order, string $raw_phone ): array {
			$phone = $this->normalize_vn_phone_for_zalo( $raw_phone );
			if ( '' === $phone ) {
				return array(
					'ok'         => false,
					'msg_id'     => '',
					'error_code' => -1,
					'message'    => 'Số điện thoại không hợp lệ theo chuẩn Việt Nam (84xxxxxxxxx).',
				);
			}

			$template_id = trim( (string) $this->get_opt( 'zns_template_id', '' ) );
			if ( '' === $template_id ) {
				return array(
					'ok'         => false,
					'msg_id'     => '',
					'error_code' => -2,
					'message'    => 'Chưa nhập Template ID của mẫu tin nhắn ZNS.',
				);
			}

			$token_res = $this->refresh_zalo_access_token( false );
			if ( ! $token_res['ok'] || '' === $token_res['access_token'] ) {
				return array(
					'ok'         => false,
					'msg_id'     => '',
					'error_code' => -3,
					'message'    => $token_res['message'],
				);
			}

			$payload = array(
				'phone'         => $phone,
				'template_id'   => $template_id,
				'template_data' => $this->build_zns_template_data( $order ),
				'tracking_id'   => $order instanceof \WC_Order
					? 'sumstore_ord_' . $order->get_id() . '_' . time()
					: 'sumstore_test_' . time(),
			);

			if ( ! empty( $this->get_opt( 'zns_sandbox_mode' ) ) ) {
				$payload['mode'] = 'development';
			}

			$send_once = static function ( string $access_token, array $body_payload ): array {
				$resp = wp_remote_post(
					'https://business.openapi.zalo.me/message/template',
					array(
						'timeout' => 12,
						'headers' => array(
							'Content-Type' => 'application/json',
							'access_token' => $access_token,
						),
						'body'    => wp_json_encode( $body_payload ),
					)
				);

				if ( is_wp_error( $resp ) ) {
					return array(
						'ok'         => false,
						'msg_id'     => '',
						'error_code' => -4,
						'message'    => 'Lỗi kết nối Zalo ZNS API: ' . $resp->get_error_message(),
					);
				}

				$json = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
				if ( ! is_array( $json ) ) {
					return array(
						'ok'         => false,
						'msg_id'     => '',
						'error_code' => -5,
						'message'    => 'Phản hồi từ Zalo ZNS không hợp lệ.',
					);
				}

				$err_code = isset( $json['error'] ) ? (int) $json['error'] : -99;
				$err_msg  = isset( $json['message'] ) ? (string) $json['message'] : '';
				$msg_id   = isset( $json['data']['msg_id'] ) ? (string) $json['data']['msg_id'] : '';

				return array(
					'ok'         => ( 0 === $err_code ),
					'msg_id'     => $msg_id,
					'error_code' => $err_code,
					'message'    => 0 === $err_code ? 'Gửi Zalo ZNS thành công.' : ( 'Zalo lỗi ' . $err_code . ': ' . $err_msg ),
				);
			};

			$result = $send_once( $token_res['access_token'], $payload );

			// Nếu token hết hạn bất ngờ (-216 / -124), tự động làm mới 1 lần và gửi lại ngay.
			if ( ! $result['ok'] && in_array( $result['error_code'], array( -216, -124 ), true ) ) {
				$retry_token = $this->refresh_zalo_access_token( true );
				if ( $retry_token['ok'] && '' !== $retry_token['access_token'] ) {
					$result = $send_once( $retry_token['access_token'], $payload );
				}
			}

			return $result;
		}

		/**
		 * Kích hoạt gửi tin nhắn Zalo ZNS tự động khi khách đặt hàng thành công (chống gửi trùng chuẩn HPOS).
		 *
		 * @param int|\WC_Order $order_or_id ID đơn hàng hoặc đối tượng WC_Order.
		 */
		public function trigger_zalo_zns_on_order( mixed $order_or_id ): void {
			if ( empty( $this->get_opt( 'zns_enabled' ) ) || ! function_exists( 'wc_get_order' ) ) {
				return;
			}

			$order = ( $order_or_id instanceof \WC_Order ) ? $order_or_id : wc_get_order( (int) $order_or_id );
			if ( ! $order instanceof \WC_Order ) {
				return;
			}

			// Bỏ qua nếu đơn thất bại/hủy hoặc đã gửi ZNS trước đó.
			if ( $order->has_status( array( 'failed', 'cancelled' ) ) ) {
				return;
			}
			if ( '1' === (string) $order->get_meta( '_sumstore_zns_sent', true ) ) {
				return;
			}

			$phone = trim( (string) $order->get_billing_phone() );
			if ( '' === $phone ) {
				return;
			}

			// Đánh dấu khóa tạm trước khi gọi API để ngăn race condition nếu 2 hook chạy đồng thời.
			$order->update_meta_data( '_sumstore_zns_sent', '1' );
			$order->save_meta_data();

			$res = $this->send_zalo_zns_message( $order, $phone );

			if ( $res['ok'] ) {
				$order->update_meta_data( '_sumstore_zns_msg_id', $res['msg_id'] );
				$order->save_meta_data();
				$mode_tag = ! empty( $this->get_opt( 'zns_sandbox_mode' ) ) ? ' [Sandbox]' : '';
				$order->add_order_note(
					sprintf(
						'SumStore Core Booster: Đã gửi tin nhắn Zalo ZNS%s tới %s thành công (msg_id: %s).',
						$mode_tag,
						$phone,
						'' !== $res['msg_id'] ? $res['msg_id'] : 'OK'
					)
				);
			} else {
				// Mở khóa meta nếu gửi thất bại để admin có thể kiểm tra cấu hình.
				$order->delete_meta_data( '_sumstore_zns_sent' );
				$order->save_meta_data();
				$order->add_order_note(
					sprintf(
						'SumStore Core Booster: Gửi Zalo ZNS tới %s thất bại (%s).',
						$phone,
						$res['message']
					)
				);
			}
		}

		/* =========================================================================
		 * MODULE 6: GITHUB AUTO-UPDATER SIÊU NHẸ (PUBLIC & PRIVATE REPO)
		 * ========================================================================= */

		private function init_module_github_updater(): void {
			if ( ! is_admin() || empty( $this->get_opt( 'gh_updater_enabled' ) ) ) {
				return;
			}
			$repo = $this->get_normalized_github_repo();
			if ( '' === $repo ) {
				return;
			}

			add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'filter_github_update_transient' ) );
			add_filter( 'plugins_api', array( $this, 'filter_github_plugin_info' ), 20, 3 );
			add_filter( 'http_request_args', array( $this, 'filter_github_download_auth' ), 10, 2 );
			add_filter( 'upgrader_source_selection', array( $this, 'fix_github_extracted_folder_name' ), 10, 4 );
		}

		/**
		 * Chuẩn hóa chuỗi repository GitHub về dạng "owner/repo".
		 */
		private function get_normalized_github_repo(): string {
			$raw = trim( (string) $this->get_opt( 'gh_repo', '' ) );
			if ( '' === $raw ) {
				return '';
			}
			$raw = (string) preg_replace( '#^https?://(www\.)?github\.com/#i', '', $raw );
			$raw = trim( $raw, "/ \t\n\r\0\x0B" );
			$raw = (string) preg_replace( '/\.git$/i', '', $raw );
			return ( 1 === preg_match( '/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $raw ) ) ? $raw : '';
		}

		/**
		 * Lấy thông tin bản Release mới nhất từ GitHub API (lưu cache transient 12 giờ để không làm chậm WP-Admin).
		 *
		 * @return array<string, string>|null
		 */
		private function fetch_github_latest_release( bool $force_refresh = false ): ?array {
			$repo = $this->get_normalized_github_repo();
			if ( '' === $repo ) {
				return null;
			}

			$transient_key = 'sumstore_cb_gh_rel_' . md5( $repo );
			if ( ! $force_refresh ) {
				$cached = get_site_transient( $transient_key );
				if ( is_array( $cached ) ) {
					return $cached;
				}
				if ( 'none' === $cached ) {
					return null;
				}
			}

			$headers = array(
				'Accept'     => 'application/vnd.github+json',
				'User-Agent' => 'SumStore-Core-Booster/' . self::VERSION,
			);
			$token   = trim( (string) $this->get_opt( 'gh_token', '' ) );
			if ( '' !== $token ) {
				$headers['Authorization'] = 'Bearer ' . $token;
			}

			$response = wp_remote_get(
				'https://api.github.com/repos/' . $repo . '/releases/latest',
				array(
					'timeout' => 10,
					'headers' => $headers,
				)
			);

			if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				// Dự phòng: đọc trực tiếp file src/plugin/sumstore-core-booster.php trên nhánh main nếu repo chưa tạo Release.
				$raw_headers           = $headers;
				$raw_headers['Accept'] = 'application/vnd.github.raw+json';
				$raw_res               = wp_remote_get(
					'https://api.github.com/repos/' . $repo . '/contents/src/plugin/sumstore-core-booster.php',
					array(
						'timeout' => 10,
						'headers' => $raw_headers,
					)
				);

				if ( ! is_wp_error( $raw_res ) && 200 === (int) wp_remote_retrieve_response_code( $raw_res ) ) {
					$raw_body = (string) wp_remote_retrieve_body( $raw_res );
					if ( 1 === preg_match( '/^\s*\*\s*Version:\s*([0-9]+\.[0-9]+\.[0-9]+)/m', $raw_body, $ver_m ) ) {
						$branch_ver = trim( $ver_m[1] );
						$info       = array(
							'version'      => $branch_ver,
							'tag_name'     => 'v' . $branch_ver,
							'html_url'     => 'https://github.com/' . $repo,
							'package'      => 'https://api.github.com/repos/' . $repo . '/zipball/main',
							'published_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
							'changelog'    => 'Cập nhật trực tiếp từ nhánh main trên GitHub (v' . $branch_ver . ').',
						);
						set_site_transient( $transient_key, $info, 12 * HOUR_IN_SECONDS );
						return $info;
					}
				}

				set_site_transient( $transient_key, 'none', 15 * MINUTE_IN_SECONDS );
				return null;
			}

			$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			if ( ! is_array( $body ) || empty( $body['tag_name'] ) ) {
				set_site_transient( $transient_key, 'none', 15 * MINUTE_IN_SECONDS );
				return null;
			}

			$download_url = isset( $body['zipball_url'] ) && is_string( $body['zipball_url'] ) ? $body['zipball_url'] : '';
			// Ưu tiên file .zip đính kèm trực tiếp trong GitHub Release (nếu có).
			if ( isset( $body['assets'] ) && is_array( $body['assets'] ) ) {
				foreach ( $body['assets'] as $asset ) {
					if (
						is_array( $asset ) &&
						! empty( $asset['name'] ) &&
						is_string( $asset['name'] ) &&
						str_ends_with( strtolower( $asset['name'] ), '.zip' ) &&
						! empty( $asset['browser_download_url'] )
					) {
						$download_url = ( '' !== $token && ! empty( $asset['url'] ) )
							? (string) $asset['url']
							: (string) $asset['browser_download_url'];
						break;
					}
				}
			}

			$info = array(
				'version'      => ltrim( (string) $body['tag_name'], 'vV' ),
				'tag_name'     => (string) $body['tag_name'],
				'html_url'     => isset( $body['html_url'] ) ? (string) $body['html_url'] : 'https://github.com/' . $repo,
				'package'      => $download_url,
				'published_at' => isset( $body['published_at'] ) ? (string) $body['published_at'] : '',
				'changelog'    => isset( $body['body'] ) ? (string) $body['body'] : '',
			);

			set_site_transient( $transient_key, $info, 12 * HOUR_IN_SECONDS );
			return $info;
		}

		/**
		 * Báo bản cập nhật mới lên màn hình Gói mở rộng của WordPress.
		 *
		 * @param mixed $transient Đối tượng update_plugins transient.
		 * @return mixed
		 */
		public function filter_github_update_transient( mixed $transient ): mixed {
			if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
				return $transient;
			}

			$release = $this->fetch_github_latest_release( false );
			if ( null === $release || empty( $release['version'] ) || empty( $release['package'] ) ) {
				return $transient;
			}

			$plugin_file = plugin_basename( __FILE__ );
			if ( version_compare( $release['version'], self::VERSION, '>' ) ) {
				$update              = new \stdClass();
				$update->slug        = dirname( $plugin_file );
				$update->plugin      = $plugin_file;
				$update->new_version = $release['version'];
				$update->url         = $release['html_url'];
				$update->package     = $release['package'];
				$update->tested      = '6.8';
				$update->requires    = '6.5';
				$update->requires_php = '8.1';

				if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
					$transient->response = array();
				}
				$transient->response[ $plugin_file ] = $update;
			}

			return $transient;
		}

		/**
		 * Hiển thị popup "Xem chi tiết phiên bản" khi bấm từ trang Plugins.
		 *
		 * @param mixed  $result Kết quả mặc định.
		 * @param string $action Hành động plugins_api.
		 * @param object $args   Tham số truy vấn.
		 * @return mixed
		 */
		public function filter_github_plugin_info( mixed $result, string $action, object $args ): mixed {
			if ( 'plugin_information' !== $action ) {
				return $result;
			}
			$slug = dirname( plugin_basename( __FILE__ ) );
			if ( ! isset( $args->slug ) || $args->slug !== $slug ) {
				return $result;
			}

			$release = $this->fetch_github_latest_release( false );
			if ( null === $release ) {
				return $result;
			}

			$info                = new \stdClass();
			$info->name          = 'SumStore Core Booster';
			$info->slug          = $slug;
			$info->version       = $release['version'];
			$info->author        = 'SumStore Architecture Team';
			$info->homepage      = $release['html_url'];
			$info->requires      = '6.5';
			$info->tested        = '6.8';
			$info->requires_php  = '8.1';
			$info->last_updated  = $release['published_at'];
			$info->download_link = $release['package'];
			$info->sections      = array(
				'description' => 'Plugin tối ưu lõi siêu nhẹ độc quyền cho WordPress, WooCommerce HPOS & Flatsome.',
				'changelog'   => '' !== trim( $release['changelog'] )
					? nl2br( esc_html( $release['changelog'] ) )
					: 'Phiên bản mới ' . esc_html( $release['version'] ) . ' phát hành từ GitHub.',
			);

			return $info;
		}

		/**
		 * Gắn Token xác thực tự động khi WordPress tải file .zip từ GitHub Private Repo.
		 *
		 * @param array<string, mixed> $args Tham số HTTP request.
		 * @param string               $url  URL đang tải.
		 * @return array<string, mixed>
		 */
		public function filter_github_download_auth( array $args, string $url ): array {
			$token = trim( (string) $this->get_opt( 'gh_token', '' ) );
			$repo  = $this->get_normalized_github_repo();
			if ( '' === $token || '' === $repo ) {
				return $args;
			}
			if ( str_contains( $url, 'api.github.com/repos/' . $repo ) || str_contains( $url, 'github.com/' . $repo ) ) {
				if ( ! isset( $args['headers'] ) || ! is_array( $args['headers'] ) ) {
					$args['headers'] = array();
				}
				$args['headers']['Authorization'] = 'Bearer ' . $token;
				if ( str_contains( $url, '/releases/assets/' ) ) {
					$args['headers']['Accept'] = 'application/octet-stream';
				}
			}
			return $args;
		}

		/**
		 * Đổi lại tên thư mục giải nén từ GitHub zipball (owner-repo-hash/) về đúng tên thư mục plugin hiện tại.
		 *
		 * @param string      $source        Đường dẫn thư mục vừa giải nén.
		 * @param string      $remote_source Đường dẫn gốc tạm.
		 * @param object      $upgrader      Đối tượng WP_Upgrader.
		 * @param array<mixed> $hook_extra   Thông tin bổ sung.
		 * @return string|\WP_Error
		 */
		public function fix_github_extracted_folder_name( string $source, string $remote_source, object $upgrader, array $hook_extra ): string|\WP_Error {
			global $wp_filesystem;

			$plugin_file = plugin_basename( __FILE__ );
			if ( empty( $hook_extra['plugin'] ) || $hook_extra['plugin'] !== $plugin_file ) {
				return $source;
			}

			$expected_slug = dirname( $plugin_file );
			if ( '.' === $expected_slug || '' === $expected_slug || ! is_object( $wp_filesystem ) ) {
				return $source;
			}

			$corrected_source = trailingslashit( $remote_source ) . trailingslashit( $expected_slug );
			$source_slash     = trailingslashit( $source );

			// Nếu gói tải về là zipball toàn bộ repo (chứa src/plugin/sumstore-core-booster.php), chỉ trích xuất đúng 1 file plugin duy nhất.
			$nested_plugin = $source_slash . 'src/plugin/sumstore-core-booster.php';
			if ( ! $wp_filesystem->exists( $source_slash . 'sumstore-core-booster.php' ) && $wp_filesystem->exists( $nested_plugin ) ) {
				if ( $wp_filesystem->is_dir( $corrected_source ) ) {
					$wp_filesystem->delete( $corrected_source, true );
				}
				if ( $wp_filesystem->mkdir( $corrected_source ) && $wp_filesystem->copy( $nested_plugin, $corrected_source . 'sumstore-core-booster.php', true ) ) {
					$wp_filesystem->delete( $source_slash, true );
					return $corrected_source;
				}
				return new \WP_Error( 'sumstore_cb_extract_failed', 'Không thể tách file sumstore-core-booster.php từ gói zipball GitHub.' );
			}

			if ( $source_slash === $corrected_source ) {
				return $source;
			}

			if ( $wp_filesystem->move( $source, $corrected_source, true ) ) {
				return $corrected_source;
			}

			return new \WP_Error( 'sumstore_cb_rename_failed', 'Không thể chuẩn hóa thư mục plugin sau khi tải từ GitHub.' );
		}

		/* =========================================================================
		 * MODULE 5: CHÈN MÃ HEADER / BODY / FOOTER
		 * ========================================================================= */

		private function init_module_code_snippets(): void {
			if ( ! empty( $this->get_opt( 'code_head_enabled' ) ) ) {
				add_action( 'wp_head', array( $this, 'output_head_code' ), 1 );
			}
			if ( ! empty( $this->get_opt( 'code_body_enabled' ) ) ) {
				add_action( 'wp_body_open', array( $this, 'output_body_code' ), 1 );
			}
			if ( ! empty( $this->get_opt( 'code_footer_enabled' ) ) ) {
				add_action( 'wp_footer', array( $this, 'output_footer_code' ), 99 );
			}
		}

		/**
		 * Kiểm tra điều kiện được phép xuất mã Tracking / Script ngoài frontend.
		 */
		private function can_output_custom_code(): bool {
			if ( is_admin() || is_feed() || wp_doing_ajax() || $this->is_rest_request() ) {
				return false;
			}
			if ( ! empty( $this->get_opt( 'code_exclude_admins', 1 ) ) && is_user_logged_in() && current_user_can( 'manage_options' ) ) {
				return false;
			}
			return true;
		}

		public function output_head_code(): void {
			if ( ! $this->can_output_custom_code() ) {
				return;
			}
			$code = (string) $this->get_opt( 'code_head', '' );
			if ( '' !== trim( $code ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo "\n" . $code . "\n";
			}
		}

		public function output_body_code(): void {
			if ( ! $this->can_output_custom_code() ) {
				return;
			}
			$code = (string) $this->get_opt( 'code_body', '' );
			if ( '' !== trim( $code ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo "\n" . $code . "\n";
			}
		}

		public function output_footer_code(): void {
			if ( ! $this->can_output_custom_code() ) {
				return;
			}
			$code = (string) $this->get_opt( 'code_footer', '' );
			if ( '' !== trim( $code ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo "\n" . $code . "\n";
			}
		}

		/* =========================================================================
		 * MODULE 7: BIẾN THỂ SWATCHES PRO (NGUYÊN BẢN 100% SUMSTORE LIGHT SWATCHES PRO v3.4)
		 * ========================================================================= */

		/**
		 * Khởi tạo Module Biến thể Swatches Pro nguyên bản (giữ nguyên toàn bộ code, CSS, JS,
		 * cấu hình ss_swatches_pro_settings và ảnh _ss_product_color_images của bản v3.4).
		 */
		private function init_module_swatches_pro(): void {
			add_action( 'admin_notices', array( $this, 'render_swatches_conflict_notice' ) );

			if ( empty( $this->get_opt( 'sw_enabled', 1 ) ) ) {
				return;
			}

			add_action( 'plugins_loaded', array( $this, 'boot_swatches_pro_module' ), 20 );
		}

		/**
		 * Kích hoạt class nguyên bản SumStore_Core_Swatches_Pro khi bản plugin rời cũ không còn bật.
		 */
		public function boot_swatches_pro_module(): void {
			if ( class_exists( 'SumStore_Light_Swatches_Pro' ) ) {
				return;
			}

			if ( class_exists( 'SumStore_Core_Swatches_Pro' ) ) {
				new SumStore_Core_Swatches_Pro();
			}
		}

		/**
		 * Cảnh báo trong WP-Admin nếu bản plugin rời cũ SumStore Light Swatches Pro vẫn đang bật song song.
		 */
		public function render_swatches_conflict_notice(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			if ( class_exists( 'SumStore_Light_Swatches_Pro' ) ) {
				echo '<div class="notice notice-warning is-dismissible"><p><strong>SumStore Core Booster:</strong> Đã tích hợp nguyên bản 100% <em>SumStore Light Swatches Pro v3.4</em> vào menu <strong>SumStore Core &rarr; Biến thể Swatches Pro</strong>. Bạn có thể vào <strong>Plugin &rarr; Plugin đã cài đặt</strong> để tắt và xóa bản plugin rời cũ (toàn bộ ảnh màu biến thể &amp; cấu hình cũ được giữ nguyên 100%).</p></div>';
			}
		}

		/* =========================================================================
		 * MODULE 8: THANH TOÁN VIỆT NAM SIÊU NHẸ (63 TỈNH/QUẬN/XÃ + PHÍ SHIP PRO)
		 * Kiến trúc Zero-Overhead: 0KB JS/CSS/JSON ngoài trang Thanh toán & Tài khoản.
		 * Dữ liệu Tỉnh/Huyện/Xã lưu file JSON tĩnh + cache localStorage 30 ngày (0ms đổi cấp, 0 admin-ajax).
		 * ========================================================================= */

		/**
		 * Kiểm tra xem plugin Vietnam Checkout cũ (Le Van Toan / devvn-woo-address-selectbox) có đang chạy không.
		 */
		private function is_legacy_vn_checkout_active(): bool {
			return class_exists( 'Woo_Address_Selectbox_Class' ) || defined( 'DEVVN_DWAS_VERSION' ) || function_exists( 'devvn_vietnam_shipping' );
		}

		/**
		 * Khởi tạo Module Thanh toán Việt Nam Siêu Nhẹ & Decor Checkout Pro.
		 */
		private function init_module_vn_checkout(): void {
			add_action( 'admin_notices', array( $this, 'render_vn_checkout_conflict_notice' ) );
			add_action( 'rest_api_init', array( $this, 'register_vn_geo_rest_route' ) );

			if ( did_action( 'plugins_loaded' ) ) {
				$this->boot_module_vn_checkout();
			} else {
				add_action( 'plugins_loaded', array( $this, 'boot_module_vn_checkout' ), 15 );
			}
		}

		/**
		 * Kích hoạt toàn bộ hook WooCommerce cho Thanh toán Việt Nam sau khi mọi plugin đã nạp xong
		 * (tránh kiểm tra sai thứ tự nạp plugin và đảm bảo ưu tiên vượt mọi theme/snippet mặc định).
		 */
		public function boot_module_vn_checkout(): void {
			if ( empty( $this->get_opt( 'vnc_enabled', 0 ) ) ) {
				return;
			}

			// Nếu plugin cũ vẫn đang bật song song, tạm nhường để không xung đột form thanh toán.
			if ( $this->is_legacy_vn_checkout_active() ) {
				return;
			}

			// 1. 63 Tỉnh/Thành phố cho WooCommerce (mảng siêu nhẹ ~2KB để Shipping Zones & Checkout luôn nhận đủ 63 tỉnh).
			add_filter( 'woocommerce_states', array( $this, 'filter_vn_states' ), 999 );
			add_filter( 'default_checkout_billing_country', array( $this, 'filter_default_vn_country' ), 99 );
			add_filter( 'default_checkout_shipping_country', array( $this, 'filter_default_vn_country' ), 99 );
			add_filter( 'woocommerce_localisation_address_formats', array( $this, 'filter_vn_address_format' ), 99 );
			add_filter( 'woocommerce_shipping_package_name', array( $this, 'filter_vn_shipping_package_name' ), 99 );

			// 2. Tối giản, sắp xếp form thanh toán Việt Nam & làm sạch dữ liệu mã số cũ từ plugin devvn (nếu có).
			add_filter( 'woocommerce_default_address_fields', array( $this, 'filter_vn_default_address_fields' ), 9999 );
			add_filter( 'woocommerce_get_country_locale', array( $this, 'filter_vn_country_locale' ), 9999 );
			add_filter( 'woocommerce_billing_fields', array( $this, 'filter_vn_billing_fields' ), 9999 );
			add_filter( 'woocommerce_shipping_fields', array( $this, 'filter_vn_shipping_fields' ), 9999 );
			add_filter( 'woocommerce_checkout_fields', array( $this, 'filter_vn_checkout_fields' ), 9999 );
			add_filter( 'woocommerce_checkout_get_value', array( $this, 'filter_vn_checkout_get_value' ), 99, 2 );

			// 3. Lưu SĐT người nhận & chuẩn hóa Họ tên (tương thích 100% HPOS).
			add_action( 'woocommerce_checkout_create_order', array( $this, 'save_vn_checkout_order_meta' ), 20, 2 );
			if ( ! empty( $this->get_opt( 'vnc_shipping_phone', 1 ) ) ) {
				add_action( 'woocommerce_admin_order_data_after_shipping_address', array( $this, 'display_admin_shipping_phone' ), 20 );
				add_action( 'woocommerce_order_details_after_customer_details', array( $this, 'display_customer_shipping_phone' ), 20 );
				add_action( 'woocommerce_email_customer_details', array( $this, 'display_email_shipping_phone' ), 25, 3 );
			}

			// 4. Tính phí vận chuyển PRO theo Tỉnh/Thành, Quận/Huyện & Miễn phí ship theo giá trị đơn.
			if ( ! empty( $this->get_opt( 'vnc_shipping_enabled', 1 ) ) ) {
				add_filter( 'woocommerce_package_rates', array( $this, 'filter_vn_shipping_rates' ), 99, 2 );
			}

			// 5. Loại bỏ tiêu đề tên phương thức vận chuyển trước giá ship.
			if ( ! empty( $this->get_opt( 'vnc_remove_shipping_label', 0 ) ) ) {
				add_filter( 'woocommerce_cart_shipping_method_full_label', array( $this, 'filter_remove_shipping_method_label' ), 99, 2 );
			}

			// 6. Chuyển ký hiệu ₫ sang VNĐ.
			if ( ! empty( $this->get_opt( 'vnc_vnd_symbol', 0 ) ) ) {
				add_filter( 'woocommerce_currency_symbol', array( $this, 'filter_vnd_currency_symbol' ), 99, 2 );
			}

			// 7. Hỗ trợ chuyển đổi VNĐ sang USD cho PayPal.
			if ( ! empty( $this->get_opt( 'vnc_paypal_vnd_enabled', 0 ) ) ) {
				add_filter( 'woocommerce_paypal_supported_currencies', array( $this, 'filter_paypal_supported_currencies' ), 20 );
				add_filter( 'woocommerce_paypal_args', array( $this, 'filter_paypal_convert_vnd_to_usd' ), 20 );
			}

			// 7b. Cho phép khách sửa số lượng (+/-) và xóa sản phẩm ngay tại bảng "Đơn hàng của bạn" trên trang Thanh toán.
			if ( ! empty( $this->get_opt( 'vnc_checkout_cart_edit', 1 ) ) ) {
				add_filter( 'woocommerce_cart_item_name', array( $this, 'filter_vn_checkout_cart_item_name' ), 30, 3 );
				add_filter( 'woocommerce_checkout_cart_item_quantity', array( $this, 'filter_vn_checkout_cart_item_quantity' ), 30, 3 );
				add_action( 'wp_ajax_ssb_vnc_update_cart_item', array( $this, 'ajax_vn_checkout_update_cart_item' ) );
				add_action( 'wp_ajax_nopriv_ssb_vnc_update_cart_item', array( $this, 'ajax_vn_checkout_update_cart_item' ) );
			}

			// 8. Giao diện Decor Checkout Pro & JS chọn Tỉnh/Phường-Xã CHỈ nạp trên trang Thanh toán / Sửa địa chỉ (0KB ở mọi trang khác).
			if ( ! is_admin() && ! $this->is_rest_request() ) {
				if ( ! empty( $this->get_opt( 'vnc_ui_decor_enabled', 1 ) ) ) {
					add_filter( 'body_class', array( $this, 'filter_vn_checkout_body_class' ), 20 );
					if ( ! empty( $this->get_opt( 'vnc_ui_show_steps', 1 ) ) ) {
						add_action( 'woocommerce_before_checkout_form', array( $this, 'render_vn_checkout_stepper' ), 5 );
					}
					if ( ! empty( $this->get_opt( 'vnc_ui_show_trust', 1 ) ) ) {
						add_action( 'woocommerce_review_order_after_submit', array( $this, 'render_vn_checkout_trust_strip' ), 30 );
					}
				}
				add_action( 'wp_footer', array( $this, 'output_vn_checkout_assets' ), 95 );
			}
		}

		/**
		 * Cảnh báo nếu plugin Vietnam Checkout cũ vẫn đang bật song song.
		 */
		public function render_vn_checkout_conflict_notice(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			if ( $this->is_legacy_vn_checkout_active() ) {
				echo '<div class="notice notice-warning is-dismissible"><p><strong>SumStore Core Booster:</strong> Đã tích hợp module <strong>Thanh toán Việt Nam Siêu Nhẹ</strong> (0KB ngoài trang Thanh toán, lưu cache tĩnh không tải lại danh sách tỉnh thành) tại <strong>SumStore Core &rarr; Thanh toán Việt Nam</strong>. Để tránh trùng lặp, hãy tắt plugin cũ <em>Vietnam Checkout for WooCommerce</em> rồi bật công tắc Thanh toán Việt Nam trong SumStore Core.</p></div>';
			}
		}

		/**
		 * Danh sách chuẩn 34 Tỉnh/Thành phố Việt Nam theo mô hình hành chính 2 cấp mới (6 TP trực thuộc TW đặt đầu).
		 *
		 * @return array<string, string>
		 */
		public static function get_vn_provinces(): array {
			return array(
				'HOCHIMINH'  => 'TP. Hồ Chí Minh',
				'HANOI'      => 'TP. Hà Nội',
				'DANANG'     => 'TP. Đà Nẵng',
				'HAIPHONG'   => 'TP. Hải Phòng',
				'CANTHO'     => 'TP. Cần Thơ',
				'HUE'        => 'TP. Huế',
				'ANGIANG'    => 'An Giang',
				'BACNINH'    => 'Bắc Ninh',
				'CAMAU'      => 'Cà Mau',
				'CAOBANG'    => 'Cao Bằng',
				'DAKLAK'     => 'Đắk Lắk',
				'DIENBIEN'   => 'Điện Biên',
				'DONGNAI'    => 'Đồng Nai',
				'DONGTHAP'   => 'Đồng Tháp',
				'GIALAI'     => 'Gia Lai',
				'HATINH'     => 'Hà Tĩnh',
				'HUNGYEN'    => 'Hưng Yên',
				'KHANHHOA'   => 'Khánh Hòa',
				'LAICHAU'    => 'Lai Châu',
				'LAMDONG'    => 'Lâm Đồng',
				'LANGSON'    => 'Lạng Sơn',
				'LAOCAI'     => 'Lào Cai',
				'NGHEAN'     => 'Nghệ An',
				'NINHBINH'   => 'Ninh Bình',
				'PHUTHO'     => 'Phú Thọ',
				'QUANGNGAI'  => 'Quảng Ngãi',
				'QUANGNINH'  => 'Quảng Ninh',
				'QUANGTRI'   => 'Quảng Trị',
				'SONLA'      => 'Sơn La',
				'TAYNINH'    => 'Tây Ninh',
				'THAINGUYEN' => 'Thái Nguyên',
				'THANHHOA'   => 'Thanh Hóa',
				'TUYENQUANG' => 'Tuyên Quang',
				'VINHLONG'   => 'Vĩnh Long',
			);
		}

		/**
		 * Chuẩn hóa chuỗi tiếng Việt không dấu để khớp tên Tỉnh/Thành phố & Phường/Xã chính xác.
		 */
		private function normalize_vn_geo_key( string $text ): string {
			$str = mb_strtolower( trim( $text ), 'UTF-8' );
			$map = array(
				'/(à|á|ạ|ả|ã|â|ầ|ấ|ậ|ẩ|ẫ|ă|ằ|ắ|ặ|ẳ|ẵ)/u' => 'a',
				'/(è|é|ẹ|ẻ|ẽ|ê|ề|ế|ệ|ể|ễ)/u'             => 'e',
				'/(ì|í|ị|ỉ|ĩ)/u'                         => 'i',
				'/(ò|ó|ọ|ỏ|õ|ô|ồ|ố|ộ|ổ|ỗ|ơ|ờ|ớ|ợ|ở|ỡ)/u' => 'o',
				'/(ù|ú|ụ|ủ|ũ|ư|ừ|ứ|ự|ử|ữ)/u'             => 'u',
				'/(ỳ|ý|ỵ|ỷ|ỹ)/u'                         => 'y',
				'/đ/u'                                   => 'd',
			);
			foreach ( $map as $pattern => $rep ) {
				$str = (string) preg_replace( $pattern, $rep, $str );
			}
			$str = (string) preg_replace( '/^(thanh pho|tp\.?|tinh)\s+/i', '', $str );
			$str = (string) preg_replace( '/[^a-z0-9]+/', '', $str );
			return strtoupper( $str );
		}

		/**
		 * Đường dẫn tuyệt đối & URL của file JSON tĩnh chứa 34 Tỉnh / ~3.321 Phường-Xã (~55KB siêu nhẹ).
		 *
		 * @return array{dir:string,path:string,url:string}
		 */
		private function get_vn_geo_cache_file(): array {
			$upload = wp_upload_dir();
			$dir    = trailingslashit( (string) ( $upload['basedir'] ?? WP_CONTENT_DIR . '/uploads' ) ) . 'sumstore-core';
			$url    = trailingslashit( (string) ( $upload['baseurl'] ?? content_url( 'uploads' ) ) ) . 'sumstore-core/vn-geo-2cap.json';
			return array(
				'dir'  => $dir,
				'path' => $dir . '/vn-geo-2cap.json',
				'url'  => $url,
			);
		}

		/**
		 * Thông tin trạng thái file cache tĩnh 2 cấp (34 Tỉnh/Thành -> Phường/Xã) cho trang quản trị.
		 *
		 * @return array{exists:bool,size_kb:float,provinces:int,wards:int,updated_at:string,url:string}
		 */
		private function get_vn_geo_cache_status(): array {
			$info = $this->get_vn_geo_cache_file();
			$out  = array(
				'exists'     => false,
				'size_kb'    => 0.0,
				'provinces'  => 0,
				'wards'      => 0,
				'updated_at' => '',
				'url'        => $info['url'],
			);

			if ( ! file_exists( $info['path'] ) ) {
				return $out;
			}

			$raw = file_get_contents( $info['path'] );
			if ( ! is_string( $raw ) || '' === $raw ) {
				return $out;
			}

			$data = json_decode( $raw, true );
			if ( ! is_array( $data ) || empty( $data['d'] ) || ! is_array( $data['d'] ) ) {
				return $out;
			}

			$w_cnt = 0;
			foreach ( $data['d'] as $wards ) {
				if ( is_array( $wards ) ) {
					$w_cnt += count( $wards );
				}
			}

			$mtime             = @filemtime( $info['path'] );
			$out['exists']     = true;
			$out['size_kb']    = round( strlen( $raw ) / 1024, 1 );
			$out['provinces']  = count( $data['d'] );
			$out['wards']      = $w_cnt;
			$out['updated_at'] = $mtime ? wp_date( 'H:i d/m/Y', (int) $mtime ) : '';

			return $out;
		}

		/**
		 * Đồng bộ 1 lần dữ liệu hành chính 2 cấp mới (34 Tỉnh/Thành phố & ~3.321 Phường/Xã/Đặc khu) về file JSON tĩnh siêu gọn (~55KB).
		 *
		 * @return array{ok:bool,message:string,data:array<string,mixed>}
		 */
		private function sync_vn_geo_static_cache(): array {
			$provinces = self::get_vn_provinces();
			$valid_map = array();
			foreach ( $provinces as $code => $label ) {
				$valid_map[ $code ]                                 = $code;
				$valid_map[ $this->normalize_vn_geo_key( $label ) ] = $code;
			}
			// Alias chuẩn cho các API hành chính 2 cấp Việt Nam.
			$valid_map['HCM']          = 'HOCHIMINH';
			$valid_map['TPHCM']        = 'HOCHIMINH';
			$valid_map['TPHOCHIMINH']  = 'HOCHIMINH';
			$valid_map['THUATHIENHUE'] = 'HUE';
			$valid_map['TPHUE']        = 'HUE';
			$valid_map['DAKLAK']       = 'DAKLAK';
			$valid_map['DACLAC']       = 'DAKLAK';

			$compact = array();

			// Nguồn 1: provinces.open-api.vn v2 (chuẩn 34 tỉnh/thành & ~3.321 phường/xã/đặc khu mới).
			$resp = wp_remote_get(
				'https://provinces.open-api.vn/api/v2/?depth=2',
				array(
					'timeout' => 18,
					'headers' => array( 'Accept' => 'application/json' ),
				)
			);

			if ( ! is_wp_error( $resp ) && 200 === (int) wp_remote_retrieve_response_code( $resp ) ) {
				$json = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
				if ( is_array( $json ) && count( $json ) >= 30 ) {
					foreach ( $json as $p ) {
						if ( empty( $p['name'] ) || ! is_array( $p['wards'] ?? null ) ) {
							continue;
						}
						$norm = $this->normalize_vn_geo_key( (string) $p['name'] );
						$code = $valid_map[ $norm ] ?? '';
						if ( '' === $code ) {
							continue;
						}
						$wards = array();
						foreach ( $p['wards'] as $w ) {
							$w_name = isset( $w['name'] ) ? trim( (string) $w['name'] ) : '';
							if ( '' !== $w_name ) {
								$wards[] = $w_name;
							}
						}
						if ( ! empty( $wards ) ) {
							$compact[ $code ] = array_values( array_unique( $wards ) );
						}
					}
				}
			}

			// Nguồn 2 (dự phòng): esgoo.net bản hành chính 2 cấp mới (34 tỉnh).
			if ( count( $compact ) < 30 ) {
				$resp2 = wp_remote_get(
					'https://esgoo.net/api-tinhthanh-new/4/0.htm',
					array(
						'timeout' => 18,
						'headers' => array( 'Accept' => 'application/json' ),
					)
				);
				if ( ! is_wp_error( $resp2 ) && 200 === (int) wp_remote_retrieve_response_code( $resp2 ) ) {
					$json2 = json_decode( (string) wp_remote_retrieve_body( $resp2 ), true );
					$rows  = is_array( $json2['data'] ?? null ) ? $json2['data'] : array();
					if ( count( $rows ) >= 30 ) {
						$compact = array();
						foreach ( $rows as $p ) {
							$p_name = (string) ( $p['full_name'] ?? $p['name'] ?? '' );
							$norm   = $this->normalize_vn_geo_key( $p_name );
							$code   = $valid_map[ $norm ] ?? '';
							if ( '' === $code || ! is_array( $p['data2'] ?? null ) ) {
								continue;
							}
							$wards = array();
							foreach ( $p['data2'] as $w ) {
								$w_name = trim( (string) ( $w['full_name'] ?? $w['name'] ?? '' ) );
								if ( '' !== $w_name ) {
									$wards[] = $w_name;
								}
							}
							if ( ! empty( $wards ) ) {
								$compact[ $code ] = array_values( array_unique( $wards ) );
							}
						}
					}
				}
			}

			if ( count( $compact ) < 30 ) {
				return array(
					'ok'      => false,
					'message' => 'Máy chủ tạm thời không kết nối được API hành chính 2 cấp (34 tỉnh). Hệ thống sẽ tự tải trực tiếp qua trình duyệt khách tại trang Thanh toán và lưu cache 30 ngày.',
					'data'    => array(),
				);
			}

			$payload = array(
				'v' => 2,
				't' => time(),
				'd' => $compact,
			);

			$file_info = $this->get_vn_geo_cache_file();
			if ( ! file_exists( $file_info['dir'] ) ) {
				wp_mkdir_p( $file_info['dir'] );
			}

			$encoded = wp_json_encode( $payload, JSON_UNESCAPED_UNICODE );
			if ( is_string( $encoded ) && '' !== $encoded ) {
				@file_put_contents( $file_info['path'], $encoded );
			}

			$total_w = 0;
			foreach ( $compact as $ws ) {
				$total_w += count( $ws );
			}

			return array(
				'ok'      => true,
				'message' => 'Đã đồng bộ dữ liệu 2 cấp mới thành công (' . count( $compact ) . ' Tỉnh/Thành • ' . $total_w . ' Phường/Xã)!',
				'data'    => $payload,
			);
		}

		/**
		 * Đăng ký REST endpoint siêu nhẹ phục vụ tự tạo cache tĩnh 2 cấp lần đầu nếu Admin chưa bấm đồng bộ.
		 */
		public function register_vn_geo_rest_route(): void {
			register_rest_route(
				'sumstore-core/v1',
				'/vn-geo',
				array(
					'methods'             => 'GET',
					'permission_callback' => '__return_true',
					'callback'            => array( $this, 'rest_get_vn_geo' ),
				)
			);
		}

		/**
		 * Trả về JSON 34 Tỉnh/Phường-Xã (2 cấp) gọn nhẹ (~55KB).
		 *
		 * @return \WP_REST_Response
		 */
		public function rest_get_vn_geo(): \WP_REST_Response {
			$file_info = $this->get_vn_geo_cache_file();
			if ( file_exists( $file_info['path'] ) ) {
				$raw = file_get_contents( $file_info['path'] );
				if ( is_string( $raw ) && '' !== $raw ) {
					$decoded = json_decode( $raw, true );
					if ( is_array( $decoded ) && ! empty( $decoded['d'] ) ) {
						$res = new \WP_REST_Response( $decoded, 200 );
						$res->header( 'Cache-Control', 'public, max-age=2592000' );
						return $res;
					}
				}
			}

			$synced = $this->sync_vn_geo_static_cache();
			if ( $synced['ok'] && ! empty( $synced['data'] ) ) {
				$res = new \WP_REST_Response( $synced['data'], 200 );
				$res->header( 'Cache-Control', 'public, max-age=2592000' );
				return $res;
			}

			return new \WP_REST_Response( array( 'v' => 0, 'd' => array() ), 200 );
		}

		/**
		 * Gắn danh sách 34 Tỉnh/Thành phố (2 cấp mới) vào quốc gia VN của WooCommerce.
		 *
		 * @param array<string, array<string, string>> $states Danh sách tỉnh thành.
		 * @return array<string, array<string, string>>
		 */
		public function filter_vn_states( array $states ): array {
			$states['VN'] = self::get_vn_provinces();
			return $states;
		}

		/**
		 * Mặc định quốc gia thanh toán/giao hàng là Việt Nam (VN).
		 */
		public function filter_default_vn_country( mixed $country ): string {
			return 'VN';
		}

		/**
		 * Chuẩn hóa định dạng hiển thị địa chỉ Việt Nam 2 cấp: Số nhà, Phường/Xã, Tỉnh/Thành phố.
		 *
		 * @param array<string, string> $formats Định dạng theo mã quốc gia.
		 * @return array<string, string>
		 */
		public function filter_vn_address_format( array $formats ): array {
			$formats['VN'] = "{name}\n{address_1}\n{city}\n{state}";
			return $formats;
		}

		/**
		 * Việt hóa tiêu đề gói giao hàng "Shipment" / "Shipping" trong bảng Đơn hàng của bạn.
		 */
		public function filter_vn_shipping_package_name( mixed $name ): string {
			$raw = trim( (string) $name );
			if ( '' === $raw || in_array( strtolower( $raw ), array( 'shipping', 'shipment', 'shipping 1' ), true ) ) {
				return 'Vận chuyển';
			}
			return $raw;
		}

		/**
		 * Chuyển đổi mã tỉnh cũ (63 tỉnh cũ, mã số GSO hoặc viết tắt SG/HN) sang đúng mã 34 tỉnh/thành mới sau sáp nhập.
		 */
		private function normalize_legacy_vn_state_code( string $val ): string {
			$raw = strtoupper( trim( $val ) );
			if ( '' === $raw ) {
				return '';
			}
			$provinces = self::get_vn_provinces();
			if ( isset( $provinces[ $raw ] ) ) {
				return $raw;
			}
			$legacy_map = array(
				// Ánh xạ tỉnh cũ sáp nhập về 34 tỉnh mới.
				'BINHDUONG' => 'HOCHIMINH', 'BARIAVUNGTAU' => 'HOCHIMINH',
				'HAIDUONG' => 'HAIPHONG', 'QUANGNAM' => 'DANANG', 'THUATHIENHUE' => 'HUE',
				'BACGIANG' => 'BACNINH', 'THAIBINH' => 'HUNGYEN',
				'NAMDINH' => 'NINHBINH', 'HANAM' => 'NINHBINH',
				'VINHPHUC' => 'PHUTHO', 'HOABINH' => 'PHUTHO',
				'HAGIANG' => 'TUYENQUANG', 'YENBAI' => 'LAOCAI', 'BACKAN' => 'THAINGUYEN',
				'QUANGBINH' => 'QUANGTRI', 'KONTUM' => 'QUANGNGAI', 'BINHDINH' => 'GIALAI',
				'PHUYEN' => 'DAKLAK', 'NINHTHUAN' => 'KHANHHOA',
				'DAKNONG' => 'LAMDONG', 'BINHTHUAN' => 'LAMDONG',
				'BINHPHUOC' => 'DONGNAI', 'LONGAN' => 'TAYNINH', 'TIENGIANG' => 'DONGTHAP',
				'BENTRE' => 'VINHLONG', 'TRAVINH' => 'VINHLONG', 'KIENGIANG' => 'ANGIANG',
				'HAUGIANG' => 'CANTHO', 'SOCTRANG' => 'CANTHO', 'BACLIEU' => 'CAMAU',
				// Ánh xạ mã số GSO cũ (devvn).
				'01' => 'HANOI', '02' => 'TUYENQUANG', '04' => 'CAOBANG', '06' => 'THAINGUYEN', '08' => 'TUYENQUANG',
				'10' => 'LAOCAI', '11' => 'DIENBIEN', '12' => 'LAICHAU', '14' => 'SONLA', '15' => 'LAOCAI',
				'17' => 'PHUTHO', '19' => 'THAINGUYEN', '20' => 'LANGSON', '22' => 'QUANGNINH', '24' => 'BACNINH',
				'25' => 'PHUTHO', '26' => 'PHUTHO', '27' => 'BACNINH', '30' => 'HAIPHONG', '31' => 'HAIPHONG',
				'33' => 'HUNGYEN', '34' => 'HUNGYEN', '35' => 'NINHBINH', '36' => 'NINHBINH', '37' => 'NINHBINH',
				'38' => 'THANHHOA', '40' => 'NGHEAN', '42' => 'HATINH', '44' => 'QUANGTRI', '45' => 'QUANGTRI',
				'46' => 'HUE', '48' => 'DANANG', '49' => 'DANANG', '51' => 'QUANGNGAI', '52' => 'GIALAI',
				'54' => 'DAKLAK', '56' => 'KHANHHOA', '58' => 'KHANHHOA', '60' => 'LAMDONG', '62' => 'QUANGNGAI',
				'64' => 'GIALAI', '66' => 'DAKLAK', '67' => 'LAMDONG', '68' => 'LAMDONG', '70' => 'DONGNAI',
				'72' => 'TAYNINH', '74' => 'HOCHIMINH', '75' => 'DONGNAI', '77' => 'HOCHIMINH', '79' => 'HOCHIMINH',
				'80' => 'TAYNINH', '82' => 'DONGTHAP', '83' => 'VINHLONG', '84' => 'VINHLONG', '86' => 'VINHLONG',
				'87' => 'DONGTHAP', '89' => 'ANGIANG', '91' => 'ANGIANG', '92' => 'CANTHO', '93' => 'CANTHO',
				'94' => 'CANTHO', '95' => 'CAMAU', '96' => 'CAMAU',
				'SG' => 'HOCHIMINH', 'HCM' => 'HOCHIMINH', 'HN' => 'HANOI', 'DN' => 'DANANG', 'HP' => 'HAIPHONG', 'CT' => 'CANTHO',
			);
			if ( isset( $legacy_map[ $raw ] ) ) {
				return $legacy_map[ $raw ];
			}
			$norm = $this->normalize_vn_geo_key( $val );
			if ( isset( $provinces[ $norm ] ) ) {
				return $norm;
			}
			return $legacy_map[ $norm ] ?? '';
		}

		/**
		 * Làm sạch giá trị địa chỉ cũ còn lưu trong user_meta (bỏ mã số rác hoặc tên Quận/Huyện cũ không còn dùng ở mô hình 2 cấp).
		 */
		public function filter_vn_checkout_get_value( mixed $value, string $input ): mixed {
			if ( 'billing_country' === $input || 'shipping_country' === $input ) {
				return ( is_string( $value ) && '' !== $value ) ? $value : 'VN';
			}
			if ( 'billing_state' === $input || 'shipping_state' === $input ) {
				$raw = is_string( $value ) ? $value : '';
				if ( '' === $raw && is_user_logged_in() ) {
					$raw = (string) get_user_meta( get_current_user_id(), $input, true );
				}
				return '' !== $raw ? $this->normalize_legacy_vn_state_code( $raw ) : '';
			}
			if ( 'billing_city' === $input || 'shipping_city' === $input ) {
				$raw = is_string( $value ) ? trim( $value ) : '';
				if ( '' === $raw && is_user_logged_in() ) {
					$raw = trim( (string) get_user_meta( get_current_user_id(), $input, true ) );
				}
				if ( '' !== $raw && ( preg_match( '/^\d+$/', $raw ) || preg_match( '/^(Quận|Huyện|Thị xã)\s+/ui', $raw ) ) ) {
					return '';
				}
				return $raw;
			}
			return $value;
		}

		/**
		 * Khóa locale VN 2 cấp cho address-i18n.js của WooCommerce (Tỉnh/Thành phố -> Phường/Xã, bỏ hẳn address_2/postcode/company).
		 *
		 * @param array<string, array<string, mixed>> $locales Locale từng quốc gia.
		 * @return array<string, array<string, mixed>>
		 */
		public function filter_vn_country_locale( array $locales ): array {
			$hide_unnecessary = ! empty( $this->get_opt( 'vnc_hide_unnecessary', 1 ) );
			$address_last     = ! empty( $this->get_opt( 'vnc_address_last', 1 ) );

			$locales['VN'] = array(
				'state'     => array(
					'label'       => 'Tỉnh / Thành phố',
					'placeholder' => 'Chọn Tỉnh / Thành phố',
					'required'    => true,
					'hidden'      => false,
					'priority'    => 30,
				),
				'city'      => array(
					'label'       => 'Phường / Xã / Đặc khu',
					'placeholder' => 'Chọn Phường / Xã',
					'required'    => true,
					'hidden'      => false,
					'priority'    => 40,
				),
				'address_2' => array(
					'required' => false,
					'hidden'   => true,
				),
				'address_1' => array(
					'label'       => 'Địa chỉ cụ thể',
					'placeholder' => 'Số nhà, tên đường, tòa nhà...',
					'required'    => true,
					'priority'    => $address_last ? 50 : 28,
				),
				'postcode'  => array(
					'required' => false,
					'hidden'   => $hide_unnecessary,
				),
				'company'   => array(
					'required' => false,
					'hidden'   => $hide_unnecessary,
				),
			);

			return $locales;
		}

		/**
		 * Tùy chỉnh trường địa chỉ mặc định 2 cấp (dùng chung cho Billing, Shipping và My Account).
		 *
		 * @param array<string, array<string, mixed>> $fields Các trường địa chỉ.
		 * @return array<string, array<string, mixed>>
		 */
		public function filter_vn_default_address_fields( array $fields ): array {
			$merge_fullname   = ! empty( $this->get_opt( 'vnc_merge_fullname', 1 ) );
			$address_last     = ! empty( $this->get_opt( 'vnc_address_last', 1 ) );
			$hide_unnecessary = ! empty( $this->get_opt( 'vnc_hide_unnecessary', 1 ) );

			if ( $merge_fullname ) {
				if ( isset( $fields['first_name'] ) ) {
					$fields['first_name']['required'] = false;
					$fields['first_name']['class']    = array( 'ssb-vnc-hidden-field' );
				}
				if ( isset( $fields['last_name'] ) ) {
					$fields['last_name']['label']       = 'Họ và tên';
					$fields['last_name']['placeholder'] = 'Nhập họ và tên đầy đủ';
					$fields['last_name']['required']    = true;
					$fields['last_name']['class']       = array( 'form-row-wide' );
					$fields['last_name']['priority']    = 10;
				}
			}

			if ( $hide_unnecessary ) {
				if ( isset( $fields['company'] ) ) {
					$fields['company']['required'] = false;
					$fields['company']['class']    = array( 'ssb-vnc-hidden-field' );
				}
				if ( isset( $fields['postcode'] ) ) {
					$fields['postcode']['required'] = false;
					$fields['postcode']['class']    = array( 'ssb-vnc-hidden-field' );
				}
				if ( isset( $fields['country'] ) ) {
					$fields['country']['class'] = array( 'ssb-vnc-hidden-field' );
				}
			}

			if ( isset( $fields['state'] ) ) {
				$fields['state']['label']       = 'Tỉnh / Thành phố';
				$fields['state']['placeholder'] = 'Chọn Tỉnh / Thành phố';
				$fields['state']['required']    = true;
				$fields['state']['class']       = array( 'form-row-first', 'address-field' );
				$fields['state']['priority']    = 30;
			}

			if ( isset( $fields['city'] ) ) {
				$fields['city']['label']       = 'Phường / Xã / Đặc khu';
				$fields['city']['placeholder'] = 'Chọn Phường / Xã';
				$fields['city']['required']    = true;
				$fields['city']['class']       = array( 'form-row-last', 'address-field' );
				$fields['city']['priority']    = 40;
			}

			if ( isset( $fields['address_2'] ) ) {
				$fields['address_2']['required'] = false;
				$fields['address_2']['class']    = array( 'ssb-vnc-hidden-field' );
			}

			if ( isset( $fields['address_1'] ) ) {
				$fields['address_1']['label']       = 'Địa chỉ cụ thể';
				$fields['address_1']['placeholder'] = 'Số nhà, tên đường, tòa nhà...';
				$fields['address_1']['required']    = true;
				$fields['address_1']['class']       = array( 'form-row-wide', 'address-field' );
				$fields['address_1']['priority']    = $address_last ? 50 : 28;
			}

			return $fields;
		}

		/**
		 * Đảm bảo trường Billing luôn đúng thứ tự: Họ tên -> SĐT + Email -> Tỉnh/TP + Phường/Xã -> Địa chỉ cụ thể.
		 *
		 * @param array<string, array<string, mixed>> $fields Danh sách trường Billing.
		 * @return array<string, array<string, mixed>>
		 */
		public function filter_vn_billing_fields( array $fields ): array {
			return $this->apply_vn_group_fields( $fields, 'billing' );
		}

		/**
		 * Đảm bảo trường Shipping luôn chuẩn 2 cấp + SĐT người nhận.
		 *
		 * @param array<string, array<string, mixed>> $fields Danh sách trường Shipping.
		 * @return array<string, array<string, mixed>>
		 */
		public function filter_vn_shipping_fields( array $fields ): array {
			return $this->apply_vn_group_fields( $fields, 'shipping' );
		}

		/**
		 * Áp dụng cấu trúc 2 cấp Việt Nam + sắp xếp chuẩn ưu tiên (uasort) để SĐT luôn nằm ngay sau Họ và tên.
		 *
		 * @param array<string, array<string, mixed>> $group_fields Các trường trong nhóm.
		 * @param string                              $group        Tên nhóm ('billing' hoặc 'shipping').
		 * @return array<string, array<string, mixed>>
		 */
		private function apply_vn_group_fields( array $group_fields, string $group ): array {
			$merge_fullname   = ! empty( $this->get_opt( 'vnc_merge_fullname', 1 ) );
			$address_last     = ! empty( $this->get_opt( 'vnc_address_last', 1 ) );
			$hide_unnecessary = ! empty( $this->get_opt( 'vnc_hide_unnecessary', 1 ) );
			$email_optional   = ! empty( $this->get_opt( 'vnc_email_optional', 1 ) );
			$shipping_phone   = ! empty( $this->get_opt( 'vnc_shipping_phone', 1 ) );

			if ( $merge_fullname ) {
				unset( $group_fields[ $group . '_first_name' ] );
				if ( isset( $group_fields[ $group . '_last_name' ] ) ) {
					$group_fields[ $group . '_last_name' ]['label']       = 'shipping' === $group ? 'Họ và tên người nhận' : 'Họ và tên';
					$group_fields[ $group . '_last_name' ]['placeholder'] = 'Nhập họ và tên đầy đủ';
					$group_fields[ $group . '_last_name' ]['required']    = true;
					$group_fields[ $group . '_last_name' ]['class']       = array( 'form-row-wide', 'ssb-vnc-f-name' );
					$group_fields[ $group . '_last_name' ]['priority']    = 10;
				}
			}

			if ( $hide_unnecessary ) {
				unset( $group_fields[ $group . '_company' ] );
				unset( $group_fields[ $group . '_postcode' ] );
				if ( isset( $group_fields[ $group . '_country' ] ) ) {
					$group_fields[ $group . '_country' ]['default']  = 'VN';
					$group_fields[ $group . '_country' ]['class']    = array( 'ssb-vnc-hidden-field' );
					$group_fields[ $group . '_country' ]['priority'] = 99;
				}
			}

			// Hàng 2: Số điện thoại ngay sau Họ và tên, cùng hàng với Email.
			if ( 'billing' === $group ) {
				if ( isset( $group_fields['billing_phone'] ) ) {
					$group_fields['billing_phone']['label']       = 'Số điện thoại';
					$group_fields['billing_phone']['placeholder'] = 'Nhập số điện thoại nhận hàng';
					$group_fields['billing_phone']['required']    = true;
					$group_fields['billing_phone']['class']       = array( 'form-row-first', 'ssb-vnc-f-phone' );
					$group_fields['billing_phone']['priority']    = 20;
				}
				if ( isset( $group_fields['billing_email'] ) ) {
					$group_fields['billing_email']['label']       = 'Email';
					$group_fields['billing_email']['placeholder'] = $email_optional ? 'Email nhận thông báo đơn hàng' : 'Nhập địa chỉ email';
					$group_fields['billing_email']['required']    = ! $email_optional;
					$group_fields['billing_email']['class']       = array( 'form-row-last', 'ssb-vnc-f-email' );
					$group_fields['billing_email']['priority']    = 25;
				}
			} elseif ( 'shipping' === $group && $shipping_phone ) {
				$group_fields['shipping_phone'] = array(
					'type'        => 'tel',
					'label'       => 'Số điện thoại người nhận',
					'placeholder' => 'Nhập số điện thoại người nhận hàng',
					'required'    => true,
					'class'       => array( 'form-row-wide', 'ssb-vnc-f-phone' ),
					'validate'    => array( 'phone' ),
					'priority'    => 20,
				);
			}

			// Hàng 3 (2 cấp hành chính mới): Cấp 1 = 34 Tỉnh / Thành phố.
			$province_options = array( '' => 'Chọn Tỉnh / Thành phố' ) + self::get_vn_provinces();
			$group_fields[ $group . '_state' ] = array_merge(
				is_array( $group_fields[ $group . '_state' ] ?? null ) ? $group_fields[ $group . '_state' ] : array(),
				array(
					'type'        => 'select',
					'label'       => 'Tỉnh / Thành phố',
					'placeholder' => 'Chọn Tỉnh / Thành phố',
					'options'     => $province_options,
					'required'    => true,
					'hidden'      => false,
					'class'       => array( 'form-row-first', 'address-field', 'update_totals_on_change', 'ssb-vnc-state-row', 'ssb-vnc-f-state' ),
					'input_class' => array( 'ssb-vnc-select', 'ssb-vnc-state-select' ),
					'priority'    => 30,
				)
			);

			// Hàng 3 (2 cấp hành chính mới): Cấp 2 = Phường / Xã / Đặc khu (lưu vào trường city chuẩn WooCommerce).
			$city_key  = $group . '_city';
			$posted_ct = isset( $_POST[ $city_key ] ) && is_string( $_POST[ $city_key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $city_key ] ) ) : '';
			$city_opts = array( '' => 'Chọn Phường / Xã' );
			if ( '' !== $posted_ct && ! preg_match( '/^\d+$/', $posted_ct ) ) {
				$city_opts[ $posted_ct ] = $posted_ct;
			}
			$group_fields[ $city_key ] = array_merge(
				is_array( $group_fields[ $city_key ] ?? null ) ? $group_fields[ $city_key ] : array(),
				array(
					'type'        => 'select',
					'label'       => 'Phường / Xã / Đặc khu',
					'placeholder' => 'Chọn Phường / Xã',
					'options'     => $city_opts,
					'required'    => true,
					'hidden'      => false,
					'class'       => array( 'form-row-last', 'address-field', 'ssb-vnc-ward-row', 'ssb-vnc-f-ward' ),
					'input_class' => array( 'ssb-vnc-select', 'ssb-vnc-ward-select' ),
					'priority'    => 40,
				)
			);

			// Bỏ hoàn toàn cấp thứ 3 (address_2) theo mô hình hành chính 2 cấp mới.
			unset( $group_fields[ $group . '_address_2' ] );

			// Hàng 4 (Full-width): Địa chỉ cụ thể xuống cuối cùng.
			if ( isset( $group_fields[ $group . '_address_1' ] ) ) {
				$group_fields[ $group . '_address_1' ]['label']       = 'Địa chỉ cụ thể';
				$group_fields[ $group . '_address_1' ]['placeholder'] = 'Số nhà, tên đường, khu phố, tòa nhà...';
				$group_fields[ $group . '_address_1' ]['required']    = true;
				$group_fields[ $group . '_address_1' ]['class']       = array( 'form-row-wide', 'address-field', 'ssb-vnc-f-addr' );
				$group_fields[ $group . '_address_1' ]['priority']    = $address_last ? 50 : 28;
			}

			// Sắp xếp lại thứ tự khóa mảng theo priority để HTML render chuẩn thứ tự Họ tên -> SĐT -> Email -> Tỉnh -> Phường/Xã -> Địa chỉ.
			uasort(
				$group_fields,
				static function ( array $a, array $b ): int {
					$pa = isset( $a['priority'] ) ? (int) $a['priority'] : 50;
					$pb = isset( $b['priority'] ) ? (int) $b['priority'] : 50;
					return $pa <=> $pb;
				}
			);

			return $group_fields;
		}

		/**
		 * Tinh chỉnh chi tiết form Checkout (Billing & Shipping) theo thói quen đặt hàng 2 cấp tại Việt Nam.
		 *
		 * @param array<string, array<string, mixed>> $fields Toàn bộ trường checkout.
		 * @return array<string, array<string, mixed>>
		 */
		public function filter_vn_checkout_fields( array $fields ): array {
			foreach ( array( 'billing', 'shipping' ) as $group ) {
				if ( ! empty( $fields[ $group ] ) && is_array( $fields[ $group ] ) ) {
					$fields[ $group ] = $this->apply_vn_group_fields( $fields[ $group ], $group );
				}
			}

			if ( isset( $fields['order']['order_comments'] ) ) {
				$fields['order']['order_comments']['label']       = 'Ghi chú đơn hàng';
				$fields['order']['order_comments']['placeholder'] = 'Ghi chú giao hàng (vd: giao giờ hành chính, gọi trước khi giao, chọn size...)';
				$fields['order']['order_comments']['class']       = array( 'form-row-wide' );
			}

			return $fields;
		}

		/**
		 * Lưu Số điện thoại người nhận & làm sạch họ tên chuẩn HPOS ($order->update_meta_data) khi tạo đơn hàng.
		 *
		 * @param \WC_Order            $order Đơn hàng.
		 * @param array<string, mixed> $data  Dữ liệu checkout.
		 */
		public function save_vn_checkout_order_meta( \WC_Order $order, array $data ): void {
			if ( ! empty( $this->get_opt( 'vnc_merge_fullname', 1 ) ) ) {
				if ( ! empty( $data['billing_last_name'] ) ) {
					$order->set_billing_first_name( '' );
				}
				if ( ! empty( $data['shipping_last_name'] ) ) {
					$order->set_shipping_first_name( '' );
				}
			}

			if ( ! empty( $this->get_opt( 'vnc_shipping_phone', 1 ) ) && ! empty( $data['shipping_phone'] ) && is_string( $data['shipping_phone'] ) ) {
				$phone = sanitize_text_field( $data['shipping_phone'] );
				$order->update_meta_data( '_shipping_phone', $phone );
				if ( method_exists( $order, 'set_shipping_phone' ) ) {
					$order->set_shipping_phone( $phone );
				}
			}
		}

		/**
		 * Hiển thị SĐT người nhận trong chi tiết đơn hàng WP-Admin (HPOS).
		 */
		public function display_admin_shipping_phone( \WC_Order $order ): void {
			$phone = method_exists( $order, 'get_shipping_phone' ) ? (string) $order->get_shipping_phone() : '';
			if ( '' === $phone ) {
				$phone = (string) $order->get_meta( '_shipping_phone' );
			}
			if ( '' !== $phone ) {
				echo '<p><strong>SĐT người nhận:</strong> <a href="tel:' . esc_attr( $phone ) . '">' . esc_html( $phone ) . '</a></p>';
			}
		}

		/**
		 * Hiển thị SĐT người nhận trên trang chi tiết đơn hàng / hóa đơn khách hàng.
		 */
		public function display_customer_shipping_phone( \WC_Order $order ): void {
			$phone = method_exists( $order, 'get_shipping_phone' ) ? (string) $order->get_shipping_phone() : '';
			if ( '' === $phone ) {
				$phone = (string) $order->get_meta( '_shipping_phone' );
			}
			if ( '' !== $phone ) {
				echo '<p class="ssb-shipping-phone-row"><strong>SĐT người nhận hàng:</strong> ' . esc_html( $phone ) . '</p>';
			}
		}

		/**
		 * Hiển thị SĐT người nhận trong Email đơn hàng WooCommerce.
		 */
		public function display_email_shipping_phone( \WC_Order $order, bool $sent_to_admin, bool $plain_text ): void {
			$phone = method_exists( $order, 'get_shipping_phone' ) ? (string) $order->get_shipping_phone() : '';
			if ( '' === $phone ) {
				$phone = (string) $order->get_meta( '_shipping_phone' );
			}
			if ( '' === $phone ) {
				return;
			}
			if ( $plain_text ) {
				echo "\nSĐT người nhận hàng: " . $phone . "\n";
			} else {
				echo '<p style="margin:6px 0;"><strong>SĐT người nhận hàng:</strong> ' . esc_html( $phone ) . '</p>';
			}
		}

		/**
		 * Tính phí vận chuyển thông minh theo Tỉnh/Thành phố, Phường/Xã (2 cấp) & Giá trị đơn hàng (PRO).
		 *
		 * @param array<string, \WC_Shipping_Rate> $rates   Danh sách phương thức vận chuyển hiện có.
		 * @param array<string, mixed>             $package Gói hàng hiện tại.
		 * @return array<string, \WC_Shipping_Rate>
		 */
		public function filter_vn_shipping_rates( array $rates, array $package ): array {
			$dest_country = strtoupper( (string) ( $package['destination']['country'] ?? 'VN' ) );
			if ( '' !== $dest_country && 'VN' !== $dest_country ) {
				return $rates;
			}

			$dest_state = (string) ( $package['destination']['state'] ?? '' );
			$dest_city  = (string) ( $package['destination']['city'] ?? '' );

			$subtotal = 0.0;
			if ( function_exists( 'WC' ) && isset( WC()->cart ) && is_object( WC()->cart ) ) {
				$subtotal = (float) WC()->cart->get_displayed_subtotal();
				if ( method_exists( WC()->cart, 'get_discount_total' ) ) {
					$subtotal = max( 0.0, $subtotal - (float) WC()->cart->get_discount_total() );
				}
			} elseif ( isset( $package['contents_cost'] ) ) {
				$subtotal = (float) $package['contents_cost'];
			}

			$provinces       = self::get_vn_provinces();
			$state_norm      = $this->normalize_vn_geo_key( $dest_state );
			$state_name_norm = isset( $provinces[ $dest_state ] ) ? $this->normalize_vn_geo_key( $provinces[ $dest_state ] ) : $state_norm;
			$city_norm       = $this->normalize_vn_geo_key( $dest_city );
			$city_short_norm = (string) preg_replace( '/^(PHUONG|XA|DACKHU|THITRAN|QUAN|HUYEN|THIXA|THANHPHO)/', '', $city_norm );

			$fee      = max( 0, (int) $this->get_opt( 'vnc_shipping_default_fee', 30000 ) );
			$free_min = max( 0, (int) $this->get_opt( 'vnc_shipping_free_min', 500000 ) );

			$rules_raw = (string) $this->get_opt( 'vnc_shipping_rules', '' );
			$lines     = preg_split( '/\r\n|\r|\n/', $rules_raw );
			$best_prio = 0; // 1 = khớp tỉnh, 2 = khớp tỉnh + phường/xã.

			if ( is_array( $lines ) && '' !== $state_norm ) {
				foreach ( $lines as $line ) {
					$line = trim( $line );
					if ( '' === $line || str_starts_with( $line, '#' ) ) {
						continue;
					}
					$parts = array_map( 'trim', explode( '|', $line ) );
					if ( count( $parts ) < 3 ) {
						continue;
					}
					$r_prov     = $this->normalize_vn_geo_key( $parts[0] );
					$r_ward_str = $parts[1];
					$r_fee      = max( 0, (int) preg_replace( '/[^\d]/', '', $parts[2] ) );
					$r_free     = isset( $parts[3] ) ? max( 0, (int) preg_replace( '/[^\d]/', '', $parts[3] ) ) : 0;

					// Hỗ trợ bí danh phổ biến (HCM / HN / Huế).
					if ( 'HCM' === $r_prov || 'TPHCM' === $r_prov ) {
						$r_prov = 'HOCHIMINH';
					} elseif ( 'HN' === $r_prov ) {
						$r_prov = 'HANOI';
					} elseif ( 'THUATHIENHUE' === $r_prov ) {
						$r_prov = 'HUE';
					}

					$prov_match = ( $r_prov === $state_norm || $r_prov === $state_name_norm || '*' === $parts[0] );
					if ( ! $prov_match ) {
						continue;
					}

					if ( '' === $r_ward_str ) {
						if ( $best_prio < 1 ) {
							$best_prio = 1;
							$fee       = $r_fee;
							$free_min  = $r_free;
						}
					} elseif ( '' !== $city_norm ) {
						$ward_list = array_filter( array_map( 'trim', explode( ',', $r_ward_str ) ) );
						foreach ( $ward_list as $w_item ) {
							$wn       = $this->normalize_vn_geo_key( $w_item );
							$wn_short = (string) preg_replace( '/^(PHUONG|XA|DACKHU|THITRAN|QUAN|HUYEN|THIXA|THANHPHO|P|Q)/', '', $wn );
							if (
								$wn === $city_norm ||
								( '' !== $wn_short && $wn_short === $city_short_norm )
							) {
								$best_prio = 2;
								$fee       = $r_fee;
								$free_min  = $r_free;
								break;
							}
						}
					}
				}
			}

			$is_free = ( $free_min > 0 && $subtotal >= $free_min );
			$final   = $is_free ? 0 : $fee;
			$label   = trim( (string) $this->get_opt( 'vnc_shipping_label', 'Giao hàng tiêu chuẩn' ) );
			if ( '' === $label ) {
				$label = 'Giao hàng tiêu chuẩn';
			}
			if ( $is_free && empty( $this->get_opt( 'vnc_remove_shipping_label', 0 ) ) ) {
				$label .= ' (Miễn phí)';
			}

			$rate_id = 'sumstore_vn_shipping:1';
			$vn_rate = new \WC_Shipping_Rate(
				$rate_id,
				$label,
				$final,
				array(),
				'sumstore_vn_shipping'
			);

			if ( ! empty( $this->get_opt( 'vnc_shipping_replace_rates', 0 ) ) || empty( $rates ) ) {
				return array( $rate_id => $vn_rate );
			}

			return array( $rate_id => $vn_rate ) + $rates;
		}

		/**
		 * Loại bỏ tiêu đề phương thức vận chuyển trước số tiền ship cho gọn đẹp.
		 */
		public function filter_remove_shipping_method_label( string $label, \WC_Shipping_Rate $method ): string {
			$cost = (float) $method->get_cost();
			if ( $cost <= 0 ) {
				return '<span class="ssb-vnc-free-ship" style="color:#059669;font-weight:700;">Miễn phí</span>';
			}
			return wc_price( $cost );
		}

		/**
		 * Chuyển ký hiệu tiền tệ ₫ sang VNĐ.
		 */
		public function filter_vnd_currency_symbol( string $currency_symbol, string $currency ): string {
			if ( 'VND' === $currency ) {
				return 'VNĐ';
			}
			return $currency_symbol;
		}

		/**
		 * Cho phép tiền tệ VND thanh toán qua PayPal.
		 *
		 * @param array<int, string> $currencies Danh sách tiền tệ.
		 * @return array<int, string>
		 */
		public function filter_paypal_supported_currencies( array $currencies ): array {
			if ( ! in_array( 'VND', $currencies, true ) ) {
				$currencies[] = 'VND';
			}
			return $currencies;
		}

		/**
		 * Quy đổi VNĐ sang USD theo tỷ giá cài đặt trước khi chuyển sang PayPal.
		 *
		 * @param array<string, mixed> $paypal_args Tham số PayPal.
		 * @return array<string, mixed>
		 */
		public function filter_paypal_convert_vnd_to_usd( array $paypal_args ): array {
			if ( ( $paypal_args['currency_code'] ?? '' ) !== 'VND' ) {
				return $paypal_args;
			}
			$rate = max( 1000, (int) $this->get_opt( 'vnc_paypal_rate', 25400 ) );
			$paypal_args['currency_code'] = 'USD';

			foreach ( $paypal_args as $k => $v ) {
				if ( preg_match( '/^(amount|shipping|discount_amount|tax)(_\d+|_cart)?$/', (string) $k ) && is_numeric( $v ) ) {
					$paypal_args[ $k ] = number_format( ( (float) $v ) / $rate, 2, '.', '' );
				}
			}

			return $paypal_args;
		}

		/**
		 * Kiểm tra xem các quy tắc ship hiện tại có chứa quy tắc theo Phường/Xã không (để biết có cần tính lại phí ship khi đổi Phường/Xã không).
		 */
		private function vn_shipping_has_district_rules(): bool {
			if ( empty( $this->get_opt( 'vnc_shipping_enabled', 1 ) ) ) {
				return false;
			}
			$raw   = (string) $this->get_opt( 'vnc_shipping_rules', '' );
			$lines = preg_split( '/\r\n|\r|\n/', $raw );
			if ( ! is_array( $lines ) ) {
				return false;
			}
			foreach ( $lines as $line ) {
				$line = trim( $line );
				if ( '' === $line || str_starts_with( $line, '#' ) ) {
					continue;
				}
				$parts = array_map( 'trim', explode( '|', $line ) );
				if ( count( $parts ) >= 3 && '' !== $parts[1] ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Kiểm tra xem có đang ở bảng "Đơn hàng của bạn" trên trang Thanh toán (hoặc AJAX update_order_review) hay không.
		 * Đảm bảo KHÔNG ảnh hưởng trang Giỏ hàng (/cart/) hay Mini-cart.
		 */
		private function is_vn_checkout_review_context(): bool {
			if ( function_exists( 'is_cart' ) && is_cart() ) {
				return false;
			}
			if ( wp_doing_ajax() ) {
				$wc_ajax = isset( $_REQUEST['wc-ajax'] ) ? sanitize_key( (string) wp_unslash( $_REQUEST['wc-ajax'] ) ) : '';
				return 'update_order_review' === $wc_ajax;
			}
			if ( function_exists( 'is_checkout' ) && is_checkout() ) {
				if ( function_exists( 'is_wc_endpoint_url' ) && ( is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'order-pay' ) ) ) {
					return false;
				}
				return true;
			}
			return false;
		}

		/**
		 * Thêm ảnh sản phẩm nhỏ 54x54 sắc nét vào tên sản phẩm trong bảng "Đơn hàng của bạn" trên trang Thanh toán.
		 * Dùng thẻ <span> & <img> chuẩn wp_kses_post() của WooCommerce.
		 *
		 * @param string               $name          Tên sản phẩm gốc.
		 * @param array<string, mixed> $cart_item     Thông tin dòng giỏ hàng.
		 * @param string               $cart_item_key Khóa dòng giỏ hàng.
		 * @return string
		 */
		public function filter_vn_checkout_cart_item_name( string $name, array $cart_item, string $cart_item_key ): string {
			if ( ! $this->is_vn_checkout_review_context() ) {
				return $name;
			}
			if ( empty( $this->get_opt( 'vnc_checkout_cart_edit', 1 ) ) && empty( $this->get_opt( 'vnc_ui_decor_enabled', 1 ) ) ) {
				return $name;
			}

			$product   = isset( $cart_item['data'] ) && is_object( $cart_item['data'] ) ? $cart_item['data'] : null;
			$thumb_url = '';
			if ( $product && method_exists( $product, 'get_image_id' ) ) {
				$img_id = (int) $product->get_image_id();
				if ( $img_id > 0 ) {
					$src = wp_get_attachment_image_url( $img_id, 'woocommerce_gallery_thumbnail' );
					if ( is_string( $src ) && '' !== $src ) {
						$thumb_url = $src;
					}
				}
			}
			if ( '' === $thumb_url && function_exists( 'wc_placeholder_img_src' ) ) {
				$thumb_url = (string) wc_placeholder_img_src( 'woocommerce_gallery_thumbnail' );
			}

			$img_html = '' !== $thumb_url
				? '<img class="ssb-vnc-item-thumb" src="' . esc_url( $thumb_url ) . '" alt="" width="46" height="46" loading="lazy" />'
				: '';

			return '<span class="ssb-vnc-item-head">' . $img_html . '<span class="ssb-vnc-item-title">' . $name . '</span></span>';
		}

		/**
		 * Thay thế chữ "× 1" trong bảng "Đơn hàng của bạn" bằng bộ nút chỉnh số lượng (− [qty] +) và nút Xóa ngay tại trang Thanh toán.
		 *
		 * @param string               $qty_html      HTML số lượng mặc định của WooCommerce.
		 * @param array<string, mixed> $cart_item     Thông tin dòng giỏ hàng.
		 * @param string               $cart_item_key Khóa dòng giỏ hàng.
		 * @return string
		 */
		public function filter_vn_checkout_cart_item_quantity( string $qty_html, array $cart_item, string $cart_item_key ): string {
			if ( ! $this->is_vn_checkout_review_context() ) {
				return $qty_html;
			}

			$product           = isset( $cart_item['data'] ) && is_object( $cart_item['data'] ) ? $cart_item['data'] : null;
			$qty               = max( 1, (int) ( $cart_item['quantity'] ?? 1 ) );
			$sold_individually = $product && method_exists( $product, 'is_sold_individually' ) && $product->is_sold_individually();
			$max_qty           = ( $product && method_exists( $product, 'get_max_purchase_quantity' ) ) ? (int) $product->get_max_purchase_quantity() : -1;
			$max_attr          = $max_qty > 0 ? ' max="' . esc_attr( (string) $max_qty ) . '"' : '';
			$key_attr          = esc_attr( $cart_item_key );

			$html = '<div class="ssb-vnc-item-controls" data-cart-key="' . $key_attr . '">';
			if ( $sold_individually ) {
				$html .= '<span class="ssb-vnc-qty-fixed">SL: 1</span>';
			} else {
				$html .= '<div class="ssb-vnc-qty-box">';
				$html .= '<button type="button" class="ssb-vnc-qty-btn ssb-vnc-qty-minus" aria-label="Giảm số lượng">&minus;</button>';
				$html .= '<input type="number" class="ssb-vnc-qty-input" value="' . esc_attr( (string) $qty ) . '" min="1"' . $max_attr . ' step="1" inputmode="numeric" aria-label="Số lượng sản phẩm" />';
				$html .= '<button type="button" class="ssb-vnc-qty-btn ssb-vnc-qty-plus" aria-label="Tăng số lượng">+</button>';
				$html .= '</div>';
			}
			$html .= '<button type="button" class="ssb-vnc-remove-btn" title="Xóa sản phẩm khỏi đơn hàng" aria-label="Xóa sản phẩm">';
			$html .= '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>';
			$html .= '<span>Xóa</span>';
			$html .= '</button>';
			$html .= '</div>';

			return $html;
		}

		/**
		 * Xử lý AJAX cập nhật số lượng hoặc xóa sản phẩm trực tiếp trên trang Thanh toán.
		 */
		public function ajax_vn_checkout_update_cart_item(): void {
			if ( ! check_ajax_referer( 'ssb_vnc_cart_nonce', 'nonce', false ) ) {
				wp_send_json_error( array( 'message' => 'Phiên làm việc đã hết hạn, vui lòng tải lại trang.' ), 403 );
			}

			if ( ! function_exists( 'WC' ) ) {
				wp_send_json_error( array( 'message' => 'WooCommerce chưa sẵn sàng.' ), 400 );
			}

			if ( null === WC()->cart && function_exists( 'wc_load_cart' ) ) {
				wc_load_cart();
			}

			if ( ! isset( WC()->cart ) || ! is_object( WC()->cart ) ) {
				wp_send_json_error( array( 'message' => 'Không thể khởi tạo giỏ hàng.' ), 400 );
			}

			$cart_key = isset( $_POST['cart_key'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['cart_key'] ) ) : '';
			$mode     = isset( $_POST['mode'] ) ? sanitize_key( (string) wp_unslash( $_POST['mode'] ) ) : 'set';
			$qty      = isset( $_POST['qty'] ) ? (int) wp_unslash( $_POST['qty'] ) : 1;

			if ( '' === $cart_key ) {
				wp_send_json_error( array( 'message' => 'Thiếu mã sản phẩm.' ), 400 );
			}

			$cart_items = WC()->cart->get_cart();
			if ( ! isset( $cart_items[ $cart_key ] ) ) {
				wp_send_json_success(
					array(
						'is_empty' => WC()->cart->is_empty(),
						'count'    => WC()->cart->get_cart_contents_count(),
					)
				);
			}

			if ( 'remove' === $mode || $qty <= 0 ) {
				WC()->cart->remove_cart_item( $cart_key );
			} else {
				$item    = $cart_items[ $cart_key ];
				$product = isset( $item['data'] ) && is_object( $item['data'] ) ? $item['data'] : null;
				if ( $product && method_exists( $product, 'is_sold_individually' ) && $product->is_sold_individually() ) {
					$qty = 1;
				} elseif ( $product && method_exists( $product, 'get_max_purchase_quantity' ) ) {
					$max_qty = (int) $product->get_max_purchase_quantity();
					if ( $max_qty > 0 && $qty > $max_qty ) {
						$qty = $max_qty;
					}
				}
				WC()->cart->set_quantity( $cart_key, max( 1, $qty ), true );
			}

			WC()->cart->calculate_totals();

			wp_send_json_success(
				array(
					'is_empty' => WC()->cart->is_empty(),
					'count'    => WC()->cart->get_cart_contents_count(),
				)
			);
		}

		/**
		 * Gắn class phạm vi riêng `ssb-vnc-pro-ui` lên <body> CHỈ tại trang Thanh toán (không ảnh hưởng bất kỳ trang nào khác).
		 *
		 * @param array<int, string> $classes Danh sách body class.
		 * @return array<int, string>
		 */
		public function filter_vn_checkout_body_class( array $classes ): array {
			if ( function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url( 'order-received' ) && ! is_wc_endpoint_url( 'order-pay' ) ) {
				$classes[] = 'ssb-vnc-pro-ui';
			}
			return $classes;
		}

		/**
		 * Hiển thị thanh tiến trình 3 bước đặt hàng tối giản chuyên nghiệp ở đầu trang Thanh toán.
		 */
		public function render_vn_checkout_stepper(): void {
			if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'order-pay' ) ) {
				return;
			}
			$cart_url = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '#';
			?>
			<nav class="ssb-vnc-stepper" aria-label="Tiến trình đặt hàng">
				<a class="ssb-vnc-step is-done" href="<?php echo esc_url( $cart_url ); ?>">
					<span class="ssb-vnc-step-num" aria-hidden="true">
						<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
					</span>
					<span class="ssb-vnc-step-label">01. Giỏ hàng</span>
				</a>
				<span class="ssb-vnc-step-line is-done" aria-hidden="true"></span>
				<span class="ssb-vnc-step is-active" aria-current="step">
					<span class="ssb-vnc-step-num" aria-hidden="true">2</span>
					<span class="ssb-vnc-step-label">02. Thông tin &amp; Thanh toán</span>
				</span>
				<span class="ssb-vnc-step-line" aria-hidden="true"></span>
				<span class="ssb-vnc-step is-upcoming">
					<span class="ssb-vnc-step-num" aria-hidden="true">3</span>
					<span class="ssb-vnc-step-label">03. Hoàn tất đơn hàng</span>
				</span>
			</nav>
			<?php
		}

		/**
		 * Hiển thị dải cam kết tin cậy gọn gàng ngay dưới nút Đặt hàng.
		 */
		public function render_vn_checkout_trust_strip(): void {
			?>
			<div class="ssb-vnc-trust-strip" role="note">
				<div class="ssb-vnc-trust-item">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
					<span>Kiểm tra hàng trước khi thanh toán</span>
				</div>
				<div class="ssb-vnc-trust-item">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg>
					<span>Hỗ trợ đổi size nhanh chóng</span>
				</div>
				<div class="ssb-vnc-trust-item">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
					<span>Bảo mật thông tin khách hàng 100%</span>
				</div>
			</div>
			<?php
		}

		/**
		 * Nạp CSS Decor Checkout Pro, bộ chỉnh số lượng/xóa tại chỗ & JS chọn địa chỉ 2 cấp (34 Tỉnh/TP -> Phường/Xã)
		 * CHỈ DUY NHẤT tại trang Thanh toán / Sửa địa chỉ Tài khoản (0KB ngoài các trang khác).
		 */
		public function output_vn_checkout_assets(): void {
			if ( ! function_exists( 'is_checkout' ) ) {
				return;
			}

			$is_checkout_form = is_checkout() && ! is_wc_endpoint_url( 'order-received' ) && ! is_wc_endpoint_url( 'order-pay' );
			$is_edit_address  = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'edit-address' );

			if ( ! $is_checkout_form && ! $is_edit_address ) {
				return;
			}

			$file_info     = $this->get_vn_geo_cache_file();
			$static_url    = file_exists( $file_info['path'] ) ? $file_info['url'] . '?v=' . (int) @filemtime( $file_info['path'] ) : '';
			$rest_url      = rest_url( 'sumstore-core/v1/vn-geo' );
			$ward_shipping = $this->vn_shipping_has_district_rules();
			$decor_enabled = $is_checkout_form && ! empty( $this->get_opt( 'vnc_ui_decor_enabled', 1 ) );
			$cart_edit     = $is_checkout_form && ! empty( $this->get_opt( 'vnc_checkout_cart_edit', 1 ) );
			$primary_color = sanitize_hex_color( (string) $this->get_opt( 'vnc_ui_primary_color', '#00779e' ) ) ?: '#00779e';
			$accent_color  = sanitize_hex_color( (string) $this->get_opt( 'vnc_ui_accent_color', '#d9381e' ) ) ?: '#d9381e';

			// Lấy địa chỉ 2 cấp đã lưu của khách đăng nhập (tự lọc mã số cũ & tên Quận/Huyện cũ 3 cấp).
			$saved = array(
				'billing_state'  => '',
				'billing_city'   => '',
				'shipping_state' => '',
				'shipping_city'  => '',
			);
			if ( is_user_logged_in() ) {
				$uid = get_current_user_id();
				foreach ( array( 'billing', 'shipping' ) as $grp ) {
					$st = (string) get_user_meta( $uid, $grp . '_state', true );
					$ct = trim( (string) get_user_meta( $uid, $grp . '_city', true ) );
					$saved[ $grp . '_state' ] = $this->normalize_legacy_vn_state_code( $st );
					$is_legacy_city           = ( '' === $ct || preg_match( '/^\d+$/', $ct ) || preg_match( '/^(Quận|Huyện|Thị xã|Thành phố)\s+/iu', $ct ) );
					$saved[ $grp . '_city' ]  = $is_legacy_city ? '' : $ct;
				}
			}

			$cfg = array(
				'staticUrl'    => $static_url,
				'restUrl'      => $rest_url,
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'cartNonce'    => wp_create_nonce( 'ssb_vnc_cart_nonce' ),
				'cartEdit'     => $cart_edit,
				'wardShipping' => $ward_shipping,
				'provinces'    => self::get_vn_provinces(),
				'saved'        => $saved,
			);
			?>
			<style id="ssb-vn-checkout-css">
				:root{--ssb-vnc-primary:<?php echo esc_attr( $primary_color ); ?>;--ssb-vnc-accent:<?php echo esc_attr( $accent_color ); ?>}
				.ssb-vnc-hidden-field{display:none!important}
				.woocommerce-checkout #billing_state_field,
				.woocommerce-checkout #shipping_state_field,
				.woocommerce-checkout #billing_city_field,
				.woocommerce-checkout #shipping_city_field{display:block!important}
				/* Khóa thứ tự form chuẩn VN 2 cấp: Họ tên -> SĐT + Email -> Tỉnh/TP + Phường/Xã -> Địa chỉ cụ thể */
				.woocommerce-checkout .woocommerce-billing-fields__field-wrapper,
				.woocommerce-checkout .woocommerce-shipping-fields__field-wrapper{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr));column-gap:16px;row-gap:15px}
				.woocommerce-checkout .woocommerce-billing-fields__field-wrapper .form-row,
				.woocommerce-checkout .woocommerce-shipping-fields__field-wrapper .form-row{float:none!important;width:100%!important;margin:0!important;padding:0!important;clear:none!important}
				.woocommerce-checkout .woocommerce-billing-fields__field-wrapper .form-row-wide,
				.woocommerce-checkout .woocommerce-shipping-fields__field-wrapper .form-row-wide{grid-column:1 / -1!important}
				.woocommerce-checkout #billing_last_name_field,
				.woocommerce-checkout #shipping_last_name_field{order:10;grid-column:1 / -1!important}
				.woocommerce-checkout #billing_phone_field{order:20;grid-column:1 / 2!important}
				.woocommerce-checkout #billing_email_field{order:25;grid-column:2 / 3!important}
				.woocommerce-checkout #shipping_phone_field{order:20;grid-column:1 / -1!important}
				.woocommerce-checkout #billing_state_field,
				.woocommerce-checkout #shipping_state_field{order:30;grid-column:1 / 2!important}
				.woocommerce-checkout #billing_city_field,
				.woocommerce-checkout #shipping_city_field{order:40;grid-column:2 / 3!important}
				.woocommerce-checkout #billing_address_1_field,
				.woocommerce-checkout #shipping_address_1_field{order:50;grid-column:1 / -1!important}
				.woocommerce-checkout .form-row select.ssb-vnc-select,
				.woocommerce-address-fields .form-row select.ssb-vnc-select{width:100%;height:44px;min-height:44px;padding:0 36px 0 13px;border:1.5px solid #cbd5e1;border-radius:8px;background-color:#f8fafc;color:#0f172a;font-size:14px;line-height:1.4;appearance:none;-webkit-appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%23475569' stroke-width='2.3' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 11px center;background-size:15px;transition:border-color .16s ease,background-color .16s ease,box-shadow .16s ease}
				.woocommerce-checkout .form-row select.ssb-vnc-select:focus,
				.woocommerce-address-fields .form-row select.ssb-vnc-select:focus{border-color:var(--ssb-vnc-primary);background-color:#fff;outline:none;box-shadow:0 0 0 3px rgba(0,119,158,.15)}
				/* Ảnh SP + Bộ chỉnh số lượng (+/-) & Xóa gọn sát tên SP trong bảng Đơn hàng của bạn */
				.woocommerce-checkout-review-order-table tr.cart_item.is-updating{opacity:.52;pointer-events:none;transition:opacity .15s ease}
				.woocommerce-checkout-review-order-table tbody td.product-name:has(.ssb-vnc-item-thumb){position:relative;padding-left:56px!important;min-height:66px;font-size:0!important;line-height:0!important}
				.ssb-vnc-item-head{display:block;margin:0;padding:0}
				.ssb-vnc-item-thumb{position:absolute;left:0;top:11px;width:46px!important;height:46px!important;min-width:46px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;object-fit:cover;display:block;margin:0!important}
				.ssb-vnc-item-title{display:block;font-size:13.5px!important;font-weight:600;color:#0f172a;line-height:1.35!important;margin:0!important}
				.ssb-vnc-item-controls{display:flex;align-items:center;gap:8px;margin:5px 0 0!important;flex-wrap:wrap;font-size:12px!important;line-height:1!important}
				.ssb-vnc-qty-box{display:inline-flex;align-items:center;border:1.5px solid #cbd5e1;border-radius:7px;background:#fff;overflow:hidden;height:28px}
				.ssb-vnc-qty-btn{width:26px!important;height:26px!important;min-height:0!important;padding:0!important;margin:0!important;border:0!important;background:#f8fafc!important;color:#0f172a!important;font-size:14px!important;font-weight:700!important;line-height:1!important;display:inline-flex!important;align-items:center;justify-content:center;cursor:pointer;transition:background-color .14s ease,color .14s ease;box-shadow:none!important}
				.ssb-vnc-qty-btn:hover{background:#e2e8f0!important;color:#0f172a!important}
				.ssb-vnc-qty-input{width:34px!important;height:26px!important;min-height:0!important;padding:0 2px!important;margin:0!important;border:0!important;border-left:1px solid #e2e8f0!important;border-right:1px solid #e2e8f0!important;border-radius:0!important;background:#fff!important;color:#0f172a!important;text-align:center!important;font-size:12.5px!important;font-weight:700!important;box-shadow:none!important;-moz-appearance:textfield}
				.ssb-vnc-qty-input::-webkit-outer-spin-button,
				.ssb-vnc-qty-input::-webkit-inner-spin-button{-webkit-appearance:none;margin:0}
				.ssb-vnc-qty-fixed{display:inline-flex;align-items:center;height:26px;padding:0 8px;border-radius:6px;background:#f1f5f9;border:1px solid #cbd5e1;font-size:12px;font-weight:600;color:#334155}
				.ssb-vnc-remove-btn{display:inline-flex!important;align-items:center;gap:4px;height:28px!important;min-height:0!important;padding:0 8px!important;margin:0!important;border:1px solid #e2e8f0!important;border-radius:7px!important;background:#fff!important;color:#64748b!important;font-size:12px!important;font-weight:600!important;line-height:1!important;text-transform:none!important;letter-spacing:0!important;cursor:pointer;box-shadow:none!important;transition:all .14s ease}
				.ssb-vnc-remove-btn:hover{border-color:#fca5a5!important;background:#fef2f2!important;color:#dc2626!important}
				.woocommerce-checkout-review-order-table tbody td.product-name dl.variation{display:flex!important;flex-wrap:wrap;align-items:baseline;gap:2px 10px;margin:4px 0 0!important;padding:0!important;font-size:12px!important;line-height:1.35!important;color:#64748b!important}
				.woocommerce-checkout-review-order-table tbody td.product-name dl.variation dt,
				.woocommerce-checkout-review-order-table tbody td.product-name dl.variation dd{display:inline!important;margin:0!important;padding:0!important;float:none!important;clear:none!important;font-size:12px!important;line-height:1.35!important}
				.woocommerce-checkout-review-order-table tbody td.product-name dl.variation dt{font-weight:600;color:#475569;margin-right:3px!important}
				.woocommerce-checkout-review-order-table tbody td.product-name dl.variation dd p{display:inline!important;margin:0!important}
				@media (max-width:600px){
					.woocommerce-checkout .woocommerce-billing-fields__field-wrapper,
					.woocommerce-checkout .woocommerce-shipping-fields__field-wrapper{grid-template-columns:1fr}
					.woocommerce-checkout #billing_phone_field,
					.woocommerce-checkout #billing_email_field,
					.woocommerce-checkout #billing_state_field,
					.woocommerce-checkout #billing_city_field,
					.woocommerce-checkout #shipping_state_field,
					.woocommerce-checkout #shipping_city_field{grid-column:1 / -1!important}
				}
				<?php if ( $decor_enabled ) : ?>
				/* ===== SUMSTORE CHECKOUT DECOR PRO v1.5.5 (Cân đối 2 cột Sticky + Cuộn gọn SP + Tối ưu Mobile) ===== */
				body.ssb-vnc-pro-ui #main{background-color:#eef2f6}
				body.ssb-vnc-pro-ui .woocommerce{max-width:1200px;margin:0 auto;padding:22px 0 52px}
				/* 3-Step Checkout Stepper */
				body.ssb-vnc-pro-ui .ssb-vnc-stepper{display:flex;align-items:center;justify-content:center;gap:14px;margin:0 0 22px;padding:14px 22px;background:#fff;border:1.5px solid #cbd5e1;border-radius:14px;box-shadow:0 4px 14px -4px rgba(15,23,42,.06)}
				body.ssb-vnc-pro-ui .ssb-vnc-step{display:inline-flex;align-items:center;gap:9px;text-decoration:none;font-size:13.5px;font-weight:600;color:#64748b;white-space:nowrap;transition:color .16s ease}
				body.ssb-vnc-pro-ui a.ssb-vnc-step:hover{color:#0f172a}
				body.ssb-vnc-pro-ui .ssb-vnc-step-num{width:28px;height:28px;border-radius:999px;display:inline-flex;align-items:center;justify-content:center;font-size:12.5px;font-weight:700;background:#f1f5f9;color:#64748b;border:1.5px solid #cbd5e1;flex-shrink:0}
				body.ssb-vnc-pro-ui .ssb-vnc-step.is-done{color:#0f172a}
				body.ssb-vnc-pro-ui .ssb-vnc-step.is-done .ssb-vnc-step-num{background:#ecfdf5;border-color:#10b981;color:#059669}
				body.ssb-vnc-pro-ui .ssb-vnc-step.is-active{color:#0f172a;font-weight:700}
				body.ssb-vnc-pro-ui .ssb-vnc-step.is-active .ssb-vnc-step-num{background:var(--ssb-vnc-primary);border-color:var(--ssb-vnc-primary);color:#fff;box-shadow:0 0 0 3px rgba(0,119,158,.18)}
				body.ssb-vnc-pro-ui .ssb-vnc-step-line{flex:1;max-width:84px;height:2px;background:#cbd5e1;border-radius:99px}
				body.ssb-vnc-pro-ui .ssb-vnc-step-line.is-done{background:#10b981}
				/* Coupon & Notice Bar */
				body.ssb-vnc-pro-ui .woocommerce-form-coupon-toggle .woocommerce-info,
				body.ssb-vnc-pro-ui .woocommerce-form-login-toggle .woocommerce-info{background:#fff!important;border:1.5px solid #cbd5e1!important;border-left:4px solid var(--ssb-vnc-primary)!important;border-radius:10px!important;padding:12px 18px!important;margin:0 0 16px!important;color:#1e293b!important;font-size:13.5px!important;box-shadow:0 2px 8px -2px rgba(15,23,42,.05)!important}
				body.ssb-vnc-pro-ui .woocommerce-form-coupon-toggle .woocommerce-info a,
				body.ssb-vnc-pro-ui .woocommerce-form-login-toggle .woocommerce-info a{color:var(--ssb-vnc-primary);font-weight:700;text-decoration:underline;text-underline-offset:3px}
				body.ssb-vnc-pro-ui form.checkout_coupon{background:#fff!important;border:1.5px solid #cbd5e1!important;border-radius:10px!important;padding:16px 18px!important;margin:0 0 18px!important}
				body.ssb-vnc-pro-ui form.checkout_coupon .button{background:var(--ssb-vnc-primary)!important;color:#fff!important;border-radius:8px!important;height:44px;padding:0 20px;font-weight:700;text-transform:none;letter-spacing:0}
				/* Main 2-Column Layout — Cân đối 2 cột & triệt tiêu hoàn toàn vạch trống thừa của Flatsome */
				body.ssb-vnc-pro-ui form.woocommerce-checkout .row.pt-0{align-items:flex-start}
				body.ssb-vnc-pro-ui form.woocommerce-checkout .large-7.col > .col-inner{background:transparent!important;border:0!important;box-shadow:none!important;padding:0!important}
				body.ssb-vnc-pro-ui #customer_details{background:#fff!important;border:1.5px solid #cbd5e1!important;border-top:3.5px solid var(--ssb-vnc-primary)!important;border-radius:14px!important;padding:24px 26px 24px!important;box-shadow:0 8px 24px -6px rgba(15,23,42,.09)!important}
				body.ssb-vnc-pro-ui #customer_details > div,
				body.ssb-vnc-pro-ui #customer_details .col-1,
				body.ssb-vnc-pro-ui #customer_details .col-2,
				body.ssb-vnc-pro-ui #customer_details .clear,
				body.ssb-vnc-pro-ui #customer_details .woocommerce-billing-fields,
				body.ssb-vnc-pro-ui #customer_details .woocommerce-shipping-fields,
				body.ssb-vnc-pro-ui #customer_details .woocommerce-additional-fields{border:0!important;box-shadow:none!important;background:transparent!important;padding:0!important;margin:0!important;width:100%!important;float:none!important}
				body.ssb-vnc-pro-ui #customer_details .woocommerce-billing-fields{padding-bottom:4px!important}
				body.ssb-vnc-pro-ui #customer_details .woocommerce-shipping-fields:not(:has(#ship-to-different-address)):not(:has(.shipping_address)){display:none!important}
				body.ssb-vnc-pro-ui #customer_details .woocommerce-shipping-fields:has(#ship-to-different-address),
				body.ssb-vnc-pro-ui #customer_details .woocommerce-additional-fields:has(textarea){margin-top:18px!important;padding-top:16px!important;border-top:1.5px dashed #cbd5e1!important}
				body.ssb-vnc-pro-ui #customer_details .woocommerce-additional-fields h3{display:none!important}
				/* Section Header Band sát khít 100% mép thẻ (sửa lỗi hụt phải width:100% của Flatsome) */
				body.ssb-vnc-pro-ui #customer_details .woocommerce-billing-fields > h3,
				body.ssb-vnc-pro-ui #order_review_heading{display:flex!important;align-items:center!important;gap:11px!important;width:auto!important;max-width:none!important;font-size:16px!important;font-weight:800!important;color:#0f172a!important;text-transform:none!important;letter-spacing:-.01em!important;background:#f8fafc!important;margin:-24px -26px 20px!important;padding:15px 26px!important;border-bottom:1.5px solid #e2e8f0!important;border-radius:10px 10px 0 0!important}
				body.ssb-vnc-pro-ui #customer_details .woocommerce-billing-fields > h3::before,
				body.ssb-vnc-pro-ui #order_review_heading::before{content:"1";width:26px;height:26px;border-radius:8px;background:var(--ssb-vnc-primary);color:#fff;font-size:13px;font-weight:800;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;box-shadow:0 2px 6px rgba(0,119,158,.28)}
				body.ssb-vnc-pro-ui #order_review_heading::before{content:"2"}
				/* Input & Label sắc nét, tương phản cao */
				body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row label{display:block;font-size:13.5px!important;font-weight:600!important;color:#1e293b!important;margin:0 0 6px!important;line-height:1.35}
				body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row label .required{color:#dc2626;text-decoration:none;margin-left:2px;font-weight:700}
				body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row label .optional{font-weight:400;color:#64748b;font-size:12px}
				body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row input.input-text,
				body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row textarea,
				body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row select{width:100%!important;height:44px;min-height:44px;padding:0 13px;border:1.5px solid #cbd5e1!important;border-radius:8px!important;background-color:#f8fafc!important;color:#0f172a!important;font-size:14px!important;box-shadow:none!important;margin:0!important;transition:border-color .16s ease,background-color .16s ease,box-shadow .16s ease}
				body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row select{padding-right:36px!important}
				body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row textarea{height:auto;min-height:82px;padding:10px 13px;line-height:1.5;resize:vertical}
				body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row input.input-text:hover,
				body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row textarea:hover,
				body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row select:hover{border-color:#94a3b8!important;background-color:#fff!important}
				body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row input.input-text:focus,
				body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row textarea:focus,
				body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row select:focus{border-color:var(--ssb-vnc-primary)!important;background-color:#fff!important;outline:none!important;box-shadow:0 0 0 3px rgba(0,119,158,.16)!important}
				body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row.woocommerce-invalid input.input-text,
				body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row.woocommerce-invalid select,
				body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row.woocommerce-invalid .select2-selection--single{border-color:#dc2626!important;background-color:#fef2f2!important;box-shadow:0 0 0 3px rgba(220,38,38,.12)!important}
				/* Select2 / SelectWoo đồng bộ sắc nét (tìm nhanh 100+ Phường/Xã không dấu) */
				body.ssb-vnc-pro-ui .select2-container{width:100%!important}
				body.ssb-vnc-pro-ui .select2-container--default .select2-selection--single{height:44px!important;border:1.5px solid #cbd5e1!important;border-radius:8px!important;background:#f8fafc!important;display:flex;align-items:center;transition:border-color .16s ease,background-color .16s ease,box-shadow .16s ease}
				body.ssb-vnc-pro-ui .select2-container--default .select2-selection--single:hover{border-color:#94a3b8!important;background:#fff!important}
				body.ssb-vnc-pro-ui .select2-container--default .select2-selection--single .select2-selection__rendered{line-height:42px!important;padding-left:13px!important;padding-right:34px!important;color:#0f172a!important;font-size:14px!important;font-weight:500}
				body.ssb-vnc-pro-ui .select2-container--default .select2-selection--single .select2-selection__arrow{height:42px!important;right:8px!important}
				body.ssb-vnc-pro-ui .select2-container--open .select2-selection--single{border-color:var(--ssb-vnc-primary)!important;background:#fff!important;box-shadow:0 0 0 3px rgba(0,119,158,.16)!important}
				.select2-dropdown{border:1.5px solid #cbd5e1!important;border-radius:9px!important;box-shadow:0 12px 28px -6px rgba(15,23,42,.18)!important;overflow:hidden}
				.select2-search--dropdown .select2-search__field{border:1.5px solid #cbd5e1!important;border-radius:7px!important;padding:7px 10px!important;font-size:13.5px!important}
				.select2-results__option--highlighted[aria-selected]{background:var(--ssb-vnc-primary)!important;color:#fff!important}
				/* Ship to different address checkbox */
				body.ssb-vnc-pro-ui #ship-to-different-address{margin:0 0 14px!important;padding:0!important;border:0!important;background:transparent!important}
				body.ssb-vnc-pro-ui #ship-to-different-address::before{display:none!important}
				body.ssb-vnc-pro-ui #ship-to-different-address label{display:inline-flex;align-items:center;gap:9px;font-size:14px!important;font-weight:700!important;color:#0f172a!important;cursor:pointer;margin:0!important}
				body.ssb-vnc-pro-ui #ship-to-different-address input[type="checkbox"]{width:18px;height:18px;accent-color:var(--ssb-vnc-primary);margin:0}
				/* Right Sidebar: Order Summary Card (gọn gàng, tinh tế; triệt tiêu overflow cắt tiêu đề trên Flatsome mobile) */
				body.ssb-vnc-pro-ui .large-5.col .col-inner.has-border,
				body.ssb-vnc-pro-ui .checkout-sidebar.has-border{border:1.5px solid #cbd5e1!important;border-top:3.5px solid var(--ssb-vnc-primary)!important;border-radius:14px!important;background:#fff!important;padding:24px 24px 22px!important;box-shadow:0 10px 28px -8px rgba(15,23,42,.1)!important}
				body.ssb-vnc-pro-ui .large-5.col .col-inner.has-border > .checkout-sidebar,
				body.ssb-vnc-pro-ui .large-5.col .col-inner.has-border > .checkout-sidebar.sm-touch-scroll{padding:0!important;margin:0!important;border:0!important;background:transparent!important;box-shadow:none!important;overflow:visible!important;max-height:none!important}
				body.ssb-vnc-pro-ui .large-5.col .col-inner.has-border #order_review_heading,
				body.ssb-vnc-pro-ui .checkout-sidebar.has-border #order_review_heading{margin:-24px -24px 16px!important;padding:15px 24px!important;width:auto!important}
				body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table{border:0!important;margin:0 0 14px!important;width:100%!important;border-collapse:collapse!important}
				body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table thead th{font-size:11.5px!important;font-weight:700!important;color:#475569!important;text-transform:uppercase;letter-spacing:.04em;padding:0 0 8px!important;border-bottom:1.5px solid #e2e8f0!important}
				body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table thead th.product-total,
				body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table td.product-total,
				body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tfoot td{text-align:right!important;font-variant-numeric:tabular-nums!important}
				body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tbody td{padding:10px 0!important;border-bottom:1px solid #e2e8f0!important;vertical-align:top;color:#1e293b!important}
				body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tbody tr:last-child td{border-bottom:0!important}
				body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tbody td.product-name{padding-right:10px!important}
				body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tbody td.product-total .amount{font-size:13.5px!important;font-weight:700!important;color:#0f172a!important;white-space:nowrap}
				/* Summary & Highlighted Total Box */
				body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tfoot{border-top:1.5px solid #e2e8f0}
				body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tfoot th,
				body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tfoot td{padding:9px 0!important;border-bottom:1px solid #f1f5f9!important;font-size:13.5px!important;color:#334155!important;background:transparent!important}
				body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tfoot tr.cart-subtotal td .amount{font-weight:700;color:#0f172a}
				body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tfoot tr.order-total th,
				body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tfoot tr.order-total td{padding:12px!important;border-bottom:0!important;background:#fff7ed!important;border-top:2px solid #fdba74!important;font-size:15.5px!important;font-weight:800!important;color:#0f172a!important}
				body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tfoot tr.order-total th{border-radius:10px 0 0 10px}
				body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tfoot tr.order-total td{border-radius:0 10px 10px 0}
				body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tfoot tr.order-total td .amount{font-size:20px!important;font-weight:800!important;color:var(--ssb-vnc-accent)!important;white-space:nowrap}
				/* Desktop Sticky Balance (Cột Thông tin thanh toán bám cuộn + Khung SP cuộn gọn khi nhiều SP) */
				@media (min-width:850px){
					body.ssb-vnc-pro-ui #wrapper,
					body.ssb-vnc-pro-ui #main{overflow:clip!important}
					body.ssb-vnc-pro-ui form.woocommerce-checkout,
					body.ssb-vnc-pro-ui form.woocommerce-checkout .row.pt-0{overflow:visible!important}
					body.ssb-vnc-pro-ui form.woocommerce-checkout .large-7.col,
					body.ssb-vnc-pro-ui form.woocommerce-checkout .large-5.col{position:sticky!important;top:88px!important;align-self:flex-start!important}
					body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table thead,
					body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tfoot,
					body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tbody tr{display:table;width:100%;table-layout:fixed}
					body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tbody{display:block;max-height:310px;overflow-y:auto;scrollbar-width:thin;scrollbar-color:#cbd5e1 transparent;padding-right:4px}
					body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tbody::-webkit-scrollbar{width:5px}
					body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tbody::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:99px}
					body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table thead th.product-total,
					body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tbody td.product-total{width:106px}
					body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tfoot th{width:48%;text-align:left!important}
					body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tfoot td{width:52%;text-align:right!important}
				}
				/* Payment Methods Radio Cards */
				body.ssb-vnc-pro-ui #payment{background:transparent!important;border:0!important;margin-top:6px}
				body.ssb-vnc-pro-ui #payment ul.wc_payment_methods{list-style:none!important;margin:0 0 14px!important;padding:13px 0 0!important;border-top:1.5px solid #e2e8f0!important;display:flex;flex-direction:column;gap:8px}
				body.ssb-vnc-pro-ui #payment ul.wc_payment_methods li.wc_payment_method{background:#f8fafc;border:1.5px solid #cbd5e1;border-radius:10px;padding:11px 14px;margin:0!important;transition:border-color .16s ease,background-color .16s ease,box-shadow .16s ease}
				body.ssb-vnc-pro-ui #payment ul.wc_payment_methods li.wc_payment_method:has(input:checked){background:#f0f9ff;border-color:var(--ssb-vnc-primary);box-shadow:0 0 0 1.5px var(--ssb-vnc-primary)}
				body.ssb-vnc-pro-ui #payment ul.wc_payment_methods li.wc_payment_method > label{display:inline-flex!important;align-items:center;gap:8px;font-size:13.5px!important;font-weight:700!important;color:#0f172a!important;cursor:pointer;margin:0!important}
				body.ssb-vnc-pro-ui #payment ul.wc_payment_methods li.wc_payment_method > input[type="radio"]{accent-color:var(--ssb-vnc-primary);width:17px;height:17px;margin:0 6px 0 0;vertical-align:middle}
				body.ssb-vnc-pro-ui #payment div.payment_box{background:#fff!important;color:#334155!important;border:1px solid #cbd5e1!important;border-radius:8px!important;padding:9px 12px!important;margin:9px 0 0!important;font-size:12.5px!important;line-height:1.5!important;box-shadow:none!important}
				body.ssb-vnc-pro-ui #payment div.payment_box::before{display:none!important}
				body.ssb-vnc-pro-ui #payment .place-order{padding:0!important;margin:0!important}
				body.ssb-vnc-pro-ui .woocommerce-privacy-policy-text{font-size:12px!important;color:#64748b!important;line-height:1.5;margin:0 0 12px!important}
				/* Focal Primary Place Order Button */
				body.ssb-vnc-pro-ui #place_order{width:100%!important;min-height:50px!important;padding:13px 22px!important;border:0!important;border-radius:10px!important;background:var(--ssb-vnc-accent)!important;color:#fff!important;font-size:15.5px!important;font-weight:800!important;letter-spacing:.03em!important;text-transform:uppercase!important;cursor:pointer;box-shadow:0 8px 20px -4px rgba(217,56,30,.42)!important;transition:transform .16s cubic-bezier(.16,1,.3,1),filter .16s ease!important}
				body.ssb-vnc-pro-ui #place_order:hover{filter:brightness(.93);transform:translateY(-1px)}
				body.ssb-vnc-pro-ui #place_order:active{transform:translateY(0)}
				/* Quiet Trust Strip */
				body.ssb-vnc-pro-ui .ssb-vnc-trust-strip{margin-top:13px;padding:12px 4px 0;border-top:1.5px solid #e2e8f0;display:flex;flex-direction:column;gap:6px}
				body.ssb-vnc-pro-ui .ssb-vnc-trust-item{display:flex;align-items:center;gap:8px;font-size:12.5px;font-weight:500;color:#334155;line-height:1.4}
				body.ssb-vnc-pro-ui .ssb-vnc-trust-item svg{color:var(--ssb-vnc-primary);flex-shrink:0}
				/* Tablet & Mobile Responsive — Tối ưu thao tác chạm, chống zoom iOS, cuộn tự nhiên không kẹt */
				@media (max-width:849px){
					body.ssb-vnc-pro-ui .woocommerce{padding:12px 6px 36px}
					body.ssb-vnc-pro-ui .ssb-vnc-stepper{gap:8px;padding:11px 14px;margin-bottom:14px;justify-content:space-between;border-radius:12px}
					body.ssb-vnc-pro-ui .ssb-vnc-step-label{font-size:12px}
					body.ssb-vnc-pro-ui .ssb-vnc-step-line{max-width:24px}
					body.ssb-vnc-pro-ui form.woocommerce-checkout .large-7.col,
					body.ssb-vnc-pro-ui form.woocommerce-checkout .large-5.col{position:static!important;top:auto!important}
					body.ssb-vnc-pro-ui #customer_details,
					body.ssb-vnc-pro-ui .large-5.col .col-inner.has-border,
					body.ssb-vnc-pro-ui .checkout-sidebar.has-border{padding:18px 16px!important;border-radius:12px!important;position:static!important;overflow:visible!important}
					body.ssb-vnc-pro-ui #customer_details .woocommerce-billing-fields,
					body.ssb-vnc-pro-ui .large-5.col .checkout-sidebar,
					body.ssb-vnc-pro-ui .large-5.col .checkout-sidebar.sm-touch-scroll{overflow:visible!important}
					body.ssb-vnc-pro-ui .large-5.col .col-inner.has-border > .checkout-sidebar,
					body.ssb-vnc-pro-ui .large-5.col .col-inner.has-border > .checkout-sidebar.sm-touch-scroll{padding:0!important;margin:0!important}
					body.ssb-vnc-pro-ui #customer_details .woocommerce-billing-fields > h3,
					body.ssb-vnc-pro-ui .large-5.col .col-inner.has-border #order_review_heading,
					body.ssb-vnc-pro-ui .checkout-sidebar.has-border #order_review_heading{margin:-18px -16px 16px!important;padding:13px 16px!important;font-size:15.5px!important;width:auto!important;border-radius:9px 9px 0 0!important}
					body.ssb-vnc-pro-ui .large-5.col{margin-top:16px}
				}
				@media (max-width:600px){
					body.ssb-vnc-pro-ui .woocommerce{padding:10px 4px 32px}
					body.ssb-vnc-pro-ui .ssb-vnc-stepper{padding:10px 12px;gap:6px}
					body.ssb-vnc-pro-ui .ssb-vnc-step-num{width:24px;height:24px;font-size:11.5px}
					body.ssb-vnc-pro-ui .ssb-vnc-step.is-upcoming .ssb-vnc-step-label{display:none}
					/* Chống iOS Safari tự động phóng to khi bấm vào ô nhập liệu */
					body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row input.input-text,
					body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row textarea,
					body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row select,
					body.ssb-vnc-pro-ui .select2-container--default .select2-selection--single .select2-selection__rendered{font-size:16px!important}
					body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row input.input-text,
					body.ssb-vnc-pro-ui form.woocommerce-checkout .form-row select,
					body.ssb-vnc-pro-ui .select2-container--default .select2-selection--single{height:46px!important;min-height:46px!important}
					body.ssb-vnc-pro-ui .select2-container--default .select2-selection--single .select2-selection__rendered{line-height:44px!important}
					/* Nút +/- và Xóa gọn trên 1 hàng, dễ bấm bằng ngón tay trên điện thoại */
					body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tbody td.product-name:has(.ssb-vnc-item-thumb){padding-left:50px!important;min-height:60px}
					body.ssb-vnc-pro-ui .ssb-vnc-item-thumb{width:42px!important;height:42px!important;min-width:42px;top:10px}
					body.ssb-vnc-pro-ui .ssb-vnc-item-title{font-size:13px!important}
					body.ssb-vnc-pro-ui .ssb-vnc-item-controls{gap:6px}
					body.ssb-vnc-pro-ui .ssb-vnc-qty-box{height:32px}
					body.ssb-vnc-pro-ui .ssb-vnc-qty-btn{width:28px!important;height:30px!important;font-size:15px!important}
					body.ssb-vnc-pro-ui .ssb-vnc-qty-input{width:30px!important;height:30px!important;font-size:13.5px!important}
					body.ssb-vnc-pro-ui .ssb-vnc-remove-btn{height:32px!important;padding:0 8px!important;font-size:12px!important}
					body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tbody td.product-total .amount{font-size:13px!important}
					body.ssb-vnc-pro-ui .woocommerce-checkout-review-order-table tfoot tr.order-total td .amount{font-size:18.5px!important}
					body.ssb-vnc-pro-ui #place_order{min-height:52px!important;font-size:15.5px!important}
				}
				<?php endif; ?>
			</style>
			<script id="ssb-vn-checkout-js" data-no-optimize="1" data-cfasync="false">
			(function(){
				var cfg = <?php echo wp_json_encode( $cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); ?>;
				var CACHE_KEY = 'ssb_vn_geo_2cap_v1';
				var CACHE_TTL = 30 * 24 * 60 * 60 * 1000;
				var geoData = null;
				var updateTimer = null;
				var cartQtyTimers = {};
				var groupTrack = {
					billing:  { state: '__init__', city: '__init__' },
					shipping: { state: '__init__', city: '__init__' }
				};

				// Dự phòng 2 cấp siêu gọn cho 6 thành phố trực thuộc TW nếu cả máy chủ lẫn mạng ngoài bị chặn
				var FALLBACK_GEO = {
					HOCHIMINH: ['Phường Sài Gòn','Phường Tân Định','Phường Bến Thành','Phường Cầu Ông Lãnh','Phường Bàn Cờ','Phường Xuân Hòa','Phường Nhiêu Lộc','Phường Chợ Quán','Phường An Đông','Phường Chợ Lớn','Phường Phú Mỹ Hưng','Phường Tân Thuận','Phường Bình Thạnh','Phường Gia Định','Phường Gò Vấp','Phường Hạnh Thông','Phường An Nhơn','Phường Phú Nhuận','Phường Tân Bình','Phường Bảy Hiền','Phường Tân Sơn Hòa','Phường Tân Phú','Phường Phú Thọ Hòa','Phường Bình Tân','Phường Thủ Đức','Phường Hiệp Bình','Phường Linh Xuân','Phường Tăng Nhơn Phú'],
					HANOI: ['Phường Hoàn Kiếm','Phường Cửa Nam','Phường Ba Đình','Phường Ngọc Hà','Phường Giảng Võ','Phường Hai Bà Trưng','Phường Bạch Mai','Phường Đống Đa','Phường Kim Liên','Phường Văn Miếu - Quốc Tử Giám','Phường Cầu Giấy','Phường Nghĩa Đô','Phường Yên Hòa','Phường Thanh Xuân','Phường Khương Đình','Phường Tây Hồ','Phường Long Biên','Phường Bồ Đề','Phường Hà Đông','Phường Dương Nội','Phường Hoàng Mai','Phường Định Công','Phường Từ Liêm','Phường Mỹ Đình'],
					DANANG: ['Phường Hải Châu','Phường Hòa Cường','Phường Thanh Khê','Phường An Khê','Phường Sơn Trà','Phường An Hải','Phường Ngũ Hành Sơn','Phường Liên Chiểu','Phường Hòa Khánh','Phường Cẩm Lệ','Phường Hòa Xuân','Phường Hội An','Phường Tam Kỳ'],
					HAIPHONG: ['Phường Hồng Bàng','Phường Ngô Quyền','Phường Lê Chân','Phường Hải An','Phường Kiến An','Phường Đồ Sơn','Phường Dương Kinh','Phường Thủy Nguyên','Phường Hải Dương'],
					CANTHO: ['Phường Ninh Kiều','Phường Cái Khế','Phường Tân An','Phường An Bình','Phường Bình Thủy','Phường Long Tuyền','Phường Cái Răng','Phường Ô Môn','Phường Thốt Nốt'],
					HUE: ['Phường Phú Xuân','Phường Thuận Hóa','Phường An Cựu','Phường Thủy Xuân','Phường Hương An','Phường Kim Long','Phường Vỹ Dạ','Phường Hương Thủy','Phường Hương Trà']
				};

				function stripAccents(str){
					return String(str || '').toLowerCase()
						.replace(/[àáạảãâầấậẩẫăằắặẳẵ]/g,'a')
						.replace(/[èéẹẻẽêềếệểễ]/g,'e')
						.replace(/[ìíịỉĩ]/g,'i')
						.replace(/[òóọỏõôồốộổỗơờớợởỡ]/g,'o')
						.replace(/[ùúụủũưừứựửữ]/g,'u')
						.replace(/[ỳýỵỷỹ]/g,'y')
						.replace(/đ/g,'d');
				}

				function normProv(str){
					return stripAccents(str)
						.replace(/^(thanh pho|tp\.?|tinh)\s+/,'')
						.replace(/[^a-z0-9]+/g,'')
						.toUpperCase();
				}

				function compactOpenApiV2(arr){
					var out = {};
					if(!Array.isArray(arr)) return out;
					for(var i = 0; i < arr.length; i++){
						var p = arr[i];
						if(!p || !p.name || !Array.isArray(p.wards)) continue;
						var key = normProv(p.name);
						if(key === 'TPHOCHIMINH' || key === 'HCM') key = 'HOCHIMINH';
						if(key === 'THUATHIENHUE') key = 'HUE';
						var wArr = [];
						for(var k = 0; k < p.wards.length; k++){
							if(p.wards[k] && p.wards[k].name) wArr.push(p.wards[k].name);
						}
						if(wArr.length) out[key] = wArr;
					}
					return out;
				}

				function readLocalCache(){
					try{
						var raw = window.localStorage && localStorage.getItem(CACHE_KEY);
						if(!raw) return null;
						var parsed = JSON.parse(raw);
						if(parsed && parsed.d && parsed.exp && parsed.exp > Date.now() && Object.keys(parsed.d).length >= 30){
							var firstKey = Object.keys(parsed.d)[0];
							if(Array.isArray(parsed.d[firstKey])){
								return parsed.d;
							}
						}
					}catch(e){}
					return null;
				}

				function writeLocalCache(d){
					try{
						if(window.localStorage && d && Object.keys(d).length >= 30){
							localStorage.setItem(CACHE_KEY, JSON.stringify({ exp: Date.now() + CACHE_TTL, d: d }));
						}
					}catch(e){}
				}

				function loadGeoData(cb){
					if(geoData){ cb(geoData); return; }
					var cached = readLocalCache();
					if(cached){
						geoData = cached;
						cb(geoData);
						return;
					}

					var tryDirectOpenApi = function(){
						fetch('https://provinces.open-api.vn/api/v2/?depth=2')
							.then(function(r){ return r.ok ? r.json() : null; })
							.then(function(arr){
								var comp = compactOpenApiV2(arr);
								if(Object.keys(comp).length >= 30){
									geoData = comp;
									writeLocalCache(geoData);
									cb(geoData);
								} else {
									geoData = FALLBACK_GEO;
									cb(geoData);
								}
							})
							.catch(function(){
								geoData = FALLBACK_GEO;
								cb(geoData);
							});
					};

					var tryRest = function(){
						fetch(cfg.restUrl, { credentials: 'same-origin' })
							.then(function(r){ return r.ok ? r.json() : null; })
							.then(function(j){
								if(j && j.d && Object.keys(j.d).length >= 30){
									geoData = j.d;
									writeLocalCache(geoData);
									cb(geoData);
								} else {
									tryDirectOpenApi();
								}
							})
							.catch(tryDirectOpenApi);
					};

					if(cfg.staticUrl){
						fetch(cfg.staticUrl)
							.then(function(r){ return r.ok ? r.json() : null; })
							.then(function(j){
								if(j && j.d && Object.keys(j.d).length >= 30){
									geoData = j.d;
									writeLocalCache(geoData);
									cb(geoData);
								} else {
									tryRest();
								}
							})
							.catch(tryRest);
					} else {
						tryRest();
					}
				}

				function triggerWooCheckoutUpdate(){
					if(typeof window.jQuery === 'undefined') return;
					clearTimeout(updateTimer);
					updateTimer = setTimeout(function(){
						window.jQuery(document.body).trigger('update_checkout');
					}, 120);
				}

				// Bộ lọc tìm kiếm Select2/SelectWoo không cần gõ dấu tiếng Việt (rất tiện cho 100+ Phường/Xã)
				function vnSelectMatcher(params, data){
					if(!params || !params.term || !String(params.term).trim()){
						return data;
					}
					if(typeof data.text === 'undefined'){
						return null;
					}
					var term = stripAccents(params.term).trim();
					var text = stripAccents(data.text);
					if(text.indexOf(term) > -1){
						return data;
					}
					return null;
				}

				function enhanceSearchableSelect(sel, placeholder){
					if(!sel || typeof window.jQuery === 'undefined') return;
					var $ = window.jQuery;
					var $el = $(sel);
					var fn = $.fn.selectWoo ? 'selectWoo' : ($.fn.select2 ? 'select2' : null);
					if(!fn) return;
					if($el.hasClass('select2-hidden-accessible')){
						$el.trigger('change.select2');
						return;
					}
					try{
						$el[fn]({
							width: '100%',
							placeholder: placeholder,
							matcher: vnSelectMatcher,
							language: {
								noResults: function(){ return 'Không tìm thấy địa chỉ phù hợp'; },
								searching: function(){ return 'Đang tìm...'; }
							}
						});
					}catch(e){}
				}

				function ensureSelectEl(el, placeholder){
					if(!el) return null;
					if(el.tagName === 'SELECT'){
						el.classList.add('ssb-vnc-select');
						return el;
					}
					var s = document.createElement('select');
					s.id = el.id;
					s.name = el.name;
					s.className = (el.className || '') + ' ssb-vnc-select';
					var opt = document.createElement('option');
					opt.value = '';
					opt.textContent = placeholder;
					s.appendChild(opt);
					if(el.parentNode){
						el.parentNode.replaceChild(s, el);
					}
					return s;
				}

				function ensureStateOptions(prefix){
					var row = document.getElementById(prefix + '_state_field');
					if(row){
						row.style.display = '';
						row.classList.remove('hidden');
					}
					var stateEl = document.getElementById(prefix + '_state');
					if(!stateEl) return null;
					var prevVal = stateEl.value || (cfg.saved && cfg.saved[prefix + '_state']) || '';
					stateEl = ensureSelectEl(stateEl, 'Chọn Tỉnh / Thành phố');
					if(stateEl && stateEl.options.length < 10 && cfg.provinces){
						var frag = document.createDocumentFragment();
						var defOpt = document.createElement('option');
						defOpt.value = '';
						defOpt.textContent = 'Chọn Tỉnh / Thành phố';
						frag.appendChild(defOpt);
						var keys = Object.keys(cfg.provinces);
						for(var i = 0; i < keys.length; i++){
							var code = keys[i];
							var opt = document.createElement('option');
							opt.value = code;
							opt.textContent = cfg.provinces[code];
							if(code === prevVal) opt.selected = true;
							frag.appendChild(opt);
						}
						stateEl.innerHTML = '';
						stateEl.appendChild(frag);
						if(prevVal && cfg.provinces[prevVal]){
							stateEl.value = prevVal;
						}
					}
					enhanceSearchableSelect(stateEl, 'Chọn Tỉnh / Thành phố');
					return stateEl;
				}

				function populateSelect(sel, placeholder, items, preferredVal){
					if(!sel) return;
					var current = preferredVal || sel.value || '';
					var frag = document.createDocumentFragment();
					var defOpt = document.createElement('option');
					defOpt.value = '';
					defOpt.textContent = placeholder;
					frag.appendChild(defOpt);

					var matched = '';
					for(var i = 0; i < items.length; i++){
						var opt = document.createElement('option');
						opt.value = items[i];
						opt.textContent = items[i];
						if(items[i] === current){
							opt.selected = true;
							matched = items[i];
						}
						frag.appendChild(opt);
					}
					sel.innerHTML = '';
					sel.appendChild(frag);
					sel.value = matched;
					sel.classList.add('ssb-vnc-select');
					enhanceSearchableSelect(sel, placeholder);
				}

				function refreshWards(prefix, provCode, keepWard){
					var wardEl = ensureSelectEl(document.getElementById(prefix + '_city'), 'Chọn Phường / Xã / Đặc khu');
					if(!wardEl) return;
					var wards = (geoData && Array.isArray(geoData[provCode])) ? geoData[provCode] : [];
					var ph = wards.length ? 'Chọn Phường / Xã (' + wards.length + ')' : 'Chọn Phường / Xã / Đặc khu';
					populateSelect(wardEl, ph, wards, keepWard || '');
				}

				function handleStateChange(prefix, isInit){
					var stateEl = ensureStateOptions(prefix);
					if(!stateEl) return;
					var provCode = stateEl.value || '';
					var tracker = groupTrack[prefix];
					if(!isInit && provCode === tracker.state) return;
					tracker.state = provCode;
					tracker.city  = '__reset__';
					var keepWard = isInit ? ((document.getElementById(prefix + '_city') && document.getElementById(prefix + '_city').value) || (cfg.saved && cfg.saved[prefix + '_city']) || '') : '';
					refreshWards(prefix, provCode, keepWard);
					var wardEl = document.getElementById(prefix + '_city');
					tracker.city = wardEl ? (wardEl.value || '') : '';
					if(!isInit){
						triggerWooCheckoutUpdate();
					}
				}

				function handleWardChange(prefix){
					var wardEl = document.getElementById(prefix + '_city');
					if(!wardEl) return;
					var wardVal = wardEl.value || '';
					var tracker = groupTrack[prefix];
					if(wardVal === tracker.city) return;
					tracker.city = wardVal;
					if(cfg.wardShipping){
						triggerWooCheckoutUpdate();
					}
				}

				function syncAllGroups(isInit){
					['billing', 'shipping'].forEach(function(prefix){
						ensureStateOptions(prefix);
						var cityEl = ensureSelectEl(document.getElementById(prefix + '_city'), 'Chọn Phường / Xã / Đặc khu');
						enhanceSearchableSelect(cityEl, 'Chọn Phường / Xã / Đặc khu');
						var stateEl = document.getElementById(prefix + '_state');
						if(stateEl && stateEl.value){
							handleStateChange(prefix, isInit);
						}
					});
				}

				// ===== CHỈNH SỐ LƯỢNG (+/-) & XÓA SẢN PHẨM NGAY TẠI TRANG THANH TOÁN =====
				function sendCheckoutCartUpdate(cartKey, mode, qty, rowEl){
					if(!cfg.cartEdit || !cfg.ajaxUrl || !cartKey) return;
					if(rowEl) rowEl.classList.add('is-updating');
					var body = new URLSearchParams();
					body.append('action', 'ssb_vnc_update_cart_item');
					body.append('nonce', cfg.cartNonce || '');
					body.append('cart_key', cartKey);
					body.append('mode', mode);
					body.append('qty', String(qty));

					fetch(cfg.ajaxUrl, {
						method: 'POST',
						credentials: 'same-origin',
						headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
						body: body.toString()
					})
						.then(function(r){ return r.ok ? r.json() : null; })
						.then(function(res){
							if(res && res.success && res.data && res.data.is_empty){
								window.location.reload();
								return;
							}
							if(typeof window.jQuery !== 'undefined'){
								window.jQuery(document.body).trigger('update_checkout');
								window.jQuery(document.body).trigger('wc_fragment_refresh');
							} else {
								window.location.reload();
							}
						})
						.catch(function(){
							if(rowEl) rowEl.classList.remove('is-updating');
						});
				}

				function scheduleQtyUpdate(ctrlEl, nextQty){
					var cartKey = ctrlEl.getAttribute('data-cart-key') || '';
					var rowEl = ctrlEl.closest('tr.cart_item');
					if(!cartKey) return;
					clearTimeout(cartQtyTimers[cartKey]);
					cartQtyTimers[cartKey] = setTimeout(function(){
						sendCheckoutCartUpdate(cartKey, 'set', nextQty, rowEl);
					}, 240);
				}

				document.addEventListener('click', function(e){
					if(!cfg.cartEdit) return;
					var minusBtn = e.target.closest ? e.target.closest('.ssb-vnc-qty-minus') : null;
					var plusBtn  = e.target.closest ? e.target.closest('.ssb-vnc-qty-plus') : null;
					var rmBtn    = e.target.closest ? e.target.closest('.ssb-vnc-remove-btn') : null;

					if(minusBtn || plusBtn){
						e.preventDefault();
						var ctrl = (minusBtn || plusBtn).closest('.ssb-vnc-item-controls');
						var input = ctrl ? ctrl.querySelector('.ssb-vnc-qty-input') : null;
						if(!ctrl || !input) return;
						var cur = parseInt(input.value, 10) || 1;
						var max = parseInt(input.getAttribute('max') || '0', 10);
						var next = plusBtn ? cur + 1 : cur - 1;
						if(max > 0 && next > max) next = max;
						if(next < 1){
							sendCheckoutCartUpdate(ctrl.getAttribute('data-cart-key') || '', 'remove', 0, ctrl.closest('tr.cart_item'));
							return;
						}
						input.value = String(next);
						scheduleQtyUpdate(ctrl, next);
					} else if(rmBtn){
						e.preventDefault();
						var ctrlRm = rmBtn.closest('.ssb-vnc-item-controls');
						if(!ctrlRm) return;
						sendCheckoutCartUpdate(ctrlRm.getAttribute('data-cart-key') || '', 'remove', 0, ctrlRm.closest('tr.cart_item'));
					}
				});

				// Ủy quyền sự kiện trên document để không bao giờ mất listener khi WooCommerce vẽ lại DOM
				document.addEventListener('change', function(e){
					var t = e.target;
					if(!t) return;
					if(cfg.cartEdit && t.classList && t.classList.contains('ssb-vnc-qty-input')){
						var ctrl = t.closest('.ssb-vnc-item-controls');
						if(!ctrl) return;
						var val = parseInt(t.value, 10);
						var max = parseInt(t.getAttribute('max') || '0', 10);
						if(isNaN(val) || val < 1){
							sendCheckoutCartUpdate(ctrl.getAttribute('data-cart-key') || '', 'remove', 0, ctrl.closest('tr.cart_item'));
							return;
						}
						if(max > 0 && val > max) val = max;
						t.value = String(val);
						scheduleQtyUpdate(ctrl, val);
						return;
					}
					var id = t.id;
					if(id === 'billing_state') handleStateChange('billing', false);
					else if(id === 'shipping_state') handleStateChange('shipping', false);
					else if(id === 'billing_city') handleWardChange('billing');
					else if(id === 'shipping_city') handleWardChange('shipping');
				});

				function bindJQueryEvents(){
					if(typeof window.jQuery === 'undefined') return;
					var $ = window.jQuery;
					$(document.body).on('select2:select', '#billing_state', function(){ handleStateChange('billing', false); });
					$(document.body).on('select2:select', '#shipping_state', function(){ handleStateChange('shipping', false); });
					$(document.body).on('select2:select', '#billing_city', function(){ handleWardChange('billing'); });
					$(document.body).on('select2:select', '#shipping_city', function(){ handleWardChange('shipping'); });
					$(document.body).on('country_to_state_changed updated_checkout', function(){
						setTimeout(function(){ syncAllGroups(true); }, 35);
					});
				}

				function boot(){
					bindJQueryEvents();
					ensureStateOptions('billing');
					ensureStateOptions('shipping');
					loadGeoData(function(){
						syncAllGroups(true);
					});
				}

				if(document.readyState === 'loading'){
					document.addEventListener('DOMContentLoaded', boot);
				} else {
					boot();
				}
			})();
			</script>
			<?php
		}

		/* =========================================================================
		 * GIAO DIỆN QUẢN TRỊ & XỬ LÝ LƯU / XUẤT / NHẬP JSON
		 * ========================================================================= */

		/**
		 * Danh sách các trang con (Submenu) dưới menu gốc SumStore Core.
		 *
		 * @return array<string, array<string, string>>
		 */
		private function get_admin_pages(): array {
			return array(
				self::PARENT_MENU_SLUG   => array(
					'section'    => 'overview',
					'menu_title' => 'Tổng quan (Hub)',
					'page_title' => 'SumStore Core — Tổng quan & Bật/Tắt nhanh Module',
					'subtitle'   => 'Quản lý tập trung mọi tính năng lõi và sẵn sàng mở rộng thêm module con trong tương lai.',
				),
				'sumstore-core-system'   => array(
					'section'    => 'system',
					'menu_title' => 'Hệ thống & Hiệu năng',
					'page_title' => 'Hệ thống & Hiệu năng — SumStore Core',
					'subtitle'   => 'Classic Editor, Smart Cart Fragments và Nhân đôi bài viết/trang 1-Click.',
				),
				'sumstore-core-toc'      => array(
					'section'    => 'toc',
					'menu_title' => 'Mục lục Bài viết Pro',
					'page_title' => 'Mục lục Bài viết Pro — SumStore Core',
					'subtitle'   => 'Mục lục tự động chuẩn SEO, tương thích ngược hoàn toàn Easy Table of Contents.',
				),
				'sumstore-core-woo'        => array(
					'section'    => 'woo',
					'menu_title' => 'SKU & Ẩn danh mục',
					'page_title' => 'Tìm kiếm SKU & Ẩn danh mục — SumStore Core',
					'subtitle'   => 'Tìm kiếm mã SKU biến thể đồng bộ Flatsome Live Search và ẩn danh mục riêng tư.',
				),
				'sumstore-core-vncheckout' => array(
					'section'    => 'vncheckout',
					'menu_title' => 'Thanh toán Việt Nam',
					'page_title' => 'Thanh toán Việt Nam 2 Cấp Siêu Nhẹ — SumStore Core',
					'subtitle'   => 'Địa chỉ 2 cấp mới (34 Tỉnh/TP & Phường/Xã) cache tĩnh 0KB ngoài trang Thanh toán, sửa giỏ hàng tại chỗ & Decor Pro.',
				),
				'sumstore-core-thankyou'   => array(
					'section'    => 'thankyou',
					'menu_title' => 'Thank You, Email & Zalo',
					'page_title' => 'Trang Cảm Ơn, Email & Zalo ZNS — SumStore Core',
					'subtitle'   => 'Trang hoàn tất đơn hàng + VietQR, Email Cảm Ơn HTML và Zalo OA ZNS tự động.',
				),
				'sumstore-core-code'     => array(
					'section'    => 'code',
					'menu_title' => 'Chèn mã Tracking',
					'page_title' => 'Chèn mã Header / Body / Footer — SumStore Core',
					'subtitle'   => 'Chèn GA4, GTM, Meta Pixel và nút chat an toàn theo 3 vị trí chuẩn WordPress.',
				),
				'sumstore-core-backup'   => array(
					'section'    => 'backup',
					'menu_title' => 'GitHub Update & Sao lưu',
					'page_title' => 'GitHub Auto-Updater & Sao lưu JSON — SumStore Core',
					'subtitle'   => 'Cập nhật 1-Click từ GitHub Releases và xuất/nhập cấu hình chuẩn JSON.',
				),
			);
		}

		/**
		 * Danh sách các khóa cấu hình thuộc từng màn hình con (đảm bảo lưu từng submenu không làm mất dữ liệu submenu khác).
		 *
		 * @param string $section Tên section hiện tại.
		 * @return array<int, string>
		 */
		private function get_section_setting_keys( string $section ): array {
			$map = array(
				'overview' => array(
					'classic_editor_enabled',
					'smart_cart_fragments',
					'duplicator_enabled',
					'toc_enabled',
					'search_enabled',
					'hide_enabled',
					'sw_enabled',
					'vnc_enabled',
					'ty_enabled',
					'ty_email_enabled',
					'zns_enabled',
					'code_head_enabled',
					'code_body_enabled',
					'code_footer_enabled',
					'gh_updater_enabled',
				),
				'system'   => array(
					'classic_editor_enabled',
					'classic_editor_types',
					'disable_block_widgets',
					'remove_gutenberg_css',
					'smart_cart_fragments',
					'duplicator_enabled',
					'duplicator_types',
					'duplicator_suffix',
					'duplicator_status',
					'duplicator_redirect',
				),
				'toc'      => array(
					'toc_enabled',
					'toc_post_types',
					'toc_position',
					'toc_min_headings',
					'toc_headings',
					'toc_exclude_keywords',
					'toc_title',
					'toc_show_icon',
					'toc_toggle_enabled',
					'toc_default_desktop',
					'toc_default_mobile',
					'toc_numbering',
					'toc_width_mode',
					'toc_width_custom',
					'toc_border_radius',
					'toc_font_size',
					'toc_theme_preset',
					'toc_color_bg',
					'toc_color_border',
					'toc_color_title',
					'toc_color_link',
					'toc_color_hover',
					'toc_scroll_offset',
				),
				'woo'      => array(
					'search_enabled',
					'search_sku',
					'search_excerpt',
					'search_content',
					'search_cat',
					'search_tag',
					'hide_enabled',
					'hide_categories',
					'hide_in_shop',
					'hide_in_search',
					'hide_in_widgets',
					'hide_product_ids',
				),
				'vncheckout' => array(
					'vnc_enabled',
					'vnc_merge_fullname',
					'vnc_checkout_cart_edit',
					'vnc_address_last',
					'vnc_shipping_phone',
					'vnc_hide_unnecessary',
					'vnc_email_optional',
					'vnc_vnd_symbol',
					'vnc_remove_shipping_label',
					'vnc_shipping_enabled',
					'vnc_shipping_replace_rates',
					'vnc_shipping_label',
					'vnc_shipping_default_fee',
					'vnc_shipping_free_min',
					'vnc_shipping_rules',
					'vnc_paypal_vnd_enabled',
					'vnc_paypal_rate',
					'vnc_ui_decor_enabled',
					'vnc_ui_primary_color',
					'vnc_ui_accent_color',
					'vnc_ui_show_steps',
					'vnc_ui_show_trust',
				),
				'thankyou' => array(
					'ty_enabled',
					'ty_heading',
					'ty_subheading',
					'ty_primary_color',
					'ty_accent_color',
					'ty_show_stepper',
					'ty_hotline',
					'ty_zalo_url',
					'ty_shop_btn_text',
					'ty_bank_qr_enabled',
					'ty_bank_id',
					'ty_bank_account',
					'ty_bank_holder',
					'ty_bank_memo_prefix',
					'ty_coupon_enabled',
					'ty_coupon_code',
					'ty_coupon_desc',
					'ty_email_enabled',
					'ty_email_subject',
					'ty_email_sender_name',
					'ty_email_reply_to',
					'ty_email_logo_url',
					'ty_email_greeting',
					'ty_email_footer_note',
					'ty_email_disable_wc_default',
					'zns_enabled',
					'zns_sandbox_mode',
					'zns_app_id',
					'zns_secret_key',
					'zns_refresh_token',
					'zns_template_id',
					'zns_param_map',
				),
				'code'     => array(
					'code_head_enabled',
					'code_head',
					'code_body_enabled',
					'code_body',
					'code_footer_enabled',
					'code_footer',
					'code_exclude_admins',
				),
			);

			return $map[ $section ] ?? array();
		}

		/**
		 * Thêm nút "Tổng quan" & "Cài đặt" nhanh trên trang danh sách Plugin.
		 *
		 * @param array<int, string> $links Danh sách liên kết.
		 * @return array<int, string>
		 */
		public function add_plugin_action_links( array $links ): array {
			$hub_link = '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PARENT_MENU_SLUG ) ) . '"><strong>Bảng điều khiển</strong></a>';
			array_unshift( $links, $hub_link );
			return $links;
		}

		/**
		 * Đăng ký Menu gốc ngoài thanh trái WP-Admin (vị trí 55, ngay trên WooCommerce)
		 * cùng toàn bộ các trang Submenu phân cấp rõ ràng + hook mở rộng cho add-on tương lai.
		 */
		public function register_admin_menu(): void {
			$svg_icon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>';
			$icon_uri = 'data:image/svg+xml;base64,' . base64_encode( $svg_icon );

			add_menu_page(
				'SumStore Core Booster',
				'SumStore Core',
				'manage_options',
				self::PARENT_MENU_SLUG,
				array( $this, 'render_admin_page' ),
				$icon_uri,
				55
			);

			foreach ( $this->get_admin_pages() as $slug => $meta ) {
				add_submenu_page(
					self::PARENT_MENU_SLUG,
					$meta['page_title'],
					$meta['menu_title'],
					'manage_options',
					$slug,
					array( $this, 'render_admin_page' )
				);
			}

			/**
			 * Hook mở rộng cho phép các plugin phụ (add-on) tự gắn thêm submenu trực tiếp dưới menu gốc SumStore Core.
			 *
			 * Ví dụ sử dụng ở plugin phụ:
			 * add_action( 'sumstore_core_register_submenus', function( string $parent_slug ) {
			 *     add_submenu_page( $parent_slug, 'Tên trang phụ', 'Tính năng phụ', 'manage_options', 'sumstore-addon-xyz', 'callback_render' );
			 * } );
			 */
			do_action( 'sumstore_core_register_submenus', self::PARENT_MENU_SLUG );
		}

		/**
		 * Xử lý các hành động POST trong trang quản trị (Lưu theo từng phân mục, Email Test, Zalo ZNS, GitHub Update, Xuất/Nhập JSON, Khôi phục mặc định).
		 */
		public function handle_admin_actions(): void {
			if ( ! isset( $_POST['ssb_action'] ) || ! is_string( $_POST['ssb_action'] ) ) {
				return;
			}

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html( 'Bạn không có quyền quản trị để thực hiện thao tác này.' ), 403 );
			}

			$action      = sanitize_key( wp_unslash( $_POST['ssb_action'] ) );
			$admin_pages = $this->get_admin_pages();
			$return_page = isset( $_POST['ssb_return_page'] ) && is_string( $_POST['ssb_return_page'] )
				? sanitize_key( wp_unslash( $_POST['ssb_return_page'] ) )
				: self::PARENT_MENU_SLUG;

			if ( ! isset( $admin_pages[ $return_page ] ) ) {
				$return_page = self::PARENT_MENU_SLUG;
			}

			// 1. Lưu cài đặt theo đúng phân mục hiện tại (không bao giờ ghi đè cài đặt của các submenu khác).
			if ( 'save_settings' === $action ) {
				check_admin_referer( 'sumstore_cb_save_settings', 'ssb_nonce' );

				$section      = isset( $_POST['ssb_section'] ) && is_string( $_POST['ssb_section'] )
					? sanitize_key( wp_unslash( $_POST['ssb_section'] ) )
					: ( $admin_pages[ $return_page ]['section'] ?? 'overview' );
				$raw_input    = isset( $_POST['ssb'] ) && is_array( $_POST['ssb'] ) ? wp_unslash( $_POST['ssb'] ) : array();
				$defaults     = self::get_defaults();
				$section_keys = $this->get_section_setting_keys( $section );
				$merged       = $this->settings;

				if ( ! empty( $section_keys ) ) {
					foreach ( $section_keys as $opt_key ) {
						if ( array_key_exists( $opt_key, $raw_input ) ) {
							$merged[ $opt_key ] = $raw_input[ $opt_key ];
						} elseif ( isset( $defaults[ $opt_key ] ) && is_array( $defaults[ $opt_key ] ) ) {
							$merged[ $opt_key ] = array();
						} else {
							$merged[ $opt_key ] = 0;
						}
					}
				} else {
					$merged = array_merge( $merged, $raw_input );
				}

				$sanitized = $this->sanitize_settings( $merged );

				update_option( self::OPTION_KEY, $sanitized, 'yes' );
				if ( function_exists( 'wp_cache_delete' ) ) {
					wp_cache_delete( self::OPTION_KEY, 'options' );
				}
				$this->settings = $sanitized;

				wp_safe_redirect(
					add_query_arg(
						array(
							'page'    => $return_page,
							'ssb_msg' => 'saved',
						),
						admin_url( 'admin.php' )
					)
				);
				exit;
			}

			// 1b. Gửi thử Email Cảm Ơn HTML tới địa chỉ Admin kiểm tra.
			if ( 'send_test_email' === $action ) {
				check_admin_referer( 'sumstore_cb_send_test_email', 'ssb_test_email_nonce' );

				$test_email = isset( $_POST['ssb_test_email'] ) && is_string( $_POST['ssb_test_email'] )
					? sanitize_email( wp_unslash( $_POST['ssb_test_email'] ) )
					: '';

				if ( '' === $test_email || ! is_email( $test_email ) ) {
					$test_email = sanitize_email( (string) get_option( 'admin_email' ) );
				}

				$sent = ( '' !== $test_email && is_email( $test_email ) )
					? $this->send_branded_thankyou_email( null, $test_email )
					: false;

				wp_safe_redirect(
					add_query_arg(
						array(
							'page'    => 'sumstore-core-thankyou',
							'ssb_msg' => $sent ? 'test_email_sent' : 'test_email_failed',
						),
						admin_url( 'admin.php' )
					)
				);
				exit;
			}

			// 1b-2. Làm mới Zalo OA Access Token ngay lập tức để kiểm tra kết nối OAuth v4.
			if ( 'refresh_zns_token' === $action ) {
				check_admin_referer( 'sumstore_cb_refresh_zns', 'ssb_zns_refresh_nonce' );

				$res = $this->refresh_zalo_access_token( true );
				set_transient( 'sumstore_cb_zns_notice', $res['message'], 60 );

				wp_safe_redirect(
					add_query_arg(
						array(
							'page'    => 'sumstore-core-thankyou',
							'ssb_msg' => $res['ok'] ? 'zns_token_ok' : 'zns_token_err',
						),
						admin_url( 'admin.php' )
					)
				);
				exit;
			}

			// 1b-3. Gửi thử tin nhắn Zalo ZNS tới số điện thoại kiểm tra.
			if ( 'send_test_zns' === $action ) {
				check_admin_referer( 'sumstore_cb_send_test_zns', 'ssb_test_zns_nonce' );

				$test_phone = isset( $_POST['ssb_test_zns_phone'] ) && is_string( $_POST['ssb_test_zns_phone'] )
					? sanitize_text_field( wp_unslash( $_POST['ssb_test_zns_phone'] ) )
					: '';

				$res  = $this->send_zalo_zns_message( null, $test_phone );
				$note = $res['ok']
					? ( 'Đã gửi tin nhắn Zalo ZNS thử nghiệm tới ' . $test_phone . ' thành công! (msg_id: ' . ( '' !== $res['msg_id'] ? $res['msg_id'] : 'OK' ) . ')' )
					: $res['message'];
				set_transient( 'sumstore_cb_zns_notice', $note, 60 );

				wp_safe_redirect(
					add_query_arg(
						array(
							'page'    => 'sumstore-core-thankyou',
							'ssb_msg' => $res['ok'] ? 'zns_test_ok' : 'zns_test_err',
						),
						admin_url( 'admin.php' )
					)
				);
				exit;
			}

			// 1c. Lưu cấu hình GitHub Auto-Updater.
			if ( 'save_github_settings' === $action ) {
				check_admin_referer( 'sumstore_cb_save_github', 'ssb_gh_nonce' );

				$old_repo                     = $this->get_normalized_github_repo();
				$gh_input                     = isset( $_POST['ssb_gh'] ) && is_array( $_POST['ssb_gh'] ) ? wp_unslash( $_POST['ssb_gh'] ) : array();
				$merged                       = $this->settings;
				$merged['gh_updater_enabled'] = ! empty( $gh_input['gh_updater_enabled'] ) ? 1 : 0;
				$merged['gh_repo']            = isset( $gh_input['gh_repo'] ) && is_string( $gh_input['gh_repo'] ) ? trim( $gh_input['gh_repo'] ) : '';
				$merged['gh_token']           = isset( $gh_input['gh_token'] ) && is_string( $gh_input['gh_token'] ) ? trim( $gh_input['gh_token'] ) : '';

				$sanitized = $this->sanitize_settings( $merged );
				update_option( self::OPTION_KEY, $sanitized, 'yes' );
				$this->settings = $sanitized;

				if ( '' !== $old_repo ) {
					delete_site_transient( 'sumstore_cb_gh_rel_' . md5( $old_repo ) );
				}
				$new_repo = $this->get_normalized_github_repo();
				if ( '' !== $new_repo ) {
					delete_site_transient( 'sumstore_cb_gh_rel_' . md5( $new_repo ) );
				}
				delete_site_transient( 'update_plugins' );

				wp_safe_redirect(
					add_query_arg(
						array(
							'page'    => 'sumstore-core-backup',
							'ssb_msg' => 'gh_saved',
						),
						admin_url( 'admin.php' )
					)
				);
				exit;
			}

			// 1d. Kiểm tra phiên bản mới từ GitHub ngay lập tức.
			if ( 'check_github_update' === $action ) {
				check_admin_referer( 'sumstore_cb_check_github', 'ssb_gh_check_nonce' );

				$repo = $this->get_normalized_github_repo();
				if ( '' === $repo ) {
					$status_msg = 'gh_checked_no_repo';
				} else {
					delete_site_transient( 'update_plugins' );
					$release = $this->fetch_github_latest_release( true );
					if ( is_array( $release ) && ! empty( $release['version'] ) ) {
						$status_msg = version_compare( $release['version'], self::VERSION, '>' )
							? 'gh_checked_new'
							: 'gh_checked_latest';
					} else {
						$status_msg = 'gh_checked_error';
					}
				}

				wp_safe_redirect(
					add_query_arg(
						array(
							'page'    => 'sumstore-core-backup',
							'ssb_msg' => $status_msg,
						),
						admin_url( 'admin.php' )
					)
				);
				exit;
			}

			// 1f. Đồng bộ file JSON tĩnh 63 Tỉnh / Quận / Xã (~120KB) cho Thanh toán Việt Nam Siêu Nhẹ.
			if ( 'sync_vn_geo' === $action ) {
				check_admin_referer( 'sumstore_cb_sync_vn_geo', 'ssb_vn_geo_nonce' );
				$res = $this->sync_vn_geo_static_cache();

				// Tự động BẬT module Thanh toán Việt Nam nếu plugin cũ đã tắt (tránh trường hợp bấm Đồng bộ xong quên bấm Lưu thay đổi).
				if ( $res['ok'] && ! $this->is_legacy_vn_checkout_active() && empty( $this->settings['vnc_enabled'] ) ) {
					$merged                = $this->settings;
					$merged['vnc_enabled'] = 1;
					$sanitized             = $this->sanitize_settings( $merged );
					update_option( self::OPTION_KEY, $sanitized, 'yes' );
					if ( function_exists( 'wp_cache_delete' ) ) {
						wp_cache_delete( self::OPTION_KEY, 'options' );
					}
					$this->settings = $sanitized;
					$res['message'] .= ' Đã tự động BẬT Thanh toán Việt Nam trên trang /checkout/!';
				}

				set_transient( 'sumstore_cb_vnc_notice', $res['message'], 60 );

				wp_safe_redirect(
					add_query_arg(
						array(
							'page'    => 'sumstore-core-vncheckout',
							'ssb_msg' => $res['ok'] ? 'vnc_geo_ok' : 'vnc_geo_err',
						),
						admin_url( 'admin.php' )
					)
				);
				exit;
			}

			// 2. Xuất file cấu hình .json.
			if ( 'export_json' === $action ) {
				check_admin_referer( 'sumstore_cb_export_json', 'ssb_export_nonce' );

				$export_settings                      = $this->settings;
				$export_settings['gh_token']          = '';
				$export_settings['zns_secret_key']    = '';
				$export_settings['zns_refresh_token'] = '';
				$export_settings['zns_access_token']  = '';
				$export_settings['zns_token_expires'] = 0;

				$payload = array(
					'plugin'      => 'SumStore Core Booster',
					'version'     => self::VERSION,
					'exported_at' => gmdate( 'c' ),
					'settings'    => $export_settings,
				);

				$filename = 'sumstore-core-settings-' . gmdate( 'Y-m-d' ) . '.json';
				nocache_headers();
				header( 'Content-Type: application/json; charset=utf-8' );
				header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
				echo wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
				exit;
			}

			// 3. Nhập cấu hình .json (hỗ trợ cả tải file lẫn dán JSON trực tiếp).
			if ( 'import_json' === $action ) {
				check_admin_referer( 'sumstore_cb_import_json', 'ssb_import_nonce' );

				$json_raw = '';
				if (
					isset( $_FILES['ssb_import_file']['tmp_name'] ) &&
					is_string( $_FILES['ssb_import_file']['tmp_name'] ) &&
					'' !== $_FILES['ssb_import_file']['tmp_name'] &&
					is_uploaded_file( $_FILES['ssb_import_file']['tmp_name'] )
				) {
					$file_contents = file_get_contents( $_FILES['ssb_import_file']['tmp_name'] );
					if ( is_string( $file_contents ) ) {
						$json_raw = $file_contents;
					}
				} elseif ( isset( $_POST['ssb_import_json'] ) && is_string( $_POST['ssb_import_json'] ) ) {
					$json_raw = trim( (string) wp_unslash( $_POST['ssb_import_json'] ) );
				}

				$decoded = '' !== $json_raw ? json_decode( $json_raw, true ) : null;

				if ( ! is_array( $decoded ) || JSON_ERROR_NONE !== json_last_error() ) {
					wp_safe_redirect(
						add_query_arg(
							array(
								'page'    => 'sumstore-core-backup',
								'ssb_msg' => 'import_error',
							),
							admin_url( 'admin.php' )
						)
					);
					exit;
				}

				$import_data = ( isset( $decoded['settings'] ) && is_array( $decoded['settings'] ) ) ? $decoded['settings'] : $decoded;
				foreach ( array( 'gh_token', 'zns_secret_key', 'zns_refresh_token', 'zns_access_token' ) as $secret_key ) {
					if ( empty( $import_data[ $secret_key ] ) && ! empty( $this->settings[ $secret_key ] ) ) {
						$import_data[ $secret_key ] = (string) $this->settings[ $secret_key ];
					}
				}
				if ( empty( $import_data['zns_token_expires'] ) && ! empty( $this->settings['zns_token_expires'] ) ) {
					$import_data['zns_token_expires'] = (int) $this->settings['zns_token_expires'];
				}
				$sanitized = $this->sanitize_settings( $import_data );

				update_option( self::OPTION_KEY, $sanitized, 'yes' );
				$this->settings = $sanitized;

				wp_safe_redirect(
					add_query_arg(
						array(
							'page'    => 'sumstore-core-backup',
							'ssb_msg' => 'imported',
						),
						admin_url( 'admin.php' )
					)
				);
				exit;
			}

			// 4. Khôi phục cấu hình mặc định.
			if ( 'reset_defaults' === $action ) {
				check_admin_referer( 'sumstore_cb_reset_defaults', 'ssb_reset_nonce' );

				$defaults = self::get_defaults();
				update_option( self::OPTION_KEY, $defaults, 'yes' );
				$this->settings = $defaults;

				wp_safe_redirect(
					add_query_arg(
						array(
							'page'    => 'sumstore-core-backup',
							'ssb_msg' => 'reset',
						),
						admin_url( 'admin.php' )
					)
				);
				exit;
			}
		}

		/**
		 * Làm sạch và chuẩn hóa toàn bộ mảng cài đặt (an toàn cho PHP 8.1+ và bảo toàn thẻ <script> cho Admin tối cao).
		 *
		 * @param array<string, mixed> $input Dữ liệu đầu vào.
		 * @return array<string, mixed>
		 */
		private function sanitize_settings( array $input ): array {
			$defaults = self::get_defaults();
			$clean    = array();

			$bool_keys = array(
				'classic_editor_enabled',
				'disable_block_widgets',
				'remove_gutenberg_css',
				'smart_cart_fragments',
				'duplicator_enabled',
				'toc_enabled',
				'toc_show_icon',
				'toc_toggle_enabled',
				'search_enabled',
				'search_sku',
				'search_excerpt',
				'search_content',
				'search_cat',
				'search_tag',
				'hide_enabled',
				'hide_in_shop',
				'hide_in_search',
				'hide_in_widgets',
				'ty_enabled',
				'ty_show_stepper',
				'ty_bank_qr_enabled',
				'ty_coupon_enabled',
				'ty_email_enabled',
				'ty_email_disable_wc_default',
				'zns_enabled',
				'zns_sandbox_mode',
				'code_head_enabled',
				'code_body_enabled',
				'code_footer_enabled',
				'code_exclude_admins',
				'gh_updater_enabled',
				'sw_enabled',
				'vnc_enabled',
				'vnc_merge_fullname',
				'vnc_checkout_cart_edit',
				'vnc_address_last',
				'vnc_shipping_phone',
				'vnc_hide_unnecessary',
				'vnc_email_optional',
				'vnc_vnd_symbol',
				'vnc_remove_shipping_label',
				'vnc_shipping_enabled',
				'vnc_shipping_replace_rates',
				'vnc_paypal_vnd_enabled',
				'vnc_ui_decor_enabled',
				'vnc_ui_show_steps',
				'vnc_ui_show_trust',
			);

			foreach ( $bool_keys as $bk ) {
				$clean[ $bk ] = ! empty( $input[ $bk ] ) ? 1 : 0;
			}

			// Post types hợp lệ.
			$valid_editor_types            = array( 'post', 'page', 'product', 'blocks' );
			$clean['classic_editor_types'] = $this->sanitize_whitelist_array( $input['classic_editor_types'] ?? array(), $valid_editor_types );
			$clean['duplicator_types']     = $this->sanitize_whitelist_array( $input['duplicator_types'] ?? array(), $valid_editor_types );

			$clean['duplicator_suffix']   = isset( $input['duplicator_suffix'] ) && is_string( $input['duplicator_suffix'] )
				? sanitize_text_field( $input['duplicator_suffix'] )
				: $defaults['duplicator_suffix'];
			$clean['duplicator_status']   = in_array( $input['duplicator_status'] ?? '', array( 'draft', 'pending' ), true )
				? (string) $input['duplicator_status']
				: 'draft';
			$clean['duplicator_redirect'] = in_array( $input['duplicator_redirect'] ?? '', array( 'edit', 'list' ), true )
				? (string) $input['duplicator_redirect']
				: 'edit';

			// TAB 2: TOC Pro.
			$clean['toc_post_types'] = $this->sanitize_whitelist_array( $input['toc_post_types'] ?? array(), array( 'post', 'page', 'product' ) );
			$valid_positions         = array( 'before_first_heading', 'after_first_heading', 'after_first_paragraph', 'top', 'shortcode_only' );
			$clean['toc_position']   = in_array( $input['toc_position'] ?? '', $valid_positions, true )
				? (string) $input['toc_position']
				: 'before_first_heading';

			$min_h                     = isset( $input['toc_min_headings'] ) ? (int) $input['toc_min_headings'] : 3;
			$clean['toc_min_headings'] = max( 1, min( 10, $min_h ) );

			$clean['toc_headings'] = $this->sanitize_whitelist_array( $input['toc_headings'] ?? array(), array( 'h2', 'h3', 'h4', 'h5' ) );
			if ( empty( $clean['toc_headings'] ) ) {
				$clean['toc_headings'] = array( 'h2', 'h3' );
			}

			$clean['toc_exclude_keywords'] = isset( $input['toc_exclude_keywords'] ) && is_string( $input['toc_exclude_keywords'] )
				? sanitize_text_field( $input['toc_exclude_keywords'] )
				: '';

			$clean['toc_title'] = isset( $input['toc_title'] ) && is_string( $input['toc_title'] )
				? sanitize_text_field( $input['toc_title'] )
				: $defaults['toc_title'];
			if ( '' === trim( $clean['toc_title'] ) ) {
				$clean['toc_title'] = $defaults['toc_title'];
			}

			$clean['toc_default_desktop'] = in_array( $input['toc_default_desktop'] ?? '', array( 'expanded', 'collapsed' ), true )
				? (string) $input['toc_default_desktop']
				: 'expanded';
			$clean['toc_default_mobile']  = in_array( $input['toc_default_mobile'] ?? '', array( 'expanded', 'collapsed' ), true )
				? (string) $input['toc_default_mobile']
				: 'collapsed';

			$clean['toc_numbering'] = in_array( $input['toc_numbering'] ?? '', array( 'hierarchical', 'decimal', 'disc', 'none' ), true )
				? (string) $input['toc_numbering']
				: 'hierarchical';

			$clean['toc_width_mode'] = in_array( $input['toc_width_mode'] ?? '', array( 'auto', 'full', 'custom' ), true )
				? (string) $input['toc_width_mode']
				: 'full';

			$width_custom              = isset( $input['toc_width_custom'] ) && is_string( $input['toc_width_custom'] )
				? trim( sanitize_text_field( $input['toc_width_custom'] ) )
				: '420px';
			$clean['toc_width_custom'] = preg_match( '/^\d+(\.\d+)?(px|%|vw|rem)$/', $width_custom ) ? $width_custom : '420px';

			$radius                     = isset( $input['toc_border_radius'] ) ? (int) $input['toc_border_radius'] : 8;
			$clean['toc_border_radius'] = max( 0, min( 40, $radius ) );

			$font_size              = isset( $input['toc_font_size'] ) && is_string( $input['toc_font_size'] )
				? trim( sanitize_text_field( $input['toc_font_size'] ) )
				: '15px';
			$clean['toc_font_size'] = preg_match( '/^\d+(\.\d+)?(px|%|em|rem)$/', $font_size ) ? $font_size : '15px';

			$valid_presets             = array_keys( self::get_toc_presets() );
			$clean['toc_theme_preset'] = in_array( $input['toc_theme_preset'] ?? '', $valid_presets, true )
				? (string) $input['toc_theme_preset']
				: 'subtle_gray';

			$color_fields = array(
				'toc_color_bg'     => '#f8fafc',
				'toc_color_border' => '#cbd5e1',
				'toc_color_title'  => '#0f172a',
				'toc_color_link'   => '#334155',
				'toc_color_hover'  => '#0284c7',
				'ty_primary_color' => '#00779e',
				'ty_accent_color'  => '#f26522',
			);
			foreach ( $color_fields as $ck => $fallback_hex ) {
				$raw_hex      = isset( $input[ $ck ] ) && is_string( $input[ $ck ] ) ? trim( $input[ $ck ] ) : $fallback_hex;
				$sanitized_hx = sanitize_hex_color( $raw_hex );
				$clean[ $ck ] = $sanitized_hx ? $sanitized_hx : $fallback_hex;
			}

			$offset                     = isset( $input['toc_scroll_offset'] ) ? (int) $input['toc_scroll_offset'] : 90;
			$clean['toc_scroll_offset'] = max( 0, min( 400, $offset ) );

			// TAB 3: Ẩn danh mục & ID sản phẩm.
			$raw_cats                 = isset( $input['hide_categories'] ) && is_array( $input['hide_categories'] ) ? $input['hide_categories'] : array();
			$clean['hide_categories'] = array_values( array_unique( array_filter( array_map( 'absint', $raw_cats ) ) ) );

			$raw_prod_ids              = isset( $input['hide_product_ids'] ) && is_string( $input['hide_product_ids'] ) ? $input['hide_product_ids'] : '';
			$parsed_ids                = preg_split( '/[\s,;]+/', trim( $raw_prod_ids ) );
			$clean_ids                 = is_array( $parsed_ids ) ? array_values( array_unique( array_filter( array_map( 'absint', $parsed_ids ) ) ) ) : array();
			$clean['hide_product_ids'] = implode( ', ', $clean_ids );

			// TAB 4: Trang Cảm Ơn (Thank You) & Email Cảm Ơn HTML.
			$ty_text_fields = array(
				'ty_heading',
				'ty_hotline',
				'ty_shop_btn_text',
				'ty_bank_account',
				'ty_bank_holder',
				'ty_bank_memo_prefix',
				'ty_coupon_code',
				'ty_coupon_desc',
				'ty_email_subject',
				'ty_email_sender_name',
			);
			foreach ( $ty_text_fields as $tf ) {
				$val          = isset( $input[ $tf ] ) && is_string( $input[ $tf ] ) ? sanitize_text_field( $input[ $tf ] ) : (string) $defaults[ $tf ];
				$clean[ $tf ] = $val;
			}

			if ( '' === trim( $clean['ty_heading'] ) ) {
				$clean['ty_heading'] = (string) $defaults['ty_heading'];
			}
			if ( '' === trim( $clean['ty_shop_btn_text'] ) ) {
				$clean['ty_shop_btn_text'] = (string) $defaults['ty_shop_btn_text'];
			}
			if ( '' === trim( $clean['ty_email_subject'] ) ) {
				$clean['ty_email_subject'] = (string) $defaults['ty_email_subject'];
			}

			$clean['ty_subheading']        = isset( $input['ty_subheading'] ) && is_string( $input['ty_subheading'] )
				? sanitize_textarea_field( $input['ty_subheading'] )
				: (string) $defaults['ty_subheading'];
			$clean['ty_email_greeting']    = isset( $input['ty_email_greeting'] ) && is_string( $input['ty_email_greeting'] )
				? sanitize_textarea_field( $input['ty_email_greeting'] )
				: (string) $defaults['ty_email_greeting'];
			$clean['ty_email_footer_note'] = isset( $input['ty_email_footer_note'] ) && is_string( $input['ty_email_footer_note'] )
				? sanitize_textarea_field( $input['ty_email_footer_note'] )
				: (string) $defaults['ty_email_footer_note'];

			$clean['ty_zalo_url']       = isset( $input['ty_zalo_url'] ) && is_string( $input['ty_zalo_url'] )
				? esc_url_raw( trim( $input['ty_zalo_url'] ) )
				: (string) $defaults['ty_zalo_url'];
			$clean['ty_email_logo_url'] = isset( $input['ty_email_logo_url'] ) && is_string( $input['ty_email_logo_url'] )
				? esc_url_raw( trim( $input['ty_email_logo_url'] ) )
				: '';
			$clean['ty_email_reply_to'] = isset( $input['ty_email_reply_to'] ) && is_string( $input['ty_email_reply_to'] )
				? sanitize_email( trim( $input['ty_email_reply_to'] ) )
				: '';

			$valid_banks         = array_keys( self::get_vietqr_banks() );
			$clean['ty_bank_id'] = in_array( $input['ty_bank_id'] ?? '', $valid_banks, true )
				? (string) $input['ty_bank_id']
				: 'MB';

			// TAB 4B: Zalo OA ZNS tự động.
			$clean['zns_app_id']        = isset( $input['zns_app_id'] ) && is_string( $input['zns_app_id'] )
				? trim( sanitize_text_field( $input['zns_app_id'] ) )
				: '';
			$clean['zns_secret_key']    = isset( $input['zns_secret_key'] ) && is_string( $input['zns_secret_key'] )
				? trim( sanitize_text_field( $input['zns_secret_key'] ) )
				: '';
			$clean['zns_refresh_token'] = isset( $input['zns_refresh_token'] ) && is_string( $input['zns_refresh_token'] )
				? trim( sanitize_text_field( $input['zns_refresh_token'] ) )
				: '';
			$clean['zns_template_id']   = isset( $input['zns_template_id'] ) && is_string( $input['zns_template_id'] )
				? trim( sanitize_text_field( $input['zns_template_id'] ) )
				: '';
			$clean['zns_param_map']     = isset( $input['zns_param_map'] ) && is_string( $input['zns_param_map'] )
				? sanitize_textarea_field( $input['zns_param_map'] )
				: (string) $defaults['zns_param_map'];

			// Giữ lại Access Token đã cấp nếu thông tin OAuth không thay đổi; nếu đổi App ID / Refresh Token thì reset để lấy token mới.
			$oauth_changed = (
				$clean['zns_app_id'] !== (string) ( $this->settings['zns_app_id'] ?? '' ) ||
				$clean['zns_refresh_token'] !== (string) ( $this->settings['zns_refresh_token'] ?? '' )
			);
			if ( ! $oauth_changed && ! empty( $this->settings['zns_access_token'] ) ) {
				$clean['zns_access_token']  = (string) $this->settings['zns_access_token'];
				$clean['zns_token_expires'] = (int) ( $this->settings['zns_token_expires'] ?? 0 );
			} else {
				$clean['zns_access_token']  = isset( $input['zns_access_token'] ) && is_string( $input['zns_access_token'] )
					? trim( sanitize_text_field( $input['zns_access_token'] ) )
					: '';
				$clean['zns_token_expires'] = isset( $input['zns_token_expires'] ) ? absint( $input['zns_token_expires'] ) : 0;
			}

			// TAB 5: Chèn mã Header/Body/Footer (chỉ Admin manage_options, giữ nguyên thẻ <script>/<style>/<meta>).
			if ( current_user_can( 'manage_options' ) ) {
				$clean['code_head']   = isset( $input['code_head'] ) && is_string( $input['code_head'] ) ? $input['code_head'] : '';
				$clean['code_body']   = isset( $input['code_body'] ) && is_string( $input['code_body'] ) ? $input['code_body'] : '';
				$clean['code_footer'] = isset( $input['code_footer'] ) && is_string( $input['code_footer'] ) ? $input['code_footer'] : '';
			} else {
				$clean['code_head']   = (string) $this->get_opt( 'code_head', '' );
				$clean['code_body']   = (string) $this->get_opt( 'code_body', '' );
				$clean['code_footer'] = (string) $this->get_opt( 'code_footer', '' );
			}

			// TAB 6: GitHub Auto-Updater.
			$raw_repo = isset( $input['gh_repo'] ) && is_string( $input['gh_repo'] ) ? trim( sanitize_text_field( $input['gh_repo'] ) ) : '';
			$raw_repo = (string) preg_replace( '#^https?://(www\.)?github\.com/#i', '', $raw_repo );
			$raw_repo = trim( $raw_repo, "/ \t\n\r\0\x0B" );
			$raw_repo = (string) preg_replace( '/\.git$/i', '', $raw_repo );
			$clean['gh_repo']  = $raw_repo;
			$clean['gh_token'] = isset( $input['gh_token'] ) && is_string( $input['gh_token'] )
				? trim( sanitize_text_field( $input['gh_token'] ) )
				: '';

			// MODULE 8: Thanh toán Việt Nam Siêu Nhẹ.
			$clean['vnc_shipping_label']       = isset( $input['vnc_shipping_label'] ) && is_string( $input['vnc_shipping_label'] )
				? sanitize_text_field( $input['vnc_shipping_label'] )
				: (string) $defaults['vnc_shipping_label'];
			if ( '' === trim( $clean['vnc_shipping_label'] ) ) {
				$clean['vnc_shipping_label'] = (string) $defaults['vnc_shipping_label'];
			}
			$clean['vnc_shipping_default_fee'] = isset( $input['vnc_shipping_default_fee'] ) ? max( 0, absint( $input['vnc_shipping_default_fee'] ) ) : 30000;
			$clean['vnc_shipping_free_min']    = isset( $input['vnc_shipping_free_min'] ) ? max( 0, absint( $input['vnc_shipping_free_min'] ) ) : 500000;
			$clean['vnc_shipping_rules']       = isset( $input['vnc_shipping_rules'] ) && is_string( $input['vnc_shipping_rules'] )
				? sanitize_textarea_field( $input['vnc_shipping_rules'] )
				: (string) $defaults['vnc_shipping_rules'];
			$clean['vnc_paypal_rate']          = isset( $input['vnc_paypal_rate'] ) ? max( 1000, absint( $input['vnc_paypal_rate'] ) ) : 25400;
			$clean['vnc_ui_primary_color']     = sanitize_hex_color( (string) ( $input['vnc_ui_primary_color'] ?? '' ) ) ?: '#00779e';
			$clean['vnc_ui_accent_color']      = sanitize_hex_color( (string) ( $input['vnc_ui_accent_color'] ?? '' ) ) ?: '#d9381e';

			return $clean;
		}

		/**
		 * Lọc mảng theo whitelist an toàn.
		 *
		 * @param mixed              $value     Giá trị đầu vào.
		 * @param array<int, string> $whitelist Danh sách hợp lệ.
		 * @return array<int, string>
		 */
		private function sanitize_whitelist_array( mixed $value, array $whitelist ): array {
			if ( ! is_array( $value ) ) {
				return array();
			}
			$out = array();
			foreach ( $value as $item ) {
				if ( is_string( $item ) && in_array( $item, $whitelist, true ) ) {
					$out[] = $item;
				}
			}
			return array_values( array_unique( $out ) );
		}

		/**
		 * Lấy danh sách phân cấp toàn bộ danh mục sản phẩm WooCommerce (product_cat) kèm số lượng sản phẩm.
		 *
		 * @return array<int, array{term_id:int,name:string,count:int,depth:int}>
		 */
		private function get_hierarchical_product_categories(): array {
			if ( ! taxonomy_exists( 'product_cat' ) ) {
				return array();
			}

			$terms = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => false,
					'orderby'    => 'name',
					'order'      => 'ASC',
				)
			);

			if ( is_wp_error( $terms ) || ! is_array( $terms ) || empty( $terms ) ) {
				return array();
			}

			$by_parent = array();
			foreach ( $terms as $term ) {
				$by_parent[ (int) $term->parent ][] = $term;
			}

			$flat = array();
			$walk = static function ( int $parent_id, int $depth ) use ( &$walk, &$flat, $by_parent ): void {
				if ( empty( $by_parent[ $parent_id ] ) ) {
					return;
				}
				foreach ( $by_parent[ $parent_id ] as $t ) {
					$flat[] = array(
						'term_id' => (int) $t->term_id,
						'name'    => (string) $t->name,
						'count'   => (int) $t->count,
						'depth'   => $depth,
					);
					$walk( (int) $t->term_id, $depth + 1 );
				}
			};
			$walk( 0, 0 );

			if ( count( $flat ) < count( $terms ) ) {
				$seen = array_flip( array_column( $flat, 'term_id' ) );
				foreach ( $terms as $t ) {
					if ( ! isset( $seen[ (int) $t->term_id ] ) ) {
						$flat[] = array(
							'term_id' => (int) $t->term_id,
							'name'    => (string) $t->name,
							'count'   => (int) $t->count,
							'depth'   => 0,
						);
					}
				}
			}

			return $flat;
		}

		/**
		 * Render giao diện quản trị phân cấp theo từng Submenu dưới menu gốc SumStore Core.
		 */
		public function render_admin_page(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html( 'Bạn không có quyền truy cập trang cài đặt này.' ) );
			}

			$s            = $this->settings;
			$presets      = self::get_toc_presets();
			$vietqr_banks = self::get_vietqr_banks();
			$categories   = $this->get_hierarchical_product_categories();
			$admin_pages  = $this->get_admin_pages();
			$msg          = isset( $_GET['ssb_msg'] ) && is_string( $_GET['ssb_msg'] ) ? sanitize_key( wp_unslash( $_GET['ssb_msg'] ) ) : '';
			$current_page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::PARENT_MENU_SLUG;

			if ( ! isset( $admin_pages[ $current_page ] ) ) {
				$current_page = self::PARENT_MENU_SLUG;
			}

			// Tương thích ngược nếu có bookmark cũ dùng ?tab=...
			if ( self::PARENT_MENU_SLUG === $current_page && isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ) {
				$legacy_map = array(
					'tab-system'   => 'sumstore-core-system',
					'tab-toc'      => 'sumstore-core-toc',
					'tab-woo'      => 'sumstore-core-woo',
					'tab-thankyou' => 'sumstore-core-thankyou',
					'tab-code'     => 'sumstore-core-code',
					'tab-backup'   => 'sumstore-core-backup',
				);
				$legacy_tab = sanitize_key( wp_unslash( $_GET['tab'] ) );
				if ( isset( $legacy_map[ $legacy_tab ] ) ) {
					$current_page = $legacy_map[ $legacy_tab ];
				}
			}

			$current_meta    = $admin_pages[ $current_page ];
			$current_section = $current_meta['section'];

			$classic_types = is_array( $s['classic_editor_types'] ?? null ) ? $s['classic_editor_types'] : array();
			$dup_types     = is_array( $s['duplicator_types'] ?? null ) ? $s['duplicator_types'] : array();
			$toc_types     = is_array( $s['toc_post_types'] ?? null ) ? $s['toc_post_types'] : array();
			$toc_headings  = is_array( $s['toc_headings'] ?? null ) ? $s['toc_headings'] : array();
			$hidden_cats   = is_array( $s['hide_categories'] ?? null ) ? array_map( 'intval', $s['hide_categories'] ) : array();
			$gh_repo_norm  = $this->get_normalized_github_repo();
			$gh_cached_rel = '' !== $gh_repo_norm ? get_site_transient( 'sumstore_cb_gh_rel_' . md5( $gh_repo_norm ) ) : null;
			$gh_latest     = is_array( $gh_cached_rel ) ? $gh_cached_rel : null;
			$admin_email   = sanitize_email( (string) get_option( 'admin_email' ) );
			?>
			<div class="wrap ssb-admin-wrap">
				<style>
					.ssb-admin-wrap{max-width:1120px;margin:20px 20px 40px 0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Oxygen-Sans,Ubuntu,Cantarell,"Helvetica Neue",sans-serif;color:#1e293b}
					.ssb-admin-wrap *{box-sizing:border-box}
					.ssb-header{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:16px;background:linear-gradient(135deg,#0f172a 0%,#1e293b 100%);color:#fff;padding:22px 26px;border-radius:12px;margin-bottom:18px;box-shadow:0 4px 14px rgba(15,23,42,.12)}
					.ssb-brand{display:flex;align-items:center;gap:14px}
					.ssb-brand-icon{width:42px;height:42px;border-radius:10px;background:#00779e;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:18px;color:#fff;letter-spacing:-.5px;flex-shrink:0}
					.ssb-brand h1{margin:0;padding:0;font-size:20px;font-weight:700;color:#fff;line-height:1.25}
					.ssb-brand p{margin:3px 0 0;font-size:13px;color:#cbd5e1}
					.ssb-save-btn{background:#00779e;color:#fff;border:0;border-radius:8px;padding:11px 22px;font-size:14px;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:8px;transition:background .15s ease,transform .1s ease;box-shadow:0 2px 6px rgba(0,119,158,.3)}
					.ssb-save-btn:hover{background:#005f7f}
					.ssb-save-btn:active{transform:translateY(1px)}
					.ssb-notice{padding:13px 18px;border-radius:9px;margin-bottom:18px;font-size:13.5px;font-weight:500;display:flex;align-items:center;justify-content:space-between;border:1px solid transparent}
					.ssb-notice-success{background:#ecfdf5;border-color:#6ee7b7;color:#065f46}
					.ssb-notice-error{background:#fef2f2;border-color:#fca5a5;color:#991b1b}
					.ssb-subnav{display:flex;flex-wrap:wrap;gap:6px;background:#fff;padding:8px;border-radius:11px;border:1px solid #e2e8f0;margin-bottom:20px}
					.ssb-subnav a{text-decoration:none;padding:9px 14px;border-radius:8px;font-size:13px;font-weight:600;color:#475569;transition:all .15s ease;display:inline-flex;align-items:center;gap:6px}
					.ssb-subnav a:hover{background:#f1f5f9;color:#0f172a}
					.ssb-subnav a.is-active{background:#00779e;color:#fff;box-shadow:0 2px 6px rgba(0,119,158,.24)}
					.ssb-hub-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin-bottom:18px}
					.ssb-hub-card{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:18px 20px;display:flex;flex-direction:column;justify-content:space-between;gap:14px;box-shadow:0 1px 2px rgba(15,23,42,.03);transition:border-color .15s ease}
					.ssb-hub-card:hover{border-color:#94a3b8}
					.ssb-hub-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}
					.ssb-hub-head h3{margin:0;font-size:15px;font-weight:700;color:#0f172a}
					.ssb-hub-head p{margin:4px 0 0;font-size:12.5px;color:#64748b;line-height:1.45}
					.ssb-hub-toggles{display:flex;flex-direction:column;gap:8px;padding:10px 12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:9px}
					.ssb-hub-toggle-row{display:flex;align-items:center;justify-content:space-between;gap:10px;font-size:13px;color:#334155;font-weight:500}
					.ssb-hub-foot{display:flex;align-items:center;justify-content:space-between;padding-top:10px;border-top:1px solid #f1f5f9}
					.ssb-hub-link{text-decoration:none;font-size:13px;font-weight:600;color:#00779e;display:inline-flex;align-items:center;gap:4px}
					.ssb-hub-link:hover{color:#005f7f;text-decoration:underline}
					.ssb-ext-banner{background:#f8fafc;border:1px dashed #94a3b8;border-radius:12px;padding:16px 20px;margin-bottom:18px;font-size:13px;color:#334155;line-height:1.55}
					.ssb-card{background:#fff;border:1px solid #e2e8f0;border-radius:12px;margin-bottom:18px;overflow:hidden;box-shadow:0 1px 2px rgba(15,23,42,.03)}
					.ssb-card-head{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:16px 22px;background:#f8fafc;border-bottom:1px solid #e2e8f0}
					.ssb-card-head h2{margin:0;font-size:15.5px;font-weight:700;color:#0f172a}
					.ssb-card-head p{margin:3px 0 0;font-size:12.5px;color:#64748b}
					.ssb-card-body{padding:20px 22px}
					.ssb-row{display:grid;grid-template-columns:240px 1fr;gap:18px;align-items:start;padding:13px 0;border-bottom:1px solid #f1f5f9}
					.ssb-row:first-child{padding-top:0}
					.ssb-row:last-child{border-bottom:0;padding-bottom:0}
					.ssb-label{font-weight:600;font-size:13.5px;color:#1e293b;padding-top:4px}
					.ssb-desc{font-size:12.5px;color:#64748b;margin:5px 0 0;line-height:1.45}
					.ssb-switch{position:relative;display:inline-flex;align-items:center;gap:10px;cursor:pointer;user-select:none}
					.ssb-switch input{position:absolute;opacity:0;width:0;height:0}
					.ssb-slider{width:44px;height:24px;background:#cbd5e1;border-radius:24px;position:relative;transition:background .2s ease;flex-shrink:0}
					.ssb-slider::after{content:"";position:absolute;top:3px;left:3px;width:18px;height:18px;border-radius:50%;background:#fff;transition:transform .2s ease;box-shadow:0 1px 3px rgba(0,0,0,.2)}
					.ssb-switch input:checked + .ssb-slider{background:#00779e}
					.ssb-switch input:checked + .ssb-slider::after{transform:translateX(20px)}
					.ssb-switch-text{font-size:13.5px;font-weight:500;color:#334155}
					.ssb-check-group{display:flex;flex-wrap:wrap;gap:10px 18px}
					.ssb-check-item{display:inline-flex;align-items:center;gap:7px;font-size:13.5px;color:#334155;cursor:pointer}
					.ssb-input,.ssb-select,.ssb-textarea{width:100%;max-width:420px;padding:8px 11px;border:1px solid #cbd5e1;border-radius:7px;font-size:13.5px;color:#0f172a;background:#fff;transition:border-color .15s ease}
					.ssb-input:focus,.ssb-select:focus,.ssb-textarea:focus{outline:none;border-color:#00779e;box-shadow:0 0 0 2px rgba(0,119,158,.15)}
					.ssb-input-sm{max-width:130px}
					.ssb-code-area{width:100%;max-width:100%;min-height:150px;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;font-size:12.5px;line-height:1.55;background:#0f172a;color:#e2e8f0;border:1px solid #334155;border-radius:8px;padding:12px 14px;resize:vertical}
					.ssb-code-area:focus{outline:none;border-color:#38bdf8;box-shadow:0 0 0 2px rgba(56,189,248,.25)}
					.ssb-color-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(165px,1fr));gap:12px}
					.ssb-color-card{border:1px solid #e2e8f0;border-radius:8px;padding:10px;background:#f8fafc}
					.ssb-color-card label{display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:6px}
					.ssb-color-ctrl{display:flex;align-items:center;gap:8px}
					.ssb-color-ctrl input[type="color"]{width:36px;height:32px;padding:2px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;cursor:pointer}
					.ssb-color-hex{font-family:ui-monospace,monospace;font-size:12.5px;color:#334155;font-weight:600}
					.ssb-cat-box{max-height:260px;overflow-y:auto;border:1px solid #cbd5e1;border-radius:8px;padding:10px 14px;background:#f8fafc}
					.ssb-cat-item{display:flex;align-items:center;gap:8px;padding:5px 0;font-size:13.5px;border-bottom:1px dashed #e2e8f0}
					.ssb-cat-item:last-child{border-bottom:0}
					.ssb-cat-count{font-size:12px;color:#64748b;margin-left:auto}
					.ssb-toc-preview-wrap{margin-top:16px;padding:16px;background:#f1f5f9;border:1px dashed #cbd5e1;border-radius:10px}
					.ssb-toc-preview-label{font-size:11.5px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#64748b;margin-bottom:10px}
					.ssb-footer-bar{display:flex;align-items:center;justify-content:space-between;background:#fff;border:1px solid #e2e8f0;padding:14px 22px;border-radius:12px;margin-top:6px}
					.ssb-btn-secondary{background:#fff;color:#1e293b;border:1px solid #cbd5e1;border-radius:8px;padding:9px 16px;font-size:13.5px;font-weight:600;cursor:pointer;transition:all .15s ease}
					.ssb-btn-secondary:hover{background:#f8fafc;border-color:#94a3b8}
					.ssb-btn-danger{background:#dc2626;color:#fff;border:0;border-radius:8px;padding:9px 16px;font-size:13.5px;font-weight:600;cursor:pointer}
					.ssb-btn-danger:hover{background:#b91c1c}
					.ssb-backup-grid{display:grid;grid-template-columns:1fr 1fr;gap:18px}
					@media (max-width:860px){
						.ssb-row{grid-template-columns:1fr;gap:8px}
						.ssb-hub-grid{grid-template-columns:1fr}
						.ssb-backup-grid{grid-template-columns:1fr}
					}
				</style>

				<div class="ssb-header">
					<div class="ssb-brand">
						<div class="ssb-brand-icon">SC</div>
						<div>
							<h1>SumStore Core &mdash; <?php echo esc_html( $current_meta['menu_title'] ); ?> <span style="font-size:12px;font-weight:500;opacity:.75;">v<?php echo esc_html( self::VERSION ); ?></span></h1>
							<p><?php echo esc_html( $current_meta['subtitle'] ); ?></p>
						</div>
					</div>
					<?php if ( 'backup' !== $current_section ) : ?>
						<button type="button" class="ssb-save-btn" id="ssb-top-save-btn">Lưu thay đổi mục này</button>
					<?php endif; ?>
				</div>

				<?php if ( 'saved' === $msg ) : ?>
					<div class="ssb-notice ssb-notice-success">
						<span>Đã lưu cài đặt mục <strong><?php echo esc_html( $current_meta['menu_title'] ); ?></strong> thành công (các phân mục khác giữ nguyên an toàn)!</span>
					</div>
				<?php elseif ( 'test_email_sent' === $msg ) : ?>
					<div class="ssb-notice ssb-notice-success">
						<span>Đã gửi Email Cảm Ơn thử nghiệm thành công! Vui lòng kiểm tra Hộp thư đến (hoặc Spam) để xem mẫu email.</span>
					</div>
				<?php elseif ( 'test_email_failed' === $msg ) : ?>
					<div class="ssb-notice ssb-notice-error">
						<span>Không thể gửi Email thử nghiệm qua <code>wp_mail()</code>. Hãy kiểm tra lại cấu hình SMTP trên website của bạn.</span>
					</div>
				<?php elseif ( 'zns_token_ok' === $msg || 'zns_test_ok' === $msg ) : ?>
					<?php $zns_notice_text = (string) get_transient( 'sumstore_cb_zns_notice' ); ?>
					<div class="ssb-notice ssb-notice-success">
						<span><?php echo esc_html( '' !== $zns_notice_text ? $zns_notice_text : 'Thao tác Zalo ZNS thành công!' ); ?></span>
					</div>
				<?php elseif ( 'zns_token_err' === $msg || 'zns_test_err' === $msg ) : ?>
					<?php $zns_notice_text = (string) get_transient( 'sumstore_cb_zns_notice' ); ?>
					<div class="ssb-notice ssb-notice-error">
						<span><?php echo esc_html( '' !== $zns_notice_text ? $zns_notice_text : 'Zalo ZNS gặp lỗi kết nối. Vui lòng kiểm tra App ID, Secret Key, Refresh Token và Template ID.' ); ?></span>
					</div>
				<?php elseif ( 'gh_saved' === $msg ) : ?>
					<div class="ssb-notice ssb-notice-success">
						<span>Đã lưu cấu hình GitHub Auto-Updater và làm mới bộ đệm kiểm tra phiên bản!</span>
					</div>
				<?php elseif ( 'gh_checked_new' === $msg ) : ?>
					<div class="ssb-notice ssb-notice-success">
						<span>Phát hiện phiên bản mới trên GitHub! Bạn có thể vào <a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>" style="color:#065f46;font-weight:700;text-decoration:underline;">Plugin &rarr; Plugin đã cài đặt</a> để bấm Cập nhật 1-Click ngay.</span>
					</div>
				<?php elseif ( 'gh_checked_latest' === $msg ) : ?>
					<div class="ssb-notice ssb-notice-success">
						<span>Tuyệt vời! Bạn đang sử dụng phiên bản mới nhất (v<?php echo esc_html( self::VERSION ); ?>) trùng khớp với GitHub Release.</span>
					</div>
				<?php elseif ( 'gh_checked_no_repo' === $msg ) : ?>
					<div class="ssb-notice ssb-notice-error">
						<span>Bạn chưa nhập đúng tên Repository GitHub theo định dạng <code>username/ten-repo</code> trước khi kiểm tra cập nhật.</span>
					</div>
				<?php elseif ( 'gh_checked_error' === $msg ) : ?>
					<div class="ssb-notice ssb-notice-error">
						<span>Không thể kết nối tới GitHub Releases API. Hãy kiểm tra lại tên Repository, chắc chắn đã tạo ít nhất 1 bản <strong>Release</strong> (có tag dạng <code>v1.4.0</code>), hoặc bổ sung Token nếu repo ở chế độ Private.</span>
					</div>
				<?php elseif ( 'imported' === $msg ) : ?>
					<div class="ssb-notice ssb-notice-success">
						<span>Đã nhập và áp dụng cấu hình từ file JSON thành công!</span>
					</div>
				<?php elseif ( 'reset' === $msg ) : ?>
					<div class="ssb-notice ssb-notice-success">
						<span>Đã khôi phục toàn bộ cấu hình về mặc định an toàn.</span>
					</div>
				<?php elseif ( 'vnc_geo_ok' === $msg ) : ?>
					<?php $vnc_notice_text = (string) get_transient( 'sumstore_cb_vnc_notice' ); ?>
					<div class="ssb-notice ssb-notice-success">
						<span><?php echo esc_html( '' !== $vnc_notice_text ? $vnc_notice_text : 'Đã đồng bộ dữ liệu 2 cấp mới (34 Tỉnh/Thành phố & Phường/Xã) về file cache tĩnh siêu nhẹ!' ); ?></span>
					</div>
				<?php elseif ( 'vnc_geo_err' === $msg ) : ?>
					<?php $vnc_notice_text = (string) get_transient( 'sumstore_cb_vnc_notice' ); ?>
					<div class="ssb-notice ssb-notice-error">
						<span><?php echo esc_html( '' !== $vnc_notice_text ? $vnc_notice_text : 'Không thể đồng bộ từ máy chủ. Trình duyệt khách sẽ tự tải & lưu cache localStorage tại trang Thanh toán.' ); ?></span>
					</div>
				<?php elseif ( 'import_error' === $msg ) : ?>
					<div class="ssb-notice ssb-notice-error">
						<span>Dữ liệu JSON không hợp lệ hoặc bị lỗi cú pháp. Vui lòng kiểm tra lại file sao lưu.</span>
					</div>
				<?php endif; ?>

				<nav class="ssb-subnav" aria-label="Điều hướng phân mục SumStore Core">
					<?php foreach ( $admin_pages as $slug => $meta ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>" class="<?php echo $current_page === $slug ? 'is-active' : ''; ?>">
							<?php echo esc_html( $meta['menu_title'] ); ?>
						</a>
					<?php endforeach; ?>
					<?php if ( ! empty( $s['sw_enabled'] ) ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=ss-swatches-pro' ) ); ?>">Biến thể Swatches Pro</a>
					<?php endif; ?>
				</nav>

				<?php if ( 'backup' !== $current_section ) : ?>
				<!-- FORM LƯU CẤU HÌNH THEO TỪNG PHÂN MỤC (KHÔNG GHI ĐÈ PHÂN MỤC KHÁC) -->
				<form method="post" action="" id="ssb-main-form">
					<?php wp_nonce_field( 'sumstore_cb_save_settings', 'ssb_nonce' ); ?>
					<input type="hidden" name="ssb_action" value="save_settings">
					<input type="hidden" name="ssb_section" value="<?php echo esc_attr( $current_section ); ?>">
					<input type="hidden" name="ssb_return_page" value="<?php echo esc_attr( $current_page ); ?>">

					<?php if ( 'overview' === $current_section ) : ?>
					<!-- ==================== TỔNG QUAN (MODULE HUB) ==================== -->
					<div class="ssb-hub-grid">
						<div class="ssb-hub-card">
							<div class="ssb-hub-head">
								<div>
									<h3>1. Hệ thống &amp; Hiệu năng</h3>
									<p>Tắt Gutenberg chuẩn Flatsome UX Builder, tối ưu Cart Fragments và Nhân đôi bài viết 1-Click.</p>
								</div>
							</div>
							<div class="ssb-hub-toggles">
								<div class="ssb-hub-toggle-row">
									<span>Trình soạn thảo cổ điển (Classic Editor)</span>
									<label class="ssb-switch"><input type="checkbox" name="ssb[classic_editor_enabled]" value="1" <?php checked( ! empty( $s['classic_editor_enabled'] ) ); ?>><span class="ssb-slider"></span></label>
								</div>
								<div class="ssb-hub-toggle-row">
									<span>Tối ưu Giỏ hàng thông minh (Smart Cart Fragments)</span>
									<label class="ssb-switch"><input type="checkbox" name="ssb[smart_cart_fragments]" value="1" <?php checked( ! empty( $s['smart_cart_fragments'] ) ); ?>><span class="ssb-slider"></span></label>
								</div>
								<div class="ssb-hub-toggle-row">
									<span>Nhân đôi Bài viết / Trang / UX Blocks</span>
									<label class="ssb-switch"><input type="checkbox" name="ssb[duplicator_enabled]" value="1" <?php checked( ! empty( $s['duplicator_enabled'] ) ); ?>><span class="ssb-slider"></span></label>
								</div>
							</div>
							<div class="ssb-hub-foot">
								<span style="font-size:12px;color:#64748b;">Submenu: <code>sumstore-core-system</code></span>
								<a class="ssb-hub-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sumstore-core-system' ) ); ?>">Cấu hình chi tiết &rarr;</a>
							</div>
						</div>

						<div class="ssb-hub-card">
							<div class="ssb-hub-head">
								<div>
									<h3>2. Mục lục Bài viết Pro</h3>
									<p>Chèn mục lục tự động siêu nhẹ, 5 preset màu sắc và tương thích ngược hoàn toàn Easy TOC.</p>
								</div>
							</div>
							<div class="ssb-hub-toggles">
								<div class="ssb-hub-toggle-row">
									<span>Kích hoạt Mục lục tự động &amp; Shortcode</span>
									<label class="ssb-switch"><input type="checkbox" name="ssb[toc_enabled]" value="1" <?php checked( ! empty( $s['toc_enabled'] ) ); ?>><span class="ssb-slider"></span></label>
								</div>
							</div>
							<div class="ssb-hub-foot">
								<span style="font-size:12px;color:#64748b;">Shortcode: <code>[sumstore_toc]</code> / <code>[ez-toc]</code></span>
								<a class="ssb-hub-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sumstore-core-toc' ) ); ?>">Cấu hình chi tiết &rarr;</a>
							</div>
						</div>

						<div class="ssb-hub-card">
							<div class="ssb-hub-head">
								<div>
									<h3>3. Tìm kiếm SKU &amp; Ẩn danh mục</h3>
									<p>Tìm theo mã SKU cha/biến thể trên Flatsome Live Search và ẩn danh mục/ID sản phẩm chọn lọc.</p>
								</div>
							</div>
							<div class="ssb-hub-toggles">
								<div class="ssb-hub-toggle-row">
									<span>Tìm kiếm sản phẩm mở rộng theo SKU</span>
									<label class="ssb-switch"><input type="checkbox" name="ssb[search_enabled]" value="1" <?php checked( ! empty( $s['search_enabled'] ) ); ?>><span class="ssb-slider"></span></label>
								</div>
								<div class="ssb-hub-toggle-row">
									<span>Ẩn danh mục &amp; ID sản phẩm khỏi Shop</span>
									<label class="ssb-switch"><input type="checkbox" name="ssb[hide_enabled]" value="1" <?php checked( ! empty( $s['hide_enabled'] ) ); ?>><span class="ssb-slider"></span></label>
								</div>
							</div>
							<div class="ssb-hub-foot">
								<span style="font-size:12px;color:#64748b;">Submenu: <code>sumstore-core-woo</code></span>
								<a class="ssb-hub-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sumstore-core-woo' ) ); ?>">Cấu hình chi tiết &rarr;</a>
							</div>
						</div>

						<div class="ssb-hub-card">
							<div class="ssb-hub-head">
								<div>
									<h3>4. Biến thể Swatches Pro (Nguyên bản v3.4)</h3>
									<p>Chạy giữ nguyên 100% mã nguồn SumStore Light Swatches Pro v3.4 (ảnh mẫu, màu kép, WebP &amp; cấu hình 5 Tab cũ).</p>
								</div>
							</div>
							<div class="ssb-hub-toggles">
								<div class="ssb-hub-toggle-row">
									<span>Kích hoạt Biến thể Swatches Pro</span>
									<label class="ssb-switch"><input type="checkbox" name="ssb[sw_enabled]" value="1" <?php checked( ! empty( $s['sw_enabled'] ) ); ?>><span class="ssb-slider"></span></label>
								</div>
							</div>
							<div class="ssb-hub-foot">
								<span style="font-size:12px;color:#64748b;">Submenu: <code>ss-swatches-pro</code></span>
								<a class="ssb-hub-link" href="<?php echo esc_url( admin_url( 'admin.php?page=ss-swatches-pro' ) ); ?>">Mở cài đặt Swatches Pro &rarr;</a>
							</div>
						</div>

						<div class="ssb-hub-card">
							<div class="ssb-hub-head">
								<div>
									<h3>5. Thanh toán Việt Nam 2 Cấp Siêu Nhẹ (Pro)</h3>
									<p>34 Tỉnh/TP &amp; Phường/Xã (mô hình 2 cấp mới) cache tĩnh 0KB ngoài trang Thanh toán, sửa số lượng/xóa SP tại chỗ, Decor Pro &amp; Phí ship theo khu vực.</p>
								</div>
							</div>
							<div class="ssb-hub-toggles">
								<div class="ssb-hub-toggle-row">
									<span>Kích hoạt Thanh toán Việt Nam Siêu Nhẹ</span>
									<label class="ssb-switch"><input type="checkbox" name="ssb[vnc_enabled]" value="1" <?php checked( ! empty( $s['vnc_enabled'] ) ); ?>><span class="ssb-slider"></span></label>
								</div>
							</div>
							<div class="ssb-hub-foot">
								<span style="font-size:12px;color:#64748b;">Submenu: <code>sumstore-core-vncheckout</code></span>
								<a class="ssb-hub-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sumstore-core-vncheckout' ) ); ?>">Cấu hình chi tiết &rarr;</a>
							</div>
						</div>

						<div class="ssb-hub-card">
							<div class="ssb-hub-head">
								<div>
									<h3>6. Trang Cảm Ơn, Email &amp; Zalo ZNS</h3>
									<p>Trang hoàn tất đơn hàng + VietQR tự động, Email Cảm Ơn HTML và tự động nhắn Zalo OA ZNS.</p>
								</div>
							</div>
							<div class="ssb-hub-toggles">
								<div class="ssb-hub-toggle-row">
									<span>Trang Cảm Ơn Pro + Mã VietQR</span>
									<label class="ssb-switch"><input type="checkbox" name="ssb[ty_enabled]" value="1" <?php checked( ! empty( $s['ty_enabled'] ) ); ?>><span class="ssb-slider"></span></label>
								</div>
								<div class="ssb-hub-toggle-row">
									<span>Email Cảm Ơn HTML đồng bộ thương hiệu</span>
									<label class="ssb-switch"><input type="checkbox" name="ssb[ty_email_enabled]" value="1" <?php checked( ! empty( $s['ty_email_enabled'] ) ); ?>><span class="ssb-slider"></span></label>
								</div>
								<div class="ssb-hub-toggle-row">
									<span>Zalo OA ZNS tự động (OAuth v4)</span>
									<label class="ssb-switch"><input type="checkbox" name="ssb[zns_enabled]" value="1" <?php checked( ! empty( $s['zns_enabled'] ) ); ?>><span class="ssb-slider"></span></label>
								</div>
							</div>
							<div class="ssb-hub-foot">
								<span style="font-size:12px;color:#64748b;">Submenu: <code>sumstore-core-thankyou</code></span>
								<a class="ssb-hub-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sumstore-core-thankyou' ) ); ?>">Cấu hình chi tiết &rarr;</a>
							</div>
						</div>

						<div class="ssb-hub-card">
							<div class="ssb-hub-head">
								<div>
									<h3>7. Chèn mã Tracking (Head / Body / Footer)</h3>
									<p>Quản lý mã GA4, Meta Pixel, GTM và nút nổi theo 3 vị trí hook chuẩn WordPress.</p>
								</div>
							</div>
							<div class="ssb-hub-toggles">
								<div class="ssb-hub-toggle-row">
									<span>Vùng <code>&lt;head&gt;</code> (GA4 / Meta Pixel)</span>
									<label class="ssb-switch"><input type="checkbox" name="ssb[code_head_enabled]" value="1" <?php checked( ! empty( $s['code_head_enabled'] ) ); ?>><span class="ssb-slider"></span></label>
								</div>
								<div class="ssb-hub-toggle-row">
									<span>Vùng sau <code>&lt;body&gt;</code> (GTM noscript)</span>
									<label class="ssb-switch"><input type="checkbox" name="ssb[code_body_enabled]" value="1" <?php checked( ! empty( $s['code_body_enabled'] ) ); ?>><span class="ssb-slider"></span></label>
								</div>
								<div class="ssb-hub-toggle-row">
									<span>Vùng trước <code>&lt;/body&gt;</code> (Chat / Footer)</span>
									<label class="ssb-switch"><input type="checkbox" name="ssb[code_footer_enabled]" value="1" <?php checked( ! empty( $s['code_footer_enabled'] ) ); ?>><span class="ssb-slider"></span></label>
								</div>
							</div>
							<div class="ssb-hub-foot">
								<span style="font-size:12px;color:#64748b;">Submenu: <code>sumstore-core-code</code></span>
								<a class="ssb-hub-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sumstore-core-code' ) ); ?>">Cấu hình chi tiết &rarr;</a>
							</div>
						</div>

						<div class="ssb-hub-card">
							<div class="ssb-hub-head">
								<div>
									<h3>8. GitHub Auto-Updater &amp; Sao lưu JSON</h3>
									<p>Cập nhật 1-Click từ GitHub Releases và xuất/nhập toàn bộ cấu hình plugin an toàn.</p>
								</div>
							</div>
							<div class="ssb-hub-toggles">
								<div class="ssb-hub-toggle-row">
									<span>Tự động kiểm tra GitHub Releases</span>
									<label class="ssb-switch"><input type="checkbox" name="ssb[gh_updater_enabled]" value="1" <?php checked( ! empty( $s['gh_updater_enabled'] ) ); ?>><span class="ssb-slider"></span></label>
								</div>
							</div>
							<div class="ssb-hub-foot">
								<span style="font-size:12px;color:#64748b;">Repo: <code><?php echo '' !== $gh_repo_norm ? esc_html( $gh_repo_norm ) : 'Chưa kết nối'; ?></code></span>
								<a class="ssb-hub-link" href="<?php echo esc_url( admin_url( 'admin.php?page=sumstore-core-backup' ) ); ?>">Mở trang Cập nhật &rarr;</a>
							</div>
						</div>
					</div>

					<div class="ssb-ext-banner">
						<strong>Kiến trúc mở rộng (Add-on Ready):</strong> Khi muốn tách hoặc thêm plugin phụ mới cho SumStore sau này, chỉ cần móc vào action <code>sumstore_core_register_submenus</code> với menu cha <code>sumstore-core-booster</code> &mdash; plugin phụ sẽ tự động xuất hiện gọn gàng trong danh sách menu con của <strong>SumStore Core</strong> giống hệ sinh thái WPClever.
					</div>

					<?php elseif ( 'system' === $current_section ) : ?>
					<!-- ==================== MỤC 1: HỆ THỐNG & HIỆU NĂNG ==================== -->
					<div>

						<!-- 1.1 Classic Editor Mode -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>1. Trình soạn thảo cổ điển (Classic Editor Mode)</h2>
									<p>Tắt Gutenberg theo từng loại nội dung, bảo toàn 100% Flatsome UX Builder và tối ưu tốc độ tải CSS.</p>
								</div>
								<label class="ssb-switch">
									<input type="checkbox" name="ssb[classic_editor_enabled]" value="1" <?php checked( ! empty( $s['classic_editor_enabled'] ) ); ?>>
									<span class="ssb-slider"></span>
								</label>
							</div>
							<div class="ssb-card-body">
								<div class="ssb-row">
									<div class="ssb-label">Post Types tắt Gutenberg</div>
									<div>
										<div class="ssb-check-group">
											<?php
											$editor_type_labels = array(
												'post'    => 'Bài viết (post)',
												'page'    => 'Trang (page)',
												'product' => 'Sản phẩm (product)',
												'blocks'  => 'Flatsome UX Blocks (blocks)',
											);
											foreach ( $editor_type_labels as $pt_key => $pt_label ) :
												?>
												<label class="ssb-check-item">
													<input type="checkbox" name="ssb[classic_editor_types][]" value="<?php echo esc_attr( $pt_key ); ?>" <?php checked( in_array( $pt_key, $classic_types, true ) ); ?>>
													<span><?php echo esc_html( $pt_label ); ?></span>
												</label>
											<?php endforeach; ?>
										</div>
										<p class="ssb-desc">Flatsome UX Builder vẫn hoạt động đầy đủ 100% trên cả Trang, Bài viết, Sản phẩm và UX Blocks.</p>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Giao diện Widget cổ điển</div>
									<div>
										<label class="ssb-switch">
											<input type="checkbox" name="ssb[disable_block_widgets]" value="1" <?php checked( ! empty( $s['disable_block_widgets'] ) ); ?>>
											<span class="ssb-slider"></span>
											<span class="ssb-switch-text">Tắt Block Widgets (trả về giao diện Widget cổ điển quen thuộc)</span>
										</label>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Gỡ CSS thừa của Gutenberg</div>
									<div>
										<label class="ssb-switch">
											<input type="checkbox" name="ssb[remove_gutenberg_css]" value="1" <?php checked( ! empty( $s['remove_gutenberg_css'] ) ); ?>>
											<span class="ssb-slider"></span>
											<span class="ssb-switch-text">Gỡ bỏ <code>wp-block-library</code>, <code>classic-theme-styles</code> và <code>global-styles</code> ngoài frontend</span>
										</label>
										<p class="ssb-desc">Giảm kích thước CSS tải ban đầu, cải thiện điểm PageSpeed Insights / Core Web Vitals.</p>
									</div>
								</div>
							</div>
						</div>

						<!-- 1.2 Smart Cart Fragments -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>2. Tối ưu Giỏ hàng thông minh (Smart Cart Fragments)</h2>
									<p>Loại bỏ request AJAX <code>wc-ajax=get_refreshed_fragments</code> gây chậm khi khách chưa thêm hàng vào giỏ.</p>
								</div>
								<label class="ssb-switch">
									<input type="checkbox" name="ssb[smart_cart_fragments]" value="1" <?php checked( ! empty( $s['smart_cart_fragments'] ) ); ?>>
									<span class="ssb-slider"></span>
								</label>
							</div>
							<div class="ssb-card-body">
								<p class="ssb-desc" style="margin-top:0;">Khi bật: Script <code>wc-cart-fragments</code> tự động được gỡ bỏ trên toàn bộ website nếu giỏ hàng đang trống (trừ trang Giỏ hàng, Thanh toán, Tài khoản) và tự động kích hoạt lại ngay khi khách thêm ít nhất 1 sản phẩm vào giỏ. Tương thích hoàn toàn LiteSpeed Cache.</p>
							</div>
						</div>

						<!-- 1.3 Post & Page Duplicator -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>3. Nhân đôi Bài viết / Trang 1-Click (Duplicator)</h2>
									<p>Sao chép trọn vẹn nội dung (gồm shortcode <code>[ux_html]</code> / UX Builder), ảnh đại diện, danh mục/thẻ và toàn bộ post meta.</p>
								</div>
								<label class="ssb-switch">
									<input type="checkbox" name="ssb[duplicator_enabled]" value="1" <?php checked( ! empty( $s['duplicator_enabled'] ) ); ?>>
									<span class="ssb-slider"></span>
								</label>
							</div>
							<div class="ssb-card-body">
								<div class="ssb-row">
									<div class="ssb-label">Hiển thị nút "Nhân đôi" tại</div>
									<div>
										<div class="ssb-check-group">
											<?php
											$dup_type_labels = array(
												'post'    => 'Bài viết (post)',
												'page'    => 'Trang (page)',
												'blocks'  => 'Flatsome UX Blocks (blocks)',
												'product' => 'Sản phẩm (product — WooCommerce đã có sẵn)',
											);
											foreach ( $dup_type_labels as $dk => $dl ) :
												?>
												<label class="ssb-check-item">
													<input type="checkbox" name="ssb[duplicator_types][]" value="<?php echo esc_attr( $dk ); ?>" <?php checked( in_array( $dk, $dup_types, true ) ); ?>>
													<span><?php echo esc_html( $dl ); ?></span>
												</label>
											<?php endforeach; ?>
										</div>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Hậu tố tiêu đề bản sao</div>
									<div>
										<input type="text" class="ssb-input" name="ssb[duplicator_suffix]" value="<?php echo esc_attr( (string) ( $s['duplicator_suffix'] ?? ' (Bản sao)' ) ); ?>">
										<p class="ssb-desc">Ví dụ: <code> (Bản sao)</code> sẽ nối vào cuối tiêu đề bài mới tạo.</p>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Trạng thái sau khi nhân đôi</div>
									<div>
										<select class="ssb-select ssb-input-sm" style="max-width:260px;" name="ssb[duplicator_status]">
											<option value="draft" <?php selected( (string) ( $s['duplicator_status'] ?? 'draft' ), 'draft' ); ?>>Bản nháp (Draft)</option>
											<option value="pending" <?php selected( (string) ( $s['duplicator_status'] ?? 'draft' ), 'pending' ); ?>>Chờ duyệt (Pending)</option>
										</select>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Hành động sau khi bấm</div>
									<div>
										<select class="ssb-select" style="max-width:340px;" name="ssb[duplicator_redirect]">
											<option value="edit" <?php selected( (string) ( $s['duplicator_redirect'] ?? 'edit' ), 'edit' ); ?>>Mở thẳng màn hình chỉnh sửa bản sao</option>
											<option value="list" <?php selected( (string) ( $s['duplicator_redirect'] ?? 'edit' ), 'list' ); ?>>Quay lại danh sách bài viết</option>
										</select>
									</div>
								</div>
							</div>
						</div>

					</div>

					<?php elseif ( 'toc' === $current_section ) : ?>
					<!-- ==================== MỤC 2: MỤC LỤC BÀI VIẾT PRO ==================== -->
					<div>

						<!-- 2.1 Điều kiện hiển thị & Quét thẻ Heading -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>1. Điều kiện hiển thị &amp; Quét thẻ Heading</h2>
									<p>Hỗ trợ song song shortcode <code>[sumstore_toc]</code> và tương thích ngược <code>[ez-toc]</code> + meta <code>_ez-toc-disabled</code> cũ.</p>
								</div>
								<label class="ssb-switch">
									<input type="checkbox" name="ssb[toc_enabled]" value="1" <?php checked( ! empty( $s['toc_enabled'] ) ); ?>>
									<span class="ssb-slider"></span>
								</label>
							</div>
							<div class="ssb-card-body">
								<div class="ssb-row">
									<div class="ssb-label">Tự động chèn cho Post Types</div>
									<div>
										<div class="ssb-check-group">
											<?php
											$toc_pt_labels = array(
												'post'    => 'Bài viết (post)',
												'page'    => 'Trang (page)',
												'product' => 'Sản phẩm (product)',
											);
											foreach ( $toc_pt_labels as $tk => $tl ) :
												?>
												<label class="ssb-check-item">
													<input type="checkbox" name="ssb[toc_post_types][]" value="<?php echo esc_attr( $tk ); ?>" <?php checked( in_array( $tk, $toc_types, true ) ); ?>>
													<span><?php echo esc_html( $tl ); ?></span>
												</label>
											<?php endforeach; ?>
										</div>
										<p class="ssb-desc">Shortcode chèn thủ công <code>[sumstore_toc]</code> hoặc <code>[ez-toc]</code> luôn hoạt động ở bất kỳ bài nào.</p>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Vị trí tự động chèn</div>
									<div>
										<select class="ssb-select" name="ssb[toc_position]">
											<option value="before_first_heading" <?php selected( (string) ( $s['toc_position'] ?? 'before_first_heading' ), 'before_first_heading' ); ?>>Trước thẻ Heading đầu tiên (Khuyên dùng)</option>
											<option value="after_first_heading" <?php selected( (string) ( $s['toc_position'] ?? '' ), 'after_first_heading' ); ?>>Sau thẻ Heading đầu tiên</option>
											<option value="after_first_paragraph" <?php selected( (string) ( $s['toc_position'] ?? '' ), 'after_first_paragraph' ); ?>>Sau đoạn văn &lt;p&gt; đầu tiên</option>
											<option value="top" <?php selected( (string) ( $s['toc_position'] ?? '' ), 'top' ); ?>>Đầu bài viết</option>
											<option value="shortcode_only" <?php selected( (string) ( $s['toc_position'] ?? '' ), 'shortcode_only' ); ?>>Chỉ hiện khi chèn Shortcode</option>
										</select>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Số Heading tối thiểu</div>
									<div>
										<input type="number" class="ssb-input ssb-input-sm" min="1" max="10" name="ssb[toc_min_headings]" value="<?php echo esc_attr( (string) ( $s['toc_min_headings'] ?? 3 ) ); ?>">
										<p class="ssb-desc">Nhập từ 1 đến 10 (mặc định: 3). Bài viết có ít hơn số thẻ H này sẽ không tự hiện mục lục.</p>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Cấp thẻ Heading cần lấy</div>
									<div>
										<div class="ssb-check-group">
											<?php foreach ( array( 'h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4', 'h5' => 'H5' ) as $hk => $hl ) : ?>
												<label class="ssb-check-item">
													<input type="checkbox" name="ssb[toc_headings][]" value="<?php echo esc_attr( $hk ); ?>" <?php checked( in_array( $hk, $toc_headings, true ) ); ?>>
													<span><strong><?php echo esc_html( $hl ); ?></strong></span>
												</label>
											<?php endforeach; ?>
										</div>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Loại trừ Heading theo từ khóa</div>
									<div>
										<input type="text" class="ssb-input" style="max-width:560px;" name="ssb[toc_exclude_keywords]" value="<?php echo esc_attr( (string) ( $s['toc_exclude_keywords'] ?? '' ) ); ?>" placeholder="*Xem thêm*, *Bài viết liên quan*">
										<p class="ssb-desc">Cách nhau bằng dấu phẩy <code>,</code> và hỗ trợ ký tự đại diện <code>*</code> (ví dụ: <code>*Xem thêm*, *Sản phẩm tương tự*</code>).</p>
									</div>
								</div>
							</div>
						</div>

						<!-- 2.2 Giao diện, Đóng/Mở & Cuộn mượt -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>2. Tùy chỉnh Giao diện, Đóng/Mở &amp; Cuộn mượt (UX Customizer)</h2>
									<p>Tối ưu trải nghiệm đọc trên máy tính &amp; điện thoại, bù trừ chính xác Sticky Header của Flatsome.</p>
								</div>
							</div>
							<div class="ssb-card-body">
								<div class="ssb-row">
									<div class="ssb-label">Tiêu đề &amp; Icon danh sách</div>
									<div>
										<div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
											<input type="text" class="ssb-input" id="ssb-toc-title-input" style="max-width:300px;" name="ssb[toc_title]" value="<?php echo esc_attr( (string) ( $s['toc_title'] ?? 'Nội dung chính' ) ); ?>">
											<label class="ssb-check-item">
												<input type="checkbox" id="ssb-toc-icon-input" name="ssb[toc_show_icon]" value="1" <?php checked( ! empty( $s['toc_show_icon'] ) ); ?>>
												<span>Hiện icon danh sách SVG đầu tiêu đề</span>
											</label>
										</div>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Chế độ Đóng/Mở (Toggle)</div>
									<div>
										<label class="ssb-switch" style="margin-bottom:12px;">
											<input type="checkbox" id="ssb-toc-toggle-input" name="ssb[toc_toggle_enabled]" value="1" <?php checked( ! empty( $s['toc_toggle_enabled'] ) ); ?>>
											<span class="ssb-slider"></span>
											<span class="ssb-switch-text">Hiển thị nút thu gọn <code>[Ẩn / Hiện]</code></span>
										</label>
										<div style="display:flex;gap:16px;flex-wrap:wrap;margin-top:8px;">
											<div>
												<div style="font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Mặc định trên Máy tính</div>
												<select class="ssb-select" style="width:200px;" name="ssb[toc_default_desktop]">
													<option value="expanded" <?php selected( (string) ( $s['toc_default_desktop'] ?? 'expanded' ), 'expanded' ); ?>>Mở sẵn</option>
													<option value="collapsed" <?php selected( (string) ( $s['toc_default_desktop'] ?? 'expanded' ), 'collapsed' ); ?>>Thu gọn</option>
												</select>
											</div>
											<div>
												<div style="font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Mặc định trên Điện thoại (&lt; 768px)</div>
												<select class="ssb-select" style="width:200px;" name="ssb[toc_default_mobile]">
													<option value="expanded" <?php selected( (string) ( $s['toc_default_mobile'] ?? 'collapsed' ), 'expanded' ); ?>>Mở sẵn</option>
													<option value="collapsed" <?php selected( (string) ( $s['toc_default_mobile'] ?? 'collapsed' ), 'collapsed' ); ?>>Thu gọn (Khuyên dùng)</option>
												</select>
											</div>
										</div>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Kiểu đánh số</div>
									<div>
										<select class="ssb-select" id="ssb-toc-numbering-input" name="ssb[toc_numbering]">
											<option value="hierarchical" <?php selected( (string) ( $s['toc_numbering'] ?? 'hierarchical' ), 'hierarchical' ); ?>>Số phân cấp (1. / 1.1. / 1.2.)</option>
											<option value="decimal" <?php selected( (string) ( $s['toc_numbering'] ?? '' ), 'decimal' ); ?>>Số thứ tự liên tiếp (1., 2., 3.)</option>
											<option value="disc" <?php selected( (string) ( $s['toc_numbering'] ?? '' ), 'disc' ); ?>>Dấu chấm tròn</option>
											<option value="none" <?php selected( (string) ( $s['toc_numbering'] ?? '' ), 'none' ); ?>>Không đánh số</option>
										</select>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Chiều rộng, Bo góc &amp; Cỡ chữ</div>
									<div>
										<div style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;">
											<div>
												<div style="font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Chiều rộng khung</div>
												<select class="ssb-select" id="ssb-toc-width-mode" style="width:210px;" name="ssb[toc_width_mode]">
													<option value="full" <?php selected( (string) ( $s['toc_width_mode'] ?? 'full' ), 'full' ); ?>>100% khung bài viết</option>
													<option value="auto" <?php selected( (string) ( $s['toc_width_mode'] ?? 'full' ), 'auto' ); ?>>Tự động vừa chữ (Auto)</option>
													<option value="custom" <?php selected( (string) ( $s['toc_width_mode'] ?? 'full' ), 'custom' ); ?>>Nhập tùy ý (px / %)</option>
												</select>
											</div>
											<div id="ssb-toc-width-custom-wrap" style="<?php echo 'custom' === ( $s['toc_width_mode'] ?? 'full' ) ? '' : 'display:none;'; ?>">
												<div style="font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Giá trị rộng</div>
												<input type="text" class="ssb-input ssb-input-sm" name="ssb[toc_width_custom]" value="<?php echo esc_attr( (string) ( $s['toc_width_custom'] ?? '420px' ) ); ?>" placeholder="420px hoặc 80%">
											</div>
											<div>
												<div style="font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Bo góc (px)</div>
												<input type="number" class="ssb-input ssb-input-sm" id="ssb-toc-radius-input" style="width:95px;" min="0" max="40" name="ssb[toc_border_radius]" value="<?php echo esc_attr( (string) ( $s['toc_border_radius'] ?? 8 ) ); ?>">
											</div>
											<div>
												<div style="font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Cỡ chữ (px / %)</div>
												<input type="text" class="ssb-input ssb-input-sm" id="ssb-toc-size-input" style="width:110px;" name="ssb[toc_font_size]" value="<?php echo esc_attr( (string) ( $s['toc_font_size'] ?? '15px' ) ); ?>" placeholder="15px hoặc 95%">
											</div>
										</div>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Preset &amp; Bảng màu giao diện</div>
									<div>
										<div style="margin-bottom:12px;">
											<select class="ssb-select" id="ssb-toc-preset-select" name="ssb[toc_theme_preset]">
												<?php foreach ( $presets as $p_key => $p_data ) : ?>
													<option value="<?php echo esc_attr( $p_key ); ?>" <?php selected( (string) ( $s['toc_theme_preset'] ?? 'subtle_gray' ), $p_key ); ?>><?php echo esc_html( $p_data['label'] ); ?></option>
												<?php endforeach; ?>
											</select>
										</div>

										<div class="ssb-color-grid">
											<?php
											$color_inputs = array(
												'toc_color_bg'     => array( 'label' => 'Màu nền khung', 'key' => 'bg' ),
												'toc_color_border' => array( 'label' => 'Màu viền', 'key' => 'border' ),
												'toc_color_title'  => array( 'label' => 'Màu tiêu đề', 'key' => 'title' ),
												'toc_color_link'   => array( 'label' => 'Màu chữ link', 'key' => 'link' ),
												'toc_color_hover'  => array( 'label' => 'Màu link khi rê chuột', 'key' => 'hover' ),
											);
											foreach ( $color_inputs as $field_name => $meta ) :
												$val = (string) ( $s[ $field_name ] ?? '#ffffff' );
												?>
												<div class="ssb-color-card">
													<label for="ssb-color-<?php echo esc_attr( $meta['key'] ); ?>"><?php echo esc_html( $meta['label'] ); ?></label>
													<div class="ssb-color-ctrl">
														<input type="color" id="ssb-color-<?php echo esc_attr( $meta['key'] ); ?>" class="ssb-toc-color-picker" data-color-role="<?php echo esc_attr( $meta['key'] ); ?>" name="ssb[<?php echo esc_attr( $field_name ); ?>]" value="<?php echo esc_attr( $val ); ?>">
														<span class="ssb-color-hex"><?php echo esc_html( strtoupper( $val ) ); ?></span>
													</div>
												</div>
											<?php endforeach; ?>
										</div>

										<!-- Khung xem trước trực tiếp -->
										<div class="ssb-toc-preview-wrap">
											<div class="ssb-toc-preview-label">Xem trước trực tiếp giao diện Mục lục</div>
											<div id="ssb-toc-live-preview" style="padding:14px 18px;border:1px solid #cbd5e1;border-radius:8px;background:#f8fafc;line-height:1.55;">
												<div style="display:flex;align-items:center;justify-content:space-between;gap:10px;">
													<div id="ssb-prev-title-wrap" style="display:inline-flex;align-items:center;gap:8px;font-weight:700;font-size:1.06em;">
														<svg id="ssb-prev-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line></svg>
														<span id="ssb-prev-title-text"><?php echo esc_html( (string) ( $s['toc_title'] ?? 'Nội dung chính' ) ); ?></span>
													</div>
													<span id="ssb-prev-toggle" style="font-size:.88em;font-weight:600;">[Ẩn]</span>
												</div>
												<div id="ssb-prev-body" style="margin-top:10px;padding-top:10px;border-top:1px solid #cbd5e1;">
													<ul style="margin:0;padding:0;list-style:none;">
														<li style="margin:0 0 5px;"><a href="#preview" class="ssb-prev-link" onclick="return false;" style="text-decoration:none;"><span class="ssb-prev-n1">1. </span>Tổng quan tính năng nổi bật</a>
															<ul style="margin:4px 0 0;padding-left:18px;list-style:none;">
																<li style="margin:0 0 4px;"><a href="#preview" class="ssb-prev-link" onclick="return false;" style="text-decoration:none;"><span class="ssb-prev-n2">1.1. </span>Thiết kế chuẩn Flatsome &amp; tốc độ cao</a></li>
															</ul>
														</li>
														<li style="margin:0;"><a href="#preview" class="ssb-prev-link" onclick="return false;" style="text-decoration:none;"><span class="ssb-prev-n3">2. </span>Hướng dẫn sử dụng chi tiết</a></li>
													</ul>
												</div>
											</div>
										</div>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Bù trừ Sticky Header (px)</div>
									<div>
										<input type="number" class="ssb-input ssb-input-sm" min="0" max="400" name="ssb[toc_scroll_offset]" value="<?php echo esc_attr( (string) ( $s['toc_scroll_offset'] ?? 90 ) ); ?>">
										<p class="ssb-desc">Khoảng cách bù trừ khi cuộn mượt (mặc định <code>90px</code>) để thanh Menu dính của Flatsome không che mất tiêu đề bài viết.</p>
									</div>
								</div>
							</div>
						</div>

					</div>

					<?php elseif ( 'woo' === $current_section ) : ?>
					<!-- ==================== MỤC 3: TÌM KIẾM SKU & ẨN DANH MỤC WOOCOMMERCE ==================== -->
					<div>

						<!-- 3.1 Tìm kiếm Mở rộng & SKU -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>1. Tìm kiếm Sản phẩm Mở rộng &amp; Mã SKU (Smart Search)</h2>
									<p>Hoạt động đồng bộ trên trang kết quả tìm kiếm chuẩn và khung AJAX Live Search của Flatsome.</p>
								</div>
								<label class="ssb-switch">
									<input type="checkbox" name="ssb[search_enabled]" value="1" <?php checked( ! empty( $s['search_enabled'] ) ); ?>>
									<span class="ssb-slider"></span>
								</label>
							</div>
							<div class="ssb-card-body">
								<div class="ssb-row">
									<div class="ssb-label">Phạm vi trường dữ liệu tìm kiếm</div>
									<div>
										<div style="display:flex;flex-direction:column;gap:10px;">
											<label class="ssb-check-item">
												<input type="checkbox" name="ssb[search_sku]" value="1" <?php checked( ! empty( $s['search_sku'] ) ); ?>>
												<span><strong>Mã sản phẩm (<code>_sku</code>)</strong> — Hỗ trợ cả sản phẩm đơn giản lẫn SKU từng biến thể con (trả về đúng sản phẩm cha)</span>
											</label>
											<label class="ssb-check-item">
												<input type="checkbox" name="ssb[search_excerpt]" value="1" <?php checked( ! empty( $s['search_excerpt'] ) ); ?>>
												<span>Mô tả ngắn sản phẩm (Short Description)</span>
											</label>
											<label class="ssb-check-item">
												<input type="checkbox" name="ssb[search_content]" value="1" <?php checked( ! empty( $s['search_content'] ) ); ?>>
												<span>Nội dung chi tiết sản phẩm</span>
											</label>
											<label class="ssb-check-item">
												<input type="checkbox" name="ssb[search_cat]" value="1" <?php checked( ! empty( $s['search_cat'] ) ); ?>>
												<span>Tên Danh mục sản phẩm (<code>product_cat</code>)</span>
											</label>
											<label class="ssb-check-item">
												<input type="checkbox" name="ssb[search_tag]" value="1" <?php checked( ! empty( $s['search_tag'] ) ); ?>>
												<span>Từ khóa / Thẻ sản phẩm (<code>product_tag</code>)</span>
											</label>
										</div>
										<p class="ssb-desc">Truy vấn SQL sử dụng <code>$wpdb-&gt;prepare</code> tối ưu theo chỉ mục index (không dùng LEFT JOIN toàn bảng <code>wp_postmeta</code>), chạy nhanh ngay cả khi shop có hàng ngàn sản phẩm.</p>
									</div>
								</div>
							</div>
						</div>

						<!-- 3.2 Ẩn Danh mục & Sản phẩm -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>2. Ẩn Danh mục &amp; Sản phẩm linh hoạt (Visibility Control)</h2>
									<p>Ẩn khỏi trang Cửa hàng / Tìm kiếm / Widget mà vẫn cho phép khách &amp; Google Shopping Bot truy cập URL trực tiếp bình thường (không 404).</p>
								</div>
								<label class="ssb-switch">
									<input type="checkbox" name="ssb[hide_enabled]" value="1" <?php checked( ! empty( $s['hide_enabled'] ) ); ?>>
									<span class="ssb-slider"></span>
								</label>
							</div>
							<div class="ssb-card-body">
								<div class="ssb-row">
									<div class="ssb-label">Chọn Danh mục sản phẩm muốn ẩn</div>
									<div>
										<?php if ( ! empty( $categories ) ) : ?>
											<div class="ssb-cat-box">
												<?php foreach ( $categories as $cat ) : ?>
													<label class="ssb-cat-item" style="padding-left:<?php echo (int) ( $cat['depth'] * 20 ); ?>px;">
														<input type="checkbox" name="ssb[hide_categories][]" value="<?php echo esc_attr( (string) $cat['term_id'] ); ?>" <?php checked( in_array( $cat['term_id'], $hidden_cats, true ) ); ?>>
														<span><?php echo ( $cat['depth'] > 0 ? '&mdash; ' : '' ) . esc_html( $cat['name'] ); ?></span>
														<span class="ssb-cat-count">(<?php echo (int) $cat['count']; ?> sản phẩm)</span>
													</label>
												<?php endforeach; ?>
											</div>
										<?php else : ?>
											<p class="ssb-desc" style="margin-top:0;">Chưa tìm thấy danh mục sản phẩm (<code>product_cat</code>) nào hoặc WooCommerce chưa được kích hoạt.</p>
										<?php endif; ?>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Phạm vi áp dụng ẩn</div>
									<div>
										<div style="display:flex;flex-direction:column;gap:10px;">
											<label class="ssb-check-item">
												<input type="checkbox" name="ssb[hide_in_shop]" value="1" <?php checked( ! empty( $s['hide_in_shop'] ) ); ?>>
												<span>Ẩn khỏi trang Cửa hàng chính (<code>Shop</code> archive)</span>
											</label>
											<label class="ssb-check-item">
												<input type="checkbox" name="ssb[hide_in_search]" value="1" <?php checked( ! empty( $s['hide_in_search'] ) ); ?>>
												<span>Ẩn khỏi kết quả Tìm kiếm trên web (gồm cả Flatsome Live Search)</span>
											</label>
											<label class="ssb-check-item">
												<input type="checkbox" name="ssb[hide_in_widgets]" value="1" <?php checked( ! empty( $s['hide_in_widgets'] ) ); ?>>
												<span>Ẩn khỏi Widget danh mục sản phẩm</span>
											</label>
										</div>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">ID Sản phẩm lẻ muốn ẩn</div>
									<div>
										<input type="text" class="ssb-input" style="max-width:480px;" name="ssb[hide_product_ids]" value="<?php echo esc_attr( (string) ( $s['hide_product_ids'] ?? '' ) ); ?>" placeholder="Ví dụ: 1024, 2058, 3310">
										<p class="ssb-desc">Nhập các ID sản phẩm cách nhau dấu phẩy để ẩn khỏi trang Cửa hàng, Danh mục và Tìm kiếm. Đường dẫn trực tiếp của sản phẩm vẫn mở và đặt hàng bình thường 100%.</p>
									</div>
								</div>
							</div>
						</div>

					</div>

					<?php elseif ( 'thankyou' === $current_section ) : ?>
					<!-- ==================== MỤC 5: TRANG CẢM ƠN, EMAIL & ZALO OA ZNS ==================== -->
					<div>

						<!-- 4.1 Giao diện Trang Cảm Ơn WooCommerce -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>1. Trang Cảm Ơn Đơn Hàng Cao Cấp (Thank You Pro)</h2>
									<p>Thay thế trang Hoàn tất đơn hàng mặc định của WooCommerce bằng giao diện hiện đại đồng bộ thương hiệu SumStore &amp; Flatsome.</p>
								</div>
								<label class="ssb-switch">
									<input type="checkbox" name="ssb[ty_enabled]" value="1" <?php checked( ! empty( $s['ty_enabled'] ) ); ?>>
									<span class="ssb-slider"></span>
								</label>
							</div>
							<div class="ssb-card-body">
								<div class="ssb-row">
									<div class="ssb-label">Tiêu đề chính trang Cảm ơn</div>
									<div>
										<input type="text" class="ssb-input" style="max-width:560px;" name="ssb[ty_heading]" value="<?php echo esc_attr( (string) ( $s['ty_heading'] ?? '' ) ); ?>">
										<p class="ssb-desc">Hỗ trợ biến tự động: <code>{customer_name}</code>, <code>{order_number}</code>, <code>{order_total}</code>, <code>{site_name}</code>.</p>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Lời cảm ơn phụ</div>
									<div>
										<textarea class="ssb-textarea" style="max-width:560px;min-height:74px;" name="ssb[ty_subheading]"><?php echo esc_textarea( (string) ( $s['ty_subheading'] ?? '' ) ); ?></textarea>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Màu nhận diện thương hiệu</div>
									<div>
										<div class="ssb-color-grid" style="max-width:420px;">
											<div class="ssb-color-card">
												<label for="ssb-ty-primary">Màu chủ đạo (Header / Nút chính)</label>
												<div class="ssb-color-ctrl">
													<input type="color" id="ssb-ty-primary" class="ssb-ty-color-picker" name="ssb[ty_primary_color]" value="<?php echo esc_attr( (string) ( $s['ty_primary_color'] ?? '#00779e' ) ); ?>">
													<span class="ssb-color-hex"><?php echo esc_html( strtoupper( (string) ( $s['ty_primary_color'] ?? '#00779e' ) ) ); ?></span>
												</div>
											</div>
											<div class="ssb-color-card">
												<label for="ssb-ty-accent">Màu nhấn (Tổng tiền / Coupon)</label>
												<div class="ssb-color-ctrl">
													<input type="color" id="ssb-ty-accent" class="ssb-ty-color-picker" name="ssb[ty_accent_color]" value="<?php echo esc_attr( (string) ( $s['ty_accent_color'] ?? '#f26522' ) ); ?>">
													<span class="ssb-color-hex"><?php echo esc_html( strtoupper( (string) ( $s['ty_accent_color'] ?? '#f26522' ) ) ); ?></span>
												</div>
											</div>
										</div>
										<p class="ssb-desc">Mặc định đồng bộ 100% với bảng màu SUMSTORE.VN: Xanh Teal <code>#00779E</code> và Cam thể thao <code>#F26522</code>.</p>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Thanh tiến trình đơn hàng</div>
									<div>
										<label class="ssb-switch">
											<input type="checkbox" name="ssb[ty_show_stepper]" value="1" <?php checked( ! empty( $s['ty_show_stepper'] ) ); ?>>
											<span class="ssb-slider"></span>
											<span class="ssb-switch-text">Hiển thị thanh 4 bước (Đã đặt hàng &rarr; Xác nhận &rarr; Đóng gói &rarr; Giao hàng)</span>
										</label>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Hotline &amp; Link Chat Zalo</div>
									<div>
										<div style="display:flex;gap:12px;flex-wrap:wrap;">
											<div style="flex:1;min-width:190px;max-width:240px;">
												<div style="font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Số Hotline hiển thị</div>
												<input type="text" class="ssb-input" name="ssb[ty_hotline]" value="<?php echo esc_attr( (string) ( $s['ty_hotline'] ?? '0916916.913' ) ); ?>" placeholder="0916916.913">
											</div>
											<div style="flex:2;min-width:240px;max-width:340px;">
												<div style="font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Đường dẫn Zalo OA / Cá nhân</div>
												<input type="url" class="ssb-input" name="ssb[ty_zalo_url]" value="<?php echo esc_attr( (string) ( $s['ty_zalo_url'] ?? '' ) ); ?>" placeholder="https://zalo.me/0916916913">
											</div>
										</div>
										<p class="ssb-desc">Khách bấm nút Zalo trên trang Cảm ơn hoặc trong Email sẽ mở thẳng khung chat xác nhận size / giao nhanh.</p>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Chữ nút quay lại cửa hàng</div>
									<div>
										<input type="text" class="ssb-input" style="max-width:280px;" name="ssb[ty_shop_btn_text]" value="<?php echo esc_attr( (string) ( $s['ty_shop_btn_text'] ?? 'Tiếp tục mua sắm' ) ); ?>">
									</div>
								</div>
							</div>
						</div>

						<!-- 4.2 Mã QR Chuyển khoản tự động VietQR -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>2. Mã QR Chuyển Khoản Tự Động (VietQR)</h2>
									<p>Tự động hiển thị mã QR điền sẵn số tiền &amp; mã đơn hàng kèm nút sao chép 1-Click khi khách chọn phương thức Chuyển khoản ngân hàng (<code>bacs</code>).</p>
								</div>
								<label class="ssb-switch">
									<input type="checkbox" name="ssb[ty_bank_qr_enabled]" value="1" <?php checked( ! empty( $s['ty_bank_qr_enabled'] ) ); ?>>
									<span class="ssb-slider"></span>
								</label>
							</div>
							<div class="ssb-card-body">
								<div class="ssb-row">
									<div class="ssb-label">Ngân hàng nhận tiền</div>
									<div>
										<select class="ssb-select" name="ssb[ty_bank_id]">
											<?php foreach ( $vietqr_banks as $bank_code => $bank_label ) : ?>
												<option value="<?php echo esc_attr( $bank_code ); ?>" <?php selected( (string) ( $s['ty_bank_id'] ?? 'MB' ), $bank_code ); ?>><?php echo esc_html( $bank_label ); ?></option>
											<?php endforeach; ?>
										</select>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Số tài khoản &amp; Chủ tài khoản</div>
									<div>
										<div style="display:flex;gap:12px;flex-wrap:wrap;">
											<div style="flex:1;min-width:200px;max-width:240px;">
												<div style="font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Số tài khoản</div>
												<input type="text" class="ssb-input" name="ssb[ty_bank_account]" value="<?php echo esc_attr( (string) ( $s['ty_bank_account'] ?? '' ) ); ?>" placeholder="Nhập số tài khoản...">
											</div>
											<div style="flex:1;min-width:220px;max-width:300px;">
												<div style="font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Tên chủ tài khoản (Không dấu)</div>
												<input type="text" class="ssb-input" name="ssb[ty_bank_holder]" value="<?php echo esc_attr( (string) ( $s['ty_bank_holder'] ?? '' ) ); ?>" placeholder="NGUYEN VAN A">
											</div>
										</div>
										<p class="ssb-desc">Để trống Số tài khoản nếu bạn muốn tự động tắt khung QR.</p>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Tiền tố nội dung chuyển khoản</div>
									<div>
										<input type="text" class="ssb-input ssb-input-sm" style="max-width:220px;" name="ssb[ty_bank_memo_prefix]" value="<?php echo esc_attr( (string) ( $s['ty_bank_memo_prefix'] ?? 'SUMSTORE' ) ); ?>" placeholder="SUMSTORE">
										<p class="ssb-desc">Ví dụ nhập <code>SUMSTORE</code> sẽ tạo nội dung tự động: <code>SUMSTORE 10248</code>.</p>
									</div>
								</div>
							</div>
						</div>

						<!-- 4.3 Mã giảm giá tri ân đơn hàng tiếp theo -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>3. Thẻ Quà Tặng / Mã Giảm Giá Cho Đơn Tiếp Theo</h2>
									<p>Tăng tỷ lệ khách quay lại mua hàng bằng thẻ coupon nổi bật có nút sao chép mã 1-Click trên cả trang Cảm ơn và Email.</p>
								</div>
								<label class="ssb-switch">
									<input type="checkbox" name="ssb[ty_coupon_enabled]" value="1" <?php checked( ! empty( $s['ty_coupon_enabled'] ) ); ?>>
									<span class="ssb-slider"></span>
								</label>
							</div>
							<div class="ssb-card-body">
								<div class="ssb-row">
									<div class="ssb-label">Mã ưu đãi &amp; Mô tả ngắn</div>
									<div>
										<div style="display:flex;gap:12px;flex-wrap:wrap;">
											<div style="width:180px;">
												<div style="font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Mã Coupon</div>
												<input type="text" class="ssb-input" name="ssb[ty_coupon_code]" value="<?php echo esc_attr( (string) ( $s['ty_coupon_code'] ?? 'CAMON5' ) ); ?>" placeholder="CAMON5">
											</div>
											<div style="flex:1;min-width:260px;max-width:420px;">
												<div style="font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Mô tả ưu đãi</div>
												<input type="text" class="ssb-input" style="max-width:100%;" name="ssb[ty_coupon_desc]" value="<?php echo esc_attr( (string) ( $s['ty_coupon_desc'] ?? '' ) ); ?>">
											</div>
										</div>
										<p class="ssb-desc">Hãy tạo mã giảm giá tương ứng trong <strong>Tiếp thị &rarr; Mã ưu đãi</strong> của WooCommerce để khách dùng được ở đơn sau.</p>
									</div>
								</div>
							</div>
						</div>

						<!-- 4.4 Email Cảm Ơn HTML Chuẩn Thương Hiệu -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>4. Email Cảm Ơn HTML Chuẩn Thương Hiệu (Tự động gửi sau đặt hàng)</h2>
									<p>Thiết kế dạng bảng HTML responsive tương thích Gmail / Apple Mail / Outlook, chống gửi trùng chuẩn WooCommerce HPOS và tự bỏ qua nếu khách không điền email.</p>
								</div>
								<label class="ssb-switch">
									<input type="checkbox" name="ssb[ty_email_enabled]" value="1" <?php checked( ! empty( $s['ty_email_enabled'] ) ); ?>>
									<span class="ssb-slider"></span>
								</label>
							</div>
							<div class="ssb-card-body">
								<div class="ssb-row">
									<div class="ssb-label">Tiêu đề Email (Subject)</div>
									<div>
										<input type="text" class="ssb-input" style="max-width:560px;" name="ssb[ty_email_subject]" value="<?php echo esc_attr( (string) ( $s['ty_email_subject'] ?? '' ) ); ?>">
										<p class="ssb-desc">Hỗ trợ biến: <code>{customer_name}</code>, <code>{order_number}</code>, <code>{order_total}</code>, <code>{site_name}</code>.</p>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Tên người gửi &amp; Reply-To</div>
									<div>
										<div style="display:flex;gap:12px;flex-wrap:wrap;">
											<div style="flex:1;min-width:200px;max-width:250px;">
												<div style="font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Tên thương hiệu gửi mail</div>
												<input type="text" class="ssb-input" name="ssb[ty_email_sender_name]" value="<?php echo esc_attr( (string) ( $s['ty_email_sender_name'] ?? 'SumStore.vn' ) ); ?>">
											</div>
											<div style="flex:1;min-width:220px;max-width:290px;">
												<div style="font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Email nhận phản hồi (Reply-To)</div>
												<input type="email" class="ssb-input" name="ssb[ty_email_reply_to]" value="<?php echo esc_attr( (string) ( $s['ty_email_reply_to'] ?? '' ) ); ?>" placeholder="cskh@sumstore.vn">
											</div>
										</div>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">URL Logo trong đầu Email</div>
									<div>
										<input type="url" class="ssb-input" style="max-width:560px;" name="ssb[ty_email_logo_url]" value="<?php echo esc_attr( (string) ( $s['ty_email_logo_url'] ?? '' ) ); ?>" placeholder="https://sumstore.vn/wp-content/uploads/logo.png">
										<p class="ssb-desc">Bỏ trống để tự động lấy Logo website (Site Logo) hoặc hiển thị tên thương hiệu dạng chữ sang trọng.</p>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Lời chào mở đầu Email</div>
									<div>
										<textarea class="ssb-textarea" style="max-width:560px;min-height:76px;" name="ssb[ty_email_greeting]"><?php echo esc_textarea( (string) ( $s['ty_email_greeting'] ?? '' ) ); ?></textarea>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Ghi chú chân Email</div>
									<div>
										<textarea class="ssb-textarea" style="max-width:560px;min-height:66px;" name="ssb[ty_email_footer_note]"><?php echo esc_textarea( (string) ( $s['ty_email_footer_note'] ?? '' ) ); ?></textarea>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Chống gửi 2 email cho khách</div>
									<div>
										<label class="ssb-switch">
											<input type="checkbox" name="ssb[ty_email_disable_wc_default]" value="1" <?php checked( ! empty( $s['ty_email_disable_wc_default'] ) ); ?>>
											<span class="ssb-slider"></span>
											<span class="ssb-switch-text">Tắt Email xác nhận đơn mặc định của WooCommerce (Processing / On-hold) khi Email Cảm Ơn này đang bật</span>
										</label>
										<p class="ssb-desc">Email báo đơn hàng mới gửi cho Admin shop vẫn giữ nguyên 100%.</p>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Gửi Email Kiểm Tra (Test)</div>
									<div>
										<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
											<input type="email" form="ssb-test-email-form" name="ssb_test_email" class="ssb-input" style="max-width:300px;" value="<?php echo esc_attr( $admin_email ); ?>" placeholder="nhap-email-cua-ban@gmail.com">
											<button type="submit" form="ssb-test-email-form" class="ssb-btn-secondary">Gửi Email Mẫu Ngay</button>
										</div>
										<p class="ssb-desc">Hãy bấm <strong>Lưu tất cả cài đặt</strong> trước nếu bạn vừa thay đổi nội dung Email, sau đó bấm Gửi Email Mẫu để xem giao diện thực tế trong hộp thư.</p>
									</div>
								</div>
							</div>
						</div>

						<!-- 4.5 Zalo OA ZNS tự động thông báo & cảm ơn đơn hàng -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>5. Tự động gửi tin nhắn Zalo OA (ZNS) tới SĐT khách khi đặt hàng xong</h2>
									<p>Gửi tin nhắn xác nhận &amp; cảm ơn trực tiếp tới Zalo của khách ngay khi hoàn tất đơn hàng (kể cả khi khách chưa Follow OA), tự xoay vòng Refresh Token OAuth v4 &amp; chống gửi trùng chuẩn HPOS.</p>
								</div>
								<label class="ssb-switch">
									<input type="checkbox" name="ssb[zns_enabled]" value="1" <?php checked( ! empty( $s['zns_enabled'] ) ); ?>>
									<span class="ssb-slider"></span>
								</label>
							</div>
							<div class="ssb-card-body">
								<!-- Bộ mẫu ZNS dựng sẵn để copy gửi Zalo Cloud duyệt -->
								<div style="margin-bottom:18px;padding:15px 18px;background:#f0f9ff;border:1px solid #bae6fd;border-radius:10px;">
									<div style="font-size:13px;font-weight:700;color:#0369a1;margin-bottom:6px;">Mẫu ZNS đề xuất cho SUMSTORE.VN (Copy tạo trên <code>account.zalo.cloud</code> &rarr; Loại: Xác nhận đơn hàng)</div>
									<div style="font-size:12.5px;color:#1e293b;line-height:1.6;">
										<strong>Tiêu đề mẫu:</strong> <code>Cảm ơn quý khách đã đặt hàng tại SumStore.vn</code><br>
										<strong>Đoạn mở đầu:</strong> <code>Cảm ơn &lt;customer_name&gt; đã tin tưởng mua sắm tại SumStore.vn! Đơn hàng của bạn đã được tiếp nhận và sẽ sớm được xác nhận giao nhanh:</code><br>
										<strong>Bảng thông tin (5 biến):</strong>
										<code>Mã đơn hàng: &lt;order_code&gt;</code> &bull;
										<code>Ngày đặt: &lt;order_date&gt;</code> &bull;
										<code>Tổng tiền: &lt;order_total&gt;</code> &bull;
										<code>Thanh toán: &lt;payment_method&gt;</code><br>
										<strong>Nút CTA (tùy chọn):</strong> Nút 1: <em>Liên hệ Zalo hỗ trợ</em> (gắn OA) &bull; Nút 2: <em>Gọi Hotline</em> (<code><?php echo esc_html( (string) ( $s['ty_hotline'] ?? '0916916.913' ) ); ?></code>)
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Chế độ chạy thử (Sandbox)</div>
									<div>
										<label class="ssb-switch">
											<input type="checkbox" name="ssb[zns_sandbox_mode]" value="1" <?php checked( ! empty( $s['zns_sandbox_mode'] ) ); ?>>
											<span class="ssb-slider"></span>
											<span class="ssb-switch-text"><strong>Bật chế độ Sandbox (<code>development</code>)</strong> — Miễn phí 0đ khi gửi thử tới SĐT Admin của Zalo OA</span>
										</label>
										<p class="ssb-desc">Khi đã test thành công và muốn gửi thật cho khách hàng mua trên web, hãy <strong>Tắt</strong> công tắc Sandbox này.</p>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">App ID &amp; Secret Key (Zalo Developers)</div>
									<div>
										<div style="display:flex;gap:12px;flex-wrap:wrap;">
											<div style="flex:1;min-width:190px;max-width:240px;">
												<div style="font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Zalo App ID</div>
												<input type="text" class="ssb-input" name="ssb[zns_app_id]" value="<?php echo esc_attr( (string) ( $s['zns_app_id'] ?? '' ) ); ?>" placeholder="Nhập App ID...">
											</div>
											<div style="flex:1;min-width:220px;max-width:320px;">
												<div style="font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;">Zalo Secret Key</div>
												<input type="password" class="ssb-input" name="ssb[zns_secret_key]" value="<?php echo esc_attr( (string) ( $s['zns_secret_key'] ?? '' ) ); ?>" autocomplete="new-password" placeholder="Nhập Secret Key...">
											</div>
										</div>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">OA Refresh Token (OAuth v4)</div>
									<div>
										<input type="password" class="ssb-input" style="max-width:560px;" name="ssb[zns_refresh_token]" value="<?php echo esc_attr( (string) ( $s['zns_refresh_token'] ?? '' ) ); ?>" autocomplete="new-password" placeholder="Dán Refresh Token lần đầu (Plugin sẽ tự xoay vòng & lưu mới tự động)">
										<p class="ssb-desc">
											<?php
											$zns_exp = (int) ( $s['zns_token_expires'] ?? 0 );
											if ( ! empty( $s['zns_access_token'] ) && $zns_exp > time() ) :
												?>
												Trạng thái Token: <strong style="color:#047857;">Đang hoạt động</strong> (hết hạn lúc <?php echo esc_html( wp_date( 'H:i d/m/Y', $zns_exp ) ); ?>, sẽ tự gia hạn ngầm trước khi hết hạn).
											<?php else : ?>
												Chưa cấp Access Token tự động. Sau khi nhập App ID + Secret Key + Refresh Token và bấm <strong>Lưu cài đặt</strong>, hãy bấm <strong>Làm mới Token ngay</strong> bên dưới.
											<?php endif; ?>
										</p>
										<div style="margin-top:8px;">
											<button type="submit" form="ssb-refresh-zns-token-form" class="ssb-btn-secondary">Làm mới Zalo Token ngay</button>
										</div>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Template ID mẫu ZNS</div>
									<div>
										<input type="text" class="ssb-input ssb-input-sm" style="max-width:240px;" name="ssb[zns_template_id]" value="<?php echo esc_attr( (string) ( $s['zns_template_id'] ?? '' ) ); ?>" placeholder="Ví dụ: 345678">
										<p class="ssb-desc">Mã ID của mẫu tin nhắn sau khi Zalo duyệt trên trang Zalo Cloud.</p>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Ánh xạ biến Template (Mapping)</div>
									<div>
										<textarea class="ssb-code-area" style="min-height:115px;max-width:560px;" name="ssb[zns_param_map]" spellcheck="false"><?php echo esc_textarea( (string) ( $s['zns_param_map'] ?? '' ) ); ?></textarea>
										<p class="ssb-desc">Mỗi dòng 1 cặp <code>ten_bien_zalo=gia_tri</code>. Biến động hỗ trợ: <code>{customer_name}</code>, <code>{order_number}</code>, <code>{order_date}</code>, <code>{order_total}</code>, <code>{order_total_number}</code>, <code>{payment_method}</code>, <code>{phone}</code>, <code>{site_name}</code>, <code>{order_status}</code>, <code>{items_summary}</code>.</p>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Gửi thử tin nhắn Zalo ZNS</div>
									<div>
										<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
											<input type="text" form="ssb-test-zns-form" name="ssb_test_zns_phone" class="ssb-input" style="max-width:260px;" value="<?php echo esc_attr( (string) ( $s['ty_hotline'] ?? '0916916913' ) ); ?>" placeholder="Nhập SĐT nhận test (vd: 0916916913)">
											<button type="submit" form="ssb-test-zns-form" class="ssb-btn-secondary">Gửi Zalo ZNS Test Ngay</button>
										</div>
										<p class="ssb-desc">Tự động chuẩn hóa SĐT dạng <code>09...</code> sang <code>849...</code>. Hãy bấm <strong>Lưu tất cả cài đặt</strong> trước khi gửi thử.</p>
									</div>
								</div>
							</div>
						</div>

					</div>

					<?php elseif ( 'code' === $current_section ) : ?>
					<!-- ==================== MỤC 5: CHÈN MÃ HEADER / BODY / FOOTER ==================== -->
					<div>

						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>Tùy chọn bảo vệ dữ liệu đo lường (Tracking Protection)</h2>
									<p>Chỉ Quản trị viên tối cao (<code>manage_options</code>) mới có quyền xem và chỉnh sửa các vùng mã dưới đây.</p>
								</div>
							</div>
							<div class="ssb-card-body">
								<label class="ssb-switch">
									<input type="checkbox" name="ssb[code_exclude_admins]" value="1" <?php checked( ! empty( $s['code_exclude_admins'] ) ); ?>>
									<span class="ssb-slider"></span>
									<span class="ssb-switch-text"><strong>Không chạy mã Tracking này đối với Quản trị viên đang đăng nhập</strong> (tránh đếm nhầm lượt truy cập vào Google Analytics / Meta Pixel)</span>
								</label>
							</div>
						</div>

						<!-- Header -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>1. Mã chèn trong thẻ <code>&lt;head&gt;</code> (<code>wp_head</code> - Ưu tiên cao)</h2>
									<p>Dùng cho Google Analytics 4, Google Tag Manager (phần head), Google Search Console, Meta Pixel...</p>
								</div>
								<label class="ssb-switch">
									<input type="checkbox" name="ssb[code_head_enabled]" value="1" <?php checked( ! empty( $s['code_head_enabled'] ) ); ?>>
									<span class="ssb-slider"></span>
								</label>
							</div>
							<div class="ssb-card-body">
								<textarea class="ssb-code-area" name="ssb[code_head]" spellcheck="false" placeholder="<!-- Dán mã <script>, <meta> vào đây -->"><?php echo esc_textarea( (string) ( $s['code_head'] ?? '' ) ); ?></textarea>
							</div>
						</div>

						<!-- Body -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>2. Mã chèn ngay sau thẻ mở <code>&lt;body&gt;</code> (<code>wp_body_open</code>)</h2>
									<p>Dùng cho thẻ <code>&lt;noscript&gt;</code> của Google Tag Manager hoặc các thông báo đầu trang.</p>
								</div>
								<label class="ssb-switch">
									<input type="checkbox" name="ssb[code_body_enabled]" value="1" <?php checked( ! empty( $s['code_body_enabled'] ) ); ?>>
									<span class="ssb-slider"></span>
								</label>
							</div>
							<div class="ssb-card-body">
								<textarea class="ssb-code-area" name="ssb[code_body]" spellcheck="false" placeholder="<!-- Dán mã ngay sau <body> vào đây -->"><?php echo esc_textarea( (string) ( $s['code_body'] ?? '' ) ); ?></textarea>
							</div>
						</div>

						<!-- Footer -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>3. Mã chèn trước thẻ đóng <code>&lt;/body&gt;</code> (<code>wp_footer</code>)</h2>
									<p>Dùng cho nút chat Zalo, Hotline nổi, Livechat hoặc các đoạn script phụ không chặn hiển thị trang.</p>
								</div>
								<label class="ssb-switch">
									<input type="checkbox" name="ssb[code_footer_enabled]" value="1" <?php checked( ! empty( $s['code_footer_enabled'] ) ); ?>>
									<span class="ssb-slider"></span>
								</label>
							</div>
							<div class="ssb-card-body">
								<textarea class="ssb-code-area" name="ssb[code_footer]" spellcheck="false" placeholder="<!-- Dán mã trước </body> vào đây -->"><?php echo esc_textarea( (string) ( $s['code_footer'] ?? '' ) ); ?></textarea>
							</div>
						</div>

					</div>

					<?php elseif ( 'vncheckout' === $current_section ) : ?>
					<!-- ==================== MỤC: THANH TOÁN VIỆT NAM SIÊU NHẸ ==================== -->
					<?php $vnc_geo = $this->get_vn_geo_cache_status(); ?>
					<div>

						<?php if ( $this->is_legacy_vn_checkout_active() ) : ?>
						<div class="ssb-notice ssb-notice-error" style="margin-bottom:18px;">
							<span>Phát hiện plugin cũ <strong>Vietnam Checkout for WooCommerce</strong> đang kích hoạt. Hãy tắt plugin cũ trong mục <strong>Plugin</strong> trước khi sử dụng để tăng tốc web và tránh xung đột trường thanh toán!</span>
						</div>
						<?php elseif ( empty( $s['vnc_enabled'] ) ) : ?>
						<div class="ssb-notice" style="margin-bottom:18px;background:#fffbeb;border-color:#fcd34d;color:#92400e;">
							<span><strong>Lưu ý:</strong> Module Thanh toán Việt Nam hiện đang <strong>TẮT</strong>. Hãy gạt công tắc bên dưới sang <strong>BẬT</strong> rồi bấm <strong>Lưu thay đổi</strong> (hoặc bấm nút <strong>Đồng bộ &amp; Lưu cache tĩnh 2 cấp</strong> để tự động bật) thì 34 Tỉnh/Thành phố &amp; Phường/Xã mới hiển thị trên trang <code>/checkout/</code>.</span>
						</div>
						<?php else : ?>
						<div class="ssb-notice ssb-notice-success" style="margin-bottom:18px;">
							<span><strong>Đang hoạt động:</strong> Địa chỉ 2 cấp mới (34 Tỉnh/Thành phố &rarr; Phường/Xã/Đặc khu)<?php echo ! empty( $s['vnc_checkout_cart_edit'] ) ? ', Chỉnh số lượng/Xóa SP tại chỗ' : ''; ?><?php echo ! empty( $s['vnc_ui_decor_enabled'] ) ? ' &amp; Giao diện Decor Checkout Pro' : ''; ?> đang bật trên trang Thanh toán (0KB ở các trang khác).</span>
						</div>
						<?php endif; ?>

						<!-- 1. Bật/Tắt & Cache tĩnh 2 cấp (34 Tỉnh / Thành phố & Phường / Xã) -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>1. Thanh toán Việt Nam 2 Cấp Siêu Nhẹ (34 Tỉnh/TP &rarr; Phường/Xã)</h2>
									<p>0KB JS/CSS/SQL trên Trang chủ, Danh mục, Chi tiết SP. Dùng chuẩn hành chính 2 cấp mới (đã bỏ Quận/Huyện), lưu file JSON tĩnh ~55KB + cache trình duyệt 30 ngày (0ms đổi cấp, gõ tìm không dấu cực nhanh).</p>
								</div>
								<label class="ssb-switch" style="flex-shrink:0;">
									<input type="checkbox" name="ssb[vnc_enabled]" value="1" <?php checked( ! empty( $s['vnc_enabled'] ) ); ?>>
									<span class="ssb-slider"></span>
									<span class="ssb-switch-text" style="font-weight:700;color:<?php echo ! empty( $s['vnc_enabled'] ) ? '#047857' : '#991b1b'; ?>;"><?php echo ! empty( $s['vnc_enabled'] ) ? 'Đang BẬT' : 'Đang TẮT'; ?></span>
								</label>
							</div>
							<div class="ssb-card-body">
								<div class="ssb-row">
									<div class="ssb-label">Kho dữ liệu tĩnh 2 cấp (34 Tỉnh/TP &amp; Phường/Xã)</div>
									<div>
										<div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:8px;">
											<button type="submit" form="ssb-sync-vn-geo-form" class="ssb-btn-secondary">⚡ Đồng bộ &amp; Lưu cache tĩnh 2 cấp (34 Tỉnh &amp; Phường/Xã)</button>
											<?php if ( $vnc_geo['exists'] ) : ?>
												<span style="font-size:13px;color:#047857;font-weight:600;">
													Đã lưu file tĩnh 2 cấp: <?php echo (int) $vnc_geo['provinces']; ?> Tỉnh/TP &bull; <?php echo (int) $vnc_geo['wards']; ?> Phường/Xã/Đặc khu (<?php echo esc_html( (string) $vnc_geo['size_kb'] ); ?> KB &mdash; cập nhật <?php echo esc_html( $vnc_geo['updated_at'] ); ?>)
												</span>
											<?php else : ?>
												<span style="font-size:13px;color:#b45309;font-weight:600;">Chưa đồng bộ file tĩnh 2 cấp trên máy chủ (bấm nút bên trái để tải 1 lần duy nhất ~55KB từ API chuẩn mới, giúp LiteSpeed phục vụ trực tiếp cực nhanh).</span>
											<?php endif; ?>
										</div>
										<p class="ssb-desc">File lưu tại <code>wp-content/uploads/sumstore-core/vn-geo-2cap.json</code>. Trình duyệt khách hàng chỉ tải 1 lần duy nhất khi vào trang Thanh toán và lưu cache <code>localStorage</code> suốt 30 ngày.</p>
									</div>
								</div>
							</div>
						</div>

						<!-- 2. Tối giản Form thanh toán Việt Nam -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>2. Tối giản Form Thanh toán 2 Cấp &amp; Sửa Giỏ Hàng Tại Chỗ</h2>
									<p>Thứ tự tối ưu chuyển đổi: <strong>Họ và tên &rarr; Số điện thoại + Email &rarr; Tỉnh/Thành phố + Phường/Xã &rarr; Địa chỉ cụ thể</strong>.</p>
								</div>
							</div>
							<div class="ssb-card-body">
								<div class="ssb-row">
									<div class="ssb-label">Gộp Họ và Tên</div>
									<div>
										<label class="ssb-switch">
											<input type="checkbox" name="ssb[vnc_merge_fullname]" value="1" <?php checked( ! empty( $s['vnc_merge_fullname'] ) ); ?>>
											<span class="ssb-slider"></span>
											<span class="ssb-switch-text">Chuyển First Name &amp; Last Name thành 1 ô <strong>Họ và tên</strong> duy nhất, đẩy <strong>Số điện thoại</strong> lên ngay hàng sau Tên</span>
										</label>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Sửa số lượng &amp; Xóa SP tại trang Thanh toán</div>
									<div>
										<label class="ssb-switch">
											<input type="checkbox" name="ssb[vnc_checkout_cart_edit]" value="1" <?php checked( ! empty( $s['vnc_checkout_cart_edit'] ) ); ?>>
											<span class="ssb-slider"></span>
											<span class="ssb-switch-text">Cho phép khách <strong>tăng/giảm số lượng (&minus; / +)</strong> và <strong>Xóa sản phẩm</strong> kèm ảnh nhỏ ngay trong cột <em>Đơn hàng của bạn</em></span>
										</label>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Vị trí ô Địa chỉ cụ thể</div>
									<div>
										<label class="ssb-switch">
											<input type="checkbox" name="ssb[vnc_address_last]" value="1" <?php checked( ! empty( $s['vnc_address_last'] ) ); ?>>
											<span class="ssb-slider"></span>
											<span class="ssb-switch-text">Chuyển ô <strong>Địa chỉ cụ thể (Số nhà, tên đường...)</strong> xuống cuối cùng sau Phường/Xã</span>
										</label>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Số điện thoại người nhận</div>
									<div>
										<label class="ssb-switch">
											<input type="checkbox" name="ssb[vnc_shipping_phone]" value="1" <?php checked( ! empty( $s['vnc_shipping_phone'] ) ); ?>>
											<span class="ssb-slider"></span>
											<span class="ssb-switch-text">Thêm trường <strong>Số điện thoại bên Shipping</strong> và tự động hiển thị trên Hóa đơn / Email / Admin đơn hàng</span>
										</label>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Ẩn trường không cần thiết</div>
									<div>
										<label class="ssb-switch">
											<input type="checkbox" name="ssb[vnc_hide_unnecessary]" value="1" <?php checked( ! empty( $s['vnc_hide_unnecessary'] ) ); ?>>
											<span class="ssb-slider"></span>
											<span class="ssb-switch-text">Ẩn <strong>Tên công ty, Mã bưu điện (Postcode), Quốc gia</strong> (tự mặc định Việt Nam)</span>
										</label>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Email không bắt buộc</div>
									<div>
										<label class="ssb-switch">
											<input type="checkbox" name="ssb[vnc_email_optional]" value="1" <?php checked( ! empty( $s['vnc_email_optional'] ) ); ?>>
											<span class="ssb-slider"></span>
											<span class="ssb-switch-text">Cho phép khách đặt hàng nhanh chỉ bằng SĐT mà <strong>không bắt buộc nhập Email</strong></span>
										</label>
									</div>
								</div>
							</div>
						</div>

						<!-- 3. Phí vận chuyển PRO theo Tỉnh/Thành, Phường/Xã & Miễn phí ship -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>3. Tính Phí Vận Chuyển PRO theo Tỉnh/Thành, Phường/Xã &amp; Giá trị đơn</h2>
									<p>Tự động tính phí ship theo Tỉnh/Thành phố, Phường/Xã (2 cấp) và tự động Miễn phí ship khi đơn đạt mức quy định (không cần thêm bảng SQL).</p>
								</div>
								<label class="ssb-switch">
									<input type="checkbox" name="ssb[vnc_shipping_enabled]" value="1" <?php checked( ! empty( $s['vnc_shipping_enabled'] ) ); ?>>
									<span class="ssb-slider"></span>
								</label>
							</div>
							<div class="ssb-card-body">
								<div class="ssb-row">
									<div class="ssb-label">Tên phương thức vận chuyển</div>
									<div>
										<input type="text" class="ssb-input" name="ssb[vnc_shipping_label]" value="<?php echo esc_attr( (string) ( $s['vnc_shipping_label'] ?? 'Giao hàng tiêu chuẩn' ) ); ?>" placeholder="Giao hàng tiêu chuẩn">
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Phí ship mặc định toàn quốc (VNĐ)</div>
									<div>
										<input type="number" min="0" step="1000" class="ssb-input ssb-input-sm" name="ssb[vnc_shipping_default_fee]" value="<?php echo (int) ( $s['vnc_shipping_default_fee'] ?? 30000 ); ?>">
										<p class="ssb-desc">Áp dụng cho các tỉnh/thành không nằm trong danh sách quy tắc riêng bên dưới.</p>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Miễn phí ship toàn quốc từ (VNĐ)</div>
									<div>
										<input type="number" min="0" step="10000" class="ssb-input ssb-input-sm" name="ssb[vnc_shipping_free_min]" value="<?php echo (int) ( $s['vnc_shipping_free_min'] ?? 500000 ); ?>">
										<p class="ssb-desc">Nhập <code>0</code> nếu không áp dụng miễn phí ship tự động.</p>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Quy tắc riêng theo Tỉnh / Phường-Xã</div>
									<div>
										<textarea class="ssb-code-area" style="min-height:130px;max-width:680px;" name="ssb[vnc_shipping_rules]" spellcheck="false"><?php echo esc_textarea( (string) ( $s['vnc_shipping_rules'] ?? '' ) ); ?></textarea>
										<p class="ssb-desc">
											Mỗi dòng 1 quy tắc theo mẫu: <code>Tỉnh/Thành | Phường/Xã (để trống = cả tỉnh) | Phí ship | Miễn phí từ (VNĐ, 0 = không)</code><br>
											Ví dụ: <code>Hà Nội | | 20000 | 500000</code> hoặc <code>TP. Hồ Chí Minh | Phường Sài Gòn, Phường Bến Thành, Phường Tân Định | 15000 | 250000</code>. Quy tắc có Phường/Xã sẽ tự động ưu tiên cao hơn quy tắc cả tỉnh.
										</p>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Thay thế hoàn toàn phí ship WooCommerce cũ</div>
									<div>
										<label class="ssb-switch">
											<input type="checkbox" name="ssb[vnc_shipping_replace_rates]" value="1" <?php checked( ! empty( $s['vnc_shipping_replace_rates'] ) ); ?>>
											<span class="ssb-slider"></span>
											<span class="ssb-switch-text">Ẩn các phương thức ship mặc định trong WooCommerce Shipping Zones và chỉ dùng bảng giá ở trên</span>
										</label>
									</div>
								</div>
							</div>
						</div>

						<!-- 4. Tiền tệ VNĐ, Tiêu đề Ship & PayPal -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>4. Tiện ích Hiển thị &amp; Quy đổi PayPal</h2>
									<p>Chuyển ký hiệu tiền tệ, rút gọn dòng vận chuyển và hỗ trợ chuyển đổi VNĐ sang USD cho PayPal.</p>
								</div>
							</div>
							<div class="ssb-card-body">
								<div class="ssb-row">
									<div class="ssb-label">Chuyển ký hiệu <code>₫</code> sang <code>VNĐ</code></div>
									<div>
										<label class="ssb-switch">
											<input type="checkbox" name="ssb[vnc_vnd_symbol]" value="1" <?php checked( ! empty( $s['vnc_vnd_symbol'] ) ); ?>>
											<span class="ssb-slider"></span>
											<span class="ssb-switch-text">Hiển thị chữ <strong>VNĐ</strong> thay cho ký hiệu <code>₫</code> trên toàn bộ cửa hàng</span>
										</label>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Loại bỏ tiêu đề phương thức ship</div>
									<div>
										<label class="ssb-switch">
											<input type="checkbox" name="ssb[vnc_remove_shipping_label]" value="1" <?php checked( ! empty( $s['vnc_remove_shipping_label'] ) ); ?>>
											<span class="ssb-slider"></span>
											<span class="ssb-switch-text">Chỉ hiện số tiền phí ship (hoặc chữ <strong>Miễn phí</strong>), ẩn dòng chữ tiêu đề phía trước cho gọn đẹp</span>
										</label>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Hỗ trợ thanh toán PayPal (VNĐ &rarr; USD)</div>
									<div>
										<label class="ssb-switch" style="margin-bottom:10px;">
											<input type="checkbox" name="ssb[vnc_paypal_vnd_enabled]" value="1" <?php checked( ! empty( $s['vnc_paypal_vnd_enabled'] ) ); ?>>
											<span class="ssb-slider"></span>
											<span class="ssb-switch-text">Bật quy đổi tự động từ <strong>VNĐ sang USD</strong> khi khách thanh toán qua PayPal</span>
										</label>
										<div style="display:flex;align-items:center;gap:8px;">
											<span style="font-size:13px;color:#475569;">Tỷ giá quy đổi: <strong>1 USD =</strong></span>
											<input type="number" min="1000" step="100" class="ssb-input ssb-input-sm" name="ssb[vnc_paypal_rate]" value="<?php echo (int) ( $s['vnc_paypal_rate'] ?? 25400 ); ?>">
											<span style="font-size:13px;color:#475569;">VNĐ</span>
										</div>
									</div>
								</div>
							</div>
						</div>

						<!-- 5. Decor Giao diện Trang Thanh toán Chuyên nghiệp (Checkout Decor Pro) -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>5. Decor Giao diện Trang Thanh toán Chuyên nghiệp (Checkout Decor Pro)</h2>
									<p>Nâng cấp thẩm mỹ trang <code>/checkout/</code> theo phong cách bán lẻ thể thao hiện đại: bố cục 2 cột chuẩn lưới, cột Đơn hàng bám cuộn (sticky), thẻ chọn thanh toán nổi bật, số tiền canh thẳng hàng và tối ưu chạm Mobile.</p>
								</div>
								<label class="ssb-switch">
									<input type="checkbox" name="ssb[vnc_ui_decor_enabled]" value="1" <?php checked( ! empty( $s['vnc_ui_decor_enabled'] ) ); ?>>
									<span class="ssb-slider"></span>
								</label>
							</div>
							<div class="ssb-card-body">
								<div class="ssb-row">
									<div class="ssb-label">Màu chủ đạo thương hiệu</div>
									<div>
										<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
											<input type="color" name="ssb[vnc_ui_primary_color]" value="<?php echo esc_attr( (string) ( $s['vnc_ui_primary_color'] ?? '#00779e' ) ); ?>" style="width:44px;height:36px;padding:2px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;cursor:pointer;">
											<span class="ssb-desc" style="margin:0;">Dùng cho bước đang thực hiện, viền focus ô nhập liệu, thẻ phương thức thanh toán đang chọn và icon cam kết (mặc định xanh SumStore <code>#00779e</code>).</span>
										</div>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Màu nhấn nút Đặt hàng &amp; Tổng tiền</div>
									<div>
										<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
											<input type="color" name="ssb[vnc_ui_accent_color]" value="<?php echo esc_attr( (string) ( $s['vnc_ui_accent_color'] ?? '#d9381e' ) ); ?>" style="width:44px;height:36px;padding:2px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;cursor:pointer;">
											<span class="ssb-desc" style="margin:0;">Tập trung điểm nhìn duy nhất vào nút <strong>Đặt hàng</strong> và con số Tổng cộng giúp tăng tỷ lệ chốt đơn (mặc định đỏ cam thể thao <code>#d9381e</code>).</span>
										</div>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Thanh tiến trình 3 bước đặt hàng</div>
									<div>
										<label class="ssb-switch">
											<input type="checkbox" name="ssb[vnc_ui_show_steps]" value="1" <?php checked( ! empty( $s['vnc_ui_show_steps'] ) ); ?>>
											<span class="ssb-slider"></span>
											<span class="ssb-switch-text">Hiển thị thanh <strong>01. Giỏ hàng &rarr; 02. Thông tin &amp; Thanh toán &rarr; 03. Hoàn tất</strong> ở đầu trang</span>
										</label>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Dải cam kết uy tín dưới nút Đặt hàng</div>
									<div>
										<label class="ssb-switch">
											<input type="checkbox" name="ssb[vnc_ui_show_trust]" value="1" <?php checked( ! empty( $s['vnc_ui_show_trust'] ) ); ?>>
											<span class="ssb-slider"></span>
											<span class="ssb-switch-text">Hiển thị cam kết <strong>Kiểm tra hàng trước khi thanh toán &bull; Hỗ trợ đổi size &bull; Bảo mật 100%</strong></span>
										</label>
									</div>
								</div>
							</div>
						</div>

					</div>
					<?php endif; ?>

					<div class="ssb-footer-bar">
						<span style="font-size:13px;color:#64748b;">Mọi thiết lập được lưu gọn trong 1 hàng duy nhất <code>sumstore_core_settings</code> &bull; Lưu riêng mục <strong><?php echo esc_html( $current_meta['menu_title'] ); ?></strong>.</span>
						<button type="submit" class="ssb-save-btn">Lưu thay đổi mục này</button>
					</div>
				</form>
				<?php endif; ?>

				<?php if ( 'vncheckout' === $current_section ) : ?>
				<form method="post" action="" id="ssb-sync-vn-geo-form" style="display:none;">
					<?php wp_nonce_field( 'sumstore_cb_sync_vn_geo', 'ssb_vn_geo_nonce' ); ?>
					<input type="hidden" name="ssb_action" value="sync_vn_geo">
				</form>
				<?php endif; ?>

				<?php if ( 'thankyou' === $current_section ) : ?>
				<!-- FORM RIÊNG ĐỂ GỬI EMAIL TEST & ZALO ZNS TEST (KHÔNG LỒNG FORM) -->
				<form method="post" action="" id="ssb-test-email-form" style="display:none;">
					<?php wp_nonce_field( 'sumstore_cb_send_test_email', 'ssb_test_email_nonce' ); ?>
					<input type="hidden" name="ssb_action" value="send_test_email">
				</form>
				<form method="post" action="" id="ssb-refresh-zns-token-form" style="display:none;">
					<?php wp_nonce_field( 'sumstore_cb_refresh_zns', 'ssb_zns_refresh_nonce' ); ?>
					<input type="hidden" name="ssb_action" value="refresh_zns_token">
				</form>
				<form method="post" action="" id="ssb-test-zns-form" style="display:none;">
					<?php wp_nonce_field( 'sumstore_cb_send_test_zns', 'ssb_test_zns_nonce' ); ?>
					<input type="hidden" name="ssb_action" value="send_test_zns">
				</form>
				<?php endif; ?>

				<?php if ( 'backup' === $current_section ) : ?>
				<!-- ==================== MỤC 6: GITHUB AUTO-UPDATER & SAO LƯU JSON ==================== -->
				<div>

					<!-- 6.1 GitHub Auto-Updater -->
					<div class="ssb-card">
						<div class="ssb-card-head">
							<div>
								<h2>Cập nhật tự động 1-Click từ GitHub Releases (GitHub Auto-Updater)</h2>
								<p>Mỗi khi nâng cấp plugin và tạo Release mới trên GitHub, WordPress sẽ tự hiện thông báo cập nhật ngay trong mục Plugin &mdash; không cần tải file ZIP thủ công.</p>
							</div>
							<span style="font-size:12.5px;font-weight:700;color:#0f172a;background:#e2e8f0;padding:5px 11px;border-radius:6px;">Hiện tại: v<?php echo esc_html( self::VERSION ); ?></span>
						</div>
						<div class="ssb-card-body">
							<form method="post" action="">
								<?php wp_nonce_field( 'sumstore_cb_save_github', 'ssb_gh_nonce' ); ?>
								<input type="hidden" name="ssb_action" value="save_github_settings">

								<div class="ssb-row">
									<div class="ssb-label">Bật cập nhật từ GitHub</div>
									<div>
										<label class="ssb-switch">
											<input type="checkbox" name="ssb_gh[gh_updater_enabled]" value="1" <?php checked( ! empty( $s['gh_updater_enabled'] ) ); ?>>
											<span class="ssb-slider"></span>
											<span class="ssb-switch-text">Tự động kiểm tra GitHub Releases mỗi 12 giờ (lưu cache Transient, 0 ảnh hưởng tốc độ web)</span>
										</label>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">GitHub Repository</div>
									<div>
										<input type="text" class="ssb-input" style="max-width:440px;" name="ssb_gh[gh_repo]" value="<?php echo esc_attr( (string) ( $s['gh_repo'] ?? '' ) ); ?>" placeholder="vd: sumstore-vn/sumstore-core-booster">
										<p class="ssb-desc">Nhập dạng <code>username/ten-repo</code> hoặc dán thẳng đường dẫn <code>https://github.com/username/ten-repo</code>.</p>
									</div>
								</div>

								<div class="ssb-row">
									<div class="ssb-label">Personal Access Token (Tùy chọn)</div>
									<div>
										<input type="password" class="ssb-input" style="max-width:440px;" name="ssb_gh[gh_token]" value="<?php echo esc_attr( (string) ( $s['gh_token'] ?? '' ) ); ?>" autocomplete="new-password" placeholder="ghp_xxxxxxxxxxxx (Bỏ trống nếu repo là Public)">
										<p class="ssb-desc">Chỉ cần nhập nếu kho GitHub của bạn để chế độ <strong>Private</strong> (cần quyền đọc <code>Contents: Read-only</code>). Token được ẩn tự động khi xuất file sao lưu JSON.</p>
									</div>
								</div>

								<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;padding-top:16px;margin-top:8px;border-top:1px solid #f1f5f9;">
									<button type="submit" class="ssb-save-btn">Lưu cấu hình GitHub</button>
									<span style="font-size:12.5px;color:#64748b;">
										<?php if ( is_array( $gh_latest ) && ! empty( $gh_latest['version'] ) ) : ?>
											Bản GitHub mới nhất đã kiểm tra: <strong>v<?php echo esc_html( (string) $gh_latest['version'] ); ?></strong>
											<?php if ( version_compare( (string) $gh_latest['version'], self::VERSION, '>' ) ) : ?>
												&mdash; <a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>" style="color:#00779e;font-weight:700;">Cập nhật ngay &rarr;</a>
											<?php else : ?>
												(Đã mới nhất)
											<?php endif; ?>
										<?php else : ?>
											Chưa có dữ liệu kiểm tra GitHub Release trong cache.
										<?php endif; ?>
									</span>
								</div>
							</form>

							<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-top:14px;padding:13px 16px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:9px;">
								<div style="font-size:12.5px;color:#334155;line-height:1.55;">
									<strong>Quy trình cập nhật 3 bước:</strong>
									1) Upload file <code>sumstore-core-booster.php</code> mới (đã tăng dòng <code>Version</code>) lên GitHub &rarr;
									2) Bấm <strong>Releases &rarr; Create a new release</strong> với Tag mới (vd <code>v1.4.0</code>) &rarr;
									3) Bấm nút bên phải hoặc vào <strong>Plugin &rarr; Cập nhật ngay</strong>.
								</div>
								<form method="post" action="" style="margin:0;">
									<?php wp_nonce_field( 'sumstore_cb_check_github', 'ssb_gh_check_nonce' ); ?>
									<input type="hidden" name="ssb_action" value="check_github_update">
									<button type="submit" class="ssb-btn-secondary">Kiểm tra cập nhật ngay</button>
								</form>
							</div>
						</div>
					</div>

					<div class="ssb-backup-grid">
						<!-- Xuất JSON & Khôi phục mặc định -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>Xuất cấu hình (.json)</h2>
									<p>Tải xuống bản sao lưu toàn bộ cấu hình plugin trước khi cập nhật hoặc chuyển site.</p>
								</div>
							</div>
							<div class="ssb-card-body">
								<form method="post" action="" style="margin-bottom:24px;">
									<?php wp_nonce_field( 'sumstore_cb_export_json', 'ssb_export_nonce' ); ?>
									<input type="hidden" name="ssb_action" value="export_json">
									<button type="submit" class="ssb-save-btn">Tải xuống file cấu hình .json</button>
								</form>

								<div style="padding-top:18px;border-top:1px solid #e2e8f0;">
									<h3 style="margin:0 0 6px;font-size:14.5px;color:#991b1b;">Khôi phục mặc định an toàn</h3>
									<p class="ssb-desc" style="margin:0 0 12px;">Đưa toàn bộ các tab cài đặt về trạng thái tiêu chuẩn ban đầu của SumStore Core Booster.</p>
									<form method="post" action="" id="ssb-reset-form">
										<?php wp_nonce_field( 'sumstore_cb_reset_defaults', 'ssb_reset_nonce' ); ?>
										<input type="hidden" name="ssb_action" value="reset_defaults">
										<button type="submit" class="ssb-btn-danger">Khôi phục cài đặt mặc định</button>
									</form>
								</div>
							</div>
						</div>

						<!-- Nhập JSON -->
						<div class="ssb-card">
							<div class="ssb-card-head">
								<div>
									<h2>Nhập cấu hình (.json)</h2>
									<p>Chọn file <code>.json</code> từ máy tính hoặc dán trực tiếp nội dung JSON vào ô bên dưới.</p>
								</div>
							</div>
							<div class="ssb-card-body">
								<form method="post" action="" enctype="multipart/form-data">
									<?php wp_nonce_field( 'sumstore_cb_import_json', 'ssb_import_nonce' ); ?>
									<input type="hidden" name="ssb_action" value="import_json">

									<div style="margin-bottom:12px;">
										<label style="display:block;font-weight:600;font-size:13px;margin-bottom:6px;">Tải lên file .json:</label>
										<input type="file" name="ssb_import_file" accept=".json,application/json">
									</div>

									<div style="margin-bottom:14px;">
										<label style="display:block;font-weight:600;font-size:13px;margin-bottom:6px;">Hoặc dán chuỗi JSON cấu hình:</label>
										<textarea class="ssb-code-area" style="min-height:140px;" name="ssb_import_json" spellcheck="false" placeholder='{"settings": { ... }}'></textarea>
									</div>

									<button type="submit" class="ssb-btn-secondary">Nhập &amp; Áp dụng cấu hình</button>
								</form>
							</div>
						</div>
					</div>
				</div>
				<?php endif; ?>

				<script>
				(function(){
					var presets = <?php echo wp_json_encode( $presets ); ?>;
					var mainForm = document.getElementById('ssb-main-form');
					var topSaveBtn = document.getElementById('ssb-top-save-btn');

					if (topSaveBtn && mainForm) {
						topSaveBtn.addEventListener('click', function(){
							mainForm.submit();
						});
					}

					var resetForm = document.getElementById('ssb-reset-form');
					if (resetForm) {
						resetForm.addEventListener('submit', function(e){
							if (!window.confirm('Bạn có chắc chắn muốn khôi phục toàn bộ cấu hình SumStore Core Booster về mặc định không?')) {
								e.preventDefault();
							}
						});
					}

					// Chiều rộng tùy chỉnh TOC.
					var widthMode = document.getElementById('ssb-toc-width-mode');
					var widthCustomWrap = document.getElementById('ssb-toc-width-custom-wrap');
					if (widthMode && widthCustomWrap) {
						widthMode.addEventListener('change', function(){
							widthCustomWrap.style.display = (this.value === 'custom') ? '' : 'none';
						});
					}

					// Preset màu sắc & Live Preview TOC.
					var presetSelect = document.getElementById('ssb-toc-preset-select');
					var colorPickers = document.querySelectorAll('.ssb-toc-color-picker');
					var prevBox = document.getElementById('ssb-toc-live-preview');
					var prevTitleWrap = document.getElementById('ssb-prev-title-wrap');
					var prevTitleText = document.getElementById('ssb-prev-title-text');
					var prevIcon = document.getElementById('ssb-prev-icon');
					var prevToggle = document.getElementById('ssb-prev-toggle');
					var prevBody = document.getElementById('ssb-prev-body');
					var prevLinks = document.querySelectorAll('.ssb-prev-link');

					var titleInput = document.getElementById('ssb-toc-title-input');
					var iconInput = document.getElementById('ssb-toc-icon-input');
					var toggleInput = document.getElementById('ssb-toc-toggle-input');
					var numberingInput = document.getElementById('ssb-toc-numbering-input');
					var radiusInput = document.getElementById('ssb-toc-radius-input');
					var sizeInput = document.getElementById('ssb-toc-size-input');

					function getColorVal(role) {
						var el = document.getElementById('ssb-color-' + role);
						return el ? el.value : '#000000';
					}

					function updatePreview() {
						if (!prevBox) return;
						var bg = getColorVal('bg');
						var border = getColorVal('border');
						var title = getColorVal('title');
						var link = getColorVal('link');
						var hover = getColorVal('hover');

						prevBox.style.background = bg;
						prevBox.style.borderColor = border;
						prevBox.style.borderRadius = (parseInt(radiusInput ? radiusInput.value : 8, 10) || 0) + 'px';
						if (sizeInput && sizeInput.value.trim()) {
							prevBox.style.fontSize = sizeInput.value.trim();
						}
						if (prevBody) prevBody.style.borderTopColor = border;
						if (prevTitleWrap) prevTitleWrap.style.color = title;
						if (prevTitleText && titleInput) prevTitleText.textContent = titleInput.value || 'Nội dung chính';
						if (prevIcon && iconInput) prevIcon.style.display = iconInput.checked ? 'inline-block' : 'none';
						if (prevToggle && toggleInput) {
							prevToggle.style.display = toggleInput.checked ? 'inline' : 'none';
							prevToggle.style.color = link;
						}
						for (var k = 0; k < prevLinks.length; k++) {
							prevLinks[k].style.color = link;
							prevLinks[k].setAttribute('data-hover', hover);
							prevLinks[k].setAttribute('data-base', link);
						}

						var numMode = numberingInput ? numberingInput.value : 'hierarchical';
						var n1 = prevBox.querySelector('.ssb-prev-n1');
						var n2 = prevBox.querySelector('.ssb-prev-n2');
						var n3 = prevBox.querySelector('.ssb-prev-n3');
						if (n1 && n2 && n3) {
							if (numMode === 'hierarchical') {
								n1.textContent = '1. '; n2.textContent = '1.1. '; n3.textContent = '2. ';
							} else if (numMode === 'decimal') {
								n1.textContent = '1. '; n2.textContent = '2. '; n3.textContent = '3. ';
							} else if (numMode === 'disc') {
								n1.textContent = '• '; n2.textContent = '◦ '; n3.textContent = '• ';
							} else {
								n1.textContent = ''; n2.textContent = ''; n3.textContent = '';
							}
						}
					}

					for (var k = 0; k < prevLinks.length; k++) {
						prevLinks[k].addEventListener('mouseenter', function(){
							this.style.color = this.getAttribute('data-hover') || '#0284c7';
						});
						prevLinks[k].addEventListener('mouseleave', function(){
							this.style.color = this.getAttribute('data-base') || '#334155';
						});
					}

					if (presetSelect) {
						presetSelect.addEventListener('change', function(){
							var key = this.value;
							if (key !== 'custom' && presets[key]) {
								var roles = ['bg', 'border', 'title', 'link', 'hover'];
								for (var r = 0; r < roles.length; r++) {
									var role = roles[r];
									var picker = document.getElementById('ssb-color-' + role);
									if (picker && presets[key][role]) {
										picker.value = presets[key][role];
										var hexSpan = picker.parentNode.querySelector('.ssb-color-hex');
										if (hexSpan) hexSpan.textContent = presets[key][role].toUpperCase();
									}
								}
								updatePreview();
							}
						});
					}

					for (var c = 0; c < colorPickers.length; c++) {
						colorPickers[c].addEventListener('input', function(){
							var hexSpan = this.parentNode.querySelector('.ssb-color-hex');
							if (hexSpan) hexSpan.textContent = this.value.toUpperCase();
							if (presetSelect) presetSelect.value = 'custom';
							updatePreview();
						});
					}

					var tyColorPickers = document.querySelectorAll('.ssb-ty-color-picker, .ssb-sw-color-picker');
					for (var tc = 0; tc < tyColorPickers.length; tc++) {
						tyColorPickers[tc].addEventListener('input', function(){
							var hexSpan = this.parentNode.querySelector('.ssb-color-hex');
							if (hexSpan) hexSpan.textContent = this.value.toUpperCase();
						});
					}

					[titleInput, iconInput, toggleInput, numberingInput, radiusInput, sizeInput].forEach(function(el){
						if (el) {
							el.addEventListener('input', updatePreview);
							el.addEventListener('change', updatePreview);
						}
					});

					updatePreview();
				})();
				</script>
			</div>
			<?php
		}
	}

	SumStore_Core_Booster::get_instance();
}

/* ============================================================================
 * MODULE TÍCH HỢP NGUYÊN BẢN 100%: SUMSTORE LIGHT SWATCHES PRO v3.4.0
 * (Giữ nguyên 100% mã nguồn, CSS, JS, cấu hình & dữ liệu ảnh biến thể gốc —
 *  chỉ gắn menu quản trị vào dưới SumStore Core -> Biến thể Swatches Pro)
 * ============================================================================ */
if ( ! class_exists( 'SumStore_Core_Swatches_Pro' ) ) {
class SumStore_Core_Swatches_Pro {
    private $settings;
    private $opt_key = 'ss_swatches_pro_settings';
    private $product_meta_key = '_ss_product_color_images';
    private $cache_ver = 'v344_';
    private $rendered_loop_ids = array();

    public function __construct() {
        $this->settings = wp_parse_args(get_option($this->opt_key, array()), $this->get_defaults());


        add_action('admin_menu', array($this, 'register_admin_menu'), 15);
        add_action('admin_init', array($this, 'register_settings_init'));
        add_action('admin_init', array($this, 'handle_admin_quick_actions'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));

        add_filter('woocommerce_product_data_tabs', array($this, 'add_product_swatch_tab'));
        add_action('woocommerce_product_data_panels', array($this, 'render_product_swatch_panel'));
        add_action('woocommerce_process_product_meta', array($this, 'save_product_swatch_panel'));
        add_action('wp_ajax_ss_reload_swatch_panel', array($this, 'ajax_reload_swatch_panel'));

        add_filter('product_attributes_type_selector', array($this, 'add_attribute_types'));
        add_action('admin_init', array($this, 'init_attribute_term_hooks'));

        add_action('woocommerce_update_product', array($this, 'clear_product_swatch_cache'));
        add_action('save_post_product', array($this, 'clear_product_swatch_cache'));
        add_action('woocommerce_save_product_variation', array($this, 'clear_variation_parent_cache'), 10, 2);
        add_action('woocommerce_variation_set_stock', array($this, 'clear_stock_cache'));

        if (!is_admin() || wp_doing_ajax()) {
            if ($this->settings['enable_product'] === '1') {
                add_filter('woocommerce_dropdown_variation_attribute_options_html', array($this, 'render_single_swatches'), 999, 2);
                add_filter('woocommerce_ajax_variation_threshold', function() { return 150; }, 999, 2);
            }
            if ($this->settings['enable_archive'] === '1') {
                $this->hook_archive_position();
            }
            add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_assets'));
            // Nạp bộ đổi ảnh Danh mục bằng Vanilla JS thuần ở Footer để chạy 100% bất chấp LiteSpeed trì hoãn jQuery
            add_action('wp_footer', array($this, 'print_archive_vanilla_script'), 99);
        }
    }

    public function get_defaults() {
        return array(
            'enable_product'         => '1',
            'enable_archive'         => '1',
            'auto_convert_button'    => '1',
            'show_selected_label'    => '1',
            'clear_on_reselect'      => '1',
            'generate_variation_url' => '0',
            'hover_swap_single'      => '0',
            'outofstock_behavior'    => 'cross',
            'swatch_display_mode'    => 'image_box',
            'image_shape'            => 'rounded',
            'button_shape'           => 'rounded',
            'active_effect'          => 'shopee_tick',
            'primary_color'          => '#EA580C',
            'active_bg_color'        => '#FFF7ED',
            'border_color'           => '#CBD5E1',
            'tooltip_mode'           => 'image_text',
            'img_box_width'          => 50,
            'img_box_height'         => 60,
            'color_box_size'         => 36,
            'btn_height'             => 36,
            'btn_font_size'          => 13,
            'swatch_gap'             => 8,
            'single_align'           => 'left',
            'single_max_items'       => 0,
            'archive_position'       => 'after_price',
            'archive_align'          => 'auto',
            'archive_style'          => 'image_first',
            'archive_shape'          => 'rounded',
            'archive_width'          => 28,
            'archive_height'         => 34,
            'archive_dot_size'       => 20,
            'archive_limit'          => 5,
            'archive_trigger'        => 'hover_click',
            'archive_attribute'      => '',
        );
    }

    private function hook_archive_position() {
        $pos = $this->settings['archive_position'];
        if ($pos === 'before_title') {
            add_action('woocommerce_shop_loop_item_title', array($this, 'render_archive_swatches'), 1);
        } elseif ($pos === 'after_title') {
            add_action('woocommerce_shop_loop_item_title', array($this, 'render_archive_swatches'), 99);
        } else {
            add_action('woocommerce_after_shop_loop_item_title', array($this, 'render_archive_swatches'), 99);
            add_action('flatsome_product_box_after', array($this, 'render_archive_swatches'), 15);
            add_action('woocommerce_after_shop_loop_item', array($this, 'render_archive_swatches'), 5);
        }
    }

    public function add_plugin_action_links($links) {
        $settings_url = admin_url('admin.php?page=ss-swatches-pro');
        $purge_url    = wp_nonce_url(admin_url('admin.php?page=ss-swatches-pro&ss_action=purge_cache'), 'ss_quick_action');
        $custom = array(
            '<a href="' . esc_url($settings_url) . '" style="font-weight:700;color:#EA580C;">Cài đặt</a>',
            '<a href="' . esc_url($purge_url) . '">Xóa Cache</a>',
        );
        return array_merge($custom, $links);
    }

    public function handle_admin_quick_actions() {
        if (!isset($_GET['page']) || $_GET['page'] !== 'ss-swatches-pro' || empty($_GET['ss_action'])) return;
        if (!current_user_can('manage_woocommerce') || !check_admin_referer('ss_quick_action')) return;

        if ($_GET['ss_action'] === 'purge_cache') {
            $this->purge_all_swatch_caches();
            wp_safe_redirect(admin_url('admin.php?page=ss-swatches-pro&ss_msg=purged'));
            exit;
        }
        if ($_GET['ss_action'] === 'reset_defaults') {
            update_option($this->opt_key, $this->get_defaults());
            $this->purge_all_swatch_caches();
            wp_safe_redirect(admin_url('admin.php?page=ss-swatches-pro&ss_msg=reset'));
            exit;
        }
    }

    public function purge_all_swatch_caches() {
        global $wpdb;
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_ss_arch_%' OR option_name LIKE '_transient_timeout_ss_arch_%'");
        if (function_exists('wp_cache_flush')) wp_cache_flush();
    }

    public function clear_product_swatch_cache($product_id) {
        delete_transient('ss_arch_' . $this->cache_ver . intval($product_id));
    }
    public function clear_variation_parent_cache($variation_id, $i = 0) {
        $pid = wp_get_post_parent_id($variation_id);
        if ($pid) $this->clear_product_swatch_cache($pid);
    }
    public function clear_stock_cache($variation) {
        if (is_object($variation) && method_exists($variation, 'get_parent_id')) {
            $this->clear_product_swatch_cache($variation->get_parent_id());
        }
    }

    /* =========================================================================
       ĐỌC DỮ LIỆU ẢNH SẢN PHẨM MỚI & KẾ THỪA GETWOOPLUGINS PRO
       ========================================================================= */
    private function get_saved_product_swatch_images($product_id) {
        $map = array();

        $own_data = get_post_meta($product_id, $this->product_meta_key, true);
        if (is_array($own_data)) {
            $this->extract_images_recursive($own_data, $map);
        }

        $legacy_keys = array(
            '_wvs_product_attributes', 'wvs_product_attributes',
            'woo_variation_swatches_product_settings', '_woo_variation_swatches_product_settings',
            '_wvs_pro_swatch_option', 'wvs_pro_swatch_option',
            'swatch_type_options', '_swatch_type_options',
            '_ux_product_swatches', '_ss_color_images', '_ss_swatch_images', '_sumstore_color_images'
        );
        foreach ($legacy_keys as $lkey) {
            $raw = get_post_meta($product_id, $lkey, true);
            if (!empty($raw) && is_array($raw)) {
                $this->extract_images_recursive($raw, $map);
            }
        }

        if (empty($map)) {
            $all_pm = get_post_meta($product_id);
            if (is_array($all_pm)) {
                foreach ($all_pm as $mk => $mvals) {
                    if (
                        stripos($mk, 'swatch') !== false ||
                        stripos($mk, 'wvs') !== false ||
                        stripos($mk, 'color_img') !== false ||
                        stripos($mk, 'color_image') !== false ||
                        stripos($mk, 'variation_img') !== false
                    ) {
                        $unser = maybe_unserialize($mvals[0]);
                        if (is_array($unser)) $this->extract_images_recursive($unser, $map);
                    }
                }
            }
        }
        return $map;
    }

    private function register_resolved_image_key(&$map, $key, $img_id) {
        $id = intval($img_id);
        if ($id <= 0 || $key === '') return;
        $k_str = (string)$key;
        $k_low = mb_strtolower(trim(rawurldecode($k_str)), 'UTF-8');
        $k_san = sanitize_title($k_str);
        foreach (array($k_str, $k_low, $k_san) as $ck) {
            if ($ck !== '' && !isset($map[$ck])) $map[$ck] = $id;
        }
        if (is_numeric($k_str)) {
            $term_obj = get_term(intval($k_str));
            if ($term_obj && !is_wp_error($term_obj)) {
                if (!isset($map[$term_obj->slug])) $map[$term_obj->slug] = $id;
                if (!isset($map[md5($term_obj->slug)])) $map[md5($term_obj->slug)] = $id;
            }
        }
    }

    private function extract_images_recursive($arr, &$map, $parent_key = '') {
        if (!is_array($arr)) return;
        foreach (array('image_id', 'product_attribute_image', 'image', 'thumb_id', 'attachment_id', 'ux_image') as $ik) {
            if (isset($arr[$ik]) && $parent_key !== '') {
                $val = $arr[$ik];
                $id  = 0;
                if (is_numeric($val) && intval($val) > 0) {
                    $id = intval($val);
                } elseif (is_string($val) && strpos($val, 'http') === 0 && function_exists('attachment_url_to_postid')) {
                    $id = intval(attachment_url_to_postid($val));
                }
                if ($id > 0) {
                    $this->register_resolved_image_key($map, $parent_key, $id);
                }
            }
        }
        foreach ($arr as $k => $v) {
            if (is_array($v)) {
                $next_parent = ($k === 'terms' || $k === 'attributes') ? $parent_key : (string)$k;
                $this->extract_images_recursive($v, $map, $next_parent);
            } elseif (is_numeric($v) && intval($v) > 0 && is_string($k) && !in_array($k, array('image_id', 'product_attribute_image', 'image', 'thumb_id', 'attachment_id', 'ux_image', 'size', 'width', 'height', 'show_tooltip', 'type'), true)) {
                $cand_id = intval($v);
                if (get_post_type($cand_id) === 'attachment') {
                    $this->register_resolved_image_key($map, $k, $cand_id);
                }
            } elseif (is_string($v) && strpos($v, 'http') === 0 && is_string($k) && function_exists('attachment_url_to_postid')) {
                $cand_id = intval(attachment_url_to_postid($v));
                if ($cand_id > 0) {
                    $this->register_resolved_image_key($map, $k, $cand_id);
                }
            }
        }
    }

    private function get_gallery_matched_images($product, $options_info) {
        $map = array();
        if (!$product || !is_object($product) || empty($options_info)) return $map;

        $att_ids = array();
        if (method_exists($product, 'get_gallery_image_ids')) {
            foreach ((array)$product->get_gallery_image_ids() as $gid) {
                $gid = intval($gid);
                if ($gid > 0) $att_ids[] = $gid;
            }
        }
        if (method_exists($product, 'get_image_id')) {
            $feat_id = intval($product->get_image_id());
            if ($feat_id > 0) $att_ids[] = $feat_id;
        }
        $att_ids = array_values(array_unique($att_ids));
        if (empty($att_ids)) return $map;

        // Chuẩn hóa tên file, tiêu đề và alt của từng ảnh trong thư viện sản phẩm
        $haystacks = array();
        foreach ($att_ids as $aid) {
            $file_path = get_attached_file($aid);
            $fname     = $file_path ? pathinfo(basename($file_path), PATHINFO_FILENAME) : '';
            if ($fname === '') {
                $url = wp_get_attachment_url($aid);
                if ($url) $fname = pathinfo(basename(parse_url($url, PHP_URL_PATH)), PATHINFO_FILENAME);
            }
            $fname = preg_replace('/-\d+x\d+$/', '', (string)$fname);
            $title = get_the_title($aid);
            $alt   = get_post_meta($aid, '_wp_attachment_image_alt', true);

            $fn_norm  = trim(preg_replace('/[^a-z0-9]+/', ' ', $this->normalize_vn($fname)));
            $all_norm = trim(preg_replace('/[^a-z0-9]+/', ' ', $this->normalize_vn($fname . ' ' . $title . ' ' . $alt)));

            $haystacks[$aid] = array(
                'fn'  => $fn_norm,
                'all' => $all_norm,
            );
        }

        // Sắp xếp màu dài nhất trước (vd: "xanh ngoc", "xanh dam", "xanh ya" trước "xanh", "trang")
        $sorted_opts = array();
        foreach ($options_info as $oi) {
            $slug  = isset($oi['slug']) ? (string)$oi['slug'] : '';
            $label = isset($oi['label']) ? (string)$oi['label'] : $slug;
            $phrase = trim(preg_replace('/[^a-z0-9]+/', ' ', $this->normalize_vn($label)));
            if ($phrase === '') $phrase = trim(preg_replace('/[^a-z0-9]+/', ' ', $this->normalize_vn($slug)));
            if ($phrase === '') continue;
            $sorted_opts[] = array(
                'slug'   => $slug,
                'label'  => $label,
                'phrase' => $phrase,
                'len'    => strlen($phrase),
            );
        }
        usort($sorted_opts, function($a, $b) { return $b['len'] <=> $a['len']; });

        $used_aids = array();
        $distinctive_sub = array('ya', 'ngoc', 'bich', 'than', 'chuoi', 'reu', 'sen', 'dong', 'vit', 'bac', 'kem', 'be', 'tim', 'cam', 'vang', 'xam', 'ghi', 'nau', 'hong', 'den', 'do', 'trang');

        foreach ($sorted_opts as $opt) {
            $phrase  = $opt['phrase'];
            $tokens  = array_values(array_filter(explode(' ', $phrase)));
            $best_id = 0;
            $best_sc = -1;

            foreach ($haystacks as $aid => $hs) {
                $sc = 0;
                $re_full = '/(?:^| )' . preg_quote($phrase, '/') . '(?:$| )/';
                if ($hs['fn'] !== '' && preg_match($re_full, $hs['fn'])) {
                    $sc = 100;
                    // Ưu tiên tên file kết thúc đúng bằng tên màu (vd: reaper-trang hơn reaper-ya-trang)
                    if (preg_match('/(?:^| )' . preg_quote($phrase, '/') . '$/', $hs['fn'])) $sc += 25;
                } elseif ($hs['all'] !== '' && preg_match($re_full, $hs['all'])) {
                    $sc = 70;
                } elseif (count($tokens) >= 2 && $tokens[0] === 'xanh') {
                    // Hỗ trợ tên file viết tắt bỏ chữ "xanh" (vd: "Reaper-ya-trang" cho màu "Xanh Ya")
                    $sub = implode(' ', array_slice($tokens, 1));
                    if (in_array($sub, $distinctive_sub, true) || strlen($sub) >= 3) {
                        $re_sub = '/(?:^| )' . preg_quote($sub, '/') . '(?:$| )/';
                        if ($hs['fn'] !== '' && preg_match($re_sub, $hs['fn'])) {
                            $sc = 60;
                        } elseif ($hs['all'] !== '' && preg_match($re_sub, $hs['all'])) {
                            $sc = 45;
                        }
                    }
                }

                if ($sc <= 0) continue;
                if (!isset($used_aids[$aid])) $sc += 40;
                if ($sc > $best_sc) {
                    $best_sc = $sc;
                    $best_id = $aid;
                }
            }

            if ($best_id > 0) {
                $used_aids[$best_id] = true;
                $this->register_resolved_image_key($map, $opt['slug'], $best_id);
                $this->register_resolved_image_key($map, $opt['label'], $best_id);
            }
        }

        return $map;
    }

    private function resolve_option_image_id($product, $attribute, $slug_or_val, $term_id = 0, $product_img_map = array(), $var_img_map = array(), $gallery_img_map = array()) {
        $slug_str = (string)$slug_or_val;
        $slug_low = mb_strtolower(trim(rawurldecode($slug_str)), 'UTF-8');
        $san_slug = sanitize_title($slug_str);
        $candidates = array($slug_str, $slug_low, $san_slug, md5($slug_str), md5($san_slug));
        if ($term_id > 0) array_unshift($candidates, (string)$term_id);

        foreach ($candidates as $ck) {
            if ($ck !== '' && isset($product_img_map[$ck]) && intval($product_img_map[$ck]) > 0) {
                return intval($product_img_map[$ck]);
            }
        }
        foreach ($candidates as $ck) {
            if ($ck !== '' && isset($var_img_map[$ck]) && intval($var_img_map[$ck]) > 0) {
                return intval($var_img_map[$ck]);
            }
        }
        foreach ($candidates as $ck) {
            if ($ck !== '' && isset($gallery_img_map[$ck]) && intval($gallery_img_map[$ck]) > 0) {
                return intval($gallery_img_map[$ck]);
            }
        }
        if ($term_id > 0) {
            foreach (array('product_attribute_image', 'ux_image', 'image', 'thumbnail_id') as $tk) {
                $tid = intval(get_term_meta($term_id, $tk, true));
                if ($tid > 0) return $tid;
            }
        }
        return 0;
    }

    /* =========================================================================
       NHẬN DIỆN THUỘC TÍNH MÀU & MÀU DỰ PHÒNG
       ========================================================================= */
    private function normalize_vn($str) {
        $str = mb_strtolower((string)$str, 'UTF-8');
        $str = preg_replace('/(à|á|ạ|ả|ã|â|ầ|ấ|ậ|ẩ|ẫ|ă|ằ|ắ|ặ|ẳ|ẵ)/u', 'a', $str);
        $str = preg_replace('/(è|é|ẹ|ẻ|ẽ|ê|ề|ế|ệ|ể|ễ)/u', 'e', $str);
        $str = preg_replace('/(ì|í|ị|ỉ|ĩ)/u', 'i', $str);
        $str = preg_replace('/(ò|ó|ọ|ỏ|õ|ô|ồ|ố|ộ|ổ|ỗ|ơ|ờ|ớ|ợ|ở|ỡ)/u', 'o', $str);
        $str = preg_replace('/(ù|ú|ụ|ủ|ũ|ư|ừ|ứ|ự|ử|ữ)/u', 'u', $str);
        $str = preg_replace('/(ỳ|ý|ỵ|ỷ|ỹ)/u', 'y', $str);
        $str = preg_replace('/(đ)/u', 'd', $str);
        return $str;
    }

    private function is_color_or_visual_attribute($attr_name) {
        global $wpdb;
        if (strpos($attr_name, 'pa_') === 0) {
            $short = substr($attr_name, 3);
            $type = $wpdb->get_var($wpdb->prepare("SELECT attribute_type FROM {$wpdb->prefix}woocommerce_attribute_taxonomies WHERE attribute_name = %s", $short));
            if (in_array($type, array('color', 'image', 'ux_color', 'ux_image'), true)) return true;
        }
        $clean = $this->normalize_vn(urldecode($attr_name));
        if (strpos($clean, 'size') !== false || strpos($clean, 'kich') !== false) return false;
        foreach (array('mau', 'color', 'colour', 'phan-loai', 'phan loai', 'kieu') as $kw) {
            if (strpos($clean, $kw) !== false) return true;
        }
        return false;
    }

    private function get_variation_own_images($product, $attribute) {
        $map = array();
        if (!$product || !$product->is_type('variable')) return $map;
        $wc_key     = wc_variation_attribute_name($attribute);
        $wc_key_low = strtolower($wc_key);
        $attr_san   = sanitize_title($attribute);
        foreach ($product->get_children() as $vid) {
            $v_obj = wc_get_product($vid);
            if (!$v_obj) continue;
            $v_attrs = $v_obj->get_variation_attributes();
            $val = isset($v_attrs[$wc_key]) ? $v_attrs[$wc_key] : '';
            if ($val === '' && is_array($v_attrs)) {
                foreach ($v_attrs as $vk => $vv) {
                    $vkl = strtolower((string)$vk);
                    if ($vkl === $wc_key_low || ($attr_san !== '' && strpos($vkl, $attr_san) !== false)) {
                        $val = (string)$vv;
                        break;
                    }
                }
            }
            if ($val === '') continue;
            $own_id = intval($v_obj->get_image_id('edit'));
            if ($own_id <= 0) {
                $own_id = intval(get_post_meta($vid, '_thumbnail_id', true));
            }
            if ($own_id > 0) {
                $this->register_resolved_image_key($map, $val, $own_id);
            }
        }
        return $map;
    }

    private function get_fallback_color($term_id, $label) {
        if ($term_id) {
            $c1 = '';
            foreach (array('product_attribute_color', 'ux_color', 'color') as $ck) {
                $c = get_term_meta($term_id, $ck, true);
                if ($c && strpos(trim($c), '#') === 0) { $c1 = trim($c); break; }
            }
            if ($c1) {
                $c2 = get_term_meta($term_id, 'secondary_color', true);
                $is_dual = get_term_meta($term_id, 'is_dual_color', true);
                return ($is_dual && $c2) ? ('linear-gradient(135deg,' . $c1 . ' 50%,' . trim($c2) . ' 50%)') : $c1;
            }
        }
        $s = trim(preg_replace('/[^a-z0-9]+/', ' ', $this->normalize_vn($label)));
        $dual = array(
            'trang do'=>'linear-gradient(135deg,#FFF 50%,#EF4444 50%)',
            'trang bich'=>'linear-gradient(135deg,#FFF 50%,#1D4ED8 50%)',
            'trang den'=>'linear-gradient(135deg,#FFF 50%,#111827 50%)',
            'xanh den'=>'#172554',
        );
        foreach ($dual as $k => $v) { if (strpos($s, $k) !== false) return $v; }

        $map = array(
            'xanh chuoi'=>'#84CC16','xanh ngoc'=>'#14B8A6','xanh ya'=>'#0284C7','xanh da'=>'#38BDF8',
            'xanh duong'=>'#2563EB','xanh bich'=>'#1D4ED8','xanh than'=>'#1E3A8A','xanh dam'=>'#1E3A8A','xanh la'=>'#16A34A',
            'xanh reu'=>'#4D7C0F','co vit'=>'#0F766E','do do'=>'#881337','hong sen'=>'#DB2777',
            'vang dong'=>'#CA8A04','kem'=>'#F5F5DC','be'=>'#E7E5E4','cam'=>'#F97316','den'=>'#111827',
            'do'=>'#EF4444','tim'=>'#7C3AED','trang'=>'#FFFFFF','vang'=>'#FACC15','xam'=>'#94A3B8',
            'ghi'=>'#9CA3AF','hong'=>'#EC4899','nau'=>'#78350F','bac'=>'#CBD5E1','xanh'=>'#2563EB'
        );
        foreach ($map as $k => $hex) {
            if ($s === $k || strpos($s, $k) !== false) return $hex;
        }
        return '';
    }

    /* =========================================================================
       FRONTEND: RENDER TRANG CHI TIẾT SẢN PHẨM & TRANG DANH MỤC
       ========================================================================= */
    public function render_single_swatches($html, $args) {
        $product   = $args['product'];
        $attribute = $args['attribute'];
        $options   = $args['options'];

        if (empty($options) || !$product) return $html;

        $is_visual = $this->is_color_or_visual_attribute($attribute);
        if (!$is_visual && $this->settings['auto_convert_button'] !== '1') {
            return $html;
        }

        $prod_img_map = $is_visual ? $this->get_saved_product_swatch_images($product->get_id()) : array();
        $var_img_map  = $is_visual ? $this->get_variation_own_images($product, $attribute) : array();

        $attr_input_name = !empty($args['name']) ? $args['name'] : wc_variation_attribute_name($attribute);
        if (preg_match('/\bname=["\']([^"\']+)["\']/i', (string)$html, $ss_name_m)) {
            $attr_input_name = $ss_name_m[1];
        }
        $max_items = intval($this->settings['single_max_items']);
        $align_cls = ($this->settings['single_align'] === 'center') ? ' ss-align-center' : '';

        $buttons = array();
        if (taxonomy_exists($attribute)) {
            $terms = wc_get_product_terms($product->get_id(), $attribute, array('fields' => 'all'));
            $gal_opts = array();
            if ($is_visual) {
                foreach ($terms as $t) {
                    if (in_array($t->slug, $options, true)) {
                        $gal_opts[] = array('slug' => $t->slug, 'label' => $t->name);
                    }
                }
            }
            $gal_img_map = ($is_visual && !empty($gal_opts)) ? $this->get_gallery_matched_images($product, $gal_opts) : array();
            foreach ($terms as $term) {
                if (!in_array($term->slug, $options, true)) continue;
                $img_id = $is_visual ? $this->resolve_option_image_id($product, $attribute, $term->slug, $term->term_id, $prod_img_map, $var_img_map, $gal_img_map) : 0;
                $buttons[] = $this->build_single_btn($term->slug, $term->name, $is_visual, $term->term_id, $img_id, $args['selected'], count($buttons), $max_items);
            }
        } else {
            $gal_opts = array();
            if ($is_visual) {
                foreach ($options as $opt) {
                    $gal_opts[] = array('slug' => $opt, 'label' => $opt);
                }
            }
            $gal_img_map = ($is_visual && !empty($gal_opts)) ? $this->get_gallery_matched_images($product, $gal_opts) : array();
            foreach ($options as $opt) {
                $img_id = $is_visual ? $this->resolve_option_image_id($product, $attribute, $opt, 0, $prod_img_map, $var_img_map, $gal_img_map) : 0;
                $buttons[] = $this->build_single_btn($opt, $opt, $is_visual, 0, $img_id, $args['selected'], count($buttons), $max_items);
            }
        }

        $more_btn = '';
        if ($max_items > 0 && count($buttons) > $max_items) {
            $hidden_count = count($buttons) - $max_items;
            $more_btn = '<button type="button" class="ss-expand-more-btn">+' . $hidden_count . ' mẫu khác</button>';
        }

        $sw_html = '<div class="ss-swatches-wrap' . $align_cls . '" data-attribute_name="' . esc_attr($attr_input_name) . '">' . implode('', $buttons) . $more_btn . '</div>';
        return '<div class="ss-OriginalSelectHide" style="display:none!important;">' . $html . '</div>' . $sw_html;
    }

    private function build_single_btn($val, $label, $is_visual, $term_id, $img_id, $selected, $idx, $max_items) {
        $active_cls = ((string)$selected === (string)$val) ? ' ss-selected' : '';
        $hidden_cls = ($max_items > 0 && $idx >= $max_items && !$active_cls) ? ' ss-extra-hidden' : '';
        $mode       = $this->settings['swatch_display_mode'];
        $tip_mode   = $this->settings['tooltip_mode'];

        $data_attrs = ' data-value="' . esc_attr($val) . '" data-label="' . esc_attr($label) . '"';
        $inner = '';
        $item_cls = 'ss-type-button';

        $thumb_url = '';
        if ($is_visual && $img_id > 0) {
            $thumb_url = wp_get_attachment_image_url($img_id, 'woocommerce_thumbnail');
            if (!$thumb_url) $thumb_url = wp_get_attachment_image_url($img_id, 'thumbnail');
            $single_url = wp_get_attachment_image_url($img_id, 'woocommerce_single');
            if (!$single_url) $single_url = wp_get_attachment_url($img_id);
            $full_url   = wp_get_attachment_image_url($img_id, 'full') ?: $single_url;

            if ($single_url) {
                $data_attrs .= ' data-full-img="' . esc_url($single_url) . '" data-zoom-img="' . esc_url($full_url) . '"';
            }
        }

        if ($is_visual && $thumb_url && $mode !== 'color_only') {
            if ($tip_mode !== 'none') {
                $data_attrs .= ' data-tip-text="' . esc_attr($label) . '"';
                if ($tip_mode === 'image_text') {
                    $data_attrs .= ' data-tip-img="' . esc_url($thumb_url) . '"';
                }
            }

            if ($mode === 'pill_img') {
                $item_cls = 'ss-type-pill-img';
                $inner = '<img src="' . esc_url($thumb_url) . '" alt="' . esc_attr($label) . '" loading="lazy" /><span class="ss-btn-txt">' . esc_html($label) . '</span>';
            } else {
                $item_cls = 'ss-type-image-box';
                $inner = '<img src="' . esc_url($thumb_url) . '" alt="' . esc_attr($label) . '" loading="lazy" />';
            }
        } elseif ($is_visual) {
            $c = $this->get_fallback_color($term_id, $label);
            if ($tip_mode !== 'none') {
                $data_attrs .= ' data-tip-text="' . esc_attr($label) . '"';
            }
            if ($c) {
                if ($mode === 'color_only') {
                    $item_cls = 'ss-type-color-box';
                    $inner = '<span class="ss-color-fill" style="background:' . esc_attr($c) . ';"></span>';
                } else {
                    $item_cls = 'ss-type-pill-color';
                    $inner = '<span class="ss-mini-dot" style="background:' . esc_attr($c) . ';"></span><span class="ss-btn-txt">' . esc_html($label) . '</span>';
                }
            } else {
                $inner = '<span class="ss-btn-txt">' . esc_html($label) . '</span>';
            }
        } else {
            $inner = '<span class="ss-btn-txt">' . esc_html($label) . '</span>';
        }

        return '<button type="button" class="ss-swatch-item ' . $item_cls . $active_cls . $hidden_cls . '"' . $data_attrs . '>' . $inner . '</button>';
    }

    public function render_archive_swatches() {
        global $product;
        if (!$product || !is_object($product) || !$product->is_type('variable')) return;

        $pid = $product->get_id();
        if (isset($this->rendered_loop_ids[$pid])) return;

        $cache_key = 'ss_arch_' . $this->cache_ver . $pid;
        $items = get_transient($cache_key);

        if (!is_array($items)) {
            $items = array();
            $attributes = $product->get_variation_attributes();
            if (!empty($attributes)) {
                $target_attr = '';
                $pref = trim($this->settings['archive_attribute']);
                if ($pref && isset($attributes[$pref])) {
                    $target_attr = $pref;
                } else {
                    foreach ($attributes as $attr_name => $opts) {
                        if ($this->is_color_or_visual_attribute($attr_name)) {
                            $target_attr = $attr_name;
                            break;
                        }
                    }
                }

                if ($target_attr && !empty($attributes[$target_attr])) {
                    $prod_img_map = $this->get_saved_product_swatch_images($pid);
                    $var_img_map  = $this->get_variation_own_images($product, $target_attr);

                    if (taxonomy_exists($target_attr)) {
                        $terms = wc_get_product_terms($pid, $target_attr, array('fields' => 'all'));
                        $gal_opts = array();
                        foreach ($terms as $t) {
                            if (in_array($t->slug, $attributes[$target_attr], true)) {
                                $gal_opts[] = array('slug' => $t->slug, 'label' => $t->name);
                            }
                        }
                        $gal_img_map = !empty($gal_opts) ? $this->get_gallery_matched_images($product, $gal_opts) : array();
                        foreach ($terms as $term) {
                            if (!in_array($term->slug, $attributes[$target_attr], true)) continue;
                            $img_id = $this->resolve_option_image_id($product, $target_attr, $term->slug, $term->term_id, $prod_img_map, $var_img_map, $gal_img_map);
                            $swap_url = '';
                            $swap_srcset = '';
                            if ($img_id > 0) {
                                $swap_url = wp_get_attachment_image_url($img_id, 'woocommerce_thumbnail');
                                if (!$swap_url) $swap_url = wp_get_attachment_image_url($img_id, 'medium');
                                if (!$swap_url) $swap_url = wp_get_attachment_url($img_id);
                                $swap_srcset = (string) wp_get_attachment_image_srcset($img_id, 'woocommerce_thumbnail');
                            }
                            $dot_url = $img_id > 0 ? (wp_get_attachment_image_url($img_id, 'woocommerce_gallery_thumbnail') ?: $swap_url) : '';
                            $items[] = array(
                                'label'  => $term->name,
                                'img'    => $dot_url,
                                'swap'   => $swap_url,
                                'srcset' => $swap_srcset,
                                'color'  => $this->get_fallback_color($term->term_id, $term->name),
                            );
                        }
                    } else {
                        $gal_opts = array();
                        foreach ($attributes[$target_attr] as $opt_val) {
                            $gal_opts[] = array('slug' => $opt_val, 'label' => $opt_val);
                        }
                        $gal_img_map = !empty($gal_opts) ? $this->get_gallery_matched_images($product, $gal_opts) : array();
                        foreach ($attributes[$target_attr] as $opt_val) {
                            $img_id = $this->resolve_option_image_id($product, $target_attr, $opt_val, 0, $prod_img_map, $var_img_map, $gal_img_map);
                            $swap_url = '';
                            $swap_srcset = '';
                            if ($img_id > 0) {
                                $swap_url = wp_get_attachment_image_url($img_id, 'woocommerce_thumbnail');
                                if (!$swap_url) $swap_url = wp_get_attachment_url($img_id);
                                $swap_srcset = (string) wp_get_attachment_image_srcset($img_id, 'woocommerce_thumbnail');
                            }
                            $dot_url = $img_id > 0 ? (wp_get_attachment_image_url($img_id, 'woocommerce_gallery_thumbnail') ?: $swap_url) : '';
                            $items[] = array(
                                'label'  => $opt_val,
                                'img'    => $dot_url,
                                'swap'   => $swap_url,
                                'srcset' => $swap_srcset,
                                'color'  => $this->get_fallback_color(0, $opt_val),
                            );
                        }
                    }
                }
            }
            if (!empty($items)) {
                set_transient($cache_key, $items, 12 * HOUR_IN_SECONDS);
            }
        }

        if (empty($items)) return;
        $this->rendered_loop_ids[$pid] = true;

        $limit     = max(1, intval($this->settings['archive_limit']));
        $total     = count($items);
        $shown     = array_slice($items, 0, $limit);
        $arch_mode = $this->settings['archive_style'];
        $tip_mode  = $this->settings['tooltip_mode'];
        $align_cls = ($this->settings['archive_align'] === 'center') ? ' ss-arch-center' : (($this->settings['archive_align'] === 'left') ? ' ss-arch-left' : '');

        echo '<div class="ss-archive-swatches' . $align_cls . '" data-pid="' . intval($pid) . '">';
        foreach ($shown as $it) {
            $swap_src    = !empty($it['swap']) ? $it['swap'] : (!empty($it['img']) ? $it['img'] : '');
            $swap_srcset = !empty($it['srcset']) ? $it['srcset'] : '';
            $data_swap   = $swap_src ? ' data-swap-src="' . esc_url($swap_src) . '"' : '';
            if ($swap_srcset) {
                $data_swap .= ' data-swap-srcset="' . esc_attr($swap_srcset) . '"';
            }
            $tip_attr = '';
            if ($tip_mode !== 'none') {
                $tip_attr = ' data-tip-text="' . esc_attr($it['label']) . '"';
                if ($tip_mode === 'image_text' && $swap_src) {
                    $tip_attr .= ' data-tip-img="' . esc_url($swap_src) . '"';
                }
            }

            if ($arch_mode === 'image_first' && !empty($it['img'])) {
                echo '<span class="ss-arch-dot ss-arch-img" role="button" tabindex="0"' . $data_swap . $tip_attr . '><img src="' . esc_url($it['img']) . '" alt="' . esc_attr($it['label']) . '" loading="lazy" /></span>';
            } elseif (!empty($it['color'])) {
                echo '<span class="ss-arch-dot ss-arch-color" role="button" tabindex="0" style="background:' . esc_attr($it['color']) . '!important;"' . $data_swap . $tip_attr . '></span>';
            } elseif (!empty($it['img'])) {
                echo '<span class="ss-arch-dot ss-arch-img" role="button" tabindex="0"' . $data_swap . $tip_attr . '><img src="' . esc_url($it['img']) . '" alt="' . esc_attr($it['label']) . '" loading="lazy" /></span>';
            } else {
                echo '<span class="ss-arch-mini-pill" role="button" tabindex="0"' . $data_swap . $tip_attr . '>' . esc_html($it['label']) . '</span>';
            }
        }
        if ($total > $limit) {
            echo '<a class="ss-arch-more" href="' . esc_url(get_permalink($pid)) . '">+' . ($total - $limit) . '</a>';
        }
        echo '</div>';
    }

    /* =========================================================================
       VANILLA JS ĐỘC LẬP CHO TRANG DANH MỤC (XỬ LÝ CẢ THẺ <PICTURE> WEBP & FLATSOME HOVER)
       ========================================================================= */
    public function print_archive_vanilla_script() {
        $hover_enabled = ($this->settings['archive_trigger'] !== 'click_only') ? 'true' : 'false';
        $enable_tip    = ($this->settings['tooltip_mode'] !== 'none') ? 'true' : 'false';
        ?>
        <script data-no-optimize="1" data-cfasync="false">
        (function(){
            if (window._ssArchSwatchesBound) return;
            window._ssArchSwatchesBound = true;

            var allowHover = <?php echo $hover_enabled; ?>;
            var allowTip   = <?php echo $enable_tip; ?>;

            function swapFlatsomeArchiveCardImage(btn) {
                var newSrc = btn.getAttribute('data-swap-src');
                var newSrcset = btn.getAttribute('data-swap-srcset') || '';
                if (!newSrc) {
                    var innerImg = btn.querySelector('img');
                    if (innerImg) newSrc = innerImg.getAttribute('src');
                }
                if (!newSrc) return;

                // Tìm thẻ bao sản phẩm gần nhất của Flatsome / WooCommerce
                var card = btn.closest('.product-small') || btn.closest('.product') || btn.closest('.col-inner') || btn.closest('li');
                if (!card) return;

                var boxImg = card.querySelector('.box-image') || card.querySelector('.image-fade_in_back') || card;
                if (!boxImg) return;

                // 1. Cập nhật các thẻ <source srcset="..."> bên trong <picture> (ShortPixel / LiteSpeed WebP)
                var pictureSources = boxImg.querySelectorAll('picture source');
                for (var s = 0; s < pictureSources.length; s++) {
                    pictureSources[s].setAttribute('srcset', newSrcset || newSrc);
                    pictureSources[s].removeAttribute('data-srcset');
                }

                // 2. Ẩn lớp ảnh thứ 2 khi hover của Flatsome (.back-image / .show-on-hover) để không đè che ảnh màu vừa chọn
                var backImgs = boxImg.querySelectorAll('.back-image, .show-on-hover');
                for (var b = 0; b < backImgs.length; b++) {
                    backImgs[b].style.opacity = '0';
                    backImgs[b].style.pointerEvents = 'none';
                }

                // 3. Lấy thẻ <img> chính của sản phẩm và đổ thẳng ảnh mới (kèm srcset WebP sắc nét)
                var imgs = boxImg.querySelectorAll('img');
                var mainImg = null;
                for (var i = 0; i < imgs.length; i++) {
                    if (!imgs[i].closest('.ss-archive-swatches') && !imgs[i].closest('.back-image')) {
                        mainImg = imgs[i];
                        break;
                    }
                }
                if (!mainImg && imgs.length) mainImg = imgs[0];

                if (mainImg) {
                    mainImg.classList.remove('lazy-load', 'lazyload');
                    mainImg.setAttribute('src', newSrc);
                    mainImg.setAttribute('data-src', newSrc);
                    if (newSrcset) {
                        mainImg.setAttribute('srcset', newSrcset);
                    } else {
                        mainImg.removeAttribute('srcset');
                    }
                    mainImg.removeAttribute('data-srcset');
                    mainImg.style.opacity = '1';
                }

                // Đánh dấu viền cam cho ô ảnh nhỏ đang chọn
                var wrap = btn.closest('.ss-archive-swatches');
                if (wrap) {
                    var siblings = wrap.querySelectorAll('.ss-arch-dot, .ss-arch-mini-pill');
                    for (var k = 0; k < siblings.length; k++) {
                        siblings[k].classList.remove('ss-arch-active');
                    }
                }
                btn.classList.add('ss-arch-active');
            }

            // Bắt sự kiện Click ở pha Capture để chặn thẻ <a> bọc ngoài của Flatsome nhảy trang
            document.addEventListener('click', function(e) {
                var btn = e.target.closest ? e.target.closest('.ss-archive-swatches [data-swap-src]') : null;
                if (!btn) return;
                e.preventDefault();
                e.stopPropagation();
                swapFlatsomeArchiveCardImage(btn);
            }, true);

            // Bắt sự kiện Rê chuột trên máy tính (nếu bật trong Cài đặt)
            if (allowHover && window.matchMedia && window.matchMedia('(hover: hover)').matches) {
                document.addEventListener('mouseover', function(e) {
                    var btn = e.target.closest ? e.target.closest('.ss-archive-swatches [data-swap-src]') : null;
                    if (!btn) return;
                    swapFlatsomeArchiveCardImage(btn);
                });
            }

            // Tooltip toàn cục độc lập (Chạy mượt cả ở Danh mục lẫn Chi tiết SP)
            if (allowTip && window.matchMedia && window.matchMedia('(hover: hover)').matches) {
                var tipEl = null;
                function getTipBox() {
                    if (!tipEl) {
                        tipEl = document.getElementById('ssGlobalSwTooltip');
                        if (!tipEl) {
                            tipEl = document.createElement('div');
                            tipEl.id = 'ssGlobalSwTooltip';
                            document.body.appendChild(tipEl);
                        }
                    }
                    return tipEl;
                }
                document.addEventListener('mouseover', function(e) {
                    var t = e.target.closest ? e.target.closest('[data-tip-text]') : null;
                    var box = getTipBox();
                    if (!t) { box.style.display = 'none'; return; }
                    var txt = t.getAttribute('data-tip-text');
                    var img = t.getAttribute('data-tip-img');
                    if (!txt) return;
                    var html = img ? '<img src="' + img + '" alt="" />' : '';
                    var safeTxt = txt.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
                    html += '<span>' + safeTxt + '</span>';
                    var rect = t.getBoundingClientRect();
                    box.innerHTML = html;
                    box.style.left = (rect.left + rect.width / 2) + 'px';
                    box.style.top  = rect.top + 'px';
                    box.style.display = 'flex';
                });
                document.addEventListener('mouseout', function(e) {
                    var t = e.target.closest ? e.target.closest('[data-tip-text]') : null;
                    if (t && tipEl) tipEl.style.display = 'none';
                });
            }
        })();
        </script>
        <?php
    }

    /* =========================================================================
       CSS & JS TRANG CHI TIẾT SẢN PHẨM (GIỮ NGUYÊN BẢN 3.3 ĐANG CHẠY NGON)
       ========================================================================= */
    private function shape_to_radius($shape, $default = '8px') {
        if ($shape === 'square') return '2px';
        if ($shape === 'soft')   return '14px';
        if ($shape === 'pill' || $shape === 'circle') return '999px';
        return $default;
    }

    public function enqueue_frontend_assets() {
        $s = $this->settings;
        $iw   = max(28, intval($s['img_box_width']));
        $ih   = ($s['swatch_display_mode'] === 'image_square') ? $iw : max(28, intval($s['img_box_height']));
        $csz  = max(24, intval($s['color_box_size']));
        $bh   = max(28, intval($s['btn_height']));
        $bfs  = max(11, intval($s['btn_font_size']));
        $gap  = max(4, intval($s['swatch_gap']));
        $aw   = max(18, intval($s['archive_width']));
        $ah   = ($s['archive_shape'] === 'circle') ? $aw : max(18, intval($s['archive_height']));
        $adot = max(14, intval($s['archive_dot_size']));

        $img_rad  = $this->shape_to_radius($s['image_shape'], '8px');
        $img_in_r = ($s['image_shape'] === 'circle') ? '999px' : (($s['image_shape'] === 'square') ? '1px' : '6px');
        $btn_rad  = $this->shape_to_radius($s['button_shape'], '6px');
        $arch_rad = $this->shape_to_radius($s['archive_shape'], '5px');

        $pri  = sanitize_hex_color($s['primary_color']) ?: '#EA580C';
        $abg  = sanitize_hex_color($s['active_bg_color']) ?: '#FFF7ED';
        $bdr  = sanitize_hex_color($s['border_color']) ?: '#CBD5E1';
        $oos  = $s['outofstock_behavior'];
        $eff  = $s['active_effect'];

        $shopee_tick_css = ($eff === 'shopee_tick') ? "
        .ss-swatch-item.ss-selected::after{
            content:'✓';position:absolute;right:0;bottom:0;width:15px;height:14px;
            background:{$pri};color:#FFF;font-size:9.5px;font-weight:900;line-height:15px;
            text-align:center;border-top-left-radius:6px;pointer-events:none;z-index:4;
        }" : "";

        $solid_size_css = ($eff === 'solid_size') ? "
        .ss-swatch-item.ss-type-button.ss-selected{
            background:{$pri}!important;color:#FFF!important;border-color:{$pri}!important;
        }" : "";

        $btn_circle_css = ($s['button_shape'] === 'circle') ? ".ss-swatch-item.ss-type-button{min-width:{$bh}px!important;padding:0 8px!important}" : "";

        $css = "
        .ss-swatches-wrap{display:flex;flex-wrap:wrap;gap:{$gap}px;margin:6px 0 12px 0;align-items:center}
        .ss-swatches-wrap.ss-align-center{justify-content:center}
        .ss-selected-attr-val{font-weight:700;color:{$pri};margin-left:5px;font-size:0.95em}
        .ss-swatch-item{position:relative;display:inline-flex;align-items:center;justify-content:center;min-width:36px;min-height:{$bh}px;padding:3px;border:1.5px solid {$bdr}!important;background:#FFF!important;color:#1E293B!important;border-radius:{$btn_rad}!important;cursor:pointer;transition:all .15s ease;margin:0!important;box-shadow:0 1px 2px rgba(15,23,42,.04);line-height:1.2;font-family:inherit;text-transform:none!important;letter-spacing:0!important;overflow:hidden}
        .ss-swatch-item.ss-extra-hidden{display:none!important}
        .ss-swatch-item.ss-type-button{padding:4px 13px!important;font-size:{$bfs}px!important;font-weight:700!important;border-radius:{$btn_rad}!important}
        {$btn_circle_css}
        .ss-swatch-item.ss-type-image-box{width:{$iw}px!important;height:{$ih}px!important;min-height:{$ih}px!important;padding:2px!important;border-radius:{$img_rad}!important;background:#F8FAFC!important}
        .ss-swatch-item.ss-type-image-box img{width:100%!important;height:100%!important;object-fit:cover!important;object-position:top center!important;border-radius:{$img_in_r}!important;display:block!important}
        .ss-swatch-item.ss-type-color-box{width:{$csz}px!important;height:{$csz}px!important;min-width:{$csz}px!important;min-height:{$csz}px!important;padding:3px!important;border-radius:{$img_rad}!important}
        .ss-swatch-item .ss-color-fill{width:100%;height:100%;border-radius:inherit;display:block;border:1px solid rgba(15,23,42,.12)}
        .ss-swatch-item.ss-type-pill-img{padding:3px 10px 3px 4px!important;gap:7px;font-size:{$bfs}px!important;font-weight:700!important;height:auto!important;min-height:40px;border-radius:{$img_rad}!important}
        .ss-swatch-item.ss-type-pill-img img{width:32px!important;height:36px!important;object-fit:cover;border-radius:4px;display:block;flex-shrink:0}
        .ss-swatch-item.ss-type-pill-color{padding:4px 11px 4px 7px!important;gap:7px;font-size:{$bfs}px!important;font-weight:700!important;height:auto!important;min-height:{$bh}px;border-radius:{$btn_rad}!important}
        .ss-swatch-item .ss-mini-dot{width:17px;height:17px;border-radius:999px;display:inline-block;flex-shrink:0;border:1px solid rgba(15,23,42,.2)}
        .ss-swatch-item:hover:not(.ss-disabled){border-color:{$pri}!important;transform:translateY(-1px)}
        .ss-swatch-item.ss-selected{border:2px solid {$pri}!important;background:{$abg}!important;color:{$pri}!important;box-shadow:0 2px 8px rgba(15,23,42,.1)!important}
        {$shopee_tick_css}
        {$solid_size_css}
        .ss-swatch-item.ss-disabled{opacity:.32!important;cursor:not-allowed!important;filter:grayscale(75%)}
        " . ($oos === 'hide' ? ".ss-swatch-item.ss-disabled{display:none!important}" : "") . "
        " . ($oos === 'cross' ? ".ss-swatch-item.ss-disabled::before{content:'';position:absolute;left:2px;right:2px;top:50%;height:1.5px;background:#EF4444;transform:rotate(-26deg);pointer-events:none;z-index:5}" : "") . "
        .ss-expand-more-btn{padding:5px 10px;border-radius:6px;border:1px dashed {$pri};background:{$abg};color:{$pri};font-size:12px;font-weight:700;cursor:pointer;margin:0}
        /* Trang Danh Mục (Dùng thẻ span chuẩn gọn nhẹ, miễn nhiễm CSS button của Flatsome) */
        .ss-archive-swatches{display:flex;flex-wrap:wrap;align-items:center;gap:5px;margin:6px 0 5px 0;position:relative;z-index:20}
        .box-text.text-center .ss-archive-swatches,.ss-archive-swatches.ss-arch-center{justify-content:center}
        .ss-archive-swatches.ss-arch-left{justify-content:flex-start!important}
        .ss-arch-dot{display:inline-flex!important;align-items:center!important;justify-content:center!important;overflow:hidden!important;cursor:pointer!important;border:1.5px solid {$bdr}!important;transition:transform .15s ease,border-color .15s ease!important;flex-shrink:0!important;margin:0!important;min-width:0!important;min-height:0!important;line-height:1!important;box-shadow:none!important;box-sizing:border-box!important}
        .ss-arch-dot.ss-arch-color{width:{$adot}px!important;height:{$adot}px!important;padding:0!important;border-radius:" . ($s['archive_shape'] === 'square' ? '3px' : '999px') . "!important;box-shadow:inset 0 0 0 1.5px #FFF!important}
        .ss-arch-dot.ss-arch-img{width:{$aw}px!important;height:{$ah}px!important;background:#FFF!important;border-radius:{$arch_rad}!important;padding:1px!important}
        .ss-arch-dot img{width:100%!important;height:100%!important;object-fit:cover!important;object-position:top center!important;border-radius:inherit!important;display:block!important;pointer-events:none!important}
        .ss-arch-dot:hover,.ss-arch-dot.ss-arch-active{border:2px solid {$pri}!important;transform:scale(1.08)!important}
        .ss-arch-dot.ss-arch-color:hover,.ss-arch-dot.ss-arch-color.ss-arch-active{box-shadow:inset 0 0 0 1.5px #FFF!important}
        .ss-arch-mini-pill{display:inline-flex!important;align-items:center!important;font-size:10px!important;font-weight:700!important;padding:2px 6px!important;min-height:0!important;margin:0!important;border-radius:4px!important;border:1px solid {$bdr}!important;background:#F8FAFC!important;color:#334155!important;cursor:pointer!important}
        .ss-arch-more{font-size:11px;font-weight:800;color:{$pri};text-decoration:none;padding:1px 6px;background:{$abg};border-radius:999px;border:1px solid {$pri};line-height:1.3}
        #ssGlobalSwTooltip{position:fixed;z-index:999999;pointer-events:none;background:#0F172A;color:#FFF;padding:6px 9px;border-radius:8px;box-shadow:0 10px 25px rgba(0,0,0,.28);display:none;flex-direction:column;align-items:center;gap:5px;transform:translate(-50%,-100%);margin-top:-8px;max-width:150px;text-align:center}
        #ssGlobalSwTooltip img{width:84px;height:96px;object-fit:cover;object-position:top center;border-radius:5px;border:1px solid rgba(255,255,255,.2);display:block;background:#FFF}
        #ssGlobalSwTooltip span{font-size:11.5px;font-weight:700;line-height:1.25;display:block}
        #ssGlobalSwTooltip::after{content:'';position:absolute;top:100%;left:50%;transform:translateX(-50%);border:5px solid transparent;border-top-color:#0F172A}
        ";

        wp_register_style('ss-swatches-inline', false);
        wp_enqueue_style('ss-swatches-inline');
        wp_add_inline_style('ss-swatches-inline', $css);

        $reselect = $s['clear_on_reselect'] === '1' ? 'true' : 'false';
        $show_lbl = $s['show_selected_label'] === '1' ? 'true' : 'false';
        $gen_url  = $s['generate_variation_url'] === '1' ? 'true' : 'false';
        $hover_s  = $s['hover_swap_single'] === '1' ? 'true' : 'false';

        // JS Trang Chi Tiết Sản Phẩm (Tối ưu độ ổn định chọn biến thể & giỏ hàng cho Flatsome + WooCommerce + LiteSpeed)
        $js = "
        jQuery(function($){
            var allowReselect = {$reselect};
            var showLabel     = {$show_lbl};
            var genUrl        = {$gen_url};
            var hoverSingle   = {$hover_s};
            var origSlideData = null;

            function safeDecodeStr(s){
                s = String(s === null || typeof s === 'undefined' ? '' : s);
                try { return decodeURIComponent(s.replace(/\+/g, ' ')); } catch(e) { return s; }
            }

            function normVal(s){
                return safeDecodeStr(s).trim().toLowerCase();
            }

            function getSelectForWrap(form, wrap){
                var sel = wrap.prev('.ss-OriginalSelectHide').find('select').first();
                if(sel.length) return sel;
                sel = wrap.closest('td, .value').find('select').first();
                if(sel.length) return sel;
                var attrName = wrap.attr('data-attribute_name') || '';
                if(attrName && form && form.length){
                    sel = form.find('select').filter(function(){
                        var n = $(this).attr('name') || '';
                        var dn = $(this).attr('data-attribute_name') || '';
                        return n === attrName || dn === attrName || normVal(n) === normVal(attrName);
                    }).first();
                }
                return sel;
            }

            function findMatchingOptionValue(select, rawVal, rawLabel){
                if(!select || !select.length) return null;
                var opts = select[0].options;
                var targetStr = String(rawVal === null || typeof rawVal === 'undefined' ? '' : rawVal);
                var targetNorm = normVal(targetStr);
                var labelNorm = normVal(rawLabel || '');
                var i, optVal;

                for(i = 0; i < opts.length; i++){
                    if(opts[i].value === targetStr) return opts[i].value;
                }
                for(i = 0; i < opts.length; i++){
                    optVal = opts[i].value;
                    if(optVal !== '' && normVal(optVal) === targetNorm) return optVal;
                }
                if(labelNorm !== ''){
                    for(i = 0; i < opts.length; i++){
                        if(opts[i].value !== '' && normVal(opts[i].text) === labelNorm) return opts[i].value;
                    }
                }
                return null;
            }

            function applySelectValue(select, rawVal, rawLabel){
                if(!select || !select.length) return false;
                if(rawVal === ''){
                    select[0].value = '';
                    select.val('');
                    try { select[0].dispatchEvent(new Event('change', { bubbles: true })); } catch(e) {}
                    select.trigger('change');
                    return true;
                }
                var matched = findMatchingOptionValue(select, rawVal, rawLabel);
                if(matched === null) return false;
                var opts = select[0].options;
                for(var i = 0; i < opts.length; i++){
                    if(opts[i].value === matched){
                        opts[i].disabled = false;
                        opts[i].selected = true;
                        break;
                    }
                }
                select[0].value = matched;
                select.val(matched);
                try { select[0].dispatchEvent(new Event('change', { bubbles: true })); } catch(e) {}
                select.trigger('change');
                return true;
            }

            function disarmWooDefaultVariationImages(form){
                if(!form || !form.length || form.data('ss_disarmed')) return;
                var vars = form.data('product_variations');
                if(Array.isArray(vars)){
                    vars.forEach(function(v){
                        if(!v || typeof v !== 'object') return;
                        var hasEmptyAttr = false;
                        if(v.attributes){
                            $.each(v.attributes, function(k, val){ if(val === '') hasEmptyAttr = true; });
                        }
                        if(hasEmptyAttr){
                            // Dùng object rỗng an toàn thay vì null để không bao giờ gây lỗi TypeError trong found_variation của Flatsome/WooCommerce
                            v.image = {
                                title:'', caption:'', url:'', alt:'', src:'', srcset:false, sizes:'',
                                full_src:'', full_src_w:0, full_src_h:0,
                                gallery_thumbnail_src:'', gallery_thumbnail_src_w:0, gallery_thumbnail_src_h:0,
                                thumb_src:'', thumb_src_w:0, thumb_src_h:0, src_w:0, src_h:0
                            };
                            v.image_id = 0;
                        }
                    });
                    form.data('ss_disarmed', true);
                }
            }

            function findVariationObject(form, chosenMap){
                var vars = form.data('product_variations');
                if(!Array.isArray(vars) || !vars.length) return null;
                for(var i = 0; i < vars.length; i++){
                    var v = vars[i];
                    if(!v || !v.attributes) continue;
                    var isMatch = true;
                    $.each(v.attributes, function(k, vAttrVal){
                        if(vAttrVal === '' || vAttrVal === null || typeof vAttrVal === 'undefined') return;
                        var chosenVal = '';
                        if(Object.prototype.hasOwnProperty.call(chosenMap, k)){
                            chosenVal = chosenMap[k];
                        } else {
                            var kn = normVal(k);
                            $.each(chosenMap, function(ck, cv){
                                if(normVal(ck) === kn) chosenVal = cv;
                            });
                        }
                        if(chosenVal === '' || (chosenVal !== vAttrVal && normVal(chosenVal) !== normVal(vAttrVal))){
                            isMatch = false;
                            return false;
                        }
                    });
                    if(isMatch) return v;
                }
                return null;
            }

            function ensureVariationResolved(form){
                if(!form || !form.length) return;
                // 1. Đồng bộ lại mọi ô swatch đang được chọn vào thẻ <select> gốc
                form.find('.ss-swatches-wrap').each(function(){
                    var wrap = $(this);
                    var activeBtn = wrap.find('.ss-swatch-item.ss-selected').first();
                    if(!activeBtn.length) return;
                    var sel = getSelectForWrap(form, wrap);
                    if(!sel.length) return;
                    if(!sel.val()){
                        applySelectValue(sel, activeBtn.attr('data-value'), activeBtn.attr('data-label'));
                    }
                });

                // 2. Kiểm tra xem TẤT CẢ các thuộc tính bắt buộc đã được chọn chưa
                var allSelects = form.find('.variations select');
                if(!allSelects.length) allSelects = form.find('select[name^=\"attribute_\"]');
                if(!allSelects.length) return;

                var chosenMap = {};
                var allSelected = true;
                allSelects.each(function(){
                    var s = $(this);
                    var k = s.attr('data-attribute_name') || s.attr('name') || '';
                    var v = s.val() || '';
                    if(!v){
                        allSelected = false;
                    } else if(k){
                        chosenMap[k] = String(v);
                    }
                });
                if(!allSelected) return;

                var varIdInput = form.find('input[name=\"variation_id\"], input.variation_id').first();
                var addBtn     = form.find('.single_add_to_cart_button');
                var curVarId   = parseInt(varIdInput.val(), 10) || 0;

                if(curVarId > 0 && !addBtn.hasClass('wc-variation-selection-needed')) return;

                // Thử gọi sự kiện chuẩn của WooCommerce trước
                form.trigger('check_variations');
                curVarId = parseInt(varIdInput.val(), 10) || 0;
                if(curVarId > 0 && !addBtn.hasClass('wc-variation-selection-needed')) return;

                // Dự phòng: Tự khớp variation_id trực tiếp từ dữ liệu product_variations của WooCommerce
                var matchedVar = findVariationObject(form, chosenMap);
                if(matchedVar && matchedVar.variation_id){
                    varIdInput.val(matchedVar.variation_id).trigger('change');
                    if(matchedVar.is_purchasable !== false && matchedVar.is_in_stock !== false && matchedVar.variation_is_visible !== false){
                        addBtn.removeClass('disabled wc-variation-selection-needed wc-variation-is-unavailable');
                    }
                    try {
                        form.trigger('found_variation', [matchedVar]);
                        form.trigger('show_variation', [matchedVar, matchedVar.is_purchasable !== false && matchedVar.is_in_stock !== false]);
                    } catch(err) {}
                    if(matchedVar.is_purchasable !== false && matchedVar.is_in_stock !== false && matchedVar.variation_is_visible !== false){
                        addBtn.removeClass('disabled wc-variation-selection-needed wc-variation-is-unavailable');
                    }
                }
            }

            function putImageIntoMainFrame(imgUrl, zoomUrl){
                var gallery = $('.woocommerce-product-gallery').first();
                if(!gallery.length || !imgUrl) return;

                var slider   = gallery.find('.product-gallery-slider, .woocommerce-product-gallery__wrapper');
                var firstBox = gallery.find('.woocommerce-product-gallery__image').first();
                var mainImg  = firstBox.find('img.wp-post-image, a img').first();
                if(!mainImg.length) mainImg = firstBox.find('img:not(.zoomImg)').first();
                if(!mainImg.length) return;

                if(!origSlideData){
                    origSlideData = {
                        src:    mainImg.attr('src') || '',
                        srcset: mainImg.attr('srcset') || '',
                        large:  mainImg.attr('data-large_image') || '',
                        href:   firstBox.find('a').first().attr('href') || ''
                    };
                }

                var bigUrl = zoomUrl || imgUrl;

                // Đồng bộ cả thẻ <picture><source> nếu có trên trang chi tiết SP
                firstBox.find('picture source').attr('srcset', imgUrl).removeAttr('data-srcset');

                mainImg.removeClass('lazy-load')
                       .attr('src', imgUrl)
                       .attr('data-src', bigUrl)
                       .attr('data-large_image', bigUrl)
                       .removeAttr('srcset')
                       .removeAttr('data-srcset')
                       .data('o_src', imgUrl)
                       .data('o_srcset', '')
                       .data('o_data_src', bigUrl)
                       .data('o_data_large_image', bigUrl);

                firstBox.find('a').first().attr('href', bigUrl).data('o_href', bigUrl);
                firstBox.find('img.zoomImg').attr('src', bigUrl);

                if(slider.length && slider.data('flickity')){
                    slider.flickity('select', 0);
                }
            }

            function restoreOriginalFrame(){
                if(!origSlideData) return;
                var firstBox = $('.woocommerce-product-gallery .woocommerce-product-gallery__image').first();
                var mainImg  = firstBox.find('img.wp-post-image, a img').first();
                if(!mainImg.length) mainImg = firstBox.find('img:not(.zoomImg)').first();
                if(!mainImg.length) return;

                firstBox.find('picture source').attr('srcset', origSlideData.srcset || origSlideData.src);
                mainImg.attr('src', origSlideData.src).data('o_src', origSlideData.src);
                if(origSlideData.srcset){
                    mainImg.attr('srcset', origSlideData.srcset).data('o_srcset', origSlideData.srcset);
                }
                if(origSlideData.large){
                    mainImg.attr('data-large_image', origSlideData.large).data('o_data_large_image', origSlideData.large);
                }
                if(origSlideData.href){
                    firstBox.find('a').first().attr('href', origSlideData.href).data('o_href', origSlideData.href);
                }
                firstBox.find('img.zoomImg').attr('src', origSlideData.large || origSlideData.src);
            }

            function updateSelectedTextLabel(wrap){
                if(!showLabel) return;
                var row = wrap.closest('tr');
                var lbl = row.length ? row.find('.label label').first() : wrap.prevAll('label:first');
                if(!lbl.length) return;
                lbl.find('.ss-selected-attr-val').remove();
                var activeBtn = wrap.find('.ss-swatch-item.ss-selected');
                if(activeBtn.length){
                    var txt = activeBtn.attr('data-label') || activeBtn.text();
                    if(txt) lbl.append('<span class=\"ss-selected-attr-val\">: ' + $('<div>').text(txt).html() + '</span>');
                }
            }

            function syncUrlParams(form){
                if(!genUrl || !window.history || !window.history.replaceState) return;
                var url = new URL(window.location.href);
                form.find('select[name^=\"attribute_\"]').each(function(){
                    var k = $(this).attr('name'), v = $(this).val();
                    if(v) url.searchParams.set(k, v); else url.searchParams.delete(k);
                });
                window.history.replaceState({}, '', url.toString());
            }

            $(document).on('click', '.ss-swatch-item', function(e){
                e.preventDefault();
                var btn = $(this);
                if(btn.hasClass('ss-disabled')) return;

                var wrap     = btn.closest('.ss-swatches-wrap');
                var form     = wrap.closest('form.variations_form');
                var select   = getSelectForWrap(form, wrap);
                var val      = String(btn.attr('data-value') || '');
                var lbl      = String(btn.attr('data-label') || btn.text() || '');

                disarmWooDefaultVariationImages(form);

                if(btn.hasClass('ss-selected') && allowReselect){
                    btn.removeClass('ss-selected');
                    applySelectValue(select, '', '');
                    if(btn.attr('data-full-img')) restoreOriginalFrame();
                } else {
                    wrap.find('.ss-swatch-item').removeClass('ss-selected');
                    btn.addClass('ss-selected');

                    var fImg = btn.attr('data-full-img');
                    var zImg = btn.attr('data-zoom-img') || fImg;
                    if(fImg) putImageIntoMainFrame(fImg, zImg);

                    applySelectValue(select, val, lbl);
                    ensureVariationResolved(form);

                    var currentColorBtn = form.find('.ss-swatch-item.ss-selected[data-full-img]').first();
                    if(currentColorBtn.length){
                        var keepImg  = currentColorBtn.attr('data-full-img');
                        var keepZoom = currentColorBtn.attr('data-zoom-img') || keepImg;
                        setTimeout(function(){ putImageIntoMainFrame(keepImg, keepZoom); }, 30);
                        setTimeout(function(){ putImageIntoMainFrame(keepImg, keepZoom); }, 120);
                    }
                    setTimeout(function(){ ensureVariationResolved(form); }, 45);
                }

                updateSelectedTextLabel(wrap);
                syncUrlParams(form);
            });

            // Bảo vệ pha Capture trước khi bấm Cho vào giỏ / Mua ngay: tự đồng bộ biến thể nếu WooCommerce chưa kịp mở khóa nút
            document.addEventListener('click', function(e){
                var cartBtn = e.target && e.target.closest ? e.target.closest('form.variations_form .single_add_to_cart_button') : null;
                if(!cartBtn) return;
                var form = $(cartBtn).closest('form.variations_form');
                if(form.length){
                    ensureVariationResolved(form);
                }
            }, true);

            if(hoverSingle && window.matchMedia('(hover: hover)').matches){
                $(document).on('mouseenter', '.ss-swatch-item[data-full-img]', function(){
                    var btn = $(this);
                    if(!btn.hasClass('ss-disabled')){
                        putImageIntoMainFrame(btn.attr('data-full-img'), btn.attr('data-zoom-img'));
                    }
                }).on('mouseleave', '.ss-swatch-item[data-full-img]', function(){
                    var form = $(this).closest('form.variations_form');
                    var selColor = form.find('.ss-swatch-item.ss-selected[data-full-img]').first();
                    if(selColor.length){
                        putImageIntoMainFrame(selColor.attr('data-full-img'), selColor.attr('data-zoom-img'));
                    } else {
                        restoreOriginalFrame();
                    }
                });
            }

            $(document).on('click', '.reset_variations', function(){
                var f = $(this).closest('form.variations_form');
                f.find('.ss-swatch-item').removeClass('ss-selected');
                f.find('.ss-selected-attr-val').remove();
                setTimeout(restoreOriginalFrame, 30);
            });

            $(document).on('click', '.ss-expand-more-btn', function(e){
                e.preventDefault();
                $(this).closest('.ss-swatches-wrap').find('.ss-extra-hidden').removeClass('ss-extra-hidden');
                $(this).remove();
            });

            function checkStockStates(form){
                disarmWooDefaultVariationImages(form);
                var variations = form.data('product_variations');
                form.find('.ss-swatches-wrap').each(function(){
                    var wrap = $(this);
                    var select = getSelectForWrap(form, wrap);
                    if(!select.length) return;
                    var attrName = select.attr('data-attribute_name') || select.attr('name') || wrap.attr('data-attribute_name') || '';
                    var curVal = String(select.val() || '');
                    var enabledVals = [];

                    select.find('option').each(function(){
                        var v = $(this).val();
                        if(v && !$(this).is(':disabled')) enabledVals.push(v);
                    });

                    if(Array.isArray(variations) && variations.length){
                        var otherSelected = {};
                        form.find('select[name^=\"attribute_\"]').each(function(){
                            var n = $(this).attr('data-attribute_name') || $(this).attr('name'), sv = $(this).val();
                            if(n !== attrName && sv) otherSelected[n] = sv;
                        });
                        var stockAllowed = [];
                        variations.forEach(function(vObj){
                            if(!vObj || !vObj.is_in_stock || !vObj.attributes) return;
                            var match = true;
                            $.each(otherSelected, function(k, sv){
                                var vv = vObj.attributes[k];
                                if(vv && vv !== '' && vv !== sv && normVal(vv) !== normVal(sv)) match = false;
                            });
                            if(match){
                                var tv = Object.prototype.hasOwnProperty.call(vObj.attributes, attrName) ? vObj.attributes[attrName] : undefined;
                                if(typeof tv === 'undefined'){
                                    var an = normVal(attrName);
                                    $.each(vObj.attributes, function(ak, av){
                                        if(normVal(ak) === an) tv = av;
                                    });
                                }
                                if(tv === '' || typeof tv === 'undefined') {
                                    enabledVals.forEach(function(ev){ if(stockAllowed.indexOf(ev)===-1) stockAllowed.push(ev); });
                                } else if(stockAllowed.indexOf(tv) === -1) {
                                    stockAllowed.push(tv);
                                }
                            }
                        });
                        enabledVals = enabledVals.filter(function(x){
                            if(stockAllowed.indexOf(x) !== -1) return true;
                            var xn = normVal(x);
                            return stockAllowed.some(function(sa){ return normVal(sa) === xn; });
                        });
                    }

                    wrap.find('.ss-swatch-item').each(function(){
                        var item = $(this);
                        var v = String(item.attr('data-value') || '');
                        if(curVal !== '') item.toggleClass('ss-selected', v === curVal || normVal(v) === normVal(curVal));
                        var isEnabled = enabledVals.indexOf(v) !== -1 || enabledVals.some(function(ev){ return normVal(ev) === normVal(v); });
                        item.toggleClass('ss-disabled', !isEnabled);
                    });
                    updateSelectedTextLabel(wrap);
                });
            }

            $(document).on('wc_variation_form woocommerce_update_variation_values found_variation', 'form.variations_form', function(){
                var f = $(this);
                setTimeout(function(){
                    checkStockStates(f);
                    ensureVariationResolved(f);
                    var selColor = f.find('.ss-swatch-item.ss-selected[data-full-img]').first();
                    if(selColor.length){
                        putImageIntoMainFrame(selColor.attr('data-full-img'), selColor.attr('data-zoom-img'));
                    }
                }, 20);
            });

            $('form.variations_form').each(function(){
                var f = $(this);
                checkStockStates(f);
                ensureVariationResolved(f);
                var selColor = f.find('.ss-swatch-item.ss-selected[data-full-img]').first();
                if(selColor.length){
                    putImageIntoMainFrame(selColor.attr('data-full-img'), selColor.attr('data-zoom-img'));
                }
            });
        });
        ";
        wp_enqueue_script('jquery');
        wp_add_inline_script('jquery', $js);
    }

    /* =========================================================================
       ADMIN: TAB CHỌN ẢNH TRONG SẢN PHẨM & THUỘC TÍNH TOÀN CỤC
       ========================================================================= */
    public function add_product_swatch_tab($tabs) {
        $tabs['ss_color_swatches'] = array(
            'label'    => '🖼️ Ảnh Phân Loại Màu',
            'target'   => 'ss_color_swatches_panel',
            'class'    => array('show_if_variable'),
            'priority' => 62,
        );
        return $tabs;
    }

    public function ajax_reload_swatch_panel() {
        check_ajax_referer('ss_swatch_panel_nonce', 'security');
        if (!current_user_can('edit_products')) wp_send_json_error();
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if ($post_id <= 0) wp_send_json_error();

        $temp_selected = array();
        if (!empty($_POST['current_imgs']) && is_array($_POST['current_imgs'])) {
            foreach ($_POST['current_imgs'] as $k => $v) {
                if (intval($v) > 0) $temp_selected[sanitize_text_field($k)] = intval($v);
            }
        }
        wp_send_json_success(array('html' => $this->get_swatch_panel_inner_html($post_id, $temp_selected)));
    }

    private function get_swatch_panel_inner_html($post_id, $temp_override = array()) {
        $product = wc_get_product($post_id);
        $saved_map = $this->get_saved_product_swatch_images($post_id);
        foreach ($temp_override as $tk => $tv) { $saved_map[$tk] = $tv; }

        $attributes = $product ? $product->get_attributes() : array();
        ob_start();
        $found_visual_attr = false;
        if (!empty($attributes)) {
            foreach ($attributes as $attr_key => $attr_obj) {
                if (!is_object($attr_obj)) continue;
                $label_attr = wc_attribute_label($attr_key, $product);
                if (!$this->is_color_or_visual_attribute($attr_key) && !$this->is_color_or_visual_attribute($label_attr)) continue;
                $found_visual_attr = true;
                ?>
                <div class="ss-attr-group-block" style="margin-bottom:20px;">
                    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;margin:8px 0 12px 0;padding-bottom:8px;border-bottom:1px solid #E2E8F0;">
                        <h3 style="margin:0;font-size:14px;color:#0F172A;">🎨 Thuộc tính: <strong><?php echo esc_html($label_attr); ?></strong></h3>
                        <button type="button" class="button button-primary ss-bulk-pick-imgs">⚡ Chọn nhanh nhiều ảnh 1 lần</button>
                    </div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fill, minmax(225px, 1fr));gap:12px;">
                    <?php
                    if ($attr_obj->is_taxonomy()) {
                        $terms = wc_get_product_terms($post_id, $attr_obj->get_name(), array('fields' => 'all'));
                        foreach ($terms as $t) {
                            $img_id = $this->resolve_option_image_id($product, $attr_key, $t->slug, $t->term_id, $saved_map, array());
                            $this->render_admin_swatch_card($t->slug, $t->name, $img_id);
                        }
                    } else {
                        foreach ($attr_obj->get_options() as $opt_name) {
                            $opt_slug = sanitize_title($opt_name);
                            $img_id = $this->resolve_option_image_id($product, $attr_key, $opt_name, 0, $saved_map, array());
                            $this->render_admin_swatch_card($opt_slug, $opt_name, $img_id);
                        }
                    }
                    ?>
                    </div>
                </div>
                <?php
            }
        }
        if (!$found_visual_attr) {
            echo '<div style="padding:20px;background:#F8FAFC;border:1px dashed #94A3B8;border-radius:8px;text-align:center;color:#475569;">Chưa có phân loại Màu Sắc nào. Hãy thêm thuộc tính Màu Sắc ở tab <strong>Thuộc tính</strong> và bấm <strong>Lưu thuộc tính</strong>!</div>';
        }
        return ob_get_clean();
    }

    public function render_product_swatch_panel() {
        global $post;
        $nonce = wp_create_nonce('ss_swatch_panel_nonce');
        ?>
        <div id="ss_color_swatches_panel" class="panel woocommerce_options_panel" style="padding:16px 20px;">
            <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;background:#FFF7ED;border:1px solid #FDBA74;padding:10px 14px;border-radius:8px;margin-bottom:16px;color:#9A3412;font-size:12.5px;">
                <div><strong>💡 Gắn hình ảnh cho từng phân loại Màu:</strong> Chọn ảnh xong nhớ bấm <strong>Đăng / Cập nhật</strong> sản phẩm.</div>
                <button type="button" id="ssRefreshColorListBtn" class="button button-small">🔄 Làm mới danh sách màu</button>
            </div>
            <div id="ssSwatchPanelDynamicBody"><?php echo $this->get_swatch_panel_inner_html($post->ID); ?></div>
        </div>
        <script>
        jQuery(function($){
            var postId = <?php echo intval($post->ID); ?>, nonce = '<?php echo esc_js($nonce); ?>';
            function reloadSsColorPanel(){
                var bodyWrap = $('#ssSwatchPanelDynamicBody');
                var currentImgs = {};
                bodyWrap.find('.ss-sw-img-input').each(function(){
                    var m = ($(this).attr('name') || '').match(/ss_prod_sw_img\[([^\]]+)\]/);
                    if(m && m[1] && $(this).val()) currentImgs[m[1]] = $(this).val();
                });
                bodyWrap.css('opacity', '0.5');
                $.post(ajaxurl, { action: 'ss_reload_swatch_panel', security: nonce, post_id: postId, current_imgs: currentImgs }, function(res){
                    bodyWrap.css('opacity', '1');
                    if(res && res.success && res.data && res.data.html) bodyWrap.html(res.data.html);
                });
            }
            $(document).ajaxComplete(function(e, xhr, settings){
                if(settings && typeof settings.data === 'string' && settings.data.indexOf('action=woocommerce_save_attributes') !== -1) reloadSsColorPanel();
            });
            $(document).on('click', '#ssRefreshColorListBtn', function(e){ e.preventDefault(); reloadSsColorPanel(); });
            $(document).on('click', '.ss-pick-swatch-img', function(e){
                e.preventDefault();
                var card = $(this).closest('.ss-admin-sw-card');
                var frame = wp.media({ title: 'Chọn ảnh cho màu: ' + card.attr('data-color-label'), button: { text: 'Dùng ảnh này' }, multiple: false });
                frame.on('select', function(){
                    var att = frame.state().get('selection').first().toJSON();
                    var thumb = (att.sizes && att.sizes.thumbnail) ? att.sizes.thumbnail.url : att.url;
                    card.find('.ss-sw-img-input').val(att.id);
                    card.find('.ss-sw-preview').html('<img src="' + thumb + '" style="width:100%;height:100%;object-fit:cover;" />');
                    card.find('.ss-remove-swatch-img').show();
                });
                frame.open();
            });
            $(document).on('click', '.ss-bulk-pick-imgs', function(e){
                e.preventDefault();
                var group = $(this).closest('.ss-attr-group-block');
                var frame = wp.media({ title: 'Giữ Ctrl / Shift chọn nhiều ảnh theo thứ tự màu', button: { text: 'Điền vào các màu' }, multiple: true });
                frame.on('select', function(){
                    var sel = frame.state().get('selection').toArray();
                    var cards = group.find('.ss-admin-sw-card').filter(function(){ return !$(this).find('.ss-sw-img-input').val(); });
                    if(!cards.length) cards = group.find('.ss-admin-sw-card');
                    sel.forEach(function(it, idx){
                        if(idx >= cards.length) return;
                        var att = it.toJSON();
                        var thumb = (att.sizes && att.sizes.thumbnail) ? att.sizes.thumbnail.url : att.url;
                        var c = $(cards[idx]);
                        c.find('.ss-sw-img-input').val(att.id);
                        c.find('.ss-sw-preview').html('<img src="' + thumb + '" style="width:100%;height:100%;object-fit:cover;" />');
                        c.find('.ss-remove-swatch-img').show();
                    });
                });
                frame.open();
            });
            $(document).on('click', '.ss-remove-swatch-img', function(e){
                e.preventDefault();
                var card = $(this).closest('.ss-admin-sw-card');
                card.find('.ss-sw-img-input').val('');
                card.find('.ss-sw-preview').html('<span style="font-size:10.5px;color:#94A3B8;text-align:center;">+ Chọn<br>ảnh</span>');
                $(this).hide();
            });
        });
        </script>
        <?php
    }

    private function render_admin_swatch_card($field_key, $label, $img_id) {
        $thumb = $img_id > 0 ? wp_get_attachment_image_url($img_id, 'thumbnail') : '';
        ?>
        <div class="ss-admin-sw-card" data-color-label="<?php echo esc_attr($label); ?>" style="display:flex;align-items:center;gap:10px;padding:10px;border:1px solid #CBD5E1;border-radius:8px;background:#F8FAFC;">
            <div class="ss-sw-preview ss-pick-swatch-img" style="width:54px;height:64px;border:1px dashed #94A3B8;border-radius:6px;background:#FFF;display:flex;align-items:center;justify-content:center;cursor:pointer;flex-shrink:0;overflow:hidden;">
                <?php echo $thumb ? '<img src="' . esc_url($thumb) . '" style="width:100%;height:100%;object-fit:cover;" />' : '<span style="font-size:10.5px;color:#94A3B8;text-align:center;">+ Chọn<br>ảnh</span>'; ?>
            </div>
            <div style="min-width:0;flex:1;">
                <div style="font-weight:700;font-size:13px;color:#0F172A;margin-bottom:6px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?php echo esc_html($label); ?></div>
                <input type="hidden" class="ss-sw-img-input" name="ss_prod_sw_img[<?php echo esc_attr($field_key); ?>]" value="<?php echo $img_id > 0 ? intval($img_id) : ''; ?>" />
                <button type="button" class="button button-small ss-pick-swatch-img">Chọn ảnh</button>
                <a href="#" class="ss-remove-swatch-img" style="color:#DC2626;font-size:11.5px;margin-left:6px;text-decoration:none;<?php echo $img_id > 0 ? '' : 'display:none;'; ?>">Xóa</a>
            </div>
        </div>
        <?php
    }

    public function save_product_swatch_panel($post_id) {
        if (isset($_POST['ss_prod_sw_img']) && is_array($_POST['ss_prod_sw_img'])) {
            $clean = array();
            foreach ($_POST['ss_prod_sw_img'] as $k => $v) {
                if (intval($v) > 0) $clean[sanitize_text_field($k)] = intval($v);
            }
            update_post_meta($post_id, $this->product_meta_key, $clean);
            $this->clear_product_swatch_cache($post_id);
        }
    }

    public function add_attribute_types($types) {
        $types['color']  = 'Màu sắc (Swatches)';
        $types['image']  = 'Hình ảnh (Swatches)';
        $types['button'] = 'Nút bấm Size (Button)';
        return $types;
    }

    public function init_attribute_term_hooks() {
        $taxonomies = wc_get_attribute_taxonomies();
        if (empty($taxonomies)) return;
        foreach ($taxonomies as $tax) {
            $name = wc_attribute_taxonomy_name($tax->attribute_name);
            add_action($name . '_add_form_fields', array($this, 'add_term_fields'));
            add_action($name . '_edit_form_fields', array($this, 'edit_term_fields'), 10, 2);
            add_action('created_' . $name, array($this, 'save_term_fields'));
            add_action('edited_' . $name, array($this, 'save_term_fields'));
        }
    }

    public function add_term_fields() {
        ?>
        <div class="form-field">
            <label>Mã màu chính</label>
            <input type="text" class="ss-wp-color" name="product_attribute_color" value="" />
        </div>
        <div class="form-field">
            <label><input type="checkbox" name="is_dual_color" value="yes" /> Phối màu thứ 2 (Dual Color)</label>
            <input type="text" class="ss-wp-color" name="secondary_color" value="" />
        </div>
        <?php
    }

    public function edit_term_fields($term) {
        $c1 = get_term_meta($term->term_id, 'product_attribute_color', true) ?: get_term_meta($term->term_id, 'ux_color', true);
        $dual = get_term_meta($term->term_id, 'is_dual_color', true);
        $c2 = get_term_meta($term->term_id, 'secondary_color', true);
        ?>
        <tr class="form-field">
            <th><label>Mã màu chính</label></th>
            <td><input type="text" class="ss-wp-color" name="product_attribute_color" value="<?php echo esc_attr($c1); ?>" /></td>
        </tr>
        <tr class="form-field">
            <th><label>Phối màu thứ 2</label></th>
            <td>
                <label style="display:block;margin-bottom:6px;"><input type="checkbox" name="is_dual_color" value="yes" <?php checked($dual, 'yes'); ?> /> Bật màu kép 2 nửa</label>
                <input type="text" class="ss-wp-color" name="secondary_color" value="<?php echo esc_attr($c2); ?>" />
            </td>
        </tr>
        <?php
    }

    public function save_term_fields($term_id) {
        if (isset($_POST['product_attribute_color'])) {
            $c1 = sanitize_text_field($_POST['product_attribute_color']);
            update_term_meta($term_id, 'product_attribute_color', $c1);
            update_term_meta($term_id, 'ux_color', $c1);
        }
        update_term_meta($term_id, 'is_dual_color', isset($_POST['is_dual_color']) ? 'yes' : 'no');
        if (isset($_POST['secondary_color'])) {
            update_term_meta($term_id, 'secondary_color', sanitize_text_field($_POST['secondary_color']));
        }
    }

    /* =========================================================================
       TRANG QUẢN TRỊ FULL SETTINGS (5 TABS)
       ========================================================================= */
    public function enqueue_admin_assets($hook) {
        if ($hook === 'post.php' || $hook === 'post-new.php' || strpos($hook, 'ss-swatches-pro') !== false || strpos($hook, 'edit-tags.php') !== false || strpos($hook, 'term.php') !== false) {
            wp_enqueue_style('wp-color-picker');
            wp_enqueue_script('wp-color-picker');
            wp_enqueue_media();
            wp_add_inline_script('wp-color-picker', 'jQuery(function($){ $(".ss-wp-color").wpColorPicker(); });');
        }
    }

    public function register_admin_menu() {
        add_submenu_page('sumstore-core-booster', 'SumStore Swatches Pro', 'Biến thể Swatches Pro', 'manage_woocommerce', 'ss-swatches-pro', array($this, 'render_settings_page'));
    }

    public function register_settings_init() {
        register_setting('ss_swatches_group', $this->opt_key, array($this, 'sanitize_settings'));
    }

    public function sanitize_settings($input) {
        $defs = $this->get_defaults();
        $out  = array();

        $checkboxes = array('enable_product', 'enable_archive', 'auto_convert_button', 'show_selected_label', 'clear_on_reselect', 'generate_variation_url', 'hover_swap_single');
        foreach ($checkboxes as $cb) {
            $out[$cb] = !empty($input[$cb]) ? '1' : '0';
        }

        $ints = array('img_box_width', 'img_box_height', 'color_box_size', 'btn_height', 'btn_font_size', 'swatch_gap', 'single_max_items', 'archive_width', 'archive_height', 'archive_dot_size', 'archive_limit');
        foreach ($ints as $ik) {
            $out[$ik] = isset($input[$ik]) ? max(0, intval($input[$ik])) : $defs[$ik];
        }

        $texts = array('outofstock_behavior', 'swatch_display_mode', 'image_shape', 'button_shape', 'active_effect', 'primary_color', 'active_bg_color', 'border_color', 'tooltip_mode', 'single_align', 'archive_position', 'archive_align', 'archive_style', 'archive_shape', 'archive_trigger', 'archive_attribute');
        foreach ($texts as $tk) {
            $out[$tk] = isset($input[$tk]) ? sanitize_text_field($input[$tk]) : $defs[$tk];
        }

        $this->purge_all_swatch_caches();
        return $out;
    }

    public function render_settings_page() {
        $s = $this->settings;
        $purge_url = wp_nonce_url(admin_url('admin.php?page=ss-swatches-pro&ss_action=purge_cache'), 'ss_quick_action');
        $reset_url = wp_nonce_url(admin_url('admin.php?page=ss-swatches-pro&ss_action=reset_defaults'), 'ss_quick_action');
        ?>
        <style>
            .ss-adm-wrap{max-width:980px;margin:20px 0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}
            .ss-adm-header{background:linear-gradient(135deg,#0F172A 0%,#1E293B 100%);color:#FFF;padding:22px 26px;border-radius:14px;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:14px;margin-bottom:18px;box-shadow:0 10px 25px rgba(15,23,42,.12)}
            .ss-adm-header h1{color:#FFF;margin:0;font-size:21px;font-weight:800}
            .ss-adm-header p{color:#94A3B8;margin:4px 0 0 0;font-size:13px}
            .ss-adm-tabs{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px}
            .ss-tab-btn{padding:10px 18px;border-radius:10px;border:1px solid #CBD5E1;background:#FFF;color:#334155;font-size:13.5px;font-weight:700;cursor:pointer;transition:all .15s}
            .ss-tab-btn:hover{border-color:#EA580C;color:#EA580C}
            .ss-tab-btn.active{background:#EA580C;border-color:#EA580C;color:#FFF;box-shadow:0 4px 12px rgba(234,88,12,.28)}
            .ss-tab-panel{display:none;background:#FFF;border:1px solid #CBD5E1;border-radius:14px;padding:22px 26px;box-shadow:0 4px 16px rgba(15,23,42,.04)}
            .ss-tab-panel.active{display:block}
            .ss-tab-panel h2{margin:0 0 16px 0;padding-bottom:10px;border-bottom:1px solid #E2E8F0;font-size:16px;color:#0F172A}
            .ss-adm-wrap .form-table th{width:250px;font-weight:700;color:#1E293B;padding:14px 10px 14px 0}
            .ss-adm-wrap .form-table td{padding:12px 10px}
            .ss-hint{display:block;font-size:12px;color:#64748B;margin-top:4px}
            .ss-num-in{width:76px!important;text-align:center;font-weight:700}
        </style>

        <div class="ss-adm-wrap">
            <?php if (isset($_GET['ss_msg']) && $_GET['ss_msg'] === 'purged'): ?>
                <div class="notice notice-success is-dismissible"><p><strong>✅ Đã dọn sạch toàn bộ Cache Swatches & Redis Object Cache!</strong></p></div>
            <?php elseif (isset($_GET['ss_msg']) && $_GET['ss_msg'] === 'reset'): ?>
                <div class="notice notice-warning is-dismissible"><p><strong>🔄 Đã khôi phục cài đặt chuẩn mặc định của SumStore!</strong></p></div>
            <?php elseif (isset($_GET['settings-updated'])): ?>
                <div class="notice notice-success is-dismissible"><p><strong>✅ Đã lưu cấu hình và tự động làm mới Cache Swatches!</strong></p></div>
            <?php endif; ?>

            <div class="ss-adm-header">
                <div>
                    <h1>⚡ SumStore Light Swatches Pro <span style="font-size:12px;background:#EA580C;padding:2px 8px;border-radius:99px;vertical-align:middle;margin-left:6px;">v3.4 Complete</span></h1>
                    <p>Siêu nhẹ • Đổi ảnh mượt cả Trang chi tiết &amp; Trang danh mục (Tương thích WebP &lt;picture&gt;)</p>
                </div>
                <div style="display:flex;gap:8px;">
                    <a href="<?php echo esc_url($purge_url); ?>" class="button">🔄 Xóa Cache Swatches</a>
                    <a href="<?php echo esc_url($reset_url); ?>" class="button" onclick="return confirm('Khôi phục toàn bộ cài đặt về mặc định?');">↺ Mặc định</a>
                </div>
            </div>

            <div class="ss-adm-tabs">
                <button type="button" class="ss-tab-btn active" data-tab="tab-general">⚙️ 1. Chung &amp; Hành Vi</button>
                <button type="button" class="ss-tab-btn" data-tab="tab-style">🎨 2. Phong Cách &amp; Khung Viền</button>
                <button type="button" class="ss-tab-btn" data-tab="tab-product">👕 3. Trang Sản Phẩm</button>
                <button type="button" class="ss-tab-btn" data-tab="tab-archive">🏪 4. Trang Danh Mục (Shop)</button>
                <button type="button" class="ss-tab-btn" data-tab="tab-guide">🚀 5. Hướng Dẫn &amp; Tối Ưu</button>
            </div>

            <form method="post" action="options.php">
                <?php settings_fields('ss_swatches_group'); ?>

                <div id="tab-general" class="ss-tab-panel active">
                    <h2>Cài đặt chung &amp; Hành vi tương tác</h2>
                    <table class="form-table">
                        <tr>
                            <th>Kích hoạt Trang sản phẩm</th>
                            <td><label><input type="checkbox" name="<?php echo $this->opt_key; ?>[enable_product]" value="1" <?php checked($s['enable_product'], '1'); ?> /> Bật Ô ảnh / Màu / Nút Size trên trang chi tiết sản phẩm &amp; Quick View</label></td>
                        </tr>
                        <tr>
                            <th>Kích hoạt Trang danh mục</th>
                            <td><label><input type="checkbox" name="<?php echo $this->opt_key; ?>[enable_archive]" value="1" <?php checked($s['enable_archive'], '1'); ?> /> Hiển thị dãy phân loại màu dưới sản phẩm ngoài trang Cửa hàng / Danh mục</label></td>
                        </tr>
                        <tr>
                            <th>Chuyển Dropdown thành Nút bấm</th>
                            <td><label><input type="checkbox" name="<?php echo $this->opt_key; ?>[auto_convert_button]" value="1" <?php checked($s['auto_convert_button'], '1'); ?> /> Tự động biến mọi ô chọn xổ xuống (Kích thước Áo, Size Giày...) thành Nút bấm</label></td>
                        </tr>
                        <tr>
                            <th>Hiện tên phân loại đang chọn</th>
                            <td><label><input type="checkbox" name="<?php echo $this->opt_key; ?>[show_selected_label]" value="1" <?php checked($s['show_selected_label'], '1'); ?> /> Hiển thị tên màu/size ngay cạnh tiêu đề (VD: <code>Màu Sắc: Cam</code>)</label></td>
                        </tr>
                        <tr>
                            <th>Bấm lần 2 để bỏ chọn</th>
                            <td><label><input type="checkbox" name="<?php echo $this->opt_key; ?>[clear_on_reselect]" value="1" <?php checked($s['clear_on_reselect'], '1'); ?> /> Cho phép bấm lại vào nút đang chọn để hủy chọn &amp; trả lại ảnh gốc</label></td>
                        </tr>
                        <tr>
                            <th>Đổi ảnh lớn khi rê chuột (PC)</th>
                            <td><label><input type="checkbox" name="<?php echo $this->opt_key; ?>[hover_swap_single]" value="1" <?php checked($s['hover_swap_single'], '1'); ?> /> Rê chuột qua ô ảnh nhỏ là xem thử ngay ảnh lớn bên trái</label></td>
                        </tr>
                        <tr>
                            <th>Tạo đường dẫn URL theo màu</th>
                            <td><label><input type="checkbox" name="<?php echo $this->opt_key; ?>[generate_variation_url]" value="1" <?php checked($s['generate_variation_url'], '1'); ?> /> Tự động cập nhật thanh địa chỉ (<code>?attribute_pa_mau-sac=...</code>) khi chọn màu</label></td>
                        </tr>
                        <tr>
                            <th>Xử lý phân loại Hết hàng</th>
                            <td>
                                <select name="<?php echo $this->opt_key; ?>[outofstock_behavior]">
                                    <option value="cross" <?php selected($s['outofstock_behavior'], 'cross'); ?>>Làm mờ + Gạch chéo đỏ (Chuẩn thương mại điện tử)</option>
                                    <option value="blur" <?php selected($s['outofstock_behavior'], 'blur'); ?>>Chỉ làm mờ nút hết hàng</option>
                                    <option value="hide" <?php selected($s['outofstock_behavior'], 'hide'); ?>>Ẩn hoàn toàn nút hết hàng</option>
                                </select>
                            </td>
                        </tr>
                    </table>
                </div>

                <div id="tab-style" class="ss-tab-panel">
                    <h2>Phong cách hiển thị, Hình dáng Khung &amp; Màu sắc</h2>
                    <table class="form-table">
                        <tr>
                            <th>Phong cách nút Phân loại Màu</th>
                            <td>
                                <select name="<?php echo $this->opt_key; ?>[swatch_display_mode]">
                                    <option value="image_box" <?php selected($s['swatch_display_mode'], 'image_box'); ?>>Ô ảnh đứng chuẩn Beyono (Chỉ hiện hình mẫu rõ nét)</option>
                                    <option value="image_square" <?php selected($s['swatch_display_mode'], 'image_square'); ?>>Ô ảnh vuông tỉ lệ 1:1</option>
                                    <option value="pill_img" <?php selected($s['swatch_display_mode'], 'pill_img'); ?>>Viên thuốc Shopee (Ảnh nhỏ bên trái + Chữ tên màu bên phải)</option>
                                    <option value="color_only" <?php selected($s['swatch_display_mode'], 'color_only'); ?>>Chỉ hiện Ô mã màu (Vẫn tự đổi ảnh lớn khi bấm)</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th>Hình dáng khung Ô Ảnh &amp; Màu</th>
                            <td>
                                <select name="<?php echo $this->opt_key; ?>[image_shape]">
                                    <option value="rounded" <?php selected($s['image_shape'], 'rounded'); ?>>Bo góc hiện đại (8px - Khuyên dùng)</option>
                                    <option value="square" <?php selected($s['image_shape'], 'square'); ?>>Khung vuông vức sắc nét (2px)</option>
                                    <option value="soft" <?php selected($s['image_shape'], 'soft'); ?>>Bo góc bầu mềm mại (14px)</option>
                                    <option value="circle" <?php selected($s['image_shape'], 'circle'); ?>>Khung hình tròn (Circle)</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th>Hình dáng khung Nút chữ (Size)</th>
                            <td>
                                <select name="<?php echo $this->opt_key; ?>[button_shape]">
                                    <option value="rounded" <?php selected($s['button_shape'], 'rounded'); ?>>Chữ nhật bo góc nhẹ (6px)</option>
                                    <option value="square" <?php selected($s['button_shape'], 'square'); ?>>Khung vuông góc cạnh (2px)</option>
                                    <option value="pill" <?php selected($s['button_shape'], 'pill'); ?>>Viên thuốc bo tròn 2 đầu (Pill)</option>
                                    <option value="circle" <?php selected($s['button_shape'], 'circle'); ?>>Nút tròn đều (S, M, L, 40, 41...)</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th>Hiệu ứng đánh dấu ô đang chọn</th>
                            <td>
                                <select name="<?php echo $this->opt_key; ?>[active_effect]">
                                    <option value="shopee_tick" <?php selected($s['active_effect'], 'shopee_tick'); ?>>Viền màu nổi bật + Góc tích ✓ kiểu Shopee</option>
                                    <option value="border_glow" <?php selected($s['active_effect'], 'border_glow'); ?>>Chỉ đổi màu viền + Đổ bóng nhẹ tinh tế</option>
                                    <option value="solid_size" <?php selected($s['active_effect'], 'solid_size'); ?>>Tô kín nền màu chủ đạo cho nút chữ Size khi chọn</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th>Kiểu Tooltip khi rê chuột</th>
                            <td>
                                <select name="<?php echo $this->opt_key; ?>[tooltip_mode]">
                                    <option value="image_text" <?php selected($s['tooltip_mode'], 'image_text'); ?>>Hiện Ảnh phóng to + Tên màu (Pro Preview Tooltip)</option>
                                    <option value="text" <?php selected($s['tooltip_mode'], 'text'); ?>>Chỉ hiện chữ Tên màu gọn nhẹ</option>
                                    <option value="none" <?php selected($s['tooltip_mode'], 'none'); ?>>Tắt Tooltip</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th>Màu chủ đạo khi Chọn / Rê chuột</th>
                            <td><input type="text" class="ss-wp-color" name="<?php echo $this->opt_key; ?>[primary_color]" value="<?php echo esc_attr($s['primary_color']); ?>" /></td>
                        </tr>
                        <tr>
                            <th>Màu nền nút đang chọn</th>
                            <td><input type="text" class="ss-wp-color" name="<?php echo $this->opt_key; ?>[active_bg_color]" value="<?php echo esc_attr($s['active_bg_color']); ?>" /></td>
                        </tr>
                        <tr>
                            <th>Màu viền khung mặc định</th>
                            <td><input type="text" class="ss-wp-color" name="<?php echo $this->opt_key; ?>[border_color]" value="<?php echo esc_attr($s['border_color']); ?>" /></td>
                        </tr>
                    </table>
                </div>

                <div id="tab-product" class="ss-tab-panel">
                    <h2>Kích thước &amp; Bố cục tại Trang Chi Tiết Sản Phẩm</h2>
                    <table class="form-table">
                        <tr>
                            <th>Kích thước Ô Ảnh (Rộng × Cao)</th>
                            <td>
                                Rộng: <input type="number" class="ss-num-in" name="<?php echo $this->opt_key; ?>[img_box_width]" value="<?php echo intval($s['img_box_width']); ?>" /> px &nbsp;×&nbsp;
                                Cao: <input type="number" class="ss-num-in" name="<?php echo $this->opt_key; ?>[img_box_height]" value="<?php echo intval($s['img_box_height']); ?>" /> px
                            </td>
                        </tr>
                        <tr>
                            <th>Kích thước Ô Mã Màu đơn</th>
                            <td><input type="number" class="ss-num-in" name="<?php echo $this->opt_key; ?>[color_box_size]" value="<?php echo intval($s['color_box_size']); ?>" /> px</td>
                        </tr>
                        <tr>
                            <th>Chiều cao &amp; Cỡ chữ Nút Size</th>
                            <td>
                                Cao tối thiểu: <input type="number" class="ss-num-in" name="<?php echo $this->opt_key; ?>[btn_height]" value="<?php echo intval($s['btn_height']); ?>" /> px &nbsp;|&nbsp;
                                Cỡ chữ: <input type="number" class="ss-num-in" name="<?php echo $this->opt_key; ?>[btn_font_size]" value="<?php echo intval($s['btn_font_size']); ?>" /> px
                            </td>
                        </tr>
                        <tr>
                            <th>Khoảng cách giữa các nút</th>
                            <td><input type="number" class="ss-num-in" name="<?php echo $this->opt_key; ?>[swatch_gap]" value="<?php echo intval($s['swatch_gap']); ?>" /> px</td>
                        </tr>
                        <tr>
                            <th>Căn lề dãy nút chọn</th>
                            <td>
                                <select name="<?php echo $this->opt_key; ?>[single_align]">
                                    <option value="left" <?php selected($s['single_align'], 'left'); ?>>Căn trái (Chuẩn mặc định)</option>
                                    <option value="center" <?php selected($s['single_align'], 'center'); ?>>Căn giữa</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th>Thu gọn khi quá nhiều màu</th>
                            <td>
                                Hiện tối đa: <input type="number" class="ss-num-in" name="<?php echo $this->opt_key; ?>[single_max_items]" value="<?php echo intval($s['single_max_items']); ?>" /> ô
                                <span class="ss-hint">Điền <code>0</code> để luôn hiện tất cả màu.</span>
                            </td>
                        </tr>
                    </table>
                </div>

                <div id="tab-archive" class="ss-tab-panel">
                    <h2>Tùy chỉnh hiển thị ngoài Trang Danh Mục / Cửa Hàng (Flatsome)</h2>
                    <table class="form-table">
                        <tr>
                            <th>Chỗ xuất hiện trên thẻ sản phẩm</th>
                            <td>
                                <select name="<?php echo $this->opt_key; ?>[archive_position]">
                                    <option value="before_title" <?php selected($s['archive_position'], 'before_title'); ?>>Ngay dưới ảnh sản phẩm (Phía trên tên sản phẩm)</option>
                                    <option value="after_title" <?php selected($s['archive_position'], 'after_title'); ?>>Giữa tên sản phẩm và giá tiền</option>
                                    <option value="after_price" <?php selected($s['archive_position'], 'after_price'); ?>>Phía dưới giá tiền sản phẩm (Mặc định gọn đẹp)</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th>Căn lề ngoài danh mục</th>
                            <td>
                                <select name="<?php echo $this->opt_key; ?>[archive_align]">
                                    <option value="auto" <?php selected($s['archive_align'], 'auto'); ?>>Tự động theo khung chữ của Flatsome</option>
                                    <option value="left" <?php selected($s['archive_align'], 'left'); ?>>Luôn căn trái</option>
                                    <option value="center" <?php selected($s['archive_align'], 'center'); ?>>Luôn căn giữa</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th>Phong cách ngoài danh mục</th>
                            <td>
                                <select name="<?php echo $this->opt_key; ?>[archive_style]">
                                    <option value="image_first" <?php selected($s['archive_style'], 'image_first'); ?>>Ưu tiên hiện Ô ảnh mẫu thu nhỏ (Chưa có ảnh mới hiện chấm màu)</option>
                                    <option value="color_dots" <?php selected($s['archive_style'], 'color_dots'); ?>>Chỉ hiện các Chấm màu gọn nhẹ (Vẫn đổi ảnh sản phẩm khi bấm/rê chuột)</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th>Hình dáng ô ngoài danh mục</th>
                            <td>
                                <select name="<?php echo $this->opt_key; ?>[archive_shape]">
                                    <option value="rounded" <?php selected($s['archive_shape'], 'rounded'); ?>>Bo góc nhẹ (5px)</option>
                                    <option value="square" <?php selected($s['archive_shape'], 'square'); ?>>Khung vuông vức</option>
                                    <option value="circle" <?php selected($s['archive_shape'], 'circle'); ?>>Hình tròn</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th>Kích thước Ô Ảnh nhỏ danh mục</th>
                            <td>
                                Rộng: <input type="number" class="ss-num-in" name="<?php echo $this->opt_key; ?>[archive_width]" value="<?php echo intval($s['archive_width']); ?>" /> px &nbsp;×&nbsp;
                                Cao: <input type="number" class="ss-num-in" name="<?php echo $this->opt_key; ?>[archive_height]" value="<?php echo intval($s['archive_height']); ?>" /> px
                                &nbsp;|&nbsp; Cỡ chấm màu: <input type="number" class="ss-num-in" name="<?php echo $this->opt_key; ?>[archive_dot_size]" value="<?php echo intval($s['archive_dot_size']); ?>" /> px
                            </td>
                        </tr>
                        <tr>
                            <th>Số lượng hiển thị tối đa</th>
                            <td><input type="number" class="ss-num-in" name="<?php echo $this->opt_key; ?>[archive_limit]" value="<?php echo intval($s['archive_limit']); ?>" /> mẫu</td>
                        </tr>
                        <tr>
                            <th>Thao tác đổi ảnh thẻ sản phẩm</th>
                            <td>
                                <select name="<?php echo $this->opt_key; ?>[archive_trigger]">
                                    <option value="hover_click" <?php selected($s['archive_trigger'], 'hover_click'); ?>>Rê chuột (PC) + Chạm (Điện thoại)</option>
                                    <option value="click_only" <?php selected($s['archive_trigger'], 'click_only'); ?>>Chỉ đổi ảnh khi Click / Chạm trực tiếp</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th>Chỉ định thuộc tính (Tùy chọn)</th>
                            <td><input type="text" name="<?php echo $this->opt_key; ?>[archive_attribute]" value="<?php echo esc_attr($s['archive_attribute']); ?>" placeholder="Để trống để tự dò Màu Sắc" /></td>
                        </tr>
                    </table>
                </div>

                <div id="tab-guide" class="ss-tab-panel">
                    <h2>Mẹo sử dụng nhanh &amp; Cơ chế tối ưu tốc độ</h2>
                    <ul style="line-height:1.8;color:#334155;font-size:13.5px;padding-left:18px;">
                        <li><strong>1. Gắn ảnh nhanh cho sản phẩm mới:</strong> Trong trang sửa Sản phẩm → mục <strong>Dữ liệu sản phẩm</strong> → bấm tab <strong>🖼️ Ảnh Phân Loại Màu</strong> → dùng nút <em>"⚡ Chọn nhanh nhiều ảnh 1 lần"</em>.</li>
                        <li><strong>2. Tương thích ShortPixel / LiteSpeed WebP:</strong> Đã tự động cập nhật cả thẻ <code>&lt;picture&gt;&lt;source&gt;</code> và lớp ảnh hover của Flatsome ngoài danh mục.</li>
                        <li><strong>3. Hiệu năng Cache:</strong> Dữ liệu ảnh ngoài trang danh mục được lưu Transient Cache 12 giờ, tự động làm mới riêng từng sản phẩm khi cập nhật bài.</li>
                    </ul>
                </div>

                <div style="margin-top:18px;">
                    <?php submit_button('💾 Lưu Tất Cả Cài Đặt', 'primary large', 'submit', false); ?>
                </div>
            </form>
        </div>

        <script>
        jQuery(function($){
            $('.ss-tab-btn').on('click', function(){
                var target = $(this).data('tab');
                $('.ss-tab-btn').removeClass('active');
                $(this).addClass('active');
                $('.ss-tab-panel').removeClass('active');
                $('#' + target).addClass('active');
                if(window.localStorage) localStorage.setItem('ss_sw_active_tab', target);
            });
            if(window.localStorage){
                var savedTab = localStorage.getItem('ss_sw_active_tab');
                if(savedTab && $('#' + savedTab).length){
                    $('.ss-tab-btn[data-tab="' + savedTab + '"]').trigger('click');
                }
            }
        });
        </script>
        <?php
    }
}
}
