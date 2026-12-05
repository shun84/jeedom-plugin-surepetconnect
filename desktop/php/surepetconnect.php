<?php
if (!isConnect('admin')) {
  throw new Exception('{{401 - Accès non autorisé}}');
}
$plugin = plugin::byId('surepetconnect');
sendVarToJS('eqType', $plugin->getId());
$eqLogics = eqLogic::byType($plugin->getId());
$icons = array('hub' => 'fas fa-wifi', 'flap' => 'fas fa-door-closed', 'felaqua' => 'fas fa-tint', 'pet' => 'fas fa-cat');
$groups = array('pet' => '{{Animaux}}', 'flap' => '{{Chatières}}', 'felaqua' => '{{Felaqua}}', 'hub' => '{{Hub}}');
?>

<div class="row row-overflow">
  <div class="col-xs-12 eqLogicThumbnailDisplay">
    <legend><i class="fas fa-cog"></i> {{Gestion}}</legend>
    <div class="eqLogicThumbnailContainer">
      <div class="cursor eqLogicAction logoPrimary" data-action="sync">
        <i class="fas fa-sync"></i>
        <br>
        <span>{{Synchroniser}}</span>
      </div>
      <div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf">
        <i class="fas fa-wrench"></i>
        <br>
        <span>{{Configuration}}</span>
      </div>
    </div>
    <?php
    if (count($eqLogics) == 0) {
      echo '<br><div class="text-center" style="font-size:1.2em;font-weight:bold;">{{Aucun équipement : renseigner le compte dans la configuration, puis cliquer sur « Synchroniser »}}</div>';
    } else {
      echo '<div class="input-group" style="margin:5px;">';
      echo '<input class="form-control roundedLeft" placeholder="{{Rechercher}}" id="in_searchEqlogic">';
      echo '<div class="input-group-btn">';
      echo '<a id="bt_resetSearch" class="btn" style="width:30px"><i class="fas fa-times"></i></a>';
      echo '<a class="btn roundedRight hidden" id="bt_pluginDisplayAsTable" data-coreSupport="1" data-state="0"><i class="fas fa-grip-lines"></i></a>';
      echo '</div>';
      echo '</div>';
      foreach ($groups as $type => $title) {
        $list = array_filter($eqLogics, function ($eqLogic) use ($type) {
          return $eqLogic->getConfiguration('type') == $type;
        });
        if (count($list) == 0) {
          continue;
        }
        echo '<legend><i class="' . $icons[$type] . '"></i> ' . $title . '</legend>';
        echo '<div class="eqLogicThumbnailContainer">';
        foreach ($list as $eqLogic) {
          $opacity = ($eqLogic->getIsEnable()) ? '' : 'disableCard';
          echo '<div class="eqLogicDisplayCard cursor ' . $opacity . '" data-eqLogic_id="' . $eqLogic->getId() . '">';
          $photo = $type == 'pet' ? (string) $eqLogic->getConfiguration('photo', '') : '';
          if ($photo !== '') {
            echo '<img src="' . htmlspecialchars($photo, ENT_QUOTES) . '" style="border-radius:50%;object-fit:cover" onerror="this.src=\'' . $plugin->getPathImgIcon() . '\';this.style.borderRadius=0">';
          } else {
            echo '<img src="' . $plugin->getPathImgIcon() . '">';
          }
          echo '<br>';
          echo '<span class="name">' . $eqLogic->getHumanName(true, true) . '</span>';
          echo '<span class="hiddenAsCard displayTableRight hidden">';
          echo ($eqLogic->getIsVisible() == 1) ? '<i class="fas fa-eye" title="{{Equipement visible}}"></i>' : '<i class="fas fa-eye-slash" title="{{Equipement non visible}}"></i>';
          echo '</span>';
          echo '</div>';
        }
        echo '</div>';
      }
    }
    ?>
  </div>

  <div class="col-xs-12 eqLogic" style="display: none;">
    <div class="input-group pull-right" style="display:inline-flex">
      <span class="input-group-btn">
        <a class="btn btn-default btn-sm eqLogicAction roundedLeft" data-action="configure"><i class="fas fa-cogs"></i> {{Configuration avancée}}</a><a class="btn btn-sm btn-success eqLogicAction" data-action="save"><i class="fas fa-check-circle"></i> {{Sauvegarder}}</a><a class="btn btn-danger btn-sm eqLogicAction roundedRight" data-action="remove"><i class="fas fa-minus-circle"></i> {{Supprimer}}</a>
      </span>
    </div>
    <ul class="nav nav-tabs" role="tablist">
      <li role="presentation"><a href="#" class="eqLogicAction" aria-controls="home" role="tab" data-toggle="tab" data-action="returnToThumbnailDisplay"><i class="fas fa-arrow-circle-left"></i></a></li>
      <li role="presentation" class="active"><a href="#eqlogictab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-tachometer-alt"></i> {{Equipement}}</a></li>
      <li role="presentation"><a href="#commandtab" aria-controls="profile" role="tab" data-toggle="tab"><i class="fas fa-list-alt"></i> {{Commandes}}</a></li>
    </ul>
    <div class="tab-content">
      <div role="tabpanel" class="tab-pane active" id="eqlogictab">
        <form class="form-horizontal">
          <fieldset>
            <div class="col-lg-7">
              <legend><i class="fas fa-wrench"></i> {{Général}}</legend>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Nom de l'équipement}}</label>
                <div class="col-sm-6">
                  <input type="text" class="eqLogicAttr form-control" data-l1key="id" style="display:none;"/>
                  <input type="text" class="eqLogicAttr form-control" data-l1key="name" placeholder="{{Nom de l'équipement}}"/>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Objet parent}}</label>
                <div class="col-sm-6">
                  <select id="sel_object" class="eqLogicAttr form-control" data-l1key="object_id">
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
                <label class="col-sm-4 control-label">{{Catégorie}}</label>
                <div class="col-sm-8">
                  <?php
                  foreach (jeedom::getConfiguration('eqLogic:category') as $key => $value) {
                    echo '<label class="checkbox-inline">';
                    echo '<input type="checkbox" class="eqLogicAttr" data-l1key="category" data-l2key="' . $key . '">' . $value['name'];
                    echo '</label>';
                  }
                  ?>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label"></label>
                <div class="col-sm-8">
                  <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable" checked/>{{Activer}}</label>
                  <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible" checked/>{{Visible}}</label>
                </div>
              </div>
            </div>
            <div class="col-lg-5">
              <legend><i class="fas fa-info"></i> {{Informations Sure Petcare}}</legend>
              <div class="form-group">
                <label class="col-sm-5 control-label">{{Type}}</label>
                <div class="col-sm-7">
                  <span class="eqLogicAttr" data-l1key="configuration" data-l2key="productName"></span>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-5 control-label">{{Identifiant Sure Petcare}}</label>
                <div class="col-sm-7"><span class="eqLogicAttr" data-l1key="configuration" data-l2key="sureId"></span></div>
              </div>
              <div class="form-group">
                <label class="col-sm-5 control-label">{{Numéro de série}}</label>
                <div class="col-sm-7"><span class="eqLogicAttr" data-l1key="configuration" data-l2key="serial"></span></div>
              </div>
              <div class="form-group">
                <div class="col-sm-12">
                  <span class="help-block">{{Créé par « Synchroniser ». Le nom peut être changé ici ; il n'est plus repris de l'application.}}</span>
                </div>
              </div>
            </div>
          </fieldset>
        </form>
      </div>
      <div role="tabpanel" class="tab-pane" id="commandtab">
        <div class="table-responsive">
          <table id="table_cmd" class="table table-bordered table-condensed">
            <thead>
              <tr>
                <th class="hidden-xs" style="min-width:50px;width:70px;">ID</th>
                <th style="min-width:200px;width:350px;">{{Nom}}</th>
                <th>{{Type}}</th>
                <th style="min-width:260px;">{{Options}}</th>
                <th>{{Etat}}</th>
                <th style="min-width:80px;width:200px;">{{Actions}}</th>
              </tr>
            </thead>
            <tbody>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<?php include_file('desktop', 'surepetconnect', 'js', 'surepetconnect'); ?>
<?php include_file('core', 'plugin.template', 'js'); ?>
