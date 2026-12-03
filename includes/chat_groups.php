<?php
/**
 * GROUPES DE DISCUSSION (chat de groupe style WhatsApp).
 *
 * Règles métier :
 *  - SEUL l'administrateur crée un groupe et choisit ses membres un par un
 *    parmi les comptes VENDEURS et SUPERVISEURS actifs (le rôle « rh » est
 *    exclu de la sélection, l'admin reste le pivot de chaque groupe) ;
 *  - l'administrateur est TOUJOURS membre du groupe qu'il crée ;
 *  - chaque membre sélectionné voit TOUTE la conversation du groupe
 *    (comme un groupe WhatsApp) — aucun message n'est envoyé « en copie »
 *    à un destinataire hors groupe ;
 *  - l'administrateur écrit dans le groupe ; les membres le lisent et le
 *    voient dans le même widget de chat, conversation « Groupe : <nom> ».
 *
 * Base de données (tables créées automatiquement) :
 *  - chat_groups        : id, nom, created_by, created_at ;
 *  - chat_group_members : id groupe + id utilisateur (PK composite) ;
 *  - chat_group_messages: id, group_id, sender_id, message (CHIFFRÉ
 *    AES-256-GCM via chat_encrypt/chat_decrypt), is_read par membre...
 *
 * LECTURE DES MESSAGES : un message de groupe est stocké UNE FOIS. La
 * sélection applique la règle : « je vois ce message si je suis membre du
 * groupe ». Les non-lus de chaque membre sont suivis par la table de lecture
 * chat_group_reads (dernier id de message vu par membre), ce qui évite de
 * dupliquer les messages par destinataire (groupe de 20 = 1 ligne, pas 20).
 */

if (!defined('APP_INIT')) {
    http_response_code(403);
    exit('Accès direct interdit.');
}

