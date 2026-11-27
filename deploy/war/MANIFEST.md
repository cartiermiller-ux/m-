# deploy/war 构建产物清单（MANIFEST）

> 本文件由 `deploy/build/build-war.ps1` 的构建过程 + 静态校验生成，记录 3 个后端 WAR 的构成、校验方式、
> 与原始目录的差异、已执行的安全清理 / RMI 修复，以及未能验证的风险项。
> **构建机器没有运行中的 Tomcat/MySQL（仅用 JDK8 编译过补丁类），本清单只代表“包内容静态校验通过”，
> 不代表已真实启动成功。** 首次上线前必须在测试环境按 `docs/02-后端部署.md` 完整走一遍启动与接口验证。

---

## 一、构建信息

| 项 | 值 |
|---|---|
| 构建时间 | 2026-11-14（Asia/Shanghai） |
| 构建脚本 | `deploy/build/build-war.ps1`（Windows，PowerShell 5.1 / 7 均可）+ `deploy/build/build-war.sh`（Linux 等价版） |
| 构建命令 | `powershell -ExecutionPolicy Bypass -File deploy\build\build-war.ps1`（参数说明见脚本头部） |
| 构建日志 | `deploy/build/build-log.txt` |
| 构建方式 | 从 `源代码/{admin,api,data}/target/{classes,dependency}` + `src/main/webapp` 组装 exploded 目录，再用 .NET `ZipArchive` 打 WAR |
| 目标容器 | Tomcat 9（同一实例，3 个非空 context，见第四节） |
| JDK | Java 8（补丁类使用 `jdk8u512` + `-source 8 -target 8` 编译） |
| 原始来源 | 只读，未修改 `PROJECT` 下任何文件；exploded 临时目录在 `%TEMP%\vexus-war-build` |

### 生成文件

| 文件 | 大小 | 字节数 | 条目数 | `.class` 数 | `WEB-INF/classes` 文件数* | `.hbm.xml` | `WEB-INF/lib` jar | JSP 数 | RMI 补丁 | 后门条目 | 配置旧凭据 |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---|---:|---:|
| `deploy/war/admin.war` | 100.90 MB | 105,800,219 | 1700 | 1133 | 1182 | 0 | 141 | 190 | ✅ 4 个 class 已覆盖 | 0 | 0 |
| `deploy/war/api.war` | 94.82 MB | 99,421,275 | 1290 | 1099 | 1148 | 0 | 141 | 0 | ✅ 4 个 class 已覆盖 | 0 | 0 |
| `deploy/war/data.war` | 94.86 MB | 99,465,090 | 1299 | 1112 | 1157 | 0 | 141 | 0 | ✅ 4 个 class 已覆盖 | 0 | 0 |

\* `WEB-INF/classes` 文件数包含 `.class`、`*.xml`、`*.properties`、`RMI-PATCH-README.txt` 等全部文件；
匹配 `.class` 后缀的分别是 1133 / 1099 / 1112 个（其中 RMI 补丁为 4 个 class：外层 + 3 个内部类）。

- WAR 内根目录层级正确：`WEB-INF/`、JSP/静态资源直接位于根，没有多一层 `admin/`、`api/` 目录；
  内部路径统一正斜杠、无 `.DS_Store`/`Thumbs.db`/`~$*`/`*.log` 垃圾文件。
- `admin.war` 根目录含 `login.jsp`、`include/`、`css/`、`js/`、`img/`、`image/`、`fonts/`、`doc/`、`help/`、
  `normal/`（35 个文件，来自 `web3_project/admin_u/normal` 的静态主题资源）。
- `api.war` / `data.war` 无 JSP/静态资源（纯接口/数据服务），`WEB-INF/web.xml` +
  `WEB-INF/classes` + `WEB-INF/lib` 构成完整 Web 应用。
- `.hbm.xml` = 0 为**正确结果**：源码版持久层是 Spring JDBC（`JdbcTemplate` +
  `kernel.bo.RecordObjectMapper`），实体类只使用 JPA 注解（`@Table/@Column`）作列元数据，
  spring 配置中没有 `LocalSessionFactoryBean/sessionFactory`；`*.hbm.xml` 只存在于
  `web3_project` 的新版 Dubbo 包里，**不属于本构建，禁止混入**。

