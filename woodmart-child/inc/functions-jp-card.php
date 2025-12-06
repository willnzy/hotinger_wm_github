<?php
/**
 * Joy Product Card - Helper Functions
 *
 * @package flavor-starter
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ============================================================================
 * 1. RESOURCE LOADING (CSS & JS)
 * ============================================================================
 */

/**
 * Enqueue JP Card assets
 */
function jp_card_enqueue_assets() {
    // Only load on shop/archive pages
    if ( ! jp_card_is_valid_context() ) {
        return;
    }

    $theme_uri = get_stylesheet_directory_uri();
    $theme_dir = get_stylesheet_directory();
    $version   = filemtime( $theme_dir . '/css/jp-card.css' ) ?: '1.0.0';

    // CSS
    wp_enqueue_style(
        'jp-card-style',
        $theme_uri . '/css/jp-card.css',
        array(),
        $version
    );

    // JS
    wp_enqueue_script(
        'joy-product-card',
        $theme_uri . '/js/joy-product-card.js',
        array( 'jquery' ),
        filemtime( $theme_dir . '/js/joy-product-card.js' ) ?: '1.0.0',
        true
    );

    // Localize script with config
    wp_localize_script( 'joy-product-card', 'JoyCardConfig', jp_card_get_js_config() );
}
add_action( 'wp_enqueue_scripts', 'jp_card_enqueue_assets' );

/**
 * Get JS configuration for localization
 */
function jp_card_get_js_config() {
    return array(
        'ajax_url'        => admin_url( 'admin-ajax.php' ),
        'nonce'           => wp_create_nonce( 'jp_card_nonce' ),
        'currency_symbol' => get_woocommerce_currency_symbol(),
        'currency_pos'    => get_option( 'woocommerce_currency_pos' ),
        'thousand_sep'    => wc_get_price_thousand_separator(),
        'decimal_sep'     => wc_get_price_decimal_separator(),
        'decimals'        => wc_get_price_decimals(),
        'currency_code'   => get_woocommerce_currency(),
        'i18n'            => array(
            'add_to_cart'   => __( 'Add to Cart', 'flavor-starter' ),
            'notify_me'     => __( 'Notify Me', 'flavor-starter' ),
            'no_addon'      => __( 'No add-on', 'flavor-starter' ),
            'save'          => __( 'Save', 'flavor-starter' ),
            'off'           => __( 'OFF', 'flavor-starter' ),
            'total'         => __( 'Total', 'flavor-starter' ),
            'per_can'       => __( '/ can', 'flavor-starter' ),
            'added_to_cart' => __( 'Added to cart', 'flavor-starter' ),
            'error'         => __( 'Error occurred', 'flavor-starter' ),
            'select_option' => __( 'Select an option', 'flavor-starter' ),
        ),
    );
}

/**
 * ============================================================================
 * 2. CONTEXT DETECTION
 * ============================================================================
 */

/**
 * Check if current page is a valid context for JP Card
 */
function jp_card_is_valid_context() {
    // Shop page
    if ( is_shop() ) {
        return true;
    }

    // Product taxonomy (category, tag, attribute)
    if ( is_product_taxonomy() ) {
        return true;
    }

    // Product search results
    if ( is_search() && 'product' === get_query_var( 'post_type' ) ) {
        return true;
    }

    // Elementor/Woodmart product grid widgets (check for AJAX)
    if ( wp_doing_ajax() ) {
        $action = isset( $_REQUEST['action'] ) ? sanitize_text_field( $_REQUEST['action'] ) : '';
        $ajax_actions = array(
            'woodmart_get_products_shortcode',
            'woodmart_get_products_tab_shortcode',
            'woodmart_ajax_search',
        );
        if ( in_array( $action, $ajax_actions, true ) ) {
            return true;
        }
    }

    return false;
}

/**
 * Check if we should exclude FBT context (single product page FBT module)
 */
function jp_card_is_fbt_excluded() {
    // Inside FBT form
    if ( doing_action( 'woodmart_after_product_tabs' ) ) {
        return true;
    }

    return false;
}

/**
 * ============================================================================
 * 3. VARIATION DATA FUNCTIONS
 * ============================================================================
 */

/**
 * Get cached variation data for a product
 *
 * @param WC_Product $product Product object
 * @return array Variation data
 */
