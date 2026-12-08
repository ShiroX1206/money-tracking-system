<?php
require_once __DIR__.'/helpers.php'; require_login();
header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="transactions.csv"');
$out=fopen('php://output','w'); fputcsv($out,['date','type','category','amount','description']);
$q=db()->prepare('SELECT t.transaction_date,t.transaction_type,c.name,t.amount,t.description FROM transactions t JOIN categories c ON c.id=t.category_id WHERE t.user_id=? ORDER BY t.transaction_date DESC'); $q->execute([current_user()['id']]);
while($row=$q->fetch()) fputcsv($out,$row); fclose($out);
