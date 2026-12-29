#Requires -Version 5.1
# Torque local no Windows com Docker Desktop (backend WSL2), em um comando:
#   .\dev.ps1                 sobe a stack (o mesmo que -Acao Up)
#   .\dev.ps1 -Acao Down      para a stack (o banco e mantido)
#   .\dev.ps1 -Acao Reset     apaga o banco e sobe de novo do zero (pede confirmacao; -Sim pula)
#   .\dev.ps1 -Acao Logs      acompanha os logs (ex.: -Acao Logs -Servico queue)
#   .\dev.ps1 -Acao Status    mostra os containers e se o app responde
#   .\dev.ps1 Eco [Up|Down|Status]  Torque ligado a agenda-api, notifica-api e doc-forge
#   .\dev.ps1 Eco -Obs        (ou Eco Obs) idem, com Prometheus (127.0.0.1:9090) e o painel no Grafana (127.0.0.1:3300)
#       (procura ..\agenda-api, ..\notifica-api e ..\doc-forge, ou $env:ECO_DIR; clona o que faltar)
#   .\dev.ps1 Validate [Eco]  sobe se preciso e roda os fluxos e2e (prints e relatorio em validacao\)
#   .\dev.ps1 Validate Video  idem, gravando um video por fluxo para assistir depois (com Eco: Validate Eco -Video)
#   .\dev.ps1 Help            mostra esta ajuda (nao precisa do Docker)
# Roda no Windows PowerShell 5.1 (o que vem no Windows 10/11) e no PowerShell 7.x.
# Se o PowerShell bloquear scripts: powershell -ExecutionPolicy Bypass -File .\dev.ps1
# Portas: APP_PORT e MAILPIT_PORT no .env (padrao 8030 e 8055), ou antes de rodar:
#   $env:APP_PORT = '9000'; .\dev.ps1
param(
    [Parameter(Position = 0)]
    [ValidateSet('Up', 'Down', 'Reset', 'Logs', 'Status', 'Eco', 'Validate', 'Help')]
    [string] $Acao = 'Up',
    # Eco: Up (padrao), Down ou Status. Validate: vazio (so o Torque), Eco ou Video.
    [Parameter(Position = 1)]
    [Alias('EcoAcao')]
    [ValidateSet('Up', 'Down', 'Status', 'Eco', 'Video', 'Obs')]
    [string] $SubAcao,
    [string] $Servico,
    [switch] $Sim,
    [switch] $Video,
    # Eco Up: sobe tambem o Prometheus e o Grafana (perfil obs do compose.eco.yaml).
    [switch] $Obs
)

# Este arquivo fica so em ASCII (o 5.1 le script UTF-8 sem BOM como ANSI e quebra acentos e
# aspas); tests/dev.Tests.ps1 e o job dev-ps1-windows do CI conferem.
$ErrorActionPreference = 'Stop'
Set-Location -Path $PSScriptRoot
$ScriptFile = $PSCommandPath

function Fail([string] $Message) {
    Write-Host "ERRO: $Message" -ForegroundColor Red
    exit 1
}

# No Windows PowerShell 5.1, o stderr de um comando nativo redirecionado vira
# erro (NativeCommandError) e, com ErrorActionPreference = Stop, derruba o
# script antes da mensagem amigavel. As sondagens rodam com Continue e decidem
# so pelo codigo de saida (comando inexistente tambem conta como falha).
function Invoke-Sondagem([scriptblock] $Bloco) {
    $ErrorActionPreference = 'Continue'
    $global:LASTEXITCODE = -1
    try {
        $saida = & $Bloco 2> $null
    } catch {
        return @{ Ok = $false; Saida = $null }
    }
    return @{ Ok = ($LASTEXITCODE -eq 0); Saida = $saida }
}

# Mesma precedencia do Docker Compose: variavel de ambiente > .env > padrao do compose.yaml.
function Get-EnvFileValue([string] $Name) {
    if (-not (Test-Path '.env')) { return $null }
    $line = Get-Content '.env' | Where-Object { $_ -match "^$Name=" } | Select-Object -Last 1
    if ($line) { return ($line -replace "^$Name=", '').Trim().Trim('"', "'") }
    return $null
}

