# MinaPay Crypto platform

Laravel application serving the admin, merchant and agent portals (and later the public API,
terminal API and checkout pages). Built from the screen mockup in `mockup/`.

- Design: `docs/platform/architecture.md`, `docs/platform/db-design.md`
- Deploy and owner setup: `docs/platform/deploy-setup.md`
- Tests: `php artisan test` (CI also runs them on MariaDB 10.11)
- First admin on a new server: `FIRST_ADMIN_EMAIL` secret, or `php artisan mp:create-admin`
