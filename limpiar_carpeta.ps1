# Limpieza de la carpeta Web_php
# No borra nada: mueve lo que sobra a "_para_borrar" (fuera de la web).
# Cuando compruebes que la web funciona, borra esa carpeta a mano.
# Uso: clic derecho > "Ejecutar con PowerShell", o desde PowerShell:
#   powershell -ExecutionPolicy Bypass -File .\limpiar_carpeta.ps1

$raiz = Split-Path -Parent $MyInvocation.MyCommand.Path
$web  = Join-Path $raiz "webprueba_php"
$papelera = Join-Path $raiz "_para_borrar"
$docs = Join-Path $raiz "_documentos"

function Mover($rel, $destBase) {
    $origen = Join-Path $web $rel
    if (-not (Test-Path -LiteralPath $origen)) { return }
    $destino = Join-Path $destBase $rel
    New-Item -ItemType Directory -Force (Split-Path $destino) | Out-Null
    Move-Item -LiteralPath $origen $destino -Force
    Write-Host "Movido: $rel"
}

# 1. Archivos que la web no usa
$sobran = @(
    "playlist_youtube.html",
    "fase2_actualizada_infinityfree.zip",
    "assets\Prueba.pdf",
    "assets\js\copiar.js",
    "assets\js\confirmaciones.js",
    "assets\sass"
)
# Plantillas de la version anterior (ahora las paginas las genera index.php)
$plantillas = "admin-configuracion","admin-copias","admin-historial","admin-mantenimiento",
    "admin-mensajes","admin-panel","admin-usuario-editar","admin-usuarios","buscar","index",
    "login","mantenimiento","pendiente","perfil","privacidad","registro","sin-acceso","fragments"
$sobran += $plantillas | ForEach-Object { "templates\$_.html" }
# Sesiones antiguas (se deja .gitkeep)
$sobran += Get-ChildItem (Join-Path $web "storage\sessions") -Filter "sess_*" -ErrorAction SilentlyContinue |
    ForEach-Object { "storage\sessions\" + $_.Name }
# Formatos de fuente antiguos (los navegadores actuales solo usan .woff2)
$sobran += Get-ChildItem (Join-Path $web "assets\webfonts") -ErrorAction SilentlyContinue |
    Where-Object { $_.Extension -in ".eot",".svg",".ttf",".woff" } |
    ForEach-Object { "assets\webfonts\" + $_.Name }

foreach ($f in $sobran) { Mover $f $papelera }

# 2. Listas de videos: fuera de la carpeta publica (no hacen falta en el servidor)
$listas = @("DocRecursos\videos_playlist.md", "DocRecursos\videos_playlist.csv")
$listas += Get-ChildItem (Join-Path $web "DocRecursos") -Filter "*.xlsx" -ErrorAction SilentlyContinue |
    ForEach-Object { "DocRecursos\" + $_.Name }
foreach ($f in $listas) { Mover $f $docs }

Write-Host ""
Write-Host "Listo. Revisa la web y, si todo va bien, borra la carpeta _para_borrar."
if ([Environment]::UserInteractive -and -not ([Environment]::GetCommandLineArgs() -match '^-NonInteractive$')) {
    try { Read-Host "Pulsa Enter para cerrar" | Out-Null } catch {}
}
