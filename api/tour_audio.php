<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/tts_support.php';
require __DIR__ . '/google_cloud_tts_provider.php';
require __DIR__ . '/admin_workflow.php';
require __DIR__ . '/revision_workflow.php';

require_method('GET');
$workflow = revision_workflow_config();
$settings = mock_tts_settings();
if (!$settings) {
    fail(404, 'audio_unavailable');
}

$locationId = (string) ($_GET['id'] ?? '');
$lang = (string) ($_GET['lang'] ?? '');
$layer = (string) ($_GET['layer'] ?? '');
$requestedRevision = (string) ($_GET['revision'] ?? '');

$allowedLangs = is_array($settings['allowed_langs'] ?? null) ? $settings['allowed_langs'] : ['th', 'en'];
if (!preg_match('/^[a-z0-9_]{1,80}$/', $locationId)
    || !in_array($lang, $allowedLangs, true)
    || !in_array($layer, ['overview', 'deep_dive'], true)) {
    fail(404, 'audio_unavailable');
}
if (($settings['pilot_only'] ?? false) === true && ($locationId !== TTS_PILOT || $lang !== 'th')) {
    fail(404, 'audio_unavailable');
}

$loadAuthorized = static function () use ($workflow, $locationId, $lang, $layer): ?array {
    $pdo = db();
    if ($workflow === null) {
        $query = $pdo->prepare('SELECT n.body, n.title, w.is_public FROM tour_narrations n
            LEFT JOIN tour_location_workflow w ON w.location_id = n.location_id
            WHERE n.location_id = ? AND n.lang = ? AND n.layer = ?');
        $query->execute([$locationId, $lang, $layer]);
        $chapter = $query->fetch();
        return $chapter && tour_location_visible($locationId, $chapter['is_public']) ? $chapter : null;
    }
    $query = $pdo->prepare('SELECT location_id, lang, layer, title, body FROM tour_narrations WHERE location_id = ? AND lang = ?');
    $query->execute([$locationId, $lang]);
    $chapters = array_column($query->fetchAll(), null, 'layer');
    if (!isset($chapters['overview'], $chapters['deep_dive'])) {
        return null;
    }
    foreach ($chapters as $chapter) {
        if (!revision_workflow_allowed($pdo, $chapter, $workflow)) {
            return null;
        }
    }
    return $chapters[$layer];
};

$chapter = $loadAuthorized();
if (!$chapter || trim((string) $chapter['title']) === '' || trim((string) $chapter['body']) === '') {
    fail(404, 'audio_unavailable');
}

$text = (string) $chapter['body'];
$revision = $workflow === null ? tts_revision($text) : content_revision((string) $chapter['title'], $text);
if ($requestedRevision === '' || !hash_equals($revision, $requestedRevision)) {
    fail(409, 'narration_changed');
}

try {
    // Active runtime stays on Mock while TTS_PROVIDER=mock and TTS_GOOGLE_ENABLED=false
    $provider = tts_create_provider($lang, $settings, app_config());
    $voiceProfile = [
        'language_code' => $provider->languageCode(),
        'voice' => $provider->voice(),
        'model' => $provider->model(),
    ];
    tts_validate_request($locationId, $layer, $lang, $text, $voiceProfile);
} catch (TtsGoogleDisabledException $disabledError) {
    fail(503, 'tts_provider_disabled');
} catch (TtsValidationException $validationError) {
    fail(400, $validationError->errorCode);
}

ignore_user_abort(true);
try {
    $directory = private_tts_directory((string) ($settings['directory'] ?? ''));
    $recheck = static function () use ($workflow, $loadAuthorized, $revision): bool {
        if ($workflow === null) {
            return true;
        }
        $current = $loadAuthorized();
        return $current !== null && hash_equals($revision, content_revision((string) $current['title'], (string) $current['body']));
    };

    $streamStarted = false;
    $result = tts_get_or_synthesize(
        $provider,
        $directory,
        $settings,
        $locationId,
        $layer,
        $lang,
        $text,
        static function (string $chunk, bool $isFirst) use ($provider, &$streamStarted): void {
            if ($isFirst) {
                while (ob_get_level() > 0) {
                    ob_end_clean();
                }
                header('Content-Type: ' . $provider->contentType());
                header('X-TTS-Cache: MISS');
                header('Cache-Control: public, max-age=31536000, immutable');
                header('X-Accel-Buffering: no');
                if ($provider->size() !== null) {
                    header('Content-Length: ' . $provider->size());
                }
                $streamStarted = true;
            }
            echo $chunk;
            flush();
        },
        $recheck
    );

    if ($result['status'] === 'hit') {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $provider->contentType());
        header('X-TTS-Cache: HIT');
        header('Cache-Control: public, max-age=31536000, immutable');
        header('Content-Length: ' . $result['size']);
        readfile($result['file']);
    }
} catch (TtsValidationException $error) {
    if (!headers_sent()) {
        fail(400, $error->errorCode);
    }
} catch (TtsQuotaUnavailable $error) {
    if (!headers_sent()) {
        fail(503, 'quota_unavailable');
    }
} catch (TtsRetryCooldownException $error) {
    if (!headers_sent()) {
        header('Retry-After: ' . max(1, (int) ($settings['timeout_cooldown_sec'] ?? TTS_DEFAULT_TIMEOUT_COOLDOWN_SEC)));
        fail(503, 'retry_cooldown');
    }
} catch (TtsGoogleDisabledException $error) {
    if (!headers_sent()) {
        fail(503, 'tts_provider_disabled');
    }
} catch (TtsPartialResponseException $error) {
    if (!headers_sent()) {
        fail(502, 'audio_partial_response');
    }
} catch (TtsProviderTimeout $error) {
    if (!headers_sent()) {
        fail(504, 'audio_upstream_timeout');
    }
} catch (TtsProviderHttpError $error) {
    if (!headers_sent()) {
        fail(503, 'audio_temporarily_unavailable');
    }
} catch (TtsProviderThrottle $error) {
    if (!headers_sent()) {
        fail(429, 'audio_temporarily_unavailable');
    }
} catch (Throwable $error) {
    if (!headers_sent()) {
        $code = (int) $error->getCode();
        if ($code === 429) {
            fail(429, $error->getMessage() ?: 'rate_limit');
        }
        if ($code === 404) {
            fail(404, 'audio_unavailable');
        }
        fail(503, in_array($error->getMessage(), ['audio_busy', 'audio_storage_full'], true) ? $error->getMessage() : 'audio_temporarily_unavailable');
    }
}
