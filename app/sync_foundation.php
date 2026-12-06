<?php
/**
 * Additive synchronization foundation. Business writes remain local until a
 * sync transport is deliberately enabled; this file only prepares the outbox.
 */
function erpSyncUuid(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

function erpEnsureSyncFoundation(PDO $pdo): void
{
    $key = '20261206_sync_foundation';
    $check = $pdo->prepare('SELECT 1 FROM erp_schema_migrations WHERE migration_key=? LIMIT 1');
    $check->execute([$key]);
    if ($check->fetchColumn()) return;

    $pdo->exec(file_get_contents(__DIR__.'/../migrations/20261206_sync_foundation.sql'));
    $pdo->prepare('INSERT INTO erp_schema_migrations(migration_key) VALUES(?)')->execute([$key]);
}

function erpSyncDeviceId(PDO $pdo): string
{
    $row = $pdo->query("SELECT config_value FROM erp_sync_local_config WHERE config_key='device_id' LIMIT 1")->fetchColumn();
    if ($row) return (string)$row;
    $deviceId = erpSyncUuid();
    $pdo->prepare('INSERT INTO erp_sync_local_config(config_key,config_value) VALUES(?,?)')->execute(['device_id',$deviceId]);
    return $deviceId;
}

function erpSyncRegisterDevice(PDO $pdo, int $branchId=1, string $mode='hybrid'): string
{
    $deviceId = erpSyncDeviceId($pdo);
    $name = gethostname() ?: 'ACS ERP device';
    $pdo->prepare('INSERT INTO erp_sync_devices(device_id,branch_id,device_name,device_mode,last_seen_at) VALUES(?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE branch_id=VALUES(branch_id),device_name=VALUES(device_name),device_mode=VALUES(device_mode),last_seen_at=NOW(),is_active=1')->execute([$deviceId,$branchId,$name,$mode]);
    return $deviceId;
}

function erpSyncSharedSecret(PDO $pdo): string
{
    $secret = $pdo->query("SELECT config_value FROM erp_sync_local_config WHERE config_key='sync_shared_secret' LIMIT 1")->fetchColumn();
    if ($secret !== false && strlen((string)$secret) >= 32) return (string)$secret;
    $secret = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO erp_sync_local_config(config_key,config_value) VALUES(?,?) ON DUPLICATE KEY UPDATE config_value=VALUES(config_value)')->execute(['sync_shared_secret',$secret]);
    return $secret;
}

function erpSyncAuthenticate(PDO $pdo, string $deviceId, string $secret): array
{
    if ($deviceId === '' || $secret === '' || !hash_equals(erpSyncSharedSecret($pdo), $secret)) {
        throw new RuntimeException('Invalid synchronization credentials.');
    }
    $stmt = $pdo->prepare('SELECT * FROM erp_sync_devices WHERE device_id=? AND is_active=1 LIMIT 1');
    $stmt->execute([$deviceId]);
    $device = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$device) throw new RuntimeException('Unknown or inactive synchronization device.');
    $pdo->prepare('UPDATE erp_sync_devices SET last_seen_at=NOW() WHERE device_id=?')->execute([$deviceId]);
    return $device;
}

function erpSyncRegisterRemoteDevice(PDO $pdo, string $deviceId, int $branchId, string $name='Remote device', string $mode='hybrid'): void
{
    if (!preg_match('/^[0-9a-f-]{36}$/i', $deviceId)) throw new InvalidArgumentException('Invalid origin device id.');
    $pdo->prepare('INSERT INTO erp_sync_devices(device_id,branch_id,device_name,device_mode,last_seen_at) VALUES(?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE branch_id=VALUES(branch_id),device_name=VALUES(device_name),device_mode=VALUES(device_mode),last_seen_at=NOW(),is_active=1')->execute([$deviceId,$branchId,mb_substr($name,0,120),in_array($mode,['online','offline','hybrid'],true)?$mode:'hybrid']);
}

function erpSyncPull(PDO $pdo, string $deviceId, int $afterSequence, int $limit, int $branchId): array
{
    $limit = max(1,min(500,$limit));
    $stmt = $pdo->prepare("SELECT sequence_no,event_id,entity_id,origin_device_id,branch_id,table_name,record_key,operation,payload,base_version,row_version,occurred_at,sync_status FROM erp_sync_changes WHERE sequence_no>? AND branch_id=? AND origin_device_id<>? AND sync_status IN ('pending','sent') ORDER BY sequence_no ASC LIMIT {$limit}");
    $stmt->execute([max(0,$afterSequence),$branchId,$deviceId]);
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($events as &$event) $event['payload'] = $event['payload'] ? json_decode($event['payload'],true) : [];
    unset($event);
    return $events;
}

