<?php
/**
 * Model Notifikasi — ReFindUHO
 * Mengelola aktivitas notifikasi pengguna (balasan komentar, laporan disetujui/ditolak).
 */

class Notifikasi
{
    private ?PDO $pdo;
    private static bool $tabelDipastikan = false;

    public int    $id_notifikasi = 0;
    public int    $id_user       = 0;
    public ?int   $id_barang     = null;
    public string $tipe          = 'balasan_komentar';
    public string $pesan         = '';
    public bool   $dibaca        = false;
    public string $created_at    = '';

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo;
    }

    // -----------------------------------------------------------------
    // HELPER: Pastikan tabel notifikasi tersedia di database
    // -----------------------------------------------------------------
    private function pastikanTabel(): void
    {
        if ($this->pdo === null || self::$tabelDipastikan) {
            return;
        }

        try {
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS `notifikasi` (
                    `id_notifikasi` INT AUTO_INCREMENT PRIMARY KEY,
                    `id_user` INT NOT NULL,
                    `id_barang` INT DEFAULT NULL,
                    `tipe` ENUM('balasan_komentar', 'laporan_disetujui', 'laporan_ditolak') NOT NULL,
                    `pesan` TEXT NOT NULL,
                    `dibaca` TINYINT(1) NOT NULL DEFAULT 0,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX `idx_notifikasi_user_dibaca` (`id_user`, `dibaca`, `created_at`),
                    CONSTRAINT `fk_notifikasi_users` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE ON UPDATE CASCADE,
                    CONSTRAINT `fk_notifikasi_barang` FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`) ON DELETE CASCADE ON UPDATE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            self::$tabelDipastikan = true;
        } catch (PDOException $e) {
            error_log('ReFindUHO notifikasi table check failed: ' . $e->getMessage());
        }
    }

    private function isiDariArray(array $row): void
    {
        $this->id_notifikasi = (int) ($row['id_notifikasi'] ?? 0);
        $this->id_user       = (int) ($row['id_user'] ?? 0);
        $this->id_barang     = isset($row['id_barang']) && $row['id_barang'] !== null ? (int) $row['id_barang'] : null;
        $this->tipe          = $row['tipe'] ?? 'balasan_komentar';
        $this->pesan         = $row['pesan'] ?? '';
        $this->dibaca        = !empty($row['dibaca']);
        $this->created_at    = $row['created_at'] ?? '';
    }

    // =================================================================
    // METHOD: buat
    // Membuat notifikasi baru untuk pengguna tertentu.
    // =================================================================
    public function buat(int $id_user, ?int $id_barang, string $tipe, string $pesan): bool
    {
        if ($this->pdo === null || $id_user <= 0 || trim($pesan) === '') {
            return false;
        }

        $allowedTipe = ['balasan_komentar', 'laporan_disetujui', 'laporan_ditolak'];
        if (!in_array($tipe, $allowedTipe, true)) {
            return false;
        }

        $this->pastikanTabel();

        try {
            $sql = "INSERT INTO notifikasi (id_user, id_barang, tipe, pesan)
                    VALUES (:id_user, :id_barang, :tipe, :pesan)";
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                ':id_user'   => $id_user,
                ':id_barang' => ($id_barang !== null && $id_barang > 0) ? $id_barang : null,
                ':tipe'      => $tipe,
                ':pesan'     => trim($pesan),
            ]);
        } catch (PDOException $e) {
            error_log('ReFindUHO notifikasi buat failed: ' . $e->getMessage());
            return false;
        }
    }

    // =================================================================
    // METHOD: ambilByUser
    // Mengambil daftar aktivitas terbaru milik user.
    // =================================================================
    public function ambilByUser(int $id_user, int $limit = 15): array
    {
        if ($this->pdo === null || $id_user <= 0) {
            return [];
        }

        $this->pastikanTabel();

        try {
            $limit = max(1, min(50, $limit));
            $sql = "SELECT *
                    FROM notifikasi
                    WHERE id_user = :id_user
                    ORDER BY dibaca ASC, created_at DESC, id_notifikasi DESC
                    LIMIT {$limit}";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':id_user' => $id_user]);
            $rows = $stmt->fetchAll();

            $daftar = [];
            foreach ($rows as $row) {
                $item = new self($this->pdo);
                $item->isiDariArray($row);
                $daftar[] = $item;
            }
            return $daftar;
        } catch (PDOException $e) {
            error_log('ReFindUHO notifikasi ambilByUser failed: ' . $e->getMessage());
            return [];
        }
    }

    // =================================================================
    // METHOD: hitungBelumDibaca
    // Menghitung jumlah notifikasi yang belum dibaca user.
    // =================================================================
    public function hitungBelumDibaca(int $id_user): int
    {
        if ($this->pdo === null || $id_user <= 0) {
            return 0;
        }

        $this->pastikanTabel();

        try {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM notifikasi WHERE id_user = :id_user AND dibaca = 0");
            $stmt->execute([':id_user' => $id_user]);
            return (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log('ReFindUHO notifikasi hitungBelumDibaca failed: ' . $e->getMessage());
            return 0;
        }
    }

    // =================================================================
    // METHOD: tandaiDibaca
    // Menandai satu notifikasi sebagai sudah dibaca.
    // =================================================================
    public function tandaiDibaca(int $id_notifikasi, int $id_user): bool
    {
        if ($this->pdo === null || $id_notifikasi <= 0 || $id_user <= 0) {
            return false;
        }

        $this->pastikanTabel();

        try {
            $stmt = $this->pdo->prepare("UPDATE notifikasi SET dibaca = 1 WHERE id_notifikasi = :id_notifikasi AND id_user = :id_user");
            return $stmt->execute([
                ':id_notifikasi' => $id_notifikasi,
                ':id_user'       => $id_user,
            ]);
        } catch (PDOException $e) {
            error_log('ReFindUHO notifikasi tandaiDibaca failed: ' . $e->getMessage());
            return false;
        }
    }

    // =================================================================
    // METHOD: tandaiSemuaDibaca
    // Menandai seluruh notifikasi milik user sebagai sudah dibaca.
    // =================================================================
    public function tandaiSemuaDibaca(int $id_user): bool
    {
        if ($this->pdo === null || $id_user <= 0) {
            return false;
        }

        $this->pastikanTabel();

        try {
            $stmt = $this->pdo->prepare("UPDATE notifikasi SET dibaca = 1 WHERE id_user = :id_user AND dibaca = 0");
            return $stmt->execute([':id_user' => $id_user]);
        } catch (PDOException $e) {
            error_log('ReFindUHO notifikasi tandaiSemuaDibaca failed: ' . $e->getMessage());
            return false;
        }
    }
}
