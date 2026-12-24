<?php
declare(strict_types=1);

require_once __DIR__ . '/tts_support.php';

const GOOGLE_TTS_SYNTHESIZE_ENDPOINT = 'https://texttospeech.googleapis.com/v1/text:synthesize';
const GOOGLE_OAUTH_TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';
const GOOGLE_TTS_OAUTH_SCOPE = 'https://www.googleapis.com/auth/cloud-platform';
const GOOGLE_TTS_DEFAULT_TIMEOUT_SEC = 20;
const GOOGLE_TTS_DEFAULT_CONNECT_TIMEOUT_SEC = 5;
const GOOGLE_TTS_MIN_VALID_MP3_BYTES = 128;

/**
 * Feature flag resolver — defaults strictly to SAFE / DISABLED MODE:
 *   TTS_PROVIDER = 'mock'
 *   TTS_GOOGLE_ENABLED = false
 */
function tts_feature_flags(?array $config = null): array
{
    if ($config === null) {
        $config = function_exists('app_config') ? app_config() : [];
    }
    $ttsCfg = is_array($config['tts'] ?? null) ? $config['tts'] : [];

    $envProvider = getenv('TTS_PROVIDER');
    $provider = $ttsCfg['provider'] ?? ($envProvider !== false && $envProvider !== '' ? strtolower(trim($envProvider)) : 'mock');
    $provider = in_array($provider, ['mock', 'google'], true) ? $provider : 'mock';

    $envEnabled = getenv('TTS_GOOGLE_ENABLED');
    if (array_key_exists('google_enabled', $ttsCfg)) {
        $googleEnabled = $ttsCfg['google_enabled'] === true;
    } elseif ($envEnabled !== false) {
        $googleEnabled = in_array(strtolower(trim($envEnabled)), ['1', 'true', 'yes'], true);
    } else {
        $googleEnabled = false;
    }

    return [
        'provider' => $provider,
        'google_enabled' => $googleEnabled,
    ];
}

/**
 * Returns true ONLY when BOTH TTS_PROVIDER=google AND TTS_GOOGLE_ENABLED=true.
 */
function tts_google_is_enabled(?array $config = null): bool
{
    $flags = tts_feature_flags($config);
    return $flags['provider'] === 'google' && $flags['google_enabled'] === true;
}

/**
 * Backend HTTP transport abstraction so tests use MockTtsHttpTransport with ZERO real network calls.
 */
interface TtsHttpTransport
{
    /**
     * @param array<int, string> $headers
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    public function postJson(string $url, array $headers, string $jsonBody, int $timeoutSec, int $connectTimeoutSec): array;

    /**
     * @param array<int, string> $headers
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    public function postForm(string $url, array $headers, array $formFields, int $timeoutSec, int $connectTimeoutSec): array;

    public function isMock(): bool;
}

/**
 * Live HTTPS cURL transport — guarded by kill-switch when TTS_GOOGLE_ENABLED !== true.
 * Never performs automatic retries (prevents accidental double-billing on timeout).
 */
final class CurlTtsHttpTransport implements TtsHttpTransport
{
    public function __construct(private bool $liveAllowed = false) {}

    public function isMock(): bool
    {
        return false;
    }

    public function postJson(string $url, array $headers, string $jsonBody, int $timeoutSec, int $connectTimeoutSec): array
    {
        $headers[] = 'Content-Type: application/json; charset=utf-8';
        return $this->send($url, $headers, $jsonBody, $timeoutSec, $connectTimeoutSec);
    }

    public function postForm(string $url, array $headers, array $formFields, int $timeoutSec, int $connectTimeoutSec): array
    {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        return $this->send($url, $headers, http_build_query($formFields, '', '&', PHP_QUERY_RFC3986), $timeoutSec, $connectTimeoutSec);
    }