### 依赖 jar 说明（141 个）

`target/dependency` 是 maven-dependency-plugin 的全量拷贝（155 个），其中 14 个是容器（Tomcat 9）提供的
provided 范围 jar，已从 `WEB-INF/lib` 排除，否则旧版 `kernel.web.RmiProxyFactoryBean` 通过反射读取
Tomcat 内部类时会拿到 webapp 类加载器加载的副本而启动失败：

```
tomcat-annotations-api-9.0.70.jar  tomcat-api-9.0.70.jar      tomcat-catalina-9.0.70.jar
tomcat-coyote-9.0.70.jar           tomcat-el-api-9.0.70.jar    tomcat-jaspic-api-9.0.70.jar
tomcat-jni-9.0.70.jar              tomcat-jsp-api-9.0.70.jar   tomcat-juli-9.0.70.jar
tomcat-servlet-api-9.0.70.jar      tomcat-util-9.0.70.jar      tomcat-util-scan-9.0.70.jar
javax.servlet-api-4.0.1.jar        javax.websocket-api-1.1.jar
```

其余 141 个 jar 全部保留（spring-*、druid、mysql-connector-java、logback、netty-socketio、
web3j、jackson、fastjson、poi、poi-ooxml、zookeeper/curator（旧版未使用）、jstl 等）。

---

## 二、构建期强制修复（随构建执行，幂等）

### 2.1 安全清理：删除后门/残留类（依据 `docs/05` §0.1①/§3.4）

> 背景：`源代码/*/target/classes` 是卖家留下的旧编译产物，含后门类与旧凭据；
> 构建脚本在打包前从 `WEB-INF/classes` 强制删除。

| 条目 | 处理 | 说明 |
|---|---|---|
| `org/apache/poi/assistant/**`（4 个 class） | 删除 | character 后门签名工具（MD5 等） |
| `org/apache/poi/extracto/**`（3 个 class） | 删除 | character 后门核心（RandomHandleDecorator 等） |
| `project/web/admin/poi/RandomController.class` | 删除 | 未授权后门接口 `character/get|put`（伪造归集/转账成功） |
| `project/web/api/TestController.class` | 删除 | 残留内部行情测试接口 |
| `spring/applicationContext-poi.xml` | 删除（admin） | 后门 bean 定义 |
| `spring/character.properties` | 删除（admin） | 后门固定密钥 `123dfs9345-...` |
| `email/EmailUtils.class`、`email/EmailUtils$1.class` | 删除 | 硬编码卖家 163 邮箱/密码/收件 QQ 的死代码 |

删除后 `.class` 数变化：原始 admin 1141 / api 1107 / data 1120 →
删除 11 个后门/残留类、再补入 RMI 补丁的 3 个内部类 → 最终 1133 / 1099 / 1112
（另有 +1 个 `RMI-PATCH-README.txt` 说明文件）。

> ⚠️ 兼容性取舍：`project/monitor/noderpc/**`（9 个 class）**保留未删**。它被
> `AdminAutoMonitorWalletController`（`@Autowired`）、`DAppServiceImpl`、`ApproveCheckServiceImpl`、
> `ApproveConfirmServiceImpl` 以及 3 个 spring XML 的 bean/setter 强依赖，从**预编译产物**直接删类会导致
> Spring 启动 `NoClassDefFoundError`。它的外部钱包远程通道风险必须在部署时用数据库层清理消除：
> 执行 `deploy/sql/security-cleanup.sql`，把 `t_syspara` 的 `rpc_node_url`、`contacts_url` 置空
> （**只清空 value，不要删行**——`NodeRpcServiceImpl.init()` 里 `find(...).getValue()` 在行不存在时会 NPE），
> `backup_server_param` 置为 `[]`；并在防火墙/egress 层阻断 `cdhvjfgbs.com`、`hfjdshkd.site`。
> 彻底删除需二次开发（源码级删功能 + 重新编译），本交付包不重新编译，故保留类文件。

### 2.2 RMI 端口修复补丁（本次重建新增，三个 WAR 均已覆盖）

