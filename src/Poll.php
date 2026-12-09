<?php
declare(strict_types=1);

/**
 * "Find en dato": en afstemning om en begivenheds dato og tidspunkt, som på Doodle.
 * En administrator foreslår datoer/tidspunkter på event.php og inviterer brugere, der får en mail med et link til poll.php.
 * Her svarer de ja, hvis nødvendigt eller nej til hvert forslag. Opretteren får en mail for hvert svar.
 * Når et forslag vælges (event.php), overføres det til begivenhedens dato, og der lukkes for flere svar.
 */
final class Poll
{
    public const ANSWERS = ['yes' => 'Ja', 'maybe' => 'Hvis nødvendigt', 'no' => 'Nej'];
    public const MAX_OPTIONS = 50;
    public const MAX_COMMENT = 500;
    /** Tidspunktet, der sættes efter titlen, fx " kl. 17.00–19.00". Samme mønster som i app.js (Formular: Find en dato) */
    public const TIME_SUFFIX = '/ kl\. \d{2}\.\d{2}(–\d{2}\.\d{2})?$/u';

    private const USER_NAME = 'COALESCE(up.name, u.name)';
    private const JOIN_PERSON = ' LEFT JOIN people up ON up.id = u.person_id';

    /**
     * Afstemningen for en begivenhed, eller null. Med forslag (options, sorteret efter tid), inviterede
     * (invitees, nøglet på bruger-id, med name, email, active, invited_at, answered_at og comment) og
     * svar (answers[bruger-id][forslag-id] = yes|maybe|no).
     */
    public static function find(int $eventId): ?array
    {
        $pdo = db();
        try {
            $st = $pdo->prepare('SELECT p.event_id, p.created_by, p.respond_by, p.chosen_option_id, u.email AS creator_email, ' . self::USER_NAME . ' AS creator_name
                FROM polls p LEFT JOIN users u ON u.id = p.created_by' . self::JOIN_PERSON . ' WHERE p.event_id = ?');
            $st->execute([$eventId]);
        } catch (PDOException) {
            return null; // Tabellerne findes ikke endnu (migrationen er ikke kørt)
        }
        $poll = $st->fetch();
        if (!$poll) {
            return null;
        }
        $poll['created_by'] = $poll['created_by'] === null ? null : (int)$poll['created_by'];
        $poll['chosen_option_id'] = $poll['chosen_option_id'] === null ? null : (int)$poll['chosen_option_id'];

        $st = $pdo->prepare("SELECT id, start_date, TIME_FORMAT(start_time, '%H:%i') AS start_time, end_date, TIME_FORMAT(end_time, '%H:%i') AS end_time
            FROM poll_options WHERE event_id = ? ORDER BY start_date, start_time IS NOT NULL, start_time, end_date, end_time, id");
        $st->execute([$eventId]);
        $poll['options'] = array_map(fn($o) => ['id' => (int)$o['id']] + $o, $st->fetchAll());

        $st = $pdo->prepare('SELECT i.user_id, i.comment, UNIX_TIMESTAMP(i.invited_at) AS invited_at, UNIX_TIMESTAMP(i.answered_at) AS answered_at,
            ' . self::USER_NAME . ' AS name, u.email, u.active
            FROM poll_invitees i JOIN users u ON u.id = i.user_id' . self::JOIN_PERSON . ' WHERE i.event_id = ? ORDER BY name');
        $st->execute([$eventId]);
        $poll['invitees'] = [];
        foreach ($st as $r) {
            $poll['invitees'][(int)$r['user_id']] = [
                'user_id'     => (int)$r['user_id'],
                'name'        => $r['name'],
                'email'       => $r['email'],
                'active'      => (bool)$r['active'],
                'invited_at'  => $r['invited_at'] === null ? null : (int)$r['invited_at'],
                'answered_at' => $r['answered_at'] === null ? null : (int)$r['answered_at'],
                'comment'     => $r['comment'],
            ];
        }

        $st = $pdo->prepare('SELECT a.option_id, a.user_id, a.answer FROM poll_answers a JOIN poll_options o ON o.id = a.option_id WHERE o.event_id = ?');
        $st->execute([$eventId]);
        $poll['answers'] = [];
        foreach ($st as $r) {
            $poll['answers'][(int)$r['user_id']][(int)$r['option_id']] = $r['answer'];
        }
        return $poll;
    }

    /** Id'erne på begivenheder med en afstemning, som nøgler. */
    public static function eventIds(): array
    {
        try {
            return array_fill_keys(array_map('intval', db()->query('SELECT event_id FROM polls')->fetchAll(PDO::FETCH_COLUMN)), true);
        } catch (PDOException) {
            return [];
        }
    }

    /**
     * Åbne afstemninger, som brugeren er inviteret til, men ikke har svaret på (til forsiden).
     * @return list<array{event_id:int,title:string,respond_by:?string}>
     */
    public static function pendingFor(int $userId, string $today): array
    {
        try {
            $st = db()->prepare('SELECT e.id AS event_id, e.title, p.respond_by FROM poll_invitees i
                JOIN polls p ON p.event_id = i.event_id JOIN events e ON e.id = i.event_id
                WHERE i.user_id = ? AND i.answered_at IS NULL AND p.chosen_option_id IS NULL AND (p.respond_by IS NULL OR p.respond_by >= ?)
                ORDER BY p.respond_by IS NULL, p.respond_by, e.title');
            $st->execute([$userId, $today]);
        } catch (PDOException) {
            return [];
        }
        return array_map(fn($r) => ['event_id' => (int)$r['event_id']] + $r, $st->fetchAll());
    }

    /** Kan der stadig svares? Ikke når et forslag er valgt, eller "Svar inden" er passeret. */
    public static function isOpen(array $poll, string $today): bool
    {
        return $poll['chosen_option_id'] === null && ($poll['respond_by'] === null || $today <= $poll['respond_by']);
    }

    /**
     * Antal svar pr. forslag. @return array<int,array{yes:int,maybe:int,no:int}> nøglet på forslagets id
     * @param array<int,array<int,string>> $answers som Poll::find()['answers']
     */
    public static function tally(array $options, array $answers): array
    {
        $res = [];
        foreach ($options as $o) {
            $res[$o['id']] = ['yes' => 0, 'maybe' => 0, 'no' => 0];
        }
        foreach ($answers as $byOption) {
            foreach ($byOption as $optionId => $a) {
                if (isset($res[$optionId][$a])) {
                    $res[$optionId][$a]++;
                }
            }
        }
        return $res;
    }

    /** Forslagene, flest kan deltage i (ja + hvis nødvendigt; ved lighed flest ja). Tom, hvis ingen har sagt ja eller måske. @return list<int> */
    public static function best(array $tally): array
    {
        $score = fn($t) => [$t['yes'] + $t['maybe'], $t['yes']];
        $top = null;
        foreach ($tally as $t) {
            if ($t['yes'] + $t['maybe'] > 0 && ($top === null || $score($t) > $top)) {
                $top = $score($t);
            }
        }
        return $top === null ? [] : array_keys(array_filter($tally, fn($t) => $score($t) === $top));
    }

    /**
     * Læser "Find en dato" fra event.php: poll_on, poll_users[], poll_respond_by, poll_chosen og forslagene i
     * poll_option[] (id eller tom), poll_start_date[], poll_start_time[], poll_end_date[], poll_end_time[].
     * Returnerer null, hvis der ikke skal være en afstemning (poll_on er ikke sat). Fejl tilføjes $errors.
     * @param list<int> $userIds de aktive brugere, der kan inviteres
     * @return ?array{invitees:list<int>,respond_by:?string,chosen:?int,options:list<array>}
     */
    public static function parse(array $in, array $userIds, array &$errors): ?array
    {
        if (empty($in['poll_on'])) {
            return null;
        }
        $invitees = array_values(array_unique(array_filter(array_map('intval', (array)($in['poll_users'] ?? [])),
            fn($u) => in_array($u, $userIds, true))));
        if (!$invitees) {
            $errors[] = 'Vælg mindst én deltager under "Find en dato".';
        }
        $respondBy = trim((string)($in['poll_respond_by'] ?? '')) ?: null;
        if ($respondBy !== null && !self::isDate($respondBy)) {
            $errors[] = '"Svar inden" er ikke en gyldig dato.';
        }
        $options = [];
        $field = fn(string $name, int|string $i) => trim((string)(((array)($in[$name] ?? []))[$i] ?? ''));
        foreach (array_keys((array)($in['poll_start_date'] ?? [])) as $i) {
            $o = [
                'id'         => (int)$field('poll_option', $i) ?: null,
                'start_date' => $field('poll_start_date', $i),
                'start_time' => $field('poll_start_time', $i),
                'end_date'   => $field('poll_end_date', $i),
                'end_time'   => $field('poll_end_time', $i),
            ];
            if ($o['start_date'] === '' && $o['start_time'] === '' && $o['end_date'] === '' && $o['end_time'] === '') {
                continue; // tom række
            }
            [$o, $err] = self::normalizeOption($o);
            if ($err !== null) {
                $errors[] = 'Forslag ' . (count($options) + 1) . ': ' . $err;
            }
            $options[] = $o;
        }
        if (!$options) {
            $errors[] = 'Tilføj mindst ét forslag til dato og tidspunkt under "Find en dato".';
        } elseif (count($options) > self::MAX_OPTIONS) {
            $errors[] = 'Der kan højst være ' . self::MAX_OPTIONS . ' forslag.';
        }
        return [
            'invitees'   => $invitees,
            'respond_by' => $respondBy,
            'chosen'     => (int)($in['poll_chosen'] ?? 0) ?: null,
            'options'    => $options,
        ];
    }

    /**
     * Tjekker ét forslag. En tom slutdato bliver startdatoen, og tomme tidspunkter bliver null (hele dagen).
     * @return array{0:array,1:?string} [forslaget, fejlbesked eller null]
     */
    public static function normalizeOption(array $o): array
    {
        $o['start_time'] = ($o['start_time'] ?? '') === '' ? null : $o['start_time'];
        $o['end_time'] = ($o['end_time'] ?? '') === '' ? null : $o['end_time'];
        $o['end_date'] = ($o['end_date'] ?? '') === '' ? $o['start_date'] : $o['end_date'];
        if (!self::isDate($o['start_date'])) {
            return [$o, 'Startdatoen er ugyldig.'];
        }
        if (!self::isDate($o['end_date'])) {
            return [$o, 'Slutdatoen er ugyldig.'];
        }
        foreach (['start_time' => 'Starttidspunktet', 'end_time' => 'Sluttidspunktet'] as $k => $label) {
            if ($o[$k] !== null && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $o[$k])) {
                return [$o, "$label er ugyldigt."];
            }
        }
        if ($o['end_time'] !== null && $o['start_time'] === null) {
            return [$o, 'Angiv et starttidspunkt, når der er et sluttidspunkt.'];
        }
        if ($o['end_date'] < $o['start_date']) {
            return [$o, 'Slutdatoen er før startdatoen.'];
        }
        if ($o['end_date'] === $o['start_date'] && $o['end_time'] !== null && $o['end_time'] <= $o['start_time']) {
            return [$o, 'Sluttidspunktet skal være efter starttidspunktet.'];
        }
        if ((new DateTimeImmutable($o['start_date']))->diff(new DateTimeImmutable($o['end_date']))->days + 1 > 366) {
            return [$o, 'Et forslag kan højst vare 366 dage.'];
        }
        return [$o, null];
    }

    /**
     * Gemmer afstemningen fra parse() for $eventId, eller sletter den, hvis $poll er null. Kaldes efter Events::save.
     * Forslag med id beholder deres svar. Fjernes en deltager, slettes deltagerens svar.
     * $userId bliver opretter, hvis afstemningen er ny.
     * @return list<int> deltagerne, der endnu ikke har fået en invitation (se invite)
     */
    public static function save(int $eventId, ?array $poll, int $userId): array
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            if ($poll === null) {
                $pdo->prepare('DELETE FROM polls WHERE event_id = ?')->execute([$eventId]);
                $pdo->prepare('DELETE FROM poll_options WHERE event_id = ?')->execute([$eventId]); // svarene slettes af ON DELETE CASCADE
                $pdo->prepare('DELETE FROM poll_invitees WHERE event_id = ?')->execute([$eventId]);
                $pdo->commit();
                return [];
            }
            $pdo->prepare('INSERT INTO polls (event_id, created_by, respond_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE respond_by = VALUES(respond_by)')
                ->execute([$eventId, $userId, $poll['respond_by']]);

            $st = $pdo->prepare('SELECT id FROM poll_options WHERE event_id = ?');
            $st->execute([$eventId]);
            $existing = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
            $kept = [];
            $upd = $pdo->prepare('UPDATE poll_options SET start_date = ?, start_time = ?, end_date = ?, end_time = ? WHERE id = ? AND event_id = ?');
            $ins = $pdo->prepare('INSERT INTO poll_options (event_id, start_date, start_time, end_date, end_time) VALUES (?, ?, ?, ?, ?)');
            foreach ($poll['options'] as $o) {
                $vals = [$o['start_date'], $o['start_time'], $o['end_date'], $o['end_time']];
                if ($o['id'] !== null && in_array($o['id'], $existing, true) && !in_array($o['id'], $kept, true)) {
                    $upd->execute([...$vals, $o['id'], $eventId]);
                    $kept[] = $o['id'];
                } else {
                    $ins->execute([$eventId, ...$vals]);
                }
            }
            $del = $pdo->prepare('DELETE FROM poll_options WHERE id = ?');
            foreach (array_diff($existing, $kept) as $oid) {
                $del->execute([$oid]);
            }
            $chosen = in_array($poll['chosen'], $kept, true) ? $poll['chosen'] : null;
            $pdo->prepare('UPDATE polls SET chosen_option_id = ? WHERE event_id = ?')->execute([$chosen, $eventId]);

            $st = $pdo->prepare('SELECT user_id FROM poll_invitees WHERE event_id = ?');
            $st->execute([$eventId]);
            $current = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
            foreach (array_diff($current, $poll['invitees']) as $uid) {
                $pdo->prepare('DELETE FROM poll_invitees WHERE event_id = ? AND user_id = ?')->execute([$eventId, $uid]);
                $pdo->prepare('DELETE a FROM poll_answers a JOIN poll_options o ON o.id = a.option_id WHERE o.event_id = ? AND a.user_id = ?')
                    ->execute([$eventId, $uid]);
            }
            $ins = $pdo->prepare('INSERT INTO poll_invitees (event_id, user_id) VALUES (?, ?)');
            foreach (array_diff($poll['invitees'], $current) as $uid) {
                $ins->execute([$eventId, $uid]);
            }

            $st = $pdo->prepare('SELECT user_id FROM poll_invitees WHERE event_id = ? AND invited_at IS NULL');
            $st->execute([$eventId]);
            $uninvited = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
            $pdo->commit();
            return $uninvited;
        } catch (Throwable $t) {
            $pdo->rollBack();
            throw $t;
        }
    }

    /**
     * Sender invitationen til $userIds. Mailen er fra $inviterId (navnet står i teksten, og svar går til vedkommende).
     * Returnerer fejl[] for de mails, der ikke kunne sendes; de forsøges igen, næste gang begivenheden gemmes.
     */
    public static function invite(int $eventId, array $userIds, int $inviterId): array
    {
        $poll = self::find($eventId);
        $event = Events::find($eventId);
        if (!$poll || !$event || !$userIds) {
            return [];
        }
        $inviter = self::user($inviterId);
        $errors = [];
        $mark = db()->prepare('UPDATE poll_invitees SET invited_at = NOW() WHERE event_id = ? AND user_id = ?');
        foreach ($userIds as $uid) {
            $u = $poll['invitees'][$uid] ?? null;
            if (!$u || !$u['active']) {
                continue;
            }
            $body = self::inviteMail($u['name'], $inviter['name'] ?? 'Årshjul', $event['title'], (string)$event['description'],
                array_map([self::class, 'optionText'], $poll['options']), $poll['respond_by'], self::link($eventId));
            $err = Mailer::send($u['email'], self::inviteSubject($event['title']), $body, $inviter['email'] ?? '');
            if ($err) {
                $errors[] = 'Invitationen til ' . $u['name'] . ' kunne ikke sendes: ' . implode(' ', $err);
            } else {
                $mark->execute([$eventId, $uid]);
            }
        }
        return $errors;
    }

    /**
     * Gemmer en inviteret brugers svar: $answers[forslag-id] = yes|maybe|no (mangler et, er svaret nej) og en kommentar.
     * Opretteren får en mail om svaret (fejl ved afsendelse logges kun). Returnerer fejl[].
     */
    public static function answer(int $eventId, int $userId, array $answers, string $comment, string $today): array
    {
        $poll = self::find($eventId);
        if (!$poll) {
            return ['Begivenheden har ingen "Find en dato".'];
        }
        if (!isset($poll['invitees'][$userId])) {
            return ['Du er ikke inviteret til at svare.'];
        }
        if (!self::isOpen($poll, $today)) {
            return ['Der er lukket for svar.'];
        }
        $comment = trim($comment);
        if (mb_strlen($comment) > self::MAX_COMMENT) {
            return ['Kommentaren må højst være ' . self::MAX_COMMENT . ' tegn.'];
        }
        $mine = [];
        foreach ($poll['options'] as $o) {
            $a = (string)($answers[$o['id']] ?? 'no');
            $mine[$o['id']] = isset(self::ANSWERS[$a]) ? $a : 'no';
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $ins = $pdo->prepare('INSERT INTO poll_answers (option_id, user_id, answer) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE answer = VALUES(answer)');
            foreach ($mine as $oid => $a) {
                $ins->execute([$oid, $userId, $a]);
            }
            $pdo->prepare('UPDATE poll_invitees SET answered_at = NOW(), comment = ? WHERE event_id = ? AND user_id = ?')
                ->execute([$comment === '' ? null : $comment, $eventId, $userId]);
            $pdo->commit();
        } catch (Throwable $t) {
            $pdo->rollBack();
            return ['Kunne ikke gemme svaret: ' . $t->getMessage()];
        }

        // Besked til opretteren, medmindre det er opretteren selv, der svarer
        if ($poll['created_by'] !== null && $poll['created_by'] !== $userId && $poll['creator_email']) {
            $event = Events::find($eventId);
            $poll['answers'][$userId] = $mine;
            $tally = self::tally($poll['options'], $poll['answers']);
            $lines = array_map(fn($o) => self::optionText($o) . ': ' . self::ANSWERS[$mine[$o['id']]]
                . ' (i alt ' . self::countText($tally[$o['id']]) . ')', $poll['options']);
            $name = $poll['invitees'][$userId]['name'];
            $err = Mailer::send($poll['creator_email'], self::answerSubject($name, $event['title'] ?? ''),
                self::answerMail((string)$poll['creator_name'], $name, $event['title'] ?? '', $lines, $comment, self::link($eventId)));
            if ($err) {
                error_log('Årshjul: kunne ikke sende mail om svar på "Find en dato" til ' . $poll['creator_email'] . ': ' . implode(' ', $err));
            }
        }
        return [];
    }

    /** Navn (personens, hvis brugeren er koblet til en) og mail på en bruger, eller null. */
    public static function user(int $userId): ?array
    {
        $st = db()->prepare('SELECT ' . self::USER_NAME . ' AS name, u.email FROM users u' . self::JOIN_PERSON . ' WHERE u.id = ?');
        $st->execute([$userId]);
        return $st->fetch() ?: null;
    }

    /** "3 ja, 1 hvis nødvendigt" */
    public static function countText(array $t): string
    {
        return $t['yes'] . ' ja' . ($t['maybe'] ? ', ' . $t['maybe'] . ' hvis nødvendigt' : '');
    }

    /**
     * Et forslag som tekst: "tirsdag 3. marts 2026 kl. 17.00–19.00", "tirsdag 3. marts 2026" (hele dagen)
     * eller "fredag 3. juli kl. 16.00 – søndag 5. juli 2026 kl. 12.00".
     */
    public static function optionText(array $o): string
    {
        $day = fn(string $d, bool $year) => WEEKDAYS_DA[(int)(new DateTimeImmutable($d))->format('N')] . ' ' . date_da($d, $year);
        $t = fn(?string $time) => $time === null ? '' : ' kl. ' . str_replace(':', '.', $time);
        if ($o['start_date'] === $o['end_date']) {
            return $day($o['start_date'], true) . self::timeSuffix($o);
        }
        return $day($o['start_date'], substr($o['start_date'], 0, 4) !== substr($o['end_date'], 0, 4)) . $t($o['start_time'])
            . ' – ' . $day($o['end_date'], true) . $t($o['end_time']);
    }

    /** Tidspunktet, der sættes efter titlen, når forslaget vælges: " kl. 17.00–19.00", " kl. 17.00" eller "" (hele dagen). */
    public static function timeSuffix(array $o): string
    {
        if ($o['start_time'] === null) {
            return '';
        }
        return ' kl. ' . str_replace(':', '.', $o['start_time']) . ($o['end_time'] !== null ? '–' . str_replace(':', '.', $o['end_time']) : '');
    }

    /** Titlen med forslagets tidspunkt efter sig. Et tidspunkt fra et tidligere valg erstattes. Samme regel som i app.js. */
    public static function titleWithTime(string $title, array $o): string
    {
        return preg_replace(self::TIME_SUFFIX, '', rtrim($title)) . self::timeSuffix($o);
    }

    public static function link(int $eventId): string
    {
        return config('app_url') . '/poll.php?id=' . $eventId;
    }

    public static function inviteSubject(string $title): string
    {
        return 'Invitation til ' . self::oneLine($title) . ' – find dato';
    }

    /** @param list<string> $options forslagene som tekst (optionText) */
    public static function inviteMail(string $name, string $inviter, string $title, string $description, array $options, ?string $respondBy, string $link): string
    {
        $description = trim($description);
        return "Hej $name\n\n"
            . "$inviter inviterer dig til \"$title\" og vil gerne finde en dato, der passer de fleste.\n\n"
            . ($description !== '' ? "$description\n\n" : '')
            . "Forslag:\n" . implode('', array_map(fn($o) => "- $o\n", $options)) . "\n"
            . 'Svar her' . ($respondBy !== null ? ' senest ' . date_da($respondBy, true) : '') . ":\n\n"
            . "$link\n\n"
            . "Du logger ind med din e-mailadresse. Svarer du på denne e-mail, går svaret til $inviter.\n";
    }

    public static function answerSubject(string $name, string $title): string
    {
        return self::oneLine($name) . ' har svaret: ' . self::oneLine($title) . ' – find dato';
    }

    /** @param list<string> $lines ét forslag pr. linje med svaret */
    public static function answerMail(string $creator, string $name, string $title, array $lines, string $comment, string $link): string
    {
        return "Hej $creator\n\n"
            . "$name har svaret på, hvornår \"$title\" kan holdes:\n\n"
            . implode('', array_map(fn($l) => "- $l\n", $lines))
            . ($comment !== '' ? "\nKommentar: $comment\n" : '')
            . "\nSe alle svar her:\n\n$link\n";
    }

    /** Emnefelter må ikke indeholde linjeskift (se Mailer::buildMessage) */
    private static function oneLine(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    private static function isDate(mixed $d): bool
    {
        return is_string($d) && ($p = DateTimeImmutable::createFromFormat('!Y-m-d', $d)) && $p->format('Y-m-d') === $d;
    }
}
