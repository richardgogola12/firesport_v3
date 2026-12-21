<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/results.php';
require __DIR__ . '/entities.php';
require __DIR__ . '/layout.php';
session_start_isolated();
current_user(); // „Zapamätať si ma“ obnoví prihlásenie ešte pred výstupom (cookies)
send_security_headers(in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['live.php'], true));
auto_migrate();
