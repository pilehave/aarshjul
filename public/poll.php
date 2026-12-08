<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

// "Find en dato": de inviterede svarer ja, hvis nødvendigt eller nej til hvert forslag (se Poll).
// Alle indloggede kan se svarene, ligesom de kan se begivenhederne; kun de inviterede kan svare.
$year = selected_year();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$event = $id ? Events::find($id) : null;
$poll = $event ? Poll::find($id) : null;
if (!$poll) {
    http_response_code(404);
    exit('Begivenheden findes ikke, eller den har ingen "Find en dato".');
}
$me = (int)Auth::user()['id'];
$today = date('Y-m-d');
$open = Poll::isOpen($poll, $today);
$invited = isset($poll['invitees'][$me]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf();
    $errors = Poll::answer($id, $me, (array)($_POST['answer'] ?? []), (string)($_POST['comment'] ?? ''), $today);
    flash($errors ? implode(' ', $errors) : 'Tak for dit svar. ' . ($poll['creator_name'] ?? 'Opretteren') . ' får besked.', $errors ? 'error' : 'ok');
    redirect("poll.php?id=$id&year=$year");
}

$tally = Poll::tally($poll['options'], $poll['answers']);
$best = Poll::best($tally);
$chosen = null;
foreach ($poll['options'] as $o) {
    if ($o['id'] === $poll['chosen_option_id']) {
        $chosen = $o;
    }
}
// Den indloggede først, hvis man er inviteret, så ens egen række står øverst som på Doodle
$rows = $poll['invitees'];
if ($invited) {
    $rows = [$me => $rows[$me]] + $rows;
}
$canAnswer = $invited && $open;
$symbols = ['yes' => ['✓', 'Ja'], 'maybe' => ['(✓)', 'Hvis nødvendigt'], 'no' => ['✗', 'Nej']];
$day = fn(string $d) => ucfirst(WEEKDAYS_DA[(int)(new DateTimeImmutable($d))->format('N')]) . ' ' . date_da($d, substr($d, 0, 4) !== date('Y'));

page_header('Find en dato: ' . $event['title']);
?>
<p><a href="index.php?year=<?= $year ?>">‹ Tilbage til årshjulet <?= h(year_label($year)) ?></a></p>
<h1>Find en dato: <?= h($event['title']) ?></h1>
<p>
  <?php if ($poll['creator_name']): ?><?= h($poll['creator_name']) ?> vil gerne finde en dato, der passer de fleste.<?php endif; ?>
  <?php if ($chosen): ?>
    <strong>Datoen er valgt: <?= h(Poll::optionText($chosen)) ?>.</strong>
  <?php elseif (!$open): ?>
    <strong>Svarfristen er overskredet (<?= h(date_da($poll['respond_by'], true)) ?>).</strong>
  <?php elseif ($poll['respond_by']): ?>
    Svar senest <?= h(date_da($poll['respond_by'], true)) ?>.
  <?php endif; ?>
  <?php if (Auth::can('admin')): ?><a href="event.php?id=<?= $id ?>&amp;year=<?= $year ?>#poll">Redigér begivenheden og vælg datoen</a><?php endif; ?>
</p>
<?php if (trim((string)$event['description']) !== ''): ?>
  <div class="poll-desc"><?= h(trim($event['description'])) ?></div>
<?php endif; ?>
<?php if (!$invited): ?>
  <p class="muted">Du er ikke inviteret til at svare, men du kan se, hvad de andre har svaret.</p>
<?php elseif ($canAnswer): ?>
  <p class="muted">Vælg for hvert forslag, om du kan (Ja), kan hvis det bliver nødvendigt, eller ikke kan (Nej). Du kan ændre dit svar, indtil der er valgt en dato.</p>
<?php endif; ?>

