<?php
/**
 * Plugin Name: Mxwlsoft Post Row Colors – Background Highlighter for Admin
 * Plugin URI: https://www.mxwlsoft.com/products/wordpress-plugins/mxwlsoft-post-row-colors
 * Description: Add custom background colors to post rows in the WordPress admin, with support for quick and bulk editing.
 * Version:     1.0.3
 * Author:      mxwlsoft
 * Author URI:  https://www.mxwlsoft.com
 * License:     GPLv2 or later
 * Text Domain: mxwlsoft-post-row-colors
 * Requires at least: 6.9
 * Requires PHP: 8.3
 */

// 防止直接访问
if (!defined('ABSPATH')) {
    exit;
}

/**
 * 主类
 */
class MxwlsoftPostRowColors
{

    /**
     * 自定义字段键名（JSON 格式存储）
     */
    const META_KEY = '_mprc_meta';

    /**
     * 预设调色板（可过滤）
     */
    private $palettes = [];

    /**
     * 当前支持的文章类型
     */
    private $supported_post_types = [];

    /**
     * 构造函数
     */
    public function __construct()
    {
        // 初始化预设调色板（允许通过过滤器自定义）
        $this->palettes = apply_filters('mprc_palettes', [
            '#f9c7c7', // 淡红
            '#f9e6c7', // 淡橙
            '#f9f9c7', // 淡黄
            '#c7f9c7', // 淡绿
            '#c7f9f9', // 淡青
            '#c7c7f9', // 淡蓝
            '#e6c7f9', // 淡紫
            '#f9c7f0', // 淡粉
            '#e0e0e0', // 浅灰
            '#ffffff', // 白色
        ]);

        // 挂钩
        add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
        add_action('add_meta_boxes', [$this, 'add_meta_boxes']);
        add_action('save_post', [$this, 'save_meta_box'], 10, 2);

        // 等待插件和主题在 init 上注册文章类型后，再挂载列表列
        add_action('wp_loaded', [$this, 'add_columns_for_supported_types']);

        add_action('restrict_manage_posts', [$this, 'render_color_filter'], 10, 2);
        add_action('pre_get_posts', [$this, 'filter_posts_by_color']);

        // 快速编辑
        add_action('quick_edit_custom_box', [$this, 'quick_edit_box'], 10, 2);

        // 批量编辑
        add_action('bulk_edit_custom_box', [$this, 'bulk_edit_box'], 10, 2);
    }

    /**
     * 获取背景颜色值（从 JSON 中提取）
     *
     * @param int $post_id
     * @return string 颜色值，为空字符串表示无颜色
     */
    private function get_background_color($post_id)
    {
        $meta = get_post_meta($post_id, self::META_KEY, true);

        if (empty($meta)) {
            return '';
        }

        // 解析 JSON
        $data = json_decode($meta, true);
        if (is_array($data) && isset($data['background_color'])) {
            return $data['background_color'];
        }

        return '';
    }

    /**
     * 更新背景颜色值（保存为 JSON 格式）
     *
     * @param int $post_id
     * @param string $color 颜色值，为空字符串则删除元数据
     */
    private function update_background_color($post_id, $color)
    {
        if (empty($color)) {
            delete_post_meta($post_id, self::META_KEY);
            return;
        }

        // 构建 JSON 对象，未来可扩展其他属性
        $data = [
            'background_color' => $color,
        ];
        update_post_meta($post_id, self::META_KEY, wp_json_encode($data));
    }

    /**
     * 获取支持的文章类型并动态添加列表列
     */
    public function add_columns_for_supported_types()
    {
        $custom_post_types = get_post_types([
            '_builtin' => false,
            'show_ui' => true,
        ]);
        $this->supported_post_types = apply_filters(
            'mprc_supported_post_types',
            array_merge(['post', 'page'], array_values($custom_post_types))
        );

        foreach ($this->supported_post_types as $post_type) {
            add_filter("manage_{$post_type}_posts_columns", [$this, 'add_column']);
            add_action("manage_{$post_type}_posts_custom_column", [$this, 'render_column'], 10, 2);
        }
    }

    private function get_filter_color()
    {
        $color = $_GET['mprc_filter_color'] ?? '';

        return is_string($color) ? (sanitize_hex_color(wp_unslash($color)) ?? '') : '';
    }

    /**
     * 在列表顶部显示背景颜色筛选。
     */
    public function render_color_filter($post_type, $which)
    {
        if ('top' !== $which || !in_array($post_type, $this->supported_post_types, true)) {
            return;
        }
        ?>
        <span class="mprc-color-filter">
            <label for="mprc-filter-color" class="screen-reader-text">
                <?php esc_html_e('Filter by background color', 'mxwlsoft-post-row-colors'); ?>
            </label>
            <input type="text" name="mprc_filter_color" id="mprc-filter-color"
                   value="<?php echo esc_attr($this->get_filter_color()); ?>"
                   placeholder="<?php esc_attr_e('Background color', 'mxwlsoft-post-row-colors'); ?>"/>
        </span>
        <?php
    }

