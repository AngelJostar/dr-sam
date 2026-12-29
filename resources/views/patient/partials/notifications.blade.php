<dialog id="patient-notifications" aria-labelledby="patient-notifications-title" data-url="{{ route('patient.notifications.index') }}">
  <header>
    <h2 id="patient-notifications-title">Notificaciones</h2>
    <button type="button" data-close aria-label="Cerrar notificaciones" autofocus>
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
    </button>
  </header>
  <div class="notice-content">
    <p role="status"></p>
    <button type="button" data-retry hidden>Reintentar</button>
    <ul aria-label="Avisos recientes"></ul>
  </div>
  <svg width="0" height="0" aria-hidden="true">
    <defs>
      <symbol id="notice-appointment" viewBox="0 0 24 24">
        <rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 10h18m-13 5 3 3 5-5"/>
      </symbol>
      <symbol id="notice-order" viewBox="0 0 24 24">
        <path d="m12 2 9 5v10l-9 5-9-5V7l9-5Zm0 10v10M3 7l9 5 9-5M8 4.3l9 5v4"/>
      </symbol>
      <symbol id="notice-surgery" viewBox="0 0 24 24">
        <rect x="3" y="3" width="18" height="18" rx="5"/><path d="M12 7v10M7 12h10"/>
      </symbol>
      <symbol id="notice-wallet" viewBox="0 0 24 24">
        <path d="M20 10V8a2 2 0 0 0-2-2H5a2 2 0 0 1 0-4h12M3 4v14a2 2 0 0 0 2 2h13a2 2 0 0 0 2-2v-2"/><path d="M21 10h-5a3 3 0 0 0 0 6h5zM16 13h.2"/>
      </symbol>
    </defs>
  </svg>
  <template>
    <li>
      <details>
        <summary>
          <span class="notice-symbol"><svg aria-hidden="true"><use/></svg></span>
          <span><strong></strong><time></time></span>
          <svg class="notice-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
        </summary>
        <p></p>
      </details>
    </li>
  </template>
</dialog>
