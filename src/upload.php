<?php
const MIMES = ['image/jpeg','image/png','image/gif','image/webp','video/mp4','audio/mpeg','audio/ogg','audio/webm','application/pdf','text/plain','video/webm','audio/mp4','audio/x-m4a','audio/aac','audio/x-wav','video/quicktime','video/3gpp',
  'application/msword','application/vnd.ms-excel','application/vnd.ms-powerpoint','application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/vnd.openxmlformats-officedocument.presentationml.presentation'];
function store_upload(array $allowed): string {
  global $root; $f = $_FILES['file'] ?? null;
  if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 10*1024*1024) fail(422, 'Ficheiro inválido (máximo 10 MB)');
  if (!in_array((new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']), $allowed, true)) fail(415, 'Tipo não permitido');
  $name = bin2hex(random_bytes(20));
  if (!move_uploaded_file($f['tmp_name'], "$root/storage/uploads/$name")) fail(500, 'Não foi possível guardar');
  return $name;
}
