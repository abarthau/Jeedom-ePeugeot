<?php
if (!isConnect()) {
  throw new Exception('{{401 - Accès non autorisé}}');
}
$eqLogics = array_values(array_filter(epeugeot::vehicles(), function ($_eqLogic) {
  return $_eqLogic->hasRight('r');
}));
$isAdmin = isConnect('admin');
$mobile = !empty($epMobile); // inclus par mobile/html/panel.html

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
  #ep_panel .epPeriods { display: flex; flex-wrap: wrap; }
  #ep_panel .epPeriods button { padding: 5px 11px; border: 1px solid var(--ep-line); border-left-width: 0; background: transparent; color: inherit; font-size: 13px; }
  #ep_panel .epPeriods button:first-child { border-left-width: 1px; border-radius: 6px 0 0 6px; }
  #ep_panel .epPeriods button:last-child { border-radius: 0 6px 6px 0; }
  #ep_panel .epPeriods button[aria-pressed=true] { background: #257de0; color: #fff; }
  #ep_panel .epRange { opacity: .75; }
  #ep_panel .epTiles { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 10px; margin-bottom: 8px; }
  #ep_panel .epTiles .epCard > span { font-size: 13px; }
  #ep_panel .epTiles .epCard small { display: block; line-height: 1.45; }
  #ep_panel .epShare { display: flex; gap: 2px; height: 6px; margin: 3px 0 5px; border-radius: 3px; overflow: hidden; }
  #ep_panel .epShare i { min-width: 2px; }
  #ep_panel .epTiles .epKey { margin-left: 0; }
  #ep_panel .epTiles .epPart { opacity: 1; }
  #ep_panel .epNotes { margin: 0 2px 6px; font-size: 13px; }
  #ep_panel .epNotes:empty { display: none; }
  #ep_panel .epTabs { display: flex; gap: 4px; margin: 14px 0; border-bottom: 1px solid var(--ep-line); }
  #ep_panel .epTabs button { padding: 9px 16px; border: 0; border-bottom: 3px solid transparent; background: transparent; color: inherit; font-size: 15px; }
  #ep_panel .epTabs button:hover { background: rgba(128, 128, 128, .12); }
  #ep_panel .epTabs button[aria-selected=true] { border-bottom-color: var(--ep-1); font-weight: bold; }
  #ep_panel .epCount { opacity: .7; font-weight: normal; font-size: 13px; }
  #ep_panel .epHelp { margin: 0 0 10px; opacity: .8; }
  #ep_panel .epWide { overflow-x: auto; }
  #ep_panel .epTodo select { border-color: var(--ep-2); }
  #ep_panel details { margin-top: 14px; }
  #ep_panel summary { display: list-item; padding: 6px 0; cursor: pointer; font-size: 14px; }
  #ep_panel .epCard { border: 1px solid var(--ep-line); border-radius: 8px; padding: 10px 14px; }
  #ep_panel .epCard b { display: block; font-size: 24px; line-height: 1.3; }
  #ep_panel .epCard small { opacity: .75; }
  #ep_panel .epSplit { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 720px); gap: 14px; }
  #ep_panel .epSplit > * { min-width: 0; }
  #ep_map { height: 460px; border-radius: 8px; z-index: 0; background: rgba(128, 128, 128, .15); }
  #ep_panel .epScroll { max-height: 460px; overflow: auto; }
  #ep_panel .epBarTop { display: flex; align-items: center; justify-content: space-between; gap: 8px; min-height: 30px; margin-bottom: 6px; }
  #ep_panel table { width: 100%; margin: 0; }
  #ep_panel th, #ep_panel td { padding: 6px 8px; text-align: left; border-bottom: 1px solid var(--ep-line); white-space: nowrap; }
  #ep_panel td.epNum, #ep_panel th.epNum { text-align: right; font-variant-numeric: tabular-nums; }
  #ep_panel td.epPlace { white-space: normal; min-width: 130px; }
  #ep_trips tr { cursor: pointer; }
  #ep_trips tr.epOn { background: rgba(37, 125, 224, .18); }
  #ep_panel th.epGroup { text-align: center; border-left: 1px solid var(--ep-line); }
  #ep_panel .epCharts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr)); gap: 14px; }
  #ep_panel .epPlot { display: flex; align-items: flex-end; height: 170px; margin-top: 8px; border-bottom: 1px solid var(--ep-line); }
  #ep_panel .epCol { flex: 1; height: 100%; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; gap: 2px; }
  #ep_panel .epCol:hover { background: rgba(128, 128, 128, .12); }
  #ep_panel .epBarV { width: 60%; max-width: 24px; }
  #ep_panel .epBarV.epTop { border-radius: 4px 4px 0 0; }
  #ep_panel .epCol span { font-size: 11px; line-height: 13px; text-align: center; font-variant-numeric: tabular-nums; }
  #ep_panel .epAxis { display: flex; min-height: 16px; font-size: 11px; opacity: .75; }
  #ep_panel .epCharts.epLong { grid-template-columns: 1fr; }
  #ep_panel .epLong .epAxis span { min-width: 0; white-space: nowrap; }
  #ep_panel .epLong .epBarV { width: 76%; }
  #ep_panel .epCharts { margin-bottom: 16px; }
  #ep_panel .epChartNote { min-height: 18px; margin-top: 2px; font-size: 13px; opacity: .85; }
  #ep_panel .epBelow { width: 100%; flex: none; display: flex; flex-direction: column; align-items: center; gap: 2px; border-top: 1px solid var(--ep-line); }
  #ep_panel .epBelow .epBarV { border-radius: 0 0 4px 4px; }
  #ep_soh svg { display: block; width: 100%; height: 170px; margin-top: 8px; overflow: visible; }
  #ep_soh text { fill: currentColor; font-size: 11px; }
  #ep_panel .epTotal td { font-weight: bold; }
  #ep_panel .epAxis span { flex: 1; text-align: center; }
  #ep_panel .epKey { display: inline-block; width: 10px; height: 10px; border-radius: 2px; margin: 0 4px 0 12px; }
  #ep_panel .epKind { opacity: .75; font-size: 11px; }
  #ep_panel .epPlaces { white-space: normal; overflow-wrap: anywhere; }
  #ep_panel .epEmpty { padding: 14px; opacity: .75; white-space: normal; }
  #ep_panel .epFields { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 10px; margin: 10px 0; }
  #ep_panel .epFields label { font-weight: normal; margin: 0; }
  #ep_panel .epMark { font-size: 10px; opacity: .7; margin-left: 4px; }
  #ep_panel td input, #ep_panel td select { height: 26px; padding: 2px 4px; }
  #ep_panel td input { width: 76px; text-align: right; display: inline-block; }
  #ep_panel .epVehicle { display: flex; align-items: center; gap: 24px; margin-bottom: 14px; }
  #ep_panel .epVehicle[hidden], #ep_panel .epVehicle img[hidden] { display: none; }
  #ep_panel .epVehicle img { flex: none; width: 220px; max-height: 130px; object-fit: contain; }
  #ep_panel .epVehicle > div { flex: 1; min-width: 0; }
  #ep_panel .epVehicleTop { display: flex; align-items: baseline; justify-content: space-between; }
  #ep_panel .epVehicleTop b { font-size: 30px; }
  #ep_panel .epVehicleTop span { font-size: 20px; }
  #ep_panel .epGauge { position: relative; height: 12px; margin: 6px 0 8px; overflow: hidden; border-radius: 6px; background: rgba(128, 128, 128, .3); }
  #ep_panel .epGauge div { height: 100%; border-radius: 6px; background: #2f9e58; }
  #ep_panel .epGauge div.epLow { background: #d9822b; }
  #ep_panel .epGauge div.epCritical { background: #c9302c; }
  #ep_panel .epGauge i { position: absolute; top: 0; bottom: 0; width: 2px; background: currentColor; }
  #ep_state.epMoving { display: inline-block; padding: 2px 10px; border-radius: 6px; background: #1f6fd1; color: #fff; font-weight: bold; }
  #ep_panel .epDetails { columns: 3 320px; column-gap: 14px; }
  #ep_panel .epDetails .epCard { break-inside: avoid; margin-bottom: 14px; }
  #ep_panel .epDetails h4 { margin: 0 0 4px; font-size: 15px; font-weight: bold; }
  #ep_panel .epLine { display: flex; align-items: baseline; gap: 8px; padding: 5px 0; border-top: 1px solid var(--ep-line); }
  #ep_panel .epLine i { flex: none; width: 20px; text-align: center; opacity: .7; }
  #ep_panel .epLine span { flex: 1; }
  #ep_panel .epLine strong { max-width: 62%; text-align: right; font-weight: bold; overflow-wrap: anywhere; }
  #ep_panel .epLine.epWarn i, #ep_panel .epLine.epWarn strong { color: #d9534f; opacity: 1; }
  @media (max-width: 1350px) {
    #ep_panel .epSplit { grid-template-columns: 1fr; }
    #ep_map { height: 400px; }
  }
  @media (max-width: 1000px) {
    #ep_panel .epTiles { grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); }
  }
  @media (max-width: 600px) {
    #ep_panel { padding: 8px 4px 30px; }
    #ep_panel .epTabs { gap: 0; }
    #ep_panel .epTabs button { flex: 1; min-width: 0; padding: 7px 2px; font-size: 13px; }
    #ep_panel .epTabs i { display: block; margin-bottom: 3px; font-size: 18px; }
    /* Ces nombres sont déjà dans les tuiles du haut */
    #ep_panel .epTabs .epCount { display: none; }
    #ep_panel .epVehicle { flex-direction: column; align-items: stretch; gap: 8px; }
    #ep_panel .epVehicle img { align-self: center; }
    #ep_map { height: 320px; }
    /* Un trajet ou une recharge par fiche : autant de colonnes ne tiennent pas sur un téléphone */
    #ep_pageTrips thead, #ep_pageCharges thead { display: none; }
    #ep_pageTrips table, #ep_trips, #ep_pageCharges table, #ep_charges { display: block; }
    #ep_trips tr, #ep_charges tr { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 14px; padding: 10px 2px; border-bottom: 1px solid var(--ep-line); }
    #ep_panel #ep_trips td, #ep_panel #ep_charges td { display: block; min-width: 0; padding: 0; border: 0; text-align: left; white-space: normal; }
    #ep_panel #ep_trips td[data-label]::before, #ep_panel #ep_charges td[data-label]::before { content: attr(data-label); display: block; font-size: 11px; opacity: .7; }
    #ep_panel #ep_trips td:empty, #ep_panel #ep_charges td:empty { display: none; }
    #ep_panel #ep_trips td.epEmpty, #ep_panel #ep_trips td:first-child, #ep_panel #ep_charges td.epEmpty, #ep_panel #ep_charges td.epPlace { grid-column: 1 / -1; }
    #ep_panel #ep_charges td select { max-width: 100%; }
  }
  /* Version mobile de Jeedom : sans Bootstrap, les boutons et les champs ont besoin de leur propre apparence */
  #ep_panel.epMobile { font-size: 14px; line-height: 1.4; text-shadow: none; }
  #ep_panel.epMobile button { width: auto; min-width: 0; height: auto; margin: 0; box-shadow: none; text-shadow: none; text-transform: none; font-family: inherit; line-height: 1.4; }
  #ep_panel.epMobile .epPeriods { gap: 6px; }
  #ep_panel.epMobile .epPeriods button { border: 1px solid var(--ep-line); border-radius: 16px; padding: 6px 12px; }
  #ep_panel.epMobile .epCard { background: rgba(128, 128, 128, .08); }
  #ep_panel.epMobile .form-control { box-sizing: border-box; height: 34px; padding: 4px 8px; border: 1px solid var(--ep-line); border-radius: 4px; background: transparent; color: inherit; font: inherit; }
  #ep_panel.epMobile .form-control option { color: #222; background: #fff; }
  #ep_panel.epMobile .epFields .form-control { width: 100%; }
  #ep_panel.epMobile .btn { display: inline-block; padding: 7px 12px; border: 1px solid var(--ep-line); border-radius: 4px; color: inherit; font-weight: normal; text-decoration: none; cursor: pointer; }
  #ep_panel.epMobile .btn-success { background: #3c8a3f; border-color: #3c8a3f; color: #fff; }
  #ep_panel.epMobile a.btn-xs { padding: 4px 10px; }
