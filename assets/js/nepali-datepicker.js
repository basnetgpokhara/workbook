/* Nepali (Bikram Sambat) date-picker — dependency-free.
 * Uses window.__NepaliCalendar emitted by PHP (includes/nepali_date.php -> nepali_js_data()).
 * A Nepali picker wrapper (.nepali-date) holds:
 *   .ndp-ad       hidden/actual AD 'Y-m-d' input (carries the form's name=...)
 *   .ndp-display  readonly text showing the BS label
 */
(function () {
    'use strict';
    var cal = window.__NepaliCalendar;
    if (!cal) { return; }
    var MONTHS = cal.mNames;          // 12 Latin month names
    var TABLES = cal.months || {};    // year -> [12 lengths]
    var EPOCH = cal.epoch;            // '1943-04-14'

    function pad(n) { return n < 10 ? '0' + n : '' + n; }

    function splitAd(s) {
        var p = String(s).split('-').map(Number);
        return isValidAd(p) ? { y: p[0], m: p[1], d: p[2] } : null;
    }
    function isValidAd(p) {
        return p.length === 3 && p[0] > 0 && p[1] >= 1 && p[1] <= 12 && p[2] >= 1 && p[2] <= 31;
    }

    function daysFromEpoch(adYmd) {
        var p = String(adYmd).split('-').map(Number);
        var e = EPOCH.split('-').map(Number);
        var ref = Date.UTC(e[0], e[1] - 1, e[2]);
        var cur = Date.UTC(p[0], p[1] - 1, p[2]);
        return Math.round((cur - ref) / 86400000);
    }

    function yearIndex(y) { return TABLES[y] ? y : null; }

    // AD 'Y-m-d' -> {y,m,d} in BS, or null
    function adToBs(adYmd) {
        var d = daysFromEpoch(adYmd);
        if (d < 0) { return null; }
        var ys = Object.keys(TABLES).map(Number).sort(function (a, b) { return a - b; });
        for (var i = 0; i < ys.length; i++) {
            var lengths = TABLES[ys[i]];
            var total = 0;
            for (var j = 0; j < 12; j++) { total += lengths[j]; }
            if (d < total) {
                var md = d + 1, mi = 0;
                for (var k = 0; k < 12; k++) {
                    if (md <= lengths[k]) { mi = k; break; }
                    md -= lengths[k];
                }
                return { y: ys[i], m: mi + 1, d: md };
            }
            d -= total;
        }
        return null;
    }

    // BS {y,m,d} -> AD 'Y-m-d', or null
    function bsToAd(y, m, d) {
        var lengths = TABLES[y];
        if (!lengths || m < 1 || m > 12 || d < 1 || d > lengths[m - 1]) { return null; }
        var days = 0;
        var ys = Object.keys(TABLES).map(Number).sort(function (a, b) { return a - b; });
        for (var i = 0; i < ys.length && ys[i] < y; i++) {
            for (var j = 0; j < 12; j++) { days += TABLES[ys[i]][j]; }
        }
        for (var j2 = 0; j2 < m - 1; j2++) { days += lengths[j2]; }
        days += (d - 1);
        var e = EPOCH.split('-').map(Number);
        var base = new Date(Date.UTC(e[0], e[1] - 1, e[2]));
        base.setUTCDate(base.getUTCDate() + days);
        return base.getUTCFullYear() + '-' + pad(base.getUTCMonth() + 1) + '-' + pad(base.getUTCDate());
    }

    function bsLabel(bs) {
        if (!bs) { return ''; }
        return bs.d + ' ' + MONTHS[bs.m - 1] + ', ' + bs.y + ' B.S.';
    }

    // Get the day-of-week (0=Sun) of the given BS month's first day
    function firstDow(y, m) {
        var ad = bsToAd(y, m, 1);
        if (!ad) { return 0; }
        return new Date(ad + 'T00:00:00').getDay();
    }

    function daysInBsMonth(y, m) { return TABLES[y] ? TABLES[y][m - 1] : 30; }

    /* ---------------- picker ----------------
     * Each popup is built fresh when opened; a single shared popup element lives in body.
     */
    var popup = null;
    var activeWrapper = null;

    function closePopup() {
        if (popup) { popup.classList.add('hide'); activeWrapper = null; }
    }

    function buildPopup() {
        var p = document.createElement('div');
        p.className = 'ndp-pop hide';
        p.innerHTML =
            '<div class="ndp-head">' +
                '<button type="button" class="ndp-nav" data-nav="-1"><i class="fas fa-chevron-left"></i></button>' +
                '<div class="ndp-title"></div>' +
                '<button type="button" class="ndp-nav" data-nav="1"><i class="fas fa-chevron-right"></i></button>' +
            '</div>' +
            '<div class="ndp-week">' +
                '<span>Sun</span><span>Mon</span><span>Tue</span><span>Wed</span>' +
                '<span>Thu</span><span>Fri</span><span>Sat</span>' +
            '</div>' +
            '<div class="ndp-grid"></div>';
        document.body.appendChild(p);
        return p;
    }

    // viewer state: {y, m} BS month being displayed
    function renderMonth(viewer) {
        var title = MONTHS[viewer.m - 1] + ' ' + viewer.y + ' B.S.';
        popup.querySelector('.ndp-title').textContent = title;

        var grid = popup.querySelector('.ndp-grid');
        grid.innerHTML = '';
        var first = firstDow(viewer.y, viewer.m);
        var dim = daysInBsMonth(viewer.y, viewer.m);
        // prev month trailing days (greyed)
        var py = viewer.m === 1 ? viewer.y - 1 : viewer.y;
        var pm = viewer.m === 1 ? 12 : viewer.m - 1;
        var pdim = TABLES[py] ? TABLES[py][pm - 1] : 30;

        var today = adToBs(new Date().getFullYear() + '-' + pad(new Date().getMonth() + 1) + '-' + pad(new Date().getDate()));
        if (!today) { today = { y: 0, m: 0, d: 0 }; }

        for (var i = 0; i < first; i++) {
            grid.appendChild(dayCell(pdim - first + i + 1, py, pm, true, viewer, today));
        }
        for (var d = 1; d <= dim; d++) {
            grid.appendChild(dayCell(d, viewer.y, viewer.m, false, viewer, today));
        }
        var ny = viewer.m === 12 ? viewer.y + 1 : viewer.y;
        var nm = viewer.m === 12 ? 1 : viewer.m + 1;
        var total = first + dim;
        for (var k = 1; total < 42; k++, total++) {
            grid.appendChild(dayCell(k, ny, nm, true, viewer, today));
        }
    }

    function dayCell(day, y, m, other, viewer, today) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'ndp-day' + (other ? ' other' : '');
        btn.textContent = day;
        if (!other && y === today.y && m === today.m && day === today.d) { btn.classList.add('today'); }
        btn.addEventListener('click', function () {
            var bs = { y: y, m: m, d: day };
            var ad = bsToAd(y, m, day);
            if (activeWrapper && ad) {
                setValue(activeWrapper, ad, bs);
                closePopup();
            }
        });
        return btn;
    }

    function setValue(wrapper, ad, bs) {
        var adInput = wrapper.querySelector('.ndp-ad');
        var disp = wrapper.querySelector('.ndp-display');
        if (adInput) { adInput.value = ad; adInput.dispatchEvent(new Event('change', { bubbles: true })); }
        if (disp) { disp.value = bsLabel(bs); }
    }

    function positionPopup(wrapper) {
        var r = wrapper.getBoundingClientRect();
        var rp = popup.getBoundingClientRect();
        var top = r.bottom + 4;
        var left = r.left;
        if (left + rp.width > window.innerWidth - 8) { left = window.innerWidth - rp.width - 8; }
        popup.style.position = 'fixed';
        popup.style.top = top + 'px';
        popup.style.left = Math.max(8, left) + 'px';
    }

    function openPopup(wrapper) {
        if (!popup) { popup = buildPopup(); }
        var adInput = wrapper.querySelector('.ndp-ad');
        var bs = adInput && adInput.value ? adToBs(adInput.value) : null;
        var todayBs = adToBs(new Date().getFullYear() + '-' + pad(new Date().getMonth() + 1) + '-' + pad(new Date().getDate())) || { y: 0, m: 0 };
        var viewer = bs || todayBs;
        activeWrapper = wrapper;
        renderMonth({ y: viewer.y, m: viewer.m });
        positionPopup(wrapper);
        popup.classList.remove('hide');
    }

    function initPicker(wrapper) {
        var adInput = wrapper.querySelector('.ndp-ad');
        var disp = wrapper.querySelector('.ndp-display');
        var clear = wrapper.querySelector('.ndp-clear');

        if (adInput && adInput.value && disp) {
            var bs = adToBs(adInput.value);
            if (bs) { disp.value = bsLabel(bs); }
        }
        if (disp) {
            disp.addEventListener('focus', function () { openPopup(wrapper); });
            disp.addEventListener('click', function () { openPopup(wrapper); });
        }
        if (clear) {
            clear.addEventListener('click', function (e) {
                e.stopPropagation();
                if (adInput) { adInput.value = ''; adInput.dispatchEvent(new Event('change', { bubbles: true })); }
                if (disp) { disp.value = ''; }
            });
        }
    }

    popup = buildPopup();
    document.addEventListener('click', function (e) {
        if (popup && !popup.classList.contains('hide') &&
            !popup.contains(e.target) && e.target.closest !== undefined && !e.target.closest('.nepali-date')) {
            closePopup();
        }
    });

    document.addEventListener('click', function (e) {
        var nav = e.target.closest ? e.target.closest('.ndp-nav') : null;
        if (nav && activeWrapper && popup) {
            // read current month from title
            var title = popup.querySelector('.ndp-title').textContent;
            var parts = title.split(' ');
            var mIndex = MONTHS.indexOf(parts[0]);
            var y = parseInt(parts[1], 10);
            var m = mIndex + 1;
            var delta = parseInt(nav.getAttribute('data-nav'), 10);
            var ny = y, nm = m + delta;
            if (nm < 1) { nm = 12; ny--; }
            if (nm > 12) { nm = 1; ny++; }
            if (TABLES[ny]) { renderMonth({ y: ny, m: nm }); }
        }
    });

    document.addEventListener('DOMContentLoaded', initAll);
    if (document.readyState === 'interactive' || document.readyState === 'complete') { initAll(); }
    function initAll() {
        var nodes = document.querySelectorAll('.nepali-date');
        Array.prototype.forEach.call(nodes, initPicker);
    }
    window.NepaliDatePicker = { adToBs: adToBs, bsToAd: bsToAd, initAll: initAll };
})();