/* Atrium2: switch phone notifications on or off (More page). */
(function () {
  'use strict';
  var box = document.getElementById('c-push');
  if (!box) return;
  var state = document.getElementById('c-push-state');
  var on = document.getElementById('c-push-on'), off = document.getElementById('c-push-off'), test = document.getElementById('c-push-test');
  var ios = /iPhone|iPad|iPod/.test(navigator.userAgent);
  var standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone;

  function say(text) { state.textContent = text; }
  function post(fields) {
    var body = new URLSearchParams(fields);
    return fetch('push.php', { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF': box.dataset.csrf }, body: body })
      .then(function (r) { return r.json(); });
  }
  function keyBytes(b64) {
    var s = atob(b64.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((b64.length + 3) % 4));
    var out = new Uint8Array(s.length);
    for (var i = 0; i < s.length; i++) out[i] = s.charCodeAt(i);
    return out;
  }
  function b64(buf) {
    return btoa(String.fromCharCode.apply(null, new Uint8Array(buf))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }
  function show(subscribed) {
    on.hidden = subscribed; off.hidden = !subscribed; test.hidden = !subscribed;
    say(subscribed ? 'On for this phone ✓' : 'Off for this phone.');
  }

  if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
    if (ios && !standalone) { document.getElementById('c-push-ios').hidden = false; say('Not available until Atrium is on your home screen.'); }
    else say('This browser can\'t show notifications.');
    return;
  }

  navigator.serviceWorker.register('sw.js').then(function (reg) {
    return reg.pushManager.getSubscription().then(function (sub) {
      if (sub) post({ action: 'subscribe', endpoint: sub.endpoint, p256dh: b64(sub.getKey('p256dh')), auth: b64(sub.getKey('auth')) });
      show(!!sub);
      if (Notification.permission === 'denied') say('Notifications are blocked for this site in your phone\'s settings.');

      on.addEventListener('click', function () {
        on.disabled = true;
        Notification.requestPermission().then(function (perm) {
          if (perm !== 'granted') { on.disabled = false; say('Notifications weren\'t allowed. You can change this in your phone\'s settings.'); return; }
          return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(box.dataset.key) }).then(function (s) {
            return post({ action: 'subscribe', endpoint: s.endpoint, p256dh: b64(s.getKey('p256dh')), auth: b64(s.getKey('auth')) });
          }).then(function (j) { on.disabled = false; if (j && j.ok) { show(true); } else { say((j && j.error) || 'Something went wrong.'); } });
        }).catch(function () { on.disabled = false; say('Couldn\'t switch on notifications on this phone.'); });
      });
      off.addEventListener('click', function () {
        reg.pushManager.getSubscription().then(function (s) {
          if (!s) return show(false);
          return post({ action: 'unsubscribe', endpoint: s.endpoint }).then(function () { return s.unsubscribe(); }).then(function () { show(false); });
        });
      });
      test.addEventListener('click', function () {
        test.disabled = true;
        post({ action: 'test' }).then(function () { test.disabled = false; say('Test sent. It should arrive in a few seconds.'); });
      });
    });
  }).catch(function () { say('Couldn\'t set up notifications on this phone.'); });
})();
