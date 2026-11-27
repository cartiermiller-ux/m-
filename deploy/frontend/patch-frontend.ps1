<#
.SYNOPSIS
    Vexus 交易所前端（PC + WAP）静态部署补丁脚本（Windows / PowerShell 5.1+、pwsh 7 均可）。

.DESCRIPTION
    从原始编译产物 zcx 复制一份到 deploy\frontend\zcx，并在副本上完成：
      1. 硬编码域名替换（kelubit.id -> 你的新域名，含 wss:// 与 vexus. 子域）；
      2. 清理卖家注入：365ym.com 外链/WhatsApp 悬浮按钮、cdnjs page-accelerator 脚本、
         base64 伪 SEO meta 脚本、block.js 防调试脚本（含引用与文件）、标题改为 Vexus；
      3. 排除 WAP 静态目录下卖家保存的接口响应快照 wap\api\（约 200 个 *.action 假数据）；
      4. 默认不发布 Vexus.apk / Vexus.mobileconfig，并同步摘掉 app.html 里的下载链接；
      5. 输出替换次数、删除清单、残留自检结果到控制台与 patch-report.json。
    脚本幂等：每次运行都先删掉旧副本、重新从原始目录复制，因此可以反复执行。
    原始目录只读，绝不修改。

.PARAMETER Domain
    新域名（不带协议、不带路径），默认 your-domain.com。
    例：-Domain vexus.io        替换后为 https://vexus.io / wss://vexus.io

.PARAMETER SourceDir
    原始 zcx 目录。默认自动定位：
      <本脚本上一级的两级目录>\Vexus虚拟货币交易所源码 Java多语言交易所现货合约闪兑\前端wap+pc编译后\zcx
    也可用环境变量 VEXUS_SRC 指定。

.PARAMETER OutDir
    输出目录，默认与本脚本同级的 zcx（即 deploy\frontend\zcx）。

.PARAMETER KeepAppPackages
    保留 Vexus.apk / Vexus.mobileconfig（默认删除）。
    风险：这两个是卖家放的未签名/来路不明的安装包与描述文件，移动端安装会要求信任
    第三方证书、授予设备管理权限，存在植入后门与证书滥用的现实风险，且苹果企业签名
    随时可能失效；除非你确认要上架自己的 App，否则不要发布。

.EXAMPLE
    pwsh -File .\patch-frontend.ps1 -Domain vexus.io

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File .\patch-frontend.ps1 -Domain vexus.io -KeepAppPackages

.NOTES
    仅依赖 PowerShell / .NET，不需要 Python、Node。
    生成结果目录可直接上传到服务器 /www/wwwroot/vexus/site。
#>
#Requires -Version 5.1
[CmdletBinding()]
param(
    [string]$Domain = 'your-domain.com',
    [string]$SourceDir = '',
    [string]$OutDir = '',
    [switch]$KeepAppPackages
)

$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

# ---------------------------------------------------------------------------
# 0. 参数与路径处理
# ---------------------------------------------------------------------------
$ScriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$WsRoot    = Split-Path -Parent (Split-Path -Parent $ScriptDir)   # deploy\frontend -> WS 根

# 域名规范化：允许用户误输入 https:// 或结尾斜杠
$Domain = $Domain.Trim()
$Domain = $Domain -replace '^[a-zA-Z][a-zA-Z0-9+.-]*://', ''
$Domain = $Domain.TrimEnd('/')
if ([string]::IsNullOrWhiteSpace($Domain) -or $Domain -notmatch '^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$') {
    throw "域名参数不合法：'$Domain'。请传纯域名，例如 -Domain vexus.io"
}

if ([string]::IsNullOrWhiteSpace($OutDir)) { $OutDir = Join-Path $ScriptDir 'zcx' }
if ([string]::IsNullOrWhiteSpace($SourceDir)) {
    if ($env:VEXUS_SRC) {
        $SourceDir = $env:VEXUS_SRC
    } else {
        $SourceDir = Join-Path $WsRoot 'Vexus虚拟货币交易所源码 Java多语言交易所现货合约闪兑\前端wap+pc编译后\zcx'
    }
}

