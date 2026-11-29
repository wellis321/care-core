/* The menu folds behind a Menu button on a phone. Loaded in the head, before the page is drawn, so the menu never flashes open.
   Without this file every link is simply there. */
(function () {
  'use strict';
  document.documentElement.classList.add('js');
  document.addEventListener('DOMContentLoaded', function () {
    var button = document.querySelector('.nav-toggle'), menu = document.getElementById('site-menu');
    if (!button || !menu) return;
    function set(open) { button.setAttribute('aria-expanded', open ? 'true' : 'false'); menu.classList.toggle('is-open', open); }
    button.addEventListener('click', function () { set(button.getAttribute('aria-expanded') !== 'true'); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && button.getAttribute('aria-expanded') === 'true') { set(false); button.focus(); } });
    window.matchMedia('(max-width: 48rem)').addEventListener('change', function () { set(false); });
  });
})();