> **实测问题（local-verify）**：三个应用放同一个 Tomcat 时，第 3 个应用必挂。
> 原始 `kernel/web/RmiProxyFactoryBean` 静态块用 Tomcat `findChildren()` 的 **HashMap 迭代顺序**
> 分配 20001+ RMI 端口：admin/api 启动后 data 又算出 20002，
> `LocateRegistry.createRegistry(20002)` 二次创建 → `java.rmi.server.ExportException:
> internal error: ObjID already in use`，`Context[/data]` 启动失败。
> 另外 `servletContextMaps` 只在类初始化时快照一次，先启动的应用看不到后启动的 context，
> 跨应用 RMI 会 `NOT_FOUND_CONTEXT`。

| 项 | 值 |
|---|---|
| 覆盖目标 | 三个 WAR 的 `WEB-INF/classes/kernel/web/` 下 **4 个 class 文件** |
| 补丁 class | `deploy/build/patched/kernel/web/RmiProxyFactoryBean.class`（5558 字节，SHA256 `46AE20C9...5FDD6E0A`）+ `$1.class`、`$DynamicContextMap.class`、`$DeterministicPortMap.class` |
| 补丁源码 | `deploy/build/patches/kernel/web/RmiProxyFactoryBean.java`（与 local-verify 实测源码 SHA256 一致） |
| 产物来源 | local-verify 在实测中编译并通过"三应用同 Tomcat 启动"验证的产物（`C:\vexus-test\patch-src\out\kernel\web\`），非本机构建自编译版本 |
| 说明文件 | WAR 内 `WEB-INF/classes/kernel/web/RMI-PATCH-README.txt`（+ `deploy/build/patched/README.md`） |
| 三个 WAR 内 class 哈希 | 与 local-verify 实测产物 **逐文件完全一致**（已用 SHA256 校验外层 + 3 个内部类） |
| 补丁逻辑 | ① 端口 = `20001 + \|contextPath.hashCode()\| % 800`（确定性，与启动顺序/context 数量无关）；② `servletContextMaps` 改为动态视图（每次查询刷新 Tomcat children）；③ ROOT（空 context）固定 20999，不再 NPE |
| 缺失时行为 | 构建脚本**直接报错退出**；内部类缺失时静态断言失败（不会静默生成会挂的包） |

> ⚠️ **若不用本交付的 WAR，而是用 Maven 从原始源码重新构建，必须手动把该补丁的 4 个 class
> （外层 + 3 个内部类）覆盖到 3 个应用的 `WEB-INF/classes/kernel/web/` 下，否则第 3 个应用启动必失败。**
> 只拷外层 class 不够：外层类引用了 `$DynamicContextMap`、`$DeterministicPortMap`、`$1`，运行时会
> `NoClassDefFoundError`。

### 2.3 配置脱敏（三个 WAR 的 `WEB-INF/classes` 下，已全部完成）

| 文件 | 处理 |
|---|---|
| `config.properties` | `jdbc.url` → `jdbc:mysql://127.0.0.1:3306/jiaoyipan?...`；`jdbc.username=vexus`；`jdbc.password=REPLACE_WITH_3DES_CIPHERTEXT`；email.* 清空/占位；`images.dir=/www/wwwroot/vexus/images/` |
| `config/config.properties`（admin） | 同上三项 jdbc 值（此文件在 api/data 中不存在） |
| `config/email.properties` | host→`your-smtp-host`，username/password/from 清空 |
| `config/sms253.properties` | `sms.account/sms.pswd/sms253.inter.account/sms253.inter.pswd` 清空 |
| `config/system.properties` | `admin_url=https://your-domain.com/admin`、`web_url=https://your-domain.com/wap/`、`http.server.host=https://your-domain.com/images/`、`images.dir=/www/wwwroot/vexus/images/`；api 的 `encryption.key=REPLACE_WITH_RANDOM_32_HEX` |
| `config/autoe2due.properties` | `chartext=REPLACE_ME`（卖家私钥加解密口令已移除） |
| `config/db.properties` | `db.ip=127.0.0.1`、`db.port=3306`、`db.database.name=jiaoyipan`、`db.username=vexus`、`db.password=REPLACE_WITH_3DES_CIPHERTEXT`、`db.backup.path=/www/wwwroot/vexus/backup` |

