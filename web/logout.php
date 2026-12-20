<?php
require __DIR__ . '/inc/init.php';
logout_user();
header('Location: login.php');
