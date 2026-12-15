<?php

namespace Tests\Unit;

use App\Http\Controllers\Staff\OrdinanceController;
use App\Models\Ordinance;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class OrdinanceAccessControlTest extends TestCase
{
    public function test_sb_members_are_forbidden_from_ordinance_write_paths(): void
    {
        $controller = new OrdinanceController();
        $ordinance = new Ordinance();

        $actions = [
            fn () => $controller->index($this->sbRequest('GET', ['create' => 1])),
            fn () => $controller->create($this->sbRequest()),
            fn () => $controller->store($this->sbRequest('POST')),
            fn () => $controller->show($this->sbRequest('GET', ['edit' => 1]), $ordinance),
            fn () => $controller->edit($this->sbRequest(), $ordinance),
            fn () => $controller->update($this->sbRequest('PUT'), $ordinance),
            fn () => $controller->destroy($this->sbRequest('DELETE'), $ordinance),
        ];

        foreach ($actions as $action) {
            $this->assertForbidden($action);
        }
    }

    private function sbRequest(string $method = 'GET', array $parameters = []): Request
    {
        $request = Request::create('/', $method, $parameters);
        $request->setUserResolver(fn () => new User(['role' => 'sb_member']));

        return $request;
    }

    private function assertForbidden(callable $action): void
    {
        try {
            $action();
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());

            return;
        }

        $this->fail('Expected the SB member request to be forbidden.');
    }
}
