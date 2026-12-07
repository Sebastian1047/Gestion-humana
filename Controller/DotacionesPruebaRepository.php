<?php
declare(strict_types=1);
require_once __DIR__ . '/SqlServerLocal.php';
require_once __DIR__ . '/DotacionesSqliteRepository.php';
if (SqlServerLocal::enabled()) { require_once __DIR__ . '/SqlServerDotacionesRepository.php'; class_alias('SqlServerDotacionesRepository', 'DotacionesPruebaRepository'); } else { class_alias('DotacionesSqliteRepository', 'DotacionesPruebaRepository'); }
