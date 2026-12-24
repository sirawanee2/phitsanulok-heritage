<?php
declare(strict_types=1);

const TTS_PILOT = 'naresuan_shrine';
const TTS_MAX_BYTES_PER_REQUEST = 5000;
const TTS_DEFAULT_MONTHLY_CHAR_LIMIT = 500000;
const TTS_FREE_TIER_MONTHLY_CHARS = 1000000;
const TTS_PAID_RATE_PER_CHAR_USD = 0.00003;
const TTS_DEFAULT_MAX_CACHE_BYTES = 200 * 1024 * 1024; // 200 MB (within 150-250 MB target)
const TTS_MIN_FREE_DISK_RESERVE_BYTES = 50 * 1024 * 1024; // Keep >= 50 MB free on hosting disk
const TTS_DEFAULT_CACHE_TTL = 0; // 0 = never expire by age; invalidate only on revision/voice/model change
const TTS_BILLING_TIMEZONE = 'America/Los_Angeles'; // Google Cloud Billing resets monthly at midnight Pacific Time
const TTS_DEFAULT_TIMEOUT_COOLDOWN_SEC = 60;

const TTS_LANGUAGE_CODES = [
    'th' => 'th-TH',
    'en' => 'en-US',
    'zh' => 'cmn-CN',
];

const TTS_CHIRP3_HD_PERSONAS = [
    'Achernar', 'Aoede', 'Kore', 'Leda', 'Zephyr',
    'Puck', 'Charon', 'Fenrir', 'Orus',
];

const TTS_VOICE_ALLOWLIST = [
    'chirp3-hd' => [
        'th' => [
            'language_code' => 'th-TH',
            'voices' => [
                'th-TH-Chirp3-HD-Achernar', 'th-TH-Chirp3-HD-Aoede', 'th-TH-Chirp3-HD-Kore',
                'th-TH-Chirp3-HD-Leda', 'th-TH-Chirp3-HD-Zephyr', 'th-TH-Chirp3-HD-Puck',
                'th-TH-Chirp3-HD-Charon', 'th-TH-Chirp3-HD-Fenrir', 'th-TH-Chirp3-HD-Orus',
            ],
        ],
        'en' => [
            'language_code' => 'en-US',
            'voices' => [
                'en-US-Chirp3-HD-Achernar', 'en-US-Chirp3-HD-Aoede', 'en-US-Chirp3-HD-Kore',
                'en-US-Chirp3-HD-Leda', 'en-US-Chirp3-HD-Zephyr', 'en-US-Chirp3-HD-Puck',
                'en-US-Chirp3-HD-Charon', 'en-US-Chirp3-HD-Fenrir', 'en-US-Chirp3-HD-Orus',
            ],
        ],
        'zh' => [
            'language_code' => 'cmn-CN',
            'voices' => [
                'cmn-CN-Chirp3-HD-Achernar', 'cmn-CN-Chirp3-HD-Aoede', 'cmn-CN-Chirp3-HD-Kore',
                'cmn-CN-Chirp3-HD-Leda', 'cmn-CN-Chirp3-HD-Zephyr', 'cmn-CN-Chirp3-HD-Puck',
                'cmn-CN-Chirp3-HD-Charon', 'cmn-CN-Chirp3-HD-Fenrir', 'cmn-CN-Chirp3-HD-Orus',
            ],
        ],
    ],
    'mock-v2' => [
        'th' => ['language_code' => 'th-TH', 'voices' => ['th-TH-Mock-Standard', 'th-TH-Mock-AltVoice']],
        'en' => ['language_code' => 'en-US', 'voices' => ['en-US-Mock-Standard', 'en-US-Mock-AltVoice']],
        'zh' => ['language_code' => 'cmn-CN', 'voices' => ['cmn-CN-Mock-Standard', 'cmn-CN-Mock-AltVoice']],
    ],
    'mock-v3' => [
        'th' => ['language_code' => 'th-TH', 'voices' => ['th-TH-Mock-Standard', 'th-TH-Mock-AltVoice']],
        'en' => ['language_code' => 'en-US', 'voices' => ['en-US-Mock-Standard', 'en-US-Mock-AltVoice']],
        'zh' => ['language_code' => 'cmn-CN', 'voices' => ['cmn-CN-Mock-Standard', 'cmn-CN-Mock-AltVoice']],
    ],
];

const TTS_DEFAULT_VOICE_PROFILES = [
    'th' => ['language_code' => 'th-TH', 'model' => 'chirp3-hd', 'voice' => 'th-TH-Chirp3-HD-Achernar'],
    'en' => ['language_code' => 'en-US', 'model' => 'chirp3-hd', 'voice' => 'en-US-Chirp3-HD-Achernar'],
    'zh' => ['language_code' => 'cmn-CN', 'model' => 'chirp3-hd', 'voice' => 'cmn-CN-Chirp3-HD-Achernar'],
];

const TTS_MOCK_VOICE_PROFILES = [
    'th' => ['language_code' => 'th-TH', 'model' => 'mock-v2', 'voice' => 'th-TH-Mock-Standard'],
    'en' => ['language_code' => 'en-US', 'model' => 'mock-v2', 'voice' => 'en-US-Mock-Standard'],
    'zh' => ['language_code' => 'cmn-CN', 'model' => 'mock-v2', 'voice' => 'cmn-CN-Mock-Standard'],
];

