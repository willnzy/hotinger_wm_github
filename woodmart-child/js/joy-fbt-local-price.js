(function($) {
    'use strict';

    /**
     * FBT Local Price Calculation + Per Can Display
     * Final Version: Native Capture Interceptor + Loading Killer + Right-Side Currency Support
     */
    var JoyFbtLocalPrice = {
        
        bundlesData: {},
        initialized: false,
        debug: false,
        
        config: {
            attrName: 'attribute_pa_quantity-options',
            defaultDecimals: 2,
            unitKeywords: {} 
        },
        
        labels: {
            per_can: 'per can',
            per_pack: 'per pack',
            per_box: 'per box',
            per_piece: 'per piece',
            per_unit: 'per unit',
            each: 'each'
        },
        
        itemText: {
            singular: 'For %s item',
            plural: 'For %s items'
        },
        
        init: function() {
            if (this.initialized) return;
            
            this.loadConfig();
            this.loadVariationsData();
            
            if (Object.keys(this.bundlesData).length > 0) {
                this.setupInterceptor(); // 1. Start the interceptor
                this.initFbtPerCan();    // 2. Initialize display
            }
            
            this.initMainProductPerCan();
            this.initialized = true;
        },
        
        loadConfig: function() {
            if (typeof JoyPerCan !== 'undefined') {
                if (JoyPerCan.attrName) this.config.attrName = JoyPerCan.attrName;
                if (JoyPerCan.labels) this.labels = $.extend({}, this.labels, JoyPerCan.labels);
                if (JoyPerCan.itemText) this.itemText = $.extend({}, this.itemText, JoyPerCan.itemText);
                if (JoyPerCan.unitKeywords) this.config.unitKeywords = JoyPerCan.unitKeywords;
            }
        },

        loadVariationsData: function() {
            var self = this;
            $('.wd-fbt-variations-data').each(function() {
                var $script = $(this);
                var bundleId = $script.data('bundle-id');
                if (!bundleId) return;
                try {
                    var data = JSON.parse($script.text());
                    if (data && data.products) {
                        self.bundlesData[String(bundleId)] = data;
                    }
                } catch (e) { }
            });
        },

        // ============================================
        // Core: Native DOM Interceptor
        // ============================================

        setupInterceptor: function() {
            var self = this;
            
            // Use native JS to "capture" at the document level, prioritizing over jQuery bubbling
            document.addEventListener('change', function(e) {
                var target = e.target;
                
                // Check if the event source comes from the FBT area
                var fbtWrapper = target.closest('.wd-fbt-form');
                if (!fbtWrapper) return;

                // Check if it is an input needing interception (Select or Checkbox)
                if (target.matches('.wd-fbt-product select') || target.matches('.wd-fbt-product input[type="checkbox"]')) {
                    
                    // 🛑 1. Stop event propagation immediately
                    // WoodMart's jQuery listeners will never receive this event, so AJAX won't trigger
                    e.stopPropagation();
                    e.stopImmediatePropagation();

                    var $form = $(fbtWrapper);
                    var bundleId = $form.find('input[name="wd-fbt-bundle-id"]').val();
                    var $target = $(target);

                    // 🛑 2. Force clear Loading state (Double safety)
                    // In case WoodMart's setTimeout has already started
                    self.killLoadingState($form);

                    // ✅ 3. Execute our own local calculation
                    self.updatePrices($form, bundleId);
                    
                    if (target.tagName === 'SELECT') {
                        self.updateFbtProductPerCan($target, bundleId);
                        
                        // Supplement: Simulate original theme's image swap 
                        // (Since we intercepted original code, image swap fails, so we patch it here)
                        self.updateProductImage($target);
                    }
                }
            }, true); // <--- 'true' enables capture mode, this is key!
        },

        /**
         * Force remove Loading state
         */
        killLoadingState: function($form) {
            // Remove immediately
            $form.removeClass('wd-loading');
            $form.find('.wd-loader-overlay').removeClass('wd-loading');
            
            // Continuous cleanup process to prevent original theme's setTimeout(1000ms) from overriding
            // We check and remove continuously for 1.2 seconds to ensure suppression of original logic
            var checks = 0;
            var interval = setInterval(function() {
                $form.removeClass('wd-loading');
                $form.find('.wd-loader-overlay').removeClass('wd-loading');
                checks++;
                if (checks > 12) clearInterval(interval); // Stop after 1.2 seconds
            }, 100);
        },

        /**
         * Simulate original theme's image swap function (Patch)
         */
        updateProductImage: function($select) {
            var $option = $select.find('option:selected');
            var imageSrc = $option.data('image-src');
            var imageSrcset = $option.data('image-srcset');
            
            if (imageSrc) {
                var productID = $select.closest('.wd-fbt-product').data('id');
                var $productWrapper = $select.closest('.wd-fbt').find('.wd-product[data-id="' + productID + '"]');
                var $img = $productWrapper.find('.product-image-link > img, .product-image-link > picture > img');
                
                if ($img.length) {
                    $img.attr('src', imageSrc);
                    if ($img.attr('srcset')) {
                        $img.attr('srcset', imageSrcset || imageSrc);
                    }
                }
            }
        },

        updatePrices: function($form, bundleId) {
            var data = this.bundlesData[String(bundleId)];
            if (!data || !data.products) return;

            // Clear Loading again before calculation
            this.killLoadingState($form);

            var totalOld = 0;
            var totalNew = 0;
            var itemCount = 0;

            $form.find('.wd-fbt-product').each(function() {
                var $product = $(this);
                var productId = String($product.data('id'));
                var $checkbox = $product.find('input[type="checkbox"]');
                var $select = $product.find('select');
                var $priceEl = $product.find('.wd-fbt-product-heading .price'); 

                if ($checkbox.length && !$checkbox.is(':checked')) return;

                var productData = data.products[productId];
                if (!productData) return;

                var priceInfo = null;

                if (productData.type === 'variable' && $select.length) {
                    var variationId = String($select.val());
                    if (variationId && productData.variations) {
                        priceInfo = productData.variations[variationId];
                    }
                } else if (productData.simple_price) {
                    priceInfo = productData.simple_price;
                }

                if (priceInfo) {
                    if (priceInfo.formatted_price) {
                        $priceEl.html(priceInfo.formatted_price);
                    }
                    var regularPrice = parseFloat(priceInfo.regular_price);
                    var price = parseFloat(priceInfo.price);
                    if (!isNaN(regularPrice)) totalOld += regularPrice;
                    if (!isNaN(price)) totalNew += price;
                    itemCount++;
                }
            });

            if (itemCount > 0) {
                this.updateTotalPrice($form, totalOld, totalNew, itemCount, data);
            }
        },

        updateTotalPrice: function($form, totalOld, totalNew, itemCount, data) {
            var $purchaseSection = $form.find('.wd-fbt-purchase');
            var $priceEl = $purchaseSection.find('.price');
            var $descEl = $purchaseSection.find('.wd-fbt-desc');

            var formattedPrice = this.formatTotalPrice(totalOld, totalNew, data);
            $priceEl.html(formattedPrice);

            var textTemplate = itemCount === 1 ? this.itemText.singular : this.itemText.plural;
            var itemText = textTemplate.replace('%s', itemCount);
            $descEl.text(itemText);
        },

        formatTotalPrice: function(oldPrice, newPrice, data) {
            var symbol = this.decodeHtmlEntities(data.currency_symbol) || this.extractCurrencyFromPage();
            var decimals = data.decimals !== undefined ? parseInt(data.decimals, 10) : this.config.defaultDecimals;
            var decimalSep = data.decimal_sep || '.';
            var thousandSep = data.thousand_sep || ',';
            var currencyPos = data.currency_pos || 'left'; 

            var oldFormatted = this.formatNumber(oldPrice, decimals, decimalSep, thousandSep);
            var newFormatted = this.formatNumber(newPrice, decimals, decimalSep, thousandSep);

            var formatMoneyHtml = function(amt) {
                // HANDLE RIGHT-SIDE CURRENCY: e.g. "10 €"
                if (currencyPos === 'right' || currencyPos === 'right_space') {
                    return amt + '<span class="woocommerce-Price-currencySymbol">' + symbol + '</span>';
                }
                // HANDLE LEFT-SIDE CURRENCY: e.g. "$10"
                return '<span class="woocommerce-Price-currencySymbol">' + symbol + '</span>' + amt;
            };

            var priceDiff = oldPrice - newPrice;
            if (priceDiff > 0.01) {
                return '<del aria-hidden="true"><span class="woocommerce-Price-amount amount"><bdi>' + formatMoneyHtml(oldFormatted) + '</bdi></span></del> ' +
                       '<ins aria-hidden="true"><span class="woocommerce-Price-amount amount"><bdi>' + formatMoneyHtml(newFormatted) + '</bdi></span></ins>';
            }
            return '<span class="woocommerce-Price-amount amount"><bdi>' + formatMoneyHtml(newFormatted) + '</bdi></span>';
        },

        // ============================================
        // Per Can Functionality
        // ============================================

        initFbtPerCan: function() {
            var self = this;
            $('.wd-fbt-form').each(function() {
                var $form = $(this);
                var bundleId = $form.find('input[name="wd-fbt-bundle-id"]').val();
                if (!bundleId || !self.bundlesData[String(bundleId)]) return;
                $form.find('.wd-fbt-product select').each(function() {
                    self.updateFbtProductPerCan($(this), bundleId);
                });
            });
        },

        updateFbtProductPerCan: function($select, bundleId) {
            var self = this;
            var $product = $select.closest('.wd-fbt-product');
            var productId = String($product.data('id'));
            
            if (!bundleId) {
                var $form = $product.closest('.wd-fbt-form');
                bundleId = $form.find('input[name="wd-fbt-bundle-id"]').val();
            }
            
            var data = this.bundlesData[String(bundleId)];
            if (!data || !data.products || !data.products[productId]) return;
            
            var productData = data.products[productId];
            var variations = productData.variations || {};
            var currencySymbol = this.getCurrencySymbol(bundleId);
            var decimals = this.getDecimals(bundleId);
            var currencyPos = data.currency_pos || 'left';
            
            $select.find('option').each(function() {
                var $option = $(this);
                var variationId = String($option.val());
                if (!variationId) return;
                
                var originalText = $option.data('original-text');
                if (!originalText) {
                    originalText = self.extractOriginalText($option.text());
                    $option.data('original-text', originalText);
                }
                
                var variationData = variations[variationId];
                if (!variationData) return;
                
                var qty = self.extractQuantityFromText(originalText);
                if (qty <= 0) return;
                
                var price = parseFloat(variationData.price);
                if (isNaN(price) || price <= 0) return;
                
                var unitPrice = price / qty;
                var formatted = self.formatUnitPrice(unitPrice, decimals);
                var unitLabel = self.getUnitLabel(originalText);
                
                // HANDLE RIGHT-SIDE CURRENCY FOR DROPDOWN ITEMS
                var priceStr = (currencyPos === 'right' || currencyPos === 'right_space') 
                    ? (formatted + ' ' + currencySymbol) 
                    : (currencySymbol + formatted);

                $option.text(originalText + ' — ' + priceStr + ' ' + unitLabel);
            });
        },
        
        // ============================================
        // Main Product Dropdown
        // ============================================

        initMainProductPerCan: function() {
            var self = this;
            var $form = $('form.variations_form');
            if (!$form.length || $form.data('joy-percan-init')) return;
            $form.data('joy-percan-init', true);
            var variationsData = $form.data('product_variations') || [];
            if (!variationsData.length) return;
            var $select = $form.find('select[name="' + this.config.attrName + '"]');
            if (!$select.length) return;

            var firstVarPriceHtml = variationsData[0] && variationsData[0].price_html;
            var currencySymbol = this.extractCurrencySymbol(firstVarPriceHtml) || this.extractCurrencyFromPage();
            currencySymbol = this.decodeHtmlEntities(currencySymbol);

            // DETECT CURRENCY POSITION (AUTO-DETECT)
            // Checks if the HTML structure has the number BEFORE the currency symbol span
            var isSymbolRight = false;
            if (firstVarPriceHtml && firstVarPriceHtml.match(/\d[\.,\s]*<span[^>]*class="[^"]*currencySymbol/)) {
                isSymbolRight = true;
            }

            var originalLabels = {};
            var newLabels = {};
            
            $select.find('option').each(function() {
                if (this.value) {
                    originalLabels[this.value] = self.extractOriginalText($(this).text());
                }
            });

            variationsData.forEach(function(variation) {
                var attrs = variation.attributes || {};
                var val = attrs[self.config.attrName];
                if (!val || !originalLabels[val]) return;

                var baseLabel = originalLabels[val];
                var qty = self.extractQuantityFromText(baseLabel);
                if (qty <= 0) return;

                var totalPrice = parseFloat(variation.display_price);
                if (isNaN(totalPrice) || totalPrice <= 0) return;

                var unitPrice = totalPrice / qty;
                var formatted = self.formatUnitPrice(unitPrice, self.config.defaultDecimals);
                var unitLabel = self.getUnitLabel(baseLabel);
                
                // HANDLE RIGHT-SIDE CURRENCY FOR MAIN PRODUCT
                var priceStr = isSymbolRight ? (formatted + ' ' + currencySymbol) : (currencySymbol + formatted);
                
                newLabels[val] = baseLabel + ' — ' + priceStr + ' ' + unitLabel;
            });

            function applyLabels() {
                $select.find('option').each(function() {
                    var val = this.value;
                    if (val && newLabels[val]) $(this).text(newLabels[val]);
                });
            }
            applyLabels();
            $form.on('woocommerce_variation_has_changed.joyPerCan found_variation.joyPerCan', applyLabels);
        },

        // ============================================
        // Utility Functions
        // ============================================

        extractOriginalText: function(text) {
            if (!text) return '';
            var dashIndex = text.indexOf(' — ');
            if (dashIndex !== -1) return text.substring(0, dashIndex).trim();
            dashIndex = text.indexOf(' - ');
            if (dashIndex !== -1 && this.hasPerUnitLabel(text)) {
                return text.substring(0, dashIndex).trim();
            }
            text = text.replace(/\s*\([^\)]*\d+[^\)]*\)\s*$/, '');
            text = text.replace(/\s*-\s*[^\d]*\d+[\d\.,]*\s*$/, '');
            return text.trim();
        },

        hasPerUnitLabel: function(text) {
            if (!text) return false;
            var lowerText = text.toLowerCase();
            var prefixes = ['per ', 'pro ', 'par ', 'por '];
            for (var i = 0; i < prefixes.length; i++) {
                if (lowerText.indexOf(prefixes[i]) !== -1) return true;
            }
            if (lowerText.indexOf('each') !== -1) return true;
            var keywords = this.config.unitKeywords || {};
            for (var key in keywords) {
                var words = keywords[key];
                for (var j = 0; j < words.length; j++) {
                    if (lowerText.indexOf(words[j].toLowerCase()) !== -1) return true;
                }
            }
            return false;
        },

        getUnitLabel: function(text) {
            if (!text) return this.labels.each;
            var lowerText = text.toLowerCase();
            var keywords = this.config.unitKeywords || {};
            for (var key in keywords) {
                if (keywords.hasOwnProperty(key)) {
                    var words = keywords[key];
                    for (var i = 0; i < words.length; i++) {
                        if (lowerText.indexOf(words[i].toLowerCase()) !== -1) {
                            return this.labels[key];
                        }
                    }
                }
            }
            return this.labels.each;
        },

        // FIXED: Added .first() to prevent double symbols on Sale Price
        extractCurrencySymbol: function(priceHtml) {
            if (!priceHtml) return null;
            var div = document.createElement('div');
            div.innerHTML = priceHtml;
            
            // ✅ SAFETY FIX: Only take the first symbol found
            // This prevents "££" when both <del> (old price) and <ins> (sale price) exist
            var $symbol = $(div).find('.woocommerce-Price-currencySymbol').first();
            
            if ($symbol.length) return $symbol.text().trim();
            
            // Fallbacks if no span class found
            var txt = (div.textContent || div.innerText || '').trim();
            var m = txt.match(/^([^\d\s\-\.]+)/);
            if (m && m[1]) return m[1].trim();
            m = txt.match(/([^\d\s\-\.]+)$/);
            return m && m[1] ? m[1].trim() : null;
        },
        
        extractCurrencyFromPage: function() {
            var selectors = ['.wd-fbt-purchase .price .woocommerce-Price-currencySymbol', '.summary .price .woocommerce-Price-currencySymbol', '.woocommerce-Price-currencySymbol'];
            for (var i = 0; i < selectors.length; i++) {
                var $el = $(selectors[i]).first();
                if ($el.length) return $el.text().trim();
            }
            if (typeof JoyPerCan !== 'undefined' && JoyPerCan.currencySymbol) return this.decodeHtmlEntities(JoyPerCan.currencySymbol);
            return '$';
        },
        decodeHtmlEntities: function(text) {
            if (!text) return '';
            var t = document.createElement('textarea');
            t.innerHTML = text;
            return t.value;
        },
        getDecimals: function(bundleId) {
            var data = this.bundlesData[String(bundleId)];
            return (data && data.decimals !== undefined) ? parseInt(data.decimals, 10) : this.config.defaultDecimals;
        },
        getCurrencySymbol: function(bundleId) {
            var data = this.bundlesData[String(bundleId)];
            var symbol = (data && data.currency_symbol) ? data.currency_symbol : this.extractCurrencyFromPage();
            return this.decodeHtmlEntities(symbol);
        },
        extractQuantityFromText: function(text) {
            if (!text) return 0;
            var match = text.match(/^(\d+)/);
            if (match) return parseInt(match[1], 10);
            match = text.match(/(\d+)/);
            return match ? parseInt(match[1], 10) : 0;
        },
        formatUnitPrice: function(num, decimals) {
            if (decimals === undefined) decimals = this.config.defaultDecimals;
            return num.toFixed(decimals);
        },
        formatNumber: function(number, decimals, decimalSep, thousandSep) {
            if (isNaN(number)) number = 0;
            var formatted = number.toFixed(decimals);
            var parts = formatted.split('.');
            parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, thousandSep);
            if (parts.length > 1) return parts[0] + decimalSep + parts[1];
            return parts[0];
        }
    };

    $(document).ready(function() {
        setTimeout(function() { JoyFbtLocalPrice.init(); }, 400);
    });
    window.JoyFbtLocalPrice = JoyFbtLocalPrice;

})(jQuery);