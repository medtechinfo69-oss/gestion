<?php
/**
 * Logique de l'API du chat, factorisée pour deux transports :
 *  1. actions/chat_api.php (endpoint AJAX classique) ;
 *  2. LA PAGE COURANTE via ?chat_api=... (transport de secours : certains
 *     hébergeurs gratuits filtrent les requêtes AJAX vers le dossier actions/,
 *     alors que les requêtes vers la page elle-même passent toujours).
 * Sécurité : tous les rôles connectés (admin / superviseur / vendeur / rh),
 * CSRF sur l'envoi, anti-spam côté serveur, validation de l'existence du
 * correspondant. Les paires autorisées sont définies UNE FOIS dans
 * includes/chat.php (chat_pair_allowed) : admin <-> tout le monde et
 * vendeur <-> superviseur. Toute autre paire est refusée ici (403).
 */
if (!defined('APP_INIT')) {
    http_response_code(403);
    exit('Accès direct interdit.');
}

// Le rôle connecté est vérifié par can_chat_role() (défini dans chat.php,
// toujours chargé via init.php) : une seule règle pour le widget et l'API.

function chat_api_handle(PDO $db, string $action): void
{
    // Garde-fou JSON : jette tout output parasite (BOM, warnings en dev)
    // et coupe l'affichage des erreurs pour garantir une réponse 100 % JSON.
    while (ob_get_level() > 0) { @ob_end_clean(); }
    @ini_set('display_errors', '0');
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }

    if (!can_chat_role()) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Accès refusé.']);
        return;
    }

    $me = current_user();
    $meId = (int) $me['id'];
    $meRole = (string) ($me['role'] ?? '');
    $now = time();
    $schemaCheckedAt = (int) ($_SESSION['chat_schema_checked_at'] ?? 0);
    if ($schemaCheckedAt < $now - 300) {
        $chatSchemaReady = chat_tables_ensure($db);
        $userSchemaReady = users_schema_ensure($db); // répare un éventuel ancien schéma de users
        if ($chatSchemaReady && $userSchemaReady) {
            $_SESSION['chat_schema_checked_at'] = $now;
        }
    }
    if (($action === 'groups' || str_starts_with($action, 'group_'))
        && (int) ($_SESSION['chat_group_schema_checked_at'] ?? 0) < $now - 300
        && chat_group_tables_ensure($db)) {
        $_SESSION['chat_group_schema_checked_at'] = $now;
    }
    chat_touch_presence($db, $meId);
    $meIsAdmin = is_admin();
    // GET polling must not hold PHP's per-session lock while queries run.
    // Keep POST sessions open because chat_can_send() updates the anti-spam state.
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' && session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    chat_maybe_purge($db); // purge des messages > 2 ans (1 fois sur ~200 appels)

    switch ($action) {
        case 'status':
            $previews = chat_unread_previews($db, $meId);
            $contacts = [];
            foreach (chat_get_contacts($db, $meId, $meRole) as $c) {
                $contacts[] = [
                    'id' => (int) $c['id'],
                    'username' => $c['username'],
                    'name' => $c['nom_complet'] ?: $c['username'],
                    'role' => $c['role'],
                    'online' => (bool) $c['is_online'],
                    'unread' => (int) $c['unread'],
                    // Aperçu du dernier message non lu (popup notification).
                    'preview' => isset($previews[(int) $c['id']]) ? $previews[(int) $c['id']]['text'] : '',
                ];
            }
            $payload = ['ok' => true, 'me' => $meId, 'contacts' => $contacts];
            if ($meIsAdmin) {
                $payload['diag'] = chat_status_diag($db, $meId);
            }
            echo json_encode($payload);
            break;

        case 'messages':
            $peerId = (int) ($_GET['peer'] ?? 0);
            $afterId = (int) ($_GET['after'] ?? 0);
            if ($peerId <= 0) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'Correspondant invalide.']);
                break;
            }
            if (!chat_peer_allowed($db, $peerId, $meId, $meRole)) {
                log_security_event('CHAT_ACCESS_DENIED', "user {$meId} -> peer {$peerId}");
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => 'Conversation non autorisée.']);
                break;
            }
            $messages = chat_fetch_messages($db, $meId, $peerId, $afterId);
            $hasUnreadIncoming = $afterId === 0;
            foreach ($messages as $message) {
                if (!$message['mine'] && $message['unread']) {
                    $hasUnreadIncoming = true;
                    break;
                }
            }
            if ($hasUnreadIncoming) {
                chat_mark_read($db, $meId, $peerId);
                foreach ($messages as &$message) {
                    if (!$message['mine']) {
                        $message['unread'] = false;
                    }
                }
                unset($message);
            }
            echo json_encode([
                'ok' => true,
                'messages' => $messages,
                // Double coche bleue : jusqu'à quel ID mes messages ont été lus
                'receipt' => chat_read_receipt($db, $meId, $peerId),
            ]);
            break;

        case 'send':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify()) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => 'Jeton de sécurité invalide.']);
                break;
            }
            $peerId = (int) ($_POST['peer_id'] ?? 0);
            $text = trim((string) ($_POST['message'] ?? ''));
            if ($peerId <= 0 || $text === '') {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'Message vide ou correspondant invalide.']);
                break;
            }
            if (!chat_peer_allowed($db, $peerId, $meId, $meRole)) {
                log_security_event('CHAT_ACCESS_DENIED', "send {$meId} -> {$peerId}");
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => 'Conversation non autorisée (vous pouvez écrire à l\'administrateur, et à un superviseur si vous êtes vendeur).']);
                break;
            }
            // Vérifie / répare le schéma de la table chat_messages avant l'insertion.
            // Sur certains hébergeurs, CREATE TABLE IF NOT EXISTS ne corrige pas
            // une table existante avec un mauvais schéma (ex: colonne id sans
            // AUTO_INCREMENT), ce qui fait échouer l'INSERT → lastInsertId() = 0.
            if ((int) ($_SESSION['chat_message_schema_checked_at'] ?? 0) < $now - 300
                && chat_messages_schema_ensure($db)) {
                $_SESSION['chat_message_schema_checked_at'] = $now;
            }

            $id = chat_send_message($db, $meId, $peerId, $text);
            if ($id === -1) {
                http_response_code(429);
                echo json_encode(['ok' => false, 'error' => 'Trop rapide, patientez un instant.']);
                break;
            }
            if ($id === 0) {
                // L'insertion a échoué en base — on renvoie un message clair
                // au lieu du "Erreur d'envoi." générique côté client.
                echo json_encode([
                    'ok' => false,
                    'error' => "Impossible d'enregistrer le message. Veuillez réessayer. Si le problème persiste, contactez l'administrateur (vérifiez que la table MySQL « chat_messages » existe et possède une clé primaire AUTO_INCREMENT).",
                ]);
                break;
            }
            echo json_encode(['ok' => true, 'id' => $id]);
            break;

        // ---------- GROUPES DE DISCUSSION (admin = créateur / pivot) ----------

        case 'groups':
            $groups = [];
            foreach (chat_group_list($db, $meId) as $g) {
                $groups[] = [
                    'id'      => (int) $g['id'],
                    'nom'     => (string) $g['nom'],
                    'unread'  => (int) $g['unread'],
                    'members' => (int) $g['members'],
                ];
            }
            echo json_encode(['ok' => true, 'groups' => $groups]);
            break;

        case 'group_messages':
            $gid = (int) ($_GET['group'] ?? 0);
            $afterId = (int) ($_GET['after'] ?? 0);
            if ($gid <= 0) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'Groupe invalide.']);
                break;
            }
            $g = chat_group_get($db, $gid, $meId);
            if ($g === null) {
                log_security_event('CHAT_GROUP_ACCESS_DENIED', "user {$meId} -> group {$gid}");
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => 'Groupe non autorisé.']);
                break;
            }
            $messages = chat_group_fetch_messages($db, $gid, $meId, $afterId);
            if ($afterId === 0 || $messages) {
                chat_group_mark_read($db, $gid, $meId);
            }
            echo json_encode([
                'ok'       => true,
                'group'    => $g,
                'messages' => $messages,
            ]);
            break;

        case 'group_send':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify()) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => 'Jeton de sécurité invalide.']);
                break;
            }
            $gid = (int) ($_POST['group_id'] ?? 0);
            $text = trim((string) ($_POST['message'] ?? ''));
            if ($gid <= 0 || $text === '') {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'Message vide ou groupe invalide.']);
                break;
            }
            if (!chat_group_is_member($db, $gid, $meId)) {
                log_security_event('CHAT_GROUP_ACCESS_DENIED', "send group {$gid} user {$meId}");
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => 'Groupe non autorisé.']);
                break;
            }
            $id = chat_group_send_message($db, $gid, $meId, $text);
            if ($id === -1) {
                http_response_code(429);
                echo json_encode(['ok' => false, 'error' => 'Trop rapide, patientez un instant.']);
                break;
            }
            if ($id === 0) {
                echo json_encode(['ok' => false, 'error' => "Impossible d'enregistrer le message. Veuillez réessayer."]);
                break;
            }
            echo json_encode(['ok' => true, 'id' => $id]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Action inconnue.']);
    }
}
