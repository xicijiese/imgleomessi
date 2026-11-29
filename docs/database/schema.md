# 数据库设计文档

2026-11-23 T24无新迁移：复用share_links既有字段，channel=mini_friend，reuse_key按AppID/环境/站点/账号/目标隔离；poster_fingerprint另含主题和素材，海报文件私有；能力凭证哈希仅缓存30分钟。mini_config新增sharing配置域，WEB settings与网站海报不覆盖，未执行现用或生产迁移。详见小程序追踪表1.171节。

2026-11-23本轮无迁移。site_info同schema_version=1向后兼容新增recruit_intro/recruit_conditions；旧发布快照只对这两个新增可选字段补内置值，原必需字段损坏仍拒绝。邮件功能默认关闭，不创建新待验证记录、不修改已有email/email_verified_at；协议与账号数据保留。见小程序追踪表V3.58第1.170节。

2026-11-23 T23：无新迁移，复用mini_config_states/versions，scope=site_info、schema_version=1保存小程序九字段说明草稿/发布历史，网站settings和协议版本/同意表不改。协议公开DTO增加effective_on/published_at；未知字段不公开。后台真实Livewire与协议历史回归通过，详见追踪表V3.56第1.168节；现用/生产未操作。

2026-11-23 T21本地开发完成，见独立追踪表V3.54第1.166节：后台旧表单版本保护/可信标记/头像提交后清理及旧库兼容通过；SQLite51项439断言、MySQL8项兼容、15组双进程竞争通过。14/33＝42.4%，下一项T22；实际投递/云审核、集中设备和正式环境明确保留T29/T30，不冒称已验，不阻挡后续功能开发。无现用/生产操作，8017保留。 本轮无迁移；沿users.profile_version及既有验证标记，旧结构缺新字段时后台保持可编辑。并发验证为本机MySQL8.4.3，不替代目标8.0正式兼容。

2026-11-23 T21补充：本轮无新表/迁移。邮箱待验证凭据沿现有Cache加密保存20分钟（令牌摘要、新旧邮箱、本人绑定及session_version），新申请覆盖，GET只展示、POST锁内消费并改users.email/email_verified_at及profile_version；手机号手填清验证标记。头像沿users.avatar_url及profile_version，事务成功后清旧文件/回滚清本人孤立新文件。实际网站/生产库未操作，见小程序追踪表V3.53第1.165节。

2026-11-20 T18：新增2026_11_20_000001_add_mini_report_tracking，仅隔离测试库执行。reports追加可空submission_channel varchar(16)索引、mini_request_id char(36)，user_id+mini_request_id唯一；旧记录NULL，有追踪数据禁止down丢历史。实际网站、8017与生产未执行；旧后台缺列防护，小程序写入缺列明确503。见追踪表1.147节。

2026-11-20增量：2026_11_19_000003_add_channel_to_user_login_histories追加可空channel及索引，服务器标mini/web/web_admin，旧记录NULL不推测；已有渠道历史拒绝删列回退。既有session_version用于改密/重设/撤销，remember_token轮换，不清除WEB2FA。8017私有测试库已备份后执行账号/渠道迁移，8000与生产未执行；MySQL8.4.3最终106项609断言通过。详见追踪表V3.20第1.132节。

2026-11-19并发验证补充：独立MySQL 8.4.3、共享文件缓存与两个独立PHP进程完成五类注册/绑定/挑战复用竞争，每类三轮，共15组全部通过。唯一关联/令牌、两份同意归属、失败无多余用户及旧账号字段保持均核对通过。未新增业务迁移或修改现用库；Redis与目标MySQL 8.0仍待验证，详见独立追踪表V3.19第1.131节。

2026-11-19验证补充：账号及协议日期修订迁移已在新建本地MySQL 8.4.3隔离库执行，账号/协议/WEB兼容83项467断言通过，包含旧用户字段保留及使用后禁止破坏性回退；实例已停止。实际8000/8017/生产库仍未执行这些迁移。目标MySQL 8.0及多进程锁竞争仍须验证，不将单进程测试当并发证明。详见小程序独立追踪表V3.18第1.130节。

## 当前：小程序recommendations配置范围已实现（2026-11-19，本地未发布）

不新增表/字段，沿用mini_config_states/mini_config_versions，scope=recommendations、schema_version=1。payload为categories八项slug/enabled有序数组及gallery/albums/topics置顶数组；gallery项仅id（图片UUID），albums/topics项id（内部slug）与x/y整数0—100。外链、重复、未知字段拒绝；后三分类启用草稿可保存但发布须前台样板确认后解锁。发布重新核公开目标与A02数量；A02/A03事务按lists→recommendations锁序互相校验，草稿不充当公开配置。版本/审计规则沿用；私有验收两范围已恢复，生产未操作，见V2.99第1.111节。


## 当前：小程序lists配置范围已实现（2026-11-19，本地未发布）

沿用mini_config_states/mini_config_versions，不新增表或字段。新增scope=lists，payload含gallery/albums/topics/album/topic各per_page，gallery/albums另含sort；其余字段拒绝，schema_version=1。初值20/12/6/20/12，限1—40/24/12/40/24；版本锁、审计、上一版载入草稿后再发布，home范围独立。五个公开读取接口仅消费发布快照，不返回草稿。隔离验收lists范围已恢复原快照，生产未操作；详见追踪表V2.98第1.110节。


## 当前：原本地配置表已补建（2026-11-18，线上未操作）

用户8000后台连接原database/database.sqlite，因缺小程序配置表500；现按独立追踪表V2.87第1.99节，在在线备份及旧库回归通过后，仅执行2026_11_17_000001迁移。原本地现65表/55迁移，两mini配置表0行；旧63表结构一致，61表数据哈希相同，仅缓存和迁移登记变化，业务数据未改。原账号/网站配置未替换，8017隔离副本演示内容未导入。生产未部署或迁移，不据本地结果推断线上状态。下方旧“原本地未迁移”保留当时事实，以本节为当前依据。

## 当前首页配置增量已写入代码（2026-11-17，原库/生产未迁移）

追踪表V2.70第1.83节：新增2026_11_17_000001_create_mini_config_versions，创建mini_config_states（scope主键、draft JSON nullable、draft_revision默认0、published_version nullable、updated_by外键SET NULL、timestamps）及mini_config_versions（scope/version联合唯一、schema_version默认1、payload JSON、actor_id SET NULL、created_at）。仅使用home范围实现首个切片，不提前建立空用户/令牌/协议表。公告、轮播、快捷入口、菜单和已有专题引用均在首页快照中，不另建重复图库。

旧settings及用户数据不改。保存草稿不动公开指针；发布锁state校验版本及目标、插入快照后改指针；恢复重验再发布新版本。有发布记录时down明确拒绝删除历史，失败关闭新入口/前滚修复。

迁移已在内存SQLite、全新MySQL8.4.3及私有开发库副本通过；合成MySQL业务表由63增至65。当前代码迁移文件55项（原54+新增1），原生产备份/原本地库仍54项，不在原库偷偷执行。生产8.0.45部署/锁耗时及后续回归未验。完整任务3/33≈9.1%、5进行中/25未开始；不把配置表存在当小程序功能已完成。

## T04增量结构与默认值定案（2026-11-17，方案完成，未向应用库迁移）

本节配合追踪表1.82，是所属切片编写正式migration的输入，不在当前阶段批量建空表。恢复自真实备份的独立副本通过19项实验；原本地/生产库未改。测试库临时DDL不作为正式migration发布。

| 承载/切片 | 字段、默认与约束 | 兼容和失败处理 |
|---|---|---|
| users / T11—14 | email保留varchar255与唯一索引，仅改nullable；password非空哈希保持；phone既有varchar20 nullable unique保持；新增phone_verified_at timestamp nullable、phone_verification_source varchar32 nullable，均NULL；profile_version unsigned int默认0；registration_channel varchar16 nullable | 历史渠道未知不回填；手填新旧号码不补可信；改手机号清可信时间/来源。session_version已存在默认1，不重建、不重置。资料更新按旧版本条件递增；未命中返回冲突，正式409待接口验收 |
| wechat_mini_bindings / T11—12 | bigint主键；user_id同users.id；appid varchar32 ASCII/BINARY、openid varchar128 ASCII/BINARY非空；unionid varchar128同编码可空；timestamps；唯一(appid,openid)/(appid,user_id)，user外键RESTRICT | unionid仅辅助，不单独唯一、不自动合并；一账号在同一小程序单微信关联。解绑事务撤相关令牌后删除当前绑定，用户/互动不删，保留脱敏审计；历史关系由审计追溯，不在活动绑定表堆重复行 |
| personal_access_tokens / T11 | 正式采用安装版本Sanctum标准migration结构：tokenable morph索引、name、token固定64摘要唯一、abilities/last_used_at/expires_at/timestamps；追加mini_binding_id nullable外键RESTRICT、user_session_version unsigned默认1并显式取签发时当前值 | 不自建JWT或明文token表；实验结构仅验证约束，正式须以实际安装Sanctum版本迁移为准。小程序签发必须有绑定/过期时间，既定建议7天；过期重走微信流程，不建刷新token体系。不得仅依赖DB默认版本1签发令牌 |
| mini_config_states / T06 | scope varchar40主键；draft JSON nullable；draft_revision unsigned默认0；published_version unsigned nullable；正式追加updated_by nullable外键、timestamps | scope限定home/lists/recommendations/appearance/base，不开放任意客户端传入配置域；旧WEB settings group/key保持。草稿条件更新版本；发布事务校验编辑版本及原发布指针，陈旧写入拒绝 |
| mini_config_versions / T06 | bigint主键；scope varchar40、version unsigned非空且联合唯一；schema_version unsigned smallint默认1；payload JSON非空；actor_id nullable外键SET NULL；created_at | 快照应用层只增不改；恢复旧版本先重新校验公开媒体/目标及字段版本，再生成新发布版本，不覆盖旧历史或直接倒拨指针 |
| mini_agreement_versions / T06/T11/T23 | bigint主键；channel varchar16/type varchar32/version varchar32非空联合唯一；content LONGTEXT非空；content_sha256 char64；published_at nullable | 仅接受后端允许的类型和渠道；草稿不可同意；已发布正文不可原地修改，内容变化新建版本。正式文本/留存期限仍需核定，不把实验文本当用户协议 |
| mini_agreement_consents / T11 | bigint主键；user_id、agreement_version_id非空外键RESTRICT；唯一(user_id,agreement_version_id)；accepted_at timestamp非空；source varchar16非空 | 仅记录用户明确操作及服务端时间，验证当前发布版本；旧用户无记录不补造，同版本重试幂等；正式留存/用户权利流程在条款切片验收 |

19项实验包括旧用户隐藏字段读取、两个无邮箱账号/密码哈希、可信默认值、邮箱/手机号唯一、密码非空、双唯一绑定及标识大小写、退出/过期令牌、全端改密及2FA字段保留、其他账号隔离、解绑不删用户、草稿/资料陈旧版本、发布版本唯一、协议外键及全部旧用户/WEB设置保留。它们验证SQL约束、事务方案与模型读取；不等于API鉴权、实时并发、微信挑战、版本不可变权限或WEB页面已实现。

