<?php
declare(strict_types=1);
$private = dirname(__DIR__) . '/mp-research-private';
if (!is_file($private . '/app.php')) { http_response_code(503); exit('Sample access is being set up. Please contact support@manojpareek.in.'); }
require $private . '/app.php';
handle_download();
