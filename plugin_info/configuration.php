<?php
require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
include_file('core', 'authentification', 'php');
if (!isConnect()) {
    include_file('desktop', '404', 'php');
    die();
}
?>
<form class="form-horizontal">
    <fieldset>
        <legend><i class="fas fa-desktop"></i> {{Affichage}}</legend>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Afficher le panneau Repas dans le menu Accueil}}</label>
            <div class="col-md-4">
                <input type="checkbox" class="configKey" data-l1key="displayDesktopPanel"/>
            </div>
        </div>

        <legend><i class="fas fa-child"></i> {{Garde de l'enfant}}</legend>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Gérer la garde alternée}}</label>
            <div class="col-md-4">
                <input type="checkbox" class="configKey" data-l1key="garde_actif"/>
            </div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Semaines de garde}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Numéro de semaine ISO. Arrivée le dimanche soir précédent, départ après le dimanche midi.}}"></i></sup>
            </label>
            <div class="col-md-4">
                <select class="configKey form-control" data-l1key="garde_parite">
                    <option value="paire">{{Semaines paires}}</option>
                    <option value="impaire">{{Semaines impaires}}</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Portion enfant (en part d'adulte)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{L'enfant mange le même plat, en portion normale pour son âge. Il ne suit pas le plan diététique.}}"></i></sup>
            </label>
            <div class="col-md-4">
                <input type="number" step="0.1" min="0" max="2" class="configKey form-control" data-l1key="enfant_coef" placeholder="0.7"/>
            </div>
        </div>

        <legend><i class="fas fa-calendar-alt"></i> {{Lien avec le plugin Agenda}}</legend>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Équipement Agenda}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Choisis ton équipement Agenda : le plugin repas y trouve tout seul les commandes de couverts (celles dont le nom contient « couverts », « midi » ou « soir » et le jour : aujourd'hui, demain, J+2…). 0 personne = pas de repas ni de courses ; invités = quantités augmentées. Le menu de la semaine en tient compte, puis chaque heure le plugin suit les changements : un plat prévu un repas où personne n'est là est déplacé à un autre repas libre de la semaine (sinon retiré), un repas redevenu possible est complété, et la liste de courses est recalculée (ce qui est coché reste).}}"></i></sup>
            </label>
            <div class="col-md-4">
                <select class="configKey form-control" data-l1key="agenda_eq">
                    <option value="">{{Aucun (agenda non utilisé)}}</option>
<?php
$eqAgenda = array();
try {
    $eqAgenda = eqLogic::byType('agenda');
} catch (Exception $e) {
}
foreach ($eqAgenda as $eqA) {
    echo '                    <option value="' . $eqA->getId() . '">' . htmlspecialchars($eqA->getHumanName()) . '</option>' . "\n";
}
?>
                </select>
