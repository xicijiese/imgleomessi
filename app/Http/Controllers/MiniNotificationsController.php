<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\MiniAgreements;
use App\Services\MiniNotificationTarget;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MiniNotificationsController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['read', 'unread'])],
            'type' => ['nullable', Rule::in(['comment_review', 'report_result', 'account_status', 'system'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        $user = $request->user();
        abort_unless(app(MiniAgreements::class)->hasCurrentConsent($user), 409, '请重新登录并确认当前协议。');
        $query = $user->notifications()->latest('created_at')->latest('id');
        if (($data['status'] ?? '') === 'unread') $query->whereNull('read_at');
        if (($data['status'] ?? '') === 'read') $query->whereNotNull('read_at');
        if (filled($data['type'] ?? null)) {
            // 勋章、回复等既有分类在已确认的四种界面类型中归为系统通知。
            $data['type'] === 'system'
                ? $query->where(fn ($q) => $q->whereNotIn('data->category', ['comment_review', 'report_result', 'account_status'])->orWhereNull('data->category'))
                : $query->where('data->category', $data['type']);
        }
        $rows = $query->paginate(3, ['*'], 'page', (int) ($data['page'] ?? 1));
        return $this->json(['items' => $rows->getCollection()->map(function ($row) {
            $data = $row->data;
            $category = $data['category'] ?? 'system';
            return ['id' => $row->id, 'category' => in_array($category, ['comment_review', 'report_result', 'account_status'], true) ? $category : 'system',
                'title' => is_string($data['title'] ?? null) ? $data['title'] : '系统通知',
                'message' => is_string($data['message'] ?? null) ? $data['message'] : '',
                'has_target' => filled($data['target_type'] ?? null) || filled($data['url'] ?? null),
                'is_read' => $row->read_at !== null, 'read_at' => $row->read_at?->format('Y-m-d H:i'),
                'created_at' => $row->created_at?->format('Y-m-d H:i')];
        }), 'total' => $rows->total(), 'page' => $rows->currentPage(), 'has_more' => $rows->hasMorePages(),
            'unread_count' => $user->unreadNotifications()->count()]);
    }

    public function read(Request $request, string $notification)
    {
        return DB::transaction(function () use ($request, $notification) {
            $user = $this->currentUser($request);
            $row = $user->notifications()->whereKey($notification)->lockForUpdate()->firstOrFail();
            $row->markAsRead();
            return $this->json(['id' => $row->id, 'is_read' => true, 'unread_count' => $user->unreadNotifications()->count()]);
        });
    }

    public function readAll(Request $request)
    {
        return DB::transaction(function () use ($request) {
            $user = $this->currentUser($request);
            // 不接收筛选条件，只更新本人当前未读记录，重复请求不改首次阅读时间。
            $user->unreadNotifications()->update(['read_at' => now()]);
            return $this->json(['read' => true, 'unread_count' => $user->unreadNotifications()->count()]);
        });
    }

    public function target(Request $request, string $notification, MiniNotificationTarget $targets)
    {
        $user = $request->user();
        abort_unless(app(MiniAgreements::class)->hasCurrentConsent($user), 409, '请重新登录并确认当前协议。');
        $row = $user->notifications()->whereKey($notification)->firstOrFail();
        // 解析和阅读正文都不改变已读状态；点击时再次核对当前目标权限。
        return $this->json($targets->resolve($user, $row->data));
    }

    private function currentUser(Request $request): User
    {
        $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
        abort_unless($user->status === 'active' && ! $user->isBanned()
            && (int) $user->session_version === (int) $request->user()->currentAccessToken()->user_session_version, 401);
        abort_unless(app(MiniAgreements::class)->hasCurrentConsent($user), 409, '请重新登录并确认当前协议。');
        return $user;
    }

    private function json(array $data)
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }
}
