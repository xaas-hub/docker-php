<?php

declare(strict_types=1);

/**
 * Sizing check run by docker-php-check inside a PHP-FPM worker: OPcache, APCu
 * and the realpath cache live in the workers, and the CLI would only see its
 * own, empty copies.
 *
 * FastCGI params set by docker-php-check:
 *   CHECK_FORMAT           text or json
 *   CHECK_ROOTS            colon-separated directories where PHP files are
 *                          counted and WordPress installations looked for
 *   CHECK_STATUS_FILE      the pool status page (json&full), empty if unread
 *   CHECK_PM               pm of the www pool, from php-fpm -tt
 *   CHECK_PM_MAX_CHILDREN  pm.max_children of the www pool, from php-fpm -tt
 *
 * The suggestions are hints from what the container has seen since it
 * started: they mean little before the site has served real traffic for a
 * while. The result goes back in the X-Docker-Php-Check header, since FastCGI
 * has no exit status: 0 nothing to do, 1 a warning or a value to raise.
 */

const MB = 1048576;

// Headroom applied on top of the measured values.
const KEYS_HEADROOM = 1.2;
const MEMORY_HEADROOM = 1.5;

// Measurements from a container younger than this are flagged as unreliable.
const MIN_UPTIME = 3600;

// Memory a container needs besides the FPM workers and the shared caches: the
// master process, cron jobs, docker exec sessions.
const CONTAINER_BASE_MEMORY = 64 * MB;

if (PHP_SAPI !== 'fpm-fcgi') {
    exit('Run docker-php-check instead: this script must run inside PHP-FPM, not ' . PHP_SAPI . ".\n");
}

function param(string $name): string
{
    return (string) ($_SERVER[$name] ?? '');
}

// "128M", "4096K", "1G", "-1" to bytes; -1 stays -1.
function iniBytes(string|false $value): int
{
    $value = trim((string) $value);
    if ($value === '' || $value === '-1') {
        return (int) $value;
    }

    return (int) $value * match (strtoupper(substr($value, -1))) {
        'G' => 1073741824,
        'M' => MB,
        'K' => 1024,
        default => 1,
    };
}

function roundUp(int|float $value, int $step): int
{
    return (int) (ceil($value / $step) * $step);
}

function mb(int|float $bytes): string
{
    return number_format($bytes / MB, 1) . ' MB';
}

// OPcache rounds max_accelerated_files up to the next prime of this set.
function opcacheSlots(int $value): int
{
    $primes = [223, 463, 983, 1979, 3907, 7963, 16229, 32531, 65407, 130987, 262237, 524521, 1048793];
    foreach ($primes as $prime) {
        if ($prime >= $value) {
            return $prime;
        }
    }

    return end($primes);
}

function readFileQuietly(string $path): ?string
{
    $content = @file_get_contents($path);

    return $content === false ? null : $content;
}

/**
 * "key value" lines (memory.stat, memory.events) to an array.
 *
 * @return array<string, int>|null
 */
function readKeyValues(string $path): ?array
{
    $content = readFileQuietly($path);
    if ($content === null) {
        return null;
    }
    $values = [];
    foreach (explode("\n", trim($content)) as $line) {
        $parts = preg_split('/\s+/', trim($line)) ?: [];
        if (count($parts) === 2) {
            $values[$parts[0]] = (int) $parts[1];
        }
    }

    return $values;
}

function readNumber(string $path): ?int
{
    $content = trim(readFileQuietly($path) ?? '');

    return is_numeric($content) ? (int) $content : null;
}

/**
 * @return array{directive: string, variable: ?string, current: ?int, suggested: ?int, action: string, reason: string}
 */
function suggestion(string $directive, ?string $variable, ?int $current, ?int $suggested, string $reason): array
{
    $action = match (true) {
        $suggested === null, $current === null => 'unknown',
        $suggested > $current => 'raise',
        $suggested < $current => 'lower',
        default => 'keep',
    };

    return [
        'directive' => $directive,
        'variable' => $variable,
        'current' => $current,
        'suggested' => $suggested,
        'action' => $action,
        'reason' => $reason,
    ];
}

