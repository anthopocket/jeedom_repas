<?php
/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Agent « Repas » : l'IA compose le menu de la semaine en plusieurs tours.
 * À chaque tour elle demande UN outil (regarder le frigo, chercher dans le carnet, assembler, vérifier, enregistrer) ;
 * le plugin l'exécute et lui renvoie le résultat. Elle ne peut rien faire d'autre que ces outils, et le plugin vérifie
 * chaque règle du plan avant d'enregistrer. Si elle n'enregistre rien, le menu calculé par le plugin reste.
 *
 * Le dialogue passe par un JSON simple ({"pensee","outil","args"}) : il marche avec toutes les IA du plugin
 * (Ollama par le plugin Agent Ollama), même celles qui ne savent pas appeler des outils.
 */
class repasAgent {

    /** Contexte de la semaine en cours de composition */
    private static $c = null;
    private static $journal = array();

    public static function outils() {
        return array(
            'lire_frigo' => array('args' => '{}', 'quoi' => "ce qu'il y a au frigo, au congélateur et au placard, avec ce qui périme bientôt et les restes"),
            'chercher_recettes' => array('args' => '{"moment":"midi|soir","sorte":"plat|assemblage|proteine|legume|feculent|sauce","texte":"mot à chercher","proteine":"volaille|poisson_blanc|…"}',
                'quoi' => "recettes du carnet permises (tous les champs sont facultatifs) ; 20 au plus. « proteine », « legume », « feculent », « sauce » : éléments à assembler avec l'outil assembler"),
            'voir_recette' => array('args' => '{"id":12}', 'quoi' => "ingrédients d'une recette"),
            'assembler' => array('args' => '{"proteine":3,"legume":7,"feculent":9,"sauce":12}', 'quoi' => "crée un repas assemblé à partir de 3 éléments du carnet, plus une sauce du carnet (\"sauce\" facultatif) quand la protéine et les légumes n'en ont pas déjà une et que le repas serait sec ou fade sans, et renvoie son numéro (à utiliser ensuite dans le menu). Une même sauce sur 2 repas de la semaine se cuisine une seule fois"),
            'verifier_menu' => array('args' => '{"menu":[{"repas":"R1","id":12}]}', 'quoi' => "vérifie des choix par rapport au plan et aux règles de la semaine, sans rien enregistrer"),
            'enregistrer_menu' => array('args' => '{"menu":[{"repas":"R1","id":12,"pourquoi":"raison courte"}]}', 'quoi' => "enregistre les choix valides (les autres repas gardent le calcul du plugin) et prépare la liste de courses"),
            'noter' => array('args' => '{"texte":"ce qu\'il faut retenir sur lui","preuve":"d\'où tu le tires"}', 'quoi' => "ajoute une note à ta mémoire (" . repasMemoire::MAX . " au plus)"),
            'corriger' => array('args' => '{"id":"M3","texte":"nouvelle version","preuve":"…"}', 'quoi' => "corrige ou regroupe une de tes notes"),
            'oublier' => array('args' => '{"id":"M3"}', 'quoi' => "supprime une de tes notes qui ne se vérifie plus"),
            'fini' => array('args' => '{"resume":"la semaine en deux phrases"}', 'quoi' => "termine ton travail"),
        );
    }

    /* ------------------------------------------------------------------ préparation */

    /** Prépare la semaine : menu sûr calculé par le plugin, repas que l'agent peut changer (R1, R2…) */
    private static function preparer($offset, $refaire) {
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
        $libres = array();
        $n = 0;
        foreach ($sem['slots'] as $idx => $s) {
            if (isset($fixe[$s['jour'] . '|' . $s['moment']]) || !$s['recette'] || !empty($s['reste'])) {
                continue;
            }
            $libres['R' . (++$n)] = $idx;
        }
        $plan = repas::getPlan();
        self::$c = array(
            'offset' => $offset, 'sem' => $sem, 'parId' => $parId, 'libres' => $libres, 'fixe' => $fixe,
            'maxO' => intval($plan['regles']['max_oeufs']), 'maxR' => intval($plan['regles']['max_riches_midi']),
            'prefs' => repas::getPrefs(), 'enregistre' => false, 'choix' => array(), 'memoire' => array(),
        );
    }

