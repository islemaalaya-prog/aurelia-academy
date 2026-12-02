<?php
/**
 * Fonctions communes à toutes les routes de l'API.
 * Les dossiers config/ et database/ sont bloqués côté web (voir Dockerfile).
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

const ROLES = ['admin', 'accountant', 'teacher', 'parent', 'student'];

/** Tableaux du document d'école, créés vides pour une école neuve (même liste que l'application) */
const SCHOOL_TABLES = [
    'students', 'preinsc', 'classes', 'absences', 'timetable', 'grades', 'homework', 'subjects',
    'rooms', 'teachers', 'parents', 'staff', 'payments', 'depots', 'messages', 'annonces',
    'journal', 'events',
];

/** Profils liés à une fiche (table de school_data) */
const LINKED_TABLES = [
    'teacher' => 'teachers',
    'parent' => 'parents',
    'student' => 'students',
];

set_exception_handler(function (Throwable $e): void {
    error_log('[aurelia] ' . $e->getMessage());
    if (PHP_SAPI === 'cli') {                      // scripts de database/ : message lisible
        fwrite(STDERR, 'Erreur : ' . $e->getMessage() . "\n");
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(['error' => 'Erreur serveur. Réessayez plus tard.']);
});

function json_out($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

function json_error(int $status, string $message): void
{
    json_out(['error' => $message], $status);
}

function read_json(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        json_error(400, 'Requête JSON invalide.');
    }
    return $data;
}

function start_api_session(): void
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    session_name('aurelia_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** Renvoie l'utilisateur connecté (rechargé depuis la base à chaque requête), ou null. */
function current_user(): ?array
{
    if (empty($_SESSION['uid'])) {
        return null;
    }
    $st = db()->prepare(
        'SELECT u.id, u.school_id, u.email, u.role, u.linked_record_id, u.full_name,
                s.name AS school_name, s.status
         FROM users u JOIN schools s ON s.id = u.school_id
         WHERE u.id = ?'
    );
    $st->execute([(int) $_SESSION['uid']]);
    $user = $st->fetch();
    if (!$user || $user['status'] !== 'active') {
        return null;
    }
    return $user;
}

function require_user(): array
{
    $user = current_user();
    if ($user === null) {
        json_error(401, 'Session expirée. Reconnectez-vous.');
    }
    return $user;
}

function require_role(array $user, array $roles): void
{
    if (!in_array($user['role'], $roles, true)) {
        json_error(403, 'Action réservée à l’administration.');
    }
}

/** Forme renvoyée au navigateur : jamais de hash de mot de passe. */
function public_user(array $u): array
{
    return [
        'id' => (int) $u['id'],
        'school_id' => (int) $u['school_id'],
        'email' => $u['email'],
        'role' => $u['role'],
        'linked_record_id' => $u['linked_record_id'] === null ? null : (int) $u['linked_record_id'],
        'school_name' => $u['school_name'],
    ];
}

/**
 * Force l'appartenance des lignes à l'école de la session.
 * Un navigateur ne peut donc jamais écrire dans les données d'une autre école,
 * et les comptes (table users) ne passent jamais par le document de l'école.
 */
function normalize_school_data(array $data, int $schoolId): array
{
    unset($data['users']);
    foreach ($data as $key => $value) {
        if (is_array($value) && array_is_list($value)) {
            foreach ($value as $i => $row) {
                if (is_array($row) && array_key_exists('school_id', $row)) {
                    $data[$key][$i]['school_id'] = $schoolId;
                }
            }
        }
    }
    if (isset($data['schools']) && is_array($data['schools'])) {
        foreach ($data['schools'] as $i => $school) {
            if (is_array($school)) {
                $data['schools'][$i]['id'] = $schoolId;
            }
        }
    }
    return $data;
}

/** Crée une école, son document de données et renvoie son id. */
function create_school(PDO $pdo, string $name, string $code, int $tarif, array $data): int
{
    $st = $pdo->prepare('INSERT INTO schools (name, code, tarif) VALUES (?, ?, ?) RETURNING id');
    $st->execute([$name, $code, $tarif]);
    $schoolId = (int) $st->fetchColumn();

    foreach (SCHOOL_TABLES as $table) {
        $data[$table] ??= [];
    }
    $data['schools'] = [[
        'id' => $schoolId,
        'name' => $name,
        'status' => 'active',
        'tarif' => $tarif,
        'code' => $code,
    ]];
    $data = normalize_school_data($data, $schoolId);

    $ins = $pdo->prepare('INSERT INTO school_data (school_id, data) VALUES (?, ?)');
    $ins->execute([$schoolId, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);

    return $schoolId;
}

/** Indicateurs des migrations de démo du fichier : posés sur les nouvelles écoles pour qu'elles ne soient jamais réécrites. */
const NEW_SCHOOL_FLAGS = [
    'parentFamilyNamesV6' => true,
    'demoNamesV3' => true,
    'demoNamesV4' => true,
    'dashboardClasses30' => true,
];

/** Crée une école vide et son administrateur, en une seule transaction. Renvoie [id, code]. */
function create_school_with_admin(PDO $pdo, string $name, string $email, string $password): array
{
    $pdo->beginTransaction();
    try {
        $code = 'ECOLE-' . strtoupper(bin2hex(random_bytes(3)));
        $schoolId = create_school($pdo, $name, $code, 900, ['seq' => 1] + NEW_SCHOOL_FLAGS);
        $st = $pdo->prepare('INSERT INTO users (school_id, email, password_hash, role) VALUES (?, ?, ?, ?)');
        $st->execute([$schoolId, $email, password_hash($password, PASSWORD_DEFAULT), 'admin']);
        $pdo->commit();
        return [$schoolId, $code];
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
