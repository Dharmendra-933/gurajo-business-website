<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

// POST + CSRF only. Ends the admin session; any shopper login is a different cookie and stays.
if (!is_post()) {
    redirect('admin/index.php');
}
require_csrf();
logout_user();          // clears this (admin) session and its cookie
start_secure_session();
flash('success', 'You have been signed out of the admin panel.');
redirect('admin/login.php');