function jp_card_get_variation_data( $product ) {
    if ( ! $product || 'variable' !== $product->get_type() ) {
        return array();
    }

    $product_id   = $product->get_id();
    $transient_key = 'jp_card_vars_' . $product_id . '_' . get_woocommerce_currency();
    
    // Try to get from cache
    $cached = get_transient( $transient_key );
    if ( false !== $cached ) {
        return $cached;
    }

    // Build variation data
    $variations = array();
    $visible_children = $product->get_visible_children();

    foreach ( $visible_children as $variation_id ) {
        $variation = wc_get_product( $variation_id );
        
        if ( ! $variation || ! $variation->is_purchasable() ) {
            continue;
        }

        // Get quantity option attribute
        $quantity_attr = $variation->get_attribute( 'pa_quantity-options' );
        
        // Get prices
        $regular_price = (float) $variation->get_regular_price();
        $sale_price    = (float) $variation->get_price();
        $is_on_sale    = $variation->is_on_sale();
        
        // Calculate per-can price (extract number from quantity attribute)
        $can_count = jp_card_extract_can_count( $quantity_attr );
        $per_can_price = $can_count > 0 ? $sale_price / $can_count : $sale_price;
        $per_can_regular = $can_count > 0 ? $regular_price / $can_count : $regular_price;
        
        // Calculate savings
        $save_amount = $regular_price - $sale_price;
        $save_percent = $regular_price > 0 ? round( ( $save_amount / $regular_price ) * 100 ) : 0;

        $variations[ $variation_id ] = array(
            'id'              => $variation_id,
            'quantity_label'  => $quantity_attr,
            'can_count'       => $can_count,
            'regular_price'   => $regular_price,
            'sale_price'      => $sale_price,
            'is_on_sale'      => $is_on_sale,
            'per_can_price'   => round( $per_can_price, 2 ),
            'per_can_regular' => round( $per_can_regular, 2 ),
            'save_amount'     => round( $save_amount, 2 ),
            'save_percent'    => $save_percent,
            'in_stock'        => $variation->is_in_stock(),
            'stock_qty'       => $variation->get_stock_quantity(),
            'image_id'        => $variation->get_image_id(),
            'image_src'       => wp_get_attachment_image_url( $variation->get_image_id(), 'woocommerce_thumbnail' ),
        );
    }

    // Cache for 12 hours
    set_transient( $transient_key, $variations, 12 * HOUR_IN_SECONDS );

    return $variations;
}

/**
 * Extract can count from quantity option string
 * e.g., "5 Cans" => 5, "10 Cans" => 10
 *
 * @param string $quantity_str Quantity string
 * @return int Can count
 */
function jp_card_extract_can_count( $quantity_str ) {
    preg_match( '/(\d+)/', $quantity_str, $matches );
    return isset( $matches[1] ) ? (int) $matches[1] : 1;
}

/**
 * Clear variation cache when product is updated
 */
function jp_card_clear_variation_cache( $product_id ) {
    // Get all currencies (for multi-currency support)
    $currencies = array( get_woocommerce_currency() );
    
    // If WPML Multicurrency is active
    if ( function_exists( 'wcml_get_woocommerce_currency_option' ) ) {
        global $woocommerce_wpml;
        if ( $woocommerce_wpml && isset( $woocommerce_wpml->multi_currency ) ) {
            $currencies = array_keys( $woocommerce_wpml->multi_currency->get_currencies() );
        }
    }

    foreach ( $currencies as $currency ) {
        delete_transient( 'jp_card_vars_' . $product_id . '_' . $currency );
    }
}
add_action( 'woocommerce_update_product', 'jp_card_clear_variation_cache' );
add_action( 'woocommerce_update_product_variation', 'jp_card_clear_variation_cache' );

/**
 * ============================================================================
 * 4. FBT (ADD-ON) DATA FUNCTIONS
 * ============================================================================
 */

/**
 * Get FBT products for a main product (used as add-ons in product card)
 *
 * @param int $product_id Main product ID
 * @return array FBT products data
 */
