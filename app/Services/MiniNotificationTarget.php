<?php

namespace App\Services;

use App\Models\Badge;
use App\Models\Comment;
use App\Models\Photo;
use App\Models\Report;
use App\Models\User;

class MiniNotificationTarget
{
    public function resolve(User $user, array $data): array
    {
        $type = $data['target_type'] ?? null;
        $id = $data['target_id'] ?? null;
        if ($type !== null) {
            if (! is_int($id) || $id < 1) return $this->unavailable();
            if ($type === 'comment') {
                $comment = Comment::find($id);
                if (! $comment) return $this->unavailable();
                if (($data['category'] ?? '') === 'comment_review') {
                    return $comment->user_id === $user->id ? $this->page('contributions') : $this->unavailable();
                }
                $visible = app(PublicCommentThreads::class)->visible(Comment::query())->whereKey($id)->first();
                return $visible ? $this->photo($visible->photo_id) : $this->unavailable();
            }
            if ($type === 'photo') return $this->photo($id);
            if ($type === 'badge') {
                $visible = Badge::whereKey($id)->where(fn ($q) => $q->where('is_active', true)
                    ->orWhereHas('userBadges', fn ($q) => $q->where('user_id', $user->id)->where('status', 'earned')))->exists();
                return $visible ? $this->page('badges') : $this->unavailable();
            }
            if ($type === 'report') return Report::whereKey($id)->where('user_id', $user->id)->commentTargets()->exists() ? $this->page('reports') : $this->unavailable();
            if ($type === 'user') return $id === $user->id ? $this->page('security') : $this->unavailable();
            return $this->unmapped();
        }

        // 旧通知只识别完整站内白名单，不解码、不拼接任意URL，也不输出原始地址。
        $url = $data['url'] ?? null;
        if ($url === null || $url === '') return ['status' => 'none', 'path' => null, 'message' => ''];
        if (! is_string($url) || preg_match('/[\\\\\x00-\x20%]/', $url)) return $this->unmapped();
        $pages = ['/me/comments' => 'contributions', '/me/reports' => 'reports', '/me/badges' => 'badges', '/me' => 'security'];
        if (isset($pages[$url])) return $this->page($pages[$url]);
        if (preg_match('~^/photos/([0-9a-fA-F-]{36})$~D', $url, $match)) {
            $photo = Photo::where('uuid', $match[1])->first();
            return $photo ? $this->photo($photo->id) : $this->unavailable();
        }
        return $this->unmapped();
    }

    private function photo(int $id): array
    {
        $photo = Photo::published()->whereNotIn('copyright_status', ['restricted', 'remove_requested'])->find($id);
        return $photo ? $this->page('photo', '?id='.rawurlencode($photo->uuid)) : $this->unavailable();
    }

    private function page(string $page, string $query = ''): array
    {
        return ['status' => 'available', 'path' => '/pages/'.$page.'/index'.$query, 'message' => ''];
    }

    private function unavailable(): array
    {
        return ['status' => 'unavailable', 'path' => null, 'message' => '内容暂不可查看，可能已下架或当前账号无权限。通知正文仍可阅读。'];
    }

    private function unmapped(): array
    {
        return ['status' => 'unmapped', 'path' => null, 'message' => '这条通知暂无对应的小程序页面，可继续阅读通知正文。'];
    }
}
