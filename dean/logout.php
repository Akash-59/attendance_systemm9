<?php
// dean/logout.php - Dean Logout
require_once '../config.php';
$_SESSION = array();
session_destroy();
redirect('../viewer/login.php');
