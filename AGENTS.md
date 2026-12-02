# Photo Gallery

A Laravel application with an Inertia + React + TypeScript + Tailwind frontend. Read `README.md` for setup.

## Commands

- Run tests: `php artisan test` (needs a PostgreSQL database named `idea_php_test`)
- Format PHP: `vendor/bin/pint`
- Typecheck frontend: `npm run types:check`
- Lint and format frontend: `npm run check` / `npm run check:fix`
- Build frontend: `npm run build`

## Conventions

- Galleries are private. Authorize every gallery route through `GalleryPolicy`, which answers 404 to anyone but the owner, and authorize before validating.
- Find photos only through their own gallery, using scoped route bindings.
- The app also runs on Laravel Octane, which keeps it in memory between requests. Don't keep request or user data in static properties or singletons.
- `galleries` and `photos` store microseconds. Keep them when a date becomes a string, because thumbnail URLs and pagination cursors depend on them.
- Cover changes with feature tests in `tests/Feature`.