if (-not (Test-Path -LiteralPath $SourceDir)) {
    throw @"
找不到原始前端目录：$SourceDir
请用 -SourceDir 显式指定，例如：
  pwsh -File .\patch-frontend.ps1 -Domain vexus.io -SourceDir "D:\源码\前端wap+pc编译后\zcx"
"@
}
$SourceFull = (Resolve-Path -LiteralPath $SourceDir).Path
$OutFull    = [System.IO.Path]::GetFullPath($OutDir)
if ($SourceFull.TrimEnd('\') -ieq $OutFull.TrimEnd('\')) {
    throw '输出目录不能与原始目录相同，本脚本只读原始目录。'
}
if ($OutFull.StartsWith($SourceFull.TrimEnd('\') + '\', [System.StringComparison]::OrdinalIgnoreCase)) {
    throw '输出目录不能位于原始目录内部，请换一个位置（默认 deploy\frontend\zcx）。'
}

Write-Host ''
Write-Host '============================================================' -ForegroundColor Cyan
Write-Host ' Vexus 前端补丁（PC + WAP）' -ForegroundColor Cyan
Write-Host '============================================================' -ForegroundColor Cyan
Write-Host ("  原始目录 : {0}" -f $SourceFull)
Write-Host ("  输出目录 : {0}" -f $OutFull)
Write-Host ("  目标域名 : {0}" -f $Domain)
Write-Host ("  APP 安装包: {0}" -f $(if ($KeepAppPackages) { '保留（不推荐）' } else { '删除（默认）' }))
Write-Host ''
if ($Domain -eq 'your-domain.com') {
    Write-Host '  [提示] 当前仍是占位域名 your-domain.com，正式发布前请传 -Domain 你的域名。' -ForegroundColor Yellow
}

# ---------------------------------------------------------------------------
# 工具函数
# ---------------------------------------------------------------------------
$script:Utf8NoBom = New-Object System.Text.UTF8Encoding($false)
$script:Utf8Bom   = New-Object System.Text.UTF8Encoding($true)

function Read-TextPreserveBom {
    param([string]$Path)
    # 刚复制完的文件可能被杀毒/索引服务短暂占用，重试几次
    $attempt = 0
    while ($true) {
        try {
            $bytes = [System.IO.File]::ReadAllBytes($Path)
            break
        } catch {
            $attempt++
            if ($attempt -ge 5) { throw }
            Start-Sleep -Milliseconds 300
        }
    }
    $hasBom = ($bytes.Length -ge 3 -and $bytes[0] -eq 0xEF -and $bytes[1] -eq 0xBB -and $bytes[2] -eq 0xBF)
    $attempt = 0
    while ($true) {
        try {
            $text = [System.IO.File]::ReadAllText($Path)   # 自动识别 BOM
            break
        } catch {
            $attempt++
            if ($attempt -ge 5) { throw }
            Start-Sleep -Milliseconds 300
        }
    }
    return [pscustomobject]@{ Text = $text; HasBom = $hasBom }
}

function Write-TextPreserveBom {
    param([string]$Path, [string]$Text, [bool]$HasBom)
    $enc = if ($HasBom) { $script:Utf8Bom } else { $script:Utf8NoBom }
    # 刚复制/刚被其它进程读取的文件可能被短暂占用，重试几次
    $attempt = 0
    while ($true) {
        try {
            [System.IO.File]::WriteAllText($Path, $Text, $enc)
            return
        } catch {
            $attempt++
            if ($attempt -ge 5) { throw }
            Start-Sleep -Milliseconds 300
        }
    }
}

function Get-DirStat {
    param([string]$Path)
    $files = @(Get-ChildItem -LiteralPath $Path -Recurse -File -ErrorAction SilentlyContinue)
    $sum = 0L
    if ($files.Count -gt 0) { $sum = [long](($files | Measure-Object -Property Length -Sum).Sum) }
    return [pscustomobject]@{ Files = $files.Count; Bytes = $sum }
}

function Format-Size {
    param([long]$Bytes)
    if ($Bytes -ge 1GB) { return ('{0:N2} GB' -f ($Bytes / 1GB)) }
    if ($Bytes -ge 1MB) { return ('{0:N2} MB' -f ($Bytes / 1MB)) }
    if ($Bytes -ge 1KB) { return ('{0:N1} KB' -f ($Bytes / 1KB)) }
    return ('{0} B' -f $Bytes)
}

# 只对“文本类”文件做域名替换；二进制/图片/字体/APK 跳过
$BinaryExt = @('.png','.jpg','.jpeg','.gif','.webp','.ico','.svg','.woff','.woff2',
               '.ttf','.eot','.otf','.apk','.map','.wasm','.zip','.gz','.7z','.mp4','.mp3','.pdf')

# ---------------------------------------------------------------------------
# 1. 清空旧副本并复制（幂等）
# ---------------------------------------------------------------------------
if (Test-Path -LiteralPath $OutFull) {
    Write-Host '[1/6] 删除旧副本 ...' -ForegroundColor Green
    Remove-Item -LiteralPath $OutFull -Recurse -Force
} else {
    Write-Host '[1/6] 首次生成副本 ...' -ForegroundColor Green
}
# 注意：目标目录必须“不存在”，Copy-Item 才会把源目录连同内容重命名/复制为 $OutFull；
# 若先创建空目录再复制，会变成 $OutFull\zcx\...，所以这里只创建父目录。
$outParent = Split-Path -Parent $OutFull
if (-not (Test-Path -LiteralPath $outParent)) {
    New-Item -ItemType Directory -Path $outParent -Force | Out-Null
}
Copy-Item -LiteralPath $SourceFull -Destination $OutFull -Recurse -Force
if (-not (Test-Path -LiteralPath (Join-Path $OutFull 'index.html'))) {
    throw "复制结果异常：$OutFull 下没有 index.html，请检查 -SourceDir 是否指向 zcx 目录。"
}
$copied = Get-DirStat $OutFull
Write-Host ("      已复制 {0} 个文件，{1}" -f $copied.Files, (Format-Size $copied.Bytes))

$srcStat = Get-DirStat $SourceFull

# ---------------------------------------------------------------------------
# 2. 排除 wap\api（卖家保存的接口响应快照，约 200 个 *.action 假数据）
#    原因：该目录位于 WAP 静态根下，原样部署后 nginx 会把 /wap/api/xxx.action
#    当静态文件直接返回；后台 JSP 里 <base> + "wap/api/realtime!execute.action"
#    的调用会读到过期 JSON，导致后台行情/统计显示假数据。必须排除。
# ---------------------------------------------------------------------------
Write-Host '[2/6] 排除 wap\api\ 接口快照目录 ...' -ForegroundColor Green
$wapApiPath = Join-Path $OutFull 'wap\api'
$wapApiFiles = 0
$wapApiBytes = 0L
if (Test-Path -LiteralPath $wapApiPath) {
    $stat = Get-DirStat $wapApiPath
    $wapApiFiles = $stat.Files
    $wapApiBytes = $stat.Bytes
    Remove-Item -LiteralPath $wapApiPath -Recurse -Force
}
Write-Host ("      已排除 {0} 个文件，{1}（部署包中不再包含 wap/api/）" -f $wapApiFiles, (Format-Size $wapApiBytes))

# ---------------------------------------------------------------------------
# 3. 清理 index.html / wap\index.html 中卖家注入内容
# ---------------------------------------------------------------------------
Write-Host '[3/6] 清理 PC/WAP index.html 注入内容 ...' -ForegroundColor Green

$cleanupReport = New-Object System.Collections.ArrayList

function Clean-InjectedIndex {
    param([string]$Path, [string]$Label)

    $r = Read-TextPreserveBom -Path $Path
    $before = $r.Text
    $linesBefore = ($before -split "`n").Count
    $nl = if ($before.Contains("`r`n")) { "`r`n" } else { "`n" }

    # 3.1 删除所有包含 block.js / cdnjs page-accelerator 的整行（含 WAP 里注释掉的 block.js 行）
    $before2 = $before
    $before = [regex]::Replace($before, '(?im)^[^\r\n]*(?:block\.js|cdnjs\.cloudflare\.com)[^\r\n]*\r?\n?', '')
    $removedBlockJs  = ([regex]::Matches($before2, '(?i)block\.js')).Count
    $removedCdnjs    = ([regex]::Matches($before2, '(?i)cdnjs\.cloudflare\.com')).Count

    # 3.2 删除从 365ym.com WhatsApp 悬浮按钮开始、到 base64 伪 SEO 脚本结束的整段尾巴
    #     这段包含：<a href="https://www.365ym.com"> + <img wabutton> + <style>.wabutton</style>
    #               + <script>decodeBase64 伪 keywords/description</script>
    $removedTail = 0
    $tailRe = '(?s)\s*<a href="https://www\.365ym\.com">.*?</script>\s*(?=</body>)'
    $m = [regex]::Match($before, $tailRe)
    if ($m.Success) {
        $before = [regex]::Replace($before, $tailRe, $nl + '    ')
        $removedTail = 1
    }

    # 3.3 标题改成 Vexus（原为“365ym源码网 365ym.com”）
    $titleChanged = $false
    $newText = [regex]::Replace($before, '(?s)<title>.*?</title>', '<title>Vexus</title>')
    if ($newText -ne $before) { $titleChanged = $true }
    $before = $newText

    # 3.4 兜底：若仍残留 365ym/wukungymw 等关键字（例如结构被卖家改过），逐个标记出来
    $leftAd = ([regex]::Matches($before, '(?i)365ym|wukungymw|wukongyw')).Count

    $linesAfter = ($before -split "`n").Count
    if ($before -ne $r.Text) {
        Write-TextPreserveBom -Path $Path -Text $before -HasBom $r.HasBom
    }

    [void]$cleanupReport.Add([pscustomobject]@{
        File            = $Label
        RemovedLines    = [Math]::Max(0, $linesBefore - $linesAfter)
        BlockJsRefs     = $removedBlockJs
        CdnjsRefs       = $removedCdnjs
        RemovedAdBlock  = $removedTail
        TitleFixed      = $titleChanged
        ResidualAdWords = $leftAd
    })
    Write-Host ("      {0}: 删除 {1} 行；block.js 引用 {2} 处，cdnjs {3} 处，广告尾巴 {4} 段，标题{5}" -f `
        $Label, [Math]::Max(0, $linesBefore - $linesAfter), $removedBlockJs, $removedCdnjs,
        $removedTail, $(if ($titleChanged) { '已改' } else { '未命中(检查结构)' }))
}

$pcIndex  = Join-Path $OutFull 'index.html'
$wapIndex = Join-Path $OutFull 'wap\index.html'
if (Test-Path -LiteralPath $pcIndex)  { Clean-InjectedIndex -Path $pcIndex  -Label 'index.html' }
else { Write-Host '      [警告] 未找到 index.html' -ForegroundColor Yellow }
if (Test-Path -LiteralPath $wapIndex) { Clean-InjectedIndex -Path $wapIndex -Label 'wap/index.html' }
else { Write-Host '      [警告] 未找到 wap/index.html' -ForegroundColor Yellow }

# ---------------------------------------------------------------------------
# 4. 删除 block.js（PC 根 + WAP）、APP 安装包，处理 app.html 下载链接，
#    并清理产物中卖家遗留的第三方外链 / 回传后门
# ---------------------------------------------------------------------------
Write-Host '[4/6] 删除防调试脚本 / APP 安装包 / 第三方后门 ...' -ForegroundColor Green
$deletedFiles   = New-Object System.Collections.ArrayList
$backdoorReport = New-Object System.Collections.ArrayList

foreach ($rel in @('block.js', 'wap\block.js')) {
    $p = Join-Path $OutFull $rel
    if (Test-Path -LiteralPath $p) {
        $len = (Get-Item -LiteralPath $p).Length
        Remove-Item -LiteralPath $p -Force
        [void]$deletedFiles.Add([pscustomobject]@{ File = ($rel -replace '\\','/'); Bytes = $len; Reason = 'F12 防调试脚本（卖家注入）+ 365ym 广告注释' })
        Write-Host ("      已删除 {0}（{1}）" -f ($rel -replace '\\','/'), (Format-Size $len))
    }
}

$appHtml = Join-Path $OutFull 'app.html'
if (-not $KeepAppPackages) {
    foreach ($rel in @('Vexus.apk', 'Vexus.mobileconfig')) {
        $p = Join-Path $OutFull $rel
        if (Test-Path -LiteralPath $p) {
            $len = (Get-Item -LiteralPath $p).Length
            Remove-Item -LiteralPath $p -Force
            [void]$deletedFiles.Add([pscustomobject]@{ File = $rel; Bytes = $len; Reason = '来路不明的安装包/描述文件，默认不发布（安全风险）' })
            Write-Host ("      已删除 {0}（{1}）" -f $rel, (Format-Size $len))
        }
    }
    # app.html 是卖家留的 App 下载落地页，同步摘掉下载按钮，避免 404 死链
    if (Test-Path -LiteralPath $appHtml) {
        $r = Read-TextPreserveBom -Path $appHtml
        $t = $r.Text
        $t = [regex]::Replace($t, '(?s)\s*<a href="Vexus\.mobileconfig">.*?</a>', '')
        $t = [regex]::Replace($t, '(?s)\s*<a href="Vexus\.apk">.*?</a>', '')
        $t = $t.Replace('<div class="download">', '<div class="download" style="display:none">')
        if ($t -ne $r.Text) {
            Write-TextPreserveBom -Path $appHtml -Text $t -HasBom $r.HasBom
            Write-Host '      已摘除 app.html 内的 APK / mobileconfig 下载链接（容器隐藏）'
        }
    }
} else {
    Write-Host '      [保留] Vexus.apk / Vexus.mobileconfig（安全风险自负，建议自行重签名）' -ForegroundColor Yellow
}

# 4.1 PC 下载页 js\chunk-66efdf58：iOS 下载按钮硬编码指向卖家第三方域名
#     https://down.uchajq0.com/Vrex.app（来路不明的安装包分发站），Android 指向不存在的
#     android.apk。统一改成跳转网页版 /wap/，避免把用户导流到可疑站点。
$chunkDown = Join-Path $OutFull 'js\chunk-66efdf58.8c9b61d3.js'
if (Test-Path -LiteralPath $chunkDown) {
    $r = Read-TextPreserveBom -Path $chunkDown
    $t = $r.Text
    $nUch = ([regex]::Matches($t, [regex]::Escape('https://down.uchajq0.com/Vrex.app'))).Count
    $nApk = ([regex]::Matches($t, [regex]::Escape('"android.apk"'))).Count
    $t = $t.Replace('https://down.uchajq0.com/Vrex.app', '/wap/').Replace('"android.apk"', '"/wap/"')
    if ($t -ne $r.Text) {
        Write-TextPreserveBom -Path $chunkDown -Text $t -HasBom $r.HasBom
        [void]$backdoorReport.Add([pscustomobject]@{ File = 'js/chunk-66efdf58.8c9b61d3.js'; Action = 'iOS/Android 下载链接改跳 /wap/'; RemovedUchajq0 = $nUch; RemovedApkRef = $nApk })
        Write-Host ("      已改 js/chunk-66efdf58：第三方下载域名 {0} 处、android.apk 引用 {1} 处 -> /wap/" -f $nUch, $nApk)
    }
}

# 4.2 WAP 入口 js\app.*.js：verifyLink() 失败时会调用 getConditionUrl()，把机器码/用户名
#     加密后回传 https://www.anedhaude.xyz/...，并接受远端下发的 nextVersion 与新接口地址，
#     属于“远程控制 / 指纹回传”后门。这里整段清空 getConditionUrl 的方法体（保留空方法）。
$wapAppJs = Join-Path $OutFull 'wap\js\app.b1f9f5578f88f56a.js'
if (Test-Path -LiteralPath $wapAppJs) {
    $r = Read-TextPreserveBom -Path $wapAppJs
    $t = $r.Text
    $startMarker = 'getConditionUrl(){'
    $endMarker   = ',computed:{'
    $startIdx = $t.IndexOf($startMarker, [System.StringComparison]::Ordinal)
    $removedAnedhaude = ([regex]::Matches($t, [regex]::Escape('www.anedhaude.xyz'))).Count
    if ($startIdx -ge 0) {
        $endIdx = $t.IndexOf($endMarker, $startIdx, [System.StringComparison]::Ordinal)
        if ($endIdx -gt $startIdx) {
            $removedLen = $endIdx - $startIdx
            # endMarker 本身以 ',' 开头，所以拼接时保留 $endIdx 起的 ",computed:{ ..."
            $t = $t.Substring(0, $startIdx) + 'getConditionUrl(){}}' + $t.Substring($endIdx)
            # 结果形如 getConditionUrl(){}},computed:{ ... }（空方法 + 正常闭合 methods 对象）
            Write-TextPreserveBom -Path $wapAppJs -Text $t -HasBom $r.HasBom
            [void]$backdoorReport.Add([pscustomobject]@{ File = 'wap/js/app.b1f9f5578f88f56a.js'; Action = '清空 getConditionUrl() 回传后门'; RemovedBytes = $removedLen; RemovedAnedhaudeRef = $removedAnedhaude })
            Write-Host ("      已清空 wap/js/app.*：getConditionUrl() 回传后门（移除 {0} 字节，anedhaude 引用 {1} 处）" -f $removedLen, $removedAnedhaude)
        } else {
            Write-Host '      [警告] wap/js/app.*：未定位到 getConditionUrl() 尾部标记，未修改' -ForegroundColor Yellow
        }
    }
}

# 4.3 WAP PWA manifest：名称被卖家改成“Vexus - 优选源码网 yxymk.com”，改回 Vexus
$manifest = Join-Path $OutFull 'wap\desk\manifest.json'
if (Test-Path -LiteralPath $manifest) {
    $r = Read-TextPreserveBom -Path $manifest
    $t = [regex]::Replace($r.Text, '"name"\s*:\s*"[^"]*"', '"name": "Vexus"')
    if ($t -ne $r.Text) {
        Write-TextPreserveBom -Path $manifest -Text $t -HasBom $r.HasBom
        [void]$backdoorReport.Add([pscustomobject]@{ File = 'wap/desk/manifest.json'; Action = 'PWA 名称去广告（yxymk.com）' })
        Write-Host '      已修正 wap/desk/manifest.json 的 PWA 名称（去掉 yxymk.com 广告）'
    }
}

# 4.4 app.html 头部残留 "saved from url=https://www.asiaex-pro.com/..." 注释，去掉
if (Test-Path -LiteralPath $appHtml) {
    $r = Read-TextPreserveBom -Path $appHtml
    $t = [regex]::Replace($r.Text, '(?m)^[ \t]*<!--[ \t]*saved from url=.*?-->[ \t]*\r?\n?', '')
    if ($t -ne $r.Text) {
        Write-TextPreserveBom -Path $appHtml -Text $t -HasBom $r.HasBom
        [void]$backdoorReport.Add([pscustomobject]@{ File = 'app.html'; Action = '移除 asiaex-pro.com 来源注释' })
        Write-Host '      已移除 app.html 顶部 asiaex-pro.com 来源注释'
    }
}

# ---------------------------------------------------------------------------
# 5. 全局替换硬编码域名 kelubit.id -> 新域名（含 wss:// 与 vexus. 子域）
# ---------------------------------------------------------------------------
Write-Host '[5/6] 替换硬编码域名 kelubit.id ...' -ForegroundColor Green

# 必须先替换带子域 / 带协议的更具体写法，最后兜底裸域名
# 注意：vexus.kelubit.id 这种“二级子域”要整体替换成新域名，不能简单把 kelubit.id 换掉
# （否则会变成 vexus.新域名，且该子域通常没有解析）。
$replacePairs = @(
    @{ Old = 'https://vexus.kelubit.id'; New = "https://$Domain"; Key = 'httpsVexus' },
    @{ Old = 'wss://kelubit.id';         New = "wss://$Domain";   Key = 'wss'       },
    @{ Old = 'https://kelubit.id';       New = "https://$Domain"; Key = 'https'     },
    @{ Old = 'kelubit.id';               New = $Domain;           Key = 'bare'      }
)
$stat = [ordered]@{ httpsVexus = 0; wss = 0; https = 0; bare = 0 }
$domainFiles = New-Object System.Collections.ArrayList
$allFiles = @(Get-ChildItem -LiteralPath $OutFull -Recurse -File)
$scanned = 0

foreach ($f in $allFiles) {
    $ext = $f.Extension.ToLowerInvariant()
    if ($BinaryExt -contains $ext) { continue }
    if ($f.Length -gt 20MB) { continue }
    $scanned++

    $bytes = [System.IO.File]::ReadAllBytes($f.FullName)
    if ($bytes.Length -ge 3 -and $bytes[0] -eq 0xEF -and $bytes[1] -eq 0xBB -and $bytes[2] -eq 0xBF) { $hasBom = $true } else { $hasBom = $false }
    $text = [System.IO.File]::ReadAllText($f.FullName)
    if ($text.IndexOf('kelubit', [System.StringComparison]::OrdinalIgnoreCase) -lt 0) { continue }

    $orig = $text
    $fileTotal = 0
    foreach ($pair in $replacePairs) {
        $cnt = ([regex]::Matches($text, [regex]::Escape($pair.Old))).Count
        if ($cnt -gt 0) {
            $text = $text.Replace($pair.Old, $pair.New)
            $stat[$pair.Key] += $cnt
            $fileTotal += $cnt
        }
    }
    # 保险：清理形如 xxx.kelubit.id 的其他子域
    $leftover = ([regex]::Matches($text, 'kelubit\.id')).Count
    if ($leftover -gt 0) {
        $text = [regex]::Replace($text, '(?i)(?:[a-z0-9-]+\.)?kelubit\.id', $Domain)
        $stat['bare'] += $leftover
        $fileTotal += $leftover
    }
    if ($text -ne $orig) {
        Write-TextPreserveBom -Path $f.FullName -Text $text -HasBom $hasBom
        $rel = $f.FullName.Substring($OutFull.Length).TrimStart('\') -replace '\\','/'
        [void]$domainFiles.Add([pscustomobject]@{ File = $rel; Replacements = $fileTotal })
    }
}

$domainTotal = $stat['httpsVexus'] + $stat['wss'] + $stat['https'] + $stat['bare']
Write-Host ("      扫描 {0} 个文本文件，替换 {1} 处（vexus子域 {2} / wss {3} / https {4} / 裸域名兜底 {5}）" -f `
    $scanned, $domainTotal, $stat['httpsVexus'], $stat['wss'], $stat['https'], $stat['bare'])
foreach ($df in $domainFiles) { Write-Host ("        - {0} x{1}" -f $df.File, $df.Replacements) }

# 5.1 断言：全量兜底 + 0 命中校验
#     （保险起见再扫一遍，防止个别文件因短暂占用/写入失败而残留；最多重试 3 轮）
$kelubitLeft = @()
for ($round = 1; $round -le 3; $round++) {
    $kelubitLeft = @(Get-ChildItem -LiteralPath $OutFull -Recurse -File | Where-Object {
        $BinaryExt -notcontains $_.Extension.ToLowerInvariant() -and $_.Length -le 20MB
    } | Where-Object {
        [System.IO.File]::ReadAllText($_.FullName).IndexOf('kelubit', [System.StringComparison]::OrdinalIgnoreCase) -ge 0
    })
    if ($kelubitLeft.Count -eq 0) { break }
    Write-Host ("      [重试 {0}/3] 仍有 {1} 个文件含 kelubit，重新全量替换 ..." -f $round, $kelubitLeft.Count) -ForegroundColor Yellow
    foreach ($f in $kelubitLeft) {
        $r = Read-TextPreserveBom -Path $f.FullName
        $cntLeft = ([regex]::Matches($r.Text, '(?i)kelubit\.id')).Count
        $t = [regex]::Replace($r.Text, '(?i)(?:[a-z0-9-]+\.)?kelubit\.id', $Domain)
        $stat['bare'] += $cntLeft
        if ($t -ne $r.Text) { Write-TextPreserveBom -Path $f.FullName -Text $t -HasBom $r.HasBom }
    }
}
if ($kelubitLeft.Count -gt 0) {
    throw "域名替换断言失败：仍有 $($kelubitLeft.Count) 个文件含 kelubit.id，脚本中止（不会产出带残留的部署包）。请检查文件是否被杀毒软件占用后重跑。"
}
$domainTotal = $stat['httpsVexus'] + $stat['wss'] + $stat['https'] + $stat['bare']
Write-Host '      [断言通过] kelubit.id 全量 0 命中' -ForegroundColor Green

# 5.2 断言：所有 wss:// 地址必须是新域名（尤其 WAP 行情/交易 WS，不能连卖家服务器）
$wsUrls = New-Object System.Collections.ArrayList
foreach ($f in (Get-ChildItem -LiteralPath $OutFull -Recurse -File -Filter '*.js')) {
    $t = [System.IO.File]::ReadAllText($f.FullName)
    foreach ($m in [regex]::Matches($t, 'wss?://[A-Za-z0-9._\-/:]+')) {
        if ($m.Value -notmatch [regex]::Escape($Domain)) {
            $rel = $f.FullName.Substring($OutFull.Length).TrimStart('\') -replace '\\','/'
            [void]$wsUrls.Add([pscustomobject]@{ File = $rel; Url = $m.Value })
        }
    }
}
if ($wsUrls.Count -gt 0) {
    Write-Host '      [警告] 发现非新域名的 WebSocket 地址，请人工确认：' -ForegroundColor Yellow
    $wsUrls | ForEach-Object { Write-Host ("         {0} -> {1}" -f $_.File, $_.Url) }
} else {
    Write-Host ("      [断言通过] 所有 WebSocket 地址均为新域名 wss://{0}" -f $Domain) -ForegroundColor Green
}

# ---------------------------------------------------------------------------
# 6. 自检 + 统计 + 生成 patch-report.json
# ---------------------------------------------------------------------------
Write-Host '[6/6] 自检与统计 ...' -ForegroundColor Green

function Test-Residual {
    param(
        [string[]]$Patterns,
        [string[]]$OnlyExt = @()   # 为空表示扫描全部文本文件；否则只扫这些扩展名（如 .html）
    )
    $hits = New-Object System.Collections.ArrayList
    foreach ($f in (Get-ChildItem -LiteralPath $OutFull -Recurse -File)) {
        $ext = $f.Extension.ToLowerInvariant()
        if ($OnlyExt.Count -gt 0 -and ($OnlyExt -notcontains $ext)) { continue }
        if ($BinaryExt -contains $ext) { continue }
        if ($f.Length -gt 20MB) { continue }
        $text = [System.IO.File]::ReadAllText($f.FullName)
        foreach ($p in $Patterns) {
            $c = ([regex]::Matches($text, $p, [System.Text.RegularExpressions.RegexOptions]::IgnoreCase)).Count
            if ($c -gt 0) {
                $rel = $f.FullName.Substring($OutFull.Length).TrimStart('\') -replace '\\','/'
                [void]$hits.Add([pscustomobject]@{ File = $rel; Pattern = $p; Count = $c })
            }
        }
    }
    return $hits
}

$resKelubit = @(Test-Residual -Patterns @('kelubit\.id'))
# 广告/注入关键字只在 html 里校验：minified js 的 base64 内联图片可能偶然包含 "365ym" 字样，属误报
$resAd      = @(Test-Residual -Patterns @('365ym', 'wukungymw', 'wukongyw', 'cdnjs\.cloudflare\.com', 'page-accelerator', 'block\.js', 'wabutton') -OnlyExt @('.html'))
# 第三方后门/导流域名：只扫 js
$resBackdoor = @(Test-Residual -Patterns @('anedhaude', 'uchajq0', 'asiaex-pro') -OnlyExt @('.js'))
$wapApiResidual = Test-Path -LiteralPath (Join-Path $OutFull 'wap\api')

$outStat = Get-DirStat $OutFull
$deletedCount = $deletedFiles.Count + $wapApiFiles

Write-Host ''
Write-Host '--------------------- 结果汇总 ---------------------' -ForegroundColor Cyan
Write-Host ("  原始目录 : {0} 个文件 / {1}" -f $srcStat.Files, (Format-Size $srcStat.Bytes))
Write-Host ("  部署目录 : {0} 个文件 / {1}" -f $outStat.Files, (Format-Size $outStat.Bytes))
Write-Host ("  域名替换 : {0} 处（{1} 个文件被改写）" -f $domainTotal, $domainFiles.Count)
Write-Host ("  删除文件 : {0} 个（其中 wap/api 快照 {1} 个；block.js 2 个；APP 包 {2} 个）" -f `
    $deletedCount, $wapApiFiles, $(if ($KeepAppPackages) { 0 } else { 2 }))
Write-Host ("  后门清理 : {0} 处（第三方下载域名/指纹回传/PWA广告/来源注释）" -f $backdoorReport.Count)
Write-Host ("  残留自检 : kelubit={0} 项；广告/注入={1} 项；后门域名={2} 项；wap/api 目录存在={3}" -f `
    $resKelubit.Count, $resAd.Count, $resBackdoor.Count, $wapApiResidual)
Write-Host ("  强制断言 : kelubit.id 0 命中={0}；非新域名 WebSocket={1} 个" -f `
    ($kelubitLeft.Count -eq 0), $wsUrls.Count)
if ($resKelubit.Count -gt 0) {
    Write-Host '  [警告] 仍有 kelubit.id 残留，请检查：' -ForegroundColor Yellow
    $resKelubit | ForEach-Object { Write-Host ("         {0} [{1}] x{2}" -f $_.File, $_.Pattern, $_.Count) }
}
if ($resAd.Count -gt 0) {
    Write-Host '  [警告] 仍有注入关键字残留，请人工复核：' -ForegroundColor Yellow
    $resAd | ForEach-Object { Write-Host ("         {0} [{1}] x{2}" -f $_.File, $_.Pattern, $_.Count) }
}
if ($resBackdoor.Count -gt 0) {
    Write-Host '  [警告] 仍有第三方后门域名残留，请人工复核：' -ForegroundColor Yellow
    $resBackdoor | ForEach-Object { Write-Host ("         {0} [{1}] x{2}" -f $_.File, $_.Pattern, $_.Count) }
}
if ($wapApiResidual) { Write-Host '  [警告] wap/api 目录仍存在！' -ForegroundColor Yellow }
Write-Host '----------------------------------------------------' -ForegroundColor Cyan

$report = [ordered]@{
    generatedAt          = (Get-Date).ToString('yyyy-MM-dd HH:mm:ss zzz')
    script               = 'patch-frontend.ps1'
    domain               = $Domain
    sourceDir            = $SourceFull
    outDir               = $OutFull
    keepAppPackages      = [bool]$KeepAppPackages
    source               = [ordered]@{ files = $srcStat.Files; bytes = $srcStat.Bytes }
    output               = [ordered]@{ files = $outStat.Files; bytes = $outStat.Bytes }
    wapApiExcluded       = [ordered]@{ files = $wapApiFiles; bytes = $wapApiBytes }
    domainReplacements   = [ordered]@{
        total        = $domainTotal
        vexusSub     = $stat['httpsVexus']
        wss          = $stat['wss']
        https        = $stat['https']
        bareFallback = $stat['bare']
        files        = @($domainFiles)
    }
    htmlCleanup          = @($cleanupReport)
    backdoorCleanup      = @($backdoorReport)
    deletedFiles         = @($deletedFiles)
    checks               = [ordered]@{
        residualKelubit   = @($resKelubit)
        residualInjection = @($resAd)
        residualBackdoor  = @($resBackdoor)
        wapApiDirPresent  = [bool]$wapApiResidual
        kelubitZeroHit    = [bool]($kelubitLeft.Count -eq 0)
        wsNonDomainUrls   = @($wsUrls)
        wsAssertionPassed = [bool]($wsUrls.Count -eq 0)
    }
}
$reportPath = Join-Path $ScriptDir 'patch-report.json'
$report | ConvertTo-Json -Depth 8 | Out-File -LiteralPath $reportPath -Encoding utf8
Write-Host ("  报告已写入：{0}" -f $reportPath)
Write-Host ''
Write-Host ("完成。把 {0} 目录内容上传到服务器 /www/wwwroot/vexus/site 即可。" -f $OutFull) -ForegroundColor Green
if ($Domain -eq 'your-domain.com') {
    Write-Host '注意：目前仍是占位域名，正式发布前务必用 -Domain 你的域名 重新生成。' -ForegroundColor Yellow
}
