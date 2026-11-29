<?php
/* Plugin « repas » — génération de la semaine (jour J) */

class repasGen {

    /** Groupes de couverture : chaque groupe doit avoir assez de recettes validées */
    public static function groupes() {
        $g = self::groupesPlan();
        unset($g['midi']['poisson']); // poisson non gras et fruits de mer : le soir seulement
        return $g;
    }

    private static function groupesPlan() {
        return array(
            'midi' => array(
                'volaille' => array('label' => 'Volaille', 'prot' => array('volaille'), 'mots' => array('poulet', 'dinde')),
                'poisson' => array('label' => 'Poisson blanc, fruits de mer', 'prot' => array('poisson_blanc', 'fruits_de_mer'), 'mots' => array('cabillaud', 'colin', 'merlu', 'crevettes')),
                'riche' => array('label' => 'Protéines riches', 'prot' => array('viande_rouge', 'poisson_gras', 'charcuterie'), 'mots' => array('saumon', 'steak haché', 'truite')),
                'viande_blanche' => array('label' => 'Viande blanche, jambon', 'prot' => array('viande_blanche', 'jambon'), 'mots' => array('filet mignon', 'escalope de veau')),
                'oeufs' => array('label' => 'Œufs', 'prot' => array('oeufs'), 'mots' => array('omelette', 'oeufs')),
                'legumineuses' => array('label' => 'Légumineuses', 'prot' => array('legumineuses'), 'mots' => array('lentilles', 'pois chiches')),
            ),
            'soir' => array(
                'volaille' => array('label' => 'Volaille', 'prot' => array('volaille'), 'mots' => array('poulet léger', 'dinde légère')),
                'poisson' => array('label' => 'Poisson blanc, fruits de mer', 'prot' => array('poisson_blanc', 'fruits_de_mer'), 'mots' => array('papillote poisson', 'cabillaud léger')),
                'viande_blanche' => array('label' => 'Viande blanche, jambon', 'prot' => array('viande_blanche', 'jambon'), 'mots' => array('veau légumes', 'jambon légumes')),
                'oeufs' => array('label' => 'Œufs', 'prot' => array('oeufs'), 'mots' => array('omelette légumes', 'oeufs cocotte')),
            ),
        );
    }

    public static function saison($mois) {
        $s = array(
            1 => array('poireau', 'carotte', 'chou', 'endive', 'navet', 'potiron', 'épinard'),
            2 => array('poireau', 'carotte', 'chou', 'endive', 'navet', 'épinard'),
            3 => array('poireau', 'carotte', 'épinard', 'endive', 'chou-fleur'),
            4 => array('asperge', 'épinard', 'radis', 'carotte', 'petits pois'),
            5 => array('asperge', 'courgette', 'radis', 'haricots verts', 'petits pois'),
            6 => array('courgette', 'tomate', 'haricots verts', 'aubergine', 'poivron'),
            7 => array('courgette', 'tomate', 'aubergine', 'poivron', 'haricots verts'),
            8 => array('courgette', 'tomate', 'aubergine', 'poivron', 'haricots verts'),
            9 => array('courgette', 'tomate', 'poivron', 'brocoli', 'haricots verts'),
            10 => array('potiron', 'brocoli', 'champignons', 'chou-fleur', 'carotte'),
            11 => array('potiron', 'poireau', 'brocoli', 'chou', 'champignons', 'carotte'),
            12 => array('poireau', 'potiron', 'chou', 'endive', 'carotte', 'épinard'),
        );
        return $s[intval($mois)];
    }

    /** Recettes utilisables par groupe et par moment */
    public static function couverture($recettes = null) {
        if ($recettes === null) {
            $recettes = repas::recettes();
        }
        $cible = 6; // recettes utilisables visées par groupe
        $detail = array();
        $tot = 0;
        $max = 0;
        foreach (self::groupes() as $moment => $gs) {
            $comp = repas::recettesCompatibles($moment, $recettes);
            foreach ($gs as $k => $g) {
                $n = 0;
                foreach ($comp as $r) {
                    if (in_array($r['proteine'], $g['prot'], true)) {
                        $n++;
                    }
                }
                $detail[] = array('moment' => $moment, 'groupe' => $k, 'label' => $g['label'], 'n' => $n, 'cible' => $cible, 'prot' => $g['prot'], 'mots' => $g['mots']);
                $tot += min($n, $cible);
                $max += $cible;
            }
        }
        return array('pct' => $max ? intval(round(100 * $tot / $max)) : 0, 'detail' => $detail, 'cible' => $cible);
    }