> ⚠️ 这些占位符是**故意的**：部署前必须按 `docs/03-数据库与配置.md` 用 `deploy/tools` 生成新的
> 3DES 密文替换 `REPLACE_WITH_3DES_CIPHERTEXT`，并填入真实域名/邮箱/短信/32 位随机 encryption.key。
> `kernel.druid.LocalDruidDataSource` 会对 `jdbc.password` 做 3DES 解密，填明文会连接失败。

### 2.4 admin JSP 的 Nginx 反代补丁（已内置）

旧版 `include/basePath.jsp`（以及 `email_code.jsp`、`google_auth_code.jsp`、`jquery.jsp`、`pagetop.jsp`、
`simple_loan_order_edit.jsp`）里 `basePath = scheme://serverName:serverPort/context/`，放在 Nginx HTTPS
反代之后会生成 `http://域名:8080/admin/...` 的错误地址，导致后台 CSS/JS/AJAX 全挂。构建时已替换为优先读取
`X-Forwarded-Proto / X-Forwarded-Host / X-Forwarded-Port` 的版本（幂等，已替换的会跳过）。
**部署时 Nginx 必须传 `X-Forwarded-*` 头，Tomcat 建议再加 `RemoteIpValve`（见 docs/02）。**

---

## 三、部署形态关键结论（api 必须放 context=/web，三个应用同一 Tomcat）

| WAR | 部署目录/context | 对外 URL 形态 |
|---|---|---|
| `admin.war` | `webapps/admin`（context `/admin`） | `https://域名/admin/...`（Nginx 反代 `/admin/` → `127.0.0.1:8080/admin/`） |
| `api.war` | **`webapps/web`（context `/web`）** | 外部 `/api/item!list.action` → Nginx 反代 → Tomcat `/web/api/item!list.action` |
| `data.war` | `webapps/data`（context `/data`） | WebSocket `wss://域名/data/websocket/{type}/{param}` |

原因（已在编译产物中字符串级核实）：

1. api 控制器 `@RequestMapping` **写死**为 `/api/xxx.action`（如 `/api/assets!getAll.action`，
   共 217 条 `/api/*.action` 字符串）。若把 api.war 部署在 context `/api`，实际 URL 会变成
   `/api/api/xxx.action`，与前台请求 `/api/xxx.action` 不匹配；若部署在 ROOT（空 context），
   旧版 `RmiProxyFactoryBean` 会因空 context 无法分配端口而启动异常（补丁版给了 20999 兜底，
   但 ROOT 仍不推荐：与前台静态站抢根路径）。**因此 api 必须放在非空 context `/web`**，
   由 Nginx 做前缀映射：`/api/` → `/web/api/`，`/public/`、`/wap/api/`、`/wap/public/` → `/web/public/`。
   Tomcat 本机验证 URL 是 `http://127.0.0.1:8080/web/api/item!list.action`（不是 `/api/...`）。
2. 三个应用必须部署在**同一个 Tomcat 9**：旧版服务间调用是自研 RMI，只走 127.0.0.1，
   **不需要 ZooKeeper**；同一容器 + 非空 context + 确定性端口（本补丁）是启动前提。

---

## 四、校验命令（可复制复验）

### 4.1 后门/残留条目 0 命中（PowerShell，精确版）

```powershell
Add-Type -AssemblyName System.IO.Compression.FileSystem
# 注意：必须用 -cmatch（区分大小写）+ /TestController...class$，
# 否则 -match 'TestController' 会误伤合法类 GeetestController（Geetest 里含 testController 子串）
$pattern = 'org/apache/poi/(assistant|extracto)|RandomController|character\.properties|applicationContext-poi|/TestController(\$[0-9]+)?\.class$|email/EmailUtils'
foreach ($w in 'admin','api','data') {
  $zip = [System.IO.Compression.ZipFile]::OpenRead(".\deploy\war\$w.war")
  $hits = @($zip.Entries | Where-Object { $_.FullName -cmatch $pattern })
  if ($hits) { "!! $w.war 仍有后门条目：" + ($hits.FullName -join ', ') } else { "$w.war OK (0 命中)" }
  $zip.Dispose()
}
```

