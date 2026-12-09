<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';
require_role('admin');

$year = selected_year();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0) ?: null;
// ?copy=<id> åbner en ny begivenhed udfyldt ud fra en eksisterende (uden filer og flueben)
$copyId = $id ? null : ((int)($_GET['copy'] ?? $_POST['copy'] ?? 0) ?: null);
$all = Events::all();
$categories = Categories::all();
$people = People::all();
$errors = [];
$me = (int)Auth::user()['id'];
// Brugere, der kan inviteres til "Find en dato" (aktive), med personens navn, hvis de er koblet til en
$pollUsers = array_values(array_map(fn($u) => ['id' => (int)$u['id'], 'name' => $u['person_name'] ?: $u['name']],
    array_filter(Users::all(), fn($u) => (bool)$u['active'])));
$poll = $id ? Poll::find($id) : null;
$pollIn = null;

if (($id && !isset($all[$id])) || ($copyId && !isset($all[$copyId]))) {
    http_response_code(404);
    exit('Begivenheden findes ikke.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf();
    if (($_POST['do'] ?? '') === 'delete' && $id) {
        Events::delete($id);
        flash('Begivenheden "' . $all[$id]['title'] . '" er slettet.');
        redirect("index.php?year=$year");
    }
    // "Find en dato" tjekkes først, så begivenheden ikke gemmes uden sin afstemning
    $pollIn = Poll::parse($_POST, array_column($pollUsers, 'id'), $errors);
    if (!$errors) {
        [$savedId, $errors] = Events::save($id, $_POST, $_FILES['files'] ?? []);
    }
    if (!$errors) {
        $msg = 'Begivenheden er gemt.';
        try {
            // Nye deltagere (og dem, hvis invitation ikke kunne sendes sidst) får en mail
            $uninvited = Poll::save($savedId, $pollIn, $me);
            $mailErrors = Poll::invite($savedId, $uninvited, $me);
            $sent = count($uninvited) - count($mailErrors);
            if ($sent > 0) {
                $msg .= ' Invitationen til "Find en dato" er sendt til ' . ($sent === 1 ? 'én deltager.' : "$sent deltagere.");
            }
            flash($mailErrors ? $msg . ' ' . implode(' ', $mailErrors) : $msg, $mailErrors ? 'error' : 'ok');
        } catch (Throwable $t) {
            flash($msg . ' Men "Find en dato" kunne ikke gemmes: ' . $t->getMessage(), 'error');
        }
        redirect("event.php?id=$savedId&year=$year");
    }
}

// Formularværdier: indsendte værdier ved fejl, ellers fra databasen, ellers standard
$e = $id ? $all[$id] : ($copyId ? ['title' => $all[$copyId]['title'] . ' (kopi)', 'files' => []] + $all[$copyId] : [
    'title' => '', 'description' => '', 'category_id' => '', 'start_date' => year_bounds($year)[0],
    'end_date' => '', 'duration_days' => 1, 'recurrence' => 'none', 'rec_interval' => 1,
    'rule_month' => null, 'rule_weekday' => 1, 'rule_nth' => 1, 'people' => [], 'links' => [], 'files' => [], 'depends_on' => [], 'hidden' => false,
]);
if ($errors) {
    $p = $_POST;
    $e = array_merge($e, array_intersect_key($p, array_flip(['title', 'description', 'category_id', 'start_date', 'end_date',
        'duration_days', 'recurrence', 'rec_interval', 'rule_month', 'rule_weekday'])));
    $e['rule_nth'] = ($p['recurrence'] ?? '') === 'week_number' ? ($p['week_number'] ?? '') : ($p['rule_nth'] ?? 1);
    $e['people'] = array_values(array_intersect_key($people, array_flip(array_map('intval', (array)($p['people'] ?? [])))));
    $e['links'] = array_map(fn($u, $l) => ['url' => $u, 'label' => $l], (array)($p['link_url'] ?? []), (array)($p['link_label'] ?? []));
    $e['depends_on'] = array_map('intval', (array)($p['depends_on'] ?? []));
    $e['hidden'] = !empty($p['hidden']);
}
// "Find en dato": de indsendte værdier ved fejl, ellers den gemte afstemning. null = ingen afstemning
$pf = $errors ? $pollIn : ($poll ? ['invitees' => array_keys($poll['invitees']), 'respond_by' => $poll['respond_by'],
    'chosen' => $poll['chosen_option_id'], 'options' => $poll['options']] : null);
$pollOptions = ($pf['options'] ?? []) ?: [['id' => null, 'start_date' => '', 'start_time' => '', 'end_date' => '', 'end_time' => '']];
$pollChosenUsers = array_values(array_filter($pollUsers, fn($u) => in_array($u['id'], $pf['invitees'] ?? [], true)));
$tally = $poll ? Poll::tally($poll['options'], $poll['answers']) : [];
$best = Poll::best($tally);
// Slutdato for den enkelte forekomst gemmes ikke; den udledes af startdato + varighed
$periodStart = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$e['start_date']);
$periodEnd = $errors && isset($_POST['period_end']) ? (string)$_POST['period_end'] : '';
if ($periodEnd === '' && $periodStart) {
    $periodEnd = $periodStart->modify('+' . (max(1, (int)$e['duration_days']) - 1) . ' days')->format('Y-m-d');
}
$links = $e['links'] ?: [['url' => '', 'label' => '']];
$copyFiles = $copyId ? $all[$copyId]['files'] : [];
$copyChecked = array_map('intval', (array)($errors ? $_POST['copy_file'] ?? [] : []));
$nextDates = $id ? Recurrence::occurrences($all[$id], date('Y-m-d'), (new DateTimeImmutable('+3 years'))->format('Y-m-d')) : [];
$dependents = $id ? array_filter($all, fn($x) => in_array($id, $x['depends_on'], true)) : [];

