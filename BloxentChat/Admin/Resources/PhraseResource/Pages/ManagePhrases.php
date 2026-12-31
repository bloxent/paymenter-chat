<?php

namespace Paymenter\Extensions\Others\BloxentChat\Admin\Resources\PhraseResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Others\BloxentChat\Admin\Resources\PhraseResource;

class ManagePhrases extends ManageRecords
{
    protected static string $resource = PhraseResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New')];
    }
}
