# Observatorio Territorial Multidisciplinario ULEAM

Plataforma de la Universidad Laica Eloy Alfaro de Manabí para publicar y consultar información territorial. Incluye un portal público y un espacio de trabajo para administrar contenido, cuentas y permisos.

## Módulos

| Módulo | Qué ofrece |
| --- | --- |
| Observatorios | Directorio y bibliotecas de artículos, reportes y libros. Incluye lectura de PDF, reportes Power BI y gestión editorial por observatorio. |
| Atlas | Categorías temáticas y bibliotecas de visualizaciones Power BI. |
| Barómetro | Bibliotecas de reportes de Investigación, Vinculación y Barómetro ULEAM. |
| Visor geográfico | Enlace al visor externo configurable desde el panel de administración. |
| Gestión y acceso | Publicaciones, estados de revisión, usuarios y permisos según rol y asignación al observatorio. |

## Arquitectura

```mermaid
flowchart TD
    U["Navegador"] --> WEB["Angular 21 · Portal y administración"]
    WEB --> API["Laravel 12 · API, validación y permisos"]
    API --> PG[("PostgreSQL")]
    API --> MONGO[("MongoDB · módulos de datos históricos")]
    API --> FILES["Almacenamiento de PDF e imágenes"]
    API --> GRAPH["Microsoft Graph · importación de SharePoint"]
    WEB --> BI["Power BI · visor integrado"]
```

| Carpeta | Contenido |
| --- | --- |
| `frontend/` | SPA Angular, rutas públicas y administrativas, visores y pruebas de navegador. |
| `backend/` | API Laravel, políticas, casos de uso, persistencia, migraciones y pruebas. |
| `deploy/` | Entornos de Docker Compose para el ensayo portable y las pruebas de navegador. |
| `scripts/` | Herramientas de desarrollo, pruebas y operación. |
| `.github/` | GitHub Actions y mantenimiento de dependencias. |
| `docs/` | Guías de desarrollo, publicación y operación. |

## Desarrollo local

El entorno de referencia usa Node **24.17.0**, npm **11.13.0**, PHP **8.4**, Composer 2 y Docker Compose v2. La [guía de desarrollo local](docs/DESARROLLO_LOCAL.md) explica cómo configurar los dos archivos de entorno, instalar las dependencias, migrar la base y arrancar el sistema en Windows, Linux o macOS.

- Portal Angular en `http://localhost:4200`.
- API Laravel en `http://localhost:8000/api`.
- Estado de la API en `http://localhost:8000/api/health`.

## Despliegue y documentación

La rama `pruebas-rediseno` sirve el despliegue actual, con Angular en Vercel y Laravel en Render. La rama `main` se reserva como base para el alojamiento institucional. La rama `deploy-gratis` corresponde al entorno anterior.

- [Guía de publicaciones](docs/PUBLICACIONES.md) · tipos, vistas previas, roles y revisión.
- [Manual técnico de operación](docs/MANUAL_TECNICO_OPERACION.md) · configuración, respaldo, recuperación y reversión.
- [Ensayo portable](docs/ENSAYO_PORTABLE_FASE4.md) · ejecución aislada con Docker Compose.
- [Pruebas de navegador](docs/E2E_FASE5.md) y [workflow de CI](.github/workflows/security.yml).

## Licencia

[Licencia MIT](https://opensource.org/licenses/MIT). Desarrollado para la Universidad Laica Eloy Alfaro de Manabí (ULEAM).