    private static function nomCourt($r) {
        return '#' . $r['id'] . ' ' . ($r['nom_adapte'] ?? $r['nom']);
    }

    /** La semaine telle que l'agent la voit */
    private static function texteSemaine() {
        $c = self::$c;
        $code = array_flip($c['libres']);
        $out = '';
        foreach ($c['sem']['slots'] as $idx => $s) {
            $quand = $s['label'] . ' ' . $s['moment'];
            if (!empty($s['reste'])) {
                $out .= '- ' . $quand . ' : gamelle du ' . date('d/m', strtotime($s['source_jour'])) . " soir (suit le plat de ce soir-là)\n";
                continue;
            }
            if (!isset($code[$idx]) && ($s['agenda'] ?? null) !== null && $s['agenda'] <= 0) {
                $out .= '- ' . $quand . " : personne à la maison (agenda), pas de repas\n";
                continue;
            }
            if (!isset($code[$idx])) {
                $out .= '- ' . $quand . ' : ' . ($s['recette'] ? self::nomCourt($s['recette']) : ($s['texte'] !== '' ? $s['texte'] : 'rien')) . " (déjà décidé, ne pas changer)\n";
                continue;
            }
            $info = array();
            if (!empty($s['enfant'])) $info[] = 'avec son fils';
            if ($s['moment'] == 'midi' && repas::jourTravail($s['jour']) && !repas::invites($s)) $info[] = 'au travail';
            if (($ic = repas::infoCouverts($s)) !== '') $info[] = $ic;
            if ($s['moment'] == 'soir' && $s['pour_demain'] > 0) $info[] = 'cuisiné en plus pour ' . $s['pour_demain'] . ' gamelle(s) : plat transportable obligatoire';
            $we = in_array(intval(date('N', strtotime($s['jour']))), array(6, 7), true);
            $info[] = 'max ' . intval($we ? $c['prefs']['temps_we'] : $c['prefs']['temps_semaine']) . ' min';
            $out .= '- ' . $code[$idx] . ' | ' . $quand . ' | ' . implode(', ', $info) . ' | calcul du plugin : ' . self::nomCourt($s['recette']) . "\n";
        }
        return $out;
    }

    /* ------------------------------------------------------------------ outils */

