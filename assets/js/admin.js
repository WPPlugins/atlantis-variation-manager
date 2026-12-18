/* global jQuery, wp, atlantisVM */
jQuery(function($) {
    'use strict';

    if (typeof atlantisVM === 'undefined') {
        return;
    }

    const productId = atlantisVM.productId;
    const ajaxUrl = atlantisVM.ajaxUrl;
    const nonce = atlantisVM.nonce;
    const t = atlantisVM.i18n || {};

    // Without extensions the tools are stacked in one compact panel. An
    // extension with several tools (such as Pro) switches on tabs through
    // the atlantis_vm_script_data filter, so the layout is decided before
    // the panel is drawn and never flashes from one to the other.
    const useTabs = !!atlantisVM.tabs;

    let mediaFrame = null;

    // Kept outside the panel so it survives WooCommerce reloading the
    // variations (for example after clicking Save changes).
    const state = {
        filters: {},
        image: null, // { id, url, filename }
        pendingStatus: null, // { message, type } shown after the next rebuild
        activeTab: (function() {
            try {
                return window.localStorage.getItem('atlantisVmActiveTab') || 'pricing';
            } catch (e) {
                return 'pricing';
            }
        }())
    };

    /**
     * Minimal sprintf for translated strings: supports %s and %1$s style.
     */
    function format(template) {
        const args = Array.prototype.slice.call(arguments, 1);
        let index = 0;
        return String(template || '').replace(/%(?:(\d+)\$)?s/g, function(_, position) {
            const value = position ? args[parseInt(position, 10) - 1] : args[index++];
            return value === undefined ? '' : String(value);
        });
    }

    /**
     * Encode the filters for sending. "<" and "%" are written as JSON
     * unicode escapes so that WordPress's sanitize_text_field(), which the
     * server applies to the whole string, leaves every value intact; the
     * server's json_decode() turns them back into the real characters.
     */
    function encodeFilters(filters) {
        return JSON.stringify(filters || {})
            .replace(/</g, '\\u003c')
            .replace(/%/g, '\\u0025');
    }

    function escapeHtml(value) {
        return $('<div>').text(String(value === undefined || value === null ? '' : value)).html();
    }

    /**
     * Total number of variations of the product, including those on other
     * pages of the WooCommerce editor.
     */
    function totalVariations() {
        const total = parseInt($('.woocommerce_variations').attr('data-total'), 10);
        return total > 0 ? total : variationRows().length;
    }

    /**
     * Explain a failed request that did not return a plugin message.
     */
    function describeFailure(xhr) {
        const body = $.trim(String((xhr && xhr.responseText) || ''));
        const status = xhr ? xhr.status : 0;

        if (body === '-1') return t.errorNonce;
        if (body === '0') return t.errorUnknownAction;
        if (status === 0) return t.errorConnection;
        if (status === 403) return t.errorBlocked;
        if (status >= 500) return t.errorServer;
        return status ? format(t.errorStatus, status) : t.imageFailedRetry;
    }

    function variationRows() {
        return $('.woocommerce_variations .woocommerce_variation');
    }

    function attributeSelects(row) {
        return $(row).find('select[name*="attribute_"], select[data-attribute_name]');
    }

    function attributeKey(select) {
        const name = $(select).attr('name') || '';
        const dataName = $(select).attr('data-attribute_name') || '';
        let match = name.match(/attribute_([^\[\]]+)/);
        let key = match ? match[1] : '';

        if (!key && dataName) {
            match = dataName.match(/attribute_([^\[\]]+)/);
            key = match ? match[1] : dataName;
        }

        return String(key).replace(/^attribute_/, '').replace(/\[\d+\]/g, '').trim();
    }

    function setStatus(message, type) {
        const $status = $('#avf-status');
        if (!$status.length) {
            return;
        }
        const statusType = ['info', 'success', 'warning', 'error'].includes(type) ? type : 'info';
        $status
            .removeClass('avf-status--info avf-status--success avf-status--warning avf-status--error')
            .addClass('avf-status--' + statusType)
            .text(message)
            .attr('role', statusType === 'error' ? 'alert' : 'status');
    }

    function renderSelectedImage() {
        const image = state.image;

        if (image && image.id) {
            if (image.url) {
                $('#avf-image-preview').attr('src', image.url).show();
                $('#avm-image-placeholder').hide();
            }
            $('#avm-image-copy').html(
                '<strong>' + escapeHtml(image.filename || t.imageSelectedLabel) + '</strong>' +
                '<span>' + escapeHtml(t.readyToApply) + '</span>'
            );
        } else {
            $('#avf-image-preview').attr('src', '').hide();
            $('#avm-image-placeholder').show();
            $('#avm-image-copy').html(
                '<strong>' + escapeHtml(t.noImageSelected) + '</strong>' +
                '<span>' + escapeHtml(t.chooseFromLibrary) + '</span>'
            );
        }

        $('#avf-apply-image').prop('disabled', !(image && image.id));
    }

    function buildTools() {
        const rows = variationRows();
        if (!rows.length) return;

        $('#atlantis-variation-tools').remove();

        const attributes = {};

        // Start from the full list supplied by the server, so values that
        // only appear on other pages of variations are still offered.
        (atlantisVM.attributes || []).forEach(function(attribute) {
            if (!attribute || !attribute.key) return;
            attributes[attribute.key] = { label: attribute.label || attribute.key, options: {} };
            (attribute.options || []).forEach(function(option) {
                if (option && option[0] !== '') attributes[attribute.key].options[option[0]] = option[1];
            });
        });

        // Add anything on screen the server list does not know about yet
        // (for example attributes added since the page was loaded).
        rows.each(function() {
            const row = this;

            attributeSelects(row).each(function() {
                const key = attributeKey(this);
                if (!key) return;

                if (!attributes[key]) {
                    let label = key.replace(/^pa_/, '').replace(/[_-]/g, ' ');
                    label = label.charAt(0).toUpperCase() + label.slice(1);
                    attributes[key] = { label: label, options: {} };
                }

                $(this).find('option').each(function() {
                    const value = $(this).val();
                    const label = $(this).text().trim();
                    if (value !== '' && !(value in attributes[key].options)) attributes[key].options[value] = label;
                });
            });
        });

        if (!Object.keys(attributes).length) return;

        let html = '<div id="atlantis-variation-tools">';
        html += '<section class="avm-section" aria-labelledby="avm-filter-heading">';
        html += '<h4 class="avm-section-title" id="avm-filter-heading">' + escapeHtml(t.filtersHeading) + '</h4>';
        html += '<p class="avm-section-description">' + escapeHtml(t.filtersDescription) + '</p>';
        html += '<div class="avf-controls" id="avf-filters">';

        let fieldIndex = 0;
        $.each(attributes, function(key, attribute) {
            const fieldId = 'avf-filter-' + fieldIndex++;
            html += '<div class="avf-filter-field"><label for="' + fieldId + '">' + escapeHtml(attribute.label) + '</label>';
            html += '<select class="avf-filter" id="' + fieldId + '" data-attribute="' + escapeHtml(key) + '">';
            html += '<option value="">' + escapeHtml(format(t.allValues, attribute.label)) + '</option>';

            $.each(attribute.options, function(value, label) {
                html += '<option value="' + escapeHtml(value) + '">' + escapeHtml(label) + '</option>';
            });

            html += '</select></div>';
        });

        html += '</div>';
        html += '<div class="avm-reset-row">';
        html += '<button type="button" class="button-link" id="avf-reset">' + escapeHtml(t.showAll) + '</button>';
        html += '</div></section>';

        // Extensions (such as Pro's Undo bar) can add content here.
        html += '<div id="avm-extension-top"></div>';

        // Tools: one per tab with extensions, otherwise stacked.
        if (useTabs) {
            html += '<div class="avm-tabs" role="tablist" aria-label="' + escapeHtml(t.toolsLabel) + '"></div>';
            html += '<div class="avm-tabpanels"></div>';
        } else {
            html += '<div class="avm-stack"></div>';
        }
        html += '<p class="avf-status avf-status--info" id="avf-status" role="status" aria-live="polite">' + escapeHtml(t.showingAllInitial) + '</p>';
        if (atlantisVM.proNotice) {
            html += '<p class="avm-pro-note" id="avm-pro-note">' + escapeHtml(t.proNoticeText) + ' ' +
                '<a href="' + escapeHtml(atlantisVM.proUrl) + '" target="_blank" rel="noopener noreferrer">' + escapeHtml(t.proNoticeLink) + '</a>' +
                '<button type="button" class="avm-pro-note__dismiss" aria-label="' + escapeHtml(t.dismiss) + '">' +
                '<span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button></p>';
        }
        html += '</div>';

        $('.woocommerce_variations').before(html);

        // Field and button side by side, to keep the panel short.
        let pricing = '<div class="avm-inline">';
        pricing += '<div class="avm-field"><label for="avf-new-price">' + escapeHtml(t.newRegularPrice) + '</label>';
        pricing += '<input type="number" id="avf-new-price" min="0" step="0.01" placeholder="' + escapeHtml(t.enterPrice) + '"></div>';
        pricing += '<button type="button" class="button avm-action" id="avf-update-price">' + escapeHtml(t.updatePrices) + '</button>';
        pricing += '</div>';
        addTab('pricing', t.pricingHeading, pricing);

        let images = '<div class="avm-image-selection" id="avm-image-selection" role="button" tabindex="0" aria-label="' + escapeHtml(t.chooseOrChange) + '">';
        images += '<div class="avm-image-placeholder" id="avm-image-placeholder" aria-hidden="true"><span class="dashicons dashicons-format-image"></span></div>';
        images += '<img class="avf-image-preview" id="avf-image-preview" src="" alt="" style="display:none">';
        images += '<div class="avm-image-copy" id="avm-image-copy"></div>';
        images += '</div>';
        images += '<div class="avm-actions avm-actions--stack">';
        images += '<button type="button" class="button avm-action" id="avf-choose-image">' + escapeHtml(t.chooseImageButton) + '</button>';
        images += '<button type="button" class="button avm-action" id="avf-apply-image" disabled>' + escapeHtml(t.applyImageButton) + '</button>';
        images += '</div>';
        images += '<p class="avf-note">' + escapeHtml(t.imageNote) + '</p>';
        addTab('images', t.imagesHeading, images);

        // Restore the user's filter choices where the option still exists.
        const restored = {};
        $('.avf-filter').each(function() {
            const key = String($(this).data('attribute'));
            const value = state.filters[key];
            if (value !== undefined && $(this).find('option').filter(function() {
                return $(this).val() === value;
            }).length) {
                $(this).val(value);
                restored[key] = value;
            }
        });
        state.filters = restored;

        renderSelectedImage();
        applyFilters();

        if (state.pendingStatus) {
            setStatus(state.pendingStatus.message, state.pendingStatus.type);
            state.pendingStatus = null;
        }

        /**
         * Extensions add their own tabs here with api.addTab(), and other
         * content to #avm-extension-top. The handler receives the public
         * API (window.AtlantisVM).
         */
        $(document).trigger('atlantis_vm_built', [api]);

        activateTab(state.activeTab, false);
    }

    /* ---------------------------------------------------------------------
     * Tabs
     * ------------------------------------------------------------------ */

    /**
     * Add a tool to the panel: a tab when tabs are on, otherwise a section
     * with a heading in the stacked layout.
     *
     * @param {string} id      Short unique ID, e.g. "pricing".
     * @param {string} label   Tab label or section heading.
     * @param {string} html    Content (already escaped).
     * @param {Object} options Optional: { badge: 'Pro', className: '' }.
     * @return {jQuery} The tab panel or section.
     */
    function addTab(id, label, html, options) {
        const opts = options || {};

        if (!useTabs) {
            const $heading = $('<h4>', { 'class': 'avm-section-title', id: 'avm-heading-' + id }).text(label);
            if (opts.badge) {
                $heading.append(' ', $('<span>', { 'class': 'avm-tab-badge' }).text(opts.badge));
            }
            const $section = $('<section>', {
                'class': 'avm-section avm-tool' + (opts.className ? ' ' + opts.className : ''),
                id: 'avm-panel-' + id,
                'aria-labelledby': 'avm-heading-' + id
            }).append($heading).append(html);

            $('#atlantis-variation-tools .avm-stack').append($section);
            return $section;
        }

        const tabId = 'avm-tab-' + id;
        const panelId = 'avm-panel-' + id;

        const $tab = $('<button>', {
            type: 'button',
            'class': 'avm-tab' + (opts.className ? ' ' + opts.className : ''),
            id: tabId,
            role: 'tab',
            'aria-selected': 'false',
            'aria-controls': panelId,
            tabindex: '-1',
            'data-tab': id
        }).text(label);

        if (opts.badge) {
            $tab.append(' ', $('<span>', { 'class': 'avm-tab-badge' }).text(opts.badge));
        }

        const $panel = $('<div>', {
            'class': 'avm-tabpanel',
            id: panelId,
            role: 'tabpanel',
            'aria-labelledby': tabId,
            tabindex: '0',
            hidden: true
        }).html(html);

        $('#atlantis-variation-tools .avm-tabs').append($tab);
        $('#atlantis-variation-tools .avm-tabpanels').append($panel);

        return $panel;
    }

    function activateTab(id, focus) {
        const $tabs = $('#atlantis-variation-tools .avm-tab');
        if (!$tabs.length) return;

        let $tab = $tabs.filter('[data-tab="' + id + '"]');
        if (!$tab.length) {
            $tab = $tabs.first();
        }

        $tabs.attr({ 'aria-selected': 'false', tabindex: '-1' }).removeClass('is-active');
        $('#atlantis-variation-tools .avm-tabpanel').prop('hidden', true);

        $tab.attr({ 'aria-selected': 'true', tabindex: '0' }).addClass('is-active');
        $('#' + $tab.attr('aria-controls')).prop('hidden', false);

        state.activeTab = String($tab.data('tab'));
        try {
            window.localStorage.setItem('atlantisVmActiveTab', state.activeTab);
        } catch (e) {
            // Storage can be unavailable; the tab is still remembered for this page.
        }

        if (focus) {
            $tab.trigger('focus');
        }
    }

    $(document).on('click', '#atlantis-variation-tools .avm-tab', function() {
        activateTab(String($(this).data('tab')), false);
    });

    // Arrow keys, Home and End move between tabs.
    $(document).on('keydown', '#atlantis-variation-tools .avm-tab', function(e) {
        const $tabs = $('#atlantis-variation-tools .avm-tab');
        const index = $tabs.index(this);
        let next = null;

        if (e.key === 'ArrowRight') next = (index + 1) % $tabs.length;
        if (e.key === 'ArrowLeft') next = (index - 1 + $tabs.length) % $tabs.length;
        if (e.key === 'Home') next = 0;
        if (e.key === 'End') next = $tabs.length - 1;

        if (next !== null) {
            e.preventDefault();
            activateTab(String($tabs.eq(next).data('tab')), true);
        }
    });

    function currentFilters() {
        const filters = {};
        $('.avf-filter').each(function() {
            const value = String($(this).val() || '');
            if (value !== '') filters[String($(this).data('attribute'))] = value;
        });
        return filters;
    }

    function applyFilters() {
        const filters = currentFilters();
        state.filters = filters;
        let visible = 0;
        let total = 0;

        variationRows().each(function() {
            total++;
            let matches = true;
            const row = this;

            $.each(filters, function(filterKey, filterValue) {
                let found = false;

                attributeSelects(row).each(function() {
                    if (attributeKey(this) === filterKey) {
                        found = true;
                        if ($(this).val() !== filterValue) matches = false;
                    }
                });

                if (!found) matches = false;
            });

            if (matches) {
                $(this).removeClass('avf-hidden-variation').show();
                visible++;
            } else {
                $(this).addClass('avf-hidden-variation').hide();
            }
        });

        const productTotal = totalVariations();
        if (productTotal > total) {
            setStatus(format(t.showingCountPaged, visible, total, productTotal), 'info');
        } else {
            setStatus(format(t.showingCount, visible, total), 'info');
        }
    }

    $(document).on('change', '.avf-filter', applyFilters);

    $(document).on('click', '.avm-pro-note__dismiss', function() {
        atlantisVM.proNotice = false;
        $('#avm-pro-note').remove();
        $.post(ajaxUrl, { action: 'atlantis_vm_dismiss_pro_notice', nonce: atlantisVM.proNonce });
    });

    $(document).on('click', '#avf-reset', function() {
        $('.avf-filter').val('');
        $('#avf-new-price').val('');
        state.filters = {};
        applyFilters();
    });

    $(document).on('click', '#avf-update-price', function() {
        const price = $('#avf-new-price').val();

        if (price === '' || !isFinite(Number(price)) || Number(price) < 0) {
            window.alert(t.invalidPrice);
            return;
        }

        const matchingRows = variationRows().filter(function() {
            return !$(this).hasClass('avf-hidden-variation');
        });

        if (!matchingRows.length) {
            window.alert(t.noMatching);
            return;
        }

        // Warn about sale prices that would no longer be lower than the
        // new regular price.
        let saleConflicts = 0;
        matchingRows.each(function() {
            const sale = $(this).find('input[name^="variable_sale_price"]').val();
            if (sale !== undefined && sale !== '' && isFinite(Number(sale)) && Number(sale) >= Number(price)) {
                saleConflicts++;
            }
        });

        let question = format(t.confirmPrice, matchingRows.length, price);
        if (totalVariations() > variationRows().length) {
            question += '\n\n' + format(t.pricePageOnly, totalVariations());
        }
        if (saleConflicts) {
            question += '\n\n' + format(t.salePriceWarning, saleConflicts);
        }

        if (!window.confirm(question)) {
            return;
        }

        let updated = 0;

        matchingRows.each(function() {
            const field = $(this).find('input[name^="variable_regular_price"]');
            if (field.length) {
                field.val(price).trigger('input').trigger('change');
                updated++;
            }
        });

        if (updated) {
            let message = format(t.pricesChanged, updated);
            if (saleConflicts) {
                message += ' ' + format(t.salePriceWarning, saleConflicts);
            }
            setStatus(message, saleConflicts ? 'warning' : 'success');
        } else {
            window.alert(t.priceFieldsMissing);
        }
    });

    // The image preview/placeholder is also a direct entry point to the Media Library.
    $(document).on('click', '#avm-image-selection', function(e) {
        e.preventDefault();
        $('#avf-choose-image').trigger('click');
    });

    $(document).on('keydown', '#avm-image-selection', function(e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            $('#avf-choose-image').trigger('click');
        }
    });

    $(document).on('click', '#avf-choose-image', function(e) {
        e.preventDefault();

        if (mediaFrame) {
            mediaFrame.open();
            return;
        }

        mediaFrame = wp.media({
            title: t.mediaTitle,
            button: { text: t.mediaButton },
            library: { type: 'image' },
            multiple: false
        });

        mediaFrame.on('select', function() {
            const attachment = mediaFrame.state().get('selection').first().toJSON();
            const id = parseInt(attachment.id, 10) || 0;

            state.image = id ? {
                id: id,
                url: attachment.sizes && attachment.sizes.medium ? attachment.sizes.medium.url : (attachment.url || ''),
                filename: attachment.filename || ''
            } : null;

            renderSelectedImage();
            setStatus(t.imageSelected, 'info');
        });

        mediaFrame.open();
    });

    /**
     * Update WooCommerce's standard variation image field (the hidden
     * upload_image_id input and its preview). Without this, clicking
     * Save changes in the Variations panel would send the old image ID
     * back to the server and undo the change.
     */
    function updateCoreImageField($row, primary) {
        const $input = $row.find('input.upload_image_id').first();
        if (!$input.length || !primary) return;

        // The server has already saved the image, so the field is updated
        // without marking the variation as having unsaved changes. If the
        // variation is saved later for another reason, the correct ID is sent.
        $input.val(String(primary.id));

        const $button = $input.closest('.upload_image_button');
        if ($button.length) {
            $button.addClass('remove');
            $button.find('img').first().attr('src', primary.thumb || primary.full);
        }
    }

    /**
     * Update the variation gallery field, where present.
     */
    function updateGalleryField($row, images) {
        const $field = $row.find('.wc-variation-gallery-field').first();
        if (!$field.length) return;

        const ids = images.map(function(image) { return String(image.id); });

        $field.find('.wc-variation-gallery-image-ids').val(ids.join(','));
        $field.toggleClass('is-empty', images.length === 0);
        $field.find('.wc-variation-gallery-field__count').text(
            images.length === 1 ? t.oneImage : format(t.manyImages, images.length)
        );

        const $hero = $field.find('.wc-variation-gallery-field__hero').empty().attr('data-active-index', 0);
        const $thumbs = $field.find('.wc-variation-gallery-field__thumbs').empty();

        if (images.length) {
            const first = images[0];
            $('<img>', {
                'class': 'wc-variation-gallery-field__hero-img',
                'src': first.full || first.thumb,
                'data-id': first.id,
                'alt': first.alt || '',
                'decoding': 'async',
                'loading': 'lazy'
            }).appendTo($hero);

            $('<span>', {
                'class': 'wc-variation-gallery-field__badge',
                'data-primary-badge': '',
                'aria-hidden': 'true'
            }).append(
                $('<span>', { 'class': 'dashicons dashicons-star-filled' }),
                document.createTextNode(' ' + t.primary)
            ).appendTo($hero);

            $('<button>', {
                'type': 'button',
                'class': 'button wc-variation-gallery-replace',
                'text': t.replace
            }).appendTo($hero);

            $.each(images, function(index, image) {
                const $li = $('<li>', {
                    'class': 'wc-variation-gallery-thumb' + (index === 0 ? ' is-active' : ''),
                    'data-attachment_id': image.id
                });
                const $thumbButton = $('<button>', {
                    'type': 'button',
                    'class': 'wc-variation-gallery-thumb__button',
                    'aria-label': format(t.showGalleryImage, image.id)
                });
                $('<img>', {
                    'src': image.thumb || image.full,
                    'alt': image.alt || '',
                    'class': 'attachment-thumbnail size-thumbnail'
                }).appendTo($thumbButton);
                $thumbButton.appendTo($li);
                $('<button>', {
                    'type': 'button',
                    'class': 'wc-variation-gallery-thumb__remove',
                    'aria-label': t.removeImage
                }).append($('<span>', {
                    'class': 'dashicons dashicons-no-alt',
                    'aria-hidden': 'true'
                })).appendTo($li);
                $li.appendTo($thumbs);
            });

            $field.find('.wc-variation-gallery-field__hint').prop('hidden', false);
        } else {
            $('<button>', {
                'type': 'button',
                'class': 'wc-variation-gallery-field__empty-cta wc-variation-gallery-manage'
            }).append(
                $('<span>', { 'class': 'dashicons dashicons-plus-alt2', 'aria-hidden': 'true' }),
                document.createTextNode(' ' + t.addVariationImages)
            ).appendTo($hero);
            $field.find('.wc-variation-gallery-field__hint').prop('hidden', true);
        }
    }

    // Keep the variation editor in sync for every variation the server
    // confirms was saved, including partial-success responses.
    function renderUpdatedVariations(variations) {
        $.each(variations || [], function(_, item) {
            const $row = variationRows().filter(function() {
                return parseInt($(this).find('input.variable_post_id').val(), 10) === parseInt(item.id, 10);
            }).first();

            if (!$row.length) return;

            const images = item.images || [];
            updateCoreImageField($row, images[0]);
            updateGalleryField($row, images);
        });
    }

    $(document).on('click', '#avf-apply-image', function() {
        if (!state.image || !state.image.id) {
            window.alert(t.chooseImageFirst);
            return;
        }

        const filters = {};
        const descriptions = [];

        $('.avf-filter').each(function() {
            const value = String($(this).val() || '');
            if (value !== '') {
                const key = String($(this).data('attribute') || '');
                filters[key] = value;
                descriptions.push($(this).closest('.avf-filter-field').find('label').first().text() + ' = ' +
                    $(this).find('option:selected').text());
            }
        });

        const applyToAll = Object.keys(filters).length === 0;
        const targetDescription = applyToAll
            ? t.allVariations
            : format(t.matchingVariations, descriptions.join(t.and));

        if (!window.confirm(format(t.confirmImage, targetDescription))) {
            return;
        }

        const $button = $(this);
        $button.prop('disabled', true).text(t.applyingImage);
        setStatus(t.updatingImages, 'info');

        $.post(ajaxUrl, {
            action: 'atlantis_vm_apply_image',
            nonce: nonce,
            product_id: String(productId),
            image_id: String(state.image.id),
            filters: encodeFilters(filters),
            apply_to_all: applyToAll ? '1' : '0'
        })
        .done(function(response) {
            if (response && response.success) {
                renderUpdatedVariations(response.data.variations || []);
                setStatus(response.data.message + ' ' + t.galleriesUpdated, 'success');
                $(document).trigger('atlantis_vm_image_applied', [response.data]);
            } else {
                const message = response && response.data && response.data.message ? response.data.message : t.imageFailed;
                setStatus(message, 'error');
            }
        })
        .fail(function(xhr) {
            const data = xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data : null;
            let message = data && data.message ? data.message : describeFailure(xhr);

            // A partial failure can still include variations that were
            // saved and verified successfully. Refresh those rows so the
            // screen reflects the actual database state.
            if (data && Array.isArray(data.variations) && data.variations.length) {
                renderUpdatedVariations(data.variations);
                message += ' ' + t.partialUpdated;
                $(document).trigger('atlantis_vm_image_applied', [data]);
            }

            setStatus(message, data && data.failed && data.failed.length && data.updated > 0 ? 'warning' : 'error');
        })
        .always(function() {
            // The panel may have been rebuilt while the request was running.
            $('#avf-apply-image')
                .prop('disabled', !(state.image && state.image.id))
                .text(t.applyImageButton);
        });
    });

    function matchingRows() {
        return variationRows().filter(function() {
            return !$(this).hasClass('avf-hidden-variation');
        });
    }

    /**
     * Human-readable list of the active filters, e.g. ["Colour = Black"].
     */
    function filterDescriptions() {
        const descriptions = [];
        $('.avf-filter').each(function() {
            if (String($(this).val() || '') !== '') {
                descriptions.push($(this).closest('.avf-filter-field').find('label').first().text() + ' = ' +
                    $(this).find('option:selected').text());
            }
        });
        return descriptions;
    }

    /**
     * Description of the variations the current filters target, for
     * confirmation messages.
     */
    function targetDescription() {
        const descriptions = filterDescriptions();
        return descriptions.length
            ? format(t.matchingVariations, descriptions.join(t.and))
            : t.allVariations;
    }

    function hasUnsavedChanges() {
        return $('.woocommerce_variations .variation-needs-update').length > 0;
    }

    /**
     * Fetch the current page of variation rows from the server and swap
     * them in, without reloading the page. This makes the same request
     * WooCommerce makes when the Variations tab is opened, then fires
     * WooCommerce's own "variations loaded" event so its scripts set the
     * new rows up as usual. The panel is rebuilt afterwards with the filters
     * and image kept, and the optional status message is shown.
     */
    function reloadVariations(message, type) {
        const pending = message ? { message: message, type: type || 'success' } : null;
        const config = window.woocommerce_admin_meta_boxes_variations;
        const $wrapper = $('#variable_product_options .woocommerce_variations').first();

        state.pendingStatus = pending;

        if (!config || !config.load_variations_nonce || !$wrapper.length) {
            // Very old or unusual setups: fall back to WooCommerce's own reload.
            $('#woocommerce-product-data').trigger('reload');
            return;
        }

        const page = parseInt($wrapper.attr('data-page'), 10) || 1;
        const data = {
            action: 'woocommerce_load_variations',
            security: config.load_variations_nonce,
            product_id: config.post_id || productId,
            attributes: $wrapper.data('attributes'),
            page: page
        };
        if (config.variations_per_page) {
            data.per_page = config.variations_per_page;
        }

        $('#variable_product_options').addClass('avm-loading');

        $.post(config.ajax_url || ajaxUrl, data)
            .done(function(html) {
                $wrapper.empty().append(html).attr('data-page', page);
                $('#woocommerce-product-data').trigger('woocommerce_variations_loaded');
            })
            .fail(function() {
                state.pendingStatus = null;
                setStatus((pending ? pending.message + ' ' : '') + t.reloadFailed, 'warning');
            })
            .always(function() {
                $('#variable_product_options').removeClass('avm-loading');
            });
    }

    /**
     * Public API for extensions such as Atlantis Variation Manager Pro.
     */
    const api = {
        version: '1.2.3',
        totalVariations: totalVariations,
        productId: productId,
        ajaxUrl: ajaxUrl,
        i18n: t,
        state: state,
        format: format,
        escapeHtml: escapeHtml,
        setStatus: setStatus,
        variationRows: variationRows,
        matchingRows: matchingRows,
        currentFilters: currentFilters,
        encodeFilters: encodeFilters,
        filterDescriptions: filterDescriptions,
        targetDescription: targetDescription,
        hasUnsavedChanges: hasUnsavedChanges,
        reloadVariations: reloadVariations,
        renderUpdatedVariations: renderUpdatedVariations,
        addTab: addTab,
        activateTab: activateTab
    };
    window.AtlantisVM = api;

    // WooCommerce loads variation rows by AJAX after the page renders. Watch
    // for the first load only, then rely on WooCommerce's own event.
    const container = document.getElementById('variable_product_options') || document.body;
    const observer = new MutationObserver(function() {
        if (variationRows().length && !$('#atlantis-variation-tools').length) {
            buildTools();
        }
        if ($('#atlantis-variation-tools').length) {
            observer.disconnect();
        }
    });

    if (variationRows().length) {
        buildTools();
    } else {
        observer.observe(container, { childList: true, subtree: true });
    }

    $(document.body).on('woocommerce_variations_loaded', function() {
        observer.disconnect();
        buildTools();
    });
});
