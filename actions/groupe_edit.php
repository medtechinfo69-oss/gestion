<?php
require_once __DIR__ . '/../includes/init.php';
require_admin();
csrf_require();

vendeur_groupes_schema_ensure($db);

$id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
$nom = clean_str($_POST['nom'] ?? '');

if (!$id || $nom === '' || mb_strlen($nom) > 120) {
    set_flash('error', 'Données invalides. Le nom du groupe est obligatoire (120 caractères maximum).');
    redirect('groupes.php');
}

try {
    $checkStmt = $db->prepare('SELECT id FROM vendeur_groupes WHERE id = :id');
    $checkStmt->execute(['id' => $id]);
    if (!$checkStmt->fetch()) {
        set_flash('error', 'Groupe introuvable.');
        redirect('groupes.php');
    }

    $stmt = $db->prepare('UPDATE vendeur_groupes SET nom = :nom WHERE id = :id');
    $stmt->execute(['nom' => $nom, 'id' => $id]);
    set_flash('success', 'Groupe modifié avec succès.');
} catch (Throwable $e) {
    error_log('groupe_edit error: ' . $e->getMessage());
    set_flash('error', 'Impossible de modifier ce groupe. Ce nom existe peut-être déjà.');
}

redirect('groupes.php');
