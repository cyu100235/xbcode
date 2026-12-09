#Requires -Version 5.1
<#
.SYNOPSIS
    把插件目录加入外层仓库的变动检测。

.DESCRIPTION
    列出本项目 plugin 目录下的所有插件，按序号选择后执行一次 git add，让外层
    仓库逐文件跟踪该插件。加入后，插件内已跟踪文件的修改 / 删除会直接出现在
    外层仓库的 git status 里。

    外层仓库可以位于本项目（server）之上任意层级：脚本以自身位置推断插件目录，
    再向上查找最近的 .git，因此 <仓库根>/server/plugin/... 与
    <仓库根>/apps/server/plugin/... 都能正确定位。

    - 已加入的插件（外层仓库已有其索引记录）直接跳过，重复选择无副作用。
    - 插件自身是独立 git 仓库时，优先由 gitlink-guard 钩子把子模块指针改写成
      普通文件；钩子未安装或未覆盖该路径时，退化为直接写外层索引，并复查确保
      不会把插件提交成子模块（160000）。

    推荐先安装钩子：powershell -ExecutionPolicy Bypass -File script/install-git-hooks.ps1

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File plugin/xbCode/script/add-plugin-tracking.ps1
#>
[CmdletBinding(PositionalBinding = $false)]
param()

$ErrorActionPreference = 'Stop'

# 管道传给 git 的文本统一 UTF-8，避免中文路径被按 GBK 编码
$OutputEncoding = New-Object System.Text.UTF8Encoding($false)

function Write-Step { param([string]$Message) Write-Host "[*] $Message" -ForegroundColor Cyan }
function Write-Ok   { param([string]$Message) Write-Host "[OK] $Message" -ForegroundColor Green }
function Write-Note { param([string]$Message) Write-Host "[!] $Message" -ForegroundColor Yellow }
function Write-Bad  { param([string]$Message) Write-Host "[x] $Message" -ForegroundColor Red }

function Invoke-Git {
    param([Parameter(Mandatory = $true)][string[]]$GitArgs, [string]$WorkingDirectory = '')

    $previous = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        if ($WorkingDirectory) {
            $output = & git -C $WorkingDirectory @GitArgs 2>&1 | Out-String
        }
        else {
            $output = & git @GitArgs 2>&1 | Out-String
        }
        $code = $LASTEXITCODE
    }
    finally {
        $ErrorActionPreference = $previous
    }
    return [pscustomobject]@{ Output = $output.Trim(); Code = $code }
}

function Split-GitLines {
    param([string]$Text)
    if ([string]::IsNullOrEmpty($Text)) { return @() }
    return @([regex]::Split($Text, "\r?\n") | Where-Object { $_ -ne '' })
}

