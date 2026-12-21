# Testes do dev.ps1 (Pester 5). Carrega só as funções testadas pelo AST,
# sem executar o script (que subiria a stack).
BeforeAll {
    $erros = $null
    $ast = [System.Management.Automation.Language.Parser]::ParseFile(
        (Join-Path $PSScriptRoot '..' 'dev.ps1'), [ref]$null, [ref]$erros)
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

    It 'comando nativo que escreve no stderr e sai com erro devolve Ok falso, sem exceção' {
        { $script:r = Invoke-Sondagem { sh -c 'echo falhou >&2; exit 3' } } | Should -Not -Throw
        $script:r.Ok | Should -BeFalse
    }

    It 'comando nativo com sucesso devolve Ok verdadeiro e a saída' {
        $r = Invoke-Sondagem { sh -c 'echo aviso >&2; echo pronto' }
        $r.Ok | Should -BeTrue
        $r.Saida | Should -Be 'pronto'
    }
}

Describe 'Find-EcoService' {
    It 'acha o serviço na pasta irmã quando ela tem compose.yaml' {
        New-Item -ItemType Directory -Path (Join-Path $TestDrive 'agenda-api') | Out-Null
        New-Item -ItemType File -Path (Join-Path $TestDrive 'agenda-api' 'compose.yaml') | Out-Null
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
