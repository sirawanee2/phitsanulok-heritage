<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/revision_workflow.php';
require_method('POST');
$settings = revision_workflow_config();
if (!$settings) fail(404, 'workflow_unavailable');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_start();
if (empty($_SESSION['admin'])) fail(403, 'admin_required');
$token = $_POST['csrf'] ?? null;
if (!is_string($token) || !hash_equals($_SESSION['csrf'] ?? '', $token)) fail(403, 'invalid_csrf');
$_SESSION['workflow_actor'] ??= $settings['session_actor'] ?? null;
$recorder = $_SESSION['workflow_actor'];
if (!is_string($recorder) || $recorder === '') fail(403, 'recorder_unavailable');
session_write_close();

$action = $_POST['action'] ?? '';
$id = $_POST['id'] ?? '';
if (!is_string($id) || !preg_match('/^[a-z0-9_-]{1,80}$/D', $id)
    || !in_array($action, ['record','publish','suspend'], true)) fail(422, 'invalid_action');
$db = db();
try {
    $db->beginTransaction();
    $lock = $db->prepare('SELECT id FROM tour_locations WHERE id=? FOR UPDATE');
    $lock->execute([$id]);
    if (!$lock->fetchColumn()) throw new DomainException('unknown_location');
    if ($action === 'record') {
        $lang = $_POST['lang'] ?? '';
        $layer = $_POST['layer'] ?? '';
        $kind = $_POST['kind'] ?? '';
        $outcome = $_POST['outcome'] ?? '';
        $reviewer = $_POST['reviewer_ref'] ?? null;
        $reference = $_POST['evidence_ref'] ?? null;
        if (!in_array($lang, ['th'], true) || !in_array($layer, ['overview','deep_dive'], true)
            || !in_array($kind, ['language','real_tts'], true)
            || !in_array($outcome, ['accepted','changes_required'], true)
            || !is_string($reviewer) || trim($reviewer) === '' || mb_strlen($reviewer)>160
            || !is_string($reference) || trim($reference) === '' || mb_strlen($reference)>255) {
            throw new DomainException('invalid_evidence');
        }
        $q=$db->prepare('SELECT title,body FROM tour_narrations WHERE location_id=? AND lang=? AND layer=? FOR UPDATE');
        $q->execute([$id,$lang,$layer]);
        $chapter=$q->fetch();
        if (!$chapter || trim($chapter['title'])==='' || trim($chapter['body'])==='') throw new DomainException('missing_chapter');
        $revision=content_revision($chapter['title'],$chapter['body']);
        if (($_POST['revision'] ?? null) !== $revision) throw new DomainException('revision_changed');
        $profileHash=$rights=null;
        if ($kind==='real_tts') {
            $profile=$settings['profile'] ?? [];
            // Simulated evidence uses a dedicated provider identifier in the isolated lab.
            if (($profile['provider'] ?? '') !== 'fixture-real' || !in_array('fixture-real',$settings['allowed_providers'] ?? [],true)
                || ($_POST['provider'] ?? 'fixture-real') !== 'fixture-real') throw new DomainException('provider_unavailable');
            $rights=filter_var($_POST['rights_id'] ?? '',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $grant=$db->prepare("SELECT rights_id FROM tour_provider_rights WHERE rights_id=? AND provider='fixture-real' FOR SHARE");
            $grant->execute([$rights]);
            if (!$rights || !$grant->fetchColumn()) throw new DomainException('missing_rights');
            $profileHash=audio_profile_revision($profile['provider'],$profile['voice'],$profile['model'],$profile['format'],$profile['settings'] ?? []);
        }
        $insert=$db->prepare('INSERT INTO tour_narration_evidence
            (location_id,lang,layer,revision,evidence_kind,outcome,reviewer_ref,recorded_by,evidence_ref,recorded_at,rights_id,voice_profile_hash)
            VALUES(?,?,?,UNHEX(?),?,?,?,?,?,UTC_TIMESTAMP(3),?,UNHEX(?))');
        $insert->execute([$id,$lang,$layer,$revision,$kind,$outcome,$reviewer,$recorder,$reference,$rights,$profileHash]);
    } else {
        if (($_POST['confirm'] ?? '') !== 'yes') throw new DomainException('confirmation_required');
        if ($action==='publish') {
            $q=$db->prepare("SELECT location_id,lang,layer,title,body FROM tour_narrations WHERE location_id=? AND lang='th' FOR UPDATE");
            $q->execute([$id]);
            $chapters=$q->fetchAll();
            if (count($chapters)!==2) throw new DomainException('evidence_incomplete');
            foreach ($chapters as $chapter) {
                if (!revision_workflow_allowed($db,$chapter,$settings,true)) throw new DomainException('evidence_incomplete');
            }
        }
        $state=$action==='publish'?'published':'suspended';
        $upsert=$db->prepare('INSERT INTO tour_location_publication VALUES(?,?,?,UTC_TIMESTAMP(3))
            ON DUPLICATE KEY UPDATE state=?, changed_by=?, changed_at=UTC_TIMESTAMP(3)');
        $upsert->execute([$id,$state,$recorder,$state,$recorder]);
    }
    $db->commit();
} catch (DomainException | InvalidArgumentException $error) {
    if ($db->inTransaction()) $db->rollBack();
    fail(409,$error->getMessage());
} finally {
    if ($db->inTransaction()) $db->rollBack();
}
json_response(200,['success'=>true]);

