<?php
// Heartbeat from open admin pages so an administrator stays "online" while a page is open.
require_once __DIR__ . '/../includes/auth.php';
header('Cache-Control: no-store');
if (!is_admin() || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(204);
    exit;
}
require_csrf();
touch_admin_presence();
http_response_code(204);