**实施顺序与停用办法**：T05/T06先交游客首页及分端配置最小闭环；账号切片先兼容WEB空邮箱读取/资料编辑/后台/通知并回归，再执行users增量与绑定/令牌，再开放新注册。任何现有原始值不批量重写；上线按生产MySQL8.0.45评估ALTER耗时与锁窗口，本机8.4.3实验不作耗时保证。失败先关小程序新写入口/发布入口、前滚修复；已有新数据后不强回email NOT NULL、不删除新表。全库恢复仅严重事故且明确核对备份后的新增业务损失后人工批准，禁止自动覆盖生产。

## 小程序T04字段审查草案（2026-11-17，未执行迁移）

当前以文首T04定案及追踪表V2.69第1.82节为准；本节保留初审矩阵；历史email/password都可空提案不整体沿用。SQLite只读实际schema及现有迁移一致：email/password非空，phone可空唯一，无微信绑定/Sanctum令牌/协议同意表，当前不是已具备小程序账号。

| 承载 | 用途与拟定默认/约束 | 兼容与验收 |
|---|---|---|
| users.email | 增量nullable，唯一索引保持；新无邮箱NULL，不伪造邮箱 | 先可空读取，再迁移，再开放新注册；MySQL多个NULL唯一语义隔离验证 |
| users.password | 保持现有非空哈希，新用户注册必须设密 | 原密码不重写；本切片不引入无密码注册 |
| users.phone_verified_at / phone_verification_source | nullable，默认NULL | 手填新旧号码均不回填可信，不用于手机号所有权找回 |
| users.profile_version | 非负整数，旧行默认0，资料更新原子递增 | 版本冲突返回409，不覆盖其他端更新 |
| users.registration_channel | nullable，旧行NULL未知，新小程序写miniprogram | 不回填历史，不作用户永久所属端 |
| users.session_version | 字段已存在，实际默认1，保留并复用；令牌快照取当前值 | 不另增字段/回填0；管理员撤销递增，小程序退出只撤当前令牌；现有改密没有自动递增，敏感改密撤销策略另验 |
| wechat_mini_bindings | 沿用1.4等原约束：user_id/AppID/openid，辅助unionid可空；唯一双约束 | 大小写敏感标识；事务绑定不改users.id，解绑撤关联令牌 |
| personal_access_tokens | Sanctum标准表+mini_binding_id及版本快照，token摘要、expires_at | 当前尚无此依赖/表；退出仅当前token，解绑该绑定token |
| settings当前小程序组 + 配置快照 | 独立miniprogram组、配置schema_version/发布version；不可变JSON历史及actor/time | 快照按版本唯一；指针更新乐观锁；不覆WEB键，历史恢复重验公开引用 |
| 协议版本快照/同意记录 | channel/type/version唯一全文；用户同意附user_id、版本、时间及来源 | 只记录显式同意；旧用户不补造；保存期限等待正式文本核定 |

具体表名/索引/字段长度需在所属迁移文件前按现库及MySQL实测收口，不先批量建立空表。迁移与恢复步骤见技术架构顶部同日审查；本节为初审历史，T04现按文首定案及19项隔离实验完成方案任务，正式实施仍待所属切片。未读取生产数据库或更改现有应用表结构。T03已在全新MySQL8.4.3测试库重建既有54迁移并恢复63张业务表的合成数据，列/索引/外键及逐行数据一致；仅实验表验证多个NULL的唯一邮箱及旧账号值保留。本轮进一步将用户提供的真实8.0.45备份隔离恢复到8.4.3，63表/85外键、二次恢复结构数据一致，54迁移与当前代码一致、无待执行项，T03完成；55项旧计数包含创建迁移记录表准备步骤。原本地/生产库未改，没有小程序字段上线。具体结果见1.81，兼容文件见1.79节。

## 当前图库筛选统一七项（2026-11-15）

用户要求WEB与小程序统一为：生涯阶段、赛事、赛季、年份、场景、开始日期、结束日期。五分类已有数据，年份沿用现有分类，日期取事件日期；条件取交集，不编造缺失日期。关键词/排序保留，但现有关键词只覆盖标题、说明、标签、公开分类/相册，不能声称技术属性均可检索。

WEB本地已精简PublicPhotoFilters.vue（图库及关键词结果页共用）：不再显示构图、清晰度、相册、标签、来源、版权、水印等选择；保留元数据、旧查询参数及旧条件可清除标签，未改后端权限/数据库/生产。改前7项回归、改后20项448断言及构建通过；全项目类型检查在未修改支持/致谢页报告6处错误，不能称全部通过，未部署。

[M02图库候选V2](C:/Users/xicij/.codex/visualizations/2026/11/13/01a1d2af-5ca2-7dd1-8e01-f9b6ab1c9bef/miniprogram-gallery-v2.html)已同步七项、场景联动，明暗配色不变；浏览器关键行为及320窄屏通过，截图捕获失败，仍待用户确认。M01 V4已确认且未修改。当前任务0/33=0%、3进行中/30未开始；样板1/31、26前台页及5后台页另计不变。完整计划和风险维护独立追踪表V2.8。

## 当前小程序配色：Bright Amber Light / Dark（2026-11-15）

用户在提供Dark方案后，进一步提供Light截图并要求增加Light。当前同一11阶琥珀色表提供明暗两模式，粉蓝继续废弃。Light浅暖白背景#fffdf7、50阶表面、950阶正文/800阶辅助与选中、100/200/300阶圆形背景；Dark继续使用深灰底及暗金块/浅字。主要按钮两模式均用500亮黄和950深字，保证对比度。完整映射及边界以独立追踪表1.18—1.19节为准，旧“只允许Dark、不新增Light”的规则已替代。

[首页候选V4](C:/Users/xicij/.codex/visualizations/2026/11/13/01a1d2af-5ca2-7dd1-8e01-f9b6ab1c9bef/miniprogram-home-v4.html)新增画面外Light/Dark审阅切换，默认Light便于查看；正式缺省仍沿用既有Dark，M20后续明暗选择按设备记忆，尚未开发正式客户端。不新增自动跟随系统，首页布局/26路由/5后台配置页/33任务不变，0/33=0%。浏览器双模式/320窄屏检查通过，本轮截图捕获失败；V3截图不作V4视觉验收，本页仍待明确确认。WEB业务、数据库、生产无变更。

## 当前首页方案已确认（2026-11-15，热门专题口误已纠正）

用户明确“热门专题”应为“热门专题”，并同意此前五项推荐。当前首页顺序：左分享/中搜索/右微信胶囊（不另占一行显示名称）→图片轮播与小指示点→四圆形入口（关于本站、招募共建者、时间线、相册）→公告→热门专题双列等高封面→分类菜单及最新照片瀑布流→五底部导航。当前配色以文首Bright Amber Dark及追踪表1.18节为准；双列瀑布流为当前候选，不擅自新增列数切换。

时间线M26沿用WEB事件日期规则，在单一路由按年/月切换，不虚构日期；招募复用M25说明模板，含招募说明、条件、管理员联系方式，无投稿/上传/在线申请；照片菜单按公开分类取图，配置与WEB独立；热门专题由后台挑选排序已有公开专题，去M08详情/M04列表，不是相册，不擅加自动热度公式。公告管理先放A01首页配置分区，正文页内阅读，后台五配置页数量不变。

当前26个小程序路由，5个新增后台配置页另计；33项任务，0完成、2进行中、31未开始，0%。[首页候选V2](C:/Users/xicij/.codex/visualizations/2026/11/13/01a1d2af-5ca2-7dd1-8e01-f9b6ab1c9bef/miniprogram-home-v2.html)已交付待本页明确确认，五项文字确认不等于样板通过；浏览器交互及320/390窄屏检查完成，截图捕获失败，尚未原生/真机验收。完整任务与风险只维护独立追踪表V2.6。本轮无WEB业务、数据库或生产改动。

## 开发阶段说明

本文档记录项目的长期逻辑模型，不代表所有表都会在第一阶段同时开发。

当前已落库表先覆盖图库核心、首页配置、站点合规页依赖和 P1 图片互动、评论/纠错、审核举报、用户中心通知、互动排行榜、运营守护者赞助基础、勋章 / 成就基础、图片入库队列与后台重复图提示，用于完成图片录入、管理、浏览、首页展示、基础检索、搜索运营、收藏、点赞、分享记录、评论提交、图片信息补充/纠错、举报处理、封禁、站内通知、排行榜、模拟赞助闭环、基础勋章成就闭环、图片基础分析任务和精确哈希重复提示：

- photos
- photo_upload_batches
- albums
- categories
- album_category
- album_photo
- photo_category
- tags
- photo_tag
- settings
- search_recommendations
- search_queries
- photo_favorites
- photo_likes
- photo_shares
- comments
- reports
- sensitive_words
- notifications
- sponsorship_plans
- sponsorship_orders
- payment_logs
- supporter_profiles
- contributor_profiles
- user_login_histories
- admin_audit_logs
- badges
- user_badges
- badge_events
- badge_grant_batches
- badge_grant_recipients
- submission_applications
- photo_submissions
- photo_submission_claims
- submission_events
- photo_analysis_results
- processing_jobs

球队、赛事、赛季、年份、比赛等通过 8 个默认主分类及其子分类承载，不单列独立足球资料表；对手名称统一作为普通标签维护。

Phase 1 明确不创建以下独立足球资料表：

- teams
- competitions
- matches

2026-10-19 新增迁移（已在当前本地库执行；生产执行及验收情况以主进度文档为准）：

- `photo_similarity_groups`：代表图片与时间；`photo_similarity_group_members`：组成员，photo_id 唯一，每张图只属于一个自动组。
- `photo_governance_runs`：类型、pending/running/done/failed 状态、结果数量、操作者、last_photo_id 分析游标、max_photo_id 批次上界、失败信息。
- `photo_deduplication_logs`：归档图、保留图、SHA-256、原状态、操作者、恢复人和恢复时间；限制关联图片物理删除，恢复后保留日志。
- `photo_image_searches`：UUID、会话所有者哈希、状态、私有临时路径、结果 ID/距离、失败提示、1 小时有效期；文件处理后删除，过期记录定时清理。

不使用早期规划名 `similar_groups`。上传仍不拦截重复，自动归档仅由管理员明确触发的队列执行。

已明确后续规划但不属于 P1-4 / P1-5 已完成基础切片的互动扩展：分享到微信/微博等第三方 API、分享海报生成、短链接、复杂社交动态流、后台互动管理、异常刷赞处理和排行榜管理。前台公开图片详情默认下载按钮永久不作为默认能力；分享返利默认不做，除非后续重新立项并完成合规确认。

users 表使用 Laravel/Fortify 基础结构，并已落地头像、状态、封禁、运营守护者有效期、公开资料、`role`、会话版本和最近登录字段。当前 `role` 仅有 `user`、`editor`、`admin` 三类；管理员角色调整、密码重置、会话管理、登录历史、批量状态操作和操作审计已实现。项目不需要动态用户组、多角色并存或细粒度资源权限矩阵，数据库不为这些企业级权限能力预留待开发结构。
## 当前生效规则（2026-09-12）

