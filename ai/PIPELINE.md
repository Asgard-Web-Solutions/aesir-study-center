# Pipeline Config

## Test Command

`php artisan test`

Note: this needs `composer install`, which needs Flux Pro composer credentials (`livewire/flux-pro` from `https://composer.fluxui.dev`) in the Composer global config, or supplied through environment variables (see Laravel Cloud config below). `phpunit.xml` carries a test-only `APP_KEY` and uses in-memory sqlite. Run `npm ci && npm run build` first: many feature tests render views that need the Vite manifest in `public/build`.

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
- **Deploy command**: Pennant's database store persists resolved values in the `features` table, and the data import carries that table over, so a stored `captcha` = false would survive the move. Include `php artisan pennant:purge captcha` in the Cloud deploy command, e.g. `php artisan migrate --force && php artisan pennant:purge captcha`.
