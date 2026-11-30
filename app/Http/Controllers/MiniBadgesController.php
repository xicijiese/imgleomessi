<?php

namespace App\Http\Controllers;

use App\Models\Badge;
use App\Models\SponsorshipPlan;
use App\Models\User;
use App\Services\BadgeService;
use App\Services\MiniAgreements;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MiniBadgesController extends Controller
{
    public function index(Request $request, BadgeService $badges)
    {
        return DB::transaction(function () use ($request, $badges) {
            $user = $this->currentUser($request);
            // 复用网站授勋和撤销保护，只返回现有服务的公开勋章字段。
            $data = $badges->userCenterPage($user, []);
            $data['badges'] = array_map(function (array $badge): array {
                if ($badge['image_url']) $badge['image_url'] = url($badge['image_url']);
                return $badge;
            }, $data['badges']);
            $active = $user->isSupporter();
            $level = $active ? $user->supporterProfile?->badge_level : null;
            return response()->json(['data' => ['badges' => $data['badges'],
                'identity' => in_array($user->role, ['admin', 'editor', 'submitter'], true) ? $user->accountIdentityLabel()
                    : ($active ? (SponsorshipPlan::BADGE_LEVELS[$level] ?? '本站支持者') : '普通用户'),
                'support' => ['active' => $active, 'label' => $active ? (SponsorshipPlan::BADGE_LEVELS[$level] ?? '本站支持者') : '普通用户',
                    'until' => $active ? $user->supporter_until?->toIso8601String() : null]]])->header('Cache-Control', 'no-store');
        });
    }

    public function equip(Request $request, Badge $badge, BadgeService $badges)
    {
        $data = $request->validate(['equipped' => ['required', 'boolean']]);
        return DB::transaction(function () use ($request, $badge, $badges, $data) {
            $user = $this->currentUser($request);
            $entry = $badges->equip($user, $badge, $data['equipped']);
            return response()->json(['data' => ['id' => $badge->id, 'equipped' => (bool) $entry->equipped]])->header('Cache-Control', 'no-store');
        });
    }

    private function currentUser(Request $request): User
    {
        $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
        abort_unless($user->status === 'active' && ! $user->isBanned()
            && (int) $user->session_version === (int) $request->user()->currentAccessToken()->user_session_version, 401);
        abort_unless(app(MiniAgreements::class)->hasCurrentConsent($user), 409, '请重新登录并确认当前协议。');
        return $user;
    }
}
