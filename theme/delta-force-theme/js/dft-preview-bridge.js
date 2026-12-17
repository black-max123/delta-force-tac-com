(function () {
    'use strict';

    var styleEl = null;

    function ensureStyleEl() {
        if (!styleEl) {
            styleEl = document.createElement('style');
            styleEl.id = 'dft-live-preview-css';
            document.head.appendChild(styleEl);
        }
        return styleEl;
    }

    function applyConfig(cfg, defaultLogo) {
        if (!cfg || typeof cfg !== 'object') return;

        // 1. Dark / Light Mode
        var mode = cfg.dfh_theme_mode === 'light' ? 'light' : 'dark';
        document.documentElement.classList.toggle('light', mode === 'light');
        document.documentElement.classList.toggle('dark', mode !== 'light');

        // 2. Runtime CSS (Màu sắc, Nút, Bo góc, Font, Khoảng cách, Số cột, Header)
        var primary = cfg.dfh_primary_color || '#9ee939';
        var accent = cfg.dfh_primary_container || '#84cc16';
        var bg = cfg.dfh_bg_color || '#0b0e14';
        var txt = cfg.dfh_text_color || '#e1e2eb';
        var btnBg = cfg.dfh_btn_primary_bg || accent;
        var btnTxt = cfg.dfh_btn_primary_text || '#0b0e14';
        var btnSec = cfg.dfh_btn_secondary_bg || '#1c222b';
        var radius = parseInt(cfg.dfh_btn_radius || 0, 10);
        var gap = parseInt(cfg.dfh_card_gap || 20, 10);
        var cols = parseInt(cfg.dfh_grid_cols || 3, 10);
        var hFont = cfg.dfh_headline_font || 'Space Grotesk';
        var bFont = cfg.dfh_body_font || 'Be Vietnam Pro';
        var hdrH = parseInt(cfg.dfh_header_height || 80, 10);
        var hdrPos = cfg.dfh_header_sticky === false ? 'relative' : 'fixed';

        var lightExtra = '';
        if (mode === 'light') {
            var lBg = bg === '#0b0e14' ? '#f4f6f9' : bg;
            var lTxt = txt === '#e1e2eb' ? '#0f172a' : txt;
            lightExtra = 'html.light{--color-background:' + lBg + ';--color-surface-container-lowest:' + lBg + ';--color-on-surface:' + lTxt + ';--color-surface-container:#fff;--color-surface-container-low:#f8fafc;}html.light body{background:' + lBg + '!important;color:' + lTxt + '!important;}';
        }

        ensureStyleEl().textContent =
            ':root{' +
            '--df-primary:' + primary + ';--color-primary:' + primary + ';' +
            '--df-primary-container:' + accent + ';--color-primary-container:' + accent + ';' +
            '--df-bg-base:' + bg + ';--color-background:' + bg + ';--color-surface-container-lowest:' + bg + ';' +
            '--df-text-primary:' + txt + ';--color-on-surface:' + txt + ';' +
            '--df-btn-primary-bg:' + btnBg + ';--df-btn-primary-text:' + btnTxt + ';--df-btn-secondary-bg:' + btnSec + ';' +
            '--df-card-gap:' + gap + 'px;--df-grid-cols:' + cols + ';' +
            '--font-sans:"' + bFont + '",sans-serif;--font-headline-xl:"' + hFont + '",sans-serif;--font-headline-lg:"' + hFont + '",sans-serif;--font-headline-md:"' + hFont + '",sans-serif;--font-headline-sm:"' + hFont + '",sans-serif;' +
            '}' +
            'body{font-family:"' + bFont + '",sans-serif;' + (mode === 'dark' ? 'background:' + bg + ';color:' + txt + ';' : '') + '}' +
            '.tactical-btn-primary{background-color:' + btnBg + '!important;color:' + btnTxt + '!important;border-radius:' + radius + 'px!important;}' +
            '.tactical-btn-secondary{background-color:' + btnSec + '!important;border-radius:' + radius + 'px!important;}' +
            '.tactical-btn-ghost{border-radius:' + radius + 'px!important;}' +
            '.dfh-site-header{position:' + hdrPos + '!important;}' +
            '.dfh-site-header > div{height:' + hdrH + 'px!important;}' +
            lightExtra;

        // 3. Cập nhật văn bản trực tiếp trên DOM theo [data-dft-edit="key"]
        document.querySelectorAll('[data-dft-edit]').forEach(function (el) {
            var key = el.getAttribute('data-dft-edit');
            if (key && Object.prototype.hasOwnProperty.call(cfg, key)) {
                var val = String(cfg[key] || '');
                if (val !== '' || el.getAttribute('data-dft-allow-empty') === '1') {
                    el.textContent = val;
                    el.style.display = val === '' ? 'none' : '';
                }
            }
        });

        // 4. Cập nhật hình ảnh trực tiếp trên DOM theo [data-dft-img="key"]
        document.querySelectorAll('[data-dft-img]').forEach(function (el) {
            var key = el.getAttribute('data-dft-img');
            if (key && Object.prototype.hasOwnProperty.call(cfg, key)) {
                var src = String(cfg[key] || '').trim();
                if (!src && key === 'dfh_header_logo' && defaultLogo) {
                    src = defaultLogo;
                }
                if (src) {
                    el.setAttribute('src', src);
                }
            }
        });

        // 5. Ẩn / Hiện các phần tử theo [data-dft-toggle="key"]
        document.querySelectorAll('[data-dft-toggle]').forEach(function (el) {
            var key = el.getAttribute('data-dft-toggle');
            if (key && Object.prototype.hasOwnProperty.call(cfg, key)) {
                el.style.display = cfg[key] ? '' : 'none';
            }
        });

        // 6. Sắp xếp lại & Ẩn/Hiện các khối Trang chủ theo [data-dft-block]
        var blocksRoot = document.getElementById('dft-home-blocks-root');
        if (blocksRoot && Array.isArray(cfg.dfh_home_blocks)) {
            cfg.dfh_home_blocks.forEach(function (blk) {
                var node = blocksRoot.querySelector('[data-dft-block="' + blk.id + '"]');
                if (node) {
                    node.style.display = blk.visible ? '' : 'none';
                    blocksRoot.appendChild(node);
                }
            });
        }
    }

    window.addEventListener('message', function (ev) {
        if (ev.origin !== window.location.origin) return;
        if (ev.data && ev.data.type === 'DFT_PREVIEW_UPDATE') {
            applyConfig(ev.data.config, ev.data.defaultLogo);
        }
    });
})();
