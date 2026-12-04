<?php
declare(strict_types=1);
require_once __DIR__ . '/../Config/demo.php';
demoSession();
require_once __DIR__ . '/../Controller/DotacionesPruebaRepository.php';
$deliveryYear = filter_input(INPUT_GET, 'anio', FILTER_VALIDATE_INT);
$code = trim((string)($_GET['codigo'] ?? ''));
if (!$deliveryYear || $deliveryYear < 2020 || $deliveryYear > 2099) { http_response_code(400); exit('Año de entrega inválido.'); }
$repo = new DotacionesPruebaRepository();
$person = null;
foreach ($repo->employees() as $candidate) if ($candidate['codigo'] === $code) $person = $candidate;
if (!$person) { http_response_code(404); exit('Colaborador no encontrado.'); }
$periods = $repo->annual($code, $deliveryYear);
require __DIR__ . '/../Templates/comprobante_anual_template.php';
