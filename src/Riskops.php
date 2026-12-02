<?php
declare(strict_types=1);

namespace Beyan;

/**
 * İsteğe bağlı RiskOps bağlantısı.
 *
 * Beklenen uç nokta:  GET {url}/api/risks/{KOD}   (Authorization: Bearer {token})
 * Beklenen yanıt:     {"code":"RISK-2026-0001","title":"...","status":"open|closed"}
 *
 * Yapılandırılmamışsa risk kodları elle girilir ve açık kabul edilir.
 */
final class Riskops
{
    public static function enabled(): bool
    {
        return (string) Config::get('riskops.url', '') !== '';
    }

    /** @return array{title: ?string, open: bool}|null  Bulunamazsa null. */
    public static function fetch(string $code): ?array
    {
        $url = rtrim((string) Config::get('riskops.url'), '/') . '/api/risks/' . rawurlencode($code);
        $ctx = stream_context_create(['http' => [
            'method'        => 'GET',
            'timeout'       => 5,
            'ignore_errors' => true,
            'header'        => "Accept: application/json\r\nAuthorization: Bearer " . Config::get('riskops.token', '') . "\r\n",
        ]]);
        $body = @file_get_contents($url, false, $ctx);
        $status = 0;
        $headers = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?? [])
            : ($http_response_header ?? []);
        foreach ($headers as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                $status = (int) $m[1];
            }
        }
        if ($status === 404) {
            return null;
        }
        if ($status !== 200 || $body === false) {
            throw new \RuntimeException("RiskOps'a ulaşılamadı (HTTP $status).");
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new \RuntimeException('RiskOps yanıtı JSON değil.');
        }
        return [
            'title' => isset($data['title']) ? mb_substr((string) $data['title'], 0, 255) : null,
            'open'  => ($data['status'] ?? 'open') !== 'closed',
        ];
    }

    public static function addLink(int $controlId, string $code, ?string $manualTitle, int $userId): void
    {
        $code = strtoupper(trim($code));
        if (!preg_match('/^RISK-\d{4}-\d{4,}$/', $code)) {
            throw new \DomainException('Risk kodu RISK-YYYY-NNNN biçiminde olmalı.');
        }
        $title = $manualTitle !== null && trim($manualTitle) !== '' ? mb_substr(trim($manualTitle), 0, 255) : null;
        $open = 1;
        $synced = null;
        if (self::enabled()) {
            $remote = self::fetch($code);
            if ($remote === null) {
                throw new \DomainException("$code RiskOps'ta bulunamadı.");
            }
            $title = $remote['title'] ?? $title;
            $open = $remote['open'] ? 1 : 0;
            $synced = date('Y-m-d H:i:s');
        }
        Db::tx(static function () use ($controlId, $code, $title, $open, $synced, $userId): void {
            Db::exec(
                'INSERT INTO control_risk_links (control_id, risk_code, risk_title, risk_open, synced_at, linked_by)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [$controlId, $code, $title, $open, $synced, $userId]
            );
            self::afterLinkChange();
            Audit::log('risk.link', 'control', (string) $controlId, ['risk' => $code]);
        });
    }

    public static function removeLink(int $linkId): void
    {
        $link = Db::one('SELECT * FROM control_risk_links WHERE id = ?', [$linkId]);
        if (!$link) {
            return;
        }
        Db::tx(static function () use ($link): void {
            Db::exec('DELETE FROM control_risk_links WHERE id = ?', [$link['id']]);
            self::afterLinkChange();
            Audit::log('risk.unlink', 'control', (string) $link['control_id'], ['risk' => $link['risk_code']]);
        });
    }

    /** Tüm bağlantıların başlık/durum önbelleğini RiskOps'tan tazeler. */
    public static function syncAll(): array
    {
        $ok = 0;
        $errors = [];
        foreach (Db::all('SELECT DISTINCT risk_code FROM control_risk_links') as $row) {
            try {
                $remote = self::fetch($row['risk_code']);
                if ($remote === null) {
                    $errors[] = "{$row['risk_code']}: RiskOps'ta yok";
                    continue;
                }
                Db::exec(
                    'UPDATE control_risk_links SET risk_title = COALESCE(?, risk_title), risk_open = ?, synced_at = NOW()
                      WHERE risk_code = ?',
                    [$remote['title'], $remote['open'] ? 1 : 0, $row['risk_code']]
                );
                $ok++;
            } catch (\Throwable $e) {
                $errors[] = "{$row['risk_code']}: {$e->getMessage()}";
            }
        }
        self::afterLinkChange();
        return ['synced' => $ok, 'errors' => $errors];
    }

    public static function linksFor(int $controlId): array
    {
        return Db::all('SELECT * FROM control_risk_links WHERE control_id = ? ORDER BY risk_code', [$controlId]);
    }

    private static function afterLinkChange(): void
    {
        $draft = Db::one("SELECT id FROM soa_versions WHERE status = 'draft'");
        if ($draft) {
            Soa::syncRiskReasons((int) $draft['id']);
        }
    }
}
