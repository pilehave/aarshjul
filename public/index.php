<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

// Perioden: hele årshjulet, et kvartal (?zoom=q2) eller en måned (?zoom=2026-10). Hjul, liste og eksport følger den
$period = Period::fromRequest(selected_year(), $_GET['zoom'] ?? null);
$year = $period['year'];
$personId = (int)($_GET['person'] ?? 0) ?: null;
$categoryId = (int)($_GET['category'] ?? 0) ?: null;
$onlyMissing = !empty($_GET['missing']);
// Søgningen filtreres i browseren (app.js), så hjulet kan dæmpe dem, der ikke matcher. Den står i adressen, så den kan deles
$search = trim((string)($_GET['q'] ?? ''));
$all = Events::all();
$occ = Events::occurrencesBetween($period['from'], $period['to'], $personId, $categoryId, $all, $onlyMissing);
$occ = array_map(fn(array $o) => $o + ['dependents' => Events::dependents($o['event'], $o['date'], $all)], $occ);
$people = Events::people();
$categories = Categories::all();
$label = Period::label($period);
$crossesYear = Settings::startMonth() !== 1;
$isAdmin = Auth::can('admin');          // må redigere begivenheder, kategorier, personer, indstillinger og brugere
$canEdit = Auth::can('contributor');    // må sætte flueben og skrive noter på forekomster
$myPersonId = (int)Auth::user()['person_id'] ?: null;
$myId = (int)Auth::user()['id'];
// "Find en dato": begivenheder med en afstemning, og dem, den indloggede mangler at svare på
$pollIds = Poll::eventIds();
$pendingPolls = Poll::pendingFor($myId, date('Y-m-d'));
// En bidragyder må kun slette sine egne filer på en forekomst (håndhæves i Events::saveOccurrence)
$canDeleteFile = fn(array $f) => $isAdmin || ($canEdit && (int)$f['uploaded_by'] === $myId);
/** Begivenhedens titel, som link til redigering for administratorer */
function event_link(array $event, int $year, bool $isAdmin): string
{
    return $isAdmin ? '<a href="event.php?id=' . (int)$event['id'] . '&amp;year=' . $year . '">' . h($event['title']) . '</a>' : h($event['title']);
}
// Detaljer til modalen, der åbnes ved klik på en begivenhed i hjulet (nøglet som $occ, se data-occ i Wheel)
$details = array_map(fn(array $o) => [
    'id'          => (int)$o['event']['id'],
    'date'        => $o['date'],
    'title'       => $o['event']['title'],
    'category'    => $o['event']['category_name'],
    'color'       => $o['event']['color'],
    'period'      => period_da($o['date'], $o['end']),
    'recurrence'  => Recurrence::describe($o['event']),
    'description' => trim((string)$o['event']['description']),
    'people'      => array_column($o['event']['people'], 'name'),
    'dependents'  => array_map(fn($d) => [
        'title' => $d['event']['title'],
        'date'  => $d['date'] ? date_da($d['date'], true) : null,
    ], $o['dependents']),
    'prereqs'     => array_map(fn($p) => [
        'title' => $p['event']['title'],
        'date'  => $p['date'] ? date_da($p['date'], true) : null,
        'done'  => $p['done'],
    ], $o['prereqs']),
    'done'        => $o['done'],
    'completed'   => $o['completed'] ? Events::completedText($o['completed']) : null,
    'overdue'     => $o['overdue'],
    'note'        => (string)$o['note'],
    'note_by'     => Events::noteText($o['note_at'], $o['note_by']),
    'links'       => array_map(fn($l) => ['url' => $l['url'], 'label' => (string)$l['label'], 'by' => $l['by_name']], $o['links']),
    'files'       => array_map(fn($f) => ['id' => (int)$f['id'], 'name' => $f['original_name'], 'kb' => (int)ceil($f['size_bytes'] / 1024),
        'by' => Events::uploadedText($f), 'delete' => $canDeleteFile($f)], $o['files']),
    'blocked'     => $o['blocked'],
    'draft'       => $o['event']['hidden'],
    'poll'        => isset($pollIds[(int)$o['event']['id']]) ? 'poll.php?id=' . (int)$o['event']['id'] . '&year=' . $year : null,
    'edit'        => $isAdmin ? 'event.php?id=' . (int)$o['event']['id'] . '&year=' . $year : null,
    'copy'        => $isAdmin ? 'event.php?copy=' . (int)$o['event']['id'] . '&year=' . $year : null,
], $occ);
// Nuværende filtre med $p som ændringer (null fjerner en parameter)
$q = fn(array $p) => '?' . http_build_query(array_filter($p + ['year' => $year, 'zoom' => $period['zoom'], 'person' => $personId, 'category' => $categoryId, 'missing' => $onlyMissing ? 1 : null, 'q' => $search ?: null]));
// Adressen til en anden periode (beholder filtrene)
$to = fn(array $p) => $q(['year' => $p['year'], 'zoom' => $p['zoom']]);
[$prev, $next] = [Period::step($period, -1), Period::step($period, 1)];
// Zoomknapperne: hele året og de fire kvartaler, og det valgte kvartals tre måneder
$zoomButtons = [[Period::fromRequest($year, null), 'Hele året']];
foreach (range(1, 4) as $qn) {
    $zoomButtons[] = [Period::quarter($year, $qn), 'K' . $qn];
}
$monthButtons = $period['quarter'] ? Period::monthsOfQuarter($year, $period['quarter']) : [];

