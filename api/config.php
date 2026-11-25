<?php
/**
 * Local development config (SQLite).
 * On Hostinger, replace this with values from config.sample.php (driver=mysql).
 */
return [
    'driver' => 'sqlite',
    'mysql' => [
        'host' => 'localhost',
        'port' => 3306,
        'database' => 'emart4u',
        'username' => 'root',
        'password' => '',
        'charset' => 'utf8mb4',
    ],
    'sqlite_path' => __DIR__ . '/../data/emart4u.sqlite',
    'session_name' => 'emart4u_owner',
];
