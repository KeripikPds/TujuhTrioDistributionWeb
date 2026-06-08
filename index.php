<?php
require_once __DIR__ . "/Services/function.php";
requireRole(["admin"]);

// ==============================================================================
// 1. INISIALISASI KONEKSI DATABASE LANGSUNG DI ATAS INDEX
// ==============================================================================
$hostname = "localhost";
$username = "root";
$password = "";
$database_name = "data_distribusi";

$conn = new mysqli($hostname, $username, $password, $database_name);

if ($conn->connect_error) {
    die("Koneksi Database di Index Gagal: " . $conn->connect_error);
}

// Panggil logika proses form setelah koneksi utama terbentuk
require "Services/dasboard.php";

// ==============================================================================
// 2. AMBIL DATA DARI DATABASE (UNTUK DISUNTIKKAN KE JAVASCRIPT GLOBAL)
// ==============================================================================

$users_db = [];
$res_users = $conn->query("SELECT * FROM users");
if ($res_users) {
    while ($row = $res_users->fetch_assoc()) {
        $users_db[] = $row;
    }
}

// --- Ambil pilihan Konsumsi BBM dari ENUM database armada.bbm ---
$bbm_options_db = [];
$res_bbm_enum = $conn->query("SHOW COLUMNS FROM armada LIKE 'bbm'");
if ($res_bbm_enum && $row_bbm_enum = $res_bbm_enum->fetch_assoc()) {
    if (preg_match("/^enum\\((.*)\\)$/", $row_bbm_enum['Type'], $matches)) {
        $bbm_options_db = str_getcsv($matches[1], ',', "'");
    }
}
if (empty($bbm_options_db)) {
    $bbm_options_db = ['9 km/Liter', '13 km/Liter', '11 km/Liter'];
}


// --- Fungsi bantu tarif maintenance per km berdasarkan jenis kendaraan ---
function getMaintenancePerKm($tipe_kendaraan) {
    switch ($tipe_kendaraan) {
        case 'Pickup': return 1000;
        case 'CDE': return 1800;
        case 'CDD': return 2500;
        default: return 0;
    }
}


//--- Ambil Data Armada (Menggunakan LEFT JOIN agar nama rute jalan ikut terbaca) ---
$armada_db = [];
$res_armada = $conn->query("SELECT armada.*, jalur.nama_jalur FROM armada LEFT JOIN jalur ON armada.jalur_id = jalur.id ORDER BY armada.id DESC"); 
if ($res_armada) {
    while ($row = $res_armada->fetch_assoc()) {
        $armada_db[] = [
            'id' => (int)$row['id'],
            'noPolisi' => $row['nopol'],
            'jenis' => $row['tipe_kendaraan'],
            'kapasitas' => $row['kapasitas_muatan'],
            'bbm' => $row['bbm'] ?? '',
            'maintenance' => (int)($row['maintenance'] ?? 0),
            'gaji_driver' => (int)($row['gaji_driver'] ?? 0),
            'jalur' => $row['nama_jalur'] ?? 'Belum Ada', 
            'jalur_id' => $row['jalur_id'], 
            'status' => $row['status_terkini'] // <--- UBAH BARIS INI
        ];
    }
}

// --- Ambil Data Driver ---
$drivers_db = [];
$res_drivers = $conn->query("SELECT * FROM drivers ORDER BY id DESC");
if ($res_drivers) {
    while ($row = $res_drivers->fetch_assoc()) {
        $drivers_db[] = [
            'id' => (int)$row['id'],
            'nama' => $row['nama'],
            'hp' => $row['hp'],
            'uang_makan' => (int)($row['uang_makan'] ?? 0),
            'status' => $row['status']
        ];
    }
}

