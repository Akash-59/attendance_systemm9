<?php
// hod/logout.php - HOD Logout
require_once '../config.php';
$_SESSION = array();
session_destroy();
redirect('../viewer/login.php');
