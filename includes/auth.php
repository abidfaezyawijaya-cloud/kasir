<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Escape HTML output untuk mencegah XSS.
 */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Format angka menjadi Rupiah (contoh: Rp 45.000).
 */
function format_rupiah(float|int|string $amount): string
{
    $num = (float) $amount;
    return 'Rp ' . number_format($num, 0, ',', '.');
}

/**
 * Parse input angka harga (mendukung format 15000, 15.000, atau 15.000,50).
 */
function parse_rupiah_input(string $raw): float
{
    $clean = trim(str_ireplace('rp', '', $raw));
    $clean = str_replace(' ', '', $clean);
    if ($clean === '') {
        return -1;
    }

    // Jika mengandung titik ribuan ala Indonesia (mis. 15.000 atau 1.250.000) tanpa koma
    if (preg_match('/^\d{1,3}(\.\d{3})+$/', $clean)) {
        $clean = str_replace('.', '', $clean);
    } elseif (str_contains($clean, ',')) {
        $clean = str_replace('.', '', $clean);
        $clean = str_replace(',', '.', $clean);
    }

    return is_numeric($clean) ? (float) $clean : -1;
}

/**
 * Format datetime SQL menjadi tampilan tanggal Indonesia.
 */
function format_tanggal(string $datetime): string
{
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }
    return date('d M Y, H:i', $ts);
}

/**
 * Cek apakah admin sudah login.
 */
function is_logged_in(): bool
{
    return !empty($_SESSION['user']['id']);
}

/**
 * Memastikan halaman hanya bisa diakses setelah login.
 */
function require_login(bool $isApi = false): void
{
    if (is_logged_in()) {
        return;
    }

    if ($isApi) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Sesi login telah berakhir. Silakan login ulang.']);
        exit;
    }

    header('Location: login.php');
    exit;
}

/**
 * Data user yang sedang login.
 */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/**
 * Ambil atau buat token CSRF di session.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validasi token CSRF dari form atau header X-CSRF-Token.
 */
function verify_csrf(?string $token): bool
{
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if ($sessionToken === '' || $token === null || $token === '') {
        return false;
    }
    return hash_equals($sessionToken, $token);
}

/**
 * Simpan pesan flash untuk ditampilkan setelah redirect.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Ambil dan hapus pesan flash.
 */
function get_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}
