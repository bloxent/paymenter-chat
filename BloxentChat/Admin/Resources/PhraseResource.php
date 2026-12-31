<?php

namespace Paymenter\Extensions\Others\BloxentChat\Admin\Resources;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\BloxentChat\Models\Phrase;

class PhraseResource extends Resource
{
    protected static ?string $model = Phrase::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-double-quotes-l';

    protected static string|\UnitEnum|null $navigationGroup = 'Chat';

    protected static ?string $navigationLabel = 'Phrases';

    protected static ?string $modelLabel = 'phrase';

    protected static ?string $pluralModelLabel = 'Phrases';

    protected static ?string $slug = 'bloxent-chat-phrases';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Name')->required()->maxLength(80)->placeholder('Restart')->helperText('Type / and the name in the chat.')->columnSpanFull(),
            Textarea::make('text')->label('Text')->required()->maxLength(3000)->rows(5)->helperText('{name} becomes the first name of the customer.')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->emptyStateHeading('Say it once, use it always')->emptyStateDescription('Answers you write again and again. In the chat you type / and choose.')
            ->columns([
                TextColumn::make('name')->label('Name')->searchable()->sortable(),
                TextColumn::make('text')->label('Text')->limit(90)->wrap(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => PhraseResource\Pages\ManagePhrases::route('/')];
    }
}
