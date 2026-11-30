<?php

namespace App\Services;

use App\Models\Photo;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;

class MiniAdminPhotoChoices
{
    public static function field(Select $field, string $key = 'uuid'): Select
    {
        return $field->searchable()->allowHtml()->optionsLimit(5000)
            ->options(fn ($livewire) => self::options('', $livewire->photoChoiceLimit, $key))
            ->getSearchResultsUsing(fn (string $search, $livewire) => self::options($search, $livewire->photoChoiceLimit, $key))
            ->getOptionLabelUsing(fn ($value) => self::label($value, $key))
            ->hintAction(Action::make('morePublicPhotos')->label('加载更多图片')->action(function ($livewire): void {
                abort_unless($livewire::canAccess(), 403);
                $livewire->photoChoiceLimit = min(5000, $livewire->photoChoiceLimit + 50);
            })->visible(fn ($livewire) => $livewire->photoChoiceLimit < 5000 && app(MiniHomepage::class)->publicPhotos()->count() > $livewire->photoChoiceLimit))
            ->helperText('默认最近50张，点击加载更多继续查看；输入标题可搜索全部公开图片。仅使用展示图。');
    }

    public static function options(string $search = '', int $limit = 50, string $key = 'uuid'): array
    {
        return app(MiniHomepage::class)->publicPhotos()->where('title', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($search)).'%')
            ->latest('id')->limit(max(1, min(5000, $limit)))->get()->mapWithKeys(fn ($photo) => [$photo->{$key} => self::html($photo)])->all();
    }

    public static function label(mixed $value, string $key = 'uuid'): ?string
    {
        if (! $value) return null;
        $photo = app(MiniHomepage::class)->publicPhotos()->where($key, $value)->first();
        return $photo ? self::html($photo) : null;
    }

    private static function html(Photo $photo): string
    {
        $url = PublicMediaUrl::thumbnail($photo) ?: PublicMediaUrl::display($photo);
        $image = $url ? '<img src="'.e(url($url)).'" alt="" loading="lazy">' : '<span class="mini-photo-missing">无展示图</span>';
        return '<span class="mini-photo-option">'.$image.'<span>'.e($photo->title ?: '未命名图片').' <small>#'.(int) $photo->id.'</small></span></span>';
    }
}
