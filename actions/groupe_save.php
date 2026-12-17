<?php
require_once __DIR__ . '/../includes/init.php';
require_admin();
csrf_require();

vendeur_groupes_schema_ensure($db);

$nom = clean_str($_POST['nom'] ?? '');
if ($nom === '' || mb_strlen($nom) > 120) {
    set_flash('error', 'Le nom du groupe est obligatoire et doit contenir au maximum 120 caractères.');
    redirect('groupes.php');
}

try {
    $chk = $db->prepare('SELECT id FROM vendeur_groupes WHERE nom = :nom');
    $chk->execute(['nom' => $nom]);
    if ($chk->fetch()) {
        set_flash('error', 'Ce groupe existe déjà.');
        redirect('groupes.php');
    }

    $stmt = $db->prepare('INSERT INTO vendeur_groupes (nom) VALUES (:nom)');
    $stmt->execute(['nom' => $nom]);
    set_flash('success', 'Groupe ajouté avec succès.');
} catch (Throwable $e) {
    error_log('groupe_save error: ' . $e->getMessage());
    set_flash('error', 'Impossible d\'ajouter ce groupe.');
}

redirect('groupes.php');
