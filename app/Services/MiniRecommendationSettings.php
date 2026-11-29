<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MiniRecommendationSettings
{
    public const DEFAULT_GROUPS = ['career-stage', 'competition', 'season', 'year', 'scene'];

    public function defaults(): array
    {
        return ['categories' => collect(\App\Models\Category::ROOT_CATEGORIES)->map(fn ($name, $slug) => ['slug' => $slug, 'enabled' => in_array($slug, self::DEFAULT_GROUPS, true)])->values()->all(),
            'gallery' => [], 'albums' => [], 'topics' => []];
    }

    public function groups(array $config): array
    {
        return collect($config['categories'])->where('enabled', true)->pluck('slug')->all();
    }

    public function orderedGroups(array $groups, array $config): array
    {
        $groups = collect($groups)->keyBy('slug');
        return collect($this->groups($config))->map(fn ($slug) => $groups->get($slug))->filter()->values()->all();
    }

    public function pins(array $config, string $key): array
    {
        return array_column($config[$key], 'id');
    }

    public function focal(array $config, string $key, string $id): array
    {
        $pin = collect($config[$key])->firstWhere('id', $id);
        return ['x' => (int) ($pin['x'] ?? 50), 'y' => (int) ($pin['y'] ?? 50)];
    }

    public function publicAlbums(): \Illuminate\Database\Eloquent\Builder
    {
        return \App\Models\Album::published()->whereHas('photos', fn ($query) => $query->whereIn('photos.id', app(MiniHomepage::class)->publicPhotos()->select('photos.id')));
    }

    public function label(string $key, string $id): ?string
    {
        return match ($key) {
            'gallery' => app(MiniHomepage::class)->publicPhotos()->where('uuid', $id)->value('title'),
            'albums' => $this->publicAlbums()->where('slug', $id)->value('title'),
            'topics' => app(MiniHomepage::class)->topic($id)['title'] ?? null,
            default => null,
        };
    }

    public function choices(string $key, string $search = ''): array
    {
        if ($key === 'topics') return collect(app(MiniHomepage::class)->topics())->filter(fn ($item) => mb_stripos($item['title'], trim($search)) !== false)->take(50)->pluck('title', 'slug')->all();
        $query = $key === 'gallery' ? app(MiniHomepage::class)->publicPhotos() : $this->publicAlbums();
        return $query->where('title', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($search)).'%')->orderByDesc('id')->limit(50)->pluck('title', $key === 'gallery' ? 'uuid' : 'slug')->all();
    }

    public function validatePublication(array $config): void
    {
        $errors = [];
        foreach ($this->groups($config) as $slug) {
            if (! \App\Models\Category::roots()->where('slug', $slug)->where('visibility', 'public')->exists()) {
                $errors['data.categories'] = '启用分类已隐藏或不存在，请先调整分类选择。';
            }
        }
        $limits = app(MiniListSettings::class)->published()['config'];
        foreach (['gallery', 'albums', 'topics'] as $key) {
            if (count($config[$key]) > $limits[$key]['per_page']) $errors['data.'.$key] = '置顶数量超过当前A02发布加载上限，请先调整置顶或加载数量。';
            foreach ($config[$key] as $index => $item) {
                if ($this->label($key, $item['id']) === null) $errors['data.'.$key.'.'.$index.'.id'] = '所选内容已隐藏、下架或失效，请移除后再发布。';
            }
        }
        if ($errors) throw ValidationException::withMessages($errors);
    }

    public function state(): array
    {
        $row = DB::table('mini_config_states')->where('scope', 'recommendations')->first();

        return ['revision' => (int) ($row?->draft_revision ?? 0), 'published_version' => (int) ($row?->published_version ?? 0),
            'config' => MiniConfigSnapshot::draft($row?->draft, $this->defaults(), fn ($data) => $this->validator($data)->validate()['data'])];
    }

    public function published(): array
    {
        $row = DB::table('mini_config_states')->where('scope', 'recommendations')->first();
        $version = $row?->published_version ? DB::table('mini_config_versions')->where('scope', 'recommendations')->where('version', $row->published_version)->first() : null;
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
        $input = $request->validate(['recommendation_version' => 'nullable|integer|min:0']);
        $snapshot = $this->published();
        // 翻页期间发布新数量时拒绝混合页边界，客户端保留现有内容并提示刷新。
        abort_if(isset($input['recommendation_version']) && (int) $input['recommendation_version'] !== $snapshot['version'], 409, '推荐配置已更新，请重新加载。');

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
        $previous = DB::table('mini_config_versions')->where('scope', 'recommendations')->where('version', '<', $publishedVersion)->orderByDesc('version')->first();
        if (! $previous || (int) $previous->schema_version !== 1) {
            throw ValidationException::withMessages(['data' => '没有可载入的上一发布版本。']);
        }

        return $this->write($actor, MiniConfigSnapshot::restore($previous), $revision, null, $publishedVersion);
    }

    private function validator(array $config): \Illuminate\Contracts\Validation\Validator
    {
        $rules = ['data' => 'required|array:categories,gallery,albums,topics', 'data.categories' => 'required|array|size:8',
            'data.categories.*' => 'array:slug,enabled', 'data.categories.*.slug' => ['required', 'distinct', Rule::in(array_keys(\App\Models\Category::ROOT_CATEGORIES))],
            'data.categories.*.enabled' => 'required|boolean'];
        foreach (['gallery' => 40, 'albums' => 24, 'topics' => 12] as $key => $max) {
            $rules['data.'.$key] = 'present|array|max:'.$max;
            $rules['data.'.$key.'.*'] = 'array:id'.($key === 'gallery' ? '' : ',x,y');
            $rules['data.'.$key.'.*.id'] = ['required', 'string', 'max:190', 'distinct'];
            if ($key !== 'gallery') {
                foreach (['x', 'y'] as $axis) $rules['data.'.$key.'.*.'.$axis] = 'required|integer|min:0|max:100';
            }
        }
        return Validator::make(['data' => $config], $rules, ['*.distinct' => '不能重复选择相同分类或置顶内容。', '*.max' => '数量或焦点数值超过允许上限。']);
    }

    private function write(User $actor, array $config, int $revision, ?int $publishedVersion, ?int $restoreVersion = null): array
    {
        abort_unless($actor->isAdministrator(), 403);
        $config = $this->validator($config)->validate()['data'];

        return DB::transaction(function () use ($actor, $config, $revision, $publishedVersion, $restoreVersion): array {
            $currentAdmin = User::whereKey($actor->id)->lockForUpdate()->first();
            abort_unless($currentAdmin?->isAdministrator(), 403);
            // A02/A03统一先锁lists，再锁recommendations，避免上限校验竞争和反向死锁。
            DB::table('mini_config_states')->insertOrIgnore(['scope' => 'lists', 'draft_revision' => 0, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('mini_config_states')->where('scope', 'lists')->lockForUpdate()->first();
            DB::table('mini_config_states')->insertOrIgnore(['scope' => 'recommendations', 'draft_revision' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $state = DB::table('mini_config_states')->where('scope', 'recommendations')->lockForUpdate()->first();
            if ((int) $state->draft_revision !== $revision || (($publishedVersion ?? $restoreVersion) !== null && (int) $state->published_version !== ($publishedVersion ?? $restoreVersion))) {
                throw ValidationException::withMessages(['data' => '配置已被其他管理员更新，请重新加载后再操作。']);
            }
            $version = (int) $state->published_version;
            if ($publishedVersion !== null) {
                $this->validatePublication($config);
                $version++;
                DB::table('mini_config_versions')->insert(['scope' => 'recommendations', 'version' => $version, 'schema_version' => 1, 'payload' => json_encode($config, JSON_THROW_ON_ERROR), 'actor_id' => $actor->id, 'created_at' => now()]);
            }
            DB::table('mini_config_states')->where('scope', 'recommendations')->update(['draft' => json_encode($config, JSON_THROW_ON_ERROR), 'draft_revision' => $revision + 1, 'published_version' => $version ?: null, 'updated_by' => $actor->id, 'updated_at' => now()]);
            app(AdminAuditService::class)->record($actor, $publishedVersion !== null ? 'mini.recommendations.published' : ($restoreVersion !== null ? 'mini.recommendations.previous_loaded' : 'mini.recommendations.draft_saved'), null, ['revision' => $revision], ['revision' => $revision + 1, 'published_version' => $version]);

            return $this->state();
        });
    }
}
