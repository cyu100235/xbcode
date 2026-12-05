#Requires -Version 5.1
<#
.SYNOPSIS
    在新机器 / 新克隆的仓库上安装 gitlink-guard 钩子。

.DESCRIPTION
    把 plugin/xbCode/data/git-hooks 下的三个钩子脚本安装到「目标 git 仓库」的
    .git/hooks 目录，用于阻止 server/plugin 下的插件目录被提交成子模块。

    目标仓库的定位方式：从本插件目录（.../<webman>/plugin/xbCode）的上一级
    开始向上查找最近的 .git，因此 webman 根目录既可以是仓库根，也可以是仓库
    的任意级子目录。插件目录自身的 .git（嵌套仓库）不会被误当作目标。

    安装时会：
      1. 校验模板目录存在且三个钩子齐全；
      2. 若目标位置已有内容不同的钩子，先备份为 <名字>.bak.<时间戳>；
      3. 统一转成 LF 再写入，避免 Windows 上 core.autocrlf=true 把 .sh 转成
         CRLF 导致 “bad interpreter” 而静默失效；
      4. 若能在 Git 安装目录找到 sh，则对每个脚本执行 sh -n 语法检查。

    只写文件，不改任何 git 配置（不设置 core.hooksPath）。

.PARAMETER RepoRoot
    手动指定目标仓库根目录。不指定时自动向上查找。

.PARAMETER DryRun
    只打印将要执行的动作，不写入任何文件。

.EXAMPLE
    # 在 webman 根目录（server/）执行
    powershell -ExecutionPolicy Bypass -File server/plugin/xbCode/script/install-git-hooks.ps1

    # 先预演
    powershell -ExecutionPolicy Bypass -File server/plugin/xbCode/script/install-git-hooks.ps1 -DryRun

    # 自动定位不准确时手动指定仓库根
    powershell -ExecutionPolicy Bypass -File server/plugin/xbCode/script/install-git-hooks.ps1 -RepoRoot d:\dev\project\dance-first
#>
[CmdletBinding(PositionalBinding = $false)]
param(
    [string] $RepoRoot = '',
    [switch] $DryRun
)

$ErrorActionPreference = 'Stop'

$HookNames = @('gitlink-guard.sh', 'post-index-change', 'pre-commit')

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