function Resolve-Port([string] $Name, [string] $Default) {
    $fromShell = [Environment]::GetEnvironmentVariable($Name)
    if ($fromShell) { return $fromShell }
    $fromFile = Get-EnvFileValue $Name
    if ($fromFile) { return $fromFile }
    return $Default
}

function Test-PortInUse([int] $Port) {
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $connect = $client.BeginConnect('127.0.0.1', $Port, $null, $null)
        if ($connect.AsyncWaitHandle.WaitOne(500) -and $client.Connected) { return $true }
        return $false
    } catch {
        return $false
    } finally {
        $client.Close()
    }
}

function Test-AppAnswer {
    try {
        Invoke-WebRequest -Uri "$Url/up" -UseBasicParsing -TimeoutSec 5 | Out-Null
        return $true
    } catch {
        return $false
    }
}

function Start-Stack {
    # Se a stack deste projeto ja esta no ar, as portas sao dela; senao precisam estar livres.
    $running = (Invoke-Sondagem { docker compose ps --status running -q app }).Saida
    if (-not $running) {
        foreach ($port in @($AppPort, $MailPort)) {
            if (Test-PortInUse ([int] $port)) {
                $owner = docker ps --filter "publish=$port" --format '{{.Names}}' | Select-Object -First 1
                $who = if ($owner) { "pelo container '$owner'" } else { 'por outro processo' }
                Fail "A porta $port esta em uso $who. Pare quem esta usando ou escolha outra porta no .env (APP_PORT / MAILPIT_PORT)."
            }
        }
    }

    Write-Host 'Subindo a stack (app, fila, agendador, PostgreSQL e Mailpit). A primeira vez demora alguns minutos...'
    docker compose up -d --build --wait --wait-timeout 600
    if ($LASTEXITCODE -ne 0) {
        docker compose logs --tail=80 app
        Fail 'A stack nao ficou saudavel. Veja os logs acima.'
    }

    # O app migra e semeia ao subir; o healthcheck so fica verde depois disso.
    for ($i = 0; $i -lt 60; $i++) {
        if (Test-AppAnswer) {
            Write-Host ''
            Write-Host "Pronto: $Url" -ForegroundColor Green
            Write-Host 'Login:  Matheus / 123   (ou demo@torque.test / password)'
            Write-Host "E-mails: http://localhost:$MailPort"
            Write-Host 'Parar:  .\dev.ps1 -Acao Down    (apagar o banco e recomecar: .\dev.ps1 -Acao Reset)'
            return
        }
        Start-Sleep -Seconds 2
    }

    docker compose logs --tail=80 app
    Fail "O app nao respondeu em $Url/up. Veja os logs acima."
}

# ---------------------------------------------------------------------------
# Modo ecossistema (mesmo fluxo do ./dev.sh eco): os tres servicos sobem pelos proprios
# compose.yaml, entram na rede Docker "eco" com os apelidos que o compose.eco.yaml usa
# (agenda, notifica, docforge) e o Torque sobe por cima com os drivers reais.
# Rodar de novo nao duplica o webhook nem troca o segredo.
# ---------------------------------------------------------------------------
$EcoServices = [ordered]@{ 'agenda-api' = 'agenda'; 'notifica-api' = 'notifica'; 'doc-forge' = 'docforge' }
$TorqueWebhookUrl = 'http://torque/api/webhooks/agenda'

# Onde esta o servico: Found (tem compose.yaml), Missing (pasta nao existe, da para clonar)
# ou Invalid (a pasta existe mas nao e o servico; nao clonamos por cima).
function Find-EcoService([string] $Service, [string] $Base) {
    if (-not $Base) { $Base = '..' }
    $dir = Join-Path $Base $Service
    if (Test-Path -LiteralPath (Join-Path $dir 'compose.yaml') -PathType Leaf) {
        return @{ Dir = $dir; Status = 'Found' }
    }
    if (Test-Path -LiteralPath $dir) { return @{ Dir = $dir; Status = 'Invalid' } }
    return @{ Dir = $dir; Status = 'Missing' }
}

