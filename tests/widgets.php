<?php
/* Widgets pour les Designs. Inclus par run.php. */
if (PHP_SAPI != 'cli') {
  exit;
}
$count = count(epeugeot::vehicles());
$commands = count(cmd::$all);
$first = epeugeot::vehicles()[0];
$types = array_keys(epeugeot::widgetTypes());
for ($i = 0; $i < 7; $i++) {
  epeugeot::addWidget();
}
$widgets = epeugeot::widgets($first->getId());
check('un modèle différent à chaque ajout', array_map(function ($_widget) {
  return $_widget->getConfiguration('widgetType');
}, $widgets) == array_merge($types, array('gauge')));
check('noms tous différents', count(array_unique(array_map(function ($_widget) {
  return $_widget->getName();
}, $widgets))) == 7);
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
$first->setConfiguration('pictures', '');
$first->setConfiguration('picture', '');
check('aucune photo : dessin', $picture('0') === '');
$before = $widgets[0]->refreshed;
$first->refreshWidget();
check('le widget suit sa voiture', $widgets[0]->refreshed == $before + 1);
$widgets[0]->setConfiguration('widgetVehicle', 99999);
check('voiture supprimée', strpos($widgets[0]->toHtml(), '"found":false') !== false);
foreach ($widgets as $widget) {
  $widget->remove();
}
check('widgets supprimés, voiture gardée', count(epeugeot::widgets()) == 0 && count(epeugeot::vehicles()) == $count);
