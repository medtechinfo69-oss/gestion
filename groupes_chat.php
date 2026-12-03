<?php
/**
 * GESTION DES GROUPES DE CHAT (administrateur uniquement).
 *
 * L'admin crée un groupe, y ajoute des membres UN PAR UN (choisis parmi les
 * comptes Vendeurs et Superviseurs actifs), peut en retirer ou supprimer le
 * groupe. Chaque membre sélectionné voit toute la conversation du groupe dans
 * le widget de chat (onglet « Groupes »), comme un groupe WhatsApp.
 */
require_once __DIR__ . '/includes/init.php';
require_login();
if (!is_admin()) {
  http_response_code(403);
  exit('Accès réservé à l\'administrateur.');
}

// ---- Actions POST : créer / ajouter un membre / retirer / supprimer ----
$adminId = (int) current_user()['id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_verify()) {
    set_flash('error', 'Jeton de sécurité invalide, réessayez.');
    header('Location: ' . APP_URL . '/groupes_chat.php');
    exit;
  }
  $action = (string) ($_POST['action'] ?? '');

  if ($action === 'create') {
    $nom = trim((string) ($_POST['nom'] ?? ''));
    // Membres choisis UN PAR UN : chaque ligne « membre ajouté » est un
    // champ hidden du formulaire dynamique (member_ids[]).
    $ids = array_map('intval', (array) ($_POST['member_ids'] ?? []));
    if ($nom === '') {
      set_flash('error', 'Le nom du groupe est obligatoire.');
    } else {
      $gid = chat_group_create($db, (int) current_user()['id'], $nom, $ids);
      if ($gid > 0) {
        set_flash('success', 'Groupe « ' . $nom . ' » créé avec ' . (count($ids) + 1) . ' membre(s) (vous inclus).');
      } else {
        set_flash('error', 'Ce nom de groupe existe déjà ou la création a échoué.');
      }
    }
    header('Location: ' . APP_URL . '/groupes_chat.php');
    exit;
  }

  if ($action === 'add_member') {
    $gid = (int) ($_POST['group_id'] ?? 0);
    $uid = (int) ($_POST['user_id'] ?? 0);
    if ($gid > 0 && $uid > 0 && chat_group_add_member($db, $gid, $uid)) {
      set_flash('success', 'Membre ajouté au groupe.');
    } else {
      set_flash('error', 'Ajout impossible (compte inactif ou rôle non autorisé : Vendeur / Superviseur uniquement).');
    }
    header('Location: ' . APP_URL . '/groupes_chat.php');
    exit;
  }

  if ($action === 'remove_member') {
    $gid = (int) ($_POST['group_id'] ?? 0);
    $uid = (int) ($_POST['user_id'] ?? 0);
    if ($uid === $adminId) {
      // Protection : l'administrateur reste toujours membre de ses groupes.
      set_flash('error', 'L\'administrateur ne peut pas être retiré de son groupe.');
    } elseif ($gid > 0 && $uid > 0 && chat_group_remove_member($db, $gid, $uid)) {
      set_flash('success', 'Membre retiré du groupe.');
    } else {
      set_flash('error', 'Retrait impossible.');
    }
    header('Location: ' . APP_URL . '/groupes_chat.php');
    exit;
  }

  if ($action === 'delete_group') {
    $gid = (int) ($_POST['group_id'] ?? 0);
    if ($gid > 0 && chat_group_delete($db, $gid)) {
      set_flash('success', 'Groupe supprimé (messages inclus).');
    } else {
      set_flash('error', 'Suppression impossible.');
    }
    header('Location: ' . APP_URL . '/groupes_chat.php');
    exit;
  }
}

chat_group_tables_ensure($db);
$candidates = chat_group_candidates($db);
$groups = [];
try {
  $groups = $db->query('SELECT id, nom, created_at FROM chat_groups ORDER BY created_at DESC')->fetchAll();
} catch (Throwable $e) {
  $groups = [];
}
$membersByGroup = [];
foreach ($groups as $g) {
  $membersByGroup[(int) $g['id']] = chat_group_members($db, (int) $g['id']);
}

