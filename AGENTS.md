# Pomobo agent guide

## Scope

Pomobo is a self-hosted Laravel application for virtual pocket money accounts. Keep the product name exactly "Pomobo" in user-facing text and use "pomobo" for internal examples.

## Tooling

Do not install PHP, Composer, Laravel, Node.js, npm, SQLite, or MariaDB on the host. Run all application, build, analysis, and test tools through Docker Compose.

## Required checks

Before handing off code changes:

1. Run `docker compose up -d --build`.
2. Run `docker compose exec app composer verify`.
3. Run the Playwright suite when browser-visible behavior changes.
4. Review `git status` and `git diff`.

Never weaken, delete, or skip a failing test to make verification pass.

## Architecture

- PHP 8.5 and Laravel 13 are mandatory.
- SQLite is the default database; migrations must remain compatible with MariaDB.
- Keep controllers thin and domain logic independent from transport and storage details.
- Use Blade, mobile-first CSS, and minimal JavaScript.
- Describe REST endpoints in `docs/openapi.yaml`.
- Production must not require Node.js; commit or deploy built assets.

Do not add product-domain behavior until it is captured in `docs/SPECIFICATION.md`.
