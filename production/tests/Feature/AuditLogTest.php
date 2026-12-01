<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Services\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_it_records_who_what_and_before_after(): void
    {
        $staff = $this->staff();
        $log = app(Audit::class)->record('booking.void', ['booking', 42], ['status' => 'confirmed'], ['status' => 'voided'], $staff);
        $row = AuditLog::findOrFail($log->id);
        $this->assertSame($staff->id, $row->user_id);
        $this->assertSame('booking', $row->subject_type);
        $this->assertSame(42, $row->subject_id);
        $this->assertSame(['status' => 'confirmed'], $row->before);
        $this->assertSame(['status' => 'voided'], $row->after);
        $this->assertNotNull($row->created_at);
    }

    public function test_it_takes_the_logged_in_user_and_the_request_address_by_default(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->withHeader('User-Agent', 'TestBrowser/1.0')->post('/settings/pin', ['pin' => '123456', 'pin_confirmation' => '123456']);
        $row = AuditLog::query()->where('action', 'pin.set')->latest('id')->firstOrFail();
        $this->assertSame($owner->id, $row->user_id);
        $this->assertSame('127.0.0.1', $row->ip);
        $this->assertSame('TestBrowser/1.0', $row->user_agent);
    }

    public function test_the_model_refuses_updates_and_deletes(): void
    {
        $log = app(Audit::class)->record('x.y');
        try {
            $log->update(['action' => 'changed']);
            $this->fail('updated');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }
        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_the_only_audit_route_is_a_read_only_page(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'audit'));
        $this->assertCount(1, $routes);
        $this->assertSame(['GET', 'HEAD'], $routes->first()->methods());
    }
}
