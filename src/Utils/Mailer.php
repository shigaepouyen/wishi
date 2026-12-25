<?php
namespace App\Utils;

/** Envoi d'un e-mail en texte simple par la fonction mail() de l'hebergement. */
class Mailer {
    private static function config(): array {
        $config = require __DIR__ . '/../../config/config.php';
        return is_array($config) ? $config : [];
    }

    /** Adresse du site pour les liens envoyes par e-mail. En local, celle du serveur de test. */
    public static function siteUrl(): string {
        $host = (string)($_SERVER['HTTP_HOST'] ?? '');
        if (preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $host)) return 'http://' . $host;
        return rtrim((string)(self::config()['site_url'] ?? ''), '/');
    }

    public static function send(string $to, string $subject, string $body): bool {
        $from = (string)(self::config()['mail_from'] ?? '');
        $sent = mail($to, mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n"), $body, [
            'From' => 'Wishi <' . $from . '>',
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => '8bit',
            'Auto-Submitted' => 'auto-generated',
        ]);
        if (!$sent) error_log('Wishi : un e-mail n\'a pas pu partir.');
        return $sent;
    }
}
