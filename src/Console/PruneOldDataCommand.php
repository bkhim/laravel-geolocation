<?php

namespace Bkhim\Geolocation\Console;

use Bkhim\Geolocation\Models\IpBlocklist;
use Bkhim\Geolocation\Models\LoginAttempt;
use Bkhim\Geolocation\Models\LoginHistory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class PruneOldDataCommand extends Command
{
    protected $signature = 'geolocation:prune
                            {--dry-run : Show what would be deleted without deleting}
                            {--days= : Override the login-history retention period}
                            {--keep-blocks : Do not remove expired IP blocklist entries}
                            {--keep-attempts : Do not remove old login attempts}';

    protected $description = 'Prune old login history, attempts and expired IP blocklist entries';

    public function handle(): int
    {
        $retentionDays = (int) ($this->option('days')
            ?: config('geolocation.user_trait.login_history_retention_days', 30));

        $cutoff = now()->subDays($retentionDays);
        $dryRun = (bool) $this->option('dry-run');

        $attemptDays = (int) config('geolocation.login_security.prune_after_days', 365);
        $attemptCutoff = now()->subDays($attemptDays);
        $attemptModel = LoginAttempt::resolveModel();
        $hasAttempts = Schema::hasTable((new $attemptModel)->getTable());

        // --- Login history -------------------------------------------------
        $logins = LoginHistory::where('occurred_at', '<', $cutoff)->count();

        if ($logins === 0) {
            $this->info("No login records older than {$retentionDays} days.");
        } else {
            $this->line("Login history older than {$retentionDays} days: {$logins} record(s).");
        }

        // --- Login attempts ------------------------------------------------
        $attempts = 0;

        if ($hasAttempts && ! $this->option('keep-attempts')) {
            $attempts = $attemptModel::where('created_at', '<=', $attemptCutoff)->count();

            if ($attempts > 0) {
                $this->line("Login attempts older than {$attemptDays} days: {$attempts} record(s).");
            }
        }

        // --- Expired IP blocks --------------------------------------------
        $blocks = $this->option('keep-blocks') ? 0 : IpBlocklist::where('blocked_until', '<=', now())->count();

        if ($blocks > 0) {
            $this->line("Expired IP blocklist entries: {$blocks}.");
        }

        if ($logins === 0 && $attempts === 0 && $blocks === 0) {
            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->info('Dry run - nothing was deleted.');

            return self::SUCCESS;
        }

        if (! $this->confirm('Delete the records listed above?')) {
            return self::FAILURE;
        }

        $deletedLogins = $logins > 0 ? LoginHistory::where('occurred_at', '<', $cutoff)->delete() : 0;
        $deletedAttempts = $attempts > 0 ? $attemptModel::where('created_at', '<=', $attemptCutoff)->delete() : 0;
        $deletedBlocks = $blocks > 0 ? IpBlocklist::where('blocked_until', '<=', now())->delete() : 0;

        $this->info(
            "Deleted {$deletedLogins} login record(s), {$deletedAttempts} login attempt(s) ".
            "and {$deletedBlocks} expired block(s)."
        );

        return self::SUCCESS;
    }
}
