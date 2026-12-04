<?php
require_once __DIR__ . '/../functions.php';
unset($_SESSION['tech_id'], $_SESSION['tech_name']);
session_regenerate_id(true);
header('Location: access.php');
exit;