    private static function executer($outil, $a) {
        $a = is_array($a) ? $a : array();
        switch ($outil) {
            case 'lire_frigo':
                $l = array();
                foreach (repas::stock() as $st) {
                    $l[] = $st['nom'] . ' ' . rtrim(rtrim(number_format(floatval($st['quantite']), 1, ',', ''), '0'), ',') . ' ' . $st['unite']
                        . ' (' . $st['lieu'] . ($st['dlc'] ? ', périme le ' . date('d/m', strtotime($st['dlc'])) : '') . ($st['reste'] ? ', reste' : '') . ')';
                }
                if (!count($l)) return 'Rien de noté dans le stock.';
                $sp = array();
                foreach (repasCourses::surplus() as $x) {
                    $sp[] = $x['nom'] . ' : ' . $x['reste'] . ($x['unite'] !== 'u' ? ' ' . $x['unite'] : '') . ' pas encore prévus avant le ' . date('d/m', strtotime($x['dlc']));
                }
                return implode("\n", array_slice($l, 0, 40)) . (count($sp) ? "\nÀ caser en priorité (paquet entamé, sinon il partira au congélateur) :\n" . implode("\n", $sp) : '');

            case 'chercher_recettes':
                return self::chercher($a);

            case 'voir_recette':
                $r = self::$c['parId'][intval($a['id'] ?? 0)] ?? null;
                if ($r === null) return 'Recette introuvable.';
                $ings = array();
                foreach ((array) ($r['ing_adaptes'] ?? $r['ingredients']) as $i) {
                    $ings[] = trim(repas::texteQuantite($i) . ' ' . $i['n']);
                }
                return self::nomCourt($r) . ' (' . $r['moment'] . ($r['temps'] ? ', ' . $r['temps'] . ' min' : '') . ') : ' . implode(' ; ', $ings);

            case 'assembler':
                $id = repasAssemblage::composer($a['proteine'] ?? 0, $a['legume'] ?? 0, $a['feculent'] ?? 0, true, $a['sauce'] ?? 0);
                $r = repas::recette($id);
                self::$c['parId'][$id] = $r;
                return 'Repas assemblé ' . self::nomCourt($r) . ' (moment : ' . $r['moment'] . ', ' . (repasGen::gamelleAuto($r) ? 'transportable' : 'pas en gamelle') . ').';

            case 'verifier_menu':
                list($ok, $refus, $rq) = self::valider($a['menu'] ?? array());
                $out = array();
                foreach ($ok as $code => $x) $out[] = $code . ' #' . $x['id'] . ' : OK';
                foreach ($refus as $code => $raison) $out[] = $code . ' : REFUSÉ — ' . $raison;
                $manque = array_diff(array_keys(self::$c['libres']), array_keys($ok), array_keys($refus));
                if (count($manque)) $out[] = 'Pas encore choisis (le calcul du plugin restera) : ' . implode(', ', $manque);
                if (count($rq)) $out[] = 'Pour information (pas bloquant) : ' . implode(' ; ', $rq) . '. Garde-les si ça lui évite de cuisiner (cuisson en double), sinon varie.';
                return implode("\n", $out);

            case 'enregistrer_menu':
                return self::enregistrer($a['menu'] ?? array());

            case 'noter':
                $id = repasMemoire::ajouter($a['texte'] ?? '', 'agent', $a['preuve'] ?? '');
                self::$c['memoire'][] = 'noté ' . $id;
                return 'Noté (' . $id . '). Mémoire : ' . count(repasMemoire::notes()) . '/' . repasMemoire::MAX . ' notes.';

            case 'corriger':
                repasMemoire::modifier(strtoupper(trim((string) ($a['id'] ?? ''))), $a['texte'] ?? '', true, $a['preuve'] ?? null);
                self::$c['memoire'][] = 'corrigé ' . strtoupper(trim((string) ($a['id'] ?? '')));
                return 'Note corrigée.';

            case 'oublier':
                repasMemoire::supprimer(strtoupper(trim((string) ($a['id'] ?? ''))), true);
                self::$c['memoire'][] = 'oublié ' . strtoupper(trim((string) ($a['id'] ?? '')));
                return 'Note oubliée.';

            default:
                return 'Outil inconnu. Outils permis : ' . implode(', ', array_keys(self::outils()));
        }
    }

    private static function chercher($a) {
        $c = self::$c;
        $moment = in_array($a['moment'] ?? '', array('midi', 'soir'), true) ? $a['moment'] : null;
        $sorte = (string) ($a['sorte'] ?? '');
        $texte = repas::norm(trim((string) ($a['texte'] ?? '')));
        $prot = (string) ($a['proteine'] ?? '');
        $elements = in_array($sorte, array('proteine', 'legume', 'feculent', 'sauce'), true);
        $pool = $elements ? array_values(repasAssemblage::elements(array_values($c['parId']))[$sorte])
            : ($moment ? repas::recettesCompatibles($moment, array_values($c['parId']), true) : array_values(array_filter($c['parId'], function ($r) {
                return repasAssemblage::estRepas($r) && $r['statut'] == 'valide' && intval($r['avis']) >= 0 && count($r['alertes']) == 0;
            })));
        $ecart = max(0, intval(config::byKey('ecart_semaines', 'repas', 3)));
        $limite = date('Y-m-d', strtotime($c['sem']['debut'] . ' -' . (7 * $ecart) . ' days'));
        $l = array();
        foreach ($pool as $r) {
            if ($sorte !== '' && !$elements && ($r['type'] ?? 'plat') != $sorte) continue;
            if ($prot !== '' && $r['proteine'] != $prot) continue;
            if ($texte !== '' && strpos(repas::norm($r['nom']), $texte) === false) continue;
            if ($elements && $moment && $r['moment'] != 'tous' && $r['moment'] != $moment) continue;
            $q = array($r['moment'], $r['proteine']);
            if ($r['famille']) $q[] = 'famille ' . $r['famille'];
            if ($r['temps'] !== null) $q[] = intval($r['temps']) . ' min';
            if (!$elements && repasGen::gamelleAuto($r)) $q[] = 'transportable';
            if (intval($r['avis']) == 1) $q[] = 'il adore';
            if (intval($r['note'] ?? 0) > 0) $q[] = intval($r['note']) . '/5';
            if (!empty($r['plaisir'])) $q[] = 'plaisir';
            if (intval($r['ig_soir'] ?? 0) > 0) $q[] = intval($r['ig_soir']) == 2 ? 'IG élevé le soir' : 'IG moyen le soir';
            if ($r['derniere_date'] !== null && $r['derniere_date'] >= $limite) $q[] = 'mangé le ' . date('d/m', strtotime($r['derniere_date']));
            $l[] = array((intval($r['avis']) == 1 ? 3 : 0) + intval($r['note'] ?? 0) / 2 + mt_rand(0, 100) / 100, self::nomCourt($r) . ' | ' . implode(', ', $q));
        }
        usort($l, function ($x, $y) { return $y[0] <=> $x[0]; });
        return count($l) ? count($l) . " résultat(s)" . (count($l) > 20 ? ', les 20 premiers' : '') . " :\n" . implode("\n", array_column(array_slice($l, 0, 20), 1))
            : 'Aucune recette pour cette recherche.';
    }

