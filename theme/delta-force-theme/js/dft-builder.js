(function ($) {
    'use strict';

    if (typeof window.DFTVB === 'undefined') {
        return;
    }

    var VB = window.DFTVB;

    // =========================================================================
    // 1. TRANG QUẢN LÝ HÌNH ẢNH (dft-media-manager)
    // =========================================================================
    if ($('.dft-mm-wrap').length) {
        function showMmNotice(msg, isErr) {
            var box = $('#dft-mm-notice');
            box.removeClass('notice-success notice-error').addClass(isErr ? 'notice-error' : 'notice-success');
            box.find('p').text(msg);
            box.show();
        }

        function saveSlotImage(card, newUrl) {
            var key = card.attr('data-slot-key');
            var fallback = card.attr('data-fallback');
            $.post(VB.ajaxUrl, {
                action: 'dft_appearance_quick_image',
                nonce: VB.nonce,
                image_key: key,
                image_url: newUrl
            }).done(function (res) {
                if (res && res.success) {
                    card.find('.dft-mm-thumb img').attr('src', newUrl || fallback);
                    card.find('.dft-mm-badge').text(newUrl ? 'Ảnh tùy chỉnh' : 'Ảnh mặc định');
                    showMmNotice(res.data.message || 'Đã cập nhật hình ảnh.', false);
                } else {
                    showMmNotice((res && res.data && res.data.message) || 'Không thể cập nhật hình ảnh.', true);
                }
            }).fail(function () {
                showMmNotice('Lỗi kết nối máy chủ khi lưu hình ảnh.', true);
            });
        }

        $(document).on('click', '.dft-mm-pick', function () {
            var card = $(this).closest('.dft-mm-card');
            var frame = wp.media({
                title: 'Chọn hình ảnh từ WordPress Media Library',
                button: { text: 'Áp dụng hình ảnh này' },
                multiple: false
            });
            frame.on('select', function () {
                var att = frame.state().get('selection').first().toJSON();
                if (att && att.url) {
                    saveSlotImage(card, att.url);
                }
            });
            frame.open();
        });

        $(document).on('click', '.dft-mm-reset', function () {
            var card = $(this).closest('.dft-mm-card');
            if (window.confirm('Khôi phục hình ảnh vị trí này về ảnh mặc định?')) {
                saveSlotImage(card, '');
            }
        });

        $(document).on('click', '.dft-mm-copy-url', function () {
            var btn = $(this);
            var url = btn.attr('data-url') || '';
            if (url && navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(function () {
                    var old = btn.text();
                    btn.text('Đã chép');
                    setTimeout(function () { btn.text(old); }, 1400);
                });
            }
        });
        return;
    }

    // =========================================================================
    // 2. TRÌNH TÙY CHỈNH GIAO DIỆN TRỰC QUAN (dft-visual-builder)
    // =========================================================================
    if (!$('#dft-vb-root').length) {
        return;
    }

    function deepClone(obj) {
        return JSON.parse(JSON.stringify(obj));
    }

    var state = deepClone(VB.config || {});
    var undoStack = [];
    var redoStack = [];
    var hasUnsavedChanges = !!VB.hasDraft;
    var activePageIdx = 0;
    var dragFromIdx = null;
    var expandedBlocks = {};

    var $iframe = $('#dft-vb-preview-iframe');
    var $pageSelect = $('#dft-vb-page-select');
    var $toast = $('#dft-vb-toast');
    var $undoBtn = $('#dft-vb-undo');
    var $redoBtn = $('#dft-vb-redo');
    var $statusPill = $('#dft-vb-draft-indicator');

    function showToast(msg, isErr) {
        $toast.toggleClass('is-err', !!isErr).text(msg).stop(true, true).fadeIn(140);
        clearTimeout(showToast._t);
        showToast._t = setTimeout(function () { $toast.fadeOut(250); }, 4200);
    }

    function updateStatusUI() {
        $undoBtn.prop('disabled', undoStack.length === 0);
        $redoBtn.prop('disabled', redoStack.length === 0);
        if (hasUnsavedChanges) {
            $statusPill.addClass('is-draft').text('Có thay đổi chưa xuất bản (Nháp)');
        } else {
            $statusPill.removeClass('is-draft').text('Đang khớp bản đã xuất bản');
        }
    }

    function pushUndoSnapshot() {
        undoStack.push(deepClone(state));
        if (undoStack.length > 50) {
            undoStack.shift();
        }
        redoStack = [];
        hasUnsavedChanges = true;
        updateStatusUI();
    }

    function postLivePreview() {
        var win = $iframe[0] && $iframe[0].contentWindow;
        if (!win) return;
        try {
            win.postMessage({
                type: 'DFT_PREVIEW_UPDATE',
                config: state,
                defaultLogo: VB.defaultLogo || ''
            }, window.location.origin);
        } catch (e) {
            // Bỏ qua nếu iframe chưa sẵn sàng
        }
    }

    function bindInputsFromState() {
        $('[data-key]').each(function () {
            var $el = $(this);
            var key = $el.attr('data-key');
            var val = state[key];
            if ($el.is(':checkbox')) {
                $el.prop('checked', !!val);
            } else {
                $el.val(val !== undefined && val !== null ? String(val) : '');
            }
        });

        $('.dft-vb-media-box').each(function () {
            var $box = $(this);
            var key = $box.attr('data-media-key');
            var url = String(state[key] || '').trim();
            var $img = $box.find('.dft-vb-media-thumb');
            if (url) {
                $img.attr('src', url).show();
            } else {
                $img.hide();
            }
        });

        renderBlocksList();
        updateStatusUI();
        postLivePreview();
    }

    // =========================================================================
    // KÉO THẢ, SẮP XẾP, THÊM & ẨN/HIỆN KHỐI TRANG CHỦ
    // =========================================================================
    var blockTypeLabels = {
        custom_cta: 'Banner Kêu Gọi Hành Động (CTA)',
        custom_features: 'Khối Cam Kết / Ưu Điểm Nổi Bật',
        custom_notice: 'Khối Thông Báo / Khuyến Mãi',
        custom_gallery: 'Khối Hình Ảnh / Showcase Chiến Thuật'
    };

    function renderBlocksList() {
        var $list = $('#dft-vb-blocks-list');
        $list.empty();
        var blocks = Array.isArray(state.dfh_home_blocks) ? state.dfh_home_blocks : [];

        blocks.forEach(function (blk, idx) {
            var isCustom = !blk.locked;
            var isOpen = !!expandedBlocks[blk.id];
            var $card = $('<div class="dft-vb-block-card" draggable="true"></div>')
                .attr('data-idx', idx)
                .toggleClass('is-hidden-block', !blk.visible);

            var $head = $('<div class="dft-vb-block-head"></div>');
            var $left = $('<div class="dft-vb-block-left"></div>');
            $left.append('<span class="dft-vb-drag-handle" title="Kéo thả để sắp xếp">⋮⋮</span>');
            $left.append($('<span class="dft-vb-block-name"></span>').text(blk.label || blk.type));

            var $acts = $('<div class="dft-vb-block-actions"></div>');
            $acts.append($('<button type="button" class="dft-vb-mini-btn dft-blk-up" title="Lên trên">↑</button>').prop('disabled', idx === 0));
            $acts.append($('<button type="button" class="dft-vb-mini-btn dft-blk-down" title="Xuống dưới">↓</button>').prop('disabled', idx === blocks.length - 1));
            $acts.append($('<button type="button" class="dft-vb-mini-btn dft-blk-toggle"></button>').text(blk.visible ? 'Hiện' : 'Đang ẩn'));
            if (isCustom) {
                $acts.append($('<button type="button" class="dft-vb-mini-btn dft-blk-edit"></button>').text(isOpen ? 'Đóng' : 'Sửa'));
                $acts.append('<button type="button" class="dft-vb-mini-btn is-danger dft-blk-del" title="Xóa khối">✕</button>');
            }

            $head.append($left).append($acts);
            $card.append($head);

            if (isCustom && isOpen) {
                var d = blk.data || {};
                var $ed = $('<div class="dft-vb-block-editor"></div>');
                $ed.append(makeBlockField('Nhãn nhỏ (Kicker)', 'kicker', d.kicker || '', 'text'));
                $ed.append(makeBlockField('Tiêu đề khối', 'title', d.title || '', 'text'));
                $ed.append(makeBlockField('Mô tả ngắn', 'desc', d.desc || '', 'textarea'));
                if (blk.type === 'custom_features') {
                    $ed.append(makeBlockField('Danh sách ưu điểm (mỗi dòng: Tiêu đề | Mô tả)', 'items_text', d.items_text || '', 'textarea'));
                }
                if (blk.type === 'custom_cta' || blk.type === 'custom_notice' || blk.type === 'custom_gallery') {
                    $ed.append(makeBlockField('Chữ trên nút bấm', 'btn_text', d.btn_text || '', 'text'));
                    $ed.append(makeBlockField('Liên kết nút (URL)', 'btn_url', d.btn_url || '', 'text'));
                }
                if (blk.type === 'custom_cta' || blk.type === 'custom_gallery') {
                    var $imgField = makeBlockField('URL Hình ảnh (hoặc chọn Media)', 'image_url', d.image_url || '', 'text');
                    var $pickBtn = $('<button type="button" class="dft-vb-btn dft-vb-btn-secondary dft-blk-pick-img" style="margin-top:4px;">🖼 Chọn ảnh từ Media Library</button>');
                    $imgField.append($pickBtn);
                    $ed.append($imgField);
                }
                $card.append($ed);
            }

            // Drag-and-Drop events
            $card.on('dragstart', function (e) {
                dragFromIdx = idx;
                $card.addClass('is-dragging');
                if (e.originalEvent && e.originalEvent.dataTransfer) {
                    e.originalEvent.dataTransfer.effectAllowed = 'move';
                }
            });
            $card.on('dragend', function () {
                dragFromIdx = null;
                $('.dft-vb-block-card').removeClass('is-dragging is-drag-over');
            });
            $card.on('dragover', function (e) {
                e.preventDefault();
                $card.addClass('is-drag-over');
            });
            $card.on('dragleave', function () {
                $card.removeClass('is-drag-over');
            });
            $card.on('drop', function (e) {
                e.preventDefault();
                $card.removeClass('is-drag-over');
                if (dragFromIdx === null || dragFromIdx === idx) return;
                pushUndoSnapshot();
                var moved = state.dfh_home_blocks.splice(dragFromIdx, 1)[0];
                state.dfh_home_blocks.splice(idx, 0, moved);
                renderBlocksList();
                postLivePreview();
            });

            $list.append($card);
        });
    }

    function makeBlockField(label, fieldName, value, type) {
        var $wrap = $('<label class="dft-vb-field"></label>');
        $wrap.append($('<span></span>').text(label));
        var $inp = type === 'textarea'
            ? $('<textarea rows="2"></textarea>')
            : $('<input type="text">');
        $inp.attr('data-blk-field', fieldName).val(value);
        $wrap.append($inp);
        return $wrap;
    }

    function syncBlockVisibilityFlags() {
        (state.dfh_home_blocks || []).forEach(function (b) {
            if (b.type === 'services') state.dfh_show_services = !!b.visible;
            if (b.type === 'packages') state.dfh_show_packages = !!b.visible;
            if (b.type === 'escorts') state.dfh_show_escorts = !!b.visible;
            if (b.type === 'news') state.dfh_show_news = !!b.visible;
        });
    }

    $(document).on('click', '.dft-blk-up', function () {
        var idx = parseInt($(this).closest('.dft-vb-block-card').attr('data-idx'), 10);
        if (idx <= 0) return;
        pushUndoSnapshot();
        var item = state.dfh_home_blocks.splice(idx, 1)[0];
        state.dfh_home_blocks.splice(idx - 1, 0, item);
        renderBlocksList();
        postLivePreview();
    });

    $(document).on('click', '.dft-blk-down', function () {
        var idx = parseInt($(this).closest('.dft-vb-block-card').attr('data-idx'), 10);
        if (idx >= state.dfh_home_blocks.length - 1) return;
        pushUndoSnapshot();
        var item = state.dfh_home_blocks.splice(idx, 1)[0];
        state.dfh_home_blocks.splice(idx + 1, 0, item);
        renderBlocksList();
        postLivePreview();
    });

    $(document).on('click', '.dft-blk-toggle', function () {
        var idx = parseInt($(this).closest('.dft-vb-block-card').attr('data-idx'), 10);
        pushUndoSnapshot();
        state.dfh_home_blocks[idx].visible = !state.dfh_home_blocks[idx].visible;
        syncBlockVisibilityFlags();
        renderBlocksList();
        postLivePreview();
    });

    $(document).on('click', '.dft-blk-edit', function () {
        var idx = parseInt($(this).closest('.dft-vb-block-card').attr('data-idx'), 10);
        var id = state.dfh_home_blocks[idx].id;
        expandedBlocks[id] = !expandedBlocks[id];
        renderBlocksList();
    });

    $(document).on('click', '.dft-blk-del', function () {
        var idx = parseInt($(this).closest('.dft-vb-block-card').attr('data-idx'), 10);
        if (!window.confirm('Xóa khối nội dung tùy chỉnh này?')) return;
        pushUndoSnapshot();
        state.dfh_home_blocks.splice(idx, 1);
        renderBlocksList();
        saveToServer('draft', true);
    });

    $(document).on('input change', '[data-blk-field]', function () {
        var $el = $(this);
        var idx = parseInt($el.closest('.dft-vb-block-card').attr('data-idx'), 10);
        var field = $el.attr('data-blk-field');
        if (!state.dfh_home_blocks[idx].data) state.dfh_home_blocks[idx].data = {};
        state.dfh_home_blocks[idx].data[field] = $el.val();
        hasUnsavedChanges = true;
        updateStatusUI();
    });

    $(document).on('click', '.dft-blk-pick-img', function () {
        var $card = $(this).closest('.dft-vb-block-card');
        var idx = parseInt($card.attr('data-idx'), 10);
        var frame = wp.media({ title: 'Chọn ảnh cho khối', button: { text: 'Sử dụng ảnh này' }, multiple: false });
        frame.on('select', function () {
            var att = frame.state().get('selection').first().toJSON();
            if (att && att.url) {
                pushUndoSnapshot();
                if (!state.dfh_home_blocks[idx].data) state.dfh_home_blocks[idx].data = {};
                state.dfh_home_blocks[idx].data.image_url = att.url;
                renderBlocksList();
                saveToServer('draft', true);
            }
        });
        frame.open();
    });

    $('#dft-vb-add-block-btn').on('click', function () {
        var type = $('#dft-vb-new-block-type').val();
        pushUndoSnapshot();
        var newId = type + '_' + Date.now().toString(36);
        var newBlock = {
            id: newId,
            type: type,
            label: blockTypeLabels[type] || 'Khối tùy chỉnh',
            visible: true,
            locked: false,
            data: {
                kicker: 'DELTA FORCE TAC-COM',
                title: blockTypeLabels[type] || 'Khối nội dung mới',
                desc: 'Chỉnh sửa nội dung trực tiếp trong bảng bên trái rồi bấm Lưu nháp hoặc Xuất bản.',
                btn_text: 'Đặt Lịch Ngay',
                btn_url: '',
                image_url: '',
                items_text: type === 'custom_features'
                    ? '100% Chơi sạch thủ công | Đội ngũ Hộ tống thực chiến không phần mềm gian lận.\nKhóa lịch 5 phút chống trùng | Đồng bộ thời gian thực theo giờ Việt Nam.\nHỗ trợ 24/7 & Trợ lý AI | Giải đáp tức thì mọi thắc mắc về dịch vụ.'
                    : ''
            }
        };
        state.dfh_home_blocks.push(newBlock);
        expandedBlocks[newId] = true;
        renderBlocksList();
        saveToServer('draft', true);
        showToast('Đã thêm khối mới! Đang cập nhật khung xem trước...', false);
    });

    // =========================================================================
    // LỊCH SỬ CHỈNH SỬA GIAO DIỆN
    // =========================================================================
    function renderHistoryList(items) {
        var $box = $('#dft-vb-history-list');
        $box.empty();
        if (!items || !items.length) {
            $box.append('<p class="dft-vb-hint">Chưa có mốc lịch sử nào. Lịch sử sẽ tự động được lưu mỗi khi bạn Xuất bản, Nhập JSON hoặc Khôi phục mặc định.</p>');
            return;
        }
        items.forEach(function (rev) {
            var $row = $('<div class="dft-vb-rev-item"></div>');
            var $meta = $('<div class="dft-vb-rev-meta"></div>');
            $meta.append($('<strong></strong>').text(rev.label || 'Bản lưu giao diện'));
            $meta.append($('<span></span>').text((rev.time || '') + ' · ' + (rev.user || 'Admin')));
            var $btn = $('<button type="button" class="dft-vb-btn dft-vb-btn-secondary dft-vb-restore-rev">Khôi phục</button>').attr('data-rev-id', rev.id);
            $row.append($meta).append($btn);
            $box.append($row);
        });
    }

    $(document).on('click', '.dft-vb-restore-rev', function () {
        var revId = $(this).attr('data-rev-id');
        if (!window.confirm('Khôi phục giao diện về mốc lịch sử này?')) return;
        $.post(VB.ajaxUrl, {
            action: 'dft_appearance_restore_history',
            nonce: VB.nonce,
            rev_id: revId
        }).done(function (res) {
            if (res && res.success) {
                state = deepClone(res.data.config);
                hasUnsavedChanges = false;
                bindInputsFromState();
                renderHistoryList(res.data.history || []);
                reloadPreviewIframe();
                showToast(res.data.message, false);
            } else {
                showToast((res && res.data && res.data.message) || 'Không thể khôi phục lịch sử.', true);
            }
        }).fail(function () {
            showToast('Lỗi kết nối khi khôi phục lịch sử.', true);
        });
    });

    // =========================================================================
    // LƯU NHÁP / XUẤT BẢN / HOÀN TÁC / LÀM LẠI / XUẤT-NHẬP JSON / RESET
    // =========================================================================
    function saveToServer(mode, reloadIframeAfter) {
        syncBlockVisibilityFlags();
        $.post(VB.ajaxUrl, {
            action: 'dft_appearance_save',
            nonce: VB.nonce,
            mode: mode,
            config_json: JSON.stringify(state)
        }).done(function (res) {
            if (res && res.success) {
                state = deepClone(res.data.config);
                hasUnsavedChanges = !!res.data.has_draft;
                updateStatusUI();
                if (res.data.history) {
                    renderHistoryList(res.data.history);
                }
                if (reloadIframeAfter) {
                    reloadPreviewIframe();
                } else {
                    postLivePreview();
                }
                showToast(res.data.message, false);
            } else {
                showToast((res && res.data && res.data.message) || 'Lưu thất bại.', true);
            }
        }).fail(function () {
            showToast('Lỗi kết nối máy chủ khi lưu cấu hình.', true);
        });
    }

    $('#dft-vb-save-draft').on('click', function () {
        saveToServer('draft', true);
    });

    $('#dft-vb-publish').on('click', function () {
        saveToServer('publish', true);
    });

    $('#dft-vb-undo').on('click', function () {
        if (!undoStack.length) return;
        redoStack.push(deepClone(state));
        state = undoStack.pop();
        hasUnsavedChanges = true;
        bindInputsFromState();
        showToast('Đã hoàn tác thao tác gần nhất.', false);
    });

    $('#dft-vb-redo').on('click', function () {
        if (!redoStack.length) return;
        undoStack.push(deepClone(state));
        state = redoStack.pop();
        hasUnsavedChanges = true;
        bindInputsFromState();
        showToast('Đã làm lại thao tác.', false);
    });

    $(document).on('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z' && !$(e.target).is('input,textarea')) {
            e.preventDefault();
            $('#dft-vb-undo').trigger('click');
        } else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'y' && !$(e.target).is('input,textarea')) {
            e.preventDefault();
            $('#dft-vb-redo').trigger('click');
        }
    });

    $('#dft-vb-reset-default').on('click', function () {
        if (!window.confirm('Khôi phục toàn bộ giao diện về mặc định Delta Force Tactical Gaming? (Bản hiện tại sẽ được tự động sao lưu vào Lịch sử.)')) {
            return;
        }
        $.post(VB.ajaxUrl, {
            action: 'dft_appearance_reset',
            nonce: VB.nonce
        }).done(function (res) {
            if (res && res.success) {
                state = deepClone(res.data.config);
                undoStack = [];
                redoStack = [];
                hasUnsavedChanges = false;
                bindInputsFromState();
                renderHistoryList(res.data.history || []);
                reloadPreviewIframe();
                showToast(res.data.message, false);
            }
        });
    });

    // Xuất JSON
    $('#dft-vb-export-json').on('click', function () {
        var payload = {
            product: 'Delta Force TAC-COM Appearance',
            exported_at: new Date().toISOString(),
            config: state
        };
        var blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json' });
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = 'delta-force-appearance-' + new Date().toISOString().slice(0, 10) + '.json';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
        showToast('Đã tải xuống tệp cấu hình giao diện JSON.', false);
    });

    // Nhập JSON
    $('#dft-vb-import-file').on('change', function () {
        var file = this.files && this.files[0];
        if (!file) return;
        var reader = new FileReader();
        reader.onload = function (ev) {
            var text = String(ev.target.result || '');
            var publishNow = window.confirm('Nhấn OK để NHẬP VÀ XUẤT BẢN NGAY, hoặc nhấn Cancel để nhập vào BẢN NHÁP xem trước trước khi xuất bản.');
            $.post(VB.ajaxUrl, {
                action: 'dft_appearance_import_json',
                nonce: VB.nonce,
                import_json: text,
                apply_mode: publishNow ? 'publish' : 'draft'
            }).done(function (res) {
                if (res && res.success) {
                    pushUndoSnapshot();
                    state = deepClone(res.data.config);
                    hasUnsavedChanges = !!res.data.has_draft;
                    bindInputsFromState();
                    if (res.data.history) renderHistoryList(res.data.history);
                    reloadPreviewIframe();
                    showToast(res.data.message, false);
                } else {
                    showToast((res && res.data && res.data.message) || 'Tệp JSON không hợp lệ.', true);
                }
            }).fail(function () {
                showToast('Lỗi kết nối khi nhập JSON.', true);
            });
        };
        reader.readAsText(file);
        this.value = '';
    });

    // =========================================================================
    // SỰ KIỆN INPUT THỜI GIAN THỰC + MEDIA LIBRARY + VIEWPORT + PAGE SWITCHER
    // =========================================================================
    var inputDebounce = null;
    $(document).on('input change', '[data-key]', function () {
        var $el = $(this);
        var key = $el.attr('data-key');
        var newVal = $el.is(':checkbox') ? $el.is(':checked') : $el.val();
        if (key === 'dfh_grid_cols' || key === 'dfh_card_gap' || key === 'dfh_header_height' || key === 'dfh_btn_radius') {
            newVal = parseInt(newVal, 10) || 0;
        }
        if (state[key] === newVal) return;

        clearTimeout(inputDebounce);
        if (!inputDebounce) {
            pushUndoSnapshot();
        }
        inputDebounce = setTimeout(function () { inputDebounce = null; }, 600);

        state[key] = newVal;
        hasUnsavedChanges = true;
        updateStatusUI();

        var $mediaBox = $el.closest('.dft-vb-media-box');
        if ($mediaBox.length) {
            var $img = $mediaBox.find('.dft-vb-media-thumb');
            if (newVal) $img.attr('src', newVal).show(); else $img.hide();
        }
        postLivePreview();
    });

    $(document).on('click', '.dft-vb-pick-media', function () {
        var $box = $(this).closest('.dft-vb-media-box');
        var key = $box.attr('data-media-key');
        var frame = wp.media({
            title: 'Chọn hình ảnh từ WordPress Media Library',
            button: { text: 'Sử dụng hình ảnh này' },
            multiple: false
        });
        frame.on('select', function () {
            var att = frame.state().get('selection').first().toJSON();
            if (att && att.url) {
                pushUndoSnapshot();
                state[key] = att.url;
                bindInputsFromState();
            }
        });
        frame.open();
    });

    $(document).on('click', '.dft-vb-clear-media', function () {
        var $box = $(this).closest('.dft-vb-media-box');
        var key = $box.attr('data-media-key');
        pushUndoSnapshot();
        state[key] = '';
        bindInputsFromState();
    });

    // Chuyển tab bên trái
    $('.dft-vb-tab').on('click', function () {
        var tab = $(this).attr('data-tab');
        $('.dft-vb-tab').removeClass('is-active');
        $(this).addClass('is-active');
        $('.dft-vb-panel').removeClass('is-active');
        $('.dft-vb-panel[data-panel="' + tab + '"]').addClass('is-active');
    });

    // Chuyển thiết bị Desktop / Tablet / Mobile
    $('.dft-vb-dev-btn').on('click', function () {
        var dev = $(this).attr('data-device');
        $('.dft-vb-dev-btn').removeClass('is-active');
        $(this).addClass('is-active');
        var $shell = $('#dft-vb-viewport-shell');
        $shell.removeClass('is-desktop is-tablet is-mobile').addClass('is-' + dev);
        var lblMap = {
            desktop: 'Xem trước trực tiếp · Máy tính (100%)',
            tablet: 'Xem trước trực tiếp · Máy tính bảng (768px)',
            mobile: 'Xem trước trực tiếp · Điện thoại (390px)'
        };
        $('#dft-vb-viewport-label').text(lblMap[dev] || lblMap.desktop);
    });

    // Chuyển trang xem trước
    function loadPreviewPage(idx) {
        activePageIdx = idx;
        var pages = VB.previewPages || [];
        var p = pages[idx] || pages[0];
        if (!p) return;
        $iframe.attr('src', p.url);
        $('#dft-vb-open-live').attr('href', p.url.split('?')[0]);
    }

    function reloadPreviewIframe() {
        var pages = VB.previewPages || [];
        var p = pages[activePageIdx] || pages[0];
        if (!p) return;
        var sep = p.url.indexOf('?') === -1 ? '?' : '&';
        $iframe.attr('src', p.url + sep + '_ts=' + Date.now());
    }

    (VB.previewPages || []).forEach(function (p, i) {
        $pageSelect.append($('<option></option>').val(i).text(p.label));
    });
    $pageSelect.on('change', function () {
        loadPreviewPage(parseInt($(this).val(), 10) || 0);
    });
    $('#dft-vb-reload-preview').on('click', reloadPreviewIframe);
    $iframe.on('load', function () {
        postLivePreview();
    });

    // Khởi chạy
    bindInputsFromState();
    renderHistoryList(VB.history || []);
    loadPreviewPage(0);
})(jQuery);
