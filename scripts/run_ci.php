<?php
// CLI quality checks only. No live database, broker, API or application credentials.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__);
$mode = $argv[1] ?? 'all';
if ($argc > 2 || !in_array($mode, ['all', 'php-only', 'php-lint', 'js-lint', 'smoke'], true)) {
    fwrite(STDERR, "Usage: php scripts/run_ci.php [all|php-only|php-lint|js-lint|smoke]\n");
    exit(2);
}
if (!function_exists('proc_open')) {
    fwrite(STDERR, "FAIL: proc_open is required for isolated test processes.\n");
    exit(1);
}

function ci_files(string $root, string $extension): array {
    $tree = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
    $filtered = new RecursiveCallbackFilterIterator($tree, static function (SplFileInfo $file): bool {
        if ($file->isLink()) return false;
        if ($file->isDir()) return !in_array($file->getFilename(), ['.git', 'vendor', 'node_modules'], true);
        return true;
    });
    $paths = [];
    foreach (new RecursiveIteratorIterator($filtered) as $file) {
        if ($file->isFile() && strtolower($file->getExtension()) === $extension) {
            $paths[] = substr($file->getPathname(), strlen($root) + 1);
        }
    }
    sort($paths, SORT_STRING);
    return $paths;
}

function ci_run(array $command, string $root): bool {
    // Array form avoids shell interpolation and works with Windows paths with spaces.
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $root);
    if (!is_resource($process)) return false;
    fclose($pipes[0]);
    echo stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    return proc_close($process) === 0;
}

function ci_group(string $label, array $files, callable $command, string $root): bool {
    echo PHP_EOL . '=== ' . $label . ' ===' . PHP_EOL;
    if (!$files) { fwrite(STDERR, "FAIL: no files found for $label\n"); return false; }
    $passed = 0;
    foreach ($files as $file) {
        echo 'Checking ' . $file . PHP_EOL;
        if (ci_run($command($file), $root)) {
            $passed++;
        } else {
            fwrite(STDERR, 'FAIL: ' . $file . PHP_EOL);
        }
    }
    echo "$label: $passed/" . count($files) . ' passed' . PHP_EOL;
    return $passed === count($files);
}

$ok = true;
try {
    if (in_array($mode, ['all', 'php-only', 'php-lint'], true)) {
        $ok = ci_group('PHP syntax', ci_files($root, 'php'), fn($file) => [PHP_BINARY, '-l', $file], $root) && $ok;
    }
    if (in_array($mode, ['all', 'js-lint'], true)) {
        if (!ci_run(['node', '--version'], $root)) {
            fwrite(STDERR, "FAIL: Node.js is required for JavaScript syntax checks. Use php-only for the local PHP checks.\n");
            $ok = false;
        } else {
            $ok = ci_group('JavaScript syntax', ci_files($root, 'js'), fn($file) => ['node', '--check', $file], $root) && $ok;
        }
    }
    if (in_array($mode, ['all', 'php-only', 'smoke'], true)) {
        // Each suite runs in its own PHP process (separate session, functions and globals).
        $required = ['auth', 'order', 'jwt', 'events', 'broker', 'fx'];
        $files = [];
        foreach ($required as $suite) {
            $path = 'tests' . DIRECTORY_SEPARATOR . $suite . '_smoke.php';
            if (!is_file($root . DIRECTORY_SEPARATOR . $path)) {
                fwrite(STDERR, "FAIL: missing required suite $path\n");
                $ok = false;
            } else {
                $files[] = $path;
            }
        }
        // Future smoke suites are included automatically; live tests remain excluded.
        foreach (glob($root . '/tests/*_smoke.php') ?: [] as $file) {
            $relative = 'tests' . DIRECTORY_SEPARATOR . basename($file);
            if (!in_array($relative, $files, true)) $files[] = $relative;
        }
        $ok = ci_group('Smoke suites', $files, fn($file) => [PHP_BINARY, $file], $root) && $ok;
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL: ' . $error->getMessage() . PHP_EOL);
    $ok = false;
}
if ($mode === 'php-only') echo PHP_EOL . 'JavaScript checks not requested; GitHub CI runs them separately.' . PHP_EOL;
echo PHP_EOL . ($ok ? 'ALL REQUESTED CI CHECKS PASSED' : 'CI CHECKS FAILED') . PHP_EOL;
exit($ok ? 0 : 1);
