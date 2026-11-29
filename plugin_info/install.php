<?php
require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
require_once dirname(__FILE__) . '/../core/class/repas.class.php';

function repas_install() {
    repas::installDb();
    repas::initConfig();
    repas::goutsDepart();
    repas::ensureEqLogic();
}

function repas_update() {
    config::save('version_base', 0, 'repas');
    repas::verifierBase();
    repas::installDb();
    repas::initConfig();
    repas::retirerClaude();
    repas::ensureEqLogic();
    foreach (eqLogic::byType('repas') as $eqLogic) {
        $eqLogic->save(); // recrée les commandes manquantes
    }
}

function repas_remove() {
    // Les tables repas_* sont volontairement conservées (stock, recettes, favoris).
    // Pour tout effacer : DROP TABLE repas_gout, repas_stock, repas_recette, repas_menu;
}
