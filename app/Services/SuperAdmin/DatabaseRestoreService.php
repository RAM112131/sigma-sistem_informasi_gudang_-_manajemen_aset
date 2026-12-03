<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use PDOException;
use Spatie\Permission\PermissionRegistrar;
use SplFileObject;
use Symfony\Component\Process\Exception\ProcessStartFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

final readonly class DatabaseRestoreService
{
    public function __construct(
        private ActivityLogService $activityLogService,
        private PermissionRegistrar $permissionRegistrar,
    ) {}

    /**
     * @param  array{backup_file: UploadedFile, confirmation: string}  $validated
     */
    public function restore(
        array $validated,
        User $actor,
        ?string $ipAddress,
        ?string $userAgent,
    ): bool {
        $backup = $validated['backup_file'];
        $path = $backup->getRealPath();

        if (! is_string($path) || ! is_readable($path)) {
            throw ValidationException::withMessages([
                'backup_file' => 'File backup tidak dapat dibaca oleh server.',
            ]);
        }

        $format = $this->backupFormat($backup, $path);
        $checksum = hash_file('sha256', $path);
        if (! is_string($checksum)) {
            throw ValidationException::withMessages([
                'backup_file' => 'File backup tidak dapat diverifikasi.',
            ]);
        }

        [$connectionName, $connectionConfig] = $this->restoreConnection();
        $filename = $backup->getClientOriginalName();

        $this->activityLogService->recordAccessChange(
            $actor,
            'DATABASE_RESTORE_STARTED',
            $actor,
            [],
            ['filename' => $filename, 'format' => $format, 'sha256' => $checksum],
            $ipAddress,
            $userAgent,
            'Memulai pemulihan database PostgreSQL dari file backup.',
        );

        $process = new Process(
            $format === 'custom'
                ? $this->pgRestoreCommand($path, $connectionConfig)
                : $this->psqlCommand($path, $connectionConfig),
        );
        $process->setTimeout(max(
            60,
            (int) config('super_admin.restore.timeout_seconds', 3600),
        ));

        try {
            $process->run(null, $this->processEnvironment($connectionConfig));
        } catch (ProcessTimedOutException $exception) {
            Log::error('Proses pemulihan database melewati batas waktu.', [
                'actor_id' => $actor->getKey(),
                'filename' => $filename,
                'sha256' => $checksum,
                'error' => $exception->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'backup_file' => 'Pemulihan melewati batas waktu server. Periksa log aplikasi sebelum mencoba kembali.',
            ]);
        } catch (ProcessStartFailedException $exception) {
            Log::error('Binary PostgreSQL untuk pemulihan tidak dapat dijalankan.', [
                'actor_id' => $actor->getKey(),
                'filename' => $filename,
                'format' => $format,
                'error' => $exception->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'backup_file' => 'Tool PostgreSQL tidak tersedia. Pastikan pg_restore dan psql terpasang serta dapat dijalankan oleh server.',
            ]);
        }

        if (! $process->isSuccessful()) {
            Log::error('Proses pemulihan database gagal.', [
                'actor_id' => $actor->getKey(),
                'filename' => $filename,
                'format' => $format,
                'sha256' => $checksum,
                'exit_code' => $process->getExitCode(),
                'error_output' => mb_substr(trim($process->getErrorOutput()), 0, 4000),
            ]);

            throw ValidationException::withMessages([
                'backup_file' => 'Pemulihan database gagal. Data mungkin tidak berubah karena proses berjalan dalam satu transaksi; periksa log aplikasi.',
            ]);
        }

        $defaultConnection = DB::getDefaultConnection();
        DB::purge($connectionName);
        if ($defaultConnection !== $connectionName) {
            DB::purge($defaultConnection);
        }

        try {
            DB::connection($defaultConnection)->getPdo();
        } catch (QueryException|PDOException $exception) {
            Log::critical('Database dipulihkan tetapi koneksi aplikasi tidak dapat dibuka kembali.', [
                'actor_id' => $actor->getKey(),
                'filename' => $filename,
                'sha256' => $checksum,
                'error' => $exception->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'backup_file' => 'Proses restore selesai, tetapi aplikasi gagal terhubung kembali ke database. Hubungi administrator server.',
            ]);
        }

        $this->permissionRegistrar->forgetCachedPermissions();

        $auditRecorded = true;
        try {
            $this->activityLogService->recordAccessChange(
                $actor,
                'DATABASE_RESTORE_COMPLETED',
                $actor,
                [],
                ['filename' => $filename, 'format' => $format, 'sha256' => $checksum],
                $ipAddress,
                $userAgent,
                'Pemulihan database PostgreSQL berhasil diselesaikan.',
            );
        } catch (QueryException|PDOException $exception) {
            $auditRecorded = false;
            Log::warning('Database berhasil dipulihkan tetapi catatan audit tidak tersimpan.', [
                'actor_id' => $actor->getKey(),
                'filename' => $filename,
                'sha256' => $checksum,
                'error' => $exception->getMessage(),
            ]);
        }

        Log::notice('Pemulihan database PostgreSQL selesai.', [
            'actor_id' => $actor->getKey(),
            'actor_username' => $actor->username,
            'filename' => $filename,
            'format' => $format,
            'sha256' => $checksum,
            'ip_address' => $ipAddress,
        ]);

        return $auditRecorded;
    }

    /**
     * @return array{string, array<string, mixed>}
     */
    private function restoreConnection(): array
    {
        $defaultConnection = DB::getDefaultConnection();
        $defaultConfig = DB::connection($defaultConnection)->getConfig();

        if (($defaultConfig['driver'] ?? null) !== 'pgsql') {
            throw ValidationException::withMessages([
                'backup_file' => 'Pemulihan database hanya tersedia untuk koneksi PostgreSQL.',
            ]);
        }

        $isPooled = (bool) ($defaultConfig['pooled'] ?? false)
            || (int) ($defaultConfig['port'] ?? 0) === 6543;
        $connectionName = $defaultConnection;

        if ($isPooled) {
            if (! config('database.connections.pgsql_direct.configured', false)) {
                throw ValidationException::withMessages([
                    'backup_file' => 'Restore membutuhkan koneksi PostgreSQL langsung; konfigurasi DB_DIRECT_HOST terlebih dahulu.',
                ]);
            }

            $connectionName = 'pgsql_direct';
        }

        $connectionConfig = DB::connection($connectionName)->getConfig();
        if (($connectionConfig['driver'] ?? null) !== 'pgsql'
            || ! is_string($connectionConfig['database'] ?? null)
            || $connectionConfig['database'] === '') {
            throw ValidationException::withMessages([
                'backup_file' => 'Konfigurasi koneksi PostgreSQL untuk restore tidak lengkap.',
            ]);
        }

        return [$connectionName, $connectionConfig];
    }

    private function backupFormat(UploadedFile $backup, string $path): string
    {
        $extension = strtolower($backup->getClientOriginalExtension());
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw ValidationException::withMessages([
                'backup_file' => 'File backup tidak dapat dibaca oleh server.',
            ]);
        }

        $signature = fread($handle, 5);
        fclose($handle);

        if ($extension === 'dump' && $signature === 'PGDMP') {
            return 'custom';
        }

        if ($extension === 'sql') {
            $this->validateSqlDump($path);

            return 'sql';
        }

        throw ValidationException::withMessages([
            'backup_file' => 'File .dump harus berupa arsip custom PostgreSQL yang dibuat oleh pg_dump.',
        ]);
    }

    private function validateSqlDump(string $path): void
    {
        $file = new SplFileObject($path, 'rb');
        $header = '';
        $insideCopy = false;
        $containsDropStatement = false;

        foreach ($file as $line) {
            if (! is_string($line)) {
                continue;
            }

            if (strlen($header) < 8192) {
                $header .= $line;
            }

            $trimmed = trim($line);
            if ($insideCopy) {
                if ($trimmed === '\\.') {
                    $insideCopy = false;
                }

                continue;
            }

            if (preg_match('/^\s*COPY\b.*\bFROM\s+stdin\s*;\s*$/i', $line) === 1) {
                $insideCopy = true;

                continue;
            }

            if (preg_match('/^\s*COPY\b.*\bFROM\s+PROGRAM\b/i', $line) === 1) {
                throw ValidationException::withMessages([
                    'backup_file' => 'File SQL tidak boleh menjalankan program melalui perintah COPY.',
                ]);
            }

            if (str_starts_with($trimmed, '\\')
                && preg_match('/^\\\\(?:restrict|unrestrict)\s+[[:alnum:]]+\s*$/i', $trimmed) !== 1) {
                throw ValidationException::withMessages([
                    'backup_file' => 'File SQL memuat perintah psql yang tidak didukung.',
                ]);
            }

            if (preg_match('/^\s*(?:CREATE|DROP)\s+DATABASE\b/i', $line) === 1) {
                throw ValidationException::withMessages([
                    'backup_file' => 'File SQL tidak boleh membuat atau menghapus database.',
                ]);
            }

            if (preg_match('/^\s*DROP\s+(?:SCHEMA|TABLE|SEQUENCE|FUNCTION|PROCEDURE|TYPE|VIEW|MATERIALIZED\s+VIEW|EXTENSION)\b/i', $line) === 1) {
                $containsDropStatement = true;
            }
        }

        if (! str_contains($header, '-- PostgreSQL database dump')
            || ! $containsDropStatement
            || $insideCopy) {
            throw ValidationException::withMessages([
                'backup_file' => 'File .sql harus merupakan dump pg_dump untuk database PostgreSQL yang dibuat dengan opsi --clean.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $connectionConfig
     * @return list<string>
     */
    private function pgRestoreCommand(string $path, array $connectionConfig): array
    {
        return [
            (string) config('super_admin.restore.pg_restore_binary', 'pg_restore'),
            ...$this->connectionArguments($connectionConfig),
            '--no-password',
            '--clean',
            '--if-exists',
            '--no-owner',
            '--no-acl',
            '--exit-on-error',
            '--single-transaction',
            $path,
        ];
    }

    /**
     * @param  array<string, mixed>  $connectionConfig
     * @return list<string>
     */
    private function psqlCommand(string $path, array $connectionConfig): array
    {
        return [
            (string) config('super_admin.restore.psql_binary', 'psql'),
            '--no-psqlrc',
            '--no-password',
            '--set=ON_ERROR_STOP=1',
            '--single-transaction',
            ...$this->connectionArguments($connectionConfig),
            '--file='.$path,
        ];
    }

    /**
     * @param  array<string, mixed>  $connectionConfig
     * @return list<string>
     */
    private function connectionArguments(array $connectionConfig): array
    {
        $arguments = [];

        foreach ([
            'host' => '--host',
            'port' => '--port',
            'username' => '--username',
            'database' => '--dbname',
        ] as $key => $option) {
            $value = $connectionConfig[$key] ?? null;
            if ((is_string($value) || is_int($value)) && (string) $value !== '') {
                $arguments[] = $option.'='.(string) $value;
            }
        }

        return $arguments;
    }

    /**
     * @param  array<string, mixed>  $connectionConfig
     * @return array<string, string>
     */
    private function processEnvironment(array $connectionConfig): array
    {
        $environment = [
            'PGPASSWORD' => (string) ($connectionConfig['password'] ?? ''),
            'PGAPPNAME' => 'SIGMA2 Super Admin database restore',
        ];

        $sslMode = $connectionConfig['sslmode'] ?? null;
        if (is_string($sslMode) && $sslMode !== '') {
            $environment['PGSSLMODE'] = $sslMode;
        }

        return $environment;
    }
}
