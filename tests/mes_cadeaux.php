<?php
// Tests de « Mes cadeaux » : php tests/mes_cadeaux.php (après composer install)
// Tout se passe dans une copie temporaire : ni data/ ni de vrais e-mails.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/wishi-test-' . bin2hex(random_bytes(4));
mkdir("$tmp/data", 0755, true);
foreach (['public', 'src', 'views', 'config', 'vendor', 'scripts'] as $item) {
    exec('cp -R ' . escapeshellarg("$root/$item") . ' ' . escapeshellarg("$tmp/$item"));
}
exec(PHP_BINARY . ' ' . escapeshellarg("$tmp/scripts/migrate.php") . ' 2>&1');
file_put_contents("$tmp/sendmail.sh", "#!/bin/sh\ncat >> '$tmp/mails.txt'\n");
chmod("$tmp/sendmail.sh", 0755);
$port = random_int(20000, 40000);
$server = proc_open([PHP_BINARY, '-d', "sendmail_path=$tmp/sendmail.sh", '-S', "127.0.0.1:$port", '-t', "$tmp/public"],
    [['file', '/dev/null', 'r'], ['file', "$tmp/server.log", 'w'], ['file', "$tmp/server.log", 'a']], $pipes);
register_shutdown_function(function () use ($server, $tmp) {
    proc_terminate($server);
    exec('rm -rf ' . escapeshellarg($tmp));
});
usleep(700000);

$failures = 0;
function check($label, $ok) {
    global $failures;
    echo ($ok ? '  ok    ' : '  ECHEC ') . $label . "\n";
    if (!$ok) $failures++;
}
/** Requête d'un visiteur (un nom = un navigateur, avec ses propres cookies). */
function http($who, $path, $json = null, $headers = []) {
    global $port, $tmp;
    $ch = curl_init("http://127.0.0.1:$port/$path");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_COOKIEJAR => "$tmp/cookies-$who", CURLOPT_COOKIEFILE => "$tmp/cookies-$who"]);
    if ($json !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json));
        curl_setopt($ch, CURLOPT_HTTPHEADER, array_merge(['Content-Type: application/json'], $headers));
    }
    $body = (string)curl_exec($ch);
    unset($ch); // écrit les cookies
    return $body;
}
function gifts($who) { return http($who, 'mes-cadeaux.php'); }
function admin($path, $json) {
    preg_match('/WISHI_CSRF\s*=\s*"([^"]+)"/', http('proprio', 'universe.php?id=1'), $m);
    return json_decode(http('proprio', "api/$path.php", $json, ['X-CSRF-Token: ' . ($m[1] ?? '')]), true);
}
function reserve($who, $item, $email = '') {
    return json_decode(http($who, 'api/mark_taken.php', ['item_id' => $item, 'name' => ucfirst($who), 'email' => $email]), true);
}
function mails() { global $tmp; return (string)@file_get_contents("$tmp/mails.txt"); }

