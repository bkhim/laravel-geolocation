# Installation

Install the package via Composer:

```bash
composer require bkhim/laravel-geolocation
```

## Auto-Discovery

The package uses Laravel's auto-discovery to automatically register the service provider and facades. This works with Laravel 12 and 13.

## Manual Registration

If you need to disable auto-discovery or register manually:

### Laravel 12 & 13

Add to `bootstrap/providers.php`:

```php
return [
    Bkhim\Geolocation\GeolocationServiceProvider::class,
];
```

## Install

The install command publishes the config and migrations and offers to run them:

```bash
php artisan geolocation:install
```

To publish only, or to publish manually:

```bash
php artisan geolocation:install --no-migrate

# Equivalent manual steps
php artisan vendor:publish --tag=geolocation-config
php artisan vendor:publish --tag=geolocation-migrations
php artisan migrate
```

This creates `config/geolocation.php` and the security tables:
`user_login_locations`, `geolocation_ip_blocklist`, and
`geolocation_login_attempts`.

To customize the migrations, edit them in `database/migrations/` before running
`php artisan migrate`. Do not edit migrations that have already run in
production; add a new migration instead.

## Upgrading an existing install

Publish and run the new migration, then clear cached config:

```bash
php artisan vendor:publish --tag=geolocation-migrations
php artisan migrate
php artisan config:clear
```

See [Upgrading to v4.8](../upgrading.md) for opt-outs, rollback, and safety if
code deploys before the migration.

## Requirements

- PHP 8.2+
- Laravel 12.x or 13.x
- Composer
- For MaxMind: MaxMind GeoLite2 database (free) or GeoIP2 database (paid)

## Next Steps

- [Configuration](configuration.md) - Set up environment variables
- [Quick Start](quick-start.md) - Your first geolocation lookup
