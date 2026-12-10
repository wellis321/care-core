// Nothing typed is lost to being signed out. Before a form with writing in it is sent, ask the server whether this person is
// still signed in. If not, send nothing: the words stay on the screen, they sign in again in a new tab, come back and press the
// button again. Nothing is stored on the device. (The same file in Care, Incident, Improvement and Policy Core.)
(function () {
  'use strict';
  var meta = document.querySelector('meta[name="keep-work"]');
  if (!meta || !window.fetch || !HTMLFormElement.prototype.requestSubmit) return;
  var passing = null, busy = false;
  var SIGN_IN = '<a href="/login" target="_blank" rel="noopener">Sign in again in a new tab</a>, then come back to this one and press the button again.';
  var MESSAGES = {
    out: '<strong>Not saved yet: you have been signed out.</strong> What you typed is still here. ' + SIGN_IN,
    other: '<strong>Not saved: someone else is now signed in on this device.</strong> What you typed is still here. Ask them to sign out, then ' + SIGN_IN,
    offline: '<strong>Not saved: we could not reach the server.</strong> What you typed is still here. Check your connection and press the button again.'
  };

  function tell(form, kind) {
    var box = form.querySelector('.keep-work-notice');
    if (!box) {
      box = document.createElement('div');
      box.className = 'alert alert-error keep-work-notice';
      box.setAttribute('role', 'alert');
      box.setAttribute('tabindex', '-1');
      form.appendChild(box);
    }
    box.innerHTML = '<p>' + MESSAGES[kind] + '</p>';
    box.focus();
  }

  // Capture, so that nothing else (a "Are you sure?", an unsaved-changes flag) runs until the form is really going.
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (form === passing) return;
    // getAttribute, because a field called "method" would hide form.method.
    if ((form.getAttribute('method') || '').toLowerCase() !== 'post') return;
    if (!form.querySelector('textarea, input[type="text"], input:not([type]), input[type="file"]')) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    if (busy) return;
    busy = true;
    var button = e.submitter;
    fetch('/session/state', { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { if (!r.ok) throw new Error('state'); return r.json(); })
      .then(function (s) {
        busy = false;
        if (String(s.user) !== meta.content) { tell(form, s.user ? 'other' : 'out'); return; }
        // Signing in again made a new security token: give it to every form on the page.
        document.querySelectorAll('input[name="_csrf"]').forEach(function (i) { i.value = s.csrf; });
        var m = document.querySelector('meta[name="csrf"]'); if (m) m.setAttribute('content', s.csrf);
        var box = form.querySelector('.keep-work-notice'); if (box) box.remove();
        passing = form;
        if (button) form.requestSubmit(button); else form.requestSubmit();
        passing = null;
      })
      .catch(function () { busy = false; passing = null; tell(form, 'offline'); });
  }, true);
})();
