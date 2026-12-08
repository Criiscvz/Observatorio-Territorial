# Inventario y ensayo de historial de Git

**Corte del 8 de diciembre de 2026.** Efectuado sobre un clon independiente del repositorio de GitHub. Las ramas de referencia fueron `pruebas-rediseno` (`499d1ab`), `main` (`3de7d56`) y `deploy-gratis` (`931b0e8`).

## Inventario de credenciales

| Comprobación | Resultado |
| --- | --- |
| Historia alcanzable de ramas y etiquetas publicadas en el clon | 451 commits en 34 ramas y cero etiquetas |
| Archivos rastreados en las tres ramas de referencia | Cero coincidencias de Gitleaks en cada rama |
| Gitleaks 8.30.1 sobre el historial | Dos coincidencias de cabeceras de autenticación que corresponden a un mismo valor en comandos locales |
| Detector de ejemplos y contraseñas de baja entropía | 49 coincidencias en 14 commits y 13 archivos |

Las coincidencias requieren clasificación. Queda por confirmar la procedencia y el estado del valor de las cabeceras mediante la evidencia de configuración y rotación. El inventario no ejecutó solicitudes con los valores recuperados. El informe privado conserva rutas, líneas, reglas y referencias de Git. Los reflogs, objetos inalcanzables, referencias internas de PR, forks y otros clones quedan fuera del alcance.

El primer intento de escaneo histórico se interrumpió cuando Git llamó a un conversor de documentos configurado en Windows. Los escaneos acotado y completo ahora leen el diff de Git con la conversión desactivada. Una prueba con un conversor ausente confirmó que la auditoría detecta un valor sintético introducido y retirado en commits anteriores. El inventario de este corte se generó después de aplicar la corrección.

## Ensayo de limpieza y recuperación

En una copia local con 34 ramas se usó `git-filter-repo` 2.47.0 para retirar del historial los cinco artefactos ya eliminados del índice durante la fase 1. Se comprobó que dejaron de aparecer en los commits alcanzables. Las 34 ramas cambiaron de SHA y conservaron exactamente el mismo árbol de archivos en sus puntas. `git fsck` pasó en la copia reescrita y en la recuperada. Un clon creado desde el respaldo local reprodujo los 34 nombres de referencia y sus SHA originales. [Clasificación de artefactos](SEGURIDAD_NC03_NC15_20261015.md)

En otro repositorio temporal se comprobó la sustitución de un valor ficticio en dos commits, con preservación del árbol de la rama principal. Las credenciales históricas reales y las referencias publicadas en GitHub conservan su estado. El ensayo no modifica entornos alojados.

## Decisión para DIIT

1. Conciliar el inventario privado con el registro de rotación de la fase 1. Resolver primero las dos coincidencias de cabeceras asociadas a un mismo valor. Si se confirma una credencial en uso, coordinar su revocación o rotación con su responsable antes de intervenir el historial. [Cierre de fase 1](CIERRE_FASE1_20261029.md)
2. Si DIIT acepta conservar el historial, registrar su decisión y la evidencia de rotación, custodia y prevención. Si DIIT exige la purga, definir las rutas y valores autorizados, preparar una copia nueva con todas las referencias que entren en el alcance y repetir el ensayo con ese conjunto.
3. Antes de publicar una reescritura aprobada, validar la restauración, coordinar una ventana con los responsables de GitHub, Render y Vercel, y revisar los PR abiertos, protecciones, clones y referencias internas. Registrar las verificaciones posteriores con los SHA efectivos. [Guía de GitHub sobre historial y datos sensibles](https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/removing-sensitive-data-from-a-repository)
