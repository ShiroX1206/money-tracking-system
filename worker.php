<?php
// CLI event subscriber. Use --loop for a continuously running worker.
define('MTS_SKIP_SESSION', true);
require_once __DIR__.'/src/helpers.php';
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }

function process_events(): int {
    $processed=0;
    for ($i=0;$i<50;$i++) {
        $db=db(); $eventId=null; $db->beginTransaction();
        try {
            // No SKIP LOCKED: workers must process the oldest pending event first so
            // a later transaction.deleted event cannot be applied before its create.
            $event=$db->query("SELECT id,user_id,event_type,payload FROM integration_events WHERE status='pending' AND attempts<3 ORDER BY id LIMIT 1 FOR UPDATE")->fetch();
            if (!$event) { $db->commit(); break; }
            $eventId=(int)$event['id']; $payload=json_decode($event['payload'],true,512,JSON_THROW_ON_ERROR);
            if ($event['event_type']==='transaction.created' || $event['event_type']==='transaction.updated') {
                foreach(['transaction_id','type','amount','date'] as $key) if (!array_key_exists($key,$payload)) throw new RuntimeException('Event payload is incomplete.');
                if (!in_array($payload['type'],['income','expense'],true) || !is_numeric($payload['amount']) || !valid_iso_date((string)$payload['date'])) throw new RuntimeException('Event payload is invalid.');
                $q=$db->prepare('DELETE FROM integration_metrics WHERE transaction_id=? AND user_id=?'); $q->execute([(int)$payload['transaction_id'],(int)$event['user_id']]);
                $q=$db->prepare('INSERT INTO integration_metrics(event_id,transaction_id,user_id,transaction_type,amount,transaction_date) VALUES(?,?,?,?,?,?)');
                $q->execute([$eventId,(int)$payload['transaction_id'],(int)$event['user_id'],$payload['type'],(float)$payload['amount'],$payload['date']]);
            } elseif ($event['event_type']==='transaction.deleted') {
                if (empty($payload['transaction_id'])) throw new RuntimeException('Event payload is incomplete.');
                $q=$db->prepare('DELETE FROM integration_metrics WHERE transaction_id=? AND user_id=?'); $q->execute([(int)$payload['transaction_id'],(int)$event['user_id']]);
            } else throw new RuntimeException('No subscriber handles this event type.');
            $q=$db->prepare("UPDATE integration_events SET status='processed',attempts=attempts+1,processed_at=NOW() WHERE id=?"); $q->execute([$eventId]);
            $db->commit(); $processed++; fwrite(STDOUT,'Processed event '.$eventId.PHP_EOL);
        } catch(Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            if ($eventId!==null) {
                $q=$db->prepare("UPDATE integration_events SET attempts=attempts+1,status=IF(attempts>=3,'failed','pending') WHERE id=? AND status='pending'"); $q->execute([$eventId]);
            }
            fwrite(STDERR,'Event processing failed; retry will be attempted when eligible.'.PHP_EOL);
        }
    }
    return $processed;
}

$loop=in_array('--loop',$argv,true);
do { $n=process_events(); if (!$loop) break; if ($n===0) sleep(2); } while (true);
