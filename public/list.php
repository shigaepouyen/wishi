<?php
require_once __DIR__ . '/../vendor/autoload.php';

use App\Utils\AdminAuth;
use App\Utils\AiConfig;
use App\Utils\Security;

AdminAuth::start();

$listController = new \App\Controllers\ListController();

$slug = $_GET['slug'] ?? null;
$listId = isset($_GET['id']) ? (int)$_GET['id'] : null;
$catFilter = $_GET['cat'] ?? ''; 

if ($slug) {
    $list = AdminAuth::authorizeListBySlug($slug);
    if (!$list) {
        header('Location: hub.php');
        exit;
    }

    header('Location: list.php?id=' . (int)$list['id']);
    exit;
}

if (!$listId) {
    header('Location: hub.php');
    exit;
}

AdminAuth::requireListPage($listId);

$data = $listController->showById($listId, $catFilter);

if (!$data) {
    die("Désolé, cette liste est introuvable.");
}

$list = $data['list'];
$items = $data['items'];
$categories = $data['categories'];
$color = $list['color'] ?? 'indigo';
$ownerName = $list['owner_name'] ?? 'Utilisateur';
$profileSlug = $list['profile_slug'] ?? '';
$currentCat = $data['currentCategory'] ?? '';
$csrf_token = Security::csrfToken();

// Tous les articles de la liste (sans filtre de catégorie) pour la mise à jour par IA
$aiItems = [];
if (AiConfig::isEnabled()) {
    $aiStmt = \App\Utils\Database::getConnection()->prepare(
        "SELECT id, title, (TRIM(COALESCE(description, '')) != '') AS has_description FROM items WHERE list_id = ? ORDER BY position ASC, id DESC"
    );
    $aiStmt->execute([(int)$list['id']]);
    foreach ($aiStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $aiItems[] = ['id' => (int)$row['id'], 'title' => $row['title'], 'has_description' => (bool)$row['has_description']];
    }
}
$manifest_href = 'manifest.php?profile_id=' . (int)$list['profile_id'];

// Les autres listes du meme univers, destinations possibles pour « Deplacer »
$otherListsStmt = \App\Utils\Database::getConnection()->prepare(
    "SELECT id, name, (archived_at IS NOT NULL) AS archived FROM lists WHERE profile_id = ? AND id != ? ORDER BY (archived_at IS NOT NULL) ASC, created_at DESC"
);
$otherListsStmt->execute([(int)$list['profile_id'], (int)$list['id']]);
$otherLists = array_map(fn($row) => ['id' => (int)$row['id'], 'name' => $row['name'], 'archived' => (bool)$row['archived']], $otherListsStmt->fetchAll(PDO::FETCH_ASSOC));
$isArchived = !empty($list['archived_at']);

