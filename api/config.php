<?php
declare(strict_types=1);

require_once __DIR__.'/env-loader.php';
load_env(__DIR__.'/.env');

function db(): PDO {
 static $pdo = null;
 if ($pdo instanceof PDO) return $pdo;
 $host = getenv('DB_HOST') ?: '127.0.0.1';
 $name = getenv('DB_NAME') ?: 'cafeteria_management';
 $user = getenv('DB_USER') ?: 'root';
 $pass = getenv('DB_PASSWORD') ?: '';
 $pdo = new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4", $user, $pass, [
  PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  PDO::ATTR_EMULATE_PREPARES => false
 ]);
 return $pdo;
}
function json_body(): array {
 $raw = file_get_contents('php://input');
 $data = json_decode($raw === false ? '[]' : $raw, true);
 return is_array($data) ? $data : [];
}
function get_raw_body(): string {
 $raw = file_get_contents('php://input');
 return $raw === false ? '' : $raw;
}
function respond(array $data,int $status=200): never {
 http_response_code($status); header('Content-Type: application/json; charset=utf-8');
 echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit;
}
function need(string $field): string {
 $data=json_body(); $value=trim((string)($data[$field]??''));
 if($value==='') respond(['message'=>"$field is required"],400);
 return $value;
}
function user(): array {
 if(empty($_SESSION['user'])) respond(['message'=>'Please log in'],401);
 return $_SESSION['user'];
}
function admin(): array {
 $u=user(); if(($u['role']??'')!=='ADMIN') respond(['message'=>'Administrator access required'],403); return $u;
}
function audit(array $actor,array $entity,string $action,string $entityType,int $entityId,string $details=''): void {
 global $pdo;
 $stmt=$pdo->prepare('INSERT INTO admin_audit_logs(admin_user_id,action,entity_type,entity_id,details) VALUES(?,?,?,?,?)');
 $stmt->execute([$actor['id'],$action,$entityType,$entityId,$details]);
}
