<?php

namespace Tests\Feature;

use App\Filament\Pages\InteractionStats;
use App\Filament\Pages\SharePromotions;
use App\Filament\Resources\Albums\Pages\ManageAlbums;
use App\Filament\Resources\Comments\Pages\ManageComments;
use App\Filament\Resources\PhotoDuplicates\Pages\ManagePhotoDuplicates;
use App\Filament\Resources\PhotoUploadBatches\Pages\ManagePhotoUploadBatches;
use App\Models\Album;
use App\Models\Comment;
use App\Models\Photo;
use App\Models\PhotoSimilarityCandidate;
use App\Models\PhotoUploadBatch;
use App\Models\User;
use Filament\Resources\Pages\ManageRecords;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Table;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_named_pagination_preserves_its_own_page_parameter(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        foreach (range(1, 21) as $number) {
            Album::create(['title' => '命名分页'.$number, 'slug' => 'named-page-'.$number]);
        }
        $component = Livewire::test(NamedPaginationAlbums::class)->assertSee('管理列表分页');
        $pageName = $component->instance()->getTablePaginationPageName();
        $this->assertNotSame('page', $pageName);
        $component->call('setPage', 2, $pageName)->assertSet('paginators.'.$pageName, 2);
        $this->assertCount(1, $component->instance()->getTableRecords()->items());
    }

    public function test_simple_pagination_keeps_native_navigation(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        Album::create(['title' => '简单分页', 'slug' => 'simple-page']);
        Livewire::test(SimplePaginationAlbums::class)->assertSuccessful()
            ->assertDontSee('跳转页码')->assertSee('fi-pagination');
    }

    public function test_all_resource_management_tables_and_custom_tables_render(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $pages = [InteractionStats::class, SharePromotions::class];
        foreach (File::allFiles(app_path('Filament/Resources')) as $file) {
            $class = 'App\\Filament\\Resources\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            if (is_subclass_of($class, ManageRecords::class)) {
                $pages[] = $class;
            }
        }
        $this->assertGreaterThanOrEqual(20, count($pages));
        foreach ($pages as $page) {
            $component = Livewire::test($page);
            if (in_array(class_basename($page), ['ManagePhotoGovernanceRuns', 'ManagePhotoDeduplicationLogs', 'ManagePhotoSimilarityCandidates'], true)) {
                $component->assertRedirect();
            } else {
                $component->assertSuccessful();
            }
        }
    }

    public function test_albums_upload_tasks_and_comments_share_pagination_and_can_change_pages(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($user);
        $photo = Photo::create(['title' => '分页关联图片']);
        foreach (range(1, 21) as $number) {
            Album::create(['title' => '分页相册'.$number, 'slug' => 'pagination-'.$number]);
            PhotoUploadBatch::create(['mode' => 'standalone', 'uploaded_by' => $user->id]);
            Comment::create(['photo_id' => $photo->id, 'user_id' => $user->id, 'content' => '分页评论'.$number, 'status' => 'pending', 'type' => 'discussion']);
            $candidate = Photo::create(['title' => '查重候选'.$number]);
            PhotoSimilarityCandidate::create(['photo_id' => $photo->id, 'candidate_photo_id' => $candidate->id, 'distance' => 0, 'similarity_score' => 100]);
        }
        foreach ([ManageAlbums::class, ManagePhotoUploadBatches::class, ManageComments::class, ManagePhotoDuplicates::class] as $page) {
            $component = Livewire::test($page)->assertSuccessful()->assertSee('管理列表分页')->assertSee('跳转页码');
            $pageName = $component->instance()->getTablePaginationPageName();
            $component->call('setPage', 2, $pageName)->assertSet('paginators.'.$pageName, 2);
            $this->assertCount(1, $component->instance()->getTableRecords()->items());
            $component
                ->set('tableRecordsPerPage', 50)->assertSet('paginators.'.$pageName, 1)->assertCountTableRecords(21);
        }
    }
}

class NamedPaginationAlbums extends ManageAlbums
{
    public function table(Table $table): Table
    {
        return parent::table($table)->queryStringIdentifier('albumArchive');
    }
}

class SimplePaginationAlbums extends ManageAlbums
{
    public function table(Table $table): Table
    {
        return parent::table($table)->paginationMode(PaginationMode::Simple);
    }
}
