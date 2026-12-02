<?php
declare(strict_types=1);

namespace Beyan;

/** Tüm modüllerde tek kutudan arama. */
final class Search
{
    public static function run(string $q): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $groups = [];

        $groups['Ek A kontrolleri'] = array_map(static fn ($r) => [
            'url' => "/controls/{$r['code']}", 'code' => $r['code'], 'title' => $r['title'], 'meta' => THEMES[$r['theme']],
        ], Db::all('SELECT code, title, theme FROM controls WHERE code LIKE ? OR title LIKE ? ORDER BY sort_key LIMIT 15', [$like, $like]));

        $groups['BGYS maddeleri'] = array_map(static fn ($r) => [
            'url' => "/clauses/{$r['code']}", 'code' => 'Madde ' . $r['code'], 'title' => $r['title'], 'meta' => '',
        ], Db::all('SELECT code, title FROM clauses WHERE code LIKE ? OR title LIKE ? ORDER BY sort_key LIMIT 10', [$like, $like]));

        $groups['Aksiyonlar'] = array_map(static fn ($r) => [
            'url' => "/actions/{$r['code']}", 'code' => $r['code'], 'title' => $r['title'], 'meta' => Actions::STATUSES[$r['status']],
        ], Db::all('SELECT code, title, status FROM actions WHERE code LIKE ? OR title LIKE ? OR description LIKE ? ORDER BY id DESC LIMIT 15', [$like, $like, $like]));

        $groups['Denetim bulguları'] = array_map(static fn ($r) => [
            'url' => "/findings/{$r['code']}", 'code' => $r['code'], 'title' => $r['title'], 'meta' => Audits::FINDING_TYPES[$r['type']],
        ], Db::all('SELECT code, title, type FROM audit_findings WHERE code LIKE ? OR title LIKE ? OR description LIKE ? ORDER BY id DESC LIMIT 15', [$like, $like, $like]));

        $groups['Dokümanlar'] = array_map(static fn ($r) => [
            'url' => "/documents/{$r['code']}", 'code' => $r['code'], 'title' => $r['title'], 'meta' => 'Sürüm ' . $r['version'],
        ], Db::all('SELECT code, title, version FROM documents WHERE code LIKE ? OR title LIKE ? OR summary LIKE ? ORDER BY code LIMIT 15', [$like, $like, $like]));

        $groups['Kanıtlar'] = array_map(static fn ($r) => [
            'url' => "/evidence/{$r['id']}/download", 'code' => '', 'title' => $r['title'], 'meta' => $r['original_name'],
        ], Db::all('SELECT id, title, original_name FROM evidence WHERE deleted_at IS NULL AND (title LIKE ? OR original_name LIKE ?) ORDER BY id DESC LIMIT 10', [$like, $like]));

        $groups['Riskler'] = array_map(static fn ($r) => [
            'url' => '/controls/' . $r['first_control'], 'code' => $r['risk_code'], 'title' => (string) $r['risk_title'],
            'meta' => 'Kontroller: ' . $r['controls'],
        ], Db::all("SELECT l.risk_code, MAX(l.risk_title) AS risk_title,
                           GROUP_CONCAT(c.code ORDER BY c.sort_key SEPARATOR ', ') AS controls,
                           SUBSTRING_INDEX(GROUP_CONCAT(c.code ORDER BY c.sort_key), ',', 1) AS first_control
                      FROM control_risk_links l JOIN controls c ON c.id = l.control_id
                     WHERE l.risk_code LIKE ? OR l.risk_title LIKE ? GROUP BY l.risk_code LIMIT 10", [$like, $like]));

        return array_filter($groups);
    }
}
