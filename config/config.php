<?php
// Réglages de Wishi, sans secret (fichier versionné et déployé).

return [
    // Adresse du site, utilisée dans les e-mails. Jamais déduite de la requête :
    // un en-tête Host falsifié enverrait le lien personnel vers un autre site.
    'site_url' => 'https://wishi.shi-ga.net',

    // Expéditeur des e-mails (lien vers « Mes cadeaux »)
    'mail_from' => 'noreply@wishi.shi-ga.net',
];
