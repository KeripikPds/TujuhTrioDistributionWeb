<?php
require_once __DIR__ . "/function.php";
requireRole(["admin"]);

// ==============================================================================
// 1. INISIALISASI KONEKSI DATABASE
// Gunakan pengecekan isset agar tidak tabrakan dengan koneksi di index.php
// ==============================================================================
if (!isset($conn)) {
    $hostname      = "localhost";
    $username      = "root";
    $password      = "";
    $database_name = "data_distribusi";

    $conn = new mysqli($hostname, $username, $password, $database_name);

    if ($conn->connect_error) {
        die("Koneksi Database Gagal di dasboard.php: " . $conn->connect_error);
    }
}

// ============================================================================== 
// FUNGSI BANTU PERHITUNGAN BIAYA
// ============================================================================== 
function maintenancePerKmByJenis($jenis) {
    switch ($jenis) {
        case 'Pickup': return 1000;
        case 'CDE': return 1800;
        case 'CDD': return 2500;
        default: return 0;
    }
}

function runBiayaCalculatorPython($biayaId = null, $calculateAll = false) {
    $script = __DIR__ . DIRECTORY_SEPARATOR . 'biaya_calculator.py';
    if (!file_exists($script)) {
        return false;
    }

    $host = $GLOBALS['hostname'] ?? 'localhost';
    $user = $GLOBALS['username'] ?? 'root';
    $pass = $GLOBALS['password'] ?? '';
    $db   = $GLOBALS['database_name'] ?? 'data_distribusi';

    $args = ' --host ' . escapeshellarg($host)
          . ' --user ' . escapeshellarg($user)
          . ' --password ' . escapeshellarg($pass)
          . ' --database ' . escapeshellarg($db);

    if ($calculateAll) {
        $args .= ' --all';
    } else {
        $args .= ' --biaya-id ' . intval($biayaId);
    }

    $pythonCommands = ['python', 'python3', 'py -3'];
    foreach ($pythonCommands as $python) {
        $cmd = $python . ' ' . escapeshellarg($script) . $args . ' 2>&1';
        $output = @shell_exec($cmd);
        if (is_string($output) && strpos($output, '"ok": true') !== false) {
            return true;
        }
    }
    return false;
}

function ensureBbmRecordForTrip($conn, $tripId, $jenisBbm, $hargaBbm, $existingBbmId = 0) {
    $tripId = intval($tripId);
    $hargaBbm = intval($hargaBbm);
    $jenisBbm = $conn->real_escape_string(trim($jenisBbm));
    $existingBbmId = intval($existingBbmId);

    $resTrip = $conn->query("SELECT armada_id, jalur_id FROM trip WHERE id = $tripId LIMIT 1");
    if (!$resTrip || $resTrip->num_rows < 1) {
        return 0;
    }

    $trip = $resTrip->fetch_assoc();
    $armadaId = intval($trip['armada_id'] ?? 0);
    $jalurId = intval($trip['jalur_id'] ?? 0);

    if ($armadaId <= 0 || $jalurId <= 0 || $hargaBbm <= 0 || empty($jenisBbm)) {
        return 0;
    }

    if ($existingBbmId > 0) {
        $conn->query("UPDATE bbm SET jenis_bbm='$jenisBbm', harga=$hargaBbm, armada_id=$armadaId, jalur_id=$jalurId WHERE id=$existingBbmId");
        return $existingBbmId;
    }

    $resExisting = $conn->query("SELECT id FROM bbm WHERE jenis_bbm='$jenisBbm' AND harga=$hargaBbm AND armada_id=$armadaId AND jalur_id=$jalurId LIMIT 1");
    if ($resExisting && $resExisting->num_rows > 0) {
        $row = $resExisting->fetch_assoc();
        return intval($row['id']);
    }

    $conn->query("INSERT INTO bbm (jenis_bbm, harga, armada_id, jalur_id) VALUES ('$jenisBbm', $hargaBbm, $armadaId, $jalurId)");
    return intval($conn->insert_id);
}






