<?php
require_once __DIR__ . '/functions.php';
unset($_SESSION['user_id'], $_SESSION['user_name']);
session_regenerate_id(true);
header('Location: index.php');
exit;
