<?php
/**
 * SmartLearn LMS — API REST v5.0
 * Groupe F — Génie Logiciel
 * Compatible MySQL strict mode (ONLY_FULL_GROUP_BY)
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

// ============================================================
// CONFIG — modifiez DB_USER et DB_PASS selon votre config
// ============================================================
define('DB_HOST', getenv('SMARTLEARN_DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('SMARTLEARN_DB_NAME') ?: 'smartlearn');
define('DB_USER', getenv('SMARTLEARN_DB_USER') ?: 'root');
define('DB_PASS', getenv('SMARTLEARN_DB_PASS') ?: '');
define('JWT_SECRET', getenv('SMARTLEARN_JWT_SECRET') ?: 'change-me-in-local-env');
const JWT_TTL    = 86400 * 7;
const UPLOAD_DIR = __DIR__ . '/uploads/pdfs/';
const UPLOAD_URL = '/smartlearn/uploads/pdfs/';
const MAX_PDF    = 20 * 1024 * 1024;

// ============================================================
// DATABASE
// ============================================================
function db() {
    static $pdo;
    if (!$pdo) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER, DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
             PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
        // Désactiver ONLY_FULL_GROUP_BY pour cette session
        $pdo->exec("SET sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    }
    return $pdo;
}

// ============================================================
// JWT
// ============================================================
function jwtSign($payload) {
    $h = b64u(json_encode(['alg'=>'HS256','typ'=>'JWT']));
    $p = b64u(json_encode($payload + ['exp' => time() + JWT_TTL]));
    return "$h.$p." . b64u(hash_hmac('sha256', "$h.$p", JWT_SECRET, true));
}

function jwtVerify($token) {
    $parts = explode('.', $token);
    if (count($parts) !== 3) return null;
    [$h, $p, $s] = $parts;
    if (!hash_equals(b64u(hash_hmac('sha256', "$h.$p", JWT_SECRET, true)), $s)) return null;
    $data = json_decode(b64d($p), true);
    return ($data && ($data['exp'] ?? 0) > time()) ? $data : null;
}

function b64u($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64d($s) { return base64_decode(strtr($s, '-_', '+/')); }

// ============================================================
// AUTH MIDDLEWARE
// ============================================================
function auth($roles = []) {
    $headers = getallheaders();
    $h = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    if (!preg_match('/^Bearer (.+)$/', $h, $m)) err(401, 'Authentification requise');
    $payload = jwtVerify($m[1]);
    if (!$payload) err(401, 'Token invalide ou expiré');
    if ($roles && !in_array($payload['role'], $roles, true)) err(403, 'Accès refusé');
    return $payload;
}

// ============================================================
// HELPERS
// ============================================================
function ok($data, $code = 200) {
    http_response_code($code);
    echo json_encode(['success' => true, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function err($code, $msg) {
    http_response_code($code);
    echo json_encode(['success' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

function body() {
    $ct = $_SERVER['CONTENT_TYPE'] ?? '';
    if (str_contains($ct, 'application/json')) {
        return json_decode(file_get_contents('php://input'), true) ?? [];
    }
    return $_POST;
}

function need($data, $fields) {
    foreach ($fields as $f) {
        if (!isset($data[$f]) || $data[$f] === '') err(422, "Champ requis : $f");
    }
}

// ============================================================
// ROUTING
// ============================================================
$method = $_SERVER['REQUEST_METHOD'];
$path   = isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING']
    ? $_SERVER['QUERY_STRING']
    : parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path   = ltrim(preg_replace('#^/smartlearn/api#', '', $path), '/');
$path   = ltrim(preg_replace('#^api\.php/?#', '', $path), '/');
$segs   = array_values(array_filter(explode('/', rtrim($path, '/'))));
if (empty($segs)) $segs = [''];

try {
    dispatch($method, $segs);
} catch (PDOException $e) {
    err(500, 'Erreur BDD : ' . $e->getMessage());
} catch (Throwable $e) {
    err(500, $e->getMessage());
}

function dispatch($m, $s) {

    // AUTH
    if ($s[0] === 'auth') {
        if (($s[1] ?? '') === 'inscription'  && $m === 'POST') { inscription(); return; }
        if (($s[1] ?? '') === 'connexion'    && $m === 'POST') { connexion(); return; }
        if (($s[1] ?? '') === 'me'           && $m === 'GET')  { getMe(); return; }
        err(404, 'Route auth inconnue');
    }

    // COURS
    if ($s[0] === 'cours') {
        if (!isset($s[1])) {
            if ($m === 'GET')  { listeCours(); return; }
            if ($m === 'POST') { creerCours(); return; }
        }
        if (isset($s[1]) && is_numeric($s[1])) {
            $cid = (int)$s[1];
            if (!isset($s[2])) {
                if ($m === 'GET')    { detailCours($cid); return; }
                if ($m === 'PUT')    { modifierCours($cid); return; }
                if ($m === 'DELETE') { supprimerCours($cid); return; }
            }
            if (($s[2] ?? '') === 'modules') {
                if ($m === 'GET')  { listeModules($cid); return; }
                if ($m === 'POST') { creerModule($cid); return; }
            }
            if (($s[2] ?? '') === 'publier'   && $m === 'PATCH') { publierCours($cid); return; }
            if (($s[2] ?? '') === 'etudiants' && $m === 'GET')   { etudiantsCours($cid); return; }
            if (($s[2] ?? '') === 'examen') {
                if ($m === 'GET')  { getExamenCours($cid); return; }
                if ($m === 'POST') { creerExamen($cid); return; }
            }
        }
    }

    // MODULES
    if ($s[0] === 'modules' && isset($s[1]) && is_numeric($s[1])) {
        $mid = (int)$s[1];
        if (!isset($s[2])) {
            if ($m === 'GET')    { getModule($mid); return; }
            if ($m === 'PUT')    { modifierModule($mid); return; }
            if ($m === 'DELETE') { supprimerModule($mid); return; }
        }
        if (($s[2] ?? '') === 'marquer-vu' && $m === 'POST') { marquerVu($mid); return; }
    }

    // INSCRIPTIONS
    if ($s[0] === 'inscriptions') {
        if (!isset($s[1])) {
            if ($m === 'GET')  { mesInscriptions(); return; }
            if ($m === 'POST') { sInscrire(); return; }
        }
        if (isset($s[1]) && is_numeric($s[1]) && $m === 'DELETE') { seDesinscrire((int)$s[1]); return; }
    }

    // PROGRESSION
    if ($s[0] === 'progression') {
        if (!isset($s[1]) && $m === 'GET') { maProgression(); return; }
        if (isset($s[1]) && is_numeric($s[1]) && $m === 'GET') { progressionCours((int)$s[1]); return; }
    }

    // EXAMENS
    if ($s[0] === 'examens' && isset($s[1]) && is_numeric($s[1])) {
        $eid = (int)$s[1];
        if (!isset($s[2])) {
            if ($m === 'GET')    { getExamen($eid); return; }
            if ($m === 'PUT')    { modifierExamen($eid); return; }
            if ($m === 'DELETE') { supprimerExamen($eid); return; }
        }
        if (($s[2] ?? '') === 'soumettre' && $m === 'POST') { soumettreExamen($eid); return; }
        if (($s[2] ?? '') === 'resultats' && $m === 'GET')  { resultatsExamen($eid); return; }
    }

    // RESSOURCES (PDF)
    if ($s[0] === 'ressources') {
        if (!isset($s[1]) && $m === 'POST') { uploadRessource(); return; }
        if (isset($s[1]) && is_numeric($s[1]) && $m === 'DELETE') { supprimerRessource((int)$s[1]); return; }
    }

    // ENSEIGNANT
    if ($s[0] === 'enseignant') {
        if (($s[1] ?? '') === 'tableau-de-bord' && $m === 'GET') { tableauEnseignant(); return; }
        if (($s[1] ?? '') === 'etudiants'       && $m === 'GET') { tousEtudiants(); return; }
    }

    // IA
    if ($s[0] === 'recommandations' && $m === 'GET') { recommandations(); return; }

    err(404, 'Route introuvable');
}

// ============================================================
// AUTH
// ============================================================
function inscription() {
    $d = body();
    need($d, ['nom', 'email', 'mot_de_passe']);
    $email = strtolower(trim($d['email']));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) err(422, 'Email invalide');
    if (strlen($d['mot_de_passe']) < 6) err(422, 'Mot de passe trop court (6 min)');
    $db = db();
    $st = $db->prepare('SELECT id FROM utilisateurs WHERE email = ?');
    $st->execute([$email]);
    if ($st->fetch()) err(409, 'Email déjà utilisé');
    $hash = password_hash($d['mot_de_passe'], PASSWORD_BCRYPT, ['cost' => 10]);
    $st2 = $db->prepare('INSERT INTO utilisateurs (nom, email, mot_de_passe, role) VALUES (?, ?, ?, "etudiant")');
    $st2->execute([trim($d['nom']), $email, $hash]);
    $id = (int)$db->lastInsertId();
    $token = jwtSign(['sub'=>$id,'nom'=>trim($d['nom']),'email'=>$email,'role'=>'etudiant','niveau'=>'debutant']);
    ok(['token'=>$token,'user'=>['id'=>$id,'nom'=>trim($d['nom']),'email'=>$email,'role'=>'etudiant','niveau'=>'debutant']], 201);
}

function connexion() {
    $d = body();
    need($d, ['email', 'mot_de_passe']);
    $email = strtolower(trim($d['email']));
    $st = db()->prepare('SELECT * FROM utilisateurs WHERE email = ?');
    $st->execute([$email]);
    $user = $st->fetch();
    if (!$user || !password_verify($d['mot_de_passe'], $user['mot_de_passe'])) err(401, 'Identifiants incorrects');
    $token = jwtSign(['sub'=>$user['id'],'nom'=>$user['nom'],'email'=>$user['email'],'role'=>$user['role'],'niveau'=>$user['niveau']]);
    unset($user['mot_de_passe']);
    ok(['token'=>$token,'user'=>$user]);
}

function getMe() {
    $p = auth();
    $st = db()->prepare('SELECT id, nom, email, role, niveau, created_at FROM utilisateurs WHERE id = ?');
    $st->execute([$p['sub']]);
    $user = $st->fetch();
    if (!$user) err(404, 'Utilisateur introuvable');
    ok($user);
}

// ============================================================
// IA — NIVEAU & RECOMMANDATIONS
// ============================================================
function calculerNiveau($score) {
    if ($score < 50)  return 'debutant';
    if ($score <= 80) return 'intermediaire';
    return 'avance';
}

function mettreAJourNiveau($etudiantId, $score) {
    $niveau = calculerNiveau($score);
    db()->prepare('UPDATE utilisateurs SET niveau = ? WHERE id = ?')->execute([$niveau, $etudiantId]);
    return $niveau;
}

function getRecommandationsIA($etudiantId, $niveau) {
    $db = db();
    $stI = $db->prepare('SELECT cours_id FROM inscriptions WHERE etudiant_id = ?');
    $stI->execute([$etudiantId]);
    $dejaInscrits = array_column($stI->fetchAll(), 'cours_id');

    $niveaux = ['debutant'=>0,'intermediaire'=>1,'avance'=>2];
    $niveauActuel = $niveaux[$niveau] ?? 0;

    $sql = 'SELECT c.id, c.titre, c.description, c.niveau, c.icon,
                u.nom AS enseignant_nom,
                COUNT(DISTINCT i.id) AS nb_etudiants,
                COUNT(DISTINCT m.id) AS nb_modules
            FROM cours c
            JOIN utilisateurs u ON u.id = c.enseignant_id
            LEFT JOIN inscriptions i ON i.cours_id = c.id
            LEFT JOIN modules m ON m.cours_id = c.id
            WHERE c.est_publie = 1';
    $params = [];
    if ($dejaInscrits) {
        $ph = implode(',', array_fill(0, count($dejaInscrits), '?'));
        $sql .= " AND c.id NOT IN ($ph)";
        $params = $dejaInscrits;
    }
    $sql .= ' GROUP BY c.id, c.titre, c.description, c.niveau, c.icon, u.nom';
    $st = $db->prepare($sql);
    $st->execute($params);
    $candidats = $st->fetchAll();
    if (empty($candidats)) return [];

    $maxEtud = max(array_column($candidats, 'nb_etudiants') ?: [1]);
    foreach ($candidats as &$c) {
        $niveauCours = $niveaux[$c['niveau']] ?? 0;
        $diff = abs($niveauCours - $niveauActuel);
        $scoreNiveau = $diff === 0 ? 100 : ($diff === 1 ? 60 : 20);
        $scorePop = $maxEtud > 0 ? ($c['nb_etudiants'] / $maxEtud) * 100 : 0;
        $c['score_pertinence'] = round($scoreNiveau * 0.6 + $scorePop * 0.4, 1);
    }
    unset($c);
    usort($candidats, fn($a, $b) => $b['score_pertinence'] <=> $a['score_pertinence']);
    return array_slice($candidats, 0, 3);
}

function recommandations() {
    $p = auth(['etudiant']);
    $stU = db()->prepare('SELECT niveau FROM utilisateurs WHERE id = ?');
    $stU->execute([$p['sub']]);
    $niveau = $stU->fetchColumn() ?: 'debutant';
    $recos = getRecommandationsIA($p['sub'], $niveau);
    ok(['niveau'=>$niveau,'recommandations'=>$recos]);
}

// ============================================================
// COURS
// ============================================================
function listeCours() {
    $niveau = $_GET['niveau'] ?? null;
    $search = $_GET['q'] ?? null;
    $sql = 'SELECT c.id, c.titre, c.description, c.niveau, c.icon, c.est_publie, c.created_at,
                u.nom AS enseignant_nom,
                COUNT(DISTINCT i.etudiant_id) AS nb_etudiants,
                COUNT(DISTINCT m.id) AS nb_modules,
                MAX(CASE WHEN e.id IS NOT NULL THEN 1 ELSE 0 END) AS a_examen
            FROM cours c
            JOIN utilisateurs u ON u.id = c.enseignant_id
            LEFT JOIN inscriptions i ON i.cours_id = c.id
            LEFT JOIN modules m ON m.cours_id = c.id AND m.est_publie = 1
            LEFT JOIN examens e ON e.cours_id = c.id
            WHERE c.est_publie = 1';
    $params = [];
    if ($niveau) { $sql .= ' AND c.niveau = ?'; $params[] = $niveau; }
    if ($search) { $sql .= ' AND (c.titre LIKE ? OR c.description LIKE ?)'; $params[] = "%$search%"; $params[] = "%$search%"; }
    $sql .= ' GROUP BY c.id, c.titre, c.description, c.niveau, c.icon, c.est_publie, c.created_at, u.nom ORDER BY c.created_at DESC';
    $st = db()->prepare($sql);
    $st->execute($params);
    ok($st->fetchAll());
}

function detailCours($id) {
    $db = db();
    $st = $db->prepare(
        'SELECT c.id, c.titre, c.description, c.niveau, c.icon, c.est_publie, c.enseignant_id, c.created_at,
                u.nom AS enseignant_nom,
                COUNT(DISTINCT i.etudiant_id) AS nb_etudiants,
                MAX(CASE WHEN e.id IS NOT NULL THEN 1 ELSE 0 END) AS a_examen
         FROM cours c
         JOIN utilisateurs u ON u.id = c.enseignant_id
         LEFT JOIN inscriptions i ON i.cours_id = c.id
         LEFT JOIN examens e ON e.cours_id = c.id
         WHERE c.id = ?
         GROUP BY c.id, c.titre, c.description, c.niveau, c.icon, c.est_publie, c.enseignant_id, c.created_at, u.nom'
    );
    $st->execute([$id]);
    $cours = $st->fetch();
    if (!$cours) err(404, 'Cours introuvable');
    $stM = $db->prepare(
        'SELECT m.id, m.titre, m.type_contenu, m.ordre, m.duree_min, m.est_publie,
                COUNT(r.id) AS nb_ressources
         FROM modules m
         LEFT JOIN ressources r ON r.module_id = m.id
         WHERE m.cours_id = ? AND m.est_publie = 1
         GROUP BY m.id, m.titre, m.type_contenu, m.ordre, m.duree_min, m.est_publie
         ORDER BY m.ordre'
    );
    $stM->execute([$id]);
    $cours['modules'] = $stM->fetchAll();
    ok($cours);
}

function creerCours() {
    $p = auth(['enseignant']);
    $d = body();
    need($d, ['titre', 'niveau']);
    if (!in_array($d['niveau'], ['debutant','intermediaire','avance'])) err(422, 'Niveau invalide');
    $st = db()->prepare('INSERT INTO cours (titre, description, niveau, enseignant_id, icon, est_publie) VALUES (?,?,?,?,?,?)');
    $st->execute([trim($d['titre']), trim($d['description']??''), $d['niveau'], $p['sub'], $d['icon']??'📚', isset($d['est_publie'])?(int)$d['est_publie']:0]);
    $id = (int)db()->lastInsertId();
    $st2 = db()->prepare('SELECT c.*, u.nom AS enseignant_nom FROM cours c JOIN utilisateurs u ON u.id = c.enseignant_id WHERE c.id = ?');
    $st2->execute([$id]);
    ok($st2->fetch(), 201);
}

function modifierCours($id) {
    $p = auth(['enseignant']);
    $d = body();
    $cours = getCours($id);
    if ((int)$cours['enseignant_id'] !== $p['sub']) err(403, 'Non autorisé');
    db()->prepare('UPDATE cours SET titre=?, description=?, niveau=?, icon=?, est_publie=? WHERE id=?')
        ->execute([$d['titre']??$cours['titre'], $d['description']??$cours['description'], $d['niveau']??$cours['niveau'], $d['icon']??$cours['icon'], isset($d['est_publie'])?(int)$d['est_publie']:$cours['est_publie'], $id]);
    detailCours($id);
}

function supprimerCours($id) {
    $p = auth(['enseignant']);
    $cours = getCours($id);
    if ((int)$cours['enseignant_id'] !== $p['sub']) err(403, 'Non autorisé');
    $st = db()->prepare('SELECT r.url FROM ressources r JOIN modules m ON m.id = r.module_id WHERE m.cours_id = ?');
    $st->execute([$id]);
    foreach ($st->fetchAll() as $r) { $f = UPLOAD_DIR . basename($r['url']); if (file_exists($f)) unlink($f); }
    db()->prepare('DELETE FROM cours WHERE id = ?')->execute([$id]);
    ok(['message' => 'Cours supprimé']);
}

function publierCours($id) {
    $p = auth(['enseignant']);
    $cours = getCours($id);
    if ((int)$cours['enseignant_id'] !== $p['sub']) err(403, 'Non autorisé');
    $new = $cours['est_publie'] ? 0 : 1;
    db()->prepare('UPDATE cours SET est_publie = ? WHERE id = ?')->execute([$new, $id]);
    ok(['est_publie' => $new]);
}

function getCours($id) {
    $st = db()->prepare('SELECT * FROM cours WHERE id = ?');
    $st->execute([$id]);
    $c = $st->fetch();
    if (!$c) err(404, 'Cours introuvable');
    return $c;
}

// ============================================================
// MODULES
// ============================================================
function listeModules($coursId) {
    $st = db()->prepare(
        'SELECT m.id, m.titre, m.type_contenu, m.ordre, m.duree_min, m.est_publie, m.contenu,
                COUNT(r.id) AS nb_ressources
         FROM modules m
         LEFT JOIN ressources r ON r.module_id = m.id
         WHERE m.cours_id = ? AND m.est_publie = 1
         GROUP BY m.id, m.titre, m.type_contenu, m.ordre, m.duree_min, m.est_publie, m.contenu
         ORDER BY m.ordre'
    );
    $st->execute([$coursId]);
    ok($st->fetchAll());
}

function getModule($id) {
    $db = db();
    $st = $db->prepare('SELECT m.*, c.titre AS cours_titre, c.enseignant_id FROM modules m JOIN cours c ON c.id = m.cours_id WHERE m.id = ?');
    $st->execute([$id]);
    $module = $st->fetch();
    if (!$module) err(404, 'Module introuvable');
    $stR = $db->prepare('SELECT * FROM ressources WHERE module_id = ? ORDER BY created_at DESC');
    $stR->execute([$id]);
    $module['ressources'] = $stR->fetchAll();
    ok($module);
}

function creerModule($coursId) {
    $p = auth(['enseignant']);
    $cours = getCours($coursId);
    if ((int)$cours['enseignant_id'] !== $p['sub']) err(403, 'Non autorisé');
    $d = body();
    need($d, ['titre']);
    $st = db()->prepare('INSERT INTO modules (cours_id, titre, type_contenu, contenu, ordre, duree_min, est_publie) VALUES (?,?,?,?,?,?,1)');
    $st->execute([$coursId, trim($d['titre']), $d['type_contenu']??'texte', $d['contenu']??'', (int)($d['ordre']??1), isset($d['duree_min'])?(int)$d['duree_min']:null]);
    $mid = (int)db()->lastInsertId();
    $st2 = db()->prepare('SELECT * FROM modules WHERE id = ?');
    $st2->execute([$mid]);
    ok($st2->fetch(), 201);
}

function modifierModule($id) {
    $p = auth(['enseignant']);
    $d = body();
    $st = db()->prepare('SELECT m.*, c.enseignant_id FROM modules m JOIN cours c ON c.id = m.cours_id WHERE m.id = ?');
    $st->execute([$id]);
    $module = $st->fetch();
    if (!$module) err(404, 'Module introuvable');
    if ((int)$module['enseignant_id'] !== $p['sub']) err(403, 'Non autorisé');
    db()->prepare('UPDATE modules SET titre=?, type_contenu=?, contenu=?, ordre=?, duree_min=?, est_publie=? WHERE id=?')
        ->execute([$d['titre']??$module['titre'], $d['type_contenu']??$module['type_contenu'], $d['contenu']??$module['contenu'], (int)($d['ordre']??$module['ordre']), isset($d['duree_min'])?(int)$d['duree_min']:$module['duree_min'], isset($d['est_publie'])?(int)$d['est_publie']:$module['est_publie'], $id]);
    getModule($id);
}

function supprimerModule($id) {
    $p = auth(['enseignant']);
    $st = db()->prepare('SELECT m.*, c.enseignant_id FROM modules m JOIN cours c ON c.id = m.cours_id WHERE m.id = ?');
    $st->execute([$id]);
    $module = $st->fetch();
    if (!$module) err(404, 'Module introuvable');
    if ((int)$module['enseignant_id'] !== $p['sub']) err(403, 'Non autorisé');
    $stR = db()->prepare('SELECT url FROM ressources WHERE module_id = ?');
    $stR->execute([$id]);
    foreach ($stR->fetchAll() as $r) { $f = UPLOAD_DIR . basename($r['url']); if (file_exists($f)) unlink($f); }
    db()->prepare('DELETE FROM modules WHERE id = ?')->execute([$id]);
    ok(['message' => 'Module supprimé']);
}

function marquerVu($moduleId) {
    $p = auth(['etudiant']);
    $db = db();
    $st = $db->prepare('SELECT cours_id FROM modules WHERE id = ?');
    $st->execute([$moduleId]);
    $module = $st->fetch();
    if (!$module) err(404, 'Module introuvable');
    $coursId = (int)$module['cours_id'];
    $stI = $db->prepare('SELECT id FROM inscriptions WHERE etudiant_id = ? AND cours_id = ?');
    $stI->execute([$p['sub'], $coursId]);
    if (!$stI->fetch()) err(403, 'Non inscrit à ce cours');
    $db->prepare('INSERT IGNORE INTO modules_vus (etudiant_id, module_id) VALUES (?,?)')->execute([$p['sub'], $moduleId]);
    $stTotal = $db->prepare('SELECT COUNT(*) FROM modules WHERE cours_id = ? AND est_publie = 1');
    $stTotal->execute([$coursId]);
    $total = (int)$stTotal->fetchColumn();
    $stVus = $db->prepare('SELECT COUNT(*) FROM modules_vus mv JOIN modules m ON m.id = mv.module_id WHERE mv.etudiant_id = ? AND m.cours_id = ?');
    $stVus->execute([$p['sub'], $coursId]);
    $vus = (int)$stVus->fetchColumn();
    $pct = $total > 0 ? round($vus / $total * 100, 2) : 0;
    $db->prepare('INSERT INTO progression (etudiant_id, cours_id, pourcentage, dernier_module) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE pourcentage=VALUES(pourcentage), dernier_module=VALUES(dernier_module)')
        ->execute([$p['sub'], $coursId, $pct, $moduleId]);
    ok(['pourcentage'=>$pct,'modules_vus'=>$vus,'total_modules'=>$total]);
}

// ============================================================
// EXAMENS & QCM
// ============================================================
function creerExamen($coursId) {
    $p = auth(['enseignant']);
    $cours = getCours($coursId);
    if ((int)$cours['enseignant_id'] !== $p['sub']) err(403, 'Non autorisé');
    $st = db()->prepare('SELECT id FROM examens WHERE cours_id = ?');
    $st->execute([$coursId]);
    if ($st->fetch()) err(409, 'Un examen existe déjà pour ce cours');
    $d = body();
    need($d, ['titre', 'questions']);
    if (empty($d['questions']) || count($d['questions']) < 2) err(422, 'Au moins 2 questions requises');
    $db = db();
    $stE = $db->prepare('INSERT INTO examens (cours_id, titre) VALUES (?,?)');
    $stE->execute([$coursId, trim($d['titre'])]);
    $examId = (int)$db->lastInsertId();
    $stQ = $db->prepare('INSERT INTO questions (examen_id, enonce, choix, bonne_reponse, ordre) VALUES (?,?,?,?,?)');
    foreach ($d['questions'] as $i => $q) {
        if (empty($q['enonce']) || empty($q['choix']) || !isset($q['bonne_reponse'])) continue;
        $stQ->execute([$examId, trim($q['enonce']), json_encode($q['choix']), (int)$q['bonne_reponse'], $i+1]);
    }
    ok(['id'=>$examId,'titre'=>$d['titre'],'cours_id'=>$coursId,'nb_questions'=>count($d['questions'])], 201);
}

function getExamenCours($coursId) {
    auth();
    $st = db()->prepare(
        'SELECT e.id, e.titre, e.cours_id, COUNT(q.id) AS nb_questions
         FROM examens e
         LEFT JOIN questions q ON q.examen_id = e.id
         WHERE e.cours_id = ?
         GROUP BY e.id, e.titre, e.cours_id'
    );
    $st->execute([$coursId]);
    $examen = $st->fetch();
    if (!$examen) err(404, 'Aucun examen pour ce cours');
    ok($examen);
}

function getExamen($id) {
    $p = auth();
    $db = db();
    $st = $db->prepare('SELECT e.id, e.titre, e.cours_id, c.enseignant_id FROM examens e JOIN cours c ON c.id = e.cours_id WHERE e.id = ?');
    $st->execute([$id]);
    $examen = $st->fetch();
    if (!$examen) err(404, 'Examen introuvable');
    if ($p['role'] === 'enseignant') {
        $stQ = $db->prepare('SELECT id, enonce, choix, bonne_reponse, ordre FROM questions WHERE examen_id = ? ORDER BY ordre');
    } else {
        $stQ = $db->prepare('SELECT id, enonce, choix, ordre FROM questions WHERE examen_id = ? ORDER BY ordre');
    }
    $stQ->execute([$id]);
    $questions = $stQ->fetchAll();
    foreach ($questions as &$q) { $q['choix'] = json_decode($q['choix'], true); }
    $examen['questions'] = $questions;
    unset($examen['enseignant_id']);
    ok($examen);
}

function modifierExamen($id) {
    $p = auth(['enseignant']);
    $db = db();
    $st = $db->prepare('SELECT e.*, c.enseignant_id FROM examens e JOIN cours c ON c.id = e.cours_id WHERE e.id = ?');
    $st->execute([$id]);
    $examen = $st->fetch();
    if (!$examen) err(404, 'Examen introuvable');
    if ((int)$examen['enseignant_id'] !== $p['sub']) err(403, 'Non autorisé');
    $d = body();
    if (isset($d['titre'])) $db->prepare('UPDATE examens SET titre = ? WHERE id = ?')->execute([$d['titre'], $id]);
    if (isset($d['questions']) && count($d['questions']) >= 2) {
        $db->prepare('DELETE FROM questions WHERE examen_id = ?')->execute([$id]);
        $stQ = $db->prepare('INSERT INTO questions (examen_id, enonce, choix, bonne_reponse, ordre) VALUES (?,?,?,?,?)');
        foreach ($d['questions'] as $i => $q) {
            $stQ->execute([$id, trim($q['enonce']), json_encode($q['choix']), (int)$q['bonne_reponse'], $i+1]);
        }
    }
    ok(['message' => 'Examen modifié']);
}

function supprimerExamen($id) {
    $p = auth(['enseignant']);
    $st = db()->prepare('SELECT e.*, c.enseignant_id FROM examens e JOIN cours c ON c.id = e.cours_id WHERE e.id = ?');
    $st->execute([$id]);
    $examen = $st->fetch();
    if (!$examen) err(404, 'Examen introuvable');
    if ((int)$examen['enseignant_id'] !== $p['sub']) err(403, 'Non autorisé');
    db()->prepare('DELETE FROM examens WHERE id = ?')->execute([$id]);
    ok(['message' => 'Examen supprimé']);
}

function soumettreExamen($examId) {
    $p = auth(['etudiant']);
    $db = db();
    $st = $db->prepare('SELECT e.id, e.titre, e.cours_id FROM examens e WHERE e.id = ?');
    $st->execute([$examId]);
    $examen = $st->fetch();
    if (!$examen) err(404, 'Examen introuvable');

    $stI = $db->prepare('SELECT id FROM inscriptions WHERE etudiant_id = ? AND cours_id = ?');
    $stI->execute([$p['sub'], $examen['cours_id']]);
    if (!$stI->fetch()) err(403, 'Non inscrit à ce cours');

    // Vérifier que tous les modules sont vus
    $stMTotal = $db->prepare('SELECT COUNT(*) FROM modules WHERE cours_id = ? AND est_publie = 1');
    $stMTotal->execute([$examen['cours_id']]);
    $totalModules = (int)$stMTotal->fetchColumn();

    $stMVus = $db->prepare('SELECT COUNT(*) FROM modules_vus mv JOIN modules m ON m.id = mv.module_id WHERE mv.etudiant_id = ? AND m.cours_id = ?');
    $stMVus->execute([$p['sub'], $examen['cours_id']]);
    $modulesVus = (int)$stMVus->fetchColumn();

    if ($totalModules > 0 && $modulesVus < $totalModules) {
        err(403, 'Terminez tous les modules avant de passer l\'examen (' . $modulesVus . '/' . $totalModules . ' vus)');
    }

    $d = body();
    $reponses = $d['reponses'] ?? [];
    if (empty($reponses)) err(422, 'Réponses manquantes');

    $stQ = $db->prepare('SELECT id, enonce, choix, bonne_reponse FROM questions WHERE examen_id = ? ORDER BY ordre');
    $stQ->execute([$examId]);
    $questions = $stQ->fetchAll();

    $bonnes = 0;
    $detail = [];
    foreach ($questions as $q) {
        $rep = isset($reponses[$q['id']]) ? (int)$reponses[$q['id']] : -1;
        $correct = $rep === (int)$q['bonne_reponse'];
        if ($correct) $bonnes++;
        $detail[] = [
            'question'         => $q['enonce'],
            'choix'            => json_decode($q['choix'], true),
            'reponse_etudiant' => $rep,
            'bonne_reponse'    => (int)$q['bonne_reponse'],
            'correct'          => $correct
        ];
    }
    $total = count($questions);
    $score = $total > 0 ? round(($bonnes / $total) * 100, 2) : 0;

    // Sauvegarder résultat (upsert)
    $db->prepare(
        'INSERT INTO resultats_examens (etudiant_id, examen_id, cours_id, score)
         VALUES (?,?,?,?)
         ON DUPLICATE KEY UPDATE score=VALUES(score), date_passage=NOW()'
    )->execute([$p['sub'], $examId, $examen['cours_id'], $score]);

    // Mettre à jour niveau IA
    $nouveauNiveau = mettreAJourNiveau($p['sub'], $score);
    $recos = getRecommandationsIA($p['sub'], $nouveauNiveau);

    ok([
        'score'          => $score,
        'bonnes'         => $bonnes,
        'total'          => $total,
        'nouveau_niveau' => $nouveauNiveau,
        'detail'         => $detail,
        'recommandations'=> $recos
    ]);
}

function resultatsExamen($examId) {
    auth(['enseignant']);
    $st = db()->prepare(
        'SELECT u.nom, u.email, u.niveau, r.score, r.date_passage
         FROM resultats_examens r
         JOIN utilisateurs u ON u.id = r.etudiant_id
         WHERE r.examen_id = ?
         ORDER BY r.date_passage DESC'
    );
    $st->execute([$examId]);
    ok($st->fetchAll());
}

// ============================================================
// RESSOURCES (PDF)
// ============================================================
function uploadRessource() {
    $p = auth(['enseignant']);
    $moduleId = isset($_POST['module_id']) ? (int)$_POST['module_id'] : 0;
    if (!$moduleId) err(422, 'module_id requis');
    $st = db()->prepare('SELECT m.*, c.enseignant_id FROM modules m JOIN cours c ON c.id = m.cours_id WHERE m.id = ?');
    $st->execute([$moduleId]);
    $module = $st->fetch();
    if (!$module) err(404, 'Module introuvable');
    if ((int)$module['enseignant_id'] !== $p['sub']) err(403, 'Non autorisé');
    if (!isset($_FILES['pdf']) || $_FILES['pdf']['error'] !== UPLOAD_ERR_OK) err(422, 'Fichier PDF requis');
    $file = $_FILES['pdf'];
    if ($file['size'] > MAX_PDF) err(422, 'Fichier trop grand (max 20 MB)');
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    if ($mime !== 'application/pdf') err(422, 'Seuls les PDFs sont acceptés');
    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
    $filename = uniqid('sl_', true) . '.pdf';
    $dest = UPLOAD_DIR . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) err(500, 'Erreur lors de l\'upload');
    $url = UPLOAD_URL . $filename;
    $nom = $_POST['nom'] ?? pathinfo($file['name'], PATHINFO_FILENAME);
    $stIns = db()->prepare('INSERT INTO ressources (module_id, nom, url, type) VALUES (?,?,?,"pdf")');
    $stIns->execute([$moduleId, $nom, $url]);
    $rid = (int)db()->lastInsertId();
    $st2 = db()->prepare('SELECT * FROM ressources WHERE id = ?');
    $st2->execute([$rid]);
    ok($st2->fetch(), 201);
}

function supprimerRessource($id) {
    $p = auth(['enseignant']);
    $st = db()->prepare('SELECT r.*, c.enseignant_id FROM ressources r JOIN modules m ON m.id = r.module_id JOIN cours c ON c.id = m.cours_id WHERE r.id = ?');
    $st->execute([$id]);
    $res = $st->fetch();
    if (!$res) err(404, 'Ressource introuvable');
    if ((int)$res['enseignant_id'] !== $p['sub']) err(403, 'Non autorisé');
    if ($res['type'] === 'pdf') { $f = UPLOAD_DIR . basename($res['url']); if (file_exists($f)) unlink($f); }
    db()->prepare('DELETE FROM ressources WHERE id = ?')->execute([$id]);
    ok(['message' => 'Ressource supprimée']);
}

// ============================================================
// INSCRIPTIONS
// ============================================================
function mesInscriptions() {
    $p = auth(['etudiant']);
    // Requête en 2 étapes pour éviter les problèmes GROUP BY strict
    $db = db();

    // 1. Liste des cours inscrits
    $st = $db->prepare(
        'SELECT c.id, c.titre, c.description, c.niveau, c.icon, c.est_publie,
                u.nom AS enseignant_nom,
                i.inscrit_le,
                COALESCE(prog.pourcentage, 0) AS progression
         FROM inscriptions i
         JOIN cours c ON c.id = i.cours_id
         JOIN utilisateurs u ON u.id = c.enseignant_id
         LEFT JOIN progression prog ON prog.etudiant_id = i.etudiant_id AND prog.cours_id = c.id
         WHERE i.etudiant_id = ?
         ORDER BY i.inscrit_le DESC'
    );
    $st->execute([$p['sub']]);
    $cours = $st->fetchAll();

    // 2. Pour chaque cours, récupérer infos complémentaires
    foreach ($cours as &$c) {
        // Nb modules
        $stM = $db->prepare('SELECT COUNT(*) FROM modules WHERE cours_id = ? AND est_publie = 1');
        $stM->execute([$c['id']]);
        $c['nb_modules'] = (int)$stM->fetchColumn();

        // A un examen ?
        $stE = $db->prepare('SELECT id FROM examens WHERE cours_id = ?');
        $stE->execute([$c['id']]);
        $c['a_examen'] = $stE->fetch() ? 1 : 0;

        // Score de l'étudiant
        $stR = $db->prepare('SELECT score FROM resultats_examens WHERE etudiant_id = ? AND cours_id = ? ORDER BY date_passage DESC LIMIT 1');
        $stR->execute([$p['sub'], $c['id']]);
        $res = $stR->fetch();
        $c['mon_score'] = $res ? $res['score'] : null;
    }
    unset($c);

    ok($cours);
}

function sInscrire() {
    $p = auth(['etudiant']);
    $d = body();
    need($d, ['cours_id']);
    $coursId = (int)$d['cours_id'];
    $cours = getCours($coursId);
    if (!$cours['est_publie']) err(403, 'Ce cours n\'est pas publié');
    $st = db()->prepare('SELECT id FROM inscriptions WHERE etudiant_id = ? AND cours_id = ?');
    $st->execute([$p['sub'], $coursId]);
    if ($st->fetch()) err(409, 'Déjà inscrit');
    db()->prepare('INSERT INTO inscriptions (etudiant_id, cours_id) VALUES (?,?)')->execute([$p['sub'], $coursId]);
    db()->prepare('INSERT IGNORE INTO progression (etudiant_id, cours_id, pourcentage) VALUES (?,?,0)')->execute([$p['sub'], $coursId]);
    ok(['message' => 'Inscription réussie'], 201);
}

function seDesinscrire($coursId) {
    $p = auth(['etudiant']);
    db()->prepare('DELETE FROM inscriptions WHERE etudiant_id = ? AND cours_id = ?')->execute([$p['sub'], $coursId]);
    ok(['message' => 'Désinscription effectuée']);
}

// ============================================================
// PROGRESSION
// ============================================================
function maProgression() {
    $p = auth(['etudiant']);
    $st = db()->prepare(
        'SELECT c.id, c.titre, c.icon, c.niveau,
                p.pourcentage, p.updated_at,
                COUNT(DISTINCT m.id) AS nb_modules,
                COUNT(DISTINCT mv.module_id) AS modules_vus
         FROM progression p
         JOIN cours c ON c.id = p.cours_id
         LEFT JOIN modules m ON m.cours_id = c.id AND m.est_publie = 1
         LEFT JOIN modules_vus mv ON mv.module_id = m.id AND mv.etudiant_id = p.etudiant_id
         WHERE p.etudiant_id = ?
         GROUP BY c.id, c.titre, c.icon, c.niveau, p.pourcentage, p.updated_at
         ORDER BY p.updated_at DESC'
    );
    $st->execute([$p['sub']]);
    ok($st->fetchAll());
}

function progressionCours($coursId) {
    $p = auth(['etudiant']);
    $db = db();
    $st = $db->prepare('SELECT * FROM progression WHERE etudiant_id = ? AND cours_id = ?');
    $st->execute([$p['sub'], $coursId]);
    $prog = $st->fetch() ?: ['pourcentage' => 0, 'dernier_module' => null];
    $stM = $db->prepare(
        'SELECT m.id, m.titre, m.type_contenu, m.ordre, m.duree_min,
                IF(mv.id IS NOT NULL, 1, 0) AS est_vu,
                COUNT(r.id) AS nb_ressources
         FROM modules m
         LEFT JOIN modules_vus mv ON mv.module_id = m.id AND mv.etudiant_id = ?
         LEFT JOIN ressources r ON r.module_id = m.id
         WHERE m.cours_id = ? AND m.est_publie = 1
         GROUP BY m.id, m.titre, m.type_contenu, m.ordre, m.duree_min, mv.id
         ORDER BY m.ordre'
    );
    $stM->execute([$p['sub'], $coursId]);
    $prog['modules'] = $stM->fetchAll();
    ok($prog);
}

// ============================================================
// ENSEIGNANT
// ============================================================
function tableauEnseignant() {
    $p = auth(['enseignant']);
    $db = db();
    $uid = $p['sub'];

    $st1 = $db->prepare('SELECT COUNT(*) FROM cours WHERE enseignant_id = ?'); $st1->execute([$uid]);
    $st2 = $db->prepare('SELECT COUNT(DISTINCT i.etudiant_id) FROM inscriptions i JOIN cours c ON c.id = i.cours_id WHERE c.enseignant_id = ?'); $st2->execute([$uid]);
    $st3 = $db->prepare('SELECT COUNT(*) FROM modules m JOIN cours c ON c.id = m.cours_id WHERE c.enseignant_id = ?'); $st3->execute([$uid]);
    $st4 = $db->prepare('SELECT COALESCE(AVG(p.pourcentage),0) FROM progression p JOIN cours c ON c.id = p.cours_id WHERE c.enseignant_id = ?'); $st4->execute([$uid]);

    $stC = $db->prepare(
        'SELECT c.id, c.titre, c.description, c.niveau, c.icon, c.est_publie, c.created_at,
                COUNT(DISTINCT i.etudiant_id) AS nb_etudiants,
                COUNT(DISTINCT m.id) AS nb_modules,
                MAX(CASE WHEN e.id IS NOT NULL THEN 1 ELSE 0 END) AS a_examen
         FROM cours c
         LEFT JOIN inscriptions i ON i.cours_id = c.id
         LEFT JOIN modules m ON m.cours_id = c.id
         LEFT JOIN examens e ON e.cours_id = c.id
         WHERE c.enseignant_id = ?
         GROUP BY c.id, c.titre, c.description, c.niveau, c.icon, c.est_publie, c.created_at
         ORDER BY c.created_at DESC'
    );
    $stC->execute([$uid]);

    $stTop = $db->prepare(
        'SELECT u.nom, u.email, u.niveau, ROUND(AVG(p.pourcentage),1) AS avg_prog
         FROM progression p
         JOIN cours c ON c.id = p.cours_id
         JOIN utilisateurs u ON u.id = p.etudiant_id
         WHERE c.enseignant_id = ?
         GROUP BY u.id, u.nom, u.email, u.niveau
         ORDER BY avg_prog DESC LIMIT 5'
    );
    $stTop->execute([$uid]);

    ok([
        'stats' => [
            'nb_cours'        => (int)$st1->fetchColumn(),
            'nb_etudiants'    => (int)$st2->fetchColumn(),
            'nb_modules'      => (int)$st3->fetchColumn(),
            'avg_progression' => round((float)$st4->fetchColumn(), 1)
        ],
        'mes_cours'      => $stC->fetchAll(),
        'top_etudiants'  => $stTop->fetchAll()
    ]);
}

function tousEtudiants() {
    auth(['enseignant']);
    $st = db()->prepare(
        'SELECT u.id, u.nom, u.email, u.niveau, u.created_at,
                COUNT(DISTINCT i.cours_id) AS nb_cours,
                ROUND(COALESCE(AVG(p.pourcentage),0),1) AS avg_progression
         FROM utilisateurs u
         LEFT JOIN inscriptions i ON i.etudiant_id = u.id
         LEFT JOIN progression p ON p.etudiant_id = u.id
         WHERE u.role = "etudiant"
         GROUP BY u.id, u.nom, u.email, u.niveau, u.created_at
         ORDER BY u.nom'
    );
    $st->execute();
    ok($st->fetchAll());
}

function etudiantsCours($coursId) {
    auth(['enseignant']);
    $db = db();

    // Récupérer les étudiants inscrits
    $st = $db->prepare(
        'SELECT u.id, u.nom, u.email, u.niveau, i.inscrit_le,
                COALESCE(p.pourcentage, 0) AS pourcentage,
                COUNT(DISTINCT mv.id) AS modules_vus
         FROM inscriptions i
         JOIN utilisateurs u ON u.id = i.etudiant_id
         LEFT JOIN progression p ON p.etudiant_id = u.id AND p.cours_id = i.cours_id
         LEFT JOIN modules_vus mv ON mv.etudiant_id = u.id
         WHERE i.cours_id = ?
         GROUP BY u.id, u.nom, u.email, u.niveau, i.inscrit_le, p.pourcentage
         ORDER BY p.pourcentage DESC'
    );
    $st->execute([$coursId]);
    $etuds = $st->fetchAll();

    // Ajouter le score pour chaque étudiant
    foreach ($etuds as &$e) {
        $stR = $db->prepare('SELECT score FROM resultats_examens WHERE etudiant_id = ? AND cours_id = ? ORDER BY date_passage DESC LIMIT 1');
        $stR->execute([$e['id'], $coursId]);
        $res = $stR->fetch();
        $e['score'] = $res ? $res['score'] : null;
    }
    unset($e);

    ok($etuds);
}
