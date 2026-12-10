<?php
declare(strict_types=1);

/**
 * "Husk mig på denne enhed": en cookie med selector:validator, der logger brugeren ind igen,
 * når sessionen er udløbet. Kun sha256 af validatoren gemmes, så en kopi af databasen ikke kan bruges
 * til at logge ind. Udløbet forlænges, hver gang cookien bruges. Validatoren skiftes ikke,
 * fordi flere samtidige forespørgsler (SVG, fetch) ellers kunne slås om den og logge brugeren ud.
 * En ny adgangskode, en deaktivering eller et forkert gæt på validatoren sletter alle brugerens tokens.
 */
final class Remember
{
    public const COOKIE = 'aarshjul_husk';
    public const DAYS = 30;

    /** Opretter et token for brugeren på denne enhed og sætter cookien. */
    public static function issue(int $userId): void
    {
        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        try {
            $pdo = db();
            $pdo->prepare('DELETE FROM remember_tokens WHERE expires_at < NOW()')->execute();
            $pdo->prepare('INSERT INTO remember_tokens (selector, validator_hash, user_id, user_agent, expires_at)
                VALUES (?, ?, ?, ?, NOW() + INTERVAL ? DAY)')
                ->execute([$selector, hash('sha256', $validator), $userId,
                    mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), self::DAYS]);
        } catch (PDOException $e) {
            error_log('Årshjul: kunne ikke huske enheden (mangler migrationen 2026-12-10-husk-mig.sql?): ' . $e->getMessage());
            return;
        }
        self::setCookie("$selector:$validator", time() + self::DAYS * 86400);
    }

    /**
     * Brugeren bag en gyldig cookie (aktiv og ikke udløbet), eller null. Forlænger udløbet.
     * En ugyldig cookie slettes. Passer selector, men ikke validator, slettes alle brugerens tokens,
     * fordi cookien så kan være stjålet og ændret.
     */
    public static function restore(): ?array
    {
        $parts = self::parse((string)($_COOKIE[self::COOKIE] ?? ''));
        if (!$parts) {
            if (isset($_COOKIE[self::COOKIE])) {
                self::clearCookie();
            }
            return null;
        }
        [$selector, $validator] = $parts;
        try {
            $pdo = db();
            $st = $pdo->prepare('SELECT r.validator_hash, u.* FROM remember_tokens r JOIN users u ON u.id = r.user_id
                WHERE r.selector = ? AND r.expires_at > NOW()');
            $st->execute([$selector]);
            $row = $st->fetch() ?: null;
            if (!$row || !$row['active'] || $row['password_hash'] === null) {
                self::clearCookie();
                return null;
            }
            if (!hash_equals($row['validator_hash'], hash('sha256', $validator))) {
                self::forgetUser((int)$row['id']);
                self::clearCookie();
                return null;
            }
            $pdo->prepare('UPDATE remember_tokens SET last_used_at = NOW(), expires_at = NOW() + INTERVAL ? DAY WHERE selector = ?')
                ->execute([self::DAYS, $selector]);
        } catch (PDOException) {
            return null; // Tabellen mangler; så huskes ingen
        }
        self::setCookie("$selector:$validator", time() + self::DAYS * 86400);
        unset($row['validator_hash']);
        return $row;
    }

    /** Glemmer denne enhed (ved log ud). */
    public static function forget(): void
    {
        $parts = self::parse((string)($_COOKIE[self::COOKIE] ?? ''));
        if ($parts) {
            try {
                db()->prepare('DELETE FROM remember_tokens WHERE selector = ?')->execute([$parts[0]]);
            } catch (PDOException) {
            }
        }
        if (isset($_COOKIE[self::COOKIE])) {
            self::clearCookie();
        }
    }

    /** Glemmer alle brugerens enheder (ny adgangskode, deaktivering). */
    public static function forgetUser(int $userId): void
    {
        try {
            db()->prepare('DELETE FROM remember_tokens WHERE user_id = ?')->execute([$userId]);
        } catch (PDOException) {
        }
    }

    /** Er denne enhed husket (har den en cookie)? */
    public static function active(): bool
    {
        return self::parse((string)($_COOKIE[self::COOKIE] ?? '')) !== null;
    }

    /** Deler cookiens værdi i [selector, validator], eller null, hvis formatet er forkert. */
    public static function parse(string $value): ?array
    {
        return preg_match('/^([0-9a-f]{24}):([0-9a-f]{64})$/D', $value, $m) ? [$m[1], $m[2]] : null;
    }

    private static function setCookie(string $value, int $expires): void
    {
        if (headers_sent()) {
            return;
        }
        setcookie(self::COOKIE, $value, [
            'expires'  => $expires,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
        $_COOKIE[self::COOKIE] = $value;
    }

    private static function clearCookie(): void
    {
        self::setCookie('', time() - 3600);
        unset($_COOKIE[self::COOKIE]);
    }
}