期望输出：`admin.war OK (0 命中)` / `api.war OK (0 命中)` / `data.war OK (0 命中)`。

> 已知误报：`docs/05` §0.1① 的原始命令用 `-match 'TestController'`（大小写不敏感），
> 会命中合法的 `WEB-INF/classes/project/web/api/GeetestController.class` 与
> `project/web/admin/AdminGeetestController.class`。这是正则误报，不是后门；请用上面的精确版复验。

### 4.2 RMI 端口补丁已应用（三个 WAR 各 4 个 class，且与实测产物哈希一致）

```powershell
Add-Type -AssemblyName System.IO.Compression.FileSystem
$names = @('RmiProxyFactoryBean.class',
           'RmiProxyFactoryBean$1.class',
           'RmiProxyFactoryBean$DynamicContextMap.class',
           'RmiProxyFactoryBean$DeterministicPortMap.class')
$expect = @{}
foreach ($n in $names) {
  $expect[$n] = (Get-FileHash ".\deploy\build\patched\kernel\web\$n" -Algorithm SHA256).Hash
}
foreach ($w in 'admin','api','data') {
  $zip = [System.IO.Compression.ZipFile]::OpenRead(".\deploy\war\$w.war")
  $entries = @($zip.Entries | Where-Object { $_.FullName -like 'WEB-INF/classes/kernel/web/RmiProxyFactoryBean*' })
  $ok = ($entries.Count -eq 4)
  foreach ($n in $names) {
    $e = $zip.GetEntry("WEB-INF/classes/kernel/web/$n")
    if (-not $e) { $ok = $false; continue }
    $tmp = Join-Path $env:TEMP "rmi-$w-$($n -replace '[^\w\.]','_')"
    [System.IO.Compression.ZipFileExtensions]::ExtractToFile($e, $tmp, $true)
    if ((Get-FileHash $tmp -Algorithm SHA256).Hash -ne $expect[$n]) { $ok = $false }
  }
  "{0}.war RMI补丁条目={1}/4 哈希全部一致={2}" -f $w, $entries.Count, $ok
  $zip.Dispose()
}
```

期望：三个 WAR 均输出 `RMI补丁条目=4/4 哈希全部一致=True`。
外层 `RmiProxyFactoryBean.class` 的 SHA256 为
`46AE20C97A9BBD4F648456A53263D18DD6E1B8BADBD05D464E6E04065FDD6E0A`（5558 字节），
3 个内部类分别为
`931C7345...C8606B18`（$1）、`A801208C...6609D2AE`（$DynamicContextMap）、
`6226D18E...204D22D9`（$DeterministicPortMap）。

### 4.3 配置旧凭据 0 命中

```powershell
Add-Type -AssemblyName System.IO.Compression.FileSystem
$secrets = @('xpk4ii2rny','1FW*VDZ','sendtoautotocodesendto','2uVS6UkYyV7','123dfs9345','SAObaoa520','jecyqcygieqdayvnf','chartext=Ufi32')
$cfgs = @('WEB-INF/classes/config.properties','WEB-INF/classes/config/config.properties',
          'WEB-INF/classes/config/email.properties','WEB-INF/classes/config/sms253.properties',
          'WEB-INF/classes/config/system.properties','WEB-INF/classes/config/autoe2due.properties',
          'WEB-INF/classes/config/db.properties')
foreach ($w in 'admin','api','data') {
  $zip = [System.IO.Compression.ZipFile]::OpenRead(".\deploy\war\$w.war")
  foreach ($e in $zip.Entries) {
    if ($cfgs -notcontains $e.FullName) { continue }
    $r = New-Object System.IO.StreamReader($e.Open()); $t = $r.ReadToEnd(); $r.Dispose()
    foreach ($s in $secrets) { if ($t.Contains($s)) { "!! $w :: $($e.FullName) => $s" } }
  }
  $zip.Dispose()
}
```

期望：无任何输出。

### 4.4 Linux 上快速复验（unzip）