# 让 git 从文件读取标准输入。PowerShell 5.1 管道会带入 BOM，破坏
# check-ignore --stdin / update-index --index-info 的解析，故一律走文件。
function Invoke-GitStdin {
    param(
        [Parameter(Mandatory = $true)][string[]]$GitArgs,
        [Parameter(Mandatory = $true)][string[]]$InputLines,
        [Parameter(Mandatory = $true)][string]$WorkingDirectory
    )

    $inputFile = [IO.Path]::GetTempFileName()
    $outputFile = [IO.Path]::GetTempFileName()
    try {
        $text = ''
        if ($InputLines.Count -gt 0) { $text = ($InputLines -join "`n") + "`n" }
        [IO.File]::WriteAllText($inputFile, $text, (New-Object Text.UTF8Encoding($false)))

        $arguments = @('-C', "`"$WorkingDirectory`"", '-c', 'core.quotepath=false') + $GitArgs
        $process = Start-Process -FilePath 'git' -ArgumentList $arguments `
            -RedirectStandardInput $inputFile -RedirectStandardOutput $outputFile `
            -NoNewWindow -Wait -PassThru
        $output = [IO.File]::ReadAllText($outputFile, [Text.Encoding]::UTF8)
        return [pscustomobject]@{ Output = $output.Trim(); Code = $process.ExitCode }
    }
    finally {
        Remove-Item -LiteralPath $inputFile, $outputFile -Force -ErrorAction SilentlyContinue
    }
}

# 从给定目录向上查找最近的 .git（跳过插件自身的嵌套仓库）
function Find-RepoRoot {
    param([Parameter(Mandatory = $true)][string]$StartDirectory)

    $current = [IO.DirectoryInfo](Resolve-Path -LiteralPath $StartDirectory).Path
    while ($current) {
        $candidate = Join-Path $current.FullName '.git'
        if (Test-Path -LiteralPath $candidate) {
            return $current.FullName
        }
        $current = $current.Parent
    }
    return ''
}

# 目录相对外层仓库根的路径（统一用 / 分隔）；仓库根自身返回空串
function Get-OuterRelPath {
    param([Parameter(Mandatory = $true)][string]$FullPath)

    $normalized = [string](Resolve-Path -LiteralPath $FullPath).Path
    $normalized = $normalized.TrimEnd('\')
    $root = $repoRoot.TrimEnd('\')
    if ($normalized.Length -le $root.Length) { return '' }
    return ($normalized.Substring($root.Length).Trim('\', '/') -replace '\\', '/')
}

# 外层仓库中某个路径下的已跟踪文件数
function Get-TrackedCount {
    param([Parameter(Mandatory = $true)][string]$RelativePath)

    $result = Invoke-Git -GitArgs @('ls-files', '--', $RelativePath) -WorkingDirectory $repoRoot
    if ($result.Code -ne 0 -or $result.Output -eq '') { return 0 }
    return (Split-GitLines $result.Output).Count
}

# 钩子未覆盖时，自己把插件文件逐条写进外层索引（与 gitlink-guard 同思路）
function Add-FilesToIndex {
    param([Parameter(Mandatory = $true)][string]$RelativePath, [Parameter(Mandatory = $true)][string]$FullPath)

    $tracked = Invoke-Git -GitArgs @('ls-files', '-s') -WorkingDirectory $FullPath
    if ($tracked.Code -ne 0) { return $false }

    $modes = @{}
    $files = @()
    foreach ($line in (Split-GitLines $tracked.Output)) {
        $tab = $line.IndexOf("`t")
        if ($tab -lt 0) { continue }
        $meta = $line.Substring(0, $tab) -split ' '
        $path = $line.Substring($tab + 1)
        $modes[$path] = $meta[0]
        $files += $path
    }

    $untracked = Invoke-Git -GitArgs @('ls-files', '-o', '--exclude-standard') -WorkingDirectory $FullPath
    if ($untracked.Code -ne 0) { return $false }
    foreach ($path in (Split-GitLines $untracked.Output)) {
        if ($path.EndsWith('/')) { continue }
        if (-not $modes.ContainsKey($path)) { $files += $path }
    }
    if ($files.Count -eq 0) { return $false }

    # 先移除子模块指针，check-ignore 才能在普通路径上判断
    Invoke-Git -GitArgs @('rm', '-r', '--cached', '-q', '-f', '--', $RelativePath) -WorkingDirectory $repoRoot | Out-Null

    # 用外层仓库的忽略规则过滤一遍
    $ignored = @{}
    $candidates = @($files | ForEach-Object { "$RelativePath/$_" })
    $probe = Invoke-GitStdin -GitArgs @('check-ignore', '--stdin') -InputLines $candidates -WorkingDirectory $repoRoot
    foreach ($path in (Split-GitLines $probe.Output)) { $ignored[$path] = $true }

    $indexInfo = New-Object System.Collections.Generic.List[string]
    foreach ($rel in $files) {
        $full = Join-Path $FullPath $rel
        if (-not (Test-Path -LiteralPath $full -PathType Leaf)) { continue }
        $outerRel = "$RelativePath/$rel"
        if ($ignored.ContainsKey($outerRel)) { continue }

        $mode = '100644'
        if ($modes.ContainsKey($rel)) { $mode = $modes[$rel] }

        $sha = Invoke-Git -GitArgs @('hash-object', '-w', "--path=$outerRel", '--', $full) -WorkingDirectory $repoRoot
        if ($sha.Code -ne 0) { return $false }
        $indexInfo.Add(($mode + ' ' + $sha.Output + "`t" + $outerRel))
    }
    if ($indexInfo.Count -eq 0) { return $false }

    $write = Invoke-GitStdin -GitArgs @('update-index', '--add', '--index-info') -InputLines $indexInfo.ToArray() -WorkingDirectory $repoRoot
    return ($write.Code -eq 0)
}

# ---------- 定位目录 ----------
$scriptDirectory = Split-Path -Parent $PSCommandPath
$pluginDirectory = Split-Path -Parent $scriptDirectory   # .../plugin/xbCode
$pluginRoot = Split-Path -Parent $pluginDirectory        # .../plugin
$searchStart = Split-Path -Parent $pluginRoot            # 本项目根（server）

if (-not (Test-Path -LiteralPath $pluginRoot)) {
    Write-Bad "插件目录不存在：$pluginRoot"
    exit 1
}

$repoRoot = Find-RepoRoot -StartDirectory $searchStart
if (-not $repoRoot) {
    Write-Bad "未能从 $searchStart 向上找到 .git 目录。"
    exit 1
}

$verify = Invoke-Git -GitArgs @('rev-parse', '--show-toplevel') -WorkingDirectory $repoRoot
if ($verify.Code -ne 0) {
    Write-Bad "该目录不是可用的 git 仓库：$repoRoot"
    Write-Note $verify.Output
    exit 1
}
$repoRoot = ($verify.Output -replace '/', '\').TrimEnd('\')

$pluginRootRel = Get-OuterRelPath -FullPath $pluginRoot
if ($pluginRootRel -eq '') {
    Write-Bad "插件目录不能是仓库根：$pluginRoot"
    exit 1
}

$gitDir = (Invoke-Git -GitArgs @('rev-parse', '--absolute-git-dir') -WorkingDirectory $repoRoot).Output
$gitDir = ($gitDir -replace '/', '\').TrimEnd('\')
$hooksPath = (Invoke-Git -GitArgs @('config', '--get', 'core.hooksPath') -WorkingDirectory $repoRoot).Output
$hooksReady = (Test-Path -LiteralPath (Join-Path $gitDir 'hooks\gitlink-guard.sh')) -and (-not $hooksPath)

Write-Step "仓库根：$repoRoot"
Write-Step "插件目录：$pluginRootRel/"
if (-not $hooksReady) {
    Write-Note "未检测到可用的 gitlink-guard 钩子，独立仓库形态的插件将改用内置方式写索引。"
    Write-Note "建议安装：powershell -ExecutionPolicy Bypass -File `"$pluginDirectory\script\install-git-hooks.ps1`""
}

# ---------- 生成插件列表 ----------
$entries = @()
$index = 0
foreach ($dir in (Get-ChildItem -LiteralPath $pluginRoot -Directory | Sort-Object Name)) {
    $index++
    $rel = "$pluginRootRel/$($dir.Name)"
    $tracked = Get-TrackedCount -RelativePath $rel
    $state = '未加入'
    if ($tracked -gt 0) { $state = '已加入' }
    $kind = '普通目录'
    if (Test-Path -LiteralPath (Join-Path $dir.FullName '.git')) {
        $kind = '独立仓库'
    }
    $entries += [pscustomobject]@{
        Index    = $index
        Name     = $dir.Name
        Path     = $rel
        FullPath = $dir.FullName
        State    = $state
        Kind     = $kind
        Tracked  = $tracked
    }
}

if ($entries.Count -eq 0) {
    Write-Bad "plugin 目录下没有插件。"
    exit 1
}

Write-Host ''
$entries |
    Format-Table -AutoSize @(
        @{ Label = '序号'; Expression = { $_.Index }; Alignment = 'Right' },
        @{ Label = '插件'; Expression = { $_.Name } },
        @{ Label = '状态'; Expression = { $_.State } },
        @{ Label = '类型'; Expression = { $_.Kind } },
        @{ Label = '已跟踪文件'; Expression = { $_.Tracked }; Alignment = 'Right' }
    ) | Out-Host

$pending = @($entries | Where-Object { $_.State -eq '未加入' })
if ($pending.Count -eq 0) {
    Write-Ok "所有插件都已在变动检测中，无需处理。"
    exit 0
}
Write-Note ("未加入：" + (($pending | ForEach-Object { "$($_.Index)-$($_.Name)" }) -join '、'))

# ---------- 选择插件 ----------
$selection = Read-Host '请输入要加入的插件序号（可多选，空格或逗号分隔；直接回车退出）'
if ([string]::IsNullOrWhiteSpace($selection)) {
    Write-Note '未选择，已退出。'
    exit 0
}

$tokens = @($selection -split '[\s,，、]+' | Where-Object { $_ -ne '' })
$selected = @()
foreach ($token in $tokens) {
    $number = 0
    if (-not [int]::TryParse($token, [ref]$number) -or $number -lt 1 -or $number -gt $entries.Count) {
        Write-Bad "无效的序号：$token"
        exit 1
    }
    $entry = $entries[$number - 1]
    if ($selected -notcontains $entry) { $selected += $entry }
}

# ---------- 逐个加入 ----------
$added = 0
$skipped = 0
$failed = 0

foreach ($entry in $selected) {
    $name = $entry.Name
    if ($entry.State -eq '已加入') {
        Write-Ok "$name 已在变动检测中，跳过。"
        $skipped++
        continue
    }

    $add = Invoke-Git -GitArgs @('add', '--', $entry.Path) -WorkingDirectory $repoRoot
    if ($add.Code -ne 0) {
        Write-Bad "$name 执行 git add 失败：$($add.Output)"
        $failed++
        continue
    }

    # 钩子覆盖不到该路径时，git add 会留下子模块指针，这里退化为自己写索引
    $leftover = (Invoke-Git -GitArgs @('ls-files', '-s', '--', $entry.Path) -WorkingDirectory $repoRoot).Output |
        Select-String -Pattern '^160000'
    if ($leftover) {
        Write-Note "$name 未被钩子改写，改用内置方式写入索引。"
        if (-not (Add-FilesToIndex -RelativePath $entry.Path -FullPath $entry.FullPath)) {
            Invoke-Git -GitArgs @('rm', '-r', '--cached', '-q', '-f', '--', $entry.Path) -WorkingDirectory $repoRoot | Out-Null
            Write-Bad "$name 写入索引失败，已回滚。"
            $failed++
            continue
        }
        $still = (Invoke-Git -GitArgs @('ls-files', '-s', '--', $entry.Path) -WorkingDirectory $repoRoot).Output |
            Select-String -Pattern '^160000'
        if ($still) {
            Invoke-Git -GitArgs @('rm', '-r', '--cached', '-q', '-f', '--', $entry.Path) -WorkingDirectory $repoRoot | Out-Null
            Write-Bad "$name 仍被记录为子模块指针，已回滚。"
            $failed++
            continue
        }
    }

    $count = Get-TrackedCount -RelativePath $entry.Path
    if ($count -eq 0) {
        Invoke-Git -GitArgs @('rm', '-r', '--cached', '-q', '-f', '--', $entry.Path) -WorkingDirectory $repoRoot | Out-Null
        Write-Bad "$name 未写入任何文件，已回滚。"
        $failed++
        continue
    }
    Write-Ok "$name 已加入变动检测，共 $count 个文件。"
    $added++
}

Write-Host ''
Write-Ok "完成：新增 $added 个，跳过 $skipped 个，失败 $failed 个。"
if ($added -gt 0) {
    Write-Host "  - 仅暂存（git add），尚未提交；用 git -C `"$repoRoot`" status 查看结果。" -ForegroundColor Gray
}
if ($skipped -gt 0) {
    Write-Host "  - 已加入的插件不会再处理；插件内后续新增的文件请用 git add $pluginRootRel/<插件标识> 补充。" -ForegroundColor Gray
}
if ($failed -gt 0) { exit 1 }
exit 0
