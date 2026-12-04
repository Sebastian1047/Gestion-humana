# Aplicación local con base de datos de pruebas

Actualización del 19 de noviembre de 2026. Sustituye la interfaz del banco de pruebas anterior.

## Uso

Abre **http://127.0.0.1:8097/View/login.php**, entra con **DEMO / DEMO** y ve a **Dotaciones**. Si el servidor está cerrado, ejecuta `INICIAR_DEMO.bat` en la carpeta local. El iniciador carga SQLite automáticamente para ese proceso, sin modificar la configuración global de PHP.

El flujo es el habitual:

1. **Agregar nuevo registro**.
2. Seleccionar trabajador, año y periodo.
3. Elegir **Registrar entrega normal** o **Registrar adelanto**.
4. Completar la fecha de entrega habitual, género, cambio de carnet, prendas, tallas, cantidades, concepto y firmas.
5. **Guardar**. Los saldos y el historial se actualizan en la base.
6. Volver a **Dotaciones**, abrir al trabajador y usar **Ver** o **Ver / Completar**. Los comprobantes se abren desde cada movimiento.

Se conservan las reglas de fechas: entrega normal en abril, agosto o diciembre; adelantos solo para el siguiente cuatrimestre. Puedes introducir las fechas que necesites directamente en **Fecha de entrega**. No hay una segunda fecha simulada, recorridos guiados, importación JSON ni copias que debas manejar para usar la aplicación.

Las tres tarjetas de periodos, los saldos, las cantidades y las firmas forman parte del nuevo flujo de negocio, no de un panel de pruebas. El formulario de prendas y firmas se abre al seleccionar la acción. Se conservaron las diez prendas y las exclusiones por grupo, sin un paquete obligatorio.

## Base creada

**Motor:** SQLite, a través de PDO SQLite de PHP.

**Archivo:**
`../GestorDocumentosJN_DATOS_PRUEBA/gestion_humana.sqlite (ruta relativa al repositorio de aplicación)`.

Está fuera del directorio público. Se crearon las tablas `empleados`, `historicos`, `principales`, `plan_prendas`, `movimientos`, `entregas` y `db_meta`. Incluye claves foráneas, un principal único por trabajador/año/periodo, una entrega formal única por principal, solicitudes únicas, validación de saldos y transacciones.

Los colaboradores y los registros ficticios iniciales proceden de la copia local existente. Los movimientos nuevos, sus cantidades, fechas, cambio de carnet y firmas se guardan en la base. No dependen de localStorage ni de mantener abierta una sesión. Otra sesión del mismo servidor puede consultar los registros ya guardados.

La base usada por la aplicación quedó sin movimientos nuevos de las pruebas automáticas. Se conservan los ejemplos históricos anteriores. Los datos del banco viejo que pudiera contener el navegador no se borraron; el flujo nuevo ya no los consulta ni los importa automáticamente.

No se conectó con SQL Server empresarial ni se ejecutaron las propuestas anteriores de migración sobre una base real. SQLite permite revisar el comportamiento de la aplicación, pero no sustituye la futura validación del backend empresarial y su motor definitivo. Otros módulos de la copia siguen con su comportamiento anterior.

## Cambios

Nuevos: `Controller/DotacionesPruebaRepository.php` y `Controller/DotacionesPeriodoController.php`, además del archivo de base fuera del proyecto.

Adaptados: `View/partials/periodos-panel.php`, `JS/DotacionesPeriodos.js`, `Controller/DotacionController.php`, `JS/Script.js`, `View/ComprobantePeriodo.php`, `View/NuevaDotacion.php`, `JS/demo.js` e `INICIAR_DEMO.bat`. El controlador del banco anterior quedó retirado (HTTP 410), sin acciones para restaurar o reiniciar registros por navegador.

El listado y la búsqueda de Dotaciones consultan la base local. Los periodos nuevos aparecen junto a los ejemplos anteriores, con acceso al detalle y a completar saldos. Los movimientos firmados conservan su historial; no se editan mediante el formulario histórico.

Se mantuvieron autenticación, credenciales, otros módulos, archivos de datos originales y comprobante histórico. El comprobante de movimientos nuevos ahora recupera las firmas y fechas directamente de SQLite. La fecha de ingreso sigue como «No disponible» cuando la fuente ficticia no la contiene.

