<?php

use App\Services\MiniHomepage;
use App\Services\MiniGallery;
use App\Services\MiniAlbums;
use App\Services\MiniTopics;
use App\Services\MiniTopicDetail;
use App\Services\MiniAlbumDetail;
use App\Services\MiniPhotoDetail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('mini/v1')->middleware(['throttle:120,1', \App\Http\Middleware\EnsureMiniAvailable::class])->group(function (): void {
    Route::get('/runtime', fn (\App\Services\MiniRuntimeSettings $runtime) => response()->json(['data' => $runtime->published()])->header('Cache-Control', 'no-store'));
    Route::post('/share-visits', [\App\Http\Controllers\MiniSharesController::class, 'startVisit'])->middleware('throttle:20,1,mini-share-start');
    Route::post('/share-visits/{visit}/tick', [\App\Http\Controllers\MiniSharesController::class, 'tickVisit'])->whereUuid('visit');
    Route::get('/appearance', fn (\App\Services\MiniShareSettings $settings) => response()->json(['data' => ['theme' => $settings->published()['theme']]])->header('Cache-Control', 'no-store'));
    Route::post('/shares', [\App\Http\Controllers\MiniSharesController::class, 'create'])->middleware('throttle:20,1,mini-share');
    Route::get('/shares/{code}', [\App\Http\Controllers\MiniSharesController::class, 'resolve']);
    Route::get('/shares/{code}/cover', [\App\Http\Controllers\MiniSharesController::class, 'cover']);
    Route::match(['get', 'post'], '/shares/{code}/poster', [\App\Http\Controllers\MiniSharesController::class, 'poster'])->middleware('throttle:30,1,mini-poster');
    Route::get('/shares/{code}/poster/image', [\App\Http\Controllers\MiniSharesController::class, 'image']);
    Route::get('/supporters', fn (Request $request, \App\Services\MiniSupporters $supporters) => response()->json(['data' => $supporters->payload($request)])->header('Cache-Control', 'no-store'));
    Route::get('/comment-stickers', [\App\Http\Controllers\MiniCommentsController::class, 'stickers']);
    Route::get('/photos/{uuid}/comments', [\App\Http\Controllers\MiniCommentsController::class, 'index'])->whereUuid('uuid');
    Route::get('/auth/agreements', [\App\Http\Controllers\MiniAuthController::class, 'agreements']);
    Route::get('/auth/site-info', fn (\App\Services\MiniSiteInfo $info) => response()->json(['data' => $info->published()])->header('Cache-Control', 'no-store'));
    Route::prefix('auth')->middleware(\App\Http\Middleware\MiniAuthEnabled::class)->group(function (): void {
        Route::post('/wechat', [\App\Http\Controllers\MiniAuthController::class, 'begin'])->middleware('throttle:10,1,mini-auth');
        Route::post('/register', [\App\Http\Controllers\MiniAuthController::class, 'register'])->middleware('throttle:10,1,mini-auth');
        Route::post('/bind', [\App\Http\Controllers\MiniAuthController::class, 'bind'])->middleware('throttle:10,1,mini-auth');
        Route::middleware(\App\Http\Middleware\AuthenticateMiniToken::class)->group(function (): void {
            Route::get('/promotion', fn (Request $request) => response()->json(['data' => ['effective_count' => \App\Models\ShareReferral::where('user_id', $request->user()->id)->where('status', 'valid')->count(), 'goal' => 50]])->header('Cache-Control', 'private, no-store'));
            Route::post('/promotion/merge', function (Request $request, \App\Services\MiniShareVisits $visits) {
                $input = $request->validate(['id' => 'required|uuid', 'device' => 'required|uuid', 'receipt' => 'required|string|size:48']);
                $visits->merge($input['id'], $input['device'], $input['receipt'], $request->user());
                return response()->json(['data' => ['merged' => true]])->header('Cache-Control', 'private, no-store');
            })->middleware('throttle:10,1,mini-share-merge');
            Route::get('/me', [\App\Http\Controllers\MiniAuthController::class, 'me']);
            Route::get('/profile', [\App\Http\Controllers\MiniProfileController::class, 'show']);
            Route::put('/profile', [\App\Http\Controllers\MiniProfileController::class, 'update'])->middleware('throttle:12,1,mini-profile');
            Route::post('/profile/avatar', [\App\Http\Controllers\MiniProfileController::class, 'update'])->middleware('throttle:6,1,mini-profile-avatar');
            Route::post('/profile/email', [\App\Http\Controllers\MiniProfileController::class, 'email'])->middleware('throttle:3,1,mini-profile-email');
            Route::put('/profile/phone', [\App\Http\Controllers\MiniProfileController::class, 'phone'])->middleware('throttle:6,1,mini-profile-phone');
            Route::get('/support-status', fn (Request $request, \App\Services\MiniSupporters $supporters) => response()->json(['data' => $supporters->status($request->user())])->header('Cache-Control', 'no-store'));
            Route::post('/logout', [\App\Http\Controllers\MiniAuthController::class, 'logout']);
            Route::get('/security', [\App\Http\Controllers\MiniAuthController::class, 'security']);
            Route::get('/favorites', [\App\Http\Controllers\MiniInteractionsController::class, 'favorites']);
            Route::get('/center', [\App\Http\Controllers\MiniInteractionsController::class, 'center']);
            Route::get('/contributions', [\App\Http\Controllers\MiniContributionsController::class, 'index']);
            Route::get('/reports', [\App\Http\Controllers\MiniReportsController::class, 'index']);
            Route::get('/badges', [\App\Http\Controllers\MiniBadgesController::class, 'index']);
            Route::get('/notifications', [\App\Http\Controllers\MiniNotificationsController::class, 'index']);
            Route::get('/notifications/{notification}/target', [\App\Http\Controllers\MiniNotificationsController::class, 'target'])->whereUuid('notification');
            Route::put('/notifications/read-all', [\App\Http\Controllers\MiniNotificationsController::class, 'readAll'])->middleware('throttle:30,1,mini-notifications');
            Route::put('/notifications/{notification}/read', [\App\Http\Controllers\MiniNotificationsController::class, 'read'])->whereUuid('notification')->middleware('throttle:30,1,mini-notifications');
            Route::put('/badges/{badge}/equip', [\App\Http\Controllers\MiniBadgesController::class, 'equip'])
                ->whereNumber('badge')->middleware('throttle:30,1,mini-badges');
            Route::post('/photos/{uuid}/comments/{comment}/reports', [\App\Http\Controllers\MiniReportsController::class, 'store'])
                ->whereUuid('uuid')->whereNumber('comment')->middleware('throttle:12,1,mini-reports');
            Route::post('/photos/{uuid}/corrections', [\App\Http\Controllers\MiniContributionsController::class, 'correction'])
                ->whereUuid('uuid')->middleware('throttle:12,1,mini-corrections');
            Route::get('/photos/{uuid}/comments', [\App\Http\Controllers\MiniCommentsController::class, 'index'])->whereUuid('uuid');
            Route::post('/photos/{uuid}/comments', [\App\Http\Controllers\MiniCommentsController::class, 'store'])
                ->whereUuid('uuid')->middleware('throttle:12,1,mini-comments');
            Route::put('/photos/{uuid}/comments/{comment}/like', [\App\Http\Controllers\MiniCommentsController::class, 'like'])
                ->whereUuid('uuid')->whereNumber('comment')->middleware('throttle:60,1,mini-comment-likes');
            Route::get('/photos/{uuid}/interaction', [\App\Http\Controllers\MiniInteractionsController::class, 'state'])->whereUuid('uuid');
            Route::put('/photos/{uuid}/{kind}', [\App\Http\Controllers\MiniInteractionsController::class, 'update'])
                ->whereUuid('uuid')->whereIn('kind', ['favorite', 'like'])->middleware('throttle:30,1,mini-interactions');
            Route::post('/verify', [\App\Http\Controllers\MiniAuthController::class, 'verify'])->middleware('throttle:10,1,mini-security');
            Route::post('/password', [\App\Http\Controllers\MiniAuthController::class, 'password'])->middleware('throttle:10,1,mini-security');
            Route::post('/unlink', [\App\Http\Controllers\MiniAuthController::class, 'unlink'])->middleware('throttle:10,1,mini-security');
        });
    });
    Route::get('/timeline', fn (Request $request, \App\Services\MiniTimeline $timeline) => response()->json(['data' => $timeline->payload($request)])
        ->header('Cache-Control', 'no-store'))->name('mini.timeline');
    Route::get('/topics/{slug}', fn (Request $request, string $slug, MiniTopicDetail $topic) => response()->json(['data' => $topic->payload($request, $slug)])
        ->header('Cache-Control', 'no-store'))->name('mini.topic');
    Route::get('/topics', fn (Request $request, MiniTopics $topics) => response()->json(['data' => $topics->payload($request)])
        ->header('Cache-Control', 'no-store'))->name('mini.topics');
    Route::get('/albums/{slug}', fn (Request $request, string $slug, MiniAlbumDetail $album) => response()->json(['data' => $album->payload($request, $slug)])
        ->header('Cache-Control', 'no-store'))->name('mini.album');
    Route::get('/albums', fn (Request $request, MiniAlbums $albums) => response()->json(['data' => $albums->payload($request)])
        ->header('Cache-Control', 'no-store'))->name('mini.albums');
    Route::get('/photos/{uuid}/media', fn (string $uuid, MiniPhotoDetail $detail) => response()->json(['data' => $detail->media($uuid)])
        ->header('Cache-Control', 'no-store'))->whereUuid('uuid')->name('mini.photo.media');
    Route::get('/photos/{uuid}', fn (string $uuid, MiniPhotoDetail $detail) => response()->json(['data' => $detail->payload($uuid)])
        ->header('Cache-Control', 'no-store'))->whereUuid('uuid')->name('mini.photo');
    Route::get('/photos', fn (Request $request, MiniGallery $gallery) => response()->json(['data' => $gallery->payload($request)])
        ->header('Cache-Control', 'no-store'))->name('mini.photos');
    Route::get('/home', function (Request $request, MiniHomepage $homepage) {
        $input = $request->validate(['category_id' => 'nullable|integer|min:0', 'cursor' => 'nullable|string|max:2048']);

        return response()->json(['data' => $homepage->payload(isset($input['category_id']) ? (int) $input['category_id'] : null, $input['cursor'] ?? null)])
            ->header('Cache-Control', 'no-store');
    })->name('mini.home');
});
