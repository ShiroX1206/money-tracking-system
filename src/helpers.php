<?php
require_once __DIR__.'/config.php';

function valid_iso_date(string $value): bool {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors=DateTimeImmutable::getLastErrors();
    return $date !== false && $date->format('Y-m-d') === $value && ($errors===false || ($errors['warning_count']===0 && $errors['error_count']===0));
}

function user_summary(int $uid, ?string $month=null): array {
    $month = $month ?: date('Y-m');
    if (!preg_match('/^\d{4}-\d{2}$/', $month) || !valid_iso_date($month.'-01')) $month = date('Y-m');
    $start = $month.'-01';
    $end = date('Y-m-t', strtotime($start));
    $q=db()->prepare("SELECT transaction_type, COALESCE(SUM(amount),0) total FROM transactions WHERE user_id=? AND transaction_date BETWEEN ? AND ? GROUP BY transaction_type");
    $q->execute([$uid,$start,$end]); $tot=['income'=>0.0,'expense'=>0.0];
    foreach($q as $r) $tot[$r['transaction_type']] = (float)$r['total'];
    $q=db()->prepare("SELECT c.name, SUM(t.amount) total FROM transactions t JOIN categories c ON c.id=t.category_id WHERE t.user_id=? AND t.transaction_type='expense' AND t.transaction_date BETWEEN ? AND ? GROUP BY c.id,c.name ORDER BY total DESC LIMIT 8");
    $q->execute([$uid,$start,$end]); $byCategory=$q->fetchAll();
    foreach($byCategory as &$category) $category['total']=(float)$category['total'];
    unset($category);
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

function audit_log(?int $uid, string $action): void {
    $q=db()->prepare('INSERT INTO audit_logs(user_id,action) VALUES(?,?)');
    $q->execute([$uid,$action]);
}

function save_transaction(int $uid, int $categoryId, string $type, float $amount, string $date, string $description=''): int {
    if (!in_array($type,['income','expense'],true) || $amount<=0 || !is_finite($amount) || $amount>MTS_MAX_AMOUNT || !valid_iso_date($date)) throw new InvalidArgumentException('Transaction values are invalid.');
    $q=db()->prepare('SELECT id FROM categories WHERE id=? AND (user_id=? OR user_id IS NULL) AND type=?');
    $q->execute([$categoryId,$uid,$type]);
    if (!$q->fetchColumn()) throw new InvalidArgumentException('Category is unavailable for this transaction.');
    $q=db()->prepare('INSERT INTO transactions(user_id,category_id,transaction_type,amount,description,transaction_date) VALUES(?,?,?,?,?,?)');
    $q->execute([$uid,$categoryId,$type,$amount,substr($description,0,255),$date]);
    $id=(int)db()->lastInsertId();
    publish_event($uid,'transaction.created',['transaction_id'=>$id,'type'=>$type,'amount'=>$amount,'date'=>$date]);
    return $id;
}

function api_identity(): ?array {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer ([A-Za-z0-9_-]{40,})$/', $header, $m)) return null;
    $q = db()->prepare('SELECT t.user_id,p.scope,p.expires_at FROM api_tokens t JOIN api_token_policies p ON p.token_id=t.id WHERE t.token_hash=? AND t.revoked_at IS NULL AND p.expires_at>NOW()');
    $q->execute([hash('sha256', $m[1])]);
    $identity=$q->fetch();
    return $identity ?: null;
}
function ai_response(string $instructions, string $input): string {
    $key=getenv('OPENAI_API_KEY');
    if (!$key) throw new RuntimeException('AI is not configured. Set OPENAI_API_KEY in .env or the PHP server environment.');
    $model=getenv('OPENAI_MODEL') ?: 'gpt-4o-mini';
    $base=rtrim(getenv('OPENAI_BASE_URL') ?: 'https://api.openai.com/v1','/');
    if (!preg_match('#^https?://#i',$base)) throw new RuntimeException('AI is not configured. OPENAI_BASE_URL must be an http(s) URL.');
    $style=strtolower(getenv('OPENAI_API_STYLE') ?: 'responses');
    if (!in_array($style,['responses','chat'],true)) throw new RuntimeException('AI is not configured. OPENAI_API_STYLE must be responses or chat.');
    if ($style==='chat') {
        $payload=json_encode(['model'=>$model,'messages'=>[
            ['role'=>'system','content'=>$instructions],
            ['role'=>'user','content'=>$input],
        ]], JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        $url=$base.'/chat/completions';
    } else {
        $payload=json_encode(['model'=>$model,'instructions'=>$instructions,'input'=>$input], JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        $url=$base.'/responses';
    }
    if ($payload===false) throw new RuntimeException('The AI request could not be encoded.');
    $ch=curl_init($url);
    curl_setopt_array($ch,[
        CURLOPT_POST=>true, CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>45,
        CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.$key],
        CURLOPT_POSTFIELDS=>$payload
    ]);
    $raw=curl_exec($ch); $err=curl_error($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
    if ($raw===false) { error_log('MTS AI transport error: '.$err); throw new RuntimeException('The AI service is temporarily unavailable.'); }
    $data=json_decode($raw,true);
    if ($status>=400) { error_log('MTS AI service returned HTTP '.$status); throw new RuntimeException('The AI service could not complete this request. Check the server AI configuration.'); }
    $text='';
    if ($style==='chat') {
        $content=$data['choices'][0]['message']['content'] ?? '';
        if (is_string($content)) $text=$content;
        elseif (is_array($content)) foreach($content as $part) if (is_string($part['text'] ?? null)) $text.=$part['text'];
    } else {
        foreach(($data['output'] ?? []) as $item) {
            if (($item['type'] ?? '')==='message') foreach(($item['content'] ?? []) as $part)
                if (($part['type'] ?? '')==='output_text') $text.=$part['text'];
        }
    }
    return trim($text) ?: 'The AI service returned no text.';
}
function layout_header(string $title): void {
    $u=current_user();
    $page=$_GET['page'] ?? 'dashboard';
    if (!is_string($page)) $page='dashboard';
    $nav=['dashboard'=>'Dashboard','transactions'=>'Transactions','import'=>'Import/Export','budgets'=>'Budgets','savings'=>'Savings','integration'=>'Integration','privacy'=>'Privacy','ai'=>'AI Assistant','report'=>'AI Report'];
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'");
    ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0a2d26">
    <title><?=e($title)?> · <?=APP_NAME?></title><link rel="stylesheet" href="assets/style.css"></head><body class="page-<?=e($page)?>">
    <header class="top"><a class="brand" href="index.php"><span class="brand-mark" aria-hidden="true">₱</span><span>MTS</span></a><?php if($u): ?><nav aria-label="Main navigation">
    <?php foreach($nav as $key=>$label): ?><a href="index.php<?= $key==='dashboard' ? '' : '?page='.e($key) ?>"<?= $page===$key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a><?php endforeach; ?><form method="post" action="index.php?page=logout" class="logout-form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><button type="submit" class="logout">Logout</button></form>
    </nav><?php endif; ?></header><main class="wrap"><h1><?=e($title)?></h1><?php
}
function layout_footer(): void { ?></main><footer>Money Tracking System · Educational project</footer></body></html><?php }
