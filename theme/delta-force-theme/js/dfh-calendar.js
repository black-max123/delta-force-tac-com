/* Delta Force TAC-COM — Windows 11-Style Calendar Picker & Real-Time 5s Polling Engine */
(function () {
  'use strict';

  const MONTHS_VI = [
    'Tháng 1', 'Tháng 2', 'Tháng 3', 'Tháng 4', 'Tháng 5', 'Tháng 6',
    'Tháng 7', 'Tháng 8', 'Tháng 9', 'Tháng 10', 'Tháng 11', 'Tháng 12'
  ];
  const WEEKDAYS_VI = ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];

  function pad2(n) {
    return String(n).padStart(2, '0');
  }

  function fmtDate(y, m, d) {
    return y + '-' + pad2(m) + '-' + pad2(d);
  }

  function fmtMinute(m) {
    const clamped = Math.max(0, Math.min(1440, m));
    return pad2(Math.floor(clamped / 60)) + ':' + pad2(clamped % 60);
  }

  function fmtVnd(amount) {
    const n = Math.max(0, parseInt(amount || 0, 10));
    return n.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.') + '₫';
  }

  function createWin11Calendar(container, opts) {
    const todayStr = opts.today || fmtDate(new Date().getFullYear(), new Date().getMonth() + 1, new Date().getDate());
    let selectedStr = opts.initialDate && opts.initialDate >= todayStr ? opts.initialDate : todayStr;
    const initParts = selectedStr.split('-').map(Number);
    let viewYear = initParts[0];
    let viewMonth = initParts[1]; // 1..12
    let monthDaysMeta = {};

    function render() {
      const firstDow = new Date(viewYear, viewMonth - 1, 1).getDay(); // 0=Sun..6=Sat
      const mondayOffset = (firstDow + 6) % 7; // 0=Mon..6=Sun
      const daysInMonth = new Date(viewYear, viewMonth, 0).getDate();
      const todayParts = todayStr.split('-').map(Number);
      const minYear = todayParts[0];
      const maxYear = minYear + 2;

      let monthOpts = '';
      for (let m = 1; m <= 12; m++) {
        monthOpts += '<option value="' + m + '"' + (m === viewMonth ? ' selected' : '') + '>' + MONTHS_VI[m - 1] + '</option>';
      }
      let yearOpts = '';
      for (let y = minYear; y <= maxYear; y++) {
        yearOpts += '<option value="' + y + '"' + (y === viewYear ? ' selected' : '') + '>' + y + '</option>';
      }

      const prevDisabled = (viewYear < minYear || (viewYear === minYear && viewMonth <= todayParts[1])) && !opts.allowPast;

      let html = '<div class="dfh-cal-header">';
      html += '<div class="dfh-cal-nav-group">';
      html += '<select class="dfh-cal-select" data-cal-month aria-label="Chọn tháng">' + monthOpts + '</select>';
      html += '<select class="dfh-cal-select" data-cal-year aria-label="Chọn năm">' + yearOpts + '</select>';
      html += '</div>';
      html += '<div class="dfh-cal-nav-group">';
      html += '<button type="button" class="dfh-cal-btn" data-cal-prev' + (prevDisabled ? ' disabled' : '') + ' title="Tháng trước">◀</button>';
      html += '<button type="button" class="dfh-cal-btn" data-cal-today title="Về hôm nay">Hôm nay</button>';
      html += '<button type="button" class="dfh-cal-btn" data-cal-next title="Tháng sau">▶</button>';
      html += '</div></div>';

      html += '<div class="dfh-cal-weekdays">';
      WEEKDAYS_VI.forEach(function (wd) {
        html += '<div class="dfh-cal-weekday">' + wd + '</div>';
      });
      html += '</div><div class="dfh-cal-days">';

      for (let i = 0; i < mondayOffset; i++) {
        html += '<div class="dfh-cal-day is-empty"></div>';
      }

      for (let d = 1; d <= daysInMonth; d++) {
        const ds = fmtDate(viewYear, viewMonth, d);
        const isPast = !opts.allowPast && ds < todayStr;
        const isToday = ds === todayStr;
        const isSelected = ds === selectedStr;
        const meta = monthDaysMeta[ds] || null;
        let cls = 'dfh-cal-day';
        if (isPast) cls += ' is-past';
        if (isToday) cls += ' is-today';
        if (isSelected) cls += ' is-selected';
        html += '<button type="button" class="' + cls + '" data-cal-date="' + ds + '"' + (isPast ? ' disabled' : '') + '>';
        html += '<span>' + d + '</span>';
        if (!isPast && meta && meta.has_availability) {
          html += '<span class="dfh-cal-dot" title="Có lịch trống"></span>';
        }
        html += '</button>';
      }
      html += '</div>';
      container.innerHTML = html;

      container.querySelector('[data-cal-month]').addEventListener('change', function (e) {
        viewMonth = parseInt(e.target.value, 10);
        loadMonthSummary();
      });
      container.querySelector('[data-cal-year]').addEventListener('change', function (e) {
        viewYear = parseInt(e.target.value, 10);
        loadMonthSummary();
      });
      container.querySelector('[data-cal-prev]').addEventListener('click', function () {
        viewMonth -= 1;
        if (viewMonth < 1) { viewMonth = 12; viewYear -= 1; }
        loadMonthSummary();
      });
      container.querySelector('[data-cal-next]').addEventListener('click', function () {
        viewMonth += 1;
        if (viewMonth > 12) { viewMonth = 1; viewYear += 1; }
        loadMonthSummary();
      });
      container.querySelector('[data-cal-today]').addEventListener('click', function () {
        const tp = todayStr.split('-').map(Number);
        viewYear = tp[0];
        viewMonth = tp[1];
        selectedStr = todayStr;
        if (opts.onSelect) opts.onSelect(selectedStr);
        loadMonthSummary();
      });
      container.querySelectorAll('[data-cal-date]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          if (btn.disabled) return;
          selectedStr = btn.dataset.calDate;
          render();
          if (opts.onSelect) opts.onSelect(selectedStr);
        });
      });
    }

    function loadMonthSummary() {
      render();
      if (!opts.monthSummaryUrl) return;
      const params = opts.getMonthParams ? opts.getMonthParams(viewYear, viewMonth) : ('year=' + viewYear + '&month=' + viewMonth);
      fetch(opts.monthSummaryUrl + '?' + params, { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) {
          if (d && d.ok && d.days) {
            monthDaysMeta = d.days;
            render();
          }
        })
        .catch(function () {});
    }

    loadMonthSummary();

    return {
      getSelectedDate: function () { return selectedStr; },
      refreshMonth: loadMonthSummary
    };
  }

  function initBookingCalendar(root) {
    const slotsEndpoint = root.dataset.slotsUrl || '';
    const monthEndpoint = root.dataset.monthUrl || '';
    const todayStr = root.dataset.today || '';
    const calEl = root.querySelector('[data-dfh-win11-cal]');
    const gridEl = root.querySelector('[data-dfh-slot-grid]');
    const form = root.closest('form');
    if (!calEl || !gridEl || !form) return;

    const dateInput = form.querySelector('input[name="work_date"]');
    const startInput = form.querySelector('input[name="start_minute"]');
    const pkgSelect = form.querySelector('select[name="package_id"]');
    const durInput = form.querySelector('input[name="duration_hours"]');
    const qtyInput = form.querySelector('input[name="item_qty"]');
    const couponInput = form.querySelector('input[name="coupon_code"]');
    const submitBtn = form.querySelector('[data-dfh-submit-booking]');
    const summaryRangeEl = root.querySelector('[data-dfh-selected-range]');
    const warningEl = root.querySelector('[data-dfh-cal-warning]');
    const syncStatusEl = root.querySelector('[data-dfh-sync-status]');
    const priceBaseEl = root.querySelector('[data-dfh-price-base]');
    const priceVipEl = root.querySelector('[data-dfh-price-vip]');
    const priceDiscEl = root.querySelector('[data-dfh-price-disc]');
    const priceTotalEl = root.querySelector('[data-dfh-price-total]');
    const couponMsgEl = root.querySelector('[data-dfh-coupon-msg]');

    let selectedStart = startInput && startInput.value !== '' ? parseInt(startInput.value, 10) : -1;
    let lastSlotsData = null;

    function getDesignatedIds() {
      const ids = [];
      form.querySelectorAll('input[name="designated_escorts[]"]:checked').forEach(function (cb) {
        ids.push(cb.value);
      });
      return ids;
    }

    function showWarning(msg) {
      if (!warningEl) return;
      if (!msg) {
        warningEl.classList.add('hidden');
        warningEl.textContent = '';
      } else {
        warningEl.classList.remove('hidden');
        warningEl.textContent = msg;
      }
    }

    function updateSelectionUI() {
      const dur = Math.max(1, Math.min(8, parseInt(durInput ? durInput.value : '2', 10) || 2));
      const durMins = dur * 60;
      const slots = (lastSlotsData && lastSlotsData.slots) ? lastSlotsData.slots : [];
      const reqEscorts = lastSlotsData ? parseInt(lastSlotsData.required_escorts || 0, 10) : 1;

      if (reqEscorts === 0) {
        if (startInput) startInput.value = '0';
        if (summaryRangeEl) summaryRangeEl.textContent = 'Gói không yêu cầu khung giờ cố định';
        if (submitBtn) submitBtn.disabled = false;
        showWarning('');
        return;
      }

      // Kiểm tra lại khung giờ đang chọn còn hợp lệ xuyên suốt thời lượng không
      let validSelected = false;
      if (selectedStart >= 0) {
        const startSlot = slots.find(function (sl) { return sl.start_minute === selectedStart; });
        if (startSlot && startSlot.selectable && startSlot.can_start_duration) {
          validSelected = true;
        }
      }

      if (!validSelected && selectedStart >= 0) {
        selectedStart = -1;
        showWarning('Khung giờ bạn vừa chọn không còn đủ Hộ tống liên tiếp cho ' + dur + ' giờ (đã có khách khác giữ/đặt hoặc vượt quá 24:00). Vui lòng chọn khung giờ Xanh lá khác.');
      }

      const endMin = selectedStart >= 0 ? (selectedStart + durMins) : -1;
      gridEl.querySelectorAll('[data-slot-start]').forEach(function (btn) {
        const s = parseInt(btn.dataset.slotStart, 10);
        const e = parseInt(btn.dataset.slotEnd, 10);
        if (validSelected && s >= selectedStart && e <= endMin) {
          btn.classList.add('dfh-slot-blue');
        } else {
          btn.classList.remove('dfh-slot-blue');
        }
      });

      if (startInput) startInput.value = validSelected ? String(selectedStart) : '';
      if (summaryRangeEl) {
        summaryRangeEl.textContent = validSelected
          ? ((dateInput ? dateInput.value : '') + ' · ' + fmtMinute(selectedStart) + ' - ' + fmtMinute(endMin) + ' (' + dur + ' giờ)')
          : 'Chưa chọn khung giờ khả dụng';
      }
      if (submitBtn) submitBtn.disabled = !validSelected;
    }

    function escHtml(str) {
      return String(str == null ? '' : str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    }

    function renderSlots(data) {
      lastSlotsData = data;
      const slots = data.slots || [];
      let html = '';
      slots.forEach(function (sl) {
        let cls = 'dfh-slot-btn ';
        if (sl.status === 'available') {
          cls += 'dfh-slot-green' + (!sl.can_start_duration ? ' is-short-range' : '');
        } else if (sl.status === 'held') {
          cls += 'dfh-slot-yellow';
        } else if (sl.status === 'booked') {
          cls += 'dfh-slot-red';
        } else {
          cls += 'dfh-slot-gray';
        }
        const disabledAttr = sl.selectable ? '' : ' disabled';
        const availText = sl.status === 'available'
          ? (parseInt(sl.available_escorts, 10) + ' HT trống' + (!sl.can_start_duration ? ' (không đủ chuỗi)' : ''))
          : sl.status_label;
        html += '<button type="button" class="' + cls + '" data-slot-start="' + parseInt(sl.start_minute, 10) + '" data-slot-end="' + parseInt(sl.end_minute, 10) + '"' + disabledAttr + '>';
        html += '<span class="dfh-slot-time">' + escHtml(sl.label) + '</span>';
        html += '<span class="dfh-slot-meta">' + escHtml(availText) + '</span>';
        html += '</button>';
      });
      gridEl.innerHTML = html;

      gridEl.querySelectorAll('[data-slot-start]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          const s = parseInt(btn.dataset.slotStart, 10);
          const slotObj = slots.find(function (x) { return x.start_minute === s; });
          if (!slotObj || !slotObj.selectable) return;
          if (!slotObj.can_start_duration) {
            const dur = parseInt(durInput ? durInput.value : '2', 10) || 2;
            showWarning('Không thể bắt đầu lúc ' + slotObj.start_label + ' cho thời lượng ' + dur + ' giờ vì không có cùng Hộ tống/nhóm Hộ tống trống liên tiếp đến ' + fmtMinute(s + dur * 60) + '.');
            return;
          }
          showWarning('');
          selectedStart = s;
          updateSelectionUI();
        });
      });

      if (data.pricing) {
        if (priceBaseEl) priceBaseEl.textContent = fmtVnd(data.pricing.subtotal_vnd);
        if (priceVipEl) priceVipEl.textContent = '+' + fmtVnd(data.pricing.surcharge_vnd);
        if (priceDiscEl) priceDiscEl.textContent = '-' + fmtVnd(data.pricing.discount_vnd);
        if (priceTotalEl) priceTotalEl.textContent = fmtVnd(data.pricing.total_vnd);
        if (couponMsgEl) {
          couponMsgEl.textContent = data.pricing.coupon_message || '';
          couponMsgEl.className = 'text-xs mt-1 ' + (data.pricing.coupon_valid ? 'text-primary' : 'text-error');
        }
      }

      if (syncStatusEl) {
        syncStatusEl.textContent = 'Đồng bộ lúc ' + (data.server_time || '') + ' (Giờ Việt Nam · tự làm mới mỗi 5 giây)';
      }

      updateSelectionUI();
    }

    function fetchSlots() {
      const d = dateInput ? dateInput.value : todayStr;
      const pkg = pkgSelect ? pkgSelect.value : '0';
      const dur = durInput ? durInput.value : '2';
      const qty = qtyInput ? qtyInput.value : '1';
      const cpn = couponInput ? couponInput.value.trim() : '';
      const desig = getDesignatedIds().join(',');

      const qs = new URLSearchParams({
        date: d,
        package_id: pkg,
        duration: dur,
        item_qty: qty,
        coupon: cpn,
        designated: desig
      });

      fetch(slotsEndpoint + '?' + qs.toString(), { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (data) {
          if (data && data.ok) {
            renderSlots(data);
          }
        })
        .catch(function () {});
    }

    const cal = createWin11Calendar(calEl, {
      today: todayStr,
      initialDate: dateInput ? dateInput.value : todayStr,
      allowPast: false,
      monthSummaryUrl: monthEndpoint,
      getMonthParams: function (y, m) {
        return new URLSearchParams({
          year: String(y),
          month: String(m),
          package_id: pkgSelect ? pkgSelect.value : '0',
          designated: getDesignatedIds().join(',')
        }).toString();
      },
      onSelect: function (ds) {
        if (dateInput) dateInput.value = ds;
        selectedStart = -1;
        showWarning('');
        fetchSlots();
      }
    });

    if (pkgSelect) pkgSelect.addEventListener('change', function () { selectedStart = -1; cal.refreshMonth(); fetchSlots(); });
    if (durInput) durInput.addEventListener('change', function () { fetchSlots(); });
    if (qtyInput) qtyInput.addEventListener('change', function () { fetchSlots(); });
    if (couponInput) {
      let cpnTimer = null;
      couponInput.addEventListener('input', function () {
        clearTimeout(cpnTimer);
        cpnTimer = setTimeout(fetchSlots, 350);
      });
    }
    form.querySelectorAll('input[name="designated_escorts[]"]').forEach(function (cb) {
      cb.addEventListener('change', function () { selectedStart = -1; cal.refreshMonth(); fetchSlots(); });
    });

    form.addEventListener('submit', function (e) {
      const reqEscorts = lastSlotsData ? parseInt(lastSlotsData.required_escorts || 0, 10) : 1;
      if (reqEscorts > 0 && (!startInput || startInput.value === '')) {
        e.preventDefault();
        showWarning('Vui lòng chọn khung giờ Xanh lá khả dụng trên bảng thời gian trước khi giữ lịch.');
      }
    });

    fetchSlots();
    // Tự động đồng bộ trạng thái khung giờ mỗi 5 giây (tạm dừng khi tab ẩn)
    setInterval(function () {
      if (!document.hidden) {
        fetchSlots();
      }
    }, 5000);
  }

  function initEscortCalendar(root) {
    const endpoint = root.dataset.escortCalUrl || '';
    const nonce = root.dataset.restNonce || '';
    const todayStr = root.dataset.today || '';
    const calEl = root.querySelector('[data-dfh-esc-win11-cal]');
    const gridEl = root.querySelector('[data-dfh-esc-timeline]');
    const dateLabelEl = root.querySelector('[data-dfh-esc-date-label]');
    const dateFormInput = document.querySelector('[data-dfh-esc-work-date]');
    if (!calEl || !gridEl) return;

    let currentDate = todayStr;

    function loadDay(ds) {
      currentDate = ds;
      if (dateLabelEl) dateLabelEl.textContent = ds;
      if (dateFormInput && ds >= todayStr) dateFormInput.value = ds;
      fetch(endpoint + '?date=' + encodeURIComponent(ds), {
        headers: { 'X-WP-Nonce': nonce },
        credentials: 'same-origin'
      })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (data) {
          if (!data || !data.ok) return;
          let html = '';
          (data.grid || []).forEach(function (sl) {
            let cls = 'dfh-slot-btn ';
            if (sl.status === 'free') cls += 'dfh-slot-green';
            else if (sl.status === 'held') cls += 'dfh-slot-yellow';
            else if (sl.status === 'booked') cls += 'dfh-slot-red';
            else cls += 'dfh-slot-gray';
            html += '<div class="' + cls + '" style="cursor:default;"><span class="dfh-slot-time">' + sl.label + '</span><span class="dfh-slot-meta">' + sl.tag + '</span></div>';
          });
          gridEl.innerHTML = html;
        })
        .catch(function () {});
    }

    createWin11Calendar(calEl, {
      today: todayStr,
      initialDate: todayStr,
      allowPast: true,
      onSelect: loadDay
    });

    loadDay(todayStr);
    setInterval(function () {
      if (!document.hidden) loadDay(currentDate);
    }, 10000);
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-dfh-booking-calendar]').forEach(initBookingCalendar);
    document.querySelectorAll('[data-dfh-escort-calendar]').forEach(initEscortCalendar);
  });
})();
