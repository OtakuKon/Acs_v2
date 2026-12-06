<?php
declare(strict_types=1);

require __DIR__.'/db.php';
require_once __DIR__.'/app/sync_apply.php';

header('Content-Type: application/json; charset=utf-8');

function syncResponse(array $payload, int $status=200): never
{
    http_response_code($status);
    echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $raw = file_get_contents('php://input') ?: '';
    $body = $raw !== '' ? json_decode($raw,true,512,JSON_THROW_ON_ERROR) : [];
    if (!is_array($body)) $body=[];
    $action = (string)($body['action'] ?? $_GET['action'] ?? '');
    $deviceId = (string)($body['device_id'] ?? ($_SERVER['HTTP_X_ERP_SYNC_DEVICE'] ?? ''));
    $secret = (string)($body['secret'] ?? ($_SERVER['HTTP_X_ERP_SYNC_SECRET'] ?? ''));
    $device = erpSyncAuthenticate($pdo,$deviceId,$secret);

    if ($action === 'pull') {
        $events = erpSyncPull($pdo,$deviceId,(int)($body['after_sequence'] ?? 0),(int)($body['limit'] ?? 100),(int)$device['branch_id']);
        $cursor = $events ? (int)$events[count($events)-1]['sequence_no'] : (int)($body['after_sequence'] ?? 0);
        syncResponse(['ok'=>true,'action'=>'pull','cursor'=>$cursor,'events'=>$events]);
    }

    if ($action === 'push') {
        $events = $body['events'] ?? [];
        if (!is_array($events) || count($events)>500) syncResponse(['ok'=>false,'error'=>'events must contain at most 500 records'],422);
        $results=[];
        $pdo->beginTransaction();
        try {
            foreach ($events as $event) $results[] = erpSyncRecordIncoming($pdo,(array)$event,$deviceId);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        syncResponse(['ok'=>true,'action'=>'push','results'=>$results]);
    }

    if ($action === 'ack') {
        $stream = trim((string)($body['stream'] ?? 'default'));
        $sequence = max(0,(int)($body['sequence'] ?? 0));
        $pdo->prepare('INSERT INTO erp_sync_cursors(consumer_id,stream_name,last_sequence_no) VALUES(?,?,?) ON DUPLICATE KEY UPDATE last_sequence_no=GREATEST(last_sequence_no,VALUES(last_sequence_no))')->execute([$deviceId,$stream,$sequence]);
        syncResponse(['ok'=>true,'action'=>'ack','stream'=>$stream,'sequence'=>$sequence]);
    }

    if ($action === 'apply') {
        syncResponse(['ok'=>true,'action'=>'apply','results'=>erpSyncApplyPending($pdo,$deviceId,(int)($body['limit'] ?? 50))]);
    }

    syncResponse(['ok'=>false,'error'=>'Unknown sync action.'],400);
} catch (JsonException|InvalidArgumentException $e) {
    syncResponse(['ok'=>false,'error'=>$e->getMessage()],422);
} catch (Throwable $e) {
    syncResponse(['ok'=>false,'error'=>$e->getMessage()],401);
}
