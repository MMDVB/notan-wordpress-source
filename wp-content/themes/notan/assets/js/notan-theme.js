/**
 * Notan Theme Scripts
 * اسکریپت سبک برای کنترل منوی موبایل و همگام‌سازی اعلان افزودن به سبد ووکامرس.
 */
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    var toggleBtn = document.getElementById('notan-mobile-toggle');
    var mobileMenu = document.getElementById('notan-mobile-menu');

    if (toggleBtn && mobileMenu) {
      toggleBtn.addEventListener('click', function () {
        var isHidden = mobileMenu.classList.contains('hidden');
        mobileMenu.classList.toggle('hidden', !isHidden);
        toggleBtn.setAttribute('aria-expanded', isHidden ? 'true' : 'false');
      });
    }
  });
})();
