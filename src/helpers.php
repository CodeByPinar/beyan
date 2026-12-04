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

function setting(string $key, string $default = '', bool $reset = false): string
{
    static $cache = null;
    if ($reset) {
        $cache = null;
        return '';
    }
    if ($cache === null) {
        $cache = [];
        foreach (Beyan\Db::all('SELECT k, v FROM settings') as $row) {
            $cache[$row['k']] = $row['v'];
        }
    }
    return $cache[$key] ?? $default;
}

/** Ayarlar değiştikten sonra önbelleği boşaltır. */
function settings_reset(): void
{
    setting('', '', true);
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
        'risk'     => ['open' => 'part', 'treating' => 'low', 'accepted' => 'ok', 'closed' => 'muted'],
        'asset'    => ['active' => 'ok', 'retired' => 'muted'],
        'class'    => ['public' => 'muted', 'internal' => 'low', 'confidential' => 'part', 'restricted' => 'crit'],
        'crit3'    => ['1' => 'muted', '2' => 'part', '3' => 'crit'],
        'crit'     => ['low' => 'muted', 'medium' => 'low', 'high' => 'part', 'critical' => 'crit'],
        'sev'      => ['low' => 'muted', 'medium' => 'low', 'high' => 'part', 'critical' => 'crit'],
        'supplier' => ['candidate' => 'part', 'active' => 'ok', 'suspended' => 'crit', 'terminated' => 'muted'],
        'assess'   => ['approved' => 'ok', 'conditional' => 'part', 'rejected' => 'crit'],
        'incident' => ['new' => 'crit', 'triage' => 'part', 'contained' => 'low', 'resolved' => 'ok', 'closed' => 'muted'],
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
        'risk'    => Beyan\Risks::STATUSES,
        'asset'   => Beyan\Assets::STATUSES,
        'class'   => Beyan\Assets::CLASSES,
        'crit3'   => ['1' => 'Düşük kritik', '2' => 'Orta kritik', '3' => 'Yüksek kritik'],
        'crit'    => Beyan\Suppliers::CRITICALITY,
        'sev'     => Beyan\Incidents::SEVERITIES,
        'supplier'=> Beyan\Suppliers::STATUSES,
        'assess'  => Beyan\Suppliers::RESULTS,
        'incident'=> Beyan\Incidents::STATUSES,
        default   => [],
    };
    if ($status === null || $status === '') {
        return '<span class="badge t-muted">—</span>';
    }
    $tone = $map[$kind][$status] ?? 'muted';
    return '<span class="badge t-' . $tone . '">' . e($labels[$status] ?? $status) . '</span>';
}

