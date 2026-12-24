<?php
function send_mail(string $to, string $subject, string $text): void {
  global $config; $m = $config['smtp'] ?? [];
  if (empty($m['user']) || empty($m['pass'])) throw new RuntimeException('SMTP não configurado em config.php');
  $s = stream_socket_client("ssl://{$m['host']}:{$m['port']}", $no, $err, 6);
  if (!$s) throw new RuntimeException("SMTP: $err");
  stream_set_timeout($s, 6);
  $cmd = function (?string $line, string $expect) use ($s) {
    if ($line !== null) fwrite($s, "$line\r\n");
    do { $reply = fgets($s, 515); if ($reply === false) throw new RuntimeException('SMTP sem resposta'); } while (($reply[3] ?? '') === '-');
    if (!str_starts_with($reply, $expect)) throw new RuntimeException('SMTP: '.trim($reply));
  };
  $cmd(null, '220'); $cmd('EHLO localhost', '250'); $cmd('AUTH LOGIN', '334');
  $cmd(base64_encode($m['user']), '334'); $cmd(base64_encode($m['pass']), '235');
  $cmd("MAIL FROM:<{$m['user']}>", '250'); $cmd("RCPT TO:<$to>", '250'); $cmd('DATA', '354');
  $cmd("From: MozChat <{$m['user']}>\r\nTo: <$to>\r\nSubject: =?UTF-8?B?".base64_encode($subject)."?=\r\nDate: ".date('r').
    "\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($text)).'.', '250');
  fwrite($s, "QUIT\r\n"); fclose($s);
}