# Grava/atualiza NOME=valor no .env sem mexer nas outras linhas (UTF-8 sem BOM, que o
# Docker Compose le; o Set-Content do PowerShell 5.1 gravaria com BOM).
function Set-EnvFileValue([string] $Name, [string] $Value, [string] $Path = '.env') {
    $full = $ExecutionContext.SessionState.Path.GetUnresolvedProviderPathFromPSPath($Path)
    $utf8 = New-Object System.Text.UTF8Encoding $false
    $lines = @()
    if (Test-Path -LiteralPath $full) { $lines = @([System.IO.File]::ReadAllLines($full, $utf8)) }
    $pattern = "^$([regex]::Escape($Name))="
    $found = $false
    $result = New-Object System.Collections.Generic.List[string]
    foreach ($line in $lines) {
        if ($line -match $pattern) {
            $result.Add("$Name=$Value")
            $found = $true
        } else {
            $result.Add($line)
        }
    }
    if (-not $found) {
        $result.Add('')
        $result.Add("$Name=$Value")
    }
    [System.IO.File]::WriteAllLines($full, $result.ToArray(), $utf8)
}

function Get-EcoBase {
    if ($env:ECO_DIR) { return $env:ECO_DIR }
    return '..'
}

# compose de um servico sem APP_PORT/MAILPIT_PORT do Torque: valeriam tambem na
# interpolacao do compose.yaml dele e o fariam publicar a porta 8030.
function Invoke-ServiceCompose([string] $File, [string[]] $Arguments) {
    $saved = @{ APP_PORT = $env:APP_PORT; MAILPIT_PORT = $env:MAILPIT_PORT }
    Remove-Item Env:APP_PORT, Env:MAILPIT_PORT -ErrorAction SilentlyContinue
    try {
        docker compose -f $File @Arguments
    } finally {
        $env:APP_PORT = $saved.APP_PORT
        $env:MAILPIT_PORT = $saved.MAILPIT_PORT
    }
}

# compose do Torque com os servicos; ps/down funcionam mesmo antes de existir o segredo do webhook.
function Invoke-TorqueEcoCompose([string[]] $Arguments) {
    $hadSecret = [bool] $env:AGENDA_API_WEBHOOK_SECRET
    if (-not $hadSecret) {
        $fromFile = Get-EnvFileValue 'AGENDA_API_WEBHOOK_SECRET'
        $env:AGENDA_API_WEBHOOK_SECRET = if ($fromFile) { $fromFile } else { 'nenhum' }
    }
    try {
        docker compose -f compose.yaml -f compose.eco.yaml @Arguments
    } finally {
        if (-not $hadSecret) { Remove-Item Env:AGENDA_API_WEBHOOK_SECRET -ErrorAction SilentlyContinue }
    }
}

function Get-EcoServiceDir([string] $Service) {
    $found = Find-EcoService $Service (Get-EcoBase)
    if ($found.Status -eq 'Invalid') {
        Fail "A pasta $($found.Dir) existe mas nao tem compose.yaml. Aponte `$env:ECO_DIR para onde estao os servicos."
    }
    if ($found.Status -eq 'Missing') {
        if (-not (Get-Command git -ErrorAction SilentlyContinue)) {
            Fail "git nao encontrado (preciso clonar $Service). Instale com 'winget install Git.Git'."
        }
        Write-Host "Clonando $Service em $($found.Dir) ..."
        $clone = Invoke-Sondagem { git clone --depth 1 "https://github.com/Matheus-Henrique-Santos/$Service.git" $found.Dir }
        if (-not $clone.Ok) { Fail "Nao consegui clonar $Service em $($found.Dir)." }
    }
    return $found.Dir
}

