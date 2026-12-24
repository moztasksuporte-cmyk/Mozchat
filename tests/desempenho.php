<?php
require __DIR__.'/common.php';
[$ta, , ] = user(); [, $ib] = user();
$conv = call('conversations.open', ['user_id'=>$ib], $ta)[1]['conversation_id'] ?? 0;
function stats(array $ms): string { sort($ms); return sprintf('média %.0f ms, p95 %.0f ms, máx %.0f ms', array_sum($ms)/count($ms), $ms[(int)(count($ms)*0.95)], end($ms)); }
$send = $list = [];
for ($i = 0; $i < 50; $i++) { $t = microtime(true); call('messages.send', ['conversation_id'=>$conv,'client_uuid'=>bin2hex(random_bytes(16)),'content'=>"m$i"], $ta); $send[] = (microtime(true)-$t)*1000; if ($i % 20 === 19) sleep(1); }
for ($i = 0; $i < 50; $i++) { $t = microtime(true); call("messages&conversation_id=$conv&after=0", null, $ta); $list[] = (microtime(true)-$t)*1000; }
echo 'Envio de mensagens: '.stats($send)."\nLeitura de mensagens: ".stats($list)."\n";
expect('envio: p95 abaixo do limite', (function ($a) { sort($a); return $a[(int)(count($a)*0.95)] < (int)(getenv('PERF_SEND_MS') ?: 500); })($send));
expect('leitura: p95 abaixo do limite', (function ($a) { sort($a); return $a[(int)(count($a)*0.95)] < (int)(getenv('PERF_LIST_MS') ?: 300); })($list));
