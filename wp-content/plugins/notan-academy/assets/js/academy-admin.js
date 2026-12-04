(function () {
	'use strict';

	var strings = window.notanAcademyAdminMedia || {
		modalTitle: 'انتخاب یا بارگذاری تصویر دوره',
		buttonText: 'انتخاب تصویر دوره',
		selectLabel: 'انتخاب از کتابخانه رسانه',
		changeLabel: 'تغییر تصویر',
		emptyText: 'هنوز تصویری برای این دوره انتخاب نشده است.',
		invalidTypeError: 'لطفاً فقط یک فایل تصویر معتبر (JPG، PNG، WEBP یا GIF) انتخاب کنید.'
	};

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
			selectBtn.textContent = strings.changeLabel;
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
			emptySpan.textContent = strings.emptyText;
			previewBox.appendChild(emptySpan);
			previewBox.classList.remove('has-image');
			selectBtn.textContent = strings.selectLabel;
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
					title: strings.modalTitle,
					library: { type: 'image' },
					button: { text: strings.buttonText },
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
						setError(strings.invalidTypeError);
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
					setError(strings.invalidTypeError);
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
		var pickers = document.querySelectorAll('[data-notan-course-media]');
		for (var i = 0; i < pickers.length; i++) {
			initCourseMediaPicker(pickers[i]);
		}
	});
})();
