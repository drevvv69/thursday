<?php

namespace Tests\Unit;

use App\Http\Controllers\Staff\ConcernController;
use App\Models\Concern;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class StaffConcernAuthorizationTest extends TestCase
{
    public function test_staff_without_a_menro_office_assignment_can_submit_a_concern_decision(): void
    {
        $staff = new User([
            'role' => 'staff',
            'office_or_committee' => 'Municipal Planning and Development Office',
        ]);
        $request = Request::create('/staff/concerns/1/decision', 'POST');
        $request->setUserResolver(fn () => $staff);

        try {
            (new ConcernController())->decide($request, new Concern());
            $this->fail('A decision without required input should fail validation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('action', $exception->errors());
        }
    }

    public function test_sb_members_remain_read_only_for_concern_decisions(): void
    {
        $sbMember = new User(['role' => 'sb_member']);
        $request = Request::create('/staff/concerns/1/decision', 'POST');
        $request->setUserResolver(fn () => $sbMember);

        try {
            (new ConcernController())->decide($request, new Concern());
            $this->fail('SB members must not submit concern decisions.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }
}
