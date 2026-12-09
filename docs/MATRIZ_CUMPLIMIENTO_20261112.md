# Matriz de evidencia de subsanación

**Corte del 8 de diciembre de 2026, hora de Ecuador continental.** Corresponde a la fase 6 del plan interno. Contrasta las 15 no conformidades del PDF original y las observaciones de los dos reportes de auditoría. La [matriz del 9 de noviembre](MATRIZ_SUBSANACION_20261109.md) y el [expediente del 12 de noviembre](EXPEDIENTE_SUBSANACION_20261112.md) conservan los antecedentes.

## Versión y significado de los estados

- El commit de referencia en este corte es `16e208e` de `pruebas-rediseno`, verificado en Render y Vercel el 8 de diciembre. [Render](https://dashboard.render.com/web/srv-dbdciv3ncjis739nltu0/deploys/dep-dcc8lj67bikc73egfm5g) · [Vercel](https://vercel.com/criiscvzs-projects/observatorio-territorial/EVF2r1aCKwixh46wav1E7LJzrVRw)
- La rama predeterminada de GitHub es `main` (`3de7d56`). Ese commit incorpora el parche de `minimatch`. `deploy-gratis` (`931b0e8`) conserva su despliegue separado y queda fuera de la evidencia funcional de este corte. [PR #107](https://github.com/Criiscvz/Observatorio-Territorial/pull/107)
- El PR #99 retiró las rutas antiguas de publicaciones. Pasó CI antes y después de integrarse. El ensayo de retiro de tablas y restauración se hizo por separado en copias locales. [PR #99](https://github.com/Criiscvz/Observatorio-Territorial/pull/99) · [CI de `pruebas-rediseno`](https://github.com/Criiscvz/Observatorio-Territorial/actions/runs/48181261150)

**V — evidencia técnica disponible:** el defecto concreto tiene implementación y comprobaciones en el alcance descrito. Es una propuesta para reevaluación, no aceptación de DIIT ni certificación de toda la aplicación.

**P — parcial:** existe avance, pero queda un requisito literal, una ampliación técnica o una decisión institucional sin aceptar. Una justificación del proyecto no es una excepción aprobada por DIIT.

**Resultado documental con 8 V y 7 P.** Las severidades corresponden al PDF original. La recepción institucional requiere la reevaluación de DIIT.

| NC | Severidad original | Tema | Estado |
|---|---|---|---|
| NC-01 | Crítica | SQL dinámico JSONB | V |
| NC-02 | Crítica | Inicialización HTTP | V |
| NC-03 | Crítica | Secretos y contraseñas | P |
| NC-04 | Crítica | Publicaciones paralelas | P |
| NC-05 | Crítica | Negocio y autorización en vistas | P |
| NC-06 | Crítica | CI/CD | V |
| NC-07 | Alta | Contenedores e IaC | P |
| NC-08 | Alta | Pruebas de dominio | V |
| NC-09 | Alta | DTOs y respuestas API | V |
| NC-10 | Alta | Sesión e interceptor | V |
| NC-11 | Alta | Cabeceras web y SSR | V |
| NC-12 | Media | Dependencias | P |
| NC-13 | Media | Telemetría | P |
| NC-14 | Media | Permisos de archivo y configuración | V |
| NC-15 | Baja | Higiene del repositorio | P |

## Evidencia y criterio pendiente por NC

### NC-01 · V · SQL dinámico JSONB

**Exigencia:** parametrizar las claves y valores dinámicos en `EloquentRegistroDatoRepository` (PDF pp. 5–6; backend sección 2.11).

**Evidencia:** `backend/app/Infrastructure/Persistence/Eloquent/Repositories/EloquentRegistroDatoRepository.php`; regresiones `EloquentRegistroDatoRepositoryTest` y `RegistroDatoPostgresTest`, incluidas en CI con PostgreSQL real. Se conserva el vínculo de parámetros y el aislamiento de las bases de prueba.

**Límite / continuidad:** la evidencia no es una auditoría de cualquier SQL futuro. Conservar los casos maliciosos y ampliar el inventario cuando se modifiquen consultas. Responsable: proyecto; reevaluación: DIIT.

### NC-02 · V · Inicialización HTTP

**Exigencia:** retirar `/api/seed/*` y sembrar únicamente por CLI (PDF pp. 5–6).

**Evidencia:** `backend/routes/api.php` y `backend/tests/Feature/SeedRoutesDisabledTest.php`. Los fixtures de ensayo se ejecutan por CLI con guardas de entorno/base, sin convertirlos en administración HTTP.

**Límite / continuidad:** el alojamiento debe conservar la separación entre operación web e inicialización controlada. No se han reintroducido endpoints seed. Responsable: proyecto y operador.

### NC-03 · P · Secretos y contraseñas

**Exigencia:** retirar secretos del código y **purgarlos del historial Git**, usar configuración protegida y sin valores débiles predeterminados (PDF p. 6; backend sección 2.13).

**Evidencia.** La fase 1 documenta la rotación y comparación privada de los candidatos identificados y el cambio de contraseña de siete cuentas activas. El inventario del 8 de diciembre examinó 451 commits alcanzables desde 34 ramas y comprobó los archivos vigentes de las tres ramas alojadas con Gitleaks. Las coincidencias históricas se conservan como metadatos privados para clasificación. [Cierre de fase 1](CIERRE_FASE1_20261029.md) · [Inventario y ensayo de historial](ENSAYO_HISTORIAL_NC03_NC15_20261208.md)

**Pendiente:** el historial compartido conserva ejemplos identificados; no hubo purga. Tampoco se certifican reflogs, objetos inalcanzables, forks o clones ajenos. El cierre técnico acotado de fase 1 no satisface por sí solo la purga literal del PDF.

**Conciliación y salida.** El 9 de diciembre se vinculó el inventario con la evidencia de rotación de la fase 1 y se identificó el valor repetido de Gitleaks como una clave de la inicialización HTTP retirada. Queda presentar a DIIT el informe y las alternativas. Una reescritura de las ramas alojadas requiere un alcance aprobado, respaldo y coordinación con sus responsables. [Inventario y ensayo de historial](ENSAYO_HISTORIAL_NC03_NC15_20261208.md)

### NC-04 · P · Publicaciones paralelas

**Exigencia:** consolidar artículos/reportes, eliminar concatenación en RAM y **retirar tablas/modelos redundantes** (PDF p. 6; backend sección 2.8).

**Evidencia.** Las [bibliotecas unificadas](BIBLIOTECAS_PAGINADAS_FASE2.md) paginan en SQL. El 6 de diciembre se restauró un respaldo de solo lectura en PostgreSQL 17 aislado. Coincidieron las filas de las 32 tablas y las 25 referencias PDF. La copia contiene 39 publicaciones unificadas, cero filas en `articulos` y `reportes`, y cero alias históricos de ficha. En una restauración del respaldo del 2 de diciembre se renombraron ambas tablas y se cotejaron el catálogo, estadísticas, inventario, permisos y descargas. Los casos de fichas migradas se comprobaron con datos sintéticos.

**Rutas retiradas.** La medición de Render terminó el 8 de diciembre a las 16:46, hora de Ecuador continental, con cero solicitudes reales tras excluir las tres consultas de control. El inventario y CI confirmaron el retiro de las diez operaciones CRUD. Las cuatro lecturas de listas y detalles pasaron de HTTP `200` a `404` en Render y Vercel. El catálogo conservó 17 publicaciones públicas y la descarga de `ART-0007` mantuvo su huella SHA-256. La ruta histórica de fichas conserva pruebas de compatibilidad y permisos con datos sintéticos. [PR #99](https://github.com/Criiscvz/Observatorio-Territorial/pull/99) · [CI del candidato](https://github.com/Criiscvz/Observatorio-Territorial/actions/runs/48179986815)

**Pendiente.** Preparar el retiro de tablas y modelos en otra entrega. Conciliar un respaldo vigente del entorno objetivo, repetir el ensayo de las lecturas con ambas tablas renombradas y revisar con el DBA el SQL y el plan de recuperación.

### NC-05 · P · Negocio y autorización en vistas

**Exigencia:** backend como autoridad, capacidades booleanas, ViewModel y subcomponentes en el detalle del observatorio (PDF p. 6; frontend secciones 2.1, 2.4).

**Evidencia:** [cierre editorial de fase 3](CIERRE_TECNICO_FASE3.md), Policies, `PublicationReviewWorkflow`, `PublicationReviewDecision`, capacidades y facades por pantalla; pruebas de acceso cruzado, revocación, rechazados y payloads alterados. El cierre de arquitectura del 12 de noviembre elimina las dos dependencias de presentación pendientes.

**Pendiente.** Completar la revisión de permisos y responsabilidades en las pantallas y API conservadas fuera del alcance editorial. Las bibliotecas de Barómetro ya se integraron con una API pública de lectura y gestión restringida a administradores. Sigue pendiente la homologación de ese alcance y de los módulos conservados. [PR #85](https://github.com/Criiscvz/Observatorio-Territorial/pull/85)

**Salida:** acordar alcance de recepción y completar el inventario restante con casos de uso, contratos y denegaciones en backend. La seguridad de una API conservada debe mantenerse aunque su pantalla se retire.

### NC-06 · V · CI/CD

**Exigencia:** compilación, lint, pruebas de ambos componentes y publicación trazable (PDF p. 6).

**Evidencia:** `.github/workflows/security.yml`; trabajos Secretos, Higiene, Backend, Frontend y Resultado. CI del PR #48 y del commit de producción aprobadas. Ruleset activo de `pruebas-rediseno`: PR y `Resultado` sobre rama actualizada, cero bypass, sin force-push/borrado. La regla exige cero revisores aprobadores; no debe describirse como doble aprobación humana.

**Límite / continuidad:** CI no recibe secretos de despliegue ni hace cambios productivos de datos. Render/Vercel publican desde la rama conectada; conservar comprobación del SHA efectivo y reversión. La canalización del futuro host se adaptará al contrato de DIIT.

### NC-07 · P · Contenedores e IaC

**Exigencia:** build multi-stage del frontend, Compose e IaC Bicep/Terraform para el alojamiento acordado (PDF pp. 5–6).

**Evidencia:** `frontend/Dockerfile.portable`, `backend/Dockerfile.portable`, `deploy/portable/compose.yml` y [ensayo portable](ENSAYO_PORTABLE_FASE4.md). Build, persistencia, restauración y retorno al origen ensayados en aislamiento; 65 comprobaciones registradas en el ensayo original.

**Pendiente:** DIIT no confirmó host, recursos, Docker, dominio, proxy, TLS, red ni almacenamiento. Compose local no sustituye el aprovisionamiento Bicep/Terraform solicitado. El runtime heredado publicado difiere del portable.

**Salida:** recibir ficha técnica; elegir y acordar plataforma; preparar IaC aplicable o alternativa aceptada, y repetir despliegue/recuperación en esa topología. Proyecto y DIIT. No se presupone Azure ni se crea infraestructura facturable.

### NC-08 · V · Pruebas de dominio

**Exigencia:** incrementar pruebas de reglas/entidades y gobierno arquitectónico (PDF pp. 5–6; backend sección 2.2).

**Evidencia.** `UnivariableStatsUseCaseTest` verifica reglas de selección sin petición HTTP. Las suites de revisión, privacidad y conservación cubren el dominio editorial. `ArchitectureTest` recorre Domain/Application mediante AST. CI mide cobertura de líneas y exige un mínimo de **64 % en Laravel y 69 % en Angular**. [Calidad y pruebas](CALIDAD_CI_FASE5.md) · [Flujo de CI](../.github/workflows/security.yml)

### NC-09 · V · DTOs y respuestas API

**Exigencia:** Resources/DTOs en **CategoriaDatasetController, DatasetFuenteController y GraficoPredeterminadoController**, además de contratos controlados (PDF p. 6; backend sección 2.9).

**Evidencia.** Los tres controladores citados devuelven `JsonResource` con listas explícitas de campos. Las regresiones verifican la protección de atributos internos y lecturas privadas, incluidas las relaciones anidadas. La evidencia cubre los controladores señalados en el dictamen. [Contratos y pruebas](CONTRATOS_DATASETS_NC09_20261113.md) · [PR #51](https://github.com/Criiscvz/Observatorio-Territorial/pull/51)

### NC-10 · V · Sesión e interceptor

**Exigencia:** no guardar tokens de sesión en localStorage ni enviarlos a terceros; restringir el interceptor (PDF pp. 5–6; frontend sección 2.9).

**Evidencia:** `auth.interceptor.ts` limita credenciales al origen y rutas API confiables; sesión mediante cookies y CSRF, sin Bearer de sesión almacenado. Pruebas de revocación, cuentas desactivadas, cambio de contraseña y pestañas; E2E mantiene CSRF. Lecturas productivas verificaron cookies seguras y 419 sin token.

**Límite / continuidad:** no es una certificación de ausencia de XSS. El dominio/proxy institucional y los recorridos externos requieren homologación (A-06/A-10). No añadir política de complejidad al login que rechace contraseñas existentes válidas.

### NC-11 · V · Cabeceras web y SSR

**Exigencia:** Helmet/CSP para SSR y controles efectivos del servidor usado (PDF p. 5; frontend sección 2.9).

**Evidencia:** `frontend/src/server.ts` usa Helmet; `frontend/vercel.json` y servidor portable aplican cabeceras para SPA. `security-headers.test.mjs`, pruebas PWA/E2E y lectura productiva verifican CSP, nosniff y worker PDF correcto.

**Límite / continuidad:** producción usa SPA en Vercel, no el servidor Express opcional. Comprobar cabeceras reales del proxy del futuro host; no declarar desplegado SSR por la sola presencia de su código. No desactivar CSP/nosniff para corregir visores.

### NC-12 · P · Dependencias

**Exigencia:** retirar `install`, resolver parches/gestor de paquetes y mantener dependencias; el PDF también establece vigencia de librerías ≤ seis meses (PDF pp. 1–2 y 5; reportes sección 2.3).

**Evidencia.** CI ejecuta auditorías sobre los locks de npm y Composer. Se retiraron Bun, `install` y las librerías del [análisis gráfico antiguo](RETIRO_ANALISIS_GRAFICO_20261110.md). Se integraron actualizaciones de dependencias y parches en los [PR #95](https://github.com/Criiscvz/Observatorio-Territorial/pull/95) y [#97](https://github.com/Criiscvz/Observatorio-Territorial/pull/97).

**Alertas de GitHub.** El parche de `minimatch` a `11.0.10` pasó CI en `pruebas-rediseno` y `main`, incluida la ejecución posterior a la integración en `main`. El 8 de diciembre a las 18:27, hora de Ecuador continental, Dependabot marcó la alerta #1 como corregida. La consulta posterior devolvió cero alertas abiertas para la rama predeterminada. CI audita por separado los cambios propuestos en `pruebas-rediseno`. [PR #101](https://github.com/Criiscvz/Observatorio-Territorial/pull/101) · [PR #107](https://github.com/Criiscvz/Observatorio-Territorial/pull/107) · [CI de `main`](https://github.com/Criiscvz/Observatorio-Territorial/actions/runs/48186908518) · [Alerta #1](https://github.com/Criiscvz/Observatorio-Territorial/security/dependabot/1)

**Pendiente.** `fakerphp/faker` v1.24.1 conserva fecha `2024-11-21` en el lockfile de desarrollo. Inventariar vigencia y soporte por entorno, evaluar sustituciones y acordar con DIIT las excepciones al criterio de seis meses. El instalador heredado que ignora los requisitos de plataforma se trata en A-05.

### NC-13 · P · Telemetría

**Exigencia:** trazabilidad OpenTelemetry y logs JSON correlacionados (PDF p. 5; backend sección 2.12).

**Evidencia:** [observabilidad](OBSERVABILIDAD_FASE5.md): SDK manual, IDs por petición, spans SQL/MongoDB/Microsoft y esquema positivo de logs; muestreo/límites, errores y redacción probados con runtime sintético.

**Pendiente:** no hay Collector/OTLP remoto, almacenamiento/buscador central ni alertas activas. Los logs nativos, históricos o del proveedor quedan fuera del filtro Laravel; no se acredita trazabilidad distribuida completa. La retención del hosting tampoco se fija desde el código.

**Salida:** operador y DIIT acuerdan alcance, sink, acceso, retención/expiración y alertas; prueban consulta por Request-ID, pérdida del sink y redacción antes de reenviar logs. Proyecto completa instrumentación adicional según ese alcance.

### NC-14 · V · Permisos de archivo y configuración

**Exigencia:** sustituir chmod 777 por permisos/propiedad adecuados y centralizar `env()` en configuración (PDF p. 5; backend sección 2.14).

**Evidencia:** Dockerfile y entrypoint heredados usan 775 para directorios escribibles con propiedad `www:www`; portable añade UID no root y filesystem de solo lectura. Búsqueda del corte sin `env()` en `backend/app`, `routes`, `bootstrap` o `database`; `InitialUsersConfigCacheTest` y ensayo de caché de configuración.

**Límite / continuidad:** se verifica el defecto concreto; no equivale a homologar todo el runtime heredado ni múltiples réplicas. A-05 recoge instalación/arranque pendientes. Con caché, `env()` no siempre devuelve null: puede leer variables reales del proceso; la corrección es centralizar el acceso, no sostener esa afirmación absoluta del reporte.

### NC-15 · P · Higiene del repositorio

**Exigencia:** retirar binarios, volcados, logs y metadatos de IDE; los reportes también solicitan limpieza histórica (PDF pp. 5–6; backend sección 2.14; frontend sección 2.11).

**Evidencia.** El índice actual excluye `composer.phar`, logs, archivos `.bak`, helpers y volcados revisados y Bun. Las pruebas de higiene y contextos Docker protegen contra su reincorporación. En el ensayo local se retiraron cinco artefactos del historial. Las 34 ramas conservaron los mismos archivos y se recuperaron sus referencias originales desde el respaldo. [Inventario y ensayo de historial](ENSAYO_HISTORIAL_NC03_NC15_20261208.md)

**Pendiente:** retirar del índice no elimina versiones históricas. No hubo purga histórica; coordinar con NC-03. Los manifiestos Vite/Tailwind del backend se conservan por consumidores declarados, no son basura demostrada por su nombre.

**Salida:** registrar y acordar tratamiento de historia y scaffolding (A-11) con DIIT; mantener prevención de reincidencia. No declarar saneados todos los clones.

## Observaciones adicionales de los reportes

Estas filas evitan perder requisitos que el cuadro de 15 NC resume de forma general. No cambian la severidad original ni amplían una autorización para operaciones destructivas.

El seguimiento de A-02 se conserva en los informes de [datasets](VALIDACIONES_DATASETS_A02_20261115.md), [publicaciones y Atlas](VALIDACIONES_EDITORIALES_A02_20261115.md), [cuentas y permisos](VALIDACIONES_CUENTAS_A02_20261115.md), [API antiguas](VALIDACIONES_LEGADAS_A02_20261115.md), [entradas HTTP](VALIDACIONES_ENTRADAS_A02_20261116.md) y [formularios e importación](VALIDACIONES_FORMULARIOS_A02_20261117.md).

| ID y fuente | Evidencia / situación actual | Tratamiento y responsable |
|---|---|---|
| A-01 · Backend secciones 2.1, 2.4; frontend secciones 2.1, 2.4 | Casos de uso y facades editoriales; Domain/Application sin dependencias prohibidas de presentación. Aplicación aún utiliza Laravel/Eloquent; CRUD de datasets conserva validación/mutaciones en controladores. | **Parcial.** Completar inventario de responsabilidades fuera del alcance editorial; no prometer DDD puro. Proyecto; DIIT acuerda alcance. |
| A-02 · Backend sección 2.7 | Se extrajeron validaciones de los controladores revisados y se ampliaron las regresiones de entradas HTTP e importación. El [inventario por ruta](INVENTARIO_ENTRADAS_HTTP_A02_20261116.md) distingue acciones sin payload, validaciones tardías y contratos de framework. | **Parcial.** Actualizar el inventario con las rutas vigentes y acordar con DIIT qué excepciones admite el criterio de 100 % de `FormRequest`. |
| A-03 · Backend sección 2.2 y frontend sección 2.2 | CI mide líneas con mínimos de 64 % en Laravel y 69 % en Angular. Incluye pruebas unitarias, PostgreSQL, E2E y controles AST/ESLint. PHPStan tiene alcance explícito. | **Parcial.** Ampliar el análisis estático y aplicar `no-explicit-any` y `no-unused-vars` por módulos. Revisar alcance y metas con DIIT. |
| A-04 · Backend secciones 2.1, 2.8 | PostgreSQL es fuente relacional; MongoDB conserva documentos de módulos antiguos. Roles/UUID mixtos no se modificaron globalmente. | **Decisión pendiente.** Documentar y acordar motores/propiedad por dato; PostgreSQL único sugerido requiere migración específica si se exige. Tipos distintos de clave no prueban por sí solos un defecto. Proyecto/DBA/DIIT. |
| A-05 · Backend secciones 2.5, 2.10, 2.14 | Portable comprueba plataforma real, no root y esquema como tarea separada. Dockerfile hospedado conserva --ignore-platform-reqs; su entrypoint aún asegura migraciones aditivas al arrancar y no declara USER final. No ejecuta seeders. | **Parcial.** Homologar runtime y job único; revisar SQL antes de cambios de esquema y probar recuperación. No cambiar Render a ciegas ni ejecutar migraciones por este expediente. Proyecto/operador. |
| A-06 · Frontend secciones 2.5, 2.10 | API_URL se inyecta en build con guardas; el placeholder falla de forma segura. Producción usa HTTPS y SPA/proxy. Ensayo portable conserva configuración separada. | **Condicionado al host.** Confirmar dominio/proxy/TLS/SPA o SSR, cookies, recursos, Docker e IaC; validar artefacto final. DIIT/proyecto. |
| A-07 · Frontend sección 2.8 | Se retiraron los servicios Angular antiguos de `pruebas-rediseno` y su API retiró las rutas CRUD tras cerrar la medición. El consumidor de Barómetro de `main` se adaptó al catálogo unificado. [PR #92](https://github.com/Criiscvz/Observatorio-Territorial/pull/92) · [PR #93](https://github.com/Criiscvz/Observatorio-Territorial/pull/93) · [PR #99](https://github.com/Criiscvz/Observatorio-Territorial/pull/99) | **Parcial.** Verificar por separado los consumidores que conserva `deploy-gratis`. El retiro de tablas se sigue en NC-04. |
| A-08 · Frontend sección 2.7 | La [política común de contraseñas](POLITICA_CONTRASENAS_A08_20261118.md) se aplica al alta, cambio y restablecimiento administrativo. El inicio de sesión admite las credenciales anteriores. | **Parcial.** Obtener la aceptación de DIIT para la política y sus límites. La recuperación operativa sigue a cargo de administración. El envío por correo depende de A-10. |
| A-09 · Backend sección 2.6 y PDF p. 6 | El 6 de diciembre se verificó la restauración de PostgreSQL y de los 25 PDF. La copia está cifrada con DPAPI del perfil Windows actual. El ensayo de MongoDB consta en el expediente anterior. | **Parcial.** Acordar custodia institucional fuera del equipo, calendario, responsables y tiempos objetivos de recuperación. Repetir el ensayo conjunto con MongoDB si se mantiene en la topología final. |
| A-10 · Calidad e integraciones de ambos reportes | Se integró la pausa temporal de verificación por correo y se ocultó Google en el acceso y el registro. CI usa cuentas sintéticas y dobles de proveedores donde se indica. [PR #81](https://github.com/Criiscvz/Observatorio-Territorial/pull/81) · [PR #83](https://github.com/Criiscvz/Observatorio-Territorial/pull/83) | **Pendiente de homologación.** Con el dominio y las credenciales definitivas, validar correo y recuperación, Google si se habilita, SharePoint, almacenamiento y los navegadores institucionales. |
| A-11 · Backend sección 2.14; frontend sección 2.11 | Snapshot limpio, Vite/Tailwind backend tiene consumidores y build probado; historia sin purgar. [Justificación](SEGURIDAD_NC03_NC15_20261015.md). | **Decisión pendiente.** Acreditar necesidad o retirar scaffolding sin romper recursos; DIIT debe aceptar el tratamiento histórico o exigir operación coordinada. Proyecto/DIIT. |
| A-12 · Backend/frontend secciones 2.6; PDF p. 6 | GitHub CI y manual disponibles; infraestructura institucional y procedimiento de release específicos todavía no existen. | **Parcial.** Adaptar pipeline/IaC/manual y revisar formalmente la entrega con DIIT. Sin fecha de recepción/acta no se calculan vencimientos institucionales. Proyecto/DIIT. |

## Orden propuesto para completar la subsanación

1. Presentar la conciliación de NC-03/15 a DIIT y obtener su decisión sobre conservar el historial con controles documentados o coordinar una purga acotada.
2. Completar el inventario de vigencia y soporte de NC-12 y acordar quién revisará las alertas. El parche de `minimatch` y el cierre de su alerta ya constan en la evidencia.
3. Revisar permisos, contratos, entradas y regresiones de las API vigentes para NC-05 y A-01 a A-03. Preparar por separado el retiro de tablas con verificación de respaldo y reversión.
4. Con la ficha técnica de DIIT, homologar el alojamiento, migraciones, integraciones, telemetría y custodia del respaldo. Actualizar la evidencia en la versión presentada y solicitar la reevaluación formal.

## Fuentes e integridad

Los originales se conservan privadamente; no se copian sus ejemplos de credenciales al repositorio.

| Documento original | SHA-256 |
|---|---|
| INFORME_TECNICO_PLATAFORMA_VIVA.pdf · 6 páginas | `403d1299e9e16edea591c95be3fc8907e4d18e63d7cf9dbeec6860c6cfeb63c3` |
| REPORTE_SEGURIDAD_ARQUITECTURA.md | `9c501565d9dd2f6c91d4051b5cf2cb06a27a1dc374eef42a8edce64945cf2783` |
| REPORTE_SEGURIDAD_ARQUITECTURA_FRONTEND.md | `92ebcb34167c97e5598876423888ebcd22597f1c58001b7ddf647324d19fe197` |

El [expediente de entrega](EXPEDIENTE_SUBSANACION_20261112.md) identifica CI, despliegue, respaldo, reversión y las condiciones para una futura recepción.
