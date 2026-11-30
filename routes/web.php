<?php

use App\Http\Controllers\AlbumDetailController;
use App\Http\Controllers\AlbumIndexController;
use App\Http\Controllers\CommentReportController;
use App\Http\Controllers\CommentThreadController;
use App\Http\Controllers\DimensionArchiveController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PaymentReportController;
use App\Http\Controllers\PhotoCommentController;
use App\Http\Controllers\PhotoDetailController;
use App\Http\Controllers\PhotoFavoriteController;
use App\Http\Controllers\PhotoGalleryController;
use App\Http\Controllers\PhotoImageSearchController;
use App\Http\Controllers\PhotoLikeController;
use App\Http\Controllers\PhotoShareController;
use App\Http\Controllers\PhotoSubmissionController;
use App\Http\Controllers\PublicUserProfileController;
use App\Http\Controllers\RankingController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SearchSuggestionController;
use App\Http\Controllers\SharePromotionController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SponsorshipOrderController;
use App\Http\Controllers\StaticPageController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\SupporterWallController;
use App\Http\Controllers\SupportResultController;
use App\Http\Controllers\TimelineController;
use App\Http\Controllers\TopicDetailController;
use App\Http\Controllers\TopicIndexController;
use App\Http\Controllers\UserBadgeController;
use App\Http\Controllers\UserCenterController;
use App\Http\Controllers\UserCommentController;
use App\Http\Controllers\UserFavoriteController;
use App\Http\Controllers\UserNotificationController;
use App\Http\Controllers\UserReportController;
use App\Http\Controllers\UserSponsorshipController;
use App\Http\Controllers\XunhuPaymentController;
use App\Http\Middleware\EnsureFreshUserSession;
use Illuminate\Support\Facades\Route;

Route::post('/sharing/links', [SharePromotionController::class, 'create'])->middleware('throttle:30,1');
Route::post('/sharing/{code}/operation', [SharePromotionController::class, 'operation'])->middleware('throttle:30,1');
Route::get('/s/{code}', [SharePromotionController::class, 'landing'])->middleware('throttle:120,1');
Route::post('/sharing/visits', [SharePromotionController::class, 'start'])->middleware('throttle:60,1');
Route::post('/sharing/visits/{id}/tick', [SharePromotionController::class, 'tick'])->whereUuid('id')->middleware('throttle:120,1');
Route::post('/sharing/{code}/poster', [SharePromotionController::class, 'poster'])->middleware('throttle:10,1');
Route::get('/sharing/{code}/poster', [SharePromotionController::class, 'posterStatus'])->middleware('throttle:120,1');
Route::get('/sharing/{code}/poster/image', [SharePromotionController::class, 'posterImage']);
Route::get('/me/shares', [SharePromotionController::class, 'index'])->middleware(['auth', EnsureFreshUserSession::class])->name('me.shares.index');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/robots.txt', RobotsController::class)->name('robots');
Route::get('/', HomeController::class)->name('home');
Route::get('/photos', PhotoGalleryController::class)->name('photos.index');
Route::get('/photos/{uuid}', PhotoDetailController::class)->name('photos.show');
Route::get('/rankings', RankingController::class)->name('rankings.index');
Route::get('/support', SupportController::class)->name('support.index');

if (app()->environment('local')) {
    Route::get('/preview/supporters', function (\App\Services\PublicSponsorship $sponsorship) {
        $payload = $sponsorship->supporterWall();
        return \Inertia\Inertia::render('Supporters/Preview', ['supportersPage' => $payload]);
    });
    Route::get('/preview/support', function (\Illuminate\Http\Request $request, \App\Services\PublicSponsorship $sponsorship) {
        return \Inertia\Inertia::render('Support/Preview', [
            'support' => $sponsorship->supportPage($request->user()),

        ]);
    });
}

