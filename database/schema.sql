-- Schéma PostgreSQL d'AURELIA ACADEMY.
-- Idempotent : rejouable sans risque à chaque démarrage (voir database/init.php).

CREATE TABLE IF NOT EXISTS schools (
    id         SERIAL PRIMARY KEY,
    name       TEXT        NOT NULL,
    code       TEXT        UNIQUE,
    status     TEXT        NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'suspended')),
    tarif      INTEGER     NOT NULL DEFAULT 900,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- Un compte appartient à une école. L'e-mail est unique dans toute la plateforme,
-- car il sert d'identifiant à la connexion.
CREATE TABLE IF NOT EXISTS users (
    id               SERIAL PRIMARY KEY,
    school_id        INTEGER     NOT NULL REFERENCES schools (id) ON DELETE CASCADE,
    email            TEXT        NOT NULL UNIQUE,
    password_hash    TEXT        NOT NULL,
    role             TEXT        NOT NULL CHECK (role IN ('admin', 'accountant', 'teacher', 'parent', 'student')),
    linked_record_id INTEGER,
    full_name        TEXT,
    created_at       TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS users_school_idx ON users (school_id);

-- Élèves, classes, notes, paiements, emploi du temps... : tout le contenu d'une école
-- est un seul document JSONB, comme dans l'application d'origine.
-- Le champ version s'incrémente à chaque sauvegarde et détecte les écritures concurrentes.
CREATE TABLE IF NOT EXISTS school_data (
    school_id  INTEGER     PRIMARY KEY REFERENCES schools (id) ON DELETE CASCADE,
    data       JSONB       NOT NULL DEFAULT '{}'::jsonb,
    version    INTEGER     NOT NULL DEFAULT 1,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
