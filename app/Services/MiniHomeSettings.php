<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MiniHomeSettings
{
    public const TARGETS = ['M02' => '图库', 'M03' => '相册', 'M04' => '专题列表', 'M06' => '图片详情', 'M08' => '专题详情', 'M25' => '关于本站', 'M25-recruit' => '招募共建者', 'M26' => '时间线', 'WEB' => '外部网页'];

    public const SHORTCUT_TARGETS = self::TARGETS + ['SOCIAL' => '社交媒体弹窗'];

    public const SOCIAL_ITEMS = [
        ['platform' => '微博', 'account' => '家里有八个金球', 'enabled' => true],
        ['platform' => '小红书', 'account' => '梅西中文网', 'enabled' => true],
        ['platform' => 'B站', 'account' => '梅西中文网', 'enabled' => true],
        ['platform' => '梅西中文网', 'account' => 'www.leomessi.cn', 'enabled' => true],
    ];

    public function defaults(): array
    {
        return [
            'display' => ['photos' => 8, 'topics' => 4, 'autoplay' => true, 'interval' => 5000],
            'banners' => [],
            'shortcuts' => [
                ['title' => '关于本站', 'target' => 'M25', 'enabled' => true],
                ['title' => '招募共建者', 'target' => 'M25-recruit', 'enabled' => true],
                ['title' => '时间线', 'target' => 'M26', 'enabled' => true],
                ['title' => '相册', 'target' => 'M03', 'enabled' => true],
            ],
            'notices' => [], 'topics' => [],
            'menus' => [],
        ];
    }

    public function state(): array
    {
        $row = DB::table('mini_config_states')->where('scope', 'home')->first();

        return ['revision' => (int) ($row?->draft_revision ?? 0),
            'published_version' => (int) ($row?->published_version ?? 0),
            'config' => MiniConfigSnapshot::draft($row?->draft, $this->defaults(), fn ($data) => $this->validate($data, false))];
    }

    public function published(): array
    {
        $row = DB::table('mini_config_states')->where('scope', 'home')->first();
        $version = $row?->published_version ? DB::table('mini_config_versions')->where('scope', 'home')->where('version', $row->published_version)->first() : null;

        if (! $version || (int) $version->schema_version !== 1) return ['version' => 0, 'config' => $this->defaults()];
        try {
            $data = json_decode($version->payload, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($data)) throw new \RuntimeException('配置结构无效');
            $config = $this->validate(array_intersect_key($data, $this->defaults()), false);
            return ['version' => (int) $version->version, 'config' => $config];
        } catch (\Throwable) { return ['version' => 0, 'config' => $this->defaults()]; }
    }

    public function save(User $actor, array $config, int $revision): array
    {
        return $this->write($actor, $config, $revision, null);
    }

    public function publish(User $actor, array $config, int $revision, int $publishedVersion): array
    {
        return $this->write($actor, $config, $revision, $publishedVersion);
    }

    public function restorePrevious(User $actor, int $revision, int $publishedVersion): array
    {
        abort_unless($actor->isAdministrator(), 403);
        $previous = DB::table('mini_config_versions')->where('scope', 'home')->where('version', '<', $publishedVersion)->orderByDesc('version')->first();
        if (! $previous || (int) $previous->schema_version !== 1) {
            throw ValidationException::withMessages(['data' => '没有可恢复的上一发布版本。']);
        }

        return DB::transaction(function () use ($actor, $previous, $revision, $publishedVersion): array {
            $state = DB::table('mini_config_states')->where('scope', 'home')->lockForUpdate()->first();
            if (! $state || (int) $state->published_version !== $publishedVersion) throw ValidationException::withMessages(['data'=>'发布版本已变化，请重新读取。']);
            return $this->save($actor, MiniConfigSnapshot::restore($previous), $revision);
        });
    }

    private function write(User $actor, array $config, int $revision, ?int $publishedVersion): array
    {
        abort_unless($actor->isAdministrator(), 403);
        $config = $this->validate($config, $publishedVersion !== null);

        return DB::transaction(function () use ($actor, $config, $revision, $publishedVersion): array {
            $currentAdmin = User::whereKey($actor->id)->lockForUpdate()->first();
            abort_unless($currentAdmin?->isAdministrator(), 403);
            DB::table('mini_config_states')->insertOrIgnore(['scope' => 'home', 'draft_revision' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $state = DB::table('mini_config_states')->where('scope', 'home')->lockForUpdate()->first();
            if ((int) $state->draft_revision !== $revision || ($publishedVersion !== null && (int) $state->published_version !== $publishedVersion)) {
                throw ValidationException::withMessages(['data' => '配置已被其他管理员更新，请重新加载后再操作。']);
            }
            $version = (int) $state->published_version;
            if ($publishedVersion !== null) {
                // 取得锁后重新核验目标，不能把已失效内容恢复为公开推荐。
                $this->validate($config, true);
                $version++;
                DB::table('mini_config_versions')->insert(['scope' => 'home', 'version' => $version, 'schema_version' => 1, 'payload' => json_encode($config, JSON_THROW_ON_ERROR), 'actor_id' => $actor->id, 'created_at' => now()]);
            }
            DB::table('mini_config_states')->where('scope', 'home')->update(['draft' => json_encode($config, JSON_THROW_ON_ERROR), 'draft_revision' => $revision + 1, 'published_version' => $version ?: null, 'updated_by' => $actor->id, 'updated_at' => now()]);
            app(AdminAuditService::class)->record($actor, $publishedVersion === null ? 'mini.home.draft_saved' : 'mini.home.published', null, ['revision' => $revision], ['revision' => $revision + 1, 'published_version' => $version]);

            return $this->state();
        });
    }

    private function validate(array $config, bool $publish): array
    {
        $config['display'] ??= $this->defaults()['display'];
        foreach (['notices','banners'] as $timedSection) foreach ($config[$timedSection] ?? [] as $index => $notice) {
            foreach (['start', 'end'] as $key) {
                if (is_string($notice[$key] ?? null)) {
                    $config[$timedSection][$index][$key] = str_replace('T', ' ', $notice[$key]);
                }
            }
        }
        foreach ($config['banners'] ?? [] as $index => $banner) {
            if (filled($banner['start'] ?? null) && filled($banner['end'] ?? null) && $banner['end'] <= $banner['start']) {
                throw ValidationException::withMessages(['data.banners.'.$index.'.end'=>'轮播结束时间必须晚于开始时间。']);
            }
        }
        $rules = ['config' => 'required|array:display,banners,shortcuts,notices,topics,menus'];
        foreach (['banners' => 5, 'shortcuts' => 12, 'notices' => 20, 'topics' => 12, 'menus' => 8] as $section => $max) {
            $rules['config.'.$section] = ['present', 'array', 'max:'.$max];
            $keys = match ($section) {
                'banners' => 'photo_id,image_key,target,resource,external_url,title,enabled,x,y,start,end',
                'shortcuts' => 'title,target,resource,external_url,icon_key,enabled,social_title,social_items',
                'notices' => 'title,body,start,end,enabled',
                'topics' => 'slug,enabled',
                'menus' => 'title,category_id,enabled',
            };
            $rules['config.'.$section.'.*'] = ['array:'.$keys];
            $rules['config.'.$section.'.*.enabled'] = ['required', 'boolean'];
            if ($section !== 'topics') {
                $rules['config.'.$section.'.*.title'] = ['nullable', 'string', 'max:'.($section === 'notices' ? 100 : 30)];
            }
        }
        $rules += [
            'config.display' => 'required|array:photos,topics,autoplay,interval',
            'config.display.photos' => 'required|integer|min:1|max:24',
            'config.display.topics' => 'required|integer|min:1|max:12',
            'config.display.autoplay' => 'required|boolean',
            'config.display.interval' => 'required|integer|min:2000|max:15000',
            'config.banners.*.x' => 'nullable|integer|min:0|max:100',
            'config.banners.*.y' => 'nullable|integer|min:0|max:100',
            'config.banners.*.start' => 'nullable|date_format:Y-m-d H:i',
            'config.banners.*.end' => 'nullable|date_format:Y-m-d H:i',
            'config.banners.*.photo_id' => ['nullable', 'integer', 'min:1'],
            'config.banners.*.image_key' => ['nullable', 'string', 'regex:~^settings/mini-banners/[0-9a-f-]{36}\.webp$~D'],
            'config.banners.*.target' => ['nullable', Rule::in(array_keys(self::TARGETS))],
            'config.banners.*.external_url' => ['nullable', 'string', 'max:2048'],
            'config.shortcuts.*.external_url' => ['nullable', 'string', 'max:2048'],
            'config.shortcuts.*.icon_key' => ['nullable', 'string', 'regex:~^settings/mini-shortcuts/[0-9a-f-]{36}\.webp$~D'],
            'config.banners.*.resource' => ['nullable', 'string', 'max:128'],
            'config.shortcuts.*.target' => ['nullable', Rule::in(array_keys(self::SHORTCUT_TARGETS))],
            'config.shortcuts.*.social_title' => ['nullable', 'string', 'max:30'],
            'config.shortcuts.*.social_items' => ['nullable', 'array', 'max:20'],
            'config.shortcuts.*.social_items.*' => ['array:platform,account,icon_key,enabled'],
            'config.shortcuts.*.social_items.*.platform' => ['nullable', 'string', 'max:30'],
            'config.shortcuts.*.social_items.*.account' => ['nullable', 'string', 'max:160'],
            'config.shortcuts.*.social_items.*.enabled' => ['required', 'boolean'],
            'config.shortcuts.*.social_items.*.icon_key' => ['nullable', 'string', 'regex:~^settings/mini-shortcuts/[0-9a-f-]{36}\.webp$~D'],
            'config.shortcuts.*.resource' => ['nullable', 'string', 'max:128'],
            'config.topics.*.slug' => ['nullable', 'string', 'max:128'],
            'config.menus.*.category_id' => ['nullable', 'integer', 'min:1'],
            'config.notices.*.body' => ['nullable', 'string', 'max:5000'],
            'config.notices.*.start' => ['nullable', 'date_format:Y-m-d H:i'],
            'config.notices.*.end' => ['nullable', 'date_format:Y-m-d H:i'],
        ];
        $config = Validator::make(['config' => $config], $rules, [
            'config.shortcuts.*.social_title.string' => '弹窗标题必须为文字。',
            'config.shortcuts.*.social_title.max' => '弹窗标题不能超过30个字符。',
            'config.shortcuts.*.social_items.array' => '社交媒体列表格式无效。',
            'config.shortcuts.*.social_items.max' => '每个弹窗最多配置20项社交媒体。',
            'config.shortcuts.*.social_items.*.array' => '社交媒体项目格式无效。',
            'config.shortcuts.*.social_items.*.platform.string' => '平台名称必须为文字。',
            'config.shortcuts.*.social_items.*.platform.max' => '平台名称不能超过30个字符。',
            'config.shortcuts.*.social_items.*.account.string' => '账号名或网址必须为文字。',
            'config.shortcuts.*.social_items.*.account.max' => '账号名或网址不能超过160个字符。',
            'config.shortcuts.*.social_items.*.enabled.required' => '请选择社交媒体启用状态。',
            'config.shortcuts.*.social_items.*.enabled.boolean' => '社交媒体启用状态无效。',
            'config.shortcuts.*.social_items.*.icon_key.regex' => '请使用后台上传的社交媒体图标。',
            'config.shortcuts.*.icon_key.regex' => '请使用后台上传的入口图标，不支持外部地址或其他文件。',
            'config.notices.*.start.date_format' => '公告开始时间请使用有效的“年-月-日 时:分”格式。',
            'config.notices.*.end.date_format' => '公告结束时间请使用有效的“年-月-日 时:分”格式。',
        ])->validate()['config'];
        if (! $publish) {
            return $config;
        }
        $enabled = fn (string $key) => collect($config[$key])->where('enabled', true)->values();
        $invalid = function (bool $condition, string $message): void {
            if ($condition) {
                throw ValidationException::withMessages(['data' => $message]);
            }
        };
        $invalid($enabled('shortcuts')->isEmpty(), '请至少启用一个快捷入口。');
        foreach ($config['shortcuts'] as $index => $row) {
            if ($row['enabled'] && filled($row['icon_key'] ?? null) && ! app(MiniBannerMedia::class)->url($row['icon_key'])) {
                throw ValidationException::withMessages(['config.shortcuts.'.$index.'.icon_key' => '入口图标不存在，请重新上传或移除后使用默认图标。']);
            }
        }
        // 全部菜单由前台固定保留，不要求管理员额外配置。
        foreach (['shortcuts', 'menus', 'notices'] as $key) {
            foreach ($enabled($key) as $row) {
                $invalid(blank($row['title'] ?? null), '启用项目必须填写名称。');
            }
        }
        foreach ($enabled('banners') as $row) {
            $dedicated = filled($row['image_key'] ?? null);
            $invalid($dedicated && filled($row['photo_id'] ?? null), '轮播请在图库图片和专用运营图中选择一种。');
            if ($dedicated) {
                $invalid(! app(MiniBannerMedia::class)->url($row['image_key']), '专用运营图不存在，请重新上传。');
            } else {
                $photo = app(MiniHomepage::class)->publicPhotos()->find($row['photo_id'] ?? 0);
                $invalid(! $photo || ! PublicMediaUrl::display($photo), '轮播必须选择可公开展示的图片。');
            }
        }
        foreach (['banners', 'shortcuts'] as $key) {
            foreach ($enabled($key) as $row) {
                if ($key === 'shortcuts' && ($row['target'] ?? '') === 'SOCIAL') {
                    $invalid(blank($row['social_title'] ?? null), '请填写社交媒体弹窗标题。');
                    $items = collect($row['social_items'] ?? [])->where('enabled', true);
                    $invalid($items->isEmpty(), '社交媒体弹窗请至少启用一个账号。');
                    foreach ($items as $item) {
                        $invalid(blank($item['platform'] ?? null) || blank($item['account'] ?? null), '请填写启用的社交媒体平台名称和账号名或网址。');
                        $invalid(filled($item['icon_key'] ?? null) && ! app(MiniBannerMedia::class)->url($item['icon_key']), '社交媒体图标不存在，请重新上传或移除。');
                    }
                    continue;
                }
                if ($key === 'banners' && blank($row['target'] ?? null)) {
                    $invalid(filled(($row['target'] ?? '') === 'WEB' ? ($row['external_url'] ?? null) : ($row['resource'] ?? null)), '不跳转的轮播不能保留关联目标。');
                    continue;
                }
                $invalid(! app(MiniHomepage::class)->target($row['target'] ?? '', ($row['target'] ?? '') === 'WEB' ? ($row['external_url'] ?? null) : ($row['resource'] ?? null)), '请选择有效去向；外部网页必须使用有效的HTTPS域名地址。');
            }
        }
        $slugs = $enabled('topics')->pluck('slug');
        $invalid($slugs->duplicates()->isNotEmpty(), '热门专题不能重复选择。');
        foreach ($slugs as $slug) {
            $invalid(! app(MiniHomepage::class)->topic($slug ?? ''), '所选专题已停用或不存在。');
        }
        foreach ($enabled('menus') as $row) {
            $invalid(filled($row['category_id'] ?? null) && ! app(MiniHomepage::class)->category((int) $row['category_id']), '照片菜单必须引用公开分类。');
        }
        $invalid($enabled('menus')->pluck('category_id')->map(fn ($id) => $id ?: 0)->duplicates()->isNotEmpty(), '照片菜单不能重复引用同一分类。');
        foreach ($enabled('notices') as $row) {
            $invalid(blank($row['body'] ?? null), '启用公告必须填写正文。');
            $invalid(filled($row['start'] ?? null) && filled($row['end'] ?? null) && $row['end'] <= $row['start'], '公告结束时间必须晚于开始时间。');
        }

        return $config;
    }
}
