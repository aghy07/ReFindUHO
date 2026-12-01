<?php
/**
 * pages/mahasiswa/aktivitas.php — ReFindUHO
 * Halaman Aktivitas pengguna (balasan komentar, laporan disetujui & ditolak).
 */

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../controllers/AuthController.php';
require_once __DIR__ . '/../../controllers/LaporanController.php';

$authController = new AuthController($pdo);
$authController->pastikanLogin();

if ((current_user()['role'] ?? '') !== 'mahasiswa') {
    header('Location: ' . base_url('pages/admin/dashboard.php'));
    exit;
}

$laporanController = new LaporanController($pdo);
$user   = current_user();
$userId = (int) $user['id_user'];

// Handle aksi tandai aktivitas dibaca
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Sesi tidak valid. Silakan muat ulang halaman.');
    } else {
        $aksi = $_POST['aksi'] ?? '';
        if ($aksi === 'tandai_dibaca') {
            $idNotif = (int) ($_POST['id_notifikasi'] ?? 0);
            $laporanController->tandaiAktivitasDibaca($idNotif, $userId);
        } elseif ($aksi === 'tandai_semua_dibaca') {
            $laporanController->tandaiSemuaAktivitasDibaca($userId);
            set_flash('success', 'Semua aktivitas telah ditandai sudah dibaca.');
        }
        header('Location: ' . base_url('pages/mahasiswa/aktivitas.php'));
        exit;
    }
}

$aktivitas   = $laporanController->aktivitasSaya($userId, 30);
$belumDibaca = $laporanController->jumlahAktivitasBelumDibaca($userId);

$pageTitle = 'Aktivitas';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>

<main class="container container-rf py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 fw-bold mb-1">
                Aktivitas
                <?php if ($belumDibaca > 0): ?>
                    <span class="badge rounded-pill bg-danger ms-1" style="font-size: 0.72rem;"><?= $belumDibaca ?> baru</span>
                <?php endif; ?>
            </h1>
            <p class="text-muted mb-0">Pembaruan balasan komentar serta status persetujuan laporan Anda</p>
        </div>
        <?php if ($belumDibaca > 0): ?>
            <form method="POST" action="" class="m-0">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="tandai_semua_dibaca">
                <button type="submit" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-check2-all"></i> Tandai Semua Dibaca
                </button>
            </form>
        <?php endif; ?>
    </div>

    <section class="card-surface" aria-label="Daftar Aktivitas">
        <?php if (empty($aktivitas)): ?>
            <div class="p-5 text-center text-muted">
                <i class="bi bi-bell-slash d-block mb-2" style="font-size: 2.2rem;"></i>
                <p class="mb-1 fw-medium text-dark">Belum ada aktivitas</p>
                <p class="small mb-0">Aktivitas akan muncul di sini ketika ada balasan komentar atau laporan Anda disetujui/ditolak admin.</p>
            </div>
        <?php else: ?>
            <div class="list-group list-group-flush">
                <?php foreach ($aktivitas as $notif): ?>
                    <?php
                    $iconClass = 'bi-reply-fill text-primary';
                    if ($notif->tipe === 'laporan_disetujui') {
                        $iconClass = 'bi-check-circle-fill text-success';
                    } elseif ($notif->tipe === 'laporan_ditolak') {
                        $iconClass = 'bi-x-circle-fill text-danger';
                    }
                    $targetUrl = $notif->id_barang !== null
                        ? base_url('pages/mahasiswa/detail_barang.php?id=' . (int) $notif->id_barang . ($notif->tipe === 'balasan_komentar' ? '#komentar' : ''))
                        : null;
                    ?>
                    <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 <?= $notif->dibaca ? '' : 'bg-light' ?>">
                        <div class="d-flex align-items-start gap-3">
                            <i class="bi <?= $iconClass ?> fs-5 mt-1"></i>
                            <div>
                                <div class="small <?= $notif->dibaca ? 'text-muted' : 'fw-semibold text-dark' ?>">
                                    <?= escape($notif->pesan) ?>
                                    <?php if (!$notif->dibaca): ?>
                                        <span class="badge bg-primary ms-1">Baru</span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-muted font-mono mt-1" style="font-size: 0.72rem;">
                                    <?= escape($notif->created_at) ?>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-2 ms-auto">
                            <?php if ($targetUrl !== null): ?>
                                <a href="<?= escape($targetUrl) ?>" class="btn btn-sm btn-outline-rf-primary">
                                    Lihat
                                </a>
                            <?php endif; ?>
                            <?php if (!$notif->dibaca): ?>
                                <form method="POST" action="" class="m-0">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="aksi" value="tandai_dibaca">
                                    <input type="hidden" name="id_notifikasi" value="<?= (int) $notif->id_notifikasi ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary" title="Tandai sudah dibaca">
                                        <i class="bi bi-check2"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</main>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