- photo_upload_batches 继续保留为上传任务记录，note 可记录失败文件和失败原因；该表不承担图片编辑。
- processing_jobs 不再创建智能标签任务；历史 labels 任务和 ci_labels_json 字段仅保留兼容，不参与当前发布和检索逻辑。
- 图片编辑和批量修改统一通过图片管理完成；单独图片可不加入相册。
- 每张新上传图片都会创建展示图/缩略图处理任务；local 使用 PHP GD，COS 使用数据万象，成功后分别写入 `display_key` 和 `thumbnail_key`。展示图最大 2048×2048，缩略图最大 600×600，统一 WebP。
- `processing_jobs` 允许保留历史失败记录；自动发布判断同一任务类型时按 `id` 取最新记录，成功重试不得被旧失败记录覆盖。
- 图片只有在 metadata、hash、最新派生图任务完成且 `display_key`/`thumbnail_key` 均存在时才允许自动或手动发布；OCR 和相似图任务不属于发布阻塞条件。

## Phase 1 相册、分类与标签模型决策

Phase 1 采用“相册/专题 + 8 个默认主分类（其中 3 个必选）+ 子分类 + 多标签”模型。

- 主分类：`categories.parent_id = null`，Phase 1 默认保留 `生涯阶段`、`赛事`、`赛季`、`年份`、`场景`、`图片类型`、`人物关系`、`来源平台` 8 个资料维度；其中 `生涯阶段`、`年份`、`场景`为发布必选主分类。
- 主分类集合：Phase 1 仍以 8 个默认资料维度为主，不开放随意新增根分类；管理员可以在每个主分类下持续新增、编辑和排序子分类。若未来要新增根分类，需先更新产品文档、数据库约束和历史数据策略。
- 子分类：`categories.parent_id = 主分类 ID`，例如 `阿根廷国家队`、`世界杯`、`2022年`、`球场内`、`社媒图`。
- 子分类管理：后台允许在 8 个默认主分类下自由新增、编辑和排序子分类。
- 本次分类字典已由 `GalleryTaxonomySeeder` 幂等写入数据库；该 Seeder 是当前预置分类清单的唯一来源。用户指定的子分类为：生涯阶段（纽维尔老男孩、少年时期、巴萨、巴黎、迈阿密国际、阿根廷国家队、阿根廷国青队、阿根廷国奥队、退役后）；赛事（西甲、欧冠、国王杯、西超杯、世俱杯、欧超杯、法甲、法国杯、法超杯、世界杯、美洲杯、友谊赛、世预赛、奥运会、世青赛、欧美杯、美职联、北美联赛杯、美公开杯、中北美冠军杯、美墨超级杯）；赛季（04/05赛季至22/23赛季、2023赛季、2024赛季、2025赛季、2026赛季）；年份（2003年之前、2003年至2028年、2028年之后）；场景（比赛、训练、发布会、更衣室、颁奖典礼、游行庆典、球迷互动、商业活动、家庭生活、社媒照片、球迷街拍、广告写真）；图片类型（比赛图、训练图、庆祝图、领奖图、合照、单人照、壁纸、海报、截图、新闻图、社媒图）；人物关系（队友、教练、家人、对手、名人合影）；来源平台（官方、媒体、社媒、球迷投稿、截图、未知来源）。每个主分类另预置 1 个 `待补充` 子分类。生产同步时只执行该 Seeder，不执行完整 `DatabaseSeeder`。
- 相册/专题：用于批量组织一组图片，例如 `2022世界杯决赛`、`2022世界杯夺冠之路`。
- 相册默认分类：新建相册时，必须从 3 个必选主分类中分别选择一个子分类；赛事、赛季、图片类型、来源平台等主分类可选，通过 `album_category` 实现。
- 图片相册关系：一张图片可以加入一个或多个相册，通过 album_photo 实现。
- 相册内图片分类：上传到相册形成的图片记录，完全同步该相册已选择的分类，并写入 photo_category；相册内图片不额外手动补充分类。
- 单独上传图片分类：图片不属于相册时，必须从 3 个必选主分类中分别选择一个子分类；其他主分类可选，并写入 `photo_category`。
- 分类兜底：每个主分类必须预置 `待补充` 子分类，用于资料暂时不完整、需要后续考古补充的图片；信息不知道时也必须选择对应主分类下的 `待补充`，不能留空。
- 分类修正：若后续用户在评论或其他反馈中补充了可靠信息，管理员或编辑可以将 `待补充` 修改为已有子分类，或先新增子分类再重新选择。
- 标签：用于描述更细粒度的信息，例如 `进球`、`庆祝`、`高清`、`捧杯`，通过 `photo_tag` 实现；图片标签可以为空。
- 标签管理：后台允许自由新增、编辑和排序普通标签；标签没有类型字段，图片可以挂多个标签，也可以不挂标签。

前台可以把主分类渲染为筛选分组，把子分类渲染为筛选按钮，体验上符合“分类 + 标签”的理解。相册用于专题浏览和批量上传，标签用于补充不是每张图片必定包含的细节；没有标签的图片仍然可以通过主分类、相册、标题等方式检索。

## Phase 1 重复上传与相似图规则

Phase 1 上传流程不做重复图片检测，也不阻止疑似重复图片入库。

- 不根据文件名判断重复。
- 不根据上传人判断重复。
- 不根据标题判断重复。
- 不在上传时做 `sha256` 拦截。
- 不在上传时做感知哈希检测。
- 不在上传时做相似图检测。
- 同一视觉图片如果被多次上传，默认视为多条独立图片记录。
- 同一视觉图片如果上传到不同相册，各自跟随所在相册的分类，各自维护标题、说明和标签。
- 相似图去重只作为后续后台管理能力，用于管理员日后筛选、比对、合并、删除或保留相似图片。

哈希、感知哈希和相似图组不进入图片核心模型切片，后续相似图治理或 AI 分析切片再补字段；图片质量评分明确不纳入项目；Phase 1 上传流程仍不做重复检测或相似图拦截。

## Phase 1 批量上传与整理规则

Phase 1 必须支持“批量上传到相册”。

推荐后台流程：

1. 新建相册/专题。
2. 为相册补齐三个必选主分类下的子分类，其他主分类可选。
3. 在相册中批量上传多张图片。
4. 系统为新图片自动写入相册关系和相册分类。
5. 上传完成后进入批量整理页面。
6. 管理员或编辑逐图快速补充标题、说明、标签和发布状态；图片说明和标签都可以为空。
7. 一次保存本批次整理结果。

批量整理页面至少支持编辑：

- 图片标题，不允许为空；默认使用系统重命名后的文件名。
- 图片说明，可为空。
- 图片标签，可为空。
- 发布状态。

相册内图片的分类不在批量整理页面中单独编辑，分类由相册统一决定。

图片发布状态规则：

- 批量上传或单独上传后的新图片，默认进入 `draft` 草稿/待整理状态。
- 草稿/待整理图片不在前台公开展示。
- 管理员或编辑在批量整理页面或图片编辑页点击发布后，图片立即进入 `published` 已发布状态。
- 图片发布时写入 `published_at`。
- 已发布图片对前台用户可见。
- 单独上传且不属于任何相册的图片，只要状态为 `published` 且三个必选主分类已选满，也应在前台图片列表、分类检索和首页最新照片中展示。

图片文件命名与标题规则：

- 图片上传后由系统自动重命名文件，不使用用户上传时的原始文件名作为存储文件名。
- 重命名格式为 `YYYYMMDD-6位大写字母.原扩展名`，例如 `20260825-ABCDEF.jpg`。
- 数据库保留原始文件名，用于后续追溯线索。
- 图片标题默认使用系统重命名后的文件名，因此正常上传后不会出现空标题。
- 管理员或编辑发布前可以修改标题，也可以不修改；如果人为清空标题，后台不允许保存。
- 系统生成的存储文件名不提供后台手动修改入口。

相册封面规则：

- 管理员或编辑可以为相册手动选择封面图。
- 手动封面只能选择该相册内的 `published` 已发布图片。
- 如果没有手动选择封面图，系统默认使用相册内最新上传且可公开展示的 `published` 图片作为封面。
- 相册封面只在前台读取时计算，不写入手动封面字段；新增更晚的公开图片后，封面会自动切换为最新图片。

相册发布状态规则：

- 新建相册默认进入 `draft` 草稿状态，用于先上传和整理图片。
- 只有 `published` 已发布相册在前台公开展示。
- 相册发布前必须至少包含 1 张 `published` 已发布图片；否则不允许发布，并提示管理员或编辑先上传并发布图片。
- 已发布相册的前台页面只展示 `published` 已发布图片，仍处于 `draft` 草稿/待整理状态的图片不展示。
- 已发布相册必须始终至少保留 1 张 `published` 已发布图片；如果把图片改为草稿、归档、删除或移出相册会导致该相册没有已发布图片，后台必须阻止操作，并提示先将相册改为 `draft` 草稿或 `hidden` 隐藏。
- `hidden` 隐藏状态用于临时下架或不希望前台展示的相册。
- 相册发布时写入 `published_at`。`is_featured` 表示是否推荐到首页精选相册，`featured_at` 记录最近一次推荐时间；只有已发布且包含公开图片的相册才能被首页展示，取消精选时清空 `featured_at`。

## 1. 用户与权限

### users

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | 用户 ID |
| name | varchar | 昵称 |
| email | varchar unique（当前非空，拟可空） | 邮箱；可空调整尚未迁移 |
| phone | varchar nullable unique | 手机号 |
| password | varchar（当前非空，拟可空） | 密码哈希；微信新账号允许尚未设置密码的迁移待实施 |
| avatar_url | varchar nullable | 头像存储键；对外通过 `avatar` 访问器解析公开 URL |
| role | enum | `admin`、`editor`、`user` |
| supporter_until | datetime nullable | 运营守护者有效期 |
| status | varchar | `active`、`disabled`、`banned` |
| email_verified_at | datetime nullable | 邮箱验证时间 |
| last_login_at | datetime nullable | 最近登录 |
| session_version | unsigned int | 会话版本；管理员撤销全部会话时递增 |
| created_at / updated_at | timestamps | 时间戳 |

当前已实现：网站注册要求唯一中国大陆11位手机号，但未验证所有权；登录仍是邮箱密码。2026-10-22确认的目标：小程序微信注册不强制邮箱/密码/号码，网站支持手机号或邮箱加密码，字段可空及验证信息待迁移；不能把本节目标模型当现有数据库能力。短信验证码登录/找回尚未立项。

### user_login_histories

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | 登录记录 ID |
| user_id | fk users | 登录用户 |
| ip_address | varchar nullable | 登录 IP |
| user_agent | text nullable | 客户端信息 |
| logged_in_at | timestamp | 登录时间 |

系统通过认证登录事件写入登录历史，并同步 users.last_login_at；仅管理员可在后台查看。

### admin_audit_logs

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | 审计记录 ID |
| actor_user_id | fk users nullable | 操作者；删除用户后保留记录 |
| target_user_id | fk users nullable | 被操作用户；删除用户后保留记录 |
| action | varchar | 操作类型 |
| before_state / after_state | json nullable | 脱敏前后状态，不保存密码 |
| ip_address / user_agent | nullable | 请求来源 |
| created_at | timestamp | 操作时间 |