# 统一换行符，避免 CRLF 让 sh 钩子失效
function Convert-ToLf {
    param([string]$Text)
    return ($Text -replace "`r`n", "`n" -replace "`r", "`n")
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

# 定位 Git 自带的 sh，用于语法检查；找不到返回空
function Find-Sh {
    $gitCommand = Get-Command git -ErrorAction SilentlyContinue
    if (-not $gitCommand) { return '' }
    $gitExe = $gitCommand.Source
    if (-not $gitExe) { return '' }
    $gitRoot = Split-Path -Parent (Split-Path -Parent $gitExe)
    foreach ($p in @((Join-Path $gitRoot 'bin\sh.exe'), (Join-Path $gitRoot 'usr\bin\sh.exe'))) {
        if (Test-Path -LiteralPath $p) { return $p }
    }
    return ''
}

# ---------- 定位目录 ----------
$scriptDirectory = Split-Path -Parent $PSCommandPath
$pluginDirectory = Split-Path -Parent $scriptDirectory
$templateDirectory = Join-Path (Join-Path $pluginDirectory 'data') 'git-hooks'

Write-Step "插件目录：$pluginDirectory"
Write-Step "模板目录：$templateDirectory"

if (-not (Test-Path -LiteralPath $templateDirectory)) {
    Write-Bad "模板目录不存在：$templateDirectory"
    exit 1
}

$missing = @()
foreach ($name in $HookNames) {
    if (-not (Test-Path -LiteralPath (Join-Path $templateDirectory $name))) { $missing += $name }
}
if ($missing.Count -gt 0) {
    Write-Bad ("模板缺失：" + ($missing -join ', '))
    exit 1
}

# ---------- 定位目标仓库 ----------
if ($RepoRoot) {
    if (-not (Test-Path -LiteralPath $RepoRoot)) {
        Write-Bad "指定的仓库根不存在：$RepoRoot"
        exit 1
    }
    $repoRoot = (Resolve-Path -LiteralPath $RepoRoot).Path
    Write-Step "使用手动指定的仓库根：$repoRoot"
}
else {
    # 从插件目录的上一级开始向上找，避免把 xbCode 自身的嵌套仓库当目标
    $searchStart = Split-Path -Parent $pluginDirectory
    $repoRoot = Find-RepoRoot -StartDirectory $searchStart
    if (-not $repoRoot) {
        Write-Bad "未能从 $searchStart 向上找到 .git 目录。"
        Write-Note "请确认当前目录属于某个 git 仓库，或用 -RepoRoot 手动指定。"
        exit 1
    }
    Write-Step "自动找到仓库根：$repoRoot"
}

$verify = Invoke-Git -GitArgs @('rev-parse', '--show-toplevel') -WorkingDirectory $repoRoot
if ($verify.Code -ne 0) {
    Write-Bad "该目录不是可用的 git 仓库：$repoRoot"
    Write-Note $verify.Output
    exit 1
}
$toplevel = ($verify.Output -replace '/', '\').TrimEnd('\')
if ($toplevel -ne ($repoRoot -replace '/', '\').TrimEnd('\')) {
    Write-Bad "定位结果与 git 报告不一致。定位：$repoRoot  实际：$toplevel"
    exit 1
}

$gitDirResult = Invoke-Git -GitArgs @('rev-parse', '--absolute-git-dir') -WorkingDirectory $repoRoot
$gitDir = ($gitDirResult.Output -replace '/', '\').TrimEnd('\')
$hooksDirectory = Join-Path $gitDir 'hooks'

$pluginRel = $pluginDirectory.Substring($repoRoot.Length).Trim('\', '/') -replace '\\', '/'
Write-Step "插件相对仓库根：$pluginRel"
Write-Step "git 目录：$gitDir"
Write-Step "钩子安装位置：$hooksDirectory"

# core.hooksPath 会让 .git/hooks 里的钩子被忽略，这里明确提示
$hooksPath = (Invoke-Git -GitArgs @('config', '--get', 'core.hooksPath') -WorkingDirectory $repoRoot).Output
if ($hooksPath) {
    Write-Note "检测到 core.hooksPath = $hooksPath，.git/hooks 下的钩子不会生效。"
    Write-Note "如需使用本脚本安装的钩子，请先执行：git -C `"$repoRoot`" config --unset core.hooksPath"
}

if (-not (Test-Path -LiteralPath $hooksDirectory)) {
    if ($DryRun) {
        Write-Step "（预演）将创建目录：$hooksDirectory"
    }
    else {
        New-Item -ItemType Directory -Path $hooksDirectory -Force | Out-Null
    }
}

# ---------- 安装 ----------
$shPath = Find-Sh
if ($shPath) { Write-Step "语法检查使用：$shPath" }
else { Write-Note "未找到 Git 自带的 sh，跳过语法检查。" }

$stamp = Get-Date -Format 'yyyyMMddHHmmss'
$installed = @()
$failed = 0

foreach ($name in $HookNames) {
    $source = Join-Path $templateDirectory $name
    $target = Join-Path $hooksDirectory $name

    $content = Convert-ToLf ([IO.File]::ReadAllText($source, [Text.Encoding]::UTF8))
    if (-not $content.StartsWith('#!')) {
        Write-Bad "$name 缺少 shebang，放弃安装。"
        $failed++
        continue
    }

    $needsWrite = $true
    if (Test-Path -LiteralPath $target) {
        $existing = Convert-ToLf ([IO.File]::ReadAllText($target, [Text.Encoding]::UTF8))
        if ($existing -eq $content) {
            $needsWrite = $false
            Write-Ok "$name 已是最新，无需写入。"
        }
        else {
            $backup = "$target.bak.$stamp"
            if ($DryRun) {
                Write-Step "（预演）将备份现有钩子：$backup"
            }
            else {
                Copy-Item -LiteralPath $target -Destination $backup -Force
                Write-Note "$name 已存在且内容不同，已备份为 $(Split-Path -Leaf $backup)"
            }
        }
    }

    if (-not $needsWrite) { continue }

    if ($DryRun) {
        Write-Step "（预演）将写入：$target"
        continue
    }

    [IO.File]::WriteAllText($target, $content, (New-Object Text.UTF8Encoding($false)))
    Write-Ok "已写入 $name"

    if ($shPath) {
        $previous = $ErrorActionPreference
        $ErrorActionPreference = 'Continue'
        try {
            & $shPath -n ($target -replace '\\', '/') 2>&1 | Out-Null
            $syntaxCode = $LASTEXITCODE
        }
        finally {
            $ErrorActionPreference = $previous
        }
        if ($syntaxCode -ne 0) {
            Write-Bad "$name 语法检查未通过，请检查 $target"
            $failed++
            continue
        }
        Write-Ok "$name 语法检查通过"
    }
    $installed += $name
}

Write-Host ''
if ($DryRun) {
    Write-Step "预演结束，未写入任何文件。"
    exit 0
}

if ($failed -gt 0) {
    Write-Bad "有 $failed 个钩子安装失败，请检查上面的输出。"
    exit 1
}

Write-Ok "完成。钩子已安装到：$hooksDirectory"
Write-Host ''
Write-Host '提示：' -ForegroundColor Cyan
Write-Host "  - 只能拦截本仓库（$repoRoot）的提交；换机器后需重新执行本脚本。" -ForegroundColor Gray
Write-Host "  - 想验证：git -C `"$repoRoot`" ls-tree -r HEAD -- server/plugin | Select-String '^160000'" -ForegroundColor Gray
Write-Host "  - 运行日志：$(Join-Path $gitDir 'gitlink-guard.log')" -ForegroundColor Gray
