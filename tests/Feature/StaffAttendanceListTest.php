<?php

namespace Tests\Feature;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// US013 スタッフ別の月次勤怠一覧（管理者。FN043・FN044・FN046。テストケース一覧 ID14）
class StaffAttendanceListTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2023-06-15 10:00:00');

        $this->admin = User::factory()->create(['name' => '管理者']);
        $this->admin->admin_status = true;
        $this->admin->save();

        $this->staff = User::factory()->create(['name' => '一般太郎']);
    }

    // 管理者で、一般太郎の月次勤怠を開く。$query は '?date=2023-05' のような月の指定
    private function openList(string $query = ''): TestResponse
    {
        return $this->actingAs($this->admin)->get('/admin/attendance/staff/'.$this->staff->id.$query);
    }

    // 選んだスタッフの勤怠が出る（ID14-2・FN043）。ほかの人と、ログイン中の管理者の勤怠は出ない
    public function test_selected_staff_records_are_displayed(): void
    {
        $record = AttendanceRecord::factory()->for($this->staff)->create(['date' => '2023-06-01']);
        AttendanceBreak::factory()->for($record, 'attendanceRecord')->create();
        AttendanceRecord::factory()->create(['date' => '2023-06-02', 'clock_in' => '07:45:00']);
        AttendanceRecord::factory()->for($this->admin)->create(['date' => '2023-06-05', 'clock_in' => '07:50:00']);

        $this->openList()
            ->assertOk()
            ->assertSee('一般太郎さんの勤怠')
            ->assertSeeInOrder(['06/01(木)', '09:00', '18:00', '1:00', '8:00'])
            ->assertDontSee('07:45')
            ->assertDontSee('07:50');
    }

    // 開いたときは、今の月が出る（FN044-1）
    public function test_current_month_is_displayed(): void
    {
        $this->openList()->assertSee('2023/06');
    }

    // 「前月」のリンク先を開くと、前の月の勤怠が出る（ID14-3・FN044-2）
    public function test_previous_month_is_displayed(): void
    {
        AttendanceRecord::factory()->for($this->staff)->create(['date' => '2023-05-10', 'clock_in' => '09:15:00']);

        $this->openList()->assertSee('href="?date=2023-05"', false);

        $this->openList('?date=2023-05')
            ->assertSee('2023/05')
            ->assertSeeInOrder(['05/10(水)', '09:15']);
    }

    // 「翌月」のリンク先を開くと、次の月の勤怠が出る（ID14-4・FN044-3）
    public function test_next_month_is_displayed(): void
    {
        AttendanceRecord::factory()->for($this->staff)->create(['date' => '2023-07-03', 'clock_in' => '09:20:00']);

        $this->openList()->assertSee('href="?date=2023-07"', false);

        $this->openList('?date=2023-07')
            ->assertSee('2023/07')
            ->assertSeeInOrder(['07/03(月)', '09:20']);
    }

    // 「詳細」のリンクが、その日の勤怠詳細を指す（ID14-5・FN046）
    public function test_detail_link_points_to_the_day(): void
    {
        $record = AttendanceRecord::factory()->for($this->staff)->create(['date' => '2023-06-01']);

        $this->openList()->assertSee('href="'.url('/attendance/'.$record->id).'"', false);
    }

    // いないスタッフの id を開くと 404
    public function test_unknown_staff_returns_not_found(): void
    {
        $this->actingAs($this->admin)->get('/admin/attendance/staff/99999')->assertNotFound();
    }

    // 一般ユーザーが開くと 403（画面の隔離）
    public function test_general_user_cannot_open_staff_attendance(): void
    {
        $this->actingAs($this->staff)->get('/admin/attendance/staff/'.$this->staff->id)->assertForbidden();
    }
}
