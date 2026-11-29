<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MiniListSettings
{
    public const PAGES = ['gallery' => ['图库 M02', 20, 40], 'albums' => ['相册列表 M03', 12, 24], 'topics' => ['专题列表 M04', 6, 12], 'album' => ['相册详情 M07', 20, 40], 'topic' => ['专题详情关联相册 M08', 12, 24]];
    public const GALLERY_SORTS = ['published_desc' => '最新发布', 'event_desc' => '事件日期新到旧', 'event_asc' => '事件日期旧到新', 'hot_desc' => '综合热度', 'favorites_desc' => '最多收藏', 'likes_desc' => '最多点赞', 'comments_desc' => '最多评论'];
    public const ALBUM_SORTS = ['default' => '默认排序', 'published_desc' => '最新发布', 'published_asc' => '最早发布', 'updated_desc' => '最近更新'];

    public function defaults(): array
    {
        $config = [];
        foreach (self::PAGES as $key => $definition) {
            $config[$key] = ['per_page' => $definition[1]];
        }
        $config['gallery']['sort'] = 'published_desc';
        $config['albums']['sort'] = 'default';

        return $config;
    }

    public function state(): array
    {
        $row = DB::table('mini_config_states')->where('scope', 'lists')->first();

        return ['revision' => (int) ($row?->draft_revision ?? 0), 'published_version' => (int) ($row?->published_version ?? 0),
            'config' => MiniConfigSnapshot::draft($row?->draft, $this->defaults(), fn ($data) => $this->validator($data)->validate()['data'])];
    }

    public function published(): array
    {
        $row = DB::table('mini_config_states')->where('scope', 'lists')->first();
        $version = $row?->published_version ? DB::table('mini_config_versions')->where('scope', 'lists')->where('version', $row->published_version)->first() : null;
        $config = $version ? json_decode($version->payload, true) : null;
        if (is_array($config)) $config = array_intersect_key($config, $this->defaults());
        // 缺失或不兼容的配置不能让匿名内容读取崩溃，回退有界初值。
        if (! is_array($config) || $this->validator($config)->fails() || (int) $version->schema_version !== 1) {
            return ['version' => 0, 'config' => $this->defaults()];
        }

        return ['version' => (int) $version->version, 'config' => $config];
    }

    public function preview(array $config): array
    {
        return ['version' => 0, 'config' => $this->validator($config)->validate()['data']];
    }

    public function snapshot(Request $request): array
    {
        $input = $request->validate(['config_version' => 'nullable|integer|min:0']);
        $snapshot = $this->published();
        // 翻页期间发布新数量时拒绝混合页边界，客户端保留现有内容并提示刷新。
        abort_if(isset($input['config_version']) && (int) $input['config_version'] !== $snapshot['version'], 409, '列表配置已更新，请重新加载。');

        return $snapshot;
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
        $previous = DB::table('mini_config_versions')->where('scope', 'lists')->where('version', '<', $publishedVersion)->orderByDesc('version')->first();
        if (! $previous || (int) $previous->schema_version !== 1) {
            throw ValidationException::withMessages(['data' => '没有可载入的上一发布版本。']);
        }

        return $this->write($actor, MiniConfigSnapshot::restore($previous), $revision, null, $publishedVersion);
    }

    private function validator(array $config): \Illuminate\Contracts\Validation\Validator
    {
        $rules = ['data' => 'required|array:'.implode(',', array_keys(self::PAGES))];
        foreach (self::PAGES as $key => $definition) {
            $sortable = in_array($key, ['gallery', 'albums'], true);
            $rules['data.'.$key] = 'required|array:per_page'.($sortable ? ',sort' : '');
            $rules['data.'.$key.'.per_page'] = 'required|integer|min:1|max:'.$definition[2];
            if ($sortable) {
                $rules['data.'.$key.'.sort'] = ['required', Rule::in(array_keys($key === 'gallery' ? self::GALLERY_SORTS : self::ALBUM_SORTS))];
            }
        }

        return Validator::make(['data' => $config], $rules, ['*.integer' => '每次加载数量必须为整数。', '*.min' => '每次至少加载1项。', '*.max' => '加载数量超出本页允许上限。', '*.in' => '请选择本页支持的排序方式。']);
    }

    private function write(User $actor, array $config, int $revision, ?int $publishedVersion, ?int $restoreVersion = null): array
    {
        abort_unless($actor->isAdministrator(), 403);
        $config = $this->validator($config)->validate()['data'];
        foreach ($config as &$item) { $item['per_page'] = (int) $item['per_page']; }
        unset($item);

        return DB::transaction(function () use ($actor, $config, $revision, $publishedVersion, $restoreVersion): array {
            $currentAdmin = User::whereKey($actor->id)->lockForUpdate()->first();
            abort_unless($currentAdmin?->isAdministrator(), 403);
            DB::table('mini_config_states')->insertOrIgnore(['scope' => 'lists', 'draft_revision' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $state = DB::table('mini_config_states')->where('scope', 'lists')->lockForUpdate()->first();
            if ((int) $state->draft_revision !== $revision || (($publishedVersion ?? $restoreVersion) !== null && (int) $state->published_version !== ($publishedVersion ?? $restoreVersion))) {
                throw ValidationException::withMessages(['data' => '配置已被其他管理员更新，请重新加载后再操作。']);
            }
            $version = (int) $state->published_version;
            if ($publishedVersion !== null) {
                DB::table('mini_config_states')->where('scope', 'recommendations')->lockForUpdate()->first();
                $recommendations = app(MiniRecommendationSettings::class)->published()['config'];
                foreach (['gallery', 'albums', 'topics'] as $key) {
                    if (count($recommendations[$key]) > $config[$key]['per_page']) {
                        throw ValidationException::withMessages(['data.'.$key.'.per_page' => '新数量小于当前已发布的置顶数量，请先减少A03置顶再发布。']);
                    }
                }
                $version++;
                DB::table('mini_config_versions')->insert(['scope' => 'lists', 'version' => $version, 'schema_version' => 1, 'payload' => json_encode($config, JSON_THROW_ON_ERROR), 'actor_id' => $actor->id, 'created_at' => now()]);
            }
            DB::table('mini_config_states')->where('scope', 'lists')->update(['draft' => json_encode($config, JSON_THROW_ON_ERROR), 'draft_revision' => $revision + 1, 'published_version' => $version ?: null, 'updated_by' => $actor->id, 'updated_at' => now()]);
            app(AdminAuditService::class)->record($actor, $publishedVersion !== null ? 'mini.lists.published' : ($restoreVersion !== null ? 'mini.lists.previous_loaded' : 'mini.lists.draft_saved'), null, ['revision' => $revision], ['revision' => $revision + 1, 'published_version' => $version]);

            return $this->state();
        });
    }
}
