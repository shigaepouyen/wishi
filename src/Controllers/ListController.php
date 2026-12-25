<?php
namespace App\Controllers;

use App\Utils\AdminAuth;
use App\Utils\Database;
use PDO;

class ListController {
    
    /**
     * Affiche une liste spécifique avec ses items et ses catégories
     */
    public function show($slug, $category = '') {
        $db = \App\Utils\Database::getConnection();
        $stmt = $db->prepare("
            SELECT l.*, p.color, p.name as owner_name, p.slug as profile_slug 
            FROM lists l JOIN profiles p ON l.profile_id = p.id 
            WHERE l.slug_admin = ?
        ");
        $stmt->execute([$slug]);
        $list = $stmt->fetch();

        if (!$list) return null;

        return $this->buildAdminListData($db, $list, $category);
    }

    public function showById(int $id, string $category = '') {
        $db = \App\Utils\Database::getConnection();
        $stmt = $db->prepare("
            SELECT l.*, p.color, p.name as owner_name, p.slug as profile_slug
            FROM lists l JOIN profiles p ON l.profile_id = p.id
            WHERE l.id = ?
        ");
        $stmt->execute([$id]);
        $list = $stmt->fetch();

        if (!$list) return null;

        return $this->buildAdminListData($db, $list, $category);
    }

    private function buildAdminListData(\PDO $db, array $list, string $category): array {
        $itemsQuery = "SELECT * FROM items WHERE list_id = ?";
        $params = [$list['id']];
        if ($category) {
            $itemsQuery .= " AND category = ?";
            $params[] = $category;
        }
        
        // Vue admin : l'ordre manuel (drag and drop) fait foi, les nouveaux items arrivent en tête
        $items = $db->prepare($itemsQuery . " ORDER BY position ASC, id DESC");
        $items->execute($params);

        $categories = $db->prepare("SELECT DISTINCT category FROM items WHERE list_id = ?");
        $categories->execute([$list['id']]);

        return [
            'list' => $list,
            'items' => $items->fetchAll(),
            'categories' => $categories->fetchAll(\PDO::FETCH_COLUMN),
            'currentCategory' => $category // Indispensable pour l'image 1 !
        ];
    }

    /**
     * Vue Publique : Utilise 'position' comme tri par défaut
     */
    public function showPublic(string $slug, string $sort = 'position', string $category = '') {
        $db = \App\Utils\Database::getConnection();
        
        // 1. Récupérer la liste avec les infos du profil
        $stmt = $db->prepare("
            SELECT l.*, p.color, p.name as owner_name, p.emoji as owner_emoji, p.slug as profile_slug
            FROM lists l
            JOIN profiles p ON l.profile_id = p.id
            WHERE l.slug_public = ?
        ");
        $stmt->execute([$slug]);
        $list = $stmt->fetch();
        if (!$list) return null;

        // 2. Construire la requête des articles
        // Les cadeaux reserves ne sont jamais exposes publiquement : ni pour fouiner,
        // ni pour que la personne gatee devine ce qu'elle va recevoir.
        // Liste cloturee (cadeaux offerts) : plus rien a reserver.
        $query = "SELECT * FROM items WHERE list_id = ? AND is_taken = 0" . (!empty($list['archived_at']) ? " AND 0" : "");
        $params = [$list['id']];

        if ($category !== '') {
            $query .= " AND category = ?";
            $params[] = $category;
        }

        // 3. Appliquer le tri
        switch ($sort) {
            case 'price_asc':  $orderBy = "price ASC"; break;
            case 'price_desc': $orderBy = "price DESC"; break;
            case 'priority':   $orderBy = "priority DESC, position ASC"; break;
            case 'manual':     $orderBy = "position ASC"; break;
            default:           $orderBy = "priority DESC, position ASC"; break;
        }
        $query .= " ORDER BY $orderBy";

        $stmtItems = $db->prepare($query);
        $stmtItems->execute($params);

        return [
            'list' => $list,
            'items' => $stmtItems->fetchAll(),
            'currentSort' => $sort,
            'currentCategory' => $category
        ];
    }

    /**
     * Vue publique atteinte depuis le hub d'un profil : /<profil>/<liste>.
     * Ne repond que si la liste appartient bien a ce profil ET qu'elle est exposee sur le hub,
     * pour qu'une liste privee ne devienne jamais accessible en devinant une URL.
     */
    public function showPublicFromHub(string $profileSlug, string $hubSlug, string $sort = 'position', string $category = ''): ?array {
        $db = \App\Utils\Database::getConnection();

        $stmt = $db->prepare("
            SELECT l.slug_public
            FROM lists l
            JOIN profiles p ON l.profile_id = p.id
            WHERE p.slug = ? AND l.slug_hub = ? AND l.hub_visible = 1
        ");
        $stmt->execute([$profileSlug, $hubSlug]);
        $slugPublic = $stmt->fetchColumn();
        if (!$slugPublic) return null;

        return $this->showPublic($slugPublic, $sort, $category);
    }

    /**
     * Les autres listes publiques du meme profil, pour naviguer de liste en liste
     * sans repasser par le hub.
     */
    public function getHubSiblings(int $profileId, int $currentListId): array {
        $db = \App\Utils\Database::getConnection();
        $stmt = $db->prepare("
            SELECT id, name, slug_hub,
                   (SELECT COUNT(*) FROM items WHERE list_id = lists.id AND is_taken = 0) as count
            FROM lists
            WHERE profile_id = ? AND hub_visible = 1 AND archived_at IS NULL AND slug_hub IS NOT NULL AND slug_hub != ''
            ORDER BY created_at DESC
        ");
        $stmt->execute([$profileId]);

        return array_values(array_filter($stmt->fetchAll(), function ($row) use ($currentListId) {
            return (int)$row['id'] !== $currentListId;
        }));
    }

    /**
     * Récupère les catégories uniques pour l'auto-complétion
     */
    public function getCategories(int $listId) {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT DISTINCT category FROM items WHERE list_id = ? AND category != ''");
        $stmt->execute([$listId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function updateSettings() {
        AdminAuth::start();

        $input = json_decode(file_get_contents('php://input'), true);
        $id = $input['id'] ?? null;
        $newName = $input['name'] ?? null;
        $regenSlug = $input['regen_slug'] ?? false;
        $isSurprise = isset($input['is_surprise']) ? ($input['is_surprise'] ? 1 : 0) : null;
        $hubVisible = isset($input['hub_visible']) ? ($input['hub_visible'] ? 1 : 0) : null;

        if (!$id || !$newName) return json_encode(['error' => 'Données manquantes']);
        if ($error = AdminAuth::ensureListAccessJson((int)$id)) return $error;

        $db = \App\Utils\Database::getConnection();
        
        $sql = "UPDATE lists SET name = ?";
        $params = [$newName];

        if ($regenSlug) {
            $newSlug = bin2hex(random_bytes(8));
            $sql .= ", slug_public = ?";
            $params[] = $newSlug;
        }

        if ($isSurprise !== null) {
            $sql .= ", is_surprise = ?";
            $params[] = $isSurprise;
        }

        if ($hubVisible !== null) {
            $sql .= ", hub_visible = ?";
            $params[] = $hubVisible;
        }

        $sql .= " WHERE id = ?";
        $params[] = $id;

        $stmt = $db->prepare($sql);
        $stmt->execute($params);

        return json_encode(['success' => true]);
    }

    /**
     * Cloture (cadeaux offerts) ou reouvre une liste. Cloturee, elle passe grisee en bas de l'univers,
     * disparait du hub public et n'est plus reservable ; ses cadeaux reserves passent dans
     * l'archive « deja offerts » des donateurs. Rien n'est supprime : la reouvrir remet tout en place.
     */
    public function setArchived(int $id, bool $archived) {
        AdminAuth::start();
        if ($error = AdminAuth::ensureListAccessJson($id)) return $error;

        $db = \App\Utils\Database::getConnection();
        $stmt = $db->prepare($archived
            ? "UPDATE lists SET archived_at = CURRENT_TIMESTAMP WHERE id = ? AND archived_at IS NULL"
            : "UPDATE lists SET archived_at = NULL WHERE id = ?");
        $stmt->execute([$id]);
        return json_encode(['success' => true]);
    }

    public function resetReservations(int $id) {
        AdminAuth::start();
        if ($error = AdminAuth::ensureListAccessJson($id)) return $error;

        $db = \App\Utils\Database::getConnection();
        $db->beginTransaction();
        \App\Utils\WithdrawnGifts::record('l.id', $id, \App\Utils\WithdrawnGifts::RESET);
        $stmt = $db->prepare("UPDATE items SET is_taken = 0, taken_by = NULL, donor_email = NULL, donor_token = NULL WHERE list_id = ?");
        $stmt->execute([$id]);
        $db->commit();
        return json_encode(['success' => true]);
    }

    public function deleteList(int $id) {
        AdminAuth::start();
        if ($error = AdminAuth::ensureListAccessJson($id)) return $error;

        $db = \App\Utils\Database::getConnection();
        $db->beginTransaction();
        \App\Utils\WithdrawnGifts::record('l.id', $id, \App\Utils\WithdrawnGifts::DELETED);
        // On supprime les items puis la liste
        $stmt = $db->prepare("DELETE FROM items WHERE list_id = ?");
        $stmt->execute([$id]);
        $stmt = $db->prepare("DELETE FROM lists WHERE id = ?");
        $stmt->execute([$id]);
        $db->commit();
        return json_encode(['success' => true]);
    }

    public function getAllLists() {
        $db = \App\Utils\Database::getConnection();
        $stmt = $db->query("SELECT l.*, COUNT(i.id) as item_count FROM lists l LEFT JOIN items i ON l.id = i.list_id GROUP BY l.id ORDER BY l.id ASC");
        return $stmt->fetchAll();
    }

    public function createList(string $name) {
        $db = \App\Utils\Database::getConnection();
        $slug = bin2hex(random_bytes(8)); // Génère un lien public unique
        $stmt = $db->prepare("INSERT INTO lists (name, slug_public) VALUES (?, ?)");
        $stmt->execute([$name, $slug]);
        return json_encode(['success' => true, 'id' => $db->lastInsertId()]);
    }

    // Récupérer tous les profils (pour le Hub)
    public function getAllProfiles() {
        $db = \App\Utils\Database::getConnection();
        $stmt = $db->query("SELECT * FROM profiles ORDER BY name ASC");
        return $stmt->fetchAll();
    }

    // Récupérer un profil et ses listes (pour l'Univers)
    public function getProfileUniverse(int $profileId) {
        $db = \App\Utils\Database::getConnection();
        
        $profile = $db->prepare("SELECT * FROM profiles WHERE id = ?");
        $profile->execute([$profileId]);
        $profileData = $profile->fetch();

        $lists = $db->prepare("SELECT l.*, COUNT(i.id) as count FROM lists l LEFT JOIN items i ON l.id = i.list_id WHERE l.profile_id = ? GROUP BY l.id");
        $lists->execute([$profileId]);

        return [
            'profile' => $profileData,
            'lists' => $lists->fetchAll()
        ];
    }
}
