<?php
if (!isConnect('admin')) {
    throw new Exception('{{401 - Accès non autorisé}}');
}
$plugin = plugin::byId('repas');
sendVarToJS('eqType', $plugin->getId());
$eqLogics = eqLogic::byType($plugin->getId());

$alimentsLabels = array(
    'feculents' => 'Féculents',
    'legumes' => 'Légumes',
    'vpo' => 'Viandes, poissons, œufs',
    'laitiers' => 'Produits laitiers',
    'fruits' => 'Fruits',
    'matieres_grasses' => 'Matières grasses',
    'sucres' => 'Produits sucrés',
);
?>

<div class="row row-overflow">
    <!-- ===== Page d'accueil du plugin ===== -->
    <div class="col-xs-12 eqLogicThumbnailDisplay">
        <legend><i class="fas fa-cog"></i> {{Gestion}}</legend>
        <div class="eqLogicThumbnailContainer">
            <div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf">
                <i class="fas fa-wrench"></i><br><span>{{Configuration}}</span>
            </div>
            <div class="cursor logoSecondary" id="bt_repasPanel">
                <i class="fas fa-utensils"></i><br><span>{{Ouvrir le panneau}}</span>
            </div>
        </div>

        <legend><i class="fas fa-table"></i> {{Équipement}}</legend>
        <div class="eqLogicThumbnailContainer">
            <?php
            foreach ($eqLogics as $eqLogic) {
                $opacity = ($eqLogic->getIsEnable()) ? '' : 'disableCard';
                echo '<div class="eqLogicDisplayCard cursor ' . $opacity . '" data-eqLogic_id="' . $eqLogic->getId() . '">';
                echo '<img src="' . $plugin->getPathImgIcon() . '"/>';
                echo '<br><span class="name">' . $eqLogic->getHumanName(true, true) . '</span>';
                echo '</div>';
            }
            ?>
        </div>

        <!-- ===== Plan diététique ===== -->
        <legend><i class="fas fa-apple-alt"></i> {{Plan diététique}}
            <a class="btn btn-success btn-sm pull-right" id="bt_repasSavePlan"><i class="fas fa-check-circle"></i> {{Sauvegarder le plan}}</a>
            <a class="btn btn-default btn-sm pull-right" id="bt_repasResetPlan" style="margin-right:5px;"><i class="fas fa-undo"></i> {{Plan d'origine}}</a>
        </legend>
        <form class="form-horizontal" id="form_repasPlan">
            <fieldset>
                <div class="form-group">
                    <label class="col-sm-3 control-label">{{Date du suivi}}</label>
                    <div class="col-sm-3"><input type="date" class="form-control planAttr" data-path="date_suivi"/></div>
                </div>
                <div class="form-group">
                    <label class="col-sm-3 control-label">{{Collation du matin}}</label>
                    <div class="col-sm-7"><input class="form-control planAttr" data-path="collation_matin"/></div>
                </div>
                <div class="form-group">
                    <label class="col-sm-3 control-label">{{Collation de l'après-midi}}</label>
                    <div class="col-sm-7"><input class="form-control planAttr" data-path="collation_am"/></div>
                </div>

                <div class="form-group">
                    <label class="col-sm-3 control-label">{{Composition des repas}}</label>
                    <div class="col-sm-7">
                        <table class="table table-condensed table-bordered">
                            <thead><tr><th></th><th>{{Déjeuner}}</th><th>{{Dîner}}</th></tr></thead>
                            <tbody>
                                <?php foreach (array('entree' => 'Entrée', 'feculent' => 'Féculents', 'legumes' => 'Légumes', 'vpo' => 'Viande / poisson / œufs', 'huile' => 'Huile', 'extra' => 'En plus') as $k => $lbl) { ?>
                                <tr>
                                    <td><?php echo $lbl; ?><?php if ($k == 'entree') { ?> <sup><i class="fas fa-question-circle tooltips" title="{{Rempli (ex. « petite salade ») = une recette de la sorte Entrée est ajoutée à chaque repas, avec ses courses et ses calories. Vide = pas d'entrée.}}"></i></sup><?php } ?></td>
                                    <td><input class="form-control input-sm planAttr" data-path="midi.<?php echo $k; ?>"<?php echo $k == 'entree' ? ' placeholder="{{vide = pas d\'entrée}}"' : ''; ?>/></td>
                                    <td><input class="form-control input-sm planAttr" data-path="soir.<?php echo $k; ?>"<?php echo $k == 'entree' ? ' placeholder="{{vide = pas d\'entrée}}"' : ''; ?>/></td>
                                </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-3 control-label">{{Œufs : repas maximum par semaine}}</label>
                    <div class="col-sm-2"><input type="number" min="0" class="form-control planAttr" data-path="regles.max_oeufs"/></div>
                </div>
                <div class="form-group">
                    <label class="col-sm-3 control-label">{{Protéines riches le midi : maximum par semaine}}
                        <sup><i class="fas fa-question-circle tooltips" title="{{Viande rouge, poisson gras, saucisses. Interdites le soir.}}"></i></sup>
                    </label>
                    <div class="col-sm-2"><input type="number" min="0" class="form-control planAttr" data-path="regles.max_riches_midi"/></div>
                </div>
                <div class="form-group">
                    <label class="col-sm-3 control-label">{{Le soir : féculents × / légumes ×}}
                        <sup><i class="fas fa-question-circle tooltips" title="{{Les recettes « midi et soir » sont écrites en portions du midi. Le soir, les féculents et les légumes sont multipliés par ces coefficients (125/210 ≈ 0,6 et 200/150 ≈ 1,33).}}"></i></sup>
                    </label>
                    <div class="col-sm-2"><input type="number" step="0.05" min="0" class="form-control planAttr" data-path="regles.ratio_soir_feculent"/></div>
                    <div class="col-sm-2"><input type="number" step="0.05" min="0" class="form-control planAttr" data-path="regles.ratio_soir_legumes"/></div>
                </div>
                <div class="form-group">
                    <label class="col-sm-3 control-label">{{Achats fixes par jour}}
                        <sup><i class="fas fa-question-circle tooltips" title="{{Collations, fruit du midi, laitage du soir. Multipliés par 7 dans la liste de courses. Une ligne par article, avec la quantité.}}"></i></sup>
                    </label>
                    <div class="col-sm-7"><textarea class="form-control planAttr" rows="6" data-path="courses_jour"></textarea></div>
                </div>
                <div class="form-group">
                    <label class="col-sm-3 control-label">{{Basiques du placard}}
                        <sup><i class="fas fa-question-circle tooltips" title="{{Jamais ajoutés automatiquement à la liste de courses (sel, huile, épices…). Une ligne par mot.}}"></i></sup>
                    </label>
                    <div class="col-sm-7"><textarea class="form-control planAttr" rows="4" data-path="basiques"></textarea></div>
                </div>

                <div class="form-group">
                    <label class="col-sm-3 control-label">{{Aliments autorisés}}
                        <sup><i class="fas fa-question-circle tooltips" title="{{Un aliment par ligne. « +/- » au début = occasionnel. « (midi) » à la fin = déjeuner uniquement.}}"></i></sup>
                    </label>
                    <div class="col-sm-7">
                        <?php foreach ($alimentsLabels as $k => $lbl) { ?>
                        <label><?php echo $lbl; ?></label>
                        <textarea class="form-control planAttr" rows="5" data-path="aliments.<?php echo $k; ?>" style="margin-bottom:8px;"></textarea>
                        <?php } ?>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-3 control-label">{{Conseils de la diététicienne}}</label>
                    <div class="col-sm-7"><textarea class="form-control planAttr" rows="6" data-path="conseils"></textarea></div>
                </div>
                <div class="form-group">
                    <label class="col-sm-3 control-label">{{Assaisonnements et cuissons}}</label>
                    <div class="col-sm-7"><textarea class="form-control planAttr" rows="10" data-path="assaisonnements"></textarea></div>
                </div>
            </fieldset>
        </form>
    </div>

    <!-- ===== Page équipement ===== -->
    <div class="col-xs-12 eqLogic" style="display: none;">
        <div class="input-group pull-right" style="display:inline-flex;">
            <span class="input-group-btn">
                <a class="btn btn-sm btn-default eqLogicAction roundedLeft" data-action="configure"><i class="fas fa-cogs"></i> {{Configuration avancée}}</a>
                <a class="btn btn-sm btn-success eqLogicAction" data-action="save"><i class="fas fa-check-circle"></i> {{Sauvegarder}}</a>
                <a class="btn btn-sm btn-danger eqLogicAction roundedRight" data-action="remove"><i class="fas fa-minus-circle"></i> {{Supprimer}}</a>
            </span>
        </div>
        <ul class="nav nav-tabs" role="tablist">
            <li role="presentation"><a href="#" class="eqLogicAction" aria-controls="home" role="tab" data-toggle="tab" data-action="returnToThumbnailDisplay"><i class="fas fa-arrow-circle-left"></i></a></li>
            <li role="presentation" class="active"><a href="#eqlogictab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-tachometer-alt"></i> {{Équipement}}</a></li>
            <li role="presentation"><a href="#commandtab" aria-controls="profile" role="tab" data-toggle="tab"><i class="fas fa-list"></i> {{Commandes}}</a></li>
        </ul>
        <div class="tab-content">
            <div role="tabpanel" class="tab-pane active" id="eqlogictab">
                <br/>
                <form class="form-horizontal">
                    <fieldset>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Nom de l'équipement}}</label>
                            <div class="col-sm-3">
                                <input type="text" class="eqLogicAttr form-control" data-l1key="id" style="display:none;"/>
                                <input type="text" class="eqLogicAttr form-control" data-l1key="name" placeholder="{{Nom de l'équipement}}"/>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Objet parent}}</label>
                            <div class="col-sm-3">
                                <select class="eqLogicAttr form-control" data-l1key="object_id">
                                    <option value="">{{Aucun}}</option>
                                    <?php
                                    $options = '';
                                    foreach ((jeeObject::buildTree(null, false)) as $object) {
                                        $options .= '<option value="' . $object->getId() . '">' . str_repeat('&nbsp;&nbsp;', $object->getConfiguration('parentNumber')) . $object->getName() . '</option>';
                                    }
                                    echo $options;
                                    ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label"></label>
                            <div class="col-sm-9">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable" checked/>{{Activer}}</label>
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible" checked/>{{Visible}}</label>
                            </div>
                        </div>
                    </fieldset>
                </form>
            </div>
            <div role="tabpanel" class="tab-pane" id="commandtab">
                <br/>
                <table id="table_cmd" class="table table-bordered table-condensed">
                    <thead>
                        <tr>
                            <th class="hidden-xs" style="min-width:50px;width:70px;">ID</th>
                            <th style="min-width:200px;width:300px;">{{Nom}}</th>
                            <th>{{Type}}</th>
                            <th>{{Options}}</th>
                            <th>{{Valeur}}</th>
                            <th style="min-width:80px;width:200px;">{{Actions}}</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include_file('desktop', 'repas', 'js', 'repas'); ?>
<?php include_file('core', 'plugin.template', 'js'); ?>