    /** Choix valides et refusés (avec la raison) ; chaque choix est essayé dans l'ordre, sur le menu déjà modifié */
    private static function valider($menu) {
        $c = self::$c;
        $sem = $c['sem'];
        $actuel = array();
        foreach ($sem['slots'] as $idx => $s) {
            $actuel[$idx] = $s['recette'] ? intval($s['recette']['id']) : 0;
        }
        $compter = function ($m) use ($sem, $c) {
            $o = 0; $ri = 0; $vus = array(); $double = false; $prots = array(); $memeProt = false;
            foreach ($m as $idx => $id) {
                if (!$id || !isset($c['parId'][$id])) continue;
                $s = $sem['slots'][$idx];
                $r = $c['parId'][$id];
                $o += $r['proteine'] == 'oeufs' ? 1 : 0;
                $ri += ($r['riche'] && $s['moment'] == 'midi') ? 1 : 0;
                if (empty($s['reste'])) {
                    $double = $double || isset($vus[$id]);
                    $vus[$id] = true;
                    if (($r['type'] ?? '') == 'assemblage' && $r['composants'] !== '') {
                        $p = intval(explode('-', $r['composants'])[0]);
                        $memeProt = $memeProt || isset($prots[$p]);
                        $prots[$p] = true;
                    }
                }
            }
            return array($o, $ri, $double, $memeProt);
        };
        $ok = array();
        $refus = array();
        foreach ((array) $menu as $x) {
            if (!is_array($x)) continue;
            $code = strtoupper(trim((string) ($x['repas'] ?? '')));
            $id = intval(preg_replace('/\D/', '', (string) ($x['id'] ?? '')));
            if (!isset($c['libres'][$code])) { $refus[$code !== '' ? $code : '?'] = "ce repas n'existe pas ou est déjà décidé"; continue; }
            $r = $c['parId'][$id] ?? null;
            if ($r === null) { $refus[$code] = 'recette #' . $id . ' introuvable'; continue; }
            if (!repasAssemblage::estRepas($r)) { $refus[$code] = "#" . $id . " est un élément seul : utilise l'outil assembler"; continue; }
            $idx = $c['libres'][$code];
            $s = $sem['slots'][$idx];
            if (count(repas::recettesCompatibles($s['moment'], array($r), true, $s['jour'])) == 0) {
                $refus[$code] = 'pas permise le ' . $s['moment'] . ' ce jour-là (moment, poisson, IG, fait chaud/froid ou hors plan)';
                continue;
            }
            if ($s['moment'] == 'soir' && $s['pour_demain'] > 0 && !repasGen::gamelleAuto($r)) {
                $refus[$code] = 'ce soir sert aussi de gamelle : il faut un plat transportable (ni œufs ni poisson blanc)';
                continue;
            }
            $essai = $actuel;
            $essai[$idx] = $id;
            foreach ($sem['slots'] as $im => $m) {
                if (!empty($m['reste']) && $m['source_jour'] == $s['jour'] && $s['moment'] == 'soir') $essai[$im] = $id;
            }
            list($o, $ri, $double, $memeProt) = $compter($essai);
            list($o0, $ri0, , $memeProt0) = $compter($actuel);
            if ($double) { $refus[$code] = 'déjà prévue un autre jour de la semaine'; continue; }
            if ($memeProt && !$memeProt0) { $refus[$code] = 'cette protéine est déjà dans un autre repas assemblé de la semaine'; continue; }
            if ($o > $c['maxO'] && $o > $o0) { $refus[$code] = 'trop d\'œufs dans la semaine (' . $c['maxO'] . ' au plus)'; continue; }
            if ($ri > $c['maxR'] && $ri > $ri0) { $refus[$code] = 'trop de protéines riches le midi (' . $c['maxR'] . ' au plus)'; continue; }
            $actuel = $essai;
            $ok[$code] = array('id' => $id, 'pourquoi' => mb_substr(trim((string) ($x['pourquoi'] ?? '')), 0, 160));
        }
        return array($ok, $refus, self::remarques($actuel));
    }

