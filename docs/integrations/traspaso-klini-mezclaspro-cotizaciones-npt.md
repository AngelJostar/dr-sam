# Traspaso para Claude: cotizaciones NPT entre Klini y MezclasPro

## Objetivo y alcance

Klini (Dr. Sam) permite al hospital operar desde **UCI Pediátrica** sin abrir MezclasPro para capturar. MezclasPro es la fuente del catálogo, la lista comercial y el cálculo de precios. Los hospitales se relacionan mediante el vínculo NPT existente; no se deben cambiar vínculos, tokens ni datos operativos para probar este trabajo. Se mantiene la separación entre **cotización**, **autorización** y **pedido/preparación**.

- Klini: `C:\laragon\www\dr-sam-laravel`, rama `API`, Laravel 12. Puerto habitual en esta integración: `8080`.
- MezclasPro / CBTA: `C:\laragon\www\cbta_app`, rama `API`, Laravel 10. Puerto habitual: `8000`.
- Ambos repositorios tienen cambios locales de varias tareas y archivos nuevos sin seguimiento. No asumir que este trabajo está publicado ni hacer `reset`, `migrate:fresh`, `db:wipe` o limpieza masiva. Leer `AGENTS.md` de Klini y revisar `git status` en ambos. No copiar `.env`, credenciales, datos de pacientes, logs ni cachés de pruebas.

## Última petición funcional

> Completa el formulario de cotizaciones NPT en Klini igual que en MezclasPro: captura de receta, selección de presentaciones, desglose con precios del backend y vista previa. Precarga los datos del paciente y pruébalo sin generar pedidos.

En el formulario anterior de Klini se elegía una presentación comercial desde el inicio y el segundo paso era solo un resumen. Las capturas del usuario muestran que MezclasPro distingue receta de desglose comercial; el código original confirma un paso adicional de vista previa antes de guardar. La referencia es `cbta_app/resources/views/admin/solicitudes/quotations/_commercial-modal.blade.php` y su JS, `cbta_app/resources/js/quotation-commercial.js`.

## Qué quedó implementado localmente

