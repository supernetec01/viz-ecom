<?php

namespace App\Support;

use App\Models\Job;

final class CvRequirement
{
    /** @return list<string> */
    public static function rules(Job $job): array
    {
        return [$job->cv_required ? 'required' : 'nullable', 'file', 'max:10240'];
    }
}