<?php if (count($eqAgenda) == 0) { ?>
                <div class="help-block">{{Aucun équipement du plugin Agenda trouvé.}}</div>
<?php } ?>
            </div>
            <div class="col-md-2"><a class="btn btn-default" id="bt_repasAgendaVoir"><i class="fas fa-search"></i> {{Voir les commandes trouvées}}</a></div>
        </div>
        <div class="form-group"><div class="col-md-8 col-md-offset-4" id="repasAgendaTrouve"></div></div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Couverts habituels dans l'agenda}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Le nombre de couverts que ton agenda affiche quand rien n'est prévu (ex. 2). Au-dessus : des invités, les quantités augmentent. En dessous : quelqu'un ne mange pas là (la portion de ton fils est retirée les semaines de garde). 0 : personne, pas de repas.}}"></i></sup>
            </label>
            <div class="col-md-2"><input type="number" min="1" max="10" class="configKey form-control" data-l1key="agenda_habituel" placeholder="2"/></div>
        </div>

        <legend><i class="fas fa-briefcase"></i> {{Gamelle du midi au travail}}</legend>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Préparer le midi la veille au soir}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Le soir qui précède un jour de travail, la recette est cuisinée avec une portion du midi en plus : le lendemain midi, c'est la gamelle (rien à cuisiner, rien à acheter en plus).}}"></i></sup>
            </label>
            <div class="col-md-4"><input type="checkbox" class="configKey" data-l1key="travail_actif"/></div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Midis nourris par un soir (au plus)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Un plat cuisiné le soir peut faire la gamelle du lendemain et du surlendemain (2 jours au frigo maximum conseillé).}}"></i></sup>
            </label>
            <div class="col-md-2"><select class="configKey form-control" data-l1key="gamelle_max"><option value="1">1</option><option value="2">2</option></select></div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Soirs plaisir par semaine}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Soirs où le plat n'a pas à faire de gamelle : pizza, burger, poisson, moules, omelette, recettes aimées… Les gamelles sont alors cuisinées les autres soirs.}}"></i></sup>
            </label>
            <div class="col-md-2"><input type="number" min="0" max="7" class="configKey form-control" data-l1key="soirs_plaisir"/></div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Jours de travail}}</label>
            <div class="col-md-8">
                <label class="checkbox-inline"><input type="checkbox" class="configKey" data-l1key="travail_j1"/> {{Lundi}}</label>
                <label class="checkbox-inline"><input type="checkbox" class="configKey" data-l1key="travail_j2"/> {{Mardi}}</label>
                <label class="checkbox-inline"><input type="checkbox" class="configKey" data-l1key="travail_j3"/> {{Mercredi}}</label>
                <label class="checkbox-inline"><input type="checkbox" class="configKey" data-l1key="travail_j4"/> {{Jeudi}}</label>
                <label class="checkbox-inline"><input type="checkbox" class="configKey" data-l1key="travail_j5"/> {{Vendredi}}</label>
                <label class="checkbox-inline"><input type="checkbox" class="configKey" data-l1key="travail_j6"/> {{Samedi}}</label>
                <label class="checkbox-inline"><input type="checkbox" class="configKey" data-l1key="travail_j7"/> {{Dimanche}}</label>
            </div>
        </div>

        <legend><i class="fas fa-balance-scale"></i> {{Plan de la diététicienne}}</legend>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Légume ajouté si une recette n'en a pas}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Les quantités de chaque recette sont ajustées automatiquement au plan (midi : 200 à 225 g de féculents cuits, 150 g de légumes ; soir : 125 g et 200 g ; 150 g de protéines ; 1 c. à soupe de matière grasse). S'il manque les légumes : « auto » ajoute une poêlée maison de saison (2 légumes, oignon ou échalote, ail, herbes), jamais avec un légume que tu n'aimes pas. Tu peux aussi écrire un légume précis.}}"></i></sup>
            </label>
            <div class="col-md-4"><input class="configKey form-control" data-l1key="accomp_legume" placeholder="auto (poêlée maison de saison)"/></div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Féculent ajouté si une recette n'en a pas (pesé cru)}}</label>
            <div class="col-md-4"><input class="configKey form-control" data-l1key="accomp_feculent" placeholder="riz"/></div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Le soir : féculents à index glycémique bas}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Le soir, le riz blanc devient riz basmati complet, la semoule du boulgour, les pâtes des pâtes complètes, le pain du pain complet, les nouilles de riz des nouilles de sarrasin (même quantité). Les plats faits de pommes de terre, purée, gnocchis, polenta ou risotto ne sont pas changés mais sont rarement proposés le soir. Les gamelles cuisinées le soir suivent la même règle.}}"></i></sup>
            </label>
            <div class="col-md-4"><input type="checkbox" class="configKey" data-l1key="ig_bas_soir"/></div>
        </div>

        <legend><i class="fas fa-robot"></i> {{Intelligence artificielle (propositions, adaptation et vérification des recettes)}}</legend>
        <div class="form-group">
            <div class="col-md-8 col-md-offset-4 help-block">{{L'IA du plugin repas, c'est ton plugin Agent Ollama : il parle à Ollama avec le modèle de l'agent choisi. Le plugin repas garde ses règles (régime, plan, vérifications) et lui envoie ses demandes.}}</div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Agent}}
                <sup><i class="fas fa-question-circle tooltips" title="{{L'agent du plugin Agent Ollama qui répond pour repas (son modèle). Vide : le premier agent de type Repas. Adresse d'Ollama et carte graphique se règlent dans Agent Ollama.}}"></i></sup>
            </label>
            <div class="col-md-4"><select class="configKey form-control" data-l1key="ollamaagent_eq">
                <option value="">{{Automatique (agent de type Repas)}}</option>
                <?php
                try {
                    foreach ((array) eqLogic::byType('ollamaAgent') as $oa) {
                        echo '<option value="' . $oa->getId() . '">' . htmlspecialchars($oa->getHumanName()) . '</option>';
                    }
                } catch (Exception $e) {
                }
                ?>
            </select></div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Modèle (facultatif)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Vide : le modèle de l'agent choisi. Sinon, un autre modèle installé dans Ollama, juste pour repas.}}"></i></sup>
            </label>
            <div class="col-md-4"><input class="configKey form-control" data-l1key="ollamaagent_modele" placeholder="{{celui de l'agent}}"/></div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Mémoire de la demande (num_ctx)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Taille de contexte demandée à Ollama. Les demandes de repas sont longues (régime, carnet, recettes du web) : 16384 conseillé ; 8192 si la carte graphique manque de mémoire.}}"></i></sup>
            </label>
            <div class="col-md-4"><select class="configKey form-control" data-l1key="ollamaagent_ctx"><option value="8192">8192</option><option value="16384">16384</option><option value="32768">32768</option></select></div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Forcer une réponse JSON}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Conseillé pour une IA locale (Ollama) : elle répond uniquement avec la recette, sans texte autour. Décoche si ton IA refuse cette option.}}"></i></sup>
            </label>
            <div class="col-md-4"><input type="checkbox" class="configKey" data-l1key="ia_json"/></div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Demandes courtes (IA locale)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Pour une IA locale lente : n'envoie pas la longue liste des aliments et des assaisonnements (déjà résumés dans ton régime), ni tout ton carnet, et 3 recettes du web au plus, raccourcies. Lecture 2 à 3 fois plus rapide.}}"></i></sup>
            </label>
            <div class="col-md-4"><input type="checkbox" class="configKey" data-l1key="ia_compact"/></div>
        </div>
        <div class="form-group repasIaTous">
            <label class="col-md-4 control-label">{{Recettes du web}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Fidèle : l'IA garde le plat d'origine (mêmes ingrédients, mêmes épices, même cuisson) et ne change que ce que le régime impose ; chaque changement est listé. Libre : l'IA s'en inspire seulement et réinvente davantage. Un lien de recette collé dans la demande est toujours adapté fidèlement.}}"></i></sup>
            </label>
            <div class="col-md-4">
                <select class="configKey form-control" data-l1key="ia_fidelite">
                    <option value="fidele">{{Fidèles à l'original (seulement ce que le régime impose)}}</option>
                    <option value="libre">{{Simple inspiration (l'IA réinvente)}}</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Répondre sans « réfléchir »}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Pour les modèles qui réfléchissent avant de répondre (Qwen3, DeepSeek…) : réponse directe, 2 à 3 fois plus rapide sur un processeur. Décoche pour une IA qui ne connaît pas cette option.}}"></i></sup>
            </label>
            <div class="col-md-4"><input type="checkbox" class="configKey" data-l1key="ia_sans_reflexion"/></div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Délai d'attente maximal (secondes)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Temps laissé à l'IA pour répondre. Vide : 900 s (15 min). Sans carte graphique, Ollama peut demander 10 à 20 min. Les demandes tournent en arrière-plan : tu peux fermer le panneau.}}"></i></sup>
            </label>
            <div class="col-md-4"><input type="number" min="30" max="3600" step="30" class="configKey form-control" data-l1key="ia_delai" placeholder="900"/></div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label"></label>
            <div class="col-md-8">
                <a class="btn btn-default" id="bt_repasTestClaude"><i class="fas fa-plug"></i> {{Tester l'IA}}</a>
                <span id="span_repasTestClaude"></span>
                <div class="help-block">{{Sauvegarde la configuration avant de tester.}}</div>
            </div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Inspiration sur le web (SearXNG)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Avant de proposer, le plugin cherche de vraies recettes sur le web avec ton SearXNG, les lit (ingrédients, étapes) et les donne à l'IA comme inspiration. Les recettes proposées gardent le lien vers leur source.}}"></i></sup>
            </label>
            <div class="col-md-8">
                <label class="checkbox-inline"><input type="checkbox" class="configKey" data-l1key="web_actif"/> {{Activer}}</label>
                <div class="form-inline" style="margin-top:6px">
                    <input class="configKey form-control" data-l1key="web_url" placeholder="http://192.168.1.xx:8080" style="width:260px"/>
                    &nbsp;{{recettes lues}} <select class="configKey form-control input-sm" data-l1key="web_nb"><option>2</option><option>3</option><option>4</option><option>5</option></select>
                    <a class="btn btn-default btn-sm" id="bt_repasWeb"><i class="fas fa-search"></i> {{Tester la recherche}}</a>
                </div>
                <span id="span_repasWeb"></span>
                <div class="form-inline" style="margin-top:6px">{{Recherche}} <select class="configKey form-control input-sm" data-l1key="web_profondeur">
                    <option value="1">{{rapide (1 site préféré)}}</option><option value="4">{{approfondie (4 sites, garde les meilleures)}}</option><option value="20">{{très approfondie (20 sites, plusieurs minutes)}}</option></select>
                    <sup><i class="fas fa-question-circle tooltips" title="{{Le plugin fouille plusieurs de tes sites préférés (tirés au hasard à chaque recherche), lit plus de recettes qu'il n'en faut, une par site, puis garde pour l'IA les plus proches de ta demande, sans ce que tu n'aimes pas et pas trop compliquées. L'IA ne reçoit pas plus de recettes : seulement les meilleures.}}"></i></sup></div>
                <div style="margin-top:6px">{{Sites préférés (un par ligne, cherchés en premier)}} <a class="btn btn-default btn-xs" id="bt_repasSitesConseilles"><i class="fas fa-plus"></i> {{Ajouter les sites conseillés}}</a></div>
                <textarea class="configKey form-control" data-l1key="web_sites" rows="6" style="max-width:420px" placeholder="recettefamille.uplodati.com&#10;marmiton.org"></textarea>
                <div class="help-block">{{Dans SearXNG, le format JSON doit être autorisé (settings.yml : search → formats : html, json).}}</div>
            </div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Menu de la semaine fait par l'IA}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Une fois par semaine, la nuit avant le jour de génération, l'IA compose le menu de la semaine avec les recettes de ton carnet, en suivant le plan (gamelles, œufs, protéines riches, variété, temps de préparation, stock à finir). Chaque choix est vérifié par le plugin : un choix hors règles est refusé et le repas calculé reste. Le matin, la semaine et la liste de courses sont prêtes. Si l'IA échoue, le plugin fait la semaine comme d'habitude. L'heure est celle des propositions de nuit, ci-dessous.}}"></i></sup>
            </label>
            <div class="col-md-8">
                <label class="checkbox-inline"><input type="checkbox" class="configKey" data-l1key="nuit_menu"/> {{Activer (une fois par semaine, la nuit avant le jour J)}}</label>
                <br><label class="checkbox-inline"><input type="checkbox" class="configKey" data-l1key="menu_agent"/> {{En agent : l'IA travaille en plusieurs tours (regarde le frigo, cherche dans le carnet, assemble, fait vérifier, corrige, enregistre)}}</label>
                <span class="form-inline">&nbsp;{{au plus}} <input type="number" min="4" max="40" class="configKey form-control input-sm" data-l1key="agent_tours" style="width:70px" placeholder="20"/> {{tours}}</span>
                <sup><i class="fas fa-question-circle tooltips" title="{{L'agent ne peut utiliser que les outils du plugin repas : lire le frigo et le carnet, assembler un repas, vérifier et enregistrer le menu. Le plugin vérifie chaque règle du plan. S'il n'enregistre rien, le menu calculé reste. Avec une IA locale sur processeur, chaque tour peut prendre plusieurs minutes : à réserver à la nuit, ou avec une carte graphique.}}"></i></sup>
                <div class="help-block">{{Tu peux aussi le lancer à tout moment depuis le panneau, onglet Semaine : bouton « Composer avec l'IA ».}}</div>
            </div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Propositions de nuit (et heure de la nuit)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{La nuit, l'IA propose des recettes en ciblant ce qui manque dans ton carnet. Elle a le temps de réfléchir longuement (idéal pour une IA locale lente). Le matin, elles t'attendent dans le panneau (Recettes), à garder, modifier ou écarter.}}"></i></sup>
            </label>
            <div class="col-md-8">
                <label class="checkbox-inline"><input type="checkbox" class="configKey" data-l1key="nuit_actif"/> {{Activer}}</label>
                <div class="form-inline" style="margin-top:6px">
                    <select class="configKey form-control input-sm" data-l1key="nuit_frequence">
                        <option value="veille">{{La nuit avant la génération de la semaine}}</option>
                        <option value="chaque">{{Chaque nuit}}</option>
                    </select>
                    {{à}} <select class="configKey form-control input-sm" data-l1key="nuit_heure"><option value="0">0 h</option><option value="1">1 h</option><option value="2">2 h</option><option value="3">3 h</option><option value="4">4 h</option><option value="5">5 h</option></select>
                    &nbsp;{{recettes}} <select class="configKey form-control input-sm" data-l1key="nuit_nb"><option>1</option><option>2</option><option>3</option><option>4</option><option>5</option></select>
                </div>
                <div style="margin-top:6px">
                    <label class="checkbox-inline"><input type="checkbox" class="configKey" data-l1key="nuit_reflexion"/> {{Laisser l'IA réfléchir longuement (meilleures recettes, plus lent)}}</label>
                </div>
                <div class="form-inline" style="margin-top:6px">{{Délai maximal la nuit (secondes)}} <input type="number" min="600" max="7200" step="300" class="configKey form-control input-sm" data-l1key="nuit_delai" style="width:100px" placeholder="3600"/></div>
                <textarea class="configKey form-control" data-l1key="nuit_envie" rows="2" style="margin-top:6px" placeholder="{{Envie (facultatif). Vide : l'IA comble ce qui manque dans ton carnet, plats gourmands de saison.}}"></textarea>
                <div style="margin-top:6px">
                    <a class="btn btn-default btn-sm" id="bt_repasNuit"><i class="fas fa-moon"></i> {{Lancer maintenant pour essayer}}</a>
                    <span id="span_repasNuit"></span>
                </div>
            </div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Mon régime alimentaire (envoyé à l'IA)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Ce texte est envoyé à l'IA à chaque demande (proposer, adapter, vérifier), avec le plan de la diététicienne et tes goûts, ajoutés automatiquement. Il fonctionne avec n'importe quelle IA. Vide : texte par défaut.}}"></i></sup>
            </label>
            <div class="col-md-8">
                <textarea class="configKey form-control" data-l1key="ia_regime" id="ta_repasRegime" rows="12" style="font-size:12px" placeholder="{{Vide : texte par défaut du plugin}}"></textarea>
                <div style="margin-top:6px">
                    <a class="btn btn-default btn-sm" id="bt_repasRegimeDefaut"><i class="fas fa-undo"></i> {{Remettre le texte par défaut}}</a>
                    <a class="btn btn-default btn-sm" id="bt_repasConsignes"><i class="fas fa-copy"></i> {{Voir et copier tout ce que l'IA reçoit}}</a>
                    <span id="span_repasConsignes"></span>
                </div>
                <textarea class="form-control" id="ta_repasConsignes" rows="14" readonly style="display:none;margin-top:6px;font-size:12px"></textarea>
                <div class="help-block">{{Tu peux coller ce texte complet dans n'importe quelle IA (ChatGPT, Gemini, Mistral…) pour qu'elle connaisse ton régime, même sans le plugin.}}</div>
            </div>
        </div>
        <legend><i class="fas fa-calendar-alt"></i> {{Génération de la semaine}}</legend>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Proposer aussi les recettes de base du plugin}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Décoché : les menus sont faits uniquement avec tes recettes (IA, ajoutées à la main). Coché : les recettes fournies avec le plugin restent possibles, mais tes recettes passent devant.}}"></i></sup>
            </label>
            <div class="col-md-4"><input type="checkbox" class="configKey" data-l1key="base_actives"/></div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Salades et plats froids : température extérieure}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Commande Jeedom de température extérieure (ta station météo). Les salades, taboulés, poke bowls… ne sont proposés que si la moyenne des 3 derniers jours atteint le seuil. Vide : seulement pendant les mois choisis ci-dessous.}}"></i></sup>
            </label>
            <div class="col-md-4"><div class="input-group">
                <input class="configKey form-control roundedLeft" data-l1key="salade_temp_cmd" placeholder="#[Extérieur][Station météo][Température]#"/>
                <span class="input-group-btn"><a class="btn btn-default roundedRight" id="bt_repasTempCmd"><i class="fas fa-list-alt"></i></a></span>
            </div></div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Salades à partir de (°C)}}</label>
            <div class="col-md-2"><input type="number" min="5" max="35" class="configKey form-control" data-l1key="salade_seuil"/></div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Sans sonde : mois des salades}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Numéros des mois séparés par des virgules (5,6,7,8,9 = de mai à septembre).}}"></i></sup>
            </label>
            <div class="col-md-2"><input class="configKey form-control" data-l1key="salade_mois" placeholder="5,6,7,8,9"/></div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Génération automatique}}</label>
            <div class="col-md-4"><input type="checkbox" class="configKey" data-l1key="generation_auto"/></div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Jour de génération (jour J)}}</label>
            <div class="col-md-4">
                <select class="configKey form-control" data-l1key="jour_generation">
                    <option value="1">{{Lundi}}</option><option value="2">{{Mardi}}</option><option value="3">{{Mercredi}}</option>
                    <option value="4">{{Jeudi}}</option><option value="5">{{Vendredi}}</option><option value="6">{{Samedi}}</option><option value="7">{{Dimanche}}</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Heure de génération}}</label>
            <div class="col-md-4"><input type="number" min="0" max="23" class="configKey form-control" data-l1key="heure_generation"/></div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Part de recettes aimées (%)}}</label>
            <div class="col-md-4"><input type="number" min="0" max="100" class="configKey form-control" data-l1key="pct_favoris"/></div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Part de repas assemblés (%)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Repas assemblés : une protéine, des légumes et un féculent du carnet, associés selon leur famille de goût (ex. poulet tandoori, courgettes au cumin, riz basmati). Le reste de la semaine : des plats complets (lasagnes, hachis…), surtout les soirs plaisir. 0 = uniquement des plats complets.}}"></i></sup>
            </label>
            <div class="col-md-4"><input type="number" min="0" max="100" class="configKey form-control" data-l1key="pct_assemblages" placeholder="60"/></div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Écart avant de refaire une recette (semaines)}}</label>
            <div class="col-md-4"><input type="number" min="0" max="12" class="configKey form-control" data-l1key="ecart_semaines"/></div>
        </div>
    </fieldset>
