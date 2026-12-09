<?php
require_once __DIR__ . '/config/helpers.php';

if (is_logged_in()) {
    redirect(dashboard_path_by_role());
}
redirect('auth/login.php');
