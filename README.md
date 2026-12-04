# Gestión Humana – DEMO actualizada por Codex

Esta versión conserva los avances locales del módulo Dotaciones: registros por periodo,
adelantos, SQLite, firmas, comprobantes y control de tallas. No es la aplicación
empresarial real.

## Ejecutar en GitHub Codespaces

1. Abre una terminal dentro de la raíz del repositorio actualizado.
2. Confirma que PHP tiene `PDO SQLite`: `php -r "var_export(PDO::getAvailableDrivers());"`
3. Si no aparece `sqlite` y el Codespace utiliza Ubuntu/Debian, instala la extensión
   de PHP correspondiente: `sudo apt-get update && sudo apt-get install -y php-sqlite3`.
   Reinicia el servidor PHP después de instalarla.
4. Ejecuta: `bash INICIAR_CODESPACES.sh`
5. En la pestaña **Puertos**, abre el 8095. Ingresa con **DEMO / DEMO**.

El iniciador de Codespaces utiliza exclusivamente el directorio hermano
`GestorDocumentosJN_DATOS_PRUEBA/codex-codespaces-v2`, fuera de la carpeta pública.
La primera ejecución crea una base SQLite nueva sin registros del formato histórico.
Contiene tres colaboradores ficticios: DEMO001 libre para registrar desde cero,
DEMO002 con entregas cuatrimestrales cerradas y DEMO003 con un adelanto parcial.
Los ejemplos se registran con las reglas y el repositorio de Codex, con imágenes
de firma sintéticas. En las siguientes ejecuciones se conservan los datos de prueba.
Las bases anteriores y las del PC local no se modifican ni se importan.

Utiliza siempre `bash INICIAR_CODESPACES.sh` en lugar del comando PHP anterior
para seleccionar la base nueva. `data/demo.json` conserva sus fixtures históricos
exclusivamente para compatibilidad y pruebas existentes.

**Seguridad:** el inicio de sesión DEMO usa credenciales públicas. Mantén el puerto
8095 como **Privado** cuando habilites escritura en SQLite; un puerto público
permitiría que visitantes modificaran los registros de prueba compartidos.
Nunca uses datos ni firmas auténticas.

## Ejecutar en Windows

La copia original de Codex usa el archivo `INICIAR_DEMO.bat`, cuyo puerto es 8097.
Para las funciones de almacén se requieren las dependencias Composer que el ZIP
original guarda fuera de la carpeta pública. No se incluyen los archivos `vendor/`
en esta copia GitHub. Ver documentación para configurar el entorno.

## Documentación técnica

- `docs/DOTACIONES_CUATRIMESTRALES.md`: reglas y cambios de noviembre/diciembre 2026.
- `docs/CIERRE_DOTACIONES_FIRMADAS.md`: cierre y conservación de firmas.
- `tests/dotaciones`: tests PHP y Node, con rutas relativas para Windows/Linux.
- `database/propuestas`: propuestas SQL, **no ejecutar en producción**.

**Alcance:** DEMO local sin conexiones reales, no poner en producción sin revisar
autenticación, migración, autorización, backups y privacidad.
