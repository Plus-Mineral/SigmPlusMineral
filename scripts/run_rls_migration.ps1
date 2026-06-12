<#
Run RLS migration, backfill and tests script

Usage: execute this script in PowerShell on the machine that has psql/mysql clients installed.
It will prompt for DB type, host, port, user, database and password and run the migration files from the
`migrations/` folder. Always run on a test/homolog environment first and keep backups.
#>

function Read-Password([string]$prompt = "Password") {
    $sec = Read-Host -AsSecureString "$prompt"
    $ptr = [System.Runtime.InteropServices.Marshal]::SecureStringToBSTR($sec)
    try { [System.Runtime.InteropServices.Marshal]::PtrToStringAuto($ptr) } finally { [System.Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr) }
}

Write-Host "RLS Migration Runner - SIGM" -ForegroundColor Cyan

$dbType = Read-Host "Tipo de BD (postgres/mysql) [postgres]"
if ([string]::IsNullOrWhiteSpace($dbType)) { $dbType = 'postgres' }

$host = Read-Host "DB Host [localhost]"
if ([string]::IsNullOrWhiteSpace($host)) { $host = 'localhost' }

if ($dbType -eq 'postgres') { $port = Read-Host "Porta [5432]"; if ([string]::IsNullOrWhiteSpace($port)) { $port = '5432' } }
else { $port = Read-Host "Porta [3306]"; if ([string]::IsNullOrWhiteSpace($port)) { $port = '3306' } }

$user = Read-Host "DB User"
$db   = Read-Host "Database name"
$pwd  = Read-Password "DB Password"

$scriptDir = Split-Path -Parent $MyInvocation.MyCommand.Definition
$migrationsDir = Join-Path $scriptDir '..\migrations' | Resolve-Path -ErrorAction Stop

function Run-Process($exe, $args) {
    Write-Host "Executando: $exe $args" -ForegroundColor Yellow
    $process = Start-Process -FilePath $exe -ArgumentList $args -NoNewWindow -Wait -PassThru -RedirectStandardOutput "$env:TEMP\rls_exec_out.txt" -RedirectStandardError "$env:TEMP\rls_exec_err.txt"
    $out = Get-Content "$env:TEMP\rls_exec_out.txt" -Raw -ErrorAction SilentlyContinue
    $err = Get-Content "$env:TEMP\rls_exec_err.txt" -Raw -ErrorAction SilentlyContinue
    if ($process.ExitCode -ne 0) {
        Write-Host "Erro (ExitCode=$($process.ExitCode)): $err" -ForegroundColor Red
        throw "Processo retornou código $($process.ExitCode)"
    } else {
        if ($out) { Write-Host $out }
        if ($err) { Write-Host $err -ForegroundColor DarkYellow }
    }
}

try {
    if ($dbType -eq 'postgres') {
        $env:PGPASSWORD = $pwd
        $psql = 'psql'

        # 1) Migração RLS (funções/policies/audit)
        if ((Read-Host "Rodar migração Postgres (migrations/20260526_rls_postgres.sql)? (Y/n)") -in @('','Y','y')) {
            Run-Process $psql "-h $host -p $port -U $user -d $db -f `"$($migrationsDir)\20260526_rls_postgres.sql`""
        }

        # 2) Backfill
        if ((Read-Host "Rodar backfill (migrations/20260526_backfill_unidade_id.sql)? (Y/n)") -in @('','Y','y')) {
            Run-Process $psql "-h $host -p $port -U $user -d $db -f `"$($migrationsDir)\20260526_backfill_unidade_id.sql`""
        }

        # 3) Tests
        if ((Read-Host "Rodar suite de testes RLS (migrations/20260526_rls_tests.sql)? (Y/n)") -in @('','Y','y')) {
            Run-Process $psql "-h $host -p $port -U $user -d $db -f `"$($migrationsDir)\20260526_rls_tests.sql`""
        }

        Write-Host "Limpeza de variáveis de ambiente PG*" -ForegroundColor Green
        Remove-Item Env:PGPASSWORD -ErrorAction SilentlyContinue

    } elseif ($dbType -eq 'mysql') {
        $env:MYSQL_PWD = $pwd
        $mysql = 'mysql'

        if ((Read-Host "Aplicar scripts MySQL (migrations/20260526_mysql_views_and_procs.sql)? (Y/n)") -in @('','Y','y')) {
            Run-Process $mysql "-h $host -P $port -u $user $db < `"$($migrationsDir)\20260526_mysql_views_and_procs.sql`""
        }

        Write-Host "Limpeza de variáveis de ambiente MYSQL_*" -ForegroundColor Green
        Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue

    } else {
        throw "Tipo de BD desconhecido: $dbType"
    }

    Write-Host "Todos os passos concluídos com sucesso (verifique logs/saídas)." -ForegroundColor Cyan
} catch {
    Write-Host "Erro durante execução: $_" -ForegroundColor Red
    Write-Host "Considere revisar os arquivos em migrations/ e executar manualmente os passos se necessário." -ForegroundColor Yellow
    exit 1
}
