<footer class="unit-footer">
  <button type="button" aria-controls="unit-help" aria-haspopup="dialog">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 15v-3a9 9 0 0 1 18 0v5a4 4 0 0 1-4 4h-4M3 12h4v6H5a2 2 0 0 1-2-2zM21 12h-4v6h3"/></svg>
    Centro de ayuda
  </button>
  <button type="button" aria-controls="unit-agents" aria-haspopup="dialog">
    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="7" width="16" height="13" rx="3"/><path d="M12 3v4M1 12v4M23 12v4M8 16h8M9 11v1M15 11v1"/></svg>
    Centro de agentes
  </button>
</footer>
<dialog id="unit-help" aria-labelledby="unit-help-title">
  <form method="dialog"><h2 id="unit-help-title">Centro de ayuda</h2><button aria-label="Cerrar">×</button></form>
  <details open>
    <summary>Consultar un servicio</summary>
    <p>Abre Servicios integrales y elige un servicio habilitado para {{ $unit->name }}. En Catálogo puedes consultar todos los servicios de esta unidad.</p>
  </details>
  <details>
    <summary>Agendar una cita</summary>
    <p>Si la unidad tiene Consulta externa, elige ese servicio y pulsa Agendar cita. Busca al paciente, elige un consultorio y un horario disponible y confirma la cita.</p>
  </details>
  <details>
    <summary>Administrar la operación</summary>
    <p>En Operación puedes consultar las áreas y el equipamiento, organizar al personal y abrir el catálogo de la unidad.</p>
  </details>
</dialog>
<script>
  (() => {
    const menu = document.querySelector('.unit-operation-links');
    document.addEventListener('click', event => {
      if (!menu.contains(event.target)) menu.open = false;
    });
    menu.addEventListener('keydown', event => {
      if (event.key === 'Escape') {
        menu.open = false;
        menu.querySelector('summary').focus();
      }
    });
    document.querySelector('[aria-controls="unit-help"]').addEventListener('click', () => {
      document.getElementById('unit-help').showModal();
    });
  })();
</script>
