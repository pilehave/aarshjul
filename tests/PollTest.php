<?php
declare(strict_types=1);

// --- Poll ("Find en dato") og kladder ---

/** Et forslag med standardværdier, der kan overskrives. */
function poll_opt(array $o = []): array
{
    return $o + ['id' => 1, 'start_date' => '2026-03-03', 'start_time' => '17:00', 'end_date' => '2026-03-03', 'end_time' => '19:00'];
}

test('Et forslag uden slutdato og tidspunkter bliver hele dagen', function () {
    [$o, $err] = Poll::normalizeOption(['start_date' => '2026-03-03', 'start_time' => '', 'end_date' => '', 'end_time' => '']);
    assert_same(null, $err);
    assert_same(['2026-03-03', null, null], [$o['end_date'], $o['start_time'], $o['end_time']]);
});

test('Ugyldige forslag afvises', function () {
    $cases = [
        'ugyldig startdato'        => ['start_date' => '2026-02-30'],
        'slut før start'           => ['end_date' => '2026-03-02'],
        'sluttid før starttid'     => ['start_time' => '19:00', 'end_time' => '17:00'],
        'sluttid lig starttid'     => ['end_time' => '17:00'],
        'sluttid uden starttid'    => ['start_time' => ''],
        'ugyldigt tidspunkt'       => ['start_time' => '25:00'],
        'over 366 dage'            => ['end_date' => '2027-03-05'],
    ];
    foreach ($cases as $name => $o) {
        assert_true(Poll::normalizeOption(poll_opt($o))[1] !== null, $name);
    }
    // Over midnat er i orden, når slutdatoen er dagen efter
    assert_same(null, Poll::normalizeOption(poll_opt(['start_time' => '22:00', 'end_date' => '2026-03-04', 'end_time' => '02:00']))[1]);
});

test('parse giver null uden poll_on og læser forslag, deltagere og valg', function () {
    $errors = [];
    assert_same(null, Poll::parse(['poll_users' => [1]], [1], $errors));
    $p = Poll::parse([
        'poll_on' => '1', 'poll_users' => ['2', '2', '9'], 'poll_respond_by' => '2026-02-20', 'poll_chosen' => '5',
        'poll_option' => ['5', ''], 'poll_start_date' => ['2026-03-03', ''], 'poll_start_time' => ['17:00', ''],
        'poll_end_date' => ['', ''], 'poll_end_time' => ['19:00', ''],
    ], [1, 2], $errors);
    assert_same([], $errors);
    assert_same([2], $p['invitees'], 'kun kendte brugere, én gang');
    assert_same('2026-02-20', $p['respond_by']);
    assert_same(5, $p['chosen']);
    assert_same(1, count($p['options']), 'tomme rækker springes over');
    assert_same(['id' => 5, 'start_date' => '2026-03-03', 'start_time' => '17:00', 'end_date' => '2026-03-03', 'end_time' => '19:00'], $p['options'][0]);
});

test('parse kræver deltagere og forslag og nummererer fejl i forslagene', function () {
    $errors = [];
    Poll::parse(['poll_on' => '1'], [1], $errors);
    assert_same(2, count($errors));
    $errors = [];
    Poll::parse(['poll_on' => '1', 'poll_users' => [1], 'poll_respond_by' => 'i morgen',
        'poll_start_date' => ['2026-03-03', '2026-03-04'], 'poll_end_date' => ['', '2026-03-01']], [1], $errors);
    assert_same(['"Svar inden" er ikke en gyldig dato.', 'Forslag 2: Slutdatoen er før startdatoen.'], $errors);
});

test('Svarene tælles pr. forslag, og det bedste har flest ja + hvis nødvendigt', function () {
    $options = [poll_opt(['id' => 1]), poll_opt(['id' => 2]), poll_opt(['id' => 3])];
    $answers = [
        10 => [1 => 'yes', 2 => 'maybe', 3 => 'no'],
        11 => [1 => 'no', 2 => 'yes', 3 => 'no'],
        12 => [1 => 'yes', 2 => 'yes'],
    ];
    $t = Poll::tally($options, $answers);
    assert_same(['yes' => 2, 'maybe' => 0, 'no' => 1], $t[1]);
    assert_same(['yes' => 2, 'maybe' => 1, 'no' => 0], $t[2]);
    assert_same([2], Poll::best($t));
    // Ved lige mange, der kan deltage, vinder flest ja; er det også lige, er begge bedst
    assert_same([1], Poll::best([1 => ['yes' => 2, 'maybe' => 0, 'no' => 0], 2 => ['yes' => 1, 'maybe' => 1, 'no' => 0]]));
    assert_same([1, 2], Poll::best([1 => ['yes' => 1, 'maybe' => 0, 'no' => 0], 2 => ['yes' => 1, 'maybe' => 0, 'no' => 0]]));
    assert_same([], Poll::best([1 => ['yes' => 0, 'maybe' => 0, 'no' => 3]]), 'ingen bedste, når ingen kan');
});

