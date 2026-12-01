<?php

namespace App\Services;

use App\Models\ContributorProfile;
use App\Models\SupporterProfile;
use App\Models\User;
use Illuminate\Http\Request;

class MiniSupporters
{
    public function status(User $user): array
    {
        abort_unless(app(MiniAgreements::class)->hasCurrentConsent($user), 409, '请重新登录并确认当前协议。');
        $supporter = $user->supporterProfile;
        $contributor = $user->contributorProfile;
        return ['is_supporter' => $user->isSupporter(),
            'supporter_hidden' => $supporter !== null && ! $supporter->show_publicly,
            'contributor_hidden' => $contributor !== null && $contributor->revoked_at === null && ! $contributor->is_public];
    }

    public function payload(Request $request): array
    {
        $data = $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $contributors = fn ($q) => $q->where('is_public', true)->whereNull('revoked_at');
        $supporters = fn ($q) => $q->public()->where('total_amount_cents', '>', 0);
        // 以用户为单位合并公开身份，隐藏身份不能因另一身份公开而泄漏。
        $query = User::query()->where('status', 'active')->whereNull('banned_until')
            ->where(fn ($q) => $q->whereHas('contributorProfile', $contributors)->orWhereHas('supporterProfile', $supporters))
            ->with(['contributorProfile' => $contributors, 'supporterProfile' => $supporters])
            ->withExists(['contributorProfile as public_contributor' => $contributors])
            ->addSelect(['contributor_order' => ContributorProfile::select('sort_order')->whereColumn('user_id', 'users.id')->where('is_public', true)->whereNull('revoked_at')->limit(1),
                'support_date' => SupporterProfile::select('last_supported_at')->whereColumn('user_id', 'users.id')->public()->where('total_amount_cents', '>', 0)->limit(1)])
            ->orderByDesc('public_contributor')->orderBy('contributor_order')->orderByDesc('support_date')->orderBy('users.id');
        $rows = $query->paginate(10, ['*'], 'page', (int) ($data['page'] ?? 1));
        return ['items' => $rows->getCollection()->map(function (User $user): array {
            $contributor = $user->contributorProfile;
            $supporter = $user->supporterProfile;
            $roles = [];
            if ($contributor) $roles[] = '档案共建者';
            if ($supporter) $roles[] = $user->isSupporter() ? $this->supportLabel($supporter->badge_level) : '历史支持者';
            return ['id' => $contributor ? 'contributor-'.$contributor->id : 'supporter-'.$supporter->id,
                'display_name' => $contributor ? ($contributor->display_name ?: $user->name) : $supporter->displayName(),
                'avatar_url' => filled($user->avatar_url) ? url($user->avatar) : null,
                'roles' => $roles,
                'date' => ($contributor ? $contributor->granted_at : $supporter->last_supported_at)?->format('Y-m-d')];
        })->values(), 'total' => $rows->total(), 'page' => $rows->currentPage(), 'has_more' => $rows->hasMorePages()];
    }

    private function supportLabel(string $level): string
    {
        // 沿用现有月/赛季/年方案的等级映射；其他旧等级不推断支持周期。
        return ['supporter' => '月度守护者', 'silver' => '赛季守护者', 'gold' => '年度守护者'][$level] ?? '本站支持者';
    }
}