角色调整、启用/停用、封禁/解封、管理员直接重置密码和会话撤销必须写入管理员审计；头像文件本身不写入审计内容，只记录头像存储键变化。
### supporter_profiles

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | ID |
| user_id | fk users | 用户 |
| display_name | varchar nullable | 运营守护者展示名 |
| show_publicly | boolean | 是否展示在致谢墙 |
| total_amount_cents | int | 累计赞助金额，单位分 |
| badge_level | varchar | 运营守护者等级 |
| last_supported_at | timestamp nullable | 最近支持时间 |
| created_at / updated_at | timestamps | 时间戳 |

## 2. 图库核心

### photos

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | 图片 ID |
| uuid | char(36) unique | 外部引用 ID |
| title | varchar | 图片标题，不允许为空；默认使用系统重命名后的文件名 |
| description | text nullable | 图片说明，可为空；用于补充背景、考古线索、来源备注等长文本 |
| original_filename | varchar nullable | 用户上传时的原始文件名，用于追溯 |
| stored_filename | varchar nullable | 系统重命名后的文件名，格式为 `YYYYMMDD-6位大写字母.原扩展名`；手工补录或历史导入可为空 |
| taken_at | datetime nullable | 拍摄时间 |
| event_date | date nullable | 事件日期 |
| source_url | varchar(2048) nullable | 图片来源链接；来源平台作为 8 个默认主分类中的来源平台子分类维护 |
| copyright_status | enum | `unknown` 待确认、`credited` 已标注来源、`restricted` 受限使用、`remove_requested` 请求下架 |
| watermark_status | enum | unknown 未确认、none 无水印、present 有水印；P1-15 用于前台高级筛选和后台维护 |
| status | enum | `draft` 草稿/待整理、`published` 已发布、`archived` 已归档 |
| publish_after_processing | boolean | 上传时选择“处理完成后自动发布”时为 true；基础处理未完成、发布条件不满足或图片归档后会保持/清除为 false |
| width / height | int nullable | 尺寸 |
| mime_type | varchar nullable | MIME |
| file_size | bigint nullable | 文件大小 |
| original_key | varchar nullable | 原图存储 Key，指向当前启用存储驱动中的文件 |
| display_key | varchar nullable | 展示图存储 Key，指向当前启用存储驱动中的文件 |
| thumbnail_key | varchar nullable | 缩略图存储 Key，指向当前启用存储驱动中的文件 |
| uploaded_by | fk users nullable | 上传者；手工补录或测试数据可为空 |
| photo_upload_batch_id | fk photo_upload_batches nullable | 上传批次；单张手工补录或历史数据可为空 |
| published_at | datetime nullable | 发布时间 |
| created_at / updated_at | timestamps | 时间戳 |

P1-15 高级搜索与资料增强基于 photos、photo_category、photo_tag 和互动统计做数据库内组合筛选。清晰度和横竖图由 width / height 派生，不新增独立字段；人物关系和对手均使用普通标签表达；来源存在性基于 photos.source_url；水印状态使用 watermark_status 维护。搜索运营切片已新增 search_recommendations / search_queries，只用于推荐词配置、热门词聚合和排障，不接外部搜索引擎。

### photo_upload_batches

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | 上传批次 ID |
| mode | enum | `standalone` 单独上传、`album` 相册内上传 |
| album_id | fk albums nullable | 目标相册；相册内上传时必填 |
| uploaded_by | fk users nullable | 上传者；系统补录或测试数据可为空 |
| status | enum | `draft`、`processing`、`completed`、`failed`、`partially_failed` |
| total_count | int | 总文件数 |
| success_count | int | 成功文件数 |
| failed_count | int | 失败文件数 |
| note | text nullable | 批次备注 |
| created_at / updated_at | timestamps | 时间戳 |

上传批次用于支撑后台 `图片批量上传` 和 `上传批次 / 批量整理` 页面。批量上传支持选择草稿或“处理完成后自动发布”，可按需创建 OCR 任务；智能标签任务已停用。批次仍只记录一次批量上传和整理过程，不改变图片本身是否可以加入多个相册的规则。

### albums

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | 相册 ID |
| title | varchar | 相册名 |
| slug | varchar unique | URL 标识 |
| description | text nullable | 描述 |
| cover_photo_id | fk photos nullable | 手动选择的封面图；只能选择相册内已发布图片；为空时默认随机使用相册内一张已发布图片作为封面 |
| sort_order | int | 排序 |
| status | enum | `draft` 草稿、`published` 已发布、`hidden` 隐藏 |
| published_at | datetime nullable | 发布时间 |
| created_at / updated_at | timestamps | 时间戳 |

### album_category

| 字段 | 类型 | 说明 |
|---|---|---|
| album_id | fk albums | 相册 |
| category_id | fk categories | 相册默认分类；每个主分类选择一个子分类 |

### album_photo

| 字段 | 类型 | 说明 |
|---|---|---|
| album_id | fk albums | 相册 |
| photo_id | fk photos | 图片 |

### categories

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | 分类 ID |
| parent_id | fk categories nullable | 父分类；为空表示主分类，不为空表示子分类 |
| name | varchar | 分类名 |
| slug | varchar unique | URL 标识，Phase 1 先全局唯一，避免不同主分类下重名 slug 带来路由歧义 |
| description | text nullable | 描述 |
| cover_photo_id | fk photos nullable | 分类封面图；等 photos 表落地后再补外键 |
| sort_order | int | 排序 |
| visibility | enum | public、hidden |
| required_for_publish | boolean | 是否属于发布前必须选择的主分类；当前为生涯阶段、年份、场景 |
| created_at / updated_at | timestamps | 时间戳 |

### photo_category

| 字段 | 类型 | 说明 |
|---|---|---|
| photo_id | fk photos | 图片 |
| category_id | fk categories | 图片分类；相册内图片来自相册同步，单独图片来自上传时选择 |

### tags

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | 标签 ID |
| name | varchar unique | 标签名 |
| description | text nullable | 说明 |
| sort_order | int | 排序 |
| created_at / updated_at | timestamps | 时间戳 |

### photo_tag

| 字段 | 类型 | 说明 |
|---|---|---|
| photo_id | fk photos | 图片 |
| tag_id | fk tags | 标签 |

### search_recommendations

P1 搜索运营切片已落库。该表用于后台维护推荐搜索词，服务 `/search` 空状态 / 无结果状态和公共导航搜索建议；不承载广告、赞助关键词、付费排序或个性化推荐。

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | 推荐词 ID |
| keyword | varchar | 实际搜索词 |
| title | varchar | 前台展示标题 |
| description | text nullable | 前台说明，可为空 |
| url | varchar nullable | 跳转 URL；为空时默认 `/search?q=keyword` |
| is_active | boolean | 是否启用；前台只展示启用项 |
| sort_order | int | 排序 |
| internal_note | text nullable | 内部备注；只在后台可见，不进入前台 payload |
| created_at / updated_at | timestamps | 时间戳 |

### search_queries

P1 搜索运营切片已落库。该表只记录用户主动提交的有效搜索，用于热门词聚合和排障；不记录 IP、UA，不向前台暴露原始日志，不提供用户搜索历史页。

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | 搜索记录 ID |
| user_id | fk users nullable | 登录用户可关联；游客为空，不建立个人画像 |
| keyword | varchar | 原始搜索词，截断到 120 字符 |
| normalized_keyword | varchar index | 规范化搜索词，用于聚合 |
| source | varchar index | 来源入口，例如 `search_page` |
| result_count | int index | 本次公开搜索结果数 |
| filters_json | json nullable | 基础筛选摘要；不包含关键词、IP、UA 或内部字段 |
| created_at / updated_at | timestamps | 时间戳 |

热门搜索公开边界：只聚合有效、有结果且达到最小次数阈值的搜索词；明显空白、过短、纯符号和超长关键词不进入热门词。搜索建议接口只输出 `term`、`label`、`description`、`url`、`source` 安全字段。

Phase 1 不在 photos 表中直接写入 team_id、competition_id、match_id 等外键。球队、赛事、赛季、年份、比赛等通过 8 个默认主分类及其子分类承载；人物同框可通过人物关系主分类及相关标签共同承载。

## 3. 足球资料维度说明

Phase 1 不建立独立的球队、赛事、赛季或比赛资料表。相关信息按以下方式进入图库归档体系：

- 球队、赛事、赛季、年份、比赛等作为 8 个默认主分类下的子分类维护。
- 人物同框和对手名称统一作为普通标签维护。
- 事件或比赛主题的一组图片通过相册表达，例如“2022-12-18 世界杯决赛 阿根廷 vs 法国”。
- 后台不单列球队管理、赛事管理、比赛管理或人物管理入口。

## 4. 来源与分析

### 图片来源
图片来源不再单独建表，直接保存在 photos.source_url。来源平台通过 8 个默认主分类中的 来源平台 子分类维护；source_url 可为空，填写后前台详情页展示为可点击链接。

### photo_analysis_results

P1-11 已落库。当前真实写入基础文件信息、SHA-256 精确哈希、可读取的 EXIF 和处理时间；相似图切片新增后台人工触发的感知哈希和候选关系记录；OCR 保留为后台按需能力。智能标签已停用，历史字段只为兼容旧数据，不再创建任务、读取结果或参与发布/检索；图片质量评分不纳入项目。

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | ID |
| photo_id | fk photos unique | 图片；一张图片对应一条分析结果 |
| width | unsigned int nullable | 宽度 |
| height | unsigned int nullable | 高度 |
| mime_type | varchar nullable | MIME 类型 |
| file_size | unsigned bigint nullable | 文件大小 |
| sha256_hash | varchar(64) nullable index | 文件 SHA-256；精确重复提示基于该字段 |
| perceptual_hash | varchar(16) nullable index | 64 位 dHash 感知特征；仅在后台手动触发相似候选计算时写入 |
| exif_json | json nullable | 可读取的 EXIF 基础数据 |
| ocr_text | longtext nullable | 后台手动 OCR 识别文本；不直接作为前台搜索字段 |
| ci_labels_json | json nullable | 历史智能标签结果兼容字段；当前不再写入、读取、展示或参与检索 |
| ci_quality_json | json nullable | 历史兼容字段；图片质量评分不纳入项目，不读取、不写入 |
| error_message | text nullable | 分析错误 |
| processed_at | datetime nullable | 处理时间 |

### photo_similarity_candidates

相似图首个切片只保存候选关系，2026-10-19 在此基础上增加自动组。图片顺序按 ID 规范化，人工结论不自动改变发布状态；拆组保存 kept_separate，重新分析不得覆盖人工结论。

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | 候选关系 ID |
| photo_id | fk photos | 候选图片 A |
| candidate_photo_id | fk photos | 候选图片 B |
| distance | unsigned tinyint | dHash 汉明距离，当前阈值不超过 12 |
| similarity_score | decimal(5,2) | 根据 64 位特征换算的辅助相似度百分比 |
| status | varchar index | pending_review、kept_separate、confirmed_duplicate、ignored |
| reviewed_by | fk users nullable | 人工处理人 |
| reviewed_at | timestamp nullable | 人工处理时间 |
| created_at / updated_at | timestamps | 时间戳 |

