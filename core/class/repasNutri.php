<?php
/* Plugin « repas » — valeurs nutritionnelles des repas (kcal, protéines, glucides, lipides, fibres)
 * Données : Anses. 2020. Table de composition nutritionnelle Ciqual pour le calcul des apports nutritionnels CALNUT ;
 *           Anses. 2025. Table de composition nutritionnelle des aliments Ciqual. https://ciqual.anses.fr/ */

class repasNutri {

    private static $_table = null;
    private static $_index = null;
    private static $_memo = array();

    /** Ingrédients courants -> code Ciqual ; tableau [cru, cuit] quand l'état compte */
    private static $_alias = array(
        // féculents
        'riz basmati complet' => array('9102', '9103'), 'riz complet' => array('9102', '9103'), 'riz basmati' => array('9100', '9125'),
        'riz' => array('9100', '9104'),
        'pate complete' => array('9870', '9871'), 'pates complete' => array('9870', '9871'), 'version complete' => array('9870', '9871'),
        'spaghetti complet' => array('9870', '9871'), 'penne complete' => array('9870', '9871'), 'tagliatelle complete' => array('9870', '9871'),
        'fusilli complet' => array('9870', '9871'), 'macaroni complet' => array('9870', '9871'), 'semoule complete' => array('9681', '9685'),
        'pate de curry' => '11005', 'pate d arachide' => '15202',
        'pate' => array('9810', '9811'), 'spaghetti' => array('9810', '9811'), 'tagliatelle' => array('9810', '9811'), 'penne' => array('9810', '9811'),
        'fusilli' => array('9810', '9811'), 'coquillette' => array('9810', '9811'), 'macaroni' => array('9810', '9811'), 'farfalle' => array('9810', '9811'),
        'linguine' => array('9810', '9811'), 'lasagne' => array('9810', '9811'), 'orzo' => array('9810', '9811'), 'conchiglion' => array('9810', '9811'),
        'cannelloni' => array('9810', '9811'),
        'semoule' => array('9681', '9683'), 'couscous' => array('9681', '9683'), 'boulgour' => array('9690', '9691'), 'quinoa' => array('9340', '9341'),
        'ebly' => array('9081', '9081'), 'ble' => array('9081', '9081'), 'polenta' => array('9614', '9615'),
        'vermicelle de riz' => array('9900', '9901'), 'nouille de riz' => array('9900', '9901'), 'nouille' => array('9810', '9086'), 'soba' => array('9380', '9086'), 'nouille de sarrasin' => array('9380', '9086'),
        'lentille' => array('20359', '20360'), 'pois chiche' => array('20516', '20507'), 'haricot rouge' => array('20525', '20503'),
        'haricot blanc' => array('20501', '20502'), 'flageolet' => array('20501', '20502'), 'petit poi' => array('20072', '20037'),
        'pomme de terre' => array('4008', '4003'), 'grenaille' => array('4008', '4003'), 'patate douce' => array('4101', '4102'),
        'gnocchi' => '25579', 'mais' => '20066',
        'pain de mie complet' => '7111', 'pain de mie' => '7200', 'pain burger complet' => '7262', 'pain hamburger complet' => '7262',
        'pain burger' => '7259', 'pain hamburger' => '7259', 'bun' => '7259', 'pain complet' => '7110', 'pain de campagne' => '7100', 'pain aux cereale' => '7255', 'pain' => '7001', 'baguette' => '7001',
        'tortilla' => '7815', 'wrap' => '7815', 'galette de ble' => '7815', 'pate a pizza' => '37001', 'pate feuilletee' => '23420',
        'pate brisee' => '23410', 'farine' => '9436', 'maizena' => '9510', 'fecule' => '9510',
        // protéines
        'blanc de poulet' => array('36017', '36018'), 'filet de poulet' => array('36017', '36018'), 'escalope de poulet' => array('36017', '36018'),
        'aiguillette de poulet' => array('36017', '36018'), 'cuisse de poulet' => array('36024', '36006'), 'haut de cuisse' => array('36019', '36006'), 'haut de cuisse de poulet' => array('36019', '36006'),
        'poulet' => array('36003', '36018'), 'dinde' => array('36304', '36306'), 'veau' => array('6520', '6520'),
        'filet mignon' => array('28204', '28203'), 'porc' => array('28204', '28203'),
        'steak hache 5' => array('6250', '6251'), 'steak hache' => array('6252', '6253'), 'boeuf hache' => array('6252', '6253'), 'viande hachee' => array('6252', '6253'),
        'boeuf' => array('6111', '6211'), 'bavette' => array('6211', '6211'), 'rumsteck' => array('6206', '6207'), 'steak' => array('6206', '6207'), 'canard' => array('36201', '36202'), 'agneau' => array('21524', '21524'),
        'jambon cru' => '28800', 'jambon sec' => '28802', 'jambon' => '28913', 'bacon' => '28727', 'poitrine fumee' => '28720', 'poitrine' => '28720', 'lardon' => array('28501', '28504'), 'chorizo' => '30315', 'merguez' => '30151', 'saucisse de volaille' => '30130', 'chipolata' => array('30115', '30005'), 'saucisse' => '30780',
        'paupiette de veau' => '25125', 'paupiette' => '25126',
        'oeuf' => '22000', 'blanc d oeuf' => '22001',
        'cabillaud' => array('26043', '25997'), 'colin' => array('26129', '26192'), 'lieu' => array('26134', '26015'), 'merlu' => array('26044', '26120'),
        'poisson blanc' => array('26249', '26249'), 'saumon fume' => '26037', 'saumon' => array('26036', '25996'), 'truite' => array('27008', '27015'),
        'thon' => '26039', 'sardine' => '26034', 'maquereau' => '26123', 'crevette' => array('10021', '10007'), 'gambas' => array('10021', '10007'),
        'moule' => array('10014', '10013'), 'saint jacque' => array('10045', '10004'), 'surimi' => '26046', 'tofu' => '20904',
        // laitiers et matières grasses
        'fromage blanc 0' => '19644', 'fromage blanc' => '19646', 'petit suisse' => '19663', 'carre frai' => '19663', 'skyr' => '19644',
        'yaourt' => '19594', 'laitage' => '19594', 'lait de coco' => '18041', 'lait ecreme' => '19050', 'lait' => '19033',
        'creme fraiche legere' => '19431', 'creme legere' => '19431', 'creme fraiche' => '19410', 'creme' => '19431',
        'emmental' => '12118', 'fromage rape' => '12775', 'parmesan' => '12120', 'mozzarella' => '19590', 'feta' => '12066', 'chevre' => '12812',
        'ricotta' => '19585', 'boursin' => '12070', 'fromage frais' => '19666', 'labneh' => '19860', 'yaourt grec' => '19860',
        'yaourt a la grecque' => '19860', 'comte' => '12110', 'gruyere' => '12114', 'fromage' => '12999',
        'beurre leger' => '16415', 'beurre' => '16400', 'huile' => '17270', 'avocat' => '13004', 'olive' => '13184',
        'amande' => '15000', 'noix de cajou' => '15055', 'noix de coco' => '15007', 'noix' => '15005', 'noisette' => '15004', 'sesame' => '15010', 'huile de sesame' => '17270',
        'mayonnaise allegee' => '11079', 'mayonnaise' => '11054',
        // légumes
        'courgette' => array('20020', '20021'), 'carotte' => array('20009', '20008'), 'haricot vert' => array('20061', '20030'),
        'brocoli' => array('20057', '20006'), 'epinard' => '20083', 'poireau' => array('20039', '20040'), 'champignon' => array('20056', '20102'),
        'tomate cerise' => '20172', 'concentre de tomate' => '20068', 'coulis de tomate' => '20260', 'passata' => '20260', 'pulpe de tomate' => '20048',
        'tomate pelee' => '20048', 'tomate' => '20047', 'poivron jaune' => array('20168', '20328'), 'poivron' => array('20087', '20088'), 'aubergine' => array('20053', '20002'),
        'chou fleur' => array('20016', '20017'), 'chou rouge' => array('20014', '20355'), 'chou' => array('20116', '20308'), 'oignon' => array('20034', '20035'), 'echalote' => array('20097', '20255'),
        'ail' => '11000', 'concombre' => '20019', 'salade' => '20031', 'laitue' => '20031', 'mache' => '20099', 'roquette' => '20217',
        'endive' => '20026', 'celeri branche' => array('20023', '20024'), 'fenouil' => array('20028', '20356'), 'navet' => array('20064', '20033'), 'celeri' => array('20055', '20025'),
        'betterave' => '20003', 'radis' => '20045', 'asperge' => array('20073', '20001'), 'artichaut' => array('20052', '20000'),
        'panais' => array('20181', '20133'), 'potiron' => array('20128', '20292'), 'butternut' => array('20128', '20141'), 'courge' => array('20128', '20292'),
        'ratatouille' => '25018', 'soupe' => '25903', 'legume' => '20101', 'sauce tomate' => '25525',
        // fruits et divers
        'fruit de saison' => '13999', 'fruit' => '13999', 'banane' => '13005', 'pomme' => '13039', 'poire' => '13037', 'orange' => '13034',
        'clementine' => '13024', 'mandarine' => '13024', 'kiwi' => '13021', 'compote' => '13153', 'citron' => '13009',
        'moutarde' => '11013', 'sauce soja' => '11104', 'vinaigre balsamique' => '11091', 'vinaigre de vin rouge' => '11220', 'vinaigre de vin blanc' => '11018', 'vinaigre de cidre' => '11090', 'vinaigre' => '11018', 'miel' => '31008', 'sucre' => '31016',
        'curry' => '11005', 'curcuma' => '11005', 'epice' => '11005', 'paprika' => '11049', 'cumin' => '11042', 'gingembre' => array('11074', '11074'),
        'gingembre en poudre' => '11006', 'cannelle' => '11005', 'muscade' => '11005', 'garam masala' => '11005', 'ras el hanout' => '11005', 'colombo' => '11005',
        'piment' => '11088', 'herbe de provence' => '11005', 'thym' => '11005', 'romarin' => '11005', 'origan' => '11035', 'poivre' => '11015', 'sel' => '11058', 'vin blanc' => '5215', 'vin rouge' => '5215',
        'corn flake' => '32014', 'chapelure' => '7500',
        'bouillon' => '25948', 'fond de' => '25948', 'fumet' => '25948',
    );