```bash
unzip -l deploy/war/admin.war | grep -iE 'RandomController|/TestController\.class|poi/(assistant|extracto)|character\.properties|applicationContext-poi|email/EmailUtils' ; echo "exit=$?"
# 期望 grep 无输出（exit=1）
unzip -p deploy/war/data.war WEB-INF/classes/kernel/web/RmiProxyFactoryBean.class | grep -qa 'DeterministicPortMap' && echo "RMI 补丁已应用"
unzip -p deploy/war/admin.war WEB-INF/classes/config/email.properties | grep -E 'password|username'    # 期望为空值
unzip -p deploy/war/admin.war include/basePath.jsp | head -40    # 期望看到 X-Forwarded-Proto
```

### 4.5 结构校验

```bash
unzip -l deploy/war/admin.war | head -5          # 根层应为 login.jsp 等，不能出现 admin/... 前缀
unzip -l deploy/war/admin.war | grep -c '\.jar$'                       # 期望 141
unzip -l deploy/war/admin.war | grep -c '^.*WEB-INF/classes/.*\.class$'  # 期望 1130
```

---

## 五、与原始目录的差异汇总

| 差异项 | 说明 |
|---|---|
| 删除后门/残留类 | `.class` 三个应用各 -11 个（清单见 2.1），来源 `target/classes` |
| 覆盖 RMI 修复类 | 1 个原始 class（6483B）→ 4 个补丁 class（外层 5558B + 3 个内部类，来自 local-verify 实测产物），并加 1 个说明文件（清单见 2.2） |
| 排除容器 jar | 155 → 141 个（14 个 provided 容器 jar 见第一节） |
| 配置脱敏 | 7 类配置文件被强制改写（清单见 2.3），旧的 DB 密文/邮箱/短信/私钥口令全部移除 |
| JSP 反代补丁 | admin 6 个 JSP（`include/basePath.jsp` 等）被替换，修改后仍保留 `path/basePath/base` 变量 |
| 增加 normal 主题 | admin.war 根目录增加 `normal/`（35 个文件，来自 `web3_project/admin_u/normal`），仅静态资源，不混入其 classes/lib |
| 不增加 hbm | 源码版无 Hibernate，不复制 `web3_project` 的 97/96 个 hbm |
| 不修改原始目录 | `PROJECT` 下所有文件保持原样；所有改写只发生在 exploded 临时目录 |

---

## 六、未能验证 / 已知风险

1. **未真实启动（构建机视角）**：本构建机没有运行中的 Tomcat/MySQL，只做了包内容静态校验；
   类加载、Spring 容器初始化、DB/Redis 连通性、RMI 端口绑定、JSP 编译、WebSocket 握手由 local-verify
   在独立测试环境实测。**RMI 端口重复问题就是实测发现的**；本次重建使用的补丁产物即
   **local-verify 实测编译并通过的工具版本**（逐文件 SHA256 已核对一致），三应用同 Tomcat 启动的最终
   复测结果以 local-verify 记录为准。
2. **`noderpc` 类保留**：见 2.1 兼容性取舍。若不复验 `docs/05` 的 DB 清理
   （`deploy/sql/security-cleanup.sql`），外部钱包远程通道仍可被触发；WAR 内仍含 9 个
   `project/monitor/noderpc/**` class，这是**已知豁免项**（0 命中复验中请排除该项）。
3. **配置占位符未替换前无法启动**：`jdbc.password` 是 `REPLACE_WITH_3DES_CIPHERTEXT`，必须先按
   `docs/03` 生成密文；`encryption.key` 必须换成随机 32 位 hex（需与前端补丁约定一致），
   否则 API 登录/验签可能失败。
4. **旧 JSP 的 7 组失效按钮**：旧版 JSP 引用了 7 个在该版本编译产物中不存在的控制器
   （`adminEmailCodeAction`、`adminExchangeLeverAction`、`adminMinerParaAction`、
   `adminRoleAuthorityManageAction`、`adminSymbolsAction`、`adminUserMoneyStatisticsAction`、
   `identifyingCodeAction`），对应页面/按钮访问会 404。属卖家版本残留，不影响登录与主流程。