$title = "Wishi - " . htmlspecialchars($list['name']) . " (Admin)";
$body_class = "bg-$color-50/30";
$body_attrs = 'x-data="adminList()" x-init="init()"';
$extra_css = '
    .truncate-2-lines { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .line-clamp-2 { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .sortable-ghost { opacity: 0.3; background: #f8fafc; border: 2px dashed #cbd5e1; }
    .cursor-move { touch-action: none; }
    .sortable-drag, .sortable-fallback { transition: none !important; z-index: 9999; pointer-events: none !important; }
    #items-grid { -webkit-user-select: none; user-select: none; }
';
$extra_js = '
<script src="/assets/vendor/sortable-1.15.0.min.js"></script>
<script>
function adminList() {
    return {
        editModalOpen: false,
        deleteModalOpen: false,
        shareModalOpen: false,
        settingsModalOpen: false,
        loading: false,
        aiEnabled: ' . (AiConfig::isEnabled() ? 'true' : 'false') . ',
        describing: false,
        pageDescription: "",
        aiItems: ' . json_encode($aiItems, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . ',
        bulk: { open: false, mode: "missing", running: false, stop: false, done: 0, ok: 0, total: 0, current: "", errors: [], finished: false, message: "" },
        images: [],
        currentImageIndex: 0,
        itemToDelete: null,
        takenBy: "",
        moveModalOpen: false,
        moveItem: { id: null, title: "" },
        moveTarget: "",
        moving: false,
        otherLists: ' . json_encode($otherLists, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . ',
        rates: {},
        form: {},
        listSettings: ' . json_encode([
            'id' => $list['id'],
            'name' => $list['name'],
            'is_surprise' => $list['is_surprise'] == 1,
            'hub_visible' => $list['hub_visible'] == 1
        ]) . ',

        async init() {
            try {
                const res = await fetch("api/rates.php");
                const data = await res.json();
                if (data.success) {
                    this.rates = data.rates;
                }
            } catch (e) {
                console.error("Erreur lors de la récupération des taux de change");
            }
            this.initSortable();
        },

        initSortable() {
            const el = document.getElementById("items-grid");
            if(!el) return;

            if (typeof Sortable === "undefined") {
                window.dispatchEvent(new CustomEvent("notify", { detail: { message: "Erreur : SortableJS non chargé (bloqué par le réseau ?)", type: "error" } }));
                return;
            }

            if (Sortable.get(el)) return;

            Sortable.create(el, {
                animation: 250,
                handle: ".cursor-move",
                ghostClass: "sortable-ghost",
                forceFallback: true,
                fallbackOnBody: true,
                fallbackTolerance: 3,
                swapThreshold: 0.65,
                delay: 150,
                delayOnTouchOnly: true,
                touchStartThreshold: 5,
                onEnd: async (evt) => {
                    const ids = Array.from(el.querySelectorAll("[data-id]"))
                                     .map(item => item.getAttribute("data-id"));
                    await fetch("api/reorder.php", { method: "POST", headers: {"Content-Type": "application/json", "X-CSRF-Token": window.WISHI_CSRF}, body: JSON.stringify({ ids: ids }) });
                }
            });
        },

        editItem(item) {
            this.form = {
                currency: "EUR", // Default fallback
                ...item
            };
            this.images = item.image_url ? [item.image_url] : [];
            this.currentImageIndex = 0;
            this.loading = false;
            this.describing = false;
            this.pageDescription = "";
            this.editModalOpen = true;
        },

        nextImage() {
            this.currentImageIndex = (this.currentImageIndex + 1) % this.images.length;
            this.form.image_url = this.images[this.currentImageIndex];
        },

        prevImage() {
            this.currentImageIndex = (this.currentImageIndex - 1 + this.images.length) % this.images.length;
            this.form.image_url = this.images[this.currentImageIndex];
        },

        get indicativePriceEur() {
            if (this.form.currency === "EUR") return this.form.price;
            if (!this.form.price || !this.rates[this.form.currency]) return "0.00";
            return (this.form.price / this.rates[this.form.currency]).toFixed(2);
        },

        async scrapeUrl() {
            if (!this.form.url || !this.form.url.startsWith("http")) return;
            this.loading = true;
            try {
                const res = await fetch(`api/scrape.php?list_id=${this.listSettings.id}&item_id=${this.form.id}&url=` + encodeURIComponent(this.form.url), {
                    headers: { "X-CSRF-Token": window.WISHI_CSRF }
                });
                const data = await res.json();
                if (data.success) {
                    if (data.is_generic) {
                        window.dispatchEvent(new CustomEvent("notify", { detail: { message: "Ce site semble bloquer l\'accès automatique. Remplissage manuel nécessaire.", type: "info" } }));
                    } else {
                        const scrapedUrl = (data.preserve_source_url && data.source_url) ? data.source_url : data.url;
                        if (scrapedUrl) this.form.url = scrapedUrl;
                        this.form.title = data.title || this.form.title;
                        this.pageDescription = data.description || "";
                        this.form.price = (data.price && data.price.amount) ? data.price.amount : this.form.price;
                        this.form.currency = (data.price && data.price.currency) ? data.price.currency : this.form.currency;

                        if (data.images && data.images.length > 0) {
                            this.images = data.images;
                            this.currentImageIndex = 0;
                            this.form.image_url = this.images[0];
                        } else {
                            this.form.image_url = data.image || this.form.image_url;
                            this.images = this.form.image_url ? [this.form.image_url] : [];
                        }
                        if (data.is_duplicate) {
                            window.dispatchEvent(new CustomEvent("notify", { detail: { message: "Attention : Ce lien existe déjà dans ta liste !", type: "info" } }));
                        } else {
                            window.dispatchEvent(new CustomEvent("notify", { detail: { message: "Informations mises à jour !", type: "success" } }));
                        }
                    }
                } else if (data.error) {
                    window.dispatchEvent(new CustomEvent("notify", { detail: { message: "Erreur : " + data.error, type: "error" } }));
                }
            } catch (e) {
                console.error("Erreur de scraping");
                window.dispatchEvent(new CustomEvent("notify", { detail: { message: "Impossible de récupérer les informations du lien.", type: "error" } }));
            }
            this.loading = false;
        },

        async describe() {
            if (!this.form.title || this.describing) return;
            this.describing = true;
            try {
                const res = await fetch("api/describe_item.php", {
                    method: "POST",
                    headers: {"Content-Type": "application/json", "X-CSRF-Token": window.WISHI_CSRF},
                    body: JSON.stringify({
                        list_id: this.listSettings.id,
                        item_id: this.form.id,
                        title: this.form.title,
                        url: this.form.url,
                        price: this.form.price,
                        currency: this.form.currency,
                        category: this.form.category,
                        notes: (this.form.description || ""),
                        page_description: this.pageDescription
                    })
                });
                const data = await res.json();
                if (data.success) {
                    this.form.description = data.description;
                } else {
                    window.dispatchEvent(new CustomEvent("notify", { detail: { message: data.error || "L’IA n’a pas pu rédiger la description.", type: "error" } }));
                }
            } catch (e) {
                window.dispatchEvent(new CustomEvent("notify", { detail: { message: "Impossible de joindre l’IA.", type: "error" } }));
            }
            this.describing = false;
        },

        get aiMissingCount() {
            return this.aiItems.filter(i => !i.has_description).length;
        },

        openBulk() {
            this.bulk = { open: true, mode: this.aiMissingCount > 0 ? "missing" : "all", running: false, stop: false, done: 0, ok: 0, total: 0, current: "", errors: [], finished: false, message: "" };
        },

        async runBulk() {
            const queue = this.bulk.mode === "all" ? this.aiItems : this.aiItems.filter(i => !i.has_description);
            if (!queue.length) return;
            Object.assign(this.bulk, { running: true, stop: false, done: 0, ok: 0, total: queue.length, errors: [], finished: false, message: "" });
            let failuresInARow = 0;
            for (const item of queue) {
                if (this.bulk.stop) { this.bulk.message = "Arrêté en cours de route."; break; }
                this.bulk.current = item.title;
                const started = Date.now();
                try {
                    const res = await fetch("api/describe_item.php", {
                        method: "POST",
                        headers: {"Content-Type": "application/json", "X-CSRF-Token": window.WISHI_CSRF},
                        body: JSON.stringify({ list_id: this.listSettings.id, item_id: item.id, save: true })
                    });
                    const data = await res.json();
                    if (data.success) {
                        item.has_description = true;
                        this.bulk.ok++;
                        failuresInARow = 0;
                    } else {
                        this.bulk.errors.push(item.title + " : " + (data.error || "échec"));
                        failuresInARow++;
                        if (res.status === 429) { this.bulk.message = data.error; break; }
                    }
                } catch (e) {
                    this.bulk.errors.push(item.title + " : connexion impossible");
                    failuresInARow++;
                }
                this.bulk.done++;
                if (failuresInARow >= 3) { this.bulk.message = "Trois échecs de suite : l’IA semble indisponible, réessaie plus tard."; break; }
                // Pas plus d’environ 15 appels par minute (limite du quota gratuit de Gemini)
                const wait = 4000 - (Date.now() - started);
                if (wait > 0 && this.bulk.done < this.bulk.total && !this.bulk.stop) await new Promise(r => setTimeout(r, wait));
            }
            this.bulk.running = false;
            this.bulk.finished = true;
            this.bulk.current = "";
        },

        closeBulk() {
            if (this.bulk.running) { this.bulk.stop = true; return; }
            this.bulk.open = false;
            if (this.bulk.ok > 0) window.location.reload();
        },

        async saveEdit() {
            const response = await fetch("api/update_item.php", { method: "POST", headers: {"Content-Type": "application/json", "X-CSRF-Token": window.WISHI_CSRF}, body: JSON.stringify(this.form) });
            const result = await response.json();
            if(result.success) {
                window.dispatchEvent(new CustomEvent("notify", { detail: { message: "Modification enregistrée !", type: "success" } }));
                setTimeout(() => window.location.reload(), 500);
            } else {
                window.dispatchEvent(new CustomEvent("notify", { detail: { message: "Erreur : " + result.error, type: "error" } }));
            }
        },

        confirmDeletion(id, takenBy = "") {
            this.itemToDelete = id;
            this.takenBy = takenBy;
            this.deleteModalOpen = true;
        },

        async executeDelete() {
            const response = await fetch("api/delete_item.php", { method: "POST", headers: {"Content-Type": "application/json", "X-CSRF-Token": window.WISHI_CSRF}, body: JSON.stringify({ id: this.itemToDelete }) });
            const result = await response.json();
            if(result.success) {
                window.dispatchEvent(new CustomEvent("notify", { detail: { message: "Souhait supprimé !", type: "success" } }));
                window.location.reload();
            } else {
                window.dispatchEvent(new CustomEvent("notify", { detail: { message: "Erreur : " + result.error, type: "error" } }));
            }
        },

        async saveSettings() {
            const response = await fetch("api/update_list_settings.php", {
                method: "POST",
                headers: {"Content-Type": "application/json", "X-CSRF-Token": window.WISHI_CSRF},
                body: JSON.stringify(this.listSettings)
            });
            const result = await response.json();
            if(result.success) window.location.reload();
            else alert(result.error);
        },

        openMove(id, title) {
            this.moveItem = { id: id, title: title };
            this.moveTarget = this.otherLists.length ? String(this.otherLists[0].id) : "";
            this.moveModalOpen = true;
        },

        async executeMove() {
            if (!this.moveTarget || this.moving) return;
            this.moving = true;
            try {
                const response = await fetch("api/move_item.php", {
                    method: "POST",
                    headers: {"Content-Type": "application/json", "X-CSRF-Token": window.WISHI_CSRF},
                    body: JSON.stringify({ id: this.moveItem.id, list_id: parseInt(this.moveTarget, 10) })
                });
                const result = await response.json();
                if (result.success) {
                    const target = this.otherLists.find(l => String(l.id) === this.moveTarget);
                    window.dispatchEvent(new CustomEvent("notify", { detail: { message: "Souhait déplacé vers « " + (target ? target.name : "l’autre liste") + " »", type: "success" } }));
                    setTimeout(() => window.location.reload(), 500);
                    return;
                }
                window.dispatchEvent(new CustomEvent("notify", { detail: { message: "Erreur : " + result.error, type: "error" } }));
            } catch (e) {
                window.dispatchEvent(new CustomEvent("notify", { detail: { message: "Impossible de joindre Wishi.", type: "error" } }));
            }
            this.moving = false;
        },

        async setGiven(id, given) {
            try {
                const response = await fetch("api/mark_given_owner.php", {
                    method: "POST",
                    headers: {"Content-Type": "application/json", "X-CSRF-Token": window.WISHI_CSRF},
                    body: JSON.stringify({ id: id, given: given })
                });
                const result = await response.json();
                if (result.success) {
                    window.dispatchEvent(new CustomEvent("notify", { detail: { message: given ? "Rangé dans « Déjà offerts »" : "Remis dans la liste", type: "success" } }));
                    setTimeout(() => window.location.reload(), 500);
                    return;
                }
                window.dispatchEvent(new CustomEvent("notify", { detail: { message: "Erreur : " + result.error, type: "error" } }));
            } catch (e) {
                window.dispatchEvent(new CustomEvent("notify", { detail: { message: "Impossible de joindre Wishi.", type: "error" } }));
            }
        },

        async setArchived(archived) {
            const message = archived
                ? "Clôturer cette liste ?\n\nElle passera en grisé en bas de ton univers et ne sera plus visible ni réservable par la famille. Les cadeaux réservés passeront dans « déjà offerts » chez ceux qui les ont réservés. Rien n’est supprimé : tu pourras la rouvrir."
                : "Rouvrir cette liste ? Elle redeviendra visible et réservable.";
            if (!confirm(message)) return;
            const response = await fetch("api/archive_list.php", {
                method: "POST",
                headers: {"Content-Type": "application/json", "X-CSRF-Token": window.WISHI_CSRF},
                body: JSON.stringify({ id: this.listSettings.id, archived: archived })
            });
            const result = await response.json();
            if (result.success) window.location.reload();
            else alert(result.error || "Une erreur est survenue");
        },

        async resetReservations() {
            if(!confirm("Rendre tous les cadeaux de nouveau disponibles ?\n\nLes réservations de la famille seront annulées, même pour les cadeaux déjà achetés. Chacun sera prévenu sur sa page « Mes cadeaux ».")) return;
            const response = await fetch("api/reset_list.php", {
                method: "POST",
                headers: {"Content-Type": "application/json", "X-CSRF-Token": window.WISHI_CSRF},
                body: JSON.stringify({ id: this.listSettings.id })
            });
            const result = await response.json();
            if(result.success) window.location.reload();
        },

        async deleteList() {
            if(!confirm("ALERTE : Supprimer définitivement cette liste et tous ses cadeaux ?\n\nCertains sont peut-être déjà réservés ou achetés. Les personnes concernées seront prévenues sur leur page « Mes cadeaux ». Si les cadeaux ont été offerts, « Clôturer la liste » suffit.")) return;
            const response = await fetch("api/delete_list.php", {
                method: "POST",
                headers: {"Content-Type": "application/json", "X-CSRF-Token": window.WISHI_CSRF},
                body: JSON.stringify({ id: this.listSettings.id })
            });
            const result = await response.json();
            if(result.success) window.location.href = "universe.php?id=' . (int)$list['profile_id'] . '";
        }
    }
}
</script>
';

ob_start();
include __DIR__ . '/../views/list_view.php';
$content = ob_get_clean();

include __DIR__ . '/../views/layouts/main.php';
