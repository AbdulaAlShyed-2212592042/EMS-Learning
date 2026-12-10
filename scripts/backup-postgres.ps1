param(
    [string]$Name = "ems-{0:yyyyMMdd-HHmmss}.dump"
)

$ErrorActionPreference = "Stop"
$timestampName = $Name.Replace("{0:yyyyMMdd-HHmmss}", (Get-Date -Format "yyyyMMdd-HHmmss"))
New-Item -ItemType Directory -Force -Path (Join-Path $PSScriptRoot "..\backups") | Out-Null

$relativeName = [System.IO.Path]::GetFileName($timestampName)
docker compose --profile backup run --rm `
    -e EMS_BACKUP_NAME="$relativeName" `
    backup `
    'pg_dump -h "$PGHOST" -U "$PGUSER" -d "$PGDATABASE" -Fc -f "/backups/$EMS_BACKUP_NAME"'

if ($LASTEXITCODE -ne 0) {
    throw "PostgreSQL backup failed."
}

Write-Output (Resolve-Path (Join-Path $PSScriptRoot "..\backups\$relativeName")).Path