page_header($id ? $e['title'] : ($copyId ? 'Kopi af ' . $all[$copyId]['title'] : 'Ny begivenhed'));
?>
<p><a href="index.php?year=<?= $year ?>">‹ Tilbage til årshjulet <?= h(year_label($year)) ?></a></p>
<h1><?= $id ? 'Rediger: ' . h($e['title']) : ($copyId ? 'Kopi af ' . h($all[$copyId]['title']) : 'Ny begivenhed') ?></h1>
<p class="muted">Felter med * skal udfyldes.</p>
<?php if ($copyId): ?>
  <p class="muted">Formularen er udfyldt ud fra "<?= h($all[$copyId]['title']) ?>". Originalen ændres ikke, og flueben og noter kopieres ikke.</p>
<?php endif; ?>

<?php if ($errors): ?>
  <div class="flash flash-error" role="alert"><ul><?php foreach ($errors as $err): ?><li><?= h($err) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="event-form">
  <?= csrf_field() ?>
  <?php if ($id): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
  <?php if ($copyId): ?><input type="hidden" name="copy" value="<?= $copyId ?>"><?php endif; ?>

  <fieldset>
    <legend>Begivenhed</legend>
    <div class="row">
      <label class="grow">Titel *<input name="title" required maxlength="200" placeholder="fx &quot;Bestyrelsesmøde&quot;" value="<?= h($e['title']) ?>"></label>
      <label class="category">Kategori *
        <span class="category-pick">
          <span class="swatch" id="category-swatch"></span>
          <select name="category_id" id="category_id" required>
            <option value="">Vælg kategori</option>
            <?php foreach ($categories as $c): ?>
              <option value="<?= (int)$c['id'] ?>" data-color="<?= h($c['color']) ?>" <?= (int)$e['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= h($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </span>
      </label>
    </div>
    <?php if (!$categories): ?>
      <p class="muted">Der er ingen kategorier endnu. <a href="categories.php?year=<?= $year ?>">Opret en kategori</a> først.</p>
    <?php endif; ?>
    <label>Beskrivelse<textarea name="description" rows="4" placeholder="fx &quot;Dagsorden fremsendes på e-mail&quot;"><?= h($e['description']) ?></textarea></label>
    <div class="field">
      <label for="people-input">Personer (begynd at skrive et navn)</label>
      <div class="tokens" id="people-picker" data-people="<?= h(json_encode(array_values(array_map(fn($p) => ['id' => (int)$p['id'], 'name' => $p['name']], $people)))) ?>">
        <?php foreach ($e['people'] as $p): ?>
          <span class="token"><?= h($p['name']) ?><button type="button" class="token-x" title="Fjern <?= h($p['name']) ?>" aria-label="Fjern <?= h($p['name']) ?>">×</button><input type="hidden" name="people[]" value="<?= (int)$p['id'] ?>"></span>
        <?php endforeach; ?>
        <input type="text" class="token-input" id="people-input" autocomplete="off" placeholder="<?= $e['people'] ? '' : 'fx Anne Holm' ?>"
          role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="people-suggest">
        <ul class="token-suggest" id="people-suggest" role="listbox" aria-label="Personer" hidden></ul>
      </div>
      <?php if (!$people): ?>
        <p class="muted">Der er ingen personer endnu. <a href="people.php?year=<?= $year ?>">Opret personer</a> først.</p>
      <?php endif; ?>
    </div>
  </fieldset>

  <fieldset>
    <legend>Dato og gentagelse</legend>
    <div class="row">
      <label>Startdato *<input type="date" name="start_date" id="start_date" required value="<?= h($e['start_date']) ?>"></label>
      <label>Slutdato<input type="date" name="period_end" id="period_end" value="<?= h($periodEnd) ?>"></label>
      <label>Varighed (dage)<input type="number" name="duration_days" id="duration_days" min="1" max="366" value="<?= (int)$e['duration_days'] ?>"></label>
      <label class="grow">Gentagelse
        <select name="recurrence" id="recurrence">
          <?php foreach (Recurrence::RULES as $k => $label): ?>
            <option value="<?= $k ?>" <?= $e['recurrence'] === $k ? 'selected' : '' ?>><?= h($label) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>
    <div class="row rule" data-rules="weekly monthly yearly">
      <label>Hver<input type="number" name="rec_interval" min="1" max="99" value="<?= (int)$e['rec_interval'] ?>"></label>
      <span class="hint" data-rules="weekly">. uge, på startdatoens ugedag</span>
      <span class="hint" data-rules="monthly">. måned, på startdatoens dag</span>
      <span class="hint" data-rules="yearly">. år, på startdatoens dato</span>
    </div>
    <div class="row rule" data-rules="nth_weekday">
      <label>Den
        <select name="rule_nth">
          <?php foreach ([1 => '1.', 2 => '2.', 3 => '3.', 4 => '4.', -1 => 'sidste'] as $k => $v): ?>
            <option value="<?= $k ?>" <?= (int)$e['rule_nth'] === $k ? 'selected' : '' ?>><?= $v ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>
    <div class="row rule" data-rules="nth_weekday week_number">
      <label>Ugedag
        <select name="rule_weekday">
          <?php foreach (WEEKDAYS_DA as $k => $v): ?>
            <option value="<?= $k ?>" <?= (int)($e['rule_weekday'] ?? 1) === $k ? 'selected' : '' ?>><?= $v ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>
    <div class="row rule" data-rules="nth_weekday last_week">
      <label>I måneden
        <select name="rule_month">
          <option value="">Hver måned</option>
          <?php foreach (MONTHS_DA as $k => $v): ?>
            <option value="<?= $k ?>" <?= (int)$e['rule_month'] === $k ? 'selected' : '' ?>><?= $v ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <span class="hint" data-rules="last_week">Sidste uge = ugen der starter med månedens sidste mandag. Sæt varighed til 5 for man–fre eller 7 for hele ugen.</span>
    </div>
    <div class="row rule" data-rules="week_number">
      <label>Ugenummer<input type="number" name="week_number" min="1" max="53" value="<?= $e['recurrence'] === 'week_number' ? (int)$e['rule_nth'] : '' ?>"></label>
    </div>
    <div class="row rule" data-rules="weekly monthly yearly nth_weekday last_week week_number">
      <label>Gentag til og med (valgfri)<input type="date" name="end_date" value="<?= h($e['end_date'] ?? '') ?>"></label>
      <span class="hint">Startdatoen er den første dato, gentagelsen kan falde på.</span>
    </div>
    <?php if ($nextDates): ?>
      <p class="muted">Næste forekomster: <?= h(implode(', ', array_map(fn($d) => date_da($d, true), array_slice($nextDates, 0, 6)))) ?></p>
    <?php endif; ?>
    <label class="check-label"><input type="checkbox" name="hidden" value="1" id="hidden" <?= $e['hidden'] ? 'checked' : '' ?>>
      Vis ikke på årshjul (kladde)</label>
    <p class="muted hint-below">En kladde står i listen ved siden af hjulet og kan findes med søgningen, men vises ikke i hjulet eller i kalenderabonnementet.</p>
    <button type="button" class="btn" id="poll-open" aria-controls="poll" <?= $pf !== null ? 'hidden' : '' ?>>Find en dato</button>
  </fieldset>

  <!-- "Find en dato" (se Poll). Er afsnittet slået fra, er det disabled, så intet af det sendes med (app.js: Formular: Find en dato) -->
  <fieldset id="poll" class="poll" <?= $pf === null ? 'hidden disabled' : '' ?>>
    <legend>Find en dato</legend>
    <input type="hidden" name="poll_on" value="1">
    <input type="hidden" name="poll_chosen" id="poll-chosen" value="<?= (int)($pf['chosen'] ?? 0) ?: '' ?>">
    <p class="muted">Foreslå datoer og tidspunkter, og vælg, hvem der skal svare. Når du gemmer, får nye deltagere en e-mail med et link,
      hvor de svarer ja, hvis nødvendigt eller nej til hvert forslag. Du får en e-mail, hver gang nogen svarer.</p>
    <div class="field">
      <label for="poll-users-input">Deltagere * (begynd at skrive et navn)</label>
      <div class="tokens" id="poll-users-picker" data-people="<?= h(json_encode($pollUsers)) ?>" data-name="poll_users[]"
        data-empty="Ingen brugere matcher. Opret dem under &quot;Brugere&quot;." data-placeholder="fx Anne Holm">
        <?php foreach ($pollChosenUsers as $u): ?>
          <span class="token"><?= h($u['name']) ?><button type="button" class="token-x" title="Fjern <?= h($u['name']) ?>" aria-label="Fjern <?= h($u['name']) ?>">×</button><input type="hidden" name="poll_users[]" value="<?= (int)$u['id'] ?>"></span>
        <?php endforeach; ?>
        <input type="text" class="token-input" id="poll-users-input" autocomplete="off" placeholder="<?= $pollChosenUsers ? '' : 'fx Anne Holm' ?>"
          role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="poll-users-suggest">
        <ul class="token-suggest" id="poll-users-suggest" role="listbox" aria-label="Brugere" hidden></ul>
      </div>
    </div>
    <div class="row">
      <label>Svar inden<input type="date" name="poll_respond_by" value="<?= h($pf['respond_by'] ?? '') ?>"></label>
      <span class="hint">Sidste dag, man kan svare. Tom = indtil en dato er valgt.</span>
    </div>
    <div class="field-label">Forslag *</div>
    <div id="poll-options">
      <?php foreach ($pollOptions as $o): ?>
        <div class="row link-row poll-row">
          <input type="hidden" name="poll_option[]" value="<?= (int)$o['id'] ?: '' ?>">
          <label>Startdato<input type="date" name="poll_start_date[]" value="<?= h($o['start_date']) ?>"></label>
          <label>Starttid<input type="time" name="poll_start_time[]" value="<?= h((string)$o['start_time']) ?>" data-keep></label>
          <label>Slutdato<input type="date" name="poll_end_date[]" value="<?= h($o['end_date']) ?>"></label>
          <label>Sluttid<input type="time" name="poll_end_time[]" value="<?= h((string)$o['end_time']) ?>" data-keep></label>
          <button type="button" class="btn small" data-remove-row aria-label="Fjern forslag">✕</button>
        </div>
      <?php endforeach; ?>
    </div>
    <button type="button" class="btn small" data-add-link="poll-options">+ Tilføj forslag</button>
    <p class="muted">Tomme tidspunkter betyder hele dagen. En tom slutdato er samme dag som startdatoen.</p>

    <?php if ($poll && $poll['options']):
      $answered = array_filter($poll['invitees'], fn($i) => $i['answered_at'] !== null);
      $waiting = array_diff_key($poll['invitees'], $answered); ?>
      <h3 class="poll-head">Svar</h3>
      <p><?= count($answered) ?> af <?= count($poll['invitees']) ?> har svaret<?= $poll['respond_by'] ? ' · svarfrist ' . h(date_da($poll['respond_by'], true)) : '' ?>.
        <a href="poll.php?id=<?= (int)$id ?>&amp;year=<?= $year ?>">Åbn svarsiden</a></p>
      <?php if ($waiting): ?>
        <p class="muted">Mangler svar fra: <?= h(implode(', ', array_map(fn($i) => $i['name'] . ($i['invited_at'] === null ? ' (invitationen er ikke sendt)' : ''), $waiting))) ?></p>
      <?php endif; ?>
      <p class="muted">Klik på "Brug" for at overføre forslaget til begivenhedens dato og tidspunktet til titlen. Når du gemmer, lukkes der for flere svar.</p>
      <div class="table-wrap">
      <table class="poll-results">
        <thead><tr><th scope="col">Forslag</th><th scope="col">Ja</th><th scope="col">Hvis nødv.</th><th scope="col">Kan deltage</th><th scope="col"><span class="sr-only">Vælg</span></th></tr></thead>
        <tbody>
          <?php foreach ($poll['options'] as $o):
            $t = $tally[$o['id']];
            $names = [];
            foreach ($poll['invitees'] as $uid => $i) {
                $a = $poll['answers'][$uid][$o['id']] ?? null;
                if ($a === 'yes' || $a === 'maybe') {
                    $names[] = $i['name'] . ($a === 'maybe' ? ' (hvis nødvendigt)' : '');
                }
            }
            $chosen = (int)($pf['chosen'] ?? 0) === $o['id']; ?>
            <tr class="<?= $chosen ? 'is-chosen' : '' ?> <?= in_array($o['id'], $best, true) ? 'is-best' : '' ?>" data-option="<?= (int)$o['id'] ?>">
              <td><?= h(Poll::optionText($o)) ?><?= in_array($o['id'], $best, true) ? ' <span class="poll-best">Flest kan</span>' : '' ?></td>
              <td class="num"><?= $t['yes'] ?></td>
              <td class="num"><?= $t['maybe'] ?></td>
              <td class="poll-names"><?= h(implode(', ', $names)) ?></td>
              <td><button type="button" class="btn small" data-poll-use="<?= (int)$o['id'] ?>" data-start="<?= h($o['start_date']) ?>" data-end="<?= h($o['end_date']) ?>"
                data-time="<?= h(Poll::timeSuffix($o)) ?>" aria-pressed="<?= $chosen ? 'true' : 'false' ?>"
                aria-label="<?= h('Brug ' . Poll::optionText($o)) ?>"><?= $chosen ? 'Valgt ✓' : 'Brug' ?></button></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
      <p class="muted" id="poll-status" role="status"></p>
      <?php $comments = array_filter($poll['invitees'], fn($i) => (string)$i['comment'] !== ''); ?>
      <?php if ($comments): ?>
        <ul class="plain poll-comments">
          <?php foreach ($comments as $i): ?><li><strong><?= h($i['name']) ?>:</strong> <?= h($i['comment']) ?></li><?php endforeach; ?>
        </ul>
      <?php endif; ?>
    <?php endif; ?>
    <div class="actions">
      <button type="button" class="btn danger small" id="poll-remove">Fjern "Find en dato"</button>
    </div>
  </fieldset>

  <fieldset>
    <legend>Afhængigheder</legend>
    <p class="muted">Begivenheden kan først krydses af som opfyldt, når de valgte begivenheder er krydset af.</p>
    <div class="deps">
      <?php foreach ($all as $other): if ($other['id'] == $id) continue; ?>
        <label class="dep"><input type="checkbox" name="depends_on[]" value="<?= (int)$other['id'] ?>" <?= in_array((int)$other['id'], $e['depends_on'], true) ? 'checked' : '' ?>>
          <span class="dot" style="background: <?= h($other['color']) ?>"></span><?= h($other['title']) ?></label>
      <?php endforeach; ?>
    </div>
    <?php if ($dependents): ?>
      <p class="muted">Disse afhænger af denne begivenhed: <?= h(implode(', ', array_column($dependents, 'title'))) ?></p>
    <?php endif; ?>
  </fieldset>

  <fieldset>
    <legend>Links</legend>
    <div id="links">
      <?php foreach ($links as $l): ?>
        <div class="row link-row">
          <label class="grow">URL<input type="url" name="link_url[]" value="<?= h($l['url']) ?>" placeholder="https://"></label>
          <label class="grow">Tekst<input name="link_label[]" value="<?= h($l['label'] ?? '') ?>"></label>
          <button type="button" class="btn small" data-remove-row aria-label="Fjern link">✕</button>
        </div>
      <?php endforeach; ?>
    </div>
    <button type="button" class="btn small" data-add-link="links">+ Tilføj link</button>
    <?php if ($id && $all[$id]['links']): ?>
      <ul class="plain"><?php foreach ($all[$id]['links'] as $l): ?><li><a href="<?= h($l['url']) ?>" target="_blank" rel="noopener"><?= h($l['label'] ?: $l['url']) ?></a></li><?php endforeach; ?></ul>
    <?php endif; ?>
  </fieldset>

  <fieldset>
    <legend>Filer</legend>
    <?php if ($id && $all[$id]['files']): ?>
      <ul class="plain files">
        <?php foreach ($all[$id]['files'] as $f): ?>
          <li><a href="download.php?id=<?= (int)$f['id'] ?>"><?= h($f['original_name']) ?></a>
            (<?= number_format($f['size_bytes'] / 1024, 0, ',', '.') ?> KB)
            <label class="inline"><input type="checkbox" name="delete_file[]" value="<?= (int)$f['id'] ?>"> slet</label></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <?php if ($copyFiles): ?>
      <p class="muted">Filerne fra originalen kopieres kun, hvis du vælger dem:</p>
      <ul class="plain files">
        <?php foreach ($copyFiles as $f): ?>
          <li><label class="inline"><input type="checkbox" name="copy_file[]" value="<?= (int)$f['id'] ?>" <?= in_array((int)$f['id'], $copyChecked, true) ? 'checked' : '' ?>>
            <?= h($f['original_name']) ?></label> (<?= number_format($f['size_bytes'] / 1024, 0, ',', '.') ?> KB)</li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <label>Upload filer (max <?= (int)config('max_upload_mb') ?> MB pr. fil)<input type="file" name="files[]" multiple></label>
  </fieldset>

  <div class="actions">
    <button class="btn primary" type="submit">Gem</button>
    <?php if ($id): ?><a class="btn" href="event.php?copy=<?= $id ?>&amp;year=<?= $year ?>" title="Opret en ny begivenhed ud fra denne">Kopiér</a><?php endif; ?>
    <a class="btn" href="index.php?year=<?= $year ?>">Annullér</a>
  </div>
</form>

<?php if ($id): ?>
  <form method="post" class="delete-form" onsubmit="return confirm('Slet begivenheden og alle dens filer, links, noter og flueben?')">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="do" value="delete">
    <button class="btn danger" type="submit">Slet begivenhed</button>
  </form>
<?php endif; ?>
<?php page_footer();
