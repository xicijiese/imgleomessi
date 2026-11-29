<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MiniTopicsTest extends TestCase
{
    use RefreshDatabase;

    public function test_title_search_filters_all_public_topics_before_paging_without_changing_order(): void
    {
        $items = [];
        for ($i = 0; $i < 14; $i++) { $items[] = ['title' => 'MESSI专题'.$i, 'url' => '/topics/topic-'.$i, 'enabled' => true, 'description' => '仅简介出现的关键词']; }
        $items[] = ['title' => '隐藏', 'url' => '/topics/hidden', 'enabled' => false];
        $items[] = ['title' => '停用的重复项', 'url' => '/topics/topic-0', 'enabled' => false, 'description' => 'DISABLED_PRIVATE_DESCRIPTION'];
        $items[] = ['title' => '外部', 'url' => 'https://example.com'];
        $items[] = ['title' => '异常路径', 'url' => '/topics/../private'];
        Setting::setValue('home', 'topic_module', ['items' => $items]);
        $first = $this->getJson('/api/mini/v1/topics')->assertOk()->assertJsonCount(6, 'data.topics.data')->assertJsonPath('data.topics.total', 14);
        $this->assertStringNotContainsString('DISABLED_PRIVATE_DESCRIPTION', $first->getContent());
        $next = $this->getJson('/api/mini/v1/topics?page=2')->assertOk()->assertJsonPath('data.topics.data.0.slug', 'topic-6');
        $this->assertEmpty(array_intersect(array_column($first->json('data.topics.data'), 'slug'), array_column($next->json('data.topics.data'), 'slug')));
        $this->getJson('/api/mini/v1/topics?q=messi')->assertJsonPath('data.topics.total', 14);
        $this->getJson('/api/mini/v1/topics?q=专题13')->assertJsonPath('data.topics.total', 1)->assertJsonPath('data.topics.data.0.slug', 'topic-13');
        $this->getJson('/api/mini/v1/topics?q=仅简介')->assertJsonPath('data.topics.total', 0);
        $this->getJson('/api/mini/v1/topics?page=3')->assertJsonCount(2, 'data.topics.data')->assertJsonPath('data.topics.has_more', false);
        $this->getJson('/api/mini/v1/topics?page=0')->assertUnprocessable();
        $this->getJson('/api/mini/v1/topics?q='.str_repeat('a', 81))->assertUnprocessable();
    }
}
