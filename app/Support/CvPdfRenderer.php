<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Statamic\Contracts\Entries\Entry;
use Statamic\Facades\GlobalSet;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

class CvPdfRenderer
{
    private const CACHE_MAX_AGE = 2592000;

    /** Matches the lifetime of the temporary CV grant embedded in the PDF. */
    private const APPLICATION_CACHE_MAX_AGE = 900;

    /** @var array<string, string> */
    private static array $engineVersions = [];

    public function __construct(private readonly CvViewModel $viewModel) {}

    public function render(?string $profileSlug = null, bool $authorized = false, ?string $capabilityToken = null): string
    {
        $cv = $this->viewModel->make($profileSlug, $authorized, $capabilityToken);
        if ($authorized) {
            return $this->renderAuthorized($cv);
        }

        $tex = view('latex.cv', compact('cv'))->render();

        return $this->cachedPublicPdf($cv, $tex);
    }

    private function renderAuthorized(array $cv): string
    {
        $settings = GlobalSet::find('cv')?->inDefaultSite();
        if (! $settings || ! filter_var($settings->value('private_cv_signature_enabled', false), FILTER_VALIDATE_BOOLEAN)) {
            return $this->compile(view('latex.cv', compact('cv'))->render(), operation: 'private_cv');
        }

        $root = rtrim((string) config('applications.work_path'), DIRECTORY_SEPARATOR);
        if ($root === '' || $root === DIRECTORY_SEPARATOR || is_link($root)) {
            throw new RuntimeException('Could not create the private CV signature work directory.');
        }
        if (! is_dir($root) && ! @mkdir($root, 0700, true) && ! is_dir($root)) {
            throw new RuntimeException('Could not create the private CV signature work directory.');
        }
        chmod($root, 0700);
        $work = $root.'/cv-signature-'.bin2hex(random_bytes(12));
        if (! @mkdir($work, 0700)) {
            throw new RuntimeException('Could not create the private CV signature work directory.');
        }

        try {
            $typed = $settings->value('private_cv_signature_mode', 'handwritten') === 'typed';
            $source = $typed ? null : app(PrivateHandwrittenSignature::class)->materialize($work.'/signature.png');
            if (! $typed && ! $source) {
                return $this->compile(view('latex.cv', compact('cv'))->render(), operation: 'private_cv');
            }

            $date = trim((string) ($cv['print']['date'] ?? ''));
            $cv['signature_image'] = $source['path'] ?? null;
            $cv['signature_text'] = $typed ? $cv['name'] : null;
            $cv['signature_digest'] = $source['sha256'] ?? null;
            $cv['signature_width_mm'] = max(30, min(75, (int) ($settings->value('private_cv_signature_width_mm') ?? 46)));
            $cv['signature_baseline_mm'] = max(-3, min(3, (int) $settings->value('private_cv_signature_baseline_mm', 0)));
            $cv['signature_alignment'] = in_array($settings->value('private_cv_signature_alignment', 'left'), ['left', 'center', 'right'], true)
                ? $settings->value('private_cv_signature_alignment', 'left')
                : 'left';
            $cv['signed_by'] = (string) ($cv['name'] ?? '');
            $cv['signed_place'] = trim((string) ($cv['print']['place'] ?? '')) ?: trim((string) ($cv['location'] ?? ''));
            $cv['signed_date'] = $date !== '' ? $date : Carbon::now()->locale('de')->translatedFormat('j. F Y');

            return $this->compile(view('latex.cv', compact('cv'))->render(), operation: 'private_cv');
        } finally {
            foreach (glob($work.'/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($work);
        }
    }

    public function renderApplication(Entry $application): string
    {
        $work = config('applications.work_path').'/cv-'.bin2hex(random_bytes(12));
        if (! is_dir($work) && ! mkdir($work, 0700, true) && ! is_dir($work)) {
            throw new RuntimeException('Could not create a private application CV work directory.');
        }
        chmod($work, 0700);
        try {
            $settings = ApplicationData::group($application, 'signature');
            $signature = ($settings['mode'] ?? 'none') === 'handwritten'
                ? app(PrivateHandwrittenSignature::class)->materialize($work.'/signature.png')
                : null;
            $cv = $this->viewModel->forApplication($application, $signature);

            return app(PdfCompilerControl::class)->withCacheReadLock(
                fn (): string => $this->cachedApplicationPdf($application, $cv),
            );
        } finally {
            foreach (glob($work.'/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($work);
        }
    }

    /** Returns a disposable copy; callers delete the file after sending it. */
    private function cachedApplicationPdf(Entry $application, array $cv): string
    {
        $tex = view('latex.cv', compact('cv'))->render();
        $stableTex = $tex;
        $stableCv = $cv;
        if (is_string($cv['signature_image'] ?? null)) {
            // The work path is random; signature_digest covers the image bytes.
            $stableTex = str_replace($cv['signature_image'], '__PRIVATE_HANDWRITTEN_SIGNATURE__', $tex);
            $stableCv['signature_image'] = null;
        }
        // The source includes the temporary grant, so a rotated grant always misses.
        $key = hash_hmac('sha256', $this->publicCacheKey($stableCv, $stableTex), (string) config('app.key'));

        $directory = config('applications.cache_path').'/'.hash('sha256', (string) $application->id()).'/cv';
        $this->ensurePrivateDirectory(dirname($directory));
        $this->ensurePrivateDirectory($directory);
        $cached = $directory.'/'.$key.'.pdf';
        $lock = fopen($directory.'/cv.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Could not open the application CV cache lock.');
        }
        chmod($directory.'/cv.lock', 0600);

        try {
            if (! flock($lock, LOCK_EX)) {
                throw new RuntimeException('Could not acquire the application CV cache lock.');
            }
            foreach (glob($directory.'/*.pdf') ?: [] as $pdf) {
                if ((filemtime($pdf) ?: 0) <= time() - self::APPLICATION_CACHE_MAX_AGE) {
                    @unlink($pdf);
                }
            }
            if (! $this->isPdf($cached)) {
                $compiled = $this->compile($tex, operation: 'application_cv');
                if (! rename($compiled, $cached)) {
                    @unlink($compiled);
                    throw new RuntimeException('Could not publish the application CV cache file.');
                }
            }

            $output = config('cv.private_pdf_root', storage_path('app/private')).'/cv-pdf';
            $this->ensurePrivateDirectory($output);
            $copy = $output.'/'.bin2hex(random_bytes(16)).'.pdf';
            if (! copy($cached, $copy)) {
                @unlink($copy);
                throw new RuntimeException('Could not copy the cached application CV.');
            }
            chmod($copy, 0600);

            return $copy;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function renderViewModel(array $cv, ?float $deadline = null): string
    {
        return $this->compile(view('latex.cv', compact('cv'))->render(), deadline: $deadline, operation: 'application_cv');
    }

    public function recompilePublic(?string $profileSlug = null): void
    {
        $cv = $this->viewModel->make($profileSlug);
        $tex = view('latex.cv', compact('cv'))->render();
        $this->cachedPublicPdf($cv, $tex, forceRecompile: true);
    }

    public function fingerprint(array $cv): string
    {
        return $this->publicCacheKey($cv, view('latex.cv', compact('cv'))->render());
    }

    private function cachedPublicPdf(array $cv, string $tex, bool $forceRecompile = false): string
    {
        return app(PdfCompilerControl::class)->withCacheReadLock(
            fn (): string => $this->cachedPublicPdfLocked($cv, $tex, $forceRecompile),
        );
    }

    private function cachedPublicPdfLocked(array $cv, string $tex, bool $forceRecompile): string
    {
        $directory = (string) config('pdf-compiler.public_cv_cache_path');
        $this->ensurePrivateDirectory($directory);
        $key = $this->publicCacheKey($cv, $tex);
        $cached = $directory.'/'.$key.'.pdf';
        $lockPath = $directory.'/'.$key.'.lock';
        $lock = fopen($lockPath, 'c');

        if ($lock === false) {
            throw new RuntimeException('Could not open the public CV PDF cache lock.');
        }

        chmod($lockPath, 0600);

        try {
            if (! flock($lock, LOCK_EX)) {
                throw new RuntimeException('Could not acquire the public CV PDF cache lock.');
            }

            if (! $forceRecompile && $this->isPdf($cached)) {
                $this->removeExpiredPublicPdfs($directory, $cached);

                return $cached;
            }

            if (! $this->isPdf($cached) && is_file($cached)) {
                @unlink($cached);
            }

            $compiled = $this->compile($tex, operation: 'public_cv');
            $temporary = $directory.'/'.$key.'.'.bin2hex(random_bytes(8)).'.tmp';

            try {
                chmod($compiled, 0600);
                if (! rename($compiled, $temporary)) {
                    throw new RuntimeException('Could not stage the public CV PDF cache file.');
                }
                chmod($temporary, 0600);
                if (! rename($temporary, $cached)) {
                    throw new RuntimeException('Could not atomically publish the public CV PDF cache file.');
                }
            } finally {
                @unlink($compiled);
                @unlink($temporary);
            }

            $this->removeExpiredPublicPdfs($directory, $cached);

            return $cached;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Shared LuaLaTeX pipeline for CVs and application letters. Never log source/output. */
    public function compile(string $tex, int $passes = 1, ?float $deadline = null, array $validationMarkers = [], string $operation = 'pdf'): string
    {
        $root = config('cv.private_pdf_root', storage_path('app/private')).'/cv-latex/'.bin2hex(random_bytes(12));
        $reference = bin2hex(random_bytes(6));
        $currentPass = 1;

        try {
            $this->ensurePrivateDirectory($root);
            $texFile = $root.'/cv.tex';
            if (file_put_contents($texFile, $tex, LOCK_EX) === false) {
                throw new RuntimeException('Could not write the private CV source file.');
            }
            chmod($texFile, 0600);

            $binary = $this->lualatex();
            $userHome = str_contains($binary, '/.local/bin/') ? dirname($binary, 3) : (getenv('HOME') ?: null);
            $environment = is_array(getenv()) ? getenv() : [];
            $environment['HOME'] = $userHome;
            $environment['USER'] ??= $userHome ? basename($userHome) : null;
            $process = new Process(
                [$binary, '--no-shell-escape', '--interaction=nonstopmode', '--halt-on-error', '--output-directory='.$root, $texFile],
                base_path(),
                $environment,
            );
            for ($pass = 0; $pass < $passes; $pass++) {
                $currentPass = $pass + 1;
                $remaining = $deadline === null ? (float) config('cv.pdf_timeout', 60) : $deadline - microtime(true);
                if ($remaining <= 0) {
                    throw LatexCompilationFailure::processFailure('compiler_timeout', $currentPass, reference: $reference);
                }
                $process->setTimeout(min((float) config('cv.pdf_timeout', 60), $remaining));
                try {
                    $process->run();
                } catch (ProcessTimedOutException) {
                    throw LatexCompilationFailure::processFailure('compiler_timeout', $currentPass, $process->getExitCode(), $reference);
                } catch (Throwable) {
                    throw LatexCompilationFailure::processFailure('compiler_process_error', $currentPass, $process->getExitCode(), $reference);
                }
                if (! $process->isSuccessful()) {
                    $log = @file_get_contents($root.'/cv.log') ?: '';
                    foreach ($validationMarkers as $marker => $error) {
                        if (str_contains($log, $marker)) {
                            throw ValidationException::withMessages([$error['field'] => $error['message']]);
                        }
                    }
                    throw LatexCompilationFailure::fromCompilerLog($log, $currentPass, $process->getExitCode(), $reference);
                }
            }

            $output = $root.'/cv.pdf';
            if (! $this->isPdf($output)) {
                throw new RuntimeException('LuaLaTeX did not produce a valid PDF.');
            }

            $directory = config('cv.private_pdf_root', storage_path('app/private')).'/cv-pdf';
            $this->ensurePrivateDirectory($directory);
            $final = $directory.'/'.bin2hex(random_bytes(16)).'.pdf';
            chmod($output, 0600);
            if (! rename($output, $final)) {
                throw new RuntimeException('Could not save the compiled private CV PDF.');
            }

            return $final;
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (LatexCompilationFailure $failure) {
            app(PdfCompilerControl::class)->record('compiler_failed', [
                'reference' => $failure->reference,
                'operation' => $operation,
                'stage' => 'Compiler',
                'diagnostic' => $failure->diagnosticCode,
                'source_line' => $failure->sourceLine,
                'pass' => $failure->pass,
                'exit_code' => $failure->exitCode,
            ]);
            throw $failure;
        } catch (Throwable $failure) {
            app(PdfCompilerControl::class)->record('compiler_runtime_failed', [
                'reference' => $reference,
                'operation' => $operation,
                'stage' => 'Compiler',
                'failure_class' => $failure::class,
                'pass' => $currentPass,
            ]);
            throw $failure;
        } finally {
            $this->removeTree($root);
        }
    }

    private function publicCacheKey(array $cv, string $tex): string
    {
        $files = [
            base_path('app/Support/CvPdfRenderer.php'),
            base_path('app/Support/CvProfileContentResolver.php'),
            base_path('app/Support/CvViewModel.php'),
            base_path('app/Support/Latex.php'),
            base_path('Dockerfile'),
            base_path('composer.lock'),
            base_path('config/cv.php'),
            base_path('resources/views/latex/cv.blade.php'),
        ];

        $fonts = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
            base_path('resources/fonts'),
            RecursiveDirectoryIterator::SKIP_DOTS,
        ));
        foreach ($fonts as $font) {
            if ($font->isFile()) {
                $files[] = $font->getPathname();
            }
        }

        if (is_string($cv['photo'] ?? null) && $cv['photo'] !== '') {
            $files[] = $cv['photo'];
        }
        if (is_string($cv['signature_image'] ?? null) && $cv['signature_image'] !== '') {
            $files[] = $cv['signature_image'];
        }

        $files = array_values(array_unique($files));
        sort($files, SORT_STRING);
        $fingerprints = [];
        foreach ($files as $file) {
            $fingerprints[base_path() === $file ? '.' : ltrim(str_replace(base_path(), '', $file), '/')] = is_file($file)
                ? hash_file('sha256', $file)
                : null;
        }

        $binary = $this->lualatex();
        $fingerprint = [
            'schema' => 1,
            'profile' => $cv['profile']['slug'] ?? 'public',
            'accent' => $cv['accent'] ?? null,
            'content' => $cv,
            'latex' => $tex,
            'files' => $fingerprints,
            'lualatex' => $binary,
            'lualatex_version' => $this->engineVersion($binary),
            'pdf_timeout' => (int) config('cv.pdf_timeout', 60),
        ];

        return hash('sha256', json_encode(
            $fingerprint,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
        ));
    }

    private function engineVersion(string $binary): string
    {
        if (isset(self::$engineVersions[$binary])) {
            return self::$engineVersions[$binary];
        }

        $process = new Process([$binary, '--version']);
        $process->setTimeout(5);
        $process->run();
        self::$engineVersions[$binary] = $process->isSuccessful()
            ? trim($process->getOutput())
            : 'unknown';

        return self::$engineVersions[$binary];
    }

    private function removeExpiredPublicPdfs(string $directory, string $current): void
    {
        $expiredBefore = time() - self::CACHE_MAX_AGE;

        foreach (glob($directory.'/*.pdf') ?: [] as $pdf) {
            if ($pdf === $current || (filemtime($pdf) ?: time()) >= $expiredBefore) {
                continue;
            }

            $lockPath = substr($pdf, 0, -4).'.lock';
            $lock = fopen($lockPath, 'c');
            if ($lock === false) {
                continue;
            }

            if (flock($lock, LOCK_EX | LOCK_NB)) {
                if ((filemtime($pdf) ?: time()) < $expiredBefore) {
                    @unlink($pdf);
                }
                flock($lock, LOCK_UN);
            }

            fclose($lock);
        }
    }

    private function isPdf(string $path): bool
    {
        return is_file($path) && file_get_contents($path, false, null, 0, 5) === '%PDF-';
    }

    private function ensurePrivateDirectory(string $path): void
    {
        if (! is_dir($path) && ! @mkdir($path, 0700, true) && ! is_dir($path)) {
            throw new RuntimeException('Could not create a private CV PDF directory.');
        }

        chmod($path, 0700);
    }

    private function removeTree(string $path): void
    {
        if (is_link($path)) {
            @unlink($path);

            return;
        }

        if (! is_dir($path)) {
            @unlink($path);

            return;
        }

        foreach (glob($path.'/*') ?: [] as $child) {
            $this->removeTree($child);
        }

        @rmdir($path);
    }

    private function lualatex(): string
    {
        $configured = (string) config('cv.lualatex', 'lualatex');
        if (str_contains($configured, '/') && is_executable($configured)) {
            return $configured;
        }

        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
            $candidate = rtrim($directory, '/').'/'.$configured;
            if (is_executable($candidate)) {
                return $candidate;
            }
        }

        return $configured;
    }
}
