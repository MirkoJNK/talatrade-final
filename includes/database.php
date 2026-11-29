<?php
function connect_database(): mysqli {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli(
        getenv('DB_HOST') ?: 'localhost',
        getenv('DB_USER') ?: 'root',
        getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : '',
        getenv('DB_NAME') ?: 'talatrade_final',
        (int)(getenv('DB_PORT') ?: 3306)
    );
    $db->set_charset('utf8mb4');
    return $db;
}