$db = new PDO("sqlite:$tmp/data/database.sqlite");
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("INSERT INTO lists (id, profile_id, name, slug_admin, slug_public, slug_hub, is_surprise, hub_visible) VALUES
    (1, 1, 'Surprise', 'a1', 'p1', 'surprise', 1, 1), (2, 1, 'Ouverte', 'a2', 'p2', 'ouverte', 0, 1), (3, 1, 'Vieille', 'a3', 'p3', 'vieille', 0, 1)");
foreach (['Velo rouge' => 1, 'Livre bleu' => 1, 'Puzzle vert' => 2, 'Lampe jaune' => 2, 'Echarpe grise' => 3] as $title => $list) {
    $db->prepare('INSERT INTO items (list_id, title, url) VALUES (?, ?, ?)')->execute([$list, $title, 'https://example.org/']);
}
admin('login_profile', ['profile_id' => 1, 'pin' => '0000']);

echo "Un email saisi ne montre rien\n";
check('Mamie réserve', reserve('mamie', 1, 'mamie@example.org')['success'] ?? false);
check('elle voit son cadeau', str_contains(gifts('mamie'), 'Velo rouge'));
check('un curieux réserve avec son email', reserve('curieux', 2, 'Mamie@example.org')['success'] ?? false);
check('il ne voit que son propre cadeau', !str_contains(gifts('curieux'), 'Velo rouge') && str_contains(gifts('curieux'), 'Livre bleu'));
$known = http('curieux', 'api/find_gifts.php', ['email' => 'mamie@example.org']);
$unknown = http('curieux', 'api/find_gifts.php', ['email' => 'personne@example.org']);
check('même réponse, que l\'email soit connu ou non', $known === $unknown && str_contains($known, 'success'));
check('toujours rien de plus à l\'écran', !str_contains(gifts('curieux'), 'Velo rouge'));
$cancel = json_decode(http('curieux', 'api/cancel_reservation.php', ['item_id' => 1]), true);
check('il ne peut pas annuler la réservation de Mamie', isset($cancel['error']));

echo "Lien reçu par email\n";
$count = preg_match_all('#http://127\.0\.0\.1:\d+/(mes-cadeaux)\?m=([a-f0-9]{32})#', mails(), $m);
check('un seul email, à la bonne adresse', $count === 1 && str_contains(mails(), 'To: mamie@example.org') && !str_contains(mails(), 'personne@'));
$page = http('tablette', 'mes-cadeaux.php?m=' . ($m[2][0] ?? ''));
check('le lien ouvre les cadeaux sur un autre appareil', str_contains(gifts('tablette'), 'Velo rouge'));
check('le premier appareil les garde', str_contains(gifts('mamie'), 'Velo rouge'));
check('un faux lien n\'ouvre rien', str_contains(http('autre', 'mes-cadeaux.php?m=' . str_repeat('a', 32)), 'a expiré'));
for ($i = 0; $i < 6; $i++) $last = http('curieux', 'api/find_gifts.php', ['email' => 'mamie@example.org']);
check('les demandes répétées sont freinées', str_contains($last, 'essais'));

echo "Suppression d'un cadeau réservé\n";
reserve('papi', 3);
reserve('papi', 4);
reserve('papi', 5);
$surprise = http('proprio', 'list.php?id=1');
$open = http('proprio', 'list.php?id=2');
check('mode surprise : avertissement général, sans rien révéler', str_contains($surprise, 'peut-être déjà réservé') && !str_contains($surprise, 'Mamie') && !str_contains($surprise, 'Curieux'));
check('aucune donnée des donateurs dans le code de la page', !preg_match('/donor_token|donor_email|is_taken|mamie@/', $surprise . $open));
check('sans surprise : la fenêtre dit qui a réservé', str_contains($open, 'confirmDeletion(3, &quot;Papi&quot;)'));
check('suppression du souhait', admin('delete_item', ['id' => 1])['success'] ?? false);
check('Mamie est prévenue, sur ses deux appareils', str_contains(gifts('mamie'), 'plus sur la liste') && str_contains(gifts('tablette'), 'Velo rouge'));
check('le bouton des listes le signale', str_contains(http('mamie', 'view.php?s=p2'), 'Du changement'));
check('le curieux n\'en voit rien', !str_contains(gifts('curieux'), 'Velo rouge'));
$id = (int)$db->query("SELECT id FROM withdrawn_gifts WHERE title = 'Velo rouge'")->fetchColumn();
http('curieux', 'api/dismiss_withdrawn.php', ['id' => $id]);
check('il ne peut pas effacer l\'avertissement', str_contains(gifts('mamie'), 'Velo rouge'));
http('mamie', 'api/dismiss_withdrawn.php', ['id' => $id]);
check('« J\'ai compris » le retire', !str_contains(gifts('mamie'), 'Velo rouge'));

check('réservations remises à zéro', admin('reset_list', ['id' => 2])['success'] ?? false);
check('Papi sait que sa réservation est annulée', str_contains(gifts('papi'), 'a été annulée'));
check('liste supprimée', admin('delete_list', ['id' => 3])['success'] ?? false);
check('Papi est prévenu pour la liste supprimée', str_contains(gifts('papi'), 'Echarpe grise') && str_contains(gifts('papi'), 'plus sur la liste'));
admin('delete_item', ['id' => 3]);
check('un souhait libre ne laisse pas de trace', (int)$db->query("SELECT COUNT(*) FROM withdrawn_gifts WHERE title = 'Puzzle vert'")->fetchColumn() === 1);
check('univers supprimé', admin('delete_profile', ['id' => 1])['success'] ?? false);
check('le curieux est prévenu à son tour', str_contains(gifts('curieux'), 'Livre bleu') && str_contains(gifts('curieux'), 'plus sur la liste'));

preg_match_all('/PHP (Warning|Fatal|Notice|Parse).*/', (string)file_get_contents("$tmp/server.log"), $errors);
check('aucune erreur PHP', !$errors[0]);
echo implode("\n", array_unique($errors[0]));

echo $failures ? "\n$failures échec(s)\n" : "\nTout est vert\n";
exit($failures ? 1 : 0);