    private function send(string $url, array $headers, string $payload, int $timeoutSec, int $connectTimeoutSec): array
    {
        if (!$this->liveAllowed || !tts_google_is_enabled()) {
            throw new TtsGoogleDisabledException('Google Cloud TTS live transport is disabled (TTS_GOOGLE_ENABLED=false)');
        }
        if (!str_starts_with($url, 'https://')) {
            throw new RuntimeException('Only HTTPS endpoints are allowed for Google Cloud TTS');
        }
        if (!function_exists('curl_init')) {
            throw new RuntimeException('PHP cURL extension is required for live Google Cloud TTS');
        }

        $responseHeaders = [];
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Cannot initialize cURL handle');
        }
        try {
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => max(1, $connectTimeoutSec),
                CURLOPT_TIMEOUT => max(1, $timeoutSec),
                CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$responseHeaders): int {
                    $len = strlen($line);
                    $parts = explode(':', $line, 2);
                    if (count($parts) === 2) {
                        $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                    }
                    return $len;
                },
            ]);
            $body = curl_exec($ch);
            $errno = curl_errno($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

            if ($errno === CURLE_OPERATION_TIMEDOUT || $errno === CURLE_OPERATION_TIMEOUTED) {
                throw new TtsProviderTimeout('Google Cloud TTS request timed out (unknown_after_timeout)');
            }
            if ($body === false || $errno !== 0) {
                throw new TtsProviderTimeout('Google Cloud TTS transport error (errno ' . $errno . ')');
            }
            return ['status' => $status, 'body' => (string) $body, 'headers' => $responseHeaders];
        } finally {
            curl_close($ch);
        }
    }
}

/**
 * In-memory offline Mock HTTP Transport for deterministic testing (ZERO real network sockets).
 */
final class MockTtsHttpTransport implements TtsHttpTransport
{
    /** @var array<int, array<string, mixed>> */
    public array $capturedRequests = [];

    /** @var callable */
    private $handler;

    public function __construct(callable $handler)
    {
        $this->handler = $handler;
    }

    public function isMock(): bool
    {
        return true;
    }

    public function postJson(string $url, array $headers, string $jsonBody, int $timeoutSec, int $connectTimeoutSec): array
    {
        $req = [
            'method' => 'POST_JSON',
            'url' => $url,
            'headers' => $headers,
            'body' => $jsonBody,
            'json' => json_decode($jsonBody, true),
            'timeout_sec' => $timeoutSec,
            'connect_timeout_sec' => $connectTimeoutSec,
        ];
        $this->capturedRequests[] = $req;
        return ($this->handler)($req);
    }

    public function postForm(string $url, array $headers, array $formFields, int $timeoutSec, int $connectTimeoutSec): array
    {
        $req = [
            'method' => 'POST_FORM',
            'url' => $url,
            'headers' => $headers,
            'form' => $formFields,
            'timeout_sec' => $timeoutSec,
            'connect_timeout_sec' => $connectTimeoutSec,
        ];
        $this->capturedRequests[] = $req;
        return ($this->handler)($req);
    }
}

/**
 * Backend-only Google OAuth2 / ADC / Service Account authentication helper.
 * Rejects any credentials file placed inside DOCUMENT_ROOT or project web root.
 */
final class GoogleTtsAuthProvider
{
    private ?string $cachedToken = null;
    private int $cachedTokenExpiresAt = 0;

    /** @var null|callable(): string */
    private $customTokenProvider;

    public function __construct(
        private TtsHttpTransport $transport,
        private string $credentialsPath = '',
        ?callable $customTokenProvider = null,
        private int $timeoutSec = 10,
        private int $connectTimeoutSec = 5
    ) {
        $this->customTokenProvider = $customTokenProvider;
    }

    public function getAccessToken(?int $now = null): string
    {
        $now ??= time();
        if ($this->customTokenProvider !== null) {
            $token = trim((string) ($this->customTokenProvider)());
            if ($token === '') {
                throw new TtsProviderHttpError(401, 'Empty OAuth access token from custom provider');
            }
            return $token;
        }
        if ($this->cachedToken !== null && $now < $this->cachedTokenExpiresAt - 60) {
            return $this->cachedToken;
        }

        $path = $this->resolveCredentialsPath();
        $json = $this->loadCredentialsJson($path);
        $type = (string) ($json['type'] ?? '');

        if ($type === 'service_account') {
            return $this->exchangeServiceAccountJwt($json, $now);
        }
        if ($type === 'authorized_user') {
            return $this->exchangeAuthorizedUserRefreshToken($json, $now);
        }
        throw new TtsProviderHttpError(401, 'Unsupported Google ADC credential type');
    }

    private function resolveCredentialsPath(): string
    {
        $configured = trim($this->credentialsPath);
        if ($configured === '') {
            $env = getenv('GOOGLE_APPLICATION_CREDENTIALS');
            $configured = $env !== false ? trim($env) : '';
        }
        if ($configured === '') {
            throw new TtsProviderHttpError(401, 'Google credentials not configured (set GOOGLE_APPLICATION_CREDENTIALS or google_tts.credentials_path outside web root)');
        }
        $real = realpath($configured);
        if ($real === false || !is_file($real) || !is_readable($real)) {
            throw new TtsProviderHttpError(401, 'Google credentials file not found or unreadable');
        }
        $projectRoot = realpath(dirname(__DIR__));
        $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
        $norm = static fn(string $p): string => strtolower(str_replace('\\', '/', rtrim($p, '/\\'))) . '/';
        foreach (array_filter([$projectRoot, $docRoot]) as $forbiddenRoot) {
            if (str_starts_with($norm($real), $norm($forbiddenRoot))) {
                throw new TtsProviderHttpError(403, 'Security violation: Google credentials file must reside outside the web root');
            }
        }
        return $real;
    }

