<section class="card-seccion dp-panel" aria-labelledby="dpTitulo">
    <div class="dp-toolbar" style="justify-content:space-between;margin-top:0">
        <h3 id="dpTitulo" class="seccion-titulo" style="margin:0;border:0">Periodos de dotación</h3>
        <label>Año de entrega <input id="dpYear" type="number" min="2020" max="2099" class="input" style="width:110px" /></label>
    </div>
    <a id="dpPrintAnnual" class="btn btn-accion" target="_blank" rel="noopener" hidden>Imprimir comprobante anual</a>
    <div id="dpCards" class="dp-cards" aria-label="Periodos del trabajador"></div>
    <div id="dpDetail" hidden></div>
    <div id="dpClosedFuture" hidden></div>
</section>
<div id="dpAction" hidden>
    <section class="card-seccion">
        <h3 class="seccion-titulo" id="dpActionTitle">Registrar movimiento</h3>
        <p id="dpActionHelp"></p>
        <div class="dp-toolbar">
            <label id="dpReasonLabel">Concepto o motivo <input id="dpReason" class="input" maxlength="250" placeholder="Motivo del adelanto" /></label>
            <label id="dpModeLabel">Tipo de adelanto <select id="dpMode" class="input"><option value="parcial">Parcial</option><option value="completo">Completo · cubrir los tres grupos</option></select></label>
            <button type="button" id="dpCancelAction" class="btn btn-cancelar">Cancelar movimiento</button>
        </div>
    </section>
