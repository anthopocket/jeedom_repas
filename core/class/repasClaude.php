<?php
/* Plugin Repas — l'IA propose, adapte et vérifie les recettes, compose les menus et relit les courses.
 *
 * v12.0 : une seule IA, le plugin Agent Ollama (ollamaAgent::askDirect), qui parle à Ollama avec le modèle de l'agent choisi.
 * Les règles (régime, plan, vérifications) restent ici ; chaque recette est ramenée au plan par repas::adapterAuPlan.
 */

class repasClaude {

    /** Demande de nuit : l'IA a le droit de réfléchir longtemps (pas de « sans réflexion », délai long) */
    private static $nuit = false;

    /** Tâche de fond en cours (pour montrer l'avancement dans le panneau) */
    private static $tache = null;

    /** Avancement de la tâche en cours : phase (lecture, reflexion, ecriture, verification) et fin du texte reçu */
    public static function progres($p) {
        if (self::$tache === null) {
            return;
        }
        $f = self::fichierTache(self::$tache);
        $t = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
        if (!is_array($t) || ($t['etat'] ?? '') != 'en_cours') {
            return;
        }
        $t['progres'] = $p;
        self::ecrireTache($f, $t);
    }

    /* ----------------------------------------------------------------- installation et réglages */

    /** v11.8 : plugin Agent Ollama (ollamaAgent) installé et actif ? */
    public static function ollamaAgentPresent() {
        if (!class_exists('ollamaAgent')) {
            $f = __DIR__ . '/../../../ollamaAgent/core/class/ollamaAgent.class.php';
            if (!is_file($f)) {
                return false;
            }
            require_once $f;
        }
        try {
            $p = plugin::byId('ollamaAgent');
            return is_object($p) && $p->isActive() == 1 && method_exists('ollamaAgent', 'askDirect');
        } catch (Exception $e) {
            return false;
        }
    }

    /** Agent d'Agent Ollama choisi pour repas (sinon le premier de type Repas, sinon le premier actif) */
    public static function ollamaAgentEq() {
        if (!self::ollamaAgentPresent()) {
            return null;
        }
        $id = trim((string) config::byKey('ollamaagent_eq', 'repas', ''));
        if ($id !== '') {
            $eq = eqLogic::byId(intval($id));
            if (is_object($eq) && $eq->getEqType_name() == 'ollamaAgent') {
                return $eq;
            }
        }
        $premier = null;
        foreach ((array) eqLogic::byType('ollamaAgent', true) as $eq) {
            $type = is_callable(array($eq, 'agentType')) ? (string) $eq->agentType() : (string) $eq->getConfiguration('agent_type', '');
            if ($type == 'repas') {
                return $eq;
            }
            if ($premier === null) {
                $premier = $eq;
            }
        }
        return $premier;
    }

    /** Nom affiché dans le panneau (v12.6 : avec le moteur réellement utilisé) */
    public static function nom() {
        $eq = self::ollamaAgentEq();
        return is_object($eq) ? 'Majord\'IA « ' . $eq->getName() . ' »' : 'Majord\'IA';
    }

    /** Moteur que Majord'IA utilisera pour l'agent repas : « Claude » ou le modèle Ollama */
    public static function moteur() {
        $eq = self::ollamaAgentEq();
        if (is_object($eq) && class_exists('ollamaAgentClaude') && method_exists('ollamaAgentClaude', 'engineFor')) {
            try {
                $e = ollamaAgentClaude::engineFor($eq, '', false);
                if (($e['engine'] ?? '') == 'claude') {
                    return 'Claude';
                }
            } catch (Throwable $ex) {
            }
        }
        return self::modele();
    }

    public static function modele() {
        return self::modeleOllamaAgent();
    }

    /** Modèle pour Agent Ollama : celui réglé dans repas, sinon celui de l'agent choisi */
    private static function modeleOllamaAgent() {
        $a = trim((string) config::byKey('ollamaagent_modele', 'repas', ''));
        if ($a !== '') {
            return $a;
        }
        $eq = self::ollamaAgentEq();
        if (is_object($eq) && is_callable(array($eq, 'modelName'))) {
            return trim((string) $eq->modelName());
        }
        return is_object($eq) ? trim((string) $eq->getConfiguration('model', '')) : '';
    }

    /** Prêt à servir ? array(ok, raison) */
    public static function etat() {
        if (!self::ollamaAgentPresent()) {
            return array(false, 'Plugin Agent Ollama absent ou désactivé : installe-le et crée un agent de type Repas');
        }
        if (!is_object(self::ollamaAgentEq())) {
            return array(false, 'Aucun agent dans le plugin Agent Ollama : crée un agent de type Repas');
        }
        if (self::modele() === '') {
            return array(false, 'Modèle de l\'agent Ollama inconnu : choisis-le dans la configuration du plugin repas');
        }
        return array(true, self::nom());
    }

    /** Délai d'attente maximal d'une réponse (secondes) : réglable, plus long par défaut pour une IA locale */
    public static function delai() {
        $d = intval(config::byKey('ia_delai', 'repas', 0));
        if ($d <= 0) {
            $d = 900; // Ollama local : réponses longues sur processeur
        }
        return max(30, min(3600, $d));
    }

    /** Réponse JSON forcée (IA compatible OpenAI) : coché par défaut pour Ollama */
    public static function jsonForce() {
        return intval(config::byKey('ia_json', 'repas', 1)) == 1;
    }

    public static function appeler($prompt, $timeout = null, $json = true) {
        list($ok, $raison) = self::etat();
        if (!$ok) {
            throw new Exception($raison);
        }
        $timeout = $timeout ?: (self::$nuit ? max(self::delai(), intval(config::byKey('nuit_delai', 'repas', 3600))) : self::delai());
        @set_time_limit($timeout + 30);
        return self::appelOllamaAgent($prompt, $timeout, $json && self::jsonForce());
    }

    /**
     * v11.8 : par le plugin Agent Ollama (son adresse d'Ollama, le modèle de l'agent choisi).
     * askDirect renvoie le texte, ou un message d'erreur qu'on reconnaît.
     */
    private static function appelOllamaAgent($prompt, $timeout, $json) {
        $reflexion = intval(config::byKey('ia_sans_reflexion', 'repas', 1)) != 1 || (self::$nuit && intval(config::byKey('nuit_reflexion', 'repas', 1)) == 1);
        $opt = array(
            'think' => $reflexion,
            'num_ctx' => max(4096, intval(config::byKey('ollamaagent_ctx', 'repas', 16384))),
            'timeout' => max(60, intval($timeout)),
        );
        if ($json) {
            $opt['format'] = 'json';
        }
        // v12.6 : on donne l'agent à Majord'IA, pour que son « Moteur IA » s'applique (Claude ou Ollama) ;
        // sans agent, Majord'IA répond toujours par Ollama
        $eq = self::ollamaAgentEq();
        if (is_object($eq)) {
            $opt['agent'] = intval($eq->getId());
        }
        // l'analyse d'image des caméras passe en premier, si l'agent le permet
        if (is_callable(array('ollamaAgent', 'waitPriority'))) {
            try {
                ollamaAgent::waitPriority();
            } catch (Exception $e) {
            }
        }
        self::progres(array('phase' => $reflexion ? 'reflexion' : 'lecture', 'texte' => self::nom() . ' (' . self::moteur() . ')…', 'reflexion' => ''));
        $debut = time();
        $r = ollamaAgent::askDirect($prompt, '', self::modele(), '', $opt);
        $r = trim((string) $r);
        if ($r === '' || preg_match("/^(Erreur|Aucune réponse reçue d'Ollama)/u", $r)) {
            throw new Exception('Agent Ollama : ' . ($r !== '' ? $r : 'réponse vide'));
        }
        self::progres(array('phase' => 'verification', 'texte' => '', 'reflexion' => ''));
        log::add('repas', 'info', self::nom() . ' : réponse en ' . (time() - $debut) . ' s');
        return trim(preg_replace('#<think>.*?</think>#s', '', $r));
    }

    /** Premier objet JSON trouvé dans la réponse (Claude peut l'entourer de ```json) */
    public static function json($txt) {
        $txt = (string) $txt;
        $a = strpos($txt, '{');
        $b = strrpos($txt, '}');
        if ($a === false || $b === false || $b < $a) {
            throw new Exception(self::nom() . ' n\'a pas renvoyé de réponse lisible');
        }
        $d = json_decode(substr($txt, $a, $b - $a + 1), true);
        if (!is_array($d)) {
            throw new Exception(self::nom() . ' n\'a pas renvoyé de réponse lisible');
        }
        return $d;
    }

    public static function tester() {
        $t = trim(self::appeler('Réponds seulement : OK', min(self::delai(), 600), false));
        return self::nom() . ' répond (modèle ' . self::modele() . ') : ' . mb_substr($t, 0, 80);
    }

    /* ----------------------------------------------------------------- tâches de fond (une IA locale peut mettre plus de 5 min) */

    private static function dossierTaches() {
        $d = jeedom::getTmpFolder('repas') . '/ia';
        if (!is_dir($d)) {
            @mkdir($d, 0770, true);
        }
        return $d;
    }

    /** Lance une demande (proposer, adapter, verifier, tester) en arrière-plan ; renvoie son identifiant */
    public static function lancer($action, $params) {
        if (!in_array($action, array('proposer', 'adapter', 'verifier', 'tester', 'semaine', 'nuit', 'courses', 'sauces'), true)) {
            throw new Exception('Demande inconnue');
        }
        list($ok, $raison) = self::etat();
        if (!$ok) {
            throw new Exception($raison);
        }
        $dir = self::dossierTaches();
        foreach ((array) glob($dir . '/*.json') as $f) {
            if (filemtime($f) < time() - 86400) {
                @unlink($f); // ménage : tâches de plus d'un jour
            }
        }
        $id = date('YmdHis') . '_' . substr(md5(uniqid('', true)), 0, 8);
        file_put_contents($dir . '/' . $id . '.json', json_encode(array('action' => $action, 'params' => $params, 'etat' => 'attente', 'debut' => time(), 'delai' => (!empty($params['nuit']) || in_array($action, array('semaine', 'nuit'), true)) ? max(self::delai(), intval(config::byKey('nuit_delai', 'repas', 3600))) : self::delai()), JSON_UNESCAPED_UNICODE));
        $script = realpath(__DIR__ . '/../php/ia_tache.php');
        exec('nohup php ' . escapeshellarg($script) . ' ' . escapeshellarg($id) . ' >> ' . escapeshellarg(log::getPathToLog('repas')) . ' 2>&1 &');
        return $id;
    }

    /** Exécutée par core/php/ia_tache.php (ligne de commande, sans limite de temps du serveur web) */
    public static function executer($id) {
        $f = self::fichierTache($id);
        $t = json_decode((string) file_get_contents($f), true);
        $t['etat'] = 'en_cours';
        self::ecrireTache($f, $t);
        $p = (array) ($t['params'] ?? array());
        self::$nuit = !empty($p['nuit']);
        self::$tache = $id;
        try {
            switch ($t['action']) {
                case 'proposer':
                    $res = self::proposer($p['envie'] ?? '', $p['nb'] ?? 3, $p['moment'] ?? 'tous', $p['type'] ?? 'plat');
                    // v12.3 : gardées côté Jeedom (même si le panneau a été fermé) jusqu'à Enregistrer ou Écarter
                    self::garderPropositionsNuit($res, self::$nuit);
                    break;
                case 'adapter':
                    $res = self::adapterFormulaire((array) ($p['recette'] ?? array()), $p['demande'] ?? '');
                    break;
                case 'verifier':
                    $res = self::verifier($p['id'] ?? 0);
                    break;
                case 'semaine':
                    $res = self::agentActif()
                        ? repasAgent::menuSemaine($p['offset'] ?? 0, $p['refaire'] ?? 0)
                        : self::menuSemaine($p['offset'] ?? 0, $p['refaire'] ?? 0);
                    self::relireCourses($p['offset'] ?? 0, $res);
                    break;
                case 'courses':
                    $res = repasCourses::ameliorerIA(repas::semaine(intval($p['offset'] ?? 0))['debut']);
                    break;
                case 'sauces':
                    $res = self::relierSauces(intval($p['max'] ?? 8));
                    break;
                case 'nuit':
                    $res = self::travailNuit($p);
                    break;
                default:
                    $res = self::tester();
            }
            $t['etat'] = 'fini';
            $t['resultat'] = $res;
        } catch (Exception $e) {
            $t['etat'] = 'erreur';
            $t['message'] = $e->getMessage();
            log::add('repas', 'warning', self::nom() . ' (' . $t['action'] . ') : ' . $e->getMessage());
            if (self::$nuit && $t['action'] != 'nuit') {
                repasGen::setEtat('Propositions de la nuit : échec (' . $e->getMessage() . ')');
            }
        }
        $t['fin'] = time();
        self::ecrireTache($f, $t);
    }