function jp_card_get_fbt_products( $product_id ) {
    if ( ! $product_id ) {
        return array();
    }

    // Get bundle IDs
    $bundles_id = get_post_meta( $product_id, 'woodmart_fbt_bundles_id', true );
    
    if ( ! $bundles_id || ! is_array( $bundles_id ) ) {
        return array();
    }

    $fbt_products = array();

    foreach ( $bundles_id as $bundle_id ) {
        if ( ! $bundle_id ) {
            continue;
        }

        $bundle = get_post( $bundle_id );
        if ( ! $bundle || 'publish' !== $bundle->post_status ) {
            continue;
        }

        $wfbt_products = get_post_meta( $bundle_id, '_woodmart_fbt_products', true );
        if ( ! $wfbt_products ) {
            continue;
        }

        // Get main product discount
        $main_discount = (float) get_post_meta( $bundle_id, '_woodmart_main_products_discount', true );

        foreach ( $wfbt_products as $wfbt_product ) {
            if ( empty( $wfbt_product['id'] ) || (int) $wfbt_product['id'] === (int) $product_id ) {
                continue;
            }

            $addon_id = apply_filters( 'wpml_object_id', $wfbt_product['id'], 'product', true );
            $addon_product = wc_get_product( $addon_id );

            if ( ! $addon_product || 'trash' === get_post_status( $addon_id ) ) {
                continue;
            }

            if ( ! $addon_product->is_in_stock() ) {
                continue;
            }

            $discount = isset( $wfbt_product['discount'] ) ? (float) $wfbt_product['discount'] : 0;

            $fbt_products[] = array(
                'bundle_id'    => $bundle_id,
                'product_id'   => $addon_id,
                'product'      => $addon_product,
                'name'         => $addon_product->get_name(),
                'discount'     => $discount,
                'main_discount'=> $main_discount,
                'type'         => $addon_product->get_type(),
                'image_src'    => wp_get_attachment_image_url( $addon_product->get_image_id(), 'woocommerce_thumbnail' ),
            );
        }

        // Only use first bundle
        break;
    }

    return $fbt_products;
}

/**
 * Get add-on variations data
 *
 * @param array $fbt_product FBT product data
 * @return array Variations data with discounted prices
 */
function jp_card_get_addon_variations( $fbt_product ) {
    $product = $fbt_product['product'];
    $discount = $fbt_product['discount'];
    
    if ( 'variable' !== $product->get_type() ) {
        // Simple product
        $regular = (float) $product->get_regular_price();
        $sale    = (float) $product->get_price();
        $final   = $discount > 0 ? $sale * ( 1 - $discount / 100 ) : $sale;
        
        return array(
            'simple' => array(
                'id'            => $product->get_id(),
                'regular_price' => $regular,
                'sale_price'    => $final,
                'in_stock'      => $product->is_in_stock(),
                'image_src'     => wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' ),
            ),
        );
    }

    $variations = array();
    $visible_children = $product->get_visible_children();

    foreach ( $visible_children as $variation_id ) {
        $variation = wc_get_product( $variation_id );
        
        if ( ! $variation || ! $variation->is_purchasable() || ! $variation->is_in_stock() ) {
            continue;
        }

        $quantity_attr = $variation->get_attribute( 'pa_quantity-options' );
        $regular = (float) $variation->get_regular_price();
        $sale    = (float) $variation->get_price();
        $final   = $discount > 0 ? $sale * ( 1 - $discount / 100 ) : $sale;
        
        $can_count = jp_card_extract_can_count( $quantity_attr );

        $variations[ $variation_id ] = array(
            'id'             => $variation_id,
            'quantity_label' => $quantity_attr,
            'can_count'      => $can_count,
            'regular_price'  => $regular,
            'sale_price'     => round( $final, 2 ),
            'original_sale'  => $sale,
            'discount'       => $discount,
            'in_stock'       => $variation->is_in_stock(),
            'image_src'      => wp_get_attachment_image_url( $variation->get_image_id(), 'woocommerce_thumbnail' ),
        );
    }

    return $variations;
}

/**
 * ============================================================================
 * 5. ATTRIBUTE HELPER FUNCTIONS
 * ============================================================================
 */

/**
 * Get strength level dots count
 *
 * @param string $strength_level Strength level value
 * @return int Number of filled dots (1-6)
 */
function jp_card_get_strength_dots( $strength_level ) {
    $strength_map = array(
        'light'       => 1,
        'normal'      => 2,
        'strong'      => 3,
        'x-strong'    => 4,
        'xx-strong'   => 5,
        'xxx-strong'  => 6,
    );

    $slug = sanitize_title( $strength_level );
    return isset( $strength_map[ $slug ] ) ? $strength_map[ $slug ] : 2;
}

