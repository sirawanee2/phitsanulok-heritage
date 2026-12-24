<?php
declare(strict_types=1);

/**
 * Pure policy for the proposed schema. Current Admin and public endpoints
 * never load it. Inputs must originate in the verified server-side repository.
 */
function experimental_publication_allowed(
    ?string $publication,
    string $chapter,
    string $revision,
    string $audioProfile,
    string $provider,
    array $allowedRealProviders,
    array $evidence,
    array $rights,
    DateTimeImmutable $now
): bool {
    if ($publication !== 'published' || $provider === 'mock' || $provider === ''
        || !in_array($provider, $allowedRealProviders, true)) return false;

    $latest = [];
    foreach ($evidence as $record) {
        if ($record['chapter'] !== $chapter || $record['revision'] !== $revision) continue;
        $kind = $record['kind'];
        if (!in_array($kind, ['language', 'real_tts'], true)) continue;
        if ($kind === 'real_tts' && ($record['provider'] !== $provider || $record['profile'] !== $audioProfile)) continue;
        if (!isset($latest[$kind]) || $record['id'] > $latest[$kind]['id']) $latest[$kind] = $record;
    }
    if (($latest['language']['outcome'] ?? '') !== 'accepted'
        || ($latest['real_tts']['outcome'] ?? '') !== 'accepted') return false;
    $grant = $rights[$latest['real_tts']['rights_id']] ?? null;
    if ($grant === null || $grant['provider'] !== $provider
        || !in_array($chapter, $grant['chapters'], true)) return false;
    return $grant['starts'] <= $now
        && ($grant['expires'] === null || $now < $grant['expires'])
        && ($grant['revoked'] === null || $now < $grant['revoked']);
}

