<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Photo;
use App\Models\User;
use App\Services\CommentStickers;
use App\Services\PublicCommentThreads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MiniCommentsController extends Controller
{
    public function stickers()
    {
        return response()->json(['data' => ['items' => array_values(array_map(static fn (array $item): array =>
            ['id' => $item['id'], 'name' => $item['name'], 'image_url' => url($item['url'])], CommentStickers::catalog()))]])->header('Cache-Control', 'no-store');
    }
    public function store(Request $request, string $uuid)
    {
        $data = $request->validate(['request_id' => ['required', 'uuid'], 'content' => ['required', 'string', 'max:1000'], 'reply_to' => ['nullable', 'integer', 'min:1']]);
        return DB::transaction(function () use ($request, $uuid, $data) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->status === 'active' && ! $user->isBanned()
                && (int) $user->session_version === (int) $request->user()->currentAccessToken()->user_session_version, 401);
            abort_unless(app(\App\Services\MiniAgreements::class)->hasCurrentConsent($user), 409, '请重新登录并确认当前协议。');
            $previous = Comment::where('user_id', $user->id)->where('meta->mini_request_id', $data['request_id'])->first();
            if ($previous) {
                abort_unless($previous->photo?->uuid === $uuid && $previous->content === $data['content']
                    && (int) ($previous->meta['reply_to_id'] ?? 0) === (int) ($data['reply_to'] ?? 0), 409, '同一提交标识的内容已变化，请重新提交。');
                return response()->json(['data' => ['submitted' => true, 'id' => $previous->id, 'status' => $previous->status]], 200)->header('Cache-Control', 'no-store');
            }
            // 与WEB共用敏感词、表情校验、两级回复及发布通知，不绕过现有检查。
            $result = app(PhotoCommentController::class)->storeDiscussion($request, $uuid)->getData(true);
            $comment = Comment::findOrFail($result['id']);
            $comment->update(['meta' => [...($comment->meta ?? []), 'submission_channel' => 'mini', 'mini_request_id' => $data['request_id']]]);
            return response()->json(['data' => $result], 201)->header('Cache-Control', 'no-store');
        });
    }

    public function index(Request $request, string $uuid, PublicCommentThreads $threads)
    {
        $request->validate(['parent' => ['nullable', 'integer', 'min:1'],
            'comment_page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'reply_page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $photo = Photo::published()->whereNotIn('copyright_status', ['restricted', 'remove_requested'])->where('uuid', $uuid)->firstOrFail();
        $root = $request->filled('parent') ? $threads->visible(Comment::query())->where('photo_id', $photo->id)
            ->whereNull('parent_id')->findOrFail($request->integer('parent')) : null;
        $result = $threads->page($photo, $request, $root, true);
        if ($request->user()?->currentAccessToken() && ! $root) {
            $pending = Comment::where('photo_id', $photo->id)->where('user_id', $request->user()->id)
                ->discussion()->pendingReview()->where(fn ($q) => $q->whereNull('parent_id')
                    ->orWhereHas('parent', fn ($p) => $p->published()->discussion()->whereNull('parent_id')));
            $result['pending_total'] = (clone $pending)->count();
            $result['pending'] = $pending->latest('id')->limit(10)->get()->map(fn ($c) => [
                'id' => $c->id, 'text' => CommentStickers::scanText($c->content),
                'created_at' => $c->created_at?->copy()->setTimezone('Asia/Shanghai')->format('Y-m-d H:i'), 'is_reply' => $c->parent_id !== null,
            ])->all();
        }
        foreach ($result['data'] as &$item) {
            $item['display_content'] = CommentStickers::scanText($item['content']);
            $item['segments'] = array_map(static function (string $part): array {
                if (preg_match('/^\[dy:([a-f0-9]{16})\]$/', $part, $match) && ($sticker = CommentStickers::catalog()[$match[1]] ?? null)) {
                    return ['text' => '['.$sticker['name'].']', 'image_url' => url($sticker['url'])];
                }
                return ['text' => $part, 'image_url' => null];
            }, preg_split('/(\[dy:[a-f0-9]{16}\])/u', $item['content'], -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY));
            if ($item['author']['avatar']) $item['author']['avatar'] = url($item['author']['avatar']);
            foreach ($item['author']['badges'] as &$badge) {
                if ($badge['image_url']) $badge['image_url'] = url($badge['image_url']);
            }
            unset($badge);
        }
        unset($item);
        return response()->json(['data' => $result])->header('Cache-Control', 'no-store');
    }

    public function like(Request $request, string $uuid, int $comment, PublicCommentThreads $threads)
    {
        $data = $request->validate(['active' => ['required', 'boolean']]);
        return DB::transaction(function () use ($request, $uuid, $comment, $threads, $data) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->status === 'active' && ! $user->isBanned()
                && (int) $user->session_version === (int) $request->user()->currentAccessToken()->user_session_version, 401);
            abort_unless(app(\App\Services\MiniAgreements::class)->hasCurrentConsent($user), 409, '请重新登录并确认当前协议。');
            $entry = $threads->visible(Comment::query())->whereHas('photo', fn ($q) => $q->where('uuid', $uuid))->whereKey($comment)->lockForUpdate()->firstOrFail();
            $query = DB::table('comment_likes')->where('comment_id', $entry->id)->where('user_id', $user->id);
            if ($data['active']) DB::table('comment_likes')->insertOrIgnore(['comment_id' => $entry->id, 'user_id' => $user->id, 'created_at' => now()]);
            else $query->delete();
            $count = DB::table('comment_likes')->where('comment_id', $entry->id)->count();
            $entry->update(['like_count' => $count]);
            return response()->json(['data' => ['liked' => (bool) $data['active'], 'like_count' => $count]])->header('Cache-Control', 'no-store');
        });
    }
}