// --- Ambil Data Jalur ---
$jalur_db = [];
$res_jalur = $conn->query("SELECT * FROM jalur ORDER BY id DESC");
if ($res_jalur) {
    while ($row = $res_jalur->fetch_assoc()) {
        $jalur_db[] = [
            'id' => (int)$row['id'],
            'nama' => $row['nama_jalur'] ?? 'Tanpa Nama',
            'jarak' => $row['jarak'],
            'asal' => $row['asal'],
            'tujuan' => $row['tujuan']
        ];
    }
}

// --- Ambil Data Trips ---
$trips_db = [];
$query = "SELECT 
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
          ORDER BY trip.id DESC";

$res_trips = $conn->query($query);

if ($res_trips) {
    while ($row = $res_trips->fetch_assoc()) {
        $trips_db[] = [
            'id'       => (int)$row['id'],
            'tanggal'  => $row['tanggal'],
            'armada_id'=> (int)$row['armada_id'],
            'driver_id'=> (int)$row['driver_id'],
            'jalur_id' => (int)$row['jalur_id'],
            'armada'   => $row['nama_armada'],
            'driver'   => $row['nama_driver'],
            'jalur'    => $row['nama_jalur'],
            'jarak'    => (int)($row['jarak'] ?? 0),
            'jenis_kendaraan' => $row['tipe_kendaraan'] ?? '',
            'konsumsi_bbm' => $row['konsumsi_bbm'] ?? '',
            'status'   => $row['status']
        ];
    }
}

