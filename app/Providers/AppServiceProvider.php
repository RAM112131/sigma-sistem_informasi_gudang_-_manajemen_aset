<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\DivisiPeminta;
use App\Models\LokasiPenyimpanan;
use App\Models\Pembelian;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Pengembalian;
use App\Models\StokOpname;
use App\Models\TransferStok;
use App\Models\User;
use App\Policies\DivisiPemintaPolicy;
use App\Policies\LokasiPenyimpananPolicy;
use App\Policies\PembelianPolicy;
use App\Policies\PenerimaanPolicy;
use App\Policies\PengeluaranPolicy;
use App\Policies\PengembalianPolicy;
use App\Policies\StokOpnamePolicy;
use App\Policies\TransferStokPolicy;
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
        Gate::before(static function ($user, string $ability, array $arguments = []): ?bool {
            if (! ($user instanceof User) || ! $user->hasAnyRole(['Super Admin', 'super_admin'])) {
                return null;
            }

            // Always delegate model-level policy checks (e.g., PO approval, unit isolation, RG locks) to Policy classes.
            if ($arguments !== []) {
                return null;
            }

            // Release-gate / approval permissions are never bypassed automatically by Super Admin.
            if (in_array($ability, PermissionAccess::NO_SUPER_ADMIN_BYPASS_PERMISSIONS, true)) {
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
        Gate::policy(DivisiPeminta::class, DivisiPemintaPolicy::class);
        Gate::policy(LokasiPenyimpanan::class, LokasiPenyimpananPolicy::class);
        Gate::policy(Pembelian::class, PembelianPolicy::class);
        Gate::policy(TransferStok::class, TransferStokPolicy::class);
        Gate::policy(Penerimaan::class, PenerimaanPolicy::class);
        Gate::policy(Pengeluaran::class, PengeluaranPolicy::class);
        Gate::policy(Pengembalian::class, PengembalianPolicy::class);
        Gate::policy(StokOpname::class, StokOpnamePolicy::class);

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

        // Eager-load access relations once for layout partials.
        View::composer(['layouts.app', 'components.sidebar', 'components.header', 'components.mobile-bottom-nav'], function (ViewInstance $view): void {
            $user = Auth::user();
            if ($user instanceof User) {
                $user->loadMissing(['permissions', 'roles.permissions', 'unitBisnis:id,kode,nama,jenis']);
                $activeUnit = $user->unitBisnis->first();
                $activeUnitLabel = $activeUnit?->nama ?? ($user->hasAnyRole(['SVP', 'Super Admin', 'super_admin']) ? 'Pusat / Lintas Unit' : null);

                $view->with([
                    'visibleMenus' => app(MenuService::class)->visibleFor($user),
                    'activeUnitLabel' => $activeUnitLabel,
                ]);
            } else {
                $view->with([
                    'visibleMenus' => [],
                    'activeUnitLabel' => null,
                ]);
            }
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
