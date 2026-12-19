# Run once from the repository root. This file never prints generated secrets.
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$target = Join-Path $root '.env.docker'
if (Test-Path -LiteralPath $target) {
    Write-Host '.env.docker already exists; leaving it unchanged.'
    exit 0
}

$template = [System.IO.File]::ReadAllText((Join-Path $root '.env.docker.example'))
$keyBytes = New-Object byte[] 32
$passwordBytes = New-Object byte[] 24
$adminPasswordBytes = New-Object byte[] 24
$rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
try {
    $rng.GetBytes($keyBytes)
    $rng.GetBytes($passwordBytes)
    $rng.GetBytes($adminPasswordBytes)
} finally {
    $rng.Dispose()
}
$key = 'base64:' + [Convert]::ToBase64String($keyBytes)
$password = ([BitConverter]::ToString($passwordBytes)).Replace('-', '').ToLowerInvariant()
$adminPassword = ([BitConverter]::ToString($adminPasswordBytes)).Replace('-', '').ToLowerInvariant()
$template = [Regex]::Replace($template, '(?m)^APP_KEY=$', 'APP_KEY=' + $key)
$template = [Regex]::Replace($template, '(?m)^DB_PASSWORD=$', 'DB_PASSWORD=' + $password)
$template = [Regex]::Replace($template, '(?m)^DB_ADMIN_PASSWORD=$', 'DB_ADMIN_PASSWORD=' + $adminPassword)
[System.IO.File]::WriteAllText($target, $template)
Write-Host 'Created ignored .env.docker with a unique APP_KEY and PostgreSQL password.'