test('Der kan svares, indtil en dato er valgt, eller svarfristen er passeret', function () {
    $p = ['chosen_option_id' => null, 'respond_by' => '2026-03-01'];
    assert_true(Poll::isOpen($p, '2026-03-01'), 'sidste dag er med');
    assert_true(!Poll::isOpen($p, '2026-03-02'));
    assert_true(Poll::isOpen(['respond_by' => null] + $p, '2030-01-01'));
    assert_true(!Poll::isOpen(['chosen_option_id' => 3] + $p, '2026-02-01'));
});

test('Forslag som tekst og tidspunktet efter titlen', function () {
    assert_same('tirsdag 3. marts 2026 kl. 17.00–19.00', Poll::optionText(poll_opt()));
    assert_same('tirsdag 3. marts 2026', Poll::optionText(poll_opt(['start_time' => null, 'end_time' => null])));
    assert_same('fredag 3. juli kl. 16.00 – søndag 5. juli 2026 kl. 12.00',
        Poll::optionText(poll_opt(['start_date' => '2026-07-03', 'start_time' => '16:00', 'end_date' => '2026-07-05', 'end_time' => '12:00'])));
    assert_same(' kl. 17.00', Poll::timeSuffix(poll_opt(['end_time' => null])));
    assert_same('', Poll::timeSuffix(poll_opt(['start_time' => null, 'end_time' => null])));
    assert_same('Bestyrelsesmøde kl. 17.00–19.00', Poll::titleWithTime('Bestyrelsesmøde', poll_opt()));
    // Et tidspunkt fra et tidligere valg erstattes i stedet for at blive gentaget
    assert_same('Bestyrelsesmøde kl. 10.00', Poll::titleWithTime('Bestyrelsesmøde kl. 17.00–19.00 ', poll_opt(['start_time' => '10:00', 'end_time' => null])));
    assert_same('Møde', Poll::titleWithTime('Møde kl. 17.00', poll_opt(['start_time' => null, 'end_time' => null])));
});

test('Invitationen har emnet "Invitation til … – find dato" og nævner, hvem der inviterer', function () {
    assert_same('Invitation til Bestyrelsesmøde – find dato', Poll::inviteSubject("Bestyrelsesmøde\n"));
    $body = Poll::inviteMail('Bo', 'Anne Holm', 'Bestyrelsesmøde', '', ['tirsdag 3. marts 2026'], '2026-02-20', 'https://aarshjul.example/poll.php?id=7');
    assert_true(str_starts_with($body, "Hej Bo\n"));
    assert_true(str_contains($body, 'Anne Holm inviterer dig til "Bestyrelsesmøde"'));
    assert_true(str_contains($body, "- tirsdag 3. marts 2026\n"));
    assert_true(str_contains($body, 'senest 20. februar 2026'));
    assert_true(str_contains($body, "\nhttps://aarshjul.example/poll.php?id=7\n"), 'linket står på sin egen linje');
    assert_true(!str_contains(Poll::inviteMail('Bo', 'Anne', 'X', '', [], null, 'l'), 'senest'));
});

test('Linket til svarsiden bygges ud fra app_url', function () {
    assert_same(config('app_url') . '/poll.php?id=7', Poll::link(7));
});

test('Mailen til opretteren viser svarene og kommentaren', function () {
    assert_same('Bo Berg har svaret: Møde – find dato', Poll::answerSubject('Bo Berg', 'Møde'));
    $body = Poll::answerMail('Anne', 'Bo Berg', 'Møde', ['tirsdag 3. marts 2026: Ja (i alt 2 ja)'], 'Kommer lidt senere', 'https://x/poll.php?id=1');
    assert_true(str_contains($body, 'Bo Berg har svaret'));
    assert_true(str_contains($body, "- tirsdag 3. marts 2026: Ja (i alt 2 ja)\n"));
    assert_true(str_contains($body, 'Kommentar: Kommer lidt senere'));
    assert_same('2 ja, 1 hvis nødvendigt', Poll::countText(['yes' => 2, 'maybe' => 1, 'no' => 0]));
});

test('Kladder vises ikke i hjulet, men nøglerne bevares', function () {
    $occ = [0 => ['event' => ['hidden' => false]], 1 => ['event' => ['hidden' => true]], 2 => ['event' => ['hidden' => false]]];
    assert_same([0, 2], array_keys(Events::onWheel($occ)));
});

test('Søgeordet "kladde" finder kladder', function () {
    $e = ev(['title' => 'Møde', 'description' => null, 'category_name' => 'Ledelse', 'people' => [], 'hidden' => true]);
    assert_true(Events::matches($e, 'kladde møde'));
    assert_true(!Events::matches(['hidden' => false] + $e, 'kladde'));
});

test('Mailen kan have en svaradresse (Reply-To)', function () {
    [$h] = parse_mail(Mailer::buildMessage('a@example.com', 'Emne', 'x', 'b@example.com', '', 'anne@example.com'));
    assert_same('<anne@example.com>', $h['Reply-To']);
    [$h] = parse_mail(Mailer::buildMessage('a@example.com', 'Emne', 'x', 'b@example.com', ''));
    assert_true(!isset($h['Reply-To']), 'ingen Reply-To som standard');
    try {
        Mailer::buildMessage('a@example.com', 'Emne', 'x', 'b@example.com', '', "x@example.com>\r\nBcc: <y@example.com");
        assert_true(false, 'en ugyldig svaradresse skulle afvises');
    } catch (InvalidArgumentException) {
    }
});
