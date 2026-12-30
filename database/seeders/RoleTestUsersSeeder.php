<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Local-only: one staff account per remaining role, for manual role-by-role
 * testing in the browser. Password for every account: RoleTest@123
 *
 *   php artisan db:seed --class=RoleTestUsersSeeder
 */
class RoleTestUsersSeeder extends Seeder
{
    private const PASSWORD = 'RoleTest@123';

    private const ROLES = [
        'hr_manager' => 'HR Manager',
        'hr_officer' => 'HR Officer',
        'document_verifier' => 'Document Verifier',
        'exam_officer' => 'Exam Officer',
        'interview_officer' => 'Interview Officer',
        'report_viewer' => 'Report Viewer',
        'content_manager' => 'Content Manager',
        'admin' => 'Test Admin',
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            return;
        }

        $i = 10;
        foreach (self::ROLES as $role => $name) {
            $email = ($role === 'admin' ? 'admin.test' : str_replace('_', '.', $role)).'@jobs.local';

            $user = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'email' => $email,
                    'phone' => '+2519000000'.$i++,
                    'password' => Hash::make(self::PASSWORD),
                    'status' => 'active',
                    'email_verified_at' => now(),
                    'preferred_locale' => 'en',
                ]
            );

            $user->syncRoles([$role]);
        }
    }
}