/** Crée les tables des groupes si nécessaires. Retourne true si OK. */
function chat_group_tables_ensure(PDO $db): bool
{
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS chat_groups (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            nom VARCHAR(120) NOT NULL,
            created_by INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_nom (nom),
            INDEX idx_creator (created_by)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->exec("CREATE TABLE IF NOT EXISTS chat_group_members (
            group_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            added_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (group_id, user_id),
            INDEX idx_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->exec("CREATE TABLE IF NOT EXISTS chat_group_messages (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            group_id INT UNSIGNED NOT NULL,
            sender_id INT UNSIGNED NOT NULL,
            message TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_group (group_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->exec("CREATE TABLE IF NOT EXISTS chat_group_reads (
            group_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            last_read_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (group_id, user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        return true;
    } catch (Throwable $e) {
        error_log('chat_group_tables_ensure: ' . $e->getMessage());
        return false;
    }
}

/** Listes des groupes dont je suis membre (+ nombre de messages non lus). */
function chat_group_list(PDO $db, int $meId): array
{
    $load = function () use ($db, $meId) {
        $stmt = $db->prepare(
            "SELECT g.id, g.nom,
                    (SELECT COALESCE(MAX(m.id), 0) FROM chat_group_messages m WHERE m.group_id = g.id) AS last_msg_id,
                    (SELECT COUNT(*) FROM chat_group_messages m
                       WHERE m.group_id = g.id AND m.id > COALESCE(r.last_read_id, 0)) AS unread,
                    (SELECT COUNT(*) FROM chat_group_members mm WHERE mm.group_id = g.id) AS members
               FROM chat_groups g
               JOIN chat_group_members mem ON mem.group_id = g.id AND mem.user_id = :me
               LEFT JOIN chat_group_reads r ON r.group_id = g.id AND r.user_id = :me2
              ORDER BY last_msg_id DESC"
        );
        $stmt->execute(['me' => $meId, 'me2' => $meId]);
        return $stmt->fetchAll();
    };
    try {
        return $load();
    } catch (Throwable $e) {
        error_log('chat_group_list: ' . $e->getMessage());
        chat_group_tables_ensure($db);
        try {
            return $load();
        } catch (Throwable $e2) {
            error_log('chat_group_list(retry): ' . $e2->getMessage());
            return [];
        }
    }
}

/** Vrai si je suis membre du groupe $groupId (et que le groupe existe). */
function chat_group_is_member(PDO $db, int $groupId, int $userId): bool
{
    if ($groupId <= 0 || $userId <= 0) {
        return false;
    }
    static $cache = [];
    $key = $groupId . ':' . $userId;
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    try {
        $stmt = $db->prepare(
            'SELECT COUNT(*) FROM chat_group_members
              WHERE group_id = :g AND user_id = :u'
        );
        $stmt->execute(['g' => $groupId, 'u' => $userId]);
        $cache[$key] = (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        error_log('chat_group_is_member: ' . $e->getMessage());
        $cache[$key] = false;
    }
    return $cache[$key];
}

/** Info d'un groupe (id, nom) ou null si inexistant / non membre. */
function chat_group_get(PDO $db, int $groupId, int $meId): ?array
{
    if (!chat_group_is_member($db, $groupId, $meId)) {
        return null;
    }
    try {
        $stmt = $db->prepare('SELECT id, nom FROM chat_groups WHERE id = :id');
        $stmt->execute(['id' => $groupId]);
        $row = $stmt->fetch();
        return $row === false ? null : ['id' => (int) $row['id'], 'nom' => (string) $row['nom']];
    } catch (Throwable $e) {
        error_log('chat_group_get: ' . $e->getMessage());
        return null;
    }
}

/** Messages du groupe (déchiffrés), avec nom de l'auteur. $afterId pour le polling. */
function chat_group_fetch_messages(PDO $db, int $groupId, int $meId, int $afterId = 0): array
{
    if (!chat_group_is_member($db, $groupId, $meId)) {
        return []; // non membre : AUCUN message (même en forgeant la requête)
    }
    $load = function () use ($db, $groupId, $afterId) {
        if ($afterId > 0) {
            $stmt = $db->prepare(
                "SELECT m.id, m.sender_id, m.message, m.created_at,
                        COALESCE(u.nom_complet, u.username, '') AS author
                   FROM chat_group_messages m
                   LEFT JOIN users u ON u.id = m.sender_id
                  WHERE m.group_id = :g AND m.id > :after
                  ORDER BY m.id ASC
                  LIMIT 200"
            );
            $stmt->execute(['g' => $groupId, 'after' => $afterId]);
        } else {
            $stmt = $db->prepare(
                "SELECT m.id, m.sender_id, m.message, m.created_at,
                        COALESCE(u.nom_complet, u.username, '') AS author
                   FROM chat_group_messages m
                   LEFT JOIN users u ON u.id = m.sender_id
                  WHERE m.group_id = :g
                  ORDER BY m.id DESC
                  LIMIT 200"
            );
            $stmt->execute(['g' => $groupId]);
        }
        return $stmt->fetchAll();
    };
    try {
        $rows = $load();
    } catch (Throwable $e) {
        error_log('chat_group_fetch_messages: ' . $e->getMessage());
        chat_group_tables_ensure($db);
        try {
            $rows = $load();
        } catch (Throwable $e2) {
            error_log('chat_group_fetch_messages(retry): ' . $e2->getMessage());
            return [];
        }
    }
    if ($afterId === 0) {
        $rows = array_reverse($rows);
    }
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'id'     => (int) $r['id'],
            'mine'   => (int) $r['sender_id'] === $meId,
            'author' => (string) $r['author'],
            'text'   => chat_decrypt((string) $r['message']),
            'time'   => chat_format_time($db, (string) ($r['created_at'] ?? '')),
        ];
    }
    return $out;
}

/** Insère un message dans un groupe (l'auteur DOIT être membre). Retourne l'id ou 0. */
function chat_group_send_message(PDO $db, int $groupId, int $senderId, string $message): int
{
    $message = trim($message);
    if ($message === '' || !chat_group_is_member($db, $groupId, $senderId)) {
        return 0;
    }
    if (!chat_can_send($senderId)) {
        return -1; // anti-spam
    }
    $stored = chat_encrypt(mb_substr($message, 0, CHAT_MAX_LENGTH));
    $insert = function () use ($db, $groupId, $senderId, $stored) {
        $stmt = $db->prepare(
            'INSERT INTO chat_group_messages (group_id, sender_id, message) VALUES (:g, :s, :m)'
        );
        $stmt->execute(['g' => $groupId, 's' => $senderId, 'm' => $stored]);
        return (int) $db->lastInsertId();
    };
    try {
        return $insert();
    } catch (Throwable $e) {
        error_log('chat_group_send_message: ' . $e->getMessage());
        chat_group_tables_ensure($db);
        try {
            return $insert();
        } catch (Throwable $e2) {
            error_log('chat_group_send_message(retry): ' . $e2->getMessage());
            return 0;
        }
    }
}

/** Marque tout le groupe comme lu pour $userId (last_read_id = dernier message). */
function chat_group_mark_read(PDO $db, int $groupId, int $userId): void
{
    try {
        $stmt = $db->prepare(
            'INSERT INTO chat_group_reads (group_id, user_id, last_read_id)
             SELECT :g, :u, COALESCE(MAX(id), 0) FROM chat_group_messages WHERE group_id = :g2
             ON DUPLICATE KEY UPDATE last_read_id = VALUES(last_read_id)'
        );
        $stmt->execute(['g' => $groupId, 'u' => $userId, 'g2' => $groupId]);
    } catch (Throwable $e) {
        error_log('chat_group_mark_read: ' . $e->getMessage());
    }
}

/** Membres d'un groupe (id, nom, rôle). Utilisé par le widget et la page admin. */
function chat_group_members(PDO $db, int $groupId): array
{
    try {
        $stmt = $db->prepare(
            "SELECT u.id, u.username, COALESCE(u.nom_complet, u.username) AS nom, u.role
               FROM chat_group_members gm
               JOIN users u ON u.id = gm.user_id
              WHERE gm.group_id = :g AND u.is_active = 1
              ORDER BY u.nom_complet"
        );
        $stmt->execute(['g' => $groupId]);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log('chat_group_members: ' . $e->getMessage());
        return [];
    }
}

/* ------------------------------------------------------------------
   FONCTIONS ADMIN (création / gestion des groupes)
   ------------------------------------------------------------------ */

/** Comptes sélectionnables comme membres : vendeurs et superviseurs actifs. */
function chat_group_candidates(PDO $db): array
{
    try {
        $stmt = $db->query(
            "SELECT id, username, COALESCE(nom_complet, username) AS nom, role
               FROM users
              WHERE is_active = 1 AND role IN ('vendeur','superviseur')
              ORDER BY role, nom"
        );
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log('chat_group_candidates: ' . $e->getMessage());
        return [];
    }
}

/** Crée un groupe (admin). $memberIds = ids choisis un par un côté interface. */
function chat_group_create(PDO $db, int $adminId, string $nom, array $memberIds): int
{
    $nom = trim(mb_substr($nom, 0, 120));
    if ($nom === '') {
        return 0;
    }
    try {
        $db->beginTransaction();
        $stmt = $db->prepare('INSERT INTO chat_groups (nom, created_by) VALUES (:n, :a)');
        $stmt->execute(['n' => $nom, 'a' => $adminId]);
        $gid = (int) $db->lastInsertId();

        $ins = $db->prepare(
            'INSERT IGNORE INTO chat_group_members (group_id, user_id) VALUES (:g, :u)'
        );
        // L'admin est TOUJOURS membre (pivot du groupe).
        $ins->execute(['g' => $gid, 'u' => $adminId]);
        // Filtrage STRICT côté serveur : seuls vendeurs / superviseurs actifs.
        foreach ($memberIds as $uid) {
            $uid = (int) $uid;
            if ($uid <= 0 || $uid === $adminId) {
                continue;
            }
            $chk = $db->prepare(
                "SELECT COUNT(*) FROM users WHERE id = :id AND is_active = 1 AND role IN ('vendeur','superviseur')"
            );
            $chk->execute(['id' => $uid]);
            if ((int) $chk->fetchColumn() > 0) {
                $ins->execute(['g' => $gid, 'u' => $uid]);
            }
        }
        $db->commit();
        return $gid;
    } catch (Throwable $e) {
        error_log('chat_group_create: ' . $e->getMessage());
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return 0;
    }
}

/** Ajoute un membre à un groupe existant (admin). true si ajouté. */
function chat_group_add_member(PDO $db, int $groupId, int $userId): bool
{
    if ($groupId <= 0 || $userId <= 0) {
        return false;
    }
    try {
        $chk = $db->prepare(
            "SELECT COUNT(*) FROM users WHERE id = :id AND is_active = 1 AND role IN ('vendeur','superviseur')"
        );
        $chk->execute(['id' => $userId]);
        if ((int) $chk->fetchColumn() === 0) {
            return false; // rôle non autorisé / compte inactif
        }
        $stmt = $db->prepare('INSERT IGNORE INTO chat_group_members (group_id, user_id) VALUES (:g, :u)');
        $stmt->execute(['g' => $groupId, 'u' => $userId]);
        return true;
    } catch (Throwable $e) {
        error_log('chat_group_add_member: ' . $e->getMessage());
        return false;
    }
}

/** Retire un membre d'un groupe (admin). */
function chat_group_remove_member(PDO $db, int $groupId, int $userId): bool
{
    try {
        $stmt = $db->prepare(
            'DELETE FROM chat_group_members WHERE group_id = :g AND user_id = :u'
        );
        $stmt->execute(['g' => $groupId, 'u' => $userId]);
        return $stmt->rowCount() > 0;
    } catch (Throwable $e) {
        error_log('chat_group_remove_member: ' . $e->getMessage());
        return false;
    }
}

/** Supprime un groupe et tout son contenu (admin). */
function chat_group_delete(PDO $db, int $groupId): bool
{
    try {
        $db->beginTransaction();
        foreach (['chat_group_members', 'chat_group_messages', 'chat_group_reads'] as $t) {
            $db->prepare("DELETE FROM {$t} WHERE group_id = :g")->execute(['g' => $groupId]);
        }
        $db->prepare('DELETE FROM chat_groups WHERE id = :g')->execute(['g' => $groupId]);
        $db->commit();
        return true;
    } catch (Throwable $e) {
        error_log('chat_group_delete: ' . $e->getMessage());
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return false;
    }
}
