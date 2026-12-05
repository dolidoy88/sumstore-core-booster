<?php
/**
 * Plugin Name: SumStore Light Swatches Pro
 * Description: Bộ biến thể Ô Hình Ảnh, Màu Sắc & Nút Size chuẩn Pro siêu nhẹ cho Flatsome & WooCommerce. Đầy đủ cài đặt, đổi ảnh mượt cả Trang sản phẩm & Trang danh mục (hỗ trợ cả thẻ <picture> WebP).
 * Version: 3.4.0
 * Author: SumStore Dev
 */

if (!defined('ABSPATH')) exit;

class SumStore_Light_Swatches_Pro {
    private $settings;
    private $opt_key = 'ss_swatches_pro_settings';
    private $product_meta_key = '_ss_product_color_images';
    private $cache_ver = 'v34_';
    private $rendered_loop_ids = array();

    public function __construct() {
        $this->settings = wp_parse_args(get_option($this->opt_key, array()), $this->get_defaults());

        add_filter('plugin_action_links_' . plugin_basename(__FILE__), array($this, 'add_plugin_action_links'));

        add_action('admin_menu', array($this, 'register_admin_menu'));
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
            foreach ($own_data as $k => $img_id) {
                if (intval($img_id) > 0) $map[(string)$k] = intval($img_id);
            }
        }