/**
 * Counts PHP files and finds WordPress installations in one pass.
 *
 * @param list<string> $roots
 * @param list<string> $warnings
 * @return array{int, list<array{path: string, version: string}>}
 */
function scanRoots(array $roots, array &$warnings): array
{
    $phpFiles = 0;
    $wordpress = [];
    foreach ($roots as $root) {
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY,
                RecursiveIteratorIterator::CATCH_GET_CHILD,
            );
            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $phpFiles++;
                if ($file->getFilename() === 'version.php' && basename($file->getPath()) === 'wp-includes') {
                    $source = readFileQuietly($file->getPathname()) ?? '';
                    if (preg_match('/^\$wp_version\s*=\s*[\'"]([^\'"]+)[\'"]/m', $source, $match)) {
                        $wordpress[] = ['path' => dirname($file->getPath()), 'version' => $match[1]];
                    }
                }
            }
        } catch (UnexpectedValueException) {
            $warnings[] = "cannot scan {$root} (missing, unreadable or outside open_basedir): the PHP file count is underestimated.";
        }
    }

    return [$phpFiles, $wordpress];
}

/**
 * The cgroup the container sees as its own: v2 at the root of /sys/fs/cgroup,
 * v1 under memory/. The peak counts the page cache too, so it overstates
 * what the processes need.
 *
 * @return array<string, string|int|null>|null
 */
function containerMemory(): ?array
{
    if (is_file('/sys/fs/cgroup/memory.max')) {
        $stat = readKeyValues('/sys/fs/cgroup/memory.stat');
        $events = readKeyValues('/sys/fs/cgroup/memory.events');

        return [
            'cgroup' => 'v2',
            // "max" when there is no limit.
            'limit' => readNumber('/sys/fs/cgroup/memory.max'),
            'usage' => readNumber('/sys/fs/cgroup/memory.current'),
            'peak' => readNumber('/sys/fs/cgroup/memory.peak'),
            'anon' => $stat['anon'] ?? null,
            'shmem' => $stat['shmem'] ?? null,
            'oom_kills' => $events['oom_kill'] ?? null,
        ];
    }

    $dir = '/sys/fs/cgroup/memory';
    if (is_file("{$dir}/memory.limit_in_bytes")) {
        $stat = readKeyValues("{$dir}/memory.stat");
        $oom = readKeyValues("{$dir}/memory.oom_control");
        $limit = readNumber("{$dir}/memory.limit_in_bytes");

        return [
            'cgroup' => 'v1',
            // No limit reads as a page-aligned PHP_INT_MAX.
            'limit' => $limit !== null && $limit < PHP_INT_MAX / 2 ? $limit : null,
            'usage' => readNumber("{$dir}/memory.usage_in_bytes"),
            'peak' => readNumber("{$dir}/memory.max_usage_in_bytes"),
            'anon' => $stat['total_rss'] ?? null,
            'shmem' => $stat['total_shmem'] ?? null,
            'oom_kills' => $oom['oom_kill'] ?? null,
        ];
    }

    return null;
}

/**
 * RssAnon of the www workers: their own memory, without the OPcache pages they
 * share. /proc/<pid>/status stays readable when the workers are not dumpable.
 *
 * @return list<int>
 */
function workersMemory(): array
{
    $sizes = [];
    foreach (glob('/proc/[0-9]*/cmdline') ?: [] as $path) {
        if (trim(readFileQuietly($path) ?? '', "\0 ") !== 'php-fpm: pool www') {
            continue;
        }
        $status = readFileQuietly(dirname($path) . '/status') ?? '';
        if (preg_match('/^RssAnon:\s+(\d+) kB/m', $status, $match)) {
            $sizes[] = (int) $match[1] * 1024;
        }
    }

    return $sizes;
}

$warnings = [];
$suggestions = [];
$measurements = [];

// Before the scan below, which could only add to it.
$realpathUsed = realpath_cache_size();