// --- Ambil Data Master BBM ---
$bbm_db = [];
$res_bbm = $conn->query("SELECT bbm.*, armada.nopol, jalur.nama_jalur
                         FROM bbm
                         LEFT JOIN armada ON bbm.armada_id = armada.id
                         LEFT JOIN jalur ON bbm.jalur_id = jalur.id
                         ORDER BY bbm.id DESC");
if ($res_bbm) {
    while ($row = $res_bbm->fetch_assoc()) {
        $bbm_db[] = [
            'id' => (int)$row['id'],
            'jenis_bbm' => $row['jenis_bbm'],
            'harga' => (int)$row['harga'],
            'armada_id' => (int)$row['armada_id'],
            'jalur_id' => (int)$row['jalur_id'],
            'armada' => $row['nopol'] ?? '-',
            'jalur' => $row['nama_jalur'] ?? '-'
        ];
    }
}

// --- Ambil Data Biaya ---
$biaya_db = [];
$res_biaya = $conn->query("SELECT 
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
                          ORDER BY biaya.id DESC");
if ($res_biaya) {
    while ($row = $res_biaya->fetch_assoc()) {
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
            'maintenance_per_km' => (int)($row['maintenance_per_km'] ?? getMaintenancePerKm($row['tipe_kendaraan'] ?? '')),
            'calculated_at' => $row['calculated_at'] ?? null,
        ];
    }
}

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
// ... sisa kode kamu ...

$sessionUser = $_SESSION['user'] ?? [];
$currentUserName = $_SESSION['nama'] ?? ($sessionUser['nama'] ?? 'Admin User');
$currentUserEmail = $_SESSION['email'] ?? ($sessionUser['email'] ?? 'admin@distribusi.test');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>TujuhTrio - Admin</title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

  <link rel="stylesheet" href="assets/css/dasboard.css">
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
            <h2 id="pageTitle">Dashboard Admin</h2>
            <p id="pageSubtitle">Kelola seluruh data master dan operasional distribusi.</p>
          </div>
        </div>
        <div class="dropdown">
          <div class="user-badge" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-person-circle"></i> &nbsp;<span id="roleBadge">Admin</span>
          </div>
          <ul class="dropdown-menu dropdown-menu-end dropdown-menu-custom">
            <li><span class="dropdown-item-text"><strong>Nama:</strong> <?= authEsc($currentUserName); ?></span></li>
            <li><span class="dropdown-item-text"><strong>Email:</strong> <?= authEsc($currentUserEmail); ?></span></li>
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
                <span class="badge badge-soft badge-neutral">Data Terintegrasi DB</span>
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
              <button class="btn btn-primary-custom" onclick="openArmadaModal()"><i class="bi bi-plus-circle me-1"></i> Tambah Armada</button>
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
            <button class="btn btn-primary-custom" onclick="openDriverModal()"><i class="bi bi-plus-circle me-1"></i> Tambah Driver</button>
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
            <button class="btn btn-primary-custom" onclick="openJalurModal()"><i class="bi bi-plus-circle me-1"></i> Tambah Jalur</button>
          </div>
        </div>
        <div class="row g-4" id="jalurCards"></div>
      </section>

      <section class="content-section" id="trip">
        <div class="panel">
          <div class="panel-header">
            <h5 class="panel-title">Trip Pengiriman</h5>
            <button class="btn btn-primary-custom" onclick="openTripModal()"><i class="bi bi-plus-circle me-1"></i> Tambah Trip</button>
          </div>
          <div class="table-responsive">
            <table class="table">
              <thead><tr><th>No</th><th>Tanggal</th><th>Armada</th><th>Driver</th><th>Jalur</th><th>Status</th><th class="aksi-col">Aksi</th></tr></thead>
              <tbody id="tripTable"></tbody>
            </table>
          </div>
        </div>
      </section>

      <section class="content-section" id="biaya">
        <div class="panel">
          <div class="panel-header">
            <h5 class="panel-title">Biaya Perjalanan</h5>
            <div class="d-flex gap-2 flex-wrap">
              <button class="btn btn-light" onclick="recalculateAllBiaya()"><i class="bi bi-arrow-clockwise me-1"></i> Hitung Ulang Semua</button>
              <button class="btn btn-primary-custom" onclick="openBiayaModal()"><i class="bi bi-plus-circle me-1"></i> Tambah Biaya</button>
            </div>
          </div>
          <div class="readonly-note mb-3">
            Rumus: <strong>Biaya Operasional = Ongkir + Konsumsi BBM + Maintenance</strong>. Ongkir berasal dari gaji driver armada + uang makan driver. Konsumsi BBM dihitung otomatis dari jarak jalur / konsumsi BBM kendaraan × harga BBM.
          </div>
          <div class="table-responsive">
            <table class="table">
              <thead>
                <tr>
                  <th>No</th>
                  <th>Trip</th>
                  <th>Armada / Driver</th>
                  <th>Jalur</th>
                  <th>BBM</th>
                  <th>Ongkir</th>
                  <th>Maintenance</th>
                  <th>Total</th>
                  <th>Update</th>
                  <th class="aksi-col">Aksi</th>
                </tr>
              </thead>
              <tbody id="biayaTable"></tbody>
            </table>
          </div>
        </div>
      </section>

      <section class="content-section" id="laporan">
        <div class="panel">
          <h5 class="panel-title mb-3">Laporan Operasional</h5>
          <div class="row g-4">
            <div class="col-md-4"><div class="stat-card"><div class="stat-icon"><i class="bi bi-box-seam"></i></div><h3 id="laporanTotalTrip">0</h3><p>Total Trip</p></div></div>
            <div class="col-md-4"><div class="stat-card"><div class="stat-icon"><i class="bi bi-cash-coin"></i></div><h3 id="laporanTotalBiaya">Rp0</h3><p>Total Biaya Operasional</p></div></div>
            <div class="col-md-4"><div class="stat-card"><div class="stat-icon"><i class="bi bi-activity"></i></div><h3 id="laporanUtilisasi">0%</h3><p>Utilisasi Armada</p></div></div>
          </div>
        </div>
      </section>

      <section class="content-section" id="users">
        <div class="card shadow-sm border-0 mt-3 mb-4">
          <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center py-3">
            <h5 class="mb-0 fw-bold text-dark">
              <i class="bi bi-people-fill text-primary-custom me-2"></i>Daftar Pengguna (Users)
            </h5>
             <button class="btn btn-primary-custom btn-sm" onclick="showAddUserModal()">
                <i class="bi bi-plus-lg me-1"></i> Tambah User
             </button>
          </div>

          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table table-hover table-striped align-middle mb-0">
                <thead class="table-light">
                  <tr>
                    <th class="text-center" style="width: 70px;">No</th>
                    <th>Username / Email</th>
                    <th class="text-center" style="width: 150px;">Role</th>
                    <th class="text-center" style="width: 200px;">Aksi</th>
                  </tr>
                </thead>
                <tbody id="userTableBody">
                  </tbody>
              </table>
            </div>
          </div>
        </div>
      </section>
    </main>
  </div>

  <div class="modal fade" id="armadaModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <form action="Services/dasboard.php" method="POST" class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Form Armada</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" id="armadaId" name="id" value="0">
          
          <div class="mb-3">
            <label class="form-label">No Polisi</label>
            <input class="form-control" id="noPolisi" name="nopol" required>
          </div>

          <div class="mb-3">
            <label class="form-label">Jenis Kendaraan</label>
            <select class="form-select" id="jenisKendaraan" name="tipe_kendaraan" required>
              <option value="">-- Pilih Jenis --</option>
              <option value="Pickup">Pickup</option>
              <option value="CDE">CDE</option>
              <option value="CDD">CDD</option>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label">Kapasitas Muatan</label>
            <select class="form-select" id="kapasitas" name="kapasitas_muatan" required>
              <option value="">-- Pilih Kapasitas --</option>
              <option value="1 Ton">1 Ton</option>
              <option value="3 Ton">3 Ton</option>
              <option value="5 Ton">5 Ton</option>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label">Jalur</label>
            <select class="form-select" id="jalurArmada" name="jalur_id" required>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label">Konsumsi BBM (km/1 liter)</label>
            <select class="form-select" id="bbmArmada" name="bbm" required>
              <option value="" disabled selected>-- Pilih Konsumsi BBM --</option>
              <?php foreach ($bbm_options_db as $opsi_bbm): ?>
                <option value="<?= htmlspecialchars($opsi_bbm) ?>"><?= htmlspecialchars($opsi_bbm) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label">Biaya Maintenance per Km</label>
            <input type="hidden" id="maintenanceArmada" name="maintenance" value="0">
            <div class="form-control bg-light" id="maintenanceInfo">Pilih jenis kendaraan terlebih dahulu</div>
            <small class="text-muted">Otomatis: Pickup Rp1.000/km, CDE Rp1.800/km, CDD Rp2.500/km.</small>
          </div>

          <div class="mb-3">
            <label class="form-label">Gaji Driver</label>
            <input type="number" min="0" class="form-control" id="gajiDriverArmada" name="gaji_driver" placeholder="Contoh: 3000000" required>
          </div>
          
          <div>
            <label class="form-label">Status</label>
            <select class="form-select" id="statusArmada" name="status" required>
              <option value="" disabled selected>-- Pilih Status --</option>
              <option value="Siap Beroperasi">Siap Beroperasi</option>
              <option value="Sedang Dalam Perjalanan">Sedang Dalam Perjalanan</option>
              <option value="Rusak/Perbaikan">Rusak / Perbaikan</option>
            </select>
          </div>

        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary-custom">Simpan</button>
        </div>
      </form>
    </div>
  </div>

  <div class="modal fade" id="simpleModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <form action="Services/dasboard.php" method="POST" class="modal-content">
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
  
  <script>
    let users = <?php echo json_encode($users_db); ?>;
    let armada  = <?php echo json_encode($armada_db); ?>;
    let drivers = <?php echo json_encode($drivers_db); ?>;
    let jalur   = <?php echo json_encode($jalur_db); ?>;
    let trips   = <?php echo json_encode($trips_db); ?>;
    let biaya   = <?php echo json_encode($biaya_db); ?>;
    let dataBbm = <?php echo json_encode($bbm_db); ?>;
  </script>

  <script src="assets/js/script.js"></script>
</body>
</html>