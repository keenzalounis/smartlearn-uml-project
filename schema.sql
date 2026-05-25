-- ============================================================
--  SmartLearn LMS — Schéma complet v3.0
--  Groupe F — Génie Logiciel
--  Toutes les tables : utilisateurs, cours, modules, examens,
--  questions, résultats, inscriptions, progression, ressources
-- ============================================================

CREATE DATABASE IF NOT EXISTS smartlearn CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE smartlearn;

SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------------------------------------
-- utilisateurs (étudiants + enseignants)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS utilisateurs (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nom          VARCHAR(100) NOT NULL,
    email        VARCHAR(150) NOT NULL UNIQUE,
    mot_de_passe VARCHAR(255) NOT NULL,
    role         ENUM('etudiant','enseignant') NOT NULL DEFAULT 'etudiant',
    niveau       ENUM('debutant','intermediaire','avance') DEFAULT 'debutant',
    test_passe   TINYINT(1) DEFAULT 0,
    avatar_url   VARCHAR(300) DEFAULT NULL,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- cours
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS cours (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titre         VARCHAR(200) NOT NULL,
    description   TEXT,
    niveau        ENUM('debutant','intermediaire','avance') NOT NULL,
    enseignant_id INT UNSIGNED NOT NULL,
    icon          VARCHAR(10) DEFAULT '📚',
    est_publie    TINYINT(1) NOT NULL DEFAULT 0,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_cours_ens FOREIGN KEY (enseignant_id)
        REFERENCES utilisateurs(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- modules (contenu pédagogique d'un cours)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS modules (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cours_id     INT UNSIGNED NOT NULL,
    titre        VARCHAR(200) NOT NULL,
    type_contenu ENUM('texte','video','exercice','pdf') NOT NULL DEFAULT 'texte',
    contenu      LONGTEXT,
    ordre        SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    duree_min    SMALLINT UNSIGNED DEFAULT NULL,
    est_publie   TINYINT(1) NOT NULL DEFAULT 1,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_module_cours FOREIGN KEY (cours_id)
        REFERENCES cours(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- ressources (PDFs attachés à un module)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ressources (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    module_id  INT UNSIGNED NOT NULL,
    nom        VARCHAR(200) NOT NULL,
    url        VARCHAR(500) NOT NULL,
    type       ENUM('pdf','image','lien','autre') NOT NULL DEFAULT 'pdf',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_res_module FOREIGN KEY (module_id)
        REFERENCES modules(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- inscriptions (étudiant s'inscrit à un cours)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS inscriptions (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    etudiant_id INT UNSIGNED NOT NULL,
    cours_id    INT UNSIGNED NOT NULL,
    inscrit_le  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_insc_etudiant FOREIGN KEY (etudiant_id)
        REFERENCES utilisateurs(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_insc_cours FOREIGN KEY (cours_id)
        REFERENCES cours(id) ON DELETE CASCADE ON UPDATE CASCADE,
    UNIQUE KEY uq_inscription (etudiant_id, cours_id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- modules_vus (suivi de lecture module par module)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS modules_vus (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    etudiant_id INT UNSIGNED NOT NULL,
    module_id   INT UNSIGNED NOT NULL,
    vu_le       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_mv_etudiant FOREIGN KEY (etudiant_id)
        REFERENCES utilisateurs(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_mv_module FOREIGN KEY (module_id)
        REFERENCES modules(id) ON DELETE CASCADE ON UPDATE CASCADE,
    UNIQUE KEY uq_module_vu (etudiant_id, module_id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- progression (% par cours par étudiant)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS progression (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    etudiant_id     INT UNSIGNED NOT NULL,
    cours_id        INT UNSIGNED NOT NULL,
    pourcentage     DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    dernier_module  INT UNSIGNED DEFAULT NULL,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_prog_etudiant FOREIGN KEY (etudiant_id)
        REFERENCES utilisateurs(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_prog_cours FOREIGN KEY (cours_id)
        REFERENCES cours(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_prog_module FOREIGN KEY (dernier_module)
        REFERENCES modules(id) ON DELETE SET NULL ON UPDATE CASCADE,
    UNIQUE KEY uq_progression (etudiant_id, cours_id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- examens (examen final d'un cours — 1 seul par cours)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS examens (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cours_id   INT UNSIGNED NOT NULL UNIQUE,
    titre      VARCHAR(200) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_exam_cours FOREIGN KEY (cours_id)
        REFERENCES cours(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- questions (QCM d'un examen)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS questions (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    examen_id     INT UNSIGNED NOT NULL,
    enonce        TEXT NOT NULL,
    choix         TEXT NOT NULL,   -- JSON array des choix
    bonne_reponse TINYINT UNSIGNED NOT NULL,
    ordre         SMALLINT UNSIGNED DEFAULT 1,
    CONSTRAINT fk_q_examen FOREIGN KEY (examen_id)
        REFERENCES examens(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- resultats_examens (score d'un étudiant à un examen)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS resultats_examens (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    etudiant_id   INT UNSIGNED NOT NULL,
    examen_id     INT UNSIGNED NOT NULL,
    cours_id      INT UNSIGNED NOT NULL,
    score         DECIMAL(5,2) NOT NULL,
    date_passage  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_res_etudiant FOREIGN KEY (etudiant_id)
        REFERENCES utilisateurs(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_res_examen FOREIGN KEY (examen_id)
        REFERENCES examens(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- recommandations_ia
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS recommandations_ia (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    etudiant_id      INT UNSIGNED NOT NULL,
    cours_id         INT UNSIGNED NOT NULL,
    score_pertinence DECIMAL(5,2) DEFAULT NULL,
    raison           VARCHAR(500) DEFAULT NULL,
    cree_le          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_reco_etudiant FOREIGN KEY (etudiant_id)
        REFERENCES utilisateurs(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_reco_cours FOREIGN KEY (cours_id)
        REFERENCES cours(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- DONNÉES DE DÉMO
-- Compte enseignant : prof@smartlearn.fr / prof1234
-- Le hash sera mis à jour par setup.php
-- ============================================================

INSERT IGNORE INTO utilisateurs (nom, email, mot_de_passe, role) VALUES
('Professeur Demo', 'prof@smartlearn.fr', '$2y$10$placeholder', 'enseignant');

-- Cours de démonstration
INSERT IGNORE INTO cours (id, titre, description, niveau, enseignant_id, icon, est_publie) VALUES
(1, 'Algorithmique et Programmation',
 'Initiation aux algorithmes fondamentaux, structures de données et logique de programmation.',
 'debutant', 1, '🧮', 1),

(2, 'Introduction aux Bases de Données',
 'Modèle relationnel, SQL, conception de schémas et normalisation.',
 'intermediaire', 1, '🗄️', 1),

(3, 'Développement Web HTML/CSS/JS',
 'Créez des pages web modernes et interactives de A à Z.',
 'intermediaire', 1, '🌐', 1),

(4, 'Data Science avec Python',
 'Analyse de données, visualisation et introduction au machine learning.',
 'avance', 1, '📊', 1);

-- Modules cours 1
INSERT IGNORE INTO modules (cours_id, titre, type_contenu, contenu, ordre, duree_min) VALUES
(1, 'Introduction aux algorithmes', 'texte',
 'Un algorithme est une suite finie d''instructions permettant de résoudre un problème.\n\nCaractéristiques :\n- Finitude : se termine en un nombre fini d''étapes\n- Déterminisme : même entrée → même résultat\n- Efficacité : optimal en temps et mémoire',
 1, 20),
(1, 'Variables et types de données', 'texte',
 'Les variables sont des espaces mémoire nommés.\n\nTypes primitifs :\n• int : entier\n• float : réel\n• bool : booléen\n• string : chaîne de caractères',
 2, 15),
(1, 'Structures conditionnelles', 'texte',
 'Les conditions permettent d''exécuter des instructions selon une condition.\n\nSI (condition) ALORS\n  instructions\nSINON\n  autres instructions\nFIN SI',
 3, 20),
(1, 'Les boucles', 'texte',
 'Les boucles répètent un bloc d''instructions.\n\n1. TANT QUE\n2. POUR\n3. RÉPÉTER...JUSQU''À',
 4, 20),
(1, 'Exercices pratiques', 'exercice',
 'Exercice 1 : Calculer la somme des N premiers entiers.\nExercice 2 : Déterminer si un nombre est premier.\nExercice 3 : Trier un tableau de 5 entiers.',
 5, 45);

-- Modules cours 2
INSERT IGNORE INTO modules (cours_id, titre, type_contenu, contenu, ordre, duree_min) VALUES
(2, 'Modèle entité-association', 'texte',
 'Le modèle EA représente conceptuellement une base de données.\n\nConceptes : Entité, Attribut, Association, Cardinalité.',
 1, 30),
(2, 'Introduction au SQL', 'texte',
 'SQL est le langage standard des BDD relationnelles.\n\nSELECT, INSERT, UPDATE, DELETE, CREATE TABLE.',
 2, 25),
(2, 'Jointures SQL', 'texte',
 'Les jointures combinent les données de plusieurs tables.\n\nINNER JOIN, LEFT JOIN, RIGHT JOIN.',
 3, 35),
(2, 'Normalisation', 'texte',
 'La normalisation élimine la redondance.\n\n1NF, 2NF, 3NF, BCNF.',
 4, 30);