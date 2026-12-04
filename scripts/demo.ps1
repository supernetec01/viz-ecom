param(
    [ValidateSet('start', 'start-core', 'stop', 'status', 'logs', 'refresh-signatures', 'check-files', 'check-backup')]
    [string]$Action = 'start'
)
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $projectRoot
$demoEnvPath = Join-Path $projectRoot '.env.docker'
. (Join-Path $PSScriptRoot 'demo-preflight.ps1')
if ($Action -in @('start', 'start-core')) {
    Assert-DemoEnvironment -EnvPath $demoEnvPath -ComposePath (Join-Path $projectRoot 'compose.demo.yaml')
}
if (-not (Test-Path -LiteralPath $demoEnvPath)) {
    if ($Action -notin @('start', 'start-core')) { throw 'Run scripts/demo.ps1 start first.' }
    function New-DemoSecret([int]$Length) {
        $buffer = [byte[]]::new($Length)
        $generator = [Security.Cryptography.RandomNumberGenerator]::Create()
        try { $generator.GetBytes($buffer) } finally { $generator.Dispose() }
        return (($buffer | ForEach-Object { $_.ToString('x2') }) -join '')
    }
    $keyBytes = [byte[]]::new(32)
    $generator = [Security.Cryptography.RandomNumberGenerator]::Create()
    try { $generator.GetBytes($keyBytes) } finally { $generator.Dispose() }
    $content = @(
        'DEMO_PORT=8080'
        'DEMO_MAIL_PORT=8025'
        ('DEMO_APP_KEY=base64:' + [Convert]::ToBase64String($keyBytes))
        ('DEMO_DB_PASSWORD=' + (New-DemoSecret 24))
        ('DEMO_REPORT_KEY=' + (New-DemoSecret 32))
        ('DEMO_PASSWORD=Demo-' + (New-DemoSecret 12) + '-Aa1')
    ) -join "`n"
    [IO.File]::WriteAllText($demoEnvPath, $content + "`n", [Text.UTF8Encoding]::new($false))
}
$composeArguments = @('compose', '--env-file', $demoEnvPath, '-f', (Join-Path $projectRoot 'compose.demo.yaml'))
switch ($Action) {
    { $_ -in 'start', 'start-core' } {
        & docker @composeArguments config --quiet
        if ($LASTEXITCODE -ne 0) { throw 'Invalid demo Compose configuration.' }
        if ($Action -eq 'start-core') {
            & docker @composeArguments up --build -d web scheduler
        } else {
            & docker @composeArguments up --build -d
        }
        if ($LASTEXITCODE -ne 0) { throw 'Demo startup failed. Inspect docker compose logs before retrying.' }
        $portLine = Get-Content -LiteralPath $demoEnvPath | Where-Object { $_ -like 'DEMO_PORT=*' }
        $mailPortLine = Get-Content -LiteralPath $demoEnvPath | Where-Object { $_ -like 'DEMO_MAIL_PORT=*' }
        $webPort = if ($portLine) { $portLine.Substring('DEMO_PORT='.Length) } else { '8080' }
        $mailPort = if ($mailPortLine) { $mailPortLine.Substring('DEMO_MAIL_PORT='.Length) } else { '8025' }
        Write-Host "Website: http://localhost:$webPort ; demo inbox: http://localhost:$mailPort"
        Write-Host 'Accounts: admin@viz-ecom.test ; staff@viz-ecom.test ; employer@viz-ecom.test'
        $passwordLine = Get-Content -LiteralPath $demoEnvPath | Where-Object { $_ -like 'DEMO_PASSWORD=*' }
        if ($env:CI -ne 'true') { Write-Host ('Initial demo password (changed accounts keep their own password): ' + $passwordLine.Substring('DEMO_PASSWORD='.Length)) }
        Write-Host 'Admin/staff normally use Authenticator; the local demo admin password-only option is documented in docs/demo-docker.md. Secrets are in .env.docker (Git ignored).'
    }
    'stop' { & docker @composeArguments stop }
    'status' { & docker @composeArguments ps -a }
    'logs' { & docker @composeArguments logs --tail=80 web worker scheduler setup inspectors signatures }
    'refresh-signatures' { & docker @composeArguments restart signatures-updater }
    'check-backup' {
        $running = @(& docker @composeArguments ps --status running --services)
        $writers = @('web', 'worker', 'scheduler') | Where-Object { $_ -in $running }
        if ($writers.Count -eq 0) { throw 'Start the demo before running the backup rehearsal.' }
        & docker @composeArguments stop @writers
        if ($LASTEXITCODE -ne 0) { throw 'Cannot pause writers before the backup rehearsal.' }
        try {
            & docker @composeArguments run --rm --no-deps backup-check
            if ($LASTEXITCODE -ne 0) { throw 'Database restore rehearsal failed.' }
            & docker @composeArguments run --rm --no-deps storage-check
            if ($LASTEXITCODE -ne 0) { throw 'Private storage restore rehearsal failed.' }
        } finally {
            & docker @composeArguments start @writers
        }
    }
    'check-files' {
        $checkRoot = Join-Path $projectRoot '.runtime/docker-demo/checks'
        New-Item -ItemType Directory -Path $checkRoot -Force | Out-Null
        Add-Type -AssemblyName System.IO.Compression
        $documentPath = Join-Path $checkRoot 'clean.docx'
        $stream = [IO.File]::Create($documentPath)
        $zip = [IO.Compression.ZipArchive]::new($stream, [IO.Compression.ZipArchiveMode]::Create)
        try {
            $parts = @{
                '[Content_Types].xml' = '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>'
                '_rels/.rels' = '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>'
                'word/document.xml' = '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Docker demo document. No personal data.</w:t></w:r></w:p></w:body></w:document>'
            }
            foreach ($name in $parts.Keys) {
                $writer = [IO.StreamWriter]::new($zip.CreateEntry($name).Open(), [Text.UTF8Encoding]::new($false))
                try { $writer.Write($parts[$name]) } finally { $writer.Dispose() }
            }
        } finally { $zip.Dispose(); $stream.Dispose() }
        & docker @composeArguments cp (Join-Path $projectRoot 'tests/Fixtures/pdf/generated/clean-object-stream.pdf') web:/tmp/viz-demo-clean.pdf
        if ($LASTEXITCODE -ne 0) { throw 'Cannot copy the synthetic PDF fixture.' }
        & docker @composeArguments cp $documentPath web:/tmp/viz-demo-clean.docx
        if ($LASTEXITCODE -ne 0) { throw 'Cannot copy the synthetic DOCX fixture.' }
        & docker @composeArguments cp (Join-Path $projectRoot 'docker/demo/file-check.php') web:/tmp/viz-demo-file-check.php
        if ($LASTEXITCODE -ne 0) { throw 'Cannot copy the demo file check.' }
        & docker @composeArguments exec -T web php /tmp/viz-demo-file-check.php /tmp/viz-demo-clean.pdf /tmp/viz-demo-clean.docx
    }
}
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
