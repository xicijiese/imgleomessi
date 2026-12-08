## 2026-12-01头像裁切升级（最新）

用户确认V1后已接入原生M11裁切，10文件清单`.scratch/artifacts/mini-avatar-crop-release-20261201.txt`。本轮相对99ab1d9只改原生与文档，无迁移/.env/依赖或WEB构建。不要使用旧7文件清单遗漏裁切工具、样式及新增测试；按最新清单选择性暂存提交推送，不能混入其他插件改动。

前轮99ab1d9后端已部署的情况下，无需再次操作生产服务器才能启用裁切；必须在微信开发者工具重新编译当前miniprogram目录，上传递增版本号，在公众平台将新上传版本设为体验版，然后退出旧小程序并扫描新体验码。仅服务器更新或后台发布配置无法替换原生裁切代码；审核中的旧包也不自动获得本次功能，不替用户撤回审核。

新包集中复验：长图可拖动/双指缩放、取消保留旧头像、小图不强制放大、带方向信息照片显示与导出一致、确认返回个人资料预览，点击保存后经审核成功回显。程序不会保存到相册；文件/内容检查失败应保留旧头像并显示中文原因。自动275项/类型/32模板及34样式编译通过不代替iOS/Android实测；本机微信CLI服务端口关闭，本轮未代上传部署。

## 2026-12-01头像本地超尺寸自动缩小（历史，由裁切升级替代）

用户当前JPEG高2156超2048，本地选图即拒绝，未请求服务器因此无安全日志。7文件清单`.scratch/artifacts/mini-avatar-resize-release-20261201.txt`，功能仅改原生选图/处理反馈，文档同步不要求生产后端重启。按清单选择性暂存提交推送后，重新编译上传递增小程序版本并设体验版；前轮99ab1d9后端已部署则无需重复服务器更新。超尺寸图自动等比缩小，复核实际尺寸/体积后作为草稿，点击保存仍需云审核。使用同一张1316×2156图片手机定向复验，不需要重设密钥/数据库/存储桶或抓开发者工具请求。

## 2026-12-01头像上传精确提示与安全诊断（线上根因待确认）

9文件清单`.scratch/artifacts/mini-avatar-diagnostics-release-20261201.txt`，基于6e7eb4b，沿用main选择性暂存、提交推送及生产备份/快进更新/缓存与PHP-FPM刷新流程。无迁移/.env/依赖/WEB构建改动。更新后端即可在旧包手机重现时记录安全原因；更新原生包后才显示字段级中文提示。

手机保存头像失败后，在宝塔终端执行`cd /www/wwwroot/img.leomessi.cn`，再执行`grep -F 'mini.avatar.' storage/logs/laravel.log | tail -n 10`。仅回传本次新日志，validation_failed规则可定位文件或资料字段，content_rejected为云返回非正常结果；不要求用户抓Network，不输出完整日志/密钥/用户头像。未复现前不得宣称根因已修复；当前仅复现并修复了错误提示被覆盖的问题。

## 2026-12-01昵称填写＋专题相册/图片页签更新

本批18文件清单`.scratch/artifacts/mini-nickname-topic-release-20261201.txt`，仅本次注册昵称与专题接入、测试及主文档，避免加入无关插件/ZIP。沿用下方选择性暂存、提交推送、生产备份/快进更新、config:cache/view:clear/queue:restart及PHP-FPM刷新/恢复流程，无迁移/依赖/.env/WEB构建变化。必须上传递增原生版本并设新体验版。新版新注册主动填写昵称；旧包缺name保留默认值兼容，已有用户不批量改名，不重绑微信。

专题无需重新设置关联：使用WEB原有album_ids/photo_ids。新版M08相册/图片切换，未关联内容显示对应空态，仅有图片默认图片页签，隐藏/受限不显示。定向复验新注册真实微信昵称候选（须用户点击选择）、原账号绑定保留资料及两页签分页/点击去向；尚未代部署或真机确认。

## 2026-12-01致谢墙头像＋评论北京时间合并更新

使用最新13文件清单`.scratch/artifacts/mini-thanks-time-release-20261201.txt`，已包含下方头像10文件及评论接口/共享序列化/测试3文件。选择性暂存/提交推送后按既有备份、生产快进更新、配置/视图缓存与PHP-FPM刷新流程执行；无迁移/.env/依赖变化。评论单项纯后端，但本批头像需要上传新原生体验版。复验致谢头像及评论北京时间，跨日日期应正确；不修改历史数据库时间，不改全站timezone，不重复提交评论。

## 2026-12-01致谢墙头像修复增量更新

基于383ef97，本次10文件清单`.scratch/artifacts/mini-thanks-avatar-release-20261201.txt`，复用下方选择性暂存、提交推送、生产备份/快进更新及清视图/刷新PHP-FPM步骤；无依赖、迁移、WEB构建、.env变更。新增接口头像＋原生渲染，必须上传递增版本并设新体验版。仅复验致谢墙真实头像、无图兜底、刷新后更新，不需要重新上传用户头像/解绑账号。尚未代部署或手机验收。

## 2026-12-01社交媒体弹窗增量更新

用户确认V2后已接入快捷入口SOCIAL去向；本批14文件清单`.scratch/artifacts/mini-social-dialog-release-20261201.txt`。不混入其他插件/ZIP或.scratch；清单文件仅作本机选择性暂存输入，不需提交自身。沿用下方main检查、git add --pathspec-from-file、提交推送、生产代码与.env备份、快进更新、以www执行config:cache/view:clear/queue:restart、PHP-FPM刷新及恢复流程。无依赖、迁移、WEB构建或.env变更。

本次必须重新编译上传小程序、公众平台设新体验版（按已用版本号递增）。部署后在首页配置→快捷入口，将所需入口点击去向改为“社交媒体弹窗”，首次预填四账号；可编辑/上传图标/启停排序，保存并检查发布。原微博外链不会自动改向。以后账号内容编辑发布不需再上传原生包。复验新版弹窗关闭/复制及后台嵌套图标预览；当前尚未代提交部署或手机验收。

## 2026-11-30角色/密码＋五项对齐及相册说明合并更新（最新清单）

本轮使用.scratch/artifacts/mini-ui-role-release-20261130.txt共26文件，包含下方前轮14文件角色/密码改动和本轮12个接口/原生页面/测试文件；不要继续只用14文件清单。服务器更新User/控制器/MiniAlbumDetail后清视图并刷新PHP-FPM；无迁移、依赖/WEB资源变化。原生需重新编译上传新版本（如1.0.2，按实际递增）并设体验版。本轮尚未代提交/部署。

新版复验：首页最新照片/右菜单；图库相册分类/筛选和排序箭头；相册专题标题/分享文字；公告关闭；绑定密码显示对齐；网站角色与个人中心/勋章页一致；相册已有说明完整显示、空说明不留区域。相册说明直接在已有相册管理中维护，未由agent批量填生产内容，无需新字段。此批视觉待真实新包核对，不重复登录/图标等已确认问题。

## 2026-11-30登录已恢复后的角色/密码布局修复（最新增量）

用户真实手机已确认登录正常，不再重设凭据。本次14文件清单.scratch/artifacts/mini-account-role-layout-release-20261130.txt，修复center/勋章按网站role显示身份及绑定页密码显示按钮对齐。沿用main选择性暂存、检查、提交推送与生产备份/快进更新/清编译视图/PHP-FPM刷新流程；无迁移或依赖/WEB资源变化。此次包含原生WXSS/勋章页代码，必须再编译上传新小程序版本（如1.0.2，按实际递增）并将新版本设体验版，不能套用旧“仅后台不需上传”。个人中心旧包也可读新identity，但按钮及勋章页需要新包；无需解绑或重新注册。角色是本人服务端真实role的文字，不新增管理员操作入口或授予权限。本轮尚未代提交部署，手机最终对齐效果待新包复验。

## 微信登录40125定位：核对生产AppSecret（2026-11-30）

用户新体验包图标已正常；生产安全假code探测确认AppID一致、微信HTTP200JSON但errcode40125，当前需核对微信AppSecret鉴权，不重复改协议或迁移。只修正生产.env的WECHAT_MINI_APP_SECRET值为当前小程序AppID对应的有效AppSecret，不是COS SecretKey、小程序代码上传密钥或API加密密钥，不索取/输出/提交密钥。优先使用已保管的正确值，不盲目重置；如确需重置，先核对其他旧密钥调用方受影响范围。

修改生产配置后：在/www/wwwroot/img.leomessi.cn以www执行/www/server/php/83/bin/php artisan config:cache，再/etc/init.d/php-fpm-83 reload，重进体验版微信登录复验。无需Git代码更新、原生包重传、重复协议发布或迁移。重跑原安全探测若返回40029，因其使用故意无效code而属预期阶段变化，不代表真实登录验收完成；仍需手机实际微信登录。此次agent未代修改.env/重置密钥。

## 体验版仍为旧1.0.0时必须补上传（2026-11-30纠正）

以下“后台修复无需重传小程序”仅指后台预览/校验这些增量，不代表最初快捷入口icon_url渲染改动无需上传。用户明确仍扫码旧1.0.0、前三个图标不显示；生产首页第7版配置已返回前三项图标，旧客户端不支持新增图标渲染，必须使用当前F:\cursor\messiimage\miniprogram重新编译上传（例如1.0.1，若已占用则递增），再在公众平台版本管理将本次新开发版本设为体验版，用更新后的体验版入口重开。不要仅点工具预览，也不因补上传重复拉服务器/迁移或重发协议。版本号相同本身不能普遍证明源码一定旧；此处依据用户明确旧包及功能缺失，后续以本次新上传时间/备注/新版本号核对。

本轮只读复查auth/agreements200，两类1.0.0；auth/me无凭证401，账号开关/四表前置已通过。旧503总提示还覆盖微信身份交换等服务异常，不能承诺更新原生包就解决登录。新版实际点击微信登录后若仍503，需抓该次认证请求的具体阶段/安全错误信息，不能回退重复配置协议。

## 2026-11-30临时图预览/尺寸错误及生产登录开关（最新增量）

当前基于用户已部署3e1f7ce。本次8文件清单.scratch/artifacts/mini-temporary-preview-release-20261130.txt，修复预览误调用保存钩子及上传尺寸错误未中文定位；新图走Livewire临时签名预览，已保存图仍走管理员同源预览。沿用下方main提交、备份/快进更新及清视图/刷新PHP-FPM流程；无迁移、依赖/WEB资源变化、原生包变化，不需重传小程序。本轮尚未代提交部署。原图须符合已标注5MB及4096×4096限制，失败会明确标出具体上传框，不再只报validation.dimensions。

生产登录已明确是独立配置问题：用户确认缓存auth_enabled=false，微信凭据及四表存在；公开两份协议1.0.0已200。生产.env确保只有一行WECHAT_MINI_AUTH_ENABLED=true，保持WECHAT_MINI_EMAIL_BINDING_ENABLED=false，随后在生产目录以www执行PHP8.3 artisan config:cache并reload PHP-FPM。不要输出密钥、重建APP_KEY、重跑迁移或重复发布协议。无令牌GET /api/mini/v1/auth/me应由503变为401，401在这里表示服务已开放但请求未携带登录凭证；实际微信登录仍需用户复验。

### 本轮可复制发布步骤（8文件）

本机PowerShell暂存：

```powershell
Set-Location F:\cursor\messiimage

if ((git branch --show-current).Trim() -ne 'main') {
    throw '当前不是main，已停止。'
}
if (@(git diff --cached --name-only).Count -gt 0) {
    throw '暂存区已有内容，请先核对。'
}

git add --pathspec-from-file=.scratch/artifacts/mini-temporary-preview-release-20261130.txt
if ($LASTEXITCODE -ne 0) { throw '暂存失败，已停止。' }

git diff --cached --check
if ($LASTEXITCODE -ne 0) { throw '差异检查失败，已停止。' }
git diff --cached --stat
git diff --cached --name-only
```

应显示清单内8文件；确认后提交推送：

```powershell
git commit -m "修复临时图片草稿预览与上传校验提示"
if ($LASTEXITCODE -ne 0) { throw '提交失败，已停止。' }

git push origin main
if ($LASTEXITCODE -ne 0) { throw '推送失败，已停止，不要强制推送。' }

git rev-parse HEAD
```

宝塔文件管理编辑生产/www/wwwroot/img.leomessi.cn/.env：确保仅一行WECHAT_MINI_AUTH_ENABLED=true，邮箱绑定仍WECHAT_MINI_EMAIL_BINDING_ENABLED=false；若已按本轮指导修改，不重复添加。不把密钥发到对话、不上传.env到Git。本轮配置备份是在这一步保存后进行，生产原APP_KEY/其他配置不更改。

宝塔服务器终端整块执行（先复制备份浏览器未保存内容）：

```bash
(
    set -euo pipefail
    cd /www/wwwroot/img.leomessi.cn

    PHP_BIN=/www/server/php/83/bin/php
    test -x "$PHP_BIN"
    test -x /etc/init.d/php-fpm-83
    command -v runuser >/dev/null

    if [ "$(git branch --show-current)" != main ]; then
        echo "当前不是main，已停止。"
        exit 1
    fi
    if ! git diff --quiet || ! git diff --cached --quiet; then
        echo "服务器存在已跟踪文件的修改，已停止，未覆盖。"
        exit 1
    fi

    git fetch origin
    git merge-base --is-ancestor HEAD origin/main
    git log --oneline HEAD..origin/main

    if [ -n "$(git diff --name-only HEAD..origin/main -- composer.json composer.lock package.json package-lock.json database/migrations)" ]; then
        echo "远端包含额外依赖或迁移变更，已停止，不适用本教程。"
        exit 1
    fi

    DEPLOY_STAMP=$(date +%Y%m%d-%H%M%S)
    DEPLOY_BACKUP=/www/backup/img-leomessi-releases/$DEPLOY_STAMP
    install -d -m 700 "$DEPLOY_BACKUP"
    git rev-parse HEAD > "$DEPLOY_BACKUP/previous-commit.txt"
    git archive --format=tar.gz --output="$DEPLOY_BACKUP/code-before.tar.gz" HEAD
    cp -p .env "$DEPLOY_BACKUP/production.env"
    chmod 600 "$DEPLOY_BACKUP/production.env"
    printf '本次备份目录：%s\n' "$DEPLOY_BACKUP"

    runuser -u www -- "$PHP_BIN" artisan down --retry=60
    git merge --ff-only origin/main

    runuser -u www -- "$PHP_BIN" artisan config:cache
    runuser -u www -- "$PHP_BIN" artisan view:clear
    runuser -u www -- "$PHP_BIN" artisan queue:restart
    /etc/init.d/php-fpm-83 reload
    runuser -u www -- "$PHP_BIN" artisan up

    curl -fsS --connect-timeout 8 --max-time 20 \
        https://img.leomessi.cn/api/mini/v1/home -o /dev/null

    AUTH_STATUS=$(curl -sS --connect-timeout 8 --max-time 20 \
        -H 'Accept: application/json' -o /dev/null -w '%{http_code}' \
        https://img.leomessi.cn/api/mini/v1/auth/me)

    printf '未登录认证接口状态：%s（预期401）\n' "$AUTH_STATUS"
    git rev-parse HEAD

    if [ "$AUTH_STATUS" != 401 ]; then
        echo "网站已恢复，代码已更新，但账号接口检查未通过，请保留输出继续排查。"
        exit 1
    fi

    echo "代码更新完成，首页正常，账号接口已开放。"
)
```

维护期间任何命令失败先排查，不跳过错误手工继续；脚本账号接口检查位于恢复服务之后，未通过时网站仍已恢复。401表示未携带登录凭证，是本次“账号服务已开放”的预期检查，不代表微信真实登录已验收。若保留503先核开关/运行缓存，不重发协议或重迁移。最终提交号与本机一致后，生产后台Ctrl+F5复验新图更新预览、保存、发布；超过4096像素的图仍应中文提示。手机退出重进复验登录，无需重新上传原生包。


## 2026-11-30已保存图标持续加载修复（优先于下方旧清单）

本轮9文件清单：.scratch/artifacts/mini-admin-media-preview-release-20261130.txt。上一轮21文件清单不包含新控制器/测试，不能复用。根因为生产CDN图标无跨域读取许可，Filament fetch预览失败且不结束加载；已改管理员会话保护的同源媒体流读取，图标及轮播共修，不改CDN防盗链/CORS，不需重传已保存文件。

本机先核当前main和空暂存区，再执行git add --pathspec-from-file=.scratch/artifacts/mini-admin-media-preview-release-20261130.txt，git diff --cached --check/stat/name-only，确认只有9文件后提交推送。本轮未代提交。生产沿用下方备份/快进更新流程；本次必须在Git更新后，以www执行PHP8.3的artisan route:clear和artisan view:clear，再刷新PHP-FPM并恢复服务。无迁移、依赖/前端资源变动，不需上传小程序。生产后台刷新后既有图标直接加载，移除仅取消当前引用，不删除历史文件；若仍失败保留本次同源请求状态继续排查。

### 本机PowerShell：暂存本次9文件

```powershell
Set-Location F:\cursor\messiimage
if ((git branch --show-current).Trim() -ne 'main') { throw '当前不是main，已停止。' }
if (@(git diff --cached --name-only).Count -gt 0) { throw '暂存区已有内容，请先核对。' }

git add --pathspec-from-file=.scratch/artifacts/mini-admin-media-preview-release-20261130.txt
if ($LASTEXITCODE -ne 0) { throw '暂存失败，已停止。' }

git diff --cached --check
if ($LASTEXITCODE -ne 0) { throw '差异检查失败，已停止。' }

git diff --cached --stat
git diff --cached --name-only
```

核对输出仅有清单9文件后执行：

```powershell
git commit -m "修复小程序后台上传图片预览持续加载"
if ($LASTEXITCODE -ne 0) { throw '提交失败，已停止。' }

git push origin main
if ($LASTEXITCODE -ne 0) { throw '推送失败，已停止，不要强制推送。' }

git rev-parse HEAD
```

### 宝塔服务器终端：备份并更新

先备份浏览器未保存的编辑。整块执行；失败自动停止，进入维护后如失败先排查，不跳过错误继续恢复服务。已有未跟踪宝塔文件保留，生产.env/数据不覆盖。最后提交号应与本机一致。

```bash
(
    set -euo pipefail
    cd /www/wwwroot/img.leomessi.cn

    PHP_BIN=/www/server/php/83/bin/php
    test -x "$PHP_BIN"
    test -x /etc/init.d/php-fpm-83
    command -v runuser >/dev/null

    if [ "$(git branch --show-current)" != main ]; then
        echo "当前不是main，已停止。"
        exit 1
    fi
    if ! git diff --quiet || ! git diff --cached --quiet; then
        echo "服务器存在已跟踪文件的修改，已停止，未覆盖。"
        exit 1
    fi

    git fetch origin
    git merge-base --is-ancestor HEAD origin/main
    git log --oneline HEAD..origin/main

    if [ -n "$(git diff --name-only HEAD..origin/main -- composer.json composer.lock package.json package-lock.json database/migrations)" ]; then
        echo "远端包含额外依赖或迁移变更，已停止，不适用本教程。"
        exit 1
    fi

    DEPLOY_STAMP=$(date +%Y%m%d-%H%M%S)
    DEPLOY_BACKUP=/www/backup/img-leomessi-releases/$DEPLOY_STAMP
    install -d -m 700 "$DEPLOY_BACKUP"
    git rev-parse HEAD > "$DEPLOY_BACKUP/previous-commit.txt"
    git archive --format=tar.gz --output="$DEPLOY_BACKUP/code-before.tar.gz" HEAD
    cp -p .env "$DEPLOY_BACKUP/production.env"
    chmod 600 "$DEPLOY_BACKUP/production.env"
    printf '本次备份目录：%s\n' "$DEPLOY_BACKUP"

    runuser -u www -- "$PHP_BIN" artisan down --retry=60

    git merge --ff-only origin/main

    runuser -u www -- "$PHP_BIN" artisan route:clear
    runuser -u www -- "$PHP_BIN" artisan view:clear
    runuser -u www -- "$PHP_BIN" artisan queue:restart
    /etc/init.d/php-fpm-83 reload

    runuser -u www -- "$PHP_BIN" artisan up

    curl -fsS --connect-timeout 8 --max-time 20 \
        https://img.leomessi.cn/api/mini/v1/home -o /dev/null
    git rev-parse HEAD
    echo "上传预览修复已部署，首页接口检查通过。"
)
```

### 后台复验

打开https://img.leomessi.cn/admin，Ctrl+F5后进入首页配置→快捷入口。既有图标应加载预览，不需重传；移除仅取消引用，若只测试移除不想改变线上则不发布。另检查轮播专用运营图同样恢复。无需小程序重新上传、数据库迁移、依赖安装或WEB资源构建；不改COS/CDN。若仍加载失败，采集/admin/mini-media/.../preview的状态继续定位，不关闭鉴权。以上是教程，agent尚未代提交/部署。


## 2026-11-30本次发布操作：协议独立管理＋快捷入口上传图标

本节为本轮实际工作区的可复制教程，覆盖下方旧清单/旧成对发布步骤。本机已生成21文件清单.scratch/artifacts/mini-agreements-icons-release-20261130.txt并通过git add --dry-run预检；未实际暂存/提交/推送。只包含本轮业务、回归和现有主文档，排除chajian、ZIP、.env、数据库和本机产物，清单自身不提交。部署前复制备份浏览器未保存的正文，代码更新后重新打开后台。

### 本机PowerShell：暂存

```powershell
Set-Location F:\cursor\messiimage
if ((git branch --show-current).Trim() -ne 'main') { throw '当前不是main，已停止。' }
if (@(git diff --cached --name-only).Count -gt 0) { throw '暂存区已有内容，请先核对，避免混入其他改动。' }

git add --pathspec-from-file=.scratch/artifacts/mini-agreements-icons-release-20261130.txt
if ($LASTEXITCODE -ne 0) { throw '暂存失败，已停止。' }

git diff --cached --check
if ($LASTEXITCODE -ne 0) { throw '差异检查失败，已停止。' }
git diff --cached --stat
git diff --cached --name-only
```

输出应为清单内21个文件，核对后执行：

```powershell
git commit -m "修复协议独立发布并支持快捷入口自定义图标"
if ($LASTEXITCODE -ne 0) { throw '提交失败，已停止。' }

git push origin main
if ($LASTEXITCODE -ne 0) { throw '推送失败，已停止，不要强制推送。' }

git rev-parse HEAD
```

### 宝塔服务器终端：增量更新

这次没有依赖、迁移或WEB构建源变化，不运行migrate/composer install/npm ci/npm run build。下面保留已有未跟踪的宝塔/验证文件，沿用生产.env和数据库；先备份再短暂维护更新。若报错自动停止；若已经进入维护而失败，先排错，不继续上传或直接放开维护。

```bash
(
    set -euo pipefail
    cd /www/wwwroot/img.leomessi.cn

    PHP_BIN=/www/server/php/83/bin/php
    test -x "$PHP_BIN"
    test -x /etc/init.d/php-fpm-83
    command -v runuser >/dev/null

    if [ "$(git branch --show-current)" != main ]; then
        echo "服务器当前不是main，已停止。"
        exit 1
    fi
    if ! git diff --quiet || ! git diff --cached --quiet; then
        echo "服务器存在已跟踪文件的修改，已停止，未覆盖。"
        exit 1
    fi

    git fetch origin
    git merge-base --is-ancestor HEAD origin/main
    git log --oneline HEAD..origin/main

    if [ -n "$(git diff --name-only HEAD..origin/main -- composer.json composer.lock package.json package-lock.json database/migrations)" ]; then
        echo "远端包含额外依赖或迁移变更，不适用本次增量教程，已停止。"
        exit 1
    fi

    DEPLOY_STAMP=$(date +%Y%m%d-%H%M%S)
    DEPLOY_BACKUP=/www/backup/img-leomessi-releases/$DEPLOY_STAMP
    install -d -m 700 "$DEPLOY_BACKUP"
    git rev-parse HEAD > "$DEPLOY_BACKUP/previous-commit.txt"
    git archive --format=tar.gz --output="$DEPLOY_BACKUP/code-before.tar.gz" HEAD
    cp -p .env "$DEPLOY_BACKUP/production.env"
    chmod 600 "$DEPLOY_BACKUP/production.env"
    printf '本次备份目录：%s\n' "$DEPLOY_BACKUP"

    runuser -u www -- "$PHP_BIN" artisan down --retry=60
    git merge --ff-only origin/main
    runuser -u www -- "$PHP_BIN" artisan view:clear
    runuser -u www -- "$PHP_BIN" artisan queue:restart
    /etc/init.d/php-fpm-83 reload
    runuser -u www -- "$PHP_BIN" artisan up

    curl -fsS --connect-timeout 8 --max-time 20 \
        https://img.leomessi.cn/api/mini/v1/home -o /dev/null
    git rev-parse HEAD
    echo "服务器更新及首页接口检查完成。"
)
```

最后提交号应与本机一致。队列queue:restart为平滑重启信号，Supervisor继续管理，不需要手动停止已有进程。PHP-FPM reload使代码缓存刷新。若本机提交与远端含额外迁移/依赖，脚本在维护前停止，不默默套用此教程。

### 生产后台与微信原生包

浏览器打开https://img.leomessi.cn/admin并强制刷新；不要操作localhost:8017当作生产。协议与隐私两页签分别核对并发布，两类均有效后体验版才可注册/确认协议；本机数据库不导入。保存不再清本页核对，修改内容/日期/版本才取消核对；已发布版本只读保留，主动另建新版本才清新版本号。首页配置→快捷入口，每项可上传可选图标；保存/发布首页配置。旧运营内容和文件保留。

微信开发者工具打开F:\cursor\messiimage\miniprogram，重新编译，上传版本1.0.1（如已占用按实际递增），备注“协议后台独立发布、快捷入口自定义圆形图标”；公众平台版本管理把这次新上传设体验版。使用体验版二维码，不用本机预览二维码判断生产效果。旧客户端不会显示新增图标，需新体验包。最后只针对本轮检查登录、保存核对/发布版本显示及自定义圆形贴边图标；不要重复全部已通过真机项。


## 2026-11-30快捷入口自定义图标增量

本次A01/M01新增可选上传图标：先按既有GitHub→生产目录流程同步后端/Blade，再上传新小程序包并设体验版；然后在生产后台“首页配置→快捷入口”上传每项图标，保存/检查发布首页，重进手机复验。不能只部署后台而期待旧原生包显示自定义图标；旧包仍用默认图标，接口新增字段可兼容忽略。无依赖变化、无数据库迁移、不修改.env、不导入本机数据；管理员上传的文件通过生产现有存储链路保存，不用Git上传文件。

图标JPG/PNG/WebP最大5MB/4096×4096，居中裁为512×512，手机与后台预览铺满圆形；建议素材主体铺满，素材自身的透明留白不等于控件内边距。移除恢复默认图标且保留历史版本文件。生产CDN应保持已确认微信来源servicewechat.com放行；无需为新增图标添加新的域名，实际素材仍使用现有存储/CDN。

## 2026-11-30协议操作更新：独立保存与发布（当前规则）

本节覆盖以下历史“成对发布”后台操作描述：小程序管理→基础与运行→协议与隐私，用户协议和隐私政策分别保存、核对、发布，不再互相阻塞。登录/注册仍需两类已发布且有效的正式正文。每份均可使用1.0.0，若该类型已存在该版本则另选新版本号；发布后保留已发布版本号及正文只读，修改时主动另建草稿。修改正文/版本/日期会取消核对，保存未改动的草稿保留本次页面核对；刷新或重新打开需核对当前文本。

特别注意：http://localhost:8017/admin是本机，https://img.leomessi.cn/admin才是生产。体验版读取生产接口，必须在生产后台发布两份正式正文；不要把本机发布成功当作生产就绪。部署前将浏览器未保存正文复制备份，代码更新后重新打开页面，不在旧Livewire页面继续提交旧调用。

