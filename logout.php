<?php
require_once __DIR__ . '/includes/session.php';
startSession('EPS_USER_SID');
destroySession();
header('Location: /');
