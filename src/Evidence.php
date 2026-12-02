<?php
declare(strict_types=1);

namespace Beyan;

/**
 * Kanıt dosyaları web kökünün dışında, rastgele adlarla saklanır.
 * İndirme her zaman yetki kontrolünden ve denetim izinden geçer.
 */
final class Evidence
{
    private const ALLOWED = [
        'pdf'  => ['application/pdf'],
        'png'  => ['image/png'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'txt'  => ['text/plain'],
        'csv'  => ['text/plain', 'text/csv', 'application/csv'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        'odt'  => ['application/vnd.oasis.opendocument.text', 'application/zip'],
        'ods'  => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip'],
    ];

    public static function allowedExtensions(): array
    {
        return array_keys(self::ALLOWED);
    }

    public static function dir(): string
    {
        $dir = rtrim((string) Config::get('evidence_dir', '/var/lib/beyan/evidence'), '/\\');
        if (!is_dir($dir) || !is_writable($dir)) {
            throw new \RuntimeException("Kanıt klasörü yok ya da yazılamıyor: $dir");
        }
        return $dir;
    }

    /** @param array $file $_FILES içindeki tek bir dosya */
    public static function store(array $file, string $title, ?string $validUntil, array $controlIds, int $userId): int
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
            throw new \DomainException(match ($file['error'] ?? UPLOAD_ERR_NO_FILE) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Dosya izin verilen boyutu aşıyor.',
                UPLOAD_ERR_NO_FILE => 'Dosya seçilmedi.',
                default => 'Dosya yüklenemedi.',
            });
        }
        $size = (int) $file['size'];
        $max = (int) Config::get('max_upload_bytes', 20 * 1024 * 1024);
        if ($size <= 0 || $size > $max) {
            throw new \DomainException('Dosya boyutu en fazla ' . fmt_bytes($max) . ' olabilir.');
        }

        $original = self::cleanName((string) $file['name']);
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        if (!isset(self::ALLOWED[$ext])) {
            throw new \DomainException('Bu dosya türüne izin verilmiyor. İzinli: ' . implode(', ', self::allowedExtensions()));
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: 'application/octet-stream';
        if (!in_array($mime, self::ALLOWED[$ext], true)) {
            throw new \DomainException("Dosya içeriği uzantısıyla uyuşmuyor ($mime).");
        }

        $title = trim($title) !== '' ? mb_substr(trim($title), 0, 200) : $original;
        if ($validUntil !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $validUntil)) {
            $validUntil = null;
        }

        $stored = bin2hex(random_bytes(32));
        $target = self::dir() . '/' . $stored;
        if (!move_uploaded_file($file['tmp_name'], $target)) {
            throw new \RuntimeException('Dosya kanıt klasörüne taşınamadı.');
        }
        chmod($target, 0640);
        $sha = hash_file('sha256', $target);

        try {
            return Db::tx(static function () use ($title, $original, $stored, $mime, $size, $sha, $validUntil, $controlIds, $userId): int {
                $id = Db::insert(
                    'INSERT INTO evidence (title, original_name, stored_name, mime, size_bytes, sha256, valid_until, uploaded_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$title, $original, $stored, $mime, $size, $sha, $validUntil, $userId]
                );
                foreach (array_unique(array_map('intval', $controlIds)) as $cid) {
                    if ($cid > 0) {
                        Db::exec('INSERT IGNORE INTO evidence_control (evidence_id, control_id) VALUES (?, ?)', [$id, $cid]);
                    }
                }
                Audit::log('evidence.upload', 'evidence', (string) $id, ['sha256' => $sha, 'name' => $original]);
                return $id;
            });
        } catch (\Throwable $e) {
            @unlink($target);
            throw $e;
        }
    }

    public static function get(int $id): ?array
    {
        return Db::one(
            'SELECT ev.*, u.name AS uploader FROM evidence ev JOIN users u ON u.id = ev.uploaded_by
              WHERE ev.id = ? AND ev.deleted_at IS NULL',
            [$id]
        );
    }

    public static function forControl(int $controlId): array
    {
        return Db::all(
            'SELECT ev.*, u.name AS uploader FROM evidence ev
               JOIN evidence_control ec ON ec.evidence_id = ev.id
               JOIN users u ON u.id = ev.uploaded_by
              WHERE ec.control_id = ? AND ev.deleted_at IS NULL
           ORDER BY ev.uploaded_at DESC',
            [$controlId]
        );
    }

    public static function all(): array
    {
        return Db::all(
            "SELECT ev.*, u.name AS uploader,
                    GROUP_CONCAT(c.code ORDER BY c.sort_key SEPARATOR ', ') AS controls
               FROM evidence ev
               JOIN users u ON u.id = ev.uploaded_by
          LEFT JOIN evidence_control ec ON ec.evidence_id = ev.id
          LEFT JOIN controls c ON c.id = ec.control_id
              WHERE ev.deleted_at IS NULL
           GROUP BY ev.id
           ORDER BY ev.uploaded_at DESC"
        );
    }

    public static function send(array $ev): never
    {
        $path = self::dir() . '/' . $ev['stored_name'];
        if (!is_file($path)) {
            throw new HttpError(404, 'Kanıt dosyası diskte bulunamadı.');
        }
        Audit::log('evidence.download', 'evidence', (string) $ev['id']);
        $ascii = preg_replace('/[^A-Za-z0-9._-]/', '_', $ev['original_name']);
        header('Content-Type: ' . $ev['mime']);
        header('Content-Length: ' . filesize($path));
        header("Content-Disposition: attachment; filename=\"$ascii\"; filename*=UTF-8''" . rawurlencode($ev['original_name']));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }

    /** Yumuşak silme: kayıt ve dosya kalır, yalnızca listelerden düşer. */
    public static function softDelete(int $id): void
    {
        Db::exec('UPDATE evidence SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL', [$id]);
        Audit::log('evidence.delete', 'evidence', (string) $id);
    }

    public static function link(int $evidenceId, int $controlId): void
    {
        Db::exec('INSERT IGNORE INTO evidence_control (evidence_id, control_id) VALUES (?, ?)', [$evidenceId, $controlId]);
        Audit::log('evidence.link', 'evidence', (string) $evidenceId, ['control_id' => $controlId]);
    }

    public static function unlink(int $evidenceId, int $controlId): void
    {
        Db::exec('DELETE FROM evidence_control WHERE evidence_id = ? AND control_id = ?', [$evidenceId, $controlId]);
        Audit::log('evidence.unlink', 'evidence', (string) $evidenceId, ['control_id' => $controlId]);
    }

    private static function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F"<>:|?*]/u', '', $name) ?? 'dosya';
        return mb_substr($name, 0, 255) ?: 'dosya';
    }
}
