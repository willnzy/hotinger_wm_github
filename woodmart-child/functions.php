<?php

/**
 * Joy Product Card System
 */
$jp_card_file = get_stylesheet_directory() . '/inc/functions-jp-card.php';

// 调试：记录路径和文件状态
error_log( '========================================' );
error_log( 'JP Card Debug: Checking file...' );
error_log( 'JP Card Path: ' . $jp_card_file );
error_log( 'JP Card File Exists: ' . ( file_exists( $jp_card_file ) ? 'YES' : 'NO' ) );

if ( file_exists( $jp_card_file ) ) {
    require_once $jp_card_file;
    error_log( 'JP Card: File loaded successfully!' );
} else {
    error_log( 'JP Card: ERROR - File not found!' );
}

// 调试：在页面底部输出信息（仅管理员可见）
add_action( 'wp_footer', function() {
    if ( current_user_can( 'administrator' ) ) {
        $path = get_stylesheet_directory() . '/inc/functions-jp-card.php';
        echo '<!-- ======== JP Card Debug ======== -->';
        echo '<!-- Path: ' . esc_html( $path ) . ' -->';
        echo '<!-- Exists: ' . ( file_exists( $path ) ? 'YES' : 'NO' ) . ' -->';
        echo '<!-- Function jp_card_is_valid_context: ' . ( function_exists( 'jp_card_is_valid_context' ) ? 'YES' : 'NO' ) . ' -->';
        echo '<!-- ================================ -->';
    }
});

/**
 * Enqueue script and styles for child theme
 */
function woodmart_child_enqueue_styles() {
    wp_enqueue_style(
        'child-style',
        get_stylesheet_directory_uri() . '/style.css',
        array( 'woodmart-style' ),
        woodmart_get_theme_info( 'Version' )
    );
}
add_action( 'wp_enqueue_scripts', 'woodmart_child_enqueue_styles', 10010 );

/**
 * ============================================
 * FBT 本地价格计算 + Per Can 显示
 * 支持 WPML 多语言翻译
 * ============================================
 * 加载 FBT 本地价格计算 JS
 */
function joy_enqueue_fbt_local_price_script() {
    // 只在商品详情页加载
    if ( ! function_exists( 'is_product' ) || ! is_product() ) {
        return;
    }

    wp_enqueue_script(
        'joy-fbt-local-price',
        get_stylesheet_directory_uri() . '/js/joy-fbt-local-price.js',
        array( 'jquery' ),
        '2.5.0', // 更新版本号以清除缓存
        true
    );

    // 翻译域（用你的主题/子主题的 text-domain）
    $domain = 'flavor-starter';

    /**
     * 多语言关键词匹配规则
     * 使用 _x() 让这些词在 WPML 中可翻译。
     * PHP 会根据当前访问的语言，自动返回对应的词给 JS。
     */
    $unit_keywords = array(
        'per_can'   => array(
            'can', // 英文兜底
            _x( 'can', 'Unit keyword matching', $domain ),
            _x( 'cans', 'Unit keyword matching plural', $domain ),
        ),
        'per_pack'  => array(
            'pack',
            _x( 'pack', 'Unit keyword matching', $domain ),
            _x( 'packs', 'Unit keyword matching plural', $domain ),
        ),
        'per_box'   => array(
            'box',
            _x( 'box', 'Unit keyword matching', $domain ),
            _x( 'boxes', 'Unit keyword matching plural', $domain ),
        ),
        'per_piece' => array(
            'piece',
            'pcs',
            _x( 'piece', 'Unit keyword matching', $domain ),
            _x( 'pieces', 'Unit keyword matching plural', $domain ),
        ),
        'per_unit'  => array(
            'unit',
            _x( 'unit', 'Unit keyword matching', $domain ),
        ),
    );

    // 传递配置和可翻译字符串到 JS
    wp_localize_script(
        'joy-fbt-local-price',
        'JoyPerCan',
        array(
            // 变体属性名（按你现在的设置）
            'attrName'       => 'attribute_pa_quantity-options',
            'currencySymbol' => get_woocommerce_currency_symbol(),

            // 1. 动态关键词给 JS（多语言匹配）
            'unitKeywords'   => $unit_keywords,

            // 2. 显示标签（多语言）
            'labels'         => array(
                'per_can'   => __( 'per can', $domain ),
                'per_pack'  => __( 'per pack', $domain ),
                'per_box'   => __( 'per box', $domain ),
                'per_piece' => __( 'per piece', $domain ),
                'per_unit'  => __( 'per unit', $domain ),
                'each'      => __( 'each', $domain ),
            ),

            // 3. item 文案（单复数）
            'itemText'       => array(
                'singular' => __( 'For %s item', $domain ),
                'plural'   => __( 'For %s items', $domain ),
            ),
        )
    );
}
add_action( 'wp_enqueue_scripts', 'joy_enqueue_fbt_local_price_script', 20 );

/**
 * 拦截 Woodmart FBT 的价格 AJAX，
 * 返回空数据，让前端使用本地数据计算价格
 */
function joy_intercept_fbt_ajax() {
    wp_send_json(
        array(
            'use_local' => true,
            'fragments' => array(),
        )
    );
}
add_action( 'wp_ajax_woodmart_update_frequently_bought_price', 'joy_intercept_fbt_ajax', 0 );
add_action( 'wp_ajax_nopriv_woodmart_update_frequently_bought_price', 'joy_intercept_fbt_ajax', 0 );

/**
 * 让 FBT 显示 Catalog Visibility = Hidden 的产品
 * ============================================
 * FBT WPML 货币转换修复（安全版本）
 * ============================================
 */

