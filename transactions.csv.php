<?php
require_once __DIR__.'/src/helpers.php'; require_login();
header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="transactions.csv"'); header('Cache-Control: no-store'); header('Pragma: no-cache');
$out=fopen('php://output','w'); fputcsv($out,['date','type','category','amount','description'],',','"','');
$q=db()->prepare('SELECT t.transaction_date,t.transaction_type,c.name,t.amount,t.description FROM transactions t JOIN categories c ON c.id=t.category_id WHERE t.user_id=? ORDER BY t.transaction_date DESC'); $q->execute([current_user()['id']]);
while($row=$q->fetch()) {
    foreach($row as &$value) if (is_string($value) && preg_match('/^[\s]*[=+@-]/',$value)) $value="'".$value;
    unset($value); fputcsv($out,$row,',','"','');
} fclose($out);
