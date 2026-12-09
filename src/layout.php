<?php
declare(strict_types=1);

/** Adressen på en fil i public/assets med ændringstidspunktet, så browseren henter en ny version efter ændringer */
function asset(string $file): string
{
    return 'assets/' . $file . '?v=' . @filemtime(__DIR__ . '/../public/assets/' . $file);
}

function page_header(string $title): void
{
    $flash = flash();
    // Topbarens udseende fra Indstillinger → Design af topbar
    $bg = Settings::topbarBg();
    $brand = Settings::topbarText();
    $logo = Settings::topbarLogo();
    ?><!doctype html>
<html lang="da">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> · <?= h($brand !== '' ? $brand : 'Årshjul') ?></title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 16 16%27%3E%3Ccircle cx=%278%27 cy=%278%27 r=%277%27 fill=%27%23<?= substr($bg, 1) ?>%27/%3E%3C/svg%3E">
<link rel="preload" href="assets/<?= Wheel::FONT_FILE ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= asset('style.css') ?>">
</head>
<body>
<header class="topbar" style="--topbar-bg: <?= $bg ?>; --topbar-fg: <?= Settings::topbarFg() ?>; --logo-h: <?= Settings::logoHeight() ?>px">
  <a class="brand" href="index.php"<?= $brand === '' ? ' aria-label="Forside"' : '' ?>>
    <?php if ($logo): ?><img class="brand-logo" src="logo.php?v=<?= h($logo['v']) ?>" alt=""><?php else: ?>◔<?php endif; ?>
    <?php if ($brand !== ''): ?><span><?= h($brand) ?></span><?php endif; ?>
  </a>
<?php if ($user = Auth::user()): ?>
  <?php if (Auth::can('admin')): $y = selected_year(); $page = basename($_SERVER['SCRIPT_NAME'] ?? ''); ?>
  <nav class="adminnav" aria-label="Administration">
    <?php foreach (['categories.php' => 'Kategorier', 'people.php' => 'Personer', 'users.php' => 'Brugere', 'import.php' => 'Skabelon', 'settings.php' => 'Indstillinger'] as $file => $text): ?>
      <a href="<?= h("$file?year=$y") ?>" <?= $page === $file ? 'aria-current="page"' : '' ?>><?= h($text) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>
  <form method="post" action="logout.php" class="userbox">
    <?= csrf_field() ?>
    <a href="account.php" title="<?= h($user['email'] . ' · ' . Auth::ROLES[$user['role']]) ?>"><?= h($user['name']) ?></a>
    <button class="btn small" type="submit">Log ud</button>
  </form>
<?php endif; ?>
</header>
<main>
<?php if ($flash): ?>
  <div class="flash flash-<?= h($flash['type']) ?>" role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>"><?= h($flash['msg']) ?></div>
<?php endif;
}

/** Felterne til en ny adgangskode, der skal tastes to gange (se Auth::validatePassword). */
function password_fields(): void
{
    ?>
    <label>Ny adgangskode *<input type="password" name="password" required minlength="12" maxlength="256" autocomplete="new-password"></label>
    <label>Gentag ny adgangskode *<input type="password" name="password2" required minlength="12" maxlength="256" autocomplete="new-password"></label>
    <p class="muted">Mindst 12 tegn med mindst ét stort bogstav, ét lille bogstav og ét tal. Specialtegn er tilladt. Felter med * skal udfyldes.</p>
<?php
}

/** En kalenderadresse (Ical::url) med kopiér-knap og vejledning. Bruges på account.php og i forsidens dialog. */
function ical_address(string $url): void
{
    ?>
    <div class="ical-url">
      <input type="text" value="<?= h($url) ?>" readonly aria-label="Kalenderadresse" onfocus="this.select()">
      <button class="btn" type="button" data-copy aria-live="polite">Kopiér</button>
    </div>
    <p class="muted"><strong>Del ikke adressen.</strong> Alle med adressen kan se begivenhederne, uden at logge ind.</p>
    <details class="ical-help">
      <summary>Sådan abonnerer du</summary>
      <ul>
        <li><strong>Outlook</strong>: Kalender → Tilføj kalender → Abonnér fra internettet → indsæt adressen.</li>
        <li><strong>Google Kalender</strong> (på en computer): Andre kalendere → + → Fra webadresse → indsæt adressen.</li>
        <li><strong>Apple Kalender</strong>: Arkiv → Nyt kalenderabonnement → indsæt adressen.</li>
        <li><strong>Thunderbird</strong>: Kalender → Tilføj kalender... → På netværket → indsæt adressen i Adresse → Find kalendere → Abonnér.</li>
      </ul>
      <p class="muted">Kalenderen viser forekomster fra et år tilbage til to år frem. Kalenderprogrammet henter selv ændringer,
        men Outlook og Google gør det ofte kun nogle gange i døgnet.</p>
    </details>
<?php
}

function page_footer(): void
{
    ?></main>
<script src="<?= asset('app.js') ?>"></script>
</body>
</html>
<?php
}