    /** Mots qui ne servent pas à reconnaître un aliment */
    private static $_vides = array('de', 'du', 'des', 'la', 'le', 'les', 'l', 'd', 'a', 'au', 'aux', 'en', 'et', 'ou', 'un', 'une', 'avec', 'sans', 'pour',
        'frai', 'fraiche', 'bio', 'gro', 'grosse', 'petite', 'moyen', 'moyenne', 'beau', 'belle', 'bel', 'bon', 'bonne', 'version', 'environ',
        'coupe', 'coupee', 'emince', 'eminces', 'emincee', 'hache', 'hachee', 'rape', 'rapee', 'tranche', 'cube', 'des', 'morceau', 'lamelle', 'rondelle',
        'facultatif', 'gout', 'selon', 'nature', 'surgele', 'surgelee', 'boite', 'conserve', 'filet', 'pave', 'dos', 'escalope', 'piece');

    private static function table() {
        if (self::$_table === null) {
            $d = json_decode((string) @file_get_contents(__DIR__ . '/../data/nutrition.json'), true);
            self::$_table = is_array($d) ? $d['aliments'] : array();
        }
        return self::$_table;
    }

    private static function mots($s) {
        return array_values(array_filter(explode(' ', repas::singulier(repas::norm($s))), function ($m) {
            return $m !== '';
        }));
    }

