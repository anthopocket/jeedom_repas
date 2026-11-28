<?php
if (!isConnect()) {
    throw new Exception('{{401 - Accès non autorisé}}');
}
?>
<div id="rp-root">
    <div class="rp-loading"><i class="fas fa-spinner fa-spin"></i> {{Chargement des repas…}}</div>
</div>
<?php
include_file('desktop', 'panel', 'css', 'repas');
include_file('desktop', 'panel', 'js', 'repas');
?>
