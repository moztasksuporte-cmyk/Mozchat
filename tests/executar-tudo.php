<?php
// Executa todos os testes e escreve documentation/relatorio-testes.md com os resultados REAIS desta máquina.
if (PHP_SAPI !== 'cli') exit;
$root = dirname(__DIR__); $php = PHP_BINARY; $steps = []; $arg = isset($argv[1]) ? ' '.escapeshellarg($argv[1]) : '';
function run(string $name, string $cmd): array { exec($cmd.' 2>&1', $out, $code); return ['nome'=>$name, 'ok'=>$code === 0, 'saida'=>implode("\n", $out)]; }
$bad = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f)
  if ($f->getExtension() === 'php' && !str_contains($f->getPathname(), DIRECTORY_SEPARATOR.'android'.DIRECTORY_SEPARATOR)) { $o = []; exec(escapeshellarg($php).' -l '.escapeshellarg($f->getPathname()).' 2>&1', $o, $c); if ($c) $bad[] = implode(' ', $o); }
$steps[] = ['nome'=>'Sintaxe de todos os ficheiros PHP', 'ok'=>!$bad, 'saida'=>$bad ? implode("\n", $bad) : 'Sem erros'];
$steps[] = run('Testes unitários (PHP)', escapeshellarg($php).' '.escapeshellarg("$root/tests/unit.php"));
$steps[] = run('Testes de API e sincronização', escapeshellarg($php).' '.escapeshellarg("$root/tests/teste.php").$arg);
$steps[] = run('Testes de segurança e permissões', escapeshellarg($php).' '.escapeshellarg("$root/tests/seguranca.php").$arg);
$steps[] = run('Testes de desempenho', escapeshellarg($php).' '.escapeshellarg("$root/tests/desempenho.php").$arg);
exec('node --version 2>&1', $o, $hasNode);
if ($hasNode === 0) {
  $steps[] = run('Testes da cifra (Node)', 'node '.escapeshellarg("$root/tests/crypto.test.mjs"));
  $js = ''; foreach (glob("$root/public/assets/*.js") as $f) { exec('node --check '.escapeshellarg($f).' 2>&1', $oo, $cc); if ($cc) $js .= implode("\n", $oo)."\n"; }
  $steps[] = ['nome'=>'Sintaxe do JavaScript', 'ok'=>$js === '', 'saida'=>$js ?: 'Sem erros'];
} else $steps[] = ['nome'=>'Testes de cifra e JavaScript', 'ok'=>false, 'saida'=>'NÃO EXECUTADO: instale o Node.js (https://nodejs.org)'];
$md = "# Relatório de testes do MozChat\n\nData: ".date('Y-m-d H:i')." · PHP ".PHP_VERSION." · ".PHP_OS_FAMILY."\n\n| Teste | Resultado |\n|---|---|\n";
foreach ($steps as $s) $md .= "| {$s['nome']} | ".($s['ok'] ? 'passou' : '**FALHOU**')." |\n";
$md .= "\n## Detalhes\n"; foreach ($steps as $s) $md .= "\n### {$s['nome']}\n```\n{$s['saida']}\n```\n";
$md .= "\n## Testes manuais (não automatizáveis aqui)\nVer a secção 24 do README: Android, Web em vários ecrãs, chamadas, notificações e testes entre plataformas.\n";
file_put_contents("$root/documentation/relatorio-testes.md", $md);
foreach ($steps as $s) echo ($s['ok'] ? 'passou  ' : 'FALHOU  ').$s['nome']."\n";
echo "\nRelatório: documentation/relatorio-testes.md\n"; exit(count(array_filter($steps, fn($s) => !$s['ok'])) ? 1 : 0);
