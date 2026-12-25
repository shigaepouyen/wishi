<?php
namespace App\Controllers;

use App\Utils\AdminAuth;
use App\Utils\Database;
use App\Utils\CurrencyUtils;
use App\Utils\LoginThrottle;
use App\Utils\Mailer;
use App\Utils\Security;
use App\Utils\UrlUtils;
use App\Utils\WithdrawnGifts;
use PDO;

class ItemController {

    private function normalizeComparableUrl(string $url): string {
        $url = UrlUtils::cleanAmazonUrl($url);
        $url = UrlUtils::cleanAliExpressUrl($url);
        return $url;
    }
    
    private function normalizeCategory(?string $category): string {
        if (!$category) return 'Divers';
        $category = trim($category);
        if (empty($category)) return 'Divers';
        // Capitaliser la première lettre
        return mb_convert_case($category, MB_CASE_TITLE, "UTF-8");
    }

    /**
     * Vérifie si une URL existe déjà dans une liste donnée.
     */
    public function isDuplicate(int $listId, string $url, ?int $excludeId = null): bool {
        if (empty($url)) return false;

        $normalizedUrl = $this->normalizeComparableUrl($url);
        $db = Database::getConnection();

        $query = "SELECT url FROM items WHERE list_id = ?";
        $params = [$listId];

        if ($excludeId) {
            $query .= " AND id != ?";
            $params[] = $excludeId;
        }

        $stmt = $db->prepare($query);
        $stmt->execute($params);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $existingUrl) {
            if ($this->normalizeComparableUrl((string)$existingUrl) === $normalizedUrl) {
                return true;
            }
        }