/**
 * Get flavor category color
 *
 * @param string $flavor_category Flavor category name or slug
 * @return string Hex color code
 */
function jp_card_get_flavor_color( $flavor_category ) {
    $color_map = array(
        'mint-cooling'      => '#2CCBBA',
        'mint & cooling'    => '#2CCBBA',
        'fruity'            => '#FF7A45',
        'floral-herbal'     => '#A889E6',
        'floral & herbal'   => '#A889E6',
        'original-classic'  => '#8B572A',
        'original & classic'=> '#8B572A',
    );

    $key = sanitize_title( strtolower( $flavor_category ) );
    
    // Try exact match first
    if ( isset( $color_map[ $key ] ) ) {
        return $color_map[ $key ];
    }
    
    // Try partial match
    foreach ( $color_map as $cat => $color ) {
        if ( strpos( $key, sanitize_title( $cat ) ) !== false ) {
            return $color;
        }
    }

    return '#8C8C8C'; // Default gray
}

/**
 * Get product badge (Promo > Hot > New priority)
 *
 * @param int $product_id Product ID
 * @return array|null Badge data with 'text' and 'type'
 */
function jp_card_get_promo_badge( $product_id ) {
    // Priority: Promo > Hot > New
    $promo = get_field( 'product_promo_label', $product_id );
    if ( $promo && ! empty( trim( $promo ) ) ) {
        return array( 'text' => $promo, 'type' => 'promo' );
    }

    $hot = get_field( 'product_hot_label', $product_id );
    if ( $hot && ! empty( trim( $hot ) ) ) {
        return array( 'text' => $hot, 'type' => 'hot' );
    }

    $new = get_field( 'product_new_label', $product_id );
    if ( $new && ! empty( trim( $new ) ) ) {
        return array( 'text' => $new, 'type' => 'new' );
    }

    return null;
}

/**
 * Get product attributes for display
 *
 * @param WC_Product $product Product object
 * @return array Attributes data
 */
function jp_card_get_display_attributes( $product ) {
    $product_id = $product->get_id();
    
    // For variable products, get from first variation or parent
    $source_product = $product;
    if ( 'variable' === $product->get_type() ) {
        $children = $product->get_visible_children();
        if ( ! empty( $children ) ) {
            $first_variation = wc_get_product( $children[0] );
            if ( $first_variation ) {
                $source_product = $first_variation;
            }
        }
    }

    $attrs = array();

    // Pouch Type
    $pouch_type = $source_product->get_attribute( 'pa_pouch-type' );
    if ( ! $pouch_type ) {
        $pouch_type = $product->get_attribute( 'pa_pouch-type' );
    }
    $attrs['pouch_type'] = $pouch_type ?: '';

    // Pouch Format
    $pouch_format = $source_product->get_attribute( 'pa_pouch-format' );
    if ( ! $pouch_format ) {
        $pouch_format = $product->get_attribute( 'pa_pouch-format' );
    }
    $attrs['pouch_format'] = $pouch_format ?: '';

    // Nicotine Content
    $nicotine = $source_product->get_attribute( 'pa_nicotine-content-per-pouch' );
    if ( ! $nicotine ) {
        $nicotine = $product->get_attribute( 'pa_nicotine-content-per-pouch' );
    }
    $attrs['nicotine_mg'] = $nicotine ?: '';

    // Strength Level
    $strength = $source_product->get_attribute( 'pa_nicotine-strength-level' );
    if ( ! $strength ) {
        $strength = $product->get_attribute( 'pa_nicotine-strength-level' );
    }
    $attrs['strength_level'] = $strength ?: '';
    $attrs['strength_dots'] = jp_card_get_strength_dots( $strength );

    // Flavor
    $flavor = $source_product->get_attribute( 'pa_pouch-flavor' );
    if ( ! $flavor ) {
        $flavor = $product->get_attribute( 'pa_pouch-flavor' );
    }
    $attrs['flavor'] = $flavor ?: '';

    // Flavor Category
    $flavor_cat = $source_product->get_attribute( 'pa_pouch-flavor-category' );
    if ( ! $flavor_cat ) {
        $flavor_cat = $product->get_attribute( 'pa_pouch-flavor-category' );
    }
    $attrs['flavor_category'] = $flavor_cat ?: '';
    $attrs['flavor_color'] = jp_card_get_flavor_color( $flavor_cat );

    // Pouch Count
    $pouch_count = $source_product->get_attribute( 'pa_pouch-count' );
    if ( ! $pouch_count ) {
        $pouch_count = $product->get_attribute( 'pa_pouch-count' );
    }
    $attrs['pouch_count'] = $pouch_count ?: '';

    return $attrs;
}

