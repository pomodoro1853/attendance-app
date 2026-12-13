<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// US015 修正申請の承認画面（管理者。FN050。テストケース一覧 ID15 の承認画面）
class AdminApplicationApproveTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Application $taroApplication;

    private Application $hanakoApplication;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = User::factory()->create(['name' => '管理者']);
        $this->admin->admin_status = true;
        $this->admin->save();

        // 「選んだ申請が出る」を確かめるため、別の人の申請も1件作っておく
        $taroRecord = AttendanceRecord::factory()
            ->for(User::factory()->create(['name' => '一般太郎']))->create(['date' => '2023-06-01']);
        $this->taroApplication = Application::factory()->for($taroRecord, 'attendanceRecord')->create([
            'new_date' => '2023-06-01',
            'new_clock_in' => '09:30:00',
            'new_clock_out' => '18:15:00',
            'comment' => '太郎の理由',
        ]);
        $this->taroApplication->proposalBreaks()->create(['break_in' => '12:05:00', 'break_out' => '12:55:00']);

        $hanakoRecord = AttendanceRecord::factory()
            ->for(User::factory()->create(['name' => '一般花子']))->create(['date' => '2023-07-02']);
        $this->hanakoApplication = Application::factory()->approved()->for($hanakoRecord, 'attendanceRecord')->create([
            'new_date' => '2023-07-02',
            'comment' => '花子の理由',
        ]);
    }

    // 管理者で承認画面を開く
    private function openApproveScreen(Application $application): TestResponse
    {
        return $this->actingAs($this->admin)->get('/stamp_correction_request/approve/'.$application->id);
    }

    // 選んだ申請の、名前・日付・出勤退勤・休憩・備考が出る（ID15・FN050-1）
    public function test_selected_application_is_displayed(): void
    {
        $this->openApproveScreen($this->taroApplication)
            ->assertOk()
            ->assertSeeInOrder(['一般太郎', '2023年', '6月1日', '09:30', '18:15', '12:05', '12:55', '太郎の理由'])
            ->assertDontSee('一般花子')
            ->assertDontSee('花子の理由');
    }

    // 承認待ちの申請には「承認」ボタンが出る
    public function test_pending_application_shows_approve_button(): void
    {
        $this->openApproveScreen($this->taroApplication)
            ->assertSee('<button class="applied-form__button--submit" type="submit">承認</button>', false);
    }

    // 承認済みの申請には、ボタンの代わりに「承認済み」が出る
    public function test_approved_application_shows_approved_label(): void
    {
        $this->openApproveScreen($this->hanakoApplication)
            ->assertSee('<p class="applied-form__item">承認済み</p>', false)
            ->assertDontSee('type="submit">承認</button>', false);
    }

    // 無い番号を開くと 404
    public function test_unknown_application_returns_404(): void
    {
        $this->actingAs($this->admin)->get('/stamp_correction_request/approve/9999')->assertNotFound();
    }

    // 一般ユーザーは、自分の申請でも承認画面を開けない（403）
    public function test_general_user_cannot_open_approve_screen(): void
    {
        $this->actingAs($this->taroApplication->user)
            ->get('/stamp_correction_request/approve/'.$this->taroApplication->id)
            ->assertForbidden();
    }

    // 管理者で「承認」を押す
    private function approve(Application $application): TestResponse
    {
        return $this->actingAs($this->admin)->post('/stamp_correction_request/approve/'.$application->id);
    }

    // 承認すると、管理者の申請一覧で「承認待ち」から「承認済み」に移る（ID15・FN051-1）
    public function test_approved_application_moves_to_approved_tab_for_admin(): void
    {
        $this->approve($this->taroApplication)->assertRedirect('/stamp_correction_request/approve/'.$this->taroApplication->id);

        $this->actingAs($this->admin)->get('/stamp_correction_request/list')
            ->assertSeeInOrder(['id="content1"', 'id="content2"', '太郎の理由'], false);
    }

    // 承認すると、勤怠の出勤・退勤・休憩・備考が、申請の内容に置き換わる（ID15・FN051-2）
    public function test_approval_updates_attendance_record_with_application(): void
    {
        $record = $this->taroApplication->attendanceRecord;
        // 承認の前からある休憩。申請の休憩に置き換わり、残らないことを確かめる
        $record->breaks()->create(['break_in' => '13:00:00', 'break_out' => '14:00:00']);

        $this->approve($this->taroApplication);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $record->id,
            'clock_in' => '09:30:00',
            'clock_out' => '18:15:00',
            'comment' => '太郎の理由',
        ]);
        $this->assertSame(
            [['break_in' => '12:05:00', 'break_out' => '12:55:00']],
            $record->breaks()->get(['break_in', 'break_out'])->toArray()
        );
    }

    // 承認すると、一般ユーザーの申請一覧でも「承認済み」に移る（ID15・FN051-3）
    public function test_approved_application_moves_to_approved_tab_for_user(): void
    {
        $this->approve($this->taroApplication);

        $this->actingAs($this->taroApplication->user)->get('/stamp_correction_request/list')
            ->assertSeeInOrder(['id="content1"', 'id="content2"', '太郎の理由'], false);
    }

    // 一般ユーザーは承認できない（403）。申請は承認待ちのまま
    public function test_general_user_cannot_approve(): void
    {
        $this->actingAs($this->taroApplication->user)
            ->post('/stamp_correction_request/approve/'.$this->taroApplication->id)
            ->assertForbidden();

        $this->assertSame('承認待ち', $this->taroApplication->fresh()->approval_status);
    }

    // 承認済みの申請にもう一度承認が送られても、承認の後に直した勤怠と休憩は変わらない
    public function test_approving_approved_application_again_does_not_change_attendance(): void
    {
        $this->approve($this->taroApplication);
        $record = $this->taroApplication->attendanceRecord;
        $record->update(['clock_in' => '10:00:00', 'comment' => '承認後の直し']);
        $record->breaks()->update(['break_in' => '13:00:00', 'break_out' => '13:30:00']);

        $this->approve($this->taroApplication)
            ->assertRedirect('/stamp_correction_request/approve/'.$this->taroApplication->id);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $record->id,
            'clock_in' => '10:00:00',
            'comment' => '承認後の直し',
        ]);
        $this->assertSame(
            [['break_in' => '13:00:00', 'break_out' => '13:30:00']],
            $record->breaks()->get(['break_in', 'break_out'])->toArray()
        );
    }
}