Respaldo previo: `respaldos/aplicacion-con-bd-20261119-071446`. No se publicaron cambios ni se modificó el servidor empresarial.

## Verificación

**31 comprobaciones correctas:** 21 de repositorio/base y 10 mediante HTTP.

Se comprobaron guardado y recuperación en conexiones independientes; entrega normal y bloqueo de duplicado; adelanto parcial y saldo restante; reservas y grupos excluyentes; adelanto completo; cambio de año; concurrencia; listado normal y filtro de fechas; preservación de históricos; integridad física y referencial; acceso autenticado; persistencia entre sesiones; comprobante con fecha, firmas y legal; ausencia de los controles del banco; archivo de base fuera del acceso web.

Las pruebas usaron bases separadas de la base que queda para tu revisión. PHP y JavaScript pasaron sus comprobaciones de sintaxis.

No se pudo completar la inspección visual automatizada por restricciones del entorno. Revisa manualmente el dibujo de firmas y la impresión A4 en tu navegador.

Dependencias de uso: PHP 8.1+ y PDO SQLite (la extensión ya estaba disponible y el iniciador la carga). No se instalaron servicios externos ni paquetes de la aplicación.

## Corrección: adelanto completo exige los tres grupos

Un adelanto completo requiere una elección de camisas, una de ropa inferior/overol y una de calzado, con todas sus cantidades previstas cubiertas. Se cuentan también las unidades adelantadas previamente para el mismo periodo; no se entregan de nuevo. Se valida en JavaScript y PHP y se actualizó la propuesta SQL, sin ejecutarla.

Los adelantos parciales conservan su selección opcional por grupos. La regla de entrega normal no cambió.

Los movimientos anteriores que se guardaron como completos con grupos faltantes se conservan íntegros, incluidas sus firmas. Su estado calculado pasa a pendiente y el formulario permite completar los grupos faltantes sin crear otro principal. El historial identifica el registro anterior con cobertura incompleta.

Verificación de la corrección: cinco combinaciones incompletas rechazadas, adelanto completo válido aceptado, parcial de un grupo aceptado, recuperación del caso anterior sin cambiar su movimiento firmado y conservación de entrega normal. Pruebas en una base aislada y en reglas del cliente.

## Cantidad fija por prenda

Desde el 20/11/2026 se retiraron los campos «Cantidad entregada ahora» y «Cantidad total prevista». Cada prenda nueva seleccionada registra automáticamente una unidad por trabajador y periodo. El cliente y el servidor rechazan otras cantidades para planes nuevos. Las prendas ya entregadas permanecen bloqueadas para evitar duplicarlas. Los datos históricos se conservan; los planes anteriores mantienen sus cantidades originales internamente. Se mantienen los tres grupos obligatorios para adelanto completo y la selección opcional por grupos en un adelanto parcial.

Se verificaron las cantidades unitarias, el rechazo de dos unidades y previsiones nuevas mayores que uno, los tres grupos del adelanto completo, el guardado válido y la conservación de movimientos y firmas anteriores en una base aislada.

## Calendario por cobertura (20/11/2026)

Este calendario sustituye la asignación anterior de meses:

| Periodo cubierto | Entrega normal | Adelanto |
|---|---|---|
| P1 · Enero–abril del año A | Diciembre del año A−1 | Septiembre–noviembre del año A−1 |
| P2 · Mayo–agosto del año A | Abril del año A | Enero–marzo del año A |
| P3 · Septiembre–diciembre del año A | Agosto del año A | Mayo–julio del año A |

El año de la tarjeta es siempre el año del periodo cubierto. Se muestran la cobertura y la entrega programada tanto en la pantalla como en el comprobante. La fecha real continúa viniendo del formulario y se guarda en el movimiento. En septiembre–diciembre se propone inicialmente el año siguiente para facilitar la próxima entrega de enero–abril; puedes cambiar el año para consultar los registros anteriores.

Los adelantos pertenecen al periodo seleccionado y se permiten únicamente durante los tres meses anteriores al mes programado. En el mes programado corresponde entrega normal. Después se permite registrar una entrega pendiente si el principal sigue abierto: nunca se registra como adelanto. Permanecen los bloqueos de duplicados, reservas por grupo, cantidad unitaria, firmas y la exigencia de los tres grupos en adelantos completos.