本次业务文件：app/Filament/Pages/MiniBaseRuntimeSettings.php、app/Services/MiniAgreements.php、resources/views/filament/pages/mini-base-runtime-settings.blade.php；回归文件tests/Feature/MiniBaseRuntimeSettingsTest.php、tests/Feature/MiniAgreementManagementTest.php。只同步这组代码及现有主文档，不混入chajian或.scratch，不上传.env/数据库。无新依赖、数据库迁移或原生小程序包变化；通过既有GitHub main→生产目录流程更新后，使用PHP8.3以网站www身份清理编译视图，再在生产后台分别发布；不重新上传小程序或导入本机协议数据库。

## 2026-11-30体验版图片缺失：CDN来源防盗链

用户手机已显示首页公告/专题，图片仍缺失。只读对照生产同一张公开展示图：Referer为https://img.leomessi.cn/或为空时200；为https://servicewechat.com/及当前AppID的page-frame来源时403。轮播AVIF、备用WebP及专题缩略图均复现，响应头Server: SLT。不能因页面没有红色日志就排除图片请求被拒绝。

腾讯云CDN控制台→域名管理→cdntu.leomessi.cn→访问控制→Referer防盗链：保留原有白名单，追加域名servicewechat.com（不带协议或页面路径），按控制台域名规则填写。保持防盗链启用，不改为允许所有来源，不修改现有空Referer策略。配置生效后重进体验版复验轮播、专题及图库图片；若CDN放行后仍403，再核查COS回源防盗链，不先盲目同时修改两层。此操作是云配置调整，无需Git拉取、数据库迁移或重新上传小程序。当前尚待用户实际修改与手机复验。

## 2026-11-30体验版连接必配：服务器域名

用户已确认此前未设置服务器域名。微信公众平台→开发管理→开发设置→服务器域名：request合法域名填写`https://img.leomessi.cn`；本站头像上传的uploadFile、downloadFile合法域名填写`https://img.leomessi.cn`及`https://cdntu.leomessi.cn`（生产首页实际返回的图片CDN；displayMedia展示图预览直接使用wx.downloadFile读取）。不要填写API路径、public目录或本地端口/IP。外链“业务域名”不能替代服务器request域名。若平台要求管理员扫码，由管理员本人完成；保存后完全退出体验版并重新扫码核对首页。生产首页/appearance已只读实测200，不通过重跑数据库迁移或改.env处理这项微信平台缺项。目前等待手机复验，不记为已恢复。

## 2026-11-30：七项后台反馈修复增量更新（优先执行本节）

本节适用于1.257节七项修复，覆盖下方11月29日初次部署中的迁移/依赖步骤。本轮没有新数据库迁移、Composer或npm依赖变化；保留生产.env、APP_KEY、微信/COS配置和已填写运营内容，不导入本地数据库、不重新初始化配置。实际发布仍须GitHub→现有生产目录/www/wwwroot/img.leomessi.cn，不新建站点。

### 1. 本机PowerShell：暂存明确文件，再提交推送

已生成本机清单`.scratch/artifacts/mini-admin-feedback-release-files-20261130.txt`，共34个文件，包含本节教程、代码/测试/主文档，不包含插件chajian、ZIP、私有配置/数据库、截图或构建产物；清单自身不提交。只适用于本轮工作区。以下教程不是agent已执行提交推送的记录。

```powershell
Set-Location F:\cursor\messiimage
if ((git branch --show-current).Trim() -ne 'main') { throw '当前不是main，请停止。' }
if (@(git diff --cached --name-only).Count -gt 0) { throw '暂存区已有其他内容，请先核查，避免混入本次提交。' }
git add --pathspec-from-file=.scratch/artifacts/mini-admin-feedback-release-files-20261130.txt
if ($LASTEXITCODE -ne 0) { throw '暂存失败，请停止。' }
git diff --cached --check
if ($LASTEXITCODE -ne 0) { throw '差异检查失败，请停止。' }
git diff --cached --stat
git diff --cached --name-only
```

核对只有清单34个文件后执行：

```powershell
git commit -m "修复小程序配置选图预览与首页运营规则"
if ($LASTEXITCODE -ne 0) { throw '提交失败，请停止。' }
git push origin main
if ($LASTEXITCODE -ne 0) { throw '推送失败，请停止，不要强制推送。' }
git rev-parse HEAD
```

### 2. 宝塔终端：检查版本

```bash
cd /www/wwwroot/img.leomessi.cn
git branch --show-current
git status --short
git fetch origin
git log --oneline HEAD..origin/main
git diff --stat HEAD..origin/main
git rev-parse origin/main
```

远端提交号须与本机一致，最新提交标题应为本节提交标题。既有未跟踪.deploy-backups/.well-known/public/.user.ini等保留；已跟踪文件如有本地修改先核查，不reset --hard、不clean。

### 3. 宝塔终端：备份、更新和构建

整块执行；括号内任一步失败自动停止。维护后如出错，不直接执行artisan up，先排除失败步骤。脚本不执行数据库迁移、不修改.env或运营配置。

```bash
(
    set -e
    cd /www/wwwroot/img.leomessi.cn
    PHP_BIN=/www/server/php/83/bin/php
    test -x "$PHP_BIN"
    export PATH="/www/server/php/83/bin:$PATH"

    if [ "$(git branch --show-current)" != "main" ]; then
        echo "当前不是main，已停止。"
        exit 1
    fi
    if ! git diff --quiet || ! git diff --cached --quiet; then
        echo "服务器存在已跟踪文件的本地修改，已停止，未覆盖。"
        exit 1
    fi
    if [ -f public/hot ]; then
        echo "发现public/hot开发模式文件，已停止，请先核查。"
        exit 1
    fi

    DEPLOY_TARGET=$(git rev-parse origin/main)
    DEPLOY_PREVIOUS=$(git rev-parse HEAD)
    if [ "$(git log -1 --format=%s "$DEPLOY_TARGET")" != "修复小程序配置选图预览与首页运营规则" ]; then
        echo "远端最新提交与本次更新不符，已停止。"
        exit 1
    fi
    if [ "$DEPLOY_PREVIOUS" != "$DEPLOY_TARGET" ]; then
        DEPLOY_STAMP=$(date +%Y%m%d-%H%M%S)
        DEPLOY_BACKUP="/www/backup/img-leomessi-releases/mini-admin-feedback-$DEPLOY_STAMP"
        install -d -m 700 "$DEPLOY_BACKUP"
        printf '%s\n' "$DEPLOY_PREVIOUS" > "$DEPLOY_BACKUP/previous-commit.txt"
        printf '%s\n' "$DEPLOY_TARGET" > "$DEPLOY_BACKUP/target-commit.txt"
        git archive --format=tar.gz --output="$DEPLOY_BACKUP/tracked-code.tar.gz" HEAD
        tar -czf "$DEPLOY_BACKUP/public-build.tar.gz" public/build
        printf '备份目录：%s\n' "$DEPLOY_BACKUP"
        ls -lh "$DEPLOY_BACKUP"
        "$PHP_BIN" artisan down --retry=60
        git merge --ff-only "$DEPLOY_TARGET"
    else
        echo "代码已是本次提交，继续完成构建及缓存刷新。"
        "$PHP_BIN" artisan down --retry=60
    fi
    test "$(git rev-parse HEAD)" = "$DEPLOY_TARGET"
    npm ci --include=dev
    npm run build

    "$PHP_BIN" -r '
    $m=json_decode(file_get_contents("public/build/manifest.json"),true,512,JSON_THROW_ON_ERROR);
    $f=$m["resources/css/admin-layout.css"]["file"]??null;
    if(!$f || !is_file("public/build/".$f)){fwrite(STDERR,"后台样式构建检查失败\n");exit(1);}
    echo "后台样式构建检查通过".PHP_EOL;
    '

    "$PHP_BIN" artisan view:clear
    "$PHP_BIN" artisan view:cache
    chown -R www:www public/build storage/framework/views
    "$PHP_BIN" artisan queue:restart
    if [ -x /etc/init.d/php-fpm-83 ]; then
        /etc/init.d/php-fpm-83 reload
    fi
    "$PHP_BIN" artisan up
    git log -1 --oneline
)
```

queue:restart通知队列在当前任务完成后退出，由现有Supervisor重新拉起，不需要手动停止Supervisor。若已拉取但构建失败，修复原因后可重新执行整块；同版本会继续构建和刷新缓存，不跳过未完成步骤。存在宝塔php-fpm-83服务脚本时执行平滑重载，使PHP新代码生效。生产不运行PHPUnit或本机验收脚本。

### 4. 更新小程序包，再发布新增配置

- 微信开发者工具打开F:\cursor\messiimage\miniprogram，AppID沿用wxdfd75fd9e4c18439。重新编译检查，再使用“上传”；填写本次版本号及七项修复说明。
- 微信公众平台版本管理中，把本次上传的开发版本设为体验版，使用新体验版二维码进入。工具“预览”属于develop，本项目会继续使用本地8017/8018；trial/release才固定使用https://img.leomessi.cn。不要把旧的本机预览二维码当作生产体验版。
- 先确认新版体验包，再在小程序管理中发布本轮配置。旧包M25仍会拒绝空联系方式，且没有新外链承载页、多入口布局；不要先发布空联系方式/启用外链再继续使用旧包判断结果。
- 外部网页需在微信开发设置的业务域名中配置实际目标域名；这是web-view业务域名，不是仅添加API的request合法域名。按平台要求下载校验文件，原名上传到网站运行目录public中；当前站为/www/wwwroot/img.leomessi.cn/public/。其它外部域名需在对应网站放置校验文件，不能把校验文件全部放在本项目网站冒充验证。平台验证成功后再启用对应外链，本轮不宣称任何域名已获放行。
- 后台Ctrl+F5核对选图缩略图/右侧跟随、轮播折叠排序、入口数量及分组分类；新版体验包核对空字段隐藏、多个入口、全部固定最右且默认最新照片、已配置外链实际打开。已有运营内容保留，不需要恢复默认或重新填写全部设置。

## 2026-11-29：现有WEB通过GitHub更新并交付小程序体验版（当前执行教程）

本节覆盖下方旧“20页、独立站、游客保存、开启邮件”等历史计划。生产网站和后台继续使用 https://img.leomessi.cn 与 https://img.leomessi.cn/admin；生产根目录是 `/www/wwwroot/img.leomessi.cn`，Nginx运行目录保持该目录下的 `public`。不新建网站或后台。代码经 `git@github.com:xicijiese/imgleomessi.git` 的 `main` 同步；本教程写好不代表已提交、推送、迁移或上传体验版。

### 一、先明确此次更新会做什么

- 同仓Laravel新增小程序API、五项Filament配置页、账号/协议/举报追踪等兼容结构；共享账号和资料，不能只上传 `miniprogram/` 或五个后台页面。
- 小程序26页在微信开发者工具上传；服务器部署Laravel/WEB，服务器不负责运行原生WXML页面。
- 保留生产数据库中现有图片、用户、收藏、评论及COS配置。线上 `.env`、APP_KEY、数据库凭据、媒体文件均沿用；绝不把本地SQLite/MySQL测试库或本地 `.env` 覆盖到服务器。
- 修改共享表前安排短维护窗口。当前迁移包含 `users.email` 可空、资料版本及微信关联/令牌/协议等；必须检查生产实际待执行迁移，不能假定与本地一致。
- 本期邮箱绑定/发信保持关闭；禁止小程序提供图片或海报保存功能。小程序改密不要求原密码，仍验证关联微信并使旧会话失效；WEB双重验证保留。

### 二、本地电脑：审阅、提交并推送GitHub

在PowerShell中进入项目：

```powershell
Set-Location F:\cursor\messiimage
git branch --show-current
git remote -v
git status --short
git diff --name-status
git ls-files --others --exclude-standard
```

预期分支 `main`、仓库 `xicijiese/imgleomessi`。本次已生成明确文件清单，包含486个小程序/WEB兼容代码、迁移、测试与主文档文件；排除本机产物和独立插件改动。清单已通过git add --dry-run预检，未代用户暂存。

**要执行git add，执行下面的选择性暂存命令；不要执行git add .。** 可直接复制，不需要替换路径：

```powershell
Set-Location F:\cursor\messiimage
git add --pathspec-from-file=.scratch/artifacts/miniprogram-release-files-20261129.txt
```

命令只暂存清单中文件，不提交/推送、不暂存清单自身。插件chajian修改和ZIP、本机.scratch产物仍保留工作区，不删除。清单仅用于本次工作区，后续新增文件须重新审阅。最终检查暂存diff后再提交，不把清单范围检查当逐行代码或密钥审计结论。

审阅暂存区：

```powershell
git diff --cached --check
git diff --cached --stat
git diff --cached --name-only
git diff --cached
```

确认无误再提交。以下为流程示例，尚未代用户执行：

```powershell
git commit -m "完成小程序体验版后端与WEB兼容更新"
git push origin main
git rev-parse HEAD
```

记录最后输出的完整提交号，称为“本次发布提交号”。若push提示远程领先，先fetch并审阅差异，合并/回归后再推送，不强推覆盖远程。若没有需要提交的差异，不创建空提交凑流程。

### 三、生产宝塔终端：只读检查与预先备份

以下都是服务器上的Bash命令，不是在Windows PowerShell运行。先进入正确目录：

```bash
cd /www/wwwroot/img.leomessi.cn
pwd
git branch --show-current
git remote -v
git status --short
git rev-parse HEAD
git fetch origin
git log --oneline HEAD..origin/main
```

检查：目录正确、生产也跟踪 `main`、origin正确、工作区干净、远端main顶端是本次发布提交号。生产有本地修改或分支不同先停止并说明差异，不执行 `reset --hard`、`clean` 或直接覆盖。

用户已于2026-11-29通过宝塔站点截图确认生产网站使用PHP 8.3（PHP-83），不需要切换站点PHP。以下固定使用宝塔8.3路径；执行前检查该二进制存在，终端PHP和Composer也应使用同一版本：

```bash
PHP_BIN=/www/server/php/83/bin/php
test -x "$PHP_BIN"
"$PHP_BIN" -v
composer --version
node --version
npm --version
"$PHP_BIN" artisan migrate:status
```

PHP依赖按 `composer.lock`，PHP至少8.2；WEB当前Vite7需要匹配的Node版本，建议沿用受支持的Node22（至少22.12）或Node20至少20.19。检查宝塔站点PHP有项目需要的扩展，尤其PDO MySQL、GD/FreeType、mbstring、fileinfo、intl；最终用composer平台检查确认。不要在服务器运行开发测试套件。

创建私有备份目录并保存当前代码版本/配置/WEB构建；以下命令仅创建备份，不会覆盖站点：

```bash
DEPLOY_STAMP=$(date +%Y%m%d-%H%M%S)
DEPLOY_BACKUP=/www/backup/img-leomessi-releases/$DEPLOY_STAMP
install -d -m 700 "$DEPLOY_BACKUP"
git rev-parse HEAD > "$DEPLOY_BACKUP/previous-commit.txt"
cp -p .env "$DEPLOY_BACKUP/production.env"
chmod 600 "$DEPLOY_BACKUP/production.env"
tar --exclude=./.git --exclude=./.scratch --exclude=./vendor --exclude=./node_modules --exclude=./storage --exclude=./.env -czf "$DEPLOY_BACKUP/site-code-and-build.tar.gz" .
```

用有权限的部署账号执行。备份目录不能放在网站 `public` 中；确认备份文件实际存在。此代码备份不包含数据库、storage媒体或COS对象；它们保持原有位置，不因本次更新清理或替换。

### 四、维护窗口：停止写入、备份数据库、拉取代码

1. 先通知短维护窗口；在当前旧代码仍可运行时执行：

```bash
"$PHP_BIN" artisan down --retry=60
```

2. 在宝塔Supervisor中等待本站正在处理的任务结束，再停止**本站**队列Worker；不停止其它网站进程。确认没有其它会写此库的任务仍在跑。
3. 在宝塔“数据库”对该站实际使用的MySQL库创建一次本次更新前备份，确认备份完成、文件存在且可取回。记录备份位置，不把密码或备份内容发聊天。不要恢复本地测试备份到生产。
4. 拉取已审阅的发布提交：

```bash
git pull --ff-only origin main
git rev-parse HEAD
```

核对输出等于“本次发布提交号”。不同就停止，不在版本不明时迁移。`--ff-only`失败时先解决版本差异，不强制拉取或覆盖。

维护窗口内逐步执行，每一步失败先停止后续命令，不要把整份教程一次粘贴执行。

### 五、服务器配置：保留原配置，只补小程序项

在宝塔文件编辑器打开生产根目录 `.env`，只补或核对以下项；不要复制本机整个文件。真实AppSecret和COS密钥由站长在服务器填写，不写入GitHub或聊天。

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://img.leomessi.cn

WECHAT_MINI_APP_ID=wxdfd75fd9e4c18439
WECHAT_MINI_APP_SECRET=在服务器填写已有AppSecret
WECHAT_MINI_AUTH_ENABLED=false
WECHAT_MINI_EMAIL_BINDING_ENABLED=false
WECHAT_MINI_SHARE_ENVIRONMENT=trial

WECHAT_MINI_AVATAR_SAFETY_ENABLED=true
WECHAT_MINI_AVATAR_SECRET_ID=在服务器填写专用子用户SecretId
WECHAT_MINI_AVATAR_SECRET_KEY=在服务器填写专用子用户SecretKey
WECHAT_MINI_AVATAR_BUCKET=填写实际审核存储桶全名
WECHAT_MINI_AVATAR_REGION=填写实际地域代码
```

上面中文值是说明，必须替换，不能照抄为配置值。不重置已有密钥，不改原数据库/COS/支付/邮件配置。原APP_KEY必须保持；重生成会导致已有加密配置、双重验证等无法正常解密。

此时AUTH先保持false，待迁移、WEB回归及正式协议配置完成后再打开；邮箱独立开关始终false，不因WEB有mailer自动开启。

`APP_ENV`保持production，**不要为了体验版改成local或trial**；微信码目标由独立的 `WECHAT_MINI_SHARE_ENVIRONMENT=trial` 控制。正式发布时再单独改为release，刷新缓存并重启Worker后重新生成对应环境分享码。

海报需要PHP GD/FreeType及中文字体，不能依赖Windows的 `C:/Windows/Fonts/msyh.ttc`。先在服务器确认存在Linux字体，例如：

```bash
test -f /usr/share/fonts/opentype/noto/NotoSansCJK-Regular.ttc
"$PHP_BIN" -r 'echo "GD=".(extension_loaded("gd") ? "yes" : "no").PHP_EOL; echo "FreeType=".(function_exists("imagettftext") ? "yes" : "no").PHP_EOL;'
```

字体不存在时先安装/选择服务器实际可用的中文字体，再在.env填写 `SHARE_POSTER_FONT=/实际字体绝对路径`。安装命令应按服务器操作系统选择，不在未确认系统时盲目执行。海报检查失败不能用普通二维码或固定图片假报成功。

### 六、安装锁定依赖、审阅迁移、构建WEB

保留原生产队列连接和缓存连接，不为迁就本机测试改成sync或SQLite。composer命令须使用与站点一致的PHP；如果系统composer由另一PHP启动，先修正终端PATH或使用宝塔对应PHP的composer执行方式。

```bash
composer install --no-dev --prefer-dist --optimize-autoloader
composer check-platform-reqs --no-dev
"$PHP_BIN" artisan optimize:clear
"$PHP_BIN" artisan migrate:status
"$PHP_BIN" artisan migrate --pretend --force
```

停在此处阅读待执行迁移及SQL。重点应包含且仅执行线上尚未执行的结构更新；本次小程序相关文件包括：

- `2026_11_17_000001_create_mini_config_versions.php`
- `2026_11_19_000001_create_mini_accounts.php`
- `2026_11_19_000002_add_mini_agreement_draft_metadata.php`
- `2026_11_19_000003_add_channel_to_user_login_histories.php`
- `2026_11_20_000001_add_mini_report_tracking.php`

它们依赖原WEB已有迁移，包括账号会话版本等。`migrate`会执行**全部待执行迁移**，不只上面四个；出现其它未审阅迁移必须先核对其目的。`--pretend`只是展示计划SQL，不等于已完成真实MySQL演练或备份。不要修改旧迁移文件假装生产已经执行。

确认数据库备份和待执行范围后，才执行：

```bash
"$PHP_BIN" artisan migrate --force
"$PHP_BIN" artisan migrate:status
npm ci
npm run build
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan view:cache
```

禁止 `migrate:fresh`、`db:wipe`、`db:seed`、`composer setup`、`php artisan key:generate`；它们不是本次增量更新步骤。禁止手工把历史手机号全部设为已验证。禁止删库重装。

检查WEB构建存在、无开发热更新标记：

```bash
test -f public/build/manifest.json
if [ -f public/hot ]; then echo '发现public/hot，先确认生产没有使用开发服务器，停止后续操作'; fi
ls -ld storage bootstrap/cache public/storage
```

若发现public/hot，先定位并移除这个生产环境不应存在的开发标记（确认实际文件后操作），不要忽略提示继续。保留现有 `public/storage` 链接；如果不存在，核对媒体磁盘后再运行 `artisan storage:link`，不要覆盖真实媒体目录。确保站点PHP运行用户对storage和bootstrap/cache可写，按现有用户设置权限，不用chmod777或递归改整个项目所有权。

### 七、恢复队列和WEB，先验证旧网站

在宝塔Supervisor恢复本站原Worker。需处理default队列（海报）及原有image-variants等队列，不能只启动定时调度或重复启动第二套同用途Worker。例如现有连接由.env决定时，Worker命令形态为：

```bash
/www/server/php/83/bin/php /www/wwwroot/img.leomessi.cn/artisan queue:work --queue=image-variants,default --sleep=1 --tries=3 --timeout=120
```

这只是与本项目匹配的示例，实际沿用现有Supervisor管理配置并核对队列，不用把命令再手工启动一次。配置自动重启、实际运行目录及站点用户；确认default Worker心跳正常，海报才可排队。以后代码或.env变更后，使用 `artisan queue:restart` 并确认Supervisor真的拉起了新Worker，不能只看到命令成功就认为已更新。

如果宝塔PHP-FPM开启了不自动校验文件时间的OPcache，按本站实际PHP版本重载对应PHP-FPM，避免旧代码驻留。不要重启所有网站服务。

```bash
"$PHP_BIN" artisan up
```

先验证原有功能：网站首页、图片/相册、原手机号/邮箱密码登录、WEB双重验证、后台/admin和原互动数据。原APP_KEY、数据库连接与COS读图不变，用户图片总量不能因部署变成本机测试数量。WEB有问题先修复，不先开放小程序新账号写入。

### 八、在现有/admin配置小程序，不导入本机运营假数据

登录 https://img.leomessi.cn/admin，在“小程序管理”中按顺序配置并使用页面的“检查并发布”，仅保存草稿不会对外生效：

1. **基础与运行**：核对公开主体/邮箱/微信/关于本站；核对协议和隐私真实版本并分别发布，确保两类都有现行正式版本，不能把合成测试协议发布到生产；维护开关保持预期状态。主体与联系沿用确认资料，但管理员仍需核对最终发布内容。
2. **首页配置**：选择生产图库或上传运营图，配置轮播、四导航、公告、专题、最新照片Tab及数量。本站新增公告同样在现有后台管理；不复制“本地开发验证”等测试公告。
3. **列表配置**：核对图库/相册/专题等加载数量及排序，与已确认前台一致。
4. **分类与推荐**：从生产实际主分类选择，不用本机测试ID或不存在的相册/专题。
5. **外观与分享**：Bright Amber明暗、默认及内容专属分享素材，选择生产公开可用展示图；不公开原图。

以上发布是现有后台配置发布，不等于微信公众平台正式发布。仍不增加图片下载/保存，不开启邮件或支付。

### 九、检查公开接口，再启用小程序登录

在服务器或本机终端只读检查（应返回200和JSON，而不是HTML/404/维护503）：

```bash
curl -i -H 'Accept: application/json' https://img.leomessi.cn/api/mini/v1/runtime
curl -i -H 'Accept: application/json' https://img.leomessi.cn/api/mini/v1/appearance
curl -i -H 'Accept: application/json' https://img.leomessi.cn/api/mini/v1/home
```

随后核对图库、相册和专题读取、实际图片域名及头像审核配置。未登录请求 `/api/mini/v1/auth/me` 应401，不应返回别人资料；不能把关闭认证开关时的503误判为接口已经可登录。

WEB回归、协议发布、配置及账号结构就绪后，在生产.env把 `WECHAT_MINI_AUTH_ENABLED=true`，邮箱开关仍false，然后：

```bash
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan queue:restart
```

确认Worker重启后仍有心跳。此时微信验证才使用服务器上的AppSecret，COS审核也读取服务器配置；本机已经填写不代表服务器自动拥有这些值。

### 十、微信公众平台与开发工具：上传并设体验版

1. 微信公众平台中确认当前AppID为 `wxdfd75fd9e4c18439`、上传者具开发权限，体验人员名单按实际测试成员配置。不要在聊天发送AppSecret或上传密钥。
2. 在“开发管理/开发设置”的服务器域名中，按实际请求配置合法域名：Laravel请求与头像上传/受控媒体使用 `https://img.leomessi.cn`；若实际图片请求/下载经过其它COS/CDN域名，将对应真实域名配置到其适用项。不要猜桶域名，也不要将服务器调用的微信API域名填成小程序客户端接口。
3. 核对微信平台隐私保护指引与实际功能、数据收集及第三方一致，不填写未使用的能力。平台具体字段名称以当前控制台为准。
4. 微信开发者工具打开 `F:\cursor\messiimage\miniprogram`，确认最新代码、AppID正确，编译和代码质量检查通过，查看官方主包/总包大小。当前源码清单不是官方包体指标。
5. 通过工具右上角“上传”上传代码，填写可追踪版本号（如首次体验 `0.1.0`）和本次提交号。使用可视上传即可，不需要为教程擅自开启CLI服务端口。
6. 到微信公众平台“版本管理”，找到刚上传的开发版本并设为体验版，生成体验入口。此阶段**不点击提交审核或正式发布**。
7. 用体验版确认实际请求的是 `https://img.leomessi.cn`，不再出现127.0.0.1或192.168.110.*；不沿用本地调试豁免作为体验验收结论。服务器海报环境为trial，新的海报码应落入体验版；不能拿以前develop环境分享码判断结果。

当前客户端trial/release已经固定使用该生产域名，无需为了体验版改成本机IP。上传小程序不等于部署Laravel，两个步骤缺一不可。

### 十一、体验版之后一次集中验收什么

本地已通过的头像、表情、按钮、资料、手机号、改密及同库同步等结果保留，不重新逐页无目的重测。体验版新增环境边界需要集中确认：

- 新环境首次微信登录、生产数据读取、图片/COS和真实头像审核配置。
- 另一微信/另一设备打开四类好友分享、扫新生成的体验版海报码，失效/下架/私密目标访问限制。
- 非本人有效停留与推广去重、统计及对应勋章；不能把分享动作本身计为有效人数。
- Android兼容、移动网络性能及关闭调试豁免后的HTTPS/合法域名。
- 原WEB账号、资料同步和双重验证不被新部署破坏。测试使用指定可恢复身份，不批量改真实用户状态或刷推广人数。

体验版验证完成后才安排最终包体、主体/备案/隐私/审核材料核对，以及提交审核和正式发布；这些步骤另行确认。切正式时服务器分享环境从trial改release，并重新生成对应版本分享码。

### 十二、任何一步失败时怎么处理

| 现象 | 先检查及处理 |
|---|---|
| git拉取失败/本地有改动 | 停止，不force/reset/clean；核对生产差异和目标提交 |
| composer或npm失败 | 保持维护，先解决PHP/扩展/Node/锁文件问题；不改用update绕过锁文件 |
| 迁移失败 | 停止后续发布，记录具体迁移和数据库当前状态；MySQL DDL可能已部分提交，不能假定自动回滚，不直接重跑或删表 |
| 首页mini接口404 | 核对是否拉到目标提交、bootstrap路由注册及旧缓存；不要只上传miniprogram文件夹 |
| 登录503 | 核对AUTH开关、账号/协议迁移及真实协议发布，先保留明确失败，不绕过身份检查 |
| 图片/头像审核失败 | 核对服务器真实存储配置、授权及域名；不关闭审核假报保存成功 |
| 海报长时间pending/503 | 检查default Worker、共享缓存心跳、GD/中文字体、AppID及trial环境微信码结果；不能只看本机Worker |
| WEB或后台报错 | 暂停新小程序账号入口，保留数据，定位兼容问题；不靠恢复本地数据库修复 |

