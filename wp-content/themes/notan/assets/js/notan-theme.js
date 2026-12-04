/**
 * Notan Theme Scripts
 * کنترل منوی موبایل، نوار جستجوی هدر، انتخابگر تعداد محصول ووکامرس، علاقه‌مندی‌ها و خبرنامه فوتر.
 */
(function () {
  'use strict';

  function loadWishlist() {
    try {
      var raw = window.localStorage.getItem('notan_wishlist_ids');
      var arr = raw ? JSON.parse(raw) : [];
      return Array.isArray(arr) ? arr : [];
    } catch (e) {
      return [];
    }
  }

  function saveWishlist(ids) {
    try {
      window.localStorage.setItem('notan_wishlist_ids', JSON.stringify(ids));
    } catch (e) {}
  }

  document.addEventListener('DOMContentLoaded', function () {
    // 1. Mobile navigation drawer
    var toggleBtn = document.getElementById('notan-mobile-toggle');
    var mobileMenu = document.getElementById('notan-mobile-menu');
    if (toggleBtn && mobileMenu) {
      toggleBtn.addEventListener('click', function () {
        var isHidden = mobileMenu.classList.contains('hidden');
        mobileMenu.classList.toggle('hidden', !isHidden);
        toggleBtn.setAttribute('aria-expanded', isHidden ? 'true' : 'false');
      });
    }

    // 2. Header search toggle
    var searchBtn = document.getElementById('notan-header-search-toggle');
    var searchBar = document.getElementById('notan-header-search-bar');
    if (searchBtn && searchBar) {
      searchBtn.addEventListener('click', function () {
        var isHidden = searchBar.classList.contains('hidden');
        searchBar.classList.toggle('hidden', !isHidden);
        searchBtn.setAttribute('aria-expanded', isHidden ? 'true' : 'false');
        if (isHidden) {
          var input = searchBar.querySelector('input[type="search"]');
          if (input) input.focus();
        }
      });
    }

    // 3. Product wishlist toggle (client persistence)
    var savedIds = loadWishlist();
    document.querySelectorAll('.notan-wishlist-btn[data-product-id]').forEach(function (btn) {
      var pid = String(btn.getAttribute('data-product-id') || '');
      if (savedIds.indexOf(pid) !== -1) {
        btn.classList.add('is-liked');
        btn.setAttribute('aria-pressed', 'true');
      }
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var list = loadWishlist();
        var idx = list.indexOf(pid);
        if (idx === -1) {
          list.push(pid);
          btn.classList.add('is-liked');
          btn.setAttribute('aria-pressed', 'true');
        } else {
          list.splice(idx, 1);
          btn.classList.remove('is-liked');
          btn.setAttribute('aria-pressed', 'false');
        }
        saveWishlist(list);
      });
    });

    // 4. WooCommerce quantity stepper enhancement
    document.querySelectorAll('.woocommerce .quantity').forEach(function (wrap) {
      if (wrap.getAttribute('data-notan-stepper') === '1') return;
      var input = wrap.querySelector('input.qty');
      if (!input || input.type === 'hidden') return;
      wrap.setAttribute('data-notan-stepper', '1');
      wrap.classList.add('notan-qty-stepper');

      var decBtn = document.createElement('button');
      decBtn.type = 'button';
      decBtn.textContent = '−';
      decBtn.setAttribute('aria-label', 'کاهش تعداد');

      var incBtn = document.createElement('button');
      incBtn.type = 'button';
      incBtn.textContent = '+';
      incBtn.setAttribute('aria-label', 'افزایش تعداد');

      decBtn.addEventListener('click', function () {
        var min = parseFloat(input.min || '1');
        var step = parseFloat(input.step || '1');
        var val = parseFloat(input.value || '1');
        var next = isNaN(val) ? min : Math.max(min, val - step);
        input.value = String(next);
        input.dispatchEvent(new Event('change', { bubbles: true }));
      });

      incBtn.addEventListener('click', function () {
        var maxAttr = input.max !== '' ? parseFloat(input.max) : Infinity;
        var step = parseFloat(input.step || '1');
        var val = parseFloat(input.value || '1');
        var next = isNaN(val) ? 1 : Math.min(maxAttr, val + step);
        input.value = String(next);
        input.dispatchEvent(new Event('change', { bubbles: true }));
      });

      wrap.insertBefore(decBtn, input);
      wrap.appendChild(incBtn);
    });

    // 5. Footer newsletter AJAX form
    var newsForm = document.getElementById('notan-footer-newsletter');
    var newsMsg = document.getElementById('notan-footer-newsletter-msg');
    if (newsForm && newsMsg) {
      newsForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var emailInput = newsForm.querySelector('input[type="email"]');
        if (!emailInput || !emailInput.value.trim()) return;
        var fd = new FormData();
        fd.append('action', 'notan_newsletter_subscribe');
        fd.append('nonce', newsForm.getAttribute('data-nonce') || '');
        fd.append('email', emailInput.value.trim());

        newsMsg.style.display = 'block';
        newsMsg.textContent = 'در حال ثبت...';

        fetch(newsForm.getAttribute('data-ajax-url') || '/wp-admin/admin-ajax.php', {
          method: 'POST',
          credentials: 'same-origin',
          body: fd
        })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            newsMsg.style.display = 'block';
            if (res && res.success) {
              newsMsg.textContent = (res.data && res.data.message) ? res.data.message : 'ثبت شد.';
              emailInput.value = '';
            } else {
              newsMsg.textContent = (res && res.data && res.data.message) ? res.data.message : 'خطا در ثبت ایمیل.';
            }
          })
          .catch(function () {
            newsMsg.style.display = 'block';
            newsMsg.textContent = 'خطا در ارتباط با سرور.';
          });
      });
    }
  });
})();
