<?php
declare(strict_types=1);
// API foundation only. Add authentication, tenant/branch authorization and idempotent sync before exposing publicly.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { header('Access-Control-Allow-Methods: GET,POST,OPTIONS'); exit; }
$envFile=dirname(__DIR__).'/.env'; $env=[];
if(is_file($envFile)){foreach(file($envFile,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) as $line){if(str_starts_with(trim($line),'#')||!str_contains($line,'='))continue;[$k,$v]=explode('=',$line,2);$env[trim($k)]=trim(trim($v),"\"'");}}
function cfgv($k,$d=''){global $env;return $env[$k]??$d;}
try {
 $pdo=new PDO('mysql:host='.cfgv('DB_HOST','127.0.0.1').';port='.cfgv('DB_PORT','3306').';dbname='.cfgv('DB_NAME','nepal_biz_pro').';charset=utf8mb4',cfgv('DB_USER'),cfgv('DB_PASS'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 $action=$_GET['action']??'health';
 if($action==='health'){echo json_encode(['ok'=>true,'app'=>'Nepal Biz Pro API','mode'=>'foundation']);exit;}
 // Deliberately deny writes until authentication + tenant/branch authorization are implemented.
 http_response_code(501);echo json_encode(['error'=>'API endpoint not enabled in foundation build. Configure authentication and business permissions first.']);
} catch(Throwable $e){http_response_code(503);echo json_encode(['error'=>'Service unavailable. Check server configuration.']);}
