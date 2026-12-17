<?php
require_once __DIR__ . '/../includes/init.php';
require_admin();
csrf_require();

vendeur_groupes_schema_ensure($db);

$id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
if (!$id) {
    set_flash('error', 'Groupe introuvable.');
    redirect('groupes.php');
}

try {
    $db->prepare('UPDATE users SET groupe_id = NULL WHERE groupe_id = :id')->execute(['id' => $id]);
    $db->prepare('DELETE FROM vendeur_groupes WHERE id = :id')->execute(['id' => $id]);
    set_flash('success', 'Groupe supprimé avec succès.');
} catch (Throwable $e) {
    error_log('groupe_delete error: ' . $e->getMessage());
    set_flash('error', 'Impossible de supprimer ce groupe.');
}

redirect('groupes.php');
