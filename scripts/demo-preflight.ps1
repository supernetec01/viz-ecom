function Assert-DemoEnvironment {
    param([string]$EnvPath, [string]$ComposePath)

    $projectName = if ($env:COMPOSE_PROJECT_NAME) { $env:COMPOSE_PROJECT_NAME } else { 'viz-ecom-demo' }
    if (-not (Test-Path -LiteralPath $EnvPath)) {
        $volumes = @(& docker volume ls --quiet --filter "label=com.docker.compose.project=$projectName" --filter 'label=com.docker.compose.volume=database' 2>$null)
        if ($LASTEXITCODE -ne 0) { throw 'Cannot inspect Docker volumes. Start Docker Desktop before retrying.' }
        if ($volumes.Count -gt 0) {
            throw 'An existing demo database volume was found, but this clone has no .env.docker. Copy the original .env.docker from the previous demo folder, then retry. No secrets were regenerated. Do not delete the volume to fix this.'
        }
        return
    }

    # Capture configuration privately: never print JSON containing secrets.
    $configurationJson = & docker compose --env-file $EnvPath -f $ComposePath config --format json 2>$null
    if ($LASTEXITCODE -ne 0) { throw 'Invalid demo Compose configuration. Check the existing .env.docker without sharing its secrets.' }
    try { $configuration = ($configurationJson -join "`n") | ConvertFrom-Json } catch { throw 'Cannot read the demo Compose configuration.' }
    $projectName = $configuration.name
    $expectedPassword = $configuration.services.database.environment.POSTGRES_PASSWORD
    $expectedKey = $configuration.services.web.environment.APP_KEY
    if (-not $expectedPassword -or -not $expectedKey -or -not $projectName) { throw 'Required demo configuration is missing.' }

    foreach ($service in @('database', 'web')) {
        $ids = @(& docker ps --all --quiet --filter "label=com.docker.compose.project=$projectName" --filter "label=com.docker.compose.service=$service" 2>$null)
        if ($LASTEXITCODE -ne 0 -or $ids.Count -gt 1) { throw 'Cannot uniquely identify the existing demo service. No containers were changed.' }
        if ($ids.Count -eq 0) { continue }
        $inspectionJson = & docker inspect --format '{{json .}}' $ids[0] 2>$null
        if ($LASTEXITCODE -ne 0) { throw 'Cannot inspect the existing demo service. No containers were changed.' }
        try { $inspection = ($inspectionJson -join "`n") | ConvertFrom-Json } catch { throw 'Cannot read the existing demo service state.' }
        $startedAt = $inspection.State.StartedAt
        $hasStarted = if ($startedAt -is [DateTime]) { $startedAt.Year -gt 1 } else { $startedAt -and $startedAt -notlike '0001-*' }

        if ($service -eq 'database') {
            if ($inspection.State.Running) {
                # Password travels on stdin, not argv or stdout. Read-only query over TCP
                # checks the real database password, not POSTGRES_PASSWORD on a reused volume.
                $expectedPassword | & docker exec -i $ids[0] sh -ec 'IFS= read -r PGPASSWORD; export PGPASSWORD; exec psql --host=127.0.0.1 --username=viz_ecom_demo --dbname=viz_ecom_demo --no-password --tuples-only --command="SELECT 1" >/dev/null 2>&1' 2>$null | Out-Null
                $matches = $LASTEXITCODE -eq 0
            } else {
                $passwordEntry = @($inspection.Config.Env | Where-Object { $_ -like 'POSTGRES_PASSWORD=*' })
                $matches = $passwordEntry.Count -eq 1 -and $passwordEntry[0].Substring('POSTGRES_PASSWORD='.Length) -ceq $expectedPassword
            }
            if (-not $matches) { throw 'The existing demo database does not match this configuration. Restore the original .env.docker from the previous demo folder and retry. No containers or database passwords were changed.' }
        } elseif ($hasStarted) {
            # A merely Created web container from a failed setup has not used its key.
            $keyEntry = @($inspection.Config.Env | Where-Object { $_ -like 'APP_KEY=*' })
            if ($keyEntry.Count -ne 1 -or $keyEntry[0].Substring('APP_KEY='.Length) -cne $expectedKey) {
                throw 'The existing demo uses a different APP_KEY. Restore the complete original .env.docker to preserve encrypted MFA data. No containers were changed.'
            }
        }
    }
}
