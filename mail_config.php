<?php
// Email alert settings. Email is OFF by default, so the portal works without it.
// To turn it on: set 'enabled' to true and fill in the three blank values. Keep this file private.
return [
    'enabled'      => false,
    'smtp_url'     => 'smtps://smtp.gmail.com:465',
    'username'     => '',   // the Gmail address that sends
    'app_password' => '',   // a Google app password for that Gmail (not the normal password)
    'to'           => '',   // the address that should receive alerts
];
