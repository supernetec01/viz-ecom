<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RetentionDeletionResource\Pages\ListRetentionDeletions;
use App\Models\Order;
use App\Models\RetentionDeletion;
use App\Support\VietnamTime;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** @extends resource<RetentionDeletion> */
class RetentionDeletionResource extends Resource
{
    protected static ?string $model = RetentionDeletion::class;

    protected static ?string $slug = 'xoa-ho-so-can-xu-ly';

    protected static bool $isGloballySearchable = false;

    public static function getModelLabel(): string
    {
        return __('maintenance.retention_attention');
    }

    public static function getPluralModelLabel(): string
    {
        return __('maintenance.retention_attention');
    }

    public static function canViewAny(): bool
    {
        return Gate::allows('viewAny', Order::class);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canView(Model $record): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /** @return Builder<RetentionDeletion> */
    public static function getEloquentQuery(): Builder
    {
        Gate::authorize('viewAny', Order::class);

        return RetentionDeletion::query();
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('application_id')->label(__('files.application_id')),
            TextColumn::make('attempts')->label(__('files.attempts')),
            TextColumn::make('error_code')->label(__('maintenance.error_code')),
            TextColumn::make('manual_review')->label(__('maintenance.manual_review')),
            TextColumn::make('next_attempt_at')->label(__('maintenance.next_attempt'))->formatStateUsing(fn ($state): string => $state ? VietnamTime::format($state) : '—'),
            TextColumn::make('updated_at')->label(__('maintenance.updated_at'))->formatStateUsing(fn ($state): string => VietnamTime::format($state)),
        ])->defaultSort('updated_at', 'desc')->paginationPageOptions([10, 25, 50])->recordUrl(null)->recordAction(null)->recordActions([])->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRetentionDeletions::route('/')];
    }
}
