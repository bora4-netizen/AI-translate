<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class HealthController extends ApiController
{
    public function __construct(protected SettingsService $settings) {}

    public function index(): JsonResponse
    {
        $checks = [];
        $degraded = false;

        // Database
        $t0 = microtime(true);
        $db = ['ok' => false, 'latency_ms' => null, 'driver' => config('database.default')];
        try {
            DB::select('select 1');
            $db['ok'] = true;
            $db['latency_ms'] = round((microtime(true) - $t0) * 1000, 2);
        } catch (\Throwable $e) {
            $db['error'] = 'Database connection failed.';
            $degraded = true;
        }
        $checks['database'] = $db;

        // Cache
        $t0 = microtime(true);
        $cache = ['ok' => false, 'latency_ms' => null, 'store' => config('cache.default')];
        try {
            $key = 'health:admin:'.Str::random(8);
            Cache::put($key, 'ok', 10);
            $cache['ok'] = Cache::get($key) === 'ok';
            Cache::forget($key);
            $cache['latency_ms'] = round((microtime(true) - $t0) * 1000, 2);
        } catch (\Throwable $e) {
            $cache['error'] = 'Cache store unavailable.';
        }
        if (! $cache['ok']) {
            $degraded = true;
        }
        $checks['cache'] = $cache;

        // Private storage
        $storage = ['ok' => false, 'disk' => config('linguaai.storage.disk', 'private'), 'writable' => false];
        try {
            $disk = Storage::disk(config('linguaai.storage.disk', 'private'));
            $probe = '.health-'.Str::random(8);
            $disk->put($probe, 'ok');
            $storage['writable'] = $disk->get($probe) === 'ok';
            $disk->delete($probe);
            $storage['ok'] = $storage['writable'];
        } catch (\Throwable $e) {
            $storage['error'] = 'Storage disk is not writable.';
        }
        if (! $storage['ok']) {
            $degraded = true;
        }
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());
        if ($free !== false && $total !== false && $total > 0) {
            $storage['free_gb'] = round($free / 1073741824, 2);
            $storage['total_gb'] = round($total / 1073741824, 2);
            $storage['used_percent'] = round((1 - $free / $total) * 100, 1);
        }
        $checks['storage'] = $storage;

        // Queue
        $queue = ['connection' => config('queue.default'), 'documents_queue' => config('linguaai.documents.queue', 'documents'), 'size' => null, 'failed_jobs' => null];
        try {
            $queue['size'] = Queue::size(config('linguaai.documents.queue', 'documents'));
        } catch (\Throwable $e) {
            $queue['size_error'] = 'Queue size unavailable.';
        }
        try {
            $queue['failed_jobs'] = DB::table('failed_jobs')->count();
        } catch (\Throwable $e) {
            $queue['failed_jobs'] = null;
        }
        $checks['queue'] = $queue;

        // AI providers
        $providers = $this->settings->providerStatus();
        $localHealth = $this->settings->localHealth();
        $checks['providers'] = [
            'local_configured' => $providers['local']['configured'],
            'local_enabled' => $providers['local']['enabled'],
            'local_models' => $localHealth['models'] ?? [],
            'openai_configured' => $providers['openai']['configured'],
            'openai_enabled' => $providers['openai']['enabled'],
            'google_configured' => $providers['google']['configured'],
            'google_enabled' => $providers['google']['enabled'],
            'order' => $providers['order'],
            'capabilities' => $this->settings->capabilities(),
        ];

        // Security scanners
        $scannerMode = (string) $this->settings->security('malware_scanner', 'builtin');
        $security = ['malware_scanner' => $scannerMode, 'clamav_reachable' => null, 'strong_passwords' => (bool) $this->settings->security('require_strong_passwords', true)];
        if ($scannerMode === 'clamav') {
            $host = (string) $this->settings->security('clamav_host', '127.0.0.1');
            $port = (int) $this->settings->security('clamav_port', 3310);
            $conn = @fsockopen($host, $port, $errno, $errstr, 2);
            $security['clamav_reachable'] = is_resource($conn);

            if (is_resource($conn)) {
                fclose($conn);
            }
        }
        $checks['security'] = $security;

        // System binaries & fonts
        $pdftoppm = false;
        try {
            $pdftoppm = Process::timeout(5)->run(['which', 'pdftoppm'])->successful();
        } catch (\Throwable) {
        }

        $checks['documents'] = [
            'pdftoppm_available' => $pdftoppm,
            'khmer_pdf_font' => is_file(resource_path('fonts/NotoSansKhmer-Regular.ttf')),
            'thai_pdf_font' => is_file(resource_path('fonts/NotoSansThai-Regular.ttf')),
        ];

        $checks['runtime'] = [
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'environment' => app()->environment(),
            'debug' => (bool) config('app.debug'),
            'timezone' => config('app.timezone'),
            'queue_worker_hint' => 'Ensure `php artisan queue:work --queue='.config('linguaai.documents.queue', 'documents').',default` is running.',
        ];

        return $this->ok([
            'status' => $degraded ? 'degraded' : 'ok',
            'checks' => $checks,
            'time' => now()->toIso8601String(),
        ]);
    }
}
