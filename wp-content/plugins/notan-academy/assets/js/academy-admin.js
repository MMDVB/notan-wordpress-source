(function () {
	'use strict';

	var mediaStrings = window.notanAcademyAdminMedia || {
		modalTitle: 'انتخاب یا بارگذاری تصویر دوره',
		buttonText: 'انتخاب تصویر دوره',
		selectLabel: 'انتخاب از کتابخانه رسانه',
		changeLabel: 'تغییر تصویر',
		emptyText: 'هنوز تصویری برای این دوره انتخاب نشده است.',
		invalidTypeError: 'لطفاً فقط یک فایل تصویر معتبر (JPG، PNG، WEBP یا GIF) انتخاب کنید.'
	};

	var uiStrings = window.notanAcademyAdminUI || {
		confirmDefault: 'آیا از انجام این عملیات اطمینان دارید؟',
		loadingLabel: 'در حال پردازش...'
	};

	function initSidebarDrawer() {
		var wrap = document.querySelector('.notan-admin-wrap');
		var toggleBtn = document.querySelector('[data-notan-sidebar-toggle]');
		var closeBtn = document.querySelector('[data-notan-sidebar-close]');
		var backdrop = document.querySelector('[data-notan-sidebar-backdrop]');

		if (!wrap || !toggleBtn) {
			return;
		}

		function setSidebarOpen(open) {
			if (open) {
				wrap.classList.add('is-sidebar-open');
				toggleBtn.setAttribute('aria-expanded', 'true');
			} else {
				wrap.classList.remove('is-sidebar-open');
				toggleBtn.setAttribute('aria-expanded', 'false');
			}
		}

		toggleBtn.addEventListener('click', function () {
			setSidebarOpen(!wrap.classList.contains('is-sidebar-open'));
		});

		if (closeBtn) {
			closeBtn.addEventListener('click', function () {
				setSidebarOpen(false);
			});
		}

		if (backdrop) {
			backdrop.addEventListener('click', function () {
				setSidebarOpen(false);
			});
		}

		document.addEventListener('keydown', function (ev) {
			if (ev.key === 'Escape' && wrap.classList.contains('is-sidebar-open')) {
				setSidebarOpen(false);
			}
		});
	}

	function initFormDrawers() {
		var toggles = document.querySelectorAll('[data-notan-drawer-toggle]');
		var closes = document.querySelectorAll('[data-notan-drawer-close]');

		function setDrawerState(drawer, open, shouldScroll) {
			if (!drawer) {
				return;
			}
			if (open) {
				drawer.hidden = false;
				drawer.classList.add('is-open');
				drawer.setAttribute('data-open', 'true');
				if (shouldScroll && typeof drawer.scrollIntoView === 'function') {
					drawer.scrollIntoView({ behavior: 'smooth', block: 'start' });
				}
				var firstField = drawer.querySelector('input:not([type="hidden"]), select, textarea');
				if (firstField && shouldScroll) {
					setTimeout(function () {
						firstField.focus();
					}, 120);
				}
			} else {
				drawer.hidden = true;
				drawer.classList.remove('is-open');
				drawer.setAttribute('data-open', 'false');
			}
		}

		for (var i = 0; i < toggles.length; i++) {
			toggles[i].addEventListener('click', function (ev) {
				var targetId = ev.currentTarget.getAttribute('data-notan-drawer-toggle');
				if (!targetId) {
					return;
				}
				var drawer = document.getElementById(targetId);
				if (!drawer) {
					return;
				}
				var isOpen = drawer.classList.contains('is-open') && !drawer.hidden;
				setDrawerState(drawer, !isOpen, !isOpen);
			});
		}

		for (var j = 0; j < closes.length; j++) {
			closes[j].addEventListener('click', function (ev) {
				var targetId = ev.currentTarget.getAttribute('data-notan-drawer-close');
				var drawer = targetId ? document.getElementById(targetId) : ev.currentTarget.closest('[data-notan-drawer]');
				setDrawerState(drawer, false, false);
			});
		}

		document.addEventListener('keydown', function (ev) {
			if (ev.key !== 'Escape') {
				return;
			}
			var openDrawers = document.querySelectorAll('[data-notan-drawer].is-open');
			for (var k = 0; k < openDrawers.length; k++) {
				// Leave auto-opened edit drawers open unless user explicitly clicks back.
				if (openDrawers[k].getAttribute('data-open') === 'true' && !openDrawers[k].querySelector('[data-notan-drawer-close]')) {
					continue;
				}
				setDrawerState(openDrawers[k], false, false);
			}
		});
	}

	function initConfirmModal() {
		var modal = document.getElementById('notan-admin-confirm-modal');
		var msgEl = modal ? modal.querySelector('[data-notan-confirm-message]') : null;
		var acceptBtn = modal ? modal.querySelector('[data-notan-confirm-accept]') : null;
		var cancelBtns = modal ? modal.querySelectorAll('[data-notan-confirm-cancel]') : [];
		var pendingForm = null;

		function closeModal() {
			if (!modal) {
				return;
			}
			modal.hidden = true;
			pendingForm = null;
		}

		if (cancelBtns.length) {
			for (var i = 0; i < cancelBtns.length; i++) {
				cancelBtns[i].addEventListener('click', closeModal);
			}
		}

		if (modal) {
			modal.addEventListener('click', function (ev) {
				if (ev.target === modal) {
					closeModal();
				}
			});
		}

		if (acceptBtn) {
			acceptBtn.addEventListener('click', function () {
				if (!pendingForm) {
					closeModal();
					return;
				}
				var targetForm = pendingForm;
				targetForm.setAttribute('data-notan-confirmed', '1');
				closeModal();
				targetForm.submit();
			});
		}

		document.addEventListener('keydown', function (ev) {
			if (ev.key === 'Escape' && modal && !modal.hidden) {
				closeModal();
			}
		});

		document.addEventListener('submit', function (ev) {
			var form = ev.target;
			if (!form || form.tagName !== 'FORM') {
				return;
			}
			var confirmText = form.getAttribute('data-notan-confirm');
			if (!confirmText || form.getAttribute('data-notan-confirmed') === '1') {
				return;
			}
			if (!modal || !msgEl || !acceptBtn) {
				if (!window.confirm(confirmText || uiStrings.confirmDefault)) {
					ev.preventDefault();
				}
				return;
			}
			ev.preventDefault();
			pendingForm = form;
			msgEl.textContent = confirmText || uiStrings.confirmDefault;
			modal.hidden = false;
			acceptBtn.focus();
		});
	}

	function initFormPendingState() {
		var wrap = document.querySelector('.notan-admin-wrap');
		if (!wrap) {
			return;
		}
		wrap.addEventListener('submit', function (ev) {
			var form = ev.target;
			if (!form || form.tagName !== 'FORM') {
				return;
			}
			if (ev.defaultPrevented || form.hasAttribute('data-notan-no-loading')) {
				return;
			}
			if (form.getAttribute('data-notan-confirm') && form.getAttribute('data-notan-confirmed') !== '1') {
				return;
			}
			var opInput = form.querySelector('input[name="notan_admin_op"]');
			if (opInput && String(opInput.value).indexOf('export_') === 0) {
				return;
			}
			var submitter = ev.submitter || form.querySelector('button[type="submit"], input[type="submit"]');
			if (submitter) {
				setTimeout(function () {
					submitter.disabled = true;
					submitter.setAttribute('aria-busy', 'true');
				}, 10);
			}
		});
	}

	function initCourseMediaPicker(picker) {
		var idInput = picker.querySelector('[data-notan-media-id]');
		var removeFlag = picker.querySelector('[data-notan-media-remove-flag]');
		var fileInput = picker.querySelector('[data-notan-media-file]');
		var previewBox = picker.querySelector('[data-notan-media-preview]');
		var selectBtn = picker.querySelector('[data-notan-media-select]');
		var removeBtn = picker.querySelector('[data-notan-media-remove]');
		var errorBox = picker.querySelector('[data-notan-media-error]');
		var fileNameEl = picker.querySelector('[data-notan-media-filename]');
		var mediaFrame = null;

		if (!idInput || !previewBox || !selectBtn || !removeBtn) {
			return;
		}

		function setError(msg) {
			if (!errorBox) {
				return;
			}
			if (msg) {
				errorBox.textContent = msg;
				errorBox.style.display = 'block';
			} else {
				errorBox.textContent = '';
				errorBox.style.display = 'none';
			}
		}

		function showImage(src, altText, captionText) {
			previewBox.innerHTML = '';
			var img = document.createElement('img');
			img.src = src;
			img.alt = altText || '';
			previewBox.appendChild(img);
			previewBox.classList.add('has-image');
			selectBtn.textContent = mediaStrings.changeLabel;
			removeBtn.style.display = '';
			if (fileNameEl) {
				fileNameEl.textContent = captionText || '';
				fileNameEl.style.display = captionText ? 'block' : 'none';
			}
		}

		function clearImage() {
			previewBox.innerHTML = '';
			var emptySpan = document.createElement('span');
			emptySpan.className = 'notan-media-empty-label';
			emptySpan.textContent = mediaStrings.emptyText;
			previewBox.appendChild(emptySpan);
			previewBox.classList.remove('has-image');
			selectBtn.textContent = mediaStrings.selectLabel;
			removeBtn.style.display = 'none';
			if (fileNameEl) {
				fileNameEl.textContent = '';
				fileNameEl.style.display = 'none';
			}
		}

		selectBtn.addEventListener('click', function (ev) {
			ev.preventDefault();
			setError('');

			if (typeof window.wp === 'undefined' || !window.wp.media) {
				if (fileInput) {
					fileInput.click();
				}
				return;
			}

			if (!mediaFrame) {
				mediaFrame = window.wp.media({
					title: mediaStrings.modalTitle,
					library: { type: 'image' },
					button: { text: mediaStrings.buttonText },
					multiple: false
				});

				mediaFrame.on('select', function () {
					var selection = mediaFrame.state().get('selection').first();
					if (!selection) {
						return;
					}
					var attachment = selection.toJSON();
					if (!attachment || !attachment.id) {
						return;
					}
					if (attachment.type && attachment.type !== 'image') {
						setError(mediaStrings.invalidTypeError);
						return;
					}

					var previewUrl = '';
					if (attachment.sizes) {
						if (attachment.sizes.medium_large && attachment.sizes.medium_large.url) {
							previewUrl = attachment.sizes.medium_large.url;
						} else if (attachment.sizes.medium && attachment.sizes.medium.url) {
							previewUrl = attachment.sizes.medium.url;
						} else if (attachment.sizes.thumbnail && attachment.sizes.thumbnail.url) {
							previewUrl = attachment.sizes.thumbnail.url;
						}
					}
					if (!previewUrl) {
						previewUrl = attachment.url || '';
					}

					idInput.value = String(attachment.id);
					if (removeFlag) {
						removeFlag.value = '0';
					}
					if (fileInput) {
						fileInput.value = '';
					}

					showImage(previewUrl, attachment.alt || attachment.title || '', attachment.filename || '');
				});
			}

			mediaFrame.open();
		});

		removeBtn.addEventListener('click', function (ev) {
			ev.preventDefault();
			setError('');
			idInput.value = '0';
			if (removeFlag) {
				removeFlag.value = '1';
			}
			if (fileInput) {
				fileInput.value = '';
			}
			clearImage();
		});

		if (fileInput) {
			fileInput.addEventListener('change', function () {
				setError('');
				var file = fileInput.files && fileInput.files[0];
				if (!file) {
					return;
				}
				var allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
				if (file.type && allowed.indexOf(file.type.toLowerCase()) === -1) {
					setError(mediaStrings.invalidTypeError);
					fileInput.value = '';
					return;
				}

				idInput.value = '0';
				if (removeFlag) {
					removeFlag.value = '0';
				}

				if (typeof window.FileReader !== 'undefined') {
					var reader = new window.FileReader();
					reader.onload = function (loadEv) {
						if (loadEv && loadEv.target && loadEv.target.result) {
							showImage(String(loadEv.target.result), file.name, file.name);
						}
					};
					reader.readAsDataURL(file);
				} else if (window.URL && typeof window.URL.createObjectURL === 'function') {
					showImage(window.URL.createObjectURL(file), file.name, file.name);
				}
			});
		}
	}

	document.addEventListener('DOMContentLoaded', function () {
		initSidebarDrawer();
		initFormDrawers();
		initConfirmModal();
		initFormPendingState();

		var pickers = document.querySelectorAll('[data-notan-course-media]');
		for (var i = 0; i < pickers.length; i++) {
			initCourseMediaPicker(pickers[i]);
		}
	});
})();