</style>
<div id="ep_panel" class="<?php echo $mobile ? 'epMobile' : ''; ?>" data-admin="<?php echo $isAdmin ? 1 : 0; ?>">
  <div class="epFilters">
    <?php if ($isAdmin && !$mobile) { ?>
      <a class="btn btn-default btn-sm" href="index.php?v=d&m=epeugeot&p=epeugeot"><i class="fas fa-arrow-left"></i> {{Retour au plugin}}</a>
    <?php } ?>
    <?php if (!$mobile) { ?>
    <a class="btn btn-default btn-sm noOnePageLoad" href="<?php echo htmlspecialchars($homeLink, ENT_QUOTES); ?>"><i class="fas fa-home"></i> {{Accueil}}</a>
    <?php } ?>
  <?php if (count($eqLogics) == 0) { ?>
  </div>
    <div class="epEmpty">{{Aucun véhicule actif.}}</div>
  <?php } else { ?>
      <select data-role="none" class="form-control" id="ep_vehicle" aria-label="{{Véhicule}}" <?php echo count($eqLogics) == 1 ? 'style="display:none;"' : ''; ?>>
        <?php
        foreach ($eqLogics as $eqLogic) {
          $selected = init('eq_id') == $eqLogic->getId() ? ' selected' : '';
          echo '<option value="' . $eqLogic->getId() . '"' . $selected . '>' . htmlspecialchars($eqLogic->getName(), ENT_QUOTES) . '</option>';
        }
        ?>
      </select>
      <div class="epPeriods" id="ep_period" role="group" aria-label="{{Période}}">
        <?php foreach (array('7' => '{{7 jours}}', '30' => '{{30 jours}}', 'month' => '{{Ce mois}}', 'previous' => '{{Mois dernier}}', 'year' => '{{Cette année}}', 'all' => '{{Tout}}', 'custom' => '{{Dates au choix}}') as $period => $text) { ?>
          <button data-role="none" type="button" data-period="<?php echo $period; ?>" aria-pressed="<?php echo $period == '30' ? 'true' : 'false'; ?>"><?php echo $text; ?></button>
        <?php } ?>
      </div>
      <span id="ep_dates" style="display:none;">{{du}} <input data-role="none" type="date" class="form-control" id="ep_from" aria-label="{{Du}}">
        {{au}} <input data-role="none" type="date" class="form-control" id="ep_to" aria-label="{{Au}}" title="{{Vide : jusqu'à aujourd'hui}}"></span>
      <span class="epRange" id="ep_range"></span>
    </div>
    <div class="epTiles" id="ep_tiles"></div>
    <div class="epNotes" id="ep_notes"></div>
    <div class="epTabs" role="tablist">
      <button data-role="none" type="button" role="tab" id="ep_tabMonths" aria-controls="ep_pageMonths" aria-selected="true"><i class="fas fa-chart-bar"></i> {{Bilans}}</button>
      <button data-role="none" type="button" role="tab" id="ep_tabTrips" aria-controls="ep_pageTrips" aria-selected="false"><i class="fas fa-route"></i> {{Trajets}} <span class="epCount"></span></button>
      <button data-role="none" type="button" role="tab" id="ep_tabCharges" aria-controls="ep_pageCharges" aria-selected="false"><i class="fas fa-charging-station"></i> {{Recharges}} <span class="epCount"></span></button>
      <button data-role="none" type="button" role="tab" id="ep_tabVehicle" aria-controls="ep_pageVehicle" aria-selected="false"><i class="fas fa-car-side"></i> {{Véhicule}}</button>
    </div>

    <div role="tabpanel" id="ep_pageMonths" aria-labelledby="ep_tabMonths">
      <p class="epHelp">{{Choisissez ici la durée des graphiques et du tableau. La période en haut de la page ne les change pas.}}</p>
      <div class="epPeriods" id="ep_balance" role="group" aria-label="{{Durée des bilans}}" style="margin-bottom:12px;"></div>
      <div class="epCharts" id="ep_charts">
        <div class="epCard"><span>{{Distance (km)}} <span id="ep_guessKey" style="display:none;"><span class="epKey" style="background:var(--ep-1);"></span>{{Trajets connus}} <span class="epKey" style="background:var(--ep-1);opacity:.45;"></span>{{Estimé}}</span></span>
          <div class="epPlot" id="ep_distance"></div>
          <div class="epAxis"></div>
        </div>
        <div class="epCard"><span>{{Coût des recharges (€)}}</span>
          <span class="epKey" style="background:var(--ep-1);"></span>{{Maison}}<span class="epKey" style="background:var(--ep-2);"></span>{{Services}}
          <div class="epPlot" id="ep_cost"></div>
          <div class="epAxis"></div>
        </div>
        <div class="epCard"><span>{{Consommation (kWh/100 km)}}</span>
          <div class="epChartNote" id="ep_rateNote"></div>
          <div class="epPlot" id="ep_rate"></div>
          <div class="epAxis"></div>
        </div>
        <div class="epCard" id="ep_savingCard"><span>{{Économies par rapport au carburant (€)}}</span>
          <div class="epChartNote" id="ep_savingNote"></div>
          <div class="epPlot" id="ep_saving"></div>
          <div class="epAxis"></div>
        </div>
        <div class="epCard" id="ep_hoursCard"><span>{{Recharges connues à la maison (kWh)}}</span>
          <span class="epKey" style="background:var(--ep-1);"></span>{{Heures creuses}}<span class="epKey" style="background:var(--ep-1);opacity:.45;"></span>{{Heures pleines}}
          <div class="epChartNote" id="ep_hoursNote"></div>
          <div class="epPlot" id="ep_hours"></div>
          <div class="epAxis"></div>
        </div>
        <div class="epCard" id="ep_sohCard"><span>{{Santé de la batterie (%), depuis le premier relevé}}</span>
          <div class="epChartNote" id="ep_sohNote"></div>
          <div id="ep_soh"></div>
        </div>
      </div>
      <p class="epHelp" id="ep_setup" style="display:none;"></p>
      <?php foreach (array('months' => '{{Mois}}', 'years' => '{{Année}}') as $table => $title) { ?>
        <div class="epWide" <?php echo $table == 'years' ? 'hidden' : ''; ?>>
          <table>
            <thead>
              <tr><th rowspan="2"><?php echo $title; ?></th><th class="epNum" rowspan="2">{{Distance}}<br>km</th><th class="epNum" rowspan="2">{{Consommation}}<br>kWh/100 km</th><th class="epGroup" colspan="2">{{Maison}}</th><th class="epGroup" colspan="2">{{Services}}</th><th class="epGroup" colspan="2">{{Coût total}}</th><?php echo ($isAdmin && $table == 'months') ? '<th rowspan="2"></th>' : ''; ?></tr>
              <tr><th class="epNum">kWh</th><th class="epNum">€</th><th class="epNum">kWh</th><th class="epNum">€</th><th class="epNum">€</th><th class="epNum">€/100 km</th></tr>
            </thead>
            <tbody id="ep_<?php echo $table; ?>"></tbody>
          </table>
        </div>
      <?php } ?>
      <details>
        <summary>{{Que veulent dire « ≈ », « * » et le crayon ?}}</summary>
        <div>{{« ≈ » devant une distance : des trajets manquent, leurs kilomètres sont calculés d'après le compteur de la voiture et répartis sur la période. « ≈ » devant une énergie ou un coût : avant l'installation du plugin, les recharges à la maison sont calculées d'après les trajets : énergie consommée, moins recharges des services. « * » : il manque un prix. Crayon à côté d'un nombre : valeur saisie à la main.}}</div>
      </details>
      <?php if ($isAdmin) { ?>
        <details id="ep_entryBox">
          <summary>{{Compléter ou corriger un mois}}</summary>
          <form class="epCard epEntry" id="ep_entry">
            <div>{{Une valeur saisie remplace celle du mois. Une case vide garde la valeur calculée par le plugin, affichée en gris.}}</div>
            <div class="epFields">
              <label>{{Mois}}<select data-role="none" class="form-control" id="ep_entryMonth"></select></label>
              <label>{{Année}}<select data-role="none" class="form-control" id="ep_entryYear"></select></label>
              <?php foreach (array('distance' => '{{Distance (km)}}', 'rate' => 'kWh/100 km', 'home_kwh' => '{{Maison (kWh)}}', 'home' => '{{Maison (€)}}', 'away_kwh' => '{{Services (kWh)}}', 'away' => '{{Services (€)}}') as $key => $label) { ?>
                <label><?php echo $label; ?><input data-role="none" class="form-control" inputmode="decimal" autocomplete="off" data-key="<?php echo $key; ?>"></label>
              <?php } ?>
            </div>
            <button data-role="none" type="submit" class="btn btn-success btn-sm"><i class="fas fa-check"></i> {{Enregistrer ce mois}}</button>
            <a class="btn btn-default btn-sm" id="ep_entryCancel"><i class="fas fa-times"></i> {{Annuler}}</a>
            <a class="btn btn-default btn-sm" id="ep_entryClear"><i class="fas fa-undo"></i> {{Revenir aux valeurs calculées}}</a>
          </form>
        </details>
      <?php } ?>
    </div>

    <div role="tabpanel" id="ep_pageVehicle" aria-labelledby="ep_tabVehicle" hidden>
      <div class="epCard epVehicle">
        <img id="ep_photo" alt="" referrerpolicy="no-referrer">
        <div>
          <div class="epVehicleTop"><b id="ep_level"></b><span id="ep_autonomy"></span></div>
          <div class="epGauge"><div id="ep_fill"></div><i id="ep_mark"></i></div>
          <div id="ep_state"></div>
          <div class="epKind" id="ep_updated"></div>
        </div>
      </div>
      <div class="epDetails" id="ep_details"></div>
    </div>

    <div role="tabpanel" id="ep_pageTrips" aria-labelledby="ep_tabTrips" hidden>
      <div class="epBarTop">
        <span><span class="epKey" style="background:var(--ep-1);margin-left:0;"></span>{{Trajets}} <span class="epKey" style="background:var(--ep-2);"></span>{{Recharges}}</span>
        <a class="btn btn-default btn-sm" id="ep_all" style="display:none;"><i class="fas fa-times"></i> {{Revoir tous les trajets}}</a>
      </div>
      <div class="epSplit">
        <div id="ep_map"></div>
        <div>
          <div class="epScroll">
            <table>
              <thead><tr><th>{{Départ}}</th><th class="epNum">{{Durée}}</th><th class="epNum">{{Distance}}</th><th class="epNum">{{kWh/100 km}}</th><th class="epNum">{{Batterie}}</th><th class="epNum">{{Autonomie}}</th><th class="epNum" title="{{Énergie du trajet, pertes de charge comprises, au prix moyen du kWh rechargé (TTC)}}">{{Prix moyen}}</th></tr></thead>
              <tbody id="ep_trips"></tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <div role="tabpanel" id="ep_pageCharges" aria-labelledby="ep_tabCharges" hidden>
      <div class="epWide">
        <table>
          <thead><tr><th>{{Début}}</th><th class="epNum">{{Durée}}</th><th>{{Où}}</th><th>{{Adresse}}</th><th class="epNum">{{Batterie}}</th><th class="epNum">{{Autonomie}}</th><th class="epNum">{{Énergie}}</th><th class="epNum">{{Coût}}</th><th></th></tr></thead>
          <tbody id="ep_charges"></tbody>
        </table>
      </div>
      <details>
        <summary>{{Que veulent dire « facturé », « mesuré », « estimé » et « ≈ » ?}}</summary>
        <div>{{Facturé : prix donné par le service de recharge. Mesuré : énergie lue sur le compteur de votre prise, multipliée par votre tarif. Estimé : énergie calculée d'après la batterie (signalée par « ≈ ») ou donnée par la borne, multipliée par votre tarif. Saisi : prix corrigé à la main.}}</div>
      </details>
    </div>
    <?php if ($isAdmin && !$mobile) { ?>
      <details id="ep_import" style="margin-top:16px;">
        <summary>{{Importer des trajets ou des recharges (fichier CSV)}}</summary>
        <div style="margin-top:6px;">
          <p class="epHelp">{{Export de l'application Peugeot, d'un service de recharge, ou votre propre tableau. Seul ce qui manque est ajouté, après votre accord.}}</p>
          <input data-role="none" type="file" id="ep_csv" accept=".csv,.txt,text/csv" aria-label="{{Fichier CSV}}">
          <div id="ep_importResult" aria-live="polite" style="margin-top:8px;"></div>
          <a class="btn btn-default btn-sm" id="ep_importRemove" style="display:none;margin-top:8px;"><i class="fas fa-trash"></i> {{Retirer ce qui vient d'un fichier}}</a>
        </div>
      </details>
    <?php } ?>
  <?php } ?>
</div>
<?php
include_file('3rdparty', 'leaflet/leaflet', 'js', 'epeugeot');
include_file('desktop', 'panel', 'js', 'epeugeot');
?>
