<?php
/* Plugin Jeedom « repas » — gestion des repas selon le plan diététique
 * v1 : plan, goûts, stock, recettes, menu, couverts (garde), commandes.
 */
require_once __DIR__ . '/../../../../core/php/core.inc.php';
require_once __DIR__ . '/repasCourses.php';
require_once __DIR__ . '/repasGen.php';
require_once __DIR__ . '/repasNutri.php';
require_once __DIR__ . '/repasClaude.php';
require_once __DIR__ . '/repasAssemblage.php';
require_once __DIR__ . '/repasAgent.php';
require_once __DIR__ . '/repasMemoire.php';

class repas extends eqLogic {

    /** À augmenter à chaque changement de tables : le plugin se met à jour tout seul, même sans relancer l'installation */
    const VERSION_BASE = 26;

    public static function verifierBase() {
        if (intval(config::byKey('version_base', 'repas', 0)) >= self::VERSION_BASE) {
            return;
        }
        self::installDb();
        self::initConfig();
        foreach (eqLogic::byType('repas') as $eq) {
            $eq->save(); // commandes manquantes
        }
        config::save('version_base', self::VERSION_BASE, 'repas');
        log::add('repas', 'info', 'Base de données du plugin mise à jour (version ' . self::VERSION_BASE . ')');
    }

    /** Première installation : goûts de départ (il ne mange que le cheddar et l'emmental) */
    public static function goutsDepart() {
        if (count(self::gouts())) {
            return;
        }
        foreach (array('parmesan', 'mozzarella', 'chèvre', 'reblochon', 'raclette', 'camembert', 'feta', 'comté', 'gruyère', 'roquefort', 'bleu d\'Auvergne',
            'gorgonzola', 'ricotta', 'mascarpone', 'burrata', 'boursin', 'brie', 'munster', 'tomme', 'halloumi', 'pecorino', 'grana padano', 'fromage frais', 'fromage à tartiner') as $f) {
            self::addGout($f, 'naime_pas', 'emmental râpé');
        }
        foreach (array('cheddar', 'emmental') as $f) {
            self::addGout($f, 'adore');
        }
    }

    /** v12.0 : l'IA est le plugin Agent Ollama : abonnement Claude, clé API, autre IA et agentia retirés (jeton et connexion effacés) */
    public static function retirerClaude() {
        foreach (array('claude_mode', 'claude_jeton', 'claude_cle', 'claude_modele', 'ia_url', 'ia_cle', 'ia_modele', 'ia_nom', 'agentia_modele', 'nuit_reflexion_max') as $k) {
            config::remove($k, 'repas');
        }
        $dir = realpath(__DIR__ . '/../..');
        if ($dir) {
            foreach (array('/data/claude_home', '/resources/install_claude.sh', '/resources/claude_login.py', '/agentia') as $d) {
                if (file_exists($dir . $d)) {
                    shell_exec('rm -rf ' . escapeshellarg($dir . $d));
                }
            }
        }
        try {
            log::remove('repas_login');
            log::remove('repas_update');
        } catch (Exception $e) {
        }
    }

    /** Protéines « riches » : midi uniquement, nombre limité par semaine */
    public static $_riches = array('viande_rouge', 'poisson_gras', 'charcuterie');

    public static $_proteines = array(
        'volaille' => 'Volaille',
        'viande_blanche' => 'Viande blanche (veau, porc filet)',
        'jambon' => 'Jambon dégraissé',
        'viande_rouge' => 'Viande rouge',
        'charcuterie' => 'Saucisses / charcuterie',
        'poisson_blanc' => 'Poisson blanc',
        'poisson_gras' => 'Poisson gras',
        'fruits_de_mer' => 'Fruits de mer',
        'oeufs' => 'Œufs',
        'legumineuses' => 'Légumineuses',
        'autre' => 'Autre',
    );

    /* =====================================================================
     * Installation
     * ===================================================================== */

