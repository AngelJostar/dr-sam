<?php

use App\Services\Institution\NetworkReports;
use App\Services\Institution\OperationsReports;

return [
    // Informes de solo lectura. Las plantillas editables no definen métodos ejecutables.
    'reports' => [
        'units' => [
            'handler' => NetworkReports::class, 'label' => 'Hospitales', 'name' => 'Red de hospitales',
            'description' => 'Detecta registros incompletos y CLUES repetidas.',
            'scope' => 'Revisa la CLUES, la entidad, el municipio, el nivel de atención y la tipología de cada hospital. Prioriza los registros con más datos por revisar.',
        ],
        'capacity' => [
            'handler' => NetworkReports::class, 'label' => 'Capacidad', 'name' => 'Capacidad instalada',
            'description' => 'Compara camas y áreas de atención por hospital.',
            'scope' => 'Suma las camas registradas y distingue las áreas activas del total de áreas. La capacidad registrada puede diferir de la disponibilidad actual.',
        ],
        'services' => [
            'handler' => NetworkReports::class, 'label' => 'Servicios', 'name' => 'Servicios integrales',
            'description' => 'Identifica hospitales sin servicios habilitados.',
            'scope' => 'Cruza los hospitales activos con sus servicios activos y las fechas de sus asignaciones. Muestra primero los hospitales con menos servicios vigentes.',
        ],
        'contracts' => [
            'handler' => NetworkReports::class, 'label' => 'Contratos', 'name' => 'Vigencia de contratos',
            'description' => 'Anticipa vencimientos en los próximos 30 días.',
            'scope' => 'Revisa las fechas de fin de los contratos activos y señala los vencidos, los que vencen en 30 días o menos y los que aún no tienen fecha de fin.',
        ],
        'maintenance' => [
            'handler' => NetworkReports::class, 'label' => 'Mantenimiento', 'name' => 'Mantenimiento',
            'description' => 'Localiza áreas en mantenimiento y solicitudes abiertas.',
            'scope' => 'Agrupa los hospitales y áreas en mantenimiento junto con sus solicitudes de servicio pendientes. Identifica las que superaron la fecha requerida.',
        ],
        'medications' => [
            'handler' => OperationsReports::class, 'label' => 'Medicamentos', 'name' => 'Catálogo de medicamentos',
            'description' => 'Compara los medicamentos habilitados por hospital.',
            'scope' => 'Contrasta las claves activas del catálogo institucional con las desactivaciones de cada hospital. El informe muestra la configuración del catálogo, sin estimar existencias.',
        ],
        'doctors' => [
            'handler' => OperationsReports::class, 'label' => 'Médicos', 'name' => 'Cobertura médica',
            'description' => 'Revisa adscripciones activas y pendientes.',
            'scope' => 'Cuenta las adscripciones médicas por hospital y destaca los hospitales sin personal médico activo registrado.',
        ],
        'specialties' => [
            'handler' => OperationsReports::class, 'label' => 'Especialidades', 'name' => 'Especialidades',
            'description' => 'Identifica especialidades sin médicos asociados.',
            'scope' => 'Compara los nombres de las especialidades activas con las de los médicos activos. Las diferencias de nomenclatura pueden afectar las coincidencias.',
        ],
        'requests' => [
            'handler' => OperationsReports::class, 'label' => 'Proveedores', 'name' => 'Solicitudes a proveedores',
            'description' => 'Distingue entregas pendientes, vencidas y recibidas.',
            'scope' => 'Revisa el estado y la fecha requerida de las solicitudes a proveedores. Ordena los hospitales por cantidad de entregas vencidas y pendientes.',
        ],
        'appointments' => [
            'handler' => OperationsReports::class, 'label' => 'Agenda', 'name' => 'Agenda de citas',
            'description' => 'Consulta citas por confirmar y cancelaciones.',
            'scope' => 'Agrupa las citas de toda la red por fecha y hospital, empezando por las próximas. Los resultados incluyen únicamente conteos, sin nombres de pacientes.',
        ],
    ],
    'sources' => [
        'units' => 'Unidades adscritas', 'subunits' => 'Subunidades', 'capacity' => 'Camas y capacidad',
        'services' => 'Servicios institucionales', 'contracts' => 'Servicios contratados',
        'medications' => 'Catálogo de medicamentos', 'inventory' => 'Inventarios por unidad',
        'requests' => 'Solicitudes de las unidades', 'suppliers' => 'Proveedores',
        'doctors' => 'Médicos adscritos', 'specialties' => 'Especialidades', 'staff' => 'Personal y turnos',
        'schedules' => 'Programación', 'accounts' => 'Cuentas por unidad', 'payments' => 'Pagos y facturas',
        'insurers' => 'Convenios y aseguradoras', 'authorizations' => 'Autorizaciones',
        'equipment' => 'Equipos e infraestructura', 'maintenance' => 'Mantenimientos',
        'validations' => 'Reglas de validación', 'reports' => 'Reportes de las unidades', 'audit' => 'Historial de cambios',
    ],
    'agents' => [
        'units' => [
            'name' => 'Red de unidades',
            'objective' => 'Supervisar el catálogo, los datos administrativos y el estado de las unidades adscritas a la institución.',
            'instructions' => "1. Revisa únicamente las unidades adscritas a esta institución y registra la fecha de consulta.\n2. Verifica CLUES, ubicación, nivel de atención, tipología y responsable; señala campos faltantes y posibles duplicados.\n3. Distingue unidades activas, inactivas, suspendidas y en mantenimiento según el catálogo.\n4. Agrupa pendientes por entidad, municipio, unidad y responsable institucional.\n5. Propón correcciones para revisión humana sin modificar unidades ni sus accesos.",
            'sources' => ['units', 'reports', 'audit'],
            'response_format' => 'Tablero de seguimiento de la red institucional',
            'report_columns' => 'Unidad · CLUES · Entidad · Nivel · Hallazgo · Responsable · Estado',
        ],
        'capacity' => [
            'name' => 'Subunidades y capacidad',
            'objective' => 'Consolidar subunidades, camas y capacidad disponible por unidad e identificar discrepancias de registro.',
            'instructions' => "1. Consulta subunidades, áreas operativas y capacidad registrada de las unidades adscritas.\n2. Distingue capacidad instalada, disponible y ocupada solo cuando existan datos que la respalden.\n3. Identifica duplicidades, áreas sin responsable y diferencias entre catálogos y reportes de ocupación.\n4. Compara unidades del mismo nivel de atención e indica la fecha de actualización y los datos no disponibles.\n5. Presenta necesidades de revisión sin asignar camas, ordenar traslados ni alterar la capacidad registrada.",
            'sources' => ['units', 'subunits', 'capacity', 'reports'],
            'response_format' => 'Resumen institucional de capacidad por unidad',
            'report_columns' => 'Unidad · Subunidad · Capacidad instalada · Disponibilidad · Fecha · Discrepancia · Responsable',
        ],
        'services' => [
            'name' => 'Servicios institucionales',
            'objective' => 'Revisar servicios contratados, cobertura y solicitudes pendientes en la red de unidades.',
            'instructions' => "1. Relaciona cada servicio institucional con sus contratos y unidades adscritas.\n2. Revisa vigencia, estado, alcance y responsables registrados.\n3. Señala servicios sin cobertura documentada, contratos próximos a vencer y solicitudes pendientes.\n4. Agrupa los hallazgos por servicio y unidad, citando el contrato o solicitud de origen.\n5. Propón seguimiento a la coordinación institucional sin contratar servicios ni modificar las asignaciones.",
            'sources' => ['services', 'contracts', 'units', 'requests'],
            'response_format' => 'Matriz de cobertura y pendientes de servicios',
            'report_columns' => 'Servicio · Unidad · Contrato · Vigencia · Cobertura · Pendiente · Responsable',
        ],
        'medications' => [
            'name' => 'Medicamentos y abasto',
            'objective' => 'Relacionar el catálogo institucional con existencias, caducidades y necesidades de abasto de las unidades.',
            'instructions' => "1. Usa la clave y presentación del catálogo institucional para homologar los productos reportados por las unidades.\n2. Revisa existencias, lotes y caducidades disponibles e indica la fecha de cada inventario.\n3. Compara existencias con mínimos configurados; marca como no disponible cualquier dato ausente.\n4. Agrupa faltantes, excedentes y lotes próximos a caducar por unidad y producto sin mezclar presentaciones.\n5. Presenta propuestas de revisión de abasto sin ajustar inventarios, ordenar compras ni autorizar redistribuciones.",
            'sources' => ['medications', 'inventory', 'units', 'requests'],
            'response_format' => 'Reporte institucional de necesidades de abasto',
            'report_columns' => 'Unidad · Clave · Producto · Presentación · Existencia · Caducidad · Necesidad · Responsable',
        ],
        'doctors' => [
            'name' => 'Médicos y cobertura',
            'objective' => 'Revisar adscripciones, especialidades y cobertura de profesionales en las unidades de la institución.',
            'instructions' => "1. Consulta médicos adscritos, especialidades y horarios registrados por unidad.\n2. Señala adscripciones incompletas, posibles duplicados y horarios superpuestos entre unidades.\n3. Distingue cobertura confirmada de turnos o disponibilidades pendientes de validar.\n4. Resume necesidades por unidad, servicio y coordinación responsable, usando solo la información necesaria.\n5. Propón revisión de cobertura sin reasignar personal, modificar permisos ni tomar decisiones laborales o clínicas.",
            'sources' => ['doctors', 'specialties', 'staff', 'schedules', 'units'],
            'response_format' => 'Matriz institucional de cobertura profesional',
            'report_columns' => 'Unidad · Servicio · Especialidad · Profesional · Turno · Pendiente · Responsable',
        ],
        'specialties' => [
            'name' => 'Especialidades',
            'objective' => 'Homologar el catálogo de especialidades y detectar brechas de cobertura documentadas en la red.',
            'instructions' => "1. Revisa las especialidades del catálogo institucional y su relación con médicos y servicios de cada unidad.\n2. Identifica denominaciones duplicadas, especialidades inactivas y adscripciones sin correspondencia.\n3. Contrasta cobertura registrada por nivel de atención sin inferir disponibilidad no documentada.\n4. Presenta brechas y datos por confirmar con la unidad y el responsable correspondiente.\n5. Sugiere ajustes para revisión institucional sin crear, activar o eliminar especialidades automáticamente.",
            'sources' => ['specialties', 'doctors', 'services', 'units'],
            'response_format' => 'Reporte de catálogo y cobertura de especialidades',
            'report_columns' => 'Especialidad · Unidad · Nivel · Cobertura registrada · Hallazgo · Responsable',
        ],
        'purchases' => [
            'name' => 'Compras y proveedores',
            'objective' => 'Consolidar solicitudes de las unidades y comparar condiciones, entregas y pendientes de proveedores.',
            'instructions' => "1. Reúne las solicitudes de las unidades adscritas, cotizaciones y entregas disponibles.\n2. Agrupa necesidades equivalentes conservando unidad solicitante, cantidad y presentación.\n3. Compara precios, moneda, plazos y condiciones con documentos de respaldo.\n4. Señala solicitudes duplicadas, cotizaciones incompletas y entregas vencidas por proveedor y unidad.\n5. Presenta opciones para autorización institucional sin realizar compras, contratar ni enviar mensajes.",
            'sources' => ['requests', 'suppliers', 'contracts', 'inventory', 'units'],
            'response_format' => 'Comparativo institucional de solicitudes y proveedores',
            'report_columns' => 'Unidad · Solicitud · Proveedor · Cantidad · Importe · Plazo · Entrega · Pendiente',
        ],
        'accounts' => [
            'name' => 'Cuentas y cobranza',
            'objective' => 'Consolidar cargos, pagos y saldos por unidad para dar seguimiento a diferencias y cuentas pendientes.',
            'instructions' => "1. Consulta las cuentas y movimientos disponibles de las unidades adscritas manteniendo su unidad de origen.\n2. Separa datos de demostración de registros operativos y no los sumes en el mismo total.\n3. Concilia cargos, pagos y saldos por moneda y periodo; identifica posibles duplicados y comprobantes faltantes.\n4. Presenta totales por unidad y pendientes con folio, fecha y responsable.\n5. Propón seguimiento administrativo sin registrar cobros, emitir facturas ni ejecutar movimientos financieros.",
            'sources' => ['accounts', 'payments', 'units', 'reports'],
            'response_format' => 'Conciliación institucional por unidad y periodo',
            'report_columns' => 'Unidad · Cuenta · Periodo · Moneda · Cargos · Pagos · Saldo · Diferencia · Responsable',
        ],
        'insurers' => [
            'name' => 'Convenios y aseguradoras',
            'objective' => 'Supervisar convenios, vigencias y autorizaciones pendientes de las unidades de la institución.',
            'instructions' => "1. Relaciona convenios y aseguradoras con las unidades incluidas en su alcance registrado.\n2. Revisa vigencias, documentos pendientes y solicitudes de autorización disponibles.\n3. Distingue importes solicitados de autorizados e identifica respuestas pendientes por unidad.\n4. Resume trámites por folio, convenio y responsable evitando datos personales innecesarios.\n5. Presenta seguimiento para revisión sin decidir cobertura, autorizar solicitudes ni contactar aseguradoras.",
            'sources' => ['insurers', 'authorizations', 'accounts', 'units'],
            'response_format' => 'Seguimiento institucional de convenios y autorizaciones',
            'report_columns' => 'Unidad · Convenio · Aseguradora · Folio · Vigencia · Pendiente · Estado · Responsable',
        ],
        'maintenance' => [
            'name' => 'Mantenimiento e infraestructura',
            'objective' => 'Dar seguimiento institucional a equipos, servicios y mantenimientos de las unidades adscritas.',
            'instructions' => "1. Revisa los equipos, la infraestructura y los servicios programados de cada unidad adscrita.\n2. Detecta mantenimientos vencidos o próximos a vencer y relaciona unidad, equipo, proveedor y responsable.\n3. Verifica que los servicios realizados cuenten con reporte y evidencia registrados.\n4. Consolida pendientes según la prioridad documentada y distingue incidencias sin prioridad definida.\n5. Propón seguimiento o reprogramación para autorización institucional sin cerrar órdenes ni modificar contratos.",
            'sources' => ['units', 'equipment', 'maintenance', 'schedules', 'suppliers', 'reports'],
            'response_format' => 'Tabla institucional de mantenimientos por prioridad',
            'report_columns' => 'Unidad · Servicio · Equipo · Responsable · Fecha · Prioridad · Evidencia · Estado',
        ],
        'validations' => [
            'name' => 'Validaciones institucionales',
            'objective' => 'Comparar reglas de visto bueno y autorización de las unidades e identificar configuraciones pendientes.',
            'instructions' => "1. Consulta las reglas definidas por cada unidad para sus áreas, productos y servicios.\n2. Identifica responsables de visto bueno y autorización sin sustituir las reglas locales por supuestos.\n3. Distingue reglas activas, borradores e inactivas y señala configuraciones incompletas.\n4. Presenta diferencias entre unidades con su contexto y responsable para revisión institucional.\n5. Mantén la revisión informativa: las reglas solo se configuran y consultan; no bloquees envíos ni autorices solicitudes.",
            'sources' => ['validations', 'units', 'subunits', 'requests', 'authorizations'],
            'response_format' => 'Matriz institucional de requisitos y configuraciones',
            'report_columns' => 'Unidad · Área solicitante · Servicio / producto · Visto bueno · Autorización · Estado · Pendiente',
        ],
        'quality' => [
            'name' => 'Calidad y trazabilidad',
            'objective' => 'Consolidar hallazgos y evidencias de las unidades para seguimiento y mejora de los registros institucionales.',
            'instructions' => "1. Revisa registros y cambios disponibles dentro de esta institución y sus unidades adscritas.\n2. Detecta información faltante, inconsistencias y evidencias sin referencia verificable.\n3. Relaciona cada hallazgo con unidad, registro, fecha y fuente, sin inferir datos ausentes.\n4. Agrupa pendientes por responsable y periodo, distinguiendo datos de demostración y operativos.\n5. Presenta un reporte para revisión institucional sin modificar evidencias ni emitir conclusiones clínicas.",
            'sources' => ['audit', 'reports', 'units', 'requests'],
            'response_format' => 'Reporte institucional de hallazgos y evidencias',
            'report_columns' => 'Unidad · Registro · Hallazgo · Evidencia · Fecha · Responsable · Estado',
        ],
    ],
];
