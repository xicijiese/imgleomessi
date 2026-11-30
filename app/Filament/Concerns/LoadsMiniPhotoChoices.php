<?php

namespace App\Filament\Concerns;

use Livewire\Attributes\Locked;

trait LoadsMiniPhotoChoices
{
    #[Locked]
    public int $photoChoiceLimit = 50;
}
