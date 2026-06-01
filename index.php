<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>TujuhTrio - Admin</title>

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

    body {
      font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
      background: #f8fafc;
      color: var(--dark);
    }

    .app-wrapper { min-height: 100vh; display: flex; }

    .sidebar {
      width: 280px;
      background: linear-gradient(180deg, #0f172a 0%, #1e293b 100%);
      color: white;
      padding: 24px 18px;
      position: fixed;
      top: 0; bottom: 0; left: 0;
      z-index: 1000;
    }

    .brand { display: flex; align-items: center; gap: 12px; margin-bottom: 28px; }
    .brand-icon {
      width: 44px; height: 44px; border-radius: 16px;
      display: grid; place-items: center;
      background: linear-gradient(135deg, #3b82f6, #06b6d4);
      box-shadow: 0 12px 30px rgba(59, 130, 246, .35);
    }
    .brand h1 { font-size: 1.15rem; margin: 0; font-weight: 800; }
    .brand small { color: #cbd5e1; }

    .role-box {
      background: rgba(255,255,255,.08);
      border: 1px solid rgba(255,255,255,.12);
      border-radius: 18px;
      padding: 14px;
      margin-bottom: 22px;
    }

    .role-box label { color: #cbd5e1; font-size: .8rem; margin-bottom: 8px; }
    .role-box select { border-radius: 14px; font-weight: 700; }

    .nav-link-custom {
      display: flex; align-items: center; gap: 12px;
      color: #cbd5e1; text-decoration: none;
      padding: 13px 14px; border-radius: 14px;
      margin-bottom: 8px; transition: all .2s ease; cursor: pointer;
    }
    .nav-link-custom:hover, .nav-link-custom.active {
      color: #fff; background: rgba(255,255,255,.11); transform: translateX(4px);
    }

    .main-content { margin-left: 280px; flex: 1; padding: 26px; }

    .topbar {
      background: white; border: 1px solid var(--border);
      border-radius: 24px; padding: 18px 22px;
      display: flex; align-items: center; justify-content: space-between;
      box-shadow: 0 12px 30px rgba(15, 23, 42, .05); margin-bottom: 24px;
    }

    .page-title h2 { font-size: 1.35rem; font-weight: 800; margin: 0; }
    .page-title p { color: var(--muted); margin: 3px 0 0; font-size: .92rem; }

    .user-badge {
      display: flex; align-items: center; gap: 10px;
      background: var(--soft-blue); padding: 9px 13px;
      border-radius: 999px; font-weight: 800; color: var(--primary-dark);
    }
    
    .dropdown-menu-custom { right:0; left:auto; border-radius:14px; padding:10px; min-width:200px; }

    .content-section { display: none; }
    .content-section.active { display: block; animation: fadeIn .25s ease; }
    @keyframes fadeIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }

    .stat-card, .panel, .route-card {
      background: white; border: 1px solid var(--border);
      border-radius: 24px; padding: 22px;
      box-shadow: 0 12px 28px rgba(15, 23, 42, .05);
    }

    .stat-card { height: 100%; position: relative; overflow: hidden; }
    .stat-card::after {
      content: ""; position: absolute; right: -32px; top: -32px;
      width: 110px; height: 110px; background: var(--soft-blue); border-radius: 50%;
    }
    .stat-icon {
      width: 48px; height: 48px; border-radius: 16px;
      display: grid; place-items: center; color: white;
      background: linear-gradient(135deg, #2563eb, #06b6d4); margin-bottom: 18px;
    }
    .stat-card h3 { font-size: 2rem; font-weight: 900; margin-bottom: 2px; }
    .stat-card p { color: var(--muted); margin: 0; font-size: .93rem; }

    .panel-header {
      display: flex; align-items: center; justify-content: space-between;
      gap: 14px; margin-bottom: 18px;
    }
    .panel-title { margin: 0; font-weight: 800; font-size: 1.08rem; }

    .btn-primary-custom {
      background: linear-gradient(135deg, #2563eb, #06b6d4);
      color: white; border: 0; border-radius: 14px;
      padding: 10px 15px; font-weight: 800;
      box-shadow: 0 12px 24px rgba(37, 99, 235, .22);
    }
    .btn-primary-custom:hover { color: white; transform: translateY(-1px); }

    .table { vertical-align: middle; margin-bottom: 0; }
    .table thead th {
      color: var(--muted); font-size: .82rem; text-transform: uppercase;
      letter-spacing: .04em; border-bottom: 1px solid var(--border);
    }

    .badge-soft { border-radius: 999px; padding: 7px 11px; font-weight: 800; font-size: .78rem; }
    .badge-ready { background: var(--success-soft); color: #15803d; }
    .badge-run { background: var(--warning-soft); color: #b45309; }
    .badge-repair { background: var(--danger-soft); color: #b91c1c; }
    .badge-neutral { background: #e0f2fe; color: #0369a1; }

    .search-box, .form-control, .form-select {
      border-radius: 14px; border: 1px solid var(--border); padding: 10px 14px;
    }
    .search-box { min-width: 230px; }

    .modal-content { border: 0; border-radius: 24px; overflow: hidden; }
    .modal-header { background: #f8fafc; border-bottom: 1px solid var(--border); }

    .route-card { height: 100%; transition: .2s ease; }
    .route-card:hover { transform: translateY(-4px); box-shadow: 0 14px 30px rgba(15,23,42,.08); }
    .progress { height: 10px; border-radius: 999px; background: #e2e8f0; }
    .mobile-toggle { display: none; }
    .readonly-note { background: #f8fafc; border: 1px dashed var(--border); border-radius: 18px; padding: 14px; color: var(--muted); }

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
            <h2 id="pageTitle">Dashboard Admin</h2>
            <p id="pageSubtitle">Kelola seluruh data master dan operasional distribusi.</p>
          </div>
        </div>
        <div class="dropdown">
        <div class="user-badge" data-bs-toggle="dropdown" aria-expanded="false">
         <div class="user-badge"><i class="bi bi-person-circle"></i> <span id="roleBadge">Admin</span></div>
        </div>
        <ul class="dropdown-menu dropdown-menu-end dropdown-menu-custom">
          <li><span class="dropdown-item-text"><strong>Nama:</strong> Admin User</span></li>
          <li><span class="dropdown-item-text"><strong>Email:</strong> admin@distribusi.test</span></li>
          <li><hr class="dropdown-divider"></li>
          <li><a class="dropdown-item text-danger" href="#" onclick="logout()"><i class="bi bi-box-arrow-right"></i> Logout</a></li>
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
                <span class="badge badge-soft badge-neutral">Data update manual</span>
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
              <button class="btn btn-primary-custom crud-admin" onclick="openArmadaModal()"><i class="bi bi-plus-circle me-1"></i> Tambah Armada</button>
            </div>
          </div>
          <div class="table-responsive">
            <table class="table">
              <thead><tr><th>No</th><th>No Polisi</th><th>Jenis</th><th>Kapasitas</th><th>Jalur</th><th>Status</th><th class="aksi-col">Aksi</th></tr></thead>
              <tbody id="armadaTable"></tbody>
            </table>
          </div>
        </div>
      </section>

      <section class="content-section" id="driver">
        <div class="panel">
          <div class="panel-header">
            <h5 class="panel-title">Data Driver</h5>
            <button class="btn btn-primary-custom crud-admin" onclick="openDriverModal()"><i class="bi bi-plus-circle me-1"></i> Tambah Driver</button>
          </div>
          <div class="table-responsive">
            <table class="table">
              <thead><tr><th>No</th><th>Nama</th><th>No HP</th><th>Status</th><th class="aksi-col">Aksi</th></tr></thead>
              <tbody id="driverTable"></tbody>
            </table>
          </div>
        </div>
      </section>

      <section class="content-section" id="jalur"><div class="row g-4" id="jalurCards"></div></section>

      <section class="content-section" id="trip">
        <div class="panel">
          <div class="panel-header">
            <h5 class="panel-title">Trip Pengiriman</h5>
            <button class="btn btn-primary-custom crud-dispatcher crud-admin" onclick="openTripModal()"><i class="bi bi-plus-circle me-1"></i> Tambah Trip</button>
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
            <button class="btn btn-primary-custom crud-dispatcher crud-admin" onclick="openBiayaModal()"><i class="bi bi-plus-circle me-1"></i> Tambah Biaya</button>
          </div>
          <div class="table-responsive">
            <table class="table">
              <thead><tr><th>No</th><th>Trip</th><th>BBM</th><th>Operasional</th><th>Total</th><th class="aksi-col">Aksi</th></tr></thead>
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
        <div class="panel">
          <div class="panel-header">
            <h5 class="panel-title">Manajemen User</h5>
            <button class="btn btn-primary-custom"><i class="bi bi-plus-circle me-1"></i> Tambah User</button>
          </div>
          <div class="table-responsive">
            <table class="table">
              <thead><tr><th>No</th><th>Nama</th><th>Email</th><th>Role</th><th>Status</th></tr></thead>
              <tbody>
                <tr><td>1</td><td>Admin Operasional</td><td>admin@distribusi.test</td><td><span class="badge-soft badge-neutral">Admin</span></td><td>Aktif</td></tr>
                <tr><td>2</td><td>Dispatcher Lapangan</td><td>dispatcher@distribusi.test</td><td><span class="badge-soft badge-run">Dispatcher</span></td><td>Aktif</td></tr>
                <tr><td>3</td><td>Manajer Operasional</td><td>manager@distribusi.test</td><td><span class="badge-soft badge-ready">Manajemen</span></td><td>Aktif</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>
    </main>
  </div>

  <div class="modal fade" id="armadaModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Form Armada</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <input type="hidden" id="armadaId">
        <div class="mb-3"><label class="form-label">No Polisi</label><input class="form-control" id="noPolisi"></div>
        <div class="mb-3"><label class="form-label">Jenis Kendaraan</label><input class="form-control" id="jenisKendaraan"></div>
        <div class="mb-3"><label class="form-label">Kapasitas Muatan</label><input class="form-control" id="kapasitas"></div>
        <div class="mb-3"><label class="form-label">Jalur</label><select class="form-select" id="jalurArmada"></select></div>
        <div><label class="form-label">Status</label><select class="form-select" id="statusArmada"><option>Siap</option><option>Dalam Perjalanan</option><option>Perbaikan</option></select></div>
      </div>
      <div class="modal-footer"><button class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary-custom" onclick="saveArmada()">Simpan</button></div>
    </div></div>
  </div>

  <div class="modal fade" id="simpleModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
      <div class="modal-header"><h5 class="modal-title" id="simpleModalTitle">Form</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body" id="simpleModalBody"></div>
      <div class="modal-footer"><button class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary-custom" id="simpleModalSave">Simpan</button></div>
    </div></div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    const modalArmada = new bootstrap.Modal(document.getElementById('armadaModal'));
    const simpleModal = new bootstrap.Modal(document.getElementById('simpleModal'));
    let currentRole = 'admin';

    const roleMenus = {
      admin: [
        ['dashboard', 'bi-grid-1x2-fill', 'Dashboard'], ['armada', 'bi-truck', 'Armada'], ['driver', 'bi-person-badge', 'Driver'], ['jalur', 'bi-signpost-2', 'Jalur'], ['trip', 'bi-box-seam', 'Trip'], ['biaya', 'bi-cash-coin', 'Biaya'], ['users', 'bi-people', 'User'], ['laporan', 'bi-file-earmark-bar-graph', 'Laporan']
      ],
      dispatcher: [
        ['dashboard', 'bi-speedometer2', 'Dashboard Operasional'], ['armada', 'bi-truck', 'Status Armada'], ['trip', 'bi-box-seam', 'Penjadwalan Trip'], ['biaya', 'bi-cash-coin', 'Input Biaya'], ['laporan', 'bi-clock-history', 'Riwayat']
      ],
      manajemen: [
        ['dashboard', 'bi-bar-chart-fill', 'Dashboard KPI'], ['armada', 'bi-truck', 'Monitoring Armada'], ['jalur', 'bi-signpost-2', 'Monitoring Jalur'], ['trip', 'bi-box-seam', 'Monitoring Trip'], ['biaya', 'bi-cash-coin', 'Monitoring Biaya'], ['laporan', 'bi-file-earmark-bar-graph', 'Laporan']
      ]
    };

    const roleCopy = {
      admin: ['Dashboard Admin', 'Kelola seluruh data master dan operasional distribusi.', 'Admin', 'Admin memiliki akses penuh untuk tambah, ubah, hapus, dan melihat seluruh data.'],
      dispatcher: ['Dashboard Dispatcher', 'Fokus pada penjadwalan trip, update status armada, dan input biaya.', 'Dispatcher', 'Dispatcher hanya mengelola aktivitas operasional harian seperti trip, status armada, dan biaya.'],
      manajemen: ['Dashboard Manajemen', 'Pantau KPI, laporan, biaya, utilisasi armada, dan performa operasional.', 'Manajemen', 'Manajemen hanya melihat data dan laporan. Tombol tambah, edit, dan hapus disembunyikan.']
    };

    let armada = [
      { id: 1, noPolisi: 'KT 8123 AB', jenis: 'Truk Box', kapasitas: '5 Ton', jalur: 'Balikpapan - Samarinda', status: 'Siap' },
      { id: 2, noPolisi: 'KT 7788 CD', jenis: 'Pickup', kapasitas: '1 Ton', jalur: 'Balikpapan - Penajam', status: 'Dalam Perjalanan' },
      { id: 3, noPolisi: 'KT 9012 EF', jenis: 'Truk Engkel', kapasitas: '3 Ton', jalur: 'Balikpapan - Bontang', status: 'Perbaikan' }
    ];
    let drivers = [{ id: 1, nama: 'Andi Saputra', hp: '081234567890', status: 'Tersedia' }, { id: 2, nama: 'Budi Pratama', hp: '082345678901', status: 'Bertugas' }];
    let jalur = [{ id: 1, nama: 'Balikpapan - Samarinda', asal: 'Balikpapan', tujuan: 'Samarinda' }, { id: 2, nama: 'Balikpapan - Penajam', asal: 'Balikpapan', tujuan: 'Penajam' }, { id: 3, nama: 'Balikpapan - Bontang', asal: 'Balikpapan', tujuan: 'Bontang' }];
    let trips = [{ id: 1, tanggal: '2026-06-01', armada: 'KT 7788 CD', driver: 'Budi Pratama', jalur: 'Balikpapan - Penajam', status: 'Berjalan' }];
    let biaya = [{ id: 1, trip: 'Trip #1 - Balikpapan - Penajam', bbm: 350000, operasional: 150000 }];

    const formatRupiah = value => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
    function getBadge(status) {
      if (['Siap','Tersedia','Selesai'].includes(status)) return 'badge-ready';
      if (['Dalam Perjalanan','Bertugas','Berjalan','Dijadwalkan'].includes(status)) return 'badge-run';
      if (['Perbaikan','Dibatalkan'].includes(status)) return 'badge-repair';
      return 'badge-neutral';
    }

    function changeRole() {
      currentRole = document.getElementById('roleSelector').value;
      document.getElementById('roleBadge').innerText = roleCopy[currentRole][2];
      buildMenu();
      showSection('dashboard');
      applyRoleAccess();
      refreshAll();
    }

    function buildMenu() {
      document.getElementById('sidebarMenu').innerHTML = roleMenus[currentRole].map((m, i) => `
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
    }

    function updateTitle(target) {
      if (target === 'dashboard') {
        document.getElementById('pageTitle').innerText = roleCopy[currentRole][0];
        document.getElementById('pageSubtitle').innerText = roleCopy[currentRole][1];
        return;
      }
      const titleMap = { armada: 'Data Armada', driver: 'Data Driver', jalur: 'Data Jalur', trip: 'Trip Pengiriman', biaya: 'Biaya Perjalanan', laporan: 'Laporan Operasional', users: 'Manajemen User' };
      document.getElementById('pageTitle').innerText = titleMap[target];
      document.getElementById('pageSubtitle').innerText = currentRole === 'manajemen' ? 'Mode monitoring, data hanya dapat dilihat.' : 'Kelola data sesuai hak akses role.';
    }

    function applyRoleAccess() {
      document.querySelectorAll('.crud-admin').forEach(el => el.style.display = currentRole === 'admin' ? '' : 'none');
      document.querySelectorAll('.crud-dispatcher').forEach(el => el.style.display = ['admin','dispatcher'].includes(currentRole) ? '' : 'none');
      document.querySelectorAll('.aksi-col').forEach(el => el.style.display = currentRole === 'manajemen' ? 'none' : '');
      document.getElementById('roleInfo').innerText = roleCopy[currentRole][3];
    }

    function toggleSidebar() { document.getElementById('sidebar').classList.toggle('show'); }

    function refreshAll() { renderDashboard(); renderArmada(); renderDriver(); renderJalur(); renderTrip(); renderBiaya(); renderLaporan(); applyRoleAccess(); }

    function renderDashboard() {
      const totalBiaya = biaya.reduce((sum, b) => sum + b.bbm + b.operasional, 0);
      const statsByRole = {
        admin: [['Total Armada', armada.length, 'bi-truck'], ['Total Driver', drivers.length, 'bi-person-badge'], ['Total Jalur', jalur.length, 'bi-signpost-2'], ['Total User', 3, 'bi-people']],
        dispatcher: [['Armada Siap', armada.filter(a => a.status === 'Siap').length, 'bi-check-circle'], ['Armada Berjalan', armada.filter(a => a.status === 'Dalam Perjalanan').length, 'bi-truck'], ['Trip Hari Ini', trips.length, 'bi-box-seam'], ['Driver Tersedia', drivers.filter(d => d.status === 'Tersedia').length, 'bi-person-check']],
        manajemen: [['Total Trip', trips.length, 'bi-box-seam'], ['Trip Selesai', trips.filter(t => t.status === 'Selesai').length, 'bi-check2-circle'], ['Total Biaya', formatRupiah(totalBiaya), 'bi-cash-coin'], ['Utilisasi', getUtilisasi() + '%', 'bi-activity']]
      };
      document.getElementById('dashboardStats').innerHTML = statsByRole[currentRole].map(s => `
        <div class="col-md-3 col-sm-6"><div class="stat-card"><div class="stat-icon"><i class="bi ${s[2]} fs-4"></i></div><h3>${s[1]}</h3><p>${s[0]}</p></div></div>
      `).join('');

      if (currentRole === 'dispatcher') {
        document.getElementById('mainPanelTitle').innerText = 'Trip dan Status Armada';
        document.getElementById('dashboardTableHead').innerHTML = '<tr><th>Trip</th><th>Armada</th><th>Driver</th><th>Status</th></tr>';
        document.getElementById('dashboardTableBody').innerHTML = trips.map(t => `<tr><td><strong>Trip #${t.id}</strong></td><td>${t.armada}</td><td>${t.driver}</td><td><span class="badge-soft ${getBadge(t.status)}">${t.status}</span></td></tr>`).join('');
      } else {
        document.getElementById('mainPanelTitle').innerText = currentRole === 'admin' ? 'Status Armada' : 'Monitoring Armada';
        document.getElementById('dashboardTableHead').innerHTML = '<tr><th>No Polisi</th><th>Jenis</th><th>Jalur</th><th>Status</th></tr>';
        document.getElementById('dashboardTableBody').innerHTML = armada.map(a => `<tr><td><strong>${a.noPolisi}</strong></td><td>${a.jenis}</td><td>${a.jalur}</td><td><span class="badge-soft ${getBadge(a.status)}">${a.status}</span></td></tr>`).join('');
      }
      renderSidePanel();
    }

    function renderSidePanel() {
      document.getElementById('sidePanelTitle').innerText = currentRole === 'manajemen' ? 'KPI Jalur' : 'Ringkasan Jalur';
      document.getElementById('dashboardSidePanel').innerHTML = jalur.map(r => {
        const total = armada.filter(a => a.jalur === r.nama).length;
        const ready = armada.filter(a => a.jalur === r.nama && a.status === 'Siap').length;
        const percent = total ? Math.round((ready / total) * 100) : 0;
        return `<div class="mb-4"><div class="d-flex justify-content-between mb-2"><strong>${r.nama}</strong><span>${ready}/${total} siap</span></div><div class="progress"><div class="progress-bar" style="width:${percent}%"></div></div></div>`;
      }).join('');
    }

    function renderArmada() {
      const keyword = document.getElementById('searchArmada')?.value?.toLowerCase() || '';
      const filtered = armada.filter(a => `${a.noPolisi} ${a.jenis} ${a.jalur} ${a.status}`.toLowerCase().includes(keyword));
      document.getElementById('armadaTable').innerHTML = filtered.map((a, i) => `
        <tr><td>${i + 1}</td><td><strong>${a.noPolisi}</strong></td><td>${a.jenis}</td><td>${a.kapasitas}</td><td>${a.jalur}</td><td><span class="badge-soft ${getBadge(a.status)}">${a.status}</span></td><td class="aksi-col">${currentRole === 'manajemen' ? '' : `<button class="btn btn-sm btn-light" onclick="editArmada(${a.id})"><i class="bi bi-pencil"></i></button> <button class="btn btn-sm btn-light text-danger crud-admin" onclick="deleteArmada(${a.id})"><i class="bi bi-trash"></i></button>`}</td></tr>
      `).join('');
    }

    function fillJalurSelect() { document.getElementById('jalurArmada').innerHTML = jalur.map(j => `<option>${j.nama}</option>`).join(''); }
    function openArmadaModal() { document.getElementById('armadaId').value = ''; document.getElementById('noPolisi').value = ''; document.getElementById('jenisKendaraan').value = ''; document.getElementById('kapasitas').value = ''; document.getElementById('statusArmada').value = 'Siap'; fillJalurSelect(); modalArmada.show(); }
    function saveArmada() { const id = document.getElementById('armadaId').value; const data = { id: id ? Number(id) : Date.now(), noPolisi: noPolisi.value, jenis: jenisKendaraan.value, kapasitas: kapasitas.value, jalur: jalurArmada.value, status: statusArmada.value }; if (!data.noPolisi || !data.jenis || !data.kapasitas) return alert('Lengkapi data armada.'); if (id) armada = armada.map(a => a.id === Number(id) ? data : a); else armada.push(data); modalArmada.hide(); refreshAll(); }
    function editArmada(id) { const data = armada.find(a => a.id === id); fillJalurSelect(); armadaId.value = data.id; noPolisi.value = data.noPolisi; jenisKendaraan.value = data.jenis; kapasitas.value = data.kapasitas; jalurArmada.value = data.jalur; statusArmada.value = data.status; modalArmada.show(); }
    function deleteArmada(id) { if (confirm('Hapus data armada ini?')) { armada = armada.filter(a => a.id !== id); refreshAll(); } }

    function renderDriver() {
      document.getElementById('driverTable').innerHTML = drivers.map((d, i) => `<tr><td>${i + 1}</td><td><strong>${d.nama}</strong></td><td>${d.hp}</td><td><span class="badge-soft ${getBadge(d.status)}">${d.status}</span></td><td class="aksi-col">${currentRole === 'admin' ? `<button class="btn btn-sm btn-light" onclick="openDriverModal(${d.id})"><i class="bi bi-pencil"></i></button> <button class="btn btn-sm btn-light text-danger" onclick="deleteDriver(${d.id})"><i class="bi bi-trash"></i></button>` : ''}</td></tr>`).join('');
    }
    function openDriverModal(id = null) { const d = drivers.find(x => x.id === id) || { nama: '', hp: '', status: 'Tersedia' }; simpleModalTitle.innerText = 'Form Driver'; simpleModalBody.innerHTML = `<input type="hidden" id="driverId" value="${id || ''}"><div class="mb-3"><label class="form-label">Nama Driver</label><input class="form-control" id="driverNama" value="${d.nama}"></div><div class="mb-3"><label class="form-label">No HP</label><input class="form-control" id="driverHp" value="${d.hp}"></div><div><label class="form-label">Status</label><select class="form-select" id="driverStatus"><option ${d.status === 'Tersedia' ? 'selected' : ''}>Tersedia</option><option ${d.status === 'Bertugas' ? 'selected' : ''}>Bertugas</option><option ${d.status === 'Cuti' ? 'selected' : ''}>Cuti</option></select></div>`; simpleModalSave.onclick = saveDriver; simpleModal.show(); }
    function saveDriver() { const id = driverId.value; const data = { id: id ? Number(id) : Date.now(), nama: driverNama.value, hp: driverHp.value, status: driverStatus.value }; if (!data.nama || !data.hp) return alert('Lengkapi data driver.'); if (id) drivers = drivers.map(d => d.id === Number(id) ? data : d); else drivers.push(data); simpleModal.hide(); refreshAll(); }
    function deleteDriver(id) { if (confirm('Hapus driver ini?')) { drivers = drivers.filter(d => d.id !== id); refreshAll(); } }

    function renderJalur() {
      document.getElementById('jalurCards').innerHTML = jalur.map(j => { const jumlahArmada = armada.filter(a => a.jalur === j.nama).length; const tripJalur = trips.filter(t => t.jalur === j.nama).length; return `<div class="col-md-4"><div class="route-card"><div class="d-flex justify-content-between align-items-start mb-3"><div><h5 class="fw-bold mb-1">${j.nama}</h5><p class="text-muted mb-0">${j.asal} menuju ${j.tujuan}</p></div><i class="bi bi-signpost-2 fs-3 text-primary"></i></div><div class="d-flex justify-content-between border-top pt-3"><span>Armada</span><strong>${jumlahArmada}</strong></div><div class="d-flex justify-content-between mt-2"><span>Total Trip</span><strong>${tripJalur}</strong></div></div></div>`; }).join('');
    }

    function renderTrip() {
      document.getElementById('tripTable').innerHTML = trips.map((t, i) => `<tr><td>${i + 1}</td><td>${t.tanggal}</td><td><strong>${t.armada}</strong></td><td>${t.driver}</td><td>${t.jalur}</td><td><span class="badge-soft ${getBadge(t.status)}">${t.status}</span></td><td class="aksi-col">${currentRole !== 'manajemen' ? `<button class="btn btn-sm btn-light" onclick="openTripModal(${t.id})"><i class="bi bi-pencil"></i></button> <button class="btn btn-sm btn-light text-danger" onclick="deleteTrip(${t.id})"><i class="bi bi-trash"></i></button>` : ''}</td></tr>`).join('');
    }
    function openTripModal(id = null) { const t = trips.find(x => x.id === id) || { tanggal: '', armada: armada[0]?.noPolisi || '', driver: drivers[0]?.nama || '', jalur: jalur[0]?.nama || '', status: 'Dijadwalkan' }; simpleModalTitle.innerText = 'Form Trip Pengiriman'; simpleModalBody.innerHTML = `<input type="hidden" id="tripId" value="${id || ''}"><div class="mb-3"><label class="form-label">Tanggal</label><input type="date" class="form-control" id="tripTanggal" value="${t.tanggal}"></div><div class="mb-3"><label class="form-label">Armada</label><select class="form-select" id="tripArmada">${armada.map(a => `<option ${t.armada === a.noPolisi ? 'selected' : ''}>${a.noPolisi}</option>`).join('')}</select></div><div class="mb-3"><label class="form-label">Driver</label><select class="form-select" id="tripDriver">${drivers.map(d => `<option ${t.driver === d.nama ? 'selected' : ''}>${d.nama}</option>`).join('')}</select></div><div class="mb-3"><label class="form-label">Jalur</label><select class="form-select" id="tripJalur">${jalur.map(j => `<option ${t.jalur === j.nama ? 'selected' : ''}>${j.nama}</option>`).join('')}</select></div><div><label class="form-label">Status</label><select class="form-select" id="tripStatus"><option ${t.status === 'Dijadwalkan' ? 'selected' : ''}>Dijadwalkan</option><option ${t.status === 'Berjalan' ? 'selected' : ''}>Berjalan</option><option ${t.status === 'Selesai' ? 'selected' : ''}>Selesai</option><option ${t.status === 'Dibatalkan' ? 'selected' : ''}>Dibatalkan</option></select></div>`; simpleModalSave.onclick = saveTrip; simpleModal.show(); }
    function saveTrip() { const id = tripId.value; const data = { id: id ? Number(id) : Date.now(), tanggal: tripTanggal.value, armada: tripArmada.value, driver: tripDriver.value, jalur: tripJalur.value, status: tripStatus.value }; if (!data.tanggal) return alert('Tanggal wajib diisi.'); if (id) trips = trips.map(t => t.id === Number(id) ? data : t); else trips.push(data); simpleModal.hide(); refreshAll(); }
    function deleteTrip(id) { if (confirm('Hapus trip ini?')) { trips = trips.filter(t => t.id !== id); refreshAll(); } }

    function renderBiaya() {
      document.getElementById('biayaTable').innerHTML = biaya.map((b, i) => `<tr><td>${i + 1}</td><td><strong>${b.trip}</strong></td><td>${formatRupiah(b.bbm)}</td><td>${formatRupiah(b.operasional)}</td><td><strong>${formatRupiah(b.bbm + b.operasional)}</strong></td><td class="aksi-col">${currentRole !== 'manajemen' ? `<button class="btn btn-sm btn-light" onclick="openBiayaModal(${b.id})"><i class="bi bi-pencil"></i></button> <button class="btn btn-sm btn-light text-danger" onclick="deleteBiaya(${b.id})"><i class="bi bi-trash"></i></button>` : ''}</td></tr>`).join('');
    }
    function openBiayaModal(id = null) { const b = biaya.find(x => x.id === id) || { trip: trips[0] ? `Trip #${trips[0].id} - ${trips[0].jalur}` : '', bbm: 0, operasional: 0 }; simpleModalTitle.innerText = 'Form Biaya Perjalanan'; simpleModalBody.innerHTML = `<input type="hidden" id="biayaId" value="${id || ''}"><div class="mb-3"><label class="form-label">Trip</label><select class="form-select" id="biayaTrip">${trips.map(t => `<option ${b.trip === `Trip #${t.id} - ${t.jalur}` ? 'selected' : ''}>Trip #${t.id} - ${t.jalur}</option>`).join('')}</select></div><div class="mb-3"><label class="form-label">Biaya BBM</label><input type="number" class="form-control" id="biayaBbm" value="${b.bbm}"></div><div><label class="form-label">Biaya Operasional</label><input type="number" class="form-control" id="biayaOperasional" value="${b.operasional}"></div>`; simpleModalSave.onclick = saveBiaya; simpleModal.show(); }
    function saveBiaya() { const id = biayaId.value; const data = { id: id ? Number(id) : Date.now(), trip: biayaTrip.value, bbm: Number(biayaBbm.value), operasional: Number(biayaOperasional.value) }; if (!data.trip) return alert('Minimal harus ada satu trip.'); if (id) biaya = biaya.map(b => b.id === Number(id) ? data : b); else biaya.push(data); simpleModal.hide(); refreshAll(); }
    function deleteBiaya(id) { if (confirm('Hapus biaya ini?')) { biaya = biaya.filter(b => b.id !== id); refreshAll(); } }

    function getUtilisasi() { return armada.length ? Math.round((armada.filter(a => a.status === 'Dalam Perjalanan').length / armada.length) * 100) : 0; }
    function renderLaporan() { const totalBiaya = biaya.reduce((sum, b) => sum + b.bbm + b.operasional, 0); laporanTotalTrip.innerText = trips.length; laporanTotalBiaya.innerText = formatRupiah(totalBiaya); laporanUtilisasi.innerText = getUtilisasi() + '%'; }

    buildMenu();
    refreshAll();
  </script>
</body>
</html>
