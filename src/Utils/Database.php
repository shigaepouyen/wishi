<?php
namespace App\Utils;

use PDO;

class Database {
    private static $instance = null;

    public static function getConnection() {
        if (self::$instance === null) {
            // Utilisation du chemin absolu pour garantir que CLI et Web utilisent le même fichier
            $path = __DIR__ . '/../../data/database.sqlite';
            self::$instance = new PDO("sqlite:$path");
            self::$instance->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            self::$instance->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            // Activer les clés étrangères pour la suppression en cascade
            self::$instance->exec('PRAGMA foreign_keys = ON;');

            // Migration automatique : assure l'existence de la colonne 'taken_by'
            try {
                $columns = self::$instance->query("PRAGMA table_info(items)")->fetchAll();
                $hasOld = false;
                $hasNew = false;
                foreach ($columns as $col) {
                    if ($col['name'] === 'taken_by_name') $hasOld = true;
                    if ($col['name'] === 'taken_by') $hasNew = true;
                }

                if (!$hasNew) {
                    if ($hasOld) {
                        self::$instance->exec("ALTER TABLE items RENAME COLUMN taken_by_name TO taken_by;");
                    } else {
                        self::$instance->exec("ALTER TABLE items ADD COLUMN taken_by TEXT;");
                    }
                }

                // Migration : assure l'existence de la colonne 'donor_email'
                $hasEmail = false;
                foreach ($columns as $col) {
                    if ($col['name'] === 'donor_email') $hasEmail = true;
                }
                if (!$hasEmail) {
                    self::$instance->exec("ALTER TABLE items ADD COLUMN donor_email TEXT;");
                }

                // Migration : identifiant anonyme du navigateur qui a reserve (page « Mes cadeaux »)
                $hasDonorToken = false;
                foreach ($columns as $col) {
                    if ($col['name'] === 'donor_token') $hasDonorToken = true;
                }
                if (!$hasDonorToken) {
                    self::$instance->exec("ALTER TABLE items ADD COLUMN donor_token TEXT;");
                }
                self::$instance->exec("CREATE INDEX IF NOT EXISTS idx_items_donor_token ON items(donor_token);");

                // Migration : assure l'existence de la colonne 'currency'
                $hasCurrency = false;
                $hasPriceEur = false;
                foreach ($columns as $col) {
                    if ($col['name'] === 'currency') $hasCurrency = true;
                    if ($col['name'] === 'price_eur') $hasPriceEur = true;
                }
                if (!$hasCurrency) {
                    self::$instance->exec("ALTER TABLE items ADD COLUMN currency TEXT DEFAULT 'EUR';");
                }
                if (!$hasPriceEur) {
                    self::$instance->exec("ALTER TABLE items ADD COLUMN price_eur REAL;");
                }

                // Migration : assure l'existence de la colonne 'is_surprise' dans 'lists'
                $listColumns = self::$instance->query("PRAGMA table_info(lists)")->fetchAll();
                $hasIsSurprise = false;
                foreach ($listColumns as $col) {
                    if ($col['name'] === 'is_surprise') $hasIsSurprise = true;
                }
                if (!$hasIsSurprise) {
                    self::$instance->exec("ALTER TABLE lists ADD COLUMN is_surprise INTEGER DEFAULT 1;");
                }

                // Migration : assure l'existence de la colonne 'hub_visible' dans 'lists'
                // (on relit le schéma pour ne pas travailler sur un snapshot périmé par l'ALTER TABLE ci-dessus)
                $listColumns = self::$instance->query("PRAGMA table_info(lists)")->fetchAll();
                $hasHubVisible = false;
                foreach ($listColumns as $col) {
                    if ($col['name'] === 'hub_visible') $hasHubVisible = true;
                }
                if (!$hasHubVisible) {
                    self::$instance->exec("ALTER TABLE lists ADD COLUMN hub_visible INTEGER DEFAULT 0;");
                }

                // Migration : assure l'existence de la colonne 'slug_hub' dans 'lists'
                // (slug court par profil, utilise par les URLs de navigation /<profil>/<liste>)
                $listColumns = self::$instance->query("PRAGMA table_info(lists)")->fetchAll();
                $hasSlugHub = false;
                foreach ($listColumns as $col) {
                    if ($col['name'] === 'slug_hub') $hasSlugHub = true;
                }
                if (!$hasSlugHub) {
                    self::$instance->exec("ALTER TABLE lists ADD COLUMN slug_hub TEXT;");
                }

                // Backfill : chaque liste existante recoit un slug court derive de son nom
                $listsWithoutHubSlug = self::$instance->query(
                    "SELECT id, profile_id, name FROM lists WHERE slug_hub IS NULL OR slug_hub = ''"
                )->fetchAll();
                $hubSlugStmt = self::$instance->prepare("UPDATE lists SET slug_hub = ? WHERE id = ?");
                foreach ($listsWithoutHubSlug as $listRow) {
                    $hubSlugStmt->execute([
                        Slug::uniqueListHubSlug(self::$instance, (int)$listRow['profile_id'], $listRow['name'], (int)$listRow['id']),
                        $listRow['id'],
                    ]);
                }

                self::$instance->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_lists_profile_slug_hub ON lists(profile_id, slug_hub);");

                // Migration : liste cloturee (cadeaux offerts) -> archivee, grisee en bas de l'univers
                $listColumns = self::$instance->query("PRAGMA table_info(lists)")->fetchAll();
                if (!in_array('archived_at', array_column($listColumns, 'name'), true)) {
                    self::$instance->exec("ALTER TABLE lists ADD COLUMN archived_at DATETIME;");
                }

                // Migration : cadeau marque « offert » par le donateur (archive de « Mes cadeaux »)
                $itemColumns = self::$instance->query("PRAGMA table_info(items)")->fetchAll();
                if (!in_array('given_at', array_column($itemColumns, 'name'), true)) {
                    self::$instance->exec("ALTER TABLE items ADD COLUMN given_at DATETIME;");
                }

                // Migration : assure l'existence de la colonne 'admin_slug' dans 'profiles'
                $profileColumns = self::$instance->query("PRAGMA table_info(profiles)")->fetchAll();
                $hasProfileAdminSlug = false;
                foreach ($profileColumns as $col) {
                    if ($col['name'] === 'admin_slug') $hasProfileAdminSlug = true;
                }
                if (!$hasProfileAdminSlug) {
                    self::$instance->exec("ALTER TABLE profiles ADD COLUMN admin_slug TEXT;");
                }

                $hasProfilePinHash = false;
                foreach ($profileColumns as $col) {
                    if ($col['name'] === 'admin_pin_hash') $hasProfilePinHash = true;
                }
                if (!$hasProfilePinHash) {
                    self::$instance->exec("ALTER TABLE profiles ADD COLUMN admin_pin_hash TEXT;");
                }

                $profilesWithoutAdminSlug = self::$instance->query("SELECT id FROM profiles WHERE admin_slug IS NULL OR admin_slug = ''")->fetchAll();
                $profileAdminStmt = self::$instance->prepare("UPDATE profiles SET admin_slug = ? WHERE id = ?");
                foreach ($profilesWithoutAdminSlug as $profile) {
                    $profileAdminStmt->execute([bin2hex(random_bytes(16)), $profile['id']]);
                }

                $profilesWithoutPin = self::$instance->query("SELECT id FROM profiles WHERE admin_pin_hash IS NULL OR admin_pin_hash = ''")->fetchAll();
                $profilePinStmt = self::$instance->prepare("UPDATE profiles SET admin_pin_hash = ? WHERE id = ?");
                foreach ($profilesWithoutPin as $profile) {
                    $profilePinStmt->execute([Security::hashAdminPin(Security::defaultAdminPin()), $profile['id']]);
                }

                self::$instance->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_profiles_admin_slug ON profiles(admin_slug);");

                // Migration : assure l'existence de la table 'profile_slug_history'
                self::$instance->exec("CREATE TABLE IF NOT EXISTS profile_slug_history (
                    slug TEXT PRIMARY KEY,
                    profile_id INTEGER,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                )");

                // Backfill : chaque slug actuel de profil doit être dans l'historique
                $historyBackfillStmt = self::$instance->prepare(
                    "INSERT OR IGNORE INTO profile_slug_history (slug, profile_id) VALUES (?, ?)"
                );
                $existingProfiles = self::$instance->query("SELECT id, slug FROM profiles")->fetchAll();
                foreach ($existingProfiles as $existingProfile) {
                    $historyBackfillStmt->execute([$existingProfile['slug'], $existingProfile['id']]);
                }
            } catch (\Exception $e) {
                error_log('Wishi migration automatique échouée : ' . $e->getMessage());
            }

            // Emails verifies par lien : seul un navigateur passe par le lien recu voit
            // les cadeaux reserves ailleurs avec cet email.
            self::$instance->exec("CREATE TABLE IF NOT EXISTS donor_emails (
                donor_token TEXT NOT NULL,
                email TEXT NOT NULL,
                verified_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (donor_token, email)
            )");
            self::$instance->exec("CREATE TABLE IF NOT EXISTS gift_links (
                token_hash TEXT PRIMARY KEY,
                email TEXT NOT NULL,
                expires_at INTEGER NOT NULL
            )");
            // Cadeaux reserves puis retires par la personne gatee (voir WithdrawnGifts)
            self::$instance->exec("CREATE TABLE IF NOT EXISTS withdrawn_gifts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                donor_token TEXT,
                donor_email TEXT,
                title TEXT NOT NULL,
                image_url TEXT,
                url TEXT,
                owner_name TEXT,
                owner_emoji TEXT,
                reason TEXT NOT NULL,
                withdrawn_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )");
        }
        return self::$instance;
    }

