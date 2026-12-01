<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// US009 申請一覧（一般ユーザー。FN031〜FN033。テストケース一覧 ID11 の申請一覧の3件）
class ApplicationListTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private AttendanceRecord $record;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // 申請日時（created_at）が 2023/06/02 になるように、今の時刻を固定する
        $this->travelTo('2023-06-02 10:00:00');
        $this->user = User::factory()->create(['name' => 'テスト太郎']);
        $this->record = AttendanceRecord::factory()->for($this->user)->create(['date' => '2023-06-01']);
    }

    // 申請一覧を開く
    private function openList(): TestResponse
    {
        return $this->actingAs($this->user)->get('/stamp_correction_request/list');
    }

    // 詳細画面から修正申請すると、申請一覧の「承認待ち」に出る（ID11・FN030-2）
    public function test_application_from_detail_screen_is_listed(): void
    {
        $this->actingAs($this->user)->post('/attendance/'.$this->record->id, [
            'new_clock_in' => '09:30',
            'new_clock_out' => '18:00',
            'comment' => '寝坊のため',
        ]);

        // 「承認待ち」の表（content1）の中、「承認済み」の表（content2）より前に出る
        $this->openList()->assertSeeInOrder(['id="content1"', '寝坊のため', 'id="content2"'], false);
    }

    // 「承認待ち」に、自分の承認待ちの申請が全部出る（ID11・FN031-1）
    public function test_all_pending_applications_are_displayed(): void
    {
        Application::factory()->for($this->record, 'attendanceRecord')->create(['comment' => '理由その1']);
        Application::factory()->for($this->record, 'attendanceRecord')->create(['comment' => '理由その2']);

        $this->openList()->assertSeeInOrder(['id="content1"', '理由その1', '理由その2', 'id="content2"'], false);
    }

    // 「承認済み」に、承認された申請が出る（ID11・FN032-1）
    public function test_approved_applications_are_displayed(): void
    {
        Application::factory()->approved()->for($this->record, 'attendanceRecord')->create(['comment' => '承認された理由']);

        $this->openList()->assertSeeInOrder(['id="content1"', 'id="content2"', '承認された理由'], false);
    }

    // 1行に、状態・名前・対象日時・申請理由・申請日時が、画面と同じ順で出る（FN031-2）
    public function test_row_shows_same_items_as_ui(): void
    {
        Application::factory()->for($this->record, 'attendanceRecord')->create();

        $this->openList()->assertSeeInOrder(['承認待ち', 'テスト太郎', '2023/06/01', '電車遅延のため', '2023/06/02']);
    }

    // 他の人の申請は出ない（FN031「自分が行った申請」）
    public function test_other_users_applications_are_hidden(): void
    {
        Application::factory()->create(['comment' => 'ほかの人の理由']);

        $this->openList()->assertDontSee('ほかの人の理由');
    }

    // 「詳細」のリンクが、その申請（/application/{id}）を指す（ID11・FN033）。開いた先の画面は次に作る
    public function test_detail_link_points_to_application(): void
    {
        $application = Application::factory()->for($this->record, 'attendanceRecord')->create();

        $this->openList()->assertSee('href="'.url('/application/'.$application->id).'"', false);
    }
}