<form method="post" class="poll-answer">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= $id ?>">
  <div class="table-wrap">
  <table class="poll-grid">
    <thead>
      <tr>
        <th scope="col">Deltager</th>
        <?php foreach ($poll['options'] as $o):
          $cls = trim(($o['id'] === $poll['chosen_option_id'] ? 'is-chosen ' : '') . (in_array($o['id'], $best, true) ? 'is-best' : '')); ?>
          <th scope="col" class="<?= $cls ?>">
            <span class="poll-day"><?= h($day($o['start_date'])) ?></span>
            <?php if ($o['end_date'] !== $o['start_date']): ?><span class="poll-day">– <?= h($day($o['end_date'])) ?></span><?php endif; ?>
            <span class="poll-time"><?= $o['start_time'] === null ? 'Hele dagen' : h(trim(Poll::timeSuffix($o))) ?></span>
            <?php if ($o['id'] === $poll['chosen_option_id']): ?><span class="poll-flag">Valgt</span>
            <?php elseif (in_array($o['id'], $best, true)): ?><span class="poll-flag">Flest kan</span><?php endif; ?>
          </th>
        <?php endforeach; ?>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $uid => $i): $mine = $uid === $me; ?>
        <tr class="<?= $mine ? 'is-me' : '' ?>">
          <th scope="row"><?= h($i['name']) ?><?= $mine ? ' (dig)' : '' ?>
            <?php if ($i['answered_at'] === null): ?><span class="poll-wait">har ikke svaret</span><?php endif; ?></th>
          <?php foreach ($poll['options'] as $o):
            $a = $poll['answers'][$uid][$o['id']] ?? null; ?>
            <?php if ($mine && $canAnswer): ?>
              <td>
                <div class="poll-pick" role="radiogroup" aria-label="<?= h(Poll::optionText($o)) ?>">
                  <?php foreach ($symbols as $val => [$sym, $text]): ?>
                    <label class="pick-<?= $val ?>" title="<?= h($text) ?>"><input type="radio" name="answer[<?= (int)$o['id'] ?>]" value="<?= $val ?>" <?= $a === $val ? 'checked' : '' ?>>
                      <span><span aria-hidden="true"><?= $sym ?></span> <?= $val === 'maybe' ? 'Hvis nødv.' : h($text) ?></span></label>
                  <?php endforeach; ?>
                </div>
              </td>
            <?php else: ?>
              <td class="ans <?= $a ? 'ans-' . $a : '' ?>"><?php if ($a): ?><span aria-hidden="true"><?= $symbols[$a][0] ?></span><span class="sr-only"><?= $symbols[$a][1] ?></span><?php endif; ?></td>
            <?php endif; ?>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr>
        <th scope="row">Kan deltage</th>
        <?php foreach ($poll['options'] as $o): $t = $tally[$o['id']]; ?>
          <td class="<?= in_array($o['id'], $best, true) ? 'is-best' : '' ?>"><strong><?= $t['yes'] + $t['maybe'] ?></strong>
            <?php if ($t['maybe']): ?><span class="muted">(<?= $t['maybe'] ?> hvis nødv.)</span><?php endif; ?></td>
        <?php endforeach; ?>
      </tr>
    </tfoot>
  </table>
  </div>
  <?php if ($canAnswer): ?>
    <label class="poll-comment">Kommentar (valgfri)<textarea name="comment" rows="2" maxlength="<?= Poll::MAX_COMMENT ?>"
      placeholder="fx &quot;Kan først fra kl. 18&quot;"><?= h((string)$poll['invitees'][$me]['comment']) ?></textarea></label>
    <div class="actions">
      <button class="btn primary" type="submit"><?= $poll['invitees'][$me]['answered_at'] === null ? 'Send mit svar' : 'Opdatér mit svar' ?></button>
    </div>
  <?php endif; ?>
</form>

<?php $comments = array_filter($poll['invitees'], fn($i) => (string)$i['comment'] !== ''); ?>
<?php if ($comments): ?>
  <h2 class="poll-head">Kommentarer</h2>
  <ul class="plain poll-comments">
    <?php foreach ($comments as $i): ?><li><strong><?= h($i['name']) ?>:</strong> <?= h($i['comment']) ?></li><?php endforeach; ?>
  </ul>
<?php endif; ?>
<?php page_footer();
