# Joy Product Card v1.2.0

## 安装步骤

1. 上传文件到 `wp-content/themes/woodmart-child/`:
   - `inc/functions-jp-card.php`
   - `css/jp-card.css`
   - `js/joy-product-card.js`
   - `woocommerce/content-product-standard.php`

2. 在 `functions.php` 中添加加载代码（如果还没有）:
```php
$jp_card_file = get_stylesheet_directory() . '/inc/functions-jp-card.php';
if ( file_exists( $jp_card_file ) ) {
    require_once $jp_card_file;
}
```

3. 确保 Woodmart 主题设置:
   - Theme Settings → Shop → Product archive → Products styles → **Standard**

4. 清除所有缓存

## v1.2.0 更新内容

- 修复默认变体选择（使用 WooCommerce Default Form Values）
- 修复价格行布局（显示在 dropdown 上方）
- 修复 Add-on 缩略图位置和大小
- 移除 Total 行的折扣百分比信息
- 折扣百分比仅在左上角 badge 显示
- 隐藏 Woodmart 默认 sale badge
- 修复 dropdown 选项格式
- 防止双击选中图片
- 优化 Add to Cart 按钮状态