    /** Index de la table : mots du nom principal (avant la virgule) et du reste */
    private static function index() {
        if (self::$_index === null) {
            self::$_index = array();
            foreach (self::table() as $code => $a) {
                $p = explode(',', $a[0], 2);
                self::$_index[$code] = array(self::mots($p[0]), self::mots($p[1] ?? ''), repas::norm($a[0]));
            }
        }
        return self::$_index;
    }

    /** État voulu pour un ingrédient : 'cuit', 'cru' ou null */
    public static function etat($nom) {
        if (preg_match('/\b(cuit|cuite|cuits|cuites|bouilli|vapeur|grille|grillee|roti|rotie|poele|poelee|precuit)\b/', repas::norm($nom))) {
            return 'cuit';
        }
        if (preg_match('/\b(cru|crue|crus|crues)\b/', repas::norm($nom))) {
            return 'cru';
        }
        $c = repas::categorieIngredient($nom);
        if ($c == 'f') {
            return repas::kFeculent($nom) == 2.5 ? 'cru' : 'cuit';
        }
        return 'cru';
    }

    /** État à afficher à côté d'une quantité (féculents et protéines) : 'cru', 'cuit' ou null si sans objet ou déjà écrit */
    public static function etatAffiche($nom) {
        static $memo = array();
        $k = (string) $nom;
        if (!array_key_exists($k, $memo)) {
            $memo[$k] = self::etatAfficheCalcul($k);
        }
        return $memo[$k];
    }

