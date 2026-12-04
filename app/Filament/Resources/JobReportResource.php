<?php

namespace App\Filament\Resources;

use App\Filament\Resources\JobReportResource\Pages\ListJobReports;
use App\Models\JobReport;
use App\Support\VietnamTime;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** @extends resource<JobReport> */
class JobReportResource extends Resource
{
    protected static ?string $model = JobReport::class;

    protected static ?string $slug = 'bao-cao-tin';

    protected static bool $isGloballySearchable = false;

    public static function getModelLabel(): string
    {
        return __('reports.title');
    }

    public static function getPluralModelLabel(): string
    {
        return __('reports.queue');
    }

    public static function canViewAny(): bool
    {
        return Gate::allows('viewAny', JobReport::class);
    }

    public static function canCreate(): bool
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

    /** @return Builder<JobReport> */
    public static function getEloquentQuery(): Builder
    {
        Gate::authorize('viewAny', JobReport::class);

        return JobReport::query()->select('reports.*')->selectSub(JobReport::query()->from('reports as pending')->selectRaw('COUNT(*)')
            ->whereColumn('pending.job_id', 'reports.job_id')->where('pending.status', 'pending'), 'pending_count')
            ->with('job:id,title')->orderByRaw("CASE WHEN reports.status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('pending_count')->orderBy('reports.created_at')->orderBy('reports.id');
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('id')->label('#'), TextColumn::make('job.title')->label(__('ui.jobs.title'))->wrap(),
            TextColumn::make('reason')->label(__('reports.reason'))->formatStateUsing(fn ($state) => __('reports.reasons.'.$state)),
            TextColumn::make('status')->label(__('reports.status'))->formatStateUsing(fn ($state) => __('reports.statuses.'.$state)),
            TextColumn::make('pending_count')->label(__('reports.count')),
            TextColumn::make('created_at')->label(__('reports.created_at'))->formatStateUsing(fn ($state): string => VietnamTime::format($state)),
        ])->filters([SelectFilter::make('status')->label(__('reports.status'))->options(__('reports.statuses'))->default('pending')])
            ->recordUrl(fn (JobReport $record) => route('moderation.jobs.show', $record->job_id))->recordAction(null)->recordActions([])->toolbarActions([])->paginationPageOptions([10, 25, 50]);
    }

    public static function getPages(): array
    {
        return ['index' => ListJobReports::route('/')];
    }
}
