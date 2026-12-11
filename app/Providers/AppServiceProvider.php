<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $freshServicesConnection = null;
        Event::listen(MigrationsStarted::class, function (MigrationsStarted $event) use (&$freshServicesConnection): void {
            $freshServicesConnection = null;
            if ($event->method === 'up') {
                $connection = DB::connection();
                if (! $connection->getSchemaBuilder()->hasTable('services')) {
                    $freshServicesConnection = $connection->getName();
                }
            }
        });
        Event::listen(MigrationsEnded::class, function () use (&$freshServicesConnection): void {
            $freshServicesConnection = null;
        });
        Event::listen(MigrationStarted::class, function (MigrationStarted $event) use (&$freshServicesConnection): void {
            if ($event->method !== 'up') {
                return;
            }
            $file = basename((new \ReflectionClass($event->migration))->getFileName());
            if ($file !== '2026_11_01_142530_sync_laundry_supply_inventory_catalog.php') {
                return;
            }
            $connection = DB::connection($event->migration->getConnection());
            if ($connection->getSchemaBuilder()->hasTable('inventory_items') && $connection->table('inventory_items')->whereIn('name', ['Ariel', 'Ariel Sachet', 'Downy', 'Downy Sachet', 'Zonrox', 'Zonrox big bottle', 'Supot - transparent', 'Supot - blue', 'Softdrinks', 'Water Big'])->exists()) {
                throw new \RuntimeException('Catalog migration blocked: existing inventory records require review before migration.');
            }
        });
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
            // Never show stack traces or config on a live site, even if APP_DEBUG is set by mistake.
            config(['app.debug' => false]);
        }

        // Who signed in, and who is failing to: kept in the audit log (never the password).
        if (! $this->app->runningUnitTests()) {
            Event::listen(Login::class, fn (Login $event) => Log::channel('audit')->info('auth.login', [
                'user_id' => $event->user->getAuthIdentifier(),
                'ip' => request()->ip(),
            ]));
            Event::listen(Failed::class, fn (Failed $event) => Log::channel('audit')->warning('auth.failed', [
                'email' => $event->credentials['email'] ?? null,
                'ip' => request()->ip(),
            ]));
            Event::listen(Lockout::class, fn () => Log::channel('audit')->warning('auth.lockout', ['ip' => request()->ip()]));
        }

        Gate::define('admin', fn (User $user) => $user->role === 'admin');

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->mixedCase()->numbers()->uncompromised()
            : Password::min(8));
    }
}
