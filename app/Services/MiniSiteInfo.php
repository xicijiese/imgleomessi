<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class MiniSiteInfo
{
    public function defaults(): array
    {
        return [
            'lead' => '球王影像，是一份与球迷共同整理的梅西影像档案。',
            'background' => 'AI 生成的图片越来越多，真实影像与虚构画面也越来越难分辨。这是我们建立这份档案的重要原因之一：尽可能整理真实的影像，补全图片背后的信息，让查阅多一份依据。',
            'collect' => '持续收集与整理梅西的影像，尽可能核对来源，保留值得回看的真实瞬间。',
            'details' => '逐步补充图片时间、赛事、场景、标签等信息，让图片不只是被看见，也能被查阅和理解。',
            'community' => '欢迎球迷提供线索、补充资料和纠正错误。尚无法确认的信息会保留说明，不把待核资料当作已确认事实。',
            'recruit_intro' => '欢迎愿意持续参与的球迷一起整理梅西影像档案。你可以帮助寻找图片来源、核对时间与赛事、整理相册线索或纠正资料。请先联系管理员沟通参与方式，小程序不开放投稿、上传或在线申请。',
            'recruit_conditions' => '愿意认真核对资料，区分已确认事实和待核线索；尊重图片来源及原权利人；能清楚说明线索和依据；愿意友善沟通，并根据自己的时间持续参与。',
            'copyright' => '请准备相关图片位置、权利证明及反馈说明，交由管理员核查处理。',
            'operator' => '上海拾升文化传播有限公司', 'email' => '870709494@qq.com', 'wechat' => 'rosario-10',
        ];
    }

    public function state(): array
    {
        abort_unless(Schema::hasTable('mini_config_states'), 503, '小程序配置尚未就绪。');
        $row = DB::table('mini_config_states')->where('scope', 'site_info')->first();
        return ['revision' => (int) ($row?->draft_revision ?? 0), 'version' => (int) ($row?->published_version ?? 0),
            'config' => MiniConfigSnapshot::draft($row?->draft, $this->defaults(), fn ($data) => $this->validate($data))];
    }

    public function published(): array
    {
        if (! Schema::hasTable('mini_config_states') || ! Schema::hasTable('mini_config_versions')) return $this->defaults();
        $version = DB::table('mini_config_states')->where('scope', 'site_info')->value('published_version');
        $row = $version ? DB::table('mini_config_versions')->where('scope', 'site_info')->where('version', $version)->first() : null;
        if (! $version) return $this->defaults();
        abort_unless($row && (int) $row->schema_version === 1, 503, '站点说明暂不可用。');
        try {
            $payload = json_decode($row->payload, true, flags: JSON_THROW_ON_ERROR);
            // 仅兼容旧版缺少的招募字段；显式留空不回填公开联系方式。
            return $this->validate(array_replace(array_intersect_key($this->defaults(), array_flip(['recruit_intro', 'recruit_conditions'])), $payload));
        }
        catch (\Throwable) { abort(503, '站点说明暂不可用，请稍后重试。'); }
    }

    public function write(User $actor, array $input, int $revision, ?int $publishVersion = null): void
    {
        $data = $this->validate($input);
        DB::transaction(function () use ($actor, $data, $revision, $publishVersion): void {
            $admin = User::whereKey($actor->id)->lockForUpdate()->first();
            abort_unless($admin?->isAdministrator(), 403);
            DB::table('mini_config_states')->insertOrIgnore(['scope' => 'site_info', 'draft_revision' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('mini_config_states')->where('scope', 'site_info')->lockForUpdate()->first();
            if ((int) $row->draft_revision !== $revision || ($publishVersion !== null && (int) $row->published_version !== $publishVersion)) {
                throw ValidationException::withMessages(['info' => '说明已被其他管理员更新，请重新读取。']);
            }
            $version = (int) $row->published_version;
            if ($publishVersion !== null) {
                $version++;
                DB::table('mini_config_versions')->insert(['scope' => 'site_info', 'version' => $version, 'schema_version' => 1,
                    'payload' => json_encode($data, JSON_THROW_ON_ERROR), 'actor_id' => $admin->id, 'created_at' => now()]);
            }
            DB::table('mini_config_states')->where('scope', 'site_info')->update(['draft' => json_encode($data, JSON_THROW_ON_ERROR),
                'draft_revision' => $revision + 1, 'published_version' => $version ?: null, 'updated_by' => $admin->id, 'updated_at' => now()]);
            app(AdminAuditService::class)->record($admin, $publishVersion === null ? 'mini.site_info.draft_saved' : 'mini.site_info.published', null, [], ['revision' => $revision + 1, 'version' => $version]);
        });
    }

    public function restore(User $actor, int $revision, int $version): void
    {
        $row = DB::table('mini_config_versions')->where('scope', 'site_info')->where('version', '<', $version)->orderByDesc('version')->first();
        if (! $row || (int) $row->schema_version !== 1) throw ValidationException::withMessages(['info'=>'暂无可恢复的上一发布版。']);
        $this->write($actor, array_replace($this->defaults(), MiniConfigSnapshot::restore($row)), $revision);
    }

    private function validate(array $input): array
    {
        $rules = [];
        foreach (array_keys($this->defaults()) as $key) $rules[$key] = ['present', 'nullable', 'string', 'max:'.(in_array($key, ['operator','email','wechat']) ? 255 : 5000), 'not_regex:/\x00/'];
        $rules['email'][] = 'email';
        $clean = Validator::make($input, $rules, [
            'present' => '说明字段缺失，请重新读取后再保存。',
            'string' => '说明内容必须是文字。', 'max' => '说明内容过长，请缩短后再保存。',
            'not_regex' => '说明内容包含不支持的字符。', 'email.email' => '公开联系邮箱格式不正确。',
        ])->validate();
        return array_map(fn ($value) => trim((string) $value), $clean);
    }
}
