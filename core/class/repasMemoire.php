<?php
/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Mémoire de l'IA : quelques notes sur ses goûts et ses habitudes, gardées par le plugin
 * et envoyées avec chaque demande à l'IA (Ollama n'a aucune mémoire d'une demande à l'autre).
 * L'agent les tient à jour à partir de ses retours (repas remplacés, notes, ♥, commentaires) ;
 * il les voit et les corrige dans le panneau. Ses propres notes (« moi ») passent avant et l'agent n'y touche pas.
 */
class repasMemoire {

    const MAX = 25;

    /** [{id, texte, source: agent|moi, preuve, date}] */
    public static function notes() {
        $m = config::byKey('memoire', 'repas', array());
        if (is_string($m)) {
            $m = json_decode($m, true);
        }
        return is_array($m) ? array_values($m) : array();
    }

    private static function sauver($notes) {
        config::save('memoire', array_values($notes), 'repas');
    }

    private static function nouvelId($notes) {
        $max = 0;
        foreach ($notes as $n) {
            $max = max($max, intval(substr((string) $n['id'], 1)));
        }
        return 'M' . ($max + 1);
    }

    private static function propre($t, $max = 200) {
        return mb_substr(trim(preg_replace('/\s+/', ' ', (string) $t)), 0, $max);
    }

    public static function ajouter($texte, $source = 'moi', $preuve = '') {
        $texte = self::propre($texte);
        if ($texte === '') {
            throw new Exception('Note vide');
        }
        $notes = self::notes();
        foreach ($notes as $n) {
            if (repas::norm($n['texte']) === repas::norm($texte)) {
                return $n['id']; // déjà noté
            }
        }
        if (count($notes) >= self::MAX) {
            throw new Exception('Mémoire pleine (' . self::MAX . ' notes) : regroupe ou oublie des notes d\'abord');
        }
        $id = self::nouvelId($notes);
        $notes[] = array('id' => $id, 'texte' => $texte, 'source' => $source == 'agent' ? 'agent' : 'moi', 'preuve' => self::propre($preuve, 160), 'date' => date('Y-m-d'));
        self::sauver($notes);
        return $id;
    }

    /** $parAgent : l'agent ne peut pas toucher aux notes écrites ou validées par lui */
    public static function modifier($id, $texte, $parAgent = false, $preuve = null) {
        $texte = self::propre($texte);
        $notes = self::notes();
        foreach ($notes as &$n) {
            if ($n['id'] !== $id) {
                continue;
            }
            if ($parAgent && $n['source'] == 'moi') {
                throw new Exception('Note ' . $id . ' écrite ou validée par lui : tu ne peux pas la changer');
            }
            if ($texte === '') {
                throw new Exception('Note vide');
            }
            $n['texte'] = $texte;
            if ($preuve !== null) {
                $n['preuve'] = self::propre($preuve, 160);
            }
            $n['date'] = date('Y-m-d');
            self::sauver($notes);
            return true;
        }
        throw new Exception('Note ' . $id . ' introuvable');
    }

    public static function supprimer($id, $parAgent = false) {
        $notes = self::notes();
        foreach ($notes as $k => $n) {
            if ($n['id'] === $id) {
                if ($parAgent && $n['source'] == 'moi') {
                    throw new Exception('Note ' . $id . ' écrite ou validée par lui : tu ne peux pas l\'oublier');
                }
                unset($notes[$k]);
                self::sauver($notes);
                return true;
            }
        }
        throw new Exception('Note ' . $id . ' introuvable');
    }

    /** Il valide une note de l'agent : elle devient la sienne (l'agent ne la changera plus) */
    public static function valider($id) {
        $notes = self::notes();
        foreach ($notes as &$n) {
            if ($n['id'] === $id) {
                $n['source'] = 'moi';
                self::sauver($notes);
                return true;
            }
        }
        throw new Exception('Note ' . $id . ' introuvable');
    }

    /** Bloc envoyé avec chaque demande à l'IA */
    public static function texte() {
        $notes = self::notes();
        if (!count($notes)) {
            return '';
        }
        usort($notes, function ($a, $b) { return ($a['source'] == 'moi' ? 0 : 1) <=> ($b['source'] == 'moi' ? 0 : 1); });
        $l = array();
        foreach ($notes as $n) {
            $l[] = '- ' . $n['id'] . ' ' . ($n['source'] == 'moi' ? '[de lui] ' : '') . $n['texte'];
        }
        return "\n=== CE QUE TU SAIS DE LUI (mémoire ; les notes [de lui] passent avant ; le régime et le plan passent toujours avant la mémoire) ===\n" . implode("\n", $l) . "\n";
    }

    /**
     * Ce qui s'est passé récemment, pour que l'IA en tire des leçons :
     * repas choisis par l'IA puis remplacés, repas cuisinés avec leur note / ♥ / commentaire, recettes refusées.
     */
    public static function retours() {
        $out = array();
        // la semaine précédente choisie par l'IA : qu'est-ce qu'il a changé ?
        $mi = repasClaude::menuIA();
        if (!empty($mi['choix']) && is_array($mi['choix'])) {
            $chg = array();
            foreach ($mi['choix'] as $c) {
                $s = repas::slot($c['jour'], $c['moment']);
                $nom = $s['recette'] ? $s['recette']['nom'] : ($s['texte'] !== '' ? $s['texte'] : '');
                if ($nom !== '' && $nom !== $c['nom']) {
                    $chg[] = $c['label'] . ' : « ' . $c['nom'] . ' » remplacé par « ' . $nom . ' »';
                } elseif ($nom === '' && $c['jour'] >= date('Y-m-d')) {
                    $chg[] = $c['label'] . ' : « ' . $c['nom'] . ' » retiré';
                }
            }
            if (count($chg)) {
                $out[] = 'Repas choisis par l\'IA puis changés par lui (menu du ' . ($mi['date'] ?? '') . ') :' . "\n  " . implode("\n  ", array_slice($chg, 0, 10));
            }
        }
        // ce qu'il a cuisiné ces 3 dernières semaines
        $depuis = date('Y-m-d', strtotime('-21 days'));
        $faits = array();
        $refus = array();
        foreach (repas::recettes() as $r) {
            if (intval($r['avis']) < 0) {
                $refus[] = $r['nom'];
            }
            if ($r['derniere_date'] === null || $r['derniere_date'] < $depuis) {
                continue;
            }
            $q = array();
            if (intval($r['avis']) == 1) $q[] = '♥';
            if (intval($r['note'] ?? 0) > 0) $q[] = intval($r['note']) . '/5';
            if (trim((string) ($r['commentaire'] ?? '')) !== '' && !in_array($r['origine'] ?? '', array('claude', 'base', 'auto'), true)) $q[] = '« ' . self::propre($r['commentaire'], 120) . ' »';
            if (intval($r['nb_fait']) > 1) array_unshift($q, intval($r['nb_fait']) . ' fois en tout');
            $faits[] = array($r['derniere_date'], $r['nom'] . (count($q) ? ' (' . implode(', ', $q) . ')' : ''));
        }
        usort($faits, function ($a, $b) { return strcmp($b[0], $a[0]); });
        if (count($faits)) {
            $out[] = 'Cuisiné ces 3 dernières semaines :' . "\n  " . implode("\n  ", array_column(array_slice($faits, 0, 12), 1));
        }
        if (count($refus)) {
            $out[] = 'Recettes qu\'il a refusées : ' . implode(', ', array_slice($refus, 0, 12));
        }
        return count($out) ? implode("\n", $out) : 'Pas encore de retours.';
    }
}
