<?php
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/db.php';
require_role($conn, 2);
// The existing active checkout is Cart -> Payment; no separate shipping form.
header('Location: user_cart.php'); exit;
