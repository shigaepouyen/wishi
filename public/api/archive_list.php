<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../vendor/autoload.php';

\App\Utils\AdminAuth::start();
if ($error = \App\Utils\AdminAuth::ensureValidCsrfJson()) {
    echo $error;
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$id = (int)($input['id'] ?? 0);

if (!$id) {
    echo json_encode(['success' => false, 'error' => 'ID manquant']);
    exit;
}

echo (new \App\Controllers\ListController())->setArchived($id, !isset($input['archived']) || (bool)$input['archived']);