1. **Receta:** medicamentos genéricos del catálogo comercial con buscador desplegable (como en MezclasPro), cantidad indicada en mL y grupos de mezclas. Se pueden agregar y quitar renglones y mezclas. No se crea nada en este paso.
2. **Presentaciones:** igual que en MezclasPro, la receta es solo un resumen y las presentaciones se **buscan y agregan** de todo el catálogo (nombre, marca, presentación y precio), cada una con su propia cantidad; puede haber varias del mismo medicamento. El buscador solo ofrece presentaciones de los medicamentos de la receta **de esa mezcla** (en MezclasPro, si el nombre de la receta no coincide con el catálogo, se ofrece todo el catálogo); la API de Klini además rechaza una presentación que no corresponda a la receta. El contrato Klini → MezclasPro lleva `mixtures[].recipe[]` (`medicine`, `volume_ml`) e `items[]` (`product_id`, `presentation_id`, `quantity`) por separado; ya no existe `volume_ml` dentro de cada item, así que **ambos repositorios deben desplegarse juntos**. No hay precio unitario editable: Klini no modifica la tarifa. Se distingue cobro por mL o por frasco; el precio, el importe por línea, los cargos por mezcla y los totales vienen del motor nativo de MezclasPro. Klini no modifica la tarifa. Se puede escoger un paciente del hospital; Klini precarga los datos disponibles (nombre, apellidos e ID de plataforma), sin inventar apellidos separados. Desde **Pacientes → + Cotizar NPT** se abre con ese paciente seleccionado. Paciente y observaciones se guardan en Klini y **también viajan a MezclasPro al enviar** (no en la vista previa), para que la solicitud se vea igual que una capturada allá: Klini manda nombre, apellidos tal como los tiene (sin separarlos) e ID de plataforma tomados del registro del hospital, nunca del navegador, y las observaciones. MezclasPro los guarda en `patient_name`, `observations` y el detalle clínico. El `patient_id` interno de Klini no sale. Al enviar también se notifica a Ventas y al laboratorio igual que en la captura local (`HospitalQuotationRequestNotifier`).
3. **Vista previa:** conceptos, cargos, subtotal, IVA y total en MXN antes de confirmar. El backend devuelve una revisión de precios y recalcula al enviar; si cambiaron la tarifa o las partidas se pide volver a revisar. Se puede regresar sin perder la captura. El identificador de envío se conserva ante reintentos para evitar duplicados.
4. **Envío:** equivale a "Generar cotización" en MezclasPro. `POST /npt-quotes/commercial` crea una cotización **enviada** (`RequestQuotation`, folio `COT-…`) que aparece directo en **Solicitudes → Cotización**, sin esperar a que Ventas registre un importe. El importe es el total calculado con la lista del hospital y se devuelve en la misma respuesta (`total_cents`, `quotation_folio`); Klini lo guarda al crear, así que ya puede decidirse ahí. Se conserva además la `HospitalQuotationRequest` (folio `SC-…`, vínculo e idempotencia) enlazada a esa cotización. Los avisos a vendedor, hospital y laboratorio salen del flujo normal de cotizaciones. **Solo Prodifem autoriza, desde el listado de Cotizaciones de MezclasPro; Klini no autoriza ni rechaza estas cotizaciones.** En Klini el detalle indica "Pendiente de autorización en MezclasPro" y no muestra Autorizar ni Rechazar; el servidor también rechaza cualquier intento de decidir. `GET /npt-quotes/{id}` devuelve `authorization.status` (`pending` o `authorized`) y `quotation_folio`, y `cbta:sync-npt-quotes` (cada minuto) marca la cotización "Autorizada" en Klini cuando Prodifem la autoriza (se muestra como "Prodifem, desde MezclasPro"); esa sincronización también aprende el folio `COT-…` de cotizaciones convertidas después de enviarse. Las cotizaciones del flujo anterior, sin cotización generada en MezclasPro, se siguen decidiendo en Klini. El listado de cotizaciones de Klini se actualiza solo cada 4 s, igual que Preparación (`/cotizaciones/estado` devuelve filas, paginación y total, y reutiliza `pediatric-icu-board-refresh.js`); se pausa con un diálogo abierto, con la pestaña oculta o mientras el foco está en una fila. El **detalle** de una cotización no se refresca solo: muestra el estado al abrirlo o recargarlo. El envío no autoriza, no crea pedidos y no reserva inventario. Las solicitudes creadas **antes** de este cambio (por ejemplo `SC-000004`) siguen como solicitudes pendientes de importe. Se conservó el flujo y endpoints de cotizaciones anteriores. La ampliación no introduce migraciones nuevas; sí depende de las migraciones de integración previas que ya usa el módulo.

### Archivos clave

| Repo | Archivos | Responsabilidad |
|---|---|---|
| Klini | `resources/views/pediatric-icu/partials/quote-form.blade.php` (formulario), `resources/views/pediatric-icu/quotes.blade.php` (modal sobre el listado), `public/js/pediatric-icu-quote.js`, `public/css/pediatric-icu-quote.css` | Navegación, captura, desglose y vista previa. El formulario se abre en un **modal sobre el listado de cotizaciones**, como en MezclasPro; `/cotizaciones/nueva` (también desde Pacientes → + Cotizar NPT) muestra el listado con el modal abierto. |
| Klini | `routes/pediatric-quotes.php`, `app/Http/Controllers/PediatricIcu/QuotesController.php`, `app/Services/PediatricIcu/CommercialNutritionQuote.php`, `app/Services/Integrations/Cbta/CbtaCatalogClient.php` | Permiso por hospital, validación, llamada remota y persistencia. |
| Klini | `resources/views/pediatric-icu/patients.blade.php`, `resources/views/pediatric-icu/quotes-show.blade.php`, `app/Models/PediatricIcuQuote.php`, `app/Http/Controllers/PediatricIcu/OrderController.php`, `app/Services/PediatricIcu/SubmitNutrition.php` | Acceso precargado desde paciente, estimación en detalle y protección de conversiones: solo una mezcla identificada y en mL puede convertirse directamente. La prueba no convierte nada. |
| MezclasPro | `routes/api.php`, `app/Http/Controllers/Api/Internal/KliniNptQuoteController.php`, `app/Services/RequestQuotationCaptureService.php` | `GET /api/internal/v1/npt-quotes/commercial/catalog`, `POST .../commercial/preview`, `POST .../commercial`. Reutilizan el motor comercial y exigen el vínculo NPT autorizado para el hospital. |
| MezclasPro | `resources/views/admin/solicitudes/quotations/hospital-requests.blade.php` | Muestra la estimación junto a la captura del importe definitivo. |