        $legacy_keys = array(
            '_wvs_product_attributes', 'wvs_product_attributes',
            'woo_variation_swatches_product_settings', '_woo_variation_swatches_product_settings',
            '_wvs_pro_swatch_option', 'wvs_pro_swatch_option',
            'swatch_type_options', '_swatch_type_options'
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
                    if (stripos($mk, 'swatch') !== false || stripos($mk, 'wvs') !== false) {
                        $unser = maybe_unserialize($mvals[0]);
                        if (is_array($unser)) $this->extract_images_recursive($unser, $map);
                    }
                }
            }
        }
        return $map;
    }

    private function extract_images_recursive($arr, &$map, $parent_key = '') {
        if (!is_array($arr)) return;
        foreach (array('image_id', 'product_attribute_image', 'image', 'thumb_id', 'attachment_id', 'ux_image') as $ik) {
            if (isset($arr[$ik]) && is_numeric($arr[$ik]) && intval($arr[$ik]) > 0 && $parent_key !== '') {
                $id = intval($arr[$ik]);
                if (!isset($map[(string)$parent_key])) $map[(string)$parent_key] = $id;
                if (is_numeric($parent_key)) {
                    $term_obj = get_term(intval($parent_key));
                    if ($term_obj && !is_wp_error($term_obj)) {
                        if (!isset($map[$term_obj->slug])) $map[$term_obj->slug] = $id;
                        if (!isset($map[md5($term_obj->slug)])) $map[md5($term_obj->slug)] = $id;
                    }
                }
            }
        }
        foreach ($arr as $k => $v) {
            if (is_array($v)) {
                $next_parent = ($k === 'terms' || $k === 'attributes') ? $parent_key : (string)$k;
                $this->extract_images_recursive($v, $map, $next_parent);
            }
        }
    }

    private function resolve_option_image_id($product, $attribute, $slug_or_val, $term_id = 0, $product_img_map = array(), $var_img_map = array()) {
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
        if (isset($var_img_map[$slug_low]) && intval($var_img_map[$slug_low]) > 0) {
            return intval($var_img_map[$slug_low]);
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
        $wc_key = wc_variation_attribute_name($attribute);
        foreach ($product->get_children() as $vid) {
            $v_obj = wc_get_product($vid);
            if (!$v_obj) continue;
            $v_attrs = $v_obj->get_variation_attributes();
            $val = isset($v_attrs[$wc_key]) ? $v_attrs[$wc_key] : '';
            if (!$val) continue;
            $own_id = intval($v_obj->get_image_id('edit'));
            if ($own_id > 0) {
                $nk = mb_strtolower(trim(rawurldecode((string)$val)), 'UTF-8');
                if (!isset($map[$nk])) $map[$nk] = $own_id;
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
            'xanh duong'=>'#2563EB','xanh bich'=>'#1D4ED8','xanh dam'=>'#1E3A8A','xanh la'=>'#16A34A',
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
        $max_items = intval($this->settings['single_max_items']);
        $align_cls = ($this->settings['single_align'] === 'center') ? ' ss-align-center' : '';

        $buttons = array();
        if (taxonomy_exists($attribute)) {
            $terms = wc_get_product_terms($product->get_id(), $attribute, array('fields' => 'all'));
            foreach ($terms as $term) {
                if (!in_array($term->slug, $options, true)) continue;
                $img_id = $is_visual ? $this->resolve_option_image_id($product, $attribute, $term->slug, $term->term_id, $prod_img_map, $var_img_map) : 0;
                $buttons[] = $this->build_single_btn($term->slug, $term->name, $is_visual, $term->term_id, $img_id, $args['selected'], count($buttons), $max_items);
            }
        } else {
            foreach ($options as $opt) {
                $img_id = $is_visual ? $this->resolve_option_image_id($product, $attribute, $opt, 0, $prod_img_map, $var_img_map) : 0;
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
                        foreach ($terms as $term) {
                            if (!in_array($term->slug, $attributes[$target_attr], true)) continue;
                            $img_id = $this->resolve_option_image_id($product, $target_attr, $term->slug, $term->term_id, $prod_img_map, $var_img_map);
                            $swap_url = '';
                            if ($img_id > 0) {
                                $swap_url = wp_get_attachment_image_url($img_id, 'woocommerce_thumbnail');
                                if (!$swap_url) $swap_url = wp_get_attachment_image_url($img_id, 'medium');
                                if (!$swap_url) $swap_url = wp_get_attachment_url($img_id);
                            }
                            $dot_url = $img_id > 0 ? (wp_get_attachment_image_url($img_id, 'woocommerce_gallery_thumbnail') ?: $swap_url) : '';
                            $items[] = array(
                                'label' => $term->name,
                                'img'   => $dot_url,
                                'swap'  => $swap_url,
                                'color' => $this->get_fallback_color($term->term_id, $term->name),
                            );
                        }
                    } else {
                        foreach ($attributes[$target_attr] as $opt_val) {
                            $img_id = $this->resolve_option_image_id($product, $target_attr, $opt_val, 0, $prod_img_map, $var_img_map);
                            $swap_url = '';
                            if ($img_id > 0) {
                                $swap_url = wp_get_attachment_image_url($img_id, 'woocommerce_thumbnail');
                                if (!$swap_url) $swap_url = wp_get_attachment_url($img_id);
                            }
                            $dot_url = $img_id > 0 ? (wp_get_attachment_image_url($img_id, 'woocommerce_gallery_thumbnail') ?: $swap_url) : '';
                            $items[] = array(
                                'label' => $opt_val,
                                'img'   => $dot_url,
                                'swap'  => $swap_url,
                                'color' => $this->get_fallback_color(0, $opt_val),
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
            $swap_src = !empty($it['swap']) ? $it['swap'] : (!empty($it['img']) ? $it['img'] : '');
            $data_swap = $swap_src ? ' data-swap-src="' . esc_url($swap_src) . '"' : '';
            $tip_attr  = '';
            if ($tip_mode !== 'none') {
                $tip_attr = ' data-tip-text="' . esc_attr($it['label']) . '"';
                if ($tip_mode === 'image_text' && $swap_src) {
                    $tip_attr .= ' data-tip-img="' . esc_url($swap_src) . '"';
                }
            }

            if ($arch_mode === 'image_first' && !empty($it['img'])) {
                echo '<button type="button" class="ss-arch-dot ss-arch-img"' . $data_swap . $tip_attr . '><img src="' . esc_url($it['img']) . '" alt="' . esc_attr($it['label']) . '" loading="lazy" /></button>';
            } elseif (!empty($it['color'])) {
                echo '<button type="button" class="ss-arch-dot ss-arch-color" style="background:' . esc_attr($it['color']) . ';"' . $data_swap . $tip_attr . '></button>';
            } elseif (!empty($it['img'])) {
                echo '<button type="button" class="ss-arch-dot ss-arch-img"' . $data_swap . $tip_attr . '><img src="' . esc_url($it['img']) . '" alt="' . esc_attr($it['label']) . '" loading="lazy" /></button>';
            } else {
                echo '<button type="button" class="ss-arch-mini-pill"' . $data_swap . $tip_attr . '>' . esc_html($it['label']) . '</button>';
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

                // 1. Vô hiệu hóa các thẻ <source srcset="..."> bên trong <picture> (ShortPixel / LiteSpeed WebP hay chặn đổi ảnh ở đây!)
                var pictureSources = boxImg.querySelectorAll('picture source');
                for (var s = 0; s < pictureSources.length; s++) {
                    pictureSources[s].setAttribute('srcset', newSrc);
                    pictureSources[s].removeAttribute('data-srcset');
                }

                // 2. Ẩn lớp ảnh thứ 2 khi hover của Flatsome (.back-image / .show-on-hover) để không đè che ảnh màu vừa chọn
                var backImgs = boxImg.querySelectorAll('.back-image, .show-on-hover');
                for (var b = 0; b < backImgs.length; b++) {
                    backImgs[b].style.opacity = '0';
                    backImgs[b].style.pointerEvents = 'none';
                }

                // 3. Lấy thẻ <img> chính của sản phẩm và đổ thẳng ảnh mới vào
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
                    mainImg.removeAttribute('srcset');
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
        /* Trang Danh Mục (Dùng thẻ button sạch CSS mặc định của Flatsome) */
        .ss-archive-swatches{display:flex;flex-wrap:wrap;align-items:center;gap:5px;margin:6px 0 5px 0;position:relative;z-index:20}
        .box-text.text-center .ss-archive-swatches,.ss-archive-swatches.ss-arch-center{justify-content:center}
        .ss-archive-swatches.ss-arch-left{justify-content:flex-start!important}
        button.ss-arch-dot{display:inline-flex!important;align-items:center!important;justify-content:center!important;overflow:hidden!important;cursor:pointer!important;background:#FFF!important;border:1.5px solid {$bdr}!important;transition:transform .15s ease,border-color .15s ease!important;flex-shrink:0!important;margin:0!important;min-height:0!important;line-height:1!important;box-shadow:none!important}
        button.ss-arch-dot.ss-arch-color{width:{$adot}px!important;height:{$adot}px!important;padding:0!important;border-radius:" . ($s['archive_shape'] === 'square' ? '3px' : '999px') . "!important;box-shadow:inset 0 0 0 1.5px #FFF!important}
        button.ss-arch-dot.ss-arch-img{width:{$aw}px!important;height:{$ah}px!important;border-radius:{$arch_rad}!important;padding:1px!important}
        button.ss-arch-dot img{width:100%!important;height:100%!important;object-fit:cover!important;object-position:top center!important;border-radius:inherit!important;display:block!important;pointer-events:none!important}
        button.ss-arch-dot:hover,button.ss-arch-dot.ss-arch-active{border:2px solid {$pri}!important;transform:scale(1.08)!important}
        button.ss-arch-mini-pill{font-size:10px!important;font-weight:700!important;padding:2px 6px!important;min-height:0!important;margin:0!important;border-radius:4px!important;border:1px solid {$bdr}!important;background:#F8FAFC!important;color:#334155!important;cursor:pointer!important}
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

        // JS Trang Chi Tiết Sản Phẩm (Giữ nguyên bản 3.3 đang hoạt động chuẩn xác)
        $js = "
        jQuery(function($){
            var allowReselect = {$reselect};
            var showLabel     = {$show_lbl};
            var genUrl        = {$gen_url};
            var hoverSingle   = {$hover_s};
            var origSlideData = null;

            function disarmWooDefaultVariationImages(form){
                if(form.data('ss_disarmed')) return;
                var vars = form.data('product_variations');
                if(Array.isArray(vars)){
                    vars.forEach(function(v){
                        var hasEmptyAttr = false;
                        if(v.attributes){
                            $.each(v.attributes, function(k, val){ if(val === '') hasEmptyAttr = true; });
                        }
                        if(hasEmptyAttr){
                            v.image = null;
                            v.image_id = 0;
                        }
                    });
                    form.data('ss_disarmed', true);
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
                var attrName = wrap.attr('data-attribute_name');
                var form     = wrap.closest('form.variations_form');
                var select   = form.find('select[name=\"' + attrName + '\"]');
                var val      = String(btn.attr('data-value'));

                disarmWooDefaultVariationImages(form);

                if(btn.hasClass('ss-selected') && allowReselect){
                    btn.removeClass('ss-selected');
                    select.val('').trigger('change');
                    if(btn.attr('data-full-img')) restoreOriginalFrame();
                } else {
                    wrap.find('.ss-swatch-item').removeClass('ss-selected');
                    btn.addClass('ss-selected');

                    var fImg = btn.attr('data-full-img');
                    var zImg = btn.attr('data-zoom-img') || fImg;
                    if(fImg) putImageIntoMainFrame(fImg, zImg);

                    select.val(val).trigger('change');

                    var currentColorBtn = form.find('.ss-swatch-item.ss-selected[data-full-img]').first();
                    if(currentColorBtn.length){
                        var keepImg  = currentColorBtn.attr('data-full-img');
                        var keepZoom = currentColorBtn.attr('data-zoom-img') || keepImg;
                        setTimeout(function(){ putImageIntoMainFrame(keepImg, keepZoom); }, 30);
                        setTimeout(function(){ putImageIntoMainFrame(keepImg, keepZoom); }, 120);
                    }
                }

                updateSelectedTextLabel(wrap);
                syncUrlParams(form);
            });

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
                    var attrName = wrap.attr('data-attribute_name');
                    var select = form.find('select[name=\"' + attrName + '\"]');
                    if(!select.length) return;
                    var curVal = String(select.val() || '');
                    var enabledVals = [];

                    select.find('option').each(function(){
                        var v = $(this).val();
                        if(v && !$(this).is(':disabled')) enabledVals.push(v);
                    });

                    if(Array.isArray(variations) && variations.length){
                        var otherSelected = {};
                        form.find('select[name^=\"attribute_\"]').each(function(){
                            var n = $(this).attr('name'), sv = $(this).val();
                            if(n !== attrName && sv) otherSelected[n] = sv;
                        });
                        var stockAllowed = [];
                        variations.forEach(function(vObj){
                            if(!vObj.is_in_stock) return;
                            var match = true;
                            $.each(otherSelected, function(k, sv){
                                if(vObj.attributes[k] && vObj.attributes[k] !== '' && vObj.attributes[k] !== sv) match = false;
                            });
                            if(match){
                                var tv = vObj.attributes[attrName];
                                if(tv === '') {
                                    enabledVals.forEach(function(ev){ if(stockAllowed.indexOf(ev)===-1) stockAllowed.push(ev); });
                                } else if(stockAllowed.indexOf(tv) === -1) {
                                    stockAllowed.push(tv);
                                }
                            }
                        });
                        enabledVals = enabledVals.filter(function(x){ return stockAllowed.indexOf(x) !== -1; });
                    }

                    wrap.find('.ss-swatch-item').each(function(){
                        var item = $(this);
                        var v = String(item.attr('data-value'));
                        if(curVal !== '') item.toggleClass('ss-selected', v === curVal);
                        item.toggleClass('ss-disabled', enabledVals.indexOf(v) === -1);
                    });
                    updateSelectedTextLabel(wrap);
                });
            }

            $(document).on('wc_variation_form woocommerce_update_variation_values found_variation', 'form.variations_form', function(){
                var f = $(this);
                setTimeout(function(){
                    checkStockStates(f);
                    var selColor = f.find('.ss-swatch-item.ss-selected[data-full-img]').first();
                    if(selColor.length){
                        putImageIntoMainFrame(selColor.attr('data-full-img'), selColor.attr('data-zoom-img'));
                    }
                }, 20);
            });

            $('form.variations_form').each(function(){
                var f = $(this);
                checkStockStates(f);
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
        add_submenu_page('woocommerce', 'SumStore Swatches Pro', '⚡ Swatches Pro', 'manage_woocommerce', 'ss-swatches-pro', array($this, 'render_settings_page'));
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
new SumStore_Light_Swatches_Pro();