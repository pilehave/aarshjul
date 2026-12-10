# Årshjul (proof of concept)

Ren PHP 8.1+ og MySQL/MariaDB via PDO. Ingen framework og ingen Composer-pakker.

## Udviklingsmiljø med Docker (Windows/Docker Desktop)

Kræver Docker Desktop. Fra projektmappen (PowerShell eller terminalen i VS Code):

```powershell
copy .env.example .env      # første gang; ret evt. adgangskoder og porte
docker compose up -d --build
```

| Tjeneste   | Adresse                 | Bemærkning                                         |
|------------|-------------------------|----------------------------------------------------|
| Webapp     | http://localhost:8080   | PHP 8.5.12 + Apache, webrod `public/`              |
| phpMyAdmin | http://localhost:8081   | Logger automatisk ind som root                     |
| Mailpit    | http://localhost:8025   | Fanger alle mails under udvikling                  |
| MariaDB    | `localhost:3306`        | 10.11, data i named volume `db_data`               |

Projektmappen er mountet i containeren, så ændringer i VS Code slår igennem med det samme.
Databaseoplysningerne står i `.env` og gives til PHP som `DB_HOST`, `DB_NAME`, `DB_USER` og
`DB_PASS`. Første gang databasen oprettes, køres scripts i `db/init/` (tabeller fra
`sql/schema.sql` og eksempeldata fra `sql/seed.sql`).

```powershell
docker compose logs -f web             # Apache/PHP-log
docker compose exec web bash           # shell i webcontaineren (Composer er installeret)
docker compose down                    # stop (data bevares)
docker compose down -v                 # stop og slet databasen; init-scripts køres igen ved næste start
```

**Opdatering af en eksisterende database:** init-scripts køres kun første gang. Ændringer i skemaet
ligger som scripts i `sql/migrations/` og køres manuelt, fx:

```powershell
Get-Content sql/migrations/2026-10-03-categories.sql | docker compose exec -T db sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"'
```

Er en port optaget (fx en lokal MySQL på 3306), så ret `DB_FORWARD_PORT`, `WEB_PORT` eller
`PMA_PORT` i `.env`.

## Kom i gang uden Docker

```bash
# 1) Database (opretter databasen "aarshjul" og fylder eksempeldata i)
mysql -u root -p < sql/schema.sql
mysql -u root -p aarshjul < sql/seed.sql
mysql -u root -p -e "CREATE USER 'aarshjul'@'localhost' IDENTIFIED BY 'aarshjul';
                     GRANT ALL ON aarshjul.* TO 'aarshjul'@'localhost';"

# 2) Start PHP's indbyggede webserver med public/ som webrod
php -S localhost:8080 -t public
```

