<?php
// How it works: a one-page guide, shown to everyone, with extra parts for co-ordinators and admins.
// Keep docs/GUIDE.md in step with this page.

declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

$user = require_user();
$coord = is_coordinator($user);
$admin = is_admin($user);
$nudge = (int) setting('nudge_minutes');
$escalate = (int) setting('escalate_minutes');
ob_start();
?>
  <section class="c-card c-guide">
    <h2>Getting started</h2>
    <ul>
      <li><strong>Your personal link</strong> signs you in. Open it once on your phone and you'll stay signed in. Please don't share it. If you change phones, ask for a new one.</li>
      <li><strong>Add Atrium to your home screen</strong> so it opens like an app. On iPhone: Share › Add to Home Screen. On Android: menu › Add to Home screen or Install app.</li>
      <li><strong>Turn on notifications</strong> in <a href="more.php">More</a> so you get reminders and alerts. On iPhone, do this from the home screen icon.</li>
    </ul>
  </section>

  <section class="c-card c-guide">
    <h2>The rota</h2>
    <ul>
      <li><strong>Sign up</strong> on any gap. The first person to tap gets it.</li>
      <li><strong>Can't do it?</strong> Tap it on your duty and add a reason if you like. Everyone is asked to cover, and you'll be told who does. If nobody has by the evening before, the co-ordinators are told.</li>
      <li>Others' duties have a <strong>Call</strong> button if their number is on record.</li>
      <li>You'll get a <strong>reminder the evening before</strong> each duty (at <?= h(setting('reminder_time')) ?>).</li>
    </ul>
  </section>

  <section class="c-card c-guide">
    <h2>Unlocking and locking up</h2>
    <ol>
      <li>On <a href="index.php">Home</a>, tap <strong>Start</strong> next to Unlock or Lock-up.</li>
      <li>Go round the building and tap each item: once for <strong>✓ Done</strong>, again for <strong>⚠ Issue</strong> (say what's wrong), again to clear.</li>
      <li>When everything is ticked, tap <strong>Unlocked ✓</strong> or <strong>Locked up ✓</strong>. You can leave a note for the <strong>next keyholder</strong>, the <strong>co-ordinators</strong> or <strong>everyone</strong>.</li>
      <li>If you <strong>can't unlock or lock up</strong> (key won't turn, alarm won't set…), tap <strong>I can't</strong> and say why. The co-ordinators are told straight away.</li>
    </ol>
    <p class="c-small">No signal? Keep tapping. Your ticks are saved on your phone and sent when you're back online.</p>
    <p class="c-small">If a duty isn't ticked off, you'll get a "Have you unlocked yet?" message <?= $nudge ?> minutes after it was due. After <?= $escalate ?> minutes the co-ordinators are told, so please tick it off even if you're running late.</p>
  </section>

  <section class="c-card c-guide">
    <h2>Problems</h2>
    <ul>
      <li>Anything you mark <strong>⚠ Issue</strong> goes on the <a href="issues.php">Problems</a> list automatically. If it's already there, your note is added to it.</li>
      <li>Spotted something else? <strong>Report a problem</strong>, and add a photo if it helps.</li>
      <li>If you can fix it, tap <strong>I'll deal with it</strong>, then <strong>Mark as sorted</strong> with what you did.</li>
    </ul>
  </section>

  <section class="c-card c-guide">
    <h2>Notes for you</h2>
    <p>Handover notes and alerts appear at the top of Home. Tap <strong>Got it</strong> once you've read them.</p>
  </section>

<?php if ($coord): ?>
  <section class="c-card c-guide is-coord">
    <h2>For co-ordinators</h2>
    <ul>
      <li><strong>Change</strong> under any duty on the rota sets who, the time (blank uses the usual time) and a note, such as "Party in main hall".</li>
      <li><strong>Fill gaps from the week before</strong> copies last week's people into empty duties. It never changes what's already set, so check it over afterwards.</li>
      <li>You're told about <strong>gaps tomorrow</strong> (at <?= h(setting('reminder_time')) ?>), <strong>missed duties</strong> (after <?= $escalate ?> minutes) and anyone who <strong>can't unlock or lock up</strong>. You'll also hear when a missed duty gets done after all.</li>
      <li><a href="history.php">History</a> shows the last 30 days. Tap a duty to open its checklist: record one that was missed, or <strong>Reopen</strong> one to correct it (up to two weeks back).</li>
      <li>On a problem, <strong>Ask someone else</strong> hands it to a named person, and they're told.</li>
    </ul>
  </section>
<?php endif; ?>

<?php if ($admin): ?>
  <section class="c-card c-guide is-coord">
    <h2>For admins</h2>
    <ul>
      <li><a href="users.php">People and links</a>: add someone, then <strong>Share…</strong>, <strong>Copy</strong> or <strong>Text it</strong> to send their link. A link is shown only once. <strong>Make a new link</strong> stops the old one and signs that person out everywhere. Switch people off rather than deleting them.</li>
      <li><a href="checklists.php">Checklists</a>: rename, reorder or remove items. Removed items stay in past records.</li>
      <li><a href="settings.php">Settings</a>: open days, usual times, reminder time and how long before alerts go out.</li>
    </ul>
  </section>
<?php endif; ?>
<?php
render_page('How it works', ob_get_clean(), ['tab' => 'more']);
