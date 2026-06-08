<?php
require_once __DIR__ . "/Services/function.php";
requireRole(["manajemen", "admin"]);

$hostname = "localhost";
$username = "root";
$password = "";
$database_name = "data_distribusi";

$conn = new mysqli($hostname, $username, $password, $database_name);
if ($conn->connect_error) {
    die("Koneksi database gagal: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

function esc($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirectSelf() {
    $self = basename($_SERVER['PHP_SELF']);
    header("Location: " . $self);
    exit;
}

function maintenancePerKmByJenis($jenis) {
    switch ($jenis) {
        case 'Pickup': return 1000;
        case 'CDE': return 1800;
        case 'CDD': return 2500;
        default: return 0;
    }
}

function angkaKonsumsiBbm($text) {
    if (preg_match('/([0-9]+(?:[\.,][0-9]+)?)/', (string)$text, $m)) {
        return (float) str_replace(',', '.', $m[1]);
    }
    return 0;
}

function ensureBbmRecordForTrip($conn, $tripId, $jenisBbm, $hargaBbm, $existingBbmId = 0) {
    $tripId = (int)$tripId;
    $hargaBbm = (int)$hargaBbm;
    $existingBbmId = (int)$existingBbmId;
    $jenisBbm = trim((string)$jenisBbm);

    if (!in_array($jenisBbm, ['Solar', 'Pertalite'], true) || $hargaBbm <= 0 || $tripId <= 0) {
        return 0;
    }

    $stmt = $conn->prepare("SELECT armada_id, jalur_id FROM trip WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $tripId);
    $stmt->execute();
    $trip = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$trip) {
        return 0;
    }

    $armadaId = (int)$trip['armada_id'];
    $jalurId = (int)$trip['jalur_id'];
    if ($armadaId <= 0 || $jalurId <= 0) {
        return 0;
    }

    if ($existingBbmId > 0) {
        $stmt = $conn->prepare("UPDATE bbm SET jenis_bbm = ?, harga = ?, armada_id = ?, jalur_id = ? WHERE id = ?");
        $stmt->bind_param("siiii", $jenisBbm, $hargaBbm, $armadaId, $jalurId, $existingBbmId);
        $stmt->execute();
        $stmt->close();
        return $existingBbmId;
    }

    $stmt = $conn->prepare("SELECT id FROM bbm WHERE jenis_bbm = ? AND harga = ? AND armada_id = ? AND jalur_id = ? LIMIT 1");
    $stmt->bind_param("siii", $jenisBbm, $hargaBbm, $armadaId, $jalurId);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($existing) {
        return (int)$existing['id'];
    }

    $stmt = $conn->prepare("INSERT INTO bbm (jenis_bbm, harga, armada_id, jalur_id) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("siii", $jenisBbm, $hargaBbm, $armadaId, $jalurId);
    $stmt->execute();
    $newId = (int)$conn->insert_id;
    $stmt->close();

    return $newId;
}

function calculateBiaya($conn, $biayaId) {
    $biayaId = (int)$biayaId;
    if ($biayaId <= 0) {
        return false;
    }

    $stmt = $conn->prepare("SELECT
            biaya.id,
            biaya.trip_id,
            biaya.bbm_id,
            trip.armada_id,
            trip.driver_id,
            trip.jalur_id,
            armada.tipe_kendaraan,
            armada.bbm AS konsumsi_bbm,
            armada.maintenance,
            armada.gaji_driver,
            drivers.uang_makan,
            jalur.jarak,
            bbm.harga AS harga_bbm
        FROM biaya
        LEFT JOIN trip ON biaya.trip_id = trip.id
        LEFT JOIN armada ON trip.armada_id = armada.id
        LEFT JOIN drivers ON trip.driver_id = drivers.id
        LEFT JOIN jalur ON trip.jalur_id = jalur.id
        LEFT JOIN bbm ON biaya.bbm_id = bbm.id
        WHERE biaya.id = ?
        LIMIT 1");
    $stmt->bind_param("i", $biayaId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return false;
    }

    $jarak = (float)($row['jarak'] ?? 0);
    $konsumsi = angkaKonsumsiBbm($row['konsumsi_bbm'] ?? '');
    $hargaBbm = (int)($row['harga_bbm'] ?? 0);
    $literBbm = ($jarak > 0 && $konsumsi > 0) ? round($jarak / $konsumsi, 2) : 0;
    $biayaBbm = (int)round($literBbm * $hargaBbm);

    $maintenancePerKm = (int)($row['maintenance'] ?? 0);
    if ($maintenancePerKm <= 0) {
        $maintenancePerKm = maintenancePerKmByJenis($row['tipe_kendaraan'] ?? '');
    }
    $biayaMaintenance = (int)round($jarak * $maintenancePerKm);
    $biayaOngkir = (int)($row['gaji_driver'] ?? 0) + (int)($row['uang_makan'] ?? 0);
    $totalBiaya = $biayaOngkir + $biayaBbm + $biayaMaintenance;

    $stmt = $conn->prepare("UPDATE biaya
        SET biaya_ongkir = ?, biaya_bbm = ?, biaya_maintenance = ?, total_biaya = ?, liter_bbm = ?, maintenance_per_km = ?, calculated_at = NOW()
        WHERE id = ?");
    $stmt->bind_param("iiiidii", $biayaOngkir, $biayaBbm, $biayaMaintenance, $totalBiaya, $literBbm, $maintenancePerKm, $biayaId);
    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
}

function calculateAllBiaya($conn) {
    $res = $conn->query("SELECT id FROM biaya ORDER BY id ASC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            calculateBiaya($conn, (int)$row['id']);
        }
    }
}

function syncStatusAfterTrip($conn, $armadaId, $driverId, $status) {
    $armadaId = (int)$armadaId;
    $driverId = (int)$driverId;

    if ($status === 'Berjalan') {
        if ($armadaId > 0) {
            $stmt = $conn->prepare("UPDATE armada SET status_terkini = 'Sedang Dalam Perjalanan' WHERE id = ?");
            $stmt->bind_param("i", $armadaId);
            $stmt->execute();
            $stmt->close();
        }
        if ($driverId > 0) {
            $stmt = $conn->prepare("UPDATE drivers SET status = 'Bertugas' WHERE id = ?");
            $stmt->bind_param("i", $driverId);
            $stmt->execute();
            $stmt->close();
        }
    } elseif (in_array($status, ['Selesai', 'Dibatalkan'], true)) {
        if ($armadaId > 0) {
            $stmt = $conn->prepare("UPDATE armada SET status_terkini = 'Siap Beroperasi' WHERE id = ?");
            $stmt->bind_param("i", $armadaId);
            $stmt->execute();
            $stmt->close();
        }
        if ($driverId > 0) {
            $stmt = $conn->prepare("UPDATE drivers SET status = 'Tersedia' WHERE id = ?");
            $stmt->bind_param("i", $driverId);
            $stmt->execute();
            $stmt->close();
        }
    }
}

function fetchRows($conn, $sql) {
    $rows = [];
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}


$defaultUserName = 'Manajemen User';
$defaultUserEmail = 'manajemen@distribusi.test';
$sessionRole = strtolower((string)($_SESSION['role'] ?? ($_SESSION['user']['role'] ?? '')));
if ($sessionRole !== '' && !in_array($sessionRole, ['manajemen', 'admin'], true)) {
    die('Akses ditolak. Halaman ini hanya untuk Manajemen.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['action'])) {
    die('Akses ditolak. Role Manajemen hanya dapat melihat data dan laporan.');
}


$users_db = fetchRows($conn, "SELECT id, nama, email, role FROM users ORDER BY id DESC");

$armada_db = [];
foreach (fetchRows($conn, "SELECT armada.*, jalur.nama_jalur FROM armada LEFT JOIN jalur ON armada.jalur_id = jalur.id ORDER BY armada.id DESC") as $row) {
    $armada_db[] = [
        'id' => (int)$row['id'],
        'noPolisi' => $row['nopol'],
        'jenis' => $row['tipe_kendaraan'],
        'kapasitas' => $row['kapasitas_muatan'],
        'bbm' => $row['bbm'] ?? '',
        'maintenance' => (int)($row['maintenance'] ?? 0),
        'gaji_driver' => (int)($row['gaji_driver'] ?? 0),
        'jalur' => $row['nama_jalur'] ?? 'Belum Ada',
        'jalur_id' => (int)($row['jalur_id'] ?? 0),
        'status' => $row['status_terkini'] ?? ''
    ];
}

$drivers_db = [];
foreach (fetchRows($conn, "SELECT * FROM drivers ORDER BY id DESC") as $row) {
    $drivers_db[] = [
        'id' => (int)$row['id'],
        'nama' => $row['nama'],
        'hp' => (string)$row['hp'],
        'uang_makan' => (int)($row['uang_makan'] ?? 0),
        'status' => $row['status'] ?? ''
    ];
}

$jalur_db = [];
foreach (fetchRows($conn, "SELECT * FROM jalur ORDER BY id DESC") as $row) {
    $jalur_db[] = [
        'id' => (int)$row['id'],
        'nama' => $row['nama_jalur'] ?? 'Tanpa Nama',
        'jarak' => (int)($row['jarak'] ?? 0),
        'asal' => $row['asal'] ?? '',
        'tujuan' => $row['tujuan'] ?? ''
    ];
}

$trips_db = [];
foreach (fetchRows($conn, "SELECT
            trip.*, 
            armada.nopol AS nama_armada,
            armada.tipe_kendaraan,
            armada.bbm AS konsumsi_bbm,
            drivers.nama AS nama_driver,
            jalur.nama_jalur,
            jalur.jarak
          FROM trip
          LEFT JOIN armada ON trip.armada_id = armada.id
          LEFT JOIN drivers ON trip.driver_id = drivers.id
          LEFT JOIN jalur ON trip.jalur_id = jalur.id
          ORDER BY trip.id DESC") as $row) {
    $trips_db[] = [
        'id' => (int)$row['id'],
        'tanggal' => $row['tanggal'],
        'armada_id' => (int)($row['armada_id'] ?? 0),
        'driver_id' => (int)($row['driver_id'] ?? 0),
        'jalur_id' => (int)($row['jalur_id'] ?? 0),
        'armada' => $row['nama_armada'] ?? '-',
        'driver' => $row['nama_driver'] ?? '-',
        'jalur' => $row['nama_jalur'] ?? '-',
        'jarak' => (int)($row['jarak'] ?? 0),
        'jenis_kendaraan' => $row['tipe_kendaraan'] ?? '',
        'konsumsi_bbm' => $row['konsumsi_bbm'] ?? '',
        'status' => $row['status'] ?? ''
    ];
}

$bbm_db = [];
foreach (fetchRows($conn, "SELECT bbm.*, armada.nopol, jalur.nama_jalur
                         FROM bbm
                         LEFT JOIN armada ON bbm.armada_id = armada.id
                         LEFT JOIN jalur ON bbm.jalur_id = jalur.id
                         ORDER BY bbm.id DESC") as $row) {
    $bbm_db[] = [
        'id' => (int)$row['id'],
        'jenis_bbm' => $row['jenis_bbm'] ?? '-',
        'harga' => (int)($row['harga'] ?? 0),
        'armada_id' => (int)($row['armada_id'] ?? 0),
        'jalur_id' => (int)($row['jalur_id'] ?? 0),
        'armada' => $row['nopol'] ?? '-',
        'jalur' => $row['nama_jalur'] ?? '-'
    ];
}

$biaya_db = [];
foreach (fetchRows($conn, "SELECT
                              biaya.*,
                              trip.tanggal,
                              trip.armada_id,
                              trip.driver_id,
                              trip.jalur_id,
                              trip.status AS status_trip,
                              armada.nopol AS nama_armada,
                              armada.tipe_kendaraan,
                              armada.bbm AS konsumsi_bbm,
                              armada.gaji_driver,
                              drivers.nama AS nama_driver,
                              drivers.uang_makan,
                              jalur.nama_jalur,
                              jalur.jarak,
                              bbm.jenis_bbm,
                              bbm.harga AS harga_bbm
                          FROM biaya
                          LEFT JOIN trip ON biaya.trip_id = trip.id
                          LEFT JOIN armada ON trip.armada_id = armada.id
                          LEFT JOIN drivers ON trip.driver_id = drivers.id
                          LEFT JOIN jalur ON trip.jalur_id = jalur.id
                          LEFT JOIN bbm ON biaya.bbm_id = bbm.id
                          ORDER BY biaya.id DESC") as $row) {
    $biaya_db[] = [
        'id' => (int)$row['id'],
        'trip' => (int)$row['trip_id'],
        'trip_label' => 'Trip #' . $row['trip_id'] . ' - ' . ($row['tanggal'] ?? '-'),
        'tanggal' => $row['tanggal'],
        'armada_id' => (int)($row['armada_id'] ?? 0),
        'driver_id' => (int)($row['driver_id'] ?? 0),
        'jalur_id' => (int)($row['jalur_id'] ?? 0),
        'armada' => $row['nama_armada'] ?? '-',
        'driver' => $row['nama_driver'] ?? '-',
        'jalur' => $row['nama_jalur'] ?? '-',
        'jarak' => (int)($row['jarak'] ?? 0),
        'jenis_kendaraan' => $row['tipe_kendaraan'] ?? '',
        'konsumsi_bbm' => $row['konsumsi_bbm'] ?? '',
        'bbm_id' => (int)($row['bbm_id'] ?? 0),
        'jenis_bbm' => $row['jenis_bbm'] ?? '-',
        'harga_bbm' => (int)($row['harga_bbm'] ?? 0),
        'gaji_driver' => (int)($row['gaji_driver'] ?? 0),
        'uang_makan' => (int)($row['uang_makan'] ?? 0),
        'biaya_ongkir' => (int)($row['biaya_ongkir'] ?? 0),
        'biaya_bbm' => (int)($row['biaya_bbm'] ?? 0),
        'biaya_maintenance' => (int)($row['biaya_maintenance'] ?? 0),
        'total_biaya' => (int)($row['total_biaya'] ?? 0),
        'liter_bbm' => (float)($row['liter_bbm'] ?? 0),
        'maintenance_per_km' => (int)($row['maintenance_per_km'] ?? maintenancePerKmByJenis($row['tipe_kendaraan'] ?? '')),
        'calculated_at' => $row['calculated_at'] ?? null,
        'status_trip' => $row['status_trip'] ?? '-'
    ];
}

$sessionUser = $_SESSION['user'] ?? [];
$currentUserName = $_SESSION['nama'] ?? ($sessionUser['nama'] ?? ($sessionUser['name'] ?? $defaultUserName));
$currentUserEmail = $_SESSION['email'] ?? ($sessionUser['email'] ?? $defaultUserEmail);

?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>TujuhTrio - Manajemen</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <style>
    :root {
      --primary: #2563eb;
      --primary-dark: #1e40af;
      --soft-blue: #eff6ff;
      --dark: #0f172a;
      --muted: #64748b;
      --border: #e2e8f0;
      --success-soft: #dcfce7;
      --warning-soft: #fef3c7;
      --danger-soft: #fee2e2;
    }
    body { font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; background: #f8fafc; color: var(--dark); }
    .app-wrapper { min-height: 100vh; display: flex; }
    .sidebar { width: 280px; background: linear-gradient(180deg, #0f172a 0%, #1e293b 100%); color: white; padding: 24px 18px; position: fixed; top: 0; bottom: 0; left: 0; z-index: 1000; }
    .brand { display: flex; align-items: center; gap: 12px; margin-bottom: 28px; }
    .brand-icon { width: 44px; height: 44px; border-radius: 16px; display: grid; place-items: center; background: linear-gradient(135deg, #3b82f6, #06b6d4); box-shadow: 0 12px 30px rgba(59, 130, 246, .35); }
    .brand h1 { font-size: 1.15rem; margin: 0; font-weight: 800; }
    .brand small { color: #cbd5e1; }
    .nav-link-custom { display: flex; align-items: center; gap: 12px; color: #cbd5e1; text-decoration: none; padding: 13px 14px; border-radius: 14px; margin-bottom: 8px; transition: all .2s ease; cursor: pointer; }
    .nav-link-custom:hover, .nav-link-custom.active { color: #fff; background: rgba(255,255,255,.11); transform: translateX(4px); }
    .main-content { margin-left: 280px; flex: 1; padding: 26px; }
    .topbar { background: white; border: 1px solid var(--border); border-radius: 24px; padding: 18px 22px; display: flex; align-items: center; justify-content: space-between; box-shadow: 0 12px 30px rgba(15, 23, 42, .05); margin-bottom: 24px; }
    .page-title h2 { font-size: 1.35rem; font-weight: 800; margin: 0; }
    .page-title p { color: var(--muted); margin: 3px 0 0; font-size: .92rem; }
    .user-badge { display: flex; align-items: center; gap: 10px; background: var(--soft-blue); padding: 9px 13px; border-radius: 999px; font-weight: 800; color: var(--primary-dark); cursor: pointer; }
    .dropdown-menu-custom { right: 0; left: auto; border-radius: 14px; padding: 10px; min-width: 220px; }
    .content-section { display: none; }
    .content-section.active { display: block; animation: fadeIn .25s ease; }
    @keyframes fadeIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }
    .stat-card, .panel, .route-card { background: white; border: 1px solid var(--border); border-radius: 24px; padding: 22px; box-shadow: 0 12px 28px rgba(15, 23, 42, .05); }
    .stat-card { height: 100%; position: relative; overflow: hidden; }
    .stat-card::after { content: ""; position: absolute; right: -32px; top: -32px; width: 110px; height: 110px; background: var(--soft-blue); border-radius: 50%; }
    .stat-icon { width: 48px; height: 48px; border-radius: 16px; display: grid; place-items: center; color: white; background: linear-gradient(135deg, #2563eb, #06b6d4); margin-bottom: 18px; }
    .stat-card h3 { font-size: 1.85rem; font-weight: 900; margin-bottom: 2px; position: relative; z-index: 2; }
    .stat-card p { color: var(--muted); margin: 0; font-size: .93rem; position: relative; z-index: 2; }
    .stat-card small { color: var(--muted); position: relative; z-index: 2; display: block; margin-top: 4px; font-size: .82rem; }
    .panel-header { display: flex; align-items: center; justify-content: space-between; gap: 14px; margin-bottom: 18px; }
    .panel-title { margin: 0; font-weight: 800; font-size: 1.08rem; }
    .btn-primary-custom { background: linear-gradient(135deg, #2563eb, #06b6d4); color: white; border: 0; border-radius: 14px; padding: 10px 15px; font-weight: 800; box-shadow: 0 12px 24px rgba(37, 99, 235, .22); }
    .btn-primary-custom:hover { color: white; transform: translateY(-1px); }
    .btn-light-custom { background: #f8fafc; border: 1px solid var(--border); border-radius: 14px; padding: 9px 13px; font-weight: 700; }
    .table { vertical-align: middle; margin-bottom: 0; }
    .table thead th { color: var(--muted); font-size: .82rem; text-transform: uppercase; letter-spacing: .04em; border-bottom: 1px solid var(--border); }
    .badge-soft { border-radius: 999px; padding: 7px 11px; font-weight: 800; font-size: .78rem; display: inline-block; }
    .badge-ready { background: var(--success-soft); color: #15803d; }
    .badge-run { background: var(--warning-soft); color: #b45309; }
    .badge-repair { background: var(--danger-soft); color: #b91c1c; }
    .badge-neutral { background: #e0f2fe; color: #0369a1; }
    .search-box, .form-control, .form-select { border-radius: 14px; border: 1px solid var(--border); padding: 10px 14px; }
    .search-box { min-width: 230px; }
    .modal-content { border: 0; border-radius: 24px; overflow: hidden; }
    .modal-header { background: #f8fafc; border-bottom: 1px solid var(--border); }
    .route-card { height: 100%; transition: .2s ease; }
    .route-card:hover { transform: translateY(-4px); box-shadow: 0 14px 30px rgba(15,23,42,.08); }
    .progress { height: 10px; border-radius: 999px; background: #e2e8f0; }
    .mobile-toggle { display: none; }
    .readonly-note { background: #f8fafc; border: 1px dashed var(--border); border-radius: 18px; padding: 14px; color: var(--muted); }
    .mini-label { color: var(--muted); font-size: .82rem; margin-bottom: 4px; }
    .chart-box { position: relative; min-height: 320px; height: 320px; }
    .chart-box canvas { width: 100% !important; height: 100% !important; }
    .panel-header .form-control { min-width: 150px; }
    @media (max-width: 992px) {
      .sidebar { transform: translateX(-100%); transition: .25s ease; }
      .sidebar.show { transform: translateX(0); }
      .main-content { margin-left: 0; padding: 18px; }
      .mobile-toggle { display: inline-flex; }
      .topbar { align-items: flex-start; gap: 12px; }
      .panel-header { flex-direction: column; align-items: stretch; }
      .search-box { width: 100%; }
    }
  </style>
</head>
<body>
  <div class="app-wrapper">
    <aside class="sidebar" id="sidebar">
      <div class="brand">
        <div class="brand-icon"><i class="bi bi-truck-front fs-4"></i></div>
        <div>
          <h1>TujuhTrio</h1>
          <small>Distribution dashboard</small>
        </div>
      </div>
      <nav id="sidebarMenu"></nav>
    </aside>

    <main class="main-content">
      <div class="topbar">
        <div class="d-flex align-items-center gap-3">
          <button class="btn btn-light mobile-toggle" onclick="toggleSidebar()"><i class="bi bi-list fs-4"></i></button>
          <div class="page-title">
            <h2 id="pageTitle">Dashboard Manajemen</h2>
            <p id="pageSubtitle">Pantau KPI, laporan, biaya, utilisasi armada, dan performa operasional.</p>
          </div>
        </div>
        <div class="dropdown">
          <div class="user-badge" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-person-circle"></i> <span id="roleBadge">Manajemen</span>
          </div>
          <ul class="dropdown-menu dropdown-menu-end dropdown-menu-custom">
            <li><span class="dropdown-item-text"><strong>Nama:</strong> <?= esc($currentUserName) ?></span></li>
            <li><span class="dropdown-item-text"><strong>Email:</strong> <?= esc($currentUserEmail) ?></span></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a></li>
          </ul>
        </div>
      </div>

      <section class="content-section active" id="dashboard">
        <div class="row g-4 mb-4" id="dashboardStats"></div>
        <div class="row g-4">
          <div class="col-lg-7">
            <div class="panel">
              <div class="panel-header">
                <h5 class="panel-title" id="mainPanelTitle">Status Armada</h5>
                <span class="badge-soft badge-neutral">Data Terintegrasi DB</span>
              </div>
              <div id="roleInfo" class="readonly-note mb-3"></div>
              <div class="table-responsive">
                <table class="table">
                  <thead id="dashboardTableHead"></thead>
                  <tbody id="dashboardTableBody"></tbody>
                </table>
              </div>
            </div>
          </div>
          <div class="col-lg-5">
            <div class="panel">
              <div class="panel-header"><h5 class="panel-title" id="sidePanelTitle">Ringkasan Jalur</h5></div>
              <div id="dashboardSidePanel"></div>
            </div>
          </div>
        </div>
      </section>

      <section class="content-section" id="armada">
        <div class="panel">
          <div class="panel-header">
            <h5 class="panel-title">Data Armada</h5>
            <div class="d-flex gap-2 flex-wrap">
              <input class="search-box" id="searchArmada" placeholder="Cari armada..." onkeyup="renderArmada()">
            </div>
          </div>
          <div class="table-responsive">
            <table class="table">
              <thead><tr><th>No</th><th>No Polisi</th><th>Jenis</th><th>Kapasitas</th><th>BBM</th><th>Maintenance/km</th><th>Gaji Driver</th><th>Jalur</th><th>Status</th><th class="aksi-col">Aksi</th></tr></thead>
              <tbody id="armadaTable"></tbody>
            </table>
          </div>
        </div>
      </section>

      <section class="content-section" id="driver">
        <div class="panel">
          <div class="panel-header">
            <h5 class="panel-title">Data Driver</h5>
            <span class="badge-soft badge-neutral">Monitoring ketersediaan driver</span>
          </div>
          <div class="table-responsive">
            <table class="table">
              <thead><tr><th>No</th><th>Nama</th><th>No HP</th><th>Uang Makan</th><th>Status</th><th class="aksi-col">Aksi</th></tr></thead>
              <tbody id="driverTable"></tbody>
            </table>
          </div>
        </div>
      </section>

      <section class="content-section" id="jalur">
        <div class="panel mb-4">
          <div class="panel-header">
            <h5 class="panel-title">Data Jalur Distribusi</h5>
            <span class="badge-soft badge-neutral">Read only</span>
          </div>
        </div>
        <div class="row g-4" id="jalurCards"></div>
      </section>

      <section class="content-section" id="trip">
        <div class="panel">
          <div class="panel-header">
            <h5 class="panel-title">Trip Pengiriman</h5>
            <button class="btn btn-primary-custom crud-dispatcher" onclick="openTripModal()"><i class="bi bi-plus-circle me-1"></i> Tambah Trip</button>
          </div>
          <div class="table-responsive">
            <table class="table">
              <thead><tr><th>No</th><th>Tanggal</th><th>Armada</th><th>Driver</th><th>Jalur</th><th>Jarak</th><th>Status</th><th class="aksi-col">Aksi</th></tr></thead>
              <tbody id="tripTable"></tbody>
            </table>
          </div>
        </div>
      </section>

      <section class="content-section" id="biaya">
        <div class="panel">
          <div class="panel-header">
            <h5 class="panel-title">Biaya Perjalanan</h5>
          </div>
          <div class="readonly-note mb-3">
            Rumus otomatis: <strong>total biaya = ongkir + biaya BBM + maintenance</strong>. Ongkir berasal dari gaji driver armada dan uang makan driver. Biaya BBM dihitung dari jarak jalur, konsumsi BBM kendaraan, dan harga BBM.
          </div>
          <div class="table-responsive">
            <table class="table">
              <thead><tr><th>No</th><th>Trip</th><th>Armada / Driver</th><th>Jalur</th><th>BBM</th><th>Ongkir</th><th>Maintenance</th><th>Total</th><th>Update</th><th class="aksi-col">Aksi</th></tr></thead>
              <tbody id="biayaTable"></tbody>
            </table>
          </div>
        </div>
      </section>

      <section class="content-section" id="laporan">
        <div class="panel mb-4">
          <div class="panel-header align-items-start">
            <div>
              <h5 class="panel-title mb-1">Laporan Operasional</h5>
              <p class="text-muted mb-0">Visualisasi biaya operasional, rute aktif, armada aktif, dan export laporan.</p>
            </div>
            <div class="d-flex gap-2 flex-wrap align-items-end">
              <div>
                <label class="mini-label">Tanggal awal</label>
                <input type="date" class="form-control" id="laporanStart" onchange="renderLaporan()">
              </div>
              <div>
                <label class="mini-label">Tanggal akhir</label>
                <input type="date" class="form-control" id="laporanEnd" onchange="renderLaporan()">
              </div>
              <button class="btn btn-light-custom" onclick="renderLaporan()"><i class="bi bi-arrow-clockwise me-1"></i> Refresh</button>
              <button class="btn btn-light-custom" onclick="exportLaporan('xlsx')"><i class="bi bi-file-earmark-excel me-1"></i> Excel</button>
              <button class="btn btn-primary-custom" onclick="exportLaporan('pdf')"><i class="bi bi-file-earmark-pdf me-1"></i> PDF</button>
            </div>
          </div>
          <div class="row g-4">
            <div class="col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-box-seam"></i></div><h3 id="laporanTotalTrip">0</h3><p>Total Trip</p></div></div>
            <div class="col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-check2-circle"></i></div><h3 id="laporanTripSelesai">0</h3><p>Trip Selesai</p></div></div>
            <div class="col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-cash-coin"></i></div><h3 id="laporanTotalBiaya">Rp0</h3><p>Total Biaya</p></div></div>
            <div class="col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-activity"></i></div><h3 id="laporanUtilisasi">0%</h3><p>Utilisasi Armada</p></div></div>
          </div>
        </div>

        <div class="row g-4 mb-4">
          <div class="col-12">
            <div class="panel">
              <div class="panel-header"><h5 class="panel-title">Biaya Operasional</h5><span class="badge-soft badge-neutral">Total biaya per bulan</span></div>
              <div class="chart-box"><canvas id="chartBiayaOperasional"></canvas></div>
            </div>
          </div>
          <div class="col-lg-6">
            <div class="panel">
              <div class="panel-header"><h5 class="panel-title">Rute Aktif</h5><span class="badge-soft badge-neutral">Jumlah trip per rute</span></div>
              <div class="chart-box"><canvas id="chartRuteAktif"></canvas></div>
            </div>
          </div>
          <div class="col-lg-6">
            <div class="panel">
              <div class="panel-header"><h5 class="panel-title">Armada Aktif</h5><span class="badge-soft badge-neutral">Armada terpakai per tipe</span></div>
              <div class="chart-box"><canvas id="chartArmadaAktif"></canvas></div>
            </div>
          </div>
        </div>

        <div class="row g-4">
          <div class="col-lg-6"><div class="panel"><h5 class="panel-title mb-3">Rekap Status Trip</h5><div id="rekapStatusTrip"></div></div></div>
          <div class="col-lg-6"><div class="panel"><h5 class="panel-title mb-3">Top Biaya Perjalanan</h5><div class="table-responsive"><table class="table"><thead><tr><th>Trip</th><th>Jalur</th><th>Total</th></tr></thead><tbody id="topBiayaTable"></tbody></table></div></div></div>
          <div class="col-12">
            <div class="panel">
              <h5 class="panel-title mb-3">Rincian Laporan</h5>
              <div class="table-responsive">
                <table class="table">
                  <thead><tr><th>Tanggal</th><th>Trip</th><th>Armada</th><th>Driver</th><th>Jalur</th><th>BBM</th><th>Ongkir</th><th>Maintenance</th><th>Total</th></tr></thead>
                  <tbody id="rincianLaporanTable"></tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      </section>

    </main>
  </div>

  <div class="modal fade" id="simpleModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <form method="POST" class="modal-content" id="simpleModalForm">
        <div class="modal-header">
          <h5 class="modal-title" id="simpleModalTitle">Form</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body" id="simpleModalBody"></div>
        <div class="modal-footer">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary-custom" id="simpleModalSave">Simpan</button>
        </div>
      </form>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js"></script>
  <script>
    const currentRole = 'manajemen';
    const roleTitle = "Dashboard Manajemen";
    const roleSubtitle = "Pantau KPI, laporan, biaya, utilisasi armada, dan performa operasional.";
    const roleInfoText = "Manajemen memiliki akses monitoring. Semua data dapat dilihat untuk kebutuhan evaluasi, tetapi tidak dapat ditambah, diubah, atau dihapus dari halaman ini.";

    let users = <?php echo json_encode($users_db, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    let armada  = <?php echo json_encode($armada_db, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    let drivers = <?php echo json_encode($drivers_db, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    let jalur   = <?php echo json_encode($jalur_db, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    let trips   = <?php echo json_encode($trips_db, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    let biaya   = <?php echo json_encode($biaya_db, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    let dataBbm = <?php echo json_encode($bbm_db, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

    const simpleModal = new bootstrap.Modal(document.getElementById('simpleModal'));
    const simpleModalTitle = document.getElementById('simpleModalTitle');
    const simpleModalBody = document.getElementById('simpleModalBody');
    const simpleModalSave = document.getElementById('simpleModalSave');

    const menus = [
      ['dashboard', 'bi-grid-1x2-fill', 'Dashboard'],
      ['armada', 'bi-truck', 'Armada'],
      ['driver', 'bi-person-badge', 'Driver'],
      ['jalur', 'bi-signpost-2', 'Jalur'],
      ['trip', 'bi-box-seam', 'Trip'],
      ['biaya', 'bi-cash-coin', 'Biaya'],
      ['laporan', 'bi-file-earmark-bar-graph', 'Laporan']
    ];

    const formatRupiah = value => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(value || 0));
    const formatDecimal = value => Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
    const safe = value => String(value ?? '').replace(/[&<>'"]/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[ch]));

    function getBadge(status) {
      if (['Siap Beroperasi', 'Tersedia', 'Selesai'].includes(status)) return 'badge-ready';
      if (['Sedang Dalam Perjalanan', 'Bertugas', 'Berjalan', 'Dijadwalkan'].includes(status)) return 'badge-run';
      if (['Rusak/Perbaikan', 'Dibatalkan', 'Cuti'].includes(status)) return 'badge-repair';
      return 'badge-neutral';
    }

    function toggleSidebar() { document.getElementById('sidebar').classList.toggle('show'); }
    function logout() { window.location.href = 'logout.php'; }

    function buildMenu() {
      document.getElementById('sidebarMenu').innerHTML = menus.map((m, i) => `
        <a class="nav-link-custom ${i === 0 ? 'active' : ''}" data-target="${m[0]}"><i class="bi ${m[1]}"></i> ${m[2]}</a>
      `).join('');
      document.querySelectorAll('.nav-link-custom').forEach(link => link.addEventListener('click', () => showSection(link.dataset.target)));
    }

    function showSection(target) {
      document.querySelectorAll('.nav-link-custom').forEach(item => item.classList.toggle('active', item.dataset.target === target));
      document.querySelectorAll('.content-section').forEach(section => section.classList.remove('active'));
      document.getElementById(target).classList.add('active');
      updateTitle(target);
      document.getElementById('sidebar').classList.remove('show');
      if (target === 'laporan') setTimeout(renderLaporan, 120);
    }

    function updateTitle(target) {
      if (target === 'dashboard') {
        document.getElementById('pageTitle').innerText = roleTitle;
        document.getElementById('pageSubtitle').innerText = roleSubtitle;
        return;
      }
      const titleMap = { armada: 'Data Armada', driver: 'Data Driver', jalur: 'Data Jalur', trip: 'Trip Pengiriman', biaya: 'Biaya Perjalanan', laporan: 'Laporan Operasional' };
      const subtitleMap = {
        dispatcher: 'Hak akses terbatas sesuai tugas dispatcher.',
        manajemen: 'Mode monitoring, data hanya dapat dilihat.'
      };
      document.getElementById('pageTitle').innerText = titleMap[target] || roleTitle;
      document.getElementById('pageSubtitle').innerText = subtitleMap[currentRole] || '';
    }

    function applyRoleAccess() {
      document.querySelectorAll('.crud-dispatcher').forEach(el => el.style.display = currentRole === 'dispatcher' ? '' : 'none');
      document.querySelectorAll('.aksi-col').forEach(el => el.style.display = currentRole === 'manajemen' ? 'none' : '');
      document.getElementById('roleInfo').innerText = roleInfoText;
    }

    function refreshAll() {
      renderDashboard();
      renderArmada();
      renderDriver();
      renderJalur();
      renderTrip();
      renderBiaya();
      renderLaporan();
      applyRoleAccess();
    }

    function getUtilisasi() {
      return armada.length ? Math.round((armada.filter(a => a.status === 'Sedang Dalam Perjalanan').length / armada.length) * 100) : 0;
    }

    function renderDashboard() {
      const totalBiaya = biaya.reduce((sum, b) => sum + Number(b.total_biaya || 0), 0);
      const biayaSolar = biaya.filter(b => String(b.jenis_bbm || '').trim().toLowerCase() === 'solar');
      const totalBiayaSolar = biayaSolar.reduce((sum, b) => sum + Number(b.biaya_bbm || 0), 0);
      const totalLiterSolar = biayaSolar.reduce((sum, b) => sum + Number(b.liter_bbm || 0), 0);
      const dashboardStats = currentRole === 'dispatcher'
        ? [
            ['Armada Siap', armada.filter(a => a.status === 'Siap Beroperasi').length, 'bi-check-circle'],
            ['Armada Berjalan', armada.filter(a => a.status === 'Sedang Dalam Perjalanan').length, 'bi-truck'],
            ['Trip Aktif', trips.filter(t => ['Dijadwalkan', 'Berjalan'].includes(t.status)).length, 'bi-box-seam'],
            ['Driver Tersedia', drivers.filter(d => d.status === 'Tersedia').length, 'bi-person-check'],
          ]
        : [
            ['Total Trip', trips.length, 'bi-box-seam'],
            ['Trip Selesai', trips.filter(t => t.status === 'Selesai').length, 'bi-check2-circle'],
            ['Total Biaya', formatRupiah(totalBiaya), 'bi-cash-coin'],
            ['Utilisasi', getUtilisasi() + '%', 'bi-activity']
          ];

      document.getElementById('dashboardStats').innerHTML = dashboardStats.map(s => `
        <div class="col-xl-3 col-lg-4 col-md-6 col-sm-6"><div class="stat-card"><div class="stat-icon"><i class="bi ${s[2]} fs-4"></i></div><h3>${s[1]}</h3><p>${s[0]}</p>${s[3] ? `<small>${s[3]}</small>` : ''}</div></div>
      `).join('');

      if (currentRole === 'dispatcher') {
        document.getElementById('mainPanelTitle').innerText = 'Trip Aktif';
        document.getElementById('dashboardTableHead').innerHTML = '<tr><th>Tanggal</th><th>Armada</th><th>Driver</th><th>Jalur</th><th>Status</th></tr>';
        const activeTrips = trips.filter(t => ['Dijadwalkan', 'Berjalan'].includes(t.status)).slice(0, 8);
        document.getElementById('dashboardTableBody').innerHTML = activeTrips.length ? activeTrips.map(t => `<tr><td>${safe(t.tanggal)}</td><td><strong>${safe(t.armada)}</strong></td><td>${safe(t.driver)}</td><td>${safe(t.jalur)}</td><td><span class="badge-soft ${getBadge(t.status)}">${safe(t.status)}</span></td></tr>`).join('') : '<tr><td colspan="5" class="text-muted">Belum ada trip aktif.</td></tr>';
      } else {
        document.getElementById('mainPanelTitle').innerText = 'Monitoring Armada';
        document.getElementById('dashboardTableHead').innerHTML = '<tr><th>No Polisi</th><th>Jenis</th><th>Jalur</th><th>Status</th></tr>';
        document.getElementById('dashboardTableBody').innerHTML = armada.map(a => `<tr><td><strong>${safe(a.noPolisi)}</strong></td><td>${safe(a.jenis)}</td><td>${safe(a.jalur)}</td><td><span class="badge-soft ${getBadge(a.status)}">${safe(a.status)}</span></td></tr>`).join('');
      }
      renderSidePanel();
    }

    function renderSidePanel() {
      document.getElementById('sidePanelTitle').innerText = currentRole === 'manajemen' ? 'KPI Jalur' : 'Ringkasan Jalur';
      document.getElementById('dashboardSidePanel').innerHTML = jalur.map(j => {
        const totalArmada = armada.filter(a => Number(a.jalur_id) === Number(j.id)).length;
        const readyArmada = armada.filter(a => Number(a.jalur_id) === Number(j.id) && a.status === 'Siap Beroperasi').length;
        const totalTrip = trips.filter(t => Number(t.jalur_id) === Number(j.id)).length;
        const selesai = trips.filter(t => Number(t.jalur_id) === Number(j.id) && t.status === 'Selesai').length;
        const percent = totalArmada ? Math.round((readyArmada / totalArmada) * 100) : 0;
        return `<div class="mb-4"><div class="d-flex justify-content-between mb-2"><strong>${safe(j.nama)}</strong><span>${readyArmada}/${totalArmada} siap</span></div><div class="progress"><div class="progress-bar bg-success" style="width:${percent}%"></div></div><small class="text-muted">${percent}% armada siap, ${selesai}/${totalTrip} trip selesai</small></div>`;
      }).join('') || '<div class="text-muted">Belum ada data jalur.</div>';
    }

    function renderArmada() {
      const keyword = document.getElementById('searchArmada')?.value?.toLowerCase() || '';
      const filtered = armada.filter(a => `${a.noPolisi} ${a.jenis} ${a.kapasitas} ${a.bbm} ${a.maintenance} ${a.gaji_driver} ${a.jalur} ${a.status}`.toLowerCase().includes(keyword));
      document.getElementById('armadaTable').innerHTML = filtered.map((a, i) => `
        <tr>
          <td>${i + 1}</td><td><strong>${safe(a.noPolisi)}</strong></td><td>${safe(a.jenis)}</td><td>${safe(a.kapasitas)}</td><td>${safe(a.bbm || '-')}</td><td>${formatRupiah(a.maintenance)} / km</td><td>${formatRupiah(a.gaji_driver)}</td><td>${safe(a.jalur)}</td><td><span class="badge-soft ${getBadge(a.status)}">${safe(a.status)}</span></td>
          <td class="aksi-col"><button class="btn btn-sm btn-light-custom" onclick="openArmadaStatusModal(${a.id})"><i class="bi bi-pencil-square"></i> Status</button></td>
        </tr>
      `).join('') || '<tr><td colspan="10" class="text-muted">Data armada tidak ditemukan.</td></tr>';
    }

    function renderDriver() {
      document.getElementById('driverTable').innerHTML = drivers.map((d, i) => `
        <tr><td>${i + 1}</td><td><strong>${safe(d.nama)}</strong></td><td>${safe(d.hp)}</td><td>${formatRupiah(d.uang_makan)}</td><td><span class="badge-soft ${getBadge(d.status)}">${safe(d.status)}</span></td><td class="aksi-col"><button class="btn btn-sm btn-light-custom" onclick="openDriverStatusModal(${d.id})"><i class="bi bi-pencil-square"></i> Status</button></td></tr>
      `).join('') || '<tr><td colspan="6" class="text-muted">Belum ada data driver.</td></tr>';
    }

    function renderJalur() {
      document.getElementById('jalurCards').innerHTML = jalur.map(j => {
        const jumlahArmada = armada.filter(a => Number(a.jalur_id) === Number(j.id)).length;
        const tripJalur = trips.filter(t => Number(t.jalur_id) === Number(j.id)).length;
        const totalBiayaJalur = biaya.filter(b => Number(b.jalur_id) === Number(j.id)).reduce((sum, b) => sum + Number(b.total_biaya || 0), 0);
        return `<div class="col-md-4"><div class="route-card"><div class="d-flex justify-content-between align-items-start mb-3"><div><h5 class="fw-bold mb-1">${safe(j.nama)}</h5><p class="text-muted mb-0">${safe(j.asal)} menuju ${safe(j.tujuan)}</p></div><i class="bi bi-signpost-2 fs-3 text-primary"></i></div><div class="d-flex justify-content-between border-top pt-3"><span>Jarak</span><strong>${safe(j.jarak)} km</strong></div><div class="d-flex justify-content-between mt-2"><span>Armada</span><strong>${jumlahArmada}</strong></div><div class="d-flex justify-content-between mt-2"><span>Total Trip</span><strong>${tripJalur}</strong></div><div class="d-flex justify-content-between mt-2"><span>Total Biaya</span><strong>${formatRupiah(totalBiayaJalur)}</strong></div></div></div>`;
      }).join('') || '<div class="col-12"><div class="readonly-note">Belum ada data jalur.</div></div>';
    }

    function renderTrip() {
      document.getElementById('tripTable').innerHTML = trips.map((t, i) => `
        <tr><td>${i + 1}</td><td>${safe(t.tanggal)}</td><td><strong>${safe(t.armada)}</strong></td><td>${safe(t.driver)}</td><td>${safe(t.jalur)}</td><td>${safe(t.jarak)} km</td><td><span class="badge-soft ${getBadge(t.status)}">${safe(t.status)}</span></td><td class="aksi-col"><button class="btn btn-sm btn-light-custom" onclick="openTripModal(${t.id})"><i class="bi bi-pencil"></i></button> <button class="btn btn-sm btn-light text-danger" onclick="deleteTrip(${t.id})"><i class="bi bi-trash"></i></button></td></tr>
      `).join('') || '<tr><td colspan="8" class="text-muted">Belum ada data trip.</td></tr>';
    }

    function renderBbmBiayaCell(b) {
      return `
        <strong>${formatRupiah(b.biaya_bbm)}</strong><br>
        <span>${safe(b.jenis_bbm)} @</span><br>
        <small>${formatRupiah(b.harga_bbm)} / liter</small><br>
        <small>${formatDecimal(b.liter_bbm)} liter · ${safe(b.konsumsi_bbm || '-')}</small>
      `;
    }

    function renderBiaya() {
      document.getElementById('biayaTable').innerHTML = biaya.map((b, i) => `
        <tr><td>${i + 1}</td><td><strong>${safe(b.trip_label)}</strong><br><small class="text-muted">Status: ${safe(b.status_trip)}</small></td><td>${safe(b.armada)}<br><small class="text-muted">${safe(b.driver)}</small></td><td>${safe(b.jalur)}<br><small class="text-muted">${safe(b.jarak)} km</small></td><td>${renderBbmBiayaCell(b)}</td><td>${formatRupiah(b.biaya_ongkir)}</td><td>${formatRupiah(b.biaya_maintenance)}</td><td><strong>${formatRupiah(b.total_biaya)}</strong></td><td><small>${safe(b.calculated_at || '-')}</small></td><td class="aksi-col"><button class="btn btn-sm btn-light-custom" onclick="openBiayaModal(${b.id})"><i class="bi bi-pencil"></i></button> <button class="btn btn-sm btn-light-custom" onclick="recalculateBiaya(${b.id})"><i class="bi bi-arrow-clockwise"></i></button> <button class="btn btn-sm btn-light text-danger" onclick="deleteBiaya(${b.id})"><i class="bi bi-trash"></i></button></td></tr>
      `).join('') || '<tr><td colspan="10" class="text-muted">Belum ada data biaya.</td></tr>';
    }

    let laporanCharts = {};
    const laporanChartColors = ['#2563eb', '#f97316', '#94a3b8', '#eab308', '#06b6d4', '#16a34a', '#8b5cf6', '#dc2626'];

    function parseLocalDate(dateString) {
      if (!dateString) return null;
      const parts = String(dateString).slice(0, 10).split('-').map(Number);
      if (parts.length !== 3 || parts.some(isNaN)) return null;
      return new Date(parts[0], parts[1] - 1, parts[2]);
    }

    function monthKey(dateString) {
      const d = parseLocalDate(dateString);
      if (!d) return null;
      return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
    }

    function addMonths(date, count) {
      return new Date(date.getFullYear(), date.getMonth() + count, 1);
    }

    function monthLabel(key) {
      const [year, month] = String(key).split('-').map(Number);
      return new Date(year, month - 1, 1).toLocaleDateString('id-ID', { month: 'short', year: 'numeric' });
    }

    function inLaporanDateRange(item) {
      const startValue = document.getElementById('laporanStart')?.value || '';
      const endValue = document.getElementById('laporanEnd')?.value || '';
      const itemDate = parseLocalDate(item.tanggal);
      if (!itemDate) return false;
      const startDate = parseLocalDate(startValue);
      const endDate = parseLocalDate(endValue);
      if (startDate && itemDate < startDate) return false;
      if (endDate && itemDate > endDate) return false;
      return true;
    }

    function getFilteredLaporanData() {
      const hasFilter = (document.getElementById('laporanStart')?.value || '') || (document.getElementById('laporanEnd')?.value || '');
      return {
        filteredTrips: hasFilter ? trips.filter(inLaporanDateRange) : [...trips],
        filteredBiaya: hasFilter ? biaya.filter(inLaporanDateRange) : [...biaya]
      };
    }

    function getLaporanMonthKeys(filteredBiaya, filteredTrips) {
      const source = [...filteredBiaya, ...filteredTrips]
        .map(item => parseLocalDate(item.tanggal))
        .filter(Boolean)
        .sort((a, b) => a - b);
      const startValue = document.getElementById('laporanStart')?.value || '';
      const endValue = document.getElementById('laporanEnd')?.value || '';
      const startFilter = parseLocalDate(startValue);
      const endFilter = parseLocalDate(endValue);

      if (startFilter || endFilter) {
        const startDate = startFilter || (source[0] || addMonths(new Date(), -3));
        const endDate = endFilter || (source[source.length - 1] || new Date());
        const keys = [];
        let cursor = new Date(startDate.getFullYear(), startDate.getMonth(), 1);
        const limit = new Date(endDate.getFullYear(), endDate.getMonth(), 1);
        while (cursor <= limit) {
          keys.push(`${cursor.getFullYear()}-${String(cursor.getMonth() + 1).padStart(2, '0')}`);
          cursor = addMonths(cursor, 1);
        }
        return keys.length ? keys : getLastFourMonthKeys(new Date());
      }

      const lastDate = source.length ? source[source.length - 1] : new Date();
      return getLastFourMonthKeys(lastDate);
    }

    function getLastFourMonthKeys(lastDate) {
      const keys = [];
      for (let i = 3; i >= 0; i--) {
        const d = addMonths(lastDate, -i);
        keys.push(`${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`);
      }
      return keys;
    }

    function sumByMonth(rows, monthKeys, valueField) {
      const result = Object.fromEntries(monthKeys.map(m => [m, 0]));
      rows.forEach(row => {
        const key = monthKey(row.tanggal);
        if (key && key in result) result[key] += Number(row[valueField] || 0);
      });
      return monthKeys.map(m => result[m]);
    }

    function routeSeriesByMonth(filteredTrips, monthKeys) {
      const routeNames = [...new Set(jalur.map(j => j.nama).filter(Boolean))];
      const routeMap = Object.fromEntries(routeNames.map(route => [route, Object.fromEntries(monthKeys.map(m => [m, 0]))]));
      const seen = new Set();
      filteredTrips.forEach(trip => {
        const key = monthKey(trip.tanggal);
        const route = trip.jalur || '-';
        const uniqueKey = `${key}|${route}|${trip.id}`;
        if (key && routeMap[route] && !seen.has(uniqueKey)) {
          routeMap[route][key] += 1;
          seen.add(uniqueKey);
        }
      });
      return Object.entries(routeMap).map(([route, values], idx) => ({
        label: route,
        data: monthKeys.map(m => values[m]),
        borderColor: laporanChartColors[idx % laporanChartColors.length],
        backgroundColor: laporanChartColors[idx % laporanChartColors.length],
        tension: 0.25,
        pointRadius: 4
      }));
    }

    function armadaSeriesByMonth(filteredTrips, monthKeys) {
      const tipeNames = [...new Set(armada.map(a => a.jenis).filter(Boolean))];
      const tipeMap = Object.fromEntries(tipeNames.map(tipe => [tipe, Object.fromEntries(monthKeys.map(m => [m, 0]))]));
      const seen = new Set();
      filteredTrips.forEach(trip => {
        const key = monthKey(trip.tanggal);
        const tipe = trip.jenis_kendaraan || '-';
        const uniqueKey = `${key}|${tipe}|${trip.armada_id || trip.armada}`;
        if (key && tipeMap[tipe] && !seen.has(uniqueKey)) {
          tipeMap[tipe][key] += 1;
          seen.add(uniqueKey);
        }
      });
      return Object.entries(tipeMap).map(([tipe, values], idx) => ({
        label: tipe,
        data: monthKeys.map(m => values[m]),
        borderColor: laporanChartColors[idx % laporanChartColors.length],
        backgroundColor: laporanChartColors[idx % laporanChartColors.length],
        tension: 0.25,
        pointRadius: 4
      }));
    }

    function upsertLineChart(chartId, canvasId, title, labels, datasets, rupiahAxis = false) {
      const canvas = document.getElementById(canvasId);
      if (!canvas || typeof Chart === 'undefined') return;
      if (laporanCharts[chartId]) laporanCharts[chartId].destroy();
      laporanCharts[chartId] = new Chart(canvas, {
        type: 'line',
        data: { labels, datasets },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          interaction: { mode: 'index', intersect: false },
          plugins: {
            legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } },
            title: { display: false, text: title }
          },
          scales: {
            y: {
              beginAtZero: true,
              ticks: {
                callback: value => rupiahAxis ? compactRupiah(value) : value
              },
              grid: { color: 'rgba(148, 163, 184, .25)' }
            },
            x: { grid: { display: false } }
          }
        }
      });
    }

    function compactRupiah(value) {
      const n = Number(value || 0);
      if (Math.abs(n) >= 1000000) return 'Rp' + (n / 1000000).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jt';
      if (Math.abs(n) >= 1000) return 'Rp' + (n / 1000).toLocaleString('id-ID', { maximumFractionDigits: 0 }) + ' rb';
      return 'Rp' + n.toLocaleString('id-ID');
    }

    function renderLaporan() {
      const { filteredTrips, filteredBiaya } = getFilteredLaporanData();
      const totalBiaya = filteredBiaya.reduce((sum, b) => sum + Number(b.total_biaya || 0), 0);
      laporanTotalTrip.innerText = filteredTrips.length;
      laporanTripSelesai.innerText = filteredTrips.filter(t => t.status === 'Selesai').length;
      laporanTotalBiaya.innerText = formatRupiah(totalBiaya);
      laporanUtilisasi.innerText = getUtilisasi() + '%';

      const monthKeys = getLaporanMonthKeys(filteredBiaya, filteredTrips);
      const labels = monthKeys.map(monthLabel);
      const biayaOperasionalData = sumByMonth(filteredBiaya, monthKeys, 'total_biaya');
      upsertLineChart('biayaOperasional', 'chartBiayaOperasional', 'Biaya Operasional', labels, [{
        label: 'Total Biaya',
        data: biayaOperasionalData,
        borderColor: '#2563eb',
        backgroundColor: '#2563eb',
        tension: 0.25,
        pointRadius: 4
      }], true);
      upsertLineChart('ruteAktif', 'chartRuteAktif', 'Rute Aktif', labels, routeSeriesByMonth(filteredTrips, monthKeys));
      upsertLineChart('armadaAktif', 'chartArmadaAktif', 'Armada Aktif', labels, armadaSeriesByMonth(filteredTrips, monthKeys));

      const statuses = ['Dijadwalkan', 'Berjalan', 'Selesai', 'Dibatalkan'];
      rekapStatusTrip.innerHTML = statuses.map(s => {
        const count = filteredTrips.filter(t => t.status === s).length;
        const percent = filteredTrips.length ? Math.round((count / filteredTrips.length) * 100) : 0;
        return `<div class="mb-3"><div class="d-flex justify-content-between"><strong>${s}</strong><span>${count} trip</span></div><div class="progress"><div class="progress-bar" style="width:${percent}%"></div></div><small class="text-muted">${percent}% dari total trip</small></div>`;
      }).join('');

      const topBiaya = [...filteredBiaya].sort((a, b) => Number(b.total_biaya || 0) - Number(a.total_biaya || 0)).slice(0, 5);
      topBiayaTable.innerHTML = topBiaya.map(b => `<tr><td>${safe(b.trip_label)}</td><td>${safe(b.jalur)}</td><td><strong>${formatRupiah(b.total_biaya)}</strong></td></tr>`).join('') || '<tr><td colspan="3" class="text-muted">Belum ada data biaya.</td></tr>';

      const rincian = filteredBiaya.slice(0, 10);
      rincianLaporanTable.innerHTML = rincian.map(b => `<tr><td>${safe(b.tanggal)}</td><td>${safe(b.trip_label)}</td><td>${safe(b.armada)}</td><td>${safe(b.driver)}</td><td>${safe(b.jalur)}</td><td>${formatRupiah(b.biaya_bbm)}<br><small class="text-muted">${safe(b.jenis_bbm)} · ${formatDecimal(b.liter_bbm)} liter</small></td><td>${formatRupiah(b.biaya_ongkir)}</td><td>${formatRupiah(b.biaya_maintenance)}</td><td><strong>${formatRupiah(b.total_biaya)}</strong></td></tr>`).join('') || '<tr><td colspan="9" class="text-muted">Belum ada data laporan.</td></tr>';
    }

    function exportLaporan(format) {
      const params = new URLSearchParams({ format });
      const start = document.getElementById('laporanStart')?.value || '';
      const end = document.getElementById('laporanEnd')?.value || '';
      if (start) params.set('start', start);
      if (end) params.set('end', end);
      window.open(`laporan_export.php?${params.toString()}`, '_blank');
    }

    function openTripModal(id = 0) {
      if (currentRole !== 'dispatcher') return;
      const t = trips.find(x => Number(x.id) === Number(id)) || { id: 0, tanggal: new Date().toISOString().slice(0,10), armada_id: armada[0]?.id || '', driver_id: drivers[0]?.id || '', jalur_id: jalur[0]?.id || '', status: 'Dijadwalkan' };
      simpleModalTitle.innerText = id ? 'Edit Trip Pengiriman' : 'Tambah Trip Pengiriman';
      simpleModalBody.innerHTML = `
        <input type="hidden" name="form_type" value="trip">
        <input type="hidden" name="id" value="${safe(t.id || 0)}">
        <div class="mb-3"><label class="form-label">Tanggal</label><input type="date" class="form-control" name="tanggal" value="${safe(t.tanggal || '')}" required></div>
        <div class="mb-3"><label class="form-label">Armada</label><select class="form-select" name="armada" required>${armada.map(a => `<option value="${a.id}" ${Number(t.armada_id) === Number(a.id) ? 'selected' : ''}>${safe(a.noPolisi)} - ${safe(a.jenis)} (${safe(a.status)})</option>`).join('')}</select></div>
        <div class="mb-3"><label class="form-label">Driver</label><select class="form-select" name="driver" required>${drivers.map(d => `<option value="${d.id}" ${Number(t.driver_id) === Number(d.id) ? 'selected' : ''}>${safe(d.nama)} - ${safe(d.status)}</option>`).join('')}</select></div>
        <div class="mb-3"><label class="form-label">Jalur</label><select class="form-select" name="jalur" required>${jalur.map(j => `<option value="${j.id}" ${Number(t.jalur_id) === Number(j.id) ? 'selected' : ''}>${safe(j.nama)} (${safe(j.jarak)} km)</option>`).join('')}</select></div>
        <div><label class="form-label">Status</label><select class="form-select" name="status" required>${['Dijadwalkan','Berjalan','Selesai','Dibatalkan'].map(s => `<option value="${s}" ${t.status === s ? 'selected' : ''}>${s}</option>`).join('')}</select></div>`;
      simpleModal.show();
    }

    function openBiayaModal(id = 0) {
      if (currentRole !== 'dispatcher') return;
      const b = biaya.find(x => Number(x.id) === Number(id)) || { id: 0, trip: trips[0]?.id || '', bbm_id: 0, jenis_bbm: 'Solar', harga_bbm: 0 };
      simpleModalTitle.innerText = id ? 'Edit Biaya Perjalanan' : 'Tambah Biaya Perjalanan';
      simpleModalBody.innerHTML = `
        <input type="hidden" name="form_type" value="biaya">
        <input type="hidden" name="id" value="${safe(b.id || 0)}">
        <input type="hidden" name="bbm_id" value="${safe(b.bbm_id || 0)}">
        <div class="mb-3"><label class="form-label">Trip</label><select class="form-select" name="trip" required>${trips.map(t => `<option value="${t.id}" ${Number(b.trip) === Number(t.id) ? 'selected' : ''}>Trip #${safe(t.id)} - ${safe(t.tanggal)} - ${safe(t.jalur)}</option>`).join('')}</select></div>
        <div class="mb-3"><label class="form-label">Jenis BBM</label><select class="form-select" name="jenis_bbm" required>${['Solar','Pertalite'].map(s => `<option value="${s}" ${b.jenis_bbm === s ? 'selected' : ''}>${s}</option>`).join('')}</select></div>
        <div><label class="form-label">Harga BBM per Liter</label><input type="number" min="1" class="form-control" name="harga_bbm" value="${safe(b.harga_bbm || '')}" placeholder="Contoh: 23000" required></div>`;
      simpleModal.show();
    }

    function openArmadaStatusModal(id) {
      if (currentRole !== 'dispatcher') return;
      const a = armada.find(x => Number(x.id) === Number(id));
      if (!a) return;
      simpleModalTitle.innerText = 'Update Status Armada';
      simpleModalBody.innerHTML = `
        <input type="hidden" name="form_type" value="armada_status">
        <input type="hidden" name="armada_id" value="${safe(a.id)}">
        <div class="readonly-note mb-3"><strong>${safe(a.noPolisi)}</strong><br>${safe(a.jenis)} - ${safe(a.jalur)}</div>
        <label class="form-label">Status</label><select class="form-select" name="status" required>${['Siap Beroperasi','Sedang Dalam Perjalanan','Rusak/Perbaikan'].map(s => `<option value="${s}" ${a.status === s ? 'selected' : ''}>${s}</option>`).join('')}</select>`;
      simpleModal.show();
    }

    function openDriverStatusModal(id) {
      if (currentRole !== 'dispatcher') return;
      const d = drivers.find(x => Number(x.id) === Number(id));
      if (!d) return;
      simpleModalTitle.innerText = 'Update Status Driver';
      simpleModalBody.innerHTML = `
        <input type="hidden" name="form_type" value="driver_status">
        <input type="hidden" name="driver_id" value="${safe(d.id)}">
        <div class="readonly-note mb-3"><strong>${safe(d.nama)}</strong><br>No HP: ${safe(d.hp)}</div>
        <label class="form-label">Status</label><select class="form-select" name="status" required>${['Tersedia','Bertugas','Cuti'].map(s => `<option value="${s}" ${d.status === s ? 'selected' : ''}>${s}</option>`).join('')}</select>`;
      simpleModal.show();
    }

    function deleteTrip(id) { if (currentRole === 'dispatcher' && confirm('Hapus trip ini?')) location.href = `?action=delete_trip&id=${id}`; }
    function deleteBiaya(id) { if (currentRole === 'dispatcher' && confirm('Hapus biaya ini?')) location.href = `?action=delete_biaya&id=${id}`; }
    function recalculateBiaya(id) { if (currentRole === 'dispatcher') location.href = `?action=recalculate_biaya&id=${id}`; }
    function recalculateAllBiaya() { if (currentRole === 'dispatcher' && confirm('Hitung ulang semua biaya perjalanan?')) location.href = '?action=recalculate_all_biaya'; }

    buildMenu();
    refreshAll();
  </script>
</body>
</html>
