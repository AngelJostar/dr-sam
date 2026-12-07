<?php

return [
    'profiles' => [
        'administrative' => ['label' => 'Asistente administrativo', 'permissions' => ['agenda.view', 'agenda.create', 'agenda.edit', 'agenda.cancel', 'patients.view', 'patients.create', 'patients.edit', 'services.view']],
        'accounting' => ['label' => 'Contabilidad', 'permissions' => ['accounting.view', 'accounting.export']],
        'intern' => ['label' => 'Pasante médico', 'permissions' => ['agenda.view', 'patients.view', 'clinical.view', 'clinical.prepare', 'prescriptions.view', 'prescriptions.prepare', 'services.view', 'services.prepare']],
        'medical_assistant' => ['label' => 'Asistente médico', 'permissions' => ['agenda.view', 'patients.view', 'clinical.view', 'clinical.prepare', 'services.view', 'services.prepare']],
    ],
    'modules' => [
        'agenda' => ['label' => 'Agenda', 'actions' => ['view', 'create', 'edit', 'cancel', 'export']],
        'patients' => ['label' => 'Datos administrativos de pacientes', 'actions' => ['view', 'create', 'edit', 'export']],
        'clinical' => ['label' => 'Consultas y expedientes', 'actions' => ['view', 'prepare', 'download', 'export']],
        'prescriptions' => ['label' => 'Recetas', 'actions' => ['view', 'prepare', 'send', 'download', 'export']],
        'services' => ['label' => 'Servicios integrales', 'actions' => ['view', 'prepare', 'send', 'download', 'export']],
        'accounting' => ['label' => 'Contabilidad', 'actions' => ['view', 'export']],
        'availability' => ['label' => 'Disponibilidad y bloqueos', 'actions' => ['view', 'create', 'cancel']],
    ],
    'actions' => ['view' => 'Consultar', 'create' => 'Crear', 'edit' => 'Editar', 'cancel' => 'Cancelar', 'download' => 'Descargar', 'export' => 'Exportar', 'prepare' => 'Preparar borrador', 'send' => 'Enviar aprobado'],
];