    /* ---------------- planning ---------------- */

    public static function joursAvantJ() {
        $jg = intval(config::byKey('jour_generation', 'repas', 5));
        return (($jg - intval(date('N'))) + 7) % 7;
    }

    public static function cron() {
        $h = intval(date('G'));
        $d = self::joursAvantJ();
        if ($d == 1 && $h == 20) {
            $cov = self::couverture();
            if ($cov['pct'] < 100) {
                $manque = array();
                foreach ($cov['detail'] as $x) {
                    if ($x['n'] < $x['cible']) {
                        $manque[] = $x['label'] . ' ' . $x['moment'] . ' (' . $x['n'] . '/' . $x['cible'] . ')';
                    }
                }
                self::setEtat('Couverture ' . $cov['pct'] . ' % avant la génération de demain. Il manque (demande à l\'IA d\'en ajouter) : ' . implode(', ', $manque));
            }
        }
        if ($d == 0 && $h == intval(config::byKey('heure_generation', 'repas', 8)) && intval(config::byKey('generation_auto', 'repas', 1)) == 1) {
            if (config::byKey('menu_ia_jour', 'repas', '') == date('Y-m-d')) {
                // l'IA a composé la semaine cette nuit : on complète seulement les trous éventuels, sans toucher à ses choix
                $rapport = self::genererSemaine(0, false);
                if (strpos($rapport, '0 repas placés') !== 0) {
                    repasCourses::generer(repas::semaine(0)['debut']);
                    log::add('repas', 'info', 'Après le menu de la nuit : ' . $rapport);
                }
                return;
            }
            $rapport = self::genererSemaine(0, false);
            repasCourses::generer(repas::semaine(0)['debut']);
            self::setEtat('Semaine générée, liste de courses prête');
            config::save('gen_rapport', $rapport, 'repas');
        }
    }

    public static function setEtat($txt) {
        config::save('gen_etat', date('d/m H:i') . ' — ' . $txt, 'repas');
        log::add('repas', 'info', $txt);
    }

    public static function etat($recettes = null) {
        $cov = self::couverture($recettes);
        return array(
            'etat' => (string) config::byKey('gen_etat', 'repas', 'Pas encore de génération'),
            'rapport' => (string) config::byKey('gen_rapport', 'repas', ''),
            'couverture_pct' => $cov['pct'],
            'couverture' => $cov['detail'],
            'jours_avant_j' => self::joursAvantJ(),
        );
    }

    /* ---------------- génération de la semaine (calcul local) ---------------- */

    /** Plat que la génération met en gamelle d'elle-même (ni œufs, qui compteraient deux fois, ni poisson réchauffé au bureau) */
    public static function gamelleAuto($r) {
        return repas::gamelleOk($r) && !in_array($r['proteine'], array('oeufs', 'poisson_blanc', 'fruits_de_mer'), true);
    }

