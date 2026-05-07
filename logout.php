<?php
/**
 * Admin Logout
 */
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/Security.php';
require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Helpers.php';

Auth::logout();
Helpers::setFlash('success', 'Anda berhasil logout.');
header('Location: index.php');
exit;