## 5. 系统设置

### settings

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | 设置 ID |
| group | varchar | 配置分组，例如 `site`、`home`、`footer` |
| key | varchar | 配置键，例如 `hero_slides`、`latest_photos`、`topic_module` |
| value | json nullable | 配置值，保存结构化 JSON |
| description | varchar nullable | 后台说明 |
| updated_by | fk users nullable | 最近修改人 |
| created_at / updated_at | timestamps | 时间戳 |

`settings` 是 Phase 1 P0 首页配置的数据基础，用于保存站点基础信息、导航、头图轮播、分类模块、最新照片模块、专题模块、页脚配置，以及项目后台的图片存储配置。P0 不做拖拽式 CMS，不在数据库中为首页每个小模块拆独立表；首页固定结构通过结构化 JSON 配置驱动，前台读取时必须过滤草稿、隐藏、归档、版权受限或请求下架内容。存储配置使用 group=storage、key=config 保存，腾讯云 SecretKey 必须加密后写入 JSON，表单不得回显明文。

2026-11-06头图焦点：home/hero_slides的每项增加desktop_focus、mobile_focus对象，均为{x:50,y:50}形式，数值范围0–100，允许小数（存储时保留两位）。未配置时默认居中，保存时校验坐标形状及范围，读取异常历史值时回退或限幅。不改表结构、图片路径或源文件，无需迁移。
## 6. 轻社交

### comments

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | 评论 ID |
| user_id | fk users | 提交用户；游客不能提交 |
| photo_id | fk photos | 所属图片；只允许对公开图片提交 |
| parent_id | fk comments nullable | 回复关系预留；P1-5 不做楼中楼 |
| content | text | 评论内容或补充说明；前台保留换行但不渲染 HTML |
| status | enum | pending、published、rejected、hidden、deleted；新提交默认 pending |
| correction_field | varchar nullable | 纠错建议字段，如标题、日期、赛事、球队、人物同框、来源、版权备注、分类、标签或其他 |
| suggested_value | text nullable | 用户建议修正或补充的内容 |
| evidence_url | varchar nullable | 用户提供的证据链接 |
| meta | json nullable | 后续审核、处理记录或扩展信息预留 |
| like_count | int | 评论点赞数预留；P1-5 不做评论点赞 |
| reviewed_by | fk users nullable | 审核人 |
| reviewed_at | timestamp nullable | 审核时间 |
| moderation_note | text nullable | 后台审核备注 |
| risk_level | varchar | clean、low、medium、high 风险等级 |
| sensitive_word_hits | json nullable | 敏感词命中结果 |
| created_at / updated_at | timestamps | 时间戳 |

P1-5 已落地 comments 表基础能力：图片详情页只公开展示 published 状态的 discussion 评论；普通评论和图片信息补充/纠错提交后默认进入 pending；correction 不进入公开评论流，由 P1-6 审核队列处理。

P1-6 已补齐评论审核字段：reviewed_by 记录审核人，reviewed_at 记录审核时间，moderation_note 记录后台审核备注，risk_level 记录 clean、low、medium、high 风险等级，sensitive_word_hits 记录命中的敏感词规则；meta 继续作为审核历史等扩展信息。

### photo_favorites

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | ID |
| photo_id | fk photos | 图片；只允许对公开图片创建收藏 |
| user_id | fk users | 用户 |
| created_at / updated_at | timestamps | 时间戳 |

同一用户对同一图片只保留一条收藏记录；P1-4 不做收藏夹字段、不公开收藏数，`我的收藏` 和收藏夹后续在用户中心切片确认。

### photo_likes

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | ID |
| photo_id | fk photos | 图片；只允许对公开图片创建点赞 |
| user_id | fk users | 用户 |
| created_at / updated_at | timestamps | 时间戳 |

同一用户对同一图片只保留一条点赞记录；P1-4 在图片详情页公开点赞数和当前用户点赞状态。

### photo_shares

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | ID |
| photo_id | fk photos | 图片；只允许对公开图片记录分享 |
| user_id | fk users nullable | 用户；游客分享不绑定用户 |
| channel | varchar | 分享渠道；P1-14 支持 `copy_link`、`native_share`、`weibo`、`wechat_qr` |
| page_url | varchar nullable | 分享时的图片详情页 URL |
| ip_address | varchar nullable | 基础安全排查线索 |
| user_agent | varchar nullable | 基础安全排查线索 |
| created_at / updated_at | timestamps | 时间戳 |

P1-14 已在 P1-4 基础上补齐分享弹层、微博跳转分享、微信二维码引导和四类分享渠道记录；仍不接微信 JS-SDK / 真实第三方分享 API，不生成分享海报，不生成短链接，不做分享返利。真实 API、海报、短链接和复杂治理后续独立确认；分享返利默认不做。
P1-8 互动统计与排行榜不新增统计表，运行时从 `photo_likes`、`photo_favorites`、`photo_shares` 和 `comments` 聚合。公开排行榜只统计 `published` 图片，并排除 `restricted`、`remove_requested`；评论数只计算 `type = discussion` 且 `status = published` 的普通评论，不计待审核评论、纠错投稿、举报或后台备注。综合热度公式固定为：收藏 x4 + 点赞 x3 + 评论 x2 + 分享 x1。P1-8 不做浏览量、趋势图、人工排行榜管理、异常刷赞处理或第三方平台统计。

### reports

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | ID |
| user_id | fk users | 举报人 |
| target_type | varchar | 目标类型；P1-6 固定为 comment |
| target_id | bigint | 目标 ID |
| reason | varchar | 原因 |
| details | text nullable | 举报补充说明 |
| status | enum | pending、resolved、rejected、closed |
| handled_by | fk users nullable | 处理人 |
| handled_at | timestamp nullable | 处理时间 |
| internal_note | text nullable | 后台处理备注 |
| risk_level | varchar | 风险等级 |
| sensitive_word_hits | json nullable | 敏感词命中结果 |
| created_at / updated_at | timestamps | 时间戳 |

P1-6 只支持评论举报目标；处理举报可以同步隐藏违规评论，但不物理删除评论或举报记录。

### sensitive_words

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | ID |
| word | varchar unique | 敏感词词条 |
| severity | varchar | low、medium、high |
| is_enabled | boolean | 是否启用 |
| internal_note | text nullable | 后台备注 |
| created_at / updated_at | timestamps | 时间戳 |

P1-6 敏感词只做简单包含匹配和风险标记，不自动拒绝、不自动封禁、不对前台暴露具体词库。
### notifications

| 字段 | 类型 | 说明 |
|---|---|---|
| id | uuid pk | 通知 ID，复用 Laravel database notifications 默认结构 |
| notifiable_type | varchar | 通知接收模型类型；P1-7 固定为用户 |
| notifiable_id | bigint | 通知接收用户 ID |
| data | json | 通知安全摘要，包含 category、title、message、url、target_type、target_id |
| read_at | timestamp nullable | 已读时间 |
| created_at / updated_at | timestamps | 时间戳 |

P1-7 已落地 notifications 表：评论 / 纠错审核结果、举报处理结果、账号封禁 / 解封提示和系统通知写入站内通知；P1-10 补充勋章成就通知 `badge`；前台只展示当前用户自己的通知安全摘要，不暴露后台审核备注、敏感词命中或内部处理记录。
## 7. 勋章与成就

P1-10 已落地勋章 / 成就基础闭环：只做基础规则、人工发放/撤销、用户佩戴和站内通知；不做积分商城、复杂任务系统、签到、公开勋章大厅、勋章排行榜、纪念日自动发放或运营活动配置。

### badges

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | 勋章 ID |
| name | varchar | 勋章名称 |
| slug | varchar unique | 勋章标识 |
| description | text nullable | 前台说明 |
| icon_key | varchar nullable | 前端图标标识 |
| color | varchar | 前台展示颜色 |
| rule_type | varchar | `manual`、`registered`、`favorites_count`、`comments_count`、`supporter` |
| rule_threshold | int nullable | 规则阈值，例如收藏数、评论数 |
| is_active | boolean | 是否启用 |
| sort_order | int | 排序 |
| internal_note | text nullable | 后台内部备注 |
| created_at / updated_at | timestamps | 时间戳 |

### user_badges

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | 用户勋章记录 ID |
| user_id | fk users | 用户 |
| badge_id | fk badges | 勋章 |
| source | varchar | `rule` 规则获得、`manual` 后台发放 |
| status | varchar | `earned` 已获得、`revoked` 已撤销 |
| equipped | boolean | 是否当前佩戴 |
| awarded_by | fk users nullable | 后台发放或撤销操作人 |
| awarded_at | timestamp nullable | 获得时间 |
| revoked_at | timestamp nullable | 撤销时间 |
| note | text nullable | 备注 |
| created_at / updated_at | timestamps | 时间戳 |

同一用户对同一勋章只保留一条记录；撤销后保留历史状态，不物理删除。P1-10 获得规则只读取用户注册、收藏数量、已发布普通评论数量和运营守护者身份，不读取待审核评论、纠错投稿、举报、后台备注或支付敏感信息。
## 8. 赞助与支付

P1-9 已落地赞助支持基础闭环：只做模拟支付和后台手动处理，不接真实微信 / 支付宝 API，不做真实回调验签、退款 API、发票、续费提醒、优惠码、自定义金额、付费内容墙或图片下载权益。本站赞助支持不是图片版权售卖。

### sponsorship_plans

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | 方案 ID |
| name | varchar | 方案名称 |
| slug | varchar unique | 方案标识 |
| amount_cents | int | 金额，单位分 |
| duration_days | int nullable | 运营守护者身份有效天数；为空表示一次性支持 |
| badge_level | varchar | 守护者徽章等级 |
| benefits | text nullable | 前台展示说明，每行一条 |
| is_active | boolean | 是否启用 |
| sort_order | int | 排序 |
| internal_note | text nullable | 后台内部备注 |
| created_at / updated_at | timestamps | 时间戳 |

### sponsorship_orders

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | 订单 ID |
| order_no | varchar unique | 商户订单号 |
| user_id | fk users | 用户 |
| sponsorship_plan_id | fk sponsorship_plans nullable | 赞助方案，方案删除后保留订单 |
| amount_cents | int | 金额，单位分 |
| channel | varchar | P1-9 使用 `mock`、`manual`；真实 `wechat`、`alipay` 后续单独接入 |
| status | varchar | `pending`、`paid`、`failed`、`closed`、`refunded` |
| transaction_id | varchar nullable | 第三方交易号 |
| paid_at | datetime nullable | 支付时间 |
| closed_at | datetime nullable | 关闭时间 |
| refunded_at | datetime nullable | 退款标记时间 |
| raw_callback_json | json nullable | 模拟支付或后续回调原文 |
| admin_note | text nullable | 后台内部备注 |
| created_at / updated_at | timestamps | 时间戳 |

