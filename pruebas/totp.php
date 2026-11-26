<?php
function cfg($k,$d=null){return $d;}
require $argv[1] . '/includes/totp.php';
echo totp_codigo($argv[2], intdiv(time() + (int)($argv[3] ?? 0), 30));