function erpSyncRecordIncoming(PDO $pdo, array $event, string $consumerDeviceId): array
{
    foreach (['event_id','entity_id','origin_device_id','table_name','record_key','operation'] as $key) {
        if (!isset($event[$key]) || $event[$key] === '') throw new InvalidArgumentException("Missing sync event field: {$key}");
    }
    if (!in_array($event['operation'],['create','update','delete'],true)) throw new InvalidArgumentException('Invalid sync operation.');
    erpSyncRegisterRemoteDevice($pdo,(string)$event['origin_device_id'],(int)($event['branch_id'] ?? 1),(string)($event['origin_device_name'] ?? 'Remote device'),(string)($event['origin_device_mode'] ?? 'hybrid'));
    $exists = $pdo->prepare('SELECT sequence_no FROM erp_sync_changes WHERE event_id=? LIMIT 1');
    $exists->execute([(string)$event['event_id']]);
    if ($exists->fetchColumn()) return ['event_id'=>$event['event_id'],'status'=>'duplicate'];

    $latest = $pdo->prepare('SELECT payload,row_version,event_id FROM erp_sync_changes WHERE entity_id=? AND branch_id=? ORDER BY sequence_no DESC LIMIT 1');
    $latest->execute([(string)$event['entity_id'],(int)($event['branch_id'] ?? 1)]);
    $local = $latest->fetch(PDO::FETCH_ASSOC);
    $incomingBase = isset($event['base_version']) && $event['base_version'] !== null ? (int)$event['base_version'] : null;
    $isConflict = $local && $incomingBase !== null && (int)$local['row_version'] !== $incomingBase && $local['event_id'] !== $event['event_id'];
    $payload = $event['payload'] ?? [];
    $status = $isConflict ? 'conflict' : 'pending';
    $pdo->prepare('INSERT INTO erp_sync_changes(event_id,entity_id,origin_device_id,branch_id,table_name,record_key,operation,payload,base_version,row_version,sync_status,last_error) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')->execute([
        (string)$event['event_id'],(string)$event['entity_id'],(string)$event['origin_device_id'],(int)($event['branch_id'] ?? 1),(string)$event['table_name'],(string)$event['record_key'],(string)$event['operation'],json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$incomingBase,(int)($event['row_version'] ?? 1),$status,$isConflict?'Awaiting manual conflict resolution':null
    ]);
    if ($isConflict) {
        $pdo->prepare('INSERT INTO erp_sync_conflicts(event_id,entity_id,table_name,record_key,local_payload,incoming_payload,local_version,incoming_version) VALUES(?,?,?,?,?,?,?,?)')->execute([
            (string)$event['event_id'],(string)$event['entity_id'],(string)$event['table_name'],(string)$event['record_key'],$local['payload'],json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),(int)$local['row_version'],(int)($event['row_version'] ?? 1)
        ]);
    }
    return ['event_id'=>$event['event_id'],'status'=>$status];
}

function erpSyncQueueChange(PDO $pdo, string $tableName, string $recordKey, string $operation, array $payload=[], ?string $entityId=null, ?int $baseVersion=null, int $branchId=1): string
{
    if (!in_array($operation,['create','update','delete'],true)) throw new InvalidArgumentException('Invalid sync operation.');
    $deviceId = erpSyncRegisterDevice($pdo,$branchId);
    $entityId ??= erpSyncUuid();
    $eventId = erpSyncUuid();
    $pdo->prepare('INSERT INTO erp_sync_changes(event_id,entity_id,origin_device_id,branch_id,table_name,record_key,operation,payload,base_version) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$eventId,$entityId,$deviceId,$branchId,$tableName,$recordKey,$operation,json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$baseVersion]);
    return $eventId;
}

function erpSyncStableEntityId(string $scope, string $recordKey): string
{
    $hex = sha1($scope.'|'.$recordKey);
    $hex[12] = '5';
    $hex[16] = dechex((hexdec($hex[16]) & 0x3) | 0x8);
    return substr($hex,0,8).'-'.substr($hex,8,4).'-'.substr($hex,12,4).'-'.substr($hex,16,4).'-'.substr($hex,20,12);
}

function erpSyncQueueAggregate(PDO $pdo, string $aggregateName, string $recordKey, array $payload, int $branchId=1): string
{
    $entityId = erpSyncStableEntityId($aggregateName.':'.$branchId, $recordKey);
    $check = $pdo->prepare('SELECT operation FROM erp_sync_changes WHERE table_name=? AND record_key=? AND branch_id=? ORDER BY sequence_no DESC LIMIT 1');
    $check->execute([$aggregateName,$recordKey,$branchId]);
    $operation = $check->fetchColumn() ? 'update' : 'create';
    return erpSyncQueueChange($pdo,$aggregateName,$recordKey,$operation,$payload,$entityId,null,$branchId);
}

function erpSyncQueueAggregateDelete(PDO $pdo, string $aggregateName, string $recordKey, array $payload=[], int $branchId=1): string
{
    $entityId=erpSyncStableEntityId($aggregateName.':'.$branchId,$recordKey);
    return erpSyncQueueChange($pdo,$aggregateName,$recordKey,'delete',$payload,$entityId,null,$branchId);
}