    /**
     * 按背景颜色过滤后台列表的主查询。
     */
    public function filter_posts_by_color($query)
    {
        if (!is_admin() || 'edit.php' !== ($GLOBALS['pagenow'] ?? '') || !$query->is_main_query()
            || !in_array($query->get('post_type'), $this->supported_post_types, true)) {
            return;
        }

        $color = strtolower($this->get_filter_color());
        if ('' === $color) {
            return;
        }

        // 历史数据可含三位 HEX 简写或大写字母，按等价的 RGB 值匹配。
        $hex = substr($color, 1);
        if (3 === strlen($hex)) {
            $hex .= '|' . $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        } elseif ($hex[0] === $hex[1] && $hex[2] === $hex[3] && $hex[4] === $hex[5]) {
            $hex .= '|' . $hex[0] . $hex[2] . $hex[4];
        }
        $hex = preg_replace_callback('/[a-f]/', static function ($match) {
            return '[' . $match[0] . strtoupper($match[0]) . ']';
        }, $hex);

        $color_clause = [
            'key' => self::META_KEY,
            'value' => '"background_color"[[:space:]]*:[[:space:]]*"#(' . $hex . ')"',
            'compare' => 'REGEXP',
        ];
        $existing_meta_query = $query->get('meta_query');
        $meta_query = empty($existing_meta_query)
            ? [$color_clause]
            : ['relation' => 'AND', $existing_meta_query, $color_clause];
        $query->set('meta_query', $meta_query);

        if ('menu_order title' === ($query->query['orderby'] ?? '') && is_post_type_hierarchical($query->get('post_type'))) {
            // 列表按默认层级显示时会补充父页面。筛选后保留相同排序，改为按匹配结果分页。
            $orderby = ['menu_order' => $query->get('order'), 'title' => $query->get('order')];
            $query->query['orderby'] = $orderby;
            $query->set('orderby', $orderby);
            $post_type = $query->get('post_type');
            $per_page_option = "edit_{$post_type}_per_page";
            $per_page = (int) get_user_option($per_page_option);
            $per_page = apply_filters($per_page_option, $per_page > 0 ? $per_page : 20);
            $per_page = apply_filters('edit_posts_per_page', $per_page, $post_type);
            $query->set('posts_per_page', $per_page);
            $query->set('posts_per_archive_page', $per_page);
            $query->set('fields', 'all');
        }
    }

    /**
     * 加载后台脚本和样式
     */
    public function enqueue_scripts($hook)
    {
        $screen = get_current_screen();

        // 只在支持的文章类型后台加载
        if (!$screen || !in_array($screen->post_type, $this->supported_post_types, true)) {
            return;
        }

        // 颜色选择器
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wp-color-picker');

        // 加载外部样式文件
        wp_enqueue_style(
            'mprc-admin-style',
            plugin_dir_url(__FILE__) . 'assets/css/admin.css',
            [],
            '1.0.3'
        );

        // 自定义脚本（列表页和编辑页均加载合并后的 JS 文件）
        if ('edit.php' === $hook || 'post.php' === $hook || 'post-new.php' === $hook) {
            wp_enqueue_script(
                'mprc-admin-script',
                plugin_dir_url(__FILE__) . 'assets/js/admin.js',
                ['jquery', 'wp-color-picker'],
                '1.0.3',
                true
            );
            wp_localize_script('mprc-admin-script', 'mprcSettings', [
                'palettes' => $this->palettes,
                'metaKey' => self::META_KEY,
                'filterLabel' => __('Background color', 'mxwlsoft-post-row-colors'),
            ]);
        }
    }

    /**
     * 添加元框到侧边栏
     */
    public function add_meta_boxes($post_type)
    {
        if (!in_array($post_type, $this->supported_post_types, true)) {
            return;
        }

        add_meta_box(
            'mprc-color-meta-box',
            __('Background color', 'mxwlsoft-post-row-colors'),
            [$this, 'render_meta_box'],
            $post_type,
            'side',
            'high'
        );
    }

    /**
     * 渲染元框内容
     */
    public function render_meta_box($post)
    {
        wp_nonce_field('mprc_save_meta', 'mprc_meta_nonce');
        $color = $this->get_background_color($post->ID);
        ?>
        <div class="mprc-color-container">
            <input type="text" name="mprc_color" id="mprc-meta-color" class="mprc-color-field"
                   value="<?php echo esc_attr($color); ?>"/>
            <p class="description"><?php esc_html_e('Select or enter a color code (leave blank to clear).', 'mxwlsoft-post-row-colors'); ?></p>
        </div>
        <?php
    }

