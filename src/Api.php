<?php
declare(strict_types=1);

namespace Beyan;

/**
 * Salt okunur REST API (v1). Kimlik doğrulama: Authorization: Bearer <anahtar>.
 * Anahtarlar yalnızca SHA-256 özetleriyle saklanır; düz hali bir kez gösterilir.
 */
final class Api
{
    public static function createToken(string $name, int $userId): string
    {
        $token = 'byn_' . bin2hex(random_bytes(24));
        Db::exec('INSERT INTO api_tokens (name, token_hash, token_prefix, created_by) VALUES (?, ?, ?, ?)',
            [mb_substr($name, 0, 100), hash('sha256', $token), substr($token, 0, 8), $userId]);
        Audit::log('api.token_create', 'api_token', null, ['name' => $name]);
        return $token;
    }

    public static function revoke(int $id): void
    {
        Db::exec('UPDATE api_tokens SET revoked_at = NOW() WHERE id = ? AND revoked_at IS NULL', [$id]);
        Audit::log('api.token_revoke', 'api_token', (string) $id);
    }

    public static function tokens(): array
    {
        return Db::all('SELECT t.*, u.name AS creator FROM api_tokens t JOIN users u ON u.id = t.created_by ORDER BY t.id DESC');
    }

    public static function authenticate(): array
    {
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (!preg_match('/^Bearer\s+(byn_[0-9a-f]{48})$/', $h, $m)) {
            self::json(['error' => 'unauthorized', 'message' => 'Authorization: Bearer <anahtar> gerekli.'], 401);
        }
        $tok = Db::one('SELECT * FROM api_tokens WHERE token_hash = ? AND revoked_at IS NULL', [hash('sha256', $m[1])]);
        if (!$tok) {
            self::json(['error' => 'unauthorized', 'message' => 'Geçersiz ya da iptal edilmiş anahtar.'], 401);
        }
        Db::exec('UPDATE api_tokens SET last_used_at = NOW() WHERE id = ?', [$tok['id']]);
        return $tok;
    }

    public static function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        exit;
    }

    public static function soa(): array
    {
        $v = Soa::currentApproved();
        if (!$v) {
            return ['version' => null, 'entries' => []];
        }
        return [
            'version'     => (int) $v['version_no'],
            'approved_at' => $v['approved_at'],
            'sha256'      => $v['content_sha256'],
            'entries'     => array_map(static fn ($e) => [
                'control'     => $e['code'],
                'title'       => $e['title'],
                'applicable'  => $e['applicable'] === null ? null : (bool) $e['applicable'],
                'impl_status' => $e['impl_status'],
                'owner'       => $e['owner_name'],
                'target_date' => $e['target_date'],
            ], Soa::entries((int) $v['id'])),
        ];
    }

    public static function controlsForRisk(string $riskCode): array
    {
        $v = Soa::workingVersion();
        return Db::all(
            'SELECT c.code, c.title, e.applicable, e.impl_status
               FROM (SELECT control_id, risk_code FROM control_risk_links
                     UNION SELECT rc.control_id, r.code FROM risk_controls rc JOIN risks r ON r.id = rc.risk_id) l
               JOIN controls c ON c.id = l.control_id
          LEFT JOIN soa_entries e ON e.control_id = c.id AND e.soa_version_id = ?
              WHERE l.risk_code = ? ORDER BY c.sort_key',
            [$v['id'] ?? 0, strtoupper($riskCode)]
        );
    }
}
