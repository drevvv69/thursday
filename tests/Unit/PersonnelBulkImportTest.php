<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\MemberController;
use App\Models\User;
use App\Services\EmailOtpService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PersonnelBulkImportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('users');
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('username')->nullable();
            $table->string('employee_id')->nullable();
            $table->string('id_number')->nullable();
            $table->string('office_or_committee')->nullable();
            $table->string('email');
            $table->string('password');
            $table->boolean('must_change_password')->default(false);
            $table->json('committees')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_activated')->default(false);
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('status')->nullable();
            $table->timestamp('password_changed_at')->nullable();
            $table->string('role');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name');
            $table->string('actor_role')->nullable();
            $table->string('type');
            $table->string('event');
            $table->text('detail')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });
    }

    public function test_it_imports_staff_and_sb_members_with_role_defaults(): void
    {
        $otpService = new class extends EmailOtpService
        {
            public int $calls = 0;

            public function sendTemporaryPassword(User $user, string $temporaryPassword): void
            {
                $this->calls++;
            }
        };
        $file = UploadedFile::fake()->createWithContent(
            'personnel.csv',
            implode("\n", [
                'employee_id,first_name,middle_name,last_name,email,role,office_or_committee',
                'EMP-2026-101,Juan,Santos,Dela Cruz,juan@example.test,Municipal Staff,',
                'EMP-2026-102,Ana,,Reyes,ana@example.test,SB Member,',
                'EMP-2026-103,Sam,,Lee,sam@example.test,staff,menro',
                'EMP-2026-104,Pat,,Cruz,pat@example.test,sb_member,  committee   on environmental protection  ',
            ])
        );
        $request = Request::create('/admin/accounts/import', 'POST', [], [], [
            'personnel_import_file' => $file,
        ]);

        app(MemberController::class)->importPersonnel($request, $otpService);

        $this->assertSame(4, $otpService->calls);
        $this->assertDatabaseHas('users', [
            'employee_id' => 'EMP-2026-101',
            'role' => 'staff',
            'office_or_committee' => 'MENRO (Environment & Sanitation)',
            'status' => User::STATUS_PENDING,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('users', [
            'employee_id' => 'EMP-2026-102',
            'role' => 'sb_member',
            'office_or_committee' => 'SB Committee on Environment',
            'status' => User::STATUS_PENDING,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('users', [
            'employee_id' => 'EMP-2026-103',
            'role' => 'staff',
            'office_or_committee' => 'MENRO (Environment & Sanitation)',
        ]);
        $this->assertDatabaseHas('users', [
            'employee_id' => 'EMP-2026-104',
            'role' => 'sb_member',
            'office_or_committee' => 'Committee on Environmental Protection',
        ]);
    }

    public function test_it_rejects_invalid_roles_and_role_incompatible_offices(): void
    {
        $otpService = new class extends EmailOtpService
        {
            public int $calls = 0;

            public function sendTemporaryPassword(User $user, string $temporaryPassword): void
            {
                $this->calls++;
            }
        };
        $file = UploadedFile::fake()->createWithContent(
            'personnel.csv',
            implode("\n", [
                'employee_id,first_name,middle_name,last_name,email,role,office_or_committee',
                'EMP-2026-201,Alex,,Smith,admin@example.test,admin,',
                'EMP-2026-202,Jamie,,Jones,staff@example.test,staff,Committee on Environmental Protection',
                'EMP-2026-203,Casey,,Brown,sb@example.test,sb_member,MENRO',
            ])
        );
        $request = Request::create('/admin/accounts/import', 'POST', [], [], [
            'personnel_import_file' => $file,
        ]);

        app(MemberController::class)->importPersonnel($request, $otpService);

        $summary = session('import_summary');
        $this->assertSame(0, $otpService->calls);
        $this->assertSame(0, $summary['inserted']);
        $this->assertCount(3, $summary['failed']);
        $this->assertStringContainsString('Invalid role', $summary['failed'][0]);
        $this->assertStringContainsString('not an SB committee', $summary['failed'][1]);
        $this->assertStringContainsString('not a Municipal office', $summary['failed'][2]);
        $this->assertDatabaseCount('users', 0);
    }
}
