<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MiniAgreementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_current_published_mini_agreements_are_readable(): void
    {
        config(['services.wechat_mini.auth_enabled' => true]);
        $this->version('terms', 'old', now()->subDays(2));
        $terms = $this->version('terms', 'current', now()->subDay());
        $privacy = $this->version('privacy', 'privacy', now()->subDay());
        $this->version('terms', 'future', now()->addDay());
        $this->version('terms', 'draft', null);
        $this->getJson('/api/mini/v1/auth/agreements')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(2, 'data')->assertJsonFragment(['id' => $terms])->assertJsonFragment(['id' => $privacy])
            ->assertJsonMissing(['content' => 'future'])->assertJsonMissing(['content' => 'draft']);
    }

    public function test_disabled_or_missing_or_corrupt_agreements_fail_closed(): void
    {
        $this->getJson('/api/mini/v1/auth/agreements')->assertServiceUnavailable();
        config(['services.wechat_mini.auth_enabled' => true]);
        $this->getJson('/api/mini/v1/auth/agreements')->assertServiceUnavailable();
        $id = $this->version('terms', 'content', now());
        $this->version('privacy', 'privacy', now());
        DB::table('mini_agreement_versions')->where('id', $id)->update(['content' => 'changed']);
        $this->getJson('/api/mini/v1/auth/agreements')->assertServiceUnavailable();
        $this->assertDatabaseCount('users', 0);
    }

    private function version(string $type, string $content, $published): int
    {
        return DB::table('mini_agreement_versions')->insertGetId(['channel' => 'mini', 'type' => $type, 'version' => $content,
            'content' => $content, 'content_sha256' => hash('sha256', $content), 'published_at' => $published]);
    }
}