    /**
     * Répartit les gamelles de la semaine : chaque midi de travail est nourri par un soir des 1 à 2 jours
     * précédents (2 midis au plus par soir), ce qui libère des « soirs plaisir » sans contrainte de transport.
     */
    public static function planGamelles($sem, $aRemplir) {
        $maxJ = max(1, min(3, intval(config::byKey('gamelle_max', 'repas', 2))));
        $nbPlaisir = max(0, min(7, intval(config::byKey('soirs_plaisir', 'repas', 3))));
        $libres = array_flip($aRemplir);
        $soirs = array();  // idx => array(jour, cap, fixe)
        $midis = array();  // idx => jour
        $parJour = array();
        foreach ($sem['slots'] as $idx => $s) {
            $parJour[$s['jour'] . '|' . $s['moment']] = $idx;
            if ($s['moment'] == 'soir' && !$s['mange'] && !$s['passe']) {
                if (isset($libres[$idx])) {
                    $soirs[$idx] = array('jour' => $s['jour'], 'cap' => $maxJ, 'fixe' => false);
                } elseif ($s['recette'] && self::gamelleAuto($s['recette']) && $s['pour_demain'] < $maxJ) {
                    $soirs[$idx] = array('jour' => $s['jour'], 'cap' => $maxJ - $s['pour_demain'], 'fixe' => true);
                }
            }
            if ($s['moment'] == 'midi' && isset($libres[$idx]) && repas::jourTravail($s['jour']) && !repas::invites($s) && !(($s['agenda'] ?? null) !== null && $s['agenda'] <= 0)) {
                $midis[$idx] = $s['jour'];
            }
        }
        $essai = function ($plaisir, $plusFrais) use ($soirs, $midis, $parJour, $maxJ) {
            $cap = array();
            $assign = array();
            $manque = 0;
            foreach ($midis as $im => $jour) {
                $ok = false;
                $ordre = $plusFrais ? range(1, $maxJ) : range($maxJ, 1);
                foreach ($ordre as $k) {
                    $key = date('Y-m-d', strtotime($jour . ' 12:00:00 -' . $k . ' day')) . '|soir';
                    if (!isset($parJour[$key])) continue;
                    $is = $parJour[$key];
                    if (!isset($soirs[$is]) || isset($plaisir[$is])) continue;
                    if (($cap[$is] ?? 0) >= $soirs[$is]['cap']) continue;
                    $cap[$is] = ($cap[$is] ?? 0) + 1;
                    $assign[$is][] = $im;
                    $ok = true;
                    break;
                }
                if (!$ok) $manque++;
            }
            return array($manque, $assign);
        };
        $meilleur = function ($plaisir) use ($essai) {
            $a = $essai($plaisir, true);
            $b = $essai($plaisir, false);
            return $b[0] < $a[0] ? $b : $a;
        };
        list($base) = $meilleur(array());
        // soirs plaisir : d'abord ceux qui ne privent aucune gamelle, plutôt en milieu de semaine
        $cands = array();
        foreach ($soirs as $is => $x) {
            if ($x['fixe']) continue;
            list($m) = $meilleur(array($is => true));
            $n = intval(date('N', strtotime($x['jour'])));
            $cands[] = array($is, $m - $base, $n >= 5 ? 0 : abs($n - 3) + 1);
        }
        usort($cands, function ($a, $b) { return $a[1] != $b[1] ? $a[1] - $b[1] : $a[2] - $b[2]; });
        $plaisir = array();
        foreach ($cands as $c) {
            if (count($plaisir) >= $nbPlaisir) break;
            $t = $plaisir;
            $t[$c[0]] = true;
            list($m) = $meilleur($t);
            if ($m <= $base) {
                $plaisir = $t;
            }
        }
        list(, $assign) = $meilleur($plaisir);
        $roles = array();
        $fixes = array();
        foreach ($soirs as $is => $x) {
            if ($x['fixe']) {
                if (!empty($assign[$is])) $fixes[$is] = $assign[$is];
                unset($assign[$is]);
                continue;
            }
            $roles[$is] = isset($plaisir[$is]) ? 'plaisir' : (!empty($assign[$is]) ? 'source' : 'libre');
        }
        return array('roles' => $roles, 'assign' => $assign, 'fixes' => $fixes);
    }