No se reasignaron ni borraron movimientos existentes; sus fechas, tipos y firmas históricos se conservan. La propuesta SQL Server se actualizó, sin ejecutarse.

Pruebas: 32 casos de fechas compartidos entre JavaScript y PHP, estados antes/después del mes programado, cruce de año, persistencia de adelanto parcial y entrega formal en un mismo principal, bloqueo tras cierre y guardado de una entrega pendiente. Además pasaron 10 comprobaciones HTTP, incluido guardar en diciembre de 2026 para enero–abril de 2027 y verificar ambos años en el comprobante. Las bases utilizadas para pruebas automáticas están separadas de la base del usuario.

## Cierre de entrega normal: tres grupos obligatorios

La entrega normal solo se guarda cuando el total acumulado del periodo cubre camisas, ropa inferior/overol y calzado, con una unidad de cada grupo. Si no hay adelantos, debe seleccionar las tres prendas. Con dos grupos adelantados, solo puede registrar la prenda del grupo restante; los dos grupos recibidos quedan bloqueados, incluidas sus alternativas. Con un grupo adelantado, completa los otros dos. Se valida en JavaScript y PHP; la propuesta SQL también se actualizó sin ejecutarse.

Los registros antiguos guardados como entrega normal sin los tres grupos se identifican como «Entrega anterior incompleta» en el detalle y en el listado, sin borrar ni cambiar sus movimientos o firmas. Requieren revisión específica para corregirlos: se conserva la restricción de una entrega normal por principal, y no se crea una segunda formal para encubrir el error anterior.

Pruebas aisladas: normal de uno/dos grupos rechazada sin escritura; normal de tres grupos aceptada sin concepto; adelanto de dos grupos más formal de una prenda aceptada en el mismo principal; prendas adelantadas y alternativas bloqueadas en formulario y servidor; firma anterior preservada; duplicado normal rechazado; un adelanto de un grupo más formal de dos grupos aceptado. No se modificó la base de datos del usuario con estas pruebas.

## Entregas normales limitadas al mes exacto

Se elimina la opción anterior de entrega tardía o pendiente después del mes programado. La entrega normal de P1 solo se guarda en diciembre del año anterior al de cobertura; P2 solo en abril del año de cobertura; P3 solo en agosto del año de cobertura. Los adelantos mantienen las ventanas septiembre–noviembre, enero–marzo y mayo–julio, respectivamente.

Ejemplo: P1 enero–abril de 2026 permite entrega normal en diciembre de 2025 y rechaza abril de 2026. Los registros anteriores guardados fuera de ese calendario se muestran como «Entrega fuera del mes programado», sin reescribir fechas, firmas o movimientos. Requieren revisión; no se convierten en nuevas entregas ni se altera su historial.

Se validaron 34 casos de fechas en JavaScript y PHP y el flujo SQLite de adelanto y entrega normal, incluyendo el rechazo de entregas fuera del mes exacto sin escrituras. La propuesta SQL se actualizó pero no fue ejecutada.

## Selector y comprobante por año de entrega

El selector ahora es «Año de entrega». Sus tres tarjetas son abril, agosto y diciembre del año seleccionado, en ese orden. Para 2027: abril cubre mayo–agosto de 2027; agosto cubre septiembre–diciembre de 2027; diciembre cubre enero–abril de 2028. Ya no aparece en 2027 la tarjeta cuya entrega programada fue diciembre de 2026. El año inicial es el año actual de entrega.

Se mantienen internamente las claves por año/periodo de cobertura; no se reescribe ni mueve ningún registro existente. Diciembre de 2027 sigue guardando correctamente en cobertura P1/2028. Los enlaces de detalle del listado convierten automáticamente el año de cobertura al año de entrega.

Se añadió «Imprimir comprobante anual», disponible al seleccionar al trabajador y el año. Abre View/ComprobanteAnual.php, respaldado por Templates/comprobante_anual_template.php y el método annual del repositorio. Reúne exactamente las tres entregas de ese año con cobertura, artículos, tallas, fechas reales, observaciones, cambio de carnet, adelantos y las firmas originales de cada movimiento. Las entregas aún no registradas se muestran pendientes, sin inventar fechas o firmas. Se conserva el texto legal completo una sola vez. El comprobante por movimiento anterior sigue existiendo para trazabilidad, pero el botón principal imprime el anual.

Los movimientos históricos fuera del año seleccionado no se cuentan como entregas de ese año y se señalan para revisión; permanecen en el historial de origen.