// ==============================================================================
// 2. PROSES HAPUS DATA (BERJALAN HANYA JIKA GET ?action= DIPICU)
// ==============================================================================
// ==============================================================================
// 2. PROSES HAPUS DATA (BERJALAN HANYA JIKA GET ?action= DIPICU)
// ==============================================================================
if (isset($_GET['action'])) {
    $id     = intval($_GET['id'] ?? 0);
    $action = $_GET['action'];

    if ($action === 'delete_armada') {
        $conn->query("DELETE FROM armada WHERE id = $id");
    } elseif ($action === 'delete_driver') {
        $conn->query("DELETE FROM drivers WHERE id = $id");
    } elseif ($action === 'delete_jalur') {
        $conn->query("DELETE FROM jalur WHERE id = $id");
    } elseif ($action === 'delete_trip') {
        $conn->query("DELETE FROM trip WHERE id = $id");
    } elseif ($action === 'delete_biaya') {
        $conn->query("DELETE FROM biaya WHERE id = $id");
    } elseif ($action === 'recalculate_biaya') {
        runBiayaCalculatorPython($id, false);
    } elseif ($action === 'recalculate_all_biaya') {
        runBiayaCalculatorPython(null, true);
    } 
    // 👇 PINDAHKAN KE SINI 👇
    elseif ($action === 'delete_user') {
        $conn->query("DELETE FROM users WHERE id = $id");
    }

    // Pastikan header dan exit tetap di paling bawah blok ini
    header("Location: ../index.php");
    exit;
}

    


