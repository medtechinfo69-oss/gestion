<?php
require_once __DIR__ . '/includes/init.php';
require_admin();

vendeur_groupes_schema_ensure($db);

$groupes = [];
$tableError = null;
try {
    $stmt = $db->query("SELECT g.id, g.nom, g.created_at, COUNT(u.id) AS nb_vendeurs
        FROM vendeur_groupes g
        LEFT JOIN users u ON u.groupe_id = g.id AND u.role = 'vendeur'
        GROUP BY g.id, g.nom, g.created_at
        ORDER BY g.nom");
    $groupes = $stmt->fetchAll();
} catch (Throwable $e) {
    $tableError = 'Table des groupes introuvable. Veuillez contacter l\'administrateur.';
}

$pageTitle = 'Groupes';
$pageSubtitle = 'Gérer les groupes de vendeurs';
$activePage = 'groupes';
require __DIR__ . '/includes/header.php';
?>

<?php if ($tableError): ?>
  <div class="alert alert-error" style="margin-bottom:16px;"><?= e($tableError) ?></div>
<?php endif; ?>

<div class="card mb-16">
  <div class="card-header">
    <h2>Nouveau groupe</h2>
  </div>
  <div class="card-body">
    <?php if ($tableError): ?>
      <p class="help-text">La table est manquante. Veuillez contacter l'administrateur pour la créer.</p>
    <?php else: ?>
    <form action="<?= e(APP_URL) ?>/actions/groupe_save.php" method="post" novalidate>
      <?= csrf_field() ?>
      <div class="form-grid">
        <div class="form-group">
          <label for="groupe-nom">Nom du groupe <span class="req">*</span></label>
          <input type="text" id="groupe-nom" name="nom" maxlength="120" required>
        </div>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn btn-primary">Ajouter le groupe</button>
      </div>
    </form>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <div class="card-header"><h2>Groupes existants</h2></div>
  <div class="table-wrap">
    <?php if (!$groupes): ?>
      <div class="empty-state">
        <div class="ico">&#128101;</div>
        <p>Aucun groupe enregistré.</p>
      </div>
    <?php else: ?>
    <table class="data-table">
      <thead>
        <tr>
          <th>Nom</th>
          <th class="text-center">Vendeurs</th>
          <th>Créé le</th>
          <th class="text-center">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($groupes as $g): ?>
        <tr id="groupe-row-<?= (int) $g['id'] ?>">
          <td><strong><?= e($g['nom']) ?></strong></td>
          <td class="text-center"><?= (int) $g['nb_vendeurs'] ?></td>
          <td><?= format_date($g['created_at']) ?></td>
          <td class="text-center">
            <span class="row-actions">
            <button type="button" class="btn btn-outline btn-sm btn-icon-action" data-groupe-edit data-id="<?= (int) $g['id'] ?>" data-nom="<?= e($g['nom']) ?>" title="Modifier" aria-label="Modifier"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"/></svg></button>
            <form action="<?= e(APP_URL) ?>/actions/groupe_delete.php" method="post" data-confirm="Supprimer le groupe <?= e($g['nom']) ?> ? Les vendeurs associés ne seront pas supprimés." style="display:inline;">
              <?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= (int) $g['id'] ?>">
              <button type="submit" class="btn btn-danger btn-sm btn-icon-action" title="Supprimer" aria-label="Supprimer"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg></button>
            </form>
            </span>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
<div id="groupe-edit-modal" class="confirm-modal" style="display:none;" aria-hidden="true">
  <div class="confirm-dialog" role="dialog" aria-modal="true" aria-labelledby="groupe-edit-title">
    <h2 id="groupe-edit-title">Modifier le groupe</h2>
    <form id="groupe-edit-form" action="<?= e(APP_URL) ?>/actions/groupe_edit.php" method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="id" id="groupe-edit-id">
      <div class="form-group" style="margin-bottom:16px;">
        <label for="groupe-edit-name">Nom du groupe</label>
        <input type="text" id="groupe-edit-name" name="nom" maxlength="120" required>
      </div>
      <div class="confirm-actions">
        <button type="button" class="btn btn-outline" data-groupe-close>Annuler</button>
        <button type="submit" class="btn btn-primary">Enregistrer</button>
      </div>
    </form>
  </div>
</div>