function mock_tts_settings(): ?array
{
    $config = app_config();
    $settings = $config['tts_mock'] ?? [];
    if (($settings['enabled'] ?? false) !== true) {
        return null;
    }
    $localOnly = ($settings['allow_local_laragon'] ?? false) === true;
    $isLocalAddr = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    $isLocalHost = in_array($_SERVER['SERVER_NAME'] ?? '', ['127.0.0.1', 'localhost', '::1'], true);
    $dbHost = $config['db']['host'] ?? '';
    $dbPort = (int) ($config['db']['port'] ?? 0);

    if (!$isLocalAddr || !$isLocalHost || $dbHost !== '127.0.0.1') {
        return null;
    }
    if (!$localOnly && $dbPort !== 33317) {
        return null;
    }
    $configuredReady = $config['ready_narration_langs'] ?? ['th', 'en'];
    $defaultLangs = array_values(array_intersect(['th', 'en', 'zh'], is_array($configuredReady) ? $configuredReady : ['th', 'en']));

    return $settings + [
        'monthly_chars' => TTS_DEFAULT_MONTHLY_CHAR_LIMIT,
        'requests_per_minute' => 15,
        'max_cache_bytes' => TTS_DEFAULT_MAX_CACHE_BYTES,
        'disk_reserve_bytes' => TTS_MIN_FREE_DISK_RESERVE_BYTES,
        'cache_ttl' => TTS_DEFAULT_CACHE_TTL,
        'billing_timezone' => TTS_BILLING_TIMEZONE,
        'timeout_cooldown_sec' => TTS_DEFAULT_TIMEOUT_COOLDOWN_SEC,
        'frequency' => 440,
        'test_fault' => '',
        'chunk_delay_us' => 200000,
        'allowed_langs' => $defaultLangs ?: ['th', 'en'],
        'pilot_only' => false,
        'voices' => TTS_MOCK_VOICE_PROFILES,
    ];
}

function tts_revision(string $text): string
{
    return hash('sha256', $text);
}

function tts_billing_month(int $now, string $timezone = TTS_BILLING_TIMEZONE): string
{
    try {
        $tz = new DateTimeZone($timezone);
    } catch (Throwable $e) {
        throw new TtsQuotaUnavailable('Invalid billing timezone: ' . $timezone, 0, $e);
    }
    return (new DateTimeImmutable('@' . $now))->setTimezone($tz)->format('Y-m');
}

final class TtsValidationException extends InvalidArgumentException
{
    public function __construct(public string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}

final class TtsQuotaUnavailable extends RuntimeException {}
final class TtsRetryCooldownException extends RuntimeException {}
final class TtsGoogleDisabledException extends RuntimeException {}
final class TtsPartialResponseException extends RuntimeException {}
class TtsProviderThrottle extends RuntimeException {}
final class MockTtsThrottle extends TtsProviderThrottle {}
final class TtsProviderTimeout extends RuntimeException {}
final class TtsProviderHttpError extends RuntimeException
{
    public function __construct(public int $httpStatus, string $message)
    {
        parent::__construct($message, $httpStatus);
    }
}

interface TtsProvider
{
    public function identity(): array;
    public function contentType(): string;
    public function fileExtension(): string;
    public function languageCode(): string;
    public function voice(): string;
    public function model(): string;
    public function size(): ?int;
    /** @return iterable<string> */
    public function stream(string $text): iterable;
}

final class MockTtsProvider implements TtsProvider
{
    private const SAMPLE_RATE = 16000;
    private const CHUNK_COUNT = 40;

    public function __construct(
        private int $frequency = 440,
        private string $fault = '',
        private string $languageCode = 'th-TH',
        private string $voice = 'th-TH-Mock-Standard',
        private string $model = 'mock-v2',
        private int $chunkDelayUs = 200000
    ) {}

    public function identity(): array
    {
        return ['mock', $this->languageCode, $this->model, $this->voice, 'wav-pcm16', $this->frequency];
    }

    public function contentType(): string
    {
        return 'audio/wav';
    }

    public function fileExtension(): string
    {
        return 'wav';
    }

    public function languageCode(): string
    {
        return $this->languageCode;
    }

    public function voice(): string
    {
        return $this->voice;
    }

    public function model(): string
    {
        return $this->model;
    }

    public function size(): ?int
    {
        return 44 + self::CHUNK_COUNT * self::SAMPLE_RATE;
    }

