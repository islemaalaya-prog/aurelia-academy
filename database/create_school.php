<?php
/**
 * Crée une école vide et son compte administrateur.
 *
 * Usage :
 *   php database/create_school.php "Nom de l'école" admin@ecole.tn "mot de passe (8 car. min.)"
 *
 * Sur Render (plan payant, onglet Shell) ou en local via docker exec.
 */
declare(strict_types=1);

require __DIR__ . '/../api/bootstrap.php';

if ($argc !== 4) {
    fwrite(STDERR, "Usage : php database/create_school.php \"Nom de l'école\" admin@ecole.tn \"mot de passe\"\n");
    exit(1);
}

[, $name, $email, $password] = $argv;
$name = trim($name);
$email = strtolower(trim($email));

if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
    fwrite(STDERR, "Nom requis, e-mail valide et mot de passe d'au moins 8 caractères.\n");
    exit(1);
}

try {
    [, $code] = create_school_with_admin(db(), $name, $email, $password);
} catch (Throwable $e) {
    $reason = ($e instanceof PDOException && $e->getCode() === '23505')
        ? 'cet e-mail est déjà utilisé'
        : $e->getMessage();
    fwrite(STDERR, "Échec : $reason\n");
    exit(1);
}

echo "École « $name » créée (code $code). Administrateur : $email\n";
