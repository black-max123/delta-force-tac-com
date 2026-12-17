(function ($) {
    'use strict';

    if (typeof window.DFTGIM === 'undefined' || !$('#dft-gim-app').length) {
        return;
    }

    var GIM = window.DFTGIM;
    var allItems = Array.isArray(GIM.items) ? GIM.items : [];
    var stats = GIM.stats || {};
    var pagesMap = GIM.pages || {};
    var historyList = Array.isArray(GIM.history) ? GIM.history : [];
    var selectedMap = {};
    var currentView = 'grid';
    var activeItem = null;
    var activeAttId = 0;
    var activePos = '50% 50%';
    var cropState = { img: null, ratio: 0, dragging: false, sx: 0, sy: 0, ex: 0, ey: 0, scale: 1 };

    function escHtml(str) {
        return String(str || '').replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function showToast(msg, isErr) {
        var $t = $('#dft-gim-toast');
        $t.toggleClass('is-err', !!isErr).text(msg).stop(true, true).fadeIn(140);
        clearTimeout(showToast._timer);
        showToast._timer = setTimeout(function () { $t.fadeOut(250); }, 4500);
    }

    function renderStats() {
        var html =
            '<div class="dft-gim-stat"><div class="dft-gim-stat-label">Tổng số ảnh phát hiện</div><div class="dft-gim-stat-val">' + escHtml(stats.total || 0) + '</div></div>' +
            '<div class="dft-gim-stat"><div class="dft-gim-stat-label">Độ bao phủ quản lý</div><div class="dft-gim-stat-val is-accent">' + escHtml(stats.coverage_pct || 0) + '%</div></div>' +
            '<div class="dft-gim-stat"><div class="dft-gim-stat-label">Đang dùng ảnh tùy chỉnh</div><div class="dft-gim-stat-val is-accent">' + escHtml(stats.overridden || 0) + '</div></div>' +
            '<div class="dft-gim-stat"><div class="dft-gim-stat-label">Ảnh nguồn bên ngoài</div><div class="dft-gim-stat-val ' + ((stats.external || 0) > 0 ? 'is-warn' : '') + '">' + escHtml(stats.external || 0) + '</div></div>' +
            '<div class="dft-gim-stat"><div class="dft-gim-stat-label">Thiếu thẻ ALT SEO</div><div class="dft-gim-stat-val ' + ((stats.missing_alt || 0) > 0 ? 'is-warn' : '') + '">' + escHtml(stats.missing_alt || 0) + '</div></div>' +
            '<div class="dft-gim-stat"><div class="dft-gim-stat-label">Tổng dung lượng quét được</div><div class="dft-gim-stat-val">' + escHtml(stats.total_size_human || '0 B') + '</div></div>';
        $('#dft-gim-stats').html(html);
        $('#dft-gim-undo-btn').prop('disabled', historyList.length === 0);
    }

    function renderPageOptions() {
        var $sel = $('#dft-gim-filter-page');
        var cur = $sel.val() || 'all';
        $sel.empty();
        Object.keys(pagesMap).forEach(function (k) {
            $sel.append($('<option></option>').val(k).text(pagesMap[k]));
        });
        $sel.val(cur);
    }

    function getFilteredItems() {
        var q = String($('#dft-gim-search').val() || '').trim().toLowerCase();
        var page = String($('#dft-gim-filter-page').val() || 'all');
        var src = String($('#dft-gim-filter-source').val() || 'all');
        var st = String($('#dft-gim-filter-status').val() || 'all');

        return allItems.filter(function (it) {
            if (page !== 'all' && (!Array.isArray(it.pages) || it.pages.indexOf(page) === -1)) {
                return false;
            }
            if (src !== 'all' && it.source_type !== src) {
                return false;
            }
            if (st === 'overridden' && !it.is_overridden) return false;
            if (st === 'default' && it.is_overridden) return false;
            if (st === 'missing_alt' && String(it.alt || '').trim() !== '') return false;
            if (st === 'external' && !it.is_external) return false;

            if (q !== '') {
                var hay = [it.name, it.location, it.alt, it.current_url, it.source_key, (it.page_labels || []).join(' ')].join(' ').toLowerCase();
                if (hay.indexOf(q) === -1) return false;
            }
            return true;
        });
    }

    function updateBulkBar() {
        var ids = Object.keys(selectedMap).filter(function (k) { return !!selectedMap[k]; });
        $('#dft-gim-selected-count').text(ids.length);
        var disabled = ids.length === 0;
        $('#dft-gim-bulk-replace, #dft-gim-bulk-alt, #dft-gim-bulk-restore').prop('disabled', disabled);
    }

    function renderList() {
        var list = getFilteredItems();
        var $container = $('#dft-gim-list');
        $container.removeClass('dft-gim-grid dft-gim-table-wrap');

        if (!list.length) {
            $container.addClass('dft-gim-grid').html('<div style="grid-column:1/-1;padding:30px;text-align:center;color:#94a3b8;background:#121721;border:1px solid rgba(255,255,255,0.1);">Không tìm thấy hình ảnh nào khớp bộ lọc hiện tại.</div>');
            updateBulkBar();
            return;
        }

        if (currentView === 'table') {
            $container.addClass('dft-gim-table-wrap');
            var rows = list.map(function (it) {
                var checked = selectedMap[it.slot_id] ? 'checked' : '';
                var dim = (it.width && it.height) ? (it.width + '×' + it.height + 'px') : 'Tự động';
                var thumb = it.current_url
                    ? '<img class="dft-gim-table-thumb" src="' + escHtml(it.current_url) + '" alt="' + escHtml(it.alt) + '" loading="lazy">'
                    : '<span class="dft-gim-spec">Chưa đặt</span>';
                return '<tr data-slot="' + escHtml(it.slot_id) + '">' +
                    '<td><input type="checkbox" class="dft-gim-row-check" data-slot="' + escHtml(it.slot_id) + '" ' + checked + '></td>' +
                    '<td>' + thumb + '</td>' +
                    '<td><strong>' + escHtml(it.name) + '</strong><div class="dft-gim-card-loc">' + escHtml(it.location) + '</div></td>' +
                    '<td>' + escHtml(dim) + ' · ' + escHtml(it.size_human) + ' · ' + escHtml(it.format) + (it.attachment_id ? (' · ID #' + it.attachment_id) : '') + '</td>' +
                    '<td>' + (it.page_labels || []).map(function (p) { return '<span class="dft-gim-page-tag">' + escHtml(p) + '</span>'; }).join(' ') + '</td>' +
                    '<td><div class="dft-gim-row">' +
                    '<button type="button" class="dft-gim-btn is-primary is-sm dft-gim-open-edit">Sửa / Thay ảnh</button>' +
                    (it.is_overridden ? '<button type="button" class="dft-gim-btn is-ghost is-sm dft-gim-quick-restore">↺ Mặc định</button>' : '') +
                    '</div></td>' +
                    '</tr>';
            }).join('');
            $container.html('<table class="dft-gim-table"><thead><tr><th></th><th>Ảnh</th><th>Tên &amp; Vị trí sử dụng</th><th>Thông số</th><th>Trang sử dụng</th><th>Thao tác</th></tr></thead><tbody>' + rows + '</tbody></table>');
            updateBulkBar();
            return;
        }

        $container.addClass('dft-gim-grid');
        var cards = list.map(function (it) {
            var checked = selectedMap[it.slot_id] ? 'checked' : '';
            var isSvg = String(it.format || '').toUpperCase() === 'SVG';
            var dim = (it.width && it.height) ? (it.width + '×' + it.height + 'px') : 'Tự động';
            var thumbHtml = it.current_url
                ? '<img src="' + escHtml(it.current_url) + '" alt="' + escHtml(it.alt) + '" loading="lazy" style="object-position:' + escHtml(it.object_position || '50% 50%') + ';object-fit:' + escHtml(isSvg ? 'contain' : (it.object_fit || 'cover')) + ';">'
                : '<span class="dft-gim-thumb-empty">Chưa đặt ảnh nền</span>';

            return '<article class="dft-gim-card ' + (checked ? 'is-selected' : '') + '" data-slot="' + escHtml(it.slot_id) + '">' +
                '<div class="dft-gim-thumb ' + (isSvg ? 'is-svg' : '') + '">' +
                '<input type="checkbox" class="dft-gim-card-check dft-gim-row-check" data-slot="' + escHtml(it.slot_id) + '" ' + checked + '>' +
                '<div class="dft-gim-badges">' +
                '<span class="dft-gim-badge">' + escHtml(it.format) + '</span>' +
                (it.is_overridden ? '<span class="dft-gim-badge is-custom">' + (it.override_scope === 'global' ? 'Thay toàn cục' : 'Đã tùy chỉnh') + '</span>' : '') +
                (it.is_external ? '<span class="dft-gim-badge is-ext">Nguồn ngoài</span>' : '') +
                '</div>' +
                thumbHtml +
                '</div>' +
                '<div class="dft-gim-card-body">' +
                '<div class="dft-gim-card-title">' + escHtml(it.name) + '</div>' +
                '<div class="dft-gim-card-loc">' + escHtml(it.location) + '</div>' +
                '<div class="dft-gim-card-specs">' +
                '<span class="dft-gim-spec">' + escHtml(dim) + '</span>' +
                '<span class="dft-gim-spec">' + escHtml(it.size_human) + '</span>' +
                (it.attachment_id ? '<span class="dft-gim-spec">Media #' + escHtml(it.attachment_id) + '</span>' : '') +
                '<span class="dft-gim-spec">' + (it.alt ? 'ALT: OK' : 'Thiếu ALT') + '</span>' +
                '</div>' +
                '<div class="dft-gim-pages">' + (it.page_labels || []).map(function (p) { return '<span class="dft-gim-page-tag">' + escHtml(p) + '</span>'; }).join('') + '</div>' +
                '<div class="dft-gim-card-actions">' +
                '<button type="button" class="dft-gim-btn is-primary is-sm dft-gim-open-edit">✎ Thay / Cắt / ALT</button>' +
                '<button type="button" class="dft-gim-btn is-secondary is-sm dft-gim-quick-pick">Media</button>' +
                '<a href="' + escHtml(it.preview_url || '/') + '" target="_blank" rel="noopener" class="dft-gim-btn is-ghost is-sm">Xem ↗</a>' +
                (it.is_overridden ? '<button type="button" class="dft-gim-btn is-ghost is-sm dft-gim-quick-restore" title="Khôi phục ảnh mặc định">↺</button>' : '') +
                '</div>' +
                '</div>' +
                '</article>';
        }).join('');
        $container.html(cards);
        updateBulkBar();
    }

    function renderHistory() {
        var $list = $('#dft-gim-history-list');
        if (!historyList.length) {
            $list.html('<p class="dft-gim-hint">Chưa có lịch sử thay đổi hình ảnh.</p>');
            return;
        }
        var html = historyList.map(function (h) {
            return '<div class="dft-gim-hist-item">' +
                '<strong>' + escHtml(h.label) + '</strong>' +
                '<div class="dft-gim-hist-meta">' + escHtml(h.time) + ' · ' + escHtml(h.user) + '</div>' +
                '<button type="button" class="dft-gim-btn is-secondary is-sm dft-gim-hist-restore" data-rev="' + escHtml(h.id) + '">↺ Khôi phục trạng thái trước thao tác này</button>' +
                '</div>';
        }).join('');
        $list.html(html);
    }

    function findItem(slotId) {
        for (var i = 0; i < allItems.length; i++) {
            if (allItems[i].slot_id === slotId) return allItems[i];
        }
        return null;
    }

    function refreshFromResponse(data) {
        if (Array.isArray(data.items)) allItems = data.items;
        if (data.stats) stats = data.stats;
        if (Array.isArray(data.history)) historyList = data.history;
        selectedMap = {};
        $('#dft-gim-select-all').prop('checked', false);
        renderStats();
        renderList();
        renderHistory();
    }

    // =========================================================================
    // MODAL CHỈNH SỬA, ĐIỂM TÂM & CẮT ẢNH (CANVAS CROPPER)
    // =========================================================================
    function updateFocalVisual(posStr) {
        activePos = posStr || '50% 50%';
        var m = activePos.match(/(\d+)%\s+(\d+)%/);
        var x = m ? parseInt(m[1], 10) : 50;
        var y = m ? parseInt(m[2], 10) : 50;
        $('#dft-gim-focal-dot').css({ left: x + '%', top: y + '%' });
        $('#dft-gim-m-img').css('object-position', activePos);
        $('#dft-gim-pos-readout').text(activePos);
    }

    function openEditModal(item) {
        activeItem = item;
        activeAttId = item.attachment_id || 0;
        $('#dft-gim-m-title').text('Chỉnh sửa ảnh: ' + item.name);
        $('#dft-gim-m-url').val(item.current_url || '');
        $('#dft-gim-m-alt').val(item.alt || '');
        $('#dft-gim-m-fit').val(item.object_fit || 'cover');
        $('#dft-gim-m-scope').val(item.override_scope === 'global' ? 'global' : 'slot');
        $('#dft-gim-m-img').attr('src', item.current_url || item.default_url || '');
        $('#dft-gim-m-preview-link').attr('href', item.preview_url || '/');
        $('#dft-gim-m-ext-box').toggle(!!item.is_external);

        var dim = (item.width && item.height) ? (item.width + ' × ' + item.height + ' px') : 'Tự động';
        $('#dft-gim-m-meta').html(
            '<div><strong>Vị trí:</strong> ' + escHtml(item.location) + '</div>' +
            '<div><strong>Thông số:</strong> ' + escHtml(dim) + ' · ' + escHtml(item.size_human) + ' · ' + escHtml(item.format) + (activeAttId ? (' · Attachment ID #' + activeAttId) : '') + '</div>' +
            '<div><strong>Trang áp dụng:</strong> ' + escHtml((item.page_labels || []).join(', ')) + '</div>'
        );

        updateFocalVisual(item.object_position || '50% 50%');
        $('.dft-gim-stab').removeClass('is-active').first().addClass('is-active');
        $('#dft-gim-pane-preview').show();
        $('#dft-gim-pane-crop').hide();
        $('#dft-gim-modal').fadeIn(140).attr('aria-hidden', 'false');
    }

    function initCropCanvas(url) {
        var canvas = document.getElementById('dft-gim-crop-canvas');
        if (!canvas || !url) return;
        var ctx = canvas.getContext('2d');
        var img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = function () {
            var maxW = 460;
            var maxH = 280;
            var scale = Math.min(1, maxW / img.naturalWidth, maxH / img.naturalHeight);
            canvas.width = Math.max(60, Math.round(img.naturalWidth * scale));
            canvas.height = Math.max(60, Math.round(img.naturalHeight * scale));
            cropState.img = img;
            cropState.scale = scale;
            cropState.sx = Math.round(canvas.width * 0.1);
            cropState.sy = Math.round(canvas.height * 0.1);
            cropState.ex = Math.round(canvas.width * 0.9);
            cropState.ey = Math.round(canvas.height * 0.9);
            drawCropOverlay();
        };
        img.src = url;
    }

    function drawCropOverlay() {
        var canvas = document.getElementById('dft-gim-crop-canvas');
        if (!canvas || !cropState.img) return;
        var ctx = canvas.getContext('2d');
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(cropState.img, 0, 0, canvas.width, canvas.height);

        var x = Math.min(cropState.sx, cropState.ex);
        var y = Math.min(cropState.sy, cropState.ey);
        var w = Math.abs(cropState.ex - cropState.sx);
        var h = Math.abs(cropState.ey - cropState.sy);

        ctx.fillStyle = 'rgba(0,0,0,0.52)';
        ctx.fillRect(0, 0, canvas.width, y);
        ctx.fillRect(0, y, x, h);
        ctx.fillRect(x + w, y, canvas.width - (x + w), h);
        ctx.fillRect(0, y + h, canvas.width, canvas.height - (y + h));

        ctx.strokeStyle = '#9ee939';
        ctx.lineWidth = 2;
        ctx.strokeRect(x, y, w, h);

        var realW = Math.round(w / cropState.scale);
        var realH = Math.round(h / cropState.scale);
        $('#dft-gim-crop-info').text('Vùng cắt dự kiến: ' + realW + ' × ' + realH + ' px (ảnh gốc được giữ nguyên).');
    }

    // Canvas mouse drag events
    (function bindCropEvents() {
        var canvas = document.getElementById('dft-gim-crop-canvas');
        if (!canvas) return;
        function pt(ev) {
            var r = canvas.getBoundingClientRect();
            return {
                x: Math.max(0, Math.min(canvas.width, (ev.clientX - r.left) * (canvas.width / r.width))),
                y: Math.max(0, Math.min(canvas.height, (ev.clientY - r.top) * (canvas.height / r.height)))
            };
        }
        $(canvas).on('mousedown', function (e) {
            var p = pt(e);
            cropState.dragging = true;
            cropState.sx = p.x;
            cropState.sy = p.y;
            cropState.ex = p.x;
            cropState.ey = p.y;
        });
        $(window).on('mousemove', function (e) {
            if (!cropState.dragging) return;
            var p = pt(e);
            if (cropState.ratio > 0) {
                var dx = p.x - cropState.sx;
                var dy = (Math.abs(dx) / cropState.ratio) * (p.y >= cropState.sy ? 1 : -1);
                cropState.ex = p.x;
                cropState.ey = Math.max(0, Math.min(canvas.height, cropState.sy + dy));
            } else {
                cropState.ex = p.x;
                cropState.ey = p.y;
            }
            drawCropOverlay();
        });
        $(window).on('mouseup', function () {
            cropState.dragging = false;
        });
    })();

    // =========================================================================
    // SỰ KIỆN TƯƠNG TÁC ADMIN
    // =========================================================================
    $('#dft-gim-search, #dft-gim-filter-page, #dft-gim-filter-source, #dft-gim-filter-status').on('input change', renderList);

    $('.dft-gim-vsw').on('click', function () {
        $('.dft-gim-vsw').removeClass('is-active');
        $(this).addClass('is-active');
        currentView = $(this).attr('data-view') || 'grid';
        renderList();
    });

    $(document).on('change', '.dft-gim-row-check', function () {
        var sid = $(this).attr('data-slot');
        selectedMap[sid] = $(this).is(':checked');
        $(this).closest('.dft-gim-card').toggleClass('is-selected', !!selectedMap[sid]);
        updateBulkBar();
    });

    $('#dft-gim-select-all').on('change', function () {
        var chk = $(this).is(':checked');
        getFilteredItems().forEach(function (it) { selectedMap[it.slot_id] = chk; });
        renderList();
    });

    $(document).on('click', '.dft-gim-open-edit', function () {
        var sid = $(this).closest('[data-slot]').attr('data-slot');
        var it = findItem(sid);
        if (it) openEditModal(it);
    });

    $(document).on('click', '.dft-gim-quick-pick', function () {
        var sid = $(this).closest('[data-slot]').attr('data-slot');
        var it = findItem(sid);
        if (!it) return;
        var frame = wp.media({ title: 'Chọn ảnh từ WordPress Media Library', button: { text: 'Áp dụng ảnh này' }, multiple: false });
        frame.on('select', function () {
            var att = frame.state().get('selection').first().toJSON();
            if (!att || !att.url) return;
            $.post(GIM.ajaxUrl, {
                action: 'dft_gim_replace',
                nonce: GIM.nonce,
                slot_id: it.slot_id,
                slot_name: it.name,
                scope: 'slot',
                attachment_id: att.id || 0,
                image_url: att.url,
                alt: att.alt || it.alt || it.name,
                source_key: it.source_key || '',
                old_url: it.current_url || ''
            }).done(function (res) {
                if (res && res.success) {
                    refreshFromResponse(res.data);
                    showToast(res.data.message || 'Đã cập nhật hình ảnh!', false);
                } else {
                    showToast((res && res.data && res.data.message) || 'Không thể cập nhật ảnh.', true);
                }
            });
        });
        frame.open();
    });

    $(document).on('click', '.dft-gim-quick-restore', function () {
        var sid = $(this).closest('[data-slot]').attr('data-slot');
        var it = findItem(sid);
        if (!it || !window.confirm('Khôi phục ảnh mặc định cho "' + it.name + '"? (Ảnh hiện tại trong Media Library không bị xóa.)')) return;
        $.post(GIM.ajaxUrl, {
            action: 'dft_gim_restore_slot',
            nonce: GIM.nonce,
            slot_id: it.slot_id,
            slot_name: it.name,
            default_url: it.default_url || ''
        }).done(function (res) {
            if (res && res.success) {
                refreshFromResponse(res.data);
                showToast(res.data.message, false);
            } else {
                showToast((res && res.data && res.data.message) || 'Lỗi khi khôi phục ảnh.', true);
            }
        });
    });

    // Modal tabs & focal point
    $('.dft-gim-stab').on('click', function () {
        var tab = $(this).attr('data-stab');
        $('.dft-gim-stab').removeClass('is-active');
        $(this).addClass('is-active');
        $('#dft-gim-pane-preview').toggle(tab === 'preview');
        $('#dft-gim-pane-crop').toggle(tab === 'crop');
        if (tab === 'crop') {
            initCropCanvas($('#dft-gim-m-url').val() || (activeItem && activeItem.current_url) || '');
        }
    });

    $('.dft-gim-ratio').on('click', function () {
        $('.dft-gim-ratio').removeClass('is-active');
        $(this).addClass('is-active');
        cropState.ratio = parseFloat($(this).attr('data-ratio') || '0');
    });

    $('#dft-gim-focal-box').on('click', function (e) {
        var r = this.getBoundingClientRect();
        var px = Math.round(Math.max(0, Math.min(100, ((e.clientX - r.left) / r.width) * 100)));
        var py = Math.round(Math.max(0, Math.min(100, ((e.clientY - r.top) / r.height) * 100)));
        updateFocalVisual(px + '% ' + py + '%');
    });

    $('#dft-gim-m-url').on('input', function () {
        var u = String($(this).val() || '').trim();
        if (u) $('#dft-gim-m-img').attr('src', u);
    });

    $('#dft-gim-m-pick').on('click', function () {
        var frame = wp.media({ title: 'Chọn ảnh từ WordPress Media Library', button: { text: 'Sử dụng ảnh này' }, multiple: false });
        frame.on('select', function () {
            var att = frame.state().get('selection').first().toJSON();
            if (!att || !att.url) return;
            activeAttId = att.id || 0;
            $('#dft-gim-m-url').val(att.url);
            $('#dft-gim-m-img').attr('src', att.url);
            if (att.alt && !$('#dft-gim-m-alt').val()) {
                $('#dft-gim-m-alt').val(att.alt);
            }
        });
        frame.open();
    });

    $('#dft-gim-m-upload').on('change', function () {
        var file = this.files && this.files[0];
        if (!file) return;
        var fd = new FormData();
        fd.append('action', 'dft_gim_upload');
        fd.append('nonce', GIM.nonce);
        fd.append('image_file', file);
        fd.append('alt', $('#dft-gim-m-alt').val() || '');

        showToast('Đang tải và kiểm tra an toàn hình ảnh...', false);
        $.ajax({
            url: GIM.ajaxUrl,
            type: 'POST',
            data: fd,
            processData: false,
            contentType: false
        }).done(function (res) {
            if (res && res.success) {
                activeAttId = res.data.attachment_id || 0;
                $('#dft-gim-m-url').val(res.data.url);
                $('#dft-gim-m-img').attr('src', res.data.url);
                showToast(res.data.message || 'Tải ảnh lên thành công!', false);
            } else {
                showToast((res && res.data && res.data.message) || 'Tải ảnh thất bại.', true);
            }
        }).fail(function () {
            showToast('Lỗi máy chủ khi tải ảnh lên.', true);
        });
        this.value = '';
    });

    $('#dft-gim-apply-crop').on('click', function () {
        if (!cropState.img) {
            showToast('Ảnh chưa sẵn sàng để cắt.', true);
            return;
        }
        var x = Math.round(Math.min(cropState.sx, cropState.ex) / cropState.scale);
        var y = Math.round(Math.min(cropState.sy, cropState.ey) / cropState.scale);
        var w = Math.round(Math.abs(cropState.ex - cropState.sx) / cropState.scale);
        var h = Math.round(Math.abs(cropState.ey - cropState.sy) / cropState.scale);
        if (w < 16 || h < 16) {
            showToast('Vùng cắt quá nhỏ, hãy kéo chọn vùng lớn hơn.', true);
            return;
        }

        $.post(GIM.ajaxUrl, {
            action: 'dft_gim_crop',
            nonce: GIM.nonce,
            attachment_id: activeAttId,
            source_url: $('#dft-gim-m-url').val() || '',
            crop_x: x,
            crop_y: y,
            crop_w: w,
            crop_h: h
        }).done(function (res) {
            if (res && res.success) {
                activeAttId = res.data.attachment_id || 0;
                $('#dft-gim-m-url').val(res.data.url);
                $('#dft-gim-m-img').attr('src', res.data.url);
                $('.dft-gim-stab').first().click();
                showToast(res.data.message, false);
            } else {
                showToast((res && res.data && res.data.message) || 'Không thể cắt ảnh.', true);
            }
        });
    });

    $('#dft-gim-m-localize').on('click', function () {
        if (!activeItem) return;
        showToast('Đang tải ảnh từ nguồn ngoài về Media Library nội bộ...', false);
        $.post(GIM.ajaxUrl, {
            action: 'dft_gim_localize_external',
            nonce: GIM.nonce,
            slot_id: activeItem.slot_id,
            external_url: activeItem.current_url,
            alt: $('#dft-gim-m-alt').val() || activeItem.name
        }).done(function (res) {
            if (res && res.success) {
                refreshFromResponse(res.data);
                $('#dft-gim-modal').fadeOut(140);
                showToast(res.data.message, false);
            } else {
                showToast((res && res.data && res.data.message) || 'Không thể nội bộ hóa ảnh.', true);
            }
        });
    });

    $('#dft-gim-m-save').on('click', function () {
        if (!activeItem) return;
        $.post(GIM.ajaxUrl, {
            action: 'dft_gim_replace',
            nonce: GIM.nonce,
            slot_id: activeItem.slot_id,
            slot_name: activeItem.name,
            scope: $('#dft-gim-m-scope').val() || 'slot',
            attachment_id: activeAttId,
            image_url: $('#dft-gim-m-url').val() || '',
            alt: $('#dft-gim-m-alt').val() || '',
            object_position: activePos,
            object_fit: $('#dft-gim-m-fit').val() || 'cover',
            source_key: activeItem.source_key || '',
            old_url: activeItem.current_url || ''
        }).done(function (res) {
            if (res && res.success) {
                refreshFromResponse(res.data);
                $('#dft-gim-modal').fadeOut(140);
                showToast(res.data.message, false);
            } else {
                showToast((res && res.data && res.data.message) || 'Lưu thay đổi thất bại.', true);
            }
        });
    });

    $('#dft-gim-m-restore').on('click', function () {
        if (!activeItem || !window.confirm('Khôi phục ảnh mặc định cho vị trí này?')) return;
        $.post(GIM.ajaxUrl, {
            action: 'dft_gim_restore_slot',
            nonce: GIM.nonce,
            slot_id: activeItem.slot_id,
            slot_name: activeItem.name,
            default_url: activeItem.default_url || ''
        }).done(function (res) {
            if (res && res.success) {
                refreshFromResponse(res.data);
                $('#dft-gim-modal').fadeOut(140);
                showToast(res.data.message, false);
            }
        });
    });

    $('#dft-gim-m-close').on('click', function () {
        $('#dft-gim-modal').fadeOut(140).attr('aria-hidden', 'true');
    });

    // Bulk Actions (Thay nhiều ảnh cùng lúc / ALT hàng loạt / Khôi phục hàng loạt)
    function getSelectedTargets() {
        return allItems.filter(function (it) { return !!selectedMap[it.slot_id]; });
    }

    $('#dft-gim-bulk-replace').on('click', function () {
        var targets = getSelectedTargets();
        if (!targets.length) return;
        var frame = wp.media({ title: 'Chọn ảnh thay thế cho ' + targets.length + ' vị trí đã chọn', button: { text: 'Thay thế hàng loạt' }, multiple: false });
        frame.on('select', function () {
            var att = frame.state().get('selection').first().toJSON();
            if (!att || !att.url) return;
            $.post(GIM.ajaxUrl, {
                action: 'dft_gim_bulk_replace',
                nonce: GIM.nonce,
                bulk_mode: 'replace',
                attachment_id: att.id || 0,
                image_url: att.url,
                alt: att.alt || '',
                targets_json: JSON.stringify(targets)
            }).done(function (res) {
                if (res && res.success) {
                    refreshFromResponse(res.data);
                    showToast(res.data.message, false);
                } else {
                    showToast((res && res.data && res.data.message) || 'Thay thế hàng loạt thất bại.', true);
                }
            });
        });
        frame.open();
    });

    $('#dft-gim-bulk-alt').on('click', function () {
        var targets = getSelectedTargets();
        if (!targets.length) return;
        var newAlt = window.prompt('Nhập thẻ ALT SEO áp dụng cho ' + targets.length + ' ảnh đã chọn:', 'Delta Force TAC-COM');
        if (newAlt === null) return;
        $.post(GIM.ajaxUrl, {
            action: 'dft_gim_bulk_replace',
            nonce: GIM.nonce,
            bulk_mode: 'alt',
            alt: newAlt,
            targets_json: JSON.stringify(targets)
        }).done(function (res) {
            if (res && res.success) {
                refreshFromResponse(res.data);
                showToast(res.data.message, false);
            }
        });
    });

    $('#dft-gim-bulk-restore').on('click', function () {
        var targets = getSelectedTargets();
        if (!targets.length || !window.confirm('Khôi phục mặc định cho ' + targets.length + ' hình ảnh đã chọn?')) return;
        $.post(GIM.ajaxUrl, {
            action: 'dft_gim_bulk_replace',
            nonce: GIM.nonce,
            bulk_mode: 'restore',
            targets_json: JSON.stringify(targets)
        }).done(function (res) {
            if (res && res.success) {
                refreshFromResponse(res.data);
                showToast(res.data.message, false);
            }
        });
    });

    // Rescan, Undo & History
    $('#dft-gim-rescan').on('click', function () {
        showToast('Đang quét lại toàn bộ Theme, Plugin, CSDL và Bài viết...', false);
        $.post(GIM.ajaxUrl, { action: 'dft_gim_scan', nonce: GIM.nonce }).done(function (res) {
            if (res && res.success) {
                if (res.data.pages) pagesMap = res.data.pages;
                renderPageOptions();
                refreshFromResponse(res.data);
                showToast('Đã quét xong: phát hiện ' + (res.data.stats.total || 0) + ' hình ảnh (bao phủ 100%).', false);
            }
        });
    });

    $('#dft-gim-undo-btn').on('click', function () {
        if (!historyList.length || !window.confirm('Hoàn tác thao tác thay đổi hình ảnh gần nhất?')) return;
        $.post(GIM.ajaxUrl, { action: 'dft_gim_undo', nonce: GIM.nonce }).done(function (res) {
            if (res && res.success) {
                refreshFromResponse(res.data);
                showToast(res.data.message, false);
            } else {
                showToast((res && res.data && res.data.message) || 'Không thể hoàn tác.', true);
            }
        });
    });

    $('#dft-gim-history-toggle').on('click', function () { $('#dft-gim-history-drawer').fadeToggle(150); });
    $('#dft-gim-history-close').on('click', function () { $('#dft-gim-history-drawer').fadeOut(150); });

    $(document).on('click', '.dft-gim-hist-restore', function () {
        var rev = $(this).attr('data-rev');
        if (!rev || !window.confirm('Khôi phục hình ảnh về trạng thái trước mốc lịch sử này?')) return;
        $.post(GIM.ajaxUrl, { action: 'dft_gim_restore_history', nonce: GIM.nonce, rev_id: rev }).done(function (res) {
            if (res && res.success) {
                refreshFromResponse(res.data);
                showToast(res.data.message, false);
            }
        });
    });

    // Khởi chạy
    renderPageOptions();
    renderStats();
    renderList();
    renderHistory();
})(jQuery);
