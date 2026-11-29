<?php

namespace App\Http\Controllers;

use App\Models\PhotoFavorite;
use App\Models\PhotoLike;
use App\Models\User;
use App\Services\MiniAgreements;
use App\Services\MiniHomepage;
use App\Services\PublicMediaUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MiniInteractionsController extends Controller
{
    public function center(Request $request, \App\Services\UserCenter $center)
    {
        $user = $request->user();
        $shell = $center->shell($user);
        return response()->json(['data' => ['user' => ['id' => $user->id, 'name' => $user->name,
            'avatar' => $user->avatar ? url($user->avatar) : null,
            'identity' => $user->supporter_until?->isFuture() ? '本站支持者' : '普通用户'],
            'summary' => $shell['summary']]])->header('Cache-Control', 'no-store');
    }

    public function favorites(Request $request, MiniHomepage $home)
    {
        $data = $request->validate(['page' => ['nullable', 'integer', 'min:1'], 'before' => ['nullable', 'integer', 'min:1']]);
        $query = $request->user()->photoFavorites()->with('photo')->orderByDesc('id');
        $total = $request->user()->photoFavorites()->count();
        if (isset($data['before'])) $query->where('id', '<', $data['before']);
        $rows = $query->paginate(12, ['*'], 'page', isset($data['before']) ? 1 : ($data['page'] ?? 1));
        $visible = $home->publicPhotos()->whereIn('id', $rows->getCollection()->pluck('photo_id'))->get()->keyBy('id');
        $items = $rows->getCollection()->map(function ($row) use ($visible): array {
            $photo = $visible->get($row->photo_id);
            return ['id' => $row->photo?->uuid, 'available' => $photo !== null,
                'title' => $photo?->title ?? '内容暂不可用',
                'image_url' => $photo && ($path = PublicMediaUrl::thumbnail($photo)) ? url($path) : null];
        });
        return response()->json(['data' => ['items' => $items, 'total' => $total, 'page' => $rows->currentPage(), 'has_more' => $rows->hasMorePages(),
            'next_cursor' => $rows->hasMorePages() ? $rows->getCollection()->last()->id : null]])->header('Cache-Control', 'no-store');
    }

    public function state(Request $request, string $uuid, MiniHomepage $home)
    {
        $photo = $home->publicPhotos()->where('uuid', $uuid)->firstOrFail();
        return response()->json(['data' => ['favorite' => PhotoFavorite::where('user_id', $request->user()->id)->where('photo_id', $photo->id)->exists(),
            'like' => PhotoLike::where('user_id', $request->user()->id)->where('photo_id', $photo->id)->exists()]])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, string $uuid, string $kind, MiniHomepage $home, MiniAgreements $agreements)
    {
        abort_unless(in_array($kind, ['favorite', 'like'], true), 404);
        $data = $request->validate(['active' => ['required', 'boolean']]);
        DB::transaction(function () use ($request, $uuid, $kind, $home, $agreements, $data): void {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->status === 'active' && ! $user->isBanned()
                && (int) $user->session_version === (int) $request->user()->session_version, 401);
            abort_unless($agreements->hasCurrentConsent($user), 409, '请重新登录并确认当前协议。');
            $model = $kind === 'favorite' ? PhotoFavorite::class : PhotoLike::class;
            if ($data['active']) {
                $photo = $home->publicPhotos()->where('uuid', $uuid)->firstOrFail();
                $model::firstOrCreate(['user_id' => $user->id, 'photo_id' => $photo->id]);
                if ($kind === 'favorite') app(\App\Services\BadgeService::class)->evaluate($user);
            } else {
                // 下架后仍可取消本人旧记录；不返回隐藏资料或其他用户的数据。
                $model::where('user_id', $user->id)->whereHas('photo', fn ($query) => $query->where('uuid', $uuid))->delete();
            }
        });
        return response()->json(['data' => ['active' => (bool) $data['active']]])->header('Cache-Control', 'no-store');
    }
}
