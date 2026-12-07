<?php
require_once __DIR__ . '/includes/auth.php';

logout_user();
session_start();
set_flash('info', 'Anda telah keluar dari sistem.');
redirect('login.php');
