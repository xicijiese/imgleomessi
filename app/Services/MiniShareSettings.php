<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MiniShareSettings
{
    public const TYPES = ['home' => '首页 M01', 'photo' => '图片 M06', 'album' => '相册 M07', 'topic' => '专题 M08'];

    public function defaults(): array
    {
        return ['theme' => 'dark', 'defaults' => array_fill_keys(array_keys(self::TYPES),
            ['title' => '球王影像 · 为真实影像留一份可查的记录', 'cover' => null, 'x' => 50, 'y' => 50]), 'overrides' => []];
    }

    public function validate(array $data): array
    {
        $material = ['title' => 'nullable|string|max:80|not_regex:/\x00/', 'cover' => 'nullable|string|max:180',
            'x' => 'required|integer|min:0|max:100', 'y' => 'required|integer|min:0|max:100'];
        $rules = ['theme' => ['required', Rule::in(['dark', 'light'])], 'defaults' => 'required|array:home,photo,album,topic',
            'overrides' => 'present|array|max:100', 'overrides.*.enabled' => 'required|boolean',
            'overrides.*.type' => ['required', Rule::in(array_keys(self::TYPES))], 'overrides.*.key' => 'required|string|max:180'];
        foreach (array_keys(self::TYPES) as $type) {
            $rules['defaults.'.$type] = 'required|array:title,cover,x,y';
            foreach ($material as $field => $rule) $rules['defaults.'.$type.'.'.$field] = $field === 'title' ? 'required|string|max:80|not_regex:/\x00/' : $rule;
        }
        $rules['overrides.*'] = 'required|array:type,key,enabled,title,cover,x,y';
        foreach ($material as $field => $rule) $rules['overrides.*.'.$field] = $rule;
        $clean = Validator::make($data, $rules)->validate();
        $identities = [];
        foreach ($clean['overrides'] as $item) {
            $identity = $item['type'].':'.$item['key'];
            if (isset($identities[$identity])) throw ValidationException::withMessages(['data.overrides' => '同一内容只能配置一条专属素材。']);
            $identities[$identity] = true;
        }
        return $clean;
    }

    public function state(): array
    {
        $row = DB::table('mini_config_states')->where('scope', 'sharing')->first();
        return ['revision' => (int) ($row?->draft_revision ?? 0), 'version' => (int) ($row?->published_version ?? 0),
            'config' => MiniConfigSnapshot::draft($row?->draft, $this->defaults(), fn ($data) => $this->validate($data))];
    }

    public function published(): array
    {
        if (! Schema::hasTable('mini_config_states')) return $this->defaults();
        $version = DB::table('mini_config_states')->where('scope', 'sharing')->value('published_version');
        if (! $version) return $this->defaults();
        $row = DB::table('mini_config_versions')->where('scope', 'sharing')->where('version', $version)->first();
        abort_unless($row && (int) $row->schema_version === 1, 503, '分享配置暂不可用。');
        try { return $this->validate(json_decode($row->payload, true, flags: JSON_THROW_ON_ERROR)); }
        catch (\Throwable) { abort(503, '分享配置暂不可用。'); }
    }

    public function write(User $actor, array $input, int $revision, ?int $publishVersion = null): void
    {
        $data = $this->validate($input);
        DB::transaction(function () use ($actor, $data, $revision, $publishVersion): void {
            $admin = User::whereKey($actor->id)->lockForUpdate()->first();
            abort_unless($admin?->isAdministrator(), 403);
            DB::table('mini_config_states')->insertOrIgnore(['scope' => 'sharing', 'draft_revision' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('mini_config_states')->where('scope', 'sharing')->lockForUpdate()->first();
            if ((int) $row->draft_revision !== $revision || ($publishVersion !== null && (int) $row->published_version !== $publishVersion)) {
                throw ValidationException::withMessages(['data' => '配置已更新，请重新读取后操作。']);
            }
            $version = (int) $row->published_version;
            if ($publishVersion !== null) {
                foreach ($data['defaults'] as $item) $this->assertCover($item['cover']);
                foreach ($data['overrides'] as $item) {
                    if (! $item['enabled']) continue;
                    try { app(MiniShares::class)->target($item['type'], $item['key']); }
                    catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\Illuminate\Database\Eloquent\ModelNotFoundException) {
                        throw ValidationException::withMessages(['data.overrides' => '专属定制的内容已失效，请移除或重新选择公开内容。']);
                    }
                    $this->assertCover($item['cover']);
                }
                $version++;
                DB::table('mini_config_versions')->insert(['scope' => 'sharing', 'version' => $version, 'schema_version' => 1,
                    'payload' => json_encode($data, JSON_THROW_ON_ERROR), 'actor_id' => $admin->id, 'created_at' => now()]);
            }
            DB::table('mini_config_states')->where('scope', 'sharing')->update(['draft' => json_encode($data, JSON_THROW_ON_ERROR),
                'draft_revision' => $revision + 1, 'published_version' => $version ?: null, 'updated_by' => $admin->id, 'updated_at' => now()]);
            app(AdminAuditService::class)->record($admin, $publishVersion === null ? 'mini.sharing.draft_saved' : 'mini.sharing.published', null, [], ['revision' => $revision + 1, 'version' => $version]);
        });
    }

    public function restore(User $actor, int $revision, int $version): void
    {
        $row = DB::table('mini_config_versions')->where('scope', 'sharing')->where('version', '<', $version)->orderByDesc('version')->first();
        if (! $row || (int) $row->schema_version !== 1) throw ValidationException::withMessages(['data' => '暂无可恢复的上一发布版。']);
        $this->write($actor, MiniConfigSnapshot::restore($row), $revision);
    }

    private function assertCover(?string $uuid): void
    {
        if (! $uuid) return;
        $photo = app(MiniHomepage::class)->publicPhotos()->where('uuid', $uuid)->first();
        if (! $photo || ! PublicMediaUrl::display($photo)) throw ValidationException::withMessages(['data' => '封面必须选择仍公开且已有展示图的图片。']);
    }
}
