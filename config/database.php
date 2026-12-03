<?php

use Illuminate\Support\Str;

$isLocalEnv = env('APP_ENV', 'production') === 'local';
$isVercel = filter_var(env('VERCEL', false), FILTER_VALIDATE_BOOLEAN);

// Transaction-mode poolers (Supabase Supavisor / pgbouncer port 6543) do not
// keep server-side prepared statements between transactions. Emulating them
// keeps PDO compatible with the pooler without changing application code.
$isPooled = filter_var(env('DB_POOLED', (string) env('DB_PORT') === '6543'), FILTER_VALIDATE_BOOLEAN);
$directHost = env('DB_DIRECT_HOST');
$hasDirectEndpoint = is_string($directHost) && trim($directHost) !== '';
$emulatePrepares = env('DB_EMULATE_PREPARES');
$emulatePrepares = $emulatePrepares === null
    ? $isPooled
    : filter_var($emulatePrepares, FILTER_VALIDATE_BOOLEAN);

// Persistent PDO connections only reuse a connection inside one PHP process.
// They are unsafe on serverless platforms because a frozen instance can hand a
// connection with unfinished transaction state to the next invocation.
$usePersistentConnection = $isLocalEnv
    && ! $isVercel
    && filter_var(env('DB_PERSISTENT', false), FILTER_VALIDATE_BOOLEAN);

$pgsqlOptions = array_filter([
    PDO::ATTR_PERSISTENT => $usePersistentConnection ?: null,
    PDO::ATTR_EMULATE_PREPARES => $emulatePrepares ? true : null,
    PDO::ATTR_TIMEOUT => (int) env('DB_TIMEOUT', 5),
], static fn (mixed $value): bool => $value !== null);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for database operations. This is
    | the connection which will be utilized unless another connection
    | is explicitly specified when you execute a query / statement.
    |
    */

    'default' => env('DB_CONNECTION', 'pgsql'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Below are all of the database connections defined for your application.
    | An example configuration is provided for each database system which
    | is supported by Laravel. You're free to add / remove connections.
    |
    */

    'connections' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
            'busy_timeout' => null,
            'journal_mode' => null,
            'synchronous' => null,
            'transaction_mode' => 'DEFERRED',
        ],

        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                PDO::MYSQL_ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'mariadb' => [
            'driver' => 'mariadb',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                PDO::MYSQL_ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            'pooled' => $isPooled && $hasDirectEndpoint,
            'direct' => $hasDirectEndpoint ? [
                'host' => $directHost,
                'port' => env('DB_DIRECT_PORT', env('DB_PORT', '5432')),
                'database' => env('DB_DIRECT_DATABASE', env('DB_DATABASE', 'laravel')),
                'username' => env('DB_DIRECT_USERNAME', env('DB_USERNAME', 'root')),
                'password' => env('DB_DIRECT_PASSWORD', env('DB_PASSWORD', '')),
                'sslmode' => env('DB_DIRECT_SSLMODE', env('DB_SSLMODE', 'prefer')),
            ] : null,
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
            'application_name' => env('DB_APPLICATION_NAME', env('APP_NAME', 'laravel')),
            'options' => $pgsqlOptions,
        ],

        // Session/direct connection used by migrations, seeders, and schema
        // commands. DDL, advisory locks, and session settings are not safe to
        // run through a transaction-mode pooler.
        'pgsql_direct' => [
            'driver' => 'pgsql',
            'configured' => $hasDirectEndpoint,
            'pooled' => false,
            'host' => env('DB_DIRECT_HOST', env('DB_HOST', '127.0.0.1')),
            'port' => env('DB_DIRECT_PORT', env('DB_PORT', '5432')),
            'database' => env('DB_DIRECT_DATABASE', env('DB_DATABASE', 'laravel')),
            'username' => env('DB_DIRECT_USERNAME', env('DB_USERNAME', 'root')),
            'password' => env('DB_DIRECT_PASSWORD', env('DB_PASSWORD', '')),
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env('DB_DIRECT_SSLMODE', env('DB_SSLMODE', 'prefer')),
            'application_name' => env('DB_APPLICATION_NAME', env('APP_NAME', 'laravel')),
            'options' => [PDO::ATTR_TIMEOUT => (int) env('DB_TIMEOUT', 5)],
        ],

        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            // 'encrypt' => env('DB_ENCRYPT', 'yes'),
            // 'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE', 'false'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run on the database.
    |
    */

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as Memcached. You may define your connection settings here.
    |
    */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-database-'),
            'persistent' => env('REDIS_PERSISTENT', false),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

    ],

];