Route::get('/supporters', SupporterWallController::class)->name('supporters.index');
Route::redirect('/badges', '/me/badges/hall')->name('badges.index');
Route::post('/photos/{uuid}/shares', [PhotoShareController::class, 'store'])->name('photos.shares.store');
Route::middleware(['auth', EnsureFreshUserSession::class])->group(function (): void {
    Route::get('/admin/mini-media/{kind}/{filename}/preview', \App\Http\Controllers\MiniAdminMediaController::class)
        ->where('kind', 'banners|shortcuts')->where('filename', '[0-9a-f-]{36}\.webp')->name('mini.admin.media');
    Route::get('/me', [UserCenterController::class, 'show'])->name('me.show');
    Route::get('/me/submissions', [PhotoSubmissionController::class, 'index'])->name('me.submissions.index');
    Route::post('/me/submissions/apply', [PhotoSubmissionController::class, 'apply'])->middleware('throttle:6,1')->name('me.submissions.apply');
    Route::post('/me/submissions/upload', [PhotoSubmissionController::class, 'upload'])->middleware('throttle:30,1')->name('me.submissions.upload');
    Route::post('/me/submissions/tags', [PhotoSubmissionController::class, 'createTag'])->middleware('throttle:20,1')->name('me.submissions.tags');
    Route::post('/me/submissions', [PhotoSubmissionController::class, 'submit'])->name('me.submissions.submit');
    Route::patch('/me/submissions/{submission}', [PhotoSubmissionController::class, 'update'])->name('me.submissions.update');
    Route::post('/me/submissions/{submission}/withdraw', [PhotoSubmissionController::class, 'withdraw'])->name('me.submissions.withdraw');
    Route::get('/me/submissions/{submission}/image', [PhotoSubmissionController::class, 'image'])->name('me.submissions.image');
    Route::patch('/me/public-profile', [UserCenterController::class, 'updatePublicProfile'])->name('me.public-profile.update');
    Route::get('/me/favorites', [UserFavoriteController::class, 'index'])->name('me.favorites.index');
    Route::delete('/me/favorites/{favorite}', [UserFavoriteController::class, 'destroy'])->name('me.favorites.destroy');
    Route::get('/me/comments', [UserCommentController::class, 'index'])->name('me.comments.index');
    Route::get('/me/reports', [UserReportController::class, 'index'])->name('me.reports.index');
    Route::get('/me/notifications', [UserNotificationController::class, 'index'])->name('me.notifications.index');
    Route::post('/me/notifications/{notification}/open', [UserNotificationController::class, 'open'])->name('me.notifications.open');
    Route::patch('/me/notifications/{notification}/read', [UserNotificationController::class, 'markRead'])->name('me.notifications.read');
    Route::patch('/me/notifications/read-all', [UserNotificationController::class, 'markAllRead'])->name('me.notifications.read-all');
    Route::get('/me/sponsorships', [UserSponsorshipController::class, 'index'])->name('me.sponsorships.index');
    Route::get('/me/badges/hall', [UserBadgeController::class, 'hall'])->name('me.badges.hall');
    Route::get('/me/badges', [UserBadgeController::class, 'index'])->name('me.badges.index');
    Route::patch('/me/badges/{badge}/equip', [UserBadgeController::class, 'equip'])->name('me.badges.equip');
    Route::patch('/me/sponsorships/profile', [UserSponsorshipController::class, 'updateProfile'])->name('me.sponsorships.profile');
    Route::get('/admin/payment-report', PaymentReportController::class)->name('admin.payment-report');
    Route::get('/support/result', SupportResultController::class)->name('support.result');
    Route::post('/support/orders', [SponsorshipOrderController::class, 'store'])->name('support.orders.store');
    Route::post('/support/orders/{order}/check', [XunhuPaymentController::class, 'check'])->middleware('throttle:12,1')->name('support.orders.check');
    Route::post('/support/orders/{order}/mock-pay', [SponsorshipOrderController::class, 'mockPay'])->name('support.orders.mock-pay');
    Route::post('/photos/{uuid}/favorite', [PhotoFavoriteController::class, 'store'])->name('photos.favorite.store');
    Route::delete('/photos/{uuid}/favorite', [PhotoFavoriteController::class, 'destroy'])->name('photos.favorite.destroy');
    Route::post('/photos/{uuid}/like', [PhotoLikeController::class, 'store'])->name('photos.like.store');
    Route::delete('/photos/{uuid}/like', [PhotoLikeController::class, 'destroy'])->name('photos.like.destroy');
    Route::post('/photos/{uuid}/comments', [PhotoCommentController::class, 'storeDiscussion'])->middleware('throttle:12,1')->name('photos.comments.store');
    Route::post('/photos/{uuid}/corrections', [PhotoCommentController::class, 'storeCorrection'])->name('photos.corrections.store');
    Route::post('/comments/{comment}/reports', [CommentReportController::class, 'store'])->name('comments.reports.store');
});
Route::get('/search/suggestions', SearchSuggestionController::class)->name('search.suggestions');
Route::get('/search/image', [PhotoImageSearchController::class, 'index'])->name('search.image');
Route::post('/search/image', [PhotoImageSearchController::class, 'store'])->middleware('throttle:6,1')->name('search.image.store');
Route::get('/search/image/{id}', [PhotoImageSearchController::class, 'index'])->whereUuid('id')->name('search.image.result');
Route::get('/search', SearchController::class)->name('search');
Route::get('/users/{user}', [PublicUserProfileController::class, 'show'])->whereNumber('user')->name('users.show');
Route::get('/teams', [DimensionArchiveController::class, 'teams'])->name('teams.index');
Route::get('/teams/{slug}', [DimensionArchiveController::class, 'team'])->name('teams.show');
Route::get('/seasons', [DimensionArchiveController::class, 'seasons'])->name('seasons.index');
Route::get('/seasons/{slug}', [DimensionArchiveController::class, 'season'])->name('seasons.show');
Route::get('/timeline', [TimelineController::class, 'index'])->name('timeline.index');
Route::get('/timeline/{year}', [TimelineController::class, 'year'])->whereNumber('year')->name('timeline.year');
Route::get('/timeline/{year}/{month}', [TimelineController::class, 'month'])->whereNumber('year')->whereNumber('month')->name('timeline.month');
Route::get('/albums', AlbumIndexController::class)->name('albums.index');
Route::get('/albums/{slug}', AlbumDetailController::class)->name('albums.show');
Route::get('/topics', TopicIndexController::class)->name('topics.index');
Route::get('/topics/{slug}', TopicDetailController::class)->name('topics.show');
Route::get('/about', [StaticPageController::class, 'about'])->name('about');
Route::get('/copyright', [StaticPageController::class, 'copyright'])->name('copyright');
Route::get('/takedown', [StaticPageController::class, 'takedown'])->name('takedown');
Route::get('/privacy', [StaticPageController::class, 'privacy'])->name('privacy');
Route::get('/terms', [StaticPageController::class, 'terms'])->name('terms');