    /** Informations (pas bloquantes) pour que l'agent juge lui-même : répétitions d'un repas à l'autre, à garder si elles simplifient la cuisine */
    private static function remarques($menu) {
        $c = self::$c;
        $out = array();
        $prec = null;
        $fec = array();
        foreach ($c['sem']['slots'] as $idx => $s) {
            $id = $menu[$idx] ?? 0;
            $r = $c['parId'][$id] ?? null;
            if ($r === null || !empty($s['reste'])) {
                continue;
            }
            $quand = $s['label'] . ' ' . $s['moment'];
            if ($prec !== null && $prec[0] == $r['proteine'] && $r['proteine'] != 'autre') {
                $out[] = 'même protéine (' . $r['proteine'] . ') ' . $prec[1] . ' et ' . $quand;
            }
            $prec = array($r['proteine'], $quand);
            if (($r['type'] ?? '') == 'assemblage' && $r['composants'] !== '') {
                $f = intval(explode('-', $r['composants'])[2] ?? 0);
                if (isset($fec[$f])) {
                    $out[] = 'même féculent (' . ($c['parId'][$f]['nom'] ?? '#' . $f) . ') ' . $fec[$f] . ' et ' . $quand;
                }
                $fec[$f] = $quand;
            }
        }
        return $out;
    }

    private static function enregistrer($menu) {
        list($ok, $refus) = self::valider($menu);
        $c = self::$c;
        $changes = 0;
        $detail = array();
        foreach ($ok as $code => $x) {
            $s = $c['sem']['slots'][$c['libres'][$code]];
            if (intval($s['recette']['id']) != $x['id']) {
                repas::setMenu($s['jour'], $s['moment'], $x['id']);
                $changes++;
            }
            $detail[] = array('jour' => $s['jour'], 'moment' => $s['moment'], 'label' => $s['label'] . ' ' . $s['moment'],
                'nom' => $c['parId'][$x['id']]['nom'], 'pourquoi' => $x['pourquoi'], 'garde' => intval($s['recette']['id']) == $x['id'] ? 1 : 0);
        }
        try {
            repasCourses::generer($c['sem']['debut']);
        } catch (Exception $e) {
            log::add('repas', 'warning', 'Courses après l\'agent : ' . $e->getMessage());
        }
        self::$c['enregistre'] = true;
        self::$c['choix'] = $detail;
        self::$c['sem'] = repas::semaine($c['offset']); // la suite du travail voit le menu enregistré
        return count($ok) . ' repas enregistrés (' . $changes . ' changés)' . (count($refus) ? ', refusés : ' . implode(' ; ', array_map(function ($k, $v) { return $k . ' ' . $v; }, array_keys($refus), $refus)) : '')
            . '. Liste de courses prête. Tu peux terminer avec l\'outil fini.';
    }

    /* ------------------------------------------------------------------ boucle */

