// ==============================================================================
// INISIALISASI INSTANCE MODAL & VARIABEL GLOBAL
// ==============================================================================
const modalArmada = new bootstrap.Modal(document.getElementById('armadaModal'));
const simpleModal = new bootstrap.Modal(document.getElementById('simpleModal'));
const currentRole = 'admin';

const simpleModalTitle = document.getElementById('simpleModalTitle');
const simpleModalBody  = document.getElementById('simpleModalBody');

const roleMenus = [
  ['dashboard', 'bi-grid-1x2-fill', 'Dashboard'], 
  ['armada', 'bi-truck', 'Armada'], 
  ['driver', 'bi-person-badge', 'Driver'], 
  ['jalur', 'bi-signpost-2', 'Jalur'], 
  ['trip', 'bi-box-seam', 'Trip'], 
  ['biaya', 'bi-cash-coin', 'Biaya'], 
  ['users', 'bi-people', 'User'], 
  ['laporan', 'bi-file-earmark-bar-graph', 'Laporan']
];

const roleCopy = [
  'Dashboard Admin', 
  'Kelola seluruh data master dan operasional distribusi.', 
  'Admin', 
  'Admin memiliki akses penuh untuk tambah, ubah, hapus, dan melihat seluruh data.'
];

console.log("Data Jalur terdeteksi di Frontend JS:", jalur);

const formatRupiah = value => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
const formatKmPerLiter = value => value ? value : '-';

const formatDecimal = value => Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });

function getMaintenancePerKm(jenis) {
  if (jenis === 'Pickup') return 1000;
  if (jenis === 'CDE') return 1800;
  if (jenis === 'CDD') return 2500;
  return 0;
}

function updateMaintenanceInfo() {
  const jenis = document.getElementById('jenisKendaraan')?.value || '';
  const biaya = getMaintenancePerKm(jenis);
  const hidden = document.getElementById('maintenanceArmada');
  const info = document.getElementById('maintenanceInfo');
  if (hidden) hidden.value = biaya;
  if (info) info.innerText = biaya > 0 ? `${formatRupiah(biaya)} / km` : 'Pilih jenis kendaraan terlebih dahulu';
}

function getBadge(status) {
  // Samakan persis dengan teks ENUM database ('Siap Beroperasi', dll)
  if (['Siap Beroperasi', 'Tersedia', 'Selesai'].includes(status)) return 'badge-ready';
  if (['Sedang Dalam Perjalanan', 'Bertugas', 'Berjalan', 'Dijadwalkan'].includes(status)) return 'badge-run';
  if (['Rusak/Perbaikan', 'Dibatalkan'].includes(status)) return 'badge-repair';
  return 'badge-neutral';
}