    /**
     * 保存颜色：支持常规、快速、批量编辑
     */
    public function save_meta_box($post_id, $post)
    {
        // 自动保存不处理
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        // 权限检查
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        // 文章类型支持检查
        if (!in_array($post->post_type, $this->supported_post_types, true)) {
            return;
        }

        // 1. 快速编辑 (AJAX inline-save)
        if (defined('DOING_AJAX') && DOING_AJAX && isset($_POST['_inline_edit'])) {
            if (check_ajax_referer('inlineeditnonce', '_inline_edit', false)) {
                if (isset($_POST['mprc_quick_color'])) {
                    $color = sanitize_hex_color(wp_unslash($_POST['mprc_quick_color']));
                    $this->update_background_color($post_id, $color);
                }
            }
            return;
        }

        // 2. 批量编辑 (表单提交) - 只有非空颜色才更新（避免误清除）
        if (isset($_REQUEST['bulk_edit'])) {
            $nonce = isset($_REQUEST['_wpnonce']) ? sanitize_key(wp_unslash($_REQUEST['_wpnonce'])) : '';
            if (!empty($nonce) && wp_verify_nonce($nonce, 'bulk-posts')) {
                if (isset($_REQUEST['mprc_bulk_color']) && !empty($_REQUEST['mprc_bulk_color'])) {
                    $color = sanitize_hex_color(wp_unslash($_REQUEST['mprc_bulk_color']));
                    if (!empty($color)) {
                        $this->update_background_color($post_id, $color);
                    }
                }
                // 如果颜色值为空，表示“无变化”，不执行任何操作
            }
            return;
        }

        // 3. 常规编辑 (元框提交)
        $meta_nonce = isset($_POST['mprc_meta_nonce']) ? sanitize_key(wp_unslash($_POST['mprc_meta_nonce'])) : '';
        if (!empty($meta_nonce) && wp_verify_nonce($meta_nonce, 'mprc_save_meta')) {
            if (isset($_POST['mprc_color'])) {
                $color = sanitize_hex_color(wp_unslash($_POST['mprc_color']));
                $this->update_background_color($post_id, $color);
            }
            return;
        }
    }

    /**
     * 添加自定义列
     */
    public function add_column($columns)
    {
        $columns['mprc_color'] = __('Background color', 'mxwlsoft-post-row-colors');
        return $columns;
    }

    /**
     * 渲染自定义列内容
     */
    public function render_column($column_name, $post_id)
    {
        if ('mprc_color' === $column_name) {
            $color = $this->get_background_color($post_id);
            if (!empty($color)) {
                // 只显示颜色预览块，并附带 data-mprc-color 属性供 JS 读取
                echo '<span class="mprc-color-preview" style="background-color: ' . esc_attr($color) . ';" data-mprc-color="' . esc_attr($color) . '"></span>';
            } else {
                // 无颜色时显示破折号
                echo '—';
            }
        }
    }

    /**
     * 快速编辑框
     */
    public function quick_edit_box($column_name, $post_type)
    {
        if ('mprc_color' !== $column_name || !in_array($post_type, $this->supported_post_types, true)) {
            return;
        }
        ?>
        <fieldset class="inline-edit-col-left">
            <div class="inline-edit-col">
                <label class="inline-edit-mprc-color">
                    <span class="title"><?php esc_html_e('Background color', 'mxwlsoft-post-row-colors'); ?></span>
                    <span class="input-text-wrap">
                        <input type="text" name="mprc_quick_color"
                               id="mprc-quick-color-field-<?php echo esc_attr(uniqid()); ?>" class="mprc-color-field"
                               value=""/>
                    </span>
                </label>
            </div>
        </fieldset>
        <?php
    }

    /**
     * 批量编辑框（显示在列表页）
     */
    public function bulk_edit_box($column_name, $post_type)
    {
        if ('mprc_color' !== $column_name || !in_array($post_type, $this->supported_post_types, true)) {
            return;
        }
        ?>
        <fieldset class="inline-edit-col-left">
            <div class="inline-edit-col">
                <label class="inline-edit-mprc-color">
                    <span class="title"><?php esc_html_e('Background color', 'mxwlsoft-post-row-colors'); ?></span>
                    <span class="input-text-wrap">
                        <input type="text" name="mprc_bulk_color" id="mprc-bulk-color" class="mprc-color-field" value=""/>
                    </span>
                </label>
            </div>
        </fieldset>
        <?php
    }
}

// 初始化插件
new MxwlsoftPostRowColors();
