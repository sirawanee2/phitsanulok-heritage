<?php
declare(strict_types=1);
require_once __DIR__ . '/content_revision.php';
require_once __DIR__ . '/experimental_publication_policy.php';

function revision_workflow_config(): ?array
{
    $config = app_config();
    $settings = $config['revision_workflow'] ?? [];
    if (($settings['enabled'] ?? false) !== true || PHP_SAPI !== 'cli-server'
        || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        || ($config['db']['host'] ?? '') !== '127.0.0.1' || (int) ($config['db']['port'] ?? 0) !== 33317
        || !preg_match('/^seed_test_final_[a-z0-9_]+$/D', $config['db']['name'] ?? '')) return null;
    return $settings;
}

function revision_workflow_allowed(PDO $pdo, array $chapter, array $settings, bool $publishing = false): bool
{
    $id = $chapter['location_id'];
    $key = "$id/{$chapter['lang']}/{$chapter['layer']}";
    $revision = content_revision($chapter['title'], $chapter['body']);
    if (trim($chapter['title']) === '' || trim($chapter['body']) === '') return false;
    $state = $pdo->prepare('SELECT state FROM tour_location_publication WHERE location_id=?');
    $state->execute([$id]);
    $status = $publishing ? 'published' : ($state->fetchColumn() ?: null);
    $stmt = $pdo->prepare('SELECT e.*, HEX(e.voice_profile_hash) AS profile, r.provider, r.scope,
        r.starts_at, r.expires_at, r.revoked_at FROM tour_narration_evidence e
        LEFT JOIN tour_provider_rights r USING (rights_id)
        WHERE e.location_id=? AND e.lang=? AND e.layer=? AND e.revision=UNHEX(?)');
    $stmt->execute([$id,$chapter['lang'],$chapter['layer'],$revision]);
    $evidence = $rights = [];
    $utc = new DateTimeZone('UTC');
    foreach ($stmt as $row) {
        $rightsId = $row['rights_id'];
        $evidence[] = ['chapter'=>$key,'revision'=>$revision,'id'=>(int)$row['evidence_id'],
            'kind'=>$row['evidence_kind'],'outcome'=>$row['outcome'],'provider'=>$row['provider'],
            'profile'=>strtolower($row['profile'] ?? ''),'rights_id'=>$rightsId];
        if ($rightsId !== null) {
            $rights[$rightsId] = ['provider'=>$row['provider'],'chapters'=>json_decode($row['scope'],true,512,JSON_THROW_ON_ERROR),
                'starts'=>new DateTimeImmutable($row['starts_at'],$utc),
                'expires'=>$row['expires_at'] ? new DateTimeImmutable($row['expires_at'],$utc) : null,
                'revoked'=>$row['revoked_at'] ? new DateTimeImmutable($row['revoked_at'],$utc) : null];
        }
    }
    $profile = $settings['profile'] ?? [];
    return experimental_publication_allowed($status,$key,$revision,
        audio_profile_revision($profile['provider'] ?? '',$profile['voice'] ?? '',$profile['model'] ?? '',
            $profile['format'] ?? '',$profile['settings'] ?? []),$profile['provider'] ?? '',
        $settings['allowed_providers'] ?? [],$evidence,$rights,new DateTimeImmutable('now',$utc));
}

