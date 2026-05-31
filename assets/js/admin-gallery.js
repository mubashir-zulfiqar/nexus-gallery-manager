/* jshint esversion: 6 */
(function ($) {
    'use strict';

    var nonce    = NGM.nonce;
    var ajaxUrl  = NGM.ajax_url;
    var strings  = NGM.strings;
    var cats     = NGM.categories;
    var activeId = null;

    // ── Add Media (Bulk Photos & Self-Hosted Videos) ───────────────────────────
    var mediaFrame;
    $('#ngm-btn-add-photos').on('click', function () {
        if (mediaFrame) { mediaFrame.open(); return; }
        mediaFrame = wp.media({
            title:    strings.select_media,
            button:   { text: strings.use_media },
            multiple: true,
            library:  { type: ['image', 'video'] },
        });
        mediaFrame.on('select', function () {
            var attachments = mediaFrame.state().get('selection').toJSON();
            var ids = attachments.map(function (a) { return a.id; });
            if (!ids.length) return;

            var btn = $('#ngm-btn-add-photos').prop('disabled', true).text(strings.adding);
            $.post(ajaxUrl, {
                action:   'ngm_bulk_add_media',
                nonce:    nonce,
                ids:      ids,
                category: 0,
            }, function (res) {
                btn.prop('disabled', false).html('<span class="dashicons dashicons-format-gallery"></span> ' + strings.add_media);
                if (res.success) {
                    res.data.items.forEach(function (item) { prependGridItem(item); });
                }
            });
        });
        mediaFrame.open();
    });

    // ── Add Video form toggle ────────────────────────────────────────────────────
    $('#ngm-btn-add-video').on('click', function () {
        var $form = $('#ngm-video-form');
        $form.slideToggle(200);
    });
    $('#ngm-vf-cancel').on('click', function () { 
        $('#ngm-video-form').slideUp(200); 
        $('#ngm-vf-new-cat').hide(); 
        $('#ngm-vf-new-cat-name').val('');
    });

    // Toggle new category field
    $('#ngm-vf-category').on('change', function () {
        if ($(this).val() === 'new') {
            $('#ngm-vf-new-cat').show();
        } else {
            $('#ngm-vf-new-cat').hide().find('input').val('');
        }
    });

    // Toggle media browse button for self-hosted
    $('#ngm-vf-provider').on('change', function () {
        $('#ngm-vf-media-btn').toggle(this.value === 'self_hosted');
    });

    // Self-hosted video: WP Media Library
    var videoFrame;
    $('#ngm-vf-media-btn').on('click', function () {
        if (videoFrame) { videoFrame.open(); return; }
        videoFrame = wp.media({
            title:   strings.select_video,
            button:  { text: strings.use_video },
            multiple: false,
            library: { type: 'video' },
        });
        videoFrame.on('select', function () {
            var att = videoFrame.state().get('selection').first().toJSON();
            $('#ngm-vf-url').val(att.url);
        });
        videoFrame.open();
    });

    // Auto-detect provider from URL paste
    $('#ngm-vf-url').on('input', function() {
        var v = $(this).val();
        if (/vimeo\.com/i.test(v)) $('#ngm-vf-provider').val('vimeo');
        else if (/youtube\.com|youtu\.be/i.test(v)) $('#ngm-vf-provider').val('youtube');
        else if (/dailymotion\.com|dai\.ly/i.test(v)) $('#ngm-vf-provider').val('dailymotion');
        else if (/videopress\.com/i.test(v)) $('#ngm-vf-provider').val('videopress');
    });

    // Submit Add Video
    $('#ngm-vf-submit').on('click', function () {
        var url = $('#ngm-vf-url').val().trim();
        var provider = $('#ngm-vf-provider').val();
        
        if (!url) { alert('Please enter a video URL.'); return; }

        var isValid = false;
        if (provider === 'youtube' && /youtube\.com|youtu\.be/i.test(url)) isValid = true;
        else if (provider === 'vimeo' && /vimeo\.com/i.test(url)) isValid = true;
        else if (provider === 'dailymotion' && /dailymotion\.com|dai\.ly/i.test(url)) isValid = true;
        else if (provider === 'videopress' && /videopress\.com/i.test(url)) isValid = true;
        else if (provider === 'self_hosted') isValid = true;

        if (!isValid) {
            alert('The URL provided does not seem to match the selected provider. Please check either the URL or the Provider selection.');
            return;
        }

        var btn = $(this).prop('disabled', true).text(strings.adding);
        $.post(ajaxUrl, {
            action:   'ngm_add_video',
            nonce:    nonce,
            provider:     $('#ngm-vf-provider').val(),
            url:          url,
            category:     $('#ngm-vf-category').val(),
            new_cat_name: $('#ngm-vf-new-cat-name').val()
        }, function (res) {
            btn.prop('disabled', false).text('Add Video');
            if (res.success) {
                prependGridItem(res.data);
                $('#ngm-video-form').slideUp(200);
                $('#ngm-vf-url').val('');
                $('#ngm-vf-category').val('0'); // 0 handles the All fallback correctly in UI usually
                $('#ngm-vf-new-cat-name').val('').hide();
            } else {
                alert(res.data || 'Error adding video.');
            }
        }).fail(function() {
            btn.prop('disabled', false).text('Add Video');
            alert('Server error occurred.');
        });
    });

    // ── Grid Item Selection & Bulk Mode ───────────────────────────────────────
    var isBulkMode  = false;
    
    // Toggle Bulk Mode
    $('#ngm-btn-bulk-mode').on('click', function() {
        isBulkMode = !isBulkMode;
        if (isBulkMode) {
            $(this).addClass('button-primary').text('Cancel Bulk Select');
            $('#ngm-btn-bulk-delete').show().text('Delete Selected (0)');
            $('#ngm-btn-bulk-assign-cat').show();
            
            // clear active detail view
            $('.ngm-grid-item').removeClass('ngm-selected');
            $('#ngm-detail-panel').hide();
            $('#ngm-manager').removeClass('panel-open');
            activeId = null;
        } else {
            $(this).removeClass('button-primary').text('Bulk Select');
            $('#ngm-btn-bulk-delete').hide();
            $('#ngm-btn-bulk-assign-cat').hide();
            $('#ngm-bulk-cat-panel').slideUp(200);
            $('.ngm-grid-item').removeClass('ngm-bulk-selected');
            updateBulkCount();
        }
    });

    function updateBulkCount() {
        var c = $('.ngm-bulk-selected').length;
        $('#ngm-btn-bulk-delete').text('Delete Selected (' + c + ')');
    }

    // Item click routing
    $('#ngm-item-grid').on('click', '.ngm-grid-item', function () {
        var id = $(this).data('id');
        if (isBulkMode) {
            $(this).toggleClass('ngm-bulk-selected');
            updateBulkCount();
            return;
        }
        
        // Normal detail view logic below
        if (activeId === id) return;

        $('.ngm-grid-item').removeClass('ngm-selected');
        $(this).addClass('ngm-selected');
        activeId = id;
        var $panel = $('#ngm-detail-panel').show();
        var $inner = $('#ngm-detail-inner').html('<p class="ngm-detail-loading">Loading…</p>');
        $('#ngm-manager').addClass('panel-open');

        $.post(ajaxUrl, { action: 'ngm_get_item', nonce: nonce, id: id }, function (res) {
            if (!res.success) return;
            var d = res.data;
            renderDetailPanel($inner, d);
        });
    });

    function renderDetailPanel($el, d) {
        var isVideo = d.type === 'video';
        var thumbHtml = d.thumb_url
            ? '<img src="' + d.thumb_url + '" class="ngm-dp-thumb-img" alt="">'
            : '<div class="ngm-dp-thumb-placeholder"><span class="dashicons dashicons-format-image"></span></div>';

        // Category checkboxes
        var catHtml = d.all_terms.map(function (t) {
            var chk = d.term_ids.indexOf(t.id) >= 0 ? ' checked' : '';
            return '<label class="ngm-dp-cat-item"><input type="checkbox" name="ngm_dp_cats[]" value="' + t.id + '"' + chk + '> ' + t.name + '</label>';
        }).join('');

        var html = '<div class="ngm-dp-header">'
            + '<span class="ngm-dp-title">' + (isVideo ? '▶ Video' : '📷 Photo') + ' #' + d.id + '</span>'
            + '<button type="button" class="ngm-dp-close" id="ngm-dp-close">✕</button>'
            + '</div>'
            + '<div class="ngm-dp-thumb">' + thumbHtml + '</div>'
            + '<button type="button" class="button ngm-dp-change-thumb" id="ngm-dp-change-thumb">Change Thumbnail</button>';

        var metaHtml = '<div style="background:#f6f7f7; border:1px solid #c3c4c7; padding:10px; margin-bottom:15px; font-size:12px; color:#50575e; border-left:3px solid #72aee6;">';
        if (d.meta_info) {
            if (d.meta_info.file_name) metaHtml += '<div style="margin-bottom:4px"><strong>File name:</strong> ' + d.meta_info.file_name + '</div>';
            if (d.meta_info.file_type) metaHtml += '<div style="margin-bottom:4px"><strong>File type:</strong> ' + d.meta_info.file_type + '</div>';
            if (d.meta_info.uploaded_on) metaHtml += '<div style="margin-bottom:4px"><strong>Uploaded on:</strong> ' + d.meta_info.uploaded_on + '</div>';
            if (d.meta_info.uploaded_by) metaHtml += '<div style="margin-bottom:4px"><strong>Uploaded by:</strong> ' + d.meta_info.uploaded_by + '</div>';
            if (d.meta_info.file_size) metaHtml += '<div style="margin-bottom:4px"><strong>File size:</strong> ' + d.meta_info.file_size + '</div>';
            if (d.meta_info.dimensions) metaHtml += '<div style="margin-bottom:4px"><strong>Dimensions:</strong> ' + d.meta_info.dimensions + '</div>';
            if (d.meta_info.length) metaHtml += '<div style="margin-bottom:4px"><strong>Length:</strong> ' + d.meta_info.length + '</div>';
        }
        metaHtml += '</div>';

        html += metaHtml
            + '<input type="hidden" id="ngm-dp-thumb-id" value="' + (d.thumb_id || '') + '">'

            // Video fields
            + '<div class="ngm-dp-video-fields" ' + (!isVideo ? 'style="display:none"' : '') + '>'
            + '<div class="ngm-dp-field"><label>Provider</label>'
            + '<select id="ngm-dp-provider">'
            + ['youtube', 'vimeo', 'dailymotion', 'videopress', 'self_hosted'].map(function (v) {
                return '<option value="' + v + '"' + (d.provider === v ? ' selected' : '') + '>' + v.replace('_', ' ').replace(/\b\w/g, function(l){ return l.toUpperCase(); }) + '</option>';
              }).join('')
            + '</select></div>'
            + '<div class="ngm-dp-field"><label>Video URL</label>'
            + '<div style="display:flex;gap:6px;"><input type="url" id="ngm-dp-video-url" value="' + (d.video_url || '') + '" style="flex:1">'
            + '<button type="button" class="button ngm-dp-media-video" id="ngm-dp-media-video" style="display:' + (d.provider === 'self_hosted' ? 'block' : 'none') + '">Browse</button>'
            + '</div></div>'
            + '</div>'

            // Photo fields
            + '<div class="ngm-dp-photo-fields" ' + (isVideo ? 'style="display:none"' : '') + '>'
            + '<div class="ngm-dp-field"><label>Alt Text</label><input type="text" id="ngm-dp-alt" value="' + (d.alt || '') + '"></div>'
            + '</div>'

            + '<div class="ngm-dp-field"><label>Categories</label><div class="ngm-dp-cats">' + (catHtml || '<em style="color:#888;font-size:12px">No categories yet. <a href="' + (window.location.origin + '/wp-admin/admin.php?page=nexus-gallery-categories') + '">Add one</a>.</em>') + '</div></div>'

            + '<div class="ngm-dp-actions">'
            + '<button type="button" class="button button-primary" id="ngm-dp-save">Save</button>'
            + '<button type="button" class="button button-link-delete" id="ngm-dp-delete">Delete</button>'
            + '</div>';

        $el.html(html);

        // Provider toggle (show Browse only for self_hosted)
        $('#ngm-dp-provider').on('change', function () {
            $('#ngm-dp-media-video').toggle(this.value === 'self_hosted');
        });

        // Browse video library (self-hosted)
        var dpVideoFrame;
        $el.off('click', '#ngm-dp-media-video').on('click', '#ngm-dp-media-video', function () {
            if (dpVideoFrame) { dpVideoFrame.open(); return; }
            dpVideoFrame = wp.media({ title: 'Select Video', button: { text: 'Use This Video' }, multiple: false, library: { type: 'video' } });
            dpVideoFrame.on('select', function () {
                var att = dpVideoFrame.state().get('selection').first().toJSON();
                $('#ngm-dp-video-url').val(att.url);
            });
            dpVideoFrame.open();
        });

        // Change thumbnail
        var dpThumbFrame;
        $el.off('click', '.ngm-dp-change-thumb').on('click', '.ngm-dp-change-thumb', function () {
            if (dpThumbFrame) { dpThumbFrame.open(); return; }
            dpThumbFrame = wp.media({ title: 'Select Thumbnail', button: { text: 'Set Thumbnail' }, multiple: false, library: { type: 'image' } });
            dpThumbFrame.on('select', function () {
                var att = dpThumbFrame.state().get('selection').first().toJSON();
                $('#ngm-dp-thumb-id').val(att.id);
                $('.ngm-dp-thumb').html('<img src="' + att.url + '" class="ngm-dp-thumb-img" alt="">');
            });
            dpThumbFrame.open();
        });

        // Save
        $el.off('click', '#ngm-dp-save').on('click', '#ngm-dp-save', function () {
            var btn = $(this).prop('disabled', true).text(strings.saving);
            var catIds = [];
            $('input[name="ngm_dp_cats[]"]:checked').each(function () { catIds.push($(this).val()); });

            var newUrl = $('#ngm-dp-video-url').val();
            if (d.type === 'video' && newUrl !== (d.video_url || '')) {
                // Video URL changed: show placeholder immediately
                $('.ngm-dp-thumb').html('<div class="ngm-dp-thumb-placeholder"><span class="dashicons dashicons-format-image"></span></div>');
            } else {
                // Otherwise generic save fade
                $('.ngm-dp-thumb').css('opacity', '0.5');
            }

            $.post(ajaxUrl, {
                action:     'ngm_save_item',
                nonce:      nonce,
                id:         d.id,
                type:       d.type,
                provider:   $('#ngm-dp-provider').val(),
                video_url:  newUrl,
                alt:        $('#ngm-dp-alt').val(),
                thumb_id:   $('#ngm-dp-thumb-id').val(),
                cat_ids:    catIds,
            }, function (res) {
                btn.prop('disabled', false).text(strings.saved);
                setTimeout(function () { btn.text('Save'); }, 2000);
                
                $('.ngm-dp-thumb').css('opacity', '1');
                d.video_url = newUrl;

                if (res.success && res.data.thumb) {
                    var $gridItem = $('.ngm-grid-item[data-id="' + activeId + '"]');
                    var $gridImg = $gridItem.find('img');
                    if ($gridImg.length) {
                        $gridImg.attr('src', res.data.thumb);
                    } else {
                        var badgeHtml = d.type === 'video' ? '<span class="ngm-grid-item-badge">▶</span>' : '';
                        $gridItem.html('<img src="' + res.data.thumb + '" alt="" loading="lazy">' + badgeHtml);
                    }
                    
                    var $panelImg = $('.ngm-dp-thumb-img');
                    if ($panelImg.length) {
                        $panelImg.attr('src', res.data.thumb);
                    } else {
                        $('.ngm-dp-thumb').html('<img src="' + res.data.thumb + '" class="ngm-dp-thumb-img" alt="">');
                    }
                }
            });
        });

        // Delete
        $el.off('click', '#ngm-dp-delete').on('click', '#ngm-dp-delete', function () {
            if (!confirm(strings.confirm_del)) return;
            $(this).prop('disabled', true).text(strings.deleting);
            $.post(ajaxUrl, { action: 'ngm_delete_item', nonce: nonce, id: activeId }, function (res) {
                if (res.success) {
                    $('.ngm-grid-item[data-id="' + activeId + '"]').fadeOut(300, function () { $(this).remove(); });
                    closePanel();
                }
            });
        });

        // Close panel
        $(document).on('click', '#ngm-dp-close', closePanel);
    }

    function closePanel() {
        activeId = null;
        $('#ngm-detail-panel').hide();
        $('#ngm-manager').removeClass('panel-open');
        $('.ngm-grid-item').removeClass('ngm-selected');
    }

    // ── Prepend new item to grid ─────────────────────────────────────────────────
    function prependGridItem(item) {
        var thumbHtml = item.thumb
            ? '<img src="' + item.thumb + '" alt="" loading="lazy">'
            : '<div class="ngm-grid-item-placeholder"></div>';
        var badge = item.type === 'video' ? '<span class="ngm-grid-item-badge">▶</span>' : '';
        var el = $('<div class="ngm-grid-item" data-id="' + item.id + '" data-type="' + item.type + '">' + thumbHtml + badge + '</div>');
        // Remove empty state if present
        $('.ngm-empty-state').remove();
        $('#ngm-item-grid').prepend(el);
    }

    // ── Bulk Delete Handling ───────────────────────────────────────────────────
    $('#ngm-btn-bulk-delete').on('click', function() {
        var $btn = $(this);
        var ids = [];
        $('.ngm-bulk-selected').each(function() { ids.push($(this).data('id')); });
        if (ids.length === 0) return;
        
        if (!confirm('Permanently delete ' + ids.length + ' selected items?')) return;
        
        $btn.text('Deleting...').prop('disabled', true);
        $.post(ajaxUrl, {
            action: 'ngm_bulk_delete_items',
            nonce: nonce,
            ids: ids
        }, function(res) {
            $btn.prop('disabled', false);
            if (res.success) {
                $('.ngm-bulk-selected').remove();
                $('#ngm-btn-bulk-mode').trigger('click'); // cancel mode
            }
        });
    });

    // ── Bulk Assign Category Handling ──────────────────────────────────────────

    // Toggle panel
    $('#ngm-btn-bulk-assign-cat').on('click', function() {
        var $sel = $('.ngm-bulk-selected');
        if ($sel.length === 0) {
            alert('Please select at least one item first.');
            return;
        }
        $('#ngm-bulk-cat-panel').slideToggle(200);
    });

    // Cancel panel
    $('#ngm-bulk-cat-cancel').on('click', function() {
        $('#ngm-bulk-cat-panel').slideUp(200);
        $('#ngm-bulk-new-cat').hide();
        $('#ngm-bulk-new-cat-name').val('');
        $('#ngm-bulk-cat-select').val('');
    });

    // Toggle new category field
    $('#ngm-bulk-cat-select').on('change', function() {
        if ($(this).val() === 'new') {
            $('#ngm-bulk-new-cat').show();
        } else {
            $('#ngm-bulk-new-cat').hide().find('input').val('');
        }
    });

    // Apply bulk category
    $('#ngm-bulk-cat-apply').on('click', function() {
        var $btn = $(this);
        var ids = [];
        $('.ngm-bulk-selected').each(function() { ids.push($(this).data('id')); });
        if (ids.length === 0) { alert('No items selected.'); return; }

        var catVal      = $('#ngm-bulk-cat-select').val();
        var newCatName  = $('#ngm-bulk-new-cat-name').val().trim();
        var mode        = $('#ngm-bulk-cat-mode').val();

        if (!catVal && !newCatName) {
            alert('Please select a category or create a new one.');
            return;
        }

        $btn.prop('disabled', true).text('Applying…');
        $.post(ajaxUrl, {
            action:       'ngm_bulk_assign_category',
            nonce:        nonce,
            ids:          ids,
            category:     catVal === 'new' ? 0 : catVal,
            new_cat_name: catVal === 'new' ? newCatName : '',
            mode:         mode
        }, function(res) {
            $btn.prop('disabled', false).text('Apply to Selected');
            if (res.success) {
                // Show success notice
                var notice = $('<div class="notice notice-success is-dismissible ngm-bulk-notice" style="margin:10px 0;"><p>' +
                    'Category <strong>"' + res.data.term_name + '"</strong> assigned to ' + res.data.updated + ' item(s).' +
                    '</p><button type="button" class="notice-dismiss"><span class="screen-reader-text">Dismiss</span></button></div>');
                $('#ngm-bulk-cat-panel').after(notice);
                notice.find('.notice-dismiss').on('click', function() { notice.fadeOut(200, function(){ $(this).remove(); }); });
                setTimeout(function() { notice.fadeOut(300, function(){ $(this).remove(); }); }, 5000);

                // Reset panel
                $('#ngm-bulk-cat-panel').slideUp(200);
                $('#ngm-bulk-cat-select').val('');
                $('#ngm-bulk-new-cat').hide();
                $('#ngm-bulk-new-cat-name').val('');

                // If a new category was created, add it to all category dropdowns
                if (catVal === 'new' && newCatName && res.data.term_id) {
                    var newOpt = '<option value="' + res.data.term_id + '">' + res.data.term_name + '</option>';
                    // Add before the "+ Create New" option in bulk panel
                    $('#ngm-bulk-cat-select option[value="new"]').before(newOpt);
                    // Also add to filter dropdown
                    var filterOpt = '<option value="' + res.data.term_name.toLowerCase().replace(/\s+/g, '-') + '">' + res.data.term_name + '</option>';
                    $('#ngm-category-filter').append(filterOpt);
                    // Add to video form dropdown too
                    $('#ngm-vf-category option[value="new"]').before('<option value="' + res.data.term_id + '">' + res.data.term_name + '</option>');
                    // Update internal cats array
                    cats.push({ slug: res.data.term_name.toLowerCase().replace(/\s+/g, '-'), name: res.data.term_name });
                }
            } else {
                alert(res.data || 'Error assigning category.');
            }
        }).fail(function() {
            $btn.prop('disabled', false).text('Apply to Selected');
            alert('Server error occurred.');
        });
    });

    // ── Load More Handling ─────────────────────────────────────────────────────
    $('#ngm-btn-load-more').on('click', function() {
        var $btn = $(this);
        var page = parseInt($btn.data('page')) + 1;
        var total = parseInt($btn.data('total'));
        var params = new URLSearchParams(window.location.search);
        
        $btn.hide();
        $('#ngm-load-spinner').addClass('is-active');
        
        $.post(ajaxUrl, {
            action:   'ngm_load_more',
            nonce:    nonce,
            page_num: page,
            type:     params.get('ngm_type') || '',
            cat:      params.get('ngm_cat') || '',
            s:        params.get('ngm_s') || ''
        }, function(res) {
            $('#ngm-load-spinner').removeClass('is-active');
            if (res.success && res.data.html.trim().length > 0) {
                $('#ngm-item-grid').append(res.data.html);
                $btn.data('page', page);
                
                var shownCount = $('.ngm-grid-item').length;
                $('#ngm-shown-count').text(shownCount);
                
                if (shownCount < total) {
                    $btn.show();
                }
            }
        });
    });

})(jQuery);