/**
 * ============================================================================
 * 6. PRICE FORMATTING FUNCTIONS
 * ============================================================================
 */

/**
 * Format price for display
 *
 * @param float $price Price value
 * @return string Formatted price with currency
 */
function jp_card_format_price( $price ) {
    return wc_price( $price );
}

/**
 * Format option text for variation select
 * Format: [变体名字] - £x.xx / can | Save x%
 *
 * @param array $variation Variation data
 * @return string Option text
 */
function jp_card_format_option_text( $variation ) {
    $text = $variation['quantity_label'];
    
    // Add per-can price
    $per_can = wc_price( $variation['per_can_price'] );
    $text .= ' - ' . wp_strip_all_tags( $per_can ) . ' ' . __( '/ can', 'flavor-starter' );
    
    // Add savings if on sale
    if ( $variation['is_on_sale'] && $variation['save_percent'] > 0 ) {
        $text .= ' | ' . __( 'Save', 'flavor-starter' ) . ' ' . $variation['save_percent'] . '%';
    }
    
    return $text;
}

/**
 * Format option text for add-on select
 * Format: [商品名字] - [变体名字] - £x.xx / pack
 *
 * @param string $product_name Product name
 * @param array $variation Variation data (or null for simple product)
 * @param float $price Final price after discount
 * @return string Option text
 */
function jp_card_format_addon_option_text( $product_name, $variation = null, $price = 0 ) {
    if ( $variation ) {
        // Variable product: [商品名] - [变体名] - £x.xx / pack
        $text = $product_name . ' - ' . $variation['quantity_label'];
        $text .= ' - ' . wp_strip_all_tags( wc_price( $price ) ) . ' ' . __( '/ pack', 'flavor-starter' );
    } else {
        // Simple product: [商品名] - £x.xx
        $text = $product_name . ' - ' . wp_strip_all_tags( wc_price( $price ) );
    }
    
    return $text;
}

/**
 * ============================================================================
 * 7. AJAX HANDLERS
 * ============================================================================
 */

/**
 * AJAX: Add to cart with optional add-on
 */
function jp_card_ajax_add_to_cart() {
    check_ajax_referer( 'jp_card_nonce', 'nonce' );

    $product_id   = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
    $variation_id = isset( $_POST['variation_id'] ) ? absint( $_POST['variation_id'] ) : 0;
    $quantity     = isset( $_POST['quantity'] ) ? absint( $_POST['quantity'] ) : 1;
    $addon_id     = isset( $_POST['addon_id'] ) ? absint( $_POST['addon_id'] ) : 0;
    $addon_var_id = isset( $_POST['addon_variation_id'] ) ? absint( $_POST['addon_variation_id'] ) : 0;

    if ( ! $product_id ) {
        wp_send_json_error( array( 'message' => __( 'Invalid product', 'flavor-starter' ) ) );
    }

    $added = array();
    $errors = array();

    // Add main product
    $main_product_id = $variation_id ?: $product_id;
    $result = WC()->cart->add_to_cart( $product_id, $quantity, $variation_id );
    
    if ( $result ) {
        $added[] = $main_product_id;
    } else {
        $errors[] = __( 'Could not add main product to cart', 'flavor-starter' );
    }

    // Add add-on if selected
    if ( $addon_id && empty( $errors ) ) {
        $addon_product_id = $addon_var_id ?: $addon_id;
        $addon_result = WC()->cart->add_to_cart( $addon_id, 1, $addon_var_id );
        
        if ( $addon_result ) {
            $added[] = $addon_product_id;
        } else {
            $errors[] = __( 'Could not add add-on to cart', 'flavor-starter' );
        }
    }

    if ( ! empty( $errors ) ) {
        wp_send_json_error( array( 'message' => implode( ', ', $errors ) ) );
    }

    // Get updated cart fragments
    ob_start();
    woocommerce_mini_cart();
    $mini_cart = ob_get_clean();

    $data = array(
        'success'    => true,
        'added'      => $added,
        'cart_count' => WC()->cart->get_cart_contents_count(),
        'cart_total' => WC()->cart->get_cart_total(),
        'fragments'  => apply_filters( 'woocommerce_add_to_cart_fragments', array(
            'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini_cart . '</div>',
        ) ),
        'cart_hash'  => WC()->cart->get_cart_hash(),
    );

    wp_send_json_success( $data );
}
add_action( 'wp_ajax_jp_card_add_to_cart', 'jp_card_ajax_add_to_cart' );
add_action( 'wp_ajax_nopriv_jp_card_add_to_cart', 'jp_card_ajax_add_to_cart' );