    public static function init() {
        $db = self::getConnection();

        // NOUVEAU : Table des profils
        $db->exec("CREATE TABLE IF NOT EXISTS profiles (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            slug TEXT UNIQUE NOT NULL,
            admin_slug TEXT UNIQUE NOT NULL,
            admin_pin_hash TEXT NOT NULL,
            emoji TEXT,
            color TEXT DEFAULT 'indigo'
        )");

        // Table des listes (Mise à jour avec profile_id)
        $db->exec("CREATE TABLE IF NOT EXISTS lists (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            profile_id INTEGER, -- Lien vers la personne
            name TEXT NOT NULL,
            slug_admin TEXT UNIQUE NOT NULL,
            slug_public TEXT UNIQUE NOT NULL,
            slug_hub TEXT, -- Slug court pour les URLs /<profil>/<liste>, unique par profil
            is_surprise INTEGER DEFAULT 1,
            hub_visible INTEGER DEFAULT 0,
            archived_at DATETIME, -- Liste cloturee : grisee en bas de l'univers, plus reservable
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (profile_id) REFERENCES profiles(id) ON DELETE CASCADE
        )");

        // Table d'historique des slugs de profils (gèle les URLs publiques déjà partagées)
        $db->exec("CREATE TABLE IF NOT EXISTS profile_slug_history (
            slug TEXT PRIMARY KEY,
            profile_id INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        // Table des articles (items)
        $db->exec("CREATE TABLE IF NOT EXISTS items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            list_id INTEGER NOT NULL,
            title TEXT NOT NULL,
            description TEXT,
            image_url TEXT,
            url TEXT,
            price REAL,
            currency TEXT DEFAULT 'EUR',
            price_eur REAL,
            category TEXT,
            priority INTEGER DEFAULT 1,
            position INTEGER DEFAULT 0,
            is_taken INTEGER DEFAULT 0,
            taken_by TEXT,
            donor_email TEXT,
            donor_token TEXT,
            given_at DATETIME, -- Marque « offert » par le donateur
            FOREIGN KEY (list_id) REFERENCES lists(id) ON DELETE CASCADE
        )");

        return "La base de données Wishi est prête !";
    }
}
