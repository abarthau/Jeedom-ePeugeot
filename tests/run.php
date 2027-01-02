<?php
/* Tests de la partie PHP, sans Jeedom : php tests/run.php */
require_once __DIR__ . '/bootstrap.php';

$failures = 0;
function check($_label, $_condition) {
  global $failures;
  echo ($_condition ? 'ok      ' : 'ECHEC   ') . $_label . "\n";
  $failures += $_condition ? 0 : 1;
}

$vehicle = array('id' => 'api1', 'vin' => 'VINTEST0000001234', 'brand' => 'AP', 'label' => 'e-Rifter',
  'motorization' => 'Electric', 'picture' => 'https://example.test/car.png?a=1&b=2', 'services' => array('E-Remote'));
check('création', epeugeot::sync(array($vehicle)) == array('created' => 1, 'updated' => 0));
check('mise à jour sans doublon', epeugeot::sync(array($vehicle)) == array('created' => 0, 'updated' => 1) && count(eqLogic::$all) == 1);
$car = eqLogic::byLogicalId('VINTEST0000001234', 'epeugeot');
check('nom', $car->getName() == 'e-Rifter 1234');
check('image échappée', $car->getImage() == 'https://example.test/car.png?a=1&amp;b=2');
check('toutes les actions', count($car->getCmd()) == count(epeugeot::actionDefinitions()) + 1);
check('confirmation avant déverrouillage', $car->getCmd('action', 'unlock')->getConfiguration('actionConfirm') == 1);
check('curseur lié à la limite', $car->getCmd('action', 'charge_limit_set')->getValue() == $car->getCmd('info', 'charge_limit')->getId());

// Informations créées à la première valeur reçue
check('pas d\'info sans donnée', !is_object($car->getCmd('info', 'battery_level')));
epeugeot::handleMessage(array('type' => 'update', 'vin' => 'VINTEST0000001234', 'values' => array('battery_level' => 63, 'inconnue' => 1)));
check('info créée', $car->getCmd('info', 'battery_level')->execCmd() == 63 && $car->getCmd('info', 'battery_level')->getIsHistorized() == 1);
check('info inconnue ignorée', !is_object($car->getCmd('info', 'inconnue')));
$all = array_map(function ($_definition) {
  return $_definition[1] == 'string' ? '</script>"\'' : 1;
}, epeugeot::infoDefinitions());
$car->updateValues($all);
check('toutes les infos, sans nom en double', count($car->getCmd()) == count(epeugeot::actionDefinitions()) + count(epeugeot::infoDefinitions()));

// Le démon et Jeedom doivent connaître les mêmes informations
$mapper = file_get_contents(__DIR__ . '/../resources/epeugeotd/mapper.py');
$daemon = file_get_contents(__DIR__ . '/../resources/epeugeotd/epeugeotd.py');
preg_match_all("/(?:put\(|values\[)'(\w+)'/", $mapper, $found);
preg_match_all("/'((?:door|belt|maintenance|alerts|trip)_?\w*)'/", $mapper, $more);
$names = array_diff(array_unique(array_merge($found[1], $more[1])), array('belt', 'beltStatus', 'doorsState', 'doors', 'doors_state', 'doors_locking_state', 'doors_opening_state'));
check('infos du démon connues de Jeedom : ' . implode(' ', array_diff($names, array_keys(epeugeot::infoDefinitions()))),
  count($names) > 40 && count(array_diff($names, array_keys(epeugeot::infoDefinitions()))) == 0);
$missing = array_filter(array_keys(epeugeot::actionDefinitions()), function ($_name) use ($daemon) {
  return !in_array($_name, array('charge_limit_set', 'offpeak_stop_on', 'offpeak_stop_off')) && strpos($daemon, "'" . $_name . "'") === false;
});
check('actions connues du démon ' . implode(' ', $missing), count($missing) == 0);

