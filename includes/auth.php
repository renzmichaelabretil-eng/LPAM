<?php
session_start();
function current_admin(): ?array  {
    return $_SESSION['admin'] ?? null;
}
function is_admin(): bool  {
    return current_admin() !== null;
}
function require_admin(bool $allowPasswordChange = false): void  {
    if (!is_admin())  {
        header('Location: ../login.php');
        exit;
    }
    if (!$allowPasswordChange && (int)(current_admin()['must_change_password'] ?? 0) === 1) {
        header('Location: change_password.php');
        exit;
    }
    touch_admin_presence();
}
// An administrator counts as online if they were active within this many minutes.
const ADMIN_ONLINE_MINUTES = 5;
// Record that the signed-in administrator is active, at most once a minute per session.
function touch_admin_presence(bool $force = false): void {
    $adminId = (int)(current_admin()['id'] ?? 0);
    if (!$adminId) return;
    $now = time();
    if (!$force && $now - (int)($_SESSION['presence_at'] ?? 0) < 60) return;
    $_SESSION['presence_at'] = $now;
    try {
        require_once __DIR__ . '/db.php';
        db()->prepare('UPDATE admins SET last_seen_at=NOW() WHERE id=?')->execute([$adminId]);
    } catch (Throwable $error) {
        // Presence is informational only; never block an admin page because of it.
    }
}
// Mark the signed-in administrator offline straight away (used on sign out).
function clear_admin_presence(): void {
    $adminId = (int)(current_admin()['id'] ?? 0);
    if (!$adminId) return;
    try {
        require_once __DIR__ . '/db.php';
        db()->prepare('UPDATE admins SET last_seen_at=NULL WHERE id=?')->execute([$adminId]);
    } catch (Throwable $error) {
    }
}
function is_super_admin(): bool {
    return (current_admin()['role'] ?? null) === 'super_admin';
}
function has_role(string ...$roles): bool {
    return in_array(current_admin()['role'] ?? '', $roles, true);
}
function is_sports_admin(): bool {
    return has_role('super_admin', 'sport_admin');
}
function is_area_coordinator(): bool {
    return has_role('area_coordinator');
}
function is_technical_official(): bool {
    return has_role('technical_official');
}
function can_access_results_desk(): bool {
    return has_role('super_admin', 'sport_admin', 'area_coordinator', 'technical_official');
}
// Consolidation officers only read final medal results; Meet Administrators can open the same report.
function is_consolidation(): bool {
    return has_role('consolidation');
}
function can_view_consolidation(): bool {
    return has_role('super_admin', 'consolidation');
}
const ADMIN_ROLE_LABELS = [
    'super_admin' => 'Meet Administrator',
    'sport_admin' => 'Sport Administrator',
    'area_coordinator' => 'Area Coordinator',
    'technical_official' => 'Technical Official',
    'consolidation' => 'Consolidation Officer',
];
function role_label(string $role): string {
    return ADMIN_ROLE_LABELS[$role] ?? ucwords(str_replace('_', ' ', $role));
}
function assigned_sport_ids(PDO $pdo, array $admin): array {
    $stmt = $pdo->prepare('SELECT sport_id FROM admin_sports WHERE admin_id=?');
    $stmt->execute([$admin['id']]);
    $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    return $ids ?: array_filter([(int)($admin['sport_id'] ?? 0)]);
}
function result_sport_scope(PDO $pdo, array $admin): ?array {
    if (in_array($admin['role'], ['super_admin', 'area_coordinator'], true)) {
        return null;
    }
    return assigned_sport_ids($pdo, $admin);
}
function require_role(string ...$roles): void {
    require_admin();
    if (!has_role(...$roles)) {
        http_response_code(403);
        exit('You do not have access to this part of the meet portal.');
    }
}
function require_super_admin(): void {
    require_admin();
    if (!is_super_admin()) {
        http_response_code(403);
        exit('Meet Administrator access is required.');
    }
}
function flash(string $key, ?string $value = null): ?string  {
    if ($value !== null)  {
        $_SESSION['flash'][$key] = $value;
        return null;
    }
    $message = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $message;
}
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}
function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}
function require_csrf(): void {
    $token=$_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        exit('Your form session expired. Please return to the page and try again.');
    }
}
