<?php
define('MTS_API_REQUEST', true);
require_once __DIR__.'/src/helpers.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('API-Version: 1');
function api_fail(int $code,string $message): never { http_response_code($code); echo json_encode(['error'=>$message]); exit; }
function api_cast_money(array $rows, array $fields): array {
    foreach ($rows as &$row) foreach ($fields as $field) if (isset($row[$field])) $row[$field]=(float)$row[$field];
    unset($row);
    return $rows;
}
set_exception_handler(function(Throwable $e): void { error_log('MTS API error: '.$e->getMessage()); http_response_code(500); echo json_encode(['error'=>'The API could not complete this request.']); exit; });
$identity=api_identity(); if (!$identity) api_fail(401,'A valid bearer token is required or the token has expired.');
$uid=(int)$identity['user_id'];
$method=$_SERVER['REQUEST_METHOD'];
if ($method==='HEAD') {
    ob_start();
    register_shutdown_function(static function (): void { while (ob_get_level() > 0) @ob_end_clean(); });
}
$isRead=in_array($method,['GET','HEAD'],true);
if ($isRead && !in_array($identity['scope'],['read','read_write'],true)) api_fail(403,'This token does not allow reading data.');
if (in_array($method,['POST','PUT','PATCH','DELETE'],true) && !in_array($identity['scope'],['write','read_write'],true)) api_fail(403,'This token does not allow writing data.');
$resource=$_GET['resource']??'transactions'; $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);
if ($isRead && $resource==='categories') {
    $q=db()->prepare('SELECT id,name,type FROM categories WHERE user_id IS NULL OR user_id=? ORDER BY name'); $q->execute([$uid]); echo json_encode(['data'=>$q->fetchAll()]); exit;
}
if ($isRead && $resource==='budgets') { $q=db()->prepare('SELECT b.id,c.name AS category,b.month,b.year,b.amount FROM budgets b JOIN categories c ON c.id=b.category_id WHERE b.user_id=? ORDER BY b.year DESC,b.month DESC'); $q->execute([$uid]); echo json_encode(['data'=>api_cast_money($q->fetchAll(),['amount'])]); exit; }
if ($isRead && $resource==='savings') { $q=db()->prepare('SELECT id,name,target_amount,current_amount,target_date FROM savings_goals WHERE user_id=? ORDER BY id DESC'); $q->execute([$uid]); echo json_encode(['data'=>api_cast_money($q->fetchAll(),['target_amount','current_amount'])]); exit; }
if ($isRead && $resource==='summary') { echo json_encode(['data'=>user_summary($uid)]); exit; }
if ($resource!=='transactions') api_fail(404,'Resource not found.');
if ($isRead) {
    if ($id) { $q=db()->prepare('SELECT t.id,t.transaction_date AS date,t.transaction_type AS type,t.amount,t.description,t.category_id,c.name AS category FROM transactions t JOIN categories c ON c.id=t.category_id WHERE t.user_id=? AND t.id=?'); $q->execute([$uid,$id]); $row=$q->fetch(); if (!$row) api_fail(404,'Transaction not found.'); echo json_encode(['data'=>api_cast_money([$row],['amount'])[0]]); exit; }
    if (isset($_GET['limit']) && (!is_string($_GET['limit']) || !ctype_digit($_GET['limit']) || (int)$_GET['limit']<1 || (int)$_GET['limit']>100)) api_fail(422,'The limit must be an integer between 1 and 100.');
    if (isset($_GET['offset']) && (!is_string($_GET['offset']) || !ctype_digit($_GET['offset']))) api_fail(422,'The offset must be a non-negative integer.');
    if (isset($_GET['type']) && (!is_string($_GET['type']) || !in_array($_GET['type'],['income','expense'],true))) api_fail(422,'The type must be income or expense.');
    $limit=max(1,min(100,(int)($_GET['limit']??25))); $offset=max(0,(int)($_GET['offset']??0));
    $where='t.user_id=?'; $args=[$uid];
    if (!empty($_GET['type'])) { $where.=' AND t.transaction_type=?'; $args[]=$_GET['type']; }
    if (isset($_GET['from'])) { if (!is_string($_GET['from']) || !valid_iso_date($_GET['from'])) api_fail(422,'The from date must be a real YYYY-MM-DD date.'); $where.=' AND t.transaction_date>=?'; $args[]=$_GET['from']; }
    if (isset($_GET['to'])) { if (!is_string($_GET['to']) || !valid_iso_date($_GET['to'])) api_fail(422,'The to date must be a real YYYY-MM-DD date.'); $where.=' AND t.transaction_date<=?'; $args[]=$_GET['to']; }
    $q=db()->prepare("SELECT t.id,t.transaction_date AS date,t.transaction_type AS type,t.amount,t.description,t.category_id,c.name AS category FROM transactions t JOIN categories c ON c.id=t.category_id WHERE $where ORDER BY t.transaction_date DESC,t.id DESC LIMIT $limit OFFSET $offset"); $q->execute($args); echo json_encode(['data'=>api_cast_money($q->fetchAll(),['amount']),'limit'=>$limit,'offset'=>$offset]); exit;
}
if (in_array($method,['POST','PUT','PATCH'],true)) {
    if (stripos($_SERVER['CONTENT_TYPE']??'','application/json')!==0) api_fail(415,'Content-Type must be application/json.');
    if ((int)($_SERVER['CONTENT_LENGTH']??0)>65536) api_fail(413,'Request body is too large.');
    $raw=file_get_contents('php://input'); if (strlen($raw)>65536) api_fail(413,'Request body is too large.'); $data=json_decode($raw,true); if (json_last_error()!==JSON_ERROR_NONE) api_fail(400,'Invalid JSON body.');
    if (!is_array($data)) api_fail(422,'JSON body must be an object.');
    if ($method==='PATCH') {
        if (!$id) api_fail(400,'Provide a transaction id.');
        $old=db()->prepare('SELECT transaction_type AS type,category_id,amount,transaction_date AS date,description FROM transactions WHERE id=? AND user_id=?'); $old->execute([$id,$uid]); $current=$old->fetch(); if (!$current) api_fail(404,'Transaction not found.');
        $data=array_merge($current,$data);
    }
    $amountValue=$data['amount']??null;
    $amount=is_numeric($amountValue)?(float)$amountValue:null;
    $description=$data['description']??'';
    if (!in_array($data['type']??'', ['income','expense'],true) || $amount===null || !is_finite($amount) || $amount<=0 || $amount>MTS_MAX_AMOUNT || !is_string($data['date']??null) || !valid_iso_date($data['date']) || !filter_var($data['category_id']??null,FILTER_VALIDATE_INT) || !is_string($description) || strlen($description)>255) api_fail(422,'Provide type, positive amount up to 9999999999.99, valid date (YYYY-MM-DD), category_id, and an optional text description up to 255 characters.');
    $q=db()->prepare('SELECT id FROM categories WHERE id=? AND (user_id=? OR user_id IS NULL) AND type=?'); $q->execute([(int)($data['category_id']??0),$uid,$data['type']]); $category=$q->fetchColumn();
    if (!$category) api_fail(422,'Category is unavailable for this account and transaction type.');
    $db=db(); $db->beginTransaction();
    try {
        if ($method==='POST') { $q=$db->prepare('INSERT INTO transactions(user_id,category_id,transaction_type,amount,description,transaction_date) VALUES(?,?,?,?,?,?)'); $q->execute([$uid,(int)$category,$data['type'],$amount,$description,$data['date']]); $id=(int)$db->lastInsertId(); $event='transaction.created'; http_response_code(201); }
        else { if (!$id) api_fail(400,'Provide a transaction id.'); $q=$db->prepare('UPDATE transactions SET category_id=?,transaction_type=?,amount=?,description=?,transaction_date=? WHERE id=? AND user_id=?'); $q->execute([(int)$category,$data['type'],$amount,$description,$data['date'],$id,$uid]); if (!$q->rowCount()) { $check=$db->prepare('SELECT id FROM transactions WHERE id=? AND user_id=?'); $check->execute([$id,$uid]); if (!$check->fetchColumn()) api_fail(404,'Transaction not found.'); } $event='transaction.updated'; }
        publish_event($uid,$event,['transaction_id'=>$id,'type'=>$data['type'],'amount'=>$amount,'date'=>$data['date']]); $db->commit(); echo json_encode(['id'=>$id,'saved'=>true]);
    }
    catch(Throwable $e) { $db->rollBack(); api_fail(500,'Could not save transaction.'); } exit;
}
if ($method==='DELETE') {
    if (!$id) api_fail(400,'Provide a transaction id.');
    $db=db(); $db->beginTransaction();
    try { $q=$db->prepare('DELETE FROM transactions WHERE id=? AND user_id=?'); $q->execute([$id,$uid]); if (!$q->rowCount()) { $db->rollBack(); api_fail(404,'Transaction not found.'); } publish_event($uid,'transaction.deleted',['transaction_id'=>$id]); $db->commit(); echo json_encode(['deleted'=>true]); }
    catch(Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; } exit;
}
header('Allow: GET, HEAD, POST, PUT, PATCH, DELETE'); api_fail(405,'Method not allowed.');
