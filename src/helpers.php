<?php
declare(strict_types=1);

use Beyan\Csrf;

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

function abort(int $code, string $message = ''): never
{
    throw new Beyan\HttpError($code, $message);
}

function post(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function query(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? 'cli';
}

const THEMES = [
    'org'      => 'Organizasyonel',
    'people'   => 'İnsan',
    'physical' => 'Fiziksel',
    'tech'     => 'Teknolojik',
];

const IMPL_STATUSES = [
    'not_started' => 'Başlanmadı',
    'partial'     => 'Kısmen',
    'implemented' => 'Uygulandı',
];

const VERSION_STATUSES = [
    'draft'      => 'Taslak',
    'in_review'  => 'İncelemede',
    'approved'   => 'Onaylı',
    'superseded' => 'Eski sürüm',
];

const ROLES = [
    'admin'    => 'Yönetici',
    'editor'   => 'Düzenleyici',
    'approver' => 'Onaylayıcı',
    'viewer'   => 'İzleyici',
];

const REASONS = [
    'reason_risk'     => 'Risk',
    'reason_legal'    => 'Yasal',
    'reason_contract' => 'Sözleşme',
    'reason_business' => 'İş gereksinimi',
];

function applicability_label(?int $v): string
{
    return match ($v) {
        1 => 'Uygulanabilir',
        0 => 'Hariç',
        default => 'Karar yok',
    };
}

function fmt_date(?string $d, bool $withTime = false): string
{
    if (!$d) {
        return '—';
    }
    $ts = strtotime($d);
    return $ts ? date($withTime ? 'd.m.Y H:i' : 'd.m.Y', $ts) : '—';
}

function fmt_bytes(int $b): string
{
    return match (true) {
        $b >= 1048576 => number_format($b / 1048576, 1, ',', '.') . ' MB',
        $b >= 1024    => number_format($b / 1024, 0, ',', '.') . ' KB',
        default       => $b . ' B',
    };
}

function setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (Beyan\Db::all('SELECT k, v FROM settings') as $row) {
            $cache[$row['k']] = $row['v'];
        }
    }
    return $cache[$key] ?? $default;
}

/**
 * Bir POST işlemini çalıştırır; iş kuralı ihlallerini (DomainException ya da
 * tetikleyicilerin SIGNAL'i) kullanıcıya flash mesajı olarak gösterip geri döner.
 */
function guard(callable $fn, string $back): never
{
    try {
        $result = $fn();
        if (is_string($result) && str_starts_with($result, '/')) {
            $back = $result;
        }
    } catch (\DomainException $e) {
        flash('error', $e->getMessage());
    } catch (\PDOException $e) {
        $msg = Beyan\Db::ruleViolation($e);
        if ($msg === null) {
            throw $e;
        }
        flash('error', $msg);
    }
    redirect($back);
}

function id_or_null(mixed $v): ?int
{
    return ctype_digit((string) ($v ?? '')) && (int) $v > 0 ? (int) $v : null;
}

function active_users(): array
{
    static $u = null;
    return $u ??= Beyan\Db::all('SELECT id, name, email, role FROM users WHERE is_active = 1 ORDER BY name');
}

function user_options(?int $selected, bool $blank = true, string $blankLabel = '—'): string
{
    $html = $blank ? '<option value="">' . e($blankLabel) . '</option>' : '';
    foreach (active_users() as $u) {
        $html .= '<option value="' . (int) $u['id'] . '"' . ((int) $u['id'] === $selected ? ' selected' : '') . '>' . e($u['name']) . '</option>';
    }
    return $html;
}

