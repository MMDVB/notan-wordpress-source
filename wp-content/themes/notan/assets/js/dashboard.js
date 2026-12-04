/**
 * Notan Athlete Dashboard Scripts (dashboard.js)
 *
 * مدیریت تعاملات پنل کاربری ورزشکار از طریق AJAX امن وردپرس:
 * - ثبت تکمیل یا لغو تکمیل جلسه تمرینی روزانه در دیتابیس
 * - ثبت حضور جلسه حضوری باشگاه و به‌روزرسانی آنی نوار پیشرفت
 * - انتخاب احساس هفته، اسلایدر درصد تکمیل و ارسال فرم گزارش هفتگی با پیوست فایل
 */
(function () {
  'use strict';

  function toPersianDigits(val) {
    var map = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    return String(val).replace(/\d/g, function (d) {
      return map[Number(d)];
    });
  }

  function escapeHtml(text) {
    var div = document.createElement('div');
    div.textContent = text == null ? '' : String(text);
    return div.innerHTML;
  }

  function showBanner(el, message, isError) {
    if (!el) return;
    el.className = isError ? 'notan-alert-error' : 'notan-alert-success';
    el.textContent = message;
    el.classList.remove('hidden');
  }

  document.addEventListener('DOMContentLoaded', function () {
    if (typeof window.notanDashboardData === 'undefined') {
      return;
    }

    var cfg = window.notanDashboardData;

    // ۱. دکمه تکمیل جلسه تمرینی روزانه
    var completeBtn = document.getElementById('notan-session-complete-btn');
    if (completeBtn) {
      completeBtn.addEventListener('click', function () {
        var assignmentId = completeBtn.getAttribute('data-assignment-id');
        var sessionId = completeBtn.getAttribute('data-session-id');
        var labelSpan = completeBtn.querySelector('span');

        completeBtn.disabled = true;
        if (labelSpan) labelSpan.textContent = cfg.i18n.saving;

        var formData = new FormData();
        formData.append('action', 'notan_toggle_session_complete');
        formData.append('nonce', cfg.nonce);
        formData.append('assignment_id', assignmentId);
        formData.append('session_id', sessionId);

        fetch(cfg.ajaxUrl, {
          method: 'POST',
          credentials: 'same-origin',
          body: formData,
        })
          .then(function (res) { return res.json(); })
          .then(function (resp) {
            if (!resp || !resp.success) {
              throw new Error((resp && resp.data && resp.data.message) || cfg.i18n.errorGeneric);
            }
            var isDone = !!resp.data.completed;
            completeBtn.setAttribute('data-completed', isDone ? '1' : '0');
            if (labelSpan) labelSpan.textContent = resp.data.button_label;

            if (isDone) {
              completeBtn.className = 'h-10 px-4 rounded-lg text-xs sm:text-sm font-semibold inline-flex items-center gap-2 transition-colors whitespace-nowrap shrink-0 cursor-pointer bg-brand-50 text-brand-900 border border-brand-100 hover:bg-brand-100';
            } else {
              completeBtn.className = 'h-10 px-4 rounded-lg text-xs sm:text-sm font-semibold inline-flex items-center gap-2 transition-colors whitespace-nowrap shrink-0 cursor-pointer bg-brand-500 hover:bg-brand-600 text-white';
            }

            var pill = document.querySelector('[data-session-pill="' + sessionId + '"]');
            if (pill) {
              var dot = pill.querySelector('.notan-status-dot');
              if (dot) {
                dot.className = 'notan-status-dot notan-status-dot--' + (isDone ? 'completed' : 'in_progress');
              }
              var statusBadge = pill.querySelector('span:last-child');
              if (statusBadge) {
                statusBadge.textContent = '(' + resp.data.badge_label + ')';
              }
            }
          })
          .catch(function (err) {
            if (labelSpan) {
              var prevDone = completeBtn.getAttribute('data-completed') === '1';
              labelSpan.textContent = prevDone ? cfg.i18n.completed : cfg.i18n.markComplete;
            }
            console.error(err);
          })
          .finally(function () {
            completeBtn.disabled = false;
          });
      });
    }

    // ۲. دکمه‌های ثبت حضور جلسات حضوری
    var checkinBtns = document.querySelectorAll('[data-notan-checkin]');
    checkinBtns.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var assignmentId = btn.getAttribute('data-notan-checkin');
        var card = btn.closest('[data-inperson-card]');
        btn.disabled = true;

        var formData = new FormData();
        formData.append('action', 'notan_record_inperson_checkin');
        formData.append('nonce', cfg.nonce);
        formData.append('assignment_id', assignmentId);

        fetch(cfg.ajaxUrl, {
          method: 'POST',
          credentials: 'same-origin',
          body: formData,
        })
          .then(function (res) { return res.json(); })
          .then(function (resp) {
            if (!resp || !resp.success) {
              throw new Error((resp && resp.data && resp.data.message) || cfg.i18n.errorGeneric);
            }
            if (card) {
              var rem = toPersianDigits(resp.data.remaining_sessions);
              var tot = toPersianDigits(resp.data.total_sessions);
              var pct = toPersianDigits(resp.data.progress_percent);

              var labelEl = card.querySelector('[data-sessions-label]');
              var pctEl = card.querySelector('[data-sessions-percent]');
              var barEl = card.querySelector('[data-sessions-bar]');
              var dateEl = card.querySelector('[data-checkin-date]');

              if (labelEl) labelEl.textContent = rem + ' جلسه باقی‌مانده از ' + tot + ' جلسه';
              if (pctEl) pctEl.textContent = pct + '٪ طی شده';
              if (barEl) barEl.style.width = resp.data.progress_percent + '%';
              if (dateEl) dateEl.textContent = 'آخرین حضور: ' + resp.data.last_checkin_jalali;
            }

            if (resp.data.remaining_sessions > 0) {
              btn.disabled = false;
            } else {
              btn.textContent = 'جلسات تکمیل شد';
            }
          })
          .catch(function (err) {
            btn.disabled = false;
            console.error(err);
          });
      });
    });

    // ۳. انتخابگر احساس و اسلایدر درصد تکمیل گزارش هفتگی
    var feelingInput = document.getElementById('notan-feeling-input');
    var feelingBtns = document.querySelectorAll('[data-feeling-btn]');
    feelingBtns.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var val = btn.getAttribute('data-feeling-btn');
        if (feelingInput) feelingInput.value = val;

        feelingBtns.forEach(function (other) {
          other.className = 'py-3 px-3 rounded-lg border text-xs sm:text-sm font-semibold transition-colors cursor-pointer bg-mist-50 text-ink-800 border-mist-200 hover:bg-mist-100';
        });
        btn.className = 'py-3 px-3 rounded-lg border text-xs sm:text-sm font-semibold transition-colors cursor-pointer bg-ink-900 text-mist-50 border-ink-900';
      });
    });

    var rangeInput = document.getElementById('notan-report-completion');
    var rangeValEl = document.getElementById('notan-report-completion-val');
    if (rangeInput && rangeValEl) {
      rangeInput.addEventListener('input', function () {
        rangeValEl.textContent = toPersianDigits(rangeInput.value) + '٪';
      });
    }

    // ۴. ارسال فرم گزارش هفتگی به دیتابیس وردپرس
    var reportForm = document.getElementById('notan-weekly-report-form');
    if (reportForm) {
      reportForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var feedbackEl = document.getElementById('notan-report-feedback');
        var submitBtn = reportForm.querySelector('button[type="submit"]');
        var origBtnText = submitBtn ? submitBtn.textContent : '';

        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.textContent = cfg.i18n.saving;
        }

        var formData = new FormData(reportForm);
        formData.append('action', 'notan_submit_weekly_report');
        formData.append('nonce', cfg.nonce);

        fetch(cfg.ajaxUrl, {
          method: 'POST',
          credentials: 'same-origin',
          body: formData,
        })
          .then(function (res) { return res.json(); })
          .then(function (resp) {
            if (!resp || !resp.success) {
              throw new Error((resp && resp.data && resp.data.message) || cfg.i18n.errorGeneric);
            }

            showBanner(feedbackEl, resp.data.message, false);
            var rep = resp.data.report;
            var archiveWrap = document.getElementById('notan-reports-archive');
            var listEl = document.getElementById('notan-reports-list');

            if (archiveWrap && listEl && rep) {
              archiveWrap.classList.remove('hidden');
              var item = document.createElement('div');
              item.className = 'p-4 rounded-lg bg-mist-50 border border-mist-200 text-xs sm:text-sm';

              var attachmentHtml = '';
              if (rep.attachment_url) {
                attachmentHtml = '<div class="mt-2"><a href="' + escapeHtml(rep.attachment_url) + '" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-brand-600 hover:text-brand-700">مشاهده فایل پیوست: ' + escapeHtml(rep.attachment_name) + '</a></div>';
              }

              item.innerHTML =
                '<div class="flex flex-wrap items-center justify-between gap-2 mb-2">' +
                  '<span class="font-bold text-ink-900">' + escapeHtml(toPersianDigits(rep.context_label)) + '</span>' +
                  '<span class="text-xs text-ink-600 tabular-nums">' + escapeHtml(rep.date_jalali) + ' · تکمیل ' + escapeHtml(toPersianDigits(rep.completion_percent)) + '٪ · ' + escapeHtml(rep.feeling) + '</span>' +
                '</div>' +
                (rep.notes ? '<p class="text-ink-700 leading-relaxed">' + escapeHtml(rep.notes) + '</p>' : '') +
                attachmentHtml;

              listEl.insertBefore(item, listEl.firstChild);
            }

            var notesField = document.getElementById('notan-report-notes');
            var fileField = document.getElementById('notan-report-file');
            if (notesField) notesField.value = '';
            if (fileField) fileField.value = '';
          })
          .catch(function (err) {
            showBanner(feedbackEl, err.message || cfg.i18n.errorGeneric, true);
          })
          .finally(function () {
            if (submitBtn) {
              submitBtn.disabled = false;
              submitBtn.textContent = origBtnText;
            }
          });
      });
    }
  });
})();
