<?php
require_once __DIR__.'/includes/database.php';
try { $conn = connect_database(); }
catch (Throwable $e) {
    error_log('TalaTrade database connection failed.');
    http_response_code(503);
    exit('Database unavailable. Check the local database configuration.');
}
