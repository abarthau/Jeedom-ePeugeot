<?php
/* Page de documentation des commandes, tirée du plugin : php tests/commands_doc.php > docs/fr_FR/commandes.md */
if (PHP_SAPI != 'cli') {
  exit;
}
require_once __DIR__ . '/bootstrap.php';
function epeugeotCommandsDoc() {
  $tables = array('Le véhicule' => array(epeugeot::infoDefinitions(), epeugeot::actionDefinitions()), 'Le compte de recharge' => array(epeugeot::serviceDefinitions(), epeugeot::serviceActions()));
  $helps = epeugeot::helps();
  $text = "# À quoi sert chaque commande\n\n[Retour à la documentation](index.md)\n\nUne **info** donne une valeur, une **action** envoie un ordre. Pour les infos oui/non, 1 veut dire oui et 0 veut dire non.\n\n"
    . "Ces explications sont aussi dans le plugin : ouvrez votre véhicule, puis l'onglet **Commandes**.\n";
  foreach ($tables as $title => $definitions) {
    $text .= "\n## " . $title . "\n";
    foreach (epeugeot::themes() as $theme => $names) {
      $rows = '';
      foreach ($names as $name) {
        foreach ($definitions as $index => $list) {
          if (isset($list[$name])) {
            $unit = isset($list[$name][2]['unite']) ? ' (' . $list[$name][2]['unite'] . ')' : '';
            $help = ($name == 'refresh' && $title == 'Le compte de recharge') ? 'Relève tout de suite vos recharges sur le site.' : $helps[$name];
            $rows .= '| ' . $list[$name][0] . $unit . ' | ' . ($index == 0 ? 'Info' : '**Action**') . ' | ' . $help . " |\n";
          }
        }
      }
      $text .= $rows == '' ? '' : "\n### " . $theme . "\n\n| Commande | Type | Explication |\n|---|---|---|\n" . $rows;
    }
  }
  return $text;
}
if (realpath($_SERVER['SCRIPT_FILENAME']) == __FILE__) {
  echo epeugeotCommandsDoc();
}