### payment_logs

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | 日志 ID |
| sponsorship_order_id | fk sponsorship_orders nullable | 关联订单 |
| channel | varchar | `mock`、`manual`，真实渠道后续扩展 |
| event_type | varchar | 事件类型，如 `order_created`、`payment_success`、`order_closed`、`order_refunded` |
| status | varchar | `received`、`processed`、`failed` |
| payload | json nullable | 事件载荷 |
| message | text nullable | 日志说明 |
| created_at / updated_at | timestamps | 时间戳 |

## 9. 系统任务

### processing_jobs

P1-11 已落库。当前任务类型包括 metadata、hash、ocr_placeholder、datawanxiang_derivatives、similarity 和 ocr；智能标签任务已停用，历史智能标签结果仅作为兼容数据保留，不再读取或写入。失败任务可在后台异步重新入队或批量重试，上传任务通过图片关系汇总待处理、处理中和失败任务数量；图片质量评分不纳入项目。

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | ID |
| photo_id | fk photos nullable | 关联图片 |
| status | varchar index | `pending`、`running`、`done`、`failed` |
| attempts | unsigned int | 尝试次数 |
| payload | json nullable | 任务参数；P1-11 默认不需要填写 |
| error_message | text nullable | 错误信息 |
| processed_at | datetime nullable | 处理完成时间 |
| created_at / updated_at | timestamps | 时间戳 |

## 10. 索引建议

- `photos(status, event_date)`
- `albums(slug)`
- `album_category(album_id, category_id)` 唯一索引
- `album_category(category_id, album_id)`
- album_photo(album_id, photo_id) 唯一索引
- album_photo(photo_id, album_id)
- `photo_category(photo_id, category_id)` 唯一索引
- `photo_category(category_id, photo_id)`
- photos(event_date)
- `categories(parent_id, slug)` 唯一索引
- `categories(parent_id, sort_order)`
- `tags(name)`
- `settings(group, key)` 唯一索引
- `comments(photo_id, type, status, created_at)`
- `comments(user_id, type, status)`
- `photo_favorites(photo_id, user_id)` 唯一索引
- `photo_favorites(user_id, created_at)`
- `photo_likes(photo_id, user_id)` 唯一索引
- `photo_likes(user_id, created_at)`
- `notifications(notifiable_type, notifiable_id)`
- `badges(slug)` 唯一索引
- `badges(is_active, sort_order)`
- `user_badges(user_id, badge_id)` 唯一索引
- `user_badges(user_id, equipped)`
- `user_badges(user_id, status)`
- `photo_shares(photo_id, created_at)`
- `photo_shares(user_id, created_at)`
- `photo_shares(channel)`
- `sponsorship_plans(slug)` 唯一索引
- `sponsorship_plans(is_active, sort_order)`
- `sponsorship_orders(order_no)` 唯一索引
- `sponsorship_orders(user_id, created_at)`
- `sponsorship_orders(status, created_at)`
- `payment_logs(sponsorship_order_id)`
- `payment_logs(channel)`
- `supporter_profiles(user_id)` 唯一索引
- `supporter_profiles(show_publicly, last_supported_at)`


## 11. 档案共建者与分类删除约束（2026-09-12）

### contributor_profiles（阶段 2A、阶段 2B 已实现）

档案共建者不使用公开申请表，也不新增申请审核状态。管理员确认用户后创建或启用一条共建者资料记录；用户的实际后台内容权限仍由 users.role = editor 控制。

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigint pk | 共建者资料 ID |
| user_id | fk users unique | 对应用户；一个用户最多一条资料记录 |
| display_name | varchar nullable | 前台展示名；为空时使用用户昵称 |
| bio | text nullable | 共建者简介 |
| is_public | boolean | 管理员确认后才允许出现在前台名单 |
| role_before_grant | varchar | 授予共建者前的角色快照，用于安全撤销 |
| role_granted_by_contributor | boolean | 是否由本次共建者授权产生 editor 角色 |
| granted_by | fk users nullable | 授予权限的管理员 |
| granted_at | datetime nullable | 授予时间 |
| revoked_by | fk users nullable | 撤销权限的管理员 |
| revoked_at | datetime nullable | 撤销时间；非空表示当前未启用 |
| created_at / updated_at | timestamps | 时间戳 |

阶段 2B 已实现 contribution_focus（贡献方向）和 sort_order（展示顺序）。本阶段不新增独立头像字段，前台使用现有统一资料头像能力或默认图标，不把内部头像、邮箱和授权信息输出到公开名单。
不创建 contributor_applications 表，不提供前台申请入口。运营守护者继续使用 supporter_profiles，不能将运营守护者身份和档案共建者身份混为一体。

### 用户角色与内容权限

users.role 当前使用 user、submitter、editor、admin；submitter 仅有前台投稿权限，资格审批独立于档案共建者。编辑员只能访问图片、相册、分类、标签和来源相关资源；用户、角色、赞助、支付、系统设置和安全资源只允许管理员访问。前台共建者名单读取 is_public = true 且 revoked_at is null 的记录，同时要求关联用户账号状态正常。

### 分类删除约束

系统主分类和系统保留子分类由 is_system 标记，不允许删除。普通子分类只有在以下计数全部为 0 时才能删除：children 子分类数量、photos 图片关联数量、albums 相册关联数量。

album_category.category_id 和 photo_category.category_id 均应使用限制删除策略。应用层先检查并给出数量提示，数据库层再作为并发情况下的最后保护；不能通过级联删除图片分类关系。已有图片或相册的分类应使用 visibility = hidden 隐藏。

分类删除测试数据必须覆盖：未关联普通子分类、关联图片、关联相册、同时关联图片和相册、系统子分类和并发外键异常。
### 分类删除保护实现状态（2026-09-12）

分类删除规则已落地：系统分类和系统保留子分类由应用层禁止删除；普通分类只有在没有子分类、图片和相册引用时才允许物理删除；存在引用时后台显示关联数量并建议隐藏分类。`photo_category.category_id` 已从级联删除调整为限制删除，避免删除分类时静默解除图片分类关系；`album_category.category_id` 继续使用限制删除作为数据库兜底。

### 档案共建者阶段 2A 实现状态（2026-09-12）

当前数据库已通过 contributor_profiles 保存授权前后的角色快照、授予/撤销管理员、公开开关和撤销时间。该表不保存公开申请、审核队列或私域沟通内容。用户管理与档案共建者阶段已完成，生产环境迁移已执行；后续数据库变更继续按部署手册执行并保留备份与回滚。


### 档案共建者阶段 2B 实现状态（2026-09-12）

阶段 2B 已完成 contribution_focus 和 sort_order 字段、管理员资料编辑、公开开关和 /supporters 共建者名单。公开查询只输出 id、display_name、bio 和 contribution_focus；不输出邮箱、角色、授予人、授予时间、撤销信息或内部备注。未公开、已撤销、已封禁或非正常账号不会进入前台名单。


### 勋章运营增量（2026-10-19，覆盖第 7 节早期限制）

`2026_10_19_000002_extend_badge_operations` 增加：

- `badges.image_path`：勋章原始图片路径，复用本地/COS 存储；GIF 不转码。
- `badges.starts_on / ends_on`：纪念日起止日期，按北京时间含首尾日期。
- 新规则 `anniversary`、`contributions_count`、`referrals_count`；后两者阈值固定 50。contributions_count 已读取成功采纳且未纠正撤销的投稿记录，referrals_count 已在网站分享模块接通 share_referrals 的 valid 归因记录。
- `badge_events`：用户勋章、操作人、授予/撤销/恢复、原因、时间；旧数据仅补迁移基线，不能还原旧版未记录的完整历史。
- `badge_grant_batches`：勋章、提交人、范围、状态、说明、失败提示及完成时间。
- `badge_grant_recipients`：批次与用户唯一的接收者快照，状态 pending/awarded/skipped；每批最多处理 100 人，重试跳过已完成记录。

`user_badges(user_id, badge_id)` 唯一约束保留，不限制同用户已佩戴记录数量。获得/恢复不自动佩戴，撤销不删除记录。勋章停用保留历史和佩戴；已存在发放记录或批次的勋章禁止删除。`awarded_by` 保留原授予人，后续操作人写事件表。


## 用户投稿数据模型（2026-10-20）

新增迁移 `2026_10_20_000001_create_photo_submissions`，仅新增四张表，不改变已有用户角色值或图库记录：

- `submission_applications`：用户、申请理由、pending/approved/rejected/revoked、审核人、原因、时间；重新申请创建新记录，过往审核事件保留。
- `photo_submissions`：客户端请求 UUID 主键、服务端生成的独立 asset_uuid、批次 UUID、投稿人、文件信息与 SHA-256/dHash、相似档案 ID、私有暂存驱动/桶/地域/Key/版本、入库目标位置、资料 JSON、署名选择、revision、关联图库/高清替换目标、审核信息、采纳与贡献纠正时间、清理期限和实际完成时间。
- `photo_submission_claims`：SHA-256 唯一主键及唯一投稿 ID，防止两份相同稿件并发采纳。成功采纳持续保留占用；入库失败明确不采纳后释放。
- `submission_events`：申请或投稿、操作人、事件、原因及资料/版本快照；保存审核、修正、替换前原档案、贡献纠正及清理记录。

稿件状态：uploading → temporary → pending → processing → accepted；pending 可撤回/不采纳，processing 失败转 failed，审核人员可重试或明确不采纳。未完成提交 24 小时清理，拒绝/撤回 7 天清理，入库失败保留，采纳成功即允许清理暂存副本。只有真实删除成功才设置 cleaned_at，删除失败保留可重试状态。

角色仍用 users.role 字符串，新增 submitter，无批量角色迁移。已关联投稿的正式图片禁止物理删除，可归档；保留外键和贡献审计。公开响应不输出存储位置、版本 ID、内部备注或审核快照。


## 分享推广数据模型（2026-10-20）

迁移 `2026_10_20_000002_create_share_promotions.php` 新增七张表，不修改既有用户角色、图片或勋章获得记录：

- `share_links`：24 位随机 code、唯一 reuse_key、分享者（游客为空）、目标类型/key、渠道、启用状态、累计操作/访问/独立浏览器数、海报状态/私有路径/指纹/错误/请求时间。站点仅允许 home/photo/album/topic 目标，不允许任意外链。
- `share_referrals`：全站有效归因，关联分享链接及获得推广贡献的用户，status 为 valid/revoked/merged；长期保留，统计只计 valid。
- `share_identities`：HMAC 摘要主键，关联首次归因，持久化跨明细清理的去重信息；按身份排序加锁，首次插入唯一约束防重。
- `share_known_users`：访客标识摘要与已关联账号的复合主键，识别退出登录后的本人访问及可关联账号。
- `share_link_audiences`：链接与第一方访客摘要唯一，保存累计独立浏览器去重，90 天后清理访问明细不使浏览器重新计数。
- `share_visits`：UUID、链接、访客/账号/会话/IP 摘要、滚动凭证摘要、可见秒数、上次节拍时间、结果/原因；pending/valid/duplicate/excluded，明细保留 90 天。不保存明文访客 IP 或暴露给分享者。
- `share_events`：管理员、链接/归因、操作及原因，记录停用、恢复、纠正及身份合并。关联记录不物理删除，不提供随意加推广人数的入口。