    /**
     * L'agent compose le menu de la semaine. $refaire = 1 : il peut aussi changer les repas déjà choisis (pas encore mangés).
     * Renvoie array(txt, changes, resume, journal).
     */
    public static function menuSemaine($offset = 0, $refaire = 0) {
        $maxTours = max(4, min(40, intval(config::byKey('agent_tours', 'repas', 20))));
        $limite = time() + max(repasClaude::delai(), intval(config::byKey('nuit_delai', 'repas', 3600)));
        self::$journal = array();
        repasClaude::progres(array('phase' => 'lecture', 'texte' => 'Le plugin prépare la semaine (gamelles, plan)…', 'reflexion' => ''));
        $retours = repasMemoire::retours(); // avant de refaire la semaine : ce qu'il a changé au dernier menu de l'IA
        self::preparer(intval($offset), intval($refaire));
        if (count(self::$c['libres']) == 0) {
            $txt = 'Rien à composer : tous les repas de la semaine sont déjà décidés';
            config::save('menu_ia', array('date' => date('Y-m-d H:i'), 'debut' => self::$c['sem']['debut'], 'resume' => $txt, 'txt' => $txt, 'choix' => array(), 'journal' => array()), 'repas');
            return array('txt' => $txt, 'changes' => 0, 'resume' => '', 'journal' => array());
        }
        $outils = '';
        foreach (self::outils() as $nom => $o) {
            $outils .= '- ' . $nom . ' ' . $o['args'] . ' : ' . $o['quoi'] . "\n";
        }
        $base = repasClaude::consignes()
            . "\n=== TU ES L'AGENT REPAS ===\n"
            . "Ta mission : composer le menu de la semaine (repas R1, R2…) avec les recettes de son carnet, en respectant le régime et le plan.\n"
            . "Règles : varier sur la semaine (pas la même recette deux fois, alterner volaille, poisson, viande blanche, œufs) ; "
            . "à toi de juger entre variété et simplicité : reprendre le même féculent ou la même protéine deux soirs de suite peut lui éviter de cuisiner (il en fait cuire le double), "
            . "mais la semaine doit rester variée et agréable ; explique ton choix dans « pourquoi » ; "
            . "finir en priorité ce qui périme au frigo ; préférer ce qu'il adore et ce qui est bien noté ; poisson frais en début de semaine ; "
            . "le soir, éviter les plats à IG élevé (sauf soir plaisir) ; mélanger des plats complets et des repas assemblés (protéine + légumes + féculent de la même famille de goût).\n"
            . "Tu travailles par tours. À chaque tour tu demandes UN outil, le plugin te répond, puis tu continues. "
            . "Méthode conseillée : lis ta mémoire et ses retours ci-dessous, lire_frigo, chercher_recettes (midi puis soir, et des éléments si besoin), assembler si utile, verifier_menu, corrige tes choix, enregistrer_menu, "
            . "puis tiens ta mémoire à jour (noter, corriger, oublier) d'après ses retours, et fini.\n"
            . "TA MÉMOIRE : tu oublies tout entre deux semaines, seules tes notes restent. Note seulement ce qui est durable et appuyé par ses retours "
            . "(ce qu'il remplace, ce qu'il note bien ou mal, ses commentaires), jamais une supposition. Une note courte et précise ; regroupe les notes proches ; "
            . "oublie ce que ses retours contredisent. Tu ne peux pas changer les notes [de lui]. La mémoire ne change jamais le régime ni les quantités du plan. "
            . "Tu ne peux rien faire d'autre que ces outils et tu n'inventes jamais de numéro de recette.\n"
            . "Outils :\n" . $outils
            . "Réponds à CHAQUE tour UNIQUEMENT avec ce JSON : {\"pensee\":\"une phrase\",\"outil\":\"nom\",\"args\":{…}}\n"
            . "\n=== LA SEMAINE ===\n" . self::texteSemaine()
            . "\n=== SES RETOURS DEPUIS LA DERNIÈRE FOIS ===\n" . $retours . "\n"
            . "\n=== TES TOURS ===\n";
        $tours = '';
        $resume = '';
        $derniers = array();
        for ($t = 1; $t <= $maxTours; $t++) {
            $reste = $limite - time();
            if ($reste < 60) {
                self::noter($t, 'temps', '', 'Temps écoulé');
                break;
            }
            repasClaude::progres(array('phase' => 'reflexion', 'texte' => 'Tour ' . $t . '/' . $maxTours . ' : ' . (count(self::$journal) ? end(self::$journal)['pensee'] : 'réfléchit…'), 'reflexion' => ''));
            $brut = repasClaude::appeler($base . $tours . "\nTour " . $t . " →", $reste);
            try {
                $d = repasClaude::json($brut);
            } catch (Exception $e) {
                $d = null;
            }
            $outil = is_array($d) ? trim((string) ($d['outil'] ?? ($d['tool'] ?? ''))) : '';
            $args = is_array($d) ? ($d['args'] ?? ($d['arguments'] ?? array())) : array();
            $pensee = is_array($d) ? mb_substr(trim((string) ($d['pensee'] ?? '')), 0, 200) : '';
            if ($outil === '') {
                $res = 'Réponse illisible : réponds seulement avec le JSON {"pensee":…,"outil":…,"args":…}.';
                $tours .= "\nTour " . $t . " → (illisible)\nRésultat : " . $res . "\n";
                self::noter($t, '?', $pensee, $res);
                continue;
            }
            if ($outil == 'fini') {
                $resume = mb_substr(trim((string) ($args['resume'] ?? $pensee)), 0, 400);
                self::noter($t, 'fini', $pensee, $resume);
                break;
            }
            // même demande trois fois de suite : l'agent tourne en rond
            $cle = $outil . json_encode($args);
            $derniers[] = $cle;
            if (count($derniers) >= 3 && count(array_unique(array_slice($derniers, -3))) == 1) {
                self::noter($t, $outil, $pensee, 'Arrêt : la même demande trois fois de suite');
                break;
            }
            repasClaude::progres(array('phase' => 'verification', 'texte' => 'Tour ' . $t . ' : ' . $outil . ($pensee !== '' ? ' — ' . $pensee : ''), 'reflexion' => ''));
            try {
                $res = self::executer($outil, $args);
            } catch (Exception $e) {
                $res = 'Erreur : ' . $e->getMessage();
            }
            $res = mb_substr((string) $res, 0, 2500);
            $tours .= "\nTour " . $t . ' → ' . json_encode(array('pensee' => $pensee, 'outil' => $outil, 'args' => $args), JSON_UNESCAPED_UNICODE) . "\nRésultat : " . $res . "\n";
            self::noter($t, $outil, $pensee, $res);
        }
        $c = self::$c;
        $txt = $c['enregistre']
            ? 'Menu composé par l\'agent (' . repasClaude::nom() . ', ' . count(self::$journal) . ' tours) : ' . count($c['choix']) . ' repas choisis, ' . count(array_filter($c['choix'], function ($x) { return !$x['garde']; })) . ' changés. Liste de courses prête.'
            : 'L\'agent (' . repasClaude::nom() . ') n\'a rien enregistré en ' . count(self::$journal) . ' tours : le menu calculé par le plugin est gardé.';
        if (!$c['enregistre']) {
            try {
                repasCourses::generer($c['sem']['debut']);
            } catch (Exception $e) {
            }
        }
        $journal = array_map(function ($j) {
            $j['resultat'] = mb_substr($j['resultat'], 0, 300);
            return $j;
        }, self::$journal);
        if (count($c['memoire'])) {
            $txt .= ' Mémoire : ' . implode(', ', $c['memoire']) . '.';
        }
        config::save('menu_ia', array('date' => date('Y-m-d H:i'), 'debut' => $c['sem']['debut'], 'resume' => $resume, 'txt' => $txt, 'choix' => $c['choix'], 'journal' => $journal), 'repas');
        config::save('gen_rapport', $txt . ($resume !== '' ? ' ' . $resume : ''), 'repas');
        repasGen::setEtat($txt);
        return array('txt' => $txt, 'changes' => count(array_filter($c['choix'], function ($x) { return !$x['garde']; })), 'resume' => $resume, 'journal' => $journal);
    }

    private static function noter($t, $outil, $pensee, $res) {
        self::$journal[] = array('tour' => $t, 'outil' => $outil, 'pensee' => $pensee, 'resultat' => (string) $res);
        log::add('repas', 'debug', 'Agent tour ' . $t . ' : ' . $outil . ' — ' . $pensee . ' → ' . mb_substr(preg_replace('/\s+/', ' ', (string) $res), 0, 300));
    }
}
