# All's Well for Laravel and PHP

[All's Well](https://alls-well.io) monitors uptime, SSL certificates, cron jobs and servers, and alerts you when something goes wrong.

This package connects a Laravel app, or any other PHP app, to All's Well as a **site**. Every hour the app reports its PHP, framework and database versions, every Composer package it runs, and the results of its checks: in Laravel, its configuration, queues and scheduler; in any app, the checks you add. All's Well alerts you when the app stops reporting, and on the Pro and Business plans it checks the packages for known vulnerabilities. See [pricing](https://alls-well.io/pricing) for what each plan includes.

- [Requirements](#requirements)
- [Laravel quick start](#laravel-quick-start)
- [Many apps with one team key](#many-apps-with-one-team-key)
- [Other PHP apps](#other-php-apps)
- [What it sends, and what it never sends](#what-it-sends-and-what-it-never-sends)
- [Checks](#checks)
- [Commands](#commands)
- [Configuration reference](#configuration-reference)
- [It stays out of the way](#it-stays-out-of-the-way)
- [Copied and moved apps](#copied-and-moved-apps)
- [Troubleshooting](#troubleshooting)
- [Updating and removing](#updating-and-removing)
- [Support](#support)

## Requirements

- PHP 7.3 or later, with `ext-curl` and `ext-json`
- Composer 2.1 or later
- For the Laravel integration, Laravel 8 to 13. Any other PHP app reports through the command line.

## Laravel quick start

1. In All's Well, go to Sites → Add site, choose Laravel, and copy the site's token.
2. Install the package:

   ```sh
   composer require agilepixel/alls-well-php
   ```

3. Add the token to `.env`, with the site's public address unless `APP_URL` already is it:

   ```dotenv
   ALLS_WELL_TOKEN=your-site-token
   ALLS_WELL_SITE_URL=https://shop.example.com
   ```

   The address must be the one the site has in All's Well: a report from any other address is refused (see [Copied and moved apps](#copied-and-moved-apps)). The package won't report from a local or private address, so set `ALLS_WELL_SITE_URL` whenever `APP_URL` isn't the address people visit. Many apps keep `APP_URL=http://localhost` in production because their pages work regardless, but Laravel builds the links in queued mail and notifications from `APP_URL`, so the `laravel.https` check warns until it's the public https address.

   If the app's configuration is cached, as it usually is in production, run `php artisan config:cache` again after editing `.env`.

4. Run the installer where the app is deployed. Local and testing environments never report, so it won't connect there. It publishes `config/alls_well.php`, creates the package's `alls_well_state` table, connects and sends the first report:

   ```sh
   php artisan alls-well:install
   ```

   An app without a database, or one the scheduler can't reach, sets `ALLS_WELL_STORE=cache` first: see [Apps without a database](#apps-without-a-database).

5. Reports go out every hour from Laravel's scheduler, so the scheduler must run. If it doesn't yet, add Laravel's cron line on the server:

   ```cron
   * * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
   ```

6. Check how it's set up. This sends nothing:

   ```sh
   php artisan alls-well:status
   ```

## Many apps with one team key

To connect a fleet without adding each app by hand, use your team's enrolment key instead of a site token. Issue one in All's Well under Sites → Connect many sites.

```dotenv
ALLS_WELL_KEY=amk_your-team-key
ALLS_WELL_SITE_URL=https://shop.example.com
```

```sh
php artisan alls-well:install
```

Each app enrols as a site of its own, under its own address. It keeps the site token it gets in its database, in the `alls_well_state` table that `alls-well:install` creates (`php artisan migrate` creates it too). With the key, the token has to be kept somewhere: without the table (or the cache store below) the app doesn't enrol, and `alls-well:status` says why. Enrolling stops at your plan's site limit, and the refusal names the plan.

### Apps without a database

By default (`ALLS_WELL_STORE=auto`) the connection lives in the `alls_well_state` table. Only an app with a site token falls back to the cache, and only while the database answers but the table doesn't exist yet. A database that can't be reached at all stops reporting, and `alls-well:status` says to set the store. That includes Laravel 11 and later on their default SQLite connection when the database file doesn't exist.

So an app with no database, or one the scheduler can't reach, sets `ALLS_WELL_STORE=cache`, with a site token or the key. `alls-well:install` then leaves the database alone, and the connection lives in the app's cache. The cache must outlive each run, so the `array` and `null` drivers won't do. Clearing the cache (`php artisan cache:clear`) then loses some of it:

- **With a site token,** it forgets when the app last reported, any back-off after failures, and any pause, including a disconnect made with `alls-well:disconnect`. Reporting carries on with the token, and the next scheduled run reports at once.
- **With the key,** it also loses the site token the key enrolled. The app then enrols again, and All's Well refuses (`409 site_exists`) while the site is still reporting. So the site goes Down first; then All's Well gives the app a new token for the same site and tells your team. Keep the key on the database where you can.

### Apps on several servers

The report is scheduled with Laravel's `onOneServer()`, so only one server sends it each hour. That only holds with a cache that supports locks and that every server shares, such as Redis, Memcached, DynamoDB or the database. Run `php artisan alls-well:connect` once by hand on one server, so the servers don't each try to enrol on their first scheduled run.

## Other PHP apps

Symfony, Slim, CodeIgniter and hand-rolled apps report through the package's command, run hourly from cron.

1. Install the package:

   ```sh
   composer require agilepixel/alls-well-php
   ```

2. Add the settings to the `.env` file in the project root, the directory with `composer.json`:

   ```dotenv
   ALLS_WELL_TOKEN=your-site-token
   ALLS_WELL_SITE_URL=https://shop.example.com
   ALLS_WELL_STATE_PATH=alls-well-state.json
   ```

   The package reads `.env`, then `.env.local`, in the project root itself, so cron sees the settings without your app's bootstrap. It reads only the `ALLS_WELL_*` settings and `APP_ENV`, and variables set in the environment win over both files. `ALLS_WELL_SITE_URL` is required: the command doesn't read `APP_URL`.

   `ALLS_WELL_STATE_PATH` names the file where the package remembers failures (and backs off), pauses and a disconnect. A relative path is read from the project root. It's recommended with a site token, and required with the key, because that file keeps the site token the key enrolled. The package replaces the file through a temporary one beside it, so its directory must be writable by the user cron runs as, and the file is readable by that user only. Keep `.env` and the state file outside the web root: in an app whose project root is its web root, give an absolute path elsewhere.

3. Check that it connects, as the user cron runs as. This sends a first report and says how it went:

   ```sh
   cd /path/to/app && vendor/bin/alls-well connect
   ```

4. Report every hour from cron, at any minute you like:

   ```cron
   17 * * * * cd /path/to/app && vendor/bin/alls-well report
   ```

   Cron emails whatever a job prints, so `report` prints nothing unless something needs fixing. Add `-v` to see every outcome. Run in a terminal, it always says how it went.

The command exits with `0` when it worked (or no report was due), `1` when it didn't, and `2` when it was used wrongly. Inside a Laravel app it stops and points to the artisan commands, so an app never has two connections.

### The config file

For settings `.env` can't hold, add `alls-well.php` to the project root (or name another file with `--config=PATH`). It returns an array, and the `ALLS_WELL_*` variables above win over its values. `APP_ENV` doesn't: to override the file's `environment`, set `ALLS_WELL_ENVIRONMENT`.

```php
<?php

use AgilePixel\AllsWell\Checks\CheckResult;

return [
    'site_name' => 'Shop',
    'pdo' => function () {
        $db = require __DIR__.'/config/database.php';

        return new PDO($db['dsn'], $db['user'], $db['password']);
    },
    'checks' => [
        'app.uploads_writable' => function () {
            return is_writable(__DIR__.'/uploads')
                ? CheckResult::pass('Uploads folder is writable', 'high')
                : CheckResult::fail('Uploads folder is writable', 'high');
        },
    ],
    'administrators' => function () {
        return [
            ['id' => 1, 'login' => 'jane@example.com', 'registered_at' => '2024-01-31'],
        ];
    },
];
```

It takes these keys: `token`, `key`, `origin`, `site_url`, `site_name`, `environment`, `enabled` (`true` or `false`), `timeout` (seconds, 1 to 60), `pdo` (a `PDO`, or a function returning one, for the database type and version), `checks`, `administrators`, and `logger` (a function given a one-line message when something goes wrong).

The command reads nothing else from `.env`, and doesn't load your app, so read your own settings in this file the way your app does. A `pdo` function that fails only leaves the database version out of the report.

### The PHP API

An app with its own bootstrap can build the reporter itself and call it from its own scheduler. `AllsWell::reporter()` takes the config file's settings, and reads nothing from the environment:

```php
use AgilePixel\AllsWell\AllsWell;
use AgilePixel\AllsWell\State\FileStateStore;

$reporter = AllsWell::reporter([
    'token' => $siteToken,
    'site_url' => 'https://shop.example.com',
    'state' => new FileStateStore('/var/lib/shop/alls-well-state.json'),
    'pdo' => $pdo,
]);

$result = $reporter->report();

if ($result->needsAttention()) {
    error_log($result->message());
}
```

It takes the config file's keys, plus `state`: a `StateStore`, such as `FileStateStore`, where the reporter remembers its connection between calls. Without `state` nothing is remembered: `report()` sends every time, the key can't enrol, and `disconnect()` refuses.

`report()` sends a report once one is due. The reporter also has `connect()`, `disconnect()` and `status()`. Each returns a `Result` with `isSuccess()`, `needsAttention()` and `message()`, except `status()`, which returns an array. None of them throws. A scheduled `report()` sends from `status()['next_report_at']` on, and sends nothing while that is null.

### Building on the package

A CMS plugin, or any host with screens of its own, can pass these settings as well:

| Setting | What it is |
|---|---|
| `platform` | `php`, `laravel` or `craft`. Other values are `php`. |
| `addon_version` | The host's own version, reported instead of the package's. |
| `platform_version` | The platform's version, reported instead of the one Composer gives. |
| `php_version` | The PHP version to report, for a host whose command line runs another than its web server. |
| `multisite` | `true` or `false`, where the platform has such a thing. |
| `components` | A function returning components in the report's shape (`type`, `slug`, `name`, `version`, `latest_version`, `active`, `auto_update` and `package`, an `ecosystem` and a `name`). They replace Composer's entry for the same package. |
| `host_checks` | The host's own checks. Unlike the owner's `checks`, their keys may start with `addon.`, and the owner's can't replace them. |
| `stored_connection` | `true` to report with a connection the state store keeps, when neither `ALLS_WELL_TOKEN` nor `ALLS_WELL_KEY` is set. |
| `bind_environment` | The environment's name, or null when none is set on purpose (not one guessed from the host name). A stored connection made in an environment with another name, or where only one of the two has a name, is treated as a copy. |
| `wording` | `Wording::custom()`, with the host's own command names and advice. |

With `stored_connection`, a person connects the site from the host's own screen. `connectProblem()` says why they can't, if so, and sends nothing.

- **With a button.** Where `AuthorizationRequest::canReturnTo()` allows the screen's address, keep `$reporter->authorizationRequest($returnUrl)` in the person's session (`toArray()`), and send their browser to its `url()`. When the browser comes back, restore the request with `AuthorizationRequest::fromArray()` and drop it from the session. An `error` of `access_denied` means they cancelled. Otherwise call `connectWithCode($request, $state, $code)` with what the address carries.
- **With what they type.** `connectWithCredential($credential)` takes a site token, or a team key, which is used once and never kept.

Both return a `Result`: `isSuccess()` means the site is connected, and an outcome of `Result::CONNECTED` that its first report will be tried again. A connection that works is replaced only once All's Well has taken another.

A copy of the stored connection, at another address or in another environment, sends and saves nothing of its own accord: `status()` says `paused: moved` or `paused: environment`, and `connected` is `false`. With `ALLS_WELL_KEY` set, a copy at another address enrols as a site of its own instead.

The host keeps the state, so:

- **Encrypt it.** It holds the site token. When the token can't be decrypted, the store's `isUnreadable()` is `true` and `problem()` asks for the site to be connected again, which replaces it. With `ALLS_WELL_TOKEN` set, return the state as empty instead: the token comes from there.
- **Let one process at a time use the reporter,** by taking a lock around it.
- **`ALLS_WELL_TOKEN` and `ALLS_WELL_KEY` come first.** A report made with `ALLS_WELL_TOKEN` replaces a stored connection.

## What it sends, and what it never sends

A report carries:

- the site's address, name and environment name;
- the versions of PHP, the framework and the database server;
- the name and version of every Composer package installed for production;
- each check's result: pass, warn, fail or info, its severity, a label, a short value, such as a count or the mail transport's name, and the detail your own checks add. A check that throws is sent as failed, naming only the exception's class;
- administrators' IDs, logins and registration dates, only when you opt in, never an email address. A login that is an email address is masked (`jane@example.com` is sent as `j***@example.com`); any other login is sent as it is. An ID that is an email address is sent as a hash of it, which stays the same from one report to the next; any other ID is sent as it is.

It never sends other `.env` values, passwords or keys, request data, file paths, or anything about your users beyond the administrators you opt in to report. When something fails, the package logs the exception's class, never its message, since that can carry paths or values.

## Checks

### Built-in checks

| Key | What it checks |
|---|---|
| `laravel.debug` | Debug mode is off. It fails in production. |
| `laravel.environment` | The environment's name. |
| `laravel.app_key` | `APP_KEY` is set. |
| `laravel.https` | `APP_URL` uses https. Laravel builds links outside a request, such as those in queued mail, from `APP_URL`, so this looks at it even when `ALLS_WELL_SITE_URL` is set. |
| `laravel.secure_cookies` | Session cookies are marked secure, on a site whose address (`ALLS_WELL_SITE_URL`, else `APP_URL`) is https. |
| `laravel.mail` | The default mailer sends mail, rather than logging it. |
| `laravel.config_cached` | The configuration is cached. |
| `laravel.routes_cached` | The routes are cached. |
| `laravel.events_cached` | The events are cached. |
| `laravel.failed_jobs` | How many queued jobs have failed. |
| `laravel.queue_size` | How many jobs wait on the default queue, against `queue_size_threshold`. |
| `laravel.horizon` | Horizon is running, when Horizon is installed. |
| `laravel.schedule_failures` | How many scheduled tasks failed in the last 24 hours. |
| `laravel.migrations` | Migrations are up to date. |
| `php.dev_packages` | No Composer dev packages are installed. This one runs in every app, Laravel or not. |

The debug, mail, https, secure-cookie and cache checks, and `php.dev_packages`, only warn or fail in production (an environment named `production`, `prod` or `live`); elsewhere they report for information. The others apply everywhere.

The migrations check counts the package's own migration as pending until `php artisan migrate` (or `alls-well:install`, unless `ALLS_WELL_STORE=cache`) has run.

### Your own checks

A check returns a `CheckResult`: `pass`, `warn`, `fail` or `info`, with a label, a severity (`critical`, `high`, `medium`, `low` or `info`) and an optional value. Its key starts with a lowercase letter or digit, then uses lowercase letters, digits, dots, dashes and underscores, up to 191 characters, such as `app.stripe`. It can't start with `server.` or `addon.`. A check with an invalid key is skipped, and the report says so (`addon.invalid_checks`). A check that throws is reported as failed, and never stops the report.

A check already reported that moves into `fail` at `critical` or `high` severity alerts your team; a check seen for the first time is recorded without alerting. It alerts again only once it has been out of `fail` for 24 hours. Other results show on the site page without alerting.

In Laravel, list check classes in `config/alls_well.php`. Each implements `AgilePixel\AllsWell\Checks\Check`, or is invokable, and comes from the container. `null` turns a `laravel.*` check off:

```php
'checks' => [
    'app.stripe' => App\Checks\StripeCheck::class,
    'laravel.horizon' => null,
],
```

```php
namespace App\Checks;

use AgilePixel\AllsWell\Checks\Check;
use AgilePixel\AllsWell\Checks\CheckResult;

class StripeCheck implements Check
{
    public function run()
    {
        return config('services.stripe.secret')
            ? CheckResult::pass('Stripe is configured', 'high')
            : CheckResult::fail('Stripe is configured', 'high');
    }
}
```

Closures in the config file are ignored, and `php artisan config:cache` couldn't store them anyway. Register them from a service provider's `boot()` instead:

```php
use AgilePixel\AllsWell\Checks\CheckResult;
use AgilePixel\AllsWell\Laravel\AllsWell;

AllsWell::check('app.backups', function () {
    return CheckResult::pass('Backups ran today', 'high');
});
```

Other PHP apps return their checks from `alls-well.php`, as functions or `Check` objects.

### spatie/laravel-health

When [spatie/laravel-health](https://github.com/spatie/laravel-health) is installed with a result store, its latest stored results are reported as checks, keyed `health.` plus the check's name in lower case, with anything other than letters, digits, dots, dashes and underscores replaced by `-` (`UsedDiskSpace` becomes `health.useddiskspace`): ok passes, warning warns, failed and crashed fail, and anything else is information. The package doesn't run those checks again, so schedule them as that package describes.

### Administrators

Reporting administrators is off until you opt in. All's Well then lists them on the site page, and can tell you when a new one appears. In Laravel, register a resolver from a service provider's `boot()`:

```php
use AgilePixel\AllsWell\Laravel\AllsWell;
use App\Models\User;

AllsWell::administrators(function () {
    return User::where('is_admin', true)->get()->map(function ($user) {
        return ['id' => $user->id, 'login' => $user->email, 'registered_at' => $user->created_at];
    })->all();
});
```

Or name an invokable class as `administrators` in `config/alls_well.php`. Other PHP apps return an `administrators` function from `alls-well.php`. Logins that are email addresses are masked before they leave the app; other logins, such as usernames, are sent as they are. If your IDs are email addresses, each is sent as a hash instead, so a report never carries an email address.

## Commands

### Laravel

| Command | What it does |
|---|---|
| `php artisan alls-well:install` | Publishes the config file, creates the `alls_well_state` table (asking first), connects and sends the first report. |
| `php artisan alls-well:connect` | Connects now, even while backing off after failures, and sends a report. It ends a disconnect; with the key, it also enrols a deleted site again, as a new site. |
| `php artisan alls-well:report` | Sends the report when one is due; `--manual` sends it whether or not one is due, unless the package is backing off after a failure or paused. The scheduler runs it every hour. It prints nothing unless something needs fixing (`-v` shows every outcome), and then also writes it to the app's log as a warning, since the scheduler discards what it prints. |
| `php artisan alls-well:status` | Shows the settings, the connection, the last result and the schedule. It sends nothing. |
| `php artisan alls-well:disconnect` | Tells All's Well the site is going, and stops reporting until `alls-well:connect`. All's Well then marks a reporting site Down ("Package removed") and alerts your team. It asks first, so scripts need `--force`. |

### Other PHP apps

| Command | What it does |
|---|---|
| `vendor/bin/alls-well report` | Sends the report when one is due; `--manual` sends it whether or not one is due, unless the package is backing off after a failure or paused. `-v` shows every outcome. |
| `vendor/bin/alls-well connect` | Connects now, even while backing off after failures, and sends a report. It ends a disconnect; with the key, it also enrols a deleted site again, as a new site. |
| `vendor/bin/alls-well status` | Shows the settings and the state. It sends nothing. |
| `vendor/bin/alls-well disconnect` | Tells All's Well the site is going, and stops reporting until `connect`. All's Well then marks a reporting site Down ("Package removed") and alerts your team. It needs `ALLS_WELL_STATE_PATH`. |

Each takes `--config=PATH` to read another config file. `--help` lists the commands and options, and `--version` shows the package's version.

## Configuration reference

In Laravel, `php artisan alls-well:install` publishes `config/alls_well.php`; `php artisan vendor:publish --tag=alls-well-config` does too.

| Variable | Config key | Default | What it sets |
|---|---|---|---|
| `ALLS_WELL_TOKEN` | `token` | none | The site token from All's Well. |
| `ALLS_WELL_KEY` | `key` | none | Your team's enrolment key (`amk_…`), which enrols the app as a new site. A site token wins over it. |
| `ALLS_WELL_URL` | `url` (`origin` in `alls-well.php`) | `https://alls-well.io` | The All's Well address. Set it only when the site's Connect steps in All's Well include it. |
| `ALLS_WELL_SITE_URL` | `site_url` | `APP_URL` in Laravel; required elsewhere | The address the site is served from. It must be public. |
| `ALLS_WELL_SITE_NAME` | `site_name` | `APP_NAME` in Laravel, unless it's `Laravel`; otherwise the site's host | The name the site is reported under. |
| `ALLS_WELL_ENVIRONMENT` | `environment` | the app's environment (`APP_ENV`) | The environment name reported. |
| `ALLS_WELL_ENABLED` | `enabled` | on | `false`, `0`, `off` or `no` turns reporting off without removing the package. |
| `ALLS_WELL_STORE` | `store` | `auto` | Laravel only: where the connection is kept. `auto` uses the `alls_well_state` table; with a site token, it uses the cache while the database answers but the table doesn't exist yet. `database` or `cache` forces one: an app without a reachable database needs `cache`. |
| `ALLS_WELL_STATE_PATH` | none | none | Other PHP apps only: the file where the connection and state are kept. |
| none | `skip_environments` | `['local', 'testing']` | Laravel only: environments that never report or schedule anything. |
| none | `schedule` | `true` | Laravel only: `false` leaves scheduling `alls-well:report` to you. |
| none | `timeout` | `15` | Seconds to wait for All's Well, from 1 to 60. |
| none | `queue_size_threshold` | `1000` | Laravel only: queued jobs above this count warn. |
| none | `checks` | `[]` | Your own checks. In Laravel, `null` turns a `laravel.*` check off. |
| none | `administrators` | `null` | The administrators to report: an invokable class in Laravel, a function in `alls-well.php`. |

`ALLS_WELL_TOKEN` and `ALLS_WELL_KEY` each accept either value: the package tells a site token from a team key by its shape.

## It stays out of the way

- **Nothing runs on a web request.** The service provider merges its config and registers its migration; its commands and schedule load only in the console.
- **It never throws.** Whatever fails, All's Well being unreachable included, comes back as a message and an exit code.
- **The report runs in the background,** without overlapping, so a slow All's Well or a hung cache can't hold up your other scheduled tasks. Calls to All's Well time out after `timeout` seconds. The package's own cache and database calls, Redis included, have no timeout of their own, so a hung Redis can stall the report itself; running in the background keeps that from stalling anything else.
- **Local and testing environments don't report,** and schedule nothing, unless you change `skip_environments`. Without a token or key, nothing is scheduled either.
- **It doesn't break your deploys.** `composer install`, `config:cache` and `migrate` work before the package is set up.

## Copied and moved apps

- **A copy with the key,** such as a staging app cloned from production, enrols as a new site under its own address. The connection it copied belongs to the address it was made for, so it never reports as the original.
- **A copy with the site token** is refused by All's Well (`site_moved`), and pauses until you fix it. Give the copy a site of its own, and its token.
- **To move an app to a new domain,** change the site's address in All's Well, deploy the app at its new address, then run `connect`. With the key, also set `ALLS_WELL_TOKEN` to the site's token (on the site page in All's Well). Otherwise the app at its new address forgets its connection and enrols again, and All's Well refuses it (`409 site_exists`) until the site goes Down; then it gives the app a new token for the same site and alerts your team.

## Troubleshooting

Start with `php artisan alls-well:status` (or `vendor/bin/alls-well status`). It sends nothing, and lists anything to fix under `errors`. The command line prints `name: value` lines and Laravel a table, with the same names, which the list below uses.

- **`paused: site_moved`:** All's Well refused a report from this address, and `last_error` says why. If the app moved, change the site's address in All's Well. If it's a copy, give it its own site token. Then run `connect`.
- **`last_status: 409` with "This site is already connected and reporting":** an app with the key tried to enrol (`site_exists`) at an address whose site is still reporting, usually after its stored token was lost. Paste the site's token as `ALLS_WELL_TOKEN`, or delete the site in All's Well.
- **`paused: deleted`:** the site was deleted in All's Well, so the app stopped reporting. With the key, `connect` enrols it as a new site. With a site token, set `ALLS_WELL_TOKEN` to a new site's token, or remove the package.
- **"This site's address … isn't public"** (or `site_url_not_public` from All's Well): the address is localhost or a private network. Set `ALLS_WELL_SITE_URL` to the address the site is served from.
- **The site is Down in All's Well:** the app stopped reporting, often because the scheduler or the cron line stopped. Check `last_report_at`, and in Laravel that `schedule` says when it runs and that `php artisan schedule:run` runs every minute.
- **`config cached: yes` and no token found:** the configuration was cached before the token was added. Run `php artisan config:clear`, or `config:cache` again.
- **An enrolment refused at the site limit:** your plan's site allowance is used up, and the message names the plan. Delete a site you no longer need, or upgrade.
- **"The database couldn't be reached":** the app keeps its connection in the database, which the scheduler can't reach. Set `ALLS_WELL_STORE=cache` (see [Apps without a database](#apps-without-a-database)).

## Updating and removing

Update with Composer. The site page in All's Well says when a newer version exists.

```sh
composer update agilepixel/alls-well-php
```

To remove it, first delete any `AllsWell::check()` and `AllsWell::administrators()` calls from your service providers: once the package is gone, that class is too, and every request would fail. Then disconnect, so All's Well knows the site is going, and remove the package, `config/alls_well.php` and the `ALLS_WELL_*` settings:

```sh
php artisan alls-well:disconnect --force
composer remove agilepixel/alls-well-php
```

Other PHP apps run `vendor/bin/alls-well disconnect` and remove the cron line. The site stays in All's Well until you delete it there, and the `alls_well_state` table stays in a Laravel app's database until you drop it.

## Support

- Email [hello@alls-well.io](mailto:hello@alls-well.io).
- This repository is published with each release, so pull requests can't be merged here. Open an issue or email us instead.
- Report security problems by email to the same address, not in an issue.

## License

MIT. See [LICENSE](LICENSE).