**回退原则：** 优先关闭小程序新增登录入口/使用后台小程序维护并前滚兼容修复。已执行账号迁移并产生微信账号后，不能直接回退不支持可空邮箱的新旧账号代码；不要执行 `migrate:rollback` 删除关联、令牌或协议表。数据库恢复会丢失备份之后的新增写入，必须先停止写入、核对差异并单独决定，不提供无条件一键恢复。原提交号、代码/构建/.env和数据库备份用于有针对性的恢复，不等于可随意整站覆盖。

### 十三、更新完成记录

记录：本次Git提交号、生产旧提交号、数据库备份位置、实际执行迁移、上线时间、PHP/Node版本、队列状态、三个公开接口HTTP结果、WEB回归、微信上传版本及体验版结果。不记录真实密码、AppSecret、COS密钥或个人令牌。对应状态写回 `docs/project/miniprogram-development-progress.md`，本教程仅为操作说明，不将未执行步骤标为完成。

---

## 2026-11-29部署目标已由用户明确

直接使用现有img.leomessi.cn及/admin，沿用共享Laravel/Filament，不新建独立站或后台。覆盖下方独立测试后端选择建议；先核线上版本和待迁移差异，准备备份/兼容更新/回退，再执行。五项“小程序管理”入口及依赖范围见小程序追踪表V4.41/1.253，未操作线上。

## 2026-11-29小程序体验版准备现状（覆盖下方旧计划）

当前为26页原生小程序及5后台配置页，邮件仅预留、禁止图片/海报保存，WEB双重验证保留。当前本地用户真机批次已完成；体验版固定请求img.leomessi.cn，运行/首页/外观mini接口公开GET均404，尚不可交付可用体验版。下一步先明确独立HTTPS测试后端或现有WEB兼容部署范围，再准备环境及上传，不将本机成功当线上接口就绪。旧“尚未注册、20页、游客保存”等历史计划已失效，不能作为本次部署指令。无生产变更，详见小程序追踪表V4.40/1.252。

# 运维与部署文档：Ubuntu 24.04 + 宝塔（历史文件名保留）

## 相似图模块增量发布准备（2026-10-19，尚未执行）

本地排队排障（2026-10-19）：当前数据库队列曾有未消费任务，原因是只有 `php artisan serve`，没有 Worker。已启动隐藏的本地 database Worker 并验证原任务完成。以后本地启动优先使用 `composer dev`，统一启动页面、队列、日志和前端；已有网页服务时可单独在另一个终端运行 `php artisan queue:work database --sleep=1 --tries=3 --timeout=120`，不要重复启动多个网页服务。后台“相似图管理”会显示最近 180 秒内是否收到对应连接和队列的 Worker 心跳；服务停止后提示未连接。生产继续用 Supervisor 常驻守护，并在发布 PHP 代码后重启 Worker。

本地状态补充：当前 `database/database.sqlite` 已完成本模块迁移，执行前备份位于私有 `storage/app/private/backups/`；该操作仅补建新表，未批量处理现有图片。相似分组、处理进度、归档日志和候选页面已通过本地管理员 HTTP 响应验证。生产发布仍未执行。出现 `no such table: photo_similarity_groups` 时先核对当前连接与 `migrate:status`，确认本模块迁移是否执行，不要清空数据库或重跑 Seeder。

- 本模块新增 `2026_10_19_000001_create_photo_similarity_governance_tables`，部署前备份数据库，按已有升级流程执行迁移和前端构建，再重启队列。回滚迁移会删除分组、处理记录、去重日志和查询记录，不能作为自动恢复归档图片的手段。
- 必须确保常驻 Worker 正常运行，且 `schedule:run` 每分钟触发，过期查询清理每小时执行。若开发环境 QUEUE_CONNECTION=sync，本模块强制进入 database 队列，需要显式运行 `php artisan queue:work database --timeout=120`；生产 Redis 环境沿用现有 Worker。
- 查询图片保存在私有 local 磁盘，多节点时 Web、Worker 和清理任务须共享该私有存储，或让它们在同一节点运行。查询文件成功或失败后删除，排队未处理的文件到期后清理。
- 首次上线先用少量图片验证 dHash 推荐准确率及组内比对，再启动全库分析。分析会读取原图，COS 会产生读取流量；不要在部署迁移时自动启动。
- 精确重复图归档会让重复记录从公开页面消失，原链接可能返回 404；相册关系和互动数据仍保留在原记录，不自动迁移到保留图。后台操作前再次确认影响，可从归档日志恢复为草稿，再人工检查发布。
- 本次未连接生产环境，迁移、Worker、定时清理、MySQL 锁行为和真实 COS 图片处理仍需生产增量验收。

本文档是本项目生产部署、验收、备份、监控和回滚手册。当前项目已经部署到生产 VPS，并已人工验证上传、新建相册等基础流程；后续章节只要求补齐运行安全、备份恢复和未测试业务的确认，不要求重复已经验证通过的操作。

本项目采用 Laravel 单体应用：Nginx 提供 Web 服务，PHP-FPM 运行 Laravel，MySQL 保存业务数据，Redis 提供缓存/会话/队列，宝塔“进程守护管理器”（基于 Supervisor）守护 Laravel 队列 Worker，腾讯云 COS / 数据万象负责生产图片存储和图片处理。

本文档描述生产部署方案。生产环境已完成截至 2026-09-12 的迁移、构建、缓存、队列、定时任务、备份、监控、COS/CDN 切流和业务验收；2026-09-13 的收藏/点赞会话修复需要按第 16.1 节增量发布后重新回归。后续升级、回滚和故障处理仍必须按照本文档执行。
## 本次已完成规则（2026-09-09）

- local 存储使用 PHP GD 生成展示图和缩略图；COS 存储使用腾讯云数据万象生成相同规格的 WebP 派生图。
- 展示图最大 2048×2048，缩略图最大 600×600；两种模式统一写入 `display_key` 和 `thumbnail_key`。
- 每张新上传图片都会创建派生图处理任务，必须由宝塔进程守护管理器中的 Laravel Worker 消费；计划任务 `schedule:run` 不能代替 Worker。
- 图片缺少展示图或缩略图时不能发布；自动发布还要求 metadata、hash 和最新派生图任务完成。历史失败任务重试成功后按最新任务状态判断。
- 只在后台修改数据库中的存储方式不要求重启 Worker；修改 PHP 代码、`.env`、配置缓存或 Worker 命令后必须执行 `queue:restart` 并重启宝塔 Worker。
- local 生产链路必须确认 PHP CLI 已启用 GD 和 WebP；COS 生产链路必须确认 COS、数据万象和 CDN 配置均通过后台检测。

## 0. 正式稳定运行前必须确认的事项

项目已经部署并且基础功能正常后，不需要把所有功能重新回归一遍。请先按第 15.6 节的分类执行：

1. 已实现生产后台入口控制：users.role 为 admin 或 editor、账号状态为正常且未封禁时可以进入 /admin；普通 user 不能进入后台。
2. 当前版本不提供可配置的管理员角色权限矩阵，但固定的 admin / editor 资源边界已经实现并经过代码测试：editor 只能访问图片、相册、分类和标签资源，不能把它理解成企业级动态权限系统。
3. 双因素认证已经实现，是普通用户和后台账号可在 /settings/two-factor 自助启用的账号安全功能；当前没有“管理员必须启用 2FA”的强制策略。生产管理员建议启用并完成登录验证，但这不是已实现的强制门禁。
4. 生产环境不得执行完整 DatabaseSeeder。当前 Seeder 会创建 test@example.com、默认密码 password 的测试账号，存在严重安全风险。
5. 生产管理员必须使用独立账号、强密码和非测试邮箱。已有管理员账号时，不要重复执行 app:create-admin。
6. 必须使用 APP_ENV=production 做一次后台登录和基础安全确认；不能只凭本地测试判断生产后台可用。

本节后面的“生产环境继续执行教程”是当前 VPS 的主执行入口。每完成一个阶段，建议保留命令输出、宝塔截图或测试结果；如果某一步失败，不要跳过，先记录失败信息再反馈。
## 1. 已确认的 VPS 环境

根据用户提供的宝塔面板截图，当前生产 VPS 已安装：

| 项目 | 已确认版本/状态 |
|---|---|
| 操作系统 | Ubuntu 24.04.4 LTS |
| Web 服务 | Nginx 1.28.3 |
| 数据库 | MySQL 8.0.45 |
| 缓存/队列服务 | Redis 8.0.5；`redis-cli ping` 已返回 `PONG`，服务端命令不在当前 PATH |
| PHP | PHP 8.3.33 |
| 前端构建 | Node.js v22.17.1，npm 10.9.2 |
| Node 进程工具 | PM2 5.6，当前不用于 Laravel 队列 |
| PHP 进程守护 | 宝塔“进程守护管理器” 3.0.6，基于 Supervisor |
| 数据库管理 | phpMyAdmin 5.2 |

已完成：PHP CLI 的 OPcache/zip 重复加载警告清理、putenv 恢复、Composer 2.10.3 升级、GitHub 代码仓库准备和宝塔 Laravel Worker 启动验证；仍需在正式上线前确认 PHP-FPM、站点权限、计划任务、生产数据库和域名 HTTPS。

## 2. 本项目需要的基础环境

### 2.1 必须具备

- Ubuntu 24.04 LTS。
- Nginx 1.28.x。
- PHP 8.3-FPM 和 PHP 8.3 CLI。
- MySQL 8.0。
- Redis 8.x。
- Composer 2.x。
- 宝塔“进程守护管理器” 3.0.6；该工具基于 Supervisor，项目不另外安装系统 Supervisor。
- Cron 定时任务服务。
- Git、unzip、curl、ca-certificates、mysql-client、redis-cli 等基础工具。

### 2.2 PHP 扩展

在宝塔 PHP 8.3 扩展管理中确认以下扩展已经启用：

```text
bcmath
curl
dom
exif
fileinfo
gd
intl
mbstring
pdo_mysql
redis
pcntl
tokenizer
xml
zip
```

其中：

- `redis` 是 PHP 的 `phpredis` 扩展，不等于 Redis 服务本身。
- `pcntl` 主要供 CLI 队列 Worker 使用。
- `gd` 用于图片尺寸读取和相似图 dHash 计算。
- `exif` 用于图片 EXIF 信息读取。

不要因为项目使用腾讯云数据万象就额外安装 ImageMagick、FFmpeg 或 Python 图片服务；当前图片处理通过 PHP 代码、COS 和数据万象完成。

### 2.3 不需要安装

当前项目不需要安装：

- 百度或 Google 搜索接口。
- Meilisearch、Typesense 等外部搜索服务。
- Docker。
- PM2 作为 Laravel 队列守护工具。
- ImageMagick、FFmpeg。

项目当前使用 MySQL 站内搜索；PM2 仅在未来启用 Node.js SSR 时再考虑。

## 3. 上线前必须准备的资料

部署前准备以下信息，但不要把密钥发送到聊天、写入 Git 或提交到文档：

1. 正式域名，例如 `example.com`。
2. DNS 已解析到 VPS 公网 IP。
3. Laravel 项目目录：`/www/wwwroot/img.leomessi.cn`；宝塔网站对外运行目录必须设置为项目下的 `public`：`/www/wwwroot/img.leomessi.cn/public`。
4. 网站运行用户，推荐使用宝塔默认的 `www`。
5. 宝塔 PHP 8.3 的实际 CLI 路径，不能盲目假设为 `/usr/bin/php`。
6. MySQL 生产数据库名、独立数据库用户和密码。
7. Redis 连接方式、密码（如已启用）和端口。
8. 腾讯云 COS SecretId、SecretKey、地域、存储桶名称。
9. 数据万象已开通，并已绑定当前 COS 存储桶。
10. COS/CDN 展示域名和防盗链策略。
11. 数据库、`.env`、COS 对象和日志的备份位置。

腾讯云凭证应在项目后台“系统设置 → 存储与处理”中配置，并通过“检测 COS / 数据万象”或“上线前检查”验证；不要把 SecretId、SecretKey 写入本手册或 `.env`。

## 4. VPS 基础检查

通过 SSH 登录 VPS 后，先执行只读检查：

```bash
uname -a
cat /etc/os-release
nginx -v
mysql --version
redis-cli ping
php -v
php --ini
php -m | sort
composer --version
node -v
npm -v
crontab -l
```

预期结果：

- PHP CLI 与宝塔 PHP-FPM 都是 8.3.x。
- `php -m` 中包含本手册列出的 PHP 扩展。
- `redis-cli ping` 返回 `PONG`。
- Composer 为 2.x。
- Node.js 使用 LTS 版本。
- 宝塔“进程守护管理器”可以正常打开并显示运行状态。
- Cron 服务正常运行。

### 4.1 当前检测到的 PHP CLI / Composer 问题

本节记录本次 VPS 实测排障过程，供下次部署复用。当前结果已经收口：`putenv()` 已恢复，Composer 已升级到 2.10.3，OPcache 和 zip 的重复加载已清理；`php -m` 只显示一个 `Zend OPcache` 和一个 `zip`，`composer diagnose` 已通过。若新环境再次出现警告，按下面的分支定位，不要凭截图只修改 `php-cli.ini` 中看到的那一行。

在宝塔 PHP 8.3 的配置中处理：

1. 确认 CLI 配置中的 `disable_functions` 已不再禁用 `putenv`，不要为了修复 Composer 而额外放开其他函数。
2. 先备份 CLI 配置，再定位重复行：

```bash
cp -a /www/server/php/83/etc/php-cli.ini /www/server/php/83/etc/php-cli.ini.bak.$(date +%Y%m%d%H%M%S)
grep -nEi "opcache|zip" /www/server/php/83/etc/php-cli.ini
```

在 `php-cli.ini` 中只找到一条 `extension=zip`，并不能直接证明没有重复加载。重复来源可能是 PHP 内置模块或其他配置文件。先执行：

```bash
php -n -m | grep -iE "zip|opcache"
grep -RniE "^[[:space:]]*(zend_extension|extension)[[:space:]]*=.*(opcache|zip)" /www/server/php/83/etc /etc/php 2>/dev/null
```

处理分支：

- 如果 `php -n -m` 仍显示 `zip`，说明 zip 已由 PHP 内置加载；将 `php-cli.ini` 中的 `extension=zip` 行注释掉。
- 如果 `php -n -m` 不显示 `zip`，则保留 `php-cli.ini` 中这一条 `extension=zip`，并到第二条搜索结果对应的配置文件中注释重复项。
- OPcache 同样处理：只保留一条有效的 `zend_extension=...opcache...`。截图中的 `;zend_extension=opcache` 是注释行，不是当前有效加载项。
- 不要同时修改多个文件中的有效项；每次只注释一个确定的重复来源，然后重新验证。
3. 打开宝塔 PHP 8.3 的 CLI 配置文件：

```bash
nano /www/server/php/83/etc/php-cli.ini
```

在文件中分别搜索 `opcache` 和 `zip`：

- 如果看到两条有效的 `zend_extension` / `opcache` 加载项，只保留一条，将另一条行首加 `;` 注释掉。
- 如果看到两条有效的 `extension=zip` 加载项，只保留一条，将另一条行首加 `;` 注释掉。
- 不要把 OPcache 或 zip 的所有加载行都注释掉。
- 不要删除 `disable_functions` 中其他安全限制。
- 这一步只修复 PHP CLI；如果 PHP-FPM 日志也出现重复加载，再在宝塔 PHP-FPM 配置中单独处理，不要用 CLI 配置覆盖 FPM 配置。

4. 保存退出后重新验证：

```bash
php -r "var_dump(function_exists('putenv'), ini_get('disable_functions'));"
composer self-update --2
php -m | sort
composer --version
composer diagnose
```

预期结果是 `putenv` 可用、没有 OPcache/zip 重复加载警告，Composer 保持 2.10.3 或更高的稳定 Composer 2.x 版本，且不再出现 Symfony 旧组件的弃用警告。

5. 如通过宝塔图形化配置文件编辑器修改了 PHP-FPM 配置，再重启 PHP 8.3-FPM；只修改 CLI 配置时不需要重启 PHP-FPM。

如果 `php -v` 指向系统 PHP 而不是宝塔 PHP 8.3，后续所有 Artisan 命令，以及宝塔进程守护管理器中 Worker 的 PHP 命令，都必须使用宝塔 PHP 的绝对路径，例如：

```bash
/www/server/php/83/bin/php -v
```

实际路径必须以 VPS 上的检查结果为准。

## 5. 宝塔站点和系统安全配置

### 5.1 创建站点

在宝塔中创建站点并绑定正式域名：

- 网站目录：`/www/wwwroot/img.leomessi.cn`
- 运行目录：`/www/wwwroot/img.leomessi.cn/public`
- PHP 版本：PHP 8.3
- 运行用户：`www`
- 伪静态：使用 Laravel/Nginx 重写规则
### 5.1.1 Laravel Nginx 伪静态规则

宝塔站点的运行目录必须是：

~~~text
/www/wwwroot/img.leomessi.cn/public
~~~

然后在宝塔网站的“伪静态”配置中填写以下 Laravel Nginx 规则。这里只填写 location 规则，不要额外包裹 server、http 或 events 配置：

~~~nginx
# Filament/Livewire 的动态资源路径必须先交给 Laravel
location ^~ /livewire- {
    try_files $uri $uri/ /index.php?$query_string;
}

location / {
    try_files $uri $uri/ /index.php?$query_string;
}
~~~

这两条规则的作用是：真实存在的静态文件继续由 Nginx 直接返回，Laravel 前台路由和 Filament/Livewire 动态请求统一回退到 public/index.php。Filament/Livewire 当前版本会生成带哈希的 `/livewire-xxxx/` 路径；缺少专用的 `location ^~ /livewire-` 时，Nginx 的静态资源规则可能直接返回 404，导致后台登录表单无法提交或后台主体白屏。

缺少通用回退规则时，首页可能可以打开，但 /photos、/albums、/topics、/search 等 Laravel 路由会被 Nginx 直接返回 404。

保存伪静态配置后，在宝塔面板重载 Nginx。不要把这段规则写入项目根目录的 .htaccess；当前生产环境使用 Nginx，不依赖 Apache 的 .htaccess。
- HTTPS：申请并启用正式证书

Laravel 的网站根目录必须是 `public/`，不能直接指向项目根目录，否则可能暴露 `.env`、`composer.json` 和应用源码。

### 5.2 防火墙和面板安全

公网只开放必要端口：

- 80：HTTP，用于跳转 HTTPS。
- 443：HTTPS。
- SSH：改为实际 SSH 端口，并限制来源 IP（条件允许时）。
- 宝塔面板端口：限制来源 IP，不对全网开放。

不要把 3306、6379 对公网开放。Redis 应只监听本机或内网地址，并启用密码或访问控制。

### 5.3 PHP 上传限制

项目支持后台批量上传图片。PHP 和 Nginx 的限制必须同时满足：

- `upload_max_filesize` 不小于单张图片最大允许大小。
- `post_max_size` 大于单批次所有图片大小总和。
- `max_file_uploads` 大于单批次最大图片数量。
- Nginx `client_max_body_size` 不小于 `post_max_size`。
- `memory_limit`、`max_execution_time` 按实际图片大小和批量规模调整。

示例起始值仅供上线前测试，不是固定要求：

```ini
upload_max_filesize = 50M
post_max_size = 300M
max_file_uploads = 20
memory_limit = 512M
max_execution_time = 120
```

修改后必须重启对应 PHP-FPM，并使用真实测试批次验证。

## 6. 创建 MySQL 数据库

在宝塔数据库管理中创建独立数据库和独立用户：

- 字符集：`utf8mb4`。
- 排序规则：使用 MySQL 8 默认的 `utf8mb4` 排序规则即可。
- 用户权限：只授予本项目数据库，不使用 root 连接应用。
- 远程访问：关闭，除非确实需要内网管理。

示例配置：

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=[生产数据库名]
DB_USERNAME=[项目数据库用户]
DB_PASSWORD=[项目数据库密码]
```

生产数据库迁移属于高风险操作。正式执行 `migrate --force` 前，必须确认数据库为空库或已经完成备份，并确认是否需要保留本地环境中的业务数据。

## 7. GitHub 首次上传与 VPS 获取项目代码

本项目当前 GitHub 远程仓库为：

```text
git@github.com:xicijiese/imgleomessi.git
```

项目本地首次上传时，在 Windows PowerShell 的项目目录执行。先检查状态，不要跳过敏感文件检查：

```powershell
cd F:\cursor\messiimage
git status --short
git branch --show-current
git remote -v
git ls-files .env
```

`.env`、真实腾讯云密钥、数据库密码、生产图片、`vendor`、`node_modules` 和日志不得提交。确认 `.env` 没有被跟踪后，再配置远程地址：

```powershell
git remote add origin git@github.com:xicijiese/imgleomessi.git
```

如果 `origin` 已存在但地址不正确，使用：

```powershell
git remote set-url origin git@github.com:xicijiese/imgleomessi.git
```

首次提交前必须先审查暂存内容：

```powershell
git add -A
git status
git diff --cached --stat
git diff --cached -- .env
```

确认无敏感信息后再提交并推送：

```powershell
git commit -m "chore: prepare production deployment"
git branch -M main
git push -u origin main
```

GitHub 私有仓库推荐使用 SSH Deploy Key；不要把 Token 写进 Git URL、命令历史或项目文件。

SSH 公钥和私钥口令不是同一个东西，必须严格区分：

- `id_rsa.pub` 是公钥，只能复制到 GitHub 的“Settings → SSH and GPG keys → New SSH key”页面；
- `id_rsa` 是本机私钥，不能复制到 GitHub，也不能发给任何人；
- `Enter passphrase for key ...` 要求输入的是创建 `id_rsa` 时设置的私钥口令，不是公钥文本、GitHub 密码或 VPS 密码；
- 如果创建密钥时没有设置口令，在该提示处直接按回车；输入口令时终端不会显示字符；
- 如果忘记私钥口令，无法从 `id_rsa` 恢复，只能生成新密钥并把新的 `.pub` 公钥添加到 GitHub。

推荐为本仓库单独使用一把 Windows SSH 密钥，避免和其他 GitHub 仓库混用。若该文件已经存在，不要重复生成：

~~~powershell
ssh-keygen -t ed25519 -C "imgleomessi GitHub push" -f $env:USERPROFILE\.ssh\github_imgleomessi_deploy
~~~

如果生成时看到：

~~~text
Enter passphrase (empty for no passphrase):
~~~

想使用无口令部署时直接按回车；随后 `Enter same passphrase again:` 再按一次回车。若设置了口令，之后 `Enter passphrase for key ...` 要输入的是这把私钥创建时设置的口令，终端不会显示字符。公钥文本绝对不能粘贴到这个口令提示处。

只复制公钥到 GitHub：

~~~powershell
Get-Content $env:USERPROFILE\.ssh\github_imgleomessi_deploy.pub | Set-Clipboard
~~~

将剪贴板内容粘贴到仓库 `Settings → Deploy keys → Add deploy key`。本机需要推送代码时勾选 `Allow write access`；私钥文件 `github_imgleomessi_deploy` 只保留在本机，不能上传、发送或复制到 VPS。

然后用同一把私钥验证：

~~~powershell
ssh -o IdentitiesOnly=yes -i $env:USERPROFILE\.ssh\github_imgleomessi_deploy -T git@github.com
~~~

如果当前电脑已有其他密钥，也必须用 `-i` 指定本仓库密钥。首次连接出现主机指纹确认时输入小写 `yes`；这不是私钥口令。认证成功会显示 GitHub 已认证但不提供 Shell。

将该密钥绑定到本地仓库，确保后续 `git push` 使用的是刚才验证过的密钥：

~~~powershell
git config --local core.sshCommand "ssh -o IdentitiesOnly=yes -i C:/Users/xicij/.ssh/github_imgleomessi_deploy"
~~~


测试成功后，才执行 `git push`。首次上传完成后，确认 GitHub 页面能够看到 `artisan`、`composer.json`、`package.json` 和 `public` 目录，再进行 VPS 部署。

### 7.1 VPS 获取代码并接入宝塔网站项目目录

项目目录与网站对外目录必须区分：

```text
Laravel 项目目录：/www/wwwroot/img.leomessi.cn
宝塔网站运行目录：/www/wwwroot/img.leomessi.cn/public
```
如果 GitHub 仓库为私有仓库，必须在 VPS 上单独生成一把只读 Deploy Key。不要把 Windows 本机的私钥复制到 VPS，也不要把 VPS 私钥复制到 GitHub 网页。下面每一步的输入和复制位置必须按说明执行。

**第 1 步：在 VPS 生成密钥**

```bash
sudo -i
mkdir -p /root/.ssh
chmod 700 /root/.ssh
ssh-keygen -t ed25519 \
  -C "imgleomessi VPS read-only deploy" \
  -f /root/.ssh/imgleomessi_vps_deploy
```

执行后会出现两个提示：

```text
Enter passphrase (empty for no passphrase):
```

这里**不要输入任何内容，直接按回车**。

接着会出现：

```text
Enter same passphrase again:
```

这里也**不要输入任何内容，直接再按一次回车**。

这一步不会让你复制公钥，也不会让你输入 GitHub 密码。按回车后会生成两个文件：

```text
/root/.ssh/imgleomessi_vps_deploy       # 私钥，只留在 VPS，绝对不要复制或发送
/root/.ssh/imgleomessi_vps_deploy.pub   # 公钥，稍后复制到 GitHub
```

**第 2 步：只查看公钥**

```bash
cat /root/.ssh/imgleomessi_vps_deploy.pub
```

终端会输出一整行，以 `ssh-ed25519` 开头，以 `imgleomessi VPS read-only deploy` 结尾。只复制这一整行公钥，复制到 GitHub 网页；不要复制 `/root/.ssh/imgleomessi_vps_deploy` 私钥文件的内容。

**第 3 步：把公钥添加到 GitHub**

打开仓库的 `Settings → Deploy keys → Add deploy key`，填写：

```text
Title: imgleomessi VPS read-only deploy
Key: 粘贴刚才 cat 命令输出的整行 ssh-ed25519 公钥
```

不要勾选 `Allow write access`，然后点击 `Add key`。这里不需要把任何内容再粘回 VPS 命令行。

**第 4 步：在 VPS 验证 GitHub 认证**

```bash
chmod 600 /root/.ssh/imgleomessi_vps_deploy
chmod 644 /root/.ssh/imgleomessi_vps_deploy.pub
ssh -o IdentitiesOnly=yes \
  -i /root/.ssh/imgleomessi_vps_deploy -T git@github.com
