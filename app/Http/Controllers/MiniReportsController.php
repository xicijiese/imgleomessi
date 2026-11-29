<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Report;
use App\Models\SensitiveWord;
use App\Models\User;
use App\Services\MiniAgreements;
use App\Services\PublicCommentThreads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class MiniReportsController extends Controller
{
    public function store(Request $request, string $uuid, int $comment, PublicCommentThreads $threads)
    {
        abort_unless(Schema::hasColumns('reports', ['submission_channel', 'mini_request_id']), 503, '举报功能升级准备中，请稍后重试。');
        $data = $request->validate(['request_id' => ['nullable', 'uuid'], 'reason' => ['required', 'string', Rule::in(array_keys(Report::REASONS))], 'details' => ['nullable', 'string', 'max:1000']]);
        return DB::transaction(function () use ($request, $uuid, $comment, $threads, $data) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->status === 'active' && ! $user->isBanned()
                && (int) $user->session_version === (int) $request->user()->currentAccessToken()->user_session_version, 401);
            abort_unless(app(MiniAgreements::class)->hasCurrentConsent($user), 409, '请重新登录并确认当前协议。');
            if (! empty($data['request_id'])) {
                $previous = Report::where('user_id', $user->id)->where('mini_request_id', $data['request_id'])->first();
                if ($previous) {
                    abort_unless($previous->target_type === 'comment' && $previous->target_id === $comment && $previous->reason === $data['reason']
                        && ($previous->details ?? '') === ($data['details'] ?? ''), 409, '同一举报标识的内容已变化。');
                    abort_unless(Comment::whereKey($comment)->whereHas('photo', fn ($q) => $q->where('uuid', $uuid))->exists(), 404);
                    return response()->json(['data' => ['id' => $previous->id, 'submitted' => true, 'status' => $previous->status, 'duplicate' => true]])->header('Cache-Control', 'no-store');
                }
            }
            $target = $threads->visible(Comment::query())->whereHas('photo', fn ($q) => $q->where('uuid', $uuid))->whereKey($comment)->firstOrFail();
            $details = $data['details'] ?? '';
            $existing = Report::where('user_id', $user->id)->commentTargets()->where('target_id', $target->id)->pending()
                ->where('reason', $data['reason'])->where(fn ($q) => $details === '' ? $q->whereNull('details')->orWhere('details', '') : $q->where('details', $details))->first();
            if ($existing && empty($data['request_id'])) return response()->json(['data' => ['id' => $existing->id, 'submitted' => true, 'status' => 'pending', 'duplicate' => true]])->header('Cache-Control', 'no-store');
            abort_if($existing !== null, 409, '相同举报仍在处理中，请在我的举报中查看。');
            $scan = SensitiveWord::scan($details);
            $entry = Report::create(['user_id' => $user->id, 'target_type' => 'comment', 'target_id' => $target->id, 'submission_channel' => 'mini', 'mini_request_id' => $data['request_id'] ?? null,
                'reason' => $data['reason'], 'details' => $details, 'status' => 'pending', 'risk_level' => $scan['risk_level'],
                'sensitive_word_hits' => $scan['hits'] === [] ? null : $scan['hits']]);
            return response()->json(['data' => ['id' => $entry->id, 'submitted' => true, 'status' => 'pending', 'duplicate' => false]], 201)->header('Cache-Control', 'no-store');
        });
    }

    public function index(Request $request)
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(array_keys(Report::STATUSES))], 'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $query = Report::where('user_id', $request->user()->id)->commentTargets()->latest('id');
        if (filled($data['status'] ?? null)) $query->where('status', $data['status']);
        $rows = $query->paginate(10);
        return response()->json(['data' => ['items' => $rows->getCollection()->map(fn ($r) => [
            'id' => $r->id, 'reason' => $r->reason, 'reason_label' => Report::REASONS[$r->reason] ?? '其他',
            'details' => $r->details, 'status' => $r->status, 'status_label' => Report::STATUSES[$r->status],
            'created_at' => $r->created_at?->format('Y-m-d H:i'), 'handled_at' => $r->handled_at?->format('Y-m-d H:i'),
        ]), 'total' => $rows->total(), 'page' => $rows->currentPage(), 'has_more' => $rows->hasMorePages()]])->header('Cache-Control', 'no-store');
    }
}
