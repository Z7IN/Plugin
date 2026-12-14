[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
$Root = Split-Path -Parent $PSScriptRoot
$Source = Join-Path $Root 'vendor-credential-desk'
$Dist = Join-Path $Root 'dist'
$MainFile = Join-Path $Source 'vendor-credential-desk.php'

if (-not (Test-Path $MainFile)) {
    throw "Plugin entry point not found: $MainFile"
}
$mainContents = Get-Content -LiteralPath $MainFile -Raw
$match = [regex]::Match($mainContents, "VCD_VERSION[^0-9]+([0-9]+\.[0-9]+\.[0-9]+(?:-[A-Za-z0-9.-]+)?)")
if (-not $match.Success) { throw 'Unable to determine VCD_VERSION.' }
$Version = $match.Groups[1].Value
if ($Version -notmatch '^\d+\.\d+\.\d+(?:-[a-zA-Z0-9.-]+)?$') {
    throw "Invalid semantic version: $Version"
}
$headerMatch = [regex]::Match($mainContents, '(?m)^\s*\*\s*Version:\s*(\S+)\s*$')
if (-not $headerMatch.Success -or $headerMatch.Groups[1].Value -ne $Version) {
    throw "Plugin header Version does not match VCD_VERSION $Version."
}
$package = Get-Content -LiteralPath (Join-Path $Root 'package.json') -Raw | ConvertFrom-Json
if ($package.version -ne $Version) {
    throw "package.json version $($package.version) does not match VCD_VERSION $Version."
}

New-Item -ItemType Directory -Force -Path $Dist | Out-Null
$ZipPath = Join-Path $Dist "vendor-credential-desk-$Version.zip"
if (Test-Path $ZipPath) { Remove-Item -LiteralPath $ZipPath -Force }

Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem
$stream = [System.IO.File]::Open($ZipPath, [System.IO.FileMode]::CreateNew)
try {
    $archive = New-Object System.IO.Compression.ZipArchive($stream, [System.IO.Compression.ZipArchiveMode]::Create)
    try {
        Get-ChildItem -LiteralPath $Source -Recurse -File | ForEach-Object {
            $relative = $_.FullName.Substring($Source.Length + 1).Replace('\', '/')
            if ($relative -match '(^|/)(node_modules|vendor|tests|tools|dist)(/|$)' -or $relative -match '(^|/)\.' -or $relative -match '(^|/)(composer\.json|composer\.lock|package\.json|package-lock\.json|README\.md)$') {
                throw "Unexpected development file in plugin source: $relative"
            }
            [System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
                $archive,
                $_.FullName,
                "vendor-credential-desk/$relative",
                [System.IO.Compression.CompressionLevel]::Optimal
            ) | Out-Null
        }
    } finally {
        $archive.Dispose()
    }
} finally {
    $stream.Dispose()
}

$hash = (Get-FileHash -LiteralPath $ZipPath -Algorithm SHA256).Hash.ToLowerInvariant()
$ChecksumPath = "$ZipPath.sha256"
"$hash  $(Split-Path -Leaf $ZipPath)" | Set-Content -LiteralPath $ChecksumPath -Encoding ascii -NoNewline

Write-Output "Built: $ZipPath"
Write-Output "SHA256: $hash"
