<?php
/* Charge la classe du plugin avec le Jeedom simulé, à la place du vrai core. */
if (PHP_SAPI != 'cli') {
  exit;
}
require_once __DIR__ . '/jeedom_stub.php';
epeugeotTestDb();
$source = file_get_contents(__DIR__ . '/../core/class/epeugeot.class.php');
$source = preg_replace('/^require_once .*core\.inc\.php.*$/m', '', $source, 1);
$source = str_replace('__DIR__', var_export(realpath(__DIR__ . '/../core/class'), true), $source);
eval('?>' . $source);
epeugeotHistory::createTables();