// Limite de charge
$limit = $car->getCmd('action', 'charge_limit_set');
$limit->execute(array('slider' => 80));
check('limite enregistrée', $car->getCmd('info', 'charge_limit')->execCmd() == 80);
$config = epeugeot::daemonConfig();
check('limite transmise au démon', $config['vehicles'] == array(array('vin' => 'VINTEST0000001234', 'id' => 'api1', 'charge_limit' => 80, 'stop_at' => 0, 'trips_since' => null)));
check('session absente', $config['session'] === null);
epeugeot::handleMessage(array('type' => 'session', 'session' => array('access_token' => 'é')));
$config = epeugeot::daemonConfig();
check('session conservée', $config['session'] == array('access_token' => 'é'));
check('session chiffrée par Jeedom', in_array('session', epeugeot::$_encryptConfigKey));

// Alertes de connexion
epeugeot::handleMessage(array('type' => 'auth', 'scope' => 'remote', 'ok' => false, 'expired' => true));
epeugeot::handleMessage(array('type' => 'auth', 'scope' => 'remote', 'ok' => false, 'expired' => true));
check('un seul message', count(message::$all) == 1 && $car->getCmd('info', 'remote_state')->execCmd() == 0);
epeugeot::handleMessage(array('type' => 'auth', 'scope' => 'remote', 'ok' => true, 'expired' => false));
check('message retiré', count(message::$all) == 0);
check('aucun jeton dans les logs', strpos(implode("\n", log::$lines), 'é"') === false);

// Commandes regroupées par thème
$themed = array_merge(...array_values(epeugeot::themes()));
$known = array_unique(array_merge(array_keys(epeugeot::infoDefinitions()), array_keys(epeugeot::actionDefinitions()), array_keys(epeugeot::serviceDefinitions()), array_keys(epeugeot::serviceActions())));
check('chaque commande a un seul thème', count($themed) == count($known) && array_diff($known, $themed) == array());
epeugeot::sync(array(array('id' => 'z', 'vin' => 'VINTHEMES00000001', 'brand' => 'AP', 'label' => 'Ordre', 'motorization' => 'Electric', 'picture' => '', 'services' => array())));
$sorted = eqLogic::byLogicalId('VINTHEMES00000001', 'epeugeot');
$order = function () use ($sorted) {
  return array_map(function ($_cmd) {
    return $_cmd->getLogicalId();
  }, $sorted->getCmd());
};
$sorted->storeValues(array('outside_temp' => 5, 'mileage' => 10, 'precond' => 0, 'battery_level' => 50));
check('climatisation regroupée', array_slice($order(), array_search('precond', $order()), 4) == array('precond', 'precond_start', 'precond_stop', 'outside_temp'));
check('ordre complet', $order() == array_values(array_intersect($themed, $order())));
$sorted->getCmd('action', 'horn')->setOrder(-1);
$sorted->storeValues(array('precond_status' => 'Arrêt'));
check('ordre choisi conservé', $order()[0] == 'horn' && $order()[array_search('precond_stop', $order()) + 1] == 'precond_status');
$sorted->arrange();
check('rangement complet', $order() == array_values(array_intersect($themed, $order())));

require __DIR__ . '/history.php';

// Équipement du compte de recharge
$vehicles = count(epeugeot::vehicles());
$service = function () {
  return eqLogic::byLogicalId(epeugeot::SERVICE, 'epeugeot');
};
config::$data['evcUrl'] = 'https://electro-mob.evc-net.com';
epeugeot::handleMessage(array('type' => 'auth', 'scope' => 'evcnet', 'ok' => false, 'expired' => false));
check('aucun équipement avant le premier relevé', $service() === false);
$values = array_fill_keys(array_diff(array_keys(epeugeot::serviceDefinitions()), array('service_connected', 'service_synced')), 1);
epeugeot::handleMessage(array('type' => 'service', 'values' => $values));
check('équipement créé', $service()->getName() == 'Electro-Mob' && $service()->getCmd('info', 'this_month_cost')->execCmd() == 1 && $service()->getCmd('info', 'service_connected')->execCmd() == 1);
check('toutes ses infos existent', count($service()->getCmd()) == count(epeugeot::serviceDefinitions()) + 1);
check('sans commande de véhicule', !is_object($service()->getCmd('action', 'unlock')) && !is_object($service()->getCmd('info', 'charge_limit')));
check('il n\'est pas un véhicule', count(epeugeot::vehicles()) == $vehicles && epeugeot::chargedVehicle()->getLogicalId() != epeugeot::SERVICE
  && !in_array(epeugeot::SERVICE, array_column(epeugeot::daemonConfig()['vehicles'], 'vin')));