function options(array $map, ?string $selected, string $blank = ''): string
{
    $html = $blank !== '' ? '<option value="">' . e($blank) . '</option>' : '';
    foreach ($map as $k => $label) {
        $html .= '<option value="' . e((string) $k) . '"' . ((string) $k === (string) $selected ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $html;
}

function control_options(?int $selected, string $blank = '—'): string
{
    static $rows = null;
    $rows ??= Beyan\Db::all('SELECT id, code, title FROM controls ORDER BY sort_key');
    $html = '<option value="">' . e($blank) . '</option>';
    foreach ($rows as $c) {
        $html .= '<option value="' . (int) $c['id'] . '"' . ((int) $c['id'] === $selected ? ' selected' : '') . '>A.' . e($c['code'] . ' ' . $c['title']) . '</option>';
    }
    return $html;
}

function clause_options(?int $selected, string $blank = '—'): string
{
    $html = '<option value="">' . e($blank) . '</option>';
    foreach (Beyan\Clauses::options() as $c) {
        $html .= '<option value="' . (int) $c['id'] . '"' . ((int) $c['id'] === $selected ? ' selected' : '') . '>Madde ' . e($c['code'] . ' ' . $c['title']) . '</option>';
    }
    return $html;
}

function is_overdue(?string $date): bool
{
    return $date !== null && $date !== '' && $date < date('Y-m-d');
}

/** Durum rozeti: kod → [etiket, ton]. Ton: ok | part | crit | low | muted. */
function status_badge(string $kind, ?string $status): string
{
    static $map = [
        'action' => ['open' => 'low', 'in_progress' => 'part', 'done' => 'part', 'verified' => 'ok', 'cancelled' => 'muted'],
        'audit'  => ['planned' => 'low', 'in_progress' => 'part', 'completed' => 'ok', 'cancelled' => 'muted'],
        'finding'=> ['major_nc' => 'crit', 'minor_nc' => 'part', 'observation' => 'low', 'ofi' => 'muted'],
        'doc'    => ['draft' => 'part', 'active' => 'ok', 'retired' => 'muted'],
        'result' => ['effective' => 'ok', 'partially' => 'part', 'ineffective' => 'crit'],
        'review' => ['draft' => 'part', 'closed' => 'ok'],
        'impl'   => ['implemented' => 'ok', 'partial' => 'part', 'not_started' => 'muted'],
        'prio'   => ['high' => 'crit', 'medium' => 'part', 'low' => 'muted'],
    ];
    $labels = match ($kind) {
        'action'  => Beyan\Actions::STATUSES,
        'audit'   => Beyan\Audits::STATUSES,
        'finding' => Beyan\Audits::FINDING_TYPES,
        'doc'     => Beyan\Documents::STATUSES,
        'result'  => Beyan\ControlTests::RESULTS,
        'review'  => ['draft' => 'Taslak', 'closed' => 'Kapatıldı'],
        'impl'    => IMPL_STATUSES,
        'prio'    => Beyan\Actions::PRIORITIES,
        default   => [],
    };
    if ($status === null || $status === '') {
        return '<span class="badge t-muted">—</span>';
    }
    $tone = $map[$kind][$status] ?? 'muted';
    return '<span class="badge t-' . $tone . '">' . e($labels[$status] ?? $status) . '</span>';
}

/** Hazırlık skoru göstergesi (SVG halka; CSP satır içi stile izin vermediği için öznitelikler). */
function gauge_svg(int $score, string $label = '/ 100'): string
{
    $r = 50;
    $c = 2 * M_PI * $r;
    $dash = round($c * max(0, min(100, $score)) / 100, 2);
    $tone = $score >= 85 ? 'g-ok' : ($score >= 40 ? 'g-part' : 'g-crit');
    return '<svg class="gauge" viewBox="0 0 120 120" role="img" aria-label="Hazırlık skoru ' . $score . '/100">'
        . '<circle class="track" cx="60" cy="60" r="' . $r . '"/>'
        . '<circle class="val ' . $tone . '" cx="60" cy="60" r="' . $r . '" stroke-dasharray="' . $dash . ' ' . round($c, 2) . '" transform="rotate(-90 60 60)"/>'
        . '<text x="60" y="64" text-anchor="middle">' . $score . '</text>'
        . '<text class="sub" x="60" y="80" text-anchor="middle">' . e($label) . '</text></svg>';
}

/** Yatay yüzde çubuğu (SVG). */
function pct_bar(int $pct): string
{
    $w = max(0, min(100, $pct));
    $cls = $w >= 85 ? 'seg-ok' : ($w >= 40 ? 'seg-part' : 'seg-none');
    return '<svg class="bar" viewBox="0 0 100 10" preserveAspectRatio="none" aria-hidden="true">'
        . '<rect class="seg-none" x="0" y="0" width="100" height="10"/>'
        . ($w > 0 ? '<rect class="' . ($cls === 'seg-none' ? 'seg-part' : $cls) . '" x="0" y="0" width="' . $w . '" height="10"/>' : '')
        . '</svg>';
}