$roots = array_values(array_filter(explode(':', param('CHECK_ROOTS'))));
if ($roots === []) {
    $warnings[] = 'no directory to scan: PHP files are not counted, max_accelerated_files is based on cached keys only.';
}
[$phpFiles, $wordpress] = scanRoots($roots, $warnings);

// --- OPcache -------------------------------------------------------------------

$opcacheShm = 0;
$opcache = function_exists('opcache_get_status') ? opcache_get_status(false) : false;
if ($opcache === false) {
    $warnings[] = 'OPcache is not loaded, disabled, or blocked by opcache.restrict_api.';
} else {
    $stats = $opcache['opcache_statistics'];
    $memory = $opcache['memory_usage'];
    $interned = $opcache['interned_strings_usage'] ?? null;

    $usedKeys = (int) $stats['num_cached_keys'];
    $maxKeys = (int) $stats['max_cached_keys'];
    $internedTotal = (int) ($interned['buffer_size'] ?? 0);
    // The setting, in bytes. Up to PHP 8.0 the hash table of the strings is
    // carved out of it and left out of buffer_size; from 8.1 buffer_size is the
    // whole setting and used_memory counts the table too.
    $internedSetting = (int) ini_get('opcache.interned_strings_buffer') * MB;
    if ($internedSetting === 0) {
        $internedSetting = $internedTotal;
    }
    $internedUsed = (int) ($interned['used_memory'] ?? 0);
    $opcacheShm = (int) ($memory['used_memory'] + $memory['free_memory'] + $memory['wasted_memory']);
    $opcacheUptime = time() - (int) $stats['start_time'];

    if ($opcache['cache_full']) {
        $warnings[] = 'OPcache is full: new scripts are not being cached, the measured values are underestimated.';
    }
    if ($stats['oom_restarts'] > 0) {
        $warnings[] = "OPcache restarted {$stats['oom_restarts']} times for lack of memory.";
    }
    if ($stats['hash_restarts'] > 0) {
        $warnings[] = "OPcache restarted {$stats['hash_restarts']} times for lack of key slots.";
    }
    if ($interned !== null && (int) $interned['free_memory'] === 0) {
        $warnings[] = 'the OPcache interned strings buffer is full.';
    }
    if ($opcacheUptime < MIN_UPTIME) {
        $warnings[] = 'OPcache started less than an hour ago: let the site warm up and run the check again.';
    }

    // Cover every PHP file in the scanned directories, or the keys in use if
    // more, never below the PHP default: fewer slots save next to nothing.
    // Compared in slots, since OPcache rounds the setting up: two values that
    // end up with the same slots are the same setting.
    $recKeys = min(1000000, max(10000, roundUp(max($phpFiles, $usedKeys) * KEYS_HEADROOM, 1000)));
    $suggestion = suggestion(
        'opcache.max_accelerated_files',
        'PHP_INI_OPCACHE__MAX_ACCELERATED_FILES',
        $maxKeys,
        opcacheSlots($recKeys),
        "{$phpFiles} PHP files, {$usedKeys} of {$maxKeys} key slots in use",
    );
    $suggestion['current'] = (int) ini_get('opcache.max_accelerated_files');
    $suggestion['suggested'] = $suggestion['action'] === 'keep' ? $suggestion['current'] : $recKeys;
    $suggestions[] = $suggestion;

    // In MB, at least 8. When the table is left out of the buffer, it takes up
    // to a quarter of the setting, exactly that for a power of two: size for
    // that case, so the suggestion does not depend on the current setting.
    $internedShare = $internedTotal < $internedSetting ? 0.75 : 1;
    $recInterned = max(8, roundUp($internedUsed * MEMORY_HEADROOM / $internedShare / MB, 8));
    $suggestions[] = suggestion(
        'opcache.interned_strings_buffer',
        'PHP_INI_OPCACHE__INTERNED_STRINGS_BUFFER',
        (int) round($internedSetting / MB),
        $recInterned,
        'used ' . mb($internedUsed) . ' of ' . mb($internedTotal)
            . ($internedTotal < $internedSetting ? ' usable (setting ' . mb($internedSetting) . ')' : ''),
    );

    // In MB, at least 128. The used memory includes the whole interned strings
    // buffer: swap its current size for the suggested one.
    $usedWithoutInterned = max(0, (int) $memory['used_memory'] - $internedSetting);
    $recMemory = max(128, roundUp($usedWithoutInterned * MEMORY_HEADROOM / MB + $recInterned, 32));
    $suggestions[] = suggestion(
        'opcache.memory_consumption',
        'PHP_INI_OPCACHE__MEMORY_CONSUMPTION',
        (int) round($opcacheShm / MB),
        $recMemory,
        'used ' . mb($memory['used_memory']) . ', wasted ' . mb($memory['wasted_memory']) . ' of ' . mb($opcacheShm),
    );

    $jit = $opcache['jit'] ?? null;
    if ($jit !== null && !empty($jit['on']) && $jit['buffer_size'] > 0) {
        $jitSize = (int) $jit['buffer_size'];
        $opcacheShm += $jitSize;
        $suggestions[] = suggestion(
            'opcache.jit_buffer_size',
            'PHP_INI_OPCACHE__JIT_BUFFER_SIZE',
            (int) round($jitSize / MB),
            $jit['buffer_free'] < $jitSize * 0.05 ? roundUp($jitSize * 2 / MB, 16) : (int) round($jitSize / MB),
            'free ' . mb($jit['buffer_free']) . ' of ' . mb($jitSize),
        );
    }

    $measurements['opcache'] = [
        'uptime' => $opcacheUptime,
        'hit_rate' => round($stats['opcache_hit_rate'], 2),
        'hits' => (int) $stats['hits'],
        'misses' => (int) $stats['misses'],
        'cache_full' => (bool) $opcache['cache_full'],
        'oom_restarts' => (int) $stats['oom_restarts'],
        'hash_restarts' => (int) $stats['hash_restarts'],
        'manual_restarts' => (int) $stats['manual_restarts'],
        'cached_scripts' => (int) $stats['num_cached_scripts'],
        'cached_keys' => $usedKeys,
        'key_slots' => $maxKeys,
        'php_files' => $phpFiles,
        'memory_used' => (int) $memory['used_memory'],
        'memory_free' => (int) $memory['free_memory'],
        'memory_wasted' => (int) $memory['wasted_memory'],
        'interned_used' => $internedUsed,
        'interned_size' => $internedTotal,
        'interned_setting' => $internedSetting,
    ];
}

