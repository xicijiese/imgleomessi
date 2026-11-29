<?php

namespace App\Services;

use App\Models\ShareLink;
use App\Models\ShareVisit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MiniShareVisits
{
    public function merge(string $id, string $device, string $receipt, User $visitor): void
    {
        DB::transaction(function () use ($id, $device, $receipt, $visitor): void {
            $visit = ShareVisit::whereKey($id)->lockForUpdate()->firstOrFail();
            $identity = app(SharePromotion::class)->hash('mini-visitor:'.$device);
            abort_unless(hash_equals($visit->session_hash, $this->session($identity)), 403);
            abort_unless(hash_equals($visit->receipt_hash, hash('sha256', $receipt)), 409);
            abort_if($visit->created_at->lt(now()->subMinutes(30)), 410);
            $account = app(SharePromotion::class)->hash('user:'.$visitor->id);
            abort_if($visit->account_hash && $visit->account_hash !== $account, 409);
            app(MiniShares::class)->available($visit->link);
            // 仅把已证明持有的匿名身份交给现有合并规则，不接受任意设备ID冒认。
            $request = \Illuminate\Http\Request::create('/mini-share-merge');
            $session = new \Illuminate\Session\Store('mini-share-merge', new \Illuminate\Session\ArraySessionHandler(30));
            $session->put('share_visitor_hash', $identity);
            $request->setLaravelSession($session); $request->setUserResolver(fn () => $visitor);
            app(SharePromotion::class)->mergeLogin($request);
            $visit->update(['account_hash' => $account]);
        }, 3);
    }

    public function start(string $code, string $device, ?User $visitor): array
    {
        $shares = app(MiniShares::class); $link = $shares->link($code); $shares->available($link);
        $hash = app(SharePromotion::class)->hash('mini-visitor:'.$device);
        $receipt = Str::random(48);
        return DB::transaction(function () use ($link, $hash, $visitor, $receipt): array {
            $locked = ShareLink::whereKey($link->id)->lockForUpdate()->firstOrFail();
            app(MiniShares::class)->available($locked);
            if ($visitor) DB::table('share_known_users')->insertOrIgnore(['identity' => $hash, 'user_id' => $visitor->id]);
            $unique = DB::table('share_link_audiences')->insertOrIgnore(['share_link_id' => $locked->id, 'identity' => $hash]);
            $locked->increment('visits'); if ($unique) $locked->increment('unique_visitors');
            $visit = ShareVisit::create(['id' => (string) Str::uuid(), 'share_link_id' => $locked->id,
                'visitor_hash' => $hash, 'session_hash' => $this->session($hash),
                'account_hash' => $visitor ? app(SharePromotion::class)->hash('user:'.$visitor->id) : null,
                'ip_hash' => app(SharePromotion::class)->hash('mini-no-ip'), 'receipt_hash' => hash('sha256', $receipt), 'last_tick_at' => now()]);
            return ['id' => $visit->id, 'receipt' => $receipt];
        }, 3);
    }

    private function session(string $identity): string
    {
        return app(SharePromotion::class)->hash('mini-visit:'.app(MiniShares::class)->scope().':'.$identity);
    }

    public function tick(string $id, string $device, string $receipt, bool $visible, ?User $visitor): array
    {
        return DB::transaction(function () use ($id, $device, $receipt, $visible, $visitor): array {
            $visit = ShareVisit::whereKey($id)->lockForUpdate()->firstOrFail();
            $identity = app(SharePromotion::class)->hash('mini-visitor:'.$device);
            abort_unless(hash_equals($visit->session_hash, $this->session($identity)), 403);
            abort_unless(hash_equals($visit->receipt_hash, hash('sha256', $receipt)), 409);
            abort_if($visit->created_at->lt(now()->subMinutes(30)), 410);
            $link = ShareLink::whereKey($visit->share_link_id)->lockForUpdate()->firstOrFail();
            if ($link->user_id) $link->setRelation('user', User::whereKey($link->user_id)->lockForUpdate()->firstOrFail());
            app(MiniShares::class)->available($link); $visit->setRelation('link', $link);
            if ($visit->status !== 'pending') return ['done' => true, 'status' => $visit->status];
            // 只累计服务端实际经过且连续的前台节拍，不相信客户端传来的秒数。
            $elapsed = max(0, (int) $visit->last_tick_at->diffInSeconds(now(), false));
            $visit->visible_seconds += $visible && $elapsed <= 4 ? min(2, $elapsed) : 0;
            $next = Str::random(48); $visit->receipt_hash = hash('sha256', $next); $visit->last_tick_at = now();
            if ($visitor) {
                if ($visit->account_hash && $visit->account_hash !== app(SharePromotion::class)->hash('user:'.$visitor->id)) abort(409);
                $visit->account_hash = app(SharePromotion::class)->hash('user:'.$visitor->id);
                DB::table('share_known_users')->insertOrIgnore(['identity' => $identity, 'user_id' => $visitor->id]);
            }
            $visit->save();
            if ($visit->visible_seconds >= 10) {
                $self = $link->user_id && ($visitor?->id === $link->user_id || DB::table('share_known_users')->where('identity', $identity)->where('user_id', $link->user_id)->exists());
                if (! $link->user_id || $self) $visit->update(['status' => 'excluded', 'reason' => $self ? '本人访问' : '游客普通分享']);
                else app(SharePromotion::class)->attribute($visit, $visitor);
            }
            return ['done' => $visit->status !== 'pending', 'status' => $visit->status, 'receipt' => $next, 'seconds' => $visit->visible_seconds];
        }, 3);
    }
}
