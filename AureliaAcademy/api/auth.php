<?php
/**
 * POST api/auth.php?action=login   {email, password}
 * GET  api/auth.php?action=me
 * POST api/auth.php?action=logout
 */
require __DIR__ . '/bootstrap.php';

start_api_session();

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

if ($action === 'login' && $method === 'POST') {
    $in = read_json();
    $email = strtolower(trim((string) ($in['email'] ?? '')));
    $password = (string) ($in['password'] ?? '');

    if ($email === '' || $password === '') {
        json_error(400, 'E-mail et mot de passe requis.');
    }

    $st = db()->prepare(
        'SELECT u.id, u.school_id, u.email, u.role, u.linked_record_id, u.password_hash,
                s.name AS school_name, s.status
         FROM users u JOIN schools s ON s.id = u.school_id
         WHERE u.email = ?'
    );
    $st->execute([$email]);
    $user = $st->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        json_error(401, 'E-mail ou mot de passe incorrect.');
    }
    if ($user['status'] !== 'active') {
        json_error(403, 'Cette école n’est pas active. Contactez AURELIA ACADEMY.');
    }

    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $user['id'];

    json_out(['user' => public_user($user)]);
}

if ($action === 'me' && $method === 'GET') {
    $user = current_user();
    if ($user === null) {
        json_error(401, 'Non connecté.');
    }
    json_out(['user' => public_user($user)]);
}

if ($action === 'logout' && $method === 'POST') {
    $_SESSION = [];
    session_destroy();
    setcookie(session_name(), '', time() - 3600, '/');
    json_out(['ok' => true]);
}

json_error(404, 'Action inconnue.');