    /** Où en est une demande : attente / en_cours / fini (avec resultat) / erreur (avec message) */
    public static function etatTache($id) {
        $f = self::fichierTache($id);
        if (!is_file($f)) {
            throw new Exception('Demande introuvable');
        }
        $t = json_decode((string) file_get_contents($f), true);
        $out = array('etat' => $t['etat'] ?? 'attente', 'depuis' => time() - intval($t['debut'] ?? time()), 'delai' => intval($t['delai'] ?? 240),
            'progres' => $t['progres'] ?? null, 'ia' => self::nom(), 'flux' => 0);
        // v12.3 : le résultat reste lisible (tablette et PC peuvent suivre la même demande) ; marqué « vu » à la 1re lecture
        if ($out['etat'] == 'fini') {
            $out['resultat'] = $t['resultat'] ?? null;
        } elseif ($out['etat'] == 'erreur') {
            $out['message'] = $t['message'] ?? 'erreur';
        } elseif ($out['depuis'] > $out['delai'] + 120) {
            $out['etat'] = 'erreur';
            $out['message'] = self::nom() . ' n\'a pas répondu à temps';
            $t['etat'] = 'erreur';
            $t['message'] = $out['message'];
        }
        if (in_array($out['etat'], array('fini', 'erreur'), true) && empty($t['vu'])) {
            $t['vu'] = time();
            self::ecrireTache($f, $t);
        }
        return $out;
    }

    /** Écriture atomique (le panneau lit le fichier pendant que la tâche l'écrit) */
    private static function ecrireTache($f, $t) {
        $tmp = $f . '.' . getmypid() . '.tmp';
        file_put_contents($tmp, json_encode($t, JSON_UNESCAPED_UNICODE));
        @rename($tmp, $f);
    }

    private static function fichierTache($id) {
        if (!preg_match('/^\d{14}_[0-9a-f]{8}$/', (string) $id)) {
            throw new Exception('Demande inconnue');
        }
        return self::dossierTaches() . '/' . $id . '.json';
    }

    /* ----------------------------------------------------------------- inspiration sur le web (SearXNG) */

    public static function webActif() {
        return intval(config::byKey('web_actif', 'repas', 0)) == 1 && trim((string) config::byKey('web_url', 'repas', '')) !== '';
    }

    /** v11.5 : sites préférés (réglage), sans « https:// » ni chemin */
    public static function sitesPreferes() {
        $out = array();
        foreach (preg_split('/[\r\n,; ]+/', (string) config::byKey('web_sites', 'repas', '')) as $l) {
            $h = strtolower(trim($l));
            if ($h === '') continue;
            if (strpos($h, '//') !== false) $h = (string) parse_url($h, PHP_URL_HOST);
            $h = preg_replace('#^www\.#', '', explode('/', $h)[0]);
            if ($h !== '') $out[$h] = true;
        }
        return array_keys($out);
    }

    private static function hotePrefere($hote) {
        $hote = preg_replace('#^www\.#', '', strtolower((string) $hote));
        foreach (self::sitesPreferes() as $p) {
            if ($hote === $p || substr($hote, -strlen('.' . $p)) === '.' . $p) return true;
        }
        return false;
    }

    /** v12.2 : nombre de sites préférés fouillés à chaque recherche (1 = rapide, 4 = approfondie, 20 = très approfondie) */
    public static function profondeurWeb() {
        $p = intval(config::byKey('web_profondeur', 'repas', 4));
        return max(1, min(20, $p == 8 ? 20 : $p)); // ancien « 8 » = très approfondie = 20 sites
    }

    private static function requeteWeb($envie, $moment) {
        $q = self::requeteWebBase($envie, $moment);
        $sites = self::sitesPreferes();
        if (count($sites)) {
            shuffle($sites); // tous les sites passent à tour de rôle d'une recherche à l'autre
            // d'abord plusieurs sites préférés (SearXNG comprend « site: »), puis la recherche normale
            $par = array();
            foreach (array_slice($sites, 0, self::profondeurWeb()) as $site) {
                $par[] = $q[0] . ' site:' . $site;
            }
            $q = array_merge($par, $q);
        }
        return $q;
    }

    /**
     * v12.2 : recherche approfondie. Le plugin lit plus de recettes qu'il n'en faut (une par site),
     * puis garde pour l'IA les plus proches de la demande, sans ce que tu n'aimes pas, et pas trop compliquées.
     */
    private static function trierInspirations($cands, $envie, $nb) {
        $mots = array_values(array_filter(explode(' ', repas::norm($envie)), function ($m) {
            return mb_strlen($m) > 3 && !in_array($m, array('recette', 'recettes', 'plat', 'plats', 'avec', 'pour', 'leger', 'legere', 'facile', 'rapide', 'maison', 'soir', 'midi'), true);
        }));
        $naime = array();
        foreach (repas::gouts() as $g) {
            if ($g['type'] == 'naime_pas') $naime[] = $g['nom'];
        }
        foreach ($cands as $i => &$c) {
            $titre = ' ' . repas::norm($c['titre']) . ' ';
            $tout = $titre . ' ' . repas::norm(implode(' ', $c['ingredients']));
            $sc = 0;
            foreach ($mots as $m) {
                if (strpos($titre, ' ' . repas::singulier($m)) !== false || strpos($titre, ' ' . $m) !== false) $sc += 3;
                elseif (strpos($tout, repas::singulier($m)) !== false) $sc += 1;
            }
            foreach ($naime as $n) {
                if (repas::contient($tout, $n)) $sc -= 4;
            }
            $ni = count($c['ingredients']);
            $sc += $ni <= 12 ? 1 : ($ni > 18 ? -1 : 0);
            if (self::hotePrefere(parse_url((string) $c['url'], PHP_URL_HOST))) $sc += 1;
            if (!empty($c['texte'])) $sc -= 0.5; // lue dans le texte de la page : un peu moins sûre
            $c['_score'] = $sc - $i * 0.01; // à égalité, l'ordre de la recherche
        }
        unset($c);
        usort($cands, function ($a, $b) {
            return $b['_score'] <=> $a['_score'];
        });
        $out = array_slice($cands, 0, $nb);
        foreach ($out as &$c) unset($c['_score']);
        return $out;
    }

