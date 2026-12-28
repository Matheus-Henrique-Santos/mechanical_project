# Testes do dev.ps1 (Pester 5), no Windows PowerShell 5.1 e no PowerShell 7 (Linux e Windows).
# Carrega só as funções testadas pelo AST, sem executar o script (que subiria a stack); os
# casos "ajuda" e "sem Docker" rodam o script de verdade num processo filho.
# Este arquivo tem BOM: sem ele o 5.1 leria os acentos como ANSI.
BeforeAll {
    $script:DevPs1 = Join-Path (Join-Path $PSScriptRoot '..') 'dev.ps1'
    # $IsWindows não existe no 5.1 (que só roda no Windows).
    $script:EhWindows = [System.Environment]::OSVersion.Platform -eq 'Win32NT'

    # Roda o dev.ps1 no mesmo PowerShell deste teste (powershell.exe 5.1 ou pwsh), com um
    # PATH sem nenhuma pasta que tenha o docker. Devolve a saída inteira e o código de saída.
    function Invoke-DevPs1SemDocker([string[]] $Argumentos) {
        $exe = (Get-Process -Id $PID).Path
        $nomes = @('docker', 'docker.exe', 'docker.cmd', 'docker.bat')
        $separador = [System.IO.Path]::PathSeparator
        $semDocker = @($env:PATH -split [regex]::Escape($separador) | Where-Object {
                $pasta = $_
                $pasta -and -not ($nomes | Where-Object { Test-Path -LiteralPath (Join-Path $pasta $_) -PathType Leaf })
            }) -join $separador
        $parametros = @('-NoProfile')
        if ($script:EhWindows) { $parametros += @('-ExecutionPolicy', 'Bypass') }
        $parametros += @('-File', $script:DevPs1) + $Argumentos
        $pathAntes = $env:PATH
        $ErrorActionPreference = 'Continue'
        try {
            $env:PATH = $semDocker
            $saida = & $exe @parametros 2>&1 | Out-String
            $codigo = $LASTEXITCODE
        } finally {
            $env:PATH = $pathAntes
        }
        return @{ Saida = $saida; Codigo = $codigo }
    }

    $erros = $null
    $ast = [System.Management.Automation.Language.Parser]::ParseFile($script:DevPs1, [ref]$null, [ref]$erros)
    foreach ($nome in 'Invoke-Sondagem', 'Find-EcoService', 'Set-EnvFileValue', 'Get-ValidateArguments') {
        $funcao = $ast.Find({
                param($no)
                $no -is [System.Management.Automation.Language.FunctionDefinitionAst] -and $no.Name -eq $nome
            }.GetNewClosure(), $true)
        if (-not $funcao) { throw "Função $nome não encontrada no dev.ps1" }
        . ([scriptblock]::Create($funcao.Extent.Text))
    }
}

Describe 'Invoke-Sondagem' {
    BeforeEach { $ErrorActionPreference = 'Stop' }

    It 'comando inexistente devolve Ok falso, sem exceção' {
        { $script:r = Invoke-Sondagem { comando-que-nao-existe-xyz --versao } } | Should -Not -Throw
        $script:r.Ok | Should -BeFalse
    }

    # cmd no Windows, sh no Linux: o caso que importa é o stderr de um comando nativo no 5.1.
    It 'comando nativo que escreve no stderr e sai com erro devolve Ok falso, sem exceção' {
        $falha = if ($EhWindows) { { cmd /c 'echo falhou 1>&2 & exit /b 3' } } else { { sh -c 'echo falhou >&2; exit 3' } }
        { $script:r = Invoke-Sondagem $falha } | Should -Not -Throw
        $script:r.Ok | Should -BeFalse
    }

    It 'comando nativo com sucesso devolve Ok verdadeiro e a saída' {
        $sucesso = if ($EhWindows) { { cmd /c 'echo aviso 1>&2& echo pronto' } } else { { sh -c 'echo aviso >&2; echo pronto' } }
        $r = Invoke-Sondagem $sucesso
        $r.Ok | Should -BeTrue
        $r.Saida | Should -Be 'pronto'
    }
}

Describe 'Find-EcoService' {
    It 'acha o serviço na pasta irmã quando ela tem compose.yaml' {
        New-Item -ItemType Directory -Path (Join-Path $TestDrive 'agenda-api') | Out-Null
        New-Item -ItemType File -Path (Join-Path (Join-Path $TestDrive 'agenda-api') 'compose.yaml') | Out-Null
        $r = Find-EcoService 'agenda-api' $TestDrive
        $r.Status | Should -Be 'Found'
        $r.Dir | Should -Be (Join-Path $TestDrive 'agenda-api')
    }

    It 'pasta inexistente fica Missing (o script clona)' {
        (Find-EcoService 'notifica-api' $TestDrive).Status | Should -Be 'Missing'
    }

    It 'pasta sem compose.yaml fica Invalid (não clona por cima)' {
        New-Item -ItemType Directory -Path (Join-Path $TestDrive 'doc-forge') | Out-Null
        (Find-EcoService 'doc-forge' $TestDrive).Status | Should -Be 'Invalid'
    }

    It 'sem base usa a pasta pai (..)' {
        (Find-EcoService 'doc-forge' '').Dir | Should -Be (Join-Path '..' 'doc-forge')
    }
}

