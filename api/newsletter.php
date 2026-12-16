<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

function nl_reply(bool $ok, string $msg): never
{
    if (is_ajax()) {
        json_response(['ok' => $ok, 'message' => $msg], $ok ? 200 : 422);
    }
    flash($ok ? 'success' : 'error', $msg);
    redirect('index.php');
}

if (!is_post()) {
    nl_reply(false, 'Method not allowed.');
}
require_csrf();

// Honeypot: bots fill hidden fields. Pretend success.
if (post_str('website') !== '') {
    nl_reply(true, 'Thanks — you’re on the list.');
}
$bucket = 'nl:' . client_ip();
if (rate_limited($bucket, 5, 3600)) {
    nl_reply(false, 'Too many attempts. Please try again later.');
}
rate_hit($bucket);

$email = strtolower(post_str('email', 190));
if (!valid_email($email)) {
    nl_reply(false, 'Please enter a valid e-mail address.');
}
if (!db_value('SELECT 1 FROM subscribers WHERE email = ?', [$email])) {
    db_exec('INSERT INTO subscribers (email) VALUES (?)', [$email]);
}
// Same message whether new or existing — doesn't reveal who is subscribed.
nl_reply(true, 'Thanks — you’re on the list.');
