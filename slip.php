<?php
$dataRepo = '/home/kiang/public_html/ap.ece.moe.edu.tw';
$scriptsDir = __DIR__;

$now = date('Y-m-d H:i:s');

exec("cd {$dataRepo} && /usr/bin/git pull");

exec("php -q {$scriptsDir}/04_slip2data.php"); // convert slip html to data
exec("php -q {$scriptsDir}/05_summary1.php"); // calculate fee summary for using in icon label
exec("php -q {$scriptsDir}/03_geocoding.php"); // generate final geojson
exec("php -q {$scriptsDir}/01_kids_vehicle.php"); // generate final geojson

exec("cd {$dataRepo} && /usr/bin/git add -A");

exec("cd {$dataRepo} && /usr/bin/git commit --author 'auto commit <noreply@localhost>' -m 'auto update @ {$now}'");

exec("cd {$dataRepo} && /usr/bin/git push origin master");
