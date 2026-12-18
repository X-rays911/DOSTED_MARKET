<#
.SYNOPSIS
    Packages DOSTED MARKET for InfinityFree htdocs deployment.
.DESCRIPTION
    Creates deploy/dosted_market_htdocs.zip using forward-slash UNIX paths,
    includes hidden dotfiles (.htaccess, .env, .user.ini), excludes local/repo
    files (database/, README.md, .git/, etc.), and validates InfinityFree's 10 MB
    per-file limit and case-sensitivity uniqueness.
#>

$ErrorActionPreference = 'Stop'

$ProjectRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
$DeployDir   = Join-Path $ProjectRoot 'deploy'
$ZipPath     = Join-Path $DeployDir 'dosted_market_htdocs.zip'
$SqlSource   = Join-Path $ProjectRoot 'database\dosted_market.sql'
$SqlCopy     = Join-Path $DeployDir 'dosted_market_infinityfree.sql'

$MaxFileBytes = 10 * 1024 * 1024 # InfinityFree 10 MB file size limit

# Top-level items and patterns excluded from public htdocs upload
$ExcludedTopDirs = @('database', 'deploy', '.git', '.vscode', '.idea')
$ExcludedFiles   = @(
    'README.md',
    'DEPLOYMENT.md',
    '.env.example',
    '.env.local',
    '.gitignore',
    'prepare_deploy.ps1'
)

if (-not (Test-Path (Join-Path $ProjectRoot '.env'))) {
    throw "Missing .env file in project root. Create .env before building deployment package."
}
if (-not (Test-Path (Join-Path $ProjectRoot '.htaccess'))) {
    throw "Missing .htaccess file in project root."
}

New-Item -ItemType Directory -Path $DeployDir -Force | Out-Null
if (Test-Path $ZipPath) {
    Remove-Item $ZipPath -Force
}

Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem

$allFiles = Get-ChildItem -Path $ProjectRoot -Recurse -Force -File
$selected = New-Object System.Collections.Generic.List[object]
$caseMap  = @{}

foreach ($file in $allFiles) {
    $relPath = $file.FullName.Substring($ProjectRoot.Length + 1)
    $relUnix = $relPath -replace '\\', '/'
    $segments = $relUnix.Split('/')

    # Skip excluded top-level directories
    if ($segments.Count -gt 1 -and ($ExcludedTopDirs -contains $segments[0])) {
        continue
    }

    # Skip excluded files
    if ($ExcludedFiles -contains $relUnix -or $relUnix -like '*.zip') {
        continue
    }

    # Check InfinityFree 10 MB limit
    if ($file.Length -gt $MaxFileBytes) {
        throw "File exceeds InfinityFree 10 MB limit: $relUnix ($($file.Length) bytes)"
    }

    # Check for case-insensitive path collisions (safe for Linux servers)
    $lowerKey = $relUnix.ToLowerInvariant()
    if ($caseMap.ContainsKey($lowerKey)) {
        throw "Case-sensitivity collision detected: '$($caseMap[$lowerKey])' vs '$relUnix'"
    }
    $caseMap[$lowerKey] = $relUnix

    $selected.Add([PSCustomObject]@{
        FullName = $file.FullName
        RelUnix  = $relUnix
        Length   = $file.Length
    })
}

$zip = [System.IO.Compression.ZipFile]::Open($ZipPath, [System.IO.Compression.ZipArchiveMode]::Create)
try {
    foreach ($item in $selected) {
        [System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
            $zip,
            $item.FullName,
            $item.RelUnix,
            [System.IO.Compression.CompressionLevel]::Optimal
        ) | Out-Null
    }
} finally {
    $zip.Dispose()
}

if (Test-Path $SqlSource) {
    Copy-Item -Path $SqlSource -Destination $SqlCopy -Force
}

$totalBytes = ($selected | Measure-Object -Property Length -Sum).Sum
$maxFound   = ($selected | Sort-Object Length -Descending | Select-Object -First 1)
$zipSize    = (Get-Item $ZipPath).Length

Write-Host "Deployment package created successfully:" -ForegroundColor Green
Write-Host "  ZIP archive : $ZipPath ($zipSize bytes)"
Write-Host "  SQL schema  : $SqlCopy"
Write-Host "  Files packed: $($selected.Count)"
Write-Host "  Unpacked sz : $([Math]::Round($totalBytes / 1024, 2)) KB"
Write-Host "  Largest file: $($maxFound.RelUnix) ($([Math]::Round($maxFound.Length / 1024, 2)) KB < 10 MB limit)"
