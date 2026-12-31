<?php

namespace Paymenter\Extensions\Others\BloxentChat\Admin\Resources\HelloResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Others\BloxentChat\Admin\Resources\HelloResource;

class ManageHellos extends ManageRecords
{
    protected static string $resource = HelloResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New')];
    }
}
