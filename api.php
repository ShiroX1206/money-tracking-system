<?php
require_once __DIR__.'/helpers.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function api_fail(int $code,string $message): never { http_response_code($code); echo json_encode(['error'=>$message]); exit; }
$uid=api_user(); if (!$uid) api_fail(401,'A valid bearer token is required.');
$method=$_SERVER['REQUEST_METHOD'];
if ($method==='GET') {
    $q=db()->prepare('SELECT t.id,t.transaction_date AS date,t.transaction_type AS type,t.amount,t.description,c.name AS category FROM transactions t JOIN categories c ON c.id=t.category_id WHERE t.user_id=? ORDER BY t.transaction_date DESC,t.id DESC LIMIT 100');
    $q->execute([$uid]); echo json_encode(['data'=>$q->fetchAll()]); exit;
}
if ($method==='POST') {
    $data=json_decode(file_get_contents('php://input'),true);
    if (!is_array($data) || !in_array($data['type']??'', ['income','expense'],true) || !is_numeric($data['amount']??null) || (float)$data['amount']<=0 || empty($data['date']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$data['date'])) api_fail(422,'Provide type, positive amount, date (YYYY-MM-DD), and category_id.');
    $q=db()->prepare('SELECT id FROM categories WHERE id=? AND (user_id=? OR user_id IS NULL) AND type=?'); $q->execute([(int)($data['category_id']??0),$uid,$data['type']]); $category=$q->fetchColumn();
    if (!$category) api_fail(422,'Category is unavailable for this account and transaction type.');
    $db=db(); $db->beginTransaction();
    try { $q=$db->prepare('INSERT INTO transactions(user_id,category_id,transaction_type,amount,description,transaction_date) VALUES(?,?,?,?,?,?)'); $q->execute([$uid,(int)$category,$data['type'],(float)$data['amount'],substr((string)($data['description']??''),0,255),$data['date']]); $id=(int)$db->lastInsertId(); publish_event($uid,'transaction.created',['transaction_id'=>$id,'type'=>$data['type'],'amount'=>(float)$data['amount'],'date'=>$data['date']]); $db->commit(); http_response_code(201); echo json_encode(['id'=>$id,'created'=>true]); }
    catch(Throwable $e) { $db->rollBack(); api_fail(500,'Could not create transaction.'); } exit;
}
header('Allow: GET, POST'); api_fail(405,'Method not allowed.');