```

第一次连接如果出现：

```text
Are you sure you want to continue connecting (yes/no/[fingerprint])?
```

这里输入小写 `yes` 并回车。这是确认 GitHub 主机指纹，不是私钥口令。

认证成功会看到类似：

```text
Hi xicijiese! You've successfully authenticated, but GitHub does not provide shell access.
```

**第 5 步：将项目接入宝塔网站根目录**

先进入已经由宝塔创建的网站根目录：

~~~bash
cd /www/wwwroot/img.leomessi.cn
~~~

先查看根目录现有内容：

~~~bash
find /www/wwwroot/img.leomessi.cn -mindepth 1 -maxdepth 1 -printf '%f\n'
~~~

如果现有内容只有宝塔 SSL / Let's Encrypt 使用的 `.well-known` 目录，可以直接在这个目录初始化 Git。`.well-known` 必须保留，不能删除、移动或整体替换网站根目录。

不要对包含 `.well-known` 的目录执行 `git clone`：Git 会因为目标目录非空而报 `destination path ... already exists and is not an empty directory`。本次实测采用下面的直接接入方式：

~~~bash
cd /www/wwwroot/img.leomessi.cn

git init

# 宝塔创建的目录可能归 www 所有，而当前命令由 root 执行；
# 遇到 dubious ownership 时，先把项目目录加入当前用户的安全目录列表。
git config --global --add safe.directory /www/wwwroot/img.leomessi.cn

export GIT_SSH_COMMAND='ssh -o IdentitiesOnly=yes -i /root/.ssh/imgleomessi_vps_deploy'

git remote add origin git@github.com:xicijiese/imgleomessi.git
git fetch origin main
git checkout -b main --track origin/main
~~~

`git remote add origin` 如果提示 `remote origin already exists`，不要重复添加；先检查并继续：

~~~bash
git remote -v
git fetch origin main
git checkout main
git pull --ff-only origin main
~~~

这里不会删除 `.well-known`，也不会把它上传到 GitHub。拉取完成后验证：

~~~bash
test -d /www/wwwroot/img.leomessi.cn/.well-known \
  && echo ".well-known 保留正常"

test -f /www/wwwroot/img.leomessi.cn/artisan \
  && echo "Laravel 项目已拉取"

git status --short
~~~

首次接入时如果只看到：

~~~text
?? .well-known/
~~~

这是正常结果：该目录是 VPS 上的 SSL 文件，不属于 GitHub 项目。为了避免每次 `git status` 都显示它，可以只在当前 VPS 工作区的本地排除文件中记录：

~~~bash
printf '/.well-known/\n' >> .git/info/exclude
git status --short
~~~

`.git/info/exclude` 不会修改项目源码，也不会提交到 GitHub；不要把 `.well-known` 加入全局 `.gitignore`，以免影响其他环境。

如果目录中除 `.well-known` 外还有未知业务文件，不要继续覆盖；先逐项核对并把确认无用的默认文件单独移到带时间戳的备份目录。不要整体移动、删除或重建包含 `.well-known` 的网站根目录。

后续发布新版本时，在项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
export GIT_SSH_COMMAND='ssh -o IdentitiesOnly=yes -i /root/.ssh/imgleomessi_vps_deploy'
git fetch origin main
git checkout main
git pull --ff-only origin main
~~~

以上命令只允许从 GitHub 拉取代码，不允许在 VPS 上直接 `git push`。VPS 的 Deploy Key 不勾选 `Allow write access`。
生产环境不要上传以下内容：

- `.env` 的开发版本；
- `node_modules`；
- 本地数据库文件；
- 测试图片和测试备份；
- 调试日志和临时文件。

设置目录权限（命令在项目根目录执行）：

```bash
chown -R www:www /www/wwwroot/img.leomessi.cn
chmod -R ug+rwX /www/wwwroot/img.leomessi.cn/storage \
  /www/wwwroot/img.leomessi.cn/bootstrap/cache
