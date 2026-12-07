<?php
declare(strict_types=1);
require_once __DIR__ . '/SqlServerLocal.php';
require_once __DIR__ . '/InduccionSqliteRepository.php';
if (SqlServerLocal::enabled()) { require_once __DIR__ . '/SqlServerInduccionRepository.php'; class_alias('SqlServerInduccionRepository', 'InduccionRepository'); } else { class_alias('InduccionSqliteRepository', 'InduccionRepository'); }
