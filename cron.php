<?php
$dataRepo = '/home/kiang/public_html/ap.ece.moe.edu.tw';
$scriptsDir = __DIR__;

$now = date('Y-m-d H:i:s');

exec("cd {$dataRepo} && /usr/bin/git pull");

exec("php -q {$scriptsDir}/01_crawler.php");
exec("php -q {$scriptsDir}/01_map_raw.php");
exec("php -q {$scriptsDir}/01_punish_daily.php");
exec("php -q {$scriptsDir}/slip.php");
exec("php -q {$scriptsDir}/03_punish_combine.php");

exec("cd {$dataRepo} && /usr/bin/git add -A");

exec("cd {$dataRepo} && /usr/bin/git commit --author 'auto commit <noreply@localhost>' -m 'auto update @ {$now}'");

exec("cd {$dataRepo} && /usr/bin/git push origin master");
