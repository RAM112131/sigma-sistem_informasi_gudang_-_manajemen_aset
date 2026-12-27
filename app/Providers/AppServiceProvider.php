<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Barang;
use App\Models\DivisiPeminta;
use App\Models\LokasiPenyimpanan;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Pengembalian;
use App\Models\StokOpname;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Policies\BarangPolicy;
use App\Policies\DivisiPemintaPolicy;
use App\Policies\LokasiPenyimpananPolicy;
use App\Policies\PenerimaanPolicy;
use App\Policies\PengeluaranPolicy;
use App\Policies\PengembalianPolicy;
use App\Policies\StokOpnamePolicy;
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
    public function register(): void
    {
        Gate::before(static function ($user, string $ability, array $arguments = []): ?bool {
            if (! ($user instanceof User) || ! $user->hasAnyRole(['Super Admin', 'super_admin'])) {
                return null;
            }

            if ($arguments !== []) {
                return null;
            }

            if (in_array($ability, PermissionAccess::NO_SUPER_ADMIN_BYPASS_PERMISSIONS, true)) {
                return null;
            }

            return PermissionAccess::allows($user, $ability);
        });
    }

    public function boot(): void
    {
        Gate::policy(Barang::class, BarangPolicy::class);
        Gate::policy(DivisiPeminta::class, DivisiPemintaPolicy::class);
        Gate::policy(LokasiPenyimpanan::class, LokasiPenyimpananPolicy::class);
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
        Vite::useStyleTagAttributes(['data-turbo-track' => 'dynamic']);

        if (! $this->app->runningInConsole() && request()->header('X-Forwarded-Proto') === 'https') {
            URL::forceScheme('https');
        }

        View::composer(['layouts.app', 'components.sidebar', 'components.header'], function (ViewInstance $view): void {
            $user = Auth::user();
            if ($user instanceof User) {
                $cacheKey = 'layout_view_context:'.$user->getAuthIdentifier();
                $attributes = request()->attributes;

                if ($attributes->has($cacheKey)) {
                    $view->with($attributes->get($cacheKey));

                    return;
                }

                $user->loadMissing(['permissions', 'roles.permissions']);
                $unitIds = array_values(array_filter(
                    array_map('intval', is_array($user->unit_bisnis_ids) ? $user->unit_bisnis_ids : []),
                    static fn (int $id): bool => $id > 0,
                ));
                $activeUnitName = $unitIds === []
                    ? null
                    : UnitBisnis::query()
                        ->whereIn('id', $unitIds)
                        ->where('is_aktif', true)
                        ->orderBy('id')
                        ->value('nama');
                $activeUnitLabel = $activeUnitName ?? ($user->hasAnyRole(['Super Admin', 'super_admin']) ? 'Pusat / Lintas Unit' : null);

                $context = [
                    'visibleMenus' => app(MenuService::class)->visibleFor($user),
                    'activeUnitLabel' => $activeUnitLabel,
                ];

                $attributes->set($cacheKey, $context);
                $view->with($context);
            } else {
                $view->with([
                    'visibleMenus' => [],
                    'activeUnitLabel' => null,
                ]);
            }
        });
    }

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
