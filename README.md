# Plugin Jeedom « repas » — v12.7

Repas selon le plan de la diététicienne : menu de la semaine, calories du jour, liste de courses et recettes. L'IA est ton plugin Agent Ollama (Ollama local) : il propose et adapte les recettes, compose les menus et relit les courses, depuis le panneau.

## Installation
1. Copie le dossier `repas` dans `/var/www/html/plugins/repas` (ou passe par ton GitHub, branche beta), puis active le plugin.
2. Dans la configuration du plugin :
   - coche « Afficher le panneau Repas » ;
   - vérifie la garde (semaines paires, portion enfant 0,7) et les jours de travail (gamelles).
3. Ouvre le panneau : menu Accueil → Repas, ou `index.php?v=d&m=repas&p=panel` (adresse pour Fully Kiosk).

## L'IA : le plugin Agent Ollama
- Installe le plugin **Agent Ollama** (ollamaAgent) et crée un agent de type **Repas**. L'adresse d'Ollama et le modèle se règlent dans Agent Ollama.
- Configuration du plugin repas → Intelligence artificielle : choisis l'agent (automatique : celui de type Repas), un autre modèle si tu veux, et la mémoire de la demande (16384 conseillé), puis « Tester l'IA ».
- Rien à installer dans le plugin repas : il garde ses règles et envoie ses demandes à Agent Ollama.
- **Mon régime alimentaire** (configuration) : texte envoyé à l'IA à chaque demande, modifiable. Le plan de la diététicienne et tes goûts y sont ajoutés automatiquement.
  - « Voir et copier tout ce que l'IA reçoit » donne le texte complet, à coller dans n'importe quelle IA, même sans le plugin.
- **Recettes → « Proposer »** :
  - tu écris ton envie ;
  - l'IA propose 1 à 5 recettes gourmandes adaptées au plan ;
  - pour chacune : Modifier, Enregistrer ou Écarter.
- **Recettes → « Vérifier »** (sur chaque recette) :
  - l'IA contrôle la recette par rapport au plan de la diététicienne : quantités, matière grasse cachée, légumes verts, IG des féculents, fait maison, goûts ;
  - il s'appuie sur les calculs du plugin, midi et soir (calories, apports, écarts) ;
  - il donne un verdict (conforme, à améliorer, non conforme), les points forts et faibles, et le moment conseillé (midi, soir ou les deux), avec la raison ;
  - un bouton applique le moment conseillé ; un autre ouvre la recette corrigée, à relire puis enregistrer ;
  - le résultat reste affiché sur la recette.
- **Modifier une recette → « Adapter avec l'IA »** :
  - change les quantités ou ajoute des ingrédients, puis dis ce que tu veux (« plus crémeuse »…) ;
  - l'IA garde tes changements et réécrit les étapes ;
  - s'il le faut, il rééquilibre le reste pour rester dans le plan (par exemple, moins d'huile si tu as ajouté du fromage) ;
  - le plugin vérifie ensuite la recette avant de l'enregistrer.

## Le panneau
- **Aujourd'hui** :
  - collations, repas du midi et du soir (Mangé, Annuler, Changer, Recette, 👍/👎, note) ;
  - calories et apports de la journée, menu de demain, bilan de la semaine.
- **Semaine** :
  - les repas du vendredi soir au vendredi midi, avec le choix du plat et des couverts ;
  - gamelles 🥡, soirs plaisir ;
  - alertes : œufs (3 maximum), protéines riches le midi (3 maximum), répétitions.
- **Courses** :
  - liste calculée depuis les repas de la semaine, les achats fixes (collations, fruit, laitage) et ce qui est déjà au frigo ;
  - rangée par rayon ;
  - on coche ce qui est acheté, et ça entre au frigo avec une date limite automatique.
