# Uploads the TicketKatun website to Cloudflare Workers. Started by DEPLOY.cmd.
# Needs: Node.js, internet, a Cloudflare login that owns the ticketkatun.com zone.
$ErrorActionPreference = 'Continue'
Set-Location -LiteralPath $PSScriptRoot
$env:WRANGLER_SEND_METRICS = 'false'
$wrangler = 'wrangler@4'

function Say([string]$text, [string]$color = 'Cyan') { Write-Host ''; Write-Host $text -ForegroundColor $color }
function Stop-WithError([string]$text) { Say $text 'Red'; exit 1 }

Say '1/5 Checking Node.js'
if (-not (Get-Command node -ErrorAction SilentlyContinue)) {
  Stop-WithError 'Node.js is not installed. Install the LTS version from https://nodejs.org, then run DEPLOY.cmd again.'
}
node --version

Say '2/5 Reading the shared secret (NUXT_BFF_SECRET) from ..\website-env.txt'
$envFile = Join-Path $PSScriptRoot '..\website-env.txt'
$secret = ''
if (Test-Path -LiteralPath $envFile) {
  $line = Get-Content -LiteralPath $envFile -Encoding UTF8 | Where-Object { $_ -like 'NUXT_BFF_SECRET=*' } | Select-Object -First 1
  if ($line) { $secret = $line.Substring('NUXT_BFF_SECRET='.Length).Trim() }
}
if ($secret.Length -lt 32) { Stop-WithError 'NUXT_BFF_SECRET was not found in website-env.txt (it must sit next to this folder).' }
Write-Host 'found'

Say '3/5 Cloudflare login (if a browser opens: log in and click Allow)'
$who = (& npx --yes $wrangler whoami 2>&1 | Out-String)
if ($who -match 'not authenticated') {
  & npx --yes $wrangler login
  if ($LASTEXITCODE -ne 0) { Stop-WithError 'Cloudflare login did not finish. Run DEPLOY.cmd again.' }
} else {
  Write-Host 'already logged in'
}

Say '4/5 Uploading the website'
& npx --yes $wrangler deploy
if ($LASTEXITCODE -ne 0) { Stop-WithError 'Upload failed. Take a screenshot of the red text above and send it.' }

Say '5/5 Saving the shared secret on Cloudflare'
$tmp = Join-Path $env:TEMP ('tk-' + [guid]::NewGuid().ToString('N') + '.json')
try {
  $json = '{"NUXT_BFF_SECRET":"' + $secret + '"}'
  [System.IO.File]::WriteAllText($tmp, $json, (New-Object System.Text.UTF8Encoding $false))
  & npx --yes $wrangler secret bulk $tmp
  if ($LASTEXITCODE -ne 0) { Stop-WithError 'Could not save the secret. Take a screenshot and send it.' }
} finally {
  Remove-Item -LiteralPath $tmp -Force -ErrorAction SilentlyContinue
}

Say 'Done. Open https://ticketkatun.com (the first time can take 1-2 minutes).' 'Green'
