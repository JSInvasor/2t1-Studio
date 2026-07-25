<?php
require_once __DIR__ . '/../includes/session.php';
startSession('EPS_ADMIN_SID');
destroySession();
header('Location: /admin/');
