<?php
/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Repas « assemblés » : une protéine + un légume + un féculent, chacun écrit pour 1 portion au plan,
 * combinés selon leur famille de goût. Un assemblage est enregistré comme une recette (type « assemblage »)
 * dont les ingrédients et les étapes sont ceux de ses trois éléments : menu, gamelles, courses et apports
 * fonctionnent comme pour un plat complet.
 */
class repasAssemblage {

    /** Sortes de recettes du carnet */
    public static $_types = array(
        'plat' => 'Plat complet',
        'proteine' => 'Protéine',
        'legume' => 'Légumes',
        'feculent' => 'Féculent',
        'sauce' => 'Sauce',
        'entree' => 'Entrée',
        'assemblage' => 'Assemblage',
    );

    /** Familles de goût : seules les familles proches sont associées */
    public static $_familles = array(
        'neutre' => 'Passe-partout',
        'francais' => 'Français',
        'mediterraneen' => 'Méditerranéen',
        'oriental' => 'Oriental (Maghreb, Liban)',
        'indien' => 'Indien',
        'asiatique' => 'Asiatique',
        'mexicain' => 'Mexicain',
    );

    private static $_proches = array(
        'francais|mediterraneen' => 2,
        'mediterraneen|oriental' => 2,
        'indien|oriental' => 1,
        'asiatique|indien' => 1,
        'mediterraneen|mexicain' => 1,
    );

    /** Ce qui compose un repas : le reste du carnet, ce sont des éléments à assembler */
    public static function estRepas($r) {
        return !in_array($r['type'] ?? 'plat', array('proteine', 'legume', 'feculent', 'sauce', 'entree'), true);
    }

    public static function estElement($r) {
        return !self::estRepas($r);
    }

    /** 3 = même famille, 2 = passe-partout ou très proches, 1 = proches, 0 = ne vont pas ensemble */
    public static function affinite($a, $b) {
        $a = $a ?: 'neutre';
        $b = $b ?: 'neutre';
        if ($a === $b) {
            return 3;
        }
        if ($a === 'neutre' || $b === 'neutre') {
            return 2;
        }
        $k = strcmp($a, $b) < 0 ? $a . '|' . $b : $b . '|' . $a;
        return self::$_proches[$k] ?? 0;
    }

    /** Poids d'une portion de sauce (g), d'après ses ingrédients */
    public static function poidsSauce($s) {
        $g = 0;
        foreach ((array) ($s['ingredients'] ?? array()) as $i) {
            $x = isset($i['q']) && $i['q'] !== null ? repas::grammes($i['q'], (string) ($i['u'] ?? ''), (string) $i['n']) : null;
            $g += $x !== null ? $x : 0;
        }
        return max(20, round($g / 5) * 5);
    }

