<?php

namespace App\Services;

use App\Models\Job;
use App\Models\JobBoost;
use Illuminate\Pagination\LengthAwarePaginator;

class ListPublicJobs
{
    public const PER_PAGE = 12;

    /** @return LengthAwarePaginator<int, Job> */
    public function paginate(array $filters = [], ?int $companyId = null): LengthAwarePaginator
    {
        $query = Job::publiclyVisible();
        if ($companyId !== null) {
            $query->where('company_id', $companyId);
        }
        if (isset($filters['q']) && $filters['q'] !== '') {
            // Wildcards are literal user text, never a way to expand the result set.
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['q']).'%';
            $query->where(function ($matches) use ($pattern): void {
                $matches->whereRaw("jobs.search_text LIKE public.viz_search_normalize(?) ESCAPE '!'", [$pattern])
                    ->orWhereHas('company', fn ($company) => $company->whereRaw("companies.search_text LIKE public.viz_search_normalize(?) ESCAPE '!'", [$pattern]));
            });
        }
        foreach (['dia_diem' => 'location_id', 'vi_tri' => 'category_id'] as $key => $column) {
            if (isset($filters[$key])) {
                $query->where($column, $filters[$key]);
            }
        }
        if (isset($filters['luong_tu'])) {
            $query->where('negotiable', false)->where('salary_min', '>=', $filters['luong_tu']);
        }
        if (isset($filters['kinh_nghiem'])) {
            $query->where('experience_years', '<=', $filters['kinh_nghiem']);
        }
        if (isset($filters['loai_cong_ty'])) {
            $query->whereHas('company', fn ($company) => $company->where('type', $filters['loai_cong_ty']));
        }

        // A public projection: do not fetch reviewer, creator, contact content or scan metadata.
        return $query->select([
            'id', 'slug', 'title', 'company_id', 'category_id', 'location_id', 'ward_name', 'work_address',
            'salary_min', 'salary_max', 'negotiable', 'experience_years', 'vacancies', 'employment_type', 'published_at', 'expires_at',
        ])->selectSub(JobBoost::query()->effective()
            ->whereColumn('job_boosts.job_id', 'jobs.id')->whereColumn('job_boosts.company_id', 'jobs.company_id')
            ->selectRaw('MAX(priority)'), 'active_boost_priority')
            ->with(['company:id,name,type', 'category:id,name', 'location:id,name'])
            // PostgreSQL sorts NULL first on DESC unless explicitly placed last.
            ->orderByRaw('active_boost_priority DESC NULLS LAST')
            ->orderByDesc('jobs.published_at')->orderByDesc('jobs.id')->paginate(self::PER_PAGE)->appends($filters);
    }
}
