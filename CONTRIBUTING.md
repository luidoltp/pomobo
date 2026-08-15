# Contributing to Pomobo

Contributions are welcome.

1. Fork the repository and create a focused branch from the current default branch.
2. Make a small, coherent change and update the specification or OpenAPI contract
   when product behavior or the REST API changes.
3. Keep controllers thin, use Laravel conventions, preserve SQLite and MariaDB
   compatibility, and keep the interface mobile-first with minimal JavaScript.
4. Run the relevant tests through Docker Compose. Before requesting review, run:

   ```sh
   docker compose up -d --build
   docker compose exec app composer verify
   ```

   Run the Playwright suite as well when browser-visible behavior changes.
5. Open a pull request that explains the purpose, user-visible impact, and test
   results.

Never commit secrets, credentials, personal data, production configuration,
databases, logs, backups, or generated test artifacts. Report security issues
privately according to [SECURITY.md](SECURITY.md), not through a normal public issue.
