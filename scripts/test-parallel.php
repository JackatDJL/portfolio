<?php

/**
 * Runs PHPUnit in parallel. Several tests edit content, globals and storage in
 * place, so every worker gets its own disposable copy of the checkout.
 *
 * Requires Linux with GNU cp.
 *
 * Usage: php scripts/test-parallel.php [--workers=N] [test files...]
 */

use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';

const TESTS_PER_JOB = 6;

$root = dirname(__DIR__);
$workers = 4;
$files = [];
foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--workers=([1-9]\d*)$/', $argument, $match)) {
        $workers = (int) $match[1];
    } elseif (! str_starts_with($argument, '-') && is_file($root.'/'.$argument)) {
        $files[] = $argument;
    } else {
        fwrite(STDERR, "Unknown option or missing test file: {$argument}\n");
        exit(2);
    }
}

// PHPUnit's own listing is the source of truth for what has to run.
$list = new Process([PHP_BINARY, 'vendor/bin/phpunit', '--list-tests', ...$files], $root, null, null, 120);
$list->mustRun();
preg_match_all('/^ - ([\w\\\\]+)::(\w+)(.*)$/m', $list->getOutput(), $listed, PREG_SET_ORDER);
$classes = [];
foreach ($listed as [, $class, $method]) {
    $classes[$class][$method] = ($classes[$class][$method] ?? 0) + 1;
}
if ($classes === []) {
    fwrite(STDERR, "PHPUnit listed no tests.\n");
    exit(2);
}

$jobs = [];
foreach ($classes as $class => $methods) {
    $file = lcfirst(str_replace('\\', '/', $class)).'.php';
    foreach (array_chunk($methods, TESTS_PER_JOB, true) as $chunk) {
        $jobs[] = ['file' => $file, 'class' => $class, 'methods' => array_keys($chunk), 'expected' => array_sum($chunk), 'size' => count($methods)];
    }
}
// Start the classes with the most tests first so that none of them is left for the end.
usort($jobs, fn (array $a, array $b): int => $b['size'] <=> $a['size']);
$workers = min($workers, count($jobs));

// Not in /tmp: it is often a RAM disk, where the copies could not be reflinks.
$cache = getenv('XDG_CACHE_HOME') ?: (getenv('HOME') ?: sys_get_temp_dir()).'/.cache';
$temporary = $cache.'/jack-homepage/parallel-tests/'.bin2hex(random_bytes(6));
mkdir($temporary, 0700, true);
$copies = $running = [];
$cleanup = static function () use ($temporary, &$copies, &$running): void {
    // Children would otherwise keep writing into the directories being removed.
    foreach ([...$copies, ...array_column($running, 'process')] as $process) {
        $process->stop(2);
    }
    if ((new Process(['rm', '-rf', '--', $temporary], null, null, null, 120))->run() !== 0) {
        fwrite(STDERR, "Could not remove {$temporary}\n");
    }
};
register_shutdown_function($cleanup);
if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    foreach ([SIGINT, SIGTERM] as $signal) {
        pcntl_signal($signal, static fn () => exit(130));
    }
}

$entries = array_values(array_diff(scandir($root), ['.', '..', '.git', 'node_modules']));
for ($worker = 0; $worker < $workers; $worker++) {
    mkdir($copy = $temporary.'/'.$worker);
    // Reflinks make this nearly free on btrfs and XFS; elsewhere it is a plain copy.
    // cp runs without a shell or find around it, so that cleanup can stop it directly.
    $copies[$worker] = new Process(['cp', '-a', '--reflink=auto', '-t', $copy, '--', ...$entries], $root, null, null, 300);
    $copies[$worker]->start();
}
foreach ($copies as $process) {
    $process->wait();
    if (! $process->isSuccessful()) {
        fwrite(STDERR, $process->getErrorOutput());
        exit(2);
    }
}
// A cached configuration would override the testing environment from phpunit.xml.
foreach (array_keys($copies) as $worker) {
    @unlink($temporary.'/'.$worker.'/bootstrap/cache/config.php');
}

$started = microtime(true);
$total = array_sum(array_column($jobs, 'expected'));
$ran = $failedJobs = $finished = 0;
$count = count($jobs);
while ($jobs !== [] || $running !== []) {
    for ($worker = 0; $worker < $workers && $jobs !== []; $worker++) {
        if (isset($running[$worker])) {
            continue;
        }
        $job = array_shift($jobs);
        $job['junit'] = $temporary.'/junit-'.$worker.'.xml';
        @unlink($job['junit']);
        $job['process'] = new Process([
            PHP_BINARY, 'vendor/bin/phpunit', '--no-progress', '--colors=never', '--log-junit', $job['junit'],
            '--filter', '/::('.implode('|', $job['methods']).')( with data set .*)?$/', $job['file'],
        ], $temporary.'/'.$worker, null, null, 900);
        // Registered before it starts, so that an interrupt cannot miss it.
        $running[$worker] = $job;
        $job['process']->start();
    }
    foreach ($running as $worker => $job) {
        $job['process']->checkTimeout();
        if ($job['process']->isRunning()) {
            continue;
        }
        unset($running[$worker]);
        $finished++;
        $report = is_file($job['junit']) ? @simplexml_load_file($job['junit']) : false;
        $executed = $report ? count($report->xpath('//testcase')) : 0;
        $ran += $executed;
        $ok = $job['process']->isSuccessful() && $executed === $job['expected'];
        printf("[%d/%d] %s %s (%d tests)\n", $finished, $count, $ok ? 'ok  ' : 'FAIL', $job['class'], $executed);
        if (! $ok) {
            $failedJobs++;
            echo $job['process']->getOutput(), $job['process']->getErrorOutput(), "\n";
        }
    }
    usleep(20000);
}

printf("\n%d of %d tests ran on %d workers in %.1fs, %d of %d jobs failed.\n", $ran, $total, $workers, microtime(true) - $started, $failedJobs, $count);
exit($failedJobs === 0 && $ran === $total ? 0 : 1);
