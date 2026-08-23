<?php
// registrar/logout.php - Registrar Logout
require_once '../config.php';
$_SESSION = array();
session_destroy();
redirect('../viewer/login.php');
