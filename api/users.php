<?php
/**
 * Comptes d'accès d'une école. Réservé au profil « admin ».
 *
 * GET    api/users.php                 -> { users: [...] }
 * POST   api/users.php {email, password, role, linked_record_id, full_name}
 * PATCH  api/users.php?id=N {password?, linked_record_id?, full_name?}
 * DELETE api/users.php?id=N
 */
require __DIR__ . '/bootstrap.php';

start_api_session();
$me = require_user();
require_role($me, ['admin']);
$method = $_SERVER['REQUEST_METHOD'];

$schoolId = (int) $me['school_id'];
$pdo = db();
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

/** Vérifie qu'une fiche (élève, parent, enseignant) existe bien dans cette école. */
function record_exists(int $schoolId, string $table, int $recordId): bool
{
    $st = db()->prepare('SELECT data FROM school_data WHERE school_id = ?');
    $st->execute([$schoolId]);
    $data = json_decode((string) $st->fetchColumn(), true) ?: [];
    foreach (($data[$table] ?? []) as $row) {
        if (is_array($row) && (int) ($row['id'] ?? 0) === $recordId && empty($row['deleted'])) {
            return true;
        }
    }
    return false;
}

/** Renvoie l'id de fiche à lier, ou null si le profil n'a pas de fiche (admin, comptable). */
function validate_link(int $schoolId, string $role, $raw): ?int
{
    if (!isset(LINKED_TABLES[$role])) {
        return null;
    }
    $recordId = (int) $raw;
    if ($recordId <= 0 || !record_exists($schoolId, LINKED_TABLES[$role], $recordId)) {
        json_error(400, 'La personne choisie est introuvable dans cette école.');
    }
    return $recordId;
}

function user_row(array $r): array
{
    return [
        'id' => (int) $r['id'],
        'school_id' => (int) $r['school_id'],
        'email' => $r['email'],
        'role' => $r['role'],
        'linked_record_id' => $r['linked_record_id'] === null ? null : (int) $r['linked_record_id'],
        'full_name' => $r['full_name'],
    ];
}

if ($method === 'GET') {
    $st = $pdo->prepare(
        'SELECT id, school_id, email, role, linked_record_id, full_name
         FROM users WHERE school_id = ? ORDER BY role, id'
    );
    $st->execute([$schoolId]);
    json_out(['users' => array_map('user_row', $st->fetchAll())]);
}

if ($method === 'POST') {
    $in = read_json();
    $email = strtolower(trim((string) ($in['email'] ?? '')));
    $password = (string) ($in['password'] ?? '');
    $role = (string) ($in['role'] ?? '');
    $fullName = trim((string) ($in['full_name'] ?? '')) ?: null;

    if (!in_array($role, ROLES, true)) {
        json_error(400, 'Profil inconnu.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_error(400, 'Adresse e-mail invalide.');
    }
    if (strlen($password) < 4) {
        json_error(400, 'Mot de passe : 4 caractères minimum.');
    }
    $linked = validate_link($schoolId, $role, $in['linked_record_id'] ?? null);

    try {
        $st = $pdo->prepare(
            'INSERT INTO users (school_id, email, password_hash, role, linked_record_id, full_name)
             VALUES (?, ?, ?, ?, ?, ?) RETURNING id'
        );
        $st->execute([$schoolId, $email, password_hash($password, PASSWORD_DEFAULT), $role, $linked, $fullName]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23505') {   // violation de contrainte UNIQUE
            json_error(409, 'Cet identifiant existe déjà.');
        }
        throw $e;
    }

    json_out([
        'user' => [
            'id' => (int) $st->fetchColumn(),
            'school_id' => $schoolId,
            'email' => $email,
            'role' => $role,
            'linked_record_id' => $linked,
        ],
    ], 201);
}

if ($method === 'PATCH') {
    if ($id <= 0) {
        json_error(400, 'Identifiant de compte manquant.');
    }
    $st = $pdo->prepare('SELECT id, role FROM users WHERE id = ? AND school_id = ?');
    $st->execute([$id, $schoolId]);
    $target = $st->fetch();
    if (!$target) {
        json_error(404, 'Compte introuvable.');
    }

    $in = read_json();
    $sets = [];
    $params = [];

    if (array_key_exists('password', $in)) {
        $password = (string) $in['password'];
        if (strlen($password) < 4) {
            json_error(400, 'Mot de passe : 4 caractères minimum.');
        }
        $sets[] = 'password_hash = ?';
        $params[] = password_hash($password, PASSWORD_DEFAULT);
    }
    if (array_key_exists('linked_record_id', $in)) {
        $sets[] = 'linked_record_id = ?';
        $params[] = validate_link($schoolId, $target['role'], $in['linked_record_id']);
    }
    if (array_key_exists('full_name', $in)) {
        $sets[] = 'full_name = ?';
        $params[] = trim((string) $in['full_name']) ?: null;
    }

    if ($sets) {
        $params[] = $id;
        $pdo->prepare('UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);
    }
    json_out(['ok' => true]);
}

if ($method === 'DELETE') {
    if ($id <= 0) {
        json_error(400, 'Identifiant de compte manquant.');
    }
    if ($id === (int) $me['id']) {
        json_error(400, 'Vous ne pouvez pas supprimer votre propre compte.');
    }
    $st = $pdo->prepare('DELETE FROM users WHERE id = ? AND school_id = ?');
    $st->execute([$id, $schoolId]);
    if ($st->rowCount() === 0) {
        json_error(404, 'Compte introuvable.');
    }
    json_out(['ok' => true]);
}

json_error(405, 'Méthode non autorisée.');
