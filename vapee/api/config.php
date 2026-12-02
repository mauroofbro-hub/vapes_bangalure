<?php
/* -------------------------------------------------------------------------
   VAPE HOUSE — database settings (PRIVATE — do not share or commit)
   ⚠ Type the database password below yourself, directly on the server
     (hosting File Manager → api/config.php → Edit). Don't send it in chat.
   ------------------------------------------------------------------------- */
return [
    'db_socket'   => '/run/mysqld/mysqld.sock',
    'db_name'     => 'imagesre1_vapedb',
    'db_user'     => 'imagesre1_vapeuser',
    'db_password' => 'ca6%rURPq%9E',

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
