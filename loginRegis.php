<?php
require_once __DIR__ . "/Services/function.php";

$error = '';
$success = '';
$emailValue = '';

if (isLoggedIn() && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectByRole($_SESSION['role']);
}

if (isset($_GET['pesan'])) {
    if ($_GET['pesan'] === 'login') {
        $error = 'Silakan login terlebih dahulu untuk mengakses sistem.';
    } elseif ($_GET['pesan'] === 'logout') {
        $success = 'Anda berhasil logout.';
    } elseif ($_GET['pesan'] === 'role') {
        $error = 'Role akun belum valid. Hubungi admin sistem.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['Login'])) {
    $emailValue = trim((string)($_POST['email'] ?? ''));
    $passwordInput = (string)($_POST['pass'] ?? '');

    $login = loginUser($emailValue, $passwordInput);

    if ($login['success']) {
        redirectByRole($login['role']);
    }

    $error = $login['message'];
}
?>
