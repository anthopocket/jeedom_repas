<?php
/* Plugin repas : exécute une demande à l'IA en arrière-plan (ligne de commande, sans limite de temps d'Apache). */
if (php_sapi_name() !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    exit;
}
require_once __DIR__ . '/../../../../core/php/core.inc.php';
require_once __DIR__ . '/../class/repas.class.php';
set_time_limit(0);
try {
    repasClaude::executer($argv[1] ?? '');
} catch (Exception $e) {
    log::add('repas', 'warning', 'Tâche IA : ' . $e->getMessage());
}