    private static function etatAfficheCalcul($nom) {
        $n = repas::norm($nom);
        if (preg_match('/\b(cru|crue|crus|crues|cuit|cuite|cuits|cuites|precuit|precuite)\b/', $n)) {
            return null; // déjà précisé dans le nom
        }
        $c = repas::categorieIngredient($nom);
        if ($c == 'f') {
            $k = repas::kFeculent($nom);
            if ($k == 2) {
                return null; // pain, tortilla, pâte à pizza : se pèsent tels quels
            }
            if ($k == 1) {
                // pomme de terre, petits pois, maïs… : même poids cru ou cuit ; en boîte = déjà cuit
                return (repas::contient($nom, 'boite') || repas::contient($nom, 'conserve')) ? 'cuit' : null;
            }
            return 'cru';
        }
        if ($c == 'p') {
            foreach (array('jambon', 'thon', 'surimi', 'fume', 'boite', 'conserve', 'chorizo', 'bacon', 'saucisson', 'rillette') as $m) {
                if (repas::contient($nom, $m)) {
                    return null; // prêt à manger
                }
            }
            return 'cru';
        }
        return null;
    }

    /** Aliment Ciqual d'un ingrédient : [code, nom, kcal, prot, gluc, lip, fibres] ou null */
    public static function aliment($nom) {
        $cle = repas::singulier(repas::norm($nom));
        if (array_key_exists($cle, self::$_memo)) {
            return self::$_memo[$cle];
        }
        $table = self::table();
        $code = null;
        $etat = self::etat($nom);
        static $alias = null;
        if ($alias === null) {
            $alias = array();
            foreach (self::$_alias as $k => $v) {
                $alias[repas::singulier(repas::norm($k))] = $v; // « coulis » -> « couli », comme les noms d'ingrédients
            }
            uksort($alias, function ($a, $b) {
                return strlen($b) - strlen($a);
            });
        }
        foreach ($alias as $motif => $c) {
            if (strpos(' ' . $cle . ' ', ' ' . $motif . ' ') !== false) {
                $code = is_array($c) ? $c[$etat == 'cuit' ? 1 : 0] : $c;
                break;
            }
        }
        if ($code === null || !isset($table[$code])) {
            $code = self::rechercher($cle, $etat);
        }
        $r = $code !== null && isset($table[$code]) ? array_merge(array($code), $table[$code]) : null;
        self::$_memo[$cle] = $r;
        return $r;
    }

