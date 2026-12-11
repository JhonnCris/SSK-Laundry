<?php

declare(strict_types=1);

/* Standalone disposable-database smoke check; no Laravel or .env is loaded. */
const DATABASE = 'ssk_laundry_concurrency_test';

function connection(): PDO
{
    $user = getenv('SSK_CONCURRENCY_USER');
    $password = getenv('SSK_CONCURRENCY_PASSWORD');
    $approval = getenv('SSK_CONCURRENCY_APPROVAL');
    $server = getenv('SSK_CONCURRENCY_SERVER_ID');
    if (! $user || $password === false || ! $server || ! is_string($approval) || ! preg_match('/\A[a-f0-9]{64}\z/', $approval)) {
        throw new RuntimeException('Set the disposable database user, password, verified server hostname, and 64-character approval token.');
    }
    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname='.DATABASE.';charset=utf8mb4', $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== DATABASE) {
        throw new RuntimeException('Unexpected selected database.');
    }
    if (! hash_equals((string) $server, (string) $pdo->query('SELECT @@hostname')->fetchColumn())) {
        throw new RuntimeException('Database server hostname does not match the independently verified local server.');
    }
    $rows = $pdo->query('SELECT approval_hash FROM concurrency_harness_authorization')->fetchAll(PDO::FETCH_COLUMN);
    if (count($rows) !== 1 || ! hash_equals((string) $rows[0], hash('sha256', $approval))) {
        throw new RuntimeException('Disposable database authorization marker missing or invalid.');
    }

    return $pdo;
}

try {
    if (($argv[1] ?? '') === '--worker') {
        $run = $argv[2] ?? '';
        $worker = $argv[3] ?? '';
        if (! preg_match('/\A[a-f0-9]{24}\z/', $run) || ! in_array($worker, ['a', 'b'], true)) {
            throw new RuntimeException('Invalid worker parameters.');
        }
        $db = connection();
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ssk_concurrency_'.$run;
        if (! is_dir($dir) || ! file_put_contents($dir.DIRECTORY_SEPARATOR.$worker.'.ready', 'ready')) {
            throw new RuntimeException('Worker barrier unavailable.');
        }
        $deadline = microtime(true) + 20;
        while (! is_file($dir.DIRECTORY_SEPARATOR.'go')) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Worker barrier timed out.');
            }
            usleep(20000);
        }
        $table = 'ssk_concurrency_'.$run;
        $db->beginTransaction();
        $started = microtime(true);
        $count = $db->exec("UPDATE `{$table}` SET quantity = quantity - 1 WHERE id = 1 AND quantity > 0");
        usleep(1000000);
        $db->commit();
        file_put_contents($dir.DIRECTORY_SEPARATOR.$worker.'.result', json_encode(['affected' => $count, 'started' => $started, 'ended' => microtime(true)], JSON_THROW_ON_ERROR));
        exit(0);
    }

    if (($argv[1] ?? '') !== '--run' || getenv('SSK_CONCURRENCY_CONFIRM_WRITES') !== 'DISPOSABLE_ONLY') {
        throw new RuntimeException('Use --run with explicit SSK_CONCURRENCY_CONFIRM_WRITES=DISPOSABLE_ONLY.');
    }
    $db = connection();
    $run = bin2hex(random_bytes(12));
    $table = 'ssk_concurrency_'.$run;
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.$table;
    if (! mkdir($dir, 0700)) {
        throw new RuntimeException('Cannot create private barrier directory.');
    }
    $db->exec("CREATE TABLE `{$table}` (id INT PRIMARY KEY, quantity INT NOT NULL) ENGINE=InnoDB");
    echo "Disposable synthetic table: {$table}\nBarrier evidence directory: {$dir}\n";
    $db->exec("INSERT INTO `{$table}` (id, quantity) VALUES (1, 1)");
    $workers = [];
    foreach (['a', 'b'] as $worker) {
        $process = proc_open([PHP_BINARY, __FILE__, '--worker', $run, $worker], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (! is_resource($process)) {
            throw new RuntimeException('Unable to start independent worker.');
        }
        fclose($pipes[0]);
        $workers[] = [$process, $pipes];
    }
    $deadline = microtime(true) + 20;
    while (! is_file($dir.DIRECTORY_SEPARATOR.'a.ready') || ! is_file($dir.DIRECTORY_SEPARATOR.'b.ready')) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Workers did not reach the barrier.');
        }
        usleep(20000);
    }
    file_put_contents($dir.DIRECTORY_SEPARATOR.'go', 'go');
    foreach ($workers as [$process, $pipes]) {
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) {
            throw new RuntimeException('A worker failed; inspect the disposable database before cleanup.');
        }
    }
    $a = json_decode(file_get_contents($dir.DIRECTORY_SEPARATOR.'a.result'), true, flags: JSON_THROW_ON_ERROR);
    $b = json_decode(file_get_contents($dir.DIRECTORY_SEPARATOR.'b.result'), true, flags: JSON_THROW_ON_ERROR);
    $results = [(int) $a['affected'], (int) $b['affected']];
    sort($results);
    $remaining = (int) $db->query("SELECT quantity FROM `{$table}` WHERE id = 1")->fetchColumn();
    if ($results !== [0, 1] || $remaining !== 0 || $a['started'] >= $b['ended'] || $b['started'] >= $a['ended']) {
        throw new RuntimeException('Concurrent stock decrement invariant failed.');
    }
    echo "PASS independent SQL connections: one decrement, zero remaining.\n";
    echo "Synthetic table retained for explicit review and cleanup: {$table}\n";
    echo "Barrier evidence directory: {$dir}\n";
    echo "This does not test Laravel endpoints or the 13 requested scenarios.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'FAIL: '.($exception instanceof PDOException ? 'database connection or query failed; verify the disposable target and permissions.' : $exception->getMessage())."\n");
    exit(1);
}