Åbn http://localhost:8080. Databaseoplysninger står i `config.php` og kan overstyres med
miljøvariabler (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` eller med præfikset `AARSHJUL_`)
eller en `config.local.php`, der returnerer et array.

Kræver PHP-udvidelserne `pdo_mysql`, `zip` (Excel-eksport), `fileinfo` og `mbstring`.
På Apache/nginx skal webroden pege på `public/`, så `storage/` og `src/` ikke er tilgængelige.

## Login

Alle sider kræver login. Den første administrator oprettes fra kommandolinjen (scriptet spørger om
mail, navn og adgangskode):

```powershell
docker compose exec web php bin/create-admin.php
```

Øvrige brugere oprettes under knappen "Brugere" med en af tre roller:

| Rolle         | Kan                                                                          |
|---------------|------------------------------------------------------------------------------|
| Læser         | se hjul og liste, åbne vedhæftede filer og eksportere                        |
| Bidragyder    | desuden sætte flueben og skrive noter, links og filer på forekomster         |
| Administrator | alt, inkl. begivenheder, kategorier, personer, indstillinger og brugere      |

En bruger kan kobles til en person og får så knappen "Mine begivenheder". Brugere slettes ikke, men deaktiveres.

Nye brugere får en invitation på mail med et link til at vælge adgangskode (gyldigt i 7 dage). Har man glemt
sin adgangskode, kan man få et link på mail fra login-siden (gyldigt i 60 minutter, højst 3 mails i timen).
Linkene kan kun bruges én gang, og et nyt link gør det forrige ugyldigt. Under "Min konto" (klik på dit navn)
kan man skifte sin adgangskode; man bliver så logget ud alle andre steder.

Sætter man flueben i "Husk mig på denne enhed" på login-siden, forbliver man logget ind på den enhed i 30 dage
efter sidste besøg. Log ud, en ny adgangskode eller en deaktivering af brugeren glemmer enheden igen.

Det gemmes, hvem der satte et flueben, skrev en note og tilføjede links og filer på en forekomst. Det vises i
listen, modalen og Excel-eksporten, fx "Opfyldt 3. oktober af Anne Holm". En bidragyder kan kun slette sine
egne filer på en forekomst.

Scriptet kan også bruges, hvis man har låst sig selv ude. Køres det med en eksisterende mail, bliver
brugeren aktiv administrator med en ny adgangskode. Adgangskoder skal være 12–256 tegn med mindst ét
stort bogstav, ét lille bogstav og ét tal. Efter 5 forkerte forsøg på 15 minutter afvises login for den mail.

## Mail

Mails sendes med `src/Mailer.php`, en lille SMTP-klient uden afhængigheder. Under udvikling sendes alt
til Mailpit, og mails kan ses på http://localhost:8025. Til rigtig afsendelse sættes `SMTP_HOST`,
`SMTP_PORT`, `SMTP_SECURE`, `SMTP_USER`, `SMTP_PASS`, `MAIL_FROM` og `APP_URL` i `.env` (se eksemplet
med Simply.com i `.env.example`). Opsætningen kan afprøves med:

```powershell
docker compose exec web php bin/send-test-mail.php din@adresse.dk
```

## Zoom på kvartal og måned

Knapperne "Hele året · K1 · K2 · K3 · K4" ved årstallet zoomer ind på et kvartal, så det fylder hele hjulet. Når et
kvartal er valgt, vises dets tre måneder som knapper. Kvartalerne følger startmåneden, så med august som start er K1
august–oktober. Pilene går til forrige/næste periode (år, kvartal eller måned), også hen over årsskiftet.
Ved en måned viser hjulet uger og dage med ugedag. Zoomet står i adressen (`?zoom=q2` eller `?zoom=2026-10`), og listen
og eksporten (Excel, PNG, PDF og SVG) følger det.

## Ringe i hjulet

Under Indstillinger vælges, hvordan begivenhederne fordeles i hjulets ringe:

- **Automatisk:** Begivenhederne lægges, hvor der er plads.
- **Én ring pr. kategori:** Hver kategori har sin egen ring. Kategoriens navn står fire gange i et tyndt bånd yderst
  i ringen og kan slås fra. Under Kategorier kan hver kategori få en baggrundsfarve til sin ring.
- **Én ring pr. person:** Hver person har sin egen ring, og en begivenhed med flere personer vises i hver af deres ringe.
  Begivenheder uden personer samles i ringen "Ingen person".

Overlappende begivenheder i samme ring lægges i hver sin bane, så ringen bliver bredere. Kategorier og personer uden
begivenheder i året får ingen ring. Eksporten til PNG, PDF og SVG følger indstillingen.

## Tests

`tests/` indeholder en lille testkører uden afhængigheder. Den tester datologikken (gentagelser,
afhængigheder, forskudte år) og bruger ikke databasen.

```powershell
docker compose exec web php tests/run.php
```

Nye tests skrives i en fil `tests/<Navn>Test.php` med `test('beskrivelse', function () { ... })` og
`assert_same()`/`assert_true()`. GitHub Actions (`.github/workflows/test.yml`) kører syntakstjek og tests
ved hvert push og pull request.

## Funktioner

- **Årshjul** for et valgt år (SVG), med månedsring, ugenumre, "i dag"-markør og filter på person.
  Klik på en begivenhed i hjulet for at redigere den.
- **Søgning** i titel, beskrivelse, kategori og personer, uanset store og små bogstaver. Mens man skriver i
  søgefeltet på forsiden (genvej: `/` eller `Ctrl+K`), filtreres listen, og hjulet dæmper det, der ikke matcher.
  Enter eller "Søg i alle år" viser alle begivenheder, der matcher, med næste forekomst (`search.php`). Søgningen
  kan kombineres med person og kategori og står i adressen (`?q=…`), så den kan deles som link.
- **Opret, ret og slet** begivenheder med titel, kategori, beskrivelse, varighed i dage.
- **Kopiér** en begivenhed med knappen "Kopiér" på redigeringssiden eller i modalen. Formularen åbner som en ny
  begivenhed med det hele udfyldt; filer kopieres kun, hvis man vælger dem, og flueben og noter kopieres aldrig.
- **Skabelon** (administratorer): eksportér alle eller filtrerede begivenheder med kategorier, personer, links og
  afhængigheder som JSON, og importér dem i et andet årshjul (eller brug filen som backup). Kategorier og personer
  matches på navn eller oprettes. Datoerne kan flyttes med hele år, så de starter i et valgt årshjul. Importen sker
  i én transaktion, så en fil med fejl ændrer intet.
- **Kategorier** med navn og farve redigeres under knappen "Kategorier". En begivenhed vælger en
  eksisterende kategori og får dens farve. En kategori kan kun slettes, når ingen begivenheder bruger den.
- **Gentagelser**: ingen, ugentlig, månedlig, årlig (alle med "hver N."), bestemt ugedag i
  måneden (fx 2. tirsdag, sidste fredag i april), **sidste uge i måneden** (fx sidste uge i maj)
  og bestemt ugenummer (fx uge 8). Valgfri slutdato for gentagelsen.
- **Afhængigheder**: en begivenhed kan afhænge af én eller flere andre. Den kan først krydses af,
  når forudsætningerne er krydset af (tjekkes også på serveren). Cirkulære afhængigheder afvises.
- **Flueben** gemmes pr. forekomst, så fx årets budgetudkast kan være opfyldt uden at næste års er det.
- **Personer** oprettes, omdøbes og slettes under knappen "Personer". På en begivenhed vælges en eller
  flere ved at skrive navnet; de vises i feltet som "navn ×," og fjernes med krydset.
- **Flere links og filer** pr. begivenhed. Filer gemmes i `storage/uploads` med tilfældige navne.
- **Note pr. forekomst**: i modalen kan man skrive en note og tilføje links og filer, der kun gælder denne gang
  (fx "Mødet holdes på Teams" eller et referat). Noten vises i listen, i Excel-eksporten og som et lille mærke på
  buen i hjulet. Næste forekomst af samme begivenhed starter uden note.
- **Indstillinger** (tandhjulet ved "Personer"): vælg hvilken måned årshjulet starter med. Starter det
  fx i august, viser hjulet for 2026 perioden 1. august 2026 – 31. juli 2027 (vist som "2026/27").
  Under **Design af topbar** kan baggrundsfarve, tekstfarve og teksten i topbaren ændres, og man kan uploade et
  logo (PNG, JPG, GIF, WebP eller SVG), der vises til venstre for teksten. Logoets højde kan sættes til 16–120
  pixels (standard 32). Titlen i midten af hjulet ændres ikke.
- **Eksport**: Excel (.xlsx, genereres uden biblioteker), PNG, PDF (hjul + liste, via jsPDF der
  ligger lokalt i `public/assets/vendor`) og SVG.
- **Font**: Siden og hjulet bruger Geist (SIL Open Font License, `public/assets/fonts/`), som ligger i projektet
  i stedet for at blive hentet fra et CDN. Indtil den er hentet, vises "Geist Fallback", der er Arial skaleret til
  Geists mål. I SVG-, PNG- og PDF-eksporten er fonten lagt ind i hjulet, så det ser ens ud overalt.
- **Kalenderabonnement** (iCal): "Abonnér i kalender" på forsiden giver en adresse, man kan abonnere på i Outlook,
  Google Kalender, Apple Kalender eller Thunderbird. Den følger forsidens filter på person og kategori. Hver forekomst fra et år
  tilbage til to år frem bliver en heldagsbegivenhed med kategori, personer, status, beskrivelse, note og links.
  Adressen indeholder en hemmelig nøgle pr. bruger. Under Min konto kan man lave en ny, så den gamle holder op med at
  virke, og feedet stopper, hvis brugeren deaktiveres. Kalenderprogrammerne henter selv ændringer, Outlook og Google
  ofte kun nogle gange i døgnet. Kræver migrationen `sql/migrations/2026-11-06-ical-token.sql` på eksisterende databaser.
- **Kladder**: "Vis ikke på årshjul" på en begivenhed gør den til en kladde. Den står i listen (mærket "Kladde"),
  i søgningen og i Excel-eksporten, men ikke i hjulet, SVG/PNG/PDF-hjulet eller kalenderabonnementet. Søg på
  "kladde" for at finde dem alle.
- **Find en dato** (som Doodle): på en begivenhed kan en administrator foreslå datoer med start- og sluttidspunkt,
  vælge hvilke brugere der skal svare og sætte en "Svar inden"-dato. Når begivenheden gemmes, får nye deltagere en
  mail ("Invitation til … – find dato") fra den, der inviterer, med et link til `poll.php` (kræver login). Her svarer
  de ja, hvis nødvendigt eller nej til hvert forslag og kan skrive en kommentar; alle kan se hinandens svar.
  Opretteren får en mail for hvert svar. På begivenheden vises, hvor mange der kan hvert forslag, og "Brug" overfører
  forslaget til begivenhedens dato og tidspunktet til titlen (fx "Bestyrelsesmøde kl. 17.00–19.00"). Når den gemmes
  med et valgt forslag, er der lukket for svar. Forsiden minder inviterede om spørgsmål, de mangler at svare på.
  Kræver migrationen `sql/migrations/2026-12-07-find-en-dato.sql` på eksisterende databaser.

## Opbygning

```
config.php            Konfiguration
docker-compose.yml    Docker-udviklingsmiljø (docker/php/, db/init/, .env.example)
sql/schema.sql        Tabeller
sql/seed.sql          Eksempeldata
sql/migrations/       Skemaændringer til eksisterende databaser
src/Recurrence.php    Udregning af datoer ud fra gentagelsesregler
src/Categories.php    Kategorier (navn + farve)
src/People.php        Personer
src/Settings.php      Indstillinger (startmåned, ringe, topbarens design)
src/Events.php        Databaseadgang, validering, afhængigheder og flueben
src/Template.php      Skabeloner: eksport og import af begivenheder som JSON
src/Wheel.php         Tegner hjulet som SVG
src/Xlsx.php          Minimal .xlsx-skriver
src/Ical.php          Kalenderabonnement: nøgler og iCal-filen (ical.php)
src/Poll.php          Find en dato: forslag, invitationer, svar og mails
public/               Webrod: index.php (hjul + liste), search.php (søgning i alle år), event.php (formular), categories.php, people.php, settings.php,
                      action.php (flueben og noter pr. forekomst),
                      poll.php (svar på Find en dato), import.php + export_json.php (skabelon), download.php (filer), logo.php (topbarens logo), ical.php (kalenderabonnement), export_xlsx.php, wheel_svg.php, assets/
storage/uploads/      Uploadede filer
```

## Datamodel i korte træk

En række i `events` er en *serie*. Datoerne i et år udregnes ud fra reglen og gemmes ikke.
Kun afkrydsninger (`event_completions`) og noter, links og filer pr. forekomst (`occurrence_notes`,
`occurrence_links`, `occurrence_files`) gemmes, alle med begivenhed + dato som nøgle. En forudsætning for en
forekomst er den seneste forekomst af den anden begivenhed på eller før datoen (op til et år tilbage).

"Sidste uge i måneden" er defineret som ugen, der starter med månedens sidste mandag.
Sæt varighed til 5 for mandag–fredag eller 7 for hele ugen.

## Kendte begrænsninger (POC)

- Korte begivenheder vises uden tekst i hjulet (titel ses ved mouse-over og i listen).
- Enkelte forekomster kan ikke flyttes eller aflyses for sig; man retter hele serien.
