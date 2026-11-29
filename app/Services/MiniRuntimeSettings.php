<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class MiniRuntimeSettings
{
    public function defaults(): array
    {
        return ['maintenance' => false, 'message' => '小程序正在维护，请稍后重试。'];
    }

    public function state(): array
    {
        abort_unless(Schema::hasTable('mini_config_states'), 503, '小程序配置尚未就绪。');
        $row = DB::table('mini_config_states')->where('scope', 'runtime')->first();
        return ['revision' => (int) ($row?->draft_revision ?? 0), 'version' => (int) ($row?->published_version ?? 0),
            'config' => MiniConfigSnapshot::draft($row?->draft, $this->defaults(), fn ($data) => $this->validate($data))];
    }

    public function published(): array
    {
        if (! Schema::hasTable('mini_config_states') || ! Schema::hasTable('mini_config_versions')) return $this->defaults();
        $version = DB::table('mini_config_states')->where('scope', 'runtime')->value('published_version');
        $row = $version ? DB::table('mini_config_versions')->where('scope', 'runtime')->where('version', $version)->first() : null;
        if (! $version) return $this->defaults();
        abort_unless($row && (int) $row->schema_version === 1, 503, '运行配置暂不可用。');
        try {
            $payload = json_decode($row->payload, true, flags: JSON_THROW_ON_ERROR);
            return $this->validate($payload);
        }
        catch (\Throwable) { abort(503, '运行配置暂不可用，请稍后重试。'); }
    }

    public function write(User $actor, array $input, int $revision, ?int $publishVersion = null): void
    {
        $data = $this->validate($input);
        DB::transaction(function () use ($actor, $data, $revision, $publishVersion): void {
            $admin = User::whereKey($actor->id)->lockForUpdate()->first();
            abort_unless($admin?->isAdministrator(), 403);
            DB::table('mini_config_states')->insertOrIgnore(['scope' => 'runtime', 'draft_revision' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('mini_config_states')->where('scope', 'runtime')->lockForUpdate()->first();
            if ((int) $row->draft_revision !== $revision || ($publishVersion !== null && (int) $row->published_version !== $publishVersion)) {
                throw ValidationException::withMessages(['runtime' => '运行配置已被其他管理员更新，请重新读取。']);
            }
            $version = (int) $row->published_version;
            if ($publishVersion !== null) {
                $version++;
                DB::table('mini_config_versions')->insert(['scope' => 'runtime', 'version' => $version, 'schema_version' => 1,
                    'payload' => json_encode($data, JSON_THROW_ON_ERROR), 'actor_id' => $admin->id, 'created_at' => now()]);
            }
            DB::table('mini_config_states')->where('scope', 'runtime')->update(['draft' => json_encode($data, JSON_THROW_ON_ERROR),
                'draft_revision' => $revision + 1, 'published_version' => $version ?: null, 'updated_by' => $admin->id, 'updated_at' => now()]);
            app(AdminAuditService::class)->record($admin, $publishVersion === null ? 'mini.runtime.draft_saved' : 'mini.runtime.published', null, [], ['revision' => $revision + 1, 'version' => $version]);
        });
    }

    public function restore(User $actor, int $revision, int $version): void
    {
        $row = DB::table('mini_config_versions')->where('scope', 'runtime')->where('version', '<', $version)->orderByDesc('version')->first();
        if (!$row || (int)$row->schema_version !== 1) throw ValidationException::withMessages(['runtime'=>'暂无可恢复的上一发布版。']);
        $this->write($actor, MiniConfigSnapshot::restore($row), $revision);
    }

    private function validate(array $input): array
    {
        return Validator::make($input, ['maintenance'=>'required|boolean', 'message'=>'required|string|max:200|not_regex:/\\x00/'])->validate();
    }
}