    public function stream(string $text): iterable
    {
        if ($this->fault === '429') {
            throw new MockTtsThrottle('Simulated 429 rate limit');
        }
        if ($this->fault === '500') {
            throw new TtsProviderHttpError(500, 'Simulated 500 internal server error');
        }
        if ($this->fault === '503') {
            throw new TtsProviderHttpError(503, 'Simulated 503 service unavailable');
        }
        if ($this->fault === 'timeout') {
            throw new TtsProviderTimeout('Simulated upstream timeout (uncertain billing state)');
        }
        if ($this->fault === 'error') {
            throw new RuntimeException('Simulated provider failure');
        }
        $pcmSize = $this->size() - 44;
        yield 'RIFF' . pack('V', $pcmSize + 36) . 'WAVEfmt '
            . pack('VvvVVvv', 16, 1, 1, self::SAMPLE_RATE, self::SAMPLE_RATE * 2, 2, 16)
            . 'data' . pack('V', $pcmSize);
        $chunk = '';
        for ($sample = 0; $sample < self::SAMPLE_RATE / 2; $sample++) {
            $chunk .= pack('v', (int) (900 * sin(2 * M_PI * $this->frequency * $sample / self::SAMPLE_RATE)) & 0xffff);
        }
        for ($part = 0; $part < self::CHUNK_COUNT; $part++) {
            if ($part === 3 && $this->fault === 'partial') return;
            yield $chunk;
            if ($this->chunkDelayUs > 0) {
                usleep($this->chunkDelayUs);
            }
        }
    }
}

function tts_voice_profile_for_lang(string $lang, array $settings = []): array
{
    $voices = $settings['voices'] ?? TTS_MOCK_VOICE_PROFILES;
    $profile = $voices[$lang] ?? null;
    if (!is_array($profile)) {
        throw new TtsValidationException('unsupported_language', 'No voice profile configured for language: ' . $lang);
    }
    return [
        'language_code' => (string) ($profile['language_code'] ?? ''),
        'model' => (string) ($profile['model'] ?? ''),
        'voice' => (string) ($profile['voice'] ?? ''),
    ];
}

/**
 * Strict explicit Voice Allowlist validation (model + language_code + exact voice name).
 * Rejects unknown/unverified voice names even if they share a valid locale prefix.
 */
function tts_validate_voice_profile(string $lang, array $profile): void
{
    $expectedCode = TTS_LANGUAGE_CODES[$lang] ?? null;
    if ($expectedCode === null) {
        throw new TtsValidationException('invalid_language', 'Unsupported TTS language');
    }
    $langCode = trim((string) ($profile['language_code'] ?? ''));
    $voice = trim((string) ($profile['voice'] ?? ''));
    $model = trim((string) ($profile['model'] ?? ''));

    if ($model === '' || !isset(TTS_VOICE_ALLOWLIST[$model])) {
        throw new TtsValidationException('model_not_allowlisted', "Voice model '{$model}' is not in the allowlist");
    }
    $langRule = TTS_VOICE_ALLOWLIST[$model][$lang] ?? null;
    if ($langRule === null || $langCode !== $expectedCode || $langCode !== $langRule['language_code']) {
        throw new TtsValidationException('voice_language_mismatch', "Voice language code '{$langCode}' does not match '{$expectedCode}'");
    }
    if ($voice === '' || !in_array($voice, $langRule['voices'], true)) {
        throw new TtsValidationException('voice_not_allowlisted', "Voice '{$voice}' is not in the allowlist for {$model}/{$expectedCode}");
    }
}

function tts_validate_request(string $locationId, string $layer, string $lang, string $text, array $voiceProfile): array
{
    if (!preg_match('/^[a-z0-9_]{1,80}$/', $locationId)) {
        throw new TtsValidationException('invalid_location', 'Invalid location_id');
    }
    if (!in_array($layer, ['overview', 'deep_dive'], true)) {
        throw new TtsValidationException('invalid_layer', 'Invalid layer');
    }
    if (!isset(TTS_LANGUAGE_CODES[$lang])) {
        throw new TtsValidationException('invalid_language', 'Invalid language');
    }
    tts_validate_voice_profile($lang, $voiceProfile);

    if (str_contains($text, "\0") || !mb_check_encoding($text, 'UTF-8')) {
        throw new TtsValidationException('invalid_encoding', 'Narration text must be valid UTF-8 without NUL bytes');
    }
    if (trim($text) === '') {
        throw new TtsValidationException('empty_text', 'Narration text must not be empty');
    }
    $bytes = strlen($text);
    if ($bytes > TTS_MAX_BYTES_PER_REQUEST) {
        throw new TtsValidationException('payload_too_large', "Narration text exceeds 5,000-byte TTS limit ({$bytes} bytes)");
    }
    $chars = mb_strlen($text, 'UTF-8');
    return ['chars' => $chars, 'bytes' => $bytes];
}

function tts_cache_key(
    TtsProvider $provider,
    string $locationId,
    string $layer,
    string $language,
    string $text
): string {
    $payload = [
        'v' => 2,
        'location_id' => $locationId,
        'layer' => $layer,
        'lang' => $language,
        'text_sha256' => tts_revision($text),
        'provider' => $provider->identity(),
    ];
    return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
}

function tts_cache_file_path(
    string $directory,
    TtsProvider $provider,
    string $locationId,
    string $layer,
    string $language,
    string $key
): string {
    $safeLoc = preg_replace('/[^a-z0-9_]/', '_', $locationId);
    $ext = preg_replace('/[^a-z0-9]/', '', strtolower($provider->fileExtension())) ?: 'mp3';
    return $directory . "{$safeLoc}__{$language}__{$layer}__{$key}.{$ext}";
}

function tts_estimate_cost_usd(int $monthlyChars): array
{
    $monthlyChars = max(0, $monthlyChars);
    $gross = round($monthlyChars * TTS_PAID_RATE_PER_CHAR_USD, 6);
    $billable = max(0, $monthlyChars - TTS_FREE_TIER_MONTHLY_CHARS);
    $net = round($billable * TTS_PAID_RATE_PER_CHAR_USD, 6);
    return ['gross_usd' => $gross, 'net_usd' => $net, 'billable_chars' => $billable];
}

function tts_event(string $event, string $key): void
{
    error_log('[tts] ' . $event . ' ' . $key);
}

function tts_log_usage(string $directory, array $entry): void
{
    $entry = ['timestamp_utc' => gmdate('Y-m-d\TH:i:s\Z')] + $entry;
    $line = json_encode($entry, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . "\n";
    @file_put_contents($directory . 'tts_usage_log.jsonl', $line, FILE_APPEND | LOCK_EX);
    tts_event((string) ($entry['event'] ?? 'event'), (string) ($entry['cache_key'] ?? ''));
}

function private_tts_directory(string $configured, bool $allowOutsideDocRootCheck = true): string
{
    $directory = realpath($configured);
    if (!$directory || !is_dir($directory) || !is_writable($directory)) {
        throw new RuntimeException('Private TTS directory unavailable');
    }
    if ($allowOutsideDocRootCheck) {
        $root = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
        if ($root) {
            $path = static fn(string $value): string => strtolower(str_replace('\\', '/', rtrim($value, '/\\'))) . '/';
            if (str_starts_with($path($directory), $path($root))
                || str_starts_with($path($root), $path($directory))) {
                throw new RuntimeException('Private TTS directory overlaps document root');
            }
        }
    }
    return $directory . DIRECTORY_SEPARATOR;
}

function tts_effective_max_cache_bytes(
    string $directory,
    int $configuredMaxBytes,
    int $currentUsedBytes,
    int $reserveBytes = TTS_MIN_FREE_DISK_RESERVE_BYTES
): int {
    $configuredMaxBytes = max(0, $configuredMaxBytes);
    $free = @disk_free_space($directory);
    if ($free === false || !is_numeric($free)) {
        return $configuredMaxBytes;
    }
    $freeInt = (int) floor((float) $free);
    if ($freeInt <= 0) {
        return $configuredMaxBytes;
    }
    $diskBudget = max(0, $freeInt + $currentUsedBytes - max(0, $reserveBytes));
    return min($configuredMaxBytes, $diskBudget);
}

function tts_empty_ledger(string $month, string $timezone = TTS_BILLING_TIMEZONE): array
{
    return [
        'month' => $month,
        'billing_timezone' => $timezone,
        'chars' => 0,
        'api_requests' => 0,
        'cache_hits' => 0,
        'cache_misses' => 0,
        'refunded_429_count' => 0,
        'refunded_client_error_count' => 0,
        'timeout_count' => 0,
        'unknown_after_timeout_count' => 0,
        'estimated_gross_usd' => 0.0,
        'estimated_net_usd' => 0.0,
        'recent' => [],
    ];
}

/**
 * Short-lived exclusive lock dedicated ONLY to quota ledger operations (never held during Provider I/O).
 */
function tts_with_lock(string $lockPath, callable $fn, float $timeoutSec = 10.0): mixed
{
    $lockDir = dirname($lockPath);
    if (!is_dir($lockDir) && !@mkdir($lockDir, 0755, true) && !is_dir($lockDir)) {
        throw new TtsQuotaUnavailable('Cannot create lock directory');
    }
    $fp = @fopen($lockPath, 'c');
    if (!$fp) {
        throw new TtsQuotaUnavailable('Cannot open lock file: ' . basename($lockPath));
    }
    try {
        $deadline = microtime(true) + $timeoutSec;
        while (!flock($fp, LOCK_EX | LOCK_NB)) {
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('audio_busy', 503);
            }
            usleep(25000);
        }
        return $fn();
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

/**
 * Fail-closed ledger loader aligned with Google Cloud Billing month (America/Los_Angeles).
 */
function tts_load_ledger(string $directory, int $now, string $timezone = TTS_BILLING_TIMEZONE): array
{
    $path = $directory . 'quota.json';
    $month = tts_billing_month($now, $timezone);
    if (!is_file($path)) {
        return tts_empty_ledger($month, $timezone);
    }
    $raw = @file_get_contents($path);
    if ($raw === false) {
        throw new TtsQuotaUnavailable('Cannot read quota ledger');
    }
    try {
        $state = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        throw new TtsQuotaUnavailable('Corrupted quota ledger JSON', 0, $e);
    }
    if (!is_array($state)
        || !is_string($state['month'] ?? null)
        || !preg_match('/^\d{4}-\d{2}$/', $state['month'])
        || !is_int($state['chars'] ?? null) || $state['chars'] < 0
        || !is_array($state['recent'] ?? null)) {
        throw new TtsQuotaUnavailable('Invalid quota ledger structure');
    }
    if ($state['month'] !== $month) {
        $fresh = tts_empty_ledger($month, $timezone);
        $fresh['previous_month'] = [
            'month' => $state['month'],
            'chars' => $state['chars'],
            'api_requests' => (int) ($state['api_requests'] ?? 0),
            'cache_hits' => (int) ($state['cache_hits'] ?? 0),
            'cache_misses' => (int) ($state['cache_misses'] ?? 0),
            'estimated_gross_usd' => (float) ($state['estimated_gross_usd'] ?? 0.0),
            'estimated_net_usd' => (float) ($state['estimated_net_usd'] ?? 0.0),
        ];
        return $fresh;
    }
    $state['billing_timezone'] = $timezone;
    $state['api_requests'] = max(0, (int) ($state['api_requests'] ?? 0));
    $state['cache_hits'] = max(0, (int) ($state['cache_hits'] ?? 0));
    $state['cache_misses'] = max(0, (int) ($state['cache_misses'] ?? 0));
    $state['refunded_429_count'] = max(0, (int) ($state['refunded_429_count'] ?? 0));
    $state['refunded_client_error_count'] = max(0, (int) ($state['refunded_client_error_count'] ?? 0));
    $state['timeout_count'] = max(0, (int) ($state['timeout_count'] ?? 0));
    $state['unknown_after_timeout_count'] = max(0, (int) ($state['unknown_after_timeout_count'] ?? 0));
    $costs = tts_estimate_cost_usd($state['chars']);
    $state['estimated_gross_usd'] = $costs['gross_usd'];
    $state['estimated_net_usd'] = $costs['net_usd'];
    return $state;
}

/**
 * Atomic write (tmp + fflush + rename). Fails closed via TtsQuotaUnavailable.
 */
function tts_save_ledger(string $directory, array $state): void
{
    $path = $directory . 'quota.json';
    $temporary = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
    try {
        $json = json_encode($state, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        throw new TtsQuotaUnavailable('Cannot encode quota ledger', 0, $e);
    }
    $fp = @fopen($temporary, 'wb');
    if (!$fp) {
        throw new TtsQuotaUnavailable('Cannot open temporary quota ledger');
    }
    $written = fwrite($fp, $json);
    $flushed = fflush($fp);
    fclose($fp);
    if ($written !== strlen($json) || !$flushed || !@rename($temporary, $path)) {
        @unlink($temporary);
        throw new TtsQuotaUnavailable('Cannot commit quota ledger atomically');
    }
}

/**
 * Atomic quota reservation protected by short-lived quota.lock (separate from per-key synthesis lock).
 */
function tts_reserve_quota(string $directory, array $settings, int $chars, ?int $now = null): array
{
    $now ??= time();
    $tz = (string) ($settings['billing_timezone'] ?? TTS_BILLING_TIMEZONE);
    $monthlyLimit = (int) ($settings['monthly_chars'] ?? TTS_DEFAULT_MONTHLY_CHAR_LIMIT);
    $rpmLimit = (int) ($settings['requests_per_minute'] ?? 15);
    if ($monthlyLimit <= 0 || $rpmLimit <= 0) {
        throw new TtsQuotaUnavailable('Invalid quota limits configured');
    }

    return tts_with_lock($directory . 'quota.lock', static function () use ($directory, $now, $tz, $monthlyLimit, $rpmLimit, $chars): array {
        $state = tts_load_ledger($directory, $now, $tz);
        $recent = array_values(array_filter(
            $state['recent'],
            static fn($ts): bool => is_int($ts) && $ts > $now - 60
        ));

        if ($state['chars'] + $chars > $monthlyLimit) {
            return ['allowed' => false, 'reason' => 'monthly_quota', 'state' => $state];
        }
        if (count($recent) >= $rpmLimit) {
            return ['allowed' => false, 'reason' => 'rate_limit', 'state' => $state];
        }

        $state['chars'] += $chars;
        $state['api_requests'] += 1;
        $state['cache_misses'] += 1;
        $recent[] = $now;
        $state['recent'] = $recent;
        $costs = tts_estimate_cost_usd($state['chars']);
        $state['estimated_gross_usd'] = $costs['gross_usd'];
        $state['estimated_net_usd'] = $costs['net_usd'];
        $state['last_api_call_utc'] = gmdate('Y-m-d\TH:i:s\Z', $now);

        tts_save_ledger($directory, $state);
        return ['allowed' => true, 'reason' => null, 'state' => $state];
    });
}

/**
 * Refund reserved chars ONLY when provider explicitly rejected BEFORE synthesis (e.g., HTTP 400/401/403/429).
 * Keeps RPM timestamp in `recent` so rate-limit protection remains intact.
 */
function tts_refund_quota_pre_synthesis(string $directory, array $settings, int $chars, string $counterKey = 'refunded_429_count', ?int $now = null): array
{
    $now ??= time();
    $tz = (string) ($settings['billing_timezone'] ?? TTS_BILLING_TIMEZONE);
    return tts_with_lock($directory . 'quota.lock', static function () use ($directory, $now, $tz, $chars, $counterKey): array {
        $state = tts_load_ledger($directory, $now, $tz);
        $state['chars'] = max(0, $state['chars'] - $chars);
        $state[$counterKey] = (int) ($state[$counterKey] ?? 0) + 1;
        $costs = tts_estimate_cost_usd($state['chars']);
        $state['estimated_gross_usd'] = $costs['gross_usd'];
        $state['estimated_net_usd'] = $costs['net_usd'];
        tts_save_ledger($directory, $state);
        return $state;
    });
}

function tts_refund_quota_429(string $directory, array $settings, int $chars, ?int $now = null): array
{
    return tts_refund_quota_pre_synthesis($directory, $settings, $chars, 'refunded_429_count', $now);
}

/**
 * Record timeout conservatively as unknown_after_timeout (DO NOT refund chars, since Google may have billed).
 */
function tts_record_timeout(string $directory, array $settings, ?int $now = null, string $cacheKey = ''): array
{
    $now ??= time();
    $tz = (string) ($settings['billing_timezone'] ?? TTS_BILLING_TIMEZONE);
    return tts_with_lock($directory . 'quota.lock', static function () use ($directory, $now, $tz, $cacheKey): array {
        $state = tts_load_ledger($directory, $now, $tz);
        $state['timeout_count'] = (int) ($state['timeout_count'] ?? 0) + 1;
        $state['unknown_after_timeout_count'] = (int) ($state['unknown_after_timeout_count'] ?? 0) + 1;
        $state['last_timeout_status'] = 'unknown_after_timeout';
        if ($cacheKey !== '') {
            $state['last_unknown_after_timeout_key'] = $cacheKey;
        }
        tts_save_ledger($directory, $state);
        return $state;
    });
}

function tts_record_cache_hit(string $directory, ?int $now = null, string $timezone = TTS_BILLING_TIMEZONE): array
{
    $now ??= time();
    return tts_with_lock($directory . 'quota.lock', static function () use ($directory, $now, $timezone): array {
        $state = tts_load_ledger($directory, $now, $timezone);
        $state['cache_hits'] += 1;
        tts_save_ledger($directory, $state);
        return $state;
    });
}

/** Backward-compatible wrapper */
function reserve_mock_quota(string $directory, array $settings, int $chars): ?string
{
    $res = tts_reserve_quota($directory, $settings, $chars);
    return $res['allowed'] ? null : $res['reason'];
}

function tts_list_cache_files(string $directory): array
{
    $files = array_merge(
        glob($directory . '*.mp3') ?: [],
        glob($directory . '*.wav') ?: []
    );
    usort($files, static fn(string $a, string $b): int => (@filemtime($a) ?: 0) <=> (@filemtime($b) ?: 0));
    return $files;
}

function tts_cache_is_valid(string $file, string $checksumFile, ?int $expectedSize, int $ttl, int $now): bool
{
    if (!is_file($file) || !is_file($checksumFile)) {
        return false;
    }
    $size = @filesize($file);
    if ($size === false || $size <= 0) {
        return false;
    }
    if ($expectedSize !== null && $size !== $expectedSize) {
        return false;
    }
    if ($ttl > 0 && ((@filemtime($file) ?: 0) < ($now - $ttl))) {
        return false;
    }
    $storedHash = @file_get_contents($checksumFile);
    $actualHash = @hash_file('sha256', $file);
    return is_string($storedHash) && is_string($actualHash) && hash_equals(trim($storedHash), $actualHash);
}

function tts_enforce_cache_storage(
    string $directory,
    string $targetFile,
    int $configuredMaxBytes,
    int $reserveBytes,
    int $ttl,
    int $incomingEstimate,
    int $now
): void {
    tts_with_lock($directory . 'evict.lock', static function () use ($directory, $targetFile, $configuredMaxBytes, $reserveBytes, $ttl, $incomingEstimate, $now): void {
        $files = tts_list_cache_files($directory);
        $used = array_sum(array_map(static fn(string $f): int => (int) (@filesize($f) ?: 0), $files));
        $effectiveMaxBytes = tts_effective_max_cache_bytes($directory, $configuredMaxBytes, $used, $reserveBytes);

        foreach ($files as $candidate) {
            if ($candidate === $targetFile) {
                continue;
            }
            $expired = $ttl > 0 && ((@filemtime($candidate) ?: 0) < ($now - $ttl));
            if (!$expired && ($used + $incomingEstimate <= $effectiveMaxBytes)) {
                continue;
            }
            $used -= (int) (@filesize($candidate) ?: 0);
            @unlink($candidate);
            if (is_file($candidate . '.sha256')) {
                @unlink($candidate . '.sha256');
            }
        }
        if ($used + $incomingEstimate > $effectiveMaxBytes) {
            throw new RuntimeException('audio_storage_full', 503);
        }
    });
}

/**
 * Core Per-Cache-Key Lock + Separate Short-Lived Quota Lock + Provider Synthesis Engine.
 * - Requests for DIFFERENT cache keys execute concurrently (zero global synthesis blocking).
 * - Requests for the SAME cache key serialize on locks/<key>.lock (zero duplicate API calls).
 * - Quota ledger uses its own short-lived quota.lock (fail-closed on any corruption/IO error).
 */
function tts_get_or_synthesize(
    TtsProvider $provider,
    string $directory,
    array $settings,
    string $locationId,
    string $layer,
    string $lang,
    string $text,
    ?callable $onStreamChunk = null,
    ?callable $recheckAuthorized = null,
    ?int $now = null
): array {
    $now ??= time();
    $tz = (string) ($settings['billing_timezone'] ?? TTS_BILLING_TIMEZONE);
    $voiceProfile = [
        'language_code' => $provider->languageCode(),
        'voice' => $provider->voice(),
        'model' => $provider->model(),
    ];
    $metrics = tts_validate_request($locationId, $layer, $lang, $text, $voiceProfile);
    $chars = $metrics['chars'];
    $bytes = $metrics['bytes'];
    $key = tts_cache_key($provider, $locationId, $layer, $lang, $text);
    $file = tts_cache_file_path($directory, $provider, $locationId, $layer, $lang, $key);
    $checksum = $file . '.sha256';
    $ttl = max(0, (int) ($settings['cache_ttl'] ?? TTS_DEFAULT_CACHE_TTL));
    $configuredMaxBytes = (int) ($settings['max_cache_bytes'] ?? TTS_DEFAULT_MAX_CACHE_BYTES);
    $reserveBytes = (int) ($settings['disk_reserve_bytes'] ?? TTS_MIN_FREE_DISK_RESERVE_BYTES);
    $cooldownSec = max(0, (int) ($settings['timeout_cooldown_sec'] ?? TTS_DEFAULT_TIMEOUT_COOLDOWN_SEC));

    $locksDir = $directory . 'locks' . DIRECTORY_SEPARATOR;
    if (!is_dir($locksDir) && !@mkdir($locksDir, 0755, true) && !is_dir($locksDir)) {
        throw new TtsQuotaUnavailable('Cannot create per-key lock directory');
    }
    $keyLockPath = $locksDir . $key . '.lock';
    $cooldownPath = $locksDir . $key . '.cooldown';

    $keyLock = @fopen($keyLockPath, 'c');
    if (!$keyLock) {
        throw new TtsQuotaUnavailable('Cannot open per-key lock file');
    }

    $temporary = null;
    $output = null;
    $quotaReserved = false;
    try {
        $deadline = microtime(true) + 15;
        while (!flock($keyLock, LOCK_EX | LOCK_NB)) {
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('audio_busy', 503);
            }
            usleep(25000);
        }

        if ($recheckAuthorized !== null && !$recheckAuthorized()) {
            throw new RuntimeException('audio_unavailable', 404);
        }

        // 1. Always check cache BEFORE calling provider (serialized per-key to prevent duplicate calls)
        if (tts_cache_is_valid($file, $checksum, $provider->size(), $ttl, $now)) {
            @touch($file, $now);
            $ledger = tts_record_cache_hit($directory, $now, $tz);
            $size = (int) filesize($file);
            tts_log_usage($directory, [
                'event' => 'cache_hit',
                'location_id' => $locationId,
                'layer' => $layer,
                'lang' => $lang,
                'voice' => $provider->voice(),
                'model' => $provider->model(),
                'cache_key' => $key,
                'chars' => $chars,
                'bytes' => $bytes,
                'audio_bytes' => $size,
                'monthly_chars' => $ledger['chars'],
                'monthly_api_requests' => $ledger['api_requests'],
                'monthly_cache_hits' => $ledger['cache_hits'],
                'monthly_cache_misses' => $ledger['cache_misses'],
                'estimated_gross_usd' => $ledger['estimated_gross_usd'],
                'estimated_net_usd' => $ledger['estimated_net_usd'],
            ]);
            return [
                'status' => 'hit',
                'file' => $file,
                'key' => $key,
                'size' => $size,
                'chars' => $chars,
                'bytes' => $bytes,
                'ledger' => $ledger,
            ];
        }

        // 2. Prevent accidental rapid retry after an uncertain upstream Timeout for this exact cache key
        if ($cooldownSec > 0 && is_file($cooldownPath)) {
            $until = (int) trim((string) @file_get_contents($cooldownPath));
            if ($until > $now) {
                tts_log_usage($directory, [
                    'event' => 'retry_cooldown_blocked',
                    'location_id' => $locationId,
                    'layer' => $layer,
                    'lang' => $lang,
                    'voice' => $provider->voice(),
                    'model' => $provider->model(),
                    'cache_key' => $key,
                    'chars' => $chars,
                    'bytes' => $bytes,
                    'cooldown_remaining_sec' => $until - $now,
                ]);
                throw new TtsRetryCooldownException('retry_cooldown', 503);
            }
            @unlink($cooldownPath);
        }

        // 3. Clean stale checksum for this key & enforce disk-aware storage cap under short-lived evict.lock
        if (is_file($checksum)) {
            @unlink($checksum);
        }
        $incomingEstimate = $provider->size() ?? (2 * 1024 * 1024);
        tts_enforce_cache_storage($directory, $file, $configuredMaxBytes, $reserveBytes, $ttl, $incomingEstimate, $now);

        // 4. Atomic Fail-Closed quota reservation under short-lived quota.lock (released before Provider I/O!)
        $quota = tts_reserve_quota($directory, $settings, $chars, $now);
        if (!$quota['allowed']) {
            $ledger = $quota['state'];
            tts_log_usage($directory, [
                'event' => 'quota_blocked',
                'reason' => $quota['reason'],
                'location_id' => $locationId,
                'layer' => $layer,
                'lang' => $lang,
                'voice' => $provider->voice(),
                'model' => $provider->model(),
                'cache_key' => $key,
                'chars' => $chars,
                'bytes' => $bytes,
                'monthly_chars' => $ledger['chars'],
                'monthly_api_requests' => $ledger['api_requests'],
                'monthly_cache_hits' => $ledger['cache_hits'],
                'monthly_cache_misses' => $ledger['cache_misses'],
                'estimated_gross_usd' => $ledger['estimated_gross_usd'],
                'estimated_net_usd' => $ledger['estimated_net_usd'],
            ]);
            throw new RuntimeException((string) $quota['reason'], 429);
        }
        $quotaReserved = true;
        $ledger = $quota['state'];

        tts_log_usage($directory, [
            'event' => 'cache_miss',
            'location_id' => $locationId,
            'layer' => $layer,
            'lang' => $lang,
            'voice' => $provider->voice(),
            'model' => $provider->model(),
            'cache_key' => $key,
            'chars' => $chars,
            'bytes' => $bytes,
            'monthly_chars' => $ledger['chars'],
            'monthly_api_requests' => $ledger['api_requests'],
            'monthly_cache_hits' => $ledger['cache_hits'],
            'monthly_cache_misses' => $ledger['cache_misses'],
            'estimated_gross_usd' => $ledger['estimated_gross_usd'],
            'estimated_net_usd' => $ledger['estimated_net_usd'],
        ]);

        // 5. Synthesize from Provider (holding ONLY per-key lock — other chapters remain unblocked!)
        $temporary = $file . '.' . bin2hex(random_bytes(4)) . '.part';
        $output = @fopen($temporary, 'wb');
        if (!$output) {
            throw new RuntimeException('Cannot open temporary audio file', 503);
        }

        $writtenBytes = 0;
        $expectedSize = $provider->size();
        $digest = hash_init('sha256');
        foreach ($provider->stream($text) as $chunk) {
            $chunkLen = strlen($chunk);
            if ($chunkLen === 0) {
                continue;
            }
            if (($expectedSize !== null && $writtenBytes + $chunkLen > $expectedSize)
                || fwrite($output, $chunk) !== $chunkLen) {
                throw new RuntimeException('Audio write failed', 503);
            }
            hash_update($digest, $chunk);
            if ($onStreamChunk !== null) {
                $onStreamChunk($chunk, $writtenBytes === 0);
            }
            $writtenBytes += $chunkLen;
        }
        if ($writtenBytes <= 0 || ($expectedSize !== null && $writtenBytes !== $expectedSize)) {
            throw new RuntimeException('Incomplete audio stream', 503);
        }
        if (!fflush($output)) {
            throw new RuntimeException('Audio flush failed', 503);
        }
        fclose($output);
        $output = null;

        $digestText = hash_final($digest);
        if (file_put_contents($checksum, $digestText) !== strlen($digestText) || !rename($temporary, $file)) {
            @unlink($checksum);
            throw new RuntimeException('Cache publish failed', 503);
        }
        $temporary = null;
        @touch($file, $now);

        tts_log_usage($directory, [
            'event' => 'api_success',
            'location_id' => $locationId,
            'layer' => $layer,
            'lang' => $lang,
            'voice' => $provider->voice(),
            'model' => $provider->model(),
            'cache_key' => $key,
            'chars' => $chars,
            'bytes' => $bytes,
            'audio_bytes' => $writtenBytes,
            'monthly_chars' => $ledger['chars'],
            'monthly_api_requests' => $ledger['api_requests'],
            'monthly_cache_hits' => $ledger['cache_hits'],
            'monthly_cache_misses' => $ledger['cache_misses'],
            'estimated_gross_usd' => $ledger['estimated_gross_usd'],
            'estimated_net_usd' => $ledger['estimated_net_usd'],
        ]);

        return [
            'status' => 'miss',
            'file' => $file,
            'key' => $key,
            'size' => $writtenBytes,
            'chars' => $chars,
            'bytes' => $bytes,
            'ledger' => $ledger,
        ];
    } catch (TtsProviderThrottle $error) {
        if (is_resource($output)) { fclose($output); $output = null; }
        if ($temporary && is_file($temporary)) { @unlink($temporary); }
        // Definite pre-synthesis 429 rejection: refund reserved characters atomically
        $refundedLedger = $quotaReserved ? tts_refund_quota_429($directory, $settings, $chars, $now) : null;
        tts_log_usage($directory, [
            'event' => 'provider_429',
            'quota_refunded' => $quotaReserved,
            'location_id' => $locationId,
            'layer' => $layer,
            'lang' => $lang,
            'voice' => $provider->voice(),
            'model' => $provider->model(),
            'cache_key' => $key,
            'chars' => $chars,
            'bytes' => $bytes,
            'monthly_chars' => $refundedLedger['chars'] ?? null,
            'error' => $error->getMessage(),
        ]);
        throw $error;
    } catch (TtsProviderTimeout $error) {
        if (is_resource($output)) { fclose($output); $output = null; }
        if ($temporary && is_file($temporary)) { @unlink($temporary); }
        // Uncertain outcome: record unknown_after_timeout, DO NOT refund chars, set per-key cooldown to prevent auto-retry
        if ($cooldownSec > 0) {
            @file_put_contents($cooldownPath, (string) ($now + $cooldownSec), LOCK_EX);
        }
        $timeoutLedger = $quotaReserved ? tts_record_timeout($directory, $settings, $now, $key) : null;
        tts_log_usage($directory, [
            'event' => 'unknown_after_timeout',
            'billing_state' => 'unknown_after_timeout',
            'quota_refunded' => false,
            'auto_retry_blocked' => $cooldownSec > 0,
            'cooldown_sec' => $cooldownSec,
            'location_id' => $locationId,
            'layer' => $layer,
            'lang' => $lang,
            'voice' => $provider->voice(),
            'model' => $provider->model(),
            'cache_key' => $key,
            'chars' => $chars,
            'bytes' => $bytes,
            'monthly_chars' => $timeoutLedger['chars'] ?? null,
            'error' => $error->getMessage(),
        ]);
        throw $error;
    } catch (TtsProviderHttpError $error) {
        if (is_resource($output)) { fclose($output); $output = null; }
        if ($temporary && is_file($temporary)) { @unlink($temporary); }
        // Definite pre-synthesis client/auth errors (400/401/403) refund chars; 500/503 remain conservatively counted
        $shouldRefund = $quotaReserved && in_array($error->httpStatus, [400, 401, 403], true);
        $updatedLedger = $shouldRefund
            ? tts_refund_quota_pre_synthesis($directory, $settings, $chars, 'refunded_client_error_count', $now)
            : null;
        tts_log_usage($directory, [
            'event' => 'provider_' . $error->httpStatus,
            'http_status' => $error->httpStatus,
            'quota_refunded' => $shouldRefund,
            'location_id' => $locationId,
            'layer' => $layer,
            'lang' => $lang,
            'voice' => $provider->voice(),
            'model' => $provider->model(),
            'cache_key' => $key,
            'chars' => $chars,
            'bytes' => $bytes,
            'monthly_chars' => $updatedLedger['chars'] ?? null,
            'error' => $error->getMessage(),
        ]);
        throw $error;
    } catch (TtsPartialResponseException $error) {
        if (is_resource($output)) { fclose($output); $output = null; }
        if ($temporary && is_file($temporary)) { @unlink($temporary); }
        tts_log_usage($directory, [
            'event' => 'provider_partial_response',
            'quota_refunded' => false,
            'location_id' => $locationId,
            'layer' => $layer,
            'lang' => $lang,
            'voice' => $provider->voice(),
            'model' => $provider->model(),
            'cache_key' => $key,
            'chars' => $chars,
            'bytes' => $bytes,
            'error' => $error->getMessage(),
        ]);
        throw $error;
    } catch (Throwable $error) {
        if (is_resource($output)) { fclose($output); $output = null; }
        if ($temporary && is_file($temporary)) { @unlink($temporary); }
        if (!($error instanceof TtsQuotaUnavailable)
            && !($error instanceof TtsRetryCooldownException)
            && !($error instanceof TtsGoogleDisabledException)
            && !in_array($error->getMessage(), ['monthly_quota', 'rate_limit'], true)) {
            tts_log_usage($directory, [
                'event' => 'api_error',
                'quota_refunded' => false,
                'location_id' => $locationId,
                'layer' => $layer,
                'lang' => $lang,
                'voice' => $provider->voice(),
                'model' => $provider->model(),
                'cache_key' => $key,
                'chars' => $chars,
                'bytes' => $bytes,
                'error' => $error->getMessage(),
            ]);
        }
        throw $error;
    } finally {
        if (is_resource($output)) {
            fclose($output);
        }
        if ($temporary && is_file($temporary)) {
            @unlink($temporary);
        }
        flock($keyLock, LOCK_UN);
        fclose($keyLock);
    }
}
