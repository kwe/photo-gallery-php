# Photo Gallery

A private photo gallery built with [Laravel](https://laravel.com/docs) and an Inertia + React + TypeScript + Tailwind frontend.

![A gallery of photos in a masonry grid, with captions and the cover photo marked](docs/screenshots/gallery.jpg)

## Screenshots

| Your galleries | Full-screen lightbox |
| --- | --- |
| ![Gallery cards showing each cover photo and photo count](docs/screenshots/galleries.jpg) | ![A photo open in the lightbox with its caption and navigation](docs/screenshots/lightbox.jpg) |

![The welcome page with Get started and Log in buttons](docs/screenshots/welcome.jpg)

## Features

- Register and log in (login attempts are rate limited).
- Create galleries that only you can see.
- Drag and drop many photos at once, with per-file upload progress.
- Thumbnails are generated in a queued job, with EXIF rotation applied.
- Caption photos, pick a cover photo, and browse in a full-screen lightbox with keyboard navigation.
- Deleting a photo or gallery removes its files from storage.

Photos are stored on the private `local` disk and served only through routes that check the gallery belongs to the logged-in user.

## Requirements

- PHP 8.4 with the `gd`, `exif` and `pdo_pgsql` extensions, and Composer
- Node.js and npm
- PostgreSQL

Photos may be up to 20 MB, so `upload_max_filesize` and `post_max_size` need to be at least that.

## Getting started

```sh
composer install
cp .env.example .env
php artisan key:generate
```

Set the `DB_` values in `.env` to your PostgreSQL server, then:

```sh
npm install
createdb idea_php
php artisan migrate
php artisan db:seed
npm run dev
```

`npm run dev` starts the web server, the queue worker that generates thumbnails, and Vite. Open http://localhost:8000. The seeder creates a `test@example.com` user (see `database/seeders`).

## Development

```sh
createdb idea_php_test
php artisan test
vendor/bin/pint
npm run types:check
npm run check
npm run build
```

## Production

Run `php artisan optimize` on each deploy, and keep a `php artisan queue:work` process running.

### PHP-FPM

PHP-FPM opens a new database connection for every request. Set `DB_PERSISTENT=true` to keep one open per worker instead, and make sure PostgreSQL's `max_connections` is higher than the number of workers.

### Octane

The app also runs on [Laravel Octane](https://laravel.com/docs/octane) with FrankenPHP, which keeps it in memory between requests:

```sh
php artisan octane:install --server=frankenphp
php artisan octane:start
```

The first command offers to download the FrankenPHP binary, which includes its own PHP. That PHP only accepts uploads up to 2 MB, so put these limits in a `php.ini` file and set the `PHPRC` environment variable to its folder when you start Octane:

```ini
upload_max_filesize=20M
post_max_size=25M
```

Run `php artisan octane:reload` after each deploy. Workers already keep their database connections open, so `DB_PERSISTENT` isn't needed.
