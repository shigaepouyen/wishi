<?php
namespace App\Utils;

/**
 * Cadeaux reserves puis retires par la personne gatee (souhait, liste ou univers supprime,
 * reservations remises a zero). La trace reste sur la page « Mes cadeaux » du donateur, pour
 * qu'il ne l'achete pas pour rien. La personne gatee n'en voit rien.
 */
class WithdrawnGifts {
    public const DELETED = 'supprime';
    public const RESET = 'remis';

    private const KEEP_DAYS = 180;

    /** A appeler juste avant la suppression. $where : i.id (souhait), l.id (liste) ou p.id (univers). */
    public static function record(string $where, int $id, string $reason): void {
        $db = Database::getConnection();
        $db->prepare("INSERT INTO withdrawn_gifts (donor_token, donor_email, title, image_url, url, owner_name, owner_emoji, reason)
            SELECT i.donor_token, i.donor_email, i.title, i.image_url, i.url, p.name, p.emoji, ?
            FROM items i
            JOIN lists l ON i.list_id = l.id
            JOIN profiles p ON l.profile_id = p.id
            WHERE i.is_taken = 1 AND i.given_at IS NULL AND l.archived_at IS NULL
              AND (i.donor_token IS NOT NULL OR i.donor_email IS NOT NULL)
              AND $where = ?")->execute([$reason, $id]);
        $db->exec("DELETE FROM withdrawn_gifts WHERE withdrawn_at < datetime('now', '-" . self::KEEP_DAYS . " days')");
    }
}