    /**
     * Ingrédients, nom, étapes… d'un assemblage, à partir de ses éléments (recettes décodées).
     * v12.5 : une sauce du carnet en plus, facultative ; elle reste une seule ligne (« Sauce tomate basilic maison 120 g »),
     * détaillée en ingrédients bruts au moment de servir (courses, apports) : modifier la sauce change tous ses repas.
     */
    public static function construire($p, $l, $f, $s = null) {
        $min1 = function ($s) {
            return mb_strtolower(mb_substr($s, 0, 1)) . mb_substr($s, 1);
        };
        $nom = $p['nom'] . ' + ' . $min1($l['nom']) . ' + ' . $min1($f['nom']) . ($s !== null ? ', ' . $min1($s['nom']) : '');
        $ings = array();
        $place = array();
        foreach (array($p, $l, $f) as $x) {
            foreach ((array) $x['ingredients'] as $i) {
                $u = (string) ($i['u'] ?? '');
                $cle = repas::norm($i['n']) . '|' . $u;
                if (isset($place[$cle]) && $i['q'] !== null && $ings[$place[$cle]]['q'] !== null) {
                    $ings[$place[$cle]]['q'] += floatval($i['q']); // même ingrédient dans deux éléments (huile, ail…) : additionné
                    continue;
                }
                $place[$cle] = count($ings);
                $ings[] = array('q' => $i['q'] ?? null, 'u' => $u, 'n' => $i['n'], 'c' => $i['c'] ?? repas::categorieIngredient($i['n']));
            }
        }
        if ($s !== null) {
            $ings[] = array('q' => self::poidsSauce($s), 'u' => 'g', 'n' => $s['nom'], 'c' => 'a');
        }
        $etapes = array();
        foreach (array($p, $l, $f) as $x) {
            $e = trim((string) $x['etapes']);
            $etapes[] = $x['nom'] . ' :' . ($e !== '' ? "\n" . $e : ' cuisson simple.');
        }
        $moments = array($p['moment'], $l['moment'], $f['moment']);
        $midi = !in_array('soir', $moments, true);
        $soir = !in_array('midi', $moments, true) && !$p['riche'];
        $moment = $midi && $soir ? 'tous' : ($midi ? 'midi' : 'soir');
        $temps = array_filter(array($p['temps'], $l['temps'], $f['temps']), function ($t) { return $t !== null; });
        return array(
            'nom' => mb_substr($nom, 0, 250),
            'moment' => $moment,
            'possible' => $midi || $soir,
            'proteine' => $p['proteine'],
            'temps' => count($temps) ? max(array_map('intval', $temps)) + 5 : null, // les trois cuissent en même temps
            'ingredients' => $ings,
            'etapes' => "Les trois éléments se préparent en même temps.\n\n" . implode("\n\n", $etapes),
            'gamelle' => (intval($p['gamelle'] ?? 1) && intval($l['gamelle'] ?? 1) && intval($f['gamelle'] ?? 1)) ? 1 : 0,
            'famille' => ($p['famille'] ?? '') ?: (($l['famille'] ?? '') ?: 'neutre'),
            'composants' => intval($p['id']) . '-' . intval($l['id']) . '-' . intval($f['id']) . ($s !== null ? '-' . intval($s['id']) : ''),
        );
    }

    /** Élément déjà en sauce (crème, coco, tomate, marinade au yaourt, laqué…) : pas besoin d'en ajouter une */
    public static function dejaEnSauce($x) {
        $t = repas::norm(($x['etapes'] ?? '') . ' ' . implode(' ', array_column((array) ($x['ingredients'] ?? array()), 'n')));
        return (bool) preg_match('/\b(sauce|creme|lait de coco|coulis|concasse|passata|yaourt|fromage blanc|bechamel|pesto|teriyaki|laque|nappe|napper|mijote|curry|tomates? pelee|jus de cuisson|deglace)\b/', $t);
    }

    /** Une sauce rend-elle ce repas meilleur ? Oui si ni la protéine ni les légumes n'en ont déjà une */
    public static function aBesoinDeSauce($p, $l) {
        return !self::dejaEnSauce($p) && !self::dejaEnSauce($l);
    }

    private static function utilisable($r) {
        return $r['statut'] == 'valide' && intval($r['avis']) >= 0 && count($r['alertes']) == 0;
    }

    /** Éléments du carnet, rangés par sorte */
    public static function elements($recettes = null) {
        if ($recettes === null) {
            $recettes = repas::recettes();
        }
        $out = array('proteine' => array(), 'legume' => array(), 'feculent' => array(), 'sauce' => array());
        foreach ($recettes as $r) {
            if (isset($out[$r['type'] ?? '']) && self::utilisable($r)) {
                $out[$r['type']][intval($r['id'])] = $r;
            }
        }
        return $out;
    }

