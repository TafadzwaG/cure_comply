$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest
$allErrors = @()
foreach ($file in Get-ChildItem $PSScriptRoot -Filter '*.ps1') {
    $tokens = $null; $parseErrors = $null
    [System.Management.Automation.Language.Parser]::ParseFile($file.FullName, [ref]$tokens, [ref]$parseErrors) | Out-Null
    $allErrors += $parseErrors
}
if ($allErrors.Count) { throw ($allErrors | Out-String) }
# Evaluate only the pure dotenv serialization helper, not installer operations.
$tokens = $null; $parseErrors = $null
$ast = [System.Management.Automation.Language.Parser]::ParseFile((Join-Path $PSScriptRoot 'Install-OfficeServer.ps1'), [ref]$tokens, [ref]$parseErrors)
$function = $ast.Find({ param($node) $node -is [System.Management.Automation.Language.FunctionDefinitionAst] -and $node.Name -eq 'EnvValue' }, $true)
. ([scriptblock]::Create($function.Extent.Text))
$temp = Join-Path ([IO.Path]::GetTempPath()) ('cure-dotenv-' + [guid]::NewGuid().ToString('N') + '.json')
$values = @('normal', 'spaces and # hashes', 'quotes"and\slashes', 'dollar${SECRET}', 'a=b;c!%&', 'unicode-é')
$fixtures = @($values | ForEach-Object { @{ original = $_; encoded = 'VALUE=' + (EnvValue $_) } })
[IO.File]::WriteAllText($temp, ($fixtures | ConvertTo-Json -Depth 3), (New-Object Text.UTF8Encoding($false)))
try {
    & php (Join-Path $PSScriptRoot 'test-dotenv.php') $temp
    if ($LASTEXITCODE -ne 0) { throw 'Dotenv credential serialization failed.' }
} finally { Remove-Item -LiteralPath $temp }
Write-Output 'PASS: all PowerShell scripts parse; complex credential values round-trip through Laravel dotenv.'
