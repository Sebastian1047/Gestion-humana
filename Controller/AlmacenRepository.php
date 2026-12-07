<?php
declare(strict_types=1);
require_once __DIR__ . '/SqlServerLocal.php';
require_once __DIR__ . '/AlmacenSqliteRepository.php';
if (SqlServerLocal::enabled()) { require_once __DIR__ . '/SqlServerAlmacenRepository.php'; class_alias('SqlServerAlmacenRepository', 'AlmacenRepository'); } else { class_alias('AlmacenSqliteRepository', 'AlmacenRepository'); }