// --- APCu ----------------------------------------------------------------------

$apcuShm = 0;
if (extension_loaded('apcu') && apcu_enabled()) {
    $sma = apcu_sma_info(true);
    $cache = apcu_cache_info(true);
    $apcuShm = (int) ($sma['seg_size'] * $sma['num_seg']);
    $apcuUsed = $apcuShm - (int) $sma['avail_mem'];
    $expunges = (int) ($cache['expunges'] ?? 0);

    // An expunge emptied the cache at some point, so the memory in use now
    // says little about what it needs: double it.
    if ($expunges > 0) {
        $warnings[] = "APCu ran out of memory and was emptied {$expunges} times.";
    }
    $recApcu = match (true) {
        $expunges > 0 => roundUp($apcuShm * 2 / MB, 32),
        $sma['avail_mem'] < $apcuShm * 0.1 => roundUp($apcuUsed * MEMORY_HEADROOM / MB, 32),
        default => (int) round($apcuShm / MB),
    };
    $suggestions[] = suggestion(
        'apc.shm_size',
        'PHP_INI_APC__SHM_SIZE',
        (int) round($apcuShm / MB),
        $recApcu,
        'used ' . mb($apcuUsed) . ' of ' . mb($apcuShm) . ", {$expunges} expunges",
    );
    $measurements['apcu'] = [
        'memory_size' => $apcuShm,
        'memory_used' => $apcuUsed,
        'entries' => isset($cache['num_entries']) ? (int) $cache['num_entries'] : null,
        'expunges' => $expunges,
    ];
}

// --- Realpath cache ------------------------------------------------------------

