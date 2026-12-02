<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';

if(is_admin()) {
    header('Location: admin/');
    exit;
}

$emailCookie = 'lpam_remembered_email';
$savedEmail = $_COOKIE[$emailCookie] ?? '';
$email = is_string($savedEmail) && filter_var($savedEmail, FILTER_VALIDATE_EMAIL) ? $savedEmail : '';
$rememberMe = $email !== '';
$error='';
if($_SERVER['REQUEST_METHOD']==='POST') {
    require_csrf();
    $submittedEmail = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $email = is_string($submittedEmail) ? strtolower(trim($submittedEmail)) : '';
    $rememberMe = ($_POST['remember_me'] ?? '') === '1';
    $stmt=db()->prepare('SELECT * FROM admins WHERE email=? AND active=1');
    $stmt->execute([$email]);
    $admin=$stmt->fetch();
    if($admin && is_string($password) && password_verify($password, $admin['password_hash'])) {
        if ($rememberMe || isset($_COOKIE[$emailCookie])) {
            setcookie($emailCookie, $rememberMe ? $admin['email'] : '', [
                'expires' => $rememberMe ? time() + 30 * 86400 : time() - 3600,
                'path' => app_url('login.php'),
                'secure' => !empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        session_regenerate_id(true);
        $_SESSION['admin']=$admin;
        header('Location: '.((int)($admin['must_change_password'] ?? 0) === 1 ? 'admin/change_password.php' : 'admin/'));
        exit;
    }
    $error='Incorrect email or password.';
}
page_head('Admin Sign In');
?><section class="auth-wrap">
<div class="auth-intro">
<span class="eyebrow">Secure staff access</span>
<h1>Manage verified meet results.</h1>
<p>Authorized administrators can publish official medal standings, event results, schedules, and sports information.</p>
<ul><li>Publish verified competition results</li><li>Manage sports and event schedules</li><li>Review athlete and delegation entries</li></ul>
</div>
<form class="form-card auth-card" method="post"><?= csrf_field() ?>
<span class="form-kicker">Administrator access</span>
<h1>Admin sign in</h1>
<p>Use your authorized account to enter the results desk.</p>
<?php if($error): ?><div class="notice error">
<?= $error ?></div>
<?php endif;
?><div class="field">
<label for="login-email">Email address</label>
<input required id="login-email" type="email" name="email" autocomplete="username" value="<?= htmlspecialchars($email) ?>">
</div>
<div class="field">
<label for="login-password">Password</label>
<input required id="login-password" type="password" name="password" autocomplete="current-password">
</div>
<div class="login-remember">
    <label><input type="checkbox" name="remember_me" value="1" aria-describedby="login-remember-help" <?= $rememberMe ? 'checked' : '' ?>> Remember me on this device</label>
    <small id="login-remember-help">Remembers your email. Your browser can fill in a saved password.</small>
</div>
<button class="btn" type="submit">Sign in to console</button>
</form>
</section>
<?php page_foot();
?>
