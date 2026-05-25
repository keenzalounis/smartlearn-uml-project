<?php
/**
 * SmartLearn — Script de configuration initiale
 * Exécuter UNE SEULE FOIS : http://localhost/smartlearn/setup.php
 * Puis supprimer ce fichier.
 */

define('DB_HOST', getenv('SMARTLEARN_DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('SMARTLEARN_DB_NAME') ?: 'smartlearn');
define('DB_USER', getenv('SMARTLEARN_DB_USER') ?: 'root');
define('DB_PASS', getenv('SMARTLEARN_DB_PASS') ?: '');

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>SmartLearn — Setup</title>
<style>
  body { font-family: sans-serif; max-width: 600px; margin: 60px auto; padding: 20px; }
  .ok  { color: #16a34a; font-weight: bold; }
  .err { color: #dc2626; font-weight: bold; }
  .card { background: #f4f6fb; border-radius: 12px; padding: 24px; margin-top: 20px; }
  h1 { color: #1a3a5c; }
  code { background: #e5e7eb; padding: 2px 6px; border-radius: 4px; font-size: .9em; }
</style>
</head>
<body>
<h1>⚡ SmartLearn — Configuration</h1>
<?php
try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    echo '<p class="ok">✅ Connexion à la base de données réussie</p>';

    // Créer le compte enseignant avec le bon hash
    $teacherPassword = getenv('SMARTLEARN_TEACHER_PASSWORD') ?: 'prof1234';
    $hash = password_hash($teacherPassword, PASSWORD_BCRYPT, ['cost' => 10]);

    $existing = $pdo->prepare('SELECT id FROM utilisateurs WHERE email = ?');
    $existing->execute(['prof@smartlearn.fr']);

    if ($existing->fetch()) {
        $pdo->prepare('UPDATE utilisateurs SET mot_de_passe = ? WHERE email = ?')
            ->execute([$hash, 'prof@smartlearn.fr']);
        echo '<p class="ok">✅ Mot de passe de l\'enseignant mis à jour</p>';
    } else {
        $pdo->prepare('INSERT INTO utilisateurs (nom, email, mot_de_passe, role) VALUES (?, ?, ?, ?)')
            ->execute(['Dr. Martin Dupont', 'prof@smartlearn.fr', $hash, 'enseignant']);
        echo '<p class="ok">✅ Compte enseignant créé</p>';
    }

    // Vérifier le dossier uploads
    $uploadDir = __DIR__ . '/uploads/pdfs/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
        echo '<p class="ok">✅ Dossier uploads/pdfs/ créé</p>';
    } else {
        echo '<p class="ok">✅ Dossier uploads/pdfs/ existe</p>';
    }

    if (!is_writable($uploadDir)) {
        echo '<p class="err">⚠️ Le dossier uploads/pdfs/ n\'est pas accessible en écriture. Exécutez : <code>chmod 755 uploads/pdfs/</code></p>';
    } else {
        echo '<p class="ok">✅ Dossier uploads/pdfs/ accessible en écriture</p>';
    }

    echo '<div class="card">';
    echo '<h2>🎉 Configuration terminée !</h2>';
    echo '<p><strong>Compte enseignant :</strong></p>';
    echo '<p>Email : <code>prof@smartlearn.fr</code></p>';
    echo '<p>Mot de passe : <code>' . htmlspecialchars($teacherPassword) . '</code></p>';
    echo '<br>';
    echo '<p><a href="index.html" style="background:#1a3a5c;color:#fff;padding:10px 20px;border-radius:8px;text-decoration:none;font-weight:bold">→ Accéder à SmartLearn</a></p>';
    echo '<br><p style="color:#9ba8be;font-size:.85em">⚠️ Supprimez ce fichier setup.php après utilisation.</p>';
    echo '</div>';

} catch (Exception $e) {
    echo '<p class="err">❌ Erreur : ' . htmlspecialchars($e->getMessage()) . '</p>';
    echo '<p>Vérifiez que :</p><ul>';
    echo '<li>MySQL est démarré (XAMPP/WAMP)</li>';
    echo '<li>La base de données <code>smartlearn</code> existe</li>';
    echo '<li>Le fichier <code>schema.sql</code> a bien été importé</li>';
    echo '</ul>';
}
?>
</body>
</html>
