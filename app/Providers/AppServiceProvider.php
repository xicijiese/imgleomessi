<?php

namespace App\Providers;

use App\Models\User;
use App\Models\UserLoginHistory;
use App\Services\QueueWorkerStatus;
use Filament\Tables\Table;
use Illuminate\Auth\Events\Login;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        View::addNamespace('filament-native', base_path('vendor/filament/support/resources/views'));

        Table::configureUsing(fn (Table $table) => $table
            ->paginationPageOptions([20, 50, 100])
            ->defaultPaginationPageOption(20));

        Event::listen(Looping::class, fn (Looping $event) => app(QueueWorkerStatus::class)->heartbeat($event));

        Event::listen(Login::class, function (Login $event): void {
            $user = $event->user;

            if (! $user instanceof User) {
                return;
            }

            $now = now();
            if (request()->hasSession()) {
                request()->session()->put(['user_session_user_id' => (int) $user->getKey(),
                    'user_session_version' => max(1, (int) $user->session_version)]);
            }
            $user->forceFill(['last_login_at' => $now])->saveQuietly();
            $history = [
                'user_id' => $user->getKey(),
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'logged_in_at' => $now,
            ];
            if (\Illuminate\Support\Facades\Schema::hasColumn('user_login_histories', 'channel')) {
                $history['channel'] = request()->is('admin', 'admin/*') ? 'web_admin' : 'web';
            }
            UserLoginHistory::query()->create($history);
        });

        Gate::before(function (?User $user, string $ability, array $arguments): ?bool {
            if (! $user || $user->isAdministrator()) {
                return null;
            }

            $model = $arguments[0] ?? null;

            if ($user->role === 'editor' && (is_object($model) || is_string($model))) {
                return $user->canManageModel($model);
            }

            return null;
        });
    }
}