    /** Recherche approchée dans toute la table (aliments absents du dictionnaire) */
    private static function rechercher($cle, $etat) {
        $q = array_values(array_diff(explode(' ', $cle), self::$_vides));
        $q = array_values(array_filter($q, function ($m) {
            return strlen($m) > 1 && !preg_match('/^\d+$/', $m);
        }));
        if (!count($q)) {
            return null;
        }
        $meilleur = null;
        $score = 2.5;
        foreach (self::index() as $code => $ix) {
            list($main, $reste, $tout) = $ix;
            if (!in_array($q[0], $main, true)) {
                continue; // le mot principal de l'ingrédient doit être dans le nom de l'aliment
            }
            $s = 0;
            foreach ($q as $i => $m) {
                if (in_array($m, $main, true)) {
                    $s += $i == 0 ? 5 : 3;
                } elseif (in_array($m, $reste, true)) {
                    $s += 1.5;
                } else {
                    $s -= 2;
                }
            }
            $s -= 0.8 * count(array_diff($main, $q, self::$_vides));
            $s -= 0.15 * count($reste);
            if (strpos($tout, 'aliment moyen') !== false) {
                $s += 1.5;
            }
            foreach (array('preemballe' => 2, 'infantile' => 6, 'poudre' => 3, 'deshydrate' => 3, 'seche' => 2, 'sucre' => 1.5, 'aromatise' => 1.5,
                'appertise' => 1, 'surgele' => 0.5, 'enrichi' => 1, 'rayon frais' => 1, 'farci' => 2, 'pane' => 2, 'frit' => 2, 'au lait cru' => 0.5) as $mot => $p) {
                if (strpos($tout, $mot) !== false && strpos($cle, $mot) === false) {
                    $s -= $p;
                }
            }
            $cuit = preg_match('/\b(cuit|cuite|bouilli|vapeur|grille|grillee|roti|rotie|poele|poelee|braise|braisee)\b/', $tout);
            $cru = preg_match('/\b(cru|crue|crus|crues)\b/', $tout);
            if ($etat == 'cuit') {
                $s += $cuit ? 1.5 : ($cru ? -2 : 0);
            } elseif ($etat == 'cru') {
                $s += $cru ? 1.5 : ($cuit ? -1 : 0);
            }
            if ($s > $score) {
                $score = $s;
                $meilleur = $code;
            }
        }
        return $meilleur;
    }

    /** Grammes réels d'une ligne {q, u, n} (cuillère d'huile ≈ 14 g) */
    public static function grammes($l) {
        if (!isset($l['q']) || $l['q'] === null || floatval($l['q']) <= 0) {
            return 0;
        }
        $u = (string) ($l['u'] ?? '');
        if ($u === '' || $u == 'u') {
            foreach (array('carre frai' => 25, 'petit suisse' => 60, 'yaourt' => 125, 'laitage' => 125, 'skyr' => 150, 'compote' => 100, 'amande' => 1.2,
                'noisette' => 1.5, 'noix' => 5, 'portion de fromage' => 30) as $k => $p) {
                if (repas::contient($l['n'], $k)) {
                    return floatval($l['q']) * $p;
                }
            }
        }
        $g = repas::grammes($l['q'], $u, (string) $l['n']);
        if (in_array($l['u'] ?? '', array('cs', 'cc'), true) && repas::categorieIngredient($l['n']) == 'g') {
            $g *= 0.92;
        }
        return $g;
    }

    /** Totaux d'une liste de lignes ; les ingrédients non reconnus sont listés à part */
    public static function lignes($lignes) {
        $t = array('kcal' => 0, 'proteines' => 0, 'glucides' => 0, 'lipides' => 0, 'fibres' => 0, 'manquants' => array(), 'detail' => array());
        foreach ((array) $lignes as $l) {
            if (empty($l['n'])) {
                continue;
            }
            $g = self::grammes($l);
            if ($g <= 0) {
                continue; // épices, herbes, sel… sans quantité : négligeables
            }
            $a = self::aliment($l['n']);
            if ($a === null) {
                if ($g >= 10) {
                    $t['manquants'][] = $l['n']; // moins de 10 g (une pincée, une cuillère à café) : négligeable, pas signalé
                }
                continue;
            }
            $k = $g / 100;
            $t['kcal'] += $k * floatval($a[2]);
            $t['proteines'] += $k * floatval($a[3]);
            $t['glucides'] += $k * floatval($a[4]);
            $t['lipides'] += $k * floatval($a[5]);
            $t['fibres'] += $k * floatval($a[6]);
            $t['detail'][] = array('n' => $l['n'], 'g' => round($g), 'ciqual' => $a[1], 'kcal' => round($k * floatval($a[2])));
        }
        return self::arrondir($t);
    }

