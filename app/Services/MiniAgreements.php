<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class MiniAgreements
{
    public function current(): array
    {
        $versions = DB::table('mini_agreement_versions')->where('channel', 'mini')->whereIn('type', ['terms', 'privacy'])
            ->whereNotNull('published_at')->where('published_at', '<=', now())->orderByDesc('published_at')->orderByDesc('id')
            ->get()->unique('type')->values();
        abort_unless($versions->count() === 2, 503, '注册协议尚未就绪。');
        foreach ($versions as $version) {
            $this->checkContent($version);
        }

        return $versions->map(fn ($version) => ['id' => (int) $version->id, 'type' => $version->type,
            'version' => $version->version, 'content' => $version->content, 'effective_on' => $version->effective_on ?? null, 'published_at' => $version->published_at])->all();
    }

    public function hasCurrentConsent(User $user): bool
    {
        try {
            $ids = array_column($this->current(), 'id');
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode() === 503) {
                return false;
            }
            throw $error;
        }

        return DB::table('mini_agreement_consents')->where('user_id', $user->id)->where('source', 'mini')
            ->whereIn('agreement_version_id', $ids)->count() === count($ids);
    }

    // 调用方置于账号事务内；签令牌或绑定失败时一起回滚。
    public function recordConsent(User $user, array $input): void
    {
        $data = Validator::make($input, ['accepted' => ['required', 'accepted'],
            'agreement_ids' => ['required', 'array', 'size:2'], 'agreement_ids.*' => ['required', 'integer', 'distinct']])->validate();
        $versions = DB::table('mini_agreement_versions')->where('channel', 'mini')->whereIn('type', ['terms', 'privacy'])
            ->whereNotNull('published_at')->where('published_at', '<=', now())->orderByDesc('published_at')->orderByDesc('id')->lockForUpdate()->get()->unique('type')->values();
        abort_unless($versions->count() === 2, 503, '小程序协议尚未就绪。');
        $ids = array_map('intval', $data['agreement_ids']);
        sort($ids);
        $current = $versions->pluck('id')->map(fn ($id): int => (int) $id)->sort()->values()->all();
        abort_unless($ids === $current, 409, '协议已更新，请重新阅读并同意。');
        foreach ($versions as $version) {
            $this->checkContent($version);
            DB::table('mini_agreement_consents')->insertOrIgnore(['user_id' => $user->id, 'agreement_version_id' => $version->id,
                'accepted_at' => now(), 'source' => 'mini']);
        }
    }

    // 发布后只能另建版本；摘要同时作为草稿编辑的并发校验依据。
    public function saveDraft(User $actor, array $input, ?int $id = null, ?string $expectedHash = null, ?int $expectedRevision = null): int
    {
        $data = Validator::make($input, [
            'type' => ['required', Rule::in(['terms', 'privacy'])],
            'version' => ['required', 'string', 'max:32', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/'],
            'content' => ['required', 'string', 'max:200000', 'not_regex:/\x00/'],
            'effective_on' => ['nullable', 'date_format:Y-m-d'],
        ])->validate();
        if (trim($data['content']) === '') {
            throw ValidationException::withMessages(['content' => '请填写完整正文。']);
        }
        try {
            return DB::transaction(function () use ($actor, $data, $id, $expectedHash, $expectedRevision): int {
                $admin = $this->administrator($actor);
                $hash = hash('sha256', $data['content']);
                if ($id !== null) {
                    $row = DB::table('mini_agreement_versions')->where('id', $id)->where('channel', 'mini')->lockForUpdate()->first();
                    abort_unless($row, 404);
                    abort_if($row->published_at !== null, 409, '已发布的协议不可修改，请新建版本。');
                    abort_unless($expectedHash !== null && hash_equals($row->content_sha256, $expectedHash) && (int) $row->draft_revision === ($expectedRevision ?? 0), 409, '草稿已变化，请重新读取。');
                    abort_unless($row->type === $data['type'] && $row->version === $data['version'], 409, '草稿类型或版本号不能改写，请新建版本。');
                    DB::table('mini_agreement_versions')->where('id', $id)->update(['content' => $data['content'], 'content_sha256' => $hash,
                        'effective_on' => array_key_exists('effective_on', $data) ? $data['effective_on'] : $row->effective_on, 'draft_revision' => $row->draft_revision + 1]);
                } else {
                    $id = DB::table('mini_agreement_versions')->insertGetId(['channel' => 'mini'] + $data + ['content_sha256' => $hash]);
                }
                app(AdminAuditService::class)->record($admin, 'mini.agreements.draft_saved', null, [], ['id' => $id, 'type' => $data['type'], 'version' => $data['version'], 'sha256' => $hash]);

                return $id;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['version' => '该协议版本号已存在，请另建版本。']);
        }
    }

    public function publishPair(User $actor, array $input, bool $reviewed = false): void
    {
        $data = Validator::make(['versions' => $input], ['versions' => ['required', 'array', 'size:2'],
            'versions.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'versions.*.revision' => ['required', 'integer', 'min:0'],
            'versions.*.sha256' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/']])->validate()['versions'];
        $this->publishVersions($actor, $data, $reviewed);
    }

    public function publishVersion(User $actor, string $type, array $input, bool $reviewed = false): void
    {
        abort_unless(in_array($type, ['terms', 'privacy'], true), 404);
        $data = Validator::make($input, ['id' => ['required', 'integer', 'min:1'],
            'revision' => ['required', 'integer', 'min:0'], 'sha256' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/']])->validate();
        $this->publishVersions($actor, [$data], $reviewed, $type);
    }

    private function publishVersions(User $actor, array $data, bool $reviewed, ?string $type = null): void
    {
        DB::transaction(function () use ($actor, $data, $reviewed, $type): void {
            $admin = $this->administrator($actor);
            abort_unless($reviewed, 422, $type === null ? '请先人工核对两份完整文本。' : '请先人工核对这份完整文本。');
            // 统一锁序，独立发布与既有成对发布共用历史及并发保护。
            $rows = DB::table('mini_agreement_versions')->where('channel', 'mini')->orderBy('id')->lockForUpdate()->get();
            $selected = $rows->whereIn('id', array_column($data, 'id'))->values();
            if ($type === null) {
                abort_unless($selected->count() === 2 && $selected->pluck('type')->sort()->values()->all() === ['privacy', 'terms'], 409, '请选择用户协议和隐私政策各一个版本。');
            } else {
                abort_unless($selected->count() === 1 && $selected->first()->type === $type, 409, '协议类型或草稿已变化，请重新读取。');
            }
            foreach ($selected as $row) {
                abort_if($row->published_at !== null, 409, '已发布版本不能再次发布或覆盖，请新建版本。');
                $review = collect($data)->firstWhere('id', $row->id);
                abort_unless(hash_equals($row->content_sha256, $review['sha256']) && (int) $row->draft_revision === (int) $review['revision'], 409, '草稿已变化，请重新审阅。');
                abort_unless($row->effective_on !== null && $row->effective_on <= now('Asia/Shanghai')->toDateString(), 409, '请填写已到期的生效日期；未来日期请到期后手动发布。');
                $this->checkContent($row);
                $latestId = $rows->where('type', $row->type)->whereNotNull('published_at')->max('id');
                abort_if($latestId !== null && $row->id < $latestId, 409, '已有更新发布版本，请重新建立本次草稿。');
            }
            DB::table('mini_agreement_versions')->whereIn('id', $selected->pluck('id'))->update(['published_at' => now()]);
            app(AdminAuditService::class)->record($admin, 'mini.agreements.published', null, [], ['versions' => $selected->map(fn ($row) => [
                'id' => (int) $row->id, 'type' => $row->type, 'version' => $row->version, 'sha256' => $row->content_sha256, 'effective_on' => $row->effective_on, 'revision' => $row->draft_revision,
            ])->all()]);
        });
    }

    private function administrator(User $actor): User
    {
        $admin = User::whereKey($actor->id)->lockForUpdate()->first();
        abort_unless($admin && $admin->isAdministrator(), 403);

        return $admin;
    }

    private function checkContent(object $version): void
    {
        abort_unless(trim($version->content) !== '' && hash_equals($version->content_sha256, hash('sha256', $version->content)), 503, '注册协议暂时不可用。');
    }
}
