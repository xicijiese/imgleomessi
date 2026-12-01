<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MiniCommentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_mini_comments_replies_and_pending_use_beijing_time_without_changing_stored_dates(): void
    {
        config(['app.timezone' => 'UTC']);
        $photo = Photo::create(['title' => '时区测试', 'status' => 'published', 'published_at' => now()]);
        $user = User::factory()->create();
        $base = ['user_id' => $user->id, 'photo_id' => $photo->id, 'content' => '评论时间', 'status' => 'published'];
        $root = Comment::create($base);
        $root->forceFill(['created_at' => '2026-12-01 02:53:00'])->save();
        $reply = Comment::create([...$base, 'parent_id' => $root->id]);
        $reply->forceFill(['created_at' => '2026-11-30 18:53:00'])->save();
        $url = '/api/mini/v1/photos/'.$photo->uuid.'/comments';
        $this->getJson($url)->assertOk()->assertJsonPath('data.data.0.created_at', '2026-12-01 10:53');
        $this->getJson($url.'?parent='.$root->id)->assertOk()->assertJsonPath('data.data.0.created_at', '2026-12-01 02:53');
        $pending = Comment::create([...$base, 'status' => 'pending']);
        $pending->forceFill(['created_at' => '2026-12-01 02:53:00'])->save();
        $this->loginMini($user);
        $this->getJson('/api/mini/v1/auth/photos/'.$photo->uuid.'/comments')->assertOk()->assertJsonPath('data.pending.0.created_at', '2026-12-01 10:53');
        $this->assertSame('2026-12-01 02:53:00', $root->fresh()->getRawOriginal('created_at'));
        $this->assertSame('2026-11-30 18:53:00', $reply->fresh()->getRawOriginal('created_at'));
        $web = app(\App\Services\PublicCommentThreads::class)->page($photo, \Illuminate\Http\Request::create('/'));
        $this->assertSame('2026-12-01 02:53', $web['data'][0]['created_at']);
    }

    public function test_only_owner_sees_recent_pending_and_hidden_parent_replies_stay_private(): void
    {
        $photo = Photo::create(['title' => '讨论', 'status' => 'published', 'published_at' => now()]);
        $owner = User::factory()->create(); $other = User::factory()->create();
        $base = ['user_id' => $owner->id, 'photo_id' => $photo->id, 'content' => '本人待审正文', 'status' => 'pending'];
        for ($i = 0; $i < 12; $i++) Comment::create($base);
        Comment::create([...$base, 'user_id' => $other->id, 'content' => '其他用户私密正文']);
        $hidden = Comment::create([...$base, 'status' => 'hidden']);
        Comment::create([...$base, 'parent_id' => $hidden->id, 'content' => '隐藏主评论下回复']);
        Comment::create([...$base, 'type' => 'correction', 'content' => '纠错私密正文']);
        $url = '/api/mini/v1/photos/'.$photo->uuid.'/comments';
        $this->getJson($url)->assertOk()->assertJsonMissingPath('data.pending');
        $this->loginMini($owner);
        $response = $this->getJson('/api/mini/v1/auth/photos/'.$photo->uuid.'/comments')->assertOk()
            ->assertJsonPath('data.pending_total', 12)->assertJsonCount(10, 'data.pending')->assertJsonCount(0, 'data.data');
        foreach (['其他用户私密正文', '隐藏主评论下回复', '纠错私密正文', 'moderation_note'] as $secret) $this->assertStringNotContainsString($secret, $response->getContent());
    }

    public function test_replayed_submission_reports_current_hidden_status_without_republishing(): void
    {
        $photo = Photo::create(['title' => '讨论', 'status' => 'published', 'published_at' => now()]);
        $this->loginMini(User::factory()->create());
        $body = ['request_id' => (string) \Illuminate\Support\Str::uuid(), 'content' => '普通测试评论'];
        $url = '/api/mini/v1/auth/photos/'.$photo->uuid.'/comments';
        $id = $this->postJson($url, $body)->assertCreated()->json('data.id');
        Comment::find($id)->update(['status' => 'hidden']);
        $this->postJson($url, $body)->assertOk()->assertJsonPath('data.status', 'hidden');
        $this->assertDatabaseCount('comments', 1);
    }

    public function test_catalog_matches_shared_stickers_and_admin_filters_trusted_channel(): void
    {
        $this->getJson('/api/mini/v1/comment-stickers')->assertOk()
            ->assertJsonCount(count(\App\Services\CommentStickers::catalog()), 'data.items')
            ->assertJsonPath('data.items.0.id', '280140a1779c7d13');
        $user = User::factory()->create(['role' => 'admin']); $this->actingAs($user);
        $photo = Photo::create(['title' => '讨论', 'status' => 'published', 'published_at' => now()]);
        $base = ['user_id' => $user->id, 'photo_id' => $photo->id, 'content' => '测试评论', 'status' => 'published'];
        $mini = Comment::create([...$base, 'meta' => ['submission_channel' => 'mini']]);
        $legacy = Comment::create($base);
        \Livewire\Livewire::test(\App\Filament\Resources\Comments\Pages\ManageComments::class)
            ->filterTable('submission_channel', 'mini')->assertCanSeeTableRecords([$mini])->assertCanNotSeeTableRecords([$legacy])
            ->filterTable('submission_channel', 'legacy')->assertCanSeeTableRecords([$legacy])->assertCanNotSeeTableRecords([$mini]);
    }

    private function loginMini(User $user): void
    {
        config(['services.wechat_mini.auth_enabled' => true, 'services.wechat_mini.app_id' => 'wx-test']);
        $binding = \Illuminate\Support\Facades\DB::table('wechat_mini_bindings')->insertGetId(['user_id' => $user->id, 'appid' => 'wx-test', 'openid' => 'comment-test-'.$user->id]);
        foreach (['terms', 'privacy'] as $type) {
            $id = \Illuminate\Support\Facades\DB::table('mini_agreement_versions')->insertGetId(['channel' => 'mini', 'type' => $type, 'version' => 'v1', 'content' => '隔离测试', 'content_sha256' => hash('sha256', '隔离测试'), 'published_at' => now()]);
            \Illuminate\Support\Facades\DB::table('mini_agreement_consents')->insert(['user_id' => $user->id, 'agreement_version_id' => $id, 'accepted_at' => now(), 'source' => 'mini']);
        }
        $this->withToken(app(\App\Services\MiniAccountTokens::class)->issue($user->fresh(), $binding, (int) $user->fresh()->session_version)['token']);
    }

    public function test_submit_uses_web_checks_publishes_once_and_flattens_replies(): void
    {
        $photo = Photo::create(['title' => '讨论', 'status' => 'published', 'published_at' => now()]);
        $user = User::factory()->create(); $this->loginMini($user);
        $url = '/api/mini/v1/auth/photos/'.$photo->uuid.'/comments';
        $body = ['request_id' => (string) \Illuminate\Support\Str::uuid(), 'content' => '真实讨论内容'];
        $first = $this->postJson($url, $body)->assertCreated()->assertJsonPath('data.status', 'published');
        $this->postJson($url, $body)->assertOk()->assertJsonPath('data.id', $first->json('data.id'));
        $this->postJson($url, [...$body, 'content' => '修改内容'])->assertConflict();
        $this->assertDatabaseCount('comments', 1);
        $root = $first->json('data.id');
        $child = $this->postJson($url, ['request_id' => (string) \Illuminate\Support\Str::uuid(), 'content' => '回复主评论', 'reply_to' => $root])->assertCreated()->json('data.id');
        $last = $this->postJson($url, ['request_id' => (string) \Illuminate\Support\Str::uuid(), 'content' => '回复二级评论', 'reply_to' => $child])->assertCreated()->json('data.id');
        $this->assertDatabaseHas('comments', ['id' => $last, 'parent_id' => $root, 'status' => 'published']);
        $this->assertSame('mini', Comment::find($last)->meta['submission_channel']);
        \App\Models\SensitiveWord::create(['word' => '禁止测试词', 'severity' => 'high']);
        $this->postJson($url, ['request_id' => (string) \Illuminate\Support\Str::uuid(), 'content' => '禁止测试词'])->assertUnprocessable();
        $this->postJson($url, ['request_id' => (string) \Illuminate\Support\Str::uuid(), 'content' => '[dy:0000000000000000]'])->assertUnprocessable();
        $this->assertDatabaseCount('comments', 3);
    }

    public function test_comment_likes_share_web_rows_and_are_idempotent_and_private(): void
    {
        config(['services.wechat_mini.auth_enabled' => true]);
        $photo = Photo::create(['title' => '评论图片', 'status' => 'published', 'published_at' => now()]);
        $user = User::factory()->create(); $other = User::factory()->create();
        $comment = Comment::create(['photo_id' => $photo->id, 'user_id' => $other->id, 'status' => 'published', 'content' => '公开评论']);
        $url = '/api/mini/v1/auth/photos/'.$photo->uuid.'/comments/'.$comment->id.'/like';
        $this->putJson($url, ['active' => true])->assertUnauthorized(); $this->loginMini($user);
        for ($i = 0; $i < 2; $i++) $this->putJson($url, ['active' => true])->assertOk()->assertJsonPath('data.like_count', 1)->assertJsonPath('data.liked', true);
        $this->getJson('/api/mini/v1/auth/photos/'.$photo->uuid.'/comments')->assertJsonPath('data.data.0.liked', true);
        $this->getJson('/api/mini/v1/photos/'.$photo->uuid.'/comments')->assertJsonPath('data.data.0.liked', false);
        $this->actingAs($other)->postJson('/comments/'.$comment->id.'/like')->assertOk()->assertJsonPath('like_count', 2);
        for ($i = 0; $i < 2; $i++) $this->putJson($url, ['active' => false])->assertOk()->assertJsonPath('data.like_count', 1);
        $this->assertDatabaseHas('comment_likes', ['user_id' => $other->id, 'comment_id' => $comment->id]);
        $this->putJson($url, ['active' => 'toggle'])->assertUnprocessable();
        $comment->update(['status' => 'hidden']); $this->putJson($url, ['active' => true])->assertNotFound();
    }

    public function test_stickers_are_safe_segments_with_readable_fallback_and_plain_text(): void
    {
        $photo = Photo::create(['title' => '评论图片', 'status' => 'published', 'published_at' => now()]);
        Comment::create(['photo_id' => $photo->id, 'user_id' => User::factory()->create()->id, 'status' => 'published',
            'content' => '<script>文本</script>[dy:280140a1779c7d13][dy:0000000000000000]']);
        $this->getJson('/api/mini/v1/photos/'.$photo->uuid.'/comments')->assertOk()
            ->assertJsonPath('data.data.0.segments.0.text', '<script>文本</script>')
            ->assertJsonPath('data.data.0.segments.0.image_url', null)
            ->assertJsonPath('data.data.0.segments.1.text', '[微笑]')
            ->assertJsonPath('data.data.0.segments.2.text', '[dy:0000000000000000]');
    }

    public function test_mini_orders_ten_by_likes_without_changing_web_default(): void
    {
        $photo = Photo::create(['title' => '评论图片', 'status' => 'published', 'published_at' => now()]);
        $user = User::factory()->create();
        for ($i = 0; $i < 22; $i++) Comment::create(['user_id' => $user->id, 'photo_id' => $photo->id,
            'content' => '公开评论'.$i, 'status' => 'published', 'like_count' => 22 - $i]);
        $url = '/api/mini/v1/photos/'.$photo->uuid.'/comments';
        $first = $this->getJson($url)->assertOk()->assertJsonCount(10, 'data.data')->assertJsonPath('data.data.0.like_count', 22)
            ->assertJsonPath('data.total', 22)->assertJsonPath('data.has_more', true);
        $next = $this->getJson($url.'?comment_page=2')->assertOk()->assertJsonCount(10, 'data.data')->assertJsonPath('data.data.0.like_count', 12);
        $this->assertSame([], array_intersect(array_column($first->json('data.data'), 'id'), array_column($next->json('data.data'), 'id')));
        $this->getJson('/photos/'.$photo->uuid.'/discussion')->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('data.0.like_count', 1);
    }

    public function test_private_content_hidden_roots_and_wrong_photo_replies_are_not_exposed(): void
    {
        $user = User::factory()->create();
        $photo = Photo::create(['title' => '公开', 'status' => 'published', 'published_at' => now()]);
        $base = ['user_id' => $user->id, 'photo_id' => $photo->id, 'content' => '公开正文', 'status' => 'published'];
        $root = Comment::create($base);
        Comment::create([...$base, 'parent_id' => $root->id]);
        foreach (['pending', 'hidden', 'rejected'] as $status) Comment::create([...$base, 'status' => $status, 'content' => '私人审核信息']);
        Comment::create([...$base, 'type' => 'correction', 'content' => '私人纠错']);
        $url = '/api/mini/v1/photos/'.$photo->uuid.'/comments';
        $response = $this->getJson($url)->assertOk()->assertJsonCount(1, 'data.data')->assertJsonCount(0, 'data.data.0.replies')->assertJsonPath('data.data.0.reply_count', 1);
        $this->assertStringNotContainsString('私人', $response->getContent());
        $this->getJson($url.'?parent='.$root->id)->assertOk()->assertJsonCount(1, 'data.data');
        $other = Photo::create(['title' => '另一图片', 'status' => 'published', 'published_at' => now()]);
        $this->getJson('/api/mini/v1/photos/'.$other->uuid.'/comments?parent='.$root->id)->assertNotFound();
        $root->update(['status' => 'hidden']);
        $this->getJson($url)->assertJsonCount(0, 'data.data');
        $this->getJson($url.'?parent='.$root->id)->assertNotFound();
        $photo->update(['copyright_status' => 'restricted']); $this->getJson($url)->assertNotFound();
    }
}
