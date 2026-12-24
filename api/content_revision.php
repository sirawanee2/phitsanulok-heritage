<?php
declare(strict_types=1);

/** Hash exact UTF-8 bytes. NUL is reserved for framing. */
function content_revision(string $title, string $body): string
{
    foreach ([$title, $body] as $part) {
        if (str_contains($part, "\0") || !mb_check_encoding($part, 'UTF-8')) {
            throw new InvalidArgumentException('Invalid UTF-8 or reserved NUL in narration');
        }
    }
    return hash('sha256', $title . "\0" . $body);
}

/** Caller supplies the effective, allowlisted provider settings and defaults. */
function audio_profile_revision(string $provider, string $voice, string $model, string $format, array $settings): string
{
    ksort($settings, SORT_STRING);
    return hash('sha256', json_encode([$provider, $voice, $model, $format, $settings],
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
}