check('tuile standard', $service()->toHtml() == 'tuile standard');
epeugeot::handleMessage(array('type' => 'auth', 'scope' => 'evcnet', 'ok' => false, 'expired' => true));
check('compte déconnecté signalé', $service()->getCmd('info', 'service_connected')->execCmd() == 0);
epeugeot::handleMessage(array('type' => 'service', 'values' => $values));
check('un seul équipement', count(eqLogic::byType('epeugeot')) == count(array_unique(array_map(function ($_eqLogic) {
  return $_eqLogic->getLogicalId();
}, eqLogic::byType('epeugeot')))));
$service()->remove();
epeugeot::handleMessage(array('type' => 'service', 'values' => $values));
check('supprimé, il ne revient pas seul', $service() === false);

// Tuile
$html = $car->toHtml();
check('tuile : textes sans accolades', strpos($html, '{{') === false && strpos($html, 'Données du') !== false);
check('tuile : bandeau de conduite avec la vitesse', strpos($html, 'class="epDrive"') !== false && in_array('speed', epeugeot::TILE_INFOS));
check('tuile : photo et panneau', strpos($html, 'example.test') !== false && strpos($html, 'p=panel&eq_id=' . $car->getId()) !== false);
$details = json_decode(json_encode($car->details()), true);
check('onglet Véhicule : valeurs du widget complet', isset($details['infos']['battery_level'], $details['infos']['updated_at']) && !isset($details['infos']['latitude']) && array_keys($details) == array('infos', 'picture'));
$panelJs = file_get_contents(__DIR__ . '/../desktop/js/panel.js');
check('onglet Véhicule : aucune information oubliée', array_values(array_filter(array_merge(epeugeot::WIDGET_INFOS, epeugeot::FULL_INFOS), function ($_name) use ($panelJs) {
  return strpos($panelJs, "'" . $_name . "'") === false;
})) == array());
$phone = $car->toHtml('mobile');
check('tuile mobile : ouvre le panneau mobile', strpos($phone, 'data-page="panel" data-plugin="epeugeot" data-option="' . $car->getId() . '"') !== false && strpos($phone, 'v=d&m=epeugeot&p=panel') === false);
$info = json_decode(file_get_contents(__DIR__ . '/../plugin_info/info.json'), true);
check('panneau mobile déclaré', file_exists(__DIR__ . '/../mobile/html/' . $info['mobile'] . '.html'));
check('tuile : texte hostile neutralisé', substr_count($html, '</script>') == 1);
check('tuile : aucun repère oublié', !preg_match('/#(ep_data|uid|id|width|refresh_id)#/', $html));
$car->setConfiguration('widgetStandard', 1);
check('tuile standard', $car->toHtml() == 'tuile standard');

try {
  $car->getCmd('action', 'lock')->execute();
  check('démon arrêté signalé', false);
} catch (Exception $e) {
  check('démon arrêté signalé', strpos($e->getMessage(), 'démon') !== false);
}
require __DIR__ . '/offpeak.php';
require __DIR__ . '/widgets.php';
require __DIR__ . '/security.php';
require __DIR__ . '/helps.php';
require __DIR__ . '/notify.php';
require __DIR__ . '/meter.php';
require __DIR__ . '/import.php';
require __DIR__ . '/tariffs.php';
require __DIR__ . '/inspection.php';
require __DIR__ . '/attribution.php';
require __DIR__ . '/months.php';
require __DIR__ . '/extras.php';
require __DIR__ . '/ajax.php';

echo $failures == 0 ? "\nTous les tests passent\n" : "\n$failures échec(s)\n";
exit($failures == 0 ? 0 : 1);
