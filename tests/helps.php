<?php
/* Explications des commandes. Inclus par run.php. */
if (PHP_SAPI != 'cli') {
  exit;
}
require_once __DIR__ . '/commands_doc.php';
$all = array_keys(epeugeot::infoDefinitions() + epeugeot::actionDefinitions() + epeugeot::serviceDefinitions() + epeugeot::serviceActions());
check('chaque commande est expliquée', array_diff($all, array_keys(epeugeot::helps())) == array() && array_diff(array_keys(epeugeot::helps()), $all) == array());
check('chaque commande a un thème', array_diff($all, array_merge(...array_values(epeugeot::themes()))) == array());
check('documentation des commandes à jour', file_get_contents(__DIR__ . '/../docs/fr_FR/commandes.md') === epeugeotCommandsDoc());
$wide = eqLogic::byId(epeugeot::addWidget());
$wide->setDisplay('width', '270px');
$wide->setConfiguration('widgetType', 'full');
$wide->preSave();
check('widget complet élargi', $wide->getDisplay('width') == '420px');
$wide->remove();