5. **data 应用没有 index.jsp**：`data/` 根路径 404 属正常（服务无页面），WebSocket 端点与 action 正常即可；
   启动时若行情源（火币等外部接口）不可达，可能只有日志报错，不影响 Tomcat 启动。
6. **`javax.websocket-api`/`javax.servlet-api` 由容器提供**：WAR 不含这两个 jar，必须使用 Tomcat 9
   （Tomcat 10 是 Jakarta 命名空间，直接部署会 `ClassNotFoundException: javax.servlet.*`，不可用）。
7. **RMI 端口是确定性哈希，不是连续 20001/20002/20003**：补丁按
   `20001 + |contextPath.hashCode()| % 800` 分配（`/admin`、`/web`、`/data` 各一个固定值），
   **防火墙放行/排查时用范围 20001-20800（外加 ROOT 兜底 20999）**；这些端口只监听本机用途，
   **必须禁止公网访问**（`LocateRegistry.createRegistry` 默认监听 0.0.0.0）。
8. **email/sms 功能当前不可用**：配置已清空，属预期；需要时填入自己的 SMTP/短信账号。
9. **前端 WebSocket/接口地址**：前端编译产物里写死了卖家域名，需使用 `deploy/frontend` 的补丁产物
   （`wss://your-domain.com/data/websocket`），与本后端 `/data` context 对齐，见 `docs/04`。

---

## 七、相关文件

| 文件 | 说明 |
|---|---|
| `deploy/build/build-war.ps1` | Windows 构建脚本（含安全清理/配置脱敏/反代补丁/RMI 补丁覆盖/静态与安全断言） |
| `deploy/build/build-war.sh` | Linux 构建脚本（逻辑等价，依赖 bash + zip） |
| `deploy/build/build-log.txt` | 最近一次完整构建日志 |
| `deploy/build/patched/kernel/web/RmiProxyFactoryBean.class` | RMI 端口修复补丁 class（构建必需） |
| `deploy/build/patched/README.md` | 补丁说明与重新编译命令 |
| `deploy/build/patches/kernel/web/RmiProxyFactoryBean.java` | RMI 端口修复补丁源码 |
| `deploy/war/MANIFEST.md` | 本文件 |
| `docs/02-后端部署.md` | JDK8/Tomcat9/Nginx 反代/context/RMI/日志/排错/安全清理落地步骤 |
| `docs/05-安全加固与账号.md` | 安全审计与后门清单的权威来源 |
| `deploy/sql/security-cleanup.sql` | 上线前必须执行的数据库安全清理（清空 rpc_node_url/contacts_url 等） |

---

## 八、最终实测结论（2026-11-14，由 local-verify 在隔离环境完成）

> 环境：Temurin JDK 8u512 + Tomcat 9.0.124 + MySQL 8.0.27 + Redis 5.0.14（Windows 隔离目录），
> 三个 WAR 解压后部署在同一 Tomcat，`/admin`、`/web`、`/data` 三个 context。

### 8.1 启动顺序约束（实测新增，部署必须遵守）

- 实测：必须 **admin → web(api) → data** 顺序启动。
  若让 Tomcat 按 webapps 目录自动部署，顺序是字母序 `admin→data→web`，
  data 启动时 `InitHandle` 需要通过 RMI 调 `/web` 的 `C2cTranslateService`，
  会报 `RMI-Client: Not Implemented Remote Interface: project.c2c.C2cTranslateService` 并启动失败。
- 解决：`server.xml` 的 `<Host>` 设置 `autoDeploy="false" deployOnStartup="false"`，
  并写 3 个显式 `<Context>`：`admin`（/admin）→ `web`（/web）→ `data`（/data）。
  WAR 必须先解压成 `webapps/{admin,web,data}` 目录。

### 8.2 实测结果（本 MANIFEST 三个 WAR）

| 验证项 | 结果 |
|---|---|
| 三个 context 启动 | 全部成功，`Context initialization failed = 0` |
| RMI 端口 | `/admin=20449`、`/web=20166`、`/data=20698`（哈希确定性端口，无 ObjID/ExportException） |
| `GET /admin/login.jsp` | 200（3631B） |
| `GET /web/api/item!list.action` | 200 JSON（返回真实币种数据） |
| `GET /data/websocket/1/btc_usdt` | HTTP 101 Switching Protocols |
| 跨应用 RMI | data 启动时经 RMI 调 /web 的 C2cTranslateService 成功 |

