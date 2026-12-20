<?php
// director.<domain> entry address. Only the root redirects; sign-in and deep links stay on the main LMS host.
$lms = getenv('LY_LMS_URL') ?: 'https://__LMS_HOST__';
header('Cache-Control: no-store');
header('Location: ' . rtrim($lms, '/') . '/local/lightyears/director.php', true, 302);
exit;