$pageTitle = 'Groupes de discussion';
$pageSubtitle = 'Créer un groupe de chat et ajouter les membres un par un (Vendeurs et Superviseurs)';
$activePage = 'groupes_chat';
require __DIR__ . '/includes/header.php';
?>

<style>
  /* Espacement géré par la carte native (.card > .card-header + .card-body)
     pour que la page respire exactement comme les autres écrans de l'appli. */
  .gc-cards { display: flex; flex-direction: column; gap: 22px; }

  .gc-help { margin: 0 0 12px; color: var(--color-ink-soft); font-size: .86rem; }

  .gc-name-row { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; }
  .gc-name-row input { flex: 1 1 280px; min-width: 0; }

  .gc-picker-list {
    max-height: 300px;
    overflow-y: auto;
    border: 1px solid var(--color-line);
    border-radius: var(--radius-sm);
    margin-top: 12px;
    background: var(--color-surface);
  }

  .gc-picker-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 14px;
    border-bottom: 1px solid var(--color-line);
    cursor: pointer;
    transition: background .12s ease;
  }
  .gc-picker-item:last-child { border-bottom: 0; }
  .gc-picker-item:hover { background: var(--color-surface-alt); }
  .gc-picker-item.selected { background: var(--color-accent-bg); }
  .gc-picker-item input { flex: none; width: 16px; height: 16px; }
  .gc-picker-item .gc-picker-name { flex: 1; min-width: 0; font-size: .9rem; }

  .gc-role {
    flex: none;
    font-size: .72rem;
    font-weight: 600;
    padding: 2px 10px;
    border-radius: 12px;
    white-space: nowrap;
  }
  .gc-role-vendeur { background: #E3F0E3; color: var(--color-complet); }
  .gc-role-superviseur { background: var(--color-accent-bg); color: var(--color-accent-dark); }

  .gc-form-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 18px; }

  .gc-group-card {
    border: 1px solid var(--color-line);
    border-radius: var(--radius-sm);
    padding: 18px;
    margin-bottom: 16px;
    background: var(--color-surface);
  }
  .gc-group-card:last-child { margin-bottom: 0; }

  .gc-group-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
  }

  .gc-group-name { font-weight: 700; font-size: 1.02rem; color: var(--color-ink); }

  .gc-members {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin: 14px 0;
  }

  .gc-member {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    background: var(--color-surface-alt);
    border: 1px solid var(--color-line);
    border-radius: 20px;
    padding: 4px 6px 4px 12px;
    font-size: .83rem;
  }
  .gc-member form { display: inline-flex; }
  .gc-member button {
    border: none;
    background: none;
    color: var(--color-ink-faint);
    cursor: pointer;
    font-size: 1rem;
    line-height: 1;
    padding: 0 4px;
    border-radius: 50%;
  }
  .gc-member button:hover { color: var(--color-danger); background: var(--color-annule-bg); }

  .gc-add-row {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
    padding-top: 14px;
    border-top: 1px solid var(--color-line);
  }
  .gc-add-row select { flex: 1 1 240px; min-width: 0; width: auto; }

  .gc-empty { color: var(--color-ink-faint); font-size: .88rem; padding: 14px; margin: 0; }

  @media (max-width: 640px) {
    .gc-form-actions { justify-content: stretch; }
    .gc-form-actions .btn { flex: 1; justify-content: center; }
  }
</style>

<div class="gc-cards">

