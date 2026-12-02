<?php
/**
 * Exécuté à chaque démarrage du conteneur (docker/entrypoint.sh).
 * Sans effet si la base est déjà prête.
 *
 * Variables utiles :
 *   SEED_DEMO=0        ne crée pas l'école de démonstration
 *   DEMO_PASSWORD=...  mot de passe des comptes de démo (défaut : 1234, comme dans le fichier)
 */
declare(strict_types=1);

require __DIR__ . '/../api/bootstrap.php';

$pdo = db();
$pdo->exec(file_get_contents(__DIR__ . '/schema.sql'));
echo "[init] schéma prêt\n";

$seedDemo = filter_var(getenv('SEED_DEMO') ?: '1', FILTER_VALIDATE_BOOLEAN);
if ($seedDemo) {
    $exists = $pdo->query("SELECT 1 FROM schools WHERE code = 'ECOLE-001'")->fetchColumn();
    if (!$exists) {
        $demo = json_decode(file_get_contents(__DIR__ . '/demo_data.json'), true, 512, JSON_THROW_ON_ERROR);
        $password = getenv('DEMO_PASSWORD') ?: '1234';

        $pdo->beginTransaction();
        try {
            $schoolId = create_school($pdo, 'AURELIA ACADEMY', 'ECOLE-001', 900, $demo['data'] + NEW_SCHOOL_FLAGS);
            $st = $pdo->prepare(
                'INSERT INTO users (school_id, email, password_hash, role, linked_record_id)
                 VALUES (?, ?, ?, ?, ?)'
            );
            foreach ($demo['users'] as $u) {
                $st->execute([
                    $schoolId,
                    $u['email'],
                    password_hash($password, PASSWORD_DEFAULT),
                    $u['role'],
                    $u['linked_record_id'],
                ]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        echo "[init] école de démonstration créée (5 comptes)\n";
    }
}

// Création d'une vraie école au démarrage, pilotée par l'environnement (utile sans Shell Render).
// Idempotent : rien ne se passe si l'e-mail de l'administrateur existe déjà.
$schoolName = trim((string) getenv('BOOTSTRAP_SCHOOL_NAME'));
$adminEmail = strtolower(trim((string) getenv('BOOTSTRAP_ADMIN_EMAIL')));
$adminPassword = (string) getenv('BOOTSTRAP_ADMIN_PASSWORD');
if ($schoolName !== '' || $adminEmail !== '' || $adminPassword !== '') {
    $st = $pdo->prepare('SELECT 1 FROM users WHERE email = ?');
    $st->execute([$adminEmail]);
    if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL) || strlen($adminPassword) < 8 || $schoolName === '') {
        echo "[init] BOOTSTRAP_* ignoré : il faut BOOTSTRAP_SCHOOL_NAME, BOOTSTRAP_ADMIN_EMAIL valide et BOOTSTRAP_ADMIN_PASSWORD (8 car. min.)\n";
    } elseif (!$st->fetchColumn()) {
        [, $code] = create_school_with_admin($pdo, $schoolName, $adminEmail, $adminPassword);
        echo "[init] école « $schoolName » créée (code $code, administrateur $adminEmail)\n";
    }
}