    public static function genererSemaine($offset = 0, $ecraser = false) {
        $plan = repas::getPlan();
        $prefs = repas::getPrefs();
        try {
            repasAssemblage::preparer(); // protéine + légumes + féculent du carnet qui vont ensemble
        } catch (Exception $e) {
            log::add('repas', 'warning', 'Assemblages : ' . $e->getMessage());
        }
        $sem = repas::semaine($offset);
        $recettes = repas::recettes();
        $perso = 0;
        foreach ($recettes as $r) {
            $perso += $r['origine'] != 'base' ? 1 : 0;
        }
        $pctAss = max(0, min(100, intval(config::byKey('pct_assemblages', 'repas', 60))));
        if (intval(config::byKey('base_actives', 'repas', 1)) == 0 && $perso >= 10) {
            // menus faits uniquement avec les recettes de la personne (gardées s'il y en a trop peu)
            $recettes = array_values(array_filter($recettes, function ($r) { return $r['origine'] != 'base'; }));
        }
        $ecart = max(0, intval(config::byKey('ecart_semaines', 'repas', 3)));
        $limite = date('Y-m-d', strtotime($sem['debut'] . ' -' . (7 * $ecart) . ' days'));
        $pctFav = max(0, min(100, intval(config::byKey('pct_favoris', 'repas', 50))));
        $maxO = intval($plan['regles']['max_oeufs']);
        $maxR = intval($plan['regles']['max_riches_midi']);

        // urgence du stock : 5 = périme aujourd'hui, 0 = dans 5 jours ou plus
        $urgence = array();
        foreach (repas::stock() as $s) {
            $u = 1;
            if ($s['dlc']) {
                $j = (strtotime($s['dlc']) - strtotime(date('Y-m-d'))) / 86400;
                $u = max(0, 5 - $j);
            }
            if ($s['reste']) {
                $u += 3;
            }
            $urgence[] = array('nom' => $s['nom'], 'u' => $u);
        }

        // ce qui est déjà fixé dans la semaine
        $nbO = 0;
        $nbR = 0;
        $utilises = array();
        $ingSemaine = array();
        $aRemplir = array();
        $nbFav = 0;
        $protSemaine = array();
        $nbAss = 0;
        $elemUtil = array(); // éléments d'assemblage déjà dans la semaine (id => jour)
        $noterElements = function ($r, $jour) use (&$elemUtil) {
            if (($r['type'] ?? '') == 'assemblage' && $r['composants'] !== '') {
                foreach (explode('-', $r['composants']) as $k => $id) {
                    $elemUtil[$k . ':' . intval($id)] = $jour;
                }
            }
        };
        foreach ($sem['slots'] as $idx => $s) {
            $garder = $s['mange'] || $s['passe'] || (!$ecraser && ($s['recette'] || $s['texte'] !== ''));
            if (!$garder && !empty($s['reste']) && $s['source_jour']) {
                // gamelle déjà cuisinée (soir validé) : on la garde
                $src = repas::menuRow($s['source_jour'], 'soir');
                $garder = $src !== null && intval($src['mange']) == 1;
            }
            if (!$garder && ($s['agenda'] ?? null) !== null && $s['agenda'] <= 0 && $s['force'] === null) {
                // l'agenda dit que personne ne mange à la maison : pas de repas à prévoir
                if ($s['recette'] || $s['texte'] !== '') {
                    repas::setMenu($s['jour'], $s['moment'], 0, '');
                }
                continue;
            }
            if ($garder) {
                if ($s['recette']) {
                    $r = $s['recette'];
                    $nbO += $r['proteine'] == 'oeufs' ? 1 : 0;
                    $nbR += ($r['riche'] && $s['moment'] == 'midi') ? 1 : 0;
                    $utilises[$r['id']] = $s['jour'];
                    $nbFav += intval($r['avis']) == 1 ? 1 : 0;
                    $protSemaine[$r['proteine']] = ($protSemaine[$r['proteine']] ?? 0) + 1;
                    $nbAss += ($r['type'] ?? '') == 'assemblage' ? 1 : 0;
                    $noterElements($r, $s['jour']);
                    foreach ($r['ingredients'] as $i) {
                        if (in_array($i['c'], array('l', 'p', 'g'), true)) {
                            $ingSemaine[] = $i['n'];
                        }
                    }
                }
            } else {
                $aRemplir[] = $idx;
            }
        }
        $cibleFav = (int) round(count($sem['slots']) * $pctFav / 100);
        $cibleAss = (int) round(count($sem['slots']) * $pctAss / 100);
        $places = array();
        $vides = 0;
        $nbGamelles = 0;

        // les gamelles des repas à refaire sont recalculées
        foreach ($aRemplir as $idx) {
            $s = $sem['slots'][$idx];
            if ($s['moment'] == 'midi' && !empty($s['reste'])) {
                repas::delierMidi($s['jour']);
            } elseif ($s['moment'] == 'soir' && $s['pour_demain'] > 0) {
                repas::setGamelle($s['jour'], 0);
            }
        }
        $sem = repas::semaine($offset);
        $repart = self::planGamelles($sem, $aRemplir);
        $roles = $repart['roles'];      // idx soir => 'plaisir' | 'source' | 'libre'
        $gamelleDe = $repart['assign']; // idx soir => liste des idx midi nourris par ce soir
        $sautes = array();
        foreach ($repart['fixes'] as $idxSoir => $midis) {
            // soir déjà choisi qui se transporte : il nourrit aussi des midis
            foreach ($midis as $im) {
                try {
                    repas::lierGamelle($sem['slots'][$idxSoir]['jour'], $sem['slots'][$im]['jour']);
                } catch (Exception $e) {
                    continue; // soir sans recette (supprimée depuis) : ce midi sera rempli normalement
                }
                $sautes[$im] = true;
                $nbGamelles++;
            }
        }
        $nbPlaisir = 0;

        foreach ($aRemplir as $rang => $idx) {
            if (isset($sautes[$idx])) continue;
            $s = $sem['slots'][$idx];
            $avecGamelle = isset($gamelleDe[$idx]) && count($gamelleDe[$idx]) > 0;
            $role = $roles[$idx] ?? 'libre';
            $we = in_array(intval(date('N', strtotime($s['jour']))), array(6, 7), true);
            $tmax = intval($we ? $prefs['temps_we'] : $prefs['temps_semaine']);
            if ($role == 'plaisir') {
                $tmax = max($tmax, intval($prefs['temps_we'])); // un peu plus de temps pour se faire plaisir
            }
            // essais successifs : strict, puis temps assoupli, puis répétition autorisée (jamais le même jour)
            $cands = array();
            foreach (array(array(true, false), array(false, false), array(false, true)) as $essai) {
                foreach (repas::recettesCompatibles($s['moment'], $recettes, true, $s['jour']) as $r) {
                    if (isset($utilises[$r['id']]) && (!$essai[1] || $utilises[$r['id']] === $s['jour'])) continue;
                    if (!$essai[1] && ($r['type'] ?? '') == 'assemblage') {
                        // même protéine ou mêmes légumes déjà dans la semaine : on varie
                        $c = explode('-', $r['composants']);
                        if (isset($elemUtil['0:' . intval($c[0] ?? 0)]) || isset($elemUtil['1:' . intval($c[1] ?? 0)])) continue;
                    }
                    if ($essai[0] && $r['temps'] !== null && intval($r['temps']) > 1.5 * $tmax) continue; // un peu plus long : pénalisé dans le score
                    if ($r['proteine'] == 'oeufs' && $nbO >= $maxO) continue;
                    if ($r['riche'] && $nbR >= $maxR) continue;
                    $cands[] = $r;
                }
                if (count($cands)) break;
            }
            if ($avecGamelle) {
                // pas d'œufs (compteraient deux fois) ni de poisson réchauffé au bureau
                $g = array_values(array_filter($cands, function ($r) { return self::gamelleAuto($r); }));
                if (count($g)) {
                    $cands = $g;
                } else {
                    $avecGamelle = false;
                }
            }
            $frais = array_filter($cands, function ($r) use ($limite) { return $r['derniere_date'] === null || $r['derniere_date'] < $limite; });
            if (count($frais) >= 2) {
                $cands = array_values($frais);
            }
            if (count($cands) == 0) {
                $vides++;
                continue;
            }
            $best = null;
            $bestScore = -INF;
            foreach ($cands as $r) {
                $score = 0;
                foreach ($r['ingredients'] as $i) {
                    foreach ($urgence as $st) {
                        if (repas::contient($i['n'], $st['nom']) || repas::contient($st['nom'], $i['n'])) {
                            $score += 1.2 * $st['u'] * ($rang < 4 ? 1.5 : 1);
                        }
                    }
                    if (in_array($i['c'], array('l', 'p'), true)) {
                        foreach ($ingSemaine as $n) {
                            if (repas::contient($i['n'], $n)) {
                                $score += 1.5; // finir les paquets entamés
                                break;
                            }
                        }
                    }
                }
                if (intval($r['avis']) == 1) {
                    $score += $nbFav < $cibleFav ? 4 : 1;
                }
                $estAss = ($r['type'] ?? '') == 'assemblage';
                if ($r['origine'] != 'base' && $r['origine'] != 'auto') {
                    $score += 3; // tes recettes (IA, web, à la main) passent devant celles fournies avec le plugin
                }
                if ($estAss) {
                    // part des repas assemblés (protéine + légumes + féculent) visée dans la semaine
                    $score += $nbAss < $cibleAss ? 3 : -1.5;
                    $c = explode('-', $r['composants']);
                    $fecVu = $elemUtil['2:' . intval($c[2] ?? 0)] ?? null;
                    if ($fecVu !== null) {
                        if ($s['moment'] == 'soir' && $fecVu == date('Y-m-d', strtotime($s['jour'] . ' -1 day'))) {
                            // même féculent que la veille au soir : cuit en une fois pour les deux soirs, ni bonus ni malus
                        } else {
                            $score -= 1.5; // même féculent déjà prévu : un autre si possible
                        }
                    }
                    if ($s['moment'] == 'soir' && $role == 'plaisir') {
                        $score -= 3; // soir plaisir : un vrai plat
                    }
                }
                $score += 0.4 * intval($r['note'] ?? 0);
                if ($r['temps'] !== null && intval($r['temps']) > $tmax) {
                    $score -= 0.08 * (intval($r['temps']) - $tmax);
                }
                if (in_array($r['proteine'], array('poisson_blanc', 'fruits_de_mer', 'poisson_gras'), true)) {
                    $score += $rang < 5 ? 1.5 : -1.5; // poisson frais en début de semaine
                }
                $score -= 2 * ($protSemaine[$r['proteine']] ?? 0); // varier les protéines
                if ($s['moment'] == 'soir') {
                    // le soir : le moins possible d'aliments à IG élevé… sauf les soirs plaisir, où pizza, burger, fish and chips restent permis
                    $score -= ($role == 'plaisir' ? 0.5 : 3) * intval($r['ig_soir'] ?? 0);
                }
                if ($s['moment'] == 'soir' && $role == 'plaisir') {
                    // soir plaisir : recettes « plaisir », aimées, bien notées, ou à manger tout de suite
                    $score += !empty($r['plaisir']) ? 4 : 0;
                    $score += intval($r['avis']) == 1 ? 2 : 0;
                    $score += 0.5 * intval($r['note'] ?? 0);
                    $score += intval($r['gamelle'] ?? 1) == 0 ? 1.5 : 0;
                } elseif (!empty($r['plaisir'])) {
                    $score -= 1.5; // on les garde pour les soirs plaisir
                }
                if ($s['moment'] == 'soir' && $role == 'source' && !$avecGamelle && intval($r['gamelle'] ?? 1) == 0) {
                    $score -= 1;
                }
                $score += mt_rand(0, 100) / 200; // un peu de variété
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = $r;
                }
            }
            repas::setMenu($s['jour'], $s['moment'], $best['id']);
            if (($best['type'] ?? '') == 'assemblage') {
                $nbAss++;
                $noterElements($best, $s['jour']);
            }
            $note = '';
            if ($avecGamelle) {
                $jm = array();
                foreach ($gamelleDe[$idx] as $im) {
                    try {
                        repas::lierGamelle($s['jour'], $sem['slots'][$im]['jour']);
                    } catch (Exception $e) {
                        continue;
                    }
                    $sautes[$im] = true;
                    $nbGamelles++;
                    $jm[] = $sem['slots'][$im]['label'];
                }
                $protSemaine[$best['proteine']] = ($protSemaine[$best['proteine']] ?? 0) + count($jm);
                $note = ' (+ gamelle ' . implode(', ', $jm) . ')';
            } elseif ($s['moment'] == 'soir' && $role == 'plaisir') {
                $nbPlaisir++;
                $note = ' (soir plaisir)';
            }
            $utilises[$best['id']] = $s['jour'];
            $nbO += $best['proteine'] == 'oeufs' ? 1 : 0;
            $nbR += ($best['riche'] && $s['moment'] == 'midi') ? 1 : 0;
            $nbFav += intval($best['avis']) == 1 ? 1 : 0;
            $protSemaine[$best['proteine']] = ($protSemaine[$best['proteine']] ?? 0) + 1;
            foreach ($best['ingredients'] as $i) {
                if (in_array($i['c'], array('l', 'p', 'g'), true)) {
                    $ingSemaine[] = $i['n'];
                }
            }
            $places[] = $s['label'] . ' ' . $s['moment'] . ' : ' . $best['nom'] . $note;
        }
        $apres = repas::semaine($offset);
        $txt = count($places) . ' repas placés, ' . $nbGamelles . ' gamelle(s) pour le travail, ' . $nbPlaisir . ' soir(s) plaisir, ' . $nbFav . ' favoris';
        if ($vides) {
            $txt .= '. ' . $vides . ' repas sans recette possible (demande à l\'IA d\'ajouter des recettes)';
        }
        if (count($apres['alertes'])) {
            $txt .= '. Alertes : ' . implode(' ; ', $apres['alertes']);
        }
        config::save('gen_rapport', $txt, 'repas');
        log::add('repas', 'info', 'Génération : ' . $txt . ' — ' . implode(' | ', $places));
        return $txt;
    }

    /**
     * Le menu suit l'agenda, chaque heure, sur les 7 prochains jours :
     * - personne à la maison pour un repas prévu : le plat est déplacé vers un repas libre plus tard dans la semaine
     *   (les courses sont peut-être faites), sinon retiré ; ses gamelles sont recalculées ;
     * - un repas redevient possible (absence annulée) : il est complété ;
     * - le nombre de personnes change (invités…) : la liste de courses est recalculée.
     */
    public static function adapterAgenda() {
        $sig = array();
        $slots = array();
        foreach (array(0, 1) as $off) {
            foreach (repas::semaine($off)['slots'] as $x) {
                if ($x['jour'] >= date('Y-m-d') && $x['jour'] <= date('Y-m-d', strtotime('+6 days'))) {
                    $slots[$x['jour'] . '|' . $x['moment']] = $x;
                    $sig[] = $x['jour'] . $x['moment'] . '=' . json_encode($x['agenda']);
                }
            }
        }
        $sig = md5(implode(';', $sig));
        if ($sig === config::byKey('agenda_sig', 'repas', '')) {
            return; // rien n'a bougé dans l'agenda
        }
        $premiere = config::byKey('agenda_sig', 'repas', '') === '';
        config::save('agenda_sig', $sig, 'repas');
        $heure = intval(date('G'));
        $notes = array();
        foreach ($slots as $cle => $s) {
            $passe = $s['jour'] == date('Y-m-d') && (($s['moment'] == 'midi' && $heure >= 14) || $heure >= 21);
            if ($s['agenda'] === null || $s['agenda'] > 0 || $s['force'] !== null || $s['mange'] || $passe || !$s['recette']) {
                continue;
            }
            $r = $s['recette'];
            if (!empty($s['reste'])) {
                repas::delierMidi($s['jour']); // gamelle d'un midi où il n'est pas là : plus besoin
                $notes[] = $s['label'] . ' midi : pas de gamelle (agenda)';
                continue;
            }
            if ($s['moment'] == 'soir' && $s['pour_demain'] > 0) {
                repas::setGamelle($s['jour'], 0); // ce soir-là personne ne cuisine : les midis seront préparés autrement
            }
            // un repas libre plus tard, au même moment de préférence, où il est là et où le plat convient
            $cible = null;
            foreach (array($s['moment'], $s['moment'] == 'midi' ? 'soir' : 'midi') as $m) {
                foreach ($slots as $t) {
                    if ($t['jour'] <= $s['jour'] || $t['moment'] != $m || $t['recette'] || $t['texte'] !== '' || $t['mange'] || ($t['agenda'] !== null && $t['agenda'] <= 0)) {
                        continue;
                    }
                    if (count(repas::recettesCompatibles($m, array($r), true, $t['jour']))) {
                        $cible = $t;
                        break 2;
                    }
                }
            }
            repas::setMenu($s['jour'], $s['moment'], 0, '');
            if ($cible !== null) {
                repas::setMenu($cible['jour'], $cible['moment'], $r['id']);
                $slots[$cible['jour'] . '|' . $cible['moment']]['recette'] = $r;
                $notes[] = $s['label'] . ' ' . $s['moment'] . ' : personne (agenda), « ' . $r['nom'] . ' » déplacé à ' . $cible['label'] . ' ' . $cible['moment'];
            } else {
                $notes[] = $s['label'] . ' ' . $s['moment'] . ' : personne (agenda), « ' . $r['nom'] . ' » retiré';
            }
        }
        // repas redevenus possibles, midis sans gamelle : complétés ; puis courses à jour (ce qui est coché reste)
        try {
            if (!$premiere) {
                $rapport = self::genererSemaine(0, false);
                if (strpos($rapport, '0 repas placés') !== 0) {
                    $notes[] = 'complété : ' . $rapport;
                }
            }
        } catch (Exception $e) {
            log::add('repas', 'warning', 'Agenda, compléter la semaine : ' . $e->getMessage());
        }
        foreach (array(0, 1) as $off) {
            $d = repas::semaine($off)['debut'];
            if ($d <= date('Y-m-d', strtotime('+6 days'))) {
                repasCourses::generer($d);
            }
        }
        $txt = 'Agenda changé : ' . (count($notes) ? implode(' ; ', $notes) : 'nombre de couverts mis à jour') . '. Liste de courses recalculée.';
        if (!$premiere) {
            self::setEtat($txt);
        }
    }
}
