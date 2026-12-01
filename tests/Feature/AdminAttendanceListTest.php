<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// US010 勤怠一覧（管理者。FN034〜FN036。テストケース一覧 ID12）
class AdminAttendanceListTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private AttendanceRecord $record;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2023-06-02 10:00:00');

        $this->admin = User::factory()->create(['name' => '管理者']);
        $this->admin->admin_status = true;
        $this->admin->save();

        // 今日（6/2）: 一人は退勤済み（休憩1時間）、もう一人は出勤中
        $finished = User::factory()->create(['name' => '退勤済み太郎']);
        $this->record = AttendanceRecord::factory()->for($finished)->create([
            'date' => '2023-06-02', 'clock_in' => '09:00:00', 'clock_out' => '18:00:00',
        ]);
        $this->record->breaks()->create(['break_in' => '12:00:00', 'break_out' => '13:00:00']);
        $working = User::factory()->create(['name' => '出勤中花子']);
        AttendanceRecord::factory()->for($working)->create([
            'date' => '2023-06-02', 'clock_in' => '09:30:00', 'clock_out' => null,
        ]);

        // 前日（6/1）だけ勤怠がある人
        $yesterday = User::factory()->create(['name' => '前日だけ次郎']);
        AttendanceRecord::factory()->for($yesterday)->create([
            'date' => '2023-06-01', 'clock_in' => '08:15:00', 'clock_out' => '17:15:00',
        ]);
    }

    // 管理者で勤怠一覧を開く。$query は '?date=2023-06-01' のような日付の指定
    private function openList(string $query = ''): TestResponse
    {
        return $this->actingAs($this->admin)->get('/admin/attendance/list'.$query);
    }

    // その日の全員の勤怠が、正しい値で出る（ID12・FN034）。出勤中の人の退勤などは空欄
    public function test_all_users_records_of_the_day_are_displayed(): void
    {
        $this->openList()
            ->assertOk()
            ->assertSeeInOrder(['退勤済み太郎', '09:00', '18:00', '1:00', '8:00', '出勤中花子', '09:30'])
            ->assertDontSee('前日だけ次郎');
    }

    // 開いたときは今日の日付が出る（ID12・FN035-1）
    public function test_current_date_is_displayed(): void
    {
        $this->openList()->assertSee('2023年06月02日の勤怠')->assertSee('2023/06/02');
    }

    // 「前日」のリンクが前日を指し、開くと前日の勤怠が出る（ID12・FN035-2）
    public function test_previous_day_records_are_displayed(): void
    {
        $this->openList()->assertSee('href="?date=2023-06-01"', false);

        $this->openList('?date=2023-06-01')
            ->assertSee('2023/06/01')
            ->assertSeeInOrder(['前日だけ次郎', '08:15', '17:15'])
            ->assertDontSee('退勤済み太郎');
    }

    // 「翌日」のリンクが翌日を指し、開くと翌日の日付が出る（ID12・FN035-3）
    public function test_next_day_is_displayed(): void
    {
        $this->openList()->assertSee('href="?date=2023-06-03"', false);

        $this->openList('?date=2023-06-03')
            ->assertSee('2023/06/03')
            ->assertDontSee('退勤済み太郎');
    }

    // 日付の形が違うときは、今日を出す（500 にしない）
    public function test_invalid_date_shows_today(): void
    {
        $this->openList('?date=abc')->assertOk()->assertSee('2023/06/02');
    }

    // 「詳細」のリンクが、その勤怠の詳細（/attendance/{id}）を指す（FN036）
    public function test_detail_link_points_to_record(): void
    {
        $this->openList()->assertSee('href="'.url('/attendance/'.$this->record->id).'"', false);
    }

    // 一般ユーザーは管理者の画面を開けない（画面の隔離）
    public function test_general_user_is_forbidden(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/admin/attendance/list')->assertForbidden();
    }
}
