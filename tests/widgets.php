<?php
/* Widgets pour les Designs. Inclus par run.php. */
if (PHP_SAPI != 'cli') {
  exit;
}
$count = count(epeugeot::vehicles());
$commands = count(cmd::$all);
$first = epeugeot::vehicles()[0];
$types = array_keys(epeugeot::widgetTypes());
for ($i = 0; $i <= count($types); $i++) {
  epeugeot::addWidget();
}
$widgets = epeugeot::widgets($first->getId());
check('un modèle différent à chaque ajout', array_map(function ($_widget) {
  return $_widget->getConfiguration('widgetType');
}, $widgets) == array_merge($types, array('gauge')));
check('noms tous différents', count(array_unique(array_map(function ($_widget) {
  return $_widget->getName();
}, $widgets))) == count($types) + 1);
check('un widget n\'est pas un véhicule', count(epeugeot::vehicles()) == $count && count(epeugeot::daemonConfig()['vehicles']) == $count);
foreach ($widgets as $widget) {
  $widget->createCommands();
}
check('un widget n\'a pas de commande', count(cmd::$all) == $commands);
$first->storeValues(array('battery_level' => 57, 'latitude' => 48.123456));
$html = $widgets[1]->toHtml('dplan');
$cmd = $first->getCmd('info', 'battery_level');
check('valeurs du véhicule, sans sa position', strpos($html, '"battery_level":{"id":' . $cmd->getId() . ',"value":57}') !== false && strpos($html, '48.123456') === false && strpos($html, '"type":"charge"') !== false);
check('fond transparent, rien à remplacer', strpos($html, 'background: transparent !important') !== false && !preg_match('/#[a-z]+_[a-z]+#|#uid#|#id#|\{\{/', $html));
$preview = epeugeot::previewWidget($widgets[0]->getId(), 'strip', $first->getId(), 'dark');
check('aperçu sans enregistrer', strpos($preview, '"type":"strip"') !== false && strpos($preview, 'epText-dark') !== false && $widgets[0]->getConfiguration('widgetType') == 'gauge');
$picture = function ($_view) use ($widgets, $first) {
  return preg_match('/"picture":"(.*?)"/', epeugeot::previewWidget($widgets[0]->getId(), 'car', $first->getId(), 'light', $_view), $match) ? stripslashes($match[1]) : null;
};
$first->setConfiguration('pictures', array('https://p.test/1.png', 'https://p.test/2.png', 'javascript:x'));
check('photo choisie', $picture('1') == 'https://p.test/2.png' && $picture('') == 'https://p.test/1.png' && $picture('9') == 'https://p.test/1.png' && $picture('drawing') === '');
$seen = function ($_urls) {
  return array_map(function ($_name) {
    return 'https://p.test/' . $_name . '.png';
  }, $_urls);
};
$first->setConfiguration('pictures', $seen(array('a', 'a2', 'b', 'b2')));
$widgets[0]->setConfiguration('widgetVehicle', $first->getId());
$views = array();
foreach (array('0', '1', '2', '3', 'drawing') as $view) {
  $first->setConfiguration('pictures', $seen(array('a', 'a2', 'b', 'b2')));
  $widgets[0]->setConfiguration('widgetView', $view);
  epeugeot::sync(array(array('id' => 'x', 'vin' => $first->getLogicalId(), 'brand' => 'AP', 'label' => '', 'motorization' => 'Electric', 'picture' => 'https://p.test/a.png', 'services' => array(),
    'pictures' => $seen(array('a', 'b')), 'same_pictures' => array('https://p.test/a2.png' => 'https://p.test/a.png', 'https://p.test/b2.png' => 'https://p.test/b.png'))));
  $views[] = $widgets[0]->getConfiguration('widgetView');
}
check('photos en double retirées : chaque widget garde son image', $views === array('0', '0', '1', '1', 'drawing') && count($first->pictures()) == 2);
$widgets[0]->setConfiguration('widgetView', '0');
$first->setConfiguration('pictures', '');
$first->setConfiguration('picture', '');
check('aucune photo : dessin', $picture('0') === '');
$custom = function ($_type, $_hide, $_width, $_height) use ($widgets, $first) {
  return epeugeot::previewWidget($widgets[0]->getId(), $_type, $first->getId(), 'light', '0', $_hide, $_width, $_height);
};
$html = $custom('full', 'b_unlock,mileage,"><script>', '500', '9999');
check('aperçu : n\'est pas pris pour un équipement à sauvegarder', preg_match('/class="[^"]*(?<![\w-])eqLogic(?![\w-])/', $html) === 0 && preg_match('/class="eqLogic /', $widgets[0]->toHtml('dplan')) === 1);
check('taille choisie, bornée', strpos($html, 'width: 500px !important; height: 3000px !important;') !== false && strpos($html, 'epSized epFixed') !== false);
check('taille vide ou incorrecte : automatique', strpos($custom('full', '', '', 'x;}'), 'px !important') === false);
check('élément décoché : bouton absent de la page', strpos($html, '"hidden":["b_unlock","mileage"]') !== false && strpos($html, '"unlock":') === false && strpos($html, '"lock":') !== false);
$template = file_get_contents(__DIR__ . '/../core/template/dashboard/epeugeot_widget.html');
foreach (epeugeot::widgetParts() as $type => $groups) {
  $parts = array_merge(...array_map('array_keys', array_values($groups)));
  check('cases du modèle ' . $type, isset(epeugeot::widgetTypes()[$type]) && count($parts) == count(array_unique($parts)) && array_filter($parts, function ($_part) use ($template) {
    return !isset(epeugeot::PART_ACTIONS[$_part]) && strpos($template, 'data-part="' . $_part . '"') === false && strpos($template, "['" . $_part . "', ") === false && strpos($template, "flag('" . $_part . "', ") === false && strpos($template, "shown('" . $_part . "')") === false;
  }) == array());
}
$html = $custom('report', 'g_energy', '', '');
preg_match('/var data = (.*)\n/', $html, $match);
$report = json_decode($match[1], true);
$months = epeugeotHistory::months($first->getId());
check('widget Bilans : les 12 derniers mois du panneau, sans commande', count($report['months']) == 12 && $report['actions'] == array() && end($report['months'])['month'] == date('Y-m')
  && array_sum(array_column($report['months'], 'distance')) == array_sum(array_column(array_slice($months, -12), 'distance')) && !isset($report['months'][0]['extra']));
check('widget Bilans : ni niveau de batterie ni position', strpos($html, '"battery_level"') === false && strpos($html, '48.123456') === false);
foreach (array('report' => '640px', 'full' => '420px', 'gauge' => '270px') as $type => $width) {
  $widgets[0]->setConfiguration('widgetType', $type);
  $widgets[0]->preSave();
  check('largeur de départ du modèle ' . $type, $widgets[0]->getDisplay('width') == $width);
}
$widgets[0]->setDisplay('width', '333px');
$widgets[0]->preSave();
check('largeur choisie gardée', $widgets[0]->getDisplay('width') == '333px');
$before = $widgets[0]->refreshed;
$first->refreshWidget();
check('le widget suit sa voiture', $widgets[0]->refreshed == $before + 1);
$widgets[0]->setConfiguration('widgetVehicle', 99999);
check('voiture supprimée', strpos($widgets[0]->toHtml(), '"found":false') !== false);
foreach ($widgets as $widget) {
  $widget->remove();
}
check('widgets supprimés, voiture gardée', count(epeugeot::widgets()) == 0 && count(epeugeot::vehicles()) == $count);
