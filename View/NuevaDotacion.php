<?php require_once __DIR__ . '/../Config/demo.php'; ?>
<?php
session_start();

if (!isset($_SESSION['user'])) {
    header("Location: ../View/login.php");
    exit();
}

$pagina_actual = basename($_SERVER['PHP_SELF']);
?>
<!doctype html>
<html lang="es">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="icon" type="image/png" href="../IMG/LOGOWINDOW.png" />
    <title>Nueva Dotación – Jardines de San Nicolás</title>
    <link rel="stylesheet" href="../CSS/variables.css" />
    <link rel="stylesheet" href="../CSS/StyleDotacion.css" />
    <link rel="stylesheet" href="../CSS/NewDotStyle.css" />

    <link rel="stylesheet" href="../CSS/DotacionesPeriodos.css?v=<?= filemtime(__DIR__ . '/../CSS/DotacionesPeriodos.css') ?>" />
</head>

<body>
    <?php include __DIR__ . '/partials/hamburger.php'; ?>

    <div class="container">
        <?php include __DIR__ . '/partials/sidebar.php'; ?>


        <main class="main">
            <header class="header">
                <div style="display:flex;align-items:center;">
                    <?php include __DIR__ . '/partials/icono_papelera_header.php'; ?>
                    <div class="user">
                        <span>👤 <?php echo $_SESSION['user']['nombre'] ?? 'Usuario'; ?></span>
                    </div>
                </div>
            </header>

            <section class="content">

                <div class="top-bar">
                    <h2>Nueva Dotación</h2><a href="Dotacion.php" class="btn btn-cancelar">Volver a Dotaciones</a>
                </div>

                <!-- Mensaje resultado -->
                <div id="mensaje-resultado" class="mensaje-oculto"></div>

                <form id="form-dotacion" novalidate>

                    <!-- ========== DATOS DEL TRABAJADOR ========== -->
                    <div class="card-seccion">
                        <h3 class="seccion-titulo">Datos del Trabajador</h3>

                        <!-- Buscador -->
                        <div class="form-group buscador-wrap">
                            <label for="busqueda">Buscar por código o nombre <span class="requerido">*</span></label>
                            <input
                                type="text"
                                id="busqueda"
                                class="input"
                                placeholder="Escribe el código o nombre del colaborador..."
                                autocomplete="off" />
                            <button type="button" id="ver-colaboradores" class="btn btn-accion" style="margin-top:8px">Ver colaboradores</button>
                            <div id="sugerencias" class="sugerencias-lista"></div>
                        </div>

                        <!-- Campos autocompletados (solo lectura, informativos) -->
                        <div class="form-grid">

                            <!--
                                IMPORTANTE: el código sí se envía al controller.
                                Nombre y cargo son solo informativos (readonly), ya no
                                se guardan en tbl_dotaciones — se traen del JOIN.
                            -->
                            <div class="form-group">
                                <label for="codigo">Código <span class="requerido">*</span></label>
                                <input type="text" id="codigo" name="codigo" class="input input-readonly" readonly placeholder="Automático" />
                            </div>

                            <div class="form-group">
                                <label for="nombre">Nombre <small style="color:#a0aec0;">(informativo)</small></label>
                                <input type="text" id="nombre" name="nombre" class="input input-readonly" readonly placeholder="Automático" />
                            </div>

                            <div class="form-group">
                                <label for="documento_trabajador">Documento <small style="color:#a0aec0;">(informativo)</small></label>
                                <input type="text" id="documento_trabajador" class="input input-readonly" readonly placeholder="Automático" />
                            </div>

                            <div class="form-group">
                                <label for="cargo">Área <small style="color:#a0aec0;">(informativo)</small></label>
                                <input type="text" id="cargo" name="cargo" class="input input-readonly" readonly placeholder="Automático" />
                            </div>

                            <div class="form-group">
                                <label for="fecha_entrega">Fecha de Entrega <span class="requerido">*</span></label>
                                <input type="date" id="fecha_entrega" name="fecha_entrega" class="input"
                                    value="<?php echo date('Y-m-d'); ?>" />
                            </div>

                            <div class="form-group">
                                <label for="genero">Género <span class="requerido">*</span></label>
                                <select name="genero" id="genero" class="input">
                                    <option value="">Selecciona</option>
                                    <option value="M">Masculino</option>
                                    <option value="F">Femenino</option>
                                </select>
                            </div>

                        </div>
                        <fieldset style="margin:18px 0 0;padding:10px 14px;border:1px solid #e9a8aa;border-left:3px solid #8b0000;border-radius:5px;background:#fffafa;min-width:0;">
                            <legend style="padding:0 6px;font-size:.9rem;font-weight:600;color:#780606;">Cambio de carnet</legend>
                            <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:center;">
                                <label for="cambio_carnet_si" style="display:inline-flex;align-items:center;gap:6px;cursor:pointer;">
                                    <input type="radio" id="cambio_carnet_si" name="cambio_carnet" value="1" style="accent-color:#780606;" /> Sí
                                </label>
                                <label for="cambio_carnet_no" style="display:inline-flex;align-items:center;gap:6px;cursor:pointer;">
                                    <input type="radio" id="cambio_carnet_no" name="cambio_carnet" value="0" checked style="accent-color:#780606;" /> No
                                </label>
                            </div>
                            <div id="carnet_detalle" hidden style="margin-top:14px;">
                                <fieldset style="border:0;padding:0;margin:0 0 12px;">
                                    <legend style="font-size:.85rem;margin-bottom:8px;">Motivo del cambio <span class="requerido">*</span></legend>
                                    <div style="display:flex;flex-wrap:wrap;gap:20px;">
                                        <label for="carnet_motivo_deterioro" style="display:inline-flex;align-items:center;gap:6px;"><input type="radio" id="carnet_motivo_deterioro" name="carnet_motivo" value="deterioro" disabled /> Deterioro</label>
                                        <label for="carnet_motivo_perdida" style="display:inline-flex;align-items:center;gap:6px;"><input type="radio" id="carnet_motivo_perdida" name="carnet_motivo" value="perdida" disabled /> Pérdida</label>
                                    </div>
                                </fieldset>
                                <label for="carnet_observaciones" style="display:block;font-size:.85rem;margin-bottom:6px;">Observaciones del cambio de carnet <small style="color:#718096;">(opcional)</small></label>
                                <textarea id="carnet_observaciones" name="carnet_observaciones" class="input" rows="3" maxlength="500" disabled placeholder="Detalle del cambio de carnet" style="width:100%;box-sizing:border-box;resize:vertical;"></textarea>
                                <small style="color:#718096;">Máximo 500 caracteres. Estas observaciones se guardan por separado de las observaciones generales de dotación.</small>
                            </div>
                        </fieldset>
                    </div>

                    <?php include __DIR__ . '/partials/periodos-panel.php'; ?>

                    <!-- ========== PRENDAS ENTREGADAS ========== -->
                    <div class="card-seccion">
                        <h3 class="seccion-titulo">Prendas Entregadas</h3>



                        <!-- Grupo: Ropa de trabajo -->
                        <p class="prendas-grupo-label">🧥 Ropa de trabajo</p>
                        <div class="prendas-grid">

                            <!-- CAMISA -->
                            <div class="prenda-bloque">
                                <div class="prenda-header">
                                    <label class="prenda-label">
                                        <input type="checkbox" name="camisa" id="check_camisa" class="check-prenda" />
                                        <span class="prenda-nombre">Camibuso</span>
                                    </label>
                                </div>
                                <div class="prenda-talla">
                                    <label for="camisa_talla">Talla</label>
                                    <select name="camisa_talla" id="camisa_talla" class="input select-talla" disabled>
                                        <option value="">Selecciona</option>
                                        <option value="XS">XS</option>
                                        <option value="S">S</option>
                                        <option value="M">M</option>
                                        <option value="L">L</option>
                                        <option value="XL">XL</option>
                                        <option value="XXL">XXL</option>
                                        <option value="XXXL">XXXL</option>
                                    </select>
                                </div>
                                <div class="prenda-sexo-opuesto">
                                    <input type="checkbox" id="sexo_opuesto_camisa" class="check-sexo-opuesto" disabled />
                                    <label for="sexo_opuesto_camisa">Sexo opuesto</label>
                                </div>
                            </div>

                            <!-- PANTALÓN -->
                            <div class="prenda-bloque">
                                <div class="prenda-header">
                                    <label class="prenda-label">
                                        <input type="checkbox" name="pantalon" id="check_pantalon" class="check-prenda" />
                                        <span class="prenda-nombre">Pantalón</span>
                                    </label>
                                </div>
                                <div class="prenda-talla">
                                    <label for="pantalon_talla">Talla</label>
                                    <select name="pantalon_talla" id="pantalon_talla" class="input select-talla" disabled>
                                        <option value="">Selecciona</option>
                                        <option value="4">4</option>
                                        <option value="6">6</option>
                                        <option value="8">8</option>
                                        <option value="10">10</option>
                                        <option value="12">12</option>
                                        <option value="14">14</option>
                                        <option value="16">16</option>
                                        <option value="18">18</option>
                                        <option value="20">20</option>
                                        <option value="22">22</option>
                                        <option value="24">24</option>
                                        <option value="26">26</option>
                                        <option value="28">28</option>
                                        <option value="30">30</option>
                                        <option value="32">32</option>
                                        <option value="34">34</option>
                                        <option value="36">36</option>
                                        <option value="38">38</option>
                                        <option value="40">40</option>
                                        <option value="42">42</option>
                                        <option value="44">44</option>
                                        <option value="46">46</option>
                                    </select>
                                </div>
                                <div class="prenda-sexo-opuesto">
                                    <input type="checkbox" id="sexo_opuesto_pantalon" class="check-sexo-opuesto" disabled />
                                    <label for="sexo_opuesto_pantalon">Sexo opuesto</label>
                                </div>
                            </div>

                            <!-- SUDADERA -->
                            <div class="prenda-bloque">
                                <div class="prenda-header">
                                    <label class="prenda-label">
                                        <input type="checkbox" name="sudadera" id="check_sudadera" class="check-prenda" />
                                        <span class="prenda-nombre">Sudadera</span>
                                    </label>
                                </div>
                                <div class="prenda-talla">
                                    <label for="sudadera_talla">Talla</label>
                                    <select name="sudadera_talla" id="sudadera_talla" class="input select-talla" disabled>
                                        <option value="">Selecciona</option>
                                        <option value="4">4</option>
                                        <option value="6">6</option>
                                        <option value="8">8</option>
                                        <option value="10">10</option>
                                        <option value="12">12</option>
                                        <option value="14">14</option>
                                        <option value="16">16</option>
                                        <option value="18">18</option>
                                        <option value="20">20</option>
                                        <option value="22">22</option>
                                        <option value="24">24</option>
                                        <option value="26">26</option>
                                        <option value="28">28</option>
                                        <option value="30">30</option>
                                        <option value="32">32</option>
                                        <option value="34">34</option>
                                        <option value="36">36</option>
                                        <option value="38">38</option>
                                        <option value="40">40</option>
                                        <option value="42">42</option>
                                        <option value="44">44</option>
                                        <option value="46">46</option>
                                    </select>
                                </div>
                                <div class="prenda-sexo-opuesto">
                                    <input type="checkbox" id="sexo_opuesto_sudadera" class="check-sexo-opuesto" disabled />
                                    <label for="sexo_opuesto_sudadera">Sexo opuesto</label>
                                </div>
                            </div>

                            <!-- JEAN -->
                            <div class="prenda-bloque">
                                <div class="prenda-header">
                                    <label class="prenda-label">
                                        <input type="checkbox" name="jean" id="check_jean" class="check-prenda" />
                                        <span class="prenda-nombre">Jean</span>
                                    </label>
                                </div>
                                <div class="prenda-talla">
                                    <label for="jean_talla">Talla</label>
                                    <select name="jean_talla" id="jean_talla" class="input select-talla" disabled>
                                        <option value="">Selecciona</option>
                                        <option value="4">4</option>
                                        <option value="6">6</option>
                                        <option value="8">8</option>
                                        <option value="10">10</option>
                                        <option value="12">12</option>
                                        <option value="14">14</option>
                                        <option value="16">16</option>
                                        <option value="18">18</option>
                                        <option value="20">20</option>
                                        <option value="22">22</option>
                                        <option value="24">24</option>
                                        <option value="26">26</option>
                                        <option value="28">28</option>
                                        <option value="30">30</option>
                                        <option value="32">32</option>
                                        <option value="34">34</option>
                                        <option value="36">36</option>
                                        <option value="38">38</option>
                                        <option value="40">40</option>
                                        <option value="42">42</option>
                                        <option value="44">44</option>
                                        <option value="46">46</option>
                                    </select>
                                </div>
                                <div class="prenda-sexo-opuesto">
                                    <input type="checkbox" id="sexo_opuesto_jean" class="check-sexo-opuesto" disabled />
                                    <label for="sexo_opuesto_jean">Sexo opuesto</label>
                                </div>
                            </div>

                            <!-- OVEROL -->
                            <div class="prenda-bloque">
                                <div class="prenda-header">
                                    <label class="prenda-label">
                                        <input type="checkbox" name="overol" id="check_overol" class="check-prenda" />
                                        <span class="prenda-nombre">Overol</span>
                                    </label>
                                </div>
                                <div class="prenda-talla">
                                    <label for="overol_talla">Talla</label>
                                    <select name="overol_talla" id="overol_talla" class="input select-talla" disabled>
                                        <option value="">Selecciona</option>
                                        <option value="4">4</option>
                                        <option value="6">6</option>
                                        <option value="8">8</option>
                                        <option value="10">10</option>
                                        <option value="12">12</option>
                                        <option value="14">14</option>
                                        <option value="16">16</option>
                                        <option value="18">18</option>
                                        <option value="20">20</option>
                                        <option value="22">22</option>
                                        <option value="24">24</option>
                                        <option value="26">26</option>
                                        <option value="28">28</option>
                                        <option value="30">30</option>
                                        <option value="32">32</option>
                                        <option value="34">34</option>
                                        <option value="36">36</option>
                                        <option value="38">38</option>
                                        <option value="40">40</option>
                                        <option value="42">42</option>
                                        <option value="44">44</option>
                                        <option value="46">46</option>
                                    </select>
                                </div>
                                <div class="prenda-sexo-opuesto">
                                    <input type="checkbox" id="sexo_opuesto_overol" class="check-sexo-opuesto" disabled />
                                    <label for="sexo_opuesto_overol">Sexo opuesto</label>
                                </div>
                            </div>

                        </div><!-- /prendas-grid ropa -->

                        <!-- Grupo: Zapatos -->
                        <p class="prendas-grupo-label" style="margin-top:20px;">👟 Zapatos</p>
                        <div class="prendas-grid">

                            <!-- ZAPATOS SEGURIDAD -->
                            <div class="prenda-bloque">
                                <div class="prenda-header">
                                    <label class="prenda-label">
                                        <input type="checkbox" name="zapatos_seguridad" id="check_zapatos_seguridad" class="check-prenda" />
                                        <span class="prenda-nombre">Zapatos Seguridad</span>
                                    </label>
                                </div>
                                <div class="prenda-talla">
                                    <label for="zapatos_seguridad_talla">Talla</label>
                                    <select name="zapatos_seguridad_talla" id="zapatos_seguridad_talla" class="input select-talla" disabled>
                                        <option value="">Selecciona</option>
                                        <option value="34">34</option>
                                        <option value="35">35</option>
                                        <option value="36">36</option>
                                        <option value="37">37</option>
                                        <option value="38">38</option>
                                        <option value="39">39</option>
                                        <option value="40">40</option>
                                        <option value="41">41</option>
                                        <option value="42">42</option>
                                        <option value="43">43</option>
                                        <option value="44">44</option>
                                        <option value="45">45</option>
                                    </select>
                                </div>
                                <div class="prenda-sexo-opuesto">
                                    <input type="checkbox" id="sexo_opuesto_zapatos_seguridad" class="check-sexo-opuesto" disabled />
                                    <label for="sexo_opuesto_zapatos_seguridad">Sexo opuesto</label>
                                </div>
                            </div>

                            <!-- ZAPATOS -->
                            <div class="prenda-bloque">
                                <div class="prenda-header">
                                    <label class="prenda-label">
                                        <input type="checkbox" name="zapatos" id="check_zapatos" class="check-prenda" />
                                        <span class="prenda-nombre">Zapatos</span>
                                    </label>
                                </div>
                                <div class="prenda-talla">
                                    <label for="zapatos_talla">Talla</label>
                                    <select name="zapatos_talla" id="zapatos_talla" class="input select-talla" disabled>
                                        <option value="">Selecciona</option>
                                        <option value="34">34</option>
                                        <option value="35">35</option>
                                        <option value="36">36</option>
                                        <option value="37">37</option>
                                        <option value="38">38</option>
                                        <option value="39">39</option>
                                        <option value="40">40</option>
                                        <option value="41">41</option>
                                        <option value="42">42</option>
                                        <option value="43">43</option>
                                        <option value="44">44</option>
                                        <option value="45">45</option>
                                    </select>
                                </div>
                                <div class="prenda-sexo-opuesto">
                                    <input type="checkbox" id="sexo_opuesto_zapatos" class="check-sexo-opuesto" disabled />
                                    <label for="sexo_opuesto_zapatos">Sexo opuesto</label>
                                </div>
                            </div>

                            <!-- BOTAS -->
                            <div class="prenda-bloque">
                                <div class="prenda-header">
                                    <label class="prenda-label">
                                        <input type="checkbox" name="botas" id="check_botas" class="check-prenda" />
                                        <span class="prenda-nombre">Botas</span>
                                    </label>
                                </div>
                                <div class="prenda-talla">
                                    <label for="botas_talla">Talla</label>
                                    <select name="botas_talla" id="botas_talla" class="input select-talla" disabled>
                                        <option value="">Selecciona</option>
                                        <option value="34">34</option>
                                        <option value="35">35</option>
                                        <option value="36">36</option>
                                        <option value="37">37</option>
                                        <option value="38">38</option>
                                        <option value="39">39</option>
                                        <option value="40">40</option>
                                        <option value="41">41</option>
                                        <option value="42">42</option>
                                        <option value="43">43</option>
                                        <option value="44">44</option>
                                        <option value="45">45</option>
                                    </select>
                                </div>
                                <div class="prenda-sexo-opuesto">
                                    <input type="checkbox" id="sexo_opuesto_botas" class="check-sexo-opuesto" disabled />
                                    <label for="sexo_opuesto_botas">Sexo opuesto</label>
                                </div>
                            </div>

                        </div><!-- /prendas-grid zapatos -->
                    </div>

                    <!-- ========== TALLAS PARA LA PRÓXIMA ENTREGA ========== -->
                    <div id="dpFutureCard" class="card-seccion" hidden>
                        <h3 class="seccion-titulo">Tallas para la próxima entrega</h3>
                        <div id="dpFutureHome"><div id="dpFutureSection">
                        <div class="dp-next-toolbar">
                            <button type="button" id="dpFutureButton" class="btn btn-accion">Registrar tallas para la próxima entrega</button>
                            <p id="dpFutureSummary" class="dp-next-summary"></p>
                        </div>
                        <section id="dpFuturePanel" class="dp-next-panel" aria-labelledby="dpFutureTitle" hidden>
                            <h4 id="dpFutureTitle">Tallas para la próxima entrega</h4>
                            <p>Estos datos se guardan para la siguiente entrega. Las prendas, tallas y firmas de la entrega actual se conservan.</p>
                            <div id="dpFutureItems" class="dp-next-grid"></div>
                            <div id="dpFutureMessage" class="dp-message" role="status" hidden></div>
                            <div class="dp-toolbar">
                                <button type="button" id="dpSaveFuture" class="btn btn-accion">Guardar tallas para la próxima entrega</button>
                                <button type="button" id="dpCancelFuture" class="btn btn-cancelar">Cancelar cambios de próxima entrega</button>
                            </div>
                        </section>
                        </div></div>
                    </div>

                    <!-- ========== FIRMAS ========== -->
                    <div class="card-seccion">
                        <h3 class="seccion-titulo">Firmas</h3>

                        <div class="firmas-grid">

                            <!-- Firma Trabajador -->
                            <div class="firma-bloque">
                                <label class="firma-label">Firma del Colaborador</label>
                                <div class="canvas-wrap" id="wrap_trabajador">
                                    <canvas id="canvas_trabajador"></canvas>
                                    <span class="canvas-hint">Firme aquí</span>
                                </div>
                                <div class="firma-acciones">
                                    <button type="button" class="btn btn-limpiar" id="limpiar_trabajador">
                                        &#10005; Limpiar
                                    </button>
                                    <span class="firma-estado" id="estado_trabajador">Sin firma</span>
                                </div>
                                <input type="hidden" name="firma_trabajador" id="firma_trabajador_data" />
                            </div>

                            <!-- Firma Encargado -->
                            <div class="firma-bloque">
                                <label class="firma-label">Firma del Encargado</label>
                                <div class="canvas-wrap" id="wrap_encargado">
                                    <canvas id="canvas_encargado"></canvas>
                                    <span class="canvas-hint">Firme aquí</span>
                                </div>
                                <div class="firma-acciones">
                                    <button type="button" class="btn btn-limpiar" id="limpiar_encargado">
                                        &#10005; Limpiar
                                    </button>
                                    <span class="firma-estado" id="estado_encargado">Sin firma</span>
                                </div>
                                <input type="hidden" name="firma_encargado" id="firma_encargado_data" />
                            </div>

                        </div>
                    </div>


                    <!-- ========== OBSERVACIONES ========== -->
                    <div class="card-seccion">
                        <h3 class="seccion-titulo">Observaciones</h3>
                        <div class="form-group">
                            <label for="observaciones">Observaciones <small style="color:#a0aec0;">(opcional)</small></label>
                            <textarea
                                id="observaciones"
                                name="observaciones"
                                class="input"
                                rows="4"
                                maxlength="500"
                                placeholder="Escribe cualquier observación relevante sobre esta dotación..."
                                style="resize:vertical; width:100%; font-family:inherit; font-size:0.95rem; padding:10px 12px; border-radius:8px; border:1px solid #e2e8f0; color:#2d3748; line-height:1.5;"></textarea>
                            <small style="color:#a0aec0; display:block; margin-top:4px;">Máximo 500 caracteres</small>
                        </div>
                    </div>

                    <div id="mensaje-guardar" role="alert" aria-live="assertive" tabindex="-1" hidden></div>
                    <!-- ========== BOTONES ========== -->
                    <div class="botones-wrap">
                        <button type="submit" class="btn btn-guardar" id="btn-guardar">
                            &#10003; Guardar Dotación
                        </button>
                        <a href="Dotacion.php" class="btn btn-cancelar">
                            &#10005; Cancelar
                        </a>
                    </div>

                    </div><!-- /dpAction -->
                </form>

            </section>
        </main>
    </div>

    <script src="../JS/ui-common.js?v=<?= filemtime(__DIR__ . '/../JS/ui-common.js') ?>"></script>
    <script src="../JS/firma-canvas.js"></script>
    <script src="../JS/DotacionesPeriodoRules.js?v=<?= filemtime(__DIR__ . '/../JS/DotacionesPeriodoRules.js') ?>"></script>
    <script src="../JS/AlmacenReferencias.js?v=20261204"></script>
    <script src="../JS/DotacionesPeriodos.js?v=<?= filemtime(__DIR__ . '/../JS/DotacionesPeriodos.js') ?>"></script>
    <script src="../JS/Script.js"></script>
    <?php include __DIR__ . '/partials/hamburger_script.php'; ?>

    <?php include __DIR__ . '/partials/modal_logout.php'; ?>

<script src="../JS/demo.js"></script>
</body>

</html>
