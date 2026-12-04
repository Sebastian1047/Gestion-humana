# Cierre de entregas firmadas — copia local

Al guardar una entrega normal con las firmas del trabajador y del encargado, el periodo queda cerrado. Sus movimientos, prendas, tallas, cantidades, fecha, observaciones, datos de carnet y firmas quedan disponibles para consulta e impresión. La pantalla no ofrece una nueva entrega ni un adelanto en ese periodo cerrado.

El botón **Registrar tallas para la próxima entrega** permanece disponible desde la consulta. Guarda el perfil del siguiente periodo en `tallas_programadas`; no edita las entregas firmadas. Si el periodo siguiente ya tiene movimientos, sus prendas reservadas tampoco se cambian por esta opción.

## Archivos

- `Controller/CierreDotacion.php` (nuevo): cierre persistente y protección de filas relacionadas en SQLite.
- `Controller/PeriodoRules.php`: comprobación de ambas firmas y rechazo de nuevas escrituras sobre el periodo firmado.
- `Controller/DotacionesPruebaRepository.php`: cierre dentro de la misma transacción que guarda prendas y firmas; protección de entregas anteriores.
- `Controller/DotacionesPeriodoController.php`: rechazo de acciones de edición, borrado y reemplazo.
- `Controller/DotacionController.php`: las rutas antiguas de escritura responden con acceso denegado.
- `JS/DotacionesPeriodoRules.js`: misma regla de cierre en la interfaz.
- `JS/DotacionesPeriodos.js`: consulta del registro cerrado, aviso al guardar y acceso separado a tallas futuras.
- `View/NuevaDotacion.php` y `View/partials/periodos-panel.php`: ubicación del panel de tallas futuras y versión de los recursos para refrescar el navegador.
- `View/Verdotacion.php`: oculta Editar en históricos con ambas firmas.
- `View/editarDotacion.php`: redirige esos históricos a consulta y bloquea el envío del formulario.

## Base local y respaldo

Se agregó `cierres_dotacion` y controles de inserción, modificación y borrado sobre sus datos relacionados. El cierre se crea al final del guardado, después de registrar todos los artículos y las firmas. No interviene en las tallas futuras.

Se protegieron las siete entregas anteriores con ambas firmas. Se verificó que todas las filas de las diez tablas existentes fueran idénticas antes y después; no se borró información ni se cambió la revisión de los registros durante esta preparación.

Respaldo de archivos: `respaldos/cierre-firmado-20261201-074351`.

Respaldo de la base: carpeta vecina `GestorDocumentosJN_DATOS_PRUEBA/respaldos/cierre-firmado-20261201-074351/gestion_humana.sqlite`.

## Validación

- PHP y JavaScript: comprobación de sintaxis de los archivos afectados.
- Base aislada: 20 intentos de cambiar, reemplazar, borrar o agregar datos al periodo firmado rechazados; el cierre tampoco se puede retirar mediante una escritura normal.
- HTTP: seis intentos de alterar campos, seis acciones de edición/reemplazo/borrado y dos rutas antiguas de escritura rechazados.
- Navegador local: guardado con ambas firmas, cierre visible, formulario oculto, firmas originales consultables y cierre conservado al recargar.
- Tallas futuras: cambio de L a XL desde la consulta; entrega anterior conservó M. La siguiente entrega precargó XL, se guardó y quedó cerrada con sus firmas.
- Comprobante: consolidación de prendas adelantadas, tallas y firmas originales y fechas de impresión conservadas. Su plantilla y diseño no se modificaron.
- Regresión: tallas futuras, réplica, carnet, tres grupos, firmas obligatorias y entregas sin restricciones de calendario.
- Integridad y claves foráneas de la base local correctas.

Las pruebas de guardado se realizaron con registros sintéticos en bases aisladas fuera del proyecto. No se publicaron cambios. No se requieren dependencias nuevas.
