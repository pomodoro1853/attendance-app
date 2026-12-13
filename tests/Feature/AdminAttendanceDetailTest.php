<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// US011 勤怠詳細・修正（管理者。FN037〜FN040。テストケース一覧 ID13）
class AdminAttendanceDetailTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    private AttendanceRecord $record;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2023-06-02 10:00:00');

        $this->admin = User::factory()->create(['name' => '管理者']);
        $this->admin->admin_status = true;
        $this->admin->save();

        $this->staff = User::factory()->create(['name' => '一般太郎']);
        // 先に別の日の勤怠を作り、開く勤怠と値が混ざっていないかを見分けられるようにする
        AttendanceRecord::factory()->for($this->staff)->create([
            'date' => '2023-05-31', 'clock_in' => '08:15:00', 'clock_out' => '17:15:00',
        ]);
        $this->record = AttendanceRecord::factory()->for($this->staff)->create([
            'date' => '2023-06-01', 'clock_in' => '09:00:00', 'clock_out' => '18:00:00', 'comment' => '通常勤務',
        ]);
        $this->record->breaks()->create(['break_in' => '12:00:00', 'break_out' => '13:00:00']);
    }

    // 管理者で詳細画面のフォームに、正しい値を入れて「修正」を押す。$changes で一部だけ変える
    private function correct(array $changes = []): TestResponse
    {
        $input = array_merge([
            'new_clock_in' => '09:30',
            'new_clock_out' => '18:30',
            'new_break_in' => ['12:15', ''],
            'new_break_out' => ['13:15', ''],
            'comment' => '打刻漏れのため',
        ], $changes);

        return $this->actingAs($this->admin)
            ->from('/attendance/'.$this->record->id)
            ->post('/attendance/'.$this->record->id, $input);
    }

    // 選んだ勤怠の内容が、管理者用の詳細画面に出る（ID13-1・FN037）。名前は勤怠の持ち主
    public function test_selected_record_is_displayed(): void
    {
        $this->actingAs($this->admin)->get('/attendance/'.$this->record->id)
            ->assertOk()
            ->assertViewIs('admin.admin-detail')
            ->assertSee('value="一般太郎"', false)
            ->assertSee('value="2023年"', false)
            ->assertSee('value="6月1日"', false)
            ->assertSee('value="09:00"', false)
            ->assertSee('value="18:00"', false)
            ->assertSee('value="12:00"', false)
            ->assertSee('value="13:00"', false)
            ->assertSee('通常勤務')
            ->assertDontSee('value="08:15"', false);
    }

    // 出勤を退勤より後にすると「出勤時間もしくは退勤時間が不適切な値です」（ID13-2・FN039-1）
    public function test_clock_in_after_clock_out_shows_error(): void
    {
        $this->correct(['new_clock_in' => '19:00'])
            ->assertSessionHasErrors(['new_clock_in' => '出勤時間もしくは退勤時間が不適切な値です']);
    }

    // 休憩の開始を退勤より後にすると「休憩時間が不適切な値です」（ID13-3・FN039-2）
    public function test_break_in_after_clock_out_shows_error(): void
    {
        $this->correct(['new_break_in' => ['19:00', ''], 'new_break_out' => ['19:30', '']])
            ->assertSessionHasErrors(['new_break_in.0' => '休憩時間が不適切な値です']);
    }

    // 休憩の終わりを退勤より後にすると「休憩時間もしくは退勤時間が不適切な値です」（ID13-4・FN039-3）
    public function test_break_out_after_clock_out_shows_error(): void
    {
        $this->correct(['new_break_out' => ['19:00', '']])
            ->assertSessionHasErrors(['new_break_out.0' => '休憩時間もしくは退勤時間が不適切な値です']);
    }

    // 備考が空だと「備考を記入してください」（ID13-5・FN039-4）
    public function test_empty_comment_shows_error(): void
    {
        $this->correct(['comment' => ''])
            ->assertSessionHasErrors(['comment' => '備考を記入してください']);
    }

    // 「修正」で、申請ではなく勤怠そのものが直る（FN040-1）。前の休憩は、入力した休憩に置き換わる
    public function test_admin_updates_record_directly(): void
    {
        $this->correct()->assertRedirect('/attendance/'.$this->record->id);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->record->id, 'clock_in' => '09:30:00', 'clock_out' => '18:30:00', 'comment' => '打刻漏れのため',
        ]);
        $this->assertDatabaseHas('breaks', [
            'attendance_record_id' => $this->record->id, 'break_in' => '12:15:00', 'break_out' => '13:15:00',
        ]);
        $this->assertDatabaseCount('breaks', 1);
        $this->assertDatabaseCount('applications', 0);
    }

    // 承認待ちの申請があっても、管理者は勤怠を直せる。申請は承認待ちのまま残る
    public function test_admin_can_update_record_while_request_is_pending(): void
    {
        $application = Application::factory()->for($this->record, 'attendanceRecord')->create();

        $this->correct();

        $this->assertDatabaseHas('attendance_records', ['id' => $this->record->id, 'clock_in' => '09:30:00']);
        $this->assertSame('承認待ち', $application->fresh()->approval_status);
    }

    // 休憩の欄を2つ埋めると、休憩が2件になる（末尾の空欄から休憩を足せる）
    public function test_admin_can_add_break(): void
    {
        $this->correct(['new_break_in' => ['12:00', '15:00'], 'new_break_out' => ['13:00', '15:15']]);

        $this->assertSame(2, $this->record->breaks()->count());
    }

    // 管理者が直した内容は、一般ユーザーの詳細画面にも出る（FN040-2）
    public function test_updated_record_is_shown_to_user(): void
    {
        $this->correct();

        $this->actingAs($this->staff)->get('/attendance/'.$this->record->id)
            ->assertSee('value="09:30"', false)
            ->assertSee('value="12:15"', false);
    }

    // 一般ユーザーは、ほかの人の勤怠を直せない（今までどおり 403。管理者の分かれ道で穴が開いていないか）
    public function test_other_user_cannot_update_record(): void
    {
        $other = User::factory()->create();

        $this->actingAs($other)->post('/attendance/'.$this->record->id, [
            'new_clock_in' => '09:30', 'new_clock_out' => '18:30', 'comment' => '書き換え',
        ])->assertForbidden();

        $this->assertDatabaseHas('attendance_records', ['id' => $this->record->id, 'clock_in' => '09:00:00']);
    }
}
