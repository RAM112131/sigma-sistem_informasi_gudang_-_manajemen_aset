<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use App\Services\Shared\ActiveGudangResolver;
use App\Services\Shared\MenuService;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewInstance;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Gate::before(static function ($user, string $ability): ?bool {
            if (! ($user instanceof User) || ! $user->hasAnyRole(['Super Admin', 'super_admin'])) {
                return null;
            }

            return PermissionAccess::allows($user, $ability);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            $this->useDirectConnectionForSchemaCommand($event->command);
        });

        Model::preventLazyLoading(! $this->app->isProduction());

        date_default_timezone_set(config('app.timezone', 'Asia/Jakarta'));

        Vite::useScriptTagAttributes(['data-turbo-track' => 'reload']);
        Vite::useStyleTagAttributes(['data-turbo-track' => 'reload']);

        // Paksa HTTPS hanya saat diakses lewat tunnel (Cloudflare/ngrok)
        if (! $this->app->runningInConsole() && request()->header('X-Forwarded-Proto') === 'https') {
            URL::forceScheme('https');
        }

        // Eager-load access and warehouse relations once for layout partials.
        View::composer(['components.sidebar', 'components.header', 'components.active-gudang-selector'], function (): void {
            $user = Auth::user();
            if ($user !== null) {
                $user->loadMissing(['permissions', 'roles.permissions']);
                $user->loadMissing([
                    'gudang' => static fn ($query) => $query->orderBy('gudangs.nama'),
                ]);
            }
        });

        View::composer('components.sidebar', function (ViewInstance $view): void {
            $user = Auth::user();
            $view->with(
                'visibleMenus',
                $user instanceof User ? app(MenuService::class)->visibleFor($user) : [],
            );
        });

        View::composer('components.active-gudang-selector', function (ViewInstance $view): void {
            $user = Auth::user();
            $view->with(
                'availableGudangs',
                $user instanceof User
                    ? app(ActiveGudangResolver::class)->availableForSelector($user)
                    : collect(),
            );
        });
    }

    /**
     * Route schema-changing artisan commands to the direct/session connection.
     *
     * Transaction-mode poolers (Supabase Supavisor / pgbouncer port 6543) may
     * drop session state between transactions, so migrations, seeders, and
     * schema commands must use the direct connection when it is configured.
     */
    private function useDirectConnectionForSchemaCommand(string $command): void
    {
        if (! $this->isSchemaCommand($command)) {
            return;
        }

        $connection = (string) config('database.default');
        if (! in_array($connection, ['pgsql', 'pgsql_direct'], true)) {
            return;
        }

        $target = (string) env('DB_MIGRATION_CONNECTION', 'pgsql_direct');
        if ($target === '' || config("database.connections.{$target}") === null) {
            return;
        }

        if ($target === 'pgsql_direct' && ! config('database.connections.pgsql_direct.configured', false)) {
            return;
        }

        config(['database.default' => $target]);

        Log::debug('Artisan command uses the direct database connection.', [
            'command' => $command,
            'connection' => $target,
        ]);
    }

    private function isSchemaCommand(string $command): bool
    {
        return $command === 'migrate'
            || str_starts_with($command, 'migrate:')
            || str_starts_with($command, 'db:')
            || str_starts_with($command, 'schema:');
    }
}