- **Frigo** : ce qu'il reste (frigo, congélateur, placard), avec les dates limites.
- **Recettes** : recettes de base, ajoutées à la main ou par l'IA (badge « IA »), avec avis, note et « Version diét » (la recette pour 1 portion, midi et soir).
- **Mes goûts** : « je n'aime pas » (avec remplaçant), « j'adore », temps maximum, matériel, plan de la diététicienne.

## Entrées (v12.7)
- **Plan diététique → ligne « Entrée »** (page du plugin, midi et soir) : écris par exemple « petite salade ». Rempli = une entrée est ajoutée à chaque repas de ce moment ; vide = pas d'entrée.
- L'entrée est une recette de la sorte **🥗 Entrée** : 15 entrées légères fournies (salade verte, carottes râpées, céleri rémoulade, betterave-mâche, coleslaw, veloutés…), ou les tiennes (Nouvelle recette → Sorte « Entrée »).
- **Recettes → « Repérer les entrées »** : liste les recettes du carnet qui ressemblent à une entrée (salades, crudités, soupes…) ; « Entrée » la range dans les entrées, « Non » la laisse où elle est.
- Le plugin change d'entrée à chaque repas, toujours la même pour un repas donné. Dans le panneau : 🔀 entrée suivante, ✕ pas d'entrée ce repas ; dans la semaine, un menu par repas (Auto, une entrée précise, Sans entrée). 👎 sur une entrée = elle n'est plus proposée.
- L'entrée compte dans la liste de courses, les calories, le frigo (Mangé) et les commandes ingrédients / préparation.
- La règle « pas de salade quand il fait froid » ne s'applique pas aux entrées (c'est le plan qui les demande).

