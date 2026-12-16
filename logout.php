<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

// Logout is POST + CSRF only, so a malicious link/image can't sign people out.
if (!is_post()) {
    redirect('account.php');
}
require_csrf();
logout_user();
start_secure_session();
flash('success', 'You have been signed out.');
redirect('login.php');
