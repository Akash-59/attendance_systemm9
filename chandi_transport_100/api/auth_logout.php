<?php
require_once __DIR__ . '/../includes/functions.php';
$_SESSION = [];
session_destroy();
json_out(['success' => true]);
