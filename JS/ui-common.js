// =============================================
// ui-common.js — Utilidades de interfaz compartidas
// =============================================
// Punto único para "avisar algo al usuario" mediante una notificación flotante
// (toast). Requiere que la hoja de estilo cargue las clases .toast / .toast.visible /
// .toast.exito / .toast.error / .toast.aviso. Si no existe un <div id="toast">
// en la página, esta función crea uno automáticamente la primera vez que se usa.

// Fuerza un campo a contener solo dígitos mientras el usuario escribe (ej.
// campos de cédula) — evita que lleguen caracteres inválidos al backend.
// Uso: <input ... inputmode="numeric" pattern="[0-9]*" oninput="soloNumeros(this)">
function soloNumeros(input) {
  var limpio = input.value.replace(/[^0-9]/g, "");
  if (limpio !== input.value) {
    input.value = limpio;
  }
}

function mostrarToast(mensaje, tipo) {
  var mapaTipos = { ok: "exito", exito: "exito", error: "error", aviso: "aviso" };
  var claseTipo = mapaTipos[tipo] || "aviso";

  var toast = document.getElementById("toast");
  if (!toast) {
    toast = document.createElement("div");
    toast.id = "toast";
    document.body.appendChild(toast);
  }

  toast.textContent = mensaje;
  toast.className = "toast " + claseTipo;
  toast.classList.add("visible");

  clearTimeout(toast._mostrarToastTimeoutId);
  toast._mostrarToastTimeoutId = setTimeout(function () {
    toast.classList.remove("visible");
  }, 3500);
}


// Confirmación accesible: se invoca solo después de guardar con respuesta correcta.
function mostrarGuardadoExitoso() {
  var dialogo = document.getElementById('confirmacion-guardado');
  if (!dialogo) {
    var estilo = document.createElement('style');
    estilo.textContent = '#confirmacion-guardado{position:fixed;inset:0;margin:auto;width:400px;max-width:calc(100vw - 32px);max-height:calc(100vh - 32px);box-sizing:border-box;border:0;border-radius:14px;padding:30px 24px;background:#fff;color:#243448;text-align:center;font:16px Arial,sans-serif;box-shadow:0 18px 65px rgba(0,0,0,.25)}' +
      '#confirmacion-guardado::backdrop{background:rgba(0,0,0,.45)}' +
      '#confirmacion-guardado .guardado-icono{display:flex;align-items:center;justify-content:center;width:60px;height:60px;margin:0 auto 18px;border-radius:50%;background:#e6f5eb;color:#217346;font-size:36px}' +
      '#confirmacion-guardado h2{margin:0 0 24px;color:#243448;font-size:22px;font-weight:600;line-height:1.3}' +
      '#confirmacion-guardado button{display:inline-block;min-width:115px;min-height:42px;margin:0;padding:10px 24px;border:0;border-radius:7px;background:#780606;color:#fff;font:600 15px Arial,sans-serif;cursor:pointer}' +
      '#confirmacion-guardado button:hover{background:#590404}' +
      '#confirmacion-guardado button:focus-visible{outline:3px solid #c28080;outline-offset:3px}';
    document.head.appendChild(estilo);
    dialogo = document.createElement('dialog');
    dialogo.id = 'confirmacion-guardado';
    dialogo.setAttribute('aria-labelledby', 'titulo-confirmacion-guardado');
    var icono = document.createElement('span');
    icono.className = 'guardado-icono'; icono.textContent = '✓'; icono.setAttribute('aria-hidden', 'true');
    var titulo = document.createElement('h2');
    titulo.id = 'titulo-confirmacion-guardado'; titulo.textContent = 'Guardado con éxito';
    var aceptar = document.createElement('button');
    aceptar.type = 'button'; aceptar.textContent = 'Aceptar'; aceptar.autofocus = true;
    aceptar.addEventListener('click', function () { dialogo.close(); });
    dialogo.appendChild(icono); dialogo.appendChild(titulo); dialogo.appendChild(aceptar);
    document.body.appendChild(dialogo);
  }
  if (!dialogo.open) dialogo.showModal();
  dialogo.querySelector('button').focus();
}
