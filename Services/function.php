<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$hostname = "localhost";
$username = "root";
$password = "";
$database_name = "data_distribusi";

$db = mysqli_connect($hostname, $username, $password, $database_name);

if (!$db) {
    die("Koneksi gagal: " . mysqli_connect_error());
}

mysqli_set_charset($db, "utf8mb4");


function sendNoCacheHeaders() {
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Cache-Control: post-check=0, pre-check=0', false);
        header('Pragma: no-cache');
        header('Expires: 0');
    }
}

function authEsc($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function normalizeRole($role) {
    return strtolower(trim((string)$role));
}

function appBaseUrl() {
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $dir = str_replace('\\', '/', dirname($scriptName));

    if ($dir === '/' || $dir === '\\' || $dir === '.') {
        $dir = '';
    }

    // Jika file yang diakses berada di folder Services, arahkan base ke folder project.
    if (basename($dir) === 'Services') {
        $dir = dirname($dir);
        if ($dir === '/' || $dir === '\\' || $dir === '.') {
            $dir = '';
        }
    }

    return rtrim($dir, '/');
}

function appUrl($path) {
    $base = appBaseUrl();
    return $base . '/' . ltrim((string)$path, '/');
}

function redirectTo($path) {
    header('Location: ' . appUrl($path));
    exit;
}

function getRoleRedirect($role) {
    $role = normalizeRole($role);

    switch ($role) {
        case 'admin':
            return 'index.php';
        case 'dispatcher':
            return 'dispatcher.php';
        case 'manajemen':
            return 'manajemen.php';
        default:
            return '';
    }
}

function redirectByRole($role) {
    $target = getRoleRedirect($role);

    if ($target === '') {
        redirectTo('login.php?pesan=role');
    }

    redirectTo($target);
}

function isLoggedIn() {
    if (!isset($_SESSION['user']) || !isset($_SESSION['role']) || $_SESSION['role'] === '') {
        return false;
    }

    $sessionRole = normalizeRole($_SESSION['role'] ?? '');
    $userRole = normalizeRole($_SESSION['user']['role'] ?? '');

    if ($sessionRole === '' || $userRole === '' || $sessionRole !== $userRole) {
        return false;
    }

    return in_array($sessionRole, ['admin', 'dispatcher', 'manajemen'], true);
}

function requireLogin() {
    if (!isLoggedIn()) {
        $_SESSION = [];
        redirectTo('login.php?pesan=login');
    }

    sendNoCacheHeaders();
}

function requireRole(array $allowedRoles) {
    requireLogin();

    $currentRole = normalizeRole($_SESSION['role'] ?? '');
    $allowedRoles = array_map('normalizeRole', $allowedRoles);

    if (!in_array($currentRole, $allowedRoles, true)) {
        redirectByRole($currentRole);
    }
}

function loginUser($email, $plainPassword) {
    global $db;

    $email = trim((string)$email);
    $plainPassword = (string)$plainPassword;

    if ($email === '' || $plainPassword === '') {
        return [
            'success' => false,
            'message' => 'Email dan password wajib diisi.'
        ];
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return [
            'success' => false,
            'message' => 'Format email tidak valid.'
        ];
    }

    $stmt = mysqli_prepare($db, "SELECT id, nama, email, password, role FROM users WHERE email = ? LIMIT 1");
    if (!$stmt) {
        return [
            'success' => false,
            'message' => 'Sistem gagal menyiapkan proses login.'
        ];
    }

    mysqli_stmt_bind_param($stmt, 's', $email);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    if (!$user) {
        return [
            'success' => false,
            'message' => 'Email atau password tidak sesuai.'
        ];
    }

    $storedPassword = (string)($user['password'] ?? '');
    $passwordValid = password_verify($plainPassword, $storedPassword);

    // Fallback untuk database lama yang masih menyimpan password plain text.
    // Setelah berhasil login, password langsung dimigrasikan menjadi hash.
    if (!$passwordValid && hash_equals($storedPassword, $plainPassword)) {
        $passwordValid = true;
        $newHash = password_hash($plainPassword, PASSWORD_ARGON2ID);
        $updateStmt = mysqli_prepare($db, "UPDATE users SET password = ? WHERE id = ?");
        if ($updateStmt) {
            mysqli_stmt_bind_param($updateStmt, 'si', $newHash, $user['id']);
            mysqli_stmt_execute($updateStmt);
            mysqli_stmt_close($updateStmt);
        }
    }

    if (!$passwordValid) {
        return [
            'success' => false,
            'message' => 'Email atau password tidak sesuai.'
        ];
    }

    $role = normalizeRole($user['role'] ?? '');
    if (!in_array($role, ['admin', 'dispatcher', 'manajemen'], true)) {
        return [
            'success' => false,
            'message' => 'Role user belum valid. Gunakan role admin, dispatcher, atau manajemen.'
        ];
    }

    session_regenerate_id(true);

    $_SESSION['user'] = [
        'id' => (int)$user['id'],
        'nama' => $user['nama'] ?? '',
        'email' => $user['email'] ?? '',
        'role' => $role
    ];

    $_SESSION['id'] = (int)$user['id'];
    $_SESSION['nama'] = $user['nama'] ?? '';
    $_SESSION['email'] = $user['email'] ?? '';
    $_SESSION['role'] = $role;

    return [
        'success' => true,
        'message' => 'Login berhasil.',
        'role' => $role
    ];
}

function logoutUser() {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
    redirectTo('login.php?pesan=logout');
}
?>