function Register-EcoIntegration {
    $agenda = 'http://127.0.0.1:8110'
    $auth = @{ Authorization = 'Bearer ag_dev_matheus_123' }
    try {
        # Webhook do cancelamento: reaproveita o existente se o segredo dele esta no .env;
        # senao (1a vez ou .env novo) remove os antigos desta URL e cadastra outro.
        $secret = Get-EnvFileValue 'AGENDA_API_WEBHOOK_SECRET'
        # A lista traz tambem os desativados (DELETE so desativa): contam apenas os ativos.
        $list = Invoke-RestMethod -Uri "$agenda/v1/webhooks" -Headers $auth
        $ids = @($list.data | Where-Object { $_.url -eq $TorqueWebhookUrl -and $_.active -ne $false } | ForEach-Object { $_.id })
        if ($ids.Count -gt 0 -and $secret -like 'whsec_*') {
            Write-Host 'Webhook da agenda-api ja cadastrado.'
        } else {
            foreach ($id in $ids) { Invoke-RestMethod -Method Delete -Uri "$agenda/v1/webhooks/$id" -Headers $auth | Out-Null }
            $body = @{ url = $TorqueWebhookUrl; events = @('booking.cancelled') } | ConvertTo-Json -Compress
            $created = Invoke-RestMethod -Method Post -Uri "$agenda/v1/webhooks" -Headers $auth -ContentType 'application/json' -Body $body
            if ($created.secret -notlike 'whsec_*') { Fail 'A agenda-api nao devolveu o segredo do webhook.' }
            Set-EnvFileValue 'AGENDA_API_WEBHOOK_SECRET' $created.secret
            Write-Host 'Webhook da agenda-api cadastrado (segredo gravado no .env).'
        }

        # PUT e idempotente: cria ou atualiza o template do lembrete de revisao. Acentos em
        # \u porque o Windows PowerShell 5.1 le este arquivo como ANSI.
        $template = '{"subject":"Revis\u00e3o do {{.vehicle}}","text":"Ol\u00e1, {{.customer_name}}! {{.reason}}: {{.due}}. {{.workshop_name}} {{.workshop_phone}}","html":"<p>Ol\u00e1, <b>{{.customer_name}}</b>!</p><p>{{.reason}}: {{.due}}.</p><p>{{.workshop_name}} \u00b7 {{.workshop_phone}}</p>"}'
        Invoke-RestMethod -Method Put -Uri 'http://127.0.0.1:8090/v1/templates/service_reminder' `
            -Headers @{ Authorization = 'Bearer nt_dev_matheus_123' } -ContentType 'application/json' -Body $template | Out-Null
    } catch {
        Fail "Falha ao cadastrar o webhook/template nos servicos: $($_.Exception.Message)"
    }
}

function Start-Eco([bool] $WithObs = $false) {
    if (-not (Invoke-Sondagem { docker network inspect eco }).Ok) {
        docker network create eco | Out-Null
        if ($LASTEXITCODE -ne 0) { Fail 'Nao consegui criar a rede Docker "eco".' }
    }

    Write-Host 'Subindo agenda-api, notifica-api e doc-forge (a primeira vez demora alguns minutos)...'
    foreach ($service in $EcoServices.Keys) {
        $dir = Get-EcoServiceDir $service
        Invoke-ServiceCompose (Join-Path $dir 'compose.yaml') @('up', '-d', '--build', '--wait', '--wait-timeout', '600')
        if ($LASTEXITCODE -ne 0) { Fail "$service nao ficou saudavel. Veja: .\dev.ps1 Eco Status" }
    }

    foreach ($service in $EcoServices.Keys) {
        $file = Join-Path (Find-EcoService $service (Get-EcoBase)).Dir 'compose.yaml'
        $container = Invoke-ServiceCompose $file @('ps', '-q', 'api') | Select-Object -First 1
        if (-not $container) { Fail "O container 'api' de $service nao esta rodando." }
        $networks = docker inspect -f '{{json .NetworkSettings.Networks}}' $container
        if ($networks -notmatch '"eco"') {
            docker network connect --alias $EcoServices[$service] eco $container
            if ($LASTEXITCODE -ne 0) { Fail "Nao consegui ligar $service a rede eco." }
        }
    }

    Register-EcoIntegration

    $profileArgs = @()
    if ($WithObs) {
        $profileArgs = @('--profile', 'obs')
        Write-Host 'Subindo o Torque com os drivers dos servicos, o Prometheus e o Grafana...'
    } else {
        Write-Host 'Subindo o Torque com os drivers dos servicos...'
    }
    docker compose -f compose.yaml -f compose.eco.yaml @profileArgs up -d --build --wait --wait-timeout 600
    if ($LASTEXITCODE -ne 0) {
        docker compose -f compose.yaml -f compose.eco.yaml logs --tail=80 app
        Fail 'O Torque nao ficou saudavel. Veja os logs acima.'
    }
    $grafana = "http://localhost:$(Resolve-Port 'GRAFANA_PORT' '3300')"
    $prometheus = "http://localhost:$(Resolve-Port 'PROMETHEUS_PORT' '9090')"
    if ($WithObs) {
        $answered = $false
        for ($i = 0; $i -lt 60 -and -not $answered; $i++) {
            try {
                Invoke-WebRequest -Uri "$grafana/api/health" -UseBasicParsing -TimeoutSec 5 | Out-Null
                $answered = $true
            } catch {
                Start-Sleep -Seconds 2
            }
        }
        if (-not $answered) { Fail "O Grafana nao respondeu em $grafana. Veja: docker compose -f compose.yaml -f compose.eco.yaml logs grafana" }
    }
    for ($i = 0; $i -lt 60; $i++) {
        if (Test-AppAnswer) {
            Write-Host ''
            Write-Host "Pronto (ecossistema): $Url   login Matheus / 123" -ForegroundColor Green
            Write-Host '  agenda-api    http://localhost:8110/docs    chave ag_dev_matheus_123'
            Write-Host '  notifica-api  http://localhost:8090/docs    chave nt_dev_matheus_123   e-mails: http://localhost:8095'
            Write-Host '  doc-forge     http://localhost:8100/docs    chave df_dev_matheus_123'
            Write-Host "  E-mails do proprio Torque: http://localhost:$MailPort"
            if ($WithObs) {
                Write-Host "  Painel (Grafana)  $grafana   so leitura; editar: login Matheus / 123"
                Write-Host "  Prometheus        $prometheus/targets"
            }
            Write-Host 'Parar tudo: .\dev.ps1 Eco Down'
            return
        }
        Start-Sleep -Seconds 2
    }
    docker compose -f compose.yaml -f compose.eco.yaml logs --tail=80 app
    Fail "O app nao respondeu em $Url/up. Veja os logs acima."
}

function Stop-Eco {
    Invoke-TorqueEcoCompose @('--profile', 'obs', 'down')
    foreach ($service in $EcoServices.Keys) {
        $found = Find-EcoService $service (Get-EcoBase)
        if ($found.Status -eq 'Found') { Invoke-ServiceCompose (Join-Path $found.Dir 'compose.yaml') @('down') }
    }
    Invoke-Sondagem { docker network rm eco } | Out-Null
    Write-Host 'Ecossistema parado. Os bancos foram mantidos; .\dev.ps1 Eco sobe de novo.'
}

function Show-EcoStatus {
    $ok = $true
    foreach ($service in $EcoServices.Keys) {
        $found = Find-EcoService $service (Get-EcoBase)
        $running = $null
        if ($found.Status -eq 'Found') {
            $file = Join-Path $found.Dir 'compose.yaml'
            $running = (Invoke-Sondagem { Invoke-ServiceCompose $file @('ps', '--status', 'running', '-q', 'api') }).Saida
        }
        if ($running) {
            Write-Host "${service}: rodando ($($found.Dir))"
        } else {
            Write-Host "${service}: parado" -ForegroundColor Yellow
            $ok = $false
        }
    }
    Invoke-TorqueEcoCompose @('--profile', 'obs', 'ps') | Out-Host
    if (Test-AppAnswer) {
        Write-Host "Torque respondendo em $Url" -ForegroundColor Green
    } else {
        Write-Host "Torque nao esta respondendo em $Url" -ForegroundColor Yellow
        $ok = $false
    }
    return $ok
}

# Argumentos do node para a validacao (e2e\validate.mjs instala o Playwright na 1a vez,
# roda a suite e2e do CI contra a URL e grava validacao\<data>\).
function Get-ValidateArguments([string] $Modo, [string] $BaseUrl, [bool] $ComVideo = $false) {
    $arguments = @('e2e/validate.mjs', '--base-url', $BaseUrl)
    if ($Modo -eq 'Eco') { $arguments += '--eco' }
    if ($ComVideo -or $Modo -eq 'Video') { $arguments += '--video' }
    return , $arguments
}

function Invoke-Validate([string] $Modo, [bool] $ComVideo) {
    if ($Modo -and $Modo -notin @('Eco', 'Video')) { Fail 'Use: .\dev.ps1 Validate [Eco|Video] [-Video]' }
    if (-not (Get-Command node -ErrorAction SilentlyContinue)) {
        Fail "Node.js nao encontrado (a validacao usa o Playwright). Instale o Node 20+ com 'winget install OpenJS.NodeJS.LTS' e abra outro terminal."
    }
    if ($Modo -eq 'Eco') {
        if (-not (Show-EcoStatus)) { Start-Eco }
    } elseif (-not (Test-AppAnswer)) {
        Start-Stack
    }
    $arguments = Get-ValidateArguments $Modo $Url $ComVideo
    & node @arguments
    exit $LASTEXITCODE
}

# A ajuda e o comentario do topo deste arquivo (uma fonte so).
function Show-Help {
    foreach ($line in [System.IO.File]::ReadAllLines($ScriptFile)) {
        if ($line -match '^#Requires') { continue }
        if ($line -notmatch '^#') { break }
        Write-Host ($line -replace '^# ?', '')
    }
}

if ($Acao -eq 'Help') {
    Show-Help
    exit 0
}

if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
    Fail 'Docker Desktop nao encontrado (comando docker fora do PATH). Instale o Docker Desktop (https://www.docker.com/products/docker-desktop/) com o backend WSL2.'
}

if (-not (Invoke-Sondagem { docker compose version }).Ok) { Fail "Docker Compose v2 nao encontrado ('docker compose'). Atualize o Docker Desktop." }

if (-not (Invoke-Sondagem { docker info }).Ok) { Fail 'O Docker Desktop nao esta rodando. Abra-o, espere ficar "running" e tente de novo.' }

if (-not (Test-Path '.env')) {
    Copy-Item '.env.example' '.env'
    Write-Host 'Criado .env a partir do .env.example.'
}

$AppPort = Resolve-Port 'APP_PORT' '8030'
$MailPort = Resolve-Port 'MAILPIT_PORT' '8055'
$env:APP_PORT = $AppPort
$env:MAILPIT_PORT = $MailPort
$Url = "http://localhost:$AppPort"

switch ($Acao) {
    'Up' {
        Start-Stack
    }
    'Down' {
        docker compose down
        Write-Host 'Stack parada. O banco foi mantido; .\dev.ps1 sobe de novo.'
    }
    'Reset' {
        if (-not $Sim) {
            $answer = Read-Host 'Isso APAGA o banco local do Torque (volume do PostgreSQL) e recria os dados de exemplo. Continuar? [s/N]'
            if ($answer -notmatch '^(s|sim)$') {
                Write-Host 'Nada foi apagado.'
                exit 0
            }
        }
        docker compose down -v --remove-orphans
        Start-Stack
    }
    'Logs' {
        if ($Servico) { docker compose logs -f --tail=100 $Servico } else { docker compose logs -f --tail=100 }
    }
    'Eco' {
        switch ($SubAcao) {
            { -not $_ -or $_ -eq 'Up' } { Start-Eco ([bool] $Obs) }
            'Obs' { Start-Eco $true }
            'Down' { Stop-Eco }
            'Status' { if (-not (Show-EcoStatus)) { exit 1 } }
            default { Fail 'Use: .\dev.ps1 Eco [Up|Down|Status] [-Obs]' }
        }
    }
    'Validate' {
        Invoke-Validate $SubAcao ([bool] $Video)
    }
    'Status' {
        docker compose ps
        if (Test-AppAnswer) {
            Write-Host "App respondendo em $Url" -ForegroundColor Green
        } else {
            Write-Host "App nao esta respondendo em $Url (.\dev.ps1 para subir)." -ForegroundColor Yellow
            exit 1
        }
    }
}
