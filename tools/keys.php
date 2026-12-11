<?php
/* Run once from the command line:  php tools/keys.php
   Paste the three lines into your .env. Never reuse keys between projects. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
echo 'APP_KEY=' . bin2hex(random_bytes(16)) . PHP_EOL;
echo 'TOKEN_SECRET=' . bin2hex(random_bytes(32)) . PHP_EOL;
echo 'APP_ENCRYPTION_KEY=' . base64_encode(random_bytes(32)) . PHP_EOL;
