<?php
declare(strict_types=1);

const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_LOCK_SECONDS = 60;

function current_user(bool $refresh = false): ?array
{
    static $user = null;

    if (empty($_SESSION['uid'])) {
        return null;
    }
    if ($user === null || $refresh) {
        $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$_SESSION['uid']]);
        $user = $stmt->fetch() ?: null;
        if ($user === null) {
            unset($_SESSION['uid']);
        }
    }
    return $user;
}

function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        $next = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
        if (!empty($_SERVER['QUERY_STRING'])) {
            $next .= '?' . $_SERVER['QUERY_STRING'];
        }
        redirect(url('login.php', ['next' => $next]));
    }
    return $user;
}

function is_admin(?array $user): bool
{
    return $user !== null && ($user['role'] ?? '') === 'admin';
}

function require_admin(): array
{
    $user = require_login();
    if (!is_admin($user)) {
        http_response_code(403);
        flash('error', 'That page is for study room staff only.');
        redirect('index.php');
    }
    return $user;
}

/** Returns the user on success, or an error string. */
function attempt_login(string $studentId, string $password): array|string
{
    $lock = $_SESSION['login_lock_until'] ?? 0;
    if ($lock > time()) {
        return 'Too many failed attempts. Try again in ' . ($lock - time()) . ' seconds.';
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE student_id = ?');
    $stmt->execute([$studentId]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        $_SESSION['login_failures'] = ($_SESSION['login_failures'] ?? 0) + 1;
        if ($_SESSION['login_failures'] >= LOGIN_MAX_ATTEMPTS) {
            $_SESSION['login_lock_until'] = time() + LOGIN_LOCK_SECONDS;
            $_SESSION['login_failures'] = 0;
        }
        return 'Student ID or password is incorrect.';
    }

    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }

    unset($_SESSION['login_failures'], $_SESSION['login_lock_until']);
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $user['id'];

    db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);

    return $user;
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