function buildMenu() {
  document.getElementById('sidebarMenu').innerHTML = roleMenus.map((m, i) => `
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
    document.getElementById('pageTitle').innerText = roleCopy[0];
    document.getElementById('pageSubtitle').innerText = roleCopy[1];
    return;
  }
  const titleMap = { armada: 'Data Armada', driver: 'Data Driver', jalur: 'Data Jalur', trip: 'Trip Pengiriman', biaya: 'Biaya Perjalanan', laporan: 'Laporan Operasional', users: 'Manajemen User' };
  document.getElementById('pageTitle').innerText = titleMap[target];
  document.getElementById('pageSubtitle').innerText = 'Kelola data sesuai hak akses role.';
}

function toggleSidebar() { document.getElementById('sidebar').classList.toggle('show'); }

function refreshAll() { 
  renderDashboard(); 
  renderArmada(); 
  renderDriver(); 
  renderJalur(); 
  renderTrip(); 
  renderBiaya(); 
  renderLaporan(); 
}

function renderDashboard() {
  const stats = [['Total Armada', armada.length, 'bi-truck'], ['Total Driver', drivers.length, 'bi-person-badge'], ['Total Jalur', jalur.length, 'bi-signpost-2'], ['Total User', users.length, 'bi-people']];
  
  document.getElementById('dashboardStats').innerHTML = stats.map(s => `
    <div class="col-md-3 col-sm-6"><div class="stat-card"><div class="stat-icon"><i class="bi ${s[2]} fs-4"></i></div><h3>${s[1]}</h3><p>${s[0]}</p></div></div>
  `).join('');

  document.getElementById('roleInfo').innerText = roleCopy[3];
  document.getElementById('mainPanelTitle').innerText = 'Status Armada';
  document.getElementById('dashboardTableHead').innerHTML = '<tr><th>No Polisi</th><th>Jenis</th><th>Jalur</th><th>Status</th></tr>';
  document.getElementById('dashboardTableBody').innerHTML = armada.map(a => `<tr><td><strong>${a.noPolisi}</strong></td><td>${a.jenis}</td><td>${a.jalur}</td><td><span class="badge-soft ${getBadge(a.status)}">${a.status}</span></td></tr>`).join('');
  
  renderSidePanel();
}

function renderSidePanel() {
  document.getElementById('sidePanelTitle').innerText = 'Ringkasan Jalur';
  
  if (!Array.isArray(jalur)) return;

  document.getElementById('dashboardSidePanel').innerHTML = jalur.map(r => {
    
    // Coba match via jalur_id dulu, fallback ke nama jalur
    const totalById = armada.filter(a => parseInt(a.jalur_id) === parseInt(r.id)).length;
    const totalByName = armada.filter(a => a.jalur === r.nama).length;
    const total = totalById > 0 ? totalById : totalByName;

    const readyById = armada.filter(a => parseInt(a.jalur_id) === parseInt(r.id) && a.status === 'Siap Beroperasi').length;
    const readyByName = armada.filter(a => a.jalur === r.nama && a.status === 'Siap Beroperasi').length;
    const ready = totalById > 0 ? readyById : readyByName;

    const percent = total > 0 ? Math.round((ready / total) * 100) : 0;
    
    return `
      <div class="mb-4">
        <div class="d-flex justify-content-between mb-2">
          <strong>${r.nama || 'Jalur Tanpa Nama'}</strong>
          <span>${ready}/${total} siap</span>
        </div>
        <div class="progress" style="height: 10px; background-color: #e9ecef;">
          <div class="progress-bar bg-success" role="progressbar" 
               style="width:${percent}%" 
               aria-valuenow="${percent}" 
               aria-valuemin="0" 
               aria-valuemax="100">
          </div>
        </div>
        <small class="text-muted">${percent}% armada siap beroperasi</small>
      </div>`;
  }).join('');
}

function renderArmada() {
  const keyword = document.getElementById('searchArmada')?.value?.toLowerCase() || '';
  const filtered = armada.filter(a => `${a.noPolisi} ${a.jenis} ${a.kapasitas} ${a.bbm} ${a.maintenance} ${a.gaji_driver} ${a.jalur} ${a.status}`.toLowerCase().includes(keyword));

  document.getElementById('armadaTable').innerHTML = filtered.map((a, i) => {
    const maintenancePerKm = Number(a.maintenance || getMaintenancePerKm(a.jenis));
    return `
      <tr>
        <td>${i + 1}</td>
        <td><strong>${a.noPolisi}</strong></td>
        <td>${a.jenis}</td>
        <td>${a.kapasitas}</td>
        <td>${formatKmPerLiter(a.bbm)}</td>
        <td>${formatRupiah(maintenancePerKm)} / km</td>
        <td>${formatRupiah(a.gaji_driver)}</td>
        <td>${a.jalur}</td>
        <td><span class="badge-soft ${getBadge(a.status)}">${a.status}</span></td>
        <td class="aksi-col">
          <button class="btn btn-sm btn-light" onclick="editArmada(${a.id})"><i class="bi bi-pencil"></i></button>
          <button class="btn btn-sm btn-light text-danger" onclick="deleteArmada(${a.id})"><i class="bi bi-trash"></i></button>
        </td>
      </tr>
    `;
  }).join('');
}

// RENDER DROPDOWN SELECT OPTION JALUR (MENGGUNAKAN DATA REAL DARI DATABASE)
function fillJalurSelect() { 
  const selectElement = document.getElementById('jalurArmada');
  if (selectElement) {
    if (jalur && jalur.length > 0) {
      selectElement.innerHTML = jalur.map(j => `
        <option value="${j.id}">${j.nama}</option>
      `).join('');
    } else {
      selectElement.innerHTML = `<option value="">-- Tidak ada jalur tersedia --</option>`;
    }
  }
}

// NATIVE BOOTSTRAP EVENT LISTENER: Menjamin dropdown rute jalan disuntik setelah modal terbuka sempurna di layar
const armadaModalEl = document.getElementById('armadaModal');
if (armadaModalEl) {
  armadaModalEl.addEventListener('shown.bs.modal', function () {
    fillJalurSelect(); 
    const trackJalur = armadaModalEl.getAttribute('data-selected-jalur');
    if (trackJalur) {
      document.getElementById('jalurArmada').value = trackJalur;
      armadaModalEl.removeAttribute('data-selected-jalur');
    }
  });
}


const jenisKendaraanEl = document.getElementById('jenisKendaraan');
if (jenisKendaraanEl) {
  jenisKendaraanEl.addEventListener('change', updateMaintenanceInfo);
}

function openArmadaModal() { 
  document.getElementById('armadaId').value = '0'; 
  document.getElementById('noPolisi').value = ''; 
  document.getElementById('jenisKendaraan').value = ''; 
  document.getElementById('kapasitas').value = ''; 
  document.getElementById('bbmArmada').value = '';
  document.getElementById('gajiDriverArmada').value = '';
  document.getElementById('statusArmada').value = ''; 
  updateMaintenanceInfo();
  modalArmada.show(); 
}

function editArmada(id) { 
  const data = armada.find(a => a.id === id); 
  document.getElementById('armadaId').value = data.id; 
  document.getElementById('noPolisi').value = data.noPolisi; 
  document.getElementById('jenisKendaraan').value = data.jenis; 
  document.getElementById('kapasitas').value = data.kapasitas; 
  document.getElementById('bbmArmada').value = data.bbm || '';
  document.getElementById('maintenanceArmada').value = data.maintenance || getMaintenancePerKm(data.jenis);
  document.getElementById('gajiDriverArmada').value = data.gaji_driver || 0;
  document.getElementById('statusArmada').value = data.status;
  updateMaintenanceInfo();
  
  document.getElementById('armadaModal').setAttribute('data-selected-jalur', data.jalur_id);
  modalArmada.show(); 
}

function deleteArmada(id) { if (confirm('Hapus data armada ini secara permanen dari DB?')) { window.location.href = `Services/dasboard.php?action=delete_armada&id=${id}`; } }

function renderDriver() {
  document.getElementById('driverTable').innerHTML = drivers.map((d, i) => `
    <tr>
      <td>${i + 1}</td>
      <td><strong>${d.nama}</strong></td>
      <td>${d.hp}</td>
      <td>${formatRupiah(d.uang_makan || 0)}</td>
      <td><span class="badge-soft ${getBadge(d.status)}">${d.status}</span></td>
      <td class="aksi-col">
        <button class="btn btn-sm btn-light" onclick="editDriver(${d.id})"><i class="bi bi-pencil"></i></button>
        <button class="btn btn-sm btn-light text-danger" onclick="deleteDriver(${d.id})"><i class="bi bi-trash"></i></button>
      </td>
    </tr>`).join('');
}

function openDriverModal() { 
  simpleModalTitle.innerText = 'Form Tambah Driver'; 
  simpleModalBody.innerHTML = `
    <input type="hidden" name="id" value="0">
    <input type="hidden" name="form_type" value="driver">
    <div class="mb-3"><label class="form-label">Nama Driver</label><input class="form-control" name="nama" required></div>
    <div class="mb-3"><label class="form-label">No HP</label><input class="form-control" name="hp" required></div>
    <div class="mb-3"><label class="form-label">Uang Makan</label><input type="number" min="0" class="form-control" name="uang_makan" placeholder="Contoh: 50000" required></div>
    <div><label class="form-label">Status</label><select class="form-select" name="status"><option value="Tersedia">Tersedia</option><option value="Bertugas">Bertugas</option><option value="Cuti">Cuti</option></select></div>`; 
  simpleModal.show(); 
}

function editDriver(id) { 
  const d = drivers.find(x => x.id === id); 
  simpleModalTitle.innerText = 'Edit Driver'; 
  simpleModalBody.innerHTML = `
    <input type="hidden" name="id" value="${d.id}">
    <input type="hidden" name="form_type" value="driver">
    <div class="mb-3"><label class="form-label">Nama Driver</label><input class="form-control" name="nama" value="${d.nama}" required></div>
    <div class="mb-3"><label class="form-label">No HP</label><input class="form-control" name="hp" value="${d.hp}" required></div>
    <div class="mb-3"><label class="form-label">Uang Makan</label><input type="number" min="0" class="form-control" name="uang_makan" value="${d.uang_makan || 0}" required></div>
    <div><label class="form-label">Status</label><select class="form-select" name="status"><option value="Tersedia" ${d.status === 'Tersedia' ? 'selected' : ''}>Tersedia</option><option value="Bertugas" ${d.status === 'Bertugas' ? 'selected' : ''}>Bertugas</option><option value="Cuti" ${d.status === 'Cuti' ? 'selected' : ''}>Cuti</option></select></div>`; 
  simpleModal.show(); 
}

function deleteDriver(id) { if (confirm('Hapus driver ini secara permanen dari DB?')) { window.location.href = `Services/dasboard.php?action=delete_driver&id=${id}`; } }

function renderJalur() {
  document.getElementById('jalurCards').innerHTML = jalur.map(j => { 
    const jumlahArmada = armada.filter(a => a.jalur_id == j.id).length; 
    const tripJalur = trips.filter(t => t.jalur == j.nama).length; 
    return `
      <div class="col-md-4">
        <div class="route-card">
          <div class="d-flex justify-content-between align-items-start mb-3">
            <div>
              <h5 class="fw-bold mb-1">${j.nama}</h5>
              <p class="text-muted mb-0">${j.asal} menuju ${j.tujuan} (${j.jarak} km)</p>
            </div>
            <div class="text-primary fs-3"><i class="bi bi-signpost-2"></i></div>
          </div>
          <div class="d-flex justify-content-between border-top pt-3">
            <span>Armada</span><strong>${jumlahArmada}</strong>
          </div>
          <div class="d-flex justify-content-between mt-2">
            <span>Total Trip</span><strong>${tripJalur}</strong>
          </div>
          <div class="mt-3 pt-2 border-top d-flex justify-content-end gap-1">
            <button type="button" class="btn btn-sm btn-light" onclick="editJalur(${j.id})"><i class="bi bi-pencil"></i></button>
            <button type="button" class="btn btn-sm btn-light text-danger" onclick="deleteJalur(${j.id})"><i class="bi bi-trash"></i></button>
          </div>
        </div>
      </div>`; 
  }).join('');
}

function openJalurModal() { 
  simpleModalTitle.innerText = 'Form Tambah Jalur'; 
  simpleModalBody.innerHTML = `
    <input type="hidden" name="id" value="0">
    <input type="hidden" name="form_type" value="jalur">
    <div class="mb-3"><label class="form-label">Nama Jalur</label><input class="form-control" name="nama_jalur" placeholder="Contoh: Balikpapan - Samarinda" required></div>
    <div class="mb-3"><label class="form-label">Kota Asal</label><input class="form-control" name="asal" required></div>
    <div class="mb-3"><label class="form-label">Kota Tujuan</label><input class="form-control" name="tujuan" required></div>
    <div><label class="form-label">Jarak (km)</label><input type="number" class="form-control" name="jarak" required></div>`; 
  simpleModal.show(); 
}

function editJalur(id) { 
  const j = jalur.find(x => x.id === id); 
  simpleModalTitle.innerText = 'Edit Jalur'; 
  simpleModalBody.innerHTML = `
    <input type="hidden" name="id" value="${j.id}">
    <input type="hidden" name="form_type" value="jalur">
    <div class="mb-3"><label class="form-label">Nama Jalur</label><input class="form-control" name="nama_jalur" value="${j.nama}" required></div>
    <div class="mb-3"><label class="form-label">Kota Asal</label><input class="form-control" name="asal" value="${j.asal}" required></div>
    <div class="mb-3"><label class="form-label">Kota Tujuan</label><input class="form-control" name="tujuan" value="${j.tujuan}" required></div>
    <div><label class="form-label">Jarak (km)</label><input type="number" class="form-control" name="jarak" value="${j.jarak}" required></div>`; 
  simpleModal.show(); 
}

function deleteJalur(id) { if (confirm('Hapus jalur ini secara permanen dari DB?')) { window.location.href = `Services/dasboard.php?action=delete_jalur&id=${id}`; } }

function renderTrip() {
  document.getElementById('tripTable').innerHTML = trips.map((t, i) => `<tr><td>${i + 1}</td><td>${t.tanggal}</td><td><strong>${t.armada}</strong></td><td>${t.driver}</td><td>${t.jalur}</td><td><span class="badge-soft ${getBadge(t.status)}">${t.status}</span></td><td class="aksi-col"><button class="btn btn-sm btn-light" onclick="editTrip(${t.id})"><i class="bi bi-pencil"></i></button> <button class="btn btn-sm btn-light text-danger" onclick="deleteTrip(${t.id})"><i class="bi bi-trash"></i></button></td></tr>`).join('');
}

// Di dalam openTripModal:
function openTripModal() { 
  simpleModalTitle.innerText = 'Form Tambah Trip'; 
  simpleModalBody.innerHTML = `
    <input type="hidden" name="id" value="0">
    <input type="hidden" name="form_type" value="trip">
    <div class="mb-3"><label class="form-label">Tanggal</label><input type="date" class="form-control" name="tanggal" required></div>
    
    <div class="mb-3"><label class="form-label">Armada</label>
      <select class="form-select" name="armada" required>
        ${armada.map(a => `<option value="${a.id}">${a.noPolisi}</option>`).join('')}
      </select>
    </div>
    
    <div class="mb-3"><label class="form-label">Driver</label>
      <select class="form-select" name="driver" required>
        ${drivers.map(d => `<option value="${d.id}">${d.nama}</option>`).join('')}
      </select>
    </div>
    
    <div class="mb-3"><label class="form-label">Jalur</label>
      <select class="form-select" name="jalur" required>
        ${jalur.map(j => `<option value="${j.id}">${j.nama}</option>`).join('')}
      </select>
    </div>
    
    <div><label class="form-label">Status</label>
      <select class="form-select" name="status">
        <option value="Dijadwalkan">Dijadwalkan</option>
        <option value="Berjalan">Berjalan</option>
        <option value="Selesai">Selesai</option>
      </select>
    </div>`; 
  simpleModal.show(); 
}

function editTrip(id) { 
  const t = trips.find(x => x.id === id); 
  simpleModalTitle.innerText = 'Edit Trip'; 
  simpleModalBody.innerHTML = `
    <input type="hidden" name="id" value="${t.id}">
    <input type="hidden" name="form_type" value="trip">
    
    <div class="mb-3">
      <label class="form-label fw-medium">Tanggal</label>
      <input type="date" class="form-control" name="tanggal" value="${t.tanggal}" required>
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">Armada</label>
      <select class="form-select" name="armada" required>
        <option value="">-- Pilih Armada --</option>
        ${armada.map(a => `<option value="${a.id}" ${t.armada == a.id ? 'selected' : ''}>${a.noPolisi || a.nopol}</option>`).join('')}
      </select>
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">Driver</label>
      <select class="form-select" name="driver" required>
        <option value="">-- Pilih Driver --</option>
        ${drivers.map(d => `<option value="${d.id}" ${t.driver == d.id ? 'selected' : ''}>${d.nama}</option>`).join('')}
      </select>
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">Jalur</label>
      <select class="form-select" name="jalur" required>
        <option value="">-- Pilih Jalur --</option>
        ${jalur.map(j => `<option value="${j.id}" ${t.jalur == j.id ? 'selected' : ''}>${j.nama || j.nama_jalur}</option>`).join('')}
      </select>
    </div>
    
    <div class="mb-3">
      <label class="form-label fw-medium">Status</label>
      <select class="form-select" name="status">
        <option value="Dijadwalkan" ${t.status === 'Dijadwalkan' ? 'selected' : ''}>Dijadwalkan</option>
        <option value="Berjalan" ${t.status === 'Berjalan' ? 'selected' : ''}>Berjalan</option>
        <option value="Selesai" ${t.status === 'Selesai' ? 'selected' : ''}>Selesai</option>
        <option value="Dibatalkan" ${t.status === 'Dibatalkan' ? 'selected' : ''}>Dibatalkan</option>
      </select>
    </div>`; 
  simpleModal.show(); 
}

function deleteTrip(id) { if (confirm('Hapus trip ini secara permanen?')) { window.location.href = `Services/dasboard.php?action=delete_trip&id=${id}`; } }

function renderBiaya() {
  const tbody = document.getElementById('biayaTable');
  if (!biaya || biaya.length === 0) {
    tbody.innerHTML = `<tr><td colspan="10" class="text-center text-muted">Belum ada data biaya. Klik Tambah Biaya untuk memilih trip, lalu sistem akan menghitung otomatis.</td></tr>`;
    return;
  }

  tbody.innerHTML = biaya.map((b, i) => `
    <tr>
      <td>${i + 1}</td>
      <td>
        <strong>${b.trip_label || ('Trip #' + b.trip)}</strong><br>
        <small class="text-muted">${b.tanggal || '-'}</small>
      </td>
      <td>
        <strong>${b.armada || '-'}</strong><br>
        <small>${b.driver || '-'} • ${b.jenis_kendaraan || '-'}</small>
      </td>
      <td>
        ${b.jalur || '-'}<br>
        <small class="text-muted">${b.jarak || 0} km</small>
      </td>
      <td>
        <strong>${formatRupiah(b.biaya_bbm || 0)}</strong><br>
        <small>${b.jenis_bbm || '-'} @ ${formatRupiah(b.harga_bbm || 0)} / liter</small><br>
        <small>${formatDecimal(b.liter_bbm)} liter • ${b.konsumsi_bbm || '-'}</small>
      </td>
      <td>
        <strong>${formatRupiah(b.biaya_ongkir || 0)}</strong><br>
        <small>Gaji ${formatRupiah(b.gaji_driver || 0)} + makan ${formatRupiah(b.uang_makan || 0)}</small>
      </td>
      <td>
        <strong>${formatRupiah(b.biaya_maintenance || 0)}</strong><br>
        <small>${formatRupiah(b.maintenance_per_km || 0)} / km</small>
      </td>
      <td><strong>${formatRupiah(b.total_biaya || 0)}</strong></td>
      <td><small>${b.calculated_at || 'Belum dihitung'}</small></td>
      <td class="aksi-col">
        <button class="btn btn-sm btn-light" title="Hitung ulang" onclick="recalculateBiaya(${b.id})"><i class="bi bi-arrow-clockwise"></i></button>
        <button class="btn btn-sm btn-light" title="Edit" onclick="editBiaya(${b.id})"><i class="bi bi-pencil"></i></button>
        <button class="btn btn-sm btn-light text-danger" title="Hapus" onclick="deleteBiaya(${b.id})"><i class="bi bi-trash"></i></button>
      </td>
    </tr>
  `).join('');
}

function buildJenisBbmOptions(selectedJenis = 'Solar') {
  const jenisList = ['Solar', 'Pertalite'];
  return jenisList.map(j => `<option value="${j}" ${selectedJenis === j ? 'selected' : ''}>${j}</option>`).join('');
}

function getLastHargaBbm(jenis = 'Solar') {
  if (!Array.isArray(dataBbm) || dataBbm.length === 0) return '';
  const found = dataBbm.find(b => b.jenis_bbm === jenis) || dataBbm[0];
  return found?.harga || '';
}

function buildTripOptions(selectedId = 0) {
  if (!Array.isArray(trips) || trips.length === 0) {
    return `<option value="">Belum ada trip tersedia</option>`;
  }
  return trips.map(t => `
    <option value="${t.id}" ${Number(selectedId) === Number(t.id) ? 'selected' : ''}>
      Trip #${t.id} - ${t.tanggal || '-'} - ${t.armada || '-'} - ${t.driver || '-'} - ${t.jalur || '-'} (${t.jarak || 0} km)
    </option>
  `).join('');
}

function openBiayaModal() { 
  simpleModalTitle.innerText = 'Form Tambah Biaya'; 
  simpleModalBody.innerHTML = `
    <input type="hidden" name="id" value="0">
    <input type="hidden" name="form_type" value="biaya">
    <input type="hidden" name="bbm_id" value="0">
    <div class="mb-3">
      <label class="form-label">Trip</label>
      <select class="form-select" name="trip" required>${buildTripOptions()}</select>
    </div>
    <div class="mb-3">
      <label class="form-label">Jenis BBM</label>
      <select class="form-select" name="jenis_bbm" id="jenisBbmInput" required>${buildJenisBbmOptions('Solar')}</select>
    </div>
    <div class="mb-3">
      <label class="form-label">Harga BBM per Liter</label>
      <input type="number" min="0" class="form-control" name="harga_bbm" id="hargaBbmInput" placeholder="Contoh: 6800" value="${getLastHargaBbm('Solar')}" required>
      <small class="text-muted">Harga ini akan disimpan ke tabel BBM sesuai armada dan jalur dari trip yang dipilih, lalu dihitung otomatis oleh Python backend.</small>
    </div>`; 
  simpleModal.show(); 
}

function editBiaya(id) { 
  const b = biaya.find(x => x.id === id); 
  simpleModalTitle.innerText = 'Edit Biaya'; 
  simpleModalBody.innerHTML = `
    <input type="hidden" name="id" value="${b.id}">
    <input type="hidden" name="form_type" value="biaya">
    <input type="hidden" name="bbm_id" value="${b.bbm_id || 0}">
    <div class="mb-3">
      <label class="form-label">Trip</label>
      <select class="form-select" name="trip" required>${buildTripOptions(b.trip)}</select>
    </div>
    <div class="mb-3">
      <label class="form-label">Jenis BBM</label>
      <select class="form-select" name="jenis_bbm" required>${buildJenisBbmOptions(b.jenis_bbm || 'Solar')}</select>
    </div>
    <div class="mb-3">
      <label class="form-label">Harga BBM per Liter</label>
      <input type="number" min="0" class="form-control" name="harga_bbm" value="${b.harga_bbm || ''}" placeholder="Contoh: 6800" required>
      <small class="text-muted">Klik Simpan untuk menyimpan harga BBM dan menghitung ulang otomatis.</small>
    </div>`; 
  simpleModal.show(); 
}

function recalculateBiaya(id) {
  window.location.href = `Services/dasboard.php?action=recalculate_biaya&id=${id}`;
}

function recalculateAllBiaya() {
  if (confirm('Hitung ulang seluruh data biaya perjalanan?')) {
    window.location.href = `Services/dasboard.php?action=recalculate_all_biaya`;
  }
}

function deleteBiaya(id) { if (confirm('Hapus data biaya ini secara permanen?')) { window.location.href = `Services/dasboard.php?action=delete_biaya&id=${id}`; } }

function renderLaporan() { 
  const totalBiaya = biaya.reduce((sum, b) => sum + Number(b.total_biaya || 0), 0); 
  const utilisasi = armada.length ? Math.round((armada.filter(a => a.status === 'Sedang Dalam Perjalanan').length / armada.length) * 100) : 0;
  document.getElementById('laporanTotalTrip').innerText = trips.length; 
  document.getElementById('laporanTotalBiaya').innerText = formatRupiah(totalBiaya); 
  document.getElementById('laporanUtilisasi').innerText = utilisasi + '%'; 
}

// Fungsi untuk merender data users ke elemen HTML
function renderUsers() {
  const tableBody = document.getElementById('userTableBody');
  
  // Proteksi jika elemen tidak ditemukan di halaman aktif
  if (!tableBody) return; 

  // Bersihkan isi tabel sebelum diisi data baru
  tableBody.innerHTML = ''; 

  // Jika data kosong, tampilkan pesan informatif
  if (users.length === 0) {
    tableBody.innerHTML = `<tr><td colspan="4" class="text-center text-muted">Belum ada data user di database.</td></tr>`;
    return;
  }

  // Lakukan perulangan untuk setiap data user
  users.forEach((user, index) => {
  const identitas = user.email || user.username || '-';
  
  // 1. Logika untuk menentukan warna badge berdasarkan Role
  let badgeClass = 'bg-secondary'; // Warna default (abu-abu) jika role tidak dikenali
  
  // Pastikan mengubah text menjadi huruf kecil semua (toLowerCase) agar pengecekan kebal terhadap typo huruf besar/kecil (misal: "Admin" atau "admin")
  const roleName = user.role ? user.role.toLowerCase() : ''; 

  if (roleName === 'admin') {
    badgeClass = 'bg-danger';      // Merah
  } else if (roleName === 'dispatcher') {
    badgeClass = 'bg-warning text-dark'; // Kuning
  } else if (roleName === 'manajemen') {
    badgeClass = 'bg-primary';     // Biru
  }

  // 2. Masukkan variabel badgeClass ke dalam template HTML
  const row = document.createElement('tr');
  row.innerHTML = `
    <td class="text-center fw-bold text-muted">${index + 1}</td>
    <td class="fw-medium">${identitas}</td>
    <td class="text-center">
      <span class="badge ${badgeClass}">${user.role}</span>
    </td>
    <td class="text-center">
      <div class="btn-group shadow-sm" role="group">
        <button class="btn btn-sm btn-outline-primary" onclick='editUser(${JSON.stringify(user).replace(/'/g, "\\'")})'>
          <i class="bi bi-pencil-square"></i> Edit
        </button>
        <button class="btn btn-sm btn-outline-danger" onclick="deleteUser(${user.id})">
          <i class="bi bi-trash"></i> Hapus
        </button>
      </div>
    </td>
  `;
  tableBody.appendChild(row);
});
}

// ==============================================================================
// FUNGSI UNTUK MENAMPILKAN MODAL TAMBAH USER BARU
// ==============================================================================
function showAddUserModal() {
  if (typeof simpleModal === 'undefined') return;

  simpleModalTitle.innerText = 'Tambah User Baru';
  simpleModalBody.innerHTML = `
    <input type="hidden" name="id" value="0">
    <input type="hidden" name="form_type" value="users">
    <div class="mb-3">
      <label class="form-label fw-medium">Username</label>
      <input type="text" class="form-control" name="nama" placeholder="Masukkan username" required>
    </div>
    <div class="mb-3">
      <label class="form-label fw-medium">Email</label>
      <input type="email" class="form-control" name="email" placeholder="Masukkan email aktif" required>
    </div>
    <div class="mb-3">
      <label class="form-label fw-medium">Password</label>
      <input type="password" class="form-control" name="password" placeholder="Masukkan password" required>
    </div>
    <div class="mb-3">
      <label class="form-label fw-medium">Role / Hak Akses</label>
      <select class="form-select" name="role" required>
        <option value="" disabled selected>-- Pilih Role --</option>
        <option value="Admin">Admin</option>
        <option value="Dispatcher">Dispatcher</option>
        <option value="Manajemen">Manajemen</option>
      </select>
    </div>
  `;
  simpleModal.show();
}

// Fungsi pembantu untuk menghapus user secara permanen
function deleteUser(id) {
  if (confirm('Apakah Anda yakin ingin menghapus user ini secara permanen?')) {
    window.location.href = `Services/dasboard.php?action=delete_user&id=${id}`;
  }
}

// Contoh pemicu fungsi edit user (menampilkan ke modal edit jika diperlukan)
function editUser(userObj) {
  console.log("Data user yang akan diedit:", userObj);
  
  if (typeof simpleModal !== 'undefined') {
    document.getElementById('simpleModalTitle').innerText = 'Edit User';
    document.getElementById('simpleModalBody').innerHTML = `
      <input type="hidden" name="id" value="${userObj.id}">
      <input type="hidden" name="form_type" value="users">
      <div class="mb-3">
        <label class="form-label">Email</label>
        <input type="email" class="form-control" name="email" value="${userObj.email || ''}" required>
      </div>
      <div class="mb-3">
        <label class="form-label">Role</label>
        <select class="form-select" name="role">
          <option value="admin" ${userObj.role === 'admin' ? 'selected' : ''}>Admin</option>
          <option value="dispatcher" ${userObj.role === 'dispatcher' ? 'selected' : ''}>Dispatcher</option>
          <option value="manajemen" ${userObj.role === 'manajemen' ? 'selected' : ''}>Manajemen</option>
        </select>
      </div>
    `;
    simpleModal.show();
  }
}

// Pastikan fungsi render dipanggil saat seluruh struktur DOM selesai dimuat
document.addEventListener('DOMContentLoaded', () => {
  renderUsers();
});


// JALANKAN PROGRAM PERTAMA KALI
buildMenu();
refreshAll();