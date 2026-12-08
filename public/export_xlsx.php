<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/Xlsx.php';

$period = Period::fromRequest(selected_year(), $_GET['zoom'] ?? null);
$personId = (int)($_GET['person'] ?? 0) ?: null;
$categoryId = (int)($_GET['category'] ?? 0) ?: null;
$onlyMissing = !empty($_GET['missing']);

$rows = [['Startdato', 'Slutdato', 'Titel', 'Beskrivelse', 'Note', 'Note af', 'Gentagelse', 'Personer', 'Afhænger af', 'Klar (forudsætninger opfyldt)', 'Opfyldt', 'Opfyldt af', 'Overskredet', 'Links', 'Filer', 'Kladde']];
foreach (Events::occurrencesBetween($period['from'], $period['to'], $personId, $categoryId, null, $onlyMissing) as $o) {
    $e = $o['event'];
    $rows[] = [
        new DateTimeImmutable($o['date']),
        new DateTimeImmutable($o['end']),
        $e['title'],
        (string)$e['description'],
        (string)$o['note'],
        (string)Events::noteText($o['note_at'], $o['note_by']),
        Recurrence::describe($e),
        implode(', ', array_column($e['people'], 'name')),
        implode(', ', array_map(fn($p) => $p['event']['title'] . ($p['done'] ? ' ✓' : ''), $o['prereqs'])),
        $o['blocked'] ? 'Nej' : 'Ja',
        $o['done'] ? 'Ja' : 'Nej',
        $o['completed'] ? Events::completedText($o['completed']) : '',
        $o['overdue'] ? 'Ja' : 'Nej',
        // Links og filer på begivenheden efterfulgt af dem, der kun gælder denne forekomst
        implode("\n", array_map(fn($l) => ($l['label'] ? $l['label'] . ': ' : '') . $l['url'], [...$e['links'], ...$o['links']])),
        implode("\n", array_column([...$e['files'], ...$o['files']], 'original_name')),
        $e['hidden'] ? 'Ja' : 'Nej', // "Vis ikke på årshjul"
    ];
}

$label = str_replace('/', '-', Period::label($period)); // "/" må ikke indgå i et arknavn
$data = Xlsx::build("Årshjul $label", $rows, [12, 12, 30, 45, 40, 28, 30, 28, 28, 14, 10, 32, 12, 45, 30, 10]);
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header("Content-Disposition: attachment; filename=\"aarshjul-" . str_replace(" ", "-", $label) . ".xlsx\"");
header('Content-Length: ' . strlen($data));
echo $data;
