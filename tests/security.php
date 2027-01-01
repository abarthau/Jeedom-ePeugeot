<?php
/* Accès du démon et données envoyées aux pages. Inclus par run.php. */
if (PHP_SAPI != 'cli') {
  exit;
}
$allowed = function ($_server, $_key = 'KEY') {
  return epeugeot::daemonAllowed(is_array($_server) ? $_server : array('REMOTE_ADDR' => $_server), $_key);
};
check('démon local accepté', $allowed('127.0.0.1') && $allowed('::1') && $allowed('::ffff:127.0.0.1'));
check('proxy local devant Jeedom', $allowed(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '127.0.0.1, ::1')));
check('clé d\'un utilisateur refusée', !$allowed('127.0.0.1', 'USERKEY'));
check('clé fausse ou absente refusée', !$allowed('127.0.0.1', 'BAD') && !$allowed('127.0.0.1', ''));
check('autre machine refusée, même avec la clé', !$allowed('192.168.1.20') && !$allowed('::ffff:192.168.1.20') && !$allowed(array()) && !$allowed('127.0.0.1.evil'));
check('accès de l\'extérieur par un proxy refusé', !$allowed(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '127.0.0.1, 203.0.113.5'))
  && !$allowed(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_REAL_IP' => '203.0.113.5')) && !$allowed(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_FORWARDED' => 'for=203.0.113.5')));
jeedom::$hardware = 'docker';
check('Docker : réseau privé accepté avec la clé du plugin seulement', $allowed('172.17.0.1') && $allowed('192.168.1.20') && $allowed('127.0.0.1')
  && !$allowed('172.17.0.1', 'USERKEY') && !$allowed('203.0.113.5') && !$allowed(array('REMOTE_ADDR' => '172.17.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.5')));
jeedom::$hardware = 'diy';

$owner = epeugeot::vehicles()[0];
$owner->storeValues(array('latitude' => 48.123456, 'longitude' => 2.654321, 'position' => '48.123456,2.654321', 'month_cost' => 12));
$card = eqLogic::byId(epeugeot::addWidget());
foreach (array('tuile' => $owner, 'widget' => $card) as $label => $tile) {
  $html = $tile->toHtml('dashboard');
  check($label . ' : aucune position dans la page', strpos($html, '48.123456') === false && strpos($html, '2.654321') === false);
}
check('widget : pas de déverrouillage', strpos($card->toHtml(), '"unlock"') === false && strpos($card->toHtml(), '"charge_stop"') !== false);
$card->setConfiguration('widgetType', 'full');
$html = $card->toHtml();
check('widget complet : toutes les commandes, aucune position', strpos($html, '"unlock"') !== false && strpos($html, '"mileage"') !== false && strpos($html, '48.123456') === false);
$card->remove();
foreach (array('epeugeot' => epeugeot::TILE_INFOS, 'epeugeot_widget' => array_merge(epeugeot::WIDGET_INFOS, epeugeot::FULL_INFOS)) as $name => $sent) {
  preg_match_all("/\b(?:has\(|value\(|on\(|measure\(|flag\('\w+', )'(\w+)'/", file_get_contents(__DIR__ . '/../core/template/dashboard/' . $name . '.html'), $used);
  check($name . ' : reçoit tout ce qu\'il affiche, rien de plus', array_diff($used[1], $sent) == array() && array_diff($sent, $used[1], array('command_status')) == array());
}
