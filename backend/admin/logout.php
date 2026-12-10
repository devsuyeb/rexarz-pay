<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers/csrf.php';
require_once __DIR__ . '/../includes/helpers/response.php';

ensure_session();
$_SESSION = [];
session_destroy();
redirect('/admin/login.php');
