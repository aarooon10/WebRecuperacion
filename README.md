# Plan de recuperación · LCA

Aplicación web en PHP para seguir la recuperación de una lesión de **ligamento cruzado anterior** fase a fase: desde el pre-operatorio hasta la vuelta completa a la actividad, con el vídeo y la explicación de cada ejercicio.

**Web en vivo:** https://web-recuperacion.infinityfree.me

![Portada](docs/capturas/portada.jpg)

> Estado: en desarrollo. El contenido de los ejercicios es orientativo y no sustituye la valoración de un fisioterapeuta.

## Capturas

| Visor de ejercicios | Progreso del usuario |
|---|---|
| ![Visor de ejercicios de una fase](docs/capturas/visor.jpg) | ![Mi progreso por fases](docs/capturas/progreso.jpg) |

| Panel de administración |
|---|
| ![Usuarios con su progreso](docs/capturas/admin.jpg) |

## Funcionalidades

### Contenido (público, sin registrarse)
- Diez fases con sus semanas orientativas y un **visor de ejercicios en vídeo** por fase (lista, buscador, anterior / siguiente).
- Ficha de cada ejercicio: objetivo, series / repeticiones y precauciones (cada campo solo se muestra si está relleno).
- Criterios para pasar de fase, consejos, recursos descargables y buscador.

### Progreso
- Botón **"Marcar como hecho"** en cada ejercicio.
- Sin cuenta, el progreso se guarda en el navegador; con cuenta, en la base de datos y se ve en cualquier dispositivo.
- Al iniciar sesión, lo marcado antes en el navegador se pasa a la cuenta automáticamente.
- Resumen por fase en *Mi perfil* y avance en la portada y en la lista de fases.

### Usuarios
- Registro con validación y contraseña segura; la cuenta queda activa al momento.
- Confirmación de email y recuperación de contraseña por correo.
- Formulario de contacto y página de presentación con preguntas frecuentes.

### Administración
- Panel protegido por rol.
- Usuarios: activar / bloquear, editar y ver el **progreso de cada uno por fase** (con los ejercicios hechos).
- Bandeja de mensajes con estados, prioridad y archivado; historial de acciones; copias de seguridad; modo mantenimiento.

## Tecnologías

| Capa | Tecnología |
|---|---|
| Backend | PHP 8 (`strict_types`) |
| Base de datos | MySQL con PDO y consultas preparadas |
| Frontend | HTML, CSS y JavaScript sin frameworks, Font Awesome |
| Servidor | Apache (`.htaccess`) |
| Email | API de Brevo |
| Hosting | InfinityFree, con despliegue automático desde GitHub Actions |

## Aspectos técnicos

- **Router propio** en `index.php` con rutas públicas, solo con sesión y de administración.
- **Progreso** guardado en MySQL (tabla `progreso`) mediante peticiones `fetch` con token CSRF; sin cuenta, en `localStorage`.
- **Seguridad:** protección CSRF, `password_hash`, consultas preparadas, límite de intentos de inicio de sesión, tokens aleatorios para email y contraseña, y carpetas internas bloqueadas desde el `.htaccess`.
- **Configuración fuera del código:** las credenciales van en `app/config.php`, que no se sube al repositorio (`config.example.php` sirve de plantilla).
- **Tablas automáticas:** se crean solas la primera vez que se abre la aplicación.
- **Contenido editable sin tocar la lógica:** fases, vídeos y recursos en `app/videos.php`; la página de historia en `app/historia.php`.
- **Vista previa al compartir** (Open Graph) y descripción para buscadores en cada página.
- **Migración:** versión rehecha en PHP a partir de un proyecto anterior en Java / Spring.

## Estructura

```
├── index.php              # Punto de entrada, rutas y páginas
├── app/
│   ├── bootstrap.php      # Conexión, tablas, sesiones y utilidades
│   ├── config.example.php # Plantilla de configuración
│   ├── videos.php         # Fases, ejercicios y recursos
│   └── historia.php       # Página /historia (oculta hasta poner 'publica' => true)
├── assets/                # CSS, JS, fuentes e imágenes
├── DocRecursos/           # Documentos descargables
├── docs/capturas/         # Capturas del README (no se suben a la web)
└── .github/workflows/     # Despliegue automático a InfinityFree
```

## Despliegue automático

Cada cambio que entra en la rama `main` se sube solo a InfinityFree por FTP (`.github/workflows/desplegar.yml`). Hace falta crear una vez los secretos `FTP_SERVER`, `FTP_USERNAME` y `FTP_PASSWORD` en *Settings → Secrets and variables → Actions*.

## Instalación en local

1. Requisitos: PHP 8.1+ con la extensión `pdo_mysql` y un servidor MySQL.
2. Copia `app/config.example.php` como `app/config.php` y rellena los datos de MySQL, el administrador inicial y el email.
3. Sirve la carpeta con Apache, o para pruebas: `php -S localhost:8000`.
4. Abre la web: las tablas se crean solas y se genera el administrador con los datos de `config.php`.

---

**Aarón Hernández** · Estudiante de 2º de Desarrollo de Aplicaciones Web · [GitHub](https://github.com/aarooon10)
