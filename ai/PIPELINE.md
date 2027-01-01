# Pipeline Config

## Test Command

`php artisan test`

Note: this needs `composer install`, which needs Flux Pro composer credentials (`livewire/flux-pro` from `https://composer.fluxui.dev`). On the setup machine (2026-12-31) no `flux-pro` http-basic credential is configured in the global Composer config, and `composer install --dry-run` reports that `composer.lock` is out of date with `composer.json` (`laravel/boost` missing from the lock). The test command was therefore not verified at setup time. Slice 1 moves Flux Pro auth to environment variables; until the maintainer provides them, tests cannot be run locally.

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
