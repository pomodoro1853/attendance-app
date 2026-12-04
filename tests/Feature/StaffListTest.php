<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// US012 スタッフ一覧（管理者。FN041・FN042。テストケース一覧 ID14）
class StaffListTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $taro;

    private User $hanako;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = User::factory()->create(['name' => '管理者', 'email' => 'admin@example.com']);
        $this->admin->admin_status = true;
        $this->admin->save();

        $this->taro = User::factory()->create(['name' => '一般太郎', 'email' => 'taro@example.com']);
        $this->hanako = User::factory()->create(['name' => '一般花子', 'email' => 'hanako@example.com']);
    }

    // 全ての一般ユーザーの氏名とメールアドレスが出る（ID14-1・FN041）
    public function test_all_general_users_are_displayed(): void
    {
        $this->actingAs($this->admin)->get('/admin/staff/list')
            ->assertOk()
            ->assertSeeInOrder(['一般太郎', 'taro@example.com', '一般花子', 'hanako@example.com']);
    }

    // 管理者は一覧に出ない（FN041 は「全一般ユーザー」）
    public function test_admin_is_not_displayed(): void
    {
        $this->actingAs($this->admin)->get('/admin/staff/list')
            ->assertOk()
            ->assertDontSee('admin@example.com');
    }

    // 「詳細」の行き先が、その人の月次勤怠になっている（FN042）
    public function test_detail_link_points_to_monthly_attendance(): void
    {
        $this->actingAs($this->admin)->get('/admin/staff/list')
            ->assertSee('/admin/attendance/staff/'.$this->taro->id.'"', false)
            ->assertSee('/admin/attendance/staff/'.$this->hanako->id.'"', false);
    }

    // 一般ユーザーが開くと 403（画面の隔離）
    public function test_general_user_cannot_open_staff_list(): void
    {
        $this->actingAs($this->taro)->get('/admin/staff/list')->assertForbidden();
    }
}
