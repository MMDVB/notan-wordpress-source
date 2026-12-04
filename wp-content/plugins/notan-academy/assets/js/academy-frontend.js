/* Notan Academy — Frontend Interactive Controller (Tabs, Auth, Workouts, Filters, Customizer, Chat, Attendance) */
(function () {
	'use strict';

	function cfg() {
		return window.NotanAcademyConfig || { ajaxUrl: '/wp-admin/admin-ajax.php', nonce: '', i18n: { loading: '...', error: 'خطا' } };
	}

	function showFeedback(el, message, isError) {
		if (!el) return;
		el.className = 'notan-fe-alert ' + (isError ? 'notan-fe-alert--error' : 'notan-fe-alert--success');
		el.textContent = message;
		el.style.display = 'block';
	}

	function escapeHtml(str) {
		return String(str || '').replace(/[&<>"']/g, function (m) {
			return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[m];
		});
	}

	function postAjax(action, formDataOrObj, onDone, onErr) {
		var c = cfg();
		var fd = formDataOrObj instanceof FormData ? formDataOrObj : new FormData();
		if (!(formDataOrObj instanceof FormData)) {
			Object.keys(formDataOrObj || {}).forEach(function (k) {
				fd.append(k, formDataOrObj[k]);
			});
		}
		fd.append('action', action);
		if (!fd.get('nonce')) {
			fd.append('nonce', c.nonce);
		}

		fetch(c.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (res && res.success) {
					onDone(res.data || {});
				} else {
					var msg = (res && res.data && res.data.message) ? res.data.message : c.i18n.error;
					onErr(msg);
				}
			})
			.catch(function () { onErr(c.i18n.error); });
	}

	function tabStorageKey(shell) {
		var role = shell && shell.getAttribute('data-notan-shell-id') ? shell.getAttribute('data-notan-shell-id') : window.location.pathname;
		return 'notan_active_tab_' + role;
	}

	function activateTab(shell, target, persist) {
		if (!shell || !target) return;
		var tabExists = shell.querySelector('[data-notan-tab="' + target + '"]');
		var paneExists = shell.querySelector('[data-notan-pane="' + target + '"]');
		if (!tabExists && !paneExists) return;
		shell.querySelectorAll('[data-notan-tab]').forEach(function (b) {
			b.classList.toggle('is-active', b.getAttribute('data-notan-tab') === target);
		});
		shell.querySelectorAll('[data-notan-pane]').forEach(function (p) {
			p.classList.toggle('is-active', p.getAttribute('data-notan-pane') === target);
		});
		var bc = shell.querySelector('[data-notan-dash-breadcrumb]');
		if (bc && tabExists && tabExists.getAttribute('data-notan-label')) {
			var rolePrefix = shell.getAttribute('data-notan-shell-id') === 'coach' ? 'پنل مربی رسمی' : 'پنل ورزشکار';
			bc.textContent = rolePrefix + ' · ' + tabExists.getAttribute('data-notan-label');
		}
		if (persist !== false) {
			try {
				window.sessionStorage.setItem(tabStorageKey(shell), target);
			} catch (e) {}
		}
		if (target === 'customizer') loadCoachWorkoutItems();
		if (target === 'chat') loadCoachThread();
	}

	function restoreSavedTabs() {
		document.querySelectorAll('.notan-fe-shell').forEach(function (shell) {
			var hashMatch = window.location.hash && window.location.hash.match(/tab=([a-z0-9_-]+)/i);
			var saved = hashMatch ? hashMatch[1] : '';
			if (!saved) {
				try {
					saved = window.sessionStorage.getItem(tabStorageKey(shell)) || '';
				} catch (e) {}
			}
			if (saved) {
				activateTab(shell, saved, false);
			}
		});
	}

	function renderDynamicReportFields(selectEl) {
		if (!selectEl) return;
		var form = selectEl.closest('form');
		if (!form) return;
		var container = form.querySelector('[data-notan-report-fields]');
		if (!container) return;
		var schemas = (cfg().reportSchemas) || {};
		var disc = selectEl.value || 'general';
		var schema = schemas[disc] || schemas.general || {};
		var fields = schema.fields || {};
		var keys = Object.keys(fields);
		if (!keys.length) {
			container.innerHTML = '';
			return;
		}
		container.innerHTML = keys.map(function (fk) {
			var meta = fields[fk] || {};
			var label = escapeHtml(meta.label || fk);
			var req = meta.required ? ' required' : '';
			var nameAttr = 'metrics[' + escapeHtml(fk) + ']';
			if (meta.type === 'select' && Array.isArray(meta.options)) {
				var opts = meta.options.map(function (o) {
					return '<option value="' + escapeHtml(o) + '">' + escapeHtml(o) + '</option>';
				}).join('');
				return '<label>' + label + '<select name="' + nameAttr + '"' + req + '>' + opts + '</select></label>';
			}
			var inputType = meta.type === 'number' ? 'number' : 'text';
			var extra = fk === 'rpe' ? ' min="1" max="10" value="7"' : (meta.type === 'number' ? ' min="0" step="any"' : '');
			return '<label>' + label + '<input type="' + inputType + '" name="' + nameAttr + '"' + extra + req + ' /></label>';
		}).join('');
	}

	function syncExerciseOptionToCustomizer(exSelect) {
		if (!exSelect) return;
		var cform = exSelect.closest('form');
		if (!cform) return;
		var opt = exSelect.options[exSelect.selectedIndex];
		if (!opt || exSelect.value === '0') return;
		var optTitle = opt.getAttribute('data-title') || opt.textContent || '';
		var optSets = opt.getAttribute('data-sets');
		var optReps = opt.getAttribute('data-reps');
		var titleInput = cform.querySelector('input[name="title"]');
		var setsInput = cform.querySelector('input[name="target_sets"]');
		var repsInput = cform.querySelector('input[name="target_reps"]');
		if (titleInput && optTitle) titleInput.value = optTitle.trim();
		if (setsInput && optSets !== null && optSets !== '') setsInput.value = optSets;
		if (repsInput && optReps !== null && optReps !== '') repsInput.value = optReps;
	}

	function loadCoachWorkoutItems() {
		var sel = document.querySelector('[data-notan-customizer-assignment]');
		var box = document.querySelector('[data-notan-customizer-list]');
		if (!sel || !box || !sel.value) return;
		postAjax('notan_academy_get_athlete_workout', { assignment_id: sel.value, filter: 'all' }, function (items) {
			if (!Array.isArray(items) || !items.length) {
				box.innerHTML = '<p class="notan-fe-meta">هنوز آیتمی برای این برنامه ثبت نشده است.</p>';
				return;
			}
			var html = '<div class="notan-workout-list">';
			items.forEach(function (it) {
				var metrics = [];
				if (it.target_sets || it.target_reps) metrics.push((it.target_sets || 0) + ' ست × ' + (it.target_reps || '—'));
				if (it.target_weight_kg) metrics.push(it.target_weight_kg + ' kg');
				if (it.target_pace) metrics.push('پیس ' + it.target_pace);
				var actual = it.actual_metrics || {};
				var perf = [];
				if (it.is_completed) perf.push('تکمیل‌شده');
				if (actual.rpe) perf.push('RPE: ' + actual.rpe);
				if (it.athlete_feedback) perf.push('بازخورد شاگرد: ' + it.athlete_feedback);
				html += '<div class="notan-workout-item"><div class="notan-workout-top"><div><strong>' + escapeHtml(it.title) + '</strong>'
					+ ' <span class="notan-fe-meta">(هفته ' + escapeHtml(it.week_number) + ' / روز ' + escapeHtml(it.day_number) + ')</span>'
					+ (metrics.length ? '<div class="notan-fe-meta">' + escapeHtml(metrics.join(' · ')) + '</div>' : '')
					+ (it.coach_notes ? '<div class="notan-fe-meta">' + escapeHtml(it.coach_notes) + '</div>' : '')
					+ (perf.length ? '<div class="notan-fe-meta" style="color:var(--nt-brand-700);">' + escapeHtml(perf.join(' · ')) + '</div>' : '')
					+ '</div><div style="display:flex;gap:6px;flex-wrap:wrap;">'
					+ '<button type="button" class="notan-fe-btn notan-fe-btn--ghost" data-notan-edit-item="' + escapeHtml(JSON.stringify(it)) + '">ویرایش</button>'
					+ '<button type="button" class="notan-fe-btn notan-btn-danger-outline" data-notan-del-item="' + escapeHtml(it.id) + '" data-assignment-id="' + escapeHtml(it.assignment_id) + '">حذف</button>'
					+ '</div></div></div>';
			});
			html += '</div>';
			box.innerHTML = html;
		}, function (msg) {
			box.innerHTML = '<div class="notan-fe-alert notan-fe-alert--error">' + escapeHtml(msg) + '</div>';
		});
	}

	function loadCoachThread() {
		var sel = document.querySelector('[data-notan-chat-athlete]');
		var box = document.querySelector('[data-notan-coach-thread]');
		var form = document.querySelector('[data-notan-coach-chat-form]');
		if (!sel || !box || !form || !sel.value) return;
		var coachInput = form.querySelector('input[name="coach_user_id"]');
		var coachId = coachInput ? coachInput.value : 0;
		postAjax('notan_academy_get_thread', { athlete_user_id: sel.value, coach_user_id: coachId }, function (data) {
			var msgs = (data && Array.isArray(data.messages)) ? data.messages : [];
			if (!msgs.length) {
				box.innerHTML = '<p class="notan-fe-meta">هنوز پیامی ثبت نشده است.</p>';
				return;
			}
			box.innerHTML = msgs.map(function (m) {
				var isMine = String(m.sender_user_id) === String(coachId);
				var cls = 'notan-chat-msg' + (m.message_type === 'internal_note' ? ' is-internal' : (isMine ? ' is-mine' : ''));
				var tag = m.message_type === 'internal_note' ? ' <span class="notan-fe-badge">یادداشت محرمانه مربی</span>' : '';
				return '<div class="' + cls + '"><div class="notan-fe-meta"><strong>' + escapeHtml(m.sender_name) + '</strong> · ' + escapeHtml(m.date_jalali) + tag + '</div><div>' + escapeHtml(m.body) + '</div></div>';
			}).join('');
		}, function (msg) {
			box.innerHTML = '<div class="notan-fe-alert notan-fe-alert--error">' + escapeHtml(msg) + '</div>';
		});
	}

	// Declarative clicks (auth mode, modal, tabs, jump buttons, workout filters, enroll, toggle session, coach customizer delete/status)
	document.addEventListener('click', function (ev) {
		var authModeBtn = ev.target.closest('[data-notan-auth-mode]');
		if (authModeBtn) {
			ev.preventDefault();
			var mode = authModeBtn.getAttribute('data-notan-auth-mode');
			var authShell = authModeBtn.closest('[data-notan-auth-shell]');
			if (authShell && mode) {
				authShell.querySelectorAll('[data-notan-auth-mode]').forEach(function (b) {
					var active = b.getAttribute('data-notan-auth-mode') === mode;
					b.classList.toggle('is-active', active);
					b.setAttribute('aria-selected', active ? 'true' : 'false');
				});
				authShell.querySelectorAll('[data-notan-auth-pane]').forEach(function (p) {
					p.style.display = p.getAttribute('data-notan-auth-pane') === mode ? 'block' : 'none';
				});
			}
			return;
		}

		var openModalBtn = ev.target.closest('[data-notan-open-enroll-modal]');
		if (openModalBtn) {
			ev.preventDefault();
			var modal = document.querySelector('[data-notan-enroll-modal]');
			if (modal) modal.classList.add('is-open');
			return;
		}

		var closeModalBtn = ev.target.closest('[data-notan-close-enroll-modal]');
		if (closeModalBtn || (ev.target && ev.target.matches && ev.target.matches('[data-notan-enroll-modal]'))) {
			var openModal = document.querySelector('[data-notan-enroll-modal]');
			if (openModal) openModal.classList.remove('is-open');
			return;
		}

		var mobileMenuToggle = ev.target.closest('[data-notan-mobile-menu-toggle]');
		if (mobileMenuToggle) {
			var mShell = mobileMenuToggle.closest('.notan-fe-shell');
			var mAside = mShell ? mShell.querySelector('.notan-dash-aside') : null;
			if (mAside) {
				var isOpen = mAside.classList.toggle('is-drawer-open');
				mobileMenuToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
			}
			return;
		}

		var tabBtn = ev.target.closest('[data-notan-tab]');
		if (tabBtn) {
			var tShell = tabBtn.closest('.notan-fe-shell');
			activateTab(tShell, tabBtn.getAttribute('data-notan-tab'));
			if (tShell) {
				var openAside = tShell.querySelector('.notan-dash-aside.is-drawer-open');
				if (openAside) openAside.classList.remove('is-drawer-open');
			}
			return;
		}

		var jumpBtn = ev.target.closest('[data-notan-jump-tab]');
		if (jumpBtn) {
			activateTab(jumpBtn.closest('.notan-fe-shell'), jumpBtn.getAttribute('data-notan-jump-tab'));
			return;
		}

		var filterBtn = ev.target.closest('[data-notan-workout-filter]');
		if (filterBtn) {
			var fVal = filterBtn.getAttribute('data-notan-workout-filter');
			var pane = filterBtn.closest('[data-notan-pane]');
			if (!pane) return;
			pane.querySelectorAll('[data-notan-workout-filter]').forEach(function (b) { b.classList.toggle('is-active', b === filterBtn); });
			pane.querySelectorAll('.notan-workout-item').forEach(function (item) {
				var st = item.getAttribute('data-item-state');
				item.style.display = (fVal === 'all' || st === fVal) ? '' : 'none';
			});
			return;
		}

		var statusBtn = ev.target.closest('[data-notan-status-btn]');
		if (statusBtn) {
			ev.preventDefault();
			var act = statusBtn.getAttribute('data-notan-status-btn');
			var sel = document.querySelector('[data-notan-customizer-assignment]');
			var fb = statusBtn.closest('form').querySelector('[data-notan-feedback]');
			if (!sel || !sel.value) return;
			statusBtn.disabled = true;
			postAjax('notan_academy_set_assignment_status', { assignment_id: sel.value, status_action: act }, function () {
				statusBtn.disabled = false;
				showFeedback(fb, act === 'pause' ? 'برنامه ورزشکار متوقف شد.' : 'برنامه ورزشکار مجدداً فعال شد.', false);
			}, function (msg) {
				statusBtn.disabled = false;
				showFeedback(fb, msg, true);
			});
			return;
		}

		var delItemBtn = ev.target.closest('[data-notan-del-item]');
		if (delItemBtn) {
			ev.preventDefault();
			delItemBtn.disabled = true;
			postAjax('notan_academy_delete_workout_item', {
				assignment_id: delItemBtn.getAttribute('data-assignment-id'),
				item_id: delItemBtn.getAttribute('data-notan-del-item')
			}, function () {
				loadCoachWorkoutItems();
			}, function (msg) {
				delItemBtn.disabled = false;
				var fb = delItemBtn.closest('.notan-fe-card, .notan-fe-shell').querySelector('[data-notan-feedback]');
				showFeedback(fb, msg, true);
			});
			return;
		}

		var enrollBtn = ev.target.closest('[data-notan-enroll-class]');
		if (enrollBtn) {
			ev.preventDefault();
			var classId = enrollBtn.getAttribute('data-notan-enroll-class');
			var box = enrollBtn.closest('.notan-fe-card, .notan-fe-shell').querySelector('[data-notan-feedback]');
			enrollBtn.disabled = true;
			postAjax('notan_academy_enroll_class', { class_id: classId }, function (data) {
				enrollBtn.disabled = false;
				showFeedback(box, data.message || 'ثبت‌نام با موفقیت انجام شد.', false);
			}, function (msg) {
				enrollBtn.disabled = false;
				showFeedback(box, msg, true);
			});
			return;
		}

		var sessBtn = ev.target.closest('[data-notan-toggle-session]');
		if (sessBtn) {
			ev.preventDefault();
			var aid = sessBtn.getAttribute('data-assignment-id');
			var sid = sessBtn.getAttribute('data-notan-toggle-session');
			sessBtn.disabled = true;
			postAjax('notan_academy_toggle_session', { assignment_id: aid, session_id: sid }, function (data) {
				sessBtn.disabled = false;
				var done = !!data.completed;
				sessBtn.textContent = done ? 'تکمیل شده ✓' : 'علامت تکمیل';
				sessBtn.classList.toggle('notan-fe-btn--ghost', done);
			}, function (msg) {
				sessBtn.disabled = false;
				var fb = sessBtn.closest('.notan-fe-card, .notan-fe-shell').querySelector('[data-notan-feedback]');
				showFeedback(fb, msg, true);
			});
			return;
		}

		var enrollCourseBtn = ev.target.closest('[data-notan-enroll-course]');
		if (enrollCourseBtn) {
			ev.preventDefault();
			var crsId = enrollCourseBtn.getAttribute('data-notan-enroll-course');
			var crsBox = enrollCourseBtn.closest('.notan-fe-card, .notan-fe-shell').querySelector('[data-notan-feedback]');
			enrollCourseBtn.disabled = true;
			postAjax('notan_academy_enroll_course', { course_id: crsId }, function (data) {
				enrollCourseBtn.disabled = false;
				showFeedback(crsBox, data.message || 'ثبت‌نام در دوره با موفقیت انجام شد.', false);
				setTimeout(function () { window.location.reload(); }, 650);
			}, function (msg) {
				enrollCourseBtn.disabled = false;
				showFeedback(crsBox, msg, true);
			});
			return;
		}

		var cancelCourseBtn = ev.target.closest('[data-notan-cancel-course]');
		if (cancelCourseBtn) {
			ev.preventDefault();
			var cCrsId = cancelCourseBtn.getAttribute('data-notan-cancel-course');
			var cBox = cancelCourseBtn.closest('.notan-fe-card, .notan-fe-shell').querySelector('[data-notan-feedback]');
			cancelCourseBtn.disabled = true;
			postAjax('notan_academy_cancel_course_enrollment', { course_id: cCrsId }, function (data) {
				cancelCourseBtn.disabled = false;
				showFeedback(cBox, data.message || 'ثبت‌نام دوره لغو شد.', false);
				setTimeout(function () { window.location.reload(); }, 650);
			}, function (msg) {
				cancelCourseBtn.disabled = false;
				showFeedback(cBox, msg, true);
			});
			return;
		}

		var courseSesBtn = ev.target.closest('[data-notan-complete-course-session]');
		if (courseSesBtn) {
			ev.preventDefault();
			var csCid = courseSesBtn.getAttribute('data-course-id');
			var csSid = courseSesBtn.getAttribute('data-notan-complete-course-session');
			var nextCompleted = courseSesBtn.getAttribute('data-completed') !== '0' ? '1' : '0';
			courseSesBtn.disabled = true;
			postAjax('notan_academy_complete_course_session', {
				course_id: csCid,
				session_id: csSid,
				completed: nextCompleted
			}, function (data) {
				courseSesBtn.disabled = false;
				var isDone = !!data.completed;
				courseSesBtn.setAttribute('data-completed', isDone ? '0' : '1');
				courseSesBtn.classList.toggle('notan-fe-btn--ghost', isDone);
				courseSesBtn.textContent = isDone ? 'تکمیل شده ✓' : 'علامت تکمیل';
				var pct = typeof data.progress_percent === 'number' ? data.progress_percent : 0;
				var faDigits = String(pct).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }) + '%';
				document.querySelectorAll('[data-notan-course-progress="' + csCid + '"]').forEach(function (el) {
					el.textContent = faDigits;
				});
				document.querySelectorAll('[data-notan-course-bar="' + csCid + '"]').forEach(function (el) {
					el.style.width = pct + '%';
				});
			}, function (msg) {
				courseSesBtn.disabled = false;
				var fb = courseSesBtn.closest('.notan-fe-card, .notan-fe-shell').querySelector('[data-notan-feedback]');
				showFeedback(fb, msg, true);
			});
			return;
		}

		var readBtn = ev.target.closest('[data-notan-mark-read]');
		if (readBtn) {
			ev.preventDefault();
			readBtn.disabled = true;
			postAjax('notan_academy_mark_notifications_read', { notification_id: readBtn.getAttribute('data-notan-mark-read') || 0 }, function () {
				window.location.reload();
			}, function (msg) {
				readBtn.disabled = false;
				var fb = readBtn.closest('.notan-fe-card, .notan-fe-shell').querySelector('[data-notan-feedback]');
				showFeedback(fb, msg, true);
			});
			return;
		}

		var notifFilterBtn = ev.target.closest('[data-notan-notif-filter]');
		if (notifFilterBtn) {
			var nf = notifFilterBtn.getAttribute('data-notan-notif-filter');
			var npane = notifFilterBtn.closest('[data-notan-pane]');
			if (npane) {
				npane.querySelectorAll('[data-notan-notif-filter]').forEach(function (b) { b.classList.toggle('is-active', b === notifFilterBtn); });
				npane.querySelectorAll('[data-notan-notif-item]').forEach(function (row) {
					row.style.display = (nf === 'all' || row.getAttribute('data-read-state') === nf) ? '' : 'none';
				});
			}
			return;
		}

		var planFilterBtn = ev.target.closest('[data-notan-plan-filter]');
		if (planFilterBtn) {
			var pf = planFilterBtn.getAttribute('data-notan-plan-filter');
			var ppane = planFilterBtn.closest('[data-notan-pane]');
			if (ppane) {
				ppane.querySelectorAll('[data-notan-plan-filter]').forEach(function (b) { b.classList.toggle('is-active', b === planFilterBtn); });
				ppane.querySelectorAll('[data-notan-plan-card]').forEach(function (card) {
					card.style.display = (pf === 'all' || card.getAttribute('data-plan-kind') === pf) ? '' : 'none';
				});
			}
			return;
		}

		var editItemBtn = ev.target.closest('[data-notan-edit-item]');
		if (editItemBtn) {
			try {
				var it = JSON.parse(editItemBtn.getAttribute('data-notan-edit-item') || '{}');
				var cform = document.querySelector('form[data-notan-customizer-form]');
				if (cform && it.id) {
					var setVal = function (n, v) { var el = cform.querySelector('[name="' + n + '"]'); if (el) el.value = v == null ? '' : v; };
					setVal('id', it.id);
					setVal('exercise_id', it.exercise_id || 0);
					setVal('title', it.title || '');
					setVal('week_number', it.week_number || 1);
					setVal('day_number', it.day_number || 1);
					setVal('target_sets', it.target_sets || 0);
					setVal('target_reps', it.target_reps || '');
					setVal('target_weight_kg', it.target_weight_kg || '');
					setVal('target_pace', it.target_pace || '');
					setVal('coach_notes', it.coach_notes || '');
					var resetBtn = cform.querySelector('[data-notan-customizer-reset]');
					if (resetBtn) resetBtn.style.display = '';
					cform.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
				}
			} catch (e) {}
			return;
		}

		var resetCustomBtn = ev.target.closest('[data-notan-customizer-reset]');
		if (resetCustomBtn) {
			var cf = resetCustomBtn.closest('form');
			if (cf) {
				var idInput = cf.querySelector('input[name="id"]');
				if (idInput) idInput.value = '0';
				cf.reset();
				resetCustomBtn.style.display = 'none';
			}
			return;
		}

		var pickExBtn = ev.target.closest('[data-notan-pick-ex]');
		if (pickExBtn) {
			var exId = pickExBtn.getAttribute('data-notan-pick-ex');
			var shell = pickExBtn.closest('.notan-fe-shell');
			activateTab(shell, 'customizer');
			var exSelect = document.querySelector('form[data-notan-customizer-form] select[name="exercise_id"]');
			if (exSelect) {
				exSelect.value = exId;
				syncExerciseOptionToCustomizer(exSelect);
			}
			return;
		}

		var editExBtn = ev.target.closest('[data-notan-edit-ex]');
		if (editExBtn) {
			try {
				var ex = JSON.parse(editExBtn.getAttribute('data-notan-edit-ex') || '{}');
				var eform = document.querySelector('form[data-notan-ex-form]');
				if (eform && ex.id) {
					var dm = ex.default_metrics || {};
					var setEx = function (n, v) { var el = eform.querySelector('[name="' + n + '"]'); if (el) el.value = v == null ? '' : v; };
					setEx('id', ex.id);
					setEx('title', ex.title || '');
					setEx('discipline_code', ex.discipline_code || 'general');
					setEx('muscle_groups', ex.muscle_groups || '');
					setEx('equipment', ex.equipment || '');
					setEx('default_sets', dm.sets != null ? dm.sets : (ex.default_sets || 3));
					setEx('default_reps', (dm.reps != null && dm.reps !== '') ? dm.reps : (ex.default_reps || '10'));
					setEx('default_rest_seconds', dm.rest_seconds != null ? dm.rest_seconds : (ex.default_rest_seconds || 90));
					setEx('video_url', ex.video_url || '');
					setEx('image_url', ex.image_url || '');
					setEx('audio_url', ex.audio_url || '');
					setEx('instructions', ex.instructions || '');
					var exReset = eform.querySelector('[data-notan-ex-reset]');
					if (exReset) exReset.style.display = '';
					eform.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
				}
			} catch (e) {}
			return;
		}

		var resetExBtn = ev.target.closest('[data-notan-ex-reset]');
		if (resetExBtn) {
			var xf = resetExBtn.closest('form');
			if (xf) {
				var xid = xf.querySelector('input[name="id"]');
				if (xid) xid.value = '0';
				xf.reset();
				resetExBtn.style.display = 'none';
			}
			return;
		}

		var delExBtn = ev.target.closest('[data-notan-del-ex]');
		if (delExBtn) {
			ev.preventDefault();
			delExBtn.disabled = true;
			postAjax('notan_academy_delete_exercise', { exercise_id: delExBtn.getAttribute('data-notan-del-ex') }, function () {
				window.location.reload();
			}, function (msg) {
				delExBtn.disabled = false;
				var fb = delExBtn.closest('[data-notan-pane]').querySelector('[data-notan-feedback]');
				showFeedback(fb, msg, true);
			});
			return;
		}

		var chatPickBtn = ev.target.closest('[data-notan-chat-pick]');
		if (chatPickBtn) {
			var uid = chatPickBtn.getAttribute('data-notan-chat-pick');
			var cpane = chatPickBtn.closest('[data-notan-pane]');
			if (cpane) {
				cpane.querySelectorAll('[data-notan-chat-pick]').forEach(function (b) { b.classList.toggle('is-active', b === chatPickBtn); });
				var athSel = cpane.querySelector('[data-notan-chat-athlete]');
				if (athSel && uid) {
					athSel.value = uid;
					loadCoachThread();
				}
			}
			return;
		}

		var attPill = ev.target.closest('[data-notan-att-pill]');
		if (attPill) {
			var grp = attPill.closest('[data-notan-att-row]');
			if (grp) {
				grp.querySelectorAll('[data-notan-att-pill]').forEach(function (b) { b.classList.remove('is-active'); });
				attPill.classList.add('is-active');
				var hid = grp.querySelector('input[type="hidden"]');
				if (hid) hid.value = attPill.getAttribute('data-status') || 'present';
			}
		}
	});

	function filterExercises() {
		var qEl = document.querySelector('[data-notan-ex-search]');
		var cEl = document.querySelector('[data-notan-ex-cat]');
		var qVal = qEl ? qEl.value.trim().toLowerCase() : '';
		var cVal = cEl ? cEl.value : 'all';
		document.querySelectorAll('[data-notan-ex-card]').forEach(function (card) {
			var txt = (card.getAttribute('data-ex-text') || '').toLowerCase();
			var cat = card.getAttribute('data-ex-cat') || 'general';
			var okCat = cVal === 'all' || cat === cVal;
			var okTxt = !qVal || txt.indexOf(qVal) !== -1;
			card.style.display = (okCat && okTxt) ? '' : 'none';
		});
	}

	document.addEventListener('input', function (ev) {
		if (ev.target.matches('[data-notan-ex-search]')) {
			filterExercises();
		}
	});

	// Conditional injury toggle, mutually exclusive workout state, dynamic report schema & coach selectors
	document.addEventListener('change', function (ev) {
		if (ev.target.matches('[data-notan-ex-cat]')) {
			filterExercises();
		}
		if (ev.target.matches('[data-notan-roster-target]')) {
			var rTarget = ev.target.value;
			var rBox = document.querySelector('[data-notan-roster-box]');
			var rSub = document.querySelector('[data-notan-bulk-att-submit]');
			if (!rBox) return;
			if (!rTarget) {
				rBox.innerHTML = '<div class="notan-empty-state">پس از انتخاب کلاس یا دوره، اسامی ورزشکاران نمایش داده می‌شود.</div>';
				if (rSub) rSub.style.display = 'none';
				return;
			}
			rBox.innerHTML = '<p class="notan-fe-meta">در حال بارگذاری لیست ورزشکاران...</p>';
			postAjax('notan_academy_get_roster', { target: rTarget }, function (res) {
				var items = (res && Array.isArray(res.items)) ? res.items : [];
				if (!items.length) {
					rBox.innerHTML = '<div class="notan-empty-state">ورزشکار فعالی در این کلاس یا دوره ثبت‌نام نکرده است.</div>';
					if (rSub) rSub.style.display = 'none';
					return;
				}
				var tbl = '<table class="notan-fe-table"><thead><tr><th>ورزشکار</th><th>وضعیت حضور جلسه</th></tr></thead><tbody>';
				items.forEach(function (row) {
					tbl += '<tr data-notan-att-row><td><strong>' + escapeHtml(row.display_name) + '</strong>'
						+ '<input type="hidden" name="rows[' + escapeHtml(row.user_id) + ']" value="present" /></td>'
						+ '<td><div style="display:inline-flex;gap:6px;flex-wrap:wrap;">'
						+ '<button type="button" class="notan-att-pill is-active" data-notan-att-pill data-status="present">حاضر</button>'
						+ '<button type="button" class="notan-att-pill" data-notan-att-pill data-status="late">تاخیر</button>'
						+ '<button type="button" class="notan-att-pill" data-notan-att-pill data-status="absent">غایب</button>'
						+ '</div></td></tr>';
				});
				tbl += '</tbody></table>';
				rBox.innerHTML = tbl;
				if (rSub) rSub.style.display = '';
			}, function (msg) {
				rBox.innerHTML = '<div class="notan-fe-alert notan-fe-alert--error">' + escapeHtml(msg) + '</div>';
				if (rSub) rSub.style.display = 'none';
			});
		}
		if (ev.target.matches('[data-notan-injury-toggle]')) {
			var box = ev.target.closest('form').querySelector('[data-notan-injury-box]');
			if (box) box.style.display = ev.target.checked ? 'block' : 'none';
		}
		if (ev.target.matches('.notan-workout-log-form input[name="is_completed"]') && ev.target.checked) {
			var missedCb = ev.target.closest('form').querySelector('input[name="missed"]');
			if (missedCb) missedCb.checked = false;
		}
		if (ev.target.matches('.notan-workout-log-form input[name="missed"]') && ev.target.checked) {
			var doneCb = ev.target.closest('form').querySelector('input[name="is_completed"]');
			if (doneCb) doneCb.checked = false;
		}
		if (ev.target.matches('[data-notan-report-type]')) {
			renderDynamicReportFields(ev.target);
		}
		if (ev.target.matches('[data-notan-customizer-assignment]')) {
			loadCoachWorkoutItems();
		}
		if (ev.target.matches('form[data-notan-customizer-form] select[name="exercise_id"]')) {
			syncExerciseOptionToCustomizer(ev.target);
		}
		if (ev.target.matches('[data-notan-chat-athlete]')) {
			loadCoachThread();
		}
	});

	// Generic declarative AJAX forms (`data-notan-ajax="action_name"`) & Bulk Attendance
	document.addEventListener('submit', function (ev) {
		var bulkForm = ev.target.closest('form[data-notan-bulk-att-form]');
		if (bulkForm) {
			ev.preventDefault();
			var bfb = bulkForm.querySelector('[data-notan-feedback]');
			var bbtn = bulkForm.querySelector('button[type="submit"]');
			if (bbtn) bbtn.disabled = true;
			postAjax('notan_academy_record_bulk_attendance', new FormData(bulkForm), function (data) {
				if (bbtn) bbtn.disabled = false;
				showFeedback(bfb, (data && data.message) || 'لیست حضور و غیاب ذخیره شد.', false);
			}, function (msg) {
				if (bbtn) bbtn.disabled = false;
				showFeedback(bfb, msg, true);
			});
			return;
		}
		var form = ev.target.closest('form[data-notan-ajax]');
		if (!form) return;
		ev.preventDefault();

		var action = form.getAttribute('data-notan-ajax');
		var fb = form.querySelector('[data-notan-feedback]') || form.parentElement.querySelector('[data-notan-feedback]');
		var submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
		var origText = submitBtn ? submitBtn.textContent : '';
		if (submitBtn) {
			submitBtn.disabled = true;
			if (submitBtn.tagName === 'BUTTON') {
				submitBtn.textContent = cfg().i18n.loading || 'در حال پردازش...';
			}
		}
		var fd = new FormData(form);

		postAjax(action, fd, function (data) {
			if (submitBtn) {
				submitBtn.disabled = false;
				if (submitBtn.tagName === 'BUTTON') submitBtn.textContent = origText;
			}
			showFeedback(fb, data.message || 'عملیات با موفقیت انجام شد.', false);
			if (action === 'notan_academy_send_otp' && data.mobile) {
				var verifyForm = document.querySelector('form[data-notan-otp-verify]');
				if (verifyForm) {
					var mobInput = verifyForm.querySelector('input[name="mobile"]');
					var codeInput = verifyForm.querySelector('input[name="code"]');
					if (mobInput) mobInput.value = data.mobile;
					if (codeInput) codeInput.focus();
				}
			}
			if (form.hasAttribute('data-notan-coach-chat-form')) {
				var bodyTa = form.querySelector('textarea[name="body"]');
				if (bodyTa) bodyTa.value = '';
				loadCoachThread();
			}
			if (form.hasAttribute('data-notan-customizer-form')) {
				var cidEl = form.querySelector('input[name="id"]');
				if (cidEl) cidEl.value = '0';
				var cReset = form.querySelector('[data-notan-customizer-reset]');
				if (cReset) cReset.style.display = 'none';
				loadCoachWorkoutItems();
			}
			if (data.redirect_url) {
				window.location.href = data.redirect_url;
			} else if (form.hasAttribute('data-notan-reload')) {
				setTimeout(function () { window.location.reload(); }, 600);
			}
		}, function (msg) {
			if (submitBtn) {
				submitBtn.disabled = false;
				if (submitBtn.tagName === 'BUTTON') submitBtn.textContent = origText;
			}
			showFeedback(fb, msg, true);
		});
	});

	document.addEventListener('DOMContentLoaded', function () {
		restoreSavedTabs();
		var repSel = document.querySelector('[data-notan-report-type]');
		if (repSel) {
			renderDynamicReportFields(repSel);
		}
	});
})();
