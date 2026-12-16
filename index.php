<?php
session_start();
include 'functions.php';

// If user is already logged in, go to dashboard
if (isset($_SESSION['logged_in_user_id'])) {
    header('Location: dashboard.php');
    exit;
}

// Not logged in, redirect to login
header('Location: login.php');
exit;
?>