游客登录合并身份时保留首次归因，其他归因标为 merged 并重定向关联；撤销记录仍占用去重标识，不因清理或重试重新计算。历史 photo_shares 不回填有效人数；图片新分享操作继续写入既有互动日志以兼容图片统计。海报缓存只在私有 local 存储，经控制器重新鉴权和公开状态检查后读取。


## 真实支付数据增量（2026-10-20）

迁移 `2026_10_20_000003_add_real_sponsorship_payments.php` 只新增字段及三张表，保留既有订单、用户、角色、图片和勋章：

- sponsorship_orders：新增 plan_snapshot（金额/名称/期限/等级），gateway_credentials（Laravel encrypted:array，加密保存下单时凭据且 hidden），gateway_transaction（可空唯一真实交易号），platform_order_id（预留渠道关联），payment_url/qr_url/qr_expires_at，refund_state/refund_no/refund_reason/refund_requested_by/refund_requested_at，checked_at/payment_issue。channel 新增 xunhu；订单主状态不混用退款过程，退款确认前保持 paid。仅标量验签成功且完整核对的渠道结果可入账。
- sponsorship_accounts：user_id 唯一、legacy_until、legacy_permanent、legacy_profile，首次真实下单在用户锁内保存历史身份、金额/等级及已获勋章 ID；真实订单重算基于此与未退款订单，不把模拟订单计入真实财务。
- payment_attempts：订单、create/query/refund、unknown/confirmed、操作人、时间。未知下单和退款不盲重发，不保存请求密钥/签名或原始敏感响应。
- sponsorship_reminders：user_id/expires_at/days 唯一，7/1 天站内提醒与通知事务提交，续费按新到期日去重。

配置沿用 settings(payment,xunhu)，secret 为加密字符串；表单保存后清空回显。当前 gateway、query_gateway、refund_gateway 均保留配置字段，后两项仍默认空、由管理员手填；“根据支付网关自动处理查询/退款地址”尚未实现，本轮文档同步不新增迁移或修改已保存的商户配置。退款、回调核验及待核查事项写 payment_logs，退款撤章写 badge_events。回调失败不打印完整渠道数据。用户原有公开/隐藏选择不覆盖。

## 微信小程序拟定数据增量（2026-10-21，尚无迁移）

2026-10-22统一方案：主键仍为users.id，phone已可空且唯一；新增phone_verified_at及phone_verification_source（如wechat_mini，服务端写入）、email/password增量可空均待迁移。保留现有email_verified_at，不把历史手填号码标为可信，不生成虚构标识/密码。未验证旧号码不用于自动接管；相同号码匹配旧账号仍需原凭据，完成同次可信授权才能补记验证。换号先验证账号及新号码，原验证随号码变化清除；备用凭据核查后才允许解绑唯一微信。

注册/绑定路径不得更新旧账号的name/avatar_url/profile_bio/公开偏好、密码、角色或权益，也不新建支持者/勋章数据。可信手机号核验信息只在号码完全匹配、用户验证原账号并确认绑定后更新；号码不同保留旧值，另走明确换号流程。每次微信登录仅更新必要的关联最近登录及登录历史，不刷新本站公开资料。

主动资料编辑使用服务端updated_at等并发版本作为提交前提，在同事务锁定并比较；过期返回409，页面刷新后重新编辑，避免两端静默覆盖。不为本次默认新增独立资料版本表，具体精度/比较方式在切片中统一；角色、会话版本等敏感更新不可由资料表单覆盖。

迁移前核验所有邮箱必填假设、唯一索引对NULL的行为、通知投递、表单/导出/序列化、无密码的哈希及验证分支。历史邮箱/手机号/密码值原样保留，不自动合并或重新分配主键；账号证明和关联写入事务化。存在无邮箱/密码账号后，不可回滚强制NOT NULL，优先前滚修复或兼容代码回退。

完整开发计划见进度主文档第9节。本节只规定新增约束，不代表已有这些表；不复制users、图库、互动、通知、勋章或赞助数据。

| 承载 | 拟定字段与约束 | 生命周期 |
|---|---|---|
| `wechat_mini_bindings` | id、user_id外键、appid、openid、可空unionid、bound_at、last_login_at及时间戳；(appid,openid)与(appid,user_id)分别唯一；身份字符串按大小写敏感语义比较 | 注册/绑定同事务；解绑先撤对应令牌再删除关联并审计，不删除网站账号 |
| `personal_access_tokens` | Sanctum标准表，加mini_binding_id外键及session_version快照；令牌仅存摘要，设置expires_at | 建议7天；校验账号/绑定/版本；退出撤当前令牌、解绑撤该绑定全部令牌，定时清过期记录 |
| Redis短挑战 | 凭证摘要、用途、微信身份/候选user_id、验证阶段、有效期和尝试次数 | 默认5分钟；注册/绑定/第二因素/敏感操作用途隔离，原子消费；不存明文密码或恢复码 |
| 分享表扩展 | share_links允许明确的小程序好友/码海报渠道；share_visits按需加client_type等来源信息 | 不新建第二套有效归因或referrals_count，保留既有90天明细与长期去重 |
| 小程序游客凭证 | 服务端随机身份摘要、用途及到期信息；续期保持身份摘要，浏览会话回执单独短TTL | 不是业务登录；长效去重摘要与短访问回执分离，允许清除本机数据，不保证匿名跨设备去重 |

openid/unionid不返回公开接口或普通日志；无解密业务时不长期保存session_key。客户端不能提交role、状态、贡献数或权限字段。分享去重仍为全站账号级，不按客户端重复计数，不回填Web历史数据为小程序访问。

注册/绑定按稳定顺序锁定账号及关联，唯一约束兜底，冲突返回409且整体回滚；不能留下半完成注册。令牌签发与解绑并发时不得产生解绑后仍有效的令牌。收藏取消检查本人归属，图片下架仍可取消记录。

登录接入现有user_login_histories；必要时增量增加可空来源字段，不编造历史来源。关联/解绑审计复用现有审计机制，记录最小操作信息，不输出code、密码、2FA恢复码和令牌。管理员全量撤销通过session_version同样使API失效，不能只删Web sessions。

迁移前备份并验证生产MySQL外键/索引；不清库、不跑生产Seeder。注销先核对收藏/评论/分享/赞助/审计关联和必要留存，不直接暴露网站物理删除方法。回退保留已写入数据，不自动down删表。


### 站点双 LOGO 配置（2026-10-22）

沿用settings(group=site,key=basic)的value JSON：logo_path仍为白底导航的深色默认LOGO，新增可空logo_light_path用于首页透明导航的浅色版本。旧JSON缺少该键时按null读取，不回填、不迁移，也不改用户已有图片路径。公开响应提供解析后的logo_url/logo_light_url。

## 备案信息链接（2026-11-07，本地）

系统设置→站点基础新增可选备案信息链接（site.icp_url），仅接受HTTP/HTTPS完整地址，最长2048字符；保存时去除首尾空白，空值归一为null，并同步兼容footer JSON。旧配置不设置默认跳转网址，读取时再过滤异常历史URL，无需迁移。前台两种页脚主题：有备案文字且链接有效时显示下划线超链接，新标签打开并带noopener noreferrer；未设链接显示普通文字，无备案文字不显示空链接。20项PHP测试/194断言、类型/ESLint/Pint/构建通过，浏览器1440/390px临时响应样例验证href、target、rel和留空回退通过，未改真实配置，未部署。
### settings.image_variants派生资源记录（2026-11-07）

沿用settings表，不新增迁移。group=image_variants、key=规范化站点图片源Key的SHA256，value={display_key,thumbnail_key}；只有两者均有值、互不相同且不等于源Key才视为就绪。公开响应只输出按用途解析后的URL，不输出原源路径或整份元数据。Photo沿用原有display_key/thumbnail_key，补生成只更新这两列及updated_at，不动original_key或发布状态。
## 评论两级讨论与点赞数据补充（2026-11-09，覆盖此前预留不启用说明）

comments.parent_id现用于两级讨论，始终指向同一图片的主评论；回复某条回复的目标保存在meta.reply_to_id，展示时再次验证目标公开。like_count用于已公开普通评论的实际点赞数量。

新增comment_likes：comment_id关联comments、user_id关联users，二者组成联合主键，created_at记录时间；外键级联清除只在记录被物理删除时发生。点赞/取消在评论行锁内幂等写入并重算该评论计数。新评论/回复仍默认pending，公开列表不返回他人待审内容；本人待审只随本人图片详情返回。不存在公开三级回复。

2026-11-09敏感词导入数据：沿用sensitive_words，新增词填写word/severity=medium/is_enabled=true/internal_note=来源版本。现有settings新增group=moderation、key=lexicon_import，其value含completed=true/source_commit/imported_at，表明后台数据库已成为普通评论词库事实源。导入记录与标记同事务提交，不新增表/字段；不覆盖原规则，导入后后台删除不会被命令重复恢复。


2026-11-12后台分类选择补充：album_category和photo_category沿用现有多对多关系；八个系统主分类均允许关联多个子分类，必填维度各至少一项。场景、图片类型、人物关系可在后台图片/相册表单即时新增公开非系统子分类，同主分类公开同名复用，不自动恢复隐藏项。无数据库字段或迁移变化。

## 2026-11-12事件日期支持年份精度

上传图片表单的关联相册/标签改桌面左右两列、手机单列，新增可选事件日期。支持YYYY、YYYY年、YYYY-MM-DD、YYYY年M月D日，范围1900—2100，校验真实日期，不接受缺日的年月或非法日期。图片单图编辑使用相同输入；新增批量修改事件日期动作，必须填值，作用于选中记录，不改发布时间。上传批次日期应用到本批图片，未填仍待补充，不从上传日推断历史事件。

新增迁移2026_11_12_000001_add_event_year_to_photos，仅增加可空unsignedSmallInteger event_year及索引，不回填历史日期。只知年份：event_date=null/event_year=年份；明确日期：event_date=日期/event_year=null。单图编辑、保存、详情/列表显示年级别标签，不虚构1月1日。时间线年份分组和年份归档同时接纳完整日期及年份图片，月分组和月页仅接纳有具体日期者；缺日期且缺年份者仍不进入时间线。事件排序先比较事件年再日期，发布日期仍可选排序/同日期次序，不决定年份归属；年份归档沿用现有1900至明年的路由限制。与标签中的“年份”分类为不同字段，不自动替换分类。

全量453项7194断言通过，新增上传年份、批量完整日期、非法日期不写入、单图改年份、今年发布的2008年份图进入2008而不进入1月。真实1440/390浏览器上传表单截图已查看，桌面相册标签同一行、手机无横向溢出，日期可输入，取消未提交真实图片。本地SQLite在私有backups中VACUUM备份后仅执行此新增迁移，已有图片不回填不批量改动。生产尚未部署；本批必须先备份生产数据库、执行新增迁移再开放代码，清缓存并重启现有PHP/队列服务；没有前端资源变更或新依赖。

## 网站与小程序统一管理逻辑增量（2026-11-15，待迁移设计，未执行）