Pruebas: año 2027 agrupa P2/2027, P3/2027 y P1/2028; excluye P1/2027 y P2/2028; conserva cuatro movimientos y siete firmas al combinar un adelanto parcial con la entrega final de diciembre; otro trabajador sin movimientos muestra tres pendientes sin datos de terceros. Se verificó el contexto enviado por la tarjeta de diciembre y las claves de almacenamiento sin reasignaciones.

Se revisaron en navegador las tres tarjetas y el comprobante anual con datos ficticios. Se ajustó el diseño compacto A4; el caso de tres entregas con un adelanto adicional ocupa aproximadamente 1044 px de alto, dentro de los 1070 px disponibles en A4 con márgenes de 7 mm. Historias u observaciones extensas pueden necesitar más páginas para conservar toda la información. Al imprimir, utilizar A4 y desactivar los encabezados y pies añadidos por el navegador.

## PDF individual: solo entregas formales consolidadas

El comprobante anual ahora incluye únicamente periodos con un movimiento de entrega formal (tipo normal) registrado en el año seleccionado. Los periodos sin formal no aparecen en el documento; no se inventa una entrega formal ni una firma, incluso cuando exista un adelanto completo. Si no hay formales, se muestra un aviso sin prendas ni firmas ficticias.

Cada bloque formal consolida los artículos recibidos en los movimientos de ese periodo hasta la formal: por ejemplo, dos prendas adelantadas y la tercera entregada al final aparecen juntas como tres prendas, una unidad de cada una. Se imprimen la fecha y las dos firmas de la formal. La tabla conserva la fecha original de recepción de cada artículo; los adelantos no aparecen como bloques ni firmas adicionales. Las observaciones previas y finales se conservan dentro del bloque consolidado.

Cambios de esta actualización: nuevo Controller/ComprobanteAnualData.php para construir la vista consolidada y adaptación de Templates/comprobante_anual_template.php. No cambia la base de datos ni el historial. Respaldo anterior en respaldos/pdf-solo-formales-20261120-120920.

Pruebas aisladas y revisión en navegador: tres formales anuales con nueve prendas y seis firmas formales; dos prendas adelantadas más una formal sin duplicación; fechas de recepción y observaciones conservadas; adelanto sin formal excluido; comparación antes/después de los registros sin cambios. Caso compacto de tres formales revisado dentro de la altura útil de una hoja A4.

## PDF simplificado: solo Fecha de entrega

Se retiraron de cada bloque el título de mes/estado, la cobertura, la etiqueta «Entrega formal», el cambio de carnet y el texto explicativo de consolidación. El encabezado queda únicamente como «Fecha de entrega», con la fecha del movimiento formal. La tabla contiene solo prenda, talla y cantidad; se eliminó «Fecha de recepción». Las observaciones conservan su texto, sin prefijos de fecha añadidos automáticamente.

Permanecen las tres prendas consolidadas, las dos firmas formales, datos del trabajador y texto legal. Las fechas originales y los demás datos siguen en la base y en el historial. Se verificó el contenido, los tres bloques y nueve prendas, la ausencia de encabezados/columna eliminados, la integridad de los registros y el diseño compacto A4 en navegador.

## Fechas fijas del PDF para entregas completas

El comprobante imprime 30/04/AAAA para abril, 30/08/AAAA para agosto y 20/12/AAAA para diciembre, usando el año de entrega seleccionado (no el año de cobertura de enero–abril). Estas son fechas de presentación del PDF; no se actualizan las fechas reales guardadas en los movimientos ni las firmas.

Antes de generar cada bloque se verifica que exista entrega formal del año y mes programados, que el acumulado de sus movimientos cubra los tres grupos y todas las cantidades previstas, y que consten ambas firmas formales. Si falta dotación, existe una fecha fuera del calendario, faltan firmas o solo hay adelantos sin formal, ese bloque no se imprime con fecha fija. La asignación se hace por mes de entrega y no por posición entre los bloques disponibles.

Pruebas aisladas: fechas fijas de los tres periodos; diciembre usa el año de entrega, no el siguiente de cobertura; otro año seleccionado; solo agosto disponible sigue mostrando 30/08; incompletos y registros inválidos excluidos; prendas adelantadas consolidadas; comparación de base antes/después sin cambios.
