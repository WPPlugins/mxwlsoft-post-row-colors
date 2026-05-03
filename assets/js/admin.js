/**
 * Mxwlsoft Post Row Colors – Admin Script
 */

jQuery(document).ready(function($) {
    /**
     * 元框颜色选择器初始化（编辑页面）
     */
    if ($('#mprc-meta-color').length) {
        $('#mprc-meta-color').wpColorPicker({
            palettes: mprcSettings.palettes
        });
    }

    /**
     * 批量编辑颜色选择器初始化
     */
    if ($('#mprc-bulk-color').length) {
        var bulkPalettes = $('#mprc-bulk-color').data('palettes');
        if (bulkPalettes) {
            try {
                bulkPalettes = JSON.parse(bulkPalettes);
            } catch (e) {
                bulkPalettes = [];
            }
        }
        $('#mprc-bulk-color').wpColorPicker({
            palettes: bulkPalettes
        });
    }

    /**
     * ========== 列表页行背景色及快速编辑功能 ==========
     * 仅当存在文章列表表格时执行
     */
    if ($('#the-list').length) {
        /**
         * 为指定行应用背景色（从 data-mprc-color 属性获取原始颜色）
         */
        function applyRowBackgroundColor(row) {
            var $row = $(row);
            var $colorSpan = $row.find('.column-mprc_color .mprc-color-preview');

            if ($colorSpan.length) {
                var color = $colorSpan.data('mprc-color');
                if (color) {
                    $row.css('backgroundColor', color);
                } else {
                    // 无颜色则移除行内样式
                    $row.css('backgroundColor', '');
                }
            } else {
                $row.css('backgroundColor', '');
            }
        }

        /**
         * 遍历所有文章行，应用背景色
         */
        function applyAllRowColors() {
            $('#the-list tr').each(function() {
                applyRowBackgroundColor(this);
            });
        }

        // 页面加载时应用一次背景色
        applyAllRowColors();

        // 初始化快速编辑行中的颜色选择器
        function initQuickEditColorPicker(row) {
            var colorField = row.find('.mprc-color-field');
            if (colorField.length && !colorField.hasClass('wp-color-picker')) {
                // 从 data-palettes 属性获取调色板
                var palettes = colorField.data('palettes');
                if (palettes) {
                    try {
                        palettes = JSON.parse(palettes);
                    } catch (e) {
                        palettes = [];
                    }
                }
                // 初始化颜色选择器
                colorField.wpColorPicker({
                    palettes: palettes
                });
            }
        }

        // 监听快速编辑按钮点击
        $('#the-list').on('click', 'button.editinline', function() {
            var $row = $(this).closest('tr');
            var post_id = $row.attr('id').replace('post-', '');

            // 从预览块的 data-mprc-color 属性获取当前颜色值
            var $preview = $('#post-' + post_id + ' .column-mprc_color .mprc-color-preview');
            var color = $preview.length ? $preview.data('mprc-color') : '';

            // 快速编辑行是异步加载的，需等待其出现
            var checkExist = setInterval(function() {
                var quickEditRow = $('#edit-' + post_id);
                if (quickEditRow.length) {
                    clearInterval(checkExist);

                    var colorField = quickEditRow.find('.mprc-color-field');
                    if (colorField.length) {
                        // 初始化颜色选择器（如果尚未初始化）
                        initQuickEditColorPicker(quickEditRow);
                        // 设置颜色值并触发 change 事件
                        colorField.val(color).trigger('change');
                    }
                }
            }, 50);
        });

        // 监听快速编辑的 AJAX 保存完成事件
        $(document).ajaxComplete(function(event, xhr, settings) {
            // 判断是否为内联保存请求（快速编辑）
            if (settings.data && settings.data.indexOf('action=inline-save') !== -1) {
                // 延迟一小段时间，确保新行已完全替换
                setTimeout(function() {
                    applyAllRowColors();
                }, 100);
            }
        });
    }
});
