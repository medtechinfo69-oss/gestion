<?php
require_once __DIR__ . '/../includes/init.php';
require_login();
csrf_require();

$user = current_user();
$dossierId = filter_var($_POST['dossier_id'] ?? '', FILTER_VALIDATE_INT);

if (!$dossierId) {
    set_flash('error', 'Dossier invalide.');
    redirect('dossiers.php');
}

$stmt = $db->prepare('SELECT * FROM dossiers WHERE id = :id');
$stmt->execute(['id' => $dossierId]);
$dossier = $stmt->fetch();

if (!$dossier) {
    set_flash('error', 'Dossier introuvable.');
    redirect('dossiers.php');
}

// Un vendeur ne peut ajouter une pièce jointe que sur ses propres dossiers
if (!is_admin() && !is_superviseur() && (int) $dossier['vendeur_id'] !== (int) $user['id']) {
    http_response_code(403);
    set_flash('error', 'Accès refusé.');
    redirect('dossiers.php');
}

if (empty($_FILES['fichier'])) {
    set_flash('error', 'Veuillez sélectionner au moins un fichier.');
    redirect('dossier_view.php?id=' . $dossierId);
}

// Normalise $_FILES['fichier'] qu'il soit envoyé en mono-fichier (fichier) ou multi-fichiers (fichier[]).
$rawFiles = $_FILES['fichier'];
$files = [];
if (is_array($rawFiles['name'])) {
    $count = count($rawFiles['name']);
    for ($i = 0; $i < $count; $i++) {
        $err = (int) ($rawFiles['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $files[] = [
            'name'     => (string) ($rawFiles['name'][$i] ?? ''),
            'type'     => (string) ($rawFiles['type'][$i] ?? ''),
            'tmp_name' => (string) ($rawFiles['tmp_name'][$i] ?? ''),
            'error'    => $err,
            'size'     => (int) ($rawFiles['size'][$i] ?? 0),
        ];
    }
} elseif ((int) ($rawFiles['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $files[] = [
        'name'     => (string) ($rawFiles['name'] ?? ''),
        'type'     => (string) ($rawFiles['type'] ?? ''),
        'tmp_name' => (string) ($rawFiles['tmp_name'] ?? ''),
        'error'    => (int) ($rawFiles['error'] ?? UPLOAD_ERR_NO_FILE),
        'size'     => (int) ($rawFiles['size'] ?? 0),
    ];
}

if (!$files) {
    set_flash('error', 'Veuillez sélectionner au moins un fichier.');
    redirect('dossier_view.php?id=' . $dossierId);
}

$maxUploadBytes = max_import_size_bytes($db);
$maxUploadMb = (int) ($maxUploadBytes / 1024 / 1024);

if (!is_dir(UPLOAD_DIR)) {
    mkdir(UPLOAD_DIR, 0755, true);
}

$uploadedNames = [];
$fileErrors = [];

foreach ($files as $file) {
    $originalName = clean_str($file['name']);
    $label = $originalName !== '' ? $originalName : 'Fichier';

    // ---------------------------------------------------------------------
    // Contrôles de sécurité de l'upload
    // ---------------------------------------------------------------------
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $fileErrors[] = $label . ' : échec du téléversement (code erreur ' . (int) $file['error'] . ').';
        continue;
    }

    if ($file['size'] <= 0 || $file['size'] > $maxUploadBytes) {
        $fileErrors[] = $label . ' : dépasse la taille maximale autorisée (' . $maxUploadMb . ' Mo).';
        continue;
    }

    // Vérifie que le fichier a bien été téléversé via HTTP POST (anti path/manipulation)
    if (!is_uploaded_file($file['tmp_name'])) {
        $fileErrors[] = $label . ' : téléversement invalide.';
        continue;
    }

    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!in_array($ext, UPLOAD_ALLOWED_EXT, true)) {
        $fileErrors[] = $label . ' : type de fichier non autorisé.';
        continue;
    }

    // Vérifie le type MIME réel du contenu (pas seulement l'extension déclarée)
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $realMime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($realMime, UPLOAD_ALLOWED_MIME, true)) {
        $fileErrors[] = $label . ' : le contenu ne correspond pas à un type autorisé.';
        continue;
    }

    // Nom de fichier stocké : aléatoire, jamais dérivé du nom d'origine (anti path traversal / collision)
    $storedName = generate_safe_filename($originalName);
    $destination = UPLOAD_DIR . $storedName;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        $fileErrors[] = $label . ' : impossible d’enregistrer le fichier sur le serveur.';
        continue;
    }

    // Empêche toute exécution du fichier téléversé, quel que soit son contenu
    @chmod($destination, 0644);

    try {
        $ins = $db->prepare(
            'INSERT INTO dossier_attachments (dossier_id, nom_original, nom_fichier, type_mime, taille, uploaded_by)
             VALUES (:d, :orig, :stored, :mime, :taille, :u)'
        );
        $ins->execute([
            'd' => $dossierId, 'orig' => $originalName, 'stored' => $storedName,
            'mime' => $realMime, 'taille' => $file['size'], 'u' => $user['id'],
        ]);
        log_dossier_history($db, $dossierId, $user['id'], 'ajout_piece_jointe', null, null, $originalName);
        $uploadedNames[] = $originalName;
    } catch (PDOException $e) {
        @unlink($destination);
        error_log('attachment_upload error: ' . $e->getMessage());
        $fileErrors[] = $label . ' : erreur lors de l’enregistrement en base.';
    }
}