<div class="card">
  <div class="card-header">
    <h2>Créer un groupe de discussion</h2>
  </div>
  <div class="card-body">
    <form method="post" id="gcCreateForm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="gc-name-row">
        <input type="text" name="nom" placeholder="Nom du groupe (ex. Équipe Paris)" required maxlength="120">
      </div>
      <p class="gc-help">Cliquez sur les comptes à ajouter — un par un. Vous êtes inclus d'office comme administrateur. Vendeurs et Superviseurs actifs uniquement.</p>
      <div class="gc-picker-list" id="gcPicker">
      <?php if (!$candidates): ?>
        <div class="gc-empty">Aucun vendeur ni superviseur actif. Créez d'abord des comptes (pages « Vendeurs » / « Superviseurs »).</div>
      <?php else: ?>
        <?php foreach ($candidates as $c): ?>
          <label class="gc-picker-item">
            <input type="checkbox" name="member_ids[]" value="<?= (int) $c['id'] ?>">
            <span class="gc-picker-name"><?= e($c['nom']) ?></span>
            <span class="gc-role gc-role-<?= e((string) $c['role']) ?>"><?= e(role_label((string) $c['role'])) ?></span>
          </label>
        <?php endforeach; ?>
      <?php endif; ?>
      </div>
      <div class="gc-form-actions">
        <button type="submit" class="btn btn-primary">Créer le groupe</button>
      </div>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <h2>Groupes existants</h2>
  </div>
  <div class="card-body">
  <?php if (!$groups): ?>
    <div class="empty-state">
      <p>Aucun groupe pour le moment.</p>
    </div>
  <?php else: ?>
    <?php foreach ($groups as $g):
      $gid = (int) $g['id'];
      $mbrs = $membersByGroup[$gid] ?? [];
      $memberIds = array_map(fn($m) => (int) $m['id'], $mbrs); ?>
      <div class="gc-group-card">
        <div class="gc-group-head">
          <div class="gc-group-name">&#128101; <?= e($g['nom']) ?></div>
          <form method="post" onsubmit="return confirm('Supprimer ce groupe et tous ses messages ?');">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_group">
            <input type="hidden" name="group_id" value="<?= $gid ?>">
            <button type="submit" class="btn btn-danger btn-sm">Supprimer</button>
          </form>
        </div>
        <div class="gc-members">
          <?php foreach ($mbrs as $m): ?>
            <span class="gc-member">
              <?= e($m['nom']) ?>
              <?php if ($m['nom'] !== role_label((string) $m['role'])): ?>
                <span class="gc-role gc-role-<?= e((string) $m['role']) ?>"><?= e(role_label((string) $m['role'])) ?></span>
              <?php endif; ?>
              <?php if ((int) $m['id'] !== $adminId): ?>
              <form method="post" onsubmit="return confirm('Retirer ce membre du groupe ?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="remove_member">
                <input type="hidden" name="group_id" value="<?= $gid ?>">
                <input type="hidden" name="user_id" value="<?= (int) $m['id'] ?>">
                <button type="submit" title="Retirer du groupe">&times;</button>
              </form>
              <?php endif; ?>
            </span>
          <?php endforeach; ?>
          <?php if (!$mbrs): ?><span class="gc-empty" style="padding:0;">Aucun membre actif.</span><?php endif; ?>
        </div>
        <div class="gc-add-row">
          <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;width:100%;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_member">
            <input type="hidden" name="group_id" value="<?= $gid ?>">
            <select name="user_id" required>
              <option value="">— Ajouter un membre —</option>
              <?php foreach ($candidates as $c): ?>
                <?php $already = in_array((int) $c['id'], array_map(fn($m) => (int) $m['id'], $mbrs), true); ?>
                <?php if (!$already): ?>
                  <option value="<?= (int) $c['id'] ?>"><?= e($c['nom']) ?> (<?= e(role_label((string) $c['role'])) ?>)</option>
                <?php endif; ?>
              <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-sm btn-primary">Ajouter</button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
  </div>
</div>

</div>

<script>
  // Mise en évidence visuelle des membres cochés (un par un).
  document.querySelectorAll('#gcPicker .gc-picker-item input').forEach(function (cb) {
    cb.addEventListener('change', function () { cb.closest('.gc-picker-item').classList.toggle('selected', cb.checked); });
  });
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>