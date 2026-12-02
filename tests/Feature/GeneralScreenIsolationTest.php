<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// 画面の隔離（逆向き）: 管理者は一般ユーザーだけの画面を開けない。共有の画面は開ける
class GeneralScreenIsolationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = User::factory()->create();
        $this->admin->admin_status = true;
        $this->admin->save();
    }

    // 管理者は出勤登録画面を開けない
    public function test_admin_cannot_open_attendance_register(): void
    {
        $this->actingAs($this->admin)->get('/attendance')->assertForbidden();
    }

    // 管理者は打刻できない。403 で止まり、勤怠も作られない
    public function test_admin_cannot_stamp(): void
    {
        $this->actingAs($this->admin)->post('/attendance', ['action' => 'clock_in'])->assertForbidden();

        $this->assertDatabaseCount('attendance_records', 0);
    }

    // 管理者は一般ユーザーの勤怠一覧（月次）を開けない
    public function test_admin_cannot_open_monthly_attendance_list(): void
    {
        $this->actingAs($this->admin)->get('/attendance/list')->assertForbidden();
    }

    // 管理者は一般ユーザーの申請詳細を開けない（管理者は承認画面で申請を見る）
    public function test_admin_cannot_open_application_detail(): void
    {
        $application = Application::factory()->create();

        $this->actingAs($this->admin)->get('/application/'.$application->id)->assertForbidden();
    }

    // 申請一覧は一般ユーザーと共有の URL なので、管理者も開ける
    public function test_admin_can_open_shared_application_list(): void
    {
        $this->actingAs($this->admin)->get('/stamp_correction_request/list')->assertOk();
    }
}