if ($uploadedNames) {
    $namesSummary = implode(', ', $uploadedNames);
    $ownerId = (int) ($dossier['vendeur_id'] ?? 0);
    if (is_vendeur_user()) {
        $whoUp = (string) ($user['nom_complet'] ?? $user['username'] ?? 'Un vendeur');
        notify_vendeur_action($db, 'upload', 'piece_jointe', $dossierId,
            $whoUp . ' (vendeur) a ajoute ' . count($uploadedNames) . ' piece(s) jointe(s) au dossier #' . $dossierId . ' (' . $namesSummary . ')',
            'Piece(s) jointe(s) « ' . $namesSummary . ' » ajoutee(s) au dossier #' . $dossierId . ' par ' . $whoUp . ' (vendeur).',
            $dossierId, $ownerId);
    } elseif (is_superviseur() || is_admin()) {
        $whoUp = (string) ($user['nom_complet'] ?? $user['username'] ?? 'Un superviseur');
        notify_superviseur_action($db, 'upload', 'piece_jointe', $dossierId,
            $whoUp . ' a ajoute ' . count($uploadedNames) . ' piece(s) jointe(s) au dossier #' . $dossierId . ' (' . $namesSummary . ')',
            'Piece(s) jointe(s) « ' . $namesSummary . ' » ajoutee(s) au dossier #' . $dossierId . ' par ' . $whoUp . '.');
        if ($ownerId > 0 && $ownerId !== (int) ($user['id'] ?? 0)) {
            notify_vendeur_owner($db, $ownerId, 'upload', 'piece_jointe', $dossierId,
                $whoUp . ' a ajouté ' . count($uploadedNames) . ' pièce(s) jointe(s) à votre dossier #' . $dossierId . ' (' . $namesSummary . ')',
                'Piece(s) jointe(s) « ' . $namesSummary . ' » ajoutee(s) à votre dossier #' . $dossierId . ' par ' . $whoUp . '.',
                $dossierId);
        }
    }
}

if ($uploadedNames && !$fileErrors) {
    $msg = count($uploadedNames) > 1
        ? count($uploadedNames) . ' pièces jointes ajoutées avec succès.'
        : 'Pièce jointe ajoutée avec succès.';
    set_flash('success', $msg);
} elseif ($uploadedNames && $fileErrors) {
    set_flash('error', count($uploadedNames) . ' pièce(s) jointe(s) ajoutée(s), mais erreur(s) : ' . implode(' ', $fileErrors));
} else {
    set_flash('error', implode(' ', $fileErrors));
}
redirect('dossier_view.php?id=' . $dossierId);
