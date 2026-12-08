<?php
require_once __DIR__.'/config.php';

function user_summary(int $uid, ?string $month=null): array {
    $month = $month ?: date('Y-m');
    $start = $month.'-01';
    $end = date('Y-m-t', strtotime($start));
    $q=db()->prepare("SELECT transaction_type, COALESCE(SUM(amount),0) total FROM transactions WHERE user_id=? AND transaction_date BETWEEN ? AND ? GROUP BY transaction_type");
    $q->execute([$uid,$start,$end]); $tot=['income'=>0.0,'expense'=>0.0];
    foreach($q as $r) $tot[$r['transaction_type']] = (float)$r['total'];
    $q=db()->prepare("SELECT c.name, SUM(t.amount) total FROM transactions t JOIN categories c ON c.id=t.category_id WHERE t.user_id=? AND t.transaction_type='expense' AND t.transaction_date BETWEEN ? AND ? GROUP BY c.id,c.name ORDER BY total DESC LIMIT 8");
    $q->execute([$uid,$start,$end]); $byCategory=$q->fetchAll();
    $q=db()->prepare("SELECT COUNT(*) FROM transactions WHERE user_id=? AND transaction_date BETWEEN ? AND ?");
    $q->execute([$uid,$start,$end]); $count=(int)$q->fetchColumn();
    $q=db()->prepare("SELECT COALESCE(SUM(current_amount),0) FROM savings_goals WHERE user_id=?");
    $q->execute([$uid]); $saved=(float)$q->fetchColumn();
    return ['month'=>$month,'income'=>$tot['income'],'expenses'=>$tot['expense'],
        'net'=>$tot['income']-$tot['expense'],'transactions'=>$count,
        'savings_total'=>$saved,'expense_categories'=>$byCategory];
}

function publish_event(int $uid, string $type, array $payload): void {
    $q = db()->prepare("INSERT INTO integration_events(user_id,event_type,payload) VALUES(?,?,?)");
    $q->execute([$uid, $type, json_encode($payload, JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
}

function api_user(): ?int {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer ([A-Za-z0-9_-]{40,})$/', $header, $m)) return null;
    $q = db()->prepare('SELECT user_id FROM api_tokens WHERE token_hash=? AND revoked_at IS NULL');
    $q->execute([hash('sha256', $m[1])]);
    $id = $q->fetchColumn();
    return $id === false ? null : (int)$id;
}
function ai_response(string $instructions, string $input): string {
    $key=getenv('OPENAI_API_KEY');
    if (!$key) throw new RuntimeException('AI is not configured. Set OPENAI_API_KEY on the PHP server.');
    $model=getenv('OPENAI_MODEL') ?: 'gpt-6.2-astra';
    $payload=json_encode(['model'=>$model,'instructions'=>$instructions,'input'=>$input], JSON_UNESCAPED_UNICODE);
    $ch=curl_init('https://api.openai.com/v1/responses');
    curl_setopt_array($ch,[
        CURLOPT_POST=>true, CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>45,
        CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.$key],
        CURLOPT_POSTFIELDS=>$payload
    ]);
    $raw=curl_exec($ch); $err=curl_error($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
    if ($raw===false) throw new RuntimeException('AI request failed: '.$err);
    $data=json_decode($raw,true);
    if ($status>=400) throw new RuntimeException($data['error']['message'] ?? 'AI service returned HTTP '.$status);
    $text='';
    foreach(($data['output'] ?? []) as $item) {
        if (($item['type'] ?? '')==='message') foreach(($item['content'] ?? []) as $part)
            if (($part['type'] ?? '')==='output_text') $text.=$part['text'];
    }
    return trim($text) ?: 'The AI service returned no text.';
}
function layout_header(string $title): void {
    $u=current_user();
    ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?=e($title)?> · <?=APP_NAME?></title><link rel="stylesheet" href="style.css"></head><body>
    <header class="top"><a class="brand" href="index.php">₱ MTS</a><?php if($u): ?><nav>
    <a href="index.php">Dashboard</a><a href="index.php?page=transactions">Transactions</a><a href="index.php?page=import">Import/Export</a><a href="index.php?page=budgets">Budgets</a><a href="index.php?page=savings">Savings</a><a href="index.php?page=integration">Integration</a><a href="index.php?page=ai">AI Assistant</a><a href="index.php?page=report">AI Report</a><a href="index.php?page=logout">Logout</a>
    </nav><?php endif; ?></header><main class="wrap"><h1><?=e($title)?></h1><?php
}
function layout_footer(): void { ?></main><footer>Money Tracking System · Educational project</footer></body></html><?php }