## Verificaciones realizadas y pendientes reales

- **Klini:** 38 pruebas enfocadas pasaron (747 aserciones), incluida `CbtaNptInvitationPeerTest`. Esa prueba invoca las rutas reales de ambos backends mediante un subproceso de MezclasPro y SQLite en memoria, no el servidor local con datos operativos. La cotización ficticia regresó como **`SC-000003`** en esa prueba; el folio no existe necesariamente fuera del subproceso. Confirmó cero pedidos nuevos en ambos sistemas.
- **MezclasPro:** pasaron 4 pruebas enfocadas (65 aserciones) de vínculo y cotización comercial. Cubren tarifas por mL y frasco, costos por mezcla, rechazo con tarifa cambiada, idempotencia y que no se añade ninguna solicitud operativa.
- **Interfaz:** `tests/Frontend/PediatricIcuQuote.test.mjs` pasó con jsdom, incluyendo selección de presentación, precarga local, navegación a vista previa y control de error. No sustituye una revisión visual en navegador con las dos apps levantadas.
- **Suite global de Klini en SQLite:** el primer intento dio **507 pasadas y 14 fallidas** (incluyó tres de UCI que no se reprodujeron en el conjunto enfocado). La última ejecución dio **510 pasadas y 11 fallidas**; el diagnóstico confirmó que varias fallas del catálogo de medicamentos provienen de consultas `REGEXP` no disponibles en SQLite. La suite global no está verde. No se determinó la causa de las tres fallas iniciales de UCI.
- **Regresión comercial ampliada de MezclasPro:** 3 pruebas de vistas no pasaron en SQLite porque el fixture no crea `laboratory_purchase_orders`, que ahora consulta la vista administrativa. Los tests enfocados nuevos sí pasan. No se corrigió ese fixture como parte del formulario.
- **Siguiente tarea exacta:** confirmar el flujo visual con ambas apps en un entorno aislado o autorizado (escritorio y móvil), conservando paciente y captura al volver entre pasos. Verificar el catálogo y el desglose hasta **Vista previa** sin hacer escrituras en `cbta_db`. Para confirmar envío, repetir la prueba aislada; no crear ni autorizar pedidos. Si reaparecen las fallas de UCI en la suite global, reproducirlas junto con las clases que las preceden y capturar el primer error completo. Si se va a desplegar, revisar y publicar los cambios de ambos repositorios juntos; el Klini nuevo depende de los endpoints comerciales nuevos de MezclasPro.

## Cómo repetir sin usar bases reales

Klini, desde `C:\laragon\www\dr-sam-laravel`, en PowerShell:

```powershell
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:LOG_CHANNEL = 'null'
$env:CBTA_TEST_REPO = 'C:/laragon/www/cbta_app'
php artisan test --do-not-cache-result --filter='PediatricIcu|CbtaNptInvitationPeerTest'
```

MezclasPro, desde `C:\laragon\www\cbta_app`, en otra terminal. Se usa `--no-configuration` porque su `phpunit.xml` fuerza `cbta_test`:

```powershell
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:CACHE_DRIVER = 'array'
$env:SESSION_DRIVER = 'array'
$env:MAIL_MAILER = 'array'
$env:QUEUE_CONNECTION = 'sync'
$env:LOG_CHANNEL = 'null'
php vendor/phpunit/phpunit/phpunit --no-configuration --bootstrap vendor/autoload.php --do-not-cache-result --filter='KliniNptQuoteCommercialTest|KliniNptLinkTest' tests/Feature
```

