<?php
try {
    require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
    include_file('core', 'authentification', 'php');

    if (!isConnect()) {
        throw new Exception(__('401 - Accès non autorisé', __FILE__));
    }

    ajax::init();
    // charge repas.class.php et ses classes (repasCourses, repasGen, repasClaude), même si l'action n'appelle pas repas:: en premier
    require_once dirname(__FILE__) . '/../class/repas.class.php';
    repas::verifierBase();
    $action = init('action');

    $jsonParam = function ($name) {
        $v = json_decode((string) init($name), true);
        if (!is_array($v)) {
            throw new Exception(__('Paramètre invalide', __FILE__) . ' : ' . $name);
        }
        return $v;
    };
    $fin = function ($result = '') {
        repas::refreshInfos();
        ajax::success($result);
    };

    switch ($action) {
        /* ---- lecture ---- */
        case 'versionPlan':
            ajax::success(repas::versionPlan(intval(init('id'))));

        case 'getAll':
            ajax::success(repas::getAll(min(0, intval(init('offset', 0)))));

        case 'tuile':
            ajax::success(repas::donneesTuile());

        case 'getPlan':
            ajax::success(repas::getPlan());

        /* ---- plan (admin) ---- */
        case 'savePlan':
            if (!isConnect('admin')) {
                throw new Exception(__('401 - Accès non autorisé', __FILE__));
            }
            repas::savePlan($jsonParam('plan'));
            $fin();

        case 'resetPlan':
            if (!isConnect('admin')) {
                throw new Exception(__('401 - Accès non autorisé', __FILE__));
            }
            repas::savePlan(repas::defaultPlan());
            $fin(repas::getPlan());

        /* ---- goûts et préférences ---- */
        case 'addGout':
            repas::addGout(init('nom'), init('type'), init('remplace'));
            $fin();

        case 'setRemplace':
            repas::setRemplace(init('id'), init('remplace'));
            $fin();

        case 'delGout':
            repas::delGout(init('id'));
            $fin();

        case 'savePrefs':
            repas::savePrefs($jsonParam('prefs'));
            $fin();

        /* ---- stock ---- */
        case 'saveStock':
            repas::saveStock($jsonParam('stock'));
            $fin();

        case 'addQty':
            repas::addQty(init('id'), init('delta'));
            $fin();

        case 'delStock':
            repas::delStock(init('id'));
            $fin();

        /* ---- recettes ---- */
        case 'saveRecette':
            $fin(repas::saveRecette($jsonParam('recette')));

        case 'delRecette':
            repas::delRecette(init('id'));
            $fin();

        case 'memoireAjouter':
            $fin(repasMemoire::ajouter(init('texte'), 'moi', 'écrit par toi'));
        case 'memoireModifier':
            repasMemoire::modifier(init('id'), init('texte'));
            repasMemoire::valider(init('id')); // corrigée par lui : elle devient la sienne
            $fin();
        case 'memoireSupprimer':
            repasMemoire::supprimer(init('id'));
            $fin();
        case 'memoireValider':
            repasMemoire::valider(init('id'));
            $fin();

        case 'agendaDetection':
            $fin(repas::agendaDetection());

        case 'composer':
            // assemblage choisi à la main (protéine + légumes + féculent), éventuellement placé au menu
            $id = repasAssemblage::composer(init('p'), init('l'), init('f'));
            if (init('jour') !== '' && init('moment') !== '') {
                repas::setMenu(init('jour'), init('moment'), $id);
            }
            $fin($id);

        case 'avisRecette':
            repas::avisRecette(init('id'), init('avis'));
            $fin();

        case 'noteRecette':
            repas::noteRecette(init('id'), init('note'));
            $fin();

        /* ---- menu ---- */
        case 'setMenu':
            repas::setMenu(init('jour'), init('moment'), init('recette_id'), init('texte', null));
            $fin();

        case 'setGamelle':
            repas::setGamelle(init('jour'), intval(init('nb', 1)));
            repas::refreshInfos();
            $fin();

        case 'setCouverts':
            repas::setCouverts(init('jour'), init('moment'), init('valeur'));
            $fin();

        case 'valider':
            repas::validerRepas(init('jour'), init('moment'));
            $fin();

        case 'annuler':
            repas::annulerRepas(init('jour'), init('moment'));
            $fin();

        case 'changer':
            $r = repas::changerRepas(init('jour'), init('moment'));
            $fin($r['nom']);

        /* ---- liste de courses ---- */
        case 'aliasSupprimer':
            repasCourses::oublierAlias(init('cle'));
            $fin();

        case 'genererCourses':
            repasCourses::generer(init('semaine'));
            $fin();

        case 'cocher':
            repasCourses::cocher(init('id'), init('dlc'), init('achat'), init('achat_u'));
            $fin();

        case 'condAjouter':
            repasCourses::setConditionnement(init('nom'), init('q'), init('u'));
            $fin();

        case 'condSupprimer':
            repasCourses::delConditionnement(init('cle'));
            $fin();

        case 'congeler':
            repasCourses::congeler(init('id'), init('q'));
            $fin();

        case 'decocher':
            repasCourses::decocher(init('id'));
            $fin();

        case 'ajouterCourse':
            repasCourses::ajouter(init('semaine'), init('nom'), init('quantite'), init('unite'));
            $fin();

        case 'delCourse':
            repasCourses::supprimer(init('id'));
            $fin();

        /* ---- génération de la semaine ---- */
        case 'genererSemaine':
            if (intval(init('offset', 0)) != 0) {
                throw new Exception(__('Les menus se font une semaine à la fois : seulement la semaine en cours', __FILE__));
            }
            $txt = repasGen::genererSemaine(0, init('ecraser') == 1);
            if (init('courses', 1) == 1) {
                repasCourses::generer(repas::semaine(0)['debut']);
            }
            $fin($txt);

        /* ---- Claude ---- */
        case 'claudeTester':
            @session_write_close(); // l'appel peut durer : ne bloque pas les autres pages de Jeedom
            ajax::success(repasClaude::tester());

        case 'claudeVerifier':
            @session_write_close();
            ajax::success(repasClaude::verifier(init('id')));

        case 'setMomentRecette':
            $m = init('moment');
            if (!in_array($m, array('midi', 'soir', 'tous'), true)) {
                throw new Exception(__('Moment inconnu', __FILE__));
            }
            $rr = repas::recette(init('id'));
            if ($rr === null) {
                throw new Exception(__('Recette introuvable', __FILE__));
            }
            if (in_array($rr['proteine'], repas::$_riches, true)) {
                $m = 'midi';
            }
            DB::Prepare("UPDATE repas_recette SET moment = :m WHERE id = :id", array('m' => $m, 'id' => intval($rr['id'])), DB::FETCH_TYPE_ROW);
            ajax::success($m);

        case 'iaConsignes':
            ajax::success(repasClaude::consignes(true));

        case 'iaRegimeDefaut':
            ajax::success(repasClaude::regimeDefaut());

        case 'iaLancer':
            $params = init('params');
            $params = is_string($params) ? json_decode($params, true) : $params;
            ajax::success(repasClaude::lancer(init('quoi'), is_array($params) ? $params : array()));

        case 'iaEtat':
            ajax::success(repasClaude::etatTache(init('tache')));

        case 'nuitRetirer':
            repasClaude::retirerPropositionNuit(init('uid'));
            ajax::success();

        case 'nuitMaintenant':
            ajax::success(repasClaude::nuitMaintenant());

        case 'nuitEnvie':
            ajax::success(repasClaude::envieNuit());

        case 'webTester':
            if (init('url') !== '') {
                config::save('web_url', init('url'), 'repas');
            }
            @session_write_close();
            $w = repasClaude::inspirationsWeb('recette lasagnes', 2);
            if (count($w) == 0) {
                throw new Exception('SearXNG répond, mais aucune recette lisible trouvée dans les premiers résultats');
            }
            ajax::success('OK : ' . implode(' · ', array_map(function ($x) {
                return $x['titre'] . ' (' . parse_url($x['url'], PHP_URL_HOST) . ', ' . count($x['ingredients']) . ' ingrédients)';
            }, $w)));

        case 'claudeProposer':
            @session_write_close();
            ajax::success(repasClaude::proposer(init('envie'), init('nb', 3), init('moment', 'tous')));

        case 'claudeAdapter':
            @session_write_close();
            $r = $jsonParam('recette');
            $ings = array();
            foreach (preg_split('/\r?\n/', (string) ($r['ingredients_txt'] ?? '')) as $l) {
                $p = repas::parseIngredient($l);
                if ($p !== null) {
                    $ings[] = $p;
                }
            }
            $r['ingredients'] = $ings;
            ajax::success(repasClaude::adapter($r, init('demande')));

        case 'viderMenus':
            $fin(repas::viderMenus(init('debut', ''), init('fin', '')));

        case 'exporterRecettes':
            ajax::success(repas::exporterRecettes());

        case 'importerRecettes':
            $fin(repas::importerRecettes(init('donnees')));

        case 'importRecettesBase':
            $fin(repas::importRecettesBase(true));
    }

    throw new Exception(__('Aucune méthode correspondante à', __FILE__) . ' : ' . $action);
} catch (Exception $e) {
    ajax::error(displayException($e), $e->getCode());
}