    /** Lien collé depuis Facebook, Instagram… : on retire les paramètres de suivi (fbclid, utm_…) */
    public static function nettoyerLien($url) {
        $p = parse_url($url);
        if (!$p || empty($p['host'])) return $url;
        $q = array();
        if (!empty($p['query'])) {
            parse_str($p['query'], $q);
            foreach (array_keys($q) as $k) {
                if (preg_match('/^(fbclid|gclid|igshid|mc_[a-z]+|utm_[a-z]+|_ga|si|ref)$/i', $k)) unset($q[$k]);
            }
        }
        return ($p['scheme'] ?? 'https') . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '') . ($p['path'] ?? '/')
            . (count($q) ? '?' . http_build_query($q) : '');
    }

    /** Recherches à faire : ta demande, sinon des plats précis (ce qui manque dans le carnet × légume de saison) */
    private static function requeteWebBase($envie, $moment) {
        if ($envie !== '' && mb_strlen($envie) < 120) {
            $q = array('recette ' . $envie);
            if (!preg_match('/marmiton/i', $envie)) {
                $q[] = 'recette ' . $envie . ' marmiton'; // 2e recherche si la 1re ne donne pas assez de recettes lisibles
            }
            return $q;
        }
        $t = trim((string) config::byKey('nuit_envie', 'repas', ''));
        if ($t !== '') {
            return array('recette ' . mb_substr($t, 0, 80));
        }
        $saison = repasGen::saison(intval(date('n')));
        shuffle($saison);
        $q = array();
        try {
            $manque = array_values(array_filter(repasGen::couverture()['detail'], function ($x) {
                return $x['n'] < $x['cible'] && !in_array('legumineuses', (array) $x['prot'], true);
            }));
            shuffle($manque);
            foreach (array_slice($manque, 0, 3) as $k => $x) {
                $mots = (array) $x['mots'];
                $mot = preg_replace('/ (léger|légère|légumes)$/u', '', $mots[array_rand($mots)]);
                $q[] = 'recette ' . $mot . ' ' . ($saison[$k % count($saison)] ?? 'légumes');
            }
        } catch (Exception $e) {
        }
        if (count($q) == 0) {
            $q[] = 'recette poulet ' . ($saison[0] ?? 'légumes');
            $q[] = 'recette poisson ' . ($saison[1] ?? 'légumes');
        }
        return $q;
    }

    private static function httpGet($url, $timeout = 15) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 4, CURLOPT_TIMEOUT => $timeout, CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => array('Accept-Language: fr-FR,fr;q=0.9', 'User-Agent: Mozilla/5.0 (X11; Linux x86_64) JeedomRepas/1.0'),
        ));
        $r = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return array($r === false ? '' : (string) $r, $code);
    }

    /** Recherche SearXNG puis lecture des recettes (données « Recipe » des pages : ingrédients et étapes) */
    public static function inspirationsWeb($requetes, $nb = 3, $envie = '') {
        $out = array();
        $vus = array();
        $lus = 0;
        $liste = array_values((array) $requetes);
        // recherche approfondie : on rassemble plus de candidates (une par site), puis on garde les meilleures
        $prof = self::profondeurWeb();
        $viser = $prof > 1 ? min(20, max($nb, $prof >= 20 ? $nb * 6 : $nb * 2)) : $nb;
        $parRequete = $prof >= 20 ? 1 : ($prof > 1 ? 2 : $viser); // 1 ou 2 recettes par recherche, pour varier les sites
        foreach ($liste as $i => $requete) {
            if (count($out) >= $viser) {
                break;
            }
            try {
                $lus += self::chercherWeb($requete, min($viser, count($out) + $parRequete), $out, $vus);
            } catch (Exception $e) {
                if (count($out) == 0 && $i == count($liste) - 1) {
                    throw $e;
                }
                log::add('repas', 'warning', 'Recherche web « ' . $requete . ' » : ' . $e->getMessage());
            }
        }
        $trouvees = count($out);
        if ($trouvees > $nb) {
            $out = self::trierInspirations($out, $envie, $nb);
        }
        self::progres(array('phase' => 'web', 'texte' => $trouvees . ' recette(s) trouvée(s) sur ' . $lus . ' page(s) lue(s), ' . count($out) . ' gardée(s), envoi à ' . self::nom() . '…'));
        log::add('repas', 'info', 'Recherche web « ' . implode(' » puis « ', $liste) . ' » : ' . $lus . ' page(s) lue(s), ' . $trouvees . ' recette(s), gardées : ' . implode(' ; ', array_column($out, 'url')));
        return $out;
    }

    /** Une recherche SearXNG : lit les pages une par une (une par site) jusqu'à avoir $nb recettes lisibles ; renvoie le nombre de pages lues */
    private static function chercherWeb($requete, $nb, &$out, &$vus) {
        $base = rtrim(trim((string) config::byKey('web_url', 'repas', '')), '/');
        self::progres(array('phase' => 'web', 'texte' => 'Cherche « ' . $requete . ' »…'));
        list($rep, $code) = self::httpGet($base . '/search?format=json&language=fr-FR&safesearch=1&q=' . rawurlencode($requete), 20);
        if ($code == 403) {
            throw new Exception('SearXNG refuse le format JSON : ajoute « json » dans search > formats de son settings.yml');
        }
        $d = json_decode($rep, true);
        if (!is_array($d) || !isset($d['results'])) {
            throw new Exception('SearXNG ne répond pas (HTTP ' . $code . ')');
        }
        $lus = 0;
        $res20 = array_slice((array) $d['results'], 0, 20);
        usort($res20, function ($a, $b) {
            return intval(self::hotePrefere(parse_url((string) ($b['url'] ?? ''), PHP_URL_HOST))) - intval(self::hotePrefere(parse_url((string) ($a['url'] ?? ''), PHP_URL_HOST)));
        });
        foreach ($res20 as $res) {
            if (count($out) >= $nb) {
                break;
            }
            $url = (string) ($res['url'] ?? '');
            $hote = (string) parse_url($url, PHP_URL_HOST);
            if ($url === '' || isset($vus[$hote]) || isset($vus['u ' . $url]) || preg_match('#(youtube|facebook|instagram|pinterest|tiktok|amazon)\.#i', $hote)) {
                continue; // une recette par site, pas de vidéos ni de réseaux sociaux
            }
            if ($lus >= 12) {
                break; // assez de pages lues pour cette recherche
            }
            $lus++;
            $vus['u ' . $url] = 1;
            self::progres(array('phase' => 'web', 'texte' => 'Lit ' . $hote . ' (' . (count($out) + 1) . '/' . $nb . ')…'));
            list($html, $c) = self::httpGet($url, 12);
            $r = $c == 200 ? self::recetteDansPage($html) : null;
            $cleT = $r !== null ? 't ' . repas::norm($r['titre']) : '';
            if ($r !== null && isset($vus[$cleT])) {
                $vus[$hote] = 1;
                continue; // même recette recopiée sur un autre site
            }
            if ($r !== null && count($r['ingredients']) >= 3) {
                $vus[$cleT] = 1;
                $r['url'] = $url;
                $out[] = $r;
                $vus[$hote] = 1; // une recette par site
            }
        }
        return $lus;
    }

    /** Données structurées schema.org « Recipe » (JSON-LD), présentes sur la plupart des sites de recettes */
    public static function recetteDansPage($html) {
        $r = self::recetteJsonLd($html);
        return $r !== null ? $r : self::recetteTexte($html);
    }

    /**
     * v11.5 : page sans données « Recipe » (blogs WordPress) : on lit le texte de l'article,
     * la liste sous « Ingrédients » et les étapes sous « Préparation ».
     */
    public static function recetteTexte($html) {
        $html = (string) $html;
        if ($html === '') return null;
        $titre = '';
        if (preg_match('#<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']+)#i', $html, $mt)) $titre = $mt[1];
        elseif (preg_match('#<h1[^>]*>(.*?)</h1>#si', $html, $mt)) $titre = $mt[1];
        $titre = trim(preg_replace('/\s*[|–-]\s*[^|–-]+$/u', '', html_entity_decode(strip_tags($titre), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $corps = $html;
        if (preg_match('#<article\b.*?</article>#si', $html, $ma)) $corps = $ma[0];
        elseif (preg_match('#<main\b.*?</main>#si', $html, $ma)) $corps = $ma[0];
        $corps = preg_replace('#<(script|style|noscript|nav|header|footer|aside|form|svg|iframe|figure)\b.*?</\1>#si', ' ', $corps);
        $corps = preg_replace('#<(br|/p|/li|/h[1-6]|/div|/tr|li|h[1-6])\b[^>]*>#i', "\n", $corps);
        $txt = html_entity_decode(strip_tags($corps), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lignes = array();
        foreach (preg_split('/\n+/', $txt) as $l) {
            $l = trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', $l));
            $l = trim(preg_replace('/^[•·\-–*▢☐✓✔]+\s*/u', '', $l));
            if ($l !== '') $lignes[] = $l;
        }
        $ing = array();
        $etapes = array();
        $zone = '';
        foreach ($lignes as $l) {
            $n = repas::norm($l);
            $court = mb_strlen($l) < 70;
            if ($court && preg_match('/^(les )?ingredients?\b/', $n)) { $zone = 'i'; continue; }
            if ($court && preg_match('/^(la )?(preparation|instructions?|etapes?|deroulement|recette pas a pas|realisation|methode)\b/', $n)) { $zone = 'e'; continue; }
            if ($court && $zone !== '' && preg_match('/^(astuces?|conseils?|variantes?|commentaires?|notes?|partager|vous aimerez|a propos|faq|questions|valeurs nutritionnelles|conclusion|pourquoi)\b/', $n)) {
                if ($zone === 'e' && count($etapes)) break;
                $zone = '';
                continue;
            }
            if ($zone === 'i' && mb_strlen($l) <= 160 && count($ing) < 30) {
                if (preg_match('/:$/u', $l) && $court) continue; // « Pour la sauce : »
                $ing[] = $l;
            } elseif ($zone === 'e' && mb_strlen($l) >= 12 && count($etapes) < 15) {
                $etapes[] = mb_substr($l, 0, 600);
            }
        }
        if (count($ing) < 3) return null;
        $portions = preg_match('/pour\s+(\d+)\s+(personnes?|portions?|parts?)/iu', $txt, $mp) ? $mp[1] . ' personnes' : '';
        return array('titre' => $titre !== '' ? $titre : 'Recette', 'portions' => $portions, 'ingredients' => $ing, 'etapes' => $etapes, 'texte' => 1);
    }

    private static function recetteJsonLd($html) {
        if (!preg_match_all('#<script[^>]+application/ld\+json[^>]*>(.*?)</script>#si', (string) $html, $m)) {
            return null;
        }
        foreach ($m[1] as $bloc) {
            $j = json_decode(html_entity_decode(trim($bloc), ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
            if ($j === null) {
                $j = json_decode(trim($bloc), true);
            }
            $r = self::chercherRecipe($j);
            if ($r === null) {
                continue;
            }
            $ings = array();
            foreach ((array) ($r['recipeIngredient'] ?? $r['ingredients'] ?? array()) as $i) {
                if (is_string($i) && trim($i) !== '') {
                    $ings[] = trim(strip_tags(html_entity_decode($i, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                }
            }
            $etapes = array();
            $aplatir = function ($x) use (&$aplatir, &$etapes) {
                if (is_string($x)) {
                    $etapes[] = trim(strip_tags(html_entity_decode($x, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                } elseif (is_array($x)) {
                    if (isset($x['text'])) {
                        $etapes[] = trim(strip_tags(html_entity_decode((string) $x['text'], ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                    } elseif (isset($x['itemListElement'])) {
                        $aplatir($x['itemListElement']);
                    } else {
                        foreach ($x as $y) {
                            $aplatir($y);
                        }
                    }
                }
            };
            $aplatir($r['recipeInstructions'] ?? array());
            if (count($ings) < 2) {
                continue;
            }
            $portions = $r['recipeYield'] ?? '';
            if (is_array($portions)) {
                $portions = implode(' ', array_filter($portions, 'is_scalar'));
            }
            return array('titre' => trim(strip_tags((string) ($r['name'] ?? 'Recette'))), 'portions' => trim((string) $portions),
                'ingredients' => array_slice($ings, 0, 25), 'etapes' => array_slice(array_filter($etapes), 0, 15));
        }
        return null;
    }

    private static function chercherRecipe($j) {
        if (!is_array($j)) {
            return null;
        }
        $type = $j['@type'] ?? null;
        if ($type === 'Recipe' || (is_array($type) && in_array('Recipe', $type, true))) {
            return $j;
        }
        foreach (isset($j['@graph']) ? (array) $j['@graph'] : (array_keys($j) === range(0, count($j) - 1) ? $j : array()) as $x) {
            $r = self::chercherRecipe($x);
            if ($r !== null) {
                return $r;
            }
        }
        return null;
    }

    /* ----------------------------------------------------------------- propositions de nuit */

    /**
     * Appelée par le cron horaire, à l'heure de la nuit choisie :
     * - la nuit avant le jour J : l'IA compose le menu de la semaine (si activé) ;
     * - propositions de recettes : la même nuit, ou chaque nuit selon le réglage.
     * Un seul travail à la fois : l'IA locale n'a pas à faire deux choses en même temps.
     */
    public static function cronNuit() {
        if (intval(date('G')) != intval(config::byKey('nuit_heure', 'repas', 2))) {
            return;
        }
        if (config::byKey('nuit_dernier', 'repas', '') == date('Y-m-d')) {
            return;
        }
        $veille = repasGen::joursAvantJ() == 0;
        $menu = $veille && intval(config::byKey('nuit_menu', 'repas', 1)) == 1;
        $prop = intval(config::byKey('nuit_actif', 'repas', 0)) == 1
            && ($veille || config::byKey('nuit_frequence', 'repas', 'veille') == 'chaque');
        if (!$menu && !$prop) {
            return;
        }
        list($ok, $raison) = self::etat();
        if (!$ok) {
            repasGen::setEtat('Travail de la nuit non lancé : ' . $raison . ($menu ? ' (la semaine sera calculée par le plugin)' : ''));
            return;
        }
        config::save('nuit_dernier', date('Y-m-d'), 'repas');
        if ($menu) {
            config::save('menu_ia_jour', date('Y-m-d'), 'repas'); // la génération du matin ne refait pas la semaine
        }
        self::lancer('nuit', array('menu' => $menu ? 1 : 0, 'proposer' => $prop ? 1 : 0, 'nuit' => 1));
        log::add('repas', 'info', 'Travail de la nuit lancé (' . self::nom() . ') : ' . ($menu ? 'menu de la semaine' : '') . ($menu && $prop ? ' + ' : '') . ($prop ? 'propositions' : ''));
    }

    /* ---------------- v12.5 : recettes reliées aux sauces maison ---------------- */

    /** Recettes reliées à une sauce par l'IA : id => array(sauce, date) ; l'ancienne version est gardée pour « Délier » */
    public static function saucesLiees() {
        $l = config::byKey('sauces_liees', 'repas', array());
        return is_array($l) ? $l : (json_decode((string) $l, true) ?: array());
    }

    /**
     * L'IA relit les recettes une à une (au plus $max par passage) : si l'une fait elle-même une sauce proche d'une de tes sauces maison,
     * les lignes de cette sauce sont remplacées par ta sauce (une ligne), et les étapes disent de l'ajouter.
     * Le plugin vérifie : pas de viande, de féculent ni de légume du plat retirés, quantité de sauce raisonnable.
     */
    public static function relierSauces($max = 8) {
        $sauces = repas::sauces();
        if (!count($sauces)) {
            throw new Exception('Aucune sauce dans le carnet : ajoute-en (Recettes → Sorte : Sauce) ou réimporte les recettes de base');
        }
        $vues = config::byKey('sauces_vues', 'repas', array());
        $vues = is_array($vues) ? $vues : array();
        $liees = self::saucesLiees();
        $liste = array();
        foreach ($sauces as $s) {
            $liste[] = '- ' . $s['nom'] . ' (' . ($s['famille'] ?: 'neutre') . ', ' . $s['poids'] . ' g) : ' . implode(', ', array_column($s['ingredients'], 'n'));
        }
        $faits = array();
        $lus = 0;
        $restant = 0;
        foreach (repas::recettes() as $r) {
            if (!in_array($r['type'] ?? 'plat', array('plat', 'proteine', 'legume'), true) || ($r['origine'] ?? '') === 'auto'
                || in_array(intval($r['id']), $vues, true) || isset($liees[$r['id']])) {
                continue;
            }
            $aSauce = false;
            foreach ($r['ingredients'] as $i) {
                if (repas::sauceDe($i['n']) !== null) {
                    $aSauce = true; // déjà une sauce du carnet (ou une toute prête qu'elle remplace)
                }
            }
            if ($aSauce) {
                $vues[] = intval($r['id']);
                continue; // déjà une de tes sauces
            }
            if ($lus >= $max) {
                $restant++;
                continue;
            }
            $lus++;
            self::progres(array('phase' => 'lecture', 'texte' => 'Sauces : ' . $r['nom'] . ' (' . $lus . '/' . $max . ')…'));
            $lignes = array();
            foreach ($r['ingredients'] as $k => $i) {
                $lignes[] = ($k + 1) . '. ' . trim(repas::texteQuantite($i) . ' ' . $i['n']);
            }
            $prompt = "SES SAUCES MAISON :\n" . implode("\n", $liste) . "\n\nRECETTE : " . $r['nom'] . "\nIngrédients :\n" . implode("\n", $lignes)
                . "\nÉtapes :\n" . $r['etapes'] . "\n\n"
                . "1) Si cette recette prépare elle-même une sauce qui a le même goût qu'une de ses sauces maison (même base, mêmes épices) : "
                . "donne le nom EXACT de la sauce maison, les numéros des lignes d'ingrédients qui servent SEULEMENT à faire cette sauce "
                . "(jamais la viande ou le poisson, les légumes du plat, le féculent, ni l'huile de cuisson de la viande), "
                . "et réécris les étapes en remplaçant la préparation de la sauce par « ajoute la <nom de la sauce> (préparée à l'avance ou pendant la cuisson) ».\n"
                . "2) Si la recette n'a PAS de sauce et serait nettement meilleure avec une (viande ou poisson grillé, rôti, poêlé, vapeur, en papillote, légumes vapeur) : "
                . "donne la sauce maison qui va le mieux, \"lignes\":[] et les étapes avec « sers avec la <nom de la sauce> » à la fin.\n"
                . "3) Sinon (sauce d'un autre goût, plat déjà en sauce, gratin, soupe, salade assaisonnée, plat qui n'en a pas besoin) : {\"sauce\":null}.\n"
                . "Réponds seulement en JSON : {\"sauce\":\"<nom exact>\",\"lignes\":[3,4,5],\"etapes\":\"…\"}";
            try {
                $d = self::json(self::appeler($prompt, null, true));
            } catch (Exception $e) {
                log::add('repas', 'warning', 'Sauces : « ' . $r['nom'] . ' » non relue (' . $e->getMessage() . ')');
                continue;
            }
            $vues[] = intval($r['id']);
            $nomS = trim((string) ($d['sauce'] ?? ''));
            $sc = $nomS !== '' ? ($sauces[repas::norm($nomS)] ?? null) : null;
            if ($sc === null) {
                continue;
            }
            // garde-fous du plugin
            $idx = array_values(array_unique(array_filter(array_map('intval', (array) ($d['lignes'] ?? array())), function ($k) use ($r) {
                return $k >= 1 && $k <= count($r['ingredients']);
            })));
            $ajout = !count($idx);
            if ($ajout && ($r['type'] ?? 'plat') != 'plat') {
                continue; // élément : la sauce s'ajoute dans l'assemblage, pas dans l'élément
            }
            if ($ajout && repasAssemblage::dejaEnSauce($r)) {
                log::add('repas', 'info', 'Sauces : « ' . $r['nom'] . ' » a déjà une sauce, rien d\'ajouté');
                continue;
            }
            if (count($idx) > 0.6 * count($r['ingredients'])) {
                continue;
            }
            $g = 0;
            $ok = true;
            foreach ($idx as $k) {
                $i = $r['ingredients'][$k - 1];
                $gi = $i['q'] !== null ? repas::grammes($i['q'], (string) $i['u'], $i['n']) : null;
                $c = $i['c'] ?? repas::categorieIngredient($i['n']);
                if (in_array($c, array('p', 'f'), true) && ($gi === null || $gi > 15)) $ok = false;
                if ($c == 'l' && !repas::estAromate($i['n']) && !preg_match('/tomate|coulis|concass|passata|concombre/', repas::norm($i['n'])) && ($gi === null || $gi > 40)) $ok = false;
                $g += $gi !== null ? $gi : 0;
            }
            if (!$ok) {
                log::add('repas', 'info', 'Sauces : « ' . $r['nom'] . ' » laissée telle quelle (l\'IA retirait un ingrédient principal du plat)');
                continue;
            }
            if ($g > 0 && $g < 0.4 * $sc['poids']) {
                log::add('repas', 'info', 'Sauces : « ' . $r['nom'] . ' » laissée telle quelle (trop peu de sauce dans la recette : ' . round($g) . ' g)');
                continue;
            }
            $q = $g > 0 ? max($sc['poids'] * 0.5, min($sc['poids'] * 2.5, $g)) : $sc['poids'];
            $q = max(20, round($q / 5) * 5);
            $ings = array();
            foreach ($r['ingredients'] as $k => $i) {
                if (!in_array($k + 1, $idx, true)) $ings[] = $i;
            }
            $ings[] = array('q' => $q, 'u' => 'g', 'n' => $sc['nom'], 'c' => 'a');
            // toujours dans le plan après la sauce ?
            $planAvant = repas::horsPlan(array('moment' => $r['moment'], 'ingredients' => $r['ingredients']));
            if (!$planAvant && repas::horsPlan(array('moment' => $r['moment'], 'ingredients' => repas::substituer(array('ingredients' => $ings), array())[0]))) {
                log::add('repas', 'info', 'Sauces : « ' . $r['nom'] . ' » laissée telle quelle (avec la ' . $sc['nom'] . ', elle sortirait du plan)');
                continue;
            }
            $etapes = trim((string) ($d['etapes'] ?? ''));
            if (mb_strlen($etapes) < 40) {
                $etapes = trim($r['etapes']) . "\n" . ($ajout ? 'Sers avec ta « ' : 'Sauce : prends ta « ') . $sc['nom'] . " » (" . $q . " g).";
            }
            $avant = DB::Prepare("SELECT ingredients, etapes FROM repas_recette WHERE id = :id", array('id' => $r['id']), DB::FETCH_TYPE_ROW);
            DB::Prepare("UPDATE repas_recette SET ingredients = :i, etapes = :e WHERE id = :id",
                array('i' => json_encode(repas::normaliserIngs($ings), JSON_UNESCAPED_UNICODE), 'e' => $etapes, 'id' => $r['id']), DB::FETCH_TYPE_ROW);
            $liees[$r['id']] = array('sauce' => $sc['nom'], 'date' => date('Y-m-d'), 'avant' => $avant);
            config::save('sauces_liees', $liees, 'repas');
            repasAssemblage::rafraichir(intval($r['id']));
            $faits[] = $r['nom'] . ($ajout ? ' + ' : ' → ') . $sc['nom'];
            log::add('repas', 'info', 'Sauces : « ' . $r['nom'] . ' » ' . ($ajout ? 'servie avec' : 'prend maintenant') . ' ta « ' . $sc['nom'] . ' » (' . $q . ' g' . ($ajout ? '' : ' ; lignes retirées : ' . implode(', ', $idx)) . ')');
        }
        config::save('sauces_vues', array_values(array_unique($vues)), 'repas');
        $txt = count($faits) ? count($faits) . ' recette(s) avec tes sauces (→ remplace sa sauce, + sauce ajoutée) : ' . implode(' ; ', $faits) : 'aucune recette à changer';
        if ($restant > 0) {
            $txt .= ' (' . $restant . ' recette(s) restent à relire : relance, ou la nuit s\'en charge)';
        }
        return array('txt' => $txt, 'faits' => $faits, 'restant' => $restant);
    }

    /** Remet une recette comme avant sa liaison à une sauce */
    public static function delierSauce($id) {
        $liees = self::saucesLiees();
        $l = $liees[$id] ?? null;
        if ($l === null || !is_array($l['avant'] ?? null)) {
            throw new Exception('Cette recette n\'a pas été reliée à une sauce');
        }
        DB::Prepare("UPDATE repas_recette SET ingredients = :i, etapes = :e WHERE id = :id",
            array('i' => $l['avant']['ingredients'], 'e' => $l['avant']['etapes'], 'id' => intval($id)), DB::FETCH_TYPE_ROW);
        unset($liees[$id]);
        config::save('sauces_liees', $liees, 'repas');
        repasAssemblage::rafraichir(intval($id));
    }

    /** v11.7 : après un menu fait par l'IA ou l'agent, l'IA relit la liste de courses (doublons) */
    public static function relireCourses($offset, &$res) {
        try {
            $c = repasCourses::ameliorerIA(repas::semaine(intval($offset))['debut']);
            if (is_array($res) && isset($res['txt']) && $c['groupes'] > 0) {
                $res['txt'] .= ' Courses : ' . $c['txt'] . '.';
            }
        } catch (Exception $e) {
            log::add('repas', 'warning', 'Relecture des courses : ' . $e->getMessage());
        }
    }

    /** La nuit : d'abord le menu (le plus important), puis les propositions ; un échec n'empêche pas l'autre */
    public static function travailNuit($p) {
        $res = array();
        $erreurs = array();
        if (!empty($p['menu'])) {
            try {
                $res['menu'] = self::agentActif() ? repasAgent::menuSemaine(0, 0) : self::menuSemaine(0, 0);
                self::relireCourses(0, $res['menu']);
            } catch (Exception $e) {
                $erreurs[] = 'menu : ' . $e->getMessage();
                log::add('repas', 'warning', 'Menu de la nuit : ' . $e->getMessage());
                try {
                    // l'IA a échoué : le plugin fait la semaine lui-même, comme d'habitude
                    $rapport = repasGen::genererSemaine(0, false);
                    repasCourses::generer(repas::semaine(0)['debut']);
                    config::save('gen_rapport', $rapport, 'repas');
                } catch (Exception $e2) {
                    $erreurs[] = 'calcul : ' . $e2->getMessage();
                }
            }
        }
        if (!empty($p['proposer'])) {
            try {
                $liste = self::proposer(self::envieNuit(), max(1, min(5, intval(config::byKey('nuit_nb', 'repas', 3)))), 'tous');
                self::garderPropositionsNuit($liste);
                $res['propositions'] = count($liste);
            } catch (Exception $e) {
                $erreurs[] = 'propositions : ' . $e->getMessage();
            }
        }
        // v12.5 : quelques recettes reliées à tes sauces maison chaque nuit, jusqu'à ce que tout le carnet soit relu
        if (count(repas::sauces())) {
            try {
                $sc = self::relierSauces(4);
                if (count($sc['faits'])) $res['sauces'] = $sc['txt'];
            } catch (Exception $e) {
                log::add('repas', 'warning', 'Sauces de la nuit : ' . $e->getMessage());
            }
        }
        $bilan = array();
        if (isset($res['menu'])) $bilan[] = $res['menu']['txt'];
        if (isset($res['sauces'])) $bilan[] = $res['sauces'];
        if (isset($res['propositions'])) $bilan[] = $res['propositions'] . ' recette(s) proposée(s), à voir dans Recettes';
        if (count($erreurs)) $bilan[] = 'Échec ' . implode(' ; ', $erreurs) . (!empty($p['menu']) && !isset($res['menu']) ? ' — semaine calculée par le plugin' : '');
        repasGen::setEtat('Cette nuit (' . self::nom() . ') : ' . implode(' · ', $bilan));
        return $res;
    }

    /** Envie de la nuit : ton texte, sinon ce qui manque dans le carnet (groupes de protéines × midi / soir) */
    /** Ce qu'on cherche : ton envie, sinon (nuit) le premier groupe qui manque dans le carnet */
    public static function envieNuit() {
        $t = trim((string) config::byKey('nuit_envie', 'repas', ''));
        if ($t !== '') {
            return $t;
        }
        $manque = array();
        try {
            foreach (repasGen::couverture()['detail'] as $x) {
                if ($x['n'] < $x['cible'] && !in_array('legumineuses', (array) $x['prot'], true)) { // le plan demande viande, poisson ou œufs
                    $manque[] = $x['label'] . ' pour le ' . $x['moment'] . ' (' . $x['n'] . ' recette(s) sur ' . $x['cible'] . ')';
                }
            }
        } catch (Exception $e) {
        }
        $base = 'Plats gourmands de saison, variés, qui changent de ce que j\'ai déjà. Prends le temps de bien vérifier chaque quantité par rapport au plan.';
        return count($manque) ? $base . ' En priorité, ce qui manque dans mon carnet : ' . implode(' ; ', array_slice($manque, 0, 4)) . '.' : $base;
    }

    /** Propositions de la nuit, gardées jusqu'à ce que tu les enregistres ou les écartes */
    public static function propositionsNuit() {
        $v = config::byKey('propositions_nuit', 'repas', array());
        if (is_string($v)) {
            $v = json_decode($v, true);
        }
        return is_array($v) ? array_values($v) : array();
    }

    private static function garderPropositionsNuit(&$liste, $nuit = true) {
        $tout = self::propositionsNuit();
        foreach ((array) $liste as $k => $p) {
            $p['uid'] = substr(md5(uniqid('', true)), 0, 10);
            $p['nuit'] = $nuit ? date('d/m') : '';
            $liste[$k] = $p;
            $tout[] = $p;
        }
        config::save('propositions_nuit', array_slice($tout, -20), 'repas');
        if ($nuit) {
            repasGen::setEtat(count((array) $liste) . ' recette(s) proposée(s) cette nuit par ' . self::nom() . ' : à voir dans Recettes');
        }
    }

    /** v12.3 : demandes à l'IA encore en cours (le panneau rouvert reprend leur suivi) */
    public static function tachesEnCours() {
        $out = array();
        foreach ((array) glob(self::dossierTaches() . '/*.json') as $f) {
            $t = json_decode((string) @file_get_contents($f), true);
            if (!is_array($t) || !empty($t['vu'])) {
                continue; // déjà lue par un panneau
            }
            $depuis = time() - intval($t['debut'] ?? time());
            if (in_array($t['etat'] ?? '', array('attente', 'en_cours'), true) && $depuis > intval($t['delai'] ?? 240) + 600) {
                continue; // tâche morte
            }
            if (!empty($t['params']['nuit']) && ($t['action'] ?? '') === 'proposer') {
                continue; // propositions de la nuit : déjà dans Recettes
            }
            $out[] = array('id' => basename($f, '.json'), 'action' => (string) $t['action'], 'etat' => (string) ($t['etat'] ?? ''), 'depuis' => $depuis,
                'recette_id' => intval($t['params']['recette']['id'] ?? 0));
        }
        return $out;
    }

    public static function retirerPropositionNuit($uid) {
        $tout = array_values(array_filter(self::propositionsNuit(), function ($p) use ($uid) {
            return ($p['uid'] ?? '') !== $uid;
        }));
        config::save('propositions_nuit', $tout, 'repas');
    }

    /** Lancer tout de suite (bouton de la configuration), pour essayer */
    public static function nuitMaintenant() {
        return self::lancer('proposer', array('envie' => self::envieNuit(), 'nb' => max(1, min(5, intval(config::byKey('nuit_nb', 'repas', 3)))), 'moment' => 'tous', 'nuit' => 1));
    }

    /* ---------------- menu de la semaine composé par l'IA ---------------- */

    /**
     * L'IA compose le menu de la semaine dans ton carnet.
     * Le plugin calcule d'abord un menu sûr (gamelles, limites du plan) ; l'IA le revoit et peut changer chaque repas
     * parmi les recettes permises à ce moment-là. Tout choix qui ne respecte pas une règle est refusé : le repas calculé reste.
     * $refaire = 1 : refait aussi les repas déjà remplis mais pas encore mangés (bouton du panneau).
     */
    public static function menuSemaine($offset = 0, $refaire = 0) {
        $offset = intval($offset);
        $plan = repas::getPlan();
        $prefs = repas::getPrefs();
        $maxO = intval($plan['regles']['max_oeufs']);
        $maxR = intval($plan['regles']['max_riches_midi']);
        self::progres(array('phase' => 'lecture', 'texte' => 'Le plugin prépare la semaine (gamelles, plan)…', 'reflexion' => ''));
        $retours = repasMemoire::retours(); // avant de refaire la semaine : ce qu'il a changé au dernier menu de l'IA
        // repas que l'IA ne touche pas : mangés, passés, ou déjà choisis (sauf si on refait)
        $fixe = array();
        foreach (repas::semaine($offset)['slots'] as $s) {
            if ($s['mange'] || $s['passe'] || (!$refaire && ($s['recette'] || $s['texte'] !== ''))) {
                $fixe[$s['jour'] . '|' . $s['moment']] = true;
            }
        }
        repasGen::genererSemaine($offset, $refaire == 1);
        $sem = repas::semaine($offset);
        $recettes = repas::recettes();
        $parId = array();
        foreach ($recettes as $r) {
            $parId[intval($r['id'])] = $r;
        }
        $ecart = max(0, intval(config::byKey('ecart_semaines', 'repas', 3)));
        $limite = date('Y-m-d', strtotime($sem['debut'] . ' -' . (7 * $ecart) . ' days'));

        // catalogue : recettes permises le midi et/ou le soir
        $okMidi = array();
        $okSoir = array();
        foreach (repas::recettesCompatibles('midi', $recettes, true) as $r) {
            $okMidi[intval($r['id'])] = true;
        }
        foreach (repas::recettesCompatibles('soir', $recettes, true) as $r) {
            $okSoir[intval($r['id'])] = true;
        }
        $ids = array_keys($okMidi + $okSoir);
        usort($ids, function ($a, $b) use ($parId) {
            $sa = (intval($parId[$a]['avis']) == 1 ? 4 : 0) + (!in_array($parId[$a]['origine'], array('base', 'auto'), true) ? 2 : 0) + intval($parId[$a]['note'] ?? 0) / 2;
            $sb = (intval($parId[$b]['avis']) == 1 ? 4 : 0) + (!in_array($parId[$b]['origine'], array('base', 'auto'), true) ? 2 : 0) + intval($parId[$b]['note'] ?? 0) / 2;
            return $sb <=> $sa;
        });
        // assemblages automatiques : une partie seulement (ils se ressemblent), le reste reste au calcul du plugin
        $nAuto = 0;
        $ids = array_values(array_filter($ids, function ($id) use ($parId, &$nAuto) {
            return ($parId[$id]['origine'] ?? '') != 'auto' || ++$nAuto <= (self::compact() ? 20 : 40);
        }));
        $ids = array_slice($ids, 0, self::compact() ? 70 : 140);
        $noms = array('volaille' => 'volaille', 'viande_rouge' => 'viande rouge', 'viande_blanche' => 'viande blanche', 'jambon' => 'jambon',
            'charcuterie' => 'charcuterie', 'poisson_blanc' => 'poisson blanc', 'poisson_gras' => 'poisson gras', 'fruits_de_mer' => 'fruits de mer',
            'oeufs' => 'œufs', 'legumineuses' => 'légumineuses');
        $cat = '';
        foreach ($ids as $id) {
            $r = $parId[$id];
            $q = array();
            $q[] = isset($okMidi[$id]) && isset($okSoir[$id]) ? 'midi+soir' : (isset($okMidi[$id]) ? 'midi' : 'soir');
            $q[] = $noms[$r['proteine']] ?? (string) $r['proteine'];
            if ($r['temps'] !== null) $q[] = intval($r['temps']) . ' min';
            if (repasGen::gamelleAuto($r)) $q[] = 'transportable';
            if (intval($r['avis']) == 1) $q[] = 'il adore';
            if (intval($r['note'] ?? 0) > 0) $q[] = intval($r['note']) . '/5';
            if (!empty($r['plaisir'])) $q[] = 'plaisir';
            if (!empty($r['riche'])) $q[] = 'riche';
            if (intval($r['ig_soir'] ?? 0) > 0) $q[] = intval($r['ig_soir']) == 2 ? 'IG élevé le soir' : 'IG moyen le soir';
            if ($r['derniere_date'] !== null && $r['derniere_date'] >= $limite) $q[] = 'déjà mangé le ' . date('d/m', strtotime($r['derniere_date']));
            $cat .= '#' . $id . ' ' . $r['nom'] . ' | ' . implode(', ', $q) . "\n";
        }

        // la semaine, repas par repas
        $libres = array(); // code => idx
        $lignes = '';
        $n = 0;
        foreach ($sem['slots'] as $idx => $s) {
            $nom = $s['recette'] ? $s['recette']['nom'] : ($s['texte'] !== '' ? $s['texte'] : 'rien');
            $quand = $s['label'] . ' ' . $s['moment'];
            $info = array();
            if (!empty($s['enfant'])) $info[] = 'avec les enfants';
            if ($s['moment'] == 'midi' && repas::jourTravail($s['jour']) && !repas::invites($s)) $info[] = 'au travail';
            if (($ic = repas::infoCouverts($s)) !== '') $info[] = $ic;
            if (($s['agenda'] ?? null) !== null && $s['agenda'] <= 0 && !$s['recette']) {
                $lignes .= '- ' . $quand . " : personne à la maison (agenda), pas de repas\n";
                continue;
            }
            if (isset($fixe[$s['jour'] . '|' . $s['moment']]) || !$s['recette']) {
                $lignes .= '- ' . $quand . ' : ' . $nom . ' (déjà décidé, ne pas changer)' . "\n";
                continue;
            }
            if (!empty($s['reste'])) {
                $lignes .= '- ' . $quand . ' : gamelle du ' . date('d/m', strtotime($s['source_jour'])) . ' soir (suit le plat de ce soir-là)' . "\n";
                continue;
            }
            if ($s['moment'] == 'soir' && $s['pour_demain'] > 0) {
                $info[] = 'cuisiné en plus pour ' . $s['pour_demain'] . ' gamelle(s) : plat transportable obligatoire';
            }
            $we = in_array(intval(date('N', strtotime($s['jour']))), array(6, 7), true);
            $info[] = 'max ' . intval($we ? $prefs['temps_we'] : $prefs['temps_semaine']) . ' min';
            $code = 'R' . (++$n);
            $libres[$code] = $idx;
            $lignes .= '- ' . $code . ' | ' . $quand . ' | ' . implode(', ', $info) . ' | calcul actuel : #' . $s['recette']['id'] . ' ' . $nom . "\n";
        }
        if (count($libres) == 0) {
            $txt = 'Rien à composer : tous les repas de la semaine sont déjà décidés';
            config::save('menu_ia', array('date' => date('Y-m-d H:i'), 'debut' => $sem['debut'], 'resume' => $txt, 'choix' => array()), 'repas');
            return array('txt' => $txt, 'changes' => 0);
        }
        $urg = array();
        foreach (repas::stock() as $st) {
            if ($st['reste'] || ($st['dlc'] && strtotime($st['dlc']) <= strtotime($sem['debut'] . ' +3 days'))) {
                $urg[] = $st['nom'];
            }
        }
        $prompt = self::consignes()
            . "\n=== RÈGLES DE LA SEMAINE ===\n"
            . "- Œufs : " . $maxO . " repas maximum dans la semaine. Protéines riches (viande rouge, poisson gras, charcuterie) : le midi seulement, " . $maxR . " maximum.\n"
            . "- Poisson blanc et fruits de mer : le soir. Le soir, éviter les plats à IG élevé (sauf soir plaisir, " . intval(config::byKey('soirs_plaisir', 'repas', 3)) . " par semaine au plus).\n"
            . "- Varier sur la semaine : pas deux fois la même recette, alterner volaille, poisson, viande blanche, œufs.\n"
            . "- À toi de juger entre variété et simplicité : le même féculent ou la même protéine deux soirs de suite peut lui éviter de cuisiner (cuisson en double), si la semaine reste variée.\n"
            . "- Préférer ce qu'il adore et ce qui est bien noté, éviter ce qui a été mangé récemment. Poisson frais plutôt en début de semaine.\n"
            . (count($urg) ? "- À finir en priorité (stock qui périme ou restes) : " . implode(', ', array_slice($urg, 0, 10)) . ".\n" : '')
            . "\n=== SON CARNET (recettes permises, avec le moment où elles conviennent) ===\n" . $cat
            . "\n=== LA SEMAINE ===\n" . $lignes
            . "\n=== SES RETOURS RÉCENTS (tiens-en compte) ===\n" . $retours . "\n"
            . "\n=== TA MISSION ===\nPour chaque repas R1, R2… choisis une recette du carnet (par son numéro #). Tu peux garder le calcul actuel s'il est bon. "
            . "N'invente pas de recette, n'utilise que les numéros du carnet, et seulement au moment indiqué (midi / soir).\n"
            . "Si ses retours t'apprennent quelque chose de durable sur ses goûts (ce qu'il change, ce qu'il note bien ou mal), ajoute au plus 3 notes courtes dans \"notes\" (sinon une liste vide).\n"
            . "Réponds UNIQUEMENT avec ce JSON : {\"menu\":[{\"repas\":\"R1\",\"id\":12,\"pourquoi\":\"raison courte\"}],\"resume\":\"la semaine en une phrase\",\"notes\":[\"…\"]}";
        $brut = self::appeler($prompt, max(self::delai(), intval(config::byKey('nuit_delai', 'repas', 3600))));
        $d = self::json($brut);
        $liste = array();
        if (is_array($d)) {
            $liste = $d['menu'] ?? ($d['repas'] ?? (array_keys($d) === range(0, count($d) - 1) ? $d : array()));
        }
        if (!is_array($liste) || count($liste) == 0) {
            log::add('repas', 'warning', self::nom() . ' : menu illisible, début : ' . mb_substr(preg_replace('/\s+/', ' ', $brut), 0, 800));
            throw new Exception(self::nom() . ' n\'a pas rendu de menu lisible (le menu calculé par le plugin est gardé)');
        }
        self::progres(array('phase' => 'verification', 'texte' => '', 'reflexion' => ''));

        // menu actuel, puis chaque choix de l'IA est essayé et gardé seulement s'il respecte tout
        $actuel = array();
        foreach ($sem['slots'] as $idx => $s) {
            $actuel[$idx] = $s['recette'] ? intval($s['recette']['id']) : 0;
        }
        $compter = function ($menu) use ($sem, $parId) {
            $o = 0; $ri = 0; $vus = array(); $double = false;
            foreach ($menu as $idx => $id) {
                if (!$id || !isset($parId[$id])) continue;
                $s = $sem['slots'][$idx];
                $r = $parId[$id];
                $o += $r['proteine'] == 'oeufs' ? 1 : 0;
                $ri += ($r['riche'] && $s['moment'] == 'midi') ? 1 : 0;
                if (empty($s['reste'])) {
                    $double = $double || isset($vus[$id]);
                    $vus[$id] = true;
                }
            }
            return array($o, $ri, $double);
        };
        $choix = array();
        $refus = 0;
        foreach ($liste as $c) {
            if (!is_array($c)) continue;
            $code = strtoupper(trim((string) ($c['repas'] ?? ($c['slot'] ?? ''))));
            $id = intval(preg_replace('/\D/', '', (string) ($c['id'] ?? ($c['recette_id'] ?? ($c['recette'] ?? '')))));
            if (!isset($libres[$code]) || !isset($parId[$id])) { $refus++; continue; }
            $idx = $libres[$code];
            $s = $sem['slots'][$idx];
            $pourquoi = mb_substr(trim((string) ($c['pourquoi'] ?? '')), 0, 160);
            if ($id == $actuel[$idx]) {
                $choix[$idx] = array('id' => $id, 'pourquoi' => $pourquoi, 'garde' => 1);
                continue;
            }
            $r = $parId[$id];
            $ok = false;
            foreach (repas::recettesCompatibles($s['moment'], array($r), true, $s['jour']) as $x) {
                $ok = true;
            }
            if ($ok && $s['moment'] == 'soir' && $s['pour_demain'] > 0 && !repasGen::gamelleAuto($r)) $ok = false;
            if ($ok) {
                $essai = $actuel;
                $essai[$idx] = $id;
                foreach ($sem['slots'] as $im => $m) {
                    if (!empty($m['reste']) && $m['source_jour'] == $s['jour'] && $s['moment'] == 'soir') $essai[$im] = $id; // la gamelle suit
                }
                list($o, $ri, $double) = $compter($essai);
                list($o0, $ri0) = $compter($actuel);
                if ($double || ($o > $maxO && $o > $o0) || ($ri > $maxR && $ri > $ri0)) $ok = false;
            }
            if (!$ok) { $refus++; continue; }
            $actuel = $essai;
            $choix[$idx] = array('id' => $id, 'pourquoi' => $pourquoi, 'garde' => 0);
        }

        // on écrit les changements (les gamelles suivent le soir si le plat se transporte)
        $changes = 0;
        $detail = array();
        foreach ($choix as $idx => $c) {
            $s = $sem['slots'][$idx];
            if (!$c['garde']) {
                repas::setMenu($s['jour'], $s['moment'], $c['id']);
                $changes++;
            }
            $detail[] = array('jour' => $s['jour'], 'moment' => $s['moment'], 'label' => $s['label'] . ' ' . $s['moment'],
                'nom' => $parId[$c['id']]['nom'], 'pourquoi' => $c['pourquoi'], 'garde' => $c['garde']);
        }
        try {
            repasCourses::generer($sem['debut']);
        } catch (Exception $e) {
            log::add('repas', 'warning', 'Courses après le menu IA : ' . $e->getMessage());
        }
        $resume = mb_substr(trim((string) (is_array($d) ? ($d['resume'] ?? '') : '')), 0, 300);
        foreach (array_slice((array) (is_array($d) ? ($d['notes'] ?? array()) : array()), 0, 3) as $n) {
            if (is_string($n) && trim($n) !== '') {
                try {
                    repasMemoire::ajouter($n, 'agent', 'déduit de ses retours, menu du ' . date('d/m'));
                } catch (Exception $e) {
                }
            }
        }
        $txt = 'Menu composé par ' . self::nom() . ' : ' . count($choix) . ' repas choisis (' . $changes . ' changés par rapport au calcul)'
            . ($refus ? ', ' . $refus . ' choix refusés car hors règles (calcul gardé)' : '') . '. Liste de courses prête.';
        config::save('menu_ia', array('date' => date('Y-m-d H:i'), 'debut' => $sem['debut'], 'resume' => $resume, 'txt' => $txt, 'choix' => $detail), 'repas');
        config::save('gen_rapport', $txt . ($resume !== '' ? ' ' . $resume : ''), 'repas');
        repasGen::setEtat($txt);
        return array('txt' => $txt, 'changes' => $changes, 'resume' => $resume);
    }

    /** Menu de la semaine fait par l'agent (plusieurs tours avec outils) plutôt qu'en une seule demande */
    public static function agentActif() {
        return intval(config::byKey('menu_agent', 'repas', 1)) == 1;
    }

    public static function menuIA() {
        $v = config::byKey('menu_ia', 'repas', array());
        if (is_string($v)) {
            $v = json_decode($v, true);
        }
        return is_array($v) ? $v : array();
    }

    /** Recette du formulaire (ingrédients en lignes de texte) → adaptation par l'IA */
    public static function adapterFormulaire($r, $demande) {
        $ings = array();
        foreach (preg_split('/\r?\n/', (string) ($r['ingredients_txt'] ?? '')) as $l) {
            $p = repas::parseIngredient($l);
            if ($p !== null) {
                $ings[] = $p;
            }
        }
        $r['ingredients'] = $ings;
        return self::adapter($r, $demande);
    }

    /* ----------------------------------------------------------------- contexte donné à Claude */

    public static function planTexte() {
        $p = repas::getPlan();
        $t = "PLAN DE LA DIÉTÉTICIENNE (1 portion adulte)\n";
        foreach (array('midi' => 'MIDI', 'soir' => 'SOIR') as $m => $titre) {
            $t .= $titre . ' : féculents ' . $p[$m]['feculent'] . ' ; légumes ' . $p[$m]['legumes'] . ' ; viande/poisson/œufs ' . $p[$m]['vpo']
                . ' ; matière grasse ' . $p[$m]['huile'] . ' ; + ' . $p[$m]['extra']
                . (trim((string) ($p[$m]['entree'] ?? '')) !== '' ? ' ; entrée en plus du plat : ' . $p[$m]['entree'] . ' (le plugin l\'ajoute lui-même, ne la mets pas dans le plat)' : '') . "\n";
        }
        $t .= 'Collation matin : ' . $p['collation_matin'] . "\nCollation après-midi : " . $p['collation_am'] . "\n";
        $t .= "Règles : viande rouge, poisson gras, charcuterie le midi seulement, 3 fois par semaine maximum ; œufs 3 repas par semaine maximum ; tout fait maison (pas de purée, poêlée ou sauce toute prête) ; crème légère.\n";
        $t .= "Les gamelles du midi au travail sont cuisinées la veille au soir (plats qui se réchauffent). Un enfant mange à la maison une semaine sur deux (semaines paires).\n";
        if (!empty($p['conseils'])) {
            $t .= "\nCONSEILS\n" . $p['conseils'] . "\n";
        }
        if (!empty($p['aliments']) && is_array($p['aliments'])) {
            $t .= "\nALIMENTS AUTORISÉS\n";
            foreach ($p['aliments'] as $k => $v) {
                $t .= '- ' . str_replace('_', ' ', $k) . ' : ' . str_replace("\n", ' ; ', trim($v)) . "\n";
            }
        }
        if (!empty($p['assaisonnements'])) {
            $t .= "\nASSAISONNEMENTS CONSEILLÉS\n" . $p['assaisonnements'] . "\n";
        }
        $gouts = repas::gouts();
        if (is_array($gouts) && count($gouts)) {
            $t .= "\nGOÛTS : " . self::goutsTexte($gouts) . "\n";
        }
        return $t;
    }

    private static function goutsTexte($gouts) {
        $adore = array();
        $non = array();
        foreach ($gouts as $g) {
            if (($g['type'] ?? '') == 'adore') {
                $adore[] = $g['nom'];
            } else {
                $non[] = $g['nom'] . (!empty($g['remplace']) ? ' (remplacer par ' . $g['remplace'] . ')' : '');
            }
        }
        return (count($adore) ? 'adore ' . implode(', ', $adore) . '. ' : '') . (count($non) ? "n'aime pas " . implode(', ', $non) . '.' : '');
    }

    /** Texte du régime par défaut (fichier du plugin), modifiable dans la configuration */
    public static function regimeDefaut() {
        return trim((string) @file_get_contents(__DIR__ . '/../data/regime_defaut.txt'));
    }

    /** Régime alimentaire envoyé à l'IA : ton texte (configuration) ou celui par défaut */
    public static function regime() {
        $t = trim((string) config::byKey('ia_regime', 'repas', ''));
        return $t !== '' ? $t : self::regimeDefaut();
    }

    /** Demande courte pour une IA locale : sans la liste des aliments, des assaisonnements ni tout le carnet (lecture 2 à 3 fois plus rapide) */
    public static function compact() {
        return intval(config::byKey('ia_compact', 'repas', 1)) == 1;
    }

    /** Tout ce que l'IA reçoit avant chaque demande : régime + plan de la diététicienne + goûts (lisible et copiable, pour n'importe quelle IA) */
    public static function consignes($complet = false) {
        $plan = self::planTexte();
        if (!$complet && self::compact()) {
            // on garde les quantités, les conseils et les goûts ; les longues listes d'aliments et d'assaisonnements sont déjà résumées dans le régime
            $plan = preg_replace('/\nALIMENTS AUTORISÉS\n.*?(?=\n[A-ZÉ][A-ZÉ ]{4,}\n|\nGOÛTS|$)/su', "\n", $plan);
            $plan = preg_replace('/\nASSAISONNEMENTS CONSEILLÉS\n.*?(?=\n[A-ZÉ][A-ZÉ ]{4,}\n|\nGOÛTS|$)/su', "\n", $plan);
        }
        return "RÉGIME ALIMENTAIRE À RESPECTER\n" . self::regime() . "\n\n" . trim($plan) . "\n" . self::consigneSauces() . repasMemoire::texte();
    }

    /** v12.5 : ses sauces maison ; une recette qui a une sauce prend l'une d'elles (une ligne, son nom exact, sa quantité en g) */
    public static function consigneSauces() {
        $s = repas::sauces();
        if (!count($s)) {
            return '';
        }
        $l = array();
        foreach ($s as $x) {
            $l[] = $x['nom'] . ' (' . $x['poids'] . ' g)';
        }
        return "\nSES SAUCES MAISON (déjà dans son carnet) : " . implode(' ; ', $l) . ".\n"
            . "SAUCE : si la recette (ou la recette d'origine trouvée sur le web) a une sauce, remplace-la par la sauce maison au goût le plus proche. "
            . "Si le plat n'a pas de sauce mais serait sec ou fade sans (viande ou poisson grillé, rôti, poêlé, à la vapeur ou en papillote, légumes vapeur, féculent nature), "
            . "ajoute la sauce maison qui va le mieux avec. Un plat déjà en sauce (mijoté, curry, gratin, plat en sauce tomate) n'en prend pas une deuxième. "
            . "Pour une sauce maison : une seule ligne d'ingrédient avec son nom EXACT et sa quantité en g (la portion indiquée), sans réécrire sa recette ni ses ingrédients, "
            . "et dans les étapes « ajoute la <nom de la sauce> ». Garde la sauce d'origine (allégée) seulement si aucune sauce maison n'a ce goût.\n";
    }

    private static function formatRecette() {
        return "Format d'une recette (JSON). Les <…> sont à remplacer par les vrais ingrédients du plat demandé ; ce n'est PAS une recette à reprendre :\n"
            . '{"nom":"…","moment":"tous|midi|soir","proteine":"volaille|viande_blanche|jambon|viande_rouge|charcuterie|poisson_blanc|poisson_gras|fruits_de_mer|oeufs",'
            . '"temps":30,"gamelle":true,"plaisir":false,'
            . '"ingredients":[[150,"g","<protéine du plat>","p"],[<poids cru>,"g","<féculent du plat>","f"],[<g>,"g","<légume du plat>","l"],["…","…","<chaque autre ingrédient du plat : légumes, aromates, épices, liquides>","…"],[1,"cs","<matière grasse>","g"]],'
            . '"etapes":"Étape 1…\nÉtape 2…","changements":"<ce qui a été changé pour le régime>"}' . "\n"
            . "Mets autant de lignes d'ingrédients que le plat en demande, avec ses vrais ingrédients et ses vraies épices.\n"
            . "Dans ingredients : [quantité, unité (g, ml, cs, cc, u, gousse, pincee), nom, catégorie (p protéine, f féculent, l légume, g matière grasse, a autre)].\n";
    }

    /* ----------------------------------------------------------------- propositions */

    /** Recettes proposées (non enregistrées) : array de recettes déjà adaptées au plan, avec leurs écarts et les changements */
    /** Sorte de recette demandée (plat complet, ou élément d'assemblage : protéine, légume, féculent) */
    private static $typeDemande = 'plat';

    /** Consignes et format pour un élément d'assemblage */
    private static function consigneElement($type) {
        $fam = implode('|', array_keys(repasAssemblage::$_familles));
        $quoi = array(
            'proteine' => "une PROTÉINE seule (volaille, viande, poisson, fruits de mer ou œufs), servie à côté de légumes et d'un féculent préparés à part : "
                . "150 g de protéine (poids cru) pour 1 portion, avec sa marinade, ses épices, ses herbes ou une sauce légère, et au plus 1 cc de matière grasse. "
                . "Pas de légumes (sauf aromates en petite quantité) ni de féculent.",
            'legume' => "des LÉGUMES seuls, en accompagnement : 150 g de légumes pour 1 portion (légumes verts en priorité ; carotte, potiron ou petits pois en petite part), "
                . "rendus gourmands (aromates, épices, herbes, cuisson qui colore), au plus 1 cc de matière grasse. Pas de viande, de poisson ni de féculent. "
                . "L'oignon, l'échalote et l'ail ne comptent pas dans les 150 g.",
            'feculent' => "un FÉCULENT seul, en accompagnement : 85 g de féculent cru pour 1 portion (riz complet, quinoa, boulgour, lentilles, pâtes complètes… IG bas de préférence), "
                . "parfumé (herbes, épices, bouillon), sans matière grasse ou presque. Pas de viande ni de légumes (sauf herbes et aromates).",
            'sauce' => "une SAUCE maison et légère, pour 1 portion (40 à 120 g), à servir sur une protéine, des légumes ou des pâtes : "
                . "base tomate, yaourt, fromage blanc, lait, bouillon ou crème légère, au plus 1 cc de matière grasse, sans produit tout prêt. "
                . "Pas de viande, de poisson ni de féculent. Elle se garde 3 à 4 jours au frigo : dis-le dans les étapes si elle se congèle.",
        );
        return $quoi[$type] . "\nIl sera associé à d'autres éléments de la même famille de goût : indique-la dans \"famille\" (" . $fam . ").\n"
            . "Format (JSON) : {\"nom\":\"…\",\"famille\":\"…\",\"moment\":\"tous|midi|soir\",\"proteine\":\"…\",\"temps\":20,\"gamelle\":true,"
            . "\"ingredients\":[[<quantité>,\"<unité>\",\"<ingrédient>\",\"<p|f|l|g|a>\"], …],\"etapes\":\"…\"}\n"
            . "Dans ingredients : [quantité, unité (g, ml, cs, cc, u, gousse, pincee), nom, catégorie (p protéine, f féculent, l légume, g matière grasse, a autre)].\n";
    }

    public static function proposer($envie, $nb = 3, $moment = 'tous', $type = 'plat') {
        $nb = max(1, min(5, intval($nb)));
        $type = in_array($type, array('proteine', 'legume', 'feculent', 'sauce'), true) ? $type : 'plat';
        self::$typeDemande = $type;
        self::$bruts = array();
        $moment = in_array($moment, array('midi', 'soir', 'tous'), true) ? $moment : 'tous';
        $noms = array();
        foreach ((array) DB::Prepare("SELECT nom FROM repas_recette ORDER BY nom", array(), DB::FETCH_TYPE_ALL) as $r) {
            $noms[] = $r['nom'];
        }
        $envie = trim((string) $envie);
        if (self::compact()) {
            $mots = array_filter(preg_split('/[^\p{L}]+/u', mb_strtolower(repas::norm($envie))), function ($m) {
                return mb_strlen($m) >= 5;
            });
            $noms = array_values(array_filter($noms, function ($n) use ($mots) {
                foreach ($mots as $m) {
                    if (strpos(mb_strtolower(repas::norm($n)), rtrim($m, 's')) !== false) {
                        return true;
                    }
                }
                return false;
            }));
        }
        $inspi = array();
        $blocWeb = '';
        $fidele = config::byKey('ia_fidelite', 'repas', 'fidele') != 'libre';
        $lien = preg_match('#https?://[^\s<>"]+#u', $envie, $mu) ? $mu[0] : '';
        if ($lien !== '') {
            $envie = str_replace($lien, '', $envie);
            $lien = self::nettoyerLien($lien);
            // lien collé : c'est CETTE recette qu'on adapte, fidèlement
            self::progres(array('phase' => 'web', 'texte' => 'Lit ' . parse_url($lien, PHP_URL_HOST) . '…'));
            list($html, $c) = self::httpGet($lien, 20);
            $r0 = $c == 200 ? self::recetteDansPage($html) : null;
            if ($r0 === null) {
                throw new Exception('Recette illisible sur cette page' . ($c != 200 ? ' (HTTP ' . $c . ')' : ' : le site ne publie pas la recette sous forme lisible') . '. Copie plutôt les ingrédients dans la demande.');
            }
            $r0['url'] = $lien;
            $inspi = array($r0);
            $nb = 1;
            $fidele = $type == 'plat';
            $envie = trim(str_replace($lien, '', $envie));
            log::add('repas', 'info', 'Recette à adapter : ' . $r0['titre'] . ' — ' . $lien);
        } elseif (self::webActif()) {
            try {
                $nbWeb = max(1, intval(config::byKey('web_nb', 'repas', 3)));
                $inspi = self::inspirationsWeb(self::requeteWeb($envie, $moment), self::compact() ? min(3, $nbWeb) : max($nb, $nbWeb), $envie);
            } catch (Exception $e) {
                log::add('repas', 'warning', 'Recherche web : ' . $e->getMessage());
                self::progres(array('phase' => 'web', 'texte' => 'Recherche web impossible (' . $e->getMessage() . ') : l\'IA continue de mémoire.'));
            }
        }
        if ($type != 'plat' && $lien === '') {
            $fidele = false; // élément d'assemblage : les recettes du web servent d'inspiration (épices, marinades)
        }
        if (count($inspi)) {
            $blocWeb = $lien !== '' ? "\n=== RECETTE D'ORIGINE À ADAPTER ===\n" : "\n=== RECETTES TROUVÉES SUR LE WEB ===\n";
            foreach ($inspi as $k => $w) {
                $long = $lien !== '' || !self::compact();
                $blocWeb .= "\n[" . ($k + 1) . "] " . $w['titre'] . ($w['portions'] ? ' (' . $w['portions'] . ')' : '') . " — " . $w['url']
                    . "\nIngrédients : " . implode(' ; ', array_slice($w['ingredients'], 0, $long ? 30 : 16))
                    . "\nPréparation : " . mb_substr(implode(' ', $w['etapes']), 0, $lien !== '' ? 1800 : ($long ? 900 : 500)) . "\n";
            }
            if ($fidele) {
                $blocWeb .= "\n" . ($lien !== '' ? "Adapte CETTE recette" : "Pour chaque recette proposée, pars d'UNE de ces recettes et adapte-la")
                    . " en restant FIDÈLE au plat d'origine : même nom de plat, mêmes ingrédients principaux (protéine, légumes, féculent), "
                    . "mêmes épices et aromates (ne remplace jamais une épice par une autre : une poudre de colombo reste de la poudre de colombo, un ras-el-hanout reste un ras-el-hanout), "
                    . "même technique et même ordre de cuisson.\n"
                    . "Ne change QUE ce que le régime impose (et la sauce, voir SAUCE plus haut) : 1 portion aux quantités du plan ; matière grasse ramenée à la quantité du plan ; "
                    . "aliments qu'il n'aime pas (remplaçant indiqué) ; fromages non autorisés (cheddar ou emmental à la place) ; le soir, féculent à IG bas. "
                    . "Le midi, garde le féculent d'origine (ne remplace pas des pommes de terre par du quinoa ou du boulgour) dans la quantité du plan ; "
                    . "une purée de pommes de terre devient un écrasé moitié pommes de terre, moitié chou-fleur ou haricots blancs, comme le demande le régime.\n"
                    . "LÉGUMES : l'oignon, l'échalote et l'ail sont des aromates (30 à 60 g en tout), ils ne comptent pas dans les légumes du plan ; "
                    . "la carotte n'est pas un légume vert. S'il manque des légumes, augmente d'abord les légumes de la recette, "
                    . "puis ajoute UN ou deux légumes verts qui vont avec le plat, cuisinés DANS le plat (dans la farce, la sauce, la garniture). N'ajoute rien d'autre.\n"
                    . (count($inspi) > 1 ? "Chaque recette part d'une source DIFFÉRENTE et garde ce qui la distingue (ses ingrédients, ses épices, sa cuisson) : les recettes ne doivent pas être identiques.\n" : '')
                    . "Écris les étapes avec tes mots (ne recopie pas le texte du site). Dans \"changements\", liste chaque différence avec la recette d'origine. "
                    . "Mets dans \"source\" l'adresse de la recette d'origine.\n";
            } else {
                $blocWeb .= "\nInspire-toi de ces vraies recettes (associations, techniques, assaisonnements) mais ne les recopie pas : réécris-les avec tes mots, "
                    . "ramène-les à 1 portion, au régime et au plan (quantités, matière grasse réduite, légumes verts, fromages autorisés). "
                    . "Mets dans \"source\" l'adresse de la recette dont tu t'es le plus inspiré.\n";
            }
        }
        $noms0 = array('proteine' => 'protéine(s)', 'legume' => 'accompagnement(s) de légumes', 'feculent' => 'féculent(s)', 'sauce' => 'sauce(s)');
        $demande = $type != 'plat'
            ? "Propose " . $nb . " " . $noms0[$type] . " gourmand(s) et varié(s)" . ($envie !== '' ? ", selon sa demande : « " . $envie . " »" : '')
                . ($lien !== '' ? " en reprenant la partie correspondante de la recette d'origine ci-dessus" : '') . ". Chacun est " . self::consigneElement($type)
            : ($lien !== ''
            ? "Adapte la recette d'origine ci-dessus (une seule recette)." . ($envie !== '' ? " Il précise : « " . $envie . " »." : '')
            : ($envie !== ''
            ? "Il demande : « " . $envie . " ». Les " . $nb . " recette(s) doivent être EXACTEMENT ce plat-là (ou des variantes de ce plat), adaptées au régime et au plan. "
                . "Ne propose aucun autre plat."
            : "Propose " . $nb . " plat(s) gourmand(s) et varié(s), différents de ceux de son carnet."));
        $prompt = self::consignes()
            . (count($noms) ? "\nRecettes déjà dans son carnet (ne les propose pas telles quelles) : " . implode(' ; ', $noms) . "\n" : '') . "\n"
            . ($type == 'plat' ? self::formatRecette() : '')
            . (count($inspi) ? "Ajoute aussi la clé \"source\" (adresse de la recette d'inspiration).\n" : '')
            . $blocWeb
            . "\n=== SA DEMANDE (PRIORITAIRE) ===\n" . $demande
            . ($moment != 'tous' ? " Pour le " . $moment . "." : '')
            . ($type != 'plat' ? "\n" : ($fidele && count($inspi)
                ? "\nPour chaque recette : 1 portion, quantités du plan, fidèle au plat d'origine, seulement les fromages qu'il aime.\n"
                : "\nPour chaque recette : 1 portion, quantités du plan, légumes gourmands (aromatiques, 2 ou 3 légumes, cuisson qui colore, épices et herbes), seulement les fromages qu'il aime.\n"))
            . "Réponds UNIQUEMENT avec ce JSON : {\"recettes\":[ " . $nb . " recette(s) au format ci-dessus ]}";
        $brut = self::appeler($prompt);
        self::garderBrut($brut);
        try {
            $d = self::json($brut);
        } catch (Exception $e) {
            $d = null;
        }
        $liste = self::listeRecettes($d);
        $lisibles = array_filter(array_map(array(__CLASS__, 'finaliser'), $liste));
        if (count($lisibles) == 0 && trim($brut) !== '') {
            // la recette est écrite mais pas dans la forme attendue : on demande seulement de la remettre en forme (court, rapide)
            log::add('repas', 'info', self::nom() . ' : réponse pas dans la forme attendue, remise en forme demandée. Début : ' . mb_substr(preg_replace('/\s+/', ' ', $brut), 0, 400));
            $liste = self::listeRecettes(self::remettreEnForme($brut));
        }
        $out = array();
        $urls = array_column($inspi, 'url');
        foreach ($liste as $k => $r) {
            $x = self::finaliser($r);
            if ($x !== null) {
                $src = trim((string) ($r['source'] ?? ''));
                if (!in_array($src, $urls, true)) {
                    $src = $urls[$k] ?? ($urls[0] ?? ''); // adresse inventée ou absente : on garde une vraie inspiration
                }
                $x['source'] = $src;
                $out[] = $x;
            }
        }
        $out = self::sansDoublons($out);
        if (count($out) == 0) {
            foreach (self::$bruts as $k => $b) {
                log::add('repas', 'warning', self::nom() . ' : réponse illisible ' . ($k + 1) . '/' . count(self::$bruts) . ' (' . mb_strlen($b) . ' caractères), en entier : ' . mb_substr(preg_replace('/\s+/', ' ', $b), 0, 12000));
            }
            throw new Exception(self::nom() . ' n\'a proposé aucune recette lisible (réponse complète dans le log repas : copie-la-moi)');
        }
        return $out;
    }

    /**
     * Adapte une recette (souvent modifiée à la main : quantités changées, ingrédients ajoutés) :
     * Claude garde tes changements, réécrit les étapes et rééquilibre le reste pour rester dans le plan.
     */
    public static function adapter($r, $demande = '') {
        self::$typeDemande = in_array($r['type'] ?? '', array('proteine', 'legume', 'feculent', 'sauce'), true) ? $r['type'] : 'plat';
        $lignes = array();
        foreach ((array) ($r['ingredients'] ?? array()) as $i) {
            $lignes[] = trim(repas::texteQuantite($i) . ' ' . $i['n']);
        }
        $prompt = self::consignes()
            . "\nVoici une recette qu'il a modifiée lui-même (quantités changées, ingrédients ajoutés ou retirés) :\n"
            . 'Nom : ' . ($r['nom'] ?? '') . "\nMoment : " . ($r['moment'] ?? 'tous') . "\nIngrédients (1 portion) :\n- " . implode("\n- ", $lignes)
            . "\nÉtapes actuelles :\n" . ($r['etapes'] ?? '') . "\n\n"
            . "Adapte la recette : GARDE ses modifications (ses ingrédients et ses quantités) autant que le plan le permet ; "
            . "s'il dépasse le plan, rééquilibre d'abord les AUTRES ingrédients (ex. moins d'huile s'il a ajouté du fromage, moins de féculent s'il en a ajouté un autre). "
            . "Réécris les étapes pour qu'elles utilisent tous les ingrédients, dans le bon ordre. Change le nom si le plat a changé. "
            . "Si ses légumes sont fades (vapeur, nature, sans aromates), rends-les gourmands selon les règles LÉGUMES GOURMANDS : ajoute oignon, ail, épices, herbes ou une cuisson qui colore, sans retirer ce qu'il a choisi.\n\n"
            . self::formatRecette()
            . "Ajoute dans le JSON une clé \"changements\" : une phrase courte qui dit ce que tu as gardé et ce que tu as modifié, et pourquoi.\n"
            . (trim((string) $demande) !== '' ? "\n=== SA DEMANDE (PRIORITAIRE) ===\n« " . trim((string) $demande) . " » : applique-la à CETTE recette (" . ($r['nom'] ?? '') . "), sans changer de plat.\n" : '')
            . "Réponds UNIQUEMENT avec le JSON de la recette.";
        $d = self::json(self::appeler($prompt));
        $l = self::listeRecettes($d);
        if (count($l)) {
            $chg = $d['changements'] ?? null;
            $d = $l[0];
            if ($chg && empty($d['changements'])) {
                $d['changements'] = $chg;
            }
        }
        $x = self::finaliser($d);
        if ($x === null) {
            throw new Exception(self::nom() . ' n\'a pas renvoyé de réponse lisible');
        }
        return $x;
    }

    /**
     * Vérification d'une recette par Claude : respect du plan de la diététicienne et moment de la journée (midi, soir ou les deux).
     * Le plugin fournit ses propres calculs (quantités ramenées au plan, index glycémique, calories) ; Claude juge et propose.
     * Renvoie array(verdict, moment_conseille, pourquoi_moment, points[], resume, correction|null, moment_actuel).
     */
    public static function verifier($id) {
        $r = repas::recette($id);
        if ($r === null) {
            throw new Exception('Recette introuvable');
        }
        $lignes = array();
        foreach ((array) $r['ingredients'] as $i) {
            $lignes[] = trim(repas::texteQuantite($i) . ' ' . $i['n']) . ' [' . ($i['c'] ?? '') . ']';
        }
        $calc = array();
        foreach (array('midi', 'soir') as $m) {
            $aj = repas::ajuster($r['ingredients'], $m);
            $b = repas::bilan($aj);
            $ig = array();
            foreach ($aj as $i) {
                if (($i['c'] ?? '') == 'f') {
                    $ig[] = $i['n'] . ' : IG ' . (repas::indexGlycemique($i['n']) ?: 'inconnu');
                }
            }
            $kcal = null;
            try {
                $n = repasNutri::recette($r, $m);
                $kcal = round($n['kcal']) . ' kcal, protéines ' . round($n['proteines']) . ' g, glucides ' . round($n['glucides']) . ' g, lipides ' . round($n['lipides']) . ' g, fibres ' . round($n['fibres']) . ' g';
            } catch (Exception $e) {
            }
            $e = repas::ecartsPortion($aj, $m);
            $calc[] = strtoupper($m) . " (portion ajustée automatiquement par le plugin) : féculents " . round($b['fec']) . " g cuits, protéines " . round($b['prot'])
                . " g, légumes " . round($b['leg']) . " g, matière grasse " . number_format($b['gras'], 1, ',', '') . " c. à soupe"
                . ($kcal ? ' ; ' . $kcal : '') . ' ; ' . implode(' ; ', $ig) . ' ; écarts au plan : ' . (count($e) ? implode(', ', $e) : 'aucun');
        }
        $riches = in_array($r['proteine'], repas::$_riches, true);
        $prompt = self::consignes()
            . "\nVérifie cette recette du carnet :\nNom : " . $r['nom'] . "\nMoment actuel : " . $r['moment'] . " (tous = midi et soir)\nProtéine : " . $r['proteine']
            . ($riches ? ' (protéine riche : midi seulement)' : '') . "\nTemps : " . ($r['temps'] ? $r['temps'] . ' min' : 'inconnu')
            . "\nIngrédients (1 portion, catégorie entre crochets : p protéine, f féculent, l légume, g matière grasse, a autre) :\n- " . implode("\n- ", $lignes)
            . "\nÉtapes :\n" . $r['etapes'] . "\n\nCALCULS DU PLUGIN :\n" . implode("\n", $calc) . "\n\n"
            . "Juge : respect du plan (quantités, matière grasse cachée, légumes verts, IG des féculents, fait maison, goûts), et le meilleur moment (midi, soir ou tous). "
            . "Sois concret et bref. Si la recette doit être corrigée, donne la recette corrigée complète.\n\n"
            . "Réponds UNIQUEMENT avec ce JSON :\n"
            . '{"verdict":"conforme|a_ameliorer|non_conforme","moment_conseille":"midi|soir|tous","pourquoi_moment":"1 phrase",'
            . '"points":[{"type":"ok|attention|probleme","texte":"1 phrase"}],"resume":"1 ou 2 phrases","recette_corrigee":null}' . "\n"
            . "Si verdict n'est pas « conforme », remplace null par la recette corrigée au format suivant (garde le même nom si le plat ne change pas) :\n"
            . self::formatRecette();
        $d = self::json(self::appeler($prompt));
        $verdict = in_array($d['verdict'] ?? '', array('conforme', 'a_ameliorer', 'non_conforme'), true) ? $d['verdict'] : 'a_ameliorer';
        $mc = in_array($d['moment_conseille'] ?? '', array('midi', 'soir', 'tous'), true) ? $d['moment_conseille'] : $r['moment'];
        if ($riches) {
            $mc = 'midi'; // règle du plan, quelle que soit la réponse
        }
        $points = array();
        foreach ((array) ($d['points'] ?? array()) as $p) {
            if (is_array($p) && trim((string) ($p['texte'] ?? '')) !== '') {
                $points[] = array('type' => in_array($p['type'] ?? '', array('ok', 'attention', 'probleme'), true) ? $p['type'] : 'attention', 'texte' => trim((string) $p['texte']));
            }
        }
        $corr = null;
        if ($verdict != 'conforme' && is_array($d['recette_corrigee'] ?? null)) {
            $corr = self::finaliser($d['recette_corrigee']);
            if ($corr !== null) {
                $corr['moment'] = $riches ? 'midi' : $mc;
                $corr['id'] = intval($r['id']);
                $corr['origine'] = $r['origine'];
                $corr['source'] = $r['source'];
            }
        }
        $res = array(
            'id' => intval($r['id']), 'verdict' => $verdict, 'moment_actuel' => $r['moment'], 'moment_conseille' => $mc,
            'pourquoi_moment' => trim((string) ($d['pourquoi_moment'] ?? '')), 'points' => $points, 'resume' => trim((string) ($d['resume'] ?? '')),
            'correction' => $corr, 'date' => date('d/m/Y'),
        );
        $tout = self::verifications();
        $tout[intval($r['id'])] = $res;
        config::save('verifications', $tout, 'repas');
        return $res;
    }

    /** Dernière vérification gardée pour chaque recette (affichée dans le panneau) */
    public static function verifications() {
        $v = config::byKey('verifications', 'repas', array());
        if (is_string($v)) {
            $v = json_decode($v, true);
        }
        $out = array();
        foreach ((is_array($v) ? $v : array()) as $id => $x) {
            if (is_array($x) && DB::Prepare("SELECT id FROM repas_recette WHERE id = :id", array('id' => intval($id)), DB::FETCH_TYPE_ROW)) {
                $out[intval($id)] = $x;
            }
        }
        return $out;
    }

    /** Réponses brutes de l'IA, écrites en entier dans le log si rien n'est lisible */
    private static $bruts = array();

    /** Propositions presque identiques (mêmes ingrédients) : une seule est gardée */
    private static function sansDoublons($liste) {
        $garde = array();
        $sigs = array();
        foreach ($liste as $r) {
            $sig = array();
            foreach ((array) $r['ingredients'] as $i) {
                $sig[repas::norm((string) $i['n']) . '|' . round(floatval($i['q'] ?? 0))] = 1;
            }
            $double = false;
            foreach ($sigs as $s2) {
                $commun = count(array_intersect_key($sig, $s2));
                $tout = count($sig + $s2);
                if ($tout > 0 && $commun / $tout >= 0.8) {
                    $double = true;
                    break;
                }
            }
            if (!$double) {
                $garde[] = $r;
                $sigs[] = $sig;
            }
        }
        if (count($garde) < count($liste)) {
            log::add('repas', 'info', (count($liste) - count($garde)) . ' proposition(s) en double retirée(s)');
        }
        return $garde;
    }
    private static function garderBrut($brut) {
        self::$bruts[] = (string) $brut;
    }

    /** Deuxième demande, courte : remettre au bon format JSON les recettes que l'IA a déjà écrites */
    private static function remettreEnForme($brut) {
        $prompt = "Voici une réponse qui contient une ou plusieurs recettes, mais pas dans le bon format :\n\n" . mb_substr($brut, 0, 6000)
            . "\n\nRemets ces recettes, sans rien changer aux ingrédients ni aux quantités, dans ce format :\n" . self::formatRecette()
            . "Réponds UNIQUEMENT avec ce JSON : {\"recettes\":[ ... ]}";
        $nuit = self::$nuit;
        self::$nuit = false; // pas de réflexion : simple remise en forme
        try {
            $r = self::appeler($prompt);
            self::garderBrut($r);
            return self::json($r);
        } catch (Exception $e) {
            log::add('repas', 'warning', 'Remise en forme : ' . $e->getMessage());
            return null;
        } finally {
            self::$nuit = $nuit;
        }
    }

    /** Clés sans accents ni majuscules, et synonymes ramenés aux noms attendus (« ingrédients », « titre », « préparation »…) */
    private static function cles($d) {
        if (!is_array($d)) {
            return $d;
        }
        $syn = array('titre' => 'nom', 'title' => 'nom', 'name' => 'nom', 'nom_recette' => 'nom', 'nom_du_plat' => 'nom', 'plat' => 'nom',
            'preparation' => 'etapes', 'instructions' => 'etapes', 'steps' => 'etapes', 'etape' => 'etapes', 'recette_etapes' => 'etapes',
            'ingredient' => 'ingredients', 'liste_ingredients' => 'ingredients', 'temps_preparation' => 'temps', 'duree' => 'temps', 'time' => 'temps',
            'qte' => 'quantite', 'quantity' => 'quantite', 'qty' => 'quantite', 'unit' => 'unite', 'aliment' => 'nom_ing', 'produit' => 'nom_ing');
        $out = array();
        foreach ($d as $k => $v) {
            if (is_string($k)) {
                $k2 = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(repas::norm($k))), '_');
                $k = $syn[$k2] ?? $k2;
                if (isset($out[$k])) {
                    continue;
                }
            }
            $out[$k] = self::cles($v);
        }
        return $out;
    }

    /** Les IA locales ne rangent pas toujours la réponse pareil : {"recettes":[…]}, {"recette":{…}}, une recette seule, une liste… */
    private static function listeRecettes($d) {
        $d = self::cles($d);
        if (!is_array($d)) {
            return array();
        }
        foreach (array('recettes', 'recipes', 'recette', 'recipe', 'propositions') as $k) {
            if (isset($d[$k])) {
                $v = $d[$k];
                if (is_array($v) && isset($v['nom'])) {
                    return array($v);
                }
                $l = array();
                foreach ((array) $v as $kk => $vv) {
                    if (is_array($vv) && !isset($vv['nom']) && is_string($kk) && isset($vv['ingredients'])) {
                        $vv['nom'] = $kk; // recette rangée sous son nom
                    }
                    $l[] = $vv;
                }
                return $l;
            }
        }
        if (isset($d['nom']) || isset($d['name'])) {
            return array($d);
        }
        if (array_keys($d) === range(0, count($d) - 1)) {
            return $d;
        }
        foreach ($d as $v) {
            if (is_array($v) && (isset($v[0]['nom']) || isset($v[0]['ingredients']))) {
                return $v;
            }
        }
        return array();
    }

    /** Recette de Claude → recette du plugin, ramenée au plan (adaptation de sécurité), sans l'enregistrer */
    private static function finaliser($r) {
        if (is_array($r) && !isset($r['nom']) && isset($r['name'])) {
            $r['nom'] = $r['name'];
        }
        if (!is_array($r) || trim((string) ($r['nom'] ?? '')) === '') {
            return null;
        }
        if (is_array($r['etapes'] ?? null)) {
            $r['etapes'] = implode("\n", array_map(function ($e) {
                return is_array($e) ? (string) ($e['texte'] ?? $e['text'] ?? implode(' ', array_filter($e, 'is_scalar'))) : (string) $e;
            }, $r['etapes']));
        }
        $ings = array();
        $liste = $r['ingredients'] ?? array();
        if (is_string($liste)) {
            $liste = preg_split('/\r?\n|;|•/u', $liste);
        } elseif (is_array($liste) && count($liste) && array_keys($liste) !== range(0, count($liste) - 1)) {
            // {"blanc de poulet":"150 g", …}
            $l = array();
            foreach ($liste as $kk => $vv) {
                $l[] = is_scalar($vv) ? trim($vv . ' ' . $kk) : $vv;
            }
            $liste = $l;
        }
        foreach ((array) $liste as $i) {
            if (is_array($i) && isset($i['ingredients']) && is_string($i['ingredients']) && !isset($i['nom'])) {
                $i['nom'] = $i['ingredients']; // {"ingredient":"poulet","quantite":150}
            }
            if (is_array($i) && isset($i['nom_ing']) && !isset($i['nom'])) {
                $i['nom'] = $i['nom_ing'];
            }
            if (is_array($i) && isset($i['nom']) && isset($i['quantite']) && !is_numeric($i['quantite']) && is_string($i['quantite'])) {
                $i = trim($i['quantite'] . ' ' . ($i['unite'] ?? '') . ' ' . $i['nom']); // « 150 g » rangé dans la quantité
            }
            if (is_array($i) && !isset($i['n']) && !isset($i[2]) && (isset($i['nom']) || isset($i['name']))) {
                // forme {"quantite":150,"unite":"g","nom":"…","categorie":"p"}
                $i = array('q' => isset($i['quantite']) || isset($i['quantity']) ? floatval($i['quantite'] ?? $i['quantity']) : null,
                    'u' => (string) ($i['unite'] ?? $i['unit'] ?? ''), 'n' => (string) ($i['nom'] ?? $i['name']), 'c' => (string) ($i['categorie'] ?? $i['category'] ?? $i['c'] ?? ''));
            }
            if (is_array($i) && isset($i[2])) {
                $ings[] = array('q' => is_numeric($i[0]) ? floatval($i[0]) : null, 'u' => (string) $i[1], 'n' => (string) $i[2], 'c' => (string) ($i[3] ?? ''));
            } elseif (is_array($i) && isset($i['n'])) {
                $ings[] = $i;
            } elseif (is_string($i) && ($a = repas::analyserLigne($i))) {
                $ings[] = $a;
            }
        }
        $ings = repas::normaliserIngs($ings);
        if (count($ings) < 2) {
            return null;
        }
        $proteine = isset(repas::$_proteines[$r['proteine'] ?? '']) ? $r['proteine'] : repas::proteineDe($ings, $r['nom']);
        $moment = in_array($r['moment'] ?? '', array('midi', 'soir', 'tous'), true) ? $r['moment'] : 'tous';
        if (in_array($proteine, repas::$_riches, true)) {
            $moment = 'midi';
        }
        $x = array(
            'nom' => trim((string) $r['nom']), 'moment' => $moment, 'proteine' => $proteine,
            'temps' => isset($r['temps']) && is_numeric($r['temps']) ? intval($r['temps']) : null,
            'gamelle' => !isset($r['gamelle']) || !empty($r['gamelle']) ? 1 : 0, 'plaisir' => !empty($r['plaisir']) ? 1 : 0,
            'ingredients' => $ings, 'etapes' => trim(str_replace("\r", '', (string) ($r['etapes'] ?? ''))),
            'changements' => trim((string) ($r['changements'] ?? '')), 'origine' => 'claude', 'adaptations' => array(),
        );
        if (self::$typeDemande != 'plat') {
            // élément d'assemblage : sa partie principale ramenée à 1 portion, rien d'autre à ajouter
            $x['type'] = self::$typeDemande;
            $x['famille'] = isset(repasAssemblage::$_familles[$r['famille'] ?? '']) ? $r['famille'] : 'neutre';
            // ce qui n'appartient pas à l'élément (viande dans des légumes, féculent avec une protéine…) est retiré
            $t = $x['type'];
            if ($t == 'sauce') {
                $ings = array_values(array_filter($ings, function ($i) {
                    return !in_array($i['c'], array('p', 'f'), true) || repas::grammes($i['q'], (string) $i['u'], $i['n']) <= 15; // maïzena, farine pour lier
                }));
                if (count($ings) < 2) {
                    return null;
                }
                $x['ingredients'] = $ings;
                $x['plaisir'] = 0;
                $x['proteine'] = 'autre';
                $x['moment'] = 'tous';
                $x['ecarts'] = array();
                return $x;
            }
            $ings = array_values(array_filter($ings, function ($i) use ($t) {
                $c = $i['c'];
                if ($t == 'legume') return !in_array($c, array('p', 'f'), true);
                if ($t == 'proteine') return $c != 'f' && ($c != 'l' || repas::estAromate($i['n']));
                return $c != 'p' && ($c != 'l' || repas::estAromate($i['n']) || repas::grammes($i['q'], (string) $i['u'], $i['n']) <= 30);
            }));
            $b = repas::bilan($ings);
            if (($t == 'proteine' && $b['prot'] < 40) || ($t == 'legume' && $b['vert'] + $b['sucre'] < 40) || ($t == 'feculent' && $b['fec'] < 40)) {
                return null; // pas vraiment l'élément demandé
            }
            $x['ingredients'] = repasAssemblage::ajusterElement($ings, $x['type']);
            $x['plaisir'] = 0;
            if ($x['type'] != 'proteine') {
                $x['proteine'] = 'autre';
                $x['moment'] = in_array($r['moment'] ?? '', array('midi', 'soir'), true) ? $r['moment'] : 'tous';
            }
            $x['ecarts'] = array();
            return $x;
        }
        if (repas::horsPlan($x)) {
            list($x['ingredients'], $x['adaptations']) = repas::adapterAuPlan($ings, $moment);
            $ep = repas::etapePoelee($x['ingredients']);
            if ($ep !== '') {
                $x['etapes'] = trim($x['etapes'] . "\n" . $ep);
            }
            foreach ($x['ingredients'] as &$i0) {
                unset($i0['poelee']);
            }
            unset($i0);
        }
        $x['ecarts'] = repas::ecartsPrevus($x);
        return $x;
    }
}
