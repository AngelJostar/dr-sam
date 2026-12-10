# Centro oncológico

Módulo nativo de Laravel integrado desde `Klini_Centro_Oncologico_Codigo.zip`. Entrada: `/centro-oncologico`. El superadministrador lo encuentra en el menú lateral y en Módulos; las cuentas autorizadas lo encuentran en Cambiar módulo.

## Accesos

`/superadmin/centro-oncologico/accesos` permite asignar cuentas existentes, cambiar Consulta/Operación y revocar acceso. Solo un superadministrador activo administra estas autorizaciones. No se cambia el rol, contraseña ni el módulo principal de la cuenta. La autorización se verifica en el servidor para cada lectura y escritura; una cuenta inactiva, una autorización revocada o un módulo deshabilitado impiden entrar.

Consulta permite visualizar la red de demostración. Operación añade edición de agenda, horarios, bloqueos, catálogo y precios para las tres sucursales. No hay permisos parciales por sucursal en esta integración. Los perfiles ficticios y su editor de localStorage del ZIP se reemplazaron por accesos reales de Klini.

Administración General conserva su permiso existente de consulta de todos los módulos. Para editar en Centro oncológico necesita una asignación de Operación. El superadministrador conserva administración completa.

## Datos y persistencia

Por solicitud del usuario se conservan los datos demostrativos del ZIP (8 de diciembre de 2026, Del Valle, Roma y Satélite). Pacientes, aseguradoras, documentos, facturación y comisiones son ejemplos; no están vinculados a expedientes clínicos, facturación ni pagos reales. La pantalla lo identifica como demostración.

Los cambios editables se guardan en `oncology_records` y se comparten entre usuarios autorizados. Cada registro tiene una versión; un guardado basado en una versión anterior devuelve 409 sin sobrescribir datos. El cliente espera la respuesta antes de confirmar. El servidor valida los productos, importes, fechas, sillones y superposiciones de pacientes y agenda. No se reutilizan datos locales de otra instalación del prototipo.

Migración: `2026_12_10_120000_create_oncology_module_tables.php`. Crea únicamente tablas de accesos y registros. Las modificaciones y autorizaciones quedan registradas en `audit_logs` sin copiar expedientes al log.

## Verificación

`php artisan test --filter=OncologyModuleTest` verifica navegación, permisos, revocación, cuenta/módulo inactivos, persistencia compartida, concurrencia y validaciones. `node --test tests/Frontend/OncologyStorage.test.mjs` verifica confirmación y errores de guardado del cliente.

Resultado de integración (10 de diciembre de 2026): migración aplicada y cachés de Laravel limpiadas. Pasaron 19 pruebas PHP de Centro oncológico, accesos de demostración y rutas nativas (228 aserciones), además de 4 pruebas JavaScript. La suite completa detectó una incompatibilidad de consulta de Administración General que fue corregida y verificada en esa ejecución enfocada. Quedan tres fallas fuera del módulo: aprobación de borradores en `DoctorOfficeTest`, pantalla esperada del portal y consulta de agenda en `DoctorPortalTest`. La suite completa no se considera aprobada. La revisión visual en Edge quedó pendiente por falta de disponibilidad del navegador para automatización.

## Archivos de integración

- Registro y navegación: `config/drsam.php`, `routes/web.php`, `resources/views/superadmin/_sidebar.blade.php`, `app/Services/Platform/DashboardRegistry.php`.
- Servidor: `app/Http/Controllers/Oncology/OncologyController.php`, `app/Services/Oncology/OncologyAccessService.php`, `app/Services/Oncology/OncologyRecordValidator.php`, `app/Models/OncologyAccess.php`, `app/Models/OncologyRecord.php` y la migración indicada arriba.
- Pantallas: `resources/views/oncology/index.blade.php`, `resources/views/oncology/access.blade.php`, `public/css/oncology-center.css`, `public/css/oncology-access.css`, `public/js/oncology-center.js`, `public/js/oncology-storage.js`, `public/images/oncology-klini.png`.
- Pruebas: `tests/Feature/OncologyModuleTest.php`, `tests/Frontend/OncologyStorage.test.mjs`.
