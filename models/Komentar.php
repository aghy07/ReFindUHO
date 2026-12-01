<?php
/**
 * Model Komentar — ReFindUHO
 * Mengelola data komentar pada laporan barang hilang & temuan.
 */

class Komentar
{
    private ?PDO $pdo;
    private static bool $tabelDipastikan = false;

    // Properti publik
    public int    $id_komentar  = 0;
    public int    $id_barang    = 0;
    public int    $id_user      = 0;
    public ?int   $parent_id    = null;
    public string $isi_komentar = '';
    public string $created_at   = '';

    // Properti relasi (dari JOIN tabel users & balasan nested)
    public string  $nama_pengirim = '';
    public string  $role_pengirim = 'mahasiswa';
    public ?string $nim_pengirim  = null;
    public array   $balasan       = [];

    /**
     * @param ?PDO $pdo Koneksi database
     */
    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo;
    }

    // -----------------------------------------------------------------
    // HELPER: Pastikan tabel komentar tersedia di database
    // -----------------------------------------------------------------
    private function pastikanTabel(): void
    {
        if ($this->pdo === null || self::$tabelDipastikan) {
            return;
        }

        try {
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS `komentar` (
                    `id_komentar` INT AUTO_INCREMENT PRIMARY KEY,
                    `id_barang` INT NOT NULL,
                    `id_user` INT NOT NULL,
                    `parent_id` INT DEFAULT NULL,
                    `isi_komentar` TEXT NOT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX `idx_komentar_barang_created` (`id_barang`, `created_at`),
                    INDEX `idx_komentar_user` (`id_user`),
                    INDEX `idx_komentar_parent` (`parent_id`),
                    CONSTRAINT `fk_komentar_barang` FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`) ON DELETE CASCADE ON UPDATE CASCADE,
                    CONSTRAINT `fk_komentar_users` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE ON UPDATE CASCADE,
                    CONSTRAINT `fk_komentar_parent` FOREIGN KEY (`parent_id`) REFERENCES `komentar` (`id_komentar`) ON DELETE CASCADE ON UPDATE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");

            // Migrasi otomatis jika tabel komentar sudah ada tanpa kolom parent_id
            $kolom = $this->pdo->query("SHOW COLUMNS FROM `komentar` LIKE 'parent_id'")->fetch();
            if (!$kolom) {
                $this->pdo->exec("
                    ALTER TABLE `komentar`
                    ADD COLUMN `parent_id` INT DEFAULT NULL AFTER `id_user`,
                    ADD INDEX `idx_komentar_parent` (`parent_id`)
                ");
                try {
                    $this->pdo->exec("
                        ALTER TABLE `komentar`
                        ADD CONSTRAINT `fk_komentar_parent`
                        FOREIGN KEY (`parent_id`) REFERENCES `komentar` (`id_komentar`)
                        ON DELETE CASCADE ON UPDATE CASCADE
                    ");
                } catch (PDOException $fkEx) {
                    error_log('ReFindUHO komentar parent FK skipped: ' . $fkEx->getMessage());
                }
            }

            self::$tabelDipastikan = true;
        } catch (PDOException $e) {
            error_log('ReFindUHO komentar table check failed: ' . $e->getMessage());
        }
    }

    // -----------------------------------------------------------------
    // HELPER: Isi properti dari array asosiatif hasil fetch
    // -----------------------------------------------------------------
    private function isiDariArray(array $row): void
    {
        $this->id_komentar   = (int) ($row['id_komentar'] ?? 0);
        $this->id_barang     = (int) ($row['id_barang'] ?? 0);
        $this->id_user       = (int) ($row['id_user'] ?? 0);
        $this->parent_id     = isset($row['parent_id']) && $row['parent_id'] !== null ? (int) $row['parent_id'] : null;
        $this->isi_komentar  = $row['isi_komentar'] ?? '';
        $this->created_at    = $row['created_at'] ?? '';
        $this->nama_pengirim = $row['nama_lengkap'] ?? '';
        $this->role_pengirim = $row['role'] ?? 'mahasiswa';
        $this->nim_pengirim  = $row['nim'] ?? null;
        $this->balasan       = [];
    }

    // =================================================================
    // METHOD: simpan
    // Menyimpan komentar baru ke database.
    // =================================================================
    public function simpan(): bool
    {
        if ($this->pdo === null) {
            return false;
        }

        $this->isi_komentar = trim($this->isi_komentar);

        if ($this->id_barang <= 0 || $this->id_user <= 0 || $this->isi_komentar === '') {
            return false;
        }

        $this->pastikanTabel();

        try {
            $sql = "INSERT INTO komentar (id_barang, id_user, parent_id, isi_komentar)
                    VALUES (:id_barang, :id_user, :parent_id, :isi_komentar)";

            $stmt = $this->pdo->prepare($sql);
            $result = $stmt->execute([
                ':id_barang'    => $this->id_barang,
                ':id_user'      => $this->id_user,
                ':parent_id'    => $this->parent_id,
                ':isi_komentar' => $this->isi_komentar,
            ]);

            if ($result) {
                $this->id_komentar = (int) $this->pdo->lastInsertId();
            }

            return $result;
        } catch (PDOException $e) {
            error_log('ReFindUHO komentar simpan failed: ' . $e->getMessage());
            return false;
        }
    }

    // =================================================================
    // METHOD: ambilByBarang
    // Mengambil seluruh komentar pada satu laporan (urut kronologis).
    // =================================================================
    public function ambilByBarang(int $id_barang): array
    {
        if ($this->pdo === null || $id_barang <= 0) {
            return [];
        }

        $this->pastikanTabel();

        try {
            $sql = "SELECT k.*, u.nama_lengkap, u.role, u.nim
                    FROM komentar k
                    INNER JOIN users u ON u.id_user = k.id_user
                    WHERE k.id_barang = :id_barang
                    ORDER BY k.created_at ASC, k.id_komentar ASC";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':id_barang' => $id_barang]);
            $rows = $stmt->fetchAll();

            $semua = [];
            foreach ($rows as $row) {
                $item = new self($this->pdo);
                $item->isiDariArray($row);
                $semua[$item->id_komentar] = $item;
            }

            $utama = [];
            foreach ($semua as $item) {
                if ($item->parent_id !== null && isset($semua[$item->parent_id])) {
                    $semua[$item->parent_id]->balasan[] = $item;
                } else {
                    $utama[] = $item;
                }
            }

            return $utama;
        } catch (PDOException $e) {
            error_log('ReFindUHO komentar ambilByBarang failed: ' . $e->getMessage());
            return [];
        }
    }

    // =================================================================
    // METHOD: cariById
    // Mencari satu komentar berdasarkan id_komentar.
    // =================================================================
    public function cariById(int $id_komentar): ?self
    {
        if ($this->pdo === null || $id_komentar <= 0) {
            return null;
        }

        $this->pastikanTabel();

        try {
            $sql = "SELECT k.*, u.nama_lengkap, u.role, u.nim
                    FROM komentar k
                    INNER JOIN users u ON u.id_user = k.id_user
                    WHERE k.id_komentar = :id_komentar
                    LIMIT 1";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':id_komentar' => $id_komentar]);
            $row = $stmt->fetch();

            if (!$row) {
                return null;
            }

            $item = new self($this->pdo);
            $item->isiDariArray($row);
            return $item;
        } catch (PDOException $e) {
            error_log('ReFindUHO komentar cariById failed: ' . $e->getMessage());
            return null;
        }
    }

    // =================================================================
    // METHOD: hapus
    // Menghapus komentar berdasarkan id_komentar.
    // =================================================================
    public function hapus(): bool
    {
        if ($this->pdo === null || $this->id_komentar <= 0) {
            return false;
        }

        $this->pastikanTabel();

        try {
            $stmt = $this->pdo->prepare("DELETE FROM komentar WHERE id_komentar = :id_komentar");
            return $stmt->execute([':id_komentar' => $this->id_komentar]);
        } catch (PDOException $e) {
            error_log('ReFindUHO komentar hapus failed: ' . $e->getMessage());
            return false;
        }
    }

    // =================================================================
    // METHOD: dimilikiOleh
    // Mengecek apakah komentar dimiliki oleh user tertentu.
    // =================================================================
    public function dimilikiOleh(int $id_user): bool
    {
        return $this->id_user === $id_user;
    }
}
