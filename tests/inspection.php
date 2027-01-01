<?php
/* Contrôle technique : échéance et rappels. Inclus par run.php. */
if (PHP_SAPI != 'cli') {
  exit;
}
$ev = new epeugeot();
$ev->setEqType_name('epeugeot');
$ev->setLogicalId('VINCONTROLE000001');
$ev->setName('Essai CT');
$ev->setIsEnable(1);
$ev->setId(7900);
eqLogic::$all[] = $ev;
$ev->createCommands();
$pager = new cmd();
$pager->setEqLogic_id(99997);
$pager->setName('Messager');
$pager->setType('action');
$pager->setSubType('message');
$pager->save();
$info = function ($_name) use ($ev) {
  $cmd = $ev->getCmd('info', $_name);
  return is_object($cmd) ? $cmd->execCmd() : null;
};
/* Dernier contrôle tel que l'échéance, à deux ans, tombe dans $_days jours */
$dueIn = function ($_days) use ($ev, $pager) {
  $ev->setConfiguration('inspectionDate', date('Y-m-d', strtotime(date('Y-m-d', strtotime('+' . ($_days + 1) . ' days')) . ' -2 years')));
  $ev->updateInspection();
  $ev->remindInspection();
  return count($pager->sent);
};
$ev->updateInspection();
check('contrôle technique : rien sans date', $ev->inspectionDue() === null && $info('inspection_date') === null);
$ev->setConfiguration('registrationDate', '2024-03-15');
check('premier contrôle : quatre ans', $ev->inspectionDue()->format('Y-m-d') == '2028-03-14');
$ev->setConfiguration('inspectionDate', '2026-05-20');
check('contrôle suivant : deux ans', $ev->inspectionDue()->format('Y-m-d') == '2028-05-19');
$ev->setConfiguration('inspectionYears', '1');
check('autre périodicité', $ev->inspectionDue()->format('Y-m-d') == '2027-05-19');
$ev->setConfiguration('inspectionYears', '');
$messages = count(message::$all);
$dueIn(20);
check('sans commande : centre de messages', count(message::$all) == $messages + 1 && count($pager->sent) == 0);
config::save('inspectionReminder7900', '', 'epeugeot');
$ev->setConfiguration('notifyCmd', '#' . $pager->getId() . '#');
check('trop tôt : pas de rappel', $dueIn(31) == 0 && $info('inspection_days') == 31);
check('rappel à 30 jours', $dueIn(30) == 1 && strpos($pager->sent[0]['message'], '(30 jours)') !== false);
$ev->remindInspection();
check('un seul message par étape', count($pager->sent) == 1);
check('rappel à une semaine, puis date dépassée', $dueIn(7) == 2 && $dueIn(-1) == 3 && strpos($pager->sent[2]['message'], 'dépassée') !== false && $info('inspection_days') == -1);
$ev->setConfiguration('inspectionDate', date('Y-m-d'));
$ev->updateInspection();
$ev->remindInspection();
check('contrôle refait : rappels remis à zéro', count($pager->sent) == 3 && $info('inspection_days') > 700);
$ev->setConfiguration('notifyCmd', '#424242#');
$dueIn(10);
$ev->setConfiguration('notifyCmd', '#' . $pager->getId() . '#');
$ev->remindInspection();
check('envoi raté : nouvel essai', count($pager->sent) == 4);
$ev->setConfiguration('inspectionDate', '');
$ev->setConfiguration('registrationDate', '2024-02-31');
$ev->updateInspection();
check('date effacée ou impossible', $ev->inspectionDue() === null && $info('inspection_date') === '');
$ev->setConfiguration('inspectionDate', date('Y-m-d', strtotime('+1 month')));
try {
  $ev->preSave();
  check('date future refusée', false);
} catch (Exception $e) {
  check('date future refusée', true);
}
$ev->remove();