    private static function arrondir($t) {
        $t['kcal'] = intval(round($t['kcal']));
        foreach (array('proteines', 'glucides', 'lipides', 'fibres') as $k) {
            $t[$k] = round($t[$k], 1);
        }
        $t['manquants'] = array_values(array_unique($t['manquants']));
        return $t;
    }

    public static function ajouter($a, $b) {
        foreach (array('kcal', 'proteines', 'glucides', 'lipides', 'fibres') as $k) {
            $a[$k] += $b[$k];
        }
        $a['manquants'] = array_merge($a['manquants'], $b['manquants']);
        $a['detail'] = array_merge($a['detail'], $b['detail']);
        return self::arrondir($a);
    }

    public static function vide() {
        return array('kcal' => 0, 'proteines' => 0, 'glucides' => 0, 'lipides' => 0, 'fibres' => 0, 'manquants' => array(), 'detail' => array());
    }

    /** Texte libre du plan (« 1 banane + 8 à 10 amandes ») -> lignes */
    public static function lignesTexte($txt) {
        $out = array();
        foreach (preg_split('/\s*(?:\+|\n|,)\s*/u', (string) $txt) as $p) {
            $p = trim(preg_replace('/\bou\b.*$/u', '', $p)); // « pain complet ou aux céréales » : le premier choix
            $p = preg_replace('/(\d+)\s*à\s*(\d+)/u', '$2', $p); // « 8 à 10 » : le haut de la fourchette
            if ($p === '') {
                continue;
            }
            $l = repas::analyserLigne($p);
            if ($l) {
                $out[] = $l;
            }
        }
        return $out;
    }

    /** Valeurs d'un repas pour une portion adulte (recette ajustée au plan + fruit du midi / laitage du soir) */
    public static function repas($slot, $plan = null) {
        $plan = $plan ?: repas::getPlan();
        $t = self::vide();
        if (!empty($slot['recette'])) {
            $t = self::lignes(repas::lignesRepas($slot['recette'], $slot['moment'], 1, !empty($slot['reste']) ? true : null));
        } else {
            return null;
        }
        if (!empty($slot['entree'])) {
            $t = self::ajouter($t, self::lignes(repas::lignesEntree($slot['entree'], 1))); // v12.7 : ta part de l'entrée
        }
        $extra = trim((string) ($plan[$slot['moment']]['extra'] ?? ''));
        if ($extra !== '') {
            $t = self::ajouter($t, self::lignes(self::lignesTexte($extra)));
        }
        return $t;
    }

    /** Journée : collations + midi + soir (repas sans recette ignorés) */
    public static function jour($midi, $soir, $plan = null) {
        $plan = $plan ?: repas::getPlan();
        $t = self::vide();
        $n = 0;
        foreach (array($midi, $soir) as $s) {
            if ($s !== null) {
                $t = self::ajouter($t, $s);
                $n++;
            }
        }
        if ($n == 0) {
            return null; // aucun repas prévu ce jour-là
        }
        foreach (array('collation_matin', 'collation_am') as $c) {
            $t = self::ajouter($t, self::lignes(self::lignesTexte($plan[$c] ?? '')));
        }
        $t['repas'] = $n;
        unset($t['detail']);
        return $t;
    }

    /** « 1802 kcal · protéines 113 g · glucides 203 g · lipides 49 g · fibres 34 g » */
    public static function texte($t) {
        return $t['kcal'] . ' kcal · protéines ' . round($t['proteines']) . ' g · glucides ' . round($t['glucides']) . ' g · lipides ' . round($t['lipides'])
            . ' g · fibres ' . round($t['fibres']) . ' g';
    }

    /** Valeurs d'une recette pour une portion, ajustée au plan du moment indiqué */
    public static function recette($r, $moment = 'midi') {
        return self::lignes(repas::lignesRepas($r, $moment, 1));
    }
}
