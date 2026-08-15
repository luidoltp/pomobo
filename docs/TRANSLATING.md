# Translating Pomobo

English in `lang/en` is the complete source template for Pomobo translations. A new language is ready only when the installer, authenticated UI, validation, error pages, dates, and money formatting have all been verified.

## Add a locale

1. Copy the complete `lang/en` directory to a new locale directory such as `lang/fr`.
2. Translate every value without changing keys, placeholders such as `:attribute`, pluralization syntax, or nested array structure.
3. Register the locale and its user-facing language name in the `locales` map in `config/pomobo.php`. `LocaleRegistry` reads this single registry.
4. Run the translation parity and rendered-UI tests:
   ```sh
   docker compose exec app php artisan test tests/Feature/LocalizationTest.php
   ```
5. Verify a clean installer flow with the new language selected.
6. Verify the per-user language selector and the system language setting. Registered languages appear automatically in both selectors.
7. Trigger representative validation failures, including required, email, unique, password complexity, amount, date, file, and ZIP validation. No raw translation key may be visible.
8. Check localized 403, 404, 419, and 500 pages, plus maintenance and update errors.
9. Verify date, time, decimal, thousands, currency, and negative-money formatting in the locale. Extend `LocalizedFormatter` and `MoneyParser` when the locale needs rules not represented there.
10. Run the Playwright localization and installer scenarios, then the complete verification suite:
    ```sh
    docker compose exec app composer verify
    docker compose --profile e2e run --rm e2e
    ```

## Translation rules

Keep database enum values, audit event names, API field names, currency codes, and URLs locale-neutral. Put all user-visible Blade, controller, request-validation, JavaScript, offline, installer, updater, tooltip, confirmation, button, menu, and accessibility text in language files.

Both `lang/en` and every registered locale must have the same recursive key set and no empty values. English remains the technical fallback when a locale has an accidental gap, but parity tests must prevent such gaps from shipping.
