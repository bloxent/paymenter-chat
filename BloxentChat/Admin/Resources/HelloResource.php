<?php

namespace Paymenter\Extensions\Others\BloxentChat\Admin\Resources;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\BloxentChat\Models\Hello;

class HelloResource extends Resource
{
    protected static ?string $model = Hello::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-chat-smile-2-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Chat';

    protected static ?string $navigationLabel = 'Greetings';

    protected static ?string $modelLabel = 'greeting';

    protected static ?string $pluralModelLabel = 'Greetings';

    protected static ?string $slug = 'bloxent-chat-greetings';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('text')->label('What it says')->required()->maxLength(300)->placeholder('Not sure how much memory you need? Ask us.')->columnSpanFull(),
            TextInput::make('path')->label('On which page')->required()->maxLength(200)->default('*')->regex('~^(\\*|/)~')->validationMessages(['regex' => 'Begin with / or write *'])->helperText('/cart or /products/minecraft/*. A star stands for anything.'),
            TextInput::make('seconds')->label('After so many seconds')->integer()->required()->default(20)->minValue(2)->maxValue(600),
            Select::make('language')->label('Only for this language')->options(fn (): array => config('app.available_locales', []))->native(false)->placeholder('Everybody'),
            Toggle::make('only_here')->label('Only when somebody of you is here')->default(true),
            Toggle::make('is_on')->label('On')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->emptyStateHeading('Nobody is greeted yet')->emptyStateDescription('A small hint beside the key, once for each visitor. For example in the cart.')
            ->columns([
                TextColumn::make('text')->label('What it says')->wrap()->searchable(),
                TextColumn::make('path')->label('Page'),
                TextColumn::make('seconds')->label('After')->suffix(' s'),
                TextColumn::make('is_on')->label('On')->state(fn (Hello $record): string => $record->is_on ? 'Yes' : 'No'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => HelloResource\Pages\ManageHellos::route('/')];
    }
}
