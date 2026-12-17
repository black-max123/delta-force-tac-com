(function ($) {
    'use strict';

    if (typeof window.DFTGIMVisual === 'undefined') {
        return;
    }

    var CFG = window.DFTGIMVisual;
    var activeEl = null;
    var activeAttId = 0;

    document.body.classList.add('dft-gim-visual-active');

    function showMsg(txt, isErr) {
        var $m = $('#dft-gim-vmsg');
        $m.toggleClass('is-err', !!isErr).text(txt).show();
    }

    function inferSlotFromImg(imgEl) {
        var slot = imgEl.getAttribute('data-dft-gim-slot') || '';
        var dftImg = imgEl.getAttribute('data-dft-img') || '';
        var srcKey = imgEl.getAttribute('data-dft-gim-src') || '';
        var curSrc = imgEl.getAttribute('src') || '';
        if (!slot && dftImg) {
            slot = 'theme:' + dftImg;
        }
        if (!srcKey && curSrc) {
            if (CFG.themeAssetsUri && curSrc.indexOf(CFG.themeAssetsUri) === 0) {
                srcKey = curSrc.slice(CFG.themeAssetsUri.length).replace(/\?.*$/, '');
            } else {
                srcKey = curSrc.replace(/\?.*$/, '');
            }
        }
        if (!slot && srcKey) {
            slot = 'asset:' + srcKey;
        }
        return { slotId: slot, sourceKey: srcKey, currentSrc: curSrc };
    }

    // Nhấp trực tiếp vào bất kỳ thẻ <img> nào trên trang để mở trình thay ảnh nhanh
    document.addEventListener('click', function (ev) {
        var img = ev.target && ev.target.closest ? ev.target.closest('img') : null;
        if (!img || img.closest('#dft-gim-vmodal') || img.closest('#dft-gim-vbar') || img.closest('.media-modal')) {
            return;
        }
        ev.preventDefault();
        ev.stopPropagation();

        activeEl = img;
        activeAttId = 0;
        var info = inferSlotFromImg(img);
        $('#dft-gim-vimg').attr('src', info.currentSrc);
        $('#dft-gim-vurl').val(info.currentSrc);
        $('#dft-gim-valt').val(img.getAttribute('alt') || '');
        $('#dft-gim-vpos').val(img.style.objectPosition || '50% 50%');
        $('#dft-gim-vscope').val(info.slotId.indexOf('asset:') === 0 ? 'global' : 'slot');
        $('#dft-gim-vmeta').html(
            '<div><strong>Mã vị trí:</strong> ' + $('<div>').text(info.slotId).html() + '</div>' +
            '<div><strong>Kích thước hiển thị:</strong> ' + (img.naturalWidth || img.width) + ' × ' + (img.naturalHeight || img.height) + ' px</div>'
        );
        $('#dft-gim-vmsg').hide();
        $('#dft-gim-vmodal').fadeIn(140).attr('aria-hidden', 'false');
    }, true);

    $('#dft-gim-vclose').on('click', function () {
        $('#dft-gim-vmodal').fadeOut(140).attr('aria-hidden', 'true');
    });

    $('#dft-gim-vurl').on('input', function () {
        var u = String($(this).val() || '').trim();
        if (u) $('#dft-gim-vimg').attr('src', u);
    });

    $('#dft-gim-vpick').on('click', function () {
        if (typeof wp === 'undefined' || !wp.media) {
            showMsg('Không tải được WordPress Media Library.', true);
            return;
        }
        var frame = wp.media({
            title: 'Chọn hình ảnh mới từ WordPress Media Library',
            button: { text: 'Chọn ảnh này' },
            multiple: false
        });
        frame.on('select', function () {
            var att = frame.state().get('selection').first().toJSON();
            if (!att || !att.url) return;
            activeAttId = att.id || 0;
            $('#dft-gim-vurl').val(att.url);
            $('#dft-gim-vimg').attr('src', att.url);
            if (att.alt && !$('#dft-gim-valt').val()) {
                $('#dft-gim-valt').val(att.alt);
            }
        });
        frame.open();
    });

    $('#dft-gim-vfile').on('change', function () {
        var file = this.files && this.files[0];
        if (!file) return;
        var fd = new FormData();
        fd.append('action', 'dft_gim_upload');
        fd.append('nonce', CFG.nonce);
        fd.append('image_file', file);
        fd.append('alt', $('#dft-gim-valt').val() || '');
        showMsg('Đang tải ảnh lên Media Library...', false);

        $.ajax({
            url: CFG.ajaxUrl,
            type: 'POST',
            data: fd,
            processData: false,
            contentType: false
        }).done(function (res) {
            if (res && res.success) {
                activeAttId = res.data.attachment_id || 0;
                $('#dft-gim-vurl').val(res.data.url);
                $('#dft-gim-vimg').attr('src', res.data.url);
                showMsg(res.data.message || 'Đã tải ảnh thành công! Bấm Lưu thay đổi để áp dụng.', false);
            } else {
                showMsg((res && res.data && res.data.message) || 'Tải ảnh thất bại.', true);
            }
        });
        this.value = '';
    });

    $('#dft-gim-vsave').on('click', function () {
        if (!activeEl) return;
        var info = inferSlotFromImg(activeEl);
        var newUrl = String($('#dft-gim-vurl').val() || '').trim();
        var newAlt = String($('#dft-gim-valt').val() || '').trim();
        var newPos = String($('#dft-gim-vpos').val() || '50% 50%');
        var scope = String($('#dft-gim-vscope').val() || 'slot');

        $.post(CFG.ajaxUrl, {
            action: 'dft_gim_replace',
            nonce: CFG.nonce,
            slot_id: info.slotId,
            slot_name: newAlt || info.slotId,
            scope: scope,
            attachment_id: activeAttId,
            image_url: newUrl,
            alt: newAlt,
            object_position: newPos,
            source_key: info.sourceKey,
            old_url: info.currentSrc
        }).done(function (res) {
            if (res && res.success) {
                // Cập nhật DOM ngay lập tức để Admin thấy kết quả trực tiếp
                if (scope === 'global') {
                    document.querySelectorAll('img').forEach(function (el) {
                        var m = inferSlotFromImg(el);
                        if (m.sourceKey === info.sourceKey || el === activeEl) {
                            el.setAttribute('src', newUrl);
                            el.removeAttribute('srcset');
                            if (newAlt) el.setAttribute('alt', newAlt);
                            el.style.objectPosition = newPos;
                        }
                    });
                } else {
                    activeEl.setAttribute('src', newUrl);
                    activeEl.removeAttribute('srcset');
                    if (newAlt) activeEl.setAttribute('alt', newAlt);
                    activeEl.style.objectPosition = newPos;
                }
                showMsg(res.data.message || 'Đã lưu thay đổi thành công!', false);
                setTimeout(function () { $('#dft-gim-vmodal').fadeOut(160); }, 700);
            } else {
                showMsg((res && res.data && res.data.message) || 'Không thể lưu thay đổi.', true);
            }
        });
    });

    $('#dft-gim-vrestore').on('click', function () {
        if (!activeEl || !window.confirm('Khôi phục ảnh mặc định cho vị trí này?')) return;
        var info = inferSlotFromImg(activeEl);
        $.post(CFG.ajaxUrl, {
            action: 'dft_gim_restore_slot',
            nonce: CFG.nonce,
            slot_id: info.slotId,
            slot_name: info.slotId
        }).done(function (res) {
            if (res && res.success) {
                showMsg('Đã khôi phục mặc định! Đang tải lại trang để hiển thị ảnh gốc...', false);
                setTimeout(function () { window.location.reload(); }, 600);
            }
        });
    });
})(jQuery);