Describe 'Set-EnvFileValue' {
    BeforeEach { $arquivo = Join-Path $TestDrive '.env' }

    It 'troca só a linha da variável e mantém as outras (e os acentos)' {
        [System.IO.File]::WriteAllLines($arquivo, [string[]] @('APP_NAME="Oficina São João"', 'AGENDA_API_WEBHOOK_SECRET=whsec_velho', 'APP_PORT=8030'))
        Set-EnvFileValue 'AGENDA_API_WEBHOOK_SECRET' 'whsec_novo' $arquivo
        [System.IO.File]::ReadAllLines($arquivo) | Should -Be @('APP_NAME="Oficina São João"', 'AGENDA_API_WEBHOOK_SECRET=whsec_novo', 'APP_PORT=8030')
    }

    It 'acrescenta a variável que não existe' {
        [System.IO.File]::WriteAllLines($arquivo, [string[]] @('APP_PORT=8030'))
        Set-EnvFileValue 'AGENDA_API_WEBHOOK_SECRET' 'whsec_x' $arquivo
        [System.IO.File]::ReadAllLines($arquivo) | Should -Be @('APP_PORT=8030', '', 'AGENDA_API_WEBHOOK_SECRET=whsec_x')
    }

    It 'não confunde prefixos (FOO não troca FOO_BAR)' {
        [System.IO.File]::WriteAllLines($arquivo, [string[]] @('FOO_BAR=1'))
        Set-EnvFileValue 'FOO' '2' $arquivo
        [System.IO.File]::ReadAllLines($arquivo) | Should -Be @('FOO_BAR=1', '', 'FOO=2')
    }

    It 'grava UTF-8 sem BOM (o Docker Compose leria o BOM como parte do nome)' {
        [System.IO.File]::WriteAllLines($arquivo, [string[]] @('A=1'))
        Set-EnvFileValue 'A' '2' $arquivo
        $bytes = [System.IO.File]::ReadAllBytes($arquivo)
        $bytes[0] | Should -Be ([byte][char]'A')
    }
}

Describe 'Get-ValidateArguments' {
    It 'so o Torque: chama o validate.mjs com a URL local' {
        $r = Get-ValidateArguments '' 'http://localhost:8030'
        $r | Should -Be @('e2e/validate.mjs', '--base-url', 'http://localhost:8030')
    }

    It 'Eco acrescenta --eco e respeita a porta do .env' {
        $r = Get-ValidateArguments 'Eco' 'http://localhost:9123'
        $r | Should -Be @('e2e/validate.mjs', '--base-url', 'http://localhost:9123', '--eco')
    }

    It 'devolve um array mesmo sem o modo (o splatting do node nao quebra)' {
        (Get-ValidateArguments '' 'http://x').GetType().IsArray | Should -BeTrue
        (Get-ValidateArguments '' 'http://x').Count | Should -Be 3
    }

    It 'grava video com Validate Video, com -Video e junto com o Eco' {
        (Get-ValidateArguments 'Video' 'http://x') -join ' ' | Should -Be 'e2e/validate.mjs --base-url http://x --video'
        (Get-ValidateArguments '' 'http://x' $true) -join ' ' | Should -Be 'e2e/validate.mjs --base-url http://x --video'
        (Get-ValidateArguments 'Eco' 'http://x' $true) -join ' ' | Should -Be 'e2e/validate.mjs --base-url http://x --eco --video'
        (Get-ValidateArguments 'Eco' 'http://x') -join ' ' | Should -Not -Match 'video'
    }
}

Describe 'dev.ps1 no Windows PowerShell 5.1' {
    It 'o arquivo é só ASCII ou começa com BOM (o 5.1 lê UTF-8 sem BOM como ANSI)' {
        $bytes = [System.IO.File]::ReadAllBytes($DevPs1)
        $temBom = $bytes.Length -ge 3 -and $bytes[0] -eq 0xEF -and $bytes[1] -eq 0xBB -and $bytes[2] -eq 0xBF
        $foraDoAscii = @($bytes | Where-Object { $_ -gt 0x7F }).Count
        ($temBom -or $foraDoAscii -eq 0) | Should -BeTrue -Because "achei $foraDoAscii bytes fora do ASCII sem BOM"
    }

    It 'não usa sintaxe que só existe no PowerShell 7 (??, ?., ternário, &&, ||, -Parallel)' {
        $tokens = $null
        $erros = $null
        [System.Management.Automation.Language.Parser]::ParseFile($DevPs1, [ref]$tokens, [ref]$erros) | Out-Null
        $erros | Should -BeNullOrEmpty
        # No 5.1 esses operadores já são erro de parse; no 7 aparecem como tokens próprios.
        $so7 = @('QuestionMark', 'QuestionDot', 'QuestionLBracket', 'QuestionQuestion', 'QuestionQuestionEquals', 'AndAnd', 'OrOr')
        $proibidos = @($tokens | Where-Object { "$($_.Kind)" -in $so7 -or ("$($_.Kind)" -eq 'Parameter' -and $_.Text -eq '-Parallel') })
        @($proibidos | ForEach-Object { "linha $($_.Extent.StartLineNumber): $($_.Text)" }) | Should -BeNullOrEmpty
    }

    It 'Help mostra os comandos e sai com 0, mesmo sem o Docker' {
        $r = Invoke-DevPs1SemDocker @('help')
        $r.Codigo | Should -Be 0
        $r.Saida | Should -Match 'Torque local no Windows'
        $r.Saida | Should -Match 'dev\.ps1 Eco'
        $r.Saida | Should -Not -Match 'Docker Desktop nao encontrado'
    }

    It 'sem o Docker no PATH: mensagem clara, código de saída 1 e nenhum stack trace' {
        $r = Invoke-DevPs1SemDocker @()
        $r.Codigo | Should -Be 1
        $r.Saida | Should -Match 'ERRO: Docker Desktop nao encontrado'
        $r.Saida | Should -Match 'docker\.com/products/docker-desktop'
        $r.Saida | Should -Not -Match 'CategoryInfo|FullyQualifiedErrorId|ScriptStackTrace|At line|At .+dev\.ps1:\d+'
    }
}
