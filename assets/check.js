/* Atrium2 checklist screen.
 * Same model as Gather Kids' leaders' page: the server sends the whole view as JSON and we redraw.
 * Taps change the screen straight away and go into a queue kept on the phone, so a building with
 * no signal loses nothing: the queue is sent, in order, whenever there is a connection.
 */
(function () {
  'use strict';

  var app = document.getElementById('c-app');
  if (!app) return;
  var csrf = app.dataset.csrf;
  var view = JSON.parse(app.dataset.view);
  var screen = document.getElementById('c-screen');
  var errorBox = document.getElementById('c-error');
  var offlineBox = document.getElementById('c-offline');
  var key = 'atrium-queue-' + view.duty + '-' + view.date;
  var queue = load();
  var sending = false;
  var local = { finishing: null, noteFor: null, note: '' };
  var verb = view.duty === 'unlock' ? { done: 'Unlocked', cant: "I can't unlock", past: 'Unlocked', fail: "Couldn't unlock" }
                                    : { done: 'Locked up', cant: "I can't lock up", past: 'Locked up', fail: "Couldn't lock up" };

  function load() {
    try { return JSON.parse(localStorage.getItem(key) || '[]'); } catch (e) { return []; }
  }
  function save() {
    try { localStorage.setItem(key, JSON.stringify(queue)); } catch (e) { /* private mode: queue lives in memory */ }
  }

  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text != null) n.textContent = text;
    return n;
  }
  function button(cls, text, onClick) {
    var b = el('button', cls, text);
    b.type = 'button';
    b.addEventListener('click', onClick);
    return b;
  }
  function showError(msg) {
    errorBox.textContent = msg || '';
    errorBox.hidden = !msg;
  }

  // --- Talking to the server

  function post(fields) {
    var body = new URLSearchParams(fields);
    body.set('duty', view.duty);
    body.set('date', view.date);
    return fetch('api.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'X-CSRF': csrf, 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    }).then(function (r) {
      return r.json().then(function (j) { j.httpStatus = r.status; return j; });
    });
  }

  // Apply a queued change to the local view so the screen shows it before the server answers.
  function applyLocal(change) {
    if (change.action === 'start' && !view.run) {
      view.run = { id: 0, finished: false };
    }
    if (change.action === 'tick') {
      if (!view.run) view.run = { id: 0, finished: false };
      view.items.forEach(function (it) {
        if (String(it.id) === String(change.item)) { it.state = change.state; it.note = change.note || ''; }
      });
    }
    if (change.action === 'reopen' && view.run) {
      view.run.finished = false;
      local.note = view.run.note || '';
      local.noteFor = view.run.noteFor || null;
    }
    if (change.action === 'finish') {
      view.run = view.run || { id: 0 };
      view.run.finished = true;
      view.run.outcome = change.outcome;
      view.run.note = change.note;
      view.run.noteFor = change.note ? change.note_for : null;
      view.run.finishedBy = app.dataset.me;
      var d = new Date();
      view.run.finishedAt = ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2);
    }
  }

  function enqueue(change) {
    // A later tick of the same item replaces an unsent earlier one.
    if (change.action === 'tick') {
      queue = queue.filter(function (q) { return !(q.action === 'tick' && String(q.item) === String(change.item)); });
    }
    queue.push(change);
    save();
    applyLocal(change);
    draw();
    flush();
  }

  function flush() {
    if (sending || !queue.length) return;
    sending = true;
    var change = queue[0];
    post(change).then(function (j) {
      sending = false;
      offlineBox.hidden = true;
      if (j.httpStatus === 401 || j.httpStatus === 403) {
        showError(j.error);
        return; // keep the queue: the person can sign in again and nothing is lost
      }
      queue.shift();
      save();
      if (!j.ok) showError(j.error); else showError('');
      if (!queue.length && j.items) { view = j; draw(); }
      flush();
    }, function () {
      sending = false;
      offlineBox.hidden = false;
      setTimeout(flush, 8000);
    });
  }

  function refresh() {
    if (sending || queue.length || document.hidden || typing()) return;
    post({ action: 'view' }).then(function (j) {
      if (j.ok && !queue.length) { view = j; draw(); }
    }, function () {});
  }
  function typing() {
    var a = document.activeElement;
    return a && (a.tagName === 'TEXTAREA' || a.tagName === 'INPUT');
  }

  // --- Drawing

  function counts() {
    var done = 0, issues = 0;
    view.items.forEach(function (it) {
      if (it.state === 'done') done++;
      if (it.state === 'issue') issues++;
    });
    return { done: done, issues: issues, total: view.items.length, left: view.items.length - done - issues };
  }

  function header() {
    var card = el('section', 'c-card c-intro');
    card.appendChild(el('p', 'c-label', view.dateLabel + ' · due ' + view.due));
    card.appendChild(el('p', 'c-lead', view.assigned ? 'On the rota: ' + view.assigned : 'Nobody is on the rota for this.'));
    return card;
  }

  function drawIntro() {
    var card = header();
    card.appendChild(el('p', 'c-small', view.items.length + ' things to check. Tap each one as you go.'));
    card.appendChild(button('a-btn c-big', 'Start', function () { enqueue({ action: 'start' }); }));
    screen.appendChild(card);
    screen.appendChild(button('a-btn secondary c-big c-cant', verb.cant, function () { local.finishing = 'cant'; draw(); }));
  }

  function drawList() {
    var c = counts();
    var status = el('section', 'c-progress' + (c.left === 0 ? ' is-done' : ''));
    status.appendChild(el('p', 'c-progress-count', (c.done + c.issues) + ' of ' + c.total + ' checked'));
    if (c.issues) status.appendChild(el('p', 'c-small', c.issues + (c.issues === 1 ? ' issue' : ' issues') + ' to report'));
    var bar = el('div', 'c-bar');
    var fill = el('span');
    fill.style.width = (c.total ? Math.round((c.done + c.issues) * 100 / c.total) : 0) + '%';
    bar.appendChild(fill);
    status.appendChild(bar);
    screen.appendChild(status);

    var list = el('section', 'c-list');
    view.items.forEach(function (it) {
      var row = el('div', 'c-item');
      var panel = el('div', 'c-panel is-' + it.state);
      panel.appendChild(el('span', 'c-panel-name', it.label));
      var labels = { todo: 'Done?', done: '✓ Done', issue: '⚠ Issue' };
      var next = { todo: 'done', done: 'issue', issue: 'todo' };
      var b = button('c-panel-btn', labels[it.state], function () {
        enqueue({ action: 'tick', item: it.id, state: next[it.state], note: next[it.state] === 'issue' ? it.note : '' });
        if (next[it.state] === 'issue') {
          setTimeout(function () { var t = document.getElementById('c-note-' + it.id); if (t) t.focus(); }, 30);
        }
      });
      b.setAttribute('aria-label', it.label + ': ' + labels[it.state] + '. Tap to change.');
      panel.appendChild(b);
      row.appendChild(panel);
      if (it.state === 'issue') {
        var note = el('textarea', 'c-issue-note');
        note.id = 'c-note-' + it.id;
        note.rows = 2;
        note.placeholder = "What's wrong? (optional)";
        note.value = it.note || '';
        note.addEventListener('change', function () {
          enqueue({ action: 'tick', item: it.id, state: 'issue', note: note.value });
        });
        row.appendChild(note);
        if (it.reported) row.appendChild(el('p', 'c-small c-known', it.reported));
      }
      list.appendChild(row);
    });
    screen.appendChild(list);
    screen.appendChild(el('p', 'c-small c-center', 'Tap once for done, again for an issue, again to clear.'));

    var foot = el('div', 'c-actionbar');
    var go = button('a-btn c-big', verb.done + ' ✓', function () { local.finishing = 'done'; draw(); window.scrollTo(0, 0); });
    go.disabled = c.left > 0;
    if (c.left > 0) go.textContent = c.left + ' still to check';
    foot.appendChild(go);
    foot.appendChild(button('a-btn secondary c-cant', verb.cant, function () { local.finishing = 'cant'; draw(); window.scrollTo(0, 0); }));
    screen.appendChild(foot);
  }

  function drawFinish() {
    var cant = local.finishing === 'cant';
    var card = el('section', 'c-card c-form');
    card.appendChild(el('h2', null, cant ? verb.fail : verb.done + ': anything to pass on?'));
    if (cant) card.appendChild(el('p', 'c-small', "Say what's wrong. We'll show it straight away to the people you choose."));
    var label = el('label', null, cant ? "What's wrong?" : 'Note (optional)');
    var text = el('textarea');
    text.rows = 4;
    text.value = local.note;
    text.placeholder = cant ? 'e.g. Key won\'t turn in the front door' : 'e.g. Boiler making a noise; left the hall heating on for the 7pm group';
    text.addEventListener('input', function () { local.note = text.value; sendBtn.disabled = cant && !text.value.trim(); });
    label.appendChild(text);
    card.appendChild(label);

    card.appendChild(el('p', 'c-field-label', 'Who should see it?'));
    var pills = el('div', 'c-pills');
    if (!local.noteFor) local.noteFor = cant ? 'coordinators' : (view.nextName ? 'next' : 'coordinators');
    [['next', 'Next keyholder' + (view.nextName ? ' (' + view.nextName.split(' ')[0] + ')' : '')],
     ['coordinators', 'Co-ordinators'], ['all', 'Everyone']].forEach(function (p) {
      var b = button('c-pill' + (local.noteFor === p[0] ? ' is-on' : ''), p[1], function () { local.noteFor = p[0]; draw(); });
      b.setAttribute('aria-pressed', local.noteFor === p[0] ? 'true' : 'false');
      pills.appendChild(b);
    });
    card.appendChild(pills);
    if (local.noteFor === 'next' && !view.nextName) card.appendChild(el('p', 'c-small', 'Nobody has the next duty yet, so the co-ordinators will see it.'));

    var sendBtn = button('a-btn c-big' + (cant ? ' c-danger' : ''), cant ? 'Send' : (local.note.trim() ? 'Send and finish' : 'Finish'), function () {
      enqueue({ action: 'finish', outcome: local.finishing, note: local.note.trim(), note_for: local.noteFor });
      local.finishing = null;
    });
    sendBtn.disabled = cant && !local.note.trim();
    text.addEventListener('input', function () { if (!cant) sendBtn.textContent = text.value.trim() ? 'Send and finish' : 'Finish'; });
    card.appendChild(sendBtn);
    card.appendChild(button('a-btn secondary c-big', 'Back to the checklist', function () { local.finishing = null; draw(); }));
    screen.appendChild(card);
  }

  function drawDone() {
    var r = view.run;
    var ok = r.outcome === 'done';
    var card = el('section', 'c-card c-done' + (ok ? '' : ' is-bad'));
    card.appendChild(el('div', 'c-tick', ok ? '✓' : '!'));
    card.appendChild(el('h2', null, (ok ? verb.past : verb.fail) + (r.finishedAt ? ' at ' + r.finishedAt : '')));
    if (r.finishedBy) card.appendChild(el('p', 'c-small', 'by ' + r.finishedBy));
    var issues = view.items.filter(function (it) { return it.state === 'issue'; });
    issues.forEach(function (it) { card.appendChild(el('p', 'c-issue-line', '⚠ ' + it.label + (it.note ? ': ' + it.note : ''))); });
    if (r.note) {
      var names = { next: 'the next keyholder', coordinators: 'the co-ordinators', all: 'everyone' };
      card.appendChild(el('p', 'c-note-text', '“' + r.note + '”'));
      card.appendChild(el('p', 'c-small', 'Shown to ' + (names[r.noteFor] || 'the co-ordinators') + '.'));
    }
    if (queue.length) card.appendChild(el('p', 'c-small', 'Sending…'));
    if (view.canReopen && !queue.length) {
      card.appendChild(button('a-btn secondary c-big', 'Reopen to correct it', function () {
        if (confirm('Reopen this checklist? Its note stops showing until it is finished again.')) enqueue({ action: 'reopen' });
      }));
    }
    var home = el('a', 'a-btn secondary c-big', 'Back home');
    home.href = 'index.php';
    card.appendChild(home);
    screen.appendChild(card);
  }

  function draw() {
    screen.textContent = '';
    if (view.run && view.run.finished) drawDone();
    else if (local.finishing) drawFinish();
    else if (!view.run) drawIntro();
    else drawList();
  }

  // Queued changes from an earlier visit (e.g. the phone lost signal) are re-applied, then sent.
  queue.forEach(applyLocal);
  draw();
  flush();
  setInterval(refresh, 20000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) { flush(); refresh(); } });
  window.addEventListener('online', flush);
})();
