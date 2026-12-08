<?php
// Run from CLI (or schedule via cron/Task Scheduler). This is a local durable queue demo.
require_once __DIR__.'/helpers.php';
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
$q=db()->query("SELECT id,event_type,payload FROM integration_events WHERE status='pending' ORDER BY id LIMIT 50");
foreach($q as $event) {
    $lock=db()->prepare("UPDATE integration_events SET status='failed',attempts=attempts+1 WHERE id=? AND status='pending'"); $lock->execute([$event['id']]);
    if (!$lock->rowCount()) continue;
    try {
        $payload=json_decode($event['payload'],true,512,JSON_THROW_ON_ERROR);
        // Subscriber placeholder: route event_type to analytics, audit, or external broker adapter here.
        if (!in_array($event['event_type'],['transaction.created'],true)) throw new RuntimeException('No subscriber for event type.');
        fwrite(STDOUT, json_encode(['event'=>$event['event_type'],'payload'=>$payload],JSON_UNESCAPED_UNICODE).PHP_EOL);
        $done=db()->prepare("UPDATE integration_events SET status='processed',processed_at=NOW() WHERE id=?"); $done->execute([$event['id']]);
    } catch(Throwable $e) {
        $retry=db()->prepare("UPDATE integration_events SET status=IF(attempts<3,'pending','failed') WHERE id=?"); $retry->execute([$event['id']]);
        fwrite(STDERR,'Event '.$event['id'].' failed: '.$e->getMessage().PHP_EOL);
    }
}
