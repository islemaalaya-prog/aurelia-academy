<?php
/**
 * GET api/data.php            -> { data: {...}, version: n }
 * PUT api/data.php {data, version} -> { ok: true, version: n+1 }
 *
 * Le document d'une école est lu et écrit en entier. Pour éviter qu'un onglet
 * périmé écrase des modifications faites ailleurs, la mise à jour n'est acceptée
 * que si la version envoyée est celle qui est en base (sinon 409).
 */
require __DIR__ . '/bootstrap.php';

start_api_session();
$user = require_user();
$schoolId = (int) $user['school_id'];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $st = $pdo->prepare('SELECT data, version FROM school_data WHERE school_id = ?');
    $st->execute([$schoolId]);
    $row = $st->fetch();
    if (!$row) {
        json_error(404, 'Données de l’école introuvables.');
    }

    $data = json_decode($row['data'], true, 512, JSON_THROW_ON_ERROR);
    unset($data['users']);

    json_out(['data' => $data, 'version' => (int) $row['version']]);
}

if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    $body = read_json();
    $data = $body['data'] ?? null;
    // Le fichier d'origine n'envoie pas de version : sans version, la sauvegarde est directe.
    $version = isset($body['version']) ? (int) $body['version'] : null;

    if (!is_array($data) || $data === []) {
        json_error(400, 'Données invalides.');
    }

    $data = normalize_school_data($data, $schoolId);
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if (strlen($json) > 50 * 1024 * 1024) {
        json_error(413, 'Données trop volumineuses (fichiers déposés trop nombreux).');
    }

    if ($version === null) {
        $st = $pdo->prepare(
            'UPDATE school_data SET data = ?, version = version + 1, updated_at = now()
             WHERE school_id = ? RETURNING version'
        );
        $st->execute([$json, $schoolId]);
    } else {
        $st = $pdo->prepare(
            'UPDATE school_data
             SET data = ?, version = version + 1, updated_at = now()
             WHERE school_id = ? AND version = ?
             RETURNING version'
        );
        $st->execute([$json, $schoolId, $version]);
    }
    $newVersion = $st->fetchColumn();

    if ($newVersion === false) {
        json_error(409, 'Les données ont été modifiées par un autre utilisateur. Rechargez la page avant de continuer.');
    }

    json_out(['ok' => true, 'version' => (int) $newVersion]);
}

json_error(405, 'Méthode non autorisée.');