page_header("Årshjul $label");
?>
<?php if ($pendingPolls): ?>
  <div class="flash poll-pending" role="status">
    <strong>Find en dato:</strong> Du er inviteret til at svare på
    <?php foreach ($pendingPolls as $n => $pp): ?><?= $n ? ', ' : '' ?><a href="poll.php?id=<?= $pp['event_id'] ?>&amp;year=<?= $year ?>"><?= h($pp['title']) ?></a><?= $pp['respond_by'] ? ' (senest ' . h(date_da($pp['respond_by'])) . ')' : '' ?><?php endforeach; ?>.
  </div>
<?php endif; ?>
<div class="toolbar">
 <div class="toolbar-row">
  <div class="yearnav">
    <a class="btn icon" href="<?= h($to($prev)) ?>" title="<?= h(Period::label($prev)) ?>" aria-label="Forrige: <?= h(Period::label($prev)) ?>">‹</a>
    <h1><?= h($label) ?></h1>
    <a class="btn icon" href="<?= h($to($next)) ?>" title="<?= h(Period::label($next)) ?>" aria-label="Næste: <?= h(Period::label($next)) ?>">›</a>
  </div>
  <nav class="zoom" aria-label="Zoom">
    <div class="btn-group">
      <?php foreach ($zoomButtons as [$zp, $text]): ?>
        <a class="btn <?= $zp['zoom'] === $period['zoom'] || ($zp['quarter'] && $zp['quarter'] === $period['quarter']) ? 'active' : '' ?>"
          href="<?= h($to($zp)) ?>" <?= $zp['zoom'] === $period['zoom'] ? 'aria-current="page"' : '' ?>><?= h($text) ?></a>
      <?php endforeach; ?>
    </div>
    <?php if ($monthButtons): ?>
      <div class="btn-group zoom-months">
        <?php foreach ($monthButtons as $mp): ?>
          <a class="btn <?= $mp['zoom'] === $period['zoom'] ? 'active' : '' ?>" href="<?= h($to($mp)) ?>"
            <?= $mp['zoom'] === $period['zoom'] ? 'aria-current="page"' : '' ?>><?= h(Period::title($mp)) ?></a>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <!-- Usynlig plads til månedsknapperne, så knapperne ombrydes ens i alle visninger -->
      <div class="btn-group zoom-months placeholder" aria-hidden="true"><span class="btn"></span><span class="btn"></span><span class="btn"></span></div>
    <?php endif; ?>
  </nav>
  <div class="spacer"></div>
  <button class="btn" type="button" data-open-dialog="ical-modal" title="Se årshjulets begivenheder i din egen kalender">Abonnér i kalender</button>
  <?php if ($isAdmin): ?>
  <a class="btn primary" href="event.php?year=<?= $year ?>">+ Ny begivenhed</a>
  <?php endif; ?>
 </div>
 <div class="toolbar-row">
  <!-- Mens man skriver, filtreres listen og hjulet i app.js. Enter søger i alle år på search.php -->
  <form method="get" action="search.php" class="search" role="search">
    <input type="hidden" name="year" value="<?= $year ?>">
    <?php if ($personId): ?><input type="hidden" name="person" value="<?= $personId ?>"><?php endif; ?>
    <?php if ($categoryId): ?><input type="hidden" name="category" value="<?= $categoryId ?>"><?php endif; ?>
    <input type="search" name="q" id="search" value="<?= h($search) ?>" placeholder="Søg (/ eller Ctrl+K)" aria-label="Søg i begivenheder" autocomplete="off">
    <button class="btn" type="submit" title="Find begivenheder i alle år">Søg i alle år</button>
  </form>
  <form method="get" class="filter">
    <input type="hidden" name="year" value="<?= $year ?>">
    <?php if ($period['zoom']): ?><input type="hidden" name="zoom" value="<?= h($period['zoom']) ?>"><?php endif; ?>
    <input type="hidden" name="q" id="filter-q" value="<?= h($search) ?>" <?= $search === '' ? 'disabled' : '' ?>>
    <label><span class="field-label">Person</span>
      <select name="person" data-autosubmit>
        <option value="">Alle</option>
        <?php foreach ($people as $p): ?>
          <option value="<?= (int)$p['id'] ?>" <?= $personId === (int)$p['id'] ? 'selected' : '' ?>><?= h($p['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php if ($myPersonId): ?>
      <a class="btn <?= $personId === $myPersonId ? 'primary' : '' ?>" href="<?= h($q(['person' => $personId === $myPersonId ? null : $myPersonId])) ?>"
        title="Vis kun begivenheder, du er tilknyttet">Mine begivenheder</a>
    <?php endif; ?>
    <label><span class="field-label">Kategori</span>
      <select name="category" data-autosubmit>
        <option value="">Alle</option>
        <?php foreach ($categories as $id => $c): ?>
          <option value="<?= (int)$id ?>" <?= $categoryId === (int)$id ? 'selected' : '' ?>><?= h($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label title="Vis kun forekomster uden flueben, herunder de overskredne">
      <input type="checkbox" name="missing" value="1" <?= $onlyMissing ? 'checked' : '' ?> data-autosubmit> Kun ikke-opfyldte
    </label>
    <noscript><button class="btn" type="submit">Vis</button></noscript>
  </form>
  <button class="btn" type="button" id="toggle-list" aria-controls="event-list" aria-expanded="true">Skjul begivenheder</button>
 </div>
</div>

<script>
  // Sæt klassen før siden tegnes, så listen ikke blinker frem, når den er skjult
  try { if (localStorage.getItem('aarshjul.listHidden') === '1') document.documentElement.classList.add('list-hidden'); } catch (e) {}
</script>
<div class="layout">
  <section class="wheel" id="wheel" data-year="<?= h($label) ?>">
    <div class="wheel-export btn-group" role="group" aria-label="Eksportér">
      <a class="btn" href="export_xlsx.php<?= h($q([])) ?>" title="Eksportér listen til Excel">Excel</a>
      <button class="btn" type="button" data-export="png" title="Eksportér hjulet som billede">PNG</button>
      <button class="btn" type="button" data-export="pdf" title="Eksportér hjul og liste som PDF">PDF</button>
      <a class="btn" href="wheel_svg.php<?= h($q(['download' => 1])) ?>" title="Eksportér hjulet som SVG">SVG</a>
    </div>
    <?= Wheel::svg($year, Events::onWheel($occ), true, $period) /* kladder står kun i listen */ ?>
    <p class="legend">
      <span class="lg done"></span> Opfyldt
      <span class="lg blocked"></span> Venter på forudsætning
      <span class="lg overdue"></span> Overskredet
      <span class="lg note"></span> Note, link eller vedhæftning
      <span class="lg today"></span> I dag
    </p>
  </section>

  <section class="list" id="event-list">
    <?php if (!$occ): ?>
      <p class="muted">Ingen begivenheder i <?= h($label) ?>.<?php if ($isAdmin): ?> <a href="event.php?year=<?= $year ?>">Opret den første</a>.<?php endif; ?></p>
    <?php endif; ?>
    <p class="muted" id="search-empty" hidden>Ingen begivenheder i <?= h($label) ?> matcher søgningen. <a href="#" data-search-all>Søg i alle år</a>.</p>
    <?php $curMonth = ''; foreach ($occ as $k => $o):
      $ev = $o['event'];
      $m = substr($o['date'], 0, 7);
      if ($m !== $curMonth): $curMonth = $m; ?>
        <h2 class="month"><?= ucfirst(MONTHS_DA[(int)substr($m, 5)]) ?><?= $crossesYear ? ' ' . substr($m, 0, 4) : '' ?></h2>
      <?php endif; ?>
      <article data-occ="<?= (int)$k ?>" class="occ <?= $ev['hidden'] ? 'is-draft' : '' ?> <?= $o['done'] ? 'is-done' : '' ?> <?= $o['blocked'] ? 'is-blocked' : '' ?> <?= $o['overdue'] ? 'is-overdue' : '' ?>" style="--c: <?= h($ev['color']) ?>">
        <form method="post" action="action.php" class="check">
          <?= csrf_field() ?>
          <input type="hidden" name="do" value="toggle">
          <input type="hidden" name="id" value="<?= (int)$ev['id'] ?>">
          <input type="hidden" name="date" value="<?= h($o['date']) ?>">
          <input type="hidden" name="back" value="<?= h($_SERVER['REQUEST_URI']) ?>">
          <input type="checkbox" name="done" value="1" aria-label="<?= h('Opfyldt: ' . $ev['title'] . ', ' . period_da($o['date'], $o['end'])) ?>" title="<?= !$canEdit ? ($o['done'] ? 'Opfyldt' : 'Ikke opfyldt') : ($o['blocked'] && !$o['done'] ? 'Kan først krydses af, når forudsætningerne er opfyldt' : 'Marker som opfyldt') ?>"
            <?= $o['done'] ? 'checked' : '' ?> <?= !$canEdit || ($o['blocked'] && !$o['done']) ? 'disabled' : '' ?> onchange="this.form.submit()">
        </form>
        <div class="occ-body">
          <?php if ($isAdmin): ?>
            <a class="occ-title" href="event.php?id=<?= (int)$ev['id'] ?>&amp;year=<?= $year ?>"><?= h($ev['title']) ?></a>
          <?php else: ?>
            <span class="occ-title"><?= h($ev['title']) ?></span>
          <?php endif; ?>
          <span class="occ-cat"><?= h($ev['category_name']) ?></span>
          <?php if ($ev['hidden']): ?><span class="occ-draft" title="Vises ikke på årshjulet">Kladde</span><?php endif; ?>
          <?php if ($o['overdue']): ?><span class="occ-overdue">Overskredet</span><?php endif; ?>
          <div class="occ-meta">
            <?= h(period_da($o['date'], $o['end'])) ?>
            · <?= h(Recurrence::describe($ev)) ?>
            <?php if (isset($pollIds[(int)$ev['id']])): ?> · <a href="poll.php?id=<?= (int)$ev['id'] ?>&amp;year=<?= $year ?>">Find en dato</a><?php endif; ?>
          </div>
          <?php if ($o['completed']): ?>
            <div class="occ-by"><span aria-hidden="true">✓</span> <?= h(Events::completedText($o['completed'])) ?></div>
          <?php endif; ?>
          <?php if (trim((string)$ev['description']) !== ''): ?>
            <div class="occ-desc"><?= h(trim($ev['description'])) ?></div>
            <button type="button" class="occ-more" aria-expanded="false" hidden>Vis mere</button>
          <?php endif; ?>
          <?php if ($o['note'] !== null): ?>
            <div class="occ-note"><?= h($o['note']) ?></div>
            <div class="occ-by"><?= h(Events::noteText($o['note_at'], $o['note_by'])) ?></div>
          <?php endif; ?>
          <?php if ($o['links'] || $o['files']): ?>
            <div class="occ-attach">
              <?php foreach ($o['links'] as $l): ?><a href="<?= h($l['url']) ?>" target="_blank" rel="noopener"<?= $l['by_name'] !== null ? ' title="Tilføjet af ' . h($l['by_name']) . '"' : '' ?>><span aria-hidden="true">🔗</span> <?= h($l['label'] ?: $l['url']) ?></a><?php endforeach; ?>
              <?php foreach ($o['files'] as $f): ?><a href="download.php?id=<?= (int)$f['id'] ?>&amp;occ=1" title="<?= h(Events::uploadedText($f)) ?>"><span aria-hidden="true">📎</span> <?= h($f['original_name']) ?></a><?php endforeach; ?>
            </div>
          <?php endif; ?>
          <?php if ($ev['people']): ?>
            <div class="chips"><?php foreach ($ev['people'] as $p): ?><span class="chip"><?= h($p['name']) ?></span><?php endforeach; ?></div>
          <?php endif; ?>
          <?php foreach ($o['prereqs'] as $p): ?>
            <div class="prereq <?= $p['done'] ? 'ok' : 'wait' ?>">
              <span aria-hidden="true"><?= $p['done'] ? '✓' : '⏳' ?></span><span class="sr-only"><?= $p['done'] ? 'Opfyldt:' : 'Venter:' ?></span> Afhænger af <?= event_link($p['event'], $year, $isAdmin) ?>
              <?= $p['date'] ? '(' . h(date_da($p['date'], true)) . ')' : '(ingen forekomst)' ?>
            </div>
          <?php endforeach; ?>
          <?php foreach ($o['dependents'] as $d): ?>
            <div class="prereq">
              <span aria-hidden="true">→</span> Forudsætning for <?= event_link($d['event'], $year, $isAdmin) ?>
              <?= $d['date'] ? '(' . h(date_da($d['date'], true)) . ')' : '(ingen forekomst)' ?>
            </div>
          <?php endforeach; ?>
        </div>
      </article>
    <?php endforeach; ?>
  </section>
</div>

<script type="application/json" id="occ-data"><?= json_encode($details, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<dialog class="modal" id="occ-modal" aria-labelledby="occ-modal-title" data-can-edit="<?= $canEdit ? 1 : 0 ?>">
 <div class="modal-body">
  <div class="modal-head">
    <h2 id="occ-modal-title" data-f="title"></h2>
    <button type="button" class="modal-close" data-close aria-label="Luk">×</button>
  </div>
  <form method="post" action="action.php" class="check modal-check" data-f="check">
    <?= csrf_field() ?>
    <input type="hidden" name="do" value="toggle">
    <input type="hidden" name="id">
    <input type="hidden" name="date">
    <input type="hidden" name="back">
    <label><input type="checkbox" name="done" value="1" <?= $canEdit ? '' : 'disabled' ?>> Opfyldt</label>
    <span class="modal-status wait" data-f="status" hidden><span aria-hidden="true">⏳</span> Venter på forudsætning</span>
    <span class="modal-status overdue" data-f="overdue" hidden>Overskredet</span>
    <span class="modal-status draft" data-f="draft" hidden>Kladde, vises ikke på årshjulet</span>
    <span class="occ-by" data-f="completed" hidden></span>
  </form>
  <dl class="modal-facts">
    <dt>Kategori</dt><dd><span class="modal-cat" data-f="category"></span></dd>
    <dt>Periode</dt><dd data-f="period"></dd>
    <dt>Gentagelse</dt><dd data-f="recurrence"></dd>
    <dt data-row="people">Personer</dt><dd data-row="people"><div class="chips" data-f="people"></div></dd>
    <dt data-row="prereqs">Afhænger af</dt><dd data-row="prereqs" data-f="prereqs"></dd>
    <dt data-row="dependents">Forudsætning for</dt><dd data-row="dependents" data-f="dependents"></dd>
  </dl>
  <div class="modal-desc" data-f="description"></div>
  <form method="post" action="action.php" enctype="multipart/form-data" class="modal-occ" data-f="note-form">
    <?= csrf_field() ?>
    <input type="hidden" name="do" value="note">
    <input type="hidden" name="id">
    <input type="hidden" name="date">
    <input type="hidden" name="back">
    <h3>Kun denne forekomst</h3>
    <label data-f="note-label">Note<textarea name="note" rows="3" maxlength="5000" <?= $canEdit ? '' : 'disabled' ?> placeholder="Fx &quot;Mødet holdes på Teams&quot; eller &quot;Afventer tal fra økonomi&quot;"></textarea></label>
    <div class="occ-by" data-f="note-by" hidden></div>
    <div class="field-label" data-f="links-label">Links</div>
    <ul class="plain" data-f="link-list"></ul>
    <div id="occ-links" <?= $canEdit ? '' : 'hidden' ?>>
      <div class="row link-row">
        <label class="grow">URL<input type="url" name="link_url[]" placeholder="https://"></label>
        <label class="grow">Tekst<input name="link_label[]"></label>
        <button type="button" class="btn small" data-remove-row aria-label="Fjern link">✕</button>
      </div>
    </div>
    <?php if ($canEdit): ?>
    <button type="button" class="btn small" data-add-link="occ-links">+ Tilføj link</button>
    <?php endif; ?>
    <div class="field-label modal-files-label" data-f="files-label">Filer</div>
    <ul class="plain files" data-f="files"></ul>
    <label <?= $canEdit ? '' : 'hidden' ?>>Upload filer (max <?= (int)config('max_upload_mb') ?> MB pr. fil)<input type="file" name="files[]" multiple></label>
    <?php if ($canEdit): ?>
    <button class="btn primary" type="submit">Gem note</button>
    <?php endif; ?>
  </form>
  <div class="actions">
    <a class="btn primary" data-f="edit" href="#">Redigér begivenhed</a>
    <a class="btn" data-f="poll" href="#">Find en dato</a>
    <a class="btn" data-f="copy" href="#">Kopiér</a>
    <button type="button" class="btn" data-close>Luk</button>
  </div>
 </div>
</dialog>

<?php
// Kalenderabonnement for det aktuelle filter (person/kategori). Søgning, periode og "Kun ikke-opfyldte" følger ikke med
$icalToken = Ical::token($myId);
$icalFilter = array_filter([
    $personId ? 'personen ' . (array_column($people, 'name', 'id')[$personId] ?? '?') : null,
    $categoryId ? 'kategorien ' . ($categories[$categoryId]['name'] ?? '?') : null,
]);
?>
<dialog class="modal" id="ical-modal" aria-labelledby="ical-modal-title">
 <div class="modal-body">
  <div class="modal-head">
    <h2 id="ical-modal-title">Abonnér i kalender</h2>
    <button type="button" class="modal-close" data-close aria-label="Luk">×</button>
  </div>
  <?php if ($icalToken): ?>
    <p><?= $icalFilter ? 'Adressen viser kun begivenheder for ' . h(implode(' og ', $icalFilter)) . '.'
      : 'Adressen viser alle begivenheder. Vælg en person eller kategori i filteret for at få en adresse kun til dem.' ?></p>
    <?php ical_address(Ical::url($icalToken, $personId, $categoryId, Ical::name($personId, $categoryId))); ?>
    <p class="muted">Du kan lave en ny adresse under <a href="account.php?year=<?= $year ?>#kalender">Min konto</a>, hvis den gamle er kommet ud.</p>
  <?php else: ?>
    <p>Abonnér på årshjulet i Outlook, Google Kalender, Apple Kalender eller Thunderbird, så begivenhederne vises i din egen kalender
      og opdateres, når årshjulet ændres.</p>
    <form method="post" action="account.php">
      <?= csrf_field() ?>
      <input type="hidden" name="do" value="ical">
      <input type="hidden" name="back" value="<?= h($_SERVER['REQUEST_URI'] . '#kalender') ?>">
      <button class="btn primary" type="submit">Opret min kalenderadresse</button>
    </form>
  <?php endif; ?>
  <div class="actions">
    <button type="button" class="btn" data-close>Luk</button>
  </div>
 </div>
</dialog>
<?php page_footer();