## Règles appliquées
- **Quantités :** chaque repas est ajusté au plan.
  - Midi : 200 à 225 g de féculents cuits, 150 g de légumes.
  - Soir : 125 g de féculents cuits, 200 g de légumes.
  - Midi et soir : 150 g de protéines et 1 c. à soupe de matière grasse.
  - Une recette hors plan est **adaptée au plan** quand elle est enregistrée (par l'IA ou à la main) :
    - elle est ramenée à 1 portion ;
    - féculents, protéines et légumes sont mis aux quantités du plan ;
    - la matière grasse est limitée à 1 c. à soupe ;
    - s'il manque des légumes, une poêlée maison de saison est ajoutée (2 légumes, oignon ou échalote, ail, herbe ou épice), avec sa préparation, et jamais avec un légume que tu n'aimes pas ;
    - s'il manque le féculent, il est ajouté ;
    - les changements sont notés dans le commentaire de la recette.
  - Seule une recette sans viande, poisson ni œuf ne peut pas être adaptée.
- **Protéines :**
  - viande rouge, poisson gras et charcuterie le midi seulement ;
  - poisson blanc et fruits de mer le soir ;
  - œufs 3 repas par semaine au maximum.
- **Fait maison :** les produits tout prêts (purées, poêlées…) sont remplacés par les légumes bruts.
- **Le soir :** féculents à index glycémique bas.
- **Salades :** proposées seulement s'il fait chaud.
- **Garde :** semaines paires, l'enfant ajoute 0,7 portion.
- **Génération automatique :** le jour J (vendredi 8 h par défaut), avec la liste de courses.

## Commandes Jeedom (pour les tuiles)
- **Repas :** collations, repas midi et soir, demain, prochain repas (nom, ingrédients, calories), ingrédients et préparation midi et soir, gamelle à préparer.
- **Calories et apports :** calories midi, soir, jour et moyenne de la semaine ; protéines, glucides, lipides et fibres.
- **Semaine et courses :** menu de la semaine, liste de courses, courses restantes.
- **Actions :** valider, annuler, changer ou choisir le plat midi et soir ; liker ; générer la semaine et la liste de courses ; rafraîchir.

## Calories
Les calories sont des estimations à partir de la table Ciqual (Anses), à 10 à 20 % près. Les ingrédients introuvables sont listés comme « non comptés ».

## Historique
- **v12.7** : entrées. Ligne « Entrée » dans le plan (midi et soir) : une entrée à chaque repas, prise dans la nouvelle sorte « 🥗 Entrée » (15 entrées légères fournies). « Repérer les entrées » range d'un clic les salades, crudités et soupes du carnet. Entrée changeable ou retirée repas par repas ; comptée dans les courses, les calories et le frigo.
- **v12.6** : la sauce quand elle rend le repas meilleur. Recettes trouvées sur le web : leur sauce devient ta sauce maison au goût le plus proche, et un plat sec ou fade (grillé, rôti, vapeur, papillote) reçoit la sauce qui va le mieux ; un plat déjà en sauce n'en prend pas une deuxième. « Relier aux sauces » fait de même sur le carnet (ajout seulement sur les plats complets, refusé si le plat sortirait du plan). Assemblages : sauce ajoutée quand ni la protéine ni les légumes n'en ont déjà une (au lieu d'au hasard).
- **v12.5** : sauces maison. Nouvelle sorte « Sauce » (🥫) et 17 sauces de départ légères (tomate basilic, provençale, curry coco, teriyaki, aigre-douce, moutarde à l'ancienne, crème au poivre, citron-aneth, yaourt-menthe, béchamel légère, fromage blanc aux herbes, pesto sans fromage, chimichurri, cheddar légère, barbecue, yaourt tandoori, chermoula). Une ligne « sauce tomate », « pesto », « béchamel »… (toute prête) est remplacée par ta sauce, détaillée en ingrédients bruts pour les courses et les apports, avec sa préparation dans les étapes. Bouton « Relier aux sauces » (et quelques recettes chaque nuit) : l'IA repère les recettes qui font leur propre sauce au même goût et la remplace par la tienne (vérifié par le plugin, « Délier » pour revenir en arrière). Assemblages : sauce facultative (Composer moi-même, agent, génération automatique). L'IA prend tes sauces quand elle écrit une recette, et « Proposer » peut créer de nouvelles sauces.
- **v12.4** : nettoyage du code. Retirés : les anciennes mises à jour (v5 à v23 : Open Prices, tickets, Mealie, mcpIA, IA Claude, IMAP, anciennes recettes, agenda intégré) qui tournaient à chaque mise à jour ; les appels directs à l'IA qui bloquaient la page (remplacés par les demandes en arrière-plan) ; des fonctions, réglages et données que plus rien n'utilisait ; le dossier resources vide. Les goûts de départ (cheddar et emmental seulement) ne sont plus remis à chaque mise à jour : seulement à la première installation.
- **v12.3** : on peut fermer le panneau pendant que l'IA travaille. La demande continue sur Jeedom ; à la réouverture (sur n'importe quel appareil), le panneau reprend son suivi, et affiche le résultat même si elle a fini entre-temps : propositions gardées dans Recettes jusqu'à Enregistrer ou Écarter, recette adaptée rouverte, menu et vérification déjà enregistrés.
- **v12.2** : recherche web approfondie (réglage « Recherche » : rapide 1 site, approfondie 4 sites, très approfondie 20 sites). Le plugin fouille plusieurs sites préférés tirés au hasard, lit plus de recettes qu'il n'en faut (une par site, sans les copies d'un site à l'autre), puis garde pour l'IA les plus proches de la demande, sans ce que tu n'aimes pas et pas trop compliquées. Bouton « Ajouter les sites conseillés » (22 sites de recettes).
- **v12.1** : Recettes → « Exporter » / « Importer » : ton carnet (recettes de l'IA, du web, perso, assemblages composés, avis sur les recettes de base) passe d'un Jeedom à l'autre dans un fichier .json. À l'import, une recette déjà présente (même nom) n'est pas doublée : elle reçoit seulement ton avis, ta note et ton commentaire s'il n'y en avait pas ; les assemblages retrouvent leurs éléments.
- **v12.0** : une seule IA, le plugin Agent Ollama. Abonnement Claude (programme Claude Code, connexion, jeton), clé API Anthropic, « autre IA » et l'ancien relais agentia retirés : plus de dépendances à installer. À la mise à jour, le jeton, la clé et le dossier de connexion Claude sont effacés. Les règles du régime, les vérifications et l'agent repas restent dans le plugin ; ils envoient leurs demandes à Agent Ollama.
- **v11.8** : IA « Le plugin Agent Ollama » : l'IA et l'agent du plugin repas passent par ton plugin ollamaAgent (son adresse d'Ollama, le modèle de l'agent choisi, de type Repas par défaut ; modèle et taille de contexte réglables). Choisi tout seul si ollamaAgent est installé et qu'aucune IA n'est réglée. Courses : garde-fous renforcés sur les regroupements proposés par l'IA (couleur, morceau, variété : « oignon rouge » reste à part).
- **v11.7** : liste de courses sans doublons. Herbes, épices et aromates regroupés selon leur forme (« gingembre frais râpé » = « gingembre frais », « curcuma » = « curcuma en poudre », mais coriandre fraîche ≠ coriandre en poudre) ; herbes fraîches en bouquets, épices en pot (rien si le pot est au placard), rangées au bon rayon. L'IA (ou l'agent) relit la liste après chaque menu qu'elle compose, et sur le bouton « Regrouper les doublons » : le plugin vérifie, additionne les quantités et retient chaque regroupement (liste « regroupements appris », modifiable).
- **v11.6** : nouvelle action `tuile` (données légères pour la tuile Repas du plugin Tuiles : semaine avec les recettes, journée, collations, liste de courses, plats au choix). Rien d'autre ne change.
- **v8.9** : Ollama libère la mémoire 5 min après la dernière demande, au lieu de 30.
- **v11.5** : recettes des blogs sans données « Recipe » (WordPress) lues quand même (liste sous « Ingrédients », étapes sous « Préparation ») ; liens collés depuis Facebook nettoyés (fbclid, utm…) ; réglage « Sites préférés » : la recherche web commence par ces sites et lit leurs résultats en premier.
- **v11.4** : conditionnements. La liste de courses arrondit au paquet (« 450 g · 📦 1 kg, 550 g en plus au frigo ») ; bouton 📦 pour cocher la quantité vraiment achetée, le plugin retient la taille du paquet ; le paquet entier entre au frigo ; « Paquets entamés pas encore prévus » (Frigo et Courses) avec bouton ❄️ Congeler (3 mois) ; l'agent voit ce qui est à caser en priorité ; liste des conditionnements modifiable dans Frigo.
- **v11.3** : repas avec invités (agenda au-dessus de l'habituel) : le menu « Auto (n) » affiche le vrai nombre de couverts, l'IA et l'agent savent combien de personnes sont à table et que c'est à la maison (plus de « au travail » ni de gamelle ce midi-là) ; le résumé de l'IA n'est plus répété dans « Pourquoi ces repas ».
- **v11.2** : les commandes de ton Agenda (« J0 Couverts midi » … « J6 Couverts soir ») sont reconnues. Nouveau réglage « Couverts habituels dans l'agenda » (2 par défaut) : au-dessus = invités, en dessous = quelqu'un ne mange pas là, 0 = personne. Le bouton « Voir les commandes trouvées » liste aussi toutes les commandes de l'équipement.
- **v11.0** : lien avec l'Agenda par **équipement** : tu choisis ton équipement Agenda dans la configuration et le plugin y trouve tout seul les commandes de couverts (nom contenant « couverts », « midi » ou « soir » et le jour : aujourd'hui, demain, après-demain, J+2… J+6, ou un jour de la semaine). Bouton « Voir les commandes trouvées ». Les commandes choisies une par une (v10.8-10.9) sont retirées.
- **v10.9** : l'agenda sur **7 jours** (une commande par repas, aujourd'hui → dans 6 jours, toujours choisies à la main) : le menu de la semaine en tient compte. Puis **chaque heure**, le plugin suit les changements de l'agenda : personne à la maison pour un repas prévu = le plat est déplacé vers un repas libre plus tard dans la semaine (sinon retiré), ses gamelles recalculées ; absence annulée = le repas est complété ; invités = quantités augmentées ; liste de courses recalculée (ce qui est coché reste). Le dernier changement est affiché dans l'état du plugin.
- **v10.8** : **lien avec le plugin Agenda**, par des commandes info choisies à la main dans la configuration (aucun lien automatique) : couverts midi et soir, aujourd'hui et demain. 0 = personne à la maison : pas de repas ni de courses (la génération, l'IA et l'agent le savent). Plus de personnes que prévu = invités, les quantités augmentent ; ton fils absent une semaine de garde = portion enfant retirée. Repère 📅 dans la semaine et le jour.
- **v10.7** : **mémoire de l'IA**. Quelques notes sur tes goûts (25 au plus), gardées par le plugin et envoyées avec chaque demande à l'IA (recettes, vérification, menu, agent). L'agent les tient à jour avec 3 outils (noter, corriger, oublier) à partir de tes retours : repas qu'il avait choisis et que tu as remplacés, ce que tu as cuisiné avec tes notes, ♥ et commentaires, recettes refusées. Le menu en une demande peut aussi ajouter jusqu'à 3 notes. Tuile « Ce que l'IA sait de moi » (onglet Goûts) : ajouter, corriger, valider ✓ (l'agent n'y touche plus), oublier. Le régime et le plan passent toujours avant la mémoire.
- **v10.6** : « Mon agenda » retiré du plugin repas (il deviendra un plugin à part, réutilisable par les autres plugins).
- **v10.4** : pas de réglage pour les répétitions : l'IA et l'agent jugent eux-mêmes entre variété et simplicité (même féculent ou même protéine deux soirs de suite si ça évite de cuisiner, en gardant la semaine variée) et l'expliquent. L'agent est informé des répétitions quand il vérifie son menu, sans que ce soit bloquant.
- **v10.2** : l'agent reçoit aussi des remarques non bloquantes quand il vérifie le menu (même féculent deux fois dans la semaine, même sorte de protéine deux repas de suite), pour qu'il améliore la variété. Ligne du log en double retirée.
- **v10.1** : **agent Repas**. Le menu de la semaine (la nuit ou bouton « Composer avec l'IA ») est fait par un agent : l'IA travaille en plusieurs tours avec des outils limités au plugin (lire le frigo, chercher dans le carnet, voir une recette, assembler protéine + légumes + féculent de familles compatibles, vérifier le menu, l'enregistrer, finir). Le plugin vérifie chaque règle (moment, gamelles transportables, œufs, protéines riches, doublons, même protéine assemblée deux fois) et explique chaque refus pour que l'agent corrige. S'il n'enregistre rien, le menu calculé reste. « Ce qu'a fait l'agent » dans l'onglet Semaine. Réglages : « En agent » et nombre de tours (20).
- **v10.0** : **repas assemblés**. Le carnet a maintenant des éléments en plus des plats complets : 🍗 protéines, 🥦 légumes, 🍚 féculents, chacun pour 1 portion au plan (150 g de protéine, 150 g de légumes, 85 g de féculent cru) et avec une famille de goût (français, méditerranéen, oriental, indien, asiatique, mexicain, passe-partout). La génération associe ce qui va ensemble (même famille, légumes de saison, féculent à IG bas le soir) et varie protéines et légumes dans la semaine ; réglage « Part de repas assemblés » (60 % par défaut), les soirs plaisir gardent un vrai plat. 32 éléments fournis. Dans la semaine : « 🧩 Composer moi-même… » pour choisir protéine + légumes + féculent. L'IA peut proposer des éléments seuls (choix « Protéines / Légumes / Féculents » dans Proposer). Gamelles, courses et apports fonctionnent comme pour un plat.
- **v9.4** : l'oignon, l'échalote et l'ail ne comptent plus que pour 40 g dans les légumes du plan (ramenés à 60 g au plus) ; s'il manque des légumes, ceux de la recette sont augmentés (carotte, potiron… au plus ×1,5), puis des légumes verts sont ajoutés. Propositions en double retirées. Consignes à l'IA : garder le féculent d'origine le midi, purée en écrasé moitié pommes de terre, une recette différente par source.
- **v9.3** : SearXNG fouille davantage : jusqu'à 20 résultats et 12 pages lues par recherche, une 2e recherche (« … marmiton ») si la 1re ne suffit pas, une recette par site, pages non lisibles ignorées sans bloquer le site. La nuit : recherches de plats précis (ce qui manque dans le carnet × légume de saison) au lieu d'une recherche vague. Demandes courtes : 3 recettes du web au lieu de 2.
- **v9.2** : recettes du web **fidèles à l'original** (réglage « Recettes du web », par défaut) : mêmes ingrédients, mêmes épices, même cuisson ; seul ce que le régime impose change, et chaque changement est listé. **Lien de recette** (Marmiton…) collé dans la demande : cette recette-là est adaptée. Modèle de format neutre (l'IA recopiait le squelette « brocoli, courgette, curry »).
- **v9.1** : réflexion limitée la nuit (Qwen3 pouvait réfléchir plus d'une heure sans écrire la réponse) : au-delà de 2500 mots-unités, le plugin arrête et demande la réponse directement. Réponse écrite mais mal rangée (clés « Ingrédients », « Titre », quantités « 150 g »…) : lue quand même, sinon courte remise en forme demandée à l'IA. Si rien n'est lisible, la réponse complète est écrite dans le log.
- **v9.0** : **menu de la semaine fait par l'IA, la nuit**. Une fois par semaine, la nuit avant le jour J, l'IA choisit les repas dans ton carnet en suivant le plan (gamelles transportables, œufs, protéines riches, variété, temps, stock à finir). Le plugin vérifie chaque choix : s'il ne respecte pas une règle, le repas calculé reste. Le matin, la semaine et la liste de courses sont prêtes ; « Pourquoi ces repas » dans l'onglet Semaine. Si l'IA échoue, le plugin fait la semaine comme avant. Menu et propositions passent dans le même travail de nuit, l'un après l'autre. Bouton « Composer avec l'IA » dans l'onglet Semaine.
- **v8.8** : IA locale plus rapide et plus tolérante.
  - Option « Demandes courtes », cochée par défaut, qui n'envoie plus :
    - la liste des aliments ni celle des assaisonnements (déjà résumées dans le régime) ;
    - les recettes du carnet sans rapport avec la demande ;
    - plus de 2 recettes du web, chacune raccourcie.
    Résultat : environ 2 500 mots-unités au lieu de 7 000.
  - La réponse est lue même si l'IA la range autrement (une recette seule, des ingrédients écrits en clair, des étapes en liste).
  - Si la réponse reste illisible, son début est noté dans le log.
  - Les messages d'erreur indiquent le nom de l'IA utilisée.
- **v8.7** : inspiration sur le web avec SearXNG.
  - Avant de proposer, le plugin cherche ta demande sur le web (ou, la nuit, ce qui manque dans ton carnet).
  - Il lit les recettes trouvées (ingrédients et étapes publiés par les sites) et les donne à l'IA comme inspiration.
  - Les propositions gardent le lien « inspirée de… ».
  - Bouton « Tester la recherche » dans la configuration.
- **v8.6** : suivi en direct de l'IA.
  - Une fenêtre en bas de l'écran montre la phase en cours (lecture de la demande, réflexion, écriture, vérification), le temps écoulé sur le délai maximal et le texte qui s'écrit.
  - Avec Ollama, la réponse arrive mot par mot, en mode flux.
- **v8.5** : l'IA respecte ta demande.
  - Ton envie est placée à la fin, en « demande prioritaire » : l'IA ne doit proposer que ce plat ou ses variantes.
  - L'exemple de format n'est plus une vraie recette (avant : un poulet au curry, que les IA locales recopiaient).
  - Contexte d'Ollama porté à 16 384.
- **v8.4** : propositions de nuit.
  - Quand : la nuit avant la génération de la semaine, ou chaque nuit, à l'heure choisie.
  - Ce qui est demandé : l'IA comble ce qui manque dans le carnet (par exemple les œufs du soir), ou suit ton envie.
  - Réflexion : l'IA a le droit de réfléchir longtemps, avec un délai d'1 h par défaut.
  - Le matin : les recettes t'attendent dans Recettes, badge 🌙, à garder, modifier ou écarter.
  - Bouton « Lancer maintenant pour essayer » dans la configuration.
- **v8.3** : Ollama passe par son API native.
  - La réflexion est vraiment coupée (think: false).
  - Le JSON est forcé et le contexte fixé à 8192.
  - Le temps et la vitesse de chaque réponse sont notés dans le log repas.
- **v8.2** : option « Répondre sans réfléchir », cochée par défaut, pour Qwen3 et les autres modèles qui réfléchissent avant de répondre : réponses beaucoup plus rapides sur processeur. Le texte de réflexion éventuel est retiré de la réponse.
- **v8.1** : prêt pour une IA locale (Ollama).
  - Les demandes à l'IA (proposer, adapter, vérifier, tester) tournent en arrière-plan : plus de coupure après 5 min par le serveur web, et on peut fermer le panneau.
  - Délai d'attente réglable : par défaut 240 s pour Claude, 900 s pour une autre IA.
  - Option « Forcer une réponse JSON » pour les IA compatibles OpenAI, cochée par défaut.
- **v8.0** : indépendant de l'IA choisie.
  - Le régime alimentaire est un texte modifiable dans la configuration, envoyé à chaque demande (proposer, adapter, vérifier).
  - Nouveau mode « Autre IA » : ChatGPT, Mistral, Gemini, Ollama…
  - Bouton pour voir et copier tout ce que l'IA reçoit.
  - Le panneau affiche le nom de l'IA utilisée.
- **v7.9** : bouton « Vérifier » sur chaque recette : Claude contrôle le respect du plan et conseille midi, soir ou les deux, avec une correction à appliquer si besoin.
- **v7.8** : fromages, seulement cheddar et emmental.
  - Recettes modifiées :
    - poulet citronné aux linguines à l'emmental ;
    - gratin d'aubergines au poulet et à l'emmental, à la place de la parmigiana ;
    - quiche au saumon à l'ail et à l'aneth ;
    - gratin pommes de terre-chorizo à l'emmental, à la place de la reblochonnade ;
    - tarte fine et chaussons au cheddar ;
    - butternut rôtie au cheddar ;
    - pizza jambon-champignons à l'emmental allégé.
  - Les autres fromages (parmesan, mozzarella, chèvre, feta, raclette, reblochon, camembert, Boursin, fromage frais…) sont ajoutés aux goûts « je n'aime pas », remplacés par de l'emmental râpé. Ça vaut aussi pour les recettes ajoutées à la main.
  - Cheddar et emmental sont ajoutés aux goûts « j'adore ».
  - Claude n'utilise plus que ces deux fromages ; le fromage blanc et le yaourt restent possibles dans les sauces.
- **v7.7** : légumes verts d'abord, index glycémique plus bas.
  - Consignes de Claude :
    - au moins la moitié des légumes en légumes verts ;
    - carottes, potiron et butternut en petite quantité ;
    - pommes de terre une recette sur quatre au plus, entières avec la peau ;
    - plus de purée classique : écrasé pommes de terre et haricots blancs, ou purée de légumes verts ;
    - féculent à IG bas le soir.
  - Poêlées d'hiver : la poêlée carotte-poireau et la poêlée potiron-épinards sont remplacées par haricots verts-champignons et chou vert-poireau.
  - Recettes revues :
    - tajine aux pois chiches et courgettes ;
    - civet aux tagliatelles complètes ;
    - fondue d'endives et concombres farcis aux lentilles ;
    - quiche au quinoa ;
    - curry de butternut et butternut rôtie avec des épinards.
  - Nouvelle recette : bœuf braisé à la moutarde, haricots verts et écrasé pommes de terre-haricots blancs.
- **v7.6** :
  - 21 nouvelles recettes adaptées au plan (badge « Claude », lien vers la recette d'origine), ajoutées automatiquement à la mise à jour :
    - 16 inspirées de *La cuisine des souvenirs* (lacuisinedessouvenirs.com) ;
    - 5 inspirées de la page *Les secrets de la cuisine de maman* ;
  - correction des calories : « 1 pincée », « 1 gousse », « 2 cm » de gingembre, le bouquet garni et le laurier étaient comptés comme 100 g ; le fromage frais à 0 % était compté gras ;
  - ces unités sont aussi reconnues quand on tape une recette (« 1 pincée de cumin »).
- **v7.5** :
  - le légume ajouté pour le plan est maintenant une poêlée maison de saison, au lieu de haricots verts nature :
    - 8 poêlées possibles (courgette et poivron, aubergine et tomate, champignons et poireau, chou-fleur et brocoli, potiron et épinards…) ;
    - jamais avec un légume que tu n'aimes pas ;
    - la façon de la faire est ajoutée aux étapes et affichée dans le panneau ;
  - Claude a pour consigne de ne jamais utiliser un aliment que tu n'aimes pas.
- **v7.4.1** : consignes de Claude enrichies pour des légumes gourmands :
  - toujours une base oignon, échalote ou ail, 2 ou 3 légumes de saison intégrés au plat ;
  - des cuissons qui colorent (rôtis, poêlés, déglacés), des épices et des herbes ;
  - jamais de haricots verts nature par défaut ;
  - « Adapter avec Claude » relève aussi les légumes fades.
- **v7.4** : bouton « Connecter mon abonnement Claude » dans la configuration. Il ouvre le lien de connexion, tu colles le code, et le jeton est enregistré tout seul.
- **v7.3.1** : installation de Claude Code corrigée. L'installateur officiel refuse root : il est maintenant lancé en tant que www-data, l'utilisateur de Jeedom.
- **v7.3** :
  - le pont mcpIA est retiré : Claude est appelé directement par le plugin, avec l'abonnement (dépendance Claude Code) ou une clé API ;
  - nouveau bouton « Proposer avec Claude » ;
  - nouveau bouton « Adapter avec Claude » sur une recette que tu modifies.
- **v7.2** :
  - les recettes hors plan sont adaptées au plan au lieu d'être refusées ;
  - Claude reçoit la liste des quantités changées pour ajuster les étapes ;
  - les recettes déjà enregistrées hors plan sont adaptées une fois, à la mise à jour.
- **v7.1** : plugin simplifié.
  - Retirés :
    - les tickets de caisse (PDF, Google Drive, script Gmail) ;
    - les prix, produits, magasins et budget ;
    - Mealie et ses recettes ;
    - la dépendance pdftotext.
  - Les tables, réglages et commandes correspondants sont supprimés automatiquement à la mise à jour.
  - La liste de courses est rangée par rayon.
- **v7.0** : pont avec mcpIA. Claude lit le plan, ajoute des recettes contrôlées par le plan et les place au menu.
