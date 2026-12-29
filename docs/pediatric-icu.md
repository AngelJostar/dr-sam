# UCI Pediátrica de Klini

## Acceso hospitalario

En **Superadministrador → Módulos → UCI Pediátrica** se abre el tablero en `/uci-pediatrica`. Desde **Administrar accesos** se asigna un usuario activo a un hospital activo con perfil **Consulta** u **Operación**. El superadministrador tiene acceso operativo a los hospitales y administra los permisos. Administración general tiene acceso de lectura. Desactivar el módulo o revocar un permiso impide usar las rutas correspondientes.

El selector superior cambia el hospital. Las áreas de trabajo leen los pacientes de Klini vinculados a la unidad, activos y con fecha de nacimiento que corresponde a una edad menor de 18 años. El alta crea un expediente compartido con la unidad. No se importan pacientes ni usuarios del archivo de referencia.

## Operación

Al entrar desde **Módulos Klini** se abre **Óxido nítrico**. El menú superior permite elegir **Nutrición parenteral**, **Óxido nítrico**, **Biomédica** o **Laboratorio**. Los enlaces anteriores con hospital y sin servicio abren Nutrición parenteral.

**Solicitudes** muestra el listado del hospital y servicio seleccionados. **Aprobaciones** reúne las solicitudes pendientes de autorización. **Ajustes** muestra las retenidas o con una propuesta abierta. **Seguimiento** permite revisar las solicitudes autorizadas, en preparación o en ruta. **Entregas** muestra las entregadas y **Historial** incluye también las canceladas y rechazadas. Al cambiar de pestaña se conservan la búsqueda, las fechas y el paciente.

En Óxido nítrico, Biomédica y Laboratorio, **Nueva solicitud** crea un registro interno con paciente, motivo y fecha programada. **Borrador local** guarda una versión privada para continuar después. Estos registros no se envían a proveedores ni a la central de mezclas. Las autorizaciones de Enfermería y Farmacia y las propuestas de ajuste de mezclas corresponden a Nutrición parenteral.

### Nutrición parenteral

1. Elige el hospital y abre **Nueva solicitud**. Selecciona el paciente o regístralo en **Nuevo paciente**.
2. Transcribe la prescripción, los componentes y las unidades. Indica tiempo en horas o velocidad en mL/h, la entrega al menos 210 minutos después de la captura y los datos del médico. Los campos no sugieren dosis.
3. **Guardar borrador** guarda una versión privada cifrada, restringida a la cuenta y el hospital. **Mis borradores** permite continuar. Si cambió el catálogo, se muestra la captura previa para volver a seleccionar los componentes.
4. **Registrar solicitud** genera un folio y la deja pendiente de Enfermería y Farmacia. Una segunda nutrición para la misma fecha y paciente o registro requiere confirmación. El hospital puede cancelar antes de la primera aprobación.
5. **Ver** abre el detalle, las autorizaciones, los cambios y la impresión. **Mensajes** y **Ajustes** abren las conversaciones de Klini. El contador de lectura es individual. Las exportaciones CSV y Excel aplican los filtros del listado.

La central, representada localmente por el superadministrador, puede proponer ajustes antes de las autorizaciones. Un usuario diferente con acceso operativo al hospital acepta o rechaza. Un rechazo mantiene el bloqueo. Para cambios de cantidades se conserva la versión anterior y la nueva, y se necesita la confirmación final de la central. Las cotizaciones autorizadas no permiten cambiar cantidades durante la conversión.

## Central de mezclas y límites

- En hospitales con código CBTA se utiliza el catálogo del hospital y la prevalidación de la central. El servicio de integración existente requiere las dos autorizaciones y vuelve a prevalidar antes de enviar. Si la central no devuelve un catálogo utilizable, la captura local sólo genera borradores. **Borrador local** abre la captura directamente sin consultar la central.
- Sin código CBTA, el registro es interno en Klini. No se asigna automáticamente un proveedor. Las conversaciones y decisiones locales no equivalen a una confirmación del sistema externo.
- Las revisiones de los agentes son operativas. No hay evaluación clínica automática contra manuales, conversión clínica de cantidades por kg ni cálculo de dosis. La comprobación aritmética de volumen incluye sólo los componentes capturados en mL. La prevalidación externa no acredita la idoneidad de la fórmula.
- Antes de uso asistencial, el equipo responsable debe validar el catálogo pediátrico habilitado, sus unidades, los redondeos, los campos de tiempo y velocidad, la recepción y el seguimiento en una central de pruebas. La integración automatizada usa respuestas simuladas y no envía órdenes reales.

## Cotizaciones y herramientas

**Cotizaciones** permite generar una petición con el mismo formulario, adjuntar documentos privados, registrar un importe como superadministrador, imprimir o guardar en PDF desde el navegador, autorizar o rechazar y convertir una vez a solicitud. La cantidad cotizada se conserva en centavos.

**Herramientas** incluye reportes, bitácora de ajustes, conciliación de entregas cotizadas, comprobantes de facturación y reportes de pago. La conciliación se inicia seleccionando entregas elegibles en Reportes. Los importes se obtienen de las cotizaciones. Los pagos se documentan y revisan internamente. No se ejecutan cargos bancarios ni se timbran comprobantes fiscales.

**Centro de agentes** ofrece verificaciones manuales de autorizaciones, calidad del registro y seguimiento de entregas. Cada ejecución queda vinculada al hospital.

## Componentes y verificación

Las rutas autenticadas están en `routes/pediatric-*.php`. Los controladores, servicios y vistas se encuentran en `app/Http/Controllers/PediatricIcu`, `app/Services/PediatricIcu` y `resources/views/pediatric-icu`. El módulo comparte la hoja de estilos del Centro oncológico y añade `public/css/pediatric-icu.css` y `public/js/pediatric-icu.js`.

Las migraciones aditivas del módulo van de `2026_12_17_090000` a `2026_12_17_090600`. La exportación de libros requiere la extensión PHP ZipArchive. Las pruebas se ejecutan con PHP 8.3 y la conexión de pruebas de Laravel mediante `php artisan test --filter=PediatricIcu`.
