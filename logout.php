<?php require_once __DIR__ . '/includes/auth.php';
clear_admin_presence();
$_SESSION=[];
session_destroy();
header('Location: ./');
exit;