</form>
<script>
$('#bt_repasAgendaVoir').off('click').on('click', function () {
    var zone = $('#repasAgendaTrouve').html('<i class="fas fa-spinner fa-spin"></i> {{Sauvegarde puis recherche…}}')
    $('#bt_savePluginConfig').trigger('click')
    setTimeout(function () {
        $.ajax({ type: 'POST', url: 'plugins/repas/core/ajax/repas.ajax.php', data: { action: 'agendaDetection' }, dataType: 'json', global: false,
            success: function (d) {
                if (d.state != 'ok') { zone.html('<span class="label label-danger">' + d.result + '</span>'); return }
                var r = d.result, h = '<div><b>' + $('<div>').text(r.txt).html() + '</b></div>'
                if (r.liste) {
                    h += '<table class="table table-condensed" style="margin:4px 0 0"><tr><th></th><th>{{Midi}}</th><th>{{Soir}}</th></tr>'
                    for (var i = 0; i < r.liste.length; i += 2) {
                        var c = function (x) { return x.cmd ? $('<div>').text(x.cmd).html() + ' <span class="label label-info">' + x.valeur + '</span>' : '<span style="opacity:.5">—</span>' }
                        h += '<tr><td>' + r.liste[i].jour + '</td><td>' + c(r.liste[i]) + '</td><td>' + c(r.liste[i + 1]) + '</td></tr>'
                    }
                    h += '</table>'
                }
                if (r.toutes) h += '<div class="help-block"><b>{{Commandes info de l\'équipement}} :</b> ' + $('<div>').text(r.toutes.join(' · ')).html() + '</div>'
                if (r.dayInfoFor) h += '<div class="help-block"><b>agenda::dayInfoFor({{demain}}) :</b> <code>' + $('<div>').text(r.dayInfoFor).html() + '</code></div>'
                zone.html(h)
            }
        })
    }, 800)
})