        return false;
    }

    public function save() {
        AdminAuth::start();

        $input = json_decode(file_get_contents('php://input'), true);

        if (!$input || !isset($input['title']) || !isset($input['list_id'])) {
            return json_encode(['error' => 'Données invalides']);
        }
        if ($error = AdminAuth::ensureListAccessJson((int)$input['list_id'])) return $error;

        $url = $input['url'] ?? '';
        if (!empty($url) && $this->isDuplicate((int)$input['list_id'], $url)) {
            return json_encode(['error' => 'Ce lien existe déjà dans ta liste.']);
        }

        $category = $this->normalizeCategory($input['category'] ?? null);

        try {
            $db = Database::getConnection();
            
            // On récupère la position min actuelle pour mettre le nouveau cadeau en tête de liste
            $posStmt = $db->prepare("SELECT MIN(position) FROM items WHERE list_id = ?");
            $posStmt->execute([$input['list_id']]);
            $minPos = (int)$posStmt->fetchColumn();

            $price = (float)($input['price'] ?? 0);
            $currency = $input['currency'] ?? 'EUR';
            $priceEur = CurrencyUtils::convertToEur($price, $currency);

            $stmt = $db->prepare("INSERT INTO items (
                list_id, title, description, image_url, url, price, currency, price_eur, priority, category, position
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

            $stmt->execute([
                $input['list_id'],
                $input['title'],
                $input['description'] ?? '',
                $input['image_url'] ?? '',
                $this->normalizeComparableUrl($input['url'] ?? ''),
                $price,
                $currency,
                $priceEur,
                (int)($input['priority'] ?? 1),
                $category,
                $minPos - 1
            ]);

            return json_encode(['success' => true, 'id' => $db->lastInsertId()]);

        } catch (\PDOException $e) {
            // Renvoie l'erreur proprement au JavaScript au lieu de faire un Fatal Error
            return json_encode(['error' => 'Erreur base de données : ' . $e->getMessage()]);
        }
    }

    public function markAsTaken() {
        $input = json_decode(file_get_contents('php://input'), true);

        $itemId = isset($input['item_id']) ? (int)$input['item_id'] : null;
        $name = Security::sanitizeName($input['name'] ?? null, 80, 'Anonyme');
        $rawEmail = trim((string)($input['email'] ?? ''));
        $email = Security::sanitizeOptionalEmail($rawEmail);

        if (!$itemId) {
            return json_encode(['error' => 'ID de l\'article manquant']);
        }

        // L'email est facultatif (le navigateur garde deja la trace du cadeau), mais s'il est saisi il doit etre valide.
        if ($rawEmail !== '' && $email === null) {
            return json_encode(['error' => 'Cet email ne semble pas valide. Corrige-le ou laisse la case vide.']);
        }

        try {
            $db = \App\Utils\Database::getConnection();
            $token = Security::ensureDonorToken();
            $stmt = $db->prepare("UPDATE items SET is_taken = 1, taken_by = ?, donor_email = ?, donor_token = ? WHERE id = ? AND is_taken = 0");
            $stmt->execute([$name, $email, $token, $itemId]);

            if ($stmt->rowCount() === 0) {
                return json_encode(['error' => 'Ce cadeau vient d\'être réservé par quelqu\'un d\'autre.']);
            }

            $stmt = $db->prepare("SELECT url FROM items WHERE id = ?");
            $stmt->execute([$itemId]);
            $url = (string)$stmt->fetchColumn();

            return json_encode([
                'success' => true,
                'shop_url' => $url !== '' ? $url : null,
                'shop_label' => $url !== '' ? UrlUtils::getDomainLabel($url) : null,
                'my_gifts_count' => $this->countMyGifts($token),
                'my_gifts_link' => self::myGiftsLink($token),
            ]);
        } catch (\PDOException $e) {
            return json_encode(['error' => 'Erreur base de données : ' . $e->getMessage()]);
        }
    }

    /** Lien personnel vers « Mes cadeaux », a garder pour les retrouver depuis un autre appareil. */
    public static function myGiftsLink(string $token): string {
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return ($https ? 'https' : 'http') . '://' . $host . '/mes-cadeaux?k=' . $token;
    }

    /**
     * Condition SQL « ce cadeau appartient a ce donateur » : reserve depuis ce navigateur,
     * ou avec un email verifie depuis ce navigateur (lien recu par email). Un email seulement
     * saisi en reservant ne donne acces a rien : il peut etre celui de quelqu'un d'autre.
     */
    private const DONOR_WHERE = "(
            i.donor_token = :token
            OR LOWER(i.donor_email) IN (SELECT email FROM donor_emails WHERE donor_token = :token)
        )";
    private const MY_GIFTS_WHERE = "i.is_taken = 1 AND " . self::DONOR_WHERE;

    /** Cadeau encore « a offrir » : pas marque offert, et liste pas cloturee par la personne gatee. */
    private const ACTIVE_GIFT_WHERE = "i.given_at IS NULL AND l.archived_at IS NULL";

    public function countMyGifts(?string $token): int {
        if (!Security::isValidDonorToken($token)) return 0;
        $db = \App\Utils\Database::getConnection();
        $stmt = $db->prepare("SELECT COUNT(*) FROM items i JOIN lists l ON i.list_id = l.id WHERE " . self::MY_GIFTS_WHERE . " AND " . self::ACTIVE_GIFT_WHERE);
        $stmt->execute(['token' => $token]);
        return (int)$stmt->fetchColumn();
    }

    /** Les cadeaux de ce donateur, toutes personnes et toutes listes confondues. */
    public function myGifts(?string $token): array {
        if (!Security::isValidDonorToken($token)) return [];
        $db = \App\Utils\Database::getConnection();
        $stmt = $db->prepare("
            SELECT i.id, i.title, i.image_url, i.url, i.price, i.currency, i.price_eur, i.given_at,
                   l.name AS list_name, l.archived_at AS list_archived_at, l.slug_public, l.slug_hub, l.hub_visible,
                   p.name AS owner_name, p.emoji AS owner_emoji, p.slug AS profile_slug, p.color
            FROM items i
            JOIN lists l ON i.list_id = l.id
            JOIN profiles p ON l.profile_id = p.id
            WHERE " . self::MY_GIFTS_WHERE . "
            ORDER BY p.name ASC, l.name ASC, i.id ASC
        ");
        $stmt->execute(['token' => $token]);
        return $stmt->fetchAll();
    }

    /** Cadeaux reserves par ce donateur, puis retires par la personne gatee. */
    public function withdrawnGifts(?string $token): array {
        if (!Security::isValidDonorToken($token)) return [];
        $db = \App\Utils\Database::getConnection();
        $stmt = $db->prepare("SELECT i.* FROM withdrawn_gifts i WHERE " . self::DONOR_WHERE . " ORDER BY i.id DESC");
        $stmt->execute(['token' => $token]);
        return $stmt->fetchAll();
    }

    /** « J'ai compris » : le donateur retire l'avertissement de sa page. */
    public function dismissWithdrawn() {
        $input = json_decode(file_get_contents('php://input'), true);
        $db = \App\Utils\Database::getConnection();
        $stmt = $db->prepare("DELETE FROM withdrawn_gifts WHERE id IN (
            SELECT i.id FROM withdrawn_gifts i WHERE i.id = :id AND " . self::DONOR_WHERE . ")");
        $stmt->execute(['id' => (int)($input['id'] ?? 0), 'token' => Security::getDonorToken() ?? '']);
        return json_encode(['success' => true]);
    }

    /** Le lien personnel ouvert sur un autre appareil : on rattache ce navigateur au meme donateur. */
    public function adoptDonorToken(?string $token): bool {
        if (!Security::isValidDonorToken($token)) return false;
        $db = \App\Utils\Database::getConnection();
        $stmt = $db->prepare("SELECT 1 FROM items i WHERE " . self::MY_GIFTS_WHERE . " LIMIT 1");
        $stmt->execute(['token' => $token]);
        if (!$stmt->fetchColumn()) return false;
        $this->switchDonorToken($token);
        return true;
    }

    /**
     * Rattache ce navigateur a un autre identifiant. Les cadeaux deja reserves depuis ce navigateur
     * suivent (fusion), pour ne pas disparaitre de sa page « Mes cadeaux ».
     */
    private function switchDonorToken(string $token): void {
        $current = Security::getDonorToken();
        if ($current !== null && $current !== $token) {
            $db = \App\Utils\Database::getConnection();
            foreach (['items', 'withdrawn_gifts'] as $table) {
                $db->prepare("UPDATE $table SET donor_token = ? WHERE donor_token = ?")->execute([$token, $current]);
            }
        }
        Security::setDonorCookie($token);
    }

    /**
     * « J'ai change de telephone » : envoie un lien a cet email s'il a servi a reserver.
     * La reponse est la meme dans tous les cas, pour ne pas dire qui a reserve quelque chose.
     */
    public function findGiftsByEmail() {
        $input = json_decode(file_get_contents('php://input'), true);
        $email = Security::sanitizeOptionalEmail($input['email'] ?? null);
        if ($email === null) {
            return json_encode(['error' => 'Indique l\'email utilisé au moment de réserver.']);
        }

        // Chaque demande compte : ni devinette d'emails, ni boite de reception inondee.
        if (LoginThrottle::secondsLocked(0, 'gifts') > 0) {
            return json_encode(['error' => 'Trop d\'essais. Réessaie dans quelques minutes.']);
        }
        LoginThrottle::registerFailure(0, 'gifts');

        $email = strtolower($email);
        $db = \App\Utils\Database::getConnection();
        $stmt = $db->prepare("SELECT 1 FROM items WHERE is_taken = 1 AND LOWER(donor_email) = :email
            UNION SELECT 1 FROM withdrawn_gifts WHERE LOWER(donor_email) = :email LIMIT 1");
        $stmt->execute(['email' => $email]);
        if ($stmt->fetchColumn()) {
            $link = bin2hex(random_bytes(16));
            $db->prepare("DELETE FROM gift_links WHERE expires_at < ?")->execute([time()]);
            $db->prepare("INSERT INTO gift_links (token_hash, email, expires_at) VALUES (?, ?, ?)")
                ->execute([hash('sha256', $link), $email, time() + 24 * 3600]);
            Mailer::send($email, 'Tes cadeaux sur Wishi',
                "Bonjour,\n\nVoici le lien pour retrouver les cadeaux que tu as réservés sur Wishi :\n"
                . Mailer::siteUrl() . '/mes-cadeaux?m=' . $link
                . "\n\nOuvre-le sur le téléphone ou l'ordinateur où tu veux les voir. Il fonctionne pendant 24 heures."
                . "\nGarde-le pour toi : il permet aussi d'annuler tes réservations.\n\n"
                . "Tu n'as rien demandé ? Ignore ce message.\n");
        }

        return json_encode(['success' => true]);
    }

    /** Lien recu par email : ce navigateur a prouve que l'email est bien le sien. */
    public function openEmailLink($link): bool {
        if (!is_string($link)) return false;
        $db = \App\Utils\Database::getConnection();
        $stmt = $db->prepare("SELECT email FROM gift_links WHERE token_hash = ? AND expires_at > ?");
        $stmt->execute([hash('sha256', $link), time()]);
        $email = $stmt->fetchColumn();
        if ($email === false) return false;
        $db->prepare("INSERT OR IGNORE INTO donor_emails (donor_token, email) VALUES (?, ?)")
            ->execute([Security::ensureDonorToken(), $email]);
        return true;
    }

    public function cancelReservation() {
        $input = json_decode(file_get_contents('php://input'), true);
        $itemId = isset($input['item_id']) ? (int)$input['item_id'] : null;

        if (!$itemId) {
            return json_encode(['error' => 'ID de l\'article manquant']);
        }

        try {
            $db = \App\Utils\Database::getConnection();

            // Seul le donateur (meme navigateur, ou navigateur rattache par un lien) peut annuler.
            $stmt = $db->prepare("SELECT (" . self::ACTIVE_GIFT_WHERE . ") AS active FROM items i JOIN lists l ON i.list_id = l.id WHERE i.id = :id AND " . self::MY_GIFTS_WHERE);
            $stmt->execute(['id' => $itemId, 'token' => Security::getDonorToken() ?? '']);
            $active = $stmt->fetchColumn();

            if ($active === false) {
                return json_encode(['error' => 'Ce cadeau n\'est pas (ou plus) réservé à ton nom.']);
            }
            if (!(int)$active) {
                return json_encode(['error' => 'Ce cadeau est déjà offert : il n\'est plus possible d\'annuler sa réservation.']);
            }

            $stmt = $db->prepare("UPDATE items SET is_taken = 0, taken_by = NULL, donor_email = NULL, donor_token = NULL WHERE id = ?");
            $stmt->execute([$itemId]);

            return json_encode(['success' => true]);
        } catch (\PDOException $e) {
            return json_encode(['error' => 'Erreur base de données : ' . $e->getMessage()]);
        }
    }

    /**
     * Le donateur marque un ou plusieurs de ses cadeaux comme offerts (ou revient en arriere) :
     * ils quittent « a offrir » pour l'archive de sa page « Mes cadeaux ».
     */
    public function markGiven() {
        $input = json_decode(file_get_contents('php://input'), true);
        $ids = $input['item_ids'] ?? (isset($input['item_id']) ? [$input['item_id']] : []);
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)$ids))));
        $given = !isset($input['given']) || (bool)$input['given'];

        if (!$ids) {
            return json_encode(['error' => 'Aucun cadeau indiqué']);
        }

        try {
            $db = \App\Utils\Database::getConnection();
            $owned = $db->prepare("SELECT i.id FROM items i WHERE i.id = :id AND " . self::MY_GIFTS_WHERE);
            $update = $db->prepare($given
                ? "UPDATE items SET given_at = CURRENT_TIMESTAMP WHERE id = ? AND given_at IS NULL"
                : "UPDATE items SET given_at = NULL WHERE id = ?");
            $token = Security::getDonorToken() ?? '';

            $db->beginTransaction();
            $count = 0;
            foreach ($ids as $id) {
                $owned->execute(['id' => $id, 'token' => $token]);
                if (!$owned->fetchColumn()) {
                    $db->rollBack();
                    return json_encode(['error' => 'Ce cadeau n\'est pas (ou plus) réservé à ton nom.']);
                }
                $update->execute([$id]);
                $count += $update->rowCount();
            }
            $db->commit();

            return json_encode(['success' => true, 'count' => $count]);
        } catch (\PDOException $e) {
            if (isset($db) && $db->inTransaction()) $db->rollBack();
            return json_encode(['error' => 'Erreur base de données : ' . $e->getMessage()]);
        }
    }

    /**
     * Le proprietaire de la liste marque lui-meme un souhait comme offert (ou revient en arriere).
     * Un souhait offert sans reservation devient reserve, pour disparaitre de la page publique ;
     * en revenant en arriere, il redevient libre s'il n'avait pas de donateur.
     */
    public function markGivenByOwner() {
        AdminAuth::start();

        $input = json_decode(file_get_contents('php://input'), true);
        $id = (int)($input['id'] ?? 0);
        $given = !isset($input['given']) || (bool)$input['given'];

        if (!$id) return json_encode(['error' => 'Données manquantes']);
        if ($error = AdminAuth::ensureItemAccessJson($id)) return $error;

        try {
            $db = Database::getConnection();
            $stmt = $db->prepare($given
                ? "UPDATE items SET given_at = CURRENT_TIMESTAMP, is_taken = 1 WHERE id = ? AND given_at IS NULL"
                : "UPDATE items SET given_at = NULL,
                       is_taken = CASE WHEN COALESCE(taken_by, '') = '' AND donor_token IS NULL AND donor_email IS NULL THEN 0 ELSE 1 END
                   WHERE id = ?");
            $stmt->execute([$id]);

            return json_encode(['success' => true]);
        } catch (\PDOException $e) {
            return json_encode(['error' => 'Erreur base de données : ' . $e->getMessage()]);
        }
    }

    /**
     * Deplace un souhait vers une autre liste du meme profil. Il arrive en tete de la liste cible
     * et garde sa reservation eventuelle.
     */
    public function move() {
        AdminAuth::start();

        $input = json_decode(file_get_contents('php://input'), true);
        $id = (int)($input['id'] ?? 0);
        $targetListId = (int)($input['list_id'] ?? 0);

        if (!$id || !$targetListId) return json_encode(['error' => 'Données manquantes']);
        if ($error = AdminAuth::ensureItemAccessJson($id)) return $error;
        if ($error = AdminAuth::ensureListAccessJson($targetListId)) return $error;

        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("SELECT i.list_id, i.url, l.profile_id FROM items i JOIN lists l ON i.list_id = l.id WHERE i.id = ?");
            $stmt->execute([$id]);
            $item = $stmt->fetch();
            if (!$item) return json_encode(['error' => 'Souhait introuvable']);

            if ((int)$item['list_id'] === $targetListId) {
                return json_encode(['error' => 'Ce souhait est déjà dans cette liste.']);
            }
            if (AdminAuth::getProfileIdForList($targetListId) !== (int)$item['profile_id']) {
                return json_encode(['error' => 'On ne peut déplacer un souhait que vers une liste du même univers.']);
            }
            if (!empty($item['url']) && $this->isDuplicate($targetListId, (string)$item['url'])) {
                return json_encode(['error' => 'Ce lien existe déjà dans la liste de destination.']);
            }

            $posStmt = $db->prepare("SELECT MIN(position) FROM items WHERE list_id = ?");
            $posStmt->execute([$targetListId]);
            $minPos = (int)$posStmt->fetchColumn();

            $stmt = $db->prepare("UPDATE items SET list_id = ?, position = ? WHERE id = ?");
            $stmt->execute([$targetListId, $minPos - 1, $id]);

            return json_encode(['success' => true]);
        } catch (\PDOException $e) {
            return json_encode(['error' => 'Erreur base de données : ' . $e->getMessage()]);
        }
    }

    public function update() {
        AdminAuth::start();

        $input = json_decode(file_get_contents('php://input'), true);
        $id = $input['id'] ?? null;

        if (!$id) return json_encode(['error' => 'ID manquant']);
        if ($error = AdminAuth::ensureItemAccessJson((int)$id)) return $error;

        $url = $input['url'] ?? '';

        try {
            $db = Database::getConnection();

            // On doit retrouver le list_id pour l'item actuel si non fourni
            $listId = $input['list_id'] ?? null;
            if (!$listId) {
                $stmt = $db->prepare("SELECT list_id FROM items WHERE id = ?");
                $stmt->execute([$id]);
                $listId = $stmt->fetchColumn();
            }

            if (!empty($url) && $this->isDuplicate((int)$listId, $url, (int)$id)) {
                return json_encode(['error' => 'Ce lien existe déjà dans ta liste.']);
            }

            $category = $this->normalizeCategory($input['category'] ?? null);
            $price = (float)($input['price'] ?? 0);
            $currency = $input['currency'] ?? 'EUR';
            $priceEur = CurrencyUtils::convertToEur($price, $currency);

            $stmt = $db->prepare("UPDATE items SET 
                title = ?, price = ?, currency = ?, price_eur = ?, priority = ?, category = ?, description = ?, image_url = ?, url = ?
                WHERE id = ?");
            
            $stmt->execute([
                $input['title'],
                $price,
                $currency,
                $priceEur,
                (int)$input['priority'],
                $category,
                $input['description'] ?? '',
                $input['image_url'] ?? '',
                $this->normalizeComparableUrl($input['url'] ?? ''),
                $id
            ]);

            return json_encode(['success' => true]);
        } catch (\PDOException $e) {
            return json_encode(['error' => $e->getMessage()]);
        }
    }

    public function delete() {
        AdminAuth::start();

        $input = json_decode(file_get_contents('php://input'), true);
        $id = $input['id'] ?? null;

        if (!$id) return json_encode(['error' => 'ID manquant']);
        if ($error = AdminAuth::ensureItemAccessJson((int)$id)) return $error;

        try {
            $db = \App\Utils\Database::getConnection();
            $db->beginTransaction();
            WithdrawnGifts::record('i.id', (int)$id, WithdrawnGifts::DELETED);
            $stmt = $db->prepare("DELETE FROM items WHERE id = ?");
            $stmt->execute([$id]);
            $db->commit();
            return json_encode(['success' => true]);
        } catch (\PDOException $e) {
            return json_encode(['error' => $e->getMessage()]);
        }
    }

    public function reorder() {
        AdminAuth::start();

        $input = json_decode(file_get_contents('php://input'), true);
        $ids = $input['ids'] ?? []; // Tableau d'IDs dans le nouvel ordre

        if (empty($ids)) return json_encode(['error' => 'Aucun ID reçu']);

        try {
            $db = \App\Utils\Database::getConnection();
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
            if (empty($ids)) {
                return json_encode(['error' => 'Aucun ID valide reçu']);
            }

            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $listStmt = $db->prepare("SELECT DISTINCT list_id FROM items WHERE id IN ($placeholders)");
            $listStmt->execute($ids);
            $listIds = array_map('intval', $listStmt->fetchAll(PDO::FETCH_COLUMN));

            if (count($listIds) !== 1) {
                return json_encode(['error' => 'Réorganisation invalide.']);
            }
            if ($error = AdminAuth::ensureListAccessJson($listIds[0])) {
                return $error;
            }

            $db->beginTransaction();

            // Avec un filtre de catégorie, seuls les items visibles sont envoyés : on les replace
            // dans les emplacements qu'ils occupaient parmi toute la liste, puis on renumérote tout.
            $allStmt = $db->prepare("SELECT id FROM items WHERE list_id = ? ORDER BY position ASC, id DESC");
            $allStmt->execute([$listIds[0]]);
            $fullOrder = array_map('intval', $allStmt->fetchAll(PDO::FETCH_COLUMN));

            $moved = array_flip($ids);
            $queue = $ids;
            foreach ($fullOrder as $slot => $id) {
                if (isset($moved[$id])) {
                    $fullOrder[$slot] = array_shift($queue);
                }
            }

            $stmt = $db->prepare("UPDATE items SET position = ? WHERE id = ?");
            foreach ($fullOrder as $index => $id) {
                $stmt->execute([$index, $id]);
            }

            $db->commit();
            return json_encode(['success' => true]);
        } catch (\Exception $e) {
            $db->rollBack();
            return json_encode(['error' => $e->getMessage()]);
        }
    }
}
