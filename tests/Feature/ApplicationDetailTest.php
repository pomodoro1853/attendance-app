<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// 申請一覧の「詳細」から開く、申請の詳細（US009・FN033）。勤怠詳細の「閲覧だけ」の表示を使い回す
class ApplicationDetailTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Application $application;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2023-06-02 10:00:00');
        $this->user = User::factory()->create(['name' => 'テスト太郎']);
        // 先に別の勤怠を1件作り、勤怠の番号（2）と申請の番号（1）をずらす。取り違えたときにテストで気づけるように
        AttendanceRecord::factory()->for($this->user)->create(['date' => '2023-05-31']);
        // 勤怠は 9:00〜18:00 のまま。申請は 9:30〜18:30 に直したいという内容
        $record = AttendanceRecord::factory()->for($this->user)->create([
            'date' => '2023-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        $this->application = Application::factory()->for($record, 'attendanceRecord')->create([
            'new_clock_in' => '09:30:00',
            'new_clock_out' => '18:30:00',
            'comment' => '寝坊のため',
        ]);
        $this->application->proposalBreaks()->create(['break_in' => '12:15:00', 'break_out' => '13:15:00']);
    }

    // 申請の詳細を開く
    private function openDetail(): TestResponse
    {
        return $this->actingAs($this->user)->get('/application/'.$this->application->id);
    }

    // 勤怠の今の値ではなく、申請した内容（出勤・退勤・休憩・備考）が出る
    public function test_requested_values_are_displayed(): void
    {
        $this->openDetail()
            ->assertOk()
            ->assertSeeInOrder(['テスト太郎', '2023年', '6月1日', '09:30', '18:30', '12:15', '13:15', '寝坊のため'])
            ->assertDontSee('09:00');
    }

    // 時刻の欄には「09:30」の形だけが入る（日付や秒が付かない）。form の送り先は、申請ではなく勤怠の番号
    public function test_values_have_same_format_as_attendance_detail(): void
    {
        $this->openDetail()
            ->assertSee('value="09:30"', false)
            ->assertSee('value="18:30"', false)
            ->assertSee('action="'.url('/attendance/'.$this->application->attendance_record_id).'"', false);
    }

    // 承認待ちの申請は「承認待ちのため修正はできません。」が出て、修正のボタンが無い
    public function test_pending_application_is_readonly(): void
    {
        $this->openDetail()
            ->assertSee('承認待ちのため修正はできません。')
            ->assertDontSee('<button class="form__button--submit" type="submit">修正</button>', false);
    }

    // 承認済みの申請では「承認待ちのため修正はできません。」を出さない（もう承認待ちではないため）
    public function test_approved_application_has_no_pending_message(): void
    {
        $this->application->update(['approval_status' => Application::STATUS_APPROVED]);

        $this->openDetail()
            ->assertOk()
            ->assertDontSee('承認待ちのため修正はできません。');
    }

    // 他の人の申請は見られない
    public function test_other_users_application_is_forbidden(): void
    {
        $other = User::factory()->create();

        $this->actingAs($other)->get('/application/'.$this->application->id)->assertForbidden();
    }
}
