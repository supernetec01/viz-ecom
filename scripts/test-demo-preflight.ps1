$ErrorActionPreference = 'Stop'
$workspaceRoot = Split-Path -Parent $PSScriptRoot
$testRoot = Join-Path $workspaceRoot ('.runtime/demo-preflight-test-' + [Guid]::NewGuid().ToString('N'))
$originalLocation = Get-Location
New-Item -ItemType Directory -Path (Join-Path $testRoot 'scripts') -Force | Out-Null
Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'demo.ps1') -Destination (Join-Path $testRoot 'scripts/demo.ps1')
Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'demo-preflight.ps1') -Destination (Join-Path $testRoot 'scripts/demo-preflight.ps1')
$testEnv = Join-Path $testRoot '.env.docker'
. (Join-Path $PSScriptRoot 'demo-preflight.ps1')

# Built-in PowerShell fixture, no Pester dependency and no Docker mutations.
function docker {
    $arguments = @($args)
    $global:LASTEXITCODE = 0
    switch ($arguments[0]) {
        'volume' { if ($global:demoPreflightFixture.volumeExists) { 'viz-ecom-demo_database' }; return }
        'compose' {
            if ($arguments -contains 'up') { $global:demoPreflightFixture.mutations++; return }
            @{ name = 'viz-ecom-demo'; services = @{ database = @{ environment = @{ POSTGRES_PASSWORD = 'fixture-original-password' } }; web = @{ environment = @{ APP_KEY = 'fixture-original-key' } } } } | ConvertTo-Json -Depth 8
            return
        }
        'ps' {
            if ($arguments -contains 'label=com.docker.compose.service=database' -and $global:demoPreflightFixture.databaseExists) { 'fixture-db' }
            if ($arguments -contains 'label=com.docker.compose.service=web' -and $global:demoPreflightFixture.webExists) { 'fixture-web' }
            return
        }
        'inspect' {
            if ($arguments -contains 'fixture-db') {
                @{ State = @{ Running = $global:demoPreflightFixture.databaseRunning }; Config = @{ Env = @('POSTGRES_PASSWORD=' + $global:demoPreflightFixture.storedPassword) } } | ConvertTo-Json -Depth 5
            } else {
                @{ State = @{ StartedAt = $global:demoPreflightFixture.startedAt }; Config = @{ Env = @('APP_KEY=' + $global:demoPreflightFixture.storedKey) } } | ConvertTo-Json -Depth 5
            }
            return
        }
        'exec' {
            $stdinValues = @($input)
            if ($arguments -contains 'fixture-original-password' -or $stdinValues.Count -ne 1 -or $stdinValues[0] -cne 'fixture-original-password') { throw 'Database password must travel only on stdin.' }
            if (-not $global:demoPreflightFixture.databaseAcceptsPassword) { $global:LASTEXITCODE = 1 }
            return
        }
        default { throw 'Unexpected mock Docker call.' }
    }
}

function Reset-Fixture {
    $global:demoPreflightFixture = @{}
    $global:demoPreflightFixture.volumeExists = $false
    $global:demoPreflightFixture.databaseExists = $false
    $global:demoPreflightFixture.databaseRunning = $true
    $global:demoPreflightFixture.databaseAcceptsPassword = $true
    $global:demoPreflightFixture.webExists = $false
    $global:demoPreflightFixture.startedAt = '2026-12-04T00:00:00Z'
    $global:demoPreflightFixture.storedPassword = 'fixture-original-password'
    $global:demoPreflightFixture.storedKey = 'fixture-original-key'
    $global:demoPreflightFixture.mutations = 0
}
function Assert-Denied([scriptblock]$Action, [string]$ExpectedMessage) {
    $denied = $false
    try { & $Action } catch {
        $denied = $true
        if ($_.Exception.Message -match 'fixture-original-password|fixture-original-key') { throw 'A secret appeared in an error.' }
        if ($_.Exception.Message -notlike "*$ExpectedMessage*") { throw 'Unexpected startup rejection reason.' }
    }
    if (-not $denied -or $global:demoPreflightFixture.mutations -ne 0) { throw 'An unsafe startup was not blocked before mutations.' }
}

try {
    Reset-Fixture
    Assert-DemoEnvironment -EnvPath $testEnv -ComposePath 'fixture-compose'
    if (Test-Path -LiteralPath $testEnv) { throw 'Preflight must not generate an environment file.' }

    $global:demoPreflightFixture.volumeExists = $true
    Assert-Denied { & (Join-Path $testRoot 'scripts/demo.ps1') start *>&1 | Out-Null } 'existing demo database volume'
    if (Test-Path -LiteralPath $testEnv) { throw 'A second clone regenerated secrets for an existing volume.' }

    [IO.File]::WriteAllText($testEnv, 'fixture-only; not real credentials')
    $beforeHash = (Get-FileHash -LiteralPath $testEnv).Hash
    Reset-Fixture
    $global:demoPreflightFixture.databaseExists = $true
    $global:demoPreflightFixture.databaseAcceptsPassword = $false
    Assert-Denied { & (Join-Path $testRoot 'scripts/demo.ps1') start *>&1 | Out-Null } 'does not match this configuration'
    if ((Get-FileHash -LiteralPath $testEnv).Hash -ne $beforeHash) { throw 'Existing configuration changed on rejection.' }

    $global:demoPreflightFixture.databaseAcceptsPassword = $true
    $global:demoPreflightFixture.webExists = $true
    $global:demoPreflightFixture.storedKey = 'different-key'
    Assert-Denied { Assert-DemoEnvironment -EnvPath $testEnv -ComposePath 'fixture-compose' } 'different APP_KEY'

    $global:demoPreflightFixture.storedKey = 'fixture-original-key'
    Assert-DemoEnvironment -EnvPath $testEnv -ComposePath 'fixture-compose'

    $global:demoPreflightFixture.storedPassword = 'stale-container-env'
    Assert-DemoEnvironment -EnvPath $testEnv -ComposePath 'fixture-compose'

    $global:demoPreflightFixture.databaseRunning = $false
    Assert-Denied { Assert-DemoEnvironment -EnvPath $testEnv -ComposePath 'fixture-compose' } 'does not match this configuration'
    $global:demoPreflightFixture.storedPassword = 'fixture-original-password'
    Assert-DemoEnvironment -EnvPath $testEnv -ComposePath 'fixture-compose'

    $global:demoPreflightFixture.databaseRunning = $true
    $global:demoPreflightFixture.storedKey = 'unused-key'
    $global:demoPreflightFixture.startedAt = '0001-01-01T00:00:00Z'
    Assert-DemoEnvironment -EnvPath $testEnv -ComposePath 'fixture-compose'
    Write-Output 'PASS: 9 demo preflight cases; no real Docker changes or secret output.'
} finally {
    Set-Location -LiteralPath $originalLocation
    $resolvedTestRoot = (Resolve-Path -LiteralPath $testRoot).Path
    $expectedPrefix = Join-Path $workspaceRoot '.runtime/demo-preflight-test-'
    if (-not $resolvedTestRoot.StartsWith($expectedPrefix, [StringComparison]::OrdinalIgnoreCase)) { throw 'Unexpected fixture cleanup path.' }
    Remove-Item -LiteralPath $resolvedTestRoot -Recurse -Force
}
