<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;

$root = dirname(__DIR__, 2);

if (($argv[1] ?? '') === '--generate-cache') {
    require $root.'/vendor/autoload.php';
    $app = new Application(getcwd());
    (new LoadEnvironmentVariables)->bootstrap($app);

    $config = [];
    foreach (['app', 'cache', 'database', 'store'] as $name) {
        $config[$name] = require $root."/config/$name.php";
    }
    file_put_contents('bootstrap/cache/config.php', '<?php return '.var_export($config, true).';');

    exit;
}

$deploy = file_get_contents($root.'/deploy.sh');
if (! preg_match("/<<'PHP'\R(.*?)\RPHP\R/s", $deploy, $matches)) {
    throw new RuntimeException('Verificador PHP do deploy não encontrado.');
}

$fixtures = sys_get_temp_dir().'/apratas-deploy-env-'.bin2hex(random_bytes(8));
mkdir($fixtures, 0700);
mkdir($fixtures.'/vendor', 0700);
mkdir($fixtures.'/bootstrap/cache', 0700, true);
file_put_contents($fixtures.'/vendor/autoload.php', '<?php require '.var_export($root.'/vendor/autoload.php', true).';');
file_put_contents($fixtures.'/inspect.php', $matches[1]);

$run = static function (array $arguments) use ($fixtures): array {
    $process = proc_open([PHP_BINARY, ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $fixtures, []);
    if (! is_resource($process)) {
        throw new RuntimeException('Não foi possível iniciar o PHP de teste.');
    }

    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($process), $output, $errors];
};

$base = <<<'ENV'
APP_ENV=production
APP_KEY=fixture-app-key
DB_CONNECTION=mysql
DB_DATABASE=apratas925
DB_USERNAME=fixture-user
DB_PASSWORD=fixture-password
ENV;

try {
    $cases = [
        'defaults do Laravel' => ['', null, null],
        'cache database sem tabela de locks explícita' => ['CACHE_STORE=database', null, null],
        'tabela e conexão de locks explícitas' => ["CACHE_STORE=database\nDB_CACHE_LOCK_TABLE=cache_locks\nDB_CACHE_LOCK_CONNECTION=mysql", 'cache_locks', null],
        'nulo explícito' => ["DB_CACHE_LOCK_TABLE=(null)\nDB_URL=null\nDB_SOCKET=(null)\nAPP_DEBUG=(false)", null, null],
        'cache em arquivo' => ['CACHE_STORE=file', null, null],
        'tabela vazia' => ['DB_CACHE_LOCK_TABLE=', '', 'DB_CACHE_LOCK_TABLE'],
        'tabela incompatível' => ['DB_CACHE_LOCK_TABLE=shared_locks', 'shared_locks', 'DB_CACHE_LOCK_TABLE'],
        'conexão incompatível' => ['DB_CACHE_LOCK_CONNECTION=shared_mysql', null, 'DB_CACHE_LOCK_CONNECTION'],
        'depuração interpretada como ativa pelo Laravel' => ['APP_DEBUG=off', null, 'APP_DEBUG'],
        'cache antigo com tabela incompatível' => ['', null, 'O cache de configuração precisa indicar a tabela cache_locks'],
        'cache antigo com outro destino' => ['', null, 'O cache e seus locks precisam usar a conexão MySQL dedicada'],
        'cache antigo com credencial divergente' => ['', null, 'diverge do .env em DB_PASSWORD'],
    ];

    foreach ($cases as $name => [$extra, $realLockTable, $expectedFailure]) {
        $cacheFile = $fixtures.'/bootstrap/cache/config.php';
        if (is_file($cacheFile)) {
            unlink($cacheFile);
        }
        file_put_contents($fixtures.'/.env', "$base\n$extra\n");
        [$status] = $run([__FILE__, '--generate-cache']);
        if ($status !== 0) {
            throw new RuntimeException("Falha ao gerar configuração Laravel em $name.");
        }
        $cache = require $cacheFile;
        if ($cache['cache']['stores']['database']['lock_table'] !== $realLockTable) {
            throw new RuntimeException("Valor de lock_table inesperado em $name.");
        }
        if (str_starts_with($name, 'cache antigo')) {
            match ($name) {
                'cache antigo com tabela incompatível' => $cache['cache']['stores']['database']['lock_table'] = 'shared_locks',
                'cache antigo com outro destino' => $cache['cache']['stores']['database']['lock_connection'] = 'shared_mysql',
                'cache antigo com credencial divergente' => $cache['database']['connections']['mysql']['password'] = 'fixture-old-password',
            };
            file_put_contents($cacheFile, '<?php return '.var_export($cache, true).';');
        }

        // The options branch verifies the full cached configuration before returning, without opening PDO.
        [$status, $output, $errors] = $run(['inspect.php', 'mysql-options']);
        $passed = $expectedFailure === null
            ? $status === 0 && str_starts_with($output, "[client]\n")
            : $status === 42 && str_contains($output, $expectedFailure) && ! str_contains($output, 'fixture-');
        if (! $passed || $errors !== '') {
            throw new RuntimeException("Verificação do deploy falhou em $name.");
        }
        echo "PASS: $name\n";
    }
} finally {
    foreach (['.env', 'inspect.php', 'vendor/autoload.php', 'bootstrap/cache/config.php'] as $file) {
        if (is_file($fixtures.'/'.$file)) {
            unlink($fixtures.'/'.$file);
        }
    }
    foreach (['vendor', 'bootstrap/cache', 'bootstrap'] as $dir) {
        rmdir($fixtures.'/'.$dir);
    }
    rmdir($fixtures);
}