$('#bt_repasTempCmd').off('click').on('click', function () {
  jeedom.cmd.getSelectModal({ cmd: { type: 'info', subType: 'numeric' } }, function (result) {
    $('.configKey[data-l1key=salade_temp_cmd]').value(result.human)
  })
})
function repasCfg(action, data, span, ok) {
  $.ajax({
    type: 'POST', url: 'plugins/repas/core/ajax/repas.ajax.php', data: $.extend({ action: action }, data), dataType: 'json', global: false, timeout: 150000,
    error: function (x) { span.html('<span class="label label-danger">{{Erreur Jeedom}} (HTTP ' + x.status + ')</span>') },
    success: function (d) {
      if (d.state != 'ok') { span.html('<span class="label label-danger">' + $('<div>').text(d.result).html() + '</span>'); return }
      ok(d.result)
    }
  })
}
$('#bt_repasSitesConseilles').off('click').on('click', function () {
  var conseilles = ['marmiton.org', '750g.com', 'cuisineaz.com', 'cuisine.journaldesfemmes.fr', 'ricardocuisine.com', 'chefsimon.com', 'hervecuisine.com',
    'cuisineactuelle.fr', 'femmeactuelle.fr', 'papillesetpupilles.fr', 'ptitchef.com', 'lesfoodies.com', 'regal.fr', 'elle.fr', 'odelices.ouest-france.fr',
    'cuisine-libre.org', 'lacuisinedebernard.com', 'croq-kilos.com', 'demotivateur.fr', 'cookpad.com', 'mangerbouger.fr', 'recettefamille.uplodati.com']
  var ta = $('textarea[data-l1key=web_sites]')
  var deja = ta.val().split(/[\r\n]+/).map(function (l) { return l.trim().toLowerCase().replace(/^https?:\/\//, '').replace(/^www\./, '').replace(/\/.*$/, '') }).filter(Boolean)
  conseilles.forEach(function (c) { if (deja.indexOf(c) < 0) deja.push(c) })
  ta.val(deja.join('\n')).trigger('change')
})
$('#bt_repasRegimeDefaut').off('click').on('click', function () {
  repasCfg('iaRegimeDefaut', {}, $('#span_repasConsignes'), function (t) {
    $('#ta_repasRegime').val(t)
    $('#span_repasConsignes').html('<span class="label label-info">{{Texte par défaut remis : sauvegarde pour le garder}}</span>')
  })
})
$('#bt_repasConsignes').off('click').on('click', function () {
  var span = $('#span_repasConsignes')
  span.html('<i class="fas fa-spinner fa-spin"></i>')
  repasCfg('iaConsignes', {}, span, function (t) {
    var ta = $('#ta_repasConsignes')
    ta.val(t).show()
    ta[0].select()
    var ok = false
    try { ok = document.execCommand('copy') } catch (e) {}
    span.html(ok ? '<span class="label label-success">{{Copié}}</span>' : '<span class="label label-info">{{Sélectionné : copie-le}}</span>')
  })
})
$('#bt_repasNuit').off('click').on('click', function () {
  var span = $('#span_repasNuit')
  repasCfg('nuitMaintenant', {}, span, function () {
    span.html('<span class="label label-info">{{Lancé en arrière-plan : les recettes apparaîtront dans le panneau (Recettes) quand l\'IA aura fini}}</span>')
  })
})
$('#bt_repasWeb').off('click').on('click', function () {
  var span = $('#span_repasWeb')
  span.html('<i class="fas fa-spinner fa-spin"></i> {{Recherche « recette lasagnes »…}}')
  repasCfg('webTester', { url: $('.configKey[data-l1key=web_url]').val() }, span, function (r) {
    span.html('<span class="label label-success">' + $('<div>').text(r).html() + '</span>')
  })
})
$('#bt_repasTestClaude').off('click').on('click', function () {
  var span = $('#span_repasTestClaude')
  span.html('<i class="fas fa-spinner fa-spin"></i> {{Test en cours (une IA locale peut mettre quelques minutes)…}}')
  repasCfg('iaLancer', { quoi: 'tester', params: '{}' }, span, function (tache) {
    function suivre() {
      repasCfg('iaEtat', { tache: tache }, span, function (e) {
        if (e.etat === 'fini') { span.html('<span class="label label-success">' + $('<div>').text(e.resultat).html() + '</span>'); return }
        if (e.etat === 'erreur') { span.html('<span class="label label-danger">' + $('<div>').text(e.message).html() + '</span>'); return }
        span.html('<i class="fas fa-spinner fa-spin"></i> {{En attente de la réponse…}} ' + e.depuis + ' s')
        setTimeout(suivre, 3000)
      })
    }
    setTimeout(suivre, 2000)
  })
})
</script>
