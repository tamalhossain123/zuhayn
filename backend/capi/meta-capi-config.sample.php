<?php
// Meta Conversions API config for zuhayn.com.
// On the server this file lives at /home/lpl123/meta-capi-config.php,
// ONE LEVEL ABOVE the zuhayn.com document root, so it is never web
// accessible. Paste the real values there. Never commit the real token,
// and never put it in browser code, chat or email.
return [
    // Events Manager > dataset "Zuhayn Website" > Settings >
    // Conversions API > Generate access token.
    'access_token' => 'PASTE_TOKEN_HERE',
    // Temporary, only while testing in Events Manager > Test Events.
    // Remove (empty) when testing is finished.
    'test_event_code' => '',
];