    /**
     * Prépare les assemblages proposés à la génération : pour chaque protéine, les légumes qui vont le mieux avec
     * (famille, saison, préférés, pas trop récents) et le féculent qui va avec, à IG bas pour le soir.
     * Les anciens assemblages automatiques jamais servis sont remplacés. Renvoie le nombre d'assemblages disponibles.
     */
    public static function preparer($nbLegumes = 3) {
        $recettes = repas::recettes();
        $el = self::elements($recettes);
        $existants = array();
        foreach ($recettes as $r) {
            if (($r['type'] ?? '') == 'assemblage' && $r['composants']) {
                $existants[$r['composants']] = $r;
            }
        }
        $garder = array();
        if (count($el['proteine']) && count($el['legume']) && count($el['feculent'])) {
            $saison = repasGen::saison(intval(date('n')));
            $recent = date('Y-m-d', strtotime('-7 days'));
            $score = function ($x, $aff) use ($saison, $recent) {
                $s = 2 * $aff + (intval($x['avis']) == 1 ? 2 : 0) + 0.3 * intval($x['note'] ?? 0) + mt_rand(0, 150) / 100;
                foreach ($saison as $leg) {
                    if (repas::contient($x['nom'], $leg)) {
                        $s += 2;
                        break;
                    }
                }
                if ($x['derniere_date'] !== null && $x['derniere_date'] >= $recent) {
                    $s -= 1.5;
                }
                return $s;
            };
            foreach ($el['proteine'] as $p) {
                $ls = array();
                foreach ($el['legume'] as $l) {
                    $a = self::affinite($p['famille'] ?? '', $l['famille'] ?? '');
                    if ($a > 0) {
                        $ls[] = array($score($l, $a), $l);
                    }
                }
                usort($ls, function ($a, $b) { return $b[0] <=> $a[0]; });
                foreach (array_slice($ls, 0, max(1, intval($nbLegumes))) as $x) {
                    $l = $x[1];
                    $fs = array();
                    foreach ($el['feculent'] as $f) {
                        $a = min(self::affinite($p['famille'] ?? '', $f['famille'] ?? ''), self::affinite($l['famille'] ?? '', $f['famille'] ?? ''));
                        if ($a > 0) {
                            $fs[] = array($score($f, $a), $f);
                        }
                    }
                    if (!count($fs)) {
                        continue;
                    }
                    usort($fs, function ($a, $b) { return $b[0] <=> $a[0]; });
                    $fMidi = $fs[0][1];
                    $fSoir = null;
                    foreach ($fs as $y) {
                        if (intval($y[1]['ig_soir'] ?? 0) == 0 && $y[1]['moment'] != 'midi') {
                            $fSoir = $y[1];
                            break;
                        }
                    }
                    $choix = array();
                    if ($fSoir !== null && intval($fSoir['id']) == intval($fMidi['id'])) {
                        $choix[] = array($fMidi, null);
                    } else {
                        $choix[] = array($fMidi, 'midi');
                        if ($fSoir !== null && !$p['riche']) {
                            $choix[] = array($fSoir, 'soir');
                        }
                    }
                    // sauce du carnet qui va avec, quand elle rend le repas meilleur (protéine et légumes sans sauce)
                    $sauce = null;
                    if (count($el['sauce']) && self::aBesoinDeSauce($p, $l)) {
                        $ss = array();
                        foreach ($el['sauce'] as $sc) {
                            $a = min(self::affinite($p['famille'] ?? '', $sc['famille'] ?? ''), self::affinite($l['famille'] ?? '', $sc['famille'] ?? ''));
                            if ($a >= 2) {
                                $ss[] = array($score($sc, $a), $sc);
                            }
                        }
                        usort($ss, function ($a, $b) { return $b[0] <=> $a[0]; });
                        $sauce = count($ss) ? $ss[0][1] : null;
                    }
                    foreach ($choix as $c) {
                        $a = self::construire($p, $l, $c[0], $sauce);
                        if (!$a['possible']) {
                            continue;
                        }
                        if ($c[1] !== null && ($a['moment'] == 'tous' || $a['moment'] == $c[1])) {
                            $a['moment'] = $c[1];
                        }
                        $garder[$a['composants']] = true;
                        self::enregistrer($a, $existants[$a['composants']] ?? null, 'auto');
                    }
                }
            }
        }
        // assemblages automatiques plus proposés : retirés s'ils n'ont jamais été servis ni prévus
        foreach ($existants as $k => $r) {
            if (($r['origine'] ?? '') != 'auto' || isset($garder[$k])) {
                continue;
            }
            self::retirerSiInutile(intval($r['id']));
        }
        return count($garder);
    }

