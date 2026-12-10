<?php
require __DIR__ . '/inc/core.php';
start_session();
$_SESSION = []; session_destroy();
header('Location: index.php'); exit;
