<?php
require_once __DIR__ . "/Services/function.php";
requireRole(["manajemen", "admin"]);

$format = strtolower(trim($_GET['format'] ?? 'xlsx'));
if (!in_array($format, ['xlsx', 'pdf'], true)) {
    http_response_code(400);
    die('Format laporan tidak valid. Gunakan xlsx atau pdf.');
}

$start = trim($_GET['start'] ?? '');
$end = trim($_GET['end'] ?? '');

function validDateOrEmpty($value) {
    if ($value === '') return true;
    $dt = DateTime::createFromFormat('Y-m-d', $value);
    return $dt && $dt->format('Y-m-d') === $value;
}

if (!validDateOrEmpty($start) || !validDateOrEmpty($end)) {
    http_response_code(400);
    die('Format tanggal harus YYYY-MM-DD.');
}

$python = getenv('PYTHON_BIN') ?: 'python'; // ubah ke path python.exe jika diperlukan
$script = __DIR__ . DIRECTORY_SEPARATOR . 'Services/laporan_generator.py';
$exportDir = __DIR__ . DIRECTORY_SEPARATOR . 'exports';

if (!is_dir($exportDir)) {
    mkdir($exportDir, 0775, true);
}

$ext = $format === 'xlsx' ? 'xlsx' : 'pdf';
$filename = 'laporan_operasional_' . date('Ymd_His') . '.' . $ext;
$output = $exportDir . DIRECTORY_SEPARATOR . $filename;

$args = [
    $python,
    $script,
    '--format', $format,
    '--output', $output,
    '--host', 'localhost',
    '--user', 'root',
    '--password', '',
    '--database', 'data_distribusi',
];

if ($start !== '') {
    $args[] = '--start';
    $args[] = $start;
}
if ($end !== '') {
    $args[] = '--end';
    $args[] = $end;
}

$cmd = implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1';
$lines = [];
$returnCode = 0;
exec($cmd, $lines, $returnCode);

if ($returnCode !== 0 || !is_file($output)) {
    http_response_code(500);
    echo '<h3>Gagal membuat laporan</h3>';
    echo '<p>Pastikan Python dan dependency sudah terinstal:</p>';
    echo '<pre>pip install PyMySQL openpyxl reportlab matplotlib</pre>';
    echo '<p>Detail error:</p><pre>' . htmlspecialchars(implode("\n", $lines), ENT_QUOTES, 'UTF-8') . '</pre>';
    exit;
}

$contentType = $format === 'xlsx'
    ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    : 'application/pdf';

header('Content-Description: File Transfer');
header('Content-Type: ' . $contentType);
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . filesize($output));
header('Cache-Control: must-revalidate');
header('Pragma: public');
readfile($output);
exit;
