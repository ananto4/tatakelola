/* ==========================================================================
   KALENDER KERJA (Dashboard) — vanilla JS tanpa dependensi.
   Membaca atribut .kal-card (data-events-url, data-today); fetch event per
   rentang grid 6 minggu (Senin pertama); render grid + panel detail hari.
   Tipe event: holiday (libur), meeting (rapat), todo (daftar tugas),
   sakip (batas akhir periode capaian SAKIP).
   ========================================================================== */
(function () {
    'use strict';

    var card = document.querySelector('.kal-card');
    if (!card) {
        return;
    }

    var endpoint = card.getAttribute('data-events-url') || '';
    var todayStr = card.getAttribute('data-today') || '';

    var gridEl = document.getElementById('kal-grid');
    var titleEl = document.getElementById('kal-month-title');
    var loadingEl = document.getElementById('kal-loading');
    var dayTitleEl = document.getElementById('kal-day-title');
    var dayEventsEl = document.getElementById('kal-day-events');
    var btnPrev = document.getElementById('kal-prev');
    var btnNext = document.getElementById('kal-next');
    var btnToday = document.getElementById('kal-today');

    if (!gridEl || !endpoint) {
        return;
    }

    var MONTHS_ID = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    var DAYS_ID = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
    var TYPE_LABEL = { holiday: 'Hari libur', meeting: 'Rapat', todo: 'Tugas', sakip: 'SAKIP' };
    var MAX_CHIPS = 3;

    var now = parseYmd(todayStr) || new Date();
    var state = {
        year: now.getFullYear(),
        month: now.getMonth(),
        events: [],
        selected: null,
        loading: false,
        error: null,
    };

    function pad(n) {
        return String(n).padStart(2, '0');
    }

    function parseYmd(s) {
        var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s || '');
        if (!m) {
            return null;
        }
        var d = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
        return isNaN(d.getTime()) ? null : d;
    }

    function ymd(d) {
        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
    }

    /* Senin pertama: (getDay()+6)%7 → 0=Senin … 6=Minggu. */
    function firstWeekdayMonday(y, m) {
        return (new Date(y, m, 1).getDay() + 6) % 7;
    }

    function gridRange(y, m) {
        var start = new Date(y, m, 1 - firstWeekdayMonday(y, m));
        var end = new Date(start.getFullYear(), start.getMonth(), start.getDate() + 41);
        return { from: ymd(start), to: ymd(end) };
    }

    function escapeHtml(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function eventsOn(dateStr) {
        return state.events.filter(function (e) {
            return e.date === dateStr;
        });
    }

    function chipHtml(e) {
        var time = e.start ? '<span class="kal-chip-time">' + escapeHtml(e.start) + '</span>' : '';
        var joint = e.type === 'holiday' && e.meta && e.meta.joint_leave ? ' <span class="kal-chip-tag">cuti bersama</span>' : '';
        return '<span class="kal-chip kal-chip-' + escapeHtml(e.type) + '" title="' + escapeHtml(e.title) + '">' +
            '<span class="kal-dot kal-dot-' + escapeHtml(e.type) + '"></span>' + time +
            '<span class="kal-chip-title">' + escapeHtml(e.title) + '</span>' + joint +
            '</span>';
    }

    function renderGrid() {
        var y = state.year;
        var m = state.month;
        var html = '';

        for (var di = 0; di < 7; di++) {
            html += '<div class="kal-head" role="columnheader">' + DAYS_ID[di] + '</div>';
        }

        var first = new Date(y, m, 1);
        var start = new Date(y, m, 1 - firstWeekdayMonday(y, m));
        for (var cell = 0; cell < 42; cell++) {
            var d = new Date(start.getFullYear(), start.getMonth(), start.getDate() + cell);
            var ds = ymd(d);
            var inMonth = d.getMonth() === m;
            var isToday = ds === todayStr;
            var isSelected = ds === state.selected;
            var dayEvents = eventsOn(ds);

            html += '<button type="button" class="kal-day' +
                (inMonth ? '' : ' kal-day-other') +
                (isToday ? ' kal-day-today' : '') +
                (isSelected ? ' kal-day-selected' : '') +
                '" data-date="' + ds + '" role="gridcell" aria-label="' + escapeHtml(d.getDate() + ' ' + MONTHS_ID[d.getMonth()] + ' ' + d.getFullYear() + (dayEvents.length ? ', ' + dayEvents.length + ' event' : '')) + '">';
            html += '<span class="kal-daynum">' + d.getDate() + (isToday ? '<span class="kal-today-badge">Hari ini</span>' : '') + '</span>';
            if (dayEvents.length > 0) {
                html += '<span class="kal-chips">';
                for (var ci = 0; ci < Math.min(dayEvents.length, MAX_CHIPS); ci++) {
                    html += chipHtml(dayEvents[ci]);
                }
                if (dayEvents.length > MAX_CHIPS) {
                    html += '<span class="kal-chip-more">+' + (dayEvents.length - MAX_CHIPS) + ' lainnya</span>';
                }
                html += '</span>';
            }
            html += '</button>';
        }

        gridEl.innerHTML = html;
        if (titleEl) {
            titleEl.textContent = MONTHS_ID[m] + ' ' + y;
        }
    }

    function renderPanel() {
        if (!dayTitleEl || !dayEventsEl) {
            return;
        }
        if (!state.selected) {
            dayTitleEl.textContent = 'Pilih tanggal';
            dayEventsEl.innerHTML = '<p style="margin:0;font-size:.86rem;color:var(--text-muted);">Klik salah satu tanggal pada kalender untuk melihat hari libur, rapat, dan tugas pada hari itu.</p>';
            return;
        }

        var d = parseYmd(state.selected);
        dayTitleEl.textContent = d ? (DAYS_ID[(d.getDay() + 6) % 7] + ', ' + d.getDate() + ' ' + MONTHS_ID[d.getMonth()] + ' ' + d.getFullYear()) : state.selected;

        var dayEvents = eventsOn(state.selected);
        if (dayEvents.length === 0) {
            dayEventsEl.innerHTML = '<p style="margin:0;font-size:.86rem;color:var(--text-muted);">Tidak ada event pada tanggal ini.</p>';
            return;
        }

        var html = '<ul class="kal-day-list">';
        for (var i = 0; i < dayEvents.length; i++) {
            var e = dayEvents[i];
            html += '<li class="kal-day-item">';
            html += '<span class="badge badge-' + (e.type === 'holiday' ? 'danger' : (e.type === 'meeting' ? 'primary' : (e.type === 'sakip' ? 'warning' : 'success'))) + '">' + escapeHtml(TYPE_LABEL[e.type] || e.type) + '</span> ';
            if (e.start) {
                html += '<strong>' + escapeHtml(e.start + (e.end ? '–' + e.end : '')) + '</strong> ';
            }
            if (e.url) {
                html += '<a href="' + escapeHtml(e.url) + '">' + escapeHtml(e.title) + '</a>';
            } else {
                html += '<strong>' + escapeHtml(e.title) + '</strong>';
            }
            if (e.type === 'meeting' && e.meta && e.meta.place) {
                html += '<div class="kal-day-meta">' + escapeHtml(e.meta.place) + '</div>';
            }
            if (e.type === 'holiday' && e.meta && e.meta.joint_leave) {
                html += '<div class="kal-day-meta">Cuti bersama</div>';
            }
            html += '</li>';
        }
        html += '</ul>';
        dayEventsEl.innerHTML = html;
    }

    function fetchEvents() {
        if (state.loading) {
            return;
        }
        state.loading = true;
        state.error = null;
        var r = gridRange(state.year, state.month);
        if (loadingEl) {
            loadingEl.hidden = false;
        }

        fetch(endpoint + '?from=' + encodeURIComponent(r.from) + '&to=' + encodeURIComponent(r.to), {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        })
            .then(function (res) {
                if (!res.ok) {
                    throw new Error('HTTP ' + res.status);
                }
                return res.json();
            })
            .then(function (data) {
                state.events = Array.isArray(data.events) ? data.events : [];
            })
            .catch(function (err) {
                state.events = [];
                state.error = String(err && err.message ? err.message : err);
            })
            .then(function () {
                state.loading = false;
                if (loadingEl) {
                    loadingEl.hidden = true;
                }
                renderGrid();
                renderPanel();
                if (state.error) {
                    var note = document.createElement('p');
                    note.style.cssText = 'margin:.5rem 0 0;font-size:.82rem;color:var(--danger);';
                    note.textContent = 'Gagal memuat event kalender (' + state.error + ').';
                    gridEl.parentNode.appendChild(note);
                }
            });
    }

    function goMonth(delta) {
        var d = new Date(state.year, state.month + delta, 1);
        state.year = d.getFullYear();
        state.month = d.getMonth();
        fetchEvents();
    }

    function goToday() {
        var t = parseYmd(todayStr) || new Date();
        state.year = t.getFullYear();
        state.month = t.getMonth();
        state.selected = ymd(t);
        fetchEvents();
    }

    if (btnPrev) {
        btnPrev.addEventListener('click', function () { goMonth(-1); });
    }
    if (btnNext) {
        btnNext.addEventListener('click', function () { goMonth(1); });
    }
    if (btnToday) {
        btnToday.addEventListener('click', goToday);
    }

    gridEl.addEventListener('click', function (ev) {
        var target = ev.target.closest ? ev.target.closest('.kal-day') : null;
        if (!target) {
            return;
        }
        state.selected = target.getAttribute('data-date');
        renderGrid();
        renderPanel();
    });

    if (todayStr) {
        state.selected = todayStr;
    }
    fetchEvents();
})();