// ==============================================================================
// 3. PROSES TAMBAH & EDIT DATA (BERJALAN HANYA JIKA METHOD POST)
// ==============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

 // --- MANAJEMEN USERS ---
        if (isset($_POST['form_type']) && $_POST['form_type'] === 'users') {
            $id = intval($_POST['id'] ?? 0);
            
            // Tangkap username dan email sekaligus
            $username = $conn->real_escape_string($_POST['nama'] ?? ''); 
            $email    = $conn->real_escape_string($_POST['email'] ?? '');
            $role     = $conn->real_escape_string($_POST['role'] ?? '');

            if ($id > 0) {
                // UPDATE (Ubah data lama)
                $query = "UPDATE users SET nama='$username', email='$email', role='$role' WHERE id=$id";
            } else {
                // INSERT (Tambah data baru)
                $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
                $query = "INSERT INTO users (nama, email, password, role) VALUES ('$username', '$email', '$password', '$role')";
            }
            $conn->query($query);
        }

    // --------------------------------------------------------------------------
    // A. FORM ARMADA
    // Dikenali dari adanya field 'nopol' (bukan form_type, karena modal armada
    // punya form sendiri dan tidak memakai field form_type)
    // --------------------------------------------------------------------------
    if (isset($_POST['nopol'])) {
        $id        = isset($_POST['id']) ? intval($_POST['id']) : 0;
        $noPolisi  = $conn->real_escape_string(trim($_POST['nopol']          ?? ''));
        $jenis     = $conn->real_escape_string(trim($_POST['tipe_kendaraan'] ?? ''));
        $kapasitas = $conn->real_escape_string(trim($_POST['kapasitas_muatan'] ?? ''));
        $bbm       = $conn->real_escape_string(trim($_POST['bbm'] ?? '')); // konsumsi BBM: contoh 9 km/Liter
        $maintenance = maintenancePerKmByJenis($jenis);
        $gaji_driver = intval($_POST['gaji_driver'] ?? 0);
        $status    = $conn->real_escape_string(trim($_POST['status']         ?? ''));

        // jalur_id boleh NULL jika tidak dipilih
        $jalur_id  = (isset($_POST['jalur_id']) && $_POST['jalur_id'] !== '')
                     ? intval($_POST['jalur_id'])
                     : 'NULL';

        if (empty($noPolisi) || empty($jenis) || empty($kapasitas) || empty($bbm)) {
            echo "<script>alert('Data armada tidak lengkap!'); window.history.back();</script>";
            exit;
        }

        if ($id > 0) {
            // PERBAIKAN: Ubah status='$status' menjadi status_terkini='$status'
            $query = "UPDATE armada
                      SET nopol='$noPolisi', tipe_kendaraan='$jenis', kapasitas_muatan='$kapasitas',
                          jalur_id=$jalur_id, bbm='$bbm', maintenance=$maintenance,
                          gaji_driver=$gaji_driver, status_terkini='$status'
                      WHERE id=$id";
        } else {
            // PERBAIKAN: Ubah kolom status menjadi status_terkini
            $query = "INSERT INTO armada (nopol, tipe_kendaraan, kapasitas_muatan, jalur_id, bbm, maintenance, gaji_driver, status_terkini)
                      VALUES ('$noPolisi', '$jenis', '$kapasitas', $jalur_id, '$bbm', $maintenance, $gaji_driver, '$status')";
        }
        $conn->query($query);

        header("Location: ../index.php");
        exit;
    }

    // --------------------------------------------------------------------------
    // B. FORM DINAMIS LAINNYA (DRIVER, JALUR, TRIP, BIAYA)
    // Dikenali dari field 'form_type'
    // --------------------------------------------------------------------------
    if (isset($_POST['form_type'])) {
        $form_type = $_POST['form_type'];
        $id        = isset($_POST['id']) ? intval($_POST['id']) : 0;

        // --- DRIVER ---
        if ($form_type === 'driver') {
            $nama        = $conn->real_escape_string(trim($_POST['nama']   ?? ''));
            $hp          = $conn->real_escape_string(trim($_POST['hp']     ?? ''));
            $uang_makan  = intval($_POST['uang_makan'] ?? 0);
            $status      = $conn->real_escape_string(trim($_POST['status'] ?? ''));

            if ($id > 0) {
                $query = "UPDATE drivers SET nama='$nama', hp='$hp', uang_makan=$uang_makan, status='$status' WHERE id=$id";
            } else {
                $query = "INSERT INTO drivers (nama, hp, uang_makan, status) VALUES ('$nama', '$hp', $uang_makan, '$status')";
            }
            $conn->query($query);
        }

        // --- JALUR ---
        if ($form_type === 'jalur') {
            $nama_jalur = $conn->real_escape_string(trim($_POST['nama_jalur'] ?? ''));
            $asal       = $conn->real_escape_string(trim($_POST['asal']       ?? ''));
            $tujuan     = $conn->real_escape_string(trim($_POST['tujuan']     ?? ''));
            $jarak      = intval($_POST['jarak'] ?? 0);

            if ($id > 0) {
                $query = "UPDATE jalur
                          SET nama_jalur='$nama_jalur', asal='$asal', tujuan='$tujuan', jarak=$jarak
                          WHERE id=$id";
            } else {
                $query = "INSERT INTO jalur (nama_jalur, asal, tujuan, jarak)
                          VALUES ('$nama_jalur', '$asal', '$tujuan', $jarak)";
            }
            $conn->query($query);
        }

        // --- TRIP ---
        if ($form_type === 'trip') {
            $tanggal = $conn->real_escape_string($_POST['tanggal'] ?? '');
            
            // PENTING: Gunakan intval agar yang masuk ke DB adalah angka ID
            $armada  = intval($_POST['armada'] ?? 0); 
            $driver  = intval($_POST['driver'] ?? 0);
            $jalur   = intval($_POST['jalur']  ?? 0);
            $status  = $conn->real_escape_string($_POST['status'] ?? '');

            if ($id > 0) {
                // Jangan pakai tanda kutip untuk ID (armada_id, driver_id, dll)
                $query = "UPDATE trip SET tanggal='$tanggal', armada_id=$armada, driver_id=$driver, jalur_id=$jalur, status='$status' WHERE id=$id";
            } else {
                // Jangan pakai tanda kutip untuk ID
                $query = "INSERT INTO trip (tanggal, armada_id, driver_id, jalur_id, status) VALUES ('$tanggal', $armada, $driver, $jalur, '$status')";
            }
            $conn->query($query);
        }

        // --- BIAYA ---
        if ($form_type === 'biaya') {
            $trip = intval($_POST['trip'] ?? 0);
            $jenis_bbm = $conn->real_escape_string(trim($_POST['jenis_bbm'] ?? ''));
            $harga_bbm = intval($_POST['harga_bbm'] ?? 0);
            $existing_bbm_id = intval($_POST['bbm_id'] ?? 0);

            if ($trip <= 0) {
                echo "<script>alert('Trip wajib dipilih!'); window.history.back();</script>";
                exit;
            }

            if (empty($jenis_bbm) || $harga_bbm <= 0) {
                echo "<script>alert('Jenis BBM dan harga BBM wajib diisi!'); window.history.back();</script>";
                exit;
            }

            $bbm = ensureBbmRecordForTrip($conn, $trip, $jenis_bbm, $harga_bbm, $existing_bbm_id);
            if ($bbm <= 0) {
                echo "<script>alert('Data BBM gagal dibuat. Pastikan trip memiliki armada dan jalur.'); window.history.back();</script>";
                exit;
            }

            if ($id > 0) {
                $query = "UPDATE biaya
                          SET trip_id=$trip, bbm_id=$bbm, operasional_id=0
                          WHERE id=$id";
                $conn->query($query);
                runBiayaCalculatorPython($id, false);
            } else {
                $query = "INSERT INTO biaya (trip_id, bbm_id, operasional_id)
                          VALUES ($trip, $bbm, 0)";
                $conn->query($query);
                $newId = $conn->insert_id;
                runBiayaCalculatorPython($newId, false);
            }
        }

          
        header("Location: ../index.php");
        exit;
    }
}