<?php
ob_start();
require dirname(__DIR__).'/src/bootstrap.php';
set_error_handler(function (int $no, string $str, string $file, int $line): bool {
  if (!(error_reporting() & $no)) return false;
  log_event('warn', 'php', ['detail'=>$str, 'file'=>basename($file), 'line'=>$line]); return true;
});
register_shutdown_function(function () {
  $e = error_get_last();
  if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
    while (ob_get_level() > 0) ob_end_clean();
    log_event('error', 'fatal', ['detail'=>$e['message'], 'file'=>basename($e['file']), 'line'=>$e['line']]);
    if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json; charset=utf-8'); }
    echo json_encode(['error'=>'Erro interno do servidor. Veja storage/logs.'], JSON_UNESCAPED_UNICODE);
  }
});
require $root.'/src/api.php';
