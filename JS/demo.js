document.addEventListener('DOMContentLoaded', function () {
  if (/\/(Dotacion|NuevaDotacion|Verdotacion|editarDotacion|ComprobantePeriodo|TallasExistencias|EquivalenciasBodega)\.php$/.test(location.pathname)) {
    const badge = document.createElement('div');
    badge.textContent = 'Ambiente local de pruebas';
    badge.style.cssText = 'position:fixed;bottom:8px;right:12px;background:#fff6d9;color:#66521b;border:1px solid #deca85;border-radius:4px;padding:5px 10px;font:12px Arial;z-index:9999';
    badge.className = 'local-test-badge';
    const style = document.createElement('style');
    style.textContent = '@media print{.local-test-badge{display:none!important}}';
    document.head.appendChild(style);
    document.body.appendChild(badge);
    return;
  }
  const banner = document.createElement('div');
  banner.textContent = 'DEMOSTRACION | Datos ficticios | Guardar, eliminar y subir archivos estan deshabilitados. No ingrese datos personales.';
  banner.style.cssText = 'position:fixed;bottom:0;left:0;right:0;z-index:99999;background:#fff1cf;color:#543900;padding:10px 16px;font:13px Arial;text-align:center;border-top:1px solid #dabd79';
  document.body.appendChild(banner);
  document.body.style.paddingBottom = '52px';
  if (location.pathname.endsWith('/login.php')) {
    const subtitle = document.querySelector('.form-subtitulo');
    if (subtitle) subtitle.textContent = 'Acceso de demostracion: codigo DEMO y contrasena DEMO. No use credenciales reales.';
    document.getElementById('username').value = 'DEMO';
    document.getElementById('password').value = 'DEMO';
  }
});