Para la interfaz, desde Klini: `node --test tests/Frontend/PediatricIcuQuote.test.mjs`. Si Klini no tiene jsdom, en esta máquina se usó `$env:QUOTE_TEST_DOM = 'C:/laragon/www/klini-mobile/node_modules/jsdom'`, sin instalar dependencias en Klini. Si PHPUnit dice que `vendor/autoload.php` no se puede abrir pero `php artisan --version` funciona, el sandbox de Windows puede estar afectando `is_readable()`; se comprobó que las pruebas arrancan con el permiso adecuado, siempre en SQLite en memoria.

## Vinculación de hospitales por CLUES (lote)

Decisión: la CLUES es la única clave de correspondencia entre una unidad de Klini y un hospital de MezclasPro. No se sincronizan usuarios: Klini habla con MezclasPro con un solo usuario técnico y no necesita cuentas personales allá.

- **Pantalla:** Superadmin de Klini, `Vínculos hospitalarios` → `Vincular por CLUES` (`/superadmin/vinculos-npt/coincidencias`).
- **Qué hace:** compara la CLUES de cada unidad activa sin vínculo con los hospitales de MezclasPro (una consulta por lote de hasta 50 CLUES) y propone solo coincidencias **exactas, únicas y con NPT habilitado**. El resto queda marcado: sin CLUES, sin pareja, varios hospitales, CLUES repetida en Klini, hospital sin NPT u hospital ya vinculado a otra unidad.
- **Confirmación:** el superadmin marca la confirmación y vincula las listas de una vez. Al confirmar, el servidor **recalcula** el destino por CLUES; nunca usa el hospital enviado por el navegador. Cada unidad reutiliza el flujo de vínculo directo existente (`activate` con la credencial `npt-links:activate`) y deja un evento de auditoría `cbta.hospital_link.by_clues`.
- **MezclasPro:** `GET /api/internal/v1/klini-npt-links/hospitals` acepta `clues[]` (hasta 50, comparación exacta sin distinguir mayúsculas ni espacios). Requiere el token `npt-links:activate`.
- **Orden de despliegue:** primero MezclasPro, después Klini. Si MezclasPro no tiene el filtro, ignora `clues[]` y devuelve la primera página sin filtrar; Klini solo usaría coincidencias exactas dentro de esa página, así que quedaría incompleto pero seguro.
- **Prerrequisito de datos:** los hospitales de MezclasPro deben tener `clues` capturada, estar activos con acceso activo y tener una lista de NPT activa.
- **Pruebas:** `CbtaNptCluesMatchTest` (Klini) y `KliniNptLinkTest::test_admin_directory_filters_by_exact_clues_for_batch_linking` (MezclasPro).

## Alta automática desde Klini (institución y hospital)

Klini es el origen: al crear una unidad se crea en MezclasPro el hospital (y su institución), con vínculo
aceptado. No usa CLUES ni aprobación. Código interno: `KLINI-H-{unidad}` / `KLINI-I-{institución}`.

1. MezclasPro primero: subir código y `php8.3 artisan migrate` (columna `clientes.internal_key`).
2. Klini: subir código, poner `CBTA_AUTO_PROVISION=true` en `.env`, `config:cache`. Requiere
   `CBTA_NPT_LINK_ADMIN_TOKEN` y el cron de `schedule:run`.
3. Reintentos: `cbta:provision-hospitals` (cada minuto). NPT se habilita solo cuando en MezclasPro el
   hospital ya tiene lista de Nutrición activa.

Se crea una cuenta hospitalaria `klini.h{unidad}` (contraseña visible/editable en MezclasPro). Quedan a mano
en MezclasPro: central que surte y listas de precios. Editar la unidad en Klini no actualiza el hospital.
Si MezclasPro ya tiene un hospital sin vincular con la misma CLUES, o el mismo nombre en la misma institución,
no crea otro (409) y se vincula a mano en `/superadmin/vinculos-npt`. Un nombre escrito distinto no se detecta.
