<?php
require_once __DIR__.'/src/helpers.php'; require_login();
$uid=(int)current_user()['id'];
$fetch=function(string $sql) use ($uid): array { $q=db()->prepare($sql); $q->execute([$uid]); return $q->fetchAll(); };
$data=[
  'exported_at'=>date(DATE_ATOM),
  'account'=>['name'=>current_user()['name'],'email'=>current_user()['email']],
  'transactions'=>$fetch('SELECT t.id,t.transaction_date,t.transaction_type,t.amount,t.description,c.name AS category FROM transactions t JOIN categories c ON c.id=t.category_id WHERE t.user_id=? ORDER BY t.id'),
  'budgets'=>$fetch('SELECT b.month,b.year,b.amount,c.name AS category FROM budgets b JOIN categories c ON c.id=b.category_id WHERE b.user_id=?'),
  'savings_goals'=>$fetch('SELECT name,target_amount,current_amount,target_date,created_at FROM savings_goals WHERE user_id=?'),
  'custom_categories'=>$fetch('SELECT name,type,created_at FROM categories WHERE user_id=?'),
  'import_history'=>$fetch('SELECT original_name,imported_rows,created_at FROM import_batches WHERE user_id=?'),
  'integration_events'=>$fetch('SELECT event_type,payload,status,created_at,processed_at FROM integration_events WHERE user_id=? ORDER BY id'),
  'audit_history'=>$fetch('SELECT action,created_at FROM audit_logs WHERE user_id=? ORDER BY id')
];
audit_log($uid,'personal_data_export');
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('Content-Disposition: attachment; filename="mts-personal-data.json"');
$json=json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
if ($json===false) { http_response_code(500); echo json_encode(['error'=>'The export could not be encoded.']); exit; }
echo $json;
