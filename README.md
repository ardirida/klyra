# Klyra

[Versione italiana](README.it.md)

Klyra is a personal web application for forecasting wealth. It collects accounts, recurring income and expenses, goals and loans, and estimates where your wealth can get to in the next ten years.

It is live at [k-lyra.it](https://k-lyra.it). Public sign-up is closed.

In the application code names are in English; comments and the interface are in Italian. Every PHP file starts by saying what it is for, and every function has a sentence above it that explains it.

## What it looks like

The data in the images is made up.

![The dashboard: wealth, indicators, ten-year projection and accounts](screenshots/dashboard.png)

![Today's numbers compared with the scenario "If I change job", in the dark theme](screenshots/scenarios.png)

![The dashboard, income and expenses, and the "How to save" page on a phone](screenshots/phone.png)

## What it does

- **Dashboard.** How much is in the accounts, how much is left each month, how many months it would last, how far along the emergency fund is.
- **Projection.** A thousand simulated stories of the next ten years, with a band that shows how uncertain the estimate is.
- **Scenarios.** Questions such as "what if I change job?": you move the starting numbers and compare the results item by item.
- **Recurring income and expenses.** With due dates, labels, a history of the amounts and a notice when a price rise is out of the ordinary.
- **Goals and loans.** How much is missing and how long it will take; instalment and repayment plan.
- **How to save.** How much to move to a separate account each week, and advice grouped by area.
- **Shared spaces.** Owners and read-only guests. Operations that cannot be undone need the consent of a second owner.
- **Data stays with the person who wrote it.** Movements in CSV, both in and out; full export as a ZIP; thirty-day trash; account closure with thirty days to change your mind.
- **Read-only API.** Every key has a scope and an expiry date.
- **Account security.** Second factor, passkeys, list of open sessions, activity log, and a link to take the account back within 72 hours of a change made by someone else.
- **Appearance.** Light and dark theme, high contrast, amounts that can be hidden, print style sheet. On a phone it installs like an app.

Every estimate says that it is an estimate, how many months of data it is based on and which assumptions it makes. If a number cannot be calculated, the page explains why.

## Technologies

No third-party library runs on the server or in the browser. Only the typefaces, the icons and the base rules of the style sheet come from third parties, and they are declared in [LICENZE.md](LICENZE.md).

### Languages and structure

| Technology | What it does in Klyra | Why it was chosen |
| --- | --- | --- |
| PHP 8.5, minimum 8.4, with strict types | Pages, calculations, commands | The application must also be able to run on shared hosting. Version 8.5 is the same in development and in service, so nothing changes between the two |
| No framework, no Composer packages | Routing, sessions, cache, mail and page templates are in `app-target/src` | A package would run with the same rights as an application that holds financial data |
| A single entry point and a route table | Every request meets the same checks, in the same order | A check repeated on every page is forgotten sooner or later |
| Explicit class map | Says which files contain code that can run | Only what the map names can run, and nothing is searched for on disk |
| HTML composed on the server | Every page arrives complete | A calculation rule lives in one place only, and the page can be read without JavaScript too |
| JavaScript without libraries, with ES modules | Form drafts, command search, passkeys, session notices | A third-party script could read the data shown on the page. Modules are downloaded only where they are needed |
| SVG drawn by the server | Charts and the QR code of the second factor | The most common chart library alone would exceed the maximum weight the application allows itself for JavaScript |

### Data

| Technology | What it does in Klyra | Why it was chosen |
| --- | --- | --- |
| MySQL 8.4, InnoDB tables in utf8mb4 | All the data | It is the long-term support version. Its views with their own rights keep different people's data apart |
| PDO with prepared statements, no ORM | Reads and writes, one repository for each kind of data | Every statement can be read in the code exactly as it runs, and a value never enters the text of the query |
| 96 numbered SQL migrations, with a checksum | They change the database schema | They can be run again without damage, and a migration edited after being applied is noticed |
| Transactions with savepoints, repeated after a deadlock | Writes that succeed or fail as a whole | A passing deadlock does not reach the person who is saving |
| Revision on every row | Two people edit the same thing | No change is lost in silence: the second person sees the comparison and chooses |
| Operation identifier | Double click, repeated submission | A second submission gets the outcome of the first instead of creating another row |
| Optional read replica | Reads can go to a second database | Adding it will be a line of configuration, not a rewrite |

### Cache, compression and network

| Technology | What it does in Klyra | Why it was chosen |
| --- | --- | --- |
| Three-level cache: request memory, Valkey, files | Keeps expensive results, such as the projection | If a level is missing the next one is used, and in the end the result is calculated again: the cache is never required |
| Valkey, with the PHP `redis` extension | Shared cache and request counting | It speaks the same protocol as Redis and has a BSD licence |
| OPcache | Keeps the compiled code in memory | In service it does not check the files on every request: it is reloaded at every release |
| `Cache-Control: no-store, private` | Forbids keeping pages with personal data | It is the default: a page is kept only if the code says that it holds nobody's data |
| `ETag` and the 304 response | Pages that are the same for everyone, such as the privacy notice and the help page | If they have not changed they are not downloaded again |
| Fingerprint in file names, `immutable` for one year | Style sheets, scripts, typefaces and images | A file is downloaded only once, and when it changes it has a new name |
| gzip | Static files are already compressed on disk; pages are compressed on the fly, at level 5 | A file compressed once is not compressed again on every request |
| Minification with Lightning CSS and Rolldown | Removes spaces and comments from style sheets and scripts when a version is put together | Fewer bytes to download. It happens on the development machine: nothing is compiled on the server |
| nginx | Static files, encryption, first rate limits | It costs less memory than Apache for each connection |
| PHP-FPM on a Unix socket | Runs PHP with a dedicated user | The user that runs the code cannot change it |
| HTTP/2 and HTTP/3 | Transport | Several requests on one connection; HTTP/3 copes with a phone changing network |
| TLS 1.3 and 1.2, with HSTS | Traffic encryption | HSTS tells the browser to always use the encrypted connection. The fast resumption of TLS 1.3 is allowed only for reads, because a copy of those bytes could repeat a write |
| Mail queue in a table, with the text encrypted | Confirmations, invitations and notices | A slow mail service does not slow the page down, and a message that is not delivered is tried again |
| Scheduled tasks, from a command or a protected request | Mail, clean-up, calculation of the projections | They work even where there is no system scheduler |
| Circuit breaker and load shedding | Database and mail that do not answer, saturated server | A dependency that has stopped must not stop the pages that do not use it |
| JSON log, with personal data masked | Says what happened, one line per event | Every line carries a code that also appears on the error page |

### Pages and appearance

| Technology | What it does in Klyra | Why it was chosen |
| --- | --- | --- |
| Tailwind CSS 4.3 | The two style sheets, compiled before the release | The interface design uses its classes, and only the rules in use end up in the sheet |
| Lucide 0.575 | Icons written inside the page | Only the symbols in use are included, without downloading an icon font |
| Instrument Sans and Instrument Serif, WOFF2 | Text and titles; the italic only for the highlighted word | One family for text and titles: size and weight make the hierarchy |
| Geist Mono, WOFF2 | Numbers | All digits have the same width: an amount that changes does not move the others |
| Inline critical CSS | The rules for the first screen are inside the page | The first paint does not wait for any file |
| Speculation rules | The browser prepares the page when the pointer is over a menu item | The page is ready at the click, without scripts. Only for pages that just read |
| Service worker and manifest | The application can be installed, and a notice appears when there is no network | It keeps only the look, never a page: on a shared device it would show someone else's data |
| WebP images, with PNG as a fallback | Screenshots on the public page | The browser picks the format it knows |

### Security

| Technology | What it does in Klyra | Why it was chosen |
| --- | --- | --- |
| Argon2id, with an added secret (pepper) | Passwords | Every attempt costs 64 MiB of memory. The pepper is outside the database: with a copy of the database alone, not even one password can be tried |
| Local list of common passwords | Refuses the ones that are guessed at once | The check is done locally, without sending the password to anyone. Published lists hold almost only short words, which the minimum length already refuses |
| TOTP and recovery codes | Second factor | It works with any authenticator app |
| Passkeys (WebAuthn), with an internal CBOR reader | Sign-in without a password | The private key stays on the device: there is no extra secret to protect on the server |
| libsodium: XSalsa20-Poly1305 and XChaCha20-Poly1305, with keys derived by HKDF | Notes, second factor secrets, queued mail, configuration | A changed byte makes the value be refused. The key can be replaced without losing data already encrypted |
| Server-side sessions, `__Host-` cookie with `SameSite=Strict` | Who is signed in | A session can be closed at once: a signed token such as a JWT is valid until it expires |
| CSRF token, `Origin` and `Sec-Fetch-Site` | Every submission that changes something | Another site cannot start an operation in place of the person who is signed in |
| Content Security Policy with a nonce, and Trusted Types | What can run in the page | An injected script does not start, and no resource comes from other domains |
| COOP, COEP, CORP, `Permissions-Policy`, `Referrer-Policy`, `Clear-Site-Data` | They isolate the page from other sites; at sign-out the browser empties its stores | They remove permissions that the application does not use |
| HMAC-SHA256 | API keys, links, forms | The table holds only the fingerprint: reading the database does not give the key |
| Rate limits and SHA-256 proof of work | Sign-in and public forms | Whoever gets it wrong waits longer and longer, without a captcha and without an external service |
| Decoy field and signed time marker | Public forms | They stop the simplest programs without asking people for anything |
| List of allowed hosts | Every request | A false address is refused, and no link is built from what the browser sends |

### Tests and tools

| Technology | What it does in Klyra | Why it was chosen |
| --- | --- | --- |
| Test suite in PHP | About 5,600 checks without network and without a database | No package to install: PHP is enough |
| Tests on a real MySQL | Separation between spaces, permissions, members | Views and rights live in the database: a fake database does not test them |
| Mutation tests | They break the code on purpose and see whether a test notices | They show where a mistake would go unnoticed |
| WCAG 2.1 and APCA contrast | Measures the colours of both themes | WCAG gives the thresholds to meet; APCA shows where the two measures disagree |
| OpenAPI 3.1 | Describes the public API | It is built from the route table and the schemas that the code really uses |
| PHPStan at the highest level, PHPMD, Rector | Static analysis, complexity, changes of form | PHPStan comes as a single file, so it needs no package manager |
| gitleaks and git hooks | They look for secrets before a commit and before a release | A secret is stopped before it enters the history |
| CycloneDX | List of third-party materials, in a standard format | It says what is running, with version and fingerprint |
| Node.js and Bun | They run Tailwind and Rolldown on the development machine | The versions are fixed in a lock file |
| Docker | The test database on the development machine | It starts empty and is thrown away after use |

## How the code is organised

```
app-target/            the application
  public/              the only served folder: entry point, scripts, style sheets
  src/Domain/          the calculations: pure functions, no database
  src/Core/            configuration, routes, errors, cache, mail, scheduled tasks
  src/Security/        passwords, sessions, second factor, passkeys, limits
  src/View/            pages, charts, texts, source style sheets
  src/Data/            the repositories, that is the code that talks to the database
  src/Http/            one controller for each area, and the API
  migrations/          the schema, in numbered SQL files
  bin/                 commands: migrations, scheduled tasks, configuration
landing/               the public page
brand/                 logo, typefaces and images: the single source for both surfaces
tools/                 the tests and the checks
```

The modules in `src` have an order: each one can use only those that come before it in the list. So a calculation knows nothing about the database, and it can be tested on its own.

A request enters through `app-target/public/index.php`, which checks host, size, session, token, permission, rate and fields, and only then calls the controller.

**What is not here.** This copy does not contain the server configuration, the release scripts, the internal documents and the tools that only compile: the style sheets are here already compiled, together with their sources. Some comments or documents may name a file that was left out.

## Three technical choices

### Two barriers between different people's data

**Problem.** All the spaces are in the same database. One query without the right filter is enough to show someone another person's accounts, and an oversight like that gives no error.

**Solution.** There are two barriers, and neither trusts the other. In the code, the base class of the repositories refuses to run a query that does not contain the ownership condition. In the database, the data is read through views that show only the rows of the space declared by the connection: if nobody declares one, no row comes back. In service the application's user has no rights on the tables under the views. The tests create two owners and try to cross them.

**Trade-off.** Views and rights are written for MySQL: changing database would mean rewriting them. And every new table needs its own view.

See [Repository.php](app-target/src/Data/Repository.php), [026-ownership-barrier.sql](app-target/migrations/026-ownership-barrier.sql) and [isolamento.php](tools/isolamento.php).

### An estimate that does not change by itself

**Problem.** The projection simulates a thousand ten-year stories, with returns and expenses drawn at random. It is the longest calculation in the product. And with a new draw every time, the same person would see different numbers without having changed anything.

**Solution.** The seed of the generator comes from the numbers that enter the calculation: same data, same band, digit for digit. The calculation runs outside the request, in a scheduled task, and the result goes into the cache. The cache key contains the time of the last change to the data, so an old result is never read and there is nothing to empty.

**Trade-off.** After a change the chart may say for a few minutes that it is being calculated. And the model simplifies: months are independent of each other and the swing of the return is an assumption, which the page declares next to the result.

See [MonteCarlo.php](app-target/src/Domain/MonteCarlo.php), [Chain.php](app-target/src/Core/Cache/Chain.php) and [Freshness.php](app-target/src/Data/Freshness.php).

### Amounts are whole cents

**Problem.** Floating point numbers do not represent 0.10 exactly. Adding up many rows can lose a cent, and two screens that show different totals take away trust in everything else.

**Solution.** Every amount is a whole number of cents, from the database to the page. It becomes euros only when it is printed. Percentages follow the same rule, in hundredths of a point. An ambiguous amount such as "1,500" is refused instead of guessed.

**Trade-off.** Every division has to declare how it rounds. The formulas with compound interest use floating point inside and round at the end: their result is already an estimate.

See [Money.php](app-target/src/Domain/Money.php) and [Projection.php](app-target/src/Domain/Projection.php).

## How to run it locally

You need:

- git;
- PHP 8.4 or later on the command line, with the `pdo_mysql`, `mbstring`, `sodium` and `openssl` extensions;
- Docker, for a throwaway database. Otherwise an installed MySQL 8.4 is fine, with an empty database and a user that has all rights on it.

Run the commands one after the other, from the same folder. The passwords below are only for the local trial.

**1. Get the code**, and copy logo, typefaces and icons into the served folders.

```bash
git clone https://github.com/ardirida/klyra.git
cd klyra
php tools/marchio.php --genera
```

**2. Create the database.** The option at the end lets the migrations create a function.

```bash
docker run --rm -d --name klyra-mysql -p 127.0.0.1:3306:3306 \
  -e MYSQL_ROOT_PASSWORD=klyra-root -e MYSQL_DATABASE=klyra \
  -e MYSQL_USER=klyra_app -e MYSQL_PASSWORD=klyra-app \
  mysql:8.4 --log-bin-trust-function-creators=ON
```

**3. Write the configuration.** The secrets are drawn here, and the file stays out of git.

```bash
php <<'EOF'
<?php
require 'app-target/src/Core/ClassMap.php';
Wf\Core\ClassMap::register('app-target/src');

use Wf\Security\Setup;

$values = Setup::values([
    'db_host' => '127.0.0.1', 'db_port' => '3306', 'db_name' => 'klyra',
    'db_user' => 'klyra_app', 'db_password' => 'klyra-app',
    'base_url' => 'http://localhost:8080', 'allowed_hosts' => 'localhost',
    'email_sender' => 'no-reply@example.org', 'owner_email' => 'demo@example.org',
], Setup::secrets());

// No mail is sent from a local copy.
$values['app.mail_enabled'] = false;

echo Setup::write('app-target/config', 'config.php', Setup::render($values)) ? "Configuration written.\n" : "It did not work.\n";
EOF
```

**4. Create the tables.** It takes less than a minute. The first time MySQL is not ready at once: if the connection fails, run the command again.

```bash
echo klyra-root | php app-target/bin/migrate.php --admin=root --allow-destructive=1
```

**5. Create an account**, with the address already confirmed and no second factor.

```bash
printf '%s' 'una frase lunga di prova' | php app-target/bin/waive.php demo@example.org Demo
```

**6. Start.**

```bash
php -S localhost:8080 -t app-target/public tools/server-locale.php
```

Open [http://localhost:8080](http://localhost:8080) and sign in with `demo@example.org` and the phrase from step 5. The guided start, at `/avvio`, asks for your income, one account and one expense: these three are enough to fill the dashboard.

The projection is calculated by a scheduled task. To see it at once, open the dashboard, run this command from another terminal, in the same folder, and reload the page:

```bash
php app-target/bin/schedule.php
```

To finish: Ctrl+C, then `docker stop klyra-mysql`, which also throws the data away.

## How to run the tests

Without a database and without network, in less than a minute:

```bash
php tools/test.php
```

Some tests look at parts that this copy does not contain. They are skipped, and the summary says how many and why.

With the database from step 2 and the tables from step 4:

```bash
WF_DB_HOST=127.0.0.1 WF_DB_PORT=3306 WF_DB_NAME=klyra WF_DB_USER=root WF_DB_PASS='klyra-root' php tools/isolamento.php
```

With the application running, from another terminal:

```bash
php tools/membri.php http://localhost:8080
php tools/matrice-permessi.php http://localhost:8080
```

The first one tests the invitations and roles of a space. The second one tests every route and every permission for every role, and compares the outcome with the declared one.

Other checks, with nothing running:

| Command | What it checks |
| --- | --- |
| `php tools/mutazioni.php` | Breaks the code on purpose and sees whether the tests notice. It takes about two minutes and lists the changes that went unnoticed |
| `php tools/statico.php` | Six kinds of code that are dangerous or expensive |
| `php tools/contrasto.php` | How readable the colours are in both themes |
| `php tools/compatibilita.php` | That the code does not ask for more than PHP 8.4 |
| `php tools/licenze.php` | That every third-party material is declared |
| `php tools/segreti.php` | That there is no secret in the versioned files |

## The project

The idea, the goals, the constraints and the decisions behind Klyra are Rida Ardi's.

The full history stays private, because it contains the management of the server. This repository gathers the code in a single commit, for anyone who wants to read it.

## Licence

Copyright © 2026 Rida Ardi. All rights reserved.

The code is visible so that it can be evaluated. No permission is given to use, copy, change or distribute it without written consent.

Third-party materials keep their own licences, listed in [LICENZE.md](LICENZE.md). To report a security problem: [SECURITY.md](SECURITY.md).