    /** Écrit un assemblage (nouveau ou mis à jour). Renvoie son id. */
    public static function enregistrer($a, $existant = null, $origine = 'auto') {
        $v = array(
            'nom' => $a['nom'], 'moment' => $a['moment'], 'proteine' => $a['proteine'], 'temps' => $a['temps'],
            'ing' => json_encode(repas::normaliserIngs($a['ingredients']), JSON_UNESCAPED_UNICODE),
            'etapes' => $a['etapes'], 'gamelle' => $a['gamelle'], 'famille' => $a['famille'], 'composants' => $a['composants'],
        );
        if ($existant !== null) {
            $v['id'] = intval($existant['id']);
            DB::Prepare("UPDATE repas_recette SET nom = :nom, moment = :moment, proteine = :proteine, temps = :temps, ingredients = :ing, etapes = :etapes,
                gamelle = :gamelle, famille = :famille, composants = :composants WHERE id = :id", $v, DB::FETCH_TYPE_ROW);
            return $v['id'];
        }
        $v['origine'] = $origine;
        DB::Prepare("INSERT INTO repas_recette (nom, moment, proteine, temps, ingredients, etapes, source, commentaire, statut, origine, gamelle, plaisir, type, famille, composants, cree)
            VALUES (:nom, :moment, :proteine, :temps, :ing, :etapes, '', '', 'valide', :origine, :gamelle, 0, 'assemblage', :famille, :composants, NOW())", $v, DB::FETCH_TYPE_ROW);
        $row = DB::Prepare("SELECT MAX(id) AS id FROM repas_recette", array(), DB::FETCH_TYPE_ROW);
        return intval($row['id']);
    }

    /** Assemblage choisi à la main (gardé même s'il n'est plus proposé par la génération) */
    public static function composer($idP, $idL, $idF, $strict = false, $idS = 0) {
        $p = repas::recette($idP);
        $l = repas::recette($idL);
        $f = repas::recette($idF);
        $s = intval($idS) > 0 ? repas::recette($idS) : null;
        if ($p === null || $l === null || $f === null || ($p['type'] ?? '') != 'proteine' || ($l['type'] ?? '') != 'legume' || ($f['type'] ?? '') != 'feculent') {
            throw new Exception('Choisis une protéine, un légume et un féculent du carnet');
        }
        if (intval($idS) > 0 && ($s === null || ($s['type'] ?? '') != 'sauce')) {
            throw new Exception('Cette sauce n\'est pas dans le carnet');
        }
        if ($strict && $s !== null && (self::affinite($p['famille'], $s['famille']) == 0 || self::affinite($l['famille'], $s['famille']) == 0)) {
            throw new Exception('Cette sauce ne va pas avec ces éléments (' . ($s['famille'] ?: 'neutre') . ')');
        }
        if ($strict && (self::affinite($p['famille'], $l['famille']) == 0 || self::affinite($p['famille'], $f['famille']) == 0 || self::affinite($l['famille'], $f['famille']) == 0)) {
            throw new Exception('Ces éléments ne sont pas de familles de goût qui vont ensemble (' . ($p['famille'] ?: 'neutre') . ', ' . ($l['famille'] ?: 'neutre') . ', ' . ($f['famille'] ?: 'neutre') . ')');
        }
        $a = self::construire($p, $l, $f, $s);
        if (!$a['possible']) {
            throw new Exception('Ces éléments ne se servent pas au même moment (midi / soir)');
        }
        $ex = DB::Prepare("SELECT id, origine FROM repas_recette WHERE type = 'assemblage' AND composants = :c", array('c' => $a['composants']), DB::FETCH_TYPE_ROW);
        if (is_array($ex) && count($ex)) {
            if ($ex['origine'] == 'auto') {
                DB::Prepare("UPDATE repas_recette SET origine = 'manuel' WHERE id = :id", array('id' => $ex['id']), DB::FETCH_TYPE_ROW);
            }
            return intval($ex['id']);
        }
        return self::enregistrer($a, null, 'manuel');
    }

    /** Un élément a changé : ses assemblages sont recalculés */
    public static function rafraichir($idElement) {
        $id = intval($idElement);
        $rows = DB::Prepare("SELECT * FROM repas_recette WHERE type = 'assemblage' AND composants IS NOT NULL", array(), DB::FETCH_TYPE_ALL);
        foreach ((array) $rows as $row) {
            $ids = array_map('intval', explode('-', (string) $row['composants']));
            if (!in_array(count($ids), array(3, 4), true) || !in_array($id, $ids, true)) {
                continue;
            }
            $p = repas::recette($ids[0]);
            $l = repas::recette($ids[1]);
            $f = repas::recette($ids[2]);
            $s = isset($ids[3]) ? repas::recette($ids[3]) : null;
            if ($p === null || $l === null || $f === null || (isset($ids[3]) && $s === null)) {
                self::retirerSiInutile(intval($row['id']));
                continue;
            }
            $a = self::construire($p, $l, $f, $s);
            self::enregistrer($a, $row);
        }
    }

    /** Un élément est supprimé : ses assemblages partent (gardés en archive s'ils ont déjà été cuisinés) */
    public static function elementSupprime($idElement) {
        $id = intval($idElement);
        $rows = DB::Prepare("SELECT id, composants FROM repas_recette WHERE type = 'assemblage'", array(), DB::FETCH_TYPE_ALL);
        foreach ((array) $rows as $row) {
            if (in_array($id, array_map('intval', explode('-', (string) $row['composants'])), true)) {
                self::retirerSiInutile(intval($row['id']), true);
            }
        }
    }

    private static function retirerSiInutile($id, $archiver = false) {
        $r = DB::Prepare("SELECT nb_fait FROM repas_recette WHERE id = :id", array('id' => $id), DB::FETCH_TYPE_ROW);
        $prevu = DB::Prepare("SELECT COUNT(*) AS n FROM repas_menu WHERE recette_id = :id AND (mange = 1 OR jour >= CURDATE())", array('id' => $id), DB::FETCH_TYPE_ROW);
        if (is_array($r) && intval($r['nb_fait']) == 0 && intval($prevu['n'] ?? 0) == 0) {
            DB::Prepare("DELETE FROM repas_recette WHERE id = :id", array('id' => $id), DB::FETCH_TYPE_ROW);
        } elseif ($archiver) {
            DB::Prepare("UPDATE repas_recette SET statut = 'archive' WHERE id = :id", array('id' => $id), DB::FETCH_TYPE_ROW);
        }
    }

    /**
     * Élément écrit par l'IA ou à la main : sa partie principale ramenée à 1 portion du plan (midi) :
     * 150 g de protéine, 150 g de légumes, la part de féculent du midi.
     */
    public static function ajusterElement($ings, $type) {
        $ings = array_values(repas::normaliserIngs($ings));
        $cb = repas::cibles('midi');
        $b = repas::bilan($ings);
        $actuel = $type == 'proteine' ? $b['prot'] : ($type == 'legume' ? $b['vert'] + $b['sucre'] + min($b['arom'], repas::AROMATES_MAX) : $b['fec']);
        $cible = $type == 'proteine' ? $cb['p'] : ($type == 'legume' ? $cb['l'] : $cb['f']);
        if ($actuel <= 0 || abs($cible / $actuel - 1) < 0.08) {
            return $ings;
        }
        $k = max(0.1, min(10, $cible / $actuel));
        foreach ($ings as &$i) {
            if ($i['q'] !== null) {
                $i['q'] = repas::arrondi(floatval($i['q']) * $k, (string) $i['u'], (string) $i['n']);
            }
        }
        unset($i);
        return $ings;
    }
}
