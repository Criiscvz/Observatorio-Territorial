# Guía de publicaciones

El portal organiza sus publicaciones en **Observatorios**, **Atlas** y **Barómetro**. Cada módulo tiene su propia biblioteca y formulario de gestión.

## Observatorios

1. Abre **Observatorios** en el panel de gestión, entra en el observatorio y selecciona **Nueva publicación**. También puedes abrir el formulario desde **Publicaciones** y elegir el observatorio.
2. Selecciona **Artículo**, **Reporte Power BI** o **Libro**, y comprueba el nombre del observatorio en el encabezado del formulario.
3. Completa el título y la fecha de publicación. Añade la descripción, los autores y la fuente cuando corresponda.
4. Adjunta el recurso, usa la vista previa y guarda o envía a revisión según tu rol. Los PDF adjuntos tienen un límite de **20 MB**.

| Tipo | Recurso | Vista previa antes de guardar |
| --- | --- | --- |
| Artículo | PDF obligatorio | Abre el archivo seleccionado desde la computadora. |
| Libro | PDF obligatorio | Abre el archivo seleccionado desde la computadora. |
| Reporte Power BI | Enlace del reporte y PDF opcional | Abre el reporte integrado con un enlace público compatible de Power BI. |

Para editar una publicación, abre su biblioteca y selecciona el icono de edición. Puedes actualizar los metadatos y, si corresponde, reemplazar el PDF. El archivo actual se conserva cuando guardas sin seleccionar otro.

### Permisos y estados

| Rol | Alcance |
| --- | --- |
| Administrador | Gestiona publicaciones y toma decisiones de revisión. Gestiona Atlas y Barómetro. |
| Supervisor | Gestiona y revisa publicaciones en los observatorios asignados donde tiene el permiso correspondiente. |
| Editor | Crea y gestiona sus propias publicaciones en observatorios asignados. Sus envíos quedan **En revisión**. |
| Usuario o suscriptor | Consulta el contenido según su visibilidad y nivel de acceso. |

Los estados de Observatorios son **En revisión**, **Publicado**, **Suspendido**, **Archivado** y **Rechazado**. Al suspender, archivar o rechazar, el revisor registra un motivo que aparece junto al estado en la biblioteca del editor. Una publicación rechazada queda en **solo consulta** para el editor.

En el portal público puedes buscar y consultar las publicaciones visibles en las pestañas de artículos, reportes y libros. La biblioteca pagina los resultados. La lectura de archivos respeta la visibilidad del observatorio y la opción **Solo para suscriptores**. El lector muestra la ficha y, para PDF con índice, sus entradas de navegación.

El catálogo público y sus totales consultan `observatorio_publicaciones`. Si vas a actualizar otra instalación con registros antiguos, primero concilia sus artículos, reportes y archivos. La comparación de orígenes se puede hacer en una copia desechable con el [ensayo de migración](ENSAYO_MIGRACION_PUBLICACIONES_FASE2.md).

La migración de cierre de NC-04 retira `articulos` y `reportes` al ejecutar `php artisan migrate`. Las instalaciones que ya retiraron esas tablas pueden aplicarla. Si alguna tabla contiene filas, incluso eliminadas lógicamente, la migración se detiene antes de retirar cualquiera de las dos. La reversión recrea las tablas vacías.

Si necesitas volver a una versión anterior que todavía usa `PUBLICATIONS_CATALOG_UNIFIED_ONLY`, mantén esa opción en `true` mientras falten los nombres originales de las tablas. El catálogo unificado actual funciona con la configuración predeterminada.

La ruta histórica `GET /api/reportes/fichas/{filename}` resuelve las fichas migradas con `publication_origins` y sirve el PDF actual de la publicación con sus permisos vigentes. Mientras exista `reportes`, la ruta comprueba referencias compartidas y admite las fichas pendientes de migración. Antes de retirar esa tabla, verifica en una copia reciente que cada ficha emitida tenga una correspondencia única, considerando también los reportes privados y eliminados. En ausencia de `reportes`, una ficha sin correspondencia devuelve `404`.

## Atlas

1. En la sección **Atlas** del panel administrativo, abre una categoría y selecciona **Agregar Atlas**. El formulario usa esa categoría como destino. Si accedes desde el formulario general de Atlas, primero selecciona la categoría.
2. Ingresa el título, la fecha y el enlace público de visualización de Power BI. Comprueba el enlace en la vista previa y guarda.
3. En el portal público, selecciona **Explorar** en una categoría para ver su biblioteca.

El flujo **Agregar Atlas** guarda un enlace en la categoría. Los enlaces compatibles de Power BI abren en el visor integrado.

## Barómetro

En el panel administrativo, abre **Barómetro**, elige **Investigación**, **Vinculación** o **Barómetro ULEAM** y selecciona **Nueva publicación**. Ingresa el título, la fecha y un enlace público de Power BI. Usa **Vista previa** para comprobarlo.

Las publicaciones del Barómetro pueden estar **En revisión**, **Publicado** o **Archivado**. Cada biblioteca pública muestra los reportes publicados de su sección.

## Importar desde SharePoint

Con Microsoft Graph configurado, el administrador puede importar archivos o reportes desde las opciones de SharePoint disponibles en el formulario. Al importar un PDF, la aplicación guarda una copia gestionada para el visor. Los reportes enlazados de Power BI se siguen cargando desde Microsoft.

Consulta la [política editorial](PERMISOS_PUBLICACIONES_FASE3.md) y el [flujo de archivos de SharePoint](ARCHIVOS_SHAREPOINT_FASE3.md) para conocer los detalles del acceso y del almacenamiento.

## Rutas de referencia

| Acción | Ruta |
| --- | --- |
| Consultar el catálogo público de Observatorios | `GET /api/publico/publicaciones` |
| Consultar la biblioteca de gestión de un observatorio | `GET /api/departamentos/{departamento}/biblioteca/publicaciones` |
| Crear una publicación en un observatorio | `POST /api/departamentos/{departamento}/publicaciones` |
| Editar una publicación | `PATCH /api/departamentos/publicaciones/{publicacion}` |
| Consultar el archivo de una publicación según sus permisos | `GET /api/departamentos/publicaciones/{publicacion}/download` |
| Consultar la biblioteca pública de Atlas | `GET /api/publico/atlas/biblioteca` |
| Consultar las publicaciones del Barómetro por sección | `GET /api/publico/barometro/{seccion}/publicaciones` |
