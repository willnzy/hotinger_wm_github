/**
 * Joy Product Card - JavaScript
 * @version 1.2.0
 */
(function($) {
    'use strict';

    var JoyProductCard = {
        config: null,

        init: function() {
            this.config = window.JoyCardConfig || {};
            this.bindEvents();
            this.initAllCards();
        },

        bindEvents: function() {
            var self = this;

            // Variation change
            $(document).on('change', '.jp-card__variation-select', function() {
                var $card = $(this).closest('.jp-card');
                self.onVariationChange($card);
            });

            // Add-on change
            $(document).on('change', '.jp-card__addon-select', function() {
                var $card = $(this).closest('.jp-card');
                self.onAddonChange($card);
            });

            // Add to cart
            $(document).on('click', '[data-add-to-cart]', function(e) {
                e.preventDefault();
                var $card = $(this).closest('.jp-card');
                self.addToCart($card);
            });

            // Prevent image selection on double-click
            $(document).on('mousedown', '.jp-card img, .jp-card__image-area', function(e) {
                if (e.detail > 1) {
                    e.preventDefault();
                }
            });

            // Re-init on AJAX load (Woodmart lazy load)
            $(document).on('wood-images-loaded wdShopPageInit', function() {
                self.initAllCards();
            });
        },

        initAllCards: function() {
            var self = this;
            $('.jp-card').each(function() {
                var $card = $(this);
                if (!$card.data('jp-initialized')) {
                    self.initCard($card);
                    $card.data('jp-initialized', true);
                }
            });
        },

        initCard: function($card) {
            // Initial calculation
            this.updatePrices($card);
        },

        onVariationChange: function($card) {
            this.updateMainPriceRow($card);
            this.updatePrices($card);
        },

        onAddonChange: function($card) {
            this.updateAddonPriceRow($card);
            this.updateAddonImage($card);
            this.updatePrices($card);
        },

        updateMainPriceRow: function($card) {
            var $select = $card.find('.jp-card__variation-select');
            var $priceRow = $card.find('[data-main-price-row]');
            var $option = $select.find('option:selected');

            if (!$option.val()) {
                $priceRow.html('');
                return;
            }

            var regular = parseFloat($option.data('regular')) || 0;
            var sale = parseFloat($option.data('sale')) || 0;
            var saveAmount = parseFloat($option.data('save-amount')) || 0;

            var html = '';
            if (saveAmount > 0) {
                html += '<del class="jp-price-del">' + this.formatPrice(regular) + '</del>';
            }
            html += '<span class="jp-price-current">' + this.formatPrice(sale) + '</span>';
            if (saveAmount > 0) {
                html += '<span class="jp-price-save">Save ' + this.formatPrice(saveAmount) + '</span>';
            }

            $priceRow.html(html);
        },

        updateAddonPriceRow: function($card) {
            var $select = $card.find('.jp-card__addon-select');
            var $priceRow = $card.find('[data-addon-price-row]');
            var $option = $select.find('option:selected');

            var price = parseFloat($option.data('price')) || 0;
            var regular = parseFloat($option.data('regular')) || 0;
            var saveAmount = parseFloat($option.data('save-amount')) || 0;

            if (!$option.val() || price === 0) {
                $priceRow.hide().html('');
                return;
            }

            var html = '';
            if (saveAmount > 0 && regular > price) {
                html += '<del class="jp-price-del">' + this.formatPrice(regular) + '</del>';
            }
            html += '<span class="jp-price-current">' + this.formatPrice(price) + '</span>';
            if (saveAmount > 0) {
                html += '<span class="jp-price-save">Save ' + this.formatPrice(saveAmount) + '</span>';
            }

            $priceRow.html(html).show();
        },

        updateAddonImage: function($card) {
            var $select = $card.find('.jp-card__addon-select');
            var $thumb = $card.find('[data-addon-thumb]');
            var $img = $thumb.find('img');
            var $option = $select.find('option:selected');
            var imgSrc = $option.data('image-src');

            if (imgSrc && $img.length) {
                $img.attr('src', imgSrc);
            }
        },

        updatePrices: function($card) {
            var self = this;

            // Get main variation data
            var $varSelect = $card.find('.jp-card__variation-select');
            var $varOption = $varSelect.find('option:selected');
            
            var mainRegular = parseFloat($varOption.data('regular')) || 0;
            var mainSale = parseFloat($varOption.data('sale')) || 0;

            // Get addon data
            var $addonSelect = $card.find('.jp-card__addon-select');
            var $addonOption = $addonSelect.find('option:selected');
            
            var addonRegular = parseFloat($addonOption.data('regular')) || 0;
            var addonPrice = parseFloat($addonOption.data('price')) || 0;

            // Calculate totals
            var totalRegular = mainRegular + addonRegular;
            var totalSale = mainSale + addonPrice;
            var totalSave = totalRegular - totalSale;
            var discountPercent = 0;

            if (totalRegular > 0 && totalSale < totalRegular) {
                discountPercent = Math.round(((totalRegular - totalSale) / totalRegular) * 100);
            }

            // Update Total Row
            this.updateTotalRow($card, totalRegular, totalSale, totalSave);

            // Update Discount Badge
            this.updateDiscountBadge($card, discountPercent);
        },

        updateTotalRow: function($card, totalRegular, totalSale, totalSave) {
            var $total = $card.find('[data-total-row]');
            var $prices = $total.find('.jp-card__total-prices');

            var html = '';
            if (totalSave > 0) {
                html += '<del class="jp-card__total-del" data-total-regular>' + this.formatPrice(totalRegular) + '</del>';
            }
            html += '<span class="jp-card__total-current" data-total-current>' + this.formatPrice(totalSale) + '</span>';
            if (totalSave > 0) {
                html += '<span class="jp-card__total-save" data-total-save>Save ' + this.formatPrice(totalSave) + '</span>';
            }

            $prices.html(html);
        },

        updateDiscountBadge: function($card, discountPercent) {
            var $badge = $card.find('[data-discount-badge]');
            var $value = $badge.find('.jp-discount-value');

            if (discountPercent > 0) {
                $value.text(discountPercent);
                $badge.show();
            } else {
                $badge.hide();
            }
        },

        formatPrice: function(price) {
            if (!this.config) {
                return price.toFixed(2);
            }

            var symbol = this.config.currency_symbol || '$';
            var decimals = parseInt(this.config.decimals) || 2;
            var decimalSep = this.config.decimal_sep || '.';
            var thousandSep = this.config.thousand_sep || ',';
            var position = this.config.currency_pos || 'left';

            price = parseFloat(price) || 0;
            
            var parts = price.toFixed(decimals).split('.');
            parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, thousandSep);
            var formatted = parts.join(decimalSep);

            switch (position) {
                case 'left':
                    return symbol + formatted;
                case 'right':
                    return formatted + symbol;
                case 'left_space':
                    return symbol + ' ' + formatted;
                case 'right_space':
                    return formatted + ' ' + symbol;
                default:
                    return symbol + formatted;
            }
        },

        addToCart: function($card) {
            var self = this;
            var $btn = $card.find('[data-add-to-cart]');
            var $textSpan = $btn.find('.jp-btn-text');
            var $loadingSpan = $btn.find('.jp-btn-loading');
            var $addedSpan = $btn.find('.jp-btn-added');

            // Get card data
            var cardData = $card.data('jp-card');
            if (!cardData) {
                console.error('JP Card: No card data found');
                return;
            }

            // Get selected variation
            var $varSelect = $card.find('.jp-card__variation-select');
            var variationId = $varSelect.val() || 0;
            var productId = cardData.productId;

            // Get selected addon
            var $addonSelect = $card.find('.jp-card__addon-select');
            var addonValue = $addonSelect.val() || '';
            var addonProductId = $addonSelect.data('addon-product-id') || 0;

            if (!variationId && cardData.productType === 'variable') {
                alert('Please select an option');
                return;
            }

            // Set loading state
            $btn.addClass('jp-btn--loading').prop('disabled', true);
            $textSpan.hide();
            $loadingSpan.show();

            // Prepare data
            var data = {
                action: 'jp_card_add_to_cart',
                nonce: this.config.nonce,
                product_id: productId,
                variation_id: variationId,
                quantity: 1
            };

            // Add addon if selected
            if (addonValue) {
                // Check if it's a variation ID (number) or simple product
                if (parseInt(addonValue) == addonValue) {
                    // Could be variation ID or simple product ID
                    var addonProduct = wc_get_product ? wc_get_product(addonValue) : null;
                    data.addon_id = addonProductId;
                    data.addon_variation_id = addonValue;
                }
            }

            $.ajax({
                url: this.config.ajax_url,
                type: 'POST',
                data: data,
                success: function(response) {
                    if (response.success) {
                        // Show added state
                        $loadingSpan.hide();
                        $addedSpan.show();
                        $btn.removeClass('jp-btn--loading').addClass('jp-btn--added');

                        // Update cart fragments
                        if (response.data && response.data.fragments) {
                            $.each(response.data.fragments, function(key, value) {
                                $(key).replaceWith(value);
                            });
                        }

                        // Trigger WooCommerce events
                        $(document.body).trigger('added_to_cart', [response.data.fragments, response.data.cart_hash]);

                        // Reset after 2 seconds
                        setTimeout(function() {
                            $btn.removeClass('jp-btn--added').prop('disabled', false);
                            $addedSpan.hide();
                            $textSpan.show();
                        }, 2000);

                    } else {
                        self.showError($btn, response.data ? response.data.message : 'Error');
                    }
                },
                error: function() {
                    self.showError($btn, 'Network error');
                }
            });
        },

        showError: function($btn, message) {
            var $textSpan = $btn.find('.jp-btn-text');
            var $loadingSpan = $btn.find('.jp-btn-loading');

            $btn.removeClass('jp-btn--loading').prop('disabled', false);
            $loadingSpan.hide();
            $textSpan.show();

            // Could show a toast notification here
            console.error('JP Card Error:', message);
        }
    };

    // Initialize
    $(document).ready(function() {
        JoyProductCard.init();
    });

    // Export for external access
    window.JoyProductCard = JoyProductCard;

})(jQuery);
