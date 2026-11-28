<?php
/* Plugin « repas » — liste de courses de la semaine, rangée par rayon */

class repasCourses {

    public static $_rayons = array('Fruits et légumes', 'Boucherie volaille', 'Poissonnerie', 'Crèmerie', 'Boulangerie', 'Épicerie', 'Surgelés', 'Autres');
    /** Mots qui font d'un ingrédient un autre produit que l'aliment frais (« coulis de tomate » n'est pas « tomates ») */
    private static $_transformes = array('coulis', 'concasse', 'concassee', 'pelee', 'concentre', 'boite', 'conserve', 'puree', 'pulpe', 'sauce',
        'seche', 'sechee', 'confit', 'confite', 'jus', 'soupe', 'veloute', 'surgele', 'surgelee', 'rape', 'rapee', 'poudre', 'creme de', 'compote');

    public static function transforme($nom) {
        foreach (self::$_transformes as $m) {
            if (repas::contient($nom, $m)) {
                return true;
            }
        }
        return false;
    }

    private static $_basiques = null;

    public static function estBasique($nom) {
        if (self::$_basiques === null) {
            $plan = repas::getPlan();
            self::$_basiques = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $plan['basiques']))));
        }
        foreach (self::$_basiques as $b) {
            if (repas::contient($nom, $b)) {
                return true;
            }
        }
        return false;
    }

    /* ---------------- rangement automatique ---------------- */

    public static function rayonAuto($nom) {
        $ar = self::aromate($nom);
        if ($ar !== null) {
            return $ar[1] === 'frais' ? 'Fruits et légumes' : 'Épicerie'; // herbes fraîches, ail, gingembre / épices
        }
        $n = ' ' . repas::singulier(repas::norm($nom)) . ' ';
        $has = function ($mots) use ($n) {
            foreach ($mots as $m) {
                if (strpos($n, ' ' . repas::singulier($m)) !== false) {
                    return true;
                }
            }
            return false;
        };
        if ($has(array('surgele'))) return 'Surgelés';
        if ($has(array('coulis', 'conserve', 'boite', 'sauce', 'bouillon', 'thon', 'pois chiches sec', 'lentille', 'confiture', 'compote'))) return 'Épicerie';
        if ($has(array('echalote', 'oignon', 'ail', 'gingembre', 'herbe fraiche', 'persil frais'))) return 'Fruits et légumes';
        if ($has(array('cabillaud', 'colin', 'merlan', 'merlu', 'lieu', 'saumon', 'truite', 'crevette', 'moule', 'saint jacque', 'seiche', 'poisson', 'maquereau', 'sardine fraiche'))) return 'Poissonnerie';
        if ($has(array('poulet', 'dinde', 'veau', 'porc', 'boeuf', 'steak', 'saucisse', 'bavette', 'canard', 'filet mignon', 'escalope', 'jambon'))) return 'Boucherie volaille';
        if ($has(array('yaourt', 'fromage', 'carre frais', 'skyr', 'creme', 'beurre', 'lait', 'oeuf', 'petit suisse', 'actimel'))) return 'Crèmerie';
        if ($has(array('pain'))) return 'Boulangerie';
        if ($has(array('banane', 'pomme ', 'poire', 'orange', 'mandarine', 'clementine', 'kiwi', 'raisin', 'fruit', 'citron', 'pomme de terre', 'patate douce'))) return 'Fruits et légumes';
        $c = repas::categorieIngredient($nom);
        if ($c == 'l') return 'Fruits et légumes';
        return 'Épicerie';
    }

    /** Conservation par défaut après achat (jours) quand le produit n'en a pas : pour ne rien oublier au frigo */
    public static function conservationAuto($rayon) {
        $j = array('Poissonnerie' => 2, 'Boucherie volaille' => 3, 'Fruits et légumes' => 6, 'Crèmerie' => 10, 'Boulangerie' => 3);
        return isset($j[$rayon]) ? $j[$rayon] : null;
    }

    public static function lieuAuto($nom, $rayon) {
        foreach (array('banane', 'pomme', 'poire', 'orange', 'mandarine', 'clementine', 'kiwi', 'fruit', 'fruit de saison') as $f) {
            if (repas::contient($nom, $f) && repas::categorieIngredient($nom) != 'f') return 'placard';
        }
        if ($rayon == 'Surgelés') return 'congelateur';
        if (in_array($rayon, array('Épicerie', 'Autres'), true)) return 'placard';
        if ($rayon == 'Fruits et légumes' && repas::categorieIngredient($nom) == 'f') return 'placard';
        return 'frigo';
    }

    /* ---------------- besoins de la semaine ---------------- */

    public static function offsetPour($debut) {
        $s0 = repas::semaine(0);
        $d = (strtotime($debut . ' 12:00:00') - strtotime($s0['debut'] . ' 12:00:00')) / 86400;
        return intval(round($d / 7));
    }

    /** Besoins agrégés (unité de base) des repas non mangés de la semaine + achats fixes quotidiens, moins le stock */
    public static function besoins($debut, $deduireStock = true) {
        $sem = repas::semaine(self::offsetPour($debut));
        $acc = array();
        $ajouter = function ($nom, $q, $u, $source) use (&$acc) {
            if ($q === null || $q <= 0 || repasCourses::estBasique($nom)) {
                return;
            }
            list($bq, $bu) = repas::toBase(floatval($q), $u !== '' ? $u : 'u');
            $k = repas::singulier(repas::norm($nom)) . '|' . $bu;
            if (!isset($acc[$k])) {
                $acc[$k] = array('nom' => $nom, 'q' => 0, 'u' => $bu, 'pour' => array());
            }
            $acc[$k]['q'] += $bq;
            $acc[$k]['pour'][$source] = true; // d'où vient la ligne : recette (et nom de l'ingrédient dans la recette)
        };
        foreach ($sem['slots'] as $s) {
            if ($s['mange'] || !$s['recette']) {
                continue;
            }
            foreach ($s['lignes'] as $i) {
                $ajouter($i['n'], $i['q'], $i['u'], $s['recette']['nom'] . '|' . $i['n']);
            }
        }
        // achats fixes (collations, fruit du midi, laitage du soir) : 7 jours, pour l'adulte
        $plan = repas::getPlan();
        foreach (preg_split('/\r?\n/', (string) $plan['courses_jour']) as $l) {
            $p = repas::parseIngredient($l);
            if ($p !== null && $p['q'] !== null) {
                $ajouter($p['n'], $p['q'] * 7, $p['u'], 'achats fixes du plan (collations, fruit, laitage)|' . $p['n']);
            }
        }
        if ($deduireStock) {
            $stock = repas::stock();
            foreach ($acc as &$b) {
                foreach ($stock as &$st) {
                    if ($b['q'] <= 0) {
                        break;
                    }
                    if (!repas::contient($b['nom'], $st['nom']) && !repas::contient($st['nom'], $b['nom'])) {
                        continue;
                    }
                    $sq = repas::versBase(floatval($st['quantite']), $st['unite'], $st['nom'], $b['u']);
                    if ($sq === null || $sq <= 0) {
                        continue;
                    }
                    $pris = min($sq, $b['q']);
                    $b['q'] -= $pris;
                    $st['quantite'] = floatval($st['quantite']) * (1 - $pris / $sq);
                }
                unset($st);
            }
            unset($b);
        }
        return array_values(array_filter($acc, function ($b) { return $b['q'] > 0.01; }));
    }

    /** Quantité d'un besoin dans une autre unité (pièces ↔ grammes, ml ≈ g) ; null si impossible */
    public static function convertir($q, $u, $nom, $cible, $nomGroupe = '') {
        if ($u === $cible) {
            return $q;
        }
        $v = repas::versBase($q, $u, $nom, $cible);
        if ($v === null && $nomGroupe !== '') {
            $v = repas::versBase($q, $u, $nomGroupe, $cible);
        }
        if ($v === null && (($u === 'ml' && $cible === 'g') || ($u === 'g' && $cible === 'ml'))) {
            $v = $q; // aliments liquides : 1 ml ≈ 1 g
        }
        return $v;
    }

    /* ---------------- v11.7 : aromates, herbes et épices ---------------- */

    // produit => forme par défaut quand le nom ne dit rien (« curcuma » = en poudre, « coriandre » = fraîche)
    private static $_aromates = array(
        'gingembre' => 'frais', 'ail' => 'frais', 'echalote' => 'frais', 'persil' => 'frais', 'coriandre' => 'frais', 'ciboulette' => 'frais',
        'basilic' => 'frais', 'menthe' => 'frais', 'aneth' => 'frais', 'estragon' => 'frais', 'cerfeuil' => 'frais', 'citronnelle' => 'frais',
        'romarin' => 'frais', 'sauge' => 'frais', 'thym' => 'sec', 'laurier' => 'sec', 'origan' => 'sec', 'herbes de provence' => 'sec',
        'curcuma' => 'poudre', 'cumin' => 'poudre', 'paprika' => 'poudre', 'paprika fume' => 'poudre', 'cannelle' => 'poudre', 'curry' => 'poudre', 'ras el hanout' => 'poudre',
        'colombo' => 'poudre', 'garam masala' => 'poudre', 'muscade' => 'poudre', 'noix de muscade' => 'poudre', 'piment d espelette' => 'poudre', 'piment' => 'poudre',
        'quatre epices' => 'poudre', '4 epices' => 'poudre', 'cardamome' => 'sec', 'clou de girofle' => 'sec', 'girofle' => 'sec', 'safran' => 'sec',
        'fenugrec' => 'poudre', 'tandoori' => 'poudre', 'cinq epices' => 'poudre', 'badiane' => 'sec', 'anis etoile' => 'sec', 'poivre' => 'sec', 'za atar' => 'poudre',
        'sumac' => 'poudre', 'mélange tex mex' => 'poudre', 'epices tex mex' => 'poudre', 'chili' => 'poudre',
    );

    /** « gingembre frais râpé » → array('gingembre', 'frais') ; null si ce n'est pas un aromate */
    public static function aromate($nom) {
        $n = ' ' . repas::norm(preg_replace('/\s*\(.*\)\s*/', ' ', (string) $nom)) . ' ';
        $trouve = null;
        foreach (self::$_aromates as $a => $def) {
            $na = ' ' . repas::norm($a) . ' ';
            if (strpos($n, $na) !== false && ($trouve === null || mb_strlen($a) > mb_strlen($trouve))) {
                $trouve = $a;
            }
        }
        if ($trouve === null) {
            return null;
        }
        // « sauce au curry », « crème de… », « pâte de curry » : ce n'est plus l'épice
        if (preg_match('/ (sauce|pate de curry|pate|bouillon|cube|creme|lait de coco|huile|vinaigre|confit|sirop|jus) /', $n) && !preg_match('/ (poudre|moulu) /', $n)) {
            return null;
        }
        if (preg_match('/ (poudre|moulue?s?) /', $n)) {
            $forme = 'poudre';
        } elseif (preg_match('/ (seche?e?s?|graines?|deshydratee?s?|en flocons?|pistils?|batons?|baton|entiere?s?) /', $n)) {
            $forme = 'sec';
        } elseif (preg_match('/ (fraiche?s?|frais|oiseau|antillais|jalapeno|rapee?s?|ciselee?s?|hachee?s?|emincee?s?|feuilles?|tiges?|bouquets?|brins?|gousses?|branches?|pilee?s?|ecrasee?s?) /', $n)) {
            $forme = 'frais';
        } else {
            $forme = self::$_aromates[$trouve];
        }
        if ($trouve === 'ail' && $forme === 'sec') {
            $forme = 'frais';
        }
        return array($trouve, $forme);
    }

    /** Nom d'achat d'un aromate : « gingembre frais », « curcuma en poudre », « coriandre fraîche » */
    public static function nomAromate($a, $forme) {
        $feminin = array('coriandre', 'ciboulette', 'menthe', 'citronnelle', 'sauge', 'echalote', 'cannelle', 'muscade', 'noix de muscade', 'cardamome', 'badiane', 'anis etoile');
        $joli = array('echalote' => 'échalote', 'herbes de provence' => 'herbes de Provence', 'piment d espelette' => "piment d'Espelette", 'quatre epices' => 'quatre-épices',
            '4 epices' => 'quatre-épices', 'cinq epices' => 'cinq-épices', 'anis etoile' => 'anis étoilé', 'paprika fume' => 'paprika fumé', 'za atar' => "za'atar",
            'epices tex mex' => 'épices tex-mex', 'mélange tex mex' => 'épices tex-mex');
        $nom = $joli[$a] ?? $a;
        if ($forme === 'poudre') {
            return $nom . ' en poudre';
        }
        if ($forme === 'sec') {
            if (in_array($a, array('thym', 'laurier', 'origan', 'herbes de provence', 'romarin', 'sauge', 'estragon', 'menthe', 'persil', 'coriandre', 'aneth', 'basilic', 'ciboulette', 'gingembre', 'piment'), true)) {
                return $a === 'herbes de provence' || $a === 'laurier' ? $nom : $nom . ' séché' . (in_array($a, $feminin, true) ? 'e' : '');
            }
            return in_array($a, array('safran', 'cardamome', 'clou de girofle', 'girofle', 'badiane', 'anis etoile', 'muscade', 'noix de muscade', 'poivre', 'cannelle'), true) ? $nom : $nom . ' en graines';
        }
        if (in_array($a, array('ail', 'echalote', 'piment'), true)) {
            return $nom;
        }
        return $nom . (in_array($a, $feminin, true) ? ' fraîche' : ' frais');
    }

    /** Herbe fraîche vendue en bouquet (pas l'ail, le gingembre, l'échalote) */
    public static function herbeBouquet($a) {
        return in_array($a, array('persil', 'coriandre', 'ciboulette', 'basilic', 'menthe', 'aneth', 'estragon', 'cerfeuil', 'romarin', 'sauge', 'thym'), true);
    }

    /** Regroupements appris (par l'IA ou par toi) : nom d'une ligne → nom d'achat */
    public static function alias() {
        $c = config::byKey('courses_alias', 'repas', array());
        if (is_string($c)) $c = json_decode($c, true);
        return is_array($c) ? $c : array();
    }

    public static function cleAlias($nom) {
        return repas::singulier(repas::norm(preg_replace('/\s*\(.*\)\s*/', ' ', (string) $nom)));
    }

    public static function apprendreAlias($noms, $cible) {
        $a = self::alias();
        foreach ((array) $noms as $n) {
            $k = self::cleAlias($n);
            if ($k !== '' && $k !== self::cleAlias($cible)) {
                $a[$k] = $cible;
            }
        }
        ksort($a);
        config::save('courses_alias', json_encode(array_slice($a, 0, 400, true), JSON_UNESCAPED_UNICODE), 'repas');
    }

    public static function oublierAlias($cle) {
        $a = self::alias();
        unset($a[(string) $cle]);
        config::save('courses_alias', json_encode($a, JSON_UNESCAPED_UNICODE), 'repas');
    }

    /** Une seule ligne par produit : « tomate », « tomates » et « 2 tomates » (pièces et grammes) sont additionnés */
    public static function regrouper($besoins) {
        $g = array();
        // v11.7 : noms appris (IA) et aromates (« gingembre frais râpé » = « gingembre frais ») ramenés au nom d'achat
        $alias = self::alias();
        foreach ($besoins as &$b0) {
            $k = self::cleAlias($b0['nom']);
            if (isset($alias[$k])) {
                $b0['nom'] = $alias[$k];
            }
            $ar = self::aromate($b0['nom']);
            if ($ar !== null) {
                $b0['nom'] = self::nomAromate($ar[0], $ar[1]);
                $b0['aromate'] = $ar;
            }
        }
        unset($b0);
        // mots qui ne changent pas le produit acheté : « yaourt nature 0 % » = « yaourt nature »
        $qualif = array('0', 'mg', 'bio', 'frai', 'fraiche', 'nature', 'entier', 'entiere', 'gro', 'grosse', 'petit', 'petite', 'moyen', 'moyenne', 'light',
            'allege', 'allegee', 'leger', 'legere', 'de', 'du', 'des', 'saison', 'beau', 'belle', 'en', 'boite', 'conserve');
        $mots = function ($n) {
            $m = array_values(array_filter(explode(' ', repas::singulier(repas::norm(preg_replace('/\s*\(.*\)\s*/', ' ', $n)))), 'strlen'));
            // « dés de filet de poulet », « émincé de poulet » : on achète du filet de poulet
            while (count($m) > 1 && in_array($m[0], array('des', 'de', 'du', 'd', 'cube', 'morceau', 'emince', 'lamelle', 'aiguillette'), true)) {
                array_shift($m);
            }
            return $m;
        };
        $memeProduit = function ($a, $b) use ($mots, $qualif) {
            $ma = $mots($a);
            $mb = $mots($b);
            if (!count($ma) || !count($mb) || $ma[0] !== $mb[0] || repasCourses::transforme($a) != repasCourses::transforme($b)) {
                return false;
            }
            foreach (array_merge(array_diff($ma, $mb), array_diff($mb, $ma)) as $x) {
                if (!in_array($x, $qualif, true) && !preg_match('/^\d+$/', $x)) {
                    return false;
                }
            }
            return true;
        };
        foreach ($besoins as $b) {
            $p = null;
            $cle = null;
            if ($cle === null) {
                foreach ($g as $k => $grp) {
                    if (!$grp['p'] && $memeProduit($grp['nom'], $b['nom'])) {
                        $cle = $k;
                        break;
                    }
                }
                if ($cle === null) {
                    $cle = 'n' . implode(' ', $mots($b['nom']));
                }
            }
            if (!isset($g[$cle])) {
                $g[$cle] = array('nom' => $p ? $p['nom'] : $b['nom'], 'p' => $p, 'items' => array());
            }
            $g[$cle]['items'][] = $b;
            $g[$cle]['pour'] = array_merge($g[$cle]['pour'] ?? array(), $b['pour'] ?? array());
        }
        $out = array();
        foreach ($g as $grp) {
            // unité commune : celle du paquet du produit, sinon les grammes, sinon chaque unité à part
            $unites = array_values(array_unique(array_column($grp['items'], 'u')));
            $cibles = array();
            if ($grp['p'] && !empty($grp['p']['achat_u'])) {
                $cibles[] = repas::toBase(1, (string) $grp['p']['achat_u'])[1];
            }
            // sans paquet connu : l'unité qui porte la plus grosse part (pots de yaourt, grammes de tomates)
            $part = array();
            foreach ($grp['items'] as $b) {
                $part[$b['u']] = ($part[$b['u']] ?? 0) + (self::convertir($b['q'], $b['u'], $b['nom'], 'g', $grp['nom']) ?? $b['q']);
            }
            arsort($part);
            $cibles = array_merge($cibles, array_keys($part), array('g', 'ml', 'u'));
            $choix = null;
            foreach (array_unique($cibles) as $c) {
                $ok = true;
                foreach ($grp['items'] as $b) {
                    if (self::convertir($b['q'], $b['u'], $b['nom'], $c, $grp['nom']) === null) {
                        $ok = false;
                        break;
                    }
                }
                if ($ok) {
                    $choix = $c;
                    break;
                }
            }
            if ($choix !== null) {
                $q = 0;
                foreach ($grp['items'] as $b) {
                    $q += self::convertir($b['q'], $b['u'], $b['nom'], $choix, $grp['nom']);
                }
                $out[] = array('nom' => $grp['nom'], 'q' => $q, 'u' => $choix, 'p' => $grp['p'], 'pour' => $grp['pour'] ?? array());
            } else {
                $par = array(); // unités incompatibles (ex. 2 sachets et 300 g) : une ligne par unité
                foreach ($grp['items'] as $b) {
                    $par[$b['u']] = ($par[$b['u']] ?? 0) + $b['q'];
                }
                foreach ($par as $u => $q) {
                    $out[] = array('nom' => $grp['nom'], 'q' => $q, 'u' => $u, 'p' => $grp['p'], 'pour' => $grp['pour'] ?? array());
                }
            }
        }
        return $out;
    }

    /** « Wok de bœuf (« nouilles bœuf mariné ») · Chili con carne » : recettes d'où vient la ligne, et nom d'origine s'il diffère */
    public static function texteOrigine($nomLigne, $pour) {
        $rec = array();
        foreach (array_keys($pour) as $k) {
            list($r, $ing) = array_pad(explode('|', $k, 2), 2, '');
            $rec[$r] = $rec[$r] ?? array();
            if ($ing !== '' && repas::singulier(repas::norm($ing)) !== repas::singulier(repas::norm($nomLigne))) {
                $rec[$r][$ing] = true;
            }
        }
        $out = array();
        foreach ($rec as $r => $ings) {
            $out[] = $r . (count($ings) ? ' (« ' . implode(' », « ', array_keys($ings)) . ' »)' : '');
        }
        return implode(' · ', $out);
    }

    /** (Re)génère la liste : les articles cochés et ajoutés à la main sont conservés */
    public static function generer($debut) {
        repas::checkDate($debut);
        DB::Prepare("DELETE FROM repas_course WHERE semaine = :s AND manuel = 0 AND coche = 0", array('s' => $debut), DB::FETCH_TYPE_ROW);
        $deja = DB::Prepare("SELECT * FROM repas_course WHERE semaine = :s", array('s' => $debut), DB::FETCH_TYPE_ALL);
        $deja = is_array($deja) ? $deja : array();
        $stock = repas::stock();
        foreach (self::regrouper(self::besoins($debut)) as $b) {
            $ar = self::aromate($b['nom']);
            if ($ar !== null && in_array($ar[1], array('sec', 'poudre'), true) && !in_array($b['u'], array('u', 'bouquet'), true)) {
                // épice : on achète un pot, sauf s'il y en a déjà un au placard
                $deStock = false;
                foreach ($stock as $st) {
                    $sa = self::aromate($st['nom']);
                    if ($sa !== null && $sa[0] === $ar[0] && $sa[1] === $ar[1]) {
                        $deStock = true;
                        break;
                    }
                }
                if ($deStock) {
                    continue;
                }
                $b['q'] = 1;
                $b['u'] = 'pot';
            } elseif ($ar !== null && self::herbeBouquet($ar[0]) && in_array($b['u'], array('g', 'ml'), true)) {
                // herbes fraîches : en bouquets (≈ 30 g ; ciselées, 1 ml ≈ 0,3 g)
                $gr = $b['u'] === 'ml' ? $b['q'] * 0.3 : $b['q'];
                $b['q'] = max(1, ceil($gr / 30 - 0.15));
                $b['u'] = 'bouquet';
            }
            $q = $b['q'];
            foreach ($deja as $d) {
                if (repas::contient($b['nom'], $d['nom']) || repas::contient($d['nom'], $b['nom'])) {
                    list($dq, $du) = repas::toBase(floatval($d['quantite']), (string) $d['unite']);
                    if ($du === $b['u']) {
                        $q -= $dq;
                    }
                }
            }
            if ($q <= 0.01) {
                continue;
            }
            if (in_array($b['u'], array('u', 'pot', 'bouquet'), true)) {
                $q = ceil($q - 0.05);
            } elseif ($q > 100) {
                $q = ceil($q / 10) * 10;
            }
            $cond = self::condPour($b['nom'], $b['u']);
            $paquets = $cond ? max(1, intval(ceil($q / $cond['q'] - 0.02))) : null;
            DB::Prepare(
                "INSERT INTO repas_course (semaine, nom, quantite, unite, magasin, rayon, manuel, pour, paquets, cond_q, achat_q)
                 VALUES (:s, :n, :q, :u, '', :r, 0, :pour, :pq, :cq, :aq)",
                array(
                    's' => $debut, 'n' => $b['nom'], 'q' => round($q, 1), 'u' => $b['u'], 'r' => self::rayonAuto($b['nom']),
                    'pour' => mb_substr(self::texteOrigine($b['nom'], $b['pour'] ?? array()), 0, 510),
                    'pq' => $paquets, 'cq' => $cond ? $cond['q'] : null, 'aq' => $cond ? round($paquets * $cond['q'], 1) : null,
                ),
                DB::FETCH_TYPE_ROW
            );
        }
    }

    /**
     * v11.7 : l'IA relit la liste et regroupe les lignes qui sont le même produit à acheter.
     * Elle ne change ni les quantités ni les produits : le plugin additionne lui-même (unités converties)
     * et retient chaque regroupement pour les fois suivantes (sans IA).
     */
    public static function ameliorerIA($debut = null) {
        $debut = $debut ?: repas::semaine(0)['debut'];
        $items = array_values(array_filter(self::liste($debut)['items'], function ($r) {
            return !$r['coche'];
        }));
        if (count($items) < 2) {
            return array('groupes' => 0, 'txt' => 'Liste trop courte, rien à regrouper');
        }
        $lignes = array();
        $parId = array();
        foreach ($items as $r) {
            $parId[intval($r['id'])] = $r;
            $lignes[] = $r['id'] . ' | ' . $r['nom'] . ' | ' . (0 + $r['quantite']) . ' ' . ($r['unite'] ?: 'u') . ' | ' . $r['rayon'];
        }
        $prompt = "Voici une liste de courses (id | produit | quantité | rayon).\n" . implode("\n", $lignes) . "\n\n"
            . "Trouve les lignes qui désignent LE MÊME produit à acheter en magasin, écrit de façons différentes "
            . "(ex. « gingembre frais » et « gingembre frais râpé », « oignon » et « oignon jaune émincé », « filet de poulet » et « blanc de poulet »).\n"
            . "Ne regroupe JAMAIS deux produits différents : une herbe fraîche et la même en poudre ou séchée, un fromage râpé et un fromage en bloc, "
            . "des tomates fraîches et des tomates en boîte ou concassées, du lait et de la crème, deux viandes ou deux légumes différents.\n"
            . "Pour chaque groupe, donne le nom simple à écrire sur la liste (ce qu'on cherche en rayon, sans la façon de le préparer).\n"
            . "Réponds seulement en JSON : {\"groupes\":[{\"nom\":\"gingembre frais\",\"ids\":[12,18]}]} ; {\"groupes\":[]} s'il n'y a aucun doublon.";
        $rep = repasClaude::json(repasClaude::appeler($prompt, null, true));
        $faits = array();
        foreach ((array) ($rep['groupes'] ?? array()) as $grp) {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($grp['ids'] ?? array())), function ($i) use ($parId) {
                return isset($parId[$i]);
            })));
            $nom = trim((string) ($grp['nom'] ?? ''));
            if (count($ids) < 2 || $nom === '' || mb_strlen($nom) > 80) {
                continue;
            }
            // garde-fous du plugin : même forme pour un aromate, même transformation sinon
            $membres = array_map(function ($i) use ($parId) { return $parId[$i]; }, $ids);
            $ok = true;
            $ar0 = self::aromate($membres[0]['nom']);
            foreach ($membres as $m) {
                $ar = self::aromate($m['nom']);
                if (($ar0 === null) !== ($ar === null) || ($ar0 !== null && $ar0 !== $ar)) {
                    $ok = false;
                }
                if ($ar0 === null && self::transforme($m['nom']) != self::transforme($membres[0]['nom'])) {
                    $ok = false;
                }
            }
            // mots qui font un autre produit : couleur, morceau, variété (« oignon rouge » ≠ « oignon », « cuisse » ≠ « filet »)
            $distinctifs = array('rouge', 'vert', 'verte', 'violet', 'noir', 'noire', 'blanc', 'blanche', 'cuisse', 'pilon', 'aile', 'escalope', 'hache', 'hachee',
                'steak', 'entier', 'entiere', 'complet', 'complete', 'ecreme', 'demi', 'doux', 'douce', 'fort', 'forte', 'fume', 'fumee', 'cru', 'crue', 'cuit', 'cuite',
                'sec', 'seche', 'frais', 'fraiche', 'surgele', 'surgelee', 'basmati', 'thai', 'arborio', 'grec', 'grecque', 'cerise', 'roquette', 'mache', 'iceberg');
            $motsDe = function ($n) {
                return array_values(array_filter(explode(' ', repas::singulier(repas::norm(preg_replace('/\s*\(.*\)\s*/', ' ', $n)))), 'strlen'));
            };
            if ($ok) {
                // la plus grosse ligne sert de référence ; les lignes d'un autre produit sont laissées à part
                usort($membres, function ($a, $b) {
                    return floatval($b['quantite']) <=> floatval($a['quantite']);
                });
                $m0 = $motsDe($membres[0]['nom']);
                $gardes = array();
                foreach ($membres as $m) {
                    $mm = $motsDe($m['nom']);
                    $diff = array_merge(array_diff($m0, $mm), array_diff($mm, $m0));
                    $dist = array_intersect($diff, $distinctifs);
                    // seule exception : filet / blanc de volaille, c'est le même morceau
                    if (count($dist) && !(count(array_diff($dist, array('blanc', 'filet'))) == 0 && in_array('filet', $diff, true) && in_array('blanc', $diff, true))) {
                        log::add('repas', 'info', 'Courses : « ' . $m['nom'] . ' » laissé à part (pas le même produit que « ' . $membres[0]['nom'] . ' »)');
                        continue;
                    }
                    $gardes[] = $m;
                }
                $membres = $gardes;
                if (count($membres) < 2) {
                    continue;
                }
            }
            if (!$ok) {
                log::add('repas', 'info', 'Courses : regroupement refusé (produits différents) : ' . implode(' + ', array_column($membres, 'nom')));
                continue;
            }
            // unité commune : celle de la plus grosse ligne
            usort($membres, function ($a, $b) {
                return floatval($b['quantite']) <=> floatval($a['quantite']);
            });
            $u = $membres[0]['unite'] ?: 'u';
            $q = 0;
            foreach ($membres as $m) {
                list($bq, $bu) = repas::toBase(floatval($m['quantite']), $m['unite'] ?: 'u');
                $v = self::convertir($bq, $bu, $m['nom'], $u, $nom);
                if ($v === null) {
                    $ok = false;
                    break;
                }
                $q += $v;
            }
            if (!$ok) {
                log::add('repas', 'info', 'Courses : « ' . $nom . ' » non regroupé (unités impossibles à additionner)');
                continue;
            }
            $pour = implode(' · ', array_unique(array_filter(array_column($membres, 'pour'))));
            $garde = $membres[0];
            DB::Prepare("UPDATE repas_course SET nom = :n, quantite = :q, unite = :u, pour = :p WHERE id = :id",
                array('n' => $nom, 'q' => round($q, 1), 'u' => $u, 'p' => mb_substr($pour, 0, 510), 'id' => $garde['id']), DB::FETCH_TYPE_ROW);
            foreach (array_slice($membres, 1) as $m) {
                DB::Prepare("DELETE FROM repas_course WHERE id = :id AND coche = 0", array('id' => $m['id']), DB::FETCH_TYPE_ROW);
            }
            self::apprendreAlias(array_column($membres, 'nom'), $nom);
            $faits[] = $nom . ' (' . implode(' + ', array_column($membres, 'nom')) . ')';
        }
        $txt = count($faits) ? count($faits) . ' doublon(s) regroupé(s) : ' . implode(' ; ', $faits) : 'aucun doublon dans la liste de courses';
        log::add('repas', 'info', 'Courses relues par ' . repasClaude::nom() . ' : ' . $txt);
        config::save('courses_ia', json_encode(array('date' => date('Y-m-d H:i'), 'txt' => $txt), JSON_UNESCAPED_UNICODE), 'repas');
        return array('groupes' => count($faits), 'txt' => $txt);
    }

    public static function liste($debut) {
        $rows = DB::Prepare("SELECT * FROM repas_course WHERE semaine = :s ORDER BY FIELD(rayon, 'Fruits et légumes', 'Boucherie volaille', 'Poissonnerie', 'Crèmerie', 'Boulangerie', 'Épicerie', 'Surgelés', 'Autres'), nom", array('s' => $debut), DB::FETCH_TYPE_ALL);
        $rows = is_array($rows) ? $rows : array();
        $restants = 0;
        foreach ($rows as $r) {
            if (!$r['coche']) {
                $restants++;
            }
        }
        return array('semaine' => $debut, 'items' => $rows, 'restants' => $restants);
    }

    /** « Fruits et légumes : courgettes (450 g), oignons (3) | Crèmerie : … » */
    public static function texte($liste) {
        $par = array();
        foreach ($liste['items'] as $r) {
            if ($r['coche']) {
                continue;
            }
            $par[$r['rayon']][] = $r['nom'] . ($r['quantite'] ? ' (' . (0 + $r['quantite']) . ($r['unite'] && $r['unite'] != 'u' ? ' ' . $r['unite'] : '') . ')' : '');
        }
        if (count($par) == 0) {
            return 'Rien à acheter';
        }
        $t = array();
        foreach ($par as $m => $items) {
            $t[] = $m . ' : ' . implode(', ', $items);
        }
        return implode(' | ', $t);
    }

    public static function ajouter($debut, $nom, $q, $u) {
        repas::checkDate($debut);
        $nom = trim((string) $nom);
        if ($nom === '') {
            throw new Exception(__('Entre un article', __FILE__));
        }
        $qq = trim((string) $q) !== '' ? floatval(str_replace(',', '.', $q)) : null;
        DB::Prepare(
            "INSERT INTO repas_course (semaine, nom, quantite, unite, magasin, rayon, manuel) VALUES (:s, :n, :q, :u, '', :r, 1)",
            array('s' => $debut, 'n' => $nom, 'q' => $qq, 'u' => repas::normUnit($u) ?: 'u', 'r' => self::rayonAuto($nom)),
            DB::FETCH_TYPE_ROW
        );
    }

    public static function supprimer($id) {
        DB::Prepare("DELETE FROM repas_course WHERE id = :id", array('id' => intval($id)), DB::FETCH_TYPE_ROW);
    }

    /* ---------------- conditionnements (v25) ---------------- */

    private static function cleCond($nom) {
        return repas::singulier(repas::norm(preg_replace('/\s*\(.*\)\s*/', ' ', (string) $nom)));
    }

    /** Conditionnements appris : « filet de poulet » → 1000 g */
    public static function conditionnements() {
        $c = config::byKey('conditionnements', 'repas', array()); // Jeedom décode déjà le JSON
        if (is_string($c)) $c = json_decode($c, true);
        return is_array($c) ? $c : array();
    }

    private static function sauverConds($c) {
        ksort($c);
        config::save('conditionnements', json_encode($c, JSON_UNESCAPED_UNICODE), 'repas');
    }

    /** Conditionnement connu pour ce produit, dans l'unité de base de la ligne ; null sinon */
    public static function condPour($nom, $u) {
        $c = self::conditionnements();
        $k = self::cleCond($nom);
        $trouve = $c[$k] ?? null;
        if ($trouve === null) {
            foreach ($c as $x) {
                if ((repas::contient($nom, $x['nom']) || repas::contient($x['nom'], $nom)) && self::transforme($nom) == self::transforme($x['nom'])) {
                    $trouve = $x;
                    break;
                }
            }
        }
        if ($trouve === null || floatval($trouve['q']) <= 0) {
            return null;
        }
        $q = $trouve['u'] === $u ? floatval($trouve['q']) : repas::versBase(floatval($trouve['q']), $trouve['u'], $nom, $u);
        return $q !== null && $q > 0 ? array('nom' => $trouve['nom'], 'q' => round($q, 1), 'u' => $u) : null;
    }

    public static function setConditionnement($nom, $q, $u) {
        $nom = trim((string) $nom);
        $q = floatval(str_replace(',', '.', (string) $q));
        if ($nom === '' || $q <= 0) {
            throw new Exception(__('Entre le produit et la quantité du paquet', __FILE__));
        }
        list($bq, $bu) = repas::toBase($q, repas::normUnit($u) ?: 'u');
        $c = self::conditionnements();
        $c[self::cleCond($nom)] = array('nom' => $nom, 'q' => round($bq, 1), 'u' => $bu);
        self::sauverConds($c);
    }

    public static function delConditionnement($cle) {
        $c = self::conditionnements();
        unset($c[(string) $cle]);
        self::sauverConds($c);
    }

    /**
     * Ce qui restera au frigo sans être prévu avant la date limite (barquette entamée…) :
     * à congeler ou à caser dans un repas. Seulement le frais qui a une date.
     */
    public static function surplus() {
        $stock = array_values(array_filter(repas::stock(), function ($st) {
            return $st['lieu'] === 'frigo' && !empty($st['dlc']) && floatval($st['quantite']) > 0;
        }));
        if (!count($stock)) {
            return array();
        }
        $auj = date('Y-m-d');
        $repas = array();
        foreach (array(0, 1) as $o) {
            foreach (repas::semaine($o)['slots'] as $sl) {
                if (!$sl['mange'] && $sl['recette'] && $sl['jour'] >= $auj) {
                    $repas[] = $sl;
                }
            }
        }
        $out = array();
        foreach ($stock as $st) {
            $qStock = floatval($st['quantite']);
            list($base, $bu) = repas::toBase($qStock, $st['unite'] ?: 'u');
            if (!in_array($bu, array('g', 'ml', 'u'), true)) {
                continue; // bouquet, pot : pas de calcul de surplus
            }
            $prevu = 0;
            $pour = array();
            foreach ($repas as $sl) {
                if ($sl['jour'] > $st['dlc']) {
                    continue;
                }
                foreach ($sl['lignes'] as $i) {
                    if ($i['q'] === null || (!repas::contient($i['n'], $st['nom']) && !repas::contient($st['nom'], $i['n']))) {
                        continue;
                    }
                    $v = repas::versBase(floatval($i['q']), $i['u'] !== '' ? $i['u'] : 'u', $i['n'], $bu);
                    if ($v !== null) {
                        $prevu += $v;
                        $pour[$sl['label'] . ' ' . $sl['moment']] = true;
                    }
                }
            }
            $reste = $base - $prevu;
            $seuil = $bu === 'u' ? 1 : 80;
            if ($reste >= $seuil && $reste > 0.15 * $base) {
                $out[] = array(
                    'id' => intval($st['id']), 'nom' => $st['nom'], 'dlc' => $st['dlc'], 'unite' => $bu,
                    'reste' => $bu === 'u' ? floor($reste) : round($reste / 10) * 10, 'prevu' => array_keys($pour),
                    'congelable' => self::congelable($st['nom']) ? 1 : 0,
                );
            }
        }
        return $out;
    }

    public static function congelable($nom) {
        $r = self::rayonAuto($nom);
        if (in_array($r, array('Boucherie volaille', 'Poissonnerie', 'Boulangerie'), true)) return true;
        foreach (array('fromage rape', 'emmental', 'cheddar', 'beurre', 'herbe', 'persil', 'ciboulette', 'coriandre', 'poivron', 'oignon', 'haricot vert', 'epinard', 'champignon') as $m) {
            if (repas::contient($nom, $m)) return true;
        }
        return false;
    }

    /** Met le surplus d'un produit au congélateur (3 mois) ; le reste prévu reste au frigo */
    public static function congeler($id, $q = null) {
        $st = DB::Prepare("SELECT * FROM repas_stock WHERE id = :id", array('id' => intval($id)), DB::FETCH_TYPE_ROW);
        if (!is_array($st) || count($st) == 0) {
            throw new Exception(__('Produit introuvable', __FILE__));
        }
        $total = floatval($st['quantite']);
        list($base, $bu) = repas::toBase($total, $st['unite'] ?: 'u');
        $q = $q === null || $q === '' ? $base : min($base, floatval($q));
        $partStock = $base > 0 ? $total * $q / $base : $total;
        if ($partStock >= $total - 0.0001) {
            DB::Prepare("UPDATE repas_stock SET lieu = 'congelateur', dlc = :d, maj = NOW() WHERE id = :id",
                array('d' => date('Y-m-d', strtotime('+90 days')), 'id' => intval($id)), DB::FETCH_TYPE_ROW);
            return;
        }
        repas::addQty($id, -$partStock);
        repas::saveStock(array('nom' => $st['nom'], 'quantite' => round($partStock, 3), 'unite' => $st['unite'], 'dlc' => date('Y-m-d', strtotime('+90 days')),
            'lieu' => 'congelateur', 'prix' => $st['prix'], 'reste' => $st['reste']));
    }

    /** Coché en magasin : le produit entre dans le stock (frigo, placard ou congélateur) */
    public static function cocher($id, $dlc = '', $achat = '', $achatU = '') {
        $c = DB::Prepare("SELECT * FROM repas_course WHERE id = :id", array('id' => intval($id)), DB::FETCH_TYPE_ROW);
        if (!is_array($c) || count($c) == 0 || $c['coche']) {
            return;
        }
        $u = $c['unite'] ?: 'u';
        $q = $c['quantite'] !== null ? floatval($c['quantite']) : 1;
        if ($c['achat_q'] !== null && floatval($c['achat_q']) > 0) {
            $q = floatval($c['achat_q']); // le paquet entier entre au frigo
        }
        $achat = trim(str_replace(',', '.', (string) $achat));
        if ($achat !== '' && floatval($achat) > 0) {
            // quantité vraiment achetée (« 1 kg ») : elle entre au stock, et le plugin retient le conditionnement
            $v = repas::versBase(floatval($achat), repas::normUnit($achatU) ?: $u, $c['nom'], $u);
            if ($v !== null && $v > 0) {
                $q = round($v, 1);
                $cond = $c['cond_q'] !== null ? floatval($c['cond_q']) : 0;
                $multiple = $cond > 0 && abs($q / $cond - round($q / $cond)) < 0.02;
                if (!$multiple) {
                    self::setConditionnement($c['nom'], $q, $u);
                }
            }
        }
        $dlc = trim((string) $dlc);
        $garde = self::conservationAuto($c['rayon']);
        if ($dlc === '' && $garde !== null) {
            $dlc = date('Y-m-d', strtotime('+' . $garde . ' days'));
        }
        repas::saveStock(array('nom' => $c['nom'], 'quantite' => $q, 'unite' => $u, 'dlc' => $dlc, 'lieu' => self::lieuAuto($c['nom'], $c['rayon'])));
        $row = DB::Prepare("SELECT MAX(id) AS id FROM repas_stock", array(), DB::FETCH_TYPE_ROW);
        DB::Prepare("UPDATE repas_course SET coche = 1, stock_id = :sid, stock_q = :sq WHERE id = :id",
            array('sid' => intval($row['id']), 'sq' => $q, 'id' => intval($id)), DB::FETCH_TYPE_ROW);
    }

    public static function decocher($id) {
        $c = DB::Prepare("SELECT * FROM repas_course WHERE id = :id", array('id' => intval($id)), DB::FETCH_TYPE_ROW);
        if (!is_array($c) || count($c) == 0 || !$c['coche']) {
            return;
        }
        if (!empty($c['stock_id'])) {
            repas::addQty($c['stock_id'], -floatval($c['stock_q']));
        }
        DB::Prepare("UPDATE repas_course SET coche = 0, stock_id = NULL, stock_q = NULL WHERE id = :id", array('id' => intval($id)), DB::FETCH_TYPE_ROW);
    }
}
