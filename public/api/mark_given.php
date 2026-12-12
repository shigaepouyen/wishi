<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../vendor/autoload.php';

// Page « Mes cadeaux » : le donateur est reconnu par son cookie, comme pour l'annulation.
echo (new \App\Controllers\ItemController())->markGiven();
