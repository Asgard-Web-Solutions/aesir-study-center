# Pipeline Config

## Test Command

`php artisan test`

Note: this needs `composer install`, which needs Flux Pro composer credentials (`livewire/flux-pro` from `https://composer.fluxui.dev`) in the Composer global config, or supplied through environment variables (see Laravel Cloud config below). `phpunit.xml` carries a test-only `APP_KEY` and uses in-memory sqlite. Run `npm ci && npm run build` first: many feature tests render views that need the Vite manifest in `public/build`.

### MySQL 8.4 test run (issue #397)

Cloud runs MySQL 8.4. `phpunit.mysql.xml` is the same suite pointed at a throwaway MySQL (defaults: 127.0.0.1:53306, database `app_test`, root/`throwaway`). The `mysql:8.4` image is multi-arch, so it runs native on Apple silicon:

```
docker run -d --name asc-mysql84 -e MYSQL_ROOT_PASSWORD=throwaway -e MYSQL_DATABASE=app_test -p 127.0.0.1:53306:3306 mysql:8.4
# wait until `docker exec asc-mysql84 mysqladmin ping -uroot -pthrowaway` answers, then:
php vendor/bin/phpunit -c phpunit.mysql.xml
docker rm -f asc-mysql84
```

If a container flakes on first start, remove it and retry once. `VerifyImportTest` creates a second database `app_test_source` on the same server when the suite runs on MySQL.

## Data import and rehearsal (PRD #390, issues #396 and #397)

Production is MySQL 8.0.26 and Cloud is MySQL 8.4, so the import is a native dump and restore, not a row copier, followed by `app:verify-import` and then the spam purge on the target. Forge is only ever read (dump) and never modified.

1. At cutover only, first freeze writes on Forge (maintainer step, e.g. `php artisan down` on the Forge site) so the final dump is complete. Then dump the source (flags matter: consistent snapshot, no tablespace privilege needed, no GTID statements that a managed target rejects, utf8mb4):
   `mysqldump --single-transaction --routines --no-tablespaces --set-gtid-purged=OFF --default-character-set=utf8mb4 -h <host> -u <user> -p <database> > acolyte.sql`
2. Rehearsal source: `docker run -d --name asc-mysql80 -e MYSQL_ROOT_PASSWORD=throwaway -e MYSQL_DATABASE=source -p 127.0.0.1:53308:3306 mysql:8.0`, then restore with `mysql --default-character-set=utf8mb4 -h 127.0.0.1 -P 53308 -u root -p source < acolyte.sql`. Set `SOURCE_DB_HOST=127.0.0.1 SOURCE_DB_PORT=53308 SOURCE_DB_DATABASE=source SOURCE_DB_USERNAME=root SOURCE_DB_PASSWORD=<throwaway>` (read by the `mysql_source` connection in `config/database.php`).
3. Optional: count the spam on the source before restoring. Point the default connection at the source database (`DB_DATABASE=source` plus the matching host/port/user) and run `php artisan app:purge-spam-users --dry-run`. The dry run deletes nothing. Alternatively skip this and read the dry run on the target in step 6.
4. Restore the same dump into the target (a mysql:8.4 container for rehearsal, the Cloud database at cutover). Do not run `migrate:fresh`; the dump contains the schema and the `migrations` table.
5. Verify before purging: `php artisan app:verify-import --source=mysql_source`. It compares table lists, row counts, an order-independent md5 of each table's common columns, and the `products` Stripe ids explicitly. `sessions`, `cache`, `cache_locks`, `jobs`, `failed_jobs`, `features` and `pulse_*` are compared by existence only (volatile; override with `--skip=`). Exit code is non-zero on any mismatch.
6. Purge on the target: `php artisan app:purge-spam-users --dry-run`, review the count and the skipped users, then `php artisan app:purge-spam-users --force`. Rule: unverified, no exam sessions, no subscriptions, older than 30 days, not an admin; users that own sets, insights or orders are skipped and reported.
7. Right after restore, verify and spam purge (this runs after every import, rehearsal and cutover), apply pending migrations and reset the captcha flag, because the imported `features` table can hold a stored `captcha` = false: `php artisan migrate --force && php artisan pennant:purge captcha`.
8. Smoke-test the app, then tear the scratch containers down (`docker rm -f asc-mysql80 asc-mysql84`). Repeat the whole sequence at cutover with a fresh dump.

