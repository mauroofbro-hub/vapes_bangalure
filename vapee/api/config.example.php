<?php
/* -------------------------------------------------------------------------
   VAPE HOUSE — database settings (TEMPLATE)
   Copy this file to config.php on the server and fill in the values.
   config.php is private: never share it or commit it to git.
   ------------------------------------------------------------------------- */
return [
    // Same server as the website → connect through the socket (no remote access needed)
    'db_socket'   => '/run/mysqld/mysqld.sock',
    'db_name'     => 'YOUR_DATABASE_NAME',
    'db_user'     => 'YOUR_DATABASE_USER',
    'db_password' => 'YOUR_DATABASE_PASSWORD',

    // Any long random text. Used to anonymise visitor IPs for spam limits.
    'ip_salt'     => 'CHANGE_ME_TO_A_LONG_RANDOM_STRING',

    // Max submissions from one visitor per 10 minutes (spam protection)
    'rate_limit'  => 5,

    // ---- Shop settings ----
    // Your WhatsApp number with country code, digits only (e.g. 919876543210).
    // Customers get a one-tap "confirm on WhatsApp" button after ordering. Leave '' to hide it.
    'store_whatsapp' => '',
    // Email that receives a message for every new order (needs working email on the hosting). '' = off.
    'notify_email'   => '',
    // Delivery charge in rupees added to every order (0 = free delivery).
    'delivery_fee'   => 0,
];
