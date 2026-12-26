<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed');
}

app_verify_csrf();
unset($_SESSION['admin_id'], $_SESSION['member_id']);
session_regenerate_id(true);
app_redirect('admin/login.php');