/**
 * ============================================================================
 * 8. TEMPLATE HELPER FUNCTIONS
 * ============================================================================
 */

/**
 * Render strength dots HTML
 *
 * @param int $filled Number of filled dots
 * @param int $total Total dots (default 6)
 * @return string HTML output
 */
function jp_card_render_strength_dots( $filled, $total = 6 ) {
    $html = '<span class="jp-card__strength-dots">';
    for ( $i = 1; $i <= $total; $i++ ) {
        $class = $i <= $filled ? 'jp-dot jp-dot--filled' : 'jp-dot jp-dot--empty';
        $html .= '<span class="' . esc_attr( $class ) . '"></span>';
    }
    $html .= '</span>';
    return $html;
}

/**
 * Render main variation select
 *
 * @param WC_Product $product Product object
 * @param array $variations Variations data
 * @param bool $main_in_stock Whether main product has any in-stock variation
 * @return string HTML output
 */
function jp_card_render_variation_select( $product, $variations, $main_in_stock = true ) {
    if ( empty( $variations ) ) {
        return '';
    }

    $default_variation = null;
    
    // Find first in-stock variation as default
    foreach ( $variations as $var_id => $var ) {
        if ( $var['in_stock'] ) {
            if ( null === $default_variation ) {
                $default_variation = $var_id;
            }
        }
    }

    // Check if any variation is in stock
    $has_stock = ( $default_variation !== null );
    $is_disabled = ! $has_stock;

    ob_start();
    ?>
    <div class="jp-card__variation-wrapper<?php echo $is_disabled ? ' jp-card__variation-wrapper--disabled' : ''; ?>">
        <select class="jp-card__variation-select" 
                name="jp_variation_id" 
                data-product-id="<?php echo esc_attr( $product->get_id() ); ?>"
                <?php echo $is_disabled ? 'disabled' : ''; ?>>
            <?php if ( ! $has_stock ) : ?>
            <option value=""><?php esc_html_e( 'Out of stock', 'flavor-starter' ); ?></option>
            <?php else : ?>
                <?php foreach ( $variations as $var_id => $var ) : 
                    if ( ! $var['in_stock'] ) continue;
                    $selected = ( $var_id === $default_variation ) ? 'selected' : '';
                ?>
                <option value="<?php echo esc_attr( $var_id ); ?>" 
                        <?php echo $selected; ?>
                        data-regular="<?php echo esc_attr( $var['regular_price'] ); ?>"
                        data-sale="<?php echo esc_attr( $var['sale_price'] ); ?>"
                        data-per-can="<?php echo esc_attr( $var['per_can_price'] ); ?>"
                        data-per-can-regular="<?php echo esc_attr( $var['per_can_regular'] ); ?>"
                        data-save-amount="<?php echo esc_attr( $var['save_amount'] ); ?>"
                        data-save-percent="<?php echo esc_attr( $var['save_percent'] ); ?>"
                        data-can-count="<?php echo esc_attr( $var['can_count'] ); ?>"
                        data-image-src="<?php echo esc_url( $var['image_src'] ); ?>">
                    <?php echo esc_html( jp_card_format_option_text( $var ) ); ?>
                </option>
                <?php endforeach; ?>
            <?php endif; ?>
        </select>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Render add-on select
 * Layout: Small thumbnail on left, dropdown on right
 *
 * @param array $fbt_products FBT products data
 * @param bool $main_in_stock Whether main product is in stock
 * @return string HTML output
 */
function jp_card_render_addon_select( $fbt_products, $main_in_stock = true ) {
    if ( empty( $fbt_products ) ) {
        return '';
    }

    // Get first FBT product
    $fbt = $fbt_products[0];
    $addon_variations = jp_card_get_addon_variations( $fbt );
    
    // If main product is out of stock, disable add-on
    $is_disabled = ! $main_in_stock;

    ob_start();
    ?>
    <div class="jp-card__addon-wrapper<?php echo $is_disabled ? ' jp-card__addon-wrapper--disabled' : ''; ?>" 
         data-bundle-id="<?php echo esc_attr( $fbt['bundle_id'] ); ?>">
        <label class="jp-card__addon-label"><?php esc_html_e( 'ADD-ON', 'flavor-starter' ); ?></label>
        
        <div class="jp-card__addon-row">
            <!-- Small thumbnail on the left -->
            <div class="jp-card__addon-thumb">
                <?php if ( $fbt['image_src'] ) : ?>
                <img src="<?php echo esc_url( $fbt['image_src'] ); ?>" 
                     alt="<?php echo esc_attr( $fbt['name'] ); ?>"
                     class="jp-card__addon-image">
                <?php endif; ?>
            </div>
            
            <!-- Dropdown on the right -->
            <div class="jp-card__addon-select-wrap">
                <select class="jp-card__addon-select" 
                        name="jp_addon_id"
                        data-addon-product-id="<?php echo esc_attr( $fbt['product_id'] ); ?>"
                        data-discount="<?php echo esc_attr( $fbt['discount'] ); ?>"
                        <?php echo $is_disabled ? 'disabled' : ''; ?>>
                    <option value="" data-price="0" data-regular="0" data-image-src="">
                        <?php esc_html_e( 'No add-on', 'flavor-starter' ); ?>
                    </option>
                    <?php 
                    if ( isset( $addon_variations['simple'] ) ) :
                        $simple = $addon_variations['simple'];
                        // Format: [Product Name] - £x.xx
                        $option_text = $fbt['name'] . ' - ' . wp_strip_all_tags( wc_price( $simple['sale_price'] ) );
                    ?>
                    <option value="<?php echo esc_attr( $simple['id'] ); ?>"
                            data-price="<?php echo esc_attr( $simple['sale_price'] ); ?>"
                            data-regular="<?php echo esc_attr( $simple['regular_price'] ); ?>"
                            data-image-src="<?php echo esc_url( $simple['image_src'] ); ?>">
                        <?php echo esc_html( $option_text ); ?>
                    </option>
                    <?php else : ?>
                        <?php foreach ( $addon_variations as $var_id => $var ) : 
                            // Format: [Product Name] - [Variation Name] - £x.xx / pack
                            $option_text = $fbt['name'] . ' - ' . $var['quantity_label'];
                            $option_text .= ' - ' . wp_strip_all_tags( wc_price( $var['sale_price'] ) ) . ' ' . __( '/ pack', 'flavor-starter' );
                        ?>
                        <option value="<?php echo esc_attr( $var_id ); ?>"
                                data-price="<?php echo esc_attr( $var['sale_price'] ); ?>"
                                data-regular="<?php echo esc_attr( $var['regular_price'] ); ?>"
                                data-original="<?php echo esc_attr( $var['original_sale'] ); ?>"
                                data-image-src="<?php echo esc_url( $var['image_src'] ); ?>">
                            <?php echo esc_html( $option_text ); ?>
                        </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Render Total price row
 *
 * @param array $default_variation Default variation data
 * @return string HTML output
 */
function jp_card_render_total_row( $default_variation ) {
    $regular = isset( $default_variation['regular_price'] ) ? $default_variation['regular_price'] : 0;
    $sale = isset( $default_variation['sale_price'] ) ? $default_variation['sale_price'] : 0;
    $save_amount = isset( $default_variation['save_amount'] ) ? $default_variation['save_amount'] : 0;
    $save_percent = isset( $default_variation['save_percent'] ) ? $default_variation['save_percent'] : 0;
    $has_discount = $save_amount > 0;

    ob_start();
    ?>
    <div class="jp-card__total-row">
        <span class="jp-card__total-label"><?php esc_html_e( 'Total:', 'flavor-starter' ); ?></span>
        <div class="jp-card__total-prices">
            <?php if ( $has_discount ) : ?>
            <span class="jp-card__total-regular">
                <del><?php echo wc_price( $regular ); ?></del>
            </span>
            <?php endif; ?>
            <span class="jp-card__total-sale" data-current-price="<?php echo esc_attr( $sale ); ?>">
                <?php echo wc_price( $sale ); ?>
            </span>
            <?php if ( $has_discount ) : ?>
            <span class="jp-card__total-save">
                <?php 
                printf(
                    /* translators: %1$s: save amount, %2$d: save percent */
                    esc_html__( 'Save %1$s | %2$d%% OFF', 'flavor-starter' ),
                    wp_strip_all_tags( wc_price( $save_amount ) ),
                    $save_percent
                );
                ?>
            </span>
            <?php endif; ?>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Render Add to Cart button
 *
 * @param WC_Product $product Product object
 * @param bool $in_stock Whether product is in stock
 * @return string HTML output
 */
function jp_card_render_add_to_cart_button( $product, $in_stock = true ) {
    ob_start();
    
    if ( $in_stock ) :
    ?>
    <button type="button" 
            class="jp-card__add-to-cart button alt"
            data-product-id="<?php echo esc_attr( $product->get_id() ); ?>">
        <?php esc_html_e( 'Add to Cart', 'flavor-starter' ); ?>
    </button>
    <?php else : ?>
    <button type="button" 
            class="jp-card__notify-me button"
            data-product-id="<?php echo esc_attr( $product->get_id() ); ?>"
            aria-disabled="true">
        <?php esc_html_e( 'Notify Me', 'flavor-starter' ); ?>
    </button>
    <?php 
    endif;
    
    return ob_get_clean();
}

/**
 * Get default variation from variations array
 *
 * @param array $variations Variations array
 * @return array|null Default variation data
 */
function jp_card_get_default_variation( $variations ) {
    foreach ( $variations as $var ) {
        if ( $var['in_stock'] ) {
            return $var;
        }
    }
    return reset( $variations ) ?: null;
}

/**
 * Get default variation ID based on WooCommerce product settings
 *
 * @param WC_Product_Variable $product Product object
 * @param array $variations Variations data from jp_card_get_variation_data()
 * @return int|null Variation ID or null
 */
function jp_card_get_default_variation_id( $product, $variations ) {
    if ( ! $product || 'variable' !== $product->get_type() ) {
        return null;
    }

    // Get default attributes from product settings
    $default_attributes = $product->get_default_attributes();
    
    if ( empty( $default_attributes ) ) {
        // No default set, return first in-stock variation
        foreach ( $variations as $var_id => $var ) {
            if ( $var['in_stock'] ) {
                return (int) $var_id;
            }
        }
        return null;
    }

    // Try to find matching variation using WooCommerce data store
    $data_store = WC_Data_Store::load( 'product' );
    $variation_id = $data_store->find_matching_product_variation( $product, $default_attributes );
    
    if ( $variation_id && isset( $variations[ $variation_id ] ) ) {
        return (int) $variation_id;
    }

    // Manual matching as fallback
    foreach ( $variations as $var_id => $var ) {
        $variation = wc_get_product( $var_id );
        if ( ! $variation ) {
            continue;
        }

        $var_attrs = $variation->get_attributes();
        $match = true;

        foreach ( $default_attributes as $attr_name => $attr_value ) {
            $taxonomy = 'pa_' . $attr_name;
            
            if ( isset( $var_attrs[ $taxonomy ] ) ) {
                if ( $var_attrs[ $taxonomy ] !== $attr_value && ! empty( $var_attrs[ $taxonomy ] ) ) {
                    $match = false;
                    break;
                }
            } elseif ( isset( $var_attrs[ $attr_name ] ) ) {
                if ( $var_attrs[ $attr_name ] !== $attr_value && ! empty( $var_attrs[ $attr_name ] ) ) {
                    $match = false;
                    break;
                }
            }
        }

        if ( $match && $var['in_stock'] ) {
            return (int) $var_id;
        }
    }

    // Still no match, return first in-stock variation
    foreach ( $variations as $var_id => $var ) {
        if ( $var['in_stock'] ) {
            return (int) $var_id;
        }
    }

    return null;
}
