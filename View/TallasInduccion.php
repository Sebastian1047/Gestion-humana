<?php
require_once __DIR__.'/../Config/demo.php';
if(session_status()===PHP_SESSION_NONE)session_start();
if(!isset($_SESSION['user'])){header('Location: login.php');exit;}
$pagina_actual='TallasInduccion.php';
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Tallas de inducción</title><link rel="icon" href="../IMG/LOGOWINDOW.png"><link rel="stylesheet" href="../CSS/variables.css"><link rel="stylesheet" href="../CSS/StyleDotacion.css"><link rel="stylesheet" href="../CSS/NewDotStyle.css"><link rel="stylesheet" href="../CSS/TallasInduccion.css?v=20261125tabla"></head>
<body><?php include __DIR__.'/partials/hamburger.php';?><div class="container"><?php include __DIR__.'/partials/sidebar.php';?><main class="main"><section class="content induccion">
<div class="top-bar"><h2>Tallas de inducción</h2><a class="btn" href="Dotacion.php">Volver a Dotaciones</a></div>
<p>Registra las tallas antes de la contratación. Este registro no crea un empleado ni una entrega.</p>
<div id="mensaje" role="status" tabindex="-1"></div>
<section class="induccion-panel"><h3 id="formTitle">Nuevo registro</h3><form id="induccionForm">
<div class="induccion-grid"><label>Tipo de documento<select id="tipo" required><option value="">Selecciona</option><option>CC</option><option>CE</option><option>TI</option><option>PAS</option><option>PEP</option><option>PPT</option></select></label><label>Número de documento<input id="documento" required minlength="3" maxlength="40" autocomplete="off"></label><label>Nombre completo<input id="nombre" required minlength="3" maxlength="180"></label><label>Fecha de inducción<input id="fecha" type="date" required></label><label>Género<select id="genero" required><option value="">Selecciona</option><option value="M">Masculino</option><option value="F">Femenino</option></select></label></div>
<div id="prendas" class="induccion-grid"></div><p class="muted">Selecciona una prenda por grupo. «Sexo opuesto» permite registrar el tallaje de la prenda en el género diferente al de la persona.</p>
<button class="btn btn-guardar" type="submit" id="guardar">Guardar tallas</button> <button class="btn" type="button" id="cancelar">Limpiar / Nuevo registro</button></form></section>
<section class="induccion-panel"><div class="induccion-toolbar"><h3>Registros de inducción</h3><button type="button" class="btn btn-accion" id="buscar">Buscar colaboradores registrados</button><button type="button" class="btn" id="actualizar">Actualizar lista</button></div>
<div class="induccion-grid"><label>Estado<select id="estado"><option value="pendiente">Pendientes de vinculación</option><option value="vinculado">Vinculados</option><option value="no_vinculado">No se vincularon</option><option value="" selected>Todos</option></select></label><label>Buscar por documento, nombre o código<input id="filtro" type="search"></label></div><p id="resumen"></p><div id="lista" class="induccion-lista"></div></section>
</section></main></div><script src="../JS/ui-common.js?v=<?= filemtime(__DIR__ . '/../JS/ui-common.js') ?>"></script><script src="../JS/DotacionesPeriodoRules.js?v=20261201tallasfuturas"></script><script src="../JS/AlmacenReferencias.js?v=20261204"></script><script src="../JS/TallasInduccion.js?v=<?= filemtime(__DIR__ . '/../JS/TallasInduccion.js') ?>"></script><?php include __DIR__.'/partials/hamburger_script.php';?><?php include __DIR__.'/partials/modal_logout.php';?></body></html>
