<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

verify_csrf();
logout_user();
redirect('login.php');