    private function loadCredentialsJson(string $path): array
    {
        $raw = @file_get_contents($path);
        if ($raw === false) {
            throw new TtsProviderHttpError(401, 'Failed to read Google credentials file');
        }
        try {
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new TtsProviderHttpError(401, 'Invalid Google credentials JSON');
        }
        return is_array($data) ? $data : [];
    }

    private function exchangeServiceAccountJwt(array $sa, int $now): string
    {
        $clientEmail = trim((string) ($sa['client_email'] ?? ''));
        $privateKey = (string) ($sa['private_key'] ?? '');
        $tokenUri = trim((string) ($sa['token_uri'] ?? GOOGLE_OAUTH_TOKEN_ENDPOINT));
        if ($clientEmail === '' || $privateKey === '' || !str_starts_with($tokenUri, 'https://')) {
            throw new TtsProviderHttpError(401, 'Incomplete Service Account credentials');
        }

        $b64url = static fn(string $v): string => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $header = $b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claim = $b64url(json_encode([
            'iss' => $clientEmail,
            'scope' => GOOGLE_TTS_OAUTH_SCOPE,
            'aud' => $tokenUri,
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));
        $signingInput = $header . '.' . $claim;
        $signature = '';
        if (!function_exists('openssl_sign') || !@openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new TtsProviderHttpError(401, 'Failed to sign Service Account JWT');
        }
        $jwt = $signingInput . '.' . $b64url($signature);

        $resp = $this->transport->postForm($tokenUri, [], [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ], $this->timeoutSec, $this->connectTimeoutSec);

        return $this->parseTokenResponse($resp, $now);
    }

    private function exchangeAuthorizedUserRefreshToken(array $adc, int $now): string
    {
        $clientId = trim((string) ($adc['client_id'] ?? ''));
        $clientSecret = trim((string) ($adc['client_secret'] ?? ''));
        $refreshToken = trim((string) ($adc['refresh_token'] ?? ''));
        if ($clientId === '' || $clientSecret === '' || $refreshToken === '') {
            throw new TtsProviderHttpError(401, 'Incomplete ADC authorized_user credentials');
        }
        $resp = $this->transport->postForm(GOOGLE_OAUTH_TOKEN_ENDPOINT, [], [
            'grant_type' => 'refresh_token',
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'refresh_token' => $refreshToken,
        ], $this->timeoutSec, $this->connectTimeoutSec);

        return $this->parseTokenResponse($resp, $now);
    }

    private function parseTokenResponse(array $resp, int $now): string
    {
        $status = (int) ($resp['status'] ?? 0);
        if ($status !== 200) {
            throw new TtsProviderHttpError($status === 403 ? 403 : 401, 'OAuth token exchange failed (HTTP ' . $status . ')');
        }
        try {
            $data = json_decode((string) ($resp['body'] ?? ''), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new TtsProviderHttpError(401, 'Invalid OAuth token response');
        }
        $token = trim((string) ($data['access_token'] ?? ''));
        $expiresIn = max(60, (int) ($data['expires_in'] ?? 3600));
        if ($token === '') {
            throw new TtsProviderHttpError(401, 'Missing access_token in OAuth response');
        }
        $this->cachedToken = $token;
        $this->cachedTokenExpiresAt = $now + $expiresIn;
        return $token;
    }
}

/**
 * Validates that binary audio bytes look like a genuine, non-truncated MP3 file
 * (ID3v2 tag header "ID3" OR valid MPEG Audio Frame Sync 0xFF 0xE0+).
 */
function tts_is_valid_mp3_bytes(string $bytes): bool
{
    $len = strlen($bytes);
    if ($len < GOOGLE_TTS_MIN_VALID_MP3_BYTES) {
        return false;
    }
    if (str_starts_with($bytes, 'ID3')) {
        return true;
    }
    $b0 = ord($bytes[0]);
    $b1 = ord($bytes[1]);
    // MPEG audio frame sync: 11 set bits (0xFF followed by top 3 bits 111 -> ($b1 & 0xE0) === 0xE0)
    // and valid MPEG layer bits (layer !== 00 -> ($b1 & 0x06) !== 0x00)
    return $b0 === 0xFF && (($b1 & 0xE0) === 0xE0) && (($b1 & 0x06) !== 0x00);
}

/**
 * Google Cloud Text-to-Speech (Chirp 3: HD) Provider implementing TtsProvider.
 * Uses SynthesizeSpeech API returning MP3 bytes, strictly enforcing:
 *   - Feature Flag Kill-Switch (TTS_PROVIDER=google && TTS_GOOGLE_ENABLED=true for live calls)
 *   - Official Chirp 3: HD Voice Allowlist (th-TH, en-US, cmn-CN)
 *   - 5,000-byte UTF-8 input validation
 *   - Strict HTTP status mapping (400, 401, 403, 429, 500, 503, Timeout, Partial MP3)
 *   - Zero automatic retries (prevents double-billing on uncertain timeout)
 */
final class GoogleCloudTtsProvider implements TtsProvider
{
    private string $lang;
    private string $languageCode;
    private string $voice;
    private string $model;
    private float $speakingRate;
    private ?int $sampleRateHertz;
    private string $projectId;
    private int $timeoutSec;
    private int $connectTimeoutSec;
    private string $endpoint;
    private TtsHttpTransport $transport;
    private GoogleTtsAuthProvider $auth;

    public function __construct(
        string $lang,
        array $voiceProfile,
        TtsHttpTransport $transport,
        GoogleTtsAuthProvider $auth,
        array $options = []
    ) {
        tts_validate_voice_profile($lang, $voiceProfile);
        if (($voiceProfile['model'] ?? '') !== 'chirp3-hd') {
            throw new TtsValidationException('model_not_allowlisted', 'GoogleCloudTtsProvider requires model chirp3-hd');
        }
        $this->lang = $lang;
        $this->languageCode = (string) $voiceProfile['language_code'];
        $this->voice = (string) $voiceProfile['voice'];
        $this->model = (string) $voiceProfile['model'];
        $this->speakingRate = (float) ($options['speaking_rate'] ?? 1.0);
        if ($this->speakingRate < 0.25 || $this->speakingRate > 2.0) {
            throw new TtsValidationException('invalid_speaking_rate', 'speaking_rate must be between 0.25 and 2.0');
        }
        $sr = $options['sample_rate_hertz'] ?? null;
        $this->sampleRateHertz = ($sr !== null && (int) $sr > 0) ? (int) $sr : null;
        $this->projectId = trim((string) ($options['project_id'] ?? ''));
        $this->timeoutSec = max(1, (int) ($options['timeout_sec'] ?? GOOGLE_TTS_DEFAULT_TIMEOUT_SEC));
        $this->connectTimeoutSec = max(1, (int) ($options['connect_timeout_sec'] ?? GOOGLE_TTS_DEFAULT_CONNECT_TIMEOUT_SEC));
        $this->endpoint = (string) ($options['endpoint'] ?? GOOGLE_TTS_SYNTHESIZE_ENDPOINT);
        $this->transport = $transport;
        $this->auth = $auth;
    }

    public function identity(): array
    {
        return [
            'google-cloud-tts',
            $this->languageCode,
            $this->model,
            $this->voice,
            'MP3',
            $this->speakingRate,
            $this->sampleRateHertz,
        ];
    }

    public function contentType(): string
    {
        return 'audio/mpeg';
    }

    public function fileExtension(): string
    {
        return 'mp3';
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
        return null; // Dynamic MP3 size per synthesis
    }

    /**
     * Build validated SynthesizeSpeech v1 JSON request payload.
     */
    public function buildRequestPayload(string $text): array
    {
        if (str_contains($text, "\0") || !mb_check_encoding($text, 'UTF-8')) {
            throw new TtsValidationException('invalid_encoding', 'Text must be valid UTF-8 without NUL bytes');
        }
        if (trim($text) === '') {
            throw new TtsValidationException('empty_text', 'Text must not be empty');
        }
        if (strlen($text) > TTS_MAX_BYTES_PER_REQUEST) {
            throw new TtsValidationException('payload_too_large', 'Text exceeds 5,000-byte SynthesizeSpeech limit');
        }
        $audioConfig = [
            'audioEncoding' => 'MP3',
            'speakingRate' => $this->speakingRate,
        ];
        if ($this->sampleRateHertz !== null) {
            $audioConfig['sampleRateHertz'] = $this->sampleRateHertz;
        }
        return [
            'input' => ['text' => $text],
            'voice' => [
                'languageCode' => $this->languageCode,
                'name' => $this->voice,
            ],
            'audioConfig' => $audioConfig,
        ];
    }

    /**
     * Calls SynthesizeSpeech once (zero automatic retries) and yields validated MP3 bytes.
     * Live execution is strictly blocked unless TTS_PROVIDER=google AND TTS_GOOGLE_ENABLED=true.
     *
     * @return iterable<string>
     */
    public function stream(string $text): iterable
    {
        if (!$this->transport->isMock() && !tts_google_is_enabled()) {
            throw new TtsGoogleDisabledException('Google Cloud TTS is disabled by feature flag (TTS_GOOGLE_ENABLED=false)');
        }

        $payload = $this->buildRequestPayload($text);
        $jsonBody = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $token = $this->auth->getAccessToken();

        $headers = [
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
        ];
        if ($this->projectId !== '') {
            $headers[] = 'x-goog-user-project: ' . $this->projectId;
        }

        $response = $this->transport->postJson(
            $this->endpoint,
            $headers,
            $jsonBody,
            $this->timeoutSec,
            $this->connectTimeoutSec
        );

        $status = (int) ($response['status'] ?? 0);
        $rawBody = (string) ($response['body'] ?? '');

        if ($status === 429) {
            throw new TtsProviderThrottle('Google Cloud TTS rate/quota exceeded (HTTP 429)');
        }
        if (in_array($status, [400, 401, 403, 500, 503], true)) {
            throw new TtsProviderHttpError($status, 'Google Cloud TTS returned HTTP ' . $status);
        }
        if ($status !== 200) {
            throw new TtsProviderHttpError($status > 0 ? $status : 502, 'Unexpected Google Cloud TTS HTTP status ' . $status);
        }

        try {
            $decoded = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            throw new TtsPartialResponseException('Truncated or invalid JSON response from Google Cloud TTS', 0, $e);
        }
        if (!is_array($decoded) || !is_string($decoded['audioContent'] ?? null) || trim($decoded['audioContent']) === '') {
            throw new TtsPartialResponseException('Missing audioContent in Google Cloud TTS response');
        }

        $mp3Bytes = base64_decode($decoded['audioContent'], true);
        if ($mp3Bytes === false || !tts_is_valid_mp3_bytes($mp3Bytes)) {
            throw new TtsPartialResponseException('Partial, corrupted, or non-MP3 audioContent received');
        }

        yield $mp3Bytes;
    }
}

/**
 * Provider Factory enforcing Feature Flags (SAFE / DISABLED default: mock).
 */
function tts_create_provider(string $lang, array $settings, ?array $appConfig = null, ?TtsHttpTransport $transport = null, ?GoogleTtsAuthProvider $auth = null): TtsProvider
{
    $flags = tts_feature_flags($appConfig);
    if ($flags['provider'] === 'google') {
        if ($flags['google_enabled'] !== true) {
            throw new TtsGoogleDisabledException('TTS_PROVIDER=google requested while TTS_GOOGLE_ENABLED=false');
        }
        $googleSettings = is_array(($appConfig['google_tts'] ?? null)) ? $appConfig['google_tts'] : ($settings['google_tts'] ?? []);
        $voices = is_array($googleSettings['voices'] ?? null) ? $googleSettings['voices'] : TTS_DEFAULT_VOICE_PROFILES;
        $voiceProfile = tts_voice_profile_for_lang($lang, ['voices' => $voices]);
        $httpTransport = $transport ?? new CurlTtsHttpTransport(true);
        $authProvider = $auth ?? new GoogleTtsAuthProvider(
            $httpTransport,
            (string) ($googleSettings['credentials_path'] ?? '')
        );
        return new GoogleCloudTtsProvider($lang, $voiceProfile, $httpTransport, $authProvider, [
            'project_id' => (string) ($googleSettings['project_id'] ?? ''),
            'speaking_rate' => (float) ($googleSettings['speaking_rate'] ?? 1.0),
            'sample_rate_hertz' => $googleSettings['sample_rate_hertz'] ?? null,
            'timeout_sec' => (int) ($googleSettings['timeout_sec'] ?? GOOGLE_TTS_DEFAULT_TIMEOUT_SEC),
            'connect_timeout_sec' => (int) ($googleSettings['connect_timeout_sec'] ?? GOOGLE_TTS_DEFAULT_CONNECT_TIMEOUT_SEC),
        ]);
    }

    // Default safe path: MockTtsProvider
    $voiceProfile = tts_voice_profile_for_lang($lang, $settings);
    return new MockTtsProvider(
        (int) ($settings['frequency'] ?? 440),
        (string) ($settings['test_fault'] ?? ''),
        $voiceProfile['language_code'],
        $voiceProfile['voice'],
        $voiceProfile['model'],
        (int) ($settings['chunk_delay_us'] ?? 200000)
    );
}