本节仅描述待实现逻辑，不表示新增表/字段已存在。复用 users、photos、albums、categories、tags、comments、reports、notifications、互动、勋章、推广及存储记录，不复制“小程序用户/评论/图片”表。既定微信身份关联及令牌方案不变。

| 数据 | 设计约束 |
|---|---|
| 渠道运营配置 | 沿用 settings 的明确小程序分组/键，网站值不变；草稿与当前发布值分开，带配置结构版本、发布版本及编辑版本 |
| 配置历史 | 需要可恢复快照、操作者、时间、发布/恢复动作及来源版本；优先复用现有存储和审计，若需独立版本表在实施迁移中定稿，不把普通审计日志冒充可恢复快照；建议只保留最近20个发布版本，审计保留规则不变 |
| 推荐与置顶引用 | 按端、位置、内容类型及内容ID区分，顺序明确、同位置去重；手机焦点与可选专属封面独立，原始内容顺序仍共用 |
| 注册/登录/互动渠道 | 注册来源与每次事件渠道分开；新记录由可信服务端赋值，历史无法判断者为空/未知，不批量猜成网站；一个账号可活跃于两端 |
| 通知 | 归属、已读状态共用；业务目标类型/ID支持两端路由，历史网站地址兼容回退，不强制重写所有历史通知 |
| 协议同意 | 按用户及既有会话流程保存渠道、协议类型/版本和同意时间，可追溯到当时文本；文本发布版本与同意记录对应，不以单个布尔字段替代 |
| 互动及推广 | 原有唯一约束与幂等规则继续适用，渠道不是重复收藏/点赞/授勋的理由；已有评论点赞与回复层级保持 |

运营图上传与共享档案图引用应区分，删除运营图不得删除图库原件；配置历史引用的媒体生命周期须在清理前检查。历史恢复仍重查图片公开资格。所有新增字段/表先通过迁移评审和备份方案，再实施；本轮未执行迁移或修改数据库。

## WEB手机号密码登录方案（2026-11-15，用户明确纠正，待开发）

用户明确要求采用手机号＋密码，前轮短信验证码方案是助手误读，现已撤回，不作为需求或实施依据。新用户在小程序注册并绑定经验证的手机号后，两端共用同一账号；需要登录WEB时，先在小程序安全核验身份及已启用的第二因素后设置网页登录密码，再用绑定手机号＋密码登录，无需再次注册。小程序注册不强制设置密码。

原网站邮箱密码、后台登录及双重验证保留；老网站用户先验证原账号再关联微信，不按号码相同自动合并，不覆盖原昵称头像和互动。历史手填号码不当作所有权证明。对应独立追踪表T13/T14，任务恢复30项；不接入短信验证码登录、短信服务或短信找回，不自动增加网站微信扫码。其余尚未核定的安全细节及新页面总数继续按追踪表复核。

本轮只撤回误改并更新文档，未修改认证代码、数据库或生产配置，未发送短信。后续WEB认证调整仍须回归原邮箱登录、后台登录和第二因素。

## 本轮小程序页面与业务调整（2026-11-15，用户已答Q1—Q16，当前优先）

当前清单按独立追踪表1.7节编排25个小程序路由（5主导航、3详情、2认证、15个人/说明子页），后台5配置页另计。取消搜索页和时间线；搜索与结果在图库页内，WEB时间线不变。个人功能为“我的”子页面，不是全部放同一长页面。手机号邮箱并入个人资料页，公开资料与安全标识分表单独立验证；安全挑战在登录/敏感操作流程内，不另建验证页。评论回复、纠错举报页内处理；勋章合并同页标签。支持本站与致谢墙各一页，只读展示，无小程序付款/下单或原图权益扩张。

原生页面只继承指定messi-mini-image-first.html的粉蓝配色、留白、圆角和图片优先风格，不照抄示例页面和虚构数据。两列保比例且列边界/间隙对齐，先主要页样板。公开主评论小程序按赞数降序、每次10条继续加载，同赞数稳定兜底且按ID去重；本人待审分开，回复保留两级。共享PublicCommentThreads当前WEB默认时间倒序20条须保持，不全局改默认。用户已明确相册详情为缩略图列表，不设评论区；点击进入图片详情后评论该图片。相册图片按原顺序分批加载直至全部可浏览，不一次全量下载，不扩相册评论模型或迁移。

新用户拒绝手机号授权不创建账号是本轮用户选择，覆盖历史允许无号码微信新注册的方案；游客浏览不变，不反复授权。新小程序尚未注册，手机号接口资格及收集必要性待核，不能当作已合规/必然通过。原账号验证后绑定、资料不覆盖、先设密再手机号＋密码登录WEB保持，无短信。持有绑定微信且忘记WEB密码时安全重新验证及第二因素后重设；2FA管理留WEB，不新增他人主页。管理员发布配置，编辑员不扩权。

不新增主动注销宣传或一键注销页面，不等于拒绝受理删除/注销请求；说明和联系方式保留便捷受理途径，按当前平台要求核查必要入口。支持页面可说明已有身份，用户希望在WEB付款，具体外链/复制链接/引导先核平台，不擅自加入收款入口。好友卡片和固定海报保留，不默认朋友圈/海报编辑。真机与隔离环境按用户接受的安排准备，不据此推定实际设备/测试站已就绪。

此节优先于本文旧时间线/20页/32页、独立维护页、无手机号新注册等描述。全部待编码，本轮只更新文档，不修改用户、数据库或网站行为。任务31项（T01—T30及新增只读支持T32），旧短信T31仍撤回，进度0/31=0%。完整任务、风险及更新记录只维护独立追踪表。

## 登录入口及首次补全流程（2026-11-15，用户本轮明确，当前优先）

产品只提供“登录”主入口，不把“微信注册”设计成用户必须先区分的独立入口。微信身份识别后，已有有效关联的账号直接进入本站登录流程（已启用第二因素仍须验证）；首次使用且未关联的用户在同一登录流程内补全手机号、设置并确认密码，提交成功后自动完成本站注册、微信绑定和登录。该手机号＋密码可直接用于WEB；WEB原邮箱＋密码仍保留，两端是一条users记录。手机号是用户自行填写，不依赖个人主体无法假定具备的微信一键手机号接口，不引入短信，不强制加邮箱。

已有网站账号用户可在登录流程选择“绑定已有账号”，验证原邮箱或手机号＋原密码及第二因素后关联当前微信，不要求再设一份密码。填写手机号已被占用时进入原账号验证/绑定分支，不创建第二账号、不覆盖密码，不因号码相同自动合并。微信已有关联始终先按关联识别账号，不借新填手机号切换身份。

服务端先核验微信身份并持有短期挑战；新用户手机号/密码补全成功后在同一事务内创建用户和绑定，并签发本站登录凭据。取消/关闭、字段失败、占用冲突、凭证过期或并发失败时不留下可用的半成品注册账号。密码只保存安全哈希、不回显或写日志；手填手机号保持未验证标记，仅作为密码登录标识，不凭号码作为找回/接管旧账号的所有权证明。

用户说“微信资料注册登录”落实为可信微信身份识别与本站资料初始化；不虚构微信能静默读取昵称头像。昵称头像按平台实际允许的选择/填写流程取得；已有本站资料始终保留，新用户未提供时使用中性默认值。这个技术边界不改变“登录→首次补全→注册并登录”的用户体验，不额外拆一个微信注册入口。

本节取代此前“仅微信创建账号以后再补手机号/设密”、强制微信手机号授权新注册及助手拟定的独立微信注册入口。新流程已明确，仍须先制作M09登录/首次补全样板，取得该页明确确认后才正式实现；不把本轮文字确认当页面样板验收。25页、31任务、0%不变；未修改WEB认证、数据库或生产。

## 新首页数据准备边界（2026-11-15，未执行迁移）

时间线复用photos事件日期/年份及公开相册关联，不另建第二套影像事实。四快捷入口、公告、热门专题及照片菜单使用明确小程序作用域；公告至少需可发布文案、顺序、启停和按需时段，存储采用settings或独立表在T04评估，当前不声称表已存在。公告不是notifications，不产生个人未读数；目标限制已实现内部路由，历史恢复重验公开性。照片菜单已确认按公开分类取照片、热门专题已确认人工挑选排序；不预先创建通用规则引擎或热度字段，不把专题ID存入相册引用类型。

## T11挑战缓存实施（2026-11-19）

本轮没有新增或执行关系库迁移。五分钟挑战放共享缓存设计中，键为随机凭据摘要、值为加密身份/用途/AppID/可空用户ID及session_version/过期时间，锁后读取删除，失败不复用；不保存session_key。隔离SQLite缓存与原子锁行为测试、真实身份本机独立文件缓存消费通过，多进程MySQL/Redis仍待；原users/绑定/标准令牌迁移按T04后续实施，见追踪表1.120节。

## T11正式账号迁移文件（2026-11-19，实际库未执行）

2026_11_19_000001_create_mini_accounts按T04创建可空邮箱/可信手机号/资料版本/注册渠道字段、双唯一ASCII/BINARY微信关系、Sanctum4.5.0标准令牌加绑定/当前版本、协议版本及同意表。只在隔离测试库执行；原email唯一/密码/session_version保留，登记当前版本后签7天mini:account令牌，phone可信字段保持NULL。已有新数据时down拒绝删表或恢复邮箱非空；旧账号升级及回退保护已测试，MySQL8.0锁/并发与实际库迁移待办。详见追踪表1.121节。

## 小程序协议日期及草稿修订增量（2026-11-19，实际库未执行）

2026_11_19_000002_add_mini_agreement_draft_metadata为mini_agreement_versions追加effective_on（可空DATE，按北京时间解释）与draft_revision（默认0无符号整数）。日期可在草稿未核定时为空，发布必须填写且已到期；编辑任何正文/日期变动均递增修订，摘要不变也不能用旧修订覆盖。保留旧版本和同意外键，不改users或WEB协议；字段已有内容时down拒绝删除历史。仅RefreshDatabase隔离测试执行，实际8000/8017/生产均未迁移，详见追踪表1.127节。


## 举报追踪隔离迁移核验（2026-11-20）

当前以独立追踪表V3.36第1.148节为准。SQLite及独立MySQL 8.4.3各23项217断言通过，覆盖旧库WEB举报/后台兼容、渠道筛选、旧记录保留及有追踪数据拒绝回退。私有8017数据库副本已在线备份并仅执行2026_11_20_000001_add_mini_report_tracking，备份完整性ok、用户/图片/评论/举报行数不变；8000现用网站及生产未迁移。临时8021入口真实HTTP举报待处理、同标识去重与本人隔离通过，入口已停止。T18仍进行中，工具及并发核验继续；不改变评论直接公开、纠错待审及举报待处理规则。


## T21既有资料版本使用（2026-11-23）

本轮无新增迁移、无现用库迁移。复用账号迁移已定义的users.profile_version；WEB两个资料表单与mini文本保存按行锁比较版本，成功递增，失败回滚。旧库无该列时WEB兼容、mini资料接口503。联系方式可信字段不由mini普通资料PUT写入；管理员及其他资料写入方版本联验仍待。完整范围见独立追踪表V3.49第1.161节。
