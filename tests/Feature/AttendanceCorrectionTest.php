<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// US008 修正申請（FN027〜FN030。テストケース一覧 ID11）
class AttendanceCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private AttendanceRecord $record;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2023-06-02 10:00:00');
        $this->user = User::factory()->create();
        $this->record = AttendanceRecord::factory()->for($this->user)->create(['date' => '2023-06-01']);
        AttendanceBreak::factory()->for($this->record, 'attendanceRecord')->create();
    }

    // 詳細画面のフォームに、正しい値を入れて「修正」を押す。$changes で一部だけ変える
    private function correct(array $changes = []): TestResponse
    {
        $input = array_merge([
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00', ''],
            'new_break_out' => ['13:00', ''],
            'comment' => '電車遅延のため',
        ], $changes);

        return $this->actingAs($this->user)
            ->from('/attendance/'.$this->record->id)
            ->post('/attendance/'.$this->record->id, $input);
    }

    // 出勤を退勤より後にすると「出勤時間が不適切な値です」（ID11-1）
    public function test_clock_in_after_clock_out_shows_error(): void
    {
        $this->correct(['new_clock_in' => '19:00'])
            ->assertSessionHasErrors(['new_clock_in' => '出勤時間が不適切な値です']);
    }

    // 休憩の開始を退勤より後にすると「休憩時間が不適切な値です」（ID11-2）
    public function test_break_in_after_clock_out_shows_error(): void
    {
        $this->correct(['new_break_in' => ['19:00', ''], 'new_break_out' => ['19:30', '']])
            ->assertSessionHasErrors(['new_break_in.0' => '休憩時間が不適切な値です']);
    }

    // 休憩の終わりを退勤より後にすると「休憩時間もしくは退勤時間が不適切な値です」（ID11-3）
    public function test_break_out_after_clock_out_shows_error(): void
    {
        $this->correct(['new_break_out' => ['19:00', '']])
            ->assertSessionHasErrors(['new_break_out.0' => '休憩時間もしくは退勤時間が不適切な値です']);
    }

    // 備考が空だと「備考を記入してください」（ID11-4）
    public function test_comment_is_required(): void
    {
        $this->correct(['comment' => ''])
            ->assertSessionHasErrors(['comment' => '備考を記入してください']);
    }

    // 重なっていない2つの休憩は、エラーにならずに申請できる。前の終わりと次の始まりが同じ時刻（13:00）でもよい
    public function test_separate_breaks_are_accepted(): void
    {
        $this->correct(['new_break_in' => ['12:00', '13:00', ''], 'new_break_out' => ['13:00', '13:15', '']])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/attendance/'.$this->record->id);

        $this->assertDatabaseCount('proposal_breaks', 2);
    }

    // 2つの休憩が重なると「休憩時間が不適切な値です」
    public function test_overlapping_breaks_show_error(): void
    {
        $this->correct(['new_break_in' => ['12:00', '12:30', ''], 'new_break_out' => ['13:00', '13:30', '']])
            ->assertSessionHasErrors(['new_break_in.1' => '休憩時間が不適切な値です']);
    }

    // 退勤前（退勤が空欄・休憩の終わりも空欄）でも申請できる
    // エラーが無いことだけでなく、戻り先と保存まで見る（500 で止まってもエラーは無いので、それだけでは見逃す）
    public function test_clock_out_can_be_blank(): void
    {
        $this->correct(['new_clock_out' => '', 'new_break_out' => ['', '']])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/attendance/'.$this->record->id);

        $this->assertDatabaseHas('applications', ['new_clock_out' => null]);
        $this->assertDatabaseHas('proposal_breaks', ['break_in' => '12:00:00', 'break_out' => null]);
    }

    // 正しい値で「修正」を押すと、承認待ちの申請と、申請の休憩が保存される。空の休憩欄は保存しない（FN030）
    public function test_correction_request_is_created(): void
    {
        $this->correct(['new_clock_in' => '09:30'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/attendance/'.$this->record->id);

        $this->assertDatabaseHas('applications', [
            'user_id' => $this->user->id,
            'attendance_record_id' => $this->record->id,
            'new_date' => '2023-06-01',
            'new_clock_in' => '09:30:00',
            'new_clock_out' => '18:00:00',
            'comment' => '電車遅延のため',
            'approval_status' => Application::STATUS_PENDING,
        ]);
        $this->assertDatabaseCount('proposal_breaks', 1);
        $this->assertDatabaseHas('proposal_breaks', ['break_in' => '12:00:00', 'break_out' => '13:00:00']);
    }

    // 一般ユーザーが出した申請が、管理者の申請一覧と承認画面に出る（ID11・FN030）
    public function test_correction_request_is_shown_to_admin(): void
    {
        $admin = User::factory()->create();
        $admin->admin_status = true;
        $admin->save();

        $this->correct(['new_clock_in' => '09:30']);
        $application = Application::first();

        $this->actingAs($admin)->get('/stamp_correction_request/list')
            ->assertOk()
            ->assertSeeInOrder(['id="content1"', $this->user->name, '電車遅延のため', 'id="content2"'], false);
        $this->actingAs($admin)->get('/stamp_correction_request/approve/'.$application->id)
            ->assertOk()
            ->assertSeeInOrder([$this->user->name, '09:30', '18:00', '電車遅延のため']);
    }

    // 申請したあとは、詳細画面が閲覧だけになり「承認待ちのため修正はできません。」が出る（FN027。文言は機能要件一覧とテストケース一覧の文）
    public function test_detail_is_readonly_while_pending(): void
    {
        $this->correct();

        $this->actingAs($this->user)->get('/attendance/'.$this->record->id)
            ->assertSee('承認待ちのため修正はできません。')
            ->assertDontSee('form__button--submit', false);
    }

    // 承認待ちの申請があるときは、画面を通さず直接送られても、2件目の申請を作らず詳細画面へ戻す（FN027）
    public function test_second_request_is_not_created_while_pending(): void
    {
        $this->correct();

        $this->correct(['comment' => '2回目の申請'])->assertRedirect('/attendance/'.$this->record->id);

        $this->assertDatabaseCount('applications', 1);
        $this->assertDatabaseMissing('applications', ['comment' => '2回目の申請']);
    }

    // 前の申請が承認済みなら、同じ勤怠にもう一度申請できる
    public function test_new_request_can_be_created_after_approval(): void
    {
        Application::factory()->approved()->for($this->record, 'attendanceRecord')->create();

        $this->correct();

        $this->assertDatabaseCount('applications', 2);
    }

    // ほかの勤怠が承認待ちでも、この勤怠には申請できる
    public function test_pending_request_of_another_record_does_not_block(): void
    {
        $another = AttendanceRecord::factory()->for($this->user)->create(['date' => '2023-05-31']);
        Application::factory()->for($another, 'attendanceRecord')->create();

        $this->correct();

        $this->assertDatabaseHas('applications', ['attendance_record_id' => $this->record->id]);
    }

    // 他の人の勤怠には申請できない（403）。入力チェックはコントローラーより先に動くので、正しい値を送って 403 まで届かせる
    public function test_other_users_record_cannot_be_corrected(): void
    {
        $other = AttendanceRecord::factory()->create(['date' => '2023-06-01']);

        $this->actingAs($this->user)->post('/attendance/'.$other->id, [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'comment' => '電車遅延のため',
        ])->assertForbidden();
        $this->assertDatabaseCount('applications', 0);
    }
}
