# Puts the app online with a temporary Cloudflare address (no domain, no account). For demos only.
#   powershell -ExecutionPolicy Bypass -File deploy\lien-temporaire.ps1          start (new address each time)
#   powershell -ExecutionPolicy Bypass -File deploy\lien-temporaire.ps1 -Stop    back to http://localhost:8080
param([switch]$Stop)
Set-Location (Split-Path $PSScriptRoot)

docker compose --profile temporaire rm -sf lien-temporaire
if ($Stop) {
    Remove-Item Env:FRONTEND_URL -ErrorAction SilentlyContinue
    docker compose up -d php mercure
    exit $LASTEXITCODE
}

docker compose --profile temporaire up -d lien-temporaire
$url = $null
foreach ($i in 1..30) {
    $found = docker compose --profile temporaire logs lien-temporaire | Select-String 'https://[a-z0-9-]+\.trycloudflare\.com' | Select-Object -Last 1
    if ($found) { $url = $found.Matches[0].Value; break }
    Start-Sleep -Seconds 1
}
if (-not $url) { Write-Host 'Pas de lien : docker compose logs lien-temporaire'; exit 1 }

# Links in emails and the chat only work on the address given here.
$env:FRONTEND_URL = $url
docker compose up -d php mercure
if ($LASTEXITCODE -ne 0) { exit 1 }
Write-Host "En ligne : $url"
