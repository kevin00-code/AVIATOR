<?php
// pages/logout.php
require_once '../includes/security.php';
startSecureSession();
logout();
