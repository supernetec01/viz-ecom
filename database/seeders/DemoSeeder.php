<?php

namespace Database\Seeders;

use App\Enums\JobStatus;
use App\Models\AccessGrant;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobCategory;
use App\Models\Location;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing') || config('demo.enabled') !== true
            || ! in_array(config('database.connections.pgsql.database'), ['viz_ecom_demo', 'viz_ecom_test'], true)
            || ! is_string(config('seeding.sample_password')) || strlen(config('seeding.sample_password')) < 12) {
            throw new RuntimeException('Demo seed is restricted to an explicitly enabled isolated local database.');
        }
        DB::transaction(function (): void {
            // Never undo moderation, edited jobs or account changes on a demo restart.
            if (Cache::get('docker-demo:initialized') === true || Company::withTrashed()->where('name', 'Công ty Demo Viz Ecom')->exists()) {
                Cache::forever('docker-demo:initialized', true);

                return;
            }
            $this->call(DatabaseSeeder::class);
            $admin = User::where('email', 'admin@viz-ecom.test')->where('role', 'admin')->where('status', 'active')->firstOrFail();
            $staff = User::where('email', 'staff@viz-ecom.test')->where('role', 'staff')->where('status', 'active')->firstOrFail();
            $employer = User::where('email', 'employer@viz-ecom.test')->where('role', 'employer')->where('status', 'active')->firstOrFail();
            $company = Company::firstOrCreate(['name' => 'Công ty Demo Viz Ecom'], ['type' => 'direct', 'address' => 'Địa chỉ minh họa tại Hà Nội', 'introduction' => 'Công ty và vị trí mẫu để kiểm tra demo. Không phải thông tin tuyển dụng thật.']);
            if (! $company->verified_at) {
                $company->forceFill(['verified_at' => now(), 'verified_by' => $admin->id])->save();
            }
            $company->staff()->syncWithoutDetaching([$staff->id]);
            $company->employers()->syncWithoutDetaching([$employer->id]);
            $jobs = [];
            foreach (['Vị trí Demo Chăm sóc khách hàng', 'Vị trí Demo Sáng tạo nội dung'] as $title) {
                $job = Job::where('company_id', $company->id)->where('title', $title)->first();
                if (! $job) {
                    $job = new Job(['company_id' => $company->id,
                        'category_id' => JobCategory::where('slug', 'cham-soc-khach-hang')->firstOrFail()->id,
                        'location_id' => Location::where('code', '01')->firstOrFail()->id,
                        'title' => $title, 'ward_name' => 'Phường minh họa', 'work_address' => 'Số 01, đường minh họa',
                        'description' => '<p>Nội dung mẫu để thử chức năng website. Không phải tin tuyển dụng thật.</p>',
                        'requirements' => '<p>Thông tin minh họa cho bản demo.</p>', 'benefits' => '<p>Quyền lợi minh họa.</p>',
                        'negotiable' => true]);
                    $job->created_by = $staff->id;
                    $job->save();
                    $job->expires_at = CarbonImmutable::now()->addDays(30);
                    $job->transitionTo(JobStatus::Published);
                }
                $jobs[] = $job;
            }
            if (! Order::where('company_id', $company->id)->where('job_id', $jobs[1]->id)->where('reason', 'Docker demo gift')->exists()) {
                $order = new Order;
                $order->forceFill(['company_id' => $company->id, 'job_id' => $jobs[1]->id, 'type' => 'access_grant',
                    'amount' => 0, 'method' => 'gift', 'reason' => 'Docker demo gift', 'status' => 'paid',
                    'confirmed_at' => now(), 'confirmed_by' => $admin->id])->save();
                $grant = new AccessGrant;
                $grant->forceFill(['company_id' => $company->id, 'job_id' => $jobs[1]->id, 'order_id' => $order->id,
                    'starts_at' => now(), 'ends_at' => now()->addDays(7), 'created_by' => $admin->id])->save();
            }
            Cache::forever('docker-demo:initialized', true);
        });
    }
}
