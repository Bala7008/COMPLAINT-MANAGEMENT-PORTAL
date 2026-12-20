<?php
/**
 * Secure Logout Endpoint (POST with CSRF protection)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

start_secure_session();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    logout_user();
    start_secure_session();
    set_flash('success', 'You have been signed out safely.');
    redirect('login.php');
}

// Graceful fallback for direct GET visits: prompt via redirect rather than silently logging out (CSRF defense)
if (is_logged_in()) {
    set_flash('info', 'Please use the Sign Out button to log out securely.');
    redirect_by_role();
}
redirect('login.php');