/**
 * 1) 让 FBT 查询可以包含 Hidden 商品
 *
 * 逻辑：
 *  - 只在前台、只针对 product 查询、只在包含指定隐藏商品 ID 时，
 *    移除 product_visibility 限制。
 */
function force_hidden_product_in_query( $query ) {
    // 1. 只在前端运行
    if ( is_admin() ) {
        return;
    }

    // 2. 只处理主查询或产品查询
    if ( ! isset( $query->query_vars['post_type'] ) ) {
        return;
    }

    $post_type = $query->query_vars['post_type'];

    // 检查是否是产品相关的查询
    $is_product_query = false;
    if ( 'product' === $post_type ) {
        $is_product_query = true;
    } elseif ( is_array( $post_type ) && in_array( 'product', $post_type, true ) ) {
        $is_product_query = true;
    }

    if ( ! $is_product_query ) {
        return;
    }

    // 3. 获取 post__in（FBT 就是通过 post__in 指定一批产品）
    $post__in = $query->get( 'post__in' );

    if ( empty( $post__in ) || ! is_array( $post__in ) ) {
        return;
    }

    // 4. 你的 Hidden 商品 ID 列表（按需要修改/追加）
    $hidden_product_ids = array( 232 ); // TODO: 如有更多隐藏商品，可以在这里追加 ID

    // 如果这次查询里根本没有这些隐藏商品，直接返回
    if ( ! array_intersect( $hidden_product_ids, $post__in ) ) {
        return;
    }

    // 5. 只在有 product_visibility 限制时才移除
    $tax_query = $query->get( 'tax_query' );

    if ( ! is_array( $tax_query ) || empty( $tax_query ) ) {
        return;
    }

    $modified = false;

    foreach ( $tax_query as $key => $rule ) {
        if ( is_array( $rule ) && isset( $rule['taxonomy'] ) && 'product_visibility' === $rule['taxonomy'] ) {
            unset( $tax_query[ $key ] );
            $modified = true;
        }
    }

    if ( $modified ) {
        $query->set( 'tax_query', array_values( $tax_query ) );
    }
}
add_action( 'pre_get_posts', 'force_hidden_product_in_query', 99 );

/**
 * 2) WPML / WCML 多货币兼容 FBT
 *
 * 旧版本使用：WCML_Multi_Currency_Prices::add_price_filters()
 * 新版本只留下了 add_hooks() 等方法。
 * 这里做 method_exists 检查，兼容两种写法，避免 Fatal Error。
 */

/**
 * 产品页面加载时，确保 WPML 多货币的价格过滤已经挂载
 */
function joy_ensure_fbt_price_conversion() {
    if ( ! function_exists( 'is_product' ) || ! is_product() ) {
        return;
    }

    if ( ! class_exists( 'woocommerce_wpml' ) ) {
        return;
    }

    global $woocommerce_wpml;

    if ( ! $woocommerce_wpml || ! isset( $woocommerce_wpml->multi_currency ) ) {
        return;
    }

    $multi_currency = $woocommerce_wpml->multi_currency;

    if ( ! isset( $multi_currency->prices ) ) {
        return;
    }

    $prices = $multi_currency->prices;

    // 兼容老版本（有 add_price_filters）和新版本（只有 add_hooks）
    if ( is_object( $prices ) ) {
        if ( method_exists( $prices, 'add_price_filters' ) ) {
            $prices->add_price_filters();
        } elseif ( method_exists( $prices, 'add_hooks' ) ) {
            // 新版本 WCML 使用 add_hooks() 挂载过滤器
            $prices->add_hooks();
        }
    }
}
add_action( 'woocommerce_before_single_product', 'joy_ensure_fbt_price_conversion', 5 );

/**
 * 只针对 Woodmart FBT 的 AJAX action 应用货币转换
 */
function joy_fbt_before_ajax_price_update() {
    if ( ! class_exists( 'woocommerce_wpml' ) ) {
        return;
    }

    global $woocommerce_wpml;

    if ( ! $woocommerce_wpml || ! isset( $woocommerce_wpml->multi_currency ) ) {
        return;
    }

    $multi_currency = $woocommerce_wpml->multi_currency;

    if ( ! isset( $multi_currency->prices ) ) {
        return;
    }

    // 确保当前客户端货币已经设定
    if ( method_exists( $multi_currency, 'get_client_currency' ) && method_exists( $multi_currency, 'set_client_currency' ) ) {
        $client_currency = $multi_currency->get_client_currency();
        $multi_currency->set_client_currency( $client_currency );
    }

    $prices = $multi_currency->prices;

    // 同样做防御式检查，避免 undefined method
    if ( is_object( $prices ) ) {
        if ( method_exists( $prices, 'add_price_filters' ) ) {
            $prices->add_price_filters();
        } elseif ( method_exists( $prices, 'add_hooks' ) ) {
            $prices->add_hooks();
        }
    }
}

// 只 hook 到 FBT 专用的 AJAX action（精确匹配）
add_action( 'wp_ajax_woodmart_update_frequently_bought_price', 'joy_fbt_before_ajax_price_update', 1 );
add_action( 'wp_ajax_nopriv_woodmart_update_frequently_bought_price', 'joy_fbt_before_ajax_price_update', 1 );
add_action( 'wp_ajax_woodmart_purchasable_fbt_products', 'joy_fbt_before_ajax_price_update', 1 );
add_action( 'wp_ajax_nopriv_woodmart_purchasable_fbt_products', 'joy_fbt_before_ajax_price_update', 1 );