Route::get('dashboard', function () {
    return redirect()->route('me.show');
})->middleware(['auth', 'verified'])->name('dashboard');

require __DIR__.'/settings.php';

Route::post('/payments/xunhu/notify', [XunhuPaymentController::class, 'notify'])->middleware('throttle:120,1')->name('payments.xunhu.notify');

Route::get('/photos/{uuid}/discussion', [CommentThreadController::class, 'index'])->middleware('throttle:120,1');
Route::match(['post', 'delete'], '/comments/{comment}/like', [CommentThreadController::class, 'like'])->middleware(['auth', EnsureFreshUserSession::class, 'throttle:60,1'])->whereNumber('comment');

// 邮件链接先展示确认，邮件安全扫描器的GET请求不会替换邮箱。
Route::get('/mini/account/email/{user}/{token}', function (int $user, string $token, \App\Services\MiniProfileEmail $emails) {
    $emails->check($user, $token);
    return response('<!doctype html><html lang="zh-CN"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>验证邮箱</title><h1>验证球王影像新邮箱</h1><p>确认后将替换本站账号邮箱，WEB与小程序共用。请确认这是你本人发起的操作。</p><form method="post">'.csrf_field().'<button type="submit">确认验证新邮箱</button></form></html>')->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer')->header('X-Robots-Tag', 'noindex, nofollow');
})->whereNumber('user')->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:20,1')->name('mini.email.confirm');
Route::post('/mini/account/email/{user}/{token}', function (int $user, string $token, \App\Services\MiniProfileEmail $emails) {
    $emails->confirm($user, $token);
    return response('<!doctype html><html lang="zh-CN"><meta charset="utf-8"><title>邮箱验证完成</title><h1>邮箱验证完成</h1><p>请返回小程序重新读取个人资料。两端均可使用新邮箱与原密码登录。</p></html>')->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
})->whereNumber('user')->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:10,1');
