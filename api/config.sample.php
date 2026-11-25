<?php
/**
 * Copy this file to config.php and fill in Hostinger MySQL details.
 *
 * Hostinger: hPanel → Databases → MySQL Databases
 */
return [
    // "mysql" for Hostinger | "sqlite" for local testing
    'driver' => 'mysql',

    'mysql' => [
        'host' => 'localhost',
        'port' => 3306,
        'database' => 'your_database_name',
        'username' => 'your_database_user',
        'password' => 'your_database_password',
        'charset' => 'utf8mb4',
    ],

    // Used only when driver = sqlite (local)
    'sqlite_path' => __DIR__ . '/../data/emart4u.sqlite',

    // Session cookie
    'session_name' => 'emart4u_owner',
];
