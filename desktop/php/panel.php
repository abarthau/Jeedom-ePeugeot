<?php
if (!isConnect()) {
  throw new Exception('{{401 - Accès non autorisé}}');
}
$eqLogics = array_values(array_filter(epeugeot::vehicles(), function ($_eqLogic) {
  return $_eqLogic->hasRight('r');
}));
$isAdmin = isConnect('admin');

// Page d'accueil choisie dans le profil, comme le logo de Jeedom. Ce panneau peut lui-même être cette page
$home = explode('::', $_SESSION['user']->getOptions('homePage', 'core::dashboard'));
if (count($home) != 2 || $home[0] == 'epeugeot') {
  $home = array('core', 'dashboard');
}
$homeLink = 'index.php?v=d' . ($home[0] == 'core' ? '' : '&m=' . urlencode($home[0])) . '&p=' . urlencode($home[1]);
if ($home == array('core', 'dashboard')) {
  // Le Dashboard s'ouvre sur la pièce du véhicule, là où se trouve sa tuile
  foreach ($eqLogics as $eqLogic) {
    if ($eqLogic->getObject_id() != '') {
      $homeLink .= '&object_id=' . intval($eqLogic->getObject_id());
      break;
    }
  }
}
include_file('3rdparty', 'leaflet/leaflet', 'css', 'epeugeot');
?>
<style>
  #ep_panel { --ep-1: #257de0; --ep-2: #f47230; --ep-line: rgba(128, 128, 128, .3); padding: 10px 15px 30px; }
  body[data-theme*="Dark"] #ep_panel { --ep-1: #338ced; --ep-2: #e76624; }
  #ep_panel .epFilters { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 12px; }
  #ep_panel .epFilters select, #ep_panel .epFilters input { width: auto; display: inline-block; }
  #ep_panel .epTiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-bottom: 14px; }
  #ep_panel .epCard { border: 1px solid var(--ep-line); border-radius: 8px; padding: 10px 14px; }
  #ep_panel .epCard b { display: block; font-size: 24px; line-height: 1.3; }
  #ep_panel .epCard small { opacity: .75; }
  #ep_panel .epSplit { display: grid; grid-template-columns: 3fr 2fr; gap: 14px; }
  #ep_panel .epSplit > * { min-width: 0; }
  #ep_map { height: 460px; border-radius: 8px; z-index: 0; background: rgba(128, 128, 128, .15); }
  #ep_panel .epScroll { max-height: 460px; overflow: auto; }
  #ep_panel table { width: 100%; margin: 0; }
  #ep_panel th, #ep_panel td { padding: 6px 8px; text-align: left; border-bottom: 1px solid var(--ep-line); white-space: nowrap; }
  #ep_panel td.epNum, #ep_panel th.epNum { text-align: right; font-variant-numeric: tabular-nums; }
  #ep_panel td.epPlace { white-space: normal; min-width: 130px; }
  #ep_trips tr { cursor: pointer; }
  #ep_trips tr.epOn { background: rgba(37, 125, 224, .18); }
  #ep_panel h4 { margin: 22px 0 8px; }
  #ep_panel .epCharts { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 14px; }
  #ep_panel .epPlot { display: flex; align-items: flex-end; height: 170px; margin-top: 8px; border-bottom: 1px solid var(--ep-line); }
  #ep_panel .epCol { flex: 1; height: 100%; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; gap: 2px; }
  #ep_panel .epCol:hover { background: rgba(128, 128, 128, .12); }
  #ep_panel .epBarV { width: 60%; max-width: 24px; }
  #ep_panel .epBarV.epTop { border-radius: 4px 4px 0 0; }
  #ep_panel .epCol span { font-size: 11px; line-height: 13px; text-align: center; font-variant-numeric: tabular-nums; }
  #ep_panel .epAxis { display: flex; font-size: 11px; opacity: .75; }
  #ep_panel .epAxis span { flex: 1; text-align: center; }
  #ep_panel .epKey { display: inline-block; width: 10px; height: 10px; border-radius: 2px; margin: 0 4px 0 12px; }
  #ep_panel .epKind { opacity: .75; font-size: 11px; }
  #ep_panel .epEmpty { padding: 14px; opacity: .75; white-space: normal; }
  #ep_panel .epEntry { margin-top: 12px; }
  #ep_panel .epEntry b { font-size: 15px; }
  #ep_panel .epFields { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 10px; margin: 10px 0; }
  #ep_panel .epFields label { font-weight: normal; margin: 0; }
  #ep_panel .epMark { font-size: 10px; opacity: .7; margin-left: 4px; }
  #ep_panel td input, #ep_panel td select { height: 26px; padding: 2px 4px; }
  #ep_panel td input { width: 76px; text-align: right; display: inline-block; }
  @media (max-width: 1000px) { #ep_panel .epSplit { grid-template-columns: 1fr; } }
</style>
<div id="ep_panel" data-admin="<?php echo $isAdmin ? 1 : 0; ?>">
  <div class="epFilters">
    <?php if ($isAdmin) { ?>
      <a class="btn btn-default btn-sm" href="index.php?v=d&m=epeugeot&p=epeugeot"><i class="fas fa-arrow-left"></i> {{Retour au plugin}}</a>
    <?php } ?>
    <a class="btn btn-default btn-sm noOnePageLoad" href="<?php echo htmlspecialchars($homeLink, ENT_QUOTES); ?>"><i class="fas fa-home"></i> {{Accueil}}</a>
  <?php if (count($eqLogics) == 0) { ?>
  </div>
    <div class="epEmpty">{{Aucun véhicule actif.}}</div>
  <?php } else { ?>
      <select class="form-control" id="ep_vehicle" aria-label="{{Véhicule}}" <?php echo count($eqLogics) == 1 ? 'style="display:none;"' : ''; ?>>
        <?php
        foreach ($eqLogics as $eqLogic) {
          $selected = init('eq_id') == $eqLogic->getId() ? ' selected' : '';
          echo '<option value="' . $eqLogic->getId() . '"' . $selected . '>' . htmlspecialchars($eqLogic->getName(), ENT_QUOTES) . '</option>';
        }
        ?>
      </select>
      <select class="form-control" id="ep_period" aria-label="{{Période}}">
        <option value="7">{{7 derniers jours}}</option>
        <option value="30" selected>{{30 derniers jours}}</option>
        <option value="month">{{Ce mois}}</option>
        <option value="previous">{{Mois dernier}}</option>
        <option value="year">{{Cette année}}</option>
        <option value="custom">{{Dates au choix}}</option>
      </select>
      <input type="date" class="form-control" id="ep_from" aria-label="{{Du}}">
      <input type="date" class="form-control" id="ep_to" aria-label="{{Au}}">
    </div>
    <div class="epTiles" id="ep_tiles"></div>
    <div class="epSplit">
      <div id="ep_map"></div>
      <div class="epScroll">
        <table>
          <thead><tr><th>{{Trajet}}</th><th class="epNum">{{Durée}}</th><th class="epNum">km</th><th class="epNum">kWh/100</th></tr></thead>
          <tbody id="ep_trips"></tbody>
        </table>
      </div>
    </div>
    <h4><i class="fas fa-charging-station"></i> {{Recharges}}</h4>
    <div style="overflow-x:auto;">
      <table>
        <thead><tr><th>{{Début}}</th><th class="epNum">{{Durée}}</th><th>{{Service}}</th><th>{{Lieu}}</th><th class="epNum">{{Batterie}}</th><th class="epNum">kWh</th><th class="epNum">{{Coût}}</th><th></th></tr></thead>
        <tbody id="ep_charges"></tbody>
      </table>
    </div>
    <?php if ($isAdmin) { ?>
      <div class="epFilters" style="margin-top:10px;">
        <span>{{Ajouter les recharges d'un fichier CSV :}}</span>
        <select class="form-control" id="ep_csvService" aria-label="{{Service}}"></select>
        <input type="file" id="ep_csv" accept=".csv,text/csv" aria-label="{{Fichier CSV}}">
      </div>
    <?php } ?>
    <h4><i class="fas fa-chart-bar"></i> {{Douze derniers mois}}</h4>
    <div class="epCharts">
      <div class="epCard"><span>{{Distance (km)}}</span>
        <div class="epPlot" id="ep_distance"></div>
        <div class="epAxis"></div>
      </div>
      <div class="epCard"><span>{{Coût des recharges (€)}}</span>
        <span class="epKey" style="background:var(--ep-1);"></span>{{Domicile}}<span class="epKey" style="background:var(--ep-2);"></span>{{Extérieur}}
        <div class="epPlot" id="ep_cost"></div>
        <div class="epAxis"></div>
      </div>
    </div>
    <?php
    $heads = '<th class="epNum">km</th><th class="epNum">kWh/100</th><th class="epNum">{{Maison kWh}}</th><th class="epNum">{{Maison €}}</th><th class="epNum">{{Services kWh}}</th><th class="epNum">{{Services €}}</th><th class="epNum">{{Total €}}</th><th class="epNum">€/100 km</th>';
    foreach (array('years' => array('{{Par année}}', '{{Année}}'), 'months' => array('{{Par mois}}', '{{Mois}}')) as $table => $texts) { ?>
      <h4><i class="fas fa-calendar-alt"></i> <?php echo $texts[0]; ?></h4>
      <div style="overflow-x:auto;">
        <table>
          <thead><tr><th><?php echo $texts[1]; ?></th><?php echo $heads . (($isAdmin && $table == 'months') ? '<th></th>' : ''); ?></tr></thead>
          <tbody id="ep_<?php echo $table; ?>"></tbody>
        </table>
      </div>
    <?php }
    if ($isAdmin) { ?>
      <form class="epCard epEntry" id="ep_entry">
        <b>{{Compléter un mois}}</b>
        <div>{{Une valeur saisie remplace celle du mois. Une case vide garde la valeur calculée par le plugin, affichée en gris.}}</div>
        <div class="epFields">
          <label>{{Mois}}<select class="form-control" id="ep_entryMonth"></select></label>
          <label>{{Année}}<select class="form-control" id="ep_entryYear"></select></label>
          <?php foreach (array('distance' => '{{Distance (km)}}', 'rate' => 'kWh/100 km', 'home_kwh' => '{{Maison (kWh)}}', 'home' => '{{Maison (€)}}', 'away_kwh' => '{{Services (kWh)}}', 'away' => '{{Services (€)}}') as $key => $label) { ?>
            <label><?php echo $label; ?><input class="form-control" inputmode="decimal" autocomplete="off" data-key="<?php echo $key; ?>"></label>
          <?php } ?>
        </div>
        <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-check"></i> {{Enregistrer ce mois}}</button>
        <a class="btn btn-default btn-sm" id="ep_entryClear"><i class="fas fa-undo"></i> {{Revenir aux valeurs calculées}}</a>
      </form>
    <?php } ?>
    <p class="epEmpty">{{Crayon : valeur saisie à la main.}} {{« ≈ » : avant l'installation du plugin, les recharges à la maison sont calculées d'après les trajets : énergie consommée, moins recharges des services. « * » : il manque un prix.}}</p>
  <?php } ?>
</div>
<?php
include_file('3rdparty', 'leaflet/leaflet', 'js', 'epeugeot');
include_file('desktop', 'panel', 'js', 'epeugeot');
?>