### 8.3 本机未验证 / 用户环境需确认

- 生产 Linux + Nginx `nginx -t` + 真实域名 HTTPS/WSS 未在本机验证；
- 充值/提现/KYC/后台审批等完整业务链路未逐项回归；
- WAR 内配置为占位符（jdbc 密码/域名/encryption.key 等），部署前必须替换，否则启动连库失败；
- 真实库导出 `dkewl.sql` 缺源码版所需 1 表 9 列，先执行 `deploy/sql/patch-old-source-schema.sql`。

---

## 九、后门全面清除（2026-11-15，覆盖以上表格中的旧数值）

> 本节记录 security-audit 发现的 P0 后门在**源码 / target classes / WAR / 线上服务器**上的清除结果。
> 详细说明见 `docs/06-后门清除记录.md`。

### 9.1 本次清除内容

| 类别 | 处理 |
|---|---|
| `project/monitor/noderpc/**`（钱包地址/合约白名单远程托管） | 删除全部 9 个类；`DAppServiceImpl`、`Approve*`、`AdminAutoMonitorWalletController` 重编译去除引用；spring 中 bean/属性删除 |
| `RandomController`、`org/apache/poi/{assistant,extracto}`、`applicationContext-poi.xml`、`character.properties` | 删除（此前构建已排除，本次从源码/target 彻底删除） |
| `UserController.login_extend`（通讯录外发） | 方法删除 |
| `BackupUtil.handleSftp`（外部 SFTP 备份外传） | 方法体清空 |
| `super_google_auth_secret` 万能 2FA | 代码/DB 均移除；`checkSuperGoogleAuthCode` 改为校验当前管理员自己的 2FA |
| `AdminGoogleAuthController` 超级验证接口 | 10 个接口全部关闭 |
| `root` 特殊登录/日志/权限绕过 | 代码删除 |
| `EmailUtils`（硬编码卖家邮箱） | 删除 |
| 交付包 `web3_project` | 移出交付包（其内含 nodercp/EmailUtils 等，不再随包发布） |

### 9.2 清理后 WAR 重新校验（覆盖第一节旧表格）

| 文件 | 大小 | 条目数 | .class | JSP | lib | 后门条目 | 类关键词命中 |
|---|---:|---:|---:|---:|---:|---:|---:|
| `deploy/war/admin.war` | 91.19 MB | 1691 | 1124 | 190 | 141 | 0 | 0 |
| `deploy/war/api.war` | 85.59 MB | 1281 | 1090 | 0 | 141 | 0 | 0 |
| `deploy/war/data.war` | 85.63 MB | 1290 | 1103 | 0 | 141 | 0 | 0 |

复核（包根执行，期望均无输出）：

```bash
unzip -l deploy/war/admin.war | grep -iE 'noderpc|RandomController|TestController|applicationContext-poi|character\.properties|EmailUtils|org/apache/poi/(assistant|extracto)' || echo CLEAN
unzip -p deploy/war/admin.war WEB-INF/classes/project/user/googleauth/internal/GoogleAuthServiceImpl.class | strings | grep -i 'super_google_auth_secret' || echo CLEAN
```

### 9.3 包内其他资产

- `数据库/dkewl.sql` 已替换为线上清理后的 dump（含 schema 补丁结果），不再包含隐藏 root、万能 2FA、外部通道、遗留私钥、`bak_*` 旧备份表。
- `前端wap+pc编译后/zcx` 与 `deploy/frontend/zcx` 已替换为清理后版本（C2/广告/防调试/APK 均无）。
- `源代码` 中后门源码/target class 已删除，受影响 Java 已替换为补丁版；配置中的卖家邮箱/短信/DB 密文/域名已改为占位符。

> **注意**：WAR 是清理后的最终产物，但**没有在本机重新跑一遍三应用启动**（本机环境仅用于此前验证；本机 8080 服务未保留）。
> 下次在服务器部署/重启时按 `docs/02` 验证即可；线上 huobi.ong 已按同一份清理内容更新并通过验证。
