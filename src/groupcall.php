<?php
switch ($r) {
  case 'calls.group':
    $post(); $conv = $num('conversation_id'); member($conv,$me);
    if (!q("SELECT 1 FROM conversations WHERE id=? AND type='group'", [$conv])->fetch()) fail(422, 'Só em grupos');
    $lk = $config['livekit'] ?? ['url'=>'ws://127.0.0.1:7880','key'=>'devkey','secret'=>'secret'];
    $b64 = fn(string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    $data = $b64(json_encode(['alg'=>'HS256','typ'=>'JWT'])).'.'.$b64(json_encode(['iss'=>$lk['key'],'sub'=>(string)$me,
      'name'=>q('SELECT name FROM user_profiles WHERE user_id=?', [$me])->fetchColumn(),'nbf'=>time()-10,'exp'=>time()+21600,
      'video'=>['roomJoin'=>true,'room'=>"grupo-$conv"]]));
    q("INSERT INTO notifications(user_id,type,data) SELECT user_id,'group_call',? FROM conversation_members WHERE conversation_id=? AND user_id<>?", [json_encode(['conversation_id'=>$conv]),$conv,$me]);
    json_out(['url'=>$lk['url'],'token'=>$data.'.'.$b64(hash_hmac('sha256',$data,$lk['secret'],true))]); break;
  default: require __DIR__.'/push.php';
}
