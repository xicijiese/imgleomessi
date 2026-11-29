<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Photo;
use App\Models\SensitiveWord;
use App\Models\User;
use App\Services\MiniAgreements;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MiniContributionsController extends Controller
{
    public function correction(Request $request, string $uuid)
    {
        $data = $request->validate(['request_id' => ['required', 'uuid'],
            'correction_field' => ['nullable', 'string', Rule::in(array_keys(Comment::CORRECTION_FIELDS))],
            'suggested_value' => ['nullable', 'string', 'max:1000'], 'evidence_url' => ['nullable', 'url', 'max:2048'],
            'content' => ['required', 'string', 'min:2', 'max:1000']]);
        return DB::transaction(function () use ($request, $uuid, $data) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->status === 'active' && ! $user->isBanned()
                && (int) $user->session_version === (int) $request->user()->currentAccessToken()->user_session_version, 401);
            abort_unless(app(MiniAgreements::class)->hasCurrentConsent($user), 409, '请重新登录并确认当前协议。');
            $photo = Photo::published()->whereNotIn('copyright_status', ['restricted', 'remove_requested'])->where('uuid', $uuid)->firstOrFail();
            $previous = Comment::where('user_id', $user->id)->where('meta->mini_request_id', $data['request_id'])->first();
            $fields = ['content', 'correction_field', 'suggested_value', 'evidence_url'];
            if ($previous) {
                abort_unless($previous->type === 'correction' && $previous->photo_id === $photo->id, 409);
                foreach ($fields as $field) abort_unless(($previous->$field ?? '') === ($data[$field] ?? ''), 409, '同一提交标识的内容已变化。');
                return response()->json(['data' => ['id' => $previous->id, 'status' => $previous->status, 'submitted' => true]])->header('Cache-Control', 'no-store');
            }
            // 与WEB纠错共用字段和敏感词扫描；始终待审，不进入普通讨论流。
            $scan = SensitiveWord::scan($data['content'], $data['suggested_value'] ?? null);
            $entry = Comment::create(collect($data)->only($fields)->all() + ['user_id' => $user->id, 'photo_id' => $photo->id,
                'type' => 'correction', 'status' => 'pending', 'risk_level' => $scan['risk_level'],
                'sensitive_word_hits' => $scan['hits'] === [] ? null : $scan['hits'],
                'meta' => ['submission_channel' => 'mini', 'mini_request_id' => $data['request_id']]]);
            return response()->json(['data' => ['id' => $entry->id, 'status' => 'pending', 'submitted' => true]], 201)->header('Cache-Control', 'no-store');
        });
    }

    public function index(Request $request)
    {
        $data = $request->validate(['type' => ['nullable', Rule::in(array_keys(Comment::TYPES))],
            'status' => ['nullable', Rule::in(array_keys(Comment::STATUSES))], 'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $query = Comment::where('user_id', $request->user()->id)->with('photo')->latest('id');
        foreach (['type', 'status'] as $field) if (filled($data[$field] ?? null)) $query->where($field, $data[$field]);
        $rows = $query->paginate(10);
        $items = $rows->getCollection()->map(function ($c): array {
            $visible = $c->photo?->status === 'published'
                && ! in_array($c->photo->copyright_status, ['restricted', 'remove_requested'], true);
            return ['id' => $c->id, 'type' => $c->type, 'content' => \App\Services\CommentStickers::scanText($c->content), 'status' => $c->status,
                'status_label' => Comment::STATUSES[$c->status], 'created_at' => $c->created_at?->format('Y-m-d H:i'),
                'photo_id' => $visible ? $c->photo->uuid : null, 'photo_title' => $visible ? $c->photo->title : '内容暂不可用',
                'correction_field' => $c->correction_field, 'correction_label' => Comment::CORRECTION_FIELDS[$c->correction_field] ?? '其他资料',
                'suggested_value' => $c->suggested_value, 'evidence_url' => $c->evidence_url];
        });
        return response()->json(['data' => ['items' => $items, 'total' => $rows->total(), 'page' => $rows->currentPage(), 'has_more' => $rows->hasMorePages()]])->header('Cache-Control', 'no-store');
    }
}
