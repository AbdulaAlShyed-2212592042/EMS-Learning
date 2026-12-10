param(
    [Parameter(Mandatory = $true)]
    [string]$BackupFile,
    [string]$TargetDatabase = "ems_restore_test",
    [switch]$Confirm
)

$ErrorActionPreference = "Stop"
if (-not $Confirm) {
    throw "Pass -Confirm before dropping and recreating a restore target database."
}
if ($TargetDatabase -notmatch '^[A-Za-z][A-Za-z0-9_]*$') {
    throw "TargetDatabase must contain only letters, digits and underscores."
}

$repoRoot = Resolve-Path (Join-Path $PSScriptRoot "..")
$fullBackup = Resolve-Path $BackupFile -ErrorAction Stop
$backupName = [System.IO.Path]::GetFileName($fullBackup.Path)
$backupDirectory = [System.IO.Path]::GetDirectoryName($fullBackup.Path)

if ($backupDirectory -ne (Join-Path $repoRoot "backups")) {
    throw "BackupFile must be inside the repository backups directory."
}

docker compose --profile backup run --rm `
    -e EMS_RESTORE_DB="$TargetDatabase" `
    -e EMS_BACKUP_NAME="$backupName" `
    backup `
    'dropdb -h "$PGHOST" -U "$PGUSER" --if-exists "$EMS_RESTORE_DB"; createdb -h "$PGHOST" -U "$PGUSER" "$EMS_RESTORE_DB"; pg_restore -h "$PGHOST" -U "$PGUSER" -d "$EMS_RESTORE_DB" --clean --if-exists --no-owner --no-privileges "/backups/$EMS_BACKUP_NAME"; psql -h "$PGHOST" -U "$PGUSER" -d "$EMS_RESTORE_DB" -Atc "select count(*) from information_schema.tables where table_schema = ''public'';"'

if ($LASTEXITCODE -ne 0) {
    throw "PostgreSQL restore verification failed."
}