/** Risk puanı rozeti: düzeye göre renk, iştah üstü ise vurgulu. */
function risk_score(?int $score, bool $over = false): string
{
    if ($score === null) {
        return '<span class="muted">—</span>';
    }
    $lvl = Beyan\Risks::level($score);
    return '<span class="rscore r-' . $lvl . ($over ? ' r-over' : '') . '" title="' . e(Beyan\Risks::LEVELS[$lvl]) . ($over ? ' · iştah üstü' : '') . '">' . $score . '</span>';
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

/**
 * Satır içi SVG ikon (CSP'ye takılmaz, ek istek yok). Çizgiler currentColor ile boyanır.
 * Yollar elle çizildi; 24x24 ızgara.
 */
function icon(string $name, string $cls = ''): string
{
    static $p = [
        'home'     => '<path d="M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/>',
        'me'       => '<circle cx="9" cy="8" r="4"/><path d="M2 21c0-3.9 3.1-7 7-7s7 3.1 7 7"/><path d="M16 11l2 2 4-4"/>',
        'search'   => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
        'shield'   => '<path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'list'     => '<path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>',
        'file'     => '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
        'flask'    => '<path d="M9 3h6M10 3v6l-5.5 9.5A1.7 1.7 0 0 0 6 21h12a1.7 1.7 0 0 0 1.5-2.5L14 9V3"/><path d="M7 15h10"/>',
        'clipboard'=> '<path d="M9 4H7a1 1 0 0 0-1 1v15a1 1 0 0 0 1 1h10a1 1 0 0 0 1-1V5a1 1 0 0 0-1-1h-2"/><path d="M9 3h6v3H9zM9 14l2 2 4-4"/>',
        'board'    => '<path d="M3 4h18v11H3zM12 15v4M8 21l4-2 4 2"/>',
        'target'   => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>',
        'folder'   => '<path d="M3 7a1 1 0 0 1 1-1h5l2 2h9a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/>',
        'clip'     => '<path d="M20 11.5l-8 8a5 5 0 0 1-7-7l8.5-8.5a3.5 3.5 0 0 1 5 5L10 17.5a2 2 0 0 1-3-3L14.5 7"/>',
        'chart'    => '<path d="M4 20h16M7 16v-5M12 16V6M17 16v-8"/>',
        'users'    => '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M16 4.5a3.5 3.5 0 0 1 0 7M18 14c2 .6 3.5 2.9 3.5 6"/>',
        'key'      => '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M17 6l3 3M15 8l2 2"/>',
        'sliders'  => '<path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/>',
        'history'  => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>',
        'sun'      => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'moon'     => '<path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/>',
        'logout'   => '<path d="M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4M10 16l-4-4 4-4M6 12h10"/>',
        'menu'     => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'check'    => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
        'alert'    => '<path d="M12 3l10 18H2z"/><path d="M12 10v4M12 17.5v.01"/>',
        'layers'   => '<path d="M12 3l9 5-9 5-9-5z"/><path d="M3 13l9 5 9-5"/>',
        'ban'      => '<circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/>',
        'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'lock'     => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'grid'     => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'box'      => '<path d="M3 7l9-4 9 4v10l-9 4-9-4z"/><path d="M3 7l9 4 9-4M12 11v10"/>',
        'bolt'     => '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>',
        'truck'    => '<path d="M2 6h12v10H2zM14 10h4l3 3v3h-7z"/><circle cx="6" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
        'grad'     => '<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11v5c0 1.7 2.7 3 6 3s6-1.3 6-3v-5M22 9v6"/>',
        'scale'    => '<path d="M12 3v18M5 21h14M5 7h14M5 7l-3 7a3 3 0 0 0 6 0zM19 7l-3 7a3 3 0 0 0 6 0z"/>',
        'package'  => '<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8M7.5 5.5l9 5"/>',
        'mail'     => '<rect x="3" y="5" width="18" height="14" rx="1"/><path d="M3 6l9 7 9-7"/>',
        'tree'     => '<rect x="9" y="3" width="6" height="5" rx="1"/><rect x="2" y="16" width="6" height="5" rx="1"/><rect x="16" y="16" width="6" height="5" rx="1"/><path d="M12 8v4M5 16v-4h14v4"/>',
    ];
    return '<svg class="i' . ($cls !== '' ? ' ' . e($cls) : '') . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
        . ($p[$name] ?? $p['file']) . '</svg>';
}

/** Ad soyaddan iki harflik avatar metni. */
function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $first = $parts[0] ?? '';
    $last = count($parts) > 1 ? $parts[count($parts) - 1] : '';
    return mb_strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1));
}

/** Boş ya da yalnız boşluksa null, değilse kırpılmış metin. */
function str_or_null(mixed $v, int $max = 0): ?string
{
    $v = trim((string) ($v ?? ''));
    if ($v === '') {
        return null;
    }
    return $max > 0 ? mb_substr($v, 0, $max) : $v;
}

/** YYYY-AA-GG biçiminde geçerli tarih mi? */
function is_date(?string $d): bool
{
    if ($d === null || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m)) {
        return false;
    }
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

/** Formdan gelen tarih/saat (YYYY-AA-GGTSS:DD) → MariaDB DATETIME ya da null. */
function datetime_or_null(?string $v): ?string
{
    $v = trim((string) $v);
    if ($v === '') {
        return null;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/', $v) || strtotime($v) === false) {
        throw new \DomainException("Geçersiz tarih/saat: $v");
    }
    return date('Y-m-d H:i:s', strtotime(str_replace('T', ' ', $v)));
}

/** Form tarih-saat alanı için değer. */
function dt_input(?string $v): string
{
    return $v ? date('Y-m-d\TH:i', strtotime($v)) : '';
}

/** Seçili kimlikleri (checkbox dizisi) tam sayı listesine çevirir. */
function id_list(mixed $v): array
{
    return array_values(array_unique(array_filter(array_map('intval', is_array($v) ? $v : []), static fn ($i) => $i > 0)));
}

/** Çoklu seçim kutuları için kontrol listesi (ızgara). */
function control_checks(string $name, array $selectedIds): string
{
    static $rows = null;
    $rows ??= Beyan\Db::all('SELECT id, code, title FROM controls ORDER BY sort_key');
    $sel = array_flip(array_map('intval', $selectedIds));
    $html = '<div class="checks">';
    foreach ($rows as $c) {
        $html .= '<label><input type="checkbox" name="' . e($name) . '[]" value="' . (int) $c['id'] . '"'
            . (isset($sel[(int) $c['id']]) ? ' checked' : '') . '> <span><b>' . e($c['code']) . '</b> ' . e($c['title']) . '</span></label>';
    }
    return $html . '</div>';
}