## CI Check Name

none

## Code Review Checks

- adversarial

## Base Branch

`cloud-move`

PRD work targets `cloud-move`, never `master`. Nothing may be committed, pushed or merged to `master` by the pipeline; merging `cloud-move` into `master` is a maintainer-approved cutover step. `develop` is retired.

## Maintainer-Only Steps

The pipeline never performs these; issues covering them are HITL:

- Laravel Cloud console actions (create or delete apps, clusters, environment variables, deployments)
- DNS and domain changes (transfer, zone edits, nameservers)
- Stripe dashboard changes (webhook URL, keys)
- Forge server changes
- Deleting data (databases, servers, dumps)

## Laravel Cloud configuration (PRD #390)

Set these in the Cloud environment; nothing below is hard-coded in the repo and no real values belong in git.

- **Flux Pro auth**: add environment variables `FLUX_USERNAME` (licence e-mail) and `FLUX_LICENSE_KEY`, then either
  - start the build command with `composer config http-basic.composer.fluxui.dev "$FLUX_USERNAME" "$FLUX_LICENSE_KEY"` before `composer install`, or
  - set one `COMPOSER_AUTH` variable containing `{"http-basic":{"composer.fluxui.dev":{"username":"<email>","password":"<licence key>"}}}`, which needs no build-command change.
- **Logging**: set `LOG_CHANNEL=stderr` (Cloud collects stderr). Local default stays `stack`/`single`.
- **Sessions and cache**: `SESSION_DRIVER=database` and `CACHE_STORE=database` (the `.env.example` defaults). The `sessions`, `cache` and `cache_locks` tables come from the migrations, so run `php artisan migrate --force` on deploy.
- **Proxies**: `bootstrap/app.php` trusts all proxies (`trustProxies(at: '*')`) because Cloud terminates TLS at its edge.
- **Dev tooling**: `laravel/boost` was removed from `require-dev` in #391 because `^2` requires Laravel 12 and the `1.x` line is blocked by security advisories; re-add `laravel/boost:^2` after the Laravel 12 bump (#392).
- **Registration captcha (#395)**: the `captcha` Pennant flag is on by default outside local/testing (`config/features.php`, `FEATURE_FLAG_CAPTCHA`). Set `CAPTCHA_DRIVER=turnstile`, `CAPTCHA_SITE_KEY` and `CAPTCHA_SECRET_KEY` (Cloudflare Turnstile keys) in the Cloud environment, otherwise registration fails validation.
- **Captcha keys set check**: before every deploy/rehearsal confirm `CAPTCHA_SITE_KEY` and `CAPTCHA_SECRET_KEY` are non-empty on the environment. If the flag is on and they are empty, sign-ups silently fail validation; the app logs an error when `/register` is viewed in that state, so also check the logs after the smoke test.
- **Deploy command**: Pennant's database store persists resolved values in the `features` table, and the data import carries that table over, so a stored `captcha` = false would survive the move. Include `php artisan pennant:purge captcha` in the Cloud deploy command, e.g. `php artisan migrate --force && php artisan pennant:purge captcha`.
- **Queue (#404)**: add a managed queue (Flex) to the environment. Cloud sets `QUEUE_CONNECTION=cloud` itself (needs `aws/aws-sdk-php`, required). Do not add `queue:restart` to the deploy commands; Cloud manages the workers. Jobs run at least once and are cut off at 90 seconds, so `SendConversationToInstructor` has `$timeout = 60`, `$tries = 3`, a backoff, and skips if a reply newer than the triggering message already exists. The chat view polls (`wire:poll.visible`), so async delivery needs no UI change. The queue resource itself is a maintainer step (#398).