// Per worker: this is the cache of the worker running the check, which has
// served site requests too.
$realpathSize = iniBytes(ini_get('realpath_cache_size'));
if ($realpathSize > 0) {
    $suggestions[] = suggestion(
        'realpath_cache_size',
        'PHP_INI_REALPATH_CACHE_SIZE',
        (int) round($realpathSize / 1024),
        $realpathUsed > $realpathSize * 0.8 ? roundUp($realpathUsed * 2 / 1024, 1024) : (int) round($realpathSize / 1024),
        'used ' . round($realpathUsed / 1024) . ' KB by this worker (values in KB)',
    );
    $measurements['realpath_cache'] = ['used' => $realpathUsed, 'size' => $realpathSize];
}

// --- FPM pool ------------------------------------------------------------------

$pm = param('CHECK_PM');
$maxChildren = param('CHECK_PM_MAX_CHILDREN') === '' ? null : (int) param('CHECK_PM_MAX_CHILDREN');
$workers = workersMemory();
// Idle workers have given most of their memory back: the peak of a request
// is in the status page below.
$workerMemory = $workers === [] ? 0 : max($workers);
$recMaxChildren = $maxChildren;

$statusFile = param('CHECK_STATUS_FILE');
$status = $statusFile === '' ? null : json_decode(readFileQuietly($statusFile) ?? '', true);
if (!is_array($status) || !isset($status['max children reached'])) {
    $warnings[] = 'the FPM status page did not answer (pm.status_path empty or unreachable): pm.max_children and memory_limit are not checked.';
} else {
    $reached = (int) $status['max children reached'];
    $maxQueue = (int) $status['max listen queue'];
    $maxActive = (int) $status['max active processes'];
    if ((int) $status['start since'] < MIN_UPTIME) {
        $warnings[] = 'FPM started less than an hour ago: its counters are not significant yet.';
    }
    if ($maxChildren !== null) {
        // Saturated: every worker was busy at least once. "max children
        // reached" stays at 0 with pm = static, hence max active too. The
        // counters say that requests waited, not how many workers would have
        // served them: raise by half and look again later.
        $saturated = $reached > 0 || $maxActive >= $maxChildren;
        $recMaxChildren = match (true) {
            $saturated => (int) ceil($maxChildren * 1.5),
            $maxActive < $maxChildren / 2 => max(2, (int) ceil($maxActive * 1.5)),
            default => $maxChildren,
        };
        // Requests waited while some workers were still free: a higher
        // pm.max_children would not help. With dynamic or ondemand FPM was
        // slow to spawn them; each mode has its own knobs.
        if ($maxQueue > 0 && !$saturated) {
            $warnings[] = "requests waited in the listen queue (max {$maxQueue}) with free workers left (max active {$maxActive} of {$maxChildren}): "
                . match ($pm) {
                    'dynamic' => 'raise FPM_POOL_PM__START_SERVERS and FPM_POOL_PM__MIN_SPARE_SERVERS, or set FPM_POOL_PM=static.',
                    'ondemand' => 'raise FPM_POOL_PM__PROCESS_IDLE_TIMEOUT, or set FPM_POOL_PM=dynamic or static.',
                    default => 'a higher pm.max_children would not help.',
                };
        }
        $suggestions[] = suggestion(
            'pm.max_children',
            'FPM_POOL_PM__MAX_CHILDREN',
            $maxChildren,
            $recMaxChildren,
            "pm = {$pm}, max active {$maxActive}, max children reached {$reached} times, max listen queue {$maxQueue}",
        );
    }

    // The peak of the last request of each worker: a sample, not the
    // maximum since start.
    $lastRequestMemory = 0;
    foreach ($status['processes'] ?? [] as $process) {
        $lastRequestMemory = max($lastRequestMemory, (int) $process['last request memory']);
    }
    $workerMemory = max($workerMemory, $lastRequestMemory);
    $memoryLimit = iniBytes(ini_get('memory_limit'));
    if ($memoryLimit > 0) {
        $suggestions[] = suggestion(
            'memory_limit',
            'PHP_INI_MEMORY_LIMIT',
            (int) round($memoryLimit / MB),
            $lastRequestMemory > $memoryLimit * 0.8 ? roundUp($lastRequestMemory * MEMORY_HEADROOM / MB, 64) : (int) round($memoryLimit / MB),
            'highest last request memory ' . mb($lastRequestMemory) . ' (values in MB)',
        );
    }

    $measurements['fpm'] = [
        'pm' => $pm,
        'max_children' => $maxChildren,
        'uptime' => (int) $status['start since'],
        'accepted_conn' => (int) $status['accepted conn'],
        'max_children_reached' => $reached,
        'max_listen_queue' => $maxQueue,
        'max_active_processes' => $maxActive,
        'total_processes' => (int) $status['total processes'],
        'slow_requests' => (int) $status['slow requests'],
        'last_request_memory_max' => $lastRequestMemory,
    ];
}
$measurements['fpm_workers'] = [
    'count' => count($workers),
    'rss_anon_max' => $workers === [] ? 0 : max($workers),
    'rss_anon_avg' => $workers === [] ? 0 : intdiv(array_sum($workers), count($workers)),
];