```

不要使用 `chmod -R 777`。代码获取完成后，在宝塔网站设置中将网站目录改为 `/www/wwwroot/img.leomessi.cn/public`，不能直接指向项目根目录。
## 8. 安装 Laravel 依赖

以下命令全部在 VPS 的 Laravel 项目根目录执行。每次重新 SSH 登录后，都要先执行第一行 cd：

~~~bash
cd /www/wwwroot/img.leomessi.cn
pwd
test -f composer.json && echo "composer.json 存在"
test -f composer.lock && echo "composer.lock 存在"
/www/server/php/83/bin/php -v
command -v composer
composer --version
~~~

确认 PHP 版本为宝塔 PHP 8.3、Composer 可以正常运行后，仍在同一个目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
composer install --no-dev --prefer-dist --optimize-autoloader
~~~

安装完成后验证：

~~~bash
cd /www/wwwroot/img.leomessi.cn
test -f vendor/autoload.php && echo "Composer 依赖安装完成"
~~~

Filament 后台使用独立的 CSS、JavaScript 和 Livewire 组件注册缓存。Composer 安装完成后，必须仍在项目根目录执行一次资产发布和组件缓存；这不是 Inertia 前端的 npm run build，不能用前端构建替代：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan filament:upgrade
/www/server/php/83/bin/php artisan filament:cache-components
test -f public/css/filament/filament/app.css && echo "Filament CSS 已发布"
test -f public/js/filament/filament/app.js && echo "Filament JS 已发布"
test -f bootstrap/cache/filament/panels/admin.php && echo "Filament 组件缓存已生成"
~~~

filament:upgrade 会重新发布后台资产并清理 Filament 的配置、路由和视图缓存；filament:cache-components 会根据当前代码重新发现后台资源、页面和 Livewire 组件。每次拉取包含 Filament 后台代码或 Composer 依赖的更新后，都要重新执行这两条命令。

如果 composer 不在 PATH 中，应使用宝塔 Composer 的实际绝对路径。不要在生产环境执行 composer update，生产环境必须依据 composer.lock 安装依赖。

## 9. 创建生产 .env

### 9.1 先创建生产数据库

数据库创建在宝塔面板“数据库”中完成，不是在 SSH 项目目录中执行：

1. 创建独立 MySQL 数据库。
2. 创建独立数据库用户。
3. 字符集使用 utf8mb4。
4. 只授予该用户访问本项目数据库的权限。
5. 不使用 MySQL root 连接 Laravel。
6. 不开启 3306 公网访问。

数据库名称、用户名和密码准备好后，可以先在项目根目录测试数据库连接：

~~~bash
cd /www/wwwroot/img.leomessi.cn
mysql -h 127.0.0.1 -P 3306 -u [项目数据库用户] -p -D [生产数据库名] -e "SELECT 1;"
~~~

执行后输入数据库密码。命令返回 1，说明 MySQL 账号、密码和数据库连接正常；不要把密码直接写在命令参数中。确认连接正常后，再回到 VPS 项目根目录创建 .env。

### 9.2 创建并编辑生产 .env

以下命令全部在项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
test -f .env || cp .env.example .env
chmod 640 .env
nano .env
~~~

在 nano 中填写生产值。保存按 Ctrl+O、回车；退出按 Ctrl+X。

至少确认以下内容：

~~~dotenv
APP_NAME="梅西影像档案库"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://[正式域名]

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=[生产数据库名]
DB_USERNAME=[项目数据库用户]
DB_PASSWORD=[项目数据库密码]

SESSION_DRIVER=redis
SESSION_COOKIE=imgleomessi_session
SESSION_DOMAIN=null
SESSION_PATH=/
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
SESSION_PARTITIONED_COOKIE=false

CACHE_STORE=redis
QUEUE_CONNECTION=redis

REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=[Redis密码或null]
REDIS_PORT=6379

DB_QUEUE_RETRY_AFTER=150
REDIS_QUEUE_RETRY_AFTER=150

LOG_CHANNEL=stack
LOG_STACK=single
LOG_LEVEL=warning
~~~

编辑完成后，在项目根目录检查文件和权限。下面的 grep 不会输出数据库密码、Redis 密码或腾讯云密钥：

~~~bash
cd /www/wwwroot/img.leomessi.cn
test -f .env && echo ".env 已创建"
grep -E '^(APP_ENV|APP_DEBUG|APP_URL|DB_CONNECTION|DB_HOST|DB_PORT|DB_DATABASE|DB_USERNAME|QUEUE_CONNECTION|CACHE_STORE|SESSION_DRIVER|REDIS_HOST|REDIS_PORT)=' .env
chown www:www .env
chmod 640 .env
~~~

### 9.3 生成 APP_KEY

仅当这是全新的生产 .env 且 APP_KEY 为空时，在项目根目录执行一次：

~~~bash
cd /www/wwwroot/img.leomessi.cn
grep '^APP_KEY=' .env
/www/server/php/83/bin/php artisan key:generate --force
~~~

如果已有生产数据或已有有效 APP_KEY，禁止再次执行 key:generate。重新生成会导致历史加密数据和会话无法解密。

腾讯云 COS / 数据万象凭证在部署完成后的生产后台“系统设置 → 存储与处理”中填写和加密保存，不写入本手册、不写入 .env、不提交 Git。

## 10. 初始化生产数据库和 Laravel 缓存

### 10.1 先验证 Laravel 实际读取到的数据库配置

在执行 migrate:status 之前，必须先确认 Laravel 读取的不是默认配置。以下命令全部在项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
pwd
test -f .env && echo ".env 存在"
grep -E '^(DB_CONNECTION|DB_HOST|DB_PORT|DB_DATABASE|DB_USERNAME)=' .env
if grep -q '^DB_PASSWORD=.' .env; then echo "DB_PASSWORD 已填写"; else echo "DB_PASSWORD 为空"; fi
test -f bootstrap/cache/config.php && echo "发现配置缓存：需要清理"
~~~

上面的检查不会打印数据库密码。然后清理可能残留的默认配置缓存：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan optimize:clear
~~~

再让 Laravel 输出实际生效的连接类型、主机、数据库名和用户名。此命令不会输出密码：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php -r 'require "/www/wwwroot/img.leomessi.cn/vendor/autoload.php"; $app=require "/www/wwwroot/img.leomessi.cn/bootstrap/app.php"; $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap(); foreach (["default" => config("database.default"), "host" => config("database.connections.mysql.host"), "database" => config("database.connections.mysql.database"), "username" => config("database.connections.mysql.username")] as $key => $value) echo $key."=".$value.PHP_EOL;'
~~~

预期结果应类似：

~~~text
"mysql"
"127.0.0.1"
"img_leomessi_cn"
"img_leomessi_cn"
~~~

如果仍然显示 root、laravel 或其他默认值，不要继续执行迁移。回到项目根目录编辑 .env：

~~~bash
cd /www/wwwroot/img.leomessi.cn
nano .env
~~~

确认以下五项使用真实生产值，等号两边不要多写空格，方括号不要保留：

~~~dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=img_leomessi_cn
DB_USERNAME=img_leomessi_cn
DB_PASSWORD=这里填写数据库真实密码
~~~

保存后再次清理缓存并验证：

~~~bash
cd /www/wwwroot/img.leomessi.cn
chown www:www .env
chmod 640 .env
/www/server/php/83/bin/php artisan optimize:clear
/www/server/php/83/bin/php -r 'require "/www/wwwroot/img.leomessi.cn/vendor/autoload.php"; $app=require "/www/wwwroot/img.leomessi.cn/bootstrap/app.php"; $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap(); foreach (["default" => config("database.default"), "database" => config("database.connections.mysql.database"), "username" => config("database.connections.mysql.username")] as $key => $value) echo $key."=".$value.PHP_EOL;'
~~~

如果 Laravel 仍然读取旧值，再检查当前 SSH 会话是否设置了会覆盖 .env 的 DB 环境变量：

~~~bash
cd /www/wwwroot/img.leomessi.cn
for key in DB_CONNECTION DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD; do
  if printenv "$key" >/dev/null; then echo "$key 已存在于当前 SSH 环境"; fi
done
~~~

如果发现这些变量来自当前 SSH 会话，先清除它们，再清理 Laravel 配置缓存：

~~~bash
cd /www/wwwroot/img.leomessi.cn
unset DB_CONNECTION DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD
/www/server/php/83/bin/php artisan optimize:clear
~~~

只有 Laravel 实际读取到正确的数据库名和用户名后，才继续执行迁移：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan migrate:status
~~~

### 10.2 执行生产迁移和缓存构建

以下命令全部在项目根目录执行。执行迁移前必须确认生产数据库已创建、.env 连接信息正确，并且已有数据库已完成备份：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan migrate --force
~~~

迁移完成后再次查看状态：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan migrate:status
~~~

然后清理并重建 Laravel 缓存：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan optimize:clear
/www/server/php/83/bin/php artisan filament:upgrade
/www/server/php/83/bin/php artisan filament:cache-components
/www/server/php/83/bin/php artisan config:cache
/www/server/php/83/bin/php artisan route:cache
/www/server/php/83/bin/php artisan view:cache
~~~

上面的 Filament 两条命令必须在 config:cache、route:cache 和 view:cache 之前执行。它们负责后台资产和组件发现；npm ci / npm run build 只负责 Inertia 前台资源，两者用途不同。

不要执行完整 db:seed --force。当前完整 Seeder 会创建开发测试账号。生产环境如需初始化固定分类、赞助方案或勋章，必须逐个审核对应 Seeder 后再单独执行。

如果迁移报错，不要反复执行 migrate --force；先保留错误信息，检查 .env、数据库权限、PHP 扩展和迁移状态。
### 10.3 创建生产管理员账号

生产环境没有默认管理员账号。不要执行完整 DatabaseSeeder，因为它会创建开发测试账号 test@example.com / password。

完成数据库迁移后，在 VPS 项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan app:create-admin
~~~

命令会依次询问：

1. 管理员姓名；
2. 管理员邮箱；
3. 管理员密码；
4. 确认管理员密码。

密码至少 12 个字符。输入密码时终端不会显示字符，这是正常的。密码只会写入数据库哈希，不会写入代码、日志或 Git。创建成功后，用刚才填写的邮箱和密码访问 /admin。

不要把本节输入的真实账号密码记录到部署文档、聊天记录或 Git 仓库。
## 11. 构建前端资源

前端构建也必须在项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
pwd
node -v
npm -v
test -f package-lock.json && echo "package-lock.json 存在"
npm ci
npm run build
~~~

构建完成后验证产物：

~~~bash
cd /www/wwwroot/img.leomessi.cn
test -f public/build/manifest.json && echo "前端构建完成"
find public/build -maxdepth 1 -type f -printf '%f\n' | head
~~~

npm ci 依据 package-lock.json 安装依赖；生产发布不要使用 npm install 随意改锁文件，也不要执行 npm update。

当前项目不要求启用 Inertia SSR。只有明确启用 SSR 后，才在项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
npm run build:ssr
~~~
## 12. 配置宝塔进程守护管理器队列 Worker

项目的图片派生图、OCR、哈希和相似候选等耗时任务必须异步执行，不能依赖用户请求同步完成；智能标签当前已停用。

### 12.1 在项目根目录验证队列环境

~~~bash
cd /www/wwwroot/img.leomessi.cn
redis-cli ping
/www/server/php/83/bin/php -m | grep -i '^redis$'
/www/server/php/83/bin/php -r 'var_dump(function_exists("imagecreatefromstring")); var_dump(function_exists("imagewebp"));'
/www/server/php/83/bin/php artisan queue:failed
~~~

预期结果是 redis-cli 返回 PONG、PHP 模块包含 redis，queue:failed 能够正常执行。

php -m 显示 pcntl 只是扩展已加载，不代表 pcntl_signal() 一定可用。继续检查 CLI 函数：

~~~bash
/www/server/php/83/bin/php -r 'var_dump(extension_loaded("pcntl")); var_dump(function_exists("pcntl_signal")); echo "disable_functions=", ini_get("disable_functions"), PHP_EOL;'
/www/server/php/83/bin/php --ini
~~~

如果 extension_loaded("pcntl") 为 true，但 function_exists("pcntl_signal") 为 false，说明 pcntl 函数被 /www/server/php/83/etc/php-cli.ini 的 disable_functions 禁用了。只修改 CLI 配置，不修改 PHP-FPM 配置，不影响其他网站的 Web 请求。

先备份并移除队列 Worker 所需的禁用项：

~~~bash
cd /www/wwwroot/img.leomessi.cn
cp -n /www/server/php/83/etc/php-cli.ini /www/server/php/83/etc/php-cli.ini.bak.before-queue-pcntl
sed -i \
  -e 's/pcntl_alarm,//g' \
  -e 's/pcntl_signal_dispatch,//g' \
  -e 's/pcntl_signal,//g' \
  /www/server/php/83/etc/php-cli.ini
~~~

cp -n 出现 non-portable warning 只是备份命令的兼容性提示，不是失败。修改后验证：

~~~bash
/www/server/php/83/bin/php -r 'foreach (["pcntl_signal","pcntl_alarm","pcntl_signal_dispatch","pcntl_async_signals"] as $f) printf("%s: %s\n", $f, function_exists($f) ? "可用" : "不可用");'
~~~

四个函数都应显示“可用”。不要因为 pcntl 已加载就跳过函数检查。

### 12.2 在宝塔进程守护管理器中创建 Worker

下面这一步在宝塔面板图形界面中完成，不是在 SSH 当前目录中执行：

1. 打开宝塔“进程守护管理器”。
2. 新增 Laravel Worker，名称填写 imgleomessi-worker。
3. 工作目录填写 /www/wwwroot/img.leomessi.cn。
4. 运行用户填写 www。
5. 命令填写以下完整内容，PHP 路径以 VPS 实测为准。必须使用以 / 开头的绝对路径：

如果日志出现 supervisor: couldn't exec www/server/php/83/bin/php: ENOENT，说明 PHP 路径缺少开头的 /，Supervisor 在 Laravel 启动前就已经找不到可执行文件。不要使用相对路径，也不要在命令中添加 cd、nohup 或末尾的 &。

~~~ini
[program:imgleomessi-worker]
command=/www/server/php/83/bin/php /www/wwwroot/img.leomessi.cn/artisan queue:work redis --queue=high,default,low --sleep=3 --tries=3 --timeout=120 --max-time=3600
directory=/www/wwwroot/img.leomessi.cn
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www
numprocs=1
redirect_stderr=true
stdout_logfile=/www/wwwlogs/imgleomessi-worker.log
stopwaitsecs=360
~~~

6. 保存配置并启动。
7. 确认状态显示“运行中”。
8. 查看日志，确认没有持续报错。

不要执行 apt install supervisor，不要以系统 supervisorctl 作为本项目管理入口。本 VPS 使用宝塔已安装的基于 Supervisor 的进程守护管理器。

### 12.3 Worker 启动后的验证

首次配置 Worker 时，不要直接依赖宝塔后台判断。先回到 SSH，在项目根目录前台验证：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan queue:work redis --queue=high,default,low --sleep=3 --tries=3 --timeout=120 --max-time=3600
~~~

命令保持运行且没有报错，说明 Worker 可以启动；按 Ctrl+C 停止是正常操作，然后再交给宝塔进程守护管理器启动。

回到 SSH 后，以下命令在项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan queue:restart
/www/server/php/83/bin/php artisan queue:failed
test -f /www/wwwlogs/imgleomessi-worker.log && tail -n 100 /www/wwwlogs/imgleomessi-worker.log
~~~

发布新代码后，先在项目根目录执行 queue:restart，再在宝塔进程守护管理器中重启 imgleomessi-worker。

只有确认失败原因并准备重新处理时，才在项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan queue:retry all
~~~

不要把 queue:retry all 当作日常部署命令。

队列参数约束：

- Worker timeout=120。
- Redis retry_after=150。
- timeout 必须小于 retry_after。
- 初次上线使用 numprocs=1，观察 CPU、内存和失败任务后再扩容。

## 13. 配置 Laravel 定时任务

### 13.1 宝塔计划任务配置

下面这一步在宝塔“计划任务”图形界面中完成，不是在 SSH 当前目录中执行：

1. 新增 Shell 任务。
2. 周期选择每分钟。
3. 脚本内容填写：

~~~bash
cd /www/wwwroot/img.leomessi.cn && /www/server/php/83/bin/php artisan schedule:run >> /dev/null 2>&1
~~~

不要直接编辑宝塔生成的系统 crontab。

### 13.2 手动验证调度命令

需要手动测试时，在项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan schedule:run
~~~

没有输出不一定代表失败；同时检查 Laravel 日志和宝塔计划任务执行记录。
## 14. 配置腾讯云 COS / 数据万象

部署完成、数据库迁移完成并能登录生产后台后，在网页中完成以下配置；这一步不需要在 SSH 项目目录执行命令：

1. 进入生产网站后台“系统设置 → 存储与处理”。
2. 存储方式选择“腾讯云 COS”。
3. 填写 SecretId、SecretKey、地域和存储桶。
4. 开启数据万象处理开关。
5. 如已配置 CDN，填写展示图/CDN 域名。
6. 保存配置。
7. 使用“检测 COS / 数据万象”或“上线前检查”。
8. 验证图片时，必须选择已经存在于当前 COS 存储桶中的业务原图，不能选择只存在于本地的历史图片。

检测范围包括 COS 临时写入、读取、删除，代表性原图是否存在，展示图和缩略图对象是否存在，数据万象标签接口是否可用，以及 CDN 地址格式是否正确。

本检查不会自动迁移本地历史图片，也不会删除 COS 文件或切换生产流量。生产环境图片存储切换、历史图片迁移和 CDN 防盗链必须分别确认。
## 15. 上线前检查清单

### 15.1 命令行统一入口

下面的命令全部在 Laravel 项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
pwd
test -f artisan && echo "Laravel 项目根目录正确"
test -f .env && echo ".env 存在"
test -f vendor/autoload.php && echo "Composer 依赖存在"
test -f public/build/manifest.json && echo "前端构建产物存在"
/www/server/php/83/bin/php -v
/www/server/php/83/bin/php artisan about
/www/server/php/83/bin/php artisan migrate:status
redis-cli ping
/www/server/php/83/bin/php artisan queue:failed
~~~

如果 pwd 不是 /www/wwwroot/img.leomessi.cn，先执行 cd /www/wwwroot/img.leomessi.cn，不要在 /root、/www/wwwroot 或 public 目录执行 Artisan、Composer、npm 和 Git 项目命令。

### 15.2 应用和后台

- APP_ENV=production。
- APP_DEBUG=false。
- APP_KEY 已配置且不再重复生成。
- 不得使用测试账号；只有生产数据库没有可用管理员时，才执行 app:create-admin 创建独立生产管理员。
- 生产环境可登录 /admin。
- 账号双因素认证功能已实现；管理员强制 2FA 尚未开发，不作为当前部署阻塞项。
- 后台生产访问策略已通过验证。

### 15.3 Web 和 PHP

- Nginx 根目录是 /www/wwwroot/img.leomessi.cn/public。
- HTTPS 正常，HTTP 自动跳转 HTTPS。
- PHP-FPM 使用 PHP 8.3。
- PHP CLI 与宝塔进程守护管理器 Worker 使用同一套 PHP 8.3。
- PHP 扩展完整；若生产选择 local 存储，PHP CLI 必须可用 GD 和 WebP（`imagecreatefromstring`、`imagewebp`）。
- 上传限制满足实际批量上传需求。
- storage 和 bootstrap/cache 可由 www 写入。

### 15.4 数据库、缓存和队列

- MySQL 使用独立数据库用户。
- Redis 返回 PONG。
- CACHE_STORE=redis。
- SESSION_DRIVER=redis。
- QUEUE_CONNECTION=redis。
- 宝塔进程守护管理器 Worker 状态为运行中。
- Worker 日志没有持续报错。
- queue:failed 无异常积压。

### 15.5 图片链路

- 后台存储模式已选择 COS。
- COS / 数据万象检测通过。
- 上传一张测试图片后，原图写入 COS。
- 展示图和缩略图生成成功。
- SHA-256、按需 OCR 和相似候选任务状态符合预期；智能标签不再作为当前生产任务。
- 发布图片后首页、图库列表和详情页可见。
- 未发布图片不会出现在前台。
- 当前没有误迁移或误删除本地历史图片。
### 15.6 已部署 VPS 的生产确认教程

### 15.6 执行分类

| 类型 | 本次如何处理 |
|---|---|
| 必须确认一次 | 生产配置、备份、Worker/计划任务状态、当前存储模式、日志和回滚资料。它们不一定需要重新上传图片。 |
| 仅在发生变更时执行 | 数据库迁移、前端构建、缓存重建、COS/CDN 切换、历史图片迁移。没有对应变更时不要重复执行高风险命令。 |
| 已由你验证、可以记录后跳过 | 页面访问、上传、新建相册、图片处理和发布流程。只有代码、环境、Worker 或存储发生变化时才重新验证。 |

每个阶段都记录“通过 / 失败 / 未执行 / 已由用户验证”。命令输出中禁止打印 APP_KEY、数据库密码、Redis 密码、COS SecretKey、完整 Cookie 或完整用户邮箱名单。


本节适用于“网站已经可以访问，并且已经人工验证过上传、新建相册”的生产环境。请按下方执行分类处理：基础页面、上传、图片处理和发布已经验证的内容可以登记后跳过；配置、备份、Worker 和存储状态需要确认一次；迁移、构建、缓存和 COS/CDN 只在发生对应变更时执行。

每个阶段都要记录结果。命令输出中禁止打印 `APP_KEY`、数据库密码、Redis 密码、COS SecretKey、完整 Cookie 或完整用户邮箱名单。

#### 15.6.1 阶段 A：建立本次验收记录

先登录 VPS，确认进入项目根目录。不要在 `/root`、`/www/wwwroot` 或 `public` 目录直接执行项目命令。

~~~bash
cd /www/wwwroot/img.leomessi.cn
umask 022
CHECK_TIME="$(date +%Y%m%d-%H%M%S)"
BACKUP_DIR="/www/wwwroot/img.leomessi.cn/.deploy-backups/$CHECK_TIME"
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"
pwd
git status --short
git log -1 --oneline
test -f artisan && echo "artisan 存在"
test -f .env && echo ".env 存在"
test -f vendor/autoload.php && echo "Composer 依赖存在"
test -f public/build/manifest.json && echo "前端构建产物存在"
~~~

预期结果：`pwd` 是 `/www/wwwroot/img.leomessi.cn`；`git log` 显示本次准备上线的提交；项目文件、依赖和前端构建产物都存在。若 `git status --short` 显示受 Git 跟踪的生产手工修改，先停止，不要使用 `git reset --hard` 覆盖。

当前备份方案会让 `?? .deploy-backups/` 出现在未跟踪列表，这是预期结果，不要执行 `git add` 或 `git clean -fd`。现有 `?? .well-known/` 是 SSL 文件，应保留；`public/.user.ini` 和 `package-lock.json.bak.before-official-registry` 需要保留并单独核对，不能在未确认用途前删除。只有受 Git 跟踪文件出现 `M`、`D`，或出现无法解释的其他未跟踪业务文件时，才停止发布并反馈。

#### 15.6.2 阶段 B：确认生产配置，不泄露密钥

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan about --only=Environment
/www/server/php/83/bin/php artisan config:show session | grep -E 'driver|cookie|domain|secure|http_only|same_site'
grep -E '^(APP_ENV|APP_DEBUG|APP_URL|SESSION_DRIVER|SESSION_COOKIE|SESSION_DOMAIN|SESSION_SECURE_COOKIE|SESSION_HTTP_ONLY|SESSION_SAME_SITE|QUEUE_CONNECTION|CACHE_STORE|FILESYSTEM_DISK|DB_CONNECTION|DB_HOST|DB_PORT|DB_DATABASE|DB_USERNAME|REDIS_HOST|REDIS_PORT)=' .env
~~~

生产单域名建议至少满足：

- `APP_ENV=production`。
- `APP_DEBUG=false`。
- `APP_URL` 是正式 HTTPS 地址。
- `SESSION_DRIVER=redis`。
- `SESSION_COOKIE=imgleomessi_session`。
- `SESSION_SECURE_COOKIE=true`。
- `QUEUE_CONNECTION=redis`。
- `CACHE_STORE=redis`。
- `FILESYSTEM_DISK` 与后台实际选择的存储模式一致。

如果发现旧的 `-session` Cookie，先清除浏览器本站 Cookie，再用无痕窗口验证；不要重复创建管理员，也不要重新生成 APP_KEY。

#### 15.6.3 阶段 C：先做生产备份，再做任何迁移或配置切换

数据库备份优先使用宝塔数据库备份功能；同时建议在 SSH 中生成一份独立备份。本文档统一将 SSH 备份保存到项目根目录的 .deploy-backups 时间戳子目录中。该目录不属于 public，不应提交到 Git 或提供 Web 下载。数据库密码必须在交互提示中输入，不要写在命令参数、脚本或聊天记录中。

下面这段命令可以单独执行，不依赖阶段 A 中已经存在的 BACKUP_DIR 变量：

~~~bash
cd /www/wwwroot/img.leomessi.cn
umask 022
CHECK_TIME="$(date +%Y%m%d-%H%M%S)"
BACKUP_DIR="/www/wwwroot/img.leomessi.cn/.deploy-backups/$CHECK_TIME"
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"
echo "数据库备份路径：$BACKUP_DIR/database.sql"

mysqldump --single-transaction --routines --triggers --no-tablespaces -h 127.0.0.1 -u [生产数据库用户] -p [生产数据库名] > "$BACKUP_DIR/database.sql"
chmod 600 "$BACKUP_DIR/database.sql"
tar -czf "$BACKUP_DIR/storage-app.tar.gz" storage/app
cp .env "$BACKUP_DIR/.env"
chmod 600 "$BACKUP_DIR/.env"
test -s "$BACKUP_DIR/.env" && echo ".env 备份文件非空"
ls -lha "$BACKUP_DIR"
~~~

如果执行 mysqldump 时出现 PROCESS privilege 或 when trying to dump tablespaces，说明数据库用户没有读取 tablespace 元数据的权限。这与备份文件保存目录无关；不要给业务数据库用户授予 PROCESS 权限，保留上面的 --no-tablespaces 参数后重新执行。

项目根目录备份说明：当前 SSH 提示符显示为 root，通常可以在项目根目录创建 .deploy-backups；如果 mkdir 报权限错误，先执行 id 和 ls -ld /www/wwwroot/img.leomessi.cn 检查，不要把项目目录改成 777。备份目录会显示为 Git 未跟踪文件，不要执行 git add，也不要把备份提交到仓库。

重新执行后检查：

~~~bash
test -s "$BACKUP_DIR/database.sql" && echo "数据库备份文件非空"
ls -lh "$BACKUP_DIR/database.sql"
~~~

如果之前的 mysqldump 失败过，使用修正后的命令重新执行即可；重定向会覆盖同一路径下的失败残留文件。

.env 备份包含敏感配置，只允许 root 访问。确认备份文件非空后，再进行迁移、缓存重建、COS 切换或历史图片处理。

#### 15.6.4 阶段 D：确认迁移、缓存和前端构建（先检查，按条件执行）

先执行不改变数据的检查：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan migrate:status
git status --short
git log -1 --oneline
~~~

说明：git status --short 才是判断当前生产工作区是否有未提交修改的检查。git diff --name-only HEAD~1 HEAD 只比较最近两个提交的文件差异，属于可选的提交审阅命令，不是生产验收必做命令。

如果生产已经是目标提交、所有迁移均为 Ran，且本次没有新增 migration、PHP、配置或前端文件变化：

- 不需要重新执行 migrate --force。
- 不需要重新执行 npm ci 或 npm run build。
- 不需要为了“测试”反复清理生产缓存。
- 将本阶段记录为“已检查，无需变更”。

只有以下情况才执行对应命令：

1. 新增 migration：先完成阶段 C 备份，再执行 php artisan migrate --force，迁移失败立即停止。
2. 修改 PHP 代码、.env 或配置：执行 optimize:clear、配置/路由/视图缓存，并执行 queue:restart。
3. 修改 `package.json` 或 `package-lock.json`：先执行 `npm ci`；仅修改 `resources/js`、`resources/css` 或 `vite.config.ts`：复用现有依赖，只执行 `npm run build`。
4. 迁移失败时保留错误信息，不要反复执行迁移，也不要删除生产数据库。

生产环境不要执行 composer update。
#### 15.6.5 阶段 E：检查 Nginx、HTTPS、Filament 和 Livewire 资源

~~~bash
SITE_URL="https://img.leomessi.cn"
curl -skI "$SITE_URL/"
curl -skI "$SITE_URL/photos"
curl -skI "$SITE_URL/albums"
curl -skI "$SITE_URL/admin/login"
curl -skD - -o /dev/null "$SITE_URL/admin/login" | grep -iE '^(HTTP/|set-cookie:|location:)'
~~~

预期结果：正式域名返回 Laravel 页面或正常重定向，不返回 Nginx 默认 404；HTTP 应跳转 HTTPS；后台登录页应下发名称为 `imgleomessi_session` 的 Cookie。

如果后台登录后白屏，依次确认：

1. 宝塔运行目录是 `/www/wwwroot/img.leomessi.cn/public`。
2. `public/css/filament/filament/app.css` 和 `public/js/filament/filament/app.js` 存在。
3. Nginx 伪静态已包含 Laravel `try_files`，并将带哈希的 `/livewire-*` 资源交给 Laravel。
4. 浏览器 Network 中 Filament CSS、JS 和 Livewire JS 都返回 200。
5. `storage/logs/laravel.log` 没有对应异常。

#### 15.6.6 阶段 F：确认当前版本已开发的后台功能（只测试已开发范围）

本阶段当前只确认已经存在的后台能力，不测试规划中的管理员权限系统。

当前版本需要确认：

1. 使用现有生产管理员访问 /admin/login，确认后台登录正常。
2. 在用户管理中确认管理员可以封禁普通用户，并能执行解封；不要封禁当前唯一生产管理员账号。
3. 使用普通用户访问 /admin，确认普通用户不能进入后台。这是后台入口保护检查，不代表项目已经有完整的管理员权限矩阵。

已有管理员账号时，不要重复执行 app:create-admin。只有生产数据库确认没有任何可用管理员时，才单独执行创建管理员命令；本次生产验收不需要为了测试重复创建账号。

本阶段明确不测试：

- admin 与 editor 的资源级权限差异。
- editor 不能访问某个具体后台资源的限制。
- 后台角色创建、角色编辑和权限分配界面。
- 管理员强制双因素认证、管理员 2FA 策略和后台权限审计。
- 系统设置、支付、用户角色变更等尚未开发的管理员专属权限。

说明：项目中存在通用账号安全验证代码，但它不等于管理员权限系统，也不作为本阶段后台权限验收内容。以上未开发内容统一归入后续开发规划，开发完成后再补充专门的生产测试步骤。

#### 15.6.7 阶段 G：确认队列 Worker、失败恢复和计划任务

在宝塔“进程守护管理器”中确认 Worker 使用绝对路径：

- PHP：`/www/server/php/83/bin/php`。
- Artisan：`/www/wwwroot/img.leomessi.cn/artisan`。
- 工作目录：`/www/wwwroot/img.leomessi.cn`。
- 命令：`queue:work redis --sleep=3 --tries=3 --timeout=120`。
- Worker 用户与项目文件权限一致。
- 服务设置为开机启动和异常自动拉起。

发布 PHP 代码、修改 `.env` 或重建配置缓存后执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan queue:restart
/www/server/php/83/bin/php artisan queue:failed
~~~

然后在宝塔中重启 Worker，并观察 Worker 日志至少几分钟。计划任务只执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn && /www/server/php/83/bin/php artisan schedule:run >> /dev/null 2>&1
~~~

计划任务不能代替常驻 Worker。你已经验证上传后图片可以处理和发布，因此只有 Worker 异常、配置刚改过或需要专项验证时，才用一张测试图片验证：上传后出现 `metadata`、`hash` 和派生图任务；Worker 消费后变为 `done`；失败任务能在后台重新入队；没有展示图或缩略图时图片不能发布。

#### 15.6.8 阶段 H：确认图片存储和 COS/CDN 边界（先识别，按当前模式执行）

先在后台“系统设置 → 存储与处理”记录当前模式：local 或 cos。你已经验证图片可以上传和读取时，不需要为了本阶段重复上传；只有修改存储、数据万象、CDN 或防盗链配置时才重新上传测试。

如果使用 local：

~~~bash
/www/server/php/83/bin/php -m | grep -i '^gd$'
/www/server/php/83/bin/php -r 'echo function_exists("imagecreatefromstring") ? "GD读取可用\n" : "GD读取不可用\n"; echo function_exists("imagewebp") ? "WebP可用\n" : "WebP不可用\n";'
~~~

如果使用 COS：

1. 在后台填写凭证，凭证只保存到后台加密配置，不写入 Git 或聊天记录。
2. 选择当前 COS 存储桶中已经存在的业务原图。
3. 执行“检测 COS / 数据万象”和“上线前检查”。
4. 上传一张测试图片，确认原图、展示图、缩略图对象都存在。
5. 确认前台使用 CDN/展示域名，不暴露原图 Key。

COS/CDN 防盗链应在腾讯云控制台单独配置：只允许正式站点域名和实际需要的来源，确认空 Referer 策略后再保存；不要在没有测试展示图、缩略图和分享场景的情况下直接禁止所有 Referer。

历史本地图片迁移属于高风险操作。当前项目没有允许直接覆盖生产数据的“一键迁移”命令，禁止在 VPS 上临时写脚本批量改 `original_key`、`display_key` 或 `thumbnail_key`。应先完成小批量迁移方案、失败重试、数据库备份、对象数量核对和回滚演练，再单独确认全量迁移。

#### 15.6.9 阶段 I：生产业务验收矩阵

本阶段生产验收已完成。后续使用生产管理员和一个普通测试账号，逐项完成以下验收；每一步记录“通过 / 失败 / 未执行”：

1. 游客访问首页、图库、搜索、相册、专题、图片详情、时间线和公开说明页。
2. 管理员上传一张图片，确认原图写入当前存储。
3. 等待 Worker 完成 metadata、hash、展示图和缩略图处理。
4. 选择三个必选主分类，发布图片，确认首页、图库、搜索和详情页可见。
5. 上传一张草稿图片，确认未发布前游客不可见。
6. 新建草稿相册，加入已发布图片后再发布，确认相册列表和详情页可见。
7. 确认隐藏相册、归档图片、受限图片和请求下架图片不出现在公开页面。
8. 用普通用户验证收藏、点赞、评论、举报和通知边界。
9. 用普通用户验证不能进入后台；不要测试尚未开发的细粒度管理员资源权限。
10. 验证 `/sitemap.xml`、`/robots.txt`、登录、退出登录和旧 `/dashboard` 兼容跳转。
11. 访问 `/timeline`，分别点击一个已有年份和一个已有月份；确认 `/timeline/{year}`、`/timeline/{year}/{month}` 返回 200，年份页的图片、月份、相册和标签筛选都能加载。若出现 500，立即查看 `storage/logs/laravel.log`，不要反复刷新覆盖异常现场。

每一步都记录“通过 / 失败 / 未执行”和对应 URL、时间、截图或日志位置。

#### 15.6.10 阶段 J：备份恢复、监控和回滚演练

备份不能只确认“文件存在”，必须在独立位置验证可恢复：

- 将数据库备份恢复到独立测试数据库，不覆盖生产库。
- 从图片目录或 COS 备份中恢复一张测试图片，确认对象可读取。
- 保存当前提交号、`.env` 备份位置、数据库备份位置、Worker 配置和宝塔站点配置截图。
- 记录 Laravel 日志、Nginx 日志、PHP-FPM 日志和 Worker 日志的路径及保留周期。
- 配置磁盘空间、数据库、Redis、Worker 失败任务和 5xx 错误告警。
- 至少演练一次“停止上传 → 停止 Worker → 恢复上一版本 → 清缓存 → 重启 PHP-FPM/Worker → 验证首页和已有图片”的回滚流程。

没有独立恢复验证前，不要宣称生产备份已经完成；不要直接在生产库执行恢复测试。

#### 15.6.11 阶段 K：完成确认后的正式运行

只有以下条件全部满足，才可以认为生产环境完成本轮收口：

- 正式 HTTPS、Cookie、登录和后台权限通过。
- Worker 和计划任务连续运行且无异常积压。
- 上传、派生图、发布、前台展示闭环通过。
- 数据库和图片备份可以在独立位置恢复。
- COS/CDN 权限和防盗链策略已确认，或已明确暂时使用 local 并接受其风险。
- 回滚步骤已经实际演练。
- 生产验收记录已经保存。

如有任一步失败，保留失败现场，不要清空日志、删除失败任务或反复重试覆盖证据。

#### 15.6.12 问题反馈格式

反馈问题时请尽量一次提供以下信息，不要发送密钥、密码或完整 Cookie：

~~~text
发生阶段：A-K 中的阶段编号
发生时间：YYYY-MM-DD HH:mm（时区）
操作入口：例如 /admin/photos 或 /photos/xxx
预期结果：
实际结果：
HTTP 状态码：
是否可复现：是 / 否，复现次数
Laravel 日志最后相关错误：仅提供错误类型、时间和脱敏后的消息
Worker 状态：运行中 / 已退出 / 不确定
本次部署提交号：
是否已停止继续操作：是 / 否
~~~

如果涉及数据库迁移、批量图片、支付、权限、COS 删除或回滚，请先停止操作并反馈，不要自行扩大处理范围。

## 16. 正式发布顺序

下面是一份从已经拉取代码的 VPS 继续执行的顺序。除宝塔面板操作外，命令全部在 /www/wwwroot/img.leomessi.cn 执行：

1. 在宝塔面板创建生产数据库和独立数据库用户。
2. 在项目根目录创建并填写 .env。
3. 在项目根目录确认 APP_KEY，仅首次初始化时生成。
4. 在项目根目录安装 Composer 依赖。
5. 在项目根目录执行数据库迁移。
6. 如果首次部署或本次发布包含前端代码变化，按第 11 节在项目根目录执行 npm ci 和 npm run build；不需要执行两遍。
7. 在项目根目录重建 Laravel 缓存。
8. 在宝塔网站设置中把运行目录设置为 /www/wwwroot/img.leomessi.cn/public。
9. 在宝塔进程守护管理器中创建并启动 Worker。
10. 在宝塔计划任务中配置每分钟 schedule:run。
11. 登录生产后台，配置 COS / 数据万象并执行检测。
12. 完成命令行和网页验收后，再开放正式流量。

### 16.1 后续版本从 GitHub 发布到 VPS

适用场景：本地已经完成 Bug 修复或功能开发，代码已经提交并推送到 GitHub 的 main 分支；生产环境只负责拉取已确认的代码，不在 VPS 直接修改业务代码。

所有 SSH 命令都在 VPS 项目根目录执行。每次重新登录 SSH 后先执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
pwd
git status --short
~~~

如果 git status --short 显示生产环境手工修改过受 Git 跟踪的代码，先停止发布并备份差异；不要使用 git reset --hard 覆盖它们。well-known 等未跟踪的 SSL 文件只要不与仓库文件冲突，可以保留。

拉取 GitHub 最新 main：

~~~bash
cd /www/wwwroot/img.leomessi.cn
export GIT_SSH_COMMAND='ssh -o IdentitiesOnly=yes -i /root/.ssh/imgleomessi_vps_deploy'
git fetch origin main
git checkout main
git pull --ff-only origin main
git log -1 --oneline
~~~

命令含义：

- git fetch origin main：只从 GitHub 获取 main 的最新提交，不修改当前网站文件；
- git checkout main：确认当前部署分支是 main；
- git pull --ff-only origin main：只允许无分叉的快进更新，不会自动制造合并提交；
- git log -1 --oneline：确认 VPS 当前实际使用的提交号。

按变更类型处理 PHP 依赖和 Filament 后台资产：

当前最新的 `ee724f4` 收藏/点赞会话修复没有修改 `composer.json`、`composer.lock`、`package.json`、`package-lock.json` 或数据库迁移，因此不需要重新安装 Composer/NPM 依赖，不需要执行 `migrate --force`，也不需要执行 `filament:upgrade`。已有生产依赖直接复用；本次因为修改了 `resources/js`，只需要执行一次 `npm run build`，随后清理 Laravel 缓存并重启 PHP-FPM/队列 Worker。

只有提交确实修改了 Composer 依赖或 Filament 依赖版本时，才执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
composer install --no-dev --prefer-dist --optimize-autoloader
/www/server/php/83/bin/php artisan filament:upgrade
/www/server/php/83/bin/php artisan filament:cache-components
~~~

composer install 按 composer.lock 安装生产依赖；不要执行 composer update。filament:upgrade 重新发布后台 CSS/JavaScript 并清理 Filament 资产相关缓存；filament:cache-components 重新发现后台资源、页面和 Livewire 组件。

如果本次发布修改了 `resources/js`、`resources/css` 或 `vite.config.ts`，但没有修改前端依赖文件，只执行前端构建：

~~~bash
cd /www/wwwroot/img.leomessi.cn
npm run build
test -f public/build/manifest.json && echo "Inertia 前端构建完成"
~~~

只有 `package.json` 或 `package-lock.json` 发生变化时，才先执行 `npm ci`，再执行上面的 `npm run build`。

发布后必须用普通用户在 /photos/{uuid} 实测收藏和点赞：确认 POST 请求成功、页面仍停留在图片详情、控制台没有 419；游客点击时应进入登录边界。若生产仍运行旧提交，先用 git log -1 --oneline 确认没有发布 ee724f4，不要只清浏览器缓存判断修复是否生效。

执行数据库迁移和应用缓存刷新：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan migrate --force
/www/server/php/83/bin/php artisan optimize:clear
/www/server/php/83/bin/php artisan filament:cache-components
/www/server/php/83/bin/php artisan config:cache
/www/server/php/83/bin/php artisan route:cache
/www/server/php/83/bin/php artisan view:cache
~~~

migrate --force 只执行尚未执行的迁移；optimize:clear 清除旧配置、路由、视图和框架缓存；后三条 cache 命令重新生成生产缓存。Filament 两条命令要在 config:cache、route:cache 和 view:cache 之前执行。

发布完成后重启 PHP-FPM、队列 Worker 和队列状态：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan queue:restart
/www/server/php/83/bin/php artisan queue:failed
git status --short
~~~

然后在宝塔面板中：

1. 重启本项目使用的 PHP 8.3 PHP-FPM；
2. 在“进程守护管理器”中重启本项目 Worker；
3. 确认 Worker 日志没有启动错误；
4. 浏览器使用 Ctrl+F5 后检查首页、登录、/admin、/admin/photos 和系统设置；
5. 如果登录状态异常，先按“后台登录循环”章节检查会话，不要重复创建管理员。

### 16.2 本次分类字典的增量同步

本次只新增或补齐 `categories` 数据，没有新增数据库表结构，因此不需要为分类清单单独创建 migration。代码拉取完成后，在 VPS 项目根目录执行定向、幂等 Seeder：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan db:seed --class=GalleryTaxonomySeeder --force
/www/server/php/83/bin/php artisan optimize:clear
~~~

该命令只同步 8 个默认主分类及其子分类，并保留已有图片/相册分类关系；不要在生产执行完整 `php artisan db:seed --force`。本次分类数据本身不需要重启 Worker；如果同时发布了 PHP 代码，则仍按上面的发布流程执行 `queue:restart` 并重启宝塔 Worker。

生产发布禁止执行：

~~~bash
git reset --hard
git clean -fd
composer update
php artisan db:seed --force
php artisan key:generate --force
~~~

前两条可能删除生产文件，composer update 会改变锁定依赖，完整 Seeder 会创建开发测试数据，重新生成 APP_KEY 会使现有会话和加密数据失效。
## 17. 回滚方案

如果新版本出现严重错误：

1. 停止新增上传和发布操作。
2. 保留错误日志、Worker 日志和当前版本信息。
3. 在宝塔面板进入维护状态或暂时限制站点访问。
4. 停止宝塔进程守护管理器中的当前 Worker。
5. 恢复上一份代码、.env 和 public/build。
6. 在项目根目录重建缓存：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan optimize:clear
/www/server/php/83/bin/php artisan config:cache
/www/server/php/83/bin/php artisan route:cache
/www/server/php/83/bin/php artisan view:cache
~~~

7. 在宝塔面板重启 PHP-FPM 和 Worker。
8. 在项目根目录检查首页、登录、后台和已有图片。
9. 只有确认数据库迁移导致不可逆问题时，才根据备份恢复数据库。

不要重新生成 APP_KEY，不要直接删除生产数据库，不要使用 git reset --hard 覆盖未备份的生产文件。
## 18. 常见故障排查

### 首页 500

以下命令在项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan optimize:clear
tail -n 200 storage/logs/laravel.log
~~~

检查 PHP 版本、扩展、.env、数据库连接和文件权限。

### 年份时间线页面 500，日志提示 `Unknown column 'type' in 'field list'`

该错误表示代码仍在读取旧版 `tags.type` 字段，而生产迁移 `2026_09_09_000002_flatten_photo_sources_tags_and_remove_opponents` 已经删除了这个字段。典型错误 SQL 是：

~~~text
select `id`, `name`, `type` from `tags` order by `type` asc, `sort_order` asc, `id` asc
~~~

修复代码部署后，在项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
git pull --ff-only origin main
/www/server/php/83/bin/php artisan optimize:clear
/www/server/php/83/bin/php artisan config:cache
/www/server/php/83/bin/php artisan route:cache
/www/server/php/83/bin/php artisan view:cache
/www/server/php/83/bin/php artisan queue:restart
SITE_URL="https://img.leomessi.cn"
curl -sk -o /dev/null -w 'HTTP %{http_code}\n' "$SITE_URL/timeline/2026"
~~~

预期结果是 `HTTP 200`。随后在浏览器重新打开时间线年份页，并点击标签筛选，确认页面和筛选项正常。不要通过重新添加 `tags.type` 字段来绕过问题，因为该字段已经被正式迁移移除，代码应与当前数据库结构保持一致。

如仍返回 500，只提供最近一次异常的类型、消息和 `app/` 代码路径，不要提供 Cookie、密码或完整 `.env`：

~~~bash
cd /www/wwwroot/img.leomessi.cn
grep -nE 'production.ERROR|ERROR|QueryException|TypeError|Exception' storage/logs/laravel.log | tail -n 20
~~~

### 后台登录失败或无权限

先在项目根目录确认环境：

~~~bash
cd /www/wwwroot/img.leomessi.cn
grep -E '^(APP_ENV|APP_DEBUG|APP_URL)=' .env
/www/server/php/83/bin/php artisan optimize:clear
~~~

然后检查生产后台访问策略、管理员账号状态、APP_ENV 和 Filament 面板授权逻辑。不要使用 test@example.com 或开发环境账号。

### 队列不处理

以下命令在项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
redis-cli ping
/www/server/php/83/bin/php artisan queue:failed
tail -n 200 /www/wwwlogs/imgleomessi-worker.log
~~~

同时在宝塔进程守护管理器中查看 Worker 状态和日志。重点检查 PHP CLI 的绝对路径、pcntl 函数是否被 disable_functions 禁用、Redis PHP 扩展、运行用户、项目目录权限和 QUEUE_CONNECTION。如果出现 child process was not spawned，先检查命令第一个路径是否为 /www/server/php/83/bin/php。

### 数据库连接或迁移失败

以下命令在项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
grep -E '^(DB_CONNECTION|DB_HOST|DB_PORT|DB_DATABASE|DB_USERNAME)=' .env
/www/server/php/83/bin/php artisan migrate:status
~~~

不要在命令行参数中直接写数据库密码。检查宝塔数据库用户名权限、数据库名称、MySQL 是否运行和 .env 是否保存成功。

### 后台登录循环：输入账号密码后又回到登录页

如果新浏览器输入正确账号密码后页面刷新并再次显示登录页，说明登录后的 Laravel session cookie 没有被下一次请求带回，优先检查生产 .env 的会话配置，而不是重新创建管理员账号。

先在项目根目录查看 Laravel 实际读取的会话配置。不要使用 Tinker：如果 PHP CLI 的 disable_functions 包含 shell_exec，Tinker 依赖的 PsySH 会直接报错；这不代表网站运行失败，也不需要为了 Tinker 恢复 shell_exec。

以下命令不依赖 Tinker，也不会打印 APP_KEY、数据库密码或 Redis 密码：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan about --only=Environment
/www/server/php/83/bin/php artisan config:show session
grep -E '^(APP_URL|SESSION_DRIVER|SESSION_COOKIE|SESSION_DOMAIN|SESSION_PATH|SESSION_SECURE_COOKIE|SESSION_HTTP_ONLY|SESSION_SAME_SITE|SESSION_PARTITIONED_COOKIE|REDIS_HOST|REDIS_PORT)=' .env
awk -F= '/^APP_KEY=/{print "APP_KEY_length=" length($2)}' .env
~~~

生产单域名建议在 .env 中明确使用以下配置。域名必须替换成实际访问后台的正式 HTTPS 域名：

~~~dotenv
APP_URL=https://img.leomessi.cn

SESSION_DRIVER=redis
SESSION_COOKIE=imgleomessi_session
SESSION_DOMAIN=null
SESSION_PATH=/
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
SESSION_PARTITIONED_COOKIE=false
~~~

修改 .env 后，在项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
chown www:www .env
chmod 640 .env
/www/server/php/83/bin/php artisan optimize:clear
/www/server/php/83/bin/php artisan config:cache
~~~

确认 PHP 端实际可以写入和读取 Redis；以下命令不依赖 Tinker，只写入一个临时测试键并立即删除：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php -r 'require "/www/wwwroot/img.leomessi.cn/vendor/autoload.php"; $app=require "/www/wwwroot/img.leomessi.cn/bootstrap/app.php"; $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $cache=$app->make("cache")->store("redis"); $key="imgleomessi:deploy-session-check"; $cache->put($key,"ok",60); echo $cache->get($key).PHP_EOL; $cache->forget($key);'
~~~

预期输出 ok。如果此命令报 Redis 认证、连接或权限错误，先修复 PHP 的 Redis 连接配置；redis-cli ping 只能证明命令行客户端能连通，不能完全证明 Laravel PHP 端的 Redis 配置正确。

再检查 HTTPS 响应是否下发 session cookie：

~~~bash
cd /www/wwwroot/img.leomessi.cn
curl -skD - -o /dev/null https://img.leomessi.cn/admin/login | grep -iE '^(HTTP/|set-cookie:|location:)'
~~~

应看到 Set-Cookie，并且 cookie 名称是 imgleomessi_session。如果没有 Set-Cookie，检查 PHP-FPM 的 .env 缓存、站点 HTTPS 配置和 Laravel 日志。

完成服务器修复后，清除旧浏览器中本站的 Cookie，或直接使用新的无痕窗口重新登录。不要只按 Ctrl+F5：Ctrl+F5 不会删除旧 session cookie。

本次生产环境已确认的根因与修复：

- `config:show session` 曾显示 `cookie = -session`；项目 `APP_NAME` 是中文“梅西图片档案库”，Laravel 原默认值通过 `Str::slug(APP_NAME)` 生成 Cookie 名称，中文被转为空字符串后就得到 `-session`。
- Redis PHP 写入/读取已经验证正常，因此本次登录循环不是 Redis 服务不可用，也不是管理员账号不存在。
- 项目代码已将 Cookie 默认值固定为 ASCII 名 `imgleomessi_session`，`.env.example` 也已补齐同名配置；VPS 拉取包含该修复的版本后，即使漏填 `SESSION_COOKIE` 也不会再回退为 `-session`。
- 生产环境的 `APP_DEBUG` 必须为 `false`。`APP_DEBUG=true` 会在异常页面暴露路径、配置错误和堆栈信息，不能作为登录问题的解决办法。

VPS 拉取包含该修复的版本后，以下命令全部在项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
export GIT_SSH_COMMAND='ssh -o IdentitiesOnly=yes -i /root/.ssh/imgleomessi_vps_deploy'
git pull --ff-only origin main
~~~

然后编辑 `/www/wwwroot/img.leomessi.cn/.env`，确认或补充以下生产配置；数据库、COS、Redis 等其他已有配置不要覆盖：

~~~dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://img.leomessi.cn

SESSION_DRIVER=redis
SESSION_COOKIE=imgleomessi_session
SESSION_DOMAIN=null
SESSION_PATH=/
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
SESSION_PARTITIONED_COOKIE=false
~~~

保存 `.env` 后仍在项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
chown www:www .env
chmod 640 .env
/www/server/php/83/bin/php artisan optimize:clear
/www/server/php/83/bin/php artisan config:cache
/www/server/php/83/bin/php artisan about --only=Environment
/www/server/php/83/bin/php artisan config:show session
~~~

预期结果：Environment 为 `production`、Debug Mode 为 `DISABLED`，Session Cookie 为 `imgleomessi_session`，Session Driver 为 `redis`。之后在宝塔重启本网站 PHP 8.3 PHP-FPM，并清除浏览器本站 Cookie；旧的 `-session` Cookie 不会自动变成新名称，必须删除或使用无痕窗口重新登录。
### 前台与后台登录入口验收

1. 前台访问 `/login` 登录成功后应进入 `/me`，不能再进入 Laravel Starter Kit 的 `/dashboard` 占位页面。
2. `admin` / `editor` 且状态正常的账号，在 `/me` 的个人中心菜单中显示“管理后台”，点击后进入 Filament `/admin`。
3. 普通用户在个人中心只看到“退出登录”，不显示管理后台入口。
4. 未登录用户直接访问 `/admin` 时进入 `/admin/login`；`/admin/login` 是后台直达入口，不替代前台 `/login`。
5. 旧地址 `/dashboard` 仅作为兼容地址，认证用户访问后应跳转 `/me`。
### 登录后台后白屏、没有菜单或设置入口

如果 /admin/login 登录成功，顶部能看到站点名称和头像，但主体区域全白、没有左侧菜单或“系统设置”，这通常不是账号密码问题：登录授权已经通过，优先按“Filament 资产未发布、组件缓存过期、站点运行目录不正确”排查。

以下命令全部在项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan optimize:clear
/www/server/php/83/bin/php artisan filament:upgrade
/www/server/php/83/bin/php artisan filament:cache-components
/www/server/php/83/bin/php artisan config:cache
/www/server/php/83/bin/php artisan route:cache
/www/server/php/83/bin/php artisan view:cache
test -f public/css/filament/filament/app.css && echo "Filament CSS 存在"
test -f public/js/filament/filament/app.js && echo "Filament JS 存在"
test -f bootstrap/cache/filament/panels/admin.php && echo "Filament 组件缓存存在"
~~~

然后在宝塔网站设置中确认：

1. 网站运行目录是 /www/wwwroot/img.leomessi.cn/public，不是项目根目录；
2. Nginx 配置没有把 /css/filament/、/js/filament/ 或 /livewire/ 指向其他目录；
3. 保存后重载 Nginx，并在浏览器按 Ctrl+F5 强制刷新；必要时退出后台后重新登录。

如果仍然白屏，在项目根目录执行下面的只读检查：

~~~bash
cd /www/wwwroot/img.leomessi.cn
curl -I https://img.leomessi.cn/css/filament/filament/app.css
curl -I https://img.leomessi.cn/js/filament/filament/app.js
LIVEWIRE_URL="$(curl -sk https://img.leomessi.cn/admin/login \
  | grep -oE 'https://img.leomessi.cn/livewire-[^"]+/livewire(\.min)?\.js[^"]*' \
  | head -n 1)"
echo "$LIVEWIRE_URL"
test -n "$LIVEWIRE_URL" && curl -I "$LIVEWIRE_URL"
tail -n 200 storage/logs/laravel.log
~~~

Filament CSS、Filament JS 和上面动态发现的 Livewire JS 都应返回 200；Livewire JS 如果返回 404，先修正宝塔伪静态规则中的 `location ^~ /livewire-`，不要先重建管理员账号或重新生成 APP_KEY。资源都返回 200 但页面仍白屏时，再查看浏览器开发者工具 Console/Network 中的 JavaScript 或 Livewire 请求错误，并同时检查 Laravel 日志。不要执行完整 DatabaseSeeder。

### 前端页面空白或资源 404

以下命令在项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
test -f public/build/manifest.json && echo "构建产物存在"
npm run build
~~~

然后确认宝塔网站运行目录是 /www/wwwroot/img.leomessi.cn/public，不是项目根目录。

### 其他前台路由返回 Nginx 404

如果首页可以打开，但其他前台路径显示 Nginx 的 404 Not Found，按以下顺序排查：

1. 在宝塔网站设置中确认运行目录是 /www/wwwroot/img.leomessi.cn/public，不是项目根目录。
2. 确认伪静态中存在 try_files $uri $uri/ /index.php?$query_string;。
3. 保存配置后重载 Nginx。
4. 在项目根目录检查 Laravel 路由：

~~~bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan route:list
~~~

5. 用浏览器或 curl 验证 /photos、/albums、/search 等路径。若仍是 Nginx 404，查看宝塔站点配置和 Nginx 错误日志；若变成 Laravel 页面或 Laravel 500，则说明伪静态已经生效，应继续按 Laravel 日志排查。

~~~bash
curl -I https://img.leomessi.cn/photos
curl -I https://img.leomessi.cn/albums
~~~

预期不再返回 Nginx 404；具体状态码可能是 200、302 或需要登录时的其他 Laravel 响应。
### 图片上传成功但首页不显示

检查图片是否已发布、是否完成必选分类、展示图/缩略图是否生成、COS 对象是否存在、CDN 域名是否正确，以及前台是否读取了当前配置的存储地址。需要查看 Laravel 日志时，在项目根目录执行：

~~~bash
cd /www/wwwroot/img.leomessi.cn
tail -n 200 storage/logs/laravel.log
~~~

### COS / 数据万象失败

检查 SecretId、SecretKey、地域、存储桶、数据万象绑定关系和 COS 原图 Key。后台检测必须选择当前 COS 存储桶中已经存在的原图。不要把密钥写入 SSH 命令、日志或 Git。
## 19. 当前生产确认状态

截至 2026-09-12，生产环境本版本收口已完成，不再存在主进度文档第 3.1 节所列的生产阻塞项。

已完成：

- 生产代码已同步，数据库迁移已执行并确认版本。
- PHP/Composer/Node 依赖、前端构建、Laravel 配置/路由/视图缓存已完成。
- Nginx 伪静态、HTTPS、Cookie、前台登录、后台登录和 Filament/Livewire 静态资源已验收。
- Redis、队列 Worker、Supervisor 守护、定时任务和失败任务处理已验收。
- 图片上传、metadata/hash、展示图、缩略图、自动发布、手动发布和归档恢复已验收。
- COS、数据万象、CDN、防盗链、历史图片迁移和正式访问域名已完成验收。
- 备份、日志、错误告警、回滚流程和生产业务页面已完成确认。
- 档案共建者 2A/2B、普通用户、编辑员和管理员权限边界已完成生产验收。

后续每次发布新版本时，只需按照本文档的升级、迁移、缓存、队列重启、回滚和回归清单执行，不要把本次已完成的生产收口重新标记为未完成。

当前仍未开发的内容属于产品能力，不是生产部署阻塞项：

- 外部搜索引擎、相似图二期、真实支付和小程序等后续功能。

项目所需的管理员用户治理已经完成；动态用户组、多角色并存、细粒度资源权限和通用权限冲突处理不属于本项目需求，不应重新标记为未开发项。


## 勋章运营增强增量发布（2026-10-19）

本轮本地已验收，生产尚未操作。正常拉取本轮代码后，沿用既有在线发布流程，先备份数据库，再执行：

```bash
cd /www/wwwroot/img.leomessi.cn
/www/server/php/83/bin/php artisan migrate --path=database/migrations/2026_10_19_000002_extend_badge_operations.php --force
npm run build
/www/server/php/83/bin/php artisan optimize:clear
/www/server/php/83/bin/php artisan filament:cache-components
/www/server/php/83/bin/php artisan config:cache
/www/server/php/83/bin/php artisan route:cache
/www/server/php/83/bin/php artisan view:cache
/www/server/php/83/bin/php artisan queue:restart
```

迁移只给 `badges` 增加图片和日期字段，新增三张运营表，按旧记录补审计基线，不删除旧勋章、不改变已有佩戴。无需重新运行 BadgeSeeder，也不需要停站。原有 Supervisor 启动命令保持：

```bash
/www/server/php/83/bin/php /www/wwwroot/img.leomessi.cn/artisan queue:work redis --queue=high,default,low --sleep=3 --tries=3 --timeout=120 --max-time=3600
```

守护程序应在 `queue:restart` 后自动重启。纪念日获取由登录访问触发，不依赖计划任务；批量发放需要 Worker。发布后检查 `/badges`、`/me/badges`、`/admin/badges` 三个入口、GIF 原图、独立取消佩戴、纪念日期和单个指定测试账号的批次状态。全体发放前核对弹窗人数与说明，不能用全体用户进行生产验收。


## 用户投稿增量发布（2026-10-20）

本轮仅本地完成，生产未操作。按既有在线发布流程备份数据库、.env 和构建产物，确认本轮代码已提交推送后拉取。刷新自动加载并清理旧缓存，执行新增迁移：

```bash
cd /www/wwwroot/img.leomessi.cn
COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-dev --optimize --no-scripts
/www/server/php/83/bin/php artisan optimize:clear
/www/server/php/83/bin/php artisan migrate --path=database/migrations/2026_10_20_000001_create_photo_submissions.php --force
npm run build
/www/server/php/83/bin/php artisan filament:cache-components
/www/server/php/83/bin/php artisan config:cache
/www/server/php/83/bin/php artisan route:cache
/www/server/php/83/bin/php artisan view:cache
```

本轮不新增依赖、不跑完整 Seeder、不批量改变已有用户角色，不需要 artisan down。新增 submitter 为可用角色，仅管理员通过申请后才授予。宝塔重启现有 Worker 即可加载新代码，原 `redis --queue=high,default,low --sleep=3 --tries=3 --timeout=120 --max-time=3600` 参数不变。现有每分钟 schedule:run 会调度每小时的投稿清理；可用 schedule:list 查看任务。用户提供的宝塔现有配置可直接沿用：Shell 脚本、每 1 分钟、进程锁勾选，内容为：

```bash
cd /www/wwwroot/img.leomessi.cn && /www/server/php/83/bin/php artisan schedule:run >> /dev/null 2>&1
```

无需为投稿另外创建计划任务，也无需改成每小时；调度器每分钟启动，投稿清理本身每小时执行。更新代码、执行迁移并重启队列后，在终端执行 `artisan schedule:list` 确认 `submissions:cleanup` 已注册；注册成功不等于文件已删除，还需 Worker 消费及实际权限验证。此命令将调度输出丢弃，排错结合宝塔任务状态、队列失败记录和 Laravel 日志。

本次已包含投稿空记录/单页隐藏分页和后台两个入口导航图标修复，必须重新构建前端并刷新 Filament 组件缓存；浏览器强制刷新。生产未连接，本文不据用户配置截图推定部署或清理已成功。

单张上传最大 5MB；每个请求仅上传一张，检查 Nginx/PHP 请求上限可以容纳 5MB 文件及表单，不随意覆盖现有更高配置。COS 公开图库桶如不能满足私有访问，可在系统设置填写单独私有投稿桶，同地域、沿用凭证；检查读取、私有写入、版本查询和删除权限。

先用一个测试普通账号申请，管理员在“用户与权限 → 投稿资格申请”通过，再投稿单张测试图；审核在“社区与审核 → 图片投稿审核”，采纳成功后先为草稿，人工补齐分类发布。检查私有 URL 越权拒绝、署名公开开关、5MB 边界、入库重试以及 COS 真实版本清理。不要用真实用户批量授权或全站文件进行验收。

可手动提交到期清理任务：

```bash
/www/server/php/83/bin/php artisan submissions:cleanup
```

该命令只将已到期且未清理的暂存文件加入队列，正式图库不在范围内。未采纳/撤回从处理时间起满 7 天才到期，不从上传时间算；等待下一轮调度和 Worker 执行。不要给整个桶配置七天删除规则。回滚时先保留投稿记录及角色审计，不直接回滚删除已产生业务数据的表。


## 网站分享推广增量发布（2026-10-20）

本轮已完成本地开发和验收，生产未操作，代码尚未提交推送。包含个人中心页面简化：只保留分享按钮、有效访客进度、勋章入口和规则；渠道在弹层选择，不再显示“我的分享链接”或分页。后台渠道统计仍保留。不停站、不运行 Seeder，不更换已有 Worker 参数或计划任务。

### 1. 本地提交并推送

先在本地 PowerShell 检查差异，确认均为本轮文件，再提交：

```powershell
cd F:\cursor\messiimage
git status --short
git diff --stat
git add -A
git commit -m "完善网站分享推广、海报及有效访客勋章"
git push origin main
```

.env、数据库和私有海报缓存不提交。不要将本地 APP_URL、备份文件或 Windows 字体路径上传覆盖生产配置。

### 2. 宝塔备份与拉取

通过宝塔备份生产数据库、网站 .env 和 public/build。服务器执行：

```bash
cd /www/wwwroot/img.leomessi.cn
git status --short
git pull --ff-only origin main
```

生产存在未提交代码修改时先核对保存，不强制覆盖。后续命令逐条执行，当前步骤报错则停止。

### 3. 检查海报运行条件

用宝塔 PHP 8.3 CLI 检查，不能用系统其他 PHP 替代：

```bash
/www/server/php/83/bin/php -r 'echo "GD: ".(extension_loaded("gd") ? "OK" : "MISSING").PHP_EOL; echo "FreeType: ".(function_exists("imagettftext") ? "OK" : "MISSING").PHP_EOL;'
ls -l /usr/share/fonts/opentype/noto/NotoSansCJK-Regular.ttc
```

GD/FreeType 需均为 OK；缺失时在宝塔 PHP 8.3 中安装/启用相应扩展后再检查。若字体文件已存在，无需安装。Ubuntu 24.04 缺少中文字体时：

```bash
apt-get update
apt-get install -y fonts-noto-cjk
ls -l /usr/share/fonts/opentype/noto/NotoSansCJK-Regular.ttc
```

依据：[Ubuntu 字体软件包](https://packages.ubuntu.com/noble/fonts-noto-cjk)、[官方文件列表](https://packages.ubuntu.com/noble/all/fonts-noto-cjk/filelist)。不需要为此替换宝塔 PHP 或安装 Composer/npm 新依赖。

在宝塔编辑生产 .env，对应键只保留一份：

```dotenv
APP_URL=https://img.leomessi.cn
SHARE_POSTER_FONT=/usr/share/fonts/opentype/noto/NotoSansCJK-Regular.ttc
```

已有其他可用中文字体时可填其真实绝对路径。缺字体只影响海报生成，但需修复后才能完成本模块验收。

### 4. 自动加载及迁移

```bash
cd /www/wwwroot/img.leomessi.cn
COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-dev --optimize --no-scripts
/www/server/php/83/bin/php artisan optimize:clear
/www/server/php/83/bin/php artisan migrate --path=database/migrations/2026_10_20_000002_create_share_promotions.php --force
/www/server/php/83/bin/php artisan migrate:status
```

确认该迁移为 Ran。新增七张分享表，不修改既有用户角色、图库文件及勋章记录。此前投稿迁移如尚未执行，需先按上一节完成，不能将其缺表问题视为本次分享迁移失败。

### 5. 构建及缓存

```bash
npm run build
/www/server/php/83/bin/php artisan filament:cache-components
/www/server/php/83/bin/php artisan config:cache
/www/server/php/83/bin/php artisan route:cache
/www/server/php/83/bin/php artisan view:cache
```

海报使用 storage/app/private/sharing/posters，网站和Worker运行用户需有相应目录读写权限，不能将私有目录配置为公开下载。现有 storage 写入正常时无需批量改权限。多服务器部署需共享私有缓存，当前单服务器沿用现有目录。

### 6. 重启宝塔现有队列守护

宝塔“进程守护”重启本站既有进程即可，无需另外再执行 queue:restart，也不新增第二份 Worker：

```bash
/www/server/php/83/bin/php /www/wwwroot/img.leomessi.cn/artisan queue:work redis --queue=high,default,low --sleep=3 --tries=3 --timeout=120 --max-time=3600
```

重启后确认状态运行中。修改生产 .env 后也必须让 Worker 加载新配置。

### 7. 沿用已有计划任务

宝塔现有每分钟 schedule:run 的任务不改、不重复添加：

```bash
cd /www/wwwroot/img.leomessi.cn && /www/server/php/83/bin/php artisan schedule:run >> /dev/null 2>&1
```

终端检查：

```bash
/www/server/php/83/bin/php artisan schedule:list
```

应新增每日 sharing:cleanup，清理90天前访问明细和闲置海报缓存；累计归因、长期去重及审计保留，不删除正式图库，也不会重置推广进度。不需要手动执行清理作为上线步骤。

### 8. 浏览器验收

Ctrl+F5 强制刷新，检查：

1. `/me/shares` 只显示统一分享按钮、有效访客进度、勋章入口和规则，无重复链接列表；弹层渠道均可用。
2. `/admin/share-promotions` 出现分享图标和四页签，概览显示海报处理服务已连接。
3. 系统设置“分享推广”配置网站宣传标题、摘要和封面。
4. 生成一张海报，确认队列完成、中文可见、可保存，二维码指向正式域名，不能是 localhost 或 127.0.0.1。
5. 本人访问不加人数；另一个未归因的测试访客前台停留至少10秒后才计入；重复访问不重复计数。不要用真实用户伪造50人数据验收发奖。
6. 图片、相册、专题分享指向正确内容；COS图片读取、手机扫码/保存和微信浏览器环境现场验证。

公众号目前无自定义分享接口权限，本轮不配置微信密钥、白名单或消息推送，也不把微信卡片外观当作已接入 SDK 的验收项。异常时查看队列失败记录与 `storage/logs/laravel.log`，不要批量重跑全部历史失败任务。回退代码时保留已有业务表和审计，不直接 migrate:rollback 删除数据。


## 真实支付代码增量发布与渠道联调（2026-10-20）

本教程按当前代码发布，不暂停网站服务，不把代码更新当作正式开通收款。查询/退款的同网关地址规则已核对；当前代码仍保留两个输入框、默认留空，自动处理尚未实现。渠道实际响应适配与真实资金联调仍待完成，收款保持关闭。此前本地352项测试/3949断言及前端检查通过，不代表真实渠道验收通过；本轮文档同步不重跑业务测试、不操作生产。

### 1. 本地提交并推送

先确认 git status 中只有准备发布的项目改动，不包含密钥或无关文件，再在电脑 PowerShell 执行：

```powershell
cd F:\cursor\messiimage
git status --short
git add .
git commit -m "完善虎皮椒微信赞助支付流程及部署文档"
git push origin main
```

确认推送成功后再操作服务器。本节是操作教程，不代表 agent 已代用户执行提交或推送。

### 2. 宝塔备份数据库

在宝塔“数据库”中对本站数据库创建备份并确认成功。本次迁移增加订单字段及三张表，保留历史业务数据；不执行 Seeder、数据库重建或回填模拟为真实。保留原 APP_KEY，它用于解密商户及订单凭据，不能重新生成。

### 3. 服务器拉取代码

```bash
cd /www/wwwroot/img.leomessi.cn
git pull --ff-only origin main
```

拉取失败、存在本地修改冲突或分支分叉时停在此步骤排查，不强制覆盖生产修改。

### 4. 更新自动加载及执行迁移

逐条执行，上一条成功后再继续：

```bash
COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-dev --optimize --no-scripts
/www/server/php/83/bin/php artisan optimize:clear
/www/server/php/83/bin/php artisan migrate --path=database/migrations/2026_10_20_000003_add_real_sponsorship_payments.php --force
/www/server/php/83/bin/php artisan migrate:status
```

确认 `2026_10_20_000003_add_real_sponsorship_payments` 显示 Ran。此为增量发布，不通过 rollback 删除真实支付审计，也不将仅供本地开发的模拟订单入口开放到生产。

### 5. 构建前端与更新缓存

```bash
npm run build
```

构建成功后继续：

```bash
/www/server/php/83/bin/php artisan filament:cache-components
/www/server/php/83/bin/php artisan config:cache
/www/server/php/83/bin/php artisan route:cache
/www/server/php/83/bin/php artisan view:cache
```

本次未新增 Composer/npm 依赖，不需要额外安装支付 SDK。商户参数在后台支付设置保存，不增加支付环境变量；现有 APP_URL 已为正式 HTTPS 域名时，无需额外修改 .env。

### 6. 重启宝塔现有进程守护

宝塔“进程守护”中重启本站原有 Worker，确认恢复运行即可；不新增第二份进程，不必再重复执行 queue:restart。原启动命令保持：

```bash
/www/server/php/83/bin/php /www/wwwroot/img.leomessi.cn/artisan queue:work redis --queue=high,default,low --sleep=3 --tries=3 --timeout=120 --max-time=3600
```

### 7. 沿用原计划任务

宝塔现有每分钟执行一次的脚本不修改、不重复添加：

```bash
cd /www/wwwroot/img.leomessi.cn && /www/server/php/83/bin/php artisan schedule:run >> /dev/null 2>&1
```

检查：

```bash
/www/server/php/83/bin/php artisan schedule:list
```

应有每5分钟 `payments:reconcile`、每小时 `payments:remind`。补查选最近一天至多20笔待支付订单并逐笔投递默认队列（每笔30秒、一次执行）；单笔渠道查询最多每10秒一次。提醒按到期时间去重，于到期前7天和1天各一次；续费按新到期日期安排。未知资金请求不自动重试，schedule:run 不能替代 Worker。

### 8. 浏览器验收

强制刷新后确认：

1. 系统设置出现“支付设置”，开放微信收款保持关闭。
2. 赞助订单保留历史模拟记录，真实收退款汇总排除模拟数据；状态、渠道、交易号只读。
3. /support 显示收款暂未开放、无模拟成功按钮。
4. /me/sponsorships 可查看本人历史订单，/supporters 不显示个人支持金额。
5. 支付后台仅管理员可操作，编辑员不能核对或退款。

### 9. 保存渠道参数及后续联调

后台“系统设置 → 支付设置”填写渠道 APPID、密钥及以下地址。若旧密钥已通过截图等方式泄露，先在虎皮椒后台重置，再填写新密钥；文档和仓库中不保存真实密钥。

| 配置项 | 当前渠道地址 |
|---|---|
| 下单网关 | `https://api.xunhuweb.com/payment/do.html` |
| 查询接口 | `https://api.xunhuweb.com/payment/query.html` |
| 退款接口 | `https://api.xunhuweb.com/payment/refund.html` |

