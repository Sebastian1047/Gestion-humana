#!/usr/bin/env bash
# DEMO de Codespaces: base separada de la versión histórica y de cualquier PC local.
set -euo pipefail
cd "$(dirname "$0")"
ROOT="$(pwd -P)"
DATA="$(dirname "$ROOT")/GestorDocumentosJN_DATOS_PRUEBA/codex-codespaces-v2"
mkdir -p "$DATA"
# Codespaces es Linux: no activar el motor Windows LocalDB.
export GH_STORAGE=sqlite
export GH_DOTACIONES_TEST_DB="$DATA/gestion_humana.sqlite"
export GH_INDUCCION_TEST_DB="$DATA/induccion.sqlite"
export GH_ALMACEN_TEST_DB="$DATA/almacen.sqlite"
php tests/dotaciones/inicializar-codespaces.php
exec php -S 0.0.0.0:8095 -t . router-red-local.php
