<?php

namespace Bkhim\Geolocation\Console;

use Illuminate\Console\Command;

class InstallCommand extends Command
{
    protected $signature = 'geolocation:install
                            {--force : Overwrite existing published files}
                            {--no-migrate : Do not offer to run migrations}';

    protected $description = 'Publish the config and migrations for laravel-geolocation';

    public function handle(): int
    {
        $this->info('Installing laravel-geolocation...');

        $this->call('vendor:publish', array_filter([
            '--tag' => 'geolocation-config',
            '--force' => (bool) $this->option('force'),
        ]));

        $this->call('vendor:publish', array_filter([
            '--tag' => 'geolocation-migrations',
            '--force' => (bool) $this->option('force'),
        ]));

        if (! $this->option('no-migrate') && $this->confirm('Run migrations now?', true)) {
            $this->call('migrate', ['--force' => true]);
        }

        $this->newLine();
        $this->info('Done. Next steps:');
        $this->line('  1. Set your provider key in .env (e.g. GEOLOCATION_IPINFO_ACCESS_TOKEN).');
        $this->line('  2. Review config/geolocation.php (login_security, addons).');
        $this->line('  3. Register the HasGeolocation traits on your User model if you have not already.');
        $this->line('  4. Run: php artisan geolocation:audit');

        return self::SUCCESS;
    }
}