依据：[xunhuweb 接入说明](https://github.com/xunhuweb/xunhupay_skill/blob/main/SKILL.md)。三个接口共用商户后台显示的实际网关域名、渠道 APPID 和密钥，不需要额外申请查询/退款账号；这些路径不是在商户后台分别领取的配置。目标交互应由程序自动处理后两个地址，但当前代码尚未实现，现版本需手填。已有订单加密保存原凭据，更换密钥不会自动覆盖历史订单凭据。

公网回调为 `https://img.leomessi.cn/payments/xunhu/notify`，应经正式 HTTPS 域名可达，不增加登录、验证码或浏览器挑战；程序只对此路径精确免 CSRF，不关闭全站防护。不得仅靠浏览器返回本页认定成功。

保存地址不代表查询/退款已可用。当前适配器对嵌套 data 签名和缺少订单/金额/交易号的响应仍拒绝入账；应先完成实际响应结构和签名适配，再由站长验证最小金额付款、平台真实到账、重复/延迟通知、漏通知查询补单、整单原路退款、身份与勋章撤回，最后正式开放收款。付款或退款超时先核对渠道记录，不重复发起。真实资金操作由站长执行；本地自动测试均使用 HTTP fake，不产生资金。本站报表只核对交易状态，不代表手续费和银行结算到账对账。

## 新微信小程序发布准备（2026-10-21，计划，尚未执行）

本项目新小程序尚未注册，与此前已认证项目无关。20页首版、原生TypeScript、统一账号/安全解绑、游客保存及完整分享归因按进度主文档第9节执行；没有固定上线日期。本节不代表已经拥有AppID、配置域名、迁移或提交审核。

### 平台与环境准备

- 用户在微信公众平台办理新项目，核验主体、类目、认证/备案、名称简介头像、开发者/体验者和接口资格；所选主体尚未确定，不照搬旧项目权限。平台若限制评论/分享等既定范围，记录限制后调整方案，不擅自删减功能。
- 复用现有Laravel服务器、MySQL、Redis、COS/CDN、队列Worker和schedule:run；客户端独立构建上传，网站原构建照常。测试与生产使用明确分离的API入口/海报环境，测试统计不得进入生产贡献数。
- 后端安全配置新AppID/AppSecret；密钥不放客户端、Git、截图或普通日志，开发工具私有配置不提交。官方access_token只在后端按AppID缓存；换密钥后验证缓存和失败恢复，不影响其他服务凭据。
- 核验API request、头像uploadFile、展示图和海报downloadFile所涉及的HTTPS域名及重定向目标，包括实际CDN/本地历史图片路径；核对备案、证书链、TLS和平台当前网络要求。不能依赖开发工具“不校验合法域名”。具体域名以新项目真实配置为准，不猜测新增子域名。
- 海报继续用受控图片、GD/中文字体和现有队列；小程序码需要平台真实接口，开发/体验/正式环境分别缓存。无资格或外呼失败时明确待处理，不能返回Web二维码冒充成功。

### 发布顺序和验证

1. MP-00—08按主计划逐项收口；完成关联/令牌/分享等增量迁移的测试，锁定API v1和实际分包路径。确认包体、基础库、隐私清单及审核材料符合当前平台要求。
2. 备份生产数据库及配置，先部署可兼容无邮箱/无密码账号的后端、网站与后台，再做新增绑定/令牌/号码验证表字段及email/password可空等兼容迁移，不清库、不跑生产Seeder，不改历史标识/密码值。迁移前说明认证入口及可空影响，完成后核对原账号/图库/互动；旧代码未兼容前不能打开小程序新注册。
3. 更新配置缓存，重启受影响的常驻Worker，确认原定时任务仍正常，增加令牌过期清理和必要分享清理；不要重复部署一套调度或把schedule当Worker。
4. 验证网站手机号/邮箱登录与原后台登录、可空账号表单/设密/找回/2FA/注销及原互动；手机号冲突验证旧账号、绑定与再次登录不覆盖昵称头像、主动资料更新双端一致/过期409、无备用方式不能解绑。Web保留CSRF，API用Bearer；会话撤销/改密对API同样生效。检查新邮箱投递/验证与平台手机权限的真实状态，未开通不报成功。
5. 上传体验版，iOS/Android各至少一台真机测试20页；关闭所有域名调试豁免，验证游客保存、拒绝权限、注册绑定/第二因素/安全解绑、双端收藏、评论审核及卡片/小程序码实际跳转。
6. 核验新平台主体/类目/备案、隐私声明、内容安全义务、账号注销及版权联系流程；准备与实际功能一致的审核说明和按平台要求提供的受控测试账号，不把密码或真实用户资料写仓库。
7. 用户完成提审操作，按实际审核意见修正并回归；审核通过后再发布。发布后核对正式环境海报码、旧客户端/API兼容、登录错误率、海报队列、推广异常和媒体流量；至少保留首个24—48小时观察记录，不因短时间无报错就结束所有验收。

### 回退与数据保护

首选关闭新增写入口/海报任务或回退兼容API代码；已分发客户端仍会发请求，v1至少兼容当前和上一正式版，并给已打开页面留观察期。客户端平台回退能力、首次发布应急手段以MP-09实际后台核验为准，不假定有可用旧版本。不能直接执行迁移down删除微信关联/令牌/归因记录；保留数据后修复或前滚。

已有无邮箱或无密码账号后，禁止回退强制NOT NULL或部署无法处理空值的旧网站代码；保留号码验证来源和微信关联审计，不批量把历史手机号标已验证，不为解决冲突重新分配账号数据。应先关闭新注册/写操作，再部署兼容修复，必要时依照备份恢复流程单独评估，不能删除新增用户“回到原状”。

内容下架后阻断新读取/保存/分享落地并清除可控缓存；设备已保存图片和外部分发的海报无法远程撤回。账号注销涉及两端同一账号及相关记录，先核对删除/保留/审计规则，不在上线脚本中批量清理账号或图片。

平台待核验资料入口与本次访问局限见第三方服务文档“新微信小程序接入计划”；本轮未连接平台、服务器或执行迁移。

## Inertia依赖升级发布补充（2026-11-07，待发布）

本地Inertia Vue/core已升级到2.3.29（2.x），锁文件已更新，尚未启用页面转场。发布时需一并更新package.json及package-lock.json，在项目目录执行npm ci，再执行npm run build；只拉代码或只运行build无法保证安装到锁定的新依赖。本轮无需Composer升级或数据库迁移。依照现有发布步骤备份及更新，构建成功后再验证导航、分页、表单错误与浏览器返回；勿在构建清理资源清单时并发做页面渲染测试。
2026-11-07转场推广发布补充：本轮新增page-transitions.css作为Vite入口，须同步vite.config.ts、前台与Filament共享Blade片段及AdminPanelProvider；执行npm run build生成新CSS条目后再验证页面，缺少新manifest条目会导致模板渲染失败。按既有步骤清理并重建Laravel视图/应用缓存；无需迁移或修改权限，未部署。
## 缩略图分级整改增量发布（2026-11-07，生产尚未执行）

1. 备份数据库和存储引用；先审核源Key及存储模式。本轮本地只处理31张图库+7个站点资源，不表示生产数量相同，禁止在生产重跑LocalGalleryDemoSeeder。
2. 同步新Job/服务/命令及页面资源选择代码，执行composer install --no-dev --optimize-autoloader（或既有发布中的自动加载更新步骤），无需数据库迁移。按既有流程刷新Laravel缓存，必要的前端构建沿用项目发布步骤。
3. Supervisor队列Worker必须包含 --queue=image-variants,default，或新增只监听image-variants的Worker（使用现有队列连接）；保持原有其他队列配置，更新代码后重启Worker。否则新封面只能看到占位。本地composer dev/dev:ssr已加入监听，本轮只启动了隐藏的本地专用Worker，未修改生产Supervisor。
4. 先运行PHP对应路径的 artisan media:repair-variants（无--apply，仅报告），评估数量、源文件可用性和COS/数据万象费用。确认范围并备份后再运行 artisan media:repair-variants --apply。--local-only仅用于只处理public磁盘已有源文件的场景；不要在COS生产站点误用后以为全站已修完。
5. 等待image-variants队列完成，检查失败任务（artisan queue:failed）与日志；失败资源显示占位，不能退回原图掩盖问题。再次盘点应归零，并抽检文件实际存在、600/2048尺寸、前台网络URL及详情主图。当前盘点主要检查缺失/混用Key与站点元数据，若人工删除了已记录的派生文件，还需单独核查存储，不能仅凭Key盘点认定文件完整。
6. 维护期间原图不删除、发布状态不变。生成派生文件会占用空间与可能产生COS费用；不在部署脚本中自动触发批处理。旧外链配置不自动抓取，需管理员改为受管理上传资源。生产未部署，相关检查待实际发布完成。
## 2026-11-07累计修改生产更新教程（待执行）

本节对应首页及前台整改、滚动入场、Inertia 2.3.29、页面转场、页脚及备案链接、头图焦点/按钮、注册必填提示和图片缩略图分级。暂不增加专用封面版本。以下依据既有生产目录/www/wwwroot/img.leomessi.cn、PHP8.3和Redis Worker示例；现有Worker的其他队列、运行用户与进程数量应保留。本轮无新增migration，无需运行migrate或任何Seeder。

### A. 本地先提交并推送

当前main有未提交修改，尚未自动推送。检查git status --short及git diff --stat。按审核结果提交本次代码，必须包含新Job、服务、命令、Blade片段、样式和锁文件。不要git add .；本地.scratch/artifacts、.taste-skill、.finesse、数据库、图片、.env、vendor/node_modules/public/build不上传。

```powershell
git add app resources tests docs composer.json package.json package-lock.json vite.config.ts database/seeders/LocalGalleryDemoSeeder.php CHANGELOG.md CONTEXT.md .scratch/messi-gallery/README.md
git diff --cached --stat
git commit -m "统一前台样式与转场，优化图片派生资源和后台设置"
git push origin main
```

上述明确路径不会将本地SQLite或原始图片整个database/storage目录加入。若状态中有其他同事或无关改动，先逐项检查，再决定是否暂存，不要覆盖或重置。

### B. 生产备份与维护

宝塔先备份本站MySQL数据库，保存本次备份位置；确认生产.env中的APP_ENV、APP_URL、数据库、Redis及后台COS/数据万象配置保持生产值，不用本地.env覆盖。不删除COS对象，尤其不删除原图。

在宝塔终端进入项目并检查工作区：

```bash
cd /www/wwwroot/img.leomessi.cn
git status --short
```

有未提交服务器改动时先停，不强制覆盖。工作区确认后备份旧代码版本与资源，备份放在站点public之外并限制权限：

```bash
umask 022
release_backup="/www/backup/messi-releases/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$release_backup"
chmod 700 "$release_backup"
git rev-parse HEAD > "$release_backup/commit.txt"
cp -a .env "$release_backup/.env"
cp -a public/build "$release_backup/build"
/www/server/php/83/bin/php artisan down
```

若当前没有public/build，先核实现有站点资源部署方式，不跳过异常继续。维护模式期间访客不可用，以下步骤需在维护窗口完成。

### C. 拉代码、依赖与构建

```bash
git pull --ff-only origin main
export PATH="/www/server/php/83/bin:$PATH"
php -v
command -v composer
```

确认PHP为8.3。下面Composer路径假设上一步输出/usr/bin/composer；如果不同，替换为实际路径。

```bash
/www/server/php/83/bin/php /usr/bin/composer install --no-dev --prefer-dist --optimize-autoloader
npm ci
npm run build
```

必须构建成功，新manifest要包含page-transitions.css入口；不要把本地public/build直接覆盖到服务器。使用install锁定Composer依赖，不运行composer update或npm update。失败先停止定位，不继续恢复访客。

### D. 刷新缓存

```bash
/www/server/php/83/bin/php artisan optimize:clear
/www/server/php/83/bin/php artisan filament:cache-components
/www/server/php/83/bin/php artisan config:cache
/www/server/php/83/bin/php artisan route:cache
/www/server/php/83/bin/php artisan view:cache
```

### E. 修改并重启宝塔现有Worker

宝塔进程守护中编辑本站既有队列进程，加入image-variants，保留原有high/default/low或其他队列及原有运行用户。按既有Redis示例：

```bash
/www/server/php/83/bin/php /www/wwwroot/img.leomessi.cn/artisan queue:work redis --queue=image-variants,high,default,low --sleep=3 --tries=3 --timeout=120 --max-time=3600
```

工作目录仍为/www/wwwroot/img.leomessi.cn，保存并在宝塔重启该守护进程。若现有命令使用的连接不是redis，先核对配置，不机械替换连接。本轮不需要启动第二份常驻Worker。维护模式下普通Worker暂停消费属于正常现象。

### F. 盘点与补齐生产图片资源

先核对后台配置仍为COS，数据万象启用且有源对象读取/图片处理及派生对象写入权限，生成后的CDN/COS地址能够按现有策略公开访问展示资源。不要执行现有“存储检测”来替代配置核对，因为它包含试写操作。

只读盘点：

```bash
/www/server/php/83/bin/php artisan media:repair-variants
```

该命令只报告图库候选数及独立站点图片数，不生成。不要带--local-only，否则会跳过仅存在COS的源图。数量很大或存储配置不明时先停在此阶段，评估维护时间、空间及处理费用；候选数量不能套用本地31+7。

确认范围与备份后再执行：

```bash
/www/server/php/83/bin/php artisan media:repair-variants --apply
```

这一步只入队，后续Worker会读取源图并新增/更新最大600px缩略图及2048px展示图，额外占用存储并可能产生COS/数据万象费用。原图和发布状态不变，不生成新讨论的专用封面版本。

维护模式下若需要先处理少量验证，可在当前终端运行只监听专用队列的一次性Worker，--force仅用于允许维护期间消费：

```bash
/www/server/php/83/bin/php artisan queue:work redis --queue=image-variants --max-jobs=3 --stop-when-empty --force --tries=3 --timeout=120
```

检查前三项日志及COS派生文件后，再消费其余专用任务：

```bash
/www/server/php/83/bin/php artisan queue:work redis --queue=image-variants --stop-when-empty --force --tries=3 --timeout=120
```

这里连接同样必须与生产实际一致。这是前台运行并处理完退出的临时命令，不新增常驻守护。原有守护在维护状态暂停，避免把其他队列任务一并强制执行。

```bash
/www/server/php/83/bin/php artisan queue:failed
/www/server/php/83/bin/php artisan media:repair-variants
```

补齐后候选应归零；若尚有排队/延迟重试或失败，先查日志及失败记录，不能盲目重复--apply或queue:retry all。此盘点不是存储完整性扫描，还应抽检新派生文件确实存在、尺寸正确且CDN地址可读。源Key为外部URL的旧配置不自动抓取，需改为受管理的上传资源。

### G. 恢复访问与验收

```bash
/www/server/php/83/bin/php artisan up
```

恢复后确认宝塔Worker保持运行。浏览器Ctrl+F5，以正常100%缩放检查：首页/图库/相册/专题/时间线/排行榜、个人中心及手机布局；站内转场无黑边，减少动态效果可回退；列表网络图片为thumbnail.webp，详情主图/头图为display.webp，原图地址未新暴露；后台头图焦点、单个可配置按钮、版权/备案文字与链接保存显示；注册空值/错误格式被拒绝，别用真实用户资料制造测试账号。检查浏览器控制台、Laravel日志及queue:failed。

CDN只在确认存在旧缓存时定向刷新相关资源，不用全站清缓存替代依赖安装和构建。HTTP正常但图片为空时重点检查image-variants队列、失败记录、COS路径/权限和CDN，不要把代码改回读取原图掩盖问题。

### H. 异常与回退

任一步异常先保存错误输出，不强制git reset --hard、不清库、不执行migrate:fresh、db:seed或迁移回滚。本轮没有迁移需要回滚。代码需要回退时必须使用备份记录对应的代码及匹配public/build一起恢复，并重新安装对应锁定依赖、刷新缓存和重启Worker；不能只回退资源清单。无需为了代码问题直接恢复整库，否则可能覆盖发布后新增用户与业务记录。新派生文件一般可以保留，不盲删COS文件。必要时保持维护模式并按具体错误制定回退步骤。
## 评论两级讨论增量发布（2026-11-09，生产尚未执行）

新增迁移2026_11_09_000001_create_comment_likes_table，只增加评论点赞记录表，保留已有comments、parent_id、like_count和审核规则。本地已核对SQLite连接并备份到私有backups目录后完成迁移，生产不能据此视为已迁移。

生产需先按本手册备份数据库及对应代码/build版本，拉取完整代码，安装锁定依赖，在项目目录执行 `/www/server/php/83/bin/php artisan migrate --force`，确认新表迁移成功后 `npm ci`、`npm run build`，再按既有流程刷新缓存并验收。可先进入维护模式避免新代码读取尚不存在的表。无需批量处理图片或新增队列。

验收登录评论点赞/取消及刷新持久化、二级回复待审与后台审核、父评论隐藏后的回复不可读/不可互动、身份公开开关及手机布局。生产MySQL并发点赞需发布后补验；本地SQLite测试不是MySQL并发证明。不要为回滚页面随意rollback新表，回滚会丢失新产生的评论点赞记录；旧评论不会因本次迁移自动删除。

## 本地评论表情发布补充（2026-11-09，尚未生产发布）

本轮无新迁移，但需完整发布public/stickers/douyin/（437张图片及来源许可）、resources/data/douyin-stickers.json和PHP代码，并执行npm ci、npm run build及既有缓存刷新。此前comment_likes迁移仍需按上一节执行。表情由本站静态路径提供，不调用COS、不运行media:repair-variants、不批量处理图库。

必须保留本地NOTICE和LICENSE及页面署名；图片不得漏传，清单不得单独更新。新表情添加不应替换历史编号的含义，避免旧评论指向错误图片。验收主评论/回复纯表情待审核、公开后显示、后台显示名称、手机面板和浏览器无第三方CDN请求。

## 评论自动发布增量部署（2026-11-09，本地完成，未发布生产）

完整发布CommentModeration、控制器/模型/前台修改及resources/data/sensitive-lexicon目录（words.json、source.json、upstream原始词库与MIT许可），执行既有依赖/前端构建和缓存步骤。无需新迁移、词库入库、后台批量导入、图片补生成或新队列。新增代码和词库须一并上传，缺少词库应修复文件而不是绕过过滤。旧pending不自动公开，纠错仍人工审核。更新后验收正常评论/回复立即公开、命中返回原因且不公开、输入保留、回复通知和举报/隐藏；本轮只改本地，不能当作生产已上线。

## 词库录入后台的生产增量步骤（2026-11-09，尚未生产执行）

本节覆盖上一节“无需词库入库”：同步LocalSensitiveLexicon、ImportSensitiveLexicon、CommentModeration及后台列修改后，备份生产数据库；先在项目目录执行`/www/server/php/83/bin/php artisan moderation:import-sensitive-words`核对连接及待新增数量，再执行同命令附加`--apply`。无需迁移、不运行Seeder、不处理图库。写入成功后切换为后台规则事实源，原规则和停用状态保留。再次运行只提示已完成，不恢复管理员改词/删除的条目。未导入时保留旧静态规则兼容；不要手动删除完成标记来强制重置词库。

本地新增16587条/跳过5条不是生产必然数量，生产已有规则可能不同。导入期间避免管理员并发编辑；出现唯一键或权限错误先排查，事务失败不切换词源。发布后验证后台搜索、备注来源、分页及停用/编辑效果；启停测试使用明确测试词，不临时关闭大量真实拦截规则。

## 本地上传任务不自动执行排查（2026-11-09，只读检查）

实际环境：APP_ENV=local、SQLite为本项目database/database.sqlite、queue.default=database、队列default、图片存储public、云处理关闭、维护模式关闭。进程清单仅artisan serve与PHP内置网页服务器，无queue:work；QueueWorkerStatus心跳false。jobs表35条、全部reserved_at为空、attempts=0；其中26条对应pending的ProcessPhotoAnalysisJob，另4条对应手动处理后done的同类任务。processing_jobs待处理合计26条（metadata9/hash9/derivatives8），关联9张图片且9张publish_after_processing=true。诊断时未消费队列、未重置任务、未改发布状态；启动Worker后可能自动发布满足条件的积压图片，须先确认范围。

根因是本地只启动网页而没有队列Worker；上传服务确实已创建任务并dispatch，手动补处理直接调用process因此可成功。已运行上传/处理/失败恢复/批次统计相关24项测试107断言通过，未在业务库制造新上传。5条历史派生任务失败记录指向当时数据万象未启用或COS配置不完整，不代表当前本地派生必须启用COS；当前public分支使用GD/WebP，历史失败不会自动重试。

开发时现有网页进程保持运行，可在另一个项目终端运行`php artisan queue:work database --queue=default,image-variants --sleep=1 --tries=3 --timeout=120`；该命令会开始消费积压并可能触发自动发布，本轮未执行。以后统一用composer dev可一起启动网页/Worker/前端，不与已在同端口运行的serve重复启动。生产继续核对实际Redis连接、Supervisor运行用户/队列与权限，不能将此本地结论当作生产也未运行Worker的证明。

完整触发：后台上传临时文件→PhotoUploadService持久保存原图、生成系统文件名、创建草稿/批次/分类/相册/标签关系→createDefaultJobs创建metadata、hash、datawanxiang_derivatives并入默认队列→Worker执行与写回状态→检查三个最新必需任务及派生Key→勾选自动发布且标题/必选分类/版权等满足才发布。metadata/hash当前都调用同一analyze读取尺寸/MIME/大小/EXIF/SHA256，不创建自动相似候选。OCR仅上传勾选且云配置有效才建任务，不阻塞发布；相似分析需独立入口或治理任务。站点头图等独立资源的GeneratePublicImageVariants使用image-variants队列，与上传入库任务记录不同。

## 本地队列恢复与积压完成（2026-11-09，覆盖此前未启动状态）

用户明确授权启动本地服务并处理全部待处理入库任务，已再次核对local/SQLite/public模式、无既有Worker、云处理关闭；先在线备份database.sqlite到storage/app/private/backups/before-queue-drain-20261109-172137.sqlite，并保存26条pending任务及5条历史failed的ID快照。用当前PHP隐藏启动后台进程PID32320：`php artisan queue:work database --queue=default,image-variants --sleep=1 --tries=3 --timeout=120`，工作目录F:/cursor/messiimage，日志为storage/logs/local-queue-worker.out.log及local-queue-worker.err.log。未新增开机自启动或生产Supervisor配置。

验收：26条目标入库任务全部done，pending=0/running=0，jobs队列=0，failed_jobs=0，Worker心跳true且进程仍存活。图片41—49共9张均published，自动发布标记已清除，逐张确认display_key与thumbnail_key对应本地文件存在。原队列中已手动完成的4条分析消息被正常跳过；原有搜索/海报消息亦已随default队列消费。5条历史失败记录未删除或重新执行。本次启动后服务保持运行，电脑重启/进程退出后需重启；后续统一composer dev时避免重复启动同一套服务。未连接生产、不涉及COS费用或原图删除。

## 以图搜图索引补齐增量发布（2026-11-09，生产未执行）

同步PhotoProcessingService、PhotoSimilarityService及RepairImageSearchIndex后，按既有流程备份数据库并重启队列Worker。无需迁移。先运行`/www/server/php/83/bin/php artisan media:repair-search-index`盘点缺失索引数量，确认源图可读、PHP GD和内存/源文件读取费用后，再追加--apply补建；COS生产不要加--local-only。该命令只补公开图片缺失dHash，不生成相似候选或归档图片，不要用全库重复图治理代替索引修复。

本地已备份至storage/app/private/backups/before-search-index-repair-20261109-174056.sqlite，补建10项/失败0，公开图库44项索引全部就绪。原PID32320 Worker已通过queue:restart正常退出，替换为隐藏PID21708，沿用database/default,image-variants并保持运行。生产没有相应操作；历史空结果页需要重新选择文件查询。

## 2026-11-09累计整改生产更新统一步骤（以本节为准，尚未执行）

范围包括：首页精选相册文字分类/金色滑动标记/方向翻入及去箭头、相册列表缩小动效、普通评论与二级回复自动发布及敏感词拦截、白名单表情误判修复、回复默认折叠、敏感词后台纳管、新上传自动生成视觉指纹及旧图索引补建。若更早相册幻灯片/点赞分享/表情资产等未发布，必须随完整代码和静态资源一并发布。本地验证399项6564断言通过，不能视作生产已验证。

1. 本地检查git status/diff，暂存本轮app/resources/routes/tests/docs/public/stickers/douyin及锁文件、vite配置；若comment_likes迁移此前尚未提交也须包含。确认不包含.env、SQLite/storage、临时artifacts、依赖与本地build后提交推送main。不要git add .，不要覆盖生产数据库或COS对象。
2. 宝塔备份本站MySQL；服务器项目根目录先umask 022，再检查git status。记录旧commit并将.env/public/build备份到public之外的/www/backup/messi-releases/时间戳目录。目录chmod700、备份.env chmod600；不再让umask077影响后续构建。网站进入维护模式，在宝塔停止现有Worker并等待在途任务结束。
3. git pull --ff-only origin main；export PATH=/www/server/php/83/bin:$PATH，核对PHP8.3；composer install --no-dev --prefer-dist --optimize-autoloader，npm ci --include=dev，npm run build。缺少新CSS manifest项会500，须确认resources/css/page-transitions.css条目存在。保留437张本地表情及两个表情JSON清单、sensitive-lexicon完整目录。
4. 生产此前已确认PHP工作用户www:www。用root只调整bootstrap/cache和storage的所有权www:www，目录750/文件640；之后artisan维护命令都用runuser -u www -- /www/server/php/83/bin/php执行，避免root缓存权限不匹配。不要将全项目改777；生产.env不覆盖。代码与public/build依靠umask022生成可读权限。若仍有旧600文件，按之前权限修复章节处理；不扩开.env或备份目录权限。
5. 检查PHP8.3 CLI的GD和WebP支持，缺少先在宝塔启用，视觉指纹与查询依赖GD。清缓存后执行指定comment_likes迁移--path=database/migrations/2026_11_09_000001_create_comment_likes_table.php --force；已执行则无操作，本轮其他变更无新迁移。不可migrate:fresh/refresh、db:seed或批量rollback。
6. 用网站用户先执行moderation:import-sensitive-words检查生产连接和数量，再附加--apply导入。保留原词条/停用设置，新词有来源备注；已完成再次执行不恢复后台删除项。导入失败不要手动设置完成标记。生产计数不照搬本地16587+5。
7. 用网站用户执行media:repair-search-index只读盘点；确认存储为COS及缺失数量，评估源图读取流量、内存和耗时后再--apply。生产不要带--local-only。此操作只补公开图片dHash，不生成相似候选/分组、不去重归档、不改发布状态；失败按ID查日志，重跑会跳过已有索引。完成再盘点应归零。无需重复media:repair-variants --apply，除非另有缩略图缺失证据。
8. 依次以www执行filament:cache-components、config:cache、route:cache、view:cache。宝塔恢复原Redis Worker，建议命令保留原队列并含image-variants,high,default,low、sleep3/tries3/timeout120/max-time3600，原工作目录、运行用户/数量不变。Supervisor自动重启应开启；不改成database，不另起一份无守护终端Worker。恢复网站artisan up后确认守护进程持续运行，不是只保存配置。
9. 浏览器强制刷新验收首页Tab/四向翻入/无箭头、相册列表缩小、手机标题常驻，评论/回复立即公开、表情不误判、敏感词拒绝且输入保留、回复默认折叠，以及后台规则检索。以图搜图须重新上传原先搜不到的图片发起新查询；旧完成查询保存旧matches，不会因刷新重算。新上传验证三类任务自动done、perceptual_hash存在及前台可检索，自动发布仍取决于勾选与资料条件。查询公开状态/版权限制不放宽。
10. 看本次时间之后的新日志和队列失败，旧9月失败任务不自动重试；若进程停了先查Supervisor/权限/配置。生产.env保持APP_ENV=production和APP_DEBUG=false。失败先留错误、不执行reset --hard、不清库；代码回退须匹配对应build与依赖，保留新增词条、索引及评论点赞数据，不为了页面回退恢复整库。

本节仅编写教程并修正文档，不代表已提交代码、推送仓库或连接生产执行。启动生产Worker可能消费原积压并触发已勾选的自动发布；上线前应核对积压范围。

## 生产评论提交显示待审、刷新后公开的排查（2026-11-09）

用户提供生产截图：新评论先出现在“我的内容待审核”临时预览，刷新后变为公开。只读访问生产公开manifest及其实际Photos/Show共享JS，确认当时线上Show.vue_vue_type_script_setup_true_lang-CyHJldjt.js仍包含回复pending数组push，新版photoDetail/albumDetail局部reload逻辑缺失；入口Show-D8AB_AGj.js只是导入包装，检查时须继续读取共享chunk，不能仅按包装文件大小/名字判断业务版本。未登录生产或提交业务评论。

当前本地源码已采用公开成功后router.reload且不会新加待审预览，需保证两个前端源文件随提交推送并在生产拉取，再构建。服务器先grep pendingDiscussions.value.push（Photos/Show.vue）及pending.value.push（CommentThreadRow.vue），正常新版均无；两处应存在router.reload。若源码旧先修正代码发布，若源码新则维护模式下umask022执行npm run build，成功后以www清视图缓存并恢复访问。浏览器重新打开/强制刷新；若启用HTML/CDN缓存则定向刷新页面入口。不要通过清Laravel缓存、重启队列、再迁移或重新导入词库来替代前端构建。无代码修复、迁移或生产写操作。

## 后台布局样板发布补充（2026-11-10）

本次后台排版增加独立Vite入口resources/css/admin-layout.css，并由AdminPanelProvider渲染；生产更新时必须执行现有npm run build步骤，确认public/build/manifest.json包含该入口，再恢复访问。不要只上传PHP或Blade文件，否则可能出现找不到Vite资源入口的500。沿用已有维护模式、umask022、www运行缓存命令的发布流程。本批没有新迁移、不需重建缩略图、不需导入敏感词、不需批量处理图片；无队列业务代码变更。管理员审计结果列500和图片编辑相册关联既有异常未在本批修复，须单独安排。

后台专项修复补充（2026-11-10）：前述管理员审计500及图片编辑关联异常现已本地修复，随本次代码更新部署。修复是PHP表单/列配置，无新迁移、无词库导入或历史关联自动恢复。若与后台布局样板一起发布，仍必须构建admin-layout.css；不要因修复本身是PHP改动而漏掉上一批尚未部署的样式入口。历史已丢失相册/标签关系不应盲目批量重建。
后台第二批布局发布补充（2026-11-10）：本批仅Filament显示配置、Blade与现有admin-layout.css，沿用现有发布流程并执行npm run build。没有数据库迁移、队列任务代码变更或批量相似图处理需求，不应为验收自动启动“分析并重新分组”或“精确重复图自动归档”。
后台第三批发布补充（2026-11-10）：仅后台显示配置、Blade与现有admin-layout.css更新，发布继续需要npm run build并按既有流程刷新视图缓存。无新迁移、词库导入、队列业务变更，不应为验收自动发放勋章、采纳投稿、纠正归因或批量处理图片。

后台第四批发布补充（2026-11-10）：用户、赞助与日志资源仅修改Filament显示配置，无新迁移、支付/权限/队列业务变更。与前三批一起发布仍须npm run build，确认admin-layout.css入口并刷新视图缓存。验收只打开后取消，不应实际退款、核对支付渠道、强退用户会话或运行图片补处理来检查布局。

后台收口发布补充（2026-11-10）：最后一批仅在admin-layout.css增加原生登录页面板及44px触控尺寸；与前四批合并更新仍执行npm run build并核对manifest入口。没有新增迁移、身份认证、支付或队列调整；发布后可检查手机登录页、后台列表、编辑弹窗和系统设置保存区，不以真实退款/权限变更/批处理作为布局验收手段。

仪表板统计发布补充（2026-11-10）：本次新增Filament页面/Widget/Blade与admin-layout.css样式，仍需npm run build及既有配置/视图等缓存刷新流程，首次统计使用独立admin.dashboard.v1.*缓存键，60秒过期。无新迁移、队列任务或后台权限规则变更，不需要导入数据或重建图片。上线检查管理员四项概览、待办筛选跳转、入库状态及最近记录；编辑员不得看到用户/审核运维/审计统计。统计可能延迟一分钟，页面需刷新，不以执行重试、审核或真实退款验证数字。

图片录入入口调整发布补充（2026-11-10）：仅PHP后台动作及表单配置和相关测试变化，无新迁移、存储配置或处理队列变更。不需修复派生图、导入数据或清理历史记录。若合并此前尚未上线的后台布局/仪表板一起发布，仍执行原npm run build和缓存刷新流程，不能因本次为PHP改动而漏掉累计样式更新。上线检查仅有“上传图片”入口、支持单张/多张选择，编辑的文件名/存储Key/格式/大小/宽高只读，其他资料正常编辑。

相似推荐/查重简化发布补充（2026-11-10）：无新迁移、不清理旧分组/归档/OCR数据；更新PHP/Blade后按原流程刷新缓存，必须执行queue:restart或通过进程守护重启Worker，使新自动匹配和旧OCR/自动归档安全停用规则生效。沿用image-variants,high,default,low队列命令即可，无新增必需队列。queue.default=sync环境的图片处理会转database异步，需database default队列Worker及已有jobs表，不应把同步执行作为默认。

现有图片不会因发布代码而自动全库读取；Worker正常后在“相似图管理→更新推荐”统一补算一次，或“图片查重→开始检查”执行后台检查。这两个入口都会更新匹配数据，但不自动删图/归档；COS可能产生读取费用，入口有确认。以后新上传哈希成功自动接续匹配，不再逐图点击。检查完成不保证每张图都有推荐，前台仍仅显示符合公开/阈值/排除规则的结果。实际删除需人工选择确认，沿用档案删除策略，不直接清理COS文件，也不合并历史互动；受保护记录不可删除。若与前面累计后台样式一并发布，仍执行npm run build；本次未变更静态依赖。不要用旧自动归档入口或历史命令清理数据来验收。

人工推荐搜索功能删除发布补充（2026-11-10）：需同步PHP后台资源删除及前台Vue变更，并执行npm run build，按原流程清理/重建路由和视图缓存。若生产曾缓存Filament组件，执行PHP8.3 artisan filament:clear-cached-components，避免继续引用已删除的SearchRecommendationResource。无新迁移、无词库/图片处理/队列变更，不删除search_recommendations历史表或配置。上线检查后台“搜索运营”消失、旧URL404，前台搜索与自动热门词正常；人工推荐不再展示。

图片任务进度弹窗发布补充（2026-11-10）：本批新增2026_11_10_000001_add_progress_to_photo_governance_runs.php，仅向任务表增加total_count/processed_count，不删除历史数据。生产按既有维护/备份流程更新代码后，先用PHP8.3执行artisan migrate --force，再构建npm run build并刷新原配置/路由/视图缓存，最后queue:restart或重启守护Worker，使计数写入逻辑生效，再恢复访问。不得漏迁移直接提交新检查，否则新字段写入会失败。队列命令仍监听default等原队列，无新增必需队列。

验收两个按钮提交后自动出现当前任务进度；无Worker时提示排队原因；关闭可重开；完成或失败后保留明确反馈。检查时不会自动删除图片。当前本地已有任务#3在44/45张后失败，原因是#51无原图文件的档案；这是独立资料问题，不能通过假进度、标记成功或删除记录掩盖。生产环境若出现相同失败应核对提示的图片，不盲目套用本地ID或删除生产数据。本地用于验收的Worker只属于开发环境，不代表生产服务已启动。数据库备份及本地进程/日志留在scratch且不提交生产。

单图容错发布补充（2026-11-10）：此更新覆盖上文单张无文件档案造成整批失败的旧行为。新增迁移2026_11_10_000002_add_failures_to_photo_governance_runs.php（failed_count/failures），仅扩展任务记录。生产按原维护及备份流程更新代码后先执行PHP8.3 artisan migrate --force，构建npm run build，刷新缓存并queue:restart/重启守护Worker后恢复服务；若000001未上线则一并迁移。原守护队列命令不变。上线检查单图异常跳过、最终汇总/标题/原因及精准档案入口，不自动删除或批量改动图片。已有失败任务保留历史；本地任务#4已从44/45续跑为45/45、成功44异常1，不代表生产任务状态。生产未部署。

数据库锁冲突修复发布补充（2026-11-10）：本批仅PHP匹配服务、任务异常分类和测试变更，无新增迁移或静态资源；若合并前批仍按累计迁移/构建要求执行。部署后queue:restart或重启守护Worker加载新代码，原队列命令无需改变。生产MySQL和本地SQLite均沿用框架并发错误识别及最多3次事务重试；未验证生产实际锁冲突，不更换生产数据库或批量重跑图库。旧任务异常是历史快照，不自动清空；需要时发起新检查。

同标签随机推荐及后台相似推荐删除发布补充（2026-11-10）：本批无新迁移，不删除历史相似候选、分组、任务及图片文件。与此前累计修改一起发布时仍执行尚未上线的迁移；本批必须npm run build，使新的suggestions数据字段与Vue模块同时上线，避免后端/旧前端字段不一致。维护期间更新代码，按原流程刷新路由/配置/视图缓存，并执行PHP8.3 artisan filament:clear-cached-components清除已删除的相似图管理资源缓存；queue:restart或守护重启使旧recommendations/groups任务安全停用，原队列命令不变。查重仍需原哈希/匹配处理，不删除similarity类型任务及其算法服务。前台新推荐无需重新分析图片/回填相似关系，仅使用已有标签。上线检查图片与相册详情“你可能还喜欢”、无结果不显示，后台旧相似图管理地址404、图片查重及进度正常。本地已清组件缓存及重启一个Worker，不代表生产已更新。

## 2026-11-10累计发布准备清单（最终规则，尚未部署生产）

此节统一此前多次增量说明，以“同标签随机推荐替代相似图推荐”为最终产品行为，不再要求在相似图管理点击更新推荐。

本地当前分支main，最近已提交版本abec648（调整图库筛选栏及以图搜图入口）；本轮后台整改、新仪表板/查重资源、两项迁移和同标签推荐等仍在工作区，尚未提交发布。必须先审查并将必要源代码、新文件及已删除旧资源纳入同一提交，推送部署分支后生产才可拉取；单独在服务器git pull不能取得未提交代码。禁止整体暂存.scratch/artifacts，避免带入SQLite备份、运行日志、截图及临时诊断脚本；不提交.env、storage、vendor、node_modules或public/build。composer/package锁文件本轮无变更，依然用install/ci而非update，重新生成优化自动加载以纳入新后台类。

累计上线范围：
- 后台全资源/设置弹窗排版、响应式、仪表板统计和权限过滤；管理员审计500及图片编辑相册/标签误清空修复。
- 图片管理取消无文件“创建图片”，统一“上传图片”，系统维护的文件字段只读；OCR新增入口和执行停用，历史数据保留。
- 删除搜索运营/人工推荐词，保留自动热门词和正常搜索。
- 图片查重独立页面、真实进度弹窗、成功/异常/结果汇总、单图失败跳过、标题/文件名/精准入口，以及数据库锁冲突有限重试。
- 删除后台相似图推荐管理；图片/相册详情改“你可能还喜欢”，任意同标签、随机最多8张、公开过滤/缩略图/普通详情链接，无结果隐藏及评论满宽。历史相似关系只供查重兼容，不承担前台推荐。

本批必须执行的两项新增迁移：2026_11_10_000001_add_progress_to_photo_governance_runs.php和2026_11_10_000002_add_failures_to_photo_governance_runs.php，仅为photo_governance_runs增加total_count/processed_count/failed_count/failures。生产执行migrate前看migrate:status；如还有更早未执行项，核对后按累计发布处理，不假定只有这两项。不执行migrate:fresh、db:seed、回滚或数据清理。

发布顺序：先备份MySQL及旧版本/旧build和生产配置，记录生产提交；维护并平滑停止宝塔Worker，确认在途任务结束；干净工作区git pull --ff-only；固定PHP8.3路径/PATH，安装锁定依赖及重建自动加载；按原规则修正bootstrap/cache和storage的www:www所有权/目录750文件640，随后artisan用www执行；清旧组件及应用缓存、执行待执行迁移；npm ci --include=dev及npm run build必须成功，manifest同时包含resources/css/page-transitions.css和resources/css/admin-layout.css；以www重建config/route/view及需要的Filament缓存；恢复原Redis守护Worker、恢复网站并验收。root构建使用umask022，保留生产.env，不把备份目录的限制权限用于应用缓存。PHP8.3及www:www已经由生产输出确认，无须每次重复探测版本/用户。

守护命令保持：/www/server/php/83/bin/php /www/wwwroot/img.leomessi.cn/artisan queue:work redis --queue=image-variants,high,default,low --sleep=3 --tries=3 --timeout=120 --max-time=3600。不改database，不额外另开终端Worker；本次无新增队列。更新后守护进程须重新启动以加载任务代码。

本次不需要重复敏感词导入、media:repair-variants --apply、media:repair-search-index --apply或全库图片扫描来让新标签推荐生效，不清空历史失败任务。标签推荐不需要相似度回填；若另有索引/缩略图缺失证据，另行处理。

验收：前台图片/相册当前图片的推荐任意同标签、排除自身、不超过8张，点击进入正常详情、无结果无占位/空白侧栏；搜索正常且无人工推荐；后台布局/统计、审计200、图片关联保存、上传入口正常，相似图/搜索运营旧入口404；查重入口及任务进度正常。COS派生和上传异步链路用授权测试文件验收，不以实际删除生产图片检查按钮。本地最近全量433项6886断言、最终相关49项690断言及构建通过，不能替代生产验收。数据库迁移均为新增列，需回退代码时优先恢复配套旧源码/build并保留新增列，不盲目回滚整个迁移批次。
# WordPress 相册引用增量部署（2026-11-11，待生产联调）

2026-11-13AVIF发布：用户已在图库桶创建gallery_thumb_avif和gallery_display_avif，分隔符保持/。代码由用户提交/推送后，图库服务器正常Git拉取；本次新增config/media.php且前端增加回退模块，需要以既有PHP8.3/www发布流程重建config缓存并执行npm ci --include=dev、npm run build（构建成功再切换），不执行迁移或重新处理图片。默认启用，无需填密钥或重建令牌；需要关闭时在服务器.env加入COS_AVIF_ENABLED=false并config:cache。更新WordPress插件chajian/messi-album-1.2.0.zip、选择替换，缓存按版本自动刷新；清理整页缓存并预览。检查缩略图/大图请求分别以/gallery_thumb_avif及/gallery_display_avif结尾且Content-Type为image/avif；旧浏览器/样式失败回退原WebP。实际图库图片域名cdntu.leomessi.cn已单图验证成功，旧站cdn.leomessi.cn同样式404，不擅自套用到原生历史文章。COS样式请求可能产生处理/流量费用，本次不新增对象、不覆盖原图、不改防盗链；图片实际清晰度须由站长用真实相册确认。

本轮无需迁移、图片搬迁、历史文章替换或COS配置调整。先部署图库接口代码，再安装插件；未部署接口时插件不能读取相册。图库APP_URL应为`https://img.leomessi.cn`，反向代理需正确识别HTTPS。

代码统一通过Git发布，不手动逐文件上传：本地提交并推送本次接口、插件及安装包；服务器进入`/www/wwwroot/img.leomessi.cn`，先执行`git status --short`确认没有待保护的本地改动，再执行`git pull --ff-only`。如拉取提示冲突或本地修改，先处理原因，不使用强制覆盖。已有生产`.env`保留，令牌只在服务器生成配置，不进入Git。插件ZIP随仓库更新，WordPress后台安装该ZIP即可。

1. 在图库服务器执行`php artisan wordpress:album-token`，生成明文令牌及`WORDPRESS_ALBUM_TOKEN_HASH`。只把哈希填入图库`.env`，明文只交给WordPress插件设置；不要提交代码、粘贴聊天或截图分享。该命令不自动改配置，不访问COS。
2. 执行`php artisan config:cache`和`php artisan route:cache`。哈希留空时接口拒绝访问，替换并重建配置缓存可撤销旧令牌。若服务器反向代理移除了Authorization头，应修正转发设置，不把令牌改放URL。
3. WordPress后台→插件→安装插件→上传`chajian/messi-album-1.0.0.zip`→启用。设置→梅西图库相册，填写图库域名和明文令牌并测试连接。亦可在服务器wp-config.php中配置MESSI_ALBUM_TOKEN，勿在浏览器输入或公开文件保存。
4. 使用一篇草稿测试真实分享链接读取、分页总数、选图排序、列数/说明、再次编辑、手机及灯箱；区块编辑器使用图库相册面板生成短代码并粘贴到短代码区块。短代码绑定本篇文章，不能直接跨文章复制引用。
5. 确认WordPress未新增媒体附件且WPCOS未收到新上传；测试Galleria/B2不会重复接管。图片直接走图库现有地址，应覆盖实际图片域名的Referer防盗链。现有白名单包含*.leomessi.cn及sozl.cc，是否移除后者另行核实；不直接修改共享桶。
6. WordPress仅Redis Object Cache不等于整页缓存。若主题、服务器或CDN缓存HTML，必须设置合理期限并验证图片下架后的清缓存流程。缩略图及展示图皆需可从WordPress加载；拒绝空Referer可能影响直接开图和第三方预览。
7. 回退：停用WordPress插件会停止渲染其短代码，已有原生相册不变，重新启用恢复；图库清空哈希并重建配置缓存可关闭接口。不删除图片或文章meta。

独立测试仅证明WordPress核心及插件行为，不代表B2 PRO 5.8.0/Galleria/WPCOS生产兼容或防盗链已完成。未来升级WordPress先复跑chajian/tests蓝图和HTTP检查；明确preferredVersions，不能只依赖Playground CLI --wp/--php显示值。

## WordPress连接401的诊断（1.0.1）

相册样式1.1.0更新：在WordPress后台上传chajian/messi-album-1.1.0.zip，选择替换当前同名插件；原设置、令牌和文章引用保留，旧文章自动切换为大图幻灯片，无需重新插入。清理主题/整页/CDN页面缓存后预览原测试文章，核对大图、前后箭头、底部缩略图、展开及手机效果。本次展示变更不要求图库迁移、重新生成令牌或改COS，兼容原有相册接口；诊断接口更新可按独立需求通过Git发布。禁止上传chajian/tests到WordPress插件目录。

先在图库目录以www执行`/www/server/php/83/bin/php artisan config:cache`后重测，不重新生成令牌。如果仍失败，用户自行Git提交/推送和生产拉取本次诊断更新，并用chajian/messi-album-1.0.1.zip覆盖更新原插件，保留设置与文章引用。新提示区分：wordpress_not_configured为运行配置未加载有效哈希，wordpress_token_missing为未收到Bearer身份头，wordpress_token_mismatch为收到的令牌与运行配置不一致。仅实际缺头后再检查反向代理及PHP请求头转发，不修改COS防盗链、不把令牌放进URL。

执行`/www/server/php/83/bin/php artisan wordpress:album-check`只输出配置格式、缓存状态、环境文件与运行值是否一致，可安全反馈输出；不要发送.env、令牌、哈希或带Authorization的完整请求。WordPress中MESSI_ALBUM_TOKEN常量会覆盖后台填写值。密码框保存后显示空白是正常隐藏行为，留空保存会保留已存令牌；不据此判断保存失败。

## 2026-11-12本批生产更新流程

发布范围：已确认的支持本站/致谢墙正式页，后台八维分类多选与三类快捷新增、时间选项降序、列表20/50/100、上传逐张/批量标题及默认折叠。此批无新增迁移/依赖，无需执行migrate、Seeder或历史图片补生成。前台页面有变化，必须重新npm run build；本地Worker恢复不属于生产代码变更。

本地先按文件选择提交并推送main，确保新文件app/Filament/Forms/CategoryOption.php入库；支持页/致谢墙及其预览路由若一并提交，应包含对应Preview.vue。不要把.scratch/artifacts、.finesse、.taste-skill、.env、SQLite或本地上传图加入提交；工作区另有WordPress插件修改，按其独立发布范围处理，不自动混入图库页面发布。

生产先宝塔备份数据库/网站，进入/www/wwwroot/img.leomessi.cn，umask 022，git status --short确认无待保护改动，git rev-parse HEAD记录旧版本。暂停现有队列守护进程，以www执行PHP8.3 artisan down；git pull --ff-only origin main，确认新分类表单文件存在；npm run build，检查public/build/manifest.json同时含resources/js/app.ts、resources/css/page-transitions.css、resources/css/admin-layout.css及对应构建文件。构建失败不继续开放网站，不用清缓存代替构建。

修复限定目录权限：storage/bootstrap/cache归www:www，目录775、文件664；public/build目录755、文件644。随后以runuser -u www -- /www/server/php/83/bin/php artisan依次执行optimize:clear、config:cache、route:cache、view:cache。宝塔重启现有PHP服务刷新OPcache；artisan up后启动原有队列守护进程。无需修改守护命令、.env存储或COS配置。

验收前台支持页/致谢墙桌面及手机、后台新建/编辑相册多选回填与时间排序、列表默认20、上传命名默认折叠；用少量真实图片验证命名、处理任务和自动发布（仍受分类/版权/派生图条件约束）。若500，获取最新时间对应的日志而非旧堆栈；tail -n 100 storage/logs/laravel.log，检查manifest或权限实际报错后处理，不强制覆盖服务器文件。此文仅为更新教程，尚未连接或部署生产。
## 2026-11-12事件日期年份精度生产部署

此批新增EventDate.php和2026_11_12_000001_add_event_year_to_photos.php，必须随图片模型、上传/编辑、公共详情/列表及PublicTimeline服务一并提交，不能只更新表单。无依赖或前端源码变化，不需要npm构建、安装依赖或重生成图片。

先在本地按相关文件提交推送main，排除独立WordPress工作区及临时文件。生产宝塔备份数据库后，暂停现有队列守护；项目目录内记录旧git版本、确认工作区干净，以www执行artisan down，git pull --ff-only origin main。再以runuser -u www -- /www/server/php/83/bin/php artisan migrate --path=database/migrations/2026_11_12_000001_add_event_year_to_photos.php --force新增可空事件年份及索引，不回填历史日期。成功后以www执行optimize:clear/config:cache/route:cache/view:cache，重启现有PHP服务刷新代码缓存，artisan up并启动原守护进程。任一步失败保留维护状态，不继续恢复网站或强制覆盖代码。

验收上传相册/标签左右排列、输入完整日期/仅年份、批量更新指定图片、年份图片进入相应年份而不进具体月份；生产真实图片改日期前先选测试记录，不执行全库批量覆盖。只知年份保存为event_year，event_date为空；旧完整日期保持不变。不要migrate:rollback删除已填的年份字段。此处仅更新操作教程，未部署生产。
## 2026-11-12相册拖动排序与放大关闭增量部署

本批无数据库迁移/依赖变化，必须重新npm run build。按清单提交AlbumResource/ManageAlbums/PublicAlbumIndex、Photos/Show.vue和Show.css、Albums/Show.vue、新增useLightboxBackdrop.ts及测试/现有文档；不要混入独立WordPress插件改动和本地截图。生产先备份并确认git工作区干净，以www执行artisan down，git pull --ff-only origin main，npm run build，检查manifest含app.ts/page-transitions.css/admin-layout.css及文件存在；构建失败保持维护状态。public/build目录755、文件644，缓存命令以www执行optimize:clear/config:cache/route:cache/view:cache；宝塔重启网站PHP服务刷新OPcache后artisan up。无需执行本批不存在的新迁移或历史图片修复。

Ctrl+F5后验收后台调整/完成排序入口，新相册置前及前台默认顺序；只选测试相册验证拖动，因为顺序影响前台。图片详情和相册放大页点图不关、点留白关闭、箭头仍可切换，手机亦核对。前一批事件年份迁移若尚未上线，仍须先按前一批教程执行，不能以本批无迁移替代。此处仅教程，未实际部署生产。
## 2026-11-12错误页部署补充

提交bootstrap/app.php、resources/js/app.ts、resources/views/errors/archive.blade.php、app/Console/Commands/BuildErrorPages.php、public/errors目录及测试/文档。无迁移；必须npm run build，静态页已生成，若修改模板先本地php artisan errors:build重新生成再提交。生产以www清视图缓存并刷新PHP代码缓存。不要把APP_DEBUG=true用于生产错误页展示。

截图中的Nginx原始404不一定经过Laravel。若生产普通地址的404仍为Nginx白页，先备份宝塔站点配置，检查并替换既有error_page（不要重复定义404）；可配置error_page 404 /errors/404.html;，error_page 500 502 504 /errors/500.html;，error_page 503 /errors/503.html;，并保证location ^~ /errors/ { try_files $uri =404; }在本站public根目录读取静态文件。PHP location的fastcgi_intercept_errors应为off，避免替换Laravel或API JSON错误。还需核对应用路径是否通过try_files $uri $uri/ /index.php?$query_string;到Laravel，不能用错误页设计代替修复路由。具体配置须与现有宝塔PHP include/重写文件核对，本文未直接读取或修改生产配置。先nginx -t成功，再宝塔重载Nginx；验证不存在URL返回404、API仍JSON、正常页面和静态资源不受影响。
## 2026-11-12头像同步修复增量部署

本批仅发布User.php、UserCenter.php、UserCenterNav.vue/UserCenterNav.css及头像回归测试/相关文档；错误页及WordPress修改属于其他未提交批次，不用git add .混入。无迁移/依赖，原头像保留，无需重新上传。生产备份、确认工作区干净，以www执行artisan down后拉取main，npm run build并检查manifest入口/生成文件；构建失败不开放网站。public/build目录755文件644，以www重建optimize/config/route/view缓存，宝塔重启网站PHP服务后artisan up。Ctrl+F5核对个人中心导航、资料页及Filament右上角同一头像，图片URL应为/storage/avatars/...或配置CDN地址，不是站点根/avatars/...。无须修改存储模式、COS权限或重新生成头像；实际生产尚未部署。

## 2026-11-14 投稿与图片管理修复发布

本轮包含投稿资格/待审导航徽标、仪表盘提醒、投稿自动上传/多选/新增标签/居中反馈、来源选填、发布分类必填、采纳自动公开、私有预览和默认审核原因、单张/批量删除及投稿重投去重占用修复、批量审核版本快照。新增PhotoDeletionService必须提交。无新依赖/数据库迁移，需npm run build并检查三入口manifest，public/build目录755文件644；artisan以www执行optimize/config/route/view缓存，重启网站PHP服务。本次ImportPhotoSubmission及服务有改动，必须在宝塔重启现有队列守护加载新代码，不修改原监听命令，避免沿用旧Worker使采纳仍草稿。恢复网站后验证投稿分类/标签自动上传/审核单条及批量后公开、受保护删除明确提示、已删图重投可采纳及导航计数。历史已采纳草稿不由本批自动批量公开，不重建缩略图，不操作旧失败队列。

## 2026-12-06 全后台管理表格分页统一部署

本批替代尚未提交的仅图片管理分页方案，发布AppServiceProvider.php、admin-layout.css、resources/views/vendor/filament/components/pagination/index.blade.php及AdminPaginationTest/PhotoManagementTest和本文。新Blade模板必须入库，不能只提交CSS；不提交前轮已取消的photos.blade.php或图片页专属跳转方法。开发进度文件混有其他未发布内容，按独立范围另行提交。

先按明确文件清单提交并推送main。生产备份网站、进入/www/wwwroot/img.leomessi.cn，umask 022，git status --short检查，git rev-parse HEAD记录旧版本，再git fetch origin main及git diff --name-only HEAD..origin/main核对；保留未跟踪备份/验证文件，不强制覆盖本地修改。git pull --ff-only origin main后执行npm run build并确认构建成功，检查manifest中的app.ts、page-transitions.css、admin-layout.css三个入口；新模板需存在。构建目录755、文件644，以www执行PHP8.3 artisan optimize:clear、config:cache、route:cache、view:cache，任一步报错停止并排查；宝塔重启网站PHP8.3服务刷新OPcache。无数据库迁移/依赖变化，不执行migrate、安装依赖或重建图片。

Ctrl+F5后核对图片管理、上传任务、相册管理、图片查重和评论审核，以及其他有分页的后台表格；验证首页/上一页/下一页/末页、输入页码回车、越界中文提示、每页数量和搜索筛选保留。空列表不显示无意义的翻页；仅一页时四个翻页按钮禁用。简单/游标分页因没有总页数保留原生控件。此文仅提供教程，尚未部署生产。

## 2026-12-06 移动端后台批量上传防护部署

本批仅发布app/Filament/Resources/Photos/Pages/ManagePhotos.php、tests/Feature/PhotoManagementTest.php和本文。后台多选上传改为文件名列表、逐张临时传输，去除命名区重复原图预览，禁用遮罩/ESC误关闭，保留主动取消、重排和批量/逐张命名，单张上限与默认临时上传一致为12MB。不修改管理员/编辑员权限。角色同批108张后端选图及临时上传HTTP已验证；不代表真实手机原图或生产环境已通过，录屏具体重载根因仍未确认。

本地按以上3个文件提交推送。生产备份网站，项目目录内umask 022，git status --short、git rev-parse HEAD、git fetch origin main及git diff --name-only HEAD..origin/main核对版本与范围，再git pull --ff-only origin main。保留未跟踪备份/验证文件，不强制覆盖服务器修改。若差异仅本批3文件，不运行npm构建、安装依赖或数据库迁移。以www执行PHP8.3 artisan optimize:clear、config:cache、route:cache、view:cache，任一步失败先停止；宝塔重启网站PHP8.3服务。

手机关闭原上传弹窗并刷新页面，重新打开上传，确认出现文件名列表/12MB说明，选图后不再生成原图预览。用原编辑员、原手机原浏览器先验证少量，再验证40张；如需验证录屏同批108张，可在确认前两轮稳定后继续，不把多次重新上传到正式图库作为必须验证方式。仅选图与等待临时传输即可检查重载，不必点击开始上传重复入库。大量文件串行传输更慢；保留文件进度/失败状态。若仍白屏重载，记录时间、数量、体积并结合生产请求日志继续定位，不将本批防护宣称为已确认解决设备异常。

## 2026-12-07 增量查重发布注意事项

本批新增database/migrations/2026_12_07_000001_add_incremental_duplicate_tracking.php，增加photo_analysis_results查重时间/算法版本及photo_governance_runs目标清单/模式，不回填历史完成状态、不删除数据。必须一起部署模型、PhotoSimilarityService、PhotoProcessingService、ProcessPhotoGovernance、后台ManagePhotoDuplicates及相关测试。生产备份数据库/代码后进入维护并暂停原有队列，在拉取代码后以www运行PHP8.3 artisan migrate --path=database/migrations/2026_12_07_000001_add_incremental_duplicate_tracking.php --force，成功再以www清理并重建缓存、重启网站PHP及原队列进程，恢复网站；无需npm构建或依赖安装。迁移前不可让新代码处理请求或队列；旧worker必须退出，否则新图不会自动排队查重。不要在生产运行测试用的migrate:fresh。

上线首次默认增量会覆盖尚未标记的历史图库，只需完成一次；新上传图片指纹完成后自动排队。默认增量包含失败和换图失效图片；全量用于维护，失败重试取最近任务的失败清单。历史已运行任务photo_ids为空则沿用旧全库游标，尚未完成的旧任务不会被本迁移假定成功。测试结果不代表生产耗时，建议用同一批固定样本检查新增/历史匹配及查询开销，保留人工审核决定；不自动删除或归档图片。

## 2026-12-07 WEB相册双模式及幻灯片箭头合并部署

范围：resources/js/components/AlbumThumbnailGrid.vue、AlbumViewMode.vue，resources/js/pages/Albums/Show.vue、Slideshow.css，resources/js/pages/Photos/Show.vue、Show.css，tests/Frontend/AlbumGrid.test.mjs及现有进度、页面规格和本运维文档。Photos/Show.css中两处通用active规则排除album-slide-arrow，防按下位移造成按钮上半部点击失效；不能漏发该文件。包含网格分批显示、模式记忆与定位、单层按钮和移动端紧凑抬头。无本批数据库迁移/依赖/队列变更。

本地仅按上述10个文件清单git add，核对暂存清单与diff check后提交推送main，不混入WordPress插件、小程序、本地截图/测试数据库。生产先记录HEAD并备份当前public/build和网站；git fetch origin main及git diff --name-only HEAD..origin/main确认实际待更新范围，未跟踪备份/验证文件保留。若包含其他历史更新，按对应批次补充步骤，本批无迁移不代表所有历史批次都无迁移。

仅本批更新时：以www执行PHP8.3 artisan down，git pull --ff-only origin main，umask 022后npm run build并确认成功。public/build目录755、文件644；以www执行PHP8.3 artisan optimize:clear/config:cache/route:cache/view:cache。任一步失败停止，构建失败不恢复网站、不用旧manifest冒充更新。宝塔重启网站PHP8.3服务后以www执行artisan up。无需npm升级、composer install、migrate或批量重建缩略图。构建成功必须在恢复网站前确认。

浏览器强制刷新后验收：箭头上/中/下位置连续点均切换，序号/地址变化；相册幻灯片/缩略图切换与当前图定位正确；网格往下自动追加，返回保留位置；桌面控件等高且抬头不跳动，手机标题旁数量及同排紧凑工具栏、三列小图，说明有内容才显示。此次仅教程，尚未实际提交或部署生产。
2026-12-08 批量移动相册增量部署：本批发布app/Services/PhotoBatchOrganizer.php、app/Filament/Resources/Photos/PhotoResource.php、tests/Feature/PhotoManagementTest.php及现有进度/本运维文档，共5文件。追加关联改为事务内仅保留目标相册，解除选中图片全部原有关联；历史已追加记录不自动调整。生产先备份并核对HEAD到origin/main实际差异，再进入维护、git pull --ff-only origin main，以www和PHP8.3清理重建optimize/config/route/view缓存、宝塔重启网站PHP8.3后恢复网站。本批无迁移/依赖/前端变更，不需要npm run build；若夹带前批相册双模式前端代码则仍需按前批教程构建。保留未跟踪备份，不强制覆盖服务器修改。先以一张确认可调整相册的图片验证移动后仅属于目标、未选中图片不变，再批量使用；这是相册关系替换，操作前确认目标。未实际提交部署生产。
