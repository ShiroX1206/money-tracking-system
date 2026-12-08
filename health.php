<?php
define('MTS_SKIP_SESSION', true);
require_once __DIR__.'/src/config.php';
header('Content-Type: application/json');
try { db()->query('SELECT 1'); echo json_encode(['status'=>'ok']); }
catch (Throwable $e) { http_response_code(503); echo json_encode(['status'=>'unavailable']); }
