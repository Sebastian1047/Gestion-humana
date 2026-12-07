<?php
http_response_code(410);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['error'=>'El banco anterior fue retirado. Utiliza el flujo normal de Dotaciones.']);