// --- Container memory ----------------------------------------------------------

$container = containerMemory();
if ($container === null) {
    $warnings[] = 'the memory cgroup is not readable: the container memory is not checked.';
} else {
    // Every worker at the size of the largest one, plus the shared caches.
    $needed = CONTAINER_BASE_MEMORY + $opcacheShm + $apcuShm;
    if ($recMaxChildren !== null && $workerMemory > 0) {
        $needed += $recMaxChildren * $workerMemory;
    }
    if ($container['anon'] !== null && $container['shmem'] !== null) {
        $needed = max($needed, ($container['anon'] + $container['shmem']) * 1.3);
    }
    $recContainer = roundUp($needed / MB, 256);
    if ($container['oom_kills'] > 0) {
        $warnings[] = "the kernel killed {$container['oom_kills']} processes of this container for lack of memory.";
        if ($container['limit'] !== null) {
            $recContainer = max($recContainer, roundUp($container['limit'] * 1.25 / MB, 256));
        }
    }
    $suggestions[] = suggestion(
        'container memory limit',
        null,
        $container['limit'] === null ? null : (int) round($container['limit'] / MB),
        $recContainer,
        ($recMaxChildren ?? '?') . ' workers of up to ' . mb($workerMemory)
            . ', OPcache and APCu ' . mb($opcacheShm + $apcuShm) . ' (values in MB; no image variable, set it in the orchestrator)',
    );
    $measurements['container'] = $container;
}

// --- Result --------------------------------------------------------------------

$toRaise = array_filter($suggestions, static fn (array $suggestion): bool => $suggestion['action'] === 'raise');
$result = $warnings === [] && $toRaise === [] ? 0 : 1;

$extensions = get_loaded_extensions();
sort($extensions);

header('X-Docker-Php-Check: ' . $result);

if (param('CHECK_FORMAT') === 'json') {
    header('Content-Type: application/json');
    echo json_encode([
        'result' => $result,
        'suggestions' => $suggestions,
        'warnings' => $warnings,
        'measurements' => $measurements,
        'inventory' => [
            'php_version' => PHP_VERSION,
            'extensions' => $extensions,
            'roots' => $roots,
            'wordpress' => $wordpress,
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
    exit;
}

header('Content-Type: text/plain');
printf("PHP %s, %d PHP files in %s\n", PHP_VERSION, $phpFiles, $roots === [] ? '-' : implode(', ', $roots));
foreach ($wordpress as $site) {
    printf("WordPress %s in %s\n", $site['version'], $site['path']);
}

echo "\n== Suggestions ==\n";
foreach ($suggestions as $suggestion) {
    printf(
        "%-6s %-31s %8s -> %-8s %s\n",
        $suggestion['action'],
        $suggestion['directive'],
        $suggestion['current'] ?? '-',
        $suggestion['suggested'] ?? '-',
        $suggestion['variable'] ?? '',
    );
    printf("       %s\n", $suggestion['reason']);
}

echo "\n== Warnings ==\n";
echo $warnings === [] ? "none\n" : '- ' . implode("\n- ", $warnings) . "\n";