    public static function installDb() {
        $sql = array(
            "CREATE TABLE IF NOT EXISTS `repas_gout` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `nom` VARCHAR(127) NOT NULL,
                `type` VARCHAR(16) NOT NULL DEFAULT 'naime_pas',
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS `repas_stock` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `nom` VARCHAR(127) NOT NULL,
                `quantite` DOUBLE NOT NULL DEFAULT 0,
                `unite` VARCHAR(16) NOT NULL DEFAULT 'u',
                `dlc` DATE NULL,
                `lieu` VARCHAR(16) NOT NULL DEFAULT 'frigo',
                `prix` DOUBLE NULL,
                `reste` TINYINT NOT NULL DEFAULT 0,
                `maj` DATETIME NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS `repas_recette` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `nom` VARCHAR(255) NOT NULL,
                `moment` VARCHAR(8) NOT NULL DEFAULT 'tous',
                `proteine` VARCHAR(32) NOT NULL DEFAULT 'autre',
                `temps` INT NULL,
                `ingredients` TEXT NULL,
                `etapes` TEXT NULL,
                `source` VARCHAR(512) NULL,
                `avis` TINYINT NOT NULL DEFAULT 0,
                `note` TINYINT NULL,
                `commentaire` TEXT NULL,
                `nb_fait` INT NOT NULL DEFAULT 0,
                `derniere_date` DATE NULL,
                `statut` VARCHAR(16) NOT NULL DEFAULT 'valide',
                `cree` DATETIME NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS `repas_menu` (
                `jour` DATE NOT NULL,
                `moment` VARCHAR(8) NOT NULL,
                `recette_id` INT NULL,
                `texte` VARCHAR(255) NULL,
                `couverts_force` DOUBLE NULL,
                `mange` TINYINT NOT NULL DEFAULT 0,
                `deduction` TEXT NULL,
                PRIMARY KEY (`jour`, `moment`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        );
        $sql[] = "ALTER TABLE `repas_recette` ADD COLUMN IF NOT EXISTS `origine` VARCHAR(16) NOT NULL DEFAULT 'manuel'";
        // v24 : éléments à assembler (protéine, légumes, féculent) et assemblages
        $sql[] = "ALTER TABLE `repas_recette` ADD COLUMN IF NOT EXISTS `type` VARCHAR(12) NOT NULL DEFAULT 'plat'";
        $sql[] = "ALTER TABLE `repas_recette` ADD COLUMN IF NOT EXISTS `famille` VARCHAR(16) NULL";
        $sql[] = "ALTER TABLE `repas_recette` ADD COLUMN IF NOT EXISTS `composants` VARCHAR(64) NULL";
        $sql[] = "CREATE TABLE IF NOT EXISTS `repas_course` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `semaine` DATE NOT NULL,
                `nom` VARCHAR(127) NOT NULL,
                `quantite` DOUBLE NULL,
                `unite` VARCHAR(16) NULL,
                `paquets` INT NULL,
                `magasin` VARCHAR(32) NOT NULL DEFAULT 'Super U',
                `rayon` VARCHAR(32) NOT NULL DEFAULT 'Épicerie',
                `prix_estime` DOUBLE NULL,
                `coche` TINYINT NOT NULL DEFAULT 0,
                `prix_paye` DOUBLE NULL,
                `manuel` TINYINT NOT NULL DEFAULT 0,
                `produit_id` INT NULL,
                `stock_id` INT NULL,
                `stock_q` DOUBLE NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $sql[] = "ALTER TABLE `repas_course` ADD COLUMN IF NOT EXISTS `pour` VARCHAR(512) NULL";
        // v25 : conditionnement (barquette de 1 kg pour 500 g de besoin) : ce qu'on achète vraiment
        $sql[] = "ALTER TABLE `repas_course` ADD COLUMN IF NOT EXISTS `achat_q` DOUBLE NULL";
        $sql[] = "ALTER TABLE `repas_course` ADD COLUMN IF NOT EXISTS `cond_q` DOUBLE NULL";
        $sql[] = "ALTER TABLE `repas_menu` ADD COLUMN IF NOT EXISTS `pour_demain` TINYINT NOT NULL DEFAULT 0";
        $sql[] = "ALTER TABLE `repas_menu` ADD COLUMN IF NOT EXISTS `reste` TINYINT NOT NULL DEFAULT 0";
        $sql[] = "ALTER TABLE `repas_recette` ADD COLUMN IF NOT EXISTS `gamelle` TINYINT NOT NULL DEFAULT 1";
        $sql[] = "ALTER TABLE `repas_recette` ADD COLUMN IF NOT EXISTS `plaisir` TINYINT NOT NULL DEFAULT 0";
        $sql[] = "ALTER TABLE `repas_menu` ADD COLUMN IF NOT EXISTS `source_jour` DATE NULL";
        $sql[] = "ALTER TABLE `repas_gout` ADD COLUMN IF NOT EXISTS `remplace` VARCHAR(127) NULL";
        // v12.7 : entrée du repas (NULL = choisie par le plugin, 0 = pas d'entrée ce repas-là)
        $sql[] = "ALTER TABLE `repas_menu` ADD COLUMN IF NOT EXISTS `entree_id` INT NULL";
        foreach ($sql as $q) {
            DB::Prepare($q, array(), DB::FETCH_TYPE_ROW);
        }
    }

    /** Importe la bibliothèque de départ si aucune recette « base » n'existe */
    /* ---------------- v12.1 : export / import du carnet (Jeedom de test → prod) ---------------- */

    private static function colonnesRecette() {
        $c = array();
        foreach ((array) DB::Prepare("SHOW COLUMNS FROM repas_recette", array(), DB::FETCH_TYPE_ALL) as $r) {
            $c[] = $r['Field'];
        }
        return $c;
    }

    /** Ton carnet : tes recettes (IA, web, perso, assemblages composés) et tes avis sur les recettes de base */
    public static function exporterRecettes() {
        $out = array();
        foreach ((array) DB::Prepare("SELECT * FROM repas_recette WHERE origine <> 'auto' ORDER BY id", array(), DB::FETCH_TYPE_ALL) as $r) {
            if ($r['origine'] === 'base') {
                if (intval($r['avis']) == 0 && $r['note'] === null && trim((string) $r['commentaire']) === '' && intval($r['nb_fait']) == 0) {
                    continue; // recette de base jamais touchée : déjà dans le plugin
                }
                $r = array_intersect_key($r, array_flip(array('id', 'nom', 'origine', 'avis', 'note', 'commentaire', 'nb_fait', 'derniere_date', 'plaisir', 'gamelle', 'moment')));
            }
            $out[] = $r;
        }
        return array('plugin' => 'repas', 'version' => 1, 'date' => date('Y-m-d H:i'), 'recettes' => $out);
    }

    /**
     * Ajoute le carnet exporté : une recette déjà présente (même nom) n'est pas doublée,
     * elle reçoit seulement ton avis, ta note et ton commentaire s'il n'y en avait pas.
     */
    public static function importerRecettes($json) {
        $d = is_array($json) ? $json : json_decode((string) $json, true);
        if (!is_array($d) || ($d['plugin'] ?? '') !== 'repas' || !is_array($d['recettes'] ?? null)) {
            throw new Exception(__('Ce fichier n\'est pas un export du carnet du plugin repas', __FILE__));
        }
        $cols = array_flip(self::colonnesRecette());
        unset($cols['id']);
        $parNom = array();
        foreach ((array) DB::Prepare("SELECT id, nom, avis, note, commentaire FROM repas_recette", array(), DB::FETCH_TYPE_ALL) as $r) {
            $parNom[self::norm($r['nom'])] = $r;
        }
        $map = array();
        $assemblages = array();
        $n = array('ajoutees' => 0, 'avis' => 0, 'deja' => 0);
        foreach ($d['recettes'] as $r) {
            if (!is_array($r) || trim((string) ($r['nom'] ?? '')) === '') {
                continue;
            }
            $cle = self::norm($r['nom']);
            if (isset($parNom[$cle])) {
                $ici = $parNom[$cle];
                $map[intval($r['id'] ?? 0)] = intval($ici['id']);
                $maj = array();
                if (intval($ici['avis']) == 0 && intval($r['avis'] ?? 0) != 0) $maj['avis'] = intval($r['avis']);
                if ($ici['note'] === null && ($r['note'] ?? null) !== null) $maj['note'] = intval($r['note']);
                if (trim((string) $ici['commentaire']) === '' && trim((string) ($r['commentaire'] ?? '')) !== '') $maj['commentaire'] = (string) $r['commentaire'];
                if (count($maj)) {
                    $set = implode(', ', array_map(function ($k) { return '`' . $k . '` = :' . $k; }, array_keys($maj)));
                    DB::Prepare("UPDATE repas_recette SET " . $set . " WHERE id = :id", array_merge($maj, array('id' => intval($ici['id']))), DB::FETCH_TYPE_ROW);
                    $n['avis']++;
                } else {
                    $n['deja']++;
                }
                continue;
            }
            if (($r['origine'] ?? '') === 'base') {
                continue; // avis sur une recette de base absente ici : rien à créer
            }
            $ligne = array_intersect_key($r, $cols);
            $ligne['statut'] = $ligne['statut'] ?? 'valide';
            $ks = array_keys($ligne);
            DB::Prepare("INSERT INTO repas_recette (`" . implode('`, `', $ks) . "`) VALUES (:" . implode(', :', $ks) . ")", $ligne, DB::FETCH_TYPE_ROW);
            $id = intval(DB::Prepare("SELECT LAST_INSERT_ID() AS id", array(), DB::FETCH_TYPE_ROW)['id']);
            $map[intval($r['id'] ?? 0)] = $id;
            $parNom[$cle] = array('id' => $id, 'nom' => $r['nom'], 'avis' => $r['avis'] ?? 0, 'note' => $r['note'] ?? null, 'commentaire' => $r['commentaire'] ?? '');
            if (($r['type'] ?? '') === 'assemblage' && !empty($r['composants'])) {
                $assemblages[$id] = (string) $r['composants'];
            }
            $n['ajoutees']++;
        }
        // assemblages : les numéros des éléments ont changé
        foreach ($assemblages as $id => $comp) {
            $ids = array();
            foreach (explode('-', $comp) as $x) {
                $ids[] = isset($map[intval($x)]) ? $map[intval($x)] : 0;
            }
            if (in_array(0, $ids, true)) {
                DB::Prepare("UPDATE repas_recette SET composants = NULL WHERE id = :id", array('id' => $id), DB::FETCH_TYPE_ROW);
            } else {
                DB::Prepare("UPDATE repas_recette SET composants = :c WHERE id = :id", array('c' => implode('-', $ids), 'id' => $id), DB::FETCH_TYPE_ROW);
            }
        }
        log::add('repas', 'info', 'Import du carnet : ' . $n['ajoutees'] . ' recette(s) ajoutée(s), ' . $n['avis'] . ' avis repris, ' . $n['deja'] . ' déjà présente(s)');
        return $n;
    }

    public static function importRecettesBase($force = false) {
        $n = DB::Prepare("SELECT COUNT(*) AS n FROM repas_recette WHERE origine = 'base'", array(), DB::FETCH_TYPE_ROW);
        $dejaImportees = intval($n['n']) > 0;
        $data = json_decode(file_get_contents(__DIR__ . '/../data/recettes_base.json'), true);
        if (!is_array($data)) {
            throw new Exception('recettes_base.json illisible');
        }
        $nb = 0;
        $connues = config::byKey('base_connues', 'repas', array());
        $connues = is_array($connues) ? $connues : array();
        $liees = repasClaude::saucesLiees();
        foreach ($data as $r) {
            $exist = DB::Prepare("SELECT id, origine FROM repas_recette WHERE nom = :n", array('n' => $r['nom']), DB::FETCH_TYPE_ROW);
            if (is_array($exist) && count($exist) > 0) {
                // recette de base déjà là : on met à jour les étapes (cuissons détaillées), sauf si elle a été reliée à une sauce maison
                if ($exist['origine'] == 'base' && !isset($liees[$exist['id']])) {
                    DB::Prepare("UPDATE repas_recette SET etapes = :e, temps = :t, gamelle = :g, plaisir = :p, type = :ty, famille = :fa WHERE id = :id",
                        array('e' => $r['etapes'], 't' => $r['temps'], 'g' => isset($r['gamelle']) && !$r['gamelle'] ? 0 : 1, 'p' => !empty($r['plaisir']) ? 1 : 0,
                            'ty' => $r['type'] ?? 'plat', 'fa' => $r['famille'] ?? null, 'id' => $exist['id']), DB::FETCH_TYPE_ROW);
                    if (!empty($r['depuis'])) {
                        // recettes récentes : les quantités ont pu être corrigées pour coller au plan
                        $ings = array();
                        foreach ($r['ingredients'] as $i) {
                            $ings[] = array('q' => $i[0], 'u' => $i[1], 'n' => $i[2], 'c' => $i[3]);
                        }
                        DB::Prepare("UPDATE repas_recette SET ingredients = :i WHERE id = :id", array('i' => json_encode($ings, JSON_UNESCAPED_UNICODE), 'id' => $exist['id']), DB::FETCH_TYPE_ROW);
                    }
                }
                continue;
            }
            $connue = in_array($r['nom'], $connues, true) || (count($connues) == 0 && empty($r['depuis']));
            if ($dejaImportees && !$force && $connue) {
                continue; // recette de base supprimée volontairement : on ne la remet pas
            }
            $ings = array();
            foreach ($r['ingredients'] as $i) {
                $ings[] = array('q' => $i[0], 'u' => $i[1], 'n' => $i[2], 'c' => $i[3]);
            }
            self::insertRecette(array(
                'nom' => $r['nom'], 'moment' => $r['moment'], 'proteine' => $r['proteine'], 'temps' => $r['temps'],
                'ingredients' => $ings, 'etapes' => $r['etapes'], 'source' => (string) ($r['source'] ?? ''), 'origine' => ($r['origine'] ?? '') === 'claude' ? 'claude' : 'base',
                'gamelle' => isset($r['gamelle']) && !$r['gamelle'] ? 0 : 1,
                'plaisir' => !empty($r['plaisir']) ? 1 : 0,
                'type' => $r['type'] ?? 'plat', 'famille' => $r['famille'] ?? null,
            ));
            $nb++;
        }
        $noms = array();
        foreach ($data as $r) {
            $noms[] = $r['nom'];
        }
        config::save('base_connues', $noms, 'repas');
        return $nb;
    }

    /** Insertion directe d'une recette déjà structurée (base, IA) */
    public static function insertRecette($r) {
        $ings = self::normaliserIngs($r['ingredients'] ?? array());
        return self::insererNormalise($r, $ings);
    }

    /** Ingrédients nettoyés (quantité, unité, nom, catégorie ; farineux comptés en féculents) */
    public static function normaliserIngs($liste) {
        $ings = array();
        foreach ((array) $liste as $i) {
            if (!isset($i['n']) || trim($i['n']) === '') {
                continue;
            }
            $q = (isset($i['q']) && $i['q'] !== null && $i['q'] !== '') ? floatval($i['q']) : null;
            $u = self::normUnit($i['u'] ?? '') ?: ($q !== null ? 'u' : '');
            $c = in_array($i['c'] ?? '', array('f', 'l', 'p', 'g', 'a'), true) ? $i['c'] : self::categorieIngredient($i['n']);
            if ($c == 'l' && self::estFarineux($i['n'])) {
                $c = 'f';
            }
            $ings[] = array('q' => $q, 'u' => $u, 'n' => trim($i['n']), 'c' => $c);
        }
        return $ings;
    }

    private static function insererNormalise($r, $ings) {
        $proteine = isset(self::$_proteines[$r['proteine'] ?? '']) ? $r['proteine'] : 'autre';
        $moment = in_array($r['moment'] ?? '', array('tous', 'midi', 'soir'), true) ? $r['moment'] : 'tous';
        if (in_array($proteine, self::$_riches, true)) {
            $moment = 'midi';
        }
        DB::Prepare(
            "INSERT INTO repas_recette (nom, moment, proteine, temps, ingredients, etapes, source, commentaire, statut, origine, gamelle, plaisir, type, famille, cree)
             VALUES (:nom, :moment, :proteine, :temps, :ing, :etapes, :source, :com, 'valide', :origine, :gamelle, :plaisir, :type, :famille, NOW())",
            array(
                'nom' => mb_substr(trim($r['nom']), 0, 250), 'moment' => $moment, 'proteine' => $proteine,
                'temps' => isset($r['temps']) && $r['temps'] !== '' ? intval($r['temps']) : null,
                'ing' => json_encode($ings, JSON_UNESCAPED_UNICODE), 'etapes' => (string) ($r['etapes'] ?? ''),
                'source' => (string) ($r['source'] ?? ''), 'com' => (string) ($r['commentaire'] ?? ''),
                'origine' => (string) ($r['origine'] ?? 'manuel'),
                'gamelle' => isset($r['gamelle']) && !$r['gamelle'] ? 0 : 1,
                'plaisir' => !empty($r['plaisir']) ? 1 : 0,
                'type' => in_array($r['type'] ?? '', array('proteine', 'legume', 'feculent', 'sauce', 'entree'), true) ? $r['type'] : 'plat',
                'famille' => isset(repasAssemblage::$_familles[$r['famille'] ?? '']) ? $r['famille'] : null,
            ),
            DB::FETCH_TYPE_ROW
        );
        $row = DB::Prepare("SELECT MAX(id) AS id FROM repas_recette", array(), DB::FETCH_TYPE_ROW);
        return intval($row['id']);
    }

    /* ---------- catégorie d'ingrédient : f féculent, l légume, p protéine, g matière grasse, a autre ---------- */
    public static function categorieIngredient($nom) {
        $k = (string) $nom;
        if (!isset(self::$_cacheCat[$k])) {
            if (count(self::$_cacheCat) > 20000) {
                self::$_cacheCat = array();
            }
            self::$_cacheCat[$k] = self::categorieCalcul($k);
        }
        return self::$_cacheCat[$k];
    }

    private static function categorieCalcul($nom) {
        $mots = array(
            'f' => array('pates', 'pate', 'riz', 'semoule', 'ebly', 'ble', 'quinoa', 'boulgour', 'polenta', 'pomme de terre', 'patate douce', 'pain', 'lentille', 'pois chiche', 'haricot blanc', 'haricot rouge', 'flageolet', 'pois casse', 'petits pois', 'petit poi', 'vermicelle', 'tagliatelle', 'spaghetti', 'penne', 'coquillette', 'gnocchi', 'galette', 'tortilla', 'farine', 'mais', 'marron', 'cereale', 'nouille',
                'lasagne', 'plaque', 'cannelloni', 'ravioli', 'raviole', 'conchiglion', 'orzo', 'fusilli', 'macaroni', 'linguine', 'farfalle', 'crozet',
                'udon', 'soba', 'ramen', 'couscous', 'biscotte', 'wrap', 'pita', 'bun', 'puree', 'grenaille', 'frite', 'potatoe', 'epeautre', 'orge', 'conchiglioni',
                'sarrasin', 'millet', 'risotto', 'arborio', 'baguette', 'pate a pizza', 'pate brisee', 'pate feuilletee'),
            'p' => array('poulet', 'dinde', 'veau', 'porc', 'boeuf', 'steak', 'jambon', 'cabillaud', 'colin', 'merlan', 'merlu', 'lieu', 'saumon', 'truite', 'thon', 'sardine', 'maquereau', 'hareng', 'crevette', 'moule', 'saint jacque', 'seiche', 'calamar', 'oeuf', 'saucisse', 'bavette', 'canard', 'filet mignon', 'escalope', 'cheval', 'poisson', 'dos de', 'pave de',
                'lardon', 'chorizo', 'bacon', 'merguez', 'poitrine', 'pancetta', 'agneau', 'gambas', 'lotte', 'sole', 'dorade', 'daurade', 'eglefin',
                'haddock', 'rouget', 'limande', 'encornet', 'poulpe', 'surimi', 'coquelet', 'pintade', 'lapin', 'viande', 'hache de', 'paupiette',
                'poule', 'poularde', 'chapon', 'gite', 'macreuse', 'plat de cote', 'tendron', 'osso buco', 'noix de veau', 'quasi', 'filet de poisson',
                'lieu noir', 'julienne', 'perche', 'bar', 'loup', 'fletan', 'tilapia', 'panga', 'raie', 'turbot', 'sebaste', 'anchois', 'palourde',
                'coque', 'langoustine', 'homard', 'crabe', 'noix de saint jacque', 'pave', 'echine', 'cote de porc', 'travers', 'andouillette', 'boudin',
                'chipolata', 'saucisson', 'knacki', 'hachis', 'tartare', 'carpaccio', 'emince', 'blanc de', 'suprem', 'pilon', 'manchon', 'foie',
                'cordon bleu', 'boulette', 'roti de', 'jarret', 'joue', 'paleron', 'rumsteck', 'magret', 'aiguillette', 'cuisse', 'volaille', 'gigot'),
            'g' => array('huile', 'beurre', 'margarine', 'creme', 'lait de coco', 'boisson coco', 'avocat', 'olive', 'amande', 'noix', 'noisette', 'cajou', 'pistache', 'cacahuete', 'pignon'),
            'l' => array('courgette', 'carotte', 'haricots vert', 'haricot vert', 'brocoli', 'epinard', 'poireau', 'champignon', 'tomate', 'poivron', 'aubergine', 'chou', 'salade', 'endive', 'fenouil', 'navet', 'celeri', 'betterave', 'potiron', 'butternut', 'courge', 'concombre', 'radis', 'oignon', 'legume', 'asperge', 'artichaut', 'blette', 'potimarron', 'soupe', 'ratatouille', 'mache', 'roquette', 'panais'),
        );
        $n = ' ' . self::singulier(self::norm($nom)) . ' ';
        foreach (array('bouillon', 'fond de', 'fumet', 'sauce soja', 'sauce poisson', 'nuoc', 'epice', 'pate de curry', 'concentre', 'maizena', 'fecule', 'vinaigre') as $m) {
            if (strpos($n, ' ' . $m) !== false) {
                return 'a';
            }
        }
        // le premier mot décide d'abord (« nouilles aux œufs » = féculent, « escalope ou noix de veau » = viande)
        foreach (array('p', 'g', 'f', 'l') as $c) {
            foreach ($mots[$c] as $m) {
                if (strpos($n, ' ' . self::singulier($m) . ' ') === 0) {
                    return $c;
                }
            }
        }
        // puis n'importe où, en mots entiers (« noix » ne doit pas trouver « lieu noir »)
        foreach (array('p', 'g', 'f', 'l') as $c) {
            foreach ($mots[$c] as $m) {
                if (strpos($n, ' ' . self::singulier($m) . ' ') !== false) {
                    return $c;
                }
            }
        }
        return 'a';
    }

    /** Lignes d'ingrédients prêtes à cuisiner pour un repas : aliments « je n'aime pas » remplacés,
     *  portion ajustée au plan de la diététicienne pour ce moment, puis multipliée par les couverts */
    public static function lignesRepas($recette, $moment, $couverts, $igBas = null) {
        $ings = self::ajuster($recette['ing_adaptes'] ?? $recette['ingredients'], $moment);
        if ($igBas === null ? $moment == 'soir' : $igBas) {
            $ings = self::versionIgBas($ings);
        }
        $out = array();
        foreach ($ings as $i) {
            $l = $i + array('q' => null, 'u' => '');
            if ($l['q'] !== null) {
                $l['q'] = round($l['q'] * $couverts, 1);
                // cru ou cuit : c'est ainsi que la quantité est comptée (plan et calories)
                $e = repasNutri::etatAffiche($l['n']);
                if ($e !== null) {
                    $l['etat'] = $e;
                    if ($e == 'cru' && self::categorieIngredient($l['n']) == 'f' && in_array($l['u'], array('g', 'kg'), true)) {
                        $l['q_cuit'] = round($l['q'] * self::kFeculent($l['n']) * ($l['u'] == 'kg' ? 1000 : 1), -1); // poids une fois cuit, en g
                    }
                }
            }
            $out[] = $l;
        }
        return $out;
    }

    /* ---------- index glycémique (IG) : le soir, le moins possible d'IG élevé ---------- */

    /** IG d'un féculent ou d'un produit sucré : 'eleve', 'moyen', 'bas' ; null si non concerné */
    public static function indexGlycemique($nom) {
        $n = ' ' . self::singulier(self::norm((string) $nom)) . ' ';
        $a = function ($mots) use ($n) {
            foreach ($mots as $m) {
                if (strpos($n, ' ' . $m) !== false) {
                    return true;
                }
            }
            return false;
        };
        if ($a(array('complet', 'complete', 'sauvage', 'seigle', 'cereale', 'son ', 'integral', 'al dente'))) {
            return $a(array('riz complet', 'pain complet', 'pain de seigle', 'pain aux cereale')) ? 'moyen' : 'bas';
        }
        if ($a(array('lentille', 'pois chiche', 'haricot blanc', 'haricot rouge', 'flageolet', 'pois casse', 'petits pois', 'petit poi', 'boulgour',
            'quinoa', 'sarrasin', 'soba', 'orge', 'epeautre', 'edamame', 'patate douce bouilli'))) {
            return 'bas';
        }
        if ($a(array('pomme de terre', 'puree', 'frite', 'potatoe', 'grenaille', 'gnocchi', 'polenta', 'riz gluant', 'riz rond', 'riz jasmin', 'riz thai',
            'arborio', 'risotto', 'galette de riz', 'pain de mie', 'baguette', 'pain blanc', 'biscotte', 'cornflake', 'nouille de riz', 'vermicelle de riz',
            'galette de ble', 'tortilla', 'wrap', 'bun', 'pain burger', 'pain hamburger', 'pate a pizza', 'pate feuilletee', 'pate brisee', 'farine', 'sucre', 'miel', 'sirop'))) {
            return 'eleve';
        }
        if ($a(array('riz', 'semoule', 'couscous', 'pate', 'spaghetti', 'tagliatelle', 'penne', 'fusilli', 'coquillette', 'macaroni', 'farfalle', 'linguine',
            'lasagne', 'plaque', 'cannelloni', 'ravioli', 'raviole', 'conchiglion', 'orzo', 'nouille', 'udon', 'ramen', 'vermicelle', 'patate douce', 'mais',
            'pain', 'pita', 'crozet', 'ble', 'ebly', 'marron', 'chataigne'))) {
            return 'moyen';
        }
        return null;
    }

    /** Équivalent à IG bas d'un féculent courant (même quantité) ; null si pas d'équivalent sans dénaturer le plat */
    public static function equivalentIgBas($nom) {
        $n = ' ' . self::singulier(self::norm((string) $nom)) . ' ';
        if (self::indexGlycemique($nom) === 'bas' || preg_match('/ (complet|complete|sauvage|seigle|integral)/', $n)) {
            return null;
        }
        if (preg_match('/ (arborio|risotto|gluant|riz rond|sushi|lasagne|plaque|cannelloni|ravioli|raviole|conchiglion|gnocchi|polenta|pomme de terre|puree|frite|potatoe|grenaille|patate douce|pate a pizza|pate feuilletee|pate brisee|farine|galette de riz)/', $n)) {
            return null; // fait le plat : on ne le change pas
        }
        $table = array(
            '/ (nouille|vermicelle)s? de riz/' => 'nouilles de sarrasin (soba)',
            '/ riz /' => 'riz basmati complet', '/ riz (blanc|basmati|jasmin|thai|long)/' => 'riz basmati complet',
            '/ (semoule|couscous)/' => 'boulgour',
            '/ (pate|spaghetti|tagliatelle|penne|fusilli|coquillette|macaroni|farfalle|linguine|orzo)/' => null,
            '/ (pain de mie|baguette|pain blanc|pain|bun|pain burger|pain hamburger)/' => 'pain complet',
            '/ (tortilla|wrap|galette de ble)/' => 'tortillas complètes',
            '/ ble /' => 'boulgour', '/ ebly/' => 'boulgour',
        );
        foreach ($table as $re => $par) {
            if (preg_match($re, $n)) {
                if ($par === null) {
                    return trim((string) $nom) . ' (version complète)'; // pâtes complètes, cuites al dente
                }
                return $par;
            }
        }
        return null;
    }

    /** Le soir : féculents à IG élevé ou moyen remplacés par leur équivalent à IG bas quand le plat le permet */
    public static function versionIgBas($ings) {
        if (intval(config::byKey('ig_bas_soir', 'repas', 1)) != 1) {
            return $ings;
        }
        static $naime = null;
        if ($naime === null) {
            $naime = array();
            foreach (self::gouts() as $g) {
                if ($g['type'] == 'naime_pas') {
                    $naime[] = $g['nom'];
                }
            }
        }
        foreach ($ings as &$i) {
            if (($i['c'] ?? '') != 'f') {
                continue;
            }
            $par = self::equivalentIgBas($i['n'] ?? '');
            foreach ($naime as $x) {
                if ($par !== null && self::contient($par, $x)) {
                    $par = null; // jamais un aliment que tu n'aimes pas à la place
                }
            }
            if ($par !== null && $par !== '') {
                foreach (array('cuit', 'cru') as $etat) {
                    if (self::contient($i['n'], $etat) && !self::contient($par, $etat)) {
                        $par .= ' ' . $etat; // même équivalence cru / cuit
                    }
                }
                $i['ig_de'] = $i['n'];
                $i['n'] = $par;
            }
        }
        unset($i);
        return $ings;
    }

    /** Charge en IG élevé d'une portion du soir (après remplacements) : 0 = aucun, 1 = un peu, 2 = surtout des féculents à IG élevé */
    public static function chargeIgSoir($r) {
        $ings = self::versionIgBas(self::ajuster($r['ing_adaptes'] ?? $r['ingredients'], 'soir'));
        $tot = 0;
        $haut = 0;
        $moy = 0;
        foreach ($ings as $i) {
            if (($i['c'] ?? '') != 'f') {
                continue;
            }
            $g = max(1, self::grammes($i['q'] ?? null, (string) ($i['u'] ?? ''), $i['n'] ?? ''));
            $tot += $g;
            $ig = self::indexGlycemique($i['n'] ?? '');
            if ($ig === 'eleve') {
                $haut += $g;
            } elseif ($ig === 'moyen') {
                $moy += $g;
            }
        }
        if ($tot <= 0) {
            return 0;
        }
        if ($haut >= 0.5 * $tot) {
            return 2;
        }
        return ($haut > 0 || $moy >= 0.5 * $tot) ? 1 : 0;
    }

    public static function initConfig() {
        if (config::byKey('plan', 'repas', '') === '') {
            config::save('plan', json_encode(self::defaultPlan(), JSON_UNESCAPED_UNICODE), 'repas');
        }
        if (config::byKey('prefs', 'repas', '') === '') {
            config::save('prefs', json_encode(self::defaultPrefs(), JSON_UNESCAPED_UNICODE), 'repas');
        }
        $defauts = array(
            'garde_parite' => 'paire', 'garde_actif' => 1, 'enfant_coef' => 0.7,
            'base_actives' => 1, 'salade_seuil' => 20, 'salade_mois' => '5,6,7,8,9', 'salade_temp_cmd' => '', 'accomp_legume' => 'auto', 'ia_json' => 1, 'ia_sans_reflexion' => 1, 'nuit_actif' => 0, 'nuit_menu' => 1, 'menu_agent' => 1, 'agent_tours' => 20, 'nuit_heure' => 2, 'nuit_frequence' => 'veille', 'nuit_nb' => 3, 'nuit_reflexion' => 1, 'nuit_delai' => 3600, 'ollamaagent_ctx' => 16384, 'web_actif' => 0, 'web_nb' => 3, 'web_profondeur' => 4, 'ia_compact' => 1, 'ia_fidelite' => 'fidele', 'accomp_feculent' => 'riz', 'ig_bas_soir' => 1,
            'jour_generation' => 5, 'heure_generation' => 8,
            'generation_auto' => 1, 'pct_favoris' => 50, 'pct_assemblages' => 60, 'ecart_semaines' => 3,
            'travail_actif' => 1, 'travail_j1' => 1, 'travail_j2' => 1, 'travail_j3' => 1, 'travail_j4' => 1, 'travail_j5' => 1, 'travail_j6' => 0, 'travail_j7' => 0, 'soirs_plaisir' => 3, 'gamelle_max' => 2,
        );
        foreach ($defauts as $k => $v) {
            if (config::byKey($k, 'repas', '') === '') {
                config::save($k, $v, 'repas');
            }
        }
        // la v1 a pu enregistrer un plan sans les nouveaux champs : complété par getPlan()
        self::importRecettesBase(false);
    }

    public static function ensureEqLogic() {
        if (count(eqLogic::byType('repas')) == 0) {
            $eq = new repas();
            $eq->setName('Repas');
            $eq->setEqType_name('repas');
            $eq->setIsEnable(1);
            $eq->setIsVisible(1);
            $eq->save();
        }
    }

    public static function getEq() {
        $eqs = eqLogic::byType('repas');
        return count($eqs) > 0 ? $eqs[0] : null;
    }

    /* =====================================================================
     * Plan diététique (suivi du 05/11/2026) — entièrement modifiable
     * ===================================================================== */

    public static function defaultPlan() {
        return array(
            'date_suivi' => '2026-11-05',
            'collation_matin' => '1 banane + 8 à 10 amandes',
            'collation_am' => '60 g de pain complet ou aux céréales + 1 carré frais 0 % + 1 fruit',
            'midi' => array(
                'feculent' => '200 à 225 g cuits (80 à 90 g crus)',
                'legumes' => '150 g (à volonté)',
                'vpo' => '150 g',
                'huile' => '1 c. à soupe',
                'extra' => '1 fruit',
                'entree' => '',
            ),
            'soir' => array(
                'feculent' => '125 g cuits (50 g crus)',
                'legumes' => '200 g (à volonté)',
                'vpo' => '150 g',
                'huile' => '1 c. à soupe',
                'extra' => '1 laitage',
                'entree' => '',
            ),
            'regles' => array(
                'max_oeufs' => 3,
                'max_riches_midi' => 3,
            ),
            'courses_jour' => "1 banane\n10 g amandes\n60 g pain complet\n1 carré frais 0 %\n2 fruit de saison\n1 yaourt nature 0 %",
            'basiques' => "sel\npoivre\nhuile\nmoutarde\nvinaigre\nail\nsauce soja\nbouillon\nherbes\ncurry\ncumin\npaprika\népices\npersil\nbasilic\nciboulette\nlait",
            'aliments' => array(
                'feculents' => "Pâtes, riz, semoule, Ébly\nQuinoa, boulgour, polenta\nPomme de terre, patate douce\nPain non blanc, farine\nCéréales complètes\nVermicelles de riz, de konjac\nLégumineuses : lentilles, pois chiches, haricots blancs, rouges, flageolets, pois cassés\nFarineux : petits pois, marrons, macédoine\n+/- Maïs",
                'legumes' => "Légumes de saison frais\nLégumes surgelés bruts non préparés\nSoupe chaude\nSoupe froide type gaspacho\n+/- Légumes en boîte",
                'vpo' => "Volaille sans peau : blanc de poulet, dinde\nFilet de veau, filet de porc\nJambon blanc dégraissé (porc, dinde, poulet)\nPoisson blanc : colin, cabillaud, merlan\nCoquillages et crustacés : crevettes, moules, huîtres, seiche, noix de Saint-Jacques, bulots\nThon en boîte au naturel\nŒufs au plat, durs, brouillés, en omelette, cocotte\nSteak haché 5 %, cheval (midi)\n+/- Saucisses, bavette, aiguillettes de canard, côte et araignée de porc (midi)\n+/- Poissons gras : truite, hareng, sardines, saumon, maquereau (midi)",
                'laitiers' => "Fromage blanc, petits suisses nature\nYaourt nature ou aux fruits 0 %\nActimel nature ou aux fruits 0 %\nSkyr 0 %\nFlan maison\n+/- Activia coco, Danonino\n+/- Riz au lait, semoule au lait (midi)\n+/- Fromage 30 g (midi)",
                'fruits' => "Fruit de saison\nCompote sans sucre ajouté",
                'matieres_grasses' => "Beurre, beurre léger 41 %\nMargarine, margarine allégée 41 %\nHuile d'olive, colza, noix, tournesol\nCrème fraîche légère 12 à 15 %\nAvocat, olives\nAmandes, noix, noisettes, noix de cajou, pistaches non salées",
                'sucres' => "+/- Confiture maison ou allégée\n+/- Crème de marron (midi)\n+/- Chocolat noir ou au lait (midi)\nStévia\n+/- Édulcorant type aspartame",
            ),
            'conseils' => "Protéines riches le midi : 3 fois par semaine maximum\nŒufs : 3 repas par semaine maximum\nBetterave toujours avec des légumes verts, jamais seule\nPas de pain de mie : complet, semi-complet, aux céréales, de campagne\nLégumes surgelés (type Picard) plutôt qu'en boîte\nLe week-end : faire les collations, prendre la collation avant le repas plutôt que des chips",
            'assaisonnements' => "Viandes : grillées sans matière grasse ; volaille badigeonnée de moutarde ; émincé avec champignons sués et crème légère ; fajitas au coulis de tomate, ail, oignon, crème légère, basilic, curry ; steak 5 % grillé avec moutarde à l'ancienne ou en morceaux au coulis de tomate et herbes\nPoissons blancs : en papillote au four avec carottes, oignons, champignons, citron, ail, herbes de Provence, persil, filet d'huile d'olive en fin de cuisson ou crème légère\nCrevettes, Saint-Jacques : grillées à sec avec ail, persil, échalote, citron, herbes, filet d'huile d'olive en fin de cuisson\nŒufs : omelette avec un peu de lait ou de crème légère, cuisson avec un fond d'eau, légumes sués ou bouillis avant ; œuf cocotte à la crème légère, au bain-marie ou au micro-ondes\nCrudités : vinaigrette huile + vinaigre de cidre ou balsamique (+/- eau), ou sauce blanche yaourt / fromage blanc 0 %, citron, ciboulette\nLégumes verts cuits : vapeur ou eau, puis revenus à sec avec ail et oignon, mouillés à l'eau, sel ou sauce soja, herbes, huile d'olive hors cuisson\nLégumineuses : cuites dans un bouillon dégraissé avec bouquet garni, ail, basilic ; sauce coulis de tomate (+/- crème légère) ; pois chiches en purée avec fromage blanc 0 % et cumin\nFéculents : cuits dans un bouillon dégraissé ou avec épices (curry, paprika) ; assaisonnés d'un filet d'huile d'olive et herbes, de coulis de tomate et basilic, de sauce soja ou de crème légère",
        );
    }

    public static function defaultPrefs() {
        return array(
            'temps_semaine' => 30,
            'temps_we' => 45,
            'materiel' => array('four', 'plaques', 'micro_ondes'),
        );
    }

    private static $_planCache = null;

    public static function getPlan() {
        if (self::$_planCache !== null) {
            return self::$_planCache;
        }
        $p = config::byKey('plan', 'repas', '');
        if (!is_array($p)) {
            $p = json_decode((string) $p, true);
        }
        if (!is_array($p)) {
            $p = array();
        }
        return self::$_planCache = array_replace_recursive(self::defaultPlan(), $p);
    }

    public static function savePlan($plan) {
        self::$_planCache = null;
        if (!is_array($plan)) {
            throw new Exception(__('Plan invalide', __FILE__));
        }
        $plan['regles']['max_oeufs'] = max(0, intval($plan['regles']['max_oeufs'] ?? 3));
        $plan['regles']['max_riches_midi'] = max(0, intval($plan['regles']['max_riches_midi'] ?? 3));
        config::save('plan', json_encode($plan, JSON_UNESCAPED_UNICODE), 'repas');
    }

    public static function getPrefs() {
        $p = config::byKey('prefs', 'repas', '');
        if (!is_array($p)) {
            $p = json_decode((string) $p, true);
        }
        if (!is_array($p)) {
            $p = array();
        }
        return array_merge(self::defaultPrefs(), $p);
    }

    public static function savePrefs($prefs) {
        if (!is_array($prefs)) {
            throw new Exception(__('Préférences invalides', __FILE__));
        }
        $p = array(
            'temps_semaine' => max(5, intval($prefs['temps_semaine'] ?? 20)),
            'temps_we' => max(5, intval($prefs['temps_we'] ?? 45)),
            'materiel' => array_values(array_filter((array) ($prefs['materiel'] ?? array()), 'is_string')),
        );
        config::save('prefs', json_encode($p, JSON_UNESCAPED_UNICODE), 'repas');
    }

    /* =====================================================================
     * Outils texte
     * ===================================================================== */

    private static $_cacheNorm = array();
    private static $_cacheSing = array();
    private static $_cacheCat = array();

    public static function norm($s) {
        $s = (string) $s;
        if (isset(self::$_cacheNorm[$s])) {
            return self::$_cacheNorm[$s];
        }
        if (count(self::$_cacheNorm) > 20000) {
            self::$_cacheNorm = array();
        }
        return self::$_cacheNorm[$s] = self::normCalcul($s);
    }

    private static function normCalcul($s) {
        $s = mb_strtolower(trim((string) $s), 'UTF-8');
        $s = strtr($s, array('œ' => 'oe', 'æ' => 'ae'));
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if ($t !== false) {
            $s = $t;
        }
        $s = preg_replace('/[^a-z0-9 ]/', ' ', $s);
        $s = preg_replace('/\s+/', ' ', $s);
        return trim($s);
    }

    public static function singulier($s) {
        if (isset(self::$_cacheSing[$s])) {
            return self::$_cacheSing[$s];
        }
        if (count(self::$_cacheSing) > 20000) {
            self::$_cacheSing = array();
        }
        return self::$_cacheSing[$s] = self::singulierCalcul($s);
    }

    private static function singulierCalcul($s) {
        $mots = explode(' ', $s);
        foreach ($mots as &$m) {
            if (strlen($m) > 3) {
                $m = preg_replace('/(s|x)$/', '', $m);
            }
        }
        return implode(' ', $mots);
    }

    /** Vrai si $terme apparaît comme mot(s) entier(s) dans $texte (sans accents, pluriels ignorés) */
    public static function contient($texte, $terme) {
        $b = self::singulier(self::norm($terme));
        if ($b === '') {
            return false;
        }
        $a = ' ' . self::singulier(self::norm($texte)) . ' ';
        return strpos($a, ' ' . $b . ' ') !== false;
    }

    public static function normUnit($u) {
        $k = str_replace(' ', '', self::norm((string) $u));
        $map = array(
            'kg' => 'kg', 'g' => 'g', 'gr' => 'g', 'l' => 'l', 'cl' => 'cl', 'ml' => 'ml',
            'cs' => 'cs', 'cas' => 'cs', 'cc' => 'cc', 'cac' => 'cc',
            'u' => 'u', 'piece' => 'u', 'pieces' => 'u', 'pc' => 'u',
            'tranche' => 'tranche', 'tranches' => 'tranche',
            'sachet' => 'sachet', 'sachets' => 'sachet', 'boite' => 'boite', 'boites' => 'boite',
            'part' => 'part', 'parts' => 'part', 'portion' => 'part', 'portions' => 'part',
            'pincee' => 'pincee', 'pincees' => 'pincee', 'gousse' => 'gousse', 'gousses' => 'gousse', 'cm' => 'cm',
            'brin' => 'brin', 'brins' => 'brin', 'feuille' => 'feuille', 'feuilles' => 'feuille',
        );
        if ($k === '') {
            return '';
        }
        return isset($map[$k]) ? $map[$k] : $k;
    }

    /** « 120 g blanc de poulet » -> {q:120, u:'g', n:'blanc de poulet'} */
    public static function parseIngredient($line) {
        $line = trim((string) $line);
        if ($line === '') {
            return null;
        }
        $re = '/^(\d+(?:[.,]\d+)?)\s*(kg|gr|g|cl|ml|l|cs|cc|c\.?\s?à\s?s\.?|c\.?\s?à\s?c\.?|pièces?|tranches?|sachets?|boîtes?|pinc[ée]es?|gousses?|cm|brins?|feuilles?)?(?=\s|$)\s*(?:de\s+|d[\'’]\s*)?(.*)$/iu';
        if (preg_match($re, $line, $m) && trim($m[3]) !== '') {
            $n = trim($m[3]);
            return array(
                'q' => floatval(str_replace(',', '.', $m[1])),
                'u' => self::normUnit(isset($m[2]) ? $m[2] : '') ?: 'u',
                'n' => $n,
                'c' => self::categorieIngredient($n),
            );
        }
        return array('q' => null, 'u' => '', 'n' => $line, 'c' => self::categorieIngredient($line));
    }

    /** Ligne d'ingrédient telle qu'un site l'écrit (« ½ sachet(s) Coriandre », « 2 càs Lait de coco ») -> {q, u, n, c} */
    public static function analyserLigne($line) {
        $l = trim(preg_replace('/\s+/u', ' ', (string) $line));
        if ($l === '') {
            return null;
        }
        $l = strtr($l, array('½' => ' 1/2', '¼' => ' 1/4', '¾' => ' 3/4', '⅓' => ' 1/3', '⅔' => ' 2/3', '⅛' => ' 1/8', '(s)' => '', '’' => "'"));
        $l = trim(preg_replace('/\s+/u', ' ', $l));
        // poids indiqué entre parenthèses : « 2 filets de poulet (environ 300 g) »
        $gPar = null;
        if (preg_match('/\((?:[^)]*?)(\d+(?:[.,]\d+)?)\s*(g|kg)\b[^)]*\)/iu', $l, $pm)) {
            $gPar = floatval(str_replace(',', '.', $pm[1])) * (strtolower($pm[2]) == 'kg' ? 1000 : 1);
        }
        $l = trim(preg_replace('/\([^)]*\)/u', '', $l));
        $num = '(\d+\s+\d+\/\d+|\d+\/\d+|\d+(?:[.,]\d+)?)';
        $unites = array(
            'kg' => 'kilos?|kilogrammes?|kg', 'g' => 'grammes?|gr|g', 'cl' => 'cl', 'ml' => 'ml', 'l' => 'litres?|l',
            'cs' => 'cuill[eè]res?\s+[aà]\s+soupe|cuil\.?\s+[aà]\s+soupe|c\.?\s?[aà]\s?soupe|c\.?\s?[aà]\.?\s?s\.?|c[aà]s|cs|tbsp',
            'cc' => 'cuill[eè]res?\s+[aà]\s+caf[eé]|cuil\.?\s+[aà]\s+caf[eé]|c\.?\s?[aà]\s?caf[eé]|c\.?\s?[aà]\.?\s?c\.?|c[aà]c|cc|tsp',
            'u' => 'pi[eè]ces?|pc|unit[eé]s?', 'gousse' => 'gousses?', 'tranche' => 'tranches?', 'sachet' => 'sachets?', 'boite' => 'bo[iî]tes?|conserves?',
            'pot' => 'pots?', 'paquet' => 'paquets?', 'verre' => 'verres?', 'tasse' => 'tasses?', 'botte' => 'bottes?', 'bouquet' => 'bouquets?',
            'pincee' => 'pinc[eé]es?|pinc\.?', 'poignee' => 'poign[eé]es?', 'brin' => 'brins?', 'feuille' => 'feuilles?', 'filet_' => 'filets?(?=\s+d[\'e]\s*(?:huile|vinaigre|citron|cr[eè]me|sauce|lait|miel|jus))',
            'noix_' => 'noix(?=\s+de\s+beurre)', 'noisette_' => 'noisettes?(?=\s+de\s+beurre)', 'cm' => 'cm', 'zeste' => 'zestes?', 'quartier' => 'quartiers?',
        );
        $q = null;
        $u = '';
        // quantité écrite après le nom (Croq'Kilos, WW) : « lieu noir : 150 g », « Poule 150 g » → « 150 g lieu noir »
        if (!preg_match('/^\d/u', $l) && preg_match('/^(.*?[^\d\s:,-])\s*[:,-]?\s*(\d+(?:[.,]\d+)?)\s*(kg|g|gr|grammes?|ml|cl|l|litres?|cs|cc|c\.?\s?[aà]\.?\s?[sc]\.?)\.?$/iu', $l, $tm)) {
            $l = $tm[2] . ' ' . $tm[3] . ' ' . trim($tm[1]);
        } elseif (!preg_match('/^\d/u', $l) && preg_match('/^(.*?[^\d\s:,-])\s*[:,-]?\s*(\d+)$/u', $l, $tm)) {
            $l = $tm[2] . ' ' . trim($tm[1]); // « oeufs 2 » → « 2 oeufs »
        }
        $n = $l;
        if (preg_match('/^' . $num . '\s*(.*)$/u', $l, $m)) {
            $txt = $m[1];
            if (strpos($txt, '/') !== false) {
                $parts = preg_split('/\s+/', $txt);
                $q = 0;
                foreach ($parts as $pt) {
                    if (strpos($pt, '/') !== false) {
                        list($a, $b) = explode('/', $pt);
                        $q += floatval($b) > 0 ? floatval($a) / floatval($b) : 0;
                    } else {
                        $q += floatval($pt);
                    }
                }
            } else {
                $q = floatval(str_replace(',', '.', $txt));
            }
            $reste = trim($m[2]);
            foreach ($unites as $code => $re) {
                if (preg_match('/^(?:' . $re . ')(?=[\s.]|$)\.?\s*(.*)$/iu', $reste, $mu)) {
                    $u = $code;
                    $reste = trim($mu[1]);
                    break;
                }
            }
            $n = trim(preg_replace('/^(?:de\s+|d\'\s*|des\s+)/iu', '', $reste));
        } else {
            $n = trim(preg_replace('/^(?:selon\s+(?:le\s+)?go[uû]t|quelques?|un\s+peu\s+de|facultatif\s*:?)\s*/iu', '', $n));
        }
        $n = trim(preg_split('/\s*[,;]\s*|\s+-\s+/u', $n)[0]);
        if ($n === '') {
            return null;
        }
        // unités « de cuisine » converties en poids ou en mesures du plan
        switch ($u) {
            case 'filet_': $u = 'cs'; $q = 0.5 * $q; break;                 // un filet d'huile
            case 'noix_': $u = 'g'; $q = 10 * $q; break;
            case 'noisette_': $u = 'g'; $q = 5 * $q; break;
            case 'boite':
                $u = 'g';
                $q = 400 * $q;
                if (!self::contient($n, 'boite') && !self::contient($n, 'conserve')) {
                    $n .= ' en boîte'; // déjà cuit : légumineuses et légumes ne se comptent pas comme secs
                }
                break;
            case 'pot': $u = 'g'; $q = 125 * $q; break;
            case 'verre': $u = 'ml'; $q = 200 * $q; break;
            case 'tasse': $u = 'ml'; $q = 250 * $q; break;
            case 'feuille':
                if (self::contient($n, 'lasagne')) {
                    $u = 'g';
                    $q = 17 * $q; // une feuille de lasagne sèche ≈ 17 g
                    break;
                }
                $q = null; $u = ''; break;
            case 'pincee': case 'brin': case 'cm': case 'zeste': case 'bouquet': case 'botte': case 'poignee': case 'sachet': case 'quartier':
                $q = null; $u = ''; break;                                // aromates : pas de quantité à suivre
            case 'gousse': $u = 'u'; $n = self::contient($n, 'ail') ? 'ail' : $n; break;
        }
        if ($gPar !== null && ($u == 'u' || $u == '')) {
            $q = $gPar;
            $u = 'g';
        }
        if ($q !== null && $u == '') {
            $u = 'u';
        }
        $n = mb_strtolower(mb_substr($n, 0, 1)) . mb_substr($n, 1);
        return array('q' => $q !== null ? round($q, 2) : null, 'u' => $u, 'n' => $n, 'c' => self::categorieIngredient($n));
    }

    /** Durée en minutes (« PT1H30M », « 45 min », « 1 h 15 ») ; null si illisible */
    public static function minutes($v) {
        if (is_numeric($v)) {
            return intval($v);
        }
        $t = self::norm((string) $v);
        if ($t === '') {
            return null;
        }
        if (preg_match('/^pt(?:(\d+)h)?(?:(\d+)m)?/', $t, $m)) {
            return intval($m[1] ?? 0) * 60 + intval($m[2] ?? 0) ?: null;
        }
        $min = 0;
        if (preg_match('/(\d+)\s*(?:h|heure)/', $t, $m)) {
            $min += 60 * intval($m[1]);
            if (preg_match('/(?:h|heures?)\s*(\d+)/', $t, $m2)) {
                $min += intval($m2[1]);
            }
        } elseif (preg_match('/(\d+)/', $t, $m)) {
            $min = intval($m[1]);
        }
        return $min > 0 ? $min : null;
    }

    /** Catégorie de protéine d'une recette : celle qui pèse le plus, une protéine « riche » l'emporte si elle fait 40 % ou plus */
    public static function proteineDe($ings, $nom = '') {
        $familles = array(
            'charcuterie' => array('lardon', 'chorizo', 'bacon', 'saucisse', 'merguez', 'poitrine', 'pancetta', 'jambon cru', 'jambon de parme', 'jambon de bayonne', 'viande des grisons', 'coppa', 'saucisson', 'andouillette', 'boudin'),
            'jambon' => array('jambon'),
            'poisson_gras' => array('saumon', 'truite', 'sardine', 'maquereau', 'hareng', 'anchois', 'thon frais', 'thon rouge'),
            'poisson_blanc' => array('cabillaud', 'colin', 'lieu', 'merlu', 'merlan', 'eglefin', 'haddock', 'sole', 'dorade', 'daurade', 'bar', 'rouget', 'lotte', 'limande', 'tilapia', 'poisson', 'thon', 'surimi'),
            'fruits_de_mer' => array('crevette', 'gambas', 'moule', 'saint jacque', 'calamar', 'seiche', 'encornet', 'poulpe', 'fruits de mer', 'langoustine', 'bulot'),
            'volaille' => array('poulet', 'dinde', 'volaille', 'coquelet', 'pintade', 'poule', 'chapon'),
            'viande_rouge' => array('boeuf', 'steak', 'bavette', 'hache', 'agneau', 'canard', 'magret', 'cheval', 'gigot', 'paleron', 'rumsteck', 'joue', 'bourguignon', 'veau hache'),
            'viande_blanche' => array('veau', 'porc', 'filet mignon', 'lapin', 'escalope', 'cote de porc', 'echine', 'roti', 'paupiette', 'cordon bleu'),
            'oeufs' => array('oeuf'),
        );
        $poids = array();
        foreach ((array) $ings as $i) {
            $n = (string) ($i['n'] ?? '');
            if (($i['c'] ?? self::categorieIngredient($n)) != 'p') {
                continue;
            }
            $g = max(1, self::grammes($i['q'] ?? null, (string) ($i['u'] ?? ''), $n));
            foreach ($familles as $f => $mots) {
                foreach ($mots as $mot) {
                    if (self::contient($n, $mot)) {
                        $poids[$f] = ($poids[$f] ?? 0) + $g;
                        continue 3;
                    }
                }
            }
        }
        if (count($poids) == 0) {
            foreach (array('pois chiche', 'lentille', 'haricot', 'tofu') as $m) {
                if (self::contient($nom, $m)) {
                    return 'legumineuses';
                }
            }
            return 'autre';
        }
        arsort($poids);
        $total = array_sum($poids);
        foreach (self::$_riches as $rf) {
            if (($poids[$rf] ?? 0) >= 0.4 * $total) {
                return $rf;
            }
        }
        return array_key_first($poids);
    }

    /** Conversion vers l'unité de base (g, ml ou unité propre) */
    public static function toBase($q, $u) {
        switch ($u) {
            case 'kg': return array($q * 1000, 'g');
            case 'g': return array($q, 'g');
            case 'l': return array($q * 1000, 'ml');
            case 'cl': return array($q * 10, 'ml');
            case 'ml': return array($q, 'ml');
            case 'cs': return array($q * 15, 'ml');
            case 'cc': return array($q * 5, 'ml');
            // petites mesures d'aromates (avant : comptées comme des pièces de 100 g)
            case 'pincee': return array($q * 0.5, 'g');
            case 'gousse': return array($q * 5, 'g');
            case 'cm': return array($q * 5, 'g');
            case 'brin': return array($q * 1, 'g');
            case 'feuille': return array($q * 0.5, 'g');
            default: return array($q, $u !== '' ? $u : 'u');
        }
    }

    /** Poids moyen d'une pièce (g), pour passer de « 1 banane » à des kg pesés et inversement */
    public static function poidsPiece($nom) {
        $t = array('bouquet garni' => 0, 'laurier' => 0.5, 'citron confit' => 80, 'citron vert' => 70, 'clou de girofle' => 0.2, 'badiane' => 1,
            'haut de cuisse' => 120, 'cuisse de poulet' => 180, 'blanc de poulet' => 130, 'filet de poulet' => 130, 'escalope' => 130,
            'filet mignon' => 400, 'filet de' => 130, 'pave' => 130, 'dos de' => 130, 'steak hache' => 100, 'steak' => 130, 'saucisse' => 100,
            'merguez' => 60, 'cordon bleu' => 100, 'paupiette' => 120, 'gousse' => 5, 'ail' => 5, 'brocoli' => 350, 'chou fleur' => 700,
            'navet' => 150, 'fenouil' => 250, 'patate' => 300, 'pomme de terre' => 150, 'banane' => 150, 'pomme' => 150, 'poire' => 150, 'orange' => 180, 'mandarine' => 80, 'clementine' => 70, 'kiwi' => 80,
            'citron' => 100, 'oignon' => 100, 'echalote' => 30, 'courgette' => 250, 'poivron' => 150, 'tomate' => 120, 'carotte' => 100,
            'pomme de terre' => 150, 'patate douce' => 300, 'avocat' => 200, 'oeuf' => 60, 'poireau' => 200, 'aubergine' => 300, 'concombre' => 350,
            'fruit de saison' => 150, 'fruit' => 150, 'carre frai' => 25, 'petit suisse' => 60, 'yaourt' => 125);
        foreach ($t as $k => $g) {
            if (self::contient($nom, $k)) {
                return $g;
            }
        }
        return null;
    }

    /** Quantité exprimée dans l'unité de base $cible (g, ml, u…), avec équivalence pièce/poids si besoin ; null si impossible */
    public static function versBase($q, $u, $nom, $cible) {
        list($b, $bu) = self::toBase(floatval($q), $u !== '' ? $u : 'u');
        if ($bu === $cible) {
            return $b;
        }
        $pp = self::poidsPiece($nom);
        if ($pp && $bu === 'u' && $cible === 'g') {
            return $b * $pp;
        }
        if ($pp && $bu === 'g' && $cible === 'u') {
            return $b / $pp;
        }
        return null;
    }

    public static function checkDate($d) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d)) {
            throw new Exception(__('Date invalide', __FILE__) . ' : ' . $d);
        }
        return $d;
    }

    public static function checkMoment($m) {
        if (!in_array($m, array('midi', 'soir'), true)) {
            throw new Exception(__('Moment invalide', __FILE__) . ' : ' . $m);
        }
        return $m;
    }

    /* =====================================================================
     * Goûts
     * ===================================================================== */

    public static function gouts() {
        $r = DB::Prepare("SELECT * FROM repas_gout ORDER BY type, nom", array(), DB::FETCH_TYPE_ALL);
        return is_array($r) ? $r : array();
    }

    public static function addGout($nom, $type, $remplace = '') {
        $nom = trim((string) $nom);
        $remplace = trim((string) $remplace);
        if ($nom === '') {
            throw new Exception(__('Entre un aliment', __FILE__));
        }
        if (!in_array($type, array('naime_pas', 'adore'), true)) {
            $type = 'naime_pas';
        }
        foreach (self::gouts() as $g) {
            if ($g['type'] == $type && self::norm($g['nom']) == self::norm($nom)) {
                self::setRemplace($g['id'], $remplace);
                return;
            }
        }
        DB::Prepare("INSERT INTO repas_gout (nom, type, remplace) VALUES (:n, :t, :r)",
            array('n' => $nom, 't' => $type, 'r' => ($type == 'naime_pas' && $remplace !== '') ? $remplace : null), DB::FETCH_TYPE_ROW);
    }

    /** Remplacement choisi pour un aliment « je n'aime pas » (vide = automatique, « rien » = on le retire) */
    public static function setRemplace($id, $remplace) {
        $remplace = trim((string) $remplace);
        DB::Prepare("UPDATE repas_gout SET remplace = :r WHERE id = :id", array('r' => $remplace !== '' ? $remplace : null, 'id' => intval($id)), DB::FETCH_TYPE_ROW);
    }

    public static function delGout($id) {
        DB::Prepare("DELETE FROM repas_gout WHERE id = :id", array('id' => intval($id)), DB::FETCH_TYPE_ROW);
    }

    /* =====================================================================
     * Stock (frigo, congélateur, placard)
     * ===================================================================== */

    public static function stock() {
        $r = DB::Prepare("SELECT * FROM repas_stock ORDER BY (dlc IS NULL), dlc, nom", array(), DB::FETCH_TYPE_ALL);
        return is_array($r) ? $r : array();
    }

    public static function aFinir($jours = 2) {
        $r = DB::Prepare("SELECT * FROM repas_stock WHERE dlc IS NOT NULL AND dlc <= DATE_ADD(CURDATE(), INTERVAL :j DAY) ORDER BY dlc, nom", array('j' => intval($jours)), DB::FETCH_TYPE_ALL);
        return is_array($r) ? $r : array();
    }

    public static function saveStock($s) {
        $nom = trim((string) ($s['nom'] ?? ''));
        if ($nom === '') {
            throw new Exception(__('Entre le nom du produit', __FILE__));
        }
        $dlc = trim((string) ($s['dlc'] ?? ''));
        if ($dlc !== '') {
            self::checkDate($dlc);
        }
        $lieu = (string) ($s['lieu'] ?? 'frigo');
        if (!in_array($lieu, array('frigo', 'congelateur', 'placard'), true)) {
            $lieu = 'frigo';
        }
        $prix = trim((string) ($s['prix'] ?? ''));
        $v = array(
            'nom' => $nom,
            'q' => max(0, floatval(str_replace(',', '.', (string) ($s['quantite'] ?? 0)))),
            'u' => self::normUnit($s['unite'] ?? 'u') ?: 'u',
            'dlc' => $dlc !== '' ? $dlc : null,
            'lieu' => $lieu,
            'prix' => $prix !== '' ? floatval(str_replace(',', '.', $prix)) : null,
            'reste' => !empty($s['reste']) ? 1 : 0,
        );
        if (!empty($s['id'])) {
            $v['id'] = intval($s['id']);
            DB::Prepare("UPDATE repas_stock SET nom=:nom, quantite=:q, unite=:u, dlc=:dlc, lieu=:lieu, prix=:prix, reste=:reste, maj=NOW() WHERE id=:id", $v, DB::FETCH_TYPE_ROW);
        } else {
            DB::Prepare("INSERT INTO repas_stock (nom, quantite, unite, dlc, lieu, prix, reste, maj) VALUES (:nom, :q, :u, :dlc, :lieu, :prix, :reste, NOW())", $v, DB::FETCH_TYPE_ROW);
        }
    }

    public static function addQty($id, $delta) {
        $p = array('id' => intval($id), 'd' => floatval($delta));
        DB::Prepare("UPDATE repas_stock SET quantite = GREATEST(0, quantite + :d), maj = NOW() WHERE id = :id", $p, DB::FETCH_TYPE_ROW);
        DB::Prepare("DELETE FROM repas_stock WHERE id = :id AND quantite <= 0", array('id' => intval($id)), DB::FETCH_TYPE_ROW);
    }

    public static function delStock($id) {
        DB::Prepare("DELETE FROM repas_stock WHERE id = :id", array('id' => intval($id)), DB::FETCH_TYPE_ROW);
    }

    /* =====================================================================
     * Recettes
     * ===================================================================== */

    /** Légumineuses et farineux : des féculents pour la diététicienne (pas des légumes) */
    public static function estFarineux($nom) {
        foreach (array('petits pois', 'petit pois', 'edamame', 'lentille', 'pois chiche', 'haricot blanc', 'haricot rouge', 'haricots blancs', 'haricots rouges',
            'flageolet', 'pois casse', 'feve', 'mais', 'marron', 'chataigne', 'macedoine') as $k) {
            if (self::contient($nom, $k)) {
                return true;
            }
        }
        return false;
    }

    /** Poids en grammes d'une quantité (pièces converties avec un poids moyen) */
    public static function grammes($q, $u, $nom) {
        if ($q === null) {
            return 0;
        }
        list($b, $bu) = self::toBase(floatval($q), $u !== '' ? $u : 'u');
        if ($bu == 'g' || $bu == 'ml') {
            return $b;
        }
        $t = array('oeuf' => 55, 'pain burger' => 70, 'pain hamburger' => 70, 'galette' => 50, 'tortilla' => 50, 'wrap' => 50, 'tranche de jambon' => 40,
            'tranche' => 30, 'pain pita' => 70);
        foreach ($t as $k => $g) {
            if (self::contient($nom, $k)) {
                return $b * $g;
            }
        }
        $p = self::poidsPiece($nom);
        return $b * ($p !== null ? $p : 100);
    }

    public static function estFromage($n) {
        return self::contient($n, 'fromage') && !self::contient($n, 'fromage blanc') || self::contient($n, 'emmental') || self::contient($n, 'mozzarella')
            || self::contient($n, 'parmesan') || self::contient($n, 'comte') || self::contient($n, 'chevre') || self::contient($n, 'feta')
            || self::contient($n, 'raclette') || self::contient($n, 'reblochon') || self::contient($n, 'gruyere') || self::contient($n, 'cheddar')
            || self::contient($n, 'boursin') || self::contient($n, 'ricotta') || self::contient($n, 'gouda') || self::contient($n, 'grana padano');
    }

    /** Coefficient « équivalent cuit » d'un féculent : pain ×2, pâtes/riz/semoule/légumes secs pesés crus ×2,5, sinon ×1 */
    public static function kFeculent($n) {
        if (self::contient($n, 'pain') || self::contient($n, 'pate a pizza') || self::contient($n, 'galette') || self::contient($n, 'tortilla') || self::contient($n, 'wrap')) {
            return 2;
        }
        if (!self::contient($n, 'cuit') && !self::contient($n, 'boite') && !self::contient($n, 'conserve') && !self::contient($n, 'pomme de terre')
            && !self::contient($n, 'patate') && !self::contient($n, 'petit') && !self::contient($n, 'gnocchi') && !self::contient($n, 'marron')
            && !self::contient($n, 'mais') && !self::contient($n, 'grenaille') && !self::contient($n, 'puree')) {
            return 2.5;
        }
        return 1;
    }

    /** Part de lipides d'une matière grasse, pour la compter en cuillères à soupe d'huile (15 g) */
    public static function tauxGras($n) {
        $leger = self::contient($n, 'light') || self::contient($n, 'leger') || self::contient($n, 'legere') || self::contient($n, 'allege')
            || self::contient($n, '15') || self::contient($n, '12') || self::contient($n, '20') || self::contient($n, '41');
        if (self::contient($n, 'huile')) {
            return 1;
        }
        if (self::contient($n, 'coco')) {
            return $leger ? 0.08 : 0.18;
        }
        if (self::contient($n, 'creme')) {
            return $leger ? 0.15 : 0.3;
        }
        if (self::contient($n, 'beurre') || self::contient($n, 'margarine')) {
            return $leger ? 0.41 : 0.82;
        }
        if (self::contient($n, 'avocat')) {
            return 0.15;
        }
        if (self::contient($n, 'olive') && !self::contient($n, 'huile')) {
            return 0.12;
        }
        foreach (array('amande', 'noix', 'noisette', 'cajou', 'pistache', 'cacahuete', 'pignon') as $k) {
            if (self::contient($n, $k)) {
                return 0.55;
            }
        }
        return 1; // huiles
    }

    /** Quantités d'une portion du plan de la diététicienne (lues dans le plan, valeurs par défaut sinon) */
    public static function cibles($moment) {
        $plan = self::getPlan();
        $m = $moment == 'soir' ? 'soir' : 'midi';
        $lire = function ($txt, $def) {
            $txt = explode('(', (string) $txt)[0];
            if (!preg_match_all('/\d+(?:[.,]\d+)?/', $txt, $mm)) {
                return $def;
            }
            $v = array_map(function ($x) { return floatval(str_replace(',', '.', $x)); }, $mm[0]);
            return count($v) >= 2 ? ($v[0] + $v[1]) / 2 : $v[0];
        };
        $p = $plan[$m] ?? array();
        return array(
            'f' => $lire($p['feculent'] ?? '', $m == 'soir' ? 125 : 212.5),
            'l' => $lire($p['legumes'] ?? '', $m == 'soir' ? 200 : 150),
            'p' => $lire($p['vpo'] ?? '', 150),
            'g' => $lire($p['huile'] ?? '', 1),
        );
    }

    /** Bilan d'une portion : féculents (équivalent cuit), protéines, légumes, matière grasse (c. à soupe) et rôle de chaque ligne */
    public static function bilan($ings) {
        $b = array('fec' => 0, 'prot' => 0, 'leg' => 0, 'grasG' => 0, 'grasF' => 0, 'roles' => array(), 'arom' => 0, 'sucre' => 0, 'vert' => 0, 'genre' => array());
        foreach (array_values((array) $ings) as $k => $i) {
            $n = (string) ($i['n'] ?? '');
            $c = $i['c'] ?? self::categorieIngredient($n);
            $g = self::grammes($i['q'] ?? null, (string) ($i['u'] ?? ''), $n);
            if ($c == 'l' && self::estFarineux($n)) {
                $c = 'f'; // légumineuses et farineux : des féculents pour la diététicienne
            }
            $role = $c;
            if (self::estFromage($n)) {
                // matière grasse du fromage (g de lipides) ramenée en cuillères à soupe d'huile (15 g)
                $taux = (self::contient($n, 'light') || self::contient($n, 'allege') || self::contient($n, 'leger')) ? 0.12 : 0.25;
                if (preg_match('/(^|\D)0\s?%/u', $n)) {
                    $taux = 0.005; // fromage frais / fromage blanc 0 %
                }
                $b['grasF'] += $g * $taux / 15;
                $role = 'fromage';
                if ($c == 'p') {
                    $b['prot'] += $g;
                }
            } elseif ($c == 'f') {
                $b['fec'] += $g * self::kFeculent($n);
            } elseif ($c == 'p') {
                $b['prot'] += $g * (self::contient($n, 'moule') ? 0.25 : 1); // moules pesées avec la coquille
            } elseif ($c == 'l') {
                // oignon, échalote, ail : aromates, ils ne comptent que pour une petite part des légumes du plan
                $genre = self::estAromate($n) ? 'arom' : (self::estLegumeSucre($n) ? 'sucre' : 'vert');
                $b[$genre] += $g;
                $b['genre'][$k] = $genre;
            } elseif ($c == 'g') {
                $b['grasG'] += self::grammes($i['q'] ?? null, (string) ($i['u'] ?? ''), $n) * self::tauxGras($n) / 15;
            }
            $b['roles'][$k] = $role;
        }
        $b['gras'] = $b['grasG'] + $b['grasF'];
        $b['leg'] = $b['vert'] + $b['sucre'] + min($b['arom'], self::AROMATES_MAX);
        return $b;
    }

    /** Grammes d'oignon, d'échalote et d'ail comptés au plus dans les légumes d'une portion */
    const AROMATES_MAX = 40;

    public static function estAromate($n) {
        foreach (array('oignon', 'echalote', 'ail', 'cebette', 'ciboule') as $m) {
            if (preg_match('/(^|\W)' . $m . '(s|\W|$)/u', self::norm($n))) {
                return true;
            }
        }
        return false;
    }

    /** Légumes sucrés (IG plus élevé) : en petite quantité seulement, jamais légume principal */
    public static function estLegumeSucre($n) {
        foreach (array('carotte', 'betterave', 'potiron', 'butternut', 'courge', 'petits pois', 'petit pois', 'mais', 'patate douce', 'panais', 'potimarron') as $m) {
            if (self::contient($n, $m)) {
                return true;
            }
        }
        return false;
    }

    /** Arrondi lisible d'une quantité d'une portion */
    public static function arrondi($q, $u, $n) {
        $u = self::normUnit($u);
        if ($u == 'g' || $u == 'ml') {
            return $q >= 20 ? round($q / 5) * 5 : max(1, round($q));
        }
        if (($u == 'u' || $u == '') && self::contient($n, 'oeuf')) {
            return max(1, round($q));
        }
        return max(0.5, round($q * 2) / 2);
    }

    /**
     * Ajuste une portion aux quantités du plan pour ce moment : féculents, protéines et légumes ramenés aux cibles,
     * matière grasse plafonnée à 1 c. à soupe (fromage compris). Ajoute un accompagnement s'il manque légumes ou féculent.
     */
    public static function ajuster($ings, $moment, $libre = false) {
        $ings = array_values((array) $ings);
        $cb = self::cibles($moment);
        $b = self::bilan($ings);
        $norm = false;
        // recette restée pour plusieurs personnes (ex. 600 g de viande) : ramenée d'abord à une portion
        if ($b['prot'] >= 280) {
            $nb = round($b['prot'] / $cb['p']);
            foreach ($ings as &$i0) {
                if (isset($i0['q']) && $i0['q'] !== null) {
                    $i0['q'] = floatval($i0['q']) / $nb;
                }
            }
            unset($i0);
            $b = self::bilan($ings);
            $norm = true;
        }
        $borne = function ($x, $min, $max) { return max($min, min($max, $x)); };
        // $libre : adaptation enregistrée dans la recette (écarts importants corrigés) ; sinon ajustement léger au moment de servir
        $fF = $b['fec'] > 0 ? $borne($cb['f'] / $b['fec'], $libre ? 0.15 : 0.4, $libre ? 8 : 3.5) : 1;
        $fP = $b['prot'] > 0 ? $borne($cb['p'] / $b['prot'], $libre ? 0.25 : 0.5, $libre ? 5 : 2) : 1;
        // légumes « à volonté » : on ne réduit pas. S'il en manque : on augmente ceux de la recette (les légumes sucrés au plus ×1,5),
        // l'oignon, l'échalote et l'ail ne servent pas à compléter (et sont ramenés à une quantité raisonnable), puis on ajoute une poêlée de légumes verts
        $fV = 1;
        $fS = 1;
        $fA = ($libre && $b['arom'] > 60) ? 60 / $b['arom'] : 1;
        $manqueLeg = 0;
        $besoin = $cb['l'] - min($b['arom'], self::AROMATES_MAX);
        $vs = $b['vert'] + $b['sucre'];
        if ($vs > 0 && $b['leg'] < $cb['l']) {
            $max = $libre ? 12 : 3;
            $f = min($max, $besoin / $vs);
            $fV = $fS = $f;
            if ($b['sucre'] > 0 && $f > 1.5) {
                $fS = 1.5;
                $fV = $b['vert'] > 0 ? min($max, ($besoin - 1.5 * $b['sucre']) / $b['vert']) : 1;
            }
            $manqueLeg = $besoin - $b['vert'] * $fV - $b['sucre'] * $fS;
        } elseif ($vs == 0 && $b['arom'] > 0) {
            $manqueLeg = $besoin; // seulement des aromates : il faut de vrais légumes
        }
        $kG = 1;
        $kF = 1;
        if ($b['gras'] > $cb['g']) {
            if ($b['grasF'] <= $cb['g'] * 0.6) {
                $kG = $b['grasG'] > 0 ? max(0, ($cb['g'] - $b['grasF']) / $b['grasG']) : 1;
            } else {
                $kF = ($cb['g'] * 0.5) / $b['grasF'];
                $kG = $b['grasG'] > 0 ? min(1, ($cb['g'] * 0.5) / $b['grasG']) : 1;
            }
        }
        $fact = array('f' => $fF, 'p' => $fP, 'l' => 1, 'g' => $kG, 'fromage' => $kF, 'a' => 1);
        $parGenre = array('vert' => $fV, 'sucre' => $fS, 'arom' => $fA);
        $out = array();
        foreach ($ings as $k => $i) {
            $role = $b['roles'][$k] ?? 'a';
            if (isset($i['q']) && $i['q'] !== null) {
                $genre = $b['genre'][$k] ?? 'vert';
                $f = $role == 'l' ? ($parGenre[$genre] ?? 1) : ($fact[$role] ?? 1);
                if ($genre == 'arom' && $role == 'l' && self::grammes($i['q'], (string) ($i['u'] ?? ''), (string) $i['n']) <= 30) {
                    $f = 1; // petite quantité d'échalote ou d'ail : on n'y touche pas
                }
                if (abs($f - 1) > 0.04 || $norm) {
                    $q = floatval($i['q']) * $f;
                    if ($role == 'g' && $q < 0.25 && self::normUnit($i['u'] ?? '') != 'g' && self::normUnit($i['u'] ?? '') != 'ml') {
                        $q = 0.5;
                    }
                    $i['q'] = self::arrondi($q, (string) ($i['u'] ?? ''), (string) $i['n']);
                }
            }
            $out[] = $i;
        }
        if ($b['vert'] + $b['sucre'] < 1 && $b['arom'] < 1) {
            foreach (self::accompLegumes($cb['l'], $ings) as $x) {
                $out[] = $x;
            }
        } elseif ($libre && $manqueLeg >= 30) {
            foreach (self::accompLegumes($manqueLeg, $ings) as $x) {
                $out[] = $x;
            }
        }
        if ($b['fec'] < 1) {
            $out[] = array('q' => round($cb['f'] / 2.5 / 5) * 5, 'u' => 'g', 'n' => trim((string) config::byKey('accomp_feculent', 'repas', 'riz')) ?: 'riz', 'c' => 'f', 'ajout' => 1);
        }
        return $out;
    }

    /**
     * Recette hors plan → recette adaptée au plan, pour 1 portion : quantités de féculents, protéines, légumes et matière grasse
     * ramenées au plan (base midi ; le soir est ajusté au moment de servir), légume ou féculent ajouté s'il manque.
     * Renvoie array(ingrédients adaptés, liste lisible des changements). Une recette sans viande, poisson ni œuf ne peut pas être adaptée.
     */
    public static function adapterAuPlan($ings, $moment) {
        $m = $moment == 'soir' ? 'soir' : 'midi';
        $avant = array_values(self::normaliserIngs($ings));
        $apres = self::ajuster($avant, $m, true);
        $changes = array();
        foreach ($apres as $k => &$i) {
            if (!empty($i['ajout'])) {
                $changes[] = '+ ' . trim(self::texteQuantite($i) . ' ' . $i['n']);
                unset($i['ajout']);
            } elseif (isset($avant[$k]) && $avant[$k]['q'] !== null && abs(floatval($avant[$k]['q']) - floatval($i['q'])) > 0.001) {
                $changes[] = $i['n'] . ' : ' . self::texteQuantite($avant[$k]) . ' → ' . self::texteQuantite($i);
            }
        }
        unset($i);
        return array($apres, $changes);
    }

    public static function texteQuantite($i) {
        if (!isset($i['q']) || $i['q'] === null) {
            return '';
        }
        $q = rtrim(rtrim(number_format(floatval($i['q']), 1, ',', ''), '0'), ',');
        $u = (string) ($i['u'] ?? '');
        return $q . ($u !== '' && $u !== 'u' ? ' ' . $u : '');
    }

    /** Écarts restants aux moments où la recette est prévue (midi et soir pour « tous ») ; vide = servable partout où elle est prévue */
    public static function ecartsPrevus($r) {
        $e = self::ecartsParMoment($r);
        $m = $r['moment'] ?? 'tous';
        $out = array();
        foreach (array('midi', 'soir') as $x) {
            if (($m == 'tous' || $m == $x) && count($e[$x])) {
                $out[] = $x . ' : ' . implode(', ', $e[$x]);
            }
        }
        return $out;
    }

    /** Hors plan telle qu'écrite (quantités pour 1 portion, sans l'ajustement fait au moment de servir) ou pas servable là où elle est prévue */
    public static function horsPlan($r) {
        $base = ($r['moment'] ?? 'tous') == 'soir' ? 'soir' : 'midi';
        return count(self::ecartsPortion(self::normaliserIngs($r['ingredients'] ?? array()), $base)) > 0 || count(self::ecartsPrevus($r)) > 0;
    }

    /** Recette enregistrée hors plan : adaptée une fois pour toutes si l'adaptation la rend conforme. Renvoie les changements (vide si rien). */
    public static function adapterRecetteEnBase($id) {
        $row = DB::Prepare("SELECT * FROM repas_recette WHERE id = :id", array('id' => intval($id)), DB::FETCH_TYPE_ROW);
        if (!is_array($row) || count($row) == 0) {
            return array();
        }
        if (!in_array((string) ($row['type'] ?? 'plat'), array('', 'plat'), true)) {
            return array(); // élément d'assemblage ou assemblage : rien à adapter seul
        }
        $ings = json_decode((string) $row['ingredients'], true);
        $r = array('moment' => $row['moment'], 'ingredients' => is_array($ings) ? $ings : array());
        if (!self::horsPlan($r)) {
            return array();
        }
        list($adapt, $changes) = self::adapterAuPlan($r['ingredients'], $row['moment']);
        if (count($changes) == 0 || count(self::ecartsPrevus(array('moment' => $row['moment'], 'ingredients' => $adapt))) > 0) {
            return array();
        }
        $com = trim((string) $row['commentaire']);
        $com = trim($com . ($com !== '' ? "\n" : '') . 'Adaptée au plan de la diététicienne : ' . implode(' ; ', $changes));
        $etapes = (string) $row['etapes'];
        $ep = self::etapePoelee($adapt);
        if ($ep !== '') {
            $etapes = trim($etapes . "\n" . $ep);
        }
        foreach ($adapt as &$a0) {
            unset($a0['poelee']);
        }
        unset($a0);
        DB::Prepare("UPDATE repas_recette SET ingredients = :i, commentaire = :c, etapes = :e WHERE id = :id",
            array('i' => json_encode($adapt, JSON_UNESCAPED_UNICODE), 'c' => mb_substr($com, 0, 2000), 'e' => $etapes, 'id' => intval($id)), DB::FETCH_TYPE_ROW);
        return $changes;
    }

    /**
     * Poêlées maison de saison ajoutées quand un plat n'a pas de légumes : [légume principal, second légume, aromate, herbe ou épice, comment la faire].
     * Jamais un légume que la personne n'aime pas.
     */
    public static $_poelees = array(
        'ete' => array(
            array('courgette', 'poivron rouge', 'oignon', 'herbes de Provence', 'Coupe la courgette et le poivron en dés, émince l\'oignon. Poêle bien chaude : fais dorer l\'oignon 3 min, ajoute les légumes et fais-les colorer 8 à 10 min à feu vif en remuant. Ajoute l\'ail écrasé et les herbes de Provence 1 min avant la fin, sale, poivre.'),
            array('aubergine', 'tomate', 'oignon', 'basilic', 'Coupe l\'aubergine en dés et fais-la dorer 6 min à feu vif. Ajoute l\'oignon émincé 3 min, puis la tomate en morceaux et l\'ail écrasé : laisse compoter 8 min à feu moyen. Basilic ciselé au moment de servir, sel, poivre.'),
            array('haricots verts', 'tomate cerise', 'échalote', 'persil', 'Fais cuire les haricots verts 6 min à l\'eau bouillante salée, égoutte-les. Poêle chaude : fais revenir l\'échalote ciselée 2 min, ajoute les haricots et fais-les dorer 4 min, puis les tomates cerises coupées en deux et l\'ail 2 min. Persil haché, sel, poivre.'),
            array('courgette', 'champignons de Paris', 'oignon', 'thym', 'Fais d\'abord dorer les champignons émincés à feu vif sans remuer 3 min, ajoute l\'oignon émincé et la courgette en demi-rondelles 6 à 8 min. Ail et thym en fin de cuisson, sel, poivre.'),
        ),
        'hiver' => array(
            array('champignons de Paris', 'poireau', 'échalote', 'persil', 'Fais dorer les champignons émincés à feu vif 4 min. Ajoute l\'échalote ciselée et le poireau en fines rondelles, couvre et laisse fondre 8 min à feu moyen en remuant. Ail écrasé et persil à la fin, sel, poivre.'),
            array('chou-fleur', 'brocoli', 'oignon', 'curry', 'Détaille chou-fleur et brocoli en petits bouquets, cuis-les 4 min à l\'eau bouillante salée. Poêle chaude : oignon émincé 3 min, puis les bouquets 6 min pour qu\'ils colorent. Curry et ail 1 min avant la fin, un filet de citron, sel, poivre.'),
            array('haricots verts', 'champignons de Paris', 'échalote', 'persil', 'Fais cuire les haricots verts 6 min à l\'eau bouillante salée. Poêle bien chaude : fais dorer les champignons émincés 4 min, ajoute l\'échalote 2 min, puis les haricots 4 min pour qu\'ils colorent. Ail et persil à la fin, sel, poivre.'),
            array('chou vert', 'poireau', 'oignon', 'cumin', 'Émince finement le chou et le poireau. Fais dorer l\'oignon 3 min, ajoute le chou et le poireau avec 3 c. à soupe d\'eau, couvre 8 min, puis découvre et fais colorer 4 min à feu vif. Cumin et ail les 2 dernières minutes, sel, poivre.'),
        ),
    );

    /** Légumes ajoutés pour atteindre le plan : poêlée maison de saison (ou le légume réglé dans la configuration), sans les aliments détestés */
    public static function accompLegumes($grammes, $ings = array()) {
        $conf = trim((string) config::byKey('accomp_legume', 'repas', 'auto'));
        $naime = array();
        foreach (self::gouts() as $g) {
            if (($g['type'] ?? '') == 'naime_pas') {
                $naime[] = $g['nom'];
            }
        }
        $deteste = function ($n) use ($naime) {
            foreach ($naime as $x) {
                if (self::contient($n, $x) || self::contient($x, $n)) {
                    return true;
                }
            }
            return false;
        };
        if ($conf !== '' && $conf !== 'auto' && $conf !== 'haricots verts' && !$deteste($conf)) {
            return array(array('q' => round($grammes), 'u' => 'g', 'n' => $conf, 'c' => 'l', 'ajout' => 1));
        }
        $mois = intval(date('n'));
        $ete = $mois >= 5 && $mois <= 9;
        $filtre = function ($liste) use ($deteste) {
            return array_values(array_filter($liste, function ($p) use ($deteste) {
                return !$deteste($p[0]) && !$deteste($p[1]);
            }));
        };
        $ok = $filtre(self::$_poelees[$ete ? 'ete' : 'hiver']); // légumes de saison d'abord
        if (count($ok) < 2) {
            $ok = array_merge($ok, $filtre(self::$_poelees[$ete ? 'hiver' : 'ete']));
        }
        if (count($ok) == 0) {
            return array(array('q' => round($grammes), 'u' => 'g', 'n' => 'courgette', 'c' => 'l', 'ajout' => 1));
        }
        // une poêlée différente selon le plat (mais toujours la même pour un même plat)
        $cle = '';
        foreach ((array) $ings as $i) {
            $cle .= ($i['n'] ?? '') . '|';
        }
        $p = $ok[abs(crc32($cle)) % count($ok)];
        $arom = $deteste($p[2]) ? null : $p[2];
        $g1 = round($grammes * ($arom ? 0.5 : 0.55) / 5) * 5;
        $g2 = round($grammes * ($arom ? 0.35 : 0.45) / 5) * 5;
        $out = array(
            array('q' => $g1, 'u' => 'g', 'n' => $p[0], 'c' => 'l', 'ajout' => 1, 'poelee' => $p[4]),
            array('q' => $g2, 'u' => 'g', 'n' => $p[1], 'c' => 'l', 'ajout' => 1),
        );
        if ($arom) {
            $out[] = array('q' => max(20, round($grammes - $g1 - $g2)), 'u' => 'g', 'n' => $arom, 'c' => 'l', 'ajout' => 1);
        }
        if (!$deteste('ail')) {
            $out[] = array('q' => 1, 'u' => 'gousse', 'n' => 'ail', 'c' => 'a', 'ajout' => 1);
        }
        $out[] = array('q' => null, 'u' => '', 'n' => $p[3], 'c' => 'a', 'ajout' => 1);
        return $out;
    }

    /** Étape à ajouter à la recette quand une poêlée maison a été ajoutée */
    public static function etapePoelee($ings) {
        foreach ((array) $ings as $i) {
            if (!empty($i['poelee'])) {
                return 'Poêlée maison (légumes du plan) : ' . $i['poelee'];
            }
        }
        return '';
    }

    /** Écarts d'une portion (déjà ajustée) par rapport au plan pour ce moment ; vide = conforme */
    public static function ecartsPortion($ings, $moment) {
        $soir = $moment == 'soir';
        $b = self::bilan($ings);
        $ecarts = array();
        list($fMin, $fMax) = $soir ? array(95, 160) : array(170, 260);
        if ($b['fec'] < $fMin || $b['fec'] > $fMax) {
            $ecarts[] = 'féculents ' . round($b['fec']) . ' g cuits (plan : ' . ($soir ? '125' : '200 à 225') . ' g)';
        }
        if ($b['prot'] < 120 || $b['prot'] > 190) {
            $ecarts[] = $b['prot'] < 1 ? 'pas de viande, poisson ni œuf' : 'protéines ' . round($b['prot']) . ' g (plan : 150 g)';
        }
        if ($b['leg'] < ($soir ? 170 : 130)) {
            $ecarts[] = 'légumes ' . round($b['leg']) . ' g (plan : ' . ($soir ? '200' : '150') . ' g)';
        }
        if ($b['gras'] > 1.25) {
            $ecarts[] = 'matière grasse ' . number_format($b['gras'], 1, ',', '') . ' c. à soupe (plan : 1)';
        }
        return $ecarts;
    }

    /** Écarts restants après ajustement automatique, pour chaque moment où la recette peut être servie */
    public static function ecartsParMoment($r) {
        $ings = $r['ing_adaptes'] ?? $r['ingredients'] ?? array();
        $out = array('midi' => array('pas prévue le midi'), 'soir' => array('pas prévue le soir'));
        foreach (array('midi', 'soir') as $m) {
            if (($r['moment'] ?? 'tous') == 'tous' || ($r['moment'] ?? '') == $m) {
                $out[$m] = self::ecartsPortion(self::ajuster($ings, $m), $m);
            }
        }
        return $out;
    }

    /** Remplaçants automatiques par famille, du plus passe-partout au moins */
    public static $_substituts = array(
        'l' => array('haricots verts', 'courgette', 'carotte', 'brocoli', 'épinards', 'poireau', 'chou-fleur', 'tomate', 'poivron', 'champignons de Paris'),
        'f' => array('riz', 'pâtes', 'pommes de terre', 'semoule', 'quinoa', 'boulgour'),
        'p' => array('blanc de poulet', 'escalope de dinde', 'filet de cabillaud', 'filet mignon de porc', 'crevettes'),
        'g' => array("huile d'olive", 'crème fraîche légère'),
        'fromage' => array('emmental râpé', 'parmesan', 'mozzarella light'),
    );

    /** Motif de recherche insensible aux accents, au pluriel et à la casse */
    private static function motif($terme) {
        $t = self::norm($terme);
        $t = preg_replace('/s$/', '', $t);
        $carte = array('a' => '[aàâä]', 'e' => '[eéèêë]', 'i' => '[iîï]', 'o' => '[oôö]', 'u' => '[uùûü]', 'c' => '[cç]', 'y' => '[yÿ]');
        $re = '';
        foreach (preg_split('//u', $t, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
            $re .= isset($carte[$ch]) ? $carte[$ch] : ($ch == ' ' ? '[\s\-]+' : preg_quote($ch, '/'));
        }
        return '/(?<![\p{L}])' . $re . '(?:s|x)?(?![\p{L}])/iu';
    }

    public static function remplacerTexte($texte, $terme, $par) {
        $voyelle = function ($m) { return preg_match('/^[aeiouyhàâéèêëîïôöùûü]/iu', $m) === 1; };
        $motif = substr(self::motif($terme), 0, -3);
        $motif = '/(?:\b([lLdD])[\'’])?' . substr($motif, 1) . '/iu';
        $r = @preg_replace_callback($motif, function ($m) use ($par, $voyelle) {
            $pluriel = preg_match('/[sx]$/iu', $m[0]) === 1;
            $p = $par;
            if ($p !== '' && $pluriel && !preg_match('/[sx]$/iu', $p)) {
                $p .= 's';
            }
            $art = $m[1] ?? '';
            if ($art !== '' && $p !== '' && !$voyelle($p)) {
                // « l'oignon » -> « les carottes » / « le riz », « d'oignon » -> « de riz »
                if (strtolower($art) == 'l') {
                    // genre inconnu : « l'aubergine » -> « les courgettes », toujours correct
                    return 'les ' . (preg_match('/[sx]$/iu', $p) ? $p : $p . 's');
                }
                $art = 'de ';
                return $art . $p;
            }
            if ($p === '') {
                return '';
            }
            return ($art !== '' ? $art . "'" : '') . $p;
        }, (string) $texte);
        return $r === null ? (string) $texte : $r;
    }

    /** Légumes reconnus dans le nom d'un mélange tout prêt (« poêlée de haricots verts » → haricots verts) */
    private static $_legumesNommes = array('haricots verts', 'champignons', 'brocoli', 'chou-fleur', 'épinards', 'courgette', 'carottes',
        'poivron', 'petits pois', 'aubergine', 'potiron', 'butternut', 'patate douce', 'poireau', 'céleri', 'navet', 'panais', 'pommes de terre');

    /**
     * Tout fait maison : les produits tout prêts (poêlées et mélanges de légumes, purées, pâtes à tarte ou à pizza,
     * frites surgelées) sont remplacés par leurs ingrédients bruts, quantités converties.
     * Renvoie array(ingrédients, remplacements, étapes ajoutées).
     */
    public static function faitMaison($ings) {
        $out = array();
        $subs = array();
        $notes = array();
        foreach ($ings as $i) {
            $n = (string) ($i['n'] ?? '');
            $nn = self::singulier(self::norm($n));
            $q = $i['q'] ?? null;
            $u = (string) ($i['u'] ?? '');
            $g = $q !== null ? self::grammes($q, $u, $n) : null;
            $rempl = null; // liste de [quantité en g ou null, unité, nom]
            $note = '';
            // v12.5 : une sauce du carnet (ou une sauce toute prête qu'elle remplace) : ses ingrédients bruts, à la quantité de la ligne
            $sc = self::$_dansSauce ? null : self::sauceDe($n);
            if ($sc !== null) {
                $k = $g !== null ? $g / max(1, $sc['poids']) : 1;
                foreach ($sc['ingredients'] as $x) {
                    $qq = ($x['q'] ?? null) !== null ? self::arrondi(floatval($x['q']) * $k, (string) $x['u'], $x['n']) : null;
                    $out[] = array('q' => $qq, 'u' => $qq !== null ? (string) $x['u'] : '', 'n' => $x['n'], 'c' => $x['c'] ?? self::categorieIngredient($x['n']), 'maison' => $sc['nom']);
                }
                $subs[] = self::norm($n) !== self::norm($sc['nom']) ? $n . ' → ta « ' . $sc['nom'] . ' »' : '🥫 ' . $sc['nom'] . ' (ta recette)';
                $notes[] = $sc['nom'] . ' (recette du carnet) : ' . preg_replace('/\s*\n+\s*/u', ' ', trim($sc['etapes']));
                continue;
            }
            // poêlée, mélange, julienne, jardinière, wok de légumes, légumes surgelés / pour couscous / cuisinés
            if (preg_match('/\b(poelee|poele|melange|julienne|jardiniere|wok|tajine|legume (surgele|cuisine|pour|du soleil|grille|vapeur|a l|a soupe|soupe)|ratatouille (en boite|cuisinee|surgelee|toute prete)|ratatouille$)/', $nn)
                && preg_match('/legume|ratatouille|jardiniere|julienne|poelee|haricot|champignon|brocoli|courgette|carotte/', $nn)
                && !preg_match('/\b(epice|herbe|graine|salade)\b/', $nn)) {
                $nommes = array();
                foreach (self::$_legumesNommes as $l) {
                    if (self::contient($n, $l)) {
                        $nommes[] = $l;
                    }
                }
                $tot = $g !== null ? $g : 300;
                if (preg_match('/couscou|tajine/', $nn)) {
                    $mix = array('carottes' => 0.35, 'courgette' => 0.35, 'navet' => 0.15, 'oignon' => 0.15);
                } elseif (preg_match('/soupe|potage|pot au feu|bouillon/', $nn)) {
                    $mix = array('carottes' => 0.3, 'poireau' => 0.25, 'pommes de terre' => 0.25, 'navet' => 0.1, 'céleri' => 0.1);
                } elseif (preg_match('/ratatouille|soleil|grille|provencal/', $nn)) {
                    $mix = array('courgette' => 0.3, 'aubergine' => 0.25, 'poivron' => 0.25, 'tomates' => 0.1, 'oignon' => 0.1);
                } elseif (preg_match('/wok|asiat|thai|chinois/', $nn)) {
                    $mix = array('poivron' => 0.3, 'carottes' => 0.3, 'oignon' => 0.15, 'champignons' => 0.25);
                } elseif (count($nommes)) {
                    $mix = array_fill_keys($nommes, 1 / count($nommes));
                } else {
                    $mix = array('courgette' => 0.35, 'poivron' => 0.25, 'carottes' => 0.2, 'oignon' => 0.2);
                }
                $rempl = array();
                foreach ($mix as $l => $part) {
                    $rempl[] = array($tot * $part, 'g', $l);
                }
                $note = 'Légumes maison : laver et couper ' . implode(', ', array_keys($mix)) . ' en morceaux, puis les faire sauter 10 à 15 min à la poêle avec la matière grasse de la recette.';
            } elseif (preg_match('/^puree\b/', $nn) && !preg_match('/tomate|piment|ail|amande|cacahuete|noisette|sesame|fruit|pomme\b(?! de terre)|abricot|framboise|fraise|mangue/', $nn)) {
                // purée de légume (pas de tomate : la purée de tomate est un ingrédient de base)
                $leg = null;
                if (preg_match('/mousline|flocon|pomme de terre|^puree$|nature/', $nn)) {
                    $leg = 'pommes de terre';
                    $k = preg_match('/mousline|flocon/', $nn) ? 5.5 : 1.1; // flocons : 100 g ≈ 550 g de pommes de terre
                } else {
                    foreach (self::$_legumesNommes as $l) {
                        if (self::contient($n, $l)) {
                            $leg = $l;
                            break;
                        }
                    }
                    if ($leg === null && preg_match('/^puree d[e\s]\s*(.+)$/u', mb_strtolower($n, 'UTF-8'), $m)) {
                        $leg = trim(preg_replace("/^(de |d'|des |du )/u", '', $m[1]));
                    }
                    $k = 1.1;
                }
                if ($leg !== null && $leg !== '') {
                    $rempl = array(array($g !== null ? $g * $k : null, 'g', $leg));
                    $note = 'Purée maison : cuire ' . $leg . ' à l\'eau 20 à 25 min, égoutter et écraser avec un peu de lait.';
                }
            } elseif (preg_match('/\bpate (feuillete|brisee|sablee|a tarte|a pizza|pizza)\b/', $nn) && !preg_match('/\b(farine|maison)\b/', $nn)) {
                $nb = ($q !== null && in_array(self::normUnit($u), array('', 'u'), true)) ? floatval($q) : ($g !== null ? $g / 230 : 1);
                if (preg_match('/pizza/', $nn)) {
                    $rempl = array(array(160 * $nb, 'g', 'farine'), array(100 * $nb, 'ml', 'eau'), array(1 * $nb, 'cs', "huile d'olive"), array(4 * $nb, 'g', 'levure boulangère'));
                    $note = 'Pâte à pizza maison : mélanger farine, levure, eau tiède, huile et une pincée de sel, pétrir 5 min, laisser lever 1 h.';
                } else {
                    $rempl = array(array(150 * $nb, 'g', 'farine'), array(75 * $nb, 'g', 'beurre'), array(40 * $nb, 'ml', 'eau'));
                    $note = 'Pâte maison : sabler la farine avec le beurre froid en dés, ajouter l\'eau froide et une pincée de sel, former une boule, 30 min au frais, étaler.';
                }
            } elseif (preg_match('/\bfrite\b/', $nn) && preg_match('/surgele|four|congel|pret/', $nn)) {
                $rempl = array(array($g !== null ? $g * 1.2 : null, 'g', 'pommes de terre'));
                $note = 'Frites maison au four : couper les pommes de terre en bâtonnets, 1 c. à soupe d\'huile, 35 min à 220 °C en retournant à mi-cuisson.';
            }
            if ($rempl === null) {
                $out[] = $i;
                continue;
            }
            $noms = array();
            foreach ($rempl as $x) {
                list($qq, $uu, $nm) = $x;
                if ($qq !== null) {
                    $qq = self::arrondi($qq, $uu, $nm);
                }
                $c = self::categorieIngredient($nm);
                $out[] = array('q' => $qq, 'u' => $qq !== null ? $uu : '', 'n' => $nm, 'c' => $c, 'maison' => $n);
                $noms[] = $nm;
            }
            $subs[] = $n . ' → fait maison (' . implode(', ', $noms) . ')';
            if ($note !== '') {
                $notes[] = $note;
            }
        }
        return array($out, $subs, array_values(array_unique($notes)));
    }

    /**
     * Aliments « je n'aime pas » d'une recette : remplacés par le remplaçant choisi, sinon par un équivalent de la même famille
     * (légume par légume, féculent par féculent…), quantité convertie. S'il est au cœur du plat (dans son nom) sans
     * remplaçant choisi, la recette reste signalée et n'est pas proposée.
     * Renvoie array(ingrédients, remplacements, alertes, nom, étapes).
     */
    /* ---------------- v12.5 : sauces du carnet ---------------- */

    private static $_sauces = null;
    private static $_dansSauce = false;

    // sauces toutes prêtes → sauce maison du carnet qui la remplace (si elle y est)
    private static $_saucesPretes = array(
        'sauce tomate' => 'Sauce tomate basilic maison', 'sauce tomate cuisinee' => 'Sauce tomate basilic maison', 'sauce tomate basilic' => 'Sauce tomate basilic maison',
        'sauce napolitaine' => 'Sauce tomate basilic maison', 'sauce arrabbiata' => 'Sauce tomate basilic maison', 'sauce provencale' => 'Sauce provençale',
        'pesto' => 'Pesto basilic léger', 'pesto vert' => 'Pesto basilic léger', 'pesto au basilic' => 'Pesto basilic léger', 'pesto basilic' => 'Pesto basilic léger',
        'bechamel' => 'Béchamel légère', 'sauce bechamel' => 'Béchamel légère', 'sauce blanche' => 'Fromage blanc aux herbes',
        'sauce barbecue' => 'Sauce barbecue maison', 'sauce bbq' => 'Sauce barbecue maison', 'sauce teriyaki' => 'Sauce teriyaki maison',
        'sauce aigre douce' => 'Sauce aigre-douce maison', 'sauce curry' => 'Sauce curry coco légère', 'sauce au curry' => 'Sauce curry coco légère',
        'tzatziki' => 'Sauce yaourt-menthe', 'sauce yaourt' => 'Sauce yaourt-menthe', 'sauce au yaourt' => 'Sauce yaourt-menthe',
        'sauce au poivre' => 'Sauce crème légère au poivre', 'sauce poivre' => 'Sauce crème légère au poivre', 'sauce moutarde' => "Sauce moutarde à l'ancienne",
        'sauce a la moutarde' => "Sauce moutarde à l'ancienne", 'sauce cheddar' => 'Sauce cheddar légère', 'sauce fromagere' => 'Sauce cheddar légère',
        'chimichurri' => 'Chimichurri', 'chermoula' => 'Chermoula', 'sauce tandoori' => 'Sauce yaourt tandoori',
    );

    /** Sauces du carnet : nom, ingrédients pour 1 portion, poids de la portion, étapes */
    public static function sauces() {
        if (self::$_sauces === null) {
            self::$_sauces = array();
            foreach ((array) DB::Prepare("SELECT id, nom, ingredients, etapes, famille, moment FROM repas_recette WHERE type = 'sauce' AND statut = 'valide' AND avis >= 0", array(), DB::FETCH_TYPE_ALL) as $r) {
                $ings = json_decode((string) $r['ingredients'], true);
                $r['ingredients'] = is_array($ings) ? $ings : array();
                $r['poids'] = repasAssemblage::poidsSauce($r);
                self::$_sauces[self::norm($r['nom'])] = $r;
            }
        }
        return self::$_sauces;
    }

    public static function oublierSauces() {
        self::$_sauces = null;
    }

    /** La sauce du carnet qu'une ligne d'ingrédient désigne, ou null */
    public static function sauceDe($nom) {
        $s = self::sauces();
        if (!count($s)) {
            return null;
        }
        $n = self::norm(preg_replace('/\s*\(.*\)\s*/', ' ', (string) $nom));
        if (isset($s[$n])) {
            return $s[$n];
        }
        $n2 = trim(preg_replace('/\b(maison|toute prete|en bocal|du commerce|industrielle|nature|legere?|allegee?)\b/', ' ', $n));
        $n2 = trim(preg_replace('/\s+/', ' ', $n2));
        foreach (array($n2, self::singulier($n2)) as $k) {
            if (isset(self::$_saucesPretes[$k])) {
                $cible = self::norm(self::$_saucesPretes[$k]);
                return $s[$cible] ?? null;
            }
        }
        $appris = config::byKey('sauces_alias', 'repas', array());
        $appris = is_array($appris) ? $appris : (json_decode((string) $appris, true) ?: array());
        if (isset($appris[$n]) && isset($s[self::norm($appris[$n])])) {
            return $s[self::norm($appris[$n])];
        }
        return null;
    }

    public static function substituer($r, $gouts) {
        $ings = array_values((array) ($r['ingredients'] ?? array()));
        // une sauce n'est pas détaillée dans elle-même
        if (($r['type'] ?? '') == 'sauce') {
            self::$_dansSauce = true;
            try {
                return self::substituerFin($r, $gouts, $ings);
            } finally {
                self::$_dansSauce = false;
            }
        }
        return self::substituerFin($r, $gouts, $ings);
    }

    private static function substituerFin($r, $gouts, $ings) {
        $nom = (string) ($r['nom'] ?? '');
        $etapes = (string) ($r['etapes'] ?? '');
        // tout fait maison : pas de poêlée ni de purée toute prête
        list($ings, $subs, $notesMaison) = self::faitMaison($ings);
        if (count($notesMaison)) {
            $etapes = implode("\n", $notesMaison) . ($etapes !== '' ? "\n" . $etapes : '');
        }
        $naime = array();
        foreach ((array) $gouts as $g) {
            if (is_string($g)) {
                $g = array('nom' => $g, 'type' => 'naime_pas', 'remplace' => '');
            }
            if (($g['type'] ?? 'naime_pas') == 'naime_pas' && trim((string) $g['nom']) !== '') {
                $naime[] = $g;
            }
        }
        $alertes = array();
        $sans = array();
        $deteste = function ($txt) use ($naime) {
            foreach ($naime as $g) {
                if (self::contient($txt, $g['nom'])) {
                    return true;
                }
            }
            return false;
        };
        foreach ($naime as $g) {
            $terme = trim((string) $g['nom']);
            $choix = trim((string) ($g['remplace'] ?? ''));
            $retirer = in_array(self::norm($choix), array('rien', '-', 'aucun', 'sans', 'retirer'), true);
            if (self::contient($nom, $terme)) {
                if ($choix === '' || $retirer) {
                    $alertes[] = 'Contient : ' . $terme;
                    continue;
                }
                $nom = self::remplacerTexte($nom, $terme, $choix);
            }
            $parTexte = $retirer ? '' : $choix;
            foreach ($ings as $k => $i) {
                $n = (string) ($i['n'] ?? '');
                if (!empty($i['orig']) || !self::contient($n, $terme)) {
                    continue;
                }
                $c = $i['c'] ?? self::categorieIngredient($n);
                $famille = self::estFromage($n) ? 'fromage' : (($c == 'l' && self::estFarineux($n)) ? 'f' : $c);
                $par = '';
                // aromate en petite quantité (oignon, ail, échalote…) : on le retire plutôt que de mettre des haricots verts à la place
                $aromate = false;
                foreach (array('oignon', 'echalote', 'ail', 'ciboule', 'cebette', 'oignon nouveau') as $a) {
                    if (self::contient($n, $a)) {
                        $aromate = self::grammes($i['q'] ?? null, (string) ($i['u'] ?? ''), $n) <= 120;
                    }
                }
                if ($choix !== '' && !$retirer) {
                    $par = $choix;
                } elseif ($aromate) {
                    $par = '';
                } elseif (!$retirer && isset(self::$_substituts[$famille])) {
                    $dans = implode(' | ', array_column($ings, 'n'));
                    foreach (self::$_substituts[$famille] as $cand) {
                        if (!$deteste($cand) && !self::contient($dans, $cand)) {
                            $par = $cand;
                            break;
                        }
                    }
                }
                if ($par === '') {
                    unset($ings[$k]);
                    $subs[] = $n . ' retiré';
                    if ($aromate && !$retirer) {
                        $sans[] = $terme;
                    }
                    continue;
                }
                $q = $i['q'] ?? null;
                $u = (string) ($i['u'] ?? '');
                if ($q !== null && !in_array(self::normUnit($u), array('g', 'ml', 'kg', 'l', 'cl', 'cs', 'cc'), true) && in_array($famille, array('l', 'f', 'p', 'fromage'), true)) {
                    $q = self::grammes($q, $u, $n); // « 2 courgettes » -> 500 g de haricots verts
                    $u = 'g';
                }
                if ($q !== null && $famille == 'f') {
                    $q = $q * self::kFeculent($n) / self::kFeculent($par); // même quantité cuite
                }
                if ($q !== null) {
                    $q = self::arrondi($q, $u, $par);
                }
                $nc = self::categorieIngredient($par);
                $ings[$k] = array('q' => $q, 'u' => $u, 'n' => $par, 'c' => $nc != 'a' ? $nc : $c, 'orig' => $n);
                $subs[] = $n . ' → ' . $par;
                $parTexte = $par;
            }
            if ($etapes !== '' && ($parTexte !== '' || $retirer)) {
                $etapes = self::remplacerTexte($etapes, $terme, $parTexte !== '' ? $parTexte : '');
            }
        }
        if (count($sans) && $etapes !== '') {
            $etapes = 'Sans ' . implode(', ', array_unique($sans)) . ' : ne le mettez pas aux étapes où il apparaît.' . "\n" . $etapes;
        }
        // un remplaçant peut lui-même être détesté (choix manuel) : on le signale
        foreach ($ings as $i) {
            if (!empty($i['orig']) && $deteste($i['n'])) {
                $alertes[] = 'Remplaçant non aimé : ' . $i['n'];
            }
        }
        return array(array_values($ings), $subs, array_values(array_unique($alertes)), $nom, $etapes);
    }

    public static function decodeRecette($r, $gouts = null) {
        if (!is_array($r) || count($r) == 0) {
            return null;
        }
        $r['ingredients'] = json_decode((string) $r['ingredients'], true);
        if (!is_array($r['ingredients'])) {
            $r['ingredients'] = array();
        }
        foreach ($r['ingredients'] as &$ingr) {
            if (!isset($ingr['c']) || $ingr['c'] === 'a' || $ingr['c'] === '') {
                $ingr['c'] = self::categorieIngredient($ingr['n'] ?? '');
            }
        }
        unset($ingr);
        if (!isset($r['origine'])) {
            $r['origine'] = 'manuel';
        }
        $r['type'] = (string) ($r['type'] ?? '') !== '' ? $r['type'] : 'plat';
        $r['famille'] = (string) ($r['famille'] ?? '');
        $r['composants'] = (string) ($r['composants'] ?? '');
        if ($gouts === null) {
            $gouts = self::gouts();
        }
        list($ingsA, $subs, $alertes, $nomA, $etapesA) = self::substituer($r, $gouts);
        $r['alertes'] = $alertes;
        $r['subs'] = $subs;
        if (count($subs)) {
            $r['ing_adaptes'] = $ingsA;
            if ($nomA !== $r['nom']) {
                $r['nom_adapte'] = $nomA;
            }
            if ($etapesA !== (string) $r['etapes']) {
                $r['etapes_adaptees'] = $etapesA;
            }
        }
        $r['riche'] = in_array($r['proteine'], self::$_riches, true);
        $r['froid'] = self::platFroid($r['nom']);
        $r['ig_soir'] = $r['moment'] != 'midi' ? self::chargeIgSoir($r) : 0;
        $em = self::ecartsParMoment($r);
        $r['ecarts_midi'] = $em['midi'];
        $r['ecarts_soir'] = $em['soir'];
        $m = $r['moment'] == 'soir' ? 'soir' : 'midi';
        $r['ecarts'] = (count($em['midi']) == 0 || count($em['soir']) == 0) ? array() : $em[$m];
        return $r;
    }

    public static function recettes() {
        $rows = DB::Prepare("SELECT * FROM repas_recette ORDER BY avis DESC, note DESC, nom", array(), DB::FETCH_TYPE_ALL);
        $out = array();
        if (!is_array($rows)) {
            return $out;
        }
        $gouts = self::gouts();
        foreach ($rows as $r) {
            $out[] = self::decodeRecette($r, $gouts);
        }
        return $out;
    }

    public static function recette($id) {
        $r = DB::Prepare("SELECT * FROM repas_recette WHERE id = :id", array('id' => intval($id)), DB::FETCH_TYPE_ROW);
        return self::decodeRecette($r);
    }

    /** Version « plan de la diététicienne » d'une recette : 1 portion, midi et soir, aliments remplacés, étapes adaptées */
    public static function versionPlan($id) {
        $r = self::recette($id);
        if ($r === null) {
            throw new Exception(__('Recette introuvable', __FILE__));
        }
        return array(
            'id' => intval($r['id']),
            'nom' => $r['nom_adapte'] ?? $r['nom'],
            'moment' => $r['moment'],
            'midi' => $midi = ($r['moment'] != 'soir' ? self::lignesRepas($r, 'midi', 1) : array()),
            'soir' => $soir = ($r['moment'] != 'midi' ? self::lignesRepas($r, 'soir', 1) : array()),
            'nutri_midi' => count($midi) ? repasNutri::lignes($midi) : null,
            'nutri_soir' => count($soir) ? repasNutri::lignes($soir) : null,
            'ecarts_midi' => $r['ecarts_midi'] ?? array(),
            'ecarts_soir' => $r['ecarts_soir'] ?? array(),
            'subs' => $r['subs'] ?? array(),
            'ig_soir' => intval($r['ig_soir'] ?? 0),
            'etapes' => (string) (($r['etapes_adaptees'] ?? '') !== '' ? $r['etapes_adaptees'] : $r['etapes']),
            'commentaire' => (string) ($r['commentaire'] ?? ''),
        );
    }

    public static function saveRecette($r) {
        $nom = trim((string) ($r['nom'] ?? ''));
        if ($nom === '') {
            throw new Exception(__('Entre le nom de la recette', __FILE__));
        }
        $proteine = (string) ($r['proteine'] ?? 'autre');
        if (!isset(self::$_proteines[$proteine])) {
            $proteine = 'autre';
        }
        $moment = (string) ($r['moment'] ?? 'tous');
        if (!in_array($moment, array('tous', 'midi', 'soir'), true)) {
            $moment = 'tous';
        }
        if (in_array($proteine, self::$_riches, true)) {
            $moment = 'midi'; // protéine riche : midi uniquement (plan diététique)
        }
        $ings = array();
        foreach (preg_split('/\r?\n/', (string) ($r['ingredients_txt'] ?? '')) as $l) {
            $p = self::parseIngredient($l);
            if ($p !== null) {
                $ings[] = $p;
            }
        }
        $note = trim((string) ($r['note'] ?? ''));
        $v = array(
            'nom' => $nom,
            'moment' => $moment,
            'proteine' => $proteine,
            'temps' => trim((string) ($r['temps'] ?? '')) !== '' ? intval($r['temps']) : null,
            'ing' => json_encode($ings, JSON_UNESCAPED_UNICODE),
            'etapes' => trim((string) ($r['etapes'] ?? '')),
            'source' => trim((string) ($r['source'] ?? '')),
            'commentaire' => trim((string) ($r['commentaire'] ?? '')),
            'note' => $note !== '' ? max(0, min(5, intval($note))) : null,
            'gamelle' => (!isset($r['gamelle']) || !empty($r['gamelle'])) ? 1 : 0,
            'plaisir' => !empty($r['plaisir']) ? 1 : 0,
            'type' => in_array($r['type'] ?? '', array('proteine', 'legume', 'feculent', 'sauce', 'entree'), true) ? $r['type'] : 'plat',
            'famille' => isset(repasAssemblage::$_familles[$r['famille'] ?? '']) ? $r['famille'] : null,
        );
        if ($v['type'] != 'plat') {
            $v['plaisir'] = 0;
            if ($v['type'] != 'proteine') {
                $v['proteine'] = 'autre';
            }
        }
        if (!empty($r['id'])) {
            $v['id'] = intval($r['id']);
            $avant = DB::Prepare("SELECT type FROM repas_recette WHERE id = :id", array('id' => $v['id']), DB::FETCH_TYPE_ROW);
            if (is_array($avant) && ($avant['type'] ?? '') == 'assemblage') {
                throw new Exception(__('Un assemblage se modifie par ses éléments (protéine, légumes, féculent)', __FILE__));
            }
            DB::Prepare("UPDATE repas_recette SET nom=:nom, moment=:moment, proteine=:proteine, temps=:temps, ingredients=:ing, etapes=:etapes, source=:source, commentaire=:commentaire, note=:note, gamelle=:gamelle, plaisir=:plaisir, type=:type, famille=:famille WHERE id=:id", $v, DB::FETCH_TYPE_ROW);
            if ($v['type'] == 'plat') {
                self::adapterRecetteEnBase($v['id']); // hors plan : quantités adaptées au plan
            } else {
                repasAssemblage::rafraichir($v['id']);
            }
            return $v['id'];
        }
        $v['origine'] = ($r['origine'] ?? '') === 'claude' ? 'claude' : 'manuel';
        DB::Prepare("INSERT INTO repas_recette (nom, moment, proteine, temps, ingredients, etapes, source, commentaire, note, gamelle, plaisir, type, famille, statut, origine, cree) VALUES (:nom, :moment, :proteine, :temps, :ing, :etapes, :source, :commentaire, :note, :gamelle, :plaisir, :type, :famille, 'valide', :origine, NOW())", $v, DB::FETCH_TYPE_ROW);
        $row = DB::Prepare("SELECT MAX(id) AS id FROM repas_recette", array(), DB::FETCH_TYPE_ROW);
        if ($v['type'] == 'plat') {
            self::adapterRecetteEnBase(intval($row['id'])); // hors plan : quantités adaptées au plan
        }
        return intval($row['id']);
    }

    public static function delRecette($id) {
        self::oublierSauces();
        repasAssemblage::elementSupprime($id);
        DB::Prepare("UPDATE repas_menu SET recette_id = NULL WHERE recette_id = :id AND mange = 0", array('id' => intval($id)), DB::FETCH_TYPE_ROW);
        DB::Prepare("DELETE FROM repas_recette WHERE id = :id", array('id' => intval($id)), DB::FETCH_TYPE_ROW);
    }

    public static function avisRecette($id, $avis) {
        $avis = max(-1, min(1, intval($avis)));
        DB::Prepare("UPDATE repas_recette SET avis = :a WHERE id = :id", array('a' => $avis, 'id' => intval($id)), DB::FETCH_TYPE_ROW);
    }

    public static function noteRecette($id, $note) {
        $note = max(0, min(5, intval($note)));
        DB::Prepare("UPDATE repas_recette SET note = :n WHERE id = :id", array('n' => $note, 'id' => intval($id)), DB::FETCH_TYPE_ROW);
    }

    /** Jours fériés en France métropolitaine (année donnée) */
    public static function feries($annee) {
        $a = intval($annee);
        // dimanche de Pâques (algorithme de Meeus)
        $b = $a % 19; $c = intdiv($a, 100); $d = $a % 100;
        $e = (19 * $b + $c - intdiv($c, 4) - intdiv($c - intdiv($c + 8, 25) + 1, 3) + 15) % 30;
        $f = (32 + 2 * ($c % 4) + 2 * intdiv($d, 4) - $e - ($d % 4)) % 7;
        $g = intdiv($b + 11 * $e + 22 * $f, 451);
        $mois = intdiv($e + $f - 7 * $g + 114, 31);
        $jour = (($e + $f - 7 * $g + 114) % 31) + 1;
        $paques = mktime(12, 0, 0, $mois, $jour, $a);
        $out = array();
        foreach (array('01-01', '05-01', '05-08', '07-14', '08-15', '11-01', '11-11', '12-25') as $md) {
            $out[] = $a . '-' . $md;
        }
        foreach (array(1, 39, 50) as $dec) { // lundi de Pâques, Ascension, lundi de Pentecôte
            $out[] = date('Y-m-d', $paques + $dec * 86400);
        }
        sort($out);
        return $out;
    }

    /** Week-end ou jour férié */
    public static function jourLibre($jour) {
        $t = strtotime($jour);
        if ($t === false) {
            return false;
        }
        return intval(date('N', $t)) >= 6 || in_array(date('Y-m-d', $t), self::feries(date('Y', $t)), true);
    }

    /** Plat froid (salade, taboulé, poke…) : seulement quand il fait chaud */
    public static function platFroid($nom) {
        $n = ' ' . self::norm((string) $nom) . ' ';
        if (strpos($n, ' tiede') !== false || strpos($n, ' chaud') !== false || strpos($n, ' gratin') !== false) {
            return false;
        }
        if (preg_match('/^ (salade|taboule|gaspacho|gazpacho|carpaccio|tartare|ceviche|bol froid|wrap froid|rouleaux de printemps|poke|buddha bowl froid)/', $n)) {
            return true;
        }
        foreach (array(' poke ', ' poke bowl', ' gaspacho', ' gazpacho', ' carpaccio', ' tartare', ' ceviche', ' taboule', ' salade composee', ' en salade ', ' froid ', ' fraicheur ') as $m) {
            if (strpos($n, $m) !== false) {
                return true;
            }
        }
        return false;
    }

    /** Fait-il assez chaud pour une salade ? Température d'une commande Jeedom (moyenne 3 jours) si choisie, sinon les mois d'été */
    public static function faitChaud() {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $seuil = floatval(config::byKey('salade_seuil', 'repas', 20));
        $ref = trim((string) config::byKey('salade_temp_cmd', 'repas', ''));
        $id = trim(str_replace('#', '', $ref));
        $t = null;
        if ($ref !== '' && class_exists('cmd')) {
            try {
                $c = null;
                if (is_numeric($id) && method_exists('cmd', 'byId')) {
                    $c = cmd::byId(intval($id));
                } elseif (method_exists('cmd', 'byString')) {
                    $c = cmd::byString($ref); // « #[Jardin][Station météo][Température]# »
                }
                if (is_object($c)) {
                    if (class_exists('history') && method_exists('history', 'getStatistique')) {
                        $st = history::getStatistique($c->getId(), date('Y-m-d H:i:s', strtotime('-3 days')), date('Y-m-d H:i:s'));
                        if (is_array($st) && isset($st['avg']) && $st['avg'] !== '' && $st['avg'] !== null) {
                            $t = floatval($st['avg']);
                        }
                    }
                    if ($t === null) {
                        $v = $c->execCmd();
                        $t = is_numeric($v) ? floatval($v) : null;
                    }
                }
            } catch (Exception $e) {
                $t = null;
            }
        }
        if ($t !== null) {
            $cache = $t >= $seuil;
        } else {
            $mois = array_map('intval', array_filter(explode(',', (string) config::byKey('salade_mois', 'repas', '5,6,7,8,9'))));
            $cache = in_array(intval(date('n')), $mois, true);
        }
        return $cache;
    }

    public static function recettesCompatibles($moment, $recettes = null, $budget = true, $jour = null) {
        if ($recettes === null) {
            $recettes = self::recettes();
        }
        $chaud = self::faitChaud();
        $libre = $jour !== null ? self::jourLibre($jour) : true;
        $out = array();
        foreach ($recettes as $r) {
            if (!repasAssemblage::estRepas($r)) {
                continue; // protéine, légumes ou féculent seuls : ce sont des éléments d'assemblage, pas des repas
            }
            if ($moment == 'midi' && in_array($r['proteine'], array('poisson_blanc', 'fruits_de_mer'), true)) {
                continue; // poisson non gras et fruits de mer : le soir
            }
            if ($moment == 'midi' && $r['proteine'] == 'poisson_gras' && !$libre) {
                continue; // poisson gras : le midi du week-end ou d'un jour férié seulement
            }
            if (!$chaud && !empty($r['froid'])) {
                continue; // pas de salade quand il fait froid
            }
            if ($r['statut'] != 'valide' || intval($r['avis']) < 0 || count($r['alertes']) > 0) {
                continue;
            }
            if (count($r['ecarts_' . ($moment == 'soir' ? 'soir' : 'midi')] ?? array()) > 0) {
                continue; // même ajustée, la portion ne respecte pas le plan de la diététicienne à ce moment
            }
            if ($r['moment'] != 'tous' && $r['moment'] != $moment) {
                continue;
            }
            if ($moment == 'soir' && $r['riche']) {
                continue;
            }
            $out[] = $r;
        }
        return $out;
    }

    /* =====================================================================
     * Couverts et garde
     * ===================================================================== */

    public static function coefEnfant() {
        $c = config::byKey('enfant_coef', 'repas', 0.7);
        return ($c === '' || $c === null) ? 0.7 : floatval($c);
    }

    /** Garde : semaine ISO paire (ou impaire), arrivée le dimanche soir précédent, départ après le dimanche midi */
    public static function enfantPresent($jour, $moment) {
        if (intval(config::byKey('garde_actif', 'repas', 1)) != 1) {
            return false;
        }
        $ts = strtotime($jour . ' 12:00:00');
        if (date('N', $ts) == 7 && $moment == 'soir') {
            $ts = strtotime('+1 day', $ts);
        }
        $pair = (intval(date('W', $ts)) % 2) == 0;
        return config::byKey('garde_parite', 'repas', 'paire') == 'impaire' ? !$pair : $pair;
    }

    /* ---------- lien avec le plugin Agenda : on choisit l'équipement, les commandes de couverts sont trouvées toutes seules ---------- */


    /** Équipement Agenda choisi dans la configuration (ou null) */
    public static function agendaEq() {
        $id = intval(config::byKey('agenda_eq', 'repas', 0));
        if ($id <= 0 || !class_exists('eqLogic')) {
            return null;
        }
        $eq = eqLogic::byId($id);
        return is_object($eq) ? $eq : null;
    }

    /** Jour lu dans le nom d'une commande : aujourd'hui = 0, demain = 1, après-demain = 2, « J+3 » / « dans 3 jours » = 3… ; null sinon */
    public static function jourDansNom($nom) {
        $brut = mb_strtolower((string) $nom);
        $n = ' ' . self::norm($nom) . ' ';
        if (preg_match('/\bj\s*\+\s*(\d)\b/u', $brut, $m) || preg_match('/\bj\s*(\d)\b/', $n, $m) || preg_match('/dans\s+(\d)\s+jours?/', $n, $m)) {
            return intval($m[1]);
        }
        if (strpos($n, 'apres-demain') !== false || strpos($n, 'apres demain') !== false) {
            return 2;
        }
        if (strpos($n, 'demain') !== false) {
            return 1;
        }
        if (strpos($n, "aujourd") !== false || preg_match('/\b(auj|ce midi|ce soir)\b/', $n)) {
            return 0;
        }
        foreach (array(1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche') as $k => $j) {
            if (preg_match('/\b' . $j . '\b/', $n)) {
                return ($k - intval(date('N')) + 7) % 7; // jour de la semaine : le prochain
            }
        }
        return null;
    }

    /**
     * Commandes de l'équipement Agenda trouvées automatiquement : « couverts » + « midi » ou « soir » + le jour
     * (aujourd'hui, demain, J+2…). Renvoie [moment][jour] => cmd.
     */
    public static function agendaCommandes() {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $cache = array('midi' => array(), 'soir' => array());
        $eq = self::agendaEq();
        if ($eq === null) {
            return $cache;
        }
        foreach ((array) $eq->getCmd('info') as $cmd) {
            $nom = self::norm($cmd->getName());
            if (strpos($nom, 'couvert') === false) {
                continue;
            }
            $m = strpos($nom, 'midi') !== false ? 'midi' : (strpos($nom, 'soir') !== false ? 'soir' : null);
            $j = self::jourDansNom($cmd->getName());
            if ($m === null || $j === null || $j > 6 || isset($cache[$m][$j])) {
                continue;
            }
            $cache[$m][$j] = $cmd;
        }
        return $cache;
    }

    /** Pour la configuration : ce qui a été trouvé dans l'équipement Agenda */
    public static function agendaDetection() {
        $eq = self::agendaEq();
        if ($eq === null) {
            return array('ok' => false, 'txt' => 'Aucun équipement Agenda choisi');
        }
        $c = self::agendaCommandes();
        $l = array();
        $noms = array('aujourd\'hui', 'demain', 'dans 2 jours', 'dans 3 jours', 'dans 4 jours', 'dans 5 jours', 'dans 6 jours');
        for ($j = 0; $j <= 6; $j++) {
            foreach (array('midi', 'soir') as $m) {
                $l[] = array('jour' => $noms[$j], 'moment' => $m, 'cmd' => isset($c[$m][$j]) ? $c[$m][$j]->getName() : null,
                    'valeur' => isset($c[$m][$j]) ? $c[$m][$j]->execCmd() : null);
            }
        }
        $n = count(array_filter($l, function ($x) { return $x['cmd'] !== null; }));
        // pour comprendre ce que donne l'agenda : toutes ses commandes info, et ce que renvoie agenda::dayInfoFor() s'il existe
        $toutes = array();
        foreach ((array) $eq->getCmd('info') as $cmd) {
            $v = $cmd->execCmd();
            $toutes[] = $cmd->getName() . ' (' . (is_scalar($v) ? mb_substr((string) $v, 0, 40) : '…') . ')';
        }
        $jour = null;
        if (class_exists('agenda') && method_exists('agenda', 'dayInfoFor')) {
            try {
                $jour = json_encode(agenda::dayInfoFor(date('Y-m-d', strtotime('+1 day'))), JSON_UNESCAPED_UNICODE);
            } catch (Throwable $e) {
                $jour = 'erreur : ' . $e->getMessage();
            }
        }
        return array('ok' => $n > 0, 'txt' => $eq->getHumanName() . ' : ' . $n . ' commande(s) de couverts trouvée(s) sur 14', 'liste' => $l,
            'toutes' => $toutes, 'dayInfoFor' => $jour);
    }

    private static $_agendaCache = array();

    /** Nombre de personnes à la maison pour un repas des 7 prochains jours, d'après l'équipement Agenda ; null si inconnu */
    public static function personnesAgenda($jour, $moment) {
        $n = (int) round((strtotime($jour . ' 12:00:00') - strtotime(date('Y-m-d') . ' 12:00:00')) / 86400);
        if ($n < 0 || $n > 6) {
            return null;
        }
        $cle = $moment . '_' . $n;
        if (array_key_exists($cle, self::$_agendaCache)) {
            return self::$_agendaCache[$cle];
        }
        $v = null;
        $cmd = self::agendaCommandes()[$moment][$n] ?? null;
        if ($cmd !== null) {
            try {
                $x = $cmd->execCmd();
                if (is_numeric($x)) {
                    $v = max(0, floatval($x));
                }
            } catch (Exception $e) {
                log::add('repas', 'warning', 'Agenda, commande ' . $cmd->getName() . ' : ' . $e->getMessage());
            }
        }
        self::$_agendaCache[$cle] = $v;
        return $v;
    }

    /* =====================================================================
     * Menu
     * ===================================================================== */

    public static function menuRow($jour, $moment) {
        $r = DB::Prepare("SELECT * FROM repas_menu WHERE jour = :j AND moment = :m", array('j' => $jour, 'm' => $moment), DB::FETCH_TYPE_ROW);
        return (is_array($r) && count($r) > 0) ? $r : null;
    }

    public static function slot($jour, $moment, $recettesById = null) {
        $row = self::menuRow($jour, $moment);
        $rec = null;
        if ($row !== null && !empty($row['recette_id'])) {
            if ($recettesById !== null) {
                $rec = isset($recettesById[$row['recette_id']]) ? $recettesById[$row['recette_id']] : null;
            } else {
                $rec = self::recette($row['recette_id']);
            }
        }
        $enfant = self::enfantPresent($jour, $moment);
        $auto = 1 + ($enfant ? self::coefEnfant() : 0);
        // l'agenda dit combien de personnes mangent (aujourd'hui et demain) : 0 = personne à la maison
        $agenda = self::personnesAgenda($jour, $moment);
        if ($agenda !== null) {
            // l'agenda compte les personnes ; « habituel » = ce qu'il affiche quand rien n'est prévu
            $habituel = max(1, floatval(config::byKey('agenda_habituel', 'repas', 2)));
            if ($agenda <= 0) {
                $auto = 0;
            } elseif ($agenda > $habituel) {
                $auto += $agenda - $habituel; // invités
            } elseif ($agenda < $habituel && $enfant) {
                $auto = max(1, $auto - self::coefEnfant()); // quelqu'un en moins : l'enfant ne mange pas là
            }
        }
        $auto = round($auto, 2);
        $force = ($row !== null && $row['couverts_force'] !== null) ? floatval($row['couverts_force']) : null;
        $couverts = round($force !== null ? $force : $auto, 2);
        $reste = $row !== null && intval($row['reste'] ?? 0) == 1;
        $pourDemain = $row !== null ? intval($row['pour_demain'] ?? 0) : 0;
        $lignes = array();
        if ($rec && !$reste) {
            $lignes = self::lignesRepas($rec, $moment, $couverts);
            if ($pourDemain) {
                // une portion du midi en plus par gamelle préparée ce soir
                $lignes = self::fusionnerLignes($lignes, self::lignesRepas($rec, 'midi', $pourDemain, true)); // cuisiné le soir : même féculent à IG bas
            }
        }
        // v12.7 : entrée du plan (petite salade…) : choisie dans les recettes « Entrée », en plus du plat
        $choixEntree = ($row !== null && isset($row['entree_id']) && $row['entree_id'] !== null) ? intval($row['entree_id']) : null;
        $entree = null;
        $lignesEntree = array();
        if ($rec && $couverts > 0 && $choixEntree !== 0 && self::entreePrevue($moment)) {
            $entree = $choixEntree ? self::entreeParId($choixEntree) : null;
            if ($entree === null) {
                $entree = self::entreeAuto($jour, $moment);
            }
            if ($entree) {
                $lignesEntree = self::lignesEntree($entree, $couverts);
                $lignes = array_merge($lignesEntree, $lignes); // courses, frigo et commandes comptent l'entrée
            }
        }
        return array(
            'lignes' => $lignes,
            'entree' => $entree,
            'entree_lignes' => $lignesEntree,
            'entree_auto' => $entree && !$choixEntree ? 1 : 0,
            'entree_prevue' => self::entreePrevue($moment) ? 1 : 0,
            'reste' => $reste ? 1 : 0,
            'pour_demain' => $pourDemain,
            'source_jour' => $reste ? ($row['source_jour'] ?? null) : null,
            'gamelles_pour' => $pourDemain > 0 ? self::gamellesDe($jour) : array(),
            'demain_travail' => ($moment == 'soir' && self::jourTravail(date('Y-m-d', strtotime($jour . ' 12:00:00 +1 day')))) ? 1 : 0,
            'jour' => $jour,
            'moment' => $moment,
            'recette_id' => $rec ? intval($rec['id']) : null,
            'recette' => $rec,
            'texte' => $row !== null ? (string) $row['texte'] : '',
            'mange' => $row !== null ? intval($row['mange']) : 0,
            'enfant' => $enfant,
            'agenda' => $agenda,
            'couverts' => $couverts,
            'auto' => $auto,
            'force' => $force,
        );
    }

    /* ---------- v12.7 : entrées ---------- */

    /** Le plan demande une entrée à ce moment (ligne « Entrée » remplie) */
    public static function entreePrevue($moment) {
        $plan = self::getPlan();
        return trim((string) ($plan[$moment == 'soir' ? 'soir' : 'midi']['entree'] ?? '')) !== '';
    }

    private static $_entrees = null;

    /** Recettes de la sorte « Entrée » utilisables (pas refusées, sans aliment que tu n'aimes pas) */
    public static function entrees($moment = null) {
        if (self::$_entrees === null) {
            self::$_entrees = array();
            $gouts = self::gouts();
            foreach ((array) DB::Prepare("SELECT * FROM repas_recette WHERE type = 'entree' AND statut = 'valide' AND avis >= 0 ORDER BY id", array(), DB::FETCH_TYPE_ALL) as $row) {
                $r = self::decodeRecette($row, $gouts);
                if ($r !== null && count($r['alertes']) == 0) {
                    self::$_entrees[] = $r;
                }
            }
        }
        if ($moment === null) {
            return self::$_entrees;
        }
        return array_values(array_filter(self::$_entrees, function ($r) use ($moment) {
            return $r['moment'] == 'tous' || $r['moment'] == $moment;
        }));
    }

    public static function entreeParId($id) {
        foreach (self::entrees() as $r) {
            if (intval($r['id']) == intval($id)) return $r;
        }
        $r = self::recette($id); // choisie à la main, même refusée depuis
        return ($r !== null && $r['type'] == 'entree') ? $r : null;
    }

    /** Entrée choisie par le plugin : une différente à chaque repas, toujours la même pour un repas donné (courses stables) */
    public static function entreeAuto($jour, $moment) {
        $l = self::entrees($moment);
        if (!count($l)) return null;
        $n = intval(floor(strtotime($jour . ' 12:00:00') / 86400)) * 2 + ($moment == 'soir' ? 1 : 0);
        return $l[$n % count($l)];
    }

    /** Lignes de l'entrée : la recette telle qu'écrite (1 portion), aliments « je n'aime pas » remplacés, × couverts */
    public static function lignesEntree($r, $couverts) {
        $out = array();
        foreach ((array) ($r['ing_adaptes'] ?? $r['ingredients']) as $i) {
            $l = $i + array('q' => null, 'u' => '');
            if ($l['q'] !== null) {
                $l['q'] = round($l['q'] * $couverts, 1);
            }
            $l['entree'] = 1;
            $out[] = $l;
        }
        return $out;
    }

    /** 'auto' = le plugin choisit, 0 = pas d'entrée pour ce repas, sinon l'id d'une recette « Entrée » */
    public static function setEntree($jour, $moment, $valeur) {
        self::checkDate($jour);
        self::checkMoment($moment);
        $v = ($valeur === 'auto' || $valeur === '' || $valeur === null) ? null : max(0, intval($valeur));
        DB::Prepare("INSERT INTO repas_menu (jour, moment, entree_id) VALUES (:j, :m, :e) ON DUPLICATE KEY UPDATE entree_id = :e2",
            array('j' => $jour, 'm' => $moment, 'e' => $v, 'e2' => $v), DB::FETCH_TYPE_ROW);
    }

    /** Entrée suivante dans la liste */
    public static function changerEntree($jour, $moment) {
        $l = self::entrees($moment);
        if (!count($l)) {
            throw new Exception(__('Aucune recette « Entrée » dans le carnet', __FILE__));
        }
        $s = self::slot($jour, $moment);
        $k = 0;
        foreach ($l as $i => $r) {
            if ($s['entree'] && intval($r['id']) == intval($s['entree']['id'])) $k = $i + 1;
        }
        $r = $l[$k % count($l)];
        self::setEntree($jour, $moment, intval($r['id']));
        return $r['nom'];
    }

    /** Recettes du carnet qui ressemblent à une entrée (salade, crudités, soupe…), à ranger d'un clic */
    public static function candidatsEntree() {
        $ignorees = config::byKey('entree_ignorees', 'repas', array());
        $ignorees = is_array($ignorees) ? array_map('intval', $ignorees) : array();
        $mots = array('salade', 'crudite', 'soupe', 'veloute', 'potage', 'gaspacho', 'gazpacho', 'creme de', 'bouillon de', 'taboule', 'carotte rapee', 'carottes rapees',
            'remoulade', 'coleslaw', 'concombre', 'radis', 'betterave', 'tomate', 'endive', 'chou rouge', 'verrine', 'tzatziki', 'houmous', 'avocat', 'champignon cru', 'asperge', 'poireaux vinaigrette', 'mache');
        $out = array();
        foreach ((array) DB::Prepare("SELECT id, nom, type, proteine, ingredients FROM repas_recette WHERE type IN ('plat', 'legume') AND statut = 'valide' AND origine <> 'auto' ORDER BY nom", array(), DB::FETCH_TYPE_ALL) as $r) {
            if (in_array(intval($r['id']), $ignorees, true)) continue;
            $n = ' ' . self::norm($r['nom']) . ' ';
            $trouve = '';
            foreach ($mots as $m) {
                if (strpos($n, ' ' . $m) !== false) { $trouve = $m; break; }
            }
            if ($trouve === '') continue;
            // un plat complet (avec protéine et féculent) fait une très grosse entrée : signalé
            $ings = json_decode((string) $r['ingredients'], true);
            $complet = array();
            foreach ((array) $ings as $i) {
                $c = $i['c'] ?? self::categorieIngredient($i['n'] ?? '');
                if ($c == 'p') $complet['p'] = 'protéine';
                if ($c == 'f') $complet['f'] = 'féculent';
            }
            $out[] = array('id' => intval($r['id']), 'nom' => $r['nom'], 'type' => $r['type'], 'avec' => array_values($complet));
        }
        return $out;
    }

    /** Range une recette : 'entree' = devient une entrée, 'ignorer' = ne plus la proposer */
    public static function classerEntree($id, $choix) {
        $id = intval($id);
        if ($choix === 'entree') {
            DB::Prepare("UPDATE repas_recette SET type = 'entree', proteine = 'autre', plaisir = 0 WHERE id = :id AND type IN ('plat', 'legume')", array('id' => $id), DB::FETCH_TYPE_ROW);
            repasAssemblage::elementSupprime($id); // n'est plus un élément d'assemblage
            self::$_entrees = null;
            return;
        }
        $ignorees = config::byKey('entree_ignorees', 'repas', array());
        $ignorees = is_array($ignorees) ? $ignorees : array();
        $ignorees[] = $id;
        config::save('entree_ignorees', array_values(array_unique(array_map('intval', $ignorees))), 'repas');
    }

    /** v11.3 : ce que l'IA doit savoir des couverts (agenda, invités) ; '' si repas habituel */
    public static function infoCouverts($s) {
        $agenda = $s['agenda'] ?? null;
        if ($agenda === null || $agenda <= 0) return '';
        $habituel = max(1, floatval(config::byKey('agenda_habituel', 'repas', 2)));
        if ($agenda > $habituel) {
            return 'agenda : ' . self::nombre($agenda) . ' personnes à table (invités), à la maison, quantités pour ' . self::nombre($s['couverts']) . ' couverts : plat qui se partage';
        }
        if ($agenda < $habituel) return 'agenda : moins de monde que d\'habitude (' . self::nombre($s['couverts']) . ' couvert(s))';
        return '';
    }

    private static function nombre($v) {
        return str_replace('.', ',', (string) round(floatval($v), 1));
    }

    public static function invites($s) {
        $agenda = $s['agenda'] ?? null;
        return $agenda !== null && $agenda > max(1, floatval(config::byKey('agenda_habituel', 'repas', 2)));
    }

    public static function fusionnerLignes($a, $b) {
        foreach ($b as $l) {
            $ok = false;
            foreach ($a as &$x) {
                if ($l['q'] === null && $x['q'] === null && $x['n'] === $l['n']) {
                    $ok = true; // « poivre et sel » : une seule fois
                    break;
                }
                if ($l['q'] !== null && $x['q'] !== null && $x['n'] === $l['n'] && $x['u'] === $l['u']) {
                    $x['q'] = round($x['q'] + $l['q'], 1);
                    if (isset($x['q_cuit']) || isset($l['q_cuit'])) {
                        $x['q_cuit'] = round(($x['q_cuit'] ?? 0) + ($l['q_cuit'] ?? 0), -1); // poids cuit de la casserole entière
                    }
                    $ok = true;
                    break;
                }
            }
            unset($x);
            if (!$ok) {
                $a[] = $l;
            }
        }
        return $a;
    }

    /* ---------- gamelle : midi au travail préparé la veille au soir ---------- */

    public static function jourTravail($jour) {
        if (intval(config::byKey('travail_actif', 'repas', 1)) != 1) {
            return false;
        }
        $n = intval(date('N', strtotime($jour . ' 12:00:00')));
        if (in_array(date('Y-m-d', strtotime($jour . ' 12:00:00')), self::feries(date('Y', strtotime($jour . ' 12:00:00'))), true)) {
            return false; // jour férié : pas de gamelle, déjeuner à la maison
        }
        return intval(config::byKey('travail_j' . $n, 'repas', $n <= 5 ? 1 : 0)) == 1;
    }

    /** Plat qui se réchauffe et se transporte, autorisé le soir comme le midi */
    public static function gamelleOk($r) {
        return $r && $r['moment'] == 'tous' && empty($r['riche']) && intval($r['gamelle'] ?? 1) == 1;
    }

    /** Midis (dates) nourris par la cuisine du soir $jourSoir */
    public static function gamellesDe($jourSoir) {
        $rows = DB::Prepare("SELECT jour FROM repas_menu WHERE moment = 'midi' AND reste = 1 AND source_jour = :s ORDER BY jour", array('s' => $jourSoir), DB::FETCH_TYPE_ALL);
        $out = array();
        foreach ((is_array($rows) ? $rows : array()) as $r) {
            $out[] = $r['jour'];
        }
        return $out;
    }

    public static function recompterGamelles($jourSoir) {
        $n = count(self::gamellesDe($jourSoir));
        DB::Prepare("INSERT INTO repas_menu (jour, moment, pour_demain) VALUES (:j, 'soir', :n) ON DUPLICATE KEY UPDATE pour_demain = :n2",
            array('j' => $jourSoir, 'n' => $n, 'n2' => $n), DB::FETCH_TYPE_ROW);
        return $n;
    }

    /** Le midi $jourMidi mange les restes cuisinés le soir $jourSoir (1 ou 2 jours avant) */
    public static function lierGamelle($jourSoir, $jourMidi) {
        self::checkDate($jourSoir);
        self::checkDate($jourMidi);
        $ecart = (strtotime($jourMidi . ' 12:00:00') - strtotime($jourSoir . ' 12:00:00')) / 86400;
        $max = max(1, min(3, intval(config::byKey('gamelle_max', 'repas', 2))));
        if ($ecart < 1 || $ecart > $max) {
            throw new Exception(__('Une gamelle se mange dans les ' . $max . ' jours qui suivent la cuisine', __FILE__));
        }
        $soir = self::slot($jourSoir, 'soir');
        if (!$soir['recette']) {
            throw new Exception(__('Choisis d\'abord le repas du soir', __FILE__));
        }
        if (!self::gamelleOk($soir['recette'])) {
            throw new Exception(__('Ce plat ne convient pas pour une gamelle (à manger sur place, ou protéine riche réservée au midi)', __FILE__));
        }
        $midi = self::menuRow($jourMidi, 'midi');
        if ($midi !== null && intval($midi['mange']) == 1) {
            self::annulerRepas($jourMidi, 'midi');
        }
        $ancien = ($midi !== null && intval($midi['reste'] ?? 0) == 1) ? ($midi['source_jour'] ?? null) : null;
        DB::Prepare(
            "INSERT INTO repas_menu (jour, moment, recette_id, texte, reste, source_jour, mange) VALUES (:j, 'midi', :r, NULL, 1, :s, 0)
             ON DUPLICATE KEY UPDATE recette_id = VALUES(recette_id), texte = NULL, reste = 1, source_jour = VALUES(source_jour), mange = 0, deduction = NULL",
            array('j' => $jourMidi, 'r' => $soir['recette_id'], 's' => $jourSoir), DB::FETCH_TYPE_ROW);
        if ($ancien && $ancien != $jourSoir) {
            self::recompterGamelles($ancien);
        }
        self::recompterGamelles($jourSoir);
    }

    /** Coupe le lien d'une gamelle : le midi redevient à planifier */
    public static function delierMidi($jourMidi, $viderRecette = true) {
        $m = self::menuRow($jourMidi, 'midi');
        if ($m === null || intval($m['reste'] ?? 0) != 1) {
            return;
        }
        DB::Prepare("UPDATE repas_menu SET reste = 0, source_jour = NULL" . ($viderRecette && intval($m['mange']) == 0 ? ", recette_id = NULL" : "") . " WHERE jour = :j AND moment = 'midi'",
            array('j' => $jourMidi), DB::FETCH_TYPE_ROW);
        if (!empty($m['source_jour'])) {
            self::recompterGamelles($m['source_jour']);
        }
    }

    /** Bouton 🥡 : $nb = nombre de midis de travail suivants nourris par ce soir (0 = aucun) */
    public static function setGamelle($jourSoir, $nb) {
        self::checkDate($jourSoir);
        $nb = max(0, min(3, intval($nb)));
        foreach (self::gamellesDe($jourSoir) as $j) {
            $m = self::menuRow($j, 'midi');
            if ($m !== null && intval($m['mange']) == 0) {
                self::delierMidi($j);
            }
        }
        $max = max(1, min(3, intval(config::byKey('gamelle_max', 'repas', 2))));
        $fait = 0;
        for ($k = 1; $k <= $max && $fait < $nb; $k++) {
            $j = date('Y-m-d', strtotime($jourSoir . ' 12:00:00 +' . $k . ' day'));
            if (!self::jourTravail($j)) {
                continue;
            }
            self::lierGamelle($jourSoir, $j);
            $fait++;
        }
        if ($nb > 0 && $fait == 0) {
            throw new Exception(__('Pas de jour de travail dans les jours qui suivent', __FILE__));
        }
        self::recompterGamelles($jourSoir);
    }

    public static function slotNom($s) {
        if ($s['recette']) {
            return (!empty($s['reste']) ? 'Gamelle : ' : '') . $s['recette']['nom'];
        }
        return $s['texte'] !== '' ? $s['texte'] : 'Non planifié';
    }

    public static function setMenu($jour, $moment, $recetteId, $texte = null) {
        self::checkDate($jour);
        self::checkMoment($moment);
        $row = self::menuRow($jour, $moment);
        if ($row !== null && intval($row['mange']) == 1) {
            self::annulerRepas($jour, $moment);
        }
        $rid = intval($recetteId) > 0 ? intval($recetteId) : null;
        $t = $texte !== null ? trim((string) $texte) : null;
        DB::Prepare(
            "INSERT INTO repas_menu (jour, moment, recette_id, texte, mange) VALUES (:j, :m, :r, :t, 0)
             ON DUPLICATE KEY UPDATE recette_id = VALUES(recette_id), texte = VALUES(texte), mange = 0, deduction = NULL",
            array('j' => $jour, 'm' => $moment, 'r' => $rid, 't' => $t),
            DB::FETCH_TYPE_ROW
        );
        if ($moment == 'midi' && $row !== null && intval($row['reste'] ?? 0) == 1) {
            // midi changé à la main : ce n'est plus une gamelle
            self::delierMidi($jour, false);
        }
        if ($moment == 'soir' && $row !== null && intval($row['pour_demain'] ?? 0) > 0) {
            // soir changé : les gamelles suivent si le nouveau plat s'y prête, sinon elles sont retirées
            $r = $rid ? self::recette($rid) : null;
            $midis = self::gamellesDe($jour);
            foreach ($midis as $j) {
                self::delierMidi($j);
            }
            if (self::gamelleOk($r)) {
                foreach ($midis as $j) {
                    self::lierGamelle($jour, $j);
                }
            }
            self::recompterGamelles($jour);
        }
    }

    public static function setCouverts($jour, $moment, $valeur) {
        self::checkDate($jour);
        self::checkMoment($moment);
        $v = trim((string) $valeur);
        $v = ($v === '' || $v === 'auto') ? null : max(0, floatval(str_replace(',', '.', $v)));
        DB::Prepare(
            "INSERT INTO repas_menu (jour, moment, couverts_force) VALUES (:j, :m, :c)
             ON DUPLICATE KEY UPDATE couverts_force = VALUES(couverts_force)",
            array('j' => $jour, 'm' => $moment, 'c' => $v),
            DB::FETCH_TYPE_ROW
        );
    }

    public static function changerRepas($jour, $moment) {
        self::checkDate($jour);
        self::checkMoment($moment);
        $actuel = self::slot($jour, $moment);
        $pool = array();
        $recents = array();
        $limite = date('Y-m-d', strtotime($jour . ' -21 days'));
        foreach (self::recettesCompatibles($moment, null, true, $jour) as $r) {
            if ($actuel['recette_id'] !== null && intval($r['id']) == $actuel['recette_id']) {
                continue;
            }
            if ($r['derniere_date'] !== null && $r['derniere_date'] >= $limite) {
                $recents[] = $r;
            } else {
                $pool[] = $r;
            }
        }
        if (count($pool) == 0) {
            $pool = $recents;
        }
        if (!empty($actuel['pour_demain'])) {
            // garder la gamelle du lendemain : on tire parmi les plats qui se transportent
            $g = array_values(array_filter($pool, function ($r) { return repasGen::gamelleAuto($r); }));
            if (!count($g)) {
                $g = array_values(array_filter($pool, function ($r) { return self::gamelleOk($r); }));
            }
            if (count($g)) {
                $pool = $g;
            }
        }
        if (count($pool) == 0) {
            throw new Exception(__('Aucune autre recette compatible pour ce repas', __FILE__));
        }
        // les recettes aimées ont 3 fois plus de chances
        $tirage = array();
        foreach ($pool as $r) {
            $n = intval($r['avis']) == 1 ? 3 : 1;
            for ($i = 0; $i < $n; $i++) {
                $tirage[] = $r;
            }
        }
        $choix = $tirage[array_rand($tirage)];
        self::setMenu($jour, $moment, $choix['id']);
        return $choix;
    }

    /** Marque le repas comme mangé et retire les ingrédients du stock (selon les couverts) */
    public static function validerRepas($jour, $moment) {
        self::checkDate($jour);
        self::checkMoment($moment);
        $s = self::slot($jour, $moment);
        if ($s['mange']) {
            return;
        }
        $ded = array();
        if ($s['recette']) {
            foreach ($s['lignes'] as $ing) {
                if ($ing['q'] === null || $ing['q'] <= 0) {
                    continue;
                }
                list($besoin, $bu) = self::toBase($ing['q'], $ing['u'] !== '' ? $ing['u'] : 'u');
                foreach (self::stock() as $st) {
                    if ($besoin <= 0.0001) {
                        break;
                    }
                    if (!self::contient($ing['n'], $st['nom']) && !self::contient($st['nom'], $ing['n'])) {
                        continue;
                    }
                    $qStock = floatval($st['quantite']);
                    $dispo = self::versBase($qStock, $st['unite'], $st['nom'], $bu);
                    if ($dispo === null || $dispo <= 0) {
                        continue;
                    }
                    $pris = min($dispo, $besoin);
                    $prisStock = $pris * ($qStock / $dispo);
                    $restant = $qStock - $prisStock;
                    if ($restant <= 0.0001) {
                        DB::Prepare("DELETE FROM repas_stock WHERE id = :id", array('id' => $st['id']), DB::FETCH_TYPE_ROW);
                    } else {
                        DB::Prepare("UPDATE repas_stock SET quantite = :q, maj = NOW() WHERE id = :id", array('q' => round($restant, 3), 'id' => $st['id']), DB::FETCH_TYPE_ROW);
                    }
                    $ded[] = array(
                        'id' => intval($st['id']), 'nom' => $st['nom'], 'unite' => $st['unite'], 'dlc' => $st['dlc'],
                        'lieu' => $st['lieu'], 'prix' => $st['prix'], 'reste' => intval($st['reste']), 'q' => round($prisStock, 3),
                    );
                    $besoin -= $pris;
                }
            }
            if (empty($s['reste'])) {
                DB::Prepare("UPDATE repas_recette SET nb_fait = nb_fait + 1, derniere_date = :j WHERE id = :id", array('j' => $jour, 'id' => $s['recette_id']), DB::FETCH_TYPE_ROW);
            }
        }
        DB::Prepare(
            "INSERT INTO repas_menu (jour, moment, mange, deduction) VALUES (:j, :m, 1, :d)
             ON DUPLICATE KEY UPDATE mange = 1, deduction = VALUES(deduction)",
            array('j' => $jour, 'm' => $moment, 'd' => json_encode($ded, JSON_UNESCAPED_UNICODE)),
            DB::FETCH_TYPE_ROW
        );
    }

    /** Annule « mangé » et remet les ingrédients dans le stock */
    public static function annulerRepas($jour, $moment) {
        self::checkDate($jour);
        self::checkMoment($moment);
        $row = self::menuRow($jour, $moment);
        if ($row === null || intval($row['mange']) != 1) {
            return;
        }
        $ded = json_decode((string) $row['deduction'], true);
        if (is_array($ded)) {
            foreach ($ded as $d) {
                $exist = DB::Prepare("SELECT id FROM repas_stock WHERE id = :id", array('id' => intval($d['id'])), DB::FETCH_TYPE_ROW);
                if (is_array($exist) && count($exist) > 0) {
                    DB::Prepare("UPDATE repas_stock SET quantite = quantite + :q, maj = NOW() WHERE id = :id", array('q' => floatval($d['q']), 'id' => intval($d['id'])), DB::FETCH_TYPE_ROW);
                } else {
                    DB::Prepare(
                        "INSERT INTO repas_stock (nom, quantite, unite, dlc, lieu, prix, reste, maj) VALUES (:nom, :q, :u, :dlc, :lieu, :prix, :reste, NOW())",
                        array('nom' => $d['nom'], 'q' => floatval($d['q']), 'u' => $d['unite'], 'dlc' => $d['dlc'], 'lieu' => $d['lieu'], 'prix' => $d['prix'], 'reste' => intval($d['reste'])),
                        DB::FETCH_TYPE_ROW
                    );
                }
            }
        }
        if (!empty($row['recette_id'])) {
            DB::Prepare("UPDATE repas_recette SET nb_fait = GREATEST(0, nb_fait - 1) WHERE id = :id", array('id' => intval($row['recette_id'])), DB::FETCH_TYPE_ROW);
        }
        DB::Prepare("UPDATE repas_menu SET mange = 0, deduction = NULL WHERE jour = :j AND moment = :m", array('j' => $jour, 'm' => $moment), DB::FETCH_TYPE_ROW);
    }

    /** Pour les tests : efface les menus (une semaine ou tout) et leurs listes de courses. Les repas mangés sont annulés (stock remis). */
    public static function viderMenus($debut = '', $fin = '') {
        $where = '1';
        $p = array();
        if ($debut !== '' && $fin !== '') {
            self::checkDate($debut);
            self::checkDate($fin);
            $where = 'jour BETWEEN :d AND :f';
            $p = array('d' => $debut, 'f' => $fin);
        }
        $mange = DB::Prepare("SELECT jour, moment FROM repas_menu WHERE mange = 1 AND " . $where, $p, DB::FETCH_TYPE_ALL);
        foreach ((is_array($mange) ? $mange : array()) as $m) {
            self::annulerRepas($m['jour'], $m['moment']);
        }
        $n = DB::Prepare("SELECT COUNT(*) AS n FROM repas_menu WHERE " . $where, $p, DB::FETCH_TYPE_ROW);
        DB::Prepare("DELETE FROM repas_menu WHERE " . $where, $p, DB::FETCH_TYPE_ROW);
        if ($debut !== '') {
            DB::Prepare("DELETE FROM repas_course WHERE semaine = :d AND coche = 0", array('d' => $debut), DB::FETCH_TYPE_ROW);
        } else {
            DB::Prepare("DELETE FROM repas_course WHERE coche = 0", array(), DB::FETCH_TYPE_ROW);
        }
        config::save('gen_rapport', '', 'repas');
        return intval($n['n']);
    }

    public static function avisRepas($jour, $moment, $avis) {
        $s = self::slot($jour, $moment);
        if ($s['recette_id'] === null) {
            throw new Exception(__('Pas de recette sur ce repas', __FILE__));
        }
        self::avisRecette($s['recette_id'], $avis);
    }

    /* =====================================================================
     * Semaine de menu : du vendredi soir au vendredi midi suivant
     * ===================================================================== */

    public static function semaine($offset = 0, $recettesById = null) {
        $jours = array(1 => 'Lun.', 2 => 'Mar.', 3 => 'Mer.', 4 => 'Jeu.', 5 => 'Ven.', 6 => 'Sam.', 7 => 'Dim.');
        $today = strtotime(date('Y-m-d') . ' 12:00:00');
        $dow = intval(date('N', $today));
        $diff = $dow >= 5 ? $dow - 5 : $dow + 2;
        $start = strtotime('-' . $diff . ' days', $today);
        if ($offset != 0) {
            $start = strtotime(($offset > 0 ? '+' : '') . (7 * intval($offset)) . ' days', $start);
        }
        $plan = self::getPlan();
        $slots = array();
        $nbOeufs = 0;
        $nbRiches = 0;
        $vides = 0;
        $compte = array();
        $alertes = array();
        $cout = 0;
        for ($i = 0; $i <= 7; $i++) {
            $ts = strtotime('+' . $i . ' days', $start);
            $jour = date('Y-m-d', $ts);
            $moments = $i == 0 ? array('soir') : ($i == 7 ? array('midi') : array('midi', 'soir'));
            foreach ($moments as $m) {
                $s = self::slot($jour, $m, $recettesById);
                $s['nutri'] = self::nutriSlot($s, $plan);
                $s['label'] = $jours[intval(date('N', $ts))] . ' ' . date('d/m', $ts);
                $s['passe'] = $jour < date('Y-m-d');
                $r = $s['recette'];
                if ($r) {
                    if ($r['proteine'] == 'oeufs') {
                        $nbOeufs++;
                    }
                    if ($r['riche']) {
                        if ($m == 'midi') {
                            $nbRiches++;
                        } else {
                            $alertes[] = $s['label'] . ' soir : ' . $r['nom'] . ' (protéine riche, midi uniquement)';
                        }
                    }
                    foreach ($r['alertes'] as $a) {
                        $alertes[] = $s['label'] . ' ' . $m . ' : ' . $r['nom'] . ' — ' . $a;
                    }
                    if (empty($s['reste'])) {
                        $compte[$r['nom']] = ($compte[$r['nom']] ?? 0) + 1;
                    }
                } elseif ($s['texte'] === '') {
                    $vides++;
                }
                $slots[] = $s;
            }
        }
        $maxO = intval($plan['regles']['max_oeufs']);
        $maxR = intval($plan['regles']['max_riches_midi']);
        if ($nbOeufs > $maxO) {
            $alertes[] = 'Œufs : ' . $nbOeufs . ' repas (maximum ' . $maxO . ')';
        }
        if ($nbRiches > $maxR) {
            $alertes[] = 'Protéines riches le midi : ' . $nbRiches . ' (maximum ' . $maxR . ')';
        }
        foreach ($compte as $nom => $n) {
            if ($n > 2) {
                $alertes[] = $nom . ' : ' . $n . ' fois dans la semaine';
            }
        }
        // valeurs nutritionnelles par jour (collations comprises) et moyenne des jours complets
        $parJour = array();
        foreach ($slots as $s) {
            $parJour[$s['jour']][$s['moment']] = $s['nutri'];
        }
        $nJours = array();
        $somme = 0;
        $complets = 0;
        foreach ($parJour as $jour => $ms) {
            $t = repasNutri::jour($ms['midi'] ?? null, $ms['soir'] ?? null, $plan);
            if ($t === null) {
                continue;
            }
            $t['complet'] = (isset($ms['midi']) && $ms['midi'] !== null && isset($ms['soir']) && $ms['soir'] !== null) ? 1 : 0;
            $nJours[$jour] = $t;
            if ($t['complet']) {
                $somme += $t['kcal'];
                $complets++;
            }
        }
        return array(
            'nutri' => array('jours' => $nJours, 'moyenne_kcal' => $complets ? intval(round($somme / $complets)) : null, 'jours_complets' => $complets),
            'debut' => date('Y-m-d', $start),
            'fin' => date('Y-m-d', strtotime('+7 days', $start)),
            'offset' => intval($offset),
            'slots' => $slots,
            'vides' => $vides,
            'oeufs' => $nbOeufs,
            'riches' => $nbRiches,
            'alertes' => $alertes,
        );
    }

    /** Midi et soir d'une date, avec les valeurs nutritionnelles du repas et de la journée */
    public static function jourNutri($j, $byId) {
        $plan = self::getPlan();
        $out = array('date' => $j);
        foreach (array('midi', 'soir') as $m) {
            $out[$m] = self::slot($j, $m, $byId);
            $out[$m]['nutri'] = self::nutriSlot($out[$m], $plan);
        }
        try {
            $out['nutri'] = repasNutri::jour($out['midi']['nutri'], $out['soir']['nutri'], $plan);
        } catch (Exception $e) {
            $out['nutri'] = null;
        }
        return $out;
    }

    /** Valeurs nutritionnelles d'un repas pour une portion adulte (null sans recette) ; jamais bloquant */
    public static function nutriSlot($s, $plan = null) {
        try {
            return repasNutri::repas($s, $plan);
        } catch (Exception $e) {
            return null;
        }
    }

    /* =====================================================================
     * Données complètes pour le panneau
     * ===================================================================== */

    public static function etatClaude() {
        list($ok, $raison) = repasClaude::etat();
        return array('ok' => $ok ? 1 : 0, 'raison' => $raison, 'nom' => repasClaude::nom());
    }

    public static function getAll($offset = 0) {
        $recettes = self::recettes();
        $byId = array();
        foreach ($recettes as $r) {
            $byId[$r['id']] = $r;
        }
        $j = date('Y-m-d');
        $d = date('Y-m-d', strtotime('+1 day'));
        return array(
            'plan' => self::getPlan(),
            'prefs' => self::getPrefs(),
            'gouts' => self::gouts(),
            'stock' => self::stock(),
            'surplus' => repasCourses::surplus(),
            'conditionnements' => repasCourses::conditionnements(),
            'recettes' => $recettes,
            'proteines' => self::$_proteines,
            'types' => repasAssemblage::$_types,
            'memoire' => repasMemoire::notes(),
            'familles' => repasAssemblage::$_familles,
            'riches' => self::$_riches,
            'enfantCoef' => self::coefEnfant(),
            'gamelleMax' => max(1, min(3, intval(config::byKey('gamelle_max', 'repas', 2)))),
            'feries' => array_merge(self::feries(date('Y')), self::feries(intval(date('Y')) + 1)),
            'faitChaud' => self::faitChaud() ? 1 : 0,
            'aujourdhui' => $j,
            'jour' => self::jourNutri($j, $byId),
            'demain' => self::jourNutri($d, $byId),
            'semaine' => $sem = self::semaine($offset, $byId),
            'courses' => repasCourses::liste($sem['debut']),
            'claude' => self::etatClaude(),
            'courses_ia' => (function () { $c = config::byKey('courses_ia', 'repas', ''); return is_array($c) ? $c : json_decode((string) $c, true); })(),
            'courses_alias' => repasCourses::alias(),
            'taches_ia' => repasClaude::tachesEnCours(),
            'sauces_liees' => array_map(function ($l) { return $l['sauce']; }, repasClaude::saucesLiees()),
            'verifications' => repasClaude::verifications(),
            'propositions_nuit' => repasClaude::propositionsNuit(),
            'menu_ia' => repasClaude::menuIA(),
            'gen' => repasGen::etat($recettes),
        );
    }

    /**
     * v11.6 : données légères pour la tuile « Repas » du plugin Tuiles (tablette) :
     * semaine (avec la recette de chaque repas), journée, collations, liste de courses, plats au choix.
     */
    public static function donneesTuile() {
        $recettes = self::recettes();
        $byId = array();
        foreach ($recettes as $r) {
            $byId[$r['id']] = $r;
        }
        $plan = self::getPlan();
        $sem = self::semaine(0, $byId);
        $slots = array();
        foreach ($sem['slots'] as $s) {
            $r = $s['recette'];
            $slots[] = array(
                'jour' => $s['jour'], 'moment' => $s['moment'], 'label' => $s['label'], 'passe' => $s['passe'] ? 1 : 0,
                'nom' => $r ? (string) ($r['nom_adapte'] ?? $r['nom']) : ($s['texte'] !== '' ? $s['texte'] : ''),
                'recette_id' => $s['recette_id'], 'mange' => intval($s['mange']), 'reste' => intval($s['reste']),
                'pour_demain' => intval($s['pour_demain']), 'source_jour' => $s['source_jour'], 'enfant' => $s['enfant'] ? 1 : 0,
                'couverts' => $s['couverts'], 'nutri' => $s['nutri'] ? array_intersect_key($s['nutri'], array_flip(array('kcal', 'proteines', 'glucides', 'lipides', 'fibres'))) : null,
                'lignes' => $s['lignes'],
                'etapes' => $r ? (string) ((($r['etapes_adaptees'] ?? '') !== '') ? $r['etapes_adaptees'] : $r['etapes']) : '',
                'temps' => $r && $r['temps'] !== null ? intval($r['temps']) : null,
                'avis' => $r ? intval($r['avis']) : 0,
                'plaisir' => $r && !empty($r['plaisir']) ? 1 : 0,
                // v12.7 : entrée et dessert (« En plus » du plan : fruit le midi, laitage le soir) pour la tuile
                'entree' => $s['entree'] ? (string) ($s['entree']['nom_adapte'] ?? $s['entree']['nom']) : '',
                'entree_id' => $s['entree'] ? intval($s['entree']['id']) : null,
                'entree_prevue' => intval($s['entree_prevue']),
                'entree_etapes' => $s['entree'] ? (string) ((($s['entree']['etapes_adaptees'] ?? '') !== '') ? $s['entree']['etapes_adaptees'] : $s['entree']['etapes']) : '',
                'dessert' => $r ? trim((string) ($plan[$s['moment']]['extra'] ?? '')) : '',
            );
        }
        $j = date('Y-m-d');
        $jour = self::jourNutri($j, $byId);
        $coll = array();
        foreach (array('collation_matin' => 'Collation', 'collation_am' => 'Goûter') as $k => $lb) {
            $txt = trim((string) ($plan[$k] ?? ''));
            $kc = null;
            try {
                $kc = $txt !== '' ? repasNutri::lignes(repasNutri::lignesTexte($txt))['kcal'] : null;
            } catch (Exception $e) {
            }
            $coll[] = array('cle' => $k, 'label' => $lb, 'texte' => $txt, 'kcal' => $kc);
        }
        // plats au choix : les recettes valides, avec ce qu'il faut pour les filtrer comme le panneau
        $choix = array();
        foreach ($recettes as $r) {
            if (($r['statut'] ?? '') !== 'valide' || intval($r['avis']) < 0) {
                continue;
            }
            $choix[] = array(
                'id' => intval($r['id']), 'nom' => (string) ($r['nom_adapte'] ?? $r['nom']), 'moment' => $r['moment'], 'proteine' => $r['proteine'],
                'type' => $r['type'] ?? 'plat', 'avis' => intval($r['avis']), 'alertes' => count($r['alertes'] ?? array()),
                'ecarts_midi' => count($r['ecarts_midi'] ?? array()), 'ecarts_soir' => count($r['ecarts_soir'] ?? array()), 'froid' => !empty($r['froid']) ? 1 : 0,
            );
        }
        $courses = repasCourses::liste($sem['debut']);
        return array(
            'aujourdhui' => $j,
            'semaine' => array(
                'debut' => $sem['debut'], 'fin' => $sem['fin'], 'slots' => $slots, 'moyenne_kcal' => $sem['nutri']['moyenne_kcal'],
                'oeufs' => $sem['oeufs'], 'riches' => $sem['riches'], 'max_oeufs' => intval($plan['regles']['max_oeufs']),
                'max_riches' => intval($plan['regles']['max_riches_midi']), 'alertes' => $sem['alertes'],
            ),
            'jour' => array('date' => $j, 'nutri' => $jour['nutri'] ? array_intersect_key($jour['nutri'], array_flip(array('kcal', 'proteines', 'glucides', 'lipides', 'fibres'))) : null, 'collations' => $coll),
            'courses' => array('items' => $courses['items'], 'restants' => $courses['restants']),
            'choix' => $choix,
            'riches' => self::$_riches,
            'faitChaud' => self::faitChaud() ? 1 : 0,
            'feries' => array_merge(self::feries(date('Y')), self::feries(intval(date('Y')) + 1)),
        );
    }

    /* =====================================================================
     * Commandes Jeedom
     * ===================================================================== */

    public static function cronHourly() {
        self::verifierBase();
        try {
            repasGen::cron();
        } catch (Exception $e) {
            log::add('repas', 'error', 'cron : ' . $e->getMessage());
        }
        try {
            repasClaude::cronNuit();
        } catch (Exception $e) {
            log::add('repas', 'warning', 'Propositions de la nuit : ' . $e->getMessage());
        }
        try {
            repasGen::adapterAgenda(); // chaque heure : le menu suit les changements de l'agenda
        } catch (Exception $e) {
            log::add('repas', 'warning', 'Adaptation à l\'agenda : ' . $e->getMessage());
        }
        self::refreshInfos();
    }

    public static function cronDaily() {
        self::verifierBase();
    }

    public static function commandes() {
        return array(
            'collation_matin' => array('Collation matin', 'info', 'string'),
            'collation_am' => array('Collation après-midi', 'info', 'string'),
            'repas_midi' => array('Repas midi', 'info', 'string'),
            'repas_soir' => array('Repas soir', 'info', 'string'),
            'demain_midi' => array('Demain midi', 'info', 'string'),
            'demain_soir' => array('Demain soir', 'info', 'string'),
            'midi_mange' => array('Midi mangé', 'info', 'binary'),
            'soir_mange' => array('Soir mangé', 'info', 'binary'),
            'couverts_midi' => array('Couverts midi', 'info', 'numeric'),
            'couverts_soir' => array('Couverts soir', 'info', 'numeric'),
            'enfant_present' => array('Enfant présent ce soir', 'info', 'binary'),
            'nb_a_finir' => array('Produits à finir', 'info', 'numeric'),
            'liste_a_finir' => array('Liste produits à finir', 'info', 'string'),
            'nb_favoris' => array('Nombre de favoris', 'info', 'numeric'),
            'recette_hasard' => array('Recette aimée au hasard', 'info', 'string'),
            'valider_midi' => array('Valider midi', 'action', 'other'),
            'valider_soir' => array('Valider soir', 'action', 'other'),
            'annuler_midi' => array('Annuler midi', 'action', 'other'),
            'annuler_soir' => array('Annuler soir', 'action', 'other'),
            'changer_midi' => array('Changer midi', 'action', 'other'),
            'changer_soir' => array('Changer soir', 'action', 'other'),
            'choisir_midi' => array('Choix du plat midi', 'action', 'select'),
            'choisir_soir' => array('Choix du plat soir', 'action', 'select'),
            'liker_midi' => array('Liker midi', 'action', 'other'),
            'liker_soir' => array('Liker soir', 'action', 'other'),
            'refresh' => array('Rafraîchir', 'action', 'other'),
            'gamelle_demain' => array('Gamelle à préparer ce soir', 'info', 'string'),
            'courses_restantes' => array('Courses restantes', 'info', 'numeric'),
            'liste_courses' => array('Liste de courses', 'info', 'string'),
            'etat_generation' => array('État de la génération', 'info', 'string'),
            'rapport' => array('Rapport de la semaine', 'info', 'string'),
            'generer_semaine' => array('Générer la semaine', 'action', 'other'),
            'generer_courses' => array('Générer la liste de courses', 'action', 'other'),
            'kcal_midi' => array('Calories midi', 'info', 'numeric'),
            'kcal_soir' => array('Calories soir', 'info', 'numeric'),
            'kcal_jour' => array('Calories de la journée', 'info', 'numeric'),
            'nutri_jour' => array('Apports de la journée', 'info', 'string'),
            // pour les tuiles (plugin « tuiles », widgets…)
            'prochain_repas' => array('Prochain repas', 'info', 'string'),
            'prochain_moment' => array('Prochain repas : moment', 'info', 'string'),
            'prochain_ingredients' => array('Prochain repas : ingrédients', 'info', 'string'),
            'prochain_kcal' => array('Prochain repas : calories', 'info', 'numeric'),
            'ingredients_midi' => array('Ingrédients midi', 'info', 'string'),
            'ingredients_soir' => array('Ingrédients soir', 'info', 'string'),
            'etapes_midi' => array('Préparation midi', 'info', 'string'),
            'etapes_soir' => array('Préparation soir', 'info', 'string'),
            'proteines_jour' => array('Protéines de la journée', 'info', 'numeric'),
            'glucides_jour' => array('Glucides de la journée', 'info', 'numeric'),
            'lipides_jour' => array('Lipides de la journée', 'info', 'numeric'),
            'fibres_jour' => array('Fibres de la journée', 'info', 'numeric'),
            'kcal_semaine' => array('Calories moyennes par jour (semaine)', 'info', 'numeric'),
            'menu_semaine' => array('Menu de la semaine', 'info', 'string'),
        );
    }

    public function postSave() {
        $order = 0;
        $liens = array('valider_midi' => 'midi_mange', 'annuler_midi' => 'midi_mange', 'valider_soir' => 'soir_mange', 'annuler_soir' => 'soir_mange');
        foreach (self::commandes() as $logical => $d) {
            $cmd = $this->getCmd(null, $logical);
            if (!is_object($cmd)) {
                $cmd = new repasCmd();
                $cmd->setLogicalId($logical);
                $cmd->setEqLogic_id($this->getId());
                $cmd->setName(__($d[0], __FILE__));
                $cmd->setType($d[1]);
                $cmd->setSubType($d[2]);
                $cmd->setOrder($order);
                if (strpos($logical, 'kcal_') === 0 || $logical === 'prochain_kcal') {
                    $cmd->setUnite('kcal');
                } elseif (preg_match('/^(proteines|glucides|lipides|fibres)_jour$/', $logical)) {
                    $cmd->setUnite('g');
                }
                $cmd->setIsVisible(in_array($logical, array('collation_matin', 'collation_am', 'repas_midi', 'repas_soir', 'valider_midi', 'valider_soir', 'refresh'), true) ? 1 : 0);
                $cmd->save();
            }
            $order++;
        }
        foreach ($liens as $action => $info) {
            $a = $this->getCmd(null, $action);
            $i = $this->getCmd(null, $info);
            if (is_object($a) && is_object($i) && $a->getValue() != $i->getId()) {
                $a->setValue($i->getId());
                $a->save();
            }
        }
        self::refreshInfos();
    }

    /** « 170 g riz basmati (cru), 150 g blanc de poulet, 1 c. à soupe huile d'olive » */
    public static function lignesTexteCmd($lignes) {
        $out = array();
        foreach ((array) $lignes as $l) {
            $q = $l['q'] !== null ? rtrim(rtrim(number_format(floatval($l['q']), 1, ',', ''), '0'), ',') . (($l['u'] !== '' && $l['u'] !== 'u') ? ' ' . $l['u'] : '') . ' ' : '';
            $etat = !empty($l['etat']) ? ' (' . $l['etat'] . ')' : '';
            $out[] = trim($q . $l['n'] . $etat) . (!empty($l['entree']) ? ' (entrée)' : '');
        }
        return count($out) ? implode(', ', $out) : '';
    }

    /** « Lun : midi X / soir Y | Mar : … » */
    public static function menuSemaineTexte($sem) {
        $noms = array(1 => 'Lun', 2 => 'Mar', 3 => 'Mer', 4 => 'Jeu', 5 => 'Ven', 6 => 'Sam', 7 => 'Dim');
        $parJour = array();
        foreach ((array) ($sem['slots'] ?? array()) as $sl) {
            $parJour[$sl['jour']][] = $sl['moment'] . ' ' . self::slotNom($sl);
        }
        $out = array();
        foreach ($parJour as $jour => $p) {
            $out[] = $noms[intval(date('N', strtotime($jour)))] . ' : ' . implode(' / ', $p);
        }
        return implode(' | ', $out);
    }

    public static function refreshInfos() {
        $eq = self::getEq();
        if (!is_object($eq) || $eq->getIsEnable() != 1) {
            return;
        }
        try {
            $plan = self::getPlan();
            $recettes = self::recettes();
            $byId = array();
            foreach ($recettes as $r) {
                $byId[$r['id']] = $r;
            }
            $j = date('Y-m-d');
            $d = date('Y-m-d', strtotime('+1 day'));
            $eq->checkAndUpdateCmd('collation_matin', $plan['collation_matin']);
            $eq->checkAndUpdateCmd('collation_am', $plan['collation_am']);
            $jn = self::jourNutri($j, $byId);
            $eq->checkAndUpdateCmd('kcal_midi', $jn['midi']['nutri'] ? $jn['midi']['nutri']['kcal'] : 0);
            $eq->checkAndUpdateCmd('kcal_soir', $jn['soir']['nutri'] ? $jn['soir']['nutri']['kcal'] : 0);
            $eq->checkAndUpdateCmd('kcal_jour', $jn['nutri'] ? $jn['nutri']['kcal'] : 0);
            $eq->checkAndUpdateCmd('nutri_jour', $jn['nutri'] ? repasNutri::texte($jn['nutri']) : 'Aucun repas prévu');
            foreach (array('proteines', 'glucides', 'lipides', 'fibres') as $k) {
                $eq->checkAndUpdateCmd($k . '_jour', $jn['nutri'] ? round($jn['nutri'][$k]) : 0);
            }
            foreach (array('midi', 'soir') as $m) {
                $s = self::slot($j, $m, $byId);
                $eq->checkAndUpdateCmd('repas_' . $m, self::slotNom($s));
                $eq->checkAndUpdateCmd($m . '_mange', $s['mange']);
                $eq->checkAndUpdateCmd('couverts_' . $m, $s['couverts']);
                $eq->checkAndUpdateCmd('demain_' . $m, self::slotNom(self::slot($d, $m, $byId)));
                $eq->checkAndUpdateCmd('ingredients_' . $m, self::lignesTexteCmd($s['lignes']));
                $etapes = $s['recette'] ? trim((string) ($s['recette']['etapes_adaptees'] ?? $s['recette']['etapes'] ?? '')) : '';
                if ($s['entree']) {
                    $etapes = 'Entrée — ' . $s['entree']['nom'] . ' : ' . trim((string) ($s['entree']['etapes_adaptees'] ?? $s['entree']['etapes'] ?? '')) . "\n\n" . $etapes;
                }
                $eq->checkAndUpdateCmd('etapes_' . $m, $etapes);

                $list = array();
                foreach (self::recettesCompatibles($m, $recettes, true, $j) as $r) {
                    $list[] = intval($r['id']) . '|' . str_replace(array('|', ';'), ' ', $r['nom']);
                }
                $cmd = $eq->getCmd(null, 'choisir_' . $m);
                if (is_object($cmd) && $cmd->getConfiguration('listValue') != implode(';', $list)) {
                    $cmd->setConfiguration('listValue', implode(';', $list));
                    $cmd->save();
                }
            }
            $eq->checkAndUpdateCmd('enfant_present', self::enfantPresent($j, 'soir') ? 1 : 0);
            $ce = self::slot($j, 'soir', $byId);
            $eq->checkAndUpdateCmd('gamelle_demain', ($ce['pour_demain'] > 0 && $ce['recette']) ? $ce['recette']['nom'] . ' : ' . $ce['pour_demain'] . ' portion(s) de plus pour les gamelles' : 'Pas de gamelle');
            $af = self::aFinir(2);
            $noms = array();
            foreach ($af as $p) {
                $noms[] = $p['nom'];
            }
            $eq->checkAndUpdateCmd('nb_a_finir', count($af));
            $eq->checkAndUpdateCmd('liste_a_finir', count($noms) ? implode(', ', $noms) : 'Rien à finir');
            $favs = array();
            foreach ($recettes as $r) {
                if (intval($r['avis']) == 1) {
                    $favs[] = $r['nom'];
                }
            }
            $eq->checkAndUpdateCmd('nb_favoris', count($favs));
            $eq->checkAndUpdateCmd('recette_hasard', count($favs) ? $favs[array_rand($favs)] : 'Aucune recette aimée');

            // prochain repas : midi jusqu'à 14 h, soir jusqu'à 21 h, puis demain midi
            $h = intval(date('G'));
            list($pj, $pm, $pl) = $h < 14 ? array($j, 'midi', 'Ce midi') : ($h < 21 ? array($j, 'soir', 'Ce soir') : array($d, 'midi', 'Demain midi'));
            $ps = self::slot($pj, $pm, $byId);
            $eq->checkAndUpdateCmd('prochain_moment', $pl);
            $eq->checkAndUpdateCmd('prochain_repas', self::slotNom($ps));
            $eq->checkAndUpdateCmd('prochain_ingredients', self::lignesTexteCmd($ps['lignes']));
            $pn = self::jourNutri($pj, $byId);
            $eq->checkAndUpdateCmd('prochain_kcal', $pn[$pm]['nutri'] ? $pn[$pm]['nutri']['kcal'] : 0);

            $sem = self::semaine(0, $byId);
            $eq->checkAndUpdateCmd('kcal_semaine', isset($sem['nutri']['moyenne_kcal']) ? intval($sem['nutri']['moyenne_kcal']) : 0);
            $eq->checkAndUpdateCmd('menu_semaine', self::menuSemaineTexte($sem));
            $courses = repasCourses::liste($sem['debut']);
            $eq->checkAndUpdateCmd('courses_restantes', $courses['restants']);
            $eq->checkAndUpdateCmd('liste_courses', repasCourses::texte($courses));
            $gen = repasGen::etat();
            $eq->checkAndUpdateCmd('etat_generation', $gen['etat']);
            $eq->checkAndUpdateCmd('rapport', $gen['rapport']);
        } catch (Exception $e) {
            log::add('repas', 'error', 'refreshInfos : ' . $e->getMessage());
        }
    }
}

class repasCmd extends cmd {

    public function dontRemoveCmd() {
        return true;
    }

    public function execute($_options = array()) {
        if ($this->getType() != 'action') {
            return;
        }
        $j = date('Y-m-d');
        $l = $this->getLogicalId();
        $m = (substr($l, -4) == 'midi') ? 'midi' : 'soir';
        switch ($l) {
            case 'valider_midi':
            case 'valider_soir':
                repas::validerRepas($j, $m);
                break;
            case 'annuler_midi':
            case 'annuler_soir':
                repas::annulerRepas($j, $m);
                break;
            case 'changer_midi':
            case 'changer_soir':
                repas::changerRepas($j, $m);
                break;
            case 'choisir_midi':
            case 'choisir_soir':
                if (isset($_options['select']) && intval($_options['select']) > 0) {
                    repas::setMenu($j, $m, intval($_options['select']));
                }
                break;
            case 'liker_midi':
            case 'liker_soir':
                repas::avisRepas($j, $m, 1);
                break;
            case 'generer_semaine':
                repasGen::genererSemaine(0, false);
                break;
            case 'generer_courses':
                repasCourses::generer(repas::semaine(0)['debut']);
                break;
        }
        repas::refreshInfos();
    }
}
