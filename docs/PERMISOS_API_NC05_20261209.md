# Permisos de Barómetro y API conservadas

Revisión del backend de `pruebas-rediseno` sobre la base `1d1309a`. Los controles se verifican con Laravel y datos sintéticos.

## Barómetro

Las secciones admitidas son `investigacion`, `vinculacion` y `barometro`. Para las rutas administrativas, una solicitud anónima o con cuenta desactivada recibe `401`. Un supervisor de observatorio, editor, usuario o suscriptor autenticado recibe `403`. La administración de Barómetro corresponde al administrador global activo.

| Método y ruta | Acceso | Regla del backend |
| --- | --- | --- |
| GET `/api/publico/barometro/{seccion}/publicaciones` | Visita pública | Filtra por sección y estado `PUBLICACION`. Admite búsqueda y paginación. |
| GET `/api/admin/barometro/secciones` | Administrador global | Cuenta las publicaciones por sección, incluidas las que están en revisión o archivadas. |
| GET `/api/admin/barometro/{seccion}/publicaciones` | Administrador global | Admite búsqueda, paginación y filtro opcional de estado. |
| POST `/api/admin/barometro/{seccion}/publicaciones` | Administrador global | Guarda el enlace público de Power BI y toma la sección de la ruta. |
| PATCH `/api/admin/barometro/{seccion}/publicaciones/{publicacion}` | Administrador global | Resuelve la publicación dentro de la sección indicada. Archivar la retira de la lectura pública. |

[Rutas de Barómetro](../backend/routes/modules/barometro.php) · [Pruebas de permisos, alcance y filtros](../backend/tests/Feature/BarometroLibraryTest.php)

## API conservadas

| Módulo | Regla del backend | Evidencia automatizada |
| --- | --- | --- |
| Atlas | La administración de categorías y enlaces globales exige el rol `ADMIN`. Las lecturas del portal aplican las reglas de publicación, visibilidad y suscripción. | [Categorías de Atlas](../backend/tests/Feature/AtlasCategoriaTest.php) · [Enlaces de Atlas](../backend/tests/Feature/AtlasEnlaceTest.php) |
| Categorías, fuentes y gráficos predeterminados | Las categorías se consultan públicamente. Sus datasets y los recursos de cada dataset solo se muestran públicamente cuando el dataset está completado y su observatorio es público. Para las fuentes y los gráficos privados se exige acceso de gestión al observatorio. Las mutaciones requieren administrador global o editor con permiso vigente en el observatorio. | [Contratos y visibilidad](../backend/tests/Feature/DatasetResourceContractTest.php) · [Asignación y revocación](../backend/tests/Feature/ResourceAuthorizationTest.php) |
| Datasets y variables | El listado general usa las asignaciones vigentes o el alcance global de `ADMIN`. La lectura directa permite datasets completados de observatorios públicos y aplica la asignación para los demás. El CRUD general exige `ADMIN`. La gestión de variables exige `ADMIN` o editor con autorización en su observatorio. | [Acceso global](../backend/tests/Feature/AdminDatasetAccessTest.php) · [Alcance de lectura y variables](../backend/tests/Feature/LegacyInputValidationTest.php) |
| Estadísticas y palabras excluidas | Las estadísticas públicas requieren un dataset completado de un observatorio público. La API autenticada reconoce además el alcance de la asignación vigente. La consulta de palabras excluidas sigue esa misma regla de lectura. Para cambiarlas se exige administración global o rol `ADMIN` o `EDITOR` en el observatorio. | [Alcance, validación y revocación](../backend/tests/Feature/LegacyInputValidationTest.php) |
| Accesos de observatorio y cuentas | La administración global gestiona cuentas y permisos. El supervisor administra únicamente los ámbitos autorizados mediante `ObservatoryAccessPolicy`. El middleware de cuentas activas se aplica a las API. | [Permisos delegados](../backend/tests/Feature/ObservatoryAccessCapabilitiesTest.php) · [Cuentas desactivadas](../backend/tests/Feature/InactiveAccountSessionTest.php) |

Se alinearon las lecturas directas de datos, estadísticas y palabras excluidas con el criterio público de datasets completados. La autorización por asignación se mantiene para la API autenticada. Los filtros de Barómetro ahora se validan mediante `BarometroPublicacionFiltersRequest`. La escritura conserva `SaveBarometroPublicacionRequest` y el contador usa la identidad y el middleware de la ruta. [Inventario de entradas HTTP](INVENTARIO_ENTRADAS_HTTP_A02_20261116.md)
