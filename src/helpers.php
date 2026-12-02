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
