<?php
/**
 * Joy Product Card - Standard Product Template Override
 * @version 1.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

global $product;

if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
    return;
}

$product_id   = $product->get_id();
$product_type = $product->get_type();
$is_variable  = 'variable' === $product_type;

// Get variation data
$variations = array();
$default_variation = null;
$default_variation_id = 0;

if ( $is_variable ) {
    $variations = jp_card_get_variation_data( $product );
    
    // Get default variation from WooCommerce default attributes
    $default_variation_id = jp_card_get_default_variation_id( $product, $variations );
    
    if ( $default_variation_id && isset( $variations[ $default_variation_id ] ) ) {
        $default_variation = $variations[ $default_variation_id ];
    } else {
        // Fallback: first in-stock variation
        foreach ( $variations as $var_id => $var ) {
            if ( $var['in_stock'] ) {
                $default_variation_id = $var_id;
                $default_variation = $var;
                break;
            }
        }
    }
}

// Get FBT/Add-on data
$fbt_products = jp_card_get_fbt_products( $product_id );
$has_addon = ! empty( $fbt_products );

// Get display attributes
$attrs = jp_card_get_display_attributes( $product );

// Get promo badge
$promo_badge = jp_card_get_promo_badge( $product_id );

// Check stock status
$in_stock = $product->is_in_stock();
$has_any_stock = false;
if ( $is_variable ) {
    foreach ( $variations as $var ) {
        if ( $var['in_stock'] ) {
            $has_any_stock = true;
            break;
        }
    }
    $in_stock = $has_any_stock;
}

// Calculate initial discount for badge
$discount_percent = 0;
$total_regular = 0;
$total_sale = 0;
if ( $default_variation ) {
    $total_regular = $default_variation['regular_price'];
    $total_sale = $default_variation['sale_price'];
    if ( $total_regular > 0 && $total_sale < $total_regular ) {
        $discount_percent = round( ( ( $total_regular - $total_sale ) / $total_regular ) * 100 );
    }
}

// Prepare JSON data for JS
$card_data = array(
    'productId'          => $product_id,
    'productType'        => $product_type,
    'variations'         => $variations,
    'defaultVariationId' => $default_variation_id,
    'hasAddon'           => $has_addon,
    'inStock'            => $in_stock,
);

if ( $has_addon ) {
    $card_data['bundleId'] = $fbt_products[0]['bundle_id'];
    $card_data['addonProductId'] = $fbt_products[0]['product_id'];
    $card_data['mainDiscount'] = $fbt_products[0]['main_discount'];
}

// Remove Woodmart default sale flash
remove_action( 'woocommerce_before_shop_loop_item_title', 'woocommerce_show_product_loop_sale_flash', 10 );

do_action( 'woocommerce_before_shop_loop_item' );
?>

<div class="product-wrapper jp-card<?php echo ! $in_stock ? ' jp-card--out-of-stock' : ''; ?>" 
     data-jp-card="<?php echo esc_attr( wp_json_encode( $card_data ) ); ?>">
    
    <!-- IMAGE AREA -->
    <div class="product-element-top wd-quick-shop jp-card__image-area">
        
        <!-- Left Badges -->
        <div class="jp-card__badges-left">
            <?php if ( $promo_badge ) : ?>
            <span class="jp-card__badge jp-card__badge--<?php echo esc_attr( $promo_badge['type'] ); ?>">
                <?php echo esc_html( $promo_badge['text'] ); ?>
            </span>
            <?php endif; ?>
            
            <span class="jp-card__badge jp-card__badge--discount" 
                  data-discount-badge
                  style="<?php echo $discount_percent > 0 ? '' : 'display:none;'; ?>">
                -<span class="jp-discount-value"><?php echo esc_html( $discount_percent ); ?></span>%
            </span>
        </div>
        
        <!-- Right Badges -->
        <div class="jp-card__badges-right">
            <?php if ( $attrs['pouch_type'] ) : ?>
            <span class="jp-card__badge jp-card__badge--attr">
                <?php echo esc_html( $attrs['pouch_type'] ); ?>
            </span>
            <?php endif; ?>
            
            <?php if ( $attrs['nicotine_mg'] ) : ?>
            <span class="jp-card__badge jp-card__badge--attr jp-card__badge--nicotine">
                <?php echo esc_html( $attrs['nicotine_mg'] ); ?>
            </span>
            <?php endif; ?>
            
            <?php if ( $attrs['strength_level'] ) : ?>
            <div class="jp-card__strength">
                <?php echo jp_card_render_strength_dots( $attrs['strength_dots'] ); ?>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Product Image -->
        <a href="<?php echo esc_url( get_permalink() ); ?>" 
           class="product-image-link jp-card__image-link"
           draggable="false">
            <?php do_action( 'woocommerce_before_shop_loop_item_title' ); ?>
        </a>
        
        <!-- Flavor Tag -->
        <?php if ( $attrs['flavor'] ) : ?>
        <span class="jp-card__flavor-tag" 
              style="border-color: <?php echo esc_attr( $attrs['flavor_color'] ); ?>; color: <?php echo esc_attr( $attrs['flavor_color'] ); ?>;">
            <?php echo esc_html( $attrs['flavor'] ); ?>
        </span>
        <?php endif; ?>

        <?php
        if ( 'no' === woodmart_loop_prop( 'grid_gallery' ) || ! woodmart_loop_prop( 'grid_gallery' ) ) {
            woodmart_hover_image();
        }
        ?>

        <!-- Action Buttons -->
        <div class="wd-buttons wd-pos-r-t<?php echo woodmart_get_old_classes( ' woodmart-buttons' ); ?>">
            <?php woodmart_enqueue_js_script( 'btns-tooltip' ); ?>
            <?php woodmart_add_to_compare_loop_btn(); ?>
            <?php woodmart_quick_view_btn( $product_id ); ?>
            <?php do_action( 'woodmart_product_action_buttons' ); ?>
        </div>
    </div>

    <!-- CONTENT AREA -->
    <div class="<?php echo ( woodmart_loop_prop( 'stretch_product_desktop' ) || woodmart_loop_prop( 'stretch_product_tablet' ) || woodmart_loop_prop( 'stretch_product_mobile' ) ) ? 'product-element-bottom ' : ''; ?>jp-card__content">

        <?php woodmart_product_brands_links(); ?>
        <?php do_action( 'woocommerce_shop_loop_item_title' ); ?>

        <?php if ( 0 < $product->get_average_rating() || woodmart_get_opt( 'show_empty_star_rating' ) ) : ?>
            <?php echo wp_kses_post( woodmart_get_product_rating() ); ?>
        <?php endif; ?>

        <!-- MAIN PRODUCT SECTION -->
        <?php if ( $is_variable && ! empty( $variations ) ) : ?>
        <div class="jp-card__main-section">
            <!-- Price Row (above dropdown) -->
            <div class="jp-card__price-row" data-main-price-row>
                <?php if ( $default_variation ) : ?>
                    <?php if ( $default_variation['is_on_sale'] && $default_variation['save_amount'] > 0 ) : ?>
                    <del class="jp-price-del"><?php echo wc_price( $default_variation['regular_price'] ); ?></del>
                    <?php endif; ?>
                    <span class="jp-price-current"><?php echo wc_price( $default_variation['sale_price'] ); ?></span>
                    <?php if ( $default_variation['save_amount'] > 0 ) : ?>
                    <span class="jp-price-save"><?php printf( esc_html__( 'Save %s', 'flavor-starter' ), wp_strip_all_tags( wc_price( $default_variation['save_amount'] ) ) ); ?></span>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            
            <!-- Variation Dropdown -->
            <div class="jp-card__select-wrapper<?php echo ! $in_stock ? ' jp-card--disabled' : ''; ?>">
                <select class="jp-card__select jp-card__variation-select" 
                        name="jp_variation_id" 
                        data-product-id="<?php echo esc_attr( $product_id ); ?>"
                        <?php echo ! $in_stock ? 'disabled' : ''; ?>>
                    <?php if ( ! $in_stock ) : ?>
                    <option value=""><?php esc_html_e( 'Out of stock', 'flavor-starter' ); ?></option>
                    <?php else : ?>
                        <?php foreach ( $variations as $var_id => $var ) : 
                            if ( ! $var['in_stock'] ) continue;
                            $selected = ( (int) $var_id === (int) $default_variation_id ) ? 'selected' : '';
                            // Format: [Qty Label] - £x.xx per can
                            $opt_text = $var['quantity_label'] . ' - ' . wp_strip_all_tags( wc_price( $var['per_can_price'] ) ) . ' ' . __( 'per can', 'flavor-starter' );
                        ?>
                        <option value="<?php echo esc_attr( $var_id ); ?>" 
                                <?php echo $selected; ?>
                                data-regular="<?php echo esc_attr( $var['regular_price'] ); ?>"
                                data-sale="<?php echo esc_attr( $var['sale_price'] ); ?>"
                                data-per-can="<?php echo esc_attr( $var['per_can_price'] ); ?>"
                                data-save-amount="<?php echo esc_attr( $var['save_amount'] ); ?>"
                                data-save-percent="<?php echo esc_attr( $var['save_percent'] ); ?>"
                                data-can-count="<?php echo esc_attr( $var['can_count'] ); ?>"
                                data-image-src="<?php echo esc_url( $var['image_src'] ); ?>">
                            <?php echo esc_html( $opt_text ); ?>
                        </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>
        </div>
        <?php endif; ?>

        <!-- ADD-ON SECTION -->
        <?php if ( $has_addon ) : 
            $fbt = $fbt_products[0];
            $addon_variations = jp_card_get_addon_variations( $fbt );
        ?>
        <div class="jp-card__addon-section">
            <label class="jp-card__addon-label"><?php esc_html_e( 'ADD-ON', 'flavor-starter' ); ?></label>
            
            <!-- Add-on Price Row (hidden when no addon selected) -->
            <div class="jp-card__price-row jp-card__addon-price-row" data-addon-price-row style="display: none;"></div>
            
            <!-- Add-on Row: Thumb + Dropdown -->
            <div class="jp-card__addon-row">
                <div class="jp-card__addon-thumb" data-addon-thumb>
                    <?php if ( $fbt['image_src'] ) : ?>
                    <img src="<?php echo esc_url( $fbt['image_src'] ); ?>" 
                         alt="<?php echo esc_attr( $fbt['name'] ); ?>"
                         draggable="false">
                    <?php endif; ?>
                </div>
                
                <div class="jp-card__select-wrapper jp-card__addon-select-wrapper<?php echo ! $in_stock ? ' jp-card--disabled' : ''; ?>">
                    <select class="jp-card__select jp-card__addon-select" 
                            name="jp_addon_id"
                            data-addon-product-id="<?php echo esc_attr( $fbt['product_id'] ); ?>"
                            data-discount="<?php echo esc_attr( $fbt['discount'] ); ?>"
                            <?php echo ! $in_stock ? 'disabled' : ''; ?>>
                        <option value="" data-price="0" data-regular="0" data-save-amount="0" data-image-src="<?php echo esc_url( $fbt['image_src'] ); ?>">
                            <?php esc_html_e( 'No add-on', 'flavor-starter' ); ?>
                        </option>
                        <?php 
                        if ( isset( $addon_variations['simple'] ) ) :
                            $simple = $addon_variations['simple'];
                            $opt_text = $fbt['name'] . ' - ' . wp_strip_all_tags( wc_price( $simple['per_can_price'] ) ) . ' ' . __( 'per pack', 'flavor-starter' );
                            $save = $simple['regular_price'] - $simple['sale_price'];
                        ?>
                        <option value="<?php echo esc_attr( $simple['id'] ); ?>"
                                data-price="<?php echo esc_attr( $simple['sale_price'] ); ?>"
                                data-regular="<?php echo esc_attr( $simple['regular_price'] ); ?>"
                                data-save-amount="<?php echo esc_attr( $save ); ?>"
                                data-image-src="<?php echo esc_url( $simple['image_src'] ); ?>">
                            <?php echo esc_html( $opt_text ); ?>
                        </option>
                        <?php else : ?>
                            <?php foreach ( $addon_variations as $var_id => $var ) : 
                                $per_pack = isset( $var['per_can_price'] ) ? $var['per_can_price'] : ( $var['sale_price'] / max( 1, $var['can_count'] ) );
                                $opt_text = $fbt['name'] . ' - ' . $var['quantity_label'] . ' - ' . wp_strip_all_tags( wc_price( $per_pack ) ) . ' ' . __( 'per pack', 'flavor-starter' );
                                $save = $var['regular_price'] - $var['sale_price'];
                            ?>
                            <option value="<?php echo esc_attr( $var_id ); ?>"
                                    data-price="<?php echo esc_attr( $var['sale_price'] ); ?>"
                                    data-regular="<?php echo esc_attr( $var['regular_price'] ); ?>"
                                    data-save-amount="<?php echo esc_attr( $save ); ?>"
                                    data-image-src="<?php echo esc_url( $var['image_src'] ); ?>">
                                <?php echo esc_html( $opt_text ); ?>
                            </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- TOTAL ROW -->
        <div class="jp-card__total" data-total-row>
            <span class="jp-card__total-label"><?php esc_html_e( 'Total:', 'flavor-starter' ); ?></span>
            <div class="jp-card__total-prices">
                <?php if ( $default_variation ) : ?>
                    <?php if ( $default_variation['save_amount'] > 0 ) : ?>
                    <del class="jp-card__total-del" data-total-regular><?php echo wc_price( $default_variation['regular_price'] ); ?></del>
                    <?php endif; ?>
                    <span class="jp-card__total-current" data-total-current><?php echo wc_price( $default_variation['sale_price'] ); ?></span>
                    <?php if ( $default_variation['save_amount'] > 0 ) : ?>
                    <span class="jp-card__total-save" data-total-save><?php printf( esc_html__( 'Save %s', 'flavor-starter' ), wp_strip_all_tags( wc_price( $default_variation['save_amount'] ) ) ); ?></span>
                    <?php endif; ?>
                <?php elseif ( ! $is_variable ) : ?>
                    <span class="jp-card__total-current"><?php echo $product->get_price_html(); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <!-- ADD TO CART BUTTON -->
        <div class="jp-card__actions">
            <?php if ( $in_stock ) : ?>
            <button type="button" class="jp-card__btn jp-card__btn--cart" data-add-to-cart>
                <span class="jp-btn-text"><?php esc_html_e( 'ADD TO CART', 'flavor-starter' ); ?></span>
                <span class="jp-btn-loading" style="display:none;"><?php esc_html_e( 'Adding...', 'flavor-starter' ); ?></span>
                <span class="jp-btn-added" style="display:none;"><?php esc_html_e( 'Added!', 'flavor-starter' ); ?></span>
            </button>
            <?php else : ?>
            <a href="<?php echo esc_url( get_permalink() ); ?>" class="jp-card__btn jp-card__btn--notify">
                <?php esc_html_e( 'NOTIFY ME', 'flavor-starter' ); ?>
            </a>
            <?php endif; ?>
        </div>

        <?php if ( woodmart_loop_prop( 'progress_bar' ) ) : ?>
            <?php woodmart_stock_progress_bar(); ?>
        <?php endif; ?>

        <?php if ( woodmart_loop_prop( 'timer' ) ) : ?>
            <?php woodmart_product_sale_countdown( array( 'products_hover' => 'standard' ) ); ?>
        <?php endif; ?>

    </div>
</div>
<?php
add_action( 'woocommerce_before_shop_loop_item_title', 'woocommerce_show_product_loop_sale_flash', 10 );
?>
