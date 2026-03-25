<?php
$dataRepo = '/home/kiang/public_html/ap.ece.moe.edu.tw';
$areas = json_decode(file_get_contents(__DIR__ . '/areas.json'), true);
$basePath = $dataRepo . '/raw/map';
if (!file_exists($basePath)) {
  mkdir($basePath, 0777);
}
foreach ($areas as $city => $data1) {
  foreach ($data1 as $area => $code) {
    $ctx = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
    file_put_contents($basePath . '/' . $code . '.json', file_get_contents('https://ap.ece.moe.edu.tw/webecems/map/getspot.ashx?ct=&ar=' . $code . '&ad=&t1=&t2=&t3=&sp=&sn=&ne=&la=&ln=', false, $ctx));
  }
}